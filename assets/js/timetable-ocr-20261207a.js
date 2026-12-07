/*
 * Timetable import without an AI key.
 * Images and scanned PDFs are read in the browser with Tesseract.js; text
 * PDFs are read with PDF.js. The recognised text is submitted through the
 * normal "paste timetable" parser, so the server never needs vision access.
 */
(function () {
  'use strict';

  var form = document.getElementById('tt-import-form');
  var fileInput = document.getElementById('tt-file');
  var pasteForm = document.getElementById('tt-paste-form');
  var pasteText = document.getElementById('tt-paste-text');
  var statusEl = document.getElementById('tt-ocr-status');
  var submitBtn = form ? form.querySelector('button[type="submit"]') : null;
  var fileNameEl = document.getElementById('tt-file-name');
  var fileMetaEl = document.getElementById('tt-file-meta');
  var fileThumb = document.getElementById('tt-file-thumb');
  var fileClear = document.getElementById('tt-file-clear');
  if (!form || !fileInput || !pasteForm || !pasteText) return;

  var worker = null;
  var busy = false;
  var thumbUrl = null;

  var importLoading = document.getElementById('import-loading');
  var importFill = document.getElementById('import-loading-fill');
  var importStep = document.getElementById('import-loading-step');
  var importTitle = document.getElementById('import-loading-title');
  var importTimer = null;
  function showImportLoading(title) {
    if (!importLoading) return;
    if (importTimer) clearInterval(importTimer);
    importLoading.hidden = false;
    requestAnimationFrame(function () { importLoading.classList.add('show'); });
    if (title && importTitle) importTitle.textContent = title;
    var steps = [
      'Uploading the file…',
      'Reading the table…',
      'Finding days and times…',
      'Checking rooms and sections…',
      'Almost ready…'
    ];
    var pct = 7;
    function tick() {
      var idx = Math.min(steps.length - 1, Math.floor(pct / 19));
      if (importStep) importStep.textContent = steps[idx];
      pct = Math.min(92, pct + (pct < 55 ? 8 : 3));
      if (importFill) importFill.style.width = pct + '%';
    }
    tick();
    importTimer = setInterval(tick, 900);
  }
  function hideImportLoading() {
    if (importTimer) clearInterval(importTimer);
    if (importLoading) {
      importLoading.classList.remove('show');
      setTimeout(function () { importLoading.hidden = true; }, 200);
    }
  }
  window.addEventListener('pageshow', function (e) { if (e.persisted) hideImportLoading(); });

  function fmtBytes(n) {
    n = Number(n) || 0;
    if (n >= 1048576) return (n / 1048576).toFixed(1) + ' MB';
    if (n >= 1024) return Math.round(n / 1024) + ' KB';
    return n + ' B';
  }

  function updateFileState() {
    var f = fileInput.files && fileInput.files[0];
    if (fileNameEl) {
      fileNameEl.textContent = f ? f.name : 'No file chosen';
      fileNameEl.classList.toggle('is-set', !!f);
    }
    if (fileMetaEl) {
      fileMetaEl.hidden = !f;
      fileMetaEl.textContent = f ? fmtBytes(f.size) + ' · ' + (isPdf(f) ? 'PDF' : 'Photo') : '';
    }
    if (fileClear) fileClear.hidden = !f;
    if (fileThumb) {
      if (thumbUrl) { URL.revokeObjectURL(thumbUrl); thumbUrl = null; }
      if (f && !isPdf(f)) {
        thumbUrl = URL.createObjectURL(f);
        fileThumb.src = thumbUrl;
        fileThumb.hidden = false;
      } else {
        fileThumb.hidden = true;
        fileThumb.removeAttribute('src');
      }
    }
  }

  if (window.pdfjsLib) {
    try {
      window.pdfjsLib.GlobalWorkerOptions.workerSrc = '/assets/vendor/pdfjs/pdf.worker.min.js';
    } catch (e) {}
  }

  function setStatus(message, kind) {
    if (!statusEl) return;
    statusEl.textContent = message || '';
    statusEl.style.color = kind === 'error' ? 'var(--danger)' : '';
    statusEl.hidden = !message;
  }

  function setBusy(on) {
    busy = on;
    if (submitBtn) {
      submitBtn.disabled = on;
      submitBtn.classList.toggle('loading', on);
    }
    form.setAttribute('aria-busy', on ? 'true' : 'false');
  }

  var DAY_NAMES = { 1: 'MON', 2: 'TUE', 3: 'WED', 4: 'THU', 5: 'FRI', 6: 'SAT', 7: 'SUN' };
  var DAY_WORDS = {
    mon: 1, monday: 1, isnin: 1, isn: 1,
    tue: 2, tues: 2, tuesday: 2, selasa: 2,
    wed: 3, wednesday: 3, rabu: 3,
    thu: 4, thur: 4, thurs: 4, thursday: 4, khamis: 4,
    fri: 5, friday: 5, jumaat: 5,
    sat: 6, saturday: 6, sabtu: 6,
    sun: 7, sunday: 7, ahad: 7
  };

  function dayNum(text) {
    var s = String(text || '').toLowerCase().replace(/[^a-z]/g, '');
    if (DAY_WORDS[s]) return DAY_WORDS[s];
    var pre = s.slice(0, 3);
    if (pre.length === 3) {
      for (var k in DAY_WORDS) {
        if (k.slice(0, 3) === pre) return DAY_WORDS[k];
      }
    }
    return 0;
  }

  function timeVal(text) {
    var s = String(text || '').trim().replace(/[Oo]/g, '0').replace(/[Il|]/g, '1');
    var m = s.match(/^(\d{1,2})[:.](\d{2})$/);
    if (!m) return null;
    var h = parseInt(m[1], 10), mi = parseInt(m[2], 10);
    if (h > 23 || mi > 59) return null;
    return h * 60 + mi;
  }

  function hhmm(min) {
    min = Math.max(0, Math.min(1439, min));
    return String(Math.floor(min / 60)).padStart(2, '0') + ':' + String(min % 60).padStart(2, '0');
  }

  // PDFs (and some OCR) split "08:00" into three words: "08", ":", "00".
  function mergeTimeFragments(list, width, height) {
    var sorted = list.slice().sort(function (a, b) { return a.y - b.y || a.x - b.x; });
    var used = {}, out = [];
    var tol = Math.max(4, height * 0.012);
    for (var i = 0; i < sorted.length; i++) {
      if (used[i]) { continue; }
      var a = sorted[i];
      if (/^\d{1,2}$/.test(a.t)) {
        var done = false;
        for (var j = i + 1; j < sorted.length; j++) {
          if (used[j]) continue;
          if (Math.abs(sorted[j].y - a.y) > tol) break;
          if (!/^[:.]$/.test(sorted[j].t)) continue;
          for (var k = j + 1; k < sorted.length; k++) {
            if (used[k]) continue;
            if (Math.abs(sorted[k].y - a.y) > tol) break;
            if (!/^\d{2}$/.test(sorted[k].t)) continue;
            out.push({
              t: a.t + ':' + sorted[k].t,
              x: (a.x + sorted[k].x) / 2,
              y: a.y,
              x0: Math.min(a.x0, sorted[k].x0),
              x1: Math.max(a.x1, sorted[k].x1),
              y0: a.y0,
              y1: a.y1
            });
            used[i] = used[j] = used[k] = 1;
            i = k;
            done = true;
            break;
          }
          break;
        }
        if (done) continue;
      }
      out.push(a);
      used[i] = 1;
    }
    return out;
  }

  // Rebuild a timetable grid from Tesseract word boxes. Timetables are read by
  // OCR column-by-column; coordinates let us put each word back in its cell.
  function tableFromWords(words, width, height) {
    if (!Array.isArray(words) || words.length < 8 || !width || !height) return [];
    var ws = words.filter(function (w) {
      return w && w.text && w.bbox;
    }).map(function (w) {
      return {
        t: String(w.text).trim(),
        x: (w.bbox.x0 + w.bbox.x1) / 2,
        y: (w.bbox.y0 + w.bbox.y1) / 2,
        x0: w.bbox.x0,
        x1: w.bbox.x1,
        y0: w.bbox.y0,
        y1: w.bbox.y1
      };
    }).filter(function (w) { return w.t; });
    if (ws.length < 8) return [];
    ws = mergeTimeFragments(ws, width, height);

    var top = Math.min.apply(null, ws.map(function (w) { return w.y0; }));
    var band = top + height * 0.3;
    // A day header is sometimes misread ("CRIBS" for MON, "Mpeg?" for THU),
    // so consider every short word near the top and keep the row that looks
    // most like a header (most day-like words), not only recognised days.
    var topWords = ws.filter(function (w) {
      return w.y1 <= band && w.t.length >= 2 && w.t.length <= 20 && timeVal(w.t) === null;
    });
    if (topWords.length < 2) return [];
    topWords.sort(function (a, b) { return a.y - b.y; });
    var clusters = [], cur = [topWords[0]];
    for (var i = 1; i < topWords.length; i++) {
      if (Math.abs(topWords[i].y - cur[cur.length - 1].y) <= Math.max(4, height * 0.015)) {
        cur.push(topWords[i]);
      } else {
        clusters.push(cur);
        cur = [topWords[i]];
      }
    }
    clusters.push(cur);
    var best = null, bestScore = -1;
    clusters.forEach(function (c) {
      if (c.length < 2 || c.length > 7) return;
      // c is ordered by y, so use min/max x for the horizontal spread.
      var xs = c.map(function (w) { return w.x; });
      var spread = Math.max.apply(null, xs) - Math.min.apply(null, xs);
      if (spread < width * 0.25) return;
      var score = c.reduce(function (sum, w) { return sum + (dayNum(w.t) > 0 ? 10 : 0); }, 0) + c.length;
      if (score > bestScore) { bestScore = score; best = c; }
    });
    if (!best) return [];

    best.sort(function (a, b) { return a.x - b.x; });
    var headers = [];
    best.forEach(function (h) {
      if (!headers.length || h.x - headers[headers.length - 1].x > width * 0.04) headers.push(h);
    });
    if (headers.length < 2 || headers.length > 7) return [];

    var days = headers.map(function (h) { return dayNum(h.t); });
    for (var d = 0; d < days.length; d++) {
      if (days[d]) continue;
      var left = -1, right = -1;
      for (var l = d - 1; l >= 0; l--) if (days[l]) { left = l; break; }
      for (var r = d + 1; r < days.length; r++) if (days[r]) { right = r; break; }
      if (left >= 0 && right >= 0) {
        days[d] = Math.round(days[left] + (days[right] - days[left]) * (d - left) / (right - left));
      } else if (right >= 0) {
        days[d] = Math.max(1, days[right] - (right - d));
      } else if (left >= 0) {
        days[d] = Math.min(7, days[left] + (d - left));
      } else {
        days[d] = d + 1;
      }
    }
    for (var q = 1; q < days.length; q++) {
      if (days[q] <= days[q - 1]) {
        days = headers.map(function (_, idx) { return idx + 1; });
        break;
      }
    }
    var headerBottom = Math.max.apply(null, headers.map(function (h) { return h.y1; }));
    var headerSet = new Set(best);

    // Time labels live in the left margin.
    var leftLimit = headers[0].x - Math.max(20, width * 0.03);
    var timeWords = ws.filter(function (w) {
      return w.x < leftLimit && w.y > headerBottom && timeVal(w.t) !== null;
    });
    if (!timeWords.length) return [];
    timeWords.sort(function (a, b) { return a.y - b.y; });
    var blocks = [];
    timeWords.forEach(function (w) {
      var last = blocks[blocks.length - 1];
      if (last && Math.abs(w.y - last.maxY) <= height * 0.06) {
        last.items.push(w);
        last.maxY = w.y;
      } else {
        blocks.push({ items: [w], minY: w.y, maxY: w.y });
      }
    });
    blocks.forEach(function (b) {
      var times = b.items.map(function (w) { return timeVal(w.t); })
        .filter(function (v) { return v !== null; })
        .sort(function (a, c) { return a - c; });
      b.start = times[0];
      b.end = times[times.length - 1];
      if (b.end <= b.start) b.end = b.start + 120;
      b.center = (b.minY + b.maxY) / 2;
    });

    // Columns are the ranges between the left edges of the header labels. Using
    // centres here merges long cell runs ("Database Systems") into the next day.
    var bounds = headers.map(function (h) { return h.x0; });
    function colFor(x) {
      for (var idx = 1; idx < bounds.length; idx++) {
        if (x < bounds[idx]) return idx - 1;
      }
      return bounds.length - 1;
    }

    // Collect words per row, then group them into visual cells (a cell can be
    // several words like "Database Systems" or two stacked lines).
    var rowWords = blocks.map(function () { return []; });
    ws.forEach(function (w) {
      // Only skip the actual day-header words; the first timetable row can sit
      // very close to the header in photos and must not be dropped.
      if (headerSet.has(w)) return;
      if (w.x < leftLimit) return;
      var bi = -1, bd = Infinity;
      blocks.forEach(function (b, idx) {
        var dist = Math.abs(w.y - b.center);
        if (dist < bd) { bd = dist; bi = idx; }
      });
      if (bi >= 0) rowWords[bi].push(w);
    });

    var cells = blocks.map(function () {
      return headers.map(function () { return []; });
    });
    rowWords.forEach(function (list, bi) {
      if (!list.length) return;
      list.sort(function (a, c) { return a.y - c.y || a.x - c.x; });
      var tol = Math.max(4, height * 0.015);
      var lines = [], line = [], lineY = null;
      list.forEach(function (w) {
        if (lineY === null || Math.abs(w.y - lineY) <= tol) {
          if (lineY === null) lineY = w.y;
          line.push(w);
        } else {
          lines.push(line);
          line = [w];
          lineY = w.y;
        }
      });
      if (line.length) lines.push(line);
      lines.forEach(function (ln) {
        ln.sort(function (a, c) { return a.x - c.x; });
        var groups = [], group = [ln[0]];
        for (var i = 1; i < ln.length; i++) {
          var gap = ln[i].x0 - group[group.length - 1].x1;
          var gLeft = Math.min.apply(null, group.map(function (w) { return w.x0; }));
          var gRight = Math.max.apply(null, group.map(function (w) { return w.x1; }));
          var sameColumn = colFor((gLeft + gRight) / 2) === colFor((ln[i].x0 + ln[i].x1) / 2);
          if (gap > Math.max(10, width * 0.02) || !sameColumn) {
            groups.push(group);
            group = [ln[i]];
          } else {
            group.push(ln[i]);
          }
        }
        groups.push(group);
        groups.forEach(function (g) {
          var text = g.map(function (w) { return w.t; }).join(' ').replace(/\s+/g, ' ').trim();
          if (text.length < 2) return;
          var left = Math.min.apply(null, g.map(function (w) { return w.x0; }));
          var right = Math.max.apply(null, g.map(function (w) { return w.x1; }));
          var ci = colFor((left + right) / 2);
          cells[bi][ci].push({ text: text, x: (left + right) / 2, y: g[0].y });
        });
      });
    });

    var out = [];
    blocks.forEach(function (b, bi) {
      headers.forEach(function (h, ci) {
        var list = cells[bi][ci];
        if (!list.length) return;
        list.sort(function (a, c) { return a.y - c.y || a.x - c.x; });
        var text = list.map(function (c) { return c.text; }).join(' ').replace(/\s+/g, ' ').trim();
        if (text.length < 2) return;
        out.push(DAY_NAMES[days[ci]] + ' ' + hhmm(b.start) + '-' + hhmm(b.end) + ' ' + text);
      });
    });
    return out.slice(0, 60);
  }

  function textFromResult(result, width, height) {
    var data = (result && result.data) || {};
    var text = (data.text || '').trim();
    if (width && height && Array.isArray(data.words) && data.words.length) {
      var rows = tableFromWords(data.words, width, height);
      if (rows.length) return rows.join('\n');
    }
    return text;
  }

  function isPdf(file) {
    return file.type === 'application/pdf' || /\.pdf$/i.test(file.name || '');
  }

  function isImage(file) {
    return /^image\//.test(file.type || '') || /\.(jpe?g|png|webp|heic|heif)$/i.test(file.name || '');
  }

  async function getWorker() {
    if (worker) return worker;
    if (!window.Tesseract) throw new Error('ocr_unavailable');
    worker = await window.Tesseract.createWorker('eng', 1, {
      workerPath: '/assets/vendor/tesseract/worker.min.js',
      corePath: '/assets/vendor/tesseract/tesseract-core-simd-lstm.wasm.js',
      langPath: '/assets/vendor/tesseract/lang-fast',
      workerBlobURL: false,
      logger: function (m) {
        if (m && m.status === 'recognizing text') {
          var pct = Math.round((m.progress || 0) * 100);
          setStatus('Reading the timetable in your browser… ' + pct + '%');
        }
      }
    });
    try {
      await worker.setParameters({
        tessedit_pageseg_mode: '6',
        preserve_interword_spaces: '1'
      });
    } catch (e) {}
    return worker;
  }

  async function imageForOcr(file) {
    // Respect phone EXIF orientation and upscale small screenshots.
    try {
      var bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
      var scale = Math.min(3, Math.max(1, 1600 / Math.max(1, bitmap.width)));
      var canvas = document.createElement('canvas');
      canvas.width = Math.max(1, Math.round(bitmap.width * scale));
      canvas.height = Math.max(1, Math.round(bitmap.height * scale));
      var ctx = canvas.getContext('2d');
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
      if (bitmap.close) bitmap.close();
      return { input: canvas, width: canvas.width, height: canvas.height };
    } catch (e) {
      return { input: file, width: 0, height: 0 };
    }
  }

  async function ocrImage(file) {
    var w = await getWorker();
    var prepared = await imageForOcr(file);
    var result = await w.recognize(prepared.input);
    return textFromResult(result, prepared.width, prepared.height);
  }

  async function pdfText(file) {
    if (!window.pdfjsLib) return '';
    var data = new Uint8Array(await file.arrayBuffer());
    var pdf = await window.pdfjsLib.getDocument({ data: data }).promise;
    var out = [];
    var pages = Math.min(pdf.numPages, 3);
    for (var p = 1; p <= pages; p++) {
      var page = await pdf.getPage(p);
      var viewport = page.getViewport({ scale: 1 });
      var content = await page.getTextContent();
      var words = [];
      content.items.forEach(function (item) {
        var str = (item.str || '').trim();
        if (!str) return;
        var tx = item.transform || [1, 0, 0, 1, 0, 0];
        var top = viewport.height - tx[5];
        var width = item.width || 0;
        var h = Math.max(8, item.height || 10);
        var parts = str.split(/\s+/).filter(Boolean);
        if (parts.length <= 1) {
          words.push({ text: str, bbox: { x0: tx[4], x1: tx[4] + Math.max(1, width), y0: top - h, y1: top } });
          return;
        }
        var total = parts.reduce(function (n, part) { return n + part.length; }, 0);
        var cursor = tx[4];
        parts.forEach(function (part) {
          var w = width * (part.length / Math.max(1, total));
          words.push({ text: part, bbox: { x0: cursor, x1: cursor + w, y0: top - h, y1: top } });
          cursor += w;
        });
      });
      var tableRows = tableFromWords(words, viewport.width, viewport.height);
      if (tableRows.length) {
        out.push(tableRows.join('\n'));
        continue;
      }
      var lines = {};
      content.items.forEach(function (item) {
        if (!item.str || !item.str.trim()) return;
        var y = Math.round(item.transform[5]);
        if (!lines[y]) lines[y] = [];
        lines[y].push(item);
      });
      Object.keys(lines)
        .map(Number)
        .sort(function (a, b) { return b - a; })
        .forEach(function (y) {
          var line = lines[y]
            .sort(function (a, b) { return a.transform[4] - b.transform[4]; })
            .map(function (item) { return item.str; })
            .join(' ')
            .replace(/\s+/g, ' ')
            .trim();
          if (line) out.push(line);
        });
    }
    return out.join('\n').trim();
  }

  async function pdfOcr(file) {
    if (!window.pdfjsLib) return '';
    var data = new Uint8Array(await file.arrayBuffer());
    var pdf = await window.pdfjsLib.getDocument({ data: data }).promise;
    var w = await getWorker();
    var out = [];
    var pages = Math.min(pdf.numPages, 3);
    for (var p = 1; p <= pages; p++) {
      setStatus('Reading PDF page ' + p + ' of ' + pages + '…');
      var page = await pdf.getPage(p);
      var viewport = page.getViewport({ scale: 2 });
      var canvas = document.createElement('canvas');
      canvas.width = Math.round(viewport.width);
      canvas.height = Math.round(viewport.height);
      var ctx = canvas.getContext('2d');
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      await page.render({ canvasContext: ctx, viewport: viewport }).promise;
      var result = await w.recognize(canvas);
      out.push(textFromResult(result, canvas.width, canvas.height));
    }
    return out.join('\n').trim();
  }

  async function readFile(file) {
    if (isPdf(file)) {
      setStatus('Reading the PDF…');
      var text = await pdfText(file);
      if (text.length >= 20) return text;
      setStatus('This PDF looks like a scan — reading it with OCR…');
      return pdfOcr(file);
    }
    setStatus('Preparing the image…');
    return ocrImage(file);
  }

  function timetableScore(text) {
    var days = (text.match(/\b(mon|monday|tue|tuesday|wed|wednesday|thu|thursday|fri|friday|sat|saturday|sun|sunday|isnin|selasa|rabu|khamis|jumaat|sabtu|ahad)\b/gi) || []).length;
    var ranges = (text.match(/\b\d{1,2}[:.]\d{2}\s*(?:-|–|—|to|until|hingga|\|)\s*\d{1,2}[:.]\d{2}\b/gi) || []).length;
    var codes = (text.match(/\b[A-Z]{2,6}\s?-?\s?\d{3,5}\b/g) || []).length;
    return { days: days, ranges: ranges, codes: codes };
  }

  form.addEventListener('submit', function (e) {
    var file = fileInput.files && fileInput.files[0];
    if (!file) {
      e.preventDefault();
      setStatus('Choose a timetable photo or PDF first.', 'error');
      return;
    }
    if (!isPdf(file) && !isImage(file)) {
      e.preventDefault();
      setStatus('Choose a photo or PDF file for the timetable.', 'error');
      return;
    }
    if (busy) {
      e.preventDefault();
      return;
    }
    e.preventDefault();
    busy = true;
    setBusy(true);
    setStatus('Uploading the file…');
    showImportLoading('Reading your timetable…');
    var fd = new FormData(form);
    var retried = false;
    function send() {
      var xhr = new XMLHttpRequest();
      xhr.open('POST', form.getAttribute('action') || '/api/timetable/import');
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      xhr.timeout = 240000;
      xhr.upload.onprogress = function (ev) {
        if (!ev.lengthComputable) return;
        var pct = 6 + Math.round((ev.loaded / ev.total) * 46);
        if (importFill) importFill.style.width = pct + '%';
        if (importStep) importStep.textContent = 'Uploading the file…';
      };
      xhr.upload.onload = function () {
        if (importStep) importStep.textContent = 'Reading the table…';
        if (importTitle) importTitle.textContent = 'Reading your timetable…';
      };
      xhr.onload = function () {
        var json = null;
        try { json = JSON.parse(xhr.responseText); } catch (err) {}
        if (xhr.status >= 200 && xhr.status < 300 && json && json.ok && json.redirect) {
          busy = false;
          setBusy(false);
          if (importFill) importFill.style.width = '100%';
          if (importStep) importStep.textContent = 'Classes found. Opening review…';
          window.location.href = json.redirect;
          return;
        }
        var transient = xhr.status === 503 || (json && json.code === 'E_DB_BUSY');
        if (transient && !retried) {
          // One automatic retry while the other SQLite writer finishes.
          retried = true;
          if (importStep) importStep.textContent = 'Server was busy — retrying once…';
          if (importTitle) importTitle.textContent = 'Saving your timetable…';
          setTimeout(send, 1200);
          return;
        }
        busy = false;
        setBusy(false);
        hideImportLoading();
        var msg = json && json.message ? json.message : 'Could not read this timetable. Please try again.';
        setStatus(msg, 'error');
        if (window.ILMU && window.ILMU.toast) window.ILMU.toast(msg, { type: 'error' });
      };
      xhr.onerror = xhr.ontimeout = function () {
        if (!retried) {
          retried = true;
          if (importStep) importStep.textContent = 'Connection lost — retrying once…';
          setTimeout(send, 1200);
          return;
        }
        busy = false;
        setBusy(false);
        hideImportLoading();
        setStatus('Connection lost. Your file is still selected — tap Import to retry.', 'error');
        if (window.ILMU && window.ILMU.toast) window.ILMU.toast('Connection lost. Tap Import to retry.', { type: 'error' });
      };
      xhr.send(fd);
    }
    send();
  });

  // Show the chosen file immediately, so the button never feels dead.
  fileInput.addEventListener('change', function () {
    var f = fileInput.files && fileInput.files[0];
    updateFileState();
    if (!f) {
      setStatus('');
      return;
    }
    setStatus(isPdf(f)
      ? 'PDF selected. It will be read by the server AI reader.'
      : 'Photo selected. It will be read by the server AI reader.');
    if (window.ILMU && window.ILMU.toast) {
      window.ILMU.toast('\u2713 ' + (isPdf(f) ? 'PDF' : 'Photo') + ' selected', {});
    }
  });

  if (fileClear) {
    fileClear.addEventListener('click', function () {
      fileInput.value = '';
      updateFileState();
      setStatus('');
      fileInput.focus();
    });
  }

  Array.prototype.slice.call(document.querySelectorAll('[data-open-timetable-file]')).forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      var section = document.getElementById('tt-import');
      if (section) section.scrollIntoView({ behavior: 'smooth', block: 'start' });
      setTimeout(function () {
        var input = document.getElementById('tt-file');
        if (input) input.click();
      }, 320);
    });
  });

  pasteForm.addEventListener('submit', function () { showImportLoading('Reading the pasted timetable…'); });
  Array.prototype.slice.call(document.querySelectorAll('form[action="/api/timetable/ics"]')).forEach(function (f) {
    f.addEventListener('submit', function () { showImportLoading('Reading the calendar file…'); });
  });
  var saveForm = document.getElementById('timetable-form');
  if (saveForm) saveForm.addEventListener('submit', function () { showImportLoading('Saving timetable and sorting photos…'); });

  var icsInput = document.getElementById('tt-ics-file');
  var icsName = document.getElementById('tt-ics-name');
  if (icsInput && icsName) {
    icsInput.addEventListener('change', function () {
      var f = icsInput.files && icsInput.files[0];
      icsName.textContent = f ? f.name : '';
    });
  }

  updateFileState();
})();
