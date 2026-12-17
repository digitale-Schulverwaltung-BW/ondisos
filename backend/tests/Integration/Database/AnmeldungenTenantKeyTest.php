<?php
declare(strict_types=1);

namespace Tests\Integration\Database;

use App\Config\Config;
use App\Config\Database;
use App\Database\MysqliMigrationDatabase;
use PHPUnit\Framework\TestCase;

/**
 * Migration 001: exactly one foreign key anmeldungen → tenants, without cascade.
 * Runs against the test database (database/schema.sql); creates two throw-away tenants.
 *
 * @group integration
 */
class AnmeldungenTenantKeyTest extends TestCase
{
    private const MIGRATION = __DIR__ . '/../../../migrations/001_anmeldungen_single_tenant_fk.sql';

    private \mysqli $db;
    /** @var list<int> */
    private array $tenants = [];

    protected function setUp(): void
    {
        $this->db = Database::getConnection();
    }

    protected function tearDown(): void
    {
        foreach ($this->tenants as $id) {
            $this->db->query("DELETE FROM anmeldungen WHERE tenant_id = {$id}");
            $this->db->query("DELETE FROM tenants WHERE id = {$id}");
        }
    }

    /** @return list<string> "name DELETE_RULE UPDATE_RULE" */
    private function keys(): array
    {
        $stmt = $this->db->prepare(
            "SELECT CONCAT(CONSTRAINT_NAME, ' ', DELETE_RULE, ' ', UPDATE_RULE) FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'anmeldungen' AND REFERENCED_TABLE_NAME = 'tenants' ORDER BY 1"
        );
        $stmt->execute();
        return array_map(static fn (array $r): string => (string)$r[0], $stmt->get_result()->fetch_all());
    }

    private function runMigration(): void
    {
        (new MysqliMigrationDatabase($this->db, Config::getInstance()->dbName))
            ->executeScript((string)file_get_contents(self::MIGRATION));
    }

    private function tenant(string $slug, int $registrations): int
    {
        $stmt = $this->db->prepare("INSERT INTO tenants (name, slug, api_secret, active) VALUES (?, ?, 'fk-test', 0)");
        $stmt->bind_param('ss', $slug, $slug);
        $stmt->execute();
        $id = (int)$this->db->insert_id;
        $this->tenants[] = $id;
        for ($i = 0; $i < $registrations; $i++) {
            $this->db->query("INSERT INTO anmeldungen (tenant_id, formular, data) VALUES ({$id}, 'fk-test', '{}')");
        }
        return $id;
    }

    public function testSchemaHasExactlyTheRestrictingKey(): void
    {
        $this->assertSame(['fk_anmeldung_tenant RESTRICT RESTRICT'], $this->keys());
    }

    public function testMigrationRemovesTheCascadingDuplicate(): void
    {
        // State of a 3.2 installation: an extra key with cascade, the named one without rules
        $this->db->query('ALTER TABLE anmeldungen DROP FOREIGN KEY fk_anmeldung_tenant');
        $this->db->query('ALTER TABLE anmeldungen ADD CONSTRAINT anmeldungen_ibfk_9 FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE');
        $this->db->query('ALTER TABLE anmeldungen ADD CONSTRAINT fk_anmeldung_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)');

        $this->runMigration();

        $this->assertSame(['fk_anmeldung_tenant RESTRICT RESTRICT'], $this->keys());
    }

    public function testMigrationCanRunTwice(): void
    {
        $this->runMigration();
        $this->runMigration();

        $this->assertSame(['fk_anmeldung_tenant RESTRICT RESTRICT'], $this->keys());
    }

    public function testTenantWithRegistrationsCannotBeDeleted(): void
    {
        $id = $this->tenant('fk-test-with', 1);

        $this->expectException(\mysqli_sql_exception::class);
        $this->expectExceptionCode(1451);
        $this->db->query("DELETE FROM tenants WHERE id = {$id}");
    }

    public function testTenantWithoutRegistrationsCanBeDeleted(): void
    {
        $id = $this->tenant('fk-test-without', 0);

        $this->db->query("DELETE FROM tenants WHERE id = {$id}");

        $this->assertSame(1, $this->db->affected_rows);
    }
}
