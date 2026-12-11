<?php
// Plugin
$lang['InvoiceExportPlugin.name'] = 'Invoice Export';
$lang['InvoiceExportPlugin.description'] = 'Export invoice PDFs and CSV ledgers to a ZIP per month or any date range, organised into folders by month, status, currency or client. Optional scheduled monthly archives.';

// Navigation & permissions
$lang['InvoiceExportPlugin.nav.billing'] = 'Invoice Export';
$lang['InvoiceExportPlugin.permission.admin_main'] = 'Invoice Export';

// Cron
$lang['InvoiceExportPlugin.cron.daily_name'] = 'Invoice Export: Scheduled Archives';
$lang['InvoiceExportPlugin.cron.daily_desc'] = 'Creates the monthly invoice archive when scheduled exports are enabled and removes expired exports.';

// Install errors
$lang['InvoiceExportPlugin.!error.zip_missing'] = 'The PHP zip extension (ZipArchive) is required. Install/enable php-zip and try again.';
$lang['InvoiceExportPlugin.!error.db'] = 'The plugin tables could not be created: %1$s'; // %1$s is the database error

// Invoice categories
$lang['InvoiceExportPlugin.category.paid'] = 'Paid';
$lang['InvoiceExportPlugin.category.unpaid'] = 'Unpaid';
$lang['InvoiceExportPlugin.category.void'] = 'Void';
$lang['InvoiceExportPlugin.category.proforma'] = 'Pro Forma';
$lang['InvoiceExportPlugin.category.draft'] = 'Draft';

// Date bases
$lang['InvoiceExportPlugin.basis.billed'] = 'Invoice date';
$lang['InvoiceExportPlugin.basis.closed'] = 'Paid date';
$lang['InvoiceExportPlugin.basis.due'] = 'Due date';

// Folder levels
$lang['InvoiceExportPlugin.folder.year'] = 'Year';
$lang['InvoiceExportPlugin.folder.month'] = 'Month';
$lang['InvoiceExportPlugin.folder.status'] = 'Status';
$lang['InvoiceExportPlugin.folder.currency'] = 'Currency';
$lang['InvoiceExportPlugin.folder.client'] = 'Client';

// Archive types
$lang['InvoiceExportPlugin.type.manual'] = 'Manual';
$lang['InvoiceExportPlugin.type.scheduled'] = 'Scheduled';

// Export errors
$lang['InvoiceExportPlugin.!error.month.invalid'] = 'Choose a valid month.';
$lang['InvoiceExportPlugin.!error.date_from.invalid'] = 'Enter a valid start date.';
$lang['InvoiceExportPlugin.!error.date_to.invalid'] = 'Enter a valid end date.';
$lang['InvoiceExportPlugin.!error.date_to.before_start'] = 'The end date must be on or after the start date.';
$lang['InvoiceExportPlugin.!error.statuses.empty'] = 'Select at least one invoice status.';
$lang['InvoiceExportPlugin.!error.contents.empty'] = 'Include at least invoice PDFs or a CSV file.';
$lang['InvoiceExportPlugin.!error.no_invoices'] = 'No invoices match these filters, so there is nothing to export.';
$lang['InvoiceExportPlugin.!error.storage'] = 'The export folder %1$s could not be created or is not writable. Check the Uploads Directory under Settings > System > General.'; // %1$s is the folder path
$lang['InvoiceExportPlugin.!error.build'] = 'The export could not be created: %1$s'; // %1$s is the error message
$lang['InvoiceExportPlugin.!error.document'] = 'No PDF could be generated for this invoice.';
$lang['InvoiceExportPlugin.!error.invoice_missing'] = 'The invoice could not be loaded.';

// CSV headings: invoices.csv
$lang['InvoiceExportPlugin.csv.invoice_id'] = 'Invoice ID';
$lang['InvoiceExportPlugin.csv.invoice_number'] = 'Invoice number';
$lang['InvoiceExportPlugin.csv.status'] = 'Status';
$lang['InvoiceExportPlugin.csv.client_number'] = 'Client number';
$lang['InvoiceExportPlugin.csv.client_name'] = 'Client name';
$lang['InvoiceExportPlugin.csv.company'] = 'Company';
$lang['InvoiceExportPlugin.csv.email'] = 'Email';
$lang['InvoiceExportPlugin.csv.country'] = 'Country';
$lang['InvoiceExportPlugin.csv.date_billed'] = 'Invoice date';
$lang['InvoiceExportPlugin.csv.date_due'] = 'Due date';
$lang['InvoiceExportPlugin.csv.date_closed'] = 'Paid/closed date';
$lang['InvoiceExportPlugin.csv.currency'] = 'Currency';
$lang['InvoiceExportPlugin.csv.subtotal'] = 'Subtotal';
$lang['InvoiceExportPlugin.csv.tax'] = 'Tax';
$lang['InvoiceExportPlugin.csv.total'] = 'Total';
$lang['InvoiceExportPlugin.csv.paid'] = 'Paid';
$lang['InvoiceExportPlugin.csv.balance'] = 'Balance due';
$lang['InvoiceExportPlugin.csv.file'] = 'File';
$lang['InvoiceExportPlugin.csv.source'] = 'PDF source';

// CSV headings: line_items.csv
$lang['InvoiceExportPlugin.csv.line'] = 'Line';
$lang['InvoiceExportPlugin.csv.description'] = 'Description';
$lang['InvoiceExportPlugin.csv.quantity'] = 'Quantity';
$lang['InvoiceExportPlugin.csv.unit_price'] = 'Unit price';
$lang['InvoiceExportPlugin.csv.line_subtotal'] = 'Line subtotal';
$lang['InvoiceExportPlugin.csv.service_id'] = 'Service ID';

// PDF sources
$lang['InvoiceExportPlugin.source.cache'] = 'stored';
$lang['InvoiceExportPlugin.source.render'] = 'generated';

// README.txt inside the ZIP
$lang['InvoiceExportPlugin.readme.title'] = 'Invoice export — %1$s'; // %1$s is the company name
$lang['InvoiceExportPlugin.readme.period'] = 'Period: %1$s to %2$s (%3$s)'; // %1$s first day, %2$s last day, %3$s timezone
$lang['InvoiceExportPlugin.readme.basis'] = 'Filtered by: %1$s'; // %1$s is the date basis
$lang['InvoiceExportPlugin.readme.statuses'] = 'Statuses: %1$s';
$lang['InvoiceExportPlugin.readme.currency'] = 'Currency: %1$s';
$lang['InvoiceExportPlugin.readme.currency_all'] = 'All';
$lang['InvoiceExportPlugin.readme.generated'] = 'Generated: %1$s by %2$s'; // %1$s date/time, %2$s staff name or "scheduled task"
$lang['InvoiceExportPlugin.readme.generated_scheduled'] = 'scheduled task';
$lang['InvoiceExportPlugin.readme.count'] = 'Invoices: %1$s'; // %1$s count with per-status breakdown
$lang['InvoiceExportPlugin.readme.totals'] = 'Totals by currency (paid and unpaid invoices; void, draft and pro forma excluded)';
$lang['InvoiceExportPlugin.readme.totals_line'] = '%1$s  invoices %2$s  total %3$s  paid %4$s  outstanding %5$s';
$lang['InvoiceExportPlugin.readme.files'] = 'Files';
$lang['InvoiceExportPlugin.readme.file_invoices'] = 'invoices.csv    One row per invoice, with totals and the path of its PDF.';
$lang['InvoiceExportPlugin.readme.file_lines'] = 'line_items.csv  One row per invoice line.';
$lang['InvoiceExportPlugin.readme.file_checksums'] = 'SHA256SUMS      SHA-256 of every file. Verify inside this folder with: sha256sum -c SHA256SUMS';
$lang['InvoiceExportPlugin.readme.file_errors'] = 'errors.txt      Invoices whose PDF could not be produced (%1$s).';
$lang['InvoiceExportPlugin.readme.footer'] = 'Created with Invoice Export for Blesta %1$s — https://github.com/Equitia/blesta-plugin-invoice-export';
