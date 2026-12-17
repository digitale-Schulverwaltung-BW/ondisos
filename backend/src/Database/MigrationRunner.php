<?php
declare(strict_types=1);

namespace App\Database;

use Closure;
use Throwable;

/**
 * Versioned database migrations (backend/migrations/NNN_description.sql), run by migrate.php on every
 * container start.
 *
 * Applied migrations are listed in the table schema_migrations. One run:
 *  1. Take the lock (GET_LOCK), so two processes never migrate at the same time.
 *  2. Starting state, only when schema_migrations does not exist yet:
 *     - Empty database (none of the Ondisos tables): import database/schema.sql. It holds the complete current
 *       schema and records the baseline and every migration as applied.
 *     - Existing installation from before versioned migrations: bring it to the baseline with the idempotent
 *       legacy upgrade (the former steps of migrate.php), check that the baseline tables and columns exist
 *       (otherwise abort with instructions) and record the baseline.
 *  3. Apply every pending file in file name order, each followed by its row in schema_migrations.
 *     The first failure stops the run; the file is named in the exception.
 *
 * MySQL commits DDL implicitly, so a failed file cannot be rolled back: statements before the failing one stay
 * applied and the file runs again on the next start. Migration files must therefore be idempotent
 * (docs/entwicklung/migrationen.md).
 */
final class MigrationRunner
{
    /** Version recorded for the schema of 3.2.3 (the state before versioned migrations, introduced with 3.2.4). Files start at 001. */
    public const BASELINE_VERSION = '000';
    public const BASELINE_LABEL = 'baseline 3.2.3';

    /** File names: three-digit version, underscore, description. */
    public const FILE_PATTERN = '/^(\d{3})_[a-z0-9][a-z0-9_-]*\.sql$/';

    /** Tables that identify an existing Ondisos database (anmeldungen alone: 2.x). */
    private const EXISTING_MARKERS = ['tenants', 'anmeldungen'];

    /** Tables and columns of the baseline: checked before an existing database is adopted. */
    public const BASELINE_TABLES = [
        'tenants', 'tenant_admins', 'form_configs', 'form_resources', 'form_drafts', 'form_revisions',
        'anmeldungen', 'admin_two_factor', 'admin_recovery_codes', 'signature_handoffs',
    ];
    public const BASELINE_COLUMNS = [
        ['tenants', 'slug'],
        ['tenants', 'origin'],
        ['tenants', 'admin_allowed_networks'],
        ['tenant_admins', 'active'],
        ['anmeldungen', 'tenant_id'],
        ['anmeldungen', 'pdf_config'],
        ['signature_handoffs', 'background_color'],
    ];

    private const LOCK_TIMEOUT_SECONDS = 120;

    /** @var Closure(string): void */
    private Closure $log;

    /**
     * @param string               $migrationsDir directory with the NNN_*.sql files
     * @param string|null          $schemaFile    database/schema.sql (null or missing: an empty database is an error)
     * @param Closure(): void      $legacyUpgrade brings a pre-baseline database to the baseline (idempotent)
     * @param Closure(string): void|null $log     progress output
     */
    public function __construct(
        private readonly MigrationDatabase $db,
        private readonly string $migrationsDir,
        private readonly ?string $schemaFile,
        private readonly Closure $legacyUpgrade,
        ?Closure $log = null,
    ) {
        $this->log = $log ?? static function (string $line): void {
        };
    }

    /**
     * Bring the schema up to date.
     *
     * @return list<string> file names applied in this run
     * @throws MigrationException
     */
    public function run(): array
    {
        $files = self::migrationFiles($this->migrationsDir);

        $this->db->lock(self::LOCK_TIMEOUT_SECONDS);
        try {
            if (!$this->db->tableExists('schema_migrations')) {
                $this->bootstrap();
            }

            $applied = array_flip($this->db->appliedVersions());
            $appliedNow = [];
            foreach ($files as $version => $path) {
                if (isset($applied[$version])) {
                    continue;
                }
                $name = basename($path);
                ($this->log)("Applying migration {$name}");
                try {
                    $this->db->executeScript(self::read($path));
                    $this->db->record($version, $name);
                } catch (Throwable $e) {
                    throw new MigrationException(
                        "Migration {$name} failed: {$e->getMessage()}\n"
                        . "Statements before the failing one may already be applied (MySQL commits DDL implicitly). "
                        . "Fix the cause, then restart; the file runs again from the start.",
                        0,
                        $e
                    );
                }
                $appliedNow[] = $name;
            }
        } finally {
            $this->db->unlock();
        }

        ($this->log)($appliedNow === []
            ? 'Schema is up to date'
            : 'Applied ' . count($appliedNow) . ' migration(s): ' . implode(', ', $appliedNow));
        return $appliedNow;
    }

    /**
     * Migration files in execution order.
     *
     * @return array<string,string> version => path, sorted by version
     * @throws MigrationException on a misnamed .sql file or a version used twice
     */
    public static function migrationFiles(string $dir): array
    {
        if (!is_dir($dir)) {
            throw new MigrationException("Migrations directory not found: {$dir}");
        }
        $files = [];
        foreach (scandir($dir) ?: [] as $name) {
            if (!str_ends_with($name, '.sql')) {
                continue;
            }
            $version = self::versionOf($name);
            if ($version === null) {
                throw new MigrationException(
                    "Migration file name not valid: {$name} (expected NNN_description.sql, e.g. 001_add_x.sql)"
                );
            }
            if ($version === self::BASELINE_VERSION) {
                throw new MigrationException("Version 000 is the baseline; migration files start at 001: {$name}");
            }
            if (isset($files[$version])) {
                throw new MigrationException(
                    "Migration version {$version} used twice: " . basename($files[$version]) . ", {$name}"
                );
            }
            $files[$version] = $dir . '/' . $name;
        }
        ksort($files, SORT_STRING);
        return $files;
    }

    /** "001_add_x.sql" → "001"; null when the name does not follow the pattern. */
    public static function versionOf(string $filename): ?string
    {
        return preg_match(self::FILE_PATTERN, $filename, $m) === 1 ? $m[1] : null;
    }

    /** Create schema_migrations and record the starting state. */
    private function bootstrap(): void
    {
        $existing = false;
        foreach (self::EXISTING_MARKERS as $table) {
            if ($this->db->tableExists($table)) {
                $existing = true;
                break;
            }
        }

        if (!$existing) {
            $this->createFromSchema();
            return;
        }

        ($this->log)('Existing database without schema_migrations: upgrading to the baseline (' . self::BASELINE_LABEL . ')');
        try {
            ($this->legacyUpgrade)();
        } catch (Throwable $e) {
            throw new MigrationException(
                "Upgrade of the existing database to the baseline failed: {$e->getMessage()}\n"
                . self::adoptionHelp(),
                0,
                $e
            );
        }

        $missing = $this->missingBaselineParts();
        if ($missing !== []) {
            throw new MigrationException(
                'Existing database is not at the baseline (' . self::BASELINE_LABEL . '); missing: '
                . implode(', ', $missing) . "\n" . self::adoptionHelp()
            );
        }

        $this->db->createMigrationsTable();
        $this->db->record(self::BASELINE_VERSION, self::BASELINE_LABEL);
        ($this->log)('Recorded baseline ' . self::BASELINE_VERSION);
    }

    private function createFromSchema(): void
    {
        if ($this->schemaFile === null || !is_file($this->schemaFile)) {
            throw new MigrationException(
                "Empty database, and the schema file was not found"
                . ($this->schemaFile !== null ? " ({$this->schemaFile})" : '') . ".\n"
                . 'Import database/schema.sql from the repository into the database '
                . '(mysql -u <user> -p <database> < database/schema.sql), then start again.'
            );
        }

        ($this->log)('Empty database: creating the schema from ' . basename($this->schemaFile));
        try {
            $this->db->executeScript(self::read($this->schemaFile));
        } catch (Throwable $e) {
            throw new MigrationException("Import of {$this->schemaFile} failed: {$e->getMessage()}", 0, $e);
        }
        if (!$this->db->tableExists('schema_migrations')) {
            throw new MigrationException(
                basename($this->schemaFile) . ' does not create schema_migrations: the schema file is outdated.'
            );
        }
    }

    /** @return list<string> "table" or "table.column" entries the baseline needs but the database lacks */
    private function missingBaselineParts(): array
    {
        $missing = [];
        foreach (self::BASELINE_TABLES as $table) {
            if (!$this->db->tableExists($table)) {
                $missing[] = $table;
            }
        }
        foreach (self::BASELINE_COLUMNS as [$table, $column]) {
            if (!in_array($table, $missing, true) && !$this->db->columnExists($table, $column)) {
                $missing[] = "{$table}.{$column}";
            }
        }
        return $missing;
    }

    private static function adoptionHelp(): string
    {
        return 'Nothing was recorded in schema_migrations, so the next start tries again. '
            . 'Compare the database with database/schema.sql and add what is missing by hand, '
            . 'or restore the backup taken before the update. '
            . 'Details: docs/betreiber/betrieb.md, section "Datenbank-Migrationen".';
    }

    private static function read(string $path): string
    {
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new MigrationException("Cannot read {$path}");
        }
        return $sql;
    }
}
