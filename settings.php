<?php
require_once __DIR__ . '/inc/layout.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Güvenlik doğrulaması başarısız.');
        redirect('settings.php');
    }

    $schoolName = trim((string) ($_POST['school_name'] ?? ''));
    $appTitle   = trim((string) ($_POST['app_title'] ?? ''));
    $fields = [
        'school_name'            => $schoolName !== '' ? $schoolName : 'Atatürk Anadolu Lisesi',
        'app_title'              => $appTitle !== '' ? $appTitle : 'YemekKart Takip',
        'default_meal'           => in_array($_POST['default_meal'] ?? 'ogle', ['sabah', 'ogle', 'aksam'], true) ? $_POST['default_meal'] : 'ogle',
        'low_credit_threshold'   => (string) max(1, min(100, (int) ($_POST['low_credit_threshold'] ?? 3))),
        'card_footer_text'       => trim((string) ($_POST['card_footer_text'] ?? '')),
        'prevent_duplicate_meal' => !empty($_POST['prevent_duplicate_meal']) ? '1' : '0',
        'mask_tc_in_lists'       => !empty($_POST['mask_tc_in_lists']) ? '1' : '0',
        'allow_public_lookup'    => !empty($_POST['allow_public_lookup']) ? '1' : '0',
        'sound_enabled'          => !empty($_POST['sound_enabled']) ? '1' : '0',
    ];

    foreach ($fields as $k => $v) {
        save_setting($k, $v);
    }

    set_flash('success', 'Sistem ayarları kaydedildi.');
    redirect('settings.php');
}

$s = get_settings(true);

render_header('Sistem Ayarları', 'settings');
?>

<div class="card" style="max-width:780px;">
  <div class="card-header">
    <h2 class="card-title"><?= icon('settings', 'ico-sm') ?> Okul ve Yemekhane Ayarları</h2>
  </div>
  <div class="card-body">
    <form method="post" action="settings.php">
      <?= csrf_field() ?>
      <div class="form-grid">
        <div class="form-group">
          <label class="form-label" for="school_name">Okul / Kurum Adı</label>
          <input class="form-control" type="text" id="school_name" name="school_name" value="<?= e($s['school_name']) ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="app_title">Uygulama Başlığı</label>
          <input class="form-control" type="text" id="app_title" name="app_title" value="<?= e($s['app_title']) ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="default_meal">Varsayılan Öğün</label>
          <select class="form-control" id="default_meal" name="default_meal">
            <option value="sabah" <?= $s['default_meal'] === 'sabah' ? 'selected' : '' ?>>Sabah Kahvaltısı</option>
            <option value="ogle" <?= $s['default_meal'] === 'ogle' ? 'selected' : '' ?>>Öğle Yemeği</option>
            <option value="aksam" <?= $s['default_meal'] === 'aksam' ? 'selected' : '' ?>>Akşam Yemeği</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="low_credit_threshold">Düşük Hak Uyarı Eşiği</label>
          <input class="form-control" type="number" id="low_credit_threshold" name="low_credit_threshold" min="1" max="30" value="<?= e($s['low_credit_threshold']) ?>">
          <span class="form-hint">Bu sayı ve altında kalan haklar sarı uyarı olarak görünür.</span>
        </div>

        <div class="form-group col-full">
          <label class="form-label" for="card_footer_text">QR Kimlik Kartı Alt Açıklaması</label>
          <input class="form-control" type="text" id="card_footer_text" name="card_footer_text" value="<?= e($s['card_footer_text']) ?>">
        </div>

        <div class="form-group col-full" style="gap:0.75rem;padding-top:0.5rem;">
          <label class="check-row">
            <input type="checkbox" name="prevent_duplicate_meal" value="1" <?= $s['prevent_duplicate_meal'] === '1' ? 'checked' : '' ?>>
            <span>Aynı gün aynı öğünde mükerrer geçişi uyar / engelle</span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="mask_tc_in_lists" value="1" <?= $s['mask_tc_in_lists'] === '1' ? 'checked' : '' ?>>
            <span>Listelerde ve kartlarda T.C. Kimlik Numarasını maskele (KVKK: 123*****789)</span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="allow_public_lookup" value="1" <?= $s['allow_public_lookup'] === '1' ? 'checked' : '' ?>>
            <span>Öğrenci / veli bakiye ve QR kart sorgulama ekranını (<code>sorgula.php</code>) açık tut</span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="sound_enabled" value="1" <?= $s['sound_enabled'] === '1' ? 'checked' : '' ?>>
            <span>Yemekhane QR okutma ekranında sesli geri bildirim varsayılan olarak açık olsun</span>
          </label>
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-lg mt-3">
        <?= icon('check', 'ico-sm') ?> Ayarları Kaydet
      </button>
    </form>
  </div>
</div>

<?php render_footer('settings'); ?>
