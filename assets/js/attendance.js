(function () {
  'use strict';
  var tgl = document.getElementById('att-toggle');
  if (tgl) {
    tgl.addEventListener('click', function () {
      var on = tgl.getAttribute('data-on') !== '1';
      window.ILMU.post('/api/attendance/toggle', { on: on }).then(function () {
        window.location.reload();
      }).catch(function () { window.ILMU.toast('Could not toggle.', { type: 'error' }); });
    });
  }
  document.querySelectorAll('.att-mark').forEach(function (b) {
    b.addEventListener('click', function () {
      window.ILMU.post('/api/attendance/mark', {
        date: b.getAttribute('data-date'),
        subject_id: Number(b.getAttribute('data-subject')),
        status: b.getAttribute('data-status')
      }).then(function () { window.location.reload(); })
        .catch(function () { window.ILMU.toast('Could not save.', { type: 'error' }); });
    });
  });
})();
