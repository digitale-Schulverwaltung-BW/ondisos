=== ondisos ===
Contributors: J. Seyfried
Tags: forms, survey, surveyjs, registration, anmeldung, Schule
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 8.1
Stable tag: 3.2.4
License: MIT
License URI: https://gitlab.hhs.karlsruhe.de/digitale-schulverwaltung/ondisos/-/blob/main/LICENSE

SurveyJS-based Schulanmeldungs-System with secure backend submission.

== Description ==

Ondisos ist ein leistungsstarkes Formular-Plugin basierend auf SurveyJS für WordPress. 
Es ermöglicht die Integration von komplexen Anmeldungs-Formularen mit Backend-Anbindung. 
Eine direkte ASV-Export-Funktion erleichtert die Übernahme direkt in die Schulverwaltungen 
von Bayern und BW.

**Features:**

* SurveyJS-Integration mit lokalen Fonts (DSGVO-konform)
* Multiple Formulare über Shortcode
* CSRF-Protection via WordPress Nonces
* File-Upload Support
* Prefill-Funktionalität für wiederholte Anmeldungen, etwa durch Ausbildungbetriebe
* Backend API Integration
* Clean MVC-Architektur
* Type-Safe PHP 8.1+

**Verwendung:**

Fügen Sie den Shortcode in eine Seite oder einen Beitrag ein:

`[ondisos form="bs"]`

Der Parameter `form` ist verpflichtend und muss einem Formular entsprechen, das im Backend für den konfigurierten Tenant angelegt ist.

**Verfügbare Formulare:**

Die Formular-Konfiguration liegt im Ondisos-Backend (pro Tenant) und wird vom Plugin von dort abgerufen.

**Einstellungen:**

Unter Einstellungen → Ondisos können Sie:

* Backend API URL konfigurieren
* Tenant-Slug und Tenant-API-Secret (schreibgeschützt) eintragen
* Absender-E-Mail-Adresse festlegen

== Installation ==

**Wichtig:** Das Plugin benötigt ein Ondisos-Backend ab Version 3.0.

**Ohne Shell (empfohlen):** Die Release-ZIP `ondisos-<version>.zip` (Download: https://gitlab.hhs.karlsruhe.de/digitale-schulverwaltung/ondisos/-/releases) enthält Plugin und Frontend-Code. Unter Plugins → Installieren → Plugin hochladen auswählen, installieren, aktivieren, danach die Zugangsdaten unter Einstellungen → Ondisos eintragen.

**Mit Shell (Git-Clone):** Das Plugin braucht dann den Frontend-Code des Ondisos-Repositories neben sich.

1. Repository klonen: `git clone https://github.com/digitale-Schulverwaltung-BW/ondisos.git /opt/ondisos`
2. Symlink im WordPress Plugins-Verzeichnis anlegen:
   `cd /var/www/wordpress/wp-content/plugins/`
   `ln -s /opt/ondisos/wordpress-plugin ondisos`
   (Docker/getrennte Verzeichnisse: zusätzlich `ondisos-frontend` → `/opt/ondisos/frontend`, siehe INSTALL-AUS-GIT.md)
3. Plugin aktivieren unter Plugins → Installierte Plugins
4. Einstellungen → Ondisos: Backend API URL, Tenant-Slug und Tenant-API-Secret eintragen

**Voraussetzungen:**

* PHP 8.1 oder höher, WordPress 5.8 oder höher
* Webserver muss Symlinks unterstützen (Apache: `Options +FollowSymLinks`)
* Ondisos-Backend 3.0+, vom WordPress-Server aus erreichbar

== Frequently Asked Questions ==

= Welche PHP-Version wird benötigt? =

Das Plugin erfordert mindestens PHP 8.1.

= Wie funktioniert die Symlink-Integration? =

Das Plugin ist als Symlink konzipiert, damit Updates via `git pull` automatisch in WordPress verfügbar sind, ohne Dateien kopieren zu müssen.

= Wo werden die Formulardaten gespeichert? =

Die Formulardaten werden nicht in der WordPress-Datenbank gespeichert, sondern signiert (HMAC mit dem Tenant-Secret) über eine Backend API an ein separates System übertragen.
Dieses Backend-System sollte nicht vom Internet aus erreichbar sein.

= Kann ich mehrere Formulare auf einer Seite verwenden? =

Ja, Sie können mehrere `[ondisos]` Shortcodes mit unterschiedlichen `form` Parametern auf einer Seite verwenden.

= Wie funktioniert die Prefill-Funktionalität? =

Nach erfolgreicher Submission wird ein Link generiert, der vorausgefüllte Formulardaten enthält. Die Daten stehen hinter `#prefill=` und gelangen nicht in die Logs des Webservers; Links älterer Versionen (`?prefill=`) funktionieren weiter. Dies ermöglicht schnelle Mehrfach-Anmeldungen mit ähnlichen Daten.
Welche Felder im Link enthalten sind, steht in der Formular-Konfiguration im Backend (`prefill_fields`; Vorlage: frontend/config/forms-config-dist.php).
Zusätzlich lässt sich jedes Feld per einfachem URL-Parameter vorbelegen, z. B. `?Klasse=5a`.

== Changelog ==

= 3.2.4 =
* Datenschutz: Das Plugin schickt IP-Adresse und User-Agent der Besucher nicht mehr mit der Anmeldung ans Backend (das Backend hat beides nie gespeichert)
* Anleitung: Das Backend hat ab 3.2.4 einen eigenen Port nur für die API (Standard 9081). Die Beispiele für die Backend API URL in INSTALL.md nennen ihn; Port 9080 funktioniert weiter

= 3.2.3 =
* Weist eine Firewall oder Sicherheits-Erweiterung (z. B. Wordfence) die Anmeldung ab oder ist der Server nicht erreichbar, sehen Besucher statt „Server-Fehler (HTTP 403)“ einen Hinweis: die Angaben sind noch nicht angekommen, was zu tun ist, Kontakt (contact.support_text) und Zeitpunkt mit HTTP-Status für die Suche im Log. „Erneut senden“ schickt dieselben Daten noch einmal, „Angaben ändern“ führt mit allen Antworten zurück ins Formular. Texte unter submit.* in messages.php, anpassbar in messages.local.php
* Anleitung: Abschnitt „Firewalls und Sicherheits-Erweiterungen“ in INSTALL.md, mit den Wordfence-Ausnahmen für bekannte Fehlalarme

= 3.2.2 =
* Sicherheit: Pflicht-Einwilligungen (Felder consent_*) werden beim Absenden wieder auf dem Server geprüft. In 3.2.0 und 3.2.1 lud das Plugin dafür nur die Konfiguration ohne Survey; ohne Survey-Datei im Frontend entfiel die Prüfung. Jetzt prüft es gegen die veröffentlichte Survey aus dem Backend
* Ein Formular, dessen Survey oder Theme noch aus einer Datei in frontend/surveys/ kommt, erzeugt eine Warnung im PHP-Fehlerlog („SurveySource: DEPRECATED file fallback …“). Der Datei-Fallback entfällt mit 3.3
* Eine zweite Kopie des Plugins (z. B. ZIP-Installation und Symlink auf einen Git-Checkout) bleibt unbenutzt statt mit „Cannot redeclare function“ abzubrechen; Administratoren sehen einen Hinweis mit beiden Ordnern

= 3.2.1 =
* Updates über WordPress: Das Plugin fragt GitLab nach der neuesten Release-Version (höchstens alle 12 Stunden), WordPress zeigt das Update unter Plugins und Dashboard → Aktualisierungen und installiert es auf Klick; Hinweis für Administratoren auf dem Dashboard. Abschalten mit define('ONDISOS_DISABLE_UPDATE_CHECK', true); in wp-config.php
* Unterschriften gehen als Datei an WordPress statt als data:image/png;base64 im Formularfeld: Eine Web Application Firewall mit OWASP Core Rule Set (Regeln 941130, 941170) blockte Anmeldungen mit Unterschrift mit HTTP 403, ebenso das Senden der Unterschrift vom Smartphone. Gespeichert wird die Unterschrift unverändert

= 3.2.0 =
* SurveyJS Form Library 3.2.0 statt 2.3.15: neue Standardoptik, Knöpfe und Meldungen des Formulars auf Deutsch (z. B. „Weiter“, „Bitte beantworten Sie diese Frage.“); das Plugin lädt survey-core.min.css statt defaultV2.fontless.min.css
* Unterschrift per Smartphone (nur wenn die Schule es im Backend einschaltet): Unterschriftsfelder zeigen einen QR-Code, unterschrieben wird auf dem Smartphone; Handy-Seite und Abgleich über admin-ajax.php (ondisos_sign, ondisos_sig), nur mit Nonce
* PDF-Bestätigung gegliedert: Das Plugin übermittelt zu jeder Frage Titel und Seite, das Backend setzt daraus Überschriften
* Fragen innerhalb von Auswahloptionen werden wie andere Fragen behandelt (PDF, E-Mail, Vorausfüllen, Uploads)

= 3.1.2 =
* Anfragen an das Backend werden im neuen Signaturformat 2 signiert (Zeitstempel, Nonce, Inhaltshash; bei Uploads Hash der Datei). Das Backend nimmt das alte Format in der Umstellungsphase weiter an
* Missbrauchsschutz: Honeypot-Feld im Formular, Rate-Limit je Besucher statt je Webserver, Nonce wird vor dem Formularschlüssel geprüft
* Content-Security-Policy-Unterstützung: das Formular-JavaScript braucht keine Inline-Handler mehr
* Fehlermeldung bei kaputtem Shortcode (z. B. fehlendes Anführungszeichen: `[ondisos form=""bs]`) nennt jetzt den empfangenen Text und den wahrscheinlichen Grund statt „form parameter is required“; ein ungültiger Formularschlüssel wird als solcher benannt

= 3.1.1 =
* Neue Einstellung „Vertrauenswürdige Proxys“ (Einstellungen → Ondisos): Nur von dort wird die Client-IP aus X-Forwarded-For übernommen; bisher wurden Client-IP-Header ungeprüft verwendet
* Die Überschrift „Verfügbare Formulare“ in den Einstellungen erscheint nur noch einmal
* Anleitung neu geordnet: Installation mit der fertigen ZIP (INSTALL.md) getrennt von der Installation aus Git (INSTALL-AUS-GIT.md)

= 3.1.0 =
* Die Versionsnummer folgt ab jetzt dem Ondisos-Release (Backend, Frontend und Plugin sind 3.1.0); frühere Plugin-Versionen waren 2.1.x
* Surveys und Themes kommen mit der Formular-Konfiguration vom Backend (ein Aufruf, ETag); Datei im Frontend bleibt Fallback
* Das Plugin merkt sich die letzte Fassung eines Formulars (wp-content/uploads/ondisos-cache) und zeigt sie weiter an, wenn das Backend kurz nicht erreichbar ist
* Verbindungsstatus: prüft per signierter Anfrage, ob das Tenant-API-Secret zum Tenant passt, und zeigt die Zahl der Formulare (bei 0 ein Hinweis)
* Survey und Theme werden sicher in die Seite eingebettet (kein Ausbrechen aus dem script-Element)

= 2.1.1 =
* Fehlermeldungen unterscheiden „Backend nicht erreichbar", „Tenant abgelehnt" und „Formular unbekannt" (Administratoren sehen die Ursache, Besucher eine neutrale Meldung)
* Einstellungsseite: Verbindungsstatus (Backend, Tenant, Secret) und Warnung beim Speichern einer nicht erreichbaren Backend-URL; Hinweis auf „localhost" im Docker-Container

= 2.1.0 =
* Formular-Konfiguration wird vom Backend geladen (pro Tenant)
* Anfragen ans Backend werden mit dem Tenant-Secret signiert
* Neue Einstellungen: Tenant-Slug, Tenant-API-Secret
* Prefill über einfache URL-Parameter, dynamische Platzhalter (`placeholderExpression`)

== Upgrade Notice ==

= 3.2.4 =
Keine Konfigurationsänderung nötig; Backend und Plugin können in beliebiger Reihenfolge aktualisiert werden. Wer die Backend API URL auf den neuen API-Port 9081 umstellt, aktualisiert zuerst das Backend auf 3.2.4 (siehe docs/betreiber/MIGRATION-3.2.4.md im Ondisos-Repository).

= 3.2.3 =
Verständlicher Hinweis mit „Erneut senden“, wenn eine Firewall die Anmeldung abweist; die Angaben gehen dabei nicht mehr verloren. Keine Konfigurationsänderung nötig; Backend und Plugin können in beliebiger Reihenfolge aktualisiert werden.

= 3.2.2 =
Sicherheitsupdate, für alle Installationen mit 3.2.0 oder 3.2.1 empfohlen: Pflicht-Einwilligungen werden wieder auf dem Server geprüft. Keine Konfigurationsänderung nötig; Backend und Plugin können in beliebiger Reihenfolge aktualisiert werden.

= 3.2.1 =
Behebt HTTP 403 beim Absenden von Formularen mit Unterschrift hinter einer Web Application Firewall. Ab dieser Version meldet WordPress neue Plugin-Versionen selbst und installiert sie auf Klick. Backend und Plugin können in beliebiger Reihenfolge aktualisiert werden.

= 3.2.0 =
Zuerst das Backend auf 3.2.0 aktualisieren, danach das Plugin. Das Backend nimmt ab 3.2.0 nur noch Signaturformat 2 an; die Umgebungsvariable API_SIGNATURE_VERSION=1 (Notausstieg aus 3.1.2) entfernen. Steht ein Reverse-Proxy vor WordPress, unter „Vertrauenswürdige Proxys“ eintragen, sonst teilen sich alle Besucher das Limit für QR-Codes der Unterschrift per Smartphone. Siehe docs/betreiber/MIGRATION-3.2.md im Ondisos-Repository.

= 3.1.2 =
Zuerst das Backend auf 3.1.2 aktualisieren, danach das Plugin. Die Uhren von WordPress-Server und Backend dürfen höchstens 5 Minuten voneinander abweichen (Signaturformat 2). Notausstieg gegen ein älteres Backend: Umgebungsvariable API_SIGNATURE_VERSION=1 (siehe docs/entwicklung/sicherheit.md im Ondisos-Repository).

= 3.1.1 =
Keine Konfigurationsänderung nötig. Steht ein Reverse-Proxy vor WordPress, dessen Adresse unter Einstellungen → Ondisos → „Vertrauenswürdige Proxys“ eintragen; ohne Eintrag wird X-Forwarded-For ignoriert.

= 3.1.0 =
Läuft mit Backend 3.0 und 3.1; die neuen Funktionen (Surveys aus dem Backend, Statuszeilen) brauchen Backend 3.1. Der Cache liegt in wp-content/uploads und muss beschreibbar sein (ohne Schreibrecht arbeitet das Plugin ohne Cache). Siehe docs/betreiber/MIGRATION-3.1.md im Ondisos-Repository.

= 2.1.1 =
Nur Diagnose-Verbesserungen, keine Konfigurationsänderung nötig.

= 2.1.0 =
Benötigt ein Ondisos-Backend ab 3.0. Nach dem Update Tenant-Slug und Tenant-API-Secret unter Einstellungen → Ondisos eintragen (siehe docs/betreiber/MIGRATION-3.0.md im Ondisos-Repository).

== Developer Notes ==

**Architecture:**

Das Plugin verwendet eine Clean MVC-Architektur mit Service Layer:

* `Ondisos\*` - WordPress Plugin Namespace
* `Frontend\*` - Shared Frontend Services (wiederverwendet)

**Hooks:**

* `ondisos_enqueue_assets` - Wird beim Rendern des Shortcodes aufgerufen

**AJAX Endpoints:**

* `wp_ajax_ondisos_submit` / `wp_ajax_nopriv_ondisos_submit` - Form submission
* `wp_ajax_ondisos_pdf_download` / `wp_ajax_nopriv_ondisos_pdf_download` - PDF-Proxy
* `wp_ajax_ondisos_ical` / `wp_ajax_nopriv_ondisos_ical` - iCal-Download
* `wp_ajax_ondisos_sig` / `wp_ajax_nopriv_ondisos_sig` - Unterschrift per Smartphone: Relay zum Backend
* `wp_ajax_ondisos_sign` / `wp_ajax_nopriv_ondisos_sign` - Unterschrift per Smartphone: Seite für das Smartphone

**File Structure:**

```
wordpress-plugin/
├── ondisos.php             # Main plugin file
├── includes/
│   ├── class-plugin.php
│   ├── class-autoloader.php
│   ├── class-shortcode.php
│   ├── class-form-config-loader.php
│   ├── class-ajax-handler.php
│   ├── class-pdf-proxy.php
│   ├── class-assets.php
│   └── class-settings.php
└── assets/
    ├── js/
    │   └── survey-handler-wp.js
    └── css/
        └── ondisos.css
```

**Git Updates:**

```bash
cd /opt/ondisos/
git pull
# Changes sind sofort in WordPress verfügbar
```

== Support ==

Für Support und Bug-Reports besuchen Sie:
https://github.com/digitale-Schulverwaltung-BW/ondisos oder
https://codeberg.org/digitale-Schulverwaltung-BW/ondisos

