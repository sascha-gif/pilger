<?php
/**
 * JSON-Schnittstelle für alle Änderungen aus der Oberfläche.
 * Erwartet POST mit JSON-Body: {"action":"...", ...}
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'Nur POST erlaubt.'], 405);
}

$raw  = file_get_contents('php://input') ?: '';
$body = json_decode($raw, true);
if (!is_array($body)) {
    json_out(['ok' => false, 'error' => 'Ungültiger JSON-Body.'], 400);
}

if (!may_write()) {
    json_out(['ok' => false, 'error' => 'Nicht angemeldet.'], 403);
}

$action = (string) ($body['action'] ?? '');
$id     = isset($body['id']) ? (int) $body['id'] : 0;

/** Wert aus dem Body als Zahl oder null lesen. */
$asFloat = static function ($value): ?float {
    if ($value === null || $value === '') {
        return null;
    }
    if (is_string($value)) {
        $value = str_replace(',', '.', trim($value));
    }
    if (!is_numeric($value)) {
        return null;
    }
    return round((float) $value, 2);
};

try {
    switch ($action) {

        case 'pack.toggle':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $checked = !empty($body['checked']);
            if (!$repo->togglePackItem($id, $checked)) {
                json_out(['ok' => false, 'error' => 'Eintrag nicht gefunden.'], 404);
            }
            $p = $repo->packProgress();
            json_out(['ok' => true, 'checked' => $checked, 'done' => $p['done'], 'total' => $p['total']]);
            // no break — json_out beendet

        case 'cost.set':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $amount = $asFloat($body['amount'] ?? null);
            if ($amount !== null && ($amount < 0 || $amount > 1000000)) {
                json_out(['ok' => false, 'error' => 'Betrag außerhalb des gültigen Bereichs.'], 422);
            }
            if (!$repo->setCostAmount($id, $amount)) {
                json_out(['ok' => false, 'error' => 'Position nicht gefunden.'], 404);
            }
            $total = $repo->costTotal();
            json_out([
                'ok'              => true,
                'amount'          => $amount,
                'total'           => $total,
                'total_formatted' => money($total),
            ]);

        case 'weight.set':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $actual = $asFloat($body['actual'] ?? null);
            if ($actual !== null && ($actual < 30 || $actual > 300)) {
                json_out(['ok' => false, 'error' => 'Gewicht außerhalb des gültigen Bereichs (30–300 kg).'], 422);
            }
            if (!$repo->setWeightActual($id, $actual)) {
                json_out(['ok' => false, 'error' => 'Woche nicht gefunden.'], 404);
            }
            json_out([
                'ok'     => true,
                'actual' => $actual,
                'latest' => $repo->latestWeight(),
            ]);

        case 'stage.done':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $done = !empty($body['done']);
            if (!$repo->setStageDone($id, $done)) {
                json_out(['ok' => false, 'error' => 'Etappe nicht gefunden.'], 404);
            }
            json_out(['ok' => true, 'done' => $done, 'weg' => $repo->wegProgress(), 'stempel' => $repo->stempelProgress()]);

        case 'stage.stamps':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            if (!$repo->setStageStamps($id, (int) ($body['stamps'] ?? 0))) {
                json_out(['ok' => false, 'error' => 'Etappe nicht gefunden.'], 404);
            }
            json_out(['ok' => true, 'stempel' => $repo->stempelProgress()]);

        case 'equip.toggle':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $checked = !empty($body['checked']);
            if (!$repo->toggleEquipmentItem($id, $checked)) {
                json_out(['ok' => false, 'error' => 'Punkt nicht gefunden.'], 404);
            }
            $e = $repo->equipmentProgress();
            json_out(['ok' => true, 'checked' => $checked, 'done' => $e['done'], 'total' => $e['total']]);

        case 'stage.update':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $fields = array_intersect_key($body, array_flip(['target', 'note', 'booking_url', 'booking_label']));
            if (!$repo->updateStage($id, $fields)) {
                json_out(['ok' => false, 'error' => 'Etappe nicht gefunden oder nichts zu ändern.'], 404);
            }
            json_out(['ok' => true]);

        case 'tagebuch.text':
            $text = trim((string) ($body['text'] ?? ''));
            if ($text === '') {
                json_out(['ok' => false, 'error' => 'Der Eintrag ist leer.'], 422);
            }
            $tagebuch = new Tagebuch($db, $repo);
            $eintrag  = $tagebuch->schreibeText(
                isset($body['stage']) && $body['stage'] !== '' ? (int) $body['stage'] : null,
                isset($body['tag']) && $body['tag'] !== '' ? substr((string) $body['tag'], 0, 10) : null,
                mb_substr($text, 0, 20000),
                isset($body['client_id']) ? substr((string) $body['client_id'], 0, 64) : null
            );
            json_out(['ok' => true, 'eintrag' => $eintrag]);

        case 'tagebuch.aendern':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $tagebuch = new Tagebuch($db, $repo);
            if (!$tagebuch->aendereText($id, mb_substr(trim((string) ($body['text'] ?? '')), 0, 20000))) {
                json_out(['ok' => false, 'error' => 'Eintrag nicht gefunden.'], 404);
            }
            json_out(['ok' => true, 'eintrag' => $tagebuch->eintrag($id)]);

        case 'foto.daten':
            /* Ein Foto als JSON statt als multipart/form-data.
        
               Auf dem Server von Sascha scheitern Fotos seit Tagen mit
               „Es kam keine Datei an" — bei 0,7 MB, waehrend Sprachnotizen
               ueber denselben Weg durchgehen. Woran das liegt, sagt die
               Diagnose in upload.php; bis dahin braucht es einen Weg, der
               nachweislich funktioniert. JSON tut es: Texteintraege kommen
               genau so an.
        
               Teurer ist es auch: Base64 blaeht die Daten um ein Drittel auf.
               Deshalb ist das der Rueckfall und nicht der Normalweg. */
            $roh = (string) ($body['daten'] ?? '');
            if ($roh === '') {
                json_out(['ok' => false, 'error' => 'Keine Bilddaten mitgeschickt.'], 422);
            }
            // Ein data:-Praefix darf dabei sein, muss aber nicht.
            if (str_contains($roh, ',') && str_starts_with($roh, 'data:')) {
                $roh = substr($roh, strpos($roh, ',') + 1);
            }
            $bytes = base64_decode($roh, true);
            if ($bytes === false || $bytes === '') {
                json_out(['ok' => false, 'error' => 'Die Bilddaten sind nicht lesbar (Base64).'], 422);
            }

            $tmp = tempnam(sys_get_temp_dir(), 'pilgerfoto');
            if ($tmp === false || file_put_contents($tmp, $bytes) === false) {
                json_out(['ok' => false, 'error' => 'Das Bild konnte nicht zwischengespeichert werden.'], 500);
            }

            try {
                $tagebuch = new Tagebuch($db, $repo);
                $foto = $tagebuch->nimmFoto(
                    ['tmp_name' => $tmp, 'name' => substr((string) ($body['name'] ?? 'bild.jpg'), 0, 120)],
                    isset($body['stage']) && $body['stage'] !== '' ? (int) $body['stage'] : null,
                    isset($body['entry']) && $body['entry'] !== '' ? (int) $body['entry'] : null,
                    isset($body['client_id']) ? substr((string) $body['client_id'], 0, 64) : null,
                    isset($body['aufgenommen']) && $body['aufgenommen'] !== ''
                        ? substr((string) $body['aufgenommen'], 0, 32) : null,
                    koordinate($body['lat'] ?? null, 90.0),
                    koordinate($body['lng'] ?? null, 180.0)
                );
            } finally {
                // nimmFoto verschiebt die Datei; bleibt sie liegen, weg damit.
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
            json_out(['ok' => true, 'art' => 'foto', 'foto' => $foto, 'weg' => 'json']);

        case 'route.gpx.loeschen':
            // Zurueck zu den Stuetzpunkten von Hand.
            $db->run("DELETE FROM map_routes WHERE quelle = 'gpx'");
            json_out(['ok' => true]);

        case 'tagebuch.tag':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $tagebuch = new Tagebuch($db, $repo);
            try {
                $geaendert = $tagebuch->aendereTag(
                    $id,
                    isset($body['tag']) && $body['tag'] !== '' ? substr((string) $body['tag'], 0, 10) : null,
                    isset($body['stage']) && $body['stage'] !== '' ? (int) $body['stage'] : null
                );
            } catch (InvalidArgumentException $e) {
                json_out(['ok' => false, 'error' => $e->getMessage()], 422);
            }
            if (!$geaendert) {
                json_out(['ok' => false, 'error' => 'Eintrag nicht gefunden.'], 404);
            }
            json_out(['ok' => true, 'eintrag' => $tagebuch->eintrag($id)]);

        case 'tagebuch.loeschen':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $tagebuch = new Tagebuch($db, $repo);
            if (!$tagebuch->loescheEintrag($id)) {
                json_out(['ok' => false, 'error' => 'Eintrag nicht gefunden.'], 404);
            }
            json_out(['ok' => true]);

        case 'tagebuch.veredeln':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $tagebuch = new Tagebuch($db, $repo);
            $ergebnis = $tagebuch->veredele($id);
            json_out($ergebnis, empty($ergebnis['ok']) ? 422 : 200);

        case 'foto.bildtext':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $tagebuch = new Tagebuch($db, $repo);
            if (!$tagebuch->setzeBildtext($id, mb_substr(trim((string) ($body['text'] ?? '')), 0, 500))) {
                json_out(['ok' => false, 'error' => 'Foto nicht gefunden.'], 404);
            }
            json_out(['ok' => true]);

        case 'foto.loeschen':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $tagebuch = new Tagebuch($db, $repo);
            if (!$tagebuch->loescheFoto($id)) {
                json_out(['ok' => false, 'error' => 'Foto nicht gefunden.'], 404);
            }
            json_out(['ok' => true]);

        case 'essen.eintragen':
            /* In Worten rein, Zahlen raus. Claude schaetzt einmal beim
               Eintragen — fehlt der Schluessel, steht der Eintrag trotzdem da,
               nur ohne Zahlen. */
            $essen = new Essen($db);
            $e = $essen->eintragen(
                (string) ($body['text'] ?? ''),
                isset($body['tag']) && $body['tag'] !== '' ? substr((string) $body['tag'], 0, 10) : null,
                isset($body['zeit']) && $body['zeit'] !== '' ? substr((string) $body['zeit'], 0, 5) : null
            );
            /* Die fertige Zeile gleich mitschicken. Sie entsteht aus
               derselben Datei, die auch die Seite benutzt — zwei Fassungen
               derselben Zeile, eine in PHP und eine in JavaScript, laufen
               auseinander, sobald jemand eine davon anfasst. */
            $zeileHtml = '';
            if (($e['ok'] ?? false) && isset($e['eintrag'])) {
                $z      = $e['eintrag'];
                $locked = false;            // wer eintragen darf, darf auch ändern
                ob_start();
                require APP_ROOT . '/public/teile/essen-zeile.php';
                $zeileHtml = (string) ob_get_clean();
            }
            json_out(
                $e + ['summe' => $essen->summe($body['tag'] ?? null), 'zeile_html' => $zeileHtml],
                ($e['ok'] ?? false) ? 200 : 422
            );

        case 'essen.korrigieren':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $essen = new Essen($db);
            if (!$essen->korrigieren($id, $body)) {
                json_out(['ok' => false, 'error' => 'Nichts geändert.'], 422);
            }
            $eintrag = $essen->eintrag($id);
            json_out(['ok' => true, 'eintrag' => $eintrag, 'summe' => $essen->summe($eintrag['day_iso'] ?? null)]);

        case 'essen.loeschen':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $essen   = new Essen($db);
            $eintrag = $essen->eintrag($id);
            if ($eintrag === null || !$essen->loeschen($id)) {
                json_out(['ok' => false, 'error' => 'Eintrag nicht gefunden.'], 404);
            }
            json_out(['ok' => true, 'summe' => $essen->summe($eintrag['day_iso'])]);

        case 'morgenpost.setzen':
            /* Die Zugangsdaten fuers Postfach. Zurueckgegeben wird nie das
               Passwort, nur ob eines da ist — wie bei den anderen Schluesseln. */
            foreach (['mail_host', 'mail_port', 'mail_user', 'mail_pass',
                      'mail_von', 'mail_an', 'morgenpost_an'] as $feld) {
                if (array_key_exists($feld, $body)) {
                    $wert = trim((string) $body[$feld]);
                    $db->setSetting($feld, $wert === '' ? null : $wert);
                }
            }
            json_out(['ok' => true, 'stand' => (new Morgenpost($db, new Gesundheit($db)))->stand()]);

        case 'morgenpost.probe':
            /* Einmal wirklich verschicken, bevor man dem Zeitgeber traut.
               Ein Trockenlauf prueft das Postfach naemlich gerade nicht. */
            $morgenpost = new Morgenpost($db, new Gesundheit($db));
            $e = $morgenpost->lauf(false);
            json_out($e + ['stand' => $morgenpost->stand()], ($e['ok'] ?? false) ? 200 : 422);

        case 'schluessel.setzen':
            // Die Schlüssel für Transkription und Glättung. Zurückgegeben wird
            // nie der Wert, nur ob einer da ist.
            $tagebuch = new Tagebuch($db, $repo);
            foreach (['openai_key', 'anthropic_key', 'claude_model'] as $feld) {
                if (array_key_exists($feld, $body)) {
                    $wert = trim((string) $body[$feld]);
                    $tagebuch->setzeEinstellung($feld, $wert === '' ? null : $wert);
                }
            }
            json_out([
                'ok'     => true,
                'kann'   => $tagebuch->faehigkeiten(),
                'pruefe' => $tagebuch->pruefeAlles(),
            ]);

        /* ---- Grosse Dateien in Stuecken -----------------------------------
           Ein Handyvideo passt nicht in `post_max_size`, und auf einem
           Mobilnetz bricht ein Upload am Stueck ohnehin irgendwann ab. Also
           in Brocken: jeder fuer sich, was liegt bleibt liegen. */
        case 'datei.anfang':
            $st = new Stueckweise();
            json_out(['ok' => true, 'marke' => $st->beginne(), 'max' => Stueckweise::MAX_BYTES]);

        case 'datei.stueck':
            $st    = new Stueckweise();
            $marke = (string) ($body['marke'] ?? '');
            $daten = (string) ($body['daten'] ?? '');
            if ($daten === '') {
                json_out(['ok' => false, 'error' => 'Das Stück war leer.'], 422);
            }
            try {
                $liegt = $st->nimm($marke, $daten);
            } catch (Throwable $e) {
                json_out(['ok' => false, 'error' => $e->getMessage()], 422);
            }
            json_out(['ok' => true, 'liegt' => $liegt]);

        case 'datei.stand':
            $st = new Stueckweise();
            json_out(['ok' => true, 'liegt' => $st->stand((string) ($body['marke'] ?? ''))]);

        case 'datei.fertig':
            /* Zusammengesetzt ist die Datei schon — hier wird nur noch
               entschieden, was sie ist, und der Eintrag dazu angelegt. */
            $st    = new Stueckweise();
            $marke = (string) ($body['marke'] ?? '');
            try {
                $quelle = $st->fertig($marke);
            } catch (Throwable $e) {
                json_out(['ok' => false, 'error' => $e->getMessage()], 422);
            }

            $tagebuch = new Tagebuch($db, $repo);
            $name     = substr((string) ($body['name'] ?? 'datei'), 0, 160);
            $stageId  = isset($body['stage']) && $body['stage'] !== '' ? (int) $body['stage'] : null;
            $entryId  = isset($body['entry']) && $body['entry'] !== '' ? (int) $body['entry'] : null;
            $clientId = isset($body['client_id']) ? substr((string) $body['client_id'], 0, 64) : null;
            $wann     = isset($body['aufgenommen']) && $body['aufgenommen'] !== ''
                ? substr((string) $body['aufgenommen'], 0, 32) : null;
            $lat      = koordinate($body['lat'] ?? null, 90.0);
            $lng      = koordinate($body['lng'] ?? null, 180.0);

            try {
                if (($body['art'] ?? 'foto') === 'video') {
                    $eintrag = $tagebuch->nimmVideo(
                        $quelle, $name, $stageId, $entryId, $clientId, $wann, $lat, $lng,
                        isset($body['dauer']) && $body['dauer'] !== '' ? (int) $body['dauer'] : null,
                        isset($body['standbild']) ? (string) $body['standbild'] : null
                    );
                } else {
                    $eintrag = $tagebuch->nimmFoto(
                        ['tmp_name' => $quelle, 'name' => $name],
                        $stageId, $entryId, $clientId, $wann, $lat, $lng
                    );
                }
            } finally {
                // nimmFoto/nimmVideo verschieben die Datei; bleibt sie liegen, weg damit.
                $st->verwirf($marke);
            }
            json_out(['ok' => true, 'art' => 'foto', 'foto' => $eintrag, 'weg' => 'stueckweise']);

        /* ---- Der lange Link fuers Journal --------------------------------- */
        case 'journal.freigabe':
            $tagebuch = new Tagebuch($db, $repo);
            $wie = (string) ($body['wie'] ?? 'neu');

            if ($wie === 'aus') {
                // Der alte Link ist damit tot. Wer ihn hat, sieht nichts mehr.
                $tagebuch->setzeEinstellung('journal_token', null);
                json_out(['ok' => true, 'an' => false, 'link' => null]);
            }

            $token = bin2hex(random_bytes(32));
            $tagebuch->setzeEinstellung('journal_token', $token);
            json_out(['ok' => true, 'an' => true, 'link' => journal_link($token)]);

        case 'schluessel.pruefen':
            $tagebuch = new Tagebuch($db, $repo);
            json_out(['ok' => true, 'pruefe' => $tagebuch->pruefeAlles()]);

        case 'todo.toggle':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            if (!$repo->toggleTodo($id, !empty($body['done']))) {
                json_out(['ok' => false, 'error' => 'Punkt nicht gefunden.'], 404);
            }
            json_out(['ok' => true] + $repo->todoProgress());

        case 'todo.notiz':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            $repo->setTodoNotiz($id, mb_substr(trim((string) ($body['notiz'] ?? '')), 0, 200));
            json_out(['ok' => true]);

        case 'todo.neu':
            $titel = trim((string) ($body['titel'] ?? ''));
            if ($titel === '') {
                json_out(['ok' => false, 'error' => 'Ohne Text geht es nicht.'], 422);
            }
            json_out(['ok' => true, 'todo' => $repo->addTodo(mb_substr($titel, 0, 200))] + $repo->todoProgress());

        case 'todo.loeschen':
            if ($id <= 0) {
                json_out(['ok' => false, 'error' => 'Ungültige ID.'], 400);
            }
            if (!$repo->deleteTodo($id)) {
                json_out(['ok' => false, 'error' => 'Punkt nicht gefunden.'], 404);
            }
            json_out(['ok' => true] + $repo->todoProgress());

        case 'gesundheit.zugang':
            $gesundheit = new Gesundheit($db);
            $gesundheit->zugangSetzen(
                array_key_exists('client_id', $body) ? (string) $body['client_id'] : null,
                array_key_exists('client_secret', $body) ? (string) $body['client_secret'] : null
            );
            json_out(['ok' => true, 'stand' => $gesundheit->stand(), 'url' => $gesundheit->anmeldeUrl()]);

        case 'gesundheit.holen':
            $gesundheit = new Gesundheit($db);
            // Standard: die letzten 30 Tage. Der Camino selbst wird mit
            // ausdruecklichem Zeitraum nachgeholt.
            $von = isset($body['von']) ? substr((string) $body['von'], 0, 10) : date('Y-m-d', strtotime('-30 days'));
            $bis = isset($body['bis']) ? substr((string) $body['bis'], 0, 10) : date('Y-m-d');
            $e = $gesundheit->holen($von, $bis);
            json_out($e + ['stand' => $gesundheit->stand()], $e['ok'] ? 200 : 422);

        case 'gesundheit.trennen':
            $gesundheit = new Gesundheit($db);
            $gesundheit->trennen();
            json_out(['ok' => true, 'stand' => $gesundheit->stand()]);

        case 'wetter':
            // Kann ein paar Sekunden dauern — deshalb ruft die Seite das erst
            // nach dem Rendern auf und nicht beim Aufbau.
            $aussen = new Aussen($db, $repo);
            json_out(['ok' => true] + $aussen->wetter(!empty($body['erneuern'])));

        case 'hoehen':
            $aussen = new Aussen($db, $repo);
            json_out(['ok' => true] + $aussen->hoehen(!empty($body['erneuern'])));

        case 'state':
            $p = $repo->packProgress();
            $total = $repo->costTotal();
            json_out([
                'ok'      => true,
                'pack'    => $p,
                'equip'   => $repo->equipmentProgress(),
                'weg'     => $repo->wegProgress(),
                'stempel' => $repo->stempelProgress(),
                'costs'   => ['total' => $total, 'total_formatted' => money($total)],
                'weight'  => ['latest' => $repo->latestWeight()],
            ]);

        default:
            json_out(['ok' => false, 'error' => 'Unbekannte Aktion: ' . $action], 400);
    }
} catch (Throwable $e) {
    $debug = !empty($config['debug']);
    json_out([
        'ok'    => false,
        'error' => $debug ? $e->getMessage() : 'Serverfehler beim Speichern.',
    ], 500);
}
