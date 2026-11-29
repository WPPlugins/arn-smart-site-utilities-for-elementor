(function () {
  "use strict";

  const runtime = window.arnsmesuLifecycle;
  if (!runtime || typeof runtime.register !== "function") return;
  const registerCleanup = runtime.registerCleanup;
  const managedEvent = runtime.managedEvent;
  const managedObserver = runtime.managedObserver;

  // The image of a hidden slide whose addresses wait in data-src, data-srcset and
  // data-sizes (Pro VDX-P-278) gets them back, so the browser fetches it.
  function wakeSlide(slide) {
    slide.querySelectorAll("source[data-srcset], img[data-src], img[data-srcset]").forEach(function (element) {
      ["sizes", "srcset", "src"].forEach(function (name) {
        const value = element.getAttribute("data-" + name);
        if (value === null) return;
        element.setAttribute(name, value);
        element.removeAttribute("data-" + name);
      });
    });
  }

  // The slides after the first keep their image addresses in data attributes, as
  // Chrome fetches a lazy image of a hidden slide at page open. A slide gets its
  // image just before it is shown; so that it does not appear empty for a moment,
  // once the slider is near the screen the next slide's image comes after the page
  // has loaded, and the previous slide's too when the visitor reaches for the
  // slider: the pointer over it (a tap sends mouseenter before its click) or the
  // focus in it. Returns the call that marks the active slide.
  function slidePreloader(root, slides) {
    let nearScreen = !("IntersectionObserver" in window);
    let loaded = document.readyState === "complete";
    let reached = false;
    let current = 0;

    function load(index) {
      const slide = slides[(index + slides.length) % slides.length];
      if (!slide) return;
      wakeSlide(slide);
      const image = slide.querySelector('img[loading="lazy"]');
      if (image) image.loading = "eager";
    }

    function around(index) {
      current = index;
      wakeSlide(slides[index]);
      if (!nearScreen) return;
      if (loaded || reached) {
        load(index);
        load(index + 1);
      }
      if (reached) load(index - 1);
    }

    function reach() {
      if (reached) return;
      reached = true;
      around(current);
    }

    if (!loaded) {
      managedEvent(root, window, "load", function () {
        loaded = true;
        around(current);
      });
    }
    managedEvent(root, root, "mouseenter", reach);
    managedEvent(root, root, "focusin", reach);

    if (!nearScreen) {
      const observer = new IntersectionObserver(function (entries) {
        const visible = entries.some(function (entry) {
          return entry.isIntersecting;
        });
        if (!visible) return;
        observer.disconnect();
        nearScreen = true;
        around(current);
      }, { rootMargin: "200px 0px" });
      observer.observe(root);
      managedObserver(root, observer);
    }

    return around;
  }

  // First load animation, the same as in ARN Smart Vendix. The stylesheets play
  // it on the first content of a widget as soon as it is drawn, so a widget on
  // screen does not wait for this script. A widget that starts below the screen
  // is held (is-intro-waiting) and plays when it comes into view. is-intro-done
  // ends it after it has run (0.18s delay, three 90ms steps, 0.8s), at once with
  // reduced motion; a slide change ends it early (endIntro). In the editor each
  // new render plays it and nothing is held, so the content is never left hidden
  // there.
  const introTime = 1300;
  const intros = new WeakMap();

  function initIntro(root) {
    if (!root || intros.has(root)) return;

    const intro = { done: false, waiting: [] };
    let timer = 0;

    intro.finish = function () {
      if (intro.done) return;
      intro.done = true;
      window.clearTimeout(timer);
      root.classList.remove("is-intro-waiting");
      root.classList.add("is-intro-done");
      intro.waiting.splice(0).forEach(function (callback) {
        callback();
      });
    };
    intros.set(root, intro);
    registerCleanup(root, function () {
      window.clearTimeout(timer);
      intros.delete(root);
    });

    const reduced = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (reduced) {
      intro.finish();
      return;
    }

    const editor = document.body && document.body.classList.contains("elementor-editor-active");
    const box = root.getBoundingClientRect();
    if (
      editor ||
      !("IntersectionObserver" in window) ||
      (box.bottom > 0 && box.top < window.innerHeight)
    ) {
      // On screen or in the editor: the stylesheet is already playing it.
      timer = window.setTimeout(intro.finish, introTime);
      return;
    }

    // The hold must always end once the widget can be seen. The observer starts
    // it when a fifth of the widget (or of the screen, for a widget taller than
    // the screen) is in view. Scrolling and resizing check the same, and a page
    // scrolled to its end releases any widget in view however little of it
    // shows. Any part left in view for a second releases it as well, and so
    // does printing.
    root.classList.add("is-intro-waiting");
    let released = false;
    let frame = 0;
    let glimpse = 0;

    function enoughInView(rect) {
      const shown = Math.min(rect.bottom, window.innerHeight) - Math.max(rect.top, 0);
      return shown > 0 && shown >= Math.min(rect.height, window.innerHeight) * 0.2;
    }

    function check() {
      frame = 0;
      const rect = root.getBoundingClientRect();
      const page = document.documentElement;
      const atEnd = window.innerHeight + window.scrollY >= page.scrollHeight - 2;
      if (enoughInView(rect) || (atEnd && rect.top < window.innerHeight && rect.bottom > 0)) release();
    }

    function onMove() {
      if (!frame) frame = window.requestAnimationFrame(check);
    }

    const observer = new IntersectionObserver(function (entries) {
      const entry = entries[entries.length - 1];
      if (entry.isIntersecting && enoughInView(entry.boundingClientRect)) {
        release();
      } else if (entry.isIntersecting) {
        if (!glimpse) glimpse = window.setTimeout(release, 1000);
      } else {
        window.clearTimeout(glimpse);
        glimpse = 0;
      }
    }, { threshold: [0, 0.2, 0.5, 1] });

    function stopWatching() {
      observer.disconnect();
      window.cancelAnimationFrame(frame);
      window.clearTimeout(glimpse);
      window.removeEventListener("scroll", onMove);
      window.removeEventListener("resize", onMove);
      window.removeEventListener("beforeprint", release);
    }

    function release() {
      if (released) return;
      released = true;
      stopWatching();
      // Without the hold the stylesheet starts the animation from the beginning.
      root.classList.remove("is-intro-waiting");
      timer = window.setTimeout(intro.finish, introTime);
    }

    observer.observe(root);
    window.addEventListener("scroll", onMove, { passive: true });
    window.addEventListener("resize", onMove, { passive: true });
    window.addEventListener("beforeprint", release);
    registerCleanup(root, stopWatching);
  }

  // Runs callback once the first load animation of root has ended (at once
  // when it has, or when root has none).
  function afterIntro(root, callback) {
    const intro = intros.get(root);
    if (!intro || intro.done) callback();
    else intro.waiting.push(callback);
  }

  function introDone(root) {
    const intro = intros.get(root);
    return !intro || intro.done;
  }

  function endIntro(root) {
    const intro = intros.get(root);
    if (intro) intro.finish();
  }

  // ARN Hero Slider: arrows, dots, the arrow keys and the autoplay change the
  // slides (swipe and drag are Vendix only).
  function initHero(hero) {
    if (!hero || hero.dataset.arnsmesuHeroReady === "1") return;
    const slides = Array.from(hero.querySelectorAll(".arnsmesu-hero__slide"));
    if (slides.length < 2) return;
    hero.dataset.arnsmesuHeroReady = "1";

    const prev = hero.querySelector(".arnsmesu-hero__arrow--prev");
    const next = hero.querySelector(".arnsmesu-hero__arrow--next");
    const dots = Array.from(hero.querySelectorAll(".arnsmesu-hero__dots button"));
    const toggle = hero.querySelector(".arnsmesu-hero__toggle");

    let config = {};
    try {
      config = JSON.parse(hero.dataset.config || "{}");
    } catch (error) {
      config = {};
    }

    let index = 0;
    let timer = null;
    const motionQuery = window.matchMedia
      ? window.matchMedia("(prefers-reduced-motion: reduce)")
      : null;

    // The visitor's choice on the play / pause button: "play", "pause" or none
    // yet. Without a choice the autoplay runs unless the visitor prefers
    // reduced motion; pressing play starts it then too.
    let choice = "";

    function playing() {
      if (choice) return choice === "play";
      return !(motionQuery && motionQuery.matches);
    }

    function renderToggle() {
      if (!toggle) return;
      const on = playing();
      toggle.dataset.state = on ? "playing" : "paused";
      toggle.setAttribute("aria-label", toggle.getAttribute(on ? "data-label-pause" : "data-label-play") || "");
    }
    const preload = slidePreloader(hero, slides);

    // The slides glide to their places with the slide transition; the classes
    // that hold them there are removed once it has run.
    const settleTime = Math.max(150, Number(config.speed || 800)) + 50;
    const settleClasses = [
      "is-front",
      "is-from-left",
      "is-from-right",
      "is-to-left",
      "is-to-right",
    ];
    let settleTimer = 0;

    function isRtl() {
      return hero.getAttribute("dir") === "rtl" || window.getComputedStyle(hero).direction === "rtl";
    }

    // Transitions are off for this moment, so a slide that went out one side
    // does not sweep across the hero on the way to its usual place.
    function finishSettle() {
      if (!settleTimer) return;
      window.clearTimeout(settleTimer);
      settleTimer = 0;
      hero.classList.add("is-instant");
      slides.forEach(function (slide) {
        settleClasses.forEach(function (name) {
          slide.classList.remove(name);
        });
      });
      void hero.offsetWidth;
      hero.classList.remove("is-instant");
    }

    // The incoming slide starts on the side it comes from: the end side going
    // forward (the right, or the left on RTL pages) and the start side going
    // back, also when the change wraps around. It stays on top while the
    // leaving slide goes out the other way.
    function placeSlides(leaving, incoming, forward) {
      const fromRight = forward !== isRtl();

      hero.classList.add("is-instant");
      incoming.classList.add(fromRight ? "is-from-right" : "is-from-left");
      void hero.offsetWidth;
      hero.classList.remove("is-instant");
      incoming.classList.remove("is-from-right", "is-from-left");
      incoming.classList.add("is-front");
      leaving.classList.add(fromRight ? "is-to-left" : "is-to-right");
      settleTimer = window.setTimeout(finishSettle, settleTime);
    }

    // step: 1 forward, -1 back (a dot passes the difference). The first slide passes none.
    function show(target, step) {
      finishSettle();
      const previous = index;
      index = (target + slides.length) % slides.length;
      if (index !== previous) endIntro(hero);
      if (step && index !== previous) placeSlides(slides[previous], slides[index], step > 0);
      preload(index);

      slides.forEach(function (slide, i) {
        const active = i === index;
        slide.classList.toggle("is-active", active);
        slide.setAttribute("aria-hidden", active ? "false" : "true");
        slide
          .querySelectorAll("a, button, input, select, textarea, [tabindex]")
          .forEach(function (control) {
            if (active) control.removeAttribute("tabindex");
            else control.setAttribute("tabindex", "-1");
          });
      });

      dots.forEach(function (dot, i) {
        dot.classList.toggle("is-active", i === index);
        dot.setAttribute("aria-current", i === index ? "true" : "false");
      });
    }

    // The autoplay waits until the first load animation has ended.
    function restart() {
      window.clearInterval(timer);
      renderToggle();
      if (
        config.autoplay &&
        playing() &&
        !document.hidden &&
        introDone(hero)
      ) {
        timer = window.setInterval(
          function () {
            show(index + 1, 1);
          },
          Math.max(2000, Number(config.delay || 6000)),
        );
      }
    }

    if (prev)
      managedEvent(hero, prev, "click", function () {
        show(index - 1, -1);
        restart();
      });
    if (next)
      managedEvent(hero, next, "click", function () {
        show(index + 1, 1);
        restart();
      });

    dots.forEach(function (dot) {
      managedEvent(hero, dot, "click", function () {
        const target = Number(dot.dataset.index || 0);
        show(target, target - index);
        restart();
      });
    });

    // Play starts the autoplay at once, also while the pointer or the focus
    // is on the hero; pause holds it until the visitor presses play.
    if (toggle)
      managedEvent(hero, toggle, "click", function () {
        choice = playing() ? "pause" : "play";
        restart();
      });

    managedEvent(hero, hero, "keydown", function (event) {
      if (event.key !== "ArrowLeft" && event.key !== "ArrowRight") return;
      event.preventDefault();
      // The arrow key toward the end of the line goes forward.
      const step = (event.key === "ArrowRight") !== isRtl() ? 1 : -1;
      show(index + step, step);
      restart();
    });

    // The pointer over the hero holds the autoplay, so the end of the first
    // load animation starts it only when nothing holds it.
    let hovered = false;
    managedEvent(hero, hero, "mouseenter", function () {
      hovered = true;
      window.clearInterval(timer);
    });
    managedEvent(hero, hero, "mouseleave", function () {
      hovered = false;
      restart();
    });
    managedEvent(hero, hero, "focusin", function () {
      window.clearInterval(timer);
    });
    managedEvent(hero, hero, "focusout", restart);
    managedEvent(hero, document, "visibilitychange", restart);
    if (motionQuery) {
      if (typeof motionQuery.addEventListener === "function") {
        motionQuery.addEventListener("change", restart);
        registerCleanup(hero, function () { motionQuery.removeEventListener("change", restart); });
      } else if (typeof motionQuery.addListener === "function") {
        motionQuery.addListener(restart);
        registerCleanup(hero, function () { motionQuery.removeListener(restart); });
      }
    }
    registerCleanup(hero, function () {
      window.clearInterval(timer);
      timer = null;
      window.clearTimeout(settleTimer);
      delete hero.dataset.arnsmesuHeroReady;
    });
    show(0);
    restart();
    afterIntro(hero, function () {
      if (!hovered && !hero.contains(document.activeElement)) restart();
    });
  }

  function scan(scope) {
    const root = scope && scope.querySelectorAll ? scope : document;
    // The first load animation comes first: the Hero autoplay waits for it.
    runtime.find(root, ".arnsmesu-hero, .arnsmesu-logo-carousel, .arnsmesu-testimonials").forEach(initIntro);
    runtime.find(root, ".arnsmesu-hero").forEach(initHero);
  }

  runtime.register("sliders", ["arnsmesu-hero-slider", "arnsmesu-logo-carousel", "arnsmesu-testimonials"], scan);
})();
