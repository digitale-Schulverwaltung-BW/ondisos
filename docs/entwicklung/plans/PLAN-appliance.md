# PLAN Appliance – Backend auf einem Raspberry Pi ohne Shell

**Status:** Idee (Stand 2026-12-11), nichts umgesetzt. Vor jeder Umsetzung soll die Rückmeldung von der Schulleiter-Tagung im Januar 2027 klären, ob und in welcher Form Bedarf besteht ([Fragen](#fragen-für-die-schulleiter-tagung)).
Möglicherweise wird daraus ein eigenes Projekt; in ondisos landen dann nur die [Voraussetzungen](#was-ondisos-dafür-liefern-müsste).

## Ausgangslage

- Das [Betriebsmodell](../../betreiber/betriebsmodell.md) sieht das Backend zentral beim Schulträger oder Medienzentrum vor, installiert per Docker Compose ([installation.md](../../betreiber/installation.md)).
- Viele Schulen haben keinen Server, auf dem sie Container betreiben können, und keinen Schulträger, der das übernimmt. Ihr IT-Dienstleister kann Firewall-Regeln setzen, aber keine Software betreuen.
- Die Trennung öffentlich/intern ist im Backend schon angelegt: Das Frontend braucht nur `/api/*` und `/pdf/download.php`, alles andere ist Verwaltungsoberfläche ([Netzwerk](../../betreiber/betriebsmodell.md#netzwerk-was-muss-erreichbar-sein)).
- Fertige Images gibt es nicht: Die Jobs `build:docker` und Deployment stehen in `.gitlab-ci.yml` nur als auskommentierte Vorlage ([CI_CD.md](../CI_CD.md)). ClamAV startet laut `docker-compose.yml` auf arm64 nicht ohne Emulation (für aktuelle Images zu prüfen).

## Idee

Ein fertiges Image für einen Raspberry Pi (Pi 5, 4–8 GB, SSD), das das ondisos-Backend lokal bereitstellt:

1. Image auf die SSD schreiben, Pi anschließen, vorübergehend einen Monitor anstecken.
2. Der Monitor zeigt IP-Adresse(n), einen QR-Code zur Einrichtungsseite (mit Einmal-Token) und die Liste der nötigen Freischaltungen: welcher Port von wo erreichbar sein muss.
3. Der IT-Dienstleister setzt nur die Firewall-Regeln und macht die DHCP-Zuweisung fest. Er installiert, konfiguriert und verwaltet keine Software.
4. Einrichtung (Schule, erster Admin, Zertifikat, Backup-Ziel) und Updates laufen über eine Weboberfläche, ähnlich dem Master-Container von Nextcloud AIO. Eine Shell braucht niemand.

Optional: eine zweite Netzwerkkarte (USB) für das Verwaltungsnetz mit der Verwaltungsoberfläche; die Onboard-Karte bedient nur die API-Pfade für das Frontend.

## Einschätzung

**Passt gut:**

- Die vorhandene Trennung der Pfade lässt sich direkt auf zwei Netzwerkkarten abbilden (je ein Virtual Host, an eine Karte gebunden).
- Das Einmal-Token im QR-Code auf dem Monitor belegt physischen Zugang: Niemand im Netz kann die Ersteinrichtung vorher an sich reißen.
- Ein Pi 5 reicht für PHP, MySQL und ClamAV (rund 1,5 GB RAM).
- Mandantenfähigkeit schadet nicht: Die Appliance ist eine Instanz mit einem Tenant.

**Schwierig ist der Betrieb, nicht die Installation:**

1. **Eingehende Verbindungen.** Die Schulwebsite liegt meist beim Hoster und muss den Pi erreichen: Portweiterleitung, öffentliche IP oder DynDNS, TLS-Zertifikat (Let's Encrypt braucht Port 80 oder eine DNS-Challenge). Hinter der Firewall des Schulträgers oder im BelWü ist genau diese Freischaltung oft nicht zu bekommen.
2. **Netztrennung.** Ein Gerät gleichzeitig im Verwaltungsnetz und in einem aus dem Internet erreichbaren Netz widerspricht der Idee der Netztrennung. Technisch lösbar (kein IP-Forwarding, Firewall pro Karte), organisatorisch möglicherweise nicht zulässig.
3. **Backup und Hardware.** SD-Karten fallen aus, Geräte verschwinden. Mindestens: SSD (NVMe-HAT), verschlüsselter Datenträger, automatische verschlüsselte Sicherung auf SMB-Freigabe oder USB-Stick, in der Oberfläche einstellbar und mit sichtbarem Status („letzte Sicherung vor …“).
4. **Update-Oberfläche.** Ein Master-Container mit Zugriff auf den Docker-Socket hat faktisch Root-Rechte. Deshalb: nur aus dem Verwaltungsnetz erreichbar, Zwei-Faktor wie im Backend, vor jedem Update Datenbank-Dump, Rückkehr zum vorigen Image-Tag möglich. Betriebssystem-Updates über `unattended-upgrades`, nicht über die Oberfläche.

## Alternative: nur ausgehende Verbindungen

Statt das Backend erreichbar zu machen, baut der Pi nur ausgehende Verbindungen auf („Briefkasten“):

- Das Frontend nimmt Anmeldungen entgegen, verschlüsselt sie mit dem öffentlichen Schlüssel des Backends und legt sie ab.
- Der Pi holt sie regelmäßig ab und überträgt Konfiguration und Survey selbst zum Frontend.
- Ergebnis: keine einzige Firewall-Freischaltung nötig.

Preis: Umbau des Datenflusses ([architektur.md](../architektur.md)); Daten liegen vorübergehend verschlüsselt beim Hoster; der PDF-Download direkt nach dem Absenden geht so nicht mehr (nachreichen oder im Frontend erzeugen); Uploads samt Virenscan müssten ebenfalls zwischengelagert werden.
Nur weiterverfolgen, wenn die Tagung zeigt, dass eingehende Freischaltungen das eigentliche Hindernis sind. Einem Tunneldienst eines Dritten wäre diese Lösung vorzuziehen.

## Einordnung: eigenes Projekt

Empfehlung: eigenes Repository (Arbeitstitel „ondisos-appliance“), das die veröffentlichten ondisos-Images per Versions-Tag bezieht. Gründe: eigener Release-Zyklus, Betriebssystem-Ebene (pi-gen, systemd, Kiosk-Anzeige auf tty1), andere Zielgruppe.
Die Appliance ist ein **Ausweg** für Schulen ohne Betreiber, nicht das Standardmodell; wo der Schulträger zentral betreiben kann, bleibt das der bessere Weg.

Möglicher Aufbau:

- Basis: Raspberry Pi OS Lite, gebaut mit pi-gen in der CI, Docker vorinstalliert.
- Container: ondisos-Backend, MySQL, optional ClamAV, Reverse-Proxy mit TLS (z. B. Caddy), Manager-Container mit Weboberfläche.
- Anzeige auf tty1: IP-Adressen, QR-Code, nötige Freischaltungen, Zustand (Dienste, letzte Sicherung, Version).

## Was ondisos dafür liefern müsste

Diese Punkte nützen auch dem normalen Docker-Betrieb und wären unabhängig von der Appliance sinnvoll:

1. **Multi-Arch-Images (amd64, arm64) in einer Registry**, gebaut im Release-Job. Die eigentliche Voraussetzung.
2. **Einrichtung ohne Shell:** Tenant und ersten Admin per Umgebungsvariable oder geschützter Schnittstelle anlegen.
3. **Backup und Restore als definierter Befehl** mit stabilem, versioniertem Format (Datenbank plus Upload-Verzeichnisse).
4. **Health-Check und Migration als Schnittstelle** für den Manager: `migrate.php` ist schon idempotent; ein Health-Endpunkt mit Version und Schema-Stand wäre nötig.
5. ClamAV auf arm64 prüfen und `docker-compose.yml` entsprechend anpassen.

## Fragen für die Schulleiter-Tagung

- Wo liegt Ihre Schulwebsite: beim Hoster, beim Schulträger, im Haus?
- Darf bei Ihnen etwas aus dem Internet ins Schulnetz, und wer entscheidet das?
- Gibt es ein getrenntes Verwaltungsnetz, und dürfte ein Gerät in zwei Netzen hängen?
- Wer würde Sicherungen prüfen und bei einem Defekt das Gerät tauschen?
- Gibt es beim Schulträger schon einen Server oder Dienst, auf dem ondisos laufen könnte?
- Wäre ein Gerät für rund 150 € (Pi 5, SSD, Gehäuse, zweite Netzwerkkarte) ein Hindernis?

## Nächste Schritte

1. Rückmeldungen der Tagung auswerten; danach entscheiden: Appliance, Briefkasten-Variante, beides oder keins.
2. Unabhängig davon: Multi-Arch-Images im Release-Job (Punkt 1 oben).
3. Erst bei Zusage: Prototyp im eigenen Repository (Image, Anzeige, Einrichtungsseite), Test an einer Pilotschule.
