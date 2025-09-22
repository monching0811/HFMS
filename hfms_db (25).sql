-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Sep 22, 2025 at 09:51 AM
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
-- Database: `hfms_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `accounts`
--

CREATE TABLE `accounts` (
  `id` int(11) NOT NULL,
  `account_name` varchar(255) NOT NULL,
  `account_type` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `accounts_payable`
--

CREATE TABLE `accounts_payable` (
  `id` int(11) NOT NULL,
  `invoice_id` varchar(255) NOT NULL,
  `vendor` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `due_date` date NOT NULL,
  `status` enum('Pending','Paid','Overdue') NOT NULL DEFAULT 'Pending',
  `journal_entry_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `source_request_id` int(11) DEFAULT NULL,
  `created_by_user_id` int(11) DEFAULT NULL,
  `payment_id` int(11) DEFAULT NULL,
  `gl_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `accounts_payable`
--

INSERT INTO `accounts_payable` (`id`, `invoice_id`, `vendor`, `description`, `amount`, `due_date`, `status`, `journal_entry_id`, `created_at`, `updated_at`, `source_request_id`, `created_by_user_id`, `payment_id`, `gl_id`) VALUES
(9, 'MERALCO-001', 'Meralco', 'qwqwqw', 200.00, '2025-09-19', 'Paid', NULL, '2025-09-19 04:06:30', '2025-09-19 04:06:54', NULL, 4, NULL, 18),
(10, 'MERALCO-001', 'testmon', 'qwqwqqw', 200.00, '2025-09-19', 'Paid', NULL, '2025-09-19 04:08:38', '2025-09-19 04:08:52', NULL, 4, NULL, 20),
(11, 'testvoice12345', 'testmon21', 'erere', 100.00, '2025-09-19', 'Paid', NULL, '2025-09-19 04:12:16', '2025-09-19 04:12:32', NULL, 4, NULL, 22);

-- --------------------------------------------------------

--
-- Table structure for table `accounts_receivable`
--

CREATE TABLE `accounts_receivable` (
  `id` int(11) NOT NULL,
  `invoice_id` varchar(255) NOT NULL,
  `payer_name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `due_date` date NOT NULL,
  `status` enum('Outstanding','Partially Paid','Paid','Overdue') NOT NULL DEFAULT 'Outstanding',
  `journal_entry_id` int(11) DEFAULT NULL,
  `gl_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `source_request_id` int(11) DEFAULT NULL,
  `created_by_user_id` int(11) NOT NULL,
  `amount_paid` decimal(10,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `accounts_receivable`
--

INSERT INTO `accounts_receivable` (`id`, `invoice_id`, `payer_name`, `description`, `amount`, `due_date`, `status`, `journal_entry_id`, `gl_id`, `created_at`, `updated_at`, `source_request_id`, `created_by_user_id`, `amount_paid`) VALUES
(3, 'testvoice12345455', 'mitch', 'qwqwqw', 100.00, '2025-09-19', 'Paid', NULL, 24, '2025-09-19 04:19:15', '2025-09-19 04:19:34', NULL, 4, 100.00);

-- --------------------------------------------------------

--
-- Table structure for table `budgets`
--

CREATE TABLE `budgets` (
  `id` int(11) NOT NULL,
  `department_id` int(11) NOT NULL,
  `fiscal_year` int(11) NOT NULL,
  `allocated_amount` decimal(10,2) NOT NULL,
  `spent_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `budget_name` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `budget_history`
--

CREATE TABLE `budget_history` (
  `id` int(11) NOT NULL,
  `budget_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `action_type` varchar(50) NOT NULL,
  `old_amount` decimal(10,2) NOT NULL,
  `new_amount` decimal(10,2) NOT NULL,
  `reason` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `chart_of_accounts`
--

CREATE TABLE `chart_of_accounts` (
  `id` int(11) NOT NULL,
  `account_name` varchar(255) NOT NULL,
  `account_type` enum('Asset','Liability','Equity','Revenue','Expense') NOT NULL,
  `normal_balance` enum('Debit','Credit') NOT NULL,
  `current_balance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `chart_of_accounts`
--

INSERT INTO `chart_of_accounts` (`id`, `account_name`, `account_type`, `normal_balance`, `current_balance`, `created_at`) VALUES
(1, 'Cash in Bank', 'Asset', 'Debit', -100.00, '2025-09-08 13:28:32'),
(2, 'Accounts Receivable - Patients', 'Asset', 'Debit', 0.00, '2025-09-08 13:28:32'),
(3, 'Medical Supplies Expense', 'Expense', 'Debit', 0.00, '2025-09-08 13:28:32'),
(4, 'Salaries Expense - Medical Staff', 'Expense', 'Debit', 0.00, '2025-09-08 13:28:32'),
(5, 'Professional Fees Revenue', 'Revenue', 'Credit', 0.00, '2025-09-08 13:28:32'),
(6, 'Room and Board Revenue', 'Revenue', 'Credit', 0.00, '2025-09-08 13:28:32'),
(7, 'Miscellaneous Expense', 'Expense', 'Debit', 0.00, '2025-09-14 04:29:54'),
(1010, 'Cash', 'Asset', 'Debit', 0.00, '2025-09-14 13:06:36'),
(1020, 'Accounts Receivable', 'Asset', 'Debit', 0.00, '2025-09-16 08:45:34'),
(2010, 'Accounts Payable', 'Liability', 'Credit', 0.00, '2025-09-16 08:45:34'),
(4000, 'Revenue', 'Revenue', 'Credit', 0.00, '2025-09-16 08:46:22'),
(4010, 'Service Income', 'Revenue', 'Credit', 0.00, '2025-09-16 10:13:09'),
(5000, 'Expenses', 'Expense', 'Debit', 0.00, '2025-09-16 08:45:34');

-- --------------------------------------------------------

--
-- Table structure for table `collections`
--

CREATE TABLE `collections` (
  `id` int(11) NOT NULL,
  `source_module` varchar(50) NOT NULL,
  `source_id` int(11) NOT NULL,
  `payer_name` varchar(255) DEFAULT NULL,
  `ar_invoice_id` int(11) DEFAULT NULL,
  `payer_type` varchar(50) DEFAULT NULL,
  `date_received` date DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) NOT NULL,
  `reference_number` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_by` int(11) DEFAULT NULL,
  `journal_entry_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `collections`
--

INSERT INTO `collections` (`id`, `source_module`, `source_id`, `payer_name`, `ar_invoice_id`, `payer_type`, `date_received`, `amount`, `payment_method`, `reference_number`, `description`, `created_at`, `created_by`, `journal_entry_id`) VALUES
(4, '', 0, 'mitch', 3, 'Accounts Receivable', NULL, 100.00, 'Cash', 'E-0987654659', 'Collection for AR ID #3 (Invoice #testvoice12345455)', '2025-09-19 04:19:34', 4, 25);

-- --------------------------------------------------------

--
-- Table structure for table `collection_items`
--

CREATE TABLE `collection_items` (
  `id` int(11) NOT NULL,
  `collection_id` int(11) NOT NULL,
  `description` varchar(255) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `accounts_receivable_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`id`, `name`) VALUES
(1, 'General Employee Department');

-- --------------------------------------------------------

--
-- Table structure for table `disbursements`
--

CREATE TABLE `disbursements` (
  `id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `source_module` varchar(50) DEFAULT NULL,
  `source_id` int(11) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `expense_account_id` int(11) DEFAULT NULL,
  `request_id` int(11) DEFAULT NULL,
  `status` enum('Pending','Paid','Cancelled','Disbursed') NOT NULL DEFAULT 'Pending',
  `processed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_by_user_id` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `accounts_payable_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `disbursements`
--

INSERT INTO `disbursements` (`id`, `amount`, `source_module`, `source_id`, `description`, `expense_account_id`, `request_id`, `status`, `processed_at`, `created_at`, `created_by_user_id`, `updated_at`, `accounts_payable_id`) VALUES
(9, 100.00, NULL, NULL, 'Payment for Invoice #INV-45670 from Meralco', NULL, NULL, 'Disbursed', NULL, '2025-09-19 03:57:05', 4, '2025-09-19 03:57:05', 7),
(10, 100.00, NULL, NULL, 'Payment for Invoice #MERALCO-001 from Meralco', NULL, NULL, 'Disbursed', NULL, '2025-09-19 03:58:13', 4, '2025-09-19 03:58:13', 8),
(11, 200.00, NULL, NULL, 'Payment for Invoice #MERALCO-001 from Meralco', NULL, NULL, 'Disbursed', NULL, '2025-09-19 04:06:54', 4, '2025-09-19 04:06:54', 9),
(12, 200.00, NULL, NULL, 'Payment for Invoice #MERALCO-001 from testmon', NULL, NULL, 'Disbursed', NULL, '2025-09-19 04:08:52', 4, '2025-09-19 04:08:52', 10),
(13, 100.00, NULL, NULL, 'Payment for Invoice #testvoice12345 from testmon21', NULL, NULL, 'Disbursed', NULL, '2025-09-19 04:12:32', 4, '2025-09-19 04:12:32', 11);

-- --------------------------------------------------------

--
-- Table structure for table `disbursement_items`
--

CREATE TABLE `disbursement_items` (
  `id` int(11) NOT NULL,
  `disbursement_id` int(11) NOT NULL,
  `item_description` varchar(255) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `reference_number` varchar(100) DEFAULT NULL,
  `expense_account_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `disbursement_items`
--

INSERT INTO `disbursement_items` (`id`, `disbursement_id`, `item_description`, `amount`, `reference_number`, `expense_account_id`) VALUES
(1, 6, 'Reimbursement', 100.00, 'T-ABC123456722', 4),
(2, 7, 'Petty Cash', 300.00, 'T-ABC123456780', 4);

-- --------------------------------------------------------

--
-- Table structure for table `general_ledger`
--

CREATE TABLE `general_ledger` (
  `id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `description` text NOT NULL,
  `source_document_type` varchar(50) NOT NULL,
  `created_by` int(11) NOT NULL,
  `source_document_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `general_ledger`
--

INSERT INTO `general_ledger` (`id`, `created_at`, `description`, `source_document_type`, `created_by`, `source_document_id`) VALUES
(22, '2025-09-18 16:00:00', 'Invoice #testvoice12345 from testmon21', 'Accounts Payable', 4, 11),
(23, '2025-09-19 04:12:32', 'Payment for AP Invoice #testvoice12345 to testmon21', 'Disbursement', 4, 11),
(24, '2025-09-18 16:00:00', 'Invoice #testvoice12345455 to mitch', 'Accounts Receivable', 4, 3),
(25, '2025-09-19 04:19:34', 'Collection for AR ID #3 (Invoice #testvoice12345455)', 'Collection', 4, 4);

-- --------------------------------------------------------

--
-- Table structure for table `general_ledger_lines`
--

CREATE TABLE `general_ledger_lines` (
  `id` int(11) NOT NULL,
  `journal_entry_id` int(11) NOT NULL,
  `gl_id` int(11) DEFAULT NULL,
  `account_id` int(11) NOT NULL,
  `debit` decimal(10,2) NOT NULL DEFAULT 0.00,
  `credit` decimal(10,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `general_ledger_lines`
--

INSERT INTO `general_ledger_lines` (`id`, `journal_entry_id`, `gl_id`, `account_id`, `debit`, `credit`) VALUES
(43, 22, NULL, 5000, 100.00, 0.00),
(44, 22, NULL, 2010, 0.00, 100.00),
(45, 23, NULL, 2010, 100.00, 0.00),
(46, 23, NULL, 1, 0.00, 100.00),
(47, 24, NULL, 1020, 100.00, 0.00),
(48, 24, NULL, 4000, 0.00, 100.00),
(49, 25, NULL, 1010, 100.00, 0.00),
(50, 25, NULL, 1020, 0.00, 100.00);

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `recipient_role` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `requests`
--

CREATE TABLE `requests` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `department_id` int(11) NOT NULL,
  `request_type` varchar(255) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `description` text NOT NULL,
  `status` enum('Pending','Approved','Rejected','Disbursed') NOT NULL DEFAULT 'Pending',
  `attachment_path` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `expense_account_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `request_history`
--

CREATE TABLE `request_history` (
  `id` int(11) NOT NULL,
  `request_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `action` enum('Submitted','Approved','Rejected','Commented') NOT NULL,
  `comments` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `role` enum('Admin','Accountant','Employee') NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password_hash`, `full_name`, `email`, `role`, `department_id`, `status`, `created_at`, `updated_at`) VALUES
(3, 'employee_user', '$2y$10$jwFPoUQiYivPQysK4FWjFuh2iYvPFmSwGEmEsdTsNxd5BYJ4npl76', 'Employee User', 'employee@hfms.com', 'Employee', 1, 'Active', '2025-08-16 14:50:09', '2025-08-16 14:50:09'),
(4, 'accountant_user', '$2y$10$mIQ1fk2Kp5nUaBuOMjSIQuAJmSO/eevf29OkyDdIxhTP78lDF4eYa', 'Accountant User', 'accountant@hfms.com', 'Accountant', NULL, 'Active', '2025-09-04 04:21:41', '2025-09-04 04:21:41');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `accounts`
--
ALTER TABLE `accounts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `account_name` (`account_name`);

--
-- Indexes for table `accounts_payable`
--
ALTER TABLE `accounts_payable`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_vendor` (`vendor`),
  ADD KEY `idx_due_date` (`due_date`),
  ADD KEY `fk_ap_journal` (`journal_entry_id`),
  ADD KEY `fk_ap_created_by` (`created_by_user_id`),
  ADD KEY `fk_ap_payment` (`payment_id`),
  ADD KEY `fk_ap_gl` (`gl_id`);

--
-- Indexes for table `accounts_receivable`
--
ALTER TABLE `accounts_receivable`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `invoice_id` (`invoice_id`);

--
-- Indexes for table `budgets`
--
ALTER TABLE `budgets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `department_id` (`department_id`,`fiscal_year`);

--
-- Indexes for table `budget_history`
--
ALTER TABLE `budget_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `budget_id` (`budget_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `chart_of_accounts`
--
ALTER TABLE `chart_of_accounts`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `collections`
--
ALTER TABLE `collections`
  ADD PRIMARY KEY (`id`),
  ADD KEY `source_id` (`source_id`),
  ADD KEY `created_by_user_id` (`created_by`);

--
-- Indexes for table `collection_items`
--
ALTER TABLE `collection_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `collection_id` (`collection_id`),
  ADD KEY `accounts_receivable_id` (`accounts_receivable_id`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `disbursements`
--
ALTER TABLE `disbursements`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `request_id` (`request_id`),
  ADD KEY `fk_disbursements_user` (`created_by_user_id`);

--
-- Indexes for table `disbursement_items`
--
ALTER TABLE `disbursement_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `disbursement_id` (`disbursement_id`);

--
-- Indexes for table `general_ledger`
--
ALTER TABLE `general_ledger`
  ADD PRIMARY KEY (`id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `general_ledger_lines`
--
ALTER TABLE `general_ledger_lines`
  ADD PRIMARY KEY (`id`),
  ADD KEY `journal_entry_id` (`journal_entry_id`),
  ADD KEY `account_id` (`account_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `requests`
--
ALTER TABLE `requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `department_id` (`department_id`),
  ADD KEY `fk_requests_account` (`expense_account_id`);

--
-- Indexes for table `request_history`
--
ALTER TABLE `request_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `request_id` (`request_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `department_id` (`department_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `accounts`
--
ALTER TABLE `accounts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `accounts_payable`
--
ALTER TABLE `accounts_payable`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `accounts_receivable`
--
ALTER TABLE `accounts_receivable`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `budgets`
--
ALTER TABLE `budgets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `budget_history`
--
ALTER TABLE `budget_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `chart_of_accounts`
--
ALTER TABLE `chart_of_accounts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5001;

--
-- AUTO_INCREMENT for table `collections`
--
ALTER TABLE `collections`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `collection_items`
--
ALTER TABLE `collection_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `disbursements`
--
ALTER TABLE `disbursements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `disbursement_items`
--
ALTER TABLE `disbursement_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `general_ledger`
--
ALTER TABLE `general_ledger`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `general_ledger_lines`
--
ALTER TABLE `general_ledger_lines`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=51;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `requests`
--
ALTER TABLE `requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `request_history`
--
ALTER TABLE `request_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `budgets`
--
ALTER TABLE `budgets`
  ADD CONSTRAINT `budgets_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
