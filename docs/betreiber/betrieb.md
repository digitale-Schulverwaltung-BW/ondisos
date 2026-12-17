# Betrieb: Updates, Sicherung, HTTPS, Überwachung

Dieses Dokument gilt für ein laufendes Backend. Die Befehle gehen vom Docker-Stack aus ([installation.md](installation.md)) und stehen im Projektverzeichnis
(`export COMPOSE_FILE=docker-compose.yml:docker-compose.prod.yml` spart die `-f`-Optionen). Notfälle: [notfall.md](notfall.md).

## Updates

### Docker

```bash
# 1. Sichern (siehe unten), vor allem die Datenbank
# 2. Neuen Stand holen und Container neu bauen (--pull holt ein aktuelles PHP-Basis-Image)
git pull origin main                       # oder: git fetch --tags && git checkout <version>
docker compose build --pull backend
docker compose up -d backend
# 3. Prüfen: die Migration läuft beim Start mit (siehe Datenbank-Migrationen)
docker compose logs backend | grep "Migration complete"
curl http://localhost:9080/api/health.php
```

**Composer-Pakete:** Compose bindet `backend/` aus dem Projektverzeichnis in den Container ein; es gilt also das `vendor/` des Projektverzeichnisses, nicht das des Images.
Ab 3.2.0a installiert der Container deshalb beim Start die Pakete neu, sobald sich `backend/composer.lock` seit der letzten Installation geändert hat (im Log: `📦 Installing Composer dependencies`).
Dafür braucht er beim ersten Start nach einem solchen Update Zugang zum Internet (Packagist, GitHub). Ohne Internet steht im Log `⚠️ composer install FAILED`, und das Backend läuft mit den alten Paketen weiter:
Funktionen mit neuen Paketen scheitern dann mit `Class "…" not found` (siehe [Weitere Fehlerbilder](#weitere-fehlerbilder)). Vor 3.2.0a wurden neue Pakete nach einem `git pull` gar nicht installiert.

Das Backend zuerst, danach die Frontends ([Betriebsmodell](betriebsmodell.md#betrieb-im-alltag)). Hinweise zu einzelnen Versionen: [MIGRATION-3.2.4.md](MIGRATION-3.2.4.md), [MIGRATION-3.2.md](MIGRATION-3.2.md), [MIGRATION-3.1.md](MIGRATION-3.1.md), [Upgrade auf 3.1.2](../entwicklung/releases/RELEASE-NOTES-3.1.2.md#upgrade-von-311).
Ändert sich das Compose-File, genügt `docker compose up -d` (nicht `restart`).

**PHP-Sicherheitsupdates:** Das Image baut auf `php:8.2-apache` auf. Ohne `--pull` verwendet `docker compose up -d --build` die lokal zwischengespeicherte Fassung dieses Images weiter,
also auch eine verwundbare PHP-Version. Bei einer Sicherheitswarnung zu PHP genügt deshalb ohne `git pull`:
`docker compose build --pull backend` und `docker compose up -d backend`. Danach zeigt `docker compose exec -T backend php -v` die Version, die im Container läuft.

**Zurückrollen:** `git checkout <vorherige-version>` und `docker compose up -d --build backend`. Die Migrationen sind **nur vorwärts**: Hat die neue Version das Schema verändert,
muss zum alten Code auch der Datenbank-Stand von vor dem Update zurückgespielt werden. Deshalb: vor jedem Update sichern. Welche Migrationen angewendet sind,
zeigt die Tabelle `schema_migrations` ([Datenbank-Migrationen](#datenbank-migrationen)).

### Ohne Docker

```bash
cd /var/www/ondisos && git pull origin main
cd backend && composer install --no-dev --optimize-autoloader
php migrate.php                     # wendet ausstehende Migrationen an
sudo systemctl reload apache2       # bzw. php8.2-fpm: leert OPcache
```

PHP selbst kommt hier aus der Paketverwaltung der Distribution (`apt upgrade`, danach Apache bzw. PHP-FPM neu starten), beim WordPress-Plugin vom Hoster.
Debian und Ubuntu übernehmen Sicherheitskorrekturen oft ohne neue Versionsnummer, deshalb im Changelog des Pakets nach der CVE-Nummer suchen.

Frontend (Standalone): `git pull`, sonst nichts. Das WordPress-Plugin aktualisiert man über die neue ZIP ([Plugin-Anleitung](../../wordpress-plugin/INSTALL.md#aktualisieren)) bzw. bei Git-Installationen per `git pull` ([INSTALL-AUS-GIT.md](../../wordpress-plugin/INSTALL-AUS-GIT.md#aktualisieren)).

### Datenbank-Migrationen

Ab 3.2.4 bringt das Backend das Datenbankschema beim Start selbst auf den Stand des Codes. Neue Versionen liefern Schemaänderungen als nummerierte Dateien
in `backend/migrations/` mit; angewendete stehen in der Tabelle `schema_migrations`. Beim Containerstart führt `migrate.php` die noch fehlenden aus,
eine nach der anderen. Im Log steht je Datei `Applying migration 001_….sql`, zum Schluss `Migration complete`; ist nichts zu tun, `Schema is up to date`.

**Erster Start nach dem Update auf 3.2.4:** Die Datenbank hat noch keine `schema_migrations`. Das Backend bringt sie mit den bisherigen Schritten auf den Stand
von 3.2.3 (`Existing database without schema_migrations: upgrading to the baseline`), prüft, ob alle Tabellen und Spalten da sind, und trägt diesen Stand
als `000 baseline 3.2.3` ein. Das gilt auch für ältere Installationen ab 2.x; die übrigen Schritte eines solchen Updates (Einstellungen, Frontends)
stehen in den MIGRATION-Dokumenten der übersprungenen Versionen.

**Fehlgeschlagene Migration:** Der Container startet nicht und startet immer wieder neu (`restart: unless-stopped`). `docker compose logs backend` zeigt
`Migration failed: Migration <Datei> failed: <Meldung von MySQL>`. Die Datenbank ist dann teilweise migriert: MySQL kann Schemaänderungen nicht zurücknehmen,
die Datei ist aber so geschrieben, dass sie beim nächsten Start von vorn laufen kann. Beheben Sie die Ursache (meist zu wenig Platz, fehlende Rechte des
Datenbank-Benutzers) und starten Sie neu: `docker compose up -d backend`. Lässt sich die Ursache nicht beheben, spielen Sie die Sicherung von vor dem Update
zurück und kehren zur vorherigen Version zurück.

**`Existing database is not at the baseline … missing: …`:** Die Datenbank wurde als bestehende Installation erkannt, aber ihr fehlen Tabellen oder Spalten,
die das Backend nicht selbst ergänzen kann (etwa nach einer unvollständigen Rücksicherung). Eingetragen wird nichts. Vergleichen Sie die genannten Teile
mit `database/schema.sql` und ergänzen Sie sie, oder spielen Sie die Sicherung zurück; danach neu starten.

**Abschalten:** Mit `AUTO_MIGRATE=false` in der Root-`.env` (danach `docker compose up -d backend`) läuft beim Start keine Migration; im Log steht
`AUTO_MIGRATE=false: database migration skipped`. Dann nach jedem Update selbst ausführen: `docker compose exec backend php migrate.php`.
Ohne Docker gibt es keinen automatischen Lauf; dort gehört `php migrate.php` zu jedem Update (siehe oben).

## Sicherung und Wiederherstellung

**Was gesichert werden muss**

| Was | Wo | Hinweis |
|---|---|---|
| **Datenbank** | Container `mysql` | enthält Anmeldungen, Schulen, Admin-Zugänge (Hashes), Formulare, Entwürfe und Verlauf |
| **Uploads** | Volume `backend-uploads` (`uploads/tenant-<id>/…`) | Anhänge der Anmeldungen, Logos, angehängte PDFs |
| **`.env`-Dateien** | Projektverzeichnis | enthalten die Secrets, in ein **separates, verschlüsseltes** Backup. Darin steht auch `TWO_FACTOR_KEY`: **ohne ihn sind die Authenticator-Einträge in einem Datenbank-Backup unbrauchbar** (Admins müssten zurückgesetzt werden, [zwei-faktor.md](zwei-faktor.md#wiederherstellung)) |

**Sichern (Docker)**

```bash
set -a; . ./.env; set +a                                    # DB_USER, DB_PASS, DB_NAME aus der Root-.env

docker compose exec -T mysql mysqldump -u "$DB_USER" -p"$DB_PASS" --no-tablespaces --single-transaction "$DB_NAME" \
  > backup/db-$(date +%Y%m%d).sql

docker compose cp backend:/var/www/html/uploads backup/uploads-$(date +%Y%m%d)
```

Ohne `--no-tablespaces` meldet `mysqldump` den Fehler „you need the PROCESS privilege"; der Dump ist trotzdem brauchbar, die Meldung stört aber Skripte.

**Wiederherstellen (Docker)**

```bash
# Datenbank (in eine leere oder bestehende Datenbank einspielen)
docker compose exec -T mysql mysql -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" < backup/db-20261006.sql

# Uploads zurückkopieren; danach Besitzer korrigieren, sonst kann der Webserver dort nicht schreiben
docker compose cp backup/uploads-20261006/. backend:/var/www/html/uploads
docker compose exec -u root backend chown -R www-data:www-data /var/www/html/uploads
```

Ein Dump enthält alle Tabellen und lässt sich so auch auf einem neuen Server einspielen: Stack starten (legt das Schema an und migriert), Dump einspielen, Uploads zurückkopieren.
**Machen Sie regelmäßig einen Probe-Restore**, z. B. in eine Testdatenbank: `CREATE DATABASE restoretest;` und den Dump dort einspielen.

**Täglich per Cron** (Beispiel `/etc/cron.daily/ondisos-backup`, ausführbar machen):

```bash
#!/bin/bash
set -euo pipefail
cd /opt/ondisos                                  # ← Projektverzeichnis
export COMPOSE_FILE=docker-compose.yml:docker-compose.prod.yml
set -a; . ./.env; set +a
mkdir -p /var/backups/ondisos
docker compose exec -T mysql mysqldump -u "$DB_USER" -p"$DB_PASS" --no-tablespaces --single-transaction "$DB_NAME" \
  > "/var/backups/ondisos/db-$(date +%Y%m%d).sql"
find /var/backups/ondisos -name 'db-*.sql' -mtime +30 -delete        # Aufbewahrung 30 Tage
```

Uploads gehören in dieselbe Routine, z. B. mit `docker compose cp` oder per `rsync` aus dem Volume-Verzeichnis. **Bewahren Sie Sicherungen nicht länger auf, als die Löschfristen erlauben:**
Gelöschte und abgelaufene Anmeldungen sind in alten Dumps noch enthalten.

**Ohne Docker:** `mysqldump -u "$DB_USER" -p"$DB_PASS" --no-tablespaces "$DB_NAME" > db.sql`, `tar czf uploads.tar.gz backend/uploads`; Zugangsdaten stehen in `backend/.env`.

## HTTPS

Zwischen Frontend und Backend ist **HTTPS Pflicht**: Die API-Signaturen (Format 2, ab 3.1.2) tragen Zeitstempel und Einmal-Kennung, der Inhalt selbst läuft aber im Klartext, solange kein TLS davor steht; das alte Format 1 (Modus `compat`) schützt nicht vor Wiederholung. Die Admin-Oberfläche überträgt Passwörter und Einmal-Codes.

**Docker-Stack: TLS am Reverse-Proxy.** Der Container spricht HTTP (Port 9080 für die Oberfläche, Port 9081 nur für die API); davor steht Nginx, Caddy oder Traefik. Das ist **Pflicht**, sobald das Backend aus einem Netz erreichbar ist, dem Sie nicht vollständig vertrauen ([Begründung und Checkliste](betriebsmodell.md#reverse-proxy-pflicht-sobald-das-backend-nicht-nur-intern-erreichbar-ist)). Läuft der Proxy auf demselben Server, genügt die Vorgabe des Produktions-Overlays: Der Backend-Port ist nur auf `127.0.0.1` veröffentlicht (`BACKEND_BIND`, ab 3.2.0). Beispiel Nginx:

```nginx
server {
    listen 443 ssl http2;
    server_name backend.example.org;
    ssl_certificate     /etc/letsencrypt/live/backend.example.org/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/backend.example.org/privkey.pem;

    client_max_body_size 10M;                    # mindestens UPLOAD_MAX_SIZE, siehe unten

    location / {
        proxy_pass http://127.0.0.1:9080;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
server { listen 80; server_name backend.example.org; return 301 https://$host$request_uri; }
```

Zertifikat: `sudo certbot --nginx -d backend.example.org`. Stehen Frontends außerhalb des Netzes, reicht der Proxy nur die [benötigten Pfade](betriebsmodell.md#netzwerk-was-muss-erreichbar-sein) durch.

Danach in der **Root-`.env`** setzen und `docker compose up -d backend` ausführen:

```bash
SESSION_SECURE=true     # Sitzungs-Cookies nur über HTTPS
FORCE_HTTPS=true        # leitet HTTP um (beachtet X-Forwarded-Proto)
```

`FORCE_HTTPS=true` leitet **alle** Anfragen um, auch API-Aufrufe. Ein Frontend, das das Backend noch über `http://` anspricht, bekommt dann 301 statt Antworten:
erst `BACKEND_API_URL` auf `https://` umstellen.

**HSTS** erst aktivieren, wenn HTTPS durchgängig funktioniert; es lässt sich kaum zurücknehmen:
`add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;` (Nginx).

**Ohne Docker (Apache):** `cp backend/public/.htaccess.example backend/public/.htaccess` und die auskommentierten Zeilen für den HTTPS-Redirect und die Security-Header
(HSTS, X-Frame-Options, CSP) aktivieren; alternativ `FORCE_HTTPS=true` in `backend/.env`. Das Frontend ebenso (`frontend/public/.htaccess.example`).
Die Vorschau im Formular-Editor braucht `X-Frame-Options: SAMEORIGIN` (nicht `DENY`); das mitgelieferte Docker-Image setzt es.

## Reverse-Proxy: Client-IP und Rate-Limit

Steht ein Reverse-Proxy vor dem Backend (siehe [HTTPS](#https)), sieht das Backend als Absender jeder Anfrage die Adresse des Proxys. Ohne Gegenmaßnahme teilen sich dann **alle Schulen ein gemeinsames Rate-Limit**
(`RATE_LIMIT_MAX` je `RATE_LIMIT_WINDOW`, auch Formular-API, Downloads und Formular-Editor), und das Audit-Log zeigt überall dieselbe IP.

Tragen Sie die Adresse(n) des Proxys in `TRUSTED_PROXIES` ein (Root-`.env` bei Docker, sonst `backend/.env`; kommagetrennte IPs oder CIDR-Bereiche, IPv4 und IPv6):

```bash
TRUSTED_PROXIES=127.0.0.1,172.16.0.0/12     # Beispiel: Proxy auf dem Host und im Docker-Netz
```

Danach `docker compose up -d backend`. Regeln:

- **Leer (Standard):** `X-Forwarded-For` wird ignoriert; maßgeblich ist die Adresse der Verbindung.
- **Nur wenn die Verbindung von einem vertrauenswürdigen Proxy kommt**, wertet das Backend `X-Forwarded-For` aus, von rechts nach links: der erste Eintrag, der selbst kein vertrauenswürdiger Proxy ist, gilt als Client. Mehrere Proxys hintereinander tragen Sie alle ein.
- Ist der Header ungültig, gilt die Adresse des Proxys.
- Tragen Sie **nur Ihre eigenen Proxys** ein, nie `0.0.0.0/0`: Sonst kann jeder seine Adresse fälschen und das Rate-Limit umgehen.
- Der Proxy muss `X-Forwarded-For` setzen und dabei den vorhandenen Wert **anhängen** (Nginx: `proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;`, wie im Beispiel oben).

Dasselbe gilt für das **Frontend**: Steht dort ein Proxy davor (Docker: Root-`.env`, sonst `frontend/.env` bzw. Umgebung des Webservers; im WordPress-Plugin das Feld *Vertrauenswürdige Proxys* unter *Einstellungen → Ondisos*, das Vorrang vor der Umgebung hat), ermittelt es die Client-IP nach derselben Regel. Es braucht sie nur für das Rate-Limit: Ans Backend geht nicht die IP, sondern eine pseudonyme Kennung (HMAC der IP mit dem Secret der Schule); gespeichert wird sie mit der Anmeldung nicht. Tragen Sie dieselbe Einstellung `TRUSTED_PROXIES` ein; ohne sie teilen sich alle Besucher hinter dem Proxy einen Zähler.

Prüfen: Ein Eintrag im Audit-Log (`backend/logs/audit.log`) zeigt im Feld `ip` die Adresse des Clients statt der des Proxys.

## Upload-Limits

Damit Uploads durchgehen, müssen **vier Grenzen** zusammenpassen; die kleinste gilt:

| Ebene | Einstellung | Empfohlen |
|---|---|---|
| Anwendung (Backend und Frontend) | `UPLOAD_MAX_SIZE` (Bytes) | `10485760` (10 MB) |
| PHP (Backend und Frontend) | `upload_max_filesize`, `post_max_size` | 10 MB, 12 MB (größer als die Dateigröße) |
| Webserver / Reverse-Proxy | Nginx `client_max_body_size`, Apache `LimitRequestBody` | 10–20 MB |
| Erlaubte Typen | `UPLOAD_ALLOWED_TYPES` (Backend **und** Frontend) | nur, was nötig ist |

**Im Docker-Backend** stehen die PHP-Werte fest in `backend/docker/php/php.ini` (10 MB / 12 MB). Zum Ändern eine eigene Datei einbinden, die nach der `php.ini` geladen wird:

```bash
printf 'upload_max_filesize = 20M\npost_max_size = 22M\n' > custom-uploads.ini
```

```yaml
# custom-uploads.yml
services:
  backend:
    volumes:
      - ./custom-uploads.ini:/usr/local/etc/php/conf.d/zz-uploads.ini:ro
```

Diese Datei beim Start als weitere Compose-Datei angeben (`COMPOSE_FILE=docker-compose.yml:docker-compose.prod.yml:custom-uploads.yml`).

Anschließend `docker compose up -d backend` und mit `docker compose exec backend php -i | grep -E 'upload_max_filesize|post_max_size'` prüfen.
Das **Frontend** hat eigene PHP- und Webserver-Limits: Besucher laden zuerst dort hoch, erst danach reicht das Frontend die Datei ans Backend weiter.

**Weitere Grenzen je Anmeldung und Besucher (ab 3.1.2):** `UPLOAD_MAX_FILES_PER_ANMELDUNG` (Standard 20) und `UPLOAD_MAX_BYTES_PER_ANMELDUNG` (Standard 50 MB) begrenzen alle Dateien einer Anmeldung; `UPLOAD_RATE_LIMIT_MAX` je `UPLOAD_RATE_LIMIT_WINDOW` (60 je 60 Sekunden) begrenzen die Upload-Anfragen je Besucher. Gezählt wird je Besucher (`X-Ondisos-Client`) statt je Frontend-Server, damit eine Schule nicht alle anderen ausbremst.

**PDF-Bestätigungen (ab 3.2.0):** Jeder Aufruf eines Download-Links erzeugt das PDF neu. Das Backend begrenzt das vor dem Erzeugen: `PDF_RATE_LIMIT_ENTRY_MAX` (10 je 10 Minuten und Anmeldung),
`PDF_RATE_LIMIT_CLIENT_MAX` (30 je 10 Minuten und Besucher) und `PDF_RATE_LIMIT_TENANT_MAX` (60 je Minute und Schule), alle in der `backend/.env`. Darüber hinaus sehen Besucher
„Zu viele Downloads in kurzer Zeit“ (HTTP 429). Die Werte nur erhöhen, wenn eine Schule zu Stoßzeiten mehr Bestätigungen je Minute braucht.

**Symptome:** `HTTP 413 Request Entity Too Large` → Webserver-Limit; Fehler im Formular ohne 413 oder „exceeds the upload_max_filesize" → PHP-Limit; „Dateityp nicht erlaubt" → Typ bzw. echter Inhalt passt nicht zu `UPLOAD_ALLOWED_TYPES`.

## Zugang zur Verwaltungsoberfläche absichern

Ab 3.1.2 gibt es drei Schalter in der `.env`, die zusammen den Zugang schützen:

| Schutz | Einstellung | Beschreibung |
|---|---|---|
| **Netz-Allowlist** | `PLATFORM_ADMIN_ALLOWED_NETWORKS` (Platform-Admins, und ohne Login jede Anfrage); Liste je Schule unter *Tenants* | nur Anmeldungen und Sitzungen aus erlaubten Netzen; leer = keine Einschränkung ([Betriebsmodell](betriebsmodell.md#verwaltungsoberfläche-verwaltungs-dmz-oder-login)) |
| **Zwei-Faktor-Anmeldung** | `TWO_FACTOR_REQUIRED`, `TWO_FACTOR_GRACE_LOGINS`, `TWO_FACTOR_KEY` | Authenticator-App; Pflicht für Platform-Admins im Mehrschul-Betrieb ([zwei-faktor.md](zwei-faktor.md)) |
| **Drosselung** | fest eingebaut | 5 Fehlversuche je IP und Benutzername, 20 je IP innerhalb von 15 Minuten, danach Sperre bis zum Ablauf; ebenso für falsche Codes |

Die Netz-Allowlist ist nur so gut wie die erkannte Client-IP: Hinter einem Reverse-Proxy muss `TRUSTED_PROXIES` stimmen ([Reverse-Proxy](#reverse-proxy-client-ip-und-rate-limit)).
Sie gilt nicht für `/api/*` (durch Signatur geschützt) und den PDF-Download per Token.

**Weitere Einstellungen in der `.env`** (Vorlage `backend/.env.example`):

- `CSP_MODE=enforce` (Standard): Die Content-Security-Policy erlaubt Skripte nur von der eigenen Herkunft oder mit Nonce. Meldet der Browser nach einem Eigenbau (eigene Skripte, Proxy-Filter) Verstöße in der Konsole, hilft zum Diagnostizieren `report-only` (nur melden); `off` schaltet sie ab. Ein Reverse-Proxy darf den Header nicht überschreiben. Das Standalone-Frontend hat eine eigene Einstellung `CSP_MODE` in `frontend/.env`.
- `API_SIGNATURE_MODE=strict|compat` und `API_SIGNATURE_MAX_SKEW` (Sekunden, Standard 300): Seit 3.2.0 ist `strict` Standard (nur Signaturformat 2); `compat` nimmt das alte Format noch an und ist nur eine Übergangslösung für Frontends, die noch nicht aktualisiert sind. Bei Docker steht die Zeile `API_SIGNATURE_MODE=compat` in `backend/.env` (Zeilen, die der Entrypoint nicht verwaltet, bleiben beim Neuschreiben erhalten), danach `docker compose up -d backend`. Siehe Checkliste unten.
- `HELP_BASE_URL`: Basis-URL einer eigenen Kopie der Dokumentation für den „?“-Button (leer = GitHub in der installierten Version; `{version}` wird ersetzt).

## Überwachung und Protokolle

| Was | Wo |
|---|---|
| Container-Status | `docker compose ps` (Backend: *healthy*) |
| Gesundheitsprüfung | `curl https://backend.example.org/api/health.php` → `{"status":"ok",…}` |
| Backend-Ausgabe, Migration | `docker compose logs -f backend` |
| PHP-Fehler | `docker compose exec backend tail -f /var/www/html/logs/php_errors.log` |
| **Audit-Log** (Anmeldungen, Statuswechsel, Uploads, Löschungen, fremde IDs, Sicherheitsereignisse, siehe unten) | `docker compose exec backend tail -f /var/www/html/logs/audit.log` (JSON-Zeilen mit Schule) |
| ClamAV | `docker compose logs -f clamav` |

**Sicherheitsereignisse im Audit-Log** (Auszug; Feld `event`): `login_failed`, `login_blocked` (Drosselung), `login_network_denied` und `admin_network_denied` (Netz-Allowlist), `two_factor_failed`, `two_factor_success`, `recovery_code_used`, `two_factor_enabled`, `two_factor_removed`, `two_factor_reset`,
`recovery_codes_regenerated`, `admin_networks_changed`, `api_legacy_signature` (Frontend sendet noch das alte Signaturformat), `idor_attempt`. Auffällig oft `two_factor_failed` oder `login_network_denied` aus fremden Adressen lohnt einen Blick ([notfall.md](notfall.md#4-verdacht-auf-kompromittierung)).

**Zugriffe auf Anmeldedaten im Audit-Log** (Feld `event`; mit Benutzer, Adresse und Schule, ohne Inhalte): `record_viewed` (Detailansicht geöffnet), `file_downloaded` (hochgeladene Datei angesehen oder heruntergeladen), `pdf_downloaded` (PDF aus der Verwaltung),
`export` (Excel-Export: Anzahl, bei einer Auswahl auch die IDs), `hard_delete` (endgültig gelöscht aus dem Papierkorb), `expunge` (endgültig gelöscht durch die Aufbewahrungsfrist, `kind: auto`). Ohne Login (`AUTH_ENABLED=false`) fehlt der Benutzer; es bleibt die Adresse.
**Plattform-Verwaltung** (`tenants.php`): `tenant_created`, `tenant_updated`, `tenant_deleted`, `api_secret_regenerated`, `tenant_admin_created`, `tenant_admin_activated`, `tenant_admin_deactivated`, `tenant_admin_password_reset` (jeweils mit `target_tenant_id`, nie mit Passwort oder Schlüssel).
Weil jede geöffnete Detailansicht eine Zeile schreibt, wächst das Log schneller als vor 3.2.0; `AUDIT_LOG_RETENTION_DAYS` begrenzt es.

`logs/` und `cache/` liegen in eigenen Docker-Volumes. Docker-Logs begrenzen Sie in `/etc/docker/daemon.json` (`{"log-driver":"json-file","log-opts":{"max-size":"10m","max-file":"3"}}`, danach Docker neu starten).
Eine Überwachung (z. B. Uptime-Check auf `/api/health.php`) ist sinnvoll; sie gehört zum Betreiber, nicht zum Projekt.

**Automatisches Aufräumen:** Archivierte Anmeldungen werden nach `AUTO_EXPUNGE_DAYS` (Standard 90) **samt Uploads endgültig gelöscht**. Der Lauf passiert „bei Gelegenheit" (alle 6 Stunden, ausgelöst durch Seitenaufrufe);
Der Lauf gilt immer für die Schule, in der gerade jemand angemeldet ist (jede Schule hat ihren eigenen 6-Stunden-Takt); es gibt keinen schulübergreifenden Lauf. Status und nächster Lauf stehen im Dashboard. Dieselbe Frist gilt für alle Schulen; stimmen Sie sie mit den Schulen ab, bevor Sie sie ändern.

## Docker aufräumen

```bash
docker image prune            # ungenutzte Images
docker compose down           # Container stoppen und entfernen; Volumes (Daten!) bleiben erhalten
```

**Vorsicht:** `docker compose down -v` und `docker system prune --volumes` löschen auch die Volumes, also Datenbank und Uploads.

## Weitere Fehlerbilder

| Beobachtung | Ursache und Abhilfe |
|---|---|
| `Unknown column 'tenant_id'` oder eine andere fehlende Spalte/Tabelle | Die Migration ist nicht gelaufen: `php backend/migrate.php` (Docker: läuft bei jedem Start, außer mit `AUTO_MIGRATE=false`; `docker compose logs backend` prüfen, [Datenbank-Migrationen](#datenbank-migrationen)) |
| `Class not found` (z. B. `Class "BaconQrCode\Writer" not found`) | Abhängigkeiten fehlen. Docker: `docker compose logs backend \| grep -i composer` zeigt, ob die Installation beim Start gescheitert ist (kein Internet); von Hand `docker compose exec backend composer install --no-dev --no-interaction --optimize-autoloader`, danach `docker compose restart backend` (leert OPcache). Ohne Docker: `composer install --no-dev --optimize-autoloader` im `backend/` und Apache bzw. PHP-FPM neu laden |
| Auto-Expunge läuft nicht | `AUTO_EXPUNGE_DAYS` muss größer 0 sein, `cache/` beschreibbar (dort liegt je Schule `last_expunge_<Tenant-ID>.txt`); das Dashboard zeigt Status und nächsten Lauf |
| Excel-Export zeigt die Spalte „Formular“ | Der Export war nicht auf ein Formular gefiltert (`?form=bs`); beim Export eines einzelnen Formulars entfällt die Spalte |
| Datumsfelder im Export falsch | Der Export wandelt Werte der Form `YYYY-MM-DD` in `dd.mm.yyyy` um; das Feld muss ISO-Format enthalten |
| Browser meldet CORS-Fehler | Betrifft nur Browser-Aufrufe direkt am Backend (normalerweise ruft das Frontend serverseitig auf): `origin` der Schule unter *Tenants* bzw. `ALLOWED_ORIGINS` prüfen |
| Anmeldung mit Fehler 500 (Seite: „Ein Fehler ist aufgetreten“) | `docker compose exec backend tail logs/php_errors.log`. Häufig: `logs/` nicht beschreibbar (nach CLI-Aufrufen als `root` bis 3.1.1; ab 3.1.2 legt das Backend das Audit-Log für den Webserver an). Abhilfe: `docker compose exec -u root backend chown -R www-data:www-data /var/www/html/logs`, dann `docker compose up -d backend` |
| Anmeldung wird abgelehnt („Benutzername oder Passwort falsch“), Zugangsdaten stimmen | Möglich: Netz-Allowlist (Audit `login_network_denied`, [notfall.md](notfall.md#aussperrung-durch-die-netz-einschränkung)) oder Sperre durch zu viele Fehlversuche (Audit `login_blocked`, Meldung „Zu viele fehlgeschlagene Anmeldeversuche“; sie läuft nach 15 Minuten ab) |
| Code der Authenticator-App wird nicht akzeptiert | Uhrzeit des Handys prüfen (automatisch einstellen), den **nächsten** Code abwarten (ein Code gilt nur einmal); sonst Recovery-Code ([zwei-faktor.md](zwei-faktor.md#wiederherstellung)) |
| Anmeldung: „TWO_FACTOR_KEY fehlt“ oder „Zwei-Faktor-Prüfung nicht verfügbar“ | Schlüssel in der Root-`.env` eintragen bzw. `php migrate.php` ausführen; Notausstieg `TWO_FACTOR_REQUIRED=off` ([zwei-faktor.md](zwei-faktor.md)) |
| Frontend meldet 401 nach dem Update, im PHP-Fehlerlog des Backends steht `timestamp_skew` | Uhren von Frontend- und Backend-Server weichen mehr als 5 Minuten ab (NTP), siehe Checkliste |
| Besucher meldet beim Absenden „Ihre Anmeldung wurde nicht übertragen“ mit „Technische Angabe für die Schule: HTTP 403, <Zeitpunkt>“ (bis 3.2.2: „Server-Fehler (HTTP 403)“), in keinem Log von WordPress, Frontend oder Backend ein 403 | Der Hinweis erscheint, wenn die Antwort kein JSON ist, also nicht von Ondisos stammt; der Zeitpunkt darin hilft beim Suchen im Log: meist die Sperrseite einer Web Application Firewall im Reverse-Proxy. Im Log der WAF nach `admin-ajax.php` (Plugin) bzw. `save.php` suchen, die ModSecurity-Zeilen nennen Regel-ID und Treffer (Sophos Firewall: `/log/reverseproxy.log`). Bis 3.2.0 lösten Unterschriften die Regeln 941130 und 941170 aus; ab 3.2.1 gehen sie als Datei. Bei anderen Treffern die Regel für diesen Pfad ausnehmen statt die WAF abzuschalten. Steht die Anfrage im Access-Log des WordPress-Servers mit `403`, sperrte eine Sicherheits-Erweiterung wie Wordfence (*Live Traffic*); bekannte Fehlalarme und Abhilfe: [Plugin-Anleitung](../../wordpress-plugin/INSTALL.md#firewalls-und-sicherheits-erweiterungen). Ondisos’ eigene Ablehnungen (abgelaufenes Sicherheitstoken, Nonce) erscheinen als Text, z. B. „Sicherheitsvalidierung fehlgeschlagen“ |
| Anmeldung „erfolgreich“, aber nichts im Backend | Das Formular ist mit `db: false` konfiguriert und sendet nur E-Mail; unter *Formulare → Bearbeiten* „Anmeldungen im Backend speichern“ einschalten |

## Checkliste für den Produktivbetrieb

- [ ] **Secrets:** `DB_PASS`, `MYSQL_ROOT_PASSWORD`, `PDF_TOKEN_SECRET`, `API_SECRET_KEY` selbst erzeugt (`openssl rand -hex 32`), kein Standardwert
- [ ] **Admin-Zugang:** `ADMIN_PASSWORD_HASH` in einfachen Anführungszeichen, Länge 60 geprüft; starkes Passwort. Ohne Login (`AUTH_ENABLED=false`) nur in der **Verwaltungs-DMZ**: Port 9080 erreichen allein Sekretariat und Schulleitung, die Sperre für Schüler-, Lehrernetz und Frontend-Server ist geprüft ([Betriebsmodell](betriebsmodell.md#verwaltungsoberfläche-verwaltungs-dmz-oder-login))
- [ ] **Zwei-Faktor:** `TWO_FACTOR_KEY` gesetzt und mit den `.env`-Dateien gesichert; Platform-Admins haben den Authenticator eingerichtet und Recovery-Codes aufbewahrt ([zwei-faktor.md](zwei-faktor.md)); `TWO_FACTOR_REQUIRED` bewusst gewählt
- [ ] **Netz-Allowlist** (wo sinnvoll): `PLATFORM_ADMIN_ALLOWED_NETWORKS` und Netze je Schule gesetzt, bei Reverse-Proxy `TRUSTED_PROXIES` geprüft, von außerhalb getestet
- [ ] **Migration** gelaufen (`Migration complete` im Log), Formulare eingespielt, Testanmeldung durchgespielt (Eintrag, PDF-Download, Upload)
- [ ] **HTTPS** für Backend und Frontend; `SESSION_SECURE=true`; HSTS erst nach erfolgreichem Test
- [ ] **Netz:** MySQL und ClamAV nicht veröffentlicht (`docker compose ps`: nur 9080 und 9081 des Backends); Port 9080 (Oberfläche) nur für Sekretariat und Schulleitung, der Frontend-Server bzw. **Reverse-Proxy** nur auf Port 9081 (API); `BACKEND_BIND` und `BACKEND_API_BIND` auf der Vorgabe `127.0.0.1`, außer Proxy, Frontend oder Sekretariat greifen von einem anderen Rechner zu (dann `0.0.0.0` bzw. die Netzwerkkarte plus Firewall); `curl -I http://<backend>:9081/login.php` ergibt `403`
- [ ] **Sicherung:** täglicher Dump, Uploads, `.env`-Dateien separat verschlüsselt; Probe-Restore durchgeführt
- [ ] **Updates:** Verfahren und Zuständigkeit festgelegt; Docker-Logs begrenzt
- [ ] **Upload-Limits** auf allen vier Ebenen abgestimmt
- [ ] **Berechtigungen:** `.env`-Dateien `chmod 600`, nicht im Repository; ohne Docker `uploads`, `cache`, `logs` für den Webserver beschreibbar
- [ ] **Frontend-Cache** (`frontend/cache`, WordPress: `wp-content/uploads`) beschreibbar
- [ ] **Uhrzeit:** Frontend- und Backend-Server mit NTP synchronisiert (die API verlangt höchstens 5 Minuten Abweichung, sonst `timestamp_skew` im Fehlerlog)
- [ ] **API-Signatur:** `API_SIGNATURE_MODE=strict` (Standard seit 3.2.0); `compat` nur, solange das Audit-Log noch `api_legacy_signature` zeigt, weil ein Frontend oder Plugin nicht aktualisiert ist ([Hintergrund](../entwicklung/sicherheit.md#signierte-api-signaturformat-2-312))
- [ ] **Firewall:** nur 80/443 (und SSH) von außen

Gegenproben für die Sicherheits-Header: `curl -I https://backend.example.org/login.php` und `curl -I http://backend.example.org/` (erwartet 301 auf `https://`).
