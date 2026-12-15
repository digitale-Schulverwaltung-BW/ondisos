# Betriebsmodell: Backend beim Schulträger, Frontend an der Schule

Ondisos besteht aus zwei Teilen, die an verschiedenen Orten und von verschiedenen Stellen betrieben werden können:

- das **Backend** – zentral beim Schulträger oder Medienzentrum: Datenbank, Verwaltungsoberfläche, PDF- und Excel-Erzeugung, Virenscan;
- das **Frontend** – an der Schule: die Formulare auf der Schulwebsite, als [WordPress-Plugin](../../wordpress-plugin/INSTALL.md)
  oder als [Standalone-Frontend](../schul-it/standalone-frontend.md).

Dieses Dokument beschreibt, wie die beiden Seiten zusammenspielen, wer wofür zuständig ist und wie eine neue Schule angebunden wird.

![Architektur: Frontend im Internet, Backend in der Verwaltungs-DMZ, verbunden über eine signierte API](../img/architektur-ueberblick.svg)

## Wer macht was?

| | Betreiber des Backends (Schulträger, Medienzentrum) | Schul-IT (Website, WordPress) | Schul-Admin / Sekretariat |
|---|---|---|---|
| **Server, Updates, Backup** | Backend, Datenbank, Virenscan, Sicherung | Webserver bzw. WordPress der Schule | – |
| **Schule anlegen** | legt den Tenant an, erzeugt das Secret, übernimmt Formulare | – | – |
| **Anbindung** | nennt Backend-URL, Slug und Secret | trägt sie im Plugin bzw. in der `.env` ein, prüft den Verbindungsstatus | – |
| **Formulare** | stellt Vorlagen bereit | bettet sie per Shortcode oder Link ein | pflegt Texte, Empfänger, Logo, Survey ([Redaktion](../redaktion/SURVEYJS.md)) |
| **Anmeldungen** | – | – | bearbeitet sie im Backend ([Sekretariat](../sekretariat/README.md)) |
| **Zugänge im Backend** | legt Platform-Admin und Tenant-Admins an | – | nutzt den eigenen Zugang |

Ein **Tenant** ist eine Schule im Backend. Jede Anmeldung, jedes Formular und jedes Upload-Verzeichnis gehört zu genau einem Tenant;
Schul-Admins sehen nur ihren eigenen. Details zum Mehrschul-Betrieb: [MULTI-TENANT.md](MULTI-TENANT.md).

## Was beide Seiten verbindet

Frontend und Backend teilen genau drei Angaben. Mehr braucht es nicht:

| Angabe | Bedeutung | Wo sie herkommt |
|---|---|---|
| **Backend-URL** (`BACKEND_API_URL`) | Adresse der API, z. B. `https://backend.example.org/api` | vom Betreiber |
| **Tenant-Slug** (`TENANT_SLUG`) | Kennung der Schule, z. B. `bsz-karlsruhe` | vom Betreiber (beim Anlegen gewählt) |
| **Tenant-Secret** (`TENANT_API_SECRET`) | Schlüssel, mit dem das Frontend seine Anfragen signiert (HMAC-SHA256) | vom Betreiber (wird nur **einmal** angezeigt) |

Der Slug adressiert die Schule, das Secret **autorisiert** die Anfrage. Das Secret bleibt auf dem Server der Schule; es gelangt nie in den Browser.

## So läuft eine Anmeldung ab

![Ablauf: Formular laden, Anmeldung absenden und PDF abholen zwischen Besucher, Frontend, Backend und Datenbank](../img/ablauf-anmeldung.svg)

Das Formular holt das Frontend mit Konfiguration und veröffentlichter Survey vom Backend (und merkt sie sich im Cache). Beim Absenden übergibt es die Angaben **signiert** ans Backend,
das sie in der Datenbank speichert und einen zeitlich begrenzten PDF-Link zurückgibt. Die Bestätigungs-E-Mail an die Schule geht vom Server des Frontends aus.
Das PDF holt das Frontend mit dem Token vom Backend und reicht es an den Besucher weiter.

## Netzwerk: was muss erreichbar sein?

![Netzwerk: Besucher erreichen nur die Schulwebsite; das Frontend ruft über einen Reverse-Proxy den API-Port des Backends auf, die Verwaltungsoberfläche erreicht nur das Sekretariat](../img/deployment-netzwerk.svg)

Das Frontend ruft das Backend **vom Server der Schule aus** auf, nie aus dem Browser der Besucher. Besucher sprechen ausschließlich mit der Schulwebsite.
Damit gilt:

- Der **Server der Schule muss das Backend erreichen** (ausgehend, HTTPS empfohlen).
- Der **Browser der Besucher muss das Backend nicht erreichen.** Die Verwaltungsoberfläche bleibt Sekretariat und Schulleitung vorbehalten.

Das Frontend benötigt vom Backend nur diese Pfade:

| Pfad | Zweck | Von außen erreichbar? |
|---|---|---|
| `/api/form-config.php` | Konfiguration, Survey und Theme eines Formulars (`?with=survey`, ETag) | ja |
| `/api/submit.php` | Anmeldung übergeben (signiert) | ja |
| `/api/upload.php` | Datei-Upload übergeben (signiert, Virenscan) | ja |
| `/api/forms.php` | Formularliste der eigenen Schule für den Verbindungsstatus des Plugins (signiert über `forms:<slug>`) | ja |
| `/api/signature-handoff.php` | Unterschrift per Smartphone über QR-Code (signiert) | ja |
| `/api/health.php` | Erreichbarkeit | ja |
| `/pdf/download.php` | PDF-Download per Token (30 Minuten gültig) | ja |
| alles andere (`index.php`, `forms.php`, `form_edit.php`, `form_survey.php`, `form_preview*.php`, `tenants.php`, `login.php`, `assets/` …) | Verwaltungsoberfläche | **nein**, nur Sekretariat und Schulleitung |

Achtung beim Namen: `/api/forms.php` (öffentlich, signiert) ist nicht `/forms.php` im Wurzelverzeichnis (Admin-Seite, intern).

### Zwei Ports: API und Verwaltungsoberfläche

Ab 3.3.0 bedient der Backend-Container die Pfade aus der Tabelle zusätzlich auf einem **eigenen Port**, auf dem es nichts anderes gibt:

| Port (Host) | im Container | liefert | freigeben für | Einstellung in der Root-`.env` |
|---|---|---|---|---|
| **9080** | 80 | Verwaltungsoberfläche, Login **und** API | Sekretariat und Schulleitung | `BACKEND_BIND`, `BACKEND_PORT` |
| **9081** | 8080 | **nur** die API-Pfade oben; alles andere (Oberfläche, `login.php`, `assets/`) antwortet `403` | Frontend-Server bzw. Reverse-Proxy | `BACKEND_API_BIND`, `BACKEND_API_PORT` |

Der Frontend-Server bekommt per Firewall nur Port 9081. Selbst ein übernommener Frontend-Server (etwa ein kompromittiertes WordPress) erreicht
damit die Verwaltungsoberfläche nicht, auch nicht im Betrieb ohne Login. Apache lässt auf 9081 nur die API-Pfade durch; die Anwendung prüft das
noch einmal und antwortet sonst mit `404`.

Beide Ports sind im Produktions-Overlay wie bisher nur auf `127.0.0.1` veröffentlicht. Erreicht der Frontend-Server oder ein Proxy auf einem anderen Server das Backend direkt:

```bash
BACKEND_API_BIND=0.0.0.0    # oder die Adresse der Netzwerkkarte zur DMZ-Seite
```

und im Frontend bzw. Plugin `BACKEND_API_URL=http://<backend>:9081/api` (über einen Reverse-Proxy: dessen HTTPS-Adresse). Hat der Server zwei
Netzwerkkarten (je ein Segment für Oberfläche und API), binden Sie `BACKEND_BIND` und `BACKEND_API_BIND` an die jeweilige Karte.

Die API bleibt auch auf Port 9080 erreichbar: Frontends, die dort angebunden sind, laufen nach dem Update unverändert weiter.
Die Trennung entsteht erst, wenn Sie den Frontend-Server per Firewall auf Port 9081 umstellen. Ohne Docker richten Sie den zweiten Port als eigenen
VirtualHost ein ([Installation ohne Docker](installation-ohne-docker.md#5-webserver)).

Liegen Frontend und Backend nicht im selben Netz, gibt es drei übliche Wege. Welcher passt, entscheiden Netzwerk und Datenschutzvorgaben des Betreibers:

1. **Gemeinsames Netz oder VPN** zwischen Schulserver und Backend: keine Veröffentlichung nötig.
2. **Reverse-Proxy** des Betreibers, der den API-Port ins Internet weiterreicht; die Oberfläche bleibt gesperrt.
3. **IP-Freigabe** (Firewall) des API-Ports für die Adressen der Schulserver.

Beispiel Nginx für Weg 2 (Reverse-Proxy vor dem API-Port; TLS-Teil siehe [betrieb.md](betrieb.md#https)):

```nginx
location /                   { proxy_pass http://127.0.0.1:9081; }   # API-Port: liefert nur die API-Pfade
```

Ohne Docker (kein API-Port) begrenzt der Proxy die Pfade selbst:

```nginx
location /api/               { proxy_pass http://backend_intern; }
location = /pdf/download.php { proxy_pass http://backend_intern; }
location /                   { deny all; }                              # Oberfläche nicht über diesen Proxy
```

Das muss stehen, **bevor** die erste externe Schule angebunden wird. Prüfen Sie von außen, dass die Oberfläche nicht erreichbar ist (`curl -I https://<backend>/login.php` muss abgewiesen werden).

Weitere Hinweise:

- **HTTPS ist Pflicht** zwischen Frontend und Backend: Die Signatur (Format 2: Zeitstempel, Nonce, Dateihash) verhindert Replay und Manipulation, schützt aber nicht vor dem Mitlesen. Die Uhren beider Server dürfen höchstens 5 Minuten abweichen ([Signaturformat](../entwicklung/sicherheit.md#signierte-api-signaturformat-2-312)).
- Die Antworten von `form-config.php` sind per Schul-Slug **ohne Signatur** lesbar (Konfiguration, veröffentlichte Surveys, auch `notify_email`): keine Geheimnisse in Formular-Konfigurationen ablegen.
- Steht WordPress selbst in Docker, ist `localhost` der Container selbst ([INSTALL.md](../../wordpress-plugin/INSTALL.md)).

### Reverse-Proxy: Pflicht, sobald das Backend nicht nur intern erreichbar ist

Der Backend-Container spricht **unverschlüsseltes HTTP** und bedient unter demselben Port auch die **Verwaltungsoberfläche** mit den Anmeldungen. Soll das Backend aus einem Netz erreichbar sein,
dem Sie nicht vollständig vertrauen (Internet, Hosting-Netz, WLAN, „halb-öffentlich" für externe Schul-Frontends), **muss ein Reverse-Proxy davor stehen**. Er
übernimmt, was das Backend nicht kann:

1. **TLS beenden** (HTTPS, gültiges Zertifikat); das Backend selbst bleibt auf HTTP.
2. **Pfade begrenzen:** nur die API-Pfade aus der Tabelle oben nach außen, am einfachsten über den API-Port 9081 ([Zwei Ports](#zwei-ports-api-und-verwaltungsoberfläche)); alles andere (Oberfläche, `login.php`, `assets/`) nur für Sekretariat und Schulleitung.
3. **Header setzen:** `Host` und `X-Forwarded-Proto` (sonst erkennt `FORCE_HTTPS` die Verschlüsselung nicht), `X-Forwarded-For`.
4. **Upload-Grenze** passend zu `UPLOAD_MAX_SIZE` (Nginx: `client_max_body_size 10M`).
5. **Das Backend nur dem Proxy zeigen:** Das Produktions-Overlay (`docker-compose.prod.yml`) veröffentlicht Port 9080 ab 3.2.0 nur auf `127.0.0.1`; ein Proxy auf demselben Server
   erreicht es so, alle anderen nicht. Läuft der Proxy (oder ein Frontend, das das Backend direkt anspricht) auf einem **anderen** Server, geben Sie den Port in der Root-`.env` frei:

   ```bash
   BACKEND_BIND=0.0.0.0
   ```

   Danach `docker compose up -d backend` und den Port per Firewall für alle außer diesen Servern sperren; sonst lässt sich das Backend am Proxy vorbei ansprechen.

Ein vollständiges Nginx-Beispiel mit TLS steht in [betrieb.md](betrieb.md#https); das Beispiel für die Pfadbegrenzung ohne Docker ist mit einem echten Proxy vor dem Backend geprüft
(API und PDF-Pfad werden durchgereicht, `login.php`, `index.php`, `tenants.php` und `assets/` abgewiesen). Den API-Port 9081 prüft dasselbe ohne Proxy:
`curl -I http://<backend>:9081/login.php` antwortet `403`, `curl http://<backend>:9081/api/health.php` mit `{"status":"ok",…}`.

**Gut zu wissen:** Das Backend sieht hinter einem Proxy nur dessen Adresse. Das **Rate-Limit der Anmeldungen** (Standard: 10 pro Minute, `RATE_LIMIT_MAX` / `RATE_LIMIT_WINDOW`
in der `backend/.env`) gilt **je Besucher**: Das Frontend schickt eine pseudonyme Kennung (HMAC der Besucher-IP), sodass sich die Besucher einer Schule keinen Zähler teilen. Ein älteres Frontend ohne
diese Kennung teilt sich weiter einen Zähler pro Frontend-Server. Die IP im **Audit-Log** und das Rate-Limit der **Downloads und Editoren** gelten hinter einem Proxy ohne `TRUSTED_PROXIES` für alle gemeinsam
(siehe [Reverse-Proxy: Client-IP und Rate-Limit](betrieb.md#reverse-proxy-client-ip-und-rate-limit)).

## Verwaltungsoberfläche: Verwaltungs-DMZ oder Login

Die Verwaltungsoberfläche zeigt alle Anmeldungen mit personenbezogenen Daten und erlaubt Export, Löschen und das Ändern der Formulare (auch der Empfänger-Adresse der Benachrichtigungen).
Wer sie erreicht, braucht deshalb einen Schutz. Standard ist der **Login** (`AUTH_ENABLED=true` in der `.env`-Vorlage und im Produktions-Overlay); ihn auszuschalten ist eine bewusste Entscheidung des Betreibers. Es gibt zwei Betriebsarten:

| | **Modell A: ohne Login** (`AUTH_ENABLED=false`, Einzelbetrieb, bewusst gesetzt) | **Modell B: mit Login** (`AUTH_ENABLED=true`; im Mehrschul-Betrieb immer) |
|---|---|---|
| Schutz | allein das **Netz**: nur wer die Seite erreicht, darf alles | Benutzername und Passwort, Sitzung, Rollen (Platform-Admin, Schul-Admin); im Mehrschul-Betrieb für Platform-Admins zusätzlich ein zweiter Faktor ([zwei-faktor.md](zwei-faktor.md)) |
| Geeignet für | **ausschließlich** ein Backend in einer **Verwaltungs-DMZ**, deren Oberfläche nur **Sekretariat und (erweiterte) Schulleitung** erreichen | jede andere Aufstellung; Pflicht, sobald weitere Geräte die Oberfläche erreichen können |
| Rechte | **alle**, die die Oberfläche erreichen, haben dieselben Rechte (Platform-Rolle: Anmeldungen, Export, Löschen, Formular-Editor) | getrennt nach Rolle |
| Nachvollziehbarkeit | im Audit-Log steht **kein Benutzer** | Benutzername im Audit-Log |

### Die Verwaltungs-DMZ

Das Backend steht **nicht im Verwaltungsnetz**, sondern in einem eigenen Netzsegment, der **Verwaltungs-DMZ** (eigenes VLAN mit Firewall-Regeln,
nicht nur eine andere IP-Adresse). Die Firewall vor der DMZ lässt genau zwei Zugriffe zu:

| Von | Nach | Zweck |
|---|---|---|
| Geräten von Sekretariat und (erweiterter) Schulleitung | Port 9080 bzw. 443 des Reverse-Proxys für die Oberfläche | Verwaltungsoberfläche |
| Frontend-Server (bzw. Reverse-Proxy für die API) | Port 9081 ([API-Port](#zwei-ports-api-und-verwaltungsoberfläche)) | API |

Alles andere ist gesperrt, insbesondere aus dem Schüler-, Lehrer-, pädagogischen, Gäste- und WLAN-Netz. Betreibt der Schulträger oder das Medienzentrum
das Backend zentral, entspricht der DMZ dort ein Netzsegment, das nur die Verwaltungsnetze der Schulen (etwa per VPN) und die Frontend-Server erreichen; dann gilt Modell B. Ausgehend braucht das Backend nur, was der
Betrieb verlangt (Updates, Virensignaturen, Zeitserver); E-Mails verschickt das Frontend.

Der Vorteil gegenüber einem Backend im Verwaltungsnetz: Aus der DMZ führt keine Verbindung ins Verwaltungsnetz. Die Geräte des Sekretariats bauen die
Verbindung zur DMZ auf, nicht umgekehrt, und der öffentlich erreichbare Frontend-Server braucht keine Freigabe ins Verwaltungsnetz.
Ob die Anmeldedaten in der DMZ liegen dürfen, klären Sie mit Schulträger und Datenschutzbeauftragten.

**Jede andere Aufstellung ist für Modell A nicht empfohlen und gefährlich:** Steht das Backend im Lehrer- oder allgemeinen Schulnetz, sitzen Schülerinnen und Schüler
oder Personen ohne Berechtigung im selben Netz. Wer dort die Seite aufruft, kann ohne Login alle Anmeldungen lesen, exportieren, löschen und die Benachrichtigungs-Adresse der Formulare auf ein fremdes Postfach umleiten,
ohne dass das Audit-Log einen Benutzer nennt. In solchen Netzen ist Modell B (Login) Pflicht.

**Mindestens für Modell A:**

- Die Oberfläche (Port 9080) ist per Firewall **nur** von den Geräten des Sekretariats und der Schulleitung erreichbar; der Frontend-Server bekommt nur den API-Port 9081.
- `PLATFORM_ADMIN_ALLOWED_NETWORKS` nennt dieselben Geräte bzw. Netze (siehe unten), damit eine fehlerhafte Firewall-Regel nicht allein entscheidet.
- Die Sperre wurde **geprüft**, zum Beispiel von einem Gerät im Schülernetz und vom Frontend-Server aus: `http://<backend>:9080/login.php` darf dort nicht antworten.
- Fällt eine der Bedingungen weg, oder ist unklar, wer die Oberfläche erreichen kann: `AUTH_ENABLED=true` setzen ([Admin-Zugang einrichten](installation.md#4-admin-zugang-einrichten)).

**Netz-Allowlist (ab 3.1.2):** Mit `PLATFORM_ADMIN_ALLOWED_NETWORKS` in der `.env` (IPs oder CIDR-Bereiche, kommagetrennt) begrenzt die Anwendung selbst auf die Geräte von Sekretariat und Schulleitung: Anfragen aus anderen Adressen erhalten ohne Login `403`, im Audit-Log steht `admin_network_denied`.

```bash
PLATFORM_ADMIN_ALLOWED_NETWORKS=10.10.0.0/24     # Beispiel: Netz des Sekretariats und der Schulleitung
```

Leer (Standard) heißt keine Einschränkung, ein Update sperrt also niemanden aus. Die Liste ersetzt keine Firewall, fängt aber Fehler in der Netzaufteilung ab. Sie gilt auch in Modell B (für Platform-Admins; Schul-Admins haben eine Liste je Tenant unter *Tenants*), dort bei der Anmeldung und bei jedem Seitenaufruf.
Nicht betroffen sind die API für die Frontends (`/api/*`, durch Signatur geschützt) und der PDF-Download per Token. Die Adresse stammt von der Verbindung; `X-Forwarded-For` zählt nur von Proxys aus `TRUSTED_PROXIES` ([Reverse-Proxy](betrieb.md#reverse-proxy-client-ip-und-rate-limit)). Hinter einem Proxy ohne diesen Eintrag sähe das Backend nur die Proxy-Adresse und die Liste wirkte nicht.
Aussperrung: `PLATFORM_ADMIN_ALLOWED_NETWORKS` in der `.env` leeren ([Notfall](notfall.md#aussperrung-durch-die-netz-einschränkung)).

## Eine neue Schule anbinden

**Betreiber (im Backend, Platform-Admin):**

1. Unter **Tenants** die Schule anlegen: Name, Slug, optional die Adresse des Frontends. Dabei **Formulare übernehmen von** einer bestehenden Schule wählen
   (ein neuer Tenant hat sonst keine Formulare).
2. Das angezeigte **Secret sofort sichern** – es erscheint nur einmal. (Verloren? *API-Schlüssel erneuern*; das alte wird ungültig.)
3. Auf der Tenant-Seite einen **Tenant-Admin** für die Schule anlegen (Benutzername, Passwort). Optional dort auch die **Netze** der Schule eintragen, aus denen sich ihre Admins anmelden dürfen, und der Schule die freiwillige Zwei-Faktor-Anmeldung (*Mein Konto*) empfehlen.
4. Der Schule **Backend-URL, Slug und Secret** auf einem sicheren Weg übermitteln (nicht unverschlüsselt per E-Mail) sowie die Zugangsdaten des Tenant-Admins
   getrennt davon.

**Schul-IT:**

5. [WordPress-Plugin installieren](../../wordpress-plugin/INSTALL.md) bzw. das [Standalone-Frontend einrichten](../schul-it/standalone-frontend.md) und die drei Angaben eintragen.
   Im Plugin zeigt *Einstellungen → Ondisos* den **Verbindungsstatus**: Backend erreichbar, Tenant akzeptiert, Secret passt, Zahl der Formulare.
6. Formular auf einer Seite einbinden und eine **Testanmeldung** absenden; sie muss im Backend erscheinen.

**Schul-Admin (im Backend):**

7. Unter **Formulare** pro Formular die **Empfänger-Adresse** der Benachrichtigung eintragen (beim Kopieren wird sie bewusst *nicht* übernommen), Texte
   auf die eigene Schule prüfen, Logo und Farbe der PDF-Bestätigung hochladen. Siehe [Formulare pflegen](../redaktion/SURVEYJS.md).
8. Testanmeldung löschen (Papierkorb) – dann beginnt der Echtbetrieb.

## Betrieb im Alltag

- **Backend nicht erreichbar:** Das Frontend liefert das Formular aus seinem Cache weiter (höchstens 7 Tage alte Fassung). **Absenden braucht das Backend**;
  ohne Verbindung erhalten Besucher eine Fehlermeldung. Ohne Cache erscheint eine Wartungsseite.
- **Secret erneuern** (z. B. nach Personalwechsel): im Backend *API-Schlüssel erneuern*, neuen Wert an die Schul-IT geben, dort eintragen. Bis dahin lehnt das Backend Anmeldungen ab.
- **Updates:** Backend und Frontend lassen sich getrennt aktualisieren, aber immer **das Backend zuerst**: Frontend und Plugin ab 3.1.2 signieren im neuen Format 2, das nur ein Backend ab 3.1.2 versteht (Notausstieg gegen ein älteres Backend: `API_SIGNATURE_VERSION=1`); ein Frontend 3.1.1 an einem Backend 3.1.2 funktioniert dagegen (Modus `compat`). Das Plugin 3.1 arbeitet mit Backend 3.0 und 3.1 zusammen; Funktionen wie Surveys aus dem Backend brauchen Backend 3.1
  ([MIGRATION-3.1.md](MIGRATION-3.1.md)). Das Backend zuerst, dann die Frontends.
- **E-Mail-Benachrichtigung:** Sie wird vom **Server der Schule** versendet (PHP `mail()`) und enthält die Angaben der Anmeldung. Personenbezogene Daten laufen also
  nicht nur durch das Backend. Die Datenhaltung selbst (Datenbank, Uploads, PDFs) liegt ausschließlich im Backend.

## Vorbereitung auf die organisatorische Trennung

Wer Backend und Frontend an verschiedene Stellen gibt, sollte vorab klären und schriftlich festhalten:

- Wer erreicht wen im Netz, und über welchen der drei Wege (siehe oben)?
- Wer verwaltet die Zugänge im Backend (Tenant-Admins), wer das Secret je Schule?
- Wer informiert wen bei Updates, Wartungsfenstern und Störungen?
- Wer sichert die Daten, und wie lange werden Anmeldungen aufbewahrt (`AUTO_EXPUNGE_DAYS`, siehe [betrieb.md](betrieb.md#überwachung-und-protokolle))?
- Wer ist verantwortlich für Datenschutz-Dokumentation und Auftragsverarbeitung zwischen Schule und Betreiber?

Installation: [installation.md](installation.md). Betrieb: [betrieb.md](betrieb.md). Notfälle: [notfall.md](notfall.md).
