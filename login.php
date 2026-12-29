<?php
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/icons.php';

if (!db_is_installed()) {
    redirect('install.php');
}

if (is_logged_in()) {
    redirect(is_admin() ? 'dashboard.php' : 'kiosk.php');
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $wait = rate_limit_remaining_seconds('login', 8, 300);

    if ($wait > 0) {
        $error = "Çok fazla başarısız giriş denemesi. Lütfen {$wait} saniye sonra tekrar deneyiniz.";
    } elseif (!verify_csrf()) {
        $error = 'Güvenlik doğrulaması başarısız. Lütfen tekrar deneyiniz.';
    } elseif ($username === '' || $password === '') {
        $error = 'Kullanıcı adı ve şifre alanları zorunludur.';
    } elseif (attempt_login($username, $password)) {
        rate_limit_clear('login');
        redirect(is_admin() ? 'dashboard.php' : 'kiosk.php');
    } else {
        rate_limit_hit('login', 300);
        $error = 'Kullanıcı adı veya şifre hatalı.';
    }
}

$appTitle = get_setting('app_title', 'YemekKart Takip');
$schoolName = get_setting('school_name', 'Atatürk Anadolu Lisesi');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#0f172a">
  <title>Giriş Yap — <?= e($appTitle) ?></title>
  <link rel="stylesheet" href="assets/css/style.css?v=<?= e(APP_VERSION) ?>">
</head>
<body class="auth-page">
  <div class="auth-card">
    <div class="auth-brand">
      <div class="brand-logo"><?= icon('utensils', 'ico-lg') ?></div>
      <h1><?= e($appTitle) ?></h1>
      <p><?= e($schoolName) ?></p>
    </div>

    <?php foreach (get_flashes() as $flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endforeach; ?>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error">
        <?= icon('alert') ?>
        <span><?= e($error) ?></span>
      </div>
    <?php endif; ?>

    <form method="post" action="login.php" autocomplete="on">
      <?= csrf_field() ?>
      <div class="form-group mb-2">
        <label class="form-label" for="username">Kullanıcı Adı</label>
        <input class="form-control" type="text" id="username" name="username" value="<?= e($username) ?>" required autofocus placeholder="örn: admin">
      </div>
      <div class="form-group mb-3">
        <label class="form-label" for="password">Şifre</label>
        <input class="form-control" type="password" id="password" name="password" required placeholder="••••••••">
      </div>
      <button type="submit" class="btn btn-primary btn-lg btn-block">
        Yönetim Paneline Giriş
      </button>
    </form>

    <?php if (get_setting('allow_public_lookup', '1') === '1'): ?>
      <div class="auth-footer-links">
        Öğrenci veya veli misiniz?<br>
        <a href="sorgula.php">Kalan Yemek Hakkı & QR Kart Sorgula &rarr;</a>
      </div>
    <?php endif; ?>
  </div>
</body>
</html>
