# Ondisos 3.2.2 — Vorschau im Editor, Sicherheitskorrektur im Plugin

Ein Zwischen-Release ohne Migration. Für **WordPress-Installationen mit 3.2.0 oder 3.2.1 ist das Update dringend empfohlen**:
Das Plugin hat Pflicht-Einwilligungen auf dem Server nicht geprüft ([unten](#sicherheit)).
Im Survey-Editor steht die Live-Vorschau jetzt direkt neben den Eigenschaften, und der Datei-Fallback für Surveys ist für 3.3 abgekündigt.
Upgrade von 3.2.1: [unten](#upgrade-von-321). Alle Änderungen im Einzelnen: [Changelog](../changelog.md#322).

## Sicherheit

- **WordPress-Plugin prüft Pflicht-Einwilligungen wieder auf dem Server.** Seit 3.2.0 lehnt Ondisos Anmeldungen ab, bei denen eine Pflicht-Einwilligung ohne Bedingung fehlt
  (Feldname beginnt mit `consent_`, z. B. die Datenschutz-Zustimmung). Im Plugin griff diese Prüfung nicht: Es verglich mit der Survey-Datei im Frontend statt mit der veröffentlichten Survey aus dem Backend,
  und ohne Datei (der Normalfall bei Formularen aus dem Backend) entfiel die Prüfung ganz. Im Browser erzwang das Formular die Felder weiterhin, eine von Hand gebaute Anfrage kam aber ohne Einwilligung durch.
  Das Standalone-Frontend war nicht betroffen.

## Ankündigung: Der Datei-Fallback entfällt mit 3.3

Liefert das Backend für ein Formular keine Survey (oder kein Theme), lesen Frontend und Plugin bis 3.2 noch die Datei in `frontend/surveys/`. Mit 3.3 entfällt das.
Ab 3.2.2 steht bei jedem solchen Rückgriff eine Warnung im PHP-Fehlerlog von Frontend bzw. WordPress (höchstens einmal je Formular und Aufruf, ohne Inhalte):

```text
SurveySource: DEPRECATED file fallback: survey of form "bs" (tenant "default") loaded from frontend/surveys/ …
```

Steht diese Zeile im Log, die Dateien vor dem Update auf 3.3 mit `import-surveys.php` ins Backend übernehmen ([MIGRATION-3.1.md](../../betreiber/MIGRATION-3.1.md#backend)).

## Neu

**Survey-Editor** (Anleitung: [SURVEYJS.md](../../redaktion/SURVEYJS.md#der-grafische-editor))
- Drei Reiter: **Vorschau**, **Struktur** und **JSON** (bisher *Grafisch* und *JSON*). In *Vorschau* steht links das Formular, wie Besucher es sehen, rechts die Eigenschaften des gewählten Elements;
  *Struktur* zeigt links den Aufbau als Baum. Der Editor öffnet in *Vorschau*, eine leere Survey in *Struktur* (mit den Vorlagen), nach einer Prüfung mit Fehlern in *JSON*. Nach der Wahl einer Vorlage wechselt er in *Vorschau*.
- Ein **Klick in die Vorschau wählt das Element** und zeigt seine Eigenschaften. Der Schalter **Testen** füllt das Formular stattdessen aus wie Besucher; Auswählen geht dann mit Alt + Klick.
  (Im bisherigen Vorschaufenster war es umgekehrt: Der Schalter hieß *Auswählen*.)
- Ein **Anfasser zwischen den Spalten** verschiebt die Grenze (ziehen oder Pfeiltasten, Doppelklick stellt die Vorgabe wieder her). Vorschau und Struktur merken sich ihre Breite getrennt im Browser.
- Die Vorschau im **eigenen Fenster** gibt es weiter, etwa für einen zweiten Bildschirm: Knopf *Eigenes Fenster ↗* (im Reiter *Vorschau*) bzw. *Live-Vorschau ↗* (in den anderen Reitern).
- Beim Öffnen ist **nichts ausgewählt**; rechts steht ein Hinweis, wofür die Eigenschaftsseite da ist.
- **Suchen und Ersetzen** im JSON (und im Theme-Editor) mit Strg/⌘ + F oder dem Knopf *Suchen*; die Suche des Browsers fand nur die sichtbaren Zeilen.
- Die Seite ist in allen Reitern gleich breit, die Reiter springen beim Wechsel nicht mehr.

**Anmeldeliste** ([Sekretariat](../../sekretariat/README.md#2-sehen-was-neu-ist))
- Der Spalten-Wähler blendet auch Standardspalten aus (Version, Name, E-Mail, Status, Datum). Er erscheint bei jedem gewählten Formular, auch ohne Survey im Backend.

## Korrekturen

- Formulare ohne veröffentlichte Survey trugen die Badge **„Datei im Frontend“**, auch wenn es keine Datei gab (etwa bei neuen Formularen mit Entwurf). Sie heißt jetzt **„Nicht veröffentlicht“**:
  Das Backend kann nicht sehen, ob im Frontend eine Datei liegt.
- **WordPress-Plugin doppelt installiert** (z. B. ZIP-Installation und ein Symlink auf einen Git-Checkout): Die zweite Kopie bleibt unbenutzt, statt beim Aktivieren mit „Cannot redeclare function“ abzubrechen.
  Administratoren sehen einen Hinweis mit beiden Ordnern. Einen Symlink nicht über „Löschen“ in WordPress entfernen, das löscht den Inhalt des Ziels.

## Upgrade von 3.2.1

Keine Migration und keine neue Einstellung. Die Reihenfolge ist beliebig; vorher sichern wie immer ([betrieb.md](../../betreiber/betrieb.md#sicherung-und-wiederherstellung)).

1. **Backend:** wie in [betrieb.md](../../betreiber/betrieb.md#docker) (`git checkout v3.2.2`, `docker compose build --pull backend`, `docker compose up -d backend`); ohne Docker Dateien aktualisieren und Apache bzw. PHP-FPM neu laden.
2. **WordPress-Plugin:** über *Plugins* bzw. *Dashboard → Aktualisierungen* (ab 3.2.1 meldet WordPress das Update selbst) oder mit dem Plugin-ZIP 3.2.2.
3. **Standalone-Frontend:** `git checkout v3.2.2` (bzw. `git pull`), sonst nichts ([Standalone-Frontend](../../schul-it/standalone-frontend.md)).
4. Danach im PHP-Fehlerlog von Frontend bzw. WordPress nach `DEPRECATED file fallback` suchen und betroffene Surveys importieren (siehe [oben](#ankündigung-der-datei-fallback-entfällt-mit-33)).

Rückfall: `git checkout v3.2.1` und neu bauen, im WordPress das Plugin-ZIP 3.2.1. Damit kehrt aber die Lücke bei den Einwilligungen im Plugin zurück.
