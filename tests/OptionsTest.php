<?php
// InvoiceExportOptions

$d = InvoiceExportOptions::normalize([]);
same('month', $d['period_mode'], 'default period mode');
same(['paid', 'unpaid', 'void'], $d['statuses'], 'default statuses');
same(['month', 'status', ''], $d['folders'], 'default folders');
same(true, $d['include_pdf'], 'default include_pdf');

// Form semantics: unchecked boxes are absent from POST
$f = InvoiceExportOptions::normalize(['period_mode' => 'month', 'month' => '2026-11'], null, true);
same([], $f['statuses'], 'form without statuses = none');
same(false, $f['include_pdf'], 'form without include_pdf = off');

// Whitelisting
$o = InvoiceExportOptions::normalize([
    'period_mode' => 'evil',
    'date_basis' => 'DROP TABLE',
    'statuses' => ['paid', 'hacked', 'void', 'paid'],
    'currency' => 'nok',
    'folders' => ['status', 'status', 'bogus', 'year', 'currency', 'client'],
    'csv_format' => 'xml',
]);
same('month', $o['period_mode'], 'invalid period mode falls back');
same('billed', $o['date_basis'], 'invalid basis falls back');
same(['paid', 'void'], $o['statuses'], 'statuses whitelisted, ordered and de-duplicated');
same('NOK', $o['currency'], 'currency upper-cased');
same(['status', 'year', 'currency'], $o['folders'], 'folders de-duplicated and capped at 3');
same('standard', $o['csv_format'], 'invalid csv format falls back');

same('', InvoiceExportOptions::normalize(['currency' => 'NOKK'])['currency'], 'bad currency rejected');

// Month posted as selects
same('2026-03', InvoiceExportOptions::normalize(['month_year' => '2026', 'month_month' => '3'])['month'], 'month from selects');

// Filename pattern
same('{date}_{number}', InvoiceExportOptions::normalizeFilenamePattern('{date}_{number}.pdf'), 'pdf extension stripped');
same('{client}_{number}', InvoiceExportOptions::normalizeFilenamePattern('{client}'), '{number} enforced');
same('{number}', InvoiceExportOptions::normalizeFilenamePattern(''), 'empty pattern becomes {number}');
same('x-y_{id}', InvoiceExportOptions::normalizeFilenamePattern('x/y_{id}{bogus}'), 'separators and unknown tokens removed');
same('{number}-{client}', InvoiceExportOptions::normalizeFilenamePattern('{NUMBER}-{Client}'), 'tokens lower-cased');

// Validation
$v = InvoiceExportOptions::defaults();
$v['month'] = '2026-13';
same(['month' => 'invalid'], InvoiceExportOptions::validate($v), 'month 13 invalid');
$v['month'] = '2026-12';
same([], InvoiceExportOptions::validate($v), 'valid month');

$r = $v;
$r['period_mode'] = 'range';
$r['date_from'] = '2026-02-30';
$r['date_to'] = '2026-03-01';
same(['date_from' => 'invalid'], InvoiceExportOptions::validate($r), 'impossible date rejected');
$r['date_from'] = '2026-03-02';
same(['date_to' => 'before_start'], InvoiceExportOptions::validate($r), 'end before start');

$e = $v;
$e['statuses'] = [];
$e['include_pdf'] = $e['include_csv'] = $e['include_lines'] = false;
$errs = InvoiceExportOptions::validate($e);
check(isset($errs['statuses']) && isset($errs['contents']), 'empty statuses and contents rejected');

// Persistable never includes the period
$p = InvoiceExportOptions::persistable($v);
check(!isset($p['month']) && !isset($p['period_mode']) && isset($p['folders']), 'persistable excludes period');

// Round trip through JSON (how defaults are stored)
$stored = json_decode(json_encode(InvoiceExportOptions::persistable($o)), true);
same($o['folders'], InvoiceExportOptions::normalize([], $stored)['folders'], 'stored defaults round trip');
