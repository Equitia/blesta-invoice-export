<?php
/**
 * Blesta 5 / Blesta 6 admin UI differences, in one place.
 *
 * Blesta 5 admin ("default" theme): Bootstrap 4, FontAwesome 5, jQuery.
 * Blesta 6 admin ("paradigm" theme): Bootstrap 5, Bootstrap Icons, vanilla JS, light/dark mode.
 *
 * Views ask this class for class names and icons instead of branching everywhere.
 * The plugin's own JavaScript is vanilla and works on both.
 */
class InvoiceExportUi
{
    /** @var bool */
    public $paradigm;

    /** @var string */
    public $version;

    private static $icons = [
        // key => [Bootstrap Icons (v6), FontAwesome 5 (v5)]
        'export' => ['bi bi-file-earmark-zip', 'fas fa-file-archive'],
        'download' => ['bi bi-download', 'fas fa-download'],
        'archives' => ['bi bi-archive', 'fas fa-archive'],
        'schedule' => ['bi bi-calendar-check', 'fas fa-calendar-check'],
        'calendar' => ['bi bi-calendar3', 'far fa-calendar-alt'],
        'filter' => ['bi bi-funnel', 'fas fa-filter'],
        'folder' => ['bi bi-folder2', 'far fa-folder'],
        'file' => ['bi bi-file-earmark-pdf', 'far fa-file-pdf'],
        'contents' => ['bi bi-box-seam', 'fas fa-box'],
        'delete' => ['bi bi-trash', 'far fa-trash-alt'],
        'save' => ['bi bi-bookmark', 'far fa-bookmark'],
        'info' => ['bi bi-info-circle', 'fas fa-info-circle'],
        'warning' => ['bi bi-exclamation-triangle', 'fas fa-exclamation-triangle'],
        'success' => ['bi bi-check-circle', 'fas fa-check-circle'],
        'error' => ['bi bi-x-circle', 'fas fa-times-circle'],
        'clock' => ['bi bi-clock-history', 'fas fa-history'],
        'shield' => ['bi bi-shield-check', 'fas fa-shield-alt'],
        'empty' => ['bi bi-cash-stack', 'fas fa-file-invoice-dollar'],
        'spinner' => ['spinner-border spinner-border-sm', 'fas fa-spinner fa-spin'],
    ];

    /**
     * @param bool $paradigm Whether the Blesta 6 Paradigm admin theme is in use
     * @param string $version Detected Blesta version (informational)
     */
    public function __construct($paradigm, $version = '')
    {
        $this->paradigm = (bool) $paradigm;
        $this->version = (string) $version;
    }

    /**
     * @param string $key
     * @param string $extra Extra classes
     * @return string Icon markup
     */
    public function icon($key, $extra = '')
    {
        return '<i class="' . htmlspecialchars(trim($this->iconClass($key) . ' ' . $extra), ENT_QUOTES, 'UTF-8')
            . '" aria-hidden="true"></i>';
    }

    /**
     * @param string $key
     * @return string Icon class string
     */
    public function iconClass($key)
    {
        if (!isset(self::$icons[$key])) {
            return '';
        }
        return self::$icons[$key][$this->paradigm ? 0 : 1];
    }

    /**
     * @return string Class for <select> elements
     */
    public function select($extra = '')
    {
        return trim(($this->paradigm ? 'form-select' : 'form-control') . ' ' . $extra);
    }

    /**
     * @return string Class for a neutral button
     */
    public function btnSecondary($extra = '')
    {
        return trim('btn btn-outline-secondary ' . $extra);
    }

    /**
     * @param string $variant success|warning|danger|info|secondary|primary
     * @return string Badge classes
     */
    public function badge($variant)
    {
        if ($this->paradigm) {
            return 'badge bg-' . $variant . ($variant === 'warning' ? ' text-dark' : '');
        }
        return 'badge badge-' . $variant;
    }

    /**
     * @return string Class for the right-aligned text utility
     */
    public function textEnd()
    {
        return $this->paradigm ? 'text-end' : 'text-right';
    }

    /**
     * Badge variant per invoice category.
     *
     * @param string $category
     * @return string
     */
    public function categoryVariant($category)
    {
        $map = [
            'paid' => 'success',
            'unpaid' => 'warning',
            'void' => 'secondary',
            'proforma' => 'info',
            'draft' => 'secondary',
        ];
        return isset($map[$category]) ? $map[$category] : 'secondary';
    }
}
