<?php
// InvoiceExportCsv + InvoiceExportArchiveBuilder

$csv = new InvoiceExportCsv('standard');
$csv->row(['a', 'b,c', 'say "hi"', 12.5, null, true]);
$csv->row(['=SUM(A1)', '-12.50', '+47 123', '@x', "multi\nline"]);
$lines = explode("\r\n", substr($csv->contents(), 3));
same("\xEF\xBB\xBF", substr($csv->contents(), 0, 3), 'BOM written');
same('a,"b,c","say ""hi""",12.50,,1', $lines[0], 'quoting and floats');
check(strpos($csv->contents(), "'=SUM(A1)") !== false, 'formula neutralised');
check(strpos($csv->contents(), ',-12.50,') !== false, 'negative number untouched');
check(strpos($csv->contents(), "'+47 123") !== false, 'phone-like text neutralised');

$eu = new InvoiceExportCsv('excel_eu');
same('1234,50', $eu->amount(1234.5), 'EU decimal comma, no thousands separator');
same('-3,00', $eu->amount('-3'), 'EU negative');
same('', $eu->amount(null), 'null amount empty');
same('100', $eu->amount(100, 0), 'zero precision');
$eu->row(['x;y', $eu->amount(-1.5)]);
check(strpos($eu->contents(), "\"x;y\";-1,50\r\n") !== false, 'EU delimiter quoting, negative not prefixed');

// Archive builder
$dir = sys_get_temp_dir() . '/iex_test_' . getmypid();
@mkdir($dir);
$pdf = $dir . '/a.pdf';
file_put_contents($pdf, "%PDF-1.4 test\n");
$zip_path = $dir . '/out.zip';

$builder = new InvoiceExportArchiveBuilder($zip_path, 'invoices-2026-11');
$builder->addFile('2026-11/Paid/INV-1.pdf', $pdf);
$builder->addString('invoices.csv', "a,b\r\n");
$info = $builder->finish(true);

same(3, $info['entries'], 'two entries plus SHA256SUMS');
same(hash_file('sha256', $zip_path), $info['sha256'], 'archive hash reported');

$zip = new ZipArchive();
$zip->open($zip_path);
$names = [];
for ($i = 0; $i < $zip->numFiles; $i++) {
    $names[] = $zip->getNameIndex($i);
}
sort($names);
same(['invoices-2026-11/2026-11/Paid/INV-1.pdf', 'invoices-2026-11/SHA256SUMS', 'invoices-2026-11/invoices.csv'], $names, 'zip layout');
$sums = $zip->getFromName('invoices-2026-11/SHA256SUMS');
check(strpos($sums, hash_file('sha256', $pdf) . '  2026-11/Paid/INV-1.pdf') !== false, 'checksum line in sha256sum format');
$stat = $zip->statName('invoices-2026-11/2026-11/Paid/INV-1.pdf');
if (method_exists($zip, 'setCompressionName')) {
    same(ZipArchive::CM_STORE, $stat['comp_method'], 'PDFs stored, not recompressed');
}
$zip->close();

// Discard removes partial output
$partial = $dir . '/partial.zip';
$builder = new InvoiceExportArchiveBuilder($partial, '');
$builder->addString('x.txt', 'x');
$builder->discard();
same(false, is_file($partial), 'discard removes the file');

array_map('unlink', glob($dir . '/*'));
rmdir($dir);
