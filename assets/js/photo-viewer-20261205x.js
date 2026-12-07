(function () {
  'use strict';
  // ===== Full-screen photo viewer: zoom, pan, draw/highlight =====
  var open = false;
  var scale = 1, minScale = 1, maxScale = 8;
  var tx = 0, ty = 0;
  var drawMode = false, drawing = false, lastPt = null;
  var strokes = [];
  var img = null;
  var currentPhotoId = null;
  var dirty = false;
  var gallery = [];
  var galleryIndex = -1;

  function qs(s, r) { return (r || document).querySelector(s); }

  function ensureViewer() {
    var el = document.getElementById('photo-viewer');
    if (el) return;
    el = document.createElement('div');
    el.id = 'photo-viewer';
    el.className = 'photo-viewer';
    el.innerHTML =
      '<div class="pv-stage" id="pv-stage">' +
      '  <div class="pv-transform" id="pv-transform">' +
      '    <img id="pv-img" alt="" draggable="false">' +
      '    <canvas id="pv-canvas"></canvas>' +
      '  </div>' +
      '</div>' +
      '<div class="pv-toolbar">' +
      '  <button class="icon-btn" type="button" id="pv-prev" title="Previous photo" aria-label="Previous photo">‹</button>' +
      '  <span class="pv-count" id="pv-count"></span>' +
      '  <button class="icon-btn" type="button" id="pv-next" title="Next photo" aria-label="Next photo">›</button>' +
      '  <span class="pv-sep"></span>' +
      '  <button class="icon-btn" type="button" id="pv-zoom-out" title="Zoom out">−</button>' +
      '  <span class="pv-zoom-label" id="pv-zoom-label">100%</span>' +
      '  <button class="icon-btn" type="button" id="pv-zoom-in" title="Zoom in">+</button>' +
      '  <button class="icon-btn" type="button" id="pv-fit" title="Fit screen">⤢</button>' +
      '  <span class="pv-sep"></span>' +
      '  <button class="pv-draw-btn" type="button" id="pv-draw" title="Draw or highlight on the photo">✏️ Highlight</button>' +
      '  <button class="pv-draw-btn" type="button" id="pv-clear" title="Clear markings" hidden>✕ Clear</button>' +
      '  <button class="pv-save-btn" type="button" id="pv-save" title="Save markings onto the photo" hidden>💾 Save</button>' +
      '  <span class="pv-grow"></span>' +
      '  <button class="icon-btn" type="button" id="pv-close" title="Close">✕</button>' +
      '</div>';
    document.body.appendChild(el);
    bindControls();
  }

  function show(photoId, list) {
    ensureViewer();
    var id = Number(photoId);
    if (Array.isArray(list) && list.length) {
      gallery = list.map(Number).filter(function (n) { return n > 0; });
      var pos = gallery.indexOf(id);
      if (pos < 0) { gallery.unshift(id); pos = 0; }
      galleryIndex = pos;
    } else {
      var at = gallery.indexOf(id);
      if (at >= 0) {
        galleryIndex = at;
      } else {
        gallery = [id];
        galleryIndex = 0;
      }
    }
    currentPhotoId = id;
    img = qs('#pv-img');
    open = true;
    scale = 1; tx = 0; ty = 0;
    strokes = []; dirty = false;
    updateDrawUI(false);
    var el = qs('#photo-viewer');
    el.classList.add('open');
    document.documentElement.style.overflow = 'hidden';
    img.src = '/photo/' + id + '/full';
    img.onload = function () {
      fitToScreen();
      sizeCanvas();
    };
    var count = qs('#pv-count');
    if (count) count.textContent = (galleryIndex + 1) + ' / ' + gallery.length;
    var prev = qs('#pv-prev');
    var next = qs('#pv-next');
    if (prev) prev.disabled = gallery.length < 2;
    if (next) next.disabled = gallery.length < 2;
  }

  function stepPhoto(delta) {
    if (gallery.length < 2) return;
    galleryIndex = (galleryIndex + delta + gallery.length) % gallery.length;
    show(gallery[galleryIndex]);
  }

  function hide() {
    var el = qs('#photo-viewer');
    if (!el) return;
    if (dirty && !window.confirm('You have unsaved markings. Close anyway?')) return;
    open = false;
    el.classList.remove('open');
    document.documentElement.style.overflow = '';
  }

  function fitToScreen() {
    if (!img || !img.naturalWidth) return;
    var stage = qs('#pv-stage');
    var sw = stage.clientWidth, sh = stage.clientHeight;
    minScale = Math.min(sw / img.naturalWidth, sh / img.naturalHeight);
    scale = minScale;
    tx = 0; ty = 0;
    applyTransform();
  }

  var transformRaf = null;
  function applyTransform() {
    if (transformRaf) return;
    transformRaf = requestAnimationFrame(function () {
      transformRaf = null;
      var t = qs('#pv-transform');
      if (t) t.style.transform = 'translate3d(' + tx + 'px,' + ty + 'px,0) scale(' + scale + ')';
      var label = qs('#pv-zoom-label');
      if (label) label.textContent = Math.round((scale / (minScale || 1)) * 100) + '%';
    });
  }

  function zoomAt(factor, cx, cy) {
    var ns = Math.max(minScale, Math.min(maxScale, scale * factor));
    if (ns === scale) return;
    // keep the point under the cursor stable
    tx = cx - (cx - tx) * (ns / scale);
    ty = cy - (cy - ty) * (ns / scale);
    scale = ns;
    applyTransform();
  }

  function sizeCanvas() {
    var c = qs('#pv-canvas');
    if (!c || !img || !img.naturalWidth) return;
    c.width = img.naturalWidth;
    c.height = img.naturalHeight;
    redraw();
  }

  var redrawRaf = null;
  function scheduleRedraw() {
    if (redrawRaf) return;
    redrawRaf = requestAnimationFrame(function () {
      redrawRaf = null;
      redraw();
    });
  }

  function redraw() {
    var c = qs('#pv-canvas');
    if (!c) return;
    var ctx = c.getContext('2d');
    ctx.clearRect(0, 0, c.width, c.height);
    ctx.lineWidth = Math.max(4, Math.round(c.width / 180));
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    // highlight style: semi-transparent yellow marker
    ctx.strokeStyle = 'rgba(255, 214, 0, 0.55)';
    ctx.globalCompositeOperation = 'multiply';
    strokes.forEach(function (s) {
      ctx.beginPath();
      s.forEach(function (pt, i) {
        if (i === 0) ctx.moveTo(pt.x, pt.y); else ctx.lineTo(pt.x, pt.y);
      });
      ctx.stroke();
    });
    ctx.globalCompositeOperation = 'source-over';
  }

  function canvasPoint(e) {
    var c = qs('#pv-canvas');
    var rect = c.getBoundingClientRect();
    // canvas is scaled with the transform; map pointer to natural coords
    return {
      x: (e.clientX - rect.left) * (c.width / rect.width),
      y: (e.clientY - rect.top) * (c.height / rect.height)
    };
  }

  function bindControls() {
    var stage = qs('#pv-stage');

    // wheel zoom
    stage.addEventListener('wheel', function (e) {
      if (!open) return;
      e.preventDefault();
      var rect = stage.getBoundingClientRect();
      zoomAt(e.deltaY < 0 ? 1.2 : 1 / 1.2, e.clientX - rect.left, e.clientY - rect.top);
    }, { passive: false });

    // pinch zoom (two pointers)
    var pointers = {};
    var pinchStart = null;
    stage.addEventListener('pointerdown', function (e) {
      pointers[e.pointerId] = { x: e.clientX, y: e.clientY };
      if (Object.keys(pointers).length === 2) {
        var ids = Object.keys(pointers);
        pinchStart = {
          dist: Math.hypot(pointers[ids[0]].x - pointers[ids[1]].x, pointers[ids[0]].y - pointers[ids[1]].y),
          scale: scale
        };
      } else if (drawMode && Object.keys(pointers).length === 1) {
        drawing = true;
        lastPt = canvasPoint(e);
        strokes.push([lastPt]);
        dirty = true;
        stage.setPointerCapture(e.pointerId);
      } else if (Object.keys(pointers).length === 1) {
        // pan
        panStart = { x: e.clientX - tx, y: e.clientY - ty };
        stage.setPointerCapture(e.pointerId);
        stage.classList.add('panning');
      }
    });
    var panStart = null;
    stage.addEventListener('pointermove', function (e) {
      if (pointers[e.pointerId]) pointers[e.pointerId] = { x: e.clientX, y: e.clientY };
      if (pinchStart && Object.keys(pointers).length === 2) {
        var ids = Object.keys(pointers);
        var d = Math.hypot(pointers[ids[0]].x - pointers[ids[1]].x, pointers[ids[0]].y - pointers[ids[1]].y);
        var ns = Math.max(minScale, Math.min(maxScale, pinchStart.scale * (d / pinchStart.dist)));
        var rect = stage.getBoundingClientRect();
        var cx = (pointers[ids[0]].x + pointers[ids[1]].x) / 2 - rect.left;
        var cy = (pointers[ids[0]].y + pointers[ids[1]].y) / 2 - rect.top;
        tx = cx - (cx - tx) * (ns / scale);
        ty = cy - (cy - ty) * (ns / scale);
        scale = ns;
        applyTransform();
        return;
      }
      if (drawing) {
        var pt = canvasPoint(e);
        strokes[strokes.length - 1].push(pt);
        scheduleRedraw();
        return;
      }
      if (panStart && Object.keys(pointers).length === 1) {
        tx = e.clientX - panStart.x;
        ty = e.clientY - panStart.y;
        applyTransform();
      }
    });
    function endPointer(e) {
      delete pointers[e.pointerId];
      if (Object.keys(pointers).length < 2) pinchStart = null;
      drawing = false;
      panStart = null;
      stage.classList.remove('panning');
    }
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) {
      stage.addEventListener(ev, endPointer);
    });

    // double-tap / double-click zoom
    var lastTap = 0;
    stage.addEventListener('click', function (e) {
      if (drawMode) return;
      var now = Date.now();
      if (now - lastTap < 350) {
        var rect = stage.getBoundingClientRect();
        if (scale > minScale * 1.5) fitToScreen();
        else zoomAt(2.5, e.clientX - rect.left, e.clientY - rect.top);
      }
      lastTap = now;
    });

    qs('#pv-prev').addEventListener('click', function () { stepPhoto(-1); });
    qs('#pv-next').addEventListener('click', function () { stepPhoto(1); });
    qs('#pv-zoom-in').addEventListener('click', function () {
      var stageR = qs('#pv-stage').getBoundingClientRect();
      zoomAt(1.5, stageR.width / 2, stageR.height / 2);
    });
    qs('#pv-zoom-out').addEventListener('click', function () {
      var stageR = qs('#pv-stage').getBoundingClientRect();
      zoomAt(1 / 1.5, stageR.width / 2, stageR.height / 2);
    });
    qs('#pv-fit').addEventListener('click', fitToScreen);
    qs('#pv-close').addEventListener('click', hide);

    qs('#pv-draw').addEventListener('click', function () {
      updateDrawUI(!drawMode);
    });
    qs('#pv-clear').addEventListener('click', function () {
      strokes = []; redraw(); dirty = false;
    });
    qs('#pv-save').addEventListener('click', saveMarkings);

    document.addEventListener('keydown', function (e) {
      if (!open) return;
      if (e.key === 'Escape') { if (!drawMode) hide(); else updateDrawUI(false); }
      if (e.key === '+' || e.key === '=') qs('#pv-zoom-in').click();
      if (e.key === '-') qs('#pv-zoom-out').click();
      if (e.key === '0') fitToScreen();
    });
  }

  function updateDrawUI(on) {
    drawMode = on;
    var stage = qs('#pv-stage');
    if (stage) stage.classList.toggle('drawing', on);
    var dBtn = qs('#pv-draw');
    if (dBtn) dBtn.classList.toggle('active', on);
    var clear = qs('#pv-clear'), save = qs('#pv-save');
    if (clear) clear.hidden = !on;
    if (save) save.hidden = !on && !dirty;
    if (save) save.hidden = !on;
  }

  function saveMarkings() {
    if (!strokes.length || !currentPhotoId) return;
    var c = qs('#pv-canvas');
    var imgEl = qs('#pv-img');
    // composite: photo + markings
    var out = document.createElement('canvas');
    out.width = imgEl.naturalWidth; out.height = imgEl.naturalHeight;
    var ctx = out.getContext('2d');
    ctx.drawImage(imgEl, 0, 0);
    ctx.drawImage(c, 0, 0);
    out.toBlob(function (blob) {
      if (!blob) return;
      var fr = new FileReader();
      fr.onload = function () {
        fetch('/api/photo/' + currentPhotoId + '/edit', {
          method: 'POST',
          headers: { 'Accept': 'application/json', 'X-CSRF-Token': window.ILMU.csrf, 'Content-Type': 'text/plain' },
          credentials: 'same-origin',
          body: fr.result
        }).then(function (r) { return r.json(); }).then(function (j) {
          if (j && j.ok) {
            window.ILMU.toast('Markings saved.');
            dirty = false;
            // reload the image to show the saved version
            imgEl.src = '/photo/' + currentPhotoId + '/full?v=' + Date.now();
            strokes = []; redraw();
          } else {
            window.ILMU.toast('Could not save markings.', { type: 'error' });
          }
        }).catch(function () { window.ILMU.toast('Network error saving.', { type: 'error' }); });
      };
      fr.readAsDataURL(blob);
    }, 'image/jpeg', 0.9);
  }

  window.ILMU_VIEWER = { show: show, hide: hide };
})();
