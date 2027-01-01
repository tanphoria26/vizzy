
/* ==========================================
   VIZZY - COMBINED APPLICATION
   Dashboard Management + Spreadsheet Analytics
========================================== */

const $ = id => document.getElementById(id);
const csrf = window.SHEETVIEW_CSRF;

const STORAGE_KEY = "insighthub_dashboards_v1";

let dashboards = loadDashboards();
let datasets = [];
let selectedRenameId = null;
let selectedTemplate = null;
let activeCategory = "All";
let favouritesOnly = false;

let current = null;
let mainChart = null;
let shareChart = null;
let metricField = "";
let categoryField = "";
let chartStyle = "bar";

const colors = [
  "#8068ec", "#42b995", "#f2a65a",
  "#5b9ce5", "#df79a7", "#8e9bad",
  "#b5a0f5", "#e0bd59"
];


/* ==========================================
   1. STARTER DASHBOARDS
========================================== */

const starterDashboards = [
  {
    id: 101,
    name: "Monthly Sales Overview",
    category: "Sales",
    updated: "2026-12-12",
    favourite: true,
    created: Date.now() - 86400000 * 2,
    description: "Monitor revenue, sales performance and monthly targets."
  },
  {
    id: 102,
    name: "Healthcare Performance",
    category: "Healthcare",
    updated: "2026-12-10",
    favourite: false,
    created: Date.now() - 86400000 * 4,
    description: "Track patient visits and service performance."
  },
  {
    id: 103,
    name: "Student Analytics",
    category: "Education",
    updated: "2026-12-08",
    favourite: true,
    created: Date.now() - 86400000 * 6,
    description: "Explore student enrolment and academic trends."
  },
  {
    id: 104,
    name: "Business Finance Tracker",
    category: "Finance",
    updated: "2026-12-05",
    favourite: false,
    created: Date.now() - 86400000 * 9,
    description: "Review expenses, income and financial summaries."
  }
];


/* ==========================================
   2. TEMPLATES
========================================== */

const templates = [
  {
    id: "sales",
    name: "Sales Performance",
    category: "Sales",
    description: "Track revenue, orders, growth and sales targets."
  },
  {
    id: "health",
    name: "Healthcare Overview",
    category: "Healthcare",
    description: "Monitor patient activity, appointments and service metrics."
  },
  {
    id: "education",
    name: "Education Analytics",
    category: "Education",
    description: "Understand enrolment, attendance and academic performance."
  },
  {
    id: "finance",
    name: "Finance Summary",
    category: "Finance",
    description: "Review income, expenses, budgets and financial trends."
  },
  {
    id: "business",
    name: "Business Overview",
    category: "Business",
    description: "A flexible overview for key business performance indicators."
  },
  {
    id: "marketing",
    name: "Marketing Insights",
    category: "Business",
    description: "Explore campaign results and conversions."
  }
];


/* ==========================================
   3. HELPERS
========================================== */

function esc(value) {
  return String(value ?? "").replace(/[&<>"']/g, c => ({
    "&": "&amp;",
    "<": "&lt;",
    ">": "&gt;",
    '"': "&quot;",
    "'": "&#39;"
  })[c]);
}

function fmt(value) {
  return new Intl.NumberFormat("en-MY", {
    maximumFractionDigits: 2
  }).format(value);
}

function parseNum(value) {
  if (value === null || value === undefined ||
      String(value).trim() === "") return null;

  const number = Number(
    String(value).trim()
      .replace(/,/g, "")
      .replace(/^\$/, "")
      .replace(/^RM\s*/i, "")
      .replace(/%$/, "")
  );

  return Number.isFinite(number) ? number : null;
}

function toast(message) {
  if ($("toastMessage") && $("appToast") &&
      window.bootstrap) {
    $("toastMessage").textContent = message;
    bootstrap.Toast.getOrCreateInstance(
      $("appToast")
    ).show();
  } else {
    console.log(message);
  }
}

function notice(message, type = "success") {
  if (!$("message")) return;

  $("message").textContent = message;
  $("message").className = "message " + type;
}

async function request(url, options = {}) {
  const response = await fetch(url, options);

  const result = await response.json().catch(() => ({
    error: "Invalid server response."
  }));

  if (!response.ok) {
    throw new Error(result.error || "Request failed.");
  }

  return result;
}


/* ==========================================
   4. LOCAL STORAGE
========================================== */

function loadDashboards() {
  try {
    const saved = JSON.parse(
      localStorage.getItem(STORAGE_KEY)
    );

    return Array.isArray(saved)
      ? saved
      : [...starterDashboards];

  } catch {
    return [...starterDashboards];
  }
}

function saveDashboards() {
  localStorage.setItem(
    STORAGE_KEY,
    JSON.stringify(dashboards)
  );

  renderAll();
}


/* ==========================================
   5. NAVIGATION
========================================== */

function navigate(page) {
  document.querySelectorAll(".page-section")
    .forEach(section => section.classList.remove("active"));

  const target = $("page-" + page);

  if (target) {
    target.classList.add("active");
  }

  document.querySelectorAll(".side-nav .nav-link")
    .forEach(link => {
      link.classList.toggle(
        "active",
        link.dataset.page === page
      );
    });

  if ($("currentPageName")) {
    $("currentPageName").textContent = {
      home: "Home",
      dashboards: "My Dashboards",
      templates: "Templates",
      import: "Import Data",
      analytics: "Analytics"
    }[page] || "Home";
  }

  if ($("sidebar")) {
    $("sidebar").classList.remove("open");
  }

  if (page === "home") renderHome();
  if (page === "dashboards") renderDashboards();
  if (page === "templates") renderTemplates();

  if (page === "import" && $("import")) {
    $("import").scrollIntoView({ behavior: "smooth" });
  }

  if (page === "analytics" && $("dashboardView")) {
    $("dashboardView").classList.remove("hidden");
    $("dashboardView").scrollIntoView({ behavior: "smooth" });
  }

  if (["home", "dashboards", "templates"].includes(page)) {
    history.replaceState(null, "", "#" + page);
  }
}

document.addEventListener("click", event => {
  const link = event.target.closest("[data-page]");

  if (!link) return;

  event.preventDefault();
  navigate(link.dataset.page);
});

if ($("menuToggle")) {
  $("menuToggle").addEventListener("click", () => {
    $("sidebar")?.classList.toggle("open");
  });
}

if ($("todayLabel")) {
  $("todayLabel").textContent =
    new Date().toLocaleDateString("en-MY", {
      day: "numeric",
      month: "short",
      year: "numeric"
    });
}


/* ==========================================
   6. DASHBOARD CARDS
========================================== */

function thumb() {
  return `
    <div class="dash-thumb">
      <div class="mini-window">
        <div class="mini-lines">
          <span></span><span></span><span></span>
        </div>
        <div class="mini-chart">
          <span></span><span></span><span></span>
          <span></span><span></span>
        </div>
      </div>
    </div>
  `;
}

function dashboardCard(d) {
  return `
    <div class="col-12 col-md-6 col-xl-4">
      <article class="dashboard-card">

        ${thumb()}

        <div class="card-meta">
          <span class="category-label">${esc(d.category)}</span>

          <button class="star-button ${d.favourite ? "active" : ""}"
            data-action="star" data-id="${d.id}">
            <i class="bi bi-star${d.favourite ? "-fill" : ""}"></i>
          </button>
        </div>

        <h3 class="dash-title">${esc(d.name)}</h3>

        <p class="dash-sub">
          ${esc(d.description || "Dashboard workspace")}
        </p>

        <div class="card-bottom">
          <span class="updated">
            Updated ${esc(d.updated || "Recently")}
          </span>

          <div class="card-actions">
            <button data-action="rename" data-id="${d.id}">
              <i class="bi bi-pencil"></i>
            </button>

            <button data-action="duplicate" data-id="${d.id}">
              <i class="bi bi-copy"></i>
            </button>

            <button data-action="delete" data-id="${d.id}">
              <i class="bi bi-trash3"></i>
            </button>
          </div>
        </div>

      </article>
    </div>
  `;
}


/* ==========================================
   7. MY DASHBOARDS
========================================== */

function renderDashboards() {
  if (!$("dashboardGrid")) return;

  const query = ($("dashboardSearch")?.value || "")
    .trim().toLowerCase();

  const sort = $("sortDashboards")?.value || "newest";

  let list = dashboards.filter(d =>
    d.name.toLowerCase().includes(query) &&
    (!favouritesOnly || d.favourite)
  );

  list.sort((a, b) => {
    if (sort === "oldest") return a.created - b.created;
    if (sort === "az") return a.name.localeCompare(b.name);
    if (sort === "za") return b.name.localeCompare(a.name);
    return b.created - a.created;
  });

  $("dashboardGrid").innerHTML =
    list.map(dashboardCard).join("");

  if ($("dashboardResultCount")) {
    $("dashboardResultCount").textContent =
      `${list.length} dashboards`;
  }

  $("dashboardEmpty")?.classList.toggle(
    "d-none", list.length !== 0
  );

  if ($("favouriteFilter")) {
    $("favouriteFilter").classList.toggle(
      "active", favouritesOnly
    );
  }
}

if ($("dashboardSearch")) {
  $("dashboardSearch").addEventListener(
    "input", renderDashboards
  );
}

if ($("sortDashboards")) {
  $("sortDashboards").addEventListener(
    "change", renderDashboards
  );
}

if ($("favouriteFilter")) {
  $("favouriteFilter").addEventListener("click", () => {
    favouritesOnly = !favouritesOnly;
    renderDashboards();
  });
}


/* ==========================================
   8. DASHBOARD CRUD
========================================== */

if ($("dashboardGrid")) {
  $("dashboardGrid").addEventListener("click", event => {
    const button = event.target.closest("[data-action]");
    if (!button) return;

    const id = Number(button.dataset.id);
    const dashboard = dashboards.find(d => d.id === id);
    if (!dashboard) return;

    const action = button.dataset.action;

    if (action === "star") {
      dashboard.favourite = !dashboard.favourite;
      saveDashboards();
      toast("Favourite updated.");
    }

    if (action === "rename") {
      selectedRenameId = id;

      if ($("renameInput")) {
        $("renameInput").value = dashboard.name;
        $("renameInput").classList.remove("is-invalid");
      }

      if ($("renameModal") && window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(
          $("renameModal")
        ).show();
      }
    }

    if (action === "duplicate") {
      dashboards.unshift({
        ...dashboard,
        id: Date.now(),
        name: dashboard.name + " (Copy)",
        favourite: false,
        created: Date.now(),
        updated: "Just now"
      });

      saveDashboards();
      toast("Dashboard duplicated.");
    }

    if (action === "delete") {
      if (confirm(`Delete "${dashboard.name}"?`)) {
        dashboards = dashboards.filter(d => d.id !== id);
        saveDashboards();
        toast("Dashboard deleted.");
      }
    }
  });
}

if ($("saveRename")) {
  $("saveRename").addEventListener("click", () => {
    const input = $("renameInput");
    const name = input.value.trim();

    if (!name) {
      input.classList.add("is-invalid");
      if ($("renameError")) {
        $("renameError").textContent =
          "Dashboard name cannot be empty.";
      }
      return;
    }

    if (dashboards.some(d =>
      d.id !== selectedRenameId &&
      d.name.toLowerCase() === name.toLowerCase()
    )) {
      input.classList.add("is-invalid");
      if ($("renameError")) {
        $("renameError").textContent =
          "Dashboard name already exists.";
      }
      return;
    }

    const dashboard = dashboards.find(
      d => d.id === selectedRenameId
    );

    if (dashboard) {
      dashboard.name = name;
      dashboard.updated = "Just now";
      saveDashboards();
      toast("Dashboard renamed.");
    }

    if ($("renameModal")) {
      bootstrap.Modal.getInstance(
        $("renameModal")
      )?.hide();
    }
  });
}


/* ==========================================
   9. TEMPLATE GALLERY
========================================== */

function templateArt() {
  return `
    <div class="template-preview-art">
      <div class="preview-grid">
        <div class="preview-tile">
          <b></b>
          <div class="preview-bars">
            <span></span><span></span><span></span><span></span>
          </div>
        </div>
        <div class="preview-tile">
          <b></b>
          <div class="preview-bars">
            <span style="height:60%"></span>
            <span style="height:90%"></span>
            <span style="height:45%"></span>
            <span style="height:75%"></span>
          </div>
        </div>
      </div>
    </div>
  `;
}

function renderTemplates() {
  if (!$("templateGrid")) return;

  const list = templates.filter(t =>
    activeCategory === "All" ||
    t.category === activeCategory
  );

  if ($("templateCount")) {
    $("templateCount").textContent =
      `${list.length} templates`;
  }

  $("templateGrid").innerHTML = list.map(t => `
    <div class="col-12 col-md-6 col-xl-4">
      <article class="template-card">

        ${templateArt()}

        <div class="card-meta">
          <span class="category-label">${esc(t.category)}</span>
        </div>

        <h3>${esc(t.name)}</h3>
        <p>${esc(t.description)}</p>

        <div class="template-card-footer">
          <button class="btn btn-outline-secondary"
            data-template-preview="${t.id}">
            Preview
          </button>

          <button class="btn btn-primary-custom"
            data-template-use="${t.id}">
            Use template
          </button>
        </div>

      </article>
    </div>
  `).join("");
}

if ($("categoryFilters")) {
  $("categoryFilters").addEventListener("click", event => {
    const button = event.target.closest("[data-category]");
    if (!button) return;

    activeCategory = button.dataset.category;

    document.querySelectorAll(".category-pill")
      .forEach(x => x.classList.toggle("active", x === button));

    renderTemplates();
  });
}

if ($("templateGrid")) {
  $("templateGrid").addEventListener("click", event => {
    const preview = event.target.closest("[data-template-preview]");
    const use = event.target.closest("[data-template-use]");

    if (preview) openPreview(preview.dataset.templatePreview);
    if (use) useTemplate(use.dataset.templateUse);
  });
}

function openPreview(id) {
  selectedTemplate = templates.find(t => t.id === id);
  if (!selectedTemplate) return;

  if ($("previewTitle")) {
    $("previewTitle").textContent = selectedTemplate.name;
  }

  if ($("previewDescription")) {
    $("previewDescription").textContent =
      selectedTemplate.description;
  }

  if ($("previewCanvas")) {
    $("previewCanvas").innerHTML = templateArt();
  }

  if ($("previewModal")) {
    bootstrap.Modal.getOrCreateInstance(
      $("previewModal")
    ).show();
  }
}

function useTemplate(id) {
  const template = templates.find(t => t.id === id);
  if (!template) return;

  const name = prompt(
    "Enter a name for your new dashboard:",
    template.name + " Dashboard"
  );

  if (name === null) return;

  const cleanName = name.trim();

  if (!cleanName) {
    toast("Dashboard name cannot be empty.");
    return;
  }

  if (dashboards.some(d =>
    d.name.toLowerCase() === cleanName.toLowerCase()
  )) {
    toast("Dashboard name already exists.");
    return;
  }

  const newDashboard = {
    id: Date.now(),
    name: cleanName,
    category: template.category,
    updated: "Just now",
    favourite: false,
    created: Date.now(),
    description: template.description,
    templateId: template.id
  };

  dashboards.unshift(newDashboard);
  saveDashboards();

  if ($("previewModal")) {
    bootstrap.Modal.getInstance(
      $("previewModal")
    )?.hide();
  }

  window.location.href =
    `builder.html?template=${encodeURIComponent(id)}&dashboard=${newDashboard.id}`;
}

if ($("useTemplateButton")) {
  $("useTemplateButton").addEventListener("click", () => {
    if (selectedTemplate) useTemplate(selectedTemplate.id);
  });
}


/* ==========================================
   10. HOME PAGE
========================================== */

function renderHome() {
  if (!$("kpiDashboards")) return;

  $("kpiDashboards").textContent = dashboards.length;
  $("kpiDatasets").textContent = datasets.length;

  $("kpiFavourites").textContent =
    dashboards.filter(d => d.favourite).length;

  $("kpiActivity").textContent =
    dashboards.filter(d =>
      Date.now() - d.created < 86400000 * 7
    ).length;

  if ($("navDashboardCount")) {
    $("navDashboardCount").textContent = dashboards.length;
  }

  const recent = [...dashboards]
    .sort((a, b) => b.created - a.created)
    .slice(0, 3);

  if ($("recentDashboardList")) {
    $("recentDashboardList").innerHTML =
      recent.map(dashboardCard).join("");
  }

  if ($("datasetTable")) {
    $("datasetTable").innerHTML = datasets.map(d => `
      <tr>
        <td>${esc(d.name)}</td>
        <td>${esc(d.type)}</td>
        <td>${esc(d.records)}</td>
        <td>${esc(d.updated)}</td>
        <td><span class="status-pill">Available</span></td>
      </tr>
    `).join("");
  }
}


/* ==========================================
   11. SPREADSHEET IMPORT
========================================== */

async function importData(form) {
  try {
    notice("Importing spreadsheet...");

    const result = await request("api/import.php", {
      method: "POST",
      headers: {
        "X-CSRF-Token": csrf
      },
      body: form
    });

    openDashboard(result);

    notice("Dashboard generated successfully.");

    $("dashboardView")?.scrollIntoView({
      behavior: "smooth"
    });

  } catch (error) {
    notice(error.message, "error");
  }
}

if ($("fileInput")) {
  $("fileInput").addEventListener("change", event => {
    const file = event.target.files[0];
    if (!file) return;

    const form = new FormData();
    form.append("mode", "file");
    form.append("spreadsheet", file);
    form.append(
      "title",
      $("dashboardTitle")?.value.trim() || "Business overview"
    );

    importData(form);
  });
}


/* ==========================================
   12. GOOGLE SHEETS
========================================== */

if ($("connectBtn")) {
  $("connectBtn").addEventListener("click", async () => {
    const url = $("sheetUrl").value.trim();

    if (!url) {
      notice("Paste your Google Sheets URL first.", "error");
      return;
    }

    if (!/^https:\/\/docs\.google\.com\/spreadsheets\/d\/[a-zA-Z0-9_-]+/.test(url)) {
      notice("Please enter a valid Google Sheets URL.", "error");
      return;
    }

    const form = new FormData();

    form.append("url", url);
    form.append(
      "title",
      $("dashboardTitle")?.value.trim() || "Business overview"
    );

    const connected =
      document.body.dataset.googleConnected === "1";

    try {
      notice("Importing Google Sheets...");

      let result;

      if (connected) {
        result = await request("api/google_import.php", {
          method: "POST",
          headers: { "X-CSRF-Token": csrf },
          body: form
        });
      } else {
        form.append("mode", "google");

        result = await request("api/import.php", {
          method: "POST",
          headers: { "X-CSRF-Token": csrf },
          body: form
        });
      }

      openDashboard(result);
      notice("Google Sheets imported successfully.");

      $("dashboardView").scrollIntoView({
        behavior: "smooth"
      });

    } catch (error) {
      notice(error.message, "error");
    }
  });
}


/* ==========================================
   13. OPEN GENERATED DASHBOARD
========================================== */

function openDashboard(result) {
  current = {
    id: result.id,
    title: result.title,
    source: result.source,
    data: result.data,
    config: {}
  };

  const numbers = numericCols(current.data);

  metricField = numbers[0]?.h || "";

  categoryField =
    current.data.headers.find(h =>
      current.data.rows.some(r =>
        r[h] && parseNum(r[h]) === null
      )
    ) || current.data.headers[0];

  chartStyle = "bar";

  $("dashboardView")?.classList.remove("hidden");

  renderDashboard();
}

function numericCols(data) {
  return data.headers.map(h => ({
    h,
    vals: data.rows
      .map(r => parseNum(r[h]))
      .filter(v => v !== null)
  })).filter(x => x.vals.length > 0);
}

function filteredRows() {
  if (!current) return [];

  const query =
    $("categoryFilter")?.value.trim().toLowerCase() || "";

  if (!query) return current.data.rows;

  return current.data.rows.filter(r =>
    String(r[categoryField] ?? "")
      .toLowerCase()
      .includes(query)
  );
}


/* ==========================================
   14. DASHBOARD ANALYTICS
========================================== */

function renderDashboard() {
  if (!current) return;

  const data = current.data;
  const rows = filteredRows();

  $("dashTitle").textContent = current.title;

  $("dashMeta").textContent =
    `${current.source} · ${data.rows.length} records · ${data.headers.length} columns`;

  $("metricSelect").innerHTML =
    numericCols(data).map(x =>
      `<option value="${esc(x.h)}">${esc(x.h)}</option>`
    ).join("") || '<option value="">No numeric column</option>';

  $("categorySelect").innerHTML =
    data.headers.map(h =>
      `<option value="${esc(h)}">${esc(h)}</option>`
    ).join("");

  $("metricSelect").value = metricField;
  $("categorySelect").value = categoryField;
  $("chartTypeSelect").value = chartStyle;

  const values = metricField
    ? rows.map(r => parseNum(r[metricField]))
      .filter(v => v !== null)
    : [];

  const total = values.reduce((a, b) => a + b, 0);
  const average = values.length ? total / values.length : 0;

  const unique = new Set(
    rows.map(r => String(r[categoryField] ?? "").trim())
      .filter(Boolean)
  ).size;

  const blanks = data.headers.reduce((n, h) =>
    n + rows.filter(r => String(r[h] ?? "").trim() === "").length,
    0
  );

  const quality = rows.length && data.headers.length
    ? Math.max(
        0,
        100 - blanks / (rows.length * data.headers.length) * 100
      )
    : 100;

  const kpis = [
    ["Records", fmt(rows.length), "Rows in current view", "▤"],
    ["Total " + metricField, fmt(total), "Numeric values", "∑"],
    ["Average", fmt(average), "Calculated average", "◒"],
    ["Data quality", quality.toFixed(1) + "%", blanks + " blank cells", "✦"]
  ];

  $("kpis").innerHTML = kpis.map(k => `
    <article class="kpi-card">
      <div class="kpi-label">${esc(k[0])}<span>${k[3]}</span></div>
      <strong>${esc(k[1])}</strong>
      <small>${esc(k[2])}</small>
    </article>
  `).join("");

  renderInsights(rows, unique, blanks);
  drawCharts(rows);
  renderTable(rows);
}

function renderInsights(rows, unique, blanks) {
  const best = metricField
    ? rows.filter(r => parseNum(r[metricField]) !== null)
      .sort((a, b) =>
        parseNum(b[metricField]) - parseNum(a[metricField])
      )[0]
    : null;

  const insights = [
    ["TOP VALUE", best
      ? `${best[categoryField]} has the highest ${metricField}.`
      : "Add numeric data to unlock insights."],

    ["DATA QUALITY", blanks
      ? `${blanks} blank cells detected.`
      : "No blank cells detected."],

    ["CATEGORY COVERAGE",
      `${unique} unique categories detected.`]
  ];

  $("insights").innerHTML = insights.map(i => `
    <div class="insight">
      <b>${esc(i[0])}</b>
      ${esc(i[1])}
    </div>
  `).join("");
}


/* ==========================================
   15. CHARTS
========================================== */

function drawCharts(rows) {
  if (mainChart) mainChart.destroy();
  if (shareChart) shareChart.destroy();

  const groups = {};

  rows.forEach(row => {
    const key = String(row[categoryField] || "(Blank)");
    const value = metricField
      ? parseNum(row[metricField])
      : 1;

    if (value !== null) {
      groups[key] = (groups[key] || 0) + value;
    }
  });

  const entries = Object.entries(groups)
    .sort((a, b) => Math.abs(b[1]) - Math.abs(a[1]))
    .slice(0, 15);

  $("mainChartTitle").textContent =
    `${metricField || "Records"} by ${categoryField}`;

  mainChart = new Chart($("mainChart"), {
    type: chartStyle,
    data: {
      labels: entries.map(x => x[0]),
      datasets: [{
        label: metricField || "Records",
        data: entries.map(x => x[1]),
        backgroundColor: colors,
        borderColor: colors[0],
        borderRadius: chartStyle === "bar" ? 5 : 0,
        tension: 0.35,
        fill: chartStyle === "line"
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      scales: ["pie", "doughnut"].includes(chartStyle)
        ? {}
        : {
            x: { grid: { display: false } },
            y: { beginAtZero: true }
          }
    }
  });

  const counts = {};

  rows.forEach(row => {
    const key = String(row[categoryField] || "(Blank)");
    counts[key] = (counts[key] || 0) + 1;
  });

  const top = Object.entries(counts)
    .sort((a, b) => b[1] - a[1])
    .slice(0, 7);

  shareChart = new Chart($("shareChart"), {
    type: "doughnut",
    data: {
      labels: top.map(x => x[0]),
      datasets: [{
        data: top.map(x => x[1]),
        backgroundColor: colors,
        borderWidth: 0
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: "68%"
    }
  });
}


/* ==========================================
   16. DATA TABLE
========================================== */

function renderTable(rows) {
  const data = current.data;
  const shown = rows.slice(0, 250);

  $("tableHead").innerHTML =
    "<tr>" + data.headers.map(h =>
      `<th>${esc(h)}</th>`
    ).join("") + "</tr>";

  $("tableBody").innerHTML = shown.length
    ? shown.map(row =>
        "<tr>" + data.headers.map(h =>
          `<td>${esc(row[h])}</td>`
        ).join("") + "</tr>"
      ).join("")
    : `<tr><td colspan="${data.headers.length}">No matching records.</td></tr>`;

  $("tableMeta").textContent =
    `${rows.length} matching records`;

  $("tableFoot").textContent =
    rows.length > 250
      ? `Showing first 250 of ${rows.length} records.`
      : `Showing ${rows.length} records.`;
}


/* ==========================================
   17. ANALYTICS CONTROLS
========================================== */

["metricSelect", "categorySelect", "chartTypeSelect"]
  .forEach(id => {
    if ($(id)) {
      $(id).addEventListener("change", () => {
        metricField = $("metricSelect").value;
        categoryField = $("categorySelect").value;
        chartStyle = $("chartTypeSelect").value;
        renderDashboard();
      });
    }
  });

if ($("categoryFilter")) {
  $("categoryFilter").addEventListener(
    "input", renderDashboard
  );
}

if ($("tableSearch")) {
  $("tableSearch").addEventListener("input", () => {
    const query = $("tableSearch").value.toLowerCase();

    renderTable(
      filteredRows().filter(row =>
        current.data.headers.some(h =>
          String(row[h] ?? "").toLowerCase().includes(query)
        )
      )
    );
  });
}


/* ==========================================
   18. SAVE DASHBOARD CONFIGURATION
========================================== */

if ($("saveConfigBtn")) {
  $("saveConfigBtn").addEventListener("click", async () => {
    if (!current) return;

    try {
      await request("api/dashboards.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-Token": csrf
        },
        body: JSON.stringify({
          id: current.id,
          config: {
            metric: metricField,
            category: categoryField,
            chartType: chartStyle
          }
        })
      });

      notice("Dashboard configuration saved.");

    } catch (error) {
      notice(error.message, "error");
    }
  });
}


/* ==========================================
   19. EXPORT CSV
========================================== */

if ($("exportCsvBtn")) {
  $("exportCsvBtn").addEventListener("click", () => {
    if (!current) return;

    const rows = filteredRows();
    const headers = current.data.headers;

    const quote = value =>
      '"' + String(value ?? "").replace(/"/g, '""') + '"';

    const csv = [
      headers.map(quote).join(","),
      ...rows.map(row =>
        headers.map(h => quote(row[h])).join(",")
      )
    ].join("\r\n");

    const link = document.createElement("a");

    link.href = URL.createObjectURL(
      new Blob(["\ufeff" + csv], {
        type: "text/csv;charset=utf-8"
      })
    );

    link.download = "vizzy-dashboard.csv";
    link.click();

    URL.revokeObjectURL(link.href);
  });
}


/* ==========================================
   20. REFRESH
========================================== */

if ($("refreshBtn")) {
  $("refreshBtn").addEventListener("click", () => {
    if ($("googlePane")) {
      document.querySelector('[data-tab="google"]')?.click();
      $("sheetUrl")?.focus();
    }

    notice("Paste your spreadsheet URL to import updated data.");
  });
}


/* ==========================================
   21. IMPORT SOURCE TABS
========================================== */

document.querySelectorAll(".source-tab").forEach(button => {
  button.addEventListener("click", () => {
    document.querySelectorAll(".source-tab")
      .forEach(item =>
        item.classList.toggle("active", item === button)
      );

    $("filePane")?.classList.toggle(
      "hidden", button.dataset.tab !== "file"
    );

    $("googlePane")?.classList.toggle(
      "hidden", button.dataset.tab !== "google"
    );
  });
});


/* ==========================================
   22. INITIALISE
========================================== */

function renderAll() {
  renderHome();
  renderDashboards();
  renderTemplates();
}

renderAll();

const initialPage = location.hash.replace("#", "");

if (["home", "dashboards", "templates"].includes(initialPage)) {
  navigate(initialPage);
}
