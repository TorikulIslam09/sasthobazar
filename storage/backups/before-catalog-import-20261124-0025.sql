-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: 127.0.0.1    Database: sasthobazar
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
-- Table structure for table `categories`
--

DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `categories` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` int(10) unsigned DEFAULT NULL,
  `name_en` varchar(150) NOT NULL,
  `name_bn` varchar(150) DEFAULT NULL,
  `slug` varchar(180) NOT NULL,
  `icon` varchar(100) DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `commission_rate` decimal(5,2) DEFAULT NULL COMMENT 'NULL = use global rate',
  `requires_prescription` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_featured` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `meta_title` varchar(255) DEFAULT NULL,
  `meta_description` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_slug` (`slug`),
  KEY `idx_categories_parent` (`parent_id`,`sort_order`),
  KEY `idx_categories_active` (`is_active`,`is_featured`),
  CONSTRAINT `fk_categories_parent` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_categories_commission` CHECK (`commission_rate` is null or `commission_rate` >= 0 and `commission_rate` <= 100)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES (1,NULL,'Medicine','ওষুধ','medicine','bi-capsule',NULL,NULL,5.00,0,1,1,1,NULL,NULL,'2026-11-20 21:35:13','2026-11-21 03:52:24'),(2,1,'Prescription Medicine','প্রেসক্রিপশন ওষুধ','prescription-medicine','bi-file-medical',NULL,NULL,3.00,1,1,0,1,NULL,NULL,'2026-11-20 21:35:13','2026-11-21 03:52:24'),(3,1,'OTC Medicine','ওটিসি ওষুধ','otc-medicine','bi-capsule-pill',NULL,NULL,NULL,0,2,0,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(4,1,'Herbal & Unani','হারবাল ও ইউনানি','herbal-unani','bi-flower1',NULL,NULL,1.00,0,3,0,1,NULL,NULL,'2026-11-20 21:35:13','2026-11-21 03:52:24'),(5,1,'Homeopathy','হোমিওপ্যাথি','homeopathy','bi-droplet',NULL,NULL,NULL,0,4,0,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(6,NULL,'Healthcare','হেলথকেয়ার','healthcare','bi-heart-pulse',NULL,NULL,NULL,0,2,1,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(7,6,'Medical Devices','মেডিকেল ডিভাইস','medical-devices','bi-thermometer-half',NULL,NULL,NULL,0,1,0,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(8,6,'First Aid','ফার্স্ট এইড','first-aid','bi-bandaid',NULL,NULL,NULL,0,2,0,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(9,6,'Diabetic Care','ডায়াবেটিক কেয়ার','diabetic-care','bi-activity',NULL,NULL,NULL,0,3,0,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(10,NULL,'Baby & Mom Care','মা ও শিশু','baby-mom-care','bi-balloon-heart',NULL,NULL,NULL,0,3,1,1,NULL,NULL,'2026-11-20 21:35:13','2026-11-21 02:52:27'),(11,NULL,'Personal Care','পার্সোনাল কেয়ার','personal-care','bi-person-hearts',NULL,NULL,NULL,0,4,1,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(12,11,'Skin Care','স্কিনকেয়ার','skin-care','bi-droplet-half',NULL,NULL,NULL,0,1,0,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(13,11,'Hair Care','হেয়ারকেয়ার','hair-care','bi-scissors',NULL,NULL,NULL,0,2,0,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(14,11,'Oral Care','ওরাল কেয়ার','oral-care','bi-emoji-smile',NULL,NULL,NULL,0,3,0,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(15,11,'Feminine Care','ফেমিনিন কেয়ার','feminine-care','bi-flower2',NULL,NULL,NULL,0,4,0,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(16,NULL,'Nutrition & Supplements','পুষ্টি ও সাপ্লিমেন্ট','nutrition-supplements','bi-egg-fried',NULL,NULL,NULL,0,5,1,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(17,NULL,'Beauty','বিউটি','beauty','bi-stars',NULL,NULL,NULL,0,6,1,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(18,NULL,'Sexual Wellness','সেক্সুয়াল ওয়েলনেস','sexual-wellness','bi-shield-check',NULL,NULL,NULL,0,7,0,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(19,NULL,'Home Care','হোম কেয়ার','home-care','bi-house-heart',NULL,NULL,NULL,0,8,0,1,NULL,NULL,'2026-11-20 21:35:13',NULL),(20,NULL,'Pet Care','পেট কেয়ার','pet-care','bi-piggy-bank',NULL,NULL,NULL,0,9,0,1,NULL,NULL,'2026-11-20 21:35:13',NULL);
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `brands`
--

DROP TABLE IF EXISTS `brands`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `brands` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `name_bn` varchar(150) DEFAULT NULL,
  `slug` varchar(180) NOT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `is_manufacturer` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'pharma company (Square, Beximco...)',
  `country` varchar(80) DEFAULT NULL,
  `website` varchar(255) DEFAULT NULL,
  `is_featured` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `meta_title` varchar(255) DEFAULT NULL,
  `meta_description` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_brands_slug` (`slug`),
  KEY `idx_brands_active` (`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `brands`
--

LOCK TABLES `brands` WRITE;
/*!40000 ALTER TABLE `brands` DISABLE KEYS */;
INSERT INTO `brands` VALUES (11,'Beximco Pharma','বেক্সিমকো ফার্মা','beximco-pharma',NULL,NULL,1,'Bangladesh',NULL,1,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(12,'Square Pharmaceuticals','স্কয়ার ফার্মাসিউটিক্যালস','square-pharmaceuticals',NULL,NULL,1,'Bangladesh',NULL,1,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(13,'Incepta Pharmaceuticals','ইনসেপ্টা ফার্মাসিউটিক্যালস','incepta-pharmaceuticals',NULL,NULL,1,'Bangladesh',NULL,1,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(14,'Healthcare Pharmaceuticals','হেলথকেয়ার ফার্মাসিউটিক্যালস','healthcare-pharmaceuticals',NULL,NULL,1,'Bangladesh',NULL,1,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(15,'ACME Laboratories','একমি ল্যাবরেটরিজ','acme-laboratories',NULL,NULL,1,'Bangladesh',NULL,1,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(16,'Renata Limited','রেনাটা লিমিটেড','renata-limited',NULL,NULL,1,'Bangladesh',NULL,1,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(17,'Eskayef Pharmaceuticals','এসকেএফ ফার্মাসিউটিক্যালস','eskayef-pharmaceuticals',NULL,NULL,1,'Bangladesh',NULL,1,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(18,'ACI Limited','এসিআই লিমিটেড','aci-limited',NULL,NULL,1,'Bangladesh',NULL,1,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(19,'SMC Enterprise','এসএমসি এন্টারপ্রাইজ','smc-enterprise',NULL,NULL,1,'Bangladesh',NULL,1,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(20,'Roche (Accu-Chek)','রোশ (একু-চেক)','roche-accu-chek',NULL,NULL,0,NULL,NULL,0,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(21,'Omron','ওমরন','omron',NULL,NULL,0,NULL,NULL,0,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(22,'Nestlé','নেসলে','nestlé',NULL,NULL,0,NULL,NULL,0,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(23,'Johnson\'s Baby','জনসন্স বেবি','johnson-s-baby',NULL,NULL,0,NULL,NULL,0,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(24,'Unilever','ইউনিলিভার','unilever',NULL,NULL,0,NULL,NULL,0,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(25,'Haleon','হ্যালিওন','haleon',NULL,NULL,0,NULL,NULL,0,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(26,'Reckitt','রেকিট','reckitt',NULL,NULL,0,NULL,NULL,0,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(27,'P&G','পিএন্ডজি','p-g',NULL,NULL,0,NULL,NULL,0,1,NULL,NULL,'2026-11-21 03:28:00',NULL),(28,'Himalaya','হিমালয়া','himalaya',NULL,NULL,0,NULL,NULL,0,1,NULL,NULL,'2026-11-21 03:28:00',NULL);
/*!40000 ALTER TABLE `brands` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `products`
--

DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `products` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `vendor_id` bigint(20) unsigned DEFAULT NULL COMMENT 'NULL = sold by SasthoBazar (in-house)',
  `category_id` int(10) unsigned DEFAULT NULL,
  `brand_id` int(10) unsigned DEFAULT NULL,
  `product_type` enum('medicine','otc','device','general') NOT NULL DEFAULT 'general',
  `name_en` varchar(255) NOT NULL,
  `name_bn` varchar(255) DEFAULT NULL,
  `slug` varchar(280) NOT NULL,
  `sku` varchar(100) DEFAULT NULL,
  `barcode` varchar(100) DEFAULT NULL,
  `generic_name` varchar(255) DEFAULT NULL COMMENT 'medicine: e.g. Paracetamol',
  `strength` varchar(100) DEFAULT NULL COMMENT 'e.g. 500 mg',
  `dosage_form` varchar(100) DEFAULT NULL COMMENT 'Tablet, Syrup, Capsule',
  `pack_size` varchar(100) DEFAULT NULL COMMENT 'e.g. 10x10',
  `unit` varchar(30) NOT NULL DEFAULT 'pcs',
  `short_description` varchar(500) DEFAULT NULL,
  `description` mediumtext DEFAULT NULL,
  `indications` text DEFAULT NULL,
  `usage_instructions` text DEFAULT NULL COMMENT 'dosage & administration',
  `side_effects` text DEFAULT NULL,
  `mrp` decimal(12,2) NOT NULL DEFAULT 0.00,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00 COMMENT 'selling price',
  `cost_price` decimal(12,2) DEFAULT NULL,
  `discount_type` enum('none','percent','fixed') NOT NULL DEFAULT 'none',
  `discount_value` decimal(12,2) NOT NULL DEFAULT 0.00,
  `vat_percent` decimal(5,2) NOT NULL DEFAULT 0.00,
  `commission_rate` decimal(5,2) DEFAULT NULL COMMENT 'NULL = vendor/category/global rate',
  `requires_prescription` tinyint(1) NOT NULL DEFAULT 0,
  `has_variants` tinyint(1) NOT NULL DEFAULT 0,
  `track_stock` tinyint(1) NOT NULL DEFAULT 1,
  `stock_qty` int(11) NOT NULL DEFAULT 0 COMMENT 'cached sum of available batches',
  `low_stock_threshold` int(10) unsigned NOT NULL DEFAULT 10,
  `min_order_qty` int(10) unsigned NOT NULL DEFAULT 1,
  `max_order_qty` int(10) unsigned DEFAULT NULL,
  `weight_grams` int(10) unsigned NOT NULL DEFAULT 0,
  `status` enum('draft','pending','active','inactive','rejected') NOT NULL DEFAULT 'draft',
  `rejection_reason` varchar(255) DEFAULT NULL,
  `is_featured` tinyint(1) NOT NULL DEFAULT 0,
  `views` int(10) unsigned NOT NULL DEFAULT 0,
  `sold_count` int(10) unsigned NOT NULL DEFAULT 0,
  `rating_avg` decimal(3,2) NOT NULL DEFAULT 0.00,
  `rating_count` int(10) unsigned NOT NULL DEFAULT 0,
  `meta_title` varchar(255) DEFAULT NULL,
  `meta_description` varchar(500) DEFAULT NULL,
  `meta_keywords` varchar(255) DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_slug` (`slug`),
  UNIQUE KEY `uq_products_vendor_sku` (`vendor_id`,`sku`),
  KEY `idx_products_category` (`category_id`,`status`),
  KEY `idx_products_brand` (`brand_id`),
  KEY `idx_products_vendor_status` (`vendor_id`,`status`),
  KEY `idx_products_status_featured` (`status`,`is_featured`),
  KEY `idx_products_generic` (`generic_name`(100)),
  KEY `idx_products_barcode` (`barcode`),
  KEY `fk_products_created_by` (`created_by`),
  KEY `idx_products_sku` (`sku`),
  KEY `idx_products_deleted_updated` (`deleted_at`,`updated_at`),
  FULLTEXT KEY `ft_products_search` (`name_en`,`name_bn`,`generic_name`),
  CONSTRAINT `fk_products_brand` FOREIGN KEY (`brand_id`) REFERENCES `brands` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_products_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_products_vendor` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`),
  CONSTRAINT `chk_products_price` CHECK (`price` >= 0 and `mrp` >= 0),
  CONSTRAINT `chk_products_commission` CHECK (`commission_rate` is null or `commission_rate` >= 0 and `commission_rate` <= 100)
) ENGINE=InnoDB AUTO_INCREMENT=106 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `products`
--

LOCK TABLES `products` WRITE;
/*!40000 ALTER TABLE `products` DISABLE KEYS */;
INSERT INTO `products` VALUES (38,NULL,3,11,'otc','Napa 500','নাপা ৫০০','napa-500-500-mg','DEMO-NAPA500',NULL,'Paracetamol','500 mg','Tablet','10 tablets','strip','Pain and fever relief.','Pain and fever relief.\n\nDemo product: details are for illustration only.','Fever, headache, toothache, period pain, muscle and joint pain.','Adults: 1-2 tablets every 4-6 hours. Do not take more than 8 tablets in 24 hours.','Rarely skin rash. Overdose can damage the liver.',12.00,12.00,9.84,'none',0.00,0.00,NULL,0,1,1,325,10,1,NULL,20,'active',NULL,1,738,39,5.00,1,'Napa 500 500 mg — buy online','Order Napa 500 online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:01',NULL),(39,NULL,3,11,'otc','Napa Extra','নাপা এক্সট্রা','napa-extra-500-mg-65-mg','DEMO-NAPAEXTRA',NULL,'Paracetamol + Caffeine','500 mg + 65 mg','Tablet','10 tablets','strip','Pain and fever relief.','Pain and fever relief.\n\nDemo product: details are for illustration only.','Fever, headache, toothache, period pain, muscle and joint pain.','Adults: 1-2 tablets every 4-6 hours. Do not take more than 8 tablets in 24 hours.','Rarely skin rash. Overdose can damage the liver.',25.00,25.00,20.50,'none',0.00,0.00,NULL,0,0,1,300,10,1,NULL,20,'active',NULL,1,274,107,0.00,0,'Napa Extra 500 mg + 65 mg — buy online','Order Napa Extra online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 19:01:23',NULL),(40,10,3,12,'otc','Ace 500','এইস ৫০০','ace-500-500-mg','DEMO-ACE500',NULL,'Paracetamol','500 mg','Tablet','10 tablets','strip','Pain and fever relief.','Pain and fever relief.\n\nDemo product: details are for illustration only.','Fever, headache, toothache, period pain, muscle and joint pain.','Adults: 1-2 tablets every 4-6 hours. Do not take more than 8 tablets in 24 hours.','Rarely skin rash. Overdose can damage the liver.',12.00,11.00,9.02,'none',0.00,0.00,NULL,0,0,1,250,10,1,NULL,20,'active',NULL,0,438,8,0.00,0,'Ace 500 500 mg — buy online','Order Ace 500 online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:01',NULL),(41,10,3,12,'otc','Ace Plus','এইস প্লাস','ace-plus-500-mg-65-mg','DEMO-ACE-PLUS',NULL,'Paracetamol + Caffeine','500 mg + 65 mg','Tablet','10 tablets','strip','Pain and fever relief.','Pain and fever relief.\n\nDemo product: details are for illustration only.','Fever, headache, toothache, period pain, muscle and joint pain.','Adults: 1-2 tablets every 4-6 hours. Do not take more than 8 tablets in 24 hours.','Rarely skin rash. Overdose can damage the liver.',25.00,23.00,18.86,'none',0.00,0.00,NULL,0,0,1,180,10,1,NULL,20,'active',NULL,0,272,108,0.00,0,'Ace Plus 500 mg + 65 mg — buy online','Order Ace Plus online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:01',NULL),(42,NULL,3,12,'otc','Fexo 120','ফেক্সো ১২০','fexo-120-120-mg','DEMO-FEXO120',NULL,'Fexofenadine Hydrochloride','120 mg','Tablet','10 tablets','strip','Fexo 120 — genuine product from Square Pharmaceuticals.','Genuine Fexo 120 from Square Pharmaceuticals.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,90.00,85.00,69.70,'none',0.00,0.00,NULL,0,0,1,150,10,1,NULL,20,'active',NULL,1,725,88,0.00,0,'Fexo 120 120 mg — buy online','Order Fexo 120 online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:01',NULL),(43,NULL,3,12,'otc','Alatrol','এলাট্রল','alatrol-10-mg','DEMO-ALATROL',NULL,'Cetirizine Hydrochloride','10 mg','Tablet','10 tablets','strip','Alatrol — genuine product from Square Pharmaceuticals.','Genuine Alatrol from Square Pharmaceuticals.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,30.00,30.00,24.60,'none',0.00,0.00,NULL,0,0,1,8,10,1,NULL,20,'active',NULL,0,643,167,0.00,0,'Alatrol 10 mg — buy online','Order Alatrol online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:01',NULL),(44,NULL,2,12,'medicine','Seclo 20','সেকলো ২০','seclo-20-20-mg','DEMO-SECLO20',NULL,'Omeprazole','20 mg','Capsule','14 capsules','strip','Reduces stomach acid.','Reduces stomach acid.\n\nDemo product: details are for illustration only.','Gastric and duodenal ulcer, acid reflux (GERD), heartburn.','1 capsule daily before breakfast, or as advised by your doctor.','Headache, diarrhoea, stomach pain (usually mild).',70.00,63.00,51.66,'none',0.00,0.00,NULL,1,0,1,200,10,1,NULL,20,'active',NULL,1,814,76,5.00,1,'Seclo 20 20 mg — buy online','Order Seclo 20 online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:01',NULL),(45,NULL,2,14,'medicine','Sergel 20','সার্জেল ২০','sergel-20-20-mg','DEMO-SERGEL20',NULL,'Esomeprazole','20 mg','Capsule','10 capsules','strip','Proton pump inhibitor for acidity.','Proton pump inhibitor for acidity.\n\nDemo product: details are for illustration only.','Acid reflux, ulcers, H. pylori treatment (with antibiotics).','1 dose daily before a meal, as prescribed.','Headache, nausea, wind.',70.00,67.00,54.94,'none',0.00,0.00,NULL,1,0,1,160,10,1,NULL,20,'active',NULL,0,454,11,0.00,0,'Sergel 20 20 mg — buy online','Order Sergel 20 online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:01',NULL),(46,11,2,16,'medicine','Maxpro 20','ম্যাক্সপ্রো ২০','maxpro-20-20-mg','DEMO-MAXPRO20',NULL,'Esomeprazole','20 mg','Tablet','10 tablets','strip','Proton pump inhibitor for acidity.','Proton pump inhibitor for acidity.\n\nDemo product: details are for illustration only.','Acid reflux, ulcers, H. pylori treatment (with antibiotics).','1 dose daily before a meal, as prescribed.','Headache, nausea, wind.',70.00,70.00,57.40,'none',0.00,0.00,NULL,1,0,1,120,10,1,NULL,20,'active',NULL,0,146,142,0.00,0,'Maxpro 20 20 mg — buy online','Order Maxpro 20 online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:01',NULL),(47,11,2,17,'medicine','Losectil 20','লোসেকটিল ২০','losectil-20-20-mg','DEMO-LOSECTIL20',NULL,'Omeprazole','20 mg','Capsule','10 capsules','strip','Reduces stomach acid.','Reduces stomach acid.\n\nDemo product: details are for illustration only.','Gastric and duodenal ulcer, acid reflux (GERD), heartburn.','1 capsule daily before breakfast, or as advised by your doctor.','Headache, diarrhoea, stomach pain (usually mild).',50.00,47.00,38.54,'none',0.00,0.00,NULL,1,0,1,90,10,1,NULL,20,'active',NULL,0,575,10,0.00,0,'Losectil 20 20 mg — buy online','Order Losectil 20 online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:01',NULL),(48,NULL,2,15,'medicine','Monas 10','মোনাস ১০','monas-10-10-mg','DEMO-MONAS10',NULL,'Montelukast','10 mg','Tablet','10 tablets','strip','Monas 10 — genuine product from ACME Laboratories.','Genuine Monas 10 from ACME Laboratories.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,160.00,152.00,124.64,'none',0.00,0.00,NULL,1,0,1,100,10,1,NULL,20,'active',NULL,0,170,116,0.00,0,'Monas 10 10 mg — buy online','Order Monas 10 online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:01',NULL),(49,NULL,2,11,'medicine','Azithrocin 500','এজিথ্রোসিন ৫০০','azithrocin-500-500-mg','DEMO-AZITHROCIN',NULL,'Azithromycin','500 mg','Tablet','3 tablets','strip','Azithrocin 500 — genuine product from Beximco Pharma.','Genuine Azithrocin 500 from Beximco Pharma.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,105.00,105.00,86.10,'none',0.00,0.00,NULL,1,0,1,92,10,1,NULL,20,'active',NULL,0,320,127,0.00,0,'Azithrocin 500 500 mg — buy online','Order Azithrocin 500 online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:01',NULL),(50,NULL,2,13,'medicine','Bislol 2.5','বিসলল ২.৫','bislol-2-5-2-5-mg','DEMO-BIZORAN',NULL,'Bisoprolol Fumarate','2.5 mg','Tablet','10 tablets','strip','Bislol 2.5 — genuine product from Incepta Pharmaceuticals.','Genuine Bislol 2.5 from Incepta Pharmaceuticals.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,60.00,57.00,46.74,'none',0.00,0.00,NULL,1,0,1,110,10,1,NULL,20,'active',NULL,0,186,29,0.00,0,'Bislol 2.5 2.5 mg — buy online','Order Bislol 2.5 online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:01',NULL),(51,NULL,9,12,'medicine','Comet 500','কমেট ৫০০','comet-500-500-mg','DEMO-COMET500',NULL,'Metformin Hydrochloride','500 mg','Tablet','10 tablets','strip','Comet 500 — genuine product from Square Pharmaceuticals.','Genuine Comet 500 from Square Pharmaceuticals.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,40.00,38.00,31.16,'none',0.00,0.00,NULL,1,0,1,220,10,1,NULL,20,'active',NULL,0,145,104,0.00,0,'Comet 500 500 mg — buy online','Order Comet 500 online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(52,NULL,3,19,'otc','Orsaline-N','ওরস্যালাইন-এন','orsaline-n-25-g','DEMO-ORSALINE',NULL,'Oral Rehydration Salts','25 g','Powder','1 sachet','sachet','Orsaline-N — genuine product from SMC Enterprise.','Genuine Orsaline-N from SMC Enterprise.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,6.00,6.00,4.92,'none',0.00,0.00,NULL,0,1,1,840,10,1,NULL,150,'active',NULL,1,333,180,0.00,0,'Orsaline-N 25 g — buy online','Order Orsaline-N online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(53,NULL,8,18,'otc','Savlon Antiseptic Liquid','স্যাভলন অ্যান্টিসেপটিক লিকুইড','savlon-antiseptic-liquid','DEMO-SAVLON',NULL,'Chlorhexidine + Cetrimide',NULL,'Solution',NULL,'bottle','Savlon Antiseptic Liquid — genuine product from ACI Limited.','Genuine Savlon Antiseptic Liquid from ACI Limited.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,120.00,115.00,94.30,'none',0.00,0.00,NULL,0,1,1,110,10,1,NULL,150,'active',NULL,0,710,104,0.00,0,'Savlon Antiseptic Liquid — buy online','Order Savlon Antiseptic Liquid online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(54,10,8,18,'general','Elastic Crepe Bandage 4 inch','ইলাস্টিক ক্রেপ ব্যান্ডেজ ৪ ইঞ্চি','elastic-crepe-bandage-4-inch','DEMO-BANDAGE',NULL,NULL,NULL,NULL,'1 roll','pcs','Elastic Crepe Bandage 4 inch — genuine product from ACI Limited.','Genuine Elastic Crepe Bandage 4 inch from ACI Limited.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,95.00,85.00,69.70,'none',0.00,0.00,NULL,0,0,1,70,10,1,NULL,150,'active',NULL,0,719,57,0.00,0,'Elastic Crepe Bandage 4 inch — buy online','Order Elastic Crepe Bandage 4 inch online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(55,NULL,7,20,'device','Accu-Chek Active Glucometer','একু-চেক অ্যাক্টিভ গ্লুকোমিটার','accu-chek-active-glucometer','DEMO-ACCUCHEK',NULL,NULL,NULL,NULL,'Meter + 10 strips','box','Accu-Chek Active Glucometer — genuine product from Roche (Accu-Chek).','Genuine Accu-Chek Active Glucometer from Roche (Accu-Chek).\n\nDemo product: details are for illustration only.',NULL,'Read the instruction leaflet before first use.',NULL,1650.00,1450.00,1189.00,'none',0.00,0.00,NULL,0,0,1,25,10,1,NULL,350,'active',NULL,1,627,31,5.00,1,'Accu-Chek Active Glucometer — buy online','Order Accu-Chek Active Glucometer online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(56,NULL,9,20,'device','Accu-Chek Active Test Strips','একু-চেক অ্যাক্টিভ টেস্ট স্ট্রিপ','accu-chek-active-test-strips','DEMO-ACCUSTRIPS',NULL,NULL,NULL,NULL,'50 strips','box','Accu-Chek Active Test Strips — genuine product from Roche (Accu-Chek).','Genuine Accu-Chek Active Test Strips from Roche (Accu-Chek).\n\nDemo product: details are for illustration only.',NULL,'Read the instruction leaflet before first use.',NULL,1450.00,1390.00,1139.80,'none',0.00,0.00,NULL,0,0,1,40,10,1,NULL,150,'active',NULL,0,514,131,0.00,0,'Accu-Chek Active Test Strips — buy online','Order Accu-Chek Active Test Strips online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(57,10,7,21,'device','Omron HEM-7120 BP Monitor','ওমরন HEM-7120 প্রেশার মাপার যন্ত্র','omron-hem-7120-bp-monitor','DEMO-BPMONITOR',NULL,NULL,NULL,NULL,'1 unit','pcs','Omron HEM-7120 BP Monitor — genuine product from Omron.','Genuine Omron HEM-7120 BP Monitor from Omron.\n\nDemo product: details are for illustration only.',NULL,'Read the instruction leaflet before first use.',NULL,4500.00,3950.00,3239.00,'none',0.00,0.00,NULL,0,0,1,15,10,1,NULL,600,'active',NULL,1,404,8,0.00,0,'Omron HEM-7120 BP Monitor — buy online','Order Omron HEM-7120 BP Monitor online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(58,NULL,7,21,'device','Omron Digital Thermometer MC-246','ওমরন ডিজিটাল থার্মোমিটার','omron-digital-thermometer-mc-246','DEMO-THERMO',NULL,NULL,NULL,NULL,'1 unit','pcs','Omron Digital Thermometer MC-246 — genuine product from Omron.','Genuine Omron Digital Thermometer MC-246 from Omron.\n\nDemo product: details are for illustration only.',NULL,'Read the instruction leaflet before first use.',NULL,450.00,399.00,327.18,'none',0.00,0.00,NULL,0,0,1,60,10,1,NULL,150,'active',NULL,0,63,93,0.00,0,'Omron Digital Thermometer MC-246 — buy online','Order Omron Digital Thermometer MC-246 online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(59,11,6,18,'general','Surgical Face Mask (3 ply)','সার্জিক্যাল ফেস মাস্ক (৩ স্তর)','surgical-face-mask-3-ply','DEMO-MASK',NULL,NULL,NULL,NULL,'50 pcs','box','Surgical Face Mask (3 ply) — genuine product from ACI Limited.','Genuine Surgical Face Mask (3 ply) from ACI Limited.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,250.00,199.00,163.18,'none',0.00,0.00,NULL,0,0,1,100,10,1,NULL,150,'active',NULL,0,853,161,0.00,0,'Surgical Face Mask (3 ply) — buy online','Order Surgical Face Mask (3 ply) online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(60,NULL,10,22,'general','Nestlé Cerelac Wheat & Milk','নেসলে সেরেল্যাক গম ও দুধ','nestlé-cerelac-wheat-milk','DEMO-CERELAC',NULL,NULL,NULL,NULL,'350 g','pack','Nestlé Cerelac Wheat & Milk — genuine product from Nestlé.','Genuine Nestlé Cerelac Wheat & Milk from Nestlé.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,620.00,595.00,487.90,'none',0.00,0.00,NULL,0,0,1,59,10,1,NULL,400,'active',NULL,1,591,76,5.00,1,'Nestlé Cerelac Wheat & Milk — buy online','Order Nestlé Cerelac Wheat & Milk online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 17:00:57',NULL),(61,NULL,10,23,'general','Johnson\'s Baby Lotion','জনসন্স বেবি লোশন','johnson-s-baby-lotion','DEMO-JBABY-LOTION',NULL,NULL,NULL,NULL,NULL,'bottle','Johnson\'s Baby Lotion — genuine product from Johnson\'s Baby.','Genuine Johnson\'s Baby Lotion from Johnson\'s Baby.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,380.00,380.00,311.60,'none',0.00,0.00,NULL,0,1,1,65,10,1,NULL,150,'active',NULL,0,204,48,0.00,0,'Johnson\'s Baby Lotion — buy online','Order Johnson\'s Baby Lotion online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(62,10,10,23,'general','Johnson\'s Baby Shampoo','জনসন্স বেবি শ্যাম্পু','johnson-s-baby-shampoo','DEMO-JBABY-SHAMPOO',NULL,NULL,NULL,NULL,'200 ml','bottle','Johnson\'s Baby Shampoo — genuine product from Johnson\'s Baby.','Genuine Johnson\'s Baby Shampoo from Johnson\'s Baby.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,420.00,399.00,327.18,'none',0.00,0.00,NULL,0,0,1,45,10,1,NULL,150,'active',NULL,0,418,113,0.00,0,'Johnson\'s Baby Shampoo — buy online','Order Johnson\'s Baby Shampoo online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(63,NULL,10,27,'general','Baby Diaper Pant (Medium)','বেবি ডায়াপার প্যান্ট (মিডিয়াম)','baby-diaper-pant-medium','DEMO-DIAPER',NULL,NULL,NULL,NULL,'40 pcs','pack','Baby Diaper Pant (Medium) — genuine product from P&G.','Genuine Baby Diaper Pant (Medium) from P&G.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,1350.00,1199.00,983.18,'none',0.00,0.00,NULL,0,0,1,30,10,1,NULL,1300,'active',NULL,0,199,26,0.00,0,'Baby Diaper Pant (Medium) — buy online','Order Baby Diaper Pant (Medium) online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(64,NULL,16,12,'otc','Filwel Gold','ফিলওয়েল গোল্ড','filwel-gold','DEMO-FILWEL',NULL,'Multivitamin & Multimineral',NULL,'Tablet','30 tablets','box','Filwel Gold — genuine product from Square Pharmaceuticals.','Genuine Filwel Gold from Square Pharmaceuticals.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,450.00,420.00,344.40,'none',0.00,0.00,NULL,0,0,1,66,10,1,NULL,150,'active',NULL,1,893,173,4.00,1,'Filwel Gold — buy online','Order Filwel Gold online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 18:32:16',NULL),(65,11,16,12,'otc','Ceevit 250','সিভিট ২৫০','ceevit-250-250-mg','DEMO-CEEVIT',NULL,'Vitamin C (Ascorbic Acid)','250 mg','Chewable Tablet','10 tablets','strip','Ceevit 250 — genuine product from Square Pharmaceuticals.','Genuine Ceevit 250 from Square Pharmaceuticals.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,15.00,15.00,12.30,'none',0.00,0.00,NULL,0,0,1,300,10,1,NULL,20,'active',NULL,0,243,49,0.00,0,'Ceevit 250 250 mg — buy online','Order Ceevit 250 online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(66,NULL,16,12,'otc','Calbo-D','ক্যালবো-ডি','calbo-d-500-mg-200-iu','DEMO-CALBO-D',NULL,'Calcium Carbonate + Vitamin D3','500 mg + 200 IU','Tablet','15 tablets','strip','Calbo-D — genuine product from Square Pharmaceuticals.','Genuine Calbo-D from Square Pharmaceuticals.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,165.00,158.00,129.56,'none',0.00,0.00,NULL,0,0,1,130,10,1,NULL,20,'active',NULL,0,538,161,0.00,0,'Calbo-D 500 mg + 200 IU — buy online','Order Calbo-D online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(67,NULL,16,24,'general','Horlicks Health Drink','হরলিক্স হেলথ ড্রিংক','horlicks-health-drink','DEMO-HORLICKS',NULL,NULL,NULL,NULL,'500 g','jar','Horlicks Health Drink — genuine product from Unilever.','Genuine Horlicks Health Drink from Unilever.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,650.00,620.00,508.40,'none',0.00,0.00,NULL,0,0,1,50,10,1,NULL,600,'active',NULL,0,827,104,0.00,0,'Horlicks Health Drink — buy online','Order Horlicks Health Drink online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(68,NULL,14,25,'general','Sensodyne Fresh Mint Toothpaste','সেনসোডাইন ফ্রেশ মিন্ট টুথপেস্ট','sensodyne-fresh-mint-toothpaste','DEMO-SENSODYNE',NULL,NULL,NULL,NULL,'100 g','tube','Sensodyne Fresh Mint Toothpaste — genuine product from Haleon.','Genuine Sensodyne Fresh Mint Toothpaste from Haleon.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,380.00,360.00,295.20,'none',0.00,0.00,NULL,0,0,1,80,10,1,NULL,150,'active',NULL,0,758,122,0.00,0,'Sensodyne Fresh Mint Toothpaste — buy online','Order Sensodyne Fresh Mint Toothpaste online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(69,NULL,11,26,'general','Dettol Original Soap','ডেটল অরিজিনাল সাবান','dettol-original-soap','DEMO-DETTOL-SOAP',NULL,NULL,NULL,NULL,'125 g','pcs','Dettol Original Soap — genuine product from Reckitt.','Genuine Dettol Original Soap from Reckitt.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,85.00,80.00,65.60,'none',0.00,0.00,NULL,0,0,1,200,10,1,NULL,150,'active',NULL,0,612,62,0.00,0,'Dettol Original Soap — buy online','Order Dettol Original Soap online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(70,11,19,26,'general','Dettol Hand Wash Refill','ডেটল হ্যান্ড ওয়াশ রিফিল','dettol-hand-wash-refill','DEMO-DETTOL-HANDWASH',NULL,NULL,NULL,NULL,'170 ml','pack','Dettol Hand Wash Refill — genuine product from Reckitt.','Genuine Dettol Hand Wash Refill from Reckitt.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,115.00,105.00,86.10,'none',0.00,0.00,NULL,0,0,1,150,10,1,NULL,150,'active',NULL,0,353,152,0.00,0,'Dettol Hand Wash Refill — buy online','Order Dettol Hand Wash Refill online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(71,NULL,15,27,'general','Whisper Ultra Clean Sanitary Pad','হুইস্পার আল্ট্রা ক্লিন স্যানিটারি প্যাড','whisper-ultra-clean-sanitary-pad','DEMO-WHISPER',NULL,NULL,NULL,NULL,'8 pads','pack','Whisper Ultra Clean Sanitary Pad — genuine product from P&G.','Genuine Whisper Ultra Clean Sanitary Pad from P&G.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,220.00,210.00,172.20,'none',0.00,0.00,NULL,0,0,1,89,10,1,NULL,150,'active',NULL,0,573,11,0.00,0,'Whisper Ultra Clean Sanitary Pad — buy online','Order Whisper Ultra Clean Sanitary Pad online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 17:00:57',NULL),(72,NULL,12,23,'general','Neutrogena Ultra Sheer Sunscreen SPF 50+','নিউট্রোজেনা আল্ট্রা শিয়ার সানস্ক্রিন SPF 50+','neutrogena-ultra-sheer-sunscreen-spf-50','DEMO-NEUTROGENA',NULL,NULL,NULL,NULL,'88 ml','tube','Neutrogena Ultra Sheer Sunscreen SPF 50+ — genuine product from Johnson\'s Baby.','Genuine Neutrogena Ultra Sheer Sunscreen SPF 50+ from Johnson\'s Baby.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,1450.00,1290.00,1057.80,'none',0.00,0.00,NULL,0,0,1,35,10,1,NULL,150,'active',NULL,1,348,142,0.00,0,'Neutrogena Ultra Sheer Sunscreen SPF 50+ — buy online','Order Neutrogena Ultra Sheer Sunscreen SPF 50+ online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(73,10,12,28,'general','Himalaya Purifying Neem Face Wash','হিমালয়া পিউরিফাইং নিম ফেস ওয়াশ','himalaya-purifying-neem-face-wash','DEMO-HIMALAYA-FW',NULL,NULL,NULL,NULL,'100 ml','tube','Himalaya Purifying Neem Face Wash — genuine product from Himalaya.','Genuine Himalaya Purifying Neem Face Wash from Himalaya.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,320.00,295.00,241.90,'none',0.00,0.00,NULL,0,0,1,75,10,1,NULL,150,'active',NULL,0,259,87,0.00,0,'Himalaya Purifying Neem Face Wash — buy online','Order Himalaya Purifying Neem Face Wash online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(74,NULL,18,26,'general','Durex Extra Thin Condoms','ডিউরেক্স এক্সট্রা থিন কনডম','durex-extra-thin-condoms','DEMO-DUREX',NULL,NULL,NULL,NULL,'3 pcs','pack','Durex Extra Thin Condoms — genuine product from Reckitt.','Genuine Durex Extra Thin Condoms from Reckitt.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,150.00,140.00,114.80,'none',0.00,0.00,NULL,0,0,1,100,10,1,NULL,150,'active',NULL,0,830,167,0.00,0,'Durex Extra Thin Condoms — buy online','Order Durex Extra Thin Condoms online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL),(75,NULL,4,28,'otc','Himalaya Tulasi Tablets','হিমালয়া তুলসি ট্যাবলেট','himalaya-tulasi-tablets-250-mg','DEMO-TULSI',NULL,'Holy Basil (Tulsi) extract','250 mg','Tablet','60 tablets','bottle','Himalaya Tulasi Tablets — genuine product from Himalaya.','Genuine Himalaya Tulasi Tablets from Himalaya.\n\nDemo product: details are for illustration only.',NULL,NULL,NULL,420.00,399.00,327.18,'none',0.00,0.00,NULL,0,0,1,40,10,1,NULL,150,'active',NULL,0,820,20,0.00,0,'Himalaya Tulasi Tablets 250 mg — buy online','Order Himalaya Tulasi Tablets online with home delivery across Bangladesh.',NULL,NULL,'2026-11-21 03:28:01','2026-11-21 03:28:02',NULL);
/*!40000 ALTER TABLE `products` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `product_images`
--

DROP TABLE IF EXISTS `product_images`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `product_images` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint(20) unsigned NOT NULL,
  `path` varchar(255) NOT NULL,
  `alt` varchar(255) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_primary` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_product_images_product` (`product_id`,`sort_order`),
  CONSTRAINT `fk_product_images_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=47 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_images`
--

LOCK TABLES `product_images` WRITE;
/*!40000 ALTER TABLE `product_images` DISABLE KEYS */;
INSERT INTO `product_images` VALUES (6,38,'uploads/demo/p-napa500.svg','Napa 500',0,1,'2026-11-21 03:28:01'),(7,39,'uploads/demo/p-napaextra.svg','Napa Extra',0,1,'2026-11-21 03:28:01'),(8,40,'uploads/demo/p-ace500.svg','Ace 500',0,1,'2026-11-21 03:28:01'),(9,41,'uploads/demo/p-ace-plus.svg','Ace Plus',0,1,'2026-11-21 03:28:01'),(10,42,'uploads/demo/p-fexo120.svg','Fexo 120',0,1,'2026-11-21 03:28:01'),(11,43,'uploads/demo/p-alatrol.svg','Alatrol',0,1,'2026-11-21 03:28:01'),(12,44,'uploads/demo/p-seclo20.svg','Seclo 20',0,1,'2026-11-21 03:28:01'),(13,45,'uploads/demo/p-sergel20.svg','Sergel 20',0,1,'2026-11-21 03:28:01'),(14,46,'uploads/demo/p-maxpro20.svg','Maxpro 20',0,1,'2026-11-21 03:28:01'),(15,47,'uploads/demo/p-losectil20.svg','Losectil 20',0,1,'2026-11-21 03:28:01'),(16,48,'uploads/demo/p-monas10.svg','Monas 10',0,1,'2026-11-21 03:28:01'),(17,49,'uploads/demo/p-azithrocin.svg','Azithrocin 500',0,1,'2026-11-21 03:28:01'),(18,50,'uploads/demo/p-bizoran.svg','Bislol 2.5',0,1,'2026-11-21 03:28:01'),(19,51,'uploads/demo/p-comet500.svg','Comet 500',0,1,'2026-11-21 03:28:01'),(20,52,'uploads/demo/p-orsaline.svg','Orsaline-N',0,1,'2026-11-21 03:28:01'),(21,53,'uploads/demo/p-savlon.svg','Savlon Antiseptic Liquid',0,1,'2026-11-21 03:28:01'),(22,54,'uploads/demo/p-bandage.svg','Elastic Crepe Bandage 4 inch',0,1,'2026-11-21 03:28:01'),(23,55,'uploads/demo/p-accuchek.svg','Accu-Chek Active Glucometer',0,1,'2026-11-21 03:28:01'),(24,56,'uploads/demo/p-accustrips.svg','Accu-Chek Active Test Strips',0,1,'2026-11-21 03:28:01'),(25,57,'uploads/demo/p-bpmonitor.svg','Omron HEM-7120 BP Monitor',0,1,'2026-11-21 03:28:01'),(26,58,'uploads/demo/p-thermo.svg','Omron Digital Thermometer MC-246',0,1,'2026-11-21 03:28:01'),(27,59,'uploads/demo/p-mask.svg','Surgical Face Mask (3 ply)',0,1,'2026-11-21 03:28:01'),(28,60,'uploads/demo/p-cerelac.svg','Nestlé Cerelac Wheat & Milk',0,1,'2026-11-21 03:28:01'),(29,61,'uploads/demo/p-jbaby-lotion.svg','Johnson\'s Baby Lotion',0,1,'2026-11-21 03:28:01'),(30,62,'uploads/demo/p-jbaby-shampoo.svg','Johnson\'s Baby Shampoo',0,1,'2026-11-21 03:28:01'),(31,63,'uploads/demo/p-diaper.svg','Baby Diaper Pant (Medium)',0,1,'2026-11-21 03:28:01'),(32,64,'uploads/demo/p-filwel.svg','Filwel Gold',0,1,'2026-11-21 03:28:01'),(33,65,'uploads/demo/p-ceevit.svg','Ceevit 250',0,1,'2026-11-21 03:28:01'),(34,66,'uploads/demo/p-calbo-d.svg','Calbo-D',0,1,'2026-11-21 03:28:01'),(35,67,'uploads/demo/p-horlicks.svg','Horlicks Health Drink',0,1,'2026-11-21 03:28:01'),(36,68,'uploads/demo/p-sensodyne.svg','Sensodyne Fresh Mint Toothpaste',0,1,'2026-11-21 03:28:01'),(37,69,'uploads/demo/p-dettol-soap.svg','Dettol Original Soap',0,1,'2026-11-21 03:28:01'),(38,70,'uploads/demo/p-dettol-handwash.svg','Dettol Hand Wash Refill',0,1,'2026-11-21 03:28:01'),(39,71,'uploads/demo/p-whisper.svg','Whisper Ultra Clean Sanitary Pad',0,1,'2026-11-21 03:28:01'),(40,72,'uploads/demo/p-neutrogena.svg','Neutrogena Ultra Sheer Sunscreen SPF 50+',0,1,'2026-11-21 03:28:01'),(41,73,'uploads/demo/p-himalaya-fw.svg','Himalaya Purifying Neem Face Wash',0,1,'2026-11-21 03:28:01'),(42,74,'uploads/demo/p-durex.svg','Durex Extra Thin Condoms',0,1,'2026-11-21 03:28:01'),(43,75,'uploads/demo/p-tulsi.svg','Himalaya Tulasi Tablets',0,1,'2026-11-21 03:28:01');
/*!40000 ALTER TABLE `product_images` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-24  0:25:10
