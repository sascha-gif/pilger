<?php
/**
 * Die Morgenpost-Karte.
 *
 * Stand urspruenglich im Camino-Plan, gleich unter Google Health. Dort ist
 * sie falsch: der Plan ist abgeschlossen und soll so bleiben, wie er am
 * 30.09. war. Die Karte gehoert zu dem, was 2027 vorhat, und steht deshalb
 * auf der Gesundheitsseite.
 *
 * Als eigene Datei und nicht kopiert, damit es sie genau einmal gibt.
 *
 * Erwartet: $db, $s, $locked, $mStand
 */
?>
<div class="gsd" id="morgenpost">
      <div class="gsd-kopf">
        <span class="gsd-titel">Morgenpost</span>
        <?php if ($mStand['an'] && $mStand['bereit']): ?>
          <span class="gsd-lage ja">läuft · täglich 6:40</span>
        <?php elseif ($mStand['bereit']): ?>
          <span class="gsd-lage offen">eingerichtet, aber ausgeschaltet</span>
        <?php else: ?>
          <span class="gsd-lage offen">es fehlt: <?= h(implode(', ', $mStand['fehlt'])) ?></span>
        <?php endif; ?>
      </div>

      <p class="gsd-text">
        Jeden Morgen um 6:40 ein kurzer Text per Mail: was die Nacht war, was der
        gestrige Tag hergab, und was davon aus dem Rahmen fällt. Die Zahlen rechnet
        der Server, die Sätze schreibt Claude — <b>Schlaf, Puls, Schritte, Gewicht</b>.
        <b>Essen und Trinken sind nicht dabei:</b> Google gibt sie nicht heraus, dort
        gibt es nur ein Schreibrecht und kein Leserecht.
      </p>

      <div class="gsd-form">
        <label>Mailserver <input type="text" id="mpHost" placeholder="smtp.beispiel.de"
          value="<?= h((string) ($s['mail_host'] ?? '')) ?>"<?= $locked ? ' disabled' : '' ?>></label>
        <label>Port <input type="number" id="mpPort" style="max-width:7em"
          value="<?= h((string) ($s['mail_port'] ?? '587')) ?>"<?= $locked ? ' disabled' : '' ?>></label>
        <label>Postfach <input type="text" id="mpUser" placeholder="du@beispiel.de" autocomplete="username"
          value="<?= h((string) ($s['mail_user'] ?? '')) ?>"<?= $locked ? ' disabled' : '' ?>></label>
        <label>Passwort <input type="password" id="mpPass" autocomplete="new-password"
          placeholder="<?= isset($s['mail_pass']) && $s['mail_pass'] !== '' ? '•••••• (liegt)' : '' ?>"<?= $locked ? ' disabled' : '' ?>></label>
        <label>Empfänger <input type="text" id="mpAn" placeholder="du@beispiel.de"
          value="<?= h((string) ($s['mail_an'] ?? '')) ?>"<?= $locked ? ' disabled' : '' ?>></label>
        <label class="gsd-schalter">
          <input type="checkbox" id="mpAn1"<?= $mStand['an'] ? ' checked' : '' ?><?= $locked ? ' disabled' : '' ?>>
          jeden Morgen verschicken
        </label>
        <div class="gsd-knoepfe">
          <button type="button" class="tb-mini" id="mpSpeichern"<?= $locked ? ' disabled' : '' ?>>Speichern</button>
          <button type="button" class="tb-mini" id="mpProbe"<?= $locked ? ' disabled' : '' ?>>Probe schicken</button>
        </div>
        <p class="gsd-stand" id="mpStand">
          <?php if ($mStand['zuletzt']): ?>
            Zuletzt verschickt <?= h(date('d.m.Y H:i', strtotime((string) $mStand['zuletzt']))) ?><?php
          endif; ?>
          <?php if ($mStand['fehler']): ?>
            <span class="schief"><?= h((string) $mStand['fehler']) ?></span>
          <?php endif; ?>
        </p>
        <p class="gsd-klein">
          Das Mailpasswort liegt danach im Klartext in deiner Datenbank — auf deinem
          Server, hinter deinem Passwort. Ein Server, der sich an einem Postfach
          anmelden soll, muss es lesen können. Wer das nicht will, lässt die
          Morgenpost aus.
        </p>
      </div>
    </div>
