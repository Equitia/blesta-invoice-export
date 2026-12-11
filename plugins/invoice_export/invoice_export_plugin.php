<?php
require_once dirname(__FILE__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'bootstrap.php';

/**
 * Invoice Export plugin handler.
 *
 * Supports Blesta 5.x (default admin theme) and Blesta 6.x (Paradigm admin theme).
 *
 * @link https://github.com/Equitia/blesta-plugin-invoice-export
 * @license MIT
 */
class InvoiceExportPlugin extends Plugin
{
    /** Cron task key: daily housekeeping + scheduled monthly archive */
    const CRON_KEY = 'invoice_export_daily';

    public function __construct()
    {
        Language::loadLang('invoice_export_plugin', null, dirname(__FILE__) . DS . 'language' . DS);
        $this->loadConfig(dirname(__FILE__) . DS . 'config.json');
        Loader::loadComponents($this, ['Input']);
    }

    /**
     * {@inheritdoc}
     */
    public function install($plugin_id)
    {
        if (!class_exists('ZipArchive')) {
            $this->Input->setErrors([
                'zip' => ['missing' => Language::_('InvoiceExportPlugin.!error.zip_missing', true)]
            ]);
            return;
        }

        if (!isset($this->Record)) {
            Loader::loadComponents($this, ['Record']);
        }

        try {
            $this->Record
                ->setField('company_id', ['type' => 'int', 'size' => 10, 'unsigned' => true])
                ->setField('name', ['type' => 'varchar', 'size' => 64])
                ->setField('value', ['type' => 'text', 'is_null' => true, 'default' => null])
                ->setKey(['company_id', 'name'], 'primary')
                ->create('invoice_export_settings', true);

            $this->Record
                ->setField('id', ['type' => 'int', 'size' => 10, 'unsigned' => true, 'auto_increment' => true])
                ->setField('company_id', ['type' => 'int', 'size' => 10, 'unsigned' => true])
                ->setField('type', ['type' => 'varchar', 'size' => 16, 'default' => 'manual'])
                ->setField('staff_id', ['type' => 'int', 'size' => 10, 'unsigned' => true, 'is_null' => true, 'default' => null])
                ->setField('label', ['type' => 'varchar', 'size' => 64])
                ->setField('period_start', ['type' => 'datetime'])
                ->setField('period_end', ['type' => 'datetime'])
                ->setField('options', ['type' => 'text', 'is_null' => true, 'default' => null])
                ->setField('summary', ['type' => 'text', 'is_null' => true, 'default' => null])
                ->setField('file_name', ['type' => 'varchar', 'size' => 255])
                ->setField('download_name', ['type' => 'varchar', 'size' => 255])
                ->setField('file_size', ['type' => 'bigint', 'size' => 20, 'unsigned' => true, 'default' => 0])
                ->setField('sha256', ['type' => 'char', 'size' => 64, 'default' => ''])
                ->setField('invoice_count', ['type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0])
                ->setField('error_count', ['type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0])
                ->setField('date_added', ['type' => 'datetime'])
                ->setKey(['id'], 'primary')
                ->setKey(['company_id', 'date_added'], 'index')
                ->setKey(['company_id', 'type', 'period_start'], 'index')
                ->create('invoice_export_archives', true);
        } catch (Exception $e) {
            $this->Input->setErrors([
                'db' => ['create' => Language::_('InvoiceExportPlugin.!error.db', true, $e->getMessage())]
            ]);
            return;
        }

        $this->addCronTask();
    }

    /**
     * {@inheritdoc}
     */
    public function upgrade($current_version, $plugin_id)
    {
        // 1.0.0 is the first release. Future migrations go here, each gated with
        // version_compare($current_version, 'x.y.z', '<').

        // Make sure the cron task exists for this company (idempotent)
        $this->addCronTask();
    }

    /**
     * {@inheritdoc}
     *
     * Archive files on disk are intentionally kept: they are business records.
     * Remove {uploads}/{company_id}/invoice_export/ manually if you no longer need them.
     */
    public function uninstall($plugin_id, $last_instance)
    {
        if (!isset($this->Record)) {
            Loader::loadComponents($this, ['Record']);
        }
        Loader::loadModels($this, ['CronTasks']);
        $company_id = Configure::get('Blesta.company_id');

        $run = $this->CronTasks->getTaskRunByKey(self::CRON_KEY, 'invoice_export', false, 'plugin');
        if ($run) {
            $this->CronTasks->deleteTaskRun($run->task_run_id);
        }

        if ($last_instance) {
            $task = $this->CronTasks->getByKey(self::CRON_KEY, 'invoice_export', 'plugin');
            if ($task) {
                $this->CronTasks->deleteTask($task->id, 'plugin', 'invoice_export');
            }

            try {
                $this->Record->drop('invoice_export_settings', true);
                $this->Record->drop('invoice_export_archives', true);
            } catch (Exception $e) {
                // Nothing left to clean up
            }
            return;
        }

        try {
            $this->Record->from('invoice_export_settings')->where('company_id', '=', $company_id)->delete();
            $this->Record->from('invoice_export_archives')->where('company_id', '=', $company_id)->delete();
        } catch (Exception $e) {
            // Tables already gone
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getActions()
    {
        $action = [
            'action' => 'nav_secondary_staff',
            'uri' => 'plugin/invoice_export/admin_main/',
            'name' => 'InvoiceExportPlugin.nav.billing',
            'options' => ['parent' => 'billing/'],
        ];

        if (InvoiceExportCompat::isParadigm()) {
            $action['icon'] = 'bi bi-file-earmark-zip';
        }

        return [$action];
    }

    /**
     * {@inheritdoc}
     *
     * Attached to Blesta's core Billing permission group, so it appears under
     * Staff > Groups > Billing.
     */
    public function getPermissions()
    {
        return [
            [
                'group_alias' => 'admin_billing',
                'name' => Language::_('InvoiceExportPlugin.permission.admin_main', true),
                'alias' => 'invoice_export.admin_main',
                'action' => '*',
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function cron($key)
    {
        if ($key !== self::CRON_KEY) {
            return [];
        }

        Loader::loadModels($this, ['InvoiceExport.InvoiceExportExporter']);
        return $this->InvoiceExportExporter->runScheduled(Configure::get('Blesta.company_id'));
    }

    /**
     * Register the daily cron task (global definition + this company's run). Idempotent.
     */
    private function addCronTask()
    {
        Loader::loadModels($this, ['CronTasks']);

        $task = $this->CronTasks->getByKey(self::CRON_KEY, 'invoice_export', 'plugin');
        $task_id = $task ? $task->id : $this->CronTasks->add([
            'key' => self::CRON_KEY,
            'task_type' => 'plugin',
            'dir' => 'invoice_export',
            'name' => 'InvoiceExportPlugin.cron.daily_name',
            'description' => 'InvoiceExportPlugin.cron.daily_desc',
            'is_lang' => 1,
            'type' => 'time',
        ]);

        if (!$task_id) {
            return;
        }

        $run = $this->CronTasks->getTaskRunByKey(self::CRON_KEY, 'invoice_export', false, 'plugin');
        if (!$run) {
            $this->CronTasks->addTaskRun($task_id, ['time' => InvoiceExportOptions::CRON_TIME, 'enabled' => 1]);
        }
    }
}
