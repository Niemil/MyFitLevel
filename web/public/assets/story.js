/* Front page scroll story: highlights the active step and its phone scene. One observer, no scroll handlers. */
(function () {
  'use strict';
  var root = document.getElementById('story');
  if (!root) { return; }
  var steps = [].slice.call(root.querySelectorAll('.st')), scenes = [].slice.call(root.querySelectorAll('.scene'));
  var cur = -1;
  function count(el) {
    var to = parseInt(el.getAttribute('data-to'), 10) || 0, t0 = performance.now();
    (function f(t) { var k = Math.min(1, (t - t0) / 1600); el.textContent = Math.round(to * (1 - Math.pow(1 - k, 3))); if (k < 1) { requestAnimationFrame(f); } })(t0);
  }
  function show(i) {
    if (i === cur) { return; }
    cur = i;
    steps.forEach(function (s, k) { s.classList.toggle('on', k === i); });
    scenes.forEach(function (s, k) {
      var on = k === i;
      s.classList.toggle('on', on);
      if (on) { [].forEach.call(s.querySelectorAll('[data-to]'), count); }
    });
  }
  if (!('IntersectionObserver' in window)) { steps.forEach(function (s) { s.classList.add('on'); }); show(0); return; }
  var io = new IntersectionObserver(function (es) {
    es.forEach(function (e) { if (e.isIntersecting) { show(steps.indexOf(e.target)); } });
  }, { rootMargin: '-40% 0px -45% 0px', threshold: 0 });
  steps.forEach(function (s) { io.observe(s); });
  show(0);
})();
