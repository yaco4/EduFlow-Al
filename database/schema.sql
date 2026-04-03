-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- 主機： 127.0.0.1:3306
-- 產生時間： 2026-04-03 14:23:46
-- 伺服器版本： 8.4.7
-- PHP 版本： 8.2.29

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- 資料庫： `teachdb`
--
CREATE DATABASE IF NOT EXISTS `teachdb` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `teachdb`;

-- --------------------------------------------------------

--
-- 資料表結構 `administrator_account_login_time`
--

DROP TABLE IF EXISTS `administrator_account_login_time`;
CREATE TABLE IF NOT EXISTS `administrator_account_login_time` (
  `adm_acc_id` int NOT NULL AUTO_INCREMENT,
  `adm_acc_login_time` datetime NOT NULL,
  `adm_acc_logout_time` datetime NOT NULL,
  `adm_acc_state` int NOT NULL DEFAULT '0' COMMENT '0=登入成功、1=登入失敗',
  PRIMARY KEY (`adm_acc_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `attendance`
--

DROP TABLE IF EXISTS `attendance`;
CREATE TABLE IF NOT EXISTS `attendance` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL COMMENT '學生ID',
  `cour_id` int NOT NULL COMMENT '課程ID',
  `date` date NOT NULL COMMENT '出勤日期',
  `start_time` time DEFAULT NULL COMMENT '課程開始時間',
  `end_time` time DEFAULT NULL COMMENT '課程結束時間',
  `status` enum('出席','缺席','遲到') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `check_in_time` datetime DEFAULT NULL COMMENT '實際簽到時間',
  `check_out_time` datetime DEFAULT NULL COMMENT '實際簽退時間',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT '備註',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_cour_id` (`cour_id`),
  KEY `idx_date` (`date`),
  KEY `idx_status` (`status`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='出勤記錄表';

-- --------------------------------------------------------

--
-- 資料表結構 `attendance_records`
--

DROP TABLE IF EXISTS `attendance_records`;
CREATE TABLE IF NOT EXISTS `attendance_records` (
  `id` int NOT NULL AUTO_INCREMENT,
  `mem_id` int NOT NULL,
  `course_id` int NOT NULL,
  `attendance_date` date NOT NULL,
  `check_in_time` datetime DEFAULT NULL,
  `check_out_time` datetime DEFAULT NULL,
  `status` enum('present','absent','late','excused') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT 'absent',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `mem_id` (`mem_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `attendance_summary`
--

DROP TABLE IF EXISTS `attendance_summary`;
CREATE TABLE IF NOT EXISTS `attendance_summary` (
  `absent_count` decimal(23,0) DEFAULT NULL,
  `attendance_rate` decimal(29,2) DEFAULT NULL,
  `cour_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `cour_teacher` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `early_leave_count` decimal(23,0) DEFAULT NULL,
  `late_count` decimal(23,0) DEFAULT NULL,
  `present_count` decimal(23,0) DEFAULT NULL,
  `student_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `total_classes` bigint DEFAULT NULL,
  `user_id` int DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `camera_captures`
--

DROP TABLE IF EXISTS `camera_captures`;
CREATE TABLE IF NOT EXISTS `camera_captures` (
  `id` int NOT NULL AUTO_INCREMENT,
  `session_id` int NOT NULL,
  `tea_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `captured_at` datetime NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `thumb_path` varchar(255) DEFAULT NULL,
  `width` int DEFAULT NULL,
  `height` int DEFAULT NULL,
  `source` enum('webcam','video') NOT NULL DEFAULT 'webcam',
  PRIMARY KEY (`id`),
  KEY `idx_session_time` (`session_id`,`captured_at`),
  KEY `idx_teacher` (`tea_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `camera_capture_metrics`
--

DROP TABLE IF EXISTS `camera_capture_metrics`;
CREATE TABLE IF NOT EXISTS `camera_capture_metrics` (
  `id` int NOT NULL AUTO_INCREMENT,
  `capture_id` int NOT NULL,
  `session_id` int NOT NULL,
  `tea_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `captured_at` datetime NOT NULL,
  `motion_score` decimal(6,4) NOT NULL DEFAULT '0.0000',
  `active` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_session_time` (`session_id`,`captured_at`),
  KEY `idx_capture` (`capture_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `cancel_course`
--

DROP TABLE IF EXISTS `cancel_course`;
CREATE TABLE IF NOT EXISTS `cancel_course` (
  `can_id` int NOT NULL AUTO_INCREMENT,
  `mem_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `can_operation_date_and_time` datetime NOT NULL,
  `can_state` int NOT NULL DEFAULT '0' COMMENT '0=待處理、1=已通過、2=已取消',
  PRIMARY KEY (`can_id`),
  KEY `mem_id` (`mem_id`),
  KEY `cour_id` (`cour_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `cash_flow`
--

DROP TABLE IF EXISTS `cash_flow`;
CREATE TABLE IF NOT EXISTS `cash_flow` (
  `cas_id` int NOT NULL AUTO_INCREMENT,
  `mem_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `pay_id` int NOT NULL,
  `cas_cash_flow_type` int NOT NULL DEFAULT '0' COMMENT '0=收入、1=支出',
  `cas_amount` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `cas_transaction_date_and_time` datetime NOT NULL,
  `cas_payment_method` int NOT NULL DEFAULT '0' COMMENT '0=信用卡、1=現金、2=銀行轉帳、3=Line pay、4=其他',
  `cas_state` int NOT NULL DEFAULT '0' COMMENT '0=待處理、1=已通過、2=已取消',
  PRIMARY KEY (`cas_id`),
  KEY `mem_id` (`mem_id`),
  KEY `course_id` (`cour_id`),
  KEY `pay_id` (`pay_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `change_course`
--

DROP TABLE IF EXISTS `change_course`;
CREATE TABLE IF NOT EXISTS `change_course` (
  `cha_id` int NOT NULL AUTO_INCREMENT,
  `mem_id` int NOT NULL,
  `original_cour_id` int NOT NULL COMMENT '原課程',
  `new_cour_id` int NOT NULL COMMENT '新課程',
  `cha_operation_date_and_time` datetime NOT NULL,
  `cha_reason` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `cha_state` int NOT NULL DEFAULT '0' COMMENT '0=待處理、1=已通過、2=已拒絕',
  `cha_response` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `cha_status` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `original_time_group` int NOT NULL,
  `new_time_group` int NOT NULL,
  PRIMARY KEY (`cha_id`),
  KEY `mem_id` (`mem_id`),
  KEY `original_cour_id` (`original_cour_id`),
  KEY `new_cour_id` (`new_cour_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `check_ins`
--

DROP TABLE IF EXISTS `check_ins`;
CREATE TABLE IF NOT EXISTS `check_ins` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `check_in_date` date NOT NULL,
  `check_in_time` time NOT NULL,
  `status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `coupon`
--

DROP TABLE IF EXISTS `coupon`;
CREATE TABLE IF NOT EXISTS `coupon` (
  `coup_id` int NOT NULL AUTO_INCREMENT,
  `coup_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `coup_random_number` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `coup_description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `coup_discount_type` enum('fixed','percent') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'fixed',
  `coup_discount_value` decimal(10,2) NOT NULL DEFAULT '0.00',
  `coup_effective_time` datetime NOT NULL,
  `coup_expiration_time` datetime NOT NULL,
  `coup_state` int NOT NULL DEFAULT '0' COMMENT '0=未過期、1=已過期',
  PRIMARY KEY (`coup_id`),
  UNIQUE KEY `coup_random_number` (`coup_random_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `coupon_usage`
--

DROP TABLE IF EXISTS `coupon_usage`;
CREATE TABLE IF NOT EXISTS `coupon_usage` (
  `usage_id` int NOT NULL AUTO_INCREMENT,
  `mem_id` int NOT NULL,
  `coup_id` int NOT NULL,
  `usage_used_at` datetime DEFAULT NULL,
  `usage_alert_new_shown` tinyint(1) DEFAULT '0' COMMENT '是否已提醒新發放',
  `usage_alert_expiring_shown` tinyint(1) DEFAULT '0' COMMENT '是否已提醒即將過期',
  `usage_alert_expired_shown` tinyint(1) DEFAULT '0' COMMENT '是否已提醒已過期',
  `usage_status` int NOT NULL DEFAULT '0' COMMENT '0.未使用\r\n1.已使用\r\n2.過期',
  PRIMARY KEY (`usage_id`),
  KEY `mem_id` (`mem_id`),
  KEY `coup_id` (`coup_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `course`
--

DROP TABLE IF EXISTS `course`;
CREATE TABLE IF NOT EXISTS `course` (
  `cour_id` int NOT NULL AUTO_INCREMENT,
  `cour_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `cour_price` int NOT NULL,
  `cour_total_sessions` int NOT NULL,
  `cour_total_people` int NOT NULL,
  `cour_content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `cour_requirements` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `cour_image` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT 'default.jpg',
  `cour_state` int NOT NULL DEFAULT '0' COMMENT '0=開課中、1=停課中、2=已刪除',
  `cour_trial_remind` int NOT NULL DEFAULT '0' COMMENT '0=要提醒, 1=不要提醒',
  `cour_is_trial` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否為體驗課 (0=正式課程, 1=體驗課)',
  `cour_related_course_id` int DEFAULT NULL COMMENT '關聯的正式課程ID (僅體驗課使用)',
  PRIMARY KEY (`cour_id`),
  KEY `idx_is_trial` (`cour_is_trial`),
  KEY `idx_related_course` (`cour_related_course_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `course_enrollments`
--

DROP TABLE IF EXISTS `course_enrollments`;
CREATE TABLE IF NOT EXISTS `course_enrollments` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `enrollment_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `status` enum('active','完成','已取消') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT 'active',
  `payment_status` enum('待處理','已付款','取消') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT '待處理',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_enrollment` (`user_id`,`cour_id`),
  KEY `cour_id` (`cour_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `course_images`
--

DROP TABLE IF EXISTS `course_images`;
CREATE TABLE IF NOT EXISTS `course_images` (
  `id` int NOT NULL AUTO_INCREMENT,
  `course_id` int NOT NULL,
  `image_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `caption` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `course_id` (`course_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `course_plans`
--

DROP TABLE IF EXISTS `course_plans`;
CREATE TABLE IF NOT EXISTS `course_plans` (
  `id` int NOT NULL AUTO_INCREMENT,
  `course_id` int NOT NULL,
  `features` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `total_weeks` int NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `course_id` (`course_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `course_sessions`
--

DROP TABLE IF EXISTS `course_sessions`;
CREATE TABLE IF NOT EXISTS `course_sessions` (
  `cour_sess_id` int NOT NULL AUTO_INCREMENT,
  `cour_id` int NOT NULL,
  `cour_sess_session_number` int NOT NULL,
  `cour_sess_topic` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT '' COMMENT '每堂課主題',
  `cour_sess_content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `cour_sess_remind` int DEFAULT '0' COMMENT '0=否, 1=是',
  `cour_sess_remind_message` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`cour_sess_id`),
  KEY `cour_id` (`cour_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `course_time`
--

DROP TABLE IF EXISTS `course_time`;
CREATE TABLE IF NOT EXISTS `course_time` (
  `course_ti_id` int NOT NULL AUTO_INCREMENT,
  `cour_id` int NOT NULL,
  `course_ti_date` date NOT NULL,
  `pla_id` int DEFAULT NULL,
  `tea_id` int DEFAULT NULL,
  `course_ti_week` int NOT NULL,
  `course_ti_start_time` time NOT NULL,
  `course_ti_end_time` time NOT NULL,
  PRIMARY KEY (`course_ti_id`),
  KEY `cour_id` (`cour_id`),
  KEY `pla_id` (`pla_id`),
  KEY `tea_id` (`tea_id`),
  KEY `idx_ct_cour_date` (`cour_id`,`course_ti_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `course_time_bak`
--

DROP TABLE IF EXISTS `course_time_bak`;
CREATE TABLE IF NOT EXISTS `course_time_bak` (
  `course_ti_id` int NOT NULL DEFAULT '0',
  `cour_id` int NOT NULL,
  `pla_id` int NOT NULL,
  `tea_id` int NOT NULL,
  `course_ti_week` varchar(15) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL COMMENT '1.星期一2.星期二3.星期三4.星期四5.星期五6.星期六7.星期日',
  `course_ti_start_time` time NOT NULL,
  `course_ti_end_time` time NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `course_time_bak_20250921`
--

DROP TABLE IF EXISTS `course_time_bak_20250921`;
CREATE TABLE IF NOT EXISTS `course_time_bak_20250921` (
  `course_ti_id` int NOT NULL DEFAULT '0',
  `cour_id` int NOT NULL,
  `course_ti_date` date NOT NULL,
  `pla_id` int DEFAULT NULL,
  `tea_id` int DEFAULT NULL,
  `course_ti_week` tinyint UNSIGNED NOT NULL,
  `course_ti_start_time` time NOT NULL,
  `course_ti_end_time` time NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `curriculum_planning`
--

DROP TABLE IF EXISTS `curriculum_planning`;
CREATE TABLE IF NOT EXISTS `curriculum_planning` (
  `cur_id` int NOT NULL AUTO_INCREMENT,
  `cour_id` int NOT NULL,
  `cur_week_number` int NOT NULL,
  `cur_narrate` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `cur_state` int NOT NULL DEFAULT '0' COMMENT '0=使用中、1=停用、2=已刪除',
  PRIMARY KEY (`cur_id`),
  KEY `cour_id` (`cour_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `equipment`
--

DROP TABLE IF EXISTS `equipment`;
CREATE TABLE IF NOT EXISTS `equipment` (
  `equ_id` int NOT NULL AUTO_INCREMENT,
  `equ_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `equ_total_quantity` int NOT NULL,
  `equ_available_quantity` int NOT NULL,
  `equ_status` tinyint DEFAULT '0' COMMENT '0-可使用, 1-維修中, 2-已報廢',
  `equ_created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`equ_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `equipment_applications`
--

DROP TABLE IF EXISTS `equipment_applications`;
CREATE TABLE IF NOT EXISTS `equipment_applications` (
  `equ_app_id` int NOT NULL AUTO_INCREMENT,
  `equ_app_name` varchar(100) NOT NULL,
  `equ_app_equipment_name` varchar(100) NOT NULL,
  `equ_app_date` date NOT NULL,
  `equ_app_start_time` time NOT NULL,
  `equ_app_end_time` time NOT NULL,
  `equ_app_phone` varchar(10) NOT NULL,
  `equ_app_contact_person` varchar(100) NOT NULL,
  `equ_app_reason` text NOT NULL,
  `equ_app_status` int NOT NULL DEFAULT '0' COMMENT '0=審核中, 1=已核准, 2=已拒絕',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_weekly` tinyint(1) DEFAULT '0' COMMENT '0=單次申請\r\n1=週期性申請',
  `weekly_group_id` varchar(50) DEFAULT NULL,
  `equ_app_quantity` int NOT NULL DEFAULT '1',
  PRIMARY KEY (`equ_app_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `installment`
--

DROP TABLE IF EXISTS `installment`;
CREATE TABLE IF NOT EXISTS `installment` (
  `ins_id` int NOT NULL AUTO_INCREMENT,
  `mem_id` int NOT NULL,
  `pay_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `ins_number_of_installments` int NOT NULL,
  `ins_amount_per_period` int NOT NULL,
  `ins_total_number_of_periods` int NOT NULL,
  `ins_lump_sum` int NOT NULL,
  `ins_payment_status` int NOT NULL DEFAULT '0' COMMENT '0=待付款、1=已付款',
  `ins_payment_date` datetime NOT NULL,
  PRIMARY KEY (`ins_id`),
  KEY `mem_id` (`mem_id`),
  KEY `pay_id` (`pay_id`),
  KEY `cour_id` (`cour_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `leave_applications`
--

DROP TABLE IF EXISTS `leave_applications`;
CREATE TABLE IF NOT EXISTS `leave_applications` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `leave_start_date` date NOT NULL,
  `leave_end_date` date NOT NULL,
  `leave_reason` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `leave_type` enum('病假','事假','其他') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `status` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `absence_id` int DEFAULT NULL,
  `is_makeup_leave` tinyint(1) DEFAULT '0' COMMENT '0=一般請假,1=補請假',
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `cour_id` (`cour_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `linepay_transactions`
--

DROP TABLE IF EXISTS `linepay_transactions`;
CREATE TABLE IF NOT EXISTS `linepay_transactions` (
  `line_tra_id` int NOT NULL AUTO_INCREMENT,
  `line_tra_transaction_id` varchar(50) NOT NULL,
  `line_tra_order_id` varchar(100) NOT NULL,
  `line_tra_transaction_date` datetime NOT NULL,
  `line_tra_amount` int NOT NULL,
  `line_tra_product_name` varchar(255) NOT NULL,
  `line_tra_payment_method` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL DEFAULT '信用卡',
  `line_tra_status` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`line_tra_id`),
  UNIQUE KEY `line_tra_transaction_id` (`line_tra_transaction_id`),
  UNIQUE KEY `line_tra_transaction_id_2` (`line_tra_transaction_id`),
  UNIQUE KEY `uniq_transaction_id` (`line_tra_transaction_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `location_applications`
--

DROP TABLE IF EXISTS `location_applications`;
CREATE TABLE IF NOT EXISTS `location_applications` (
  `loc_app_id` int NOT NULL AUTO_INCREMENT,
  `loc_app_name` varchar(100) NOT NULL,
  `loc_app_location_name` varchar(100) NOT NULL,
  `loc_app_date` date NOT NULL,
  `loc_app_start_time` time NOT NULL,
  `loc_app_end_time` time NOT NULL,
  `loc_app_phone` varchar(10) NOT NULL,
  `loc_app_contact_person` varchar(100) NOT NULL,
  `loc_app_reason` text NOT NULL,
  `loc_app_status` int NOT NULL DEFAULT '0' COMMENT '0=審核中, 1=已核准, 2=已拒絕',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `is_weekly` tinyint(1) DEFAULT '0' COMMENT '0=單次申請,1=週期性申請',
  `weekly_group_id` varchar(50) DEFAULT NULL COMMENT '週期性申請的群組ID',
  `loc_app_capacity` int NOT NULL,
  PRIMARY KEY (`loc_app_id`),
  KEY `idx_location_date` (`loc_app_location_name`,`loc_app_date`),
  KEY `idx_time_range` (`loc_app_start_time`,`loc_app_end_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `manager`
--

DROP TABLE IF EXISTS `manager`;
CREATE TABLE IF NOT EXISTS `manager` (
  `man_id` int NOT NULL AUTO_INCREMENT,
  `man_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `man_class` int NOT NULL,
  `man_account_number` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `man_password` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `man_account_locked` int NOT NULL,
  `man_number_of_errors` int NOT NULL,
  `man_state` int NOT NULL DEFAULT '0' COMMENT '0=啟用、1=停用',
  `role_id` int DEFAULT NULL,
  PRIMARY KEY (`man_id`),
  UNIQUE KEY `man_account_number` (`man_account_number`),
  KEY `role_id` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `member`
--

DROP TABLE IF EXISTS `member`;
CREATE TABLE IF NOT EXISTS `member` (
  `mem_id` int NOT NULL AUTO_INCREMENT,
  `mem_student_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `mem_parent_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `mem_contact_number` char(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `mem_gender` int DEFAULT '0' COMMENT '0=男、1=女、2=其他',
  `mem_date_of_birth` date NOT NULL,
  `mem_account_number` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `mem_password` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `mem_line_id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `mem_registration_date` date NOT NULL,
  `mem_points` int DEFAULT NULL,
  `mem_state` int NOT NULL DEFAULT '0' COMMENT '0=啟用、1=停用',
  PRIMARY KEY (`mem_id`),
  UNIQUE KEY `mem_account_number` (`mem_account_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `member_account_login_time`
--

DROP TABLE IF EXISTS `member_account_login_time`;
CREATE TABLE IF NOT EXISTS `member_account_login_time` (
  `mem_acc_id` int NOT NULL AUTO_INCREMENT,
  `mem_acc_login_time` datetime NOT NULL,
  `mem_acc_logout_time` datetime NOT NULL,
  `mem_acc_state` int NOT NULL DEFAULT '0' COMMENT '0=登入成功、1=登入失敗',
  PRIMARY KEY (`mem_acc_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `member_course`
--

DROP TABLE IF EXISTS `member_course`;
CREATE TABLE IF NOT EXISTS `member_course` (
  `m_cour_id` int NOT NULL AUTO_INCREMENT,
  `mem_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `m_cour_state` int NOT NULL COMMENT '0.進行中\r\n1.審核中\r\n2.已完成\r\n3.停課中\r\n4.退費完成\r\n5.退費失敗',
  `join_time` datetime DEFAULT CURRENT_TIMESTAMP COMMENT '學生加入課程時間',
  PRIMARY KEY (`m_cour_id`),
  UNIQUE KEY `uniq_mem_cour` (`mem_id`,`cour_id`),
  KEY `cour_id` (`cour_id`),
  KEY `mem_id` (`mem_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `member_favorites`
--

DROP TABLE IF EXISTS `member_favorites`;
CREATE TABLE IF NOT EXISTS `member_favorites` (
  `fav_id` int NOT NULL AUTO_INCREMENT,
  `mem_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`fav_id`),
  UNIQUE KEY `uq_mem_cour` (`mem_id`,`cour_id`),
  KEY `idx_mem_id` (`mem_id`),
  KEY `idx_cour_id` (`cour_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `member_order_records`
--

DROP TABLE IF EXISTS `member_order_records`;
CREATE TABLE IF NOT EXISTS `member_order_records` (
  `mem_ord_id` char(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `mem_id` int NOT NULL,
  `mem_ord_pay` int NOT NULL COMMENT '0.轉帳 1.LINE Pay',
  `mem_ord_item` json NOT NULL,
  `mem_ord_couponcode` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `mem_ord_discount` int DEFAULT NULL,
  `mem_ord_finalamount` int NOT NULL,
  `mem_ord_datetime` datetime NOT NULL,
  `mem_ord_note` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `mem_ord_state` int DEFAULT NULL COMMENT '0.已繳費 1.未繳費',
  `mem_result` tinyint NOT NULL DEFAULT '0' COMMENT '0.未審核 1.審核通過 2.退回訂單 3. 回收站',
  `mem_ord_approved_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`mem_ord_id`),
  KEY `mem_id` (`mem_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `options`
--

DROP TABLE IF EXISTS `options`;
CREATE TABLE IF NOT EXISTS `options` (
  `opt_id` int NOT NULL AUTO_INCREMENT,
  `que_id` int NOT NULL,
  `opt_text` text NOT NULL,
  PRIMARY KEY (`opt_id`),
  KEY `que_id` (`que_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `password_reset_requests`
--

DROP TABLE IF EXISTS `password_reset_requests`;
CREATE TABLE IF NOT EXISTS `password_reset_requests` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `requested_at` datetime NOT NULL,
  `processed_at` datetime DEFAULT NULL,
  `status` enum('pending','completed','cancelled') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pending',
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `password_reset_tokens`
--

DROP TABLE IF EXISTS `password_reset_tokens`;
CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `token` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `expiry_date` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `pay_the_fees`
--

DROP TABLE IF EXISTS `pay_the_fees`;
CREATE TABLE IF NOT EXISTS `pay_the_fees` (
  `pay_id` int NOT NULL AUTO_INCREMENT,
  `mem_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `coup_id` int DEFAULT NULL,
  `pay_fees_payable` int NOT NULL,
  `pay_installment` int NOT NULL DEFAULT '0' COMMENT '0=是、1=否',
  `pay_payment_status` int NOT NULL DEFAULT '0' COMMENT '0=待付款、1=已付款、2=已取消',
  `pay_order_creation_date_and_time` datetime NOT NULL,
  `pay_actual_payment_date_and_time` datetime NOT NULL,
  PRIMARY KEY (`pay_id`),
  KEY `mem_id` (`mem_id`),
  KEY `cour_id` (`cour_id`),
  KEY `coup_id` (`coup_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `permissions`
--

DROP TABLE IF EXISTS `permissions`;
CREATE TABLE IF NOT EXISTS `permissions` (
  `permission_id` int NOT NULL AUTO_INCREMENT,
  `permission_key` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `permission_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`permission_id`),
  UNIQUE KEY `permission_key` (`permission_key`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `place`
--

DROP TABLE IF EXISTS `place`;
CREATE TABLE IF NOT EXISTS `place` (
  `pla_id` int NOT NULL AUTO_INCREMENT,
  `pla_pace_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `pla_capacity` int NOT NULL,
  `pla_state` int NOT NULL DEFAULT '0' COMMENT '0=可借用、1=維修中、2=使用中',
  PRIMARY KEY (`pla_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `points_history`
--

DROP TABLE IF EXISTS `points_history`;
CREATE TABLE IF NOT EXISTS `points_history` (
  `ph_id` int NOT NULL AUTO_INCREMENT,
  `mem_id` int NOT NULL,
  `points_change` int NOT NULL,
  `reason` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`ph_id`),
  KEY `mem_id` (`mem_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `points_rule`
--

DROP TABLE IF EXISTS `points_rule`;
CREATE TABLE IF NOT EXISTS `points_rule` (
  `pr_id` int NOT NULL AUTO_INCREMENT,
  `pr_base_amount` decimal(10,2) NOT NULL,
  `pr_points` int NOT NULL,
  `pr_updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`pr_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `questions`
--

DROP TABLE IF EXISTS `questions`;
CREATE TABLE IF NOT EXISTS `questions` (
  `que_id` int NOT NULL AUTO_INCREMENT,
  `sur_id` int NOT NULL,
  `que_text` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `que_type` int NOT NULL DEFAULT '0' COMMENT '0=single、1=multiple、2=text',
  PRIMARY KEY (`que_id`),
  KEY `sur_id` (`sur_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `redeem_items`
--

DROP TABLE IF EXISTS `redeem_items`;
CREATE TABLE IF NOT EXISTS `redeem_items` (
  `item_id` int NOT NULL AUTO_INCREMENT,
  `item_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `item_value` int NOT NULL,
  `item_points_required` int NOT NULL,
  `item_image` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`item_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `refund_request`
--

DROP TABLE IF EXISTS `refund_request`;
CREATE TABLE IF NOT EXISTS `refund_request` (
  `ref_id` int NOT NULL AUTO_INCREMENT,
  `mem_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `ref_reason` text CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  `ref_attended_sessions` int NOT NULL,
  `ref_remaining_sessions` int NOT NULL,
  `ref_fees` decimal(10,0) NOT NULL,
  `ref_actual_amount` decimal(10,0) NOT NULL,
  `ref_bank_account` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `ref_reasons_for_failed` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `ref_date` datetime NOT NULL,
  `ref_state` int NOT NULL COMMENT '0.退費完成\r\n1.退費中\r\n2.退費失敗',
  PRIMARY KEY (`ref_id`),
  KEY `cour_id` (`cour_id`),
  KEY `mem_id` (`mem_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `remember_tokens`
--

DROP TABLE IF EXISTS `remember_tokens`;
CREATE TABLE IF NOT EXISTS `remember_tokens` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `token` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `expiry_date` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`,`token`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `roles`
--

DROP TABLE IF EXISTS `roles`;
CREATE TABLE IF NOT EXISTS `roles` (
  `role_id` int NOT NULL AUTO_INCREMENT,
  `role_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`role_id`),
  UNIQUE KEY `role_name` (`role_name`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `role_permissions`
--

DROP TABLE IF EXISTS `role_permissions`;
CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id` int NOT NULL,
  `permission_id` int NOT NULL,
  PRIMARY KEY (`role_id`,`permission_id`),
  KEY `per_id` (`permission_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `session_behavior_summary`
--

DROP TABLE IF EXISTS `session_behavior_summary`;
CREATE TABLE IF NOT EXISTS `session_behavior_summary` (
  `id` int NOT NULL AUTO_INCREMENT,
  `session_id` int NOT NULL,
  `tea_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `window_minutes` int NOT NULL DEFAULT '10',
  `presence_ratio` decimal(6,4) DEFAULT NULL,
  `active_ratio` decimal(6,4) DEFAULT NULL,
  `avg_motion` decimal(6,4) DEFAULT NULL,
  `offscreen_events` int NOT NULL DEFAULT '0',
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_session_window` (`session_id`,`window_minutes`),
  KEY `idx_session` (`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `sign_in_record`
--

DROP TABLE IF EXISTS `sign_in_record`;
CREATE TABLE IF NOT EXISTS `sign_in_record` (
  `sin_id` int NOT NULL AUTO_INCREMENT,
  `mem_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `sig_check_in_date` date NOT NULL,
  `sig_check_in_status` int NOT NULL DEFAULT '0' COMMENT '0=出席、1=遲到、2=缺席',
  `sig_check_in_time` datetime NOT NULL,
  `sig_check_out_time` datetime NOT NULL,
  PRIMARY KEY (`sin_id`),
  KEY `mem_id` (`mem_id`),
  KEY `cour_id` (`cour_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `students`
--

DROP TABLE IF EXISTS `students`;
CREATE TABLE IF NOT EXISTS `students` (
  `stu_id` int NOT NULL AUTO_INCREMENT,
  `mem_id` int DEFAULT NULL,
  `stu_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `stu_class` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `stu_code` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`stu_id`),
  UNIQUE KEY `unique_stu_code` (`stu_code`),
  KEY `idx_students_mem_id` (`mem_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `student_attendance`
--

DROP TABLE IF EXISTS `student_attendance`;
CREATE TABLE IF NOT EXISTS `student_attendance` (
  `stu_att_id` int NOT NULL AUTO_INCREMENT,
  `mem_id` int NOT NULL,
  `stu_att_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `cour_id` int NOT NULL,
  `stu_att_sign_in_time` datetime NOT NULL,
  PRIMARY KEY (`stu_att_id`),
  KEY `idx_sign_in_time` (`stu_att_sign_in_time`),
  KEY `mem_id` (`mem_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `surveys`
--

DROP TABLE IF EXISTS `surveys`;
CREATE TABLE IF NOT EXISTS `surveys` (
  `sur_id` int NOT NULL AUTO_INCREMENT,
  `cour_id` int NOT NULL,
  `sur_time` datetime NOT NULL,
  PRIMARY KEY (`sur_id`),
  KEY `cour_id` (`cour_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `survey_answers`
--

DROP TABLE IF EXISTS `survey_answers`;
CREATE TABLE IF NOT EXISTS `survey_answers` (
  `surv_ans_id` int NOT NULL AUTO_INCREMENT,
  `mem_ord_id` char(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `sur_id` int NOT NULL,
  `que_id` int NOT NULL,
  `surv_ans_text` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `surv_ans_time` datetime NOT NULL,
  PRIMARY KEY (`surv_ans_id`),
  KEY `sur_id` (`sur_id`),
  KEY `que_id` (`que_id`),
  KEY `mem_id` (`mem_ord_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `teacher`
--

DROP TABLE IF EXISTS `teacher`;
CREATE TABLE IF NOT EXISTS `teacher` (
  `tea_id` int NOT NULL AUTO_INCREMENT,
  `tea_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_contact_number` char(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_gender` int DEFAULT NULL COMMENT '0=男、1=女、2=其他',
  `tea_line_id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_account_number` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_password` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_joining_date` date NOT NULL,
  `tea_resignation_date` date DEFAULT NULL,
  `tea_introduction` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_image` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_state` int NOT NULL COMMENT '0=啟用、1=停用',
  PRIMARY KEY (`tea_id`),
  UNIQUE KEY `tea_account_number` (`tea_account_number`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `teacher_account_login_time`
--

DROP TABLE IF EXISTS `teacher_account_login_time`;
CREATE TABLE IF NOT EXISTS `teacher_account_login_time` (
  `tea_acc_id` int NOT NULL,
  `tea_acc_login_time` datetime NOT NULL,
  `tea_acc_logout_time` datetime NOT NULL,
  `tea_acc_state` int NOT NULL DEFAULT '0' COMMENT '0=登入成功、1=登入失敗'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `teacher_attendance`
--

DROP TABLE IF EXISTS `teacher_attendance`;
CREATE TABLE IF NOT EXISTS `teacher_attendance` (
  `tea_att_id` int NOT NULL AUTO_INCREMENT,
  `tea_id` int NOT NULL,
  `tea_att_username` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_att_sign_in_time` datetime NOT NULL,
  `tea_att_sign_out_time` datetime DEFAULT NULL,
  `tea_att_note` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`tea_att_id`),
  KEY `idx_teacher` (`tea_att_username`),
  KEY `tea_id` (`tea_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `teacher_course`
--

DROP TABLE IF EXISTS `teacher_course`;
CREATE TABLE IF NOT EXISTS `teacher_course` (
  `tea_cou_id` int NOT NULL AUTO_INCREMENT,
  `tea_cou_teacher_id` int NOT NULL,
  `tea_cou_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_cou_day_of_week` tinyint NOT NULL,
  `tea_cou_start_time` time NOT NULL,
  `tea_cou_end_time` time NOT NULL,
  `tea_cou_teacher` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_cou_classroom` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_cou_status` tinyint(1) DEFAULT '1' COMMENT '1=啟用,0=停用',
  PRIMARY KEY (`tea_cou_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `teacher_notifications`
--

DROP TABLE IF EXISTS `teacher_notifications`;
CREATE TABLE IF NOT EXISTS `teacher_notifications` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tea_id` int NOT NULL COMMENT '教師ID',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '通知內容',
  `is_read` tinyint(1) DEFAULT '0' COMMENT '是否已讀',
  `related_course_id` int DEFAULT NULL COMMENT '相關課程ID',
  `created_at` datetime NOT NULL COMMENT '建立時間',
  PRIMARY KEY (`id`),
  KEY `related_course_id` (`related_course_id`),
  KEY `tea_id` (`tea_id`,`is_read`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `teacher_reviews_order`
--

DROP TABLE IF EXISTS `teacher_reviews_order`;
CREATE TABLE IF NOT EXISTS `teacher_reviews_order` (
  `tea_rev_id` int NOT NULL AUTO_INCREMENT,
  `tea_rev_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_rev_email` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_rev_product` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_rev_time` datetime NOT NULL,
  `tea_rev_state` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`tea_rev_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `teaching_equipment`
--

DROP TABLE IF EXISTS `teaching_equipment`;
CREATE TABLE IF NOT EXISTS `teaching_equipment` (
  `tea_equ_id` int NOT NULL AUTO_INCREMENT,
  `cour_id` int NOT NULL,
  `tea_equ_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `tea_equ_state` int NOT NULL DEFAULT '0' COMMENT '0=可借用、1=借出中、2=維修中、3=報廢',
  PRIMARY KEY (`tea_equ_id`),
  KEY `cour_id` (`cour_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `teaching_records`
--

DROP TABLE IF EXISTS `teaching_records`;
CREATE TABLE IF NOT EXISTS `teaching_records` (
  `rec_id` int NOT NULL AUTO_INCREMENT,
  `tea_id` int DEFAULT NULL,
  `session_id` int DEFAULT NULL,
  `cour_id` int DEFAULT NULL,
  `rec_text` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `rec_date` date NOT NULL,
  `rec_images` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `rec_students` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  PRIMARY KEY (`rec_id`),
  KEY `tea_id` (`tea_id`),
  KEY `cour_id` (`cour_id`),
  KEY `idx_teaching_records_session_id` (`session_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `teaching_sessions`
--

DROP TABLE IF EXISTS `teaching_sessions`;
CREATE TABLE IF NOT EXISTS `teaching_sessions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tea_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `course_ti_id` int DEFAULT NULL,
  `session_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `status` enum('ongoing','finished','cancelled') DEFAULT 'ongoing',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_session` (`tea_id`,`cour_id`,`session_date`,`start_time`,`end_time`),
  KEY `idx_session_tea_date` (`tea_id`,`session_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `transfer`
--

DROP TABLE IF EXISTS `transfer`;
CREATE TABLE IF NOT EXISTS `transfer` (
  `tra_id` int NOT NULL AUTO_INCREMENT,
  `tra_inquiry_number` char(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `tra_time` datetime DEFAULT NULL,
  `tra_member_id` varchar(255) DEFAULT NULL,
  `tra_amount` int DEFAULT NULL,
  `tra_transaction_date` date DEFAULT NULL,
  `tra_name` varchar(255) DEFAULT NULL,
  `tra_created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`tra_id`),
  KEY `mem_ord_id` (`tra_inquiry_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `video_jobs`
--

DROP TABLE IF EXISTS `video_jobs`;
CREATE TABLE IF NOT EXISTS `video_jobs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `session_id` int NOT NULL,
  `tea_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `video_path` varchar(255) NOT NULL,
  `frame_every_sec` int NOT NULL DEFAULT '10',
  `active_threshold` decimal(6,4) NOT NULL DEFAULT '0.0800',
  `status` enum('queued','processing','done','failed') NOT NULL DEFAULT 'queued',
  `message` varchar(255) DEFAULT NULL,
  `total_frames` int NOT NULL DEFAULT '0',
  `processed_frames` int NOT NULL DEFAULT '0',
  `progress_percent` int NOT NULL DEFAULT '0',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_job_teacher` (`tea_id`),
  KEY `idx_job_session` (`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `video_uploads`
--

DROP TABLE IF EXISTS `video_uploads`;
CREATE TABLE IF NOT EXISTS `video_uploads` (
  `id` int NOT NULL AUTO_INCREMENT,
  `session_id` int NOT NULL,
  `tea_id` int NOT NULL,
  `cour_id` int NOT NULL,
  `uploaded_at` datetime NOT NULL,
  `video_path` varchar(255) NOT NULL,
  `frame_every_sec` int NOT NULL DEFAULT '10',
  `frames_extracted` int NOT NULL DEFAULT '0',
  `status` enum('processing','done','failed') NOT NULL DEFAULT 'processing',
  `message` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_session` (`session_id`),
  KEY `idx_teacher` (`tea_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- 資料表結構 `weekly_plans`
--

DROP TABLE IF EXISTS `weekly_plans`;
CREATE TABLE IF NOT EXISTS `weekly_plans` (
  `id` int NOT NULL AUTO_INCREMENT,
  `plan_id` int NOT NULL,
  `week_number` int NOT NULL,
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `is_active` tinyint(1) DEFAULT '1' COMMENT '0=停用\r\n1=啟用',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- 已傾印資料表的限制式
--

--
-- 資料表的限制式 `member_order_records`
--
ALTER TABLE `member_order_records`
  ADD CONSTRAINT `member_order_records_ibfk_1` FOREIGN KEY (`mem_id`) REFERENCES `member` (`mem_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- 資料表的限制式 `options`
--
ALTER TABLE `options`
  ADD CONSTRAINT `options_ibfk_1` FOREIGN KEY (`que_id`) REFERENCES `questions` (`que_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- 資料表的限制式 `pay_the_fees`
--
ALTER TABLE `pay_the_fees`
  ADD CONSTRAINT `pay_the_fees_ibfk_1` FOREIGN KEY (`mem_id`) REFERENCES `member` (`mem_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `pay_the_fees_ibfk_2` FOREIGN KEY (`cour_id`) REFERENCES `course` (`cour_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `pay_the_fees_ibfk_3` FOREIGN KEY (`coup_id`) REFERENCES `coupon` (`coup_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- 資料表的限制式 `questions`
--
ALTER TABLE `questions`
  ADD CONSTRAINT `questions_ibfk_1` FOREIGN KEY (`sur_id`) REFERENCES `surveys` (`sur_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- 資料表的限制式 `refund_request`
--
ALTER TABLE `refund_request`
  ADD CONSTRAINT `refund_request_ibfk_1` FOREIGN KEY (`cour_id`) REFERENCES `course` (`cour_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `refund_request_ibfk_2` FOREIGN KEY (`mem_id`) REFERENCES `member` (`mem_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- 資料表的限制式 `sign_in_record`
--
ALTER TABLE `sign_in_record`
  ADD CONSTRAINT `sign_in_record_ibfk_1` FOREIGN KEY (`mem_id`) REFERENCES `member` (`mem_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `sign_in_record_ibfk_2` FOREIGN KEY (`cour_id`) REFERENCES `course` (`cour_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- 資料表的限制式 `surveys`
--
ALTER TABLE `surveys`
  ADD CONSTRAINT `surveys_ibfk_1` FOREIGN KEY (`cour_id`) REFERENCES `course` (`cour_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- 資料表的限制式 `teaching_equipment`
--
ALTER TABLE `teaching_equipment`
  ADD CONSTRAINT `teaching_equipment_ibfk_1` FOREIGN KEY (`cour_id`) REFERENCES `course` (`cour_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
