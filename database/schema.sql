-- ============================================================
-- YemekKart - Öğrenci Yemek Hakkı Takip Sistemi
-- MySQL / MariaDB Veritabanı Şeması (UTF-8mb4)
-- ============================================================

CREATE DATABASE IF NOT EXISTS `yemekkarti_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `yemekkarti_db`;

-- ------------------------------------------------------------
-- Kullanıcılar (Yönetici & Yemekhane Görevlisi)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(60) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'personel') NOT NULL DEFAULT 'personel',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Öğrenciler
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `students` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `school_card_id` VARCHAR(40) NOT NULL COMMENT 'Okul Kimlik / Kart ID (NFC/RFID/Basılı)',
  `school_no` VARCHAR(30) NOT NULL COMMENT 'Okul Numarası',
  `tc_no` VARCHAR(11) DEFAULT NULL COMMENT 'T.C. Kimlik Numarası (İsteğe bağlı, doğrulamasız)',
  `qr_token` VARCHAR(64) NOT NULL COMMENT 'Benzersiz QR Kod Değeri',
  `first_name` VARCHAR(80) NOT NULL,
  `last_name` VARCHAR(80) NOT NULL,
  `class_name` VARCHAR(30) NOT NULL DEFAULT '' COMMENT 'Sınıf / Şube',
  `guardian_name` VARCHAR(120) DEFAULT NULL,
  `phone` VARCHAR(25) DEFAULT NULL,
  `photo_path` VARCHAR(255) DEFAULT NULL,
  `meal_credits` INT NOT NULL DEFAULT 0 COMMENT 'Kalan yemek hakkı',
  `monthly_quota` INT NOT NULL DEFAULT 22 COMMENT 'Aylık standart hak',
  `status` ENUM('active', 'passive') NOT NULL DEFAULT 'active',
  `notes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_students_card_id` (`school_card_id`),
  UNIQUE KEY `uk_students_school_no` (`school_no`),
  UNIQUE KEY `uk_students_tc_no` (`tc_no`),
  UNIQUE KEY `uk_students_qr_token` (`qr_token`),
  KEY `idx_students_name` (`first_name`, `last_name`),
  KEY `idx_students_class` (`class_name`),
  KEY `idx_students_status` (`status`),
  KEY `idx_students_credits` (`meal_credits`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Yemek & Hak Hareketleri
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `meal_transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `tx_type` ENUM('consume', 'load', 'refund', 'adjust') NOT NULL,
  `meal_type` ENUM('sabah', 'ogle', 'aksam', 'diger') NOT NULL DEFAULT 'ogle',
  `method` ENUM('qr', 'card_id', 'school_no', 'tc', 'name', 'manual', 'bulk', 'import') NOT NULL DEFAULT 'manual',
  `amount` INT NOT NULL COMMENT 'Düşüm için negatif, yükleme/iade için pozitif',
  `balance_before` INT NOT NULL,
  `balance_after` INT NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `is_reverted` TINYINT(1) NOT NULL DEFAULT 0,
  `reverted_by_tx_id` BIGINT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tx_student_date` (`student_id`, `created_at`),
  KEY `idx_tx_type_date` (`tx_type`, `created_at`),
  KEY `idx_tx_meal_date` (`meal_type`, `created_at`),
  KEY `idx_tx_created` (`created_at`),
  CONSTRAINT `fk_tx_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tx_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Sistem Ayarları
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` TEXT DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
  ('school_name', 'Atatürk Anadolu Lisesi'),
  ('app_title', 'YemekKart Takip'),
  ('school_subtitle', 'Öğrenci Yemek Hakkı ve Kimlik Yönetim Sistemi'),
  ('default_meal', 'ogle'),
  ('low_credit_threshold', '3'),
  ('prevent_duplicate_meal', '1'),
  ('mask_tc_in_lists', '1'),
  ('allow_public_lookup', '1'),
  ('sound_enabled', '1'),
  ('card_footer_text', 'Bu kart öğrenciye özeldir. Yemekhanede QR veya kart numarası ile okutunuz.')
ON DUPLICATE KEY UPDATE `setting_key` = VALUES(`setting_key`);

-- ------------------------------------------------------------
-- Varsayılan Admin Kullanıcısı
-- Kullanıcı adı: admin  |  Şifre: admin123 (kurulum sonrası değiştiriniz!)
-- ------------------------------------------------------------
INSERT INTO `users` (`username`, `full_name`, `email`, `password_hash`, `role`, `is_active`)
VALUES (
  'admin',
  'Sistem Yöneticisi',
  'admin@okul.edu.tr',
  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  'admin',
  1
)
ON DUPLICATE KEY UPDATE `username` = VALUES(`username`);
-- NOT: Yukarıdaki hash 'password' içindir; install.php gerçek 'admin123' hash'ini oluşturur.
-- Güvenli kurulum için lütfen ilk açılışta install.php çalıştırın!
