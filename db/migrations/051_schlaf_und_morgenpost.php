<?php
declare(strict_types=1);

/**
 * Schlaf dazu, und die Morgenpost vorbereiten.
 *
 * Das Fitbit-Abo ist abgelaufen, und was es konnte — Zahlen sammeln und
 * morgens ein paar Sätze dazu schreiben —, soll die App selbst tun. Zwei
 * Dinge fehlten dafür.
 *
 * **Erstens der Schlaf.** `Gesundheit` holte bisher Schritte, Strecke,
 * Kalorien, Puls, aktive Minuten und Gewicht — keinen Schlaf. Die Google
 * Health API hat ihn (eigenes Recht `googlehealth.sleep.readonly`), und sie
 * liefert mehr als eine Dauer: Einschlafzeit, Wachphasen und die Stadien
 * einzeln. Die Spalten dafür stehen jetzt in `health_days`.
 *
 * **Zweitens der Versand.** Der Report geht per Mail, und dafür braucht es
 * ein Postfach. Die Zugangsdaten stehen wie die anderen Schlüssel in
 * `settings` und werden in der Oberfläche gesetzt — kein Terminal.
 *
 * Was hier **nicht** dazukommt: Essen und Trinken. Google hat für Ernährung
 * ausschließlich ein Schreibrecht (`nutrition.writeonly`); ein Leserecht
 * existiert in der ganzen Schnittstelle nicht. Man kann Mahlzeiten also
 * hineinschreiben, aber nicht wieder herausholen. Eine Spalte anzulegen, die
 * nie etwas enthalten kann, wäre ein Versprechen, das die Seite nicht hält.
 */
function migration_051(Database $db): void
{
    $db->transaction(function (Database $db): void {

        $int = $db->driver() === 'mysql' ? 'INT' : 'INTEGER';
        $txt = 'TEXT';

        /* ---- Schlaf ---------------------------------------------------- */
        /* Die Namen folgen dem, was Google im SleepSummary liefert:
           minutesAsleep, minutesAwake, minutesToFallAsleep und die Stadien
           aus stagesSummary (DEEP, REM, LIGHT). */
        foreach ([
            'schlaf_min'           => $int,   // wirklich geschlafen
            'schlaf_wach_min'      => $int,   // wach im Bett, Summe aller AWAKE-Abschnitte
            'schlaf_einschlaf_min' => $int,   // bis zum Einschlafen
            'schlaf_tief_min'      => $int,
            'schlaf_rem_min'       => $int,
            'schlaf_leicht_min'    => $int,
            'schlaf_von'           => $txt,   // Ortszeit HH:MM, wann es losging
            'schlaf_bis'           => $txt,
        ] as $spalte => $typ) {
            $db->addColumn('health_days', $spalte, "$typ NULL");
        }

        /* ---- Postfach für die Morgenpost ------------------------------- */
        /* Nur die beiden Werte, die eine sinnvolle Vorbelegung haben.
           `mail_host`, `mail_user`, `mail_pass`, `mail_von` und `mail_an`
           werden hier **nicht** leer angelegt — das ginge auch gar nicht:
           `Database::setSetting()` löscht die Zeile, wenn der Wert leer ist.
           In dieser App heißt „nicht gesetzt" eben: Zeile nicht da. Die
           Oberfläche liest das genauso und zeigt ○ statt ✓, wie bei den
           Schlüsseln fürs Tagebuch.

           Das Mailpasswort wird später im Klartext danebenstehen. Das ist
           dieselbe Abwägung wie bei den API-Schlüsseln: eigene Datenbank,
           eigener Server, hinter dem eigenen Passwort — und ein Server, der
           sich an einem Postfach anmelden soll, muss das Passwort lesen
           können. Wer das nicht will, lässt die Morgenpost aus. */
        foreach ([
            'mail_port'     => '587',   // 587 = STARTTLS, 465 = TLS von Anfang an
            'morgenpost_an' => '0',     // verschickt wird erst, wenn das hier 1 ist
        ] as $k => $v) {
            if ($db->value('SELECT svalue FROM settings WHERE skey = ?', [$k]) === null) {
                $db->setSetting($k, $v);
            }
        }
    });
}
