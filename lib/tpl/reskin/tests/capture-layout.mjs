#!/usr/bin/env node
/** Manual CSS breakpoint/overlay evidence, usable before and after layout extraction. */
import { writeFileSync } from "node:fs";
import { resolve } from "node:path";
import { captureFilters, openNavigation, closeNavigation, createBrowserDriver, driverCli, wikiUrl, settlePage, runBrowserReport } from "./browser-support.mjs";

const { baseUrl, base, output, args: filterArgs } = driverCli("node lib/tpl/reskin/tests/capture-layout.mjs <local-base-url> <output-directory>");
const filters = captureFilters(filterArgs);
const driver = createBrowserDriver({ prefix: "reskin-layout", maxBuffer: 8 * 1024 * 1024 });
const { browser, evaluate } = driver;
const report = { capturedAt: new Date().toISOString(), baseUrl, filters, cases: [] };
function open(language, layout, theme, width, page = "faq:start") {
  browser("set", "viewport", String(width), "900", "1");
  browser("storage", "local", "set", "reskin-theme", theme);
  browser("open", wikiUrl(base, `${language}:${page}`, layout !== "top" ? { layout } : {}));
  settlePage(browser, { motion: "freeze", neutralPointer: true });
}
function measureLayout() {
  const selectors = ["body", "#dokuwiki__site", ".reskin-header-bar", ".reskin-brand-logo--header", ".reskin-header-actions", ".reskin-content", ".reskin-page", ".reskin-article-layout", ".reskin-page-toc", ".reskin-pagetools", ".reskin-footer", "#reskinSidebar", "#reskinSidebar .reskin-nav-tree li a", ".reskin-search.is-open", ".reskin-search form.search", "#reskinHardwareDrawer", "#reskinHardwareDrawer .offcanvas-header", "#reskinHardwareDrawer .offcanvas-body", ".reskin-hw-drawer-table", ".reskin-hw-drawer-table th", ".reskin-hw-drawer-table td"];
  const properties = ["display", "position", "color", "backgroundColor", "backgroundImage", "borderColor", "borderWidth", "borderRadius", "fontFamily", "fontSize", "fontWeight", "lineHeight", "paddingTop", "paddingRight", "paddingBottom", "paddingLeft", "marginTop", "marginBottom", "width", "height", "maxWidth", "maxHeight", "boxShadow", "gridTemplateColumns", "zIndex"];
  const result = { language:document.documentElement.lang, theme:document.documentElement.dataset.bsTheme || "light", viewport:[innerWidth,innerHeight], horizontalOverflow:document.documentElement.scrollWidth>innerWidth, elements:{} };
  for (const selector of selectors) {
    const element = document.querySelector(selector);
    if (!element) continue;
    const style = getComputedStyle(element);
    const box = element.getBoundingClientRect();
    result.elements[selector] = { styles:Object.fromEntries(properties.map(p=>[p,style[p]])), bounds:[box.x,box.y,box.width,box.height], visible:element.getClientRects().length>0 && style.visibility!=="hidden" };
  }
  result.clippedHeaderControls = [...document.querySelectorAll(".reskin-header-actions a,.reskin-header-actions button")].filter(n=>n.getClientRects().length && n.getBoundingClientRect().right>innerWidth+1).map(n=>({label:n.title || n.textContent.trim(),right:n.getBoundingClientRect().right}));
  result.failedAssets = performance.getEntriesByType("resource").filter(r=>r.name.startsWith(location.origin) && r.responseStatus>=400).map(r=>r.name);
  return result;
}
function record(name, language, layout, theme, width) {
  report.cases.push({ name, layout, ...evaluate(measureLayout), errors: browser("errors") });
  writeFileSync(resolve(output, "layout-report.json"), JSON.stringify(report, null, 2) + "\n");
}
await runBrowserReport({ driver, report, file: resolve(output, "layout-report.json") }, async () => {
  browser("open", new URL("doku.php?id=cs:start", base).href);
  for (const language of filters.languages) {
    for (const layout of filters.layouts) {
      for (const theme of filters.themes) {
        for (const width of [767, 768, 991, 992, 1199, 1200]) {
          open(language, layout, theme, width);
          record("faq-breakpoint", language, layout, theme, width);
        }
        open(language, layout, theme, 390, "resources:hardware:start");
        record("hardware-mobile", language, layout, theme, 390);
        browser("click", "[data-search-open]");
        record("search-open", language, layout, theme, 390);
        browser("press", "Escape");
        if (openNavigation(browser, layout)) {
          record("navigation-open", language, layout, theme, 390);
          closeNavigation(browser);
        }
        browser("click", ".reskin-hw-detail-btn >> nth=0");
        browser("wait", "--fn", 'document.getElementById("reskinHardwareDrawer").classList.contains("show")');
        record("hardware-open", language, layout, theme, 390);
        browser("press", "Escape");
      }
    }
  }
  console.log(`Saved ${report.cases.length} breakpoint/overlay records to ${output}`);
});
