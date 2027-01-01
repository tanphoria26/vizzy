<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
$configFile = __DIR__ . '/../config/google.php';
if (!is_file($configFile)) { header('Location: ../index.php?google=denied'); exit; }
$cfg = require $configFile;
if (str_contains($cfg['client_id'], 'PASTE_') || str_contains($cfg['client_secret'], 'PASTE_')) { header('Location: ../index.php?google=denied'); exit; }
if (!is_file(__DIR__ . '/../vendor/autoload.php')) { header('Location: ../index.php?google=denied'); exit; }
require_once __DIR__ . '/../vendor/autoload.php';
$client = new Google\Client();
$client->setClientId($cfg['client_id']);
$client->setClientSecret($cfg['client_secret']);
$client->setRedirectUri($cfg['redirect_uri']);
$client->setScopes([Google\Service\Sheets::SPREADSHEETS_READONLY]);
$client->setAccessType('offline');
$client->setPrompt('consent');
$state = bin2hex(random_bytes(24));
$_SESSION['google_oauth_state'] = $state;
$client->setState($state);
header('Location: ' . $client->createAuthUrl());
exit;
