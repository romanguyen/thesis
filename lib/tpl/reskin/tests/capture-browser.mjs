#!/usr/bin/env node
/** Explicitly invoked visual baseline capture; requires the agent-browser CLI. */
import { mkdirSync, readFileSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";
import { captureFilters, openNavigation, closeNavigation, toggleMobileTheme, createBrowserDriver, driverCli, wikiUrl, settlePage, runBrowserReport } from "./browser-support.mjs";

if (process.argv[2] === "--summary" && process.argv[3]) {
  const report = JSON.parse(readFileSync(process.argv[3], "utf8"));
  console.log(JSON.stringify({
    capturedAt: report.capturedAt,
    pages: report.cases.length,
    screenshots: report.cases.filter(c => c.screenshot).length,
    articleIds: report.articleIds,
    redirects: report.redirects,
    interactions: report.interactions,
    pageErrors: report.cases.filter(c => c.errors?.errors?.length).map(c => ({name:c.name, errors:c.errors})),
    consoleMessages: report.cases.filter(c => c.console?.messages?.length).map(c => ({name:c.name, console:c.console})),
    overflow: report.cases.filter(c => c.horizontalOverflow).map(c => ({name:c.name, viewport:c.viewport})),
    missingImages: report.cases.filter(c => c.missingImages?.some(Boolean)).map(c => ({name:c.name, viewport:c.viewport, images:c.missingImages.filter(Boolean)})),
    representativeStates: report.cases.filter(c => !c.screenshot || (c.name.startsWith("archive-") || c.name.startsWith("article-")) && c.viewport[0] === 1366).map(c => ({name:c.name,title:c.title,archiveCards:c.archiveCards,detailArticles:c.detailArticles,pageTools:c.pageTools,tocVisible:c.tocVisible})),
  }, null, 2));
  process.exit(0);
}
const { baseUrl, base: origin, output, args: filterArgs } = driverCli("node lib/tpl/reskin/tests/capture-browser.mjs http://127.0.0.1:8090 <output-dir>");
const filters = captureFilters(filterArgs);
const screenshots = resolve(output, "screenshots");
mkdirSync(screenshots, { recursive: true });
const driver = createBrowserDriver({ prefix: "reskin-capture", maxBuffer: 4 * 1024 * 1024 });
const { browser, evaluate } = driver;
const report = { capturedAt: new Date().toISOString(), baseUrl, filters, viewportHeight: 900, cases: [], interactions: [], redirects: [] };

function url(id, layout, params = {}) {
  return wikiUrl(origin, id, { ...(layout && layout !== "top" ? { layout } : {}), ...params });
}
function settle(options) {
  settlePage(browser, options);
}
function measurePage() {
  const visible = n => !!n && n.getClientRects().length > 0 && getComputedStyle(n).visibility !== "hidden";
  const site = document.getElementById("dokuwiki__site");
  const heading = document.querySelector(".reskin-page h1");
  return {
    url: location.href, title: document.title, language: document.documentElement.lang,
    theme: document.documentElement.dataset.bsTheme || "light", browser: navigator.userAgent,
    viewport: [innerWidth, innerHeight], siteClasses: site?.className,
    horizontalOverflow: document.documentElement.scrollWidth > innerWidth,
    clippedHeaderControls: [...document.querySelectorAll(".reskin-header-actions a,.reskin-header-actions button")]
      .filter(n=>visible(n) && (n.getBoundingClientRect().right>innerWidth+1 || n.getBoundingClientRect().left<-1))
      .map(n=>({label:n.title || n.textContent.trim(),left:n.getBoundingClientRect().left,right:n.getBoundingClientRect().right})),
    fonts: document.fonts.status, firstHeading: heading?.textContent.trim(),
    tocVisible: visible(document.querySelector(".reskin-page-toc")),
    pageTools: document.querySelectorAll(".reskin-pagetools").length,
    archiveCards: document.querySelectorAll(".reskin-news-article--archive").length,
    projectCards: document.querySelectorAll(".reskin-project-card").length,
    hardwareButtons: document.querySelectorAll(".reskin-hw-detail-btn").length,
    updates: [...document.querySelectorAll(".reskin-update-card")].map(n => ({
      title: n.querySelector("h2")?.textContent.trim(),
      items: [...n.querySelectorAll(".reskin-update-list a")].map(a => ({text:a.textContent.trim(),href:a.href}))
    })),
    headings: [...document.querySelectorAll(".reskin-page h1,.reskin-page h2")].map(n => ({id:n.id,text:n.textContent.trim()})),
    languageTargets: [...document.querySelectorAll(".reskin-lang-btn")].map(n => ({language:n.lang,href:n.href,current:n.getAttribute("aria-current")})),
    alternateTargets: [...document.querySelectorAll("link[hreflang]")].map(n => ({language:n.hreflang,href:n.href})),
    activeTop: [...document.querySelectorAll(".reskin-topnav a.is-active")].map(n=>n.textContent.trim()),
    activeSidebar: [...document.querySelectorAll(".reskin-nav-tree a.is-active")].map(n=>n.textContent.trim()),
    overflowVisible: visible(document.querySelector("[data-topnav-more]")),
    overflowLinks: document.querySelectorAll("[data-topnav-more-menu] a").length,
    sidebarTriggerVisible: visible(document.querySelector("[data-header-menu]")),
    css: [...document.querySelectorAll("link[rel=stylesheet]")].map(n=>n.href),
    scripts: [...document.scripts].filter(n=>n.src).map(n=>n.src),
    missingImages: [...document.images].filter(n=>n.complete && n.naturalWidth===0 && n.currentSrc && visible(n)).map(n=>n.src),
    resources: performance.getEntriesByType("resource").filter(n=>n.name.startsWith(location.origin)).map(n=>({url:n.name,status:n.responseStatus}))
  };
}

function capture(name, target, width, theme) {
  browser("set", "viewport", String(width), "900", "1");
  browser("storage", "local", "set", "reskin-theme", theme);
  browser("errors", "--clear");
  browser("console", "--clear");
  browser("open", target);
  settle({ motion: "freeze", freezeScroll: true, resetScroll: true });
  const file = `${name}-${theme}-${width}.png`;
  browser("screenshot", resolve(screenshots, file));
  const state = evaluate(measurePage);
  report.cases.push({ name, requestedUrl: target, screenshot: `screenshots/${file}`, ...state, errors: browser("errors"), console: browser("console") });
  writeFileSync(resolve(output, "browser-report.json"), JSON.stringify(report, null, 2) + "\n");
  console.log(`Captured ${file}`);
}

await runBrowserReport({ driver, report, file: resolve(output, "browser-report.json") }, async () => {
  browser("open", url("cs:start", "top"));
  settle();
  const articleIds = {};
  for (const language of filters.languages) {
    browser("open", url(`${language}:news:start`, "top"));
    settle();
    articleIds[language] = evaluate('new URL(document.querySelector(".reskin-news-heading-link").href).searchParams.get("id")');
  }
  report.articleIds = articleIds;
  for (const language of filters.languages) {
    for (const layout of filters.layouts) {
      for (const theme of filters.themes) {
        for (const width of [390, 900, 1366]) {
          capture(`home-${language}-${layout}`, url(`${language}:start`, layout), width, theme);
        }
      }
      for (const [page, id, params] of [
        ["archive", `${language}:news:start`, {}],
        ["article", articleIds[language], {}],
        ["projects", `${language}:projekty:start`, {}],
        ["hardware", `${language}:resources:hardware:start`, {}],
        ["faq", `${language}:faq:start`, {}],
      ]) {
        if (filters.themes.includes("light")) capture(`${page}-${language}-${layout}`, url(id, layout, params), 1366, "light");
        if (filters.themes.includes("dark")) capture(`${page}-${language}-${layout}`, url(id, layout, params), 390, "dark");
      }
      browser("set", "viewport", "390", "900", "1");
      browser("storage", "local", "set", "reskin-theme", "light");
      browser("open", url(`${language}:start`, layout));
      settle();
      toggleMobileTheme(browser, layout);
      browser("reload");
      settle();
      const interaction = { language, layout, persistedTheme: evaluate('document.documentElement.dataset.bsTheme') };
      browser("click", "[data-search-open]");
      interaction.searchOpen = evaluate('({open:document.body.classList.contains("reskin-search-open"),focused:document.activeElement?.name})');
      browser("press", "Escape");
      interaction.searchClosed = evaluate('!document.body.classList.contains("reskin-search-open")');
      // Motion is preserved here, so the buttons slide (0.45s): record the strip's position once the slide is over.
      const storyScroll = 'document.querySelector(".reskin-story-viewport")?.scrollLeft';
      const clickStory = (selector) => {
        browser("click", selector);
        return evaluate(`new Promise(r=>setTimeout(()=>r(${storyScroll}),700))`);
      };
      interaction.sliderBefore = evaluate(storyScroll);
      if (evaluate('!!document.querySelector("[data-story-next]:not(:disabled)")')) {
        interaction.sliderAfter = clickStory("[data-story-next]");
        interaction.sliderReturned = clickStory("[data-story-prev]");
      }
      if (openNavigation(browser, layout)) {
        interaction.offcanvasOpened = true;
        closeNavigation(browser);
        interaction.offcanvasClosed = true;
      }
      browser("open", url(`${language}:resources:hardware:start`, layout));
      settle();
      if (evaluate('!!document.querySelector(".reskin-hw-detail-btn")')) {
        browser("click", ".reskin-hw-detail-btn >> nth=0");
        browser("wait", "--fn", 'document.getElementById("reskinHardwareDrawer").classList.contains("show")');
        interaction.hardware = evaluate('({title:document.querySelector("[data-hw-drawer-title]").textContent,rows:document.querySelectorAll("[data-hw-drawer-specs] tr").length})');
        browser("press", "Escape");
      }
      report.interactions.push(interaction);
    }
  }
  for (const params of [
    { id: "start" }, { id: "start", layout: "left" }, { id: "start", style: "metacentrum" },
  ]) {
    const target = new URL("doku.php", `${origin.href.replace(/\/$/, "")}/`);
    target.search = new URLSearchParams(params).toString();
    const response = await fetch(target, { redirect: "manual" });
    report.redirects.push({ url: target.href, status: response.status, location: response.headers.get("location") });
  }
  for (const [name, params] of [
    ["explicit-top", { layout: "top" }], ["invalid-layout", { layout: "unknown" }],
    ["edit", { do: "edit" }], ["revisions", { do: "revisions" }],
  ]) {
    browser("open", url("cs:faq:start", "top", params));
    settle();
    report.cases.push({ name, ...evaluate(measurePage), errors: browser("errors") });
  }
  console.log(`Saved ${report.cases.length} page records and ${report.interactions.length} interaction records to ${output}`);
});
