
<?php
$pageTitle = $pageTitle ?? APP_NAME;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | VIZZY</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header class="topbar">

    <a class="brand" href="<?= !empty($_SESSION['user_id']) ? 'dashboard.php' : 'login.php' ?>">
        VIZZY<span>.</span>
    </a>

    <?php if (!empty($_SESSION['user_id'])): ?>
    <nav>
        <a href="dashboard.php">Dashboard</a>
        <a href="profile.php">My Profile</a>
        <a href="analytics.php">Analytics</a>
        <a href="analytics_download.php">Download Data</a>
        <a href="analytics_share.php">Share Dashboard</a>
        <a href="notifications.php">Notifications</a>
        <a href="logout.php">Logout</a>
    </nav>
    <?php endif; ?>

</header>

<main class="container">
