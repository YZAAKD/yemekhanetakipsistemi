<?php
/**
 * YemekKart - Yardımcı Fonksiyonlar, Güvenlik ve Ayar Yönetimi
 */

require_once __DIR__ . '/../config/db.php';

/**
 * Temel HTTP güvenlik başlıklarını gönderir.
 */
function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
}

/**
 * XSS korumalı HTML çıktısı.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * LIKE aramalarında % _ ! karakterlerini kaçırır (MySQL/MariaDB uyumlu ESCAPE '!').
 */
function escape_like(string $value): string
{
    return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
}

/**
 * CSV formül enjeksiyonuna karşı hücre değerini güvenli hale getirir.
 */
function csv_safe_cell(mixed $value): string
{
    $str = (string) $value;
    if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
        return "'" . $str;
    }
    return $str;
}

/**
 * Aynı site içi güvenli göreli URL kontrolü (Open Redirect koruması).
 */
function safe_local_url(string $url, string $fallback = 'students.php'): string
{
    $url = trim($url);
    if ($url === '' || str_contains($url, '://') || str_starts_with($url, '//') || str_contains($url, "\n") || str_contains($url, "\r")) {
        return $fallback;
    }
    return $url;
}

/**
 * CSRF token üretir veya mevcut olanı döndürür.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Formlar için gizli CSRF input alanı.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Gönderilen CSRF token'ı doğrular.
 */
function verify_csrf(?string $token = null): bool
{
    $submitted = $token ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($_SESSION['csrf_token']) || !is_string($submitted) || $submitted === '') {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submitted);
}

/**
 * Yönlendirme yardımcı fonksiyonu.
 */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * Flash mesaj ekler.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash_messages'][] = [
        'type'    => $type, // success, error, warning, info
        'message' => $message,
    ];
}

/**
 * Flash mesajları alır ve oturumdan temizler.
 */
function get_flashes(): array
{
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $messages;
}

/**
 * Sistem ayarlarını önbellekli olarak yükler.
 */
function get_settings(bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }

    $defaults = [
        'school_name'            => 'Atatürk Anadolu Lisesi',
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

    try {
        $pdo = get_db();
        $rows = $pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
        foreach ($rows as $row) {
            $defaults[$row['setting_key']] = $row['setting_value'];
        }
    } catch (Throwable $e) {
        // Kurulum yapılmadıysa varsayılanları kullan
    }

    $cache = $defaults;
    return $cache;
}

/**
 * Tek bir ayar değeri döndürür.
 */
function get_setting(string $key, string $default = ''): string
{
    $settings = get_settings();
    return isset($settings[$key]) ? (string) $settings[$key] : $default;
}

/**
 * Ayar kaydeder veya günceller.
 */
function save_setting(string $key, string $value): void
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([':k' => $key, ':v' => $value]);
    get_settings(true);
}

/**
 * T.C. Kimlik Numarasını KVKK'ya uygun maskeler.
 */
function mask_tc(?string $tc, bool $force = false): string
{
    $tc = trim((string) $tc);
    if ($tc === '') {
        return '-';
    }
    $shouldMask = $force || get_setting('mask_tc_in_lists', '1') === '1';
    if (!$shouldMask || strlen($tc) !== 11) {
        return $tc;
    }
    return substr($tc, 0, 3) . '*****' . substr($tc, -3);
}

/**
 * Benzersiz öğrenci QR kodu token'ı üretir.
 */
function generate_qr_token(): string
{
    return 'YK-' . strtoupper(bin2hex(random_bytes(6)));
}

/**
 * Öğün etiketleri.
 */
function meal_labels(): array
{
    return [
        'sabah' => 'Sabah Kahvaltısı',
        'ogle'  => 'Öğle Yemeği',
        'aksam' => 'Akşam Yemeği',
        'diger' => 'Diğer Öğün',
    ];
}

function meal_label(string $meal): string
{
    $labels = meal_labels();
    return $labels[$meal] ?? $meal;
}

/**
 * İşlem türü etiketleri ve CSS sınıfları.
 */
function tx_type_meta(string $type): array
{
    return match ($type) {
        'consume' => ['label' => 'Yemek Düşümü', 'class' => 'badge-danger'],
        'load'    => ['label' => 'Hak Yükleme',  'class' => 'badge-success'],
        'refund'  => ['label' => 'İade / Geri Alma', 'class' => 'badge-info'],
        'adjust'  => ['label' => 'Düzeltme',     'class' => 'badge-warning'],
        default   => ['label' => $type,          'class' => 'badge-neutral'],
    };
}

/**
 * Okutma / işlem yöntemi etiketi.
 */
function method_label(string $method): string
{
    return match ($method) {
        'qr'        => 'QR Kod',
        'card_id'   => 'Okul Kimlik Kartı',
        'school_no' => 'Okul Numarası',
        'tc'        => 'T.C. Kimlik',
        'name'      => 'Ad Soyad',
        'manual'    => 'Manuel İşlem',
        'bulk'      => 'Toplu Yükleme',
        'import'    => 'CSV İçe Aktarım',
        default     => $method,
    };
}

/**
 * Öğrencinin baş harflerini döndürür.
 */
function student_initials(string $firstName, string $lastName): string
{
    $f = mb_substr(trim($firstName), 0, 1, 'UTF-8');
    $l = mb_substr(trim($lastName), 0, 1, 'UTF-8');
    return mb_strtoupper($f . $l, 'UTF-8');
}

/**
 * Tarih-saat formatlar (gg.aa.yyyy ss:dd).
 */
function format_dt(?string $datetime): string
{
    if (!$datetime) {
        return '-';
    }
    $ts = strtotime($datetime);
    return $ts ? date('d.m.Y H:i', $ts) : $datetime;
}

/**
 * Türkçe tarih formatlar (29 Aralık 2026).
 */
function format_date_tr(?string $date = null): string
{
    $months = [
        1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan',
        5 => 'Mayıs', 6 => 'Haziran', 7 => 'Temmuz', 8 => 'Ağustos',
        9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık',
    ];
    $ts = $date ? strtotime($date) : time();
    return date('j', $ts) . ' ' . $months[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

/**
 * Güvenli öğrenci fotoğrafı yükleme.
 * Başarıda göreli URL, hatada null döndürür ve $error doldurulur.
 */
function handle_photo_upload(array $file, ?string &$error = null): ?string
{
    if (empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $error = 'Fotoğraf yüklenirken bir hata oluştu.';
        return null;
    }

    if (($file['size'] ?? 0) > MAX_PHOTO_SIZE) {
        $error = 'Fotoğraf boyutu en fazla 2 MB olabilir.';
        return null;
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    $mime = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($file['tmp_name']);
    } elseif (function_exists('mime_content_type')) {
        $mime = (string) mime_content_type($file['tmp_name']);
    }

    if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) {
        $error = 'Yalnızca geçerli JPG, PNG veya WEBP formatında fotoğraf yükleyebilirsiniz.';
        return null;
    }

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) {
        $error = 'Yükleme klasörü oluşturulamadı.';
        return null;
    }

    $filename = 'stu_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    $dest = UPLOAD_DIR . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        $error = 'Fotoğraf sunucuya kaydedilemedi.';
        return null;
    }

    return UPLOAD_URL . '/' . $filename;
}

/**
 * Eski öğrenci fotoğrafını güvenli biçimde siler.
 */
function delete_photo_file(?string $relativePath): void
{
    if (!$relativePath) {
        return;
    }
    $basename = basename($relativePath);
    if ($basename === '' || str_contains($basename, '..')) {
        return;
    }
    $full = UPLOAD_DIR . '/' . $basename;
    if (is_file($full)) {
        @unlink($full);
    }
}

/**
 * JSON yanıtı gönderir ve çıkar.
 */
function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Kalan hak miktarına göre renk/durum sınıfı.
 */
function credit_badge_class(int $credits): string
{
    $low = (int) get_setting('low_credit_threshold', '3');
    if ($credits <= 0) {
        return 'credit-empty';
    }
    if ($credits <= $low) {
        return 'credit-low';
    }
    return 'credit-ok';
}
