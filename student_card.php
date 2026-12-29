<?php
/**
 * YemekKart - Yazdırılabilir Öğrenci QR Okul Kimlik Kartı
 * Kullanım:
 *   student_card.php?id=5        (tek öğrenci)
 *   student_card.php?class=10-B  (sınıf kartları)
 *   student_card.php?all=1       (tüm aktif öğrenciler)
 */

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/icons.php';

require_login();
$pdo = get_db();

$id = (int) ($_GET['id'] ?? 0);
$class = trim((string) ($_GET['class'] ?? ''));
$all = !empty($_GET['all']);

if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM students WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $students = $stmt->fetchAll();
    $title = $students ? ($students[0]['first_name'] . ' ' . $students[0]['last_name'] . ' — Kimlik Kartı') : 'Kimlik Kartı';
} elseif ($class !== '') {
    $stmt = $pdo->prepare('SELECT * FROM students WHERE class_name = :c AND status = "active" ORDER BY first_name, last_name');
    $stmt->execute([':c' => $class]);
    $students = $stmt->fetchAll();
    $title = $class . ' Sınıfı QR Kimlik Kartları';
} else {
    $students = $pdo->query('SELECT * FROM students WHERE status = "active" ORDER BY class_name, first_name, last_name')->fetchAll();
    $title = 'Tüm Öğrenci QR Kimlik Kartları';
}

$schoolName = get_setting('school_name', 'Atatürk Anadolu Lisesi');
$footerText = get_setting('card_footer_text');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title) ?></title>
  <link rel="stylesheet" href="assets/css/style.css?v=<?= e(APP_VERSION) ?>">
  <style>
    body { background: #e2e8f0; }
    .print-toolbar {
      position: sticky;
      top: 0;
      z-index: 20;
      background: #0f172a;
      color: #fff;
      padding: 0.85rem 1.25rem;
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 0.75rem;
      box-shadow: var(--shadow-md);
    }
    .cards-sheet {
      max-width: 1120px;
      margin: 1.5rem auto;
      padding: 0 1rem 2rem;
      display: flex;
      flex-wrap: wrap;
      justify-content: center;
      gap: 1.25rem;
    }
    .id-card {
      break-inside: avoid;
      page-break-inside: avoid;
    }
    @media (max-width: 480px) {
      .print-toolbar {
        padding: 0.75rem 1rem;
      }
      .print-toolbar .btn-group {
        width: 100%;
      }
      .print-toolbar .btn {
        flex: 1;
      }
      .cards-sheet {
        padding: 0 0.75rem 1.5rem;
        margin: 1rem auto;
      }
    }
    @media print {
      @page { size: A4; margin: 10mm; }
      body { background: #fff !important; }
      .print-toolbar { display: none !important; }
      .cards-sheet {
        margin: 0;
        padding: 0;
        gap: 6mm;
        justify-content: flex-start;
      }
      .id-card {
        width: 85.6mm;
        box-shadow: none;
        border: 0.4mm solid #94a3b8;
        border-radius: 3mm;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
      }
    }
  </style>
</head>
<body>
  <div class="print-toolbar">
    <div>
      <strong><?= e($title) ?></strong>
      <div style="font-size:0.78rem;color:#94a3b8;"><?= count($students) ?> kart hazırlandı</div>
    </div>
    <div class="btn-group">
      <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
        <?= icon('printer', 'ico-sm') ?> Yazdır / PDF Kaydet
      </button>
      <a href="students.php" class="btn btn-outline btn-sm" style="background:rgba(255,255,255,0.1);color:#fff;border-color:rgba(255,255,255,0.2);">
        Panele Dön
      </a>
    </div>
  </div>

  <div class="cards-sheet">
    <?php if (empty($students)): ?>
      <div class="card" style="padding:2rem;text-align:center;">
        Yazdırılacak öğrenci kartı bulunamadı.
      </div>
    <?php else: ?>
      <?php foreach ($students as $s): ?>
        <div class="id-card">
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
                  <?php if (!empty($s['photo_path'])): ?>
                    <img src="<?= e($s['photo_path']) ?>" alt="">
                  <?php else: ?>
                    <?= e(student_initials($s['first_name'], $s['last_name'])) ?>
                  <?php endif; ?>
                </div>
                <div>
                  <div class="id-card-name"><?= e($s['first_name'] . ' ' . $s['last_name']) ?></div>
                  <div class="id-card-class">Sınıf: <?= e($s['class_name'] ?: '-') ?></div>
                </div>
              </div>
              <div class="id-info-list">
                <span>Okul No</span><strong><?= e($s['school_no']) ?></strong>
                <span>Kart ID</span><strong class="mono"><?= e($s['school_card_id']) ?></strong>
                <span>T.C.</span><strong class="mono"><?= e(mask_tc($s['tc_no'])) ?></strong>
              </div>
            </div>
            <div class="id-card-qr">
              <img src="api/qr_svg.php?data=<?= urlencode($s['qr_token']) ?>&size=220&margin=2" alt="QR Kod">
              <small><?= e($s['qr_token']) ?></small>
            </div>
          </div>
          <div class="id-card-footer"><?= e($footerText) ?></div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</body>
</html>
