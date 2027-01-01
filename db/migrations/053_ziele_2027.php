<?php
declare(strict_types=1);

/**
 * Die Ziele auf 2027 umstellen — und eine Zahl korrigieren, die nicht passte.
 *
 * Migration 052 hat 1.700 kcal eingetragen. Die stammen aus dem Camino-Plan:
 * 5 kg in 6 Wochen, also 0,83 kg die Woche und rund 830 kcal Defizit am Tag.
 * Für einen Sprint vor einer Reise ist das richtig. Für ein ganzes Jahr ist
 * es die falsche Größenordnung.
 *
 * **Nachgerechnet**, Mifflin-St Jeor für 47 Jahre und 183 cm, Bürojob mit
 * Kraft dreimal die Woche (Faktor 1,5):
 *
 *   bei 93 kg rund 2.770 kcal Umsatz, bei 85 kg rund 2.650, bei 80 kg 2.570
 *
 * 10 bis 15 kg in einem Jahr sind 0,19 bis 0,29 kg die Woche. Ein Kilo Fett
 * sind rund 7.000 kcal, macht **190 bis 290 kcal Defizit am Tag** — nicht
 * 830. Gegessen werden also rund **2.400 kcal**, nicht 1.700.
 *
 * Das klingt nach viel und ist der Punkt: ein Jahr hält niemand durch, wenn
 * er dabei hungert. Die 1.700 hätten ihn in die Nähe von 30 kg im Jahr
 * gebracht — und damit fast sicher in den Abbruch.
 *
 * **Protein hoch bleibt trotzdem.** 160 g sind rund 1,7 g je Kilo
 * Ausgangsgewicht; im Defizit mit Krafttraining ist das die Größe, bei der
 * abgenommenes Gewicht eher Fett als Muskel ist.
 *
 * **Das Zielgewicht ist eine Spanne, keine Zahl.** 10 bis 15 kg von 93 sind
 * 78 bis 83. Eine einzelne Zahl hinzuschreiben hieße, sich für ein Ende der
 * Spanne zu entscheiden, das noch niemand entschieden hat.
 *
 * Alle Werte stehen in `settings` und sind in der Oberfläche änderbar — die
 * Waage über zwei, drei Wochen ist die einzige Rückmeldung, die zählt. Wenn
 * sich nichts bewegt, war die Schätzung zu hoch; geht es zu schnell, zu
 * niedrig.
 */
function migration_053(Database $db): void
{
    $db->transaction(function (Database $db): void {
        foreach ([
            'ziel_kcal'         => '2400',   // Umsatz rund 2.700 minus 300
            'ziel_protein_g'    => '160',
            'ziel_gewicht_von'  => '78',     // 15 kg runter
            'ziel_gewicht_bis'  => '83',     // 10 kg runter
            'plan_defizit_kcal' => '300',
            'plan_groesse_cm'   => '183',
            'plan_alter'        => '47',
            'plan_aktivitaet'   => '1.5',    // Bürojob, Kraft 3x, 7–10k Schritte
        ] as $k => $v) {
            $db->setSetting($k, $v);
        }

        /* Die einzelne Zahl weicht der Spanne. Stehen lassen hieße, zwei
           Wahrheiten nebeneinander zu haben, und irgendwann liest jemand die
           falsche. */
        $db->setSetting('ziel_gewicht_kg', null);
    });
}
