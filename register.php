<?php
require_once 'config.php';
require_guest($pdo);
$pageTitle = 'Create account';
$errors = [];
$name = $email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($name === '' || mb_strlen($name) > 100) $errors[] = 'Please enter your name (maximum 100 characters).';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (strlen($password) < 8) $errors[] = 'Password must contain at least 8 characters.';
    if ($password !== $confirm) $errors[] = 'Password and confirm password do not match.';

    if (!$errors) {
        $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $check->execute([$email]);
        if ($check->fetch()) {
            $errors[] = 'This email is already registered. Please log in instead.';
        } else {
            $stmt = $pdo->prepare('INSERT INTO users (name, email, password) VALUES (?, ?, ?)');
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int)$pdo->lastInsertId();
            $note = $pdo->prepare('INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)');
            $note->execute([$userId, 'Welcome to VIZZY!', 'Your account has been created successfully. You can manage your account from My Profile.']);
            session_regenerate_id(true);
            $_SESSION['user_id'] = $userId;
            redirect('dashboard.php');
        }
    }
}
require 'partials_header.php';
?>
<section class="auth-card">
    <p class="eyebrow">GET STARTED</p>
    <h1>Create your account</h1>
    <p class="muted">Join VIZZY and get started.</p>
    <?php show_flash(); ?>
    <?php if ($errors): ?><div class="alert error"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>
    <form method="post" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label>Full name</label>
        <input type="text" name="name" value="<?= e($name) ?>" maxlength="100" required autocomplete="name">
        <label>Email address</label>
        <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email">
        <label>Password</label>
        <input type="password" name="password" required minlength="8" autocomplete="new-password">
        <small class="hint">Use at least 8 characters.</small>
        <label>Confirm password</label>
        <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password">
        <button class="btn" type="submit">Create account</button>
    </form>
    <p class="auth-switch">Already have an account? <a href="login.php">Log in</a></p>
</section>
<?php require 'partials_footer.php'; ?>
