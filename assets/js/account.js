(function () {
  var btn = document.querySelector('[data-dbx-disconnect]');
  if (!btn) return;
  btn.addEventListener('click', function () {
    if (!window.confirm('Disconnect Dropbox? Rakota will stop syncing your photos.')) return;
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    fetch('/api/dropbox/disconnect', {
      method: 'POST',
      headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf },
      credentials: 'same-origin'
    }).then(function () { window.location.reload(); })
      .catch(function () { window.location.reload(); });
  });
})();
