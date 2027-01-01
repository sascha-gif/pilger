<?php
declare(strict_types=1);

/**
 * Die Morgenpost anstossen — von der Kommandozeile, nicht aus dem Browser.
 *
 *     docker compose exec -T app php ops/morgenpost.php            verschickt
 *     docker compose exec -T app php ops/morgenpost.php --trocken  zeigt nur
 *
 * Der Zeitgeber auf dem Server ruft die erste Form auf. Die zweite ist zum
 * Nachsehen, wie der Report heute aussaehe, ohne dass eine Mail rausgeht.
 *
 * Warum nicht als Seite mit einem Knopf: weil genau das der Punkt war, den
 * Sascha loswerden wollte. Ein Knopf, den jemand druecken muss, ist kein
 * Ersatz fuer ein Abo, das von selbst laeuft.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

$trocken = in_array('--trocken', $argv, true);

$morgenpost = new Morgenpost($db, new Gesundheit($db));
$stand      = $morgenpost->stand();

/* Ausgeschaltet heisst ausgeschaltet — aber ein Trockenlauf geht trotzdem,
   sonst liesse sich nicht ausprobieren, bevor man einschaltet. */
if (!$trocken && !$stand['an']) {
    fwrite(STDERR, "Die Morgenpost ist ausgeschaltet (morgenpost_an = 0).\n");
    exit(0);
}

if (!$stand['bereit']) {
    fwrite(STDERR, 'Es fehlt noch: ' . implode(', ', $stand['fehlt']) . "\n");
    if (!$trocken) {
        exit(1);
    }
}

$e = $morgenpost->lauf($trocken);

if (!($e['ok'] ?? false)) {
    fwrite(STDERR, 'Morgenpost fehlgeschlagen: ' . ($e['meldung'] ?? 'kein Grund genannt') . "\n");
    exit(1);
}

if ($trocken) {
    echo "Betreff: ", $e['betreff'], "\n\n", $e['text'], "\n";
    exit(0);
}

echo 'Verschickt an ', $e['an'], ': ', $e['betreff'], "\n";
