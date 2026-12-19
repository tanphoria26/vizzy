
/* =====================================
   INSIGHTHUB DASHBOARD MANAGEMENT
   Front-end JavaScript
===================================== */

const STORAGE_KEY = "insighthub_dashboards_v1";


/* =====================================
   1. MOCK DASHBOARD DATA
===================================== */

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


/* =====================================
   2. MOCK DATASETS
===================================== */

const datasets = [

  {
    name: "Sales Transactions 2026",
    type: "Excel spreadsheet",
    records: "2,450",
    updated: "Today"
  },

  {
    name: "Patient Visits",
    type: "CSV file",
    records: "1,280",
    updated: "Yesterday"
  },

  {
    name: "Student Enrolment",
    type: "MySQL database",
    records: "3,600",
    updated: "10 Dec 2026"
  },

  {
    name: "Monthly Expenses",
    type: "Excel spreadsheet",
    records: "840",
    updated: "08 Dec 2026"
  }

];


/* =====================================
   3. TEMPLATE DATA
===================================== */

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
    description: "Explore campaign results, audience engagement and conversions."
  }

];


/* =====================================
   4. APPLICATION VARIABLES
===================================== */

let dashboards = loadDashboards();

let selectedRenameId = null;

let selectedTemplate = null;

let activeCategory = "All";

let favouritesOnly = false;


/* =====================================
   5. LOCAL STORAGE
===================================== */

function loadDashboards() {

  try {

    const saved = JSON.parse(
      localStorage.getItem(STORAGE_KEY)
    );

    return Array.isArray(saved)
      ? saved
      : [...starterDashboards];

  } catch (error) {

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


/* =====================================
   6. HELPER FUNCTIONS
===================================== */

function escapeHTML(value) {

  return String(value).replace(/[&<>"']/g, character => {

    return {

      "&": "&amp;",
      "<": "&lt;",
      ">": "&gt;",
      '"': "&quot;",
      "'": "&#039;"

    }[character];

  });

}


function toast(message) {

  document.getElementById("toastMessage").textContent = message;

  bootstrap.Toast
    .getOrCreateInstance(document.getElementById("appToast"))
    .show();

}


function pageName(page) {

  return {

    home: "Home",
    dashboards: "My Dashboards",
    templates: "Templates"

  }[page] || "Home";

}


/* =====================================
   7. PAGE NAVIGATION
===================================== */

function navigate(page) {

  document.querySelectorAll(".page-section")
    .forEach(section => {
      section.classList.remove("active");
    });

  const target = document.getElementById("page-" + page);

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

  document.getElementById("currentPageName").textContent =
    pageName(page);

  document.getElementById("sidebar").classList.remove("open");

  if (page === "dashboards") {
    renderDashboards();
  }

  if (page === "templates") {
    renderTemplates();
  }

  window.location.hash = page;

}


/* Navigation click event */

document.addEventListener("click", function(event) {

  const nav = event.target.closest("[data-page]");

  if (nav) {

    event.preventDefault();

    navigate(nav.dataset.page);

  }

});


/* Mobile sidebar */

document.getElementById("menuToggle")
  .addEventListener("click", function() {

    document.getElementById("sidebar")
      .classList.toggle("open");

  });


/* Display today's date */

document.getElementById("todayLabel").textContent =
  new Date().toLocaleDateString("en-MY", {

    day: "numeric",
    month: "short",
    year: "numeric"

  });



/* =====================================
   8. DASHBOARD CARD DESIGN
===================================== */

function thumb() {

  return `

    <div class="dash-thumb">

      <div class="mini-window">

        <div class="mini-lines">
          <span></span>
          <span></span>
          <span></span>
        </div>

        <div class="mini-chart">
          <span></span>
          <span></span>
          <span></span>
          <span></span>
          <span></span>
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

          <span class="category-label">
            ${escapeHTML(d.category)}
          </span>

          <button
            class="star-button ${d.favourite ? "active" : ""}"
            data-action="star"
            data-id="${d.id}"
            aria-label="Toggle favourite">

            <i class="bi bi-star${d.favourite ? "-fill" : ""}"></i>

          </button>

        </div>


        <h3 class="dash-title">
          ${escapeHTML(d.name)}
        </h3>

        <p class="dash-sub">
          ${escapeHTML(d.description || "Dashboard workspace")}
        </p>


        <div class="card-bottom">

          <span class="updated">
            Updated ${escapeHTML(d.updated || "Recently")}
          </span>


          <div class="card-actions">

            <button
              title="Rename"
              data-action="rename"
              data-id="${d.id}">

              <i class="bi bi-pencil"></i>

            </button>


            <button
              title="Duplicate"
              data-action="duplicate"
              data-id="${d.id}">

              <i class="bi bi-copy"></i>

            </button>


            <button
              title="Delete"
              data-action="delete"
              data-id="${d.id}">

              <i class="bi bi-trash3"></i>

            </button>

          </div>

        </div>

      </article>

    </div>

  `;

}



/* =====================================
   9. MY DASHBOARDS
===================================== */

function renderDashboards() {

  const query = document
    .getElementById("dashboardSearch")
    .value
    .trim()
    .toLowerCase();

  const sort = document
    .getElementById("sortDashboards")
    .value;


  let list = dashboards.filter(d => {

    return (

      d.name.toLowerCase().includes(query) &&

      (!favouritesOnly || d.favourite)

    );

  });


  /* Sorting */

  list.sort((a, b) => {

    if (sort === "oldest") {
      return a.created - b.created;
    }

    if (sort === "az") {
      return a.name.localeCompare(b.name);
    }

    if (sort === "za") {
      return b.name.localeCompare(a.name);
    }

    return b.created - a.created;

  });


  /* Display cards */

  document.getElementById("dashboardGrid").innerHTML =
    list.map(dashboardCard).join("");


  /* Result count */

  document.getElementById("dashboardResultCount").textContent =
    `${list.length} ${list.length === 1 ? "dashboard" : "dashboards"}`;


  /* Empty state */

  document.getElementById("dashboardEmpty")
    .classList.toggle("d-none", list.length !== 0);


  /* Favourite button */

  document.getElementById("favouriteFilter")
    .classList.toggle("active", favouritesOnly);

  document.getElementById("favouriteFilter")
    .setAttribute("aria-pressed", String(favouritesOnly));

}


/* Search event */

document.getElementById("dashboardSearch")
  .addEventListener("input", renderDashboards);


/* Sorting event */

document.getElementById("sortDashboards")
  .addEventListener("change", renderDashboards);


/* Favourite filter */

document.getElementById("favouriteFilter")
  .addEventListener("click", function() {

    favouritesOnly = !favouritesOnly;

    renderDashboards();

  });



/* =====================================
   10. DASHBOARD CRUD ACTIONS
===================================== */

document.getElementById("dashboardGrid")
  .addEventListener("click", function(event) {

    const btn = event.target.closest("[data-action]");

    if (!btn) return;

    const id = Number(btn.dataset.id);

    const dashboard = dashboards.find(d => d.id === id);

    if (!dashboard) return;

    const action = btn.dataset.action;


    /* FAVOURITE */

    if (action === "star") {

      dashboard.favourite = !dashboard.favourite;

      saveDashboards();

      toast(
        dashboard.favourite
          ? "Added to favourites."
          : "Removed from favourites."
      );

    }


    /* RENAME */

    if (action === "rename") {

      selectedRenameId = id;

      const input = document.getElementById("renameInput");

      input.value = dashboard.name;

      input.classList.remove("is-invalid");

      bootstrap.Modal
        .getOrCreateInstance(document.getElementById("renameModal"))
        .show();

      setTimeout(() => input.focus(), 250);

    }


    /* DUPLICATE */

    if (action === "duplicate") {

      const copy = {

        ...dashboard,

        id: Date.now(),

        name: `${dashboard.name} (Copy)`,

        favourite: false,

        created: Date.now(),

        updated: "Just now"

      };

      dashboards.unshift(copy);

      saveDashboards();

      toast("Dashboard duplicated.");

    }


    /* DELETE */

    if (action === "delete") {

      if (confirm(
        `Delete "${dashboard.name}"? This action cannot be undone.`
      )) {

        dashboards = dashboards.filter(d => d.id !== id);

        saveDashboards();

        toast("Dashboard deleted.");

      }

    }

  });



/* =====================================
   11. RENAME VALIDATION
===================================== */

document.getElementById("saveRename")
  .addEventListener("click", function() {

    const input = document.getElementById("renameInput");

    const name = input.value.trim();


    /* Empty validation */

    if (!name) {

      input.classList.add("is-invalid");

      document.getElementById("renameError").textContent =
        "Dashboard name cannot be empty.";

      return;

    }


    /* Duplicate name validation */

    const duplicate = dashboards.some(d =>

      d.id !== selectedRenameId &&

      d.name.toLowerCase() === name.toLowerCase()

    );


    if (duplicate) {

      input.classList.add("is-invalid");

      document.getElementById("renameError").textContent =
        "A dashboard with this name already exists.";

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


    bootstrap.Modal
      .getInstance(document.getElementById("renameModal"))
      .hide();

  });


document.getElementById("renameInput")
  .addEventListener("input", function(event) {

    event.target.classList.remove("is-invalid");

  });



/* =====================================
   12. TEMPLATE PREVIEW DESIGN
===================================== */

function templateArt() {

  return `

    <div class="template-preview-art">

      <div class="preview-grid">

        <div class="preview-tile">

          <b></b>

          <div class="preview-bars">
            <span></span>
            <span></span>
            <span></span>
            <span></span>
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


        <div class="preview-tile">

          <b></b>

          <div class="preview-bars">
            <span style="height:80%"></span>
            <span style="height:50%"></span>
            <span style="height:70%"></span>
            <span style="height:95%"></span>
          </div>

        </div>

      </div>

    </div>

  `;

}



/* =====================================
   13. TEMPLATE GALLERY
===================================== */

function renderTemplates() {

  const list = templates.filter(t => {

    return activeCategory === "All" ||
      t.category === activeCategory;

  });


  document.getElementById("templateCount").textContent =
    `${list.length} templates`;


  document.getElementById("templateGrid").innerHTML =

    list.map(t => `

      <div class="col-12 col-md-6 col-xl-4">

        <article class="template-card">

          ${templateArt()}

          <div class="card-meta">

            <span class="category-label">
              ${escapeHTML(t.category)}
            </span>

            <span class="small-muted">
              <i class="bi bi-layout-text-window me-1"></i>
              Dashboard
            </span>

          </div>


          <h3>${escapeHTML(t.name)}</h3>

          <p>${escapeHTML(t.description)}</p>


          <div class="template-card-footer">

            <button
              class="btn btn-outline-secondary"
              data-template-preview="${t.id}">

              Preview

            </button>


            <button
              class="btn btn-primary-custom"
              data-template-use="${t.id}">

              Use template
              <i class="bi bi-arrow-right ms-1"></i>

            </button>

          </div>

        </article>

      </div>

    `).join("");

}



/* =====================================
   14. CATEGORY FILTER
===================================== */

document.getElementById("categoryFilters")
  .addEventListener("click", function(event) {

    const btn = event.target.closest("[data-category]");

    if (!btn) return;

    activeCategory = btn.dataset.category;


    document.querySelectorAll(".category-pill")
      .forEach(button => {

        button.classList.toggle(
          "active",
          button === btn
        );

      });


    renderTemplates();

  });



/* =====================================
   15. TEMPLATE PREVIEW
===================================== */

document.getElementById("templateGrid")
  .addEventListener("click", function(event) {

    const preview = event.target.closest("[data-template-preview]");

    const use = event.target.closest("[data-template-use]");


    if (preview) {

      openPreview(preview.dataset.templatePreview);

    }


    if (use) {

      useTemplate(use.dataset.templateUse);

    }

  });



function openPreview(id) {

  selectedTemplate = templates.find(t => t.id === id);

  if (!selectedTemplate) return;


  document.getElementById("previewTitle").textContent =
    selectedTemplate.name;


  document.getElementById("previewDescription").textContent =
    selectedTemplate.description;


  document.getElementById("previewCanvas").innerHTML =

    templateArt() +

    `

      <div class="d-flex gap-2 mt-3">

        <div class="bg-white border rounded p-3 flex-fill">

          <small class="text-secondary">Total records</small>

          <h4 class="mt-1 mb-0">1,248</h4>

        </div>


        <div class="bg-white border rounded p-3 flex-fill">

          <small class="text-secondary">Performance</small>

          <h4 class="mt-1 mb-0">86.4%</h4>

        </div>


        <div class="bg-white border rounded p-3 flex-fill">

          <small class="text-secondary">Growth</small>

          <h4 class="mt-1 mb-0">+12.8%</h4>

        </div>

      </div>

    `;


  bootstrap.Modal
    .getOrCreateInstance(document.getElementById("previewModal"))
    .show();

}



/* =====================================
   16. USE TEMPLATE ACTION
===================================== */

document.getElementById("useTemplateButton")
  .addEventListener("click", function() {

    if (selectedTemplate) {

      useTemplate(selectedTemplate.id);

    }

  });



function useTemplate(id) {

  const template = templates.find(t => t.id === id);

  if (!template) return;


  const name = prompt(
    "Enter a name for your new dashboard:",
    `${template.name} Dashboard`
  );


  if (name === null) return;


  const cleanName = name.trim();


  /* Empty name validation */

  if (!cleanName) {

    toast("Dashboard name cannot be empty.");

    return;

  }


  /* Duplicate name validation */

  if (dashboards.some(d =>

    d.name.toLowerCase() === cleanName.toLowerCase()

  )) {

    toast("A dashboard with this name already exists.");

    return;

  }


  /* Create new dashboard */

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


  const modal = bootstrap.Modal.getInstance(
    document.getElementById("previewModal")
  );

  if (modal) {
    modal.hide();
  }


  /* Connect to Dashboard Builder */

  window.location.href =

    `builder.html?template=${encodeURIComponent(template.id)}&dashboard=${newDashboard.id}`;

}



/* =====================================
   17. HOME PAGE DATA
===================================== */

function renderHome() {


  /* KPI summary */

  document.getElementById("kpiDashboards").textContent =
    dashboards.length;


  document.getElementById("kpiDatasets").textContent =
    datasets.length;


  document.getElementById("kpiFavourites").textContent =

    dashboards.filter(d => d.favourite).length;


  document.getElementById("kpiActivity").textContent =

    dashboards.filter(d =>

      Date.now() - d.created < 86400000 * 7

    ).length;


  document.getElementById("navDashboardCount").textContent =
    dashboards.length;



  /* Recently created dashboards */

  const recent = [...dashboards]

    .sort((a, b) => b.created - a.created)

    .slice(0, 3);


  document.getElementById("recentDashboardList").innerHTML =

    recent.length

      ? recent.map(dashboardCard).join("")

      : `

        <div class="col-12">

          <div class="empty-state">

            <h3>No dashboards yet</h3>

            <p>Choose a template to create your first dashboard.</p>

            <button class="btn btn-primary-custom" data-page="templates">

              Browse templates

            </button>

          </div>

        </div>

      `;



  /* Recent datasets */

  document.getElementById("datasetTable").innerHTML =

    datasets.map(d => `

      <tr>

        <td>

          <span class="dataset-icon">

            <i class="bi bi-file-earmark-spreadsheet"></i>

          </span>

          <span class="dataset-name">
            ${escapeHTML(d.name)}
          </span>

        </td>

        <td>${escapeHTML(d.type)}</td>

        <td>${escapeHTML(d.records)}</td>

        <td>${escapeHTML(d.updated)}</td>

        <td>

          <span class="status-pill">
            Available
          </span>

        </td>

      </tr>

    `).join("");

}



/* =====================================
   18. RENDER ALL PAGES
===================================== */

function renderAll() {

  renderHome();

  renderDashboards();

  renderTemplates();

}


/* Initial loading */

renderAll();


/* Open selected page when refreshing */

const initial = location.hash.replace("#", "");

if (["home", "dashboards", "templates"].includes(initial)) {

  navigate(initial);

}
