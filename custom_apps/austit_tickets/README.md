<!--
SPDX-FileCopyrightText: 2026 austit.de
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# austit_tickets – Ticketsystem für Nextcloud

Einfaches Ticketsystem (NC 28+) für den internen Gebrauch.

## Funktionen

- Tickets mit Titel, Beschreibung, Kundenkontakt (Name/E-Mail)
- Status: Neu, In Arbeit, Wartend, Erledigt, Geschlossen
- Prioritäten: Niedrig, Normal, Hoch, Dringend
- Zuweisung an Nextcloud-Nutzer (User-ID)
- Kommentare pro Ticket (mit Autor und Zeitstempel)
- Filter nach Status
- E-Mail-Eingang (Tickets per Mail anlegen) ist als Ausbau geplant

Alle Endpunkte erfordern einen eingeloggten Nextcloud-Nutzer.

## Installation

```bash
cd /var/www/cloud/custom_apps
cp -r <repo-checkout>/austit_tickets ./austit_tickets
cd /var/www/cloud
sudo -u www-data php occ app:enable austit_tickets
sudo -u www-data php occ migrations:execute austit_tickets 1000Date20241116120000
```

Danach `/apps/austit_tickets` öffnen.
