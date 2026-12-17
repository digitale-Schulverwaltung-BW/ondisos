# Backend installieren (Docker)

Diese Anleitung richtet das **Backend** in Produktion ein: Verwaltungsoberfläche, API, Datenbank und optional Virenscan, als Docker-Stack.
Das Frontend (Formulare für Besucher) läuft getrennt; wie beide zusammenspielen, beschreibt das [Betriebsmodell](betriebsmodell.md).
Ohne Docker: [installation-ohne-docker.md](installation-ohne-docker.md).

> **Von 2.x, 3.0 oder 3.1?** Nicht diese Anleitung, sondern [MIGRATION-3.0.md](MIGRATION-3.0.md) bzw. [MIGRATION-3.1.md](MIGRATION-3.1.md); von 3.1: [MIGRATION-3.2.md](MIGRATION-3.2.md); von 3.2.x auf 3.2.4: [MIGRATION-3.2.4.md](MIGRATION-3.2.4.md).

## Voraussetzungen

| | |
|---|---|
| **Server** | Linux (Ubuntu 22.04 LTS oder Debian 11+ empfohlen), mindestens 2 GB RAM (empfohlen 4 GB), 20 GB freier Speicher |
| **Docker** | Docker Engine 20.10+ mit **Compose-Plugin ≥ 2.24** (`docker compose version`) |
| **Netz** | Port 9080 (Verwaltungsoberfläche und API) für Sekretariat und Schulleitung, Port 9081 (nur API) für das Frontend bzw. den vorgeschalteten Reverse-Proxy (Einstellungen `BACKEND_PORT`/`BACKEND_BIND` und `BACKEND_API_PORT`/`BACKEND_API_BIND`: im Produktions-Overlay standardmäßig nur `127.0.0.1`, für andere Server `0.0.0.0` plus Firewall; [Zwei Ports](betriebsmodell.md#zwei-ports-api-und-verwaltungsoberfläche)); MySQL wird **nicht** nach außen veröffentlicht |
| **Trennung** | Backend und Frontend nicht auf derselben Maschine betreiben: Die Docker-Volumes sind auf dem Host lesbar, bei einem Einbruch wären die Daten offen |

Docker installieren (Ubuntu/Debian, Skript vorher ansehen; Alternativen: [Docker-Dokumentation](https://docs.docker.com/engine/install/)):

```bash
curl -fsSL https://get.docker.com -o get-docker.sh && sudo sh get-docker.sh
sudo usermod -aG docker $USER              # optional: Docker ohne sudo; danach neu anmelden
docker compose version                     # Compose-Plugin ≥ 2.24 (sonst: sudo apt-get install docker-compose-plugin)
```

## 1. Code holen

```bash
git clone https://github.com/digitale-Schulverwaltung-BW/ondisos.git
cd ondisos
```

Für ein Update später siehe [betrieb.md](betrieb.md#updates).

## 2. Konfigurieren

Die **Root-`.env`** ist die einzige Stelle für Zugangsdaten und Secrets:

```bash
cp .env.example .env
sed -i.bak "s/^PDF_TOKEN_SECRET=.*/PDF_TOKEN_SECRET=$(openssl rand -hex 32)/" .env
sed -i.bak "s/^API_SECRET_KEY=.*/API_SECRET_KEY=$(openssl rand -hex 32)/"   .env
echo "TWO_FACTOR_KEY=$(openssl rand -hex 32)" >> .env        # verschlüsselt die Authenticator-Secrets (Zwei-Faktor-Anmeldung)
nano .env       # DB_PASS und MYSQL_ROOT_PASSWORD setzen
```

| Schlüssel | Bedeutung |
|---|---|
| `DB_PASS`, `MYSQL_ROOT_PASSWORD` | Passwörter der Datenbank. **Vor dem ersten Start setzen** (siehe [Fehlersuche](#datenbank-zugriff-verweigert)) |
| `PDF_TOKEN_SECRET` | signiert die PDF-Download-Links, mindestens 32 Zeichen |
| `API_SECRET_KEY` | wird beim Migrieren das Secret der ersten Schule (Tenant 1); das Frontend signiert damit seine Anfragen |
| `ADMIN_USERNAME`, `ADMIN_PASSWORD_HASH` | Zugang des Plattform-Admins (Schritt 4) |
| `TWO_FACTOR_KEY` | Schlüssel (64 Hex-Zeichen) für die Zwei-Faktor-Anmeldung; **sichern und nicht mehr ändern**. Im Mehrschul-Betrieb ist sie für Platform-Admins Pflicht, siehe [zwei-faktor.md](zwei-faktor.md) |
| `MULTI_TENANT_ENABLED` | `true` für mehrere Schulen, siehe [MULTI-TENANT.md](MULTI-TENANT.md) |

`DB_USER` und `DB_NAME` müssen Sie nicht ändern; Docker Compose übernimmt sie automatisch für die Datenbank (`MYSQL_USER` usw.).
**Die `.env` gehört nicht ins Repository** (sie steht in der `.gitignore`).

**Wichtig:** Bekannte Platzhalter (`CHANGE_ME_IN_PRODUCTION`, `dev-api-key-replace-in-production`, für `PDF_TOKEN_SECRET` die Vorgabe aus `.env.example`) werden im Produktionsbetrieb nicht akzeptiert.
Mit einem solchen `PDF_TOKEN_SECRET` bietet das Backend keine PDF-Bestätigung an; der Start meldet `❌ PDF_TOKEN_SECRET is empty or a default from the repository`.
Mit einem solchen `API_SECRET_KEY` bricht die Migration ab, und der Container startet in einer Schleife neu; im Log steht
`Error: API_SECRET_KEY is a known default/placeholder`.

Weitere Einstellungen (Rate-Limits, Virenscan, Logo) kommen in die optionale `backend/.env`, siehe [backend/.env im Docker-Betrieb](#backendenv-im-docker-betrieb).

## 3. Starten

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d
docker compose logs -f backend          # Strg+C beendet die Anzeige
```

Das Produktions-Overlay (`docker-compose.prod.yml`) setzt `APP_ENV=production`, `AUTH_ENABLED=true`, Ressourcen-Limits, einen Healthcheck und startet
bei jedem Neustart des Servers automatisch (`restart: unless-stopped`). Beim Start läuft die Datenbank-Migration ([Datenbank-Migrationen](betrieb.md#datenbank-migrationen)); im Log erscheint **`Migration complete`**.
Ein Frontend-Container wird in Produktion nicht gestartet.

**Erreichbarkeit:** Die Ports 9080 (Oberfläche und API) und 9081 (nur API) sind im Produktions-Overlay nur auf dem Server selbst (`127.0.0.1`) veröffentlicht. Das passt, wenn ein Reverse-Proxy mit TLS auf demselben Server davor steht.
Sollen andere Rechner die Ports direkt erreichen, setzen Sie in der Root-`.env` `BACKEND_BIND=0.0.0.0` für die Oberfläche (Geräte von Sekretariat und Schulleitung) bzw. `BACKEND_API_BIND=0.0.0.0`
für die API (Frontend-Server, Proxy auf einem anderen Server), jeweils auch die Adresse einer Netzwerkkarte möglich, danach `docker compose up -d backend`. Begrenzen Sie beide Ports per Firewall auf genau diese Geräte
([Verwaltungs-DMZ](betriebsmodell.md#verwaltungsoberfläche-verwaltungs-dmz-oder-login), [Reverse-Proxy](betriebsmodell.md#reverse-proxy-pflicht-sobald-das-backend-nicht-nur-intern-erreichbar-ist)).

Alle weiteren `docker compose`-Befehle dieser Anleitung beziehen sich auf diesen Stack. Praktisch: einmal `export COMPOSE_FILE=docker-compose.yml:docker-compose.prod.yml`
setzen, dann genügt `docker compose …` ohne die `-f`-Optionen.

## 4. Admin-Zugang einrichten

Mit `AUTH_ENABLED=true` (Standard in Produktion) ist ohne Zugang keine Anmeldung möglich. Ohne Login (`AUTH_ENABLED=false`) hat jeder, der die Seite erreicht, alle Rechte; das ist nur vertretbar, wenn allein Sekretariat und Schulleitung die Oberfläche erreichen ([Verwaltungs-DMZ](betriebsmodell.md#verwaltungsoberfläche-verwaltungs-dmz-oder-login)).

```bash
docker compose exec backend php scripts/generate-password-hash.php "Ihr-Passwort"
```

Die Ausgabe enthält den Hash und die fertige Zeile `ADMIN_PASSWORD_HASH='…'`. Tragen Sie sie mit dem Benutzernamen in die **Root-`.env`** ein,
**mit den einfachen Anführungszeichen** (sonst deutet Docker Compose das `$` als Variable und beschädigt den Hash):

```bash
ADMIN_USERNAME=admin
ADMIN_PASSWORD_HASH='$2y$…'
```

Container neu erstellen, damit die Werte ankommen (ein `restart` übernimmt geänderte Compose-Variablen **nicht**), und prüfen:

```bash
docker compose up -d backend
docker compose exec backend printenv ADMIN_PASSWORD_HASH | tr -d '\n' | wc -c     # erwartet: 60
```

**Anmeldung nur über HTTPS:** Das Produktions-Overlay setzt `SESSION_SECURE=true`; der Browser schickt das Sitzungs-Cookie dann nur über HTTPS (oder an `http://localhost`).
Rufen Sie die Oberfläche vor dem Einrichten des Reverse-Proxys über `http://<server>:9080` auf, landet jede Anmeldung wieder auf der Login-Seite. Für diesen ersten Test vom Rechner des Sekretariats aus
tragen Sie `SESSION_SECURE=false` in die Root-`.env` ein (danach `docker compose up -d backend`) und entfernen die Zeile wieder, sobald HTTPS steht ([betrieb.md](betrieb.md#https)).

Weitere Zugänge für einzelne Schulen legen Sie später im Backend an ([MULTI-TENANT.md](MULTI-TENANT.md)).

**Zwei-Faktor-Anmeldung:** Im Mehrschul-Betrieb (`MULTI_TENANT_ENABLED=true`) richtet der Platform-Admin sie nach der Anmeldung ein (die ersten 10 Anmeldungen sind noch ohne möglich, danach führt ein Assistent durch die Einrichtung). Dafür muss `TWO_FACTOR_KEY` in Schritt 2 gesetzt sein. Ablauf und Wiederherstellung: [zwei-faktor.md](zwei-faktor.md).

## 5. Prüfen

```bash
curl http://localhost:9080/api/health.php
# {"status":"ok","timestamp":…}

curl -i -X POST "http://localhost:9080/api/submit.php?tenant=default" -d '{}'
# HTTP/1.1 401 – {"error":"Unauthorized"}: unsignierte Anfragen werden abgewiesen

curl -s -o /dev/null -w '%{http_code} %{redirect_url}\n' http://localhost:9080/index.php
# 302 …/login.php: ohne Anmeldung kommt man nicht ins Backend

docker compose ps          # backend: healthy
```

## 6. Erstes Formular anlegen

Formulare entstehen im Backend, eine Konfigurationsdatei brauchen Sie dafür nicht:

1. Die Anmeldeseite öffnen: über den Reverse-Proxy (`https://<backend>/login.php`) bzw. mit `BACKEND_BIND=0.0.0.0` direkt `http://<server>:9080/login.php`, und mit dem Zugang aus Schritt 4 anmelden (im Mehrschul-Betrieb zuerst die Schule wählen).
2. **Formulare** → *Neues Formular anlegen*: Schlüssel eingeben (z. B. `anmeldung`), *Anlegen*. Es öffnen sich die Einstellungen: mindestens *Benachrichtigung an* setzen, *Speichern*.
3. In der Liste *Survey bearbeiten*: Der leere Editor bietet **Vorlagen** (einfaches Formular, Rückmeldung, Veranstaltung, Schüleranmeldung mit den Feldnamen für ASV-BW) und Beispiele echter Anmeldungen. Eine wählen, anpassen (mindestens den Link zur Datenschutzerklärung), *Prüfen*, *Veröffentlichen*.

Danach liefert die API die Konfiguration aus:

```bash
curl "http://localhost:9080/api/form-config.php?form=anmeldung&tenant=default"
# {"success":true,"config":{…}}
```

Farben und Schrift ändern Sie unter **Formulare** → *Design*; ohne eigenes Design nutzt das Formular das des Frontends. Weitere Formulare legen die Schulen selbst an
([Redaktion](../redaktion/SURVEYJS.md)), neue Schulen können auch mit den Formularen einer anderen Schule starten ([MULTI-TENANT.md](MULTI-TENANT.md)).

### Vorhandene `forms-config.php` übernehmen

Nur wer von einer älteren Installation kommt (Formulare in `frontend/config/forms-config.php` und `frontend/surveys/`), spielt sie einmal in die Datenbank ein:

```bash
docker compose exec -T backend php seed-forms.php - < frontend/config/forms-config.php
docker compose cp frontend/surveys backend:/tmp/surveys
docker compose exec backend php import-surveys.php /tmp/surveys        # Option --dry-run prüft nur
```

Der Container sieht das Verzeichnis `frontend/` nicht, deshalb kommt die Konfiguration über STDIN (`-T` ist nötig) und das Verzeichnis als Kopie. Beide Skripte fügen nur hinzu
und **überschreiben nie** Vorhandenes; sie sind wiederholbar. Danach steht unter *Formulare* in der Spalte *Survey* „Backend“ statt „Nicht veröffentlicht“, und `forms-config.php`
lässt sich löschen. Ablauf beim Umstieg von 2.x: [MIGRATION-3.0.md](MIGRATION-3.0.md).

## Weiter

Ab hier geht es mit dem [Betriebsmodell](betriebsmodell.md) weiter: HTTPS einrichten, die API für das Frontend erreichbar machen, die erste Schule anbinden.

> **Nicht ohne Reverse-Proxy veröffentlichen.** Die Ports 9080 und 9081 sprechen unverschlüsseltes HTTP, 9080 liefert auch die Verwaltungsoberfläche aus. Erreichen nur Sekretariat und Schulleitung Port 9080 und nur der Frontend-Server Port 9081 (**Verwaltungs-DMZ**),
> genügt das für den ersten Test; ohne Login (`AUTH_ENABLED=false`) ist nur diese Aufstellung zulässig, siehe [Verwaltungsoberfläche: Verwaltungs-DMZ oder Login](betriebsmodell.md#verwaltungsoberfläche-verwaltungs-dmz-oder-login). Muss die API dagegen von außen erreichbar sein (zum Beispiel für die Frontends externer Schulen), gehört ein Reverse-Proxy vor Port 9081, der TLS beendet,
> und das Backend sonst unerreichbar macht (Vorgaben `BACKEND_BIND=127.0.0.1` und `BACKEND_API_BIND=127.0.0.1` beibehalten). Anleitung: [Betriebsmodell](betriebsmodell.md#reverse-proxy-pflicht-sobald-das-backend-nicht-nur-intern-erreichbar-ist) und [HTTPS in betrieb.md](betrieb.md#https).

## Virenscan (optional)

Hochgeladene Dateien lassen sich vor dem Speichern mit ClamAV prüfen. Der Scan läuft lokal im Docker-Stack; Dateien verlassen Ihr Netz nicht.
Der Dienst ist standardmäßig aus.

1. In die Root-`.env`: `VIRUS_SCAN_ENABLED=true`
2. Stack mit dem Profil `clamav` starten:

   ```bash
   docker compose --profile clamav up -d
   docker compose logs -f clamav       # beim ersten Start lädt ClamAV ca. 300 MB Signaturen (60–90 s)
   ```

3. Antwortet ClamAV nicht, lehnt das Backend in Produktion (`APP_ENV=production`) Uploads ab, bis der Dienst wieder läuft. Wer stattdessen ungeprüfte Uploads zulassen will
   (Warnung im Log), setzt in `backend/.env` ausdrücklich `VIRUS_SCAN_STRICT=false`. Außerhalb der Produktion ist `false` der Standard.
   `CLAMAV_HOST` (Standard `clamav`) und `CLAMAV_PORT` (3310) gelten für den mitgelieferten Dienst.

**Funktionsprobe** (EICAR ist eine harmlose Standard-Testdatei, die jedes Antivirenprogramm als „Virus" meldet):

```bash
printf '%s' 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*' > /tmp/eicar.txt
docker cp /tmp/eicar.txt "$(docker compose ps -q backend)":/tmp/eicar.txt
docker compose exec backend php -r 'require "vendor/autoload.php"; print_r(App\Services\VirusScanService::fromEnv()->scanFile("/tmp/eicar.txt"));'
# erwartet: [virus] => Eicar-Test-Signature
```

Signatur-Updates laufen automatisch alle 2 Stunden. Auf ARM-Servern (arm64) gibt es kein ClamAV-Image; dort Emulation (`platform: linux/amd64`) oder einen ClamAV-Dienst auf anderer Hardware verwenden.

## backend/.env im Docker-Betrieb

Das Backend liest im Container die Datei `backend/.env`, und sie **gewinnt** gegen die Container-Umgebung. Der Entrypoint erzeugt sie bei **jedem Start** aus der Umgebung neu
(Marker `# GENERATED-BY-ENTRYPOINT` in Zeile 1). Daraus folgt:

- Änderungen der Root-`.env` wirken nach `docker compose up -d backend` (nicht nach `restart`).
- **Eigene Zusatz-Einstellungen** (PDF-Logo-Pfade, Rate-Limits, `VIRUS_SCAN_STRICT`, …) hängen Sie an diese Datei an: Schlüssel, die der Entrypoint nicht selbst verwaltet,
  bleiben beim Neuschreiben erhalten. Die verwalteten Schlüssel (Datenbank, Secrets, `ADMIN_*`, `AUTH_ENABLED`, …) kommen immer aus der Umgebung.
- Wer die Datei komplett selbst pflegen will, löscht die Marker-Zeile oder legt `backend/.env` aus `backend/.env.example` an. Sie wird dann nie angefasst, hat aber Vorrang vor der Root-`.env`;
  alle Werte, auch Datenbank und Admin, pflegen Sie dann dort.
- Dateien aus 2.x (ohne Marker) werden beim ersten Start gesichert (`backend/.env.bak`) und neu erzeugt; eigene Zeilen bleiben erhalten.

## Fehlersuche

### Datenbank-Zugriff verweigert

```
Error: Cannot connect to database — Access denied for user 'anmeldung'@'172.24.0.3' (using password: YES)
```

**Ursache:** Das MySQL-Daten-Volume behält die Zugangsdaten, mit denen es **angelegt** wurde. `DB_USER`, `DB_PASS`, `MYSQL_ROOT_PASSWORD` und `DB_NAME` gelten nur beim **ersten Start**.
Wer sie später ändert (oder den Stack einmal mit den Beispielwerten gestartet hat), hat ein Volume mit alten und eine `.env` mit neuen Passwörtern. (`Unknown database 'anmeldung'` hat dieselbe Ursache bei geändertem `DB_NAME`.)

**Lösungen, in dieser Reihenfolge:**

1. **Alte Werte wiederherstellen** (auch in `.env.bak`, das `sed -i.bak` oben angelegt hat), dann `docker compose up -d`. Kein Datenverlust.
2. **Passwort in MySQL nachziehen** (verlangt das *alte* Root-Passwort, Daten bleiben erhalten):

   ```bash
   docker compose exec mysql mysql -uroot -p            # altes Root-Passwort eingeben
   mysql> ALTER USER 'anmeldung'@'%' IDENTIFIED BY '<neues DB_PASS>';
   mysql> ALTER USER 'root'@'%' IDENTIFIED BY '<neues MYSQL_ROOT_PASSWORD>';
   mysql> ALTER USER 'root'@'localhost' IDENTIFIED BY '<neues MYSQL_ROOT_PASSWORD>';
   ```

   Passwörter mit `#` (nach Leerzeichen), `$` oder Anführungszeichen in der Root-`.env` in einfache Anführungszeichen setzen.
3. **Von vorn beginnen: löscht alle Daten dieser Datenbank** (Anmeldungen, Schulen, Formulare). Nur das MySQL-Volume entfernen, **nicht** `down -v`:

   ```bash
   docker compose stop backend mysql && docker compose rm -f mysql
   docker volume ls | grep mysql-data           # Namen ablesen, z. B. ondisos_mysql-data
   docker volume rm <name>
   docker compose up -d
   ```

   Danach Formulare (Schritt 5) und Admin-Zugang (Schritt 4) wie bei einer Neuinstallation einrichten.

### Login abgelehnt, obwohl das Passwort stimmt

**Zuerst nachsehen:** `docker compose logs backend | grep -i -B1 -A2 "ADMIN_PASSWORD_HASH\|Login is required"` zeigt beim Start, ob der Hash fehlt oder beschädigt ist, und `docker compose exec backend printenv ADMIN_PASSWORD_HASH | tr -d '\n' | wc -c` muss 60 ergeben. Meldet Docker Compose bei jedem Aufruf Zeilen wie `The "…" variable is not set. Defaulting to a blank string`, steht der Hash ohne einfache Anführungszeichen in der `.env`. Fehlt er ganz (z. B. nach einer frisch aus `.env.example` kopierten `.env`), ist der Platform-Admin-Login nicht möglich; im PHP-Fehlerlog steht dann `Platform admin login attempted, but …`.

Fast immer ist der Hash beschädigt: In der Root-`.env` zerlegt Docker Compose jedes `$…` eines **nicht** in einfache Anführungszeichen gesetzten Hashes (aus 60 Zeichen werden etwa 35).
Sonderzeichen im *Passwort* sind unkritisch. Länge wie in Schritt 4 prüfen; bei einem Wert ≠ 60 den Hash in einfache Anführungszeichen setzen und `docker compose up -d backend` wiederholen.
Das Backend meldet den Fall beim Start (`⚠️ ADMIN_PASSWORD_HASH looks damaged`, `docker compose logs backend`).

### Anmeldung endet mit „Ein Fehler ist aufgetreten“ (500)

Ursache bis 3.1.1: Ein Skript, das Sie mit `docker compose exec backend php …` (also als `root`) gestartet haben, legte `logs/audit.log` für `root` an, und der Webserver konnte nicht mehr schreiben. Ab 3.1.2 passiert das nicht mehr. Bei einer älteren Installation:
`docker compose exec -u root backend chown -R www-data:www-data /var/www/html/logs`. Jeder Neustart des Containers korrigiert die Besitzer ebenfalls. Die PHP-Meldung steht in `logs/php_errors.log` ([betrieb.md](betrieb.md#überwachung-und-protokolle)).

### Container startet immer wieder neu

`docker compose logs backend` zeigt die Ursache. Häufig: `API_SECRET_KEY` ist ein Standardwert (siehe Schritt 2) oder die Datenbank-Zugangsdaten passen nicht (siehe oben).

### Port 9080 oder 9081 ist belegt

`Bind for 0.0.0.0:9080 failed: port is already allocated`: Prozess ermitteln (`lsof -i :9080`) oder in der Root-`.env` einen anderen Host-Port festlegen, z. B. `BACKEND_PORT=9090`
(für den API-Port 9081: `BACKEND_API_PORT=9181`), danach `docker compose up -d backend`.
