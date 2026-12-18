<?php
require_once 'config.php';
$user = require_login($pdo);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    session_start();
    set_flash('success', 'You have been logged out successfully.');
    redirect('login.php');
}
$pageTitle = 'Logout';
require 'partials_header.php';
?>
<section class="auth-card">
    <p class="eyebrow">SECURE SESSION</p>
    <h1>Log out?</h1>
    <p class="muted">Are you sure you want to log out of your VIZZY account?</p>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <button class="btn" type="submit">Yes, log me out</button>
        <a class="btn btn-light btn-link" href="dashboard.php">Cancel</a>
    </form>
</section>
<?php require 'partials_footer.php'; ?>
