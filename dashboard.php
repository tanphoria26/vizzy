<?php
require_once 'config.php';
$user = require_login($pdo);
$pageTitle = 'Dashboard';
require 'partials_header.php';
?>
<section class="welcome-panel">
    <p class="eyebrow">YOUR VIZZY ACCOUNT</p>
    <h1>Hello, <?= e($user['name']) ?>!</h1>
    <p class="muted">You are successfully logged in. Your account tools are ready.</p>
    <div class="dashboard-actions">
        <a class="btn" href="profile.php">Manage my profile</a>
        <a class="btn btn-light" href="notifications.php">View notifications</a>
    </div>
</section>
<section class="mini-grid">
    <a class="mini-card" href="profile.php"><span class="mini-icon">◎</span><strong>My Profile</strong><span>View and update your account details.</span></a>
    <a class="mini-card" href="notifications.php"><span class="mini-icon">♧</span><strong>Notifications</strong><span>Check your latest account updates.</span></a>
    <a class="mini-card" href="logout.php"><span class="mini-icon">↗</span><strong>Logout</strong><span>Securely sign out of VIZZY.</span></a>
</section>
<?php require 'partials_footer.php'; ?>
