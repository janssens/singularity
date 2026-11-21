/* Singularité — amélioration progressive : tout fonctionne sans JS. */
(function () {
  'use strict';
  var root = document.documentElement;

  // Thème clair / sombre (sinon : préférence système)
  var tb = document.querySelector('[data-theme-toggle]');
  if (tb) {
    tb.hidden = false;
    tb.addEventListener('click', function () {
      var cur = root.dataset.theme || (matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');
      var next = cur === 'light' ? 'dark' : 'light';
      root.dataset.theme = next;
      try { localStorage.setItem('theme', next); } catch (e) {}
    });
  }

  // Flèches du clavier : photo précédente / suivante
  document.addEventListener('keydown', function (e) {
    if (e.altKey || e.ctrlKey || e.metaKey || /INPUT|TEXTAREA|SELECT/.test((e.target || {}).tagName)) return;
    var a = document.querySelector('a[data-key="' + e.key + '"]');
    if (a) location.href = a.href;
  });

  // Like / suivre sans rechargement (connecté uniquement ; sinon le formulaire mène à la connexion)
  if (document.body.dataset.auth) {
    document.addEventListener('submit', function (e) {
      var f = e.target, kind = f.dataset.ajax;
      if (!kind || !window.fetch) return;
      e.preventDefault();
      var btn = f.querySelector('button');
      btn.disabled = true;
      fetch(f.action, { method: 'POST', body: new FormData(f), headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw r; return r.json(); })
        .then(function (d) {
          if (kind === 'like') {
            btn.classList.toggle('on', d.liked);
            btn.setAttribute('aria-pressed', d.liked);
            btn.querySelector('.heart').textContent = d.liked ? '♥' : '♡';
            btn.querySelector('.lbl').textContent = d.liked ? "Je n'aime plus" : "J'aime";
            btn.querySelector('[data-likes]').textContent = d.likes;
          } else {
            document.querySelectorAll('form[data-ajax=follow] button').forEach(function (b) {
              b.classList.toggle('on', d.following);
              b.textContent = d.following ? 'Abonné·e' : 'Suivre';
            });
          }
        })
        .catch(function () { f.submit(); })
        .finally(function () { btn.disabled = false; });
    });
  }

  // Molette verticale sur une ligne qui déborde : défilement horizontal.
  // Aux extrémités de la ligne, la page reprend le défilement vertical normal.
  document.addEventListener('wheel', function (e) {
    var row = e.target.closest && e.target.closest('.row');
    if (!row || e.ctrlKey || e.shiftKey || Math.abs(e.deltaY) <= Math.abs(e.deltaX)) return;
    var max = row.scrollWidth - row.clientWidth;
    if (max <= 0) return;
    var dy = e.deltaY * (e.deltaMode === 1 ? 16 : e.deltaMode === 2 ? row.clientWidth : 1);
    if ((dy < 0 && row.scrollLeft <= 0) || (dy > 0 && row.scrollLeft >= max - 1)) return;
    e.preventDefault();
    row.scrollLeft += dy;
  }, { passive: false });

  // Protection des photos : menu contextuel remplacé par une mention de droits d'auteur
  var menu = null, pressTimer = null;
  function closeMenu() { if (menu) { menu.remove(); menu = null; } }
  function openMenu(img, x, y) {
    closeMenu();
    menu = document.createElement('div');
    menu.className = 'droits';
    menu.setAttribute('role', 'tooltip');
    menu.textContent = 'Cette image n\u2019est pas libre de droits. Tous droits réservés à @' + img.dataset.auteur + '.';
    document.body.appendChild(menu);
    var r = menu.getBoundingClientRect();
    menu.style.left = Math.max(8, Math.min(x, innerWidth - r.width - 8)) + 'px';
    menu.style.top = Math.max(8, Math.min(y, innerHeight - r.height - 8)) + 'px';
  }
  function photo(t) { return t && t.closest && t.closest('img[data-auteur]'); }
  document.addEventListener('contextmenu', function (e) {
    var img = photo(e.target);
    if (!img) return;
    e.preventDefault();
    openMenu(img, e.clientX, e.clientY);
  });
  document.addEventListener('dragstart', function (e) { if (photo(e.target)) e.preventDefault(); });
  // Appui long sur écran tactile (iOS ne déclenche pas « contextmenu »)
  document.addEventListener('touchstart', function (e) {
    var img = photo(e.target);
    if (!img || e.touches.length !== 1) return;
    var t = e.touches[0];
    pressTimer = setTimeout(function () { openMenu(img, t.clientX, t.clientY); }, 550);
  }, { passive: true });
  ['touchend', 'touchmove', 'touchcancel'].forEach(function (ev) {
    document.addEventListener(ev, function () { clearTimeout(pressTimer); }, { passive: true });
  });
  ['click', 'scroll', 'resize', 'blur'].forEach(function (ev) { addEventListener(ev, closeMenu, true); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeMenu(); });

  // Confirmations
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-confirm]');
    if (b && !confirm(b.dataset.confirm)) e.preventDefault();
  });

  // PWA
  if ('serviceWorker' in navigator) {
    addEventListener('load', function () { navigator.serviceWorker.register('/sw.js').catch(function () {}); });
  }
})();
