<!--
SPDX-FileCopyrightText: 2026 austit.de
SPDX-License-Identifier: AGPL-3.0-or-later
-->

# esign – Unterschriften & Lastschriften für Nextcloud

Nextcloud-App (NC 28+) zum elektronischen Einholen von SEPA-Lastschriftmandaten:

- Admin legt Anfrage an (Name, E-Mail, IBAN optional, Verwendungszweck, Betrag optional)
- Kunde erhält E-Mail mit Token-Link zur öffentlichen Signaturseite
- Kunde prüft seine Daten, bestätigt die IBAN, unterschreibt auf dem Signatur-Pad
- Mandat wird serverseitig bei Stripe angelegt (SetupIntent, SEPA, off_session)
- Optional wird der hinterlegte Betrag sofort als Lastschrift eingezogen
- Unterschrift, IBAN und Metadaten werden AES-256-GCM-verschlüsselt gespeichert
  (Schlüssel liegt im App-Data-Verzeichnis außerhalb des Webroots)
- Bestätigungsmail mit generiertem PDF (Mandatstext + eingebettete Unterschrift)
- Admin-UI: Anfragen, Status, Lastschriften auslösen, Widerruf
- Stripe-Webhook (HMAC-verifiziert) aktualisiert Zahlungsstatus

## Installation

```bash
cd /var/www/cloud/custom_apps
git clone <dieses-repo> esign-src
cp -r esign-src/esign ./esign
cd /var/www/cloud
sudo -u www-data php occ app:enable esign
sudo -u www-data php occ migrations:execute esign 1000Date20241116000000
```

Danach unter `/apps/esign` den Stripe-API-Key, Webhook-Secret,
Absender-Adresse und die Gläubiger-ID eintragen.

## Sicherheitshinweise

- Keine Composer-Abhängigkeiten; Stripe-REST-API via cURL
- Stripe-API-Key wird verschlüsselt in der App-Konfiguration gespeichert
- Webhook-Signaturprüfung mit Zeittoleranz (300 s)
- Signaturseite läuft ohne Login, ist aber an einen 64-Zeichen-Token gebunden
  (in der DB liegt nur der SHA-256-Hash des Tokens)

**Vor Produktivbetrieb:** mit `sk_test_…` testen, Rechtsprüfung des
Mandatstexts durchführen (Gläubiger-ID erforderlich) und DSGVO-Datenschutz
abstimmen (IBAN, IP, Unterschrift sind personenbezogene Daten).
