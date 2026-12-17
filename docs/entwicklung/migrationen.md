# Datenbank-Migrationen

Schemaänderungen ab 3.2.4 sind versionierte SQL-Dateien in [`backend/migrations/`](../../backend/migrations/README.md). `backend/migrate.php` wendet die
ausstehenden beim Start des Backend-Containers an (`docker/entrypoint.sh`) und trägt jede in die Tabelle `schema_migrations` ein. Ohne Docker ruft der
Betreiber `php migrate.php` nach jedem Update selbst auf ([betrieb.md](../betreiber/betrieb.md#datenbank-migrationen)).

## Ablauf eines Laufs

Umgesetzt in `App\Database\MigrationRunner` (Datenbankzugriff: `MysqliMigrationDatabase`).

1. **Sperre:** `GET_LOCK('ondisos_migrate.<DB_NAME>', 120)` auf der Verbindung des Laufs; ein zweiter Prozess wartet bis zu 120 Sekunden und bricht dann ab.
   `RELEASE_LOCK` am Ende, auch nach einem Fehler; endet die Verbindung, gibt MySQL die Sperre ohnehin frei.
2. **Ausgangsstand**, nur wenn es `schema_migrations` noch nicht gibt:
   - **Leere Datenbank** (weder `tenants` noch `anmeldungen`): `database/schema.sql` einspielen. Die Datei enthält den vollständigen aktuellen Stand und am Ende
     `schema_migrations` mit der Baseline und allen Migrationen, es steht also nichts mehr aus. Im Docker-Stack spielt MySQL die Datei schon beim Anlegen
     des Volumes ein (`docker-entrypoint-initdb.d`); dieser Zweig greift deshalb nur ohne Docker oder bei einer extern angelegten, leeren Datenbank.
     Im Produktions-Container liegt `database/` nicht vor: Dort bricht der Lauf mit der Anleitung ab, die Datei von Hand einzuspielen.
   - **Bestehende Installation** bis 3.2.3: `LegacySchemaUpgrade` führt die früheren Schritte von `migrate.php` aus (idempotent, von 2.x an).
     Danach prüft der Runner, ob alle Tabellen und Spalten der Baseline da sind (`MigrationRunner::BASELINE_TABLES`, `BASELINE_COLUMNS`).
     Fehlt etwas, bricht er ab, ohne etwas einzutragen, und nennt die fehlenden Teile. Sonst trägt er die Baseline `000` ein.
3. **Ausstehende Dateien** in Reihenfolge der Version, jede gefolgt von ihrer Zeile in `schema_migrations`. Die erste fehlerhafte Datei beendet den Lauf;
   `migrate.php` schreibt `Migration failed: Migration 004_x.sql failed: <MySQL-Meldung>` und endet mit Status 1, der Container startet nicht.

Danach erledigt `migrate.php` bei jedem Lauf, was nicht zum Schema gehört: Tenant 1 anlegen, falls er fehlt, sein Platzhalter-Secret durch `API_SECRET_KEY`
ersetzen, alte Uploads nach `uploads/tenant-1/` verschieben, abgelaufene Unterschrifts-Übergaben löschen.

## Baseline

Version `000` (`baseline 3.2.3`) steht für das Schema von 3.2.0 bis 3.2.3, den Stand vor den versionierten Migrationen (eingeführt mit 3.2.4): das, was `database/schema.sql` und die bisherigen Schritte von `migrate.php` ergeben.
Geprüft am 2026-12-17 gegen MySQL 8.0: eine 3.2-Installation (altes `schema.sql` plus altes `migrate.php`), eine neue Datenbank aus `schema.sql` und die
Entwicklungsdatenbank haben dasselbe Schema (`mysqldump --no-data`, bis auf die Spaltenreihenfolge).

Dabei fielen zwei Abweichungen in `schema.sql` auf, die das alte `migrate.php` bei jedem Start stillschweigend behoben hatte; `schema.sql` enthält sie jetzt selbst:

- `tenants.slug` ist `NOT NULL` mit `UNIQUE` (`uq_tenants_slug`).
- `anmeldungen` hat zwei Fremdschlüssel auf `tenants`: `FOREIGN KEY fk_anmeldung_tenant (…)` benennt in MySQL nur den Index, die Constraint heißt
  `anmeldungen_ibfk_1` (mit `ON DELETE CASCADE`). `migrate.php` fand deshalb keine Constraint `fk_anmeldung_tenant` und legte sie zusätzlich an, ohne `ON DELETE`.
  Zusammen verhindern sie, dass ein Tenant mit Anmeldungen gelöscht wird. Datenbanken aus 2.x haben nur die zweite. Die Baseline hält diesen Stand fest;
  Migration `001` räumt ihn auf (siehe unten).

## Migrationen

| Version | Datei | Änderung |
|---|---|---|
| `001` | `001_anmeldungen_single_tenant_fk.sql` | Genau ein Fremdschlüssel `anmeldungen(tenant_id)` → `tenants(id)`: `fk_anmeldung_tenant` mit `ON DELETE RESTRICT ON UPDATE RESTRICT`. Entfernt jeden anderen (vor allem `anmeldungen_ibfk_1` mit `CASCADE`) und legt den bisherigen `fk_anmeldung_tenant` (`NO ACTION`) neu an, damit neue und migrierte Datenbanken gleich aussehen; der Index `idx_tenant` bleibt. Ein Tenant mit Anmeldungen (auch im Papierkorb) lässt sich damit auch in der Datenbank nicht löschen, wie es `TenantDeletionPolicy` schon vorgibt; ein Kaskaden-Löschen ließe die hochgeladenen Dateien verwaist auf der Platte. |

Die früheren Einzeldateien `database/migrations/add_form_editor_tables.sql` und `add_pdf_config_column.sql` sind in der Baseline aufgegangen und entfallen.
Die Spalte `anmeldungen.pdf_config` hatte `migrate.php` nie angelegt (nur die Einzeldatei); `LegacySchemaUpgrade` ergänzt sie jetzt.

## Eine Migration schreiben

1. Datei `backend/migrations/NNN_beschreibung.sql`: dreistellige Version, fortlaufend ab `001`, Kleinbuchstaben, Ziffern, `_` und `-`.
   Andere `.sql`-Namen und doppelte Versionen lehnt der Runner ab.
2. **Idempotent schreiben** (siehe unten): MySQL führt DDL mit implizitem Commit aus, eine Datei lässt sich nicht zurückrollen.
   Bricht sie in der dritten Anweisung ab, bleiben die ersten beiden ausgeführt, und beim nächsten Start läuft die ganze Datei noch einmal.
3. Dieselbe Änderung in `database/schema.sql` nachziehen (vollständiger Stand, kein `ALTER TABLE`) und die Version im `INSERT` am Ende eintragen:
   `('001', '001_beschreibung.sql')`. `SchemaMigrationsDriftTest` prüft, dass jede Datei dort steht.
4. Code, der die neue Spalte oder Tabelle braucht, kommt mit derselben Version: Der Container migriert vor dem Start von Apache.
5. Prüfen gegen eine Datenbank mit dem Stand davor: `php backend/migrate.php` zweimal; der zweite Lauf meldet `Schema is up to date`.

Mehrere Anweisungen pro Datei sind erlaubt (`mysqli::multi_query`), `DELIMITER` und gespeicherte Prozeduren nicht. Eine Datei nur aus Kommentaren gilt als angewendet.

### Idempotente Muster für MySQL 8.0

MySQL 8.0 kennt `IF NOT EXISTS` für Tabellen, nicht für Spalten, Indizes und Constraints (das ist MariaDB). Diese prüft man über `information_schema`:

```sql
-- Tabelle
CREATE TABLE IF NOT EXISTS beispiel (
    id INT AUTO_INCREMENT PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Spalte (Index: information_schema.STATISTICS, INDEX_NAME; Constraint: TABLE_CONSTRAINTS, CONSTRAINT_NAME)
SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tenants' AND COLUMN_NAME = 'note') = 0,
    'ALTER TABLE tenants ADD COLUMN note VARCHAR(255) NULL',
    'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Daten: UPDATE … WHERE <noch nicht umgestellt>, INSERT IGNORE bzw. ON DUPLICATE KEY UPDATE
```

Das Spalten-Muster ist gegen MySQL 8.0.46 geprüft (zweimal ausgeführt, die Spalte existiert einmal). Eine Fremdschlüssel-Constraint immer mit
`CONSTRAINT <name> FOREIGN KEY (…)` benennen, sonst vergibt MySQL einen Namen, und die Prüfung über `TABLE_CONSTRAINTS` findet sie nicht.

## Abschalten

`AUTO_MIGRATE=false` in der Root-`.env` überspringt `migrate.php` beim Containerstart (`docker-compose.yml` reicht den Wert durch, Standard `true`).
Dann läuft weder die Migration noch das Übernehmen von `API_SECRET_KEY` für Tenant 1; nach jedem Update `docker compose exec backend php migrate.php`.

## Tests

- `MigrationRunnerTest` (Unit, mit `FakeMigrationDatabase`): Reihenfolge, Ausgangsstände, Plausibilitätsprüfung, Abbruch mit Dateiname, Sperre.
- `SchemaMigrationsDriftTest`: `schema_migrations` in `schema.sql` wie im Runner, jede Migrationsdatei im `INSERT`, Baseline-Tabellen und -Spalten in `schema.sql`,
  `AUTO_MIGRATE` in Compose und Entrypoint. `FormEditorSchemaDriftTest`: Tabellen des Formular-Editors in `schema.sql` und `LegacySchemaUpgrade` gleich.
- Ein echter Lauf gegen MySQL 8.0 (2026-12-17, Wegwerf-Container): leere Datenbank, frisch aus `schema.sql`, 3.2-Installation, 2.x-Datenbank
  (nur `anmeldungen`, mit einer Zeile), jeweils zweiter Lauf ohne Wirkung; ausstehende Dateien, eine fehlerhafte Datei (Abbruch, Datei genannt,
  nach der Korrektur angewendet), eine Datenbank unterhalb der Baseline (Abbruch, nichts eingetragen) und eine gehaltene Sperre (Lauf wartet).
- Migration `001` (2026-12-17, MySQL 8.0): neue Datenbank, 3.2-Installation mit Anmeldungen, Installation auf Stand `000` und 2.x-Datenbank enden mit genau
  `fk_anmeldung_tenant RESTRICT RESTRICT`; Schema danach gleich einer Neuinstallation, Daten unverändert, zweiter Lauf ohne Wirkung. `DELETE` eines Tenants mit
  Anmeldungen scheitert mit Fehler 1451, ohne Anmeldungen gelingt es. Integration: `AnmeldungenTenantKeyTest`.
