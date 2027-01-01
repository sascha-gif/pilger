<?php
declare(strict_types=1);

/**
 * Essen und Trinken eintragen, schätzen lassen, zusammenzählen.
 *
 * Eingetippt wird in Worten. Die Nährwerte schätzt Claude daraus — einmal,
 * beim Eintragen. Liegt die Schätzung daneben, lässt sich die Zahl von Hand
 * überschreiben; der Rohtext bleibt dabei unangetastet.
 *
 * **Ohne Claude-Schlüssel geht es trotzdem.** Dann steht der Eintrag ohne
 * Zahlen da, und die Tagessumme sagt, wie viele Einträge noch ungeschätzt
 * sind. Ein Tagebuch, das nichts annimmt, weil ein Schlüssel fehlt, wäre
 * schlechter als eines mit Lücken — dieselbe Regel wie bei den Sprachnotizen.
 */
final class Essen
{
    private const CLAUDE = 'https://api.anthropic.com/v1/messages';

    public function __construct(private Database $db)
    {
    }

    /* ================= Eintragen ======================================== */

    /**
     * @return array{ok:bool, eintrag?:array, meldung?:string}
     */
    public function eintragen(string $text, ?string $tag = null, ?string $zeit = null): array
    {
        $text = trim($text);
        if ($text === '') {
            return ['ok' => false, 'meldung' => 'Da stand nichts.'];
        }

        $tag  = $tag ?? date('Y-m-d');
        $zeit = $zeit ?? date('H:i');

        $werte = $this->schaetze($text);

        $this->db->run(
            'INSERT INTO food_log (day_iso, zeit, text_raw, kcal, protein_g, kohlenhydrate_g, fett_g,
                                   geschaetzt, hinweis, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?)',
            [
                $tag, $zeit, $text,
                $werte['kcal'], $werte['protein_g'], $werte['kohlenhydrate_g'], $werte['fett_g'],
                $werte['kcal'] === null ? 0 : 1,
                $werte['hinweis'],
                date('c'),
            ]
        );

        $id = (int) $this->db->value('SELECT MAX(id) FROM food_log');
        return ['ok' => true, 'eintrag' => $this->eintrag($id)];
    }

    /** Eine Zahl von Hand überschreiben. Der Rohtext wird dabei nie angefasst. */
    public function korrigieren(int $id, array $werte): bool
    {
        $erlaubt = ['kcal', 'protein_g', 'kohlenhydrate_g', 'fett_g'];
        $setz    = [];
        $p       = [];

        foreach ($erlaubt as $f) {
            if (array_key_exists($f, $werte)) {
                $setz[] = $f . ' = ?';
                $p[]    = ($werte[$f] === null || $werte[$f] === '') ? null : (int) $werte[$f];
            }
        }
        if ($setz === []) {
            return false;
        }

        /* Von Hand heisst von Hand: `geschaetzt` faellt auf 0, damit die Seite
           zeigen kann, welche Zahlen geraten sind und welche nicht. */
        $setz[] = 'geschaetzt = 0';
        $setz[] = 'updated_at = ?';
        $p[]    = date('c');
        $p[]    = $id;

        return $this->db->run('UPDATE food_log SET ' . implode(', ', $setz) . ' WHERE id = ?', $p)->rowCount() > 0;
    }

    public function loeschen(int $id): bool
    {
        return $this->db->run('DELETE FROM food_log WHERE id = ?', [$id])->rowCount() > 0;
    }

    /* ================= Lesen ============================================ */

    public function eintrag(int $id): ?array
    {
        return $this->db->one('SELECT * FROM food_log WHERE id = ?', [$id]);
    }

    /** @return array<int,array<string,mixed>> */
    public function tag(?string $tag = null): array
    {
        return $this->db->all(
            'SELECT * FROM food_log WHERE day_iso = ? ORDER BY zeit, id',
            [$tag ?? date('Y-m-d')]
        );
    }

    /**
     * Was an einem Tag zusammenkam — und was davon noch niemand kennt.
     *
     * `offen` ist wichtiger, als es aussieht: eine Tagessumme von 900 kcal
     * sieht nach einem sehr guten Tag aus, solange nicht danebensteht, dass
     * drei Einträge ohne Zahlen dabei sind.
     */
    public function summe(?string $tag = null): array
    {
        $zeilen = $this->tag($tag);
        $s = ['kcal' => 0, 'protein_g' => 0, 'kohlenhydrate_g' => 0, 'fett_g' => 0,
              'eintraege' => count($zeilen), 'offen' => 0];

        foreach ($zeilen as $z) {
            if ($z['kcal'] === null) {
                $s['offen']++;
                continue;
            }
            foreach (['kcal', 'protein_g', 'kohlenhydrate_g', 'fett_g'] as $f) {
                $s[$f] += (int) ($z[$f] ?? 0);
            }
        }

        $s['ziel_kcal']      = (int) ($this->wert("ziel_kcal") ?? 2400);
        $s['ziel_protein_g'] = (int) ($this->wert("ziel_protein_g") ?? 160);
        return $s;
    }

    /**
     * Tagessummen für einen Zeitraum — für die Morgenpost und die Kurve.
     *
     * @return array<string, array{kcal:int, protein_g:int, eintraege:int, offen:int}>
     */
    public function summen(string $von, string $bis): array
    {
        $zeilen = $this->db->all(
            'SELECT day_iso, kcal, protein_g FROM food_log WHERE day_iso >= ? AND day_iso <= ?',
            [$von, $bis]
        );

        $out = [];
        foreach ($zeilen as $z) {
            $t = (string) $z['day_iso'];
            $out[$t] ??= ['kcal' => 0, 'protein_g' => 0, 'eintraege' => 0, 'offen' => 0];
            $out[$t]['eintraege']++;
            if ($z['kcal'] === null) {
                $out[$t]['offen']++;
                continue;
            }
            $out[$t]['kcal']      += (int) $z['kcal'];
            $out[$t]['protein_g'] += (int) ($z['protein_g'] ?? 0);
        }
        ksort($out);
        return $out;
    }

    public function kannSchaetzen(): bool
    {
        return $this->wert('anthropic_key') !== null;
    }

    /* ================= Schätzen ========================================= */

    /**
     * Claude schätzt die Nährwerte aus dem, was dasteht.
     *
     * Die Antwort muss JSON sein und sonst nichts. Kommt etwas anderes,
     * bleibt der Eintrag ohne Zahlen stehen statt mit falschen — lieber eine
     * Lücke, die man sieht, als eine Zahl, die niemand geprüft hat.
     *
     * @return array{kcal:?int, protein_g:?int, kohlenhydrate_g:?int, fett_g:?int, hinweis:?string}
     */
    private function schaetze(string $text): array
    {
        $leer = ['kcal' => null, 'protein_g' => null, 'kohlenhydrate_g' => null,
                 'fett_g' => null, 'hinweis' => null];

        $key = $this->wert('anthropic_key');
        if ($key === null) {
            return $leer + ['hinweis' => 'Kein Claude-Schlüssel — Zahlen fehlen.'];
        }

        $auftrag = "Schätze die Nährwerte für das Folgende. Antworte mit JSON und sonst nichts:\n"
            . '{"kcal":Zahl,"protein_g":Zahl,"kohlenhydrate_g":Zahl,"fett_g":Zahl,"hinweis":"kurz oder null"}' . "\n\n"
            . "Regeln:\n"
            . "- Deutsche Haushaltsportionen, wenn keine Menge dasteht.\n"
            . "- Marken- und Fertigprodukte mit ihren üblichen Werten.\n"
            . "- Getränke ohne Kalorien (Wasser, schwarzer Kaffee, Tee) sind 0, nicht null.\n"
            . "- Ist die Angabe zu vage zum Schätzen, setz alle Zahlen auf null und schreib in "
            . "hinweis in einem Halbsatz, was fehlt.\n"
            . "- In hinweis gehört nur, was man wissen muss — die angenommene Menge etwa. "
            . "Sonst null. Keine Ernährungstipps.\n\n"
            . "EINGABE\n" . $text;

        $ch = curl_init(self::CLAUDE);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_HTTPHEADER     => [
                'content-type: application/json',
                'x-api-key: ' . $key,
                'anthropic-version: 2023-06-01',
            ],
            CURLOPT_POSTFIELDS => json_encode([
                'model'      => $this->wert('claude_model') ?? 'claude-opus-5',
                'max_tokens' => 400,
                'messages'   => [['role' => 'user', 'content' => $auftrag]],
            ], JSON_UNESCAPED_UNICODE),
        ]);
        $roh  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($roh === false || $code !== 200) {
            return $leer + ['hinweis' => 'Schätzung nicht möglich (Claude antwortete ' . $code . ').'];
        }

        $d    = json_decode((string) $roh, true);
        $text = $d['content'][0]['text'] ?? '';

        /* Modelle setzen gern einen Satz vor das JSON oder packen es in einen
           Codeblock. Deshalb wird der erste {...}-Block herausgeschnitten,
           statt auf eine saubere Antwort zu hoffen. */
        if (!preg_match('/\{.*\}/s', (string) $text, $t)) {
            return $leer + ['hinweis' => 'Antwort war kein JSON.'];
        }

        $w = json_decode($t[0], true);
        if (!is_array($w)) {
            return $leer + ['hinweis' => 'Antwort war kein JSON.'];
        }

        $zahl = static fn ($v) => (is_int($v) || is_float($v)) ? (int) round((float) $v) : null;

        return [
            'kcal'            => $zahl($w['kcal'] ?? null),
            'protein_g'       => $zahl($w['protein_g'] ?? null),
            'kohlenhydrate_g' => $zahl($w['kohlenhydrate_g'] ?? null),
            'fett_g'          => $zahl($w['fett_g'] ?? null),
            'hinweis'         => isset($w['hinweis']) && is_string($w['hinweis']) && trim($w['hinweis']) !== ''
                ? mb_substr(trim($w['hinweis']), 0, 200) : null,
        ];
    }

    private function wert(string $k): ?string
    {
        $v = $this->db->value('SELECT svalue FROM settings WHERE skey = ?', [$k]);
        return ($v === null || $v === '') ? null : (string) $v;
    }
}
