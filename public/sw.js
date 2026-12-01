/* Service worker Singularité : cache des dernières images vues, pages hors ligne, file d'envoi. */
'use strict';
importScripts('/assets/queue.js?v=4');

var V = 'v4';
var STATIC = 'sg-static-' + V, PAGES = 'sg-pages-' + V, IMAGES = 'sg-img-' + V;
var MAX_IMAGES = 200, MAX_PAGES = 50;
var SHELL = ['/assets/style.css?v=4', '/assets/fonts/instrument-sans.woff2', '/assets/fonts/instrument-serif.woff2', '/assets/fonts/instrument-serif-italic.woff2', '/assets/app.js?v=3', '/assets/upload.js?v=4', '/assets/queue.js?v=4', '/pwa/icon.svg', '/offline.html'];

self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(STATIC).then(function (c) { return c.addAll(SHELL); }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k.indexOf(V) < 0; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});

function trim(name, max) {
  caches.open(name).then(function (c) {
    c.keys().then(function (keys) { if (keys.length > max) Promise.all(keys.slice(0, keys.length - max).map(function (k) { return c.delete(k); })); });
  });
}

self.addEventListener('fetch', function (e) {
  var req = e.request, url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== location.origin) return;
  if (url.pathname.indexOf('/api/') === 0 || url.pathname.indexOf('/v/') === 0 || url.pathname.indexOf('/admin') === 0) return;

  // Images : cache d'abord (identifiants uniques, contenu immuable)
  if (url.pathname.indexOf('/media/') === 0) {
    e.respondWith(caches.open(IMAGES).then(function (c) {
      return c.match(req).then(function (hit) {
        return hit || fetch(req).then(function (res) {
          if (res.ok) { c.put(req, res.clone()); trim(IMAGES, MAX_IMAGES); }
          return res;
        });
      });
    }));
    return;
  }

  // Pages : réseau d'abord, repli sur le cache puis sur la page hors ligne
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).then(function (res) {
      if (res.ok) { var copy = res.clone(); caches.open(PAGES).then(function (c) { c.put(req, copy); trim(PAGES, MAX_PAGES); }); }
      return res;
    }).catch(function () {
      return caches.match(req).then(function (hit) { return hit || caches.match('/offline.html'); });
    }));
    return;
  }

  // Ressources statiques
  e.respondWith(caches.match(req).then(function (hit) { return hit || fetch(req); }));
});

// Synchronisation en arrière-plan des envois hors ligne
self.addEventListener('sync', function (e) {
  if (e.tag === 'sg-upload') e.waitUntil(SGQueue.flush());
});
