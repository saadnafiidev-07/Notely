(() => {
  'use strict';

  const root = document.documentElement;

  document.getElementById('year').textContent = new Date().getFullYear();

  document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
      root.dataset.theme = next;
      try { localStorage.setItem('notely-theme', next); } catch (e) {}
    });
  });

  // swap the sign up buttons for a dashboard link when the visitor is already logged in
  fetch('php/api.php?action=session', { credentials: 'same-origin' })
    .then((res) => res.json())
    .then((data) => {
      if (!data.loggedIn) return;
      document.querySelectorAll('[data-guest]').forEach((el) => (el.hidden = true));
      document.querySelectorAll('[data-user]').forEach((el) => (el.hidden = false));
    })
    .catch(() => {});
})();