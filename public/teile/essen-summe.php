<?php
/**
 * Die Tagessumme.
 *
 * `offen` steht bewusst mit drin: 900 kcal sehen nach einem sehr guten Tag
 * aus, solange nicht danebensteht, dass drei Einträge ohne Zahlen dabei sind.
 *
 * Erwartet: $summe
 */
$rest = (int) $summe['ziel_kcal'] - (int) $summe['kcal'];
?>
<div class="summe-zahlen">
  <div class="summe-gross">
    <b><?= number_format((float) $summe['kcal'], 0, ',', '.') ?></b>
    <span>von <?= number_format((float) $summe['ziel_kcal'], 0, ',', '.') ?> kcal</span>
  </div>
  <div class="summe-balken" role="img"
       aria-label="<?= (int) $summe['kcal'] ?> von <?= (int) $summe['ziel_kcal'] ?> kcal">
    <i style="width:<?= max(0, min(100, $summe['ziel_kcal'] > 0 ? round($summe['kcal'] / $summe['ziel_kcal'] * 100) : 0)) ?>%"
       class="<?= $summe['kcal'] > $summe['ziel_kcal'] ? 'drueber' : '' ?>"></i>
  </div>
  <p class="summe-rest">
    <?php if ($rest >= 0): ?>
      noch <b><?= number_format((float) $rest, 0, ',', '.') ?></b> kcal
    <?php else: ?>
      <b class="schief"><?= number_format((float) -$rest, 0, ',', '.') ?> kcal drüber</b>
    <?php endif; ?>
    · Protein <b><?= (int) $summe['protein_g'] ?></b>/<?= (int) $summe['ziel_protein_g'] ?> g
    <?php if ((int) $summe['offen'] > 0): ?>
      · <b class="schief"><?= (int) $summe['offen'] ?> ohne Zahlen</b>
    <?php endif; ?>
  </p>
</div>
