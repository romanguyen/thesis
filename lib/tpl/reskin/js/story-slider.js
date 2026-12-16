// The strip is a native scroll container (css/home.css): swipe, trackpad, Shift+wheel and keyboard focus move it,
// snapping stops at card edges and nothing moves it on its own. This script only adds the buttons. Each slides the
// strip by one card (0.45s ease-out); both mirror the scroll ends, so there is no
// position of its own to keep in step with the browser.
(function () {
  var sliders = document.querySelectorAll("[data-story-slider]");
  if (!sliders.length) return;

  var DURATION = 450;

  // Ease-out cubic, close to cubic-bezier(0.22, 0.61, 0.36, 1).
  var ease = function (t) {
    return 1 - Math.pow(1 - t, 3);
  };

  sliders.forEach(function (slider) {
    var viewport = slider.querySelector(".reskin-story-viewport");
    var items = slider.querySelectorAll(".reskin-story-item");
    var prev = slider.querySelector("[data-story-prev]");
    var next = slider.querySelector("[data-story-next]");
    var controls = slider.querySelector(".reskin-story-controls");

    if (!viewport || !items.length) return;

    var frame = 0;
    var goal = 0;

    var setDisabled = function (button, disabled) {
      if (!button) return;
      button.disabled = disabled;
      button.setAttribute("aria-disabled", disabled ? "true" : "false");
    };

    // Ends come from the scroll position (during a slide, from where it is going); 1px tolerates subpixel layout.
    var update = function () {
      var max = viewport.scrollWidth - viewport.clientWidth;
      var position = frame ? goal : viewport.scrollLeft;
      setDisabled(prev, position <= 1);
      setDisabled(next, position >= max - 1);
      if (controls) controls.style.display = max > 1 ? "" : "none";
    };

    var jump = function (left) {
      viewport.scrollTo({ left: left, behavior: "instant" });
    };

    // Snapping pauses while the script moves the strip and resumes on the card edge it reaches.
    var stop = function () {
      if (!frame) return;
      window.cancelAnimationFrame(frame);
      frame = 0;
      viewport.style.scrollSnapType = "";
    };

    var slide = function (target) {
      stop();
      goal = target;
      // Reduced motion leaves scroll-behavior at auto : move at once.
      if (window.getComputedStyle(viewport).scrollBehavior !== "smooth") {
        jump(target);
        update();
        return;
      }
      var from = viewport.scrollLeft;
      var start = null;
      viewport.style.scrollSnapType = "none";
      var step = function (now) {
        if (start === null) start = now;
        var progress = Math.min(1, (now - start) / DURATION);
        jump(from + (target - from) * ease(progress));
        if (progress < 1) {
          frame = window.requestAnimationFrame(step);
        } else {
          frame = 0;
          viewport.style.scrollSnapType = "";
          update();
        }
      };
      frame = window.requestAnimationFrame(step);
      update();
    };

    // One card is the distance between two card starts (card width plus the track gap).
    var move = function (direction) {
      var step =
        items.length > 1
          ? items[1].getBoundingClientRect().left - items[0].getBoundingClientRect().left
          : viewport.clientWidth;
      var max = viewport.scrollWidth - viewport.clientWidth;
      var from = frame ? goal : viewport.scrollLeft;
      slide(Math.max(0, Math.min(max, Math.round(from / step + direction) * step)));
    };

    if (prev)
      prev.addEventListener("click", function () {
        move(-1);
      });
    if (next)
      next.addEventListener("click", function () {
        move(1);
      });
    viewport.addEventListener("scroll", update, { passive: true });
    // The reader takes over: swiping, scrolling or moving focus ends a slide where it is.
    ["wheel", "touchstart", "pointerdown", "focusin"].forEach(function (type) {
      viewport.addEventListener(
        type,
        function () {
          stop();
          update();
        },
        { passive: true },
      );
    });

    if (window.ResizeObserver) new ResizeObserver(update).observe(viewport);
    else window.addEventListener("resize", update);

    update();
  });
})();
