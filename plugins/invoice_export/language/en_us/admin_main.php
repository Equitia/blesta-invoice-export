<?php
// Page
$lang['AdminMain.page_title'] = 'Invoice Export';
$lang['AdminMain.boxtitle'] = 'Invoice Export';
$lang['AdminMain.tab.export'] = 'Export';
$lang['AdminMain.tab.archives'] = 'Archives';
$lang['AdminMain.tab.schedule'] = 'Schedule';

// Months
$lang['AdminMain.month.1'] = 'January';
$lang['AdminMain.month.2'] = 'February';
$lang['AdminMain.month.3'] = 'March';
$lang['AdminMain.month.4'] = 'April';
$lang['AdminMain.month.5'] = 'May';
$lang['AdminMain.month.6'] = 'June';
$lang['AdminMain.month.7'] = 'July';
$lang['AdminMain.month.8'] = 'August';
$lang['AdminMain.month.9'] = 'September';
$lang['AdminMain.month.10'] = 'October';
$lang['AdminMain.month.11'] = 'November';
$lang['AdminMain.month.12'] = 'December';

// Export form: period
$lang['AdminMain.section.period'] = 'Period';
$lang['AdminMain.preset.last_month'] = 'Last month';
$lang['AdminMain.preset.this_month'] = 'This month';
$lang['AdminMain.preset.last_quarter'] = 'Last quarter';
$lang['AdminMain.preset.this_year'] = 'Year to date';
$lang['AdminMain.preset.last_year'] = 'Last year';
$lang['AdminMain.field.period_mode.month'] = 'Calendar month';
$lang['AdminMain.field.period_mode.range'] = 'Date range';
$lang['AdminMain.field.month'] = 'Month';
$lang['AdminMain.field.year'] = 'Year';
$lang['AdminMain.field.date_from'] = 'From';
$lang['AdminMain.field.date_to'] = 'To (inclusive)';
$lang['AdminMain.help.timezone'] = 'Dates are in the company timezone, %1$s.'; // %1$s is the timezone

// Export form: invoices
$lang['AdminMain.section.invoices'] = 'Invoices';
$lang['AdminMain.field.date_basis'] = 'Filter by';
$lang['AdminMain.help.date_basis.billed'] = 'When the invoice was issued. The usual choice for bookkeeping and VAT reporting.';
$lang['AdminMain.help.date_basis.closed'] = 'When the invoice was paid in full. Use for cash-basis accounting; unpaid invoices are never included.';
$lang['AdminMain.help.date_basis.due'] = 'When payment was due. Useful for collections.';
$lang['AdminMain.field.statuses'] = 'Statuses';
$lang['AdminMain.help.statuses'] = 'Paid and unpaid are issued invoices. Including void invoices keeps the numbering sequence complete for your accountant.';
$lang['AdminMain.field.currency'] = 'Currency';
$lang['AdminMain.option.currency_all'] = 'All currencies';

// Export form: layout
$lang['AdminMain.section.layout'] = 'ZIP layout';
$lang['AdminMain.field.folders'] = 'Folders';
$lang['AdminMain.field.folder_level'] = 'Folder level %1$s'; // %1$s is the level number
$lang['AdminMain.option.folder_none'] = '— None —';
$lang['AdminMain.text.then'] = 'then';
$lang['AdminMain.field.filename'] = 'File names';
$lang['AdminMain.help.filename'] = 'Click a token to insert it. ".pdf" is added automatically, and {number} is appended if neither {number} nor {id} is used.';
$lang['AdminMain.token.number'] = 'Invoice number';
$lang['AdminMain.token.id'] = 'Internal invoice ID';
$lang['AdminMain.token.date'] = 'Date chosen under "Filter by"';
$lang['AdminMain.token.billed'] = 'Invoice date';
$lang['AdminMain.token.due'] = 'Due date';
$lang['AdminMain.token.closed'] = 'Paid date';
$lang['AdminMain.token.client'] = 'Client company or name';
$lang['AdminMain.token.client_number'] = 'Client number';
$lang['AdminMain.token.status'] = 'Paid, Unpaid, Void, …';
$lang['AdminMain.token.currency'] = 'Currency code';

// Export form: contents
$lang['AdminMain.section.contents'] = 'Contents';
$lang['AdminMain.field.include_pdf'] = 'Invoice PDFs';
$lang['AdminMain.field.include_csv'] = 'Invoice list (invoices.csv)';
$lang['AdminMain.field.include_lines'] = 'Line items (line_items.csv)';
$lang['AdminMain.field.include_checksums'] = 'Checksums (SHA256SUMS)';
$lang['AdminMain.field.prefer_cache'] = 'Use stored PDFs from Blesta\'s invoice cache when available';
$lang['AdminMain.help.prefer_cache'] = 'If Settings > Billing > Invoice Settings caches PDFs, the stored file is the document exactly as it was issued. Otherwise PDFs are generated with your current invoice template.';
$lang['AdminMain.field.csv_format'] = 'CSV format';
$lang['AdminMain.option.csv_standard'] = 'Standard: comma separated, 1234.50';
$lang['AdminMain.option.csv_excel_eu'] = 'Excel (European): semicolon separated, 1234,50';

// Export form: actions
$lang['AdminMain.submit.export'] = 'Create ZIP';
$lang['AdminMain.submit.save_defaults'] = 'Save as defaults';
$lang['AdminMain.help.save_defaults'] = 'Defaults are preselected next time and used for scheduled archives. The period is never saved.';
$lang['AdminMain.text.building'] = 'Building your export… Large periods can take a few minutes. You can leave this page; the export finishes in the background and appears under Archives.';

// Preview
$lang['AdminMain.preview.title'] = 'Preview';
$lang['AdminMain.preview.updating'] = 'Updating…';
$lang['AdminMain.preview.count'] = '%1$s invoices'; // %1$s is a number
$lang['AdminMain.preview.count_one'] = '1 invoice';
$lang['AdminMain.preview.none'] = 'No invoices match these filters.';
$lang['AdminMain.preview.none_hint'] = 'Try another period, add statuses, or filter by a different date.';
$lang['AdminMain.preview.period'] = '%1$s to %2$s by %3$s'; // %1$s first day, %2$s last day, %3$s date basis (lowercase)
$lang['AdminMain.preview.totals'] = 'Totals';
$lang['AdminMain.preview.totals_note'] = 'Paid and unpaid invoices only.';
$lang['AdminMain.preview.heading.currency'] = 'Currency';
$lang['AdminMain.preview.heading.total'] = 'Total';
$lang['AdminMain.preview.heading.paid'] = 'Paid';
$lang['AdminMain.preview.heading.due'] = 'Outstanding';
$lang['AdminMain.preview.structure'] = 'Inside the ZIP';
$lang['AdminMain.preview.more'] = '… and %1$s more'; // %1$s is a number
$lang['AdminMain.preview.no_pdfs'] = 'No PDFs (CSV only)';
$lang['AdminMain.preview.large'] = 'This export generates %1$s PDFs and may take a few minutes.'; // %1$s is a number
$lang['AdminMain.preview.error'] = 'The preview could not be updated. Your filters are still valid; try again.';

// Archives
$lang['AdminMain.archives.heading.period'] = 'Period';
$lang['AdminMain.archives.heading.contents'] = 'Invoices';
$lang['AdminMain.archives.heading.size'] = 'Size';
$lang['AdminMain.archives.heading.created'] = 'Created';
$lang['AdminMain.archives.heading.options'] = 'Actions';
$lang['AdminMain.archives.by'] = 'by %1$s'; // %1$s is a staff name
$lang['AdminMain.archives.by_schedule'] = 'by the monthly schedule';
$lang['AdminMain.archives.download'] = 'Download';
$lang['AdminMain.archives.delete'] = 'Delete';
$lang['AdminMain.archives.confirm_delete'] = 'Delete this export? The ZIP file is removed from the server.';
$lang['AdminMain.archives.empty'] = 'No exports yet';
$lang['AdminMain.archives.empty_hint'] = 'Create one on the Export tab, or turn on monthly archives under Schedule.';
$lang['AdminMain.archives.go_export'] = 'Create an export';
$lang['AdminMain.archives.errors'] = '%1$s without PDF'; // %1$s is a number
$lang['AdminMain.archives.errors_title'] = 'These invoices are listed in errors.txt inside the ZIP';
$lang['AdminMain.archives.missing'] = 'File missing';
$lang['AdminMain.archives.checksum'] = 'SHA-256 of the ZIP file. Click to copy.';
$lang['AdminMain.archives.copied'] = 'Copied';
$lang['AdminMain.archives.ready_title'] = 'Your export is ready';
$lang['AdminMain.archives.ready'] = '%1$s invoices, %2$s. Your download should start automatically.'; // %1$s count, %2$s size
$lang['AdminMain.archives.ready_errors'] = '%1$s invoice(s) could not be rendered as PDF; they are listed in errors.txt.'; // %1$s count
$lang['AdminMain.archives.ready_link'] = 'Download again';
$lang['AdminMain.archives.retention_manual_days'] = 'Manual exports are deleted after %1$s days.'; // %1$s is a number
$lang['AdminMain.archives.retention_manual_keep'] = 'Manual exports are kept until you delete them.';
$lang['AdminMain.archives.retention_scheduled_months'] = 'Scheduled archives are deleted after %1$s months.'; // %1$s is a number
$lang['AdminMain.archives.retention_scheduled_keep'] = 'Scheduled archives are kept until you delete them.';
$lang['AdminMain.archives.retention_change'] = 'Change';

// Schedule
$lang['AdminMain.schedule.section'] = 'Monthly archive';
$lang['AdminMain.field.schedule_enabled'] = 'Archive the previous month automatically';
$lang['AdminMain.help.schedule_enabled'] = 'Uses your saved export defaults. Archives appear under Archives.';
$lang['AdminMain.field.schedule_day'] = 'Run on day';
$lang['AdminMain.help.schedule_day'] = 'Day of the month in the company timezone (%1$s). A later day gives time to void or correct invoices after month end.'; // %1$s is the timezone
$lang['AdminMain.schedule.section_retention'] = 'Retention';
$lang['AdminMain.field.retain_manual_days'] = 'Delete manual exports after';
$lang['AdminMain.field.retain_scheduled_months'] = 'Delete scheduled archives after';
$lang['AdminMain.unit.days'] = 'days';
$lang['AdminMain.unit.months'] = 'months';
$lang['AdminMain.help.retention'] = '0 keeps them forever. Check how long your bookkeeping rules require you to keep invoices (for example 5 years in Norway) before shortening this.';
$lang['AdminMain.schedule.section_status'] = 'Status';
$lang['AdminMain.schedule.next'] = 'Next archive';
$lang['AdminMain.schedule.next_value'] = '%1$s, on %2$s'; // %1$s month, %2$s date
$lang['AdminMain.schedule.next_pending'] = '%1$s, at the next cron run'; // %1$s month
$lang['AdminMain.schedule.off'] = 'Off';
$lang['AdminMain.schedule.last'] = 'Last scheduled archive';
$lang['AdminMain.schedule.last_none'] = 'None yet';
$lang['AdminMain.schedule.storage'] = 'Storage folder';
$lang['AdminMain.schedule.storage_ok'] = 'Writable';
$lang['AdminMain.schedule.storage_bad'] = 'Not writable — set a valid Uploads Directory under Settings > System > General';
$lang['AdminMain.schedule.zip'] = 'PHP zip extension';
$lang['AdminMain.schedule.zip_ok'] = 'Installed';
$lang['AdminMain.schedule.zip_bad'] = 'Missing — install php-zip';
$lang['AdminMain.schedule.cache'] = 'Invoice PDF cache';
$lang['AdminMain.schedule.cache_on'] = 'On — exports contain the documents as issued';
$lang['AdminMain.schedule.cache_off'] = 'Off — PDFs are generated with the current invoice template';
$lang['AdminMain.schedule.cron'] = 'Cron';
$lang['AdminMain.schedule.cron_value'] = 'Daily at %1$s UTC with Blesta\'s cron (Settings > System > Automation)'; // %1$s time
$lang['AdminMain.schedule.version'] = 'Blesta / plugin';
$lang['AdminMain.submit.save_schedule'] = 'Save';

// Messages
$lang['AdminMain.!success.defaults_saved'] = 'Export defaults saved.';
$lang['AdminMain.!success.schedule_saved'] = 'Schedule saved.';
$lang['AdminMain.!success.deleted'] = 'Export deleted.';
$lang['AdminMain.!error.not_found'] = 'That export no longer exists.';
$lang['AdminMain.!error.file_missing'] = 'The ZIP file for this export is missing from the server.';
