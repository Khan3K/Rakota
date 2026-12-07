(function () {
  'use strict';
  var OPENED = false;
  var currentId = null;

  function qs(s) { return document.querySelector(s); }
  function icon(name, cls) { return '<svg class="icon ' + (cls || '') + '" aria-hidden="true"><use href="/assets/icons/sprite.svg#i-' + name + '"></use></svg>'; }

  function ensurePanel() {
    if (OPENED) return;
    OPENED = true;
    var el = document.createElement('div');
    el.className = 'dialog ocr-dialog';
    el.id = 'ocr-panel';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'ocr-title');
    el.innerHTML =
      '<div class="sheet-head"><h2 id="ocr-title">Read text (OCR)</h2>' +
      '<button class="icon-btn" type="button" data-close aria-label="Close">' + icon('x') + '</button></div>' +
      '<div class="sheet-body">' +
      '  <img class="ocr-preview" id="ocr-img" alt="">' +
      '  <div class="callout info" id="ocr-status">' + icon('scan-text') + '<div>Reading the visible text…</div></div>' +
      '  <div class="ocr-actions" id="ocr-actions" hidden>' +
      '    <button class="btn secondary sm" type="button" id="ocr-copy">' + icon('copy', 'sm') + 'Copy text</button>' +
      '    <button class="btn secondary sm" type="button" id="ocr-download">' + icon('download', 'sm') + 'Download .txt</button>' +
      '  </div>' +
      '  <pre class="ocr-text" id="ocr-text" hidden></pre>' +
      '</div>';
    document.body.appendChild(el);
    qs('#ocr-copy').addEventListener('click', function () {
      var t = qs('#ocr-text').textContent;
      if (navigator.clipboard) navigator.clipboard.writeText(t).then(function () { window.ILMU.toast('Text copied.'); });
    });
    qs('#ocr-download').addEventListener('click', function () {
      var blob = new Blob([qs('#ocr-text').textContent], { type: 'text/plain' });
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = 'ilmu-photo-' + currentId + '.txt';
      a.click();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
    });
  }

  function open(photoId) {
    ensurePanel();
    currentId = photoId;
    qs('#ocr-img').src = '/photo/' + photoId + '/full';
    qs('#ocr-text').hidden = true;
    qs('#ocr-actions').hidden = true;
    var st = qs('#ocr-status');
    st.className = 'callout info';
    st.innerHTML = icon('scan-text') + '<div>Reading the visible text…</div>';
    var inst = window.ILMU.dialog('ocr-panel');
    if (inst) inst.open();
    // 1) Try the browser's built-in text detection first — free, offline, no API key.
    if (typeof TextDetector !== 'undefined') {
      var img = qs('#ocr-img');
      var detect = function () {
        try {
          var td = new TextDetector();
          td.detect(img).then(function (results) {
            var text = (results || []).map(function (r) { return r.rawValue; }).filter(Boolean).join('\n');
            if (text && text.trim()) {
              finishLocal(text);
              return;
            }
            // no text found locally -> try the server (if configured)
            serverOcr(photoId);
          }).catch(function () { serverOcr(photoId); });
        } catch (e) { serverOcr(photoId); }
      };
      if (img.complete && img.naturalWidth > 0) detect();
      else img.onload = detect;
      return;
    }
    serverOcr(photoId);
  }

  function finishLocal(text) {
    var st = qs('#ocr-status');
    st.className = 'callout success';
    st.innerHTML = icon('circle-check') + '<div>Text read on this device.</div>';
    qs('#ocr-text').textContent = text;
    qs('#ocr-text').hidden = false;
    qs('#ocr-actions').hidden = false;
  }

  function serverOcr(photoId) {
    fetch('/api/photo/' + photoId + '/ocr', {
      method: 'POST',
      headers: { 'Accept': 'application/json', 'X-CSRF-Token': window.ILMU.csrf },
      credentials: 'same-origin'
    }).then(function (r) { return r.json(); }).then(function (json) {
      if (json && json.ok && json.text) {
        st.className = 'callout success';
        st.innerHTML = icon('circle-check') + '<div>Text read' + (json.kind ? ' · ' + json.kind : '') + '.</div>';
        qs('#ocr-text').textContent = json.text;
        qs('#ocr-text').hidden = false;
        qs('#ocr-actions').hidden = false;
      } else if (json && json.error === 'E_AI_OFF') {
        st.className = 'callout warn';
        st.innerHTML = icon('triangle-alert') + '<div>Server-side text reading is not configured. This browser could not read the photo either — try a clearer, larger photo, or use Chrome/Android where built-in text recognition is available.</div>';
      } else if (json && json.error === 'E_AI_BUDGET') {
        st.className = 'callout warn';
        st.innerHTML = icon('triangle-alert') + '<div>The reading budget for this session is used up.</div>';
      } else {
        st.className = 'callout danger';
        st.innerHTML = icon('triangle-alert') + '<div>Could not read this photo. Try again with a sharper photo.</div>';
      }
    }).catch(function () {
      st.className = 'callout danger';
      st.innerHTML = icon('triangle-alert') + '<div>Network error while reading.</div>';
    });
  }

  window.ILMU_OCR = { open: open };
})();
