<?php
declare(strict_types=1);

namespace App\Database;

/**
 * What MigrationRunner needs from the database. MysqliMigrationDatabase is the real implementation;
 * the unit tests use an in-memory fake.
 */
interface MigrationDatabase
{
    /**
     * Take the server-wide migration lock (GET_LOCK), waiting at most $timeoutSeconds.
     *
     * @throws MigrationException when the lock is held by another process for longer than that
     */
    public function lock(int $timeoutSeconds): void;

    public function unlock(): void;

    public function tableExists(string $table): bool;

    public function columnExists(string $table, string $column): bool;

    /** Create schema_migrations if it does not exist (same definition as database/schema.sql). */
    public function createMigrationsTable(): void;

    /** @return list<string> versions recorded in schema_migrations */
    public function appliedVersions(): array;

    /**
     * Run an SQL script with several statements. Stops at the first failing statement.
     * Statements before it stay applied (DDL commits implicitly in MySQL).
     */
    public function executeScript(string $sql): void;

    public function record(string $version, string $filename): void;
}
