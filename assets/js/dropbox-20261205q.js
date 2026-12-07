(function () {
  'use strict';
  var btn = document.getElementById('pick-dropbox');
  if (!btn) return;
  var MS = {
    'Reconnect Dropbox': 'Sambung semula Dropbox',
    'Connect your Dropbox': 'Sambung Dropbox anda',
    'Dropbox connected': 'Dropbox disambung',
    'Disconnect': 'Putuskan',
    'Connect': 'Sambung',
    'Dropbox disconnected.': 'Dropbox diputuskan.',
    'Connect your Dropbox first.': 'Sambung Dropbox anda dahulu.',
    'Reconnect Dropbox once to allow saving photos.': 'Sambung semula Dropbox sekali untuk membenarkan simpan foto.',
    'this old connection cannot save photos back to Dropbox yet.': 'sambungan ini belum boleh menyimpan foto kembali ke Dropbox.',
    'Dropbox needs to be reconnected before Rakota can save photos back.': 'Dropbox perlu disambung semula sebelum Rakota boleh menyimpan foto kembali.',
    'Your files stay in Rakota. Reconnect once and the pending sync finishes automatically.': 'Fail anda kekal dalam Rakota. Sambung semula sekali dan penyegerakan tertunda akan selesai secara automatik.',
    'Browse your own photos and import them directly. Your files stay in your account.': 'Layari foto anda sendiri dan import terus. Fail kekal dalam akaun anda.'
  };
  function t(s) { return document.documentElement.lang === 'ms' ? (MS[s] || s) : s; }

  function qs(s) { return document.querySelector(s); }
  function qsa(s) { return Array.prototype.slice.call(document.querySelectorAll(s)); }
  function icon(name, cls) { return '<svg class="icon ' + (cls || '') + '" aria-hidden="true"><use href="/assets/icons/sprite.svg#i-' + name + '"></use></svg>'; }
  function esc(v) { var d = document.createElement('div'); d.textContent = v == null ? '' : String(v); return d.innerHTML; }

  var ACCOUNT = null;   // {account_id, email, name} when connected
  var currentPath = '';
  var selection = [];   // list of {name, path}
  var dialog = null;

  // ---- connection state ----
  fetch('/api/dropbox/status', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
    .then(function (r) { return r.json(); })
    .then(function (j) {
      ACCOUNT = j.connected ? j.account : null;
      renderConnectCard();
    })
    .catch(function () {});

  function renderConnectCard() {
    var card = qs('#dropbox-card');
    if (!card) return;
    if (ACCOUNT) {
      var needs = ACCOUNT.needs_reconnect || ACCOUNT.has_write === false;
      if (needs) {
        card.innerHTML =
          '<div class="row" style="gap:10px">' + icon('folder', 'lg') +
          '<div class="grow"><strong style="color:var(--warning)">' + t('Reconnect Dropbox') + '</strong><p class="caption" style="margin:2px 0 0">' + esc(ACCOUNT.email || ACCOUNT.name || 'your account') + ' — Dropbox needs to be reconnected before Rakota can save photos back.</p><p class="caption" style="margin:4px 0 0">Your files stay in Rakota. Reconnect once and the pending sync finishes automatically.</p></div>' +
          '<button class="btn sm" type="button" id="dbx-reconnect">' + t('Connect') + '</button></div>';
        var r = qs('#dbx-reconnect');
        if (r) r.addEventListener('click', connect);
      } else {
        card.innerHTML =
          '<div class="row" style="gap:10px">' + icon('folder', 'lg') +
          '<div class="grow"><strong>' + t('Dropbox connected') + '</strong><p class="caption" style="margin:2px 0 0">' + esc(ACCOUNT.email || ACCOUNT.name || 'your account') + '</p></div>' +
          '<button class="btn tertiary sm" type="button" id="dbx-disconnect">' + t('Disconnect') + '</button></div>';
        var d = qs('#dbx-disconnect');
        if (d) d.addEventListener('click', disconnect);
      }
    } else {
      card.innerHTML =
        '<div class="row" style="gap:10px">' + icon('folder', 'lg') +
        '<div class="grow"><strong>' + t('Connect your Dropbox') + '</strong><p class="caption" style="margin:2px 0 0">' + t('Browse your own photos and import them directly. Your files stay in your account.') + '</p></div>' +
        '<button class="btn sm" type="button" id="dbx-connect">' + t('Connect') + '</button></div>';
      var c = qs('#dbx-connect');
      if (c) c.addEventListener('click', connect);
    }
  }

  function connect() {
    window.location.href = '/dropbox/auth';
  }

  function disconnect() {
    fetch('/api/dropbox/disconnect', {
      method: 'POST',
      headers: { 'Accept': 'application/json', 'X-CSRF-Token': window.ILMU.csrf },
      credentials: 'same-origin'
    }).then(function () {
      ACCOUNT = null;
      renderConnectCard();
      window.ILMU.toast(t('Dropbox disconnected.'));
    });
  }

  // ---- browse dialog ----
  btn.addEventListener('click', function (e) {
    // The button sits inside the upload dropzone. Without this, tapping it
    // also opens the normal file picker and the two actions fight each other.
    e.preventDefault();
    e.stopPropagation();
    if (!ACCOUNT) {
      window.ILMU.toast(t('Connect your Dropbox first.'), { type: 'error' });
      connect();
      return;
    }
    if (ACCOUNT.needs_reconnect || ACCOUNT.has_write === false) {
      window.ILMU.toast(t('Reconnect Dropbox once to allow saving photos.'), { type: 'error' });
      connect();
      return;
    }
    openBrowser('');
  });

  function ensureDialog() {
    var el = document.getElementById('dropbox-browser');
    if (el) return;
    el = document.createElement('div');
    el.id = 'dropbox-browser';
    el.className = 'dialog dbx-dialog';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.innerHTML =
      '<div class="sheet-head"><h2>Your Dropbox</h2><button class="icon-btn" type="button" data-close aria-label="Close">' + icon('x') + '</button></div>' +
      '<div class="sheet-body">' +
      '  <div class="dbx-crumbs" id="dbx-crumbs"></div>' +
      '  <div class="dbx-list" id="dbx-list"><p class="caption">Loading…</p></div>' +
      '  <div class="dbx-footer">' +
      '    <span class="caption" id="dbx-count">0 selected</span>' +
      '    <button class="btn" type="button" id="dbx-import">' + icon('download') + 'Import selected</button>' +
      '  </div>' +
      '</div>';
    document.body.appendChild(el);
    qsa('[data-close]', el).forEach(function (b) { b.addEventListener('click', function () { dialog && dialog.close(); }); });
    var imp = qs('#dbx-import');
    if (imp) imp.addEventListener('click', importSelected);
  }

  function openBrowser(path) {
    ensureDialog();
    currentPath = path;
    selection = [];
    updateCount();
    dialog = window.ILMU.dialog('dropbox-browser');
    if (dialog) dialog.open();
    loadFolder(path);
  }

  function loadFolder(path) {
    var list = qs('#dbx-list');
    if (list) list.innerHTML = '<p class="caption">Loading…</p>';
    fetch('/api/dropbox/browse?path=' + encodeURIComponent(path), {
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    }).then(function (r) { return r.json(); }).then(function (j) {
      if (j.error) {
        if (list) list.innerHTML = '<p class="caption">Could not open this folder. Try again.</p>';
        return;
      }
      renderCrumbs(j.path || '');
      renderList(j.entries || []);
    }).catch(function () {
      if (list) list.innerHTML = '<p class="caption">Network error.</p>';
    });
  }

  function renderCrumbs(path) {
    var c = qs('#dbx-crumbs');
    if (!c) return;
    var parts = path === '' ? [] : path.split('/').filter(Boolean);
    var html = '<button type="button" class="btn tertiary sm" data-p="">Dropbox</button>';
    var acc = '';
    parts.forEach(function (p) {
      acc += '/' + p;
      html += ' <span class="caption">/</span> <button type="button" class="btn tertiary sm" data-p="' + esc(acc) + '">' + esc(p) + '</button>';
    });
    c.innerHTML = html;
    qsa('[data-p]', c).forEach(function (b) {
      b.addEventListener('click', function () { loadFolder(b.getAttribute('data-p') || ''); });
    });
  }

  function renderList(entries) {
    var list = qs('#dbx-list');
    if (!list) return;
    if (!entries.length) {
      list.innerHTML = '<p class="caption" style="padding:12px">This folder is empty.</p>';
      return;
    }
    var imgExt = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'];
    var rows = entries.map(function (e) {
      if (e.type === 'folder') {
        return '<button type="button" class="dbx-row" data-folder="' + esc(e.path) + '">' + icon('folder') + '<span class="n">' + esc(e.name) + '</span><span class="caption">' + icon('arrow-right', 'sm') + '</span></button>';
      }
      var isImg = imgExt.indexOf(e.ext) !== -1;
      var size = e.bytes > 1048576 ? (e.bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(e.bytes / 1024)) + ' KB';
      return '<label class="dbx-row' + (isImg ? '' : ' off') + '"' + (isImg ? ' data-file="' + esc(e.path) + '" data-name="' + esc(e.name) + '"' : '') + '>' +
        icon(isImg ? 'image-plus' : 'file-text') +
        '<span class="n">' + esc(e.name) + '</span>' +
        '<span class="caption">' + esc(size) + '</span>' +
        (isImg ? '<input type="checkbox" class="dbx-check">' : '') +
        '</label>';
    }).join('');
    list.innerHTML = rows;
    qsa('[data-folder]', list).forEach(function (b) {
      b.addEventListener('click', function () { loadFolder(b.getAttribute('data-folder')); });
    });
    qsa('input.dbx-check', list).forEach(function (cb) {
      cb.addEventListener('change', function () {
        var row = cb.closest('[data-file]');
        var path = row.getAttribute('data-file');
        var name = row.getAttribute('data-name');
        if (cb.checked) {
          if (selection.length >= 10) { cb.checked = false; window.ILMU.toast('Import at most 10 photos at a time.', { type: 'error' }); return; }
          selection.push({ name: name, path: path });
        } else {
          selection = selection.filter(function (s) { return s.path !== path; });
        }
        updateCount();
      });
    });
  }

  function updateCount() {
    var c = qs('#dbx-count');
    if (c) c.textContent = selection.length + (selection.length === 1 ? ' selected' : ' selected');
  }

  // ---- real-time sync: long-poll Dropbox and auto-import new photos ----
  var SYNC_ON = false;
  var syncCursor = null;
  var syncPath = '';

  function startSync(path) {
    syncPath = path || '';
    if (SYNC_ON || !ACCOUNT) return;
    SYNC_ON = true;
    renderSyncBadge(true);
    pollLoop();
  }

  function stopSync() {
    SYNC_ON = false;
    renderSyncBadge(false);
  }

  function pollLoop() {
    if (!SYNC_ON) return;
    if (!ACCOUNT) { stopSync(); return; }
    // stop when the upload page is gone (SPA navigation replaced the DOM)
    if (!document.getElementById('pick-dropbox') && !document.getElementById('dropbox-card')) { stopSync(); return; }
    var url = '/api/dropbox/watch' + (syncCursor ? '?cursor=' + encodeURIComponent(syncCursor) : '');
    fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!SYNC_ON) return;
        if (j.connected === false) { stopSync(); return; }
        if (j.needs_reconnect || j.code === 'DBX_RECONNECT') { stopSync(); return; }
        if (j.cursor) syncCursor = j.cursor;
        if (j.changes) {
          return doSync().then(function () { setTimeout(pollLoop, 1000); });
        }
        setTimeout(pollLoop, 1500);
      })
      .catch(function () {
        if (SYNC_ON) setTimeout(pollLoop, 8000);
      });
  }

  function doSync() {
    return fetch('/api/dropbox/sync', {
      method: 'POST',
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': window.ILMU.csrf },
      credentials: 'same-origin',
      body: JSON.stringify({ path: syncPath, limit: 10 })
    }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j || !j.ok) return;
      var imported = j.imported || 0;
      if (imported > 0) {
        window.ILMU.toast(imported + ' new photo' + (imported === 1 ? '' : 's') + ' arrived from your Dropbox.');
        var grid = qs('#upload-results');
        (j.uploaded || []).forEach(function (p) {
          if (p.status === 'duplicate' || !grid) return;
          var div = document.createElement('div');
          div.className = 'u';
          var img = document.createElement('img');
          img.src = p.thumb + '?v=' + Date.now();
          img.alt = ''; img.loading = 'lazy';
          var label = document.createElement('span');
          label.className = 'st';
          label.textContent = p.subject_name || (p.bucket === 'personal' ? 'Personal' : 'Needs review');
          div.appendChild(img); div.appendChild(label);
          grid.appendChild(div);
        });
      }
    }).catch(function () {});
  }

  function renderSyncBadge(on) {
    var card = qs('#dropbox-card');
    if (!card || !ACCOUNT) return;
    var badge = document.getElementById('dbx-sync-badge');
    if (on && !badge) {
      badge = document.createElement('span');
      badge.id = 'dbx-sync-badge';
      badge.className = 'badge info';
      badge.innerHTML = '<span class="pulse-dot"></span>Live sync on';
      var head = card.querySelector('strong');
      if (head) head.appendChild(badge);
    } else if (!on && badge) {
      badge.remove();
    }
  }

  // auto-start sync when connected and on the upload page
  if (qs('#pick-dropbox')) {
    var statusReady = setInterval(function () {
      if (ACCOUNT) {
        clearInterval(statusReady);
        if (!ACCOUNT.needs_reconnect && ACCOUNT.has_write !== false) startSync('');
      }
    }, 500);
    setTimeout(function () { clearInterval(statusReady); }, 30000);
  }

  function importSelected() {
    if (!selection.length) {
      window.ILMU.toast('Select some photos first.', { type: 'error' });
      return;
    }
    var btnImp = qs('#dbx-import');
    if (btnImp) { btnImp.disabled = true; btnImp.textContent = 'Importing…'; }
    var progressCard = qs('#progress-card');
    var progressText = qs('#progress-text');
    if (progressCard) progressCard.hidden = false;
    if (progressText) progressText.textContent = '0 / ' + selection.length;
    fetch('/api/photos/dropbox', {
      method: 'POST',
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': window.ILMU.csrf },
      credentials: 'same-origin',
      body: JSON.stringify({ files: selection })
    }).then(function (r) { return r.json(); }).then(function (json) {
      if (json && json.error) {
        window.ILMU.toast('Import failed: ' + (json.error.code || ''), { type: 'error' });
        if (btnImp) { btnImp.disabled = false; btnImp.innerHTML = icon('download') + 'Import selected'; }
        return;
      }
      var imported = json.imported || 0;
      var skipped = (json.errors || []).length;
      if (progressText) progressText.textContent = imported + ' / ' + selection.length;
      window.ILMU.toast('Imported ' + imported + ' photo' + (imported === 1 ? '' : 's') + ' from your Dropbox' + (skipped ? ' · ' + skipped + ' skipped' : '') + '.');
      var ul = qs('#upload-errors');
      (json.errors || []).forEach(function (er) {
        if (!ul) return;
        var li = document.createElement('li');
        li.textContent = er.message || 'One file could not be imported.';
        ul.appendChild(li);
      });
      if (dialog) dialog.close();
      setTimeout(function () { window.location.reload(); }, 900);
    }).catch(function () {
      window.ILMU.toast('Network error during import.', { type: 'error' });
      if (btnImp) { btnImp.disabled = false; btnImp.innerHTML = icon('download') + 'Import selected'; }
    });
  }
})();
