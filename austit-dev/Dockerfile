# SPDX-FileCopyrightText: 2026 austit.de
# SPDX-License-Identifier: AGPL-3.0-or-later

# Image der austit Cloud fuer Testsysteme.
#
# Das Basis-Image entspricht dem der lokalen Entwicklung (PHP, Apache,
# occ-Wrapper, entrypoint-Hooks). Der komplette Server-Fork wird ins
# Dokumentroot kopiert und ueberschreibt damit die Nextcloud-Dateien des
# Basis-Images, genau wie der Bind-Mount in der Dev-Umgebung.
#
# Build aus dem Wurzelverzeichnis des Repos:
#   docker build -f austit-dev/Dockerfile -t austit-cloud:test .
# Start (mit PostgreSQL und Cron):
#   docker compose -f austit-dev/docker-compose.test.yml up -d
# Aufruf: http://localhost:8081  (Login: admin / admin)

FROM nextcloud:35.0.2-apache

# yt-dlp + ffmpeg: Download-Engine der App austit_medien (YouTube-Proxy,
# Videos werden einmalig in den Cloud-Cache geladen und daraus gestreamt).
RUN apt-get update \
	&& apt-get install -y --no-install-recommends ffmpeg python3 python3-pip \
	&& rm -rf /var/lib/apt/lists/* \
	&& (pip3 install --break-system-packages yt-dlp || pip3 install yt-dlp)

# Server-Fork inkl. austit-Apps, Theme und austit-dev-Hilfsdateien.
COPY . /var/www/html/

# Feste Cloud-Konfiguration (Updates nur fuer Standard-Apps, kein
# Web-Updater, App-Update-Blocklist fuer alle eigenentwickelten Apps).
COPY austit-dev/austit.config.php /var/www/html/config/austit.config.php

# PHP- und Apache-Einstellungen wie auf dem VPS.
COPY austit-dev/php-austit.ini /usr/local/etc/php/conf.d/zz-austit.ini
COPY austit-dev/apache-austit.conf /etc/apache2/conf-enabled/zz-austit.conf

# Installations-Start fuer das Testsystem (PostgreSQL, occ-Setup, Apps aktivieren).
# Kein chmod -R ueber den Dokumentroot: Git-Checkouts bringen bereits
# 644/755 mit, COPY uebernimmt die Rechte, und die beschreibbaren
# Verzeichnisse (data, custom_apps) uebernimmt der Entrypoint per chown.
COPY --chmod=755 austit-dev/test-entrypoint.sh /usr/local/bin/austit-test-entrypoint.sh

ENTRYPOINT ["/bin/sh", "/usr/local/bin/austit-test-entrypoint.sh"]
