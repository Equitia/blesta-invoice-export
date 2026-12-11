<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'bootstrap.php';

/**
 * Per-company plugin settings (key/value, JSON for structured values).
 */
class InvoiceExportSettings extends AppModel
{
    /** Settings and their defaults */
    const DEFAULTS = [
        'defaults' => null,            // JSON: saved export options (InvoiceExportOptions::persistable)
        'schedule_enabled' => '0',     // '1' to create a monthly archive automatically
        'schedule_day' => '1',         // Day of month (1-28) the previous month is archived
        'schedule_last_period' => '',  // Last month (Y-m) handled by the scheduler
        'retain_manual_days' => '30',  // Delete manual exports after N days (0 = keep)
        'retain_scheduled_months' => '0', // Delete scheduled archives after N months (0 = keep)
    ];

    public function __construct()
    {
        parent::__construct();
        Language::loadLang('invoice_export_plugin', null, PLUGINDIR . 'invoice_export' . DS . 'language' . DS);
    }

    /**
     * @param int $company_id
     * @return array name => value, with defaults filled in
     */
    public function getAll($company_id)
    {
        $values = self::DEFAULTS;
        $rows = $this->Record->select(['name', 'value'])
            ->from('invoice_export_settings')
            ->where('company_id', '=', (int) $company_id)
            ->fetchAll();

        foreach ($rows as $row) {
            if (array_key_exists($row->name, $values)) {
                $values[$row->name] = $row->value;
            }
        }
        return $values;
    }

    /**
     * @param int $company_id
     * @param string $name
     * @return string|null
     */
    public function get($company_id, $name)
    {
        $all = $this->getAll($company_id);
        return isset($all[$name]) ? $all[$name] : null;
    }

    /**
     * @param int $company_id
     * @param array $values name => scalar value (unknown names are ignored)
     */
    public function set($company_id, array $values)
    {
        foreach ($values as $name => $value) {
            if (!array_key_exists($name, self::DEFAULTS)) {
                continue;
            }
            $value = $value === null ? null : (string) $value;
            $this->Record
                ->duplicate('value', '=', $value)
                ->insert('invoice_export_settings', [
                    'company_id' => (int) $company_id,
                    'name' => $name,
                    'value' => $value,
                ]);
        }
    }

    /**
     * Saved export defaults, normalised (the period is filled in by the caller).
     *
     * @param int $company_id
     * @return array
     */
    public function getExportDefaults($company_id)
    {
        $stored = json_decode((string) $this->get($company_id, 'defaults'), true);
        return InvoiceExportOptions::normalize([], is_array($stored) ? $stored : []);
    }

    /**
     * @param int $company_id
     * @param array $options Normalised options
     */
    public function saveExportDefaults($company_id, array $options)
    {
        $this->set($company_id, ['defaults' => json_encode(InvoiceExportOptions::persistable($options))]);
    }

    /**
     * Validate and save the schedule form.
     *
     * @param int $company_id
     * @param array $vars
     * @return array The values saved
     */
    public function saveSchedule($company_id, array $vars)
    {
        $clamp = function ($value, $min, $max, $default) {
            if (!is_numeric($value)) {
                return $default;
            }
            return (string) max($min, min($max, (int) $value));
        };

        $values = [
            'schedule_enabled' => !empty($vars['schedule_enabled']) ? '1' : '0',
            'schedule_day' => $clamp(isset($vars['schedule_day']) ? $vars['schedule_day'] : 1, 1, 28, '1'),
            'retain_manual_days' => $clamp(
                isset($vars['retain_manual_days']) ? $vars['retain_manual_days'] : 30,
                0,
                3650,
                '30'
            ),
            'retain_scheduled_months' => $clamp(
                isset($vars['retain_scheduled_months']) ? $vars['retain_scheduled_months'] : 0,
                0,
                1200,
                '0'
            ),
        ];

        $this->set($company_id, $values);
        return $values;
    }
}
