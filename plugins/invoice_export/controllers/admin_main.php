<?php
/**
 * Invoice Export: Billing > Invoice Export.
 *
 * Routes (all staff-only, gated by the "invoice_export.admin_main" permission):
 *   admin_main/            Export form (GET), build export (POST)
 *   admin_main/preview/    Live preview (AJAX POST, JSON)
 *   admin_main/archives/   Stored exports
 *   admin_main/download/N  Download archive N
 *   admin_main/delete/     Delete an archive (POST)
 *   admin_main/schedule/   Monthly archive + retention settings
 */
class AdminMain extends InvoiceExportController
{
    public function preAction()
    {
        parent::preAction();
        $this->requireLogin();

        Language::loadLang('admin_main', null, PLUGINDIR . 'invoice_export' . DS . 'language' . DS);
        $this->uses([
            'InvoiceExport.InvoiceExportExporter',
            'InvoiceExport.InvoiceExportInvoices',
            'InvoiceExport.InvoiceExportArchives',
            'InvoiceExport.InvoiceExportSettings',
        ]);

        $this->structure->set('page_title', Language::_('AdminMain.page_title', true));
        $this->set('urls', $this->urls());
    }

    /**
     * Export form; POST builds the export (or saves defaults).
     */
    public function index()
    {
        $options = $this->InvoiceExportExporter->initialOptions($this->company_id);

        if (!empty($this->post)) {
            $options = InvoiceExportOptions::normalize($this->post, $options, true);
            $do = isset($this->post['do']) ? $this->post['do'] : 'export';

            if ($do === 'save_defaults') {
                $this->InvoiceExportSettings->saveExportDefaults($this->company_id, $options);
                $this->flashMessage('message', Language::_('AdminMain.!success.defaults_saved', true), null, false);
                $this->redirect($this->urls()['index']);
            }

            $archive_id = $this->InvoiceExportExporter->export(
                $this->company_id,
                $options,
                'manual',
                $this->staffId()
            );
            if ($archive_id) {
                $this->redirect($this->urls()['archives'] . '?ready=' . (int) $archive_id);
            }

            $this->setMessage('error', $this->InvoiceExportExporter->errors(), false, null, false);
        }

        $timezone = $this->InvoiceExportExporter->timezone($this->company_id);
        $preview = $this->InvoiceExportExporter->preview($this->company_id, $options);

        $this->set('tabs', $this->tabs('export'));
        $this->set('options', $options);
        $this->set('currencies', $this->InvoiceExportInvoices->currencies($this->company_id));
        $this->set('presets', InvoiceExportPeriod::presets($timezone));
        $this->set('years', $this->years($timezone));
        $this->set('months', $this->months());
        $this->set('category_labels', InvoiceExportExporter::categoryLabels());
        $this->set('basis_labels', $this->basisLabels());
        $this->set('folder_labels', $this->folderLabels());
        $this->set('tokens', InvoiceExportOptions::FILENAME_TOKENS);
        $this->set('preview_html', $this->renderPreview($preview, $options));
        $this->set('timezone', $timezone);
    }

    /**
     * AJAX: preview for the current form state.
     */
    public function preview()
    {
        if (!$this->isAjax() || empty($this->post)) {
            $this->redirect($this->urls()['index']);
        }

        $options = InvoiceExportOptions::normalize(
            $this->post,
            $this->InvoiceExportExporter->initialOptions($this->company_id),
            true
        );
        $preview = $this->InvoiceExportExporter->preview($this->company_id, $options);

        $this->outputAsJson([
            'ok' => $preview['ok'],
            'html' => $this->renderPreview($preview, $options),
            'categories' => $preview['ok'] ? $preview['categories'] : null,
        ]);
        return false;
    }

    /**
     * Stored exports.
     */
    public function archives()
    {
        $archives = $this->InvoiceExportArchives->getList($this->company_id);
        foreach ($archives as $archive) {
            $archive->available = (bool) $this->InvoiceExportArchives->filePath($archive);
            $archive->size_label = self::formatBytes($archive->file_size);
        }

        $ready = null;
        if (!empty($this->get['ready'])) {
            $ready = $this->InvoiceExportArchives->get((int) $this->get['ready'], $this->company_id);
            if ($ready) {
                $ready->size_label = self::formatBytes($ready->file_size);
            }
        }

        $settings = $this->InvoiceExportSettings->getAll($this->company_id);

        $this->set('tabs', $this->tabs('archives'));
        $this->set('archives', $archives);
        $this->set('ready', $ready);
        $this->set('settings', $settings);
        $this->set('category_labels', InvoiceExportExporter::categoryLabels());
        $this->set('timezone', InvoiceExportPeriod::timezone($this->InvoiceExportExporter->timezone($this->company_id)));
    }

    /**
     * Stream a stored archive.
     */
    public function download()
    {
        $archive = isset($this->get[0])
            ? $this->InvoiceExportArchives->get((int) $this->get[0], $this->company_id)
            : false;

        if (!$archive) {
            $this->flashMessage('error', Language::_('AdminMain.!error.not_found', true), null, false);
            $this->redirect($this->urls()['archives']);
        }

        $path = $this->InvoiceExportArchives->filePath($archive);
        if (!$path) {
            $this->flashMessage('error', Language::_('AdminMain.!error.file_missing', true), null, false);
            $this->redirect($this->urls()['archives']);
        }

        $name = InvoiceExportPathBuilder::sanitize($archive->download_name, 150);
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    /**
     * Delete a stored archive (POST).
     */
    public function delete()
    {
        if (!empty($this->post['id'])) {
            if ($this->InvoiceExportArchives->delete((int) $this->post['id'], $this->company_id)) {
                $this->flashMessage('message', Language::_('AdminMain.!success.deleted', true), null, false);
            } else {
                $this->flashMessage('error', Language::_('AdminMain.!error.not_found', true), null, false);
            }
        }
        $this->redirect($this->urls()['archives']);
    }

    /**
     * Monthly archive + retention settings.
     */
    public function schedule()
    {
        if (!empty($this->post)) {
            $this->InvoiceExportSettings->saveSchedule($this->company_id, $this->post);
            $this->flashMessage('message', Language::_('AdminMain.!success.schedule_saved', true), null, false);
            $this->redirect($this->urls()['schedule']);
        }

        $settings = $this->InvoiceExportSettings->getAll($this->company_id);
        $timezone = $this->InvoiceExportExporter->timezone($this->company_id);

        $this->set('tabs', $this->tabs('schedule'));
        $this->set('settings', $settings);
        $this->set('timezone', $timezone);
        $this->set('next_run', $this->nextRun($settings, $timezone));
        $this->set('last_scheduled', $this->InvoiceExportArchives->getLastScheduled($this->company_id));
        $this->set('health', $this->health($timezone));
        $this->set('cron_time', substr(InvoiceExportOptions::CRON_TIME, 0, 5));
    }

    /**
     * When the next scheduled archive will be made, and for which month.
     *
     * @return array|null ['date' => Y-m-d, 'month' => Y-m]
     */
    private function nextRun(array $settings, $timezone)
    {
        if ($settings['schedule_enabled'] !== '1') {
            return null;
        }
        $tz = InvoiceExportPeriod::timezone($timezone);
        $now = new DateTimeImmutable('now', $tz);
        $day = (int) $settings['schedule_day'];
        $previous = InvoiceExportPeriod::previousMonth($timezone)->slug();

        $done = $settings['schedule_last_period'] === $previous
            || $this->InvoiceExportArchives->hasScheduled(
                $this->company_id,
                InvoiceExportPeriod::previousMonth($timezone)->startUtc()
            );

        if (!$done && (int) $now->format('j') >= $day) {
            return ['date' => $now->format('Y-m-d'), 'month' => $previous, 'pending' => true];
        }

        $this_month_run = new DateTimeImmutable($now->format('Y-m-') . sprintf('%02d', $day), $tz);
        $run = (!$done && $this_month_run >= $now->setTime(0, 0)) ? $this_month_run : $this_month_run->modify('+1 month');

        return [
            'date' => $run->format('Y-m-d'),
            'month' => $run->modify('first day of previous month')->format('Y-m'),
            'pending' => false,
        ];
    }

    /**
     * Environment checks shown on the Schedule tab.
     */
    private function health($timezone)
    {
        $path = $this->InvoiceExportArchives->storagePath($this->company_id);
        $writable = $this->InvoiceExportArchives->storageDir($this->company_id) !== false;

        Loader::loadComponents($this, ['SettingsCollection']);
        $settings = (array) $this->SettingsCollection->fetchSettings(null, $this->company_id);
        $cache = isset($settings['inv_cache']) ? (string) $settings['inv_cache'] : '';

        return [
            'storage_path' => $path ?: '',
            'storage_writable' => $writable,
            'zip' => class_exists('ZipArchive'),
            'cache_pdf' => strpos($cache, 'pdf') !== false,
            'timezone' => $timezone,
            'version' => $this->ui->version,
        ];
    }

    private function renderPreview(array $preview, array $options)
    {
        return $this->partial('admin_main_preview', [
            'preview' => $preview,
            'options' => $options,
            'category_labels' => InvoiceExportExporter::categoryLabels(),
            'basis_labels' => $this->basisLabels(),
            'ui' => $this->ui,
        ]);
    }

    private function tabs($current)
    {
        $tabs = [];
        foreach (['export' => 'index', 'archives' => 'archives', 'schedule' => 'schedule'] as $tab => $url) {
            $tabs[] = [
                'name' => Language::_('AdminMain.tab.' . $tab, true),
                'current' => $current === $tab,
                'attributes' => ['href' => $this->urls()[$url]],
            ];
        }
        return $tabs;
    }

    private function urls()
    {
        $base = $this->base_uri . 'plugin/invoice_export/admin_main/';
        return [
            'index' => $base,
            'preview' => $base . 'preview/',
            'archives' => $base . 'archives/',
            'download' => $base . 'download/',
            'delete' => $base . 'delete/',
            'schedule' => $base . 'schedule/',
        ];
    }

    private function years($timezone)
    {
        $current = (int) (new DateTimeImmutable('now', InvoiceExportPeriod::timezone($timezone)))->format('Y');
        $years = [];
        for ($year = $current; $year >= $current - 10; $year--) {
            $years[$year] = $year;
        }
        return $years;
    }

    private function months()
    {
        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[$m] = Language::_('AdminMain.month.' . $m, true);
        }
        return $months;
    }

    private function basisLabels()
    {
        $labels = [];
        foreach (InvoiceExportOptions::DATE_BASES as $basis) {
            $labels[$basis] = Language::_('InvoiceExportPlugin.basis.' . $basis, true);
        }
        return $labels;
    }

    private function folderLabels()
    {
        $labels = ['' => Language::_('AdminMain.option.folder_none', true)];
        foreach (InvoiceExportOptions::FOLDER_KEYS as $key) {
            $labels[$key] = Language::_('InvoiceExportPlugin.folder.' . $key, true);
        }
        return $labels;
    }
}
