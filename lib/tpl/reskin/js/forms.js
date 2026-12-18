(function () {
  "use strict";
  var page = document.querySelector(".reskin-layout-metacentrum .reskin-page");
  if (!page || page.dataset.formsReady) return;
  page.dataset.formsReady = "true";

  page.querySelectorAll("ul.tabs > li > strong").forEach(function (current) {
    current.setAttribute("aria-current", "page");
  });
  page.querySelectorAll(".pagenav button, .pagenav a").forEach(function (control) {
    if (!control.hasAttribute("aria-label")) control.setAttribute("aria-label", control.textContent.trim());
  });
})();
