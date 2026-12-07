(function () {
  'use strict';
  // ===== Smart file handling: ZIP reading, name classification, boosts =====
  var BLOCKED_EXTS = ['php','phtml','phar','php3','php4','php5','php6','php7','php8','sh','bash','bat','cmd','ps1','exe','msi','dll','js','vbs','jar','py','pl','cgi','htaccess','html','htm','svg'];
  var ALLOWED_EXTS = ['pdf','docx','pptx','xlsx','txt','md','csv','zip','jpg','jpeg','png','webp','heic','mp4','m4v','webm','mov'];
  var READABLE = ['pdf','docx','pptx','txt','md','csv'];
  var NOISE = ['copy','new','edited','draft','latest','backup','old','final','version','v1','v2','v3','untitled','file'];
  var DOC_TYPES = ['final','midterm','mid-term','quiz','past year','pastyear','pyq','tutorial','lab','lecture','week','chapter','assignment','report','proposal','fyp','slides','notes','cheat sheet','cheatsheet','receipt','invoice','exercise','project','presentation','homework','solution','answer'];
  var EXT_LEAN = { pptx: 'slides', ppt: 'slides', xlsx: 'data project', csv: 'data project', zip: 'project', pdf: 'document', docx: 'report', txt: 'notes', md: 'notes' };

  function ext(name) { var i = name.lastIndexOf('.'); return i < 0 ? '' : name.slice(i + 1).toLowerCase(); }
  function hasBlockedSegment(name) {
    var segs = name.toLowerCase().split('.');
    for (var i = 0; i < segs.length; i++) {
      var seg = segs[i].replace(/[^a-z0-9]/g, '');
      if (seg && BLOCKED_EXTS.indexOf(seg) !== -1) return seg;
    }
    return null;
  }
  function isAllowed(name) { return ALLOWED_EXTS.indexOf(ext(name)) !== -1; }

  // --- ADVANCED filename understanding: slides, weeks, pages, sequences ---
  // "Lecture_W3_Slide14.jpg" -> week 3, slide 14; "chap2_p5.pdf" -> chapter 2 page 5
  var WEEK_RE = /(?:week|wk|w)\s?[._-]?(\d{1,2})\b/i;
  var CHAPTER_RE = /(?:chapter|chap|ch)\s?[._-]?(\d{1,2})\b/i;
  var SLIDE_RE = /(?:slide|s|pg|page|p)\s?[._-]?(\d{1,3})\b/i;
  var LECTURE_RE = /(?:lecture|lect|lec|tutorial|tut|lab|practical)\b/i;

  function deepParse(name) {
    var out = { week: null, chapter: null, page: null, docRole: null, sequence: [] };
    var m;
    if ((m = name.match(WEEK_RE))) out.week = parseInt(m[1], 10);
    if ((m = name.match(CHAPTER_RE))) out.chapter = parseInt(m[1], 10);
    if ((m = name.match(SLIDE_RE))) out.page = parseInt(m[1], 10);
    if (LECTURE_RE.test(name)) out.docRole = (name.match(LECTURE_RE) || [''])[0].toLowerCase();
    // numeric sequence: "IMG_1023, 1024, 1025" -> continuation awareness
    var nums = (name.match(/\b\d{1,4}\b/g) || []).map(Number).filter(function (n) { return n > 0; });
    out.sequence = nums;
    return out;
  }

  // Enrich the classification text with parsed structure
  function enrichText(base, deep) {
    var parts = [base];
    if (deep.week) parts.push('week ' + deep.week);
    if (deep.chapter) parts.push('chapter ' + deep.chapter);
    if (deep.page) parts.push('page ' + deep.page);
    if (deep.docRole) parts.push(deep.docRole);
    return parts.join(' ');
  }

  // Build the richest possible context for one file (name + deep parse + zip info)
  function fullContext(file, zipInfo) {
    var sig = extractSignals(file.name);
    var deep = deepParse(file.name);
    var text = enrichText(sig.text, deep);
    var parts = [text];
    sig.signals.forEach(function (x) { parts.push(x.value); });
    if (zipInfo && zipInfo.ok) {
      parts.push('zip');
      parts.push(zipInfo.entries.join(' ').slice(0, 3000));
      zipInfo.texts.forEach(function (t) { parts.push(t.text.slice(0, 3000)); });
      return { text: parts.join(' ').slice(0, 16000), method: 'zip contents', confidence: 0.95 };
    }
    return { text: parts.join(' ').slice(0, 6000), method: deep.week || deep.page ? 'filename (week/slide context)' : 'filename + signals', confidence: 0.9 };
  }

  // --- name cleaning + signal extraction ---
  function cleanName(name) {
    var base = name.replace(/\.[^.]+$/, '');
    var words = base
      .replace(/([a-z])([A-Z])/g, '$1 $2')
      .split(/[_\-.+\s]+/)
      .map(function (w) { return w.trim().toLowerCase(); })
      .filter(function (w) { return w && NOISE.indexOf(w) === -1 && !/^\(\d+\)$/.test(w) && !/^\d+$/.test(w) || /^\d{4}$/.test(w); });
    return words.join(' ');
  }
  function extractSignals(name) {
    var text = cleanName(name);
    var signals = [];
    var code = (name.match(/(?<![A-Za-z])([A-Z]{2,4})\s?(\d{3,4})(?!\d)/) || [])[0];
    if (code) signals.push({ type: 'course_code', value: code.replace(/\s+/g, '') });
    var docType = null;
    var low = name.toLowerCase();
    for (var i = 0; i < DOC_TYPES.length; i++) {
      if (low.indexOf(DOC_TYPES[i]) !== -1) { docType = DOC_TYPES[i]; break; }
    }
    if (docType) signals.push({ type: 'doc_type', value: docType });
    var year = (name.match(/\b(20\d{2})\b/) || [])[1];
    if (year) signals.push({ type: 'year', value: year });
    var sem = null;
    if (/sem\s*1|semester\s*1|trimester\s*1/i.test(name)) sem = 'sem 1';
    else if (/sem\s*2|semester\s*2|trimester\s*2/i.test(name)) sem = 'sem 2';
    else if (/sem\s*3|semester\s*3|trimester\s*3/i.test(name)) sem = 'sem 3';
    if (sem) signals.push({ type: 'semester', value: sem });
    var e = ext(name);
    if (EXT_LEAN[e]) signals.push({ type: 'ext_hint', value: EXT_LEAN[e] });
    return { text: text, signals: signals };
  }

  // --- ZIP reading (needs JSZip loaded) ---
  function readZip(file) {
    if (typeof JSZip === 'undefined') return Promise.resolve(null);
    return file.arrayBuffer().then(function (buf) {
      return JSZip.loadAsync(buf).then(function (zip) {
        var entries = Object.keys(zip.files);
        if (entries.length > 500) return { tooBig: true, reason: 'entries' };
        var total = 0, depth = 0, bad = [];
        entries.forEach(function (k) {
          var f = zip.files[k];
          if (f.dir) return;
          total += f._data ? (f._data.uncompressedSize || 0) : 0;
          var blocked = hasBlockedSegment(k);
          if (blocked) bad.push(k);
          if ((k.match(/\.zip($|\.)/i) || []).length > depth) depth = k.match(/\.zip($|\.)/i) ? 1 : depth;
        });
        if (bad.length > 0) return { rejected: bad };
        if (total > 100 * 1024 * 1024) return { tooBig: true, reason: 'size' };
        // nested zip depth > 1
        var nested = entries.filter(function (k) { return /\.zip$/i.test(k); });
        if (nested.length > 0 && entries.some(function (k) { return /\.zip\.[^.]+$/i.test(k) || k.split('.zip').length > 2; })) {
          return { tooBig: true, reason: 'nested' };
        }
        // read up to 3 readable inner files (max 5MB each)
        var readables = entries.filter(function (k) { return !zip.files[k].dir && READABLE.indexOf(ext(k)) !== -1 && (zip.files[k]._data ? (zip.files[k]._data.uncompressedSize || 0) < 5 * 1024 * 1024 : true); }).slice(0, 3);
        var innerTexts = [];
        var chain = Promise.resolve();
        readables.forEach(function (k) {
          chain = chain.then(function () {
            return zip.files[k].async('string').then(function (t) {
              innerTexts.push({ name: k, text: t.slice(0, 20000) });
            }).catch(function () {});
          });
        });
        return chain.then(function () {
          return { ok: true, entries: entries, texts: innerTexts, nested: nested.length > 0 };
        });
      }).catch(function () { return null; });
    }).catch(function () { return null; });
  }

  // --- classification text builder ---
  function buildText(file, zipInfo) {
    var parts = [];
    var sig = extractSignals(file.name);
    parts.push(sig.text);
    sig.signals.forEach(function (s) { parts.push(s.value); });
    if (zipInfo && zipInfo.ok) {
      parts.push('zip ' + cleanName(file.name));
      parts.push(zipInfo.entries.join(' ').slice(0, 4000));
      zipInfo.texts.forEach(function (t) {
        parts.push(t.name);
        parts.push(t.text.slice(0, 5000));
      });
      return { text: parts.join(' ').slice(0, 20000), method: 'files inside ZIP', confidence: 1.0, signals: sig.signals, inner: zipInfo.entries.map(function (e) { return e; }).slice(0, 200) };
    }
    if (zipInfo && zipInfo.rejected) {
      return { text: '', method: 'rejected', rejected: zipInfo.rejected, confidence: 0 };
    }
    if (zipInfo && zipInfo.tooBig) {
      parts.push('zip ' + cleanName(file.name));
      return { text: parts.join(' ').slice(0, 5000), method: 'filename (zip too large to read)', confidence: 0.85, signals: sig.signals, inner: [] };
    }
    if (zipInfo === null && ext(file.name) === 'zip') {
      parts.push('zip ' + cleanName(file.name));
      return { text: parts.join(' ').slice(0, 5000), method: 'filename (zip unreadable)', confidence: 0.85, signals: sig.signals, inner: [] };
    }
    // text-readable files: the browser worker caller supplies extracted text via meta
    return { text: parts.join(' ').slice(0, 8000), method: 'filename + signals', confidence: 0.85, signals: sig.signals, inner: [] };
  }

  // --- SHA-1 duplicate check ---
  function sha1Hex(buffer) {
    if (!window.crypto || !crypto.subtle) return Promise.resolve('');
    return crypto.subtle.digest('SHA-1', buffer).then(function (h) {
      return Array.prototype.map.call(new Uint8Array(h), function (b) { return b.toString(16).padStart(2, '0'); }).join('');
    }).catch(function () { return ''; });
  }

  window.ILMU_SMART = {
    BLOCKED_EXTS: BLOCKED_EXTS,
    ALLOWED_EXTS: ALLOWED_EXTS,
    isAllowed: isAllowed,
    hasBlockedSegment: hasBlockedSegment,
    extractSignals: extractSignals,
    deepParse: deepParse,
    enrichText: enrichText,
    fullContext: fullContext,
    cleanName: cleanName,
    readZip: readZip,
    buildText: buildText,
    sha1Hex: sha1Hex,
    ext: ext
  };
})();
