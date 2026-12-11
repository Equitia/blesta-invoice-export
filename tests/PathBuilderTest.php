<?php
// InvoiceExportPathBuilder

$labels = ['paid' => 'Paid', 'unpaid' => 'Unpaid', 'void' => 'Void'];
$tz = new DateTimeZone('Europe/Oslo');
$record = [
    'id' => 77,
    'number' => 'INV-1042',
    'category' => 'paid',
    'currency' => 'NOK',
    'client_number' => '1500',
    'client_name' => 'Ærlig Drift AS',
    'dates' => [
        'billed' => new DateTimeImmutable('2026-11-03', $tz),
        'due' => new DateTimeImmutable('2026-11-17', $tz),
        'closed' => null,
    ],
];

$opts = InvoiceExportOptions::defaults();
$b = new InvoiceExportPathBuilder($opts, $labels);
same('2026-11/Paid/2026-11-03_INV-1042_Ærlig Drift AS.pdf', $b->path($record), 'default layout keeps unicode');
same('2026-11/Paid/2026-11-03_INV-1042_Ærlig Drift AS-2.pdf', $b->path($record), 'duplicate path gets suffix');

// Flat layout, custom pattern, empty token tidied
$opts['folders'] = ['', '', ''];
$opts['filename'] = '{closed}_{number}';
$b = new InvoiceExportPathBuilder($opts, $labels);
same('INV-1042.pdf', $b->path($record), 'empty {closed} leaves no stray separator');

// Client + currency folders, closed basis
$opts['folders'] = ['currency', 'client', ''];
$opts['filename'] = '{number}';
$opts['date_basis'] = 'due';
$b = new InvoiceExportPathBuilder($opts, $labels);
same('NOK/1500 Ærlig Drift AS/INV-1042.pdf', $b->path($record), 'currency/client folders');

// Year folder uses the date basis
$opts['folders'] = ['year', '', ''];
$opts['filename'] = '{date}';
$opts['date_basis'] = 'closed';
$b = new InvoiceExportPathBuilder($opts, $labels);
same('no-date/77.pdf', $b->path($record), 'missing basis date handled');

// Hostile values
$evil = $record;
$evil['number'] = '../../etc/passwd';
$evil['client_name'] = 'A/B\\C:D*E?"F<G>H|I';
$opts = InvoiceExportOptions::defaults();
$opts['folders'] = ['client', '', ''];
$opts['filename'] = '{number}';
$b = new InvoiceExportPathBuilder($opts, $labels);
$path = $b->path($evil);
check(strpos($path, '..') === false, 'no parent traversal in ' . $path);
same(2, count(explode('/', $path)), 'exactly one folder level in ' . $path);
same('1500 A-B-C-D-E-F-G-H-I', explode('/', $path)[0], 'reserved characters replaced');

same('_con', InvoiceExportPathBuilder::sanitize('con'), 'reserved device name');
same('_LPT1', InvoiceExportPathBuilder::sanitize('LPT1'), 'reserved device name upper');
same('_', InvoiceExportPathBuilder::sanitize('...'), 'dots-only becomes underscore');
same(80, mb_strlen(InvoiceExportPathBuilder::sanitize(str_repeat('ø', 200))), 'length capped by characters');
check(mb_check_encoding(InvoiceExportPathBuilder::sanitize("caf\xE9"), 'UTF-8'), 'latin-1 input converted to UTF-8');

// Case-insensitive de-duplication (Windows/macOS file systems)
$opts['folders'] = ['', '', ''];
$b = new InvoiceExportPathBuilder($opts, $labels);
$a = $record;
$a['number'] = 'inv-1';
$c = $record;
$c['number'] = 'INV-1';
$b->path($a);
same('INV-1-2.pdf', $b->path($c), 'case-insensitive collision avoided');
