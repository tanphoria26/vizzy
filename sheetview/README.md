# SheetView Pro — Smart Spreadsheet Analytics (Local Starter)

SheetView is a single-homepage PHP/MySQL application that imports spreadsheets and generates an interactive dashboard.

## Included
- One-page landing page; generated dashboard appears below the import section.
- Excel `.xlsx` / `.xls` and CSV upload.
- Public/shareable Google Sheets URL import (first tab by default; supports `gid=` in the URL).
- Automatic numeric/category column detection.
- KPI cards: row count, numeric total, average and a simple data-quality score.
- Smart summaries: highest metric value, blank cells and duplicate-row detection.
- Bar/line chart and category doughnut chart using Chart.js.
- Change metric, grouping field and chart type.
- Filter categories and search table rows.
- Save dashboard configuration in MySQL and export the filtered data to CSV.

## Requirements
- Laragon with PHP 8.1+ (8.2+ recommended).
- MySQL/MariaDB and phpMyAdmin.
- Composer.
- Internet access for Google Fonts and Chart.js CDN.
- Outbound HTTPS access from PHP for public Google Sheets URL import.

## Install on Laragon
1. Extract this folder to `C:\laragon\www\sheetview`.
2. Start Apache and MySQL from Laragon.
3. Open `http://localhost/phpmyadmin` and import `database.sql`.
4. Open Laragon Terminal:
   ```bash
   cd C:\laragon\www\sheetview
   composer require phpoffice/phpspreadsheet
   ```
   This package is required for `.xlsx` and `.xls`. CSV and public Google Sheets URL imports do not require it.
5. Check `config/database.php`. Default Laragon settings are usually host `127.0.0.1`, username `root`, blank password.
6. Open `http://localhost/sheetview/`.

## Google Sheets: current URL connection
The current build imports a public/shareable sheet URL:
1. In Google Sheets, click Share.
2. Set General access to `Anyone with the link` and role to `Viewer`.
3. Copy the spreadsheet URL and paste it into SheetView.
4. If the URL contains `gid=...`, that worksheet tab is imported; otherwise `gid=0` is used.
5. Press “Use this sheet”.

If the import fails, check that the sheet is publicly viewable and that PHP can make outbound HTTPS requests. This method does not access private spreadsheets.

## Private Google Sheets / Google Account connection
The homepage is designed to support this next integration, but private OAuth connection is **not active in this starter**. To enable it, configure a Google Cloud project and implement:
- Google Sheets API. Google Picker and multi-tab selection can be added in a later iteration.
- OAuth consent screen and OAuth 2.0 Web application client.
- Authorized redirect URI for the local callback, e.g. `http://localhost/sheetview/google/callback.php`.
- Encrypted per-user token storage, refresh-token handling, selected-file permissions and disconnect/revoke flow.
- The Google Picker browser flow and a backend endpoint that reads the selected spreadsheet using the authenticated token.

Do not paste OAuth client secrets into public JavaScript or commit them to a public repository. Use environment variables or a private server-side config. Google Cloud setup may require consent-screen configuration and test-user allowlisting while the app is in testing.

## Limits and production notes
- Upload limit is 10 MB (configured in `config/app.php`).
- The starter's data import is intended for small-to-medium spreadsheets; very large sheets need pagination/streaming and database redesign.
- The “Refresh data” button currently guides the user to reconnect a Google Sheets URL; it does not yet perform scheduled background sync.
- Dashboard data is stored as JSON in MySQL. For larger datasets, use normalized tables or object storage.
- This is a local single-workspace starter, not a production multi-user SaaS. Before public deployment add authentication, per-user authorization, secure secrets, rate limiting, upload validation, audit logs, backups, privacy controls and HTTPS.
- Do not expose a local development instance publicly with sensitive business data.

## Troubleshooting
- **Excel import error:** run `composer require phpoffice/phpspreadsheet` in the project folder.
- **Database error:** confirm MySQL is running and credentials in `config/database.php` are correct.
- **Google URL import error:** confirm `Anyone with the link — Viewer`, check the correct `gid`, and verify PHP outbound HTTPS access.
- **Upload rejected:** increase `upload_max_filesize` and `post_max_size` in the active Laragon `php.ini`, then restart Apache.
