<?php
/**
 * Normalises and validates export options.
 *
 * Every option that reaches the exporter passes through here, so the rest of the
 * plugin can trust the values (whitelisted enums, sane strings, booleans).
 *
 * Deliberately free of Blesta dependencies so it can be unit tested.
 * PHP 7.2 compatible (Blesta 5 still supports it).
 */
class InvoiceExportOptions
{
    /** Invoice categories, in display order */
    const CATEGORIES = ['paid', 'unpaid', 'void', 'proforma', 'draft'];

    /** Date the period filter (and date-based folders/tokens) is applied to */
    const DATE_BASES = ['billed', 'closed', 'due'];

    /** Folder grouping keys */
    const FOLDER_KEYS = ['year', 'month', 'status', 'currency', 'client'];

    /** Maximum number of folder levels */
    const MAX_FOLDER_LEVELS = 3;

    /** CSV dialects */
    const CSV_FORMATS = ['standard', 'excel_eu'];

    /** Tokens allowed in the file name pattern */
    const FILENAME_TOKENS = [
        'number', 'id', 'date', 'billed', 'due', 'closed', 'client', 'client_number', 'status', 'currency'
    ];

    const DEFAULT_FILENAME = '{date}_{number}_{client}';

    /** Daily cron run time (UTC) for housekeeping + scheduled archives */
    const CRON_TIME = '02:15:00';

    /**
     * Default options. The period defaults are filled in by the caller (they
     * depend on the company's timezone and the current date).
     *
     * @return array
     */
    public static function defaults()
    {
        return [
            'period_mode' => 'month',
            'month' => '',
            'date_from' => '',
            'date_to' => '',
            'date_basis' => 'billed',
            'statuses' => ['paid', 'unpaid', 'void'],
            'currency' => '',
            'folders' => ['month', 'status', ''],
            'filename' => self::DEFAULT_FILENAME,
            'include_pdf' => true,
            'include_csv' => true,
            'include_lines' => true,
            'include_checksums' => true,
            'csv_format' => 'standard',
            'prefer_cache' => true,
        ];
    }

    /**
     * Keys that are saved as company defaults (the period is never saved).
     *
     * @return array
     */
    public static function persistentKeys()
    {
        return [
            'date_basis', 'statuses', 'currency', 'folders', 'filename', 'include_pdf', 'include_csv',
            'include_lines', 'include_checksums', 'csv_format', 'prefer_cache'
        ];
    }

    /**
     * Normalise raw input (POST data or stored JSON) into a complete, valid options array.
     *
     * Checkbox semantics: when $from_form is true a missing boolean means "unchecked";
     * otherwise a missing key falls back to the default.
     *
     * @param array $input Raw input
     * @param array $base Values to fall back on (defaults merged with saved settings)
     * @param bool $from_form Whether $input is a submitted HTML form
     * @return array
     */
    public static function normalize(array $input, ?array $base = null, $from_form = false)
    {
        $base = array_merge(self::defaults(), (array) $base);
        $out = [];

        $out['period_mode'] = self::pick($input, 'period_mode', ['month', 'range'], $base['period_mode']);
        $out['month'] = self::str($input, 'month', $base['month']);
        $out['date_from'] = self::str($input, 'date_from', $base['date_from']);
        $out['date_to'] = self::str($input, 'date_to', $base['date_to']);

        // Month may be posted as separate year/month selects
        if (isset($input['month_year']) && isset($input['month_month'])) {
            $out['month'] = sprintf('%04d-%02d', (int) $input['month_year'], (int) $input['month_month']);
        }

        $out['date_basis'] = self::pick($input, 'date_basis', self::DATE_BASES, $base['date_basis']);

        // Statuses: a form with nothing checked posts nothing at all
        if (array_key_exists('statuses', $input) || $from_form) {
            $statuses = isset($input['statuses']) ? (array) $input['statuses'] : [];
        } else {
            $statuses = (array) $base['statuses'];
        }
        $out['statuses'] = array_values(array_intersect(self::CATEGORIES, array_map('strval', $statuses)));

        $currency = strtoupper(self::str($input, 'currency', $base['currency']));
        $out['currency'] = preg_match('/^[A-Z]{3}$/', $currency) ? $currency : '';

        $folders = array_key_exists('folders', $input) ? (array) $input['folders'] : (array) $base['folders'];
        $out['folders'] = self::normalizeFolders($folders);

        $filename = self::str($input, 'filename', $base['filename']);
        $out['filename'] = self::normalizeFilenamePattern($filename);

        foreach (['include_pdf', 'include_csv', 'include_lines', 'include_checksums', 'prefer_cache'] as $key) {
            if (array_key_exists($key, $input)) {
                $out[$key] = self::bool($input[$key]);
            } else {
                $out[$key] = $from_form ? false : (bool) $base[$key];
            }
        }

        $out['csv_format'] = self::pick($input, 'csv_format', self::CSV_FORMATS, $base['csv_format']);

        return $out;
    }

    /**
     * Validate options that cannot be silently corrected.
     *
     * @param array $options Normalised options
     * @return array Error codes keyed by field (empty when valid)
     */
    public static function validate(array $options)
    {
        $errors = [];

        if ($options['period_mode'] === 'month') {
            if (!preg_match('/^(\d{4})-(\d{2})$/', $options['month'], $m)
                || (int) $m[2] < 1 || (int) $m[2] > 12
            ) {
                $errors['month'] = 'invalid';
            }
        } else {
            $from = self::parseDate($options['date_from']);
            $to = self::parseDate($options['date_to']);
            if (!$from) {
                $errors['date_from'] = 'invalid';
            }
            if (!$to) {
                $errors['date_to'] = 'invalid';
            }
            if ($from && $to && $from > $to) {
                $errors['date_to'] = 'before_start';
            }
        }

        if (empty($options['statuses'])) {
            $errors['statuses'] = 'empty';
        }

        if (!$options['include_pdf'] && !$options['include_csv'] && !$options['include_lines']) {
            $errors['contents'] = 'empty';
        }

        return $errors;
    }

    /**
     * Folder levels: known keys only, no duplicates, empty levels collapse to the end.
     *
     * @param array $folders
     * @return array Exactly MAX_FOLDER_LEVELS entries ('' = unused)
     */
    public static function normalizeFolders(array $folders)
    {
        $clean = [];
        foreach ($folders as $key) {
            $key = (string) $key;
            if (in_array($key, self::FOLDER_KEYS, true) && !in_array($key, $clean, true)) {
                $clean[] = $key;
            }
            if (count($clean) >= self::MAX_FOLDER_LEVELS) {
                break;
            }
        }
        return array_pad($clean, self::MAX_FOLDER_LEVELS, '');
    }

    /**
     * Strip unknown tokens and anything that is not safe in a file name.
     * Must still produce something unique per invoice, so {number} or {id} is enforced.
     *
     * @param string $pattern
     * @return string
     */
    public static function normalizeFilenamePattern($pattern)
    {
        $pattern = trim((string) $pattern);
        // Drop a trailing extension the user may have typed; we add it ourselves
        $pattern = preg_replace('/\.pdf$/i', '', $pattern);
        // Remove unknown tokens
        $allowed = self::FILENAME_TOKENS;
        $pattern = preg_replace_callback('/\{([a-z_]*)\}/i', function ($m) use ($allowed) {
            $token = strtolower($m[1]);
            return in_array($token, $allowed, true) ? '{' . $token . '}' : '';
        }, $pattern);
        // No path separators or reserved characters in literal text
        $pattern = preg_replace('#[/\\\\:*?"<>|\x00-\x1F]+#u', '-', (string) $pattern);
        $pattern = mb_substr($pattern, 0, 120);

        if (strpos($pattern, '{number}') === false && strpos($pattern, '{id}') === false) {
            $pattern = $pattern === '' ? '{number}' : $pattern . '_{number}';
        }

        return $pattern;
    }

    /**
     * @param string $date Y-m-d
     * @return string|false The date when valid
     */
    public static function parseDate($date)
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $date : false;
    }

    /**
     * @return array Subset of $options to store as company defaults
     */
    public static function persistable(array $options)
    {
        return array_intersect_key($options, array_flip(self::persistentKeys()));
    }

    private static function pick(array $input, $key, array $allowed, $default)
    {
        $value = isset($input[$key]) ? (string) $input[$key] : (string) $default;
        return in_array($value, $allowed, true) ? $value : (string) $default;
    }

    private static function str(array $input, $key, $default)
    {
        if (!isset($input[$key]) || is_array($input[$key])) {
            return trim((string) $default);
        }
        return trim((string) $input[$key]);
    }

    private static function bool($value)
    {
        if (is_bool($value)) {
            return $value;
        }
        return in_array(strtolower((string) $value), ['1', 'true', 'on', 'yes'], true);
    }
}
