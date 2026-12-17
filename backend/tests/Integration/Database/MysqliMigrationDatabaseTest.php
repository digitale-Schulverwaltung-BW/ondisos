<?php
declare(strict_types=1);

namespace Tests\Integration\Database;

use App\Config\Config;
use App\Config\Database;
use App\Database\MigrationException;
use App\Database\MysqliMigrationDatabase;
use PHPUnit\Framework\TestCase;

/**
 * MySQL-specific parts of the migration runner against the test database (schema from database/schema.sql).
 * Works on its own table mig_test_items, dropped after each test.
 *
 * @group integration
 */
class MysqliMigrationDatabaseTest extends TestCase
{
    private const TABLE = 'mig_test_items';
    private \mysqli $db;
    private MysqliMigrationDatabase $migrations;

    protected function setUp(): void
    {
        $this->db = Database::getConnection();
        $this->migrations = new MysqliMigrationDatabase($this->db, Config::getInstance()->dbName);
        $this->db->query('DROP TABLE IF EXISTS ' . self::TABLE);
    }

    protected function tearDown(): void
    {
        $this->db->query('DROP TABLE IF EXISTS ' . self::TABLE);
        $this->migrations->unlock();
    }

    private function addColumnScript(): string
    {
        return "SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . self::TABLE . "' AND COLUMN_NAME = 'note') = 0,
    'ALTER TABLE " . self::TABLE . " ADD COLUMN note VARCHAR(20) NULL',
    'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;";
    }

    public function testSchemaFromSchemaSqlHasTheBaselineRow(): void
    {
        $this->assertContains('000', $this->migrations->appliedVersions());
    }

    public function testScriptRunsEveryStatement(): void
    {
        $this->migrations->executeScript(
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . " (id INT PRIMARY KEY);\n"
            . 'INSERT INTO ' . self::TABLE . " VALUES (1), (2);\n"
            . 'SELECT COUNT(*) FROM ' . self::TABLE . ';'
        );

        $this->assertSame(2, (int)$this->db->query('SELECT COUNT(*) FROM ' . self::TABLE)->fetch_row()[0]);
    }

    public function testIdempotentAddColumnPatternCanRunTwice(): void
    {
        $this->migrations->executeScript('CREATE TABLE ' . self::TABLE . ' (id INT PRIMARY KEY);');

        $this->migrations->executeScript($this->addColumnScript());
        $this->migrations->executeScript($this->addColumnScript());

        $this->assertTrue($this->migrations->columnExists(self::TABLE, 'note'));
    }

    public function testFailingStatementThrowsAndKeepsTheStatementsBeforeIt(): void
    {
        try {
            $this->migrations->executeScript(
                'CREATE TABLE ' . self::TABLE . " (id INT PRIMARY KEY);\n"
                . "ALTER TABLE mig_test_missing ADD COLUMN x INT;\n"
            );
            $this->fail('expected an exception');
        } catch (\mysqli_sql_exception | MigrationException $e) {
            $this->assertStringContainsString('mig_test_missing', $e->getMessage());
        }

        $this->assertTrue($this->migrations->tableExists(self::TABLE));
        $this->assertSame(1, (int)$this->db->query('SELECT 1')->fetch_row()[0], 'connection usable after the failure');
    }

    public function testSecondConnectionCannotTakeTheLock(): void
    {
        $this->migrations->lock(1);
        $config = Config::getInstance();
        $other = new \mysqli($config->dbHost, $config->dbUser, $config->dbPass, $config->dbName, $config->dbPort);

        try {
            $this->expectException(MigrationException::class);
            (new MysqliMigrationDatabase($other, $config->dbName))->lock(0);
        } finally {
            $other->close();
        }
    }
}
