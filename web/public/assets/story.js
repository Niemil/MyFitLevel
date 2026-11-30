/* Front page motion. Uses GSAP + ScrollTrigger when available (scrubbed, pinned story, blur and parallax), and a plain observer otherwise. */
(function () {
  'use strict';
  var root = document.getElementById('story');
  var calm = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var G = window.gsap, ST = window.ScrollTrigger;
  var steps = root ? [].slice.call(root.querySelectorAll('.st')) : [], scenes = root ? [].slice.call(root.querySelectorAll('.scene')) : [], caps = root ? [].slice.call(root.querySelectorAll('.cap')) : [], dots = root ? [].slice.call(root.querySelectorAll('.sdots i')) : [];
  var cur = -1;

  function count(el) {
    var to = parseInt(el.getAttribute('data-to'), 10) || 0, t0 = performance.now();
    (function f(t) { var k = Math.min(1, (t - t0) / 1600); el.textContent = Math.round(to * (1 - Math.pow(1 - k, 3))); if (k < 1) { requestAnimationFrame(f); } })(t0);
  }
  /* switches which chapter's inner animations run (ticks, typing, boss hits ...) */
  function show(i, plain) {
    if (i === cur || i < 0) { return; }
    cur = i;
    caps.forEach(function (c, k) { c.classList.toggle('on', k === i); });
    dots.forEach(function (d, k) { d.classList.toggle('on', k === i); });
    scenes.forEach(function (s, k) {
      var on = k === i;
      if (plain) { s.classList.toggle('on', on); }
      else if (on) { s.classList.add('on'); [].forEach.call(s.querySelectorAll('[data-to]'), count); }
      else { s.classList.remove('on'); }
    });
    if (plain) { [].forEach.call(scenes[i].querySelectorAll('[data-to]'), count); }
  }

  /* ---------- fallback: no GSAP or reduced motion ---------- */
  if (!G || !ST || calm) {
    if (root) {
      if (!('IntersectionObserver' in window)) { show(0, true); }
      else {
        var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { show(steps.indexOf(e.target), true); } }); }, { rootMargin: '-45% 0px -45% 0px' });
        steps.forEach(function (s) { io.observe(s); });
        show(0, true);
      }
    }
    return;
  }

  G.registerPlugin(ST);
  ST.config({ ignoreMobileResize: true });
  document.documentElement.classList.add('gsap-on');
  if (root) { root.classList.add('gs'); }

  /* split caption headings into words (each word slides up from a clip) */
  caps.forEach(function (c) {
    var h = c.querySelector('h2 span');
    if (!h || h.getAttribute('data-split')) { return; }
    h.setAttribute('data-split', '1');
    var txt = h.textContent;
    h.textContent = '';
    txt.split(' ').forEach(function (w, i) {
      var o = document.createElement('span'); o.className = 'w'; var n = document.createElement('span'); n.textContent = w; o.appendChild(n); h.appendChild(o);
      if (i < txt.split(' ').length - 1) { h.appendChild(document.createTextNode(' ')); }
    });
  });

  var mm = G.matchMedia();
  mm.add({ wide: '(min-width: 860px)', narrow: '(max-width: 859px)' }, function (ctx) {
    var wide = ctx.conditions.wide;
    if (root) {
      var N = scenes.length, tl = G.timeline({ defaults: { ease: 'power2.inOut' }, scrollTrigger: {
        trigger: root.querySelector('.story-in'), start: 'top top+=58', end: 'bottom bottom', scrub: 0.6,
        onUpdate: function (self) { show(Math.min(N - 1, Math.floor(self.progress * N * 0.9999))); }
      } });
      var entry = [
        { scale: 0.9, y: 40 }, { scale: 0.7, rotate: -6 }, { y: -60, rotate: -3 },
        { x: wide ? -80 : -40 }, { rotationY: 80, transformPerspective: 700 }, { x: wide ? 80 : 40 }
      ];
      scenes.forEach(function (sc, i) {
        G.set(sc, { transition: 'none' });
        if (i > 0) {
          tl.fromTo(sc, Object.assign({ autoAlpha: 0, filter: 'blur(14px)' }, entry[i]), { autoAlpha: 1, filter: 'blur(0px)', scale: 1, x: 0, y: 0, rotate: 0, rotationY: 0, duration: 0.32 }, i - 0.16);
        } else { G.set(sc, { autoAlpha: 1 }); }
        if (i < N - 1) { tl.to(sc, { autoAlpha: 0, filter: 'blur(12px)', scale: 1.08, duration: 0.3 }, i + 0.86); }
      });
      caps.forEach(function (c, i) {
        G.set(c, { transition: 'none' });
        var words = c.querySelectorAll('.w > span'), meta = c.querySelectorAll('.st-k, p');
        if (i > 0) {
          tl.fromTo(c, { autoAlpha: 0 }, { autoAlpha: 1, duration: 0.05 }, i - 0.08);
          tl.fromTo(words, { yPercent: 115, rotate: 6, filter: 'blur(8px)' }, { yPercent: 0, rotate: 0, filter: 'blur(0px)', stagger: 0.04, duration: 0.3 }, i - 0.08);
          tl.fromTo(meta, { y: 16, autoAlpha: 0 }, { y: 0, autoAlpha: 1, stagger: 0.05, duration: 0.25 }, i + 0.04);
        } else { G.set(c, { autoAlpha: 1 }); G.set(words, { yPercent: 0 }); G.set(meta, { autoAlpha: 1, y: 0 }); }
        if (i < N - 1) {
          tl.to(words, { yPercent: -115, filter: 'blur(8px)', stagger: 0.02, duration: 0.22 }, i + 0.82);
          tl.to(meta, { autoAlpha: 0, y: -14, duration: 0.2 }, i + 0.82);
          tl.to(c, { autoAlpha: 0, duration: 0.05 }, i + 1.02);
        }
      });
      // the phone leans a little as you scroll, and its glow changes colour
      tl.fromTo('.story .phone', { rotationY: -10, rotationX: 4, transformPerspective: 900 }, { rotationY: 10, rotationX: -4, ease: 'none', duration: N }, 0);
      tl.to('.story-pin', { '--hue': 150, ease: 'none', duration: N }, 0);
    }

    /* hero fades and drifts away as you leave it */
    var hero = document.querySelector('.hero2 .h2-copy');
    if (hero) {
      G.to(hero, { y: wide ? -70 : -40, opacity: 0.15, filter: 'blur(7px)', ease: 'none', scrollTrigger: { trigger: '.hero2', start: 'bottom 85%', end: 'bottom 10%', scrub: true } });
    }
    var demo = document.querySelector('.h2-demo');
    if (demo) { G.to(demo, { y: wide ? -50 : 0, scale: 0.94, ease: 'none', scrollTrigger: { trigger: '.hero2', start: 'top top', end: 'bottom top', scrub: true } }); }

    /* "Happening now" lines slide in one by one */
    var live = document.querySelectorAll('.livefeed a');
    if (live.length) { G.from(live,  { y: 24, autoAlpha: 0, filter: 'blur(6px)', stagger: 0.05, duration: 0.4, ease: 'power2.out', scrollTrigger: { trigger: '.livefeed', start: 'top 100%', toggleActions: 'play none none reverse' } }); }

    /* AI section */
    var ai = document.querySelector('.ai-big');
    if (ai) {
      G.fromTo(ai, { scale: 0.45, opacity: 0, filter: 'blur(24px)', letterSpacing: '0.2em' }, { scale: 1, opacity: 1, filter: 'blur(0px)', letterSpacing: '-0.06em', ease: 'none', scrollTrigger: { trigger: '.aishow', start: 'top 100%', end: 'top 45%', scrub: 0.3 } });
      G.fromTo('.ai-band span', { xPercent: 10 }, { xPercent: -30, ease: 'none', scrollTrigger: { trigger: '.aishow', start: 'top bottom', end: 'bottom top', scrub: 0.6 } });
      G.from('.aic', { y: 70, autoAlpha: 0, rotate: function (i) { return (i - 1) * 3; }, stagger: 0.1, duration: 0.55, ease: 'power3.out', clearProps: 'transform,filter', scrollTrigger: { trigger: '.aigrid', start: 'top 100%', toggleActions: 'play none none reverse' } });
    }

    /* feature tiles pop in from the middle outwards */
    var tiles = document.querySelectorAll('.fgrid > div');
    if (tiles.length) { G.from(tiles, { y: 40, scale: 0.92, autoAlpha: 0, stagger: { each: 0.045, from: 'center', grid: 'auto' }, duration: 0.45, ease: 'power2.out', clearProps: 'transform,filter', scrollTrigger: { trigger: '.fgrid', start: 'top 100%', toggleActions: 'play none none reverse' } }); }

    /* headings that are not in the story get a sharp reveal */
    G.utils.toArray('.sect > h2, .fidx > h2').forEach(function (h) {
      G.from(h, { y: 24, autoAlpha: 0, filter: 'blur(4px)', duration: 0.45, ease: 'power2.out', scrollTrigger: { trigger: h, start: 'top 100%', toggleActions: 'play none none reverse' } });
    });

    /* ---- more motion further down the page, each section with its own effect ---- */
    var $ = function (sel) { return G.utils.toArray(sel); };
    // dress-up: slides up as it enters, no clipping or blur
    $('.dressdemo .dd-wrap').forEach(function (el) {
      G.from(el, { y: 60, autoAlpha: 0, duration: 0.6, ease: 'power3.out', clearProps: 'transform,opacity,visibility', scrollTrigger: { trigger: el, start: 'top 100%', toggleActions: 'play none none reverse' } });
    });
    // boss: drops in heavy, then keeps a slow tilt while you scroll past
    $('.landboss .gbig').forEach(function (el) {
      G.fromTo(el, { y: -80, scale: 0.6, rotate: -14, autoAlpha: 0 }, { y: 0, scale: 1, rotate: 0, autoAlpha: 1, ease: 'back.out(1.6)', duration: 0.9, scrollTrigger: { trigger: '.landboss', start: 'top 100%', toggleActions: 'play none none reverse' } });
    });
    // promo video grows from a small rounded card to full width
    $('.promo video').forEach(function (v) {
      G.fromTo(v, { scale: 0.88, y: 30, autoAlpha: 0.4 }, { scale: 1, y: 0, autoAlpha: 1, ease: 'none', scrollTrigger: { trigger: v, start: 'top 100%', end: 'top 60%', scrub: 0.3 } });
    });
    // four feature cards: alternate sides with a little rotation
    $('.features .card').forEach(function (c, i) {
      G.from(c, { x: (i % 2 ? 1 : -1) * (wide ? 120 : 50), rotate: (i % 2 ? 1 : -1) * 4, autoAlpha: 0, duration: 0.6, ease: 'power3.out', clearProps: 'transform,filter', scrollTrigger: { trigger: c, start: 'top 100%', toggleActions: 'play none none reverse' } });
    });
    // blog cards fall into place one by one
    G.from('.sect .steps > a.card', { y: 60, rotateX: -25, transformPerspective: 700, transformOrigin: '50% 0', autoAlpha: 0, stagger: 0.12, duration: 0.8, ease: 'power3.out', clearProps: 'transform', scrollTrigger: { trigger: '.sect .steps', start: 'top 100%', toggleActions: 'play none none reverse' } });
    // FAQ rows wipe in from the left
    G.from('.faq details', { xPercent: -8, autoAlpha: 0, clipPath: 'inset(0 100% 0 0)', stagger: 0.08, duration: 0.7, ease: 'power2.out', clearProps: 'all', scrollTrigger: { trigger: '.faq', start: 'top 100%', toggleActions: 'play none none reverse' } });
    // closing call to action pops
    $('.band').forEach(function (el) {
      G.from(el, { scale: 0.9, autoAlpha: 0, duration: 0.7, ease: 'back.out(1.4)', scrollTrigger: { trigger: el, start: 'top 100%', toggleActions: 'play none none reverse' } });
    });
    // gentle depth: section backgrounds drift slower than the page
    $('.sect.rv').forEach(function (el, i) {
      if (i % 2) { G.fromTo(el, { backgroundPositionY: '0%' }, { backgroundPositionY: '40%', ease: 'none', scrollTrigger: { trigger: el, start: 'top bottom', end: 'bottom top', scrub: true } }); }
    });
    // desktop: tiles and cards tilt towards the pointer
    if (wide && window.matchMedia('(hover:hover)').matches) {
      $('.fgrid > div, .aic').forEach(function (el) {
        var rx = G.quickTo(el, 'rotationX', { duration: 0.4 }), ry = G.quickTo(el, 'rotationY', { duration: 0.4 });
        G.set(el, { transformPerspective: 700 });
        el.addEventListener('pointermove', function (ev) { var b = el.getBoundingClientRect(); ry(((ev.clientX - b.left) / b.width - 0.5) * 10); rx(-((ev.clientY - b.top) / b.height - 0.5) * 10); });
        el.addEventListener('pointerleave', function () { rx(0); ry(0); });
      });
    }
    return function () { /* matchMedia reverts everything on resize */ };
  });
  window.addEventListener('load', function () { ST.refresh(); });
})();
