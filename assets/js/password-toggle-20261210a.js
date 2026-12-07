/* Adds a Show/Hide (eye) button to every password field.
   Self-contained so it works on login, register, admin login and settings. */
(function () {
  'use strict';

  var EYE = '<svg viewBox="0 0 24 24" aria-hidden="true" class="pw-eye"><path d="M2.2 12S5.8 5.2 12 5.2 21.8 12 21.8 12 18.2 18.8 12 18.8 2.2 12 2.2 12Z"/><circle cx="12" cy="12" r="3.1"/></svg>';
  var EYE_OFF = '<svg viewBox="0 0 24 24" aria-hidden="true" class="pw-eye-off"><path d="M2.2 12S5.8 5.2 12 5.2 21.8 12 21.8 12 18.2 18.8 12 18.8 2.2 12 2.2 12Z"/><circle cx="12" cy="12" r="3.1"/><path d="M3 3l18 18"/></svg>';

  function enhance(input) {
    if (!input || input.getAttribute('data-pw-ready') === '1') return;
    if (input.type !== 'password') return;
    input.setAttribute('data-pw-ready', '1');

    var wrap = document.createElement('span');
    wrap.className = 'pw-wrap';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'pw-toggle';
    btn.setAttribute('aria-label', 'Show password');
    btn.setAttribute('aria-pressed', 'false');
    btn.title = 'Show password';
    btn.innerHTML = EYE + EYE_OFF;

    btn.addEventListener('click', function () {
      var visible = input.type === 'text';
      input.type = visible ? 'password' : 'text';
      wrap.classList.toggle('is-visible', !visible);
      btn.setAttribute('aria-pressed', visible ? 'false' : 'true');
      var label = visible ? 'Show password' : 'Hide password';
      btn.setAttribute('aria-label', label);
      btn.title = label;
      try { input.focus({ preventScroll: true }); } catch (e) { input.focus(); }
    });

    wrap.appendChild(btn);
  }

  function run() {
    var inputs = document.querySelectorAll('input[type="password"]');
    for (var i = 0; i < inputs.length; i++) enhance(inputs[i]);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', run);
  } else {
    run();
  }
})();
