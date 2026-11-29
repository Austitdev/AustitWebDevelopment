# austit_store – Austit App Store für Nextcloud

Interne App-Verwaltung (NC 28+): installiert Austit-Apps direkt aus
GitHub-Repositories nach `custom_apps/`.

## Funktionen

- Listet alle Repos eines GitHub-Kontos (z. B. `Austitdev`) – auch private,
  wenn ein Token hinterlegt ist (verschlüsselt gespeichert)
- **Tags**: GitHub-Topics der Repos + eigene Tag-Map (JSON, z. B.
  `{"Austit_Esign": ["unternehmen", "privat"]}`) – Filter-Dropdown im Store
- **Skript-Generator**: Auswahl per Häkchen → fertiges Bash-Installationsskript
  für Kunden-Server (Kopieren oder Download `austit-install.sh`)
- **Versionsabgleich**: Button „Version prüfen“ liest App-ID und Version aus
  dem Repo-Zipball und meldet, ob ein Update verfügbar ist
  (z. B. `1.0.0 → 1.1.0`)
- „Installieren/Aktualisieren“: lädt den Default-Branch als Zip, findet darin
  die Nextcloud-App (Ordner mit `appinfo/info.xml`), sichert eine bestehende
  Version als Zip-Backup im App-Data-Ordner und kopiert die neue Version
  nach `custom_apps/<appid>`
- Admins installieren Apps; Gruppenleitungen können Apps aus einem vom Admin
  freigegebenen Repository-Katalog für ihre zugewiesenen Gruppen installieren
- Liste installierter Apps, Aktivieren, Entfernen (mit Backup)
- Gespeicherten GitHub-Token jederzeit wieder entfernbar („Token entfernen“)
- Gruppenfreigaben und systemweite Standard-Apps
- Nutzer können freigegebene Apps persönlich in ihre Store-Auswahl aufnehmen
  oder daraus entfernen. Das ändert nicht den globalen Nextcloud-App-Status.

## Voraussetzungen

- PHP-Erweiterung `zip`
- `custom_apps` muss für den Webserver-Benutzer beschreibbar sein
- Für private Repos: GitHub-PAT mit `repo`-Scope (fine-grained: Contents: read)
- Das generierte Installationsskript nutzt öffentliche GitHub-Downloads
  (codeload) – für private Repos müsste es um einen Token ergänzt werden

## Installation

```bash
cd /var/www/cloud/custom_apps
cp -r <repo-checkout>/austit_store ./austit_store
cd /var/www/cloud
sudo -u www-data php occ app:enable austit_store
```

Danach `/apps/austit_store` als Nextcloud-Admin öffnen.

## Aufbau eines App-Repos

Ein Repo kann die App im Wurzelverzeichnis oder in einem Unterordner liegen
haben (z. B. `esign/` im Austit_Esign-Repo) – beides wird erkannt.

## Sicherheit

- Admin-Konfiguration und Entfernen/Deaktivieren bleiben Admins vorbehalten
- Gruppenleitungen dürfen nur freigegebene Repositories und explizit
  zugewiesene Gruppen verwenden; App-Gruppenfreigaben werden serverseitig
  geprüft und bestehende Aktivierungsgruppen außerhalb ihrer Zuständigkeit
  nicht verändert
- GitHub-Token AES-256-GCM-verschlüsselt (Schlüssel im App-Data-Verzeichnis)
- App-ID-Validierung (`[a-z0-9_]+`) gegen Pfad-Manipulation
- Vor Update/Entfernung automatisches Zip-Backup

## Apps hochladen: So muss ein App-Repo für den Store aufgebaut sein

Der Store installiert Apps direkt aus euren GitHub-Repositories (Default-
Branch). Damit eine App im Store erscheint und sauber installiert wird,
muss das Repo wie folgt aufgebaut sein:

### 1. Aufbau des Repos

Die Nextcloud-App kann **im Wurzelverzeichnis** oder **in einem Unterordner**
liegen — der Store findet sie in beiden Fällen (Suchtiefe bis 3 Ebenen):

```
Beispiel-Repos:

Repo mit App im Wurzelverzeichnis      Repo mit App im Unterordner
├── appinfo/                           ├── README.md
│   ├── info.xml                       └── esign/
│   └── routes.php                         ├── appinfo/
├── lib/                                  │   └── info.xml
├── templates/  ...                       ├── lib/
                                          └── templates/  ...
```

Entscheidend ist ein Ordner mit `appinfo/info.xml`.
(Ein Repo kann auch mehrere Apps enthalten — `austit_store`,
`austit_tickets` und `esign` liegen z. B. gemeinsam in Austit_Esign.)

### 2. appinfo/info.xml

Minimaler Inhalt:

```xml
<?xml version="1.0"?>
<info>
    <id>esign</id>
    <name>ESign – Unterschriften &amp; Lastschriften</name>
    <version>1.0.0</version>
    <licence>agpl</licence>
    <namespace>Esign</namespace>
    <dependencies>
        <nextcloud min-version="28" max-version="31"/>
    </dependencies>
</info>
```

Wichtig:

- `<id>` nur Kleinbuchstaben, Zahlen und Unterstriche (`[a-z0-9_]+`) — die
  ID bestimmt den Ordnernamen in `custom_apps/`
- `<version>` bei jedem Release erhöhen — der „Version prüfen“-Button im
  Store vergleicht installierte und Repo-Version
- Der **Ordnername der App** sollte der ID entsprechen (bei Installation
  wird der gefundene App-Ordner nach `custom_apps/<id>` kopiert)

### 3. Hochladen / Veröffentlichen

1. App-Ordner in das Repo committen und pushen (Default-Branch, z. B. `main`)
2. Ggf. migrieren: PHP-Migrations in `lib/Migration/` — der Admin führt
   danach `occ migrations:execute <appid> <version>` aus
3. Im Store unter `/apps/austit_store` **„Aktualisieren“** klicken — das
   neue Repo erscheint in „Verfügbare Apps“
4. **„Version prüfen“** zeigt App-ID und Version aus dem Repo, bevor
   installiert wird
5. **„Installieren / Aktualisieren“** lädt den Zipball, sichert die alte
   Version als Zip im App-Data-Ordner und kopiert die neue nach
   `custom_apps/`

### 4. Tags (Filter im Store)

Zwei Wege, einem Repo Tags zu geben:

- **GitHub-Topics** am Repo setzen (z. B. `schule`, `unternehmen`) — werden
  automatisch übernommen
- **Eigene Tag-Map** in der Store-Konfiguration (JSON):

```json
{"Austit_Esign": ["unternehmen", "privat"], "MySite-main": ["webseite"]}
```

### 5. Private Repos

Standardmäßig sieht der Store nur öffentliche Repos. Für private Repos in
der Store-Konfiguration einen GitHub-PAT hinterlegen (fine-grained:
*Contents: read*). Der Token wird AES-256-GCM-verschlüsselt gespeichert —
über „Token entfernen“ kann er jederzeit gelöscht werden.

### 6. Installation auf Kundenservern

Häkchen bei den gewünschten Repos setzen → „Installationsskript für
Auswahl erzeugen“ → `austit-install.sh` herunterladen und auf dem
Ziel-Server ausführen (`bash austit-install.sh /var/www/cloud`).
Das Skript nutzt öffentliche GitHub-Downloads; für private Repos müsste ein
Token ergänzt werden.

## Apps für Nutzer freigeben

Admins installieren und aktivieren Apps über den Store. Normale Nutzer können
den Store öffnen und bereits installierte Apps in ihre persönliche Auswahl
aufnehmen oder daraus entfernen. Nextcloud aktiviert Apps technisch
instanzweit oder für Gruppen, nicht pro einzelnem Nutzer. Die persönliche
Auswahl ändert deshalb nur die Anzeige im Store, nicht den Zugriff auf oder
die Aktivierung der jeweiligen Nextcloud-App.

1. Als Admin den Store öffnen → Abschnitt „Quelle, Tags & Nutzer-Freigabe".
2. Unter „Für Nutzer freigegebene Apps" App-IDs mit erlaubten Gruppen
   konfigurieren:

   ```json
   {"austit_talk": [], "esign": ["schueler", "lehrkraefte"]}
   ```

   - Leere Liste `[]` = **alle Nutzer** dürfen die App auswählen.
   - Gruppen-Liste = nur Mitglieder dieser Nextcloud-Gruppen.
3. Optional systemweite Standard-Apps als JSON-Liste angeben:

   ```json
   ["calendar", "files", "austit_talk"]
   ```

   Standard-Apps sind für alle Nutzer vorausgewählt und können nicht aus der
   persönlichen Store-Auswahl entfernt werden.

4. Optional Repositories und Gruppenleitungen zur Installationsdelegation
   konfigurieren:

   ```json
   ["Austitdev/Austit_Esign"]
   ```

   ```json
   {"lehrkraft1": ["klasse-7a"], "teamlead1": ["team-marketing"]}
   ```

   Gruppenleitungen sehen nur freigegebene Repositories und dürfen Apps nur
   für ihre zugewiesenen Gruppen installieren. Die App muss zusätzlich in
   `user_apps` explizit für diese Gruppen freigegeben sein; eine leere Liste
   bedeutet „alle Nutzer“ und bleibt deshalb Admin-Installationen vorbehalten.
   Globale Apps sowie Apps mit Aktivierungsgruppen außerhalb ihrer
   Zuständigkeit können Gruppenleitungen nicht aktualisieren.

5. Speichern — freigegebene, installierte Apps erscheinen in den Store-Ansichten
   der betreffenden Nutzer. Die persönliche Auswahl ändert nicht den globalen
   Nextcloud-App-Status.
