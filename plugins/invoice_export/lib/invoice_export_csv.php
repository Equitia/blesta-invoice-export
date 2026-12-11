<?php
/**
 * Minimal CSV builder with two dialects:
 *  - standard: comma separated, "." decimals (RFC 4180 friendly, accounting imports)
 *  - excel_eu: semicolon separated, "," decimals (opens correctly in Excel with
 *    European locales, e.g. Norwegian, German, Polish, Dutch)
 *
 * Output is UTF-8 with a BOM so Excel detects the encoding. Cells that start with
 * a formula trigger character are prefixed with an apostrophe (CSV injection guard).
 *
 * No Blesta dependencies; PHP 7.2 compatible.
 */
class InvoiceExportCsv
{
    /** @var string */
    private $delimiter;
    /** @var string */
    private $decimal_point;
    /** @var string */
    private $buffer;

    /**
     * @param string $format "standard" or "excel_eu"
     */
    public function __construct($format = 'standard')
    {
        $eu = $format === 'excel_eu';
        $this->delimiter = $eu ? ';' : ',';
        $this->decimal_point = $eu ? ',' : '.';
        $this->buffer = "\xEF\xBB\xBF";
    }

    /**
     * @param array $cells Scalars; floats are formatted with the dialect's decimal point
     * @return $this
     */
    public function row(array $cells)
    {
        $out = [];
        foreach ($cells as $cell) {
            $out[] = $this->cell($cell);
        }
        $this->buffer .= implode($this->delimiter, $out) . "\r\n";
        return $this;
    }

    /**
     * Format an amount with a fixed number of decimals in this dialect.
     * Returns a pre-formatted string so it is written verbatim.
     *
     * @param float|int|string|null $amount
     * @param int $precision
     * @return string
     */
    public function amount($amount, $precision = 2)
    {
        if ($amount === null || $amount === '') {
            return '';
        }
        return number_format((float) $amount, (int) $precision, $this->decimal_point, '');
    }

    /**
     * @return string The CSV document
     */
    public function contents()
    {
        return $this->buffer;
    }

    private function cell($value)
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            $value = $value ? '1' : '0';
        } elseif (is_float($value)) {
            $value = $this->amount($value, 2);
        } else {
            $value = (string) $value;
        }

        // CSV/formula injection guard: =, +, -, @, tab, CR at the start of a text cell.
        // Plain numbers (including negatives like "-12.50" / "-12,50") are left alone.
        if ($value !== '' && strpbrk($value[0], "=+-@\t\r") !== false && !$this->isNumeric($value)) {
            $value = "'" . $value;
        }

        if (strpbrk($value, $this->delimiter . "\"\r\n") !== false) {
            $value = '"' . str_replace('"', '""', $value) . '"';
        }

        return $value;
    }

    private function isNumeric($value)
    {
        $pattern = $this->decimal_point === ',' ? '/^-?\d+(,\d+)?$/' : '/^-?\d+(\.\d+)?$/';
        return (bool) preg_match($pattern, $value);
    }
}
