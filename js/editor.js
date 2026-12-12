(() => {
  'use strict';
  const { api, toast } = window.Notely;

  const root = document.getElementById('editor-root');
  const titleEl = document.getElementById('note-title');
  const bodyEl = document.getElementById('note-body');
  const catEl = document.getElementById('note-category');
  const tagsEl = document.getElementById('note-tags');
  const statusEl = document.getElementById('save-status');
  const saveBtn = document.getElementById('save-btn');
  const extras = document.getElementById('note-extras');

  let noteId = Number(root.dataset.id) || 0;
  const autosave = root.dataset.autosave === '1';
  let version = 0;      // increments on every edit
  let savedVersion = 0; // last version that reached the server
  let saving = false;
  let timer = null;

  // new lines become <p> instead of <div>
  document.execCommand('defaultParagraphSeparator', false, 'p');

  // status label
  function setStatus(state) {
    const labels = { saved: 'All changes saved', saving: 'Saving…', dirty: 'Unsaved changes', error: 'Could not save' };
    statusEl.classList.toggle('saved', state === 'saved');
    statusEl.classList.toggle('error', state === 'error');
    statusEl.querySelector('b').textContent = labels[state];
  }

  // save
  async function save(manual = false) {
    if (saving) return;
    clearTimeout(timer);
    const hasText = titleEl.value.trim() || bodyEl.textContent.trim();
    if (!hasText && !noteId) {
      if (manual) toast('Write something first.', 'error');
      return;
    }
    saving = true;
    const sentVersion = version;
    setStatus('saving');

    const res = await api('save', {
      id: noteId,
      title: titleEl.value,
      content: bodyEl.innerHTML,
      category_id: Number(catEl.value) || 0,
      tags: tagsEl.value,
    });
    saving = false;

    if (!res.ok) {
      setStatus('error');
      toast(res.error || 'Could not save this note.', 'error');
      return;
    }
    if (!noteId) {
      // first save of a new note: switch the URL to edit mode
      noteId = res.id;
      history.replaceState(null, '', res.url);
      extras.querySelectorAll('[data-id]').forEach((b) => (b.dataset.id = noteId));
      extras.hidden = false;
    }
    savedVersion = sentVersion;
    if (version !== savedVersion) {
      setStatus('dirty');
      if (autosave) schedule();
    } else {
      setStatus('saved');
      if (manual) toast('Note saved.');
    }
  }

  function schedule() {
    clearTimeout(timer);
    if (autosave) timer = setTimeout(() => save(false), 900);
  }

  function onEdit() {
    version++;
    bodyEl.classList.toggle('is-empty', !bodyEl.textContent.trim() && !bodyEl.querySelector('li'));
    setStatus('dirty');
    schedule();
  }

  [titleEl, tagsEl].forEach((el) => el.addEventListener('input', onEdit));
  catEl.addEventListener('change', onEdit);
  bodyEl.addEventListener('input', onEdit);
  saveBtn.addEventListener('click', () => save(true));

  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
      e.preventDefault();
      save(true);
    }
  });
  window.addEventListener('beforeunload', (e) => {
    if (version !== savedVersion) { e.preventDefault(); e.returnValue = ''; }
  });

  // paste as plain text (keeps notes clean and safe)
  bodyEl.addEventListener('paste', (e) => {
    e.preventDefault();
    const text = (e.clipboardData || window.clipboardData).getData('text/plain');
    document.execCommand('insertText', false, text);
  });

  // toolbar
  const toolbar = document.querySelector('.toolbar');
  // keep the text selection when clicking toolbar buttons
  toolbar.addEventListener('mousedown', (e) => { if (e.target.closest('button')) e.preventDefault(); });
  toolbar.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-cmd]');
    if (!btn) return;
    bodyEl.focus();
    document.execCommand(btn.dataset.cmd, false, null);
    onEdit();
    refreshToolbar();
  });

  function refreshToolbar() {
    toolbar.querySelectorAll('[data-cmd]').forEach((btn) => {
      let on = false;
      try { on = document.queryCommandState(btn.dataset.cmd); } catch (err) {}
      btn.classList.toggle('active', on && btn.dataset.cmd !== 'justifyLeft');
    });
  }
  document.addEventListener('selectionchange', () => {
    if (bodyEl.contains(document.getSelection().anchorNode)) refreshToolbar();
  });

  // link dialog
  const linkDlg = document.getElementById('link-dialog');
  const linkInput = document.getElementById('link-url');
  const linkError = document.getElementById('link-error');
  let savedRange = null;

  document.getElementById('link-btn').addEventListener('click', () => {
    const sel = document.getSelection();
    savedRange = sel.rangeCount && bodyEl.contains(sel.anchorNode) ? sel.getRangeAt(0).cloneRange() : null;
    linkInput.value = '';
    linkError.hidden = true;
    linkDlg.showModal();
    linkInput.focus();
  });

  document.getElementById('link-form').addEventListener('submit', (e) => {
    e.preventDefault();
    let url = linkInput.value.trim();
    if (!/^(https?:\/\/|mailto:)/i.test(url)) url = 'https://' + url;
    if (!/^(https?:\/\/|mailto:)[^\s<>"]+$/i.test(url)) { linkError.hidden = false; return; }

    linkDlg.close();
    bodyEl.focus();
    if (savedRange) {
      const sel = document.getSelection();
      sel.removeAllRanges();
      sel.addRange(savedRange);
    }
    if (document.getSelection().isCollapsed) {
      document.execCommand('insertHTML', false, '<a href="' + url.replace(/"/g, '&quot;') + '">' + url.replace(/</g, '&lt;') + '</a>');
    } else {
      document.execCommand('createLink', false, url);
    }
    onEdit();
  });
})();