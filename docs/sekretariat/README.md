# Handreichung für das Sekretariat

Diese Anleitung ist für alle, die in der Schule die **eingehenden Anmeldungen** bearbeiten: nachsehen, was neu ist,
einzelne Anmeldungen ausdrucken, Daten als Excel-Datei herunterladen und in die Schulverwaltung (ASV-BW) übernehmen.
Technische Kenntnisse brauchen Sie dafür nicht.

**Was Sie von Ihrer IT bzw. vom Betreiber brauchen:** die Adresse des Backends, Ihren Benutzernamen und Ihr Passwort.
Das Backend ist in der Regel nur im Schulnetz oder über das Netz des Schulträgers erreichbar.

**Hilfe in der Oberfläche:** Oben rechts steht ein **?**. Es öffnet die Anleitung zur Seite, auf der Sie gerade sind (auf der Anmeldeliste u. a. auch die Anleitung zum Import in ASV-BW, [ASV.md](ASV.md)).

---

## 1. Anmelden

1. Öffnen Sie die Adresse des Backends im Browser.
2. Tragen Sie **Benutzername** und **Passwort** ein und klicken Sie auf **Anmelden**.
3. Ist für Ihr Konto die **Zwei-Faktor-Anmeldung** eingerichtet, fragt das System danach nach einem **6-stelligen Code** aus Ihrer Authenticator-App auf dem Handy (alternativ nach einem Ihrer Recovery-Codes). Der Code ändert sich alle 30 Sekunden und gilt nur einmal.
   Haben Sie sich eben erst abgemeldet und wieder angemeldet, warten Sie auf den nächsten Code.
4. Sie landen auf der Seite **Anmeldungen**. Mit **Abmelden** oben rechts beenden Sie die Sitzung.
   Nach längerer Untätigkeit (Standard: 1 Stunde) werden Sie automatisch abgemeldet und müssen sich neu anmelden.

**Mein Konto:** Der Menüpunkt oben rechts zeigt, ob die Zwei-Faktor-Anmeldung aktiv ist, und führt durch die Einrichtung (QR-Code mit der Authenticator-App scannen, Code eingeben, **Recovery-Codes ausdrucken oder speichern und getrennt vom Handy aufbewahren**). Die Einrichtung ist freiwillig, sofern Ihre IT sie nicht vorschreibt; sie schützt die personenbezogenen Daten in den Anmeldungen deutlich besser. Neue Recovery-Codes und das Entfernen verlangen Ihr Passwort.
Ist die Einrichtung für Ihr Konto vorgeschrieben, erscheint nach der Anmeldung ein Hinweis „Zwei-Faktor-Anmeldung einrichten“. Sie können zunächst noch einige Male „später“ wählen (die Zahl steht im Hinweis); danach führt die Anmeldung immer zuerst durch die Einrichtung.

Die Menüpunkte **Formulare** und **Tenants** brauchen Sie für die tägliche Arbeit nicht (sie sind für Formularpflege und Einrichtung gedacht).

## 2. Sehen, was neu ist

Die Seite **Anmeldungen** zeigt alle eingegangenen Anmeldungen, die neuesten oben.

![Übersicht der Anmeldungen](../img/backend-uebersicht.png)

- **Status** (farbiges Etikett): *Neu* · *Exportiert* · *In Bearbeitung* · *Akzeptiert* · *Abgelehnt* · *Archiviert*.
  Jede Anmeldung beginnt als *Neu*.
- **Filtern:** Über die Auswahl **Alle Formulare** wählen Sie ein einzelnes Formular, in der Spalte **Status** nur einen Status
  (z. B. *Neu*). In den Feldern unter **Name** und **E-Mail** können Sie nach Namen suchen.
- **Sortieren:** Klick auf eine Spaltenüberschrift mit Pfeil (Name, E-Mail, Status, Datum).
- **Weitere Spalten:** Ist ein einzelnes Formular gewählt, öffnet die Schaltfläche **Spalten** rechts in der Kopfzeile eine Liste
  der Formularfelder. Kreuzen Sie bis zu acht Felder an (z. B. *Vollzeit oder Teilzeit*) und klicken Sie auf **Übernehmen**.
  Auswahlfelder zeigen den Text der Auswahl, Ja/Nein-Felder *Ja* oder *Nein*. Diese Spalten lassen sich ebenfalls sortieren (leere Angaben stehen
  immer unten), Auswahlfelder auch filtern. Ihre Spaltenwahl gilt je Formular, bis Sie sich abmelden. Uploads, Unterschriften und Tabellenfragen
  stehen nicht zur Wahl; Formulare, deren Survey nur als Datei im Frontend liegt, bieten keine Spalten.
- **Spalten ausblenden:** In derselben Liste stehen oben die **Standardspalten** (Version, Name, E-Mail, Status, Datum). Entfernen Sie
  das Häkchen, z. B. bei *Version*, und klicken Sie auf **Übernehmen**, damit mehr Platz für wichtigere Spalten bleibt. Eine ausgeblendete
  Spalte filtert und sortiert nicht mehr. Die Wahl gilt wie die zusätzlichen Spalten je Formular, bis Sie sich abmelden.
- **Einträge pro Seite:** 10, 25, 50 oder 100.
- **Mehrere Einträge auswählen:** Kästchen vor den Nummern ankreuzen (das Kästchen in der Kopfzeile wählt alle angezeigten aus). Mit den Schaltflächen oberhalb der Tabelle wirken Sie dann auf alle ausgewählten Anmeldungen gleichzeitig; sie stehen unter [Bearbeitungsstand pflegen](#6-bearbeitungsstand-pflegen) und [Aufräumen](#7-aufräumen-archivieren-löschen-papierkorb).
- Das **Dashboard** (Menü oben) zählt die Anmeldungen je Status und bietet unter **Schnellzugriff** direkt „Neue Anmeldungen".

## 3. Eine Anmeldung ansehen

Ein Klick auf die Nummer (z. B. **#6**) öffnet die **Detailansicht** mit allen Angaben. Mit den Pfeilen **‹** und **›** oben rechts springen
Sie zur vorherigen bzw. nächsten Anmeldung, **← Zurück zur Übersicht** bringt Sie zur Liste.

![Detailansicht](../img/backend-detail.png)

Unten finden Sie die Werkzeuge für diese eine Anmeldung:

| Schaltfläche | Was sie tut |
|---|---|
| **📥 Excel-Export** | lädt nur diese Anmeldung als Excel-Datei herunter (war die Anmeldung *Neu*, steht sie danach auf *Exportiert*, wie beim Export aus der Liste) |
| **PDF Bestätigung** | erzeugt die PDF-Bestätigung dieser Anmeldung (Dateiname `bestaetigung-<formular>-<nr>.pdf`) |
| **Status ändern:** 📝 / ☑️ / 👎 | *In Bearbeitung* / *Akzeptiert* / *Abgelehnt* (Mauszeiger darüber zeigt den Namen) |
| **🗑️ Löschen** | verschiebt die Anmeldung in den Papierkorb (nach einer Rückfrage) |

Hochgeladene Dateien (z. B. Zeugnisse) erscheinen in der Detailansicht als Download-Links.

## 4. Ausdrucken

Eine eigene Druckansicht gibt es nicht. Zum Ausdrucken öffnen Sie in der Detailansicht **PDF Bestätigung**: Das ist
dieselbe saubere Übersicht mit Schullogo, die auch die Anmeldenden erhalten, und lässt sich wie jedes PDF drucken.

## 5. Als Excel herunterladen und in ASV-BW importieren

Auf der Seite **Anmeldungen**:

1. Filtern Sie in der Spalte **Status** auf **Neu** (und ggf. oben auf das gewünschte Formular).
2. Setzen Sie das Häkchen in der Kopfzeile der Tabelle: Damit sind alle angezeigten Anmeldungen ausgewählt.
   Einzelne Anmeldungen wählen Sie über das Kästchen vor der Nummer.
3. Klicken Sie auf **📥 Excel-Export**. Der Browser lädt die Datei herunter.
4. Alle exportierten Anmeldungen, die bisher *Neu* waren, stehen danach auf **Exportiert**. Wer bereits *In Bearbeitung*,
   *Akzeptiert* usw. war, behält seinen Status.

> **Achtung:** Ohne Auswahl exportiert der Knopf **alle** Anmeldungen (des gewählten Formulars) – auch bereits exportierte
> und archivierte. Wählen Sie deshalb vorher aus, damit nichts doppelt in ASV landet.

Die Excel-Datei lässt sich in das Schüler-Modul von ASV-BW importieren, wenn das Formular die passenden Feldbezeichner enthält.
Die Schritte dafür stehen in **[ASV.md](ASV.md)**.

## 6. Bearbeitungsstand pflegen

Den Status ändern Sie in der Detailansicht (📝 ☑️ 👎) oder für **mehrere Anmeldungen auf einmal** in der Liste: Kästchen vor den Nummern ankreuzen (das Kästchen in der Kopfzeile wählt alle angezeigten aus) und oben auf 📝 *In Bearbeitung*, ☑️ *Akzeptiert* oder 👎 *Abgelehnt* klicken. Das System fragt vor dem Ändern nach und meldet danach, wie viele Einträge geändert wurden. Die Buttons stehen zwischen **Archivieren** und **Löschen**; der Mauszeiger darüber zeigt den Namen. So behalten Sie und Ihre Kolleginnen und Kollegen den Überblick:

| Status | Bedeutung |
|---|---|
| Neu | eingegangen, noch nicht angesehen/exportiert |
| Exportiert | als Excel heruntergeladen |
| In Bearbeitung | wird geklärt (z. B. Unterlagen fehlen) |
| Akzeptiert / Abgelehnt | Entscheidung getroffen |
| Archiviert | erledigt |

## 7. Aufräumen: Archivieren, Löschen, Papierkorb

In der Liste markieren Sie Einträge und nutzen die Schaltflächen darüber. Von links nach rechts: **Archivieren**, die drei Statusbuttons (📝 ☑️ 👎, siehe oben), **Löschen** und **Ansicht aktualisieren**.

- **📦 Archivieren** – für erledigte Anmeldungen. **Wichtig:** Archivierte Anmeldungen werden nach einer festen Frist
  (Standard **90 Tage** nach der letzten Änderung, einstellbar durch den Betreiber) **endgültig und samt hochgeladener Dateien gelöscht**.
  Das Dashboard zeigt unter *Auto-Expunge Status*, wann das nächste Mal aufgeräumt wird und wie viele Einträge anstehen.
  Exportieren Sie also vorher, was Sie noch brauchen.
- **🗑️ Löschen** – verschiebt in den **Papierkorb** (Menü oben). Dort lassen sich Einträge mit **↩️ Wiederherstellen** zurückholen
  oder mit **⚠️ Endgültig löschen** unwiderruflich entfernen.
- **🔄 Ansicht aktualisieren** lädt die Liste neu, z. B. wenn inzwischen neue Anmeldungen eingegangen sind.

Vor jedem Archivieren, Löschen und Statuswechsel mehrerer Einträge fragt das System noch einmal nach.

## Hilfe

- Passwort vergessen oder Zugang gesperrt → Ihre Schul-IT bzw. der Betreiber des Backends. Nach mehreren Fehlversuchen sperrt das System die Anmeldung für etwa 15 Minuten.
- „Benutzername oder Passwort falsch“, obwohl beides stimmt → möglicherweise melden Sie sich aus einem Netz an, aus dem der Zugang nicht erlaubt ist (z. B. von zu Hause oder per WLAN); die IT kann das prüfen. Dasselbe gilt für „Ihre Sitzung wurde beendet, weil der Zugriff aus diesem Netz nicht zulässig ist“.
- Handy verloren oder neu und der Code funktioniert nicht → mit einem **Recovery-Code** anmelden und unter *Mein Konto* den neuen Authenticator einrichten; sind die Codes weg, setzt Ihre IT bzw. der Betreiber die Zwei-Faktor-Anmeldung zurück. Geht der Code nicht: Uhrzeit des Handys prüfen (automatisch einstellen) und auf den nächsten Code warten.
- Formular ändern (neue Felder, Texte, Empfänger der Benachrichtigung) → Redaktion, siehe [Formulare pflegen](../redaktion/SURVEYJS.md).
- Eine Anmeldung fehlt oder das Formular zeigt eine Wartungsmeldung → Schul-IT: Frontend und Backend müssen sich erreichen können.
