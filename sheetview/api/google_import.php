<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
if (!is_file(__DIR__ . '/../vendor/autoload.php')) json_response(500, ['error'=>'Google API library is missing. Run composer require google/apiclient:^2.']);
require_once __DIR__ . '/../vendor/autoload.php';
function sheetview_parse_google_url(string $url): array {
    if (!preg_match('~^https://docs\.google\.com/spreadsheets/d/([a-zA-Z0-9_-]+)~', $url, $m)) throw new RuntimeException('Please paste a valid Google Sheets URL.');
    return [$m[1], 'A:ZZ'];
}
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_response(405, ['error'=>'POST required.']);
    verify_csrf();
    if (empty($_SESSION['sheetview_google_token'])) json_response(401, ['error'=>'Connect your Google Account first.']);
    $cfgFile = __DIR__ . '/../config/google.php';
    if (!is_file($cfgFile)) json_response(500, ['error'=>'Google OAuth configuration is missing.']);
    $cfg = require $cfgFile;
    [$spreadsheetId, $range] = sheetview_parse_google_url(trim((string)($_POST['url'] ?? '')));
    $client = new Google\Client();
    $client->setClientId($cfg['client_id']); $client->setClientSecret($cfg['client_secret']); $client->setRedirectUri($cfg['redirect_uri']);
    $token = $_SESSION['sheetview_google_token'];
    $client->setAccessToken($token);
    if ($client->isAccessTokenExpired()) {
        $refresh = $client->getRefreshToken() ?: ($token['refresh_token'] ?? null);
        if (!$refresh) json_response(401, ['error'=>'Google session expired. Disconnect and connect your Google Account again.']);
        $newToken = $client->fetchAccessTokenWithRefreshToken($refresh);
        if (isset($newToken['error'])) json_response(401, ['error'=>'Google authorization expired. Please connect again.']);
        if (empty($newToken['refresh_token'])) $newToken['refresh_token'] = $refresh;
        $_SESSION['sheetview_google_token'] = $newToken;
        $client->setAccessToken($newToken);
    }
    $service = new Google\Service\Sheets($client);
    $meta = $service->spreadsheets->get($spreadsheetId, ['fields'=>'properties.title,sheets.properties.title']);
    $firstSheet = $meta->getSheets()[0]->getProperties()->getTitle() ?? 'Sheet1';
    $safeTitle = str_replace("'", "''", $firstSheet);
    $values = $service->spreadsheets_values->get($spreadsheetId, "'{$safeTitle}'!{$range}")->getValues() ?? [];
    if (!$values) throw new RuntimeException('This spreadsheet has no readable data.');
    $headers = []; foreach ($values[0] as $i=>$v) { $h=trim((string)$v); if ($h==='') $h='Column '.($i+1); $base=$h; $n=2; while (in_array(mb_strtolower($h), array_map('mb_strtolower',$headers), true)) $h=$base.' ('.$n++.')'; $headers[]=$h; }
    $rows=[]; foreach (array_slice($values,1) as $row) { $item=[]; foreach ($headers as $i=>$h) $item[$h]=isset($row[$i])?(string)$row[$i]:''; if (count(array_filter($item,fn($v)=>trim($v)!==''))>0) $rows[]=$item; }
    if (count($rows)>20000) throw new RuntimeException('This starter supports up to 20,000 data rows per dashboard.');
    $data=['headers'=>$headers,'rows'=>$rows];
    $title=trim((string)($_POST['title']??'Google Sheets dashboard')) ?: 'Google Sheets dashboard';
    $source=$meta->getProperties()->getTitle() ?: 'Private Google Sheet';
    $stmt=db()->prepare('INSERT INTO dashboards (title, source_name, source_type, data_json, config_json) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$title,$source,'google_sheets',json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),json_encode(['mode'=>'google_oauth'])]);
    json_response(200,['id'=>(int)db()->lastInsertId(),'title'=>$title,'source'=>$source,'source_type'=>'google_sheets','data'=>$data]);
} catch (Throwable $e) {
    json_response(422,['error'=>$e instanceof PDOException?'Database connection failed. Check config/database.php and import database.sql.':$e->getMessage()]);
}
