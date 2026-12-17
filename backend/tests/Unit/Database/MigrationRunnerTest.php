<?php
declare(strict_types=1);

namespace Tests\Unit\Database;

use App\Database\MigrationException;
use App\Database\MigrationRunner;
use PHPUnit\Framework\TestCase;

class MigrationRunnerTest extends TestCase
{
    private string $dir;
    private string $schemaFile;
    private FakeMigrationDatabase $db;
    private int $legacyCalls = 0;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ondisos-migrations-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/migrations', 0777, true);
        $this->schemaFile = $this->dir . '/schema.sql';
        file_put_contents(
            $this->schemaFile,
            "CREATE TABLE IF NOT EXISTS tenants (id INT);\n"
            . "CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(20));\n"
            . "INSERT IGNORE INTO schema_migrations (version, filename) VALUES ('000', 'baseline 3.2.3');\n"
        );
        $this->db = new FakeMigrationDatabase();
        $this->legacyCalls = 0;
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/migrations/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir . '/migrations');
        @unlink($this->schemaFile);
        rmdir($this->dir);
    }

    private function migration(string $name, string $sql = 'SELECT 1;'): void
    {
        file_put_contents($this->dir . '/migrations/' . $name, $sql);
    }

    private function runner(?string $schemaFile = null, ?\Closure $legacy = null): MigrationRunner
    {
        return new MigrationRunner(
            $this->db,
            $this->dir . '/migrations',
            $schemaFile ?? $this->schemaFile,
            $legacy ?? function (): void {
                $this->legacyCalls++;
            }
        );
    }

    /** A database that already has schema_migrations with the baseline. */
    private function migratedDatabase(): void
    {
        $this->db->withBaselineSchema()->createMigrationsTable();
        $this->db->record('000', 'baseline 3.2.3');
    }

    public function testVersionOfReadsTheThreeDigitPrefix(): void
    {
        $this->assertSame('001', MigrationRunner::versionOf('001_add_tenants_logo.sql'));
    }

    public function testVersionOfRejectsNamesWithoutThreeDigitPrefix(): void
    {
        $this->assertNull(MigrationRunner::versionOf('add_pdf_config_column.sql'));
        $this->assertNull(MigrationRunner::versionOf('1_x.sql'));
        $this->assertNull(MigrationRunner::versionOf('001_X.sql'));
    }

    public function testMigrationFilesAreSortedByVersionAndSkipOtherFiles(): void
    {
        $this->migration('010_c.sql');
        $this->migration('002_b.sql');
        $this->migration('001_a.sql');
        file_put_contents($this->dir . '/migrations/README.md', '#');

        $files = MigrationRunner::migrationFiles($this->dir . '/migrations');

        $this->assertSame(['001', '002', '010'], array_keys($files));
    }

    public function testMisnamedSqlFileIsRejected(): void
    {
        $this->migration('add_column.sql');

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('add_column.sql');
        MigrationRunner::migrationFiles($this->dir . '/migrations');
    }

    public function testVersionUsedTwiceIsRejected(): void
    {
        $this->migration('003_a.sql');
        $this->migration('003_b.sql');

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('003 used twice');
        MigrationRunner::migrationFiles($this->dir . '/migrations');
    }

    public function testBaselineVersionIsNotAllowedAsFile(): void
    {
        $this->migration('000_init.sql');

        $this->expectException(MigrationException::class);
        MigrationRunner::migrationFiles($this->dir . '/migrations');
    }

    public function testMissingMigrationsDirectoryIsAnError(): void
    {
        $this->expectException(MigrationException::class);
        MigrationRunner::migrationFiles($this->dir . '/nope');
    }

    public function testEmptyDatabaseIsCreatedFromTheSchemaFile(): void
    {
        $this->runner()->run();

        $this->assertSame([(string)file_get_contents($this->schemaFile)], $this->db->scripts);
        $this->assertSame([['000', 'baseline 3.2.3']], $this->db->recorded);
    }

    public function testEmptyDatabaseDoesNotRunTheLegacyUpgrade(): void
    {
        $this->runner()->run();

        $this->assertSame(0, $this->legacyCalls);
    }

    public function testMigrationsListedInTheSchemaFileAreNotRunAgain(): void
    {
        file_put_contents(
            $this->schemaFile,
            "CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(20));\n"
            . "INSERT IGNORE INTO schema_migrations (version, filename) VALUES ('000', 'baseline 3.2.3'), ('001', '001_a.sql');\n"
        );
        $this->migration('001_a.sql', 'ALTER 1;');

        $applied = $this->runner()->run();

        $this->assertSame([], $applied);
    }

    public function testEmptyDatabaseWithoutSchemaFileIsAnError(): void
    {
        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('database/schema.sql');
        $this->runner($this->dir . '/missing.sql')->run();
    }

    public function testSchemaFileWithoutSchemaMigrationsIsAnError(): void
    {
        file_put_contents($this->schemaFile, "CREATE TABLE IF NOT EXISTS tenants (id INT);\n");

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('outdated');
        $this->runner()->run();
    }

    public function testExistingDatabaseIsUpgradedByTheLegacyStepsAndGetsTheBaseline(): void
    {
        $this->db->withBaselineSchema();

        $this->runner()->run();

        $this->assertSame(1, $this->legacyCalls);
        $this->assertSame([['000', 'baseline 3.2.3']], $this->db->recorded);
    }

    public function testExistingDatabaseDoesNotImportTheSchemaFile(): void
    {
        $this->db->withBaselineSchema();

        $this->runner()->run();

        $this->assertSame([], $this->db->scripts);
    }

    public function testVersion2DatabaseWithOnlyAnmeldungenCountsAsExisting(): void
    {
        $this->db->tables['anmeldungen'] = ['id'];
        $legacy = function (): void {
            $this->legacyCalls++;
            $this->db->withBaselineSchema();
        };

        $this->runner(null, $legacy)->run();

        $this->assertSame(1, $this->legacyCalls);
        $this->assertSame([['000', 'baseline 3.2.3']], $this->db->recorded);
    }

    public function testExistingDatabaseBelowTheBaselineIsRejectedWithoutRecording(): void
    {
        $this->db->withBaselineSchema();
        $this->db->tables['signature_handoffs'] = ['pen_color'];

        try {
            $this->runner()->run();
            $this->fail('expected MigrationException');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('signature_handoffs.background_color', $e->getMessage());
        }
        $this->assertSame([], $this->db->recorded);
        $this->assertFalse($this->db->tableExists('schema_migrations'));
    }

    public function testMissingBaselineTableIsNamed(): void
    {
        $this->db->withBaselineSchema();
        unset($this->db->tables['form_drafts']);

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('missing: form_drafts');
        $this->runner()->run();
    }

    public function testFailingLegacyUpgradeIsReportedWithoutRecording(): void
    {
        $this->db->tables['tenants'] = ['id'];
        $legacy = static function (): void {
            throw new \RuntimeException("Unknown column 'active'");
        };

        try {
            $this->runner(null, $legacy)->run();
            $this->fail('expected MigrationException');
        } catch (MigrationException $e) {
            $this->assertStringContainsString("Unknown column 'active'", $e->getMessage());
        }
        $this->assertSame([], $this->db->recorded);
    }

    public function testPendingMigrationsRunInOrderAndAreRecorded(): void
    {
        $this->migratedDatabase();
        $this->migration('002_b.sql', 'B;');
        $this->migration('001_a.sql', 'A;');

        $applied = $this->runner()->run();

        $this->assertSame(['001_a.sql', '002_b.sql'], $applied);
        $this->assertSame(['A;', 'B;'], $this->db->scripts);
        $this->assertSame([['000', 'baseline 3.2.3'], ['001', '001_a.sql'], ['002', '002_b.sql']], $this->db->recorded);
    }

    public function testAppliedMigrationsAreSkipped(): void
    {
        $this->migratedDatabase();
        $this->db->record('001', '001_a.sql');
        $this->migration('001_a.sql', 'A;');
        $this->migration('002_b.sql', 'B;');

        $applied = $this->runner()->run();

        $this->assertSame(['002_b.sql'], $applied);
    }

    public function testSecondRunAppliesNothing(): void
    {
        $this->migratedDatabase();
        $this->migration('001_a.sql', 'A;');
        $this->runner()->run();

        $applied = $this->runner()->run();

        $this->assertSame([], $applied);
    }

    public function testLegacyUpgradeDoesNotRunOnceSchemaMigrationsExists(): void
    {
        $this->migratedDatabase();

        $this->runner()->run();

        $this->assertSame(0, $this->legacyCalls);
    }

    public function testFailingMigrationNamesTheFileAndStopsTheRun(): void
    {
        $this->migratedDatabase();
        $this->migration('001_a.sql', 'A;');
        $this->migration('002_broken.sql', 'FAIL;');
        $this->migration('003_c.sql', 'C;');

        try {
            $this->runner()->run();
            $this->fail('expected MigrationException');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('Migration 002_broken.sql failed: syntax error near FAIL', $e->getMessage());
        }
        $this->assertSame([['000', 'baseline 3.2.3'], ['001', '001_a.sql']], $this->db->recorded);
        $this->assertSame(['A;'], $this->db->scripts);
    }

    public function testLockIsTakenFirstAndReleasedLast(): void
    {
        $this->migratedDatabase();
        $this->migration('001_a.sql', 'A;');

        $this->runner()->run();

        $this->assertSame(['lock', 'script', 'unlock'], $this->db->events);
    }

    public function testLockIsReleasedWhenAMigrationFails(): void
    {
        $this->migratedDatabase();
        $this->migration('001_a.sql', 'FAIL;');

        try {
            $this->runner()->run();
        } catch (MigrationException) {
        }

        $this->assertSame('unlock', end($this->db->events));
    }

    public function testNothingRunsWithoutTheLock(): void
    {
        $this->migratedDatabase();
        $this->db->lockAvailable = false;
        $this->migration('001_a.sql', 'A;');

        try {
            $this->runner()->run();
        } catch (MigrationException) {
        }

        $this->assertSame([], $this->db->scripts);
    }
}
