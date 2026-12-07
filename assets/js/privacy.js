(function () {
  'use strict';
  var dlg = null;
  document.querySelectorAll('[data-open-delete]').forEach(function (b) {
    b.addEventListener('click', function () { if (!dlg) dlg = window.ILMU.dialog('delete-dialog'); dlg.open(); });
  });
  document.querySelectorAll('[data-confirm-delete]').forEach(function (b) {
    b.addEventListener('click', function () {
      fetch('/api/session', { method: 'DELETE', headers: { 'Accept': 'application/json', 'X-CSRF-Token': window.ILMU.csrf }, credentials: 'same-origin' })
        .then(function () { window.location.href = '/?deleted=1'; });
    });
  });
})();
