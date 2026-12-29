<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_admin();
$pdo = get_db();

$id = (int) ($_GET['id'] ?? 0);
$editing = $id > 0;
$errors = [];

$student = [
    'school_card_id' => 'OKL-' . date('Y') . '-' . str_pad((string) random_int(100, 9999), 4, '0', STR_PAD_LEFT),
    'school_no'      => '',
    'tc_no'          => '',
    'qr_token'       => generate_qr_token(),
    'first_name'     => '',
    'last_name'      => '',
    'class_name'     => '',
    'guardian_name'  => '',
    'phone'          => '',
    'photo_path'     => '',
    'meal_credits'   => 22,
    'monthly_quota'  => 22,
    'status'         => 'active',
    'notes'          => '',
];

if ($editing) {
    $stmt = $pdo->prepare('SELECT * FROM students WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $found = $stmt->fetch();
    if (!$found) {
        set_flash('error', 'Öğrenci bulunamadı.');
        redirect('students.php');
    }
    $student = $found;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Güvenlik doğrulaması başarısız.';
    } else {
        $oldCredits = (int) $student['meal_credits'];

        $student['school_card_id'] = trim((string) ($_POST['school_card_id'] ?? ''));
        $student['school_no']      = trim((string) ($_POST['school_no'] ?? ''));
        $student['tc_no']          = preg_replace('/\D/', '', (string) ($_POST['tc_no'] ?? ''));
        $tcValue                   = $student['tc_no'] !== '' ? $student['tc_no'] : null;
        $student['first_name']     = trim((string) ($_POST['first_name'] ?? ''));
        $student['last_name']      = trim((string) ($_POST['last_name'] ?? ''));
        $student['class_name']     = trim((string) ($_POST['class_name'] ?? ''));
        $student['guardian_name']  = trim((string) ($_POST['guardian_name'] ?? ''));
        $student['phone']          = trim((string) ($_POST['phone'] ?? ''));
        $student['meal_credits']   = max(0, (int) ($_POST['meal_credits'] ?? 0));
        $student['monthly_quota']  = max(0, (int) ($_POST['monthly_quota'] ?? 22));
        $student['status']         = ($_POST['status'] ?? 'active') === 'passive' ? 'passive' : 'active';
        $student['notes']          = trim((string) ($_POST['notes'] ?? ''));

        if (!empty($_POST['regenerate_qr'])) {
            $student['qr_token'] = generate_qr_token();
        } else {
            $postedQr = trim((string) ($_POST['qr_token'] ?? ''));
            if ($postedQr !== '') {
                $student['qr_token'] = $postedQr;
            }
        }

        if ($student['school_card_id'] === '') $errors[] = 'Okul kimlik kart ID alanı zorunludur.';
        if ($student['school_no'] === '')      $errors[] = 'Okul numarası zorunludur.';
        if ($student['first_name'] === '')     $errors[] = 'Öğrenci adı zorunludur.';
        if ($student['last_name'] === '')      $errors[] = 'Öğrenci soyadı zorunludur.';

        // Fotoğraf yükleme
        $photoError = null;
        $newPhoto = handle_photo_upload($_FILES['photo'] ?? [], $photoError);
        if ($photoError) {
            $errors[] = $photoError;
        }

        if (empty($errors)) {
            // Benzersizlik kontrolü
            if ($tcValue !== null) {
                $dupStmt = $pdo->prepare(
                    'SELECT school_card_id, school_no, tc_no, qr_token FROM students
                     WHERE (school_card_id = :cid OR school_no = :sno OR tc_no = :tc OR qr_token = :qr)
                       AND id <> :id LIMIT 1'
                );
                $dupStmt->execute([
                    ':cid' => $student['school_card_id'],
                    ':sno' => $student['school_no'],
                    ':tc'  => $tcValue,
                    ':qr'  => $student['qr_token'],
                    ':id'  => $id,
                ]);
            } else {
                $dupStmt = $pdo->prepare(
                    'SELECT school_card_id, school_no, tc_no, qr_token FROM students
                     WHERE (school_card_id = :cid OR school_no = :sno OR qr_token = :qr)
                       AND id <> :id LIMIT 1'
                );
                $dupStmt->execute([
                    ':cid' => $student['school_card_id'],
                    ':sno' => $student['school_no'],
                    ':qr'  => $student['qr_token'],
                    ':id'  => $id,
                ]);
            }
            $dup = $dupStmt->fetch();
            if ($dup) {
                if ($dup['school_card_id'] === $student['school_card_id']) $errors[] = 'Bu okul kimlik kart ID başka bir öğrenciye kayıtlı.';
                if ($dup['school_no'] === $student['school_no'])           $errors[] = 'Bu okul numarası başka bir öğrenciye kayıtlı.';
                if ($tcValue !== null && $dup['tc_no'] === $tcValue)       $errors[] = 'Bu T.C. Kimlik Numarası başka bir öğrenciye kayıtlı.';
                if ($dup['qr_token'] === $student['qr_token'])             $errors[] = 'Bu QR kod başka bir öğrenciye kayıtlı.';
            }
        }

        if (empty($errors)) {
            if (!empty($_POST['remove_photo']) && !$newPhoto) {
                delete_photo_file($student['photo_path']);
                $student['photo_path'] = '';
            } elseif ($newPhoto) {
                delete_photo_file($student['photo_path']);
                $student['photo_path'] = $newPhoto;
            }

            try {
                $pdo->beginTransaction();

                if ($editing) {
                    $upd = $pdo->prepare(
                        'UPDATE students SET
                           school_card_id = :cid, school_no = :sno, tc_no = :tc, qr_token = :qr,
                           first_name = :fn, last_name = :ln, class_name = :cls,
                           guardian_name = :gn, phone = :ph, photo_path = :photo,
                           meal_credits = :mc, monthly_quota = :mq, status = :st, notes = :notes
                         WHERE id = :id'
                    );
                    $upd->execute([
                        ':cid'   => $student['school_card_id'],
                        ':sno'   => $student['school_no'],
                        ':tc'    => $tcValue,
                        ':qr'    => $student['qr_token'],
                        ':fn'    => $student['first_name'],
                        ':ln'    => $student['last_name'],
                        ':cls'   => $student['class_name'],
                        ':gn'    => $student['guardian_name'],
                        ':ph'    => $student['phone'],
                        ':photo' => $student['photo_path'] ?: null,
                        ':mc'    => $student['meal_credits'],
                        ':mq'    => $student['monthly_quota'],
                        ':st'    => $student['status'],
                        ':notes' => $student['notes'] ?: null,
                        ':id'    => $id,
                    ]);

                    $diff = $student['meal_credits'] - $oldCredits;
                    if ($diff !== 0) {
                        $pdo->prepare(
                            'INSERT INTO meal_transactions
                             (student_id, user_id, tx_type, meal_type, method, amount, balance_before, balance_after, description)
                             VALUES (:sid, :uid, :type, "diger", "manual", :amt, :b, :a, "Öğrenci kartı düzenleme")'
                        )->execute([
                            ':sid'  => $id,
                            ':uid'  => $user['id'],
                            ':type' => $diff > 0 ? 'load' : 'adjust',
                            ':amt'  => $diff,
                            ':b'    => $oldCredits,
                            ':a'    => $student['meal_credits'],
                        ]);
                    }
                    $pdo->commit();
                    set_flash('success', 'Öğrenci bilgileri güncellendi.');
                    redirect('student_form.php?id=' . $id);
                } else {
                    $ins = $pdo->prepare(
                        'INSERT INTO students
                         (school_card_id, school_no, tc_no, qr_token, first_name, last_name, class_name,
                          guardian_name, phone, photo_path, meal_credits, monthly_quota, status, notes)
                         VALUES (:cid, :sno, :tc, :qr, :fn, :ln, :cls, :gn, :ph, :photo, :mc, :mq, :st, :notes)'
                    );
                    $ins->execute([
                        ':cid'   => $student['school_card_id'],
                        ':sno'   => $student['school_no'],
                        ':tc'    => $tcValue,
                        ':qr'    => $student['qr_token'],
                        ':fn'    => $student['first_name'],
                        ':ln'    => $student['last_name'],
                        ':cls'   => $student['class_name'],
                        ':gn'    => $student['guardian_name'],
                        ':ph'    => $student['phone'],
                        ':photo' => $student['photo_path'] ?: null,
                        ':mc'    => $student['meal_credits'],
                        ':mq'    => $student['monthly_quota'],
                        ':st'    => $student['status'],
                        ':notes' => $student['notes'] ?: null,
                    ]);
                    $newId = (int) $pdo->lastInsertId();

                    if ($student['meal_credits'] > 0) {
                        $pdo->prepare(
                            'INSERT INTO meal_transactions
                             (student_id, user_id, tx_type, meal_type, method, amount, balance_before, balance_after, description)
                             VALUES (:sid, :uid, "load", "diger", "manual", :amt, 0, :a, "İlk kayıt yemek hakkı")'
                        )->execute([
                            ':sid' => $newId,
                            ':uid' => $user['id'],
                            ':amt' => $student['meal_credits'],
                            ':a'   => $student['meal_credits'],
                        ]);
                    }
                    $pdo->commit();
                    set_flash('success', 'Yeni öğrenci kaydı ve QR kodu başarıyla oluşturuldu.');
                    redirect('student_form.php?id=' . $newId);
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $errors[] = 'Kayıt sırasında veritabanı hatası oluştu.';
            }
        }
    }
}

render_header($editing ? 'Öğrenci Düzenle' : 'Yeni Öğrenci Ekle', 'students');
?>

<?php foreach ($errors as $err): ?>
  <div class="alert alert-error"><?= icon('alert') ?><span><?= e($err) ?></span></div>
<?php endforeach; ?>

<div class="grid-asym">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= icon($editing ? 'edit' : 'user-plus', 'ico-sm') ?> <?= $editing ? 'Öğrenci Bilgileri' : 'Yeni Öğrenci Kaydı' ?></h2>
      <a href="students.php" class="btn btn-outline btn-sm">&larr; Listeye Dön</a>
    </div>
    <div class="card-body">
      <form method="post" action="student_form.php<?= $editing ? '?id=' . $id : '' ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label" for="first_name">Adı <span class="req">*</span></label>
            <input class="form-control" type="text" id="first_name" name="first_name" value="<?= e($student['first_name']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="last_name">Soyadı <span class="req">*</span></label>
            <input class="form-control" type="text" id="last_name" name="last_name" value="<?= e($student['last_name']) ?>" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="school_no">Okul Numarası <span class="req">*</span></label>
            <input class="form-control" type="text" id="school_no" name="school_no" value="<?= e($student['school_no']) ?>" required placeholder="örn: 1042">
          </div>
          <div class="form-group">
            <label class="form-label" for="school_card_id">Okul Kimlik / Kart ID <span class="req">*</span></label>
            <input class="form-control mono" type="text" id="school_card_id" name="school_card_id" value="<?= e($student['school_card_id']) ?>" required placeholder="örn: OKL-2026-001">
          </div>

          <div class="form-group">
            <label class="form-label" for="tc_no">T.C. Kimlik Numarası (İsteğe bağlı)</label>
            <input class="form-control mono" type="text" id="tc_no" name="tc_no" maxlength="11" inputmode="numeric" value="<?= e($student['tc_no']) ?>" placeholder="İsteğe bağlı / doğrulama yok">
          </div>
          <div class="form-group">
            <label class="form-label" for="class_name">Sınıf / Şube</label>
            <input class="form-control" type="text" id="class_name" name="class_name" value="<?= e($student['class_name']) ?>" placeholder="örn: 10-B">
          </div>

          <div class="form-group">
            <label class="form-label" for="meal_credits">Mevcut Yemek Hakkı</label>
            <input class="form-control" type="number" id="meal_credits" name="meal_credits" min="0" value="<?= (int) $student['meal_credits'] ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="monthly_quota">Aylık Standart Kota</label>
            <input class="form-control" type="number" id="monthly_quota" name="monthly_quota" min="0" value="<?= (int) $student['monthly_quota'] ?>">
          </div>

          <div class="form-group">
            <label class="form-label" for="guardian_name">Veli Adı Soyadı</label>
            <input class="form-control" type="text" id="guardian_name" name="guardian_name" value="<?= e($student['guardian_name']) ?>">
          </div>
          <div class="form-group">
            <label class="form-label" for="phone">İletişim Telefonu</label>
            <input class="form-control" type="text" id="phone" name="phone" value="<?= e($student['phone']) ?>" placeholder="05xx xxx xx xx">
          </div>

          <div class="form-group">
            <label class="form-label" for="qr_token">Benzersiz QR Kodu</label>
            <input class="form-control mono" type="text" id="qr_token" name="qr_token" value="<?= e($student['qr_token']) ?>">
            <label class="check-row mt-1" style="font-size:0.82rem;">
              <input type="checkbox" name="regenerate_qr" value="1">
              <span>Kaydederken yeni QR token üret</span>
            </label>
          </div>
          <div class="form-group">
            <label class="form-label" for="status">Durum</label>
            <select class="form-control" id="status" name="status">
              <option value="active" <?= $student['status'] === 'active' ? 'selected' : '' ?>>Aktif (Yemekhaneden geçebilir)</option>
              <option value="passive" <?= $student['status'] === 'passive' ? 'selected' : '' ?>>Pasif (Geçiş kapalı)</option>
            </select>
          </div>

          <div class="form-group col-full">
            <label class="form-label" for="photo">Öğrenci Fotoğrafı (JPG / PNG / WEBP, maks. 2 MB)</label>
            <input class="form-control" type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
            <?php if (!empty($student['photo_path'])): ?>
              <label class="check-row mt-1" style="font-size:0.82rem;">
                <input type="checkbox" name="remove_photo" value="1">
                <span>Mevcut fotoğrafı kaldır</span>
              </label>
            <?php endif; ?>
          </div>

          <div class="form-group col-full">
            <label class="form-label" for="notes">Notlar</label>
            <textarea class="form-control" id="notes" name="notes" rows="2" placeholder="Alerji, diyet veya özel bilgilendirme..."><?= e($student['notes']) ?></textarea>
          </div>
        </div>

        <div class="mt-3" style="display:flex;gap:0.65rem;flex-wrap:wrap;">
          <button type="submit" class="btn btn-primary btn-lg">
            <?= icon('check', 'ico-sm') ?> <?= $editing ? 'Değişiklikleri Kaydet' : 'Öğrenciyi Kaydet' ?>
          </button>
          <?php if ($editing): ?>
            <a href="student_card.php?id=<?= (int) $id ?>" target="_blank" class="btn btn-dark btn-lg">
              <?= icon('printer', 'ico-sm') ?> QR Kimlik Kartını Yazdır
            </a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>

  <!-- Sağ: Canlı Okul Kimlik Kartı Önizleme -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= icon('id-card', 'ico-sm') ?> Okul Kimlik Kartı Önizleme</h2>
    </div>
    <div class="card-body" style="display:flex;flex-direction:column;align-items:center;gap:1rem;">
      <div class="id-card">
        <div class="id-card-header">
          <div class="id-card-school">
            <strong><?= e(get_setting('school_name')) ?></strong>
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
                  <?= e(student_initials($student['first_name'] ?: 'A', $student['last_name'] ?: 'Ö')) ?>
                <?php endif; ?>
              </div>
              <div>
                <div class="id-card-name"><?= e(trim(($student['first_name'] ?: 'Ad') . ' ' . ($student['last_name'] ?: 'Soyad'))) ?></div>
                <div class="id-card-class">Sınıf: <?= e($student['class_name'] ?: '-') ?></div>
              </div>
            </div>
            <div class="id-info-list">
              <span>Okul No</span><strong><?= e($student['school_no'] ?: '-') ?></strong>
              <span>Kart ID</span><strong class="mono"><?= e($student['school_card_id'] ?: '-') ?></strong>
              <span>T.C.</span><strong class="mono"><?= e($student['tc_no'] ? mask_tc($student['tc_no']) : '-') ?></strong>
              <span>Kalan Hak</span><strong><?= (int) $student['meal_credits'] ?> öğün</strong>
            </div>
          </div>
          <div class="id-card-qr">
            <img src="api/qr_svg.php?data=<?= urlencode($student['qr_token']) ?>&size=180&margin=2" alt="QR Kod">
            <small><?= e($student['qr_token']) ?></small>
          </div>
        </div>
        <div class="id-card-footer">
          <?= e(get_setting('card_footer_text')) ?>
        </div>
      </div>

      <?php if ($editing): ?>
        <div class="btn-group" style="width:100%;justify-content:center;">
          <a href="student_card.php?id=<?= (int) $id ?>" target="_blank" class="btn btn-primary btn-sm">
            <?= icon('printer', 'ico-sm') ?> Yazdır / PDF
          </a>
          <a href="api/qr_svg.php?data=<?= urlencode($student['qr_token']) ?>&size=400" download="<?= e($student['school_no'] ?: 'qr') ?>-qr.svg" class="btn btn-outline btn-sm">
            <?= icon('download', 'ico-sm') ?> QR İndir (SVG)
          </a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php render_footer('students'); ?>
