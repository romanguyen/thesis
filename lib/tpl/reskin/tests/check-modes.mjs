#!/usr/bin/env node
/** Manual real-browser print and JavaScript-disabled checks, using native CDP emulation. */
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { captureFilters, createBrowserDriver, createChecker, driverCli, wikiUrl, settlePage, runBrowserReport } from './browser-support.mjs';

if (process.argv.slice(4).some(arg => arg.startsWith('--theme='))) throw new Error('Print checks cover light/dark MetaCentrum preferences; choose layout/language only.');
const { baseUrl, base, output: outdir, args } = driverCli('node lib/tpl/reskin/tests/check-modes.mjs <local-url> <outdir>');
const filters = captureFilters(args);
const driver = createBrowserDriver({ prefix: 'reskin-modes', maxBuffer: 1024 * 1024 });
const { browser, evaluate } = driver;
const port = 9300 + process.pid % 1000;
const report = { capturedAt: new Date().toISOString(), baseUrl, assertions: 0, noJavaScript: [], print: [] };
const check = createChecker(report);
function url(id, layout, params = {}) {
  return wikiUrl(base, id, { layout, ...params });
}
function open(target) {
  browser('open', target);
  settlePage(browser);
}

function measureFallbackPage() {
  return {
    language: document.documentElement.lang,
    heading: document.querySelector('.reskin-page h1')?.textContent.trim(),
    textLength: document.querySelector('.reskin-page')?.textContent.trim().length,
    links: document.querySelectorAll('.reskin-page a[href]').length,
    projects: document.querySelectorAll('.reskin-project-card').length,
    archive: document.querySelectorAll('.reskin-news-article--archive').length,
    tables: document.querySelectorAll('.reskin-page table').length,
    hardwareButtons: document.querySelectorAll('.reskin-hw-detail-btn').length,
    themeScriptRan: !!document.documentElement.dataset.bsTheme,
  };
}

function measurePrintPage() {
  return {
    print: matchMedia('print').matches,
    textLength: document.querySelector('.reskin-page')?.textContent.trim().length,
    links: document.querySelectorAll('.reskin-page a[href]').length,
    tocVisible: [...document.querySelectorAll('.reskin-page-toc')].some(node => node.getClientRects().length > 0),
    projects: document.querySelectorAll('.reskin-project-card').length,
    archive: document.querySelectorAll('.reskin-news-article--archive').length,
  };
}
let socket;
let sequence = 0;
const pending = new Map();
function cdp(method, params = {}) {
  return new Promise((resolve, reject) => {
    const id = ++sequence;
    const timer = setTimeout(() => { pending.delete(id); reject(new Error(`CDP timeout: ${method}`)); }, 30000);
    pending.set(id, { resolve, reject, timer });
    socket.send(JSON.stringify({ id, method, params }));
  });
}
await runBrowserReport({ driver, report, file: resolve(outdir, 'modes-report.json'), beforeClose: () => socket?.close() }, async () => {
  browser('--args', `--remote-debugging-port=${port}`, 'open', url('en:faq:start', 'metacentrum'));
  const pages = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
  socket = new WebSocket(pages.find(page => page.type === 'page').webSocketDebuggerUrl);
  await new Promise((resolve, reject) => { socket.addEventListener('open', resolve, { once: true }); socket.addEventListener('error', reject, { once: true }); });
  socket.addEventListener('message', event => {
    const response = JSON.parse(event.data);
    const waiter = pending.get(response.id);
    if (!waiter) return;
    clearTimeout(waiter.timer);
    pending.delete(response.id);
    if (response.error) waiter.reject(new Error(JSON.stringify(response.error)));
    else waiter.resolve(response.result);
  });
  // Disables page script execution before navigation; content checks use the automation context.
  await cdp('Emulation.setScriptExecutionDisabled', { value: true });
  for (const language of filters.languages) for (const layout of filters.layouts) {
    browser('set', 'viewport', layout === 'metacentrum' ? '320' : '1366', '900', '1');
    const pages = [['article', 'faq:start'], ['projects', 'projekty:start'], ['archive', 'news:start'], ['hardware', 'resources:hardware:start']];
    pages.push(['home', 'start']);
    for (const [name, page] of pages) {
      open(url(`${language}:${page}`, layout));
      const state = evaluate(measureFallbackPage);
      check(state.language === language && state.textLength > 100, `${language}/${layout}/${name}: readable native content`);
      check(state.links > 0 && !state.themeScriptRan, `${language}/${layout}/${name}: links retained and page scripts disabled`);
      if (name === 'projects') check(state.projects === (language === 'cs' ? 20 : 19), 'Native project cards remain');
      if (name === 'archive') check(state.archive > 0, 'Native archive remains');
      if (name === 'hardware') check(state.tables > 0 && state.hardwareButtons === 0, 'Native hardware table remains without enhancement');
      // CESNET: the story strip stays a native scroller; its buttons would do nothing, so they are hidden.
      if (name === 'home' && layout !== 'metacentrum') check(browser('eval', `(() => {const v=document.querySelector('.reskin-story-viewport'),c=document.querySelector('.reskin-story-controls'),last=[...document.querySelectorAll('.reskin-story-item')].at(-1);if(!v||!last)return false;v.scrollTo({left:v.scrollWidth,behavior:'instant'});const r=last.getBoundingClientRect(),b=v.getBoundingClientRect();return document.documentElement.classList.contains('no-js')&&getComputedStyle(v).overflowX==='auto'&&(!c||getComputedStyle(c).display==='none')&&r.left>=b.left-1&&r.right<=b.right+1})()`).result, `${language}/${layout}/home: without JavaScript the story strip scrolls to its last story and hides its buttons`);
      if (layout === 'metacentrum') {
        check(browser('eval', `(() => {const visible=s=>document.querySelector(s)?.getClientRects().length>0;return visible('.reskin-topnav')&&visible('.reskin-search input[type=text]')&&[...document.querySelectorAll('[data-topnav-item] a')].every(n=>n.getClientRects().length>0)&&document.documentElement.scrollWidth<=innerWidth})()`).result, `${language}/${name}: narrow no-JS navigation/search remain visible without document overflow`);
        if (name === 'home') check(browser('eval', `[...document.querySelectorAll('.reskin-story-item')].every(n=>{const r=n.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth})`).result, 'All stories are reachable plain cards');
        if (language === 'en' && ['article', 'home', 'hardware'].includes(name)) {
          state.screenshot = `${name}-${layout}-nojs-320.png`;
          browser('screenshot', resolve(outdir, state.screenshot));
        }
      }
      report.noJavaScript.push({ language, layout, name, ...state });
    }
  }
  if (filters.layouts.includes('metacentrum')) {
    open(url(`${filters.languages[0]}:faq:start`, 'metacentrum'));
    browser('fill', '.reskin-search input[type=text]', 'MetaCentrum');
    browser('press', 'Enter');
    browser('wait', '--load', 'networkidle');
    check(browser('eval', `new URL(location.href).searchParams.get('do')==='search'&&new URL(location.href).searchParams.get('q')==='MetaCentrum'&&document.querySelector('.reskin-page').textContent.trim().length>100`).result, 'Native search submits and renders results with all page scripts disabled');
  }
  await cdp('Emulation.setScriptExecutionDisabled', { value: false });
  await cdp('Emulation.setEmulatedMedia', { media: 'print' });
  browser('set', 'viewport', '1366', '900', '1');
  for (const language of filters.languages) for (const layout of filters.layouts) for (const theme of ['light', 'dark']) {
    browser('storage', 'local', 'set', 'reskin-theme', theme);
    const pages = [['article', 'faq:start'], ['projects', 'projekty:start'], ['archive', 'news:start'], ['hardware', 'resources:hardware:start'], ['home', 'start']];
    for (const [name, page] of pages) {
      open(url(`${language}:${page}`, layout));
      const state = evaluate(measurePrintPage);
      check(state.print && state.textLength > 100 && state.links > 0, `${language}/${layout}/${name}: printable content/links`);
      check(!state.tocVisible, `${language}/${layout}/${name}: screen TOC hidden`);
      check(browser('eval', `(() => {const paper=getComputedStyle(document.querySelector('.reskin-main'));return paper.backgroundColor==='rgb(255, 255, 255)'&&getComputedStyle(document.querySelector('.reskin-page')).color==='rgb(0, 0, 0)'})()`).result, `${language}/${layout}/${name}/${theme}: printable paper and text remain light/black`);
      if (name === 'home') check(browser('eval', `[...document.querySelectorAll('.reskin-metric-hex')].every(n=>getComputedStyle(n).backgroundColor==='rgb(255, 255, 255)')`).result, `${language}/${layout}/${theme}: metric fills do not retain dark screen surfaces`);
      if (name === 'hardware') check(browser('eval', `(() => {const t=document.querySelector('.reskin-page table');return getComputedStyle(t).minWidth==='0px'&&t.getBoundingClientRect().right<=innerWidth&&[...document.querySelectorAll('.reskin-hw-detail-cell')].every(n=>getComputedStyle(n).display==='none')})()`).result, `${language}/${layout}/${theme}: printed native table fits and has no unusable drawer actions`);
      if (layout === 'metacentrum') {
        check(browser('eval', `!document.querySelector('[data-header-shell]').getClientRects().length`).result, `${language}/${name}/${theme}: screen shell is hidden`);
        check(browser('eval', `getComputedStyle(document.documentElement).backgroundColor==='rgb(255, 255, 255)'`).result, 'Print root canvas is white, including PDF margins');
        check(browser('eval', `getComputedStyle(document.body).backgroundColor==='rgb(255, 255, 255)'`).result, 'Print body canvas overrides dark-screen body specificity');
        if (name === 'home') check(browser('eval', `['.reskin-hero p','.reskin-section-head p','td.reskin-update-date','.reskin-update-item-title'].every(s=>getComputedStyle(document.querySelector(s)).color==='rgb(0, 0, 0)')`).result, 'Printed home captions/actions are readable despite literal dark-screen colors');
      }
      if (language === 'en' && ((layout === 'metacentrum' && theme === 'dark' && ['article', 'hardware', 'home'].includes(name)) || (layout === 'left' && name === 'projects') || (layout === 'top' && name === 'archive') || (theme === 'dark' && ['home', 'hardware'].includes(name)))) {
        const file = `${name}-${layout}-${theme}-print.pdf`;
        const pdf = await cdp('Page.printToPDF', { printBackground: true, preferCSSPageSize: true });
        writeFileSync(resolve(outdir, file), Buffer.from(pdf.data, 'base64'));
        state.pdf = file;
        browser('screenshot', resolve(outdir, `${name}-${layout}-${theme}-print.png`));
      }
      report.print.push({ language, layout, theme, name, ...state });
    }
  }
  console.log(`Modes passed: ${report.assertions} assertions, ${report.noJavaScript.length} no-JS and ${report.print.length} print cases`);
});
