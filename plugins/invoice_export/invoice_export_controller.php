<?php
require_once dirname(__FILE__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'bootstrap.php';

/**
 * Base controller for the Invoice Export plugin.
 */
class InvoiceExportController extends AppController
{
    /** @var InvoiceExportUi */
    protected $ui;

    public function preAction()
    {
        // The dispatcher points both view and structure at the plugin folder; keep Blesta's own
        // admin layout (same as the stock CMS/Download Manager plugins on 5.13 and 6.0)
        $this->structure->setDefaultView(APPDIR);
        parent::preAction();

        // Render this plugin's views from plugins/invoice_export/views/default/
        $this->view->view = 'default';

        Language::loadLang('invoice_export_plugin', null, PLUGINDIR . 'invoice_export' . DS . 'language' . DS);
        $this->helpers(['Form', 'Html', 'Widget']);

        $this->ui = new InvoiceExportUi(InvoiceExportCompat::isParadigm(), InvoiceExportCompat::version());
        $this->set('ui', $this->ui);
        $this->set('plugin_version', $this->pluginVersion());
    }

    /**
     * @return int|null Logged-in staff ID
     */
    protected function staffId()
    {
        $staff_id = $this->Session->read('blesta_staff_id');
        return $staff_id ? (int) $staff_id : null;
    }

    /**
     * @return string
     */
    protected function pluginVersion()
    {
        $config = json_decode((string) @file_get_contents(PLUGINDIR . 'invoice_export' . DS . 'config.json'), true);
        return isset($config['version']) ? (string) $config['version'] : '';
    }

    /**
     * Human-readable file size.
     *
     * @param int $bytes
     * @return string
     */
    public static function formatBytes($bytes)
    {
        $bytes = (float) $bytes;
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }
        return ($i === 0 ? (int) $bytes : number_format($bytes, $bytes < 10 ? 1 : 0)) . ' ' . $units[$i];
    }
}
