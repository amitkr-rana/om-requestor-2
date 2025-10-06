-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Oct 06, 2025 at 01:03 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `u391156245_om_engineers`
--

-- --------------------------------------------------------

--
-- Table structure for table `billing`
--

CREATE TABLE `billing` (
  `id` int(11) NOT NULL,
  `quotation_id` int(11) NOT NULL,
  `bill_number` varchar(50) NOT NULL,
  `bill_date` date NOT NULL,
  `due_date` date DEFAULT NULL,
  `subtotal` decimal(10,2) NOT NULL,
  `tax_amount` decimal(10,2) NOT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `paid_amount` decimal(10,2) DEFAULT 0.00,
  `balance_amount` decimal(10,2) GENERATED ALWAYS AS (`total_amount` - `paid_amount`) STORED,
  `payment_status` enum('unpaid','partial','paid','overdue') DEFAULT 'unpaid',
  `payment_terms` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `generated_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `bill_sequence`
--

CREATE TABLE `bill_sequence` (
  `organization_id` int(11) NOT NULL,
  `year` int(4) NOT NULL,
  `last_number` int(11) NOT NULL DEFAULT 0,
  `prefix` varchar(10) DEFAULT 'INV'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `dashboard_widgets`
--

CREATE TABLE `dashboard_widgets` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `widget_type` varchar(50) NOT NULL COMMENT 'chart, table, metric, etc',
  `title` varchar(100) NOT NULL,
  `configuration` text NOT NULL COMMENT 'JSON widget configuration',
  `position_x` int(11) DEFAULT 0,
  `position_y` int(11) DEFAULT 0,
  `width` int(11) DEFAULT 4,
  `height` int(11) DEFAULT 3,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `direct_quotation_sequence`
--

CREATE TABLE `direct_quotation_sequence` (
  `year` int(4) NOT NULL,
  `last_number` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Sequence tracking for direct quotations (D-YEAR format)';

-- --------------------------------------------------------

--
-- Table structure for table `inventory`
--

CREATE TABLE `inventory` (
  `id` int(11) NOT NULL,
  `organization_id` int(11) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `item_code` varchar(50) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `hsn_code` varchar(20) DEFAULT NULL,
  `unit` varchar(20) DEFAULT 'nos',
  `current_stock` decimal(10,3) DEFAULT 0.000,
  `allocated_stock` decimal(10,3) DEFAULT 0.000,
  `available_stock` decimal(10,3) GENERATED ALWAYS AS (`current_stock` - `allocated_stock`) STORED,
  `minimum_stock` decimal(10,3) DEFAULT 0.000,
  `maximum_stock` decimal(10,3) DEFAULT 0.000,
  `reorder_level` decimal(10,3) DEFAULT 0.000,
  `average_cost` decimal(10,2) DEFAULT 0.00,
  `selling_price` decimal(10,2) DEFAULT 0.00,
  `supplier_id` int(11) DEFAULT NULL,
  `supplier_part_number` varchar(100) DEFAULT NULL,
  `location` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `inventory_allocations`
--

CREATE TABLE `inventory_allocations` (
  `id` int(11) NOT NULL,
  `quotation_id` int(11) NOT NULL,
  `inventory_item_id` int(11) NOT NULL,
  `allocated_quantity` decimal(10,3) NOT NULL,
  `consumed_quantity` decimal(10,3) DEFAULT 0.000,
  `remaining_quantity` decimal(10,3) GENERATED ALWAYS AS (`allocated_quantity` - `consumed_quantity`) STORED,
  `allocated_by` int(11) NOT NULL,
  `allocation_notes` text DEFAULT NULL,
  `allocated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `consumed_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Triggers `inventory_allocations`
--
DELIMITER $$
CREATE TRIGGER `update_inventory_allocated_stock_after_allocation` AFTER INSERT ON `inventory_allocations` FOR EACH ROW BEGIN
    UPDATE `inventory`
    SET `allocated_stock` = (
        SELECT COALESCE(SUM(`allocated_quantity` - `consumed_quantity`), 0)
        FROM `inventory_allocations`
        WHERE `inventory_item_id` = NEW.`inventory_item_id`
    )
    WHERE `id` = NEW.`inventory_item_id`;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `update_inventory_allocated_stock_after_delete` AFTER DELETE ON `inventory_allocations` FOR EACH ROW BEGIN
    UPDATE `inventory`
    SET `allocated_stock` = (
        SELECT COALESCE(SUM(`allocated_quantity` - `consumed_quantity`), 0)
        FROM `inventory_allocations`
        WHERE `inventory_item_id` = OLD.`inventory_item_id`
    )
    WHERE `id` = OLD.`inventory_item_id`;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `update_inventory_allocated_stock_after_update` AFTER UPDATE ON `inventory_allocations` FOR EACH ROW BEGIN
    UPDATE `inventory`
    SET `allocated_stock` = (
        SELECT COALESCE(SUM(`allocated_quantity` - `consumed_quantity`), 0)
        FROM `inventory_allocations`
        WHERE `inventory_item_id` = NEW.`inventory_item_id`
    )
    WHERE `id` = NEW.`inventory_item_id`;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `inventory_categories`
--

CREATE TABLE `inventory_categories` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `parent_category_id` int(11) DEFAULT NULL,
  `sort_order` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `inventory_transactions`
--

CREATE TABLE `inventory_transactions` (
  `id` int(11) NOT NULL,
  `organization_id` int(11) NOT NULL,
  `inventory_item_id` int(11) NOT NULL,
  `transaction_type` enum('purchase','sale','adjustment','transfer','allocation','deallocation','return','damage','consumption') NOT NULL,
  `reference_type` enum('quotation','purchase_order','adjustment','transfer','manual') DEFAULT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `quantity` decimal(10,3) NOT NULL,
  `unit_cost` decimal(10,2) DEFAULT NULL,
  `total_cost` decimal(12,2) DEFAULT NULL,
  `running_balance` decimal(10,3) NOT NULL,
  `notes` text DEFAULT NULL,
  `performed_by` int(11) NOT NULL,
  `supplier_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `organizations_new`
--

CREATE TABLE `organizations_new` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `address` text DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `gstin` varchar(15) DEFAULT NULL,
  `logo_path` varchar(255) DEFAULT NULL,
  `settings` text DEFAULT NULL COMMENT 'JSON settings for org preferences',
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `organizations_new`
--

INSERT INTO `organizations_new` (`id`, `name`, `address`, `phone`, `email`, `gstin`, `logo_path`, `settings`, `is_active`, `created_at`, `updated_at`) VALUES
(15, 'Om Engineers', 'Khatanga, Ranchi', '7762924431', 'admin@om-engineers.org', NULL, NULL, NULL, 1, '2025-09-25 20:04:54', '2025-09-25 20:08:48'),
(20, 'Sammaan Foundation', '', '', 'info@sammaan.org', '', NULL, NULL, 1, '2025-10-06 09:57:19', '2025-10-06 09:57:19'),
(21, 'Sudexo', '', '', 'test@sudexo.com', '', NULL, NULL, 1, '2025-10-06 09:58:21', '2025-10-06 09:58:21');

-- --------------------------------------------------------

--
-- Table structure for table `password_reset_attempts`
--

CREATE TABLE `password_reset_attempts` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL COMMENT 'NULL if user not found',
  `username` varchar(50) NOT NULL,
  `email` varchar(100) DEFAULT NULL COMMENT 'User email if available',
  `reset_token` varchar(64) NOT NULL COMMENT 'Cryptographically secure token',
  `token_expires_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Token expiration time',
  `request_type` enum('auto_email','manual_admin') NOT NULL DEFAULT 'auto_email',
  `status` enum('pending','used','expired','cancelled') NOT NULL DEFAULT 'pending',
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `used_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Tracks all password reset requests with security features';

-- --------------------------------------------------------

--
-- Table structure for table `payment_transactions`
--

CREATE TABLE `payment_transactions` (
  `id` int(11) NOT NULL,
  `billing_id` int(11) NOT NULL,
  `transaction_number` varchar(50) NOT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` enum('cash','cheque','bank_transfer','credit_card','upi','wallet','other') NOT NULL,
  `reference_number` varchar(100) DEFAULT NULL,
  `bank_name` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `received_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `quotations_new`
--

CREATE TABLE `quotations_new` (
  `id` int(11) NOT NULL,
  `quotation_number` varchar(50) NOT NULL,
  `organization_id` int(11) NOT NULL,
  `customer_name` varchar(100) NOT NULL,
  `customer_email` varchar(100) DEFAULT NULL,
  `customer_phone` varchar(20) DEFAULT NULL,
  `vehicle_registration` varchar(20) NOT NULL,
  `vehicle_make_model` varchar(100) DEFAULT NULL,
  `problem_description` text NOT NULL,
  `work_description` text DEFAULT NULL,
  `service_notes` text DEFAULT NULL,
  `base_service_charge` decimal(10,2) DEFAULT 0.00,
  `parts_total` decimal(10,2) DEFAULT 0.00,
  `subtotal` decimal(10,2) DEFAULT 0.00,
  `tax_rate` decimal(5,2) DEFAULT 18.00,
  `tax_amount` decimal(10,2) DEFAULT 0.00,
  `total_amount` decimal(10,2) NOT NULL,
  `currency` varchar(3) DEFAULT 'INR',
  `status` enum('pending','sent','approved','rejected','repair_in_progress','repair_complete','bill_generated','paid','cancelled') NOT NULL DEFAULT 'pending',
  `priority` enum('low','medium','high','urgent') DEFAULT 'medium',
  `assigned_to` int(11) DEFAULT NULL COMMENT 'Assigned technician',
  `approved_by` int(11) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `sent_at` timestamp NULL DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `repair_started_at` timestamp NULL DEFAULT NULL,
  `repair_completed_at` timestamp NULL DEFAULT NULL,
  `bill_generated_at` timestamp NULL DEFAULT NULL,
  `paid_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `estimated_completion_date` date DEFAULT NULL,
  `actual_completion_date` date DEFAULT NULL,
  `approval_notes` text DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `internal_notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `quotation_history`
--

CREATE TABLE `quotation_history` (
  `id` int(11) NOT NULL,
  `quotation_id` int(11) NOT NULL,
  `changed_by` int(11) NOT NULL,
  `action` enum('created','updated','status_changed','approved','rejected','assigned','completed','billed','paid','cancelled') NOT NULL,
  `field_name` varchar(100) DEFAULT NULL,
  `old_value` text DEFAULT NULL,
  `new_value` text DEFAULT NULL,
  `change_reason` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `quotation_items_new`
--

CREATE TABLE `quotation_items_new` (
  `id` int(11) NOT NULL,
  `quotation_id` int(11) NOT NULL,
  `inventory_item_id` int(11) DEFAULT NULL,
  `item_type` enum('service','part','material','misc') NOT NULL DEFAULT 'part',
  `description` varchar(255) NOT NULL,
  `hsn_code` varchar(20) DEFAULT NULL,
  `quantity` decimal(10,3) NOT NULL DEFAULT 1.000,
  `unit` varchar(20) DEFAULT 'nos',
  `rate` decimal(10,2) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `tax_rate` decimal(5,2) DEFAULT 18.00,
  `tax_amount` decimal(10,2) DEFAULT 0.00,
  `sort_order` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `quotation_sequence`
--

CREATE TABLE `quotation_sequence` (
  `organization_id` int(11) NOT NULL,
  `year` int(4) NOT NULL,
  `last_number` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `quotation_status_log`
--

CREATE TABLE `quotation_status_log` (
  `id` int(11) NOT NULL,
  `quotation_id` int(11) NOT NULL,
  `from_status` varchar(50) DEFAULT NULL,
  `to_status` varchar(50) NOT NULL,
  `changed_by` int(11) NOT NULL,
  `notes` text DEFAULT NULL,
  `duration_in_status` int(11) DEFAULT NULL COMMENT 'Minutes spent in previous status',
  `notification_sent` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `report_cache`
--

CREATE TABLE `report_cache` (
  `id` int(11) NOT NULL,
  `report_definition_id` int(11) NOT NULL,
  `cache_key` varchar(255) NOT NULL,
  `parameters_hash` varchar(64) NOT NULL,
  `data` longtext NOT NULL COMMENT 'JSON cached data',
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `expires_at` timestamp NOT NULL DEFAULT '0000-00-00 00:00:00',
  `hit_count` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `report_definitions`
--

CREATE TABLE `report_definitions` (
  `id` int(11) NOT NULL,
  `organization_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `report_type` enum('quotation','inventory','financial','performance','custom') NOT NULL,
  `sql_query` text DEFAULT NULL,
  `parameters` text DEFAULT NULL COMMENT 'JSON parameters definition',
  `chart_config` text DEFAULT NULL COMMENT 'JSON chart configuration',
  `access_roles` varchar(255) DEFAULT 'admin' COMMENT 'Comma-separated roles',
  `is_active` tinyint(1) DEFAULT 1,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `suppliers`
--

CREATE TABLE `suppliers` (
  `id` int(11) NOT NULL,
  `organization_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `contact_person` varchar(100) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `gstin` varchar(15) DEFAULT NULL,
  `pan` varchar(10) DEFAULT NULL,
  `payment_terms` varchar(100) DEFAULT NULL,
  `credit_limit` decimal(12,2) DEFAULT 0.00,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users_new`
--

CREATE TABLE `users_new` (
  `id` int(11) NOT NULL,
  `organization_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','requestor','approver','technician') NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `employee_id` varchar(50) DEFAULT NULL,
  `last_login_at` timestamp NULL DEFAULT NULL,
  `password_reset_token` varchar(255) DEFAULT NULL,
  `password_reset_expires` timestamp NULL DEFAULT NULL,
  `preferences` text DEFAULT NULL COMMENT 'JSON user preferences',
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users_new`
--

INSERT INTO `users_new` (`id`, `organization_id`, `username`, `email`, `password`, `role`, `full_name`, `phone`, `employee_id`, `last_login_at`, `password_reset_token`, `password_reset_expires`, `preferences`, `is_active`, `created_at`, `updated_at`) VALUES
(17, 15, 'admin', 'admin@omengineers.com', '$2y$10$9P.ix15BDbERjn9xDOTWg.0RUnGXdPxlanQtvBM6/ubb2b8.I6iyu', 'admin', 'System Administrator', NULL, NULL, NULL, '6fd8cab5312c39061bf4cc78b0bae08638acd83219a04ed7a252f30c361649a6', '2025-10-05 18:01:16', NULL, 1, '2025-09-25 20:07:01', '2025-10-05 17:01:16'),
(47, 20, 'approver', 'amitranahacker@gmail.com', '$2y$10$41e6iIU5DgQLIPgmAetJfe3rLUBz4WcnmZBlgylKppHJzxLqq6HsW', 'approver', 'Amit Kumar Rana', '+919123187562', NULL, NULL, NULL, NULL, NULL, 1, '2025-10-06 10:08:14', '2025-10-06 10:08:14');

-- --------------------------------------------------------

--
-- Table structure for table `user_activity_log`
--

CREATE TABLE `user_activity_log` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `organization_id` int(11) NOT NULL,
  `action` varchar(100) NOT NULL,
  `entity_type` varchar(50) DEFAULT NULL COMMENT 'quotation, inventory, user, etc',
  `entity_id` int(11) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `metadata` text DEFAULT NULL COMMENT 'JSON metadata',
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `vehicles_new`
--

CREATE TABLE `vehicles_new` (
  `id` int(11) NOT NULL,
  `organization_id` int(11) NOT NULL,
  `registration_number` varchar(20) NOT NULL,
  `make_model` varchar(100) DEFAULT NULL,
  `year` year(4) DEFAULT NULL,
  `color` varchar(50) DEFAULT NULL,
  `chassis_number` varchar(50) DEFAULT NULL,
  `engine_number` varchar(50) DEFAULT NULL,
  `owner_name` varchar(100) DEFAULT NULL,
  `owner_phone` varchar(20) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `billing`
--
ALTER TABLE `billing`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `bill_number` (`bill_number`),
  ADD UNIQUE KEY `unique_bill_number` (`bill_number`),
  ADD KEY `fk_billing_quotation` (`quotation_id`),
  ADD KEY `fk_billing_user` (`generated_by`),
  ADD KEY `idx_payment_status` (`payment_status`),
  ADD KEY `idx_bill_date` (`bill_date`),
  ADD KEY `idx_due_date` (`due_date`),
  ADD KEY `idx_billing_overdue` (`due_date`,`payment_status`);

--
-- Indexes for table `bill_sequence`
--
ALTER TABLE `bill_sequence`
  ADD PRIMARY KEY (`organization_id`,`year`);

--
-- Indexes for table `dashboard_widgets`
--
ALTER TABLE `dashboard_widgets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_widgets_user` (`user_id`),
  ADD KEY `idx_active` (`is_active`);

--
-- Indexes for table `direct_quotation_sequence`
--
ALTER TABLE `direct_quotation_sequence`
  ADD PRIMARY KEY (`year`);

--
-- Indexes for table `inventory`
--
ALTER TABLE `inventory`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_item_code_org` (`item_code`,`organization_id`),
  ADD KEY `fk_inventory_organization` (`organization_id`),
  ADD KEY `fk_inventory_category` (`category_id`),
  ADD KEY `fk_inventory_supplier` (`supplier_id`),
  ADD KEY `idx_name` (`name`),
  ADD KEY `idx_current_stock` (`current_stock`),
  ADD KEY `idx_available_stock` (`available_stock`),
  ADD KEY `idx_reorder_level` (`reorder_level`),
  ADD KEY `idx_active` (`is_active`),
  ADD KEY `idx_inventory_low_stock` (`organization_id`,`available_stock`,`reorder_level`);

--
-- Indexes for table `inventory_allocations`
--
ALTER TABLE `inventory_allocations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_quotation_inventory` (`quotation_id`,`inventory_item_id`),
  ADD KEY `fk_alloc_quotation` (`quotation_id`),
  ADD KEY `fk_alloc_inventory` (`inventory_item_id`),
  ADD KEY `fk_alloc_user` (`allocated_by`);

--
-- Indexes for table `inventory_categories`
--
ALTER TABLE `inventory_categories`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_category_parent` (`parent_category_id`),
  ADD KEY `idx_active` (`is_active`);

--
-- Indexes for table `inventory_transactions`
--
ALTER TABLE `inventory_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_inv_trans_organization` (`organization_id`),
  ADD KEY `fk_inv_trans_inventory` (`inventory_item_id`),
  ADD KEY `fk_inv_trans_user` (`performed_by`),
  ADD KEY `fk_inv_trans_supplier` (`supplier_id`),
  ADD KEY `idx_transaction_type` (`transaction_type`),
  ADD KEY `idx_reference` (`reference_type`,`reference_id`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `organizations_new`
--
ALTER TABLE `organizations_new`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_name` (`name`);

--
-- Indexes for table `password_reset_attempts`
--
ALTER TABLE `password_reset_attempts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `reset_token` (`reset_token`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_username` (`username`),
  ADD KEY `idx_reset_token` (`reset_token`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_request_type` (`request_type`),
  ADD KEY `idx_created_at` (`created_at`),
  ADD KEY `idx_token_expires` (`token_expires_at`),
  ADD KEY `idx_username_created` (`username`,`created_at`),
  ADD KEY `idx_token_validation` (`reset_token`,`status`,`token_expires_at`),
  ADD KEY `idx_pending_manual` (`status`,`request_type`,`created_at`);

--
-- Indexes for table `payment_transactions`
--
ALTER TABLE `payment_transactions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `transaction_number` (`transaction_number`),
  ADD UNIQUE KEY `unique_transaction_number` (`transaction_number`),
  ADD KEY `fk_payment_billing` (`billing_id`),
  ADD KEY `fk_payment_user` (`received_by`),
  ADD KEY `idx_payment_date` (`payment_date`),
  ADD KEY `idx_payment_method` (`payment_method`);

--
-- Indexes for table `quotations_new`
--
ALTER TABLE `quotations_new`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `quotation_number` (`quotation_number`),
  ADD UNIQUE KEY `unique_quotation_number` (`quotation_number`),
  ADD KEY `idx_organization` (`organization_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_customer_email` (`customer_email`),
  ADD KEY `idx_vehicle_registration` (`vehicle_registration`),
  ADD KEY `idx_assigned_to` (`assigned_to`),
  ADD KEY `idx_approved_by` (`approved_by`),
  ADD KEY `idx_created_by` (`created_by`),
  ADD KEY `idx_created_at` (`created_at`),
  ADD KEY `idx_priority` (`priority`),
  ADD KEY `idx_quotations_date_range` (`created_at`,`organization_id`,`status`),
  ADD KEY `idx_quotations_customer_search` (`customer_name`,`customer_email`,`vehicle_registration`);

--
-- Indexes for table `quotation_history`
--
ALTER TABLE `quotation_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_quotation_history_quotation` (`quotation_id`),
  ADD KEY `fk_quotation_history_user` (`changed_by`),
  ADD KEY `idx_action` (`action`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `quotation_items_new`
--
ALTER TABLE `quotation_items_new`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_quotation_items_quotation_new` (`quotation_id`),
  ADD KEY `fk_quotation_items_inventory_new` (`inventory_item_id`),
  ADD KEY `idx_item_type` (`item_type`);

--
-- Indexes for table `quotation_sequence`
--
ALTER TABLE `quotation_sequence`
  ADD PRIMARY KEY (`organization_id`,`year`);

--
-- Indexes for table `quotation_status_log`
--
ALTER TABLE `quotation_status_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_status_log_quotation` (`quotation_id`),
  ADD KEY `fk_status_log_user` (`changed_by`),
  ADD KEY `idx_to_status` (`to_status`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `report_cache`
--
ALTER TABLE `report_cache`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_cache_key` (`cache_key`),
  ADD KEY `fk_cache_report` (`report_definition_id`),
  ADD KEY `idx_expires_at` (`expires_at`);

--
-- Indexes for table `report_definitions`
--
ALTER TABLE `report_definitions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_reports_organization` (`organization_id`),
  ADD KEY `fk_reports_user` (`created_by`),
  ADD KEY `idx_report_type` (`report_type`),
  ADD KEY `idx_active` (`is_active`);

--
-- Indexes for table `suppliers`
--
ALTER TABLE `suppliers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_suppliers_organization` (`organization_id`),
  ADD KEY `idx_name` (`name`),
  ADD KEY `idx_active` (`is_active`);

--
-- Indexes for table `users_new`
--
ALTER TABLE `users_new`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_organization` (`organization_id`),
  ADD KEY `idx_role` (`role`),
  ADD KEY `idx_email` (`email`),
  ADD KEY `idx_active` (`is_active`);

--
-- Indexes for table `user_activity_log`
--
ALTER TABLE `user_activity_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_activity_user` (`user_id`),
  ADD KEY `fk_activity_organization` (`organization_id`),
  ADD KEY `idx_action` (`action`),
  ADD KEY `idx_entity` (`entity_type`,`entity_id`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `vehicles_new`
--
ALTER TABLE `vehicles_new`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_reg_org` (`registration_number`,`organization_id`),
  ADD KEY `idx_organization` (`organization_id`),
  ADD KEY `idx_created_by` (`created_by`),
  ADD KEY `idx_registration` (`registration_number`),
  ADD KEY `idx_active` (`is_active`),
  ADD KEY `idx_vehicles_search` (`registration_number`,`make_model`,`owner_name`),
  ADD KEY `idx_vehicles_org_active` (`organization_id`,`is_active`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `billing`
--
ALTER TABLE `billing`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `dashboard_widgets`
--
ALTER TABLE `dashboard_widgets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventory`
--
ALTER TABLE `inventory`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventory_allocations`
--
ALTER TABLE `inventory_allocations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventory_categories`
--
ALTER TABLE `inventory_categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventory_transactions`
--
ALTER TABLE `inventory_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `organizations_new`
--
ALTER TABLE `organizations_new`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `password_reset_attempts`
--
ALTER TABLE `password_reset_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `payment_transactions`
--
ALTER TABLE `payment_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `quotations_new`
--
ALTER TABLE `quotations_new`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `quotation_history`
--
ALTER TABLE `quotation_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `quotation_items_new`
--
ALTER TABLE `quotation_items_new`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `quotation_status_log`
--
ALTER TABLE `quotation_status_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `report_cache`
--
ALTER TABLE `report_cache`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `report_definitions`
--
ALTER TABLE `report_definitions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `suppliers`
--
ALTER TABLE `suppliers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users_new`
--
ALTER TABLE `users_new`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=48;

--
-- AUTO_INCREMENT for table `user_activity_log`
--
ALTER TABLE `user_activity_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `vehicles_new`
--
ALTER TABLE `vehicles_new`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `billing`
--
ALTER TABLE `billing`
  ADD CONSTRAINT `fk_billing_quotation` FOREIGN KEY (`quotation_id`) REFERENCES `quotations_new` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_billing_user` FOREIGN KEY (`generated_by`) REFERENCES `users_new` (`id`);

--
-- Constraints for table `bill_sequence`
--
ALTER TABLE `bill_sequence`
  ADD CONSTRAINT `fk_bill_seq_organization` FOREIGN KEY (`organization_id`) REFERENCES `organizations_new` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `dashboard_widgets`
--
ALTER TABLE `dashboard_widgets`
  ADD CONSTRAINT `fk_widgets_user` FOREIGN KEY (`user_id`) REFERENCES `users_new` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `inventory`
--
ALTER TABLE `inventory`
  ADD CONSTRAINT `fk_inventory_category` FOREIGN KEY (`category_id`) REFERENCES `inventory_categories` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_inventory_organization` FOREIGN KEY (`organization_id`) REFERENCES `organizations_new` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_inventory_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `inventory_allocations`
--
ALTER TABLE `inventory_allocations`
  ADD CONSTRAINT `fk_alloc_inventory` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_alloc_quotation` FOREIGN KEY (`quotation_id`) REFERENCES `quotations_new` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_alloc_user` FOREIGN KEY (`allocated_by`) REFERENCES `users_new` (`id`);

--
-- Constraints for table `inventory_categories`
--
ALTER TABLE `inventory_categories`
  ADD CONSTRAINT `fk_category_parent` FOREIGN KEY (`parent_category_id`) REFERENCES `inventory_categories` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `inventory_transactions`
--
ALTER TABLE `inventory_transactions`
  ADD CONSTRAINT `fk_inv_trans_inventory` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_inv_trans_organization` FOREIGN KEY (`organization_id`) REFERENCES `organizations_new` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_inv_trans_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_inv_trans_user` FOREIGN KEY (`performed_by`) REFERENCES `users_new` (`id`);

--
-- Constraints for table `password_reset_attempts`
--
ALTER TABLE `password_reset_attempts`
  ADD CONSTRAINT `fk_password_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users_new` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `payment_transactions`
--
ALTER TABLE `payment_transactions`
  ADD CONSTRAINT `fk_payment_billing` FOREIGN KEY (`billing_id`) REFERENCES `billing` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_payment_user` FOREIGN KEY (`received_by`) REFERENCES `users_new` (`id`);

--
-- Constraints for table `quotations_new`
--
ALTER TABLE `quotations_new`
  ADD CONSTRAINT `fk_quotations_approved_by_new` FOREIGN KEY (`approved_by`) REFERENCES `users_new` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_quotations_assigned_to_new` FOREIGN KEY (`assigned_to`) REFERENCES `users_new` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_quotations_created_by_new` FOREIGN KEY (`created_by`) REFERENCES `users_new` (`id`),
  ADD CONSTRAINT `fk_quotations_organization_new` FOREIGN KEY (`organization_id`) REFERENCES `organizations_new` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `quotation_history`
--
ALTER TABLE `quotation_history`
  ADD CONSTRAINT `fk_quotation_history_quotation` FOREIGN KEY (`quotation_id`) REFERENCES `quotations_new` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_quotation_history_user` FOREIGN KEY (`changed_by`) REFERENCES `users_new` (`id`);

--
-- Constraints for table `quotation_items_new`
--
ALTER TABLE `quotation_items_new`
  ADD CONSTRAINT `fk_quotation_items_inventory_new` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_quotation_items_quotation_new` FOREIGN KEY (`quotation_id`) REFERENCES `quotations_new` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `quotation_sequence`
--
ALTER TABLE `quotation_sequence`
  ADD CONSTRAINT `fk_quot_seq_organization` FOREIGN KEY (`organization_id`) REFERENCES `organizations_new` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `quotation_status_log`
--
ALTER TABLE `quotation_status_log`
  ADD CONSTRAINT `fk_status_log_quotation` FOREIGN KEY (`quotation_id`) REFERENCES `quotations_new` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_status_log_user` FOREIGN KEY (`changed_by`) REFERENCES `users_new` (`id`);

--
-- Constraints for table `report_cache`
--
ALTER TABLE `report_cache`
  ADD CONSTRAINT `fk_cache_report` FOREIGN KEY (`report_definition_id`) REFERENCES `report_definitions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `report_definitions`
--
ALTER TABLE `report_definitions`
  ADD CONSTRAINT `fk_reports_organization` FOREIGN KEY (`organization_id`) REFERENCES `organizations_new` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_reports_user` FOREIGN KEY (`created_by`) REFERENCES `users_new` (`id`);

--
-- Constraints for table `suppliers`
--
ALTER TABLE `suppliers`
  ADD CONSTRAINT `fk_suppliers_organization` FOREIGN KEY (`organization_id`) REFERENCES `organizations_new` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `users_new`
--
ALTER TABLE `users_new`
  ADD CONSTRAINT `fk_users_organization_new` FOREIGN KEY (`organization_id`) REFERENCES `organizations_new` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `user_activity_log`
--
ALTER TABLE `user_activity_log`
  ADD CONSTRAINT `fk_activity_organization` FOREIGN KEY (`organization_id`) REFERENCES `organizations_new` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_activity_user` FOREIGN KEY (`user_id`) REFERENCES `users_new` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `vehicles_new`
--
ALTER TABLE `vehicles_new`
  ADD CONSTRAINT `fk_vehicles_created_by_new` FOREIGN KEY (`created_by`) REFERENCES `users_new` (`id`),
  ADD CONSTRAINT `fk_vehicles_organization_new` FOREIGN KEY (`organization_id`) REFERENCES `organizations_new` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
