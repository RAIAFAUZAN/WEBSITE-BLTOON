(function () {
  var root = document.documentElement;
  if (root) {
    root.classList.add("motion-enabled");
  }

  function clamp(value, min, max) {
    return Math.min(max, Math.max(min, value));
  }

  function normalizePath(pathname) {
    return String(pathname || "/").replace(/\/+$/, "") || "/";
  }

  function getRouteName(href) {
    var path = "";

    try {
      path = normalizePath(new URL(href, window.location.href).pathname);
    } catch (err) {
      path = normalizePath(String(href || ""));
    }

    if (/\/home\.html$/i.test(path)) {
      return "original";
    }
    if (/\/kategori\.html$/i.test(path)) {
      return "kategori";
    }
    if (/\/populer\.html$/i.test(path)) {
      return "populer";
    }
    if (/\/kanvas\.html$/i.test(path)) {
      return "kanvas";
    }
    if (/\/manga\.php$/i.test(path)) {
      return "manga";
    }
    return "default";
  }

  function ensureRouteCurtain() {
    var curtain = document.querySelector(".route-transition-curtain");
    if (curtain) {
      return curtain;
    }

    curtain = document.createElement("div");
    curtain.className = "route-transition-curtain";
    curtain.setAttribute("aria-hidden", "true");
    document.body.appendChild(curtain);
    return curtain;
  }

  function isBackForwardNavigation() {
    var navEntries = [];

    try {
      navEntries = window.performance.getEntriesByType("navigation");
    } catch (err) {
      navEntries = [];
    }

    if (
      navEntries &&
      navEntries[0] &&
      String(navEntries[0].type || "") === "back_forward"
    ) {
      return true;
    }

    try {
      return window.performance.navigation.type === 2;
    } catch (err) {
      return false;
    }
  }

  function resetRouteTransition(curtain) {
    root.classList.add("motion-loaded");

    if (document.body) {
      document.body.classList.remove(
        "page-leaving",
        "route-leaving",
        "route-entering",
      );
    }

    if (curtain) {
      curtain.style.opacity = "";
      curtain.style.visibility = "";
      curtain.style.transform = "";
      curtain.style.animation = "";
    }
  }

  function setCurtainTone(curtain, routeName) {
    if (!curtain) {
      return;
    }

    var tones = {
      original: {
        glow: "rgba(0, 216, 131, 0.3)",
        glowAlt: "rgba(17, 24, 39, 0.18)",
        base: "#f2fbf6",
      },
      kategori: {
        glow: "rgba(47, 122, 255, 0.24)",
        glowAlt: "rgba(0, 216, 131, 0.18)",
        base: "#f5f8ff",
      },
      populer: {
        glow: "rgba(255, 123, 53, 0.24)",
        glowAlt: "rgba(255, 210, 63, 0.16)",
        base: "#fff8f2",
      },
      kanvas: {
        glow: "rgba(123, 92, 255, 0.22)",
        glowAlt: "rgba(0, 216, 131, 0.16)",
        base: "#f7f4ff",
      },
      manga: {
        glow: "rgba(0, 216, 131, 0.22)",
        glowAlt: "rgba(17, 24, 39, 0.16)",
        base: "#f7fafc",
      },
      default: {
        glow: "rgba(0, 216, 131, 0.18)",
        glowAlt: "rgba(17, 24, 39, 0.12)",
        base: "#f8fafc",
      },
    };

    var tone = tones[routeName] || tones.default;
    curtain.style.setProperty("--route-curtain-glow", tone.glow);
    curtain.style.setProperty("--route-curtain-glow-alt", tone.glowAlt);
    curtain.style.setProperty("--route-curtain-base", tone.base);
  }

  function isInternalNavigableLink(anchor) {
    if (!anchor || !anchor.getAttribute) {
      return false;
    }

    var href = anchor.getAttribute("href") || "";
    if (!href || href === "#" || href.indexOf("javascript:") === 0) {
      return false;
    }
    if (anchor.hasAttribute("download")) {
      return false;
    }
    if ((anchor.getAttribute("target") || "").trim() === "_blank") {
      return false;
    }
    if (href.indexOf("mailto:") === 0 || href.indexOf("tel:") === 0) {
      return false;
    }

    var url;
    try {
      url = new URL(anchor.href, window.location.href);
    } catch (err) {
      return false;
    }

    if (url.origin !== window.location.origin) {
      return false;
    }

    var current = new URL(window.location.href);
    if (
      url.pathname === current.pathname &&
      url.search === current.search &&
      url.hash === current.hash
    ) {
      return false;
    }

    if (
      url.pathname === current.pathname &&
      url.search === current.search &&
      url.hash !== ""
    ) {
      return false;
    }

    return true;
  }

  function setupPageTransitions() {
    var transitionKey = "bltoon.route.transition";
    var currentRoute = getRouteName(window.location.href);
    var curtain = ensureRouteCurtain();
    var skipRouteIntro = isBackForwardNavigation();
    document.body.setAttribute("data-route-name", currentRoute);
    setCurtainTone(curtain, currentRoute);

    if (skipRouteIntro) {
      resetRouteTransition(curtain);
      try {
        window.sessionStorage.removeItem(transitionKey);
      } catch (err) {}
    }

    window.addEventListener("pageshow", function (event) {
      if (event.persisted || isBackForwardNavigation()) {
        resetRouteTransition(curtain);
        try {
          window.sessionStorage.removeItem(transitionKey);
        } catch (err) {}
      }
    });

    window.addEventListener("pagehide", function () {
      resetRouteTransition(curtain);
    });

    window.addEventListener("popstate", function () {
      resetRouteTransition(curtain);
    });

    try {
      var saved = window.sessionStorage.getItem(transitionKey);
      if (saved) {
        var payload = JSON.parse(saved);
        var isFresh = Date.now() - Number(payload && payload.at) < 2200;
        var sameTarget =
          normalizePath(payload && payload.to) ===
          normalizePath(window.location.pathname);

        if (!skipRouteIntro && isFresh && sameTarget) {
          document.body.classList.add("route-entering");
          setCurtainTone(
            curtain,
            payload && payload.routeTo ? payload.routeTo : currentRoute,
          );
          window.setTimeout(function () {
            document.body.classList.remove("route-entering");
          }, 760);
        }

        window.sessionStorage.removeItem(transitionKey);
      }
    } catch (err) {}

    document.addEventListener("click", function (event) {
      if (
        event.defaultPrevented ||
        event.button !== 0 ||
        event.metaKey ||
        event.ctrlKey ||
        event.shiftKey ||
        event.altKey
      ) {
        return;
      }

      var anchor =
        event.target && event.target.closest
          ? event.target.closest("a[href]")
          : null;
      if (!isInternalNavigableLink(anchor)) {
        return;
      }

      event.preventDefault();
      var nextRoute = getRouteName(anchor.href);
      document.body.classList.add("page-leaving", "route-leaving");
      setCurtainTone(curtain, nextRoute);

      try {
        window.sessionStorage.setItem(
          transitionKey,
          JSON.stringify({
            to: normalizePath(
              new URL(anchor.href, window.location.href).pathname,
            ),
            at: Date.now(),
            routeFrom: currentRoute,
            routeTo: nextRoute,
          }),
        );
      } catch (err) {}

      window.setTimeout(function () {
        window.location.href = anchor.href;
      }, 120);
    });

    window.requestAnimationFrame(function () {
      root.classList.add("motion-loaded");
    });
  }

  function setupRevealMotion() {
    var candidates = document.querySelectorAll(
      ".hero, .section, .promo, .dashboard-section, .manga-detail-main, .manga-section-card, .auth-shell, .profile-layout, .profile-hero, .dash-card, .chapter-item, .landing-refined-feature-card, .landing-refined-route, .landing-refined-highlight, .landing-refined-mini-card, .home-feature-card, .home-mini-card, .profile-card, .page-hero, .page-highlight-card, .page-stat-card, .page-section-shell, .discover-grid-shell, .popular-stream-shell, .canvas-stage-shell",
    );

    if (!candidates.length) {
      return;
    }

    var index = 0;
    candidates.forEach(function (node) {
      if (!node.classList.contains("motion-reveal")) {
        node.classList.add("motion-reveal");
      }
      node.style.setProperty("--motion-delay", String((index % 6) * 45) + "ms");
      index += 1;
    });

    if (!("IntersectionObserver" in window)) {
      candidates.forEach(function (node) {
        node.classList.add("is-visible");
      });
      return;
    }

    var observer = new IntersectionObserver(
      function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting) {
            entry.target.classList.add("is-visible");
            observer.unobserve(entry.target);
          }
        });
      },
      {
        threshold: 0.12,
        rootMargin: "0px 0px -40px 0px",
      },
    );

    candidates.forEach(function (node) {
      observer.observe(node);
    });
  }

  function applyAvatarSize(icon, size) {
    var finalSize = clamp(parseInt(size || 38, 10) || 38, 30, 82);
    icon.style.setProperty("--profile-icon-size", finalSize + "px");
    icon.dataset.avatarSize = String(finalSize);

    var label = icon.querySelector("span");
    if (label) {
      label.style.fontSize = Math.max(13, Math.round(finalSize * 0.36)) + "px";
    }
  }

  function setupAvatarZoom() {
    var icons = Array.prototype.slice.call(
      document.querySelectorAll(".profile-icon"),
    );
    var panels = Array.prototype.slice.call(
      document.querySelectorAll("[data-avatar-size-panel]"),
    );
    if (!icons.length) {
      return;
    }

    var storageKey = "bltoon.avatar.size";
    var stored = parseInt(window.localStorage.getItem(storageKey) || "38", 10);
    var baseSize = clamp(stored || 38, 30, 82);

    function syncPanelUi(size) {
      panels.forEach(function (panel) {
        var slider = panel.querySelector("[data-avatar-size-slider]");
        var valueNodes = panel.querySelectorAll("[data-avatar-size-value]");
        var presetButtons = panel.querySelectorAll("[data-avatar-size-preset]");

        if (slider) {
          slider.value = String(size);
          slider.style.setProperty("--avatar-slider-fill", String(size));
        }

        valueNodes.forEach(function (node) {
          node.textContent = String(size);
        });

        presetButtons.forEach(function (button) {
          var presetSize = parseInt(
            button.getAttribute("data-avatar-size-preset") || "0",
            10,
          );
          var isActive = size === clamp(presetSize || 0, 30, 82);
          button.classList.toggle("is-active", isActive);
          button.setAttribute("aria-pressed", isActive ? "true" : "false");
        });
      });
    }

    function applyAll(size) {
      baseSize = clamp(size, 30, 82);
      window.localStorage.setItem(storageKey, String(baseSize));
      icons.forEach(function (icon) {
        applyAvatarSize(icon, baseSize);
      });
      syncPanelUi(baseSize);
    }

    icons.forEach(function (icon, idx) {
      applyAvatarSize(icon, baseSize);
      if (
        !icon.hasAttribute("data-avatar-size-preview") &&
        !icon.closest("[data-avatar-size-panel]")
      ) {
        icon.title =
          "Klik untuk profil. Atur ukuran icon profile dari halaman profil.";
      }
    });

    panels.forEach(function (panel) {
      var slider = panel.querySelector("[data-avatar-size-slider]");
      var presetButtons = panel.querySelectorAll("[data-avatar-size-preset]");

      if (slider && slider.dataset.avatarSliderReady !== "1") {
        slider.dataset.avatarSliderReady = "1";
        slider.addEventListener("input", function () {
          var next = parseInt(slider.value || String(baseSize), 10) || baseSize;
          applyAll(next);
        });
      }

      presetButtons.forEach(function (button) {
        if (button.dataset.avatarPresetReady === "1") {
          return;
        }
        button.dataset.avatarPresetReady = "1";
        button.addEventListener("click", function () {
          var preset =
            parseInt(
              button.getAttribute("data-avatar-size-preset") ||
                String(baseSize),
              10,
            ) || baseSize;
          applyAll(preset);
        });
      });
    });

    syncPanelUi(baseSize);
  }

  document.addEventListener("DOMContentLoaded", function () {
    setupPageTransitions();
    setupRevealMotion();
    setupAvatarZoom();
  });
})();
