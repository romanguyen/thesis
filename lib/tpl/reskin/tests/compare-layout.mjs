#!/usr/bin/env node
/** Compare computed CSS/geometry evidence; no ignored appearance properties. */
import { readFileSync, writeFileSync } from "node:fs";
import { dirname, resolve } from "node:path";
const [beforeFile, afterFile] = process.argv.slice(2);
if (!beforeFile || !afterFile) {
  console.error("Usage: node lib/tpl/reskin/tests/compare-layout.mjs <before-layout-report.json> <after-layout-report.json>");
  process.exit(1);
}
const before = JSON.parse(readFileSync(beforeFile, "utf8"));
const after = JSON.parse(readFileSync(afterFile, "utf8"));
const key = c => JSON.stringify([c.name, c.language, c.layout, c.theme, c.viewport]);
const candidates = new Map(after.cases.map(c => [key(c), c]));
const result = { matchedCases: 0, missingCases: [], extraCases: [], differences: [] };
const fields = ["horizontalOverflow", "elements", "clippedHeaderControls", "failedAssets", "errors"];
for (const original of before.cases) {
  const id = key(original);
  const candidate = candidates.get(id);
  if (!candidate) { result.missingCases.push(id); continue; }
  result.matchedCases++;
  candidates.delete(id);
  for (const field of fields) {
    if (JSON.stringify(original[field]) !== JSON.stringify(candidate[field])) result.differences.push({ case: id, field, before: original[field], after: candidate[field] });
  }
}
result.extraCases = [...candidates.keys()];
writeFileSync(resolve(dirname(afterFile), "layout-comparison.json"), JSON.stringify(result, null, 2) + "\n");
console.log(JSON.stringify({ matchedCases:result.matchedCases, missingCases:result.missingCases.length, extraCases:result.extraCases.length, differences:result.differences.length }, null, 2));
if (result.missingCases.length || result.differences.length) process.exitCode = 1;
