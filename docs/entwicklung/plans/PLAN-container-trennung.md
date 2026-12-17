# PLAN Container-Trennung – API und Verwaltungsoberfläche in getrennten Containern

**Status:** Entwurf (Stand 2026-12-15), nichts umgesetzt, für ein späteres Release zurückgestellt.
Vorstufe ist der API-Port aus 3.2.4 ([Zwei Ports](../../betreiber/betriebsmodell.md#zwei-ports-api-und-verwaltungsoberfläche)).

## Ausgangslage

Seit 3.2.4 bedient der Backend-Container zwei Ports: Port 80 (Verwaltungsoberfläche und API) und Port 8080 (nur API).
Apache lässt auf 8080 nur die Skripte aus `App\Utils\ApiListener::SCRIPTS` durch, `bootstrap.php` prüft noch einmal.
Damit erreicht ein Frontend-Server, der nur Port 8080 freigeschaltet bekommt, die Oberfläche nicht.

Beide Ports laufen aber im **selben Prozess mit denselben Rechten**:

- Eine Lücke in PHP, Apache, einer Bibliothek (mPDF, PhpSpreadsheet) oder im API-Code wirkt auf beide Ports.
- Der API-Code hat dieselbe Datenbank-Verbindung wie die Oberfläche: Er könnte jede Anmeldung lesen und löschen.
- Der Container kennt alle Geheimnisse, auch die, die nur die Oberfläche braucht (`ADMIN_PASSWORD_HASH`, `TWO_FACTOR_KEY`).

## Idee

Zwei Container aus **demselben Image**, unterschieden durch eine Umgebungsvariable (`ONDISOS_ROLE=api` bzw. `admin`):

| | API-Container | Admin-Container |
|---|---|---|
| Apache | nur der API-Vhost (Port 8080) | nur der Oberflächen-Vhost (Port 80), API dort nach einer Übergangszeit aus |
| Erreichbar von | Frontend-Servern (DMZ-Seite) | Sekretariat und Schulleitung |
| Datenbank-Benutzer | eigener, mit eingeschränkten Rechten (siehe unten) | voller Benutzer |
| Geheimnisse | `API_SECRET_KEY`/Tenant-Secrets, `PDF_TOKEN_SECRET` | zusätzlich `ADMIN_PASSWORD_HASH`, `TWO_FACTOR_KEY` |
| ClamAV | ja (Uploads) | nein |
| Migration beim Start | nein | ja (nur einer darf migrieren) |

Der Gewinn gegenüber dem API-Port liegt fast ganz im **eingeschränkten Datenbank-Benutzer**: Ein übernommener API-Container kann
dann Anmeldungen anlegen, aber nicht lesen oder löschen.

## Was dafür zu klären ist

1. **Datenbank-Rechte des API-Benutzers.** Welche Tabellen braucht die API lesend, welche schreibend? Bekannt:
   `form_configs`, `form_resources` und `tenants` lesen (`form-config.php`, Signaturprüfung), `anmeldungen` schreiben (`submit.php`),
   `signature_handoffs` lesen und schreiben. Heikel ist `/pdf/download.php`: Es liest eine Anmeldung per Token. Möglich wäre eine
   View oder eine Spaltenrechte-Lösung, die nur die Anmeldung zum Token liefert; sonst bleibt `SELECT` auf `anmeldungen` und der Gewinn schrumpft.
   Vor der Umsetzung alle Abfragen der API-Skripte und der von ihnen genutzten Repositories auflisten.
2. **Gemeinsamer Zustand im Dateisystem.** Beide Container müssen dieselben Volumes sehen:
   `uploads/` (API schreibt, Oberfläche liest), `cache/replay` (Nonces der Signaturprüfung; getrennt ließe sich eine Anfrage
   einmal pro Container wiederholen, solange beide die API bedienen), `cache/last_expunge_*`, `cache/legacy_sig_*`, `logs/audit.log`.
   Das Audit-Log schreibt mit `FILE_APPEND | LOCK_EX`, zwei Container in eine Datei sind damit unkritisch.
3. **Automatisches Löschen (`RequestExpungeService`).** Läuft heute bei jedem Seitenaufruf gedrosselt, auch über die API. Im
   API-Container mit eingeschränkten Rechten darf es nicht laufen (`SKIP_AUTO_EXPUNGE` für die Rolle `api`).
4. **Migration.** `entrypoint.sh` migriert bei jedem Start. Nur der Admin-Container darf das; der API-Container wartet,
   bis das Schema passt (oder startet nach dem Admin-Container per `depends_on: condition: service_healthy`).
5. **Übergang.** Frontends mit `BACKEND_API_URL` auf Port 9080 laufen weiter, solange der Admin-Container die API mit bedient.
   Abschalten frühestens ein Release nach der Einführung, mit Hinweis im Verbindungsstatus des Plugins.
6. **Installation ohne Docker.** Zwei Vhosts mit zwei PHP-FPM-Pools unter verschiedenen Benutzern bilden dasselbe ab;
   Beispiel in [installation-ohne-docker.md](../../betreiber/installation-ohne-docker.md) ergänzen.
7. **Ressourcen.** Ein zweiter Apache mit PHP braucht etwa 100–150 MB RAM zusätzlich; für die [Appliance](PLAN-appliance.md) prüfen.

## Arbeitspakete (grob)

1. Abfragen der API-Pfade erfassen, Rechte-Tabelle für den API-Benutzer, Anlage des Benutzers in `migrate.php` bzw. im MySQL-Init.
2. `ONDISOS_ROLE` im Entrypoint: Vhost wählen, Migration und Expunge abschalten, fehlende Geheimnisse für die Rolle nicht verlangen.
3. `docker-compose.prod.yml`: zweiter Dienst `backend-api` mit denselben Volumes, eigenem DB-Benutzer, nur Port 9081.
4. Tests: Unit-Test für die Rollenwahl; im Container prüfen, dass der API-Benutzer `SELECT * FROM anmeldungen` nicht darf
   und Formular laden, Anmelden, Upload, Unterschrift per QR-Code und PDF-Download trotzdem gehen.
5. Doku: Betriebsmodell, Installation, Migration, Changelog.

## Offene Fragen

- Lohnt sich der Aufwand, solange `/pdf/download.php` Anmeldungen lesen muss? Alternative: Das PDF beim Absenden erzeugen und
  verschlüsselt für 30 Minuten ablegen, dann braucht der Download keinen Lesezugriff auf `anmeldungen`.
- Reicht es, den API-Container nur im Mehrschul-Betrieb (Rechenzentrum) zu empfehlen und im Einzelbetrieb beim API-Port zu bleiben?
