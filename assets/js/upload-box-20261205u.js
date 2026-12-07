(function () {
  'use strict';
  function qs(s, r) { return (r || document).querySelector(s); }
  function qsa(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  qsa('.upload-box').forEach(function (box) {
    var drop = qs('.upload-drop', box);
    var input = qs('input[type="file"]', box);
    var count = qs('[data-file-count]', box);
    var button = qs('[data-upload-button]', box);
    if (!drop || !input) return;
    function setEnabled() {
      if (!button) return;
      var has = !!(input.files && input.files.length);
      button.disabled = !has;
      button.setAttribute('aria-disabled', has ? 'false' : 'true');
      button.title = has ? '' : 'Choose at least one photo first';
    }
    function show() {
      var files = input.files ? Array.prototype.slice.call(input.files) : [];
      var n = files.length;
      if (count) {
        var names = files.slice(0, 3).map(function (f) { return f.name; }).join(', ');
        count.textContent = n === 0
          ? 'No files selected'
          : n + (n === 1 ? ' file selected' : ' files selected') + (names ? ' · ' + names + (n > 3 ? '…' : '') : '');
        count.title = files.map(function (f) { return f.name; }).join('\n');
        if (n > 0) count.classList.remove('danger');
      }
      box.classList.toggle('has-files', n > 0);
      setEnabled();
      if (n > 0 && window.ILMU && window.ILMU.toast) {
        window.ILMU.toast('\u2713 ' + n + (n === 1 ? ' file' : ' files') + ' ready', {});
      }
    }
    input.addEventListener('click', function () {
      var onFocus = function () {
        setTimeout(function () {
          if (input.files && input.files.length) { window.removeEventListener('focus', onFocus); return; }
          if (count) {
            count.textContent = 'No files selected — tap the box to try again.';
            count.classList.add('danger');
          }
          window.removeEventListener('focus', onFocus);
        }, 450);
      };
      window.addEventListener('focus', onFocus);
      setTimeout(function () { window.removeEventListener('focus', onFocus); }, 30000);
    });
    input.addEventListener('change', show);
    setEnabled();
    ['dragenter', 'dragover'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) {
        if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') === -1) return;
        e.preventDefault();
        drop.classList.add('dragover');
      });
    });
    ['dragleave', 'drop'].forEach(function (ev) {
      drop.addEventListener(ev, function () { drop.classList.remove('dragover'); });
    });
    drop.addEventListener('drop', function (e) {
      if (!e.dataTransfer || !e.dataTransfer.files || !e.dataTransfer.files.length) return;
      e.preventDefault();
      try {
        var dt = new DataTransfer();
        Array.prototype.slice.call(e.dataTransfer.files).slice(0, 10).forEach(function (f) { dt.items.add(f); });
        input.files = dt.files;
        show();
      } catch (err) {
        // Older browsers cannot set input.files; clicking still works.
      }
    });
  });
})();
