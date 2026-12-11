# Invoice Export for Blesta

Export your Blesta invoices for a month, quarter or any date range to a single ZIP, with the PDFs sorted into
folders and CSV ledgers your accountant can import. Exports can also run monthly on their own.

**Tested on Blesta 5.x.** Blesta 6.x is supported in the code but has not been tested on a live install yet.
If you try it on Blesta 6, please [open an issue](https://github.com/Equitia/blesta-invoice-export/issues) with what you see.

## Features

- **Any period.** One click for last month, this month, last quarter, year to date or last year, or pick any month or date range. Periods follow the company timezone.
- **The right invoices.** Filter by invoice date (accrual and VAT), paid date (cash basis) or due date, by status (paid, unpaid, void, pro forma, draft) and by currency.
- **Organised ZIP.** Up to three folder levels (year, month, status, currency, client) and file names built from tokens such as `{date}_{number}_{client}`.
- **Ledgers included.** `invoices.csv` (one row per invoice with totals and the path of its PDF) and `line_items.csv`, as standard CSV or Excel for European locales (semicolon, decimal comma). Both are UTF-8 and protected against formula injection.
- **Verifiable.** Every ZIP has a `README.txt` with the filters and totals per currency, and a `SHA256SUMS` file.
- **Preview first.** A live panel shows the invoice count, totals per currency and the folder structure before anything is built.
- **As-issued PDFs.** When Blesta's invoice cache stores PDFs, the export uses those stored documents instead of re-rendering them with today's template.
- **Archives.** Every export is kept on the server for downloading again, with retention rules for manual and scheduled exports.
- **Scheduled monthly archive.** On a day you choose, the previous month is archived automatically with your saved defaults.

## Example ZIP

```
invoices-2026-11/
├── 2026-11/
│   ├── Paid/
│   │   ├── 2026-11-01_INV-2611_Ærlig Drift AS.pdf
│   │   └── 2026-11-02_INV-2613_Kari Nordmann.pdf
│   ├── Unpaid/
│   │   └── 2026-11-03_INV-2614_Fjord Hosting AS.pdf
│   └── Void/
│       └── 2026-11-04_INV-2615_Test Client.pdf
├── invoices.csv
├── line_items.csv
├── README.txt
└── SHA256SUMS
```

## Requirements

| | Blesta 5.x | Blesta 6.x |
|---|---|---|
| Status | Tested | Not tested yet |
| PHP | 7.2 or later (whatever your Blesta 5 runs) | 8.2 or later |
| PHP extensions | `zip` | `zip` |
| Admin theme | `default` | `paradigm` (light and dark) |

- Blesta's cron must be running for scheduled archives and retention (it normally is).
- The **Uploads Directory** (Settings > System > General) must be writable. Exports are stored in
  `{uploads}/{company_id}/invoice_export/`.

## Installation

1. Download `invoice_export-x.y.z.zip` from [Releases](https://github.com/Equitia/blesta-invoice-export/releases),
   or copy `plugins/invoice_export/` from this repository.
2. Upload the `invoice_export` folder to your Blesta installation's `plugins/` directory, so you have
   `plugins/invoice_export/invoice_export_plugin.php`.
3. In Blesta, go to **Settings > Company > Plugins > Available** and click **Install** next to **Invoice Export**.
4. Open **Billing > Invoice Export**.

Staff access is part of the staff group permissions, in the **Billing** section ("Invoice Export"). The staff group
that installs the plugin is granted access automatically.

### Upgrading

Replace the `plugins/invoice_export/` folder with the new version, then click **Upgrade** next to the plugin under
**Settings > Company > Plugins > Installed**.

### Uninstalling

Uninstalling removes the plugin's settings, archive records and cron task. **The ZIP files stay on disk**,
because they are business records. Delete `{uploads}/{company_id}/invoice_export/` yourself if you don't need them.

## Usage

### Export

Choose a period, the date to filter by and which statuses to include, then set the folder layout and file names.
The preview updates as you change things. **Create ZIP** builds the export, stores it under Archives and starts the
download. **Save as defaults** remembers everything except the period; scheduled archives use these defaults too.

Exports are built in the request that creates them. The page shows a progress overlay, and the export carries on
if you close the tab. Generating PDFs is the slow part: a few hundred invoices can take minutes, so make sure your
web server's request timeout (for example PHP-FPM `request_terminate_timeout` or a proxy timeout) allows it, or
enable Blesta's PDF invoice cache so stored PDFs are used instead.

### Archives

All exports, manual and scheduled, with their period, invoice counts, size and SHA-256. Exports in which some invoices
could not be rendered as PDF are flagged, and those invoices are listed in `errors.txt` inside the ZIP.

### Schedule

Turn on the monthly archive and pick the day of the month (1–28, company timezone) on which the previous month is
archived. A later day gives you time to void or correct invoices after month end. You can also set how long manual
exports and scheduled archives are kept (0 keeps them forever).

> Check how long your bookkeeping rules require you to keep invoices before setting a retention period. In Norway,
> for example, it is five years. This plugin is a convenience export, not your system of record.

## How PDFs are produced

For each invoice, the plugin tries these in order:

1. **Stored PDF.** If the company's invoice cache stores PDFs and *Use stored PDFs* is ticked, the cached file is used.
   This is the document exactly as it was issued.
2. **Your invoice template.** The PDF is generated with the company's configured invoice template, through the same
   code Blesta uses for its own invoice downloads.

If neither produces a document, the invoice is still listed in the CSVs and is named in `errors.txt`.

## Security notes

- All pages need a staff login and the *Invoice Export* permission. Changes use POST with Blesta's CSRF token.
- Archive files are only served through the plugin, after checking that the archive belongs to the current company
  and that the file is inside the storage folder. The storage folder gets a deny-all `.htaccess`. Your uploads
  directory should still be outside the web root, as Blesta recommends.
- CSV cells that start with `=`, `+`, `-` or `@` are prefixed so spreadsheet apps don't run them as formulas.

## Development

```
php tests/run.php            # unit tests for the framework-free libraries in plugins/invoice_export/lib
php tests/render_views.php   # renders every admin view in Blesta 5 and Blesta 6 modes with stub helpers
bin/build.sh                 # builds dist/invoice_export-<version>.zip
```

CI runs these on PHP 7.2 to 8.4. Pushing a `vX.Y.Z` tag that matches `config.json` publishes a release with the ZIP.

Layout:

```
plugins/invoice_export/
├── invoice_export_plugin.php      handler: install, upgrade, uninstall, nav, permissions, cron
├── invoice_export_controller.php  base controller (view setup, Blesta 5/6 UI detection)
├── controllers/admin_main.php     Export, Archives, Schedule
├── models/                        settings, archives, invoice queries and PDFs, exporter
├── lib/                           framework-free code: options, periods, paths, CSV, ZIP, UI map
├── views/default/                 .pdt templates, CSS, JS
└── language/en_us/
```

Translations are welcome: copy `language/en_us/` to your locale (for example `language/nb_no/`) and translate the values.

## License

[MIT](LICENSE) © Equitia
