# Datenbank-Migrationen

Versionierte Schemaänderungen ab 3.2.4; der Stand davor (3.2.3) ist die Baseline `000`. `migrate.php` wendet ausstehende Dateien beim Start des Backends an
und trägt sie in `schema_migrations` ein.

- Name: `NNN_beschreibung.sql`, dreistellig fortlaufend ab `001` (z. B. `001_add_tenants_logo.sql`).
- Idempotent schreiben: MySQL kann DDL nicht zurückrollen; eine abgebrochene Datei läuft beim nächsten Start von vorn.
- Dieselbe Änderung in `database/schema.sql` nachziehen und dort die Version in `schema_migrations` eintragen.

Ausführlich: [docs/entwicklung/migrationen.md](../../docs/entwicklung/migrationen.md).
