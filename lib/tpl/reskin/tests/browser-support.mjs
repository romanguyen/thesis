/** Manual-browser mechanics only. Import/construction never launches a browser. */
import { execFileSync } from "node:child_process";
import { randomUUID } from "node:crypto";
import { mkdirSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";

const detail = value => (typeof value === "string" ? value : JSON.stringify(value) || "Unknown browser error").slice(0, 1000);

export function createBrowserDriver({
  prefix = "reskin-browser", session = `${prefix}-${process.pid}-${randomUUID().slice(0, 8)}`,
  executable = "agent-browser", timeout = 60000, maxBuffer = 4 * 1024 * 1024,
  transport = execFileSync, processOptions = {},
} = {}) {
  if (!session || typeof session !== "string" || typeof transport !== "function" ||
      !Number.isFinite(timeout) || timeout <= 0 || !Number.isFinite(maxBuffer) || maxBuffer <= 0) {
    throw new TypeError("Invalid browser transport configuration.");
  }
  let attempted = false, closed = false;
  function failure(kind, command, message, cause) {
    const error = new Error(`Browser ${command} (${session}): ${message}`, { cause });
    error.name = "BrowserDriverError";
    error.kind = kind;
    return error;
  }
  function browser(...args) {
    // Even a failed first command can have started the session daemon.
    attempted = true;
    if (args[0] !== "close") closed = false;
    let stdout;
    try {
      stdout = transport(executable, ["--session", session, "--json", ...args], {
        ...processOptions, encoding: "utf8", timeout, maxBuffer,
      });
    } catch (cause) {
      let message = cause.code || `exit ${cause.status ?? "unknown"}${cause.signal ? `/${cause.signal}` : ""}`;
      // execFileSync throws on nonzero exits even when the CLI returned useful JSON.
      // Never include its full command/error.message: eval payloads can be enormous.
      try { const result = JSON.parse(String(cause.stdout)); if (result.error) message += `: ${detail(result.error)}`; }
      catch { if (cause.stderr) message += `: ${detail(String(cause.stderr).trim())}`; }
      throw failure("process", args[0], message, { code: cause.code, status: cause.status, signal: cause.signal });
    }
    let response;
    try { response = JSON.parse(String(stdout)); }
    catch { throw failure("json", args[0], "invalid JSON response"); }
    if (!response || typeof response !== "object" || Array.isArray(response) || typeof response.success !== "boolean") {
      throw failure("protocol", args[0], "invalid response envelope");
    }
    if (!response.success) throw failure("command", args[0], detail(response.error));
    if (!Object.hasOwn(response, "data")) throw failure("protocol", args[0], "successful response has no data");
    return response.data;
  }
  function evaluate(source, ...args) {
    if (typeof source === "function") source = `(${source.toString()})(${args.map(value => JSON.stringify(value) ?? "undefined").join(",")})`;
    if (typeof source !== "string") throw new TypeError("Browser evaluation requires a string or function.");
    const data = browser("eval", source);
    // Side-effect-only evaluations legitimately have an undefined result.
    if (!data || typeof data !== "object" || Array.isArray(data)) throw failure("protocol", "eval", "invalid evaluation data");
    return data.result;
  }
  function close() {
    if (!attempted || closed) return;
    browser("close");
    closed = true;
  }
  return { browser, evaluate, close, session };
}

/** Driver CLI start: `<local-url> <output-dir> [args...]`; prints usage and exits 1 when either is missing. */
export function driverCli(usage) {
  const [baseUrl, outputDirectory, ...args] = process.argv.slice(2);
  if (!baseUrl || !outputDirectory) {
    console.error(`Usage: ${usage}`);
    process.exit(1);
  }
  const base = localWikiBase(baseUrl);
  const output = resolve(outputDirectory);
  mkdirSync(output, { recursive: true });
  return { baseUrl, base, output, args };
}

/** Counting assertion on report[key]; a failure throws, with an optional per-case prefix. */
export function createChecker(report, key = "assertions", prefix = () => "") {
  return (condition, label) => {
    report[key]++;
    if (!condition) throw new Error(prefix() + label);
  };
}

export function localWikiBase(value) {
  const base = new URL(value);
  if (!["http:", "https:"].includes(base.protocol) || !["localhost", "127.0.0.1", "[::1]"].includes(base.hostname) ||
      base.username || base.password || base.search || base.hash) {
    throw new Error("Use a loopback HTTP(S) wiki base without credentials, query or fragment.");
  }
  if (!base.pathname.endsWith("/")) base.pathname += "/";
  return base;
}

/**
 * Callers retain their own default/explicit layout and parameter precedence policy.
 * Filters name the rendered frame (top|left|metacentrum); the MetaCentrum frame is requested as style=metacentrum.
 */
export function wikiUrl(base, id, params = {}) {
  const url = new URL("doku.php", localWikiBase(base));
  url.searchParams.set("id", id);
  for (const [key, value] of Object.entries(params)) {
    if (key === "layout" && value === "metacentrum") url.searchParams.set("style", "metacentrum");
    else url.searchParams.set(key, value);
  }
  return url.href;
}

function freezeMotion(scrollBehavior, resetScroll) {
  const style = document.createElement("style");
  style.textContent = "*,*::before,*::after{animation:none!important;transition:none!important" +
    (scrollBehavior ? ";scroll-behavior:auto!important" : "") + "}";
  document.head.append(style);
  if (resetScroll) scrollTo(0, 0);
}

export function settlePage(browser, {
  ready = 'document.fonts.status === "loaded"', motion = "preserve",
  freezeScroll = false, resetScroll = false, neutralPointer = false,
} = {}) {
  if (!["preserve", "freeze"].includes(motion)) throw new Error(`Unknown motion policy: ${motion}`);
  browser("wait", "--load", "networkidle");
  browser("wait", "--fn", ready);
  if (neutralPointer) browser("mouse", "move", "0", "0");
  if (motion === "freeze") browser("eval", `(${freezeMotion.toString()})(${JSON.stringify(freezeScroll)},${JSON.stringify(resetScroll)})`);
}

/** Save partial scope after cleanup, and never replace a primary failure with cleanup. */
export async function runBrowserReport({ driver, report, file, beforeClose = () => {}, write = writeFileSync }, work) {
  let result, failure;
  try {
    result = await work();
    if (!report.status || report.status === "running") report.status = "passed";
  } catch (error) {
    failure = error;
    report.status = "failed";
    report.failure = error.message;
  }
  for (const cleanup of [beforeClose, () => driver.close()]) {
    try { await cleanup(); }
    catch (error) {
      report.status = "failed";
      report.cleanupFailure = [report.cleanupFailure, error.message].filter(Boolean).join("; ");
      failure ??= error;
    }
  }
  try { write(file, JSON.stringify(report, null, 2) + "\n"); }
  catch (error) {
    report.status = "failed";
    report.reportFailure = error.message;
    if (!failure) failure = error;
    else console.error(`Unable to save partial browser report: ${error.message}`);
  }
  if (failure) throw failure;
  return result;
}

export function captureFilters(args) {
  const allowed = { layout: ["top", "left", "metacentrum"], language: ["cs", "en"], theme: ["light", "dark"] };
  const selected = {};
  for (const arg of args) {
    const match = /^--(layout|language|theme)=(.+)$/.exec(arg);
    if (!match || !allowed[match[1]].includes(match[2]) || selected[match[1]]) {
      throw new Error(`Invalid or duplicate capture filter: ${arg}`);
    }
    selected[match[1]] = [match[2]];
  }
  return {
    layouts: selected.layout || allowed.layout,
    languages: selected.language || allowed.language,
    themes: selected.theme || allowed.theme,
  };
}

export function navigationSelector(layout) {
  if (layout === "top" || layout === "left") return "[data-header-menu]";
  if (layout === "metacentrum") return "mc-header .mc-header__menu-toggle";
  throw new Error(`Unknown layout: ${layout}`);
}

export function openNavigation(browser, layout) {
  const selector = navigationSelector(layout);
  browser("click", selector);
  browser("wait", "--fn", layout === "metacentrum" ? 'document.querySelector("mc-header").menuOpen' : 'document.getElementById("reskinSidebar").classList.contains("show")');
  return true;
}

export function closeNavigation(browser) {
  browser("press", "Escape");
  browser("wait", "--fn", '!document.getElementById("reskinSidebar")?.classList.contains("show")&&!document.querySelector("mc-header")?.menuOpen');
}

export function toggleMobileTheme(browser, layout) {
  if (layout === "metacentrum") return; // MetaCentrum is light only.
  // The theme node lives inside the closed native mobile drawer.
  openNavigation(browser, layout);
  browser("click", "[data-theme-toggle]");
  closeNavigation(browser);
}
