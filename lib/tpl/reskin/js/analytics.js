(function () {
  "use strict";
  var page = document.documentElement;
  if (["localhost", "127.0.0.1", "[::1]"].includes(location.hostname) || page.dataset.reskinAnalytics) return;
  page.dataset.reskinAnalytics = "1";
  // Do Not Track or Global Privacy Control: no prompt and no tracker.
  var nav = window.navigator;
  if (nav.doNotTrack === "1" || nav.doNotTrack === "yes" || window.doNotTrack === "1" || nav.globalPrivacyControl === true) return;

  var queue = window._paq = window._paq || [];
  var locale = page.lang === "cs" ? "cs" : "en";
  // Unknown/private page IDs and native query inputs must never become analytics labels.
  var id = window.JSINFO && window.JSINFO.id;
  var publicPages = (window.JSINFO && window.JSINFO.reskinPublicPages) || []; // RESKIN_ANALYTICS_PAGES
  var name = typeof id === "string" && id.startsWith(locale + ":") ? id.slice(3) : "other";
  if (!publicPages.includes(name)) name = "other";
  var url = new URL("../../../../doku.php", document.currentScript.src);
  url.searchParams.set("id", locale + ":" + name);

  // Cookieless tracking after permission: matomo.js loads only once the visitor allows it (partials/analytics-consent.php).
  // requireConsent is the second guard; setConsentGiven(false) keeps cookies off, while the no-argument call and
  // Matomo's remember/forget APIs write cookies, so the choice is stored here instead.
  queue.push(["requireConsent"]);
  queue.push(["disableCookies"]);
  queue.push(["setDoNotTrack", true]);
  queue.push(["setCustomUrl", url.href]);
  queue.push(["setDocumentTitle", "MetaCentrum"]);
  queue.push(["setReferrerUrl", ""]);
  queue.push(["disableCampaignParameters"]);
  queue.push(["setCustomRequestProcessing", function (request) {
    var params = new URLSearchParams(request);
    params.set("url", url.href);
    params.delete("urlref");
    params.delete("_ref");
    ["_rcn", "_rck", "rcn", "rck", "search", "search_cat"].forEach(function (key) { params.delete(key); });
    ["link", "download"].forEach(function (key) {
      if (params.has(key)) params.set(key, new URL(params.get(key), url).origin + "/");
    });
    return params.toString();
  }]);
  queue.push(["setTrackerUrl", "https://metacentrum-matomo.duckdns.org/matomo.php"]);
  queue.push(["setSiteId", "1"]);
  queue.push(["trackPageView"]);
  queue.push(["enableLinkTracking"]);

  // Stored choice {choice: "granted"|"denied", at: ms, v}. Both answers expire after 6 months; raising `version`
  // (new event or page bucket) asks everyone again. Anything else counts as no choice.
  var storageKey = "reskin-analytics-consent";
  var version = 1;
  function storedChoice() {
    try {
      var saved = JSON.parse(localStorage.getItem(storageKey) || "null");
      if (!saved || saved.v !== version || typeof saved.at !== "number" || (saved.choice !== "granted" && saved.choice !== "denied")) return "";
      var expires = new Date(saved.at);
      expires.setMonth(expires.getMonth() + 6);
      return Date.now() < expires.getTime() ? saved.choice : "";
    } catch (e) {
      return "";
    }
  }
  function saveChoice(choice) {
    try {
      localStorage.setItem(storageKey, JSON.stringify({ choice: choice, at: Date.now(), v: version }));
    } catch (e) {
      // Without storage the choice applies to this page only.
    }
  }

  var started = false;
  function start() {
    window._paq.push(["setConsentGiven", false]);
    if (started) return;
    started = true;
    var script = document.createElement("script");
    script.async = true;
    script.referrerPolicy = "no-referrer";
    script.src = "https://metacentrum-matomo.duckdns.org/matomo.js";
    document.head.appendChild(script);
  }
  function stop() {
    // Withholds further requests on this page without the cookie forgetConsentGiven() would write.
    if (started) window._paq.push(["requireConsent"]);
  }

  function track(action, label) {
    // Nothing is queued before permission, so interactions are never replayed after it.
    if (!started) return;
    window._paq.push([function () {
      if (this.hasConsent() && !this.isUserOptedOut()) this.trackEvent("Interface", action, label);
    }]);
  }
  document.addEventListener("click", function (event) {
    if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    var link = event.target.closest && event.target.closest("a.reskin-lang-btn[lang]");
    var target = link && link.lang;
    if ((target === "cs" || target === "en") && target !== locale) track("language_select", locale + "_to_" + target);
  });
  document.addEventListener("mc-language", function (event) {
    if (!event.defaultPrevented && event.target.matches("[data-design-header] mc-header")) {
      track("language_select", locale === "cs" ? "cs_to_en" : "en_to_cs");
    }
  });
  document.addEventListener("shown.bs.offcanvas", function (event) {
    if (event.target.id === "reskinHardwareDrawer") track("hardware_open", "details");
  });

  var prompt = document.querySelector("[data-analytics-consent]");
  var opener = null;
  var observer = prompt && window.ResizeObserver ? new ResizeObserver(reserve) : null;
  function reserve() {
    // Keyboard focus scrolls clear of the sticky prompt (scroll-padding, WCAG 2.4.11).
    if (prompt && !prompt.hidden) page.style.setProperty("--analytics-consent-block-size", prompt.offsetHeight + "px");
    else page.style.removeProperty("--analytics-consent-block-size");
  }
  function show(from) {
    opener = from || null;
    prompt.hidden = false;
    reserve();
    if (observer) observer.observe(prompt);
    if (opener) prompt.focus();
  }
  function hide() {
    var hadFocus = prompt.contains(document.activeElement);
    prompt.hidden = true;
    if (observer) observer.unobserve(prompt);
    reserve();
    if (hadFocus) (opener || document.getElementById("reskin-main") || document.body).focus({ preventScroll: true });
    opener = null;
  }
  if (prompt) {
    prompt.addEventListener("click", function (event) {
      var button = event.target.closest && event.target.closest("button[data-consent]");
      if (!button) return;
      var choice = button.getAttribute("data-consent") === "granted" ? "granted" : "denied";
      saveChoice(choice);
      hide();
      if (choice === "granted") start();
      else stop();
    });
    document.querySelectorAll("[data-analytics-consent-slot]").forEach(function (slot) { slot.hidden = false; });
    document.querySelectorAll("[data-analytics-consent-open]").forEach(function (button) {
      button.addEventListener("click", function () { show(button); });
    });
    if (!observer) window.addEventListener("resize", reserve);
  }

  var choice = storedChoice();
  if (choice === "granted") start();
  else if (choice === "" && prompt) show();
})();
