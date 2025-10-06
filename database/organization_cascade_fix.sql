-- Organization Management: Fix CASCADE DELETE constraints
-- This migration updates RESTRICT constraints to SET NULL to allow organization deletion
-- Created: 2025-10-06
-- Purpose: Enable complete cascade deletion of organizations without foreign key violations

USE `u391156245_om_engineers`;

-- Create backup notification
SELECT 'IMPORTANT: Ensure you have a database backup before running this migration!' as WARNING;
SELECT NOW() as migration_start_time;

-- Disable foreign key checks temporarily for constraint modification
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- SECTION 1: Fix quotations_new constraints
-- ============================================================================

-- FIX: quotations_new.created_by (RESTRICT → SET NULL)
-- Allows organization deletion even if users created quotations
ALTER TABLE `quotations_new`
    DROP FOREIGN KEY `fk_quotations_created_by_new`;

ALTER TABLE `quotations_new`
    MODIFY COLUMN `created_by` int(11) NULL DEFAULT NULL COMMENT 'User who created quotation (NULL if user deleted)';

ALTER TABLE `quotations_new`
    ADD CONSTRAINT `fk_quotations_created_by_new`
    FOREIGN KEY (`created_by`) REFERENCES `users_new` (`id`) ON DELETE SET NULL;

SELECT 'Fixed: quotations_new.created_by constraint' as status;

-- ============================================================================
-- SECTION 2: Fix vehicles_new constraints
-- ============================================================================

-- FIX: vehicles_new.created_by (RESTRICT → SET NULL)
-- Allows organization deletion even if users created vehicles
ALTER TABLE `vehicles_new`
    DROP FOREIGN KEY `fk_vehicles_created_by_new`;

ALTER TABLE `vehicles_new`
    MODIFY COLUMN `created_by` int(11) NULL DEFAULT NULL COMMENT 'User who created vehicle (NULL if user deleted)';

ALTER TABLE `vehicles_new`
    ADD CONSTRAINT `fk_vehicles_created_by_new`
    FOREIGN KEY (`created_by`) REFERENCES `users_new` (`id`) ON DELETE SET NULL;

SELECT 'Fixed: vehicles_new.created_by constraint' as status;

-- ============================================================================
-- SECTION 3: Fix quotation_history constraints
-- ============================================================================

-- FIX: quotation_history.changed_by (RESTRICT → SET NULL)
-- Preserves history even if user who made change is deleted
ALTER TABLE `quotation_history`
    DROP FOREIGN KEY `fk_quotation_history_user`;

ALTER TABLE `quotation_history`
    MODIFY COLUMN `changed_by` int(11) NULL DEFAULT NULL COMMENT 'User who made change (NULL if user deleted)';

ALTER TABLE `quotation_history`
    ADD CONSTRAINT `fk_quotation_history_user`
    FOREIGN KEY (`changed_by`) REFERENCES `users_new` (`id`) ON DELETE SET NULL;

SELECT 'Fixed: quotation_history.changed_by constraint' as status;

-- ============================================================================
-- SECTION 4: Fix quotation_status_log constraints
-- ============================================================================

-- FIX: quotation_status_log.changed_by (RESTRICT → SET NULL)
-- Preserves status log even if user is deleted
ALTER TABLE `quotation_status_log`
    DROP FOREIGN KEY `fk_status_log_user`;

ALTER TABLE `quotation_status_log`
    MODIFY COLUMN `changed_by` int(11) NULL DEFAULT NULL COMMENT 'User who changed status (NULL if user deleted)';

ALTER TABLE `quotation_status_log`
    ADD CONSTRAINT `fk_status_log_user`
    FOREIGN KEY (`changed_by`) REFERENCES `users_new` (`id`) ON DELETE SET NULL;

SELECT 'Fixed: quotation_status_log.changed_by constraint' as status;

-- ============================================================================
-- SECTION 5: Fix billing constraints
-- ============================================================================

-- FIX: billing.generated_by (RESTRICT → SET NULL)
-- Preserves billing records even if user who generated bill is deleted
ALTER TABLE `billing`
    DROP FOREIGN KEY `fk_billing_user`;

ALTER TABLE `billing`
    MODIFY COLUMN `generated_by` int(11) NULL DEFAULT NULL COMMENT 'User who generated bill (NULL if user deleted)';

ALTER TABLE `billing`
    ADD CONSTRAINT `fk_billing_user`
    FOREIGN KEY (`generated_by`) REFERENCES `users_new` (`id`) ON DELETE SET NULL;

SELECT 'Fixed: billing.generated_by constraint' as status;

-- ============================================================================
-- SECTION 6: Fix inventory_transactions constraints
-- ============================================================================

-- FIX: inventory_transactions.performed_by (RESTRICT → SET NULL)
-- Preserves transaction history even if user is deleted
ALTER TABLE `inventory_transactions`
    DROP FOREIGN KEY `fk_inv_trans_user`;

ALTER TABLE `inventory_transactions`
    MODIFY COLUMN `performed_by` int(11) NULL DEFAULT NULL COMMENT 'User who performed transaction (NULL if user deleted)';

ALTER TABLE `inventory_transactions`
    ADD CONSTRAINT `fk_inv_trans_user`
    FOREIGN KEY (`performed_by`) REFERENCES `users_new` (`id`) ON DELETE SET NULL;

SELECT 'Fixed: inventory_transactions.performed_by constraint' as status;

-- ============================================================================
-- SECTION 7: Fix report_definitions constraints
-- ============================================================================

-- FIX: report_definitions.created_by (RESTRICT → SET NULL)
-- Preserves report definitions even if creator is deleted
ALTER TABLE `report_definitions`
    DROP FOREIGN KEY `fk_reports_user`;

ALTER TABLE `report_definitions`
    MODIFY COLUMN `created_by` int(11) NULL DEFAULT NULL COMMENT 'User who created report (NULL if user deleted)';

ALTER TABLE `report_definitions`
    ADD CONSTRAINT `fk_reports_user`
    FOREIGN KEY (`created_by`) REFERENCES `users_new` (`id`) ON DELETE SET NULL;

SELECT 'Fixed: report_definitions.created_by constraint' as status;

-- ============================================================================
-- SECTION 8: Fix inventory_allocations constraints
-- ============================================================================

-- FIX: inventory_allocations.allocated_by (RESTRICT → SET NULL)
-- Preserves allocation records even if user who allocated is deleted
ALTER TABLE `inventory_allocations`
    DROP FOREIGN KEY `fk_alloc_user`;

ALTER TABLE `inventory_allocations`
    MODIFY COLUMN `allocated_by` int(11) NULL DEFAULT NULL COMMENT 'User who allocated inventory (NULL if user deleted)';

ALTER TABLE `inventory_allocations`
    ADD CONSTRAINT `fk_alloc_user`
    FOREIGN KEY (`allocated_by`) REFERENCES `users_new` (`id`) ON DELETE SET NULL;

SELECT 'Fixed: inventory_allocations.allocated_by constraint' as status;

-- Re-enable foreign key checks
SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- SECTION 9: Verification queries
-- ============================================================================

-- Verify all constraints are properly set
SELECT '=== VERIFICATION: All Foreign Key Constraints ===' as section;

SELECT
    TABLE_NAME,
    COLUMN_NAME,
    CONSTRAINT_NAME,
    REFERENCED_TABLE_NAME,
    REFERENCED_COLUMN_NAME,
    DELETE_RULE,
    UPDATE_RULE
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = 'u391156245_om_engineers'
    AND TABLE_NAME IN (
        'users_new',
        'quotations_new',
        'vehicles_new',
        'quotation_history',
        'quotation_status_log',
        'billing',
        'inventory_transactions',
        'report_definitions',
        'inventory_allocations',
        'inventory',
        'suppliers',
        'user_activity_log'
    )
    AND REFERENCED_TABLE_NAME IN ('organizations_new', 'users_new')
ORDER BY TABLE_NAME, COLUMN_NAME;

-- Check CASCADE constraints on organizations_new
SELECT '=== CASCADE DELETE Constraints on organizations_new ===' as section;

SELECT
    TABLE_NAME,
    COLUMN_NAME,
    CONSTRAINT_NAME,
    DELETE_RULE
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = 'u391156245_om_engineers'
    AND REFERENCED_TABLE_NAME = 'organizations_new'
    AND DELETE_RULE = 'CASCADE'
ORDER BY TABLE_NAME;

-- Check SET NULL constraints on users_new
SELECT '=== SET NULL Constraints on users_new ===' as section;

SELECT
    TABLE_NAME,
    COLUMN_NAME,
    CONSTRAINT_NAME,
    DELETE_RULE
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = 'u391156245_om_engineers'
    AND REFERENCED_TABLE_NAME = 'users_new'
    AND DELETE_RULE = 'SET NULL'
ORDER BY TABLE_NAME;

-- Check for any remaining RESTRICT constraints that might block deletion
SELECT '=== WARNING: RESTRICT Constraints (should be none for org deletion) ===' as section;

SELECT
    TABLE_NAME,
    COLUMN_NAME,
    CONSTRAINT_NAME,
    REFERENCED_TABLE_NAME,
    DELETE_RULE
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = 'u391156245_om_engineers'
    AND (
        (REFERENCED_TABLE_NAME = 'organizations_new' AND DELETE_RULE = 'RESTRICT')
        OR
        (REFERENCED_TABLE_NAME = 'users_new' AND DELETE_RULE = 'RESTRICT')
    )
ORDER BY TABLE_NAME;

-- Check for orphaned records (should be zero)
SELECT '=== ORPHANED RECORDS CHECK (should all be 0) ===' as section;

SELECT 'users_new' as table_name, COUNT(*) as orphaned_count
FROM users_new
WHERE organization_id NOT IN (SELECT id FROM organizations_new)
UNION ALL
SELECT 'vehicles_new', COUNT(*)
FROM vehicles_new
WHERE organization_id NOT IN (SELECT id FROM organizations_new)
UNION ALL
SELECT 'quotations_new', COUNT(*)
FROM quotations_new
WHERE organization_id NOT IN (SELECT id FROM organizations_new)
UNION ALL
SELECT 'inventory', COUNT(*)
FROM inventory
WHERE organization_id NOT IN (SELECT id FROM organizations_new)
UNION ALL
SELECT 'suppliers', COUNT(*)
FROM suppliers
WHERE organization_id NOT IN (SELECT id FROM organizations_new);

-- Final migration summary
SELECT '=== MIGRATION COMPLETED SUCCESSFULLY ===' as status;
SELECT NOW() as migration_end_time;
SELECT 'All RESTRICT constraints changed to SET NULL' as summary;
SELECT 'Organization cascade deletion is now enabled' as summary;
SELECT 'Run the verification queries above to confirm all constraints are correct' as next_step;

COMMIT;

-- ============================================================================
-- MIGRATION NOTES:
-- ============================================================================
-- 1. This migration changes user reference constraints from RESTRICT to SET NULL
-- 2. This allows organization deletion without foreign key violations
-- 3. When an organization is deleted:
--    - All users are deleted (CASCADE)
--    - All related records cascade delete via users
--    - Historical records preserve with NULL user references
-- 4. Om Engineers (id=15) protection must be implemented in application layer
-- 5. Always backup database before running this migration
-- 6. Test in development environment first
-- ============================================================================

-- ============================================================================
-- ROLLBACK SCRIPT (if needed):
-- ============================================================================
-- To rollback this migration, run the following:
/*
SET FOREIGN_KEY_CHECKS = 0;

-- Restore all constraints to RESTRICT
ALTER TABLE `quotations_new` DROP FOREIGN KEY `fk_quotations_created_by_new`;
ALTER TABLE `quotations_new` ADD CONSTRAINT `fk_quotations_created_by_new`
    FOREIGN KEY (`created_by`) REFERENCES `users_new` (`id`) ON DELETE RESTRICT;

ALTER TABLE `vehicles_new` DROP FOREIGN KEY `fk_vehicles_created_by_new`;
ALTER TABLE `vehicles_new` ADD CONSTRAINT `fk_vehicles_created_by_new`
    FOREIGN KEY (`created_by`) REFERENCES `users_new` (`id`) ON DELETE RESTRICT;

ALTER TABLE `quotation_history` DROP FOREIGN KEY `fk_quotation_history_user`;
ALTER TABLE `quotation_history` ADD CONSTRAINT `fk_quotation_history_user`
    FOREIGN KEY (`changed_by`) REFERENCES `users_new` (`id`) ON DELETE RESTRICT;

ALTER TABLE `quotation_status_log` DROP FOREIGN KEY `fk_status_log_user`;
ALTER TABLE `quotation_status_log` ADD CONSTRAINT `fk_status_log_user`
    FOREIGN KEY (`changed_by`) REFERENCES `users_new` (`id`) ON DELETE RESTRICT;

ALTER TABLE `billing` DROP FOREIGN KEY `fk_billing_user`;
ALTER TABLE `billing` ADD CONSTRAINT `fk_billing_user`
    FOREIGN KEY (`generated_by`) REFERENCES `users_new` (`id`) ON DELETE RESTRICT;

ALTER TABLE `inventory_transactions` DROP FOREIGN KEY `fk_inv_trans_user`;
ALTER TABLE `inventory_transactions` ADD CONSTRAINT `fk_inv_trans_user`
    FOREIGN KEY (`performed_by`) REFERENCES `users_new` (`id`) ON DELETE RESTRICT;

ALTER TABLE `report_definitions` DROP FOREIGN KEY `fk_reports_user`;
ALTER TABLE `report_definitions` ADD CONSTRAINT `fk_reports_user`
    FOREIGN KEY (`created_by`) REFERENCES `users_new` (`id`) ON DELETE RESTRICT;

ALTER TABLE `inventory_allocations` DROP FOREIGN KEY `fk_alloc_user`;
ALTER TABLE `inventory_allocations` ADD CONSTRAINT `fk_alloc_user`
    FOREIGN KEY (`allocated_by`) REFERENCES `users_new` (`id`) ON DELETE RESTRICT;

SET FOREIGN_KEY_CHECKS = 1;
COMMIT;
*/
