<?php
require_once __DIR__.'/config/app.php';
$csrf = csrf_token();
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Vizzy — Business Analytics</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
</head>
<body data-google-connected="<?= !empty($_SESSION['sheetview_google_token']) ? '1' : '0' ?>">
<div class="vizzy-shell">
<aside class="analytics-sidebar" aria-label="Main navigation">
  <a class="analytics-brand" href="dashboard.php" aria-label="Vizzy home"><img src="vizzy-logo.jpeg" alt="VIZZY"></a>
  <div class="theme-switch-container">
    <span id="themeText">Light Mode</span>

    <label class="theme-switch" for="themeToggle">
        <input type="checkbox" id="themeToggle">
        <span class="theme-slider"></span>
    </label>
</div>
  <div class="analytics-nav-label">WORKSPACE</div>
  <a class="analytics-nav-link" href="dashboard.php"><span class="analytics-nav-icon">⌂</span>Home</a>
  <a class="analytics-nav-link" href="my_dashboards.php"><span class="analytics-nav-icon">▦</span>My Dashboard</a>
  <a class="analytics-nav-link" href="data_upload.php"><span class="analytics-nav-icon">⇧</span>Upload Dataset</a>
  <a class="analytics-nav-link" href="data_preparation.php"><span class="analytics-nav-icon">⚙</span>Data Preparation</a>
  <a class="analytics-nav-link" href="create_dashboard.php"><span class="analytics-nav-icon">✎</span>Create Dashboard</a>
  <a class="analytics-nav-link" href="analytics.php"><span class="analytics-nav-icon">▥</span>Analytics</a>
  <a class="analytics-nav-link active" href="sheetview.php"><span class="analytics-nav-icon">▦</span>Google Sheets</a>
  <div class="analytics-nav-label analytics-account-label">ACCOUNT</div>
  <a class="analytics-nav-link" href="profile.php"><span class="analytics-nav-icon">◎</span>My Profile</a>
  <a class="analytics-nav-link" href="notifications.php"><span class="analytics-nav-icon">♧</span>Notifications</a>
  <a class="analytics-nav-link" href="logout.php"><span class="analytics-nav-icon">↗</span>Logout</a>
  <div class="analytics-sidebar-help"><strong>Need a hand?</strong><p>Build clear insights from your business data.</p><a href="templates.php">Explore templates →</a></div>
</aside>
<div class="app-main">
<main id="home" class="dash-main">
  <?php if (($_GET['google'] ?? '') === 'connected'): ?><div class="message success" style="display:block;margin:16px auto;max-width:1100px">Google Account connected. Paste a private Google Sheets URL to import it.</div><?php elseif (($_GET['google'] ?? '') === 'denied'): ?><div class="message error" style="display:block;margin:16px auto;max-width:1100px">Google connection was cancelled.</div><?php elseif (($_GET['google'] ?? '') === 'disconnected'): ?><div class="message" style="display:block;margin:16px auto;max-width:1100px">Google Account disconnected.</div><?php endif; ?>
  <section class="hero">
    <div class="hero-copy">
      <div class="eyebrow"><span class="pulse"></span> SPREADSHEET INTELLIGENCE, SIMPLIFIED</div>
      <h1>Turn raw data into<br><em>clear decisions.</em></h1>
      <p class="hero-lead">Connect a spreadsheet. SheetView analyses your data and builds an interactive business dashboard automatically.</p>
      <div class="hero-points"><span>✓ No manual chart building</span><span>✓ Works with Excel, CSV & Google Sheets</span></div>
      <a class="hero-link" href="#import">Build your first dashboard <b>↓</b></a>
    </div>
    <div class="hero-visual" aria-label="Illustration of an analytics dashboard">
      <div class="float-tag tag-top"><span class="tag-dot"></span> Analysis complete</div>
      <div class="mock-window">
        <div class="mock-head"><div class="mock-dots"><i></i><i></i><i></i></div><span>Business performance</span><span class="mock-live">● LIVE PREVIEW</span></div>
        <div class="mock-kpis"><div><small>TOTAL REVENUE</small><b>RM 48,290</b><em>↗ 12.8%</em></div><div><small>ORDERS</small><b>1,284</b><em>↗ 8.2%</em></div></div>
        <div class="mock-chart"><div class="mock-chart-title">Revenue overview <small>Last 6 months</small></div><div class="bars"><i style="height:36%"></i><i style="height:54%"></i><i style="height:43%"></i><i style="height:69%"></i><i style="height:61%"></i><i style="height:88%"></i><i style="height:76%"></i><i style="height:100%"></i></div><div class="bar-labels"><span>Jan</span><span>Feb</span><span>Mar</span><span>Apr</span><span>May</span><span>Jun</span><span>Jul</span><span>Aug</span></div></div>
        <div class="mock-bottom"><div><small>TOP CATEGORY</small><b>Electronics</b><span class="mini-track"><i></i></span></div><div><small>DATA QUALITY</small><b>98.4%</b><span class="mini-track green"><i></i></span></div></div>
      </div>
      <div class="float-tag tag-bottom">✦ Smart insights generated</div>
    </div>
  </section>

  <section class="import-section" id="import">
    <div class="section-kicker">01 / START WITH YOUR DATA</div>
    <div class="section-heading"><div><h2>One spreadsheet away<br>from your next insight.</h2><p>Choose a source and let SheetView do the heavy lifting.</p></div><div class="privacy-note"><span>⌑</span><div><b>Your workspace</b><small>Data is processed by your local SheetView app.</small></div></div></div>
    <div class="import-card">
      <div class="source-tabs"><button class="source-tab active" data-tab="file">▤ &nbsp; Upload file</button><button class="source-tab" data-tab="google">◉ &nbsp; Google Sheets URL</button><span class="source-hint">EXCEL · CSV · GOOGLE SHEETS</span></div>
      <div id="filePane" class="source-pane">
        <label class="dropzone" id="dropzone"><input type="file" id="fileInput" accept=".xlsx,.xls,.csv"><span class="upload-icon">↑</span><b>Drop your spreadsheet here</b><span>or <u>browse files</u> from your device</span><small>Supports .xlsx, .xls and .csv · Maximum 10 MB</small></label>
      </div>
      <div id="googlePane" class="source-pane hidden">
        <div class="google-connect"><div class="google-symbol">G</div><div><b>Import from Google Sheets</b><small>Connect your Google Account to import private spreadsheets, or use a public sheet URL.</small></div></div>
        <div class="url-row" style="margin-bottom:14px;align-items:center;gap:10px;flex-wrap:wrap">
          <?php if (!empty($_SESSION['sheetview_google_token'])): ?>
            <span class="helper" style="margin:0;color:#16845b">● Google Account connected</span>
            <form method="post" action="google/disconnect.php" style="margin:0"><input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>"><button class="outline-btn" type="submit">Disconnect</button></form>
          <?php else: ?>
            <a class="outline-btn" href="google/connect.php">Connect Google Account ↗</a>
          <?php endif; ?>
        </div>
        <label class="field-label" for="sheetUrl">Spreadsheet URL</label><div class="url-row"><input id="sheetUrl" type="url" placeholder="https://docs.google.com/spreadsheets/d/..."><button class="outline-btn" id="connectBtn">Use this sheet ↗</button></div>
        <p class="helper">For private sheets, connect your Google Account first, then paste its spreadsheet URL below. Public URL import remains available without signing in.</p>
      </div>
      <div class="import-bottom"><label class="field-label" for="dashboardTitle">Dashboard name</label><input class="title-input" id="dashboardTitle" value="Business overview" maxlength="180"><button class="generate-btn" id="generateHint" type="button">✦ &nbsp; Generate dashboard</button></div>
      <div id="message" class="message" role="status"></div>
    </div>
    <div class="trust-row"><span>Built for everyday business data</span><i></i><span>Automatic analysis</span><i></i><span>Interactive visualisations</span><i></i><span>Saved in your workspace</span></div>
  </section>

  <section id="dashboardView" class="dashboard-section hidden">
    <div class="dash-top"><div><div class="section-kicker">02 / YOUR GENERATED DASHBOARD</div><h2 id="dashTitle">Business overview</h2><p id="dashMeta" class="muted"></p></div><div class="dash-buttons"><button class="outline-btn" id="refreshBtn">↻ Refresh data</button><button class="outline-btn" id="exportCsvBtn">↓ Export CSV</button><button class="solid-btn" id="saveConfigBtn">Save dashboard</button></div></div>
    <div id="insights" class="insight-strip"></div>
    <div class="filter-bar"><div><b>Dashboard controls</b><small>Change how your data is grouped and displayed.</small></div><label>Metric <select id="metricSelect"></select></label><label>Group by <select id="categorySelect"></select></label><label>Chart <select id="chartTypeSelect"><option value="bar">Bar</option><option value="line">Line</option></select></label><label>Filter <input id="categoryFilter" placeholder="Type to filter…" /></label></div>
    <div class="kpi-grid" id="kpis"></div>
    <div class="chart-grid"><article class="dash-card chart-wide"><div class="card-heading"><div><h3 id="mainChartTitle">Performance overview</h3><p>Aggregated values from your selected fields</p></div><span class="chart-badge">AUTO CHART</span></div><div class="chart-area"><canvas id="mainChart"></canvas></div></article><article class="dash-card"><div class="card-heading"><div><h3 id="shareChartTitle">Category distribution</h3><p>Number of records by category</p></div></div><div class="chart-area"><canvas id="shareChart"></canvas></div></article></div>
    <article class="dash-card data-card"><div class="table-heading"><div><h3>Explore your data</h3><p id="tableMeta">Imported rows</p></div><input type="search" id="tableSearch" placeholder="Search all columns…"></div><div class="table-wrap"><table><thead id="tableHead"></thead><tbody id="tableBody"></tbody></table></div><div class="table-foot" id="tableFoot"></div></article>
  </section>

  <section class="features-section" id="features"><div class="section-kicker">03 / BUILT TO DO MORE</div><h2>More than charts.<br><em>A smarter way to work with data.</em></h2><div class="feature-grid">
    <article><span>◫</span><h3>Automatic data detection</h3><p>Identify numeric, text and date columns to help build a useful dashboard from the data you already have.</p></article>
    <article><span>✦</span><h3>Smart insights</h3><p>Highlight totals, averages, top categories and data-quality issues without manually checking every row.</p></article>
    <article><span>⌁</span><h3>Interactive exploration</h3><p>Switch metrics, change chart types, filter categories and search records in one workspace.</p></article>
    <article><span>◉</span><h3>Google Sheets ready</h3><p>Import shareable Google Sheets URLs now, with an OAuth connection path for private spreadsheets.</p></article>
    <article><span>▣</span><h3>Save and revisit</h3><p>Keep dashboard data and settings in your local MySQL database so you can reopen your work.</p></article>
    <article><span>⇩</span><h3>Export your data</h3><p>Download the processed dataset as CSV for reporting or further analysis.</p></article>
  </div></section>
  <section class="how-section" id="how"><div class="section-kicker">04 / HOW IT WORKS</div><h2>From spreadsheet to insight<br>in three simple steps.</h2><div class="steps"><div><b>01</b><h3>Connect</h3><p>Upload Excel or CSV, or paste a Google Sheets URL.</p></div><div><b>02</b><h3>Analyse</h3><p>SheetView detects fields, checks data quality and calculates useful metrics.</p></div><div><b>03</b><h3>Explore</h3><p>View charts, filter records, save your dashboard and export data.</p></div></div></section>
</main>
<footer class="app-footer"><a class="brand footer-brand" href="#home"><span class="brand-mark">S</span><span>SheetView<small>SMART SPREADSHEET ANALYTICS</small></span></a><span>Turn data into decisions.</span><span>© 2026 SheetView · Local development edition</span></footer>
</div>
</div>
<script>window.SHEETVIEW_CSRF = <?= json_encode($csrf) ?>;</script>
<script src="assets/app.js">

<script src="assets/app.js"></script>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const themeToggle = document.getElementById("themeToggle");
    const themeText = document.getElementById("themeText");

    if (!themeToggle) return;

    function applyTheme(theme) {
        document.documentElement.setAttribute("data-theme", theme);
        document.body.setAttribute("data-theme", theme);

        themeToggle.checked = theme === "dark";

        if (themeText) {
            themeText.textContent = theme === "dark"
                ? "Dark Mode"
                : "Light Mode";
        }
    }

    const savedTheme = localStorage.getItem("vizzy-theme") || "light";

    applyTheme(savedTheme);

    themeToggle.addEventListener("change", function () {
        const selectedTheme = this.checked ? "dark" : "light";

        localStorage.setItem("vizzy-theme", selectedTheme);
        applyTheme(selectedTheme);
    });
});
</script>

/* =====================================
   SHEETVIEW DARK MODE
===================================== */

body[data-theme="dark"] {
    background: #151219 !important;
    color: #f5edf3 !important;
}

body[data-theme="dark"] .vizzy-shell,
body[data-theme="dark"] .app-main,
body[data-theme="dark"] .dash-main {
    background: #151219 !important;
    color: #f5edf3 !important;
}

body[data-theme="dark"] .analytics-sidebar {
    background: #211a23 !important;
    border-color: #3b303d !important;
}

body[data-theme="dark"] .analytics-nav-link {
    color: #d8cbd7 !important;
}

body[data-theme="dark"] .analytics-nav-link:hover,
body[data-theme="dark"] .analytics-nav-link.active {
    background: #493044 !important;
    color: #ffffff !important;
}

body[data-theme="dark"] .hero,
body[data-theme="dark"] .import-section,
body[data-theme="dark"] .dashboard-section,
body[data-theme="dark"] .features-section,
body[data-theme="dark"] .how-section {
    background: transparent !important;
    color: #f5edf3 !important;
}

body[data-theme="dark"] .import-card,
body[data-theme="dark"] .dash-card,
body[data-theme="dark"] .feature-grid article,
body[data-theme="dark"] .steps > div,
body[data-theme="dark"] .filter-bar,
body[data-theme="dark"] .privacy-note,
body[data-theme="dark"] .mock-window {
    background: #241e28 !important;
    color: #f5edf3 !important;
    border-color: #443747 !important;
}

body[data-theme="dark"] h1,
body[data-theme="dark"] h2,
body[data-theme="dark"] h3,
body[data-theme="dark"] p,
body[data-theme="dark"] label,
body[data-theme="dark"] small,
body[data-theme="dark"] .muted {
    color: #e9dfe9 !important;
}

body[data-theme="dark"] input,
body[data-theme="dark"] select,
body[data-theme="dark"] textarea {
    background: #302735 !important;
    color: #ffffff !important;
    border-color: #57475b !important;
}

body[data-theme="dark"] input::placeholder {
    color: #b7a9b8 !important;
}

body[data-theme="dark"] .dropzone {
    background: #302735 !important;
    color: #f5edf3 !important;
    border-color: #75566e !important;
}

body[data-theme="dark"] .source-tabs {
    border-color: #443747 !important;
}

body[data-theme="dark"] .source-tab {
    color: #e9dfe9 !important;
}

body[data-theme="dark"] .source-tab.active {
    background: #493044 !important;
    color: #ffffff !important;
}

body[data-theme="dark"] .app-footer {
    background: #211a23 !important;
    color: #d8cbd7 !important;
    border-color: #443747 !important;
}

body[data-theme="dark"] table {
    color: #f5edf3 !important;
}

body[data-theme="dark"] th {
    background: #302735 !important;
    color: #ffffff !important;
}

body[data-theme="dark"] td {
    border-color: #443747 !important;
}

body[data-theme="dark"] .table-wrap {
    border-color: #443747 !important;
}

body[data-theme="dark"] .table-foot {
    color: #d8cbd7 !important;
}

</body>
</html>

