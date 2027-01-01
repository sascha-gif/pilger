<?php
declare(strict_types=1);

/**
 * Essen und Trinken — von Hand, weil Google es nicht herausgibt.
 *
 * Die Morgenpost konnte bisher über Schlaf, Puls und Schritte reden, aber
 * nicht über das, was eigentlich zählt, wenn jemand abnehmen will. Google hat
 * für Ernährung nur ein Schreibrecht (`nutrition.writeonly`), kein Leserecht;
 * aus dem Fitbit-Konto kommt also nichts heraus. Bleibt: selbst eintippen.
 *
 * **Eingetippt wird in Worten, nicht in Zahlen.** „Zwei Eier, Toast, Kaffee
 * mit Milch" ist das, was jemand um sieben Uhr morgens aufschreibt — nicht
 * „312 kcal, 21 g Protein". Die Zahlen schätzt Claude daraus, und zwar
 * einmal beim Eintragen, nicht jedes Mal neu. Was dabei herauskam, steht in
 * der Zeile und lässt sich von Hand überschreiben, wenn es danebenliegt.
 *
 * **Der Rohtext bleibt erhalten** — dieselbe Regel wie beim Tagebuch. Eine
 * Schätzung ist eine Schätzung; wer später genauer rechnen will, braucht das
 * Original und nicht die Zahl, die ein Modell einmal daraus gemacht hat.
 */
function migration_052(Database $db): void
{
    /* DDL steht **ausserhalb** der Transaktion — und das ist kein Stil,
       sondern notwendig. MySQL macht bei CREATE TABLE und CREATE INDEX ein
       implizites Commit; das abschliessende `commit()` faellt dann auf
       „There is no active transaction" herein, die Migration bricht ab und
       die ganze Seite antwortet mit 503. SQLite kennt transaktionales DDL
       und schluckt es, lokal faellt es also nicht auf — erst gegen MariaDB.
       Migration 008 macht es seit jeher richtig: Tabellen draussen, Daten
       drinnen. */

    $pk   = $db->driver() === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $int  = $db->driver() === 'mysql' ? 'INT' : 'INTEGER';
    $tail = $db->driver() === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    $db->exec("CREATE TABLE IF NOT EXISTS food_log (
        id $pk,
        day_iso VARCHAR(10) NOT NULL,
        zeit VARCHAR(5) NULL,
        text_raw TEXT NOT NULL,
        kcal $int NULL,
        protein_g $int NULL,
        kohlenhydrate_g $int NULL,
        fett_g $int NULL,
        geschaetzt $int NOT NULL DEFAULT 1,
        hinweis TEXT NULL,
        created_at VARCHAR(32) NOT NULL,
        updated_at VARCHAR(32) NULL
    )$tail");

    /* Nach Tag gesucht wird bei jedem Seitenaufruf, nach id nie.
       `CREATE INDEX IF NOT EXISTS` kennt MySQL nicht, deshalb der Versuch
       mit Auffangnetz — und deshalb erst recht ausserhalb der Transaktion:
       eine geschluckte Ausnahme mitten in einer Transaktion laesst sie in
       einem Zustand zurueck, den niemand mehr ueberblickt. */
    try {
        $db->exec('CREATE INDEX food_log_tag ON food_log (day_iso)');
    } catch (Throwable $e) {
        /* Gibt es schon. */
    }

    /* Die Ziele stehen in CLAUDE.md und galten fuer die sechs Wochen vor dem
       Camino. Fuer 2027 sind sie der Ausgangspunkt, nicht das letzte Wort —
       deshalb in den Einstellungen und nicht im Code. Nur dieser Teil ist
       eine Transaktion wert: drei Schreibvorgaenge, die zusammengehoeren. */
    $db->transaction(function (Database $db): void {
        foreach (['ziel_kcal' => '1700', 'ziel_protein_g' => '145', 'ziel_gewicht_kg' => '83'] as $k => $v) {
            if ($db->value('SELECT svalue FROM settings WHERE skey = ?', [$k]) === null) {
                $db->setSetting($k, $v);
            }
        }
    });
}
