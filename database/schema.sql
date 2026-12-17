-- Ondisos Database Schema
-- School Registration System
-- Full current state for a new installation (no ALTER TABLE). Every migration in backend/migrations/ changes this
-- file as well and adds its version to schema_migrations at the end (docs/entwicklung/migrationen.md).

-- Create database (optional, can be done manually)
-- CREATE DATABASE IF NOT EXISTS anmeldung CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- USE anmeldung;

-- Tenants
CREATE TABLE IF NOT EXISTS tenants (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(255)  NOT NULL,
    slug          VARCHAR(100)  NOT NULL,
    origin        VARCHAR(255)  NULL,
    admin_allowed_networks TEXT NULL,
    api_secret    VARCHAR(255)  NOT NULL,
    active        TINYINT(1)    DEFAULT 1,
    created_at    DATETIME      DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_tenants_slug UNIQUE (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tenant admins
CREATE TABLE IF NOT EXISTS tenant_admins (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id         INT          NOT NULL,
    username          VARCHAR(100) NOT NULL,
    password_hash     VARCHAR(255) NOT NULL,
    is_platform_admin TINYINT(1)   DEFAULT 0,
    active            TINYINT(1)   NOT NULL DEFAULT 1,
    created_at        DATETIME     DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tenant_username (tenant_id, username),
    FOREIGN KEY fk_tenant_admin_tenant (tenant_id)
        REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Per-tenant form configs
CREATE TABLE IF NOT EXISTS form_configs (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT          NOT NULL,
    form_key    VARCHAR(100) NOT NULL,
    config_json LONGTEXT     NOT NULL,
    created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tenant_form (tenant_id, form_key),
    FOREIGN KEY fk_form_config_tenant (tenant_id)
        REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Published surveys and themes per tenant (3.1: forms are maintained in the backend)
CREATE TABLE IF NOT EXISTS form_resources (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One survey draft per form
CREATE TABLE IF NOT EXISTS form_drafts (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- History of config/survey/theme changes (append-only)
CREATE TABLE IF NOT EXISTS form_revisions (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registrations (main data table)
CREATE TABLE IF NOT EXISTS anmeldungen (
    id               INT(11) AUTO_INCREMENT PRIMARY KEY,
    tenant_id        INT          NOT NULL DEFAULT 1,
    formular         VARCHAR(100) NOT NULL,
    formular_version VARCHAR(50)  NULL,
    name             VARCHAR(255) NULL,
    email            VARCHAR(255) NULL,
    status           VARCHAR(30)  DEFAULT 'neu',
    data             LONGTEXT     NOT NULL,
    pdf_config       LONGTEXT     NULL COMMENT 'JSON: PDF-Konfiguration aus Frontend',
    created_at       DATETIME     DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted          TINYINT(1)   DEFAULT 0,
    deleted_at       DATETIME     NULL,
    INDEX idx_formular          (formular),
    INDEX idx_email             (email),
    INDEX idx_created           (created_at),
    INDEX idx_tenant            (tenant_id),
    INDEX idx_tenant_formular   (tenant_id, formular),
    INDEX idx_tenant_status     (tenant_id, status),
    -- No cascade: a tenant with registrations (including those in the trash) cannot be deleted. TenantRepository::delete()
    -- refuses it as well (TenantDeletionPolicy); a cascade would leave the uploaded files of the registrations orphaned
    -- on disk. Up to 3.2.3 there were two keys here (migration 001 removes the CASCADE one).
    CONSTRAINT fk_anmeldung_tenant FOREIGN KEY (tenant_id)
        REFERENCES tenants(id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed: default tenant (id=1) so existing data and FK constraint are satisfied.
-- The secret below is a placeholder and never authenticates anything: HmacValidator
-- rejects it (see App\Services\SecretPolicy) and backend/migrate.php replaces it with
-- API_SECRET_KEY. Run migrate.php (or set a real secret) before accepting submissions.
INSERT IGNORE INTO tenants (id, name, slug, api_secret, active, created_at)
VALUES (1, 'Default', 'default', 'CHANGE_ME_IN_PRODUCTION', 1, NOW());

-- Second factor (TOTP) and recovery codes of admins (3.1.2)
-- admin_key: 'tenant:<tenant_admins.id>' or 'platform:<ADMIN_USERNAME>'
CREATE TABLE IF NOT EXISTS admin_two_factor (
    admin_key         VARCHAR(150) NOT NULL PRIMARY KEY,
    totp_secret_enc   TEXT         NULL,
    totp_confirmed_at DATETIME     NULL,
    last_totp_step    BIGINT       NULL,
    grace_logins_used INT          NOT NULL DEFAULT 0,
    created_at        DATETIME     DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_recovery_codes (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    admin_key  VARCHAR(150) NOT NULL,
    code_hash  CHAR(64)     NOT NULL,
    used_at    DATETIME     NULL,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_admin_key (admin_key, code_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Signature handoff to a smartphone (3.2.0a): one row per QR code, at most 10 minutes.
-- Tokens only as SHA-256; created_at/expires_at are Unix seconds.
CREATE TABLE IF NOT EXISTS signature_handoffs (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Applied migrations (backend/migrations/, run by backend/migrate.php). A database created from this file is at
-- the state of every version listed here: 000 is the baseline (schema of 3.2.3), new migrations add their row.
CREATE TABLE IF NOT EXISTS schema_migrations (
    version    VARCHAR(20)  NOT NULL PRIMARY KEY,
    filename   VARCHAR(255) NOT NULL,
    applied_at DATETIME     DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version, filename) VALUES
    ('000', 'baseline 3.2.3'),
    ('001', '001_anmeldungen_single_tenant_fk.sql');
