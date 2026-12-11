<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'bootstrap.php';

/**
 * Finds invoices for an export and produces their documents.
 *
 * Read-only: nothing here changes invoices, delivery records or caches.
 */
class InvoiceExportInvoices extends AppModel
{
    /** Date basis => invoices column */
    const BASIS_COLUMNS = ['billed' => 'date_billed', 'closed' => 'date_closed', 'due' => 'date_due'];

    /** @var array client_id => language code */
    private $client_languages = [];

    /** @var array|null Company settings (for the invoice cache mode) */
    private $company_settings = null;

    public function __construct()
    {
        parent::__construct();
        Language::loadLang('invoice_export_plugin', null, PLUGINDIR . 'invoice_export' . DS . 'language' . DS);
        Loader::loadModels($this, ['Invoices']);
        Loader::loadComponents($this, ['SettingsCollection']);
    }

    /**
     * Currency codes configured for the company.
     *
     * @param int $company_id
     * @return array
     */
    public function currencies($company_id)
    {
        Loader::loadModels($this, ['Currencies']);
        $codes = [];
        foreach ((array) $this->Currencies->getAll($company_id) as $currency) {
            if (isset($currency->code)) {
                $codes[] = (string) $currency->code;
            }
        }
        sort($codes);
        return array_values(array_unique($codes));
    }

    /**
     * Invoices in the period matching the options, each annotated with ->category.
     *
     * @param int $company_id
     * @param InvoiceExportPeriod $period
     * @param array $options Normalised options
     * @return array stdClass rows: invoices.* + client_* fields + category + number
     */
    public function fetchRows($company_id, InvoiceExportPeriod $period, array $options)
    {
        $column = 'invoices.' . self::BASIS_COLUMNS[$options['date_basis']];

        // Narrow by stored status in SQL; paid vs unpaid is decided in PHP (date_closed)
        $db_statuses = [];
        foreach ($options['statuses'] as $category) {
            $db_statuses[] = in_array($category, ['paid', 'unpaid'], true) ? 'active' : $category;
        }
        $db_statuses = array_values(array_unique($db_statuses));
        if (empty($db_statuses)) {
            return [];
        }

        $this->Record->select([
                'invoices.*',
                'clients.id_format' => 'client_id_format',
                'clients.id_value' => 'client_id_value',
                'contacts.first_name' => 'client_first_name',
                'contacts.last_name' => 'client_last_name',
                'contacts.company' => 'client_company',
                'contacts.email' => 'client_email',
                'contacts.country' => 'client_country',
            ])
            ->from('invoices')
            ->innerJoin('clients', 'clients.id', '=', 'invoices.client_id', false)
            ->innerJoin('client_groups', 'client_groups.id', '=', 'clients.client_group_id', false)
            ->innerJoin('contacts', 'contacts.client_id', '=', 'clients.id', false)
            ->where('contacts.contact_type', '=', 'primary')
            ->where('client_groups.company_id', '=', (int) $company_id)
            ->where($column, '>=', $period->startUtc())
            ->where($column, '<', $period->endUtc())
            ->where('invoices.status', 'in', $db_statuses);

        if ($options['currency'] !== '') {
            $this->Record->where('invoices.currency', '=', $options['currency']);
        }

        $rows = $this->Record->order([$column => 'ASC', 'invoices.id_value' => 'ASC', 'invoices.id' => 'ASC'])
            ->fetchAll();

        $matched = [];
        foreach ($rows as $row) {
            $row->category = self::categorize($row);
            if (!in_array($row->category, $options['statuses'], true)) {
                continue;
            }
            $row->number = $this->formatNumber($row->id_format, $row->id_value, $row->id);
            $row->client_number = $this->formatNumber($row->client_id_format, $row->client_id_value, $row->client_id);
            $row->client_name = self::clientName($row);
            $matched[] = $row;
        }
        return $matched;
    }

    /**
     * Export category of an invoice row.
     *
     * @param stdClass $row Needs status and date_closed
     * @return string paid|unpaid|void|proforma|draft|(raw status)
     */
    public static function categorize($row)
    {
        switch ($row->status) {
            case 'void':
            case 'draft':
            case 'proforma':
                return $row->status;
            case 'active':
                return empty($row->date_closed) ? 'unpaid' : 'paid';
        }
        return (string) $row->status;
    }

    /**
     * Name to show for a client: company if set, otherwise the contact name.
     *
     * @param stdClass $row
     * @return string
     */
    public static function clientName($row)
    {
        $company = trim((string) $row->client_company);
        if ($company !== '') {
            return $company;
        }
        return trim($row->client_first_name . ' ' . $row->client_last_name);
    }

    /**
     * Path-builder record for a row (+ the full invoice when loaded).
     *
     * @param stdClass $row
     * @param InvoiceExportPeriod $period Used for timezone conversion
     * @param stdClass|null $invoice Result of Invoices::get()
     * @return array
     */
    public function record($row, InvoiceExportPeriod $period, $invoice = null)
    {
        $number = $invoice && !empty($invoice->id_code) ? (string) $invoice->id_code : (string) $row->number;

        return [
            'id' => (int) $row->id,
            'number' => $number,
            'category' => $row->category,
            'currency' => (string) $row->currency,
            'client_number' => (string) $row->client_number,
            'client_name' => (string) $row->client_name,
            'dates' => [
                'billed' => $period->toLocal($row->date_billed),
                'due' => $period->toLocal($row->date_due),
                'closed' => $period->toLocal($row->date_closed),
            ],
        ];
    }

    /**
     * Full invoice (line items, taxes, totals).
     *
     * @param int $invoice_id
     * @return stdClass|false
     */
    public function get($invoice_id)
    {
        return $this->Invoices->get((int) $invoice_id);
    }

    /**
     * Money figures for an invoice. Uses Invoices::get() data when given, otherwise the
     * stored invoice columns (Blesta keeps subtotal/total/paid on the invoices table),
     * falling back to the model's calculators.
     *
     * @param stdClass $row
     * @param stdClass|null $invoice
     * @return array subtotal, tax, total, paid, due (floats)
     */
    public function amounts($row, $invoice = null)
    {
        $source = $invoice ?: $row;

        if (isset($source->total)) {
            $total = (float) $source->total;
        } else {
            $total = (float) $this->Invoices->getTotal($row->id);
        }
        if (isset($source->subtotal)) {
            $subtotal = (float) $source->subtotal;
        } else {
            $subtotal = (float) $this->Invoices->getSubtotal($row->id);
        }
        if (isset($source->paid)) {
            $paid = (float) $source->paid;
        } else {
            $paid = (float) $this->Invoices->getPaid($row->id);
        }
        $due = isset($source->due) ? (float) $source->due : max(0, $total - $paid);

        return [
            'subtotal' => $subtotal,
            'tax' => round($total - $subtotal, 4),
            'total' => $total,
            'paid' => $paid,
            'due' => $due,
        ];
    }

    /**
     * The invoice document, exactly as Blesta produces it.
     *
     * Order of preference:
     *  1. Blesta's invoice cache (Settings > Billing > Invoice Cache = "JSON + PDF"): the
     *     document as issued. Only when $prefer_cache is true.
     *  2. Render with the company's configured invoice template (same code path as the
     *     admin "download invoice" button, minus the HTTP output).
     *  3. Web requests only: capture the output of InvoiceDelivery::downloadInvoices().
     *
     * @param stdClass $row Invoice row (id, client_id)
     * @param bool $prefer_cache
     * @return array ['data' => string|null, 'extension' => 'pdf'|'html', 'source' => 'cache'|'render', 'error' => string|null]
     */
    public function document($row, $prefer_cache)
    {
        $errors = [];

        if ($prefer_cache && $this->cacheEnabled()) {
            try {
                $data = $this->fromCache($row->id, $row->client_id);
                if ($data !== null) {
                    return $this->result($data, 'cache');
                }
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }

        try {
            $data = $this->renderWithTemplate($row->id);
            if ($data !== null) {
                return $this->result($data, 'render');
            }
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }

        try {
            $data = $this->renderWithDownload($row->id);
            if ($data !== null) {
                return $this->result($data, 'render');
            }
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }

        $message = Language::_('InvoiceExportPlugin.!error.document', true);
        if ($errors) {
            $message .= ' (' . implode('; ', array_unique($errors)) . ')';
        }
        return ['data' => null, 'extension' => 'pdf', 'source' => null, 'error' => $message];
    }

    /**
     * @return bool Whether the company caches invoice PDFs
     */
    private function cacheEnabled()
    {
        if (!method_exists($this->Invoices, 'fetchCache')) {
            return false;
        }
        $settings = $this->companySettings();
        return isset($settings['inv_cache']) && strpos((string) $settings['inv_cache'], 'pdf') !== false;
    }

    private function fromCache($invoice_id, $client_id)
    {
        $data = $this->Invoices->fetchCache((int) $invoice_id, 'pdf', $this->clientLanguage($client_id));
        if (is_resource($data)) {
            $data = stream_get_contents($data);
        }
        return is_string($data) && $data !== '' ? $data : null;
    }

    /**
     * Render through InvoiceDelivery's own document builder and fetch() the bytes.
     * Those builder methods are not public, hence reflection; any mismatch in a
     * future Blesta version throws and we fall through to the next strategy.
     */
    private function renderWithTemplate($invoice_id)
    {
        if (!class_exists('ReflectionMethod')) {
            return null;
        }
        $delivery = $this->delivery();

        $call = function ($method, array $args) use ($delivery) {
            $reflection = new ReflectionMethod($delivery, $method);
            $reflection->setAccessible(true);
            return $reflection->invokeArgs($delivery, $args);
        };

        if (method_exists($delivery, 'primeCompany')) {
            $call('primeCompany', []);
        }

        $invoices = $call('getInvoices', [[(int) $invoice_id], true]);
        if (empty($invoices)) {
            return null;
        }

        $document = $call('buildInvoices', [$invoices, true, null]);
        if (!is_object($document) || !method_exists($document, 'fetch')) {
            return null;
        }

        $data = $document->fetch();
        return is_string($data) && $data !== '' ? $data : null;
    }

    /**
     * Last resort for web requests: run the public download method and capture its output.
     * Never used from cron (CLI), where the PDF library refuses to "send" a download.
     */
    private function renderWithDownload($invoice_id)
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return null;
        }

        $delivery = $this->delivery();
        $level = ob_get_level();
        ob_start();
        try {
            $delivery->downloadInvoices([(int) $invoice_id]);
        } finally {
            $data = (string) ob_get_contents();
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            foreach ([
                'Content-Type', 'Content-Disposition', 'Content-Length', 'Content-Transfer-Encoding',
                'Content-Description', 'Cache-Control', 'Pragma', 'Expires', 'Last-Modified', 'Accept-Ranges'
            ] as $header) {
                header_remove($header);
            }
        }

        return $data !== '' ? $data : null;
    }

    private function result($data, $source)
    {
        $extension = strncmp($data, '%PDF', 4) === 0 ? 'pdf' : 'html';
        return ['data' => $data, 'extension' => $extension, 'source' => $source, 'error' => null];
    }

    private function delivery()
    {
        if (!isset($this->InvoiceDelivery)) {
            Loader::loadComponents($this, ['InvoiceDelivery']);
        }
        return $this->InvoiceDelivery;
    }

    private function companySettings()
    {
        if ($this->company_settings === null) {
            $this->company_settings = (array) $this->SettingsCollection->fetchSettings(
                null,
                Configure::get('Blesta.company_id')
            );
        }
        return $this->company_settings;
    }

    private function clientLanguage($client_id)
    {
        $client_id = (int) $client_id;
        if (!array_key_exists($client_id, $this->client_languages)) {
            $settings = (array) $this->SettingsCollection->fetchClientSettings($client_id);
            $this->client_languages[$client_id] = isset($settings['language']) ? $settings['language'] : null;
        }
        return $this->client_languages[$client_id];
    }

    /**
     * Apply Blesta's "{num}" style ID format.
     */
    private function formatNumber($format, $value, $fallback)
    {
        $tag = '{num}';
        $keys = Configure::get('Blesta.replacement_keys');
        if (is_array($keys) && isset($keys['invoices']['ID_VALUE_TAG'])) {
            $tag = $keys['invoices']['ID_VALUE_TAG'];
        }
        if ($format === null || $format === '') {
            return (string) ($value !== null ? $value : $fallback);
        }
        return str_replace($tag, (string) $value, (string) $format);
    }
}
