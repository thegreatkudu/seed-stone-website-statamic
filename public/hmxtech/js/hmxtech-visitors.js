/*
 * Website Traffic section: refreshes the live figures every 30 seconds
 * while the page is visible. Markup: layout/webflow/visitors.antlers.html.
 * Each refresh also keeps the reader counted as online.
 */
(function () {
  "use strict";
  var section = document.querySelector("[data-visits]");
  if (!section || !window.fetch) return;

  var url = section.getAttribute("data-live-url");
  var every = 30000;
  var timer = null;
  var calm = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  var format = function (n) { return Math.round(n).toLocaleString("en-US"); };

  function animate(el, to) {
    var from = parseInt(String(el.textContent).replace(/[^\d]/g, ""), 10) || 0;
    if (from === to) return;
    el.classList.add("is-changed");
    window.setTimeout(function () { el.classList.remove("is-changed"); }, 1600);
    if (calm) { el.textContent = format(to); return; }
    var start = null;
    function step(t) {
      if (start === null) start = t;
      var k = Math.min(1, (t - start) / 700);
      el.textContent = format(from + (to - from) * (1 - Math.pow(1 - k, 3)));
      if (k < 1) window.requestAnimationFrame(step);
    }
    window.requestAnimationFrame(step);
  }

  function refresh() {
    fetch(url, { headers: { Accept: "application/json" }, credentials: "same-origin" })
      .then(function (res) { return res.ok ? res.json() : null; })
      .then(function (data) {
        if (!data) return;
        section.querySelectorAll("[data-visits-figure]").forEach(function (el) {
          var key = el.getAttribute("data-visits-figure");
          if (typeof data[key] === "number") animate(el, data[key]);
        });
        var time = section.querySelector("[data-visits-updated]");
        if (time && data.updated_at) {
          var d = new Date(data.updated_at);
          time.setAttribute("datetime", data.updated_at);
          time.textContent = ("0" + d.getHours()).slice(-2) + ":" + ("0" + d.getMinutes()).slice(-2);
        }
      })
      .catch(function () {});
  }

  function start() { stop(); timer = window.setInterval(refresh, every); }
  function stop() { if (timer) window.clearInterval(timer); timer = null; }

  document.addEventListener("visibilitychange", function () {
    if (document.hidden) { stop(); } else { refresh(); start(); }
  });
  start();
})();
