<?php
// InvoiceExportPeriod

$opts = InvoiceExportOptions::defaults();
$opts['month'] = '2026-11';
$p = InvoiceExportPeriod::fromOptions($opts, 'Europe/Oslo');
same('2026-10-31 23:00:00', $p->startUtc(), 'Oslo November starts 23:00 UTC the day before (CET)');
same('2026-11-30 23:00:00', $p->endUtc(), 'Oslo November ends 23:00 UTC');
same(true, $p->isMonth(), 'month detected');
same('2026-11', $p->slug(), 'month slug');
same(30, $p->days(), 'days in November');

// DST: April in Oslo starts in summer time
$opts['month'] = '2026-04';
$p = InvoiceExportPeriod::fromOptions($opts, 'Europe/Oslo');
same('2026-03-31 22:00:00', $p->startUtc(), 'CEST offset applied');

// Range, inclusive end
$r = InvoiceExportOptions::defaults();
$r['period_mode'] = 'range';
$r['date_from'] = '2026-01-01';
$r['date_to'] = '2026-03-31';
$p = InvoiceExportPeriod::fromOptions($r, 'UTC');
same('2026-01-01 00:00:00', $p->startUtc(), 'range start');
same('2026-04-01 00:00:00', $p->endUtc(), 'range end is exclusive next day');
same(false, $p->isMonth(), 'quarter is not a month');
same('2026-01-01_2026-03-31', $p->slug(), 'range slug');

// A range that is exactly one month is labelled as the month
$r['date_to'] = '2026-01-31';
same('2026-01', InvoiceExportPeriod::fromOptions($r, 'UTC')->slug(), 'one-month range uses month slug');

// Previous month across a year boundary, evaluated in the company timezone
$now = new DateTimeImmutable('2027-01-01 00:30:00', new DateTimeZone('Europe/Oslo'));
$prev = InvoiceExportPeriod::previousMonth('Europe/Oslo', $now);
same('2026-12', $prev->slug(), 'previous month across new year');

// 2026-12-01 03:00 UTC is still November 30 in Los Angeles
$utc = new DateTimeImmutable('2026-12-01 03:00:00', new DateTimeZone('UTC'));
same('2026-10', InvoiceExportPeriod::previousMonth('America/Los_Angeles', $utc)->slug(), 'previous month uses local date');

// Presets
$presets = InvoiceExportPeriod::presets('UTC', new DateTimeImmutable('2026-05-15 12:00:00', new DateTimeZone('UTC')));
same(['2026-04-01', '2026-04-30'], $presets['last_month'], 'preset last month');
same(['2026-01-01', '2026-03-31'], $presets['last_quarter'], 'preset last quarter');
same(['2026-01-01', '2026-05-15'], $presets['this_year'], 'preset year to date');
same(['2025-01-01', '2025-12-31'], $presets['last_year'], 'preset last year');
$jan = InvoiceExportPeriod::presets('UTC', new DateTimeImmutable('2026-01-10', new DateTimeZone('UTC')));
same(['2025-10-01', '2025-12-31'], $jan['last_quarter'], 'last quarter from January');

// UTC -> local conversion
$p = InvoiceExportPeriod::fromOptions($opts, 'Europe/Oslo');
same('2026-04-01', $p->toLocal('2026-03-31 22:30:00')->format('Y-m-d'), 'toLocal converts');
same(null, $p->toLocal(null), 'toLocal null');
same(null, $p->toLocal('0000-00-00 00:00:00'), 'toLocal zero date');

// Invalid timezone falls back to UTC instead of throwing
same('UTC', InvoiceExportPeriod::timezone('Not/AZone')->getName(), 'invalid timezone falls back');
