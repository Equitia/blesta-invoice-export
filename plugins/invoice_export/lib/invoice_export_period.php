<?php
/**
 * An export period: a half-open interval [start, end) in the company's timezone,
 * converted to UTC for querying (Blesta stores all dates in UTC).
 *
 * Free of Blesta dependencies so it can be unit tested. PHP 7.2 compatible.
 */
class InvoiceExportPeriod
{
    /** @var DateTimeImmutable Inclusive start, company timezone */
    private $start;
    /** @var DateTimeImmutable Exclusive end, company timezone */
    private $end;
    /** @var DateTimeZone */
    private $timezone;
    /** @var bool Whether this period is exactly one calendar month */
    private $is_month;

    /**
     * @param DateTimeImmutable $start Inclusive start (company timezone)
     * @param DateTimeImmutable $end Exclusive end (company timezone)
     */
    public function __construct(DateTimeImmutable $start, DateTimeImmutable $end)
    {
        $this->start = $start;
        $this->end = $end;
        $this->timezone = $start->getTimezone();
        $this->is_month = $start->format('d H:i:s') === '01 00:00:00'
            && $start->modify('+1 month')->format('Y-m-d H:i:s') === $end->format('Y-m-d H:i:s');
    }

    /**
     * Build the period described by normalised export options.
     *
     * @param array $options Normalised + validated options
     * @param string $timezone Company timezone identifier
     * @return InvoiceExportPeriod
     */
    public static function fromOptions(array $options, $timezone)
    {
        $tz = self::timezone($timezone);
        if ($options['period_mode'] === 'month') {
            $start = new DateTimeImmutable($options['month'] . '-01 00:00:00', $tz);
            return new self($start, $start->modify('+1 month'));
        }

        $start = new DateTimeImmutable($options['date_from'] . ' 00:00:00', $tz);
        $end = new DateTimeImmutable($options['date_to'] . ' 00:00:00', $tz);
        return new self($start, $end->modify('+1 day'));
    }

    /**
     * The calendar month before the one containing $now.
     *
     * @param string $timezone Company timezone identifier
     * @param DateTimeInterface|null $now Defaults to the current time
     * @return InvoiceExportPeriod
     */
    public static function previousMonth($timezone, ?DateTimeInterface $now = null)
    {
        $tz = self::timezone($timezone);
        $now = self::localNow($tz, $now);
        $first_of_this_month = new DateTimeImmutable($now->format('Y-m-01 00:00:00'), $tz);
        return new self($first_of_this_month->modify('-1 month'), $first_of_this_month);
    }

    /**
     * Quick presets for the UI, as [key => [date_from, date_to]] (inclusive, Y-m-d).
     *
     * @param string $timezone
     * @param DateTimeInterface|null $now
     * @return array
     */
    public static function presets($timezone, ?DateTimeInterface $now = null)
    {
        $tz = self::timezone($timezone);
        $now = self::localNow($tz, $now);
        $today = new DateTimeImmutable($now->format('Y-m-d 00:00:00'), $tz);
        $this_month = new DateTimeImmutable($now->format('Y-m-01 00:00:00'), $tz);
        $quarter_start_month = (int) (floor(((int) $now->format('n') - 1) / 3) * 3) + 1;
        $this_quarter = new DateTimeImmutable(
            sprintf('%s-%02d-01 00:00:00', $now->format('Y'), $quarter_start_month),
            $tz
        );
        $this_year = new DateTimeImmutable($now->format('Y-01-01 00:00:00'), $tz);

        $last = function (DateTimeImmutable $exclusive_end) {
            return $exclusive_end->modify('-1 day')->format('Y-m-d');
        };

        return [
            'last_month' => [$this_month->modify('-1 month')->format('Y-m-d'), $last($this_month)],
            'this_month' => [$this_month->format('Y-m-d'), $today->format('Y-m-d')],
            'last_quarter' => [$this_quarter->modify('-3 months')->format('Y-m-d'), $last($this_quarter)],
            'this_year' => [$this_year->format('Y-m-d'), $today->format('Y-m-d')],
            'last_year' => [$this_year->modify('-1 year')->format('Y-m-d'), $last($this_year)],
        ];
    }

    /**
     * @return string Inclusive start in UTC, "Y-m-d H:i:s"
     */
    public function startUtc()
    {
        return $this->start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * @return string Exclusive end in UTC, "Y-m-d H:i:s"
     */
    public function endUtc()
    {
        return $this->end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * @return DateTimeImmutable
     */
    public function start()
    {
        return $this->start;
    }

    /**
     * @return DateTimeImmutable Exclusive end
     */
    public function end()
    {
        return $this->end;
    }

    /**
     * @return string Last included day, Y-m-d
     */
    public function lastDay()
    {
        return $this->end->modify('-1 day')->format('Y-m-d');
    }

    /**
     * @return bool
     */
    public function isMonth()
    {
        return $this->is_month;
    }

    /**
     * Short machine-friendly label: "2026-11" for a month, "2026-11-01_2026-12-15" otherwise.
     *
     * @return string
     */
    public function slug()
    {
        if ($this->is_month) {
            return $this->start->format('Y-m');
        }
        return $this->start->format('Y-m-d') . '_' . $this->lastDay();
    }

    /**
     * Human label: "2026-11" or "2026-11-01 – 2026-12-15".
     *
     * @return string
     */
    public function label()
    {
        if ($this->is_month) {
            return $this->start->format('Y-m');
        }
        return $this->start->format('Y-m-d') . ' – ' . $this->lastDay();
    }

    /**
     * Number of days covered.
     *
     * @return int
     */
    public function days()
    {
        return (int) $this->start->diff($this->end)->days;
    }

    /**
     * Convert a UTC "Y-m-d H:i:s" database value to the company timezone.
     *
     * @param string|null $utc
     * @return DateTimeImmutable|null
     */
    public function toLocal($utc)
    {
        if ($utc === null || $utc === '' || strpos((string) $utc, '0000-00-00') === 0) {
            return null;
        }
        $date = new DateTimeImmutable((string) $utc, new DateTimeZone('UTC'));
        return $date->setTimezone($this->timezone);
    }

    /**
     * @param string $timezone
     * @return DateTimeZone UTC when the identifier is invalid
     */
    public static function timezone($timezone)
    {
        try {
            return new DateTimeZone($timezone ? (string) $timezone : 'UTC');
        } catch (Exception $e) {
            return new DateTimeZone('UTC');
        }
    }

    private static function localNow(DateTimeZone $tz, ?DateTimeInterface $now = null)
    {
        if ($now === null) {
            return new DateTimeImmutable('now', $tz);
        }
        return (new DateTimeImmutable('@' . $now->getTimestamp()))->setTimezone($tz);
    }
}
