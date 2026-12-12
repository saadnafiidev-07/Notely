(() => {
  'use strict';

  const root = document.documentElement;
  const isAuth = document.body.dataset.auth === '1';
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

  // toasts
  const toastBox = document.querySelector('.toasts');
  const TOAST_ICONS = {
    success: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></svg>',
    error: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>',
    info: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>',
  };
  const TOAST_TITLES = { success: 'Done', error: 'Something went wrong', info: 'Heads up' };
  const CLOSE_ICON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';

  // auto-dismiss after a few seconds, paused while the pointer is over the toast
  function setupToast(el) {
    let timer;
    const dismiss = () => {
      el.classList.add('hide');
      setTimeout(() => el.remove(), 350);
    };
    const start = (ms) => { clearTimeout(timer); timer = setTimeout(dismiss, ms); };
    el.addEventListener('mouseenter', () => { clearTimeout(timer); el.classList.add('paused'); });
    el.addEventListener('mouseleave', () => { el.classList.remove('paused'); start(1500); });
    el.querySelector('.toast-close').addEventListener('click', dismiss);
    start(4500);
  }

  function toast(message, type = 'success') {
    const el = document.createElement('div');
    el.className = 'toast toast-' + type;
    el.setAttribute('role', 'status');
    el.innerHTML =
      '<span class="toast-icon">' + (TOAST_ICONS[type] || TOAST_ICONS.info) + '</span>' +
      '<div class="toast-body"><strong></strong><p></p></div>' +
      '<button type="button" class="toast-close" aria-label="Dismiss">' + CLOSE_ICON + '</button>' +
      '<i class="toast-progress"></i>';
    el.querySelector('strong').textContent = TOAST_TITLES[type] || TOAST_TITLES.info;
    el.querySelector('p').textContent = message;
    toastBox.appendChild(el);
    setupToast(el);
  }
  // flash messages rendered by PHP
  toastBox.querySelectorAll('.toast').forEach(setupToast);

  // api helper (JSON + CSRF header)
  async function api(action, payload = {}) {
    try {
      const res = await fetch(document.body.dataset.api, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ action, ...payload }),
      });
      const data = await res.json();
      if (!res.ok) data.ok = false;
      return data;
    } catch (err) {
      return { ok: false, error: 'Network error. Please check your connection.' };
    }
  }

  // confirm dialog (returns a Promise<boolean>)
  const confirmDlg = document.getElementById('confirm-dialog');
  function confirmDialog(message, okLabel = 'Confirm', opts = {}) {
    return new Promise((resolve) => {
      const tone = opts.tone || 'danger';
      confirmDlg.dataset.tone = tone;
      document.getElementById('confirm-title').textContent = opts.title || 'Are you sure?';
      document.getElementById('confirm-msg').textContent = message;
      const ok = document.getElementById('confirm-ok');
      ok.textContent = okLabel;
      ok.className = 'btn ' + (tone === 'primary' ? 'btn-primary' : 'btn-danger');
      confirmDlg.addEventListener('close', () => resolve(confirmDlg.returnValue === 'ok'), { once: true });
      confirmDlg.showModal();
    });
  }

  window.Notely = { api, toast, confirmDialog };

  // theme toggle
  try { if (isAuth) localStorage.setItem('notely-theme', root.dataset.theme); } catch (e) {}
  document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
      root.dataset.theme = next;
      try { localStorage.setItem('notely-theme', next); } catch (e) {}
      if (isAuth) api('set_theme', { theme: next });
    });
  });

  // dropdown menus
  document.addEventListener('click', (e) => {
    const toggle = e.target.closest('[data-menu-toggle]');
    const target = toggle ? toggle.nextElementSibling : null;
    const wasHidden = target ? target.hidden : true;
    document.querySelectorAll('.menu').forEach((m) => (m.hidden = true));
    if (target && wasHidden) target.hidden = false;
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') document.querySelectorAll('.menu').forEach((m) => (m.hidden = true));
  });

  // note actions (pin, favorite, archive, trash, restore, delete...)
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-action]');
    if (!btn) return;
    e.preventDefault();
    const { action, id, confirm: message, confirmLabel, redirect } = btn.dataset;
    if (message && !(await confirmDialog(message, confirmLabel))) return;

    btn.disabled = true;
    const res = await api(action, { id: Number(id) || 0 });
    btn.disabled = false;

    if (!res.ok) return toast(res.error || 'Something went wrong.', 'error');
    if (btn.dataset.inplace !== undefined) return btn.classList.toggle('active', !!res.active);
    if (redirect) return (location.href = redirect);
    const card = btn.closest('.note-card');
    if (card) {
      card.classList.add('leaving');
      return setTimeout(() => location.reload(), 280);
    }
    location.reload();
  });

  // generic dialog helpers
  document.addEventListener('click', (e) => {
    const open = e.target.closest('[data-open-dialog]');
    if (open) document.getElementById(open.dataset.openDialog)?.showModal();
    if (e.target.closest('[data-close-dialog]')) e.target.closest('dialog').close();
    // click on the backdrop closes the dialog
    if (e.target.tagName === 'DIALOG' && e.target.id !== 'confirm-dialog') {
      const r = e.target.getBoundingClientRect();
      const outside = e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
      if (outside) e.target.close();
    }
  });

  // buttons that ask for confirmation before submitting their form
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-confirm-submit]');
    if (!btn) return;
    e.preventDefault();
    const { confirmSubmit, confirmLabel, confirmTitle, confirmTone } = btn.dataset;
    const ok = await confirmDialog(confirmSubmit, confirmLabel || 'Delete', { title: confirmTitle, tone: confirmTone });
    if (ok) btn.closest('form').submit();
  });

  // add category dialog
  const catDlg = document.getElementById('category-dialog');
  if (catDlg) {
    document.querySelector('[data-open-category]')?.addEventListener('click', () => {
      document.getElementById('category-error').hidden = true;
      catDlg.showModal();
      catDlg.querySelector('input[name="name"]').focus();
    });
    document.getElementById('category-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const form = e.target;
      const res = await api('add_category', { name: form.name.value, color: form.color.value });
      if (res.ok) return location.reload();
      const err = document.getElementById('category-error');
      err.querySelector('span').textContent = res.error || 'Could not add the category.';
      err.hidden = false;
    });
  }

  // delete account: the button stays disabled until DELETE is typed
  const deleteInput = document.getElementById('delete-confirm');
  if (deleteInput) {
    const deleteBtn = document.getElementById('delete-submit');
    deleteInput.addEventListener('input', () => {
      deleteBtn.disabled = deleteInput.value.trim() !== 'DELETE';
    });
  }

  // mobile sidebar
  document.querySelectorAll('[data-sidebar-toggle]').forEach((el) =>
    el.addEventListener('click', () => document.body.classList.toggle('sidebar-open'))
  );

  // search shortcut (Ctrl/Cmd + K)
  const search = document.getElementById('global-search');
  if (search) {
    if (/Mac|iPhone|iPad/.test(navigator.platform)) document.getElementById('search-kbd').textContent = '⌘ K';
    document.addEventListener('keydown', (e) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        search.focus();
        search.select();
      }
    });
  }
})();