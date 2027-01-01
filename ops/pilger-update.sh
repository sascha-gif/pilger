#!/usr/bin/env bash
#
# Holt neue Fassungen aus dem öffentlichen Repository und baut die Container
# nur dann neu, wenn sich wirklich etwas geändert hat. Wird vom Zeitgeber
# pilger-update.timer alle fünf Minuten aufgerufen.
#
# Der Server zieht den Code selbst — es kommt also niemand von außen herein.
# Das Repository ist öffentlich, deshalb braucht dieser Abruf keine Anmeldung.

set -euo pipefail

APP_DIR="/opt/pilger-milsh"

# Aus einer Kopie weiterlaufen: gleich folgt ein `git reset --hard`, das diese
# Datei mitten im Lauf austauschen kann — und bash liest Skripte häppchenweise
# nach, statt sie einmal komplett einzulesen. Ohne die Kopie führte eine
# Änderung an genau dieser Datei zu unvorhersehbarem Verhalten.
if [ "${PILGER_SELFCOPY:-}" != "1" ]; then
  copy="$(mktemp /tmp/pilger-update.XXXXXX)"
  cp "$0" "$copy"
  chmod +x "$copy"
  PILGER_SELFCOPY=1 exec "$copy" "$@"
fi
trap 'rm -f "$0"' EXIT

cd "$APP_DIR"

git fetch --quiet origin main

before="$(git rev-parse HEAD)"
after="$(git rev-parse origin/main)"

if [ "$before" = "$after" ]; then
  exit 0
fi

echo "Neue Fassung: ${before:0:7} → ${after:0:7}"
git reset --hard --quiet origin/main

# ---- Zeitgeber nachziehen -------------------------------------------------
#
# Neue oder geänderte systemd-Einheiten kommen mit dem Code mit und werden
# hier eingespielt. Der Grund ist die Projektregel: **kein Terminal-Kram für
# Sascha.** Ein Skript, das er einmal von Hand mit sudo aufrufen muss, ist
# genau das — und bei einem Zeitgeber fällt es nicht einmal auf, wenn er es
# vergisst: die Seite läuft ja weiter, nur die Morgenpost kommt nie.
#
# Dieses Skript läuft als root, alle fünf Minuten, und hat den frischen Code
# schon daliegen. Es ist die einzige Stelle, an der das von selbst passieren
# kann.
#
# Angefasst wird nur, was sich wirklich unterscheidet — sonst liefe bei jedem
# Deploy ein daemon-reload ohne Anlass. Und es darf nichts davon den Deploy
# umbringen: ein kaputter Zeitgeber ist ärgerlich, eine Website, die deshalb
# nicht mehr hochkommt, ist schlimmer. Deshalb hier überall `|| true`.
einheiten_nachziehen() {
  command -v systemctl >/dev/null 2>&1 || return 0
  [ "$(id -u)" -eq 0 ] || return 0

  local geaendert=0 quelle ziel name tmp
  for quelle in ops/pilger-*.service ops/pilger-*.timer; do
    [ -f "$quelle" ] || continue
    name="$(basename "$quelle")"
    ziel="/etc/systemd/system/$name"

    # @APP_DIR@ wird ersetzt, damit eine Einheit auch dann stimmt, wenn das
    # Projekt einmal woanders liegt als unter /opt/pilger-milsh.
    tmp="$(mktemp)"
    sed "s|@APP_DIR@|$APP_DIR|g" "$quelle" > "$tmp"

    if ! cmp -s "$tmp" "$ziel" 2>/dev/null; then
      install -m 644 "$tmp" "$ziel" && geaendert=1
      echo "Zeitgeber aktualisiert: $name"
    fi
    rm -f "$tmp"
  done

  [ "$geaendert" -eq 1 ] || return 0

  systemctl daemon-reload || true
  for quelle in ops/pilger-*.timer; do
    [ -f "$quelle" ] || continue
    systemctl enable --now "$(basename "$quelle")" >/dev/null 2>&1 || true
  done
}
einheiten_nachziehen || true

# --build, weil die Änderungen im Image stecken; ohne Änderung am Dockerfile
# nutzt Docker seinen Zwischenspeicher und ist in Sekunden durch.
# --remove-orphans räumt Container weg, deren Dienst es nicht mehr gibt —
# sonst blockiert ein umbenannter Dienst den Namen, den der neue haben will.
# Stand und Bauzeit ins Image geben, damit die Seite selbst sagen kann,
# was gerade laeuft.
export GIT_COMMIT="$(git rev-parse --short HEAD)"
export BUILD_TIME="$(date -u +%Y-%m-%dT%H:%M:%SZ)"

# --pull: das Basis-Image frisch holen. Ohne das nimmt Docker beim Bauen die
# Fassung aus seinem Zwischenspeicher — ein gepatchtes php:8.3.x läge dann auf
# der Registry, und der Deploy würde weiter die alte Fassung ausliefern, ohne
# dass es irgendwo auffiele. Genau das war bei CVE-2026-109618/109619 die
# Gefahr. Kostet nichts: gebaut wird ohnehin nur, wenn ein neuer Stand da ist.
docker compose build --pull

if ! docker compose up -d --remove-orphans; then
  echo "Start fehlgeschlagen — Container abräumen und neu aufbauen."
  # down ohne -v: die benannten Volumes und damit alle Daten bleiben erhalten.
  docker compose down --remove-orphans
  docker compose up -d
fi

echo "Aktualisiert auf ${after:0:7}"
