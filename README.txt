VIZZY — AUTHENTICATION & ACCOUNT MANAGEMENT
Built with PHP 8+, MySQL, PDO, HTML and CSS. Designed for XAMPP/phpMyAdmin.

SETUP
1. Install/start XAMPP. Start Apache and MySQL.
2. Copy the entire VIZZY_Authentication folder into: C:\xampp\htdocs\
3. Open http://localhost/phpmyadmin
4. Select the Import tab and import database.sql.
   The script creates vizzy_db and the required tables.
5. Open config.php and confirm DB_HOST, DB_NAME, DB_USER and DB_PASS.
6. Set BASE_URL to your local folder URL. Default: http://localhost/vizzy
   If you keep this folder name, rename VIZZY_Authentication to vizzy.
7. Open http://localhost/vizzy/register.php and create a test account.

FEATURES
- Registration with validation and password_hash()
- Login with password_verify() and session ID regeneration
- Forgot/reset password with a one-hour, single-use token
- My Profile: update name/email and upload profile picture (JPG/PNG/WEBP, max 2MB)
- Notification centre: list, mark one read, mark all read
- Logout confirmation, session clearing and redirect to login
- PDO prepared statements, CSRF tokens and authenticated page guards

PASSWORD RESET NOTE
This classroom version displays the reset link on the Forgot Password page so the flow can be tested locally without configuring an email service. For production, send the link through an SMTP email provider and do not display it on screen. Also use HTTPS and update BASE_URL.

TEST CHECKLIST
1. Register using a new email.
2. Try registering again with the same email (should be rejected).
3. Log out, then log in with the correct password.
4. Try an incorrect password (should be rejected).
5. Use Forgot Password, open the generated local reset link, and set a new password.
6. Try the old password (should fail); try the new password (should work).
7. Update profile name/email and upload a valid profile picture.
8. Open Notifications and mark the welcome notification as read.
9. Log out and try opening dashboard.php directly (should redirect to login).

IMPORTANT
- This is Pia's authentication/account-management module. The dashboard is a simple placeholder so the authentication journey can be tested. Link it to the main VIZZY application/dashboard when the group integrates modules.
- Ensure PHP has file uploads enabled. The uploads folder must be writable by Apache.
- Do not commit real user data, passwords, or production secrets to GitHub.
