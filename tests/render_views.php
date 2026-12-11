<?php
/**
 * Renders every admin view with minimal stand-ins for Blesta's View/Form/Html/Widget
 * helpers, in both Blesta 5 (default theme) and Blesta 6 (Paradigm) modes.
 *
 * Purpose: catch PHP errors/notices in .pdt templates on every supported PHP version
 * (CI), and produce static pages for a visual check.
 *
 *   php tests/render_views.php                 # smoke test only
 *   php tests/render_views.php out/ ../assets  # also write HTML pages
 *
 * The stand-ins only mimic the helper method signatures; real rendering happens in Blesta.
 */
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

if (!defined('DS')) {
    define('DS', DIRECTORY_SEPARATOR);
}
$root = dirname(__DIR__) . '/plugins/invoice_export/';
require $root . 'lib/bootstrap.php';

$out_dir = isset($argv[1]) ? rtrim($argv[1], '/') . '/' : null;
$assets = isset($argv[2]) ? rtrim($argv[2], '/') . '/' : '';

class Language
{
    public static $lang = [];

    public static function load($file)
    {
        $lang = [];
        include $file;
        self::$lang = array_merge(self::$lang, $lang);
    }

    public static function _($key, $return = false)
    {
        if (!array_key_exists($key, self::$lang)) {
            throw new RuntimeException('Missing language key: ' . $key);
        }
        $args = array_slice(func_get_args(), 2);
        $text = $args ? vsprintf(self::$lang[$key], $args) : self::$lang[$key];
        if ($return) {
            return $text;
        }
        echo $text;
    }
}
foreach (glob($root . 'language/en_us/*.php') as $file) {
    Language::load($file);
}

class StubHtml
{
    public function safe($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

class StubForm
{
    private function attrs(array $attributes)
    {
        $out = '';
        foreach ($attributes as $key => $value) {
            $out .= ' ' . $key . '="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '"';
        }
        return $out;
    }

    public function create($action = null, array $attributes = [])
    {
        echo '<form method="post" action="' . htmlspecialchars((string) $action) . '"' . $this->attrs($attributes) . '>'
            . '<input type="hidden" name="_csrf_token" value="stub">';
    }

    public function end()
    {
        echo '</form>';
    }

    public function fieldSelect($name, array $options = [], $selected = null, array $attributes = [])
    {
        echo '<select name="' . $name . '"' . $this->attrs($attributes) . '>';
        foreach ($options as $value => $label) {
            $is = (string) $value === (string) $selected ? ' selected' : '';
            echo '<option value="' . htmlspecialchars((string) $value) . '"' . $is . '>' . htmlspecialchars((string) $label) . '</option>';
        }
        echo '</select>';
    }

    public function fieldCheckbox($name, $value = null, $checked = false, array $attributes = [])
    {
        echo '<input type="checkbox" name="' . $name . '" value="' . htmlspecialchars((string) $value) . '"'
            . ($checked ? ' checked' : '') . $this->attrs($attributes) . '>';
    }

    public function fieldRadio($name, $value = null, $checked = false, array $attributes = [])
    {
        echo '<input type="radio" name="' . $name . '" value="' . htmlspecialchars((string) $value) . '"'
            . ($checked ? ' checked' : '') . $this->attrs($attributes) . '>';
    }

    public function fieldHidden($name, $value = null, array $attributes = [])
    {
        echo '<input type="hidden" name="' . $name . '" value="' . htmlspecialchars((string) $value) . '"' . $this->attrs($attributes) . '>';
    }
}

class StubWidget
{
    public $paradigm;
    private $links = [];
    private $body = true;
    private $styles = [];

    public function __construct($paradigm)
    {
        $this->paradigm = $paradigm;
    }

    public function clear()
    {
        $this->links = [];
        $this->body = true;
        $this->styles = [];
    }

    public function setStyleSheet($path, array $attributes = [])
    {
        $this->styles[] = $path;
    }

    public function setLinks(array $links)
    {
        $this->links = $links;
    }

    public function setBodyWrapper($wrap)
    {
        $this->body = (bool) $wrap;
    }

    public function create($title = null, array $attributes = [], $render = null)
    {
        foreach ($this->styles as $style) {
            echo '<link rel="stylesheet" href="' . htmlspecialchars($style) . '">';
        }
        if ($this->paradigm) {
            echo '<section class="card mb-4"><div class="card-header"><h5 class="mb-0">' . htmlspecialchars((string) $title) . '</h5></div><div class="card-content">';
            if ($this->links) {
                echo '<ul class="nav nav-tabs px-3 pt-2">';
                foreach ($this->links as $link) {
                    echo '<li class="nav-item"><a class="nav-link' . (!empty($link['current']) ? ' active' : '') . '" href="#">' . htmlspecialchars($link['name']) . '</a></li>';
                }
                echo '</ul>';
            }
            if ($this->body) {
                echo '<div class="card-body">';
            }
        } else {
            echo '<div class="common_box"><div class="common_box_header"><h2>' . htmlspecialchars((string) $title) . '</h2></div><div class="common_box_inner"><div class="common_box_content">';
            if ($this->links) {
                echo '<div class="tab_content"><ul class="tabs nav nav-tabs">';
                foreach ($this->links as $link) {
                    echo '<li class="nav-item"><a class="nav-link' . (!empty($link['current']) ? ' active' : '') . '" href="#">' . htmlspecialchars($link['name']) . '</a></li>';
                }
                echo '</ul></div>';
            }
        }
    }

    public function footer()
    {
        if ($this->body) {
            echo '</div>';
        }
        echo '<div class="card-footer">';
        $this->body = false;
        $this->footer_open = true;
    }

    public $footer_open = false;

    public function end()
    {
        if ($this->paradigm) {
            echo $this->footer_open ? '</div>' : ($this->body ? '</div>' : '');
            echo '</div></section>';
        } else {
            echo '</div></div></div>';
        }
        $this->footer_open = false;
    }
}

class StubView
{
    public $view_dir;
    public $Html;
    public $Form;
    public $Widget;
    private $file;

    public function __construct($paradigm, $view_dir)
    {
        $this->view_dir = $view_dir;
        $this->Html = new StubHtml();
        $this->Form = new StubForm();
        $this->Widget = new StubWidget($paradigm);
    }

    public function _($key, $return = false)
    {
        return call_user_func_array(['Language', '_'], func_get_args());
    }

    public function render($file, array $vars)
    {
        $this->file = $file;
        extract($vars);
        ob_start();
        include $this->file;
        return ob_get_clean();
    }
}

// ---------------------------------------------------------------- sample data
$labels = [];
foreach (InvoiceExportOptions::CATEGORIES as $c) {
    $labels[$c] = Language::_('InvoiceExportPlugin.category.' . $c, true);
}
$basis_labels = [];
foreach (InvoiceExportOptions::DATE_BASES as $b) {
    $basis_labels[$b] = Language::_('InvoiceExportPlugin.basis.' . $b, true);
}
$folder_labels = ['' => Language::_('AdminMain.option.folder_none', true)];
foreach (InvoiceExportOptions::FOLDER_KEYS as $k) {
    $folder_labels[$k] = Language::_('InvoiceExportPlugin.folder.' . $k, true);
}
$months = [];
for ($m = 1; $m <= 12; $m++) {
    $months[$m] = Language::_('AdminMain.month.' . $m, true);
}

$options = InvoiceExportOptions::normalize(['month' => '2026-11']);
$now = new DateTimeImmutable('2026-12-11 10:00', new DateTimeZone('Europe/Oslo'));
$preview_ok = [
    'ok' => true,
    'period' => ['label' => '2026-11', 'start' => '2026-11-01', 'end' => '2026-11-30', 'days' => 30],
    'root' => 'invoices-2026-11',
    'count' => 47,
    'categories' => ['paid' => 41, 'unpaid' => 4, 'void' => 2, 'proforma' => 0, 'draft' => 0],
    'currencies' => [
        ['currency' => 'EUR', 'count' => 6, 'total' => '€1,204.00 EUR', 'paid' => '€1,204.00 EUR', 'due' => '€0.00 EUR', 'due_raw' => 0.0],
        ['currency' => 'NOK', 'count' => 39, 'total' => 'kr 48 312,50', 'paid' => 'kr 45 912,50', 'due' => 'kr 2 400,00', 'due_raw' => 2400.0],
    ],
    'samples' => [
        '2026-11/Paid/2026-11-01_INV-2611_Ærlig Drift AS.pdf',
        '2026-11/Paid/2026-11-01_INV-2612_Nordlys Media.pdf',
        '2026-11/Paid/2026-11-02_INV-2613_Kari Nordmann.pdf',
        '2026-11/Unpaid/2026-11-03_INV-2614_Fjord Hosting AS.pdf',
        '2026-11/Void/2026-11-04_INV-2615_Test Client.pdf',
        '2026-11/Paid/2026-11-05_INV-2616_Bergen Bytes.pdf',
    ],
    'large' => false,
];
$preview_empty = $preview_ok;
$preview_empty['count'] = 0;
$preview_empty['categories'] = array_fill_keys(InvoiceExportOptions::CATEGORIES, 0);
$preview_empty['currencies'] = [];
$preview_empty['samples'] = [];
$preview_error = ['ok' => false, 'errors' => ['statuses' => ['empty' => Language::_('InvoiceExportPlugin.!error.statuses.empty', true)]]];

$urls = [
    'index' => '/admin/plugin/invoice_export/admin_main/',
    'preview' => '/admin/plugin/invoice_export/admin_main/preview/',
    'archives' => '/admin/plugin/invoice_export/admin_main/archives/',
    'download' => '/admin/plugin/invoice_export/admin_main/download/',
    'delete' => '/admin/plugin/invoice_export/admin_main/delete/',
    'schedule' => '/admin/plugin/invoice_export/admin_main/schedule/',
];
$tabs = function ($current) {
    $tabs = [];
    foreach (['export', 'archives', 'schedule'] as $tab) {
        $tabs[] = ['name' => Language::_('AdminMain.tab.' . $tab, true), 'current' => $tab === $current, 'attributes' => ['href' => '#']];
    }
    return $tabs;
};

$archive = function ($id, $type, $label, $count, $errors, $staff) {
    return (object) [
        'id' => $id, 'company_id' => 1, 'type' => $type, 'label' => $label, 'invoice_count' => $count,
        'error_count' => $errors, 'file_size' => 1843200 * $id, 'size_label' => InvoiceExportControllerStub::formatBytes(1843200 * $id),
        'sha256' => hash('sha256', (string) $id), 'date_added' => '2026-12-0' . $id . ' 01:15:00',
        'staff_name' => $staff, 'available' => $id !== 3, 'download_name' => 'invoices-' . $label . '.zip',
        'summary' => ['categories' => ['paid' => $count - 3, 'unpaid' => 2, 'void' => 1]],
    ];
};
class InvoiceExportControllerStub
{
    public static function formatBytes($bytes)
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($bytes >= 1024 && $i < 3) {
            $bytes /= 1024;
            $i++;
        }
        return number_format($bytes, $bytes < 10 ? 1 : 0) . ' ' . $units[$i];
    }
}
$archives = [
    $archive(4, 'manual', '2026-11', 47, 0, 'Kari Nordmann'),
    $archive(2, 'scheduled', '2026-10', 52, 1, ''),
    $archive(3, 'manual', '2026-01-01 – 2026-09-30', 388, 0, 'Kari Nordmann'),
];

$settings = [
    'schedule_enabled' => '1', 'schedule_day' => '3', 'schedule_last_period' => '2026-10',
    'retain_manual_days' => '30', 'retain_scheduled_months' => '0', 'defaults' => null,
];

// ---------------------------------------------------------------- render
$pages = [];
foreach (['v5' => false, 'v6' => true] as $mode => $paradigm) {
    $ui = new InvoiceExportUi($paradigm, $paradigm ? '6.0.3' : '5.13.2');
    $view_dir = $assets ? $assets . 'plugin/' : '/plugins/invoice_export/views/default/';
    $base = ['ui' => $ui, 'urls' => $urls, 'plugin_version' => '1.0.0'];
    $dir = $root . 'views/default/';

    $preview_vars = $base + ['options' => $options, 'category_labels' => $labels, 'basis_labels' => $basis_labels];
    $render = function ($file, array $vars) use ($paradigm, $view_dir) {
        $view = new StubView($paradigm, $view_dir);
        return $view->render($file, $vars);
    };

    foreach (['ok' => $preview_ok, 'empty' => $preview_empty, 'error' => $preview_error] as $key => $preview) {
        $html = $render($dir . 'admin_main_preview.pdt', $preview_vars + ['preview' => $preview]);
        if ($key === 'ok') {
            $preview_html = $html;
        }
    }
    $large = $preview_ok;
    $large['large'] = true;
    $large['count'] = 512;
    $render($dir . 'admin_main_preview.pdt', $preview_vars + ['preview' => $large]);
    $csv_only = $options;
    $csv_only['include_pdf'] = false;
    $render($dir . 'admin_main_preview.pdt', ['options' => $csv_only, 'preview' => $preview_ok] + $preview_vars);

    $pages[$mode . '-export'] = $render($dir . 'admin_main.pdt', $base + [
        'tabs' => $tabs('export'),
        'options' => $options,
        'currencies' => ['EUR', 'NOK', 'USD'],
        'presets' => InvoiceExportPeriod::presets('Europe/Oslo', $now),
        'years' => array_combine(range(2026, 2016), range(2026, 2016)),
        'months' => $months,
        'category_labels' => $labels,
        'basis_labels' => $basis_labels,
        'folder_labels' => $folder_labels,
        'tokens' => InvoiceExportOptions::FILENAME_TOKENS,
        'preview_html' => $preview_html,
        'timezone' => 'Europe/Oslo',
        'message' => null,
        'error' => null,
    ]);

    $ready = clone $archives[0];
    $pages[$mode . '-archives'] = $render($dir . 'admin_main_archives.pdt', $base + [
        'tabs' => $tabs('archives'),
        'archives' => $archives,
        'ready' => $ready,
        'settings' => $settings,
        'category_labels' => $labels,
        'timezone' => new DateTimeZone('Europe/Oslo'),
    ]);
    $render($dir . 'admin_main_archives.pdt', $base + [
        'tabs' => $tabs('archives'), 'archives' => [], 'ready' => null, 'settings' => $settings,
        'category_labels' => $labels, 'timezone' => new DateTimeZone('UTC'),
    ]);

    $pages[$mode . '-schedule'] = $render($dir . 'admin_main_schedule.pdt', $base + [
        'tabs' => $tabs('schedule'),
        'settings' => $settings,
        'timezone' => 'Europe/Oslo',
        'next_run' => ['date' => '2027-01-03', 'month' => '2026-12', 'pending' => false],
        'last_scheduled' => $archives[1],
        'health' => ['storage_path' => '/home/blesta/uploads/1/invoice_export/', 'storage_writable' => true, 'zip' => true, 'cache_pdf' => false, 'timezone' => 'Europe/Oslo', 'version' => $ui->version],
        'cron_time' => '02:15',
    ]);
    $render($dir . 'admin_main_schedule.pdt', $base + [
        'tabs' => $tabs('schedule'), 'settings' => ['schedule_enabled' => '0'] + $settings, 'timezone' => 'UTC',
        'next_run' => null, 'last_scheduled' => false,
        'health' => ['storage_path' => '', 'storage_writable' => false, 'zip' => false, 'cache_pdf' => true, 'timezone' => 'UTC', 'version' => '0'],
        'cron_time' => '02:15',
    ]);

    $render($dir . 'admin_manage_plugin.pdt', ['ui' => $ui, 'url' => '/admin/plugin/invoice_export/admin_main/']);
}

echo 'Rendered ' . count($pages) . " pages + variants without errors (PHP " . PHP_VERSION . ")\n";

if ($out_dir) {
    if (!is_dir($out_dir)) {
        mkdir($out_dir, 0777, true);
    }
    foreach ($pages as $name => $body) {
        $v6 = strpos($name, 'v6') === 0;
        foreach ($v6 ? ['light', 'dark'] : ['light'] as $theme) {
            $css = $v6
                ? [$assets . 'node_modules/bs5/dist/css/bootstrap.min.css', $assets . 'node_modules/bootstrap-icons/font/bootstrap-icons.min.css']
                : [$assets . 'node_modules/bs4/dist/css/bootstrap.min.css', $assets . 'node_modules/@fortawesome/fontawesome-free/css/all.min.css'];
            $head = '';
            foreach ($css as $href) {
                $head .= '<link rel="stylesheet" href="' . $href . '">';
            }
            $shell = '<style>body{padding:24px;background:' . ($v6 ? 'var(--bs-tertiary-bg)' : '#e9ecef') . '}'
                . '.common_box{background:#fff;border:1px solid #ccc;border-radius:4px;margin-bottom:20px}'
                . '.common_box_header{background:#3b4a5a;color:#fff;padding:8px 14px}.common_box_header h2{font-size:15px;margin:0}'
                . '.common_box_content .inner{padding:0}.pad{padding:14px}.button_row{padding:10px 14px;border-top:1px solid #ddd;background:#f5f5f5}'
                . '.card-content .nav-tabs{border-bottom:1px solid var(--bs-border-color)}</style>';
            $html = '<!DOCTYPE html><html lang="en" data-bs-theme="' . $theme . '"><head><meta charset="utf-8">'
                . '<meta name="viewport" content="width=device-width, initial-scale=1">' . $head . $shell . '</head><body>'
                . '<div class="container-xl">' . $body . '</div></body></html>';
            file_put_contents($out_dir . $name . ($v6 ? '-' . $theme : '') . '.html', $html);
        }
    }
    echo "Wrote pages to {$out_dir}\n";
}
