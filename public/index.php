<?php
/**
 * pilger.milsh.com — Camino Portugués da Costa 2026
 * Dynamische Fassung des Masterplans: jeder Inhalt kommt aus der Datenbank,
 * Häkchen, Beträge und Gewichte werden dort auch wieder gespeichert.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

/* ---- Tür: ohne Anmeldung geht es hier nicht weiter ---------------------- */
require APP_ROOT . '/src/gate.php';

$locked = !may_write();

/* ---- Daten laden -------------------------------------------------------- */
$s         = $repo->settings();
$hero      = $repo->heroFacts();
$profile   = $repo->profileFacts();
$travel    = $repo->travelCards();
$ankunft   = $repo->planSteps('ankunft');
$ziel      = $repo->planSteps('ziel');
$stages    = $repo->stages();
$betten    = $repo->unterkuenfte();
/* Steht hier eine Marke, ist das Journal für die Familie freigegeben. */
$journalToken = (string) ($db->value('SELECT svalue FROM settings WHERE skey = ?', ['journal_token']) ?? '');
$packCats  = $repo->packList();
$progress  = $repo->packProgress();
$tagebuch  = new Tagebuch($db, $repo);
$eintraege = $tagebuch->eintraege();
$alleFotos = $tagebuch->fotos();
$kann      = $tagebuch->faehigkeiten();
$healthTage = (new Gesundheit($db))->tage();
$weg       = $repo->wegProgress();
$stempel   = $repo->stempelProgress();
$stempelOrte = $repo->stempelOrte();

$stagesOffen    = count(array_filter($stages, static fn ($s) => !(int) $s['done']));
$stagesErledigt = count($stages) - $stagesOffen;
$costs     = $repo->costItems();
$costTotal = $repo->costTotal();
$notes     = $repo->notes();

/* Wo steht er gerade? Die Karte hatte bisher einen gelben Punkt auf Porto und
   sonst zwoelf gleiche — am fuenften Tag sah sie deshalb aus wie am ersten.

   Vier Staende, und jeder sagt etwas anderes:
     fertig  — abgehakt, das ist gelaufen
     heute   — der Tag von heute faellt in diese Etappe
     vorbei  — das Datum ist durch, das Haekchen fehlt. Das kann heissen: noch
               nicht abgehakt, oder einen Tag hinterher. Beides gehoert gesagt
               und nicht stillschweigend zu „fertig" geschlagen — an den
               Haekchen haengen die Stempel.
     offen   — kommt noch */
$heuteIso = date('Y-m-d');

/* Der Stand allein nach dem Kalender — ohne das Häkchen. Er geht mit an den
   Browser, damit ein Haken, der dort gesetzt oder wieder weggenommen wird,
   den Punkt sofort umfärben kann, ohne die Seite neu zu laden. */
$standNachDatum = static function (array $r) use ($heuteIso): string {
    $bis = (string) ($r['date_iso'] ?? '');
    $von = (string) ($r['date_from'] ?? '') ?: $bis;
    if ($bis === '') {
        return 'offen';
    }
    if ($heuteIso >= $von && $heuteIso <= $bis) {
        return 'heute';
    }
    return $heuteIso > $bis ? 'vorbei' : 'offen';
};

/* Die Etappe von heute — für den Sprung in der Kopfleiste. Gibt es keine
   (vor dem 17.09., nach dem 01.10.), bleibt der Knopf weg statt ins Leere zu
   zeigen. */
$heuteStage = null;
foreach ($stages as $st) {
    if ($standNachDatum($st) === 'heute') {
        $heuteStage = (int) $st['id'];
        break;
    }
}

$mapStops = $repo->mapStops();
$mapPayload = [
    'center' => array_map('floatval', explode(',', $s['map_center'] ?? '42.0,-8.72')),
    'zoom'   => (int) ($s['map_zoom'] ?? 8),
    'stops'  => array_map(static fn ($r) => [
        'id'  => (int) $r['id'],
        'n'   => $r['n'],
        'e'   => $r['e'],
        'm'   => $r['m'],
        'lat' => (float) $r['lat'],
        'lng' => (float) $r['lng'],
        'hub' => (int) $r['hub'],
        'st'  => (int) $r['done'] === 1 ? 'fertig' : $standNachDatum($r),
        'sz'  => $standNachDatum($r),
    ], $mapStops),
    'routes' => array_map(static fn ($r) => [
        'name'   => $r['name'],
        'color'  => $r['color'],
        'weight' => (int) $r['weight'],
        'dashed' => (int) $r['dashed'],
        'points' => $r['points'],
    ], $repo->mapRoutes()),
];

$shellPath = 'M50 6c2 0 3 2 4 6 1-3 3-4 5-3 1 1 1 4 0 8 2-2 4-2 5 0 1 2 0 5-2 8 3-1 5 0 5 2 1 3-2 6-5 8 11 4 20 14 23 27 1 4-2 8-6 8H16c-4 0-7-4-6-8 3-13 12-23 23-27-3-2-6-5-5-8 0-2 2-3 5-2-2-3-3-6-2-8 1-2 3-2 5 0-1-4-1-7 0-8 2-1 4 0 5 3 1-4 2-6 4-6z';
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="light only">
<meta name="robots" content="noindex, nofollow">
<title><?= h($s['title'] ?? 'Camino Portugués 2026 — Masterplan') ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600;9..144,900&family=Public+Sans:wght@400;500;600;700&family=Spline+Sans+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="assets/app.css?v=<?= h((string) @filemtime(__DIR__ . '/assets/app.css')) ?>">
</head>
<body<?= $locked ? ' data-readonly' : '' ?>>

<div class="lockbar">
  <div class="wrap">
    <span class="who">Angemeldet — die Seite ist für alle anderen zu.</span>
    <span class="netz" id="netz" hidden>offline — Eingaben werden gemerkt</span>
    <?php if (!$auth->fromEnv()): ?>
      <details class="pwchg">
        <summary><?= $auth->istCode() ? 'Code ändern' : 'Code festlegen' ?></summary>
        <form method="post" autocomplete="off">
          <input type="password" name="neu" placeholder="neuer Code" inputmode="numeric"
                 pattern="[0-9]*" minlength="<?= Auth::CODE_LEN ?>" maxlength="<?= Auth::CODE_LEN ?>"
                 required autocomplete="new-password">
          <input type="password" name="wiederholung" placeholder="noch einmal" inputmode="numeric"
                 pattern="[0-9]*" minlength="<?= Auth::CODE_LEN ?>" maxlength="<?= Auth::CODE_LEN ?>"
                 required autocomplete="new-password">
          <button type="submit" name="passwort_aendern" value="1">Speichern</button>
          <?php if (isset($gateError) && $gateError): ?><span class="msg"><?= h($gateError) ?></span><?php endif; ?>
          <?php if (isset($_GET['geaendert'])): ?><span class="msg ok">Code gespeichert.</span><?php endif; ?>
          <?php if (!$auth->istCode()): ?><span class="msg">Noch ein Passwort — <?= Auth::CODE_LEN ?> Ziffern setzen, dann reicht der Ziffernblock.</span><?php endif; ?>
        </form>
      </details>
    <?php endif; ?>
    <form method="post" class="ab"><button type="submit" name="abmelden" value="1">Abmelden</button></form>
  </div>
</div>

<header class="hero">
  <svg class="bigshell" viewBox="0 0 100 100" aria-hidden="true"><path fill="#f4b400" d="<?= $shellPath ?>"/></svg>
  <div class="wrap">
    <svg class="shell" viewBox="0 0 100 100" aria-hidden="true"><path fill="#f4b400" d="<?= $shellPath ?>"/><g stroke="#232a2e" stroke-width="1.4" fill="none" opacity=".5"><path d="M50 30v50M38 33 30 78M62 33l8 45M28 42 18 76M72 42l10 34"/></g></svg>
    <div class="eyebrow"><?= h($s['eyebrow'] ?? '') ?></div>
    <h1><?= h($s['h1_top'] ?? '') ?><br><em><?= h($s['h1_em'] ?? '') ?></em></h1>
    <div class="route"><?= str_replace('→', '<span class="arrow">&rarr;</span>', h($s['route'] ?? '')) ?></div>
    <div class="facts">
      <?php foreach ($hero as $f): ?>
        <div class="fact">
          <div class="n<?= $f['mono'] ? ' mono' : '' ?>"><?= h($f['number']) ?></div>
          <div class="l"><?= h($f['label']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</header>

<nav class="toc">
  <div class="wrap">
    <?php if ($heuteStage !== null): ?>
      <?php /* Ganz vorn und hervorgehoben: unterwegs wird die Seite im Gehen
               aufgemacht, und dann zählt nur die Etappe von heute. */ ?>
      <a class="jetzt" href="#heute" data-heute>Heute</a>
    <?php endif; ?>
    <a href="#profil">01 · Profil</a>
    <a href="#anreise">02 · Anreise</a>
    <a href="#ankunft">03 · Ankunft</a>
    <a href="#etappen">04 · Etappen</a>
    <a href="#packliste">05 · Packliste</a>
    <a href="#kosten">06 · Kosten</a>
    <a href="#tagebuch">07 · Tagebuch</a>
  </div>
</nav>

<section id="profil">
  <div class="wrap reveal">
    <details class="block" data-block="profil">
      <summary><div class="sec-head"><div class="sec-num">01</div><h2>Profil &amp; Basis<small>Ausgangslage und Trainingsrahmen</small></h2></div></summary>
      <div class="block-inhalt">
    <div class="grid">
      <?php foreach ($profile as $p): ?>
        <div class="cell">
          <div class="k"><?= h($p['label']) ?></div>
          <div class="v"><?= h($p['value']) ?><?php if ($p['sub']): ?> <span><?= h($p['sub']) ?></span><?php endif; ?></div>
        </div>
      <?php endforeach; ?>
    </div>
      </div>
    </details>
  </div>
</section>

<section id="anreise">
  <div class="wrap reveal">
    <details class="block" data-block="anreise">
      <summary><div class="sec-head"><div class="sec-num">02</div><h2>Anreise &amp; Logistik<small>17.09. – 01.10.2026 · ab/an Frankfurt Main (FRA)</small></h2></div></summary>
      <div class="block-inhalt">
    <div class="flight">
      <?php foreach ($travel as $t): ?>
        <div class="fcard">
          <div class="ftag<?= $t['tag_ok'] ? ' ok' : '' ?>"><?= h($t['tag']) ?></div>
          <div class="froute<?= $t['route_small'] ? ' small' : '' ?>">
            <?= str_replace('→', '<span class="ar">&rarr;</span>', h($t['route'])) ?>
          </div>
          <div class="fmeta"><?= rich($t['meta']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
      </div>
    </details>
  </div>
</section>

<section id="ankunft">
  <div class="wrap reveal">
    <details class="block" data-block="ankunft">
      <summary><div class="sec-head"><div class="sec-num">03</div><h2>Ankunft &amp; Heimreise<small>Was an den beiden Enden konkret zu tun ist — Schritt für Schritt</small></h2></div></summary>
      <div class="block-inhalt">

    <h3 class="phase-head">Porto — ankommen und startklar werden</h3>
    <div class="day">
      <?php /* `$schritt`, nicht `$s`: `$s` sind die Einstellungen, und eine
               Schleife darüber macht sie für den Rest der Seite kaputt. */ ?>
      <?php foreach ($ankunft as $schritt): ?>
        <div class="slot<?= $schritt['accent'] ? ' acc' : '' ?>">
          <time><?= h($schritt['time_label']) ?></time>
          <div class="txt">
            <span class="step-title"><?= h($schritt['title']) ?></span>
            <?php if ($schritt['body']): ?><span class="step-body"><?= rich($schritt['body']) ?></span><?php endif; ?>
            <?php if ($schritt['note']): ?><span class="step-note"><?= rich($schritt['note']) ?></span><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <h3 class="phase-head">Santiago — ankommen und heimreisen</h3>
    <div class="day">
      <?php /* `$schritt`, nicht `$s`: `$s` sind die Einstellungen, und eine
               Schleife darüber macht sie für den Rest der Seite kaputt. */ ?>
      <?php foreach ($ziel as $schritt): ?>
        <div class="slot<?= $schritt['accent'] ? ' acc' : '' ?>">
          <time><?= h($schritt['time_label']) ?></time>
          <div class="txt">
            <span class="step-title"><?= h($schritt['title']) ?></span>
            <?php if ($schritt['body']): ?><span class="step-body"><?= rich($schritt['body']) ?></span><?php endif; ?>
            <?php if ($schritt['note']): ?><span class="step-note"><?= rich($schritt['note']) ?></span><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="pl-note" style="margin-top:26px;margin-bottom:0">
      <b>Stand August 2026.</b> Fahrpreise und Fahrpläne ändern sich — Metro-Ticket und Flughafenbus
      kurz vor dem Abflug noch einmal prüfen. Die Wege und Adressen bleiben.
    </div>
      </div>
    </details>
  </div>
</section>

<section id="etappen">
  <div class="wrap reveal">
    <details class="block" data-block="etappen">
      <summary><div class="sec-head"><div class="sec-num">04</div><h2>Etappen &amp; Unterkünfte<small>Budget-Ausrichtung · ohne Gepäcktransport · Booking-Links nach Preis sortiert (live prüfen, Sept. schwankt)</small></h2></div></summary>
      <div class="block-inhalt">

    <div class="mapwrap reveal">
      <div id="map"></div>
      <?php
        /* Nur zeigen, was es auch gibt. Vor der Abreise ist nichts geschafft,
           und „Datum vorbei, nicht abgehakt" ist hoffentlich meistens leer. */
        $mapStaende = array_count_values(array_column($mapPayload['stops'], 'st'));
      ?>
      <div class="maplegend">
        <?php if (!empty($mapStaende['heute'])): ?>
          <span><i class="dot" style="background:#f4b400;border:2px solid #232a2e"></i> heute</span>
        <?php endif; ?>
        <?php if (!empty($mapStaende['fertig'])): ?>
          <span><i class="dot" style="background:#2e7d32"></i> geschafft</span>
        <?php endif; ?>
        <?php if (!empty($mapStaende['vorbei'])): ?>
          <span><i class="dot" style="background:#a4341f"></i> vorbei, nicht abgehakt</span>
        <?php endif; ?>
        <span><i class="dot" style="background:#232a2e"></i> kommt noch</span>
        <?php foreach ($mapPayload['routes'] as $r): ?>
          <span><i style="background:<?= h($r['color']) ?><?= $r['dashed'] ? ';height:0;border-top:3px dashed ' . h($r['color']) : '' ?>"></i> <?= h($r['name']) ?></span>
        <?php endforeach; ?>
      </div>
      <p style="font-family:'Spline Sans Mono',monospace;font-size:11px;color:var(--stone);margin-top:8px">
        Von Porto bis Caminha die Senda Litoral am Atlantik, über den Minho nach Spanien, dann die
        galicische Küste bis Vigo. Ab Pontevedra geht es landeinwärts nach Santiago.
      </p>

      <?php if (!$locked): ?>
        <?php $hatGpx = $repo->hatGpxRoute(); ?>
        <?php /* Die Linie oben ist eine Kette aus Geraden zwischen nachgeschlagenen
                 Orten. Eine echte Aufzeichnung macht daraus den Weg, wie er wirklich
                 laeuft — und die kann nur von aussen kommen. */ ?>
        <details class="gpxbox">
          <summary><?= $hatGpx ? 'Weg kommt aus einer GPX-Datei' : 'Weg genauer machen — GPX hochladen' ?></summary>
          <div class="gpxinhalt">
            <?php if ($hatGpx): ?>
              <p>Die Karte zeichnet gerade einen <b>hochgeladenen Track</b>. Eine neue Datei
                 ersetzt ihn.</p>
            <?php else: ?>
              <p>Die Linie auf der Karte sind <b>35 Stützpunkte</b> mit Geraden dazwischen —
                 nah dran, aber nicht der markierte Weg. Lade eine <b>GPX-Datei</b> hoch
                 (Gronze, Wikiloc, deine Wander-App, eine eigene Aufzeichnung), dann zeichnet
                 die Karte den echten Verlauf. Sie wird beim Annehmen ausgedünnt, große
                 Dateien sind also kein Problem.</p>
            <?php endif; ?>
            <div class="gpxreihe">
              <label class="tb-mini datei">
                GPX auswählen
                <input type="file" id="gpxDatei" accept=".gpx,application/gpx+xml,application/xml,text/xml" hidden>
              </label>
              <?php if ($hatGpx): ?>
                <button type="button" class="tb-mini" id="gpxWeg">Track entfernen</button>
              <?php endif; ?>
              <span class="gpxmeldung" id="gpxMeldung"></span>
            </div>
          </div>
        </details>
      <?php endif; ?>
    </div>

    <div class="weg reveal">
      <div class="wegkopf">
        <span class="wegtitel">Auf dem Weg</span>
        <span class="wegzahl" id="wegZahl">
          <b><?= h(num_attr($weg['gelaufen'])) ?></b> von <?= h(num_attr($weg['gesamt'])) ?> km
          · noch <span id="wegRest"><?= h(num_attr($weg['rest'])) ?></span> km
        </span>
      </div>
      <span class="wegbalken"><i id="wegBalken" style="width:<?= (int) $weg['prozent'] ?>%"></i></span>
      <div class="wegfuss">
        <span id="wegEtappen"><?= (int) $weg['etappen'] ?> von <?= (int) $weg['etappen_gesamt'] ?> Etappen gelaufen</span>
        <span class="stempelzahl<?= $stempel['fehlt'] > 0 ? ' fehlt' : '' ?>" id="stempelZahl">
          <?= (int) $stempel['da'] ?> / <?= (int) $stempel['noetig'] ?> Stempel<?= $stempel['fehlt'] > 0 ? ' · ' . (int) $stempel['fehlt'] . ' fehlen' : '' ?>
        </span>
      </div>
    </div>

    <?php if (isset($notes['stage_zimmer'])): ?>
      <?php /* Steht ueber den Etappen, nicht an jedem Knopf: die Regel gilt
               fuer alle zwoelf, und zwoelfmal derselbe Satz liest niemand. */ ?>
      <div class="pl-note" style="margin:22px 0 0"><?= rich($notes['stage_zimmer']) ?></div>
    <?php endif; ?>

    <div class="tabs" data-tabs="etappen">
      <button type="button" class="tab is-on" data-tab="offen">Offen <i id="tabEtappenOffen"><?= $stagesOffen ?></i></button>
      <button type="button" class="tab" data-tab="erledigt">Erledigt <i id="tabEtappenErledigt"><?= $stagesErledigt ?></i></button>
    </div>

    <div class="stages" data-tabgruppe="etappen" data-show="offen">
    <?php foreach ($stages as $st): ?>
      <?php
        $cls = 'stage';
        if ($st['variant'] === 'special') { $cls .= ' special'; }
        if ($st['variant'] === 'anchor')  { $cls .= ' anchor-day'; }
        $done   = (int) $st['done'] === 1;
        $noetig = (int) $st['stamps_needed'];
        $da     = (int) $st['stamps_done'];
      ?>
      <div class="<?= $cls ?>"<?= ($heuteStage === (int) $st['id']) ? ' id="heute"' : '' ?>
           data-done="<?= $done ? 1 : 0 ?>" data-stage="<?= (int) $st['id'] ?>">
        <div class="mojon">
          <div class="et"><?= h($st['code']) ?></div>
          <div class="km"><?= h($st['km_big']) ?><span><?= h($st['km_sub']) ?></span></div>
          <label class="tagab" title="Tag abhaken">
            <input type="checkbox" class="stagedone" data-id="<?= (int) $st['id'] ?>"<?= $done ? ' checked' : '' ?><?= $locked ? ' disabled' : '' ?>>
            <span>erledigt</span>
          </label>
        </div>
        <div>
          <h3><?= h($st['title']) ?><?php if ($st['title_suffix']): ?> <span style="font-size:14px;color:var(--stone)"><?= h($st['title_suffix']) ?></span><?php endif; ?></h3>
          <?php if ($st['dist']): ?><div class="dist"><?= h($st['dist']) ?></div><?php endif; ?>

          <?php
            /* Was die Uhr an den Tagen dieser Etappe gemessen hat.

               Je Tag eine Zeile, nicht nur für den letzten: Porto steht für
               zwei Tage, und mit nur einer Zeile fehlte ausgerechnet der
               Anreisetag. Bei einer Etappe mit einem Tag sieht es aus wie
               vorher, nur ohne Datum davor. */
            $etappenTage = etappen_tage($st);
            $gTage = [];
            foreach ($etappenTage as $tIso) {
                if (isset($healthTage[$tIso])) {
                    $gTage[$tIso] = $healthTage[$tIso];
                }
            }
            $mehrtags = count($etappenTage) > 1;
            $heuteIso = date('Y-m-d');
          ?>
          <div class="tagdaten" data-stage="<?= (int) $st['id'] ?>"<?= $gTage ? '' : ' hidden' ?>>
            <span class="wetterfeld"></span>
            <span class="hoehenfeld"></span>
            <?php foreach ($gTage as $tIso => $gTag): ?>
              <?php
                // Geplant steht links im Kopf, gelaufen kommt von der Uhr. Auf
                // dem Camino ist das zweite fast immer größer — Umwege, Suche
                // nach der Unterkunft, abends noch mal los.
                $gelaufenKm = $gTag['distanz_m'] !== null ? round(((int) $gTag['distanz_m']) / 1000, 1) : null;
                $planKm     = $st['km_walk'] !== null ? (float) $st['km_walk'] : null;
                $teile = [];
                if ($gTag['steps'] !== null) { $teile[] = number_format((int) $gTag['steps'], 0, ',', '.') . ' Schritte'; }
                if ($gelaufenKm !== null)    { $teile[] = number_format($gelaufenKm, 1, ',', '.') . ' km'; }
                if ($gTag['kcal'] !== null)  { $teile[] = number_format((int) $gTag['kcal'], 0, ',', '.') . ' kcal'; }
                if ($gTag['hr_avg'] !== null){ $teile[] = 'Ø ' . (int) $gTag['hr_avg'] . ' bpm'; }

                /* Der heutige Tag ist noch nicht vorbei. „146 Schritte,
                   gemessen" liest sich wie eine Tagesbilanz — es ist der
                   Stand von jetzt, und mehr steht da auch nicht. */
                $laeuftNoch = ($tIso === $heuteIso);
              ?>
              <span class="gehfeld da<?= $laeuftNoch ? ' laeuft' : '' ?>">
                <b>👣</b>
                <?php if ($mehrtags): ?><span class="gtag"><?= h(date('d.m.', strtotime($tIso))) ?></span> <?php endif; ?>
                <?= h(implode(' · ', $teile)) ?: '—' ?>
                <em><?php
                  if ($laeuftNoch) {
                      echo 'Zwischenstand · Stand ' . date('H:i') . ' Uhr';
                  } else {
                      echo 'gemessen';
                      if ($gelaufenKm !== null && $planKm !== null && $planKm > 0) {
                          $delta = round($gelaufenKm - $planKm, 1);
                          echo ' · ' . ($delta >= 0 ? '+' : '−') . number_format(abs($delta), 1, ',', '.') . ' km gegenüber Plan';
                      }
                  }
                ?></em>
              </span>
            <?php endforeach; ?>
          </div>

          <?php if ($st['target']): ?><div class="target"><?= rich($st['target']) ?></div><?php endif; ?>

          <?php /* Der Weg zum Bett, ohne den Namen in Google Maps abzutippen.
                    Adresse und Telefonnummer kommen aus `lodgings`, nicht aus
                    dem Fliesstext darunter — deshalb steht das hier auch nur,
                    wenn wirklich etwas gebucht ist. */ ?>
          <?php $bett = $betten[(int) $st['id']] ?? null; ?>
          <?php if ($bett): ?>
            <div class="bett">
              <a class="bett-karte" href="<?= h(bett_karte($bett)) ?>" target="_blank" rel="noopener">
                <?= h((string) $bett['name']) ?>
                <?php $adresse = bett_adresse($bett); ?>
                <?php if ($adresse !== ''): ?><small><?= h($adresse) ?></small><?php endif; ?>
              </a>
              <?php if ($bett['telefon']): ?>
                <a class="bett-tel" href="tel:<?= h(str_replace(' ', '', (string) $bett['telefon'])) ?>"><?= h((string) $bett['telefon']) ?></a>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <?php if ($st['note']): ?><div class="note"><?= rich($st['note']) ?></div><?php endif; ?>
          <?php if ($st['alt_note']): ?><div class="alt"><?= rich($st['alt_note']) ?></div><?php endif; ?>

          <?php if ($noetig > 0): ?>
            <div class="stempel" data-noetig="<?= $noetig ?>">
              <span class="slabel">Stempel<?= $noetig > 1 ? ' (' . $noetig . ' nötig)' : '' ?></span>
              <?php for ($i = 1; $i <= $noetig; $i++): ?>
                <label class="sbox" title="Stempel <?= $i ?>">
                  <input type="checkbox" class="stampbox" data-id="<?= (int) $st['id'] ?>" data-nr="<?= $i ?>"<?= $i <= $da ? ' checked' : '' ?><?= $locked ? ' disabled' : '' ?>>
                  <span></span>
                </label>
              <?php endfor; ?>
              <span class="swarn"<?= ($done && $da < $noetig) ? '' : ' hidden' ?>>Tag ist abgehakt, aber es fehlt ein Stempel.</span>
            </div>

            <?php
              $orte = $stempelOrte[(int) $st['id']] ?? [];
              /* Am laufenden Tag steht der Kasten offen. Wer unterwegs einen
                 Stempel sucht, soll nicht erst eine Überschrift antippen
                 müssen — an allen anderen Tagen bleibt er zugeklappt, sonst
                 ist die Etappenliste nicht mehr zu überblicken. */
              $heuteEtappe = ((string) ($st['date_from'] ?: $st['date_iso']) <= $heuteIso)
                          && ((string) ($st['date_iso'] ?: $st['date_from']) >= $heuteIso);
            ?>
            <?php if ($orte): ?>
              <details class="sorte"<?= $heuteEtappe ? ' open' : '' ?>>
                <summary>Wo gibt es hier einen Stempel?</summary>

                <?php /* Der wichtigste Teil: von hier aus suchen, nicht vom
                          Zielort aus. Zwischen zwei Orten — im Gewerbegebiet,
                          an der Landstraße — hilft eine Suche im Zielort gar
                          nichts. Ohne Erlaubnis nimmt Google Maps von sich
                          aus den Standort des Geräts; mit Erlaubnis setzen
                          wir ihn genau. */ ?>
                <div class="snah" data-snah>
                  <p class="snah-kopf">In der Nähe suchen
                    <button type="button" class="snah-pos" data-snah-pos>genauer: mein Standort</button>
                  </p>
                  <?php /* Der Knopf hat sich nicht von selbst erklaert — „Meine
                           Position nehmen" sagt nicht, wozu. Er ist eine
                           Verbesserung, keine Bedingung: ohne ihn nimmt Google
                           Maps selbst den Geraetestandort. */ ?>
                  <p class="snah-was">Die Knöpfe suchen dort, wo du gerade bist — dafür fragt
                    Google&nbsp;Maps selbst nach deinem Standort. Der Knopf oben setzt ihn
                    stattdessen genau, falls die Suche danebenliegt.</p>
                  <div class="snah-knoepfe">
                    <?php foreach ([
                        ['Albergue',    'albergue de peregrinos'],
                        ['Turismo',     'oficina de turismo'],
                        ['Kirche',      'igrexa'],
                        ['Concello',    'concello'],
                        ['Café / Bar',  'cafeteria'],
                        ['Apotheke',    'farmacia'],
                    ] as [$wort, $suche]): ?>
                      <a href="https://www.google.com/maps/search/?api=1&amp;query=<?= h(rawurlencode($suche)) ?>"
                         data-snah-suche="<?= h($suche) ?>" target="_blank" rel="noopener"><?= h($wort) ?></a>
                    <?php endforeach; ?>
                  </div>
                  <p class="snah-stand" data-snah-stand hidden></p>
                </div>

                <p class="sfrage">Fragen kostet nichts — die wenigsten hängen es ins Fenster:<br>
                  <b lang="es">„¿Tienen sello para la credencial, por favor?"</b></p>

                <p class="sorte-ort">Im Zielort <b><?= h((string) ($st['map_name'] ?? $st['title'])) ?></b>:</p>
                <ul>
                  <?php foreach ($orte as $o): ?>
                    <li class="<?= $o['art'] === 'fest' ? 'fest' : 'suche' ?>">
                      <a href="<?= h(maps_link($o['adresse'], $o['suche'])) ?>" target="_blank" rel="noopener">
                        <?= h($o['name']) ?><?= $o['art'] === 'suche' ? ' <span class="lupe">auf der Karte suchen</span>' : '' ?>
                      </a>
                      <?php if ($o['adresse']): ?><span class="adr"><?= h($o['adresse']) ?></span><?php endif; ?>
                      <?php if ($o['note']): ?><span class="hin"><?= h($o['note']) ?></span><?php endif; ?>
                    </li>
                  <?php endforeach; ?>
                </ul>
                <p class="sfuss">
                  <b>Zwei am Tag bekommst du fast nebenbei:</b> einen von deiner Unterkunft — die
                  stempelt beim Einchecken, dafür musst du nirgends hin — und einen von der
                  Kaffeepause unterwegs. In Spanien hängt es kaum jemand ins Fenster, aber die
                  meisten Bars am Weg haben einen im Tresen. Das <b>Albergue</b> stempelt immer,
                  auch ohne dass du dort schläfst oder etwas kaufst.<br>
                  <small>Die Suchen zeigen dir, was es <b>gerade</b> gibt — Albergues machen zu
                  und ziehen um, deshalb stehen hier keine festen Adressen außer den zwei
                  Gebäuden, die bleiben.</small>
                </p>
              </details>
            <?php endif; ?>
          <?php endif; ?>

          <?php if ($st['booking_url']): ?>
            <a class="book" href="<?= h($st['booking_url']) ?>" target="_blank" rel="noopener"><?= h($st['booking_label']) ?></a>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
      <p class="leer" data-leer="offen" hidden>Alles abgehakt. 266 km. Das war’s.</p>
      <p class="leer" data-leer="erledigt" hidden>Noch nichts abgehakt — der erste Tag steht im Reiter nebenan.</p>
    </div>

    <p class="quelle" id="datenQuelle" hidden></p>

      </div>
    </details>
  </div>
</section>

<section id="packliste">
  <div class="wrap reveal">
    <details class="block" data-block="packliste">
      <summary><div class="sec-head"><div class="sec-num">05</div><h2>Packliste<small>Häkchen werden gespeichert — Stand gilt auf allen Geräten</small></h2></div></summary>
      <div class="block-inhalt">
    <?php if (isset($notes['pack_intro'])): ?>
      <div class="pl-note"><?= rich($notes['pack_intro']) ?></div>
    <?php endif; ?>

    <div class="progress">
      <span>Fortschritt</span>
      <span class="bar"><i style="width:<?= $progress['total'] ? round($progress['done'] / $progress['total'] * 100) : 0 ?>%"></i></span>
      <span class="cnt"><?= (int) $progress['done'] ?> / <?= (int) $progress['total'] ?> gepackt</span>
      <button type="button" class="toggle-all" id="toggleAll" aria-expanded="false">alle aufklappen</button>
    </div>

    <div class="tabs" data-tabs="pack">
      <button type="button" class="tab is-on" data-tab="alle">Alle <i><?= (int) $progress['total'] ?></i></button>
      <button type="button" class="tab" data-tab="offen">Offen <i id="tabPackOffen"><?= (int) ($progress['total'] - $progress['done']) ?></i></button>
      <button type="button" class="tab" data-tab="erledigt">Gepackt <i id="tabPackErledigt"><?= (int) $progress['done'] ?></i></button>
    </div>

    <div class="pack" data-tabgruppe="pack" data-show="alle">
      <?php foreach ($packCats as $cat): ?>
        <?php
          $total = count($cat['items']);
          $done  = count(array_filter($cat['items'], static fn ($i) => (int) $i['checked'] === 1));
        ?>
        <details class="pcat" data-cat="<?= (int) $cat['id'] ?>">
          <summary>
            <h4><?= rich($cat['title']) ?></h4>
            <span class="catcount<?= $total && $done === $total ? ' full' : '' ?>"><?= $done ?> / <?= $total ?></span>
          </summary>
          <div class="ptbl-wrap">
            <table class="ptbl">
              <tr><th class="c-chk"></th><th>Item</th><th>Größe/Detail</th><th>Anz.</th><th>Zweck</th></tr>
              <?php foreach ($cat['items'] as $item): ?>
                <tr data-done="<?= $item['checked'] ? 1 : 0 ?>"<?= $item['checked'] ? ' class="done"' : '' ?>>
                  <td class="c-chk">
                    <input type="checkbox" data-id="<?= (int) $item['id'] ?>"<?= $item['checked'] ? ' checked' : '' ?><?= $locked ? ' disabled' : '' ?>>
                  </td>
                  <td class="i-name"><?= h($item['name']) ?></td>
                  <td class="c-size"><?= h($item['size']) ?></td>
                  <td class="c-qty"><?= h($item['qty']) ?></td>
                  <td class="c-use"><?= rich($item['purpose']) ?></td>
                </tr>
              <?php endforeach; ?>
            </table>
          </div>
        </details>
      <?php endforeach; ?>
    </div>
      </div>
    </details>
  </div>
</section>

<section id="kosten">
  <div class="wrap reveal">
    <details class="block" data-block="kosten">
      <summary><div class="sec-head"><div class="sec-num">06</div><h2>Kosten<small>Beträge werden gespeichert · Summe rechnet live · leere Felder zählen als 0</small></h2></div></summary>
      <div class="block-inhalt">
    <div class="pcat">
      <table class="ctbl">
        <tr><th>Position</th><th class="det">Detail</th><th class="r">Betrag €</th><th>Status</th></tr>
        <?php foreach ($costs as $c): ?>
          <tr>
            <td class="i-name"><?= h($c['name']) ?></td>
            <td class="det"><?= h($c['detail']) ?></td>
            <td class="r">
              <input class="cost" type="number" step="0.01" inputmode="decimal"
                     data-id="<?= (int) $c['id'] ?>"
                     value="<?= h(num_attr($c['amount'])) ?>" placeholder="0"<?= $locked ? ' disabled' : '' ?>>
            </td>
            <td><span class="st <?= h($c['status']) ?>"><?= h($c['status_label']) ?></span></td>
          </tr>
        <?php endforeach; ?>
      </table>
      <div class="ctot">
        <span class="lbl">Summe (aktuell erfasst)</span>
        <span class="val" id="costTotal"><?= h(money($costTotal)) ?></span>
      </div>
    </div>
    <?php if (isset($notes['cost_outro'])): ?>
      <div class="pl-note" style="margin-top:22px;margin-bottom:0"><?= rich($notes['cost_outro']) ?></div>
    <?php endif; ?>
      </div>
    </details>
  </div>
</section>

<section id="tagebuch">
  <div class="wrap reveal">
    <details class="block" data-block="tagebuch">
      <summary><div class="sec-head"><div class="sec-num">07</div><h2>Tagebuch &amp; Fotos<small>Sprachnotiz oder getippt · Aufnahmen und Bilder werden gemerkt, bis wieder Netz da ist</small></h2></div></summary>
      <div class="block-inhalt">

    <?php
      // Nachschlagewerk für die Anzeige: Etappen-Id → Beschriftung.
      $stageLabel = [];
      foreach ($stages as $st) {
          $stageLabel[(int) $st['id']] = trim(($st['code'] ?? '') . ' · ' . $st['title']);
      }
      // Und dasselbe für die Tage: Tag → Name. Für die Tage ohne Etappe ist
      // das die einzige Überschrift, die der Zeitstrahl bekommen kann.
      $reiseTage = reise_tage($stages, $s['reise_ende'] ?? null, $s['reise_ende_name'] ?? null);
      $tagNamen  = [];
      foreach ($reiseTage as $t) {
          $tagNamen[$t['tag']] = $t['name'];
      }
    ?>

    <div class="tb-neu">
      <?php
        // Oben stehen die Tage, die gerade dran sind — die Liste soll mit der
        // Reise kürzer werden, nicht länger. Abgehakte rutschen nach unten in
        // „Alle Tage der Reise", weg sind sie nie.
        //
        // Mit einer Ausnahme, und die ist wichtig: **heute und gestern bleiben
        // drin, auch wenn sie abgehakt sind.** Man kommt an, hakt den Tag ab
        // (das ist der schöne Moment), duscht — und will erst danach die Notiz
        // sprechen. Ohne diese Ausnahme wäre der Tag dann weg und man müsste
        // ihn wieder aufmachen, um über ihn zu schreiben. Dasselbe gilt für den
        // Morgen danach, wenn man abends zu müde war.
        $heute    = date('Y-m-d');
        $gestern  = date('Y-m-d', strtotime('-1 day'));
        $frisch   = static fn (array $st): bool => in_array((string) $st['date_iso'], [$heute, $gestern], true);

        $offeneTage    = array_values(array_filter($stages, static fn ($st) => !(int) $st['done']));
        $erledigteTage = array_values(array_filter(
            $stages,
            static fn ($st) => (int) $st['done'] && $frisch($st)
        ));

        // Die beiden Gruppen oben sind der kurze Weg, solange die Reise läuft.
        // Darunter steht jeder Tag — sonst wäre die Auswahl am Tag der
        // Heimfahrt leer, und danach für immer.
        $schonOben  = array_map(static fn ($st) => (int) $st['id'], array_merge($offeneTage, $erledigteTage));
        $restTage   = array_values(array_filter(
            $reiseTage,
            static fn ($t) => $t['stage'] === null || !in_array($t['stage'], $schonOben, true)
        ));

        // Vorgewählt ist, was man am wahrscheinlichsten meint: die nächste
        // offene Etappe, sonst der heutige Tag, sonst der letzte der Reise.
        $vorwahlTag = '';
        if (!$offeneTage && $reiseTage) {
            $heutiger   = array_values(array_filter($reiseTage, static fn ($t) => $t['tag'] === $heute));
            $vorwahlTag = $heutiger ? $heutiger[0]['tag'] : $reiseTage[count($reiseTage) - 1]['tag'];
        }
        $vorauswahl = $offeneTage ? (int) $offeneTage[0]['id'] : 0;
        $gewaehlt   = false;   // nur einmal ankreuzen, egal in welcher Gruppe
      ?>
      <div class="tb-kopf">
        <label for="tbTag">Zu welchem Tag?</label>
        <select id="tbTag">
          <?php if ($offeneTage): ?>
            <optgroup label="Offen" data-gruppe="offen">
              <?php foreach ($offeneTage as $st): ?>
                <?php $an = !$gewaehlt && (int) $st['id'] === $vorauswahl; $gewaehlt = $gewaehlt || $an; ?>
                <option value="<?= (int) $st['id'] ?>" data-tag="<?= h((string) $st['date_iso']) ?>"<?= $an ? ' selected' : '' ?>>
                  <?= h($stageLabel[(int) $st['id']]) ?>
                </option>
              <?php endforeach; ?>
            </optgroup>
          <?php endif; ?>
          <?php if ($erledigteTage): ?>
            <optgroup label="Gerade abgehakt" data-gruppe="erledigt">
              <?php foreach (array_reverse($erledigteTage) as $st): ?>
                <?php $an = !$gewaehlt && $vorwahlTag !== '' && (string) $st['date_iso'] === $vorwahlTag; $gewaehlt = $gewaehlt || $an; ?>
                <option value="<?= (int) $st['id'] ?>" data-tag="<?= h((string) $st['date_iso']) ?>"<?= $an ? ' selected' : '' ?>>
                  <?= h($stageLabel[(int) $st['id']]) ?>
                </option>
              <?php endforeach; ?>
            </optgroup>
          <?php endif; ?>
          <?php if ($restTage): ?>
            <?php /* Jeder Tag der Reise, der nicht schon oben steht — neuester
                     zuerst. Die Heimfahrt ist hier dabei, obwohl sie keine
                     Etappe ist: geschrieben wird über sie trotzdem. */ ?>
            <optgroup label="Alle Tage der Reise" data-gruppe="alle">
              <?php foreach (array_reverse($restTage) as $t): ?>
                <?php $an = !$gewaehlt && $t['tag'] === $vorwahlTag; $gewaehlt = $gewaehlt || $an; ?>
                <?php /* `data-genau`: hier steht ein einzelner Tag, kein Etappenende —
                         der gilt wörtlich, auch wenn er in der Zukunft liegt. */ ?>
                <option value="<?= $t['stage'] !== null ? (int) $t['stage'] : '' ?>" data-tag="<?= h($t['tag']) ?>" data-genau="1"<?= $an ? ' selected' : '' ?>>
                  <?= h(date('d.m.', strtotime($t['tag'])) . ' · ' . $t['name']) ?>
                </option>
              <?php endforeach; ?>
            </optgroup>
          <?php endif; ?>
        </select>
        <?php /* Der Eintrag bekommt nicht immer das Datum der Etappe: das
                 Basislager Porto deckt zwei Tage ab, und wer abends eine
                 abgehakte Etappe waehlt, meint den Tag davor. Was dabei
                 herauskommt, gehoert hingeschrieben — sonst sucht man den
                 Eintrag spaeter unter dem falschen Tag. */ ?>
        <p class="tb-tagziel" id="tbTagZiel" hidden></p>
      </div>

      <div class="tb-werkzeug">
        <button type="button" id="tbAufnahme" class="tb-knopf rec">
          <span class="punkt"></span><span class="beschriftung">Sprachnotiz aufnehmen</span>
          <span class="uhr" id="tbUhr" hidden>0:00</span>
        </button>
        <label class="tb-knopf datei">
          Fotos hinzufügen
          <input type="file" id="tbFotos" accept="image/*,video/*" multiple hidden>
        </label>
      </div>

      <?php /* Was schon ausgewaehlt ist, bleibt sichtbar und bleibt liegen:
               am Handy holt man die Bilder meist einzeln aus der Galerie. */ ?>
      <div class="tb-wahl" id="tbWahl" hidden></div>

      <textarea id="tbText" rows="3" placeholder="… oder einfach tippen. Speichern geht auch ohne Netz — der Eintrag geht raus, sobald wieder Empfang ist."></textarea>
      <div class="tb-aktion">
        <button type="button" id="tbSpeichern" class="tb-knopf haupt">Eintrag speichern</button>
        <span class="tb-hinweis" id="tbHinweis"></span>
      </div>
      <p class="tb-mehr">Mehrere Notizen am selben Tag sind kein Problem — sie stehen
        unten beim selben Tag, nach Uhrzeit sortiert.</p>

      <div class="tb-queue" id="tbQueue" hidden></div>
    </div>

    <?php
      // Der Zeitstrahl: Notizen nach Tagen gebuendelt, neuester Tag zuerst,
      // innerhalb des Tages von frueh nach spaet. Das ist die Reihenfolge, in
      // der man ein Tagebuch liest — und die, in der jemand anderes es liest,
      // der nicht dabei war.
      // Gebuendelt wird nach dem **Tag**, nicht nach der Etappe. Das Basislager
      // Porto deckt zwei Tage mit einer Etappe ab — nach Etappe gruppiert
      // stuenden der Ankunftstag und der Orga-Tag unter einer Ueberschrift.
      $nachTag = [];
      foreach ($eintraege as $e) {
          $schluessel = (string) ($e['day_iso'] ?: ($e['stage_id'] ? 'e' . $e['stage_id'] : '0'));
          $nachTag[$schluessel][] = $e;
      }
      foreach ($nachTag as &$gruppe) {
          $gruppe = array_reverse($gruppe);   // frueh zuerst
      }
      unset($gruppe);

      $monate = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni',
                 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
      $wochentage = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
    ?>

    <?php if ($eintraege): ?>
      <div class="tb-leiste">
        <h3 class="tb-ueber">Das Tagebuch</h3>
        <?php /* Lesen ist der Normalzustand — auch fuer alle, denen Sascha die
                 Seite zeigt. Loeschkreuze und Eingabefelder erscheinen erst auf
                 Knopfdruck. Vorher war das Kreuz unsichtbar, bis die Maus genau
                 ueber der Kachel stand; wer ein Bild loswerden wollte, fand den
                 Knopf nicht. */ ?>
        <button type="button" id="tbEdit" class="tb-mini" aria-pressed="false">Bearbeiten</button>
      </div>
    <?php endif; ?>

    <div class="tb-liste" id="tbListe">
      <?php $tagNr = 0; ?>
      <?php foreach ($nachTag as $tagSchluessel => $gruppe): ?>
        <?php
          $tagNr++;
          $erste  = $gruppe[0];
          $st     = $erste['stage_id'] ? ($stages[array_search((int) $erste['stage_id'], array_column($stages, 'id'))] ?? null) : null;
          // Der Tag des Eintrags gewinnt vor dem Datum der Etappe, aus demselben
          // Grund. `?:` statt `??`: ein leeres Feld ist hier kein Wert.
          $datum  = (string) ($erste['day_iso'] ?: ($st['date_iso'] ?? ''));
          $zeit   = $datum ? strtotime($datum) : false;
          // Ein Tag ohne Etappe — die Heimfahrt — hat trotzdem einen Namen.
          $tagName = $datum !== '' ? ($tagNamen[$datum] ?? '') : '';
          $titel  = $st ? trim((string) $st['title']) : $tagName;
          $code   = $st ? trim((string) $st['code']) : '';

          /* Zugeklappt muss der Kopf sagen, was drinsteckt — sonst klickt man
             sich durch zwölf Tage, um ein Bild wiederzufinden. */
          $idsDesTages = array_map(static fn ($e) => (int) $e['id'], $gruppe);
          $fotoZahl = count(array_filter(
              $alleFotos,
              static fn ($f) => in_array((int) $f['entry_id'], $idsDesTages, true)
          ));
          $inhalt = [];
          $inhalt[] = count($gruppe) . (count($gruppe) === 1 ? ' Notiz' : ' Notizen');
          if ($fotoZahl) { $inhalt[] = $fotoZahl . (($fotoZahl === 1) ? ' Bild' : ' Bilder'); }
        ?>
        <?php /* Jeder Tag klappt für sich auf. Nach zwölf Etappen ist der
                 Zeitstrahl sonst eine einzige Bildschirmlänge ohne Ende, und
                 wer den dritten Tag sucht, scrollt an allem vorbei. Offen ist
                 der neueste — das ist der, den man beim Aufmachen sucht;
                 alles andere merkt sich das Gerät. */ ?>
        <details class="tagblock" data-tag="<?= h((string) $tagSchluessel) ?>"<?= $tagNr === 1 ? ' open' : '' ?>>
          <summary class="tagkopf">
            <?php if ($zeit): ?>
              <span class="tagwotag"><?= h($wochentage[(int) date('w', $zeit)]) ?></span>
              <span class="tagdatum"><?= (int) date('j', $zeit) ?>. <?= h($monate[(int) date('n', $zeit)]) ?></span>
            <?php endif; ?>
            <?php if ($titel): ?><h4 class="tagort"><?= h($titel) ?></h4><?php endif; ?>
            <?php if ($code): ?><span class="tagcode"><?= h($code) ?></span><?php endif; ?>
            <span class="tagzahl"><?= h(implode(' · ', $inhalt)) ?></span>
          </summary>

          <?php foreach ($gruppe as $e): ?>
            <?php
              $text   = (string) ($e['text_clean'] ?: $e['text_raw']);
              $roh    = $e['text_clean'] && $e['text_raw'] ? (string) $e['text_raw'] : null;
              $fotos  = array_values(array_filter($alleFotos, static fn ($f) => (int) $f['entry_id'] === (int) $e['id']));
              $uhr    = $e['created_at'] ? date('H:i', strtotime((string) $e['created_at'])) : '';
              $dauer  = $e['audio_seconds']
                  ? floor((int) $e['audio_seconds'] / 60) . ':' . str_pad((string) ((int) $e['audio_seconds'] % 60), 2, '0', STR_PAD_LEFT)
                  : '';
            ?>
            <article class="tbe" data-id="<?= (int) $e['id'] ?>" data-stage="<?= $e['stage_id'] !== null ? (int) $e['stage_id'] : '' ?>">
              <header>
                <?php if ($uhr): ?><span class="tbuhr"><?= h($uhr) ?></span><?php endif; ?>
                <?php if ($e['kind'] === 'audio'): ?>
                  <span class="tbart">Sprachnotiz<?= $dauer ? ' · ' . $dauer : '' ?></span>
                <?php endif; ?>
                <span class="tbstatus st-<?= h($e['status']) ?>">
                  <?= h(match ($e['status']) {
                      'neu'           => 'noch nicht verschriftlicht',
                      'transkribiert' => 'Rohtext',
                      'fehler'        => 'Fehler',
                      default         => '',
                  }) ?>
                </span>
              </header>

              <?php if ($e['audio_file']): ?>
                <audio controls preload="none" src="media.php?art=audio&amp;id=<?= (int) $e['id'] ?>"></audio>
              <?php endif; ?>

              <div class="tbtext"<?= $text === '' ? ' hidden' : '' ?>><?= absaetze($text) ?></div>

              <?php if ($roh !== null): ?>
                <details class="tbroh"><summary>Original ansehen — genau so gesagt oder getippt</summary><?= absaetze($roh) ?></details>
              <?php endif; ?>

              <?php if ($fotos): ?>
                <div class="tbfotos">
                  <?php foreach ($fotos as $f): ?>
                    <?= bild_kachel($f, false) ?>
                  <?php endforeach; ?>
                </div>
                <?php
                  /* Wie viele der Bilder wissen, wo sie entstanden sind. Steht
                     hier, damit man es am Eintrag sieht und nicht erst im
                     Journal — und weil ein „0 von 5" sofort verraet, dass am
                     Handy der Ort aus war. Bilder von vor dem 24.09. haben
                     keinen; das wird hier nicht beklagt. */
                  $mitOrt = 0;
                  foreach ($fotos as $f) {
                      if ($f['lat'] !== null && $f['lng'] !== null) { $mitOrt++; }
                  }
                ?>
                <?php if ($mitOrt): ?>
                  <p class="tbort"><?= $mitOrt === count($fotos)
                    ? (count($fotos) === 1 ? 'Mit Ort.' : 'Alle mit Ort.')
                    : $mitOrt . ' von ' . count($fotos) . ' mit Ort.' ?>
                    <a href="journal.php">Im Journal auf der Karte &rarr;</a></p>
                <?php endif; ?>
              <?php endif; ?>

              <?php if ($e['status_note']): ?><p class="tbnotiz"><?= h((string) $e['status_note']) ?></p><?php endif; ?>

              <footer>
                <?php if ($e['audio_file'] && $e['status'] !== 'fertig'): ?>
                  <button type="button" class="tb-mini veredeln">Text daraus machen</button>
                <?php elseif ($text !== '' && !$e['text_clean']): ?>
                  <button type="button" class="tb-mini veredeln">Text ausbauen</button>
                <?php elseif ($e['text_clean']): ?>
                  <button type="button" class="tb-mini veredeln erneut">Neu ausbauen</button>
                <?php endif; ?>
                <button type="button" class="tb-mini bearbeiten">Bearbeiten</button>
                <label class="tb-mini tbe-tag-feld" title="An welchem Tag war das?">
                  Tag
                  <input type="date" class="tbe-tag" value="<?= h((string) ($e['day_iso'] ?? '')) ?>"
                         min="2026-09-17" max="2026-10-01">
                </label>
                <label class="tb-mini datei">
                  Fotos hinzufügen
                  <input type="file" class="tbe-fotos" accept="image/*,video/*" multiple hidden>
                </label>
                <button type="button" class="tb-mini loeschen">Löschen</button>
              </footer>
            </article>
          <?php endforeach; ?>
        </details>
      <?php endforeach; ?>

      <?php if (!$eintraege): ?>
        <p class="leer" style="border:none">Noch kein Eintrag. Der erste kommt am 17. September.</p>
      <?php endif; ?>
    </div>

    <?php
      // Zeitleiste: alle Fotos in der Reihenfolge der Etappen.
      $nachEtappe = [];
      foreach ($alleFotos as $f) {
          $nachEtappe[(int) $f['stage_id']][] = $f;
      }
    ?>
    <?php if ($alleFotos): ?>
      <h3 class="phase-head">Zeitleiste — <?= count($alleFotos) ?> <?= count($alleFotos) === 1 ? 'Bild' : 'Bilder' ?>
        an <?= count($nachEtappe) ?> <?= count($nachEtappe) === 1 ? 'Tag' : 'Tagen' ?></h3>
      <div class="zeitleiste">
        <?php foreach ($stages as $st): ?>
          <?php $bilder = $nachEtappe[(int) $st['id']] ?? []; ?>
          <?php if (!$bilder) { continue; } ?>
          <div class="zl-tag">
            <div class="zl-kopf">
              <span class="zl-code"><?= h($st['code']) ?></span>
              <span class="zl-titel"><?= h($st['title']) ?></span>
              <span class="zl-zahl"><?= count($bilder) ?></span>
            </div>
            <div class="zl-bilder">
              <?php foreach ($bilder as $f): ?>
                <?= bild_kachel($f, true) ?>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php /* Google Health stand frueher im Countdown-Abschnitt. Der ist
             ausgeblendet, die Zahlen daraus aber nicht: Schritte und
             Kilometer stehen auf den Etappenkarten, und der Tagebuch-Ausbau
             baut darauf auf. Ohne diesen Block gaebe es kein "Jetzt
             aktualisieren" mehr. */ ?>
    <?php
      $gesundheit = new Gesundheit($db);
      $gStand     = $gesundheit->stand();
    ?>
    <div class="gsd">
      <div class="gsd-kopf">
        <span class="gsd-titel">Google Health</span>
        <?php if ($gStand['verbunden']): ?>
          <span class="gsd-lage ja">verbunden<?= $gStand['tage'] ? ' · ' . (int) $gStand['tage'] . ' Tage' : '' ?></span>
        <?php elseif ($gStand['zugang']): ?>
          <span class="gsd-lage offen">Zugang hinterlegt, noch nicht verbunden</span>
        <?php else: ?>
          <span class="gsd-lage offen">noch nicht eingerichtet</span>
        <?php endif; ?>
      </div>

      <?php if ($gStand['fehler']): ?>
        <p class="gsd-fehler"><?= h((string) $gStand['fehler']) ?></p>
      <?php endif; ?>

      <?php if ($gStand['verbunden']): ?>
        <p class="gsd-text">
          Schritte, Kalorien und Ruhepuls kommen aus deinem Fitbit-Konto.
          <?php if ($gStand['geholt']): ?>
            Zuletzt geholt: <b><?= h(date('d.m.Y, H:i', strtotime((string) $gStand['geholt']))) ?></b> Uhr.
          <?php endif; ?>
          Fehlt ein Tag, hat die Uhr nicht synchronisiert — das ist nicht dasselbe wie null Schritte,
          deshalb bleibt die Zeile dann leer statt auf 0 zu springen.
        </p>
        <div class="tb-aktion">
          <button type="button" class="tb-knopf haupt" id="gsdHolen">Jetzt aktualisieren</button>
          <button type="button" class="tb-knopf" id="gsdTrennen">Verbindung trennen</button>
          <span class="tb-hinweis" id="gsdHinweis"></span>
        </div>
      <?php else: ?>
        <details class="gsd-einrichten"<?= $gStand['zugang'] ? ' open' : '' ?>>
          <summary>Einrichten — was in der Google Cloud Console zu tun ist</summary>
          <ol class="gsd-schritte">
            <li>Projekt anlegen und die <b>Google Health API</b> aktivieren.</li>
            <li>Unter <i>Anmeldedaten</i> eine <b>OAuth-Client-ID für Webanwendung</b> erstellen.</li>
            <li>Dort als <b>autorisierte Weiterleitungs-URI</b> genau eintragen:
              <code><?= h((new Gesundheit($db))->weiterleitung()) ?></code>
              — ohne das bricht Google mit <i>redirect_uri_mismatch</i> ab.</li>
            <li>Beim Zustimmungsbildschirm die Rechte <i>activity_and_fitness.readonly</i> und
              <i>health_metrics_and_measurements.readonly</i> auswählen.</li>
            <li><b>Zielgruppe auf „Extern"</b> stellen, wenn die Health-Daten nicht unter einem
              Konto der eigenen Organisation liegen. Sonst lehnt Google mit
              <i>Fehler 403: org_internal</i> ab — dann darf nur die eigene Firma die App benutzen.</li>
            <li><b>Wichtig:</b> Veröffentlichungsstatus auf <b>„In production"</b> stellen. Bleibt die App
              auf „Testing", läuft die Verbindung nach <b>sieben Tagen</b> ab — und zwar mitten auf dem Camino.
              Veröffentlicht ist das Dauer-Token unbegrenzt gültig.</li>
            <li>Eine <b>Freigabe durch Google ist nicht nötig.</b> Die Prüfung entfernt nur den
              Warnbildschirm. Beim ersten Verbinden kommt <i>„Google hat diese App nicht überprüft"</i> —
              das ist der erwartete Weg: <b>Erweitert → Weiter zu pilger.milsh.com</b>. Die Daten gehen
              an den eigenen Server und an niemanden sonst.</li>
          </ol>
          <label>Client-ID
            <input type="text" id="gsdId" value="<?= h((string) ($gStand['client_id'] ?? '')) ?>"
                   placeholder="…apps.googleusercontent.com" autocomplete="off">
          </label>
          <label>Client-Secret
            <input type="password" id="gsdSecret"
                   placeholder="<?= $gStand['zugang'] ? '— hinterlegt, zum Ändern neu eingeben —' : 'GOCSPX-…' ?>" autocomplete="off">
          </label>
          <div class="tb-aktion">
            <button type="button" class="tb-knopf haupt" id="gsdSpeichern">Speichern</button>
            <?php if ($gStand['zugang']): ?>
              <a class="tb-knopf" id="gsdVerbinden" href="#">Mit Google verbinden</a>
            <?php endif; ?>
            <span class="tb-hinweis" id="gsdHinweis"></span>
          </div>
        </details>
      <?php endif; ?>
    </div>

    <?php
      /* Die Morgenpost steht direkt unter Google Health — dort kommen die
         Zahlen her, und wer hier etwas einstellt, hat meist gerade dort
         nachgesehen, ob ueberhaupt Daten da sind. */
      $morgenpost = new Morgenpost($db, new Gesundheit($db));
      $mStand     = $morgenpost->stand();
    ?>
    <div class="gsd" id="morgenpost">
      <div class="gsd-kopf">
        <span class="gsd-titel">Morgenpost</span>
        <?php if ($mStand['an'] && $mStand['bereit']): ?>
          <span class="gsd-lage ja">läuft · täglich 6:40</span>
        <?php elseif ($mStand['bereit']): ?>
          <span class="gsd-lage offen">eingerichtet, aber ausgeschaltet</span>
        <?php else: ?>
          <span class="gsd-lage offen">es fehlt: <?= h(implode(', ', $mStand['fehlt'])) ?></span>
        <?php endif; ?>
      </div>

      <p class="gsd-text">
        Jeden Morgen um 6:40 ein kurzer Text per Mail: was die Nacht war, was der
        gestrige Tag hergab, und was davon aus dem Rahmen fällt. Die Zahlen rechnet
        der Server, die Sätze schreibt Claude — <b>Schlaf, Puls, Schritte, Gewicht</b>.
        <b>Essen und Trinken sind nicht dabei:</b> Google gibt sie nicht heraus, dort
        gibt es nur ein Schreibrecht und kein Leserecht.
      </p>

      <div class="gsd-form">
        <label>Mailserver <input type="text" id="mpHost" placeholder="smtp.beispiel.de"
          value="<?= h((string) ($s['mail_host'] ?? '')) ?>"<?= $locked ? ' disabled' : '' ?>></label>
        <label>Port <input type="number" id="mpPort" style="max-width:7em"
          value="<?= h((string) ($s['mail_port'] ?? '587')) ?>"<?= $locked ? ' disabled' : '' ?>></label>
        <label>Postfach <input type="text" id="mpUser" placeholder="du@beispiel.de" autocomplete="username"
          value="<?= h((string) ($s['mail_user'] ?? '')) ?>"<?= $locked ? ' disabled' : '' ?>></label>
        <label>Passwort <input type="password" id="mpPass" autocomplete="new-password"
          placeholder="<?= isset($s['mail_pass']) && $s['mail_pass'] !== '' ? '•••••• (liegt)' : '' ?>"<?= $locked ? ' disabled' : '' ?>></label>
        <label>Empfänger <input type="text" id="mpAn" placeholder="du@beispiel.de"
          value="<?= h((string) ($s['mail_an'] ?? '')) ?>"<?= $locked ? ' disabled' : '' ?>></label>
        <label class="gsd-schalter">
          <input type="checkbox" id="mpAn1"<?= $mStand['an'] ? ' checked' : '' ?><?= $locked ? ' disabled' : '' ?>>
          jeden Morgen verschicken
        </label>
        <div class="gsd-knoepfe">
          <button type="button" class="tb-mini" id="mpSpeichern"<?= $locked ? ' disabled' : '' ?>>Speichern</button>
          <button type="button" class="tb-mini" id="mpProbe"<?= $locked ? ' disabled' : '' ?>>Probe schicken</button>
        </div>
        <p class="gsd-stand" id="mpStand">
          <?php if ($mStand['zuletzt']): ?>
            Zuletzt verschickt <?= h(date('d.m.Y H:i', strtotime((string) $mStand['zuletzt']))) ?><?php
          endif; ?>
          <?php if ($mStand['fehler']): ?>
            <span class="schief"><?= h((string) $mStand['fehler']) ?></span>
          <?php endif; ?>
        </p>
        <p class="gsd-klein">
          Das Mailpasswort liegt danach im Klartext in deiner Datenbank — auf deinem
          Server, hinter deinem Passwort. Ein Server, der sich an einem Postfach
          anmelden soll, muss es lesen können. Wer das nicht will, lässt die
          Morgenpost aus.
        </p>
      </div>
    </div>

    <details class="tb-einstellungen">
      <summary>Sprachnotizen in Text verwandeln — Schlüssel hinterlegen</summary>
      <div class="tb-eform">
        <p class="kannstand">
          <span class="<?= $kann['glaettung'] ? 'ja' : 'nein' ?>">
            <?= $kann['glaettung'] ? '✓' : '○' ?> Ausbau (Claude)
          </span>
          <span class="<?= $kann['transkription'] ? 'ja' : 'nein' ?>">
            <?= $kann['transkription'] ? '✓' : '○' ?> Transkription (Whisper)
          </span>
        </p>
        <p>
          Aufnehmen, tippen und speichern geht ohne alles. Die beiden Zugänge machen
          zweierlei, und sie hängen nicht aneinander:
        </p>
        <p>
          <b>Claude</b> macht aus der Notiz einen fertigen Eintrag: lesbares Deutsch, und dazu
          bekommt es den Tag mitgeliefert, wie er wirklich war — Etappe und Zielort, Schritte,
          Kilometer, Kalorien und Puls von der Uhr, Wetter, Höhenmeter und die Fotos des
          Eintrags. Aus drei hingeworfenen Sätzen werden so zwei, drei Absätze. Ergänzt wird
          nur, was in diesen Daten steht oder auf den Bildern zu sehen ist; Gefühle und
          Begegnungen kommen ausschließlich aus dem, was du selbst gesagt hast. Das Original
          bleibt immer erhalten und steht am Eintrag unter <i>„Original ansehen"</i>.
          Diktier oben ins Tippfeld über den Mikrofon-Knopf deiner Handytastatur, speichere,
          und am Eintrag steht dann <i>„Text ausbauen"</i>. Rund 2 Cent je Eintrag,
          mit vielen Bildern etwas mehr.
        </p>
        <p>
          <b>Whisper</b> braucht es nur für <i>aufgenommene</i> Sprachnotizen — Claude nimmt
          keine Audiodateien entgegen, es kann lesen und schreiben, aber nicht zuhören. Rund
          0,6 Cent je Minute. Ohne Whisper bleibt eine Aufnahme eine Aufnahme: gespeichert
          und abspielbar, aber ohne Text.
        </p>
        <p class="warn">
          Die Schlüssel liegen danach im Klartext in deiner Datenbank — auf deinem Server,
          hinter deinem Passwort. Ein Schlüssel, den der Server benutzen soll, muss für ihn
          lesbar sein; anders geht es nicht. Ohne Eintrag bleibt einfach alles beim Rohton.
        </p>
        <label>OpenAI-Schlüssel (Whisper)
          <input type="password" id="keyOpenAi" placeholder="<?= $kann['transkription'] ? '— hinterlegt, zum Ändern neu eingeben —' : 'sk-…' ?>" autocomplete="off">
        </label>
        <label>Anthropic-Schlüssel (Claude)
          <input type="password" id="keyAnthropic" placeholder="<?= $kann['glaettung'] ? '— hinterlegt, zum Ändern neu eingeben —' : 'sk-ant-…' ?>" autocomplete="off">
        </label>
        <label>Modell
          <input type="text" id="keyModell" value="<?= h($kann['modell']) ?>" autocomplete="off">
        </label>
        <div class="tb-aktion">
          <button type="button" id="keySpeichern" class="tb-knopf haupt">Speichern und ausprobieren</button>
          <button type="button" id="keyPruefen" class="tb-knopf">Nur ausprobieren</button>
        </div>
        <p class="tb-hinweis" id="keyHinweis"></p>
      </div>
    </details>
      </div>
    </details>
  </div>
</section>

<footer>
  <div class="wrap">
    <span><?= h($s['footer_left'] ?? '') ?></span>
    <span><?= h($s['footer_right'] ?? '') ?></span>
    <?php /* Das Journal: dieselben Eintraege, nur zum Lesen statt zum Bedienen. */ ?>
    <span class="jlink"><a href="journal.php">Das Journal &rarr;</a></span>

    <?php /* Der lange Link zum Weitergeben. Er steht hier unten beim Journal
             und nicht in den Einstellungen — hier sucht man ihn. */ ?>
    <div class="teilen" id="teilen" data-an="<?= $journalToken !== '' ? '1' : '0' ?>">
      <p class="teilen-kopf">Zum Mitlesen für die Familie</p>
      <p class="teilen-aus"<?= $journalToken !== '' ? ' hidden' : '' ?>>
        Noch nicht freigegeben. Wer den Link bekommt, kann das Journal lesen —
        Bilder und Videos inbegriffen, <b>Sprachaufnahmen nicht</b>. Kein Konto,
        kein Passwort; der Link allein genügt, und er lässt sich jederzeit wieder
        ungültig machen.
      </p>
      <div class="teilen-an"<?= $journalToken === '' ? ' hidden' : '' ?>>
        <input type="text" id="teilenLink" readonly
               value="<?= $journalToken !== '' ? h(journal_link($journalToken)) : '' ?>">
        <button type="button" class="tb-mini" id="teilenKopie">Kopieren</button>
      </div>
      <div class="teilen-knoepfe">
        <button type="button" class="tb-mini" id="teilenAn"><?= $journalToken !== '' ? 'Neuen Link erzeugen' : 'Link erzeugen' ?></button>
        <button type="button" class="tb-mini" id="teilenAus"<?= $journalToken === '' ? ' hidden' : '' ?>>Freigabe beenden</button>
      </div>
      <p class="teilen-hinweis" id="teilenHinweis"></p>
    </div>
    <?php
      /* Welcher Stand läuft gerade? Ohne diese Zeile ist „ist es schon
         deployt?" eine Frage, die niemand von außen beantworten kann.

         Der Commit kommt als Build-Argument ins Image. Kommt er dort nicht an
         — und am 22.09.2026 stand im Fuß „unbekannt" —, ist genau die Frage
         wieder offen. Deshalb steht daneben, **wann die Dateien zuletzt
         angefasst wurden**: das kommt ohne Build-Argument aus und sagt
         dasselbe. `git reset --hard` schreibt geänderte Dateien mit der
         aktuellen Zeit, der Deploy ist damit am Zeitstempel ablesbar. */
      $umgebung = static function (string $name): ?string {
          foreach ([getenv($name), $_SERVER[$name] ?? null, $_ENV[$name] ?? null] as $wert) {
              if (is_string($wert) && $wert !== '' && $wert !== 'unbekannt') {
                  return $wert;
              }
          }
          if (function_exists('apache_getenv')) {
              $wert = @apache_getenv($name);
              if (is_string($wert) && $wert !== '' && $wert !== 'unbekannt') {
                  return $wert;
              }
          }
          return null;
      };
      $commit = $umgebung('PILGER_COMMIT');
      $gebaut = $umgebung('PILGER_BUILD_TIME');

      // Die jüngste Datei der App. Fast jeder Deploy fasst eine davon an.
      $stempel = 0;
      foreach ([__FILE__, __DIR__ . '/assets/app.js', __DIR__ . '/assets/tagebuch.js',
                __DIR__ . '/assets/app.css', APP_ROOT . '/src/Tagebuch.php'] as $datei) {
          $stempel = max($stempel, (int) @filemtime($datei));
      }
    ?>
    <span class="stand">
      <?php if ($commit): ?>
        Stand <a href="https://github.com/sascha-gif/pilger/commit/<?= h($commit) ?>"
                 target="_blank" rel="noopener"><?= h($commit) ?></a><?php
        if ($gebaut): ?> · gebaut <?= h(date('d.m. H:i', strtotime($gebaut))) ?><?php endif;
      else: ?>
        Stand unbekannt<?php
      endif; ?><?php if ($stempel): ?> · Dateien vom <?= h(date('d.m. H:i', $stempel)) ?><?php endif; ?>
      <?php /* Die PHP-Fassung gehoert hierher, seit das BSI im Oktober 2026
               vor CVE-2026-109618 und CVE-2026-109619 gewarnt hat. Ein
               Commit-Kuerzel sagt, welcher Code laeuft — aber nicht, auf
               welchem PHP. Und genau das war die Frage, die sich von aussen
               nicht beantworten liess: der Server nimmt keine Verbindungen
               an, also kann es nur die Seite selbst sagen.

               Steht hinter dem Passwort, nicht in den Kopfzeilen — `expose_php`
               ist aus, und das bleibt so. Wer das hier liest, ist angemeldet. */ ?>
      <?php $gepatcht = php_gepatcht(); ?>
      · PHP <?= h(PHP_VERSION) ?>
      <span class="phpstand <?= $gepatcht ? 'gut' : 'schlecht' ?>"
            title="<?= $gepatcht
                ? 'Gepatcht gegen CVE-2026-109618 und CVE-2026-109619 (ab 8.3.36).'
                : 'Aelter als 8.3.36 — anfaellig fuer CVE-2026-109618 und CVE-2026-109619.' ?>">
        <?= $gepatcht ? 'gepatcht' : 'VERALTET' ?>
      </span>
    </span>
  </div>
</footer>

<div class="saver" id="saver" role="status" aria-live="polite"></div>

<script type="application/json" id="map-data"><?= json_encode($mapPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="assets/app.js?v=<?= h((string) @filemtime(__DIR__ . '/assets/app.js')) ?>"></script>
<script src="assets/tagebuch.js?v=<?= h((string) @filemtime(__DIR__ . '/assets/tagebuch.js')) ?>"></script>
</body>
</html>
