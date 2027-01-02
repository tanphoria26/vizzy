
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

<<<<<<< HEAD


=======
>>>>>>> e75b37f38b65d0a3fd2bcb16aadbfa2eca14c9b5
<link rel="stylesheet" href="styles/login.css">

<style>
/* Keep login page centered */
.container {
    width: min(100% - 36px, 1040px) !important;
    max-width: 1040px !important;
    margin-left: auto !important;
    margin-right: auto !important;
}

.topbar .brand img {
    content: url("vizzy-logo.jpeg");
}

/* Cards and panels */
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

@media (max-width: 600px) {
    .mini-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<section class="auth-card">

    <p class="eyebrow">WELCOME BACK</p>

    <h1>Log in to VIZZY</h1>

    <p class="muted">
        Enter your account details to continue.
    </p>

    <?php if ($error): ?>
        <div class="alert error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <?php show_flash(); ?>

    <form method="post">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(csrf_token()) ?>"
        >

        <label>Email address</label>

        <input
            type="email"
            name="email"
            value="<?= e($email) ?>"
            required
            autocomplete="email"
        >

        <label>Password</label>

        <input
            type="password"
            name="password"
            required
            autocomplete="current-password"
        >

        <div class="form-row right">
            <a href="forgot_password.php">Forgot password?</a>
        </div>

        <button class="btn" type="submit">
            Log in
        </button>

    </form>

    <p class="auth-switch">
        New to VIZZY?
        <a href="register.php">Create an account</a>
    </p>

</section>

<?php require 'partials_footer.php'; ?>

