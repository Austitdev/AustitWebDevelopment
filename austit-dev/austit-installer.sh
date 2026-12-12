#!/bin/bash
# SPDX-FileCopyrightText: 2026 austit.de
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# austit-Installer: Migration einer offiziellen Nextcloud-Installation
# auf die austit Cloud - Bestand (Datenbank, Nutzer, Passwoeter,
# Dateien, Konfiguration) bleibt vollstaendig erhalten.
#
# Funktionsweise: Der Zustand einer Nextcloud lebt in drei Dingen -
#   1. der Datenbank (Nutzer, Passwoeter, Shares, Kalender, Chat-Verlauf ...)
#      Sharings, Freigabelinks, Gruppen, Kalender ... leben ALLE hier.
#   2. dem Datenverzeichnis (alle Dateien)
#   3. config/config.php (DB-Zugang, Pfade, Instanz-ID)
# Der PHP-Code selbst ist zustandslos. Der Installer sichert diese drei
# Dinge, tauscht den Code gegen die austit Cloud und spielt sie zurueck.
# Danach laeuft occ upgrade (Datenbank-Schema an neue Version anpassen)
# und die austit-Apps werden aktiviert.
#
# Verwendung (als root auf dem Server):
#   ./austit-installer.sh --source /var/www/html              # Migration
#   ./austit-installer.sh --source /var/www/html --dry-run     # nur pruefen
#   ./austit-installer.sh --source /var/www/html --repo URL --branch main
#
# Optionen:
#   --source PFAD    Installationsordner der bestehenden Nextcloud (Pflicht)
#   --repo URL       Git-Repo der austit Cloud
#                    (Standard: git@github.com:Austitdev/AustitWebDevelopment.git,
#                    fuer Server ohne SSH-Key: https://github.com/Austitdev/...; private Repos benoetigen Token)
#   --branch NAME    Branch/Tag zum Auschecken (Standard: main)
#   --backup PFAD    Sicherungsordner (Standard: /root/austit-backup-<Datum>)
#   --dry-run        Nur pruefen, nichts aendern
#   --skip-db-backup Bei sehr grossen DBs (trotzdem config/data sichern!)
#   --help           Diese Hilfe

set -euo pipefail

REPO="https://github.com/Austitdev/AustitWebDevelopment.git"
BRANCH="main"
QUELLE=""
BACKUP=""
DRYRUN=0
SKIP_DB=0

farbe_gruen() { printf '\033[32m%s\033[0m\n' "$1"; }
farbe_rot()   { printf '\033[31m%s\033[0m\n' "$1"; }
schritt()     { printf '\n\033[1m== %s ==\033[0m\n' "$1"; }
abbruch()     { farbe_rot "FEHLER: $1"; farbe_rot "Abbruch. Nichts zerstoert (Backups siehe $BACKUP)."; exit 1; }

while [ $# -gt 0 ]; do
  case "$1" in
    --source) QUELLE="${2:?--source braucht einen Pfad}"; shift 2 ;;
    --repo) REPO="$2"; shift 2 ;;
    --branch) BRANCH="$2"; shift 2 ;;
    --backup) BACKUP="$2"; shift 2 ;;
    --dry-run) DRYRUN=1; shift ;;
    --skip-db-backup) SKIP_DB=1; shift ;;
    --help|-h) grep '^#' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
    *) abbruch "Unbekannte Option: $1 (--help zeigt alle)" ;;
  esac
done

[ -n "$QUELLE" ] || abbruch "--source fehlt: Pfad der bestehenden Nextcloud angeben (--help)"
QUELLE="${QUELLE%/}"
STAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP="${BACKUP:-/root/austit-backup-$STAMP}"

# ---------------------------------------------------------------------------
schritt "1/8  Vorpruefung"
[ -d "$QUELLE" ] || abbruch "Quellordner $QUELLE nicht gefunden"
[ -f "$QUELLE/config/config.php" ] || abbruch "Keine Nextcloud-Konfiguration in $QUELLE/config/config.php"
[ -f "$QUELLE/version.php" ] || abbruch "version.php fehlt - ist $QUELLE ueberhaupt eine Nextcloud?"
[ "$(id -u)" = "0" ] || abbruch "Skript als root ausfuehren (Webserver-Rechte muessen stimmen)"

occ() { sudo -u "$(stat -c '%U' "$QUELLE")" php "$QUELLE/occ" "$@"; }

# Versionen vergleichen: gleiche NC-Hauptversion noetig (austit = NC 35er Fork)
NC_VERSION="$(grep -oP "OC_VersionString = '\K[^']+" "$QUELLE/version.php")"
NC_MAJOR="${NC_VERSION%%.*}"
farbe_gruen "Gefunden: Nextcloud $NC_VERSION in $QUELLE"
[ "$NC_MAJOR" = "35" ] || abbruch "Quelle ist Nextcloud $NC_MAJOR - die austit Cloud basiert auf 35.x. Erst auf 35 updaten, dann migrieren."

WWW_USER="$(stat -c '%U' "$QUELLE")"
WWW_GRUPPE="$(stat -c '%G' "$QUELLE")"
farbe_gruen "Webserver-Besitzer: $WWW_USER:$WWW_GRUPPE"

# Datenverzeichnis ermitteln
DATADIR="$(php -r '
$config = include $argv[1];
echo $config["datadirectory"] ?? $argv[2] . "/data";' "$QUELLE/config/config.php" "$QUELLE")"
[ -d "$DATADIR" ] || abbruch "Datenverzeichnis $DATADIR nicht gefunden"
farbe_gruen "Datenverzeichnis: $DATADIR"

DB_TYPE="$(php -r '
$config = include $argv[1];
echo $config["dbtype"] ?? "mysql";' "$QUELLE/config/config.php")"
farbe_gruen "Datenbank: $DB_TYPE"

command -v git >/dev/null || abbruch "git ist nicht installiert (apt install git)"
[ "$DRYRUN" = "1" ] && farbe_gruen "DRY-RUN: Es wird nichts veraendert - nur geprueft und simuliert."

# ---------------------------------------------------------------------------
schritt "2/8  Wartungsmodus aktivieren"
if [ "$DRYRUN" = "0" ]; then
  occ maintenance:mode --on || abbruch "Wartungsmodus konnte nicht aktiviert werden"
  farbe_gruen "Wartungsmodus AN - Nutzer sehen 'kurz gewartet'"
fi

# ---------------------------------------------------------------------------
schritt "3/8  Sicherung anlegen ($BACKUP)"
mkdir -p "$BACKUP"
if [ "$DRYRUN" = "0" ]; then
  cp -a "$QUELLE/config/config.php" "$BACKUP/config.php.$STAMP"
  [ -f "$QUELLE/config/austit.config.php" ] && cp -a "$QUELLE/config/austit.config.php" "$BACKUP/" || true
  # config-Ordner komplett (externe Konfigurationen, TOTP-Schluessel, App-Konfigs)
  tar -C "$QUELLE/config" -czf "$BACKUP/config-ordner.tar.gz" . 2>/dev/null || true
  # Datenbankdump
  if [ "$SKIP_DB" = "0" ]; then
    DB_NAME="$(php -r '$c = include $argv[1]; echo $c["dbname"];' "$QUELLE/config/config.php")"
    case "$DB_TYPE" in
      mysql|mariadb)
        command -v mysqldump >/dev/null || abbruch "mysqldump fehlt"
        php -r '
$c = include $argv[1];
$dump = "mysqldump --host=" . escapeshellarg($c["dbhost"] ?? "localhost")
  . " --user=" . escapeshellarg($c["dbuser"])
  . " --password=" . escapeshellarg($c["dbpassword"])
  . " --single-transaction --routines " . escapeshellarg($c["dbname"]);
passthru($dump . " | gzip > " . escapeshellarg($argv[2]), $code);
exit($code);' "$QUELLE/config/config.php" "$BACKUP/db-$DB_NAME.sql.gz" \
          || abbruch "Datenbankdump fehlgeschlagen"
        ;;
      pgsql)
        command -v pg_dump >/dev/null || abbruch "pg_dump fehlt"
        sudo -u postgres pg_dump "$DB_NAME" | gzip > "$BACKUP/db-$DB_NAME.sql.gz" \
          || abbruch "Postgres-Dump fehlgeschlagen"
        ;;
      sqlite)
        cp -a "$DATADIR/owncloud.db" "$BACKUP/owncloud.db" 2>/dev/null \
          || cp -a "$DATADIR/.oc.db" "$BACKUP/" 2>/dev/null \
          || abbruch "SQLite-Datenbank nicht gefunden"
        ;;
    esac
    farbe_gruen "Datenbank gesichert: $BACKUP"
  else
    farbe_gruen "DB-Backup uebersprungen (--skip-db-backup)"
  fi
  # Hinweis aufs Datenverzeichnis: bleibt am Ort und wird NICHT verschoben
  farbe_gruen "Datenverzeichnis $DATADIR bleibt unangetastet am Ort (kein Kopieren noetig)"
else
  farbe_gruen "DRY-RUN: Backup uebersprungen"
fi

# ---------------------------------------------------------------------------
schritt "4/8  austit Cloud herunterladen"
NEU="$(mktemp -d /tmp/austit-cloud-XXXXXX)"
if [ "$DRYRUN" = "0" ]; then
  git clone --quiet --depth 1 --branch "$BRANCH" "$REPO" "$NEU" \
    || abbruch "Klon von $REPO ($BRANCH) fehlgeschlagen - URL/Token pruefen"
  [ -f "$NEU/version.php" ] || abbruch "Geklontes Repo enthaelt keine Nextcloud - richtige URL?"
  AUSTIT_VERSION="$(grep -oP "OC_VersionString = '\K[^']+" "$NEU/version.php")"
  TALK_VERSION="$(grep -oP '<version>\K[^<]+' "$NEU/custom_apps/spreed/appinfo/info.xml" 2>/dev/null | head -1 || echo '?')"
  farbe_gruen "austit Cloud $AUSTIT_VERSION (Talk $TALK_VERSION) geklont"
else
  farbe_gruen "DRY-RUN: Klon uebersprungen"
fi

# ---------------------------------------------------------------------------
schritt "5/8  Code austauschen"
if [ "$DRYRUN" = "0" ]; then
  ALT="$BACKUP/code-alt"
  mkdir -p "$ALT"
  # Alten Code beiseite schaffen (ohne data/ - das liegt oft ausserhalb)
  rsync -a --delete --exclude data --exclude "config/config.php" \
    --exclude custom_apps --exclude .git "$QUELLE/" "$ALT/" 2>/dev/null \
    || cp -a "$QUELLE" "$ALT/"

  # Neuen Code einspielen: data und der GESAMTE config-Ordner bleiben
  # unberuehrt (config.php, Theming-Schluessel, TOTP-Geheimnisse,
  # externe Konfigurationen, App-Configs - nichts wird angetastet)
  rsync -a --delete --exclude data --exclude config --exclude .git \
    "$NEU/" "$QUELLE/"
  # Falls der alte config-Ordner fehlen sollte: aus der Sicherung herstellen
  if [ ! -f "$QUELLE/config/config.php" ] && [ -f "$BACKUP/config.php.$STAMP" ]; then
    mkdir -p "$QUELLE/config"
    cp -a "$BACKUP/config.php.$STAMP" "$QUELLE/config/config.php"
  fi
  # austit-Zusatzkonfiguration ins config-Verzeichnis legen (ohne zu ueberschreiben)
  if [ -f "$NEU/austit-dev/austit.config.php" ] && [ ! -f "$QUELLE/config/austit.config.php" ]; then
    cp -a "$NEU/austit-dev/austit.config.php" "$QUELLE/config/austit.config.php"
  fi
  # Zusatz-Apps aus der alten Installation erhalten (die austit nicht mitbringt)
  if [ -d "$ALT/custom_apps" ]; then
    for app in "$ALT/custom_apps"/*; do
      name="$(basename "$app")"
      [ -e "$QUELLE/custom_apps/$name" ] || cp -a "$app" "$QUELLE/custom_apps/$name"
    done
  fi
  chown -R "$WWW_USER:$WWW_GRUPPE" "$QUELLE"
  find "$QUELLE" -type d -exec chmod 555 {} + 2>/dev/null || true
  chmod 755 "$QUELLE" "$QUELLE/occ" 2>/dev/null || true
  farbe_gruen "Code ausgetauscht - config.php, Datenverzeichnis und Zusaetzapps erhalten"
else
  farbe_gruen "DRY-RUN: Austausch uebersprungen"
fi

# ---------------------------------------------------------------------------
schritt "6/8  Datenbank-Migration (occ upgrade)"
if [ "$DRYRUN" = "0" ]; then
  occ upgrade || abbruch "occ upgrade fehlgeschlagen - Log: $QUELLE/data/upgrade.log (Wartungsmodus bleibt AN!)"
  occ db:add-missing-indices || true
  farbe_gruen "Datenbank auf austit-Stand gebracht (Nutzer, Passwoeter, Shares unberuehrt)"
else
  farbe_gruen "DRY-RUN: occ upgrade uebersprungen"
fi

# ---------------------------------------------------------------------------
schritt "7/8  austit-Apps aktivieren"
if [ "$DRYRUN" = "0" ]; then
  for app in austit_store austit_talk austit_notebook austit_shell austit_updates austit_medien spreed esign austit_tickets; do
    if [ -d "$QUELLE/custom_apps/$app" ] || [ -d "$QUELLE/apps/$app" ]; then
      occ app:enable "$app" && farbe_gruen "  App aktiviert: $app"
    fi
  done
  occ app:update --all || true
else
  farbe_gruen "DRY-RUN: App-Aktivierung uebersprungen"
fi

# ---------------------------------------------------------------------------
schritt "8/8  Wartungsmodus aus + Zusammenfassung"
if [ "$DRYRUN" = "0" ]; then
  occ maintenance:mode --off
  rm -rf "$NEU"
  cat <<EOF

$(farbe_gruen "Migration abgeschlossen.")

  Zustand:      alle Nutzer, Passwoeter, Sharings (Freigaben + Rechte),
                 Kalender, Kontakte,
                 Chats und App-Daten sind unveraendert uebernommen.
  Backup:        $BACKUP
                 (config, DB-Dump, alter Code - NICHT sofort loeschen!)
  Cloud:         wie gewohnt erreichbar; App-Menue zeigt jetzt
                 austit Store, austit Talk usw.
  Empfehlung:    ersten Login pruefen, dann Wartungsmodus-Fenster
                 fuer Updates ausserhalb der Stoerzeiten legen.

EOF
else
  farbe_gruen "DRY-RUN abgeschlossen: Alles geprueft, nichts veraendert. Ohne --dry-run startet die Migration."
fi
