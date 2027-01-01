<?php
/**
 * Eine Zeile im Essenstagebuch.
 *
 * Als eigene Datei, weil sie an zwei Stellen gebraucht wird: beim Aufbau der
 * Seite und wenn JavaScript nach dem Eintragen eine Zeile nachschiebt. Zwei
 * Fassungen derselben Zeile — eine in PHP, eine in JavaScript — laufen
 * auseinander, sobald jemand eine davon anfasst.
 *
 * Erwartet: $z (eine Zeile aus food_log)
 */
$geschaetzt = (int) ($z['geschaetzt'] ?? 1) === 1;
?>
<li class="ess-zeile" data-id="<?= (int) $z['id'] ?>">
  <div class="ess-kopf">
    <span class="ess-zeit"><?= h((string) ($z['zeit'] ?? '')) ?></span>
    <span class="ess-was"><?= h((string) $z['text_raw']) ?></span>
    <button type="button" class="ess-weg" title="Löschen" aria-label="Löschen">×</button>
  </div>
  <div class="ess-zahlen">
    <?php foreach ([
      'kcal'            => ['kcal', ''],
      'protein_g'       => ['Protein', ' g'],
      'kohlenhydrate_g' => ['Kohlenhydrate', ' g'],
      'fett_g'          => ['Fett', ' g'],
    ] as $feld => [$name, $einheit]): ?>
      <label class="ess-wert<?= $geschaetzt ? ' ist-geschaetzt' : '' ?>">
        <span><?= h($name) ?></span>
        <input type="number" inputmode="numeric" data-feld="<?= h($feld) ?>"
               value="<?= $z[$feld] === null ? '' : (int) $z[$feld] ?>"
               placeholder="—"<?= $locked ? ' disabled' : '' ?>><?= h($einheit) ?>
      </label>
    <?php endforeach; ?>
  </div>
  <?php if (($z['hinweis'] ?? null) !== null): ?>
    <p class="ess-hinweis"><?= h((string) $z['hinweis']) ?></p>
  <?php endif; ?>
  <?php if ($geschaetzt && $z['kcal'] !== null): ?>
    <p class="ess-marke">geschätzt — antippen und überschreiben, wenn es danebenliegt</p>
  <?php endif; ?>
</li>
