<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_admin();
$pdo = get_db();

// CSV Şablon İndirme
if (($_GET['export'] ?? '') === 'template') {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ogrenci_sablon.csv"');
    echo "\xEF\xBB\xBF"; // Excel UTF-8 BOM
    $out = fopen('php://output', 'w');
    fputcsv($out, ['school_card_id', 'school_no', 'tc_no', 'first_name', 'last_name', 'class_name', 'meal_credits', 'monthly_quota', 'guardian_name', 'phone'], ';');
    fputcsv($out, ['OKL-2026-101', '2001', '', 'Ali', 'Öztürk', '9-B', '22', '22', 'Veli Öztürk', '0532 000 00 00'], ';');
    fclose($out);
    exit;
}

// Öğrenci Listesi Dışa Aktarma
if (($_GET['export'] ?? '') === 'students') {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ogrenciler_' . date('Y-m-d') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Okul Kimlik ID', 'Okul No', 'TC Kimlik', 'QR Token', 'Ad', 'Soyad', 'Sinif', 'Kalan Hak', 'Aylik Kota', 'Durum', 'Veli', 'Telefon'], ';');
    $rows = $pdo->query('SELECT * FROM students ORDER BY class_name, first_name, last_name')->fetchAll();
    foreach ($rows as $r) {
        fputcsv($out, array_map('csv_safe_cell', [
            $r['school_card_id'], $r['school_no'], $r['tc_no'], $r['qr_token'],
            $r['first_name'], $r['last_name'], $r['class_name'],
            $r['meal_credits'], $r['monthly_quota'],
            $r['status'] === 'active' ? 'Aktif' : 'Pasif',
            $r['guardian_name'], $r['phone'],
        ]), ';');
    }
    fclose($out);
    exit;
}

// Hareket Raporu Dışa Aktarma
if (($_GET['export'] ?? '') === 'transactions') {
    $df = trim((string) ($_GET['date_from'] ?? ''));
    $dt = trim((string) ($_GET['date_to'] ?? ''));
    $where = [];
    $params = [];
    if ($df !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $df)) {
        $where[] = 'DATE(t.created_at) >= :df';
        $params[':df'] = $df;
    }
    if ($dt !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt)) {
        $where[] = 'DATE(t.created_at) <= :dt';
        $params[':dt'] = $dt;
    }
    $wSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="yemek_hareketleri_' . date('Y-m-d') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Tarih', 'Okul No', 'Ad Soyad', 'Sinif', 'Islem', 'Ogun', 'Yontem', 'Degisim', 'Onceki Hak', 'Sonraki Hak', 'Aciklama', 'Iade Edildi'], ';');
    $stmt = $pdo->prepare("
        SELECT t.*, s.school_no, s.first_name, s.last_name, s.class_name
        FROM meal_transactions t
        INNER JOIN students s ON s.id = t.student_id
        {$wSql}
        ORDER BY t.id DESC
    ");
    $stmt->execute($params);
    while ($r = $stmt->fetch()) {
        fputcsv($out, array_map('csv_safe_cell', [
            $r['id'], format_dt($r['created_at']), $r['school_no'],
            $r['first_name'] . ' ' . $r['last_name'], $r['class_name'],
            tx_type_meta($r['tx_type'])['label'], meal_label($r['meal_type']),
            method_label($r['method']), $r['amount'],
            $r['balance_before'], $r['balance_after'],
            $r['description'], (int) $r['is_reverted'] === 1 ? 'Evet' : 'Hayir',
        ]), ';');
    }
    fclose($out);
    exit;
}

// CSV İçe Aktarma
$importReport = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Güvenlik doğrulaması başarısız.');
        redirect('import_export.php');
    }

    if (empty($_FILES['csv_file']['tmp_name']) || ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        set_flash('error', 'Lütfen geçerli bir CSV dosyası seçiniz.');
        redirect('import_export.php');
    }

    if (($_FILES['csv_file']['size'] ?? 0) > 5 * 1024 * 1024) {
        set_flash('error', 'CSV dosyası en fazla 5 MB olabilir.');
        redirect('import_export.php');
    }

    $ext = strtolower(pathinfo((string) ($_FILES['csv_file']['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, ['csv', 'txt'], true)) {
        set_flash('error', 'Yalnızca .csv uzantılı dosyalar yüklenebilir.');
        redirect('import_export.php');
    }

    $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
    if (!$handle) {
        set_flash('error', 'CSV dosyası okunamadı.');
        redirect('import_export.php');
    }

    // Ayırıcı algıla (; veya ,) ve UTF-8 BOM temizle
    $firstLine = (string) fgets($handle);
    $firstLineNoBom = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
    $delimiter = (substr_count($firstLineNoBom, ';') >= substr_count($firstLineNoBom, ',')) ? ';' : ',';
    rewind($handle);

    $bomCheck = fread($handle, 3);
    if ($bomCheck !== "\xEF\xBB\xBF") {
        rewind($handle);
    }

    $header = fgetcsv($handle, 0, $delimiter);
    $inserted = 0;
    $skipped = 0;
    $rowErrors = [];
    $lineNo = 1;

    $insStu = $pdo->prepare(
        'INSERT INTO students
         (school_card_id, school_no, tc_no, qr_token, first_name, last_name, class_name, meal_credits, monthly_quota, guardian_name, phone, status)
         VALUES (:cid, :sno, :tc, :qr, :fn, :ln, :cls, :mc, :mq, :gn, :ph, "active")'
    );
    $insTx = $pdo->prepare(
        'INSERT INTO meal_transactions
         (student_id, user_id, tx_type, meal_type, method, amount, balance_before, balance_after, description)
         VALUES (:sid, :uid, "load", "diger", "import", :amt, 0, :a, "CSV toplu içe aktarım")'
    );

    while (($cols = fgetcsv($handle, 0, $delimiter)) !== false) {
        $lineNo++;
        if (count($cols) < 5) {
            continue;
        }
        $cardId = trim((string) ($cols[0] ?? ''));
        $schoolNo = trim((string) ($cols[1] ?? ''));
        $tcNo = preg_replace('/\D/', '', (string) ($cols[2] ?? ''));
        $firstName = trim((string) ($cols[3] ?? ''));
        $lastName = trim((string) ($cols[4] ?? ''));
        $className = trim((string) ($cols[5] ?? ''));
        $credits = max(0, (int) ($cols[6] ?? 22));
        $quota = max(0, (int) ($cols[7] ?? 22));
        $guardian = trim((string) ($cols[8] ?? ''));
        $phone = trim((string) ($cols[9] ?? ''));

        if ($cardId === '' || $schoolNo === '' || $firstName === '' || $lastName === '') {
            $skipped++;
            $rowErrors[] = "Satır {$lineNo}: Eksik zorunlu alan.";
            continue;
        }

        try {
            $insStu->execute([
                ':cid' => $cardId, ':sno' => $schoolNo, ':tc' => $tcNo !== '' ? $tcNo : null,
                ':qr'  => generate_qr_token(),
                ':fn'  => $firstName, ':ln' => $lastName, ':cls' => $className,
                ':mc'  => $credits, ':mq' => $quota,
                ':gn'  => $guardian ?: null, ':ph' => $phone ?: null,
            ]);
            $sid = (int) $pdo->lastInsertId();
            if ($credits > 0) {
                $insTx->execute([':sid' => $sid, ':uid' => $user['id'], ':amt' => $credits, ':a' => $credits]);
            }
            $inserted++;
        } catch (Throwable $e) {
            $skipped++;
            $rowErrors[] = "Satır {$lineNo} ({$firstName} {$lastName}): Zaten kayıtlı olabilir (mükerrer Kart ID / Okul No / T.C.).";
        }
    }
    fclose($handle);

    $importReport = ['inserted' => $inserted, 'skipped' => $skipped, 'errors' => array_slice($rowErrors, 0, 15)];
}

render_header('İçe / Dışa Aktarma', 'import');
?>

<?php if ($importReport): ?>
  <div class="alert alert-<?= $importReport['inserted'] > 0 ? 'success' : 'warning' ?>">
    <span><strong><?= $importReport['inserted'] ?></strong> öğrenci başarıyla eklendi. <strong><?= $importReport['skipped'] ?></strong> satır atlandı.</span>
  </div>
  <?php if (!empty($importReport['errors'])): ?>
    <div class="card mb-2">
      <div class="card-body">
        <strong>Atlanan Satırlar:</strong>
        <ul style="margin:0.5rem 0 0;padding-left:1.2rem;font-size:0.86rem;color:var(--danger-dark);">
          <?php foreach ($importReport['errors'] as $er): ?>
            <li><?= e($er) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>

<div class="grid-2">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= icon('upload', 'ico-sm') ?> CSV ile Toplu Öğrenci İçe Aktar</h2>
    </div>
    <div class="card-body">
      <p class="cell-sub mb-2" style="font-size:0.88rem;">
        Excel’de hazırladığınız öğrenci listesini <strong>CSV (UTF-8)</strong> formatında kaydedip topluca yükleyebilirsiniz. Her öğrenciye otomatik benzersiz <strong>QR kodu</strong> oluşturulur.
      </p>
      <a href="import_export.php?export=template" class="btn btn-outline btn-sm mb-2">
        <?= icon('download', 'ico-sm') ?> Örnek CSV Şablonunu İndir
      </a>

      <form method="post" action="import_export.php" enctype="multipart/form-data" class="mt-2">
        <?= csrf_field() ?>
        <div class="form-group mb-2">
          <label class="form-label" for="csv_file">CSV Dosyası Seçiniz</label>
          <input class="form-control" type="file" id="csv_file" name="csv_file" accept=".csv,text/csv" required>
          <span class="form-hint">Sütun sırası: Kart ID ; Okul No ; T.C. ; Ad ; Soyad ; Sınıf ; Yemek Hakkı ; Aylık Kota ; Veli ; Telefon</span>
        </div>
        <button type="submit" class="btn btn-primary">
          <?= icon('upload', 'ico-sm') ?> Yükle ve İçe Aktar
        </button>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= icon('download', 'ico-sm') ?> Excel / CSV Rapor Dışa Aktar</h2>
    </div>
    <div class="card-body" style="display:flex;flex-direction:column;gap:0.85rem;">
      <div class="search-result-item">
        <div>
          <span class="cell-primary">Tüm Öğrenci Listesi</span>
          <span class="cell-sub">Kimlik ID, Okul No, T.C., QR Token ve kalan yemek haklarıyla.</span>
        </div>
        <a href="import_export.php?export=students" class="btn btn-dark btn-sm"><?= icon('download', 'ico-xs') ?> İndir</a>
      </div>

      <div class="search-result-item">
        <div>
          <span class="cell-primary">Yemek & Hak Hareketleri Raporu</span>
          <span class="cell-sub">Tüm düşüm, yükleme ve iade hareketlerinin tam dökümü.</span>
        </div>
        <a href="import_export.php?export=transactions" class="btn btn-dark btn-sm"><?= icon('download', 'ico-xs') ?> İndir</a>
      </div>

      <div class="search-result-item">
        <div>
          <span class="cell-primary">Toplu QR Kimlik Kartları (PDF/Yazdır)</span>
          <span class="cell-sub">Tüm aktif öğrencilerin basıma hazır QR kimlik kartları.</span>
        </div>
        <a href="student_card.php?all=1" target="_blank" class="btn btn-primary btn-sm"><?= icon('printer', 'ico-xs') ?> Yazdır</a>
      </div>
    </div>
  </div>
</div>

<?php render_footer('import'); ?>
