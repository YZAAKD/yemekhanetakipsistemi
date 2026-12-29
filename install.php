<?php
/**
 * YemekKart - Otomatik Web Kurulum Sihirbazı
 * Veritabanını, tabloları, varsayılan yönetici hesabını ve istenirse örnek öğrencileri oluşturur.
 */

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/icons.php';

$alreadyInstalled = db_is_installed();
$messages = [];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$alreadyInstalled) {
    if (!verify_csrf()) {
        $errors[] = 'CSRF doğrulaması başarısız oldu.';
    } else {
        $schoolName = trim((string) ($_POST['school_name'] ?? 'Atatürk Anadolu Lisesi'));
        $adminUser  = trim((string) ($_POST['admin_user'] ?? 'admin'));
        $adminName  = trim((string) ($_POST['admin_name'] ?? 'Sistem Yöneticisi'));
        $adminPass  = (string) ($_POST['admin_pass'] ?? '');
        $loadDemo   = !empty($_POST['load_demo']);

        if (strlen($adminUser) < 3) {
            $errors[] = 'Yönetici kullanıcı adı en az 3 karakter olmalıdır.';
        }
        if (strlen($adminPass) < 6) {
            $errors[] = 'Yönetici şifresi en az 6 karakter olmalıdır.';
        }

        if (empty($errors)) {
            try {
                // Önce veritabanı olmadan bağlanıp DB oluştur
                $dsnNoDb = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
                $rootPdo = new PDO($dsnNoDb, DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                ]);
                $dbNameSafe = preg_replace('/[^a-zA-Z0-9_]/', '', DB_NAME);
                $rootPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbNameSafe}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $rootPdo->exec("USE `{$dbNameSafe}`");

                // Tabloları oluştur
                $rootPdo->exec("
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

                    CREATE TABLE IF NOT EXISTS `students` (
                      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                      `school_card_id` VARCHAR(40) NOT NULL,
                      `school_no` VARCHAR(30) NOT NULL,
                      `tc_no` VARCHAR(11) DEFAULT NULL,
                      `qr_token` VARCHAR(64) NOT NULL,
                      `first_name` VARCHAR(80) NOT NULL,
                      `last_name` VARCHAR(80) NOT NULL,
                      `class_name` VARCHAR(30) NOT NULL DEFAULT '',
                      `guardian_name` VARCHAR(120) DEFAULT NULL,
                      `phone` VARCHAR(25) DEFAULT NULL,
                      `photo_path` VARCHAR(255) DEFAULT NULL,
                      `meal_credits` INT NOT NULL DEFAULT 0,
                      `monthly_quota` INT NOT NULL DEFAULT 22,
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

                    CREATE TABLE IF NOT EXISTS `meal_transactions` (
                      `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                      `student_id` INT UNSIGNED NOT NULL,
                      `user_id` INT UNSIGNED DEFAULT NULL,
                      `tx_type` ENUM('consume', 'load', 'refund', 'adjust') NOT NULL,
                      `meal_type` ENUM('sabah', 'ogle', 'aksam', 'diger') NOT NULL DEFAULT 'ogle',
                      `method` ENUM('qr', 'card_id', 'school_no', 'tc', 'name', 'manual', 'bulk', 'import') NOT NULL DEFAULT 'manual',
                      `amount` INT NOT NULL,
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

                    CREATE TABLE IF NOT EXISTS `settings` (
                      `setting_key` VARCHAR(80) NOT NULL,
                      `setting_value` TEXT DEFAULT NULL,
                      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                      PRIMARY KEY (`setting_key`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
                ");

                // Ayarlar
                $defaults = [
                    'school_name'            => $schoolName,
                    'app_title'              => 'YemekKart Takip',
                    'school_subtitle'        => 'Öğrenci Yemek Hakkı ve Kimlik Yönetim Sistemi',
                    'default_meal'           => 'ogle',
                    'low_credit_threshold'   => '3',
                    'prevent_duplicate_meal' => '1',
                    'mask_tc_in_lists'       => '1',
                    'allow_public_lookup'    => '1',
                    'sound_enabled'          => '1',
                    'card_footer_text'       => 'Bu kart öğrenciye özeldir. Yemekhanede QR veya kart numarası ile okutunuz.',
                ];
                $setStmt = $rootPdo->prepare(
                    'INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
                );
                foreach ($defaults as $k => $v) {
                    $setStmt->execute([':k' => $k, ':v' => $v]);
                }

                // Yönetici oluştur
                $hash = password_hash($adminPass, PASSWORD_DEFAULT);
                $usrStmt = $rootPdo->prepare(
                    "INSERT INTO users (username, full_name, password_hash, role, is_active)
                     VALUES (:u, :n, :p, 'admin', 1)
                     ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), password_hash = VALUES(password_hash)"
                );
                $usrStmt->execute([':u' => $adminUser, ':n' => $adminName, ':p' => $hash]);
                $adminId = (int) $rootPdo->lastInsertId();

                // Demo öğrenciler (geçerli TC algoritmalı örnek numaralar)
                if ($loadDemo) {
                    $demos = [
                        ['OKL-2026-001', '1042', '10000000146', 'Ayşe',     'Yılmaz',    '9-A',  'Fatma Yılmaz',   '0532 100 00 01', 18],
                        ['OKL-2026-002', '1043', '20000000282', 'Mehmet',   'Kaya',      '9-A',  'Hasan Kaya',     '0532 100 00 02', 3],
                        ['OKL-2026-003', '1087', '30000000328', 'Zeynep',   'Demir',     '10-B', 'Ali Demir',      '0532 100 00 03', 22],
                        ['OKL-2026-004', '1105', '40000000464', 'Emirhan',  'Çelik',     '10-B', 'Murat Çelik',    '0532 100 00 04', 0],
                        ['OKL-2026-005', '1128', '50000000500', 'Elif',     'Şahin',     '11-C', 'Seda Şahin',     '0532 100 00 05', 14],
                        ['OKL-2026-006', '1154', '60000000646', 'Kerem',    'Arslan',    '12-A', 'Ahmet Arslan',   '0532 100 00 06', 2],
                    ];

                    $stuStmt = $rootPdo->prepare(
                        'INSERT IGNORE INTO students
                         (school_card_id, school_no, tc_no, qr_token, first_name, last_name, class_name, guardian_name, phone, meal_credits, monthly_quota, status)
                         VALUES (:cid, :sno, :tc, :qr, :fn, :ln, :cls, :gn, :ph, :mc, 22, "active")'
                    );
                    $txStmt = $rootPdo->prepare(
                        'INSERT INTO meal_transactions
                         (student_id, user_id, tx_type, meal_type, method, amount, balance_before, balance_after, description)
                         VALUES (:sid, :uid, "load", "diger", "manual", :amt, 0, :aft, "Örnek başlangıç yemek hakkı")'
                    );

                    foreach ($demos as $d) {
                        $stuStmt->execute([
                            ':cid' => $d[0],
                            ':sno' => $d[1],
                            ':tc'  => $d[2],
                            ':qr'  => generate_qr_token(),
                            ':fn'  => $d[3],
                            ':ln'  => $d[4],
                            ':cls' => $d[5],
                            ':gn'  => $d[6],
                            ':ph'  => $d[7],
                            ':mc'  => $d[8],
                        ]);
                        $sid = (int) $rootPdo->lastInsertId();
                        if ($sid > 0 && $d[8] > 0) {
                            $txStmt->execute([
                                ':sid' => $sid,
                                ':uid' => $adminId ?: null,
                                ':amt' => $d[8],
                                ':aft' => $d[8],
                            ]);
                        }
                    }
                }

                $messages[] = 'Kurulum başarıyla tamamlandı! Artık yönetim paneline giriş yapabilirsiniz.';
                $alreadyInstalled = true;
            } catch (Throwable $e) {
                error_log('YemekKart install error: ' . $e->getMessage());
                $errors[] = 'Veritabanı bağlantısı veya tablo oluşturma başarısız oldu. config/config.php dosyasındaki MySQL bilgilerini ve yetkileri kontrol ediniz.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kurulum Sihirbazı — YemekKart Takip</title>
  <link rel="stylesheet" href="assets/css/style.css?v=<?= e(APP_VERSION) ?>">
</head>
<body class="auth-page">
  <div class="auth-card wide">
    <div class="auth-brand">
      <div class="brand-logo"><?= icon('sparkles', 'ico-lg') ?></div>
      <h1>YemekKart Kurulum Sihirbazı</h1>
      <p><?= $alreadyInstalled ? 'Kurulum tamamlandı.' : 'MySQL veritabanı ve yönetici hesabı kurulumu' ?></p>
    </div>

    <?php foreach ($errors as $err): ?>
      <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>

    <?php foreach ($messages as $msg): ?>
      <div class="alert alert-success"><?= e($msg) ?></div>
    <?php endforeach; ?>

    <?php if ($alreadyInstalled): ?>
      <div class="alert alert-info">
        Sistem veritabanı kurulu durumda. Güvenliğiniz için kurulum tamamlandıktan sonra <code>install.php</code> dosyasını silebilirsiniz.
      </div>
      <a href="login.php" class="btn btn-primary btn-lg btn-block">Giriş Ekranına Git &rarr;</a>
    <?php else: ?>
      <form method="post" action="install.php">
        <?= csrf_field() ?>
        <div class="form-grid">
          <div class="form-group col-full">
            <label class="form-label" for="school_name">Okul Adı</label>
            <input class="form-control" type="text" id="school_name" name="school_name" value="Atatürk Anadolu Lisesi" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="admin_user">Yönetici Kullanıcı Adı</label>
            <input class="form-control" type="text" id="admin_user" name="admin_user" value="admin" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="admin_name">Yönetici Adı Soyadı</label>
            <input class="form-control" type="text" id="admin_name" name="admin_name" value="Sistem Yöneticisi" required>
          </div>
          <div class="form-group col-full">
            <label class="form-label" for="admin_pass">Yönetici Şifresi <span class="req">*</span></label>
            <input class="form-control" type="password" id="admin_pass" name="admin_pass" value="admin123" minlength="6" required>
            <span class="form-hint">Varsayılan: admin123 (güvenliğiniz için güçlü bir şifre belirleyiniz).</span>
          </div>
          <div class="form-group col-full">
            <label class="check-row">
              <input type="checkbox" name="load_demo" value="1" checked>
              <span>6 adet örnek öğrenci ve yemek hakkı kaydı yükle (QR kartlarıyla test için)</span>
            </label>
          </div>
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block mt-2">
          Veritabanını Kur ve Başlat
        </button>
      </form>
    <?php endif; ?>
  </div>
</body>
</html>
