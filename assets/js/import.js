(function () {
  'use strict';
  var list = document.getElementById('import-rows');
  var form = document.getElementById('import-form');
  var template = document.getElementById('import-row-template');
  var add = document.getElementById('add-import-row');
  if (!list) return;
  if (add && template) {
    add.addEventListener('click', function () {
      list.appendChild(template.content.cloneNode(true));
      var last = list.querySelector('.import-row:last-child input[name="subject_name[]"]');
      if (last) last.focus();
    });
  }
  if (form) {
    form.addEventListener('submit', function () {
      Array.prototype.slice.call(list.querySelectorAll('.import-row')).forEach(function (row) {
        var cb = row.querySelector('input[name="selected[]"]');
        var use = !cb || cb.checked;
        Array.prototype.slice.call(row.querySelectorAll('input, select')).forEach(function (el) {
          if (el !== cb) el.disabled = !use;
        });
      });
    });
  }
})();
