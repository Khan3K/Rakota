(function () {
  'use strict';
  var appScript = /\/assets\/js\/(app|theme|spa)\.js/;
  var cache = new Map();
  var CACHE_TTL = 30000;
  var navigating = false;
  var bar = null;

  function qs(s, r) { return (r || document).querySelector(s); }
  function qsa(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }

  function eligible(url) {
    if (!url || url.origin !== location.origin) return false;
    var p = url.pathname;
    if (url.searchParams.has('lang')) return false;
    if (p.indexOf('/admin') === 0 || p.indexOf('/auth/') === 0 || p.indexOf('/review') === 0 || p.indexOf('/export') === 0 || p.indexOf('/upload') === 0) return false;
    if (p.indexOf('/api/') === 0 || p.indexOf('/photo/') === 0 || p.indexOf('/download/') === 0) return false;
    return p === '/' || p === '/semester' || p === '/calendar' || p === '/timetable' || p === '/privacy' || p === '/phone-test' || p === '/attendance' || p === '/wallpapers' || p === '/sorting' || p === '/account' || p.indexOf('/folder/') === 0 || p.indexOf('/open/') === 0;
  }

  function loading(show) {
    if (!bar) {
      bar = document.createElement('div');
      bar.id = 'spa-bar';
      document.body.appendChild(bar);
    }
    bar.classList.toggle('show', !!show);
  }

  function cacheGet(url) {
    var item = cache.get(url);
    if (!item) return null;
    if (Date.now() - item.at > CACHE_TTL) {
      cache.delete(url);
      return null;
    }
    return item.html;
  }

  function cacheSet(url, html) {
    if (cache.size > 24) cache.delete(cache.keys().next().value);
    cache.set(url, { html: html, at: Date.now() });
  }

  async function fetchPage(url) {
    var skipCache = new URL(url, location.href).pathname.indexOf('/open/') === 0;
    var cached = skipCache ? null : cacheGet(url);
    if (cached) return { html: cached, finalUrl: url };
    var res = await fetch(url, {
      headers: { 'Accept': 'text/html', 'X-Rakota-SPA': '1' },
      credentials: 'same-origin'
    });
    if (!res.ok) throw new Error('HTTP ' + res.status);
    var html = await res.text();
    if (!skipCache) cacheSet(url, html);
    return { html: html, finalUrl: res.url || url };
  }

  function replaceFlash(doc) {
    qsa('.page-flash').forEach(function (el) { el.remove(); });
    var flash = doc.querySelector('.page-flash');
    if (flash && qs('#main')) qs('#main').before(flash);
  }

  function loadScripts(doc) {
    var scripts = qsa('script[src]', doc).filter(function (s) { return !appScript.test(s.getAttribute('src') || ''); });
    qsa('script[data-spa-script]').forEach(function (s) { s.remove(); });
    // Insert all page scripts at once. They download in parallel while still
    // executing in order because async=false preserves insertion order.
    scripts.forEach(function (srcEl) {
      var src = srcEl.getAttribute('src');
      var el = document.createElement('script');
      el.src = src;
      el.async = false;
      el.setAttribute('data-spa-script', '1');
      document.body.appendChild(el);
    });
  }

  function swap(doc, finalUrl, push) {
    var newMain = doc.querySelector('#main');
    var oldMain = qs('#main');
    if (!newMain || !oldMain) {
      location.href = finalUrl;
      return false;
    }
    var newHeader = doc.querySelector('header.topbar');
    var oldHeader = qs('header.topbar');
    if (newHeader && oldHeader) oldHeader.replaceWith(newHeader);
    newMain.classList.add('spa-in');
    newMain.setAttribute('tabindex', '-1');
    oldMain.replaceWith(newMain);
    setTimeout(function () { newMain.classList.remove('spa-in'); }, 260);
    qsa('body > .scrim, body > .dialog, body > .sheet, body > template').forEach(function (el) { el.remove(); });
    var toast = qs('#toast-wrap');
    qsa('body > .scrim, body > .dialog, body > .sheet, body > template', doc).forEach(function (el) {
      if (toast) document.body.insertBefore(el, toast); else document.body.appendChild(el);
    });
    replaceFlash(doc);
    document.documentElement.style.overflow = '';
    document.title = doc.title;
    window.__ilmuDirty = false;
    if (push) history.pushState({ spa: true }, '', finalUrl);
    loadScripts(doc);
    window.ILMU && window.ILMU.refresh && window.ILMU.refresh();
    newMain.focus({ preventScroll: true });
    document.dispatchEvent(new CustomEvent('ilmu:page'));
    var hash = new URL(finalUrl).hash;
    if (hash && qs(hash)) {
      setTimeout(function () { qs(hash).scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 40);
    } else {
      window.scrollTo(0, 0);
    }
    return true;
  }

  async function navigate(url, push) {
    if (navigating) return;
    if (window.__ilmuDirty && !window.confirm('You have unsaved timetable changes. Leave without saving?')) return;
    navigating = true;
    loading(true);
    try {
      var inputUrl = new URL(url, location.href);
      if (inputUrl.pathname.indexOf('/open/') === 0) cache.clear();
      var result = await fetchPage(url);
      var doc = new DOMParser().parseFromString(result.html, 'text/html');
      var token = doc.querySelector('meta[name="csrf-token"]');
      if (token && window.ILMU && window.ILMU.setCsrf) window.ILMU.setCsrf(token.getAttribute('content') || '');
      var finalUrl = result.finalUrl || url;
      if (inputUrl.hash) {
        var withHash = new URL(finalUrl);
        withHash.hash = inputUrl.hash;
        finalUrl = withHash.href;
      }
      var run = function () { return swap(doc, finalUrl, push !== false); };
      if (document.startViewTransition && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        await document.startViewTransition(run).finished;
      } else {
        run();
      }
    } catch (e) {
      location.href = url;
    } finally {
      navigating = false;
      setTimeout(function () { loading(false); }, 180);
    }
  }

  function prefetch(url) {
    if (!eligible(url) || url.pathname.indexOf('/open/') === 0 || cache.has(url.href)) return;
    fetchPage(url.href).catch(function () {});
  }

  function prefetchLink(a) {
    if (!a || document.body.classList.contains('is-uploading')) return;
    try {
      var url = new URL(a.getAttribute('href'), location.href);
      if (eligible(url)) prefetch(url);
    } catch (err) {}
  }

  function warmLinks() {
    if (document.body.classList.contains('is-uploading')) return;
    var links = qsa('header.topbar a[href], .home-upload-cta[href], .home-folder-links a[href], .home-step[href], .folder-card[href], .semester-card[href], .topbar-nav a[href], [data-scroll-folder]').slice(0, 8);
    links.forEach(function (a) { prefetchLink(a); });
  }

  if (window.ILMU) {
    window.ILMU.spaClear = function () { cache.clear(); };
  }

  document.addEventListener('click', function (e) {
    if (!eligible(new URL(location.href))) return;
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var a = e.target.closest('a[href]');
    if (!a || a.target || a.hasAttribute('download') || a.hasAttribute('data-no-spa')) return;
    var href = a.getAttribute('href');
    if (!href || href.charAt(0) === '#') return;
    var url;
    try { url = new URL(href, location.href); } catch (err) { return; }
    if (!eligible(url)) return;
    e.preventDefault();
    navigate(url.href, true);
  });

  document.addEventListener('submit', function (e) {
    if (e.defaultPrevented) return;
    if (!eligible(new URL(location.href))) return;
    var form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'get') return;
    if ((form.getAttribute('enctype') || '').toLowerCase() === 'multipart/form-data') return;
    var action = new URL(form.getAttribute('action') || location.href, location.href);
    if (!eligible(action)) return;
    try {
      var params = new URLSearchParams();
      new FormData(form).forEach(function (value, key) { if (typeof value === 'string') params.append(key, value); });
      action.search = params.toString();
      e.preventDefault();
      navigate(action.href, true);
    } catch (err) {}
  });

  document.addEventListener('pointerenter', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a) return;
    try {
      var url = new URL(a.getAttribute('href'), location.href);
      if (eligible(url)) prefetch(url);
    } catch (err) {}
  }, true);

  function prefetchFromEvent(e) {
    if (e.pointerType === 'mouse') return;
    var a = e.target.closest && e.target.closest('a[href]');
    if (a) prefetchLink(a);
  }
  document.addEventListener('pointerdown', prefetchFromEvent, true);
  document.addEventListener('touchstart', prefetchFromEvent, { capture: true, passive: true });

  setTimeout(warmLinks, 900);
  document.addEventListener('ilmu:page', function () { setTimeout(warmLinks, 900); });

  window.addEventListener('popstate', function () {
    var url;
    try { url = new URL(location.href); } catch (e) { return; }
    if (!eligible(url)) { location.reload(); return; }
    navigate(location.href, false);
  });

  history.replaceState({ spa: true }, '', location.href);
})();
