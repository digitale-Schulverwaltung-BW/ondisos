<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("This script may only be run from the command line.\n");
}

require_once __DIR__ . '/vendor/autoload.php';

use App\Config\Database;
use App\Config\EnvLoader;
use App\Database\LegacySchemaUpgrade;
use App\Database\MigrationRunner;
use App\Database\MysqliMigrationDatabase;
use App\Services\SecretPolicy;

$envFile = __DIR__ . '/.env';
if (!file_exists($envFile)) {
    fwrite(STDERR, "Error: .env file not found at {$envFile}\n");
    exit(1);
}

EnvLoader::load($envFile);

$apiSecret = EnvLoader::get('API_SECRET_KEY');
if (empty($apiSecret)) {
    fwrite(STDERR, "Error: API_SECRET_KEY not set in .env\n");
    exit(1);
}

// Never seed/adopt a publicly known secret in production (see SecretPolicy).
$apiSecretAcceptable = SecretPolicy::isAcceptable((string)$apiSecret);
if (!$apiSecretAcceptable && SecretPolicy::isProduction()) {
    fwrite(STDERR, "Error: API_SECRET_KEY is a known default/placeholder. Generate one: openssl rand -hex 32\n");
    exit(1);
}

try {
    $db = Database::getConnection();
} catch (\RuntimeException $e) {
    fwrite(STDERR, "Error: Cannot connect to database — {$e->getMessage()}\n");
    $hint = Database::connectionHint($e->getMessage());
    if ($hint !== null) {
        fwrite(STDERR, "\n{$hint}\n");
    }
    exit(1);
}

$dbName = EnvLoader::require('DB_NAME');
$log = static function (string $line): void {
    echo $line . "\n";
};

// Schema: versioned migrations (backend/migrations/, table schema_migrations). An existing database from before
// versioned migrations is brought to the baseline once by LegacySchemaUpgrade (the former steps of this script).
// database/schema.sql is only needed for an empty database (Docker: MySQL imports it when the volume is created).
try {
    echo "Schema migrations:\n";
    $runner = new MigrationRunner(
        new MysqliMigrationDatabase($db, $dbName),
        __DIR__ . '/migrations',
        dirname(__DIR__) . '/database/schema.sql',
        Closure::fromCallable(new LegacySchemaUpgrade($db, $dbName, (string)$apiSecret, $log)),
        $log
    );
    $runner->run();
} catch (\Throwable $e) {
    fwrite(STDERR, "Migration failed: {$e->getMessage()}\n");
    exit(1);
}

// Tasks on every run, independent of the schema version
try {
    // Tenant 1 must exist (schema.sql and the legacy upgrade create it; a database restored without it needs it)
    echo "Ensure default tenant... ";
    $stmt = $db->prepare(
        "INSERT IGNORE INTO tenants (id, name, slug, api_secret, active, created_at) VALUES (1, 'Default', 'default', ?, 1, NOW())"
    );
    $stmt->bind_param('s', $apiSecret);
    $stmt->execute();
    echo ($stmt->affected_rows > 0 ? "OK" : "SKIPPED (already exists)") . "\n";
    $stmt->close();

    // schema.sql seeds tenant 1 with a placeholder secret, and INSERT IGNORE above
    // does not touch an existing row. Adopt API_SECRET_KEY so tenant 1 never keeps
    // a publicly known secret.
    $stmt = $db->prepare("SELECT api_secret FROM tenants WHERE id = 1");
    $stmt->execute();
    $seedRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($seedRow !== null && SecretPolicy::isPlaceholder((string)$seedRow['api_secret'])) {
        echo "Replace placeholder secret of default tenant... ";
        if ($apiSecretAcceptable) {
            $stmt = $db->prepare("UPDATE tenants SET api_secret = ? WHERE id = 1");
            $stmt->bind_param('s', $apiSecret);
            $stmt->execute();
            $stmt->close();
            echo "OK\n";
        } else {
            echo "SKIPPED (API_SECRET_KEY is a dev default; tenant stays locked until a real secret is set)\n";
        }
    }

    // Move existing flat uploads to uploads/tenant-1/ (3.0 file isolation)
    echo "Move existing uploads to uploads/tenant-1/... ";
    $uploadsDir  = __DIR__ . '/uploads';
    $tenant1Dir  = $uploadsDir . '/tenant-1';

    if (is_dir($uploadsDir)) {
        if (!is_dir($tenant1Dir)) {
            mkdir($tenant1Dir, 0755, true);
        }

        $moved   = 0;
        $skipped = 0;
        foreach (new DirectoryIterator($uploadsDir) as $item) {
            // Only move direct-child files — skip subdirectories and dot entries
            if (!$item->isFile()) {
                continue;
            }
            $src  = $item->getPathname();
            $dest = $tenant1Dir . '/' . $item->getFilename();

            if (file_exists($dest)) {
                // Idempotent: already moved in a previous run — skip
                $skipped++;
                continue;
            }

            if (rename($src, $dest)) {
                $moved++;
                echo "\n  Moved: " . $item->getFilename();
            } else {
                echo "\n  WARNING: Could not move " . $item->getFilename();
            }
        }
        echo ($moved + $skipped > 0 ? "\n" : "") . "OK ({$moved} moved, {$skipped} already in place)\n";
    } else {
        echo "SKIPPED (uploads/ directory does not exist)\n";
    }

    // Expired handoffs of all tenants (the API deletes them per tenant on the next create)
    echo "Delete expired signature handoffs... ";
    $now = time();
    $stmt = $db->prepare('DELETE FROM signature_handoffs WHERE expires_at <= ?');
    $stmt->bind_param('i', $now);
    $stmt->execute();
    echo "OK ({$stmt->affected_rows})\n";
    $stmt->close();

    echo "Migration complete.\n";
} catch (\Throwable $e) {
    fwrite(STDERR, "Migration failed: {$e->getMessage()}\n");
    exit(1);
}
