/* Page « Publier » : aperçu, envoi en arrière-plan, file hors ligne. */
(function () {
  'use strict';
  var form = document.getElementById('upload');
  if (!form || !window.fetch || !window.indexedDB) return;
  var s = document.createElement('script');
  s.src = '/assets/queue.js?v=4';
  s.onload = init;
  document.head.appendChild(s);

  function init() {
    var status = form.querySelector('.status');
    var input = form.querySelector('input[type=file]');
    var prev = form.querySelector('.preview');
    var queueBox = document.querySelector('.queue');
    var jourSel = form.querySelector('select[name=jour]');
    var dateBox = form.querySelector('.autre-date');
    var MAX = 5 * 1024 * 1024;

    function jourChoisi() { return jourSel ? jourSel.value : ''; }

    // Après un envoi : le jour choisi est désormais occupé, on le retire du sélecteur.
    function resetJour() {
      if (jourSel) {
        var used = jourSel.value;
        if (used) {
          var opt = jourSel.querySelector('option[value="' + used + '"]');
          if (opt) opt.remove();
        }
        jourSel.value = '';
      }
      if (dateBox) dateBox.open = false;
    }

    input.addEventListener('change', function () {
      var f = input.files[0];
      status.textContent = '';
      if (!f) { prev.hidden = true; return; }
      if (f.type !== 'image/jpeg') status.textContent = 'Seul le format JPEG est accepté.';
      else if (f.size > MAX) status.textContent = 'Image trop lourde (5 Mo maximum).';
      prev.querySelector('img').src = URL.createObjectURL(f);
      prev.hidden = false;
    });

    function renderQueue() {
      SGQueue.all().then(function (items) {
        queueBox.hidden = !items.length;
        queueBox.querySelector('ul').innerHTML = '';
        items.forEach(function (it) {
          var li = document.createElement('li');
          var txt = (it.titre || 'Sans titre');
          if (it.jour) txt += ' — pour le ' + new Date(it.jour + 'T12:00').toLocaleDateString('fr-FR');
          li.textContent = txt + ' — ' + new Date(it.date).toLocaleString('fr-FR');
          queueBox.querySelector('ul').appendChild(li);
        });
      });
    }

    function sync() {
      if (!navigator.onLine) return;
      SGQueue.flush().then(function (n) {
        if (n) status.textContent = n + ' photo(s) en attente envoyée(s).';
        renderQueue();
      });
    }

    function enqueue(f, titre) {
      return SGQueue.add({ blob: f, name: f.name, titre: titre, csrf: form.csrf.value, date: Date.now(), jour: jourChoisi() }).then(function () {
        status.textContent = 'Hors ligne : la photo sera envoyée automatiquement au retour de la connexion.';
        resetJour(); form.reset(); prev.hidden = true;
        renderQueue();
        navigator.serviceWorker && navigator.serviceWorker.ready.then(function (r) { return r.sync && r.sync.register('sg-upload'); }).catch(function () {});
      });
    }

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var f = input.files[0];
      if (!f || f.type !== 'image/jpeg' || f.size > MAX) { status.textContent = 'Choisissez une photo JPEG de 5 Mo maximum.'; return; }
      var titre = form.titre.value;
      if (!navigator.onLine) { enqueue(f, titre); return; }
      status.textContent = 'Envoi…';
      fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
        .then(function (res) {
          if (res.ok) {
            status.innerHTML = '';
            var a = document.createElement('a');
            a.href = '/photo/' + res.d.id; a.textContent = res.d.message;
            status.appendChild(a);
            resetJour();
            form.reset(); prev.hidden = true;
          } else {
            status.textContent = res.d.error || 'Erreur.';
          }
        })
        .catch(function () { enqueue(f, titre); });
    });

    addEventListener('online', sync);
    renderQueue();
    sync();
  }
})();
