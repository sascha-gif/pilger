<?php
declare(strict_types=1);

/**
 * Die Morgenpost: was die Nacht und die Woche hergeben, als Mail.
 *
 * Ersetzt das abgelaufene Fitbit-Abo. Dessen Kunststueck war keines — es hat
 * Zahlen eingesammelt und ein Sprachmodell ein paar Saetze dazu schreiben
 * lassen. Genau das steht hier, nur mit den Daten in der eigenen Datenbank.
 *
 * **Die Zahlen rechnet PHP, die Saetze schreibt Claude.** Das ist die
 * Arbeitsteilung, und sie ist Absicht: ein Sprachmodell, das selbst
 * Durchschnitte bildet, verrechnet sich irgendwann leise. Die Vergleiche —
 * gegen die letzten sieben und die letzten achtundzwanzig Tage — stehen
 * deshalb fertig im Auftrag, und Claude darf sie nur noch in Worte fassen.
 *
 * **Was fehlt, fehlt.** Hat die Uhr nicht synchronisiert, steht kein Wert da,
 * und dann steht im Report auch keiner. Es wird nichts geschaetzt und nichts
 * fortgeschrieben — dieselbe Regel wie im Rest des Projekts.
 *
 * **Essen und Trinken kommen nicht vor.** Google gibt sie nicht heraus (nur
 * `nutrition.writeonly`, kein Leserecht). Eine Zeile „Trinken: —" jeden
 * Morgen waere eine taegliche Erinnerung an etwas, das nie kommt.
 */
final class Morgenpost
{
    private const CLAUDE = 'https://api.anthropic.com/v1/messages';

    public function __construct(
        private Database $db,
        private Gesundheit $gesundheit,
        private ?Essen $essen = null,
    ) {
        $this->essen ??= new Essen($db);
    }

    /* ================= Zustand ========================================== */

    /** Was fehlt noch, damit morgens etwas rausgeht? */
    public function stand(): array
    {
        $fehlt = [];
        foreach (['mail_host' => 'Mailserver', 'mail_user' => 'Postfach',
                  'mail_pass' => 'Passwort', 'mail_an' => 'Empfänger'] as $k => $name) {
            if ($this->wert($k) === null) {
                $fehlt[] = $name;
            }
        }
        if ($this->wert('anthropic_key') === null) {
            $fehlt[] = 'Claude-Schlüssel';
        }

        return [
            'bereit'    => $fehlt === [],
            'fehlt'     => $fehlt,
            'an'        => $this->wert('morgenpost_an') === '1',
            'empfaenger' => $this->wert('mail_an'),
            'zuletzt'   => $this->wert('morgenpost_stand'),
            'fehler'    => $this->wert('morgenpost_fehler'),
        ];
    }

    /* ================= Der Lauf ========================================= */

    /**
     * Einmal alles: Daten holen, Report bauen, verschicken.
     *
     * @param bool $trocken Nur bauen und zurueckgeben, nichts verschicken.
     */
    public function lauf(bool $trocken = false): array
    {
        $heute = date('Y-m-d');

        /* Erst die frischen Zahlen. Schlaegt das fehl, wird trotzdem
           berichtet — mit dem, was schon in der Datenbank liegt. Eine
           Stoerung bei Google soll nicht den ganzen Morgen verschlucken. */
        $abruf = ['ok' => false, 'meldung' => 'nicht versucht'];
        try {
            $abruf = $this->gesundheit->holen(date('Y-m-d', strtotime('-7 days')), $heute);
        } catch (Throwable $e) {
            $abruf = ['ok' => false, 'meldung' => $e->getMessage()];
        }

        $zahlen = $this->zahlen($heute);
        if ($zahlen['nacht'] === null && $zahlen['tage'] === []) {
            return $this->merkeFehler('Keine Gesundheitsdaten vorhanden — nichts zu berichten. '
                . 'Abruf sagte: ' . ($abruf['meldung'] ?? '—'));
        }

        $text = $this->schreibeText($zahlen);
        if ($text === null) {
            return $this->merkeFehler($this->wert('morgenpost_fehler') ?? 'Claude hat nicht geantwortet.');
        }

        $betreff = 'Morgenpost · ' . $this->datumLang($heute);
        $html    = $this->html($text, $zahlen);
        $nurText = $this->nurText($text, $zahlen);

        if ($trocken) {
            return ['ok' => true, 'trocken' => true, 'betreff' => $betreff,
                    'text' => $nurText, 'html' => $html, 'zahlen' => $zahlen, 'abruf' => $abruf];
        }

        $stand = $this->stand();
        if (!$stand['bereit']) {
            return $this->merkeFehler('Es fehlt noch: ' . implode(', ', $stand['fehlt']));
        }

        try {
            $post = new Mailer(
                (string) $this->wert('mail_host'),
                (int) ($this->wert('mail_port') ?? '587'),
                (string) $this->wert('mail_user'),
                (string) $this->wert('mail_pass'),
            );
            $post->schicke(
                (string) ($this->wert('mail_von') ?? $this->wert('mail_user')),
                (string) $this->wert('mail_an'),
                $betreff,
                $nurText,
                $html
            );
        } catch (Throwable $e) {
            return $this->merkeFehler($e->getMessage());
        }

        $this->db->setSetting('morgenpost_stand', date('c'));
        $this->db->setSetting('morgenpost_fehler', null);

        return ['ok' => true, 'betreff' => $betreff, 'an' => $this->wert('mail_an'), 'abruf' => $abruf];
    }

    /* ================= Die Zahlen ======================================= */

    /**
     * Letzte Nacht, der gestrige Tag und die Vergleichswerte.
     *
     * Verglichen wird gegen den **Mittelwert der Tage, an denen es einen Wert
     * gibt** — nicht gegen die Anzahl der Kalendertage. Eine Woche mit drei
     * Nächten ohne Uhr am Arm haette sonst einen Schnitt, der nach Schlafmangel
     * aussieht, wo nur die Uhr auf dem Nachttisch lag.
     */
    public function zahlen(?string $heute = null): array
    {
        $heute   = $heute ?? date('Y-m-d');
        $gestern = date('Y-m-d', strtotime($heute . ' -1 day'));

        $reihe = $this->gesundheit->tage(date('Y-m-d', strtotime($heute . ' -28 days')), $heute);
        krsort($reihe);

        $felder = ['schlaf_min', 'schlaf_tief_min', 'schlaf_rem_min', 'schlaf_wach_min',
                   'hr_ruhe', 'hr_avg', 'steps', 'distanz_m', 'kcal', 'aktiv_min', 'gewicht_kg'];

        /* Drei Werte sind die Untergrenze fuer einen Vergleich. Darunter ist
           es keiner: wer sich einmal in der Woche wiegt, bekaeme sonst jeden
           Morgen „Gewicht 88,4 kg (Woche: 88,4 kg)" — den Vergleich eines
           Wertes mit sich selbst, als waere er eine Erkenntnis. */
        $schnitt = static function (array $tage, array $nur, string $feld): ?float {
            $w = [];
            foreach ($nur as $t) {
                if (isset($tage[$t][$feld]) && $tage[$t][$feld] !== null) {
                    $w[] = (float) $tage[$t][$feld];
                }
            }
            return count($w) < 3 ? null : array_sum($w) / count($w);
        };

        $letzte = static function (string $bis, int $n): array {
            $out = [];
            for ($i = 1; $i <= $n; $i++) {
                $out[] = date('Y-m-d', strtotime($bis . ' -' . $i . ' day'));
            }
            return $out;
        };

        $vergleich = [];
        foreach ($felder as $f) {
            $vergleich[$f] = [
                'woche' => $schnitt($reihe, $letzte($heute, 7), $f),
                'monat' => $schnitt($reihe, $letzte($heute, 28), $f),
            ];
        }

        /* Die Nacht auf heute steht unter dem heutigen Datum — so wird der
           Schlaf gespeichert, am Tag des Aufwachens. Fehlt sie noch, weil die
           Uhr morgens noch nicht synchronisiert hat, nimmt der Report die
           letzte, die da ist, und sagt auch welche. */
        $nacht = null;
        foreach ([$heute, $gestern] as $t) {
            if (isset($reihe[$t]['schlaf_min']) && $reihe[$t]['schlaf_min'] !== null) {
                $nacht = ['tag' => $t] + $reihe[$t];
                break;
            }
        }

        /* Essen wird fuer **gestern** berichtet, nicht fuer heute: morgens um
           halb sieben hat der Tag noch nichts gesehen, der gestrige dagegen
           ist vollstaendig. Die Woche daneben zeigt, ob gestern ein Ausreisser
           war oder der Normalfall. */
        $essenGestern = $this->essen->summen($gestern, $gestern)[$gestern] ?? null;
        $essenWoche   = $this->essen->summen(date('Y-m-d', strtotime($heute . ' -7 days')), $gestern);

        $kcalTage = array_values(array_filter(
            array_map(static fn ($t) => $t['eintraege'] > 0 && $t['offen'] === 0 ? $t['kcal'] : null, $essenWoche),
            static fn ($v) => $v !== null
        ));

        return [
            'heute'     => $heute,
            'nacht'     => $nacht,
            'gestern'   => $reihe[$gestern] ?? null,
            'vergleich' => $vergleich,
            'tage'      => $reihe,
            'essen'     => $essenGestern,
            'essen_ziel' => [
                'kcal'      => (int) ($this->wert("ziel_kcal") ?? 2400),
                'protein_g' => (int) ($this->wert("ziel_protein_g") ?? 160),
            ],
            /* Nur Tage mitteln, an denen wirklich alles erfasst ist. Ein Tag
               mit drei ungeschaetzten Eintraegen zieht den Schnitt sonst nach
               unten und sieht aus wie Disziplin. */
            'essen_woche' => count($kcalTage) >= 3
                ? ['kcal' => array_sum($kcalTage) / count($kcalTage), 'tage' => count($kcalTage)]
                : null,
        ];
    }

    /* ================= Die Sätze ======================================== */

    /** Claude bekommt die fertigen Zahlen und schreibt den Text. */
    private function schreibeText(array $z): ?string
    {
        $key = $this->wert('anthropic_key');
        if ($key === null) {
            $this->db->setSetting('morgenpost_fehler', 'Kein Claude-Schlüssel hinterlegt.');
            return null;
        }

        $auftrag = "Du schreibst Sascha seine Morgenpost — kurz, nüchtern, auf Deutsch.\n\n"
            . "Die Zahlen stehen unten und sind bereits ausgerechnet. Rechne nichts nach und "
            . "erfinde nichts dazu. Was nicht dasteht, gibt es nicht — erwähne es dann gar "
            . "nicht, statt „keine Daten\" zu schreiben.\n\n"
            . "Schreib zwei bis vier kurze Absätze, ohne Überschriften und ohne Aufzählung:\n"
            . "1. Die Nacht: wie lange, wie die Phasen, wie im Verhältnis zur Woche.\n"
            . "2. Was auffällt — aber nur, wenn wirklich etwas auffällt. Ein Wert, der "
            . "deutlich von seinem Wochenschnitt abweicht, ist eine Erwähnung wert; "
            . "drei Prozent Abweichung sind keine.\n"
            . "3. Das Essen von gestern, wenn etwas eingetragen wurde: wie es zum Ziel steht "
            . "und zur Woche. Steht dabei, dass Einträge ohne Zahlen fehlen, sag dazu, dass "
            . "die Summe zu niedrig ist — rechne sie nicht hoch. Wurde gar nichts eingetragen, "
            . "erwähne es in einem Halbsatz, nicht als Vorwurf und nicht jeden Tag ausführlich.\n"
            . "4. Ein praktischer Satz für den Tag, falls die Zahlen einen hergeben.\n\n"
            . "Das Ziel im Hintergrund: 2027 zehn bis fünfzehn Kilo abnehmen, mit Sport und "
            . "Essen. Das darf den Ton färben — aber ohne Anfeuern, ohne Ausrufezeichen und "
            . "ohne tägliche Erinnerung an das Ziel.\n\n"
            . "Keine Diagnosen, keine medizinischen Ratschläge, kein Alarm. Du bist kein "
            . "Arzt und sollst auch nicht so klingen. Keine Floskeln wie „Denk daran, auf "
            . "deinen Körper zu hören\". Wenn die Nacht unauffällig war, sag das in einem "
            . "Satz und hör auf — eine kurze Morgenpost ist besser als eine gefüllte.\n\n"
            . "ZAHLEN\n" . $this->alsText($z);

        $antwort = $this->frageClaude($key, $auftrag);
        if ($antwort === null) {
            return null;
        }

        $this->db->setSetting('morgenpost_fehler', null);
        return trim($antwort);
    }

    private function frageClaude(string $key, string $auftrag): ?string
    {
        $ch = curl_init(self::CLAUDE);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 120,
            CURLOPT_HTTPHEADER     => [
                'content-type: application/json',
                'x-api-key: ' . $key,
                'anthropic-version: 2023-06-01',
            ],
            CURLOPT_POSTFIELDS => json_encode([
                'model'      => $this->wert('claude_model') ?? 'claude-opus-5',
                'max_tokens' => 900,
                'messages'   => [['role' => 'user', 'content' => $auftrag]],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $roh  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $netz = curl_error($ch);
        curl_close($ch);

        if ($roh === false) {
            $this->db->setSetting('morgenpost_fehler', 'Claude nicht erreichbar: ' . $netz);
            return null;
        }

        $d = json_decode((string) $roh, true);
        if ($code !== 200 || !isset($d['content'][0]['text'])) {
            $grund = $d['error']['message'] ?? substr((string) $roh, 0, 200);
            $this->db->setSetting('morgenpost_fehler', 'Claude antwortete ' . $code . ': ' . $grund);
            return null;
        }

        return (string) $d['content'][0]['text'];
    }

    /* ================= Darstellung ====================================== */

    /** Die Zahlen so, wie Claude sie bekommt — und wie sie unten in der Mail stehen. */
    public function alsText(array $z): string
    {
        $zeilen = [];
        $n = $z['nacht'];

        if ($n !== null) {
            $zeilen[] = 'Letzte Nacht (' . $this->datumLang($n['tag'])
                . ($n['tag'] !== $z['heute'] ? ' — die Nacht auf heute fehlt noch' : '') . '):';
            $zeilen[] = '  geschlafen: ' . $this->dauer($n['schlaf_min'] ?? null)
                . $this->gegen($z, 'schlaf_min', $n['schlaf_min'] ?? null, fn ($v) => $this->dauer((int) round($v)));
            foreach (['schlaf_tief_min' => 'Tiefschlaf', 'schlaf_rem_min' => 'REM',
                      'schlaf_leicht_min' => 'Leichtschlaf', 'schlaf_wach_min' => 'wach im Bett',
                      'schlaf_einschlaf_min' => 'Einschlafdauer'] as $f => $name) {
                if (($n[$f] ?? null) !== null) {
                    $zeilen[] = '  ' . $name . ': ' . $this->dauer((int) $n[$f]);
                }
            }
            if (($n['schlaf_von'] ?? null) && ($n['schlaf_bis'] ?? null)) {
                $zeilen[] = '  von ' . $n['schlaf_von'] . ' bis ' . $n['schlaf_bis'];
            }
        }

        $g = $z['gestern'];
        if ($g !== null) {
            $zeilen[] = '';
            $zeilen[] = 'Gestern:';
            foreach ([
                'steps'      => ['Schritte', fn ($v) => number_format((float) $v, 0, ',', '.')],
                'distanz_m'  => ['gelaufen', fn ($v) => number_format((float) $v / 1000, 1, ',', '.') . ' km'],
                'kcal'       => ['verbraucht', fn ($v) => number_format((float) $v, 0, ',', '.') . ' kcal'],
                'aktiv_min'  => ['aktiv', fn ($v) => $this->dauer((int) $v)],
                'hr_ruhe'    => ['Ruhepuls', fn ($v) => round((float) $v) . ' bpm'],
                'hr_avg'     => ['Puls im Schnitt', fn ($v) => round((float) $v) . ' bpm'],
                'gewicht_kg' => ['Gewicht', fn ($v) => number_format((float) $v, 1, ',', '.') . ' kg'],
            ] as $f => [$name, $wie]) {
                if (($g[$f] ?? null) !== null) {
                    $zeilen[] = '  ' . $name . ': ' . $wie($g[$f]) . $this->gegen($z, $f, $g[$f], $wie);
                }
            }
        }

        $e = $z['essen'] ?? null;
        if ($e !== null && ($e['eintraege'] ?? 0) > 0) {
            $zeilen[] = '';
            $zeilen[] = 'Gegessen gestern (selbst eingetragen):';
            $zeilen[] = '  ' . number_format((float) $e['kcal'], 0, ',', '.') . ' kcal von '
                . number_format((float) $z['essen_ziel']['kcal'], 0, ',', '.') . ' als Ziel'
                . ($z['essen_woche'] !== null
                    ? '   (Woche: ' . number_format($z['essen_woche']['kcal'], 0, ',', '.')
                      . ' über ' . $z['essen_woche']['tage'] . ' vollständige Tage)'
                    : '');
            $zeilen[] = '  Protein: ' . (int) $e['protein_g'] . ' g von '
                . (int) $z['essen_ziel']['protein_g'] . ' als Ziel';
            $zeilen[] = '  ' . (int) $e['eintraege'] . ' Einträge'
                . ((int) ($e['offen'] ?? 0) > 0
                    ? ', davon ' . (int) $e['offen'] . ' ohne Zahlen — die Summe ist also zu niedrig'
                    : '');
        } elseif ($e === null) {
            $zeilen[] = '';
            $zeilen[] = 'Gegessen gestern: nichts eingetragen.';
        }

        return implode("\n", $zeilen);
    }

    /** „ (Woche: 7:12, Monat: 6:58)" — nur, wo es einen Vergleich gibt. */
    private function gegen(array $z, string $feld, $wert, callable $wie): string
    {
        if ($wert === null) {
            return '';
        }
        $teile = [];
        foreach (['woche' => 'Woche', 'monat' => 'Monat'] as $k => $name) {
            $v = $z['vergleich'][$feld][$k] ?? null;
            if ($v !== null) {
                $teile[] = $name . ': ' . $wie($v);
            }
        }
        return $teile === [] ? '' : '   (' . implode(', ', $teile) . ')';
    }

    /** 389 → „6:29 h", 9 → „9 Min". Unter einer Stunde liest sich h:mm falsch. */
    private function dauer(?int $min): string
    {
        if ($min === null) {
            return '—';
        }
        if ($min < 60) {
            return $min . ' Min';
        }
        return intdiv($min, 60) . ':' . str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT) . ' h';
    }

    private function datumLang(string $iso): string
    {
        $tage   = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
        $monate = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni',
                   'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
        $t = strtotime($iso);
        return $tage[(int) date('w', $t)] . ', ' . (int) date('j', $t) . '. ' . $monate[(int) date('n', $t)];
    }

    private function nurText(string $text, array $z): string
    {
        return $text . "\n\n—\n\n" . $this->alsText($z)
            . "\n\nGeschrieben von Claude aus den Zahlen darunter. Nichts davon ist ärztlicher Rat.";
    }

    private function html(string $text, array $z): string
    {
        $absaetze = '';
        foreach (preg_split('/\n\s*\n/', trim($text)) as $a) {
            $absaetze .= '<p style="margin:0 0 14px">' . nl2br(htmlspecialchars(trim($a), ENT_QUOTES, 'UTF-8')) . '</p>';
        }

        return '<!DOCTYPE html><html lang="de"><meta charset="utf-8">'
            . '<body style="margin:0;padding:24px;background:#f6f1e7;'
            . 'font-family:Georgia,\'Times New Roman\',serif;color:#2a2722;line-height:1.6">'
            . '<div style="max-width:560px;margin:0 auto">'
            . '<p style="font-family:ui-monospace,Menlo,monospace;font-size:11px;letter-spacing:.14em;'
            . 'text-transform:uppercase;color:#8a8070;margin:0 0 18px">Morgenpost · '
            . htmlspecialchars($this->datumLang($z['heute']), ENT_QUOTES, 'UTF-8') . '</p>'
            . '<div style="font-size:17px">' . $absaetze . '</div>'
            . '<pre style="font-family:ui-monospace,Menlo,monospace;font-size:12px;line-height:1.5;'
            . 'color:#6f6a60;background:#efe8da;padding:16px;border-radius:6px;white-space:pre-wrap;'
            . 'margin:22px 0 0">' . htmlspecialchars($this->alsText($z), ENT_QUOTES, 'UTF-8') . '</pre>'
            . '<p style="font-size:12px;color:#8a8070;margin:18px 0 0">'
            . 'Geschrieben von Claude aus den Zahlen darüber. Nichts davon ist ärztlicher Rat.</p>'
            . '</div></body></html>';
    }

    /* ================= Kleinkram ======================================== */

    private function wert(string $k): ?string
    {
        $v = $this->db->value('SELECT svalue FROM settings WHERE skey = ?', [$k]);
        return ($v === null || $v === '') ? null : (string) $v;
    }

    private function merkeFehler(string $grund): array
    {
        $this->db->setSetting('morgenpost_fehler', $grund);
        return ['ok' => false, 'meldung' => $grund];
    }
}
