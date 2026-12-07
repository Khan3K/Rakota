(function () {
  'use strict';
  var panel = document.getElementById('tt-ai-retry');
  if (!panel) return;
  var form = document.getElementById('tt-paste-form');
  var btn = document.getElementById('tt-ai-retry-btn');
  var count = document.getElementById('tt-ai-count');
  if (!form || !btn) return;

  function submitAi() {
    var engine = form.querySelector('input[name="engine"]');
    if (!engine) {
      engine = document.createElement('input');
      engine.type = 'hidden';
      engine.name = 'engine';
      form.appendChild(engine);
    }
    engine.value = 'ai';
    form.submit();
  }

  // Bring the retry state into view after a failed AI run, above the sticky save bar.
  setTimeout(function () {
    if (panel.scrollIntoView) panel.scrollIntoView({ block: 'center', behavior: 'smooth' });
  }, 300);

  var left = 8;
  if (count) count.textContent = String(left);
  btn.disabled = true;
  var timer = setInterval(function () {
    left--;
    if (count) count.textContent = String(Math.max(0, left));
    if (left <= 0) {
      clearInterval(timer);
      btn.disabled = false;
      btn.textContent = 'Retry AI now';
    }
  }, 1000);
  btn.addEventListener('click', function () {
    clearInterval(timer);
    btn.disabled = true;
    if (count) count.textContent = '…';
    submitAi();
  });
})();
