/* Track page: drink a potion without leaving the workout. */
(function () {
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
