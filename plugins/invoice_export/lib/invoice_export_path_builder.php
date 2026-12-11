<?php
/**
 * Builds the folder + file name of each invoice inside the ZIP.
 *
 * Input is a plain "record" array (see InvoiceExportPathBuilder::path()), so the class
 * has no Blesta dependencies and can be unit tested. PHP 7.2 compatible.
 */
class InvoiceExportPathBuilder
{
    /** @var array Folder levels, e.g. ['month', 'status', ''] */
    private $folders;
    /** @var string File name pattern, e.g. "{date}_{number}_{client}" */
    private $pattern;
    /** @var string Which date drives {date} and date folders: billed|closed|due */
    private $date_basis;
    /** @var array Category key => display label (used for the "status" folder/token) */
    private $category_labels;
    /** @var array Lower-cased paths already handed out, for de-duplication */
    private $used = [];

    /**
     * @param array $options Normalised export options
     * @param array $category_labels Category key => label, e.g. ['paid' => 'Paid']
     */
    public function __construct(array $options, array $category_labels)
    {
        $this->folders = array_values(array_filter((array) $options['folders'], 'strlen'));
        $this->pattern = (string) $options['filename'];
        $this->date_basis = (string) $options['date_basis'];
        $this->category_labels = $category_labels;
    }

    /**
     * Relative path of an invoice document inside the export root.
     *
     * Record keys: id, number, category, currency, client_number, client_name,
     * dates => [billed|due|closed => DateTimeInterface|null]
     *
     * @param array $record
     * @param string $extension Without the dot
     * @return string e.g. "2026-11/Paid/2026-11-03_INV-1042_Acme AS.pdf"
     */
    public function path(array $record, $extension = 'pdf')
    {
        $segments = [];
        foreach ($this->folders as $folder) {
            $segments[] = self::sanitize($this->folderValue($folder, $record));
        }

        $name = self::sanitize($this->fileName($record), 150);
        $dir = $segments ? implode('/', $segments) . '/' : '';

        // Two invoices must never overwrite each other (e.g. identical numbers in a custom pattern)
        $candidate = $dir . $name . '.' . $extension;
        $n = 2;
        while (isset($this->used[self::key($candidate)])) {
            $candidate = $dir . $name . '-' . $n . '.' . $extension;
            $n++;
        }
        $this->used[self::key($candidate)] = true;

        return $candidate;
    }

    /**
     * The file name (without extension) produced by the pattern for a record.
     *
     * @param array $record
     * @return string
     */
    public function fileName(array $record)
    {
        $basis = $this->date($record, $this->date_basis);
        $values = [
            '{number}' => (string) $record['number'],
            '{id}' => (string) $record['id'],
            '{date}' => $basis ? $basis->format('Y-m-d') : '',
            '{billed}' => $this->formatDate($record, 'billed'),
            '{due}' => $this->formatDate($record, 'due'),
            '{closed}' => $this->formatDate($record, 'closed'),
            '{client}' => (string) $record['client_name'],
            '{client_number}' => (string) $record['client_number'],
            '{status}' => $this->categoryLabel($record['category']),
            '{currency}' => (string) $record['currency'],
        ];
        $name = strtr($this->pattern, $values);

        // Tidy separators left behind by empty tokens ("2026-11-03__INV-1" or a trailing "_")
        $name = preg_replace('/([_\-. ])\1+/u', '$1', $name);
        $name = trim((string) $name, " _-.");

        return $name === '' ? (string) $record['id'] : $name;
    }

    /**
     * @param string $folder Folder key
     * @param array $record
     * @return string
     */
    private function folderValue($folder, array $record)
    {
        $date = $this->date($record, $this->date_basis);
        switch ($folder) {
            case 'year':
                return $date ? $date->format('Y') : 'no-date';
            case 'month':
                return $date ? $date->format('Y-m') : 'no-date';
            case 'status':
                return $this->categoryLabel($record['category']);
            case 'currency':
                return (string) $record['currency'];
            case 'client':
                return trim($record['client_number'] . ' ' . $record['client_name']);
        }
        return '';
    }

    private function categoryLabel($category)
    {
        return isset($this->category_labels[$category]) ? $this->category_labels[$category] : (string) $category;
    }

    private function date(array $record, $key)
    {
        return isset($record['dates'][$key]) && $record['dates'][$key] instanceof DateTimeInterface
            ? $record['dates'][$key]
            : null;
    }

    private function formatDate(array $record, $key)
    {
        $date = $this->date($record, $key);
        return $date ? $date->format('Y-m-d') : '';
    }

    /**
     * Make a string safe as a single ZIP path segment on Windows, macOS and Linux.
     * Keeps Unicode letters (æøå etc.); removes separators, reserved and control characters.
     *
     * @param string $value
     * @param int $max_length
     * @return string
     */
    public static function sanitize($value, $max_length = 80)
    {
        $value = (string) $value;
        if (function_exists('mb_check_encoding') && !mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
        }
        $value = preg_replace('#[/\\\\:*?"<>|\x00-\x1F\x7F]+#u', '-', $value);
        $value = preg_replace('/\s+/u', ' ', (string) $value);
        $value = trim((string) $value, " .-");

        if (function_exists('mb_substr')) {
            $value = mb_substr($value, 0, $max_length, 'UTF-8');
        } else {
            $value = substr($value, 0, $max_length);
        }
        $value = rtrim($value, " .");

        // Windows reserved device names
        if (preg_match('/^(con|prn|aux|nul|com[1-9]|lpt[1-9])$/i', $value)) {
            $value = '_' . $value;
        }

        return $value === '' ? '_' : $value;
    }

    private static function key($path)
    {
        return function_exists('mb_strtolower') ? mb_strtolower($path, 'UTF-8') : strtolower($path);
    }
}
