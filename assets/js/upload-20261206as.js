(function () {
  'use strict';
  var dz = document.getElementById('dropzone');
  if (!dz) return;
  var allFiles = document.getElementById('all-input');
  var gallery = document.getElementById('file-input');
  var docs = document.getElementById('doc-input');
  var camera = document.getElementById('camera-input');
  var progressCard = document.getElementById('progress-card');
  var progressBar = document.getElementById('progress-bar');
  var progressText = document.getElementById('progress-text');
  var resultsCard = document.getElementById('results-card');
  var resultsGrid = document.getElementById('upload-results');
  var resultsTitle = document.getElementById('results-title');
  var resultsSub = document.getElementById('results-sub');
  var errorList = document.getElementById('upload-errors');
  var uploadError = document.getElementById('upload-error');
  var duplicateBadge = document.getElementById('duplicate-badge');
  var addMore = document.getElementById('add-more');
  var picked = document.getElementById('upload-picked');
  var pickedTitle = document.getElementById('upload-picked-title');
  var pickedList = document.getElementById('upload-picked-list');
  var pickedClear = document.getElementById('upload-picked-clear');
  var hint = document.getElementById('upload-hint');
  var csrf = window.ILMU ? window.ILMU.csrf : '';
  var running = false;
  // After automatic classification we reload once; show the result as a toast.
  try {
    var autoN = sessionStorage.getItem('ilmu_auto_classified');
    if (autoN) {
      sessionStorage.removeItem('ilmu_auto_classified');
      setTimeout(function () {
        window.ILMU.toast('✓ AI sorted ' + autoN + ' unclear file' + (autoN === '1' ? '' : 's') + '.', {});
      }, 350);
    }
  } catch (e) {}

  // If the picker closes with nothing selected, say so instead of leaving the
  // user staring at an unchanged screen.
  function armPicker(input) {
    if (!input) return;
    var onFocus = function () {
      setTimeout(function () {
        if (hint && staged.length === 0 && (!input.files || !input.files.length)) {
          hint.hidden = false;
          hint.textContent = 'No file selected. Tap a button to try again.';
          hint.classList.add('danger');
        }
        window.removeEventListener('focus', onFocus);
      }, 450);
    };
    window.addEventListener('focus', onFocus);
    setTimeout(function () { window.removeEventListener('focus', onFocus); }, 30000);
    input.click();
  }

  function openAny() { if (!running) armPicker(allFiles); }
  function openGallery() { if (!running) armPicker(gallery); }
  function openDocs() { if (!running) armPicker(docs); }
  function openCamera() { if (!running) armPicker(camera); }
  var pickAll = document.getElementById('pick-all');
  if (pickAll) pickAll.addEventListener('click', function (e) { e.stopPropagation(); openAny(); });
  var pickGallery = document.getElementById('pick-gallery');
  if (pickGallery) pickGallery.addEventListener('click', function (e) { e.stopPropagation(); openGallery(); });
  if (document.getElementById('pick-docs')) {
    document.getElementById('pick-docs').addEventListener('click', function (e) { e.stopPropagation(); openDocs(); });
  }
  if (document.getElementById('pick-camera')) {
    document.getElementById('pick-camera').addEventListener('click', function (e) { e.stopPropagation(); openCamera(); });
  }
  dz.addEventListener('click', openAny);
  dz.addEventListener('dblclick', function (e) { e.preventDefault(); openAny(); });
  dz.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openAny(); } });
  dz.addEventListener('dragover', function (e) { e.preventDefault(); dz.style.borderColor = 'var(--primary)'; dz.classList.add('drag-active'); });
  dz.addEventListener('dragleave', function () { dz.style.borderColor = ''; dz.classList.remove('drag-active'); });
  dz.addEventListener('drop', function (e) {
    e.preventDefault();
    dz.style.borderColor = '';
    dz.classList.remove('drag-active');
    if (e.dataTransfer && e.dataTransfer.files.length) stageFiles(e.dataTransfer.files);
  });
  var staged = [];

  var tesseractPromise = null;
  function isImageFile(file) { return !!file && /^image\//.test(file.type || ''); }
  function loadTesseract() {
    if (window.Tesseract) return Promise.resolve(window.Tesseract);
    if (tesseractPromise) return tesseractPromise;
    tesseractPromise = new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = 'https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js';
      s.async = true;
      s.onload = function () { window.Tesseract ? resolve(window.Tesseract) : reject(new Error('Tesseract unavailable')); };
      s.onerror = function () { reject(new Error('Tesseract load failed')); };
      document.head.appendChild(s);
    });
    return tesseractPromise;
  }
  function ocrImage(file) {
    return new Promise(function (resolve) {
      var finished = false;
      var timer = setTimeout(function () { if (!finished) { finished = true; resolve(''); } }, 8000);
      loadTesseract().then(function (T) {
        var img = new Image();
        var url = URL.createObjectURL(file);
        img.onload = function () {
          try {
            var max = 1200;
            var scale = Math.min(1, max / Math.max(img.width, img.height));
            var c = document.createElement('canvas');
            c.width = Math.max(1, Math.round(img.width * scale));
            c.height = Math.max(1, Math.round(img.height * scale));
            c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
            T.recognize(c, 'eng+msa').then(function (r) {
              if (finished) return;
              finished = true; clearTimeout(timer);
              resolve(String((r && r.data && r.data.text) || '').slice(0, 1500));
            }).catch(function () { if (!finished) { finished = true; clearTimeout(timer); resolve(''); } });
          } catch (e) { if (!finished) { finished = true; clearTimeout(timer); resolve(''); } }
          finally { URL.revokeObjectURL(url); }
        };
        img.onerror = function () { if (!finished) { finished = true; clearTimeout(timer); resolve(''); } URL.revokeObjectURL(url); };
        img.src = url;
      }).catch(function () { if (!finished) { finished = true; clearTimeout(timer); resolve(''); } });
    });
  }

  function stageFiles(fileList) {
    if (sending) return;
    var files = Array.prototype.slice.call(fileList);
    files.forEach(function (f) { staged.push(f); });
    updateSendBar();
    // fast client rejection while staging
    if (window.ILMU_SMART) {
      staged = staged.filter(function (f) {
        if (!ILMU_SMART.isAllowed(f.name)) {
          window.ILMU.toast(f.name + ' isn\u2019t an allowed type.', { type: 'error' });
          return false;
        }
        return true;
      });
      updateSendBar();
    }
  }

  function fmtSize(n) {
    n = Number(n) || 0;
    if (n >= 1048576) return (n / 1048576).toFixed(1) + ' MB';
    if (n >= 1024) return Math.round(n / 1024) + ' KB';
    return n + ' B';
  }

  function renderPicked() {
    if (!picked || !pickedTitle || !pickedList) return;
    if (staged.length === 0) {
      picked.hidden = true;
      return;
    }
    picked.hidden = false;
    pickedTitle.textContent = staged.length + ' / ' + staged.length + ' selected';
    pickedList.innerHTML = '';
    var summary = document.createElement('span');
    summary.className = 'upload-picked-summary';
    summary.textContent = staged.length === 1 ? 'Ready to upload' : 'All ' + staged.length + ' ready to upload';
    pickedList.appendChild(summary);
  }

  function updateSendBar() {
    var bar = document.getElementById('mobile-send-bar');
    var count = document.getElementById('mobile-send-count');
    var btn = document.getElementById('mobile-send-btn');
    var label = document.getElementById('mobile-send-label');
    var badge = document.getElementById('mobile-send-badge');
    var pickedSend = document.getElementById('upload-picked-send');
    var dz = document.getElementById('dropzone');
    renderPicked();
    if (!bar || !count || !btn) return;
    if (staged.length === 0) {
      bar.hidden = true;
      document.body.classList.remove('has-send-bar');
      if (dz) dz.classList.remove('has-selection');
      if (pickedSend) pickedSend.hidden = true;
      if (badge) badge.hidden = true;
      return;
    }
    bar.hidden = false;
    document.body.classList.add('has-send-bar');
    if (dz) dz.classList.add('has-selection');
    count.textContent = staged.length + (staged.length === 1 ? ' file' : ' files') + ' ready';
    if (label) label.textContent = 'Send ' + staged.length;
    if (badge) { badge.hidden = false; badge.textContent = String(staged.length); }
    if (pickedSend) {
      pickedSend.hidden = false;
      pickedSend.textContent = 'Send ' + staged.length + (staged.length === 1 ? ' file' : ' files');
    }
    btn.setAttribute('aria-label', 'Send ' + staged.length + (staged.length === 1 ? ' file' : ' files'));
    btn.disabled = false;
    btn.classList.remove('flying');
    if (hint) {
      hint.hidden = true;
      hint.classList.remove('danger');
    }
  }

  var sending = false;
  function sendStaged() {
    if (!staged.length || sending) return;
    sending = true;
    var files = staged.slice();
    var btn = document.getElementById('mobile-send-btn');
    if (btn) {
      btn.classList.add('flying');
      btn.disabled = true;
      var sendLabel = document.getElementById('mobile-send-label');
      if (sendLabel) sendLabel.textContent = 'Sending…';
    }
    // Let the paper plane fly, then begin the upload.
    setTimeout(function () {
      staged = [];
      updateSendBar();
      sending = false;
      handleFiles(files);
    }, 420);
  }

  var rail = null;
  function setRail(pct, visible, ok) {
    rail = rail || document.getElementById('upload-rail');
    var fill = document.getElementById('upload-rail-fill');
    var label = document.getElementById('upload-rail-pct');
    if (!rail || !fill || !label) return;
    rail.hidden = !visible;
    if (!visible) return;
    pct = Math.max(0, Math.min(100, Math.round(pct)));
    fill.style.height = pct + '%';
    label.textContent = pct + '%';
    rail.setAttribute('aria-valuenow', String(pct));
    rail.classList.toggle('done', pct >= 100 && ok !== false);
  }

  function clearStaged() {
    staged = [];
    updateSendBar();
  }

  if (document.getElementById('mobile-send-btn')) {
    document.getElementById('mobile-send-btn').addEventListener('click', sendStaged);
  }
  if (document.getElementById('mobile-send-clear')) {
    document.getElementById('mobile-send-clear').addEventListener('click', clearStaged);
  }
  if (document.getElementById('upload-picked-send')) {
    document.getElementById('upload-picked-send').addEventListener('click', sendStaged);
  }
  if (pickedClear) pickedClear.addEventListener('click', clearStaged);

  // phone: stage then send; desktop: direct upload (current behavior)
  // Always stage selected files and show an explicit Upload button. This works
  // the same on phone and desktop and avoids "I selected but nothing happened".
  if (allFiles) allFiles.addEventListener('change', function () {
    if (allFiles.files.length) stageFiles(allFiles.files);
    allFiles.value = '';
  });
  gallery.addEventListener('change', function () {
    if (gallery.files.length) stageFiles(gallery.files);
    gallery.value = '';
  });
  if (docs) docs.addEventListener('change', function () {
    if (docs.files.length) stageFiles(docs.files);
    docs.value = '';
  });
  camera.addEventListener('change', function () {
    if (camera.files.length) stageFiles(camera.files);
    camera.value = '';
  });
  if (addMore) addMore.addEventListener('click', function (e) { e.preventDefault(); openAny(); });

  function nameClass(name) {
    var n = name || '';
    if (/whatsapp|IMG-\d{8}-WA/i.test(n)) return 'messaging';
    if (/screen[\s_-]?shot|screenshot/i.test(n)) return 'screenshot';
    if (/^(IMG|DSC|PXL|MVIMG|VID)[_-]/i.test(n)) return 'camera';
    return 'unknown';
  }
  function parseNameDate(name) {
    var m = String(name || '').match(/(20\d{2})[-_.]?(\d{2})[-_.]?(\d{2})[ T_-]*(\d{2})[-_.:]?(\d{2})(?:[-_.:]?(\d{2}))?/);
    if (!m) return null;
    return m[1] + '-' + m[2] + '-' + m[3] + 'T' + m[4] + ':' + m[5] + ':' + (m[6] || '00');
  }
  function offsetMinutes(value) {
    if (!value || typeof value !== 'string') return 480;
    var m = value.match(/^([+-])(\d{2}):?(\d{2})$/);
    if (!m) return 480;
    var minutes = parseInt(m[2], 10) * 60 + parseInt(m[3], 10);
    return m[1] === '-' ? -minutes : minutes;
  }
  function localFromDate(d) {
    if (!d || !(d instanceof Date) || isNaN(d.getTime())) return null;
    function p(n) { return String(n).padStart(2, '0'); }
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds());
  }
  function sha1Hex(buffer) {
    if (!window.crypto || !crypto.subtle) return Promise.resolve('');
    return crypto.subtle.digest('SHA-1', buffer).then(function (hash) {
      return Array.prototype.map.call(new Uint8Array(hash), function (b) { return b.toString(16).padStart(2, '0'); }).join('');
    }).catch(function () { return ''; });
  }
  function blobToArrayBuffer(blob) {
    return new Promise(function (resolve, reject) {
      var fr = new FileReader();
      fr.onload = function () { resolve(fr.result); };
      fr.onerror = reject;
      fr.readAsArrayBuffer(blob);
    });
  }
  function compress(file) {
    if (!window.createImageBitmap) return Promise.reject(new Error('no-bitmap'));
    return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bitmap) {
      var max = 2048;
      var scale = Math.min(1, max / Math.max(bitmap.width, bitmap.height));
      var w = Math.max(1, Math.round(bitmap.width * scale));
      var h = Math.max(1, Math.round(bitmap.height * scale));
      var canvas = document.createElement('canvas');
      canvas.width = w; canvas.height = h;
      var ctx = canvas.getContext('2d');
      ctx.drawImage(bitmap, 0, 0, w, h);
      if (bitmap.close) bitmap.close();
      return new Promise(function (resolve, reject) {
        canvas.toBlob(function (blob) {
          if (!blob) { reject(new Error('no-blob')); return; }
          resolve({ blob: blob, width: w, height: h });
        }, 'image/jpeg', 0.9);
      });
    });
  }
  function parseExif(file) {
    if (!window.exifr || !window.exifr.parse) return Promise.resolve({});
    return window.exifr.parse(file, { pick: ['DateTimeOriginal', 'OffsetTimeOriginal', 'Make', 'Model', 'Software', 'Orientation'] }).then(function (out) {
      return out || {};
    }).catch(function () { return {}; });
  }

  // ---- sticky progress header + per-file live cards ----
  var sticky = null;
  var shownPct = 0;
  var fileGrid = null;
  var uploadStartedAt = 0;
  var totalBytes = 0;
  var uploadedBytes = 0;
  var sentFiles = 0;
  var uploadTotalFiles = 0;
  var statsTimer = null;
  var uploadPhase = 'preparing';
  var uploadBatchCount = 0;
  var uploadCompleted = 0;
  var uploadLiveBytes = 0;

  function fmtBytes(value) {
    value = Math.max(0, Number(value) || 0);
    if (value >= 1024 * 1024) return (value / (1024 * 1024)).toFixed(value >= 10 * 1024 * 1024 ? 0 : 1) + ' MB';
    if (value >= 1024) return Math.round(value / 1024) + ' KB';
    return Math.round(value) + ' B';
  }
  function fmtDuration(seconds) {
    seconds = Math.max(0, Number(seconds) || 0);
    if (seconds < 60) return Math.max(1, Math.round(seconds)) + 's';
    var m = Math.floor(seconds / 60);
    var sec = Math.round(seconds % 60);
    return m + 'm ' + (sec < 10 ? '0' : '') + sec + 's';
  }
  function updateStickyStats() {
    var el = document.getElementById('pv-stats');
    if (!el || !uploadStartedAt) return;
    el.textContent = uploadStats(uploadLiveBytes, (Date.now() - uploadStartedAt) / 1000, uploadCompleted, uploadTotalFiles);
  }
  function startStatsTimer() {
    if (statsTimer) clearInterval(statsTimer);
    statsTimer = setInterval(updateStickyStats, 500);
  }
  function uploadStats(sent, elapsed, completed, totalFiles) {
    sent = Math.max(0, Number(sent) || 0);
    elapsed = Math.max(0.25, Number(elapsed) || 0.25);
    completed = Math.max(0, Math.min(Number(totalFiles) || uploadTotalFiles || 0, Number(completed) || 0));
    totalFiles = Math.max(0, Number(totalFiles) || uploadTotalFiles || 0);
    var speed = sent / elapsed;
    var eta = completed > 0 && totalFiles > completed ? elapsed * (totalFiles - completed) / completed : 0;
    var parts = [];
    if (totalFiles > 0) parts.push((Number.isInteger(completed) ? completed : completed.toFixed(1)) + ' / ' + totalFiles + ' files');
    parts.push(fmtDuration(elapsed) + ' elapsed');
    if (eta > 0) parts.push('~' + fmtDuration(eta) + ' left');
    if (speed > 0) parts.push(fmtBytes(speed) + '/s');
    return parts.join(' · ');
  }

  function ensureSticky() {
    sticky = document.getElementById('upload-sticky');
    if (!sticky) {
      sticky = document.createElement('div');
      sticky.id = 'upload-sticky';
      sticky.className = 'upload-progress-sticky';
      sticky.innerHTML =
        '<div class="row">' +
        '<span class="spinner"></span>' +
        '<div class="grow"><div class="title" id="pv-title">Uploading…</div>' +
        '<div class="sub" id="pv-sub">Preparing files · keep this page open</div></div>' +
        '<span class="caption num" id="pv-pct" style="font-size:18px;font-weight:600">0%</span>' +
        '<button class="icon-btn upload-min-btn" type="button" id="pv-min" aria-label="Minimise upload progress">−</button></div>' +
        '<div class="progress"><span id="pv-bar" style="width:0%"></span></div>' +
        '<div class="upload-stats" id="pv-stats">—</div>';
      var main = document.getElementById('main') || document.body;
      main.insertBefore(sticky, main.firstChild);
    }
    sticky.classList.remove('done');
    sticky.hidden = false;
    var minBtn = sticky.querySelector('#pv-min');
    if (minBtn && !minBtn.dataset.bound) {
      minBtn.dataset.bound = '1';
      minBtn.addEventListener('click', function () {
        var min = sticky.classList.toggle('is-min');
        minBtn.textContent = min ? '+' : '−';
        minBtn.setAttribute('aria-label', min ? 'Expand upload progress' : 'Minimise upload progress');
        var grid = document.getElementById('upload-file-grid');
        if (grid) grid.hidden = min;
      });
    }
    return sticky;
  }

  function iconHtml(name) { return '<svg class="icon" aria-hidden="true"><use href="/assets/icons/sprite.svg#i-' + name + '"></use></svg>'; }

  function setSticky(title, sub, pct, stats) {
    ensureSticky();
    var titleEl = document.getElementById('pv-title');
    var subEl = document.getElementById('pv-sub');
    var statsEl = document.getElementById('pv-stats');
    if (titleEl) titleEl.textContent = title;
    if (subEl) subEl.textContent = sub;
    if (statsEl) statsEl.textContent = stats || uploadStats(uploadLiveBytes, (Date.now() - uploadStartedAt) / 1000, uploadCompleted, uploadTotalFiles);
    tweenPct(pct);
  }


  var pctTimer = null;
  function tweenPct(target) {
    if (pctTimer) cancelAnimationFrame(pctTimer);
    var from = shownPct;
    var start = performance.now();
    function step(now) {
      var t = Math.min(1, (now - start) / 400);
      var eased = 1 - Math.pow(1 - t, 3);
      shownPct = from + (target - from) * eased;
      var el = document.getElementById('pv-pct');
      var bar = document.getElementById('pv-bar');
      if (el) el.textContent = Math.round(shownPct) + '%';
      if (bar) bar.style.width = Math.round(shownPct) + '%';
      if (t < 1) pctTimer = requestAnimationFrame(step);
    }
    pctTimer = requestAnimationFrame(step);
  }
  function finishSticky(ok, summary) {
    if (!sticky) return;
    sticky.classList.add('done');
    sticky.innerHTML =
      '<div class="row">' + iconHtml(ok ? 'circle-check' : 'triangle-alert') +
      '<div class="grow"><div class="title">' + (ok ? 'All done' : 'Finished with errors') + '</div>' +
      '<div class="sub">' + summary + '</div></div></div>';
    setTimeout(function () { if (sticky) { sticky.hidden = true; } }, 6000);
  }

  function ensureFileGrid() {
    fileGrid = document.getElementById('upload-file-grid');
    if (!fileGrid) {
      fileGrid = document.createElement('div');
      fileGrid.id = 'upload-file-grid';
      fileGrid.className = 'upload-file-grid';
      var stickyEl = document.getElementById('upload-sticky');
      if (stickyEl && stickyEl.parentNode) {
        stickyEl.parentNode.insertBefore(fileGrid, stickyEl.nextSibling);
      } else {
        (document.getElementById('main') || document.body).appendChild(fileGrid);
      }
    }
    return fileGrid;
  }

  function fileCard(file) {
    var card = document.createElement('div');
    card.className = 'upload-file-card uploading';
    card.innerHTML = '<span class="state uploading">\u2191</span>' +
      '<div class="ph"><svg class="icon" style="width:26px;height:26px" aria-hidden="true"><use href="/assets/icons/sprite.svg#i-image-plus"></use></svg></div>' +
      '<div class="name"></div>';
    card.querySelector('.name').textContent = file.name || 'photo';
    ensureFileGrid().appendChild(card);
    return card;
  }

  function markCard(card, state, imgSrc, label) {
    if (!card) return;
    var badge = card.querySelector('.state');
    if (badge) {
      badge.className = 'state ' + state;
      badge.textContent = state === 'done' ? '\u2713' : (state === 'error' ? '!' : '\u2191');
    }
    card.classList.remove('uploading');
    if (state === 'error') card.style.borderColor = 'var(--danger)';
    if (state === 'done' && imgSrc) {
      var ph = card.querySelector('.ph');
      if (ph) {
        var img = document.createElement('img');
        img.src = imgSrc;
        img.loading = 'lazy';
        ph.replaceWith(img);
      }
    }
    if (label) {
      var name = card.querySelector('.name');
      if (name) name.textContent = label;
    }
  }

  function handleFiles(fileList) {
    if (running) return;
    var mainEl = document.getElementById('main');
    var maxPhotos = Number(mainEl && mainEl.getAttribute('data-max-photos')) || 150;
    var currentPhotos = Number(mainEl && mainEl.getAttribute('data-current-photos')) || 0;
    var remaining = Math.max(0, maxPhotos - currentPhotos);
    var files = Array.prototype.slice.call(fileList);
    if (!files.length) return;
    if (remaining <= 0) {
      window.ILMU.toast('This semester already has ' + maxPhotos + ' files. Delete some before adding more.', { type: 'error' });
      return;
    }
    if (files.length > remaining) {
      window.ILMU.toast('You can add ' + remaining + ' more file' + (remaining === 1 ? '' : 's') + '. The extra selection was left out.', {});
      files = files.slice(0, remaining);
    }
    // Fast client feedback: allowlist + double-extension check (server still guards)
    if (window.ILMU_SMART) {
      var kept = [];
      files.forEach(function (f) {
        if (!ILMU_SMART.isAllowed(f.name)) {
          window.ILMU.toast(f.name + ' was blocked: this file type isn\u2019t allowed for safety.', { type: 'error' });
          return;
        }
        var blocked = ILMU_SMART.hasBlockedSegment(f.name);
        if (blocked) {
          window.ILMU.toast(f.name + ' was blocked: ' + blocked + ' files aren\u2019t allowed for safety.', { type: 'error' });
          return;
        }
        kept.push(f);
      });
      files = kept;
    }
    if (!files.length) return;
    running = true;
    document.body.classList.add('is-uploading');
    uploadStartedAt = Date.now();
    totalBytes = files.reduce(function (sum, f) { return sum + (Number(f.size) || 0); }, 0);
    uploadedBytes = 0;
    sentFiles = 0;
    uploadTotalFiles = files.length;
    uploadPhase = 'preparing';
    uploadCompleted = 0;
    uploadLiveBytes = 0;
    startStatsTimer();
    window.addEventListener('beforeunload', function (e) {
      if (!running) return;
      e.preventDefault();
      e.returnValue = '';
    });
    var total = files.length, done = 0;
    ensureSticky();
    setSticky('Uploading files\u2026', 'Preparing ' + total + ' file' + (total === 1 ? '' : 's') + ' · keep this page open', 0);
    setRail(0, true);
    ensureFileGrid();
    progressCard.hidden = false;
    resultsCard.hidden = false;
    uploadError.hidden = true;
    errorList.innerHTML = '';
    var dz = document.getElementById('dropzone');
    if (dz) dz.classList.add('uploading');
    progressBar.style.width = '0%';
    progressText.textContent = '0 / ' + total;
    var queue = files.map(function (f, idx) { return { file: f, idx: idx }; });
    var batch = [];
    var acceptedTotal = 0;
    var duplicateTotal = 0;
    var acceptedItems = [];
    var counts = null;

    function next() {
      if (!queue.length) {
        maybeFinish();
        return;
      }
      var prepPct = total > 0 ? (sentFiles / total) * 100 : 0;
      setSticky('Preparing files\u2026', done + ' of ' + total + ' ready', prepPct,
        uploadStats(uploadedBytes, (Date.now() - uploadStartedAt) / 1000, sentFiles, total));
      setRail(prepPct, true);
      var item = queue.shift();
      var file = item.file;
      parseExif(file).then(function (exif) {
        return Promise.all([
          blobToArrayBuffer(file).then(sha1Hex),
          compress(file).catch(function () { return null; })
        ]).then(function (r) {
          var sha1 = r[0];
          var compressed = r[1];
          var dateOriginal = exif.DateTimeOriginal instanceof Date ? exif.DateTimeOriginal : (exif.DateTimeOriginal ? new Date(exif.DateTimeOriginal) : null);
          var exifLocal = localFromDate(dateOriginal);
          var offset = offsetMinutes(exif.OffsetTimeOriginal);
          var folder = file.webkitRelativePath ? file.webkitRelativePath.split('/').slice(0, -1).join('/') : '';
          var meta = {
            client_index: item.idx,
            path: compressed ? 'a' : 'b',
            sha1: sha1 || '',
            folder: folder,
            exif_local: exifLocal || '',
            name_local: parseNameDate(file.name) || '',
            offset_min: offset,
            make: exif.Make || '',
            model: exif.Model || '',
            software: exif.Software || '',
            name_class: nameClass(file.name),
            last_modified: file.lastModified || 0,
            orig_bytes: file.size || 0,
            mime: file.type || ''
          };
          var blob = compressed ? new File([compressed.blob], 'photo.jpg', { type: 'image/jpeg' }) : file;
          // keep the ORIGINAL filename through compression — classification needs it
          meta.orig_name = file.name || '';
          item.meta = meta;
          item.blob = blob;
          item.preview = compressed ? URL.createObjectURL(compressed.blob) : URL.createObjectURL(file);
          item.status = compressed ? 'compressed' : 'original';
          item.card = fileCard(file);
          var continueUpload = function (ocrText) {
            if (ocrText) meta.ocr_text = ocrText;
            batch.push(item);
            done++;
            progressBar.style.width = Math.round((done / total) * 100) + '%';
            progressText.textContent = done + ' / ' + total;
            if (batch.length >= 8 || queue.length === 0) {
              var sending = batch.splice(0, batch.length);
              sendBatch(sending).then(next).catch(function (err) {
                showError(err && err.message ? err.message : 'Upload failed. Check your connection and try again.');
                if (err && err.status === 401) {
                  setSticky('Session ended', 'Your session expired during upload. Redirecting\u2026', 100);
                  setTimeout(function () { window.location.href = '/?expired=1'; }, 1500);
                  return;
                }
                sending.forEach(function (it) {
                  if (it.card) markCard(it.card, 'error', null, 'failed — tap retry');
                  if (it.preview) URL.revokeObjectURL(it.preview);
                });
                done += sending.length;
                progressBar.style.width = Math.round((done / total) * 100) + '%';
                progressText.textContent = done + ' / ' + total;
                next();
              });
            } else {
              next();
            }
          };
          if (isImageFile(file)) {
            setSticky('Reading text\u2026', file.name + ' \u00b7 OCR up to 8s', prepPct, uploadStats(uploadedBytes, (Date.now() - uploadStartedAt) / 1000, sentFiles, total));
            ocrImage(file).then(continueUpload);
          } else {
            continueUpload('');
          }
        });
      }).catch(function () {
        done++;
        progressBar.style.width = Math.round((done / total) * 100) + '%';
        progressText.textContent = done + ' / ' + total;
        next();
      });
    }

    // The server's file guard checks the extension against the real bytes, so
    // documents must NOT be renamed to .jpg. Compressed images are JPEG.
    function uploadFileName(it, i) {
      if (it.status === 'compressed') return 'photo-' + i + '.jpg';
      var orig = (it.meta && it.meta.orig_name) || '';
      var ext = orig.indexOf('.') >= 0 ? orig.split('.').pop().toLowerCase().replace(/[^a-z0-9]/g, '') : '';
      var mime = (it.blob && it.blob.type) || (it.meta && it.meta.mime) || '';
      if (!ext) {
        if (mime === 'image/jpeg') ext = 'jpg';
        else if (mime === 'image/png') ext = 'png';
        else if (mime === 'image/webp') ext = 'webp';
        else if (mime === 'image/heic' || mime === 'image/heif') ext = 'heic';
        else if (mime.indexOf('pdf') >= 0) ext = 'pdf';
        else if (mime.indexOf('wordprocessing') >= 0) ext = 'docx';
        else if (mime.indexOf('presentation') >= 0) ext = 'pptx';
        else if (mime.indexOf('spreadsheet') >= 0) ext = 'xlsx';
        else if (mime.indexOf('zip') >= 0) ext = 'zip';
        else if (mime.indexOf('video/mp4') >= 0) ext = 'mp4';
        else if (mime.indexOf('video/webm') >= 0) ext = 'webm';
        else if (mime.indexOf('video/quicktime') >= 0) ext = 'mov';
        else if (mime.indexOf('text/') === 0) ext = 'txt';
        else ext = 'jpg';
      }
      return 'file-' + i + '.' + ext;
    }

    function sendBatch(items, neutral) {
      if (!items.length) return Promise.resolve();
      var fd = new FormData();
      fd.append('_csrf', csrf);
      var metas = [];
      items.forEach(function (it, i) {
        var name = neutral
          ? ('upload-' + i + (it.status === 'compressed' ? '.jpg' : '.bin'))
          : uploadFileName(it, i);
        fd.append('photos[]', it.blob, name);
        metas.push(it.meta);
      });
      fd.append('meta', JSON.stringify(metas));
      return new Promise(function (resolve, reject) {
        var xhr = new XMLHttpRequest();
        xhr.open('POST', '/api/photos');
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-CSRF-Token', csrf);
        // Real network progress, so the bar does not sit at 100% while bytes
        // are still uploading on a slow phone connection.
        xhr.upload.onprogress = function (e) {
          if (!e.lengthComputable) return;
          var sent = uploadedBytes + Math.max(0, Number(e.loaded) || 0);
          uploadLiveBytes = sent;
          var elapsed = (Date.now() - uploadStartedAt) / 1000;
          var inBatch = items.length * (e.loaded / Math.max(1, e.total));
          var completed = Math.min(total, sentFiles + inBatch);
          var pct = total > 0 ? (completed / total) * 100 : 0;
          uploadCompleted = completed;
          setSticky('Uploading files\u2026',
            'Sending ' + items.length + ' file' + (items.length === 1 ? '' : 's'),
            pct, uploadStats(sent, elapsed, completed, total));
          setRail(pct, true);
          if (progressText) progressText.textContent = sentFiles + ' / ' + total + ' · ' + Math.round(pct) + '%';
          if (progressBar) progressBar.style.width = Math.max(0, Math.min(100, pct)) + '%';
        };
        xhr.onload = function () {
          if (xhr.status === 403 && !neutral) {
            // Some hosts block document filenames at the WAF before PHP sees
            // them. Retry once with neutral multipart names; the real name
            // stays in meta for classification.
            sendBatch(items, true).then(resolve).catch(reject);
            return;
          }
          var json = null;
          try { json = JSON.parse(xhr.responseText); } catch (e) {}
          if (xhr.status < 200 || xhr.status >= 300 || !json) {
            reject(new Error(xhr.status === 403
              ? 'Hosting security blocked this upload (403). Try a simple filename or upload it as a ZIP.'
              : (json && json.error ? json.error.message_key : 'Upload failed.')));
            return;
          }
          if (json.counts) counts = json.counts;
          duplicateTotal += json.duplicates || 0;
          // per-file card updates from the server response. Match by the
          // original upload index, not array position: blocked files are left
          // out of the uploaded list, which would otherwise shift every card.
          var byIndex = {};
          (json.uploaded || []).forEach(function (p) {
            if (p && typeof p.index === 'number') byIndex[p.index] = p;
          });
          var errorByIndex = {};
          (json.errors || []).forEach(function (e) {
            if (e && typeof e.index === 'number') errorByIndex[e.index] = e;
          });
          items.forEach(function (it, i) {
            var resp = byIndex[it.idx] || null;
            var fileErr = errorByIndex[it.idx] || null;
            if (!it.card) return;
            if (!resp && fileErr) {
              markCard(it.card, 'error', null, (fileErr.message || 'blocked').slice(0, 60));
              return;
            }
            if (resp && resp.status === 'duplicate') {
              markCard(it.card, 'done', resp.thumb, 'duplicate skipped');
            } else if (resp) {
              var label = resp.subject_name || (resp.bucket === 'personal' ? 'Personal' : (resp.bucket === 'documents' ? 'Documents' : 'Needs review'));
              var bits = [];
              if (resp.week_label) bits.push(resp.week_label);
              if (resp.kind_label) bits.push(resp.kind_label);
              markCard(it.card, 'done', resp.thumb, label + (bits.length ? ' · ' + bits.join(' · ') : ''));
            } else {
              var errMsg = ((json.errors || []).map(function (e) { return e.message; }).join('; ') || 'failed');
              markCard(it.card, 'error', null, errMsg.slice(0, 40));
            }
          });
          (json.uploaded || []).forEach(function (p) {
            if (p.status === 'duplicate') return;
            acceptedTotal++;
            acceptedItems.push(p);
            var div = document.createElement('div');
            div.className = 'u';
            if (p.bucket === 'review') div.classList.add('unsorted');
            var img = document.createElement('img');
            img.src = p.thumb + '?v=' + Date.now();
            img.alt = '';
            img.loading = 'lazy';
            var label = document.createElement('span');
            label.className = 'st';
            var isDoc = (p.source_kind === 'document');
            if (isDoc) label.classList.add('doc-label');
            var tags = [];
            if (p.week_label) tags.push(p.week_label);
            if (p.kind_label) tags.push(p.kind_label);
            label.textContent = (p.subject_name || (p.bucket === 'personal' ? 'Personal' : (p.bucket === 'documents' ? 'Documents' : 'Needs review'))) + (tags.length ? ' · ' + tags.join(' · ') : '');
            div.title = (p.name || 'File') + (p.category ? ' · ' + p.category : '') + (p.date ? ' · ' + p.date : '');
            // "Sorted by:" reason from the smart layer
            if (p.sort_method) {
              var why = document.createElement('span');
              why.className = 'why';
              why.textContent = p.sort_method;
              div.appendChild(why);
            }
            div.appendChild(img); div.appendChild(label);
            // one-tap: unclassified photos jump straight into the review board
            if (p.bucket === 'review') {
              div.title = 'Tap to choose a folder for this file';
              div.style.cursor = 'pointer';
              div.addEventListener('click', function () { window.location.href = '/review'; });
            }
            resultsGrid.appendChild(div);
          });
          (json.errors || []).forEach(function (er) {
            var li = document.createElement('li');
            li.textContent = er.message || er.code;
            errorList.appendChild(li);
          });
          updateSummary();
          uploadedBytes += items.reduce(function (sum, it) { return sum + (Number(it.blob && it.blob.size) || Number(it.file && it.file.size) || 0); }, 0);
          sentFiles = Math.min(total, sentFiles + items.length);
          uploadCompleted = sentFiles;
          uploadLiveBytes = uploadedBytes;
          uploadPhase = 'preparing';
          updateStickyStats();
          items.forEach(function (it) { if (it.preview) URL.revokeObjectURL(it.preview); });
          resolve();
        };
        xhr.onerror = function () { reject(new Error('Network error. We will keep trying.')); };
        uploadPhase = 'uploading';
        uploadBatchCount = items.length;
        setSticky('Uploading files…', 'Sending ' + items.length + ' file' + (items.length === 1 ? '' : 's'),
          total > 0 ? (sentFiles / total) * 100 : 0,
          uploadStats(uploadLiveBytes, (Date.now() - uploadStartedAt) / 1000, uploadCompleted, total));
        xhr.send(fd);
      });
    }

    function updateSummary() {
      if (counts) {
        resultsSub.textContent = counts.total + ' files · ' + counts.review + ' need review';
      }
      if (duplicateTotal > 0) {
        duplicateBadge.hidden = false;
        duplicateBadge.textContent = duplicateTotal + ' duplicates skipped';
      }
    }

    var autoAiRunning = false;
    function autoClassify() {
      if (autoAiRunning) return;
      var ids = acceptedItems.filter(function (p) {
        return p && (p.bucket === 'review' || (p.bucket === 'documents' && p.category === 'pdf' && !p.text_chars)) && p.id;
      }).map(function (p) { return p.id; });
      if (!ids.length) return;
      var mainEl = document.getElementById('main');
      if (!mainEl || mainEl.getAttribute('data-ai-enabled') !== '1') return;
      autoAiRunning = true;
      var doneCount = 0;
      if (hint) { hint.hidden = true; hint.textContent = ''; }
      if (window.ILMU && window.ILMU.bgTask) {
        window.ILMU.bgTask.start('Rakota is checking ' + ids.length + ' unclear file' + (ids.length === 1 ? '' : 's') + '…');
      }
      var guard = setTimeout(function () {
        autoAiRunning = false;
        if (hint) { hint.hidden = true; hint.textContent = ''; }
        if (window.ILMU && window.ILMU.bgTask) window.ILMU.bgTask.done();
      }, 60000);
      var run = function () {
        fetch('/api/jobs/run', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify({ _csrf: csrf, ids: ids, limit: 3 }),
          credentials: 'same-origin'
        }).then(function (r) { return r.json(); }).then(function (res) {
          doneCount += Number(res && res.done) || 0;
          if (!res || res.status === 'off' || res.status === 'budget' || res.ran === 0 || res.queued === 0) {
            autoAiRunning = false;
            clearTimeout(guard);
            if (hint) { hint.hidden = true; hint.textContent = ''; }
            if (window.ILMU && window.ILMU.bgTask) window.ILMU.bgTask.done();
            if (doneCount > 0 && window.ILMU) {
              window.ILMU.toast('✓ AI sorted ' + doneCount + ' unclear file' + (doneCount === 1 ? '' : 's') + '.', {});
              // Refresh the upload result labels/counts when the user is not
              // already preparing another batch.
              if (!running && staged.length === 0) {
                try { sessionStorage.setItem('ilmu_auto_classified', String(doneCount)); } catch (e) {}
                setTimeout(function () { location.reload(); }, 1300);
              }
            }
            return;
          }
          if (window.ILMU && window.ILMU.bgTask) {
            window.ILMU.bgTask.update('Rakota is checking unclear files… ' + (res.queued || 0) + ' left');
          }
          setTimeout(run, 450);
        }).catch(function () {
          autoAiRunning = false;
          clearTimeout(guard);
          if (hint) { hint.hidden = true; hint.textContent = ''; }
          if (window.ILMU && window.ILMU.bgTask) window.ILMU.bgTask.done();
        });
      };
      setTimeout(run, 700);
    }

    function finish() {
      running = false;
      if (window.ILMU && window.ILMU.spaClear) window.ILMU.spaClear();
      if (statsTimer) { clearInterval(statsTimer); statsTimer = null; }
      document.body.classList.remove('is-uploading');
      progressBar.style.width = '100%';
      progressText.textContent = done + ' / ' + total;
      resultsTitle.textContent = acceptedTotal > 0 ? 'All files are in.' : 'No new files were added.';
      if (duplicateTotal > 0) {
        duplicateBadge.hidden = false;
        duplicateBadge.textContent = duplicateTotal + ' duplicates skipped';
      }
      if (acceptedTotal === 0 && duplicateTotal === 0) {
        resultsTitle.textContent = 'No new files were added.';
      }
      var dz = document.getElementById('dropzone');
      if (dz) dz.classList.remove('uploading');
      var ok = acceptedTotal > 0 || duplicateTotal > 0;
      setRail(100, true, ok);
      setTimeout(function () { setRail(0, false); }, 2600);
      var elapsedSecs = uploadStartedAt ? Math.max(0.25, (Date.now() - uploadStartedAt) / 1000) : 0;
      var elapsedText = elapsedSecs ? fmtDuration(elapsedSecs) : '';
      var bytesText = uploadedBytes > 0 ? fmtBytes(uploadedBytes) : '';
      var speedText = uploadedBytes > 0 && elapsedSecs > 0 ? fmtBytes(uploadedBytes / elapsedSecs) + '/s' : '';
      finishSticky(ok, acceptedTotal + ' added' + (duplicateTotal ? ' · ' + duplicateTotal + ' duplicates skipped' : '') + (counts && counts.review ? ' · ' + counts.review + ' need review' : '') + (bytesText ? ' · ' + bytesText : '') + (elapsedText ? ' in ' + elapsedText : '') + (speedText ? ' · ' + speedText : ''));
      // completion notification (survives backgrounding via toast + title flash)
      window.ILMU.toast(ok ? ('\u2713 Upload complete — ' + acceptedTotal + ' file' + (acceptedTotal === 1 ? '' : 's') + ' sorted.') : 'No new files were added.', {});
      flashTitle(ok ? '\u2713 Upload complete' : 'Upload finished');
      autoClassify();
    }

    // Title flash so a backgrounded tab visibly signals completion
    var flashTimer = null;
    function flashTitle(msg) {
      var orig = document.title;
      var on = true;
      if (flashTimer) clearInterval(flashTimer);
      flashTimer = setInterval(function () {
        document.title = on ? msg : orig;
        on = !on;
      }, 900);
      // restore after ~9s or on focus
      setTimeout(function () { if (flashTimer) { clearInterval(flashTimer); document.title = orig; } }, 9000);
      window.addEventListener('focus', function once() {
        if (flashTimer) clearInterval(flashTimer);
        document.title = orig;
        window.removeEventListener('focus', once);
      });
    }

    function showError(msg) {
      uploadError.hidden = false;
      uploadError.textContent = msg;
      window.ILMU.toast(msg, { type: 'error' });
    }

    var finished = false;
    function maybeFinish() {
      if (!finished && done >= total) { finished = true; finish(); }
    }

    next();
  }
})();
