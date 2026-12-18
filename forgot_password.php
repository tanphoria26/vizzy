<?php
require_once 'config.php';
require_guest($pdo);
$pageTitle = 'Forgot password';
$notice = '';
$resetLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim($_POST['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $notice = 'Please enter a valid email address.';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        // Keep the response generic so the page does not reveal whether an email is registered.
        $notice = 'If the email is registered, a password reset link has been generated.';
        if ($user) {
            $token = bin2hex(random_bytes(32));
            $hash = password_hash($token, PASSWORD_DEFAULT);
            $expires = date('Y-m-d H:i:s', time() + 3600);
            $save = $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)');
            $save->execute([$user['id'], $hash, $expires]);
            // Local-development delivery: display the link for testing. Configure SMTP before production.
            $resetLink = BASE_URL . '/reset_password.php?token=' . urlencode($token);
        }
    }
}
require 'partials_header.php';
?>
<section class="auth-card">
    <p class="eyebrow">ACCOUNT RECOVERY</p>
    <h1>Forgot password?</h1>
    <p class="muted">Enter the email address linked to your VIZZY account.</p>
    <?php if ($notice): ?><div class="alert success"><?= e($notice) ?></div><?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label>Email address</label>
        <input type="email" name="email" required autocomplete="email">
        <button class="btn" type="submit">Generate reset link</button>
    </form>
    <?php if ($resetLink): ?>
        <div class="dev-link"><strong>Local testing reset link</strong><br><a href="<?= e($resetLink) ?>">Open reset password page</a><p class="hint">For this classroom/local version, the link is displayed here instead of emailed. Do not use this method in a live system.</p></div>
    <?php endif; ?>
    <p class="auth-switch"><a href="login.php">Back to login</a></p>
</section>
<?php require 'partials_footer.php'; ?>
