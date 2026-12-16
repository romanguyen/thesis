#!/usr/bin/env node
/** Fast, browser-free regressions for driver filters and current navigation paths. */
import assert from "node:assert/strict";
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { execFileSync, spawnSync } from "node:child_process";
import { fileURLToPath } from "node:url";
import { captureFilters, navigationSelector, openNavigation, toggleMobileTheme, wikiUrl } from "./browser-support.mjs";

assert.deepEqual(captureFilters([]), { layouts: ["top", "left", "metacentrum"], languages: ["cs", "en"], themes: ["light", "dark"] });
assert.deepEqual(captureFilters(["--layout=top", "--language=en", "--theme=dark"]), { layouts: ["top"], languages: ["en"], themes: ["dark"] });
for (const args of [["--layout=wrong"], ["--language=de"], ["--unknown=1"], ["--theme=dark", "--theme=light"]]) assert.throws(() => captureFilters(args));
assert.equal(navigationSelector("top"), "[data-header-menu]");
assert.equal(navigationSelector("left"), "[data-header-menu]");
assert.equal(navigationSelector("metacentrum"), "mc-header .mc-header__menu-toggle");
assert.throws(() => navigationSelector("wrong"));
assert.equal(wikiUrl("http://127.0.0.1:8000/", "cs:start", { layout: "metacentrum", do: "edit" }), "http://127.0.0.1:8000/doku.php?id=cs%3Astart&style=metacentrum&do=edit");
assert.equal(wikiUrl("http://127.0.0.1:8000/", "cs:start", { do: "edit", layout: "left" }), "http://127.0.0.1:8000/doku.php?id=cs%3Astart&do=edit&layout=left");
const calls = [];
const browser = (...args) => calls.push(args);
assert.equal(openNavigation(browser, "metacentrum"), true);
assert.deepEqual(calls[0], ["click", "mc-header .mc-header__menu-toggle"]);
calls.length = 0;
toggleMobileTheme(browser, "metacentrum");
assert.deepEqual(calls, [], "MetaCentrum is light only");
for (const layout of ["top", "left"]) {
  calls.length = 0;
  toggleMobileTheme(browser, layout);
  assert.deepEqual(calls.filter(call => call[0] === "click"), [["click", "[data-header-menu]"], ["click", "[data-theme-toggle]"]]);
  assert.ok(calls.some(call => call[0] === "press" && call[1] === "Escape"));
}

// Exercise the real comparator, including its formerly ignored extra-case failure.
const directory = mkdtempSync(join(tmpdir(), "reskin-comparator-"));
try {
  const baseline = { baseUrl: "http://localhost:8000", cases: [], interactions: [], redirects: [] };
  const before = join(directory, "before.json"), after = join(directory, "after.json");
  const comparator = fileURLToPath(new URL("./compare-browser.mjs", import.meta.url));
  writeFileSync(before, JSON.stringify(baseline));
  writeFileSync(after, JSON.stringify(baseline));
  execFileSync(process.execPath, [comparator, before, after]);
  writeFileSync(after, JSON.stringify({ ...baseline, cases: [{ name: "extra", viewport: [390, 900], theme: "dark" }] }));
  assert.equal(spawnSync(process.execPath, [comparator, before, after]).status, 1);
  assert.equal(JSON.parse(readFileSync(join(directory, "comparison.json"))).extraCases.length, 1);
} finally {
  rmSync(directory, { recursive: true });
}
await import("./browser-transport.test.mjs");
console.log("Browser-tool regressions passed: filters, Top/Left/Clean navigation, mobile theme lifecycle, extra-case comparison and shared mechanics.");
