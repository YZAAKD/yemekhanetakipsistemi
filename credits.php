<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_admin();
$pdo = get_db();

$classes = $pdo->query("SELECT DISTINCT class_name FROM students WHERE class_name <> '' ORDER BY class_name ASC")->fetchAll(PDO::FETCH_COLUMN);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Güvenlik doğrulaması başarısız.');
        redirect('credits.php');
    }

    $scope = ($_POST['scope'] ?? 'all') === 'class' ? 'class' : 'all';
    $className = trim((string) ($_POST['class_name'] ?? ''));
    $mode = (string) ($_POST['mode'] ?? 'add'); // add, set, quota
    if (!in_array($mode, ['add', 'set', 'quota'], true)) {
        $mode = 'add';
    }
    $amount = max(0, (int) ($_POST['amount'] ?? 0));
    $description = trim((string) ($_POST['description'] ?? ''));

    if ($scope === 'class' && $className === '') {
        set_flash('error', 'Lütfen hedef sınıfı seçiniz.');
        redirect('credits.php');
    }

    if ($mode === 'add' && $amount <= 0) {
        set_flash('error', 'Eklenecek yemek hakkı 0’dan büyük olmalıdır.');
        redirect('credits.php');
    }

    try {
        $pdo->beginTransaction();

        if ($scope === 'class' && $className !== '') {
            $stmt = $pdo->prepare('SELECT * FROM students WHERE status = "active" AND class_name = :c FOR UPDATE');
            $stmt->execute([':c' => $className]);
        } else {
            $stmt = $pdo->query('SELECT * FROM students WHERE status = "active" FOR UPDATE');
        }
        $targets = $stmt->fetchAll();

        $upd = $pdo->prepare('UPDATE students SET meal_credits = :mc WHERE id = :id');
        $ins = $pdo->prepare(
            'INSERT INTO meal_transactions
             (student_id, user_id, tx_type, meal_type, method, amount, balance_before, balance_after, description)
             VALUES (:sid, :uid, :type, "diger", "bulk", :amt, :b, :a, :d)'
        );

        $affected = 0;
        foreach ($targets as $stu) {
            $before = (int) $stu['meal_credits'];
            if ($mode === 'add') {
                $after = $before + $amount;
            } elseif ($mode === 'quota') {
                $after = (int) $stu['monthly_quota'];
            } else {
                $after = $amount;
            }

            $delta = $after - $before;
            if ($delta === 0) {
                continue;
            }

            $upd->execute([':mc' => $after, ':id' => $stu['id']]);
            $ins->execute([
                ':sid'  => $stu['id'],
                ':uid'  => $user['id'],
                ':type' => $delta > 0 ? 'load' : 'adjust',
                ':amt'  => $delta,
                ':b'    => $before,
                ':a'    => $after,
                ':d'    => $description !== '' ? $description : 'Toplu yemek hakkı işlemi (' . ($scope === 'class' ? $className : 'Tüm öğrenciler') . ')',
            ]);
            $affected++;
        }

        $pdo->commit();
        set_flash('success', "{$affected} öğrencinin yemek hakkı başarıyla güncellendi.");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('error', 'Toplu işlem sırasında bir hata oluştu.');
    }
    redirect('credits.php');
}

// Sınıf bazlı özet
$classSummary = $pdo->query("
    SELECT
      COALESCE(NULLIF(class_name, ''), 'Belirtilmemiş') AS cls,
      COUNT(*) AS student_count,
      SUM(meal_credits) AS total_credits,
      ROUND(AVG(meal_credits), 1) AS avg_credits
    FROM students
    WHERE status = 'active'
    GROUP BY cls
    ORDER BY cls ASC
")->fetchAll();

render_header('Toplu Yemek Hakkı Yükleme', 'credits');
?>

<div class="grid-asym">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= icon('credit', 'ico-sm') ?> Toplu Hak Tanımlama</h2>
    </div>
    <div class="card-body">
      <form method="post" action="credits.php" onsubmit="return confirm('Seçili öğrencilerin yemek hakları güncellenecektir. Onaylıyor musunuz?');">
        <?= csrf_field() ?>
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="scope">Hedef Grup</label>
            <select class="form-control" id="scope" name="scope" onchange="document.getElementById('classSelectWrap').style.display = this.value === 'class' ? 'flex' : 'none';">
              <option value="all">Tüm Aktif Öğrenciler</option>
              <option value="class">Belirli Bir Sınıf / Şube</option>
            </select>
          </div>
          <div class="form-group" id="classSelectWrap" style="display:none;">
            <label class="form-label" for="class_name">Sınıf Seçiniz</label>
            <select class="form-control" id="class_name" name="class_name">
              <?php foreach ($classes as $cls): ?>
                <option value="<?= e($cls) ?>"><?= e($cls) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" for="mode">İşlem Türü</label>
            <select class="form-control" id="mode" name="mode" onchange="document.getElementById('amountWrap').style.display = this.value === 'quota' ? 'none' : 'flex';">
              <option value="add">Mevcut hakkın üzerine EKLE (+)</option>
              <option value="set">Tümünü belirtilen değere EŞİTLE (=)</option>
              <option value="quota">Herkesin kendi aylık kotasına sıfırla</option>
            </select>
          </div>
          <div class="form-group" id="amountWrap">
            <label class="form-label" for="amount">Yemek Hakkı Miktarı</label>
            <input class="form-control" type="number" id="amount" name="amount" min="0" value="22">
          </div>

          <div class="form-group col-full">
            <label class="form-label" for="description">Açıklama</label>
            <input class="form-control" type="text" id="description" name="description" placeholder="örn: Ocak 2027 aylık yemek hakkı yüklemesi">
          </div>
        </div>

        <button type="submit" class="btn btn-primary btn-lg mt-2">
          <?= icon('check', 'ico-sm') ?> Toplu İşlemi Uygula
        </button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= icon('students', 'ico-sm') ?> Sınıf Bazlı Hak Özeti</h2>
    </div>
    <?php if (empty($classSummary)): ?>
      <div class="empty-state">Aktif öğrenci kaydı bulunmuyor.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>Sınıf</th>
              <th>Öğrenci</th>
              <th>Toplam Hak</th>
              <th>Ortalama</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($classSummary as $row): ?>
              <tr>
                <td><strong><?= e($row['cls']) ?></strong></td>
                <td><?= (int) $row['student_count'] ?></td>
                <td><span class="credit-pill credit-ok"><?= (int) $row['total_credits'] ?></span></td>
                <td class="cell-sub"><?= e($row['avg_credits']) ?> hak</td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php render_footer('credits'); ?>
