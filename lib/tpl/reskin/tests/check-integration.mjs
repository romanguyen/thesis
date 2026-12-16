#!/usr/bin/env node
/** Top page integration, transition boundaries and keyboard checks; no site writes. */
import { resolve } from 'node:path';
import { createBrowserDriver, createChecker, driverCli, wikiUrl, settlePage, runBrowserReport } from './browser-support.mjs';

const { baseUrl, base, output: outdir } = driverCli('node lib/tpl/reskin/tests/check-integration.mjs <local-url> <fresh-outdir>');
const driver = createBrowserDriver({ prefix: 'reskin-integration', maxBuffer: 5 * 1024 * 1024 });
const { browser, evaluate } = driver;
const report = { assertions: 0, pages: [], boundaries: [], keyboard: [] };
const check = createChecker(report);
function open(language, page, params = {}) {
  browser('open', wikiUrl(base, `${language}:${page}`, { layout: 'top', ...params }));
  settlePage(browser);
}
function capture(name) { browser('screenshot', resolve(outdir, `${name}.png`)); }

function measureNativePage() {
  return {
    language: document.documentElement.lang,
    theme: document.documentElement.dataset.bsTheme,
    overflow: document.documentElement.scrollWidth > innerWidth,
    content: !!document.querySelector('#reskin-main'),
    anchors: document.querySelectorAll('.reskin-page :is(h1,h2,h3)[id]').length,
  };
}

function measureBoundary() {
  const style = getComputedStyle(document.querySelector('.reskin-site'));
  return {
    overflow: document.documentElement.scrollWidth > innerWidth,
    padding: style.getPropertyValue('--reskin-container-padding').trim(),
    cardPadding: style.getPropertyValue('--reskin-card-padding').trim(),
    nav: getComputedStyle(document.querySelector('.reskin-topnav')).display,
    utilities: document.querySelectorAll('[data-theme-toggle]').length,
  };
}

// Computed text on solid surfaces only; not a screen-reader/WCAG certification.
function contrast() {
  const rgb = s => (s.match(/[\d.]+/g) || []).map(Number);
  const lum = c => c.slice(0, 3).map(v => { v /= 255; return v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4; }).reduce((a, v, i) => a + v * [.2126, .7152, .0722][i], 0);
  const failures = [];
  let tested = 0, skipped = 0;
  for (const n of document.querySelectorAll('.reskin-site *')) {
    if (![...n.childNodes].some(c => c.nodeType === 3 && c.textContent.trim()) || !n.getClientRects().length) continue;
    const s = getComputedStyle(n);
    if (s.visibility !== 'visible' || n.closest('[disabled],script,style')) continue;
    let bg = [255, 255, 255], layers = [], image = false;
    for (let p = n; p; p = p.parentElement) {
      const t = getComputedStyle(p), c = rgb(t.backgroundColor);
      if (t.backgroundImage !== 'none') { image = true; break; }
      layers.push(c);
      if (c.length === 3 || c[3] === 1) break;
    }
    if (image) { skipped++; continue; }
    for (const c of layers.reverse()) { const a = c[3] ?? 1; bg = bg.map((v, i) => v * (1 - a) + c[i] * a); }
    const fg = rgb(s.color), a = fg[3] ?? 1, color = fg.slice(0, 3).map((v, i) => v * a + bg[i] * (1 - a));
    const ratio = (Math.max(lum(color), lum(bg)) + .05) / (Math.min(lum(color), lum(bg)) + .05);
    const large = parseFloat(s.fontSize) >= 24 || (parseFloat(s.fontSize) >= 18.66 && Number(s.fontWeight) >= 700);
    tested++;
    if (ratio < (large ? 3 : 4.5) - .01) failures.push({ tag: n.tagName, class: n.className, ratio: +ratio.toFixed(2) });
  }
  return { tested, skipped, failures };
}

await runBrowserReport({ driver, report, file: resolve(outdir, 'integration-report.json') }, async () => {
  browser('open', baseUrl);
  for (const language of ['cs', 'en']) for (const theme of ['light', 'dark']) for (const width of [320, 1366]) {
    browser('storage', 'local', 'set', 'reskin-theme', theme);
    browser('set', 'viewport', String(width), '900', '1');
    for (const [name, page, params] of [
      ['home', 'start'], ['projects', 'projekty'], ['archive', 'news:start'],
      ['faq', 'faq:start'], ['outages', 'outages:start'], ['hardware', 'resources:hardware:start'],
      ['search', 'start', { do: 'search', q: 'MetaCentrum' }], ['login', 'start', { do: 'login' }],
    ]) {
      open(language, page, params);
      const state = evaluate(measureNativePage);
      check(state.language === language && state.theme === theme && state.content, `${language}/${theme}/${width}/${name}: native localized document`);
      check(!state.overflow, `${language}/${theme}/${width}/${name}: document overflow`);
      const colors = evaluate(`(${contrast.toString()})()`);
      const errors = browser('errors');
      if (errors.errors?.length) {
        report.pageErrors ??= [];
        report.pageErrors.push({ language, theme, width, name, errors });
      }
      report.pages.push({ language, theme, width, name, ...state, contrast: colors });
      if (name === 'archive') {
        const href = evaluate('document.querySelector(".reskin-news-heading-link").href');
        browser('open', href); browser('wait', '--load', 'networkidle');
        check(evaluate('!document.querySelector(".reskin-news-article")&&!!document.querySelector(".reskin-page h1")'), 'A news card opens an ordinary article page');
      }
      if (language === 'en' && ((width === 320 && ['faq', 'outages', 'search', 'login'].includes(name)) || (width === 1366 && ['home', 'projects'].includes(name)))) capture(`${name}-${theme}-${width}`);
    }
    console.log(`Reviewed geometry/solid-text contrast: ${language}/${theme}/${width}`);
  }
  const contrastFailures = report.pages.filter(page => page.contrast.failures.length).map(({ name, language, theme, width, contrast }) => ({ name, language, theme, width, failures: contrast.failures.slice(0, 5) }));
  check(!contrastFailures.length, `Solid-text contrast failures: ${JSON.stringify(contrastFailures)}`);

  for (const language of ['cs', 'en']) for (const theme of ['light', 'dark']) {
    browser('storage', 'local', 'set', 'reskin-theme', theme);
    open(language, 'start');
    for (const width of [639, 640, 767, 768, 1311, 1312]) {
      browser('set', 'viewport', String(width), '900', '1');
      browser('wait', '--fn', `document.querySelector('[data-theme-toggle]').closest('#reskinSidebar')!==null===${width < 768}`);
      const state = evaluate(measureBoundary);
      check(!state.overflow && state.utilities === 1, `Boundary ${language}/${theme}/${width}: overflow or duplicate utilities`);
      check(state.padding === (width < 640 ? '1rem' : width < 1312 ? '2rem' : '4rem') && state.cardPadding === (width < 640 ? '1rem' : '1.5rem'), `Boundary ${width}: spacing roles`);
      check((state.nav === 'none') === (width < 768), `Boundary ${width}: desktop/mobile navigation`);
      report.boundaries.push({ language, theme, width, ...state });
      if (language === 'en' && theme === 'light' && [639, 640, 767, 768, 1312].includes(width)) capture(`boundary-${width}`);
    }
  }

  browser('storage', 'local', 'set', 'reskin-theme', 'light');
  browser('set', 'viewport', '1366', '900', '1');
  open('en', 'faq:start');
  browser('press', 'Tab');
  check(evaluate('document.activeElement.matches(".reskin-skip")'), 'Skip link is the first keyboard stop');
  browser('press', 'Enter');
  check(evaluate('document.activeElement.id==="reskin-main"'), 'Skip link transfers focus to main');
  evaluate('document.querySelector("[data-topnav-parent]").focus()');
  browser('press', 'ArrowDown');
  check(evaluate('document.activeElement.matches(".reskin-topnav-subitem")'), 'Arrow key reaches native dropdown child');
  browser('press', 'Escape');
  check(evaluate('document.activeElement.matches("[data-topnav-parent]")&&document.activeElement.getAttribute("aria-expanded")==="false"'), 'Dropdown Escape closes and restores parent focus');
  browser('set', 'viewport', '768', '900', '1');
  browser('click', '#reskinTopnavMore');
  browser('press', 'ArrowDown');
  check(evaluate('!!document.activeElement.closest("[data-topnav-more-menu]")'), 'Native Bootstrap More menu retains keyboard entry');
  browser('press', 'Escape');
  check(evaluate('document.activeElement.id==="reskinTopnavMore"&&document.activeElement.getAttribute("aria-expanded")==="false"'), 'Native Bootstrap More Escape retains opener focus');
  browser('set', 'viewport', '1366', '900', '1');
  evaluate('document.querySelector(".reskin-page a[href^=\\"#\\"]").focus()');
  browser('press', 'Enter');
  check(evaluate(`(() => {const h=document.getElementById(decodeURIComponent(location.hash.slice(1)));return h&&h.getBoundingClientRect().top>=document.querySelector('[data-header-shell]').getBoundingClientRect().bottom-1})()`), 'Native FAQ anchor clears the sticky header');
  capture('faq-anchor-keyboard');
  browser('set', 'viewport', '320', '900', '1');
  open('en', 'resources:hardware:start');
  evaluate('document.querySelector(".reskin-page .table").focus()');
  browser('press', 'ArrowRight');
  browser('wait', '--fn', 'document.querySelector(".reskin-page .table").scrollLeft>0');
  check(evaluate(`(() => {const t=document.querySelector('.reskin-page .table'),s=getComputedStyle(t);return t===document.activeElement&&t.getAttribute('role')==='region'&&!!t.getAttribute('aria-labelledby')&&s.outlineStyle==='solid'})()`), 'Native table region is named, keyboard-scrollable and visibly focused');
  capture('hardware-keyboard-scroll');
  report.keyboard.push('skip-main', 'dropdown-arrow-escape', 'bootstrap-more-arrow-escape', 'native-heading-offset', 'table-focus-arrow-scroll');
  report.errors = browser('errors');
  check(!report.errors.errors?.length, `No browser page errors: ${JSON.stringify(report.errors)}`);
  report.status = 'passed';
  console.log(`Integration passed: ${report.assertions} assertions, ${report.pages.length} page states, ${report.boundaries.length} boundary states`);
});
