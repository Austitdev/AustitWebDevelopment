#!/bin/bash
# SPDX-FileCopyrightText: 2026 austit.de
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# austit-Updater: Haelt eine installierte austit Cloud automatisch aktuell.
# Prueft, ob auf origin/main neuere Commits liegen (Core, Talk/spreed,
# austit-Apps - alles kommt aus dem Repo bzw. dessen Releases) und spielt
# sie ein: Wartungsmodus -> git pull -> occ upgrade -> App-Updates ->
# Wartungsmodus aus.
#
# Sicherheitsregeln:
#   - Nur ziehen, wenn der letzte austit-checks-Lauf auf main GRUEN war
#     (niemals roten Code ausrollen).
#   - Versionen duerfen nur VORWAERTS springen.
#   - Rollback: git reset auf den alten Stand + occ upgrade (Anleitung
#     unten im Log-Abschnitt).
#
# Installation (systemd-Timer, stuendliche Pruefung):
#   cp austit-updater.sh /usr/local/bin/austit-updater
#   chmod +x /usr/local/bin/austit-updater
#   cat > /etc/systemd/system/austit-updater.service <<'UNIT'
#   [Unit]
#   Description=austit Cloud Auto-Updater
#   After=network-online.target
#   [Service]
#   Type=oneshot
#   ExecStart=/usr/local/bin/austit-updater --path /var/www/html
#   UNIT
#   cat > /etc/systemd/system/austit-updater.timer <<'UNIT'
#   [Unit]
#   Description=stuendliche Update-Pruefung der austit Cloud
#   [Timer]
#   OnCalendar=hourly
#   RandomizedDelaySec=600
#   Persistent=true
#   [Install]
#   WantedBy=timers.target
#   UNIT
#   systemctl daemon-reload && systemctl enable --now austit-updater.timer
#
# Alternativ per Cron:
#   0 * * * * root /usr/local/bin/austit-updater --path /var/www/html >> /var/log/austit-updater.log 2>&1
#
# Optionen:
#   --path PFAD        Installationsordner (Default /var/www/html)
#   --check-only       Nur pruefen und melden, nichts aendern
#   --quiet            Nur bei Aenderungen/Fehlern melden (fuer Cron)

set -euo pipefail

PFAD="/var/www/html"
CHECK_ONLY=0
QUIET=0

while [ $# -gt 0 ]; do
  case "$1" in
    --path) PFAD="${2:?--path braucht einen Pfad}"; shift 2 ;;
    --check-only) CHECK_ONLY=1; shift ;;
    --quiet) QUIET=1; shift ;;
    *) echo "Unbekannte Option: $1"; grep '^#' "$0" | sed 's/^# \{0,1\}//' | head -8; exit 1 ;;
  esac
done
PFAD="${PFAD%/}"

log() { [ "$QUIET" = "0" ] && echo "[$(date '+%Y-%m-%d %H:%M:%S')] $*" || true; }
info() { echo "[$(date '+%Y-%m-%d %H:%M:%S')] $*"; }

[ -d "$PFAD/.git" ] || { info "Kein austit-Repo in $PFAD (kein .git) - nichts zu tun."; exit 0; }
[ -f "$PFAD/occ" ] || { info "occ nicht gefunden - $PFAD ist keine Cloud."; exit 1; }

WWW_USER="$(stat -c '%U' "$PFAD")"
occ() { sudo -u "$WWW_USER" php "$PFAD/occ" "$@"; }

cd "$PFAD"
LOKAL="$(git rev-parse HEAD)"

# 1) Neue Commits holen (ohne anzuwenden)
git fetch --quiet origin main || { info "git fetch fehlgeschlagen (Netz?). Naechster Versuch beim naechsten Lauf."; exit 0; }
REMOTE="$(git rev-parse origin/main)"

if [ "$LOKAL" = "$REMOTE" ]; then
  log "Aktuell ($(git log -1 --format='%h %s' | head -c 80))."
  exit 0
fi

VORWAERTS="$(git rev-list --count "$LOKAL..$REMOTE")"
HINTER="$(git rev-list --count "$REMOTE..$LOKAL")"
[ "$VORWAERTS" -gt 0 ] || { info "Remote liegt hinter uns ($HINTER Commits) - kein Auto-Downgrade, manueller Abgleich noetig."; exit 0; }
info "Update verfuegbar: $VORWAERTS neue Commits ($(git log -1 --format='%s' origin/main | head -c 60))."

# 2) CI-Zustand von origin/main pruefen (nur gruen ausrollen)
CI="$(curl -fsS --max-time 15 \
  "https://api.github.com/repos/Austitdev/AustitWebDevelopment/actions/runs?branch=main&per_page=1" \
  | php -r 'echo json_decode(stream_get_contents(STDIN), true)["workflow_runs"][0]["conclusion"] ?? "unbekannt";' \
  2>/dev/null || echo "unbekannt")"
if [ "$CI" != "success" ]; then
  info "Letzter CI-Lauf auf main ist '$CI' - Update wird UEBERSPRUNGEN (nur gruen wird ausgerollt)."
  exit 1
fi
info "CI auf main ist gruen - Update wird eingespielt."

[ "$CHECK_ONLY" = "1" ] && { info "CHECK-ONLY: Update vorhanden, wuerde jetzt einspielen."; exit 0; }

# 3) Einspielen
ALT_VERSION="$(grep -oP "OC_VersionString = '\K[^']+" "$PFAD/version.php")"
info "Wartungsmodus an ..."
occ maintenance:mode --on

STANDB="$(git stash list | wc -l)"
git pull --ff-only origin main

info "occ upgrade laeuft ..."
occ upgrade || {
  info "occ upgrade FEHLGESCHLAGEN - Rollback-Anleitung:"
  info "  cd $PFAD && git reset --hard $LOKAL && sudo -u $WWW_USER php occ upgrade && sudo -u $WWW_USER php occ maintenance:mode --off"
  info "Wartungsmodus bleibt AN bis Rollback durchgefuehrt ist."
  exit 1
}
occ db:add-missing-indices >/dev/null 2>&1 || true
occ app:update --all >/dev/null 2>&1 || true

occ maintenance:mode --off
NEU_VERSION="$(grep -oP "OC_VersionString = '\K[^']+" "$PFAD/version.php")"
TALK="$(grep -oP '<version>\K[^<]+' "$PFAD/custom_apps/spreed/appinfo/info.xml" 2>/dev/null | head -1 || echo '?')"
info "Update abgeschlossen: $ALT_VERSION -> $NEU_VERSION (Talk $TALK), Stand $(git log -1 --format='%h')."
