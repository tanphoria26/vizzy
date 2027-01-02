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

<link rel="stylesheet" href="styles/login.css">

<style>
body {
  background:
    radial-gradient(ellipse at 10% 8%, rgba(255, 216, 234, .92), transparent 43%),
    radial-gradient(ellipse at 88% 90%, rgba(224, 215, 255, .64), transparent 47%),
    linear-gradient(130deg, #fff 8%, #fff5fa 57%, #f5f1ff 100%);
}

/* Keep the login page centered without the authenticated sidebar offset. */
.container {
  width: min(100% - 36px, 1040px) !important;
  max-width: 1040px !important;
  margin-left: auto !important;
  margin-right: auto !important;
}

.topbar .brand img {
  content: url("vizzy-logo.jpeg");
}

/* =========================
   CARDS & PANELS
========================= */
.auth-card,
.content-card,
.welcome-panel {
  background: rgba(255, 255, 255, .97);
  border: 1px solid var(--line);
  border-radius: 24px;
  box-shadow: var(--shadow);
}

.auth-card {
  width: min(100%, 460px);
  margin: 0 auto;
  padding: clamp(26px, 4vw, 40px);
}

.content-card {
  width: 100%;
  padding: clamp(24px, 4vw, 38px);
}

.welcome-panel {
  padding: clamp(28px, 5vw, 52px);
  background: linear-gradient(120deg, #fff 35%, #fff0f6 100%);
}

.mini-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 16px;
  margin-top: 20px;
}

.mini-card {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 22px;
  color: var(--ink);
  background: #fff;
  border: 1px solid var(--line);
  border-radius: 17px;
  box-shadow: 0 8px 25px rgba(126, 35, 75, .04);
}

.mini-card span:last-child {
  color: var(--muted);
  font-size: 13px;
  line-height: 1.5;
}

.mini-icon {
  color: var(--wine);
  font-size: 24px;
}

</style>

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
