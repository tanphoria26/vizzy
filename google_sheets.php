
<?php
require_once 'config.php';

$user = require_login($pdo);
$pageTitle = 'Connect Google Sheets';
$errors = [];

function sheet_id_and_gid(string $url): array {

    if (!preg_match('~docs\.google\.com/spreadsheets/d/([a-zA-Z0-9_-]+)~', $url, $m)) {
        throw new RuntimeException('Please enter a valid Google Sheets URL.');
    }

    preg_match('~[?&]gid=(\d+)~', $url, $g);

    return [$m[1], $g[1] ?? '0'];
}

function google_private_rows(PDO $pdo, int $uid, string $url): array {

    require_once 'google_config.php';

    [$id, $gid] = sheet_id_and_gid($url);

    $q = $pdo->prepare('SELECT * FROM google_tokens WHERE user_id = ?');
    $q->execute([$uid]);

    $token = $q->fetch();

    if (!$token) {
        throw new RuntimeException('Connect your Google account before importing a private spreadsheet.');
    }

    if ((int)$token['expires_at'] < time() + 60) {

        if (empty($token['refresh_token'])) {
            throw new RuntimeException('Google session expired. Disconnect and reconnect your Google account.');
        }

        $body = http_build_query([
            'client_id' => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET,
            'refresh_token' => $token['refresh_token'],
            'grant_type' => 'refresh_token'
        ]);

        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $body,
                'timeout' => 20,
                'ignore_errors' => true
            ]
        ]);

        $fresh = json_decode(
            file_get_contents('https://oauth2.googleapis.com/token', false, $ctx) ?: '',
            true
        );

        if (empty($fresh['access_token'])) {
            throw new RuntimeException('Could not refresh Google access. Please reconnect.');
        }

        $token['access_token'] = $fresh['access_token'];
        $token['expires_at'] = time() + (int)($fresh['expires_in'] ?? 3600);

        $u = $pdo->prepare(
            'UPDATE google_tokens SET access_token = ?, expires_at = ? WHERE user_id = ?'
        );

        $u->execute([
            $token['access_token'],
            $token['expires_at'],
            $uid
        ]);
    }

    $ctx = stream_context_create([
        'http' => [
            'header' => 'Authorization: Bearer ' . $token['access_token'] . "\r\n",
            'timeout' => 20,
            'ignore_errors' => true
        ]
    ]);

    $meta = json_decode(
        file_get_contents(
            'https://sheets.googleapis.com/v4/spreadsheets/' .
            rawurlencode($id) . '?fields=sheets.properties',
            false,
            $ctx
        ) ?: '',
        true
    );

    $title = null;

    foreach (($meta['sheets'] ?? []) as $sh) {

        if ((string)($sh['properties']['sheetId'] ?? '') === $gid) {
            $title = $sh['properties']['title'];
            break;
        }
    }

    if (!$title) {
        throw new RuntimeException('The selected sheet tab could not be found.');
    }

    $range = "'" . str_replace("'", "''", $title) . "'!A:ZZ";

    $api = 'https://sheets.googleapis.com/v4/spreadsheets/' .
        rawurlencode($id) . '/values/' . rawurlencode($range);

    $data = json_decode(
        file_get_contents($api, false, $ctx) ?: '',
        true
    );

    if (isset($data['error'])) {
        throw new RuntimeException(
            'Google Sheets API error: ' .
            ($data['error']['message'] ?? 'Unable to read spreadsheet.')
        );
    }

    return normalise_rows($data['values'] ?? []);
}

function fetch_sheet_rows(string $url): array {

    [$id, $gid] = sheet_id_and_gid($url);

    $csv = 'https://docs.google.com/spreadsheets/d/' .
        rawurlencode($id) . '/export?format=csv&gid=' . rawurlencode($gid);

    $ctx = stream_context_create([
        'http' => [
            'timeout' => 20,
            'follow_location' => 1,
            'user_agent' => 'VIZZY/1.0'
        ]
    ]);

    $raw = @file_get_contents($csv, false, $ctx);

    if ($raw === false || stripos($raw, '<!doctype html') !== false) {
        throw new RuntimeException(
            'Unable to read this sheet. Make sure it is shared as Anyone with the link – Viewer.'
        );
    }

    $fp = fopen('php://temp', 'r+');

    fwrite($fp, $raw);
    rewind($fp);

    $rows = [];

    while (($r = fgetcsv($fp)) !== false) {
        $rows[] = $r;
    }

    fclose($fp);

    return normalise_rows($rows);
}

function normalise_rows(array $rows): array {

    if (count($rows) < 2) {
        throw new RuntimeException(
            'The spreadsheet needs a header row and at least one data row.'
        );
    }

    $headers = array_map(
        fn($v) => trim((string)$v),
        array_shift($rows)
    );

    $headers = array_map(
        fn($v) => $v !== '' ? $v : 'Column ' . (count($headers) + 1),
        $headers
    );

    $out = [];

    foreach ($rows as $row) {

        $item = [];

        foreach ($headers as $i => $h) {
            $v = trim((string)($row[$i] ?? ''));
            $item[$h] = $v;
        }

        if (array_filter($item, fn($v) => $v !== '')) {
            $out[] = $item;
        }
    }

    if (!$out) {
        throw new RuntimeException('No data rows were found.');
    }

    return $out;
}


// ==========================================
// IMPORT GOOGLE SHEETS
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $url = trim((string)($_POST['sheet_url'] ?? ''));
    $type = $_POST['data_type'] ?? 'sales_records';

    $allowed = [
        'sales_records',
        'product_sales',
        'monthly_revenue'
    ];

    try {

        if (!in_array($type, $allowed, true)) {
            throw new RuntimeException('Choose a valid dataset category.');
        }

        $source = $_POST['source_type'] ?? 'google_public';

        $rows = $source === 'google_oauth'
            ? google_private_rows($pdo, (int)$user['id'], $url)
            : fetch_sheet_rows($url);

        $name = 'Google Sheets · ' .
            substr(
                (string)(parse_url($url, PHP_URL_PATH) ?? 'Spreadsheet'),
                0,
                180
            );

        $s = $pdo->prepare("
            INSERT INTO datasets
            (
                user_id,
                file_name,
                data_type,
                row_count,
                source_type,
                source_url,
                content_json
            )
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        $s->execute([
            $user['id'],
            $name,
            $type,
            count($rows),
            $source === 'google_oauth' ? 'google_oauth' : 'google_public',
            $url,
            json_encode(
                $rows,
                JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
            )
        ]);

        set_flash(
            'success',
            'Google Sheets data imported. You can now use it with a dashboard template.'
        );

        redirect('templates.php');

    } catch (Throwable $e) {

        $errors[] = $e->getMessage();
    }
}


// ==========================================
// CHECK GOOGLE CONNECTION
// ==========================================

$connected = $pdo->prepare(
    'SELECT id FROM google_tokens WHERE user_id = ?'
);

$connected->execute([$user['id']]);

$hasGoogle = (bool)$connected->fetchColumn();

require 'partials_header.php';
?>

<link rel="stylesheet" href="assets/dashboard.css">

<style>

/* REMOVE PAGE'S SECOND SIDEBAR */

.vizzy-shell {
    display: block !important;
    width: 100% !important;
    max-width: none !important;
    min-height: 100vh;
    box-sizing: border-box;
}

.vizzy-shell .side-nav {
    display: none !important;
}

.vizzy-shell .dash-main {
    display: block !important;
    width: 100% !important;
    max-width: none !important;
    margin: 0 !important;
    padding: 35px 45px 50px !important;
    grid-column: 1 / -1 !important;
    box-sizing: border-box;
}

/* RESPONSIVE */

@media (max-width: 768px) {

    .vizzy-shell .dash-main {
        padding: 25px 18px 40px !important;
    }

}

</style>


<div class="vizzy-shell">

    <main class="dash-main">

        <!-- PAGE HEADER -->

        <div class="dash-topline">

            <div>

                <span class="crumb">DATA / GOOGLE SHEETS</span>

                <h1>Connect Google Sheets</h1>

                <p class="subheading">
                    Import a spreadsheet and use its data in your VIZZY dashboards.
                </p>

            </div>

        </div>


        <!-- ERROR MESSAGES -->

        <?php foreach ($errors as $err): ?>

            <div class="alert error">
                <?= e($err) ?>
            </div>

        <?php endforeach; ?>


        <?php show_flash(); ?>


        <!-- OPTION 1: PUBLIC GOOGLE SHEETS -->

        <section class="upload-panel">

            <span class="eyebrow">OPTION 1 · PUBLIC SHEET</span>

            <h2>Import using a shareable link</h2>

            <p>
                Set General access to “Anyone with the link” and choose Viewer.
                VIZZY imports the selected sheet tab as a data snapshot.
            </p>

            <form method="post" class="upload-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <label>Google Sheets URL</label>

                <input
                    type="url"
                    name="sheet_url"
                    placeholder="https://docs.google.com/spreadsheets/d/..."
                    required
                >

                <input
                    type="hidden"
                    name="source_type"
                    value="google_public"
                >

                <label>Dataset category</label>

                <select name="data_type">

                    <option value="sales_records">
                        Sales records
                    </option>

                    <option value="product_sales">
                        Product sales
                    </option>

                    <option value="monthly_revenue">
                        Monthly revenue
                    </option>

                </select>

                <button class="btn-primary">
                    Import spreadsheet
                </button>

            </form>

        </section>


        <!-- OPTION 2: PRIVATE GOOGLE SHEETS -->

        <section class="upload-panel" style="margin-top:20px">

            <span class="eyebrow">OPTION 2 · PRIVATE SHEET</span>

            <h2>Connect your Google account</h2>

            <p>
                OAuth lets you authorise VIZZY to read spreadsheets
                that your Google account can access. Configure the
                OAuth credentials in <code>google_config.php</code> first.
            </p>


            <?php if ($hasGoogle): ?>

                <div class="alert success">
                    Google account is connected.
                </div>

                <form method="post" class="upload-form">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(csrf_token()) ?>"
                    >

                    <input
                        type="hidden"
                        name="source_type"
                        value="google_oauth"
                    >

                    <label>Private Google Sheets URL</label>

                    <input
                        type="url"
                        name="sheet_url"
                        placeholder="https://docs.google.com/spreadsheets/d/..."
                        required
                    >

                    <label>Dataset category</label>

                    <select name="data_type">

                        <option value="sales_records">
                            Sales records
                        </option>

                        <option value="product_sales">
                            Product sales
                        </option>

                        <option value="monthly_revenue">
                            Monthly revenue
                        </option>

                    </select>

                    <button class="btn-primary">
                        Import private spreadsheet
                    </button>

                </form>

                <a
                    class="btn-outline"
                    href="google_oauth.php?action=disconnect"
                >
                    Disconnect Google
                </a>


            <?php else: ?>

                <a
                    class="btn-primary"
                    href="google_oauth.php"
                >
                    Connect Google account
                </a>

            <?php endif; ?>

        </section>

    </main>

</div>


<?php require 'partials_footer.php'; ?>
