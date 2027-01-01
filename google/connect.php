<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
$configFile = __DIR__ . '/../config/google.php';
if (!is_file($configFile)) { http_response_code(500); exit('Google OAuth config is missing. Copy config/google.example.php to config/google.php.'); }
$cfg = require $configFile;
if (str_contains($cfg['client_id'], 'PASTE_') || str_contains($cfg['client_secret'], 'PASTE_')) { http_response_code(500); exit('Add your Google Client ID and Client Secret in config/google.php first.'); }
if (!is_file(__DIR__ . '/../vendor/autoload.php')) { http_response_code(500); exit('Google API library is missing. Run composer require google/apiclient:^2.'); }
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
