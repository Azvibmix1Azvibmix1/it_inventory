-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jan 13, 2026 at 06:42 AM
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
(35, 'AST-000035', '', '24-FB-E3-46-68-08', '101-P33-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:43:57', NULL, NULL, ''),
(36, 'AST-000036', '', '24-FB-E3-48-04-98', '101-P6-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:44:42', NULL, NULL, ''),
(37, 'AST-000037', '', '24-FB-E3-48-2B-D1', '101-P7-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:45:21', NULL, NULL, ''),
(38, 'AST-000038', '', '24-FB-E3-47-FC-51', '101-P18-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:45:41', NULL, NULL, ''),
(39, 'AST-000039', '', '24-FB-E3-48-01-D2', '101-P19-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:48:37', NULL, NULL, ''),
(40, 'AST-000040', '', '24-FB-E3-48-01-61', '101-30-28-68', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:48:58', NULL, NULL, ''),
(41, 'AST-000041', '', '24-FB-E3-48-2E-1E', '101-P9-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:49:20', NULL, NULL, ''),
(42, 'AST-000042', '', '24-FB-E3-48-2B-F2', '101-P8-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:49:54', NULL, NULL, ''),
(43, 'AST-000043', '', '24-FB-E3-48-05-70', '101-p29-18-68', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:50:11', NULL, NULL, ''),
(44, 'AST-000044', '', '24-FB-E3-46-1A-5B', '101-P20-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:50:30', NULL, NULL, ''),
(45, 'AST-000045', '', '24-FB-E3-46-65-27', '101-P3-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:50:49', NULL, NULL, ''),
(46, 'AST-000046', '', '24-FB-E3-46-67-34', '101-P21-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:51:12', NULL, NULL, ''),
(47, 'AST-000047', '', '24-FB-E3-48-2F-C5', '101-P17-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:51:48', NULL, NULL, ''),
(48, 'AST-000048', '', '24-FB-E3-48-2F-7B', '101-P16-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:52:06', NULL, NULL, ''),
(49, 'AST-000049', '', '24-FB-E3-46-64-1A', '101-P4-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:53:00', NULL, NULL, ''),
(50, 'AST-000050', '', '24-FB-E3-48-2E-84', '101-P28-18-68', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:53:16', NULL, NULL, ''),
(51, 'AST-000051', '', '24-FB-E3-48-33-5B', '101-P2-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:53:38', NULL, NULL, ''),
(52, 'AST-000052', '', '24-FB-E3-47-E1-16', '101-P12-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:54:36', NULL, NULL, ''),
(53, 'AST-000053', '', '24-FB-E3-48-32-78', '101-P13-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:55:35', NULL, NULL, ''),
(54, 'AST-000054', '', '24-FB-E3-47-FC-21', '101-P24-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:55:58', NULL, NULL, ''),
(55, 'AST-000055', '', '24-FB-E3-46-46-85', '101-P25-18-P8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:56:54', NULL, NULL, ''),
(56, 'AST-000056', '', '24-FB-3-46-46-49', '101-P26-L8-P8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:57:15', NULL, NULL, ''),
(57, 'AST-000057', '', '24-F8-E3-48-04-53', '101-P5-L8-p8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:58:03', NULL, NULL, ''),
(58, 'AST-000058', '', '24-FB-E3-48-2F-D2', '101-P1-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:58:24', NULL, NULL, ''),
(60, 'AST-000060', '', '24-FB-E3-48-2F-91', '101-P14-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-12 23:59:06', NULL, NULL, ''),
(61, 'AST-000061', '', '24-FB-E3-48-01-01', '101-P15-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-13 00:00:54', NULL, NULL, ''),
(71, 'AST-000071', '', '24-FB-E3-47-FB-85', '101-P11-L8-88', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-13 00:09:13', NULL, NULL, ''),
(86, 'AST-000086', '', '24-FB-E3-48-04-26', '101-P10-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-13 00:24:51', NULL, NULL, NULL),
(87, 'AST-000087', '', '24-FB-E3-48-01-C8', '101-P22-L8-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-13 00:24:51', NULL, NULL, NULL),
(88, 'AST-000088', '', '24-FB-E3-48-2C-92', '101-P23-L8-B81', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-13 00:24:51', NULL, NULL, NULL),
(89, 'AST-000089', '', '24-FB-E3-46-47-05', '101-P8-L27-B8', 'HP', 'Z1', 'Desktop', 'Active', 51, 7, 7, '2026-01-13 00:24:51', NULL, NULL, NULL);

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
(1, 27, 7, 'assign', 'تسليم الجهاز للموظف: a | AssetID=27 | UserID=9', '2026-01-05 08:22:14'),
(2, 27, 7, 'unassign', 'إلغاء تسليم الجهاز | AssetID=27', '2026-01-05 08:22:15'),
(3, 26, 7, 'delete', 'حذف جهاز | Tag=AST-000026 | Type=Laptop | AssetID=26', '2026-01-05 08:24:19'),
(4, 28, 7, 'create', 'إضافة جهاز | Tag=AST-20260105-064607-134B | Type=Desktop | LocationID=36', '2026-01-05 08:46:07'),
(5, 28, 7, 'update', 'تاريخ الشراء: 2026-01-01 →  | انتهاء الضمان: 2026-06-10 →  | ملاحظات: جهاز عرض → ', '2026-01-05 11:11:54'),
(6, 28, 7, 'update', 'تم حفظ التعديل بدون تغييرات واضحة', '2026-01-05 11:12:01'),
(7, 29, 7, 'create', 'إضافة جهاز | Tag=AST-20260105-105802-1F87 | Type=Desktop | LocationID=36', '2026-01-05 12:58:02'),
(8, 28, 7, 'delete', 'حذف جهاز | Tag=AST-000028 | Type=Desktop | AssetID=28', '2026-01-05 12:58:59'),
(9, 30, 7, 'create', 'إضافة جهاز | Tag=AST-20260105-122054-F13D | Type=Desktop | LocationID=36', '2026-01-05 14:20:54'),
(10, 31, 7, 'create', 'إضافة جهاز | Tag=AST-20260107-183702-394C | Type=Desktop | LocationID=53', '2026-01-07 20:37:02'),
(11, 31, 7, 'delete', 'حذف جهاز | Tag=AST-000031 | Type=Desktop | AssetID=31', '2026-01-07 20:48:36'),
(12, 29, 7, 'delete', 'حذف جهاز | Tag=AST-000029 | Type=Desktop | AssetID=29', '2026-01-11 08:20:57'),
(13, 30, 7, 'update', 'تاريخ الشراء: 2026-01-05 →  | انتهاء الضمان: 2026-04-07 → ', '2026-01-11 10:55:19'),
(14, 30, 7, 'delete', 'حذف جهاز | Tag=AST-000030 | Type=Desktop | AssetID=30', '2026-01-11 11:58:41'),
(15, 32, 7, 'create', 'إضافة جهاز | Tag=AST-20260111-100927-97CA | Type=Desktop | LocationID=51', '2026-01-11 12:09:27'),
(16, 32, 7, 'delete', 'حذف جهاز | Tag=AST-000032 | Type=Desktop | AssetID=32', '2026-01-12 07:47:08'),
(17, 33, 7, 'create', 'إضافة جهاز | Tag=AST-20260112-150622-A19C | Type=Desktop | LocationID=51', '2026-01-12 17:06:22'),
(18, 34, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:17:35'),
(19, 35, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:43:57'),
(20, 36, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:44:42'),
(21, 37, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:45:21'),
(22, 38, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:45:41'),
(23, 39, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:48:37'),
(24, 40, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:48:58'),
(25, 41, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:49:20'),
(26, 42, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:49:54'),
(27, 43, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:50:11'),
(28, 44, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:50:30'),
(29, 45, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:50:49'),
(30, 46, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:51:12'),
(31, 47, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:51:48'),
(32, 48, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:52:06'),
(33, 49, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:53:00'),
(34, 50, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:53:16'),
(35, 51, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:53:38'),
(36, 52, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:54:36'),
(37, 53, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:55:35'),
(38, 54, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:55:58'),
(39, 55, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:56:54'),
(40, 56, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:57:15'),
(41, 57, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:58:03'),
(42, 58, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:58:24'),
(43, 59, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:58:41'),
(44, 60, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-12 23:59:06'),
(45, 61, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-13 00:00:54'),
(46, 71, 7, 'create', 'إضافة جهاز | Tag= | Type=Desktop | LocationID=51', '2026-01-13 00:09:13');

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
(14, 'الرئيسي طلاب', 'asfan', 'College', NULL, '2025-12-26 20:06:48'),
(35, 'مبنى : 8', '', 'Building', 14, '2026-01-04 14:49:02'),
(36, 'معمل : 1', '', 'Lab', 35, '2026-01-04 14:49:32'),
(45, 'معمل : 2', '', 'Lab', 35, '2026-01-05 11:07:52'),
(46, 'معمل : 3', '', 'Lab', 35, '2026-01-05 11:08:05'),
(47, 'معمل : 4', '', 'Lab', 35, '2026-01-05 11:08:17'),
(48, 'معمل : 5', '', 'Lab', 35, '2026-01-05 11:08:26'),
(49, 'معمل : 6', '', 'Lab', 35, '2026-01-05 11:08:43'),
(50, 'معمل : 7', '', 'Lab', 35, '2026-01-05 11:09:01'),
(51, 'معمل : 8', '', 'Lab', 35, '2026-01-05 11:09:13'),
(52, 'معمل : 9', '', 'Lab', 35, '2026-01-05 11:09:27'),
(53, 'مستودع', '', 'Other', 35, '2026-01-07 08:16:09'),
(55, 'مبنى : 2', '', 'Building', 14, '2026-01-11 09:18:48'),
(56, 'مبنى : 4', '', 'Building', 14, '2026-01-11 09:19:18'),
(57, 'مبنى : 7', '', 'Building', 14, '2026-01-11 09:19:54'),
(58, 'مبنى : 6', '', 'Building', 14, '2026-01-11 09:20:25'),
(59, 'مبنى : 10', '', 'Building', 14, '2026-01-11 09:20:40'),
(60, 'مبنى : 19', '', 'Building', 14, '2026-01-11 09:20:56'),
(61, 'مبنى : 20', '', 'Building', 14, '2026-01-11 09:21:54'),
(62, 'مبنى أ2-11', 'ِA2-11', 'Building', 14, '2026-01-11 09:22:57'),
(63, 'G', '', 'Building', 14, '2026-01-11 09:23:12'),
(64, 'عسفان', '', 'College', 60, '2026-01-12 21:59:29');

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
(71, 60, 7, 'add_location', '{\"name_ar\":\"عسفان\",\"name_en\":\"\",\"type\":\"College\",\"parent_id\":60,\"name_err\":\"\"}', '2026-01-12 18:59:29');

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
-- Table structure for table `permissions`
--

CREATE TABLE `permissions` (
  `id` int(11) NOT NULL,
  `code` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `permissions`
--

INSERT INTO `permissions` (`id`, `code`, `description`) VALUES
(1, 'dashboard.view', 'عرض لوحة التحكم'),
(2, 'assets.view', 'عرض الأصول'),
(3, 'assets.add', 'إضافة أصل'),
(4, 'assets.edit', 'تعديل أصل'),
(5, 'assets.delete', 'حذف أصل'),
(6, 'assets.assign', 'تعيين عهدة لمستخدم'),
(7, 'spare_parts.view', 'عرض قطع الغيار'),
(8, 'spare_parts.manage', 'إضافة/تعديل/حذف قطع الغيار'),
(9, 'locations.manage', 'إدارة المواقع (فرع/مبنى/معمل)'),
(10, 'users.manage', 'إدارة المستخدمين'),
(11, 'tickets.view', 'عرض التذاكر'),
(12, 'tickets.add', 'فتح تذكرة'),
(13, 'tickets.assign', 'تعيين تذكرة لموظف'),
(14, 'tickets.escalate', 'تصعيد تذكرة لقسم'),
(15, 'reports.print', 'طباعة/تصدير تقارير');

-- --------------------------------------------------------

--
-- Table structure for table `role_permissions`
--

CREATE TABLE `role_permissions` (
  `role` varchar(30) NOT NULL,
  `permission_code` varchar(100) NOT NULL,
  `allowed` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `role_permissions`
--

INSERT INTO `role_permissions` (`role`, `permission_code`, `allowed`) VALUES
('manager', 'assets.add', 1),
('manager', 'assets.assign', 1),
('manager', 'assets.edit', 1),
('manager', 'assets.view', 1),
('manager', 'dashboard.view', 1),
('manager', 'spare_parts.manage', 1),
('manager', 'spare_parts.view', 1),
('manager', 'tickets.add', 1),
('manager', 'tickets.assign', 1),
('manager', 'tickets.escalate', 1),
('manager', 'tickets.view', 1),
('superadmin', 'assets.add', 1),
('superadmin', 'assets.assign', 1),
('superadmin', 'assets.delete', 1),
('superadmin', 'assets.edit', 1),
('superadmin', 'assets.view', 1),
('superadmin', 'dashboard.view', 1),
('superadmin', 'locations.manage', 1),
('superadmin', 'reports.print', 1),
('superadmin', 'spare_parts.manage', 1),
('superadmin', 'spare_parts.view', 1),
('superadmin', 'tickets.add', 1),
('superadmin', 'tickets.assign', 1),
('superadmin', 'tickets.escalate', 1),
('superadmin', 'tickets.view', 1),
('superadmin', 'users.manage', 1),
('user', 'assets.add', 1),
('user', 'assets.view', 1),
('user', 'dashboard.view', 1),
('user', 'spare_parts.view', 1),
('user', 'tickets.add', 1),
('user', 'tickets.view', 1);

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `spare_movements`
--

INSERT INTO `spare_movements` (`id`, `spare_part_id`, `location_id`, `delta`, `note`, `created_at`, `created_by`) VALUES
(20, 1, 36, 1, '', '2026-01-07 20:43:36', 7),
(21, 1, 36, -1, '', '2026-01-07 20:43:52', 7),
(30, 2, 53, 1, '', '2026-01-07 20:44:32', 7),
(31, 2, 53, 1, '', '2026-01-07 20:44:32', 7),
(32, 11, 54, 1, '', '2026-01-07 20:47:48', 7),
(33, 11, 54, 1, '', '2026-01-07 20:47:52', 7),
(34, 11, 54, 1, '', '2026-01-07 20:47:52', 7),
(35, 11, 54, 1, '', '2026-01-07 20:47:53', 7),
(36, 11, 54, 1, '', '2026-01-07 20:47:53', 7),
(37, 11, 54, 1, '', '2026-01-07 20:47:53', 7),
(38, 11, 54, 1, '', '2026-01-07 20:47:53', 7),
(39, 11, 54, -1, '', '2026-01-07 20:49:25', 7),
(40, 11, 54, -1, '', '2026-01-07 20:49:25', 7),
(41, 11, 54, -1, '', '2026-01-07 20:49:26', 7),
(42, 11, 54, -1, '', '2026-01-07 20:49:26', 7),
(43, 11, 54, -1, '', '2026-01-07 20:49:26', 7);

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
(1, 'RAM 8GB DDR4', 'KM-8GB-2400', 10, 5, 36, 'Cabinet A', '', '2025-12-22 23:39:31'),
(2, 'SSD 500GB Samsung', 'MZ-FV400', 7, 5, 53, 'Cabinet B', '', '2025-12-22 23:39:31'),
(11, '4444', '', 3, 5, 54, NULL, '', '2026-01-07 20:47:38');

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
(7, 'TCK-000007', 7, NULL, NULL, 'مبنى الحاسبات', 'مبنى الحاسبات', 'In Progress', 'Medium', NULL, '0580203498', 7, '2026-01-09 16:38:28', '2026-01-09 17:34:19', NULL, 'IT', 7),
(8, 'TCK-000008', 7, NULL, NULL, 'مبنى الحاسبات', 'مبنى الحاسبات', 'Resolved', 'Medium', NULL, '05807654', 8, '2026-01-09 16:40:13', '2026-01-09 17:53:46', '2026-01-09 17:44:28', 'network', 7);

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `ticket_attachments`
--

INSERT INTO `ticket_attachments` (`id`, `ticket_id`, `file_path`, `original_name`, `uploaded_by`, `created_at`) VALUES
(1, 8, 'uploads/tickets/ticket_8/file_1767970426_0.png', 'Screenshot 2025-12-24 232106.png', 7, '2026-01-09 14:53:46');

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `ticket_updates`
--

INSERT INTO `ticket_updates` (`id`, `ticket_id`, `user_id`, `action`, `comment`, `old_status`, `new_status`, `old_assignee_id`, `new_assignee_id`, `created_at`) VALUES
(1, 8, 7, 'status_change', NULL, 'Closed', 'Resolved', 8, 8, '2026-01-09 17:44:28'),
(2, 8, 7, 'comment', 'تم تصعيد التذكرة إلى: network', NULL, 'Escalated', NULL, NULL, '2026-01-09 17:44:39');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('super_admin','manager','user') NOT NULL DEFAULT 'user',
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
(7, 's', 's@s.com', '$2y$10$BrR1FzJMvMV.8N6.ag9SeeT8tTjiFWu4WY0WxOcK.icuEbI8nAIC.', 'super_admin', '2025-12-27 18:27:49', NULL, NULL, '', 'user_7_1767808240.jpg', 'ar', 1, 'عبد العزيز فلاته', NULL, 1),
(8, 'User', 'u@u.com', '$2y$10$aateE9OTp.9fL8FrbWRIUeewa7T9ZV7QX9FEuFXcGgm611Y0Sor.6', 'user', '2025-12-27 18:36:40', NULL, NULL, '0580203498', 'user_8_1767537628.jpeg', 'en', 0, 'سامي', NULL, 1),
(9, 'MANGER', 'm@m.com', '$2y$10$dl8t5rOV7NF30Pu5tZYEs.s246vbwvf2Y.iNNDadfT3Z.MrkLyGSa', 'manager', '2025-12-27 19:13:14', NULL, NULL, NULL, 'default_avatar.png', 'ar', 0, 'حمزة', NULL, 1),
(10, '', '1@1com', '$2y$10$MnHMsb6ZHOcAupMRMdDWieBSiGwAeabjtdC4DIbP3OjLSGR/FWaw6', 'manager', '2026-01-10 02:28:15', NULL, NULL, NULL, 'default_avatar.png', 'ar', 0, 'زياد', NULL, 0),
(11, 'r', 'r@r.com', '$2y$10$UjGMCKBfTabHOZ7ANKLdf.J/e.J0EPqrHkhWyM4C2SelHmrfHzs/u', 'user', '2026-01-10 13:25:20', NULL, NULL, NULL, 'default_avatar.png', 'ar', 0, 'ريان', NULL, 0);

-- --------------------------------------------------------

--
-- Table structure for table `user_permissions`
--

CREATE TABLE `user_permissions` (
  `user_id` int(11) NOT NULL,
  `permission_code` varchar(100) NOT NULL,
  `allowed` tinyint(1) NOT NULL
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
-- Indexes for table `permissions`
--
ALTER TABLE `permissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `role_permissions`
--
ALTER TABLE `role_permissions`
  ADD PRIMARY KEY (`role`,`permission_code`),
  ADD KEY `fk_rp_perm` (`permission_code`);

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
  ADD PRIMARY KEY (`user_id`,`permission_code`),
  ADD KEY `fk_up_perm` (`permission_code`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `assets`
--
ALTER TABLE `assets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=91;

--
-- AUTO_INCREMENT for table `asset_logs`
--
ALTER TABLE `asset_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=47;

--
-- AUTO_INCREMENT for table `locations`
--
ALTER TABLE `locations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=65;

--
-- AUTO_INCREMENT for table `locations_audit`
--
ALTER TABLE `locations_audit`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=72;

--
-- AUTO_INCREMENT for table `locations_permissions`
--
ALTER TABLE `locations_permissions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=54;

--
-- AUTO_INCREMENT for table `permissions`
--
ALTER TABLE `permissions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `spare_movements`
--
ALTER TABLE `spare_movements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=44;

--
-- AUTO_INCREMENT for table `spare_parts`
--
ALTER TABLE `spare_parts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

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
-- AUTO_INCREMENT for table `ticket_updates`
--
ALTER TABLE `ticket_updates`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `assets`
--
ALTER TABLE `assets`
  ADD CONSTRAINT `assets_ibfk_1` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `role_permissions`
--
ALTER TABLE `role_permissions`
  ADD CONSTRAINT `fk_rp_perm` FOREIGN KEY (`permission_code`) REFERENCES `permissions` (`code`) ON DELETE CASCADE;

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

--
-- Constraints for table `user_permissions`
--
ALTER TABLE `user_permissions`
  ADD CONSTRAINT `fk_up_perm` FOREIGN KEY (`permission_code`) REFERENCES `permissions` (`code`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
