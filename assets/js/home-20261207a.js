/* Simple home: one upload button, folders, and two small modal actions. */
(function () {
  'use strict';

  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  function csrf() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
  }
  function toast(message, type) {
    if (window.ILMU && window.ILMU.toast) window.ILMU.toast(message, { type: type || '' });
  }

  /* ---- Timetable modal: choose a file, show a real loading screen ---- */
  var ttForm = document.getElementById('home-tt-form');
  var ttFile = document.getElementById('home-tt-file');
  var ttName = document.getElementById('home-tt-file-name');
  var ttThumb = document.getElementById('home-tt-thumb');
  var ttIcon = document.getElementById('home-tt-icon');
  var ttClear = document.getElementById('home-tt-file-clear');
  var ttIcs = document.getElementById('home-tt-ics');
  var ttIcsName = document.getElementById('home-tt-ics-name');
  var ttThumbUrl = null;
  var loading = document.getElementById('home-import-loading');
  var loadingFill = document.getElementById('home-import-fill');
  var loadingStep = document.getElementById('home-import-step');
  var loadingTitle = document.getElementById('home-import-title');
  var timer = null;

  function paintTtFile() {
    var f = ttFile && ttFile.files && ttFile.files[0];
    if (ttName) ttName.textContent = f ? f.name + ' · ' + Math.max(1, Math.round(f.size / 1024)) + ' KB' : '';
    if (ttClear) ttClear.hidden = !f;
    if (ttThumbUrl) { URL.revokeObjectURL(ttThumbUrl); ttThumbUrl = null; }
    var isImage = !!(f && f.type && f.type.indexOf('image/') === 0);
    if (ttThumb) {
      if (isImage) {
        ttThumbUrl = URL.createObjectURL(f);
        ttThumb.src = ttThumbUrl;
        ttThumb.hidden = false;
      } else {
        ttThumb.hidden = true;
        ttThumb.removeAttribute('src');
      }
    }
    if (ttIcon) ttIcon.hidden = !(f && !isImage);
  }
  if (ttFile && ttName) {
    ttFile.addEventListener('change', paintTtFile);
    if (ttClear) ttClear.addEventListener('click', function () { ttFile.value = ''; paintTtFile(); });
  }
  if (ttIcs && ttIcsName) {
    ttIcs.addEventListener('change', function () {
      var f = ttIcs.files && ttIcs.files[0];
      ttIcsName.textContent = f ? f.name : '';
    });
  }

  function showLoading() {
    if (!loading) return;
    loading.hidden = false;
    requestAnimationFrame(function () { loading.classList.add('show'); });
    if (loadingTitle) loadingTitle.textContent = 'Reading your timetable…';
    if (loadingFill) loadingFill.style.width = '8%';
    var steps = ['Uploading the file…', 'Reading the table…', 'Finding days and times…', 'Checking rooms…', 'Almost ready…'];
    var pct = 8;
    if (timer) clearInterval(timer);
    timer = setInterval(function () {
      pct = Math.min(92, pct + (pct < 55 ? 8 : 3));
      if (loadingFill) loadingFill.style.width = pct + '%';
      if (loadingStep) loadingStep.textContent = steps[Math.min(steps.length - 1, Math.floor(pct / 19))];
    }, 900);
  }
  function hideLoading() {
    if (timer) clearInterval(timer);
    if (loading) {
      loading.classList.remove('show');
      setTimeout(function () { loading.hidden = true; }, 200);
    }
  }

  if (ttForm) {
    ttForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var file = ttFile && ttFile.files && ttFile.files[0];
      if (!file) { toast('Choose a timetable photo or PDF first.', 'error'); return; }
      var button = ttForm.querySelector('button[type="submit"]');
      if (button) { button.disabled = true; button.classList.add('loading'); }
      showLoading();
      send(0);
    });
  }

  function send(attempt) {
    var fd = new FormData(ttForm);
    var xhr = new XMLHttpRequest();
    xhr.open('POST', ttForm.getAttribute('action') || '/api/timetable/import');
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.timeout = 240000;
    xhr.upload.onprogress = function (ev) {
      if (!ev.lengthComputable || !loadingFill) return;
      loadingFill.style.width = (6 + Math.round((ev.loaded / ev.total) * 46)) + '%';
    };
    xhr.onload = function () {
      var json = null;
      try { json = JSON.parse(xhr.responseText); } catch (err) {}
      if (xhr.status >= 200 && xhr.status < 300 && json && json.ok && json.redirect) {
        if (loadingFill) loadingFill.style.width = '100%';
        window.location.href = json.redirect;
        return;
      }
      var transient = xhr.status === 503 || (json && json.code === 'E_DB_BUSY');
      if (transient && attempt < 1) { setTimeout(function () { send(attempt + 1); }, 1200); return; }
      resetButton();
      hideLoading();
      toast((json && json.message) || 'Could not read this timetable. Try again.', 'error');
    };
    xhr.onerror = xhr.ontimeout = function () {
      if (attempt < 1) { setTimeout(function () { send(attempt + 1); }, 1200); return; }
      resetButton();
      hideLoading();
      toast('Connection lost. Your file is still selected — tap Import again.', 'error');
    };
    xhr.send(fd);
  }

  function resetButton() {
    if (!ttForm) return;
    var button = ttForm.querySelector('button[type="submit"]');
    if (button) { button.disabled = false; button.classList.remove('loading'); }
  }

  /* ---- More options toggle ---- */
  $$('[data-toggle-more]').forEach(function (button) {
    button.addEventListener('click', function () {
      var target = document.getElementById(button.getAttribute('aria-controls'));
      if (!target) return;
      var opening = target.hasAttribute('hidden');
      if (opening) target.removeAttribute('hidden'); else target.setAttribute('hidden', '');
      button.setAttribute('aria-expanded', opening ? 'true' : 'false');
    });
  });

  /* ---- Rename a folder ---- */
  $$('[data-rename-folder]').forEach(function (button) {
    button.addEventListener('click', function () {
      var id = button.getAttribute('data-folder-id') || '';
      var name = button.getAttribute('data-folder-name') || '';
      var code = button.getAttribute('data-folder-code') || '';
      var idInput = document.getElementById('home_rename_id');
      var nameInput = document.getElementById('home_rename_name');
      var codeInput = document.getElementById('home_rename_code');
      if (idInput) idInput.value = id;
      if (nameInput) nameInput.value = name;
      if (codeInput) codeInput.value = code;
      if (window.ILMU && window.ILMU.dialog) {
        var inst = window.ILMU.dialog('home-rename-dialog');
        if (inst) inst.open();
      }
      if (nameInput) setTimeout(function () { nameInput.focus(); nameInput.select(); }, 50);
    });
  });

  /* ---- Recycle bin actions ---- */
  function trashAction(path, confirmMessage) {
    if (confirmMessage && !window.confirm(confirmMessage)) return;
    fetch(path, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf() },
      body: JSON.stringify({ _csrf: csrf() })
    }).then(function (r) { return r.json(); }).then(function (json) {
      if (json && json.ok) window.location.reload();
      else toast((json && json.error && json.error.message) || 'Could not update the Recycle Bin.', 'error');
    }).catch(function () { toast('Could not update the Recycle Bin.', 'error'); });
  }
  $$('[data-trash-restore]').forEach(function (button) {
    button.addEventListener('click', function () { trashAction('/api/trash/restore', ''); });
  });
  $$('[data-trash-empty]').forEach(function (button) {
    button.addEventListener('click', function () { trashAction('/api/trash/empty', 'Empty the Recycle Bin for good? This cannot be undone.'); });
  });

  /* ---- Export modal: pick a folder, then export PDFs ---- */
  var exportForm = document.getElementById('home-export-form');
  if (exportForm) {
    exportForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var folder = (document.getElementById('home-export-folder') || {}).value || 'all';
      var status = document.getElementById('home-export-status');
      var button = exportForm.querySelector('button[type="submit"]');
      var data = { _csrf: csrf(), kind: 'pdfs', depth: 2, include_titles: 1 };
      if (folder.indexOf('subject-') === 0) {
        data.subjects = [parseInt(folder.slice(8), 10)];
        data.include_subjects = 1;
        data.include_documents = 0;
      } else if (folder === 'documents') {
        data.include_subjects = 0;
        data.include_documents = 1;
      } else if (folder === 'personal') {
        data.include_subjects = 0;
        data.include_documents = 0;
        data.include_personal = 1;
      } else if (folder === 'review') {
        data.include_subjects = 0;
        data.include_documents = 0;
        data.include_review = 1;
      }
      if (button) { button.disabled = true; button.classList.add('loading'); }
      if (status) status.textContent = 'Building your PDF…';
      fetch('/api/export', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf() },
        body: JSON.stringify(data)
      }).then(function (r) { return r.json(); }).then(function (json) {
        if (json && json.token) {
          if (status) status.textContent = 'Download ready.';
          window.location.href = '/download/' + encodeURIComponent(json.token);
        } else {
          throw new Error((json && json.error && json.error.message) || 'Export failed.');
        }
      }).catch(function (err) {
        if (button) { button.disabled = false; button.classList.remove('loading'); }
        if (status) status.textContent = err.message || 'Export failed.';
        toast(err.message || 'Export failed.', 'error');
      });
    });
  }
})();
