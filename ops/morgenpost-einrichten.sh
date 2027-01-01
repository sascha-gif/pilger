#!/usr/bin/env bash
# Die Morgenpost auf einem Server nachrüsten, der schon läuft.
#
# setup-server.sh richtet sie bei einer Neuinstallation mit ein. Wer den
# Server vorher aufgesetzt hat, braucht diesen einen Aufruf — danach nie
# wieder, der Rest geht über die Oberfläche.
#
#     sudo /opt/pilger-milsh/ops/morgenpost-einrichten.sh
set -euo pipefail

APP_DIR="${APP_DIR:-/opt/pilger-milsh}"
cd "$APP_DIR"

[ "$(id -u)" -eq 0 ] || { echo "Bitte mit sudo aufrufen." >&2; exit 1; }

install -m 644 ops/pilger-morgenpost.service /etc/systemd/system/pilger-morgenpost.service
install -m 644 ops/pilger-morgenpost.timer   /etc/systemd/system/pilger-morgenpost.timer
systemctl daemon-reload
systemctl enable --now pilger-morgenpost.timer

echo
echo "Eingerichtet. Nächster Lauf:"
systemctl list-timers pilger-morgenpost.timer --no-pager | sed -n '1,2p'
echo
echo "Verschickt wird erst, wenn in der Seite unter „Morgenpost\" ein Postfach"
echo "steht und der Schalter umgelegt ist. Einmal ausprobieren:"
echo "  docker compose exec -T app php ops/morgenpost.php --trocken"
