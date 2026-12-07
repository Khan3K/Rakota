(function () {
  'use strict';
  var OPENED = false;          // dialog created
  var img = null;              // HTMLImageElement of the working photo
  var origCanvas = null;       // canvas holding the pristine source
  var cropStart = null;
  var cropRect = null;         // {x,y,w,h} in image coords
  var state = { rotate: 0, brightness: 100, contrast: 100, saturation: 100, sharpen: 0, grayscale: false, flipH: false };
  var currentPhotoId = null;

  function qs(s) { return document.querySelector(s); }
  function qsa(s) { return Array.prototype.slice.call(document.querySelectorAll(s)); }

  /* ---------- dialog scaffold (built once, appended to body) ---------- */
  function ensureDialog() {
    if (OPENED) return;
    OPENED = true;
    var wrap = document.createElement('div');
    wrap.className = 'dialog editor-dialog';
    wrap.id = 'photo-editor';
    wrap.setAttribute('role', 'dialog');
    wrap.setAttribute('aria-modal', 'true');
    wrap.setAttribute('aria-labelledby', 'editor-title');
    wrap.innerHTML =
      '<div class="sheet-head"><h2 id="editor-title">Edit photo</h2>' +
      '<button class="icon-btn" type="button" data-close aria-label="Close">' + icon('x') + '</button></div>' +
      '<div class="sheet-body">' +
      '  <div class="editor-stage"><canvas id="ed-canvas"></canvas>' +
      '    <div class="editor-crop-hint" id="ed-crop-hint" hidden>Drag on the photo to crop</div></div>' +
      '  <div class="editor-tools">' +
      '    <label class="ed-slider"><span>Brightness</span><input type="range" id="ed-brightness" min="50" max="160" value="100"><b>100</b></label>' +
      '    <label class="ed-slider"><span>Contrast</span><input type="range" id="ed-contrast" min="50" max="160" value="100"><b>100</b></label>' +
      '    <label class="ed-slider"><span>Saturation</span><input type="range" id="ed-saturation" min="0" max="200" value="100"><b>100</b></label>' +
      '    <label class="ed-slider"><span>Sharpen <i>(unblur)</i></span><input type="range" id="ed-sharpen" min="0" max="100" value="0"><b>0</b></label>' +
      '    <div class="ed-actions">' +
      '      <button class="btn secondary sm" type="button" id="ed-rotate" title="Rotate 90°">' + icon('redo-2', 'sm') + 'Rotate</button>' +
      '      <button class="btn secondary sm" type="button" id="ed-flip" title="Flip horizontally">' + icon('move', 'sm') + 'Flip</button>' +
      '      <button class="btn secondary sm" type="button" id="ed-gray">' + icon('eye-off', 'sm') + 'B&amp;W</button>' +
      '      <button class="btn secondary sm" type="button" id="ed-crop">' + icon('pencil', 'sm') + 'Crop</button>' +
      '      <button class="btn tertiary sm" type="button" id="ed-reset">Reset</button>' +
      '    </div>' +
      '  </div>' +
      '  <div class="callout warn" id="ed-warn" hidden>' + icon('triangle-alert') + '<div>Sharpen works best on slightly soft photos. Very blurry photos cannot be fully restored.</div></div>' +
      '  <div class="btn-row" style="margin-top:14px">' +
      '    <button class="btn" type="button" id="ed-save">' + icon('check') + 'Save</button>' +
      '    <button class="btn secondary" type="button" data-close>Cancel</button>' +
      '  </div>' +
      '</div>';
    document.body.appendChild(wrap);
    bindControls();
  }

  function icon(name, cls) { return '<svg class="icon ' + (cls || '') + '" aria-hidden="true"><use href="/assets/icons/sprite.svg#i-' + name + '"></use></svg>'; }

  /* ---------- loading & rendering ---------- */
  function open(photoId) {
    ensureDialog();
    currentPhotoId = photoId;
    resetState();
    cropRect = null;
    img = new Image();
    img.crossOrigin = 'anonymous';
    img.onload = function () {
      origCanvas = document.createElement('canvas');
      origCanvas.width = img.naturalWidth;
      origCanvas.height = img.naturalHeight;
      origCanvas.getContext('2d').drawImage(img, 0, 0);
      render();
      syncLabels();
    };
    img.src = '/photo/' + photoId + '/full?v=' + Date.now();
    var inst = window.ILMU.dialog('photo-editor');
    if (inst) inst.open();
  }

  function resetState() {
    state = { rotate: 0, brightness: 100, contrast: 100, saturation: 100, sharpen: 0, grayscale: false, flipH: false };
    ['brightness', 'contrast', 'saturation', 'sharpen'].forEach(function (k) {
      var el = qs('#ed-' + k);
      if (el) el.value = state[k];
    });
  }

  function syncLabels() {
    ['brightness', 'contrast', 'saturation', 'sharpen'].forEach(function (k) {
      var el = qs('#ed-' + k);
      if (el) { var b = el.parentElement.querySelector('b'); if (b) b.textContent = el.value; }
    });
    var warn = qs('#ed-warn');
    if (warn) warn.hidden = (parseInt(qs('#ed-sharpen').value, 10) < 60);
  }

  function rotatedSize() {
    var quarter = ((state.rotate % 360) + 360) % 360 === 90 || ((state.rotate % 360) + 360) % 360 === 270;
    return { w: quarter ? img.naturalHeight : img.naturalWidth, h: quarter ? img.naturalWidth : img.naturalHeight };
  }

  function render() {
    if (!origCanvas) return;
    var canvas = qs('#ed-canvas');
    var ctx = canvas.getContext('2d');
    var sz = rotatedSize();
    canvas.width = Math.min(sz.w, 1400);
    canvas.height = Math.round(canvas.width * (sz.h / sz.w));
    var sx = canvas.width / sz.w;
    ctx.save();
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.translate(canvas.width / 2, canvas.height / 2);
    ctx.rotate(state.rotate * Math.PI / 180);
    ctx.scale(state.flipH ? -1 : 1, 1);
    var dw = (state.rotate % 180 === 0) ? canvas.width : canvas.height;
    var dh = (state.rotate % 180 === 0) ? canvas.height : canvas.width;
    // base draw
    var src = origCanvas;
    ctx.filter = buildFilter();
    ctx.drawImage(src, -dw / 2, -dh / 2, dw, dh);
    ctx.filter = 'none';
    ctx.restore();
    var out = ctx;
    // sharpen (unsharp mask) on top of the filtered base
    var amount = parseInt(qs('#ed-sharpen').value, 10);
    if (amount > 0) unsharpMask(out, amount);
    // crop overlay
    if (cropRect) drawCropOverlay(canvas, ctx, sx);
  }

  function buildFilter() {
    var parts = [];
    if (state.brightness !== 100) parts.push('brightness(' + (state.brightness / 100) + ')');
    if (state.contrast !== 100) parts.push('contrast(' + (state.contrast / 100) + ')');
    if (state.saturation !== 100) parts.push('saturate(' + (state.saturation / 100) + ')');
    if (state.grayscale) parts.push('grayscale(1)');
    return parts.length ? parts.join(' ') : 'none';
  }

  /* Unsharp mask: blur copy, then add the difference back scaled by amount.
     Implemented with a small 3x3 gaussian approximation via canvas filter. */
  function unsharpMask(ctx, amount) {
    var w = ctx.canvas.width, h = ctx.canvas.height;
    if (w < 8 || h < 8) return;
    var k = 0.5 + (amount / 100) * 0.8;          // strength 0.5..1.3
    var blurred = document.createElement('canvas');
    blurred.width = w; blurred.height = h;
    var bctx = blurred.getContext('2d');
    bctx.filter = 'blur(1.2px)';
    bctx.drawImage(ctx.canvas, 0, 0);
    // out = base + k*(base - blur)
    var base = ctx.getImageData(0, 0, w, h);
    var blur = bctx.getImageData(0, 0, w, h);
    var a = base.data, b = blur.data;
    for (var i = 0; i < a.length; i += 4) {
      a[i]   = clamp255(a[i]   + k * (a[i]   - b[i]));
      a[i+1] = clamp255(a[i+1] + k * (a[i+1] - b[i+1]));
      a[i+2] = clamp255(a[i+2] + k * (a[i+2] - b[i+2]));
    }
    ctx.putImageData(base, 0, 0);
  }
  function clamp255(v) { return v < 0 ? 0 : v > 255 ? 255 : v; }

  function drawCropOverlay(canvas, ctx, sx) {
    ctx.save();
    ctx.fillStyle = 'rgba(10,14,22,.55)';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    var r = { x: cropRect.x * sx, y: cropRect.y * sx, w: cropRect.w * sx, h: cropRect.h * sx };
    ctx.drawImage(canvas, 0, 0); // not needed; cut hole instead
    ctx.globalCompositeOperation = 'destination-out';
    ctx.fillRect(r.x, r.y, r.w, r.h);
    ctx.globalCompositeOperation = 'source-over';
    ctx.strokeStyle = '#fff';
    ctx.lineWidth = 2;
    ctx.setLineDash([6, 4]);
    ctx.strokeRect(r.x, r.y, r.w, r.h);
    ctx.restore();
  }

  /* ---------- crop interaction ---------- */
  function beginCrop() {
    if (!img) return;
    var canvas = qs('#ed-canvas');
    if (cropRect === null) {
      qs('#ed-crop-hint').hidden = false;
      canvas.style.cursor = 'crosshair';
    } else {
      applyCrop();
    }
  }
  function canvasPos(e) {
    var canvas = qs('#ed-canvas');
    var rect = canvas.getBoundingClientRect();
    return { x: (e.clientX - rect.left) * (canvas.width / rect.width), y: (e.clientY - rect.top) * (canvas.height / rect.height) };
  }
  function bindCropMouse() {
    var canvas = qs('#ed-canvas');
    var down = false;
    canvas.addEventListener('pointerdown', function (e) {
      if (qs('#ed-crop-hint').hidden) return;
      down = true; cropStart = canvasPos(e); cropRect = { x: cropStart.x, y: cropStart.y, w: 0, h: 0 };
      canvas.setPointerCapture(e.pointerId);
    });
    canvas.addEventListener('pointermove', function (e) {
      if (!down) return;
      var p = canvasPos(e);
      cropRect = { x: Math.min(cropStart.x, p.x), y: Math.min(cropStart.y, p.y), w: Math.abs(p.x - cropStart.x), h: Math.abs(p.y - cropStart.y) };
      render();
    });
    canvas.addEventListener('pointerup', function () { down = false; });
  }

  function applyCrop() {
    if (!cropRect || cropRect.w < 12 || cropRect.h < 12) { cropRect = null; render(); return; }
    // snapshot current canvas as new source, then crop it
    var tmp = document.createElement('canvas');
    tmp.width = qs('#ed-canvas').width; tmp.height = qs('#ed-canvas').height;
    tmp.getContext('2d').drawImage(qs('#ed-canvas'), 0, 0);
    // remove overlay by redrawing without it: simpler to re-render base then crop
    var r = { x: Math.round(cropRect.x), y: Math.round(cropRect.y), w: Math.round(cropRect.w), h: Math.round(cropRect.h) };
    var cropped = document.createElement('canvas');
    cropped.width = r.w; cropped.height = r.h;
    var cctx = cropped.getContext('2d');
    cctx.filter = buildFilter();
    cctx.drawImage(origCanvas, 0, 0, cropped.width, cropped.height, 0, 0, r.w, r.h);
    cctx.filter = 'none';
    origCanvas = cropped;
    qs('#ed-crop-hint').hidden = true;
    qs('#ed-canvas').style.cursor = '';
    cropRect = null;
    resetRotationsOnly();
    render();
  }
  function resetRotationsOnly() { state.rotate = 0; state.flipH = false; }

  /* ---------- controls ---------- */
  function bindControls() {
    ['brightness', 'contrast', 'saturation', 'sharpen'].forEach(function (k) {
      var el = qs('#ed-' + k);
      el.addEventListener('input', function () {
        state[k] = parseInt(el.value, 10);
        syncLabels();
        render();
      });
    });
    qs('#ed-rotate').addEventListener('click', function () { state.rotate = (state.rotate + 90) % 360; render(); });
    qs('#ed-flip').addEventListener('click', function () { state.flipH = !state.flipH; render(); });
    qs('#ed-gray').addEventListener('click', function () { state.grayscale = !state.grayscale; render(); });
    qs('#ed-crop').addEventListener('click', beginCrop);
    qs('#ed-reset').addEventListener('click', function () {
      img && (img.src = img.src); // no-op keep
      resetState(); resetRotationsOnly();
      origCanvas = document.createElement('canvas');
      origCanvas.width = img.naturalWidth; origCanvas.height = img.naturalHeight;
      origCanvas.getContext('2d').drawImage(img, 0, 0);
      cropRect = null; render();
    });
    qs('#ed-save').addEventListener('click', save);
    bindCropMouse();
  }

  function save() {
    if (!origCanvas) return;
    var btn = qs('#ed-save');
    btn.disabled = true;
    btn.textContent = 'Saving…';
    // final render at source resolution, INCLUDING rotation and flip
    var quarter = ((state.rotate % 360) + 360) % 360 === 90 || ((state.rotate % 360) + 360) % 360 === 270;
    var fw = quarter ? origCanvas.height : origCanvas.width;
    var fh = quarter ? origCanvas.width : origCanvas.height;
    var out = document.createElement('canvas');
    out.width = fw; out.height = fh;
    var octx = out.getContext('2d');
    octx.translate(out.width / 2, out.height / 2);
    octx.rotate(state.rotate * Math.PI / 180);
    octx.scale(state.flipH ? -1 : 1, 1);
    var dw = (state.rotate % 180 === 0) ? out.width : out.height;
    var dh = (state.rotate % 180 === 0) ? out.height : out.width;
    octx.filter = buildFilter();
    octx.drawImage(origCanvas, -dw / 2, -dh / 2, dw, dh);
    octx.filter = 'none';
    octx.setTransform(1, 0, 0, 1, 0, 0);
    var amount = state.sharpen;
    if (amount > 0) {
      var blurred = document.createElement('canvas');
      blurred.width = out.width; blurred.height = out.height;
      var bctx = blurred.getContext('2d');
      bctx.filter = 'blur(1px)';
      bctx.drawImage(out, 0, 0);
      var base = octx.getImageData(0, 0, out.width, out.height);
      var blur = bctx.getImageData(0, 0, out.width, out.height);
      var k = 0.5 + (amount / 100) * 0.8;
      var a = base.data, b = blur.data;
      for (var i = 0; i < a.length; i += 4) {
        a[i]   = clamp255(a[i]   + k * (a[i]   - b[i]));
        a[i+1] = clamp255(a[i+1] + k * (a[i+1] - b[i+1]));
        a[i+2] = clamp255(a[i+2] + k * (a[i+2] - b[i+2]));
      }
      octx.putImageData(base, 0, 0);
    }
    out.toBlob(function (blob) {
      if (!blob) { finishSave(false); return; }
      var fr = new FileReader();
      fr.onload = function () {
        fetch('/api/photo/' + currentPhotoId + '/edit', {
          method: 'POST',
          headers: { 'Accept': 'application/json', 'X-CSRF-Token': window.ILMU.csrf, 'Content-Type': 'text/plain' },
          credentials: 'same-origin',
          body: fr.result
        }).then(function (res) { return res.json(); }).then(function (json) {
          finishSave(json && json.ok);
        }).catch(function () { finishSave(false); });
      };
      fr.readAsDataURL(blob);
    }, 'image/jpeg', 0.9);
  }
  function finishSave(ok) {
    var btn = qs('#ed-save');
    btn.disabled = false;
    btn.innerHTML = icon('check') + 'Save';
    if (ok) {
      window.ILMU.toast('Photo updated.');
      var dlg = window.ILMU.dialog('photo-editor');
      if (dlg) dlg.close();
      setTimeout(function () { location.reload(); }, 500);
    } else {
      window.ILMU.toast('Could not save the edit. Try again.', { type: 'error' });
    }
  }

  window.ILMU_EDIT = { open: open };
})();
