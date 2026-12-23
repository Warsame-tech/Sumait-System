-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Oct 22, 2026 at 04:00 PM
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
-- Database: `erp_hospital`
--

-- --------------------------------------------------------

--
-- Table structure for table `accounts`
--

CREATE TABLE `accounts` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `account_code` varchar(30) NOT NULL,
  `account_name` varchar(180) NOT NULL,
  `account_type_id` bigint(20) UNSIGNED NOT NULL,
  `parent_id` bigint(20) UNSIGNED DEFAULT NULL,
  `normal_balance` varchar(10) NOT NULL,
  `is_contra` tinyint(1) NOT NULL DEFAULT 0,
  `is_postable` tinyint(1) NOT NULL DEFAULT 1,
  `is_control_account` tinyint(1) NOT NULL DEFAULT 0,
  `allow_manual_posting` tinyint(1) NOT NULL DEFAULT 1,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `description` text DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `updated_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `accounts`
--

INSERT INTO `accounts` (`id`, `account_code`, `account_name`, `account_type_id`, `parent_id`, `normal_balance`, `is_contra`, `is_postable`, `is_control_account`, `allow_manual_posting`, `is_system`, `is_active`, `description`, `created_by`, `updated_by`, `created_at`, `updated_at`) VALUES
(1, '100000', 'Assets', 1, NULL, 'debit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(2, '110000', 'Current Assets', 1, 1, 'debit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(3, '110100', 'Cash and Cash Equivalents', 1, 2, 'debit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(4, '110101', 'Cash on Hand', 1, 3, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(5, '110102', 'Petty Cash', 1, 3, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(6, '110103', 'Bank Current Account', 1, 3, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, 1, '2026-10-22 10:37:58', '2026-10-22 10:58:28'),
(7, '110104', 'EVC Plus Clearing', 1, 3, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(8, '110105', 'Other Mobile Money Clearing', 1, 3, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(9, '110200', 'Receivables', 1, 2, 'debit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(10, '110201', 'Patient Accounts Receivable', 1, 9, 'debit', 0, 1, 1, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(11, '110202', 'Insurance Accounts Receivable', 1, 9, 'debit', 0, 1, 1, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(12, '110203', 'Staff Advances', 1, 9, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(13, '110204', 'Allowance for Doubtful Accounts', 1, 9, 'credit', 1, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(14, '110300', 'Inventory Assets', 1, 2, 'debit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(15, '110301', 'Pharmacy Inventory', 1, 14, 'debit', 0, 1, 1, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(16, '110302', 'Medical Supplies Inventory', 1, 14, 'debit', 0, 1, 1, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(17, '110303', 'General Store Inventory', 1, 14, 'debit', 0, 1, 1, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(18, '110304', 'Inventory in Transit', 1, 14, 'debit', 0, 1, 1, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(19, '110305', 'Inventory Valuation Allowance', 1, 14, 'credit', 1, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(20, '110400', 'Prepayments and Deposits', 1, 2, 'debit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(21, '110401', 'Prepaid Expenses', 1, 20, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(22, '110402', 'Supplier Deposits', 1, 20, 'debit', 0, 1, 1, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(23, '120000', 'Non-current Assets', 1, 1, 'debit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(24, '120101', 'Land and Buildings', 1, 23, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(25, '120102', 'Medical Equipment', 1, 23, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(26, '120103', 'Computers and IT Equipment', 1, 23, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(27, '120104', 'Furniture and Fixtures', 1, 23, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(28, '120105', 'Vehicles', 1, 23, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(29, '120106', 'Accumulated Depreciation', 1, 23, 'credit', 1, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(30, '120107', 'Intangible Assets', 1, 23, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(31, '120108', 'Accumulated Amortization', 1, 23, 'credit', 1, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(32, '200000', 'Liabilities', 2, NULL, 'credit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(33, '210000', 'Current Liabilities', 2, 32, 'credit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(34, '210101', 'Trade Accounts Payable', 2, 33, 'credit', 0, 1, 1, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(35, '210102', 'Accrued Expenses', 2, 33, 'credit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(36, '210103', 'Salaries Payable', 2, 33, 'credit', 0, 1, 1, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(37, '210104', 'Payroll Deductions Payable', 2, 33, 'credit', 0, 1, 1, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(38, '210105', 'Patient Advances and Deposits', 2, 33, 'credit', 0, 1, 1, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(39, '210106', 'Deferred Service Revenue', 2, 33, 'credit', 0, 1, 1, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(40, '210107', 'Taxes Payable', 2, 33, 'credit', 0, 1, 1, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(41, '210108', 'GRNI - Goods Received Not Invoiced', 2, 33, 'credit', 0, 1, 1, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(42, '220000', 'Long-term Liabilities', 2, 32, 'credit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(43, '220101', 'Long-term Loans Payable', 2, 42, 'credit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(44, '300000', 'Equity', 3, NULL, 'credit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(45, '310101', 'Hospital Capital', 3, 44, 'credit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(46, '310102', 'Capital Contributions', 3, 44, 'credit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(47, '310103', 'Retained Earnings', 3, 44, 'credit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(48, '310104', 'Current Year Earnings', 3, 44, 'credit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(49, '310105', 'Prior Period Adjustments', 3, 44, 'credit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(50, '400000', 'Revenue', 4, NULL, 'credit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(51, '410000', 'Clinical Service Revenue', 4, 50, 'credit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(52, '410101', 'Consultation Revenue', 4, 51, 'credit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(53, '410102', 'OPD Service Revenue', 4, 51, 'credit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(54, '410103', 'Inpatient Service Revenue', 4, 51, 'credit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(55, '410104', 'Procedure Revenue', 4, 51, 'credit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(56, '410105', 'Nursing Service Revenue', 4, 51, 'credit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(57, '420000', 'Diagnostic Revenue', 4, 50, 'credit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(58, '420101', 'Laboratory Revenue', 4, 57, 'credit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(59, '420102', 'Radiology Revenue', 4, 57, 'credit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(60, '420103', 'Other Diagnostic Revenue', 4, 57, 'credit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(61, '430000', 'Pharmacy Revenue', 4, 50, 'credit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(62, '430101', 'Pharmacy Sales Revenue', 4, 61, 'credit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(63, '440000', 'Other Operating Revenue', 4, 50, 'credit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(64, '440101', 'Other Hospital Revenue', 4, 63, 'credit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(65, '440102', 'Discounts and Revenue Adjustments', 4, 63, 'debit', 1, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(66, '440103', 'Patient Refund Adjustments', 4, 63, 'debit', 1, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(67, '450101', 'Non-operating Income', 4, 50, 'credit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(68, '500000', 'Expenses', 5, NULL, 'debit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(69, '510000', 'Clinical Cost of Services', 5, 68, 'debit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(70, '510101', 'Clinical Consumables Expense', 5, 69, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(71, '510102', 'Laboratory Consumables Expense', 5, 69, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(72, '510103', 'Radiology Consumables Expense', 5, 69, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(73, '510104', 'Pharmacy Cost of Goods Sold', 5, 69, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(74, '510105', 'Medical Supplies Cost of Goods Sold', 5, 69, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(75, '510106', 'Inventory Expiry and Write-off', 5, 69, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(76, '510107', 'Inventory Price Variance', 5, 69, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(77, '520000', 'Employee Costs', 5, 68, 'debit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(78, '520101', 'Doctor Salary Expense', 5, 77, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(79, '520102', 'Nursing Salary Expense', 5, 77, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(80, '520103', 'Administration Salary Expense', 5, 77, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:58', '2026-10-22 10:37:58'),
(81, '520104', 'Employee Benefits Expense', 5, 77, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59'),
(82, '530000', 'Administrative Expenses', 5, 68, 'debit', 0, 0, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59'),
(83, '530101', 'Utilities Expense', 5, 82, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59'),
(84, '530102', 'Rent Expense', 5, 82, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59'),
(85, '530103', 'Maintenance Expense', 5, 82, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59'),
(86, '530104', 'IT and Software Expense', 5, 82, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59'),
(87, '530105', 'Office Supplies Expense', 5, 82, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59'),
(88, '530106', 'Bank and Mobile Money Charges', 5, 82, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59'),
(89, '530107', 'Bad Debt Expense', 5, 82, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59'),
(90, '530108', 'Depreciation Expense', 5, 82, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59'),
(91, '530109', 'Amortization Expense', 5, 82, 'debit', 0, 1, 0, 0, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59'),
(92, '530110', 'Insurance Expense', 5, 82, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59'),
(93, '530111', 'Security and Cleaning Expense', 5, 82, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59'),
(94, '530112', 'Professional Fees', 5, 82, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59'),
(95, '540101', 'Finance Costs', 5, 68, 'debit', 0, 1, 0, 1, 1, 1, NULL, NULL, NULL, '2026-10-22 10:37:59', '2026-10-22 10:37:59');

-- --------------------------------------------------------

--
-- Table structure for table `account_types`
--

CREATE TABLE `account_types` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `code` varchar(30) NOT NULL,
  `name` varchar(100) NOT NULL,
  `category` varchar(30) NOT NULL,
  `normal_balance` varchar(10) NOT NULL,
  `description` text DEFAULT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `account_types`
--

INSERT INTO `account_types` (`id`, `code`, `name`, `category`, `normal_balance`, `description`, `is_system`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'AST', 'Assets', 'asset', 'debit', 'Resources controlled by the hospital, including cash, receivables, inventory and equipment.', 1, 1, '2026-10-22 10:28:08', '2026-10-22 10:28:08'),
(2, 'LIA', 'Liabilities', 'liability', 'credit', 'Financial obligations, including suppliers, loans and accrued expenses.', 1, 1, '2026-10-22 10:28:08', '2026-10-22 10:28:08'),
(3, 'EQT', 'Equity', 'equity', 'credit', 'Hospital capital, reserves and retained earnings.', 1, 1, '2026-10-22 10:28:08', '2026-10-22 10:28:08'),
(4, 'REV', 'Revenue', 'revenue', 'credit', 'Income earned from consultations, laboratory, radiology, pharmacy and other services.', 1, 1, '2026-10-22 10:28:08', '2026-10-22 10:28:08'),
(5, 'EXP', 'Expenses', 'expense', 'debit', 'Expenses incurred in providing hospital services and operating the hospital.', 1, 1, '2026-10-22 10:28:08', '2026-10-22 10:28:08');

-- --------------------------------------------------------

--
-- Table structure for table `branches`
--

CREATE TABLE `branches` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `code` varchar(30) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `is_main_branch` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `branches`
--

INSERT INTO `branches` (`id`, `name`, `code`, `phone`, `email`, `address`, `city`, `description`, `is_main_branch`, `is_active`, `sort_order`, `created_at`, `updated_at`) VALUES
(1, 'Albarako', 'alb300', '61339994', 'info@sumait.so', NULL, NULL, NULL, 0, 1, 0, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `cache`
--

CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `cache_locks`
--

CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `cities`
--

CREATE TABLE `cities` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `state_id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `code` varchar(20) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `cities`
--

INSERT INTO `cities` (`id`, `state_id`, `name`, `code`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 1, 'Dayniile', 'DNL200', 1, '2026-10-22 09:26:26', '2026-10-22 09:26:37');

-- --------------------------------------------------------

--
-- Table structure for table `countries`
--

CREATE TABLE `countries` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `iso2` char(2) NOT NULL,
  `iso3` char(3) NOT NULL,
  `nationality` varchar(100) NOT NULL,
  `phone_code` varchar(10) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `countries`
--

INSERT INTO `countries` (`id`, `name`, `iso2`, `iso3`, `nationality`, `phone_code`, `is_active`, `sort_order`, `created_at`, `updated_at`) VALUES
(1, 'Somalia', 'SO', '', '', NULL, 1, 0, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `dashboards`
--

CREATE TABLE `dashboards` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `code` varchar(50) NOT NULL,
  `route_name` varchar(150) NOT NULL,
  `icon` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `sort_order` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `dashboards`
--

INSERT INTO `dashboards` (`id`, `name`, `code`, `route_name`, `icon`, `description`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'Administration Dashboard', 'administration', 'dashboards.administration', 'layout-dashboard', 'Hospital administration and management workspace', 1, 1, '2026-10-21 11:18:58', '2026-10-21 11:51:17'),
(2, 'Clinical Dashboard', 'clinical', 'dashboards.clinical', 'stethoscope', 'Clinical consultations and patient care workspace', 2, 1, '2026-10-21 12:18:54', '2026-10-21 12:18:54');

-- --------------------------------------------------------

--
-- Table structure for table `dashboard_menu`
--

CREATE TABLE `dashboard_menu` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `dashboard_id` bigint(20) UNSIGNED NOT NULL,
  `menu_id` bigint(20) UNSIGNED NOT NULL,
  `sort_order` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `dashboard_menu`
--

INSERT INTO `dashboard_menu` (`id`, `dashboard_id`, `menu_id`, `sort_order`, `created_at`, `updated_at`) VALUES
(1, 1, 1, 1, '2026-10-21 11:18:58', '2026-10-21 11:18:58');

-- --------------------------------------------------------

--
-- Table structure for table `dashboard_user`
--

CREATE TABLE `dashboard_user` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `dashboard_id` bigint(20) UNSIGNED NOT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `dashboard_user`
--

INSERT INTO `dashboard_user` (`id`, `user_id`, `dashboard_id`, `is_default`, `created_at`, `updated_at`) VALUES
(1, 1, 1, 1, '2026-10-21 11:18:58', '2026-10-21 11:18:58'),
(2, 1, 2, 0, '2026-10-21 12:18:54', '2026-10-21 12:18:54'),
(3, 2, 2, 1, '2026-10-21 12:48:17', '2026-10-21 12:48:17');

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `code` varchar(30) NOT NULL,
  `department_type` enum('clinical','diagnostic','administrative','support') NOT NULL,
  `has_consultation` tinyint(1) NOT NULL DEFAULT 0,
  `has_admission` tinyint(1) NOT NULL DEFAULT 0,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`id`, `name`, `code`, `department_type`, `has_consultation`, `has_admission`, `description`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'General Surgery', 'SRG207', 'clinical', 1, 1, NULL, 1, '2026-10-21 10:00:36', '2026-10-21 11:16:28'),
(2, 'Genecology', 'GCY208', 'clinical', 1, 1, NULL, 1, '2026-10-21 11:16:01', '2026-10-21 11:16:01');

-- --------------------------------------------------------

--
-- Table structure for table `designations`
--

CREATE TABLE `designations` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `code` varchar(30) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `designations`
--

INSERT INTO `designations` (`id`, `name`, `code`, `description`, `is_active`, `sort_order`, `created_at`, `updated_at`) VALUES
(1, 'Doctor', 'd21', NULL, 1, 0, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `employees`
--

CREATE TABLE `employees` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `employee_no` varchar(30) NOT NULL,
  `salutation_id` bigint(20) UNSIGNED DEFAULT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) DEFAULT NULL,
  `sex` enum('male','female') NOT NULL,
  `date_of_birth` date DEFAULT NULL,
  `date_of_marriage` date DEFAULT NULL,
  `marital_status_id` bigint(20) UNSIGNED DEFAULT NULL,
  `nationality_id` bigint(20) UNSIGNED DEFAULT NULL,
  `blood_group` enum('A+','A-','B+','B-','AB+','AB-','O+','O-') DEFAULT NULL,
  `phone` varchar(30) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `job_type_id` bigint(20) UNSIGNED NOT NULL,
  `job_function_id` bigint(20) UNSIGNED NOT NULL,
  `branch_id` bigint(20) UNSIGNED NOT NULL,
  `department_id` bigint(20) UNSIGNED NOT NULL,
  `designation_id` bigint(20) UNSIGNED NOT NULL,
  `hire_date` date DEFAULT NULL,
  `employment_status` enum('active','on_leave','suspended','terminated') NOT NULL DEFAULT 'active',
  `photo` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `employees`
--

INSERT INTO `employees` (`id`, `employee_no`, `salutation_id`, `first_name`, `middle_name`, `last_name`, `sex`, `date_of_birth`, `date_of_marriage`, `marital_status_id`, `nationality_id`, `blood_group`, `phone`, `email`, `address`, `job_type_id`, `job_function_id`, `branch_id`, `department_id`, `designation_id`, `hire_date`, `employment_status`, `photo`, `created_at`, `updated_at`) VALUES
(1, 'EMP2019', 1, 'Abdulkadir', 'said', 'Ahmed', 'male', '1999-10-18', '2026-10-21', 1, 1, 'B-', '615140110', 'deerow99@gmail.com', 'Maka almukarama\r\nWabari', 1, 1, 1, 1, 1, '2026-10-01', 'active', NULL, '2026-10-21 10:56:06', '2026-10-22 07:58:26'),
(2, 'EMP2091', 2, 'Leilo', 'AlI', 'Abdi', 'female', '2020-10-21', '2021-10-29', 1, 1, 'A-', '61529986', 'wardaye@gmail.com', 'Maka almukarama\r\nWabari', 1, 1, 1, 1, 1, '2026-04-02', 'active', 'employees/c283c913-5603-4f63-8262-f8413b853e02.jpg', '2026-10-21 11:18:46', '2026-10-21 11:18:46');

-- --------------------------------------------------------

--
-- Table structure for table `failed_jobs`
--

CREATE TABLE `failed_jobs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `groups`
--

CREATE TABLE `groups` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `groups`
--

INSERT INTO `groups` (`id`, `name`, `description`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'Super Administrator', 'Protected system administration group.', 1, '2026-10-21 06:10:36', '2026-10-21 06:10:36'),
(2, 'Doctor', 'wa', 1, '2026-10-21 12:03:49', '2026-10-21 12:04:01');

-- --------------------------------------------------------

--
-- Table structure for table `jobs`
--

CREATE TABLE `jobs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint(3) UNSIGNED NOT NULL,
  `reserved_at` int(10) UNSIGNED DEFAULT NULL,
  `available_at` int(10) UNSIGNED NOT NULL,
  `created_at` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `job_batches`
--

CREATE TABLE `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int(11) NOT NULL,
  `pending_jobs` int(11) NOT NULL,
  `failed_jobs` int(11) NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext DEFAULT NULL,
  `cancelled_at` int(11) DEFAULT NULL,
  `created_at` int(11) NOT NULL,
  `finished_at` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `job_functions`
--

CREATE TABLE `job_functions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `code` varchar(30) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `job_functions`
--

INSERT INTO `job_functions` (`id`, `name`, `code`, `description`, `is_active`, `sort_order`, `created_at`, `updated_at`) VALUES
(1, 'Consultancy', 'con211', NULL, 1, 2, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `job_types`
--

CREATE TABLE `job_types` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `job_types`
--

INSERT INTO `job_types` (`id`, `name`, `description`, `is_active`, `sort_order`, `created_at`, `updated_at`) VALUES
(1, 'Doctor', 'DR2009', 1, 2, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `marital_statuses`
--

CREATE TABLE `marital_statuses` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(50) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `marital_statuses`
--

INSERT INTO `marital_statuses` (`id`, `name`, `is_active`, `sort_order`, `created_at`, `updated_at`) VALUES
(1, 'Single', 1, 1, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `menus`
--

CREATE TABLE `menus` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `icon` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `sort_order` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `menus`
--

INSERT INTO `menus` (`id`, `name`, `icon`, `description`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'Management', 'settings', 'Hospital management and administration', 1, 1, '2026-10-21 11:03:24', '2026-10-21 11:03:24'),
(2, 'Human Resources', 'users-round', 'Human Resources Management', 5, 1, '2026-10-21 13:52:08', '2026-10-21 13:52:08'),
(3, 'User Management', 'users-round', NULL, 0, 1, '2026-10-21 15:03:13', '2026-10-21 15:03:13'),
(4, 'Patients', 'users-round', NULL, 0, 1, '2026-10-22 13:03:15', '2026-10-22 13:03:15'),
(5, 'Accounting', 'wallet', NULL, 0, 1, '2026-10-22 13:37:32', '2026-10-22 13:37:32');

-- --------------------------------------------------------

--
-- Table structure for table `migrations`
--

CREATE TABLE `migrations` (
  `id` int(10) UNSIGNED NOT NULL,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `migrations`
--

INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES
(1, '0001_01_01_000001_create_cache_table', 1),
(2, '0001_01_01_000002_create_jobs_table', 1),
(3, '2026_10_21_083348_create_groups_table', 1),
(4, '2026_10_21_083702_create_departments_table', 1),
(5, '2026_10_21_084543_create_salutations_table', 1),
(6, '2026_10_21_084658_create_marital_statuses_table', 1),
(7, '2026_10_21_084812_create_countries_table', 1),
(8, '2026_10_21_084907_create_job_types_table', 1),
(9, '2026_10_21_084947_create_job_functions_table', 1),
(10, '2026_10_21_085033_create_branches_table', 1),
(11, '2026_10_21_085126_create_designations_table', 1),
(12, '2026_10_21_085333_create_employees_table', 1),
(13, '2026_10_21_085644_create_users_table', 1),
(14, '2026_10_21_090206_create_menus_table', 2),
(15, '2026_10_21_090307_create_submenus_table', 2),
(16, '2026_10_21_090538_create_permissions_table', 3),
(17, '2026_10_21_091627_create_sessions_table', 4),
(18, '2026_10_21_110934_create_dashboards_table', 5),
(19, '2026_10_21_111124_create_dashboard_user_table', 6),
(20, '2026_10_21_111444_create_dashboard_menu_table', 7),
(21, '2026_10_22_120000_remove_name_from_users_table', 8),
(22, '2026_10_22_115655_create_states_table', 9),
(23, '2026_10_22_121805_create_cities_table', 10),
(24, '2026_10_22_125148_create_patients_table', 11),
(25, '2026_10_22_132619_create_account_types_table', 12),
(26, '2026_10_22_133001_create_accounts_table', 13);

-- --------------------------------------------------------

--
-- Table structure for table `patients`
--

CREATE TABLE `patients` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `uhid` varchar(12) NOT NULL,
  `id_type` varchar(50) DEFAULT NULL,
  `id_number` varchar(100) DEFAULT NULL,
  `salutation_id` bigint(20) UNSIGNED DEFAULT NULL,
  `first_name` varchar(150) NOT NULL,
  `middle_name` varchar(150) DEFAULT NULL,
  `last_name` varchar(150) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `dob_is_estimated` tinyint(1) NOT NULL DEFAULT 0,
  `gender` varchar(20) DEFAULT NULL,
  `marital_status_id` bigint(20) UNSIGNED DEFAULT NULL,
  `mobile_number` varchar(30) DEFAULT NULL,
  `alternative_phone` varchar(30) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `area` varchar(150) DEFAULT NULL,
  `postal_code` varchar(30) DEFAULT NULL,
  `state_id` bigint(20) UNSIGNED DEFAULT NULL,
  `city_id` bigint(20) UNSIGNED DEFAULT NULL,
  `nationality` varchar(100) DEFAULT NULL,
  `blood_group` varchar(10) DEFAULT NULL,
  `relation_type` varchar(50) DEFAULT NULL,
  `relative_name` varchar(150) DEFAULT NULL,
  `relative_mobile` varchar(30) DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `patients`
--

INSERT INTO `patients` (`id`, `uhid`, `id_type`, `id_number`, `salutation_id`, `first_name`, `middle_name`, `last_name`, `date_of_birth`, `dob_is_estimated`, `gender`, `marital_status_id`, `mobile_number`, `alternative_phone`, `address`, `area`, `postal_code`, `state_id`, `city_id`, `nationality`, `blood_group`, `relation_type`, `relative_name`, `relative_mobile`, `photo_path`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'DSH202600001', NULL, NULL, 1, 'Omar', 'Ali', 'Abdi', '2026-10-22', 0, 'male', NULL, '615295556', '615140110', 'Maka almukarama', NULL, '0002098', 1, 1, 'Somali', 'Unknown', 'Parent', 'Kaalay', '615534200', 'patients/photos/a16887e9111fed206ccb6f6b4d840415.jpg', 1, '2026-10-22 10:07:19', '2026-10-22 10:16:06');

-- --------------------------------------------------------

--
-- Table structure for table `patient_uhid_sequences`
--

CREATE TABLE `patient_uhid_sequences` (
  `year` smallint(5) UNSIGNED NOT NULL,
  `last_number` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `patient_uhid_sequences`
--

INSERT INTO `patient_uhid_sequences` (`year`, `last_number`, `created_at`, `updated_at`) VALUES
(2026, 1, '2026-10-22 10:07:19', '2026-10-22 10:07:19');

-- --------------------------------------------------------

--
-- Table structure for table `permissions`
--

CREATE TABLE `permissions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `group_id` bigint(20) UNSIGNED NOT NULL,
  `submenu_id` bigint(20) UNSIGNED NOT NULL,
  `can_view` tinyint(1) NOT NULL DEFAULT 0,
  `can_create` tinyint(1) NOT NULL DEFAULT 0,
  `can_edit` tinyint(1) NOT NULL DEFAULT 0,
  `can_delete` tinyint(1) NOT NULL DEFAULT 0,
  `can_approve` tinyint(1) NOT NULL DEFAULT 0,
  `can_verify` tinyint(1) NOT NULL DEFAULT 0,
  `can_post` tinyint(1) NOT NULL DEFAULT 0,
  `can_reverse` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `permissions`
--

INSERT INTO `permissions` (`id`, `group_id`, `submenu_id`, `can_view`, `can_create`, `can_edit`, `can_delete`, `can_approve`, `can_verify`, `can_post`, `can_reverse`, `created_at`, `updated_at`) VALUES
(1, 1, 1, 1, 1, 1, 1, 0, 0, 0, 0, '2026-10-21 11:03:24', '2026-10-21 11:03:24'),
(2, 1, 2, 1, 1, 1, 0, 0, 0, 0, 0, '2026-10-21 13:53:09', '2026-10-21 13:53:09'),
(3, 1, 3, 1, 1, 1, 0, 0, 0, 0, 0, '2026-10-21 15:03:13', '2026-10-21 15:03:13'),
(4, 1, 4, 1, 1, 1, 0, 0, 0, 0, 0, '2026-10-21 15:03:13', '2026-10-21 15:11:26'),
(5, 1, 5, 1, 1, 1, 1, 1, 1, 1, 1, '2026-10-22 11:05:38', '2026-10-22 11:05:38'),
(6, 2, 1, 1, 1, 1, 1, 1, 1, 1, 1, '2026-10-22 08:06:55', '2026-10-22 08:06:55'),
(7, 2, 2, 1, 1, 1, 1, 1, 1, 1, 1, '2026-10-22 08:06:55', '2026-10-22 08:06:55'),
(8, 2, 3, 1, 0, 0, 0, 0, 0, 0, 0, '2026-10-22 08:06:55', '2026-10-22 08:06:55'),
(9, 2, 4, 1, 0, 0, 0, 0, 0, 0, 0, '2026-10-22 08:06:55', '2026-10-22 08:06:55'),
(10, 2, 5, 1, 0, 0, 0, 0, 0, 0, 0, '2026-10-22 08:06:55', '2026-10-22 08:06:55'),
(11, 1, 6, 1, 1, 1, 1, 0, 0, 0, 0, '2026-10-22 12:12:05', '2026-10-22 12:12:05'),
(12, 1, 7, 1, 1, 1, 0, 0, 0, 0, 0, '2026-10-22 12:25:02', '2026-10-22 12:25:02'),
(13, 1, 8, 1, 1, 1, 0, 0, 0, 0, 0, '2026-10-22 13:03:35', '2026-10-22 13:03:35'),
(14, 1, 9, 1, 1, 1, 1, 1, 1, 1, 1, '2026-10-22 13:39:23', '2026-10-22 13:39:23');

-- --------------------------------------------------------

--
-- Table structure for table `salutations`
--

CREATE TABLE `salutations` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(50) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `salutations`
--

INSERT INTO `salutations` (`id`, `name`, `is_active`, `sort_order`, `created_at`, `updated_at`) VALUES
(1, 'Mr', 1, 1, NULL, NULL),
(2, 'Ms', 1, 2, NULL, NULL),
(3, 'Dr', 1, 0, NULL, NULL),
(4, 'Baby Boy', 1, 0, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `sessions`
--

CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `payload` longtext NOT NULL,
  `last_activity` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `sessions`
--

INSERT INTO `sessions` (`id`, `user_id`, `ip_address`, `user_agent`, `payload`, `last_activity`) VALUES
('HHybacFvSTc6LGYExKHSHY9SIpmvY7yHKd9HJ5WJ', NULL, '127.0.0.1', 'curl/8.21.0', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoianY2S0NHWGVPMlFDbFFTMDBKOW56eld2c3hOUHRDTlFCUVB6Y05aMiI7czozOiJ1cmwiO2E6MTp7czo4OiJpbnRlbmRlZCI7czozMzoiaHR0cDovLzEyNy4wLjAuMTo4MDExL2RlcGFydG1lbnRzIjt9czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MzM6Imh0dHA6Ly8xMjcuMC4wLjE6ODAxMS9kZXBhcnRtZW50cyI7czo1OiJyb3V0ZSI7czoxNzoiZGVwYXJ0bWVudHMuaW5kZXgiO31zOjY6Il9mbGFzaCI7YToyOntzOjM6Im9sZCI7YTowOnt9czozOiJuZXciO2E6MDp7fX19', 1792594297),
('Ir4VDdjbkTdeg0viLcd185StmljaKiEzxwcrj5lV', NULL, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', 'YTozOntzOjY6Il90b2tlbiI7czo0MDoiOEVnTE5EdlhFWld0NkFhRms4SDNQQm9USXR0YzRHaDczNUxYeHdjUSI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6MjE6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMCI7czo1OiJyb3V0ZSI7czo0OiJob21lIjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319fQ==', 1792665606),
('MSi0mvgilaJF97g2NpqR2vtiI4lJFHxCYy0AgF7t', 1, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', 'YTo2OntzOjY6Il90b2tlbiI7czo0MDoibDhpUFd1Z3JER3lVbFZSRDRCV2VNUlRibEpuSFg4T1NrSWNSd21xWSI7czo5OiJfcHJldmlvdXMiO2E6Mjp7czozOiJ1cmwiO3M6NDE6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9hY2NvdW50aW5nL2FjY291bnRzIjtzOjU6InJvdXRlIjtzOjI1OiJhY2NvdW50aW5nLmFjY291bnRzLmluZGV4Ijt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTtzOjE3OiJwYXNzd29yZF9oYXNoX3dlYiI7czo2NDoiMWY1NmM1NDlmOTkwMTc5NzZiNmQzNmZkMWY5NzI2YzI2ZDZiNDE5NTYwMDQ0MGJkZDk0MzZlNmMzODk0Njk2NyI7czoxOToiYWN0aXZlX2Rhc2hib2FyZF9pZCI7aToxO30=', 1792677599),
('qwbOR6JfC2miA3VquKGlJGB59rdFlq1NcZTDixE9', NULL, '127.0.0.1', 'curl/8.21.0', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiWEFSZ1lOTkFaWnA5bk1NSnIzazFUaDdTcTNzRTluTjVxbzlOb0J0MyI7czozOiJ1cmwiO2E6MTp7czo4OiJpbnRlbmRlZCI7czozMToiaHR0cDovLzEyNy4wLjAuMTo4MDExL2VtcGxveWVlcyI7fXM6OToiX3ByZXZpb3VzIjthOjI6e3M6MzoidXJsIjtzOjMxOiJodHRwOi8vMTI3LjAuMC4xOjgwMTEvZW1wbG95ZWVzIjtzOjU6InJvdXRlIjtzOjE1OiJlbXBsb3llZXMuaW5kZXgiO31zOjY6Il9mbGFzaCI7YToyOntzOjM6Im9sZCI7YTowOnt9czozOiJuZXciO2E6MDp7fX19', 1792594296),
('TeB1FJpx8oHZbjR8awAWWzmC6Lht1bPZADJDkjfE', 1, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36', 'YTo3OntzOjY6Il90b2tlbiI7czo0MDoiZExNcGxmRlY2WlR4dVdBbGxMN3k3em5yUG5HWVlqYUJudGo2U2tWYiI7czozOiJ1cmwiO2E6MTp7czo4OiJpbnRlbmRlZCI7czo0NzoiaHR0cDovLzEyNy4wLjAuMTo4MDAwL2Rhc2hib2FyZHMvYWRtaW5pc3RyYXRpb24iO31zOjk6Il9wcmV2aW91cyI7YToyOntzOjM6InVybCI7czoyNzoiaHR0cDovLzEyNy4wLjAuMTo4MDAwL3VzZXJzIjtzOjU6InJvdXRlIjtzOjExOiJ1c2Vycy5pbmRleCI7fXM6NjoiX2ZsYXNoIjthOjI6e3M6Mzoib2xkIjthOjA6e31zOjM6Im5ldyI7YTowOnt9fXM6NTA6ImxvZ2luX3dlYl81OWJhMzZhZGRjMmIyZjk0MDE1ODBmMDE0YzdmNThlYTRlMzA5ODlkIjtpOjE7czoxNzoicGFzc3dvcmRfaGFzaF93ZWIiO3M6NjQ6IjFmNTZjNTQ5Zjk5MDE3OTc2YjZkMzZmZDFmOTcyNmMyNmQ2YjQxOTU2MDA0NDBiZGQ5NDM2ZTZjMzg5NDY5NjciO3M6MTk6ImFjdGl2ZV9kYXNoYm9hcmRfaWQiO2k6MTt9', 1792597698);

-- --------------------------------------------------------

--
-- Table structure for table `states`
--

CREATE TABLE `states` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `code` varchar(20) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `states`
--

INSERT INTO `states` (`id`, `name`, `code`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'Banadir', 'BN120', 1, '2026-10-22 09:16:35', '2026-10-22 09:16:44');

-- --------------------------------------------------------

--
-- Table structure for table `submenus`
--

CREATE TABLE `submenus` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `menu_id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `route_name` varchar(150) NOT NULL,
  `icon` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `sort_order` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `submenus`
--

INSERT INTO `submenus` (`id`, `menu_id`, `name`, `route_name`, `icon`, `description`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 1, 'Departments', 'departments.index', 'building-2', 'Manage hospital departments', 1, 1, '2026-10-21 11:03:24', '2026-10-21 11:03:24'),
(2, 2, 'Employees', 'employees.index', 'users', 'Manage hospital employees', 1, 1, '2026-10-21 13:52:48', '2026-10-21 13:52:48'),
(3, 3, 'Groups', 'groups.index', 'shield', NULL, 0, 1, '2026-10-21 15:03:13', '2026-10-21 15:03:13'),
(4, 3, 'Users', 'users.index', 'users', NULL, 0, 1, '2026-10-21 15:03:13', '2026-10-21 15:11:26'),
(5, 3, 'Group Permissions', 'group-permissions.index', 'shield-check', NULL, 0, 1, '2026-10-22 11:05:38', '2026-10-22 11:05:38'),
(6, 1, 'States', 'states.index', 'map', NULL, 0, 1, '2026-10-22 12:07:58', '2026-10-22 12:07:58'),
(7, 1, 'Cities', 'cities.index', 'map-pin', NULL, 0, 1, '2026-10-22 12:25:02', '2026-10-22 12:25:02'),
(8, 4, 'Patient Registration', 'patients.index', 'user-round-plus', NULL, 0, 1, '2026-10-22 13:03:25', '2026-10-22 13:03:25'),
(9, 5, 'Chart of Accounts', 'accounting.accounts.index', 'list-tree', NULL, 0, 1, '2026-10-22 13:37:41', '2026-10-22 13:37:41');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `employee_id` bigint(20) UNSIGNED DEFAULT NULL,
  `group_id` bigint(20) UNSIGNED NOT NULL,
  `username` varchar(100) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 1,
  `last_login_at` timestamp NULL DEFAULT NULL,
  `last_login_ip` varchar(45) DEFAULT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `employee_id`, `group_id`, `username`, `email`, `email_verified_at`, `password`, `is_active`, `must_change_password`, `last_login_at`, `last_login_ip`, `remember_token`, `created_at`, `updated_at`) VALUES
(1, NULL, 1, 'admin', NULL, NULL, '$2y$12$clx4sqo6Ad5tENbZux5.3OKdUAGR7bTX0kKHTDn229dh3ZVqgu6M.', 1, 0, '2026-10-22 07:41:02', '127.0.0.1', NULL, '2026-10-21 06:10:36', '2026-10-22 07:41:02'),
(2, 2, 2, 'leilo', 'leila@gmail.com', NULL, '$2y$12$mBU8kPjFOX2badil.vDhj.jKU1JCmDd9Bm2JCNS0AdfIQc75VDCIu', 1, 0, NULL, NULL, NULL, '2026-10-21 12:13:38', '2026-10-21 12:13:38');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `accounts`
--
ALTER TABLE `accounts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `accounts_account_code_unique` (`account_code`),
  ADD KEY `accounts_created_by_foreign` (`created_by`),
  ADD KEY `accounts_updated_by_foreign` (`updated_by`),
  ADD KEY `accounts_type_active_index` (`account_type_id`,`is_active`),
  ADD KEY `accounts_parent_code_index` (`parent_id`,`account_code`),
  ADD KEY `accounts_postable_active_index` (`is_postable`,`is_active`);

--
-- Indexes for table `account_types`
--
ALTER TABLE `account_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `account_types_code_unique` (`code`),
  ADD UNIQUE KEY `account_types_name_unique` (`name`),
  ADD KEY `account_types_category_active_index` (`category`,`is_active`),
  ADD KEY `account_types_category_index` (`category`);

--
-- Indexes for table `branches`
--
ALTER TABLE `branches`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `branches_code_unique` (`code`),
  ADD KEY `branches_name_index` (`name`),
  ADD KEY `branches_is_active_index` (`is_active`);

--
-- Indexes for table `cache`
--
ALTER TABLE `cache`
  ADD PRIMARY KEY (`key`),
  ADD KEY `cache_expiration_index` (`expiration`);

--
-- Indexes for table `cache_locks`
--
ALTER TABLE `cache_locks`
  ADD PRIMARY KEY (`key`),
  ADD KEY `cache_locks_expiration_index` (`expiration`);

--
-- Indexes for table `cities`
--
ALTER TABLE `cities`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `cities_state_name_unique` (`state_id`,`name`),
  ADD UNIQUE KEY `cities_state_code_unique` (`state_id`,`code`),
  ADD KEY `cities_state_active_index` (`state_id`,`is_active`),
  ADD KEY `cities_is_active_index` (`is_active`);

--
-- Indexes for table `countries`
--
ALTER TABLE `countries`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `countries_name_unique` (`name`),
  ADD UNIQUE KEY `countries_iso2_unique` (`iso2`),
  ADD UNIQUE KEY `countries_iso3_unique` (`iso3`);

--
-- Indexes for table `dashboards`
--
ALTER TABLE `dashboards`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `dashboards_code_unique` (`code`),
  ADD UNIQUE KEY `dashboards_route_name_unique` (`route_name`),
  ADD KEY `dashboards_is_active_sort_order_index` (`is_active`,`sort_order`);

--
-- Indexes for table `dashboard_menu`
--
ALTER TABLE `dashboard_menu`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `dashboard_menu_unique` (`dashboard_id`,`menu_id`),
  ADD KEY `dashboard_menu_menu_id_foreign` (`menu_id`),
  ADD KEY `dashboard_menu_dashboard_id_sort_order_index` (`dashboard_id`,`sort_order`);

--
-- Indexes for table `dashboard_user`
--
ALTER TABLE `dashboard_user`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `dashboard_user_unique` (`user_id`,`dashboard_id`),
  ADD KEY `dashboard_user_dashboard_id_foreign` (`dashboard_id`),
  ADD KEY `dashboard_user_user_id_is_default_index` (`user_id`,`is_default`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `departments_name_unique` (`name`),
  ADD UNIQUE KEY `departments_code_unique` (`code`);

--
-- Indexes for table `designations`
--
ALTER TABLE `designations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `designations_code_unique` (`code`),
  ADD KEY `designations_name_index` (`name`),
  ADD KEY `designations_is_active_index` (`is_active`);

--
-- Indexes for table `employees`
--
ALTER TABLE `employees`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `employees_employee_no_unique` (`employee_no`),
  ADD KEY `employees_salutation_id_foreign` (`salutation_id`),
  ADD KEY `employees_marital_status_id_foreign` (`marital_status_id`),
  ADD KEY `employees_nationality_id_foreign` (`nationality_id`),
  ADD KEY `employees_job_type_id_foreign` (`job_type_id`),
  ADD KEY `employees_job_function_id_foreign` (`job_function_id`),
  ADD KEY `employees_department_id_foreign` (`department_id`),
  ADD KEY `employees_designation_id_foreign` (`designation_id`),
  ADD KEY `employees_first_name_index` (`first_name`),
  ADD KEY `employees_phone_index` (`phone`),
  ADD KEY `employees_branch_id_department_id_employment_status_index` (`branch_id`,`department_id`,`employment_status`);

--
-- Indexes for table `failed_jobs`
--
ALTER TABLE `failed_jobs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`);

--
-- Indexes for table `groups`
--
ALTER TABLE `groups`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `groups_name_unique` (`name`);

--
-- Indexes for table `jobs`
--
ALTER TABLE `jobs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `jobs_queue_index` (`queue`);

--
-- Indexes for table `job_batches`
--
ALTER TABLE `job_batches`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `job_functions`
--
ALTER TABLE `job_functions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `job_functions_code_unique` (`code`),
  ADD KEY `job_functions_name_index` (`name`);

--
-- Indexes for table `job_types`
--
ALTER TABLE `job_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `job_types_name_unique` (`name`);

--
-- Indexes for table `marital_statuses`
--
ALTER TABLE `marital_statuses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `marital_statuses_name_unique` (`name`);

--
-- Indexes for table `menus`
--
ALTER TABLE `menus`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `menus_name_unique` (`name`),
  ADD KEY `menus_is_active_sort_order_index` (`is_active`,`sort_order`);

--
-- Indexes for table `migrations`
--
ALTER TABLE `migrations`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `patients`
--
ALTER TABLE `patients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `patients_uhid_unique` (`uhid`),
  ADD KEY `patients_salutation_id_foreign` (`salutation_id`),
  ADD KEY `patients_marital_status_id_foreign` (`marital_status_id`),
  ADD KEY `patients_city_id_foreign` (`city_id`),
  ADD KEY `patients_name_index` (`first_name`,`last_name`),
  ADD KEY `patients_mobile_index` (`mobile_number`),
  ADD KEY `patients_location_index` (`state_id`,`city_id`),
  ADD KEY `patients_status_created_index` (`is_active`,`created_at`),
  ADD KEY `patients_id_number_index` (`id_number`);

--
-- Indexes for table `patient_uhid_sequences`
--
ALTER TABLE `patient_uhid_sequences`
  ADD PRIMARY KEY (`year`);

--
-- Indexes for table `permissions`
--
ALTER TABLE `permissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `permissions_group_submenu_unique` (`group_id`,`submenu_id`),
  ADD KEY `permissions_submenu_id_index` (`submenu_id`);

--
-- Indexes for table `salutations`
--
ALTER TABLE `salutations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `salutations_name_unique` (`name`);

--
-- Indexes for table `sessions`
--
ALTER TABLE `sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sessions_user_id_index` (`user_id`),
  ADD KEY `sessions_last_activity_index` (`last_activity`);

--
-- Indexes for table `states`
--
ALTER TABLE `states`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `states_name_unique` (`name`),
  ADD UNIQUE KEY `states_code_unique` (`code`),
  ADD KEY `states_is_active_index` (`is_active`);

--
-- Indexes for table `submenus`
--
ALTER TABLE `submenus`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `submenus_menu_id_name_unique` (`menu_id`,`name`),
  ADD UNIQUE KEY `submenus_route_name_unique` (`route_name`),
  ADD KEY `submenus_menu_id_is_active_sort_order_index` (`menu_id`,`is_active`,`sort_order`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `users_username_unique` (`username`),
  ADD UNIQUE KEY `users_employee_id_unique` (`employee_id`),
  ADD UNIQUE KEY `users_email_unique` (`email`),
  ADD KEY `users_group_id_foreign` (`group_id`),
  ADD KEY `users_is_active_index` (`is_active`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `accounts`
--
ALTER TABLE `accounts`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=96;

--
-- AUTO_INCREMENT for table `account_types`
--
ALTER TABLE `account_types`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `branches`
--
ALTER TABLE `branches`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `cities`
--
ALTER TABLE `cities`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `countries`
--
ALTER TABLE `countries`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `dashboards`
--
ALTER TABLE `dashboards`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `dashboard_menu`
--
ALTER TABLE `dashboard_menu`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `dashboard_user`
--
ALTER TABLE `dashboard_user`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `designations`
--
ALTER TABLE `designations`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `employees`
--
ALTER TABLE `employees`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `failed_jobs`
--
ALTER TABLE `failed_jobs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `groups`
--
ALTER TABLE `groups`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `jobs`
--
ALTER TABLE `jobs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `job_functions`
--
ALTER TABLE `job_functions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `job_types`
--
ALTER TABLE `job_types`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `marital_statuses`
--
ALTER TABLE `marital_statuses`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `menus`
--
ALTER TABLE `menus`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `migrations`
--
ALTER TABLE `migrations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `patients`
--
ALTER TABLE `patients`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `permissions`
--
ALTER TABLE `permissions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `salutations`
--
ALTER TABLE `salutations`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `states`
--
ALTER TABLE `states`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `submenus`
--
ALTER TABLE `submenus`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `accounts`
--
ALTER TABLE `accounts`
  ADD CONSTRAINT `accounts_account_type_id_foreign` FOREIGN KEY (`account_type_id`) REFERENCES `account_types` (`id`),
  ADD CONSTRAINT `accounts_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `accounts_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `accounts` (`id`),
  ADD CONSTRAINT `accounts_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `cities`
--
ALTER TABLE `cities`
  ADD CONSTRAINT `cities_state_id_foreign` FOREIGN KEY (`state_id`) REFERENCES `states` (`id`);

--
-- Constraints for table `dashboard_menu`
--
ALTER TABLE `dashboard_menu`
  ADD CONSTRAINT `dashboard_menu_dashboard_id_foreign` FOREIGN KEY (`dashboard_id`) REFERENCES `dashboards` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `dashboard_menu_menu_id_foreign` FOREIGN KEY (`menu_id`) REFERENCES `menus` (`id`);

--
-- Constraints for table `dashboard_user`
--
ALTER TABLE `dashboard_user`
  ADD CONSTRAINT `dashboard_user_dashboard_id_foreign` FOREIGN KEY (`dashboard_id`) REFERENCES `dashboards` (`id`),
  ADD CONSTRAINT `dashboard_user_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `employees`
--
ALTER TABLE `employees`
  ADD CONSTRAINT `employees_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `employees_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`),
  ADD CONSTRAINT `employees_designation_id_foreign` FOREIGN KEY (`designation_id`) REFERENCES `designations` (`id`),
  ADD CONSTRAINT `employees_job_function_id_foreign` FOREIGN KEY (`job_function_id`) REFERENCES `job_functions` (`id`),
  ADD CONSTRAINT `employees_job_type_id_foreign` FOREIGN KEY (`job_type_id`) REFERENCES `job_types` (`id`),
  ADD CONSTRAINT `employees_marital_status_id_foreign` FOREIGN KEY (`marital_status_id`) REFERENCES `marital_statuses` (`id`),
  ADD CONSTRAINT `employees_nationality_id_foreign` FOREIGN KEY (`nationality_id`) REFERENCES `countries` (`id`),
  ADD CONSTRAINT `employees_salutation_id_foreign` FOREIGN KEY (`salutation_id`) REFERENCES `salutations` (`id`);

--
-- Constraints for table `patients`
--
ALTER TABLE `patients`
  ADD CONSTRAINT `patients_city_id_foreign` FOREIGN KEY (`city_id`) REFERENCES `cities` (`id`),
  ADD CONSTRAINT `patients_marital_status_id_foreign` FOREIGN KEY (`marital_status_id`) REFERENCES `marital_statuses` (`id`),
  ADD CONSTRAINT `patients_salutation_id_foreign` FOREIGN KEY (`salutation_id`) REFERENCES `salutations` (`id`),
  ADD CONSTRAINT `patients_state_id_foreign` FOREIGN KEY (`state_id`) REFERENCES `states` (`id`);

--
-- Constraints for table `permissions`
--
ALTER TABLE `permissions`
  ADD CONSTRAINT `permissions_group_id_foreign` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`),
  ADD CONSTRAINT `permissions_submenu_id_foreign` FOREIGN KEY (`submenu_id`) REFERENCES `submenus` (`id`);

--
-- Constraints for table `submenus`
--
ALTER TABLE `submenus`
  ADD CONSTRAINT `submenus_menu_id_foreign` FOREIGN KEY (`menu_id`) REFERENCES `menus` (`id`);

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_employee_id_foreign` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`),
  ADD CONSTRAINT `users_group_id_foreign` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
