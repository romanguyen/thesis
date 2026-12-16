#!/usr/bin/env node
/** Reusable, deliberately small real-site feature checks; not historical matrix acceptance. */
import { mkdirSync } from "node:fs";
import { resolve } from "node:path";
import { captureFilters, openNavigation, closeNavigation, createBrowserDriver, createChecker, localWikiBase, wikiUrl, settlePage, runBrowserReport } from "./browser-support.mjs";

const usage = "node lib/tpl/reskin/tests/check-smoke.mjs <local-url> <outdir> [--feature=header|search|slider|tokens|hardware|components] [--layout=top|left|metacentrum] [--language=cs|en] [--scenario=<320|390|768|1440>:<light|dark>]";
const [baseUrl, outdir, ...args] = process.argv.slice(2);
if (baseUrl === "--help") { console.log(usage); process.exit(0); }
if (!baseUrl || !outdir) throw new Error(usage);
const featureArgs = args.filter(arg => arg.startsWith("--feature="));
if (featureArgs.length > 1) throw new Error("Choose one feature per smoke run.");
const feature = featureArgs[0]?.slice(10) || "header";
if (!["header", "search", "slider", "tokens", "hardware", "components"].includes(feature)) throw new Error(usage);
if (args.some(arg => arg.startsWith("--theme="))) throw new Error("Smoke uses desktop-light/mobile-dark; use capture tools for theme filters.");
const scenarioArgs = args.filter(arg => arg.startsWith("--scenario="));
if (scenarioArgs.length > 1) throw new Error("Choose one explicit scenario per run.");
const scenario = scenarioArgs[0]?.match(/^--scenario=(320|390|768|1440):(light|dark)$/);
if (scenarioArgs.length && !scenario) throw new Error("Invalid scenario: choose 320/390/768/1440 and light/dark.");
const filters = captureFilters(args.filter(arg => !arg.startsWith("--feature=") && !arg.startsWith("--scenario=")));
const layout = filters.layouts.length === 1 ? filters.layouts[0] : "top";
if (feature === "slider" && layout === "metacentrum") throw new Error("MetaCentrum shows stories as plain cards; slider checks need --layout=top or left.");
if (feature === "components" && layout !== "metacentrum") throw new Error("Component alignment is MetaCentrum-only (--layout=metacentrum, the MetaCentrum frame).");
const base = localWikiBase(baseUrl);
mkdirSync(outdir, { recursive: true });
const driver = createBrowserDriver({ prefix: "reskin-smoke", maxBuffer: 4 * 1024 * 1024 });
const { browser, evaluate } = driver;
const report = { checkedAt: new Date().toISOString(), baseUrl, feature, layout, languages: filters.languages, status: "running", assertions: 0, cases: [], detailScreenshots: [] };
const check = createChecker(report, "assertions", () => `${report.current}: `);
function captureDetail(name) {
  const screenshot = `${report.current.replaceAll("/", "-")}-${name}.png`;
  browser("screenshot", resolve(outdir, screenshot));
  report.detailScreenshots.push(screenshot);
}
function settle() {
  settlePage(browser, { motion: "freeze", freezeScroll: true });
  if (layout === "metacentrum") browser("wait", "--fn", 'document.querySelector("[data-design-ready]")!==null');
}
function open(language, page, params = {}) {
  browser("open", wikiUrl(base, `${language}:${page}`, { ...params, ...(layout !== "top" ? { layout } : {}) }));
  settle();
}
function designAction(index, width) {
  if (width < 1056) browser("click", "mc-header .mc-header__menu-toggle");
  browser("click", 'mc-header [data-key="panel-action-' + index + '"]');
}
function headerChecks(width, language) {
  if (layout === "metacentrum") {
    // First: probing bounds scrolls the sidebar, which moves the Tab starting point.
    browser('press','Tab');
    check(evaluate(`(() => {const skip=document.querySelector('mc-header').shadowRoot.activeElement;return skip?.matches('.cds--skip-to-content')&&skip.getBoundingClientRect().width>40&&skip.textContent===${JSON.stringify(language === "cs" ? "Přeskočit na obsah" : "Skip to content")}})()`), "localized skip link is the first visible keyboard stop");
    captureDetail('skip');
    browser('press','Enter');
    check(evaluate('document.activeElement.id==="reskin-main"'), "skip link moves focus to the native main target");
    evaluate('history.replaceState(null,"",location.href.split("#")[0])');
  }
  const bounds = evaluate(`(() => {
    const design=document.querySelector('mc-header'),root=design?.shadowRoot||document.querySelector('.reskin-header');
    return [...root.querySelectorAll('a[href],button,input,summary,img'),...(design?[...design.querySelectorAll('[slot=logo],.mc-header__logo')]:[])]
      .filter(n=>!n.matches('.reskin-skip,.cds--skip-to-content')&&n.getClientRects().length&&getComputedStyle(n).visibility==='visible')
      .map(n=>{if(design)n.scrollIntoView({block:'center'}); // sidebar items scroll above its sticky footer
        const r=n.getBoundingClientRect();let hit=n.getRootNode().elementFromPoint?.(r.x+r.width/2,r.y+r.height/2)||document.elementFromPoint(r.x+r.width/2,r.y+r.height/2);
        while(hit&&hit!==n)hit=hit.assignedSlot||hit.parentNode||hit.host;
        return {label:n.getAttribute('aria-label')||n.getAttribute('alt')||n.textContent.trim(),left:r.left,right:r.right,top:r.top,bottom:r.bottom,reachable:r.left>=-1&&r.right<=innerWidth+1&&r.top>=-1&&r.bottom<=innerHeight+1&&hit===n};});
  })()`);
  (report.headerBounds ||= []).push({case:report.current,controls:bounds});
  check(bounds.length>0&&bounds.every(n=>n.reachable), 'visible header controls and logo have in-viewport, unobstructed hit targets');
  check(evaluate(`(() => {
    const here=new URL(location.href).searchParams,links=[...document.querySelectorAll('a[href]:not(.reskin-layout-btn):not([href^="#"])')]
      .filter(a=>a.origin===location.origin&&/\\/doku\\.php$/.test(a.pathname));
    return links.length>0&&links.every(a=>['style','layout'].every(key=>!here.has(key)||new URL(a.href).searchParams.has(key)))
      &&!new URL(document.querySelector('.reskin-preferences-group--styles .reskin-layout-btn,.reskin-design-preferences .reskin-layout-btn').href).searchParams.has('style');
  })()`), "wiki links keep the selected layout/style and the CESNET choice still leaves the style");
  if (width >= 1200) check(evaluate(`(() => {
    const toc=document.querySelector(".reskin-page-toc"),article=document.querySelector(".reskin-article");
    if(!toc||!article)return false;
    const t=toc.getBoundingClientRect(),a=article.getBoundingClientRect();
    return document.body.dataset.reskinLayout==="left"
      ?getComputedStyle(toc).position==="static"&&t.bottom<=a.top+1&&Math.abs(t.width-a.width)<=1
      :t.left>=a.right-1&&getComputedStyle(toc).position==="sticky";
  })()`), "Left TOC is full-width above the article; other layouts retain a right-hand TOC");
  if (layout !== "metacentrum") {
    check(evaluate('!document.querySelector("mc-header")&&!document.querySelector("mc-footer")'), "legacy layouts do not load the canonical shell");
    const drawer = width < 768;
    if (drawer) openNavigation(browser, layout);
    browser("click", "[data-header-preferences] summary");
    check(evaluate(`(() => {
      const p=document.querySelector("[data-header-preferences]"),s=p.querySelector("summary").getBoundingClientRect(),r=p.querySelector(".reskin-preferences-panel").getBoundingClientRect();
      return p.open&&p.querySelectorAll(".reskin-preferences-group--layouts .reskin-layout-btn").length===2&&p.querySelectorAll(".reskin-preferences-group--styles .reskin-layout-btn").length===3&&p.querySelectorAll('[aria-current="page"]').length===2
        &&s.width>=44&&s.height>=44&&r.left>=-1&&r.right<=innerWidth+1&&r.top>=-1&&r.bottom<=innerHeight+1;
    })()`), "shared native layout/style disclosure opens all choices within the viewport");
    check(evaluate('getComputedStyle(document.querySelector(".reskin-preferences-panel")).backgroundColor.startsWith("rgb(")'), "native chooser has an opaque surface, not a translucent field background over article text");
    captureDetail("preferences");
    browser("press", "Escape");
    check(evaluate('!document.querySelector("[data-header-preferences]").open&&document.activeElement.matches("[data-header-preferences] summary")'), "layout preferences Escape restores the native summary");
    if (drawer) closeNavigation(browser);
    if (layout === "top") {
      check(evaluate('!document.querySelector(".reskin-header").hidden&&!!document.querySelector(".reskin-topnav")'), "Top retains its native header and separate navigation");
      if (width >= 768) {
        browser("click", ".reskin-page h1");
        check(evaluate('[...document.querySelectorAll("[data-topnav-hover] > .reskin-topnav-dropdown")].every(n=>getComputedStyle(n).display==="none")'), "Top native submenus stay closed at rest");
        evaluate('document.querySelector("[data-topnav-parent]").focus()');
        browser("press", "ArrowDown");
        check(evaluate('document.activeElement.matches(".reskin-topnav-subitem")'), "Top ArrowDown enters its native submenu");
        browser("press", "Escape");
        check(evaluate('document.activeElement.matches("[data-topnav-parent]")&&document.activeElement.getAttribute("aria-expanded")==="false"&&getComputedStyle(document.activeElement.nextElementSibling).display==="none"'), "Top Escape closes its submenu without Bootstrap interference");
        evaluate('scrollTo(0,180)');
        browser("wait", "--fn", 'document.querySelector("[data-header-shell]").classList.contains("is-compact")');
        evaluate('scrollTo(0,0)');
        browser("wait", "--fn", '!document.querySelector("[data-header-shell]").classList.contains("is-compact")');
      }
    }
    return;
  }
  const desktop = width >= 1056;
  check(evaluate(`(() => {const h=document.querySelector('mc-header'),shell=h.shadowRoot.querySelector('[part=header]'),s=getComputedStyle(shell),r=shell.getBoundingClientRect();
    if(s.position!=='fixed'||r.top!==0||r.left!==0||getComputedStyle(h.querySelector('.mc-header__logo')).height!=='44px'||h.querySelector('a[slot=logo]').pathname!==new URL(document.querySelector('.reskin-brand').href).pathname)return false;
    const offset=parseFloat(getComputedStyle(document.body).paddingLeft);
    return ${desktop}?shell.matches('aside.mc-sidebar')&&r.width===256&&r.height===innerHeight&&s.borderRightWidth==='3px'&&offset===256:shell.matches('header')&&r.height===72&&s.borderBottomWidth==='3px'&&offset===0;})()`), "canonical fixed sidebar or mobile bar, its page offset and slotted home logo");
  if (desktop) {
    check(evaluate(`(() => {const root=document.querySelector('mc-header').shadowRoot;return [...root.querySelectorAll('.mc-header__panel-link,.mc-header__panel-action')].every(a=>a.scrollWidth<=a.clientWidth)&&root.querySelector('.mc-sidebar').scrollWidth<=root.querySelector('.mc-sidebar').clientWidth})()`), "sidebar labels fit without horizontal clipping");
    check(evaluate(`(() => {const links=[...document.querySelector('mc-header').shadowRoot.querySelectorAll('[aria-current]')];return links.length===1&&links[0].getAttribute('aria-current')==='page'&&new URL(links[0].href).searchParams.get('id').includes(':faq')})()`), "only the current page is marked in the sidebar");
  }
  check(evaluate(`document.querySelector('.reskin-header').hidden&&(!document.querySelector('.reskin-topnav')||document.querySelector('.reskin-topnav').hidden)`), "native fallback hides only after canonical initialization");
  check(evaluate(`(() => {const f=document.querySelector('mc-footer').shadowRoot;return f.querySelectorAll('.logos img').length===3&&getComputedStyle(f.querySelector('.logo')).height==='32px'&&getComputedStyle(f.querySelector('.inner')).rowGap==='24px'})()`), "canonical centered footer has all three source logos");
  evaluate('scrollTo(0,180)');
  check(evaluate(`document.querySelector('mc-header').shadowRoot.querySelector('[part=header]').getBoundingClientRect().top===0&&!document.querySelector('[data-header-shell]').classList.contains('is-compact')`), "sidebar or bar remains fixed without old compact behavior");
  evaluate('scrollTo(0,0)');
  check(evaluate(`getComputedStyle(document.documentElement).scrollPaddingTop==='${desktop ? 16 : 88}px'`), "native anchors clear the mobile bar and need no offset beside the sidebar");
  if (!desktop) {
    browser('click','mc-header .mc-header__menu-toggle');
    check(evaluate(`document.querySelector('mc-header').menuOpen&&!!document.querySelector('mc-header').shadowRoot.querySelector('.mc-header__panel')`), "canonical mobile dropdown opens");
    captureDetail('menu');
    browser('press','Escape');
    check(evaluate(`!document.querySelector('mc-header').menuOpen&&document.querySelector('mc-header').shadowRoot.activeElement?.matches('.mc-header__menu-toggle')`), "Escape closes the canonical menu and restores focus");
  }
  else {
    evaluate('document.querySelector("mc-header").shadowRoot.querySelector(".mc-header__panel-group[aria-expanded=false]").focus()');
    browser('press','Enter');
    check(evaluate(`document.querySelector('mc-header').shadowRoot.activeElement?.matches('.mc-header__panel-group[aria-expanded="true"]')`), "sidebar group opens from the keyboard and keeps focus");
    browser('press','Tab');
    check(evaluate(`document.querySelector('mc-header').shadowRoot.activeElement?.matches('.mc-header__panel-sublist a[href]')`), "sidebar group Tab reaches a real destination");
    browser('press','Shift+Tab');
    browser('press','Enter');
    check(evaluate(`document.querySelector('mc-header').shadowRoot.activeElement?.matches('.mc-header__panel-group[aria-expanded="false"]')`), "sidebar group closes again with focus retained");
    browser('set','viewport','900','900','1');
    browser('wait','--fn',"!!document.querySelector('mc-header').shadowRoot.activeElement?.matches('.mc-header__menu-toggle')");
    check(evaluate(`document.querySelector('mc-header').shadowRoot.querySelector('.cds--skip-to-content').getAttribute('href')==='#reskin-main'`), "switching to the mobile bar retains focus and re-adapts the skip link");
    browser('set','viewport',String(width),'900','1');
    browser('wait','--fn',"!!document.querySelector('mc-header').shadowRoot.activeElement?.matches('[data-key=panel-action-0]')");
  }
  designAction(1,width);
  browser('wait','--fn','document.querySelector(".reskin-design-preferences").open');
  check(evaluate(`document.querySelectorAll('[data-theme-toggle]').length===0&&!document.documentElement.dataset.bsTheme&&document.querySelectorAll('.reskin-layout-btn').length===3&&document.querySelectorAll('.reskin-design-preferences .reskin-layout-btn').length===3`), "style choices remain single live nodes; the light-only style has no theme control and ignores a stored dark preference");
  check(evaluate("localStorage.getItem('reskin-theme')")===report.current.split('/')[3], "stored theme preference is left for the other styles");
  check(evaluate(`(() => {
    const d=document.querySelector('.reskin-design-preferences'),p=d.querySelector('.reskin-preferences-panel'),r=p.getBoundingClientRect(),links=[...p.querySelectorAll('.reskin-layout-btn')],s=getComputedStyle(links[0]),current=p.querySelector('[aria-current=page]'),selected=getComputedStyle(current);
    return !d.matches(':modal')&&${desktop ? "Math.abs(r.left-264)<=1&&Math.abs(innerHeight-r.bottom-8)<=1" : "Math.abs(r.top-80)<=1&&Math.abs(innerWidth-r.right-8)<=1"}&&r.left>=0&&r.right<=innerWidth&&r.bottom<=innerHeight&&r.width===288&&links.every((a,i)=>!i||a.getBoundingClientRect().top>=links[i-1].getBoundingClientRect().bottom)&&s.fontSize==='14px'&&s.fontWeight==='700'&&s.textTransform==='none'&&current.href.includes('style=metacentrum')&&selected.backgroundColor==='rgb(254, 245, 240)'&&selected.boxShadow.includes('inset')&&document.activeElement===links[0];
  })()`), "MetaCentrum uses the shared anchored vertical layout box without a modal backdrop");
  captureDetail('preferences');
  browser('press','Escape');
  check(evaluate(`!document.querySelector('.reskin-design-preferences').open&&document.activeElement===document.querySelector('mc-header')&&document.querySelector('mc-header').shadowRoot.activeElement?.getClientRects().length>0`), "layout box Escape restores a visible canonical header opener");
  designAction(1,width);
  // At 320px the box can cover H1; use a verified exposed page edge instead.
  check(evaluate(`!document.elementFromPoint(innerWidth-1,innerHeight-1)?.closest('.reskin-design-preferences')`), "outside-dismiss probe point is outside the chooser");
  browser('mouse','move',String(width-1),'899');
  browser('mouse','down','left');
  browser('mouse','up','left');
  check(evaluate(`!document.querySelector('.reskin-design-preferences').open&&document.activeElement!==document.querySelector('mc-header')`), "outside click dismisses the layout box without stealing focus");
  if (desktop) {
    designAction(1,width);
    // A held press, as people click: focus handling runs between mouse down and up.
    const target=evaluate(`(() => {const r=document.querySelector('mc-header').shadowRoot.querySelector('[data-key=panel-action-1]').getBoundingClientRect();return [Math.round(r.x+r.width/2),Math.round(r.y+r.height/2)]})()`);
    browser('mouse','move',...target.map(String));
    browser('mouse','down','left');
    browser('wait','150');
    browser('mouse','up','left');
    check(evaluate(`!document.querySelector('.reskin-design-preferences').open`), "reclicking the canonical chooser toggles the box closed");
  }
  designAction(1,width);
  evaluate(`document.querySelector('.reskin-design-preferences .reskin-layout-btn:last-child').focus()`);
  browser('press','Tab');
  check(evaluate(`!document.querySelector('.reskin-design-preferences').open&&!document.querySelector('.reskin-design-preferences').contains(document.activeElement)&&document.activeElement!==document.querySelector('mc-header')&&document.activeElement.getClientRects().length>0`), "Tab leaves the nonmodal chooser and dismisses without a focus trap");
  captureDetail('shell');
}
function measureSearchDialog() {
  const modal = document.querySelector("[data-search-modal]"), form = modal.querySelector("form");
  const input = form.querySelector("input[type=text]"), close = modal.querySelector("[data-search-close]");
  const fieldBox = form.getBoundingClientRect(), closeBox = close.getBoundingClientRect();
  return {
    dialog: modal.getAttribute("role"), modal: modal.getAttribute("aria-modal"), focused: document.activeElement === input,
    top: fieldBox.top, left: fieldBox.left, right: fieldBox.right,
    nonOverlap: fieldBox.right <= closeBox.left + 1 || closeBox.right <= fieldBox.left + 1,
    font: parseFloat(getComputedStyle(input).fontSize),
  };
}

function measureSliderEnd() {
  const viewport = document.querySelector(".reskin-story-viewport").getBoundingClientRect();
  const last = [...document.querySelectorAll(".reskin-story-item")].at(-1).getBoundingClientRect();
  const next = document.querySelector("[data-story-next]");
  return { left: last.left, right: last.right, viewportLeft: viewport.left, viewportRight: viewport.right, disabled: !next || next.disabled };
}

function searchChecks(width) {
  check(evaluate('!!document.querySelector(".reskin-search form input[type=text]") && document.querySelector(".reskin-search input[name=do]")?.value==="search"'), "native search form/fields remain");
  evaluate(`document.getElementById('qsearch__out').innerHTML='<a href="doku.php?id=x">Disposable</a>'`);
  check(evaluate(`(() => {
    const here=new URL(location.href).searchParams,out=document.getElementById('qsearch__out'),result=new URL(out.firstChild.href).searchParams;
    const sent=new URLSearchParams(new FormData(document.getElementById('dw__search')));out.textContent='';
    return ['style','layout'].every(key=>result.get(key)===here.get(key)&&sent.get(key)===here.get(key));
  })()`), "quicksearch results and the search form keep exactly the selected layout/style");
  if (layout === 'metacentrum') designAction(0,width);
  else {
    if (width>=768) {check(evaluate('!document.body.classList.contains("reskin-search-open")'),"alternative desktop search remains inline");return;}
    browser('click','[data-search-open]');
  }
  browser('wait','--fn','document.querySelector("[data-search-modal]").classList.contains("is-open")');
  const state=evaluate(measureSearchDialog);
  check(state.dialog==='dialog'&&state.modal==='true'&&state.focused,"native search modal has semantics and input focus");
  // MetaCentrum's fields sit inside a Card (1px border plus the token padding) with the design's 14px type.
  const inset=layout==='metacentrum'?(width<640?17:25):0;
  check(Math.abs(state.top-16-inset)<=1&&state.left>=15&&state.right<=width-15&&state.nonOverlap&&state.font>=(layout==="metacentrum"?14:16),"readable top-anchored search controls do not overlap");
  evaluate(`(() => {const modal=document.querySelector('[data-search-modal]'),a=document.createElement('a');a.href='#';a.textContent='Disposable quicksearch result';modal.append(a);a.focus()})()`);
  browser('press','Tab');
  check(evaluate(`document.activeElement===document.querySelector('[data-search-modal] input[name=q]')`),"search trap discovers newly added focusable results");
  browser('press','Escape');
  check(evaluate(`!document.body.classList.contains('reskin-search-open')&&(document.activeElement===document.querySelector('mc-header')||document.activeElement===document.querySelector('[data-search-open]'))`),"search closes and restores the correct opener");
}
// Scroll and resize observers run in the next rendering step, which headless Chrome only produces on request.
const storyFrame = () => evaluate('new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(()=>r(true))))');
const storyFirstVisible = `(() => {const b=document.querySelector('.reskin-story-viewport').getBoundingClientRect();return [...document.querySelectorAll('.reskin-story-item')].findIndex(n=>n.getBoundingClientRect().left>=b.left-1)})()`;
const storyCardVisible = (pick) => `(() => {const v=document.querySelector('.reskin-story-viewport'),a=${pick},r=a.getBoundingClientRect(),b=v.getBoundingClientRect();return r.left>=b.left-1&&r.right<=b.right+1})()`;
function sliderChecks(width) {
  const count = evaluate('document.querySelectorAll("[data-story-slider] .reskin-story-item").length');
  check(count > 0, "story cards exist");
  check(evaluate(`(() => {const s=getComputedStyle(document.querySelector('.reskin-story-viewport'));return s.overflowX==='auto'&&s.scrollSnapType.startsWith('x')&&!document.querySelector('.reskin-story-track').style.transform})()`), "the strip is a native snapping scroll container without a script-owned offset");
  let clicks = 0, oneCard = true;
  while (evaluate('!!document.querySelector("[data-story-next]:not(:disabled)")') && clicks++ < count) {
    const before = evaluate(storyFirstVisible);
    browser("click", "[data-story-next]");
    oneCard &&= evaluate(storyFirstVisible) === before + 1;
  }
  check(oneCard, "each Next click moves the strip by exactly one card");
  const state = evaluate(measureSliderEnd);
  check(state.disabled && state.left >= state.viewportLeft - 1 && state.right <= state.viewportRight + 1, "final card is fully reachable with Next disabled");
  captureDetail("end");
  while (evaluate('!!document.querySelector("[data-story-prev]:not(:disabled)")') && clicks++ < count * 2) browser("click", "[data-story-prev]");
  check(evaluate('(!document.querySelector("[data-story-prev]") || document.querySelector("[data-story-prev]").disabled) && document.querySelector(".reskin-story-viewport").scrollLeft <= 1'), "slider returns to its beginning");
  evaluate('document.querySelector(".reskin-story-card").focus()');
  for (let i = 1; i < count; i++) browser("press", "Tab");
  storyFrame();
  const last = "[...document.querySelectorAll('.reskin-story-card')].at(-1)";
  check(evaluate(`document.activeElement===${last}&&${storyCardVisible(last)}&&(!document.querySelector('[data-story-next]')||document.querySelector('[data-story-next]').disabled)`), "keyboard focus scrolls the last story into view and Next follows the scroll end");
  if (evaluate('(() => {const v=document.querySelector(".reskin-story-viewport");return v.scrollWidth-v.clientWidth>1})()')) {
    const before = evaluate('document.querySelector(".reskin-story-viewport").scrollLeft');
    browser("click", "[data-story-prev]");
    storyFrame();
    check(evaluate(`document.querySelector(".reskin-story-viewport").scrollLeft<${before}&&!document.querySelector("[data-story-next]").disabled`), "Previous continues from the keyboard position");
  }
  // T3-F1: focus already held on the last story must stay visible when the viewport narrows.
  evaluate(`${last}.focus()`);
  browser("set", "viewport", "320", "900", "1");
  browser("wait", "--fn", "innerWidth===320");
  storyFrame();
  check(evaluate(`document.activeElement===${last}&&${storyCardVisible(last)}`), "held focus on the last story stays visible after narrowing to 320px");
  browser("set", "viewport", String(width), "900", "1");
  browser("wait", "--fn", `innerWidth===${width}`);
}
function hardwareChecks() {
  check(evaluate('!!document.querySelector(".reskin-page table")'), "native hardware table remains");
  browser("wait", "--fn", 'document.getElementById("dokuwiki__site").dataset.hwDrawerState==="ready"');
  check(evaluate('document.querySelectorAll(".reskin-hw-detail-btn").length>0 && document.querySelectorAll("#reskinHardwareDrawer").length===1'), "one enhanced hardware drawer and detail buttons");
  browser("click", ".reskin-hw-detail-btn >> nth=0");
  browser("wait", "--fn", 'document.getElementById("reskinHardwareDrawer").classList.contains("show")');
  check(evaluate('document.querySelector("[data-hw-drawer-title]").textContent.trim().length>0 && document.querySelectorAll("[data-hw-drawer-specs] tr").length>0'), "hardware drawer contains the selected profile");
  if (layout === "metacentrum") check(evaluate(`(() => {
    const th=getComputedStyle(document.querySelector('.reskin-hw-drawer-table th')),header=getComputedStyle(document.querySelector('#reskinHardwareDrawer .offcanvas-header'));
    return th.fontSize==='14px'&&th.fontWeight==='400'&&th.textTransform==='none'&&th.backgroundColor==='rgb(247, 247, 247)'&&header.backgroundColor==='rgba(0, 0, 0, 0)'&&getComputedStyle(document.querySelector('#reskinHardwareDrawer .offcanvas-title')).fontSize==='18px';
  })()`), "hardware drawer uses the Card title and DataTable header roles");
  captureDetail("drawer");
  browser("press", "Escape");
  browser("wait", "--fn", '!document.getElementById("reskinHardwareDrawer").hasAttribute("aria-modal")');
  check(evaluate('document.activeElement===document.querySelector(".reskin-hw-detail-btn")'), "hardware Escape restores selected trigger focus");
  browser("click", ".reskin-hw-detail-btn >> nth=1");
  browser("wait", "--fn", 'document.getElementById("reskinHardwareDrawer").classList.contains("show")');
  browser("click", '#reskinHardwareDrawer [data-bs-dismiss="offcanvas"]');
  browser("wait", "--fn", '!document.getElementById("reskinHardwareDrawer").hasAttribute("aria-modal")');
  check(evaluate('document.activeElement===document.querySelectorAll(".reskin-hw-detail-btn")[1]'), "hardware Close restores the latest trigger, not the first row");
}
function componentChecks(language, width) {
  const mobile = width < 640;
  check(evaluate(`['.reskin-update-card','.reskin-story-item','.reskin-metric-link'].map(s=>s+' .mc-card__title').every(s=>getComputedStyle(document.querySelector(s)).fontSize==='18px')`), "home card titles use the reference 18px hierarchy");
  evaluate('document.querySelector(".reskin-updates").scrollIntoView({block:"start"})');
  captureDetail("home-cards");
  open(language, "projekty");
  check(evaluate(`(() => {const card=document.querySelector('.reskin-project-card');if(!card)return false;const s=getComputedStyle(card),title=getComputedStyle(card.querySelector('.reskin-project-title'));return s.borderRadius==='8px'&&s.paddingTop==='${mobile ? "16" : "24"}px'&&title.fontSize==='18px'&&s.boxShadow!=='none'})()`), "native project cards retain framing/padding with reference titles");
  check(evaluate(`(() => {const a=document.querySelector('.reskin-project-action');if(!a)return false;const s=getComputedStyle(a);return s.fontSize==='14px'&&s.fontWeight==='700'&&s.paddingLeft==='15px'&&parseFloat(s.minHeight)===32&&a.protocol.startsWith('http')})()`), "project actions match button geometry and remain native links");
  evaluate('document.querySelector(".reskin-project-card").scrollIntoView({block:"start"})');
  captureDetail("project");
  open(language, "news:start");
  check(evaluate(`(() => {const h=document.querySelector('.reskin-news-article--archive h2');return getComputedStyle(h).fontSize==='18px'})()`), "news archive card titles are 18px");
  captureDetail("archive");
  const article = evaluate('document.querySelector(".reskin-news-article--archive .reskin-news-heading-link").href');
  browser("open", article); settle();
  check(evaluate('!document.querySelector(".reskin-news-article")&&!!document.querySelector(".reskin-page h1")'), "a news article opens as an ordinary native page, not a card");
  captureDetail("article");
  open(language, "resources:hardware:start");
  check(evaluate(`(() => {const table=document.querySelector('.reskin-page table.inline'),cells=[table.querySelector('th'),table.querySelector('td')];return cells.every(n=>{const s=getComputedStyle(n);return s.fontSize==='14px'&&s.fontWeight==='400'&&s.textTransform==='none'&&s.paddingLeft==='16px'})})()`), "native table cells use regular reference typography and spacing");
  if (mobile) check(evaluate(`(() => {const wrapper=[...document.querySelectorAll('.reskin-page .table')].find(n=>n.querySelector('.reskin-hw-detail-btn'));wrapper.scrollLeft=wrapper.scrollWidth;const scrolled=wrapper.scrollLeft>0;wrapper.scrollLeft=0;return scrolled&&getComputedStyle(wrapper).overflowX==='auto'})()`), "native hardware table remains horizontally scrollable");
  captureDetail("table");
  open(language, "start", {do: "login"});
  check(evaluate(`(() => {const u=document.querySelector('#dw__login input[name=u]'),p=document.querySelector('#dw__login input[name=p]'),s=getComputedStyle(u),a=u.getBoundingClientRect(),b=p.getBoundingClientRect();return s.height==='40px'&&s.fontSize==='14px'&&s.paddingLeft==='16px'&&Math.abs(a.left-b.left)<1&&Math.abs(a.width-b.width)<1&&b.top>a.bottom})()`), "native login fields stack with reference sizing");
  check(evaluate(`(() => {const s=getComputedStyle(document.querySelector('#dw__login button[type=submit]'));return s.fontSize==='14px'&&s.fontWeight==='700'&&s.borderRadius==='6px'&&parseFloat(s.minHeight)===40&&s.color==='rgb(22, 22, 22)'&&s.backgroundColor==='rgb(242, 121, 48)'})()`), "native primary submit uses the reference on-brand foreground");
  browser("press", "Tab");
  check(evaluate(`(() => {const u=document.querySelector('#dw__login input[name=u]');u.focus();return getComputedStyle(u).outlineColor==='rgb(140, 140, 140)'})()`), "native fields retain gray keyboard focus");
  if (evaluate('!!document.getElementById("remember__me")')) {
    browser("click", "#remember__me + span");
    check(evaluate('document.getElementById("remember__me").checked&&getComputedStyle(document.querySelector("#remember__me + span"),"::before").width==="16px"'), "native remember-me checkbox remains operable");
  }
  captureDetail("login");
}

function sectionEditStyle() {
  return evaluate(`(() => {
    const form=document.createElement("form");form.className="button btn_secedit";
    form.innerHTML='<div class="no"><button type="submit">Upravit</button></div>';
    document.querySelector(".reskin-page").append(form);
    const style=getComputedStyle(form.querySelector("button"));
    const result=Object.fromEntries(["fontFamily","fontSize","fontWeight","lineHeight","padding","minHeight","borderRadius","backgroundColor","color","borderTopColor"].map(name=>[name,style[name]]));
    form.remove();return result;
  })()`);
}

function tokenChecks(language) {
  const editStyle=sectionEditStyle();
  check(layout==="metacentrum"
    ? editStyle.fontSize==="14px"&&editStyle.minHeight==="32px"&&editStyle.backgroundColor==="rgba(0, 0, 0, 0)"&&editStyle.color==="rgb(181, 56, 10)"
    : editStyle.fontSize==="16px"&&editStyle.borderRadius==="6px"
      &&(evaluate('document.documentElement.dataset.bsTheme')==="dark"||editStyle.backgroundColor==="rgb(239, 239, 239)"),
    "section edit uses the neutral FAQ control style, MetaCentrum's small ghost Button");

  check(evaluate(`(() => {
    const root=getComputedStyle(document.documentElement),body=getComputedStyle(document.body),site=getComputedStyle(document.querySelector(".reskin-site"));
    const token=name=>root.getPropertyValue("--mc-"+name).trim();
    return token("color-brand-400")==="#f27930"&&token("color-focus")==="#8c8c8c"
      &&${layout === "metacentrum" ? 'token("card-padding")==="1rem"&&token("card-padding-wide")==="1.5rem"' : 'root.getPropertyValue("--bs-primary").trim()==="#f27930"'}
      &&body.fontFamily.includes("Arial")&&site.fontFamily.includes("Arial");
  })()`), "shared reference primitives reach the canvas and selected layout");
  check(evaluate(`(() => {
    const editor=document.createElement("textarea");editor.id="wiki__text";editor.className="${layout === "metacentrum" ? "edit" : "edit form-control font-monospace"}";
    document.querySelector(".reskin-page").append(editor);
    const monospace=getComputedStyle(editor).fontFamily.includes("Mono");editor.remove();return monospace;
  })()`), "native wiki source editing retains its monospace role");
  if (layout !== "metacentrum") {
    check(evaluate(`(() => {
      const site=getComputedStyle(document.querySelector(".reskin-site")),card=document.querySelector(".reskin-story-card");
      return !document.querySelector("mc-header")&&!!card&&getComputedStyle(card).borderRadius==="0px"
        &&(document.documentElement.dataset.bsTheme==="dark"||site.getPropertyValue("--bs-primary").trim()==="#f27930");
    })()`), "native layout keeps its shell and consumes square CESNET card and brand roles");
    check(evaluate(`(() => {
      const dark=document.documentElement.dataset.bsTheme==="dark",host=document.querySelector(".reskin-page");
      host.insertAdjacentHTML("beforeend",'<div id="tokenProbe"><button class="btn btn-primary">x</button><input class="form-control"><a class="link" href="#x">x</a></div>');
      const probe=document.getElementById("tokenProbe"),[button,input,link]=probe.children;input.style.transition="none";input.focus();
      const b=getComputedStyle(button),ok=b.backgroundColor==="rgb(242, 121, 48)"&&b.color==="rgb(22, 22, 22)"
        &&getComputedStyle(input).borderTopColor==="rgb(140, 140, 140)"&&getComputedStyle(link).color===(dark?"rgb(242, 121, 48)":"rgb(181, 56, 10)");
      probe.remove();return ok;
    })()`), "brand tokens reach Bootstrap's own button, focused field and link in both colour modes");
    check(evaluate(`document.querySelectorAll('link[href*="bootstrap.min.css"]').length===1&&document.querySelectorAll('script[src*="bootstrap.bundle"]').length===1`), "one Bootstrap stylesheet and one bundle");
    captureDetail("home");
    open(language, "faq:start");
    check(JSON.stringify(sectionEditStyle())===JSON.stringify(editStyle), "home and FAQ section edit controls have identical styles");
    captureDetail("faq-edit");
    open(language, "resources:hardware:start");
    check(evaluate(`(() => {
      const table=document.querySelector(".reskin-page table.inline"),th=table?.querySelector("th");
      return !!th&&getComputedStyle(table).borderRadius==="0px"
        &&(document.documentElement.dataset.bsTheme==="dark"||(getComputedStyle(th).backgroundColor==="rgb(247, 247, 247)"&&getComputedStyle(table).borderTopColor==="rgb(224, 224, 224)"));
    })()`), "native hardware table consumes square corners, border and header roles");
    captureDetail("table");
    open(language, "start", {do: "login"});
    browser("press", "Tab");
    check(evaluate(`(() => {
      const input=document.querySelector("#dw__login input.edit");if(!input)return false;input.focus();
      const s=getComputedStyle(input);
      return s.fontFamily.includes("Arial")&&s.borderRadius==="0px"
        &&s.borderTopColor==="rgb(140, 140, 140)"&&s.outlineStyle==="solid"&&s.outlineColor==="rgb(140, 140, 140)"
        &&(document.documentElement.dataset.bsTheme==="dark"||s.backgroundColor==="rgb(255, 255, 255)");
    })()`), "native login field consumes the brand font, surface, square corners and focus roles");
    check(evaluate(`(() => {
      const input=document.querySelector("#dw__login input.edit"),previous=input.disabled;input.disabled=true;
      const s=getComputedStyle(input),dark=document.documentElement.dataset.bsTheme==="dark";
      const ok=dark?s.backgroundColor!=="rgb(247, 247, 247)":s.backgroundColor==="rgb(247, 247, 247)";
      input.disabled=previous;return ok;
    })()`), "disabled native field uses the token surface without a light surface in dark mode");
    captureDetail("native-login");
    return;
  }
  check(evaluate(`(() => {
    const card=getComputedStyle(document.querySelector('.reskin-story-item')),body=getComputedStyle(document.body),site=getComputedStyle(document.querySelector('.reskin-site'));
    return card.borderRadius==='8px'&&card.boxShadow!=='none'&&card.backgroundColor==='rgb(255, 255, 255)'
      &&body.color===site.color&&body.backgroundColor==='rgb(244, 244, 244)';
  })()`), "MetaCentrum cards and canvas use the design's roles, also with a stored dark preference");
  check(evaluate(`(() => {
    const logo=document.querySelector('mc-header .mc-header__logo');
    return new URL(logo.src).origin===location.origin && logo.src.includes('reference-metacentrum-logo.svg') && getComputedStyle(logo).filter==='none';
  })()`), "local header logo is the unmodified reference");
  captureDetail("home");
  designAction(0,evaluate('innerWidth'));
  browser("press", "Tab");
  check(evaluate(`(() => {
    const form=document.querySelector('.reskin-search form.search'),input=form.querySelector('input.edit');input.focus();
    const outer=getComputedStyle(form),inner=getComputedStyle(input);
    return inner.outlineColor==='rgb(140, 140, 140)' && inner.outlineStyle==='solid' && outer.outlineStyle==='none' && inner.boxShadow==='none';
  })()`), "search has one gray field focus ring, not nested input outlines");
  captureDetail("search-focus");
  browser("press", "Escape");
  open(language, "resources:hardware:start");
  check(evaluate(`(() => {
    const th=document.querySelector(".reskin-page table th"),probe=document.createElement("span");document.body.append(probe);
    probe.style.color="var(--mc-table-header)";const expected=getComputedStyle(probe).color;probe.remove();
    return !!th&&getComputedStyle(th).backgroundColor===expected;
  })()`), "native table header consumes its token role");
  captureDetail("table");
  open(language, "faq:start");
  check(JSON.stringify(sectionEditStyle())===JSON.stringify(editStyle), "home and FAQ section edit controls have identical styles");
  browser("press", "Tab"); // Establish keyboard modality for :focus-visible.
  check(evaluate(`(() => {
    const link=document.querySelector('.reskin-page a[href^="#"]');if(!link)return false;link.focus();
    const probe=document.createElement("span");probe.style.color="var(--mc-color-focus)";document.body.append(probe);
    const expected=getComputedStyle(probe).color;probe.remove();return getComputedStyle(link).outlineStyle!=="none"&&getComputedStyle(link).outlineColor===expected;
  })()`), "native FAQ category focus consumes gray token outline");
  check(evaluate(`(() => {
    const title=getComputedStyle(document.querySelector('.reskin-page h1'));
    return Math.abs(parseFloat(title.lineHeight)/parseFloat(title.fontSize)-1.25)<0.01 && title.color==='rgb(22, 22, 22)';
  })()`), "native page title consumes reference text and leading roles");
  captureDetail("faq-focus");
  open(language, "start", {do: "login"});
  browser("press", "Tab");
  check(evaluate(`(() => {
    const input=document.querySelector('#dw__login input.edit');if(!input)return false;input.focus();
    const s=getComputedStyle(input);
    return s.fontFamily.includes('Arial') && s.borderRadius==='6px' && s.borderTopColor==='rgb(140, 140, 140)' && s.outlineColor==='rgb(140, 140, 140)' && s.color==='rgb(22, 22, 22)' && s.backgroundColor==='rgb(255, 255, 255)';
  })()`), "native login field consumes font, surface and keyboard focus roles");
  captureDetail("native-login");
}

await runBrowserReport({ driver, report, file: resolve(outdir, "smoke-report.json") }, async () => {
  browser("open", new URL("doku.php", base).href);
  const scenarios = scenario ? [[Number(scenario[1]), scenario[2]]] : feature === "slider" ? [[1366, "light"], [390, "dark"], [900, "light"]] : [[1366, "light"], [390, "dark"]];
  for (const language of filters.languages) for (const [width, theme] of scenarios) {
    report.current = `${feature}/${language}/${layout}/${theme}/${width}`;
    browser("set", "viewport", String(width), "900", "1");
    browser("storage", "local", "set", "reskin-theme", theme);
    browser("errors", "--clear");
    const page = ["slider", "tokens", "components"].includes(feature) ? "start" : feature === "hardware" ? "resources:hardware:start" : "faq:start";
    open(language, page);
    check(evaluate('document.documentElement.lang') === language, "localized page resolves");
    if (feature === "header") headerChecks(width, language);
    if (feature === "search") searchChecks(width);
    if (feature === "slider") sliderChecks(width);
    if (feature === "tokens") tokenChecks(language);
    if (feature === "hardware") hardwareChecks();
    if (feature === "components") componentChecks(language, width);
    const state = evaluate('({url:location.href,theme:document.documentElement.dataset.bsTheme,overflow:document.documentElement.scrollWidth>innerWidth,heading:document.querySelector(".reskin-page h1")?.textContent.trim()})');
    check(!state.overflow, "no document horizontal overflow");
    const errors = browser("errors");
    check(!errors.errors?.length, "no browser page errors");
    const screenshot = `${feature}-${language}-${layout}-${theme}-${width}.png`;
    browser("screenshot", resolve(outdir, screenshot));
    report.cases.push({ language, layout, width, theme, state, errors, screenshot });
    console.log(`Checked ${report.current}`);
  }
  delete report.current;
  report.status = "passed";
  console.log(`Smoke passed: ${report.assertions} assertions, ${report.cases.length} cases. Review screenshots separately.`);
});
