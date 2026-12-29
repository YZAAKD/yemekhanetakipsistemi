<?php
/**
 * YemekKart - Ortak Yönetim Paneli Düzeni (Header / Sidebar / Footer)
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';

function render_header(string $title, string $activePage = 'dashboard', string $extraHead = ''): void
{
    $user = current_user();
    $schoolName = get_setting('school_name', 'Atatürk Anadolu Lisesi');
    $appTitle = get_setting('app_title', 'YemekKart Takip');
    $isAdmin = is_admin();

    $navItems = [
        ['id' => 'dashboard',    'label' => 'Genel Bakış',      'href' => 'dashboard.php',     'icon' => 'dashboard', 'admin' => true],
        ['id' => 'kiosk',        'label' => 'Yemekhane Geçiş',  'href' => 'kiosk.php',         'icon' => 'scan',      'admin' => false],
        ['id' => 'students',     'label' => 'Öğrenciler',       'href' => 'students.php',      'icon' => 'students',  'admin' => false],
        ['id' => 'credits',      'label' => 'Toplu Hak Yükle',  'href' => 'credits.php',       'icon' => 'credit',    'admin' => true],
        ['id' => 'transactions', 'label' => 'Yemek Hareketleri','href' => 'transactions.php',  'icon' => 'history',   'admin' => false],
        ['id' => 'import',       'label' => 'İçe / Dışa Aktar', 'href' => 'import_export.php', 'icon' => 'upload',    'admin' => true],
        ['id' => 'users',        'label' => 'Yetkili Hesaplar', 'href' => 'users.php',         'icon' => 'shield',    'admin' => true],
        ['id' => 'settings',     'label' => 'Sistem Ayarları',  'href' => 'settings.php',      'icon' => 'settings',  'admin' => true],
    ];
    ?>
<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#0f172a">
  <title><?= e($title) ?> — <?= e($appTitle) ?></title>
  <link rel="stylesheet" href="assets/css/style.css?v=<?= e(APP_VERSION) ?>">
  <?= $extraHead ?>
</head>
<body>
<div class="app-shell">
  <!-- Mobil Arkaplan Örtüsü -->
  <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

  <!-- Sol Menü -->
  <aside class="sidebar" id="sidebar" aria-label="Ana menü">
    <div class="sidebar-brand">
      <a href="<?= $isAdmin ? 'dashboard.php' : 'kiosk.php' ?>" class="brand-link">
        <span class="brand-logo"><?= icon('utensils', 'ico-brand') ?></span>
        <span class="brand-text">
          <strong><?= e($appTitle) ?></strong>
          <small><?= e($schoolName) ?></small>
        </span>
      </a>
      <button type="button" class="icon-btn sidebar-close" id="sidebarClose" aria-label="Menüyü kapat">
        <?= icon('x') ?>
      </button>
    </div>

    <nav class="sidebar-nav">
      <div class="nav-section-label">Yönetim</div>
      <?php foreach ($navItems as $item): ?>
        <?php if ($item['admin'] && !$isAdmin) continue; ?>
        <a href="<?= e($item['href']) ?>" class="nav-link <?= $activePage === $item['id'] ? 'active' : '' ?>">
          <?= icon($item['icon']) ?>
          <span><?= e($item['label']) ?></span>
        </a>
      <?php endforeach; ?>

      <div class="nav-section-label" style="margin-top:1.25rem;">Öğrenci Erişimi</div>
      <a href="sorgula.php" target="_blank" rel="noopener" class="nav-link">
        <?= icon('id-card') ?>
        <span>Bakiye Sorgula</span>
        <?= icon('external', 'ico-xs ml-auto') ?>
      </a>
      <a href="student_card.php?all=1" target="_blank" rel="noopener" class="nav-link">
        <?= icon('printer') ?>
        <span>Toplu Kart Yazdır</span>
      </a>
    </nav>

    <?php if ($user): ?>
    <div class="sidebar-footer">
      <div class="user-mini">
        <div class="user-avatar"><?= e(mb_strtoupper(mb_substr($user['full_name'], 0, 1, 'UTF-8'), 'UTF-8')) ?></div>
        <div class="user-meta">
          <strong><?= e($user['full_name']) ?></strong>
          <small><?= $user['role'] === 'admin' ? 'Yönetici' : 'Yemekhane Görevlisi' ?></small>
        </div>
      </div>
      <a href="logout.php" class="btn-logout" title="Güvenli Çıkış">
        <?= icon('logout') ?>
        <span>Çıkış</span>
      </a>
    </div>
    <?php endif; ?>
  </aside>

  <!-- Ana İçerik -->
  <div class="app-main">
    <header class="topbar">
      <div class="topbar-left">
        <button type="button" class="icon-btn menu-toggle" id="menuToggle" aria-label="Menüyü aç">
          <?= icon('menu') ?>
        </button>
        <div>
          <h1 class="page-title"><?= e($title) ?></h1>
        </div>
      </div>
      <div class="topbar-right">
        <span class="topbar-date"><?= e(format_date_tr()) ?></span>
        <?php if ($activePage !== 'kiosk'): ?>
          <a href="kiosk.php" class="btn btn-primary btn-sm">
            <?= icon('scan', 'ico-sm') ?>
            <span class="hide-sm">QR Geçiş Ekranı</span>
          </a>
        <?php endif; ?>
      </div>
    </header>

    <main class="content">
      <?php foreach (get_flashes() as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
          <span class="alert-icon">
            <?= $flash['type'] === 'success' ? icon('check') : icon('alert') ?>
          </span>
          <span><?= e($flash['message']) ?></span>
          <button type="button" class="alert-close" onclick="this.parentElement.remove()" aria-label="Kapat">&times;</button>
        </div>
      <?php endforeach; ?>
    <?php
}

function render_footer(string $activePage = 'dashboard', string $extraScripts = ''): void
{
    $isAdmin = is_admin();
    ?>
    </main>

    <footer class="app-footer">
      <span><?= e(get_setting('school_name')) ?> &middot; <?= e(get_setting('app_title')) ?> v<?= e(APP_VERSION) ?></span>
      <span>PHP + MySQL Mobil Uyumlu Öğrenci Yemek Hakkı Takip Sistemi</span>
    </footer>
  </div>
</div>

<!-- Mobil Alt Hızlı Menü -->
<nav class="mobile-bottom-nav" aria-label="Mobil hızlı menü">
  <?php if ($isAdmin): ?>
  <a href="dashboard.php" class="mnav-item <?= $activePage === 'dashboard' ? 'active' : '' ?>">
    <?= icon('dashboard') ?>
    <span>Özet</span>
  </a>
  <?php endif; ?>
  <a href="kiosk.php" class="mnav-item mnav-primary <?= $activePage === 'kiosk' ? 'active' : '' ?>">
    <?= icon('scan') ?>
    <span>QR Okut</span>
  </a>
  <a href="students.php" class="mnav-item <?= $activePage === 'students' ? 'active' : '' ?>">
    <?= icon('students') ?>
    <span>Öğrenci</span>
  </a>
  <a href="transactions.php" class="mnav-item <?= $activePage === 'transactions' ? 'active' : '' ?>">
    <?= icon('history') ?>
    <span>Hareket</span>
  </a>
</nav>

<script src="assets/js/app.js?v=<?= e(APP_VERSION) ?>"></script>
<?= $extraScripts ?>
</body>
</html>
    <?php
}
