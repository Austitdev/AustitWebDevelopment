<!--
SPDX-FileCopyrightText: 2026 austit.de
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# austit_store – Austit Store für Nextcloud

Der eigene App-Store der austit Cloud (NC 28+): Apps, Katalog und Freigaben
sind komplett grafisch bedienbar – keine JSON-Felder, kein GitHub-Login.

## Funktionen

- **App-Kacheln**: Alle mitgelieferten Apps aus `custom_apps/` erscheinen als
  Kacheln mit Icon, Name, Version und Status (aktiv / deaktiviert / nur Gruppen)
- **Freigabe per Chip**: Admins klicken pro App auf „Alle Nutzer" oder auf
  einzelne Gruppen-Chips – sofort gespeichert, keine Texteingabe nötig
- **Standard-Apps**: Systemweite Apps bleiben für alle vorausgewählt und
  können weder deaktiviert noch entfernt werden
- **Aktivieren / Deaktivieren / Entfernen**: Ein Klick pro App; vor dem
  Entfernen wird automatisch ein Zip-Backup im App-Data-Ordner angelegt
- **Nextcloud App Store**: Weitere Apps (Kalender, Aufgaben, …) lassen sich
  direkt aus dem offiziellen Nextcloud-App-Store suchen und hinzufügen
- **Nutzer-Ansicht**: Freigegebene Apps erscheinen mit einem einfachen
  An/Aus-Schalter – die persönliche Auswahl ändert den technischen
  App-Status nicht
- Voll austit-Design: dunkle Glas-Kacheln, Akzent `#0080ff`

## Voraussetzungen

- PHP-Erweiterung `zip`
- `custom_apps` muss für den Webserver-Benutzer beschreibbar sein
- Für Nextcloud-App-Store-Installationen muss `appstoreenabled` aktiv sein
  (Standard) und der Server Internetzugriff zu `apps.nextcloud.com` haben

## Installation

```bash
cd /var/www/cloud/custom_apps
cp -r <repo-checkout>/custom_apps/austit_store ./austit_store
cd /var/www/cloud
sudo -u www-data php occ app:enable austit_store
```

Danach erscheint „Austit Store" im App-Menü. Admins sehen zusätzlich die
Verwaltung (Freigabe-Chips, Aktivierung, App-Store-Suche).

## Rollen

| Rolle | Kann |
| --- | --- |
| Admin | Apps aktivieren/deaktivieren/entfernen, Freigaben (Alle/Gruppen) setzen, Standard-Apps festlegen, Nextcloud-App-Store-Apps installieren |
| Nutzer | Freigegebene Apps per Schalter in die eigene Store-Auswahl aufnehmen oder abwählen |

## Endpunkte

| Methode | Route | Zweck |
| --- | --- | --- |
| GET | `/apps/austit_store/api/apps` | Katalog (Admin: mit Freigaben & Gruppen; Nutzer: nur freigegebene) |
| PUT | `/apps/austit_store/api/selection` | Persönliche Auswahl eines Nutzers |
| POST | `/apps/austit_store/api/enable` | App aktivieren, optional nur für Gruppen (Admin) |
| POST | `/apps/austit_store/api/disable` | App deaktivieren (Admin) |
| POST | `/apps/austit_store/api/remove` | App entfernen, inkl. Backup (Admin) |
| GET | `/apps/austit_store/api/appstore?q=` | Nextcloud-App-Store durchsuchen (Admin) |
| POST | `/apps/austit_store/api/appstore` | App aus dem Nextcloud App Store installieren (Admin) |
| GET/PUT | `/apps/austit_store/api/config` | Freigaben und Standard-Apps (Admin) |

## Sicherheit

- Konfiguration, Aktivierung, Entfernen und App-Store-Installationen sind
  Admins vorbehalten
- App-IDs und Gruppen werden serverseitig validiert
- Nutzer sehen ausschließlich Apps, die per „Alle Nutzer"-Chip oder für
  eine ihrer Gruppen freigegeben sind
- Vor jedem Entfernen/Update wird automatisch ein Zip-Backup angelegt
