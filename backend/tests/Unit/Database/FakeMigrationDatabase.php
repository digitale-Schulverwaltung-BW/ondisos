<?php
declare(strict_types=1);

namespace Tests\Unit\Database;

use App\Database\MigrationDatabase;
use App\Database\MigrationException;

/**
 * In-memory MigrationDatabase: tables and columns as sets, scripts are recorded instead of run.
 * A script containing "FAIL" throws; a script containing "CREATE TABLE IF NOT EXISTS schema_migrations"
 * creates that table and records the versions of its INSERT, like database/schema.sql.
 */
final class FakeMigrationDatabase implements MigrationDatabase
{
    /** @var array<string,list<string>> table => columns */
    public array $tables = [];
    /** @var list<array{0:string,1:string}> */
    public array $recorded = [];
    /** @var list<string> */
    public array $scripts = [];
    /** @var list<string> */
    public array $events = [];
    public bool $lockAvailable = true;

    public function lock(int $timeoutSeconds): void
    {
        if (!$this->lockAvailable) {
            throw new MigrationException('lock timeout');
        }
        $this->events[] = 'lock';
    }

    public function unlock(): void
    {
        $this->events[] = 'unlock';
    }

    public function tableExists(string $table): bool
    {
        return isset($this->tables[$table]);
    }

    public function columnExists(string $table, string $column): bool
    {
        return in_array($column, $this->tables[$table] ?? [], true);
    }

    public function createMigrationsTable(): void
    {
        $this->tables['schema_migrations'] ??= ['version', 'filename', 'applied_at'];
    }

    public function appliedVersions(): array
    {
        return array_map(static fn (array $row): string => $row[0], $this->recorded);
    }

    public function executeScript(string $sql): void
    {
        $this->events[] = 'script';
        if (str_contains($sql, 'FAIL')) {
            throw new \RuntimeException('syntax error near FAIL');
        }
        $this->scripts[] = $sql;
        if (str_contains($sql, 'CREATE TABLE IF NOT EXISTS schema_migrations')) {
            $this->createMigrationsTable();
            preg_match_all("/\('(\d{3})', '([^']*)'\)/", $sql, $m, PREG_SET_ORDER);
            foreach ($m as $row) {
                $this->record($row[1], $row[2]);
            }
        }
    }

    public function record(string $version, string $filename): void
    {
        $this->recorded[] = [$version, $filename];
    }

    /** A database at the baseline, as an installation up to 3.2.3 has it. */
    public function withBaselineSchema(): self
    {
        foreach (\App\Database\MigrationRunner::BASELINE_TABLES as $table) {
            $this->tables[$table] = [];
        }
        foreach (\App\Database\MigrationRunner::BASELINE_COLUMNS as [$table, $column]) {
            $this->tables[$table][] = $column;
        }
        return $this;
    }
}
