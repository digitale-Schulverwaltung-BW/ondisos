-- Exactly one foreign key anmeldungen(tenant_id) -> tenants(id): fk_anmeldung_tenant, ON DELETE RESTRICT ON UPDATE RESTRICT.
--
-- Up to 3.2.3 most databases had two: anmeldungen_ibfk_1 with ON DELETE CASCADE (from schema.sql, whose
-- "FOREIGN KEY fk_anmeldung_tenant (...)" only named the index) and fk_anmeldung_tenant without a rule (NO ACTION, added by
-- migrate.php). Databases upgraded from 2.x had only the second. A tenant with registrations must not be deletable:
-- TenantRepository::delete() refuses it (TenantDeletionPolicy), and a cascade would leave its uploaded files orphaned on disk.
--
-- Idempotent: 1. drop every foreign key from anmeldungen to tenants that is not exactly the target,
--             2. add the target if it is missing. The index idx_tenant stays (the key uses it).

SET @drops = (
    SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', rc.CONSTRAINT_NAME, '`') SEPARATOR ', ')
    FROM information_schema.REFERENTIAL_CONSTRAINTS rc
    WHERE rc.CONSTRAINT_SCHEMA = DATABASE()
      AND rc.TABLE_NAME = 'anmeldungen'
      AND rc.REFERENCED_TABLE_NAME = 'tenants'
      AND NOT (rc.CONSTRAINT_NAME = 'fk_anmeldung_tenant' AND rc.DELETE_RULE = 'RESTRICT' AND rc.UPDATE_RULE = 'RESTRICT')
);
SET @ddl = IF(@drops IS NULL, 'DO 0', CONCAT('ALTER TABLE anmeldungen ', @drops));
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'anmeldungen' AND CONSTRAINT_NAME = 'fk_anmeldung_tenant') = 0,
    'ALTER TABLE anmeldungen ADD CONSTRAINT fk_anmeldung_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT ON UPDATE RESTRICT',
    'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
