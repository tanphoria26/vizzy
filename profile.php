
<?php
require_once 'config.php';

$user = require_login($pdo);
$pageTitle = 'My Profile';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'profile';

    if ($action === 'profile') {
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));

        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = 'Name is required and must be 100 characters or fewer.';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address.';
        }

        $check = $pdo->prepare(
            'SELECT id FROM users WHERE email = ? AND id <> ?'
        );
        $check->execute([$email, $user['id']]);

        if ($check->fetch()) {
            $errors[] = 'That email address is already used by another account.';
        }

        $picture = $user['profile_picture'];

        if (!empty($_FILES['profile_picture']['name'])) {
            $file = $_FILES['profile_picture'];

            $allowed = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            $mime = mime_content_type($file['tmp_name']);

            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'Profile picture upload failed.';
            } elseif (!isset($allowed[$mime])) {
                $errors[] = 'Profile picture must be JPG, PNG, or WEBP.';
            } elseif ($file['size'] > 2 * 1024 * 1024) {
                $errors[] = 'Profile picture must be 2MB or smaller.';
            } else {
                $folder = __DIR__ . '/uploads/profiles';

                if (!is_dir($folder)) {
                    mkdir($folder, 0755, true);
                }

                $filename = 'user_' . $user['id'] . '_' .
                    bin2hex(random_bytes(6)) . '.' . $allowed[$mime];

                if (move_uploaded_file($file['tmp_name'], $folder . '/' . $filename)) {
                    $picture = 'uploads/profiles/' . $filename;
                } else {
                    $errors[] = 'Could not save the uploaded picture.';
                }
            }
        }

        if (!$errors) {
            $u = $pdo->prepare(
                'UPDATE users SET name = ?, email = ?, profile_picture = ? WHERE id = ?'
            );

            $u->execute([
                $name,
                $email,
                $picture,
                $user['id']
            ]);

            set_flash('success', 'Profile details updated successfully.');
            redirect('profile.php');
        }

        $user['name'] = $name;
        $user['email'] = $email;
        $user['profile_picture'] = $picture;

    } elseif ($action === 'password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $q = $pdo->prepare('SELECT password FROM users WHERE id = ?');
        $q->execute([$user['id']]);

        $hash = $q->fetchColumn();

        if (!$hash || !password_verify($current, $hash)) {
            $errors[] = 'Current password is incorrect.';
        }

        if (strlen($new) < 8) {
            $errors[] = 'New password must contain at least 8 characters.';
        }

        if ($new !== $confirm) {
            $errors[] = 'New password and confirmation do not match.';
        }

        if (!$errors) {
            $u = $pdo->prepare(
                'UPDATE users SET password = ? WHERE id = ?'
            );

            $u->execute([
                password_hash($new, PASSWORD_DEFAULT),
                $user['id']
            ]);

            set_flash('success', 'Password changed successfully.');
            redirect('profile.php');
        }
    }
}

$joined = date('d F Y', strtotime($user['created_at']));

require 'partials_header.php';
?>

<link rel="stylesheet" href="assets/dashboard.css">

<style>
/* PROFILE PAGE WITHOUT LEFT SIDEBAR */

.vizzy-shell {
    display: block !important;
    width: 100% !important;
    max-width: none !important;
    min-height: 100vh;
    box-sizing: border-box;
}

.vizzy-shell .side-nav {
    display: none !important;
}

.vizzy-shell .dash-main {
    display: block !important;
    width: 100% !important;
    max-width: none !important;
    margin: 0 !important;
    padding: 35px 45px 50px !important;
    box-sizing: border-box;
    grid-column: 1 / -1 !important;
}

@media (max-width: 768px) {
    .vizzy-shell .dash-main {
        padding: 25px 18px 40px !important;
    }
}
</style>

<div class="vizzy-shell">

    <main class="dash-main">

        <div class="dash-topline">
            <div>
                <span class="crumb">ACCOUNT / SETTINGS</span>
                <h1>My Profile</h1>
                <p class="subheading">
                    Manage your personal information and account security.
                </p>
            </div>

            <a class="btn-outline" href="dashboard.php">
                ← Back to workspace
            </a>
        </div>

        <?php show_flash(); ?>

        <?php if ($errors): ?>
            <div class="alert error">
                <?php foreach ($errors as $error): ?>
                    <div><?= e($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="profile-layout">

            <!-- PERSONAL INFORMATION -->

            <section class="profile-card">

                <div class="profile-card-head">

                    <div class="profile-avatar-large">
                        <?php if (!empty($user['profile_picture'])): ?>
                            <img
                                src="<?= e($user['profile_picture']) ?>"
                                alt="Profile picture"
                            >
                        <?php else: ?>
                            <?= e(strtoupper(mb_substr($user['name'], 0, 1))) ?>
                        <?php endif; ?>
                    </div>

                    <div>
                        <span class="eyebrow">YOUR ACCOUNT</span>
                        <h2><?= e($user['name']) ?></h2>
                        <p><?= e($user['email']) ?></p>
                        <small>Member since <?= e($joined) ?></small>
                    </div>

                </div>

                <div class="profile-divider"></div>

                <h3>Personal information</h3>

                <p class="profile-muted">
                    Keep your name and email address up to date.
                </p>

                <form
                    method="post"
                    enctype="multipart/form-data"
                    class="profile-form"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(csrf_token()) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="profile"
                    >

                    <label for="name">Full name</label>

                    <input
                        id="name"
                        type="text"
                        name="name"
                        value="<?= e($user['name']) ?>"
                        maxlength="100"
                        required
                    >

                    <label for="email">Email address</label>

                    <input
                        id="email"
                        type="email"
                        name="email"
                        value="<?= e($user['email']) ?>"
                        required
                    >

                    <label for="profile_picture">Profile photo</label>

                    <input
                        id="profile_picture"
                        type="file"
                        name="profile_picture"
                        accept="image/png,image/jpeg,image/webp"
                    >

                    <small class="hint">
                        JPG, PNG or WEBP. Maximum 2 MB.
                    </small>

                    <button
                        class="btn-primary profile-submit"
                        type="submit"
                    >
                        Save profile changes
                    </button>

                </form>

            </section>

            <!-- ACCOUNT SECURITY -->

            <section class="profile-card security-card">

                <span class="security-icon">♙</span>

                <h3>Account security</h3>

                <p class="profile-muted">
                    Change your password regularly to help protect your VIZZY account.
                </p>

                <form method="post" class="profile-form">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(csrf_token()) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="password"
                    >

                    <label for="current_password">Current password</label>

                    <input
                        id="current_password"
                        type="password"
                        name="current_password"
                        autocomplete="current-password"
                        required
                    >

                    <label for="new_password">New password</label>

                    <input
                        id="new_password"
                        type="password"
                        name="new_password"
                        minlength="8"
                        autocomplete="new-password"
                        required
                    >

                    <small class="hint">
                        Use at least 8 characters.
                    </small>

                    <label for="confirm_password">Confirm new password</label>

                    <input
                        id="confirm_password"
                        type="password"
                        name="confirm_password"
                        minlength="8"
                        autocomplete="new-password"
                        required
                    >

                    <button
                        class="btn-primary profile-submit"
                        type="submit"
                    >
                        Update password
                    </button>

                </form>

            </section>

        </div>

    </main>

</div>

<?php require 'partials_footer.php'; ?>
