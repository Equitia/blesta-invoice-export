<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'bootstrap.php';

/**
 * Settings > Company > Plugins > Invoice Export > Manage.
 *
 * Embedded by Blesta (not routed), so it uses $this->parent and returns its HTML.
 * Everything lives on the plugin's own page; this just points there.
 */
class AdminManagePlugin extends AppController
{
    public function index()
    {
        $this->parent->requireLogin();
        Language::loadLang('admin_manage_plugin', null, PLUGINDIR . 'invoice_export' . DS . 'language' . DS);
        $this->parent->structure->set('page_title', Language::_('AdminManagePlugin.page_title', true));

        $this->helpers(['Html', 'Widget']);
        $this->view->setView(null, 'InvoiceExport.default');

        return $this->partial('admin_manage_plugin', [
            'url' => $this->base_uri . 'plugin/invoice_export/admin_main/',
            'ui' => new InvoiceExportUi(InvoiceExportCompat::isParadigm(), InvoiceExportCompat::version()),
        ]);
    }
}
