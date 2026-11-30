/* Plan page: show the weight-loss questions only when the goal is "Lose fat". */
(function () {
  var g = document.querySelector('[data-goal]'), box = document.querySelector('[data-fat]');
  if (!g || !box) { return; }
  function sync() { var on = g.value === 'Lose fat'; box.hidden = !on; [].forEach.call(box.querySelectorAll('input[name=adult]'), function (c) { c.required = on; }); }
  g.addEventListener('change', sync); sync();
})();
