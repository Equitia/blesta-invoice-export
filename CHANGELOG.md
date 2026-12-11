# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [1.0.0] - 2026-12-11

### Added
- Export invoices to a ZIP for a calendar month or any date range, filtered by invoice date, paid date or due date.
- Status filter (paid, unpaid, void, pro forma, draft) and currency filter.
- Folder layout with up to three levels (year, month, status, currency, client) and a file-name pattern with tokens.
- `invoices.csv` and `line_items.csv` in a standard or Excel-for-Europe dialect, a `README.txt` summary and `SHA256SUMS`.
- Live preview with invoice counts, totals per currency and a sample of the ZIP structure.
- Archives: every export is stored on the server and can be downloaded again; retention rules for manual and scheduled exports.
- Scheduled monthly archive of the previous month on a chosen day, using the saved export defaults.
- Uses Blesta's cached (as-issued) invoice PDFs when the invoice cache stores PDFs.
- Blesta 5 (default admin theme) and Blesta 6 (Paradigm, light and dark mode) support.
