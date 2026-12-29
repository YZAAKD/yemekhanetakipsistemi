<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_login();
$pdo = get_db();

// Geri alma (İade)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'revert') {
    if (!verify_csrf()) {
        set_flash('error', 'Güvenlik doğrulaması başarısız.');
        redirect('transactions.php');
    }
    $txId = (int) ($_POST['tx_id'] ?? 0);
    if ($txId > 0) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT * FROM meal_transactions WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $txId]);
            $tx = $stmt->fetch();

            if ($tx && $tx['tx_type'] === 'consume' && (int) $tx['is_reverted'] === 0) {
                $stuStmt = $pdo->prepare('SELECT * FROM students WHERE id = :id FOR UPDATE');
                $stuStmt->execute([':id' => $tx['student_id']]);
                $stu = $stuStmt->fetch();
                if ($stu) {
                    $refund = abs((int) $tx['amount']);
                    $before = (int) $stu['meal_credits'];
                    $after = $before + $refund;
                    $pdo->prepare('UPDATE students SET meal_credits = :c WHERE id = :id')
                        ->execute([':c' => $after, ':id' => $stu['id']]);

                    $pdo->prepare(
                        'INSERT INTO meal_transactions
                         (student_id, user_id, tx_type, meal_type, method, amount, balance_before, balance_after, description)
                         VALUES (:sid, :uid, "refund", :meal, "manual", :amt, :b, :a, :d)'
                    )->execute([
                        ':sid'  => $stu['id'],
                        ':uid'  => $user['id'],
                        ':meal' => $tx['meal_type'],
                        ':amt'  => $refund,
                        ':b'    => $before,
                        ':a'    => $after,
                        ':d'    => '#' . $txId . ' numaralı yemek geçişi iade edildi.',
                    ]);
                    $rid = (int) $pdo->lastInsertId();
                    $pdo->prepare('UPDATE meal_transactions SET is_reverted = 1, reverted_by_tx_id = :rid WHERE id = :id')
                        ->execute([':rid' => $rid, ':id' => $txId]);
                    $pdo->commit();
                    set_flash('success', $stu['first_name'] . ' ' . $stu['last_name'] . ' için 1 yemek hakkı iade edildi.');
                } else {
                    $pdo->rollBack();
                }
            } else {
                $pdo->rollBack();
                set_flash('warning', 'Bu işlem geri alınamaz.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('error', 'İade sırasında hata oluştu.');
        }
    }
    redirect('transactions.php');
}

// Filtreler
$q = trim((string) ($_GET['q'] ?? ''));
$txType = trim((string) ($_GET['tx_type'] ?? ''));
$mealType = trim((string) ($_GET['meal_type'] ?? ''));
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));

$where = [];
$params = [];

if ($q !== '') {
    $like = '%' . escape_like($q) . '%';
    $where[] = "(CONCAT(s.first_name, ' ', s.last_name) LIKE :q1 ESCAPE '!' OR s.school_no LIKE :q2 ESCAPE '!' OR s.school_card_id LIKE :q3 ESCAPE '!')";
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
}
if (in_array($txType, ['consume', 'load', 'refund', 'adjust'], true)) {
    $where[] = 't.tx_type = :tt';
    $params[':tt'] = $txType;
}
if (array_key_exists($mealType, meal_labels())) {
    $where[] = 't.meal_type = :mt';
    $params[':mt'] = $mealType;
}
if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $where[] = 'DATE(t.created_at) >= :df';
    $params[':df'] = $dateFrom;
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $where[] = 'DATE(t.created_at) <= :dt';
    $params[':dt'] = $dateTo;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$perPage = 25;
$page = max(1, (int) ($_GET['page'] ?? 1));
$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM meal_transactions t INNER JOIN students s ON s.id = t.student_id {$whereSql}");
$cntStmt->execute($params);
$totalRows = (int) $cntStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare("
    SELECT t.*, s.first_name, s.last_name, s.school_no, s.school_card_id, s.class_name, u.full_name AS staff_name
    FROM meal_transactions t
    INNER JOIN students s ON s.id = t.student_id
    LEFT JOIN users u ON u.id = t.user_id
    {$whereSql}
    ORDER BY t.id DESC
    LIMIT {$perPage} OFFSET {$offset}
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

render_header('Yemek & Hak Hareketleri', 'transactions');
?>

<div class="card mb-2">
  <div class="card-body">
    <form method="get" action="transactions.php" class="filter-bar">
      <div class="search-input-wrap">
        <?= icon('search', 'ico-sm') ?>
        <input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Öğrenci adı, okul no veya kart ID...">
      </div>
      <select name="tx_type" class="form-control" style="width:auto;">
        <option value="">Tüm İşlemler</option>
        <option value="consume" <?= $txType === 'consume' ? 'selected' : '' ?>>Yemek Düşümü</option>
        <option value="load" <?= $txType === 'load' ? 'selected' : '' ?>>Hak Yükleme</option>
        <option value="refund" <?= $txType === 'refund' ? 'selected' : '' ?>>İade</option>
        <option value="adjust" <?= $txType === 'adjust' ? 'selected' : '' ?>>Düzeltme</option>
      </select>
      <select name="meal_type" class="form-control" style="width:auto;">
        <option value="">Tüm Öğünler</option>
        <?php foreach (meal_labels() as $k => $lbl): ?>
          <option value="<?= e($k) ?>" <?= $mealType === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="date" name="date_from" class="form-control" style="width:auto;" value="<?= e($dateFrom) ?>" title="Başlangıç tarihi">
      <input type="date" name="date_to" class="form-control" style="width:auto;" value="<?= e($dateTo) ?>" title="Bitiş tarihi">
      <button type="submit" class="btn btn-dark">Filtrele</button>
      <a href="transactions.php" class="btn btn-outline">Temizle</a>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h2 class="card-title"><?= icon('history', 'ico-sm') ?> Hareket Kayıtları (<?= number_format($totalRows) ?>)</h2>
    <?php if (is_admin()): ?>
      <a href="import_export.php?export=transactions&date_from=<?= urlencode($dateFrom) ?>&date_to=<?= urlencode($dateTo) ?>" class="btn btn-outline btn-sm">
        <?= icon('download', 'ico-sm') ?> CSV Rapor İndir
      </a>
    <?php endif; ?>
  </div>

  <?php if (empty($rows)): ?>
    <div class="empty-state">Kriterlere uygun hareket kaydı bulunamadı.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>#</th>
            <th>Öğrenci</th>
            <th>İşlem</th>
            <th>Öğün / Yöntem</th>
            <th>Değişim</th>
            <th>Önce &rarr; Sonra</th>
            <th>Tarih / Görevli</th>
            <th style="text-align:right;">Geri Al</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $tx): ?>
            <?php $meta = tx_type_meta($tx['tx_type']); ?>
            <tr>
              <td class="cell-sub mono">#<?= (int) $tx['id'] ?></td>
              <td>
                <span class="cell-primary"><?= e($tx['first_name'] . ' ' . $tx['last_name']) ?></span>
                <span class="cell-sub">No: <?= e($tx['school_no']) ?> &middot; <?= e($tx['class_name'] ?: '-') ?></span>
              </td>
              <td>
                <span class="badge <?= e($meta['class']) ?>"><?= e($meta['label']) ?></span>
                <?php if ((int) $tx['is_reverted'] === 1): ?>
                  <span class="badge badge-neutral">İade Edildi</span>
                <?php endif; ?>
                <?php if ($tx['description']): ?>
                  <span class="cell-sub"><?= e($tx['description']) ?></span>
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
              <td class="mono" style="white-space:nowrap;">
                <?= (int) $tx['balance_before'] ?> &rarr; <strong><?= (int) $tx['balance_after'] ?></strong>
              </td>
              <td style="white-space:nowrap;">
                <span class="cell-primary" style="font-weight:600;"><?= e(format_dt($tx['created_at'])) ?></span>
                <span class="cell-sub"><?= e($tx['staff_name'] ?: 'Sistem') ?></span>
              </td>
              <td style="text-align:right;">
                <?php if ($tx['tx_type'] === 'consume' && (int) $tx['is_reverted'] === 0): ?>
                  <form method="post" action="transactions.php" style="display:inline;" onsubmit="return confirm('1 yemek hakkı öğrenciye iade edilsin mi?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="revert">
                    <input type="hidden" name="tx_id" value="<?= (int) $tx['id'] ?>">
                    <button type="submit" class="btn btn-outline btn-sm" title="İade et">
                      <?= icon('undo', 'ico-xs') ?> İade
                    </button>
                  </form>
                <?php else: ?>
                  <span class="cell-sub">-</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPages > 1): ?>
      <div class="pagination">
        <span>Sayfa <?= $page ?> / <?= $totalPages ?></span>
        <div class="page-links">
          <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
            <?php $qs = $_GET; $qs['page'] = $p; ?>
            <a class="page-link <?= $p === $page ? 'active' : '' ?>" href="transactions.php?<?= e(http_build_query($qs)) ?>"><?= $p ?></a>
          <?php endfor; ?>
        </div>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php render_footer('transactions'); ?>
