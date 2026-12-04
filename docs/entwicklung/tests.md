# Tests

PHPUnit-Suite, Pipeline und manuelle Tests. Container-Hinweise: [docker-entwicklung.md](docker-entwicklung.md); Pipeline: [CI_CD.md](CI_CD.md).


## Automated Tests (PHPUnit)

Das Projekt verfügt über eine umfassende PHPUnit Test-Suite mit Unit- und Integration-Tests.

### Test-Struktur

```
backend/tests/
├── bootstrap.php              # Test-Setup (Autoloader, Env-Variablen)
├── Unit/                      # Unit Tests (ohne DB; mysqli wird per Anonymous-Subclass gemockt)
│   ├── Auth/                  # LoginService
│   ├── Config/                # FormConfig (DB), TenantContext
│   ├── Controllers/           # DetailController
│   ├── Models/                # Anmeldung
│   ├── Repositories/          # Anmeldung (Adjacent/Tenant-Lookup), Tenant*, TenantAdmin
│   ├── Services/              # u. a. HmacValidation, SecretPolicy, BackendApiClient(+Signing),
│   │                          # FormConfigLoader, PdfToken, RateLimiter, VirusScan, AuditLogger, …
│   ├── Forms/                 # 3.1: SurveyValidator, HtmlPolicy, FormConfigValidator, SurveyLinter, Schema-Drift
│   ├── Upload/                # MIME, Sicherheit, Pfad-Isolierung
│   ├── Utils/                 # DataFormatter
│   └── Validators/
└── Integration/               # Tests mit DB (Repositories/AnmeldungRepositoryIsolationTest, Forms/ = Formular-Editor 3.1)
```

Stand 2026-10-09: 1194 Unit-Tests (Zählung von PHPUnit; bei 3.1.0 waren es 924) (`composer test -- --testsuite=Unit`; die Coverage misst der Pipeline-Job `coverage`) und 182 Integration-Tests bei 3.1.0, seitdem nicht neu gezählt (`--testsuite=Integration`, brauchen MySQL mit `database/schema.sql`). Der Test-Container braucht die PHP-Extension `mysqli`.

### Tests lokal ausführen

**1. Dependencies installieren:**
```bash
cd backend
composer install
```

**2. Alle Tests ausführen:**
```bash
composer test
# oder direkt:
./vendor/bin/phpunit
```

**3. Nur Unit Tests:**
```bash
composer test -- --testsuite=Unit
```

**4. Nur Integration Tests:**
```bash
composer test -- --testsuite=Integration
```

Die Zugangsdaten zur Test-Datenbank stehen in `backend/.env.test` (Benutzer `root`). Passen sie lokal nicht, überschreiben Sie einzelne Werte in `backend/.env.test.local`; der Test-Bootstrap lädt die Datei nach `.env.test`, Git ignoriert sie (`.env.*.local`).
Für die MySQL des Docker-Entwicklungsstacks (Port 3306 auf `127.0.0.1`) genügt der Benutzer `test`:

```bash
printf 'DB_USER=test\nDB_PASS=test\n' > backend/.env.test.local
```

**5. Spezifische Test-Klasse:**
```bash
composer test:filter RateLimiterTest
# oder:
./vendor/bin/phpunit --filter RateLimiterTest
```

**6. Mit Code Coverage:**
```bash
composer test:coverage
# Generiert: backend/coverage/index.html
```

**7. Mit ausführlicher Ausgabe (testdox):**
```bash
composer test -- --testdox
```

### Test-Konfiguration

**phpunit.xml:**
- Bootstrap: `tests/bootstrap.php`
- Test-Suites: Unit, Integration
- Test-Environment-Variablen
- Coverage-Excludes: Config, NullableHelpers

**tests/bootstrap.php:**
- Lädt Composer Autoloader
- Setzt Test-Environment-Variablen
- Definiert Test-Konstanten: `TESTING`, `SKIP_AUTO_EXPUNGE`, `SKIP_AUTH_CHECK`

### Schwerpunkte der Test-Suite

| Bereich | Was abgesichert ist |
|---|---|
| **Tenant-Isolierung** | `TenantContext`, tenant-gefilterte Repository-Abfragen (`findAdjacentIds`, `findTenantIdById`), Upload-Pfade, Expunge pro Tenant |
| **API-Sicherheit** | `HmacValidator` (Body/Upload-Signatur), `SecretPolicy` (Platzhalter, Dev-Default in Production), Round-Trip Client-Signatur ↔ Validator (`BackendApiClientSigningTest`) |
| **Frontend-Config** | `FormConfigLoader` (laden, mergen, einmalig abfragen), `BackendApiClient::fetchFormConfig` |
| **PDF** | `PdfTokenService` (Token-Format, Ablauf, Manipulation) |
| **Sonstiges** | `RateLimiter`, `MessageService`, `VirusScanService`, `AuditLogger`, Export, Status, Upload-Validierung |

**Nicht durch Unit-Tests abgedeckt:** die Endpoint-Skripte selbst (`public/api/*.php`, `pdf/download.php`) und der Browser-Teil (SurveyJS/JavaScript). Dafür gibt es die Manual Tests unten.

### Neue Tests schreiben

**1. Test-Klasse erstellen:**
```php
<?php
declare(strict_types=1);

namespace Tests\Unit\Services;

use PHPUnit\Framework\TestCase;

class MyServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Setup vor jedem Test
    }

    public function testSomething(): void
    {
        $this->assertTrue(true);
    }
}
```

**2. Best Practices:**
- Namespace: `Tests\Unit\*` oder `Tests\Integration\*`
- Strict types: `declare(strict_types=1)`
- setUp/tearDown für Initialisierung/Cleanup
- Descriptive test names: `testMethodDoesWhatWhenCondition`
- Use type hints für alle Parameter
- Test eine Sache pro Test-Methode

**3. Test ausführen:**
```bash
composer test:filter MyServiceTest
```

## JavaScript-Tests

Die Logik des grafischen Survey-Editors (`backend/public/assets/survey-builder/`) prüft Nodes eingebauter Test-Runner, ohne Pakete (Node 22 oder neuer):

```bash
node --test "backend/tests/js/*.test.mjs"
```

Die Tests lesen alle Surveys aus `backend/tests/fixtures/surveys/` (eine Kopie von `frontend/surveys/`, die sich nur bei bewusster Aktualisierung ändert; siehe [UNITTESTS.md](../../backend/UNITTESTS.md#formular-editor-31)) und vergleichen das Outline und die Registry mit dem, was die ausgelieferte SurveyJS-Library daraus aufbaut. Die Regeln des Servers liest `backend/tests/js/fixtures/survey-rules.json`; `SurveyBuilderRulesTest` (PHPUnit) hält sie gleich (`php backend/tools/dump-survey-rules.php > backend/tests/js/fixtures/survey-rules.json`). Ebenso die Bausteine (3.2.0, AP6): `backend/tests/js/fixtures/survey-blocks.json`, gleich gehalten von `SurveyBlocksTest` (`php backend/tools/dump-survey-blocks.php > backend/tests/js/fixtures/survey-blocks.json`). Die Pipeline führt sie im Job `test_js` aus.

Das Verhalten des Editors im Browser prüft ein Entwicklungswerkzeug, das nicht Teil der Pipeline ist: `node backend/tools/survey-builder-harness/check.mjs [Bildordner]`. Es braucht PHP (`composer install` im `backend/`), Node 22+, das Paket `playwright` und einen Chromium (`CHROMIUM_PATH`, `PLAYWRIGHT_MODULES`). Es rendert die Tabs von `form_survey.php` für mehrere Surveys (`render.php`, ohne Datenbank und Login), startet einen kleinen Server und bedient den Editor wie ein Mensch; das Ergebnis lässt es vom PHP-Validator des Servers prüfen (`validate.php`). Auf dem Mac genügt das installierte Chrome: `playwright` in ein eigenes Verzeichnis **außerhalb** des Repositorys und seiner übergeordneten Verzeichnisse installieren, z. B. `~/tools/playwright` (`PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1 npm install playwright`; ein `package.json` darüber findet Node von jedem Unterverzeichnis aus), dann `PLAYWRIGHT_MODULES=<Verzeichnis>/node_modules/ CHROMIUM_PATH="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"` vor den Aufruf setzen. Der Abschnitt `cond` prüft die Hilfe bei Bedingungen (Vorschläge per Tastatur, Klartext, Warnungen, *Verwendet in*). Der Abschnitt `live` prüft die Live-Vorschau: Fenster, Rahmen mit der Sandbox-Richtlinie und eine nachgebildete Prüfung des Servers (`POST …/check`, ruft den PHP-Validator auf). Der Abschnitt `embed` prüft die im Reiter *Vorschau* eingebettete Live-Vorschau (Auswählen per Klick, *Testen*, keine Texte an die verborgene Vorschau) und den Anfasser zwischen den Spalten (ziehen, Pfeiltasten, Doppelklick, Breite je Ansicht gespeichert). Der Abschnitt `theme` prüft dasselbe für die Live-Vorschau des Theme-Editors (`render.php` mit `SB_THEME=1`, Prüfung mit dem `ThemeValidator`) und die Felder über dem Theme-JSON (synchron in beide Richtungen, Rückgängig im Code-Editor, schreibgeschützte Werte). Nach Änderungen am Editor einmal laufen lassen. Die übrigen Browser-Skripte sind nicht automatisiert getestet (siehe Testlücken).

Vor einem Release prüft `backend/tools/survey-builder-harness/realpage.mjs` die **echte Seite** im laufenden Docker-Stack (mit Datenbank und Login):
neues Formular anlegen, Vorlage, Live-Vorschau, Baustein, Bedingung, Rückgängig, Prüfen, Entwurf, Vorschau, Veröffentlichen, veröffentlichte Fassung über `form-config.php`,
Löschen des Formulars, keine Konsolenfehler und CSP-Verletzungen. Es meldet sich als Schul-Admin ohne zweiten Faktor an (`SLUG` des Tenants, `USER_NAME`, `USER_PASS`;
`BASE`, Standard `http://localhost:9080`) und braucht dieselben Variablen für Playwright und Chrome wie `check.mjs`.

## Pipeline

Jobs, Stufen, Release und lokales Nachstellen: [CI_CD.md](CI_CD.md).

## Manual Tests

**Frontend Submission:**
```bash
# 1. Formular öffnen (Standalone) bzw. WordPress-Seite mit [ondisos form="bs"]
http://anmeldung.example.com/index.php?form=bs

# 2. Ausfüllen und absenden
# 3. Check Backend: sollte als "neu" erscheinen
```

**Backend Admin:**
```bash
# 1. Übersicht
http://intranet.example.com/backend/

# 2. Einträge in der Liste auswählen und Excel-Export testen (Status sollte → "exportiert")
# 3. Detail ansehen
# 4. Bulk-Action: Archivieren und Status setzen (📝 ☑️ 👎) für mehrere ausgewählte Einträge
# 5. Papierkorb prüfen
```

**Auto-Expunge:**
```bash
# Dashboard öffnen
http://intranet.example.com/backend/dashboard.php

# Check "Auto-Expunge Status"
# Sollte zeigen: Letzter Lauf, Nächster Lauf, Anzahl bereit
```

**Theme-Editor (3.2.0b):**
```bash
# Formulare → Design (Themes) → Design bearbeiten
http://intranet.example.com/backend/themes.php

# 1. Markenfarbe im Feld ändern: JSON ändert nur diese Zeile(n), Strg/⌘+Z im JSON nimmt es zurück
# 2. Live-Vorschau ↗: folgt der ungespeicherten Änderung; Formular oben wechseln; kaputtes JSON → Hinweis, letzter Stand bleibt
# 3. Konflikt: dasselbe Theme in zwei Browsern (zwei Admins) öffnen, in A veröffentlichen, dann in B
#    → B speichert nicht, zeigt den Unterschied zum neuen Stand; erneut veröffentlichen klappt
# 4. Schul-Admin (Tenant A): sieht nur Themes von A; theme_edit.php?name=… eines Themes nur von Tenant B → „gibt es nicht“
# 5. Hintergrundbild https://example.org/bild.jpg bzw. url(//…) im JSON → „Prüfen“ zeigt den Datenschutz-Hinweis, Veröffentlichen geht
# 6. Veröffentlichen → Standalone-Frontend und WordPress-Seite [ondisos form="…"] zeigen die neue Farbe (Cache: ETag wechselt)
# 7. Verlauf → Wiederherstellen → alte Farbe im Frontend
```

## Testlücken und Ziele

Welche Bereiche noch keine Tests haben und was als Nächstes ansteht, führt [TODO.md](TODO.md#testlücken).
