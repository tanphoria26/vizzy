<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('POST required.'); }
verify_csrf();
unset($_SESSION['sheetview_google_token']);
header('Location: ../index.php?google=disconnected');
exit;
