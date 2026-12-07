(function () {
  'use strict';
  if (!document.querySelector('[data-sort-row]')) return;

  function rowOf(el) { return el.closest('[data-sort-row]'); }

  function setStatus(row, status) {
    var el = row.querySelector('[data-status]');
    if (!el) return;
    el.textContent = status === 'pending' ? 'Check this' : (status === 'wrong' ? 'Needs review' : 'Confirmed');
    el.className = 'badge ' + (status === 'pending' ? 'warn' : '');
    row.classList.toggle('is-pending', status === 'pending');
    var button = row.querySelector('[data-verify]');
    if (button) button.remove();
  }

  function setPlace(row, text) {
    var el = row.querySelector('[data-place]');
    if (el) {
      el.innerHTML = '<svg class="icon sm" aria-hidden="true"><use href="/assets/icons/sprite.svg#i-folder"></use></svg>';
      el.appendChild(document.createTextNode(' ' + text));
    }
  }

  document.addEventListener('click', function (e) {
    var verify = e.target.closest('[data-verify]');
    if (verify) {
      var row = rowOf(verify);
      if (!row) return;
      var status = verify.getAttribute('data-verify');
      row.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
      window.ILMU.post('/api/photo/' + encodeURIComponent(row.getAttribute('data-id')) + '/verify', { status: status }).then(function (res) {
        setStatus(row, status);
        if (status === 'wrong') setPlace(row, 'Needs review');
        var badge = document.querySelector('[data-pending-badge]');
        var n = document.querySelectorAll('[data-sort-row].is-pending').length;
        if (badge) {
          if (n <= 0) {
            badge.remove();
          } else {
            badge.textContent = n + ' file' + (n === 1 ? '' : 's') + ' need' + (n === 1 ? 's' : '') + ' a check';
          }
        }
        window.ILMU.toast(status === 'wrong' ? 'Moved to Needs review.' : 'Confirmed — nice.');
      }).catch(function (err) {
        window.ILMU.toast((err && err.message) || 'Could not update this file.', { type: 'error' });
      }).finally(function () {
        row.querySelectorAll('button').forEach(function (b) { b.disabled = false; });
      });
      return;
    }

    var move = e.target.closest('[data-move]');
    if (move) {
      var mrow = rowOf(move);
      if (!mrow) return;
      var target = mrow.querySelector('[data-move-target]');
      if (!target) return;
      var value = target.value;
      var bucket = 'review', subjectId = null, place = 'Needs review';
      if (value === 'personal') {
        bucket = 'personal'; place = 'Personal';
      } else if (value.indexOf('subject-') === 0) {
        bucket = 'subject'; subjectId = parseInt(value.slice(8), 10);
        place = target.options[target.selectedIndex] ? target.options[target.selectedIndex].text : 'Subject';
      }
      move.disabled = true;
      window.ILMU.post('/api/photos/move', {
        ids: [parseInt(mrow.getAttribute('data-id'), 10)],
        bucket: bucket,
        subject_id: subjectId
      }).then(function () {
        setPlace(mrow, place);
        setStatus(mrow, 'confirmed');
        window.ILMU.toast('Moved to ' + place + '.');
      }).catch(function (err) {
        window.ILMU.toast((err && err.message) || 'Could not move this file.', { type: 'error' });
      }).finally(function () { move.disabled = false; });
    }
  });
})();
