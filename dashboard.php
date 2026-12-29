<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_admin();
$pdo = get_db();

$lowThreshold = (int) get_setting('low_credit_threshold', '3');

// Özet istatistikler
$statsStmt = $pdo->prepare("
    SELECT
      COUNT(*) AS total_students,
      SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_students,
      COALESCE(SUM(CASE WHEN status = 'active' THEN meal_credits ELSE 0 END), 0) AS total_credits,
      SUM(CASE WHEN status = 'active' AND meal_credits <= :t AND meal_credits > 0 THEN 1 ELSE 0 END) AS low_credit_count,
      SUM(CASE WHEN status = 'active' AND meal_credits <= 0 THEN 1 ELSE 0 END) AS empty_credit_count
    FROM students
");
$statsStmt->execute([':t' => $lowThreshold]);
$stats = $statsStmt->fetch();

$todayMeals = (int) $pdo->query("
    SELECT COUNT(*) FROM meal_transactions
    WHERE tx_type = 'consume' AND is_reverted = 0 AND DATE(created_at) = CURDATE()
")->fetchColumn();

$todayByMealRows = $pdo->query("
    SELECT meal_type, COUNT(*) AS cnt FROM meal_transactions
    WHERE tx_type = 'consume' AND is_reverted = 0 AND DATE(created_at) = CURDATE()
    GROUP BY meal_type
")->fetchAll();
$todayByMeal = ['sabah' => 0, 'ogle' => 0, 'aksam' => 0];
foreach ($todayByMealRows as $r) {
    if (isset($todayByMeal[$r['meal_type']])) {
        $todayByMeal[$r['meal_type']] = (int) $r['cnt'];
    }
}

// Son 7 günün yemek kullanım grafiği
$chartRows = $pdo->query("
    SELECT DATE(created_at) AS d, COUNT(*) AS cnt
    FROM meal_transactions
    WHERE tx_type = 'consume' AND is_reverted = 0
      AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY DATE(created_at)
")->fetchAll();
$chartMap = [];
foreach ($chartRows as $r) {
    $chartMap[$r['d']] = (int) $r['cnt'];
}
$dayNames = ['Paz', 'Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt'];
$chartDays = [];
$maxChart = 1;
for ($i = 6; $i >= 0; $i--) {
    $ts = strtotime("-{$i} days");
    $key = date('Y-m-d', $ts);
    $val = $chartMap[$key] ?? 0;
    if ($val > $maxChart) {
        $maxChart = $val;
    }
    $chartDays[] = [
        'label' => $dayNames[(int) date('w', $ts)],
        'date'  => date('d.m', $ts),
        'count' => $val,
    ];
}

// Hakkı azalan / biten öğrenciler
$lowStudents = $pdo->prepare("
    SELECT id, school_no, school_card_id, first_name, last_name, class_name, meal_credits, photo_path
    FROM students
    WHERE status = 'active' AND meal_credits <= :t
    ORDER BY meal_credits ASC, first_name ASC
    LIMIT 6
");
$lowStudents->execute([':t' => $lowThreshold]);
$lowStudents = $lowStudents->fetchAll();

// Son hareketler
$recentTx = $pdo->query("
    SELECT t.*, s.first_name, s.last_name, s.school_no, s.class_name
    FROM meal_transactions t
    INNER JOIN students s ON s.id = t.student_id
    ORDER BY t.id DESC
    LIMIT 8
")->fetchAll();

render_header('Genel Bakış', 'dashboard');
?>

<div class="stats-grid">
  <div class="stat-card">
    <div>
      <div class="stat-label">Toplam Öğrenci</div>
      <div class="stat-value"><?= number_format((int) $stats['active_students']) ?></div>
      <div class="stat-sub">Toplam kayıt: <?= number_format((int) $stats['total_students']) ?></div>
    </div>
    <div class="stat-icon blue"><?= icon('students') ?></div>
  </div>

  <div class="stat-card">
    <div>
      <div class="stat-label">Bugün Yemek Yiyen</div>
      <div class="stat-value"><?= number_format($todayMeals) ?></div>
      <div class="stat-sub">Sabah <?= $todayByMeal['sabah'] ?> &middot; Öğle <?= $todayByMeal['ogle'] ?> &middot; Akşam <?= $todayByMeal['aksam'] ?></div>
    </div>
    <div class="stat-icon emerald"><?= icon('utensils') ?></div>
  </div>

  <div class="stat-card">
    <div>
      <div class="stat-label">Kalan Toplam Hak</div>
      <div class="stat-value"><?= number_format((int) $stats['total_credits']) ?></div>
      <div class="stat-sub">Aktif öğrencilerin toplamı</div>
    </div>
    <div class="stat-icon amber"><?= icon('credit') ?></div>
  </div>

  <div class="stat-card">
    <div>
      <div class="stat-label">Hakkı Biten / Azalan</div>
      <div class="stat-value"><?= number_format((int) $stats['empty_credit_count'] + (int) $stats['low_credit_count']) ?></div>
      <div class="stat-sub"><?= (int) $stats['empty_credit_count'] ?> biten &middot; <?= (int) $stats['low_credit_count'] ?> azalan (&le;<?= $lowThreshold ?>)</div>
    </div>
    <div class="stat-icon rose"><?= icon('alert') ?></div>
  </div>
</div>

<div class="card mb-3">
  <div class="card-body" style="display:flex; flex-wrap:wrap; gap:0.65rem; align-items:center; justify-content:space-between;">
    <div>
      <strong style="font-size:1rem;">Hızlı İşlemler</strong>
      <div class="cell-sub">Yemekhane geçiş ekranına geçebilir veya yeni öğrenci / yemek hakkı ekleyebilirsiniz.</div>
    </div>
    <div class="btn-group">
      <a href="kiosk.php" class="btn btn-primary"><?= icon('scan', 'ico-sm') ?> QR Geçiş Ekranı</a>
      <a href="student_form.php" class="btn btn-dark"><?= icon('user-plus', 'ico-sm') ?> Yeni Öğrenci</a>
      <a href="credits.php" class="btn btn-outline"><?= icon('credit', 'ico-sm') ?> Toplu Hak Yükle</a>
      <a href="student_card.php?all=1" target="_blank" class="btn btn-outline"><?= icon('printer', 'ico-sm') ?> QR Kartları Yazdır</a>
    </div>
  </div>
</div>

<div class="grid-asym mb-3">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= icon('history', 'ico-sm') ?> Son 7 Gün Yemek Kullanımı</h2>
      <span class="badge badge-success">Günlük</span>
    </div>
    <div class="card-body">
      <div class="bar-chart" role="img" aria-label="Son 7 günün yemek kullanım grafiği">
        <?php foreach ($chartDays as $day): ?>
          <?php $pct = $maxChart > 0 ? round(($day['count'] / $maxChart) * 100) : 0; ?>
          <div class="bar-col">
            <span class="bar-count"><?= $day['count'] ?></span>
            <div class="bar-track">
              <div class="bar-fill" style="height: <?= max(3, $pct) ?>%;"></div>
            </div>
            <span class="bar-label"><?= e($day['label']) ?></span>
            <span class="cell-sub" style="font-size:0.67rem;"><?= e($day['date']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= icon('alert', 'ico-sm') ?> Hakkı Azalan / Bitenler</h2>
      <a href="students.php?credit_filter=low" class="btn btn-outline btn-sm">Tümünü Gör</a>
    </div>
    <?php if (empty($lowStudents)): ?>
      <div class="empty-state">
        Harika! Hakkı azalan veya biten öğrenci bulunmuyor.
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <tbody>
            <?php foreach ($lowStudents as $stu): ?>
              <tr>
                <td>
                  <div class="student-cell" style="min-width:140px;">
                    <div class="avatar">
                      <?php if ($stu['photo_path']): ?>
                        <img src="<?= e($stu['photo_path']) ?>" alt="">
                      <?php else: ?>
                        <?= e(student_initials($stu['first_name'], $stu['last_name'])) ?>
                      <?php endif; ?>
                    </div>
                    <div>
                      <a href="student_form.php?id=<?= (int) $stu['id'] ?>" class="cell-primary"><?= e($stu['first_name'] . ' ' . $stu['last_name']) ?></a>
                      <span class="cell-sub">No: <?= e($stu['school_no']) ?> &middot; <?= e($stu['class_name'] ?: '-') ?></span>
                    </div>
                  </div>
                </td>
                <td style="text-align:right; white-space:nowrap;">
                  <span class="credit-pill <?= credit_badge_class((int) $stu['meal_credits']) ?>"><?= (int) $stu['meal_credits'] ?> hak</span>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h2 class="card-title"><?= icon('utensils', 'ico-sm') ?> Son Yemek & Hak Hareketleri</h2>
    <a href="transactions.php" class="btn btn-outline btn-sm">Tüm Hareketler</a>
  </div>
  <?php if (empty($recentTx)): ?>
    <div class="empty-state">Henüz yemek veya hak hareketi kaydı yok.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Öğrenci</th>
            <th>İşlem</th>
            <th>Öğün / Yöntem</th>
            <th>Değişim</th>
            <th>Kalan</th>
            <th>Tarih</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentTx as $tx): ?>
            <?php $meta = tx_type_meta($tx['tx_type']); ?>
            <tr>
              <td>
                <span class="cell-primary"><?= e($tx['first_name'] . ' ' . $tx['last_name']) ?></span>
                <span class="cell-sub">No: <?= e($tx['school_no']) ?> &middot; <?= e($tx['class_name'] ?: '-') ?></span>
              </td>
              <td>
                <span class="badge <?= e($meta['class']) ?>"><?= e($meta['label']) ?></span>
                <?php if ((int) $tx['is_reverted'] === 1): ?>
                  <span class="badge badge-neutral">İade Edildi</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="cell-primary" style="font-weight:600;"><?= e(meal_label($tx['meal_type'])) ?></span>
                <span class="cell-sub"><?= e(method_label($tx['method'])) ?></span>
              </td>
              <td>
                <strong style="color: <?= (int) $tx['amount'] < 0 ? 'var(--danger)' : 'var(--primary)' ?>;">
                  <?= (int) $tx['amount'] > 0 ? '+' : '' ?><?= (int) $tx['amount'] ?>
                </strong>
              </td>
              <td><span class="credit-pill <?= credit_badge_class((int) $tx['balance_after']) ?>"><?= (int) $tx['balance_after'] ?></span></td>
              <td class="cell-sub" style="white-space:nowrap;"><?= e(format_dt($tx['created_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php render_footer('dashboard'); ?>
