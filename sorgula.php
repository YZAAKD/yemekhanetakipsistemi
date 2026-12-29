<?php
/**
 * YemekKart - Öğrenci / Veli Bakiye ve QR Kart Sorgulama Ekranı
 * Giriş gerektirmeden Okul No + Okul Kimlik Kartı ID (veya QR kodu) eşleşmesiyle güvenli sorgulama.
 */

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/icons.php';

if (!db_is_installed()) {
    redirect('install.php');
}

if (get_setting('allow_public_lookup', '1') !== '1') {
    http_response_code(403);
    exit('Öğrenci sorgulama ekranı yönetici tarafından kapatılmıştır.');
}

$student = null;
$recent = [];
$error = '';
$cardId = '';
$schoolNo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $schoolNo = trim((string) ($_POST['school_no'] ?? ''));
    $cardId = trim((string) ($_POST['school_card_id'] ?? ''));
    $wait = rate_limit_remaining_seconds('public_lookup', 15, 300);

    if ($wait > 0) {
        $error = "Çok fazla deneme yaptınız. Lütfen {$wait} saniye bekleyiniz.";
    } elseif (!verify_csrf()) {
        $error = 'Güvenlik doğrulaması başarısız. Lütfen tekrar deneyiniz.';
    } elseif ($schoolNo === '' || $cardId === '') {
        $error = 'Lütfen okul numaranızı ve okul kimlik kartı ID (veya QR kod) bilginizi giriniz.';
    } else {
        $pdo = get_db();
        $stmt = $pdo->prepare(
            'SELECT * FROM students
             WHERE school_no = :sno AND (school_card_id = :cid OR qr_token = :qr)
             LIMIT 1'
        );
        $stmt->execute([':sno' => $schoolNo, ':cid' => $cardId, ':qr' => $cardId]);
        $student = $stmt->fetch() ?: null;

        if (!$student) {
            rate_limit_hit('public_lookup', 300);
            $error = 'Girilen Okul Numarası ve Okul Kimlik Kartı ID ile eşleşen öğrenci bulunamadı.';
        } else {
            rate_limit_clear('public_lookup');
            $txStmt = $pdo->prepare(
                'SELECT tx_type, meal_type, amount, balance_after, is_reverted, created_at
                 FROM meal_transactions
                 WHERE student_id = :sid
                 ORDER BY id DESC LIMIT 6'
            );
            $txStmt->execute([':sid' => $student['id']]);
            $recent = $txStmt->fetchAll();
        }
    }
}

$schoolName = get_setting('school_name', 'Atatürk Anadolu Lisesi');
$appTitle = get_setting('app_title', 'YemekKart Takip');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#0f172a">
  <title>Yemek Hakkı Sorgula — <?= e($appTitle) ?></title>
  <link rel="stylesheet" href="assets/css/style.css?v=<?= e(APP_VERSION) ?>">
</head>
<body class="auth-page">
  <div class="auth-card wide">
    <div class="auth-brand">
      <div class="brand-logo"><?= icon('id-card', 'ico-lg') ?></div>
      <h1>Yemek Hakkı & QR Kartım</h1>
      <p><?= e($schoolName) ?></p>
    </div>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error"><?= icon('alert') ?><span><?= e($error) ?></span></div>
    <?php endif; ?>

    <?php if (!$student): ?>
      <form method="post" action="sorgula.php">
        <?= csrf_field() ?>
        <div class="form-group mb-2">
          <label class="form-label" for="school_no">Okul Numarası</label>
          <input class="form-control" type="text" id="school_no" name="school_no" value="<?= e($schoolNo) ?>" required placeholder="örn: 1042">
        </div>
        <div class="form-group mb-3">
          <label class="form-label" for="school_card_id">Okul Kimlik Kartı ID veya QR Kodu</label>
          <input class="form-control mono" type="text" id="school_card_id" name="school_card_id" value="<?= e($cardId) ?>" required placeholder="örn: OKL-2026-001">
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block">
          <?= icon('search', 'ico-sm') ?> Yemek Hakkımı Sorgula
        </button>
      </form>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;align-items:center;gap:1rem;">
        <div class="result-credits-box" style="width:100%;justify-content:center;padding:0.9rem;">
          <span class="cell-sub" style="font-size:0.95rem;">Kalan Yemek Hakkı:</span>
          <strong style="color: <?= (int) $student['meal_credits'] <= 0 ? 'var(--danger)' : 'var(--primary)' ?>;">
            <?= (int) $student['meal_credits'] ?>
          </strong>
          <span style="font-weight:700;">öğün</span>
        </div>

        <div class="id-card" style="margin:0 auto;">
          <div class="id-card-header">
            <div class="id-card-school">
              <strong><?= e($schoolName) ?></strong>
              <small>Öğrenci Yemek Kimlik Kartı</small>
            </div>
            <span class="id-card-tag">YemekKart</span>
          </div>
          <div class="id-card-body">
            <div class="id-card-student">
              <div class="id-card-person">
                <div class="id-card-avatar">
                  <?php if (!empty($student['photo_path'])): ?>
                    <img src="<?= e($student['photo_path']) ?>" alt="">
                  <?php else: ?>
                    <?= e(student_initials($student['first_name'], $student['last_name'])) ?>
                  <?php endif; ?>
                </div>
                <div>
                  <div class="id-card-name"><?= e($student['first_name'] . ' ' . $student['last_name']) ?></div>
                  <div class="id-card-class">Sınıf: <?= e($student['class_name'] ?: '-') ?></div>
                </div>
              </div>
              <div class="id-info-list">
                <span>Okul No</span><strong><?= e($student['school_no']) ?></strong>
                <span>Kart ID</span><strong class="mono"><?= e($student['school_card_id']) ?></strong>
                <span>T.C.</span><strong class="mono"><?= e(mask_tc($student['tc_no'], true)) ?></strong>
              </div>
            </div>
            <div class="id-card-qr">
              <img src="api/qr_svg.php?data=<?= urlencode($student['qr_token']) ?>&size=220&margin=2" alt="QR Kod">
              <small><?= e($student['qr_token']) ?></small>
            </div>
          </div>
          <div class="id-card-footer">Yemekhanede bu QR kodu okutarak geçiş yapabilirsiniz.</div>
        </div>

        <?php if (!empty($recent)): ?>
          <div class="card" style="width:100%;">
            <div class="card-header">
              <h3 class="card-title" style="font-size:0.9rem;">Son Hareketler</h3>
            </div>
            <div class="table-wrap">
              <table class="table" style="font-size:0.82rem;">
                <tbody>
                  <?php foreach ($recent as $r): ?>
                    <?php $meta = tx_type_meta($r['tx_type']); ?>
                    <tr>
                      <td>
                        <span class="badge <?= e($meta['class']) ?>" style="font-size:0.7rem;"><?= e($meta['label']) ?></span>
                        <span class="cell-sub"><?= e(meal_label($r['meal_type'])) ?></span>
                      </td>
                      <td><strong><?= (int) $r['amount'] > 0 ? '+' : '' ?><?= (int) $r['amount'] ?></strong></td>
                      <td class="cell-sub" style="text-align:right;"><?= e(format_dt($r['created_at'])) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        <?php endif; ?>

        <a href="sorgula.php" class="btn btn-outline btn-block">Yeni Sorgulama Yap</a>
      </div>
    <?php endif; ?>

    <div class="auth-footer-links">
      Yönetici veya yemekhane görevlisi misiniz? <a href="login.php">Giriş Yap &rarr;</a>
    </div>
  </div>
</body>
</html>
