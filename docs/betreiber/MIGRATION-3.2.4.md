# Update 3.2.x → 3.2.4

> Kurzfassung für Admins: [Release Notes 3.2.4](../entwicklung/releases/RELEASE-NOTES-3.2.4.md); alle Änderungen im Einzelnen stehen im [Changelog](../entwicklung/changelog.md#324).

3.2.4 bringt einen **eigenen Port nur für die API** (Standard 9081). Auf ihm liefert das Backend ausschließlich die Pfade, die Frontends und WordPress-Plugin brauchen;
Verwaltungsoberfläche, Login und `assets/` antworten dort mit `403`. Das Betriebsmodell empfiehlt dazu eine **Verwaltungs-DMZ**: Das Backend steht in einem eigenen Segment,
Sekretariat und Schulleitung erreichen die Oberfläche (Port 9080), der Frontend-Server nur den API-Port ([Betriebsmodell](betriebsmodell.md#die-verwaltungs-dmz)).
Außerdem migriert das Backend die Datenbank ab jetzt mit Versionsstand ([unten](#datenbank-migrationen-mit-versionsstand)).

**Bestehende Installationen laufen nach dem Update unverändert weiter.** Port 9080 liefert die API wie bisher, Frontends und Plugin-Einstellungen müssen Sie nicht anfassen.
Den Sicherheitsgewinn haben Sie erst, wenn Sie die Frontends auf den API-Port umstellen ([unten](#frontends-auf-den-api-port-umstellen)). Die Reihenfolge bleibt: **Backend zuerst**.

## Vor dem Update

1. **Sichern**, vor allem die Datenbank ([betrieb.md](betrieb.md#sicherung-und-wiederherstellung)).

2. **Docker: Ist Port 9081 auf dem Server frei?** `docker-compose.prod.yml` veröffentlicht ab 3.2.4 zusätzlich den API-Port, wie Port 9080 standardmäßig nur auf `127.0.0.1`.
   Belegt bereits ein anderer Dienst den Port, bricht `docker compose up` ab mit `Bind for 127.0.0.1:9081 failed: port is already allocated`. Prüfen:

   ```bash
   ss -ltn | grep ':9081 '
   ```

   Keine Ausgabe: der Port ist frei. Sonst legen Sie in der Root-`.env` einen anderen fest, z. B. `BACKEND_API_PORT=9181`, und verwenden diesen Port überall, wo hier 9081 steht.

## Backend

### Docker

Das Update wie gewohnt einspielen ([betrieb.md](betrieb.md#docker)). Wichtig ist der **Neubau des Images**: Die Apache-Konfiguration mit dem zweiten Port wird beim Bauen
ins Image kopiert, ein `git pull` mit anschließendem `docker compose up -d` oder `restart` genügt nicht.

```bash
docker compose build --pull backend
docker compose up -d backend
```

Prüfen auf dem Backend-Server:

```bash
docker compose ps backend                                   # zeigt 127.0.0.1:9081->8080/tcp
curl http://127.0.0.1:9081/api/health.php                   # {"status":"ok",…}
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:9081/login.php   # 403
```

Antwortet Port 9081 mit `curl: (52) Empty reply from server`, ist der Port veröffentlicht, das Image aber noch das alte: neu bauen wie oben. Port 9080 arbeitet in diesem Fall normal weiter.

### Datenbank: Migrationen mit Versionsstand

Ab 3.2.4 merkt sich das Backend in der Tabelle `schema_migrations`, welche Schemaänderungen angewendet sind, und wendet beim Start nur noch fehlende an
([Datenbank-Migrationen](betrieb.md#datenbank-migrationen)). Beim ersten Start nach dem Update erscheint im Log einmalig:

```text
Existing database without schema_migrations: upgrading to the baseline (baseline 3.2.3)
…
Recorded baseline 000
Applying migration 001_anmeldungen_single_tenant_fk.sql
Applied 1 migration(s): 001_anmeldungen_single_tenant_fk.sql
…
Migration complete.
```

Danach steht in `schema_migrations` die Zeile `000 baseline 3.2.3`. Endet der Start stattdessen mit `Migration failed: Existing database is not at the baseline`,
fehlen der Datenbank die genannten Tabellen oder Spalten; Abhilfe unter [Datenbank-Migrationen](betrieb.md#datenbank-migrationen).
Migration `001` räumt die Fremdschlüssel von `anmeldungen` auf: Übrig bleibt einer ohne Kaskade. Ein Tenant mit Anmeldungen ließ sich schon bisher weder
in der Oberfläche noch in der Datenbank löschen; das bleibt so, jetzt mit einer einzigen, eindeutig benannten Regel. Bei vielen Anmeldungen dauert der
Schritt etwas länger, weil MySQL die Tabelle dabei umbaut.
Neu ist der Schalter `AUTO_MIGRATE` (Root-`.env`, Standard `true`); lassen Sie ihn weg, ändert sich am Start nichts.

### Ohne Docker

Hier ändert sich nichts, solange Sie keinen zweiten VirtualHost anlegen. Das Update läuft wie bisher ([betrieb.md](betrieb.md#ohne-docker)); den API-Port richten Sie bei Bedarf
nach [Installation ohne Docker](installation-ohne-docker.md#5-webserver) ein.

## Frontend und WordPress-Plugin

Keine Pflichtänderung. Frontends und Plugin, die das Backend über Port 9080 (oder einen Reverse-Proxy davor) ansprechen, laufen weiter.

## Frontends auf den API-Port umstellen

Freiwillig, aber der eigentliche Zweck des Releases. Danach erreicht der Frontend-Server die Verwaltungsoberfläche nicht mehr, auch nicht im Betrieb ohne Login.

1. **Port freigeben**, wenn Frontend oder Proxy auf einem **anderen** Server laufen: in der Root-`.env`

   ```bash
   BACKEND_API_BIND=0.0.0.0    # oder die Adresse der Netzwerkkarte zur DMZ-Seite
   ```

   und `docker compose up -d backend`. Läuft ein Reverse-Proxy auf dem Backend-Server selbst, bleibt die Bindung auf `127.0.0.1`; der Proxy leitet die API-Pfade an `http://127.0.0.1:9081`
   weiter ([Betriebsmodell](betriebsmodell.md#reverse-proxy-pflicht-sobald-das-backend-nicht-nur-intern-erreichbar-ist)).

2. **Firewall bzw. NAT:** Der Frontend-Server bzw. die Weiterleitung von außen zeigt auf Port **9081** statt 9080 (nicht nur auf die neue Adresse, auch auf den neuen Port).

3. **Frontend umstellen:** `BACKEND_API_URL=http://<backend>:9081/api` (Standalone-Frontend: `.env`; WordPress: Plugin-Einstellungen; über einen Reverse-Proxy: dessen HTTPS-Adresse).
   Im Plugin prüft der Verbindungsstatus beim Öffnen der Einstellungen, ob das Backend unter der neuen Adresse antwortet und das Secret passt.

4. **Erst jetzt Port 9080 für den Frontend-Server sperren.** Prüfen vom Frontend-Server aus:

   ```bash
   curl http://<backend>:9081/api/health.php                                     # {"status":"ok",…}
   curl -s -o /dev/null -w '%{http_code}\n' http://<backend>:9081/login.php       # 403
   curl -m 5 -I http://<backend>:9080/login.php                                  # keine Antwort (Zeitüberschreitung)
   ```

5. **Testanmeldung** mit Datei-Upload und PDF-Download, bei Bedarf auch Unterschrift per Smartphone; danach im Backend löschen.

Ziehen Sie das Backend dabei in eine Verwaltungs-DMZ um, kommen neue Adressen hinzu. Prüfen Sie dann außerdem:

- `PLATFORM_ADMIN_ALLOWED_NETWORKS` (Netze von Sekretariat und Schulleitung, nach NAT gegebenenfalls andere Absenderadressen) und `TRUSTED_PROXIES` (neue Adresse des Proxys),
  beide in `backend/.env` ([Zugang absichern](betrieb.md#zugang-zur-verwaltungsoberfläche-absichern), [Reverse-Proxy](betrieb.md#reverse-proxy-client-ip-und-rate-limit));
- internen DNS-Eintrag und Zertifikat des Backends;
- ausgehende Verbindungen aus der DMZ: Updates, ClamAV-Signaturen, Zeit (NTP; Signaturen vertragen höchstens 5 Minuten Abweichung), DNS;
- die Sicherung: Erreicht der Sicherungsjob den Server unter der neuen Adresse?
- mit Datenschutz und Schulträger, ob die Anmeldedaten in diesem Segment liegen dürfen ([Betriebsmodell](betriebsmodell.md#die-verwaltungs-dmz)).

## Entwicklungsumgebung

Das Entwicklungs-Frontend in `docker-compose.yml` spricht das Backend jetzt über `http://backend:8080/api` an. Nach dem Pull das Backend neu bauen
(`docker compose --profile dev up -d --build backend`), sonst erreicht das Frontend das Backend nicht. Dasselbe gilt für WordPress-Testumgebungen, die `backend:8080` verwenden.

## Neuinstallationen

Die [Installationsanleitung](installation.md) richtet beide Ports ein; das [Betriebsmodell](betriebsmodell.md#zwei-ports-api-und-verwaltungsoberfläche) beschreibt, wem Sie welchen Port freigeben.

## Zurückrollen

3.2.4 fügt die Tabelle `schema_migrations` hinzu, die ältere Versionen nicht beachten, und ersetzt die Fremdschlüssel von `anmeldungen` durch einen ohne Kaskade
(Migration `001`); ältere Versionen finden ihn unter seinem Namen vor und ändert nichts, Löschen bleibt wie bisher gesperrt. Zurück auf 3.2.3: `git checkout v3.2.3`
und `docker compose up -d --build backend` ([betrieb.md](betrieb.md#docker)). Beim erneuten Update auf 3.2.4 findet das Backend die Tabelle vor und überspringt den Schritt zur Baseline.
Haben Sie Frontends bereits auf Port 9081 umgestellt, setzen Sie vorher `BACKEND_API_URL` und die Firewall-Regeln wieder auf Port 9080; 3.2.3 kennt den API-Port nicht.
