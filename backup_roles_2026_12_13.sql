/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.19  Distrib 10.11.19-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: it_inventory
-- ------------------------------------------------------
-- Server version	10.11.19-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `asset_logs`
--

DROP TABLE IF EXISTS `asset_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `asset_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(50) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `asset_id` (`asset_id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=49 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `asset_logs`
--

LOCK TABLES `asset_logs` WRITE;
/*!40000 ALTER TABLE `asset_logs` DISABLE KEYS */;
INSERT INTO `asset_logs` VALUES
(1,27,7,'assign','تسليم الجهاز للموظف: a | AssetID=27 | UserID=9','2026-01-05 08:22:14'),
(2,27,7,'unassign','إلغاء تسليم الجهاز | AssetID=27','2026-01-05 08:22:15'),
(3,26,7,'delete','حذف جهاز | Tag=AST-000026 | Type=Laptop | AssetID=26','2026-01-05 08:24:19'),
(4,28,7,'create','إضافة جهاز | Tag=AST-20260105-064607-134B | Type=Desktop | LocationID=36','2026-01-05 08:46:07'),
(5,28,7,'update','تاريخ الشراء: 2026-01-01 →  | انتهاء الضمان: 2026-06-10 →  | ملاحظات: جهاز عرض → ','2026-01-05 11:11:54'),
(6,28,7,'update','تم حفظ التعديل بدون تغييرات واضحة','2026-01-05 11:12:01'),
(7,29,7,'create','إضافة جهاز | Tag=AST-20260105-105802-1F87 | Type=Desktop | LocationID=36','2026-01-05 12:58:02'),
(8,28,7,'delete','حذف جهاز | Tag=AST-000028 | Type=Desktop | AssetID=28','2026-01-05 12:58:59'),
(9,30,7,'create','إضافة جهاز | Tag=AST-20260105-122054-F13D | Type=Desktop | LocationID=36','2026-01-05 14:20:54'),
(10,31,7,'create','إضافة جهاز | Tag=AST-20260107-183702-394C | Type=Desktop | LocationID=53','2026-01-07 20:37:02'),
(11,31,7,'delete','حذف جهاز | Tag=AST-000031 | Type=Desktop | AssetID=31','2026-01-07 20:48:36'),
(12,29,7,'delete','حذف جهاز | Tag=AST-000029 | Type=Desktop | AssetID=29','2026-01-11 08:20:57'),
(13,30,7,'update','تاريخ الشراء: 2026-01-05 →  | انتهاء الضمان: 2026-04-07 → ','2026-01-11 10:55:19'),
(14,30,7,'delete','حذف جهاز | Tag=AST-000030 | Type=Desktop | AssetID=30','2026-01-11 11:58:41'),
(15,32,7,'create','إضافة جهاز | Tag=AST-20260111-100927-97CA | Type=Desktop | LocationID=51','2026-01-11 12:09:27'),
(16,32,7,'delete','حذف جهاز | Tag=AST-000032 | Type=Desktop | AssetID=32','2026-01-12 07:47:08'),
(17,33,7,'create','إضافة جهاز | Tag=AST-20260112-150622-A19C | Type=Desktop | LocationID=51','2026-01-12 17:06:22'),
(18,34,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:17:35'),
(19,35,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:43:57'),
(20,36,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:44:42'),
(21,37,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:45:21'),
(22,38,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:45:41'),
(23,39,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:48:37'),
(24,40,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:48:58'),
(25,41,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:49:20'),
(26,42,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:49:54'),
(27,43,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:50:11'),
(28,44,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:50:30'),
(29,45,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:50:49'),
(30,46,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:51:12'),
(31,47,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:51:48'),
(32,48,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:52:06'),
(33,49,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:53:00'),
(34,50,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:53:16'),
(35,51,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:53:38'),
(36,52,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:54:36'),
(37,53,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:55:35'),
(38,54,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:55:58'),
(39,55,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:56:54'),
(40,56,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:57:15'),
(41,57,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:58:03'),
(42,58,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:58:24'),
(43,59,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:58:41'),
(44,60,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-12 23:59:06'),
(45,61,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-13 00:00:54'),
(46,71,7,'create','إضافة جهاز | Tag= | Type=Desktop | LocationID=51','2026-01-13 00:09:13'),
(47,91,7,'create','إضافة جهاز | Tag=AST-000091 | Type=Other | LocationID=52','2026-11-30 10:08:24'),
(48,92,7,'create','إضافة جهاز | Tag=AST-000092 | Type=Printer | LocationID=52','2026-11-30 10:09:07');
/*!40000 ALTER TABLE `asset_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assets`
--

DROP TABLE IF EXISTS `assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `assets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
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
  `notes` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `asset_tag` (`asset_tag`),
  UNIQUE KEY `uq_assets_mac_address` (`mac_address`),
  UNIQUE KEY `uq_assets_host_name` (`host_name`),
  KEY `location_id` (`location_id`),
  CONSTRAINT `assets_ibfk_1` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=93 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assets`
--

LOCK TABLES `assets` WRITE;
/*!40000 ALTER TABLE `assets` DISABLE KEYS */;
/*!40000 ALTER TABLE `assets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `license_assignments`
--

DROP TABLE IF EXISTS `license_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `license_assignments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `license_id` int(11) NOT NULL,
  `asset_id` int(11) NOT NULL,
  `assigned_by` int(11) DEFAULT NULL,
  `assigned_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_lic_asset` (`license_id`,`asset_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `license_assignments`
--

LOCK TABLES `license_assignments` WRITE;
/*!40000 ALTER TABLE `license_assignments` DISABLE KEYS */;
/*!40000 ALTER TABLE `license_assignments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `locations`
--

DROP TABLE IF EXISTS `locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `locations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name_ar` varchar(255) NOT NULL,
  `name_en` varchar(255) DEFAULT NULL,
  `type` varchar(50) NOT NULL DEFAULT 'Building',
  `parent_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=65 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `locations`
--

LOCK TABLES `locations` WRITE;
/*!40000 ALTER TABLE `locations` DISABLE KEYS */;
/*!40000 ALTER TABLE `locations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `locations_audit`
--

DROP TABLE IF EXISTS `locations_audit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `locations_audit` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `location_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(80) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=72 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `locations_audit`
--

LOCK TABLES `locations_audit` WRITE;
/*!40000 ALTER TABLE `locations_audit` DISABLE KEYS */;
INSERT INTO `locations_audit` VALUES
(1,34,8,'update_location','{\"id\":34,\"name_ar\":\"20\",\"name_en\":\"20\",\"type\":\"Building\",\"parent_id\":14}','2026-01-02 19:25:22'),
(2,34,8,'update_permissions','Updated location permissions','2026-01-02 19:25:50'),
(3,34,8,'update_permissions','Updated location permissions','2026-01-02 19:26:09'),
(4,34,8,'update_permissions','Updated location permissions','2026-01-02 19:26:15'),
(5,34,8,'update_permissions','Updated location permissions','2026-01-02 19:34:48'),
(6,33,7,'delete_location','Deleted','2026-01-03 10:52:08'),
(7,29,7,'update_permissions','Updated location permissions','2026-01-03 10:59:12'),
(8,14,7,'update_permissions','Updated location permissions','2026-01-03 10:59:53'),
(9,14,7,'update_permissions','Updated location permissions','2026-01-03 10:59:58'),
(10,14,7,'update_permissions','Updated location permissions','2026-01-03 11:49:20'),
(11,14,7,'update_permissions','Updated location permissions','2026-01-03 11:49:47'),
(12,14,7,'update_permissions','Updated location permissions','2026-01-03 11:50:37'),
(13,14,7,'update_permissions','Updated location permissions','2026-01-03 11:51:24'),
(14,34,7,'delete_location','Deleted','2026-01-03 18:23:27'),
(15,32,7,'delete_location','Deleted','2026-01-03 18:23:40'),
(16,29,7,'delete_location','Deleted','2026-01-03 18:23:44'),
(17,14,7,'update_permissions','Updated location permissions','2026-01-03 19:37:33'),
(18,14,7,'add_location','{\"name_ar\":\"20\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}','2026-01-04 11:49:02'),
(19,35,7,'add_location','{\"name_ar\":\"1\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-04 11:49:32'),
(20,14,7,'update_permissions','Updated location permissions','2026-01-04 11:50:34'),
(21,14,7,'update_permissions','Updated location permissions','2026-01-04 11:50:40'),
(22,14,7,'update_permissions','Updated location permissions','2026-01-04 11:50:43'),
(23,14,7,'update_permissions','Updated location permissions','2026-01-04 11:51:01'),
(24,14,7,'update_permissions','Updated location permissions','2026-01-04 11:51:05'),
(25,14,7,'update_permissions','Updated location permissions','2026-01-04 11:51:07'),
(26,14,7,'update_location','{\"id\":14,\"name_ar\":\"الرئيسي طلاب\",\"name_en\":\"asfan\",\"type\":\"College\",\"parent_id\":null}','2026-01-05 08:02:39'),
(27,35,7,'update_location','{\"id\":35,\"name_ar\":\"مبنى : 20\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14}','2026-01-05 08:03:23'),
(28,36,7,'update_location','{\"id\":36,\"name_ar\":\"معمل : 1\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35}','2026-01-05 08:03:39'),
(29,0,7,'add_location','{\"name_ar\":\"معمل : 2\",\"name_en\":\"\",\"type\":\"College\",\"parent_id\":null,\"name_err\":\"\"}','2026-01-05 08:04:23'),
(30,37,7,'delete_location','Deleted','2026-01-05 08:04:32'),
(31,35,7,'add_location','{\"name_ar\":\"معمل : 2\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-05 08:04:48'),
(32,35,7,'add_location','{\"name_ar\":\"مبنى : 3\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-05 08:05:07'),
(33,0,7,'add_location','{\"name_ar\":\"معمل : 4\",\"name_en\":\"\",\"type\":\"College\",\"parent_id\":null,\"name_err\":\"\"}','2026-01-05 08:05:23'),
(34,40,7,'update_location','{\"id\":40,\"name_ar\":\"معمل : 4\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":35}','2026-01-05 08:05:37'),
(35,40,7,'delete_location','Deleted','2026-01-05 08:05:53'),
(36,35,7,'add_location','{\"name_ar\":\"معمل : 4\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-05 08:06:10'),
(37,41,7,'delete_location','Deleted','2026-01-05 08:06:17'),
(38,35,7,'add_location','{\"name_ar\":\"معمل : 4\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-05 08:06:33'),
(39,39,7,'delete_location','Deleted','2026-01-05 08:06:49'),
(40,38,7,'delete_location','Deleted','2026-01-05 08:06:51'),
(41,42,7,'delete_location','Deleted','2026-01-05 08:06:54'),
(42,35,7,'add_location','{\"name_ar\":\"معمل : 2\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-05 08:07:04'),
(43,35,7,'add_location','{\"name_ar\":\"معمل : 3\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-05 08:07:19'),
(44,44,7,'delete_location','Deleted','2026-01-05 08:07:27'),
(45,43,7,'delete_location','Deleted','2026-01-05 08:07:42'),
(46,35,7,'add_location','{\"name_ar\":\"معمل : 2\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-05 08:07:52'),
(47,35,7,'add_location','{\"name_ar\":\"معمل : 3\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-05 08:08:05'),
(48,35,7,'add_location','{\"name_ar\":\"معمل : 4\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-05 08:08:17'),
(49,35,7,'add_location','{\"name_ar\":\"معمل : 5\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-05 08:08:26'),
(50,35,7,'add_location','{\"name_ar\":\"معمل : 6\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-05 08:08:43'),
(51,35,7,'add_location','{\"name_ar\":\"معمل : 7\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-05 08:09:01'),
(52,35,7,'add_location','{\"name_ar\":\"معمل : 8\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-05 08:09:13'),
(53,35,7,'add_location','{\"name_ar\":\"معمل : 9\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-05 08:09:27'),
(54,35,7,'update_location','{\"id\":35,\"name_ar\":\"مبنى : 8\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14}','2026-01-05 08:10:26'),
(55,14,7,'update_permissions','Updated location permissions','2026-01-05 10:45:06'),
(56,35,7,'add_location','{\"name_ar\":\"مستودع\",\"name_en\":\"\",\"type\":\"Other\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-07 05:16:09'),
(57,14,7,'update_permissions','Updated location permissions','2026-01-07 06:04:01'),
(58,35,7,'add_location','{\"name_ar\":\"sosa\",\"name_en\":\"\",\"type\":\"Lab\",\"parent_id\":35,\"name_err\":\"\"}','2026-01-07 17:46:15'),
(59,54,7,'update_permissions','Updated location permissions','2026-01-07 17:46:57'),
(60,54,7,'delete_location','Deleted','2026-01-07 17:52:23'),
(61,14,7,'add_location','{\"name_ar\":\"مبنى 2\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}','2026-01-11 06:18:48'),
(62,14,7,'add_location','{\"name_ar\":\"مبنى : 4\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}','2026-01-11 06:19:18'),
(63,55,7,'update_location','{\"id\":55,\"name_ar\":\"مبنى : 2\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14}','2026-01-11 06:19:33'),
(64,14,7,'add_location','{\"name_ar\":\"مبنى : 7\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}','2026-01-11 06:19:54'),
(65,14,7,'add_location','{\"name_ar\":\"مبنى : 6\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}','2026-01-11 06:20:25'),
(66,14,7,'add_location','{\"name_ar\":\"مبنى : 10\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}','2026-01-11 06:20:40'),
(67,14,7,'add_location','{\"name_ar\":\"مبنى : 19\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}','2026-01-11 06:20:56'),
(68,14,7,'add_location','{\"name_ar\":\"مبنى : 20\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}','2026-01-11 06:21:54'),
(69,14,7,'add_location','{\"name_ar\":\"مبنى أ2-11\",\"name_en\":\"ِA2-11\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}','2026-01-11 06:22:57'),
(70,14,7,'add_location','{\"name_ar\":\"G\",\"name_en\":\"\",\"type\":\"Building\",\"parent_id\":14,\"name_err\":\"\"}','2026-01-11 06:23:12'),
(71,60,7,'add_location','{\"name_ar\":\"عسفان\",\"name_en\":\"\",\"type\":\"College\",\"parent_id\":60,\"name_err\":\"\"}','2026-01-12 18:59:29');
/*!40000 ALTER TABLE `locations_audit` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `locations_permissions`
--

DROP TABLE IF EXISTS `locations_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `locations_permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `location_id` int(11) NOT NULL,
  `role` varchar(50) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `can_manage` tinyint(1) NOT NULL DEFAULT 0,
  `can_add_children` tinyint(1) NOT NULL DEFAULT 0,
  `can_edit` tinyint(1) NOT NULL DEFAULT 0,
  `can_delete` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_loc_role` (`location_id`,`role`),
  UNIQUE KEY `uniq_loc_user` (`location_id`,`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=54 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `locations_permissions`
--

LOCK TABLES `locations_permissions` WRITE;
/*!40000 ALTER TABLE `locations_permissions` DISABLE KEYS */;
INSERT INTO `locations_permissions` VALUES
(1,34,'admin',NULL,1,0,0,0,'2026-01-02 19:25:50'),
(2,34,'manager',NULL,1,1,1,1,'2026-01-02 19:25:50'),
(3,34,'user',NULL,0,1,0,0,'2026-01-02 19:25:50'),
(4,34,NULL,9,1,1,1,1,'2026-01-02 19:25:50'),
(14,29,'manager',NULL,0,0,0,0,'2026-01-03 10:59:12'),
(15,29,'user',NULL,0,0,0,0,'2026-01-03 10:59:12'),
(16,29,NULL,8,1,1,1,1,'2026-01-03 10:59:12'),
(17,14,'manager',NULL,1,1,0,1,'2026-01-03 10:59:53'),
(18,14,'user',NULL,1,1,1,1,'2026-01-03 10:59:53'),
(47,14,NULL,7,1,0,0,0,'2026-01-05 10:45:06'),
(50,14,NULL,8,1,1,1,1,'2026-01-07 06:04:01'),
(51,54,'manager',NULL,0,0,0,0,'2026-01-07 17:46:57'),
(52,54,'user',NULL,0,0,0,0,'2026-01-07 17:46:57'),
(53,54,NULL,7,1,1,1,1,'2026-01-07 17:46:57');
/*!40000 ALTER TABLE `locations_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `permissions`
--

DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `perm_key` varchar(100) DEFAULT NULL,
  `module` varchar(60) DEFAULT NULL,
  `action_key` varchar(60) DEFAULT NULL,
  `label_ar` varchar(120) DEFAULT NULL,
  `is_dangerous` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=57 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `permissions`
--

LOCK TABLES `permissions` WRITE;
/*!40000 ALTER TABLE `permissions` DISABLE KEYS */;
INSERT INTO `permissions` VALUES
(1,'dashboard.view','عرض لوحة التحكم',NULL,NULL,NULL,NULL,0),
(2,'assets.view','عرض الأصول',NULL,NULL,NULL,NULL,0),
(3,'assets.add','إضافة أصل',NULL,NULL,NULL,NULL,0),
(4,'assets.edit','تعديل أصل',NULL,NULL,NULL,NULL,0),
(5,'assets.delete','حذف أصل',NULL,NULL,NULL,NULL,0),
(6,'assets.assign','تعيين عهدة لمستخدم',NULL,NULL,NULL,NULL,0),
(7,'spare_parts.view','عرض قطع الغيار',NULL,NULL,NULL,NULL,0),
(8,'spare_parts.manage','إضافة/تعديل/حذف قطع الغيار',NULL,NULL,NULL,NULL,0),
(9,'locations.manage','إدارة المواقع (فرع/مبنى/معمل)',NULL,NULL,NULL,NULL,0),
(10,'users.manage','إدارة المستخدمين',NULL,NULL,NULL,NULL,0),
(11,'tickets.view','عرض التذاكر',NULL,NULL,NULL,NULL,0),
(12,'tickets.add','فتح تذكرة',NULL,NULL,NULL,NULL,0),
(13,'tickets.assign','تعيين تذكرة لموظف',NULL,NULL,NULL,NULL,0),
(14,'tickets.escalate','تصعيد تذكرة لقسم',NULL,NULL,NULL,NULL,0),
(15,'reports.print','طباعة/تصدير تقارير',NULL,NULL,NULL,NULL,0),
(16,'',NULL,'assets.view','assets','view','عرض',0);
/*!40000 ALTER TABLE `permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_location_scopes`
--

DROP TABLE IF EXISTS `role_location_scopes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_location_scopes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role_slug` varchar(60) NOT NULL,
  `location_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_role_loc` (`role_slug`,`location_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_location_scopes`
--

LOCK TABLES `role_location_scopes` WRITE;
/*!40000 ALTER TABLE `role_location_scopes` DISABLE KEYS */;
/*!40000 ALTER TABLE `role_location_scopes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_permissions`
--

DROP TABLE IF EXISTS `role_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_permissions` (
  `role` varchar(30) NOT NULL,
  `permission_code` varchar(100) NOT NULL,
  `allowed` tinyint(1) NOT NULL DEFAULT 1,
  `role_slug` varchar(60) DEFAULT NULL,
  `perm_key` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`role`,`permission_code`),
  KEY `fk_rp_perm` (`permission_code`),
  CONSTRAINT `fk_rp_perm` FOREIGN KEY (`permission_code`) REFERENCES `permissions` (`code`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_permissions`
--

LOCK TABLES `role_permissions` WRITE;
/*!40000 ALTER TABLE `role_permissions` DISABLE KEYS */;
INSERT INTO `role_permissions` VALUES
('','',1,'superadmin','assets.view'),
('manager','assets.add',1,NULL,NULL),
('manager','assets.assign',1,NULL,NULL),
('manager','assets.edit',1,NULL,NULL),
('manager','assets.view',1,NULL,NULL),
('manager','dashboard.view',1,NULL,NULL),
('manager','spare_parts.manage',1,NULL,NULL),
('manager','spare_parts.view',1,NULL,NULL),
('manager','tickets.add',1,NULL,NULL),
('manager','tickets.assign',1,NULL,NULL),
('manager','tickets.escalate',1,NULL,NULL),
('manager','tickets.view',1,NULL,NULL),
('superadmin','assets.add',1,NULL,NULL),
('superadmin','assets.assign',1,NULL,NULL),
('superadmin','assets.delete',1,NULL,NULL),
('superadmin','assets.edit',1,NULL,NULL),
('superadmin','assets.view',1,NULL,NULL),
('superadmin','dashboard.view',1,NULL,NULL),
('superadmin','locations.manage',1,NULL,NULL),
('superadmin','reports.print',1,NULL,NULL),
('superadmin','spare_parts.manage',1,NULL,NULL),
('superadmin','spare_parts.view',1,NULL,NULL),
('superadmin','tickets.add',1,NULL,NULL),
('superadmin','tickets.assign',1,NULL,NULL),
('superadmin','tickets.escalate',1,NULL,NULL),
('superadmin','tickets.view',1,NULL,NULL),
('superadmin','users.manage',1,NULL,NULL),
('user','assets.add',1,NULL,NULL),
('user','assets.view',1,NULL,NULL),
('user','dashboard.view',1,NULL,NULL),
('user','spare_parts.view',1,NULL,NULL),
('user','tickets.add',1,NULL,NULL),
('user','tickets.view',1,NULL,NULL);
/*!40000 ALTER TABLE `role_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `slug` varchar(60) NOT NULL,
  `name_ar` varchar(120) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `scope_mode` varchar(20) NOT NULL DEFAULT 'all',
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_role_slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roles`
--

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES
(1,'superadmin','مشرف عام','صلاحيات كاملة على كافة وحدات وإعدادات النظام','all',1,'2026-12-13 06:37:59'),
(2,'manager','مدير تقنية','إدارة العمليات اليومية والأصول والتراخيص والتقارير','all',1,'2026-12-13 06:37:59'),
(3,'technician','فني دعم','معالجة التذاكر وصيانة الأصول المحددة له','own',1,'2026-12-13 06:37:59'),
(4,'storekeeper','أمين مخزن','إدارة قطع الغيار وحركات الصرف والتوريد','all',1,'2026-12-13 06:37:59'),
(5,'stock_auditor','مسؤول جرد','فتح جلسات الجرد بالمسح واعتمادها دون صلاحية الحذف','all',1,'2026-12-13 06:37:59'),
(6,'auditor','مدقق','اطلاع فقط على كافة البيانات والتقارير وسجل التدقيق','all',1,'2026-12-13 06:37:59'),
(7,'user','موظف مستفيد','عرض عهدته الشخصية ورفع ومتابعة تذاكره فقط','own',1,'2026-12-13 06:37:59');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `saved_reports`
--

DROP TABLE IF EXISTS `saved_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `saved_reports` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `title` varchar(150) NOT NULL,
  `report_type` varchar(50) NOT NULL DEFAULT 'assets',
  `filters_json` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `saved_reports`
--

LOCK TABLES `saved_reports` WRITE;
/*!40000 ALTER TABLE `saved_reports` DISABLE KEYS */;
/*!40000 ALTER TABLE `saved_reports` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `software_licenses`
--

DROP TABLE IF EXISTS `software_licenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `software_licenses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(190) NOT NULL,
  `vendor` varchar(120) DEFAULT NULL,
  `license_key` varchar(255) DEFAULT NULL,
  `total_seats` int(11) NOT NULL DEFAULT 1,
  `purchase_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `software_licenses`
--

LOCK TABLES `software_licenses` WRITE;
/*!40000 ALTER TABLE `software_licenses` DISABLE KEYS */;
/*!40000 ALTER TABLE `software_licenses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `spare_movements`
--

DROP TABLE IF EXISTS `spare_movements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `spare_movements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `spare_part_id` int(11) NOT NULL,
  `location_id` int(11) DEFAULT NULL,
  `delta` int(11) NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `created_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `spare_part_id` (`spare_part_id`),
  KEY `location_id` (`location_id`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=99 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `spare_movements`
--

LOCK TABLES `spare_movements` WRITE;
/*!40000 ALTER TABLE `spare_movements` DISABLE KEYS */;
INSERT INTO `spare_movements` VALUES
(20,1,36,1,'','2026-01-07 20:43:36',7),
(21,1,36,-1,'','2026-01-07 20:43:52',7),
(30,2,53,1,'','2026-01-07 20:44:32',7),
(31,2,53,1,'','2026-01-07 20:44:32',7),
(32,11,54,1,'','2026-01-07 20:47:48',7),
(33,11,54,1,'','2026-01-07 20:47:52',7),
(34,11,54,1,'','2026-01-07 20:47:52',7),
(35,11,54,1,'','2026-01-07 20:47:53',7),
(36,11,54,1,'','2026-01-07 20:47:53',7),
(37,11,54,1,'','2026-01-07 20:47:53',7),
(38,11,54,1,'','2026-01-07 20:47:53',7),
(39,11,54,-1,'','2026-01-07 20:49:25',7),
(40,11,54,-1,'','2026-01-07 20:49:25',7),
(41,11,54,-1,'','2026-01-07 20:49:26',7),
(42,11,54,-1,'','2026-01-07 20:49:26',7),
(43,11,54,-1,'','2026-01-07 20:49:26',7),
(44,1,36,1,'','2026-11-30 09:38:56',7),
(45,1,36,1,'','2026-11-30 09:38:57',7),
(46,1,36,1,'','2026-11-30 09:38:57',7),
(47,1,36,1,'','2026-11-30 09:38:58',7),
(48,1,36,1,'','2026-11-30 09:38:59',7),
(49,11,54,1,'','2026-11-30 10:09:34',7),
(50,11,54,1,'','2026-11-30 10:09:35',7),
(51,11,54,1,'','2026-11-30 10:09:35',7),
(52,11,54,1,'','2026-11-30 10:09:36',7),
(53,1,36,-1,'','2026-11-30 10:10:03',7),
(54,1,36,-1,'','2026-11-30 10:10:03',7),
(55,1,36,-1,'','2026-11-30 10:10:04',7),
(56,1,36,-1,'','2026-11-30 10:10:04',7),
(57,1,36,-1,'','2026-11-30 10:10:04',7),
(58,1,36,-1,'','2026-11-30 10:10:05',7),
(59,1,36,-1,'','2026-11-30 10:10:05',7),
(60,1,36,-1,'','2026-11-30 10:10:06',7),
(61,1,36,-1,'','2026-11-30 10:10:06',7),
(62,1,36,-1,'','2026-11-30 10:10:07',7),
(63,11,54,1,'','2026-11-30 10:10:52',7),
(64,1,36,-1,'','2026-11-30 10:12:34',7),
(65,1,36,-1,'','2026-11-30 10:12:34',7),
(66,1,36,-1,'','2026-11-30 10:12:34',7),
(67,1,36,-1,'','2026-11-30 10:12:35',7),
(68,1,36,-1,'','2026-11-30 10:12:35',7),
(69,1,36,-1,'','2026-11-30 10:13:24',7),
(70,1,36,-1,'','2026-11-30 10:13:29',7),
(71,1,36,-1,'','2026-11-30 10:13:29',7),
(72,11,NULL,1,'','2026-11-30 10:16:29',7),
(73,11,NULL,1,'','2026-11-30 10:42:19',7),
(74,11,NULL,1,'','2026-11-30 10:42:20',7),
(75,11,NULL,1,'','2026-11-30 10:42:21',7),
(76,11,NULL,1,'','2026-11-30 10:42:21',7),
(77,11,NULL,1,'','2026-11-30 10:42:21',7),
(78,11,NULL,1,'','2026-11-30 10:42:21',7),
(79,11,NULL,1,'','2026-11-30 10:42:22',7),
(80,11,NULL,1,'','2026-11-30 10:42:22',7),
(81,11,NULL,1,'','2026-11-30 10:42:23',7),
(82,11,NULL,1,'','2026-11-30 10:42:23',7),
(83,1,36,1,'','2026-11-30 10:43:09',7),
(84,2,53,-1,'','2026-11-30 10:43:55',7),
(85,2,53,-1,'','2026-11-30 10:43:56',7),
(86,2,53,-1,'','2026-11-30 10:43:56',7),
(87,2,53,-1,'','2026-11-30 10:44:51',7),
(88,2,53,-1,'','2026-11-30 10:44:51',7),
(89,2,53,-1,'','2026-11-30 10:44:52',7),
(90,2,53,-1,'','2026-11-30 10:44:52',7),
(91,2,53,1,'','2026-12-06 11:16:11',7),
(92,2,53,1,'','2026-12-06 11:16:11',7),
(93,11,59,1,'','2026-12-07 13:04:55',7),
(94,1,36,1,'','2026-12-07 13:04:58',7),
(95,11,59,1,'','2026-12-08 11:09:06',7),
(96,11,59,-1,'','2026-12-08 11:09:13',7),
(97,11,59,-1,'','2026-12-08 11:09:13',7),
(98,12,NULL,10,'','2026-12-13 10:57:57',7);
/*!40000 ALTER TABLE `spare_movements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `spare_part_moves`
--

DROP TABLE IF EXISTS `spare_part_moves`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `spare_part_moves` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `spare_part_id` int(11) NOT NULL,
  `move_type` enum('IN','OUT','TRANSFER','ADJUST','COUNT') NOT NULL,
  `qty` int(11) NOT NULL,
  `from_location_id` int(11) DEFAULT NULL,
  `to_location_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `reference` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_moves_part` (`spare_part_id`),
  KEY `idx_moves_from` (`from_location_id`),
  KEY `idx_moves_to` (`to_location_id`),
  KEY `idx_moves_user` (`user_id`),
  KEY `idx_moves_type` (`move_type`),
  CONSTRAINT `fk_moves_from_location` FOREIGN KEY (`from_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_moves_part` FOREIGN KEY (`spare_part_id`) REFERENCES `spare_parts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_moves_to_location` FOREIGN KEY (`to_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_moves_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `spare_part_moves`
--

LOCK TABLES `spare_part_moves` WRITE;
/*!40000 ALTER TABLE `spare_part_moves` DISABLE KEYS */;
/*!40000 ALTER TABLE `spare_part_moves` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `spare_part_stocks`
--

DROP TABLE IF EXISTS `spare_part_stocks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `spare_part_stocks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `spare_part_id` int(11) NOT NULL,
  `location_id` int(11) NOT NULL,
  `qty` int(11) NOT NULL DEFAULT 0,
  `min_qty` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_stock_part_location` (`spare_part_id`,`location_id`),
  KEY `idx_stock_location` (`location_id`),
  KEY `idx_stock_part` (`spare_part_id`),
  CONSTRAINT `fk_stock_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_stock_part` FOREIGN KEY (`spare_part_id`) REFERENCES `spare_parts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `spare_part_stocks`
--

LOCK TABLES `spare_part_stocks` WRITE;
/*!40000 ALTER TABLE `spare_part_stocks` DISABLE KEYS */;
/*!40000 ALTER TABLE `spare_part_stocks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `spare_parts`
--

DROP TABLE IF EXISTS `spare_parts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `spare_parts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `part_number` varchar(50) DEFAULT NULL,
  `quantity` int(11) DEFAULT 0,
  `min_quantity` int(11) DEFAULT 5,
  `location_id` int(11) DEFAULT NULL,
  `location` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `spare_parts`
--

LOCK TABLES `spare_parts` WRITE;
/*!40000 ALTER TABLE `spare_parts` DISABLE KEYS */;
INSERT INTO `spare_parts` VALUES
(12,'ram 8 GB','',130,5,NULL,NULL,'','2026-12-13 10:57:33');
/*!40000 ALTER TABLE `spare_parts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stocktake_items`
--

DROP TABLE IF EXISTS `stocktake_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `stocktake_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `session_id` int(11) NOT NULL,
  `asset_id` int(11) NOT NULL,
  `asset_tag` varchar(100) DEFAULT NULL,
  `is_misplaced` tinyint(1) NOT NULL DEFAULT 0,
  `scanned_by` int(11) DEFAULT NULL,
  `scanned_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_session_asset` (`session_id`,`asset_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stocktake_items`
--

LOCK TABLES `stocktake_items` WRITE;
/*!40000 ALTER TABLE `stocktake_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `stocktake_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stocktake_sessions`
--

DROP TABLE IF EXISTS `stocktake_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `stocktake_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(190) NOT NULL,
  `location_id` int(11) DEFAULT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'active',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stocktake_sessions`
--

LOCK TABLES `stocktake_sessions` WRITE;
/*!40000 ALTER TABLE `stocktake_sessions` DISABLE KEYS */;
/*!40000 ALTER TABLE `stocktake_sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `system_actions`
--

DROP TABLE IF EXISTS `system_actions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `system_actions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `module` varchar(50) NOT NULL,
  `action_type` varchar(50) NOT NULL,
  `item_id` int(11) DEFAULT NULL,
  `item_name` varchar(255) DEFAULT NULL,
  `qty_before` int(11) DEFAULT NULL,
  `qty_after` int(11) DEFAULT NULL,
  `qty_delta` int(11) DEFAULT NULL,
  `location_id` int(11) DEFAULT NULL,
  `location_name` varchar(190) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_name` varchar(190) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `before_data` longtext DEFAULT NULL,
  `after_data` longtext DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_actions`
--

LOCK TABLES `system_actions` WRITE;
/*!40000 ALTER TABLE `system_actions` DISABLE KEYS */;
INSERT INTO `system_actions` VALUES
(1,'roles','update',2,'صلاحيات دور: مدير تقنية',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','تحديث مصفوفة الصلاحيات (+4 مضافة / -0 مسحوبة)','{\"_rollback_type\":\"matrix\",\"_role_slug\":\"manager\",\"_perms\":[],\"عدد الصلاحيات\":\"0 صلاحية\",\"المسحوبة\":\"لا يوجد\"}','{\"عدد الصلاحيات\":\"4 صلاحية\",\"المضافة\":\"assets.view, assets.create, assets.edit, assets.delete\"}','2026-12-13 07:36:39'),
(2,'roles','update',2,'صلاحيات دور: مدير تقنية',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','تحديث مصفوفة الصلاحيات (+41 مضافة / -0 مسحوبة)','{\"_rollback_type\":\"matrix\",\"_role_slug\":\"manager\",\"_perms\":[],\"عدد الصلاحيات\":\"0 صلاحية\",\"المسحوبة\":\"لا يوجد\"}','{\"عدد الصلاحيات\":\"41 صلاحية\",\"المضافة\":\"assets.view, assets.create, assets.edit, assets.delete, assets.assign, tickets.view, tickets.create, tickets.edit, tickets.delete, tickets.assign, spare_parts.view, spare_parts.create, spare_parts.edit, spare_parts.delete, spare_parts.adjust, licenses.view, licenses.create, licenses.edit, licenses.delete, licenses.assign, stocktake.view, stocktake.create, stocktake.edit, stocktake.delete, stocktake.complete, import.view, import.create, import.commit, reports.view, reports.export, locations.view, locations.create, locations.edit, locations.delete, users.view, users.create, users.edit, users.delete, settings.view, settings.edit, settings.roles\"}','2026-12-13 07:37:28'),
(3,'spare_parts','create',NULL,'ram 8 GB',0,120,NULL,NULL,NULL,7,'عبد العزيز فلاته','إضافة قطعة غيار جديدة للمخزون',NULL,NULL,'2026-12-13 07:57:33'),
(4,'spare_parts','restock',12,'ram 8 GB',120,130,NULL,NULL,NULL,7,'عبد العزيز فلاته','توريد كمية للمخزون',NULL,NULL,'2026-12-13 07:57:57'),
(5,'roles','update',19,'معاينة بصلاحيات: حمزة',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','بدء معاينة النظام كأنك الموظف (حمزة) بدور (user)',NULL,NULL,'2026-12-13 08:19:49'),
(6,'roles','update',19,'إنهاء معاينة: حمزة',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','إنهاء وضع المعاينة والعودة لحساب (عبد العزيز فلاته)',NULL,NULL,'2026-12-13 08:19:54'),
(7,'users','update',19,'حساب موظف: حمزة',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','الدور والصلاحيات: (موظف مستفيد) ➔ (فني دعم)','{\"الدور والصلاحيات\":\"موظف مستفيد\"}','{\"الدور والصلاحيات\":\"فني دعم\"}','2026-12-13 08:20:37'),
(8,'roles','update',19,'معاينة بصلاحيات: حمزة',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','بدء معاينة النظام كأنك الموظف (حمزة) بدور (user)',NULL,NULL,'2026-12-13 08:21:06'),
(9,'roles','update',19,'إنهاء معاينة: حمزة',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','إنهاء وضع المعاينة والعودة لحساب (عبد العزيز فلاته)',NULL,NULL,'2026-12-13 08:21:16'),
(10,'roles','update',7,'صلاحيات دور: موظف مستفيد',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','تحديث مصفوفة الصلاحيات (+41 مضافة / -0 مسحوبة)','{\"_rollback_type\":\"matrix\",\"_role_slug\":\"user\",\"_perms\":[],\"عدد الصلاحيات\":\"0 صلاحية\",\"المسحوبة\":\"لا يوجد\"}','{\"عدد الصلاحيات\":\"41 صلاحية\",\"المضافة\":\"assets.view, assets.create, assets.edit, assets.delete, assets.assign, tickets.view, tickets.create, tickets.edit, tickets.delete, tickets.assign, spare_parts.view, spare_parts.create, spare_parts.edit, spare_parts.delete, spare_parts.adjust, licenses.view, licenses.create, licenses.edit, licenses.delete, licenses.assign, stocktake.view, stocktake.create, stocktake.edit, stocktake.delete, stocktake.complete, import.view, import.create, import.commit, reports.view, reports.export, locations.view, locations.create, locations.edit, locations.delete, users.view, users.create, users.edit, users.delete, settings.view, settings.edit, settings.roles\"}','2026-12-13 08:21:35'),
(11,'roles','update',19,'معاينة بصلاحيات: حمزة',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','بدء معاينة النظام كأنك الموظف (حمزة) بدور (user)',NULL,NULL,'2026-12-13 08:21:45'),
(12,'roles','update',19,'إنهاء معاينة: حمزة',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','إنهاء وضع المعاينة والعودة لحساب (عبد العزيز فلاته)',NULL,NULL,'2026-12-13 08:21:50'),
(13,'roles','update',7,'صلاحيات دور: موظف مستفيد',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','تحديث مصفوفة الصلاحيات (+0 مضافة / -0 مسحوبة)','{\"_rollback_type\":\"matrix\",\"_role_slug\":\"user\",\"_perms\":[],\"عدد الصلاحيات\":\"0 صلاحية\",\"المسحوبة\":\"لا يوجد\"}','{\"عدد الصلاحيات\":\"0 صلاحية\",\"المضافة\":\"لا يوجد\"}','2026-12-13 08:22:06'),
(14,'roles','update',19,'معاينة بصلاحيات: حمزة',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','بدء معاينة النظام كأنك الموظف (حمزة) بدور (user)',NULL,NULL,'2026-12-13 08:22:17'),
(15,'roles','update',19,'إنهاء معاينة: حمزة',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','إنهاء وضع المعاينة والعودة لحساب (عبد العزيز فلاته)',NULL,NULL,'2026-12-13 08:22:26'),
(16,'roles','update',7,'صلاحيات دور: موظف مستفيد',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','تحديث مصفوفة الصلاحيات (+5 مضافة / -0 مسحوبة)','{\"_rollback_type\":\"matrix\",\"_role_slug\":\"user\",\"_perms\":[],\"عدد الصلاحيات\":\"0 صلاحية\",\"المسحوبة\":\"لا يوجد\"}','{\"عدد الصلاحيات\":\"5 صلاحية\",\"المضافة\":\"tickets.view, tickets.create, tickets.edit, tickets.delete, tickets.assign\"}','2026-12-13 08:22:53'),
(17,'roles','update',19,'معاينة بصلاحيات: حمزة',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','بدء معاينة النظام كأنك الموظف (حمزة) بدور (user)',NULL,NULL,'2026-12-13 08:23:00'),
(18,'roles','update',19,'إنهاء معاينة: حمزة',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','إنهاء وضع المعاينة والعودة لحساب (عبد العزيز فلاته)',NULL,NULL,'2026-12-13 08:23:11'),
(19,'tickets','create',0,'تذكرة جديدة: لسللس',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','الأولوية: Medium | الفريق: IT',NULL,NULL,'2026-12-13 10:33:34'),
(20,'users','update',19,'حساب موظف: حمزة',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','الدور والصلاحيات: (فارغ) ➔ (أمين مخزن)','{\"الدور والصلاحيات\":\"فارغ\"}','{\"الدور والصلاحيات\":\"أمين مخزن\"}','2026-12-13 11:08:42'),
(21,'users','update',19,'حساب موظف: حمزة',NULL,NULL,NULL,NULL,NULL,7,'عبد العزيز فلاته','الدور والصلاحيات: (أمين مخزن) ➔ (مسؤول جرد)','{\"الدور والصلاحيات\":\"أمين مخزن\"}','{\"الدور والصلاحيات\":\"مسؤول جرد\"}','2026-12-13 11:17:15');
/*!40000 ALTER TABLE `system_actions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `system_settings`
--

DROP TABLE IF EXISTS `system_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `system_settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_settings`
--

LOCK TABLES `system_settings` WRITE;
/*!40000 ALTER TABLE `system_settings` DISABLE KEYS */;
INSERT INTO `system_settings` VALUES
('notifications_enabled','1','2026-12-13 06:37:06'),
('notify_email_enabled','0','2026-12-13 06:37:06'),
('notify_email_last_sent','','2026-12-13 06:37:06'),
('notify_email_to','','2026-12-13 06:37:06'),
('notify_low_stock','1','2026-12-13 06:37:06'),
('notify_sla','1','2026-12-13 06:37:06'),
('notify_warranty','1','2026-12-13 06:37:06'),
('sla_hours','24','2026-12-13 06:37:06'),
('warranty_days','30','2026-12-13 06:37:06');
/*!40000 ALTER TABLE `system_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ticket_attachments`
--

DROP TABLE IF EXISTS `ticket_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_attachments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_id` int(11) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `original_name` varchar(255) DEFAULT NULL,
  `uploaded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ticket_id` (`ticket_id`),
  KEY `uploaded_by` (`uploaded_by`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ticket_attachments`
--

LOCK TABLES `ticket_attachments` WRITE;
/*!40000 ALTER TABLE `ticket_attachments` DISABLE KEYS */;
INSERT INTO `ticket_attachments` VALUES
(1,8,'uploads/tickets/ticket_8/file_1767970426_0.png','Screenshot 2025-12-24 232106.png',7,'2026-01-09 14:53:46');
/*!40000 ALTER TABLE `ticket_attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ticket_updates`
--

DROP TABLE IF EXISTS `ticket_updates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_updates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `action` varchar(30) NOT NULL DEFAULT 'comment',
  `comment` text DEFAULT NULL,
  `old_status` varchar(30) DEFAULT NULL,
  `new_status` varchar(30) DEFAULT NULL,
  `old_assignee_id` int(11) DEFAULT NULL,
  `new_assignee_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ticket_id` (`ticket_id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ticket_updates`
--

LOCK TABLES `ticket_updates` WRITE;
/*!40000 ALTER TABLE `ticket_updates` DISABLE KEYS */;
INSERT INTO `ticket_updates` VALUES
(1,8,7,'status_change',NULL,'Closed','Resolved',8,8,'2026-01-09 17:44:28'),
(2,8,7,'comment','تم تصعيد التذكرة إلى: network',NULL,'Escalated',NULL,NULL,'2026-01-09 17:44:39'),
(3,9,7,'assign_change',NULL,'Open','Open',10,8,'2026-12-06 14:37:36'),
(4,9,7,'update',NULL,'Open','Open',8,8,'2026-12-06 14:37:55'),
(5,9,7,'comment','تم تصعيد التذكرة إلى: security',NULL,'Escalated',NULL,NULL,'2026-12-06 14:38:14'),
(6,9,7,'assign_change',NULL,'Open','Open',8,7,'2026-12-06 14:38:28'),
(7,9,7,'status_change',NULL,'Open','Closed',7,7,'2026-12-06 14:38:46'),
(8,9,7,'status_change',NULL,'Closed','Resolved',7,7,'2026-12-06 14:38:58'),
(9,9,7,'status_change',NULL,'Resolved','Open',7,7,'2026-12-06 14:39:08'),
(10,7,7,'status_change',NULL,'In Progress','Closed',7,7,'2026-12-06 14:39:16');
/*!40000 ALTER TABLE `ticket_updates` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tickets`
--

DROP TABLE IF EXISTS `tickets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tickets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_no` varchar(20) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `asset_id` int(11) DEFAULT NULL,
  `location_id` int(10) unsigned DEFAULT NULL,
  `subject` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `status` varchar(50) DEFAULT 'Open',
  `priority` varchar(50) DEFAULT 'Medium',
  `category_id` int(10) unsigned DEFAULT NULL,
  `contact_info` varchar(255) DEFAULT NULL,
  `assigned_to` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `closed_at` datetime DEFAULT NULL,
  `team` varchar(50) NOT NULL DEFAULT 'field_it',
  `requested_for_user_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ticket_no` (`ticket_no`),
  KEY `created_by` (`created_by`),
  KEY `asset_id` (`asset_id`),
  KEY `assigned_to` (`assigned_to`),
  KEY `idx_status` (`status`),
  KEY `idx_priority` (`priority`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_assigned_to` (`assigned_to`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_updated_at` (`updated_at`),
  CONSTRAINT `tickets_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tickets_ibfk_2` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tickets_ibfk_3` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tickets`
--

LOCK TABLES `tickets` WRITE;
/*!40000 ALTER TABLE `tickets` DISABLE KEYS */;
INSERT INTO `tickets` VALUES
(10,'TCK-000010',7,NULL,NULL,'تعطل في مبنى الفيصلية','صيانة في معمل 101 الفيصلية','Open','Low',NULL,'580203498',7,'2026-12-13 10:56:41','2026-12-13 10:56:41',NULL,'IT',7),
(11,'TCK-000011',7,NULL,NULL,'لسللس','لسلسسقل','Open','Medium',NULL,'654642313',NULL,'2026-12-13 13:33:34','2026-12-13 13:33:34',NULL,'IT',7);
/*!40000 ALTER TABLE `tickets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_permissions`
--

DROP TABLE IF EXISTS `user_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_permissions` (
  `user_id` int(11) NOT NULL,
  `permission_code` varchar(100) NOT NULL,
  `allowed` tinyint(1) NOT NULL,
  `perm_key` varchar(100) DEFAULT NULL,
  `effect` varchar(10) NOT NULL DEFAULT 'allow',
  `expires_at` datetime DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`user_id`,`permission_code`),
  KEY `fk_up_perm` (`permission_code`),
  CONSTRAINT `fk_up_perm` FOREIGN KEY (`permission_code`) REFERENCES `permissions` (`code`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_permissions`
--

LOCK TABLES `user_permissions` WRITE;
/*!40000 ALTER TABLE `user_permissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(64) NOT NULL DEFAULT 'user',
  `created_at` datetime DEFAULT current_timestamp(),
  `job_title` varchar(100) DEFAULT NULL,
  `department` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `avatar` varchar(255) DEFAULT 'default_avatar.png',
  `lang` varchar(5) DEFAULT 'ar',
  `dark_mode` tinyint(1) DEFAULT 0,
  `name` varchar(100) DEFAULT 'User',
  `manager_id` int(11) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  KEY `fk_user_manager` (`manager_id`),
  CONSTRAINT `fk_user_manager` FOREIGN KEY (`manager_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES
(7,'s','s@s.com','$2y$10$BrR1FzJMvMV.8N6.ag9SeeT8tTjiFWu4WY0WxOcK.icuEbI8nAIC.','super_admin','2025-12-27 18:27:49',NULL,NULL,'','user_7_1767808240.jpg','ar',1,'عبد العزيز فلاته',NULL,1),
(19,'H','H@h.com','$2y$10$0fl8VzEbS5M1puzBbGTME.9m7Yl.hFvJHrVGjsE8RKrp6rebLsB86','stock_auditor','2026-12-13 11:19:14',NULL,NULL,NULL,'default_avatar.png','ar',0,'حمزة',NULL,1);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-13 14:22:44
