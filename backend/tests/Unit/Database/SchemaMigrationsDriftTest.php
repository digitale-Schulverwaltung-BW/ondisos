<?php
declare(strict_types=1);

namespace Tests\Unit\Database;

use App\Database\MigrationRunner;
use App\Database\MysqliMigrationDatabase;
use PHPUnit\Framework\TestCase;

/**
 * database/schema.sql must describe the state after every migration in backend/migrations/: a new installation imports
 * it and starts with nothing pending. These checks catch a migration that was not carried over.
 */
class SchemaMigrationsDriftTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    private function schema(): string
    {
        return (string)file_get_contents(self::ROOT . '/database/schema.sql');
    }

    private static function normalize(string $sql): string
    {
        return strtolower(trim((string)preg_replace('/\s+/', ' ', $sql)));
    }

    private function tableDefinition(string $table): string
    {
        $found = preg_match('/CREATE TABLE IF NOT EXISTS ' . $table . ' \((.*?)\n\) ENGINE=InnoDB/s', $this->schema(), $m);
        $this->assertSame(1, $found, "schema.sql: CREATE TABLE {$table} missing");
        return $m[1];
    }

    public function testSchemaMigrationsTableMatchesTheRunner(): void
    {
        $this->assertSame(1, preg_match('/CREATE TABLE IF NOT EXISTS schema_migrations .*?;/s', $this->schema(), $m));

        $this->assertSame(self::normalize(MysqliMigrationDatabase::CREATE_TABLE_SQL . ';'), self::normalize($m[0]));
    }

    public function testSchemaRecordsTheBaselineAndEveryMigration(): void
    {
        $this->assertSame(1, preg_match('/INSERT IGNORE INTO schema_migrations \(version, filename\) VALUES(.*?);/s', $this->schema(), $m));
        preg_match_all("/\('(\d{3})', '([^']*)'\)/", $m[1], $rows, PREG_SET_ORDER);
        $recorded = [];
        foreach ($rows as $row) {
            $recorded[$row[1]] = $row[2];
        }

        $expected = [MigrationRunner::BASELINE_VERSION => MigrationRunner::BASELINE_LABEL];
        foreach (MigrationRunner::migrationFiles(self::ROOT . '/backend/migrations') as $version => $path) {
            $expected[$version] = basename($path);
        }
        $this->assertSame($expected, $recorded, 'add each migration to the INSERT at the end of database/schema.sql');
    }

    public function testSchemaHasEveryBaselineTable(): void
    {
        foreach (MigrationRunner::BASELINE_TABLES as $table) {
            $this->tableDefinition($table);
        }
    }

    public function testSchemaHasEveryBaselineColumn(): void
    {
        foreach (MigrationRunner::BASELINE_COLUMNS as [$table, $column]) {
            $this->assertMatchesRegularExpression('/^\s*' . $column . '\s/m', $this->tableDefinition($table), "{$table}.{$column}");
        }
    }

    public function testAnmeldungenHasOneRestrictingKeyToTenants(): void
    {
        $definition = $this->tableDefinition('anmeldungen');

        $this->assertSame(1, substr_count($definition, 'FOREIGN KEY'));
        $this->assertMatchesRegularExpression(
            '/CONSTRAINT fk_anmeldung_tenant FOREIGN KEY \(tenant_id\)\s+REFERENCES tenants\(id\) ON DELETE RESTRICT ON UPDATE RESTRICT/',
            $definition
        );
    }

    public function testComposePassesAutoMigrateToTheBackend(): void
    {
        $compose = (string)file_get_contents(self::ROOT . '/docker-compose.yml');

        $this->assertStringContainsString('- AUTO_MIGRATE=${AUTO_MIGRATE:-true}', $compose);
    }

    public function testEntrypointSkipsTheMigrationOnlyWhenAutoMigrateIsFalse(): void
    {
        $entrypoint = (string)file_get_contents(self::ROOT . '/backend/docker/entrypoint.sh');

        $this->assertStringContainsString('if [ "${AUTO_MIGRATE:-true}" = "false" ]; then', $entrypoint);
        $this->assertSame(1, substr_count($entrypoint, 'php /var/www/html/migrate.php'));
    }
}
