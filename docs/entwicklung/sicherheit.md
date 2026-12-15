# Sicherheit

Implementierte Schutzmaßnahmen und bekannte Einschränkungen.


**Implementiert:**
- ✅ CSRF-Protection (Token-basiert; WordPress: WP-Nonce)
- ✅ SQL Injection Prevention (Prepared Statements)
- ✅ XSS Protection (htmlspecialchars überall)
- ✅ File Upload Validation (Type, Size, Extension, MIME per Inhalt)
- ✅ Directory Traversal Prevention
- ✅ Input Validation (AnmeldungValidator)
- ✅ Type Safety (declare(strict_types=1))
- ✅ Error Handling (keine sensitive Daten in Errors)
- ✅ **Tenant-Isolierung** (`TenantContext`, `tenant_id` in jeder Abfrage, IDOR-Erkennung → `idor_attempt` im Audit-Log)
- ✅ **Signierte API** (`HmacValidator`): `submit.php` über den Raw-Body, `upload.php` über `id:feldname:dateiname`; der Slug (`?tenant=`) adressiert nur, die Signatur autorisiert
- ✅ **Secret-Policy** (`SecretPolicy`): Platzhalter (`CHANGE_ME_IN_PRODUCTION`, leer) authentifizieren nie; die Dev-Defaults (`dev-api-key-replace-in-production`, für PDF-Tokens `dev-secret-key-replace-in-production-min-32-chars` und `change-me-min-32-characters`) werden bei `APP_ENV=production` abgelehnt; `migrate.php` bricht dort ab, wenn `API_SECRET_KEY` so ein Wert ist, `PdfTokenService` erzeugt und prüft dann keine Tokens (3.2.0)
- ✅ **Upload-Zuordnung:** Ein Upload wird nur angenommen, wenn die Anmeldung zum authentifizierten Tenant gehört (sonst 404 + `idor_attempt`)
- ✅ PDF Token Security (HMAC-SHA256, selbstvalidierend, zeitlich begrenzt; der Token autorisiert genau eine Anmeldung, deren Tenant wird für den Zugriff ermittelt). Gültigkeit höchstens 24 Stunden (`PdfTokenService::MAX_LIFETIME`, wie `pdf.token_lifetime`); Zeitstempel mehr als 5 Minuten in der Zukunft gelten als ungültig
- ✅ Secret Key Management (`PDF_TOKEN_SECRET`, `API_SECRET_KEY` in `.env`; `TENANT_API_SECRET` nur serverseitig, nie im Browser; WP-Einstellung ist write-only)
- ✅ Admin Authentication (Optional, session-basiert; bei `MULTI_TENANT_ENABLED=true` erzwungen)
- ✅ Session Security (Regeneration, Timeout, CSRF-Protection)
- ✅ **Netz-Allowlist für Admin-Zugänge (3.1.2):** `PLATFORM_ADMIN_ALLOWED_NETWORKS` (`.env`) für Platform-Admins, `tenants.admin_allowed_networks` je Tenant für Schul-Admins; geprüft nach der Passwortprüfung (gleiche Meldung wie bei falschem Passwort, Audit `login_network_denied`) **und bei jedem Seitenaufruf** (`inc/auth.php`: Sitzung beenden, Audit `admin_network_denied`). Ohne Login (`AUTH_ENABLED=false`) gilt die Platform-Liste für jede Browser-Anfrage (403). Leer = keine Einschränkung; eine Liste ohne gültigen Eintrag sperrt alle. Nicht betroffen: `/api/*`, `pdf/download.php`. Die Client-IP kommt aus `ClientIp` (`X-Forwarded-For` nur hinter `TRUSTED_PROXIES`). Notausstieg: `.env` leeren bzw. `php clear-network-restriction.php <slug>`
- ✅ **Zwei-Faktor-Anmeldung (3.1.2, TOTP):** Pflicht für Platform-Admins im Mehrschul-Betrieb (`TWO_FACTOR_REQUIRED`), freiwillig für alle anderen; Schonfrist (`TWO_FACTOR_GRACE_LOGINS`), Wizard mit QR-Code und Recovery-Codes, Betrieb: [zwei-faktor.md](../betreiber/zwei-faktor.md). Aufbau: Nach Passwort und Netzprüfung entsteht **keine** Sitzung, sondern der Zwischenzustand `pending_2fa` (5 Minuten, höchstens 5 falsche Codes); `inc/auth.php` kennt ihn nicht und prüft weiter nur `admin_logged_in`, nur `two_factor.php` und `two_factor_setup.php` lesen ihn (`TwoFactorScriptsTest` erzwingt das). Die Session-ID wird erst beim Übergang in den angemeldeten Zustand erneuert (`LoginSession`). Codes: Toleranz ±1 Zeitschritt, ein akzeptierter Schritt und alle älteren sind verbraucht (atomar in der Datenbank, `last_totp_step`); die TOTP-Geheimnisse liegen mit libsodium (`secretbox`, Schlüssel `TWO_FACTOR_KEY`) verschlüsselt in `admin_two_factor`, Recovery-Codes nur als SHA-256 (`admin_recovery_codes`, einmal nutzbar). Fehlversuche zählt zusätzlich `LoginThrottle` (IP und Konto). „Mein Konto“ verlangt das Passwort erneut, um Recovery-Codes zu erneuern oder den Faktor zu entfernen. Fehlt der Schlüssel oder die Tabelle, wird eine Pflicht-Anmeldung abgelehnt (fail-closed), nur `TWO_FACTOR_REQUIRED=off` hebt die Prüfung auf. Zurücksetzen: Platform-Admin für Schul-Admins (nie umgekehrt), `reset-2fa.php`
- ✅ Brute-Force Protection (0,5 s Verzögerung bei falschen Logins; Sperre nach 5 Fehlversuchen je IP und Benutzername bzw. 20 je IP innerhalb von 15 Minuten, `LoginThrottle`, Audit-Ereignis `login_blocked`). Seit 3.2.0 zählt `tryAttempt()` den Versuch **vor** der Prüfung von Passwort oder Code, ein Erfolg gibt ihn zurück: Parallele Anfragen kommen nicht mehr gemeinsam an der Sperre vorbei (vorher prüften alle zuerst und zählten erst danach)
- ✅ Rate Limiting (dateibasiert, 10 req/min, konfigurierbar). Seit 3.2.0 laufen Lesen, Prüfen und Schreiben unter einer exklusiven Dateisperre (`flock`); vorher ließen 24 gleichzeitige Anfragen bei einem Limit von 5 alle durch (`RateLimiterConcurrencyTest`). Kann der Limiter nicht speichern (Verzeichnis nicht beschreibbar, Platte voll), lässt er Anfragen durch, damit Anmeldungen und Logins nicht ausfallen, und schreibt einmal je Prozess `RateLimiter: … Requests are NOT limited` ins PHP-Fehlerlog
- ✅ HTTPS Enforcement (Apache .htaccess + PHP Fallback)
- ✅ Virus Scanning (ClamAV via TCP/INSTREAM, Docker-Service, DSGVO-konform, EICAR-getestet)
- ✅ Audit Trail (JSON-Lines-Log: Login, Status-Änderungen, Uploads, Bulk-Actions, IDOR-Versuche)

**Bekannte Einschränkungen:**
- `GET /api/form-config.php` ist per Tenant-Slug ohne Signatur abrufbar und liefert z. B. `notify_email` — keine Geheimnisse in `config_json` ablegen.
- Signaturformat 2 (Standard, `API_SIGNATURE_MODE=strict`) enthält Zeitstempel und Nonce und verhindert Replay ([unten](#signierte-api-signaturformat-2-312)); nur mit ausdrücklich gesetztem `compat` wird Format 1 ohne Zeitstempel noch angenommen. Gegen Mitlesen hilft die Signatur nicht: HTTPS zwischen Frontend und Backend ist Pflicht.
- Das Rate-Limit der Anmeldungen gilt je Besucher (das Frontend sendet eine pseudonyme Kennung, HMAC der Besucher-IP). Rate-Limits der Downloads und Editoren sowie das Audit-Log verwenden die Absender-Adresse; hinter einem Reverse-Proxy ohne `TRUSTED_PROXIES` ist das die Proxy-Adresse, das Limit gilt dann für alle gemeinsam ([Betriebsmodell](../betreiber/betriebsmodell.md#reverse-proxy-pflicht-sobald-das-backend-nicht-nur-intern-erreichbar-ist), [Client-IP hinter dem Proxy](../betreiber/betrieb.md#reverse-proxy-client-ip-und-rate-limit)).

## Behobene Befunde (Februar 2026)

Ergebnis einer Sicherheitsdurchsicht; die Maßnahmen sind im Code vorhanden und durch Unit-Tests abgesichert.

| Befund | Maßnahme | Wo |
|---|---|---|
| Fehlender CSRF-Schutz bei Löschen, Wiederherstellen und Sammelaktionen | Token-basierter Schutz mit `hash_equals`: `csrf_token()`, `csrf_validate()`, `csrf_field()`, `csrf_meta()`, `csrf_regenerate()`; Tokens in allen Formularen | `backend/inc/csrf.php`, `hard_delete.php`, `restore.php`, `bulk_actions.php` |
| Fehlender CSRF-Schutz bei Statusänderung und Löschen aus der Detailansicht (3.1.1; zuvor nur durch `SameSite=Lax` abgemildert) | `csrf_validate()` am Anfang des Endpunkts (Fehler ⇒ 403), `csrf_field()` in allen Formularen der Detailansicht; Struktur-Test stellt beides sicher | `change_status.php`, `detail.php`, `ChangeStatusCsrfTest` |
| Open Redirect über `return_url` bei Statusänderung und Löschen (3.1.1) | Ziel wird auf einen lokalen Skriptnamen mit optionaler Query beschränkt (kein Schema, Host, Pfad, Fragment, Steuerzeichen), sonst `index.php` | `App\Utils\SafeRedirect`, `change_status.php`, `SafeRedirectTest` |
| Datei-Upload nur nach Dateiendung geprüft | MIME-Typ per `finfo` aus dem **Inhalt**, Whitelist mit passenden Endungen (Doppelendungen wie `evil.php.jpg` und getarnte Dateien werden abgelehnt); `doc`/`docx` sind wegen Makro-Risiko **nicht** freigegeben (im Code auskommentiert) | `AnmeldungValidator`, `upload.php` |
| Mögliches XSS in der Detailansicht (Feldnamen) | `htmlspecialchars` beim Aufbereiten der Feldnamen und beim Ausgeben (doppelte Absicherung) | `DetailController::humanizeKey()`, `detail.php` |
| Rate-Limit durch User-Agent-Wechsel umgehbar | Schlüssel aus IP, SHA-256 des User-Agents und der Accept-Language | `RateLimiter::generateFingerprint()`, `submit.php` |
| Session-Fixation bei Logout und Ablauf | `session_regenerate_id(true)` bei Login, Logout und Timeout | `inc/auth.php`, `login.php`, `logout.php` |
| SQL-Injection über den Formular-Filter beim Export | Filter wird validiert (Repository und Service) | `AnmeldungValidator::validateFormularName()` |
| Directory Traversal beim Upload und Download | `basename()`, Dateinamen-Validierung, Pfad muss im Tenant-Verzeichnis liegen | `upload.php`, `DownloadController` |

## Missbrauchsschutz der öffentlichen Anmeldung (3.1.2)

| Maßnahme | Wirkung | Wo |
|---|---|---|
| Besucher-Kennung für das Rate-Limit | Das Frontend schickt `X-Ondisos-Client` (HMAC der Client-IP mit dem Tenant-Secret, nicht umkehrbar). Das Backend zählt je Besucher statt je Frontend-Server: ein Angreifer sperrt nicht mehr den Kanal für alle. Die Kennung ist nicht signiert, sie begrenzt nur. | `BackendApiClient`, `App\Utils\ClientIdentity`, `submit.php`, `upload.php` |
| Honeypot-Feld `website_url` | Unsichtbares Feld, das die Survey-Handler anlegen. Ein Treffer verwirft die Anmeldung still (Antwort: Erfolg, kein Backend-Aufruf, keine Mail). Schützt vor Bots, die alle Felder befüllen; nicht vor Bots, die den Endpunkt direkt ansprechen (dort greift das Rate-Limit). | `Frontend\Utils\Honeypot`, `save.php`, `class-ajax-handler.php`, `survey-handler*.js` |
| Rate-Limit für Uploads | je Besucher (`UPLOAD_RATE_LIMIT_MAX` je `UPLOAD_RATE_LIMIT_WINDOW`) | `upload.php` |
| Rate-Limit für PDF-Bestätigungen (3.2.0) | Jeder Aufruf eines PDF-Links rendert ein neues PDF, der Link ist wiederverwendbar. Vor dem Rendern zählen drei Zähler: je Anmeldung (`PDF_RATE_LIMIT_ENTRY_MAX`, 10 je 10 Minuten), je Besucher (`PDF_RATE_LIMIT_CLIENT_MAX`, 30 je 10 Minuten; nur mit `X-Ondisos-Client`, den Frontend- und Plugin-Proxy mitschicken) und je Schule (`PDF_RATE_LIMIT_TENANT_MAX`, 60 je Minute), damit ein Link nicht das Backend für alle Schulen auslastet. Antwort 429 mit `Retry-After`; die PDF-Antwort trägt `Cache-Control: no-store`. | `App\Services\PdfDownloadThrottle`, `pdf/download.php`, `frontend/public/pdf/download.php`, `class-pdf-proxy.php` |
| Einwilligungen gegen die Survey (3.2.0) | Pflicht-Einwilligungen (`consent_*` mit `isRequired`, ohne `visibleIf`/`enableIf`/`requiredIf` an Frage, Gruppe oder Seite, nicht in dynamischen Gruppen) prüft das Frontend beim Absenden gegen die veröffentlichte Survey; fehlt eine, wird die Anmeldung abgelehnt (Log: `required consent missing`). SurveyJS prüft „Pflicht“ nur im Browser, ein direkter POST an `save.php` bzw. `admin-ajax.php` konnte sie auslassen. Die erteilten Einwilligungen speichert das Frontend als `_consents` (Namen, vom Server gesetzt; ein mitgeschickter Wert wird ersetzt). Bedingte Einwilligungen werden nicht geprüft (SurveyJS-Ausdrücke müssten serverseitig ausgewertet werden). Ist die Survey nicht ladbar, entfällt die Prüfung (Log `SurveySource: … not available for checks`). Die übrigen Antworten prüft der Server weiterhin nicht gegen die Survey: Wer das Formular umgeht, kann nur seine eigenen Angaben verfälschen. | `Frontend\Utils\ConsentCheck`, `AnmeldungService`, `save.php`, `class-ajax-handler.php` |
| Feldname gegen die Survey | Der Upload muss zu einer Datei-Frage des veröffentlichten Formulars gehören (`foto` oder `foto_0`). Formulare, deren Survey nur als Datei im Frontend liegt, werden hier nicht geprüft. | `App\Services\UploadPolicy` |
| Grenzen je Anmeldung | höchstens `UPLOAD_MAX_FILES_PER_ANMELDUNG` Dateien (20) und `UPLOAD_MAX_BYTES_PER_ANMELDUNG` (50 MB); Überschreiben desselben Namens zählt nicht doppelt; Antwort 429 und Audit-Eintrag | `upload.php`, `UploadPolicy::capError()` |

Offen: Der Zähler je Besucher bleibt umgehbar, wer viele IP-Adressen hat (Botnetz). Dagegen helfen nur Captcha oder vorgeschaltete Filter; bewusst nicht vorgesehen. Die Signatur des Uploads deckt den Dateiinhalt seit Format 2 ab (siehe unten).

## Content-Security-Policy (3.1.2)

Die Verwaltungsoberfläche und die Standalone-Formularseite senden eine CSP, die **Skripte nur von der eigenen Herkunft oder mit der Nonce der Anfrage** zulässt (kein `unsafe-inline`, kein `unsafe-eval` bei Skripten).
Eingeschleustes HTML, etwa aus einem Anmeldefeld, einer Survey oder einer Ausgabe, die einmal nicht escaped wird, kann damit kein JavaScript ausführen, auch kein `onerror=`/`onclick=`.

| | Verwaltungsoberfläche | Formularseite (Standalone) |
|---|---|---|
| Skripte | `'self'` + Nonce | `'self'` + Nonce |
| Styles | `'self'` + `'unsafe-inline'` (Style-Attribute, kleine `<style>`-Blöcke) | wie links (SurveyJS setzt Inline-Styles) |
| Bilder | `'self'`, `data:`, `blob:` (Unterschriften, Altdaten) | zusätzlich `https:` (Bilder aus Surveys und Themes) |
| Sonst | `connect-src`, `frame-src`, `form-action`, `base-uri` `'self'`, `object-src 'none'`, `frame-ancestors 'self'` | wie links, aber **ohne** `frame-ancestors` (Schulen binden das Formular per iframe ein) |
| Wo gesetzt | `inc/header.php`, `login.php` (`App\Utils\ContentSecurityPolicy`) | `index.php` (`Frontend\Utils\ContentSecurityPolicy`) |

**Regeln für Entwickler:** keine Inline-Handler (`onclick=` usw.); Bestätigungen über `data-confirm`, Auto-Submit über `data-autosubmit`, Neuladen über `data-reload` (`assets/js/admin-ui.js`); Inline-`<script>` nur mit
`nonce="<?= \App\Utils\ContentSecurityPolicy::nonce() ?>"`. `ContentSecurityPolicyTest` prüft das für alle Seiten in `backend/public` und `backend/inc`. Neue 2FA-Seiten (PLAN-3.1.2) folgen derselben Regel (WebAuthn-Skript als Datei oder mit Nonce).

**Betrieb:** `CSP_MODE=enforce` (Standard), `report-only` (nur Meldungen in der Browser-Konsole, zum Diagnostizieren nach einem Update) oder `off`. Die Vorschau im Formular-Editor sendet ihre eigene, strengere Richtlinie (Sandbox mit Nonce).
Die **Live-Vorschau** (3.2) nutzt denselben Rahmen; der ungespeicherte Text kommt per `postMessage` aus dem Editor. Das Vorschaufenster lässt jeden Text zuerst vom Server prüfen (`form_preview_check.php`: CSRF-Token, `SurveyValidator`, eigenes Rate-Limit, speichert nichts) und gibt nur genau den geprüften Text an den Rahmen weiter. Nachrichten haben ein festes Format mit Protokollname und Version; das Fenster nimmt sie nur vom Editor (`window.opener`, gleiche Herkunft) und vom eigenen Rahmen an, der Editor nur von einem Fenster, das er geöffnet hat, der Rahmen nur von seinem Elternfenster. Der Rahmen meldet zurück nur Art und Name eines Elements.
Das **WordPress-Plugin** sendet keine CSP: Die Seite gehört WordPress (Theme, Sicherheits-Plugins). Wer dort eine CSP setzt, muss die Nonce-Skripte des Plugins berücksichtigen.
Zusätzliche Header am Webserver gelten **gemeinsam** mit denen der Anwendung (die strengere gewinnt): keine zweite CSP in Apache oder Nginx setzen.

## Signierte API: Signaturformat 2 (3.1.2)

Das Frontend signiert jede Anfrage an `submit.php`, `upload.php` und `forms.php` mit dem Tenant-Secret. Format 2 (Header `X-Timestamp`, `X-Nonce`, `X-Signature`) schließt die Lücken des alten Formats:

| Eigenschaft | Format 1 (bis 3.1.1) | Format 2 |
|---|---|---|
| Replay | möglich, beliebig oft und beliebig spät | Zeitstempel höchstens `API_SIGNATURE_MAX_SKEW` (300 s) alt, Nonce nur einmal (`ReplayGuard`, `cache/replay/`) |
| Zweck | Signatur eines Endpunkts war nur durch die Form des Inhalts abgegrenzt | Zweck (`submit`, `upload`, `forms`) steckt in der Signatur |
| Upload-Inhalt | nicht signiert: gleicher Dateiname, anderer Inhalt | SHA-256 der Datei ist Teil der Signatur |

Der Aufbau steht in `HmacValidator::canonicalV2()` (Backend) und `BackendApiClient::signatureHeaders()` (Frontend); `SignatureVerifier` prüft Format, Frische und Wiederholung. Ein Request mit v2-Headern und falscher Signatur wird nie auf Format 1 zurückgestuft.

**Modus:** `API_SIGNATURE_MODE=strict` (Standard seit 3.2.0) nimmt nur Format 2 an. `compat` (Standard in 3.1.2) nimmt beide Formate an und protokolliert Format 1 höchstens einmal pro Stunde und Tenant als `api_legacy_signature` im Audit-Log; es bleibt als Übergang für Frontends, die noch nicht aktualisiert sind. Reihenfolge beim Update auf 3.2.0: **vor** dem Backend-Update im Audit-Log nach `api_legacy_signature` suchen; gibt es Treffer, zuerst die betroffenen Frontends und Plugins aktualisieren oder `compat` ausdrücklich setzen. Ein Request im Format 1 an ein `strict`-Backend endet mit 401. Ein Frontend mit Format 2 an einem älteren Backend scheitert mit 401; `API_SIGNATURE_VERSION=1` im Frontend ist der Notausstieg.

**Voraussetzung:** Die Uhren von Frontend- und Backend-Server dürfen um höchstens 5 Minuten abweichen (NTP). Bei Abweichung steht `API signature rejected (…): timestamp_skew` im Fehlerlog des Backends.

Der Replay-Schutz ist dateibasiert (ein Backend-Server) wie das Rate-Limit. Das Transportproblem (HTTPS zwischen Frontend und Backend) bleibt Pflicht: Die Signatur schützt nicht vor dem Mitlesen.

## Unterschrift per Smartphone (3.2.0a)

Ablauf und Entscheidungen: [PLAN-3.2.0a.md](plans/PLAN-3.2.0a.md), Datenfluss: [architektur.md](architektur.md#unterschrift-per-smartphone-320a).

| Schutz | Umsetzung |
|---|---|
| Zwei getrennte Geheimnisse | Das **Schreib-Token** steht im QR-Code und erlaubt nur `info` und ein `submit`; der **Lese-Schlüssel** bleibt im Browser am Rechner und erlaubt nur `poll`. Wer den QR-Code abfotografiert, kann nichts mitlesen. Beide 256 Bit aus `random_bytes()`, in der Datenbank nur als SHA-256, Vergleich mit `hash_equals()`; Sitzungs-ID zufällig (128 Bit) |
| Token nicht in Logs | Das Schreib-Token steht im URL-Fragment (`#s=…&t=…`): weder in Access-Logs noch im `Referer`; die Handy-Seite sendet es im Body und hat `Referrer-Policy: no-referrer` |
| Einmalig und kurzlebig | 10 Minuten ab Erzeugen; `submit` per bedingtem `UPDATE` nur einmal; das PNG wird genau einmal abgeholt (bedingtes `DELETE`), danach ist die Sitzung weg |
| Kein Fremdbild unbemerkt im Formular | Der Rechner zeigt „Smartphone verbunden“ ab dem Scan und das Bild als Vorschau; erst **Übernehmen** setzt den Feldwert |
| Bindung an den Tenant | Jede Abfrage nach `tenant_id` gefiltert; ein Token eines anderen Tenants ist ungültig. Fehlversuche (unbekannte Sitzung, falsches Token) protokolliert das Audit-Log als `signature_handoff_rejected`, abgelaufene Codes nicht |
| Bildprüfung | nur `data:image/png;base64,…`, höchstens 200 000 Zeichen, PNG-Signatur und -Maße geprüft; mit GD dekodiert und neu kodiert (entfernt Metadaten und angehängte Daten). Vom Smartphone kommt das PNG seit 3.2.1 als Multipart-Datei (eine WAF sperrt Data-URIs im Body), `SignatureRelay::multipartInput()` macht daraus die Data-URI |
| Kein anonymer Bildspeicher | Rate-Limit je Besucher (`X-Ondisos-Client`) und Aktion (`create` 10 je 10 Minuten, `poll` 60, `info`/`submit` 30 je Minute), höchstens 200 offene Sitzungen je Tenant |
| QR-Code zeigt nie auf fremde Adressen | Die Adresse der Handy-Seite setzt der Server (`SignatureRelay`), nie der Browser; das Backend nimmt nur absolute http(s)-URLs ohne Fragment und Zugangsdaten |
| CSRF | `create` und `poll` brauchen CSRF-Token bzw. WordPress-Nonce; `info` und `submit` sind durch das Schreib-Token berechtigt |
| Signatur | eigener Zweck `signature`, **nur Format 2**, auch bei `API_SIGNATURE_MODE=compat` |
| Handy-Seite | CSP wie die Formularseite (auch im Plugin: die Seite gehört dem Plugin, nicht dem Theme), `noindex`, keine personenbezogenen Daten; Farben aus der Sitzung nur als geprüfte Farbangaben |

## Bewusst akzeptierte Restrisiken

Ergebnis des Audits vom Oktober 2026 (Punkte ohne Codeänderung):

| Thema | Einordnung |
|---|---|
| Betrieb ohne Login (Modell A, `AUTH_ENABLED=false`) | Jeder, der die Oberfläche erreicht, hat alle Rechte, das Audit-Log nennt keinen Benutzer, und die Empfänger-Adresse der Benachrichtigungen ist änderbar. Zulässig **nur in der Verwaltungs-DMZ**: Die Oberfläche erreichen allein Sekretariat und erweiterte Schulleitung, der Frontend-Server nur den API-Port, Schüler-, Lehrer- und Gästenetz gar nichts; sonst ist Login Pflicht. Siehe [Betriebsmodell](../betreiber/betriebsmodell.md#verwaltungsoberfläche-verwaltungs-dmz-oder-login). Seit 3.1.2 begrenzt `PLATFORM_ADMIN_ALLOWED_NETWORKS` den Betrieb ohne Login zusätzlich in der Anwendung. |
| `GET /api/form-config.php` ohne Signatur | liefert u. a. `notify_email`; die Antworten 401/404 verraten, ob ein Tenant-Slug existiert. Keine Geheimnisse in `config_json`. |
| WordPress-Plugin: Tenant-Secret in `wp_options` | Das Secret liegt im Klartext in der WordPress-Datenbank (die Oberfläche zeigt es nie wieder an). Wer Code in WordPress ausführen oder die Datenbank lesen kann, kann Anmeldungen signieren: bei Verdacht das Secret im Backend erneuern. |
| Vorbefüllung per Link (`#prefill=…`) | Seit 3.2.0 stehen die Daten im **Fragment** der URL (base64url-JSON): Browser senden es nie an einen Server, es fehlt also in Access-Logs, Proxys und Referer, und die Formularseite entfernt es nach dem Einlesen aus der Adresszeile. Es bleibt: Wer den Link hat (Lesezeichen, Verlauf, weitergeleitete Mail), kann die Daten lesen; das ist der Zweck des Links. Deshalb keine sensiblen Felder in `prefill_fields`. Links von vor 3.2.0 (`?prefill=<base64>`) werden weiter gelesen, ihre Daten stehen aber wie bisher in den Logs. Übernommen werden nur Feldnamen der Survey. |
| PDF-Links (Token) | Der Link ist ein Bearer-Link: standardmäßig 30 Minuten gültig (`pdf.token_lifetime`, höchstens 24 Stunden), nicht einmalig, nicht widerrufbar. Wer ihn in einer E-Mail oder einem Log findet, kann das PDF laden. |
| Unterschrift per Smartphone: Link im QR-Code | Bis zum Ablauf (10 Minuten) oder zur ersten Unterschrift kann jeder, der den Link kennt, **eine** Unterschrift abliefern; übernommen wird sie nur nach Sichtprüfung am Rechner. Die Unterschrift bleibt eine einfache elektronische Signatur, egal auf welchem Gerät gezeichnet. |
| E-Mail über PHP `mail()` | keine SMTP-Authentifizierung und keine TLS-Kontrolle (SMTP ist geplant). |
| Keine Content-Security-Policy im WordPress-Plugin | Die Formularseite gehört WordPress; das Plugin setzt keine CSP (Verwaltungsoberfläche und Standalone-Formular haben seit 3.1.2 eine, siehe [oben](#content-security-policy-312)). |

Spätere Maßnahmen (Tenant-Isolierung, signierte API, Secret-Policy, Härtung des Formular-Editors) stehen im [Changelog](changelog.md).
