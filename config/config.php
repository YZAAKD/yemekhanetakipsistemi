<?php
/**
 * YemekKart - Genel ve Veritabanı Yapılandırması
 * Sunucuya göre aşağıdaki veritabanı bilgilerini güncelleyebilirsiniz.
 */

// Hata raporlama (yayına alırken display_errors = 0 yapın)
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Saat dilimi
date_default_timezone_set('Europe/Istanbul');

// Veritabanı bilgileri
define('DB_HOST', getenv('YEMEK_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('YEMEK_DB_PORT') ?: '3306');
define('DB_NAME', getenv('YEMEK_DB_NAME') ?: 'yemekkarti_db');
define('DB_USER', getenv('YEMEK_DB_USER') ?: 'root');
define('DB_PASS', getenv('YEMEK_DB_PASS') !== false ? getenv('YEMEK_DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');

// Uygulama sabitleri
define('APP_VERSION', '1.0.0');
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_DIR', ROOT_PATH . '/uploads/students');
define('UPLOAD_URL', 'uploads/students');
define('MAX_PHOTO_SIZE', 2 * 1024 * 1024); // 2 MB

// Yemekhane varsayılan oturum süresi (saniye)
define('SESSION_LIFETIME', 60 * 60 * 8); // 8 saat
