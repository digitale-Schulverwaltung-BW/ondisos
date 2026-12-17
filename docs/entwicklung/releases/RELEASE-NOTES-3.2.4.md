# Ondisos 3.2.4 — eigener API-Port, Datenbank-Migrationen mit Versionsstand

Das Backend bekommt einen **eigenen Port nur für die API** (Standard 9081): Frontend-Server und WordPress brauchen die Verwaltungsoberfläche damit nicht mehr zu erreichen.
Die Datenbank migriert das Backend ab jetzt **mit Versionsstand** und beim ersten Start einmal mit einem Umbau der Tabelle `anmeldungen`. Dazu zwei Korrekturen beim Datenschutz.
**Bestehende Installationen laufen nach dem Update ohne Konfigurationsänderung weiter.** Ausführliche Update-Anleitung: [MIGRATION-3.2.4.md](../../betreiber/MIGRATION-3.2.4.md),
Kurzfassung [unten](#update-von-323). Alle Änderungen im Einzelnen: [Changelog](../changelog.md#324).

Der Datei-Fallback für Surveys (`frontend/surveys/`) bleibt in 3.2.4 erhalten; er entfällt wie angekündigt mit 3.3 ([Release Notes 3.2.2](RELEASE-NOTES-3.2.2.md#ankündigung-der-datei-fallback-entfällt-mit-33)).

## Neu

**Eigener Port für die API** ([Betriebsmodell](../../betreiber/betriebsmodell.md#zwei-ports-api-und-verwaltungsoberfläche))
- Der Backend-Container beantwortet auf Port 9081 (Root-`.env`: `BACKEND_API_PORT`, Bindung `BACKEND_API_BIND`, wie `BACKEND_BIND` standardmäßig `127.0.0.1`) nur die Pfade, die Frontends und Plugin brauchen:
  `/api/…` und `/pdf/download.php`. Oberfläche, Login und `assets/` antworten dort mit `403`.
- Port 9080 liefert die API weiter. Umstellen lohnt sich trotzdem: Erst wenn der Frontend-Server nur noch Port 9081 erreicht, ist die Verwaltungsoberfläche von ihm aus nicht mehr ansprechbar.
- Das Betriebsmodell empfiehlt dazu eine **Verwaltungs-DMZ**: Das Backend steht in einem eigenen Segment, die Oberfläche erreichen nur Sekretariat und Schulleitung
  ([Die Verwaltungs-DMZ](../../betreiber/betriebsmodell.md#die-verwaltungs-dmz)).

**Datenbank-Migrationen mit Versionsstand** ([Datenbank-Migrationen](../../betreiber/betrieb.md#datenbank-migrationen))
- Das Backend merkt sich in der neuen Tabelle `schema_migrations`, welche Schemaänderungen angewendet sind, und führt beim Start nur noch fehlende aus.
- Schlägt eine Migration fehl, startet der Container nicht; das Log nennt die Datei. Mit `AUTO_MIGRATE=false` in der Root-`.env` lässt sich der Lauf beim Start abschalten
  (dann nach jedem Update `docker compose exec backend php migrate.php`).
- Erste Migration `001`: In der Tabelle `anmeldungen` bleibt genau ein Fremdschlüssel auf die Schulen (Tenants), ohne Kaskade. Eine Schule mit Anmeldungen lässt sich damit
  auch in der Datenbank nicht löschen, wie es die Oberfläche schon vorgibt. Die meisten Installationen hatten bisher zwei solche Schlüssel.

## Datenschutz

- Das PHP-Fehlerlog des Backends enthält keine Bewerberdaten mehr: keine E-Mail-Adresse beim Absenden, keinen Dateinamen beim Hochladen, von der Anschrift nur noch die PLZ.
  Das Fehlerlog unterliegt keinen Löschfristen.
- Frontend und WordPress-Plugin schicken IP-Adresse und User-Agent der Besucher nicht mehr ans Backend. Das Backend hat beides nie gespeichert.

## Update von 3.2.3

Reihenfolge: **Backend zuerst**, danach Frontends und Plugin. Vorher sichern, vor allem die Datenbank ([betrieb.md](../../betreiber/betrieb.md#sicherung-und-wiederherstellung)).

1. **Port 9081 frei?** (Docker) `ss -ltn | grep ':9081 '` ohne Ausgabe: frei. Sonst in der Root-`.env` einen anderen Port festlegen (`BACKEND_API_PORT=…`).
2. **Backend:** Das Image **muss neu gebaut werden** (zweiter Port und neuer Start-Ablauf stecken im Image):

   ```bash
   git fetch --tags && git checkout v3.2.4
   docker compose build --pull backend
   docker compose up -d backend
   ```

   Ohne Docker: Dateien aktualisieren, `composer install --no-dev --optimize-autoloader`, `php migrate.php`, Apache bzw. PHP-FPM neu laden.
3. **Log prüfen:** `docker compose logs backend`. Beim ersten Start steht dort einmalig
   `Existing database without schema_migrations: upgrading to the baseline (baseline 3.2.3)`, dann `Applying migration 001_anmeldungen_single_tenant_fk.sql`
   und zum Schluss `Migration complete`. Bei vielen Anmeldungen dauert der erste Start etwas länger: MySQL baut die Tabelle `anmeldungen` dabei einmal um.
   Bricht der Start mit `Migration failed` ab, hilft [Datenbank-Migrationen](../../betreiber/betrieb.md#datenbank-migrationen).
4. **API-Port prüfen** auf dem Backend-Server: `curl http://127.0.0.1:9081/api/health.php` liefert `{"status":"ok",…}`,
   `curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:9081/login.php` liefert `403`.
5. **WordPress-Plugin:** über *Plugins* bzw. *Dashboard → Aktualisierungen* oder mit dem Plugin-ZIP 3.2.4. **Standalone-Frontend:** `git checkout v3.2.4` (bzw. `git pull`).
6. **Optional, empfohlen:** Frontends auf den API-Port umstellen (`BACKEND_API_URL=http://<backend>:9081/api`, Firewall auf Port 9081), erst danach Port 9080 für den Frontend-Server sperren.
   Schritt für Schritt: [MIGRATION-3.2.4.md](../../betreiber/MIGRATION-3.2.4.md#frontends-auf-den-api-port-umstellen).

Rückfall: `git checkout v3.2.3` und Image neu bauen, im WordPress das Plugin-ZIP 3.2.3. Die Datenbank muss nicht zurückgespielt werden; 3.2.3 beachtet `schema_migrations` nicht
und findet den verbliebenen Fremdschlüssel unter seinem Namen vor. Frontends, die schon auf Port 9081 zeigen, vorher wieder auf Port 9080 stellen.
