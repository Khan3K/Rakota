(function () {
  'use strict';
  var input = document.getElementById('phone-files');
  if (!input) return;
  var tbody = document.querySelector('#phone-results tbody');
  var log = document.getElementById('phone-log');
  var bar = document.getElementById('phone-progress');
  var copy = document.getElementById('copy-results');
  var rows = [];
  function esc(v) { return v == null ? '' : String(v).replace(/[&<>"]/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]; }); }
  function dateString(d) {
    if (!(d instanceof Date) || isNaN(d.getTime())) return '';
    function p(n) { return String(n).padStart(2, '0'); }
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds());
  }
  input.addEventListener('change', function () {
    var files = Array.prototype.slice.call(input.files).slice(0, 5);
    tbody.innerHTML = '';
    rows = [];
    if (copy) copy.hidden = true;
    if (!files.length) return;
    if (bar) bar.style.width = '0%';
    var done = 0;
    files.forEach(function (file, index) {
      var exif = Promise.resolve({});
      if (window.exifr && window.exifr.parse) {
        exif = window.exifr.parse(file, { pick: ['DateTimeOriginal', 'OffsetTimeOriginal', 'Make', 'Model', 'Orientation'] }).catch(function () { return {}; });
      }
      var t0 = performance.now();
      var decode = false;
      var decodeErr = '';
      var compressed = null;
      var compress = Promise.resolve();
      if (window.createImageBitmap) {
        compress = createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bmp) {
          decode = true;
          var max = 1600;
          var scale = Math.min(1, max / Math.max(bmp.width, bmp.height));
          var w = Math.max(1, Math.round(bmp.width * scale));
          var h = Math.max(1, Math.round(bmp.height * scale));
          var canvas = document.createElement('canvas');
          canvas.width = w; canvas.height = h;
          canvas.getContext('2d').drawImage(bmp, 0, 0, w, h);
          if (bmp.close) bmp.close();
          return new Promise(function (resolve) {
            canvas.toBlob(function (blob) { compressed = blob; resolve(); }, 'image/jpeg', 0.82);
          });
        }).catch(function (e) { decodeErr = e && e.message ? e.message : 'decode failed'; });
      }
      Promise.all([exif, compress]).then(function (r) {
        var out = r[0] || {};
        var ms = Math.round(performance.now() - t0);
        var row = {
          index: index + 1,
          type: file.type || 'unknown',
          date: dateString(out.DateTimeOriginal),
          offset: out.OffsetTimeOriginal || '',
          makeModel: [out.Make, out.Model].filter(Boolean).join(' / '),
          orientation: out.Orientation == null ? '' : String(out.Orientation),
          decode: decode ? 'OK' : ('No' + (decodeErr ? ' · ' + decodeErr : '')),
          ms: ms,
          kb: compressed ? Math.round(compressed.size / 1024) : Math.round(file.size / 1024)
        };
        rows.push(row);
        var tr = document.createElement('tr');
        tr.innerHTML = '<td>' + row.index + '</td><td>' + esc(row.type) + '</td><td>' + esc(row.date) + '</td><td>' + esc(row.offset) + '</td><td>' + esc(row.makeModel) + '</td><td>' + esc(row.orientation) + '</td><td>' + esc(row.decode) + '</td><td class="r">' + row.ms + '</td><td class="r">' + row.kb + '</td>';
        tbody.appendChild(tr);
        done++;
        if (bar) bar.style.width = Math.round(done / files.length * 100) + '%';
        if (done === files.length) {
          if (copy) copy.hidden = false;
          if (log) {
            log.hidden = false;
            log.textContent = rows.map(function (x) { return [x.index, x.type, x.date, x.offset, x.makeModel, x.orientation, x.decode, x.ms + 'ms', x.kb + 'KB'].join(' | '); }).join('\n');
          }
        }
      });
    });
  });
  if (copy) {
    copy.addEventListener('click', function () {
      var text = rows.map(function (x) { return [x.index, x.type, x.date, x.offset, x.makeModel, x.orientation, x.decode, x.ms + 'ms', x.kb + 'KB'].join(' | '); }).join('\n');
      if (navigator.clipboard) navigator.clipboard.writeText(text);
    });
  }
})();
