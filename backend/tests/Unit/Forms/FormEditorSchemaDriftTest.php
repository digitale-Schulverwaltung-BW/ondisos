<?php
declare(strict_types=1);

namespace Tests\Unit\Forms;

use PHPUnit\Framework\TestCase;

/**
 * The form-editor tables are defined twice (schema.sql for new installs, LegacySchemaUpgrade for databases from before
 * versioned migrations). This keeps them from drifting apart.
 */
class FormEditorSchemaDriftTest extends TestCase
{
    private const TABLES = ['form_resources', 'form_drafts', 'form_revisions'];

    /** @return array<string,string> table => normalized definition */
    private function definitions(string $sql): array
    {
        $out = [];
        foreach (self::TABLES as $table) {
            $this->assertSame(1, preg_match('/CREATE TABLE IF NOT EXISTS ' . $table . ' \((.*?)\) ENGINE=InnoDB/s', $sql, $m), "{$table} missing");
            $out[$table] = strtolower(preg_replace('/\s+/', ' ', trim($m[1])));
        }
        return $out;
    }

    public function testBothDefinitionsAreIdentical(): void
    {
        $root = __DIR__ . '/../../../..';
        $schema  = $this->definitions((string)file_get_contents($root . '/database/schema.sql'));
        $legacy  = $this->definitions((string)file_get_contents($root . '/backend/src/Database/LegacySchemaUpgrade.php'));

        $this->assertSame($schema, $legacy, 'schema.sql vs backend/src/Database/LegacySchemaUpgrade.php');
    }
}
