(function () {
  var cal = document.getElementById('advcal');
  if (!cal) { return; }
  var modal = document.getElementById('advmodal');
  var busy = false;

  function $(id) { return document.getElementById(id); }

  function showModal(d) {
    $('advm-day').textContent = d.day;
    $('advm-ic').textContent = d.icon;
    $('advm-name').textContent = d.name;
    $('advm-text').textContent = d.text;
    $('advm-note').textContent = d.note || '';
    var l = $('advm-link');
    l.href = d.link;
    l.textContent = d.linkl;
    modal.hidden = false;
    modal.classList.add('show');
    $('advm-close').focus();
  }

  function closeModal() {
    modal.hidden = true;
    modal.classList.remove('show');
  }

  function openToday() {
    if (busy) { return; }
    var door = cal.querySelector('.adv-door.today');
    if (!door) { return; }
    busy = true;
    var fd = new FormData();
    fd.append('_csrf', cal.getAttribute('data-csrf'));
    fetch(cal.getAttribute('data-url'), {
      method: 'POST', body: fd, credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch' }
    }).then(function (r) { return r.json(); }).then(function (d) {
      if (!d || !d.ok) { busy = false; alert((d && d.error) || 'Could not open the door.'); return; }
      door.querySelector('.ad-back').textContent = d.icon;
      door.classList.remove('today');
      door.classList.add('open', 'swing');
      var btn = $('advopen');
      if (btn) { btn.closest('form').outerHTML = '<p class="muted small advbtn">Today\'s door is open. Come back tomorrow.</p>'; }
      setTimeout(function () { showModal(d); busy = false; }, 1100);
    }).catch(function () { busy = false; alert('Could not open the door. Try again.'); });
  }

  cal.addEventListener('click', function (e) {
    if (e.target.closest('.adv-door.today')) { e.preventDefault(); openToday(); }
  });
  var b = $('advopen');
  if (b) { b.addEventListener('click', function (e) { e.preventDefault(); openToday(); }); }
  $('advm-close').addEventListener('click', closeModal);
  modal.addEventListener('click', function (e) { if (e.target === modal) { closeModal(); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeModal(); } });

  if (cal.getAttribute('data-open') === '1') { setTimeout(openToday, 500); }
})();
