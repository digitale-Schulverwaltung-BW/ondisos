<?php
declare(strict_types=1);

namespace Tests\Unit\Database;

use App\Database\MysqliMigrationDatabase;
use PHPUnit\Framework\TestCase;

class MysqliMigrationDatabaseTest extends TestCase
{
    public function testScriptWithStatementsHasStatements(): void
    {
        $this->assertTrue(MysqliMigrationDatabase::hasStatements("-- add a column\nALTER TABLE t ADD c INT;"));
    }

    public function testCommentOnlyScriptHasNoStatements(): void
    {
        $this->assertFalse(MysqliMigrationDatabase::hasStatements("-- nothing yet\n/* block\ncomment */\n# hash\n;\n"));
    }
}
