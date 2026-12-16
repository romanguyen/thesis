#!/usr/bin/env node
/** Compare recorded browser behavior and PNG bytes without a new dependency. */
import { createHash } from "node:crypto";
import { readFileSync, writeFileSync } from "node:fs";
import { dirname, resolve } from "node:path";

const [baselineFile, candidateFile] = process.argv.slice(2);
if (!baselineFile || !candidateFile) {
  console.error("Usage: node lib/tpl/reskin/tests/compare-browser.mjs <baseline-report.json> <candidate-report.json>");
  process.exit(1);
}
const baseline = JSON.parse(readFileSync(baselineFile, "utf8"));
const candidate = JSON.parse(readFileSync(candidateFile, "utf8"));
const fields = [
  "url", "title", "language", "theme", "viewport", "siteClasses", "horizontalOverflow",
  "firstHeading", "tocVisible", "pageTools", "archiveCards", "projectCards",
  "hardwareButtons", "updates", "headings", "languageTargets", "alternateTargets", "activeTop",
  "activeSidebar", "overflowVisible", "overflowLinks", "sidebarTriggerVisible", "css", "scripts",
  "errors", "console",
];
const key = c => JSON.stringify([c.name, c.viewport, c.theme]);
const baselineCases = new Map(baseline.cases.map(c => [key(c), c]));
const candidateCases = new Map(candidate.cases.map(c => [key(c), c]));
const result = { baselineFile, candidateFile, matchedCases: 0, missingCases: [], extraCases: [], stateDifferences: [], interactionDifferences: [], redirectDifferences: [], identicalScreenshots: [], changedScreenshots: [] };

function normalize(value, report) {
  if (typeof value === "string") {
    if (/^https?:\/\//.test(value)) {
      const url = new URL(value);
      if (url.origin === new URL(report.baseUrl).origin) {
        url.searchParams.delete("tseed"); // DokuWiki's asset cache seed is not behavior.
        url.searchParams.sort();
        return url.pathname + url.search + url.hash;
      }
      return url.href;
    }
    return value.replace(/\s+/g, " ").trim(); // HTML indentation is not rendered text.
  }
  if (Array.isArray(value)) return value.map(v => normalize(v, report));
  if (value && typeof value === "object") {
    return Object.fromEntries(Object.keys(value).sort().map(k => [k, normalize(value[k], report)]));
  }
  return value;
}
function same(a, b) {
  return JSON.stringify(normalize(a, baseline)) === JSON.stringify(normalize(b, candidate));
}
function digest(file) {
  return createHash("sha256").update(readFileSync(file)).digest("hex");
}
for (const [caseKey, before] of baselineCases) {
  const after = candidateCases.get(caseKey);
  if (!after) {
    result.missingCases.push(caseKey);
    continue;
  }
  result.matchedCases++;
  for (const field of fields) {
    if (!same(before[field], after[field])) {
      result.stateDifferences.push({ case: caseKey, field, before: before[field], after: after[field] });
    }
  }
  if (before.screenshot && after.screenshot) {
    const beforeFile = resolve(dirname(baselineFile), before.screenshot);
    const afterFile = resolve(dirname(candidateFile), after.screenshot);
    const target = digest(beforeFile) === digest(afterFile) ? result.identicalScreenshots : result.changedScreenshots;
    target.push(after.screenshot);
  }
}
for (const caseKey of candidateCases.keys()) {
  if (!baselineCases.has(caseKey)) result.extraCases.push(caseKey);
}
if (!same(baseline.interactions, candidate.interactions)) {
  result.interactionDifferences.push({ before: baseline.interactions, after: candidate.interactions });
}
if (!same(baseline.redirects, candidate.redirects)) {
  result.redirectDifferences.push({ before: baseline.redirects, after: candidate.redirects });
}
writeFileSync(resolve(dirname(candidateFile), "comparison.json"), JSON.stringify(result, null, 2) + "\n");
console.log(JSON.stringify({
  matchedCases: result.matchedCases,
  missingCases: result.missingCases.length,
  extraCases: result.extraCases.length,
  stateDifferences: result.stateDifferences.length,
  interactionDifferences: result.interactionDifferences.length,
  redirectDifferences: result.redirectDifferences.length,
  identicalScreenshots: result.identicalScreenshots.length,
  changedScreenshots: result.changedScreenshots,
}, null, 2));
// PNG differences require visual review; they can be hover or other capture noise.
if (result.missingCases.length || result.extraCases.length || result.stateDifferences.length || result.interactionDifferences.length || result.redirectDifferences.length) process.exitCode = 1;
