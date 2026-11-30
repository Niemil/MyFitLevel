/* Tap a name icon (supporter heart, founder crown, admin/mod shield, team, title) to read what it is.
   Arrows or swipe move between all icons next to the same name. */
(function () {
  'use strict';
  var root = null, group = [], idx = 0, opener = null, tx = null;

  function build() {
    root = document.createElement('div');
    root.className = 'nbm';
    root.hidden = true;
    root.setAttribute('role', 'dialog');
    root.setAttribute('aria-modal', 'true');
    root.setAttribute('aria-labelledby', 'nbm-t');
    root.innerHTML =
      '<div class="nbm-bg" data-close="1"></div>' +
      '<div class="nbm-box">' +
      '<button type="button" class="nbm-x" aria-label="Close" data-close="1">&times;</button>' +
      '<div class="nbm-row">' +
      '<button type="button" class="nbm-nav" data-dir="-1" aria-label="Previous icon">&#8249;</button>' +
      '<div class="nbm-icon" aria-hidden="true"></div>' +
      '<button type="button" class="nbm-nav" data-dir="1" aria-label="Next icon">&#8250;</button>' +
      '</div>' +
      '<h2 id="nbm-t" class="nbm-title"></h2>' +
      '<p class="nbm-d"></p>' +
      '<p class="nbm-h"><b>How to get it</b><span></span></p>' +
      '<a class="btn nbm-go" href="#"></a>' +
      '<div class="nbm-dots" aria-hidden="true"></div>' +
      '</div>';
    document.body.appendChild(root);
    root.addEventListener('click', function (e) {
      var t = e.target;
      if (t.closest('[data-close]')) { close(); return; }
      var nav = t.closest('.nbm-nav');
      if (nav) { go(parseInt(nav.getAttribute('data-dir'), 10)); }
    });
    root.addEventListener('touchstart', function (e) { tx = e.touches[0].clientX; }, { passive: true });
    root.addEventListener('touchend', function (e) {
      if (tx === null) { return; }
      var dx = e.changedTouches[0].clientX - tx;
      tx = null;
      if (Math.abs(dx) > 50) { go(dx < 0 ? 1 : -1); }
    }, { passive: true });
  }

  function show() {
    var el = group[idx];
    var icon = root.querySelector('.nbm-icon');
    icon.className = 'nbm-icon nbm-t-' + el.getAttribute('data-nb');
    icon.textContent = '';
    for (var i = 0; i < el.childNodes.length; i++) { icon.appendChild(el.childNodes[i].cloneNode(true)); }
    root.querySelector('.nbm-title').textContent = el.getAttribute('data-t') || '';
    root.querySelector('.nbm-d').textContent = el.getAttribute('data-d') || '';
    root.querySelector('.nbm-h span').textContent = ' ' + (el.getAttribute('data-h') || '');
    var go_ = root.querySelector('.nbm-go');
    var u = el.getAttribute('data-u');
    if (u) { go_.hidden = false; go_.setAttribute('href', u); go_.textContent = el.getAttribute('data-ul') || 'Read more'; }
    else { go_.hidden = true; }
    var many = group.length > 1;
    var navs = root.querySelectorAll('.nbm-nav');
    for (var n = 0; n < navs.length; n++) { navs[n].style.visibility = many ? 'visible' : 'hidden'; }
    var dots = root.querySelector('.nbm-dots');
    dots.textContent = '';
    if (many) {
      for (var d = 0; d < group.length; d++) {
        var s = document.createElement('span');
        if (d === idx) { s.className = 'on'; }
        dots.appendChild(s);
      }
    }
    // restart the icon animation
    icon.style.animation = 'none';
    void icon.offsetWidth;
    icon.style.animation = '';
  }

  function open(el) {
    if (!root) { build(); }
    var box = el.closest('.nbs');
    group = box ? Array.prototype.slice.call(box.querySelectorAll('.nb')) : [el];
    idx = Math.max(0, group.indexOf(el));
    opener = el;
    show();
    root.hidden = false;
    document.documentElement.classList.add('nbm-lock');
    requestAnimationFrame(function () { root.classList.add('on'); });
    root.querySelector('.nbm-x').focus();
  }

  function close() {
    if (!root || root.hidden) { return; }
    root.classList.remove('on');
    root.hidden = true;
    document.documentElement.classList.remove('nbm-lock');
    if (opener && opener.focus) { try { opener.focus({ preventScroll: true }); } catch (e) { /* ignore */ } }
  }

  function go(dir) {
    if (group.length < 2) { return; }
    idx = (idx + dir + group.length) % group.length;
    show();
  }

  // capture phase so icons inside links or summaries do not also navigate or toggle
  document.addEventListener('click', function (e) {
    var el = e.target.closest ? e.target.closest('.nb') : null;
    if (!el) { return; }
    e.preventDefault();
    e.stopPropagation();
    open(el);
  }, true);

  document.addEventListener('keydown', function (e) {
    if (root && !root.hidden) {
      if (e.key === 'Escape') { e.preventDefault(); close(); }
      else if (e.key === 'ArrowLeft') { e.preventDefault(); go(-1); }
      else if (e.key === 'ArrowRight') { e.preventDefault(); go(1); }
      else if (e.key === 'Tab') {
        var f = root.querySelectorAll('button, a[href]:not([hidden])');
        var vis = Array.prototype.filter.call(f, function (x) { return x.offsetParent !== null && x.style.visibility !== 'hidden'; });
        if (!vis.length) { return; }
        var first = vis[0], last = vis[vis.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
      }
      return;
    }
    if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('nb')) {
      e.preventDefault();
      open(e.target);
    }
  });
})();
