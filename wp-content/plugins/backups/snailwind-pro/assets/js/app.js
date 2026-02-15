// =======================
// Snailwind Dashboard JS (Revised)
// =======================

// --- Data ---
const agencyData = [
  { name: "Human Services", positions: 834.150, category: "Health & Human Services", color: "#f00" },
  { name: "Sheriff", positions: 596.000, category: "Public Safety", color: "#f00" },
  { name: "Board of Health", positions: 203.000, category: "Health & Human Services", color: "#f00" },
  { name: "Administration", positions: 183.000, category: "General Government", color: "#f00" },
  { name: "Public Works", positions: 152.000, category: "Infrastructure", color: "#f00" },
  { name: "Clerk of Courts", positions: 111.500, category: "Courts & Legal", color: "#f00" }
];

const agencyDetails = {
  "Human Services": {
    description: "Largest county dept for child & senior care",
    services: ["Child welfare", "Mental health", "Senior care", "Income support"]
  },
  "Sheriff": {
    description: "Law enforcement & jail operations",
    services: ["Jail operations", "Patrol", "Court security", "Civil process"]
  }
};

// --- State ---
const totalPositions = agencyData.reduce((sum, a) => sum + (Number(a.positions) || 0), 0);

let sortBy = "size";          // 'size' | 'alpha'
let nameFilter = "";          // text input filter (agency name)
let categoryFilter = "";      // exact match filter (category)
let activeAgencyName = "";    // for detail panel
let activeCategory = "";      // for category UI state

// --- DOM ---
const dashboard = document.getElementById("dashboard");
const detailPanel = document.getElementById("detail-panel");
const categoryBreakdown = document.getElementById("category-breakdown");
const searchInput = document.getElementById("search");
const totalCounter = document.getElementById("total-positions");
const sortSizeBtn = document.getElementById("sort-size");
const sortAlphaBtn = document.getElementById("sort-alpha");

if (!dashboard || !detailPanel || !categoryBreakdown || !searchInput || !totalCounter) {
  console.warn("Dashboard: missing required DOM elements.");
}

// Make the dashboard a list container if not already
if (dashboard) dashboard.setAttribute("role", "list");

// Detail panel a11y: stable region + live announcements
if (detailPanel) {
  detailPanel.setAttribute("role", "region");
  detailPanel.setAttribute("aria-live", "polite");
  detailPanel.setAttribute("aria-label", "Agency details");
  detailPanel.hidden = true;
}

// Reduce motion support
const prefersReducedMotion = window.matchMedia?.("(prefers-reduced-motion: reduce)")?.matches;

// --- Utils ---
function formatNumber(n) {
  return (Number(n) || 0).toLocaleString(undefined, { maximumFractionDigits: 3 });
}

function clamp(n, min, max) {
  return Math.max(min, Math.min(max, n));
}

// Compute an approximate "columns" count for arrow-key navigation.
// Uses the first row layout (based on offsetTop changes).
function getColumnCount(cards) {
  if (!cards.length) return 1;
  const firstTop = cards[0].offsetTop;
  let cols = 0;
  for (const c of cards) {
    if (c.offsetTop !== firstTop) break;
    cols++;
  }
  return Math.max(1, cols);
}

// --- Counter (requestAnimationFrame, not 10ms interval spam) ---
function animateTotalCounter(target) {
  if (!totalCounter) return;
  const start = performance.now();
  const duration = prefersReducedMotion ? 1 : 700;

  function tick(now) {
    const t = clamp((now - start) / duration, 0, 1);
    const value = Math.round(target * t);
    totalCounter.textContent = value.toLocaleString();
    if (t < 1) requestAnimationFrame(tick);
  }

  requestAnimationFrame(tick);
}

// --- Mini Pie Chart (uses currentColor) ---
function createPieChart(percentNumber) {
  const percent = clamp(Number(percentNumber) || 0, 0, 100);
  const radius = 16;
  const circumference = 2 * Math.PI * radius;
  const filled = (circumference * percent) / 100;

  return `
    <svg width="36" height="36" viewBox="0 0 36 36" aria-hidden="true" focusable="false">
      <circle cx="18" cy="18" r="${radius}" fill="transparent" stroke="rgba(255,255,255,0.12)" stroke-width="8"/>
      <circle cx="18" cy="18" r="${radius}" fill="transparent" stroke="currentColor" stroke-width="8"
        stroke-dasharray="${filled} ${circumference - filled}" stroke-dashoffset="25"/>
    </svg>
  `;
}

// --- People icons (decorative, keep out of SR) ---
function buildPeopleIcons(positions) {
  const peopleCount = Math.ceil((Number(positions) || 0) / 10);
  const shown = Math.min(peopleCount, 50);

  const wrap = document.createElement("div");
  wrap.className = "people-icons";
  wrap.setAttribute("aria-hidden", "true");

  for (let i = 0; i < shown; i++) {
    const svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
    svg.setAttribute("viewBox", "0 0 24 24");
    svg.innerHTML = `<circle cx="12" cy="8" r="3"></circle>
                     <path d="M12 14c-4 0-8 2-8 4v2h16v-2c0-2-4-4-8-4z"></path>`;
    wrap.appendChild(svg);
  }

  if (peopleCount > 50) {
    const more = document.createElement("span");
    more.className = "people-more";
    more.textContent = `+${peopleCount - 50} more`;
    wrap.appendChild(more);
  }

  return wrap;
}

// --- Details (safe DOM, not template injection) ---
function showDetails(name) {
  if (!detailPanel) return;

  const details = agencyDetails[name];
  activeAgencyName = name;

  if (!details) {
    detailPanel.hidden = true;
    detailPanel.textContent = "";
    return;
  }

  detailPanel.hidden = false;
  detailPanel.textContent = "";

  const h = document.createElement("h3");
  h.textContent = name;

  const p = document.createElement("p");
  p.textContent = details.description || "";

  detailPanel.appendChild(h);
  detailPanel.appendChild(p);

  if (Array.isArray(details.services) && details.services.length) {
    const ul = document.createElement("ul");
    for (const s of details.services) {
      const li = document.createElement("li");
      li.textContent = s;
      ul.appendChild(li);
    }
    detailPanel.appendChild(ul);
  }
}

function hideDetails() {
  if (!detailPanel) return;
  activeAgencyName = "";
  detailPanel.hidden = true;
  detailPanel.textContent = "";
}

// --- Filtering + Sorting ---
function getFilteredSortedAgencies() {
  const nf = nameFilter.trim().toLowerCase();
  const cf = categoryFilter;

  const filtered = agencyData.filter(a => {
    const nameOk = !nf || (a.name || "").toLowerCase().includes(nf);
    const catOk = !cf || a.category === cf;
    return nameOk && catOk;
  });

  return filtered.sort((a, b) => {
    if (sortBy === "alpha") return (a.name || "").localeCompare(b.name || "");
    return (Number(b.positions) || 0) - (Number(a.positions) || 0);
  });
}

// --- Render Cards ---
function renderCards() {
  if (!dashboard) return;

  dashboard.innerHTML = "";
  const agencies = getFilteredSortedAgencies();

  // If current details are for something no longer visible, hide
  if (activeAgencyName && !agencies.some(a => a.name === activeAgencyName)) {
    hideDetails();
  }

  agencies.forEach((agency, index) => {
    const percent = totalPositions > 0 ? (agency.positions / totalPositions) * 100 : 0;

    const card = document.createElement("div");
    card.className = "card";
    card.setAttribute("role", "button");
    card.tabIndex = 0;
    card.dataset.index = String(index);

		card.style.setProperty("--accent", agency.color || "#ff3b3b");
		card.style.color = ""; // keep text neutral

    card.setAttribute(
      "aria-label",
      `${agency.name}, ${formatNumber(agency.positions)} positions, ${agency.category}, ${percent.toFixed(1)} percent`
    );

    // Decorative color dot
    const dot = document.createElement("span");
    dot.className = "category-color";
    dot.style.background = agency.color || "#f00";
    dot.setAttribute("aria-hidden", "true");

    const title = document.createElement("strong");
    title.textContent = agency.name;

    const meta = document.createElement("div");
    meta.className = "meta";
    meta.innerHTML = `
      <div>Positions: ${formatNumber(agency.positions)}</div>
      <div>Category: ${agency.category}</div>
    `;

    // Percentage bar (visual only, not your ARIA truth source)
    const barWrap = document.createElement("div");
    barWrap.className = "percentage-wrap";
    barWrap.setAttribute("aria-hidden", "true");

    const bar = document.createElement("div");
    bar.className = "percentage-bar";
    bar.style.width = `${clamp(percent, 0, 100)}%`;
    barWrap.appendChild(bar);

    // Mini pie
    const pie = document.createElement("div");
    pie.className = "mini-pie";
    pie.innerHTML = createPieChart(percent);

    const pctText = document.createElement("span");
    pctText.className = "small";
    pctText.textContent = `${percent.toFixed(1)}% of total workforce`;

    // Assemble
    card.appendChild(dot);
    card.appendChild(title);
    card.appendChild(document.createElement("br"));
    card.appendChild(meta);
    card.appendChild(barWrap);
    card.appendChild(buildPeopleIcons(agency.positions));
    card.appendChild(pie);
    card.appendChild(pctText);

    // Interactions
    const activate = () => showDetails(agency.name);

    card.addEventListener("mouseenter", activate);
    card.addEventListener("focus", activate);
    card.addEventListener("click", activate);

    // Keyboard activation
    card.addEventListener("keydown", (e) => {
      if (e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        activate();
      }
      if (e.key === "Escape") {
        e.preventDefault();
        hideDetails();
        card.blur();
      }
    });

    dashboard.appendChild(card);
  });
}

// --- Categories ---
function renderCategories() {
  if (!categoryBreakdown) return;

  categoryBreakdown.innerHTML = "";
  const categories = [...new Set(agencyData.map(a => a.category))];

  categories.forEach(cat => {
    const catTotal = agencyData
      .filter(a => a.category === cat)
      .reduce((sum, a) => sum + (Number(a.positions) || 0), 0);

    const percent = totalPositions > 0 ? (catTotal / totalPositions) * 100 : 0;

    const card = document.createElement("button");
    card.type = "button";
    card.className = "category-card";

    const isActive = activeCategory === cat;
    card.setAttribute("aria-pressed", String(isActive));
    card.setAttribute("aria-label", `${cat}: ${formatNumber(catTotal)} positions (${percent.toFixed(1)}%)`);

    // If you ever add per-category colors, use them here.
    card.innerHTML = `
      <span class="category-color" style="background:var(--accent)" aria-hidden="true"></span>
      <strong>${formatNumber(catTotal)}</strong><br>
      ${cat}<br>
      ${percent.toFixed(1)}% of workforce<br>
      ${agencyData.filter(a => a.category === cat).length} agencies
    `;

    card.addEventListener("click", () => {
      // Toggle behavior: click again clears the filter
      if (activeCategory === cat) {
        activeCategory = "";
        categoryFilter = "";
      } else {
        activeCategory = cat;
        categoryFilter = cat;
      }
      nameFilter = "";
      searchInput.value = "";
      renderCategories();
      renderCards();
    });

    categoryBreakdown.appendChild(card);
  });
}

// --- Sorting & Search ---
function setSort(next) {
  sortBy = next;
  if (sortSizeBtn && sortAlphaBtn) {
    sortSizeBtn.classList.toggle("active", sortBy === "size");
    sortAlphaBtn.classList.toggle("active", sortBy === "alpha");
  }
  renderCards();
}

if (sortSizeBtn) sortSizeBtn.addEventListener("click", () => setSort("size"));
if (sortAlphaBtn) sortAlphaBtn.addEventListener("click", () => setSort("alpha"));

if (searchInput) {
  searchInput.addEventListener("input", (e) => {
    nameFilter = e.target.value || "";
    categoryFilter = "";
    activeCategory = "";
    renderCategories();
    renderCards();
  });
}

// --- Keyboard navigation (arrow keys through card grid) ---
document.addEventListener("keydown", (e) => {
  if (!dashboard) return;

  const cards = Array.from(dashboard.querySelectorAll(".card"));
  if (!cards.length) return;

  const focused = document.activeElement;
  const index = cards.indexOf(focused);
  if (index === -1) return;

  const cols = getColumnCount(cards);

  let next = index;
  if (e.key === "ArrowRight") { e.preventDefault(); next = (index + 1) % cards.length; }
  if (e.key === "ArrowLeft")  { e.preventDefault(); next = (index - 1 + cards.length) % cards.length; }
  if (e.key === "ArrowDown")  { e.preventDefault(); next = Math.min(index + cols, cards.length - 1); }
  if (e.key === "ArrowUp")    { e.preventDefault(); next = Math.max(index - cols, 0); }

  if (next !== index) cards[next].focus();
});

// Hide details when clicking outside dashboard + details panel
document.addEventListener("click", (e) => {
  if (!dashboard || !detailPanel) return;
  const insideDashboard = dashboard.contains(e.target);
  const insideDetails = detailPanel.contains(e.target);
  if (!insideDashboard && !insideDetails) hideDetails();
});

// --- Init ---
animateTotalCounter(totalPositions);
renderCards();
renderCategories();