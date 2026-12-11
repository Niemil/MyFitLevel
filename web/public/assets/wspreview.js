/* Settings: live preview of the workout screen options. */
(function () {
  var f = document.getElementById('wsform'), p = document.getElementById('wsp');
  if (!f || !p) return;
  function upd() {
    var menu = f.querySelector('input[name=fin_style][value=menu]').checked;
    var est = f.querySelector('input[name=show_est]').checked;
    p.classList.toggle('menu', menu);
    p.classList.toggle('est', est);
    p.querySelector('.wsp-fab').textContent = menu ? 'Finish' : 'Track';
  }
  f.addEventListener('change', upd);
  upd();
})();
