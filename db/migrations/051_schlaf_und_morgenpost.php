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
    /* `addColumn` macht ALTER TABLE, und das ist DDL: MySQL committet dabei
       implizit, und ein `commit()` danach faellt auf „There is no active
       transaction" herein. Deshalb steht es ausserhalb der Transaktion —
       dieselbe Regel wie in Migration 008 und 052. */

    $int = $db->driver() === 'mysql' ? 'INT' : 'INTEGER';

    /* ---- Schlaf -------------------------------------------------------- */
    /* Die Namen folgen dem, was Google im SleepSummary liefert:
       minutesAsleep, minutesAwake, minutesToFallAsleep und die Stadien aus
       stagesSummary (DEEP, REM, LIGHT). */
    foreach ([
        'schlaf_min'           => $int,   // wirklich geschlafen
        'schlaf_wach_min'      => $int,   // wach im Bett, Summe aller AWAKE-Abschnitte
        'schlaf_einschlaf_min' => $int,   // bis zum Einschlafen
        'schlaf_tief_min'      => $int,
        'schlaf_rem_min'       => $int,
        'schlaf_leicht_min'    => $int,
        'schlaf_von'           => 'TEXT', // Ortszeit HH:MM, wann es losging
        'schlaf_bis'           => 'TEXT',
    ] as $spalte => $typ) {
        $db->addColumn('health_days', $spalte, "$typ NULL");
    }

    /* ---- Postfach fuer die Morgenpost ---------------------------------- */
    /* Nur die beiden Werte, die eine sinnvolle Vorbelegung haben.
       `mail_host`, `mail_user`, `mail_pass`, `mail_von` und `mail_an` werden
       hier **nicht** leer angelegt — das ginge auch gar nicht:
       `Database::setSetting()` loescht die Zeile, wenn der Wert leer ist. In
       dieser App heisst „nicht gesetzt" eben: Zeile nicht da. Die Oberflaeche
       liest das genauso und zeigt ○ statt ✓, wie bei den Schluesseln fuers
       Tagebuch.

       Das Mailpasswort wird spaeter im Klartext danebenstehen. Das ist
       dieselbe Abwaegung wie bei den API-Schluesseln: eigene Datenbank,
       eigener Server, hinter dem eigenen Passwort — und ein Server, der sich
       an einem Postfach anmelden soll, muss das Passwort lesen koennen. Wer
       das nicht will, laesst die Morgenpost aus. */
    $db->transaction(function (Database $db): void {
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
