<?php
declare(strict_types=1);

namespace App\Database;

use Closure;
use mysqli;

/**
 * Brings a database from before versioned migrations (2.x up to 3.2.3) to the baseline: the former steps of
 * migrate.php, unchanged and idempotent. MigrationRunner calls it once, when an existing database has no
 * schema_migrations yet; schema changes after the baseline go into backend/migrations/ instead.
 *
 * The CREATE TABLE statements must stay identical to database/schema.sql (FormEditorSchemaDriftTest).
 */
final class LegacySchemaUpgrade
{
    /** @var Closure(string): void */
    private Closure $log;

    /**
     * @param string $apiSecret secret for tenant 1 if it has to be created (2.x upgrade)
     * @param Closure(string): void|null $log
     */
    public function __construct(
        private readonly mysqli $db,
        private readonly string $dbName,
        private readonly string $apiSecret,
        ?Closure $log = null,
    ) {
        $this->log = $log ?? static function (string $line): void {
        };
    }

    public function __invoke(): void
    {
        $this->run();
    }

    public function run(): void
    {
        $this->step('Create tenants table', function (): string {
            $this->db->query("CREATE TABLE IF NOT EXISTS tenants (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        api_secret VARCHAR(255) NOT NULL,
        active TINYINT(1) DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return 'OK';
        });

        $this->step('Create tenant_admins table', function (): string {
            $this->db->query("CREATE TABLE IF NOT EXISTS tenant_admins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tenant_id INT NOT NULL,
        username VARCHAR(100) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        is_platform_admin TINYINT(1) DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_tenant_username (tenant_id, username),
        FOREIGN KEY fk_tenant_admin_tenant (tenant_id)
            REFERENCES tenants(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return 'OK';
        });

        $this->step('Create form_configs table', function (): string {
            $this->db->query("CREATE TABLE IF NOT EXISTS form_configs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tenant_id INT NOT NULL,
        form_key VARCHAR(100) NOT NULL,
        config_json LONGTEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_tenant_form (tenant_id, form_key),
        FOREIGN KEY fk_form_config_tenant (tenant_id)
            REFERENCES tenants(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return 'OK';
        });

        // Tenant 1 must exist before the foreign key anmeldungen → tenants (rows of 2.x get tenant_id 1)
        $this->step('Seed default tenant', function (): string {
            $stmt = $this->db->prepare(
                "INSERT IGNORE INTO tenants (id, name, api_secret, active, created_at) VALUES (1, 'Default', ?, 1, NOW())"
            );
            $secret = $this->apiSecret; // bind_param takes references, a readonly property cannot be one
            $stmt->bind_param('s', $secret);
            $stmt->execute();
            $added = $stmt->affected_rows > 0;
            $stmt->close();
            return $added ? 'OK' : 'SKIPPED (already exists)';
        });

        $this->addColumn('tenants', 'slug', 'ALTER TABLE tenants ADD COLUMN slug VARCHAR(100) NULL');

        $this->step('Populate missing slugs', function (): string {
            $this->db->query("UPDATE tenants SET slug = LOWER(REPLACE(name, ' ', '-')) WHERE slug IS NULL OR slug = ''");
            $rows = $this->db->affected_rows;
            return $rows > 0 ? "OK ({$rows} rows)" : 'SKIPPED (none needed)';
        });

        $this->step('Make slug NOT NULL', function (): string {
            $nulls = $this->count('SELECT COUNT(*) FROM tenants WHERE slug IS NULL', []);
            if ($nulls > 0) {
                return "WARNING — {$nulls} tenant(s) have NULL slug after UPDATE. Skipping NOT NULL constraint.";
            }
            $notNull = $this->count(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'tenants' AND COLUMN_NAME = 'slug' AND IS_NULLABLE = 'NO'",
                [$this->dbName]
            );
            if ($notNull > 0) {
                return 'SKIPPED (already NOT NULL)';
            }
            $this->db->query('ALTER TABLE tenants MODIFY COLUMN slug VARCHAR(100) NOT NULL');
            return 'OK';
        });

        $this->addConstraint('tenants', 'uq_tenants_slug', 'ALTER TABLE tenants ADD CONSTRAINT uq_tenants_slug UNIQUE (slug)');
        $this->addColumn('tenants', 'origin', 'ALTER TABLE tenants ADD COLUMN origin VARCHAR(255) NULL');
        $this->addColumn('anmeldungen', 'tenant_id', 'ALTER TABLE anmeldungen ADD COLUMN tenant_id INT NOT NULL DEFAULT 1');
        // Was a separate SQL file (database/migrations/add_pdf_config_column.sql, 2026-02) that migrate.php never ran
        $this->addColumn(
            'anmeldungen',
            'pdf_config',
            "ALTER TABLE anmeldungen ADD COLUMN pdf_config LONGTEXT NULL COMMENT 'JSON: PDF-Konfiguration aus Frontend' AFTER data"
        );

        foreach (
            [
                'idx_tenant'          => '(tenant_id)',
                'idx_tenant_formular' => '(tenant_id, formular)',
                'idx_tenant_status'   => '(tenant_id, status)',
            ] as $indexName => $columns
        ) {
            $this->step("Add index {$indexName} on anmeldungen", function () use ($indexName, $columns): string {
                $exists = $this->count(
                    'SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
                     WHERE TABLE_SCHEMA = ? AND TABLE_NAME = \'anmeldungen\' AND INDEX_NAME = ?',
                    [$this->dbName, $indexName]
                );
                if ($exists > 0) {
                    return 'SKIPPED (already exists)';
                }
                $this->db->query("ALTER TABLE anmeldungen ADD INDEX {$indexName} {$columns}");
                return 'OK';
            });
        }

        $this->addColumn('tenant_admins', 'active', 'ALTER TABLE tenant_admins ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1');
        $this->addConstraint(
            'anmeldungen',
            'fk_anmeldung_tenant',
            'ALTER TABLE anmeldungen ADD CONSTRAINT fk_anmeldung_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)'
        );

        // 3.1 form editor
        $this->step('Create form_resources table', function (): string {
            $this->db->query("CREATE TABLE IF NOT EXISTS form_resources (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id  INT          NOT NULL,
    kind       ENUM('survey','theme') NOT NULL,
    name       VARCHAR(100) NOT NULL,
    content    LONGTEXT     NOT NULL,
    sha256     CHAR(64)     NOT NULL,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    updated_by VARCHAR(100) NULL,
    UNIQUE KEY uq_tenant_kind_name (tenant_id, kind, name),
    FOREIGN KEY fk_form_resource_tenant (tenant_id)
        REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return 'OK';
        });

        $this->step('Create form_drafts table', function (): string {
            $this->db->query("CREATE TABLE IF NOT EXISTS form_drafts (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT          NOT NULL,
    form_key     VARCHAR(100) NOT NULL,
    survey_json  LONGTEXT     NOT NULL,
    based_on_sha CHAR(64)     NULL,
    updated_at   DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by   VARCHAR(100) NULL,
    UNIQUE KEY uq_tenant_form_draft (tenant_id, form_key),
    FOREIGN KEY fk_form_draft_tenant (tenant_id)
        REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return 'OK';
        });

        $this->step('Create form_revisions table', function (): string {
            $this->db->query("CREATE TABLE IF NOT EXISTS form_revisions (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id  INT          NOT NULL,
    form_key   VARCHAR(100) NOT NULL,
    kind       ENUM('config','survey','theme') NOT NULL,
    name       VARCHAR(100) NULL,
    content    LONGTEXT     NOT NULL,
    sha256     CHAR(64)     NOT NULL,
    note       VARCHAR(255) NULL,
    created_by VARCHAR(100) NULL,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tenant_form (tenant_id, form_key, created_at),
    FOREIGN KEY fk_form_revision_tenant (tenant_id)
        REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return 'OK';
        });

        // 3.1.2: network allowlist, second factor and recovery codes
        $this->addColumn('tenants', 'admin_allowed_networks', 'ALTER TABLE tenants ADD COLUMN admin_allowed_networks TEXT NULL');

        $this->step('Create admin_two_factor table', function (): string {
            $this->db->query("CREATE TABLE IF NOT EXISTS admin_two_factor (
    admin_key         VARCHAR(150) NOT NULL PRIMARY KEY,
    totp_secret_enc   TEXT         NULL,
    totp_confirmed_at DATETIME     NULL,
    last_totp_step    BIGINT       NULL,
    grace_logins_used INT          NOT NULL DEFAULT 0,
    created_at        DATETIME     DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return 'OK';
        });

        $this->step('Create admin_recovery_codes table', function (): string {
            $this->db->query("CREATE TABLE IF NOT EXISTS admin_recovery_codes (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    admin_key  VARCHAR(150) NOT NULL,
    code_hash  CHAR(64)     NOT NULL,
    used_at    DATETIME     NULL,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_admin_key (admin_key, code_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return 'OK';
        });

        // 3.2.0a: signature handoff to a smartphone; times are Unix seconds
        $this->step('Create signature_handoffs table', function (): string {
            $this->db->query("CREATE TABLE IF NOT EXISTS signature_handoffs (
    id          CHAR(32)     NOT NULL PRIMARY KEY,
    tenant_id   INT          NOT NULL,
    form_key    VARCHAR(100) NOT NULL,
    field_name  VARCHAR(200) NOT NULL,
    field_title VARCHAR(255) NOT NULL,
    width       INT          NOT NULL,
    height      INT          NOT NULL,
    pen_color   VARCHAR(40)  NULL,
    background_color VARCHAR(40) NULL,
    write_hash  CHAR(64)     NOT NULL,
    read_hash   CHAR(64)     NOT NULL,
    png         MEDIUMTEXT   NULL,
    status      ENUM('open','scanned','signed') NOT NULL DEFAULT 'open',
    created_at  BIGINT       NOT NULL,
    expires_at  BIGINT       NOT NULL,
    INDEX idx_tenant_expires (tenant_id, expires_at),
    FOREIGN KEY fk_signature_handoff_tenant (tenant_id)
        REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return 'OK';
        });

        // Colors of the field on the computer (tables created before they existed)
        $this->addColumn(
            'signature_handoffs',
            'pen_color',
            'ALTER TABLE signature_handoffs
            ADD COLUMN pen_color VARCHAR(40) NULL AFTER height,
            ADD COLUMN background_color VARCHAR(40) NULL AFTER pen_color'
        );
    }

    /** @param Closure(): string $body returns the outcome (OK, SKIPPED …) */
    private function step(string $label, Closure $body): void
    {
        ($this->log)("  {$label}... " . $body());
    }

    private function addColumn(string $table, string $column, string $alterSql): void
    {
        $this->step("Add {$table}.{$column}", function () use ($table, $column, $alterSql): string {
            $exists = $this->count(
                'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$this->dbName, $table, $column]
            );
            if ($exists > 0) {
                return 'SKIPPED (already exists)';
            }
            $this->db->query($alterSql);
            return 'OK';
        });
    }

    private function addConstraint(string $table, string $constraint, string $alterSql): void
    {
        $this->step("Add constraint {$constraint}", function () use ($table, $constraint, $alterSql): string {
            $exists = $this->count(
                'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
                 WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?',
                [$this->dbName, $table, $constraint]
            );
            if ($exists > 0) {
                return 'SKIPPED (already exists)';
            }
            $this->db->query($alterSql);
            return 'OK';
        });
    }

    /** @param list<string> $params */
    private function count(string $sql, array $params): int
    {
        $stmt = $this->db->prepare($sql);
        if ($params !== []) {
            $stmt->bind_param(str_repeat('s', count($params)), ...$params);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();
        $stmt->close();
        return (int)($row[0] ?? 0);
    }
}
