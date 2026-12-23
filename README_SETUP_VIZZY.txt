VIZZY - UPDATED TEMPLATE / EXCEL GENERATION BUILD

WHAT IS NEW
1. Clicking Use template opens a setup page instead of creating an empty dashboard.
2. Choose an Excel .xlsx or .csv file, set the dashboard name, then press Generate dashboard.
3. VIZZY imports the first worksheet, uses the first row as column headers, saves the data to the logged-in user's dataset, and opens the generated dashboard.
4. Profile page has a cleaner layout, editable name/email/photo, and a working change-password form.
5. Dashboard delete is a soft delete and goes to Recycle Bin.

INSTALL (XAMPP)
1. Back up your existing vizzy-main folder and database first.
2. Extract this complete folder to C:\xampp\htdocs\vizzy-main\ . The path must contain index.php, config.php and templates.php directly.
3. Start Apache and MySQL in XAMPP.
4. Open phpMyAdmin -> SQL and run INSTALL_ALL.sql once for a fresh database. If you already have VIZZY data, DO NOT run INSTALL_ALL.sql over the existing tables; back up first and use the existing database migration process instead.
5. Excel .xlsx reading uses PhpSpreadsheet. Install Composer for Windows if needed, open Command Prompt in C:\xampp\htdocs\vizzy-main and run: composer install
   This creates the vendor folder. CSV uploads work without Composer. Excel .xls is not supported; open it in Excel and Save As .xlsx.
6. Open http://localhost/vizzy-main/ and log in.
7. Open Templates -> choose a template -> Use template -> enter a dashboard name -> choose .xlsx or .csv -> Generate dashboard.

SPREADSHEET FORMAT
- First worksheet is imported.
- First row must contain headings (for example Date, Product, Quantity, Revenue).
- Each following row is one record.
- Include numeric columns for useful totals and charts.
- Up to 20,000 rows and 15 MB per upload.

IMPORTANT
- The generated dashboard uses the imported data snapshot. It does not alter the original Excel file.
- Google Sheets import is still a separate workflow; private Google OAuth requires Google Cloud credentials.
- Test in your own XAMPP environment because PHP extensions, Composer, database state and local settings vary.
