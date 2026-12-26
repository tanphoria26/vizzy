
<?php
require_once 'config.php';

$user = require_login($pdo);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$format = $_GET['format'] ?? 'html';

if (!$id || !in_array($format, ['html', 'pdf'], true)) {
    http_response_code(400);
    exit('Invalid download request.');
}

// Only allow the logged-in user to download their own dashboard.
$stmt = $pdo->prepare("
    SELECT id, title, description, template_key,
           dashboard_config, created_at, updated_at
    FROM dashboards
    WHERE id = ?
      AND user_id = ?
      AND deleted_at IS NULL
    LIMIT 1
");

$stmt->execute([$id, $user['id']]);
$dashboard = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$dashboard) {
    http_response_code(404);
    exit('Dashboard not found.');
}

function export_escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$config = json_decode($dashboard['dashboard_config'] ?? '{}', true);

if (!is_array($config)) {
    $config = [];
}

$selectedKpis = $config['selected_kpis'] ?? [];
$customKpis = $config['custom_kpis'] ?? [];
$mainChart = $config['main_chart'] ?? [];

$title = $dashboard['title'];
$description = $dashboard['description'] ?: 'Business Analytics Dashboard';

ob_start();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= export_escape($title) ?> - VIZZY</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 35px;
    background: #f7f3f6;
    color: #493d48;
    font-family: Arial, sans-serif;
}

.report {
    max-width: 1000px;
    margin: auto;
    padding: 35px;
    background: white;
    border-radius: 16px;
}

.brand {
    color: #b56d91;
    font-size: 25px;
    font-weight: bold;
}

h1 {
    margin-bottom: 8px;
    color: #493d48;
}

.subtitle {
    color: #897d87;
}

.section {
    margin-top: 30px;
}

.section h2 {
    font-size: 18px;
    border-bottom: 1px solid #eee4eb;
    padding-bottom: 10px;
}

.kpi-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
}

.kpi {
    padding: 20px;
    border: 1px solid #eadce5;
    border-radius: 12px;
    background: #fffafd;
}

.kpi strong {
    display: block;
    margin-bottom: 8px;
    color: #a45f83;
}

.chart-box {
    padding: 25px;
    border: 1px solid #eadce5;
    border-radius: 12px;
    background: #fffafd;
}

.footer {
    margin-top: 40px;
    color: #988b95;
    font-size: 12px;
    text-align: center;
}

.download-actions {
    max-width: 1000px;
    margin: 20px auto;
    text-align: right;
}

button {
    padding: 12px 20px;
    border: 0;
    border-radius: 8px;
    background: #b56d91;
    color: white;
    cursor: pointer;
    font-weight: bold;
}

@media print {
    body {
        padding: 0;
        background: white;
    }

    .report {
        max-width: none;
        border-radius: 0;
        padding: 15px;
    }

    .download-actions {
        display: none;
    }

    .kpi, .chart-box {
        break-inside: avoid;
    }
}
</style>
</head>

<body>

<?php if ($format === 'pdf'): ?>
<div class="download-actions">
    <button onclick="window.print()">Save as PDF / Print</button>
</div>
<?php endif; ?>

<div class="report">

    <div class="brand">VIZZY.</div>

    <h1><?= export_escape($title) ?></h1>

    <p class="subtitle"><?= export_escape($description) ?></p>

    <div class="section">
        <h2>Dashboard Information</h2>

        <p><strong>Dashboard ID:</strong> <?= (int)$dashboard['id'] ?></p>

        <p><strong>Category:</strong> <?= export_escape($dashboard['template_key']) ?></p>

        <p><strong>Last Updated:</strong>
            <?= export_escape(date('d M Y', strtotime($dashboard['updated_at']))) ?>
        </p>
    </div>

    <div class="section">
        <h2>Selected KPI Cards</h2>

        <div class="kpi-grid">

            <?php if ($selectedKpis || $customKpis): ?>

                <?php foreach ($selectedKpis as $kpi): ?>
                    <div class="kpi">
                        <strong><?= export_escape($kpi['name'] ?? 'KPI') ?></strong>
                        <span>Selected KPI</span>
                    </div>
                <?php endforeach; ?>

                <?php foreach ($customKpis as $kpi): ?>
                    <div class="kpi">
                        <strong><?= export_escape($kpi['name'] ?? 'Custom KPI') ?></strong>
                        <span>
                            <?= export_escape($kpi['calculation'] ?? 'Custom calculation') ?>
                        </span>
                    </div>
                <?php endforeach; ?>

            <?php else: ?>

                <div class="kpi">
                    No KPI information was saved.
                </div>

            <?php endif; ?>

        </div>
    </div>

    <div class="section">
        <h2>Chart Configuration</h2>

        <div class="chart-box">
            <p>
                <strong>Chart Type:</strong>
                <?= export_escape(strtoupper($mainChart['type'] ?? 'Not specified')) ?>
            </p>

            <p>
                This export contains the saved chart configuration.
                The original interactive chart preview is not embedded in this report yet.
            </p>
        </div>
    </div>

    <div class="footer">
        Generated by VIZZY Dashboard Builder.
    </div>

</div>

<?php if ($format === 'pdf'): ?>
<script>
window.addEventListener('load', function () {
    setTimeout(function () {
        window.print();
    }, 500);
});
</script>
<?php endif; ?>

</body>
</html>

<?php
$html = ob_get_clean();

$safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $title);
$safeName = trim($safeName, '_');

if ($safeName === '') {
    $safeName = 'dashboard';
}

if ($format === 'html') {
    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $safeName . '.html"');
} else {
    header('Content-Type: text/html; charset=UTF-8');
}

echo $html;
exit;
