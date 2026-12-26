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
    </style>

</head>

<body class="vizzy-app">

<div class="vizzy-layout">

    <!-- SIDEBAR -->
    <aside class="vizzy-sidebar" id="vizzySidebar">
        <div class="sidebar-brand">
            <a href="dashboard.php" class="vizzy-logo">VIZZY<span>.</span></a>
            <div class="brand-caption">BUSINESS ANALYTICS</div>
            <button type="button" class="sidebar-close" id="sidebarClose" aria-label="Close navigation">×</button>
        </div>

        <div class="sidebar-workspace">
            <div class="workspace-avatar">V</div>
            <div class="workspace-info">
                <strong>My Workspace</strong>
                <small>Personal workspace</small>
            </div>
            <span class="workspace-dots">•••</span>
        </div>

        <div class="sidebar-section-label">WORKSPACE</div>

        <nav class="sidebar-nav">
            <a href="dashboard.php" class="sidebar-link">
                <span class="sidebar-icon">⌂</span><span>Overview</span>
            </a>
            <a href="data_upload.php" class="sidebar-link">
                <span class="sidebar-icon">⇧</span><span>Upload Dataset</span>
            </a>
            <a href="data_preparation.php" class="sidebar-link">
                <span class="sidebar-icon">⚙</span><span>Data Preparation</span>
            </a>

            <div class="sidebar-divider"></div>
            <div class="sidebar-section-label">DATA TOOLS</div>

            <a href="data_upload.php" class="sidebar-link">
                <span class="sidebar-icon">▤</span><span>My Datasets</span>
            </a>
            <a href="data_preparation.php" class="sidebar-link">
                <span class="sidebar-icon">✣</span><span>Clean &amp; Prepare</span>
            </a>
            <a href="create_dashboard.php" class="sidebar-link active">
                <span class="sidebar-icon">▥</span><span>Dashboard Builder</span>
                <span class="active-indicator"></span>
            </a>
            <a href="my_dashboards.php" class="sidebar-link">
                <span class="sidebar-icon">▦</span><span>My Dashboards</span>
            </a>
        </nav>

        <div class="sidebar-bottom">
            <div class="sidebar-help">
                <div class="help-icon">✦</div>
                <strong>Need some help?</strong>
                <p>Build meaningful insights from your business data.</p>
            </div>

            <a href="profile.php" class="sidebar-profile">
                <div class="profile-avatar"><?= e($currentUserInitial) ?></div>
                <div class="profile-info">
                    <strong><?= e($currentUserName) ?></strong>
                    <small>Account settings</small>
                </div>
                <span class="profile-arrow">›</span>
            </a>
        </div>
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
                         <!-- DATASET PREVIEW TABLE -->
<div class="dataset-preview-panel" style="margin:20px 0;padding:20px;background:#fff;border:1px solid #ead9e1;border-radius:14px;">

    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:15px;">
        <div>
            <span class="chart-overline">DATA OVERVIEW</span>
            <h4 style="margin:5px 0;color:#705565;">Dataset Preview</h4>
        </div>

        <span id="datasetPreviewCount" style="font-size:12px;color:#8a7881;">
            0 rows
        </span>
    </div>

    <div style="overflow-x:auto;">
        <table style="width:100%;border-collapse:collapse;font-size:13px;text-align:left;">
            <thead id="datasetPreviewHead"></thead>
            <tbody id="datasetPreviewBody"></tbody>
        </table>
    </div>

    <p id="datasetPreviewMessage" style="margin:12px 0 0;color:#8a7881;font-size:12px;">
        Select a dataset to view its data.
    </p>

</div>
                          <div class="chart-panel" id="mainChartPanel">                            <div class="chart-panel-heading">
                                <div><span class="chart-overline">PERFORMANCE OVERVIEW</span><h4 id="selectedChartLabel">Monthly Sales Performance</h4></div>
                                <span class="chart-period">Last 6 months⌄</span>
                            </div>
                            <div id="chartPreview"></div>
                        </div>
                    </div>

                    <!-- DASHBOARD LAYOUT EDITOR -->
                    <div class="layout-editor-panel" style="margin:18px 0;padding:20px;background:#fff;border:1px solid #ead9e1;border-radius:16px;">
                        <div style="margin-bottom:16px;">
                            <span class="step-label">STEP 06</span>
                            <h3 style="margin:5px 0;color:#76183f;">Dashboard Layout Editor</h3>
                            <p style="margin:0;color:#8a7881;font-size:13px;">
                                Arrange and manage the components in your dashboard preview.
                            </p>
                        </div>

                        <div id="layoutEditorList" style="display:grid;gap:12px;">

                            <div class="layout-editor-item" data-layout-item="previewKpis"
                                style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:13px;border:1px solid #ead9e1;border-radius:10px;">
                                <div>
                                    <strong style="color:#705565;">▦ KPI Cards</strong>
                                    <small style="display:block;color:#8a7881;">Your business performance metrics</small>
                                </div>
                                <div style="display:flex;align-items:center;gap:8px;">
                                    <button type="button" data-layout-move="up" data-target="previewKpis">↑</button>
                                    <button type="button" data-layout-move="down" data-target="previewKpis">↓</button>
                                    <label style="font-size:12px;">
                                        <input type="checkbox" data-layout-toggle="previewKpis" checked> Show
                                    </label>
                                </div>
                            </div>

                            <div class="layout-editor-item" data-layout-item="mainChartPanel"
                                style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:13px;border:1px solid #ead9e1;border-radius:10px;">
                                <div>
                                    <strong style="color:#705565;">▥ Main Chart</strong>
                                    <small style="display:block;color:#8a7881;">Main dashboard visualisation</small>
                                </div>
                                <div style="display:flex;align-items:center;gap:8px;">
                                    <button type="button" data-layout-move="up" data-target="mainChartPanel">↑</button>
                                    <button type="button" data-layout-move="down" data-target="mainChartPanel">↓</button>
                                    <label style="font-size:12px;">
                                        <input type="checkbox" data-layout-toggle="mainChartPanel" checked> Show
                                    </label>
                                </div>
                            </div>

                        </div>

                        <p id="layoutEditorMessage" style="margin:12px 0 0;color:#8a7881;font-size:12px;">
                            Use the arrows to change component order.
                        </p>
                    </div>
                    <!-- END DASHBOARD LAYOUT EDITOR -->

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
    // DATASET PREVIEW TABLE ELEMENTS
const datasetPreviewHead = document.getElementById('datasetPreviewHead');
const datasetPreviewBody = document.getElementById('datasetPreviewBody');
const datasetPreviewCount = document.getElementById('datasetPreviewCount');
const datasetPreviewMessage = document.getElementById('datasetPreviewMessage');
    const chartTitleInput = document.getElementById('chartTitleInput');
    const chartColourInput = document.getElementById('chartColourInput');
    const colourHex = document.getElementById('colourHex');
    const chartLabel = document.getElementById('selectedChartLabel');
    // ========================================
    // DASHBOARD LAYOUT EDITOR
    // ========================================

    const layoutEditorList = document.getElementById('layoutEditorList');
    const layoutEditorMessage = document.getElementById('layoutEditorMessage');

    let layoutComponents = ['previewKpis', 'mainChartPanel'];

    function updateLayoutEditor() {
        if (!layoutEditorList) return;

        layoutComponents.forEach(id => {
            const component = document.getElementById(id);

            const editorItem = layoutEditorList.querySelector(
                '[data-layout-item="' + id + '"]'
            );

            const toggle = layoutEditorList.querySelector(
                '[data-layout-toggle="' + id + '"]'
            );

            if (component && editorItem && toggle) {
                component.hidden = !toggle.checked;
                editorItem.style.opacity = toggle.checked ? '1' : '0.55';
            }
        });

        const visibleItems = layoutComponents.filter(id => {
            const toggle = layoutEditorList.querySelector(
                '[data-layout-toggle="' + id + '"]'
            );

            return toggle && toggle.checked;
        });

        if (layoutEditorMessage) {
            layoutEditorMessage.textContent =
                visibleItems.length + ' of ' +
                layoutComponents.length +
                ' dashboard components visible.';
        }
    }

    // MOVE COMPONENTS
    layoutEditorList.addEventListener('click', function(event) {
        const button = event.target.closest('[data-layout-move]');

        if (!button) return;

        const targetId = button.dataset.target;
        const direction = button.dataset.layoutMove;

        const currentIndex = layoutComponents.indexOf(targetId);

        if (currentIndex === -1) return;

        const newIndex = direction === 'up'
            ? currentIndex - 1
            : currentIndex + 1;

        if (newIndex < 0 || newIndex >= layoutComponents.length) {
            return;
        }

        const preview = document.querySelector('.preview-dashboard');
        const currentComponent = document.getElementById(targetId);

        const otherId = layoutComponents[newIndex];
        const otherComponent = document.getElementById(otherId);

        if (!preview || !currentComponent || !otherComponent) return;

        if (direction === 'up') {
            preview.insertBefore(currentComponent, otherComponent);
        } else {
            preview.insertBefore(otherComponent, currentComponent);
        }

        layoutComponents.splice(currentIndex, 1);
        layoutComponents.splice(newIndex, 0, targetId);

        layoutComponents.forEach(id => {
            const item = layoutEditorList.querySelector(
                '[data-layout-item="' + id + '"]'
            );

            if (item) {
                layoutEditorList.appendChild(item);
            }
        });

        layoutEditorMessage.textContent =
            'Dashboard layout updated successfully!';
    });

    // SHOW / HIDE COMPONENTS
    layoutEditorList.addEventListener('change', function(event) {
        if (event.target.matches('[data-layout-toggle]')) {
            updateLayoutEditor();
        }
    });

    // INITIALISE LAYOUT
    updateLayoutEditor();

    // ========================================
    // END DASHBOARD LAYOUT EDITOR
    // ========================================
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
        renderDatasetTable();
        refreshCustomKpiColumns();
        renderCustomKpis();
        renderChart(currentChartType);
        additionalChartsContainer.querySelectorAll('.additional-chart-card').forEach(renderAdditionalChart);
    }
// RENDER SELECTED DATASET AS A PREVIEW TABLE
function renderDatasetTable() {
    const dataset = getSelectedDataset();

    datasetPreviewHead.innerHTML = '';
    datasetPreviewBody.innerHTML = '';

    if (!dataset) {
        datasetPreviewCount.textContent = '0 rows';
        datasetPreviewMessage.textContent = 'Please select a dataset first.';
        return;
    }

    if (!dataset.fileAvailable || !dataset.headers || !dataset.rows) {
        datasetPreviewCount.textContent = '0 rows';
        datasetPreviewMessage.textContent =
            'Preview is unavailable for this file. Please select a readable CSV dataset.';
        return;
    }

    if (dataset.rows.length === 0) {
        datasetPreviewCount.textContent = '0 rows';
        datasetPreviewMessage.textContent = 'This dataset contains no records.';
        return;
    }

    // CREATE TABLE HEADER
    const headerRow = document.createElement('tr');

    dataset.headers.forEach(header => {
        const th = document.createElement('th');
        th.textContent = header;
        th.style.padding = '12px';
        th.style.background = '#f8edf2';
        th.style.color = '#705565';
        th.style.borderBottom = '1px solid #ead9e1';
        headerRow.appendChild(th);
    });

    datasetPreviewHead.appendChild(headerRow);

    // DISPLAY FIRST 10 ROWS
    const previewRows = dataset.rows.slice(0, 10);

    previewRows.forEach(row => {
        const tr = document.createElement('tr');

        dataset.headers.forEach((header, index) => {
            const td = document.createElement('td');
            const value = row[index];

            td.textContent =
                value === null || value === undefined || value === ''
                    ? '—'
                    : value;

            td.style.padding = '11px 12px';
            td.style.borderBottom = '1px solid #f0e5ea';
            td.style.color = '#705565';

            tr.appendChild(td);
        });

        datasetPreviewBody.appendChild(tr);
    });

    datasetPreviewCount.textContent = dataset.rows.length + ' rows';

    datasetPreviewMessage.textContent =
        'Showing ' + previewRows.length + ' of ' +
        dataset.rows.length + ' records.';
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

    
document.getElementById('continueBuilder').addEventListener('click', async function () {
    const button = this;
    const title = titleInput.value.trim();
    const description = descriptionInput.value.trim();
    const dataset = selectedDatasetId();

    const selectedKpis = Array.from(
        document.querySelectorAll('input[name="selectedKpis"]:checked')
    ).map(input => ({
        name: input.parentElement.querySelector('strong').textContent,
        value: input.value
    }));

    if (!title) {
        alert('Please enter a dashboard name.');
        titleInput.focus();
        return;
    }

    if (!dataset) {
        alert('Please upload and select a dataset first.');
        return;
    }

    const chosenOption = document.querySelector(
        'input[name="selectedDataset"]:checked'
    )?.closest('.dataset-option');

    if (chosenOption && chosenOption.dataset.format === 'excel') {
        alert('Please select a CSV dataset for now.');
        return;
    }

    if (selectedKpis.length === 0 && customKpis.length === 0) {
        alert('Please select at least one KPI card.');
        return;
    }

    const dashboardData = {
        title: title,
        description: description,
        dataset_id: dataset,
        category: categoryInput.value,

        config: {
            selected_kpis: selectedKpis,
            custom_kpis: customKpis,
            main_chart: {
                type: currentChartType
            }
        }
    };

    button.disabled = true;
    button.textContent = 'Saving Dashboard...';

    try {
        const response = await fetch('save_dashboard.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(dashboardData)
        });

        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Unable to save dashboard.');
        }

        alert('Dashboard saved successfully!');

        window.location.href = 'my_dashboards.php';

    } catch (error) {
        alert('Error: ' + error.message);
        button.disabled = false;
        button.innerHTML = 'Continue Building <span>→</span>';
    }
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
