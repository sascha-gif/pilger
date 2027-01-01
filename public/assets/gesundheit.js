/* Die Gesundheitsseite: Essen eintragen und die Morgenpost einrichten.
 *
 * Eigene Datei, nicht tagebuch.js. Die Camino-Seite laedt ihr Skript ohnehin
 * schon, und dort hat beides nichts mehr zu suchen.
 */
(function () {
  'use strict';

  var API = 'api.php';
  var HEUTE = window.PILGER_HEUTE || new Date().toISOString().slice(0, 10);

  function sendeJson(nutzlast) {
    return fetch(API, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(nutzlast)
    }).then(function (r) {
      return r.json().catch(function () {
        throw new Error('Der Server hat keine lesbare Antwort geschickt (HTTP ' + r.status + ').');
      }).then(function (d) {
        if (!r.ok || d.ok === false) throw new Error(d.error || d.meldung || ('HTTP ' + r.status));
        return d;
      });
    }).catch(function (err) {
      if (err instanceof TypeError) throw new Error('Keine Verbindung.');
      throw err;
    });
  }

  /* ================= Die Uhr ============================================ */
  /* Der Abruf ist nur fuer zwischendurch — die Morgenpost holt um 6:40
     ohnehin selbst. Er kann ein paar Sekunden dauern, deshalb sagt der Knopf
     waehrenddessen, dass er laeuft, statt stumm dazustehen. */

  var holen = document.getElementById('gsdHolen');
  if (holen) {
    var hinweis = document.getElementById('gsdHolenHinweis');
    holen.addEventListener('click', function () {
      holen.disabled = true;
      var alt = holen.textContent;
      holen.textContent = 'Hole …';
      if (hinweis) hinweis.textContent = '';
      sendeJson({ action: 'gesundheit.holen' }).then(function (d) {
        if (hinweis) hinweis.textContent = d.meldung || 'Fertig.';
        /* Die Kacheln oben kommen vom Server — neu laden ist ehrlicher als
           sie hier aus der Antwort nachzubauen und dabei auseinanderzulaufen. */
        setTimeout(function () { location.reload(); }, 900);
      }).catch(function (err) {
        holen.disabled = false;
        holen.textContent = alt;
        if (hinweis) hinweis.textContent = err.message;
      });
    });
  }

  var verbinden = document.getElementById('gsdVerbinden');
  if (verbinden) {
    verbinden.addEventListener('click', function (e) {
      e.preventDefault();
      verbinden.textContent = 'Einen Moment …';
      sendeJson({ action: 'gesundheit.zugang' }).then(function (d) {
        if (d.url) { location.href = d.url; return; }
        verbinden.textContent = 'Mit Google verbinden';
        window.alert('Google hat keine Anmelde-Adresse geliefert.');
      }).catch(function (err) {
        verbinden.textContent = 'Mit Google verbinden';
        window.alert(err.message);
      });
    });
  }

  /* ================= Essen ============================================== */

  var essText  = document.getElementById('essText');
  var essZeit  = document.getElementById('essZeit');
  var essAdd   = document.getElementById('essAdd');
  var essListe = document.getElementById('essListe');
  var essStand = document.getElementById('essStand');
  var essSumme = document.getElementById('essSumme');

  function sag(text, fehler) {
    if (!essStand) return;
    essStand.textContent = text || '';
    essStand.classList.toggle('schief', !!fehler);
  }

  /* Die Summe kommt vom Server zurueck und wird hier nur hingeschrieben.
     Sie im Browser nachzurechnen hiesse, dieselbe Rechnung zweimal zu
     pflegen — und die zweite waere die, die niemand testet. */
  function malSumme(s) {
    if (!essSumme || !s) return;
    var zielK = Number(essSumme.dataset.zielKcal || 1700);
    var zielP = Number(essSumme.dataset.zielProtein || 145);
    var rest  = zielK - s.kcal;
    var breit = Math.max(0, Math.min(100, Math.round(s.kcal / zielK * 100)));

    essSumme.innerHTML =
      '<div class="summe-zahlen">' +
        '<div class="summe-gross"><b>' + s.kcal.toLocaleString('de-DE') + '</b>' +
        '<span>von ' + zielK.toLocaleString('de-DE') + ' kcal</span></div>' +
        '<div class="summe-balken"><i style="width:' + breit + '%"' +
          (s.kcal > zielK ? ' class="drueber"' : '') + '></i></div>' +
        '<p class="summe-rest">' +
          (rest >= 0
            ? 'noch <b>' + rest.toLocaleString('de-DE') + '</b> kcal'
            : '<b class="schief">' + (-rest).toLocaleString('de-DE') + ' kcal drüber</b>') +
          ' · Protein <b>' + s.protein_g + '</b>/' + zielP + ' g' +
          (s.offen > 0 ? ' · <b class="schief">' + s.offen + ' ohne Zahlen</b>' : '') +
        '</p>' +
      '</div>';
  }

  function eintragen() {
    var text = (essText.value || '').trim();
    if (!text) { essText.focus(); return; }

    essAdd.disabled = true;
    sag('Claude schätzt die Nährwerte …');

    sendeJson({
      action: 'essen.eintragen',
      text: text,
      tag: HEUTE,
      zeit: (essZeit && essZeit.value) || ''
    }).then(function (a) {
      essText.value = '';
      var leer = document.getElementById('essLeer');
      if (leer) leer.remove();
      /* Die Zeile kommt als fertiges HTML vom Server — dieselbe Datei, die
         auch beim Seitenaufbau benutzt wird. Zwei Fassungen derselben Zeile
         laufen auseinander, sobald jemand eine davon anfasst. */
      if (a.zeile_html && essListe) essListe.insertAdjacentHTML('beforeend', a.zeile_html);
      malSumme(a.summe);
      sag(a.eintrag && a.eintrag.kcal === null
        ? 'Eingetragen, aber ohne Zahlen — steht in der Zeile, woran es lag.'
        : 'Eingetragen.');
    }).catch(function (e) {
      sag(e.message, true);
    }).then(function () {
      essAdd.disabled = false;
      essText.focus();
    });
  }

  if (essAdd) essAdd.addEventListener('click', eintragen);
  if (essText) essText.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); eintragen(); }
  });

  /* Zahlen von Hand korrigieren und Zeilen loeschen. Ueber die Liste
     delegiert, damit nachgeschobene Zeilen ohne Zutun mitmachen. */
  if (essListe) {
    essListe.addEventListener('change', function (e) {
      var feld = e.target.closest('input[data-feld]');
      if (!feld) return;
      var zeile = feld.closest('.ess-zeile');
      var n = { action: 'essen.korrigieren', id: Number(zeile.dataset.id) };
      n[feld.dataset.feld] = feld.value === '' ? null : Number(feld.value);

      sendeJson(n).then(function (a) {
        malSumme(a.summe);
        zeile.querySelectorAll('.ess-wert').forEach(function (w) { w.classList.remove('ist-geschaetzt'); });
        var marke = zeile.querySelector('.ess-marke');
        if (marke) marke.remove();
        sag('Geändert.');
      }).catch(function (err) { sag(err.message, true); });
    });

    essListe.addEventListener('click', function (e) {
      if (!e.target.closest('.ess-weg')) return;
      var zeile = e.target.closest('.ess-zeile');
      if (!confirm('Diesen Eintrag löschen?')) return;
      sendeJson({ action: 'essen.loeschen', id: Number(zeile.dataset.id) })
        .then(function (a) { zeile.remove(); malSumme(a.summe); sag('Gelöscht.'); })
        .catch(function (err) { sag(err.message, true); });
    });
  }

  /* ================= Morgenpost ========================================= */
  /* Zwei Knoepfe: speichern und einmal wirklich verschicken. Die Probe ist
     wichtiger, als sie aussieht — ein Trockenlauf prueft das Postfach nicht,
     und ein Zeitgeber, der morgens um 6:40 stillschweigend scheitert, faellt
     erst auf, wenn man ihn vermisst. */
  var mpStand = document.getElementById('mpStand');

  function mpSag(text, fehler) {
    if (!mpStand) return;
    mpStand.textContent = text;
    mpStand.classList.toggle('schief', !!fehler);
  }

  function mpFelder() {
    var pass = (document.getElementById('mpPass') || {}).value || '';
    var n = {
      action: 'morgenpost.setzen',
      mail_host: (document.getElementById('mpHost') || {}).value || '',
      mail_port: (document.getElementById('mpPort') || {}).value || '587',
      mail_user: (document.getElementById('mpUser') || {}).value || '',
      mail_an: (document.getElementById('mpAn') || {}).value || '',
      morgenpost_an: (document.getElementById('mpAn1') || {}).checked ? '1' : '0'
    };
    /* Ein leeres Passwortfeld heisst „nicht angefasst", nicht „loeschen" —
       sonst loescht jedes Speichern das Passwort, weil das Feld aus gutem
       Grund nie vorbefuellt wird. */
    if (pass !== '') n.mail_pass = pass;
    return n;
  }

  var mpSpeichern = document.getElementById('mpSpeichern');
  if (mpSpeichern) {
    mpSpeichern.addEventListener('click', function () {
      mpSpeichern.disabled = true;
      mpSag('Wird gespeichert …');
      sendeJson(mpFelder())
        .then(function (a) {
          var st = a.stand || {};
          mpSag(st.bereit
            ? (st.an ? 'Gespeichert. Läuft täglich um 6:40.' : 'Gespeichert, aber ausgeschaltet.')
            : 'Gespeichert. Es fehlt noch: ' + (st.fehlt || []).join(', '), !st.bereit);
        })
        .catch(function (e) { mpSag(e.message, true); })
        .then(function () { mpSpeichern.disabled = false; });
    });
  }

  var mpProbe = document.getElementById('mpProbe');
  if (mpProbe) {
    mpProbe.addEventListener('click', function () {
      mpProbe.disabled = true;
      mpSag('Hole Daten, frage Claude, verschicke … das dauert einen Moment.');
      /* Erst speichern, dann probieren: sonst testet man die alten Daten und
         wundert sich, dass die Korrektur nichts geaendert hat. */
      sendeJson(mpFelder())
        .then(function () { return sendeJson({ action: 'morgenpost.probe' }); })
        .then(function (a) { mpSag('Verschickt an ' + (a.an || '') + ' — sieh ins Postfach.'); })
        .catch(function (e) { mpSag(e.message, true); })
        .then(function () { mpProbe.disabled = false; });
    });
  }

})();
