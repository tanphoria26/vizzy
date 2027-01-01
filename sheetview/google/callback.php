<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
$configFile = __DIR__ . '/../config/google.php';
if (!is_file($configFile) || !is_file(__DIR__ . '/../vendor/autoload.php')) { http_response_code(500); exit('Google OAuth is not configured.'); }
$cfg = require $configFile;
require_once __DIR__ . '/../vendor/autoload.php';
if (isset($_GET['error'])) { header('Location: ../index.php?google=denied'); exit; }
$state = (string)($_GET['state'] ?? '');
if (!$state || empty($_SESSION['google_oauth_state']) || !hash_equals($_SESSION['google_oauth_state'], $state)) { http_response_code(400); exit('Invalid OAuth state. Please try connecting again.'); }
unset($_SESSION['google_oauth_state']);
if (empty($_GET['code'])) { http_response_code(400); exit('Google did not return an authorization code.'); }
$client = new Google\Client();
$client->setClientId($cfg['client_id']);
$client->setClientSecret($cfg['client_secret']);
$client->setRedirectUri($cfg['redirect_uri']);
$client->setScopes([Google\Service\Sheets::SPREADSHEETS_READONLY]);
$token = $client->fetchAccessTokenWithAuthCode((string)$_GET['code']);
if (isset($token['error'])) { http_response_code(400); exit('Google token exchange failed: ' . htmlspecialchars((string)($token['error_description'] ?? $token['error']))); }
$_SESSION['sheetview_google_token'] = $token;
header('Location: ../index.php?google=connected');
exit;
