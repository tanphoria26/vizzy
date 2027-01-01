# SheetView Google OAuth (local Laragon)

## What this integration does
- Connects a Google account with OAuth 2.0.
- Lets the user paste a private Google Sheets URL after connecting.
- Reads the first worksheet through the Google Sheets API.
- Imports the values into the existing SheetView dashboard engine.
- Supports token refresh while the PHP session remains active.

This first local version stores the OAuth token in the PHP session. It is intended for a single-user local development environment, not a multi-user public deployment. For production, add user authentication and encrypted per-user token storage.

## 1. Install dependencies
Open Laragon Terminal in the project folder and run:

```bash
composer install
```

If Composer reports a platform PHP extension issue, enable the required extension in Laragon's active php.ini and retry.

## 2. Add your credentials
Copy `config/google.example.php` to `config/google.php`.
Open `config/google.php` and replace the two placeholder strings with the Client ID and Client Secret from Google Cloud. Do not share this file or upload it to GitHub.

## 3. Check Google Cloud settings
- APIs: Google Sheets API enabled.
- OAuth client type: Web application.
- Authorized JavaScript origin: `http://localhost` (not needed for this server-side flow, but harmless if already added).
- Authorized redirect URI: `http://localhost/sheetview/google/callback.php`.
- OAuth audience: External; add your own Google account under Test users while the app is in Testing.

This implementation requests only `https://www.googleapis.com/auth/spreadsheets.readonly`. It does not use Google Picker or list Drive files. User selects a file by pasting its URL; the account must have permission to read it.

## 4. Run
Start Apache and MySQL, import `database.sql` if not already done, then visit `http://localhost/sheetview/`.
Click Google Sheets URL, then Connect Google Account. Approve the consent screen. Paste the private spreadsheet URL and click Use this sheet.

## Notes
- If your folder URL differs, update `redirect_uri` in `config/google.php` and the exact Authorized redirect URI in Google Cloud.
- If you change OAuth scopes, Google may require the user to consent again.
- The first worksheet is imported in this starter. Multi-tab selection and Google Picker can be added next.
- For a production multi-user app, do not rely on PHP session token storage. Store encrypted tokens per authenticated user and implement account isolation, HTTPS, CSRF protections, revocation and privacy controls.
