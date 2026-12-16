// Hardware page: adds a Detail button to each row of the cluster table and shows the machine's profile in an
// offcanvas drawer. Machine details come from the wiki media file data/media/hardware/catalog.json.
// Wrapped in a function so the script defines no globals.
(function () {
  "use strict";

  const LABELS = {
    en: {
      cpu: "CPU",
      nodes: "nodes",
      ram: "RAM",
      gpu: "GPU",
      storage: "disk",
      network: "net",
      comment: "comment",
      owner: "owner",
      resource: "resource",
      resourceLinkText: "Open resource page",
      detail: "Detail",
      close: "Close",
      empty: "No additional details available.",
      detailAriaPrefix: "Detail for ",
    },
    cs: {
      cpu: "CPU",
      nodes: "uzly",
      ram: "RAM",
      gpu: "GPU",
      storage: "disk",
      network: "síť",
      comment: "poznámka",
      owner: "vlastník",
      resource: "odkaz",
      resourceLinkText: "Otevřít stránku zdroje",
      detail: "Detail",
      close: "Zavřít",
      empty: "Další informace nejsou k dispozici.",
      detailAriaPrefix: "Detail pro ",
    },
  };

  // Catalog fields shown in the drawer, in this order (nodes come from the table).
  const CATALOG_FIELDS = ["ram", "gpu", "storage", "network", "comment"];

  (async () => {
    const site = document.getElementById("dokuwiki__site");
    if (!site || site.dataset.hwDrawerState) return;
    site.dataset.hwDrawerState = "loading";
    try {
      if (await initializeHardware(site)) site.dataset.hwDrawerState = "ready";
      else delete site.dataset.hwDrawerState;
    } catch (error) {
      delete site.dataset.hwDrawerState;
      throw error;
    }
  })();

  async function initializeHardware(site) {
    if (!window.bootstrap || !window.bootstrap.Offcanvas) return false;
    const page = site.querySelector(".reskin-page");
    const table = page ? findInventoryTable(page) : null;
    if (!table) return false;

    // The page language comes from the page-ID class.
    const lang = Array.from(site.classList).some((name) => name.startsWith("reskin-pageid-cs-")) ? "cs" : "en";
    const labels = LABELS[lang];
    const catalog = buildCatalogIndex(await loadCatalog(site.dataset.hwCatalogUrl || ""));

    const profiles = new Map();
    dataRows(table).forEach((row) => {
      const cluster = findCluster(row);
      if (!cluster) return;
      const details = catalog[cluster.key] || catalog[stripYear(cluster.key)] || null;
      profiles.set(cluster.key, buildProfile(row, cluster, details, labels, lang));
    });
    if (profiles.size === 0) return false;

    const drawer = createDrawer(ensureDrawer(site, labels), labels);
    appendDetailColumn(table, profiles, labels, (key, button) => drawer.show(profiles.get(key), button));
    return true;
  }

  async function loadCatalog(url) {
    if (!url) return {};
    try {
      const response = await fetch(url, { credentials: "same-origin", headers: { Accept: "application/json" } });
      if (!response.ok) return {};
      const data = await response.json();
      return data && typeof data === "object" && !Array.isArray(data) ? data : {};
    } catch (error) {
      return {};
    }
  }

  // Catalog keys are matched case-insensitively, with or without a " (2019)" year suffix.
  function buildCatalogIndex(catalog) {
    const index = {};
    Object.entries(catalog).forEach(([rawKey, details]) => {
      const key = normalize(rawKey);
      index[key] = details;
      if (stripYear(key)) index[stripYear(key)] = details;
    });
    return index;
  }

  // Only a table whose header has Cluster, CPU and a node count column is enhanced.
  function findInventoryTable(page) {
    return (
      Array.from(page.querySelectorAll("table")).find((table) => {
        const headers = Array.from(table.querySelectorAll("tr:first-child th")).map((th) => normalize(th.textContent));
        return (
          headers.includes("cluster") &&
          headers.includes("cpu") &&
          (headers.includes("nodes") || headers.includes("uzly") || headers.includes("node"))
        );
      }) || null
    );
  }

  function dataRows(table) {
    return Array.from(table.querySelectorAll("tr")).filter((row, index) => index > 0 && row.querySelector("td"));
  }

  // The second column names the cluster (a host name with a dot); a link in it becomes the resource link.
  function findCluster(row) {
    const cell = row.querySelectorAll("td")[1];
    const name = cell ? cell.textContent.trim() : "";
    if (!normalize(name).includes(".")) return null;
    const link = cell.querySelector("a[href]");
    return { name, key: normalize(name), url: link ? link.href : "" };
  }

  function buildProfile(row, cluster, details, labels, lang) {
    const cells = row.querySelectorAll("td");
    const cellText = (index) => (cells[index] ? cells[index].textContent.trim() : "");
    // Catalog values are English; an optional `<field>_<lang>` entry (e.g. `comment_cs`) localizes one.
    const field = (key) => (details && (details[`${key}_${lang}`] || details[key])) || "";

    const specs = [];
    const add = (label, value) => {
      if (value) specs.push({ label, valueHtml: escapeHtml(value) });
    };
    add(labels.cpu, field("cpu") || cellText(2));
    add(labels.nodes, cellText(3) === "-" ? "" : cellText(3));
    CATALOG_FIELDS.forEach((key) => add(labels[key], field(key)));
    add(labels.owner, field("owner") || cellText(0));

    const liveUrl = details && details.liveUrl ? details.liveUrl : cluster.url;
    if (typeof liveUrl === "string" && /^https?:\/\//i.test(liveUrl.trim())) {
      specs.push({
        label: labels.resource,
        valueHtml: `<a href="${escapeHtml(liveUrl)}" class="urlextern" rel="ugc nofollow">${escapeHtml(labels.resourceLinkText)}</a>`,
      });
    }

    const image = details && typeof details.imageSrc === "string" ? details.imageSrc : "";
    return { title: cluster.name, imageSrc: image.replace(/^http:\/\//i, "https://"), specs };
  }

  function appendDetailColumn(table, profiles, labels, onClick) {
    const headRow = table.querySelector("tr:first-child");
    if (!headRow) return;
    if (!headRow.querySelector(".reskin-hw-detail-head")) {
      const head = document.createElement("th");
      head.className = "reskin-hw-detail-head";
      head.textContent = labels.detail;
      headRow.appendChild(head);
    }

    dataRows(table).forEach((row) => {
      if (row.querySelector(".reskin-hw-detail-cell")) return;
      const cluster = findCluster(row);
      if (!cluster || !profiles.has(cluster.key)) return;

      const button = document.createElement("button");
      button.type = "button";
      button.className = "btn btn-sm btn-outline-secondary reskin-hw-detail-btn";
      button.textContent = labels.detail;
      button.setAttribute("aria-label", labels.detailAriaPrefix + cluster.name);
      button.addEventListener("click", () => onClick(cluster.key, button));

      const cell = document.createElement("td");
      cell.className = "reskin-hw-detail-cell";
      cell.appendChild(button);
      row.appendChild(cell);
    });
  }

  function ensureDrawer(site, labels) {
    const existing = document.getElementById("reskinHardwareDrawer");
    if (existing) return existing;
    site.insertAdjacentHTML(
      "beforeend",
      `
      <div class="offcanvas offcanvas-end reskin-offcanvas reskin-hw-drawer" tabindex="-1" id="reskinHardwareDrawer" aria-labelledby="reskinHardwareDrawerLabel">
        <div class="offcanvas-header">
          <h5 class="offcanvas-title" id="reskinHardwareDrawerLabel" data-hw-drawer-title></h5>
          <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="${escapeHtml(labels.close)}"></button>
        </div>
        <div class="offcanvas-body">
          <img class="reskin-hw-drawer-image w-100" data-hw-drawer-image alt="" hidden>
          <table class="table table-sm align-middle reskin-hw-drawer-table">
            <tbody data-hw-drawer-specs></tbody>
          </table>
        </div>
      </div>`,
    );
    return document.getElementById("reskinHardwareDrawer");
  }

  // Fills the drawer and opens it; focus returns to the Detail button when it closes.
  function createDrawer(drawer, labels) {
    const offcanvas = window.bootstrap.Offcanvas.getOrCreateInstance(drawer);
    const title = drawer.querySelector("[data-hw-drawer-title]");
    const image = drawer.querySelector("[data-hw-drawer-image]");
    const specs = drawer.querySelector("[data-hw-drawer-specs]");
    const hideImage = () => {
      image.hidden = true;
      image.removeAttribute("src");
      image.alt = "";
    };
    image.addEventListener("error", hideImage);

    let opener = null;
    drawer.addEventListener("hidden.bs.offcanvas", () => {
      if (opener && opener.isConnected && !opener.disabled && opener.getClientRects().length) opener.focus();
      opener = null;
    });

    return {
      show(profile, button) {
        if (!profile) return;
        opener = button;
        title.textContent = profile.title;
        if (profile.imageSrc) {
          image.src = profile.imageSrc;
          image.alt = profile.title;
          image.hidden = false;
        } else {
          hideImage();
        }
        specs.innerHTML =
          profile.specs.length === 0
            ? `<tr><th scope="row">Info</th><td>${escapeHtml(labels.empty)}</td></tr>`
            : profile.specs
                .map((spec) => `<tr><th scope="row">${escapeHtml(spec.label)}</th><td>${spec.valueHtml}</td></tr>`)
                .join("");
        offcanvas.show();
      },
    };
  }

  function normalize(text) {
    return (text || "").trim().toLowerCase().replace(/\s+/g, " ");
  }

  function stripYear(key) {
    return key.replace(/\s*\(\d{4}\)$/, "").trim();
  }

  function escapeHtml(value) {
    return String(value == null ? "" : value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }
})();
