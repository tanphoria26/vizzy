<?php
require_once 'config.php';
require_guest($pdo);
$pageTitle = 'Reset password';
$token = $_GET['token'] ?? $_POST['token'] ?? '';
$error = '';
$validReset = false;

if (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $stmt = $pdo->query('SELECT id, user_id, token_hash FROM password_resets WHERE used_at IS NULL AND expires_at > NOW() ORDER BY id DESC');
    foreach ($stmt->fetchAll() as $row) {
        if (password_verify($token, $row['token_hash'])) {
            $validReset = $row;
            break;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if (!$validReset) $error = 'This reset link is invalid, expired, or already used. Request a new link.';
    elseif (strlen($password) < 8) $error = 'Password must contain at least 8 characters.';
    elseif ($password !== $confirm) $error = 'Password and confirm password do not match.';
    else {
        $pdo->beginTransaction();
        $update = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
        $update->execute([password_hash($password, PASSWORD_DEFAULT), $validReset['user_id']]);
        $used = $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?');
        $used->execute([$validReset['id']]);
        $pdo->commit();
        set_flash('success', 'Your password has been reset. Please log in.');
        redirect('login.php');
    }
}
require 'partials_header.php';
?>
<section class="auth-card">
    <p class="eyebrow">ACCOUNT RECOVERY</p>
    <h1>Set a new password</h1>
    <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
    <?php if (!$validReset): ?>
        <div class="alert error">This reset link is invalid, expired, or already used.</div>
        <p><a href="forgot_password.php">Request another reset link</a></p>
    <?php else: ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <label>New password</label>
        <input type="password" name="password" required minlength="8" autocomplete="new-password">
        <label>Confirm new password</label>
        <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password">
        <button class="btn" type="submit">Reset password</button>
    </form>
    <?php endif; ?>
</section>
<?php require 'partials_footer.php'; ?>
