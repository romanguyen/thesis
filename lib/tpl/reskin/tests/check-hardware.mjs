#!/usr/bin/env node
/** Manual real-browser hardware checks, including controlled network/DOM edge fixtures. */
import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { createBrowserDriver, createChecker, driverCli, wikiUrl, settlePage, runBrowserReport } from "./browser-support.mjs";

const { base, output } = driverCli("node lib/tpl/reskin/tests/check-hardware.mjs <local-wiki-url> <output-directory>");
const code = readFileSync(new URL("../js/hardware-drawer.js", import.meta.url), "utf8");
const encoded = Buffer.from(code).toString("base64");
const driver = createBrowserDriver({ prefix: "reskin-hardware", maxBuffer: 8 * 1024 * 1024 });
const { browser, evaluate } = driver;
const report = { checkedAt:new Date().toISOString(), checks:0, live:[], fixtures:[] };
const check = createChecker(report, "checks");
const inject = `(() => {const s=document.createElement("script");s.textContent=atob("${encoded}");document.head.append(s)})()`;
function measureHardwareState() {
  return {
    heads: document.querySelectorAll(".reskin-hw-detail-head").length,
    buttons: document.querySelectorAll(".reskin-hw-detail-btn").length,
    drawers: document.querySelectorAll("#reskinHardwareDrawer").length,
    title: document.querySelector("[data-hw-drawer-title]")?.textContent,
    specs: [...document.querySelectorAll("[data-hw-drawer-specs] tr")].map(row => [row.querySelector("th").textContent, row.querySelector("td").textContent]),
    imageHidden: document.querySelector("[data-hw-drawer-image]")?.hidden,
    imageSrc: document.querySelector("[data-hw-drawer-image]")?.getAttribute("src"),
    resourceUrls: [...document.querySelectorAll('[data-hw-drawer-specs] a[href]')].map(link => link.getAttribute('href')),
    globals: ["detectLocale", "loadHardwareCatalog", "buildSpecs", "appendDetailColumn", "ensureDrawer"].filter(key => typeof window[key] !== "undefined"),
  };
}
function open(url) {
  browser("open", url);
  settlePage(browser, { ready: "!!window.bootstrap" });
}
await runBrowserReport({ driver, report, file: resolve(output, "hardware-report.json") }, async () => {
  open(wikiUrl(base, "cs:resources:hardware:start"));
  for (const language of ["cs", "en"]) {
    for (const layout of ["top", "left", "metacentrum"]) {
      browser("set", "viewport", "390", "900", "1");
      browser("storage", "local", "set", "reskin-theme", "dark");
      open(wikiUrl(base, `${language}:resources:hardware:start`, { layout }));
      browser("wait", "--fn", 'document.getElementById("dokuwiki__site").dataset.hwDrawerState==="ready"');
      const before = evaluate(measureHardwareState);
      evaluate(inject);
      const after = evaluate(measureHardwareState);
      check(before.buttons > 0 && before.buttons === after.buttons && after.heads === 1 && after.drawers === 1, "Repeated initialization duplicates live hardware DOM");
      check(after.globals.length === 0, "Hardware helpers leaked into window");
      browser("click", ".reskin-hw-detail-btn >> nth=0");
      browser("wait", "--fn", 'document.getElementById("reskinHardwareDrawer").classList.contains("show")');
      const drawer = evaluate(measureHardwareState);
      check(drawer.title === "carex.ibot.cas.cz" && drawer.specs.length === 8, "Live profile changed from baseline");
      browser("press", "Escape");
      browser("wait", "--fn", '!document.getElementById("reskinHardwareDrawer").classList.contains("show")');
      report.live.push({language,layout,...drawer});
    }
  }

  const scenarios = [
    ["catalog", JSON.stringify({"CLUSTER.EXAMPLE.TEST":{cpu:"Catalog CPU",ram:"64 GB"}}), "Catalog CPU"],
    ["unavailable", null, "Table CPU"],
    ["malformed", "not JSON", "Table CPU"],
    ["array", "[]", "Table CPU"],
    ["invalid-image", JSON.stringify({"cluster.example.test":{imageSrc:42}}), "Table CPU"],
    ["missing-image", JSON.stringify({"cluster.example.test":{imageSrc:"data:image/png;base64,broken-image"}}), "Table CPU"],
    ["unsafe-url", JSON.stringify({"cluster.example.test":{liveUrl:"javascript:alert(document.domain)"}}), "Table CPU"],
  ];
  for (const [name, response, expectedCpu] of scenarios) {
    // Real fetch responses: data-URL source fixtures and a native missing-media 404.
    // This avoids depending on browser-driver interception for production fetch semantics.
    const url = response === null
      ? new URL("lib/exe/fetch.php?media=m5:missing-catalog.json", base).href
      : "data:application/json;base64," + Buffer.from(response).toString("base64");
    const html = `<div id="dokuwiki__site" class="reskin-site reskin-pageid-en-resources-hardware-start" data-hw-catalog-url="${url}"><div class="reskin-page"><table><tr><th>Institution</th><th>Cluster</th><th>CPU</th><th>Nodes</th></tr><tr><td>Fixture institute</td><td><a href="https://example.test/resource">Cluster.Example.Test (2024)</a></td><td>Table CPU</td><td>7</td></tr></table></div></div>`;
    evaluate(`document.body.innerHTML=${JSON.stringify(html)}`);
    evaluate(inject + ";" + inject);
    browser("wait", "--fn", 'document.getElementById("dokuwiki__site").dataset.hwDrawerState==="ready"');
    evaluate(inject);
    evaluate('(() => {const api=bootstrap.Offcanvas.getOrCreateInstance(document.getElementById("reskinHardwareDrawer"));const original=api.show.bind(api);window.__m5ShowCalls=0;api.show=function(){window.__m5ShowCalls++;return original()}})()');
    browser("click", ".reskin-hw-detail-btn");
    browser("wait", "--fn", 'document.getElementById("reskinHardwareDrawer").classList.contains("show")');
    if (name === "missing-image") browser("wait", "--fn", 'document.querySelector("[data-hw-drawer-image]").hidden && !document.querySelector("[data-hw-drawer-image]").getAttribute("src")');
    const result = evaluate(measureHardwareState);
    check(result.heads === 1 && result.buttons === 1 && result.drawers === 1, "Concurrent/repeated fixture initialization duplicates DOM");
    check(evaluate("window.__m5ShowCalls") === 1, "Duplicate click handlers invoke the drawer twice");
    check(result.specs.some(s=>s[0]==="CPU" && s[1]===expectedCpu), name + ": catalog/table CPU precedence or fallback changed: " + JSON.stringify(result.specs));
    check(result.specs.some(s=>s[0]==="nodes" && s[1]==="7"), "Native node-count fallback changed");
    check(result.globals.length === 0, "Fixture helpers leaked into window");
    if (name === "catalog") check(result.specs.some(s=>s[0]==="RAM" && s[1]==="64 GB"), "Normalized/year-suffix catalog matching failed");
    if (name === "invalid-image" || name === "missing-image") check(result.imageHidden && !result.imageSrc, "Invalid/missing image did not fall back to hidden placeholder");
    if (name === 'unsafe-url') check(result.resourceUrls.length === 0, 'Executable catalog URL must not become a drawer link');
    else check(result.resourceUrls.every(url => /^https?:\/\//i.test(url)), 'Resource links retain only HTTP(S) URLs');
    report.fixtures.push({name,...result});
    browser("press", "Escape");
    browser("wait", "--fn", '!document.getElementById("reskinHardwareDrawer").classList.contains("show")');
  }
  evaluate(`document.body.innerHTML='<div id="dokuwiki__site"><div class="reskin-page"><table><tr><th>Institution</th><th>Cluster</th><th>CPU</th><th>Nodes</th></tr><tr><td>Fixture</td><td><a href="https://example.test/">cluster.example.test</a></td><td>CPU</td><td>1</td></tr></table></div></div>';window.__hardwareBootstrap=window.bootstrap;window.bootstrap=undefined`);
  evaluate(inject + ';' + inject);
  browser('wait', '--fn', '!document.getElementById("dokuwiki__site").dataset.hwDrawerState');
  const missingBootstrap = evaluate(measureHardwareState);
  check(missingBootstrap.heads === 0 && missingBootstrap.buttons === 0 && missingBootstrap.drawers === 0, 'Missing Bootstrap leaves the native table without dead controls');
  evaluate('window.bootstrap=window.__hardwareBootstrap;delete window.__hardwareBootstrap');
  evaluate(inject);
  browser('wait', '--fn', 'document.getElementById("dokuwiki__site").dataset.hwDrawerState==="ready"');
  check(evaluate(measureHardwareState).buttons === 1, 'Hardware can initialize after Bootstrap becomes available');
  report.fixtures.push({name: 'missing-bootstrap', ...missingBootstrap});
  console.log(`Hardware browser checks passed: ${report.checks} assertions, ${report.live.length} live cases, ${report.fixtures.length} edge fixtures`);
});
