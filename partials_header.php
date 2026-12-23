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
=======
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> | VIZZY</title>
<link rel="stylesheet" href="assets/style.css">
>>>>>>> d2acb3a743f8a4932201f3a461b06d443769b6c5
</head>
<body>
<header class="topbar">
<a class="brand" href="<?= !empty($_SESSION['user_id']) ? 'dashboard.php' : 'login.php' ?>"><img src="vizzy-logo.webp" alt="VIZZY"></a>
<?php if (!empty($_SESSION['user_id'])): ?>
<nav><a href="dashboard.php">Home</a><a href="my_dashboards.php">My Dashboards</a><a href="templates.php">Templates</a><a href="profile.php">My Profile</a><a href="notifications.php">Notifications</a><a href="logout.php">Logout</a></nav>
<?php endif; ?>
</header>
<main class="container">
