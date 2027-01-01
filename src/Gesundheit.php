<?php
declare(strict_types=1);

/**
 * Schritte, Kalorien und Puls aus dem Google-Health-Konto.
 *
 * Wichtig zur Einordnung, weil es sich oft anders herum herumspricht:
 * Google Fit ist für uns tot. Neue Entwickler nimmt die Fit-REST-Schnittstelle
 * seit dem 1. Mai 2024 nicht mehr an, und Ende 2026 wird sie abgeschaltet.
 * Health Connect ist der Nachfolger, läuft aber ausschließlich auf dem Gerät —
 * ein Server kommt da nie heran. Der einzige Weg von hier aus ist die
 * Google Health API (health.googleapis.com/v4), die das Fitbit-Konto liest.
 *
 * Aufbau und Feldnamen unten stammen aus Googles eigenem Discovery-Dokument
 * (`health.googleapis.com/$discovery/rest?version=v4`), nicht aus zweiter Hand.
 *
 * Fehlt ein Tag in der Antwort, hat das Gerät an dem Tag nicht synchronisiert.
 * Das ist nicht dasselbe wie null Schritte und wird deshalb auch nicht als
 * Null gespeichert.
 */
final class Gesundheit
{
    private const AUTH   = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN  = 'https://oauth2.googleapis.com/token';
    private const WIDERRUF = 'https://oauth2.googleapis.com/revoke';
    private const BASIS  = 'https://health.googleapis.com/v4/users/me/dataTypes/';

    /**
     * Ohne diese Rechte gibt es weder Schritte noch Ruhepuls noch Schlaf.
     *
     * Schlaf hat bei Google ein **eigenes** Recht und faellt nicht unter
     * „activity_and_fitness". Wer sich vor dieser Zeile verbunden hat, hat es
     * nicht erteilt und muss die Verbindung einmal neu herstellen — die
     * Oberflaeche sagt das auch.
     *
     * Was es hier nicht gibt: Essen und Trinken. Google kennt dafuer nur
     * `nutrition.writeonly`; ein Leserecht existiert in der ganzen
     * Schnittstelle nicht. Hineinschreiben ja, herausholen nein.
     */
    private const RECHTE = [
        'https://www.googleapis.com/auth/googlehealth.activity_and_fitness.readonly',
        'https://www.googleapis.com/auth/googlehealth.health_metrics_and_measurements.readonly',
        'https://www.googleapis.com/auth/googlehealth.sleep.readonly',
    ];

    /**
     * Datentypen und ihre Fenstergrenze. Google lässt für Puls, aktive Minuten
     * und Kalorien nur 14 Tage je Anfrage zu, für den Rest 90.
     */
    private const TYPEN = [
        'steps'          => 90,
        'distance'       => 90,
        'total-calories' => 14,
        'heart-rate'     => 14,
        'active-minutes' => 14,
        'weight'         => 90,
    ];

    /**
     * Der Ruhepuls kann kein dailyRollUp — Google sagt das wörtlich:
     * „DailyRollup is not supported for data type daily-resting-heart-rate,
     * but the following actions are supported: list, reconcile". Er wird
     * deshalb über `list` mit Datumsfilter geholt. Im Pfad steht der Typ mit
     * Bindestrichen, im Filter mit Unterstrichen — so steht es in der
     * Beschreibung des Filters.
     */
    private const TAGESWERTE = [
        'daily-resting-heart-rate' => 'daily_resting_heart_rate',
    ];

    public function __construct(private Database $db)
    {
    }

    /* ================= Einstellungen ===================================== */

    private function wert(string $key): ?string
    {
        $v = $this->db->value('SELECT svalue FROM settings WHERE skey = ?', [$key]);
        return ($v === null || $v === '') ? null : (string) $v;
    }

    private function setze(string $key, ?string $wert): void
    {
        $this->db->setSetting($key, $wert);
    }

    public function zugangSetzen(?string $clientId, ?string $secret): void
    {
        if ($clientId !== null) { $this->setze('google_client_id', trim($clientId)); }
        if ($secret !== null)   { $this->setze('google_client_secret', trim($secret)); }
    }

    public function stand(): array
    {
        $letzter = $this->db->value('SELECT MAX(day_iso) FROM health_days');
        return [
            'zugang'    => $this->wert('google_client_id') !== null && $this->wert('google_client_secret') !== null,
            'client_id' => $this->wert('google_client_id'),
            'verbunden' => $this->wert('google_refresh_token') !== null,
            'letzterTag' => $letzter === null ? null : (string) $letzter,
            'geholt'    => $this->wert('google_health_stand'),
            'tage'      => (int) $this->db->value('SELECT COUNT(*) FROM health_days'),
            'fehler'    => $this->wert('google_health_fehler'),
        ];
    }

    /* ================= Anmeldung bei Google ============================== */

    public function weiterleitung(): string
    {
        $schema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https' ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'pilger.milsh.com');
        return $schema . '://' . $host . '/gesundheit.php';
    }

    public function anmeldeUrl(): ?string
    {
        $id = $this->wert('google_client_id');
        if ($id === null) {
            return null;
        }
        $staat = bin2hex(random_bytes(16));
        $_SESSION['google_state'] = $staat;

        return self::AUTH . '?' . http_build_query([
            'client_id'     => $id,
            'redirect_uri'  => $this->weiterleitung(),
            'response_type' => 'code',
            'scope'         => implode(' ', self::RECHTE),
            // Ohne beides gibt es kein Aktualisierungs-Token, und dann wäre
            // nach einer Stunde Schluss.
            'access_type'   => 'offline',
            'prompt'        => 'consent',
            'state'         => $staat,
        ]);
    }

    /** @return array{ok:bool,meldung:string} */
    public function codeEinloesen(string $code, string $staat): array
    {
        if (!hash_equals((string) ($_SESSION['google_state'] ?? ''), $staat)) {
            return ['ok' => false, 'meldung' => 'Die Rückmeldung passt nicht zur Anfrage. Bitte noch einmal verbinden.'];
        }
        unset($_SESSION['google_state']);

        $antwort = $this->postForm(self::TOKEN, [
            'code'          => $code,
            'client_id'     => (string) $this->wert('google_client_id'),
            'client_secret' => (string) $this->wert('google_client_secret'),
            'redirect_uri'  => $this->weiterleitung(),
            'grant_type'    => 'authorization_code',
        ]);

        if (!isset($antwort['refresh_token'])) {
            $grund = $antwort['error_description'] ?? $antwort['error'] ?? 'keine Antwort';
            return ['ok' => false, 'meldung' => 'Google hat kein Dauer-Token geschickt: ' . $grund];
        }

        $this->setze('google_refresh_token', (string) $antwort['refresh_token']);
        $this->setze('google_access_token', (string) ($antwort['access_token'] ?? ''));
        $this->setze('google_token_ablauf', (string) (time() + (int) ($antwort['expires_in'] ?? 3600) - 60));
        $this->setze('google_health_fehler', null);

        // Google verrät hier, ob die App noch im Testbetrieb steht: dann läuft
        // das Dauer-Token nach einer Woche ab. Das gehört gesagt, bevor es
        // mitten auf dem Camino auffällt.
        $ablauf = isset($antwort['refresh_token_expires_in'])
            ? (int) $antwort['refresh_token_expires_in'] : 0;
        $hinweis = $ablauf > 0 && $ablauf < 40 * 86400
            ? ' Achtung: die Verbindung läuft in ' . (int) round($ablauf / 86400) . ' Tagen ab, weil die App '
              . 'in der Google Cloud noch auf „Testing" steht. Auf „In production" umstellen, dann bleibt sie.'
            : '';

        return ['ok' => true, 'meldung' => 'Verbunden.' . $hinweis];
    }

    public function trennen(): void
    {
        $token = $this->wert('google_refresh_token');
        if ($token !== null) {
            $this->postForm(self::WIDERRUF, ['token' => $token]);
        }
        foreach (['google_refresh_token', 'google_access_token', 'google_token_ablauf', 'google_health_fehler'] as $k) {
            $this->setze($k, null);
        }
    }

    private function zugriffsToken(): ?string
    {
        $ablauf = (int) ($this->wert('google_token_ablauf') ?? 0);
        $token  = $this->wert('google_access_token');
        if ($token !== null && $ablauf > time()) {
            return $token;
        }

        $refresh = $this->wert('google_refresh_token');
        if ($refresh === null) {
            return null;
        }

        $antwort = $this->postForm(self::TOKEN, [
            'client_id'     => (string) $this->wert('google_client_id'),
            'client_secret' => (string) $this->wert('google_client_secret'),
            'refresh_token' => $refresh,
            'grant_type'    => 'refresh_token',
        ]);

        if (!isset($antwort['access_token'])) {
            // invalid_grant heißt fast immer: Token abgelaufen oder Zugriff
            // entzogen. Dann ist die Verbindung weg und muss neu gemacht werden.
            $grund = $antwort['error'] ?? 'unbekannt';
            $this->setze('google_health_fehler', $grund === 'invalid_grant'
                ? 'Die Verbindung zu Google ist abgelaufen — bitte neu verbinden.'
                : 'Google antwortet nicht wie erwartet: ' . $grund);
            if ($grund === 'invalid_grant') {
                $this->setze('google_refresh_token', null);
            }
            return null;
        }

        $this->setze('google_access_token', (string) $antwort['access_token']);
        $this->setze('google_token_ablauf', (string) (time() + (int) ($antwort['expires_in'] ?? 3600) - 60));
        return (string) $antwort['access_token'];
    }

    /* ================= Daten holen ======================================= */

    /**
     * Tage von `$von` bis `$bis` (jeweils einschließlich) holen und ablegen.
     *
     * @return array{ok:bool,meldung:string,tage:int}
     */
    public function holen(string $von, string $bis): array
    {
        $token = $this->zugriffsToken();
        if ($token === null) {
            return ['ok' => false, 'meldung' => $this->wert('google_health_fehler') ?? 'Nicht mit Google verbunden.', 'tage' => 0];
        }

        $gesammelt = [];
        $bericht   = [];

        // Nach einem Tag zu fragen, der noch läuft, weist Google ab. Der
        // Hauptabruf geht deshalb nur bis gestern; der heutige Tag wird danach
        // gesondert versucht, und wenn er nicht geht, fällt er still weg statt
        // den ganzen Abruf zu verhageln.
        $gestern = date('Y-m-d', strtotime('-1 day'));
        $heute   = date('Y-m-d');
        $bisEcht = $bis > $gestern ? $gestern : $bis;

        if ($von > $bisEcht) {
            $von = $bisEcht;
        }
        $bis = $bisEcht;

        foreach (self::TYPEN as $typ => $maxTage) {
            $treffer = 0;
            $fehler  = null;

            foreach ($this->abschnitte($von, $bis, $maxTage) as [$a, $b]) {
                $antwort = $this->rollUp($typ, $a, $b, $token);

                if (isset($antwort['error'])) {
                    // Ein Typ kann fehlen — etwa weil das Konto ihn nicht führt
                    // oder das Recht nicht erteilt wurde. Das darf die anderen
                    // nicht mitreißen, muss aber sichtbar sein.
                    $fehler ??= (string) $antwort['error'];
                    continue;
                }

                foreach ($antwort['rollupDataPoints'] ?? [] as $p) {
                    $tag = $this->tagAus($p);
                    if ($tag === null) {
                        continue;
                    }
                    $werte = $this->werteAus($p);
                    if ($werte) {
                        $treffer++;
                        $gesammelt[$tag] = ($gesammelt[$tag] ?? []) + $werte;
                    }
                }
            }

            $bericht[$typ] = ['tage' => $treffer, 'fehler' => $fehler];
        }

        // Tageswerte, die kein dailyRollUp können, über die Liste holen.
        foreach (self::TAGESWERTE as $typ => $filterName) {
            $treffer = 0;
            $antwort = $this->listeTageswerte($typ, $filterName, $von, $bis, $token);

            if (isset($antwort['error'])) {
                $bericht[$typ] = ['tage' => 0, 'fehler' => (string) $antwort['error']];
                continue;
            }

            foreach ($antwort['dataPoints'] ?? [] as $p) {
                $wert = $p['dailyRestingHeartRate'] ?? null;
                $d    = $wert['date'] ?? null;
                if (!is_array($d) || !isset($d['year'], $d['month'], $d['day']) || !isset($wert['beatsPerMinute'])) {
                    continue;
                }
                $tag = sprintf('%04d-%02d-%02d', $d['year'], $d['month'], $d['day']);
                $gesammelt[$tag] = ($gesammelt[$tag] ?? []) + ['hr_ruhe' => (int) round((float) $wert['beatsPerMinute'])];
                $treffer++;
            }

            $bericht[$typ] = ['tage' => $treffer, 'fehler' => null];
        }

        /* ---- Schlaf --------------------------------------------------- */
        /* Schlaf ist kein Tageswert, sondern eine Sitzung mit Anfang und
           Ende, und er laeuft ueber Mitternacht. Er wird deshalb nicht
           hochgerollt, sondern aufgelistet — und dem Tag zugeschlagen, an dem
           man **aufwacht**, nicht an dem man ins Bett geht. Wer um 23:40 am
           Montag einschlaeft, hat die Nacht auf Dienstag geschlafen, und so
           liest es auch jeder Report. */
        $schlaf = $this->holeSchlaf($von, $bis, $token);
        foreach ($schlaf['tage'] as $tag => $werte) {
            $gesammelt[$tag] = ($gesammelt[$tag] ?? []) + $werte;
        }
        $bericht['sleep'] = ['tage' => count($schlaf['tage']), 'fehler' => $schlaf['fehler']];

        // Der heutige Tag, zweiter Anlauf. Klappt er, ist er dabei; klappt er
        // nicht, merkt es niemand — er kommt spätestens morgen.
        if ($heute > $bis) {
            foreach (array_keys(self::TYPEN) as $typ) {
                $antwort = $this->rollUp($typ, $heute, $heute, $token);
                foreach ($antwort['rollupDataPoints'] ?? [] as $p) {
                    $tag = $this->tagAus($p);
                    $werte = $tag === null ? [] : $this->werteAus($p);
                    if ($werte) {
                        $gesammelt[$tag] = ($gesammelt[$tag] ?? []) + $werte;
                        $bericht[$typ]['tage'] = ($bericht[$typ]['tage'] ?? 0) + 1;
                    }
                }
            }
        }

        foreach ($gesammelt as $tag => $werte) {
            $this->merke($tag, $werte);
        }

        $this->setze('google_health_stand', date('c'));
        if ($gesammelt) {
            $this->setze('google_health_fehler', null);
        }

        return [
            'ok'      => true,
            'meldung' => $gesammelt
                ? count($gesammelt) . ' Tage geholt (' . $von . ' bis ' . $bis . ').'
                : 'Google hat für ' . $von . ' bis ' . $bis . ' nichts geliefert. '
                  . 'Entweder hat die Uhr nicht synchronisiert, oder die Daten liegen unter einem '
                  . 'anderen Google-Konto als dem, mit dem verbunden wurde.',
            'tage'    => count($gesammelt),
            'bericht' => $bericht,
        ];
    }

    /** Zeitraum in Stücke schneiden, die Google auch annimmt. */
    private function abschnitte(string $von, string $bis, int $maxTage): array
    {
        $out = [];
        $a = new DateTimeImmutable($von);
        $ende = new DateTimeImmutable($bis);
        while ($a <= $ende) {
            $b = $a->modify('+' . ($maxTage - 1) . ' days');
            if ($b > $ende) {
                $b = $ende;
            }
            $out[] = [$a->format('Y-m-d'), $b->format('Y-m-d')];
            $a = $b->modify('+1 day');
        }
        return $out;
    }

    /**
     * Ein Datentyp, ein Zeitraum. Das Ende ist bei Google ausschließend —
     * wer den letzten Tag mit haben will, muss einen Tag weiter fragen.
     */
    private function rollUp(string $typ, string $von, string $bis, string $token): array
    {
        $start = new DateTimeImmutable($von);
        $ende  = (new DateTimeImmutable($bis))->modify('+1 day');

        // pageSize ist bei dieser Schnittstelle keine reine Obergrenze: Google
        // rechnet `window_size_days * page_size` als abgedeckte Dauer und weist
        // ab, wenn die über der Grenze des Datentyps liegt (90 Tage, bei Puls,
        // aktiven Minuten und Kalorien 14). Ein grosszügiges pageSize=1000
        // bedeutet also 1000 Tage und scheitert immer. Deshalb genau so viele
        // Seiten wie Tage im Abschnitt — mehr Punkte kann es bei Tagesfenstern
        // gar nicht geben.
        $tage = max(1, (int) $start->diff($ende)->days);

        return $this->postJson(
            self::BASIS . $typ . '/dataPoints:dailyRollUp',
            [
                'range' => [
                    'start' => ['date' => self::datum($start)],
                    'end'   => ['date' => self::datum($ende)],
                ],
                'windowSizeDays' => 1,
                'pageSize'       => $tage,
            ],
            $token
        );
    }

    /**
     * Tageswerte über `list` holen. Das Ende ist auch hier ausschließend.
     * Die Antwort kommt absteigend nach Zeit; das ist uns egal, wir legen
     * nach Datum ab.
     */
    private function listeTageswerte(string $typ, string $filterName, string $von, string $bis, string $token): array
    {
        $ende = (new DateTimeImmutable($bis))->modify('+1 day')->format('Y-m-d');
        $url  = self::BASIS . $typ . '/dataPoints?' . http_build_query([
            'filter'   => sprintf('%s.date >= "%s" AND %s.date < "%s"', $filterName, $von, $filterName, $ende),
            'pageSize' => 1000,
        ]);

        return $this->get($url, $token);
    }

    /**
     * Schlaf holen — eine Sitzung, kein Tageswert.
     *
     * Drei Dinge machen ihn anders als alles andere hier:
     *
     * 1. **Er laeuft ueber Mitternacht.** Zugeschlagen wird er dem Tag, an dem
     *    man **aufwacht**. Wer Montag 23:40 einschlaeft, hat die Nacht auf
     *    Dienstag geschlafen — und genau so liest es auch jeder Report. Darum
     *    wird ab `von` minus einem Tag gesucht: die Nacht, die auf `von`
     *    endet, hat am Tag davor begonnen.
     * 2. **Google gibt nur 25 Eintraege je Seite heraus** (steht so in der
     *    Beschreibung von `pageSize`: fuer `exercise` und `sleep` sind 25
     *    zugleich Standard und Obergrenze). Beim Nachholen ueber Wochen
     *    reicht eine Seite also nicht, deshalb die Schleife.
     * 3. **Nicht jede Sitzung ist eine Nacht.** Ein Nickerchen auf dem Sofa
     *    steht mit `nap` da und bleibt draussen. Gibt es fuer eine Nacht
     *    mehrere Sitzungen, gewinnt die, die Google als `mainSleep` markiert;
     *    ohne Markierung die laengere.
     *
     * @return array{tage: array<string, array<string, int|string>>, fehler: ?string}
     */
    private function holeSchlaf(string $von, string $bis, string $token): array
    {
        $ab     = (new DateTimeImmutable($von))->modify('-1 day')->format('Y-m-d');
        $bisEx  = (new DateTimeImmutable($bis))->modify('+1 day')->format('Y-m-d');
        $filter = sprintf(
            'sleep.interval.civil_start_time >= "%s" AND sleep.interval.civil_start_time < "%s"',
            $ab,
            $bisEx
        );

        $punkte = [];
        $seite  = null;
        $fehler = null;

        /* Die Obergrenze ist eine Sicherung, keine Erwartung: 40 Seiten sind
           1000 Naechte. Ohne sie haenge die Schleife an einem Seitenzeiger,
           der sich nicht aendert. */
        for ($runde = 0; $runde < 40; $runde++) {
            $abfrage = ['filter' => $filter, 'pageSize' => 25];
            if ($seite !== null && $seite !== '') {
                $abfrage['pageToken'] = $seite;
            }

            $antwort = $this->get(self::BASIS . 'sleep/dataPoints?' . http_build_query($abfrage), $token);

            if (isset($antwort['error'])) {
                /* Der haeufigste Fall hier ist ein fehlendes Recht: wer sich
                   verbunden hat, bevor `sleep.readonly` in RECHTE stand, hat
                   es nie erteilt. Das darf die anderen Typen nicht mitreissen. */
                $fehler = (string) $antwort['error'];
                break;
            }

            foreach ($antwort['dataPoints'] ?? [] as $p) {
                $punkte[] = $p;
            }

            $seite = $antwort['nextPageToken'] ?? null;
            if ($seite === null || $seite === '') {
                break;
            }
        }

        return ['tage' => self::schlafAusPunkten($punkte), 'fehler' => $fehler];
    }

    /**
     * Aus Googles Schlaf-Punkten Tageszeilen machen.
     *
     * Vom Abrufen getrennt, damit sich die Regeln pruefen lassen, ohne ein
     * Google-Konto zu haben: Nickerchen raus, Hauptschlafphase sticht,
     * zugeschlagen wird dem Tag des Aufwachens.
     *
     * @param  array<int,array<string,mixed>> $punkte
     * @return array<string, array<string, int|string>>
     */
    private static function schlafAusPunkten(array $punkte): array
    {
        $tage  = [];
        $haupt = [];

        foreach ($punkte as $p) {
            $s = $p['sleep'] ?? $p;

            $meta = $s['metadata'] ?? [];
            if (!empty($meta['nap'])) {
                continue;
            }

            $iv  = $s['interval'] ?? [];
            $tag = self::zivilTag($iv['civilEndTime'] ?? null);
            if ($tag === null) {
                continue;
            }

            $z     = $s['summary'] ?? [];
            $werte = [];

            foreach ([
                'minutesAsleep'       => 'schlaf_min',
                'minutesAwake'        => 'schlaf_wach_min',
                'minutesToFallAsleep' => 'schlaf_einschlaf_min',
            ] as $feld => $spalte) {
                if (isset($z[$feld]) && is_numeric($z[$feld])) {
                    $werte[$spalte] = (int) $z[$feld];
                }
            }

            foreach ($z['stagesSummary'] ?? [] as $st) {
                $spalte = match ((string) ($st['type'] ?? '')) {
                    'DEEP'  => 'schlaf_tief_min',
                    'REM'   => 'schlaf_rem_min',
                    'LIGHT' => 'schlaf_leicht_min',
                    default => null,
                };
                if ($spalte !== null && isset($st['minutes']) && is_numeric($st['minutes'])) {
                    $werte[$spalte] = (int) $st['minutes'];
                }
            }

            if (($uhr = self::zivilUhr($iv['civilStartTime'] ?? null)) !== null) { $werte['schlaf_von'] = $uhr; }
            if (($uhr = self::zivilUhr($iv['civilEndTime'] ?? null))   !== null) { $werte['schlaf_bis'] = $uhr; }

            if ($werte === []) {
                continue;
            }

            $istHaupt = !empty($meta['mainSleep']);

            /* Die Hauptschlafphase sticht alles. Zwischen zwei gleichrangigen
               gewinnt die laengere — zwei kurze Abschnitte derselben Nacht
               sollen sich nicht gegenseitig ueberschreiben. */
            $nehmen = !isset($tage[$tag])
                || ($istHaupt && empty($haupt[$tag]))
                || ($istHaupt === !empty($haupt[$tag])
                    && ($werte['schlaf_min'] ?? 0) > ($tage[$tag]['schlaf_min'] ?? 0));

            if ($nehmen) {
                $tage[$tag]  = $werte;
                $haupt[$tag] = $istHaupt;
            }
        }

        return $tage;
    }

    /** `civilEndTime` → „2026-12-31"; null, wenn das Datum fehlt. */
    private static function zivilTag(?array $zivil): ?string
    {
        $d = $zivil['date'] ?? null;
        if (!is_array($d) || !isset($d['year'], $d['month'], $d['day'])) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', $d['year'], $d['month'], $d['day']);
    }

    /**
     * `civilStartTime` → „23:40".
     *
     * Googles TimeOfDay laesst Felder weg, die null sind: Mitternacht kommt
     * als leeres Objekt an, nicht als hours=0. Darum die Vorgabe 0 statt
     * einer Pruefung auf Vorhandensein.
     */
    private static function zivilUhr(?array $zivil): ?string
    {
        $t = $zivil['time'] ?? null;
        if (!is_array($t)) {
            return null;
        }
        return sprintf('%02d:%02d', (int) ($t['hours'] ?? 0), (int) ($t['minutes'] ?? 0));
    }

    /** @return array{year:int,month:int,day:int} */
    private static function datum(DateTimeImmutable $d): array
    {
        return ['year' => (int) $d->format('Y'), 'month' => (int) $d->format('n'), 'day' => (int) $d->format('j')];
    }

    private function tagAus(array $punkt): ?string
    {
        $d = $punkt['civilStartTime']['date'] ?? null;
        if (!is_array($d) || !isset($d['year'], $d['month'], $d['day'])) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', $d['year'], $d['month'], $d['day']);
    }

    /** Nur die Felder herausziehen, die auf der Seite auch auftauchen. */
    private function werteAus(array $p): array
    {
        $w = [];
        if (isset($p['steps']['countSum']))            { $w['steps']     = (int) $p['steps']['countSum']; }
        if (isset($p['totalCalories']['kcalSum']))     { $w['kcal']      = (int) round((float) $p['totalCalories']['kcalSum']); }
        if (isset($p['distance']['millimetersSum']))   { $w['distanz_m'] = (int) round(((int) $p['distance']['millimetersSum']) / 1000); }
        if (isset($p['heartRate']['beatsPerMinuteAvg'])) { $w['hr_avg'] = (int) round((float) $p['heartRate']['beatsPerMinuteAvg']); }
        if (isset($p['heartRate']['beatsPerMinuteMin'])) { $w['hr_min'] = (int) round((float) $p['heartRate']['beatsPerMinuteMin']); }
        if (isset($p['heartRate']['beatsPerMinuteMax'])) { $w['hr_max'] = (int) round((float) $p['heartRate']['beatsPerMinuteMax']); }
        if (isset($p['restingHeartRatePersonalRange']['beatsPerMinuteMin'])) {
            $w['hr_ruhe'] = (int) round((float) $p['restingHeartRatePersonalRange']['beatsPerMinuteMin']);
        }
        if (isset($p['weight']['weightGramsAvg'])) {
            $w['gewicht_kg'] = round(((float) $p['weight']['weightGramsAvg']) / 1000, 1);
        }
        if (isset($p['activeMinutes']['activeMinutesRollupByActivityLevel'])) {
            $summe = 0;
            foreach ($p['activeMinutes']['activeMinutesRollupByActivityLevel'] as $stufe) {
                $summe += (int) ($stufe['minutesSum'] ?? 0);
            }
            if ($summe > 0) { $w['aktiv_min'] = $summe; }
        }
        return $w;
    }

    private function merke(string $tag, array $werte): void
    {
        if (!$werte) {
            return;
        }
        $vorhanden = $this->db->one('SELECT day_iso FROM health_days WHERE day_iso = ?', [$tag]);
        $werte['geholt_at'] = date('c');

        if ($vorhanden === null) {
            $spalten = array_keys($werte);
            $this->db->run(
                'INSERT INTO health_days (day_iso, ' . implode(', ', $spalten) . ') VALUES (?' . str_repeat(', ?', count($spalten)) . ')',
                array_merge([$tag], array_values($werte))
            );
            return;
        }

        $setz = [];
        foreach (array_keys($werte) as $s) {
            $setz[] = $s . ' = ?';
        }
        $this->db->run(
            'UPDATE health_days SET ' . implode(', ', $setz) . ' WHERE day_iso = ?',
            array_merge(array_values($werte), [$tag])
        );
    }

    /* ================= Lesen ============================================= */

    /** @return array<string,array<string,mixed>> Tag => Werte */
    public function tage(?string $von = null, ?string $bis = null): array
    {
        $sql = 'SELECT * FROM health_days';
        $p = [];
        if ($von !== null && $bis !== null) {
            $sql .= ' WHERE day_iso BETWEEN ? AND ?';
            $p = [$von, $bis];
        }
        $out = [];
        foreach ($this->db->all($sql . ' ORDER BY day_iso', $p) as $r) {
            $out[(string) $r['day_iso']] = $r;
        }
        return $out;
    }

    /**
     * Mittel je Tag über einen Zeitraum. Gemittelt wird über die Tage, an denen
     * es Daten gibt — sonst zöge ein Tag ohne Synchronisierung den Schnitt
     * grundlos nach unten.
     */
    public function schnitt(string $von, string $bis): array
    {
        $r = $this->db->one(
            'SELECT AVG(steps) s, AVG(kcal) k, AVG(hr_ruhe) hr, COUNT(steps) n
               FROM health_days WHERE day_iso BETWEEN ? AND ?',
            [$von, $bis]
        );
        return [
            'schritte' => $r && $r['s'] !== null ? (int) round((float) $r['s']) : null,
            'kcal'     => $r && $r['k'] !== null ? (int) round((float) $r['k']) : null,
            'ruhepuls' => $r && $r['hr'] !== null ? (int) round((float) $r['hr']) : null,
            'tage'     => $r ? (int) $r['n'] : 0,
        ];
    }

    /** Zuletzt gemessenes Gewicht in einem Zeitraum, mit Datum. */
    public function gewicht(string $von, string $bis): ?array
    {
        $r = $this->db->one(
            'SELECT day_iso, gewicht_kg FROM health_days
              WHERE gewicht_kg IS NOT NULL AND day_iso BETWEEN ? AND ?
              ORDER BY day_iso DESC LIMIT 1',
            [$von, $bis]
        );
        return $r === null ? null : ['kg' => (float) $r['gewicht_kg'], 'tag' => (string) $r['day_iso']];
    }

    /* ================= HTTP ============================================== */

    private function postForm(string $url, array $felder): array
    {
        return $this->post($url, http_build_query($felder), ['Content-Type: application/x-www-form-urlencoded']);
    }

    private function postJson(string $url, array $daten, string $token): array
    {
        return $this->post($url, json_encode($daten), [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token,
        ]);
    }

    private function get(string $url, string $token): array
    {
        return $this->ruf($url, null, ['Authorization: Bearer ' . $token]);
    }

    private function post(string $url, string $koerper, array $kopf): array
    {
        return $this->ruf($url, $koerper, $kopf);
    }

    private function ruf(string $url, ?string $koerper, array $kopf): array
    {
        if (!function_exists('curl_init')) {
            return ['error' => 'curl fehlt auf dem Server'];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 45,
            CURLOPT_HTTPHEADER     => $kopf,
        ]);
        if ($koerper !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $koerper);
        }
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $netz = curl_error($ch);
        curl_close($ch);

        if (!is_string($body)) {
            return ['error' => $netz ?: 'keine Antwort'];
        }
        $daten = json_decode($body, true);
        if (!is_array($daten)) {
            return ['error' => 'HTTP ' . $code . ': ' . substr($body, 0, 200)];
        }
        if ($code >= 400) {
            error_log('pilger: Google Health HTTP ' . $code . ' — ' . substr($body, 0, 800));
            $daten['error'] = self::fehlertext($daten, $code);
        }
        return $daten;
    }

    /**
     * Googles Fehlermeldung lesbar machen.
     *
     * „Invalid argument in request." allein hilft niemandem — welches Feld
     * gemeint ist, steht in `details.fieldViolations`. Genau das wird hier
     * herausgezogen, sonst sucht man im Dunkeln.
     */
    private static function fehlertext(array $daten, int $code): string
    {
        $fehler = $daten['error'] ?? null;
        if (!is_array($fehler)) {
            return is_string($fehler) ? $fehler : ('HTTP ' . $code);
        }

        $text  = (string) ($fehler['message'] ?? ('HTTP ' . $code));
        $teile = [];

        foreach ($fehler['details'] ?? [] as $detail) {
            foreach ($detail['fieldViolations'] ?? [] as $v) {
                $teile[] = trim(($v['field'] ?? '') . ': ' . ($v['description'] ?? ''), ': ');
            }
            if (isset($detail['reason'])) {
                $teile[] = (string) $detail['reason'];
            }
        }

        return $teile ? $text . ' (' . implode(' · ', array_unique($teile)) . ')' : $text;
    }
}
