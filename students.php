<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_login();
$isAdmin = is_admin();
$pdo = get_db();

// POST İşlemleri (Tekli hak ekleme/düşme, silme, durum değiştirme)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Güvenlik doğrulaması başarısız.');
        redirect('students.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'adjust_credit' && $isAdmin) {
        $sid = (int) ($_POST['student_id'] ?? 0);
        $delta = (int) ($_POST['delta'] ?? 0);
        $note = trim((string) ($_POST['description'] ?? ''));

        if ($sid > 0 && $delta !== 0) {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('SELECT * FROM students WHERE id = :id FOR UPDATE');
                $stmt->execute([':id' => $sid]);
                $stu = $stmt->fetch();
                if ($stu) {
                    $before = (int) $stu['meal_credits'];
                    $after = max(0, $before + $delta);
                    $actualDelta = $after - $before;

                    $pdo->prepare('UPDATE students SET meal_credits = :c WHERE id = :id')
                        ->execute([':c' => $after, ':id' => $sid]);

                    $txType = $actualDelta > 0 ? 'load' : 'adjust';
                    $desc = $note !== '' ? $note : ($actualDelta > 0 ? 'Manuel hak yükleme' : 'Manuel hak düşme');
                    $pdo->prepare(
                        'INSERT INTO meal_transactions
                         (student_id, user_id, tx_type, meal_type, method, amount, balance_before, balance_after, description)
                         VALUES (:sid, :uid, :type, "diger", "manual", :amt, :b, :a, :d)'
                    )->execute([
                        ':sid'  => $sid,
                        ':uid'  => $user['id'],
                        ':type' => $txType,
                        ':amt'  => $actualDelta,
                        ':b'    => $before,
                        ':a'    => $after,
                        ':d'    => $desc,
                    ]);
                    $pdo->commit();
                    set_flash('success', $stu['first_name'] . ' ' . $stu['last_name'] . ' için yeni yemek hakkı: ' . $after);
                } else {
                    $pdo->rollBack();
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                set_flash('error', 'Hak güncellenirken bir hata oluştu.');
            }
        }
        $returnUrl = safe_local_url((string) ($_POST['return_url'] ?? 'students.php'), 'students.php');
        redirect($returnUrl);
    }

    if ($action === 'delete' && $isAdmin) {
        $sid = (int) ($_POST['student_id'] ?? 0);
        if ($sid > 0) {
            $stmt = $pdo->prepare('SELECT photo_path, first_name, last_name FROM students WHERE id = :id');
            $stmt->execute([':id' => $sid]);
            $stu = $stmt->fetch();
            if ($stu) {
                delete_photo_file($stu['photo_path']);
                $pdo->prepare('DELETE FROM students WHERE id = :id')->execute([':id' => $sid]);
                set_flash('success', $stu['first_name'] . ' ' . $stu['last_name'] . ' kaydı silindi.');
            }
        }
        redirect('students.php');
    }
}

// Filtreler
$q = trim((string) ($_GET['q'] ?? ''));
$classFilter = trim((string) ($_GET['class'] ?? ''));
$creditFilter = trim((string) ($_GET['credit_filter'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$lowThreshold = (int) get_setting('low_credit_threshold', '3');

$where = [];
$params = [];

if ($q !== '') {
    $like = '%' . escape_like($q) . '%';
    $where[] = "(CONCAT(first_name, ' ', last_name) LIKE :q1 ESCAPE '!' OR school_no LIKE :q2 ESCAPE '!' OR school_card_id LIKE :q3 ESCAPE '!' OR qr_token LIKE :q4 ESCAPE '!')";
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
    $params[':q4'] = $like;
}

if ($classFilter !== '') {
    $where[] = 'class_name = :cls';
    $params[':cls'] = $classFilter;
}

if ($statusFilter === 'active' || $statusFilter === 'passive') {
    $where[] = 'status = :st';
    $params[':st'] = $statusFilter;
}

if ($creditFilter === 'empty') {
    $where[] = 'meal_credits <= 0';
} elseif ($creditFilter === 'low') {
    $where[] = 'meal_credits <= :lowt';
    $params[':lowt'] = $lowThreshold;
} elseif ($creditFilter === 'ok') {
    $where[] = 'meal_credits > :okt';
    $params[':okt'] = $lowThreshold;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$perPage = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM students {$whereSql}");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$listStmt = $pdo->prepare("SELECT * FROM students {$whereSql} ORDER BY first_name ASC, last_name ASC LIMIT {$perPage} OFFSET {$offset}");
$listStmt->execute($params);
$students = $listStmt->fetchAll();

$classes = $pdo->query("SELECT DISTINCT class_name FROM students WHERE class_name <> '' ORDER BY class_name ASC")->fetchAll(PDO::FETCH_COLUMN);

render_header('Öğrenci Yönetimi', 'students');
?>

<div class="card mb-2">
  <div class="card-body">
    <form method="get" action="students.php" class="filter-bar">
      <div class="search-input-wrap">
        <?= icon('search', 'ico-sm') ?>
        <input type="text" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Ad soyad, okul no, kimlik ID veya QR ara...">
      </div>
      <select name="class" class="form-control" style="width:auto;min-width:130px;">
        <option value="">Tüm Sınıflar</option>
        <?php foreach ($classes as $cls): ?>
          <option value="<?= e($cls) ?>" <?= $classFilter === $cls ? 'selected' : '' ?>><?= e($cls) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="credit_filter" class="form-control" style="width:auto;min-width:140px;">
        <option value="">Tüm Haklar</option>
        <option value="empty" <?= $creditFilter === 'empty' ? 'selected' : '' ?>>Hakkı Biten (0)</option>
        <option value="low" <?= $creditFilter === 'low' ? 'selected' : '' ?>>Azalan (&le;<?= $lowThreshold ?>)</option>
        <option value="ok" <?= $creditFilter === 'ok' ? 'selected' : '' ?>>Yeterli (&gt;<?= $lowThreshold ?>)</option>
      </select>
      <select name="status" class="form-control" style="width:auto;min-width:120px;">
        <option value="">Tüm Durumlar</option>
        <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Aktif</option>
        <option value="passive" <?= $statusFilter === 'passive' ? 'selected' : '' ?>>Pasif</option>
      </select>
      <button type="submit" class="btn btn-dark">Filtrele</button>
      <?php if ($q !== '' || $classFilter !== '' || $creditFilter !== '' || $statusFilter !== ''): ?>
        <a href="students.php" class="btn btn-outline">Temizle</a>
      <?php endif; ?>
      <?php if ($isAdmin): ?>
        <a href="student_form.php" class="btn btn-primary ml-auto"><?= icon('user-plus', 'ico-sm') ?> Yeni Öğrenci</a>
      <?php endif; ?>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h2 class="card-title"><?= icon('students', 'ico-sm') ?> Öğrenci Listesi (<?= number_format($totalRows) ?> kayıt)</h2>
    <div class="btn-group">
      <?php if ($classFilter !== ''): ?>
        <a href="student_card.php?class=<?= urlencode($classFilter) ?>" target="_blank" class="btn btn-outline btn-sm">
          <?= icon('printer', 'ico-sm') ?> <?= e($classFilter) ?> Kartları
        </a>
      <?php else: ?>
        <a href="student_card.php?all=1" target="_blank" class="btn btn-outline btn-sm">
          <?= icon('printer', 'ico-sm') ?> Tüm QR Kartlar
        </a>
      <?php endif; ?>
      <?php if ($isAdmin): ?>
        <a href="import_export.php?export=students" class="btn btn-outline btn-sm">
          <?= icon('download', 'ico-sm') ?> CSV İndir
        </a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (empty($students)): ?>
    <div class="empty-state">
      Arama kriterlerinize uygun öğrenci kaydı bulunamadı.
      <?php if ($isAdmin): ?>
        <div class="mt-2"><a href="student_form.php" class="btn btn-primary btn-sm">İlk Öğrenciyi Ekle</a></div>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Öğrenci</th>
            <th>Okul No / Kimlik ID</th>
            <th>T.C. Kimlik</th>
            <th>Sınıf</th>
            <th>QR Kod</th>
            <th>Kalan Hak</th>
            <th style="text-align:right;">İşlemler</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($students as $s): ?>
            <tr>
              <td>
                <div class="student-cell">
                  <div class="avatar">
                    <?php if ($s['photo_path']): ?>
                      <img src="<?= e($s['photo_path']) ?>" alt="">
                    <?php else: ?>
                      <?= e(student_initials($s['first_name'], $s['last_name'])) ?>
                    <?php endif; ?>
                  </div>
                  <div>
                    <span class="cell-primary"><?= e($s['first_name'] . ' ' . $s['last_name']) ?></span>
                    <span class="cell-sub">
                      <?php if ($s['status'] === 'active'): ?>
                        <span class="badge badge-success" style="font-size:0.68rem;padding:0.1rem 0.45rem;">Aktif</span>
                      <?php else: ?>
                        <span class="badge badge-neutral" style="font-size:0.68rem;padding:0.1rem 0.45rem;">Pasif</span>
                      <?php endif; ?>
                    </span>
                  </div>
                </div>
              </td>
              <td>
                <span class="cell-primary"><?= e($s['school_no']) ?></span>
                <span class="cell-sub mono"><?= e($s['school_card_id']) ?></span>
              </td>
              <td class="mono"><?= e(mask_tc($s['tc_no'])) ?></td>
              <td><strong><?= e($s['class_name'] ?: '-') ?></strong></td>
              <td>
                <a href="student_card.php?id=<?= (int) $s['id'] ?>" target="_blank" title="QR kimlik kartını aç" style="display:inline-flex;align-items:center;gap:0.45rem;">
                  <img src="api/qr_svg.php?data=<?= urlencode($s['qr_token']) ?>&size=44&margin=1" alt="QR" width="44" height="44" style="border:1px solid var(--border);border-radius:6px;background:#fff;">
                  <span class="mono cell-sub" style="font-size:0.72rem;"><?= e($s['qr_token']) ?></span>
                </a>
              </td>
              <td>
                <span class="credit-pill <?= credit_badge_class((int) $s['meal_credits']) ?>">
                  <?= (int) $s['meal_credits'] ?> hak
                </span>
              </td>
              <td style="text-align:right;white-space:nowrap;">
                <div class="btn-group">
                  <a href="student_card.php?id=<?= (int) $s['id'] ?>" target="_blank" class="btn btn-outline btn-sm" title="QR Kimlik Kartı">
                    <?= icon('id-card', 'ico-xs') ?>
                  </a>
                  <?php if ($isAdmin): ?>
                    <button
                      type="button"
                      class="btn btn-info-soft btn-sm js-credit-modal"
                      data-id="<?= (int) $s['id'] ?>"
                      data-name="<?= e($s['first_name'] . ' ' . $s['last_name']) ?>"
                      data-credits="<?= (int) $s['meal_credits'] ?>"
                      title="Yemek hakkı ekle / düzenle"
                    >
                      <?= icon('plus', 'ico-xs') ?> Hak
                    </button>
                    <a href="student_form.php?id=<?= (int) $s['id'] ?>" class="btn btn-outline btn-sm" title="Düzenle">
                      <?= icon('edit', 'ico-xs') ?>
                    </a>
                    <form method="post" action="students.php" style="display:inline;" onsubmit="return confirm('Bu öğrenciyi ve tüm yemek hareketlerini silmek istediğinize emin misiniz?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="student_id" value="<?= (int) $s['id'] ?>">
                      <button type="submit" class="btn btn-danger-soft btn-sm" title="Sil">
                        <?= icon('trash', 'ico-xs') ?>
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPages > 1): ?>
      <div class="pagination">
        <span>Sayfa <?= $page ?> / <?= $totalPages ?> (Toplam <?= $totalRows ?> öğrenci)</span>
        <div class="page-links">
          <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
            <?php
            $qs = $_GET;
            $qs['page'] = $p;
            ?>
            <a class="page-link <?= $p === $page ? 'active' : '' ?>" href="students.php?<?= e(http_build_query($qs)) ?>"><?= $p ?></a>
          <?php endfor; ?>
        </div>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php if ($isAdmin): ?>
<!-- Tekli Yemek Hakkı Düzenleme Modalı -->
<div class="modal-overlay" id="creditModal">
  <div class="modal">
    <div class="card-header">
      <h3 class="card-title"><?= icon('credit', 'ico-sm') ?> Yemek Hakkı Güncelle</h3>
      <button type="button" class="icon-btn" onclick="closeModal('creditModal')"><?= icon('x') ?></button>
    </div>
    <form method="post" action="students.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="adjust_credit">
      <input type="hidden" name="student_id" id="cmStudentId" value="">
      <input type="hidden" name="return_url" value="<?= e('students.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '')) ?>">
      <div class="card-body">
        <div class="mb-2">
          <strong id="cmStudentName" style="font-size:1.05rem;"></strong>
          <div class="cell-sub">Mevcut hak: <strong id="cmCurrentCredits">0</strong></div>
        </div>
        <div class="form-group mb-2">
          <label class="form-label" for="cmDelta">Eklenecek / Çıkarılacak Miktar</label>
          <input type="number" id="cmDelta" name="delta" class="form-control" value="22" required>
          <div class="btn-group mt-1">
            <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('cmDelta').value=1">+1</button>
            <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('cmDelta').value=5">+5</button>
            <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('cmDelta').value=10">+10</button>
            <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('cmDelta').value=22">+22</button>
            <button type="button" class="btn btn-danger-soft btn-sm" onclick="document.getElementById('cmDelta').value=-1">-1</button>
          </div>
        </div>
        <div class="form-group mb-2">
          <label class="form-label" for="cmDesc">Açıklama (İsteğe bağlı)</label>
          <input type="text" id="cmDesc" name="description" class="form-control" placeholder="örn: Ocak ayı yemek hakkı yüklemesi">
        </div>
        <div style="display:flex;gap:0.5rem;justify-content:flex-end;">
          <button type="button" class="btn btn-outline" onclick="closeModal('creditModal')">Vazgeç</button>
          <button type="submit" class="btn btn-primary">Kaydet</button>
        </div>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php
$extraScripts = <<<'HTML'
<script>
document.querySelectorAll('.js-credit-modal').forEach(btn => {
  btn.addEventListener('click', () => {
    document.getElementById('cmStudentId').value = btn.dataset.id;
    document.getElementById('cmStudentName').textContent = btn.dataset.name;
    document.getElementById('cmCurrentCredits').textContent = btn.dataset.credits + ' hak';
    document.getElementById('cmDelta').value = 22;
    openModal('creditModal');
  });
});
</script>
HTML;
render_footer('students', $extraScripts);
