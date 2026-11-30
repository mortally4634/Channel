// Runs before the page is drawn so a chosen theme does not flash.
(function () {
  var root = document.documentElement;
  root.classList.add('js');
  root.dataset.boardTheme = root.dataset.theme;
  try {
    var chosen = JSON.parse(localStorage.getItem('channel.theme') || '""');
    if (chosen) root.dataset.theme = chosen;
  } catch (e) { /* Storage may be blocked. The board default stays. */ }
})();
