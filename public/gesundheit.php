<?php
/**
 * pilger.milsh.com/gesundheit — Schlaf, Puls, Schritte, Essen.
 *
 * Eine eigene Seite, **nicht** im Camino-Plan. Der ist fertig und soll so
 * bleiben, wie er am 30.09. war; was jetzt kommt, ist ein anderes Vorhaben
 * mit anderem Zeithorizont: 2027, zehn bis fünfzehn Kilo, Sport und Essen.
 *
 * Geteilt wird trotzdem alles, was sich teilen lässt — dieselbe Datenbank,
 * dasselbe Passwort, derselbe Container. Die Gesundheitsdaten liegen seit dem
 * Camino in `health_days`; ein zweites Projekt daneben aufzumachen, hieße sie
 * zu kopieren oder zu spiegeln, und beides ginge irgendwann auseinander.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

/* ---------------------------------------------------------------------------
 * Zuerst: die Rückkehr von Google.
 *
 * **Diese Adresse ist die Weiterleitungs-URI aus der Google Cloud Console.**
 * Sie war es schon, bevor hier eine Seite stand — Google schickt den Browser
 * nach der Zustimmung mit `?code=…` hierher zurück, und erst das Einlösen
 * dieses Codes macht aus der Zustimmung ein Token.
 *
 * Darum steht der Block **vor** allem anderen und beendet die Ausgabe selbst:
 * wer mit `?code=` kommt, will nicht die Seite sehen, sondern verbunden
 * werden. Wer ohne kommt, sieht die Seite.
 *
 * ⚠️ Die Adresse darf sich nicht ändern. In der Cloud Console steht
 * `https://pilger.milsh.com/gesundheit.php` eingetragen; eine andere Datei,
 * ein anderer Pfad oder eine Umleitung davor, und Google lehnt mit
 * `redirect_uri_mismatch` ab, bevor überhaupt jemand gefragt wird.
 * ------------------------------------------------------------------------ */
if (isset($_GET['code']) || isset($_GET['error'])) {
    require APP_ROOT . '/public/teile/google-rueckkehr.php';
    exit;
}

require APP_ROOT . '/src/gate.php';

$locked = !may_write();

$heute      = date('Y-m-d');
$gestern    = date('Y-m-d', strtotime('-1 day'));
$gesundheit = new Gesundheit($db);
$morgenpost = new Morgenpost($db, $gesundheit);
$essen      = new Essen($db);

$gStand = $gesundheit->stand();
$mStand = $morgenpost->stand();
$zahlen = $morgenpost->zahlen($heute);
$heutEssen = $essen->tag($heute);
$summe     = $essen->summe($heute);
$s         = $repo->settings();

/** Minuten als 6:29 h oder 34 Min. */
function h_dauer(?int $m): string
{
    if ($m === null) { return '—'; }
    return $m < 60 ? $m . ' Min' : intdiv($m, 60) . ':' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT) . ' h';
}

/** Eine Kennzahl mit ihrem Wochenvergleich. */
function h_kachel(string $name, ?string $wert, ?string $vergleich = null): string
{
    return '<div class="kachel"><b>' . h($wert ?? '—') . '</b><span>' . h($name) . '</span>'
        . ($vergleich !== null ? '<i>' . h($vergleich) . '</i>' : '') . '</div>';
}

$n = $zahlen['nacht'];
$g = $zahlen['gestern'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title>Gesundheit</title>
<link rel="stylesheet" href="assets/app.css">
<link rel="stylesheet" href="assets/gesundheit.css">
</head>
<body class="gsd-seite">

<header class="g-kopf">
  <div class="wrap">
    <div class="g-eyebrow">pilger.milsh.com</div>
    <h1>Gesundheit</h1>
    <p class="g-ziel">
      2027: <b>zehn bis fünfzehn Kilo</b> runter, mit Sport und Essen.
      <?php if (($s['ziel_gewicht_von'] ?? '') !== '' && ($s['ziel_gewicht_bis'] ?? '') !== ''): ?>
        Ziel <?= h((string) $s['ziel_gewicht_von']) ?>–<?= h((string) $s['ziel_gewicht_bis']) ?> kg.
      <?php endif; ?>
    </p>
    <nav class="g-nav"><a href="index.php">← Camino 2026</a></nav>
  </div>
</header>

<main class="wrap">

  <!-- ============ Heute in Zahlen ============ -->
  <section class="g-block">
    <h2>Die Nacht und gestern</h2>
    <div class="kacheln">
      <?php
        $v = static fn (string $f, callable $wie): ?string =>
            ($zahlen['vergleich'][$f]['woche'] ?? null) === null
                ? null : 'Woche ' . $wie($zahlen['vergleich'][$f]['woche']);

        echo h_kachel('geschlafen',
            $n ? h_dauer(isset($n['schlaf_min']) ? (int) $n['schlaf_min'] : null) : null,
            $v('schlaf_min', fn ($x) => h_dauer((int) round($x))));
        echo h_kachel('Tiefschlaf',
            $n && ($n['schlaf_tief_min'] ?? null) !== null ? h_dauer((int) $n['schlaf_tief_min']) : null);
        echo h_kachel('Ruhepuls',
            $g && ($g['hr_ruhe'] ?? null) !== null ? (int) $g['hr_ruhe'] . ' bpm' : null,
            $v('hr_ruhe', fn ($x) => round($x) . ' bpm'));
        echo h_kachel('Schritte gestern',
            $g && ($g['steps'] ?? null) !== null ? number_format((float) $g['steps'], 0, ',', '.') : null,
            $v('steps', fn ($x) => number_format($x, 0, ',', '.')));
        echo h_kachel('Gewicht',
            $g && ($g['gewicht_kg'] ?? null) !== null ? number_format((float) $g['gewicht_kg'], 1, ',', '.') . ' kg' : null,
            $v('gewicht_kg', fn ($x) => number_format($x, 1, ',', '.') . ' kg'));
      ?>
    </div>
    <?php if ($n === null): ?>
      <p class="g-hinweis">Für heute und gestern liegt kein Schlaf vor. Entweder hat die Uhr
        noch nicht synchronisiert, oder die Verbindung zu Google braucht das Schlaf-Recht —
        das gibt es erst, seit die Morgenpost gebaut wurde. Einmal neu verbinden hilft.</p>
    <?php endif; ?>
  </section>

  <!-- ============ Essen ============ -->
  <section class="g-block" id="uhr">
    <h2>Die Uhr</h2>
    <?php if (!$gStand['zugang']): ?>
      <p class="g-hinweis">Noch kein Google-Zugang hinterlegt — das steht im
        <a href="/#tagebuch">Camino-Plan unter Tagebuch</a>.</p>
    <?php elseif (!$gStand['verbunden']): ?>
      <p class="g-hinweis"><b>Nicht verbunden.</b> Ohne Verbindung bleiben
        Schlaf, Puls und Schritte leer.</p>
      <p><a class="tb-mini" id="gsdVerbinden" href="#">Mit Google verbinden</a></p>
    <?php else: ?>
      <p class="g-stand">
        Verbunden. <b><?= (int) $gStand['tage'] ?></b> Tag<?= (int) $gStand['tage'] === 1 ? '' : 'e' ?>
        in der Datenbank<?php if ($gStand['letzterTag']) { ?>, zuletzt
        <?= h(date('d.m.Y', strtotime((string) $gStand['letzterTag']))) ?><?php } ?>.
        <?php if ($gStand['geholt']): ?>
          <span class="g-klein">Zuletzt geholt: <?= h((string) $gStand['geholt']) ?>.</span>
        <?php endif; ?>
      </p>
      <?php if ($gStand['fehler']): ?>
        <p class="g-hinweis">Letzter Abruf meldete: <?= h((string) $gStand['fehler']) ?></p>
      <?php endif; ?>
      <p>
        <button type="button" class="tb-mini" id="gsdHolen">Jetzt holen</button>
        <span class="g-klein" id="gsdHolenHinweis"></span>
      </p>
    <?php endif; ?>
    <p class="g-klein">
      Die Uhr schickt nichts hierher. Sie gleicht sich mit der Google-App auf
      dem Handy ab, die App mit dem Google-Konto, und <b>dieser Server holt es
      dort ab</b> — jeden Morgen um 6:40 von selbst, bevor die Morgenpost
      geschrieben wird. Der Knopf ist nur für zwischendurch.
    </p>
  </section>

  <section class="g-block" id="essen">
    <h2>Essen &amp; Trinken</h2>
    <p class="g-text">
      Schreib hin, was es war — in Worten, nicht in Zahlen. <b>Zwei Eier, Toast,
      Kaffee mit Milch</b> reicht. Die Nährwerte schätzt Claude daraus; was dabei
      herauskommt, steht in der Zeile und lässt sich antippen und überschreiben.
      <?php if (!$essen->kannSchaetzen()): ?>
        <br><b class="schief">Ohne Claude-Schlüssel gibt es keine Zahlen</b> — eingetragen
        wird trotzdem, nachschätzen geht später.
      <?php endif; ?>
    </p>

    <form class="ess-neu" id="essNeu" onsubmit="return false">
      <input type="text" id="essText" placeholder="Was gab es?" autocomplete="off"<?= $locked ? ' disabled' : '' ?>>
      <input type="time" id="essZeit" value="<?= h(date('H:i')) ?>"<?= $locked ? ' disabled' : '' ?>>
      <button type="submit" id="essAdd"<?= $locked ? ' disabled' : '' ?>>Eintragen</button>
    </form>
    <p class="g-stand" id="essStand"></p>

    <div class="ess-summe" id="essSumme"
         data-ziel-kcal="<?= (int) $summe['ziel_kcal'] ?>"
         data-ziel-protein="<?= (int) $summe['ziel_protein_g'] ?>">
      <?php require __DIR__ . '/teile/essen-summe.php'; ?>
    </div>

    <details class="g-rechnung">
      <summary>Woher die <?= (int) $summe['ziel_kcal'] ?> kcal kommen</summary>
      <div>
        <p>
          Grundumsatz nach Mifflin-St Jeor für <b>183 cm, 47 Jahre</b>, mal
          <b>1,5</b> für Bürojob mit Kraft dreimal die Woche — macht bei 93 kg
          rund <b>2.770 kcal</b> Umsatz am Tag, bei 85 kg noch rund 2.650.
        </p>
        <p>
          Zehn bis fünfzehn Kilo in einem Jahr sind 0,19 bis 0,29 kg die Woche.
          Ein Kilo Fett sind rund 7.000 kcal, also <b>190 bis 290 kcal Defizit
          am Tag</b> — gerundet 300. Bleiben <b><?= (int) $summe['ziel_kcal'] ?> kcal</b>
          zu essen.
        </p>
        <p>
          <b><?= (int) $summe['ziel_protein_g'] ?> g Protein</b> sind rund 1,7 g
          je Kilo Ausgangsgewicht. Im Defizit mit Krafttraining ist das die
          Größe, bei der das abgenommene Gewicht eher Fett als Muskel ist.
        </p>
        <p class="g-klein">
          Das sind gerechnete Schätzungen, keine Messungen. <b>Die Waage über
          zwei, drei Wochen ist die einzige Rückmeldung, die zählt:</b> bewegt
          sich nichts, war die Schätzung zu hoch; geht es schneller als ein
          Viertelkilo die Woche, zu niedrig. Ärztlicher Rat ist das alles nicht.
        </p>
      </div>
    </details>

    <ul class="ess-liste" id="essListe">
      <?php foreach ($heutEssen as $z): ?>
        <?php require __DIR__ . '/teile/essen-zeile.php'; ?>
      <?php endforeach; ?>
    </ul>
    <?php if (!$heutEssen): ?>
      <p class="g-leer" id="essLeer">Heute noch nichts eingetragen.</p>
    <?php endif; ?>
  </section>

  <!-- ============ Morgenpost ============ -->
  <section class="g-block">
    <h2>Morgenpost</h2>
    <?php require __DIR__ . '/teile/morgenpost-karte.php'; ?>
  </section>

  <!-- ============ Google Health ============ -->
  <section class="g-block">
    <h2>Woher die Zahlen kommen</h2>
    <p class="g-text">
      Schlaf, Puls, Schritte und Gewicht holt der Server nachts aus deinem
      <b>Google-Health-Konto</b>, das auf die Fitbit-Daten zeigt.
      <?php if ($gStand['verbunden']): ?>
        Verbunden<?= $gStand['tage'] ? ', ' . (int) $gStand['tage'] . ' Tage in der Datenbank' : '' ?>.
      <?php else: ?>
        <b class="schief">Noch nicht verbunden.</b>
      <?php endif; ?>
      Eingerichtet wird das weiterhin im Camino-Plan unter <i>Tagebuch</i> —
      <a href="index.php#tagebuch">dort entlang</a>.
    </p>
    <p class="g-klein">
      <b>Essen und Trinken kommen dort nicht her und können es nicht.</b> Google
      hat für Ernährung nur ein Schreibrecht, kein Leserecht — herausholen lässt
      sich nichts. Deshalb das Feld oben.
    </p>
  </section>

</main>

<footer class="g-fuss">
  <div class="wrap">
    <span>Gesundheit · <?= h(date('d.m.Y')) ?></span>
    <span><a href="index.php">Camino 2026</a></span>
  </div>
</footer>

<script>window.PILGER_HEUTE = <?= json_encode($heute) ?>;</script>
<script src="assets/gesundheit.js"></script>
</body>
</html>
