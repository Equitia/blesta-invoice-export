<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'bootstrap.php';

/**
 * Orchestrates previews, exports and the scheduled monthly archive.
 */
class InvoiceExportExporter extends AppModel
{
    /** Number of sample paths returned by preview() */
    const PREVIEW_SAMPLES = 6;

    /** Exports above this many invoices get a "this will take a while" hint */
    const LARGE_EXPORT = 300;

    public function __construct()
    {
        parent::__construct();
        Language::loadLang('invoice_export_plugin', null, PLUGINDIR . 'invoice_export' . DS . 'language' . DS);
        Loader::loadModels($this, [
            'Companies',
            'Currencies',
            'InvoiceExport.InvoiceExportInvoices',
            'InvoiceExport.InvoiceExportArchives',
            'InvoiceExport.InvoiceExportSettings',
        ]);
        Loader::loadComponents($this, ['SettingsCollection']);
    }

    /**
     * Company timezone identifier.
     *
     * @param int $company_id
     * @return string
     */
    public function timezone($company_id)
    {
        $setting = $this->SettingsCollection->fetchSetting(null, $company_id, 'timezone');
        if (is_array($setting) && !empty($setting['value'])) {
            return (string) $setting['value'];
        }
        return is_string($setting) && $setting !== '' ? $setting : 'UTC';
    }

    /**
     * Options for a fresh form: saved defaults + the previous month.
     *
     * @param int $company_id
     * @return array
     */
    public function initialOptions($company_id)
    {
        $options = $this->InvoiceExportSettings->getExportDefaults($company_id);
        $previous = InvoiceExportPeriod::previousMonth($this->timezone($company_id));
        $options['period_mode'] = 'month';
        $options['month'] = $previous->slug();
        $options['date_from'] = $previous->start()->format('Y-m-d');
        $options['date_to'] = $previous->lastDay();
        return $options;
    }

    /**
     * Category key => translated label.
     *
     * @return array
     */
    public static function categoryLabels()
    {
        $labels = [];
        foreach (InvoiceExportOptions::CATEGORIES as $category) {
            $labels[$category] = Language::_('InvoiceExportPlugin.category.' . $category, true);
        }
        return $labels;
    }

    /**
     * Translate option validation codes into Blesta's error array format.
     *
     * @param array $codes field => code
     * @return array field => [code => message]
     */
    public static function errorMessages(array $codes)
    {
        $errors = [];
        foreach ($codes as $field => $code) {
            $errors[$field] = [$code => Language::_('InvoiceExportPlugin.!error.' . $field . '.' . $code, true)];
        }
        return $errors;
    }

    /**
     * What an export with these options would contain. Cheap: no PDFs are rendered.
     *
     * @param int $company_id
     * @param array $options Normalised options
     * @return array
     */
    public function preview($company_id, array $options)
    {
        $codes = InvoiceExportOptions::validate($options);
        // An empty "contents" selection doesn't stop a preview
        unset($codes['contents']);
        if ($codes) {
            return ['ok' => false, 'errors' => self::errorMessages($codes)];
        }

        $period = InvoiceExportPeriod::fromOptions($options, $this->timezone($company_id));
        $rows = $this->InvoiceExportInvoices->fetchRows($company_id, $period, $options);
        $paths = new InvoiceExportPathBuilder($options, self::categoryLabels());

        $summary = $this->emptySummary();
        $samples = [];
        foreach ($rows as $row) {
            $this->addToSummary($summary, $row, $this->InvoiceExportInvoices->amounts($row));
            if (count($samples) < self::PREVIEW_SAMPLES && $options['include_pdf']) {
                $samples[] = $paths->path($this->InvoiceExportInvoices->record($row, $period));
            }
        }

        return [
            'ok' => true,
            'period' => [
                'label' => $period->label(),
                'start' => $period->start()->format('Y-m-d'),
                'end' => $period->lastDay(),
                'days' => $period->days(),
            ],
            'root' => $this->rootFolder($period),
            'count' => count($rows),
            'categories' => $summary['categories'],
            'currencies' => $this->formatTotals($summary['currencies']),
            'samples' => $samples,
            'large' => count($rows) >= self::LARGE_EXPORT && $options['include_pdf'],
        ];
    }

    /**
     * Build an export ZIP and store it as an archive.
     *
     * @param int $company_id
     * @param array $options Normalised options
     * @param string $type "manual" or "scheduled"
     * @param int|null $staff_id
     * @return int|false Archive ID, or false with errors set
     */
    public function export($company_id, array $options, $type = 'manual', $staff_id = null)
    {
        $this->Input->setErrors([]);
        $codes = InvoiceExportOptions::validate($options);
        if ($codes) {
            $this->Input->setErrors(self::errorMessages($codes));
            return false;
        }

        $timezone = $this->timezone($company_id);
        $period = InvoiceExportPeriod::fromOptions($options, $timezone);
        $rows = $this->InvoiceExportInvoices->fetchRows($company_id, $period, $options);
        if (empty($rows)) {
            $this->Input->setErrors(['invoices' => [
                'empty' => Language::_('InvoiceExportPlugin.!error.no_invoices', true)
            ]]);
            return false;
        }

        $dir = $this->InvoiceExportArchives->storageDir($company_id);
        if ($dir === false) {
            $this->Input->setErrors(['storage' => ['writable' => Language::_(
                'InvoiceExportPlugin.!error.storage',
                true,
                (string) $this->InvoiceExportArchives->storagePath($company_id)
            )]]);
            return false;
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        // Finish the archive even if the browser tab is closed mid-export
        ignore_user_abort(true);

        $slug = $period->slug();
        $token = gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4));
        $file_name = 'invoices_' . $slug . '_' . $token . '.zip';
        $work = $dir . '.work-' . $token . DS;
        $part = $dir . $file_name . '.part';

        $builder = null;
        try {
            if (!@mkdir($work, 0750)) {
                throw new RuntimeException('Unable to create a temporary folder in ' . $dir);
            }

            $root = $this->rootFolder($period);
            $builder = new InvoiceExportArchiveBuilder($part, $root);
            $result = $this->writeArchive($builder, $work, $rows, $period, $options, $company_id, $type, $staff_id);
            $info = $builder->finish($options['include_checksums']);
            $builder = null;

            if (!@rename($part, $dir . $file_name)) {
                throw new RuntimeException('Unable to move the finished ZIP into place.');
            }
        } catch (Throwable $e) {
            if ($builder) {
                $builder->discard();
            }
            if (is_file($part)) {
                @unlink($part);
            }
            InvoiceExportArchives::removeTree($work);
            $this->Input->setErrors(['build' => [
                'failed' => Language::_('InvoiceExportPlugin.!error.build', true, $e->getMessage())
            ]]);
            return false;
        }
        InvoiceExportArchives::removeTree($work);

        return $this->InvoiceExportArchives->add([
            'company_id' => (int) $company_id,
            'type' => $type === 'scheduled' ? 'scheduled' : 'manual',
            'staff_id' => $staff_id ? (int) $staff_id : null,
            'label' => $period->label(),
            'period_start' => $period->startUtc(),
            'period_end' => $period->endUtc(),
            'options' => json_encode($options),
            'summary' => json_encode([
                'categories' => $result['summary']['categories'],
                'currencies' => $this->formatTotals($result['summary']['currencies']),
                'errors' => array_slice($result['errors'], 0, 50),
                'sources' => $result['sources'],
            ]),
            'file_name' => $file_name,
            'download_name' => $root . '.zip',
            'file_size' => $info['size'],
            'sha256' => $info['sha256'],
            'invoice_count' => count($rows),
            'error_count' => count($result['errors']),
        ]);
    }

    /**
     * Daily cron entry point: retention, then the monthly archive when it is due.
     *
     * @param int $company_id
     * @param DateTimeInterface|null $now
     * @return array Log lines
     */
    public function runScheduled($company_id, ?DateTimeInterface $now = null)
    {
        $log = [];
        $settings = $this->InvoiceExportSettings->getAll($company_id);

        $this->InvoiceExportArchives->cleanTemp($company_id);
        $pruned = $this->InvoiceExportArchives->prune(
            $company_id,
            (int) $settings['retain_manual_days'],
            (int) $settings['retain_scheduled_months']
        );
        if ($pruned) {
            $log[] = 'Invoice Export: removed ' . $pruned . ' expired export(s).';
        }

        if ($settings['schedule_enabled'] !== '1') {
            return $log;
        }

        $timezone = $this->timezone($company_id);
        $local_now = (new DateTimeImmutable('@' . ($now ? $now->getTimestamp() : time())))
            ->setTimezone(InvoiceExportPeriod::timezone($timezone));
        if ((int) $local_now->format('j') < (int) $settings['schedule_day']) {
            return $log;
        }

        $period = InvoiceExportPeriod::previousMonth($timezone, $local_now);
        if ($settings['schedule_last_period'] === $period->slug()
            || $this->InvoiceExportArchives->hasScheduled($company_id, $period->startUtc())
        ) {
            return $log;
        }

        $options = $this->InvoiceExportSettings->getExportDefaults($company_id);
        $options['period_mode'] = 'month';
        $options['month'] = $period->slug();

        $archive_id = $this->export($company_id, $options, 'scheduled');
        if ($archive_id) {
            $this->InvoiceExportSettings->set($company_id, ['schedule_last_period' => $period->slug()]);
            $log[] = 'Invoice Export: created the ' . $period->slug() . ' archive (#' . $archive_id . ').';
            return $log;
        }

        $errors = $this->Input->errors();
        if (isset($errors['invoices'])) {
            // Nothing to archive this month; don't retry every day
            $this->InvoiceExportSettings->set($company_id, ['schedule_last_period' => $period->slug()]);
            $log[] = 'Invoice Export: no invoices in ' . $period->slug() . ', nothing archived.';
            return $log;
        }

        foreach ((array) $errors as $messages) {
            foreach ((array) $messages as $message) {
                $log[] = 'Invoice Export: ' . $message;
            }
        }
        return $log;
    }

    /**
     * Write documents, CSVs and README into the archive.
     *
     * @return array ['summary' => array, 'errors' => array, 'sources' => array]
     */
    private function writeArchive(
        InvoiceExportArchiveBuilder $builder,
        $work,
        array $rows,
        InvoiceExportPeriod $period,
        array $options,
        $company_id,
        $type,
        $staff_id
    ) {
        $labels = self::categoryLabels();
        $paths = new InvoiceExportPathBuilder($options, $labels);
        $invoices_csv = new InvoiceExportCsv($options['csv_format']);
        $lines_csv = new InvoiceExportCsv($options['csv_format']);
        $summary = $this->emptySummary();
        $errors = [];
        $sources = ['cache' => 0, 'render' => 0];
        $local = function ($utc) use ($period) {
            $date = $period->toLocal($utc);
            return $date ? $date->format('Y-m-d') : '';
        };

        $invoices_csv->row([
            $this->csvHeading('invoice_id'), $this->csvHeading('invoice_number'), $this->csvHeading('status'),
            $this->csvHeading('client_number'), $this->csvHeading('client_name'), $this->csvHeading('company'),
            $this->csvHeading('email'), $this->csvHeading('country'), $this->csvHeading('date_billed'),
            $this->csvHeading('date_due'), $this->csvHeading('date_closed'), $this->csvHeading('currency'),
            $this->csvHeading('subtotal'), $this->csvHeading('tax'), $this->csvHeading('total'),
            $this->csvHeading('paid'), $this->csvHeading('balance'), $this->csvHeading('file'),
            $this->csvHeading('source'),
        ]);
        $lines_csv->row([
            $this->csvHeading('invoice_number'), $this->csvHeading('line'), $this->csvHeading('description'),
            $this->csvHeading('quantity'), $this->csvHeading('unit_price'), $this->csvHeading('line_subtotal'),
            $this->csvHeading('currency'), $this->csvHeading('service_id'),
        ]);

        foreach ($rows as $i => $row) {
            $invoice = $this->InvoiceExportInvoices->get($row->id);
            if (!$invoice) {
                $errors[] = $row->number . ': ' . Language::_('InvoiceExportPlugin.!error.invoice_missing', true);
                continue;
            }

            $record = $this->InvoiceExportInvoices->record($row, $period, $invoice);
            $amounts = $this->InvoiceExportInvoices->amounts($row, $invoice);
            $precision = $this->precision($row->currency, $company_id);
            $this->addToSummary($summary, $row, $amounts);

            $file = '';
            $source = '';
            if ($options['include_pdf']) {
                $document = $this->InvoiceExportInvoices->document($row, $options['prefer_cache']);
                if ($document['data'] !== null) {
                    $file = $paths->path($record, $document['extension']);
                    $temp = $work . ($i + 1) . '.' . $document['extension'];
                    if (file_put_contents($temp, $document['data']) === false) {
                        throw new RuntimeException('Unable to write to ' . $work);
                    }
                    $builder->addFile($file, $temp, $document['extension'] !== 'pdf');
                    $sources[$document['source']]++;
                    $source = Language::_('InvoiceExportPlugin.source.' . $document['source'], true);
                } else {
                    $errors[] = $record['number'] . ': ' . $document['error'];
                }
                unset($document);
            }

            $invoices_csv->row([
                (int) $row->id,
                $record['number'],
                $labels[$row->category] ?? $row->category,
                $row->client_number,
                trim($row->client_first_name . ' ' . $row->client_last_name),
                (string) $row->client_company,
                (string) $row->client_email,
                (string) $row->client_country,
                $local($row->date_billed),
                $local($row->date_due),
                $local($row->date_closed),
                $row->currency,
                $invoices_csv->amount($amounts['subtotal'], $precision),
                $invoices_csv->amount($amounts['tax'], $precision),
                $invoices_csv->amount($amounts['total'], $precision),
                $invoices_csv->amount($amounts['paid'], $precision),
                $invoices_csv->amount($amounts['due'], $precision),
                $file,
                $source,
            ]);

            if ($options['include_lines'] && !empty($invoice->line_items)) {
                $n = 0;
                foreach ($invoice->line_items as $line) {
                    $n++;
                    $qty = isset($line->qty) ? (float) $line->qty : 1.0;
                    $amount = isset($line->amount) ? (float) $line->amount : 0.0;
                    $lines_csv->row([
                        $record['number'],
                        $n,
                        isset($line->description) ? (string) $line->description : '',
                        $this->quantity($qty, $lines_csv),
                        $lines_csv->amount($amount, $precision),
                        $lines_csv->amount($qty * $amount, $precision),
                        $row->currency,
                        isset($line->service_id) ? (string) $line->service_id : '',
                    ]);
                }
            }

            if ($i % 25 === 24) {
                gc_collect_cycles();
            }
        }

        if ($options['include_csv']) {
            $builder->addString('invoices.csv', $invoices_csv->contents());
        }
        if ($options['include_lines']) {
            $builder->addString('line_items.csv', $lines_csv->contents());
        }
        if ($errors) {
            $builder->addString('errors.txt', implode("\r\n", $errors) . "\r\n");
        }
        $builder->addString('README.txt', $this->readme(
            $company_id,
            $period,
            $options,
            $summary,
            count($errors),
            $type,
            $staff_id
        ));

        return ['summary' => $summary, 'errors' => $errors, 'sources' => $sources];
    }

    private function readme($company_id, InvoiceExportPeriod $period, array $options, array $summary, $error_count, $type, $staff_id)
    {
        $company = $this->Companies->get($company_id);
        $labels = self::categoryLabels();
        $timezone = $period->start()->getTimezone()->getName();

        $by = Language::_('InvoiceExportPlugin.readme.generated_scheduled', true);
        if ($type !== 'scheduled' && $staff_id) {
            Loader::loadModels($this, ['Staff']);
            $staff = $this->Staff->get($staff_id);
            if ($staff) {
                $by = trim($staff->first_name . ' ' . $staff->last_name);
            }
        }

        $statuses = [];
        foreach ($options['statuses'] as $category) {
            $statuses[] = $labels[$category];
        }
        $breakdown = [];
        foreach ($summary['categories'] as $category => $count) {
            if ($count) {
                $breakdown[] = (isset($labels[$category]) ? $labels[$category] : $category) . ' ' . $count;
            }
        }

        $now = (new DateTimeImmutable('now'))->setTimezone(InvoiceExportPeriod::timezone($timezone));
        $total_count = array_sum($summary['categories']);

        $lines = [
            Language::_('InvoiceExportPlugin.readme.title', true, $company ? $company->name : ''),
            '',
            Language::_('InvoiceExportPlugin.readme.period', true, $period->start()->format('Y-m-d'), $period->lastDay(), $timezone),
            Language::_('InvoiceExportPlugin.readme.basis', true, Language::_('InvoiceExportPlugin.basis.' . $options['date_basis'], true)),
            Language::_('InvoiceExportPlugin.readme.statuses', true, implode(', ', $statuses)),
            Language::_(
                'InvoiceExportPlugin.readme.currency',
                true,
                $options['currency'] !== '' ? $options['currency'] : Language::_('InvoiceExportPlugin.readme.currency_all', true)
            ),
            Language::_('InvoiceExportPlugin.readme.generated', true, $now->format('Y-m-d H:i T'), $by),
            Language::_('InvoiceExportPlugin.readme.count', true, $total_count . ($breakdown ? ' (' . implode(', ', $breakdown) . ')' : '')),
            '',
            Language::_('InvoiceExportPlugin.readme.totals', true),
        ];
        foreach ($this->formatTotals($summary['currencies']) as $totals) {
            $lines[] = '  ' . Language::_(
                'InvoiceExportPlugin.readme.totals_line',
                true,
                $totals['currency'],
                $totals['count'],
                $totals['total'],
                $totals['paid'],
                $totals['due']
            );
        }

        $lines[] = '';
        $lines[] = Language::_('InvoiceExportPlugin.readme.files', true);
        if ($options['include_csv']) {
            $lines[] = '  ' . Language::_('InvoiceExportPlugin.readme.file_invoices', true);
        }
        if ($options['include_lines']) {
            $lines[] = '  ' . Language::_('InvoiceExportPlugin.readme.file_lines', true);
        }
        if ($options['include_checksums']) {
            $lines[] = '  ' . Language::_('InvoiceExportPlugin.readme.file_checksums', true);
        }
        if ($error_count) {
            $lines[] = '  ' . Language::_('InvoiceExportPlugin.readme.file_errors', true, $error_count);
        }
        $lines[] = '';
        $lines[] = Language::_('InvoiceExportPlugin.readme.footer', true, $this->pluginVersion());

        return implode("\r\n", $lines) . "\r\n";
    }

    private function rootFolder(InvoiceExportPeriod $period)
    {
        return 'invoices-' . $period->slug();
    }

    private function emptySummary()
    {
        return [
            'categories' => array_fill_keys(InvoiceExportOptions::CATEGORIES, 0),
            'currencies' => [],
        ];
    }

    private function addToSummary(array &$summary, $row, array $amounts)
    {
        if (!isset($summary['categories'][$row->category])) {
            $summary['categories'][$row->category] = 0;
        }
        $summary['categories'][$row->category]++;

        // Revenue totals only count issued invoices
        if (!in_array($row->category, ['paid', 'unpaid'], true)) {
            return;
        }
        $code = (string) $row->currency;
        if (!isset($summary['currencies'][$code])) {
            $summary['currencies'][$code] = ['count' => 0, 'subtotal' => 0.0, 'tax' => 0.0, 'total' => 0.0, 'paid' => 0.0, 'due' => 0.0];
        }
        $summary['currencies'][$code]['count']++;
        foreach (['subtotal', 'tax', 'total', 'paid', 'due'] as $key) {
            $summary['currencies'][$code][$key] += $amounts[$key];
        }
    }

    /**
     * Totals formatted with each currency's own format (e.g. "kr 1 234,50").
     */
    private function formatTotals(array $currencies)
    {
        $formatted = [];
        ksort($currencies);
        foreach ($currencies as $code => $totals) {
            $item = ['currency' => $code, 'count' => $totals['count']];
            foreach (['subtotal', 'tax', 'total', 'paid', 'due'] as $key) {
                $item[$key] = $this->money($totals[$key], $code);
                $item[$key . '_raw'] = round($totals[$key], 4);
            }
            $formatted[] = $item;
        }
        return $formatted;
    }

    private function money($amount, $currency)
    {
        try {
            $value = $this->currencyFormatter()->format($amount, $currency);
            if (is_string($value) && $value !== '') {
                return $value;
            }
        } catch (Throwable $e) {
            // Fall through to a plain format
        }
        return number_format((float) $amount, 2, '.', ' ') . ' ' . $currency;
    }

    private function currencyFormatter()
    {
        if (!isset($this->CurrencyFormat)) {
            Loader::loadHelpers($this, ['CurrencyFormat' => [Configure::get('Blesta.company_id')]]);
        }
        return $this->CurrencyFormat;
    }

    private function precision($currency, $company_id)
    {
        static $cache = [];
        $key = $company_id . ':' . $currency;
        if (!isset($cache[$key])) {
            $info = $this->Currencies->get($currency, $company_id);
            $cache[$key] = $info && isset($info->precision) ? (int) $info->precision : 2;
        }
        return $cache[$key];
    }

    private function quantity($qty, InvoiceExportCsv $csv)
    {
        // Whole quantities without decimals, fractional ones as-is
        return floor($qty) == $qty ? (string) (int) $qty : $csv->amount($qty, 4);
    }

    private function csvHeading($key)
    {
        return Language::_('InvoiceExportPlugin.csv.' . $key, true);
    }

    private function pluginVersion()
    {
        $config = json_decode((string) @file_get_contents(PLUGINDIR . 'invoice_export' . DS . 'config.json'), true);
        return isset($config['version']) ? 'v' . $config['version'] : '';
    }
}
