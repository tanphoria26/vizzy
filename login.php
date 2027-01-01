<?php
require_once 'config.php';
require_guest($pdo);
$pageTitle = 'Log in';
$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter a valid email address and password.';
    } else {
        $stmt = $pdo->prepare('SELECT id, password FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            redirect('dashboard.php');
        }
        $error = 'Incorrect email or password.';
    }
}
require 'partials_header.php';
?>

<section class="auth-card">
    <p class="eyebrow">WELCOME BACK</p>
    <h1>Log in to VIZZY</h1>
    <p class="muted">Enter your account details to continue.</p>
    <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
    <?php show_flash(); ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label>Email address</label>
        <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email">
        <label>Password</label>
        <input type="password" name="password" required autocomplete="current-password">
        <div class="form-row right"><a href="forgot_password.php">Forgot password?</a></div>
        <button class="btn" type="submit">Log in</button>
    </form>
    <p class="auth-switch">New to VIZZY? <a href="register.php">Create an account</a></p>
</section>
<?php require 'partials_footer.php'; ?>
