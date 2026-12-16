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
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Dumping data for table `sms_roles`
--

LOCK TABLES `sms_roles` WRITE;
/*!40000 ALTER TABLE `sms_roles` DISABLE KEYS */;
INSERT  IGNORE INTO `sms_roles` VALUES (1,'Super Admin',NULL),(2,'Committee',NULL),(3,'Resident',NULL),(4,'Guard',NULL);
/*!40000 ALTER TABLE `sms_roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping data for table `sms_subscription_plans`
--

LOCK TABLES `sms_subscription_plans` WRITE;
/*!40000 ALTER TABLE `sms_subscription_plans` DISABLE KEYS */;
INSERT  IGNORE INTO `sms_subscription_plans` VALUES (1,'free','Free Community',0.00,0.00,25,2,1,'{\"multi_gate\":false,\"community_suite\":true,\"financial_v2\":false,\"service_directory\":true,\"document_vault\":false,\"whatsapp_alerts\":false,\"api_access\":false}',1,'2026-11-26 15:33:29'),(2,'basic','Basic Guard',999.00,9990.00,75,4,2,'{\"multi_gate\":true,\"community_suite\":true,\"financial_v2\":false,\"service_directory\":true,\"document_vault\":false,\"whatsapp_alerts\":false,\"api_access\":false}',1,'2026-11-26 15:33:29'),(3,'standard','Standard Society',2499.00,24990.00,250,10,4,'{\"multi_gate\":true,\"community_suite\":true,\"financial_v2\":true,\"service_directory\":true,\"document_vault\":true,\"whatsapp_alerts\":true,\"api_access\":false}',1,'2026-11-26 15:33:29'),(4,'premium','Premium Complex',4999.00,49990.00,750,25,10,'{\"multi_gate\":true,\"community_suite\":true,\"financial_v2\":true,\"service_directory\":true,\"document_vault\":true,\"whatsapp_alerts\":true,\"api_access\":true}',1,'2026-11-26 15:33:29'),(5,'enterprise','Enterprise Township',9999.00,99990.00,5000,100,30,'{\"multi_gate\":true,\"community_suite\":true,\"financial_v2\":true,\"service_directory\":true,\"document_vault\":true,\"whatsapp_alerts\":true,\"api_access\":true}',1,'2026-11-26 15:33:29');
/*!40000 ALTER TABLE `sms_subscription_plans` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping data for table `sms_permissions`
--

LOCK TABLES `sms_permissions` WRITE;
/*!40000 ALTER TABLE `sms_permissions` DISABLE KEYS */;
INSERT  IGNORE INTO `sms_permissions` VALUES (1,'gates.view','Security','View gates, guard assignments, and gate-wise statistics','2026-11-26 14:59:00'),(2,'gates.manage','Security','Create, edit, activate/deactivate gates and assign guards','2026-11-26 14:59:00'),(3,'handovers.view','Security','View shift handover logs and unresolved incidents','2026-11-26 14:59:00'),(4,'handovers.manage','Security','Start, acknowledge, resolve, and audit gate handovers','2026-11-26 14:59:00'),(5,'incidents.manage','Security','Manage security incidents and SOS assignments','2026-11-26 14:59:00'),(6,'polls.view','Community','View society polls and election status','2026-11-26 14:59:00'),(7,'polls.manage','Community','Create polls, manage elections, close polls, and export results','2026-11-26 14:59:00'),(8,'events.manage','Community','Create, edit, cancel events and manage registrations','2026-11-26 14:59:00'),(9,'notices.manage','Community','Publish, schedule, pin, and target announcements with attachments','2026-11-26 14:59:00'),(10,'community.moderate','Community','Moderate discussions, Lost & Found claims, and Suggestions Box','2026-11-26 14:59:00'),(11,'facilities.manage','Facilities','Configure amenities, operating hours, fees, and blocked dates','2026-11-26 14:59:00'),(12,'facilities.approve','Facilities','Approve, reject, or refund facility bookings','2026-11-26 14:59:00'),(13,'finance.view','Financials','View invoices, dues dashboard, budgets, and reports','2026-11-26 14:59:00'),(14,'finance.manage','Financials','Generate invoices, record/reconcile payments, configure penalties & income/expenses','2026-11-26 14:59:00'),(15,'vendors.manage','Financials','Register vendors, record vendor invoices and payments','2026-11-26 14:59:00'),(16,'budgets.manage','Financials','Create annual and category-wise society budgets','2026-11-26 14:59:00'),(17,'services.manage','Services','Approve, verify, and manage local service directory listings','2026-11-26 14:59:00'),(18,'ads.manage','Monetization','Manage company advertisements and monetization packages','2026-11-26 14:59:00'),(19,'roles.manage','Governance','Manage custom admin roles and granular permission assignments','2026-11-26 14:59:00'),(20,'admins.manage','Governance','Provision and manage committee and admin sub-accounts','2026-11-26 14:59:00'),(21,'buildings.manage','Governance','Configure society towers, buildings, and flat types','2026-11-26 14:59:00'),(22,'residents.manage','Governance','Verify, approve, or manage residents, tenants, and staff','2026-11-26 14:59:00'),(23,'guards.manage','Security','Provision and manage security guard accounts','2026-11-26 14:59:00'),(24,'notifications.broadcast','Communications','Send emergency broadcasts, view delivery logs, and retry notifications','2026-11-26 14:59:00'),(25,'documents.manage','Digital Office','Upload society documents and official circulars','2026-11-26 14:59:00'),(26,'documents.verify','Digital Office','Process NOC, move-in/out, tenant verification, and certificate requests','2026-11-26 14:59:00'),(27,'reports.view','Governance','Generate and export automated PDF and CSV society reports','2026-11-26 14:59:00'),(28,'audit.view','Governance','View immutable security and administrative audit logs','2026-11-26 14:59:00'),(29,'saas.platform','SaaS Platform','Platform Super Admin access to manage societies and subscriptions','2026-11-26 14:59:00');
/*!40000 ALTER TABLE `sms_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping data for table `sms_service_categories`
--

LOCK TABLES `sms_service_categories` WRITE;
/*!40000 ALTER TABLE `sms_service_categories` DISABLE KEYS */;
INSERT  IGNORE INTO `sms_service_categories` VALUES (1,'Plumbers','plumbers','🚰',1,1),(2,'Electricians','electricians','⚡',2,1),(3,'AC Repair','ac-repair','❄️',3,1);
/*!40000 ALTER TABLE `sms_service_categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-16 18:32:54
