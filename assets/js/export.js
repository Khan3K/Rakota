(function () {
  'use strict';
  var form = document.getElementById('export-form');
  if (!form) return;
  var tree = document.getElementById('tree-preview');
  var estimate = document.getElementById('estimate-line');
  var dialog = null;
  var bar = document.getElementById('export-bar');
  var status = document.getElementById('export-status');
  var pendingKind = 'zip';
  var debounce = null;

  function options() {
    var fd = new FormData(form);
    var subjects = fd.getAll('subjects[]').map(Number);
    return {
      depth: Number(fd.get('depth') || 2),
      subjects: subjects,
      include_personal: fd.get('include_personal') === '1',
      include_review: fd.get('include_review') === '1',
      week_from: fd.get('week_from') || '',
      week_to: fd.get('week_to') || '',
      include_titles: fd.get('include_titles') === '1',
      include_library: fd.get('include_library') === '1',
      include_combined: fd.get('include_combined') === '1'
    };
  }
  function preview() {
    clearTimeout(debounce);
    debounce = setTimeout(function () {
      window.ILMU.post('/api/export/preview', options()).then(function (res) {
        if (tree && res.tree) tree.textContent = res.tree.join('\n');
        if (estimate && res.estimate_text) estimate.textContent = res.estimate_text;
      }).catch(function () {});
    }, 250);
  }
  form.addEventListener('change', preview);

  document.querySelectorAll('[data-export-kind]').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      pendingKind = btn.getAttribute('data-export-kind');
      var opts = options();
      opts.kind = pendingKind;
      if (!dialog) dialog = window.ILMU.dialog('export-progress');
      dialog.open();
      bar.style.width = '20%';
      status.textContent = 'Building the files…';
      window.ILMU.post('/api/export', opts).then(function (res) {
        bar.style.width = '100%';
        status.textContent = 'Your download is ready.';
        if (res.token) {
          setTimeout(function () { window.location.href = '/download/' + res.token; }, 250);
        }
      }).catch(function (err) {
        bar.style.width = '100%';
        bar.style.background = 'var(--danger)';
        status.textContent = err && err.payload && err.payload.error ? err.payload.error.message_key : 'The export could not be built.';
        window.ILMU.toast('The export could not be built. Try a smaller selection.', { type: 'error' });
      });
    });
  });

  // Feedback
  var rating = 0;
  document.querySelectorAll('[data-star]').forEach(function (b) {
    b.addEventListener('click', function () {
      rating = Number(b.getAttribute('data-star'));
      document.querySelectorAll('[data-star]').forEach(function (x) { x.setAttribute('aria-pressed', Number(x.getAttribute('data-star')) <= rating ? 'true' : 'false'); });
    });
  });
  var feedbackBtn = document.getElementById('feedback-submit');
  if (feedbackBtn) {
    feedbackBtn.addEventListener('click', function () {
      var fd = new FormData(form);
      var payload = {
        rating: rating,
        comment: (document.getElementById('feedback_comment') || {}).value || '',
        baseline_minutes: Number((document.getElementById('baseline_minutes') || {}).value || 0),
        weekly_use: fd.get('weekly_use') === null ? null : Number(fd.get('weekly_use'))
      };
      window.ILMU.post('/api/feedback', payload).then(function () {
        window.ILMU.toast('Thank you. Your feedback helps us report honest numbers.');
        feedbackBtn.disabled = true;
      }).catch(function () { window.ILMU.toast('Could not send feedback. Try again.', { type: 'error' }); });
    });
  }

  // Delete
  var delDialog = null;
  document.querySelectorAll('[data-open-delete]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!delDialog) delDialog = window.ILMU.dialog('delete-dialog');
      delDialog.open();
    });
  });
  document.querySelectorAll('[data-confirm-delete]').forEach(function (b) {
    b.addEventListener('click', function () {
      fetch('/api/session', { method: 'DELETE', headers: { 'Accept': 'application/json', 'X-CSRF-Token': window.ILMU.csrf }, credentials: 'same-origin' })
        .then(function () { window.location.href = '/?deleted=1'; })
        .catch(function () { window.ILMU.toast('Could not delete. Try again.', { type: 'error' }); });
    });
  });
})();
