<h1 align="center">Ondisos</h1>

<p align="center">
  <strong>Digital souveräne online-Formulare. (Schul-) Anmeldungen und mehr!</strong><br>
  <sub><b>On</b>boarding – <b>Di</b>gital <b>S</b>ouverän und <b>O</b>pen <b>S</b>ource</sub>
</p>

<p align="center">
  <a href="https://php.net"><img alt="PHP 8.2+" src="https://img.shields.io/badge/PHP-8.2%2B-777bb4"></a>
  <a href="LICENSE"><img alt="Lizenz MIT" src="https://img.shields.io/badge/Lizenz-MIT-green"></a>
  <img alt="Version 3.2.4" src="https://img.shields.io/badge/Version-3.2.4-blue">
  <a href="https://gitlab.hhs.karlsruhe.de/digitale-schulverwaltung/ondisos/-/commits/main"><img alt="Pipeline" src="https://gitlab.hhs.karlsruhe.de/digitale-schulverwaltung/ondisos/badges/main/pipeline.svg"></a>
  <a href="https://gitlab.hhs.karlsruhe.de/digitale-schulverwaltung/ondisos/-/commits/main"><img alt="Coverage" src="https://gitlab.hhs.karlsruhe.de/digitale-schulverwaltung/ondisos/badges/main/coverage.svg"></a>
</p>

<p align="center">
  <img src="docs/img/frontend-formular.png" alt="Anmeldeformular im Frontend" width="720">
</p>

Ondisos ermöglicht es, online-Formulare anzuzeigen und eingegebene Daten auf einem eigenen Server sicher
abzuspeichern. Es gibt unzählige Möglichkeiten: Rückmeldungen zum Elternabend, Info-Tag und so weiter. Wenn
es um Schulanmeldungen geht, wird es noch spannender: ondisos bringt die ohne Abtippen in die
Schulverwaltung:

Eltern und Betriebe füllen ein Formular auf der Schulwebsite aus, das Sekretariat findet die Anmeldung
im geschützten Backend, druckt sie aus oder lädt sie als Excel-Datei herunter und importiert sie in
[ASV-BW](docs/sekretariat/ASV.md). Die Daten bleiben auf Servern, die Sie selbst betreiben.

## Was Ondisos kann

- **Formulare ohne Programmierung.** Grafischer Editor im Backend mit Vorlagen, Bausteinen für Schulanmeldungen (Feldnamen für ASV-BW), Hilfe bei Bedingungen und Live-Vorschau – mit Prüfung, Entwurf, Verlauf und Wiederherstellen. Farben und Schrift der Formulare lassen sich ebenfalls im Backend anpassen.
- **Eine Installation, mehrere Schulen.** Ein Backend bedient viele Schulen (*Mandanten*), strikt voneinander getrennt – etwa für einen Schulträger oder ein Medienzentrum.
- **Öffentliches Frontend, geschütztes Backend.** Das Formular läuft auf der Schulwebsite (WordPress-Plugin oder eigenständig), die Daten liegen auf einem Server, den nur Sekretariat und Schulleitung erreichen (Verwaltungs-DMZ). Beide sind per signierter API über einen eigenen Port verbunden, der nichts anderes ausliefert.
- **Bestätigung für die Anmeldenden.** PDF mit Schul-Logo und Farbe, optional mit angehängtem Merkblatt.
- **Datenschutz im Blick.** Lokale Schriften, keine externen CDNs, Virenscan der Uploads im eigenen Netz, Audit-Log, automatisches Löschen archivierter Einträge.

<table>
  <tr>
    <td width="50%"><img src="docs/img/backend-uebersicht.png" alt="Übersicht der Anmeldungen"><br><sub>Anmeldungen im Backend: filtern, Status setzen, exportieren</sub></td>
    <td width="50%"><img src="docs/img/backend-survey-editor.png" alt="Survey-Editor"><br><sub>Survey-Editor: neben der Live-Vorschau oder als JSON bearbeiten, prüfen, veröffentlichen</sub></td>
  </tr>
  <tr>
    <td><img src="docs/img/pdf-bestaetigung.png" alt="PDF-Bestätigung"><br><sub>PDF-Bestätigung mit Schul-Logo</sub></td>
    <td><img src="docs/img/backend-tenants.png" alt="Tenant-Verwaltung"><br><sub>Mehrere Schulen pro Backend</sub></td>
  </tr>
</table>

## Wo fange ich an?

| Ich bin … | Ich möchte … | Los geht's |
|---|---|---|
| **Sekretariat** | Anmeldungen ansehen, ausdrucken, als Excel exportieren und in ASV importieren | [Handreichung für Sekretariate](docs/sekretariat/README.md) |
| **Redaktion / Schul-Admin** | Formulare anlegen und ändern, Logo und PDF-Bestätigung pflegen | [Formulare pflegen](docs/README.md#redaktion) |
| **Schul-IT / WordPress-Admin** | das Formular auf der Schulwebsite einbinden | [WordPress-Plugin](wordpress-plugin/INSTALL.md) · [Standalone-Frontend](docs/schul-it/standalone-frontend.md) |
| **Betreiber (Medienzentrum, Schulträger)** | das Backend installieren, Schulen einrichten, betreiben | [Betriebsmodell](docs/betreiber/betriebsmodell.md) · [Betreiber-Dokumentation](docs/README.md#betreiber) |
| **Entwickler\*in** | Architektur verstehen, Tests ausführen, mitarbeiten | [Entwicklung](docs/README.md#entwicklung) · [Einstieg](docs/entwicklung/README.md) · [Architektur](docs/entwicklung/architektur.md) |

Das vollständige Verzeichnis aller Dokumente steht in **[docs/README.md](docs/README.md)**.

## Architektur in Kürze

<p align="center">
  <img src="docs/img/architektur-ueberblick.svg" alt="Architektur: Frontend im Internet ruft per signierter API das Backend in der Verwaltungs-DMZ auf" width="640">
</p>

Das Frontend zeigt die Formulare und nimmt Eingaben entgegen, das Backend speichert, prüft und verwaltet.
Jede Anfrage nennt die Schule (`?tenant=<slug>`) und ist mit deren Secret signiert; das Secret bleibt auf dem Server.
Details: [Betriebsmodell](docs/betreiber/betriebsmodell.md) · [Architektur](docs/entwicklung/architektur.md) · [Mehrere Schulen betreiben](docs/betreiber/MULTI-TENANT.md)

## Schnellstart (Backend mit Docker)

Voraussetzungen: Docker mit Compose-Plugin, `openssl`, ein Server in der Verwaltungs-DMZ ([Betriebsmodell](docs/betreiber/betriebsmodell.md#die-verwaltungs-dmz)). Eine Schule, ein Server – so sieht der kürzeste Weg aus:

```bash
git clone https://github.com/digitale-Schulverwaltung-BW/ondisos.git && cd ondisos
cp .env.example .env
sed -i.bak "s/^PDF_TOKEN_SECRET=.*/PDF_TOKEN_SECRET=$(openssl rand -hex 32)/" .env
sed -i.bak "s/^API_SECRET_KEY=.*/API_SECRET_KEY=$(openssl rand -hex 32)/" .env
nano .env    # DB-Passwörter setzen, bevor der erste Start die Datenbank anlegt
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d
```

Danach fehlen noch der **Admin-Zugang** (Passwort-Hash in der `.env`), das erste **Formular** (im Backend, aus einer Vorlage) und das **Frontend** mit `API_SECRET_KEY` als `TENANT_API_SECRET`.
Diese Schritte, Prüfungen und Stolperfallen (Hash in einfachen Anführungszeichen!) stehen vollständig in der
**[Installationsanleitung](docs/betreiber/installation.md)**. Ein Upgrade von 2.x, 3.0 oder 3.1 beschreiben [MIGRATION-3.0](docs/betreiber/MIGRATION-3.0.md), [MIGRATION-3.1](docs/betreiber/MIGRATION-3.1.md) und [MIGRATION-3.2](docs/betreiber/MIGRATION-3.2.md), das Update von 3.2.x auf 3.2.4 [MIGRATION-3.2.4](docs/betreiber/MIGRATION-3.2.4.md).

**Voraussetzungen im Überblick:** Backend: Docker – oder PHP 8.2+, MySQL 8.0+/MariaDB 10.5+, Composer, Erweiterungen `pdo_mysql`, `mbstring`, `gd`.
Frontend: PHP 8.0+ und Apache/Nginx – oder ein WordPress.

## Entwickeln und mitmachen

Beiträge sind willkommen: Fehler melden, Ideen einbringen, Code oder Dokumentation verbessern –
am besten über **[GitHub](https://github.com/digitale-Schulverwaltung-BW/ondisos)** ([Issues](https://github.com/digitale-Schulverwaltung-BW/ondisos/issues), [Diskussionen](https://github.com/orgs/digitale-Schulverwaltung-BW/discussions/categories/ondisos), [Pull Requests](https://github.com/digitale-Schulverwaltung-BW/ondisos/pulls)).
Das GitLab der Entwicklung (`gitlab.hhs.karlsruhe.de`) nimmt keine Registrierungen an.

```bash
cp .env.example .env && nano .env
docker compose --profile dev up -d          # Backend + MySQL + Frontend (+ phpMyAdmin)
docker compose exec backend composer test   # oder: make test
```

Die Unit-Tests lesen auch Dateien außerhalb von `backend/` (Surveys, `frontend/src`, Doku). Dafür hängt die automatisch geladene
`docker-compose.override.yml` diese Verzeichnisse nur lesend in den Dev-Container ein. Im Produktivbetrieb
(`-f docker-compose.yml -f docker-compose.prod.yml`) wird sie nicht geladen; dort bleibt der Backend-Container ohne `frontend/` und `docs/`.

Konventionen und Struktur: [Einstieg für Entwicklung](docs/entwicklung/README.md) · Tests: [tests.md](docs/entwicklung/tests.md), [backend/UNITTESTS.md](backend/UNITTESTS.md).

## Sicherheit

Prepared Statements, Escaping, CSRF-Schutz, Rate Limiting, Mandantentrennung bei jeder Abfrage, signierte API, geprüfte Uploads mit Virenscan,
zeitlich begrenzte PDF-Links und ein Audit-Log.
Einstellungen für den Produktivbetrieb (HTTPS, Secrets, Firewall) und bekannte Einschränkungen: [betrieb.md](docs/betreiber/betrieb.md) · [Sicherheit](docs/entwicklung/sicherheit.md).

## Status und Ausblick

**Version 3.2.0** – produktiv einsetzbar. Neu: grafischer Survey-Editor mit Vorlagen und Live-Vorschau, Unterschrift per Smartphone, Design der Formulare im Backend
([Release Notes](docs/entwicklung/releases/RELEASE-NOTES-3.2.0.md), Upgrade: [MIGRATION-3.2](docs/betreiber/MIGRATION-3.2.md)).
Aktuell ist **3.2.4**: eigener Port nur für die API, Datenbank-Migrationen mit Versionsstand
([Release Notes](docs/entwicklung/releases/RELEASE-NOTES-3.2.4.md), Update: [MIGRATION-3.2.4](docs/betreiber/MIGRATION-3.2.4.md)).

Als Nächstes: Passkeys als zweiter Faktor, WordPress-Plugin ohne Shell (Verbindungscode, Update-Prüfung – [Entwurf](docs/entwicklung/plans/PLAN-3.1.1.md)), SMTP-Versand statt PHP `mail()`, Abschaffung des Datei-Fallbacks für Surveys.
Weitere Ideen: Freigabe-Workflow, Import aus Schulverwaltungssoftware, REST-API.

## Danksagung und Lizenz

Ondisos baut auf der [SurveyJS Form Library](https://surveyjs.io/form-library) (Anzeige der Formulare), [Bootstrap 5](https://getbootstrap.com/),
[PhpSpreadsheet](https://github.com/PHPOffice/PhpSpreadsheet), [mPDF](https://mpdf.github.io/) und [CodeMirror](https://codemirror.net/).
Der grafische Editor ist eine eigene Entwicklung; der SurveyJS Creator ist nicht Teil von Ondisos (eigene Lizenz, siehe [SURVEYJS.md](docs/redaktion/SURVEYJS.md#lizenzhinweis)).

Open Source unter der [MIT-Lizenz](LICENSE).
