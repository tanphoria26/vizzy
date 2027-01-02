<?php
require_once __DIR__ . '/config.php';

$user = require_login($pdo);

// LOAD THE LOGGED-IN USER'S CSV AND EXCEL DATASETS
$stmt = $pdo->prepare("
    SELECT
        id,
        COALESCE(NULLIF(dataset_name, ''), NULLIF(original_filename, ''), file_name) AS display_name,
        original_filename,
        stored_filename,
        file_path,
        file_type,
        source_type,
        row_count,
        column_count,
        content_json,
        created_at
    FROM datasets
    WHERE user_id = ?
    ORDER BY created_at DESC
");
$stmt->execute([$user['id']]);
$availableDatasets = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Read the actual CSV contents for the live preview.
$datasetPreviewData = [];

foreach ($availableDatasets as $dataset) {
    $datasetId = (int) $dataset['id'];
    $csvPath = '';
    $fileTypeValue = strtolower(trim((string) ($dataset['file_type'] ?? '')));
    $sourceTypeValue = strtolower(trim((string) ($dataset['source_type'] ?? '')));
    $nameForExtension = (string) ($dataset['original_filename'] ?? $dataset['display_name'] ?? '');
    $fileExtension = strtolower(pathinfo($nameForExtension, PATHINFO_EXTENSION));
    if ($fileExtension === '') {
        $fileExtension = strtolower(pathinfo((string) ($dataset['stored_filename'] ?? ''), PATHINFO_EXTENSION));
    }
    $datasetFormat = ($fileExtension === 'csv' || $fileTypeValue === 'csv' || $sourceTypeValue === 'csv')
        ? 'csv'
        : (($fileExtension === 'xlsx' || $fileExtension === 'xls' || in_array($fileTypeValue, ['excel', 'xlsx', 'xls'], true) || in_array($sourceTypeValue, ['excel', 'xlsx', 'xls'], true)) ? 'excel' : 'other');

    // Prefer the saved file path from Anis's upload module.
    if (!empty($dataset['file_path'])) {
        $candidate = $dataset['file_path'];

        if (!preg_match('/^[A-Za-z]:[\\\\\\/]/', $candidate) && $candidate[0] !== '/') {
            $candidate = __DIR__ . '/' . ltrim($candidate, '/\\\\');
        }

        $resolved = realpath($candidate);
        if ($resolved !== false && is_file($resolved)) {
            $csvPath = $resolved;
        }
    }

    // Fallback to the shared uploads/datasets folder and stored filename.
    if ($csvPath === '' && !empty($dataset['stored_filename'])) {
        $candidate = __DIR__ . '/uploads/datasets/' . basename($dataset['stored_filename']);
        $resolved = realpath($candidate);
        if ($resolved !== false && is_file($resolved)) {
            $csvPath = $resolved;
        }
    }

    $headers = [];
    $rows = [];

    if ($datasetFormat === 'csv' && $csvPath !== '' && strtolower(pathinfo($csvPath, PATHINFO_EXTENSION)) === 'csv') {
        $handle = fopen($csvPath, 'r');

        if ($handle !== false) {
            $rawHeaders = fgetcsv($handle);

            if (is_array($rawHeaders)) {
                foreach ($rawHeaders as $index => $header) {
                    $header = trim(preg_replace('/^\\xEF\\xBB\\xBF/', '', (string) $header));
                    if ($header === '') {
                        $header = 'Column ' . ($index + 1);
                    }

                    $uniqueHeader = $header;
                    $suffix = 2;
                    while (in_array($uniqueHeader, $headers, true)) {
                        $uniqueHeader = $header . ' ' . $suffix;
                        $suffix++;
                    }
                    $headers[] = $uniqueHeader;
                }

                // Limit preview processing to keep the builder responsive.
                $processed = 0;
                while (($values = fgetcsv($handle)) !== false && $processed < 5000) {
                    if ($values === [null] || $values === []) {
                        continue;
                    }

                    $row = [];
                    foreach ($headers as $index => $header) {
                        $row[$header] = isset($values[$index]) ? trim((string) $values[$index]) : '';
                    }
                    $rows[] = $row;
                    $processed++;
                }
            }

            fclose($handle);
        }
    }

    $datasetPreviewData[$datasetId] = [
        'headers' => $headers,
        'rows' => $rows,
        'rowCount' => count($rows),
        'fileType' => $datasetFormat,
        'fileAvailable' => ($datasetFormat === 'csv' && $csvPath !== '')
    ];
}

$pageTitle = 'Dashboard Builder';
$currentPage = basename($_SERVER['PHP_SELF']);

$currentUserName = 'User';
if (!empty($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT name FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$_SESSION['user_id']]);
    $currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($currentUser && !empty($currentUser['name'])) {
        $currentUserName = $currentUser['name'];
    }
}
$currentUserInitial = strtoupper(substr($currentUserName, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
    
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | VIZZY</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="create.css">
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    <style>
        .empty-dataset-message {
            display: flex;
            flex-direction: column;
            gap: 7px;
            padding: 18px;
            border: 1px dashed #dfc5d1;
            border-radius: 12px;
            background: #fff9fc;
            color: #705565;
        }
        .empty-dataset-message small { color: #8a7881; }
        .empty-dataset-message a { color: #9f2457; font-weight: 700; text-decoration: none; }
        /* Keep dataset choices clickable above decorative elements. */
        .dataset-list { position: relative; z-index: 2; }
        .dataset-option { position: relative; z-index: 3; cursor: pointer !important; pointer-events: auto !important; }
        .dataset-option * { cursor: pointer; }
        .dataset-option input[type="radio"] { pointer-events: auto !important; }
        .analytics-sidebar{position:fixed!important;top:0!important;left:0!important;width:292px!important;height:100vh!important;padding:30px 24px!important;box-sizing:border-box!important;display:flex!important;flex-direction:column!important;background:#fff!important;border-right:1px solid #f0e9ed!important;overflow-y:auto!important;z-index:99999!important}
        .analytics-brand{display:flex!important;align-items:center!important;width:100%!important;min-height:100px!important;padding:0 0 22px 8px!important;margin:0 0 35px!important;border-bottom:1px solid #f2e8ed!important}
        .analytics-brand img{display:block!important;width:195px!important;height:85px!important;object-fit:contain!important}
        .analytics-nav-label{margin:0 0 16px 15px!important;color:#aaa0a5!important;font-size:10px!important;font-weight:800!important;letter-spacing:2px!important;text-transform:uppercase!important}
        .analytics-account-label{margin-top:24px!important}
        .analytics-nav-link{display:flex!important;align-items:center!important;gap:16px!important;width:100%!important;min-height:46px!important;padding:12px 17px!important;margin-bottom:7px!important;border-radius:12px!important;color:#756970!important;font-size:13px!important;font-weight:600!important;text-decoration:none!important}
        .analytics-nav-icon{display:flex!important;align-items:center!important;justify-content:center!important;width:19px!important;min-width:19px!important;color:#8c7d85!important}
        .analytics-nav-link:hover,.analytics-nav-link.active{background:#fff0f5!important;color:#9f2457!important}
        .analytics-nav-link.active{font-weight:700!important}
        .analytics-nav-link.active .analytics-nav-icon{color:#9f2457!important}
        .analytics-sidebar-help{margin-top:auto!important;padding:19px!important;background:#fffafb!important;border:1px solid #eadde3!important;border-radius:17px!important}
        .analytics-sidebar-help strong{display:block!important;margin-bottom:12px!important;color:#382631!important;font-size:14px!important}
        .analytics-sidebar-help p{margin:0 0 13px!important;color:#92838b!important;font-size:12px!important;line-height:1.7!important}
        .analytics-sidebar-help a{color:#9f2457!important;font-size:12px!important;font-weight:700!important}
        .vizzy-main{margin-left:292px!important;width:calc(100% - 292px)!important}
        @media(max-width:768px){.analytics-sidebar{width:220px!important;transform:translateX(-110%)!important;transition:transform .25s!important}.analytics-sidebar.open{transform:translateX(0)!important}.analytics-brand{min-height:85px!important;margin-bottom:25px!important}.analytics-brand img{width:130px!important;height:70px!important}.vizzy-main{margin-left:0!important;width:100%!important}}
    </style>

</head>

<body class="vizzy-app">

<div class="vizzy-layout">

    <!-- STANDARD VIZZY SIDEBAR -->
    <aside class="analytics-sidebar" id="vizzySidebar" aria-label="Main navigation">
        <a class="analytics-brand" href="dashboard.php"><img src="vizzy-logo.jpeg" alt="VIZZY"></a>

<!-- VIZZY DARK / LIGHT MODE TOGGLE -->

<div class="theme-switch-container">
    <span id="themeText">Dark Mode</span>

    <label class="theme-switch">
        <input type="checkbox" id="themeToggle">
        <span class="theme-slider"></span>
    </label>
</div>

        <div class="analytics-nav-label">WORKSPACE</div>
        <a class="analytics-nav-link" href="dashboard.php"><span class="analytics-nav-icon">⌂</span>Home</a>
        <a class="analytics-nav-link" href="my_dashboards.php"><span class="analytics-nav-icon">▦</span>My Dashboard</a>
        <a class="analytics-nav-link" href="data_upload.php"><span class="analytics-nav-icon">⇧</span>Upload Dataset</a>
        <a class="analytics-nav-link" href="data_preparation.php"><span class="analytics-nav-icon">⚙</span>Data Preparation</a>
        <a class="analytics-nav-link active" href="create_dashboard.php"><span class="analytics-nav-icon">✎</span>Create Dashboard</a>
        <a class="analytics-nav-link" href="analytics.php"><span class="analytics-nav-icon">▥</span>Analytics</a>
        <a class="analytics-nav-link" href="sheetview.php"><span class="analytics-nav-icon">▦</span>Google Sheets</a>
        <div class="analytics-nav-label analytics-account-label">ACCOUNT</div>
        <a class="analytics-nav-link" href="profile.php"><span class="analytics-nav-icon">◎</span>My Profile</a>
        <a class="analytics-nav-link" href="notifications.php"><span class="analytics-nav-icon">♧</span>Notifications</a>
        <a class="analytics-nav-link" href="logout.php"><span class="analytics-nav-icon">↗</span>Logout</a>
        <div class="analytics-sidebar-help"><strong>Need a hand?</strong><p>Build clear insights from your business data.</p><a href="templates.php">Explore templates →</a></div>
    </aside>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- MAIN -->
    <div class="vizzy-main">
        <header class="vizzy-topbar">
            <div class="topbar-left">
                <button type="button" class="menu-toggle" id="menuToggle" aria-label="Open navigation">☰</button>
                <div>
                    <div class="topbar-breadcrumb">VIZZY <span>/</span> DASHBOARD BUILDER</div>
                    <h1 class="topbar-title">Dashboard Builder</h1>
                </div>
            </div>
            <div class="topbar-right">
                <a href="notifications.php" class="topbar-icon" title="Notifications">♡</a>
                <a href="profile.php" class="topbar-user">
                    <div class="topbar-avatar"><?= e($currentUserInitial) ?></div>
                    <span><?= e($currentUserName) ?></span>
                    <span class="user-chevron">⌄</span>
                </a>
            </div>
        </header>

        <main class="vizzy-content">
            <section class="page-intro">
                <div>
                    <span class="eyebrow">CREATE · CUSTOMISE · ANALYSE</span>
                    <h2>Create Your Dashboard</h2>
                    <p>Turn your business and sales data into clear, meaningful insights.</p>
                </div>
                <a href="my_dashboards.php" class="btn-outline">My Dashboards <span>↗</span></a>
            </section>

            <div class="builder-grid">
                <!-- LEFT: SETTINGS -->
                <section class="builder-settings">
                    <div class="panel-heading">
                        <div>
                            <span class="step-label">STEP 01</span>
                            <h3>Dashboard Details</h3>
                            <p>Give your dashboard a name and choose its data.</p>
                        </div>
                        <span class="heading-icon">✎</span>
                    </div>

                    <div class="form-group">
                        <label for="dashboardTitle">Dashboard Name <span>*</span></label>
                        <input type="text" id="dashboardTitle" value="My Sales Dashboard" maxlength="80" placeholder="e.g. Monthly Sales Overview">
                    </div>

                    <div class="form-group">
                        <label for="dashboardDescription">Description</label>
                        <textarea id="dashboardDescription" rows="3" maxlength="220" placeholder="What would you like to track in this dashboard?">An overview of business sales performance and revenue.</textarea>
                    </div>

                    <div class="form-group">
                        <label for="dashboardCategory">Dashboard Category</label>
                        <select id="dashboardCategory">
                            <option value="Sales Analytics">Sales Analytics</option>
                            <option value="Revenue Analytics">Revenue Analytics</option>
                            <option value="Product Performance">Product Performance</option>
                            <option value="Profit & Loss">Profit &amp; Loss</option>
                            <option value="Business Performance">Business Performance</option>
                        </select>
                    </div>

                    <div class="section-divider"></div>

                    <div class="subsection-heading">
                        <span class="step-label">STEP 02</span>
                        <h3>Select Dataset</h3>
                        <p>Choose the business dataset for your dashboard.</p>
                    </div>

                    <div class="form-group dataset-filter-group">
                        <label for="datasetFormatFilter">Choose File Format</label>
                        <select id="datasetFormatFilter">
                            <option value="all">All Files (CSV &amp; Excel)</option>
                            <option value="csv">CSV Files (.csv)</option>
                            <option value="excel">Excel Files (.xlsx, .xls)</option>
                        </select>
                    </div>

                    <div class="dataset-list" id="datasetList">
                        <?php if (!empty($availableDatasets)): ?>
                            <?php $firstSelectable = true; ?>
                            <?php foreach ($availableDatasets as $dataset): ?>
                                <?php
                                    $nameForExtension = (string) ($dataset['original_filename'] ?? $dataset['display_name'] ?? '');
                                    $extension = strtolower(pathinfo($nameForExtension, PATHINFO_EXTENSION));
                                    if ($extension === '') $extension = strtolower(pathinfo((string) ($dataset['stored_filename'] ?? ''), PATHINFO_EXTENSION));
                                    $typeValue = strtolower(trim((string) ($dataset['file_type'] ?? '')));
                                    $sourceValue = strtolower(trim((string) ($dataset['source_type'] ?? '')));
                                    $format = ($extension === 'csv' || $typeValue === 'csv' || $sourceValue === 'csv') ? 'csv' : (($extension === 'xlsx' || $extension === 'xls' || in_array($typeValue, ['excel', 'xlsx', 'xls'], true) || in_array($sourceValue, ['excel', 'xlsx', 'xls'], true)) ? 'excel' : 'other');
                                    if ($format === 'other') continue;
                                    $isFirst = $firstSelectable;
                                    $firstSelectable = false;
                                ?>
                                <label class="dataset-option <?= $isFirst ? 'selected' : '' ?>" data-format="<?= e($format) ?>">
                                    <input type="radio" name="selectedDataset" value="<?= (int) $dataset['id'] ?>" <?= $isFirst ? 'checked' : '' ?>>
                                    <span class="dataset-symbol"><?= $format === 'csv' ? '▤' : '▦' ?></span>
                                    <span class="dataset-copy">
                                        <strong><?= e($dataset['display_name'] ?: 'Untitled Dataset') ?></strong>
                                        <small><?= (int) ($dataset['row_count'] ?? 0) ?> rows · <?= strtoupper($format === 'csv' ? 'CSV' : ($extension ?: 'EXCEL')) ?></small>
                                    </span>
                                    <span class="radio-mark"></span>
                                </label>
                            <?php endforeach; ?>
                            <?php if ($firstSelectable): ?>
                                <div class="empty-dataset-message"><strong>No supported dataset found.</strong><small>Upload a CSV or Excel file first.</small><a href="data_upload.php">Upload Dataset →</a></div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="empty-dataset-message">
                                <strong>No uploaded dataset found yet.</strong>
                                <small>Upload a CSV or Excel file first in the Upload Dataset page.</small>
                                <a href="data_upload.php">Upload Dataset →</a>
                            </div>
                        <?php endif; ?>
                    </div>
                    <p class="helper-note"><span>ⓘ</span> Filter your uploaded files by CSV or Excel. Live chart preview currently reads CSV files; Excel files can be selected but need Excel-reading support before their data can be previewed.</p>
                    <p class="empty-dataset-message" id="excelNotice" hidden><strong>Excel file selected.</strong><small>Excel upload is available, but this preview currently reads CSV data only. Choose a CSV file to generate live KPI cards and charts.</small></p>

                    <div class="section-divider"></div>

                    <div class="subsection-heading">
                        <span class="step-label">STEP 03</span>
                        <h3>Choose KPI Cards</h3>
                        <p>Select the key business metrics to display.</p>
                    </div>

                    <div class="kpi-choice-grid">
                        <label class="kpi-choice"><input type="checkbox" name="selectedKpis" value="totalSales" checked><span class="fake-check">✓</span><span><strong>Total Records</strong><small>Number of rows</small></span></label>
                        <label class="kpi-choice"><input type="checkbox" name="selectedKpis" value="totalRevenue" checked><span class="fake-check">✓</span><span><strong>Total Value</strong><small>Sum of a numeric column</small></span></label>
                        <label class="kpi-choice"><input type="checkbox" name="selectedKpis" value="bestSelling" checked><span class="fake-check">✓</span><span><strong>Top Category</strong><small>Most frequent category</small></span></label>
                        <label class="kpi-choice"><input type="checkbox" name="selectedKpis" value="profitLoss" checked><span class="fake-check">✓</span><span><strong>Average Value</strong><small>Average of a numeric column</small></span></label>
                    </div>

                    <div class="custom-kpi-builder" style="margin-top:20px;padding:18px;border:1px solid #ead9e1;border-radius:14px;background:#fffafd;">
                        <h4 style="margin:0 0 6px;color:#76183f;">Create Your Own KPI</h4>
                        <p style="margin:0 0 14px;color:#8a7881;font-size:13px;">Choose a column and calculation from your selected CSV dataset.</p>
                        <div class="form-group">
                            <label for="customKpiName">KPI Name</label>
                            <input type="text" id="customKpiName" maxlength="35" placeholder="e.g. Total Orders">
                        </div>
                        <div class="form-group">
                            <label for="customKpiColumn">Dataset Column</label>
                            <select id="customKpiColumn"><option value="">Select a CSV dataset first</option></select>
                        </div>
                        <div class="form-group">
                            <label for="customKpiCalculation">Calculation</label>
                            <select id="customKpiCalculation">
                                <option value="sum">Sum</option>
                                <option value="average">Average</option>
                                <option value="count">Count</option>
                                <option value="maximum">Maximum</option>
                                <option value="minimum">Minimum</option>
                            </select>
                        </div>
                        <button type="button" class="btn-primary" id="addCustomKpi" style="margin-top:8px;">+ Add Custom KPI</button>
                        <p id="customKpiMessage" style="margin:10px 0 0;font-size:12px;color:#8a7881;"></p>
                    </div>
                </section>

                <!-- RIGHT: LIVE PREVIEW -->
                <section class="preview-column">
                    <div class="preview-topline">
                        <div>
                            <span class="step-label">LIVE PREVIEW</span>
                            <h3>Dashboard Preview</h3>
                        </div>
                        <span class="live-indicator"><i></i> Live</span>
                    </div>

                    <div class="preview-dashboard">
                        <div class="preview-heading">
                            <div>
                                <span class="preview-category" id="previewCategory">SALES ANALYTICS</span>
                                <h2 id="previewTitle">My Sales Dashboard</h2>
                                <p id="previewDescription">An overview of business sales performance and revenue.</p>
                            </div>
                            <span class="preview-menu">•••</span>
                        </div>

                        <div class="preview-dataset-line">
                            <span class="dataset-mini-icon">▤</span>
                            <span>Dataset:</span>
                            <strong id="previewDataset">Sales Records</strong>
                        </div>

                        <div class="preview-kpis" id="previewKpis">
                            <article class="preview-kpi" data-kpi="totalSales"><span class="kpi-icon">#</span><small>Total Records</small><strong>—</strong><em>From selected dataset</em></article>
                            <article class="preview-kpi" data-kpi="totalRevenue"><span class="kpi-icon">Σ</span><small>Total Value</small><strong>—</strong><em>Numeric column total</em></article>
                            <article class="preview-kpi" data-kpi="bestSelling"><span class="kpi-icon">★</span><small>Top Category</small><strong>—</strong><em>Most frequent value</em></article>
                            <article class="preview-kpi" data-kpi="profitLoss"><span class="kpi-icon">∅</span><small>Average Value</small><strong>—</strong><em>Numeric column average</em></article>
                        </div>

                        <div class="chart-panel">
                            <div class="chart-panel-heading">
                                <div><span class="chart-overline">PERFORMANCE OVERVIEW</span><h4 id="selectedChartLabel">Monthly Sales Performance</h4></div>
                                <span class="chart-period">Last 6 months⌄</span>
                            </div>
                            <div id="chartPreview"></div>
                        </div>
                    </div>

                    <div class="customise-panel">
                        <div class="subsection-heading">
                            <span class="step-label">STEP 04</span>
                            <h3>Chart Generation</h3>
                            <p>Choose how your data should be visualised.</p>
                        </div>

                        <div class="chart-type-grid">
                            <label class="chart-type-option active"><input type="radio" name="chartType" value="bar" checked><span class="chart-type-icon">▥</span><strong>Bar</strong></label>
                            <label class="chart-type-option"><input type="radio" name="chartType" value="line"><span class="chart-type-icon">⌁</span><strong>Line</strong></label>
                            <label class="chart-type-option"><input type="radio" name="chartType" value="pie"><span class="chart-type-icon">◔</span><strong>Pie</strong></label>
                            <label class="chart-type-option"><input type="radio" name="chartType" value="area"><span class="chart-type-icon">▱</span><strong>Area</strong></label>
                        </div>

                        <div class="section-divider"></div>

                        <div class="subsection-heading">
                            <span class="step-label">STEP 05</span>
                            <h3>Chart Customisation</h3>
                            <p>Personalise the title and chart colour.</p>
                        </div>

                        <div class="customise-fields">
                            <div class="form-group">
                                <label for="chartTitleInput">Chart Title</label>
                                <input type="text" id="chartTitleInput" value="Monthly Sales Performance" placeholder="Enter chart title">
                            </div>
                            <div class="form-group colour-field">
                                <label for="chartColourInput">Main Chart Colour</label>
                                <div class="colour-control"><input type="color" id="chartColourInput" value="#9f2457"><span id="colourHex">#9F2457</span></div>
                            </div>
                        </div>

                        <div class="section-divider"></div>
                        <div class="subsection-heading">
                            <span class="step-label">ADVANCED CHART TOOLS</span>
                            <h3>Build More Charts</h3>
                            <p>Add extra charts and choose the columns, chart style, sorting and category filter.</p>
                        </div>
                        <button type="button" class="btn-primary" id="addChartButton">+ Add Another Chart</button>
                        <div id="additionalCharts" style="display:grid;gap:16px;margin-top:16px;"></div>
                    </div>
                </section>
            </div>

            <section class="builder-bottom">
                <div class="bottom-copy">
                    <span class="step-label">STEP 06 · FINALISE</span>
                    <h3>Ready to build your dashboard?</h3>
                    <p>Review your selections and continue when you're happy with the preview.</p>
                </div>
                <div class="bottom-actions">
                    <a href="dashboard.php" class="btn-outline">Back to Overview</a>
                    <button type="button" class="btn-primary" id="continueBuilder">Continue Building <span>→</span></button>
                </div>
            </section>

            <p class="demo-disclaimer">Live preview uses the CSV data selected from your uploaded datasets. Dashboard saving will be connected in a later step.</p>
        </main>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const titleInput = document.getElementById('dashboardTitle');
    const descriptionInput = document.getElementById('dashboardDescription');
    const categoryInput = document.getElementById('dashboardCategory');
    const previewTitle = document.getElementById('previewTitle');
    const previewDescription = document.getElementById('previewDescription');
    const previewCategory = document.getElementById('previewCategory');
    const previewDataset = document.getElementById('previewDataset');
    const chartTitleInput = document.getElementById('chartTitleInput');
    const chartColourInput = document.getElementById('chartColourInput');
    const colourHex = document.getElementById('colourHex');
    const chartLabel = document.getElementById('selectedChartLabel');

    const datasets = <?= json_encode($datasetPreviewData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    let chart = null;
    let currentChartType = 'bar';
    let currentChartData = { labels: [], values: [], numericColumn: '', categoryColumn: '' };
    let customKpis = [];
    let customKpiCounter = 0;

    function refreshCustomKpiColumns() {
        const select = document.getElementById('customKpiColumn');
        const dataset = getSelectedDataset();
        const previous = select.value;
        select.innerHTML = '<option value="">Choose a column</option>';
        if (!dataset || !dataset.fileAvailable || !dataset.headers || !dataset.headers.length) {
            select.innerHTML = '<option value="">No readable CSV columns</option>';
            return;
        }
        dataset.headers.forEach(header => {
            const option = document.createElement('option');
            option.value = header;
            option.textContent = header;
            select.appendChild(option);
        });
        if (dataset.headers.includes(previous)) select.value = previous;
    }

    function calculateCustomKpi(kpi) {
        const dataset = getSelectedDataset();
        if (!dataset || !dataset.rows || !dataset.rows.length) return '—';
        const values = dataset.rows.map(row => row[kpi.column]);
        if (kpi.calculation === 'count') {
            return formatNumber(values.filter(value => String(value ?? '').trim() !== '').length);
        }
        const numbers = values.map(parseNumeric).filter(value => value !== null);
        if (!numbers.length) return '—';
        let result = 0;
        if (kpi.calculation === 'sum') result = numbers.reduce((a, b) => a + b, 0);
        if (kpi.calculation === 'average') result = numbers.reduce((a, b) => a + b, 0) / numbers.length;
        if (kpi.calculation === 'maximum') result = Math.max(...numbers);
        if (kpi.calculation === 'minimum') result = Math.min(...numbers);
        return formatNumber(result);
    }

    function renderCustomKpis() {
        const container = document.getElementById('previewKpis');
        container.querySelectorAll('[data-custom-kpi]').forEach(card => card.remove());
        customKpis.forEach(kpi => {
            const card = document.createElement('article');
            card.className = 'preview-kpi';
            card.dataset.customKpi = String(kpi.id);
            card.style.position = 'relative';

            const removeButton = document.createElement('button');
            removeButton.type = 'button';
            removeButton.className = 'custom-kpi-remove';
            removeButton.dataset.removeKpi = String(kpi.id);
            removeButton.textContent = '×';
            removeButton.title = 'Remove this KPI';
            removeButton.setAttribute('aria-label', 'Remove ' + kpi.name);
            removeButton.style.cssText = 'position:absolute;top:8px;right:8px;width:25px;height:25px;border:0;border-radius:50%;background:#fff0f6;color:#9f2457;font-size:19px;line-height:1;cursor:pointer;';

            const icon = document.createElement('span');
            icon.className = 'kpi-icon';
            icon.textContent = '✦';
            const label = document.createElement('small');
            label.textContent = kpi.name;
            const value = document.createElement('strong');
            value.textContent = calculateCustomKpi(kpi);
            const note = document.createElement('em');
            note.textContent = kpi.calculation.charAt(0).toUpperCase() + kpi.calculation.slice(1) + ' of ' + kpi.column;
            card.append(removeButton, icon, label, value, note);
            container.appendChild(card);
        });
    }

    document.getElementById('previewKpis').addEventListener('click', function (event) {
        const removeButton = event.target.closest('[data-remove-kpi]');
        if (!removeButton) return;

        const kpiId = Number(removeButton.dataset.removeKpi);
        const removedKpi = customKpis.find(kpi => kpi.id === kpiId);
        customKpis = customKpis.filter(kpi => kpi.id !== kpiId);
        renderCustomKpis();

        const message = document.getElementById('customKpiMessage');
        message.textContent = removedKpi
            ? '"' + removedKpi.name + '" has been removed from the preview.'
            : 'Custom KPI removed.';
    });

    document.getElementById('addCustomKpi').addEventListener('click', function () {
        const nameInput = document.getElementById('customKpiName');
        const columnInput = document.getElementById('customKpiColumn');
        const calculationInput = document.getElementById('customKpiCalculation');
        const message = document.getElementById('customKpiMessage');
        const name = nameInput.value.trim();
        const column = columnInput.value;
        if (!name) { message.textContent = 'Please enter a KPI name.'; nameInput.focus(); return; }
        if (!column) { message.textContent = 'Please choose a dataset column.'; columnInput.focus(); return; }
        customKpis.push({ id: ++customKpiCounter, name, column, calculation: calculationInput.value });
        nameInput.value = '';
        message.textContent = 'Custom KPI added to your dashboard preview.';
        renderCustomKpis();
    });

    function selectedDatasetId() {
        return document.querySelector('input[name="selectedDataset"]:checked')?.value || '';
    }

    function getSelectedDataset() {
        const id = selectedDatasetId();
        return id ? datasets[id] : null;
    }

    function parseNumeric(value) {
        if (value === null || value === undefined || String(value).trim() === '') return null;
        const cleaned = String(value).replace(/[RM$,%\s]/g, '').replace(/,/g, '');
        const number = Number(cleaned);
        return Number.isFinite(number) ? number : null;
    }

    function formatNumber(value) {
        return Number(value || 0).toLocaleString('en-MY', {
            maximumFractionDigits: 2
        });
    }

    function updateKpiCard(key, label, value, note) {
        const card = document.querySelector('[data-kpi="' + key + '"]');
        if (!card) return;
        card.querySelector('small').textContent = label;
        card.querySelector('strong').textContent = value;
        card.querySelector('em').textContent = note;
    }

    function prepareDatasetData() {
        const dataset = getSelectedDataset();

        if (!dataset || !dataset.fileAvailable || !dataset.rows.length) {
            currentChartData = { labels: [], values: [], numericColumn: '', categoryColumn: '' };
            updateKpiCard('totalSales', 'Total Records', '0', 'No readable CSV rows');
            updateKpiCard('totalRevenue', 'Total Value', '—', 'No numeric column found');
            updateKpiCard('bestSelling', 'Top Category', '—', 'No category found');
            updateKpiCard('profitLoss', 'Average Value', '—', 'No numeric column found');
            renderCustomKpis();
            return;
        }

        const headers = dataset.headers || [];
        const rows = dataset.rows || [];
        const numericColumns = headers.filter(header => {
            const samples = rows.slice(0, 30).map(row => parseNumeric(row[header])).filter(value => value !== null);
            return samples.length > 0 && samples.length >= Math.min(2, rows.length);
        });
        const categoryColumns = headers.filter(header => !numericColumns.includes(header));

        const numericColumn = numericColumns[0] || '';
        const categoryColumn = categoryColumns[0] || headers[0] || '';

        const numericValues = numericColumn
            ? rows.map(row => parseNumeric(row[numericColumn])).filter(value => value !== null)
            : [];

        const total = numericValues.reduce((sum, value) => sum + value, 0);
        const average = numericValues.length ? total / numericValues.length : 0;

        const categoryCounts = {};
        rows.forEach(row => {
            const value = categoryColumn ? String(row[categoryColumn] || '').trim() : '';
            if (value) categoryCounts[value] = (categoryCounts[value] || 0) + 1;
        });

        const topCategory = Object.entries(categoryCounts).sort((a, b) => b[1] - a[1])[0];
        const chartLabels = [];
        const chartValues = [];

        if (categoryColumn && numericColumn) {
            const grouped = {};
            rows.forEach(row => {
                const category = String(row[categoryColumn] || 'Unspecified').trim() || 'Unspecified';
                const value = parseNumeric(row[numericColumn]);
                if (value !== null) grouped[category] = (grouped[category] || 0) + value;
            });
            Object.entries(grouped).slice(0, 12).forEach(([label, value]) => {
                chartLabels.push(label);
                chartValues.push(value);
            });
        } else if (categoryColumn) {
            Object.entries(categoryCounts).slice(0, 12).forEach(([label, value]) => {
                chartLabels.push(label);
                chartValues.push(value);
            });
        } else if (numericColumn) {
            rows.slice(0, 12).forEach((row, index) => {
                const value = parseNumeric(row[numericColumn]);
                if (value !== null) {
                    chartLabels.push('Row ' + (index + 1));
                    chartValues.push(value);
                }
            });
        }

        currentChartData = {
            labels: chartLabels,
            values: chartValues,
            numericColumn,
            categoryColumn
        };

        updateKpiCard('totalSales', 'Total Records', formatNumber(rows.length), 'Rows in selected CSV');
        updateKpiCard(
            'totalRevenue',
            numericColumn ? 'Total ' + numericColumn : 'Total Value',
            numericColumn ? formatNumber(total) : '—',
            numericColumn ? 'Sum of ' + numericColumn : 'No numeric column found'
        );
        updateKpiCard(
            'bestSelling',
            categoryColumn ? 'Top ' + categoryColumn : 'Top Category',
            topCategory ? topCategory[0] : '—',
            topCategory ? formatNumber(topCategory[1]) + ' records' : 'No category values'
        );
        updateKpiCard(
            'profitLoss',
            numericColumn ? 'Average ' + numericColumn : 'Average Value',
            numericColumn ? formatNumber(average) : '—',
            numericColumn ? 'Average of ' + numericColumn : 'No numeric column found'
        );
        renderCustomKpis();
    }

    function updateDatasetPreview() {
        const selected = document.querySelector('input[name="selectedDataset"]:checked');
        const selectedOption = selected ? selected.closest('.dataset-option') : null;
        const selectedLabel = selectedOption ? selectedOption.querySelector('.dataset-copy strong').textContent : 'No dataset selected';
        const selectedFormat = selectedOption ? selectedOption.dataset.format : '';
        previewDataset.textContent = selectedLabel + (selectedFormat ? ' (' + selectedFormat.toUpperCase() + ')' : '');

        document.querySelectorAll('.dataset-option').forEach(option => {
            option.classList.toggle('selected', option.querySelector('input').checked);
        });

        const excelNotice = document.getElementById('excelNotice');
        if (excelNotice) excelNotice.hidden = selectedFormat !== 'excel';

        prepareDatasetData();
        refreshCustomKpiColumns();
        renderCustomKpis();
        renderChart(currentChartType);
        additionalChartsContainer.querySelectorAll('.additional-chart-card').forEach(renderAdditionalChart);
    }

    const datasetFormatFilter = document.getElementById('datasetFormatFilter');
    if (datasetFormatFilter) {
        datasetFormatFilter.addEventListener('change', function () {
            const wantedFormat = this.value;
            let firstVisibleRadio = null;
            document.querySelectorAll('.dataset-option').forEach(option => {
                const matches = wantedFormat === 'all' || option.dataset.format === wantedFormat;
                option.hidden = !matches;
                const radio = option.querySelector('input[name="selectedDataset"]');
                if (matches && !firstVisibleRadio) firstVisibleRadio = radio;
            });

            const current = document.querySelector('input[name="selectedDataset"]:checked');
            if (current && current.closest('.dataset-option').hidden) {
                if (firstVisibleRadio) firstVisibleRadio.checked = true;
                else document.querySelectorAll('input[name="selectedDataset"]').forEach(radio => radio.checked = false);
                updateDatasetPreview();
            }
        });
    }

    function updateKpiPreview() {
        document.querySelectorAll('input[name="selectedKpis"]').forEach(input => {
            const card = document.querySelector('[data-kpi="' + input.value + '"]');
            if (card) card.classList.toggle('is-hidden', !input.checked);
        });
    }

    // Create a coordinated palette from the selected colour so every pie/donut slice changes together.
    function buildChartPalette(baseColour, count = 8) {
        const hex = String(baseColour || '#9f2457').replace('#', '');
        const fullHex = hex.length === 3 ? hex.split('').map(char => char + char).join('') : hex;
        const red = parseInt(fullHex.substring(0, 2), 16) || 0;
        const green = parseInt(fullHex.substring(2, 4), 16) || 0;
        const blue = parseInt(fullHex.substring(4, 6), 16) || 0;
        const palette = [];
        const total = Math.max(1, count);

        for (let index = 0; index < total; index++) {
            // Alternate between the chosen colour and lighter tints of that same colour.
            const lighten = total === 1 ? 0 : (index / total) * 0.68;
            const r = Math.round(red + (255 - red) * lighten);
            const g = Math.round(green + (255 - green) * lighten);
            const b = Math.round(blue + (255 - blue) * lighten);
            palette.push('#' + [r, g, b].map(value => value.toString(16).padStart(2, '0')).join(''));
        }
        return palette;
    }

    function renderChart(type) {
        currentChartType = type;
        const colour = chartColourInput.value;
        const title = chartTitleInput.value.trim() || 'Dataset Overview';
        chartLabel.textContent = title;

        const common = {
            chart: {
                height: 255,
                toolbar: { show: false },
                fontFamily: 'DM Sans, sans-serif',
                animations: { enabled: true }
            },
            colors: [colour],
            fill: { type: 'solid', colors: [colour], opacity: 1 },
            dataLabels: { enabled: false },
            grid: { borderColor: '#f1e5eb', strokeDashArray: 4 },
            legend: { fontFamily: 'DM Sans, sans-serif' },
            tooltip: { theme: 'light' }
        };

        let options;
        if (!currentChartData.labels.length) {
            options = {
                ...common,
                chart: { ...common.chart, type: 'bar' },
                series: [{ name: 'Records', data: [] }],
                noData: { text: 'Select a readable CSV dataset to view your chart.' }
            };
        } else if (type === 'pie') {
            options = {
                ...common,
                chart: { ...common.chart, type: 'pie' },
                series: currentChartData.values,
                labels: currentChartData.labels,
                colors: buildChartPalette(colour, currentChartData.labels.length),
                fill: { type: 'solid', opacity: 1 },
                stroke: { width: 3, colors: ['#fff'] },
                legend: { position: 'bottom' }
            };
        } else {
            options = {
                ...common,
                chart: { ...common.chart, type: type },
                series: [{
                    name: currentChartData.numericColumn || 'Number of records',
                    data: currentChartData.values
                }],
                xaxis: {
                    categories: currentChartData.labels,
                    labels: { style: { colors: '#8a7881', fontFamily: 'DM Sans' } },
                    axisBorder: { show: false },
                    axisTicks: { show: false }
                },
                yaxis: {
                    labels: {
                        style: { colors: '#8a7881', fontFamily: 'DM Sans' },
                        formatter: value => formatNumber(value)
                    }
                },
                stroke: { curve: 'smooth', width: type === 'line' ? 3 : 2 },
                fill: type === 'area'
                    ? { type: 'gradient', colors: [colour], gradient: { opacityFrom: 0.35, opacityTo: 0.04 } }
                    : { type: 'solid', colors: [colour], opacity: 1 },
                plotOptions: type === 'bar'
                    ? { bar: { distributed: false, borderRadius: 6, columnWidth: '42%' } }
                    : {}
            };
        }

        if (chart) chart.destroy();
        chart = new ApexCharts(document.querySelector('#chartPreview'), options);
        chart.render();
    }

    titleInput.addEventListener('input', () => {
        previewTitle.textContent = titleInput.value.trim() || 'Untitled Dashboard';
    });

    descriptionInput.addEventListener('input', () => {
        previewDescription.textContent = descriptionInput.value.trim() || 'No description added yet.';
    });

    categoryInput.addEventListener('change', () => {
        previewCategory.textContent = categoryInput.value.toUpperCase();
    });

    document.querySelectorAll('input[name="selectedDataset"]').forEach(input => {
        input.addEventListener('change', updateDatasetPreview);
    });

    // Make the entire dataset row selectable, including its text and icon.
    document.querySelectorAll('.dataset-option').forEach(option => {
        option.addEventListener('click', function (event) {
            if (event.target.closest('a, button')) return;
            const radio = this.querySelector('input[name="selectedDataset"]');
            if (!radio || this.hidden) return;
            if (!radio.checked) {
                radio.checked = true;
                radio.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
    });

    document.querySelectorAll('input[name="selectedKpis"]').forEach(input => {
        input.addEventListener('change', updateKpiPreview);
    });

    document.querySelectorAll('input[name="chartType"]').forEach(input => {
        input.addEventListener('change', () => {
            document.querySelectorAll('.chart-type-option').forEach(option => {
                option.classList.toggle('active', option.querySelector('input').checked);
            });
            renderChart(input.value);
        });
    });

    chartTitleInput.addEventListener('input', () => renderChart(currentChartType));
    const updateMainChartColour = () => {
        colourHex.textContent = chartColourInput.value.toUpperCase();
        renderChart(currentChartType);
    };
    chartColourInput.addEventListener('input', updateMainChartColour);
    chartColourInput.addEventListener('change', updateMainChartColour);

    document.getElementById('continueBuilder').addEventListener('click', function () {
        const title = titleInput.value.trim();
        const dataset = selectedDatasetId();
        const kpis = Array.from(document.querySelectorAll('input[name="selectedKpis"]:checked'))
            .map(input => input.parentElement.querySelector('strong').textContent)
            .concat(customKpis.map(kpi => kpi.name));

        if (!title) {
            alert('Please enter a dashboard name.');
            titleInput.focus();
            return;
        }
        if (!dataset) {
            alert('Please upload and select a dataset first.');
            return;
        }
        const chosenOption = document.querySelector('input[name="selectedDataset"]:checked')?.closest('.dataset-option');
        if (chosenOption && chosenOption.dataset.format === 'excel') {
            alert('Excel file selected. Excel data preview is not connected yet. Please select a CSV file for now.');
            return;
        }
        if (kpis.length === 0) {
            alert('Please select at least one KPI card.');
            return;
        }

        alert(
            'Your dashboard configuration is ready!\\n\\n' +
            'Dashboard: ' + title + '\\n' +
            'Category: ' + categoryInput.value + '\\n' +
            'Dataset ID: ' + dataset + '\\n' +
            'KPI Cards: ' + kpis.join(', ') + '\\n' +
            'Chart: ' + currentChartType.toUpperCase() +
            '\\n\\nLive preview is using the selected uploaded CSV. Saving will be connected next.'
        );
    });

    // ADVANCED MULTI-CHART BUILDER
    let additionalChartCounter = 0;
    const additionalChartInstances = new Map();
    const additionalChartsContainer = document.getElementById('additionalCharts');

    function chartColumnOptions(selectedDataset, selectedValue = '') {
        const headers = selectedDataset && selectedDataset.headers ? selectedDataset.headers : [];
        return '<option value="">Choose column</option>' + headers.map(header =>
            '<option value="' + escapeChartHtml(header) + '" ' + (header === selectedValue ? 'selected' : '') + '>' + escapeChartHtml(header) + '</option>'
        ).join('');
    }

    function escapeChartHtml(value) {
        return String(value).replace(/[&<>"']/g, character => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
        }[character]));
    }

    function addAdditionalChart() {
        const id = ++additionalChartCounter;
        const dataset = getSelectedDataset();
        const headers = dataset && dataset.headers ? dataset.headers : [];
        const defaultX = headers[0] || '';
        const defaultY = headers.find(header => dataset.rows.some(row => parseNumeric(row[header]) !== null)) || '';
        const card = document.createElement('div');
        card.className = 'additional-chart-card';
        card.dataset.chartId = String(id);
        card.style.cssText = 'padding:16px;border:1px solid #ead9e1;border-radius:14px;background:#fffafd;';
        card.innerHTML = `
            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px;">
                <strong style="color:#76183f;">Chart ${id}</strong>
                <button type="button" data-remove-chart="${id}" aria-label="Remove chart" style="border:0;border-radius:8px;padding:6px 11px;background:#fff0f6;color:#9f2457;cursor:pointer;font-weight:700;">Remove</button>
            </div>
            <div class="form-group"><label>Chart Title</label><input type="text" data-chart-title value="Sales Chart ${id}" maxlength="60"></div>
            <div class="form-group"><label>Chart Type</label><select data-chart-type><option value="bar">Bar</option><option value="line">Line</option><option value="area">Area</option><option value="pie">Pie</option><option value="donut">Donut</option></select></div>
            <div class="form-group"><label>X-Axis / Category</label><select data-chart-x>${chartColumnOptions(dataset, defaultX)}</select></div>
            <div class="form-group"><label>Y-Axis / Value (optional)</label><select data-chart-y>${chartColumnOptions(dataset, defaultY)}</select><small style="color:#8a7881;">Choose a numeric column to calculate its total. Leave blank to count records.</small></div>
            <div class="form-group"><label>Sort Values</label><select data-chart-sort><option value="none">Default</option><option value="asc">Lowest to highest</option><option value="desc">Highest to lowest</option></select></div>
            <div class="form-group"><label>Filter Category (optional)</label><input type="text" data-chart-filter placeholder="e.g. Electronics"></div>
            <div class="form-group"><label>Chart Colour</label><div style="display:flex;align-items:center;gap:10px;"><input type="color" data-chart-colour value="#9f2457" style="width:58px;height:38px;padding:3px;border:1px solid #ead9e1;border-radius:8px;cursor:pointer;"><span data-chart-colour-value style="font-size:12px;font-weight:700;color:#705565;">#9F2457</span></div><small style="color:#8a7881;">This colour only affects Chart ${id}.</small></div>
            <div id="additionalChartPreview${id}" style="min-height:260px;margin-top:12px;"></div>
        `;
        additionalChartsContainer.appendChild(card);
        card.querySelectorAll('input:not([type=\"color\"]), select').forEach(control => {
            control.addEventListener('input', () => renderAdditionalChart(card));
            control.addEventListener('change', () => renderAdditionalChart(card));
        });
        const individualColourInput = card.querySelector('[data-chart-colour]');
        const individualColourValue = card.querySelector('[data-chart-colour-value]');
        const updateIndividualChartColour = () => {
            individualColourValue.textContent = individualColourInput.value.toUpperCase();
            renderAdditionalChart(card);
        };
        individualColourInput.addEventListener('input', updateIndividualChartColour);
        individualColourInput.addEventListener('change', updateIndividualChartColour);
        card.querySelector('[data-remove-chart]').addEventListener('click', () => {
            const instance = additionalChartInstances.get(id);
            if (instance) instance.destroy();
            additionalChartInstances.delete(id);
            card.remove();
        });
        renderAdditionalChart(card);
    }

    function renderAdditionalChart(card) {
        const id = Number(card.dataset.chartId);
        const dataset = getSelectedDataset();
        const headers = dataset && dataset.headers ? dataset.headers : [];
        const xColumn = card.querySelector('[data-chart-x]').value;
        const yColumn = card.querySelector('[data-chart-y]').value;
        const type = card.querySelector('[data-chart-type]').value;
        const title = card.querySelector('[data-chart-title]').value.trim() || 'Untitled Chart';
        const sort = card.querySelector('[data-chart-sort]').value;
        const filter = card.querySelector('[data-chart-filter]').value.trim().toLowerCase();
        const colour = card.querySelector('[data-chart-colour]').value;
        const preview = card.querySelector('#additionalChartPreview' + id);

        // Keep column choices in sync when the user changes dataset.
        const previousX = xColumn;
        const previousY = yColumn;
        const headerSignature = JSON.stringify(headers);
        if (card.dataset.headerSignature !== headerSignature) {
            card.querySelector('[data-chart-x]').innerHTML = chartColumnOptions(dataset, headers.includes(previousX) ? previousX : (headers[0] || ''));
            card.querySelector('[data-chart-y]').innerHTML = chartColumnOptions(dataset, headers.includes(previousY) ? previousY : '');
            card.dataset.headerSignature = headerSignature;
        }

        let grouped = {};
        if (dataset && dataset.fileAvailable && xColumn) {
            dataset.rows.forEach(row => {
                const label = String(row[xColumn] ?? '').trim() || 'Unspecified';
                if (filter && !label.toLowerCase().includes(filter)) return;
                let value = 1;
                if (yColumn) {
                    const numeric = parseNumeric(row[yColumn]);
                    if (numeric === null) return;
                    value = numeric;
                }
                grouped[label] = (grouped[label] || 0) + value;
            });
        }
        let entries = Object.entries(grouped);
        if (sort === 'asc') entries.sort((a, b) => a[1] - b[1]);
        if (sort === 'desc') entries.sort((a, b) => b[1] - a[1]);
        entries = entries.slice(0, 20);
        const labels = entries.map(entry => entry[0]);
        const values = entries.map(entry => entry[1]);

        const options = {
            chart: { type: type === 'donut' ? 'donut' : type, height: 260, toolbar: { show: true }, fontFamily: 'DM Sans, sans-serif' },
            title: { text: title, style: { fontSize: '14px', fontWeight: 700, color: '#705565' } },
            colors: (type === 'donut' || type === 'pie') ? buildChartPalette(colour, labels.length) : [colour],
            fill: (type === 'donut' || type === 'pie')
                ? { type: 'solid', opacity: 1 }
                : (type === 'area'
                    ? { type: 'gradient', colors: [colour], gradient: { opacityFrom: 0.35, opacityTo: 0.04 } }
                    : { type: 'solid', colors: [colour], opacity: 1 }),
            noData: { text: 'Choose a readable CSV dataset and columns.' },
            dataLabels: { enabled: type === 'donut' || type === 'pie' },
            legend: { position: 'bottom' },
            series: (type === 'donut' || type === 'pie') ? values : [{ name: yColumn || 'Record Count', data: values }],
            labels: (type === 'donut' || type === 'pie') ? labels : undefined,
            xaxis: (type === 'donut' || type === 'pie') ? undefined : { categories: labels },
            stroke: { curve: 'smooth', width: 3 },
            plotOptions: type === 'donut' ? { pie: { donut: { size: '58%' } } } : { bar: { distributed: false, borderRadius: 5, columnWidth: '48%' } }
        };
        const oldChart = additionalChartInstances.get(id);
        if (oldChart) oldChart.destroy();
        const nextChart = new ApexCharts(preview, options);
        additionalChartInstances.set(id, nextChart);
        nextChart.render();
    }

    document.getElementById('addChartButton').addEventListener('click', addAdditionalChart);

    // Responsive sidebar controls
    const sidebar = document.getElementById('vizzySidebar');
    const overlay = document.getElementById('sidebarOverlay');

    function closeSidebar() {
        sidebar.classList.remove('open');
        overlay.classList.remove('show');
    }

    document.getElementById('menuToggle').addEventListener('click', () => {
        sidebar.classList.add('open');
        overlay.classList.add('show');
    });
    document.getElementById('sidebarClose').addEventListener('click', closeSidebar);
    overlay.addEventListener('click', closeSidebar);

    updateDatasetPreview();
    updateKpiPreview();
    refreshCustomKpiColumns();
    renderCustomKpis();
    renderChart('bar');
});
</script>

</body>
</html>
=======

<?php
require_once __DIR__ . '/config.php';

// Make sure the user is logged in
$user = require_login($pdo);

// Page title
$pageTitle = 'Create Dashboard';

// Reuse the existing VIZZY header
require_once __DIR__ . '/partials_header.php';
?>

<style>
/* ========================================
   VIZZY - BUSINESS & SALES DASHBOARD BUILDER
======================================== */

.builder-page {
    width: 100%;
    max-width: 100%;
    margin: 0 auto;
}

.builder-heading {
    margin-bottom: 25px;
}

.builder-heading h1 {
    margin-bottom: 8px;
}

.builder-description {
    color: var(--muted);
    font-size: 14px;
    line-height: 1.6;
    margin: 0;
}

.builder-panel {
    background: var(--white);
    border: 1px solid var(--line);
    border-radius: 20px;
    padding: 26px;
    box-shadow: 0 8px 25px rgba(126, 35, 75, .05);
    margin-bottom: 22px;
}

.builder-section-title {
    font: 700 17px Manrope, sans-serif;
    color: var(--ink);
    margin: 0 0 7px;
}

.builder-section-description {
    color: var(--muted);
    font-size: 13px;
    margin: 0 0 20px;
    line-height: 1.6;
}

/* FORM */

.builder-form label {
    display: block;
    color: #573647;
    font-size: 13px;
    font-weight: 700;
    margin: 16px 0 8px;
}

.builder-form input,
.builder-form textarea,
.builder-form select {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #e9cfdb;
    border-radius: 11px;
    background: #fff;
    color: var(--ink);
    font: inherit;
    font-size: 14px;
    outline: none;
}

.builder-form textarea {
    resize: vertical;
    min-height: 90px;
}

.builder-form input:focus,
.builder-form textarea:focus,
.builder-form select:focus {
    border-color: var(--pink);
    box-shadow: 0 0 0 3px rgba(237, 134, 176, .15);
}

.builder-hint {
    display: block;
    color: var(--muted);
    font-size: 11px;
    margin-top: 6px;
}

/* DATASET SELECTION */

.dataset-heading {
    margin-top: 25px;
    padding-top: 20px;
    border-top: 1px solid var(--line);
}

.dataset-options {
    display: grid;
    gap: 10px;
    margin-top: 10px;
}

.dataset-option {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px;
    border: 1px solid #e9cfdb;
    border-radius: 12px;
    background: #fff;
    cursor: pointer;
    transition: .18s ease;
}

.dataset-option:hover {
    border-color: var(--pink);
    background: var(--pink-pale);
}

.dataset-option:has(input:checked) {
    border-color: var(--wine);
    background: var(--pink-soft);
}

.dataset-option input {
    width: 17px;
    height: 17px;
    accent-color: var(--wine);
    flex: 0 0 17px;
    margin: 0;
}

.dataset-option strong {
    display: block;
    color: var(--ink);
    font-size: 13px;
    margin-bottom: 4px;
}

.dataset-option span {
    display: block;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.5;
}

.preview-dataset {
    display: inline-block;
    margin-top: 12px;
    padding: 7px 11px;
    border-radius: 8px;
    background: var(--pink-soft);
    color: var(--wine);
    font-size: 11px;
    font-weight: 700;
}

/* KPI CARD SELECTION */

.kpi-heading {
    margin-top: 25px;
    padding-top: 20px;
    border-top: 1px solid var(--line);
}

.kpi-options {
    display: grid;
    gap: 10px;
    margin-top: 10px;
}

.kpi-option {
    display: flex !important;
    align-items: center;
    gap: 10px;
    padding: 12px;
    border: 1px solid #e9cfdb;
    border-radius: 11px;
    cursor: pointer;
    margin: 0 !important;
    transition: .18s ease;
}

.kpi-option:hover {
    background: var(--pink-pale);
    border-color: var(--pink);
}

.kpi-option input {
    width: 17px !important;
    height: 17px;
    flex: 0 0 17px;
    margin: 0;
    padding: 0;
    accent-color: var(--wine);
}

.kpi-option span {
    color: var(--ink);
    font-size: 13px;
}

/* KPI PREVIEW CARDS */

.kpi-preview-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 18px;
}

.kpi-card {
    background: var(--white);
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: 15px;
    min-width: 0;
}

.kpi-card.is-hidden {
    display: none;
}

.kpi-card span {
    display: block;
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 9px;
}

.kpi-card strong {
    display: block;
    color: var(--wine);
    font: 800 21px Manrope, sans-serif;
    overflow-wrap: anywhere;
}

.kpi-card small {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-top: 5px;
}

/* MAIN LAYOUT */

.builder-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.2fr);
    gap: 22px;
    align-items: start;
}

/* DASHBOARD PREVIEW */

.builder-preview {
    min-height: 350px;
    background: var(--pink-pale);
    border: 1px dashed #dfb5c8;
    border-radius: 16px;
    padding: 22px;
}

.builder-preview-header {
    padding-bottom: 16px;
    border-bottom: 1px solid var(--line);
    margin-bottom: 18px;
}

.builder-preview-header h2 {
    font: 700 20px Manrope, sans-serif;
    color: var(--ink);
    margin: 0 0 7px;
    overflow-wrap: anywhere;
}

.builder-preview-header p {
    color: var(--muted);
    font-size: 12px;
    margin: 0;
    overflow-wrap: anywhere;
}

.builder-preview-placeholder {
    min-height: 190px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    text-align: center;
    color: var(--muted);
    padding: 20px;
}

.builder-preview-icon {
    width: 58px;
    height: 58px;
    display: grid;
    place-items: center;
    background: var(--pink-soft);
    color: var(--wine);
    border-radius: 16px;
    font-size: 27px;
    margin-bottom: 13px;
}

.builder-preview-placeholder strong {
    color: var(--ink);
    font-size: 14px;
    margin-bottom: 6px;
}

.builder-preview-placeholder span {
    font-size: 12px;
    line-height: 1.5;
}

/* STATUS */

.builder-status {
    padding: 12px 14px;
    border-radius: 10px;
    background: var(--pink-soft);
    color: var(--wine);
    font-size: 12px;
    line-height: 1.5;
    margin-top: 15px;
}

/* BUILDING STEPS */

.builder-step {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    padding: 13px 0;
    border-bottom: 1px solid var(--line);
}

.builder-step:last-child {
    border-bottom: 0;
    padding-bottom: 0;
}

.builder-step-number {
    width: 27px;
    height: 27px;
    flex: 0 0 27px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: var(--pink-soft);
    color: var(--wine);
    font-size: 12px;
    font-weight: 700;
}

.builder-step strong {
    display: block;
    font-size: 13px;
    color: var(--ink);
    margin-bottom: 4px;
}

.builder-step span {
    display: block;
    font-size: 12px;
    color: var(--muted);
    line-height: 1.5;
}

/* BUTTONS */

.builder-actions {
    display: flex;
    gap: 12px;
    justify-content: flex-end;
    flex-wrap: wrap;
    margin-top: 22px;
}

.builder-btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    border: 0;
    border-radius: 11px;
    padding: 12px 20px;
    background: var(--wine);
    color: #fff;
    font: 700 13px 'DM Sans', sans-serif;
    text-decoration: none;
    cursor: pointer;
    transition: .18s ease;
}

.builder-btn:hover {
    background: var(--wine-dark);
    color: #fff;
    transform: translateY(-1px);
}

.builder-btn-secondary {
    background: var(--pink-soft);
    color: var(--wine);
}

.builder-btn-secondary:hover {
    background: #fbdce9;
    color: var(--wine-dark);
}

/* RESPONSIVE */

@media (max-width: 760px) {
    .builder-layout {
        grid-template-columns: 1fr;
    }

    .builder-panel {
        padding: 20px;
    }

    .builder-actions {
        flex-direction: column;
    }

    .builder-btn {
        width: 100%;
    }

    .kpi-preview-grid {
        grid-template-columns: 1fr;
    }
}

/* ========================================
   CHART GENERATION
======================================== */

.chart-generation-section {
    margin-top: 28px;
    padding: 22px;
    background: #fff;
    border: 1px solid #f0dce5;
    border-radius: 14px;
}

.chart-generation-section h3 {
    color: var(--wine-dark);
    font-size: 18px;
    margin-bottom: 7px;
}

.chart-generation-section > p {
    color: #8b7b82;
    font-size: 13px;
    margin-bottom: 18px;
}

.chart-type-options {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
    margin-bottom: 22px;
}

.chart-type-option {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px;
    border: 1px solid #ead5df;
    border-radius: 10px;
    cursor: pointer;
    background: #fffafd;
    transition: 0.2s ease;
}

.chart-type-option:hover {
    border-color: var(--wine);
    background: #fff2f7;
}

.chart-type-option input {
    accent-color: var(--wine);
}

.chart-type-option span {
    color: #604b55;
    font-size: 13px;
    font-weight: 600;
}

.chart-preview-box {
    padding: 18px;
    background: #fffafd;
    border: 1px solid #f0dce5;
    border-radius: 12px;
}

.chart-preview-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
}

.chart-preview-heading strong {
    color: var(--wine-dark);
    font-size: 14px;
}

.chart-preview-heading span {
    color: var(--wine);
    font-size: 12px;
    font-weight: 600;
}

.chart-preview-placeholder {
    min-height: 190px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    gap: 10px;
    text-align: center;
    border: 1px dashed #dfb5c8;
    border-radius: 10px;
    padding: 20px;
}

.chart-preview-icon {
    font-size: 35px;
}

.chart-preview-placeholder strong {
    color: #604b55;
    font-size: 14px;
}

.chart-preview-placeholder span {
    color: #9b8991;
    font-size: 12px;
    max-width: 300px;
}

@media (max-width: 600px) {
    .chart-type-options {
        grid-template-columns: 1fr;
    }
}
/* REAL CHART PREVIEW */

.chart-preview-placeholder {
    display: block;
    width: 100%;
    min-height: 300px;
    padding: 15px;
    background: #fff;
}

#vizzySalesChart {
    width: 100%;
    min-height: 280px;
}

/* ========================================
   CHART CUSTOMISATION
======================================== */

.chart-customisation {
    margin-top: 22px;
    padding: 20px;
    background: #fff;
    border: 1px solid #f0dce5;
    border-radius: 12px;
}

.chart-customisation h3 {
    color: var(--wine-dark);
    font-size: 17px;
    margin-bottom: 7px;
}

.chart-customisation > p {
    color: #8b7b82;
    font-size: 13px;
    margin-bottom: 18px;
}

.customisation-controls {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.customisation-field {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.customisation-field label {
    color: #604b55;
    font-size: 13px;
    font-weight: 600;
}

.customisation-field input[type="text"] {
    width: 100%;
    padding: 11px 12px;
    border: 1px solid #ead5df;
    border-radius: 8px;
    outline: none;
    font-family: inherit;
    font-size: 13px;
}

.customisation-field input[type="text"]:focus {
    border-color: var(--wine);
}

.customisation-field input[type="color"] {
    width: 100%;
    height: 42px;
    padding: 4px;
    border: 1px solid #ead5df;
    border-radius: 8px;
    background: white;
    cursor: pointer;
}

@media (max-width: 600px) {
    .customisation-controls {
        grid-template-columns: 1fr;
    }
}

</style>


<div class="builder-page">

    <!-- PAGE HEADING -->
    <div class="builder-heading">

        <p class="eyebrow">VIZZY / DASHBOARD BUILDER</p>

        <h1>Create New Dashboard</h1>
        <p class="builder-description">
            Build your business and sales analytics dashboard.
            Enter your dashboard details and select the type
            of business data you want to analyse.
        </p>

    </div>


    <!-- MAIN BUILDER CONTENT -->
    <div class="builder-layout">

        <!-- LEFT: DASHBOARD DETAILS -->
        <section class="builder-panel">

            <h2 class="builder-section-title">
                Dashboard Details
            </h2>

            <p class="builder-section-description">
                Give your dashboard a name and description to get started.
            </p>

            <div class="builder-form">

                <!-- DASHBOARD NAME -->
                <label for="dashboardTitle">
                    Dashboard Name
                </label>

                <input
                    type="text"
                    id="dashboardTitle"
                    placeholder="e.g. Monthly Sales Performance"
                    maxlength="100"
                    value="My New Dashboard"
                >

                <span class="builder-hint">
                    Choose a clear name for your dashboard.
                </span>


                <!-- DESCRIPTION -->
                <label for="dashboardDescription">
                    Dashboard Description
                </label>

                <textarea
                    id="dashboardDescription"
                    placeholder="Describe the purpose of your business dashboard..."
                    maxlength="500"
                ></textarea>

                <span class="builder-hint">
                    Briefly explain what your dashboard will analyse.
                </span>


                <!-- CATEGORY -->
                <label for="dashboardCategory">
                    Dashboard Category
                </label>

                <select id="dashboardCategory">

                    <option value="Sales Analytics">Sales Analytics</option>
                    <option value="Revenue Analytics">Revenue Analytics</option>
                    <option value="Product Performance">Product Performance</option>
                    <option value="Profit & Loss">Profit & Loss</option>
                    <option value="Business Performance">Business Performance</option>

                </select>

                <span class="builder-hint">
                    Select the category that best describes your dashboard.
                </span>


                <!-- DATASET SELECTION -->
                <div class="dataset-heading">

                    <h2 class="builder-section-title">
                        Select Dataset
                    </h2>

                    <p class="builder-section-description">
                        Choose the type of business data you want
                        to use for your dashboard.
                    </p>

                </div>


                <div class="dataset-options">

                    <label class="dataset-option">

                        <input
                            type="radio"
                            name="selectedDataset"
                            value="Sales Records"
                        >

                        <div>
                            <strong>Sales Records</strong>

                            <span>
                                Analyse total sales, transactions and sales performance.
                            </span>
                        </div>

                    </label>


                    <label class="dataset-option">

                        <input
                            type="radio"
                            name="selectedDataset"
                            value="Product Sales"
                        >

                        <div>
                            <strong>Product Sales</strong>

                            <span>
                                Identify best-selling products and product performance.
                            </span>
                        </div>

                    </label>


                    <label class="dataset-option">

                        <input
                            type="radio"
                            name="selectedDataset"
                            value="Monthly Revenue"
                        >

                        <div>
                            <strong>Monthly Revenue</strong>

                            <span>
                                Analyse monthly revenue and sales trends.
                            </span>
                        </div>

                    </label>

                </div>

                <span class="builder-hint">
                    Select one dataset to continue.
                </span>


                <!-- KPI CARD SELECTION -->
                <div class="kpi-heading">

                    <h2 class="builder-section-title">
                        Select KPI Cards
                    </h2>

                    <p class="builder-section-description">
                        Choose the key business metrics you want to display
                        on your dashboard.
                    </p>

                </div>

                <div class="kpi-options">

                    <label class="kpi-option">
                        <input
                            type="checkbox"
                            name="selectedKpis"
                            value="totalSales"
                            checked
                        >
                        <span>Total Sales</span>
                    </label>

                    <label class="kpi-option">
                        <input
                            type="checkbox"
                            name="selectedKpis"
                            value="totalRevenue"
                            checked
                        >
                        <span>Total Revenue</span>
                    </label>

                    <label class="kpi-option">
                        <input
                            type="checkbox"
                            name="selectedKpis"
                            value="bestSelling"
                            checked
                        >
                        <span>Best-selling Product</span>
                    </label>

                    <label class="kpi-option">
                        <input
                            type="checkbox"
                            name="selectedKpis"
                            value="profitLoss"
                            checked
                        >
                        <span>Profit & Loss</span>
                    </label>

                </div>

                <span class="builder-hint">
                    Select the KPI cards you want to include.
                </span>

            </div>


            <!-- INFORMATION NOTE -->
            <div class="builder-status">

                <strong>Note:</strong>

                These are temporary dataset options.
                Actual uploaded business datasets will be connected
                after the Data Management module is completed.

            </div>

        </section>


        <!-- RIGHT: DASHBOARD PREVIEW -->
        <section class="builder-panel">

            <h2 class="builder-section-title">
                Dashboard Preview
            </h2>

            <p class="builder-section-description">
                Preview your dashboard title, description and
                selected business dataset.
            </p>

            <div class="builder-preview">

                <div class="builder-preview-header">

                    <h2 id="previewTitle">
                        My New Dashboard
                    </h2>

                    <p id="previewDescription">
                        Your business dashboard description will appear here.
                    </p>

                    <div
                        class="preview-dataset"
                        id="previewDataset"
                    >
                        No dataset selected
                    </div>

                </div>


                <!-- KPI CARDS PREVIEW -->
                <div class="kpi-preview-grid">

                    <div class="kpi-card" data-kpi="totalSales">
                        <span>Total Sales</span>
                        <strong>—</strong>
                        <small>Waiting for dataset</small>
                    </div>

                    <div class="kpi-card" data-kpi="totalRevenue">
                        <span>Total Revenue</span>
                        <strong>—</strong>
                        <small>Waiting for dataset</small>
                    </div>

                    <div class="kpi-card" data-kpi="bestSelling">
                        <span>Best-selling Product</span>
                        <strong>—</strong>
                        <small>Waiting for dataset</small>
                    </div>

                    <div class="kpi-card" data-kpi="profitLoss">
                        <span>Profit & Loss</span>
                        <strong>—</strong>
                        <small>Waiting for dataset</small>
                    </div>

                </div>


<!-- CHART GENERATION PREVIEW -->
<div class="chart-generation-section">

    <h3>Chart Generation</h3>

    <p>Select a chart type to visualise your business data.</p>

    <div class="chart-type-options">

        <label class="chart-type-option">
            <input type="radio" name="chartType" value="bar" checked>
            <span>📊 Bar Chart</span>
        </label>

        <label class="chart-type-option">
            <input type="radio" name="chartType" value="line">
            <span>📈 Line Chart</span>
        </label>

        <label class="chart-type-option">
            <input type="radio" name="chartType" value="pie">
            <span>🥧 Pie Chart</span>
        </label>

        <label class="chart-type-option">
            <input type="radio" name="chartType" value="area">
            <span>📉 Area Chart</span>
        </label>

    </div>

<!-- CHART CUSTOMISATION -->
<div class="chart-customisation">

    <h3>Customise Your Chart</h3>

    <p>Personalise your chart appearance.</p>

    <div class="customisation-controls">

        <div class="customisation-field">
            <label for="chartTitleInput">Chart Title</label>

            <input
                type="text"
                id="chartTitleInput"
                placeholder="Enter chart title"
                value="Monthly Sales Performance"
            >
        </div>

        <div class="customisation-field">
            <label for="chartColourInput">Chart Colour</label>

            <input
                type="color"
                id="chartColourInput"
                value="#9f2457"
            >
        </div>

    </div>

</div>

    <div class="chart-preview-box">

        <div class="chart-preview-heading">
            <strong>Chart Preview</strong>
            <span id="selectedChartLabel">Bar Chart</span>
        </div>

        <div class="chart-preview-placeholder" id="chartPreview">
            <div class="chart-preview-icon">📊</div>
            <strong>Your chart will appear here</strong>
            <span>Select a chart type to preview your dashboard visualisation.</span>
        </div>

    </div>

</div>

                <div class="builder-preview-placeholder">

                    <div class="builder-preview-icon">
                        ▦
                    </div>

                    <strong>
                        Your business dashboard is ready to be built
                    </strong>

                    <span>
                        Add charts to analyse total sales, revenue,
                        best-selling products and monthly sales trends.
                    </span>

                </div>

            </div>

        </section>

    </div>


    <!-- BUILDING STEPS -->
    <section class="builder-panel">

        <h2 class="builder-section-title">
            Dashboard Building Steps
        </h2>

        <p class="builder-section-description">
            Follow these steps to complete your business and sales analytics dashboard.
        </p>


        <div class="builder-step">

            <div class="builder-step-number">1</div>

            <div>
                <strong>Create Dashboard</strong>

                <span>
                    Enter your dashboard name, description and category.
                </span>
            </div>

        </div>


        <div class="builder-step">

            <div class="builder-step-number">2</div>

            <div>
                <strong>Select Dataset</strong>

                <span>
                    Choose sales records, product sales or monthly revenue data.
                </span>
            </div>

        </div>


        <div class="builder-step">

            <div class="builder-step-number">3</div>

            <div>
                <strong>Add KPI Cards and Charts</strong>

                <span>
                    Display total sales, total revenue, best-selling products
                    and monthly sales trends.
                </span>
            </div>

        </div>


        <div class="builder-step">

            <div class="builder-step-number">4</div>

            <div>
                <strong>Customise Dashboard</strong>

                <span>
                    Adjust chart types, appearance and dashboard layout.
                </span>
            </div>

        </div>


        <div class="builder-step">

            <div class="builder-step-number">5</div>

            <div>
                <strong>Preview and Save</strong>

                <span>
                    Review your completed business analytics dashboard and save it.
                </span>
            </div>

        </div>


        <div class="builder-actions">

            <a
                href="dashboard.php"
                class="builder-btn builder-btn-secondary"
            >
                Back to Dashboard
            </a>

            <button
                type="button"
                class="builder-btn"
                onclick="showBuilderMessage()"
            >
                Continue Building
            </button>

        </div>

    </section>

</div>


<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>

<script>
// ========================================
// VIZZY - BUSINESS & SALES DASHBOARD BUILDER
// LIVE PREVIEW
// ========================================


// ========================================
// DASHBOARD INFORMATION
// ========================================

const dashboardTitle = document.getElementById('dashboardTitle');
const dashboardDescription = document.getElementById('dashboardDescription');

const previewTitle = document.getElementById('previewTitle');
const previewDescription = document.getElementById('previewDescription');
const previewDataset = document.getElementById('previewDataset');

const datasetOptions = document.querySelectorAll(
    'input[name="selectedDataset"]'
);


// UPDATE DASHBOARD TITLE
dashboardTitle.addEventListener('input', function () {

    previewTitle.textContent =
        this.value.trim() || 'Untitled Dashboard';

});


// UPDATE DASHBOARD DESCRIPTION
dashboardDescription.addEventListener('input', function () {

    previewDescription.textContent =
        this.value.trim() ||
        'Your business dashboard description will appear here.';

});


// UPDATE SELECTED DATASET
datasetOptions.forEach(function (option) {

    option.addEventListener('change', function () {

        previewDataset.textContent =
            'Dataset: ' + this.value;

    });

});


// ========================================
// KPI CARD SELECTION
// ========================================

const kpiOptions = document.querySelectorAll(
    'input[name="selectedKpis"]'
);

kpiOptions.forEach(function (option) {

    const previewCard = document.querySelector(
        '.kpi-card[data-kpi="' + option.value + '"]'
    );

    if (previewCard) {

        previewCard.classList.toggle(
            'is-hidden',
            !option.checked
        );

    }

    option.addEventListener('change', function () {

        if (previewCard) {

            previewCard.classList.toggle(
                'is-hidden',
                !this.checked
            );

        }

    });

});


// ========================================
// CONTINUE BUILDING - VALIDATION
// ========================================

function showBuilderMessage() {

    const title = dashboardTitle.value.trim();

    const selectedDataset = document.querySelector(
        'input[name="selectedDataset"]:checked'
    );

    const selectedKpis = document.querySelectorAll(
        'input[name="selectedKpis"]:checked'
    );

    if (!title) {

        alert('Please enter a dashboard name first.');
        dashboardTitle.focus();
        return;

    }

    if (!selectedDataset) {

        alert('Please select a dataset first.');
        return;

    }

    if (selectedKpis.length === 0) {

        alert('Please select at least one KPI card.');
        return;

    }

    const kpiNames = Array.from(selectedKpis).map(function (kpi) {

        return kpi.parentElement.querySelector('span').textContent;

    });

    alert(
        'Dashboard details are ready!\n\n' +
        'Dashboard Name: ' + title + '\n' +
        'Category: ' +
        document.getElementById('dashboardCategory').value + '\n' +
        'Selected Dataset: ' + selectedDataset.value + '\n' +
        'Selected KPI Cards: ' + selectedKpis.length + '\n\n' +
        'KPI Cards:\n' + kpiNames.join('\n') + '\n\n' +
        'Next step: Add Charts and Customise Dashboard.'
    );

}


// ========================================
// CHART GENERATION
// ========================================

const chartTypeOptions = document.querySelectorAll(
    'input[name="chartType"]'
);

const selectedChartLabel = document.getElementById(
    'selectedChartLabel'
);

const chartPreview = document.getElementById(
    'chartPreview'
);

const chartTitleInput = document.getElementById(
    'chartTitleInput'
);

const chartColourInput = document.getElementById(
    'chartColourInput'
);

let vizzyChart = null;


// SAMPLE BUSINESS & SALES DATA
// Temporary data for preview only

const salesCategories = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June'
];

const salesValues = [
    12000, 18000, 15000, 25000, 22000, 30000
];

const productNames = [
    'Electronics',
    'Clothing',
    'Food',
    'Accessories'
];

const productSales = [
    45000, 30000, 15000, 10000
];


// ========================================
// CHART GENERATION FUNCTION
// ========================================

function generateVizzyChart(chartType) {

    const chartNames = {
        bar: 'Bar Chart',
        line: 'Line Chart',
        pie: 'Pie Chart',
        area: 'Area Chart'
    };

    selectedChartLabel.textContent = chartNames[chartType];

    if (vizzyChart) {

        vizzyChart.destroy();
        vizzyChart = null;

    }

    chartPreview.innerHTML =
        '<div id="vizzySalesChart"></div>';

    let options = {};


    // BAR CHART
    if (chartType === 'bar') {

        options = {

            chart: {
                type: 'bar',
                height: 300,
                toolbar: { show: true }
            },

            series: [{
                name: 'Sales (RM)',
                data: salesValues
            }],

            xaxis: {
                categories: salesCategories
            },

            plotOptions: {
                bar: {
                    distributed: true,
                    borderRadius: 5,
                    columnWidth: '50%'
                }
            },

            dataLabels: {
                enabled: false
            }

        };

    }


    // LINE CHART
    else if (chartType === 'line') {

        options = {

            chart: {
                type: 'line',
                height: 300,
                toolbar: { show: true }
            },

            series: [{
                name: 'Sales (RM)',
                data: salesValues
            }],

            xaxis: {
                categories: salesCategories
            },

            stroke: {
                curve: 'smooth',
                width: 3
            },

            markers: {
                size: 5
            }

        };

    }


    // PIE CHART
    else if (chartType === 'pie') {

        options = {

            chart: {
                type: 'pie',
                height: 300
            },

            series: productSales,

            labels: productNames,

            legend: {
                position: 'bottom'
            },

            dataLabels: {
                enabled: true
            }

        };

    }


    // AREA CHART
    else if (chartType === 'area') {

        options = {

            chart: {
                type: 'area',
                height: 300,
                toolbar: { show: true }
            },

            series: [{
                name: 'Sales (RM)',
                data: salesValues
            }],

            xaxis: {
                categories: salesCategories
            },

            stroke: {
                curve: 'smooth',
                width: 3
            },

            fill: {
                type: 'gradient',
                gradient: {
                    opacityFrom: 0.5,
                    opacityTo: 0.05
                }
            }

        };

    }


    vizzyChart = new ApexCharts(
        document.querySelector('#vizzySalesChart'),
        options
    );

    vizzyChart.render().then(function () {

        applyChartCustomisation();

    });

}


// ========================================
// CHART CUSTOMISATION
// ========================================

function applyChartCustomisation() {

    if (!vizzyChart) {
        return;
    }

    const chartTitle =
        chartTitleInput.value.trim() ||
        'Monthly Sales Performance';

    const chartColour = chartColourInput.value;

    const selectedType = document.querySelector(
        'input[name="chartType"]:checked'
    );

    if (!selectedType) {
        return;
    }

    const currentChartType = selectedType.value;


    // BAR CHART COLOURS
    const barColours = [
        chartColour,
        '#d66b91',
        '#e9a6bd',
        '#f2d1dc',
        '#b77a96',
        '#e6b8c9'
    ];


    // PIE CHART COLOURS
    const pieColours = [
        chartColour,
        '#d66b91',
        '#e9a6bd',
        '#f2d1dc'
    ];


    let chartColours;

    if (currentChartType === 'bar') {

        chartColours = barColours;

    }

    else if (currentChartType === 'pie') {

        chartColours = pieColours;

    }

    else {

        chartColours = [chartColour];

    }


    vizzyChart.updateOptions({

        title: {
            text: chartTitle,
            align: 'left',
            style: {
                fontSize: '15px',
                fontWeight: '600'
            }
        },

        colors: chartColours

    });

}


// ========================================
// LIVE CHART TITLE CUSTOMISATION
// ========================================

chartTitleInput.addEventListener('input', function () {

    applyChartCustomisation();

});


// ========================================
// LIVE CHART COLOUR CUSTOMISATION
// ========================================

chartColourInput.addEventListener('input', function () {

    applyChartCustomisation();

});


// ========================================
// CHART TYPE SELECTION
// ========================================

chartTypeOptions.forEach(function (option) {

    option.addEventListener('change', function () {

        if (this.checked) {

            generateVizzyChart(this.value);

        }

    });

});


// ========================================
// DEFAULT CHART
// ========================================

generateVizzyChart('bar');

</script>

<?php
// Reuse the existing VIZZY footer
require_once __DIR__ . '/partials_footer.php';
?>
>>>>>>> Stashed changes
