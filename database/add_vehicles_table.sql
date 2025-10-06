-- Add vehicles table to new schema for requestor vehicle management
-- Compatible with new_schema.sql organizational structure

USE `u391156245_om_engineers`;

-- Create vehicles table for new schema
CREATE TABLE IF NOT EXISTS `vehicles_new` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `organization_id` int(11) NOT NULL,
  `registration_number` varchar(20) NOT NULL,
  `make_model` varchar(100) DEFAULT NULL,
  `year` year DEFAULT NULL,
  `color` varchar(50) DEFAULT NULL,
  `chassis_number` varchar(50) DEFAULT NULL,
  `engine_number` varchar(50) DEFAULT NULL,
  `owner_name` varchar(100) DEFAULT NULL,
  `owner_phone` varchar(20) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_reg_org` (`registration_number`, `organization_id`),
  KEY `idx_organization` (`organization_id`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_registration` (`registration_number`),
  KEY `idx_active` (`is_active`),
  CONSTRAINT `fk_vehicles_organization_new` FOREIGN KEY (`organization_id`) REFERENCES `organizations_new` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_vehicles_created_by_new` FOREIGN KEY (`created_by`) REFERENCES `users_new` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Add indexes for performance
CREATE INDEX `idx_vehicles_search` ON `vehicles_new` (`registration_number`, `make_model`, `owner_name`);
CREATE INDEX `idx_vehicles_org_active` ON `vehicles_new` (`organization_id`, `is_active`);

-- Insert sample data for demonstration (only if organizations exist)
INSERT IGNORE INTO `vehicles_new` (`organization_id`, `registration_number`, `make_model`, `year`, `color`, `owner_name`, `created_by`)
SELECT
    o.id as organization_id,
    'DL01AB1234' as registration_number,
    'Toyota Camry 2020' as make_model,
    2020 as year,
    'White' as color,
    o.name as owner_name,
    u.id as created_by
FROM `organizations_new` o
JOIN `users_new` u ON u.organization_id = o.id AND u.role = 'admin'
WHERE o.id > 2  -- Skip Om Engineers admin org
LIMIT 1;

COMMIT;