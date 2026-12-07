(function () {
  'use strict';
  var root = document.querySelector('[data-review-root]');
  if (!root) return;
  var dataEl = document.getElementById('photo-data');
  var photos = {};
  try { (JSON.parse(dataEl.textContent) || []).forEach(function (p) { photos[p.id] = p; }); } catch (e) {}
  var selectedId = null;
  var selectMode = false;
  var selection = new Set();
  var sheet = null;
  var looksDialog = null;
  var deleteDialog = null;
  var currentFilter = 'all';
  var labels = {
    personal: 'Personal',
    needs: 'Needs review',
    move: 'Move to folder',
    cancel: 'Cancel',
    moved: 'Photo moved.',
    undone: 'Move undone.',
    redone: 'Move restored.',
    confirmNil: 'Delete all photos and timetable data now?'
  };
  try {
    var labelsEl = document.getElementById('ui-labels');
    if (labelsEl) { labels = Object.assign(labels, JSON.parse(labelsEl.textContent) || {}); }
  } catch (e) {}

  function qs(s, r) { return (r || document).querySelector(s); }
  function friendly(text) {
    var t = String(text == null ? '' : text).trim();
    if (!t) return '';
    if (/^E_[A-Z0-9_]+$/.test(t)) {
      if (t === 'E_IMAGE_BOMB') return 'This image is very large, so Rakota could not read it automatically. It is still safe in Unsorted.';
      return 'Rakota could not read this file automatically. It is still safe in Unsorted.';
    }
    t = t.replace(/\bE_IMAGE_BOMB\b/g, 'the image was too large to read automatically');
    return t.replace(/\bE_AI_(LIMIT|TIMEOUT|BUDGET|OFF|AUTH|CREDITS|BAD_JSON)\b/g, 'the AI reader was unavailable');
  }
  function qsa(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function esc(v) { var d = document.createElement('div'); d.textContent = v == null ? '' : String(v); return d.innerHTML; }
  function folderName(key) {
    if (key === 'personal') return labels.personal;
    if (key === 'review') return labels.needs;
    var col = qs('[data-folder-key="' + key + '"]');
    if (!col) return key;
    var name = qs('.column-head span:nth-of-type(2)', col) || qs('.column-head span:nth-child(3)', col) || qs('.column-head span', col);
    return name ? name.textContent.trim() : key;
  }
  function colorFor(key) {
    var col = qs('[data-folder-key="' + key + '"]');
    if (!col) return null;
    var dot = qs('.column-head .dot', col);
    return dot ? dot.style.background : null;
  }

  function badgeHtml(p) {
    var out = '';
    var method = p.method || 'time';
    if (method === 'ai') out += '<span class="badge info">' + icon('scan-text') + 'Dibaca oleh Rakota</span>';
    else if (method === 'manual') out += '<span class="badge">' + icon('hand') + 'Manual</span>';
    else out += '<span class="badge">' + icon('clock') + 'Time</span>';
    if (p.near_edge) out += '<span class="badge warn">' + icon('triangle-alert') + 'Near class edge</span>';
    if (p.time_trust === 'medium') out += '<span class="badge warn">' + icon('clock') + 'Time from file name</span>';
    if (p.dup_group) out += '<span class="badge">' + icon('copy') + 'Possible duplicate</span>';
    if (p.blur_score != null && Number(p.blur_score) <= 500) out += '<span class="badge">' + icon('eye-off') + 'Possibly blurry</span>';
    return out;
  }
  function icon(name) { return '<svg class="icon sm" aria-hidden="true"><use href="/assets/icons/sprite.svg#i-' + name + '"></use></svg>'; }

  function renderSuggestions(p, selector) {
    var wrap = qs(selector);
    if (!wrap) return;
    var row = qs('.btn-row', wrap);
    row.innerHTML = '';
    var list = p.suggestions || [];
    if (!list.length) { wrap.hidden = true; return; }
    wrap.hidden = false;
    list.forEach(function (s) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'btn secondary sm';
      b.style.borderStyle = 'dashed';
      var template = s.reason === 'hint' ? (labels.suggestionHint || '{name} (time hint)') : (labels.suggestionNeighbour || '{name} (neighbours)');
      b.textContent = template.replace('{name}', s.name);
      b.addEventListener('click', function () { movePhotos([p.id], 'subject:' + s.subject_id); });
      row.appendChild(b);
    });
  }

  function renderInspector(id) {
    var p = photos[id];
    updatePhotoLinks(id);
    // bind the zoom viewer to the inspector image (rebound on every selection)
    var ivImg = qs('[data-inspector-img]');
    if (ivImg) {
      ivImg.style.cursor = 'zoom-in';
      ivImg.title = 'Click to zoom and highlight';
      ivImg.onclick = function () {
        if (window.ILMU_VIEWER) window.ILMU_VIEWER.show(id, viewerList());
      };
    }
    var body = qs('[data-inspector-body]');
    var empty = qs('[data-inspector-empty]');
    if (!p) { body.hidden = true; empty.hidden = false; return; }
    body.hidden = false; empty.hidden = true;
    qs('[data-inspector-img]').src = p.full;
    qs('[data-inspector-img]').alt = p.subject_name ? p.subject_name : labels.needs;
    qs('[data-inspector-subject]').textContent = p.subject_name || (p.bucket === 'personal' ? labels.personal : (p.bucket === 'documents' ? labels.documents : labels.needs));
    qs('[data-inspector-taken]').textContent = p.taken_local || '';
    var conf = p.confidence == null ? '—' : (p.confidence >= .9 ? 'High' : p.confidence >= .7 ? 'Medium' : 'Low');
    qs('[data-inspector-confidence]').textContent = conf;
    qs('[data-inspector-badges]').innerHTML = badgeHtml(p);
    var ul = qs('[data-inspector-reasons]');
    ul.innerHTML = '';
    (p.reasons || []).forEach(function (r) { var li = document.createElement('li'); li.textContent = friendly(r); ul.appendChild(li); });
    var evWrap = qs('[data-inspector-evidence-wrap]');
    var ev = friendly(p.evidence); if (ev) { evWrap.hidden = false; qs('[data-inspector-evidence]').textContent = ev; } else { evWrap.hidden = true; }
    renderSuggestions(p, '[data-inspector-suggestions]');
    syncMoveButtons();
  }

  function openSheet(id) {
    var p = photos[id];
    if (!p) return;
    if (!sheet) sheet = window.ILMU.openSheet('photo-sheet');
    qs('[data-sheet-img]').src = p.full;
    qs('[data-sheet-subject]').textContent = p.subject_name || (p.bucket === 'personal' ? labels.personal : (p.bucket === 'documents' ? labels.documents : labels.needs));
    qs('[data-sheet-taken]').textContent = p.taken_local || '';
    qs('[data-sheet-badges]').innerHTML = badgeHtml(p);
    var ul = qs('[data-sheet-reasons]'); ul.innerHTML = '';
    (p.reasons || []).forEach(function (r) { var li = document.createElement('li'); li.textContent = friendly(r); ul.appendChild(li); });
    var evWrap = qs('[data-sheet-evidence-wrap]');
    var ev = friendly(p.evidence); if (ev) { evWrap.hidden = false; qs('[data-sheet-evidence]').textContent = ev; } else { evWrap.hidden = true; }
    renderSuggestions(p, '[data-sheet-suggestions]');
    qs('[data-sheet-move-select]').value = p.bucket === 'subject' ? 'subject:' + p.subject_id : p.bucket;
    syncMoveButtons();
    sheet.open();
  }

  // full-screen zoom/highlight viewer for the selected photo
  function viewerList() {
    return qsa('.tile[data-photo-id]').map(function (t) { return Number(t.getAttribute('data-photo-id')); });
  }

  function openViewer(id) {
    if (window.ILMU_VIEWER) window.ILMU_VIEWER.show(id, viewerList());
  }

  function selectTile(id, noSheet) {
    selectedId = id;
    qsa('.tile.selected').forEach(function (t) { t.classList.remove('selected'); });
    var tile = qs('.tile[data-photo-id="' + id + '"]');
    if (tile) tile.classList.add('selected');
    renderInspector(id);
    if (!noSheet && window.matchMedia('(max-width: 1279px)').matches) openSheet(id);
  }

  function folderName(key) {
    var selectors = ['#sheet-move option[value="' + key + '"]', '#move-select option[value="' + key + '"]'];
    for (var i = 0; i < selectors.length; i++) {
      var opt = qs(selectors[i]);
      if (opt && opt.textContent) return opt.textContent.trim();
    }
    return 'the folder';
  }

  function nextVisibleId(currentId) {
    var tiles = qsa('.tile[data-photo-id]:not([hidden])');
    for (var i = 0; i < tiles.length; i++) {
      if (Number(tiles[i].getAttribute('data-photo-id')) === Number(currentId)) {
        return tiles[i + 1] ? Number(tiles[i + 1].getAttribute('data-photo-id')) : null;
      }
    }
    return null;
  }

  function syncMoveButtons() {
    var inspector = qs('[data-inspector-move]');
    var insSel = qs('[data-move-select]');
    if (inspector) inspector.disabled = !(insSel && insSel.value);
    var sheetBtn = qs('[data-sheet-move]');
    var sheetSel = qs('[data-sheet-move-select]');
    if (sheetBtn) sheetBtn.disabled = !(sheetSel && sheetSel.value);
  }

  function toggleSelection(id) {
    if (selection.has(id)) selection.delete(id); else selection.add(id);
    var tile = qs('.tile[data-photo-id="' + id + '"]');
    if (tile) tile.classList.toggle('selected', selection.has(id));
    updateSelectionUI();
  }

  // Download link + photo info: refresh when selection changes
  function updatePhotoLinks(id) {
    var p = photos[id];
    var dl = qs('#inspector-download');
    if (dl && p) { dl.href = p.full; dl.setAttribute('download', 'ilmu-photo-' + id + '.jpg'); }
  }

  // Photo info dialog: shows all stored metadata for the selected photo
  qsa('[data-photo-info]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!selectedId) return;
      var p = photos[selectedId];
      if (!p) return;
      var rows = [
        ['Photo ID', p.id],
        ['Folder', p.subject_name || (p.bucket === 'personal' ? labels.personal : (p.bucket === 'documents' ? labels.documents : labels.needs))],
        ['Taken', p.taken_local || 'unknown'],
        ['Placed by', p.method === 'time' ? 'Class time' : (p.method === 'ai' ? 'Rakota read' : 'You manually')],
        ['Confidence', p.confidence == null ? '—' : Math.round(p.confidence * 100) + '%'],
        ['Time source', p.time_trust === 'high' ? 'EXIF (reliable)' : (p.time_trust === 'medium' ? 'File name' : 'None')],
        ['Photo type', p.source_kind || 'unknown'],
        ['Near class edge', p.near_edge ? 'Yes (within grace period)' : 'No'],
        ['Duplicate group', p.dup_group ? 'Group ' + p.dup_group : '—'],
        ['Blur score', p.blur_score == null ? '—' : (Number(p.blur_score) <= 500 ? 'Possibly blurry' : 'Sharp')]
      ];
      var html = '<div class="sheet-head"><h2>Photo information</h2><button class="icon-btn" type="button" data-close>' + icon('x') + '</button></div><div class="sheet-body"><div class="meta stack">' +
        rows.map(function (r) { return '<div><div class="k">' + r[0] + '</div><div>' + esc(String(r[1])) + '</div></div>'; }).join('') +
        '</div></div>';
      var dlg = document.getElementById('photo-info');
      if (!dlg) {
        dlg = document.createElement('div');
        dlg.id = 'photo-info';
        dlg.className = 'dialog';
        dlg.setAttribute('role', 'dialog');
        dlg.setAttribute('aria-modal', 'true');
        document.body.appendChild(dlg);
      }
      dlg.innerHTML = html;
      var inst = window.ILMU.dialog('photo-info');
      if (inst) inst.open();
    });
  });

  // Keyboard shortcuts: arrows navigate, e = edit, r = read text
  var keyNav = function (e) {
    var tag = (e.target.tagName || '').toLowerCase();
    if (tag === 'input' || tag === 'select' || tag === 'textarea') return;
    if (document.querySelector('.dialog.open') || qs('.sheet.open')) return;
    var ids = Object.keys(photos).map(Number).sort(function (a, b) { return a - b; });
    if (!ids.length) return;
    var idx = ids.indexOf(selectedId);
    if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
      e.preventDefault();
      selectTile(ids[Math.min(idx + 1, ids.length - 1)]);
    } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
      e.preventDefault();
      selectTile(ids[Math.max(idx - 1, 0)]);
    } else if (e.key === 'e' || e.key === 'E') {
      if (selectedId && window.ILMU_EDIT) window.ILMU_EDIT.open(selectedId);
    } else if (e.key === 'r' || e.key === 'R') {
      if (selectedId && window.ILMU_OCR) window.ILMU_OCR.open(selectedId);
    }
  };
  document.addEventListener('keydown', keyNav);

  // Sync to Dropbox: push sorted photos into the user's Dropbox folders.
  var dbxCallout = document.getElementById('dbx-reconnect-callout');
  function showDbxReconnect(show) {
    if (dbxCallout) dbxCallout.hidden = !show;
  }
  function dbxNeedsReconnect(res) {
    showDbxReconnect(true);
    window.ILMU.toast((res && res.message) || 'Reconnect Dropbox once, then Rakota will finish syncing.', { type: 'error' });
  }
  function startDbxSync(button, automatic) {
    var original = button ? button.innerHTML : '';
    if (button) { button.disabled = true; button.innerHTML = icon('folder') + ' Syncing…'; }
    var reset = function () { if (button) { button.disabled = false; button.innerHTML = original; } };
    var run = function () {
      window.ILMU.post('/api/dropbox/sync-out', {}).then(function (res) {
        if (res && res.ok === false && res.error === 'not_connected') {
          window.ILMU.toast('Connect your Dropbox first.', { type: 'error' });
          reset();
          return;
        }
        if (res && (res.code === 'DBX_RECONNECT' || res.error === 'dropbox_reconnect')) {
          dbxNeedsReconnect(res);
          reset();
          return;
        }
        if (res && res.error) {
          window.ILMU.toast('Sync failed. Please try again.', { type: 'error' });
          reset();
          return;
        }
        showDbxReconnect(false);
        if (res.remaining > 0) {
          if (button) button.innerHTML = icon('folder') + ' Syncing… ' + res.remaining + ' left';
          setTimeout(run, 400);
          return;
        }
        reset();
        window.ILMU.toast(automatic
          ? '\u2713 Dropbox reconnected. All pending photos are synced.'
          : '\u2713 All photos are in your Dropbox (/ILMU folder).');
      }).catch(function () {
        reset();
        window.ILMU.toast('Could not sync to Dropbox. Check your connection.', { type: 'error' });
      });
    };
    run();
  }
  qsa('[data-sync-dropbox]').forEach(function (b) {
    b.addEventListener('click', function () { startDbxSync(b, false); });
  });

  // Show Reconnect as soon as the account page knows write access is missing.
  fetch('/api/dropbox/status', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
    .then(function (r) { return r.json(); })
    .then(function (j) {
      if (j && j.connected && j.needs_reconnect) showDbxReconnect(true);
    })
    .catch(function () {});
  // Coming back from Dropbox: retry the pending sync-out automatically.
  var dbxQuery = new URLSearchParams(window.location.search);
  if (dbxQuery.get('dbx') === 'reconnected') {
    history.replaceState({}, '', window.location.pathname + (dbxQuery.get('q') ? '?q=' + encodeURIComponent(dbxQuery.get('q')) : ''));
    showDbxReconnect(false);
    window.ILMU.toast('Dropbox reconnected. Finishing the pending sync…');
    var syncBtn = qs('[data-sync-dropbox]');
    setTimeout(function () { startDbxSync(syncBtn, true); }, 400);
  }

  // Photo editing + OCR entry points
  qsa('[data-edit-photo]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (selectedId && window.ILMU_EDIT) window.ILMU_EDIT.open(selectedId);
    });
  });
  qsa('[data-ocr-photo]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (selectedId && window.ILMU_OCR) window.ILMU_OCR.open(selectedId);
    });
  });

  function updateSelectionUI() {
    var n = selection.size;
    qsa('[data-selected-label]').forEach(function (el) { el.textContent = n + ' selected'; el.hidden = n === 0; });
    qsa('[data-move-selected]').forEach(function (b) { b.hidden = n === 0; });
    qsa('[data-select-mode]').forEach(function (b) { b.setAttribute('aria-pressed', selectMode ? 'true' : 'false'); });
    qsa('[data-selection-count]').forEach(function (el) { el.textContent = n + ' selected'; el.hidden = n === 0 || !selectMode; });
  }

  qsa('.tile').forEach(function (tile) {
    var pressTimer = null;
    tile.draggable = true;
    tile.addEventListener('click', function (e) {
      var id = Number(tile.getAttribute('data-photo-id'));
      if (selectMode) { e.preventDefault(); toggleSelection(id); return; }
      if (pressMoved) { pressMoved = false; return; }
      selectTile(id);
    });
    tile.addEventListener('dblclick', function (e) {
      e.preventDefault();
      var id = Number(tile.getAttribute('data-photo-id'));
      if (window.ILMU_VIEWER) window.ILMU_VIEWER.show(id, viewerList());
    });
    var pressMoved = false;
    tile.addEventListener('pointerdown', function () {
      pressMoved = false;
      pressTimer = setTimeout(function () {
        pressMoved = true;
        selectMode = true;
        toggleSelection(Number(tile.getAttribute('data-photo-id')));
        updateSelectionUI();
      }, 500);
    });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) { tile.addEventListener(ev, function () { clearTimeout(pressTimer); }); });
    tile.addEventListener('dragstart', function (e) {
      e.dataTransfer.setData('text/plain', tile.getAttribute('data-photo-id'));
      e.dataTransfer.effectAllowed = 'move';
    });
  });

  qsa('[data-drop]').forEach(function (zone) {
    zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.parentElement.style.outline = '2px solid var(--primary)'; });
    zone.addEventListener('dragleave', function () { zone.parentElement.style.outline = ''; });
    zone.addEventListener('drop', function (e) {
      e.preventDefault();
      zone.parentElement.style.outline = '';
      var id = Number(e.dataTransfer.getData('text/plain'));
      var key = zone.getAttribute('data-drop');
      if (id) movePhotos([id], key);
    });
  });

  function targetPayload(key) {
    if (key === 'personal') return { bucket: 'personal', subject_id: null };
    if (key === 'documents') return { bucket: 'documents', subject_id: null };
    if (key === 'review') return { bucket: 'review', subject_id: null };
    return { bucket: 'subject', subject_id: Number(key.split(':')[1]) };
  }

  function movePhotos(ids, key, opts) {
    if (!ids.length || !key) return;
    opts = opts || {};
    var nextId = opts.advance ? nextVisibleId(ids[0]) : null;
    var payload = targetPayload(key);
    payload.ids = ids;
    // Teach the course-code memory: when a manual move maps a course code to
    // a folder, future uploads with that code auto-assign.
    if (window.ILMU_SMART && payload.bucket === 'subject' && payload.subject_id) {
      ids.forEach(function (id) {
        var p = photos[id];
        if (!p) return;
        var code = ((p.subject_code || '') + ' ' + (p.reasons ? p.reasons.join(' ') : '') + ' ' + (p.subject_name || '')).match(/(?<![A-Za-z])([A-Za-z]{2,4})\s?(\d{3,4})(?!\d)/);
        if (code) {
          window.ILMU.post('/api/course-map', { code: (code[1] + code[2]).toUpperCase(), subject_id: payload.subject_id }).catch(function () {});
        }
      });
    }
    window.ILMU.post('/api/photos/move', payload).then(function (res) {
      ids.forEach(function (id) {
        var p = photos[id];
        if (!p) return;
        p.bucket = payload.bucket;
        p.subject_id = payload.subject_id;
        p.method = 'manual';
        var tile = qs('.tile[data-photo-id="' + id + '"]');
        var dest = qs('[data-drop="' + key + '"]');
        if (tile && dest) {
          tile.setAttribute('data-bucket', payload.bucket);
          tile.setAttribute('data-subject', payload.subject_id || 0);
          tile.classList.remove('selected');
          dest.appendChild(tile);
        }
      });
      qsa('.column').forEach(function (col) {
        var count = qsa('.tile', col).length;
        var c = qs('.column-head .count', col);
        if (c) c.textContent = count;
      });
      selection.clear(); selectMode = false; updateSelectionUI();
      var name = folderName(key);
      var message = ids.length > 1 ? ('Moved ' + ids.length + ' files to ' + name) : ('Moved to ' + name);
      if (opts.advance) {
        if (nextId) {
          selectTile(nextId, opts.sheet ? false : true);
        } else {
          if (sheet && opts.sheet) sheet.close();
          selectedId = null;
          renderInspector(null);
        }
      } else {
        renderInspector(ids[0]);
      }
      window.ILMU.toast(message, { undo: function () { undo(); } });
    }).catch(function (err) {
      window.ILMU.toast(err.payload && err.payload.error ? err.payload.error.message_key : 'Could not move this photo.', { type: 'error' });
    });
  }

  function undo() {
    window.ILMU.post('/api/undo', {}).then(function (res) {
      window.ILMU.toast(labels.undone);
      refreshAfterUndoRedo(res);
    }).catch(function () { window.ILMU.toast('Nothing to undo.', { type: 'error' }); });
  }
  function redo() {
    window.ILMU.post('/api/redo', {}).then(function (res) {
      window.ILMU.toast(labels.redone);
      refreshAfterUndoRedo(res);
    }).catch(function () { window.ILMU.toast('Nothing to redo.', { type: 'error' }); });
  }
  // The API returns the affected photo's new placement; move the tile locally
  // instead of reloading the whole page so scroll position and filter survive.
  function refreshAfterUndoRedo(res) {
    if (res && res.photo && res.photo.id && res.photo.bucket) {
      var p = photos[res.photo.id];
      if (p) {
        p.bucket = res.photo.bucket;
        p.subject_id = res.photo.subject_id;
        p.method = res.photo.method || p.method;
        var key = res.photo.bucket === 'subject' ? 'subject:' + res.photo.subject_id : res.photo.bucket;
        var tile = qs('.tile[data-photo-id="' + res.photo.id + '"]');
        var dest = qs('[data-drop="' + key + '"]');
        if (tile && dest) { tile.setAttribute('data-bucket', p.bucket); tile.setAttribute('data-subject', p.subject_id || 0); dest.appendChild(tile); }
        qsa('.column').forEach(function (col) {
          var c = qs('.column-head .count', col);
          if (c) c.textContent = qsa('.tile', col).length;
        });
        renderInspector(res.photo.id);
        return;
      }
    }
    setTimeout(function () { location.reload(); }, 350);
  }

  var inspImg = qs('[data-inspector-img]');
  if (inspImg) {
    inspImg.style.cursor = 'zoom-in';
    inspImg.title = 'Click to zoom and highlight';
    inspImg.addEventListener('click', function () { if (selectedId) openViewer(selectedId); });
  }
  // also from the mobile sheet photo
  var sheetImg = qs('[data-sheet-img]');
  if (sheetImg) {
    sheetImg.style.cursor = 'zoom-in';
    sheetImg.addEventListener('click', function () { if (selectedId) openViewer(selectedId); });
  }

  qsa('[data-undo]').forEach(function (b) { b.addEventListener('click', undo); });
  qsa('[data-redo]').forEach(function (b) { b.addEventListener('click', redo); });
  qsa('[data-select-mode]').forEach(function (b) {
    b.addEventListener('click', function () {
      selectMode = !selectMode;
      if (!selectMode) selection.clear();
      qsa('.tile.selected').forEach(function (t) { t.classList.remove('selected'); });
      updateSelectionUI();
    });
  });

  qsa('[data-move-select]').forEach(function (sel) { sel.addEventListener('change', syncMoveButtons); });
  qsa('[data-sheet-move-select]').forEach(function (sel) { sel.addEventListener('change', syncMoveButtons); });
  qsa('[data-inspector-move]').forEach(function (b) { b.addEventListener('click', function () {
    var sel = qs('[data-move-select]');
    if (selectedId && sel.value) movePhotos([selectedId], sel.value, { advance: true });
  }); });
  qsa('[data-sheet-move]').forEach(function (b) { b.addEventListener('click', function () {
    var sel = qs('[data-sheet-move-select]');
    if (selectedId && sel.value) movePhotos([selectedId], sel.value, { advance: true, sheet: true });
  }); });
  syncMoveButtons();

  qsa('[data-move-selected]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!selection.size) return;
      var dialog = qs('#move-dialog');
      if (!dialog) {
        dialog = document.createElement('div');
        dialog.id = 'move-dialog';
        dialog.className = 'dialog';
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        var list = qsa('.column').map(function (col) {
          var key = col.getAttribute('data-folder-key');
          var nameEl = qs('.column-head span:nth-of-type(2)', col) || qs('.column-head span:nth-child(3)', col) || qs('.column-head span', col);
          var name = nameEl ? nameEl.textContent.trim() : key;
          return '<button class="btn secondary block" type="button" data-move-target="' + key + '" style="justify-content:flex-start">' + esc(name) + '</button>';
        }).join('');
        dialog.innerHTML = '<div class="sheet-head"><h2>' + labels.move + '</h2><button class="icon-btn" type="button" data-close>' + icon('x') + '</button></div><div class="sheet-body stack">' + list + '</div>';
        document.body.appendChild(dialog);
        qsa('[data-move-target]', dialog).forEach(function (btn) {
          btn.addEventListener('click', function () {
            movePhotos(Array.from(selection), btn.getAttribute('data-move-target'));
            dlg.close();
          });
        });
        var dlg = window.ILMU.dialog('move-dialog');
        dialog.addEventListener('click', function (e) { if (e.target.hasAttribute('data-close')) dlg.close(); });
      }
      var inst = window.ILMU.dialog('move-dialog');
      if (inst) inst.open();
    });
  });

  qsa('[data-filter]').forEach(function (b) {
    b.addEventListener('click', function () {
      var f = b.getAttribute('data-filter');
      qsa('[data-filter]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
      qsa('.tile').forEach(function (t) {
        var id = Number(t.getAttribute('data-photo-id'));
        var p = photos[id];
        var show = f === 'all' || (f === 'time' && p.method === 'time' && p.bucket === 'subject') || (f === 'ai' && p.method === 'ai') || (f === 'personal' && p.bucket === 'personal') || (f === 'review' && p.bucket === 'review');
        t.hidden = !show;
      });
    });
  });

  qsa('[data-looks-good]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!looksDialog) looksDialog = window.ILMU.dialog('looks-dialog');
      looksDialog.open();
    });
  });
  qsa('[data-confirm-looks]').forEach(function (b) {
    b.addEventListener('click', function () {
      window.ILMU.post('/api/confirm', {}).then(function () {
        window.location.href = '/export';
      }).catch(function () { window.ILMU.toast('Could not confirm. Try again.', { type: 'error' }); });
    });
  });
  qsa('[data-delete-photo]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!selectedId) return;
      if (!window.confirm('Move this file to the Recycle Bin?')) return;
      b.disabled = true;
      window.ILMU.post('/api/photos/delete', { ids: [selectedId] }).then(function () {
        window.ILMU.toast('Moved to Recycle Bin.', {});
        setTimeout(function () { location.reload(); }, 350);
      }).catch(function () {
        b.disabled = false;
        window.ILMU.toast('Could not delete this file.', { type: 'error' });
      });
    });
  });

  qsa('[data-open-delete]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!deleteDialog) deleteDialog = window.ILMU.dialog('delete-dialog');
      deleteDialog.open();
    });
  });
  qsa('[data-confirm-delete]').forEach(function (b) {
    b.addEventListener('click', function () {
      fetch('/api/session', { method: 'DELETE', headers: { 'Accept': 'application/json', 'X-CSRF-Token': window.ILMU.csrf }, credentials: 'same-origin' })
        .then(function () { window.location.href = '/?deleted=1'; })
        .catch(function () { window.ILMU.toast('Could not delete. Try again.', { type: 'error' }); });
    });
  });

  qsa('[data-review-queue]').forEach(function (b) {
    b.addEventListener('click', function () {
      qsa('[data-filter="review"]').forEach(function (x) { x.click(); });
      var first = qs('.tile:not([hidden])');
      if (first) selectTile(Number(first.getAttribute('data-photo-id')));
    });
  });

  document.addEventListener('keydown', function (e) {
    var tag = (e.target.tagName || '').toLowerCase();
    if (tag === 'input' || tag === 'select' || tag === 'textarea') return;
    if (e.key === 'z' && !e.shiftKey) { e.preventDefault(); undo(); }
    if (e.key === 'Z' || (e.key === 'z' && e.shiftKey)) { e.preventDefault(); redo(); }
    if (e.key === 'm' || e.key === 'M') {
      if (selectedId) { var sel = qs('[data-move-select]'); if (sel) sel.focus(); }
    }
    if (e.key === 'Escape') {
      if (sheet) sheet.close();
      qsa('.dialog.open').forEach(function (d) { d.classList.remove('open'); });
      var scrim = qs('#scrim'); if (scrim) scrim.classList.remove('open');
    }
  });

  qsa('[data-scroll-folder]').forEach(function (b) {
    b.addEventListener('click', function () {
      var target = document.getElementById(b.getAttribute('data-scroll-folder'));
      if (target) target.scrollIntoView({ behavior: 'smooth', inline: 'start', block: 'nearest' });
    });
  });

  qsa('[data-clock-apply]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var shift = Number(btn.getAttribute('data-clock-apply'));
      btn.disabled = true;
      window.ILMU.post('/api/clock-shift', { shift: shift }).then(function () {
        window.ILMU.toast(labels.clockApplied || 'Clock shift applied.');
        setTimeout(function () { location.reload(); }, 500);
      }).catch(function () { btn.disabled = false; window.ILMU.toast('Could not apply the clock shift.', { type: 'error' }); });
    });
  });
  qsa('[data-clock-dismiss]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var banner = btn.closest('[data-clock-banner]');
      if (banner) banner.remove();
      window.ILMU.post('/api/clock-shift/dismiss', {}).catch(function () {});
    });
  });

  qsa('[data-run-ai]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (btn.disabled) return;
      btn.disabled = true;
      var original = btn.textContent;
      btn.textContent = 'Reading photos…';
      if (window.ILMU && window.ILMU.bgTask) window.ILMU.bgTask.start('Reading photos with AI…');
      var poll = function () {
        window.ILMU.post('/api/jobs/run', { limit: 3 }).then(function (res) {
          if (res.ran === 0 || res.queued === 0 || res.status === 'off' || res.status === 'budget') {
            if (window.ILMU && window.ILMU.bgTask) window.ILMU.bgTask.done();
            window.ILMU.toast('Rakota finished. Reloading the review board.');
            setTimeout(function () { location.reload(); }, 600);
            return;
          }
          if (window.ILMU && window.ILMU.bgTask) window.ILMU.bgTask.update('Reading photos with AI… ' + (res.queued || 0) + ' left');
          btn.textContent = 'Reading photos… ' + (res.queued || 0) + ' left';
          setTimeout(poll, 250);
        }).catch(function (err) {
          btn.disabled = false;
          btn.textContent = original;
          if (window.ILMU && window.ILMU.bgTask) window.ILMU.bgTask.done();
          window.ILMU.toast(err && err.payload && err.payload.error ? err.payload.error.message_key : 'Rakota could not run.', { type: 'error' });
        });
      };
      poll();
    });
  });

  updateSelectionUI();
  var initial = qsa('.tile')[0];
  if (initial) {
    selectedId = Number(initial.getAttribute('data-photo-id'));
    initial.classList.add('selected');
    renderInspector(selectedId);
  }
})();
