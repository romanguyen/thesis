#!/usr/bin/env node
/** Browser-free transport/lifecycle regressions; executable fixtures stay disposable. */
import assert from "node:assert/strict";
import { execFileSync, spawnSync } from "node:child_process";
import { chmodSync, existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { delimiter, join } from "node:path";
import { fileURLToPath } from "node:url";
import { createBrowserDriver, localWikiBase, wikiUrl, settlePage, runBrowserReport } from "./browser-support.mjs";

const directory = mkdtempSync(join(tmpdir(), "reskin-browser-transport-"));
const calls = [];
let tests = 0;
async function test(name, work) {
  try { await work(); tests++; }
  catch (error) { throw new Error(name, { cause: error }); }
}
const ok = data => JSON.stringify({ success: true, data });
const stub = (...args) => { calls.push(args); return ok({ result: "evaluated" }); };
try {
  await test("configurable transport and lazy construction", () => {
    calls.length = 0;
    const driver = createBrowserDriver({ session: "fixture-a", executable: "fixture-cli", timeout: 1234, maxBuffer: 4321, transport: stub, processOptions: { cwd: directory } });
    driver.close(); assert.equal(calls.length, 0);
    assert.equal(driver.evaluate("1+1"), "evaluated");
    assert.deepEqual(calls[0], ["fixture-cli", ["--session", "fixture-a", "--json", "eval", "1+1"], { cwd: directory, encoding: "utf8", timeout: 1234, maxBuffer: 4321 }]);
    driver.close(); driver.close(); assert.equal(calls.length, 2);
  });
  await test("separate clients never share an implicit session", () => {
    const a = createBrowserDriver({ prefix: "fixture", transport: stub }), b = createBrowserDriver({ prefix: "fixture", transport: stub });
    assert.notEqual(a.session, b.session); assert.match(a.session, /^fixture-/);
  });
  await test("function evaluation retains names and safely serializes arguments", () => {
    calls.length = 0;
    const driver = createBrowserDriver({ transport: stub });
    function namedProbe(value) { return value; }
    const value = 'quotes " and\nnewlines';
    driver.evaluate(namedProbe, value, undefined, { value: false });
    const source = calls[0][1].at(-1);
    assert.ok(source.includes("namedProbe")); assert.equal(eval(source), value);
    assert.throws(() => driver.evaluate(42), TypeError);
  });
  await test("void eval responses remain supported", () => {
    const driver = createBrowserDriver({ transport: () => ok({}) });
    assert.equal(driver.evaluate("void 0"), undefined);
  });
  await test("malformed eval data cannot resemble a legitimate void result", () => {
    for (const data of [null, false, "value", []]) {
      const driver = createBrowserDriver({ transport: () => ok(data) });
      assert.throws(() => driver.evaluate("void 0"), error => error.kind === "protocol");
    }
  });
  for (const [response, kind] of [
    ["not JSON", "json"], ["null", "protocol"], ["[]", "protocol"], ['{"success":1}', "protocol"],
    ['{"success":true}', "protocol"], ['{"success":false,"error":"native failure"}', "command"],
  ]) await test(`fail closed on ${response}`, () => {
    const driver = createBrowserDriver({ transport: () => response });
    assert.throws(() => driver.browser("open", "http://localhost"), error => error.kind === kind);
  });
  await test("nonzero process output cannot pass as a successful envelope", () => {
    const driver = createBrowserDriver({ transport: () => { throw Object.assign(new Error("SENSITIVE_EVAL_SOURCE"), { status: 23, stdout: ok({ result: true }) }); } });
    assert.throws(() => driver.evaluate("SENSITIVE_EVAL_SOURCE"), error => error.kind === "process" && error.cause.status === 23 && !error.message.includes("SENSITIVE_EVAL_SOURCE"));
  });
  await test("process error preserves structured CLI diagnosis, not command payload", () => {
    const driver = createBrowserDriver({ transport: () => { throw Object.assign(new Error("SENSITIVE_SOURCE"), { code: "ETIMEDOUT", stdout: '{"success":false,"error":"native diagnosis"}' }); } });
    assert.throws(() => driver.browser("eval", "SENSITIVE_SOURCE"), error => error.message.includes("ETIMEDOUT") && error.message.includes("native diagnosis") && !JSON.stringify(error).includes("SENSITIVE_SOURCE"));
  });
  for (const options of [{ session: "" }, { timeout: 0 }, { maxBuffer: -1 }, { transport: 1 }]) {
    await test("invalid transport options", () => assert.throws(() => createBrowserDriver(options), TypeError));
  }
  await test("safe installation-relative URL policy", () => {
    for (const origin of ["http://localhost:8090/wiki", "http://127.0.0.1:8090/wiki/", "https://[::1]:8443/wiki/"]) {
      const base = localWikiBase(origin), url = new URL(wikiUrl(base, "en:faq:start", { layout: "top", q: 'a & b"', article: "článek" }));
      assert.equal(url.pathname, "/wiki/doku.php"); assert.equal(url.searchParams.get("q"), 'a & b"'); assert.equal(url.searchParams.get("article"), "článek");
    }
    assert.equal(new URL(wikiUrl(localWikiBase("http://localhost"), "cs:start")).searchParams.has("layout"), false);
    assert.throws(() => wikiUrl("https://example.test/", "cs:start"));
    for (const origin of ["https://example.test/", "file://localhost/wiki", "http://user:pass@localhost/", "http://localhost/?q=x", "http://localhost/#fragment"]) assert.throws(() => localWikiBase(origin));
  });
  await test("settling keeps each motion/ready/pointer policy explicit", () => {
    const commands = [], browser = (...args) => commands.push(args);
    settlePage(browser);
    assert.deepEqual(commands, [["wait", "--load", "networkidle"], ["wait", "--fn", 'document.fonts.status === "loaded"']]);
    commands.length = 0;
    settlePage(browser, { ready: "!!window.bootstrap", motion: "freeze", neutralPointer: true, freezeScroll: true, resetScroll: true });
    assert.deepEqual(commands.slice(0, 3), [["wait", "--load", "networkidle"], ["wait", "--fn", "!!window.bootstrap"], ["mouse", "move", "0", "0"]]);
    assert.match(commands[3][1], /\}\)\(true,true\)$/);
    commands.length = 0; settlePage(browser, { motion: "freeze" }); assert.match(commands[2][1], /\}\)\(false,false\)$/);
    assert.throws(() => settlePage(browser, { motion: "unknown" }));
  });
  await test("partial report preserves primary and every cleanup error", async () => {
    const primary = new Error("primary"), report = { cases: ["completed-case"] }, file = join(directory, "partial.json");
    let closed = false;
    await assert.rejects(runBrowserReport({ report, file, driver: { close() { closed = true; throw Error("close failed"); } }, beforeClose() { throw Error("socket failed"); } }, () => { throw primary; }), error => error === primary);
    const saved = JSON.parse(readFileSync(file));
    assert.equal(closed, true); assert.equal(saved.failure, "primary"); assert.equal(saved.status, "failed"); assert.deepEqual(saved.cases, ["completed-case"]); assert.match(saved.cleanupFailure, /socket failed; close failed/);
  });
  await test("successful and cleanup-only report outcomes", async () => {
    const file = join(directory, "success.json"), report = { status: "running" };
    assert.equal(await runBrowserReport({ report, file, driver: { close() {} } }, () => 42), 42);
    assert.equal(JSON.parse(readFileSync(file)).status, "passed");
    await assert.rejects(runBrowserReport({ report, file, driver: { close() { throw Error("only cleanup"); } } }, () => {}), /only cleanup/);
    assert.equal(JSON.parse(readFileSync(file)).status, "failed");
  });
  await test("report write failure cannot hide the primary error", async () => {
    const primary = new Error("original"), report = {}; let closed = false, warned = "";
    const previous = console.error; console.error = value => { warned = value; };
    try {
      await assert.rejects(runBrowserReport({ report, file: "unused", driver: { close() { closed = true; } }, write() { throw Error("disk failed"); } }, () => { throw primary; }), error => error === primary);
    } finally { console.error = previous; }
    assert.equal(closed, true); assert.match(warned, /disk failed/); assert.equal(report.reportFailure, "disk failed");
  });
  await test("write-only failure rejects otherwise successful work after cleanup", async () => {
    const report = {}; let closed = false;
    await assert.rejects(runBrowserReport({ report, file: "unused", driver: { close() { closed = true; } }, write() { throw Error("disk failed"); } }, () => 42), /disk failed/);
    assert.equal(closed, true); assert.equal(report.status, "failed"); assert.equal(report.reportFailure, "disk failed");
  });

  const executable = join(directory, "agent-browser"), log = join(directory, "calls.jsonl");
  writeFileSync(executable, `#!${process.execPath}
const fs = require('node:fs');
const args = process.argv.slice(2), command = args[3];
if (process.env.FAKE_BROWSER_LOG) fs.appendFileSync(process.env.FAKE_BROWSER_LOG, JSON.stringify(args) + '\\n');
if (command === 'timeout') { setTimeout(() => {}, 2000); }
else if (command === 'buffer') { process.stdout.write('x'.repeat(8192)); }
else if (process.env.FAKE_BROWSER_FAIL || (process.env.FAKE_BROWSER_MIDCASE && (command === 'close' || (command === 'set' && args[5] === '768')))) {
  console.log(JSON.stringify({ success: false, error: command === 'close' ? 'cleanup-close-failure' : 'primary-open-failure' }));
  process.exit(command === 'close' ? 24 : 23);
} else {
  const result = command === 'eval' && args[4].includes('function measureLayout')
    ? { language: 'en', theme: 'light', viewport: [767, 900], elements: {} }
    : command === 'eval' && process.env.FAKE_BROWSER_SCENARIO && args[4] === 'document.documentElement.lang' ? 'en' : 'stub';
  console.log(JSON.stringify({ success: true, data: command === 'errors' ? { errors: [] } : { result } }));
}
`);
  chmodSync(executable, 0o700);
  const environment = { ...process.env, PATH: directory + delimiter + process.env.PATH, FAKE_BROWSER_LOG: log };
  await test("actual import and construction do not invoke the executable", () => {
    const helper = new URL("./browser-support.mjs", import.meta.url).href;
    execFileSync(process.execPath, ["--input-type=module", "-e", `const m=await import(${JSON.stringify(helper)});m.createBrowserDriver();`], { env: environment });
    assert.equal(existsSync(log), false);
  });
  await test("real process timeout/missing executable/output buffer failures", () => {
    const driver = createBrowserDriver({ executable, timeout: 1000 });
    assert.throws(() => driver.browser("timeout"), error => error.kind === "process" && error.cause.code === "ETIMEDOUT"); driver.close();
    const small = createBrowserDriver({ executable, maxBuffer: 128 });
    assert.throws(() => small.browser("buffer"), error => error.kind === "process" && error.cause.code === "ENOBUFS"); small.close();
    assert.throws(() => createBrowserDriver({ executable: join(directory, "missing") }).browser("open"), error => error.cause.code === "ENOENT");
  });
  for (const [name, reportName] of [
    ["capture-browser", "browser"], ["capture-layout", "layout"], ["check-smoke", "smoke"],
    ["check-integration", "integration"], ["check-modes", "modes"], ["check-hardware", "hardware"],
  ]) await test(`${name}: actual CLI saves failures and closes the failed-start session`, () => {
    const target = join(directory, name), driver = fileURLToPath(new URL(`./${name}.mjs`, import.meta.url));
    const result = spawnSync(process.execPath, [driver, "http://127.0.0.1:8090", target], { env: { ...environment, FAKE_BROWSER_FAIL: "1" }, encoding: "utf8" });
    assert.equal(result.status, 1); assert.match(result.stderr, /primary-open-failure/);
    const report = JSON.parse(readFileSync(join(target, `${reportName}-report.json`)));
    assert.equal(report.status, "failed"); assert.match(report.failure, /primary-open-failure/); assert.match(report.cleanupFailure, /cleanup-close-failure/);
    const commands = readFileSync(log, "utf8").trim().split("\n").map(line => JSON.parse(line));
    const session = commands.at(-1)[1], own = commands.filter(command => command[1] === session);
    assert.equal(own.length, 2); assert.equal(own[0][0], "--session"); assert.equal(own[1][3], "close");
  });
  await test("smoke explicit scenario selects one declared width/theme and rejects invalid or duplicate inputs", () => {
    const driver = fileURLToPath(new URL("./check-smoke.mjs", import.meta.url));
    const target = join(directory, "scenario");
    const result = spawnSync(process.execPath, [driver, "http://127.0.0.1:8090", target, "--feature=search", "--language=en", "--scenario=1440:dark"], {
      env: { ...environment, FAKE_BROWSER_SCENARIO: "1" }, encoding: "utf8",
    });
    assert.equal(result.status, 0, result.stderr);
    const report = JSON.parse(readFileSync(join(target, "smoke-report.json")));
    assert.equal(report.cases.length, 1);
    assert.equal(report.cases[0].width, 1440); assert.equal(report.cases[0].theme, "dark");
    for (const args of [["--scenario=1366:light"], ["--scenario=320:unknown"], ["--scenario=320:light", "--scenario=390:dark"]]) {
      const invalid = spawnSync(process.execPath, [driver, "http://127.0.0.1:8090", target, ...args], { env: environment, encoding: "utf8" });
      assert.equal(invalid.status, 1); assert.match(invalid.stderr, /scenario/i);
    }
  });
  await test("actual CLI mid-run failure retains completed case and original error", () => {
    const target = join(directory, "mid-case"), driver = fileURLToPath(new URL("./capture-layout.mjs", import.meta.url));
    const result = spawnSync(process.execPath, [driver, "http://127.0.0.1:8090", target, "--layout=top", "--language=en", "--theme=light"], {
      env: { ...environment, FAKE_BROWSER_MIDCASE: "1" }, encoding: "utf8",
    });
    assert.equal(result.status, 1);
    const report = JSON.parse(readFileSync(join(target, "layout-report.json")));
    assert.equal(report.cases.length, 1); assert.deepEqual(report.cases[0].viewport, [767, 900]);
    assert.match(report.failure, /primary-open-failure/); assert.match(report.cleanupFailure, /cleanup-close-failure/);
  });
  console.log(`Browser mechanics regressions passed: ${tests} tests, including six real driver CLIs with a disposable executable.`);
} finally {
  rmSync(directory, { recursive: true });
}
