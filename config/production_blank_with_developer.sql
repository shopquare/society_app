-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: securegate_v2
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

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
-- Table structure for table `sms_ad_settings`
--

DROP TABLE IF EXISTS `sms_ad_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_ad_settings` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `ads_enabled` tinyint(1) DEFAULT 1,
  `adsense_publisher_id` varchar(100) DEFAULT NULL,
  `adsense_slot_id` varchar(100) DEFAULT NULL,
  `allow_resident_ads` tinyint(1) DEFAULT 1,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ad_settings_society` (`society_id`),
  CONSTRAINT `sms_ad_settings_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_admin_roles`
--

DROP TABLE IF EXISTS `sms_admin_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_admin_roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) DEFAULT NULL,
  `role_slug` varchar(60) NOT NULL,
  `role_name` varchar(80) NOT NULL,
  `base_role_id` int(11) NOT NULL DEFAULT 2,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `description` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admin_role_scope` (`society_id`,`role_slug`),
  KEY `idx_admin_roles_society` (`society_id`,`is_active`),
  CONSTRAINT `sms_admin_roles_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_advertisement_analytics`
--

DROP TABLE IF EXISTS `sms_advertisement_analytics`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_advertisement_analytics` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `advertisement_id` bigint(20) NOT NULL,
  `society_id` int(11) NOT NULL,
  `event_type` enum('impression','click') NOT NULL,
  `placement` varchar(50) DEFAULT NULL,
  `user_id` bigint(20) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ad_analytics_event` (`advertisement_id`,`event_type`,`created_at`),
  KEY `idx_ad_analytics_society` (`society_id`,`created_at`),
  CONSTRAINT `sms_advertisement_analytics_ibfk_1` FOREIGN KEY (`advertisement_id`) REFERENCES `sms_advertisements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_advertisement_analytics_ibfk_2` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_advertisement_packages`
--

DROP TABLE IF EXISTS `sms_advertisement_packages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_advertisement_packages` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `package_name` varchar(100) NOT NULL,
  `duration_days` int(11) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_advertisement_payments`
--

DROP TABLE IF EXISTS `sms_advertisement_payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_advertisement_payments` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `ad_id` bigint(20) NOT NULL,
  `user_id` bigint(20) NOT NULL,
  `package_id` bigint(20) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` enum('UPI_Transfer','Bank_Transfer','Cash','Cheque') NOT NULL,
  `transaction_ref` varchar(100) NOT NULL,
  `payment_status` enum('Pending_Approval','Approved','Rejected') DEFAULT 'Pending_Approval',
  `approved_by` bigint(20) DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ad_payments_lookup` (`society_id`,`payment_status`),
  KEY `ad_id` (`ad_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `sms_advertisement_payments_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_advertisement_payments_ibfk_2` FOREIGN KEY (`ad_id`) REFERENCES `sms_advertisements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_advertisement_payments_ibfk_3` FOREIGN KEY (`user_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_advertisements`
--

DROP TABLE IF EXISTS `sms_advertisements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_advertisements` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) DEFAULT NULL,
  `advertiser_name` varchar(100) NOT NULL,
  `company_name` varchar(100) DEFAULT NULL,
  `company_logo_path` varchar(255) DEFAULT NULL,
  `user_id` bigint(20) DEFAULT NULL,
  `ad_type` enum('Google_AdSense','Custom_Banner','Resident_Paid','Company_Sponsored') NOT NULL DEFAULT 'Company_Sponsored',
  `headline` varchar(150) NOT NULL,
  `body_text` text DEFAULT NULL,
  `banner_image_path` varchar(255) DEFAULT NULL,
  `target_url` varchar(255) DEFAULT NULL,
  `category` varchar(50) DEFAULT 'Food',
  `contact_phone` varchar(25) DEFAULT NULL,
  `offer_badge` varchar(50) DEFAULT NULL,
  `cta_text` varchar(50) DEFAULT 'View Offer',
  `display_locations` varchar(255) DEFAULT 'resident_dashboard,marketplace',
  `target_audience` enum('all','owners','tenants') DEFAULT 'all',
  `target_plan_tier` enum('all','free','paid') NOT NULL DEFAULT 'all',
  `priority` int(11) DEFAULT 5,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `status` enum('Draft','Pending_Approval','Active','Paused','Expired','Rejected') DEFAULT 'Active',
  `impressions_count` int(11) DEFAULT 0,
  `clicks_count` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ads_lookup` (`society_id`,`status`,`start_date`,`end_date`),
  CONSTRAINT `sms_advertisements_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_audit_logs`
--

DROP TABLE IF EXISTS `sms_audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_audit_logs` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `user_id` bigint(20) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `entity_type` varchar(50) NOT NULL,
  `entity_id` bigint(20) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_audit_lookup` (`society_id`,`created_at`),
  CONSTRAINT `sms_audit_logs_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_budgets`
--

DROP TABLE IF EXISTS `sms_budgets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_budgets` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `fiscal_year` varchar(16) NOT NULL,
  `category` varchar(80) NOT NULL,
  `monthly_limit` decimal(12,2) NOT NULL,
  `annual_limit` decimal(12,2) NOT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_by` bigint(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_budget_cat` (`society_id`,`fiscal_year`,`category`),
  CONSTRAINT `sms_budgets_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_buildings`
--

DROP TABLE IF EXISTS `sms_buildings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_buildings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `building_name` varchar(80) NOT NULL,
  `building_code` varchar(20) NOT NULL,
  `total_floors` int(11) NOT NULL DEFAULT 10,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_building_code` (`society_id`,`building_code`),
  KEY `idx_buildings_soc` (`society_id`,`is_active`),
  CONSTRAINT `sms_buildings_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_complaints`
--

DROP TABLE IF EXISTS `sms_complaints`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_complaints` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `resident_id` bigint(20) NOT NULL,
  `category` varchar(50) NOT NULL,
  `description` text NOT NULL,
  `status` enum('Open','In Progress','Resolved') DEFAULT 'Open',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `society_id` (`society_id`),
  KEY `resident_id` (`resident_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_daily_staff`
--

DROP TABLE IF EXISTS `sms_daily_staff`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_daily_staff` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `staff_name` varchar(100) NOT NULL,
  `role` varchar(50) NOT NULL,
  `phone_number` varchar(20) NOT NULL,
  `staff_pass_code` varchar(20) NOT NULL,
  `status` enum('Active','Inactive') DEFAULT 'Active',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `staff_pass_code` (`staff_pass_code`),
  KEY `society_id` (`society_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_delivery_preapprovals`
--

DROP TABLE IF EXISTS `sms_delivery_preapprovals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_delivery_preapprovals` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `resident_id` bigint(20) NOT NULL,
  `unit_number` varchar(20) NOT NULL,
  `company` varchar(50) NOT NULL,
  `instruction` enum('Allow Entry','Leave at Gate / Guard','Leave at Doorstep') NOT NULL DEFAULT 'Leave at Gate / Guard',
  `valid_until` datetime NOT NULL,
  `status` enum('Active','Fulfilled','Cancelled') DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_delivery_lookup` (`society_id`,`unit_number`,`status`,`valid_until`),
  KEY `resident_id` (`resident_id`),
  CONSTRAINT `sms_delivery_preapprovals_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_delivery_preapprovals_ibfk_2` FOREIGN KEY (`resident_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_discussion_comments`
--

DROP TABLE IF EXISTS `sms_discussion_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_discussion_comments` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `discussion_id` bigint(20) NOT NULL,
  `society_id` int(11) NOT NULL,
  `author_id` bigint(20) NOT NULL,
  `parent_id` bigint(20) DEFAULT NULL,
  `comment_text` text NOT NULL,
  `status` enum('Active','Removed') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_comments_disc` (`discussion_id`,`created_at`),
  CONSTRAINT `sms_discussion_comments_ibfk_1` FOREIGN KEY (`discussion_id`) REFERENCES `sms_discussions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_discussion_likes`
--

DROP TABLE IF EXISTS `sms_discussion_likes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_discussion_likes` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `discussion_id` bigint(20) NOT NULL,
  `user_id` bigint(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_disc_like` (`discussion_id`,`user_id`),
  CONSTRAINT `sms_discussion_likes_ibfk_1` FOREIGN KEY (`discussion_id`) REFERENCES `sms_discussions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_discussion_reports`
--

DROP TABLE IF EXISTS `sms_discussion_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_discussion_reports` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `target_type` enum('discussion','comment') NOT NULL DEFAULT 'discussion',
  `target_id` bigint(20) NOT NULL,
  `reporter_id` bigint(20) NOT NULL,
  `reason` varchar(255) NOT NULL,
  `status` enum('Pending','Action_Taken','Dismissed') NOT NULL DEFAULT 'Pending',
  `reviewed_by` bigint(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `society_id` (`society_id`),
  CONSTRAINT `sms_discussion_reports_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_discussion_restrictions`
--

DROP TABLE IF EXISTS `sms_discussion_restrictions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_discussion_restrictions` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `user_id` bigint(20) NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `restricted_until` datetime DEFAULT NULL,
  `created_by` bigint(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_disc_ban` (`society_id`,`user_id`),
  CONSTRAINT `sms_discussion_restrictions_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_discussions`
--

DROP TABLE IF EXISTS `sms_discussions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_discussions` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `author_id` bigint(20) NOT NULL,
  `category` varchar(60) NOT NULL DEFAULT 'General Discussion',
  `title` varchar(180) NOT NULL,
  `content` text NOT NULL,
  `is_pinned` tinyint(1) NOT NULL DEFAULT 0,
  `is_locked` tinyint(1) NOT NULL DEFAULT 0,
  `likes_count` int(11) NOT NULL DEFAULT 0,
  `status` enum('Active','Removed','Hidden') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_disc_society` (`society_id`,`status`,`is_pinned`,`created_at`),
  CONSTRAINT `sms_discussions_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_document_requests`
--

DROP TABLE IF EXISTS `sms_document_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_document_requests` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `resident_id` bigint(20) NOT NULL,
  `unit_number` varchar(20) NOT NULL,
  `request_type` enum('NOC','Address_Proof','Tenant_Verification','Move_In_Out_Approval','Parking_Allotment','Renovation_Permission') NOT NULL,
  `subject` varchar(180) NOT NULL,
  `details` text NOT NULL,
  `supporting_doc_id` bigint(20) DEFAULT NULL,
  `response_doc_id` bigint(20) DEFAULT NULL,
  `status` enum('Pending','Under_Review','Approved','Rejected','Issued') NOT NULL DEFAULT 'Pending',
  `internal_remarks` text DEFAULT NULL,
  `resident_remarks` text DEFAULT NULL,
  `handled_by` bigint(20) DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_docreq_soc_st` (`society_id`,`status`,`resident_id`),
  KEY `resident_id` (`resident_id`),
  CONSTRAINT `sms_document_requests_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_document_requests_ibfk_2` FOREIGN KEY (`resident_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_documents`
--

DROP TABLE IF EXISTS `sms_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_documents` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `title` varchar(180) NOT NULL,
  `category` enum('Society_Rules','AGM_Minutes','Financial_Audit','Tax_Receipt','Flat_KYC','Lease_Agreement','NOC_Certificate','General_Circular') NOT NULL DEFAULT 'Society_Rules',
  `visibility` enum('Public_Members','Committee_Only','Resident_Private') NOT NULL DEFAULT 'Public_Members',
  `owner_user_id` bigint(20) DEFAULT NULL,
  `unit_number` varchar(20) DEFAULT NULL,
  `file_path` varchar(255) NOT NULL,
  `mime_type` varchar(80) NOT NULL DEFAULT 'application/pdf',
  `file_size` int(11) NOT NULL DEFAULT 0,
  `uploaded_by` bigint(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_docs_soc_vis` (`society_id`,`visibility`,`category`),
  CONSTRAINT `sms_documents_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_domestic_staff`
--

DROP TABLE IF EXISTS `sms_domestic_staff`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_domestic_staff` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `staff_name` varchar(100) NOT NULL,
  `staff_type` varchar(50) NOT NULL,
  `phone_number` varchar(20) DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `pass_code` varchar(20) DEFAULT NULL,
  `rating` decimal(2,1) DEFAULT 4.5,
  `is_verified` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_staff_society` (`society_id`,`staff_type`),
  CONSTRAINT `sms_domestic_staff_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_emergency_alerts`
--

DROP TABLE IF EXISTS `sms_emergency_alerts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_emergency_alerts` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `resident_id` bigint(20) NOT NULL,
  `unit_number` varchar(20) NOT NULL,
  `gate_id` int(11) DEFAULT NULL,
  `alert_type` varchar(60) NOT NULL DEFAULT 'General SOS',
  `status` enum('Active','Acknowledged','Responding','Resolved','Cancelled') DEFAULT 'Active',
  `description` text DEFAULT NULL,
  `latitude` decimal(10,8) DEFAULT NULL,
  `longitude` decimal(11,8) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `assigned_to` bigint(20) DEFAULT NULL,
  `resolved_by` bigint(20) DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancellation_reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `acknowledged_by` bigint(20) DEFAULT NULL,
  `acknowledged_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_emergency_society_status` (`society_id`,`status`),
  KEY `resident_id` (`resident_id`),
  CONSTRAINT `sms_emergency_alerts_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_emergency_alerts_ibfk_2` FOREIGN KEY (`resident_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_event_photos`
--

DROP TABLE IF EXISTS `sms_event_photos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_event_photos` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `event_id` bigint(20) NOT NULL,
  `society_id` int(11) NOT NULL,
  `image_path` varchar(255) NOT NULL,
  `caption` varchar(200) DEFAULT NULL,
  `uploaded_by` bigint(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `event_id` (`event_id`),
  CONSTRAINT `sms_event_photos_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `sms_events` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_event_registrations`
--

DROP TABLE IF EXISTS `sms_event_registrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_event_registrations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `event_id` bigint(20) NOT NULL,
  `society_id` int(11) NOT NULL,
  `user_id` bigint(20) NOT NULL,
  `guests_count` int(11) NOT NULL DEFAULT 1,
  `payment_status` enum('Free','Pending','Paid','Refunded') NOT NULL DEFAULT 'Free',
  `payment_ref` varchar(100) DEFAULT NULL,
  `status` enum('Registered','Cancelled') NOT NULL DEFAULT 'Registered',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_event_reg` (`event_id`,`user_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `sms_event_registrations_ibfk_1` FOREIGN KEY (`event_id`) REFERENCES `sms_events` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_event_registrations_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_events`
--

DROP TABLE IF EXISTS `sms_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_events` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `created_by` bigint(20) NOT NULL,
  `title` varchar(180) NOT NULL,
  `category` varchar(60) NOT NULL DEFAULT 'Community Gatherings',
  `description` text DEFAULT NULL,
  `poster_path` varchar(255) DEFAULT NULL,
  `event_location` varchar(150) NOT NULL,
  `start_datetime` datetime NOT NULL,
  `end_datetime` datetime NOT NULL,
  `registration_required` tinyint(1) NOT NULL DEFAULT 1,
  `max_participants` int(11) NOT NULL DEFAULT 100,
  `is_paid` tinyint(1) NOT NULL DEFAULT 0,
  `registration_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('Upcoming','Completed','Cancelled') NOT NULL DEFAULT 'Upcoming',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_events_society` (`society_id`,`status`,`start_datetime`),
  CONSTRAINT `sms_events_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_facility_blocked_dates`
--

DROP TABLE IF EXISTS `sms_facility_blocked_dates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_facility_blocked_dates` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `facility_id` bigint(20) NOT NULL,
  `blocked_date` date NOT NULL,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `reason` varchar(200) NOT NULL DEFAULT 'Maintenance Closure',
  `blocked_by` bigint(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_blocked_lookup` (`society_id`,`facility_id`,`blocked_date`),
  KEY `facility_id` (`facility_id`),
  CONSTRAINT `sms_facility_blocked_dates_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_facility_blocked_dates_ibfk_2` FOREIGN KEY (`facility_id`) REFERENCES `sms_society_facilities` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_facility_bookings`
--

DROP TABLE IF EXISTS `sms_facility_bookings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_facility_bookings` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `facility_id` bigint(20) NOT NULL,
  `resident_id` bigint(20) NOT NULL,
  `booking_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `status` enum('Pending_Approval','Confirmed','Rejected','Cancelled','Completed') NOT NULL DEFAULT 'Confirmed',
  `notes` varchar(255) DEFAULT NULL,
  `booking_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_status` enum('Free','Pending','Paid','Refunded') NOT NULL DEFAULT 'Free',
  `payment_ref` varchar(100) DEFAULT NULL,
  `refund_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `approved_by` bigint(20) DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancellation_reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_bookings_lookup` (`society_id`,`facility_id`,`booking_date`),
  KEY `facility_id` (`facility_id`),
  KEY `resident_id` (`resident_id`),
  CONSTRAINT `sms_facility_bookings_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_facility_bookings_ibfk_2` FOREIGN KEY (`facility_id`) REFERENCES `sms_society_facilities` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_facility_bookings_ibfk_3` FOREIGN KEY (`resident_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_family_members`
--

DROP TABLE IF EXISTS `sms_family_members`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_family_members` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `resident_id` bigint(20) NOT NULL,
  `unit_number` varchar(20) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `relation` varchar(50) NOT NULL,
  `phone_number` varchar(20) DEFAULT NULL,
  `is_emergency_contact` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_family_resident` (`society_id`,`resident_id`),
  KEY `resident_id` (`resident_id`),
  CONSTRAINT `sms_family_members_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_family_members_ibfk_2` FOREIGN KEY (`resident_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_gate_assignments`
--

DROP TABLE IF EXISTS `sms_gate_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_gate_assignments` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `gate_id` int(11) NOT NULL,
  `guard_id` bigint(20) NOT NULL,
  `shift_name` enum('Morning','Afternoon','Night') NOT NULL DEFAULT 'Morning',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `assigned_by` bigint(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_guard_gate_shift` (`gate_id`,`guard_id`,`shift_name`),
  KEY `idx_gate_assign_guard` (`society_id`,`guard_id`,`is_active`),
  KEY `guard_id` (`guard_id`),
  CONSTRAINT `sms_gate_assignments_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_gate_assignments_ibfk_2` FOREIGN KEY (`gate_id`) REFERENCES `sms_gates` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_gate_assignments_ibfk_3` FOREIGN KEY (`guard_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_gate_handovers`
--

DROP TABLE IF EXISTS `sms_gate_handovers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_gate_handovers` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `gate_id` int(11) NOT NULL,
  `outgoing_guard_id` bigint(20) DEFAULT NULL,
  `incoming_guard_id` bigint(20) DEFAULT NULL,
  `shift_name` enum('Morning','Afternoon','Night') NOT NULL DEFAULT 'Morning',
  `handover_type` enum('Normal','Emergency') NOT NULL DEFAULT 'Normal',
  `pending_visitors_count` int(11) NOT NULL DEFAULT 0,
  `pending_parcels_count` int(11) NOT NULL DEFAULT 0,
  `unresolved_incidents_count` int(11) NOT NULL DEFAULT 0,
  `shift_notes` text DEFAULT NULL,
  `suspicious_activity_notes` text DEFAULT NULL,
  `equipment_issues` text DEFAULT NULL,
  `next_guard_instructions` text DEFAULT NULL,
  `discrepancy_notes` text DEFAULT NULL,
  `status` enum('Pending_Ack','Acknowledged','Discrepancy_Reported') NOT NULL DEFAULT 'Pending_Ack',
  `started_at` datetime NOT NULL,
  `acknowledged_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_handovers_gate` (`society_id`,`gate_id`,`status`,`started_at`),
  KEY `gate_id` (`gate_id`),
  CONSTRAINT `sms_gate_handovers_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_gate_handovers_ibfk_2` FOREIGN KEY (`gate_id`) REFERENCES `sms_gates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_gate_incidents`
--

DROP TABLE IF EXISTS `sms_gate_incidents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_gate_incidents` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `gate_id` int(11) NOT NULL,
  `handover_id` bigint(20) DEFAULT NULL,
  `reported_by_guard_id` bigint(20) NOT NULL,
  `incident_type` varchar(60) NOT NULL,
  `severity` enum('Low','Medium','High','Critical') NOT NULL DEFAULT 'Medium',
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `status` enum('Open','Investigating','Resolved') NOT NULL DEFAULT 'Open',
  `resolved_by` bigint(20) DEFAULT NULL,
  `resolution_notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_incidents_society` (`society_id`,`status`,`created_at`),
  KEY `idx_incidents_gate` (`society_id`,`gate_id`,`status`),
  KEY `gate_id` (`gate_id`),
  CONSTRAINT `sms_gate_incidents_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_gate_incidents_ibfk_2` FOREIGN KEY (`gate_id`) REFERENCES `sms_gates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_gate_parcels`
--

DROP TABLE IF EXISTS `sms_gate_parcels`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_gate_parcels` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `resident_id` bigint(20) NOT NULL,
  `unit_number` varchar(20) NOT NULL,
  `courier_company` varchar(50) NOT NULL,
  `recipient_name` varchar(100) DEFAULT NULL,
  `received_by_guard_id` bigint(20) NOT NULL,
  `gate_id` int(11) DEFAULT NULL,
  `status` enum('At Gate','Collected') DEFAULT 'At Gate',
  `received_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `collected_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_parcels_unit_status` (`society_id`,`unit_number`,`status`),
  KEY `resident_id` (`resident_id`),
  KEY `received_by_guard_id` (`received_by_guard_id`),
  CONSTRAINT `sms_gate_parcels_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_gate_parcels_ibfk_2` FOREIGN KEY (`resident_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_gate_parcels_ibfk_3` FOREIGN KEY (`received_by_guard_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_gates`
--

DROP TABLE IF EXISTS `sms_gates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_gates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `gate_name` varchar(80) NOT NULL,
  `gate_type` enum('Main','Back','Tower','Service','Pedestrian','Parking','Delivery') NOT NULL DEFAULT 'Main',
  `building_id` int(11) DEFAULT NULL,
  `open_time` time NOT NULL DEFAULT '00:00:00',
  `close_time` time NOT NULL DEFAULT '23:59:59',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_society_gate_name` (`society_id`,`gate_name`),
  KEY `idx_gates_society` (`society_id`,`is_active`),
  CONSTRAINT `sms_gates_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_invoices`
--

DROP TABLE IF EXISTS `sms_invoices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_invoices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_number` varchar(40) DEFAULT NULL,
  `society_id` int(11) NOT NULL,
  `resident_id` bigint(20) NOT NULL,
  `unit_number` varchar(20) DEFAULT NULL,
  `title` varchar(100) NOT NULL,
  `base_amount` decimal(10,2) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `penalty_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `balance_amount` decimal(10,2) DEFAULT NULL,
  `rule_id` bigint(20) DEFAULT NULL,
  `due_date` date NOT NULL,
  `status` enum('Unpaid','Partially_Paid','Paid','Overdue','Refunded') NOT NULL DEFAULT 'Unpaid',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `society_id` (`society_id`),
  KEY `resident_id` (`resident_id`),
  KEY `idx_invoices_soc_due` (`society_id`,`due_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_lost_found`
--

DROP TABLE IF EXISTS `sms_lost_found`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_lost_found` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `reported_by` bigint(20) NOT NULL,
  `report_type` enum('Lost','Found') NOT NULL,
  `item_name` varchar(150) NOT NULL,
  `category` varchar(60) NOT NULL DEFAULT 'Personal Item',
  `description` text NOT NULL,
  `event_date` date NOT NULL,
  `location` varchar(150) NOT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `custody_status` varchar(120) DEFAULT 'With Finder / Security Desk',
  `contact_preference` enum('Society_Desk','In_App_Claim') NOT NULL DEFAULT 'In_App_Claim',
  `status` enum('New','Under Review','Claimed','Returned','Closed') NOT NULL DEFAULT 'New',
  `reviewed_by` bigint(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_lf_society` (`society_id`,`status`,`created_at`),
  CONSTRAINT `sms_lost_found_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_lost_found_claims`
--

DROP TABLE IF EXISTS `sms_lost_found_claims`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_lost_found_claims` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `item_id` bigint(20) NOT NULL,
  `society_id` int(11) NOT NULL,
  `claimant_id` bigint(20) NOT NULL,
  `proof_details` text NOT NULL,
  `status` enum('Pending','Verified','Rejected') NOT NULL DEFAULT 'Pending',
  `verified_by` bigint(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `item_id` (`item_id`),
  KEY `claimant_id` (`claimant_id`),
  CONSTRAINT `sms_lost_found_claims_ibfk_1` FOREIGN KEY (`item_id`) REFERENCES `sms_lost_found` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_lost_found_claims_ibfk_2` FOREIGN KEY (`claimant_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_maintenance_rules`
--

DROP TABLE IF EXISTS `sms_maintenance_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_maintenance_rules` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `rule_name` varchar(120) NOT NULL,
  `flat_type` varchar(30) DEFAULT NULL,
  `base_amount` decimal(10,2) NOT NULL,
  `generation_day` tinyint(4) NOT NULL DEFAULT 1,
  `due_days` tinyint(4) NOT NULL DEFAULT 10,
  `penalty_type` enum('None','Fixed','Percentage') NOT NULL DEFAULT 'Fixed',
  `penalty_frequency` enum('One_Time','Monthly') NOT NULL DEFAULT 'One_Time',
  `penalty_value` decimal(10,2) NOT NULL DEFAULT 0.00,
  `grace_days` int(11) NOT NULL DEFAULT 5,
  `max_penalty` decimal(10,2) NOT NULL DEFAULT 2000.00,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_maint_rules_soc` (`society_id`,`is_active`),
  CONSTRAINT `sms_maintenance_rules_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_marketplace_images`
--

DROP TABLE IF EXISTS `sms_marketplace_images`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_marketplace_images` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `listing_id` bigint(20) NOT NULL,
  `image_path` varchar(255) NOT NULL,
  `is_primary` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_mkt_images_listing` (`listing_id`),
  CONSTRAINT `sms_marketplace_images_ibfk_1` FOREIGN KEY (`listing_id`) REFERENCES `sms_marketplace_listings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_marketplace_listings`
--

DROP TABLE IF EXISTS `sms_marketplace_listings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_marketplace_listings` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `seller_id` bigint(20) NOT NULL,
  `unit_number` varchar(20) NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `category` varchar(50) NOT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `item_condition` enum('New','Like New','Good','Used') NOT NULL DEFAULT 'Good',
  `contact_preference` enum('Phone','WhatsApp','In-Person') NOT NULL DEFAULT 'Phone',
  `contact_number` varchar(20) DEFAULT NULL,
  `status` enum('Active','Sold','Archived') DEFAULT 'Active',
  `views_count` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mkt_society_status` (`society_id`,`status`,`category`),
  KEY `idx_mkt_seller` (`seller_id`,`created_at`),
  CONSTRAINT `sms_marketplace_listings_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_marketplace_listings_ibfk_2` FOREIGN KEY (`seller_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_marketplace_reports`
--

DROP TABLE IF EXISTS `sms_marketplace_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_marketplace_reports` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `listing_id` bigint(20) NOT NULL,
  `reporter_id` bigint(20) NOT NULL,
  `reason` varchar(255) NOT NULL,
  `status` enum('Pending','Reviewed','Dismissed') DEFAULT 'Pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_reports_lookup` (`society_id`,`status`),
  KEY `listing_id` (`listing_id`),
  KEY `reporter_id` (`reporter_id`),
  CONSTRAINT `sms_marketplace_reports_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_marketplace_reports_ibfk_2` FOREIGN KEY (`listing_id`) REFERENCES `sms_marketplace_listings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_marketplace_reports_ibfk_3` FOREIGN KEY (`reporter_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_marketplace_saved`
--

DROP TABLE IF EXISTS `sms_marketplace_saved`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_marketplace_saved` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) NOT NULL,
  `listing_id` bigint(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_saved` (`user_id`,`listing_id`),
  KEY `listing_id` (`listing_id`),
  CONSTRAINT `sms_marketplace_saved_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_marketplace_saved_ibfk_2` FOREIGN KEY (`listing_id`) REFERENCES `sms_marketplace_listings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_notice_views`
--

DROP TABLE IF EXISTS `sms_notice_views`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_notice_views` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `notice_id` int(11) NOT NULL,
  `user_id` bigint(20) NOT NULL,
  `viewed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notice_view` (`notice_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_notices`
--

DROP TABLE IF EXISTS `sms_notices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_notices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `created_by` bigint(20) NOT NULL,
  `title` varchar(150) NOT NULL,
  `content` text NOT NULL,
  `category` varchar(50) NOT NULL DEFAULT 'General',
  `is_important` tinyint(1) NOT NULL DEFAULT 0,
  `is_pinned` tinyint(1) NOT NULL DEFAULT 0,
  `target_building_id` int(11) DEFAULT NULL,
  `scheduled_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `attachment_path` varchar(255) DEFAULT NULL,
  `attachment_type` varchar(30) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `society_id` (`society_id`),
  KEY `created_by` (`created_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_notification_deliveries`
--

DROP TABLE IF EXISTS `sms_notification_deliveries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_notification_deliveries` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `notification_id` int(11) NOT NULL,
  `society_id` int(11) DEFAULT NULL,
  `user_id` bigint(20) NOT NULL,
  `channel` enum('in_app','web_push','android','whatsapp','sms','email') NOT NULL,
  `priority` enum('Critical','High','Normal','Low') NOT NULL DEFAULT 'Normal',
  `status` enum('Pending','Sent','Failed','Skipped') NOT NULL DEFAULT 'Pending',
  `attempts` int(11) NOT NULL DEFAULT 0,
  `max_attempts` int(11) NOT NULL DEFAULT 3,
  `provider_response` varchar(255) DEFAULT NULL,
  `scheduled_at` datetime DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_delivery_queue` (`status`,`channel`,`scheduled_at`),
  KEY `idx_delivery_notif` (`notification_id`),
  CONSTRAINT `sms_notification_deliveries_ibfk_1` FOREIGN KEY (`notification_id`) REFERENCES `sms_notifications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_notification_preferences`
--

DROP TABLE IF EXISTS `sms_notification_preferences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_notification_preferences` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) NOT NULL,
  `category` varchar(50) NOT NULL,
  `in_app_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `push_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `email_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `whatsapp_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `sms_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notif_pref` (`user_id`,`category`),
  CONSTRAINT `sms_notification_preferences_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_notifications`
--

DROP TABLE IF EXISTS `sms_notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) DEFAULT NULL,
  `user_id` bigint(20) NOT NULL,
  `category` varchar(50) NOT NULL DEFAULT 'general',
  `priority` enum('Critical','High','Normal','Low') NOT NULL DEFAULT 'Normal',
  `channel` varchar(30) NOT NULL DEFAULT 'in_app',
  `title` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `action_url` varchar(255) DEFAULT NULL,
  `reference_type` varchar(50) DEFAULT NULL,
  `reference_id` bigint(20) DEFAULT NULL,
  `idempotency_key` varchar(100) DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notif_idempotency` (`user_id`,`idempotency_key`),
  KEY `user_id` (`user_id`),
  KEY `idx_notif_user_read` (`user_id`,`is_read`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_payments`
--

DROP TABLE IF EXISTS `sms_payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_payments` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `invoice_id` int(11) DEFAULT NULL,
  `resident_id` bigint(20) NOT NULL,
  `unit_number` varchar(20) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` enum('UPI','Gateway','Bank_Transfer','Cash','Cheque') NOT NULL DEFAULT 'UPI',
  `transaction_id` varchar(100) NOT NULL,
  `receipt_number` varchar(50) NOT NULL,
  `is_advance` tinyint(1) NOT NULL DEFAULT 0,
  `is_refund` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('Pending','Completed','Refunded','Reconciled','Failed') NOT NULL DEFAULT 'Completed',
  `reconciled_by` bigint(20) DEFAULT NULL,
  `reconciled_at` datetime DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `payment_date` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_payments_soc_res` (`society_id`,`resident_id`,`payment_date`),
  KEY `idx_payments_inv` (`invoice_id`),
  CONSTRAINT `sms_payments_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_permissions`
--

DROP TABLE IF EXISTS `sms_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `perm_key` varchar(80) NOT NULL,
  `module_name` varchar(60) NOT NULL,
  `description` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `perm_key` (`perm_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_persistent_tokens`
--

DROP TABLE IF EXISTS `sms_persistent_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_persistent_tokens` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `idx_token_lookup` (`token_hash`,`expires_at`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `sms_persistent_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_platform_tickets`
--

DROP TABLE IF EXISTS `sms_platform_tickets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_platform_tickets` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `created_by` bigint(20) NOT NULL,
  `subject` varchar(180) NOT NULL,
  `category` enum('Billing','Technical','Feature_Request','Onboarding','Compliance') NOT NULL DEFAULT 'Technical',
  `priority` enum('Low','Normal','High','Urgent') NOT NULL DEFAULT 'Normal',
  `description` text NOT NULL,
  `status` enum('Open','In_Progress','Resolved','Closed') NOT NULL DEFAULT 'Open',
  `platform_response` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ptkt_soc` (`society_id`,`status`),
  CONSTRAINT `sms_platform_tickets_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_poll_options`
--

DROP TABLE IF EXISTS `sms_poll_options`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_poll_options` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `poll_id` bigint(20) NOT NULL,
  `option_text` varchar(200) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `poll_id` (`poll_id`),
  CONSTRAINT `sms_poll_options_ibfk_1` FOREIGN KEY (`poll_id`) REFERENCES `sms_polls` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_poll_voters`
--

DROP TABLE IF EXISTS `sms_poll_voters`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_poll_voters` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `poll_id` bigint(20) NOT NULL,
  `society_id` int(11) NOT NULL,
  `user_id` bigint(20) NOT NULL,
  `voted_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_poll_voter` (`poll_id`,`user_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `sms_poll_voters_ibfk_1` FOREIGN KEY (`poll_id`) REFERENCES `sms_polls` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_poll_voters_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_poll_votes`
--

DROP TABLE IF EXISTS `sms_poll_votes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_poll_votes` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `poll_id` bigint(20) NOT NULL,
  `option_id` bigint(20) NOT NULL,
  `user_id` bigint(20) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_votes_poll_opt` (`poll_id`,`option_id`),
  KEY `option_id` (`option_id`),
  CONSTRAINT `sms_poll_votes_ibfk_1` FOREIGN KEY (`poll_id`) REFERENCES `sms_polls` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_poll_votes_ibfk_2` FOREIGN KEY (`option_id`) REFERENCES `sms_poll_options` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_polls`
--

DROP TABLE IF EXISTS `sms_polls`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_polls` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `created_by` bigint(20) NOT NULL,
  `title` varchar(180) NOT NULL,
  `description` text DEFAULT NULL,
  `poll_type` enum('General Survey','Society Improvement','Facility Preference','Festival Planning','Society Election','Committee Decision') NOT NULL DEFAULT 'General Survey',
  `eligible_voters` enum('all','owners','tenants') NOT NULL DEFAULT 'all',
  `is_anonymous` tinyint(1) NOT NULL DEFAULT 1,
  `results_visibility` enum('Immediate','After_Close','Admin_Only') NOT NULL DEFAULT 'Immediate',
  `is_governance_certified` tinyint(1) NOT NULL DEFAULT 0,
  `start_at` datetime NOT NULL,
  `end_at` datetime NOT NULL,
  `status` enum('Draft','Active','Closed') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_polls_society` (`society_id`,`status`,`end_at`),
  CONSTRAINT `sms_polls_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_resident_privacy_settings`
--

DROP TABLE IF EXISTS `sms_resident_privacy_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_resident_privacy_settings` (
  `user_id` bigint(20) NOT NULL,
  `society_id` int(11) NOT NULL,
  `show_in_directory` tinyint(1) NOT NULL DEFAULT 1,
  `show_phone` tinyint(1) NOT NULL DEFAULT 0,
  `show_email` tinyint(1) NOT NULL DEFAULT 0,
  `show_family` tinyint(1) NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  CONSTRAINT `sms_resident_privacy_settings_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_resident_staff_mapping`
--

DROP TABLE IF EXISTS `sms_resident_staff_mapping`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_resident_staff_mapping` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `resident_id` bigint(20) NOT NULL,
  `staff_id` bigint(20) NOT NULL,
  `unit_number` varchar(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_resident_staff` (`resident_id`,`staff_id`),
  KEY `society_id` (`society_id`),
  KEY `staff_id` (`staff_id`),
  CONSTRAINT `sms_resident_staff_mapping_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_resident_staff_mapping_ibfk_2` FOREIGN KEY (`resident_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_resident_staff_mapping_ibfk_3` FOREIGN KEY (`staff_id`) REFERENCES `sms_domestic_staff` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_role_permissions`
--

DROP TABLE IF EXISTS `sms_role_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_role_permissions` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `admin_role_id` int(11) NOT NULL,
  `permission_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_role_perm` (`admin_role_id`,`permission_id`),
  KEY `permission_id` (`permission_id`),
  CONSTRAINT `sms_role_permissions_ibfk_1` FOREIGN KEY (`admin_role_id`) REFERENCES `sms_admin_roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_role_permissions_ibfk_2` FOREIGN KEY (`permission_id`) REFERENCES `sms_permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_roles`
--

DROP TABLE IF EXISTS `sms_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role_name` varchar(50) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `role_name` (`role_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_saas_invoices`
--

DROP TABLE IF EXISTS `sms_saas_invoices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_saas_invoices` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `invoice_number` varchar(40) NOT NULL,
  `society_id` int(11) NOT NULL,
  `plan_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `billing_period` varchar(50) NOT NULL,
  `status` enum('Unpaid','Paid','Waived') NOT NULL DEFAULT 'Unpaid',
  `paid_at` datetime DEFAULT NULL,
  `payment_ref` varchar(120) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoice_number` (`invoice_number`),
  KEY `idx_saas_inv` (`society_id`,`status`),
  CONSTRAINT `sms_saas_invoices_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_schema_versions`
--

DROP TABLE IF EXISTS `sms_schema_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_schema_versions` (
  `version_key` varchar(64) NOT NULL,
  `applied_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`version_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_service_categories`
--

DROP TABLE IF EXISTS `sms_service_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_service_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `icon` varchar(20) NOT NULL DEFAULT '?',
  `display_order` int(11) NOT NULL DEFAULT 1,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_service_favorites`
--

DROP TABLE IF EXISTS `sms_service_favorites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_service_favorites` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `provider_id` bigint(20) NOT NULL,
  `resident_id` bigint(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_svc_fav` (`provider_id`,`resident_id`),
  KEY `resident_id` (`resident_id`),
  CONSTRAINT `sms_service_favorites_ibfk_1` FOREIGN KEY (`provider_id`) REFERENCES `sms_service_providers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_service_favorites_ibfk_2` FOREIGN KEY (`resident_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_service_providers`
--

DROP TABLE IF EXISTS `sms_service_providers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_service_providers` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `submitted_by` bigint(20) NOT NULL,
  `business_name` varchar(150) NOT NULL,
  `contact_person` varchar(120) DEFAULT NULL,
  `phone_number` varchar(20) NOT NULL,
  `whatsapp_number` varchar(20) DEFAULT NULL,
  `service_area` varchar(150) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `timing_hours` varchar(100) DEFAULT '8:00 AM - 8:00 PM',
  `is_emergency_service` tinyint(1) NOT NULL DEFAULT 0,
  `is_verified` tinyint(1) NOT NULL DEFAULT 0,
  `is_featured` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `approval_status` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `verified_by` bigint(20) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `avg_rating` decimal(3,2) NOT NULL DEFAULT 0.00,
  `review_count` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_svc_prov` (`society_id`,`approval_status`,`is_active`,`category_id`),
  KEY `category_id` (`category_id`),
  CONSTRAINT `sms_service_providers_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_service_providers_ibfk_2` FOREIGN KEY (`category_id`) REFERENCES `sms_service_categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_service_reports`
--

DROP TABLE IF EXISTS `sms_service_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_service_reports` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `provider_id` bigint(20) NOT NULL,
  `society_id` int(11) NOT NULL,
  `reported_by` bigint(20) NOT NULL,
  `reason` varchar(200) NOT NULL,
  `details` text DEFAULT NULL,
  `status` enum('Open','Reviewed','Resolved','Dismissed') NOT NULL DEFAULT 'Open',
  `reviewed_by` bigint(20) DEFAULT NULL,
  `resolution_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_svc_rep` (`society_id`,`status`),
  KEY `provider_id` (`provider_id`),
  CONSTRAINT `sms_service_reports_ibfk_1` FOREIGN KEY (`provider_id`) REFERENCES `sms_service_providers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_service_reviews`
--

DROP TABLE IF EXISTS `sms_service_reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_service_reviews` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `provider_id` bigint(20) NOT NULL,
  `society_id` int(11) NOT NULL,
  `resident_id` bigint(20) NOT NULL,
  `rating` tinyint(4) NOT NULL,
  `review_text` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_svc_review` (`provider_id`,`resident_id`),
  KEY `resident_id` (`resident_id`),
  CONSTRAINT `sms_service_reviews_ibfk_1` FOREIGN KEY (`provider_id`) REFERENCES `sms_service_providers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_service_reviews_ibfk_2` FOREIGN KEY (`resident_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_societies`
--

DROP TABLE IF EXISTS `sms_societies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_societies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `society_name` varchar(150) NOT NULL,
  `society_code` varchar(20) NOT NULL,
  `address` text DEFAULT NULL,
  `city` varchar(50) DEFAULT NULL,
  `state` varchar(50) NOT NULL,
  `zip_code` varchar(20) NOT NULL,
  `status` enum('Active','Grace_Period','Suspended','Trial') NOT NULL DEFAULT 'Active',
  `trial_ends_at` datetime DEFAULT NULL,
  `onboarding_notes` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `society_code` (`society_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_society_expenses`
--

DROP TABLE IF EXISTS `sms_society_expenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_society_expenses` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `category` varchar(80) NOT NULL,
  `title` varchar(150) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `expense_date` date NOT NULL,
  `vendor_id` bigint(20) DEFAULT NULL,
  `voucher_path` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `recorded_by` bigint(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_expense_soc_dt` (`society_id`,`expense_date`,`category`),
  CONSTRAINT `sms_society_expenses_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_society_facilities`
--

DROP TABLE IF EXISTS `sms_society_facilities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_society_facilities` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `facility_name` varchar(100) NOT NULL,
  `facility_type` varchar(50) NOT NULL DEFAULT 'Clubhouse',
  `description` text DEFAULT NULL,
  `image_path` varchar(255) DEFAULT NULL,
  `location` varchar(100) DEFAULT NULL,
  `capacity` int(11) DEFAULT 20,
  `booking_cost_per_slot` decimal(10,2) NOT NULL DEFAULT 0.00,
  `open_time` time DEFAULT '06:00:00',
  `close_time` time DEFAULT '22:00:00',
  `available_days` varchar(60) NOT NULL DEFAULT 'Mon,Tue,Wed,Thu,Fri,Sat,Sun',
  `slot_duration_mins` int(11) NOT NULL DEFAULT 60,
  `min_booking_hours` decimal(4,1) NOT NULL DEFAULT 1.0,
  `max_booking_hours` decimal(4,1) NOT NULL DEFAULT 4.0,
  `max_bookings_per_unit_month` int(11) NOT NULL DEFAULT 4,
  `requires_approval` tinyint(1) NOT NULL DEFAULT 0,
  `cancellation_hours_cutoff` int(11) NOT NULL DEFAULT 24,
  `refund_policy_pct` int(11) NOT NULL DEFAULT 100,
  `rules` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_facilities_society` (`society_id`,`is_active`),
  CONSTRAINT `sms_society_facilities_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_society_income`
--

DROP TABLE IF EXISTS `sms_society_income`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_society_income` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `category` varchar(80) NOT NULL,
  `title` varchar(150) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `income_date` date NOT NULL,
  `reference_no` varchar(80) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `recorded_by` bigint(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_income_soc_dt` (`society_id`,`income_date`),
  CONSTRAINT `sms_society_income_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_society_subscriptions`
--

DROP TABLE IF EXISTS `sms_society_subscriptions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_society_subscriptions` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `plan_id` int(11) NOT NULL,
  `billing_cycle` enum('Monthly','Annual','Lifetime') NOT NULL DEFAULT 'Monthly',
  `status` enum('Active','Trial','Grace_Period','Expired','Cancelled') NOT NULL DEFAULT 'Active',
  `starts_at` datetime NOT NULL,
  `expires_at` datetime DEFAULT NULL,
  `grace_until` datetime DEFAULT NULL,
  `auto_renew` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_soc_sub` (`society_id`),
  KEY `plan_id` (`plan_id`),
  CONSTRAINT `sms_society_subscriptions_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_society_subscriptions_ibfk_2` FOREIGN KEY (`plan_id`) REFERENCES `sms_subscription_plans` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_staff_attendance`
--

DROP TABLE IF EXISTS `sms_staff_attendance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_staff_attendance` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `staff_type` enum('Guard','Daily_Staff','Society_Staff') NOT NULL DEFAULT 'Guard',
  `staff_id` bigint(20) NOT NULL,
  `staff_name` varchar(120) NOT NULL,
  `gate_id` bigint(20) DEFAULT NULL,
  `shift_name` varchar(40) NOT NULL DEFAULT 'Day Shift',
  `status` enum('On_Duty','Checked_Out','Absent') NOT NULL DEFAULT 'On_Duty',
  `check_in_at` datetime NOT NULL,
  `check_out_at` datetime DEFAULT NULL,
  `recorded_by` bigint(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_att_soc_date` (`society_id`,`check_in_at`),
  CONSTRAINT `sms_staff_attendance_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_subscription_plans`
--

DROP TABLE IF EXISTS `sms_subscription_plans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_subscription_plans` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `plan_slug` varchar(40) NOT NULL,
  `plan_name` varchar(80) NOT NULL,
  `monthly_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `annual_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `max_flats` int(11) NOT NULL DEFAULT 50,
  `max_guards` int(11) NOT NULL DEFAULT 2,
  `max_gates` int(11) NOT NULL DEFAULT 1,
  `features_json` text NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `plan_slug` (`plan_slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_suggestions`
--

DROP TABLE IF EXISTS `sms_suggestions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_suggestions` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `resident_id` bigint(20) NOT NULL,
  `category` varchar(60) NOT NULL DEFAULT 'Society Improvement',
  `title` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `attachment_path` varchar(255) DEFAULT NULL,
  `is_anonymous` tinyint(1) NOT NULL DEFAULT 0,
  `assigned_to` bigint(20) DEFAULT NULL,
  `internal_notes` text DEFAULT NULL,
  `admin_response` text DEFAULT NULL,
  `status` enum('Submitted','Under Review','Approved','In Progress','Implemented','Rejected') NOT NULL DEFAULT 'Submitted',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_sugg_society` (`society_id`,`status`,`created_at`),
  CONSTRAINT `sms_suggestions_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_units`
--

DROP TABLE IF EXISTS `sms_units`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_units` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `building_id` int(11) NOT NULL,
  `unit_number` varchar(30) NOT NULL,
  `floor_number` int(11) NOT NULL DEFAULT 1,
  `flat_type` enum('1BHK','2BHK','3BHK','4BHK','Penthouse','Studio','Villa','Commercial') NOT NULL DEFAULT '2BHK',
  `area_sqft` int(11) NOT NULL DEFAULT 1100,
  `status` enum('Occupied','Vacant','Maintenance') NOT NULL DEFAULT 'Occupied',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_society_unit_number` (`society_id`,`unit_number`),
  KEY `idx_units_building` (`society_id`,`building_id`,`flat_type`),
  KEY `building_id` (`building_id`),
  CONSTRAINT `sms_units_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_units_ibfk_2` FOREIGN KEY (`building_id`) REFERENCES `sms_buildings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_user_admin_roles`
--

DROP TABLE IF EXISTS `sms_user_admin_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_user_admin_roles` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) NOT NULL,
  `society_id` int(11) NOT NULL,
  `admin_role_id` int(11) NOT NULL,
  `assigned_by` bigint(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `idx_user_admin_role_soc` (`society_id`,`admin_role_id`),
  KEY `admin_role_id` (`admin_role_id`),
  CONSTRAINT `sms_user_admin_roles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_user_admin_roles_ibfk_2` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_user_admin_roles_ibfk_3` FOREIGN KEY (`admin_role_id`) REFERENCES `sms_admin_roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_user_profiles`
--

DROP TABLE IF EXISTS `sms_user_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_user_profiles` (
  `user_id` bigint(20) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `phone_number` varchar(20) DEFAULT NULL,
  `emergency_contact` varchar(20) DEFAULT NULL,
  `government_id_type` varchar(50) DEFAULT NULL,
  `government_id_hash` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `phone_number` (`phone_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_user_push_subscriptions`
--

DROP TABLE IF EXISTS `sms_user_push_subscriptions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_user_push_subscriptions` (
  `user_id` bigint(20) NOT NULL,
  `subscription` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`subscription`)),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  CONSTRAINT `sms_user_push_subscriptions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_user_units`
--

DROP TABLE IF EXISTS `sms_user_units`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_user_units` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `user_id` bigint(20) NOT NULL,
  `unit_number` varchar(20) NOT NULL,
  `occupancy_type` enum('owner','tenant') NOT NULL,
  `move_in_date` date NOT NULL,
  `move_out_date` date DEFAULT NULL,
  `is_current_occupant` tinyint(1) DEFAULT 1,
  `verification_status` enum('Pending','Verified','Expired','Moved_Out') NOT NULL DEFAULT 'Verified',
  `lease_end_date` date DEFAULT NULL,
  `kyc_notes` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `idx_society_unit` (`society_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_users`
--

DROP TABLE IF EXISTS `sms_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_users` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) DEFAULT NULL,
  `email` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role_id` int(11) NOT NULL,
  `is_platform_admin` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('pending','active','suspended','deactivated') DEFAULT 'pending',
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  KEY `role_id` (`role_id`),
  KEY `idx_society_user` (`society_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_vehicles`
--

DROP TABLE IF EXISTS `sms_vehicles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_vehicles` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `resident_id` bigint(20) NOT NULL,
  `unit_number` varchar(20) NOT NULL,
  `vehicle_type` enum('2_wheeler','4_wheeler') NOT NULL,
  `vehicle_number` varchar(30) NOT NULL,
  `parking_slot` varchar(30) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_vehicles_lookup` (`society_id`,`vehicle_number`),
  KEY `idx_vehicles_unit` (`society_id`,`unit_number`),
  KEY `resident_id` (`resident_id`),
  CONSTRAINT `sms_vehicles_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_vehicles_ibfk_2` FOREIGN KEY (`resident_id`) REFERENCES `sms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_vendor_payments`
--

DROP TABLE IF EXISTS `sms_vendor_payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_vendor_payments` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `vendor_id` bigint(20) NOT NULL,
  `invoice_number` varchar(80) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` enum('UPI','Bank_Transfer','Cheque','Cash') NOT NULL DEFAULT 'Bank_Transfer',
  `due_date` date NOT NULL,
  `paid_at` datetime DEFAULT NULL,
  `status` enum('Pending','Partial','Paid') NOT NULL DEFAULT 'Pending',
  `document_path` varchar(255) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `recorded_by` bigint(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_vpay_soc` (`society_id`,`status`),
  KEY `vendor_id` (`vendor_id`),
  CONSTRAINT `sms_vendor_payments_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sms_vendor_payments_ibfk_2` FOREIGN KEY (`vendor_id`) REFERENCES `sms_vendors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_vendors`
--

DROP TABLE IF EXISTS `sms_vendors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_vendors` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `vendor_name` varchar(120) NOT NULL,
  `service_category` varchar(80) NOT NULL,
  `contact_person` varchar(80) DEFAULT NULL,
  `phone_number` varchar(20) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `gst_or_pan` varchar(40) DEFAULT NULL,
  `bank_details` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_vendors_soc` (`society_id`,`is_active`),
  CONSTRAINT `sms_vendors_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_visitor_passes`
--

DROP TABLE IF EXISTS `sms_visitor_passes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_visitor_passes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `resident_id` bigint(20) NOT NULL,
  `visitor_name` varchar(100) NOT NULL,
  `pin_code` varchar(10) NOT NULL,
  `valid_date` date NOT NULL,
  `valid_until` datetime DEFAULT NULL,
  `status` enum('Active','Used','Expired') DEFAULT 'Active',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `pin_code` (`pin_code`),
  KEY `society_id` (`society_id`),
  KEY `resident_id` (`resident_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `sms_visitors`
--

DROP TABLE IF EXISTS `sms_visitors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sms_visitors` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `guard_id` bigint(20) NOT NULL,
  `gate_id` int(11) DEFAULT NULL,
  `resident_id` bigint(20) NOT NULL,
  `visitor_name` varchar(100) NOT NULL,
  `visitor_tag` varchar(50) NOT NULL DEFAULT 'Guest',
  `phone_number` varchar(20) NOT NULL,
  `vehicle_number` varchar(20) DEFAULT NULL,
  `purpose` varchar(100) NOT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `status` enum('Pending','Entered','Denied','Exited') NOT NULL DEFAULT 'Pending',
  `entry_time` timestamp NULL DEFAULT current_timestamp(),
  `exit_time` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `society_id` (`society_id`),
  KEY `guard_id` (`guard_id`),
  KEY `resident_id` (`resident_id`),
  KEY `idx_visitors_gate_entry` (`society_id`,`gate_id`,`entry_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping routines for database 'securegate_v2'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-16 18:04:13

-- ============================================================================
-- Per-Society Intercom Directory & Rules Tables
-- ============================================================================

CREATE TABLE IF NOT EXISTS `sms_society_intercom` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `label` varchar(120) NOT NULL,
  `subtitle` varchar(160) DEFAULT NULL,
  `phone_number` varchar(30) NOT NULL,
  `icon` varchar(16) NOT NULL DEFAULT '📞',
  `sort_order` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_intercom_soc` (`society_id`,`sort_order`),
  CONSTRAINT `sms_society_intercom_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sms_society_rules` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `society_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `icon` varchar(16) NOT NULL DEFAULT '📜',
  `sort_order` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_rules_soc` (`society_id`,`sort_order`),
  CONSTRAINT `sms_society_rules_ibfk_1` FOREIGN KEY (`society_id`) REFERENCES `sms_societies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Minimal Production Seed: Roles, Permissions, Free & Basic Plans, Developer
-- ============================================================================

INSERT IGNORE INTO `sms_roles` (`id`, `role_name`, `description`) VALUES
(1, 'super_admin', 'Super Administrator'),
(2, 'committee', 'Society Committee Member'),
(3, 'resident', 'Resident (Owner / Tenant)'),
(4, 'guard', 'Gate Security Guard');

INSERT IGNORE INTO `sms_permissions` (`id`, `perm_key`, `module_name`, `description`) VALUES
(1,'gates.view','Security','View gates, guard assignments, and gate-wise statistics'),
(2,'gates.manage','Security','Create, edit, activate/deactivate gates and assign guards'),
(3,'handovers.view','Security','View shift handover logs and unresolved incidents'),
(4,'handovers.manage','Security','Start, acknowledge, resolve, and audit gate handovers'),
(5,'incidents.manage','Security','Manage security incidents and SOS assignments'),
(6,'polls.view','Community','View society polls and election status'),
(7,'polls.manage','Community','Create polls, manage elections, close polls, and export results'),
(8,'events.manage','Community','Create, edit, cancel events and manage registrations'),
(9,'notices.manage','Community','Publish, schedule, pin, and target announcements with attachments'),
(10,'community.moderate','Community','Moderate discussions, Lost & Found claims, and Suggestions Box'),
(11,'facilities.manage','Facilities','Configure amenities, operating hours, fees, and blocked dates'),
(12,'facilities.approve','Facilities','Approve, reject, or refund facility bookings'),
(13,'finance.view','Financials','View invoices, dues dashboard, budgets, and reports'),
(14,'finance.manage','Financials','Generate invoices, record/reconcile payments, configure penalties & income/expenses'),
(15,'vendors.manage','Financials','Register vendors, record vendor invoices and payments'),
(16,'budgets.manage','Financials','Create annual and category-wise society budgets'),
(17,'services.manage','Services','Approve, verify, and manage local service directory listings'),
(18,'ads.manage','Monetization','Manage company advertisements and monetization packages'),
(19,'roles.manage','Governance','Manage custom admin roles and granular permission assignments'),
(20,'admins.manage','Governance','Provision and manage committee and admin sub-accounts'),
(21,'buildings.manage','Governance','Configure society towers, buildings, and flat types'),
(22,'residents.manage','Governance','Verify, approve, or manage residents, tenants, and staff'),
(23,'guards.manage','Security','Provision and manage security guard accounts'),
(24,'notifications.broadcast','Communications','Send emergency broadcasts, view delivery logs, and retry notifications'),
(25,'documents.manage','Digital Office','Upload society documents and official circulars'),
(26,'documents.verify','Digital Office','Process NOC, move-in/out, tenant verification, and certificate requests'),
(27,'reports.view','Governance','Generate and export automated PDF and CSV society reports'),
(28,'audit.view','Governance','View immutable security and administrative audit logs'),
(29,'saas.platform','SaaS Platform','Platform Super Admin access to manage societies and subscriptions');

-- Subscription Plans: Free & Basic ONLY
INSERT IGNORE INTO `sms_subscription_plans` (`id`, `plan_slug`, `plan_name`, `monthly_price`, `annual_price`, `max_flats`, `max_guards`, `max_gates`, `features_json`, `is_active`) VALUES
(1, 'free', 'Free Community', 0.00, 0.00, 25, 2, 1, '{"multi_gate":false,"community_suite":false,"financial_v2":false,"service_directory":false,"document_vault":false,"whatsapp_alerts":false,"api_access":false,"company_ads":false}', 1),
(2, 'basic', 'Basic Guard', 999.00, 9990.00, 75, 4, 2, '{"multi_gate":true,"community_suite":true,"financial_v2":false,"service_directory":true,"document_vault":false,"whatsapp_alerts":false,"api_access":false,"company_ads":false}', 1);

INSERT IGNORE INTO `sms_service_categories` (`id`, `name`, `slug`, `icon`, `display_order`, `is_active`) VALUES
(1, 'Plumbers', 'plumbers', '🚰', 1, 1),
(2, 'Electricians', 'electricians', '⚡', 2, 1),
(3, 'AC Repair', 'ac-repair', '❄️', 3, 1);

-- Developer / Platform Super Admin Account (belongs to NO specific society)
-- Default login: developer@nexaquare.com / Developer@123 (change immediately after first login)
INSERT IGNORE INTO `sms_users` (`id`, `society_id`, `email`, `password_hash`, `role_id`, `is_platform_admin`, `status`) VALUES
(1, NULL, 'developer@nexaquare.com', '$2y$12$b4WFLpM1.9oVd3bqK2i/1eOxXLWW1dbXQpYtpddHUUOyJWnDQSgmi', 1, 1, 'active');

INSERT IGNORE INTO `sms_user_profiles` (`user_id`, `first_name`, `last_name`) VALUES
(1, 'Platform', 'Developer');
