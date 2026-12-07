(function () {
  'use strict';

  var form = document.getElementById('ai-form');
  if (!form) return;
  var csrf = (form.querySelector('[name="_csrf"]') || {}).value || '';
  var fileInput = document.getElementById('ai-file');
  var drop = document.getElementById('ai-drop');
  var chip = document.getElementById('ai-file-chip');
  var chipName = document.getElementById('ai-file-name');
  var chipSize = document.getElementById('ai-file-size');
  var chipRemove = document.getElementById('ai-file-remove');
  var textBox = document.getElementById('ai-text');
  var runBtn = document.getElementById('ai-run');
  var hint = document.getElementById('ai-hint');
  var empty = document.getElementById('ai-empty');
  var resultBox = document.getElementById('ai-result');
  var progress = document.getElementById('ai-progress');
  var pTitle = document.getElementById('ai-progress-title');
  var pSub = document.getElementById('ai-progress-sub');
  var pPct = document.getElementById('ai-progress-pct');
  var pBar = document.getElementById('ai-progress-bar');
  var stepUpload = document.getElementById('ai-step-upload');
  var stepRead = document.getElementById('ai-step-read');
  var stepThink = document.getElementById('ai-step-think');
  var uploadNote = document.getElementById('ai-upload-note');
  var readNote = document.getElementById('ai-read-note');
  var elapsedEl = document.getElementById('ai-elapsed');
  var selected = null;
  var timer = null;
  var started = 0;
  var testBtn = document.getElementById('ai-test-btn');
  var testOut = document.getElementById('ai-test-result');
  var statusBadge = document.getElementById('ai-status-badge');
  var statusOrb = document.getElementById('ai-orb');

  function setStatus(text, kind) {
    if (statusBadge) {
      statusBadge.textContent = text;
      statusBadge.className = 'badge ' + (kind || '');
    }
    if (statusOrb) {
      statusOrb.className = 'ai-orb ' + (kind === 'success' ? 'ready' : (kind === 'danger' ? 'off' : 'key'));
    }
  }

  function esc(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function bytes(n) {
    n = Number(n) || 0;
    if (n >= 1048576) return (n / 1048576).toFixed(1) + ' MB';
    if (n >= 1024) return Math.round(n / 1024) + ' KB';
    return n + ' B';
  }

  function setPct(pct, title, sub) {
    pct = Math.max(0, Math.min(100, Math.round(pct)));
    pPct.textContent = pct + '%';
    pBar.style.width = pct + '%';
    if (title) pTitle.textContent = title;
    if (sub) pSub.textContent = sub;
  }

  function step(el, state) {
    if (!el) return;
    el.classList.remove('active', 'done', 'failed');
    if (state) el.classList.add(state);
  }

  function showProgress() {
    progress.hidden = false;
    empty.hidden = true;
    step(stepUpload, 'active');
    step(stepRead, '');
    step(stepThink, '');
    uploadNote.textContent = '';
    readNote.textContent = '';
    elapsedEl.textContent = '';
    setPct(0, 'Uploading the file…', 'Sending it safely to Rakota.');
    started = Date.now();
    if (timer) clearInterval(timer);
    timer = setInterval(function () {
      elapsedEl.textContent = ((Date.now() - started) / 1000).toFixed(1) + 's';
    }, 250);
  }

  function finishProgress(ok, title, sub) {
    if (timer) { clearInterval(timer); timer = null; }
    elapsedEl.textContent = ((Date.now() - started) / 1000).toFixed(1) + 's';
    step(stepUpload, 'done');
    step(stepRead, ok ? 'done' : 'failed');
    step(stepThink, ok ? 'done' : 'failed');
    setPct(100, title || (ok ? 'Done' : 'Finished with a problem'), sub || '');
  }

  function setFile(file) {
    if (!file) return;
    selected = file;
    chip.hidden = false;
    chipName.textContent = file.name || 'file';
    chipSize.textContent = bytes(file.size);
    empty.hidden = true;
    hint.textContent = 'Ready. Press Analyse, or change the options above.';
    hint.classList.remove('danger');
  }

  function clearFile() {
    selected = null;
    chip.hidden = true;
    if (fileInput) fileInput.value = '';
    hint.textContent = 'Big Pickle reads text. For a photo, Rakota uses the vision model. The file stays on this server; only extracted text is sent to the AI.';
    hint.classList.remove('danger');
  }

  if (drop) {
    drop.addEventListener('click', function () { if (fileInput) fileInput.click(); });
    drop.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); if (fileInput) fileInput.click(); }
    });
    ['dragenter', 'dragover'].forEach(function (name) {
      drop.addEventListener(name, function (e) { e.preventDefault(); drop.classList.add('drag'); });
    });
    ['dragleave', 'drop'].forEach(function (name) {
      drop.addEventListener(name, function (e) { e.preventDefault(); drop.classList.remove('drag'); });
    });
    drop.addEventListener('drop', function (e) {
      if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
        setFile(e.dataTransfer.files[0]);
      }
    });
  }
  if (fileInput) {
    fileInput.addEventListener('change', function () {
      if (fileInput.files && fileInput.files.length) setFile(fileInput.files[0]);
    });
  }
  if (chipRemove) chipRemove.addEventListener('click', clearFile);

  if (textBox) {
    textBox.addEventListener('input', function () {
      if (textBox.value.trim() !== '' && !selected) {
        hint.textContent = 'Ready to analyse the pasted text.';
        hint.classList.remove('danger');
      }
    });
  }

  function renderResult(data) {
    if (!data) {
      resultBox.innerHTML = '<div class="card ai-error"><strong>No answer came back.</strong><p class="caption">Try again.</p></div>';
      return;
    }
    var r = data.result || {};
    var ex = data.extraction || {};
    var err = data.error || null;
    var local = r.source === 'local';
    var html = '';

    if (err) {
      html += '<div class="card ai-error" style="margin-bottom:14px">' +
        '<div class="row" style="gap:10px;align-items:flex-start">' + icon('triangle-alert') +
        '<div><strong>The AI chain could not answer</strong>' +
        '<p style="margin:4px 0 0">' + esc(err.message || 'The AI provider refused the request.') + '</p>' +
        ((data.attempts || []).length ? '<p class="caption" style="margin:6px 0 0">Tried: ' + (data.attempts || []).map(function (a) { return esc(a.model) + (a.paid ? ' paid' : '') + ' (' + esc(a.code || 'failed') + ')'; }).join(' → ') + '</p>' : '') +
        '<p class="caption" style="margin:7px 0 0">Code: ' + esc(err.code || 'unknown') +
        (err.code === 'E_AI_LIMIT' ? ' · The free allowance is used up. Try again later, subscribe to OpenCode Go, or use another provider in AI settings.' : '') +
        '</p></div></div>' +
        (local ? '<p class="caption" style="margin:12px 0 0">Rakota still read the file locally. That result is shown below.</p>' : '') +
        '</div>';
    }

    if (!data.result) {
      resultBox.innerHTML = html;
      return;
    }

    html += '<section class="card ai-result" style="margin-bottom:16px">' +
      '<div class="row between" style="align-items:flex-start;gap:12px;margin-bottom:10px">' +
      '<div><h2 style="font-size:20px;margin-bottom:3px">' + esc(r.title || (data.file && data.file.name) || 'Analysis') + '</h2>' +
      '<p class="caption" style="margin:0">' + (local ? 'Local reading' : 'Read by ' + esc(data.model || 'AI')) +
      (Number(ex.pages_read) > 0
        ? ' · ' + Number(ex.pages_read) + ' page' + (Number(ex.pages_read) === 1 ? '' : 's') + ' from page ' + (Number(ex.start_page) || 1)
        : (Number(ex.chars) > 0 ? ' · ' + (Number(ex.chars) || 0).toLocaleString() + ' characters' : ' · image')) +
      ' · ' + ((Number(data.duration_ms) || 0) / 1000).toFixed(1) + 's</p></div>' +
      '<span class="badge ' + (local ? 'warning' : 'success') + '">' + (local ? 'Local only' : 'Big Pickle') + '</span>' +
      '</div>';

    var chips = [];
    if (r.course_code) chips.push(['Course', r.course_code]);
    if (r.subject_name) chips.push(['Subject', r.subject_name]);
    if (r.week !== null && r.week !== undefined && r.week !== '') chips.push(['Week', r.week]);
    if (r.document_type) chips.push(['Type', String(r.document_type).replace(/_/g, ' ')]);
    if (r.confidence !== null && r.confidence !== undefined) chips.push(['Confidence', Math.round(Number(r.confidence) * 100) + '%']);
    if (chips.length) {
      html += '<div class="ai-chips">';
      chips.forEach(function (c) { html += '<span><small>' + esc(c[0]) + '</small><strong>' + esc(c[1]) + '</strong></span>'; });
      html += '</div>';
    }

    if (data.suggested_name) {
      html += '<div class="ai-name"><small>Suggested file name</small><strong>' + esc(data.suggested_name) + '</strong><button class="btn tertiary sm" type="button" data-ai-copy-name>Copy name</button></div>';
    }

    if (r.summary) {
      html += '<div class="ai-summary"><span class="caption">What it is</span><p>' + esc(r.summary) + '</p></div>';
    }

    if (r.schedule && r.schedule.length) {
      html += '<div class="ai-block"><div class="row between"><h3>Class schedule</h3><span class="caption">' + r.schedule.length + ' row' + (r.schedule.length === 1 ? '' : 's') + '</span></div>' +
        '<div style="overflow:auto"><table class="data"><thead><tr><th>Day</th><th>Time</th><th>Subject</th><th>Code</th><th>Room</th><th>Type</th></tr></thead><tbody>';
      r.schedule.forEach(function (row) {
        html += '<tr><td><strong>' + esc(row.day) + '</strong></td><td class="mono">' + esc(row.start) + '–' + esc(row.end) + '</td><td>' + esc(row.subject) + '</td><td class="mono">' + esc(row.code || '—') + '</td><td>' + esc(row.room || '—') + '</td><td>' + esc(row.type || '—') + '</td></tr>';
      });
      html += '</tbody></table></div></div>';
    }

    if (r.key_points && r.key_points.length) {
      html += '<div class="ai-block"><h3>Key points</h3><ul class="ai-points">';
      r.key_points.forEach(function (p) { html += '<li>' + esc(p) + '</li>'; });
      html += '</ul></div>';
    }

    if (r.data_insights && r.data_insights.length) {
      html += '<div class="ai-block"><h3>Data findings</h3><div class="ai-insights">';
      r.data_insights.forEach(function (item) {
        html += '<div><small>' + esc(item.label || 'Finding') + '</small><strong>' + esc(item.value || '') + '</strong></div>';
      });
      html += '</div></div>';
    }

    if (r.warnings && r.warnings.length) {
      html += '<div class="ai-warnings"><strong>Please check</strong><ul>';
      r.warnings.forEach(function (w) { html += '<li>' + esc(w) + '</li>'; });
      html += '</ul></div>';
    }

    if (ex.note) {
      html += '<p class="caption" style="margin:12px 0 0">' + esc(ex.note) + '</p>';
    }

    if (ex.preview) {
      html += '<details class="ai-preview"><summary>What Rakota read</summary><pre>' + esc(ex.preview) + '</pre></details>';
    }

    html += '<div class="row ai-result-actions" style="gap:8px;flex-wrap:wrap;margin-top:14px">' +
      '<button class="btn secondary sm" type="button" data-ai-download>' + icon('download', 'sm') + 'Download JSON</button>' +
      '<button class="btn tertiary sm" type="button" data-ai-copy>' + icon('copy', 'sm') + 'Copy result</button>' +
      '</div></section>';

    resultBox.innerHTML = html;

    var download = resultBox.querySelector('[data-ai-download]');
    if (download) download.addEventListener('click', function () { downloadJson(data); });
    var copy = resultBox.querySelector('[data-ai-copy]');
    if (copy) copy.addEventListener('click', function () { copyJson(data); });
    var copyName = resultBox.querySelector('[data-ai-copy-name]');
    if (copyName) copyName.addEventListener('click', function () {
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(data.suggested_name).then(function () {
        if (window.ILMU && ILMU.toast) ILMU.toast('File name copied.', {});
      });
    });
  }

  function icon(name, cls) {
    return '<svg class="icon ' + (cls || '') + '" aria-hidden="true"><use href="/assets/icons/sprite.svg#i-' + name + '"></use></svg>';
  }

  function downloadJson(data) {
    var blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'ilmu-analysis-' + new Date().toISOString().slice(0, 10) + '.json';
    document.body.appendChild(a);
    a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
  }

  function copyJson(data) {
    var text = JSON.stringify(data, null, 2);
    var done = function () { if (window.ILMU && ILMU.toast) ILMU.toast('Result copied.', {}); };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () {});
    }
  }

  var startInput = document.getElementById('ai-start');
  var maxPages = document.getElementById('ai-max-pages');
  var windowHelp = document.getElementById('ai-window-help');
  document.querySelectorAll('[data-ai-window]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('[data-ai-window]').forEach(function (b) { b.classList.toggle('active', b === btn); });
      var kind = btn.getAttribute('data-ai-window');
      if (kind === 'first3') {
        if (startInput) startInput.value = '1';
        if (maxPages) maxPages.value = '3';
        if (windowHelp) windowHelp.textContent = 'Reads only pages 1–3. Best for short slide decks.';
      } else if (kind === 'all') {
        if (startInput) startInput.value = '1';
        if (maxPages) maxPages.value = '30';
        if (windowHelp) windowHelp.textContent = 'Reads from page 1 up to page 30.';
      } else {
        if (startInput) startInput.value = '3';
        if (maxPages) maxPages.value = '30';
        if (windowHelp) windowHelp.textContent = 'Skips the cover and starts at page 3.';
      }
    });
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var text = textBox ? textBox.value.trim() : '';
    if (!selected && text === '') {
      hint.textContent = 'Choose a file or paste some text first.';
      hint.classList.add('danger');
      if (window.ILMU && ILMU.toast) ILMU.toast('Choose a file or paste text first.', { type: 'error' });
      return;
    }
    if (runBtn) runBtn.disabled = true;
    resultBox.innerHTML = '';
    showProgress();
    if (window.ILMU && window.ILMU.bgTask) window.ILMU.bgTask.start('Analyzing with AI…');
    var fd = new FormData();
    fd.append('_csrf', csrf);
    var mode = (form.querySelector('input[name="mode"]:checked') || {}).value || 'auto';
    fd.append('mode', mode);
    fd.append('start_page', (document.getElementById('ai-start') || {}).value || '3');
    if (selected) fd.append('file', selected, selected.name);
    else fd.append('text', text);

    var xhr = new XMLHttpRequest();
    xhr.open('POST', '/admin/ai/analyze');
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-CSRF-Token', csrf);
    var ackTimer = null;

    xhr.upload.onprogress = function (ev) {
      if (!ev.lengthComputable) return;
      var pct = (ev.loaded / ev.total) * 45;
      setPct(pct, 'Uploading the file…', Math.round((ev.loaded / ev.total) * 100) + '% sent');
    };
    xhr.upload.onload = function () {
      if (window.ILMU && window.ILMU.bgTask) window.ILMU.bgTask.update('AI is reading and analyzing…');
      step(stepUpload, 'done');
      step(stepRead, 'active');
      setPct(55, 'Reading the pages…', 'Rakota is extracting the text locally.');
      ackTimer = setTimeout(function () {
        step(stepRead, 'done');
        step(stepThink, 'active');
        setPct(78, 'Big Pickle is thinking…', 'Looking for the course, week, schedule and key points.');
      }, 900);
    };
    xhr.onload = function () {
      if (ackTimer) clearTimeout(ackTimer);
      if (window.ILMU && window.ILMU.bgTask) window.ILMU.bgTask.done();
      if (runBtn) runBtn.disabled = false;
      var data = null;
      try { data = JSON.parse(xhr.responseText); } catch (err) {}
      if (xhr.status === 419) {
        finishProgress(false, 'Security token expired', 'Reload this page and try again.');
        resultBox.innerHTML = '<div class="card ai-error"><strong>Security token expired.</strong><p>Reload the page and try again.</p></div>';
        return;
      }
      if (!data) {
        finishProgress(false, 'No answer', 'The server did not return readable JSON.');
        resultBox.innerHTML = '<div class="card ai-error"><strong>The server did not answer properly.</strong><p class="caption">Reload and try again. If it keeps happening, check the app log.</p></div>';
        return;
      }
      finishProgress(!!data.ok, data.ok ? 'Done' : 'Finished with a problem', data.ok ? 'The analysis is ready below.' : 'The local reading is shown below.');
      renderResult(data);
      if (data.result) empty.hidden = true;
      resultBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
    xhr.onerror = function () {
      if (ackTimer) clearTimeout(ackTimer);
      if (window.ILMU && window.ILMU.bgTask) window.ILMU.bgTask.done();
      if (runBtn) runBtn.disabled = false;
      finishProgress(false, 'Connection failed', 'Check your internet and try again.');
      resultBox.innerHTML = '<div class="card ai-error"><strong>Could not reach the server.</strong><p class="caption">Check your connection and try again.</p></div>';
    };
    xhr.send(fd);
  });

  if (testBtn) {
    testBtn.addEventListener('click', function () {
      testBtn.disabled = true;
      var old = testOut.textContent;
      testOut.textContent = 'Testing the AI chain…';
      testOut.className = 'caption';
      if (window.ILMU && window.ILMU.bgTask) window.ILMU.bgTask.start('Testing the AI chain…');
      fetch('/admin/ai/test', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json' },
        body: new URLSearchParams({ _csrf: csrf })
      }).then(function (r) { return r.json(); }).then(function (data) {
        testBtn.disabled = false;
        if (window.ILMU && window.ILMU.bgTask) window.ILMU.bgTask.done();
        if (data.ok) {
          testOut.className = 'caption ai-ok';
          testOut.textContent = 'Working — ' + (data.model || 'Big Pickle') + ' replied in ' + ((Number(data.latency_ms) || 0) / 1000).toFixed(1) + 's.';
          setStatus('Working', 'success');
        } else {
          testOut.className = 'caption ai-bad';
          var tried = (data.attempts || []).map(function (a) { return a.model + (a.paid ? ' paid' : '') + ' (' + (a.code || 'failed') + ')'; }).join(' → ');
          testOut.textContent = (data.code ? data.code + ' · ' : '') + (data.message || 'The AI did not answer.') + (tried ? ' · ' + tried : '');
          if (data.code === 'E_AI_LIMIT') setStatus('Free limit reached', 'danger');
          else if (data.code === 'E_AI_AUTH' || data.code === 'E_AI_CREDITS') setStatus('Check AI settings', 'danger');
          else if (data.code === 'E_AI_OFF') setStatus('AI is off', 'warning');
          else setStatus('Test failed', 'warning');
        }
      }).catch(function () {
        testBtn.disabled = false;
        if (window.ILMU && window.ILMU.bgTask) window.ILMU.bgTask.done();
        testOut.className = 'caption ai-bad';
        testOut.textContent = old ? old + ' (test failed)' : 'Test failed. Check the connection.';
        setStatus('Test failed', 'warning');
      });
    });
  }
})();
