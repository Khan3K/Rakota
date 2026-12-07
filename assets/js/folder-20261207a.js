(function () {
  'use strict';
  var dialog = null;
  var gallery = [];
  var index = 0;
  var currentPhotoId = null;
  var showSeq = 0;
  var pdfDoc = null;
  var pdfPage = 1;
  var pdfPhotoId = null;
  var pdfLoading = false;
  function qs(s, r) { return (r || document).querySelector(s); }
  function qsa(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }

  function buildGallery() {
    gallery = [];
    qsa('.photo-tile:not(.week-hidden)').forEach(function (btn) {
      try { gallery.push(JSON.parse(btn.getAttribute('data-photo'))); } catch (e) {}
    });
    index = 0;
  }
  qsa('.photo-tile').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = Number(btn.getAttribute('data-photo-id'));
      var pos = -1;
      gallery.some(function (p, i) { if (Number(p.id) === id) { pos = i; return true; } return false; });
      show(pos >= 0 ? pos : 0);
    });
  });
  buildGallery();

  var weekFilter = qs('#week-filter');
  var typeFilter = qs('#type-filter');
  var filterTiles = qsa('.photo-tile[data-week]');
  var activeWeek = 'all';
  var activeType = 'all';
  function applyFilters() {
    var shown = 0;
    filterTiles.forEach(function (tile) {
      var week = tile.getAttribute('data-week') || '';
      var type = tile.getAttribute('data-category') || 'other';
      var weekOk = activeWeek === 'all' || (activeWeek === 'none' ? week === '' : week === activeWeek);
      var typeOk = activeType === 'all' || type === activeType;
      var visible = weekOk && typeOk;
      tile.classList.toggle('week-hidden', !visible);
      if (visible) shown++;
    });
    var count = qs('#week-filter-count');
    if (count) count.textContent = shown + ' shown';
    qsa('.asset-group').forEach(function (group) {
      group.hidden = group.querySelectorAll('.photo-tile:not(.week-hidden)').length === 0;
    });
    buildGallery();
  }
  if (weekFilter) {
    qsa('[data-week-filter]', weekFilter).forEach(function (btn) {
      btn.addEventListener('click', function () {
        activeWeek = btn.getAttribute('data-week-filter') || 'all';
        qsa('[data-week-filter]', weekFilter).forEach(function (b) {
          b.classList.toggle('active', b === btn);
          b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
        });
        applyFilters();
      });
    });
  }
  if (typeFilter) {
    qsa('[data-type-filter]', typeFilter).forEach(function (btn) {
      btn.addEventListener('click', function () {
        activeType = btn.getAttribute('data-type-filter') || 'all';
        qsa('[data-type-filter]', typeFilter).forEach(function (b) {
          b.classList.toggle('active', b === btn);
          b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
        });
        applyFilters();
      });
    });
  }
  qsa('[data-week-pack]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      activeWeek = btn.getAttribute('data-week-pack') || 'all';
      qsa('[data-week-filter]').forEach(function (b) {
        b.classList.toggle('active', (b.getAttribute('data-week-filter') || 'all') === activeWeek);
      });
      applyFilters();
      var section = document.querySelector('.photo-grid');
      if (section && section.scrollIntoView) section.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });

  var colorChoice = qs('#folder-color-choice');
  if (colorChoice) {
    qsa('[data-color]', colorChoice).forEach(function (dot) {
      dot.addEventListener('click', function () {
        var color = Number(dot.getAttribute('data-color'));
        var data = new URLSearchParams();
        data.set('_csrf', window.ILMU.csrf);
        data.set('subject_id', colorChoice.getAttribute('data-subject-id'));
        data.set('color_idx', String(color));
        fetch('/api/subject/color', { method: 'POST', credentials: 'same-origin', body: data })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            if (!j.ok) throw new Error('save failed');
            qsa('[data-color]', colorChoice).forEach(function (d) { d.classList.toggle('active', d === dot); });
            if (window.ILMU.toast) window.ILMU.toast('Folder colour saved.', {});
          })
          .catch(function () { if (window.ILMU.toast) window.ILMU.toast('Could not save the colour.', { type: 'error' }); });
      });
    });
  }

  function target(key) {
    if (key === 'personal') return { bucket: 'personal', subject_id: null };
    if (key === 'documents') return { bucket: 'documents', subject_id: null };
    if (key === 'review') return { bucket: 'review', subject_id: null };
    if (key.indexOf('subject-') === 0) return { bucket: 'subject', subject_id: Number(key.slice(8)) };
    return null;
  }

  function show(i) {
    if (!gallery.length) return;
    var next = (i + gallery.length) % gallery.length;
    var dir = next === index ? 0 : (next > index ? 1 : -1);
    index = next;
    var p = gallery[index];
    if (!dialog) dialog = window.ILMU.dialog('photo-view');
    var viewImg = qs('#photo-view-img');
    var viewVideo = qs('#photo-view-video');
    var viewPdf = qs('#photo-view-pdf');
    var docWrap = qs('#photo-view-doc');
    var docTextEl = qs('#photo-view-doc-text');
    var category = p.category || 'photo';
    var isVideo = category === 'video';
    var isPdf = category === 'pdf';
    var isImage = category === 'photo' || category === 'screenshot' || category === 'chat';
    currentPhotoId = p.id;
    if (viewVideo) {
      if (isVideo) {
        viewVideo.hidden = false;
        viewVideo.src = p.full;
      } else {
        viewVideo.pause();
        viewVideo.hidden = true;
        viewVideo.removeAttribute('src');
      }
    }
    if (viewPdf) {
      viewPdf.hidden = !isPdf;
      if (isPdf) loadPdf(p); else { pdfDoc = null; pdfPhotoId = null; }
    }
    if (docWrap) {
      docWrap.hidden = true;
      if (docTextEl) docTextEl.textContent = '';
    }
    if (viewImg) {
      viewImg.style.display = isImage ? '' : 'none';
      if (isImage) {
        var mySeq = ++showSeq;
        var thumb = '/photo/' + p.id + '/thumb';
        var view = '/photo/' + p.id + '/view';
        var stillCurrent = function () { return mySeq === showSeq && currentPhotoId === p.id; };
        var settle = function () {
          if (!stillCurrent()) return;
          viewImg.style.transition = 'none';
          viewImg.style.transform = 'translateX(' + (dir * 12) + 'px)';
          requestAnimationFrame(function () {
            viewImg.style.transition = 'transform .14s ease, opacity .14s ease';
            viewImg.style.transform = 'translateX(0)';
            viewImg.style.opacity = '1';
          });
        };
        var loadView = function () {
          var pre = new Image();
          pre.onload = function () { if (stillCurrent()) viewImg.src = view; };
          pre.src = view;
        };
        if (dir !== 0) {
          // Keep the previous frame visible while the next thumb loads, so the
          // viewer never flashes an empty box between photos.
          viewImg.style.transition = 'transform .1s ease, opacity .1s ease';
          viewImg.style.transform = 'translateX(' + (dir * -10) + 'px)';
          viewImg.style.opacity = '0.6';
          var preThumb = new Image();
          preThumb.onload = function () {
            if (!stillCurrent()) return;
            viewImg.src = thumb;
            settle();
            loadView();
          };
          preThumb.onerror = function () {
            if (!stillCurrent()) return;
            viewImg.src = thumb;
            settle();
          };
          preThumb.src = thumb;
        } else {
          viewImg.src = thumb;
          viewImg.style.transform = 'translateX(0)';
          viewImg.style.opacity = '1';
          loadView();
        }
        viewImg.alt = p.subject || 'Photo';
      }
    }
    if (!isImage && !isVideo && !isPdf) {
      loadDocPreview(p);
    }
    // Preload neighbours so the next swipe is instant.
    [index - 1, index + 1].forEach(function (n) {
      var q = gallery[(n + gallery.length) % gallery.length];
      if (q && q.id) {
        var pre = new Image(); pre.src = '/photo/' + q.id + '/thumb';
        if (q.category === 'photo' || q.category === 'screenshot' || q.category === 'chat') { var preView = new Image(); preView.src = '/photo/' + q.id + '/view'; }
      }
    });
    qs('#photo-view-subject').textContent = p.subject || '';
    qs('#photo-view-taken').textContent = p.taken || '';
    var nameEl = qs('#photo-view-name');
    if (nameEl) nameEl.textContent = p.name || '—';
    var weekEl = qs('#photo-view-week');
    if (weekEl) weekEl.textContent = (p.week ? 'Week ' + String(p.week).padStart(2, '0') : '—') + (p.week_source ? ' · ' + p.week_source.replace(/_/g, ' ') : '');
    var catEl = qs('#photo-view-category');
    if (catEl) catEl.textContent = p.category || '—';
    var srcEl = qs('#photo-view-source');
    if (srcEl) srcEl.textContent = p.source || '—';
    var alsoWrap = qs('#photo-view-also-wrap');
    var alsoEl = qs('#photo-view-also');
    if (alsoWrap && alsoEl) {
      alsoEl.textContent = (p.also && p.also.length) ? p.also.join(', ') : '';
      alsoWrap.hidden = !(p.also && p.also.length);
    }
    var readWrap = qs('#photo-view-read-wrap');
    var readEl = qs('#photo-view-read');
    if (readWrap && readEl) {
      var bits = [];
      if (p.text_chars) bits.push(Number(p.text_chars).toLocaleString() + ' characters read');
      if (p.date_source) bits.push('date from ' + String(p.date_source).replace(/_/g, ' '));
      readEl.textContent = bits.join(' · ');
      readWrap.hidden = bits.length === 0;
    }
    qs('#photo-counter').textContent = (index + 1) + ' of ' + gallery.length;
    var ul = qs('#photo-view-reasons');
    ul.innerHTML = '';
    (p.reasons || []).forEach(function (r) { var li = document.createElement('li'); li.textContent = r; ul.appendChild(li); });
    var ev = p.evidence || '';
    qs('#photo-view-evidence-wrap').hidden = ev === '';
    qs('#photo-view-evidence').textContent = ev;
    var titleEl = qs('#photo-view-title');
    if (titleEl) {
      titleEl.textContent = isVideo ? 'Video' : (isPdf ? 'PDF' : (isImage ? 'Photo' : (category === 'zip' ? 'ZIP file' : 'Document')));
    }
    var openFull = qs('#photo-open-full');
    if (openFull) {
      openFull.href = p.full;
      openFull.textContent = isImage ? 'Open full size' : 'Open file';
    }
    qs('#photo-move').value = '';
    if (dialog && dialog.el && !dialog.el.classList.contains('open')) dialog.open();
  }

  function pdfStatus(text) {
    var el = qs('#photo-view-pdf-status');
    if (!el) return;
    el.textContent = text || '';
    el.hidden = !text;
  }

  function renderPdfPage() {
    if (!pdfDoc) return;
    var seq = showSeq;
    pdfDoc.getPage(pdfPage).then(function (page) {
      if (seq !== showSeq || !pdfDoc) return;
      var canvas = qs('#photo-view-pdf-canvas');
      if (!canvas) return;
      var host = canvas.parentNode;
      var maxW = Math.max(280, Math.min(host.clientWidth || 640, 980));
      var base = page.getViewport({ scale: 1 });
      var scale = maxW / base.width;
      var ratio = Math.min(1.6, window.devicePixelRatio || 1);
      var viewport = page.getViewport({ scale: scale * ratio });
      canvas.width = Math.round(viewport.width);
      canvas.height = Math.round(viewport.height);
      canvas.style.width = '100%';
      canvas.style.height = 'auto';
      var ctx = canvas.getContext('2d');
      page.render({ canvasContext: ctx, viewport: viewport }).promise.then(function () {
        var count = qs('#photo-view-pdf-count');
        if (count) count.textContent = pdfPage + ' / ' + pdfDoc.numPages;
        pdfStatus('');
      });
    }).catch(function () { pdfStatus('This page could not be drawn. Use Open file instead.'); });
  }

  var pdfLibPromise = null;
  function ensurePdfLib() {
    if (window.pdfjsLib) return Promise.resolve();
    if (pdfLibPromise) return pdfLibPromise;
    pdfLibPromise = new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = '/assets/vendor/pdfjs/pdf.min.js';
      s.async = true;
      s.onload = function () { resolve(); };
      s.onerror = function () { pdfLibPromise = null; reject(new Error('pdfjs')); };
      document.head.appendChild(s);
    });
    return pdfLibPromise;
  }

  function loadPdf(p) {
    var canvas = qs('#photo-view-pdf-canvas');
    var count = qs('#photo-view-pdf-count');
    var sameDoc = pdfDoc !== null && pdfPhotoId === p.id;
    pdfPage = 1;
    if (!window.pdfjsLib) {
      pdfStatus('Loading the PDF reader…');
      ensurePdfLib().then(function () { loadPdf(p); }).catch(function () {
        pdfStatus('The PDF reader could not load. Use Open file instead.');
      });
      return;
    }
    if (!window.pdfjsLib.GlobalWorkerOptions.workerSrc) {
      window.pdfjsLib.GlobalWorkerOptions.workerSrc = '/assets/vendor/pdfjs/pdf.worker.min.js';
    }
    if (sameDoc) { renderPdfPage(); return; }
    pdfPhotoId = p.id;
    pdfLoading = true;
    pdfStatus('Loading PDF…');
    if (canvas) { canvas.width = 10; canvas.height = 10; }
    if (count) count.textContent = '1 / …';
    fetch(p.full, { credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.arrayBuffer(); })
      .then(function (data) { return window.pdfjsLib.getDocument({ data: data }).promise; })
      .then(function (doc) {
        if (currentPhotoId !== p.id) return;
        pdfDoc = doc;
        pdfLoading = false;
        renderPdfPage();
      })
      .catch(function () {
        pdfLoading = false;
        pdfStatus('This PDF could not be previewed here. Use Open file to read it.');
      });
  }

  function loadDocPreview(p) {
    var wrap = qs('#photo-view-doc');
    var out = qs('#photo-view-doc-text');
    if (!wrap || !out) return;
    var id = p.id;
    wrap.hidden = false;
    if (p.preview) {
      out.textContent = p.preview;
      return;
    }
    out.textContent = 'Reading the first pages…';
    fetch('/photo/' + id + '/preview', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (currentPhotoId !== id) return;
        out.textContent = (j && j.text) ? j.text : 'No text preview is available for this file. Use Open file to view it.';
      })
      .catch(function () {
        if (currentPhotoId === id) out.textContent = 'Preview is unavailable right now. Use Open file to view it.';
      });
  }

  qsa('[data-pdf-prev]').forEach(function (b) { b.addEventListener('click', function () { if (pdfDoc && pdfPage > 1) { pdfPage--; renderPdfPage(); } }); });
  qsa('[data-pdf-next]').forEach(function (b) { b.addEventListener('click', function () { if (pdfDoc && pdfPage < pdfDoc.numPages) { pdfPage++; renderPdfPage(); } }); });
  qsa('[data-photo-prev]').forEach(function (b) { b.addEventListener('click', function () { show(index - 1); }); });
  qsa('[data-photo-next]').forEach(function (b) { b.addEventListener('click', function () { show(index + 1); }); });

  var deleteBtn = qs('#photo-delete-btn');
  if (deleteBtn) {
    deleteBtn.addEventListener('click', function () {
      if (!gallery.length) return;
      var p = gallery[index];
      if (!p || !p.id) return;
      if (!window.confirm('Move this file to the Recycle Bin?')) return;
      deleteBtn.disabled = true;
      window.ILMU.post('/api/photos/delete', { ids: [p.id] }).then(function (res) {
        window.ILMU.toast(res && res.deleted ? 'Moved to Recycle Bin.' : 'File was already gone.', {});
        var tile = qs('.photo-tile[data-photo-id="' + p.id + '"]');
        if (tile) tile.remove();
        if (dialog && dialog.el) dialog.close();
        applyFilters();
        setTimeout(function () { location.reload(); }, 650);
      }).catch(function () {
        deleteBtn.disabled = false;
        window.ILMU.toast('Could not delete this file.', { type: 'error' });
      });
    });
  }

  var moveBtn = qs('#photo-move-btn');
  if (moveBtn) {
    moveBtn.addEventListener('click', function () {
      if (!gallery.length) return;
      var t = target(qs('#photo-move').value);
      if (!t) return;
      window.ILMU.post('/api/photos/move', { ids: [gallery[index].id], bucket: t.bucket, subject_id: t.subject_id }).then(function () {
        window.ILMU.toast('Photo moved.');
        setTimeout(function () { location.reload(); }, 400);
      }).catch(function () { window.ILMU.toast('Could not move this photo.', { type: 'error' }); });
    });
  }

  var restoreBtn = qs('#photo-restore-btn');
  if (restoreBtn) {
    restoreBtn.addEventListener('click', function () {
      if (!gallery.length) return;
      var p = gallery[index];
      if (!p || !p.id) return;
      restoreBtn.disabled = true;
      window.ILMU.post('/api/trash/restore', { ids: [p.id] }).then(function () {
        window.ILMU.toast('Restored.');
        setTimeout(function () { location.reload(); }, 450);
      }).catch(function () {
        restoreBtn.disabled = false;
        window.ILMU.toast('Could not restore this file.', { type: 'error' });
      });
    });
  }
  var restoreAll = qs('#trash-restore-all');
  if (restoreAll) {
    restoreAll.addEventListener('click', function () {
      restoreAll.disabled = true;
      window.ILMU.post('/api/trash/restore', {}).then(function () {
        window.ILMU.toast('Everything restored.');
        setTimeout(function () { location.reload(); }, 650);
      }).catch(function () { restoreAll.disabled = false; window.ILMU.toast('Could not restore.', { type: 'error' }); });
    });
  }
  var emptyBin = qs('#trash-empty');
  if (emptyBin) {
    emptyBin.addEventListener('click', function () {
      if (!window.confirm('Permanently delete everything in the Recycle Bin?')) return;
      emptyBin.disabled = true;
      window.ILMU.post('/api/trash/empty', {}).then(function () {
        window.ILMU.toast('Recycle Bin emptied.');
        setTimeout(function () { location.reload(); }, 650);
      }).catch(function () { emptyBin.disabled = false; window.ILMU.toast('Could not empty the bin.', { type: 'error' }); });
    });
  }

  var view = qs('#photo-view');
  if (view) {
    view.addEventListener('keydown', function (e) {
      if (!view.classList.contains('open')) return;
      if (e.key === 'ArrowLeft') { e.preventDefault(); show(index - 1); }
      if (e.key === 'ArrowRight') { e.preventDefault(); show(index + 1); }
    });
    var startX = null, startY = null, dx = 0, swiping = false;
    var swipeImg = qs('#photo-view-img');
    function resetSwipe() {
      if (swipeImg) {
        swipeImg.style.transition = 'transform .2s ease, opacity .2s ease';
        swipeImg.style.transform = 'translateX(0)';
        swipeImg.style.opacity = '1';
      }
      startX = null; startY = null; dx = 0; swiping = false;
    }
    view.addEventListener('touchstart', function (e) {
      if (e.touches.length !== 1) return;
      startX = e.touches[0].clientX;
      startY = e.touches[0].clientY;
      dx = 0; swiping = true;
      if (swipeImg) swipeImg.style.transition = 'none';
    }, { passive: true });
    view.addEventListener('touchmove', function (e) {
      if (!swiping || startX === null || !e.touches.length) return;
      dx = e.touches[0].clientX - startX;
      var dy = e.touches[0].clientY - (startY || 0);
      if (Math.abs(dx) <= Math.abs(dy)) return;
      if (e.cancelable) e.preventDefault();
      if (swipeImg) {
        swipeImg.style.transform = 'translateX(' + (dx * 0.35) + 'px)';
        swipeImg.style.opacity = String(Math.max(0.55, 1 - Math.abs(dx) / 520));
      }
    }, { passive: false });
    view.addEventListener('touchend', function (e) {
      if (!swiping || startX === null || !e.changedTouches.length) { resetSwipe(); return; }
      var move = e.changedTouches[0].clientX - startX;
      if (Math.abs(move) >= 50 && Math.abs(move) > 20) {
        swiping = false;
        startX = null;
        show(index + (move < 0 ? 1 : -1));
      } else {
        resetSwipe();
      }
    }, { passive: true });
    view.addEventListener('touchcancel', resetSwipe, { passive: true });
  }
})();

/* Folder multi-select: tap Select, choose files, move or delete in bulk. */
(function () {
  'use strict';
  var selectBtn = document.querySelector('[data-folder-select]');
  var bulk = document.getElementById('folder-bulk');
  if (!selectBtn || !bulk) return;
  var countEl = document.getElementById('folder-bulk-count');
  var moveSel = document.getElementById('folder-bulk-move');
  var moveBtn = document.querySelector('[data-bulk-move]');
  var deleteBtn = document.querySelector('[data-bulk-delete]');
  var selectAllBtn = document.querySelector('[data-bulk-select-all]');
  var selectMode = false;
  var selected = new Set();
  function qsa(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function visibleTiles() { return qsa('.photo-tile:not(.week-hidden)'); }
  function update() {
    if (countEl) countEl.textContent = selected.size + ' selected';
    bulk.hidden = !selectMode;
    selectBtn.setAttribute('aria-pressed', selectMode ? 'true' : 'false');
    selectBtn.classList.toggle('active', selectMode);
    if (moveBtn) moveBtn.disabled = !selected.size || !moveSel || !moveSel.value;
    if (deleteBtn) deleteBtn.disabled = !selected.size;
    if (selectAllBtn) selectAllBtn.textContent = selected.size && selected.size === visibleTiles().length ? 'Clear all' : 'Select all';
  }
  function clearSelection() {
    selected.clear();
    qsa('.photo-tile.bulk-selected').forEach(function (t) { t.classList.remove('bulk-selected'); });
  }
  selectBtn.addEventListener('click', function () {
    selectMode = !selectMode;
    if (!selectMode) clearSelection();
    update();
  });
  document.addEventListener('click', function (e) {
    var tile = e.target.closest && e.target.closest('.photo-tile');
    if (!tile || !selectMode) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    var id = String(tile.getAttribute('data-photo-id'));
    if (selected.has(id)) selected.delete(id); else selected.add(id);
    tile.classList.toggle('bulk-selected', selected.has(id));
    update();
  }, true);
  if (selectAllBtn) selectAllBtn.addEventListener('click', function () {
    var tiles = visibleTiles();
    if (selected.size && selected.size === tiles.length) {
      clearSelection();
    } else {
      selected.clear();
      tiles.forEach(function (t) {
        selected.add(String(t.getAttribute('data-photo-id')));
        t.classList.add('bulk-selected');
      });
    }
    update();
  });
  if (moveSel) moveSel.addEventListener('change', update);
  function target(key) {
    if (key === 'personal') return { bucket: 'personal', subject_id: null };
    if (key === 'documents') return { bucket: 'documents', subject_id: null };
    if (key === 'review') return { bucket: 'review', subject_id: null };
    return { bucket: 'subject', subject_id: Number(key.split(':')[1]) };
  }
  if (moveBtn) moveBtn.addEventListener('click', function () {
    if (!selected.size || !moveSel || !moveSel.value) return;
    var ids = Array.from(selected).map(Number);
    var t = target(moveSel.value);
    var name = moveSel.options[moveSel.selectedIndex].textContent.trim();
    moveBtn.disabled = true;
    window.ILMU.post('/api/photos/move', { ids: ids, bucket: t.bucket, subject_id: t.subject_id }).then(function () {
      window.ILMU.toast('Moved ' + ids.length + ' file' + (ids.length === 1 ? '' : 's') + ' to ' + name + '.');
      setTimeout(function () { window.location.reload(); }, 600);
    }).catch(function () {
      moveBtn.disabled = false;
      window.ILMU.toast('Could not move these files.', { type: 'error' });
    });
  });
  if (deleteBtn) deleteBtn.addEventListener('click', function () {
    if (!selected.size) return;
    if (!window.confirm('Move ' + selected.size + ' file' + (selected.size === 1 ? '' : 's') + ' to the Recycle Bin?')) return;
    var ids = Array.from(selected).map(Number);
    deleteBtn.disabled = true;
    window.ILMU.post('/api/photos/delete', { ids: ids }).then(function () {
      window.ILMU.toast('Moved ' + ids.length + ' file' + (ids.length === 1 ? '' : 's') + ' to the Recycle Bin.');
      setTimeout(function () { window.location.reload(); }, 600);
    }).catch(function () {
      deleteBtn.disabled = false;
      window.ILMU.toast('Could not delete these files.', { type: 'error' });
    });
  });
  update();
})();
