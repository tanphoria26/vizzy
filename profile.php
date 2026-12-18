<?php
require_once 'config.php';
$user = require_login($pdo);
$pageTitle = 'My Profile';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    if ($name === '' || mb_strlen($name) > 100) $errors[] = 'Name is required and must be 100 characters or fewer.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';

    $check = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
    $check->execute([$email, $user['id']]);
    if ($check->fetch()) $errors[] = 'That email address is already used by another account.';

    $picture = $user['profile_picture'];
    if (!empty($_FILES['profile_picture']['name'])) {
        $file = $_FILES['profile_picture'];
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime = mime_content_type($file['tmp_name']);
        if ($file['error'] !== UPLOAD_ERR_OK) $errors[] = 'Profile picture upload failed.';
        elseif (!isset($allowed[$mime])) $errors[] = 'Profile picture must be JPG, PNG, or WEBP.';
        elseif ($file['size'] > 2 * 1024 * 1024) $errors[] = 'Profile picture must be 2MB or smaller.';
        else {
            $folder = __DIR__ . '/uploads';
            if (!is_dir($folder)) mkdir($folder, 0755, true);
            $filename = 'profile_' . $user['id'] . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
            if (move_uploaded_file($file['tmp_name'], $folder . '/' . $filename)) $picture = 'uploads/' . $filename;
            else $errors[] = 'Could not save the uploaded profile picture.';
        }
    }

    if (!$errors) {
        $update = $pdo->prepare('UPDATE users SET name = ?, email = ?, profile_picture = ? WHERE id = ?');
        $update->execute([$name, $email, $picture, $user['id']]);
        set_flash('success', 'Your profile has been updated.');
        redirect('profile.php');
    }
    $user['name'] = $name;
    $user['email'] = $email;
}
require 'partials_header.php';
?>
<section class="content-card">
    <p class="eyebrow">ACCOUNT SETTINGS</p>
    <h1>My Profile</h1>
    <?php show_flash(); ?>
    <?php if ($errors): ?><div class="alert error"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data" class="profile-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="avatar-wrap">
            <?php if ($user['profile_picture']): ?><img class="avatar" src="<?= e($user['profile_picture']) ?>" alt="Profile picture">
            <?php else: ?><div class="avatar avatar-placeholder"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></div><?php endif; ?>
            <div><label>Profile picture</label><input type="file" name="profile_picture" accept="image/png,image/jpeg,image/webp"><small class="hint">JPG, PNG or WEBP. Maximum 2MB.</small></div>
        </div>
        <label>Full name</label>
        <input type="text" name="name" value="<?= e($user['name']) ?>" maxlength="100" required>
        <label>Email address</label>
        <input type="email" name="email" value="<?= e($user['email']) ?>" required>
        <button class="btn" type="submit">Save changes</button>
    </form>
</section>
<?php require 'partials_footer.php'; ?>
