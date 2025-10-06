-- Password Reset System - Complete Database Schema
-- Created: 2025-10-06
-- Database: u391156245_om_engineers

USE `u391156245_om_engineers`;

-- ============================================================================
-- PASSWORD RESET ATTEMPTS TABLE
-- ============================================================================

CREATE TABLE IF NOT EXISTS `password_reset_attempts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL COMMENT 'NULL if user not found',
  `username` varchar(50) NOT NULL,
  `email` varchar(100) DEFAULT NULL COMMENT 'User email if available',
  `reset_token` varchar(64) NOT NULL UNIQUE COMMENT 'Cryptographically secure token',
  `token_expires_at` timestamp NOT NULL COMMENT 'Token expiration time',
  `request_type` enum('auto_email','manual_admin') NOT NULL DEFAULT 'auto_email',
  `status` enum('pending','used','expired','cancelled') NOT NULL DEFAULT 'pending',
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `used_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_username` (`username`),
  KEY `idx_reset_token` (`reset_token`),
  KEY `idx_status` (`status`),
  KEY `idx_request_type` (`request_type`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_token_expires` (`token_expires_at`),

  CONSTRAINT `fk_password_reset_user` FOREIGN KEY (`user_id`)
    REFERENCES `users_new` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Tracks all password reset requests with security features';

-- ============================================================================
-- INDEXES FOR PERFORMANCE
-- ============================================================================

-- Composite index for rate limiting queries (username + created_at)
CREATE INDEX `idx_username_created` ON `password_reset_attempts` (`username`, `created_at`);

-- Composite index for token validation queries (token + status + expires)
CREATE INDEX `idx_token_validation` ON `password_reset_attempts` (`reset_token`, `status`, `token_expires_at`);

-- Index for admin pending requests dashboard
CREATE INDEX `idx_pending_manual` ON `password_reset_attempts` (`status`, `request_type`, `created_at`);

-- ============================================================================
-- SAMPLE DATA (FOR TESTING ONLY - REMOVE IN PRODUCTION)
-- ============================================================================

-- No sample data for security table

COMMIT;
