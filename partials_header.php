
<?php
$pageTitle = $pageTitle ?? APP_NAME;
?>
<!doctype html>
<html lang="en">
<head>
<<<<<<< HEAD
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | VIZZY</title>
    <link rel="stylesheet" href="style.css">
<<<<<<< HEAD
=======
=======
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> | VIZZY</title>
<link rel="stylesheet" href="assets/style.css">
>>>>>>> d2acb3a743f8a4932201f3a461b06d443769b6c5
>>>>>>> 7b4409555fccb3ba279bab676dee9c9a4980aa34
</head>
<body>

<header class="topbar">
<<<<<<< HEAD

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

=======
<a class="brand" href="<?= !empty($_SESSION['user_id']) ? 'dashboard.php' : 'login.php' ?>"><img src="vizzy-logo.webp" alt="VIZZY"></a>
<?php if (!empty($_SESSION['user_id'])): ?>
<nav><a href="dashboard.php">Home</a><a href="my_dashboards.php">My Dashboards</a><a href="templates.php">Templates</a><a href="profile.php">My Profile</a><a href="notifications.php">Notifications</a><a href="logout.php">Logout</a></nav>
<?php endif; ?>
>>>>>>> 7b4409555fccb3ba279bab676dee9c9a4980aa34
</header>

<main class="container">
