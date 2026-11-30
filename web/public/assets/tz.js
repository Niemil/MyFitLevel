(function () {
  try {
    var tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
    var f = document.getElementById('tzfield');
    if (tz && f && !f.value) f.value = tz;
    var s = document.getElementById('tzselect');
    if (tz && s && !s.dataset.set) { for (var i = 0; i < s.options.length; i++) { if (s.options[i].value === tz) { s.value = tz; break; } } }
    // Sign-up: pre-select pounds for US time zones, unless the person already chose.
    var lb = document.querySelector('input[name=unit][value=lb]');
    var kg = document.querySelector('input[name=unit][value=kg]');
    if (tz && lb && kg && document.querySelector('fieldset.seg[data-auto]')) {
      var us = /^(America\/(New_York|Chicago|Denver|Los_Angeles|Phoenix|Anchorage|Detroit|Boise|Indiana\/.*|Kentucky\/.*|Juneau|Adak|Menominee|North_Dakota\/.*)|Pacific\/Honolulu|US\/.*)$/;
      if (us.test(tz)) lb.checked = true;
    }
  } catch (e) {}
})();
