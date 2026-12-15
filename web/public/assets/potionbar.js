/* Track page: drink a potion without leaving the workout. */
(function () {
  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('.potauto[data-ajax] .btn');
    if (!btn) return;
    e.preventDefault();
    var f = btn.closest('.potauto');
    var fd = new FormData();
    fd.append('do', 'potauto'); fd.append('ajax', '1'); fd.append('_csrf', f.getAttribute('data-csrf'));
    var on = f.querySelector('[name=on]'), dm = f.querySelector('[name=dmg]'), cn = f.querySelector('[name=coin]');
    if (on.checked) fd.append('on', '1'); if (dm.checked) fd.append('dmg', '1'); if (cn.checked) fd.append('coin', '1');
    fd.append('min', f.querySelector('[name=min]').value);
    var m = f.querySelector('.pa-msg');
    fetch(f.getAttribute('data-url'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (m) m.textContent = d.ok ? 'Saved.' : 'Could not save.';
        var s = f.closest('.pb-auto'); if (s && d.ok) { var t = s.querySelector('summary .muted'); if (t) t.textContent = '(' + (on.checked ? 'on' : 'off') + ')'; }
      })
      .catch(function () { if (m) m.textContent = 'Could not save.'; });
  });
  var bars = document.querySelectorAll('.potionbar');
  if (!bars.length) return;
  function each(fn) { document.querySelectorAll('.potionbar').forEach(fn); }
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.pb-item');
    if (!b) return;
    var bar = b.closest('.potionbar'), id = b.getAttribute('data-id');
    if (b.disabled) return;
    each(function (x) { x.querySelectorAll('.pb-item[data-id="' + id + '"]').forEach(function (i) { i.disabled = true; }); });
    var fd = new FormData();
    fd.append('do', 'drink'); fd.append('id', id); fd.append('ajax', '1'); fd.append('_csrf', bar.getAttribute('data-csrf'));
    fetch(bar.getAttribute('data-url'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        each(function (x) {
          x.querySelectorAll('.pb-item[data-id="' + id + '"]').forEach(function (i) { if (d.ok) i.remove(); else i.disabled = false; });
          var m = x.querySelector('.pb-msg'); if (m) { m.textContent = d.msg; m.className = 'pb-msg small ' + (d.ok ? 'pb-ok' : 'pb-err'); }
          if (d.ok) { var a = x.querySelector('.pb-act'); if (a && d.act) a.textContent = d.act; var t = x.querySelector('.pb-tot'); if (t && d.tot) t.innerHTML = d.tot; }
          var cn = x.querySelector('.pb-count'); if (cn && d.ok) { var k = x.querySelectorAll('.pb-item').length; cn.textContent = k ? k + ' in bag' : 'none in bag'; }
          if (!x.querySelector('.pb-item')) { var l = x.querySelector('.pb-list'); if (l) l.remove(); var n = x.querySelector('.pb-note'); if (n) n.remove(); }
        });
      })
      .catch(function () {
        each(function (x) { x.querySelectorAll('.pb-item[data-id="' + id + '"]').forEach(function (i) { i.disabled = false; }); var m = x.querySelector('.pb-msg'); if (m) { m.textContent = 'Could not reach the server. Try again.'; m.className = 'pb-msg small pb-err'; } });
      });
  });
})();
