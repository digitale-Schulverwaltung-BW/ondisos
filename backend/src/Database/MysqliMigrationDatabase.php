<?php
declare(strict_types=1);

namespace App\Database;

use mysqli;
use mysqli_result;

/**
 * MigrationDatabase on a mysqli connection (MySQL 8). The lock is a named lock of the server (GET_LOCK), held by
 * this connection; MySQL releases it by itself when the connection ends.
 */
final class MysqliMigrationDatabase implements MigrationDatabase
{
    /** Same definition as in database/schema.sql (SchemaMigrationsDriftTest). */
    public const CREATE_TABLE_SQL = "CREATE TABLE IF NOT EXISTS schema_migrations (
    version    VARCHAR(20)  NOT NULL PRIMARY KEY,
    filename   VARCHAR(255) NOT NULL,
    applied_at DATETIME     DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    private readonly string $lockName;

    public function __construct(private readonly mysqli $db, private readonly string $dbName)
    {
        // Named locks are server-wide: include the database so installations sharing a server do not wait for each other.
        $this->lockName = substr('ondisos_migrate.' . $dbName, 0, 64);
    }

    public function lock(int $timeoutSeconds): void
    {
        $name = $this->lockName; // bind_param takes references, a readonly property cannot be one
        $stmt = $this->db->prepare('SELECT GET_LOCK(?, ?) AS got');
        $stmt->bind_param('si', $name, $timeoutSeconds);
        $stmt->execute();
        $got = $stmt->get_result()->fetch_assoc()['got'] ?? null;
        $stmt->close();
        if ((int)$got !== 1) {
            throw new MigrationException(
                "Another process has been migrating this database for more than {$timeoutSeconds} s "
                . "(lock {$this->lockName}). Wait for it to finish, then start again."
            );
        }
    }

    public function unlock(): void
    {
        $name = $this->lockName;
        $stmt = $this->db->prepare('SELECT RELEASE_LOCK(?)');
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $stmt->get_result();
        $stmt->close();
    }

    public function tableExists(string $table): bool
    {
        return $this->count(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [$this->dbName, $table]
        ) > 0;
    }

    public function columnExists(string $table, string $column): bool
    {
        return $this->count(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$this->dbName, $table, $column]
        ) > 0;
    }

    public function createMigrationsTable(): void
    {
        $this->db->query(self::CREATE_TABLE_SQL);
    }

    public function appliedVersions(): array
    {
        $versions = [];
        $result = $this->db->query('SELECT version FROM schema_migrations ORDER BY version');
        if ($result instanceof mysqli_result) {
            while ($row = $result->fetch_row()) {
                $versions[] = (string)$row[0];
            }
            $result->free();
        }
        return $versions;
    }

    public function executeScript(string $sql): void
    {
        if (!self::hasStatements($sql)) {
            return;
        }
        // With mysqli in exception mode (PHP 8.1+ default), multi_query/next_result throw at the failing statement;
        // the errno check covers connections configured otherwise.
        $ok = $this->db->multi_query($sql);
        do {
            $result = $this->db->store_result();
            if ($result instanceof mysqli_result) {
                $result->free();
            }
        } while ($ok && $this->db->more_results() && $this->db->next_result());
        if (!$ok || $this->db->errno !== 0) {
            throw new MigrationException("MySQL error {$this->db->errno}: {$this->db->error}");
        }
    }

    public function record(string $version, string $filename): void
    {
        $stmt = $this->db->prepare('INSERT INTO schema_migrations (version, filename) VALUES (?, ?)');
        $stmt->bind_param('ss', $version, $filename);
        $stmt->execute();
        $stmt->close();
    }

    /** False for a script that is empty or only comments (MySQL rejects it with "Query was empty"). */
    public static function hasStatements(string $sql): bool
    {
        $withoutComments = preg_replace(['~/\*.*?\*/~s', '~^\s*(--|#).*$~m'], '', $sql) ?? $sql;
        return trim(str_replace(';', '', $withoutComments)) !== '';
    }

    /** @param list<string> $params */
    private function count(string $sql, array $params): int
    {
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param(str_repeat('s', count($params)), ...$params);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();
        $stmt->close();
        return (int)($row[0] ?? 0);
    }
}
