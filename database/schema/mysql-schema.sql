
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `accepted_usages`;
/*!50001 DROP VIEW IF EXISTS `accepted_usages`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `accepted_usages` AS SELECT 
 1 AS `reference_id`,
 1 AS `publish_year`,
 1 AS `parent_taxon_name_id`,
 1 AS `taxon_name_id`,
 1 AS `properties`,
 1 AS `usage_id`,
 1 AS `usage_status`,
 1 AS `rownum`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `all_models`;
/*!50001 DROP VIEW IF EXISTS `all_models`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `all_models` AS SELECT 
 1 AS `id`,
 1 AS `title`,
 1 AS `n`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `api_citations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_citations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `reference_id` int DEFAULT NULL,
  `author` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `short_author` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '學名變遷作者顯示',
  `content` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `publish_date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reference_id` (`reference_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_common_name`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_common_name` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `taxon_id` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_primary` tinyint DEFAULT NULL,
  `name_c` tinytext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `taxon_id` (`taxon_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_conservation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_conservation` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `taxon_id` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `iucn_taxon_id` varchar(20) DEFAULT NULL,
  `iucn_category` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `iucn_criteria` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `iucn_assessment_date` date DEFAULT NULL,
  `iucn_note` json DEFAULT NULL,
  `cites_id` int DEFAULT NULL,
  `cites_listing` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cites_note` json DEFAULT NULL,
  `protected_category` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `protected_note` json DEFAULT NULL,
  `red_category` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `red_note` json DEFAULT NULL,
  `sensitive_default` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sensitive_suggest` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sensitive_note` json DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `taxon_id` (`taxon_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_for_solr`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_for_solr` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `taxon_id` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `content` json DEFAULT NULL,
  `update_type` enum('partial','full') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'partial',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `taxon_id` (`taxon_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_links` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` char(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `source` char(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `url_prefix` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `update_required` tinyint(1) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `category` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_namecode`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_namecode` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `taxon_name_id` int DEFAULT NULL,
  `namecode` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '原TaiCOL namecode',
  PRIMARY KEY (`id`),
  KEY `taxon_name_id` (`taxon_name_id`),
  KEY `namecode` (`namecode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_names`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_names` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `taxon_name_id` int unsigned NOT NULL,
  `formatted_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name_author` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `taxon_name_id` (`taxon_name_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_taxon`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_taxon` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `taxon_id` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rank_id` smallint unsigned DEFAULT NULL COMMENT '階層',
  `accepted_taxon_name_id` mediumint unsigned NOT NULL COMMENT '接受學名id',
  `is_hybrid` tinyint unsigned DEFAULT NULL,
  `is_endemic` tinyint unsigned DEFAULT NULL,
  `is_fossil` tinyint unsigned DEFAULT NULL,
  `is_terrestrial` tinyint unsigned DEFAULT NULL,
  `is_freshwater` tinyint unsigned DEFAULT NULL,
  `is_brackish` tinyint unsigned DEFAULT NULL,
  `is_marine` tinyint unsigned DEFAULT NULL,
  `links` json DEFAULT NULL COMMENT '相關連結',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `is_deleted` tinyint DEFAULT '0',
  `parent_taxon_id` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `new_taxon_id` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_in_taiwan` tinyint DEFAULT NULL,
  `is_cultured` tinyint DEFAULT '0',
  `not_official` tinyint DEFAULT '0',
  `main_alien_type` varchar(20) DEFAULT NULL,
  `alien_note` json DEFAULT NULL,
  `taieol_images` json DEFAULT NULL,
  `fixed_taxon_name_id` mediumint unsigned NOT NULL,
  `fixed_reference_usage_id` mediumint unsigned NOT NULL,
  `fixed_reference_id` mediumint unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `taxon_id_2` (`taxon_id`),
  KEY `taxon_id` (`taxon_id`),
  KEY `accepted_taxon_name_id` (`accepted_taxon_name_id`),
  KEY `is_deleted` (`is_deleted`),
  KEY `is_in_taiwan` (`is_in_taiwan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_taxon_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_taxon_history` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `taxon_id` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type` int DEFAULT NULL COMMENT '變更類型',
  `note` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '網頁上顯示',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `reference_usage_id` int DEFAULT NULL,
  `reference_id` int DEFAULT NULL,
  `taxon_name_id` int DEFAULT NULL,
  `accepted_taxon_name_id` int DEFAULT NULL,
  `is_deleted` tinyint DEFAULT '0',
  `user_id` bigint DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `taxon_id` (`taxon_id`),
  KEY `type` (`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_taxon_issue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_taxon_issue` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `taxon_id` varchar(8) COLLATE utf8mb4_unicode_ci NOT NULL,
  `issue_code` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `severity` enum('high','medium','low') COLLATE utf8mb4_unicode_ci NOT NULL,
  `issue_detail` json DEFAULT NULL,
  `is_solved` tinyint unsigned NOT NULL DEFAULT '0',
  `ignore` tinyint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_taxon_issue` (`taxon_id`,`issue_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_taxon_tree`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_taxon_tree` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `taxon_id` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `path` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `parent_taxon_id` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lin_path` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `lin_parent_taxon_id` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tree_stat` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `taxon_id_unique` (`taxon_id`),
  KEY `taxon_id` (`taxon_id`),
  KEY `parent_taxon_id` (`parent_taxon_id`),
  KEY `lin_parent_taxon_id` (`lin_parent_taxon_id`),
  FULLTEXT KEY `path` (`path`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_taxon_usages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_taxon_usages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `reference_usage_id` int unsigned DEFAULT NULL COMMENT '對應reference_usages表',
  `taxon_name_id` int DEFAULT NULL,
  `parent_taxon_name_id` int DEFAULT NULL,
  `taxon_id` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_latest` tinyint unsigned NOT NULL COMMENT '對應文獻是否為最新',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `is_deleted` tinyint DEFAULT '0',
  `reference_id` int DEFAULT NULL,
  `accepted_taxon_name_id` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `taxon_id` (`taxon_id`),
  KEY `is_deleted` (`is_deleted`),
  KEY `taxon_name_id` (`taxon_name_id`),
  KEY `reference_usage_id` (`reference_usage_id`),
  KEY `accepted_taxon_name_id` (`accepted_taxon_name_id`),
  KEY `reference_id` (`reference_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_update_job_watermark`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_update_job_watermark` (
  `job` varchar(32) COLLATE utf8mb4_general_ci NOT NULL,
  `source_max` datetime NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`job`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_update_logic_issue`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_update_logic_issue` (
  `id` int NOT NULL AUTO_INCREMENT,
  `run_id` int NOT NULL,
  `step` varchar(50) NOT NULL,
  `issue` varchar(255) NOT NULL,
  `key_type` varchar(30) NOT NULL,
  `key_value` varchar(50) DEFAULT NULL,
  `taxon_name_ids` text,
  `reference_ids` text,
  `ru_ids` mediumtext,
  `detail` text,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_run` (`run_id`),
  CONSTRAINT `fk_logic_issue_run` FOREIGN KEY (`run_id`) REFERENCES `api_update_run` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_update_run`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_update_run` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mode` varchar(20) NOT NULL DEFAULT 'update',
  `trigger_by` varchar(20) NOT NULL DEFAULT 'cron',
  `user_id` int DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'running',
  `issue_count` int NOT NULL DEFAULT '0',
  `export_path` varchar(255) DEFAULT NULL,
  `message` text,
  `started_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `finished_at` datetime DEFAULT NULL,
  `running_lock` tinyint GENERATED ALWAYS AS (if((`status` = _utf8mb4'running'),1,NULL)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_running_lock` (`running_lock`),
  KEY `idx_status_started` (`status`,`started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_update_watermark`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_update_watermark` (
  `id` int NOT NULL AUTO_INCREMENT,
  `watermark` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_usage_check`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_usage_check` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `reference_usage_id` int unsigned DEFAULT '0',
  `error_type` tinyint unsigned DEFAULT '0',
  `is_whitelist` tinyint unsigned DEFAULT '0',
  `is_checked` tinyint unsigned DEFAULT '0',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `autonym_group` int DEFAULT '0',
  `object_group` int DEFAULT '0',
  `accepted_taxon_name_id` int DEFAULT '0',
  `taxon_name_id` int DEFAULT '0',
  `reference_id` int DEFAULT '0',
  `whitelist_type` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `index_check_usages` (`reference_usage_id`,`accepted_taxon_name_id`,`taxon_name_id`,`reference_id`,`error_type`,`autonym_group`,`object_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_web_stat`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_web_stat` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `taxon_id` varchar(10000) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `count` int DEFAULT NULL,
  `total_count` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_web_table`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_web_table` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `path` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `taxon_id` varchar(10000) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `count` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `total_count` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `provider` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `book_person`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `book_person` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `person_id` int unsigned NOT NULL,
  `book_id` int unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `book_person_person_id_foreign` (`person_id`),
  KEY `book_person_book_id_foreign` (`book_id`),
  CONSTRAINT `book_person_book_id_foreign` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`),
  CONSTRAINT `book_person_person_id_foreign` FOREIGN KEY (`person_id`) REFERENCES `persons` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `books`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `books` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title_abbreviation` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `isbn` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `issn_print` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `issn_electronic` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `publisher` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `country_id` smallint unsigned DEFAULT NULL,
  `city` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `is_publish` tinyint unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `books_title_unique` (`title`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `countries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `countries` (
  `numeric_code` smallint unsigned NOT NULL,
  `alpha-2_code` char(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `alpha-3_code` char(3) COLLATE utf8mb4_unicode_ci NOT NULL,
  `display` json NOT NULL,
  `is_independent` tinyint unsigned NOT NULL,
  UNIQUE KEY `countries_numeric_code_unique` (`numeric_code`),
  UNIQUE KEY `countries_alpha_2_code_unique` (`alpha-2_code`),
  UNIQUE KEY `countries_alpha_3_code_unique` (`alpha-3_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `connection` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `favorite_folders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `favorite_folders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `favorite_folders_user_id_foreign` (`user_id`),
  CONSTRAINT `favorite_folders_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `favorite_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `favorite_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `favorite_folder_id` bigint unsigned NOT NULL,
  `collectable_id` bigint unsigned NOT NULL COMMENT '1: Usage 2: 學名, 3:文獻',
  `collectable_type` bigint unsigned NOT NULL,
  `order` int unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `favorite_items_favorite_folder_id_foreign` (`favorite_folder_id`),
  CONSTRAINT `favorite_items_favorite_folder_id_foreign` FOREIGN KEY (`favorite_folder_id`) REFERENCES `favorite_folders` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `favorite_mine_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `favorite_mine_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `collectable_id` bigint unsigned NOT NULL COMMENT '1: Usage 2: 學名, 3:文獻',
  `collectable_type` bigint unsigned NOT NULL,
  `user_id` bigint DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `import_ai_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `import_ai_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `job_type` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('added','pending','processing','completed','failed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `user_id` bigint unsigned DEFAULT NULL,
  `file_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_uri` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `error_message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `metadata` json DEFAULT NULL,
  `import_to_id` int DEFAULT NULL COMMENT '對應reference/namespace的id',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `import_ai_logs_user_id_created_at_index` (`user_id`,`created_at`),
  KEY `import_ai_logs_status_created_at_index` (`status`,`created_at`),
  CONSTRAINT `import_ai_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `import_checklist_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `import_checklist_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `namespace_id` int NOT NULL,
  `only_in_taiwan` tinyint unsigned NOT NULL,
  `exclude_cultured` tinyint unsigned NOT NULL,
  `filter_method` json NOT NULL,
  `user_id` bigint NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `included_references` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `import_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `import_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type` enum('taxon_name','reference','person','namespace_usage','namespace_usage_ai') NOT NULL,
  `status` enum('pending','processing','completed','failed','cancelled','awaiting_names') NOT NULL DEFAULT 'pending',
  `phase` varchar(20) DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `file_path` varchar(255) NOT NULL,
  `context` json DEFAULT NULL,
  `original_filename` varchar(255) DEFAULT NULL,
  `error_file_path` varchar(255) DEFAULT NULL,
  `total_rows` int DEFAULT NULL,
  `processed_rows` int NOT NULL DEFAULT '0',
  `success_count` int DEFAULT NULL,
  `error_message` text,
  `started_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `dismissed_at` timestamp NULL DEFAULT NULL,
  `cancel_requested_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `import_logs_user_id_created_at_index` (`user_id`,`created_at`),
  KEY `import_logs_type_status_index` (`type`,`status`),
  CONSTRAINT `import_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `import_usage_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `import_usage_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference_id` bigint DEFAULT NULL,
  `action` tinyint unsigned NOT NULL COMMENT '1. append 2. overwrite',
  `user_id` bigint NOT NULL,
  `note` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `old_value` json DEFAULT NULL,
  `new_value` json DEFAULT NULL,
  `columns` text COLLATE utf8mb4_unicode_ci,
  `reference_usage_id` int unsigned DEFAULT NULL,
  `taxon_name_id` int unsigned DEFAULT NULL,
  `action_log_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `import_usage_logs_reference_usage_id_foreign` (`reference_usage_id`),
  KEY `import_usage_logs_taxon_name_id_foreign` (`taxon_name_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `indications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `indications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `definition` json NOT NULL,
  `abbreviation` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `format_pattern` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `indications_title_unique` (`title`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `type` tinyint unsigned NOT NULL COMMENT '1. taxonname, 2.reference, 3.person',
  `action` tinyint unsigned NOT NULL COMMENT '1. create, 2.update',
  `columns` text COLLATE utf8mb4_unicode_ci,
  `user_id` bigint NOT NULL,
  `model_id` bigint DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `my_namespace_usages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `my_namespace_usages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `parent_taxon_name_id` int unsigned DEFAULT NULL COMMENT '上階層',
  `namespace_id` int unsigned NOT NULL,
  `taxon_name_id` int unsigned NOT NULL,
  `status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '地位',
  `is_title` tinyint unsigned NOT NULL COMMENT '是標題',
  `is_indent` tinyint unsigned NOT NULL COMMENT '縮排',
  `is_for_publish` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '是發佈 usage',
  `group` smallint unsigned NOT NULL DEFAULT '0' COMMENT '同一組會有相同 id',
  `show_page` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `figure` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `order` smallint unsigned NOT NULL,
  `name_remark` text COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '建議寫法',
  `custom_name_remark` text COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '建議寫法',
  `per_usages` json NOT NULL,
  `type_specimens` json NOT NULL COMMENT '模式',
  `properties` json NOT NULL COMMENT '其他(標註)',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `taxon_n` (`taxon_name_id`),
  KEY `namespace_id` (`namespace_id`),
  KEY `my_namespace_usages_group` (`group`),
  CONSTRAINT `my_namespace_usages_namespace_id_foreign` FOREIGN KEY (`namespace_id`) REFERENCES `my_namespaces` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `my_namespaces`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `my_namespaces` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `is_valid` tinyint DEFAULT NULL,
  `type` tinyint unsigned NOT NULL DEFAULT '0',
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `reference_id` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `my_namespaces_user_id_foreign` (`user_id`),
  CONSTRAINT `my_namespaces_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nomenclature_rank`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `nomenclature_rank` (
  `id` smallint unsigned NOT NULL AUTO_INCREMENT,
  `rank_id` smallint unsigned NOT NULL,
  `nomenclature_id` tinyint unsigned NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nomenclature_taxon_name`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `nomenclature_taxon_name` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `taxon_name_id` int unsigned NOT NULL,
  `nomenclature_id` tinyint unsigned NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `nomenclatures`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `nomenclatures` (
  `id` tinyint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `display` json NOT NULL,
  `settings` json NOT NULL,
  `group` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_disabled` tinyint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `password_resets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_resets` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  KEY `password_resets_email_index` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `person_reference`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `person_reference` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `person_id` int unsigned NOT NULL,
  `reference_id` int unsigned NOT NULL,
  `order` tinyint DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `person_reference_person_id_foreign` (`person_id`),
  KEY `person_reference_reference_id_foreign` (`reference_id`),
  CONSTRAINT `person_reference_person_id_foreign` FOREIGN KEY (`person_id`) REFERENCES `persons` (`id`),
  CONSTRAINT `person_reference_reference_id_foreign` FOREIGN KEY (`reference_id`) REFERENCES `references` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `person_taxon_name`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `person_taxon_name` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `person_id` int unsigned NOT NULL,
  `taxon_name_id` int unsigned NOT NULL,
  `order` tinyint unsigned NOT NULL DEFAULT '0',
  `role` tinyint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `person_taxon_name_person_id_foreign` (`person_id`),
  KEY `person_taxon_name_taxon_name_id_foreign` (`taxon_name_id`),
  CONSTRAINT `person_taxon_name_person_id_foreign` FOREIGN KEY (`person_id`) REFERENCES `persons` (`id`),
  CONSTRAINT `person_taxon_name_taxon_name_id_foreign` FOREIGN KEY (`taxon_name_id`) REFERENCES `taxon_names` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personal_access_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `personal_access_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `tokenable_id` bigint unsigned NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `abilities` text COLLATE utf8mb4_unicode_ci,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `persons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `persons` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `last_name` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `first_name` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `middle_name` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `abbreviation_name` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `original_full_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `other_names` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `year_birth` varchar(4) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `year_death` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `year_publication` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `country_numeric_code` smallint DEFAULT NULL,
  `biology_departments` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `biological_group` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `user_id` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `is_deleted` tinyint(1) GENERATED ALWAYS AS (if((`deleted_at` is null),0,1)) VIRTUAL,
  `search_raw` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `idx_person_names` (`last_name`,`first_name`,`middle_name`,`year_birth`),
  FULLTEXT KEY `last_name` (`last_name`),
  FULLTEXT KEY `first_name` (`first_name`),
  FULLTEXT KEY `middle_name` (`middle_name`),
  FULLTEXT KEY `idx_search_raw` (`search_raw`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ranks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ranks` (
  `id` smallint unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `abbreviation` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `display` json NOT NULL,
  `is_highlight` tinyint unsigned NOT NULL DEFAULT '0',
  `order` smallint unsigned NOT NULL DEFAULT '0',
  `parent_group` int DEFAULT NULL,
  `sub_group` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ranks_key_unique` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reference_usages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reference_usages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `parent_taxon_name_id` int unsigned DEFAULT NULL COMMENT '上階層',
  `reference_id` int unsigned NOT NULL COMMENT '文獻',
  `taxon_name_id` int unsigned NOT NULL COMMENT '學名',
  `accepted_taxon_name_id` int unsigned DEFAULT NULL COMMENT '接受學名',
  `status` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '地位',
  `is_title` tinyint unsigned NOT NULL COMMENT '是標題',
  `is_indent` tinyint unsigned NOT NULL COMMENT '縮排',
  `is_for_publish` tinyint unsigned NOT NULL DEFAULT '0' COMMENT '是發布 usage',
  `group` int unsigned NOT NULL COMMENT '同一組',
  `show_page` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `figure` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `name_remark` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '建議寫法',
  `custom_name_remark` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '建議寫法',
  `per_usages` json NOT NULL,
  `type_specimens` json NOT NULL COMMENT '模式',
  `properties` json NOT NULL COMMENT '其他(標註)',
  `order` tinyint unsigned NOT NULL COMMENT '排序',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `reference_usages_reference_id_foreign` (`reference_id`),
  KEY `reference_usages_taxon_name_id_foreign` (`taxon_name_id`),
  KEY `reference_usages_parent_taxon_name_id_foreign` (`parent_taxon_name_id`),
  KEY `reference_usages_group` (`group`),
  CONSTRAINT `reference_usages_reference_id_foreign` FOREIGN KEY (`reference_id`) REFERENCES `references` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `references`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `references` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `cover_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '封面',
  `type` tinyint unsigned NOT NULL COMMENT '1. 期刊 2.書籍文章 3.書籍 4. Backbone',
  `title` varchar(1000) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `subtitle` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `publish_year` varchar(4) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '發表年份',
  `language` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '語言',
  `properties` json NOT NULL COMMENT '其他欄位',
  `note` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '備註',
  `is_publish` tinyint unsigned NOT NULL,
  `book_id` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `is_publish_idx` (`is_publish`),
  FULLTEXT KEY `title` (`title`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `taicol_tree`;
/*!50001 DROP VIEW IF EXISTS `taicol_tree`*/;
SET @saved_cs_client     = @@character_set_client;
/*!50503 SET character_set_client = utf8mb4 */;
/*!50001 CREATE VIEW `taicol_tree` AS SELECT 
 1 AS `taxon_name_id`,
 1 AS `usage_id`,
 1 AS `reference_id`,
 1 AS `path`,
 1 AS `root_taxon_name_id`,
 1 AS `name`,
 1 AS `rank_id`*/;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `taxon_name_hybrid_parent`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `taxon_name_hybrid_parent` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `taxon_name_id` int unsigned NOT NULL,
  `parent_taxon_name_id` int unsigned NOT NULL,
  `order` tinyint DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `taxon_name_hybrid_parent_taxon_name_id_foreign` (`taxon_name_id`),
  KEY `taxon_name_hybrid_parent_parent_taxon_name_id_foreign` (`parent_taxon_name_id`),
  CONSTRAINT `taxon_name_hybrid_parent_parent_taxon_name_id_foreign` FOREIGN KEY (`parent_taxon_name_id`) REFERENCES `taxon_names` (`id`),
  CONSTRAINT `taxon_name_id_foreign` FOREIGN KEY (`taxon_name_id`) REFERENCES `taxon_names` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `taxon_names`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `taxon_names` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `rank_id` smallint unsigned NOT NULL COMMENT '階層',
  `nomenclature_id` tinyint unsigned NOT NULL COMMENT '命名規約',
  `reference_id` int unsigned DEFAULT NULL COMMENT '發表文獻',
  `original_taxon_name_id` int unsigned DEFAULT NULL COMMENT '基礎名/原始組合名學名',
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '學名',
  `_authorship` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '命名者',
  `formatted_authors` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '命名者',
  `type_specimens` json NOT NULL COMMENT '模型標本',
  `publish_year` char(4) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '發表年份',
  `properties` json NOT NULL COMMENT '其他欄位',
  `note` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '描述',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `is_publish` tinyint unsigned NOT NULL DEFAULT '1',
  `autonym_group` int DEFAULT NULL,
  `object_group` int DEFAULT NULL,
  `search_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '學名for search',
  `kingdom_taxon_name_id` int unsigned DEFAULT NULL COMMENT '界學名',
  `spelling_variation` int DEFAULT NULL,
  `replacement_name` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_name` (`nomenclature_id`,`rank_id`,`name`,`reference_id`,`deleted_at`),
  KEY `taxon_names_nomenclature_id_foreign` (`nomenclature_id`),
  KEY `taxon_names_rank_id_foreign` (`rank_id`),
  KEY `taxon_names_original_taxon_name_id_foreign` (`original_taxon_name_id`),
  KEY `taxon_names_name` (`name`),
  KEY `taxon_names_object_group` (`object_group`),
  KEY `taxon_names_search_name` (`search_name`),
  KEY `taxon_names_ibfk_5` (`kingdom_taxon_name_id`),
  FULLTEXT KEY `search_name` (`search_name`),
  FULLTEXT KEY `name` (`name`),
  CONSTRAINT `taxon_names_ibfk_1` FOREIGN KEY (`nomenclature_id`) REFERENCES `nomenclatures` (`id`),
  CONSTRAINT `taxon_names_ibfk_3` FOREIGN KEY (`rank_id`) REFERENCES `ranks` (`id`),
  CONSTRAINT `taxon_names_ibfk_4` FOREIGN KEY (`original_taxon_name_id`) REFERENCES `taxon_names` (`id`),
  CONSTRAINT `taxon_names_ibfk_5` FOREIGN KEY (`kingdom_taxon_name_id`) REFERENCES `taxon_names` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tmp_namespace_usages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tmp_namespace_usages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `parent_taxon_name_id` int unsigned DEFAULT NULL COMMENT '上階層',
  `tmp_checklist_id` int unsigned NOT NULL,
  `taxon_name_id` int unsigned NOT NULL,
  `status` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '地位',
  `group` smallint unsigned NOT NULL DEFAULT '0' COMMENT '同一組會有相同 id',
  `order` smallint unsigned NOT NULL,
  `per_usages` json NOT NULL,
  `type_specimens` json NOT NULL COMMENT '模式',
  `properties` json NOT NULL COMMENT '其他(標註)',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `update_job_notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `update_job_notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `service_env` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '更新服務的 APP_ENV（prod／dev）',
  `job_id` int unsigned NOT NULL COMMENT '更新服務的 job id',
  `job_created_at` varchar(19) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'job 建立時間；jobs.sqlite3 重建時 id 會重來，一起當鍵',
  `job` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'blocked／failed',
  `current_step` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `message` text COLLATE utf8mb4_unicode_ci,
  `recipients` text COLLATE utf8mb4_unicode_ci COMMENT '寄出的收件人（逗號分隔）',
  `sent_at` timestamp NULL DEFAULT NULL COMMENT '寄出時間；NULL＝還沒寄成功',
  `error` text COLLATE utf8mb4_unicode_ci COMMENT '最後一次寄信失敗的訊息',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_update_job_notification` (`service_env`,`job_id`,`job_created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='更新服務 job blocked／failed 的通知紀錄（Step 07）';
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `role_id` tinyint NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `biology_departments` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `country_id` smallint unsigned DEFAULT NULL,
  `status` tinyint unsigned NOT NULL DEFAULT '0',
  `remember_token` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  KEY `users_country_id_foreign` (`country_id`),
  CONSTRAINT `users_country_id_foreign` FOREIGN KEY (`country_id`) REFERENCES `countries` (`numeric_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50001 DROP VIEW IF EXISTS `accepted_usages`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_0900_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY DEFINER */
/*!50001 VIEW `accepted_usages` AS select `t`.`reference_id` AS `reference_id`,`t`.`publish_year` AS `publish_year`,`t`.`parent_taxon_name_id` AS `parent_taxon_name_id`,`t`.`taxon_name_id` AS `taxon_name_id`,`t`.`properties` AS `properties`,`t`.`usage_id` AS `usage_id`,`t`.`usage_status` AS `usage_status`,`t`.`rownum` AS `rownum` from (select `a`.`reference_id` AS `reference_id`,`a`.`publish_year` AS `publish_year`,`a`.`parent_taxon_name_id` AS `parent_taxon_name_id`,`a`.`taxon_name_id` AS `taxon_name_id`,`a`.`properties` AS `properties`,`a`.`usage_id` AS `usage_id`,`a`.`usage_status` AS `usage_status`,row_number() OVER (PARTITION BY `a`.`taxon_name_id` ORDER BY `a`.`publish_year` desc,`a`.`usage_id` desc )  AS `rownum` from (select `references`.`id` AS `reference_id`,`references`.`publish_year` AS `publish_year`,`reference_usages`.`parent_taxon_name_id` AS `parent_taxon_name_id`,`reference_usages`.`taxon_name_id` AS `taxon_name_id`,`reference_usages`.`properties` AS `properties`,`reference_usages`.`id` AS `usage_id`,`reference_usages`.`status` AS `usage_status` from (`reference_usages` join `references` on((`reference_usages`.`reference_id` = `references`.`id`))) where (`reference_usages`.`status` = 'accepted')) `a`) `t` where (`t`.`rownum` = 1) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `all_models`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_0900_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY DEFINER */
/*!50001 VIEW `all_models` AS select `references`.`id` AS `id`,`references`.`title` AS `title`,'reference' AS `n` from `references` where ((`references`.`deleted_at` is null) and (`references`.`is_publish` = 1)) union select `persons`.`id` AS `id`,concat(`persons`.`last_name`,', ',`persons`.`first_name`,' ',`persons`.`middle_name`) AS `title`,('person' collate utf8mb4_unicode_ci) AS `n` from `persons` where (`persons`.`deleted_at` is null) union select `taxon_names`.`id` AS `id`,`taxon_names`.`name` AS `title`,'taxon_name' AS `n` from `taxon_names` where ((`taxon_names`.`deleted_at` is null) and (`taxon_names`.`is_publish` = 1)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `taicol_tree`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_0900_ai_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY DEFINER */
/*!50001 VIEW `taicol_tree` AS with recursive `find_ancestor` (`taxon_name_id`,`usage_id`,`reference_id`,`path`,`root_taxon_name_id`) as (select `accepted_usages`.`taxon_name_id` AS `taxon_name_id`,`accepted_usages`.`usage_id` AS `usage_id`,`accepted_usages`.`reference_id` AS `reference_id`,cast(`accepted_usages`.`taxon_name_id` as char(50) charset utf8mb4) AS `path`,`accepted_usages`.`taxon_name_id` AS `root_taxon_name_id` from `accepted_usages` where (`accepted_usages`.`parent_taxon_name_id` is null) union all select `c`.`taxon_name_id` AS `taxon_name_id`,`c`.`usage_id` AS `usage_id`,`c`.`reference_id` AS `reference_id`,concat(cast(`c`.`taxon_name_id` as char(50) charset utf8mb4),'>',`cp`.`path`) AS `concat(cast(c.taxon_name_id as CHAR(50)) , '>',  path)`,`cp`.`root_taxon_name_id` AS `root_taxon_name_id` from (`find_ancestor` `cp` join `accepted_usages` `c` on((`cp`.`taxon_name_id` = `c`.`parent_taxon_name_id`)))) select `find_ancestor`.`taxon_name_id` AS `taxon_name_id`,`find_ancestor`.`usage_id` AS `usage_id`,`find_ancestor`.`reference_id` AS `reference_id`,`find_ancestor`.`path` AS `path`,`find_ancestor`.`root_taxon_name_id` AS `root_taxon_name_id`,`taxon_names`.`name` AS `name`,`taxon_names`.`rank_id` AS `rank_id` from (`find_ancestor` left join `taxon_names` on((`taxon_names`.`id` = `find_ancestor`.`root_taxon_name_id`))) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

