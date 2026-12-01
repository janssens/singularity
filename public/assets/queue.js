/* File d'attente d'envoi hors ligne (IndexedDB), partagée entre la page et le service worker. */
var SGQueue = (function () {
  'use strict';
  function db() {
    return new Promise(function (res, rej) {
      var r = indexedDB.open('singularite', 1);
      r.onupgradeneeded = function () { r.result.createObjectStore('uploads', { keyPath: 'id', autoIncrement: true }); };
      r.onsuccess = function () { res(r.result); };
      r.onerror = function () { rej(r.error); };
    });
  }
  function tx(mode, fn) {
    return db().then(function (d) {
      return new Promise(function (res, rej) {
        var t = d.transaction('uploads', mode), out = fn(t.objectStore('uploads'));
        t.oncomplete = function () { res(out && out.result !== undefined ? out.result : out); };
        t.onerror = function () { rej(t.error); };
      });
    });
  }
  function add(item) { return tx('readwrite', function (s) { return s.add(item); }); }
  function all() { return tx('readonly', function (s) { return s.getAll(); }); }
  function del(id) { return tx('readwrite', function (s) { s.delete(id); }); }

  // Envoie les éléments en attente ; s'arrête à la première erreur réseau.
  function flush() {
    return all().then(function (items) {
      var sent = 0;
      return items.reduce(function (p, it) {
        return p.then(function () {
          var fd = new FormData();
          fd.append('photo', it.blob, it.name || 'photo.jpg');
          fd.append('titre', it.titre || '');
          if (it.jour) fd.append('jour', it.jour);
          fd.append('csrf', it.csrf || '');
          return fetch('/api/upload', { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (r) {
              // 2xx = publié/en file ; 422 = refusé définitivement : dans les deux cas on retire de la file
              if (r.ok || r.status === 422) { sent++; return del(it.id); }
              throw new Error('HTTP ' + r.status);
            });
        });
      }, Promise.resolve()).then(function () { return sent; }, function () { return sent; });
    });
  }
  return { add: add, all: all, del: del, flush: flush };
})();
if (typeof self !== 'undefined') self.SGQueue = SGQueue;
