(function () {
  var root = document.documentElement;
  if (root.getAttribute('data-theme')) return; // logged-in users: theme comes from the database
  var theme = null;
  try { theme = localStorage.getItem('notely-theme'); } catch (e) {}
  if (theme !== 'light' && theme !== 'dark') {
    theme = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }
  root.setAttribute('data-theme', theme);
})();