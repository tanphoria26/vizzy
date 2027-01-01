# Google Cloud integration roadmap

The current SheetView build supports public Google Sheets URL import. Private Google Sheets require OAuth and are not enabled yet.

## Google Cloud Console checklist
1. Create a Google Cloud project.
2. Enable Google Sheets API and Google Drive API (needed for file picker/listing).
3. Configure the OAuth consent screen and add test users while in testing.
4. Create OAuth Client ID → Web application.
5. Add local redirect URI: `http://localhost/sheetview/google/callback.php`.
6. Keep the client secret on the PHP server only. Never expose it in frontend JavaScript or commit it to a public repository.

## Recommended least-privilege flow
- Use Google Picker to let the user explicitly select a spreadsheet.
- Request only the minimum Drive/Sheets scopes needed for the selected-file workflow.
- Read the selected spreadsheet through the Sheets API on the PHP backend.
- Store tokens securely per authenticated user; encrypt refresh tokens at rest.
- Provide disconnect/revoke controls and delete stored tokens when disconnected.

## Important
This file is a setup plan, not an active OAuth implementation. Do not advertise private Google account connection as working until the OAuth callback, token storage, picker and API read endpoint have been implemented and tested.
