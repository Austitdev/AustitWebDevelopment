#!/bin/bash
# SPDX-FileCopyrightText: 2026 austit.de
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Startet die austit Cloud im Codespace: zieht das fertige Image aus dem
# GitHub Package (ghcr.io), sonst lokaler Build, dann docker compose up.

set -uo pipefail
cd "$(dirname "$0")/../.."

echo "=== austit Cloud Testsystem startet ==="
echo "(Log: /tmp/austit-test.log - Fortschritt im Terminal unten)"

# Warten, bis der Docker-Daemon bereit ist (docker-in-din Feature)
for i in $(seq 1 60); do
	if docker info >/dev/null 2>&1; then
		break
	fi
	sleep 2
done

# Fertiges Image aus GitHub Packages holen (privat -> Login mit GITHUB_TOKEN),
# sonst lokal bauen.
if ! docker pull ghcr.io/austitdev/austit-cloud:test 2>/dev/null; then
	echo "ghcr-Pull fehlgeschlagen - versuche Login mit GITHUB_TOKEN ..."
	if [ -n "${GITHUB_TOKEN:-}" ]; then
		echo "$GITHUB_TOKEN" | docker login ghcr.io -u "$(gh api user --jq .login 2>/dev/null || echo austitdev)" --password-stdin 2>/dev/null \
			&& docker pull ghcr.io/austitdev/austit-cloud:test 2>/dev/null
	fi
fi

if docker image inspect ghcr.io/austitdev/austit-cloud:test >/dev/null 2>&1; then
	docker tag ghcr.io/austitdev/austit-cloud:test austit-cloud:test
	echo "== Fertiges Image aus ghcr.io geladen (schneller Weg) =="
else
	echo "== Kein fertiges Image verfuegbar - baue lokal (dauert einige Minuten) =="
	docker compose -f austit-dev/docker-compose.test.yml build
fi

# Umgebungsvariablen fuer den Entrypoint (Defaults wie im Testsystem)
export AUSTIT_ADMIN_USER="${AUSTIT_ADMIN_USER:-admin}"
export AUSTIT_ADMIN_PASS="${AUSTIT_ADMIN_PASS:-admin}"
export AUSTIT_DB_HOST="${AUSTIT_DB_HOST:-db}"
export AUSTIT_DB_NAME="${AUSTIT_DB_NAME:-nextcloud}"
export AUSTIT_DB_USER="${AUSTIT_DB_USER:-nextcloud}"
export AUSTIT_DB_PASS="${AUSTIT_DB_PASS:-nextcloud}"

docker compose -f austit-dev/docker-compose.test.yml up -d

echo "== Warte auf Installation (erste Anmeldung anlegen, Apps aktivieren) =="
for i in $(seq 1 90); do
	if curl -fsS -o /dev/null http://localhost:8080/status.php 2>/dev/null; then
		echo ""
		echo "============================================================"
		echo " Fertig! austit Cloud laeuft auf Port 8080."
		echo " Login: admin / admin"
		echo "============================================================"
		exit 0
	fi
	sleep 4
done

echo "Installation braucht laenger - aktueller Stand:"
docker compose -f austit-dev/docker-compose.test.yml ps
docker logs --tail 30 "$(docker ps -q --filter ancestor=austit-cloud:test | head -1)" 2>/dev/null || true
