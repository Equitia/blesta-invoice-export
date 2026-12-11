<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'bootstrap.php';

/**
 * Stored export archives: database records + files under
 * {uploads_dir}/{company_id}/invoice_export/.
 */
class InvoiceExportArchives extends AppModel
{
    /** @var array company_id => storage path */
    private $dirs = [];

    public function __construct()
    {
        parent::__construct();
        Language::loadLang('invoice_export_plugin', null, PLUGINDIR . 'invoice_export' . DS . 'language' . DS);
        Loader::loadComponents($this, ['SettingsCollection']);
    }

    /**
     * Storage folder for a company's archives. Created on first use, with a
     * deny-all .htaccess in case the uploads directory is web-accessible.
     *
     * @param int $company_id
     * @return string|false Absolute path with trailing separator, false if not writable
     */
    public function storageDir($company_id)
    {
        $company_id = (int) $company_id;
        if (isset($this->dirs[$company_id])) {
            return $this->dirs[$company_id];
        }

        $dir = $this->storagePath($company_id);
        if ($dir === false) {
            return false;
        }

        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            return false;
        }
        if (!is_writable($dir)) {
            return false;
        }

        if (!file_exists($dir . '.htaccess')) {
            @file_put_contents($dir . '.htaccess', "Require all denied\nDeny from all\n");
        }
        if (!file_exists($dir . 'index.html')) {
            @file_put_contents($dir . 'index.html', '');
        }

        return $this->dirs[$company_id] = $dir;
    }

    /**
     * Where archives are stored (whether or not it exists yet).
     *
     * @param int $company_id
     * @return string|false
     */
    public function storagePath($company_id)
    {
        $setting = $this->SettingsCollection->fetchSystemSetting(null, 'uploads_dir');
        if (is_array($setting)) {
            $uploads = isset($setting['value']) ? (string) $setting['value'] : '';
        } else {
            $uploads = is_string($setting) ? $setting : '';
        }
        $uploads = trim($uploads);
        if ($uploads === '') {
            return false;
        }
        return rtrim($uploads, '/\\') . DS . (int) $company_id . DS . 'invoice_export' . DS;
    }

    /**
     * @param array $vars
     * @return int Archive ID
     */
    public function add(array $vars)
    {
        $fields = [
            'company_id', 'type', 'staff_id', 'label', 'period_start', 'period_end', 'options', 'summary',
            'file_name', 'download_name', 'file_size', 'sha256', 'invoice_count', 'error_count', 'date_added'
        ];
        $vars['date_added'] = gmdate('Y-m-d H:i:s');
        $this->Record->insert('invoice_export_archives', $vars, $fields);
        return (int) $this->Record->lastInsertId();
    }

    /**
     * @param int $archive_id
     * @param int $company_id
     * @return stdClass|false
     */
    public function get($archive_id, $company_id)
    {
        $archive = $this->baseQuery($company_id)
            ->where('invoice_export_archives.id', '=', (int) $archive_id)
            ->fetch();
        return $archive ? $this->format($archive) : false;
    }

    /**
     * @param int $company_id
     * @param int $limit
     * @return array
     */
    public function getList($company_id, $limit = 200)
    {
        $rows = $this->baseQuery($company_id)
            ->order(['invoice_export_archives.date_added' => 'DESC', 'invoice_export_archives.id' => 'DESC'])
            ->limit((int) $limit)
            ->fetchAll();
        return array_map([$this, 'format'], $rows);
    }

    /**
     * @param int $company_id
     * @return stdClass|false Most recent scheduled archive
     */
    public function getLastScheduled($company_id)
    {
        $archive = $this->baseQuery($company_id)
            ->where('invoice_export_archives.type', '=', 'scheduled')
            ->order(['invoice_export_archives.period_start' => 'DESC'])
            ->fetch();
        return $archive ? $this->format($archive) : false;
    }

    /**
     * Whether a scheduled archive already exists for a period.
     *
     * @param int $company_id
     * @param string $period_start_utc
     * @return bool
     */
    public function hasScheduled($company_id, $period_start_utc)
    {
        return (bool) $this->Record->select(['id'])
            ->from('invoice_export_archives')
            ->where('company_id', '=', (int) $company_id)
            ->where('type', '=', 'scheduled')
            ->where('period_start', '=', $period_start_utc)
            ->fetch();
    }

    /**
     * Absolute path of an archive's file, if it exists inside the storage folder.
     *
     * @param stdClass $archive
     * @return string|false
     */
    public function filePath($archive)
    {
        $dir = $this->storagePath($archive->company_id);
        if ($dir === false) {
            return false;
        }
        $path = $dir . basename((string) $archive->file_name);
        $real_dir = realpath($dir);
        $real_path = realpath($path);
        if ($real_dir === false || $real_path === false || strpos($real_path, $real_dir . DS) !== 0) {
            return false;
        }
        return is_file($real_path) ? $real_path : false;
    }

    /**
     * Delete an archive record and its file.
     *
     * @param int $archive_id
     * @param int $company_id
     * @return bool
     */
    public function delete($archive_id, $company_id)
    {
        $archive = $this->get($archive_id, $company_id);
        if (!$archive) {
            return false;
        }

        $path = $this->filePath($archive);
        if ($path) {
            @unlink($path);
        }

        $this->Record->from('invoice_export_archives')
            ->where('id', '=', (int) $archive->id)
            ->where('company_id', '=', (int) $company_id)
            ->delete();
        return true;
    }

    /**
     * Apply retention rules.
     *
     * @param int $company_id
     * @param int $manual_days Delete manual exports older than this (0 = keep)
     * @param int $scheduled_months Delete scheduled archives older than this (0 = keep)
     * @return int Number of archives deleted
     */
    public function prune($company_id, $manual_days, $scheduled_months)
    {
        $rules = [];
        if ((int) $manual_days > 0) {
            $rules['manual'] = gmdate('Y-m-d H:i:s', strtotime('-' . (int) $manual_days . ' days'));
        }
        if ((int) $scheduled_months > 0) {
            $rules['scheduled'] = gmdate('Y-m-d H:i:s', strtotime('-' . (int) $scheduled_months . ' months'));
        }

        $deleted = 0;
        foreach ($rules as $type => $cutoff) {
            $expired = $this->Record->select(['id'])
                ->from('invoice_export_archives')
                ->where('company_id', '=', (int) $company_id)
                ->where('type', '=', $type)
                ->where('date_added', '<', $cutoff)
                ->fetchAll();
            foreach ($expired as $row) {
                if ($this->delete($row->id, $company_id)) {
                    $deleted++;
                }
            }
        }
        return $deleted;
    }

    /**
     * Remove leftover temporary work folders (from interrupted exports) older than a day.
     *
     * @param int $company_id
     */
    public function cleanTemp($company_id)
    {
        $dir = $this->storagePath($company_id);
        if ($dir === false || !is_dir($dir)) {
            return;
        }
        foreach ((array) glob($dir . '.work-*', GLOB_ONLYDIR) as $work) {
            if (filemtime($work) < time() - 86400) {
                self::removeTree($work);
            }
        }
        foreach ((array) glob($dir . '*.zip.part') as $part) {
            if (filemtime($part) < time() - 86400) {
                @unlink($part);
            }
        }
    }

    /**
     * Recursively delete a folder created by this plugin.
     *
     * @param string $dir
     */
    public static function removeTree($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    private function baseQuery($company_id)
    {
        return $this->Record->select([
                'invoice_export_archives.*',
                'staff.first_name' => 'staff_first_name',
                'staff.last_name' => 'staff_last_name',
            ])
            ->from('invoice_export_archives')
            ->leftJoin('staff', 'staff.id', '=', 'invoice_export_archives.staff_id', false)
            ->where('invoice_export_archives.company_id', '=', (int) $company_id);
    }

    /**
     * @param stdClass $archive
     * @return stdClass
     */
    public function format($archive)
    {
        $archive->summary = json_decode((string) $archive->summary, true) ?: [];
        $archive->options = json_decode((string) $archive->options, true) ?: [];
        $archive->staff_name = trim($archive->staff_first_name . ' ' . $archive->staff_last_name);
        return $archive;
    }
}
