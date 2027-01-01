<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

function normalize_rows(array $rows): array {
    $rows = array_values(array_filter($rows, fn($r) => is_array($r) && count(array_filter($r, fn($v) => trim((string)$v) !== '')) > 0));
    if (!$rows) throw new RuntimeException('The spreadsheet is empty.');
    $headers = [];
    foreach ($rows[0] as $i => $value) {
        $h = trim((string)$value);
        if ($h === '') $h = 'Column '.($i+1);
        $base = $h; $suffix = 2;
        while (in_array(mb_strtolower($h), array_map('mb_strtolower', $headers), true)) $h = $base.' ('.$suffix++.')';
        $headers[] = $h;
    }
    $data = [];
    foreach (array_slice($rows, 1) as $row) {
        $item = [];
        foreach ($headers as $i => $h) $item[$h] = isset($row[$i]) ? trim((string)$row[$i]) : '';
        $data[] = $item;
    }
    return ['headers'=>$headers, 'rows'=>$data];
}
function parse_csv_string(string $csv): array {
    $stream = fopen('php://temp', 'r+');
    fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $csv));
    rewind($stream);
    $first = fgets($stream);
    if ($first === false) throw new RuntimeException('The spreadsheet is empty.');
    $counts = [','=>substr_count($first, ','), ';'=>substr_count($first, ';'), "\t"=>substr_count($first, "\t")];
    $delimiter = array_search(max($counts), $counts, true);
    rewind($stream); $rows = [];
    while (($row = fgetcsv($stream, 0, $delimiter)) !== false) $rows[] = $row;
    fclose($stream);
    return normalize_rows($rows);
}
function import_google_sheet(string $url): array {
    if (!preg_match('~^https://docs\.google\.com/spreadsheets/d/([a-zA-Z0-9_-]+)~', $url, $m)) throw new RuntimeException('Please enter a valid Google Sheets URL.');
    $id = $m[1]; $gid = '0';
    $parts = parse_url($url);
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $query);
        if (isset($query['gid']) && ctype_digit((string)$query['gid'])) $gid = (string)$query['gid'];
    }
    $export = 'https://docs.google.com/spreadsheets/d/'.rawurlencode($id).'/export?format=csv&gid='.rawurlencode($gid);
    $context = stream_context_create(['http'=>['timeout'=>20,'follow_location'=>1,'header'=>"User-Agent: SheetView/1.0\r\n"]]);
    $csv = @file_get_contents($export, false, $context);
    if ($csv === false) throw new RuntimeException('Unable to read this Google Sheet. Set General access to Anyone with the link — Viewer.');
    return parse_csv_string($csv);
}
function save_dashboard(array $data, string $source, string $type, string $title): int {
    $pdo = db();
    $stmt = $pdo->prepare('INSERT INTO dashboards (title, source_name, source_type, data_json, config_json) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$title, $source, $type, json_encode($data, JSON_UNESCAPED_UNICODE), json_encode(['mode'=>'auto'])]);
    return (int)$pdo->lastInsertId();
}
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_response(405, ['error'=>'POST required.']);
    verify_csrf();
    $mode = $_POST['mode'] ?? '';
    $title = trim($_POST['title'] ?? 'Untitled business dashboard');
    if ($mode === 'google') {
        $url = trim($_POST['url'] ?? '');
        $data = import_google_sheet($url);
        $source = 'Google Sheets'; $type = 'google_sheets';
    } elseif ($mode === 'file') {
        if (!isset($_FILES['spreadsheet']) || $_FILES['spreadsheet']['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Please choose a valid spreadsheet file.');
        $file = $_FILES['spreadsheet'];
        if ($file['size'] > MAX_UPLOAD_BYTES) json_response(413, ['error'=>'File exceeds the 10 MB limit.']);
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext === 'csv') {
            $csv = file_get_contents($file['tmp_name']);
            $data = parse_csv_string($csv === false ? '' : $csv);
            $type = 'csv';
        } elseif (in_array($ext, ['xlsx','xls'], true)) {
            if (!file_exists(__DIR__.'/../vendor/autoload.php')) throw new RuntimeException('Excel reader is missing. Run: composer require phpoffice/phpspreadsheet');
            require_once __DIR__.'/../vendor/autoload.php';
            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($file['tmp_name']);
            $reader->setReadDataOnly(true);
            $book = $reader->load($file['tmp_name']);
            $data = normalize_rows($book->getActiveSheet()->toArray(null, true, true, false));
            $type = 'excel';
        } else throw new RuntimeException('Only .xlsx, .xls and .csv files are supported.');
        $source = basename($file['name']);
    } else throw new RuntimeException('Unknown import mode.');
    if (count($data['rows']) > 20000) throw new RuntimeException('This starter version supports up to 20,000 data rows per dashboard.');
    $id = save_dashboard($data, $source, $type, $title);
    json_response(200, ['id'=>$id, 'title'=>$title, 'source'=>$source, 'source_type'=>$type, 'data'=>$data]);
} catch (Throwable $e) {
    json_response(422, ['error'=>$e instanceof PDOException ? 'Database connection failed. Check config/database.php and import database.sql.' : $e->getMessage()]);
}
