(function () {
  'use strict';
  var csrfMeta = document.querySelector('meta[name="csrf-token"]');
  var csrf = csrfMeta ? csrfMeta.getAttribute('content') : '';
  var dialogCache = {};
  var sheetCache = {};

  function qs(sel, root) { return (root || document).querySelector(sel); }
  function qsa(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

  function setTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    try { localStorage.setItem('ilmu-theme', theme); } catch (e) {}
    updateThemeIcon();
  }
  function updateThemeIcon() {
    var theme = document.documentElement.getAttribute('data-theme');
    qsa('[data-theme-icon]').forEach(function (use) {
      use.setAttribute('href', '/assets/icons/sprite.svg#i-' + (theme === 'dark' ? 'sun' : 'moon'));
    });
    qsa('[data-theme-toggle]').forEach(function (b) {
      b.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
    });
  }

  var MS_TOAST = {
    'Connect your Dropbox first.': 'Sambung Dropbox anda dahulu.',
    'Dropbox disconnected.': 'Dropbox diputuskan.',
    'Could not move this photo.': 'Tidak dapat mengalih foto ini.',
    'Photo moved.': 'Foto dialihkan.',
    'Moved to Recycle Bin.': 'Dialihkan ke Tong Kitar Semula.',
    'Could not delete this file.': 'Tidak dapat memadam fail ini.',
    'Could not move these files.': 'Tidak dapat mengalih fail ini.',
    'Could not delete these files.': 'Tidak dapat memadam fail ini.',
    'Nothing to undo.': 'Tiada apa untuk dibatalkan.',
    'Nothing to redo.': 'Tiada apa untuk dibuat semula.',
    'Could not sync to Dropbox. Check your connection.': 'Tidak dapat menyegerak ke Dropbox. Semak sambungan anda.',
    'Sync failed. Please try again.': 'Penyegerakan gagal. Sila cuba lagi.',
    'Could not read this timetable. Try again.': 'Tidak dapat membaca jadual waktu ini. Cuba lagi.',
    'Connection lost. Your file is still selected — tap Import again.': 'Sambungan terputus. Fail anda masih dipilih — ketik Import lagi.'
  };
  function msToast(message) {
    if (document.documentElement.lang !== 'ms') return message;
    var exact = MS_TOAST[message];
    if (exact) return exact;
    return message;
  }

  window.ILMU = {
    csrf: csrf,
    setCsrf: function (token) { csrf = token || ''; window.ILMU.csrf = csrf; var meta = document.querySelector('meta[name="csrf-token"]'); if (meta) meta.setAttribute('content', csrf); },
    qs: qs,
    qsa: qsa,
    refresh: updateThemeIcon,
    bgTask: (function () {
      var el = null, label = null, dismissed = false;
      function msBg(text) {
        if (document.documentElement.lang !== 'ms') return text;
        return String(text)
          .replace('Sorting in background…', 'Menyusun di latar belakang…')
          .replace('Reading photos with AI…', 'Membaca foto dengan AI…')
          .replace('Working in the background…', 'Bekerja di latar belakang…')
          .replace(' left', ' tinggal');
      }
      function ensure() {
        if (el) return el;
        el = document.createElement('div');
        el.id = 'bg-task';
        el.setAttribute('role', 'status');
        el.setAttribute('aria-live', 'polite');
        el.innerHTML = '<span class="bg-spinner" aria-hidden="true"></span><span class="bg-task-text"></span><button type="button" class="bg-task-close" aria-label="Hide background status">×</button>';
        document.body.appendChild(el);
        label = el.querySelector('.bg-task-text');
        var close = el.querySelector('.bg-task-close');
        if (close) close.addEventListener('click', function () { dismissed = true; el.classList.remove('show'); });
        return el;
      }
      return {
        start: function (text) {
          dismissed = false;
          ensure();
          el.classList.add('show');
          label.textContent = msBg(text || 'Working in the background…');
        },
        update: function (text) {
          ensure();
          if (dismissed) return;
          el.classList.add('show');
          if (text) label.textContent = msBg(text);
        },
        done: function () {
          if (!el) return;
          el.classList.remove('show');
          if (label) label.textContent = '';
          dismissed = false;
        }
      };
    })(),
    post: function (url, data, opts) {
      opts = opts || {};
      var headers = { 'Accept': 'application/json', 'X-CSRF-Token': csrf };
      var body;
      if (data instanceof FormData) {
        body = data;
        data.append('_csrf', csrf);
      } else {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(Object.assign({ _csrf: csrf }, data || {}));
      }
      return fetch(url, { method: 'POST', headers: headers, body: body, credentials: 'same-origin' }).then(function (res) {
        return res.json().catch(function () { return {}; }).then(function (json) {
          if (!res.ok) {
            var err = new Error((json && json.error && json.error.message_key) || 'request_failed');
            err.status = res.status;
            err.payload = json;
            throw err;
          }
          return json;
        });
      });
    },
    toast: function (message, opts) {
      opts = opts || {};
      var wrap = qs('#toast-wrap');
      if (!wrap) return;
      message = msToast(message);
      var el = document.createElement('div');
      el.className = 'toast' + (opts.type === 'error' ? ' error' : '');
      el.setAttribute('role', 'status');
      var text = document.createElement('span');
      text.textContent = message;
      el.appendChild(text);
      if (opts.undo) {
        var undo = document.createElement('button');
        undo.type = 'button';
        undo.className = 'btn tertiary sm';
        undo.style.color = 'inherit';
        undo.textContent = opts.undoLabel || 'Undo';
        undo.addEventListener('click', function () { opts.undo(); el.remove(); });
        el.appendChild(undo);
      }
      wrap.appendChild(el);
      var timeout = opts.type === 'error' ? 9000 : 6000;
      setTimeout(function () { el.remove(); }, timeout);
    },
    dialog: function (id) {
      if (dialogCache[id]) return dialogCache[id];
      var el = document.getElementById(id);
      if (!el) return null;
      var scrim = qs('#scrim');
      function open() {
        el.classList.add('open');
        if (scrim) scrim.classList.add('open');
        var focusable = el.querySelector('button, [href], input, select, textarea');
        if (focusable) setTimeout(function () { focusable.focus(); }, 20);
        document.documentElement.style.overflow = 'hidden';
      }
      function close() {
        el.classList.remove('open');
        if (scrim) scrim.classList.remove('open');
        document.documentElement.style.overflow = '';
      }
      qsa('[data-close]', el).forEach(function (b) { b.addEventListener('click', close); });
      if (scrim) scrim.addEventListener('click', close);
      var pageBar = null;
  function pageLoading(show) {
    if (!pageBar) {
      pageBar = document.createElement('div');
      pageBar.id = 'page-bar';
      document.body.appendChild(pageBar);
    }
    if (show) {
      pageBar.classList.remove('done');
      pageBar.classList.add('show');
    } else {
      pageBar.classList.add('done');
      setTimeout(function () { pageBar.classList.remove('show', 'done'); }, 260);
    }
  }
  document.addEventListener('submit', function (e) {
    if (e.target && e.target.closest && e.target.closest('[data-no-page-loader]')) return;
    pageLoading(true);
  }, true);
  window.addEventListener('beforeunload', function () { pageLoading(true); });
  window.addEventListener('pageshow', function () { pageLoading(false); });

  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && el.classList.contains('open')) close(); });
      dialogCache[id] = { open: open, close: close, el: el };
      return dialogCache[id];
    },
    openSheet: function (id) {
      if (sheetCache[id]) return sheetCache[id];
      var el = document.getElementById(id);
      if (!el) return null;
      var scrim = qs('#scrim');
      var sheet = el.classList.contains('sheet') ? el : qs('.sheet', el);
      if (!sheet) return null;
      function open() {
        sheet.classList.add('open');
        if (scrim) scrim.classList.add('open');
        document.documentElement.style.overflow = 'hidden';
        var f = sheet.querySelector('button, [href], input, select, textarea');
        if (f) setTimeout(function () { f.focus(); }, 30);
      }
      function close() {
        sheet.classList.remove('open');
        if (scrim) scrim.classList.remove('open');
        document.documentElement.style.overflow = '';
      }
      qsa('[data-close]', sheet).forEach(function (b) { b.addEventListener('click', close); });
      if (scrim) scrim.addEventListener('click', close);
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
      sheetCache[id] = { open: open, close: close, el: sheet };
      return sheetCache[id];
    }
  };

  // Theme, dialogs, menus and confirmations are delegated so they keep working
  // after an SPA navigation replaces the page content.
  document.addEventListener('click', function (e) {
    var themeBtn = e.target.closest('[data-theme-toggle]');
    if (themeBtn) {
      setTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
      return;
    }
    var opener = e.target.closest('[data-open-dialog]');
    if (opener) {
      // Opening a dialog must win over any href on the same element. Without
      // this, SPA navigation replaces the page and the dialog disappears.
      e.preventDefault();
      var inst = window.ILMU.dialog(opener.getAttribute('data-open-dialog'));
      if (inst) inst.open();
      return;
    }
    var menuLink = e.target.closest('.menu a');
    if (menuLink) {
      var menu = menuLink.closest('.menu');
      if (menu) menu.open = false;
    }
    if (!e.target.closest('.menu')) {
      qsa('.menu[open]').forEach(function (m) { m.open = false; });
    }
    var toggle = e.target.closest('[data-menu-toggle]');
    if (toggle) {
      e.stopPropagation();
      var target = document.getElementById(toggle.getAttribute('aria-controls'));
      if (!target) return;
      var opening = target.hasAttribute('hidden');
      if (opening) target.removeAttribute('hidden'); else target.setAttribute('hidden', '');
      toggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
    }
  });

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (form.matches('form[data-confirm]')) {
      if (!window.confirm(form.getAttribute('data-confirm'))) {
        e.preventDefault();
        return;
      }
    }
    if (form.matches('form[data-upload-form]')) {
      var btn = form.querySelector('[data-upload-button]');
      if (btn) {
        btn.disabled = true;
        btn.classList.add('loading');
        btn.textContent = 'Uploading…';
      }
    }
  });

  // Offline banner
  function online() { var b = qs('#offline-banner'); if (b) b.classList.remove('show'); }
  function offline() { var b = qs('#offline-banner'); if (b) b.classList.add('show'); }
  window.addEventListener('online', online);
  window.addEventListener('offline', offline);
  if (!navigator.onLine) offline();

  updateThemeIcon();

  // Let the SPA layer tell us when a new page is in place.
  document.addEventListener('ilmu:page', function () {
    dialogCache = {};
    sheetCache = {};
    updateThemeIcon();
    if (!navigator.onLine) offline();
  });
})();

/* Background sorting queue: runs while the app is open, without blocking the UI. */
(function () {
  'use strict';
  if (location.pathname.indexOf('/admin') === 0) return;
  if (!document.body || document.body.getAttribute('data-session-active') !== '1') return;
  if (!window.ILMU || !window.ILMU.csrf) return;
  var running = false;
  function update(text) {
    if (window.ILMU.bgTask) window.ILMU.bgTask.update(text);
  }
  function done() {
    running = false;
    if (window.ILMU.bgTask) window.ILMU.bgTask.done();
  }
  function tick(doneCount) {
    fetch('/api/jobs/run', {
      method: 'POST',
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': window.ILMU.csrf },
      body: JSON.stringify({ _csrf: window.ILMU.csrf, limit: 8 }),
      credentials: 'same-origin',
      keepalive: true
    }).then(function (r) { return r.ok ? r.json() : null; }).then(function (res) {
      if (!res) { done(); return; }
      doneCount += Number(res.done) || 0;
      if (res.status === 'off' || res.status === 'budget' || res.queued === 0 || res.ran === 0) {
        done();
        if (doneCount > 0 && window.ILMU.toast) {
          window.ILMU.toast('✓ Sorted ' + doneCount + ' file' + (doneCount === 1 ? '' : 's') + ' in the background. Refresh to see them.', {});
        }
        return;
      }
      update('Sorting in background… ' + (res.queued || 0) + ' left');
      setTimeout(function () { tick(doneCount); }, 700);
    }).catch(function () { done(); });
  }
  function check() {
    if (running) return;
    fetch('/api/jobs/status', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (s) {
        if (!s || !s.enabled) return;
        var queued = s.status && Number(s.status.queued) || 0;
        var review = Number(s.review) || 0;
        if (!queued && !review) return;
        var now = Date.now();
        try {
          var last = Number(sessionStorage.getItem('ilmu_bg_jobs_at')) || 0;
          if (now - last < 60000) return;
          sessionStorage.setItem('ilmu_bg_jobs_at', String(now));
        } catch (e) {}
        running = true;
        if (window.ILMU.bgTask) window.ILMU.bgTask.start('Sorting in background…');
        setTimeout(function () { tick(0); }, 500);
      }).catch(function () {});
  }
  document.addEventListener('DOMContentLoaded', function () { setTimeout(check, 1400); });
  document.addEventListener('ilmu:page', function () { setTimeout(check, 900); });
})();
