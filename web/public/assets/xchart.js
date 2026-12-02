(function () {
  var root = document.getElementById('xc');
  var pick = document.querySelector('.liftpick');
  if (pick) {
    var sel = pick.querySelector('select');
    sel.addEventListener('change', function () { location.href = pick.getAttribute('data-pick') + '/' + sel.value; });
  }
  if (!root) return;
  var S = JSON.parse(root.getAttribute('data-s') || '[]');
  var kind = root.getAttribute('data-kind');
  var wu = root.getAttribute('data-wu'), du = root.getAttribute('data-du');
  var KG = wu === 'lb' ? 2.20462 : 1, KM = du === 'mi' ? 0.621371 : 1;
  function n1(v, d) { return (Math.round(v * Math.pow(10, d)) / Math.pow(10, d)).toLocaleString(undefined, { maximumFractionDigits: d }); }
  function dur(sec) { sec = Math.round(sec); var h = Math.floor(sec / 3600), m = Math.floor(sec % 3600 / 60), s = sec % 60; return h ? h + ':' + (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s : m + ':' + (s < 10 ? '0' : '') + s; }
  function pace(v) { var m = Math.floor(v), s = Math.round((v - m) * 60); if (s === 60) { m++; s = 0; } return m + ':' + (s < 10 ? '0' : '') + s; }
  var M = {
    e1: { label: 'Est. 1RM', val: function (r) { return r.e1 > 0 ? r.e1 * KG : null; }, fmt: function (v) { return n1(v, 1) + ' ' + wu; }, hi: true },
    mx: { label: 'Heaviest', val: function (r) { return r.mx > 0 ? r.mx * KG : null; }, fmt: function (v) { return n1(v, 1) + ' ' + wu; }, hi: true },
    vol: { label: 'Volume', val: function (r) { return r.vol > 0 ? r.vol * KG : null; }, fmt: function (v) { return n1(v, 0) + ' ' + wu; }, hi: true },
    tr: { label: 'Total reps', val: function (r) { return r.tr > 0 ? r.tr : null; }, fmt: function (v) { return n1(v, 0) + ' reps'; }, hi: true },
    mr: { label: 'Best set', val: function (r) { return r.mr > 0 ? r.mr : null; }, fmt: function (v) { return n1(v, 0) + ' reps'; }, hi: true },
    sets: { label: 'Sets', val: function (r) { return r.sets; }, fmt: function (v) { return n1(v, 0) + ' sets'; }, hi: true },
    dist: { label: 'Distance', val: function (r) { return r.dist > 0 ? r.dist / 1000 * KM : null; }, fmt: function (v) { return n1(v, 2) + ' ' + du; }, hi: true },
    speed: { label: 'Avg speed', val: function (r) { return r.dist > 0 && r.dur > 0 ? (r.dist / 1000 * KM) / (r.dur / 3600) : null; }, fmt: function (v) { return n1(v, 1) + ' ' + du + '/h'; }, hi: true },
    pace: { label: 'Pace', val: function (r) { return r.dist > 0 && r.dur > 0 ? (r.dur / 60) / (r.dist / 1000 * KM) : null; }, fmt: function (v) { return pace(v) + ' /' + du; }, hi: false },
    time: { label: 'Time', val: function (r) { return r.dur > 0 ? r.dur : null; }, fmt: function (v) { return dur(v); }, hi: true }
  };
  var order = { weight: ['e1', 'mx', 'vol', 'tr', 'sets'], bodyweight: ['mr', 'tr', 'sets', 'mx'], cardio: ['dist', 'speed', 'pace', 'time'], duration: ['time'] }[kind] || ['tr'];
  order = order.filter(function (k) { return S.some(function (r) { return M[k].val(r) !== null; }); });
  if (!order.length) order = ['sets'];
  var ranges = [['1M', 30], ['3M', 91], ['6M', 182], ['1Y', 365], ['All', 0]];
  var st = { m: order[0], r: 'All' };
  var h = (location.hash || '').replace('#', '').split('&');
  h.forEach(function (p) { var kv = p.split('='); if (kv[0] === 'm' && M[kv[1]] && order.indexOf(kv[1]) > -1) st.m = kv[1]; if (kv[0] === 'r') st.r = kv[1]; });
  var elM = document.getElementById('xc-metrics'), elR = document.getElementById('xc-range'), elS = document.getElementById('xc-sum'), elP = document.getElementById('xc-plot'), tip = document.getElementById('xc-tip');
  function chips(el, items, cur, on) {
    el.innerHTML = '';
    items.forEach(function (it) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'xc-chip' + (it[0] === cur ? ' on' : ''); b.textContent = it[1]; b.setAttribute('role', 'tab'); b.setAttribute('aria-selected', it[0] === cur ? 'true' : 'false');
      b.addEventListener('click', function () { on(it[0]); }); el.appendChild(b);
    });
  }
  function ts(d) { return new Date(d + 'T12:00:00').getTime(); }
  function fdate(t) { return new Date(t).toLocaleDateString(undefined, { day: 'numeric', month: 'short' }); }
  function fdateY(t) { return new Date(t).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }); }
  function nice(lo, hi, cnt) {
    var span = hi - lo || 1, step = Math.pow(10, Math.floor(Math.log10(span / cnt))), err = span / cnt / step;
    step *= err >= 7 ? 10 : err >= 3.5 ? 5 : err >= 1.5 ? 2 : 1;
    return { lo: Math.floor(lo / step) * step, hi: Math.ceil(hi / step) * step, step: step };
  }
  var pts = [];
  function draw() {
    var m = M[st.m], days = (ranges.filter(function (x) { return x[0] === st.r; })[0] || [0, 0])[1];
    var cut = days ? Date.now() - days * 86400000 : 0;
    pts = S.map(function (r) { return { t: ts(r.d), v: m.val(r), r: r }; }).filter(function (p) { return p.v !== null && p.t >= cut; });
    // keep the tooltip child, replace the rest
    Array.prototype.slice.call(elP.children).forEach(function (c) { if (c !== tip) elP.removeChild(c); });
    tip.hidden = true;
    if (pts.length < 2) {
      elS.innerHTML = '';
      var msg = document.createElement('p'); msg.className = 'muted small xc-empty'; msg.textContent = pts.length ? 'Only one session in this range. Pick a longer range.' : 'Nothing logged in this range.'; elP.insertBefore(msg, tip); return;
    }
    var vals = pts.map(function (p) { return p.v; }), mn = Math.min.apply(null, vals), mx = Math.max.apply(null, vals);
    var best = m.hi ? mx : mn, first = pts[0].v, last = pts[pts.length - 1].v, avg = vals.reduce(function (a, b) { return a + b; }, 0) / vals.length;
    var ch = first ? (last - first) / first * 100 : 0, good = m.hi ? ch >= 0 : ch <= 0;
    elS.innerHTML = '<div><b>' + m.fmt(last) + '</b><span>latest</span></div><div><b>' + m.fmt(best) + '</b><span>best</span></div><div><b>' + m.fmt(avg) + '</b><span>average</span></div><div><b class="' + (Math.abs(ch) < 0.05 ? '' : good ? 'xc-up' : 'xc-down') + '">' + (ch > 0 ? '+' : '') + n1(ch, 1) + '%</b><span>' + (m.hi ? 'change' : (ch <= 0 ? 'faster' : 'slower')) + '</span></div>';
    var W = Math.max(280, elP.clientWidth || 320), H = W < 480 ? 230 : 300, L = 46, R = 12, T = 14, B = 30;
    var sc = nice(Math.max(0, mn - (mx - mn) * 0.15), mx + (mx - mn) * 0.1, 4);
    if (mn - (mx - mn) * 0.15 < 0) sc.lo = 0;
    if (sc.hi <= sc.lo) sc.hi = sc.lo + (sc.step || 1);
    var t0 = pts[0].t, t1 = pts[pts.length - 1].t, tsp = t1 - t0 || 1;
    function X(t) { return L + (W - L - R) * (t - t0) / tsp; }
    function Y(v) { return T + (H - T - B) * (1 - (v - sc.lo) / (sc.hi - sc.lo)); }
    var s = '<svg class="xsvg" viewBox="0 0 ' + W + ' ' + H + '" width="' + W + '" height="' + H + '" role="img" aria-label="' + m.label + ' over time">';
    s += '<defs><linearGradient id="xg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" style="stop-color:var(--accent);stop-opacity:.35"/><stop offset="1" style="stop-color:var(--accent);stop-opacity:0"/></linearGradient></defs>';
    for (var g = sc.lo; g <= sc.hi + sc.step / 2; g += sc.step) {
      var y = Y(g); s += '<line x1="' + L + '" x2="' + (W - R) + '" y1="' + y.toFixed(1) + '" y2="' + y.toFixed(1) + '" class="xgl"/><text x="' + (L - 6) + '" y="' + (y + 4).toFixed(1) + '" class="xgt" text-anchor="end">' + (st.m === 'pace' ? pace(g) : st.m === 'time' ? dur(g) : n1(g, sc.step < 1 ? 1 : 0)) + '</text>';
    }
    var d = '', i;
    for (i = 0; i < pts.length; i++) d += (i ? 'L' : 'M') + X(pts[i].t).toFixed(1) + ' ' + Y(pts[i].v).toFixed(1) + ' ';
    s += '<path d="' + d + 'L' + X(t1).toFixed(1) + ' ' + (H - B) + ' L' + X(t0).toFixed(1) + ' ' + (H - B) + ' Z" fill="url(#xg)"/>';
    // trend line (least squares)
    var nn = pts.length, sx = 0, sy = 0, sxy = 0, sxx = 0;
    pts.forEach(function (p) { var x = (p.t - t0) / 86400000; sx += x; sy += p.v; sxy += x * p.v; sxx += x * x; });
    var den = nn * sxx - sx * sx;
    if (nn >= 4 && den > 0) {
      var sl = (nn * sxy - sx * sy) / den, ic = (sy - sl * sx) / nn, xe = tsp / 86400000;
      s += '<line class="xtrend" x1="' + X(t0).toFixed(1) + '" y1="' + Y(Math.min(sc.hi, Math.max(sc.lo, ic))).toFixed(1) + '" x2="' + X(t1).toFixed(1) + '" y2="' + Y(Math.min(sc.hi, Math.max(sc.lo, ic + sl * xe))).toFixed(1) + '"/>';
    }
    s += '<path d="' + d.trim() + '" class="xline"/>';
    var bi = vals.indexOf(best);
    for (i = 0; i < pts.length; i++) s += '<circle cx="' + X(pts[i].t).toFixed(1) + '" cy="' + Y(pts[i].v).toFixed(1) + '" r="' + (pts.length > 60 ? 0 : i === bi ? 5 : 3) + '" class="xdot' + (i === bi ? ' best' : '') + '"/>';
    var nl = W < 480 ? 3 : 5;
    for (i = 0; i < nl; i++) { var tt = t0 + tsp * i / (nl - 1); s += '<text x="' + X(tt).toFixed(1) + '" y="' + (H - 8) + '" class="xgt" text-anchor="' + (i === 0 ? 'start' : i === nl - 1 ? 'end' : 'middle') + '">' + fdate(tt) + '</text>'; }
    s += '<line id="xcur" class="xcur" y1="' + T + '" y2="' + (H - B) + '" x1="0" x2="0" style="display:none"/><circle id="xcd" r="6" class="xdot best" style="display:none"/></svg>';
    elP.insertBefore(document.createRange().createContextualFragment(s), tip);
    var svg = elP.querySelector('svg'), cur = svg.querySelector('#xcur'), cd = svg.querySelector('#xcd');
    function show(ev) {
      var rect = svg.getBoundingClientRect(), x = (ev.clientX - rect.left) * (W / rect.width), bj = 0, bd = 1e12;
      for (var j = 0; j < pts.length; j++) { var dd = Math.abs(X(pts[j].t) - x); if (dd < bd) { bd = dd; bj = j; } }
      var p = pts[bj], px = X(p.t), py = Y(p.v), prev = bj ? pts[bj - 1].v : null;
      cur.setAttribute('x1', px); cur.setAttribute('x2', px); cur.style.display = ''; cd.setAttribute('cx', px); cd.setAttribute('cy', py); cd.style.display = '';
      var dl = prev !== null && prev ? (p.v - prev) / prev * 100 : null;
      tip.innerHTML = '<b>' + m.fmt(p.v) + '</b><span>' + fdateY(p.t) + '</span>' + (dl !== null ? '<span class="' + ((m.hi ? dl >= 0 : dl <= 0) ? 'xc-up' : 'xc-down') + '">' + (dl > 0 ? '+' : '') + n1(dl, 1) + '% vs previous</span>' : '');
      tip.hidden = false;
      var tw = tip.offsetWidth, left = px / W * rect.width - tw / 2; left = Math.max(0, Math.min(rect.width - tw, left));
      tip.style.left = left + 'px'; tip.style.top = Math.max(0, py / H * rect.height - tip.offsetHeight - 12) + 'px';
    }
    svg.addEventListener('pointermove', show); svg.addEventListener('pointerdown', show);
    svg.addEventListener('pointerleave', function () { cur.style.display = 'none'; cd.style.display = 'none'; tip.hidden = true; });
  }
  function render() {
    chips(elM, order.map(function (k) { return [k, M[k].label]; }), st.m, function (k) { st.m = k; sync(); render(); });
    var rs = ranges.filter(function (x) { return x[1] === 0 || S.length && ts(S[0].d) < Date.now() - x[1] * 86400000 * 0.5 || true; }).map(function (x) { return [x[0], x[0]]; });
    chips(elR, rs, st.r, function (r) { st.r = r; sync(); render(); });
    draw();
  }
  function sync() { try { history.replaceState(null, '', '#m=' + st.m + '&r=' + st.r); } catch (e) {} }
  var rt; window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(draw, 150); });
  render();
})();
