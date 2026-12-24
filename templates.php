<?php
require_once 'config.php'; $user=require_login($pdo); $pageTitle='Templates';
$templates=[
 ['key'=>'sales_overview','name'=>'Sales Overview','category'=>'Sales','desc'=>'Monitor total sales, revenue, orders and monthly performance.','charts'=>'Line chart · KPI cards · Bar chart'],
 ['key'=>'product_performance','name'=>'Product Performance','category'=>'Sales','desc'=>'Discover best-selling products, product mix and category contribution.','charts'=>'Pie chart · Horizontal bars · Ranking'],
 ['key'=>'revenue_finance','name'=>'Revenue & Profit','category'=>'Finance','desc'=>'Review monthly revenue, expenses, profit and loss trends.','charts'=>'Area chart · Waterfall · KPI cards'],
 ['key'=>'executive_summary','name'=>'Executive Summary','category'=>'Business','desc'=>'A high-level view of business health and key performance indicators.','charts'=>'KPI cards · Donut chart · Trend line'],
 ['key'=>'customer_insights','name'=>'Customer Insights','category'=>'Business','desc'=>'Understand customer segments, order patterns and purchase behaviour.','charts'=>'Pie chart · Funnel · Column chart'],
 ['key'=>'operations_report','name'=>'Operations Report','category'=>'Operations','desc'=>'Track order status, fulfilment and operational performance.','charts'=>'Flow chart · Stacked bars · KPI cards']
];
require 'partials_header.php';
?>
<link rel="stylesheet" href="assets/dashboard.css">
<div class="vizzy-shell">
 <aside class="side-nav"><a class="side-brand" href="dashboard.php">VIZZY<span>.</span></a><div class="side-label">WORKSPACE</div><a class="side-link" href="dashboard.php"><span>⌂</span> Home</a><a class="side-link" href="my_dashboards.php"><span>▦</span> My Dashboards</a><a class="side-link active" href="templates.php"><span>▧</span> Templates</a><div class="side-label">ACCOUNT</div><a class="side-link" href="profile.php"><span>◎</span> My Profile</a><a class="side-link" href="notifications.php"><span>♧</span> Notifications</a><a class="side-link" href="logout.php"><span>↗</span> Logout</a></aside>
 <main class="dash-main">
  <div class="dash-topline"><div><span class="crumb">WORKSPACE / TEMPLATES</span><h1>Dashboard Templates</h1><p class="subheading">Choose a layout and turn your business data into clear insights.</p></div></div>
  <div class="template-intro"><div><span class="eyebrow">START WITH A SMARTER VIEW</span><h2>Find the right dashboard for your goals.</h2><p>Explore ready-made layouts for sales, products, finance and business performance. You can customise your dashboard after creating it.</p></div><div class="template-intro-icon">▤</div></div>
  <div class="template-toolbar"><a class="btn-outline" href="google_sheets.php">＋ Connect Google Sheets</a><div class="category-tabs" id="templateFilters"><button class="category-tab active" data-category="All">All templates</button><button class="category-tab" data-category="Sales">Sales</button><button class="category-tab" data-category="Finance">Finance</button><button class="category-tab" data-category="Business">Business</button><button class="category-tab" data-category="Operations">Operations</button></div><div class="search-wrap template-search"><span>⌕</span><input id="templateSearch" type="search" placeholder="Search templates..."></div></div>
  <div class="template-grid" id="templateGrid">
  <?php foreach($templates as $t): ?>
   <article class="template-card" data-category="<?= e($t['category']) ?>" data-name="<?= e(strtolower($t['name'].' '.$t['desc'])) ?>">
    <div class="template-preview preview-<?= e($t['key']) ?>">
      <div class="template-preview-top"><span>VIZZY ANALYTICS</span><i></i></div>
      <div class="template-mini-kpis"><b></b><b></b><b></b></div>
      <div class="template-chart-area"><div class="template-line-chart"><svg viewBox="0 0 220 75" role="img" aria-label="Decorative chart preview"><path d="M2 60 C25 52 28 30 52 40 S82 54 105 28 S142 40 163 17 S195 22 218 4" fill="none" stroke="#a52a60" stroke-width="3" stroke-linecap="round"/><path d="M2 60 C25 52 28 30 52 40 S82 54 105 28 S142 40 163 17 S195 22 218 4 L218 75 L2 75Z" fill="rgba(237,134,176,.16)"/></svg></div><div class="template-donut"></div></div>
      <span class="preview-type"><?= e($t['charts']) ?></span>
    </div>
    <div class="template-card-content"><div class="template-card-meta"><span class="template-category"><?= e($t['category']) ?></span><button type="button" class="preview-button" onclick="openTemplatePreview('<?= e($t['key']) ?>')">Preview</button></div><h3><?= e($t['name']) ?></h3><p><?= e($t['desc']) ?></p><a class="btn-primary template-use" href="template_setup.php?template=<?= e($t['key']) ?>">Use template <span>→</span></a></div>
   </article>
  <?php endforeach; ?>
  </div>
  <div class="empty-panel" id="noTemplates" hidden><strong>No templates found</strong><p>Try a different category or search term.</p></div>
 </main>
</div>
<div class="modal-backdrop" id="templateModal" hidden><div class="template-modal"><button class="modal-close" onclick="closeTemplatePreview()">×</button><span class="eyebrow">TEMPLATE PREVIEW</span><h2 id="modalTemplateTitle">Template</h2><p id="modalTemplateDesc"></p><div class="modal-preview"><div class="mock-kpis"><i></i><i></i><i></i></div><div class="mock-chart"><span></span><span></span><span></span><span></span><span></span><span></span><span></span></div><div class="mock-pie"></div></div><p class="modal-note">This preview illustrates the dashboard layout. Actual chart values will depend on the data connected to your dashboard.</p><button class="btn-primary" onclick="closeTemplatePreview()">Close preview</button></div></div>
<script>
const templateInfo = <?= json_encode(array_column($templates,null,'key'), JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>;
function openTemplatePreview(key){const t=templateInfo[key];if(!t)return;document.getElementById('modalTemplateTitle').textContent=t.name;document.getElementById('modalTemplateDesc').textContent=t.desc+' Included visualisations: '+t.charts+'.';document.getElementById('templateModal').hidden=false;}
function closeTemplatePreview(){document.getElementById('templateModal').hidden=true;}
document.getElementById('templateModal').addEventListener('click',e=>{if(e.target.id==='templateModal')closeTemplatePreview();});
</script>
<script src="assets/dashboard.js"></script>
<?php require 'partials_footer.php'; ?>
