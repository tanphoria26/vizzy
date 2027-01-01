<?php
require_once __DIR__ . '/config.php';

$user = require_login($pdo);
$csrf = csrf_token();

$googleConnected = $pdo->prepare(
    'SELECT id FROM google_tokens WHERE user_id = ?'
);
$googleConnected->execute([$user['id']]);
$hasGoogle = (bool)$googleConnected->fetchColumn();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">

<title>Vizzy — Business Analytics</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">

<link rel="stylesheet" href="assets/style.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
</head>

<body data-google-connected="<?= $hasGoogle ? '1' : '0' ?>">

<div class="vizzy-shell">

<!-- NAVIGATION BAR - KEKAL -->

<aside class="side-nav" aria-label="Main navigation">

<a class="side-brand" href="#home">
<img src="assets/vizzy-logo.webp" alt="Vizzy Business Analytics">
</a>

<div class="side-label">WORKSPACE</div>

<a class="side-link active" href="#home"><span>⌂</span> Overview</a>
<a class="side-link" href="#import"><span>＋</span> Import data</a>
<a class="side-link" href="#dashboardView"><span>▥</span> Analytics</a>

<div class="side-label">DISCOVER</div>

<a class="side-link" href="#features"><span>✦</span> Features</a>
<a class="side-link" href="#how"><span>ⓘ</span> How it works</a>

<div class="side-help">
<strong>Need a hand?</strong>
<p>Import a spreadsheet and let Vizzy turn your data into useful insights.</p>
<a href="#import">Start analysing →</a>
</div>

</aside>


<div class="app-main">

<main id="home" class="dash-main">

<?php if (($_GET['google'] ?? '') === 'connected'): ?>
<div class="message success" style="display:block;margin:16px auto;max-width:1100px">
Google Account connected. Paste a private Google Sheets URL to import it.
</div>
<?php endif; ?>


<section class="hero">

<div class="hero-copy">

<div class="eyebrow">
<span class="pulse"></span>
SPREADSHEET INTELLIGENCE, SIMPLIFIED
</div>

<h1>Turn raw data into<br><em>clear decisions.</em></h1>

<p class="hero-lead">
Connect a spreadsheet. SheetView analyses your data and builds an interactive business dashboard automatically.
</p>

<div class="hero-points">
<span>✓ No manual chart building</span>
<span>✓ Works with Excel, CSV & Google Sheets</span>
</div>

<a class="hero-link" href="#import">
Build your first dashboard <b>↓</b>
</a>

</div>

<div class="hero-visual">

<div class="float-tag tag-top">
<span class="tag-dot"></span> Analysis complete
</div>

<div class="mock-window">

<div class="mock-head">
<div class="mock-dots"><i></i><i></i><i></i></div>
<span>Business performance</span>
<span class="mock-live">● LIVE PREVIEW</span>
</div>

<div class="mock-kpis">
<div>
<small>TOTAL REVENUE</small>
<b>RM 48,290</b>
<em>↗ 12.8%</em>
</div>
<div>
<small>ORDERS</small>
<b>1,284</b>
<em>↗ 8.2%</em>
</div>
</div>

<div class="mock-chart">
<div class="mock-chart-title">
Revenue overview <small>Last 6 months</small>
</div>

<div class="bars">
<i style="height:36%"></i>
<i style="height:54%"></i>
<i style="height:43%"></i>
<i style="height:69%"></i>
<i style="height:61%"></i>
<i style="height:88%"></i>
<i style="height:76%"></i>
<i style="height:100%"></i>
</div>

<div class="bar-labels">
<span>Jan</span><span>Feb</span><span>Mar</span><span>Apr</span>
<span>May</span><span>Jun</span><span>Jul</span><span>Aug</span>
</div>
</div>

<div class="mock-bottom">
<div>
<small>TOP CATEGORY</small>
<b>Electronics</b>
<span class="mini-track"><i></i></span>
</div>
<div>
<small>DATA QUALITY</small>
<b>98.4%</b>
<span class="mini-track green"><i></i></span>
</div>
</div>

</div>

<div class="float-tag tag-bottom">✦ Smart insights generated</div>

</div>

</section>


<!-- IMPORT DATA -->

<section class="import-section" id="import">

<div class="section-kicker">01 / START WITH YOUR DATA</div>

<div class="section-heading">

<div>
<h2>One spreadsheet away<br>from your next insight.</h2>
<p>Choose a source and let SheetView do the heavy lifting.</p>
</div>

<div class="privacy-note">
<span>⌑</span>
<div>
<b>Your workspace</b>
<small>Data is processed by your local SheetView app.</small>
</div>
</div>

</div>


<div class="import-card">

<div class="source-tabs">

<button class="source-tab active" data-tab="file">
▤ &nbsp; Upload file
</button>

<button class="source-tab" data-tab="google">
◉ &nbsp; Google Sheets URL
</button>

<span class="source-hint">EXCEL · CSV · GOOGLE SHEETS</span>

</div>


<!-- EXCEL / CSV -->

<div id="filePane" class="source-pane">

<label class="dropzone" id="dropzone">

<input type="file" id="fileInput" accept=".xlsx,.xls,.csv">

<span class="upload-icon">↑</span>

<b>Drop your spreadsheet here</b>

<span>or <u>browse files</u> from your device</span>

<small>Supports .xlsx, .xls and .csv · Maximum 10 MB</small>

</label>

</div>


<!-- GOOGLE SHEETS -->

<div id="googlePane" class="source-pane hidden">

<div class="google-connect">

<div class="google-symbol">G</div>

<div>
<b>Import from Google Sheets</b>
<small>Import public or private spreadsheets using your Google account.</small>
</div>

</div>


<div class="url-row" style="margin-bottom:14px;align-items:center;gap:10px;flex-wrap:wrap">

<?php if ($hasGoogle): ?>

<span class="helper" style="margin:0;color:#16845b">
● Google Account connected
</span>

<a class="outline-btn" href="google_oauth.php?action=disconnect">
Disconnect
</a>

<?php else: ?>

<a class="outline-btn" href="google_oauth.php">
Connect Google Account ↗
</a>

<?php endif; ?>

</div>


<label class="field-label" for="sheetUrl">
Spreadsheet URL
</label>

<div class="url-row">

<input
id="sheetUrl"
type="url"
placeholder="https://docs.google.com/spreadsheets/d/..."
>

<button class="outline-btn" id="connectBtn" type="button">
Use this sheet ↗
</button>

</div>


<p class="helper">
For private sheets, connect your Google Account first. Public sheets can be imported using an Anyone with the link – Viewer sharing setting.
</p>


<!-- GOOGLE IMPORT FORM -->

<form method="post" action="google_sheets.php" id="googleImportForm">

<input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

<input type="hidden" name="sheet_url" id="googleSheetUrl">

<input type="hidden" name="source_type" id="googleSourceType" value="google_public">

<input type="hidden" name="data_type" id="googleDataType" value="sales_records">

<button type="submit" class="generate-btn">
Import Google Sheets data
</button>

</form>

</div>


<div class="import-bottom">

<label class="field-label" for="dashboardTitle">
Dashboard name
</label>

<input
class="title-input"
id="dashboardTitle"
value="Business overview"
maxlength="180"
>

<button class="generate-btn" id="generateHint" type="button">
✦ &nbsp; Generate dashboard
</button>

</div>

<div id="message" class="message" role="status"></div>

</div>


<div class="trust-row">
<span>Built for everyday business data</span>
<i></i>
<span>Automatic analysis</span>
<i></i>
<span>Interactive visualisations</span>
<i></i>
<span>Saved in your workspace</span>
</div>

</section>


<!-- DASHBOARD -->

<section id="dashboardView" class="dashboard-section hidden">

<div class="dash-top">

<div>
<div class="section-kicker">02 / YOUR GENERATED DASHBOARD</div>
<h2 id="dashTitle">Business overview</h2>
<p id="dashMeta" class="muted"></p>
</div>

<div class="dash-buttons">

<button class="outline-btn" id="refreshBtn">↻ Refresh data</button>
<button class="outline-btn" id="exportCsvBtn">↓ Export CSV</button>
<button class="solid-btn" id="saveConfigBtn">Save dashboard</button>

</div>

</div>

<div id="insights" class="insight-strip"></div>

<div class="filter-bar">

<div>
<b>Dashboard controls</b>
<small>Change how your data is grouped and displayed.</small>
</div>

<label>Metric <select id="metricSelect"></select></label>
<label>Group by <select id="categorySelect"></select></label>

<label>
Chart
<select id="chartTypeSelect">
<option value="bar">Bar</option>
<option value="line">Line</option>
<option value="pie">Pie</option>
<option value="doughnut">Doughnut</option>
</select>
</label>

<label>Filter <input id="categoryFilter" placeholder="Type to filter…"></label>

</div>

<div class="kpi-grid" id="kpis"></div>

<div class="chart-grid">

<article class="dash-card chart-wide">

<div class="card-heading">
<div>
<h3 id="mainChartTitle">Performance overview</h3>
<p>Aggregated values from your selected fields</p>
</div>
<span class="chart-badge">AUTO CHART</span>
</div>

<div class="chart-area">
<canvas id="mainChart"></canvas>
</div>

</article>


<article class="dash-card">

<div class="card-heading">
<div>
<h3 id="shareChartTitle">Category distribution</h3>
<p>Number of records by category</p>
</div>
</div>

<div class="chart-area">
<canvas id="shareChart"></canvas>
</div>

</article>

</div>


<article class="dash-card data-card">

<div class="table-heading">

<div>
<h3>Explore your data</h3>
<p id="tableMeta">Imported rows</p>
</div>

<input type="search" id="tableSearch" placeholder="Search all columns…">

</div>

<div class="table-wrap">

<table>
<thead id="tableHead"></thead>
<tbody id="tableBody"></tbody>
</table>

</div>

<div class="table-foot" id="tableFoot"></div>

</article>

</section>


<!-- FEATURES -->

<section class="features-section" id="features">

<div class="section-kicker">03 / BUILT TO DO MORE</div>

<h2>More than charts.<br><em>A smarter way to work with data.</em></h2>

<div class="feature-grid">

<article>
<span>◫</span>
<h3>Automatic data detection</h3>
<p>Identify numeric, text and date columns to help build a useful dashboard from the data you already have.</p>
</article>

<article>
<span>✦</span>
<h3>Smart insights</h3>
<p>Highlight totals, averages, top categories and data-quality issues without manually checking every row.</p>
</article>

<article>
<span>⌁</span>
<h3>Interactive exploration</h3>
<p>Switch metrics, change chart types, filter categories and search records in one workspace.</p>
</article>

<article>
<span>◉</span>
<h3>Google Sheets ready</h3>
<p>Import public and private Google Sheets into your VIZZY workspace.</p>
</article>

<article>
<span>▣</span>
<h3>Save and revisit</h3>
<p>Keep dashboard data and settings in your local MySQL database so you can reopen your work.</p>
</article>

<article>
<span>⇩</span>
<h3>Export your data</h3>
<p>Download the processed dataset as CSV for reporting or further analysis.</p>
</article>

</div>

</section>


<!-- HOW IT WORKS -->

<section class="how-section" id="how">

<div class="section-kicker">04 / HOW IT WORKS</div>

<h2>From spreadsheet to insight<br>in three simple steps.</h2>

<div class="steps">

<div>
<b>01</b>
<h3>Connect</h3>
<p>Upload Excel or CSV, or paste a Google Sheets URL.</p>
</div>

<div>
<b>02</b>
<h3>Analyse</h3>
<p>VIZZY detects fields, checks data quality and calculates useful metrics.</p>
</div>

<div>
<b>03</b>
<h3>Explore</h3>
<p>View charts, filter records, save your dashboard and export data.</p>
</div>

</div>

</section>

</main>


<footer class="app-footer">

<a class="brand footer-brand" href="#home">
<span class="brand-mark">S</span>
<span>SheetView<small>SMART SPREADSHEET ANALYTICS</small></span>
</a>

<span>Turn data into decisions.</span>

<span>© 2026 SheetView · Local development edition</span>

</footer>

</div>
</div>


<script>
window.SHEETVIEW_CSRF = <?= json_encode($csrf) ?>;

/* LINK GOOGLE SHEETS IMPORT */

document.addEventListener('DOMContentLoaded', function () {

    const sheetUrl = document.getElementById('sheetUrl');
    const googleSheetUrl = document.getElementById('googleSheetUrl');
    const googleSourceType = document.getElementById('googleSourceType');
    const googleForm = document.getElementById('googleImportForm');
    const connectBtn = document.getElementById('connectBtn');

    if (connectBtn && googleForm) {

        connectBtn.addEventListener('click', function () {

            const url = sheetUrl.value.trim();

            if (!url) {
                alert('Please enter your Google Sheets URL.');
                return;
            }

            if (!url.includes('docs.google.com/spreadsheets/d/')) {
                alert('Please enter a valid Google Sheets URL.');
                return;
            }

            googleSheetUrl.value = url;

            googleSourceType.value =
                document.body.dataset.googleConnected === '1'
                ? 'google_oauth'
                : 'google_public';

            googleForm.requestSubmit();

        });

    }

});
</script>

<script src="assets/app.js"></script>

</body>
</html>