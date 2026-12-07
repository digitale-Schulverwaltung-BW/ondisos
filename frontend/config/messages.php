<?php
declare(strict_types=1);

/**
 * Frontend Standard Messages
 *
 * These are the default messages for the public-facing frontend.
 * DO NOT modify this file directly for local customizations.
 *
 * For site-specific overrides, create a messages.local.php file
 * (see messages.example.php for template).
 */

return [
    /**
     * Error Messages
     */
    'errors' => [
        'csrf_load_failed' => 'Sicherheitstoken konnte nicht geladen werden',
        'csrf_invalid' => 'Ungültiges Sicherheitstoken. Bitte laden Sie die Seite neu.',
        'form_load_failed' => 'Formular konnte nicht geladen werden. Bitte laden Sie die Seite neu.',
        'submission_failed' => 'Fehler beim Senden der Anmeldung. Bitte versuchen Sie es erneut. {{contact}}',
        'generic_error' => 'Ein Fehler ist aufgetreten. {{contact}}',
        'data_processing_failed' => 'Fehler beim Verarbeiten der Daten',
        'try_again_or_contact' => 'Bitte versuchen Sie es erneut oder kontaktieren Sie uns direkt.',
        'unknown_form' => 'Unbekanntes Formular',
        'form_not_configured' => 'Formular ist nicht konfiguriert',
        'form_unavailable' => 'Dieses Formular ist derzeit nicht verfügbar. {{contact}}',
        'invalid_data' => 'Ungültige Daten übermittelt',
        'required_field_missing' => 'Erforderliches Feld fehlt: {{field}}',

        // File Upload Errors
        'file_too_large' => 'Datei zu groß (max {{maxSize}}MB)',
        'file_type_not_allowed' => 'Dateityp nicht erlaubt: {{extension}}',
        'upload_failed' => 'Upload fehlgeschlagen. {{contact}}',

        // Backend API Errors
        'backend_unreachable' => 'Backend-Server nicht erreichbar. {{contact}}',
        'backend_unavailable' => 'Backend-Server nicht erreichbar. {{contact}}',
        'backend_error' => 'Fehler beim Speichern der Daten. {{contact}}',
        'timeout' => 'Zeitüberschreitung. Bitte versuchen Sie es erneut.',

        // PDF Download Errors
        'pdf' => [
            'missing_token' => 'Fehlender Download-Token',
            'invalid_token_format' => 'Ungültiges Token-Format',
            'invalid_token' => 'Ungültiger oder abgelaufener Download-Link',
            'invalid_request' => 'Ungültige Anfrage',
            'not_found' => 'Anmeldung nicht gefunden',
            'rate_limited' => 'Zu viele Downloads in kurzer Zeit. Bitte versuchen Sie es in einigen Minuten erneut.',
            'download_failed' => 'PDF-Download fehlgeschlagen',
            'download_failed_title' => 'PDF-Download nicht möglich',
            'download_failed_hint' => 'Der Download-Link ist möglicherweise abgelaufen oder ungültig. Links sind in der Regel 30 Minuten gültig.',
        ],
        'unexpected_error' => 'Ein unerwarteter Fehler ist aufgetreten. {{contact}}',
    ],

    /**
     * Success Messages
     */
    'success' => [
        'submission_complete' => 'Vielen Dank! Ihre Anmeldung wurde erfolgreich übermittelt.',
        'link_copied' => 'Link kopiert!',
        'file_uploaded' => 'Datei erfolgreich hochgeladen',
    ],

    /**
     * UI Labels and Text
     */
    'ui' => [
        // PDF Download Box
        'pdf_download_title' => 'Bestätigung herunterladen',
        'pdf_download_description' => 'Laden Sie Ihre Anmeldebestätigung als PDF herunter.',
        'pdf_download_expires' => 'Link gültig für {{minutes}} Minuten',

        // iCal Download Box
        'ical_download_title' => 'Termin herunterladen',
        'ical_download_description' => 'Tragen Sie den Termin in Ihren Kalender ein.',

        // Prefill Link Box
        'prefill_link_title' => '🔗 Weitere Anmeldungen?',
        'prefill_link_description' => 'Nutzen Sie diesen Link, um weitere Azubis mit den gleichen Firmendaten anzumelden',
        'prefill_link_bookmark' => '(Sie können diesen Link auch in Ihren Bookmarks abspeichern!)',
        'copy_to_clipboard' => '📋 In Zwischenablage kopieren',

        // General UI
        'warning' => '⚠️ Hinweis:',
        'info' => 'ℹ️ Information:',
        'loading' => 'Lädt...',
        'please_wait' => 'Bitte warten...',
        'submitting' => 'Wird gesendet...',

        // Form Labels
        'required' => 'Pflichtfeld',
        'optional' => 'Optional',
        'choose_file' => 'Datei wählen',
        'no_file_chosen' => 'Keine Datei gewählt',
        'remove_file' => 'Datei entfernen',

        // Buttons
        'submit' => 'Absenden',
        'cancel' => 'Abbrechen',
        'back' => 'Zurück',
        'next' => 'Weiter',
        'finish' => 'Abschließen',
    ],

    /**
     * Signature on a smartphone (3.2.0a): phone page (sign.php) and dialog on the computer
     */
    'signature' => [
        // Phone page
        'page_title' => 'Unterschrift',
        'for_field' => 'Unterschrift für: {{field}}',
        'valid_for' => 'Gültig noch {{time}}',
        'rotate_hint' => 'Für mehr Platz das Gerät quer drehen.',
        'pad_placeholder' => 'Hier unterschreiben',
        'landscape_button' => 'Querformat (Vollbild)',
        'send' => 'Unterschrift senden',
        'sending' => 'Wird gesendet …',
        'done_title' => 'Unterschrift übertragen',
        'done_text' => 'Sie können zum Rechner zurückkehren und die Unterschrift dort übernehmen.',
        'empty' => 'Bitte unterschreiben Sie im Feld.',
        'loading' => 'Lädt …',
        'error_expired' => 'Dieser Code ist abgelaufen. Bitte erzeugen Sie am Rechner einen neuen QR-Code und scannen Sie ihn erneut.',
        'error_used' => 'Für diesen Code wurde schon eine Unterschrift gesendet. Für eine neue Unterschrift erzeugen Sie am Rechner einen neuen QR-Code.',
        'error_invalid' => 'Dieser Link ist ungültig. Bitte scannen Sie den QR-Code am Rechner erneut.',
        'error_bad_image' => 'Die Unterschrift konnte nicht übertragen werden. Bitte versuchen Sie es erneut.',
        'error_rate_limit' => 'Zu viele Versuche. Bitte warten Sie einen Moment.',
        'error_unavailable' => 'Der Dienst ist gerade nicht erreichbar. Bitte versuchen Sie es gleich noch einmal.',
        'error_csrf' => 'Die Seite ist veraltet. Bitte laden Sie sie neu; Ihre Eingaben müssen Sie danach erneut machen.',

        // Dialog on the computer
        'button' => 'Auf dem Smartphone unterschreiben',
        'dialog_title' => 'Auf dem Smartphone unterschreiben',
        'dialog_scan' => 'Scannen Sie den QR-Code mit der Kamera Ihres Smartphones oder Tablets und unterschreiben Sie dort.',
        'dialog_link' => 'Scannen klappt nicht? Link öffnen oder kopieren:',
        'dialog_open' => 'Link öffnen',
        'dialog_copy' => 'Link kopieren',
        'dialog_connected' => 'Smartphone verbunden, bitte dort unterschreiben.',
        'dialog_expired' => 'Der QR-Code ist abgelaufen.',
        'dialog_new_code' => 'Neuen Code erzeugen',
        'dialog_preview' => 'Diese Unterschrift ist angekommen:',
        'dialog_accept' => 'Übernehmen',
        'dialog_discard' => 'Verwerfen',
        'dialog_close' => 'Schließen',
        'dialog_disabled' => 'Unterschrift per Smartphone ist für dieses Formular nicht freigeschaltet.',
    ],

    /**
     * HTML Templates
     * These contain HTML markup with placeholders
     */
    'templates' => [
        // Prefill Link Box
        'prefill_link_box' => '<div style="margin-top: 20px; padding: 15px; background: #e3f2fd; border-radius: 4px; border-left: 4px solid #2196f3;">
            <strong style="display: block; margin-bottom: 8px; color: #1976d2;">{{title}}</strong>
            <p style="margin-bottom: 10px; line-height: 1.5;">{{description}}<br><em style="color: #666;">{{bookmark_hint}}</em></p>
            <input type="text" value="{{link}}" readonly onclick="this.select()"
                style="width: 90%; padding: 8px; margin-bottom: 10px; font-family: monospace; font-size: 12px; border: 1px solid #ccc; border-radius: 3px;">
            <button type="button" onclick="navigator.clipboard.writeText(\'{{link}}\').then(() => alert(\'{{copy_success}}\'))"
                style="margin: auto auto; padding: 8px 16px; background: #2196f3; color: white; border: none; border-radius: 3px; cursor: pointer;">
                {{copy_button}}
            </button>
        </div>',

        // Error Box
        'error_box' => '<div style="padding: 15px; background: #ffebee; border-radius: 4px; border-left: 4px solid #f44336; margin: 15px 0;">
            <strong style="display: block; margin-bottom: 8px; color: #c62828;">{{title}}</strong>
            <p style="margin: 0; color: #666;">{{message}}</p>
        </div>',

        // Success Box
        'success_box' => '<div style="padding: 15px; background: #e8f5e9; border-radius: 4px; border-left: 4px solid #4caf50; margin: 15px 0;">
            <strong style="display: block; margin-bottom: 8px; color: #2e7d32;">{{title}}</strong>
            <p style="margin: 0; color: #666;">{{message}}</p>
        </div>',
    ],

    /**
     * Email Templates
     */
    'email' => [
        // Subject Lines
        'subject_new_anmeldung' => 'Neue Anmeldung: {{formKey}}',
        'subject_with_name' => ' - {{name}}',

        // Email Body
        'body_intro' => 'Es wurde eine neue Anmeldung übermittelt:',
        'body_footer' => "\n\n---\nDiese E-Mail wurde automatisch vom Schulanmeldungs-System generiert.",

        // Field Labels
        'field_formular' => 'Formular',
        'field_name' => 'Name',
        'field_email' => 'E-Mail',
        'field_submitted_at' => 'Eingereicht am',
        'field_data' => 'Daten',
    ],

    /**
     * Validation Messages
     */
    'validation' => [
        'required' => 'Dieses Feld ist erforderlich',
        'email_invalid' => 'Bitte geben Sie eine gültige E-Mail-Adresse ein',
        'min_length' => 'Mindestens {{min}} Zeichen erforderlich',
        'max_length' => 'Maximal {{max}} Zeichen erlaubt',
        'pattern_mismatch' => 'Ungültiges Format',
        'file_required' => 'Bitte wählen Sie eine Datei',
        'consent_required' => 'Bitte akzeptieren Sie die Bedingungen',
        'signature_invalid' => 'Die Unterschrift konnte nicht übertragen werden. Bitte unterschreiben Sie erneut.',
    ],

    /**
     * Submission stopped on the way (3.2.2): the answer was no ondisos JSON, e.g. the HTML page of a
     * WAF, Wordfence or proxy, or there was no answer. Shown instead of the "thank you" page, with
     * "Erneut senden" and "Angaben ändern". Placeholders in "technical": {{detail}} (HTTP status), {{time}}.
     * Defaults also in survey-handler-base.js (SUBMIT_TEXTS).
     */
    'submit' => [
        'failed_title' => 'Ihre Anmeldung wurde nicht übertragen',
        'blocked' => 'Ein Sicherheitsfilter der Schule hat die Übermittlung abgewiesen. Ihre Angaben sind noch nicht bei uns angekommen.',
        'blocked_hint' => 'Haben Sie Dateien angehängt? Gehen Sie mit „Angaben ändern“ zurück und versuchen Sie es mit einer anderen Datei, zum Beispiel einem PDF ohne Passwortschutz oder einem Foto des Dokuments.',
        'too_large' => 'Die angehängten Dateien sind zusammen zu groß. Ihre Angaben sind noch nicht bei uns angekommen.',
        'too_large_hint' => 'Gehen Sie mit „Angaben ändern“ zurück und hängen Sie kleinere Dateien an (zum Beispiel Fotos oder Scans in geringerer Auflösung).',
        'unreachable' => 'Der Server der Schule ist gerade nicht erreichbar. Ihre Angaben sind möglicherweise nicht bei uns angekommen.',
        'unreachable_hint' => 'Bitte versuchen Sie es in einigen Minuten erneut.',
        'offline' => 'Es besteht keine Verbindung zum Server. Ihre Angaben sind noch nicht bei uns angekommen.',
        'offline_hint' => 'Bitte prüfen Sie Ihre Internetverbindung und senden Sie erneut.',
        'unexpected' => 'Der Server hat unerwartet geantwortet. Ihre Angaben sind möglicherweise nicht bei uns angekommen.',
        'unexpected_hint' => '',
        'keep_open' => 'Bitte schließen Sie diese Seite nicht: Ihre Angaben sind nur hier im Browser gespeichert.',
        'retry' => 'Erneut senden',
        'retrying' => 'Wird gesendet …',
        'back' => 'Angaben ändern',
        'technical' => 'Technische Angabe für die Schule: {{detail}}, {{time}}',
        'no_connection' => 'keine Verbindung',
    ],

    /**
     * Contact Information
     * Override these in messages.local.php for site-specific contact info
     */
    'contact' => [
        'support_email' => '', // Leave empty, override in messages.local.php
        'support_text' => '',  // e.g., "Bei Problemen: sekretariat@example.com"
    ],

    /**
     * Form Configuration Messages
     */
    'forms' => [
        'bs' => [
            'title' => 'Anmeldung Berufsfachschule',
            'description' => 'Bitte füllen Sie das folgende Formular aus.',
        ],
        'bk' => [
            'title' => 'Anmeldung Berufskolleg',
            'description' => 'Bitte füllen Sie das folgende Formular aus.',
        ],
    ],

    /**
     * System Availability / Maintenance Messages
     * Shown when the backend is unreachable at form load time.
     */
    'maintenance' => [
        'unavailable_title'       => 'System nicht verfügbar',
        'unavailable_heading'     => 'System vorübergehend nicht erreichbar',
        'unavailable_description' => 'Der Anmeldeserver antwortet derzeit nicht.',
        'unavailable_hint'        => 'Bitte versuchen Sie es in wenigen Minuten erneut.',
    ],

    /**
     * API Error Messages
     */
    'api' => [
        'errors' => [
            'invalid_method' => 'Invalid request method',
            'no_data' => 'Keine Formulardaten empfangen',
        ],
    ],
];
