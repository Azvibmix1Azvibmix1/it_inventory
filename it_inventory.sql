-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 13, 2026 at 06:31 PM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.5.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `it_inventory`
--

-- --------------------------------------------------------

--
-- Table structure for table `assets`
--

CREATE TABLE `assets` (
  `id` int(11) NOT NULL,
  `asset_tag` varchar(50) NOT NULL,
  `serial_no` varchar(100) NOT NULL,
  `mac_address` varchar(32) DEFAULT NULL,
  `host_name` varchar(100) DEFAULT NULL,
  `brand` varchar(50) NOT NULL,
  `model` varchar(50) NOT NULL,
  `type` varchar(50) NOT NULL,
  `status` varchar(20) DEFAULT 'Active',
  `location_id` int(11) DEFAULT NULL,
  `assigned_to` int(11) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `purchase_date` date DEFAULT NULL,
  `warranty_expiry` date DEFAULT NULL,
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `assets`
--

INSERT INTO `assets` (`id`, `asset_tag`, `serial_no`, `mac_address`, `host_name`, `brand`, `model`, `type`, `status`, `location_id`, `assigned_to`, `created_by`, `created_at`, `purchase_date`, `warranty_expiry`, `notes`) VALUES
(91, 'AST-000091', '', 'AA-BB-CC-DD-FF-DD', NULL, '', '', 'Desktop', 'Active', 66, 7, 7, '2026-12-10 17:44:39', NULL, NULL, ''),
(93, 'AST-000093', '', NULL, NULL, '', '', 'Laptop', 'Active', 66, 7, 7, '2026-12-10 17:45:28', NULL, NULL, ''),
(94, 'AST-000094', '', NULL, NULL, '', '', 'Desktop', 'Active', 66, 7, 7, '2026-12-10 18:07:44', NULL, NULL, ''),
(95, 'AST-000095', '', NULL, NULL, '', '', 'Desktop', 'Active', 66, 7, 7, '2026-12-12 21:54:25', NULL, '2026-12-12', '');

-- --------------------------------------------------------

--
-- Table structure for table `asset_logs`
--

CREATE TABLE `asset_logs` (
  `id` int(11) NOT NULL,
  `asset_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(50) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `asset_logs`
--

INSERT INTO `asset_logs` (`id`, `asset_id`, `user_id`, `action`, `details`, `created_at`) VALUES
(47, 91, 7, 'create', 'إضافة جهاز | Tag=AST-000091 | Type=Desktop | LocationID=66', '2026-12-10 17:44:39'),
(48, 93, 7, 'create', 'إضافة جهاز | Tag=AST-000093 | Type=Laptop | LocationID=66', '2026-12-10 17:45:28'),
(49, 94, 7, 'create', 'إضافة جهاز | Tag=AST-000094 | Type=Desktop | LocationID=66', '2026-12-10 18:07:44'),
(50, 95, 7, 'create', 'إضافة جهاز | Tag=AST-000095 | Type=Desktop | LocationID=66', '2026-12-12 21:54:25');

-- --------------------------------------------------------

--
-- Table structure for table `license_assignments`
--

CREATE TABLE `license_assignments` (
  `id` int(11) NOT NULL,
  `license_id` int(11) NOT NULL,
  `asset_id` int(11) NOT NULL,
  `assigned_by` int(11) DEFAULT NULL,
  `assigned_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `locations`
--

CREATE TABLE `locations` (
  `id` int(11) NOT NULL,
  `name_ar` varchar(255) NOT NULL,
  `name_en` varchar(255) DEFAULT NULL,
  `type` varchar(50) NOT NULL DEFAULT 'Building',
  `parent_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `locations`
--

INSERT INTO `locations` (`id`, `name_ar`, `name_en`, `type`, `parent_id`, `created_at`) VALUES
(66, 'مبنى 8', 'BULDING 8', 'College', NULL, '2026-12-10 17:44:05');

-- --------------------------------------------------------

--
-- Table structure for table `locations_audit`
--

CREATE TABLE `locations_audit` (
  `id` int(11) NOT NULL,
  `location_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(80) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `locations_audit`
--

INSERT INTO `locations_audit` (`id`, `location_id`, `user_id`, `action`, `details`, `created_at`) VALUES
(1, 34, 8, 'update_location', '{\"id\":34,\"name_ar\":\"20\",\"name_en\":\"20\",\"type\":\"Building\",\"parent_id\":14}', '2026-01-02 19:25:22'),
(2, 34, 8, 'update_permissions', 'Updated location permissions', '2026-01-02 19:25:50'),
(3, 34, 8, 'update_permissions', 'Updated location permissions', '2026-01-02 19:26:09'),
(4, 34, 8, 'update_permissions', 'Updated location permissions', '2026-01-02 19:26:15'),
(5, 34, 8, 'update_permissions', 'Updated location permissions', '2026-01-02 19:34:48'),
(6, 33, 7, 'delete_location', 'Deleted', '2026-01-03 10:52:08'),
(7, 29, 7, 'update_permissions', 'Updated location permissions', '2026-01-03 10:59:12'),
(8, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-03 10:59:53'),
(9, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-03 10:59:58'),
(10, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-03 11:49:20'),
(11, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-03 11:49:47'),
(12, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-03 11:50:37'),
(13, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-03 11:51:24'),
(14, 34, 7, 'delete_location', 'Deleted', '2026-01-03 18:23:27'),
(15, 32, 7, 'delete_location', 'Deleted', '2026-01-03 18:23:40'),
(16, 29, 7, 'delete_location', 'Deleted', '2026-01-03 18:23:44'),
(17, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-03 19:37:33'),
(18, 14, 7, 'add_location', '{\"name_ar\":\"20\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}', '2026-01-04 11:49:02'),
(19, 35, 7, 'add_location', '{\"name_ar\":\"1\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-04 11:49:32'),
(20, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-04 11:50:34'),
(21, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-04 11:50:40'),
(22, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-04 11:50:43'),
(23, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-04 11:51:01'),
(24, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-04 11:51:05'),
(25, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-04 11:51:07'),
(26, 14, 7, 'update_location', '{\"id\":14,\"name_ar\":\"الرئيسي طلاب\",\"name_en\":\"asfan\",\"type\":\"College\",\"parent_id\":null}', '2026-01-05 08:02:39'),
(27, 35, 7, 'update_location', '{\"id\":35,\"name_ar\":\"مبنى : 20\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14}', '2026-01-05 08:03:23'),
(28, 36, 7, 'update_location', '{\"id\":36,\"name_ar\":\"معمل : 1\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35}', '2026-01-05 08:03:39'),
(29, 0, 7, 'add_location', '{\"name_ar\":\"معمل : 2\",\"name_en\":\"\",\"type\":\"College\",\"parent_id\":null,\"name_err\":\"\"}', '2026-01-05 08:04:23'),
(30, 37, 7, 'delete_location', 'Deleted', '2026-01-05 08:04:32'),
(31, 35, 7, 'add_location', '{\"name_ar\":\"معمل : 2\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-05 08:04:48'),
(32, 35, 7, 'add_location', '{\"name_ar\":\"مبنى : 3\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-05 08:05:07'),
(33, 0, 7, 'add_location', '{\"name_ar\":\"معمل : 4\",\"name_en\":\"\",\"type\":\"College\",\"parent_id\":null,\"name_err\":\"\"}', '2026-01-05 08:05:23'),
(34, 40, 7, 'update_location', '{\"id\":40,\"name_ar\":\"معمل : 4\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":35}', '2026-01-05 08:05:37'),
(35, 40, 7, 'delete_location', 'Deleted', '2026-01-05 08:05:53'),
(36, 35, 7, 'add_location', '{\"name_ar\":\"معمل : 4\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-05 08:06:10'),
(37, 41, 7, 'delete_location', 'Deleted', '2026-01-05 08:06:17'),
(38, 35, 7, 'add_location', '{\"name_ar\":\"معمل : 4\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-05 08:06:33'),
(39, 39, 7, 'delete_location', 'Deleted', '2026-01-05 08:06:49'),
(40, 38, 7, 'delete_location', 'Deleted', '2026-01-05 08:06:51'),
(41, 42, 7, 'delete_location', 'Deleted', '2026-01-05 08:06:54'),
(42, 35, 7, 'add_location', '{\"name_ar\":\"معمل : 2\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-05 08:07:04'),
(43, 35, 7, 'add_location', '{\"name_ar\":\"معمل : 3\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-05 08:07:19'),
(44, 44, 7, 'delete_location', 'Deleted', '2026-01-05 08:07:27'),
(45, 43, 7, 'delete_location', 'Deleted', '2026-01-05 08:07:42'),
(46, 35, 7, 'add_location', '{\"name_ar\":\"معمل : 2\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-05 08:07:52'),
(47, 35, 7, 'add_location', '{\"name_ar\":\"معمل : 3\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-05 08:08:05'),
(48, 35, 7, 'add_location', '{\"name_ar\":\"معمل : 4\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-05 08:08:17'),
(49, 35, 7, 'add_location', '{\"name_ar\":\"معمل : 5\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-05 08:08:26'),
(50, 35, 7, 'add_location', '{\"name_ar\":\"معمل : 6\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-05 08:08:43'),
(51, 35, 7, 'add_location', '{\"name_ar\":\"معمل : 7\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-05 08:09:01'),
(52, 35, 7, 'add_location', '{\"name_ar\":\"معمل : 8\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-05 08:09:13'),
(53, 35, 7, 'add_location', '{\"name_ar\":\"معمل : 9\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-05 08:09:27'),
(54, 35, 7, 'update_location', '{\"id\":35,\"name_ar\":\"مبنى : 8\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14}', '2026-01-05 08:10:26'),
(55, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-05 10:45:06'),
(56, 35, 7, 'add_location', '{\"name_ar\":\"مستودع\",\"name_en\":\"\",\"type\":\"Other\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-07 05:16:09'),
(57, 14, 7, 'update_permissions', 'Updated location permissions', '2026-01-07 06:04:01'),
(58, 35, 7, 'add_location', '{\"name_ar\":\"sosa\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}', '2026-01-07 17:46:15'),
(59, 54, 7, 'update_permissions', 'Updated location permissions', '2026-01-07 17:46:57'),
(60, 54, 7, 'delete_location', 'Deleted', '2026-01-07 17:52:23'),
(61, 14, 7, 'add_location', '{\"name_ar\":\"مبنى 2\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}', '2026-01-11 06:18:48'),
(62, 14, 7, 'add_location', '{\"name_ar\":\"مبنى : 4\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}', '2026-01-11 06:19:18'),
(63, 55, 7, 'update_location', '{\"id\":55,\"name_ar\":\"مبنى : 2\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14}', '2026-01-11 06:19:33'),
(64, 14, 7, 'add_location', '{\"name_ar\":\"مبنى : 7\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}', '2026-01-11 06:19:54'),
(65, 14, 7, 'add_location', '{\"name_ar\":\"مبنى : 6\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}', '2026-01-11 06:20:25'),
(66, 14, 7, 'add_location', '{\"name_ar\":\"مبنى : 10\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}', '2026-01-11 06:20:40'),
(67, 14, 7, 'add_location', '{\"name_ar\":\"مبنى : 19\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}', '2026-01-11 06:20:56'),
(68, 14, 7, 'add_location', '{\"name_ar\":\"مبنى : 20\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}', '2026-01-11 06:21:54'),
(69, 14, 7, 'add_location', '{\"name_ar\":\"مبنى أ2-11\",\"name_en\":\"ِA2-11\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}', '2026-01-11 06:22:57'),
(70, 14, 7, 'add_location', '{\"name_ar\":\"G\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}', '2026-01-11 06:23:12'),
(71, 60, 7, 'add_location', '{\"name_ar\":\"عسفان\",\"name_en\":\"\",\"type\":\"College\",\"parent_id\":60,\"name_err\":\"\"}', '2026-01-12 18:59:29'),
(72, 0, 7, 'add_location', '{\"name_ar\":\"الرحاب\",\"name_en\":\"\",\"type\":\"College\",\"parent_id\":null,\"name_err\":\"\"}', '2026-12-10 13:35:12'),
(73, 65, 7, 'delete_location', 'Deleted', '2026-12-10 14:01:59'),
(74, 62, 7, 'delete_location', 'Deleted', '2026-12-10 14:02:05'),
(75, 53, 7, 'delete_location', 'Deleted', '2026-12-10 14:02:11'),
(76, 57, 7, 'delete_location', 'Deleted', '2026-12-10 14:02:37'),
(77, 58, 7, 'delete_location', 'Deleted', '2026-12-10 14:02:48'),
(78, 56, 7, 'delete_location', 'Deleted', '2026-12-10 14:02:52'),
(79, 61, 7, 'delete_location', 'Deleted', '2026-12-10 14:02:57'),
(80, 55, 7, 'delete_location', 'Deleted', '2026-12-10 14:03:01'),
(81, 59, 7, 'delete_location', 'Deleted', '2026-12-10 14:03:09'),
(82, 63, 7, 'delete_location', 'Deleted', '2026-12-10 14:03:13'),
(83, 64, 7, 'delete_location', 'Deleted', '2026-12-10 14:08:03'),
(84, 46, 7, 'delete_location', 'Deleted', '2026-12-10 14:08:13'),
(85, 60, 7, 'delete_location', 'Deleted', '2026-12-10 14:08:52'),
(86, 36, 7, 'delete_location', 'Deleted', '2026-12-10 14:08:57'),
(87, 45, 7, 'delete_location', 'Deleted', '2026-12-10 14:09:06'),
(88, 52, 7, 'delete_location', 'Deleted', '2026-12-10 14:09:12'),
(89, 51, 7, 'delete_location', 'Deleted', '2026-12-10 14:09:17'),
(90, 50, 7, 'delete_location', 'Deleted', '2026-12-10 14:09:22'),
(91, 49, 7, 'delete_location', 'Deleted', '2026-12-10 14:10:42'),
(92, 48, 7, 'delete_location', 'Deleted', '2026-12-10 14:10:55'),
(93, 47, 7, 'delete_location', 'Deleted', '2026-12-10 14:10:58'),
(94, 35, 7, 'delete_location', 'Deleted', '2026-12-10 14:11:00'),
(95, 14, 7, 'delete_location', 'Deleted', '2026-12-10 14:11:02'),
(96, 0, 7, 'add_location', '{\"name_ar\":\"مبنى 8\",\"name_en\":\"BULDING 8\",\"type\":\"College\",\"parent_id\":null,\"name_err\":\"\"}', '2026-12-10 14:44:05');

-- --------------------------------------------------------

--
-- Table structure for table `locations_permissions`
--

CREATE TABLE `locations_permissions` (
  `id` int(11) NOT NULL,
  `location_id` int(11) NOT NULL,
  `role` varchar(50) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `can_manage` tinyint(1) NOT NULL DEFAULT 0,
  `can_add_children` tinyint(1) NOT NULL DEFAULT 0,
  `can_edit` tinyint(1) NOT NULL DEFAULT 0,
  `can_delete` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `locations_permissions`
--

INSERT INTO `locations_permissions` (`id`, `location_id`, `role`, `user_id`, `can_manage`, `can_add_children`, `can_edit`, `can_delete`, `created_at`) VALUES
(1, 34, 'admin', NULL, 1, 0, 0, 0, '2026-01-02 19:25:50'),
(2, 34, 'manager', NULL, 1, 1, 1, 1, '2026-01-02 19:25:50'),
(3, 34, 'user', NULL, 0, 1, 0, 0, '2026-01-02 19:25:50'),
(4, 34, NULL, 9, 1, 1, 1, 1, '2026-01-02 19:25:50'),
(14, 29, 'manager', NULL, 0, 0, 0, 0, '2026-01-03 10:59:12'),
(15, 29, 'user', NULL, 0, 0, 0, 0, '2026-01-03 10:59:12'),
(16, 29, NULL, 8, 1, 1, 1, 1, '2026-01-03 10:59:12'),
(17, 14, 'manager', NULL, 1, 1, 0, 1, '2026-01-03 10:59:53'),
(18, 14, 'user', NULL, 1, 1, 1, 1, '2026-01-03 10:59:53'),
(47, 14, NULL, 7, 1, 0, 0, 0, '2026-01-05 10:45:06'),
(50, 14, NULL, 8, 1, 1, 1, 1, '2026-01-07 06:04:01'),
(51, 54, 'manager', NULL, 0, 0, 0, 0, '2026-01-07 17:46:57'),
(52, 54, 'user', NULL, 0, 0, 0, 0, '2026-01-07 17:46:57'),
(53, 54, NULL, 7, 1, 1, 1, 1, '2026-01-07 17:46:57');

-- --------------------------------------------------------

--
-- Table structure for table `notification_reads`
--

CREATE TABLE `notification_reads` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(11) NOT NULL,
  `alert_key` varchar(120) NOT NULL,
  `read_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notification_reads`
--

INSERT INTO `notification_reads` (`id`, `user_id`, `alert_key`, `read_at`) VALUES
(1, 7, 'asset_w_95:danger', '2026-12-13 18:53:42');

-- --------------------------------------------------------

--
-- Table structure for table `permissions`
--

CREATE TABLE `permissions` (
  `id` int(11) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `perm_key` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `module` varchar(60) DEFAULT NULL,
  `action_key` varchar(60) DEFAULT NULL,
  `label_ar` varchar(120) DEFAULT NULL,
  `is_dangerous` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `permissions`
--

INSERT INTO `permissions` (`id`, `description`, `perm_key`, `module`, `action_key`, `label_ar`, `is_dangerous`) VALUES
(1, 'عرض لوحة التحكم', 'dashboard.view', NULL, NULL, NULL, 0),
(2, 'عرض الأصول', 'assets.view', NULL, NULL, NULL, 0),
(3, 'إضافة أصل', 'assets.add', NULL, NULL, NULL, 0),
(4, 'تعديل أصل', 'assets.edit', NULL, NULL, NULL, 0),
(5, 'حذف أصل', 'assets.delete', NULL, NULL, NULL, 0),
(6, 'تعيين عهدة لمستخدم', 'assets.assign', NULL, NULL, NULL, 0),
(7, 'عرض قطع الغيار', 'spare_parts.view', NULL, NULL, NULL, 0),
(8, 'إضافة/تعديل/حذف قطع الغيار', 'spare_parts.manage', NULL, NULL, NULL, 0),
(9, 'إدارة المواقع (فرع/مبنى/معمل)', 'locations.manage', NULL, NULL, NULL, 0),
(10, 'إدارة المستخدمين', 'users.manage', NULL, NULL, NULL, 0),
(11, 'عرض التذاكر', 'tickets.view', NULL, NULL, NULL, 0),
(12, 'فتح تذكرة', 'tickets.add', NULL, NULL, NULL, 0),
(13, 'تعيين تذكرة لموظف', 'tickets.assign', NULL, NULL, NULL, 0),
(14, 'تصعيد تذكرة لقسم', 'tickets.escalate', NULL, NULL, NULL, 0),
(15, 'طباعة/تصدير تقارير', 'reports.print', NULL, NULL, NULL, 0);

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` int(11) NOT NULL,
  `slug` varchar(60) NOT NULL,
  `name_ar` varchar(120) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `scope_mode` varchar(20) NOT NULL DEFAULT 'all',
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id`, `slug`, `name_ar`, `description`, `scope_mode`, `is_system`, `created_at`) VALUES
(1, 'superadmin', 'مشرف عام', 'صلاحيات كاملة على كافة وحدات وإعدادات النظام', 'all', 1, '2026-12-12 19:19:21'),
(2, 'manager', 'مدير تقنية', 'إدارة العمليات اليومية والأصول والتراخيص والتقارير', 'all', 1, '2026-12-12 19:19:21'),
(3, 'technician', 'فني دعم', 'معالجة التذاكر وصيانة الأصول المحددة له', 'own', 1, '2026-12-12 19:19:21'),
(4, 'storekeeper', 'أمين مخزن', 'إدارة قطع الغيار وحركات الصرف والتوريد', 'all', 1, '2026-12-12 19:19:21'),
(5, 'stock_auditor', 'مسؤول جرد', 'فتح جلسات الجرد بالمسح واعتمادها دون صلاحية الحذف', 'all', 1, '2026-12-12 19:19:21'),
(6, 'auditor', 'مدقق', 'اطلاع فقط على كافة البيانات والتقارير وسجل التدقيق', 'all', 1, '2026-12-12 19:19:21'),
(7, 'user', 'موظف مستفيد', 'عرض عهدته الشخصية ورفع ومتابعة تذاكره فقط', 'own', 1, '2026-12-12 19:19:21');

-- --------------------------------------------------------

--
-- Table structure for table `role_locations`
--

CREATE TABLE `role_locations` (
  `id` int(10) UNSIGNED NOT NULL,
  `role_slug` varchar(64) NOT NULL,
  `location_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `role_location_scopes`
--

CREATE TABLE `role_location_scopes` (
  `id` int(11) NOT NULL,
  `role_slug` varchar(60) NOT NULL,
  `location_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `role_permissions`
--

CREATE TABLE `role_permissions` (
  `id` int(10) UNSIGNED NOT NULL,
  `allowed` tinyint(1) NOT NULL DEFAULT 1,
  `role_slug` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `perm_key` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `role_permissions`
--

INSERT INTO `role_permissions` (`id`, `allowed`, `role_slug`, `perm_key`) VALUES
(99, 1, 'superadmin', 'assets.view'),
(100, 1, 'superadmin', 'assets.create'),
(101, 1, 'superadmin', 'assets.edit'),
(102, 1, 'superadmin', 'assets.delete'),
(103, 1, 'superadmin', 'assets.assign'),
(104, 1, 'superadmin', 'tickets.view'),
(105, 1, 'superadmin', 'tickets.create'),
(106, 1, 'superadmin', 'tickets.edit'),
(107, 1, 'superadmin', 'tickets.delete'),
(108, 1, 'superadmin', 'tickets.assign'),
(109, 1, 'superadmin', 'spare_parts.view'),
(110, 1, 'superadmin', 'spare_parts.create'),
(111, 1, 'superadmin', 'spare_parts.edit'),
(112, 1, 'superadmin', 'spare_parts.delete'),
(113, 1, 'superadmin', 'spare_parts.adjust'),
(114, 1, 'superadmin', 'licenses.view'),
(115, 1, 'superadmin', 'licenses.create'),
(116, 1, 'superadmin', 'licenses.edit'),
(117, 1, 'superadmin', 'licenses.delete'),
(118, 1, 'superadmin', 'licenses.assign'),
(119, 1, 'superadmin', 'stocktake.view'),
(120, 1, 'superadmin', 'stocktake.create'),
(121, 1, 'superadmin', 'stocktake.edit'),
(122, 1, 'superadmin', 'stocktake.delete'),
(123, 1, 'superadmin', 'stocktake.complete'),
(124, 1, 'superadmin', 'import.view'),
(125, 1, 'superadmin', 'import.create'),
(126, 1, 'superadmin', 'import.commit'),
(127, 1, 'superadmin', 'reports.view'),
(128, 1, 'superadmin', 'reports.export'),
(129, 1, 'superadmin', 'locations.view'),
(130, 1, 'superadmin', 'locations.create'),
(131, 1, 'superadmin', 'locations.edit'),
(132, 1, 'superadmin', 'locations.delete'),
(133, 1, 'superadmin', 'users.view'),
(134, 1, 'superadmin', 'users.create'),
(135, 1, 'superadmin', 'users.edit'),
(136, 1, 'superadmin', 'users.delete'),
(137, 1, 'superadmin', 'settings.view'),
(138, 1, 'superadmin', 'settings.edit'),
(139, 1, 'superadmin', 'settings.roles'),
(180, 1, 'technician', 'assets.view'),
(181, 1, 'technician', 'assets.create'),
(182, 1, 'technician', 'assets.edit'),
(183, 1, 'technician', 'assets.assign'),
(184, 1, 'technician', 'tickets.view'),
(185, 1, 'technician', 'tickets.create'),
(186, 1, 'technician', 'tickets.edit'),
(187, 1, 'technician', 'tickets.assign'),
(188, 1, 'technician', 'spare_parts.view'),
(189, 1, 'technician', 'spare_parts.adjust'),
(190, 1, 'technician', 'licenses.view'),
(191, 1, 'technician', 'licenses.assign'),
(192, 1, 'technician', 'stocktake.view'),
(193, 1, 'technician', 'stocktake.edit'),
(194, 1, 'technician', 'locations.view'),
(195, 1, 'storekeeper', 'assets.view'),
(196, 1, 'storekeeper', 'assets.create'),
(197, 1, 'storekeeper', 'assets.edit'),
(198, 1, 'storekeeper', 'spare_parts.view'),
(199, 1, 'storekeeper', 'spare_parts.create'),
(200, 1, 'storekeeper', 'spare_parts.edit'),
(201, 1, 'storekeeper', 'spare_parts.adjust'),
(202, 1, 'storekeeper', 'stocktake.view'),
(203, 1, 'storekeeper', 'stocktake.create'),
(204, 1, 'storekeeper', 'stocktake.edit'),
(205, 1, 'storekeeper', 'locations.view'),
(206, 1, 'stock_auditor', 'assets.view'),
(207, 1, 'stock_auditor', 'spare_parts.view'),
(208, 1, 'stock_auditor', 'stocktake.view'),
(209, 1, 'stock_auditor', 'stocktake.create'),
(210, 1, 'stock_auditor', 'stocktake.edit'),
(211, 1, 'stock_auditor', 'stocktake.complete'),
(212, 1, 'stock_auditor', 'reports.view'),
(213, 1, 'stock_auditor', 'reports.export'),
(214, 1, 'stock_auditor', 'locations.view'),
(215, 1, 'auditor', 'assets.view'),
(216, 1, 'auditor', 'tickets.view'),
(217, 1, 'auditor', 'spare_parts.view'),
(218, 1, 'auditor', 'licenses.view'),
(219, 1, 'auditor', 'stocktake.view'),
(220, 1, 'auditor', 'reports.view'),
(221, 1, 'auditor', 'reports.export'),
(222, 1, 'auditor', 'locations.view'),
(223, 1, 'auditor', 'users.view'),
(224, 1, 'user', 'assets.view'),
(225, 1, 'user', 'tickets.view'),
(226, 1, 'user', 'tickets.create'),
(239, 1, 'manager', 'assets.view'),
(240, 1, 'manager', 'tickets.view'),
(241, 1, 'manager', 'spare_parts.view'),
(242, 1, 'manager', 'licenses.view'),
(243, 1, 'manager', 'stocktake.view'),
(244, 1, 'manager', 'import.view'),
(245, 1, 'manager', 'reports.view'),
(246, 1, 'manager', 'locations.view'),
(247, 1, 'manager', 'users.view'),
(248, 1, 'manager', 'settings.view');

-- --------------------------------------------------------

--
-- Table structure for table `software_licenses`
--

CREATE TABLE `software_licenses` (
  `id` int(11) NOT NULL,
  `name` varchar(190) NOT NULL,
  `vendor` varchar(120) DEFAULT NULL,
  `license_key` varchar(255) DEFAULT NULL,
  `total_seats` int(11) NOT NULL DEFAULT 1,
  `purchase_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `spare_movements`
--

CREATE TABLE `spare_movements` (
  `id` int(11) NOT NULL,
  `spare_part_id` int(11) NOT NULL,
  `location_id` int(11) DEFAULT NULL,
  `delta` int(11) NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `created_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

--
-- Dumping data for table `spare_movements`
--

INSERT INTO `spare_movements` (`id`, `spare_part_id`, `location_id`, `delta`, `note`, `created_at`, `created_by`) VALUES
(44, 12, NULL, 1, '', '2026-12-10 17:14:23', 7),
(45, 12, NULL, 1, '', '2026-12-10 17:29:42', 7),
(46, 12, NULL, -9, 'تعديل الكمية من صفحة التعديل', '2026-12-10 17:37:06', 7),
(47, 12, NULL, 8, 'تعديل الكمية من صفحة التعديل', '2026-12-10 17:37:25', 7),
(48, 12, NULL, -10, 'تعديل الكمية من صفحة التعديل', '2026-12-10 17:41:35', 7),
(49, 12, NULL, 10, 'صرف لمعمل 8', '2026-12-10 17:59:45', 7),
(50, 12, NULL, 10, '', '2026-12-13 18:59:15', 7),
(51, 12, NULL, 10, '', '2026-12-13 19:02:25', 12),
(52, 13, NULL, 10, '', '2026-12-13 19:20:53', 7);

-- --------------------------------------------------------

--
-- Table structure for table `spare_parts`
--

CREATE TABLE `spare_parts` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `part_number` varchar(50) DEFAULT NULL,
  `quantity` int(11) DEFAULT 0,
  `min_quantity` int(11) DEFAULT 5,
  `location_id` int(11) DEFAULT NULL,
  `location` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `spare_parts`
--

INSERT INTO `spare_parts` (`id`, `name`, `part_number`, `quantity`, `min_quantity`, `location_id`, `location`, `description`, `created_at`) VALUES
(12, 'RAM 8 GB', '', 40, 5, NULL, NULL, 'للمستودع الجديد', '2026-12-10 17:14:18'),
(13, 'cpu', '', 40, 5, NULL, NULL, '', '2026-12-13 19:05:15'),
(14, 'GPU', '', 40, 5, 66, NULL, '', '2026-12-13 20:29:38');

-- --------------------------------------------------------

--
-- Table structure for table `spare_part_moves`
--

CREATE TABLE `spare_part_moves` (
  `id` int(11) NOT NULL,
  `spare_part_id` int(11) NOT NULL,
  `move_type` enum('IN','OUT','TRANSFER','ADJUST','COUNT') NOT NULL,
  `qty` int(11) NOT NULL,
  `from_location_id` int(11) DEFAULT NULL,
  `to_location_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `reference` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `spare_part_stocks`
--

CREATE TABLE `spare_part_stocks` (
  `id` int(11) NOT NULL,
  `spare_part_id` int(11) NOT NULL,
  `location_id` int(11) NOT NULL,
  `qty` int(11) NOT NULL DEFAULT 0,
  `min_qty` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stocktake_items`
--

CREATE TABLE `stocktake_items` (
  `id` int(11) NOT NULL,
  `session_id` int(11) NOT NULL,
  `asset_id` int(11) NOT NULL,
  `asset_tag` varchar(100) DEFAULT NULL,
  `is_misplaced` tinyint(1) NOT NULL DEFAULT 0,
  `scanned_by` int(11) DEFAULT NULL,
  `scanned_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stocktake_sessions`
--

CREATE TABLE `stocktake_sessions` (
  `id` int(11) NOT NULL,
  `title` varchar(190) NOT NULL,
  `location_id` int(11) DEFAULT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'active',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `stocktake_sessions`
--

INSERT INTO `stocktake_sessions` (`id`, `title`, `location_id`, `status`, `created_by`, `created_at`, `completed_at`) VALUES
(1, 'جرد ميداني — 2026-12-11', NULL, 'active', 7, '2026-12-11 14:29:12', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `system_actions`
--

CREATE TABLE `system_actions` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `user_name` varchar(150) NOT NULL DEFAULT 'النظام',
  `module` varchar(50) NOT NULL DEFAULT 'general',
  `action_type` varchar(50) NOT NULL DEFAULT 'update',
  `item_id` int(10) UNSIGNED DEFAULT NULL,
  `item_name` varchar(200) NOT NULL DEFAULT '-',
  `location_id` int(10) UNSIGNED DEFAULT NULL,
  `location_name` varchar(150) DEFAULT NULL,
  `qty_before` int(11) DEFAULT NULL,
  `qty_change` int(11) DEFAULT NULL,
  `qty_after` int(11) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `before_data` longtext DEFAULT NULL,
  `after_data` longtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `qty_delta` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `system_actions`
--

INSERT INTO `system_actions` (`id`, `user_id`, `user_name`, `module`, `action_type`, `item_id`, `item_name`, `location_id`, `location_name`, `qty_before`, `qty_change`, `qty_after`, `note`, `before_data`, `after_data`, `created_at`, `qty_delta`) VALUES
(1, 7, 'عبد العزيز فلاته', 'spare_parts', 'restock', 12, 'RAM 16 GB', NULL, NULL, 20, 1, 21, 'توريد كمية للمخزون', NULL, NULL, '2026-12-10 14:29:42', NULL),
(2, 7, 'عبد العزيز فلاته', 'spare_parts', 'update', 12, 'RAM 16 GB', NULL, NULL, NULL, NULL, NULL, 'تعديل بيانات القطعة', NULL, NULL, '2026-12-10 14:29:51', NULL),
(3, 7, 'عبد العزيز فلاته', 'spare_parts', 'dispense', 12, 'RAM 16 GB', NULL, NULL, 21, -9, 12, 'تعديل كمية القطعة من صفحة التعديل', NULL, NULL, '2026-12-10 14:37:06', NULL),
(4, 7, 'عبد العزيز فلاته', 'spare_parts', 'restock', 12, 'RAM 16 GB', NULL, NULL, 12, 8, 20, 'تعديل كمية القطعة من صفحة التعديل', NULL, NULL, '2026-12-10 14:37:25', NULL),
(5, 7, 'عبد العزيز فلاته', 'spare_parts', 'dispense', 12, 'RAM 8 GB', NULL, NULL, 20, -10, 10, 'تعديل كمية القطعة من صفحة التعديل', NULL, NULL, '2026-12-10 14:41:35', NULL),
(6, 7, 'عبد العزيز فلاته', 'spare_parts', 'restock', 12, 'RAM 8 GB', NULL, NULL, 10, 10, 20, 'صرف لمعمل 8', NULL, NULL, '2026-12-10 14:59:45', NULL),
(7, 7, 'عبد العزيز فلاته', 'assets', 'create', 94, 'Desktop [AST-000094]', 66, 'مبنى 8', NULL, NULL, NULL, 'إضافة جهاز | Tag=AST-000094 | Type=Desktop | LocationID=66', NULL, NULL, '2026-12-10 15:07:44', NULL),
(8, 7, 'عبد العزيز فلاته', 'assets', 'create', 1, 'ترخيص: WINDOWS', NULL, NULL, NULL, NULL, NULL, 'إضافة ترخيص برنامج بعدد (20) مقعد', NULL, NULL, '2026-12-11 15:28:02', NULL),
(9, 7, 'عبد العزيز فلاته', 'assets', 'delete', 1, 'ترخيص: WINDOWS', NULL, NULL, NULL, NULL, NULL, 'حذف ترخيص البرنامج وجميع ارتباطاته', NULL, NULL, '2026-12-11 15:28:38', NULL),
(10, 7, 'عبد العزيز فلاته', 'roles', 'update', 2, 'صلاحيات دور: مدير تقنية', NULL, NULL, NULL, NULL, NULL, 'تحديث مصفوفة الصلاحيات (+2 مضافة / -0 مسحوبة)', '{\"_rollback_type\":\"matrix\",\"_role_slug\":\"manager\",\"_perms\":[\"spare_parts.adjust\",\"spare_parts.create\",\"spare_parts.delete\",\"spare_parts.edit\",\"spare_parts.view\"],\"عدد الصلاحيات\":\"5 صلاحية\",\"المسحوبة\":\"لا يوجد\"}', '{\"عدد الصلاحيات\":\"7 صلاحية\",\"المضافة\":\"assets.edit, assets.delete\"}', '2026-12-13 16:08:16', NULL),
(11, 7, 'عبد العزيز فلاته', 'roles', 'update', 2, 'صلاحيات دور: مدير تقنية', NULL, NULL, NULL, NULL, NULL, 'تحديث مصفوفة الصلاحيات (+9 مضافة / -6 مسحوبة)', '{\"_rollback_type\":\"matrix\",\"_role_slug\":\"manager\",\"_perms\":[\"assets.delete\",\"assets.edit\",\"spare_parts.adjust\",\"spare_parts.create\",\"spare_parts.delete\",\"spare_parts.edit\",\"spare_parts.view\"],\"عدد الصلاحيات\":\"7 صلاحية\",\"المسحوبة\":\"assets.delete, assets.edit, spare_parts.adjust, spare_parts.create, spare_parts.delete, spare_parts.edit\"}', '{\"عدد الصلاحيات\":\"10 صلاحية\",\"المضافة\":\"assets.view, tickets.view, licenses.view, stocktake.view, import.view, reports.view, locations.view, users.view, settings.view\"}', '2026-12-13 16:09:20', NULL),
(12, 7, 'عبد العزيز فلاته', 'spare_parts', 'restock', 13, 'cpu', NULL, NULL, 30, NULL, 40, 'توريد كمية للمخزون', NULL, NULL, '2026-12-13 16:20:53', NULL),
(13, 7, 'عبد العزيز فلاته', 'tickets', 'update', 0, 'تصدير تقرير البلاغات الرسمي (CSV)', NULL, NULL, NULL, NULL, NULL, 'تصدير ملف CSV يحتوي على (3) سجل', NULL, NULL, '2026-12-13 17:26:32', NULL),
(14, 7, 'عبد العزيز فلاته', 'tickets', 'update', 0, 'تصدير تقرير البلاغات الرسمي (CSV)', NULL, NULL, NULL, NULL, NULL, 'تصدير ملف CSV يحتوي على (3) سجل', NULL, NULL, '2026-12-13 17:28:49', NULL),
(15, 7, 'عبد العزيز فلاته', 'spare_parts', 'update', 0, 'تصدير قطع الغيار (CSV)', NULL, NULL, NULL, NULL, NULL, 'تصدير ملف CSV يحتوي على (2) قطعة', NULL, NULL, '2026-12-13 17:29:01', NULL),
(16, 7, 'عبد العزيز فلاته', 'spare_parts', 'create', NULL, 'GPU', 66, 'مبنى 8', 0, NULL, 40, 'إضافة قطعة غيار جديدة للمخزون', NULL, NULL, '2026-12-13 17:29:38', NULL),
(17, 7, 'عبد العزيز فلاته', 'spare_parts', 'update', 0, 'تصدير قطع الغيار (CSV)', NULL, NULL, NULL, NULL, NULL, 'تصدير ملف CSV يحتوي على (3) قطعة', NULL, NULL, '2026-12-13 17:29:40', NULL),
(18, 7, 'عبد العزيز فلاته', 'spare_parts', 'update', 0, 'تصدير قطع الغيار (CSV)', 66, NULL, NULL, NULL, NULL, 'تصدير ملف CSV يحتوي على (1) قطعة', NULL, NULL, '2026-12-13 17:29:45', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE `system_settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `system_settings`
--

INSERT INTO `system_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES
('notifications_enabled', '1', '2026-12-11 13:28:44'),
('notify_email_enabled', '0', '2026-12-11 13:28:44'),
('notify_email_last_sent', '', '2026-12-11 13:28:44'),
('notify_email_to', 'Azvibmix@gmail.com', '2026-12-12 18:53:41'),
('notify_low_stock', '1', '2026-12-11 13:28:44'),
('notify_sla', '0', '2026-12-12 18:53:41'),
('notify_warranty', '1', '2026-12-11 13:28:44'),
('rbac_schema_version', '2', '2026-12-13 15:58:37'),
('sla_hours', '24', '2026-12-11 13:28:44'),
('warranty_days', '30', '2026-12-11 13:28:44');

-- --------------------------------------------------------

--
-- Table structure for table `tickets`
--

CREATE TABLE `tickets` (
  `id` int(11) NOT NULL,
  `ticket_no` varchar(20) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `asset_id` int(11) DEFAULT NULL,
  `location_id` int(10) UNSIGNED DEFAULT NULL,
  `subject` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `status` varchar(50) DEFAULT 'Open',
  `priority` varchar(50) DEFAULT 'Medium',
  `category_id` int(10) UNSIGNED DEFAULT NULL,
  `contact_info` varchar(255) DEFAULT NULL,
  `assigned_to` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `closed_at` datetime DEFAULT NULL,
  `team` varchar(50) NOT NULL DEFAULT 'field_it',
  `requested_for_user_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tickets`
--

INSERT INTO `tickets` (`id`, `ticket_no`, `created_by`, `asset_id`, `location_id`, `subject`, `description`, `status`, `priority`, `category_id`, `contact_info`, `assigned_to`, `created_at`, `updated_at`, `closed_at`, `team`, `requested_for_user_id`) VALUES
(6, 'TCK-000006', 7, NULL, NULL, 'مبنى الحاسبات', 'مبنى الحاسبات', 'In Progress', 'Medium', NULL, '0580203498', 7, '2026-01-09 16:35:29', '2026-01-09 16:36:22', NULL, 'electricity', 7),
(7, 'TCK-000007', 7, NULL, NULL, 'مبنى الحاسبات', 'مبنى الحاسبات', 'Resolved', 'Medium', NULL, '0580203498', 7, '2026-01-09 16:38:28', '2026-12-13 17:42:43', '2026-12-13 17:42:43', 'field_it', 7),
(8, 'TCK-000008', 7, NULL, NULL, 'مبنى الحاسبات', 'مبنى الحاسبات', 'Resolved', 'Medium', NULL, '05807654', 7, '2026-01-09 16:40:13', '2026-12-06 02:14:49', '2026-12-06 02:14:49', 'network', 7);

-- --------------------------------------------------------

--
-- Table structure for table `ticket_attachments`
--

CREATE TABLE `ticket_attachments` (
  `id` int(11) NOT NULL,
  `ticket_id` int(11) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `original_name` varchar(255) DEFAULT NULL,
  `uploaded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

--
-- Dumping data for table `ticket_attachments`
--

INSERT INTO `ticket_attachments` (`id`, `ticket_id`, `file_path`, `original_name`, `uploaded_by`, `created_at`) VALUES
(1, 8, 'uploads/tickets/ticket_8/file_1767970426_0.png', 'Screenshot 2025-12-24 232106.png', 7, '2026-01-09 14:53:46');

-- --------------------------------------------------------

--
-- Table structure for table `ticket_surveys`
--

CREATE TABLE `ticket_surveys` (
  `id` int(11) NOT NULL,
  `ticket_id` int(11) NOT NULL,
  `token` varchar(64) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `recipient_email` varchar(190) DEFAULT NULL,
  `rating` tinyint(4) DEFAULT NULL,
  `comment` text DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT current_timestamp(),
  `submitted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `ticket_surveys`
--

INSERT INTO `ticket_surveys` (`id`, `ticket_id`, `token`, `user_id`, `recipient_email`, `rating`, `comment`, `sent_at`, `submitted_at`) VALUES
(1, 7, 'c797d38dbaf63c4b2d6c27ebcc1c83123217b40ab59979de', 7, 's@s.com', NULL, NULL, '2026-12-13 14:42:31', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `ticket_updates`
--

CREATE TABLE `ticket_updates` (
  `id` int(11) NOT NULL,
  `ticket_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `action` varchar(30) NOT NULL DEFAULT 'comment',
  `comment` text DEFAULT NULL,
  `old_status` varchar(30) DEFAULT NULL,
  `new_status` varchar(30) DEFAULT NULL,
  `old_assignee_id` int(11) DEFAULT NULL,
  `new_assignee_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

--
-- Dumping data for table `ticket_updates`
--

INSERT INTO `ticket_updates` (`id`, `ticket_id`, `user_id`, `action`, `comment`, `old_status`, `new_status`, `old_assignee_id`, `new_assignee_id`, `created_at`) VALUES
(1, 8, 7, 'status_change', NULL, 'Closed', 'Resolved', 8, 8, '2026-01-09 17:44:28'),
(2, 8, 7, 'comment', 'تم تصعيد التذكرة إلى: network', NULL, 'Escalated', NULL, NULL, '2026-01-09 17:44:39'),
(3, 7, 7, 'comment', 'تم تصعيد التذكرة إلى: field_it', NULL, 'Escalated', NULL, NULL, '2026-12-06 02:14:11'),
(4, 8, 7, 'assign_change', NULL, 'Resolved', 'Resolved', 8, 7, '2026-12-06 02:14:49'),
(5, 7, 7, 'status_change', NULL, 'In Progress', 'Resolved', 7, 7, '2026-12-13 17:42:31'),
(6, 7, 7, 'update', NULL, 'Resolved', 'Resolved', 7, 7, '2026-12-13 17:42:43');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(60) NOT NULL DEFAULT 'user',
  `created_at` datetime DEFAULT current_timestamp(),
  `job_title` varchar(100) DEFAULT NULL,
  `department` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `avatar` varchar(255) DEFAULT 'default_avatar.png',
  `lang` varchar(5) DEFAULT 'ar',
  `dark_mode` tinyint(1) DEFAULT 0,
  `name` varchar(100) DEFAULT 'User',
  `manager_id` int(11) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `email`, `password`, `role`, `created_at`, `job_title`, `department`, `phone`, `avatar`, `lang`, `dark_mode`, `name`, `manager_id`, `is_active`) VALUES
(7, 'ABDULLAZIZ_FALLATAH', 's@s.com', '$2y$10$BrR1FzJMvMV.8N6.ag9SeeT8tTjiFWu4WY0WxOcK.icuEbI8nAIC.', 'super_admin', '2025-12-27 18:27:49', NULL, NULL, '', 'user_7_1767808240.jpg', 'ar', 1, 'عبد العزيز فلاته', NULL, 1),
(12, 'hamzh', 'h@h.com', '$2y$12$wUBy61ATKqe8BMegVBs6F.zFAs/FsqJV7LV8N.zQFWGWScesmqzie', 'manager', '2026-12-12 22:24:59', NULL, NULL, NULL, 'default_avatar.png', 'ar', 0, 'حمزة ماجد قفة', NULL, 1),
(13, 'nwaf', 'n@n.com', '$2y$12$TsH1V7vAQ.s0RX/f0MCufOT1BgjxT/VoXRhhwb4E46geXY6d3L9OG', 'technician', '2026-12-12 22:26:17', NULL, NULL, NULL, 'default_avatar.png', 'ar', 0, 'نواف فهد القرشي', NULL, 1);

-- --------------------------------------------------------

--
-- Table structure for table `user_permissions`
--

CREATE TABLE `user_permissions` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(11) NOT NULL,
  `perm_key` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `effect` varchar(10) NOT NULL DEFAULT 'allow',
  `expires_at` datetime DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `granted_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `assets`
--
ALTER TABLE `assets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `asset_tag` (`asset_tag`),
  ADD UNIQUE KEY `uq_assets_mac_address` (`mac_address`),
  ADD UNIQUE KEY `uq_assets_host_name` (`host_name`),
  ADD KEY `location_id` (`location_id`);

--
-- Indexes for table `asset_logs`
--
ALTER TABLE `asset_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `asset_id` (`asset_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `license_assignments`
--
ALTER TABLE `license_assignments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_lic_asset` (`license_id`,`asset_id`);

--
-- Indexes for table `locations`
--
ALTER TABLE `locations`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `locations_audit`
--
ALTER TABLE `locations_audit`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `locations_permissions`
--
ALTER TABLE `locations_permissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_loc_role` (`location_id`,`role`),
  ADD UNIQUE KEY `uniq_loc_user` (`location_id`,`user_id`);

--
-- Indexes for table `notification_reads`
--
ALTER TABLE `notification_reads`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_user_alert` (`user_id`,`alert_key`);

--
-- Indexes for table `permissions`
--
ALTER TABLE `permissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_permissions_perm_key` (`perm_key`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_role_slug` (`slug`);

--
-- Indexes for table `role_locations`
--
ALTER TABLE `role_locations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_role_loc` (`role_slug`,`location_id`);

--
-- Indexes for table `role_location_scopes`
--
ALTER TABLE `role_location_scopes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_role_loc` (`role_slug`,`location_id`);

--
-- Indexes for table `role_permissions`
--
ALTER TABLE `role_permissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_role_perm` (`role_slug`,`perm_key`);

--
-- Indexes for table `software_licenses`
--
ALTER TABLE `software_licenses`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `spare_movements`
--
ALTER TABLE `spare_movements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `spare_part_id` (`spare_part_id`),
  ADD KEY `location_id` (`location_id`),
  ADD KEY `created_at` (`created_at`);

--
-- Indexes for table `spare_parts`
--
ALTER TABLE `spare_parts`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `spare_part_moves`
--
ALTER TABLE `spare_part_moves`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_moves_part` (`spare_part_id`),
  ADD KEY `idx_moves_from` (`from_location_id`),
  ADD KEY `idx_moves_to` (`to_location_id`),
  ADD KEY `idx_moves_user` (`user_id`),
  ADD KEY `idx_moves_type` (`move_type`);

--
-- Indexes for table `spare_part_stocks`
--
ALTER TABLE `spare_part_stocks`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_stock_part_location` (`spare_part_id`,`location_id`),
  ADD KEY `idx_stock_location` (`location_id`),
  ADD KEY `idx_stock_part` (`spare_part_id`);

--
-- Indexes for table `stocktake_items`
--
ALTER TABLE `stocktake_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_session_asset` (`session_id`,`asset_id`);

--
-- Indexes for table `stocktake_sessions`
--
ALTER TABLE `stocktake_sessions`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `system_actions`
--
ALTER TABLE `system_actions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `module` (`module`),
  ADD KEY `location_id` (`location_id`),
  ADD KEY `created_at` (`created_at`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `tickets`
--
ALTER TABLE `tickets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_ticket_no` (`ticket_no`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `asset_id` (`asset_id`),
  ADD KEY `assigned_to` (`assigned_to`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_priority` (`priority`),
  ADD KEY `idx_created_by` (`created_by`),
  ADD KEY `idx_assigned_to` (`assigned_to`),
  ADD KEY `idx_created_at` (`created_at`),
  ADD KEY `idx_updated_at` (`updated_at`);

--
-- Indexes for table `ticket_attachments`
--
ALTER TABLE `ticket_attachments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ticket_id` (`ticket_id`),
  ADD KEY `uploaded_by` (`uploaded_by`);

--
-- Indexes for table `ticket_surveys`
--
ALTER TABLE `ticket_surveys`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_ticket_survey` (`ticket_id`),
  ADD UNIQUE KEY `uniq_survey_token` (`token`);

--
-- Indexes for table `ticket_updates`
--
ALTER TABLE `ticket_updates`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ticket_id` (`ticket_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `fk_user_manager` (`manager_id`);

--
-- Indexes for table `user_permissions`
--
ALTER TABLE `user_permissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_user_perm` (`user_id`,`perm_key`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `assets`
--
ALTER TABLE `assets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=96;

--
-- AUTO_INCREMENT for table `asset_logs`
--
ALTER TABLE `asset_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=51;

--
-- AUTO_INCREMENT for table `license_assignments`
--
ALTER TABLE `license_assignments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `locations`
--
ALTER TABLE `locations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=67;

--
-- AUTO_INCREMENT for table `locations_audit`
--
ALTER TABLE `locations_audit`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=97;

--
-- AUTO_INCREMENT for table `locations_permissions`
--
ALTER TABLE `locations_permissions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=54;

--
-- AUTO_INCREMENT for table `notification_reads`
--
ALTER TABLE `notification_reads`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `permissions`
--
ALTER TABLE `permissions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=57;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `role_locations`
--
ALTER TABLE `role_locations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `role_location_scopes`
--
ALTER TABLE `role_location_scopes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `role_permissions`
--
ALTER TABLE `role_permissions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=249;

--
-- AUTO_INCREMENT for table `software_licenses`
--
ALTER TABLE `software_licenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `spare_movements`
--
ALTER TABLE `spare_movements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=53;

--
-- AUTO_INCREMENT for table `spare_parts`
--
ALTER TABLE `spare_parts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `spare_part_moves`
--
ALTER TABLE `spare_part_moves`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `spare_part_stocks`
--
ALTER TABLE `spare_part_stocks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stocktake_items`
--
ALTER TABLE `stocktake_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stocktake_sessions`
--
ALTER TABLE `stocktake_sessions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `system_actions`
--
ALTER TABLE `system_actions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `tickets`
--
ALTER TABLE `tickets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `ticket_attachments`
--
ALTER TABLE `ticket_attachments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `ticket_surveys`
--
ALTER TABLE `ticket_surveys`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `ticket_updates`
--
ALTER TABLE `ticket_updates`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `user_permissions`
--
ALTER TABLE `user_permissions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `assets`
--
ALTER TABLE `assets`
  ADD CONSTRAINT `assets_ibfk_1` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `spare_part_moves`
--
ALTER TABLE `spare_part_moves`
  ADD CONSTRAINT `fk_moves_from_location` FOREIGN KEY (`from_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_moves_part` FOREIGN KEY (`spare_part_id`) REFERENCES `spare_parts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_moves_to_location` FOREIGN KEY (`to_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_moves_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `spare_part_stocks`
--
ALTER TABLE `spare_part_stocks`
  ADD CONSTRAINT `fk_stock_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_stock_part` FOREIGN KEY (`spare_part_id`) REFERENCES `spare_parts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `tickets`
--
ALTER TABLE `tickets`
  ADD CONSTRAINT `tickets_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `tickets_ibfk_2` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `tickets_ibfk_3` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_user_manager` FOREIGN KEY (`manager_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
