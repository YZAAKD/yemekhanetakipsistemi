<?php
/**
 * YemekKart - Yemekhane QR / Kart / Okul No / Ad Soyad İşlem API'si
 */

require_once __DIR__ . '/../inc/auth.php';

if (!is_logged_in()) {
    json_response(['ok' => false, 'status' => 'auth', 'message' => 'Oturum süresi doldu. Lütfen tekrar giriş yapınız.'], 401);
}

$user = current_user();
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'message' => 'Geçersiz istek yöntemi.'], 405);
}

$rawBody = file_get_contents('php://input');
$input = json_decode($rawBody ?: '', true);
if (!is_array($input)) {
    $input = $_POST;
}

if (!verify_csrf($input['csrf_token'] ?? null)) {
    json_response(['ok' => false, 'status' => 'csrf', 'message' => 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyiniz.'], 403);
}

$action = (string) ($input['action'] ?? 'consume');

/**
 * Öğrenci satırını istemciye güvenli biçimde biçimlendirir.
 */
function format_student_payload(array $s): array
{
    $lowThreshold = (int) get_setting('low_credit_threshold', '3');
    return [
        'id'             => (int) $s['id'],
        'school_card_id' => $s['school_card_id'],
        'school_no'      => $s['school_no'],
        'qr_token'       => $s['qr_token'],
        'first_name'     => $s['first_name'],
        'last_name'      => $s['last_name'],
        'full_name'      => $s['first_name'] . ' ' . $s['last_name'],
        'class_name'     => $s['class_name'],
        'photo_path'     => $s['photo_path'] ?: null,
        'initials'       => student_initials($s['first_name'], $s['last_name']),
        'meal_credits'   => (int) $s['meal_credits'],
        'monthly_quota'  => (int) $s['monthly_quota'],
        'status'         => $s['status'],
        'is_low'         => ((int) $s['meal_credits'] > 0 && (int) $s['meal_credits'] <= $lowThreshold),
    ];
}

// ------------------------------------------------------------
// CANLI ARAMA (Ad Soyad / Okul No / Kimlik ID / QR)
// ------------------------------------------------------------
if ($action === 'search') {
    $q = trim((string) ($input['query'] ?? ''));
    if (mb_strlen($q, 'UTF-8') < 1) {
        json_response(['ok' => true, 'students' => []]);
    }

    $like = '%' . escape_like($q) . '%';
    $stmt = $pdo->prepare(
        "SELECT id, school_card_id, school_no, qr_token, first_name, last_name,
                class_name, photo_path, meal_credits, monthly_quota, status
         FROM students
         WHERE qr_token = :exact1
            OR school_card_id = :exact2
            OR school_no = :exact3
            OR CONCAT(first_name, ' ', last_name) LIKE :like1 ESCAPE '!'
            OR first_name LIKE :like2 ESCAPE '!'
            OR last_name LIKE :like3 ESCAPE '!'
            OR school_no LIKE :like4 ESCAPE '!'
            OR school_card_id LIKE :like5 ESCAPE '!'
         ORDER BY
           CASE
             WHEN qr_token = :ord1 OR school_card_id = :ord2 OR school_no = :ord3 THEN 0
             ELSE 1
           END,
           first_name ASC, last_name ASC
         LIMIT 12"
    );
    $stmt->execute([
        ':exact1' => $q,
        ':exact2' => $q,
        ':exact3' => $q,
        ':like1'  => $like,
        ':like2'  => $like,
        ':like3'  => $like,
        ':like4'  => $like,
        ':like5'  => $like,
        ':ord1'   => $q,
        ':ord2'   => $q,
        ':ord3'   => $q,
    ]);

    $rows = array_map('format_student_payload', $stmt->fetchAll());
    json_response(['ok' => true, 'students' => $rows]);
}

// ------------------------------------------------------------
// YANLIŞLIKLA DÜŞÜLEN İŞLEMİ GERİ AL (İADE)
// ------------------------------------------------------------
if ($action === 'revert') {
    $txId = (int) ($input['tx_id'] ?? 0);
    if ($txId <= 0) {
        json_response(['ok' => false, 'message' => 'Geçersiz işlem numarası.'], 400);
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT * FROM meal_transactions WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $txId]);
        $tx = $stmt->fetch();

        if (!$tx || $tx['tx_type'] !== 'consume') {
            $pdo->rollBack();
            json_response(['ok' => false, 'message' => 'Yalnızca yemek düşümü işlemleri geri alınabilir.'], 400);
        }
        if ((int) $tx['is_reverted'] === 1) {
            $pdo->rollBack();
            json_response(['ok' => false, 'message' => 'Bu işlem zaten daha önce geri alınmış.'], 409);
        }

        $stuStmt = $pdo->prepare('SELECT * FROM students WHERE id = :id FOR UPDATE');
        $stuStmt->execute([':id' => $tx['student_id']]);
        $student = $stuStmt->fetch();

        if (!$student) {
            $pdo->rollBack();
            json_response(['ok' => false, 'message' => 'Öğrenci bulunamadı.'], 404);
        }

        $refundAmount = abs((int) $tx['amount']);
        $before = (int) $student['meal_credits'];
        $after = $before + $refundAmount;

        $pdo->prepare('UPDATE students SET meal_credits = :c WHERE id = :id')
            ->execute([':c' => $after, ':id' => $student['id']]);

        $ins = $pdo->prepare(
            'INSERT INTO meal_transactions
             (student_id, user_id, tx_type, meal_type, method, amount, balance_before, balance_after, description)
             VALUES (:sid, :uid, :type, :meal, :method, :amount, :before, :after, :desc)'
        );
        $ins->execute([
            ':sid'    => $student['id'],
            ':uid'    => $user['id'],
            ':type'   => 'refund',
            ':meal'   => $tx['meal_type'],
            ':method' => 'manual',
            ':amount' => $refundAmount,
            ':before' => $before,
            ':after'  => $after,
            ':desc'   => '#' . $txId . ' numaralı yemek geçişi iptal / iade edildi.',
        ]);
        $refundTxId = (int) $pdo->lastInsertId();

        $pdo->prepare('UPDATE meal_transactions SET is_reverted = 1, reverted_by_tx_id = :rid WHERE id = :id')
            ->execute([':rid' => $refundTxId, ':id' => $txId]);

        $pdo->commit();

        $student['meal_credits'] = $after;
        json_response([
            'ok'        => true,
            'status'    => 'reverted',
            'message'   => $student['first_name'] . ' ' . $student['last_name'] . ' öğrencisinin 1 yemek hakkı iade edildi.',
            'student'   => format_student_payload($student),
            'tx_id'     => $refundTxId,
            'timestamp' => date('H:i:s'),
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_response(['ok' => false, 'message' => 'İade sırasında sunucu hatası oluştu.'], 500);
    }
}

// ------------------------------------------------------------
// YEMEK HAKKI DÜŞME (QR / Kimlik ID / Okul No / Ad Soyad)
// ------------------------------------------------------------
$mealType = (string) ($input['meal_type'] ?? get_setting('default_meal', 'ogle'));
if (!array_key_exists($mealType, meal_labels())) {
    $mealType = 'ogle';
}

$studentId = (int) ($input['student_id'] ?? 0);
$query = trim((string) ($input['query'] ?? ''));
$allowDuplicate = !empty($input['force_duplicate']);
$method = 'manual';

try {
    $pdo->beginTransaction();

    $student = null;

    if ($studentId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM students WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $studentId]);
        $student = $stmt->fetch();
        $requestedMethod = (string) ($input['method'] ?? 'name');
        $allowedMethods = ['qr', 'card_id', 'school_no', 'name', 'manual'];
        $method = in_array($requestedMethod, $allowedMethods, true) ? $requestedMethod : 'name';
    } else {
        if ($query === '') {
            $pdo->rollBack();
            json_response(['ok' => false, 'status' => 'empty', 'message' => 'Lütfen QR kod, kart ID, okul no veya ad soyad giriniz.']);
        }

        // Önce benzersiz alanlarda tam eşleşme ara ve yöntemi otomatik tespit et
        $checks = [
            ['qr',        'qr_token'],
            ['card_id',   'school_card_id'],
            ['school_no', 'school_no'],
        ];

        foreach ($checks as [$mName, $col]) {
            $stmt = $pdo->prepare("SELECT * FROM students WHERE {$col} = :v LIMIT 1 FOR UPDATE");
            $stmt->execute([':v' => $query]);
            $found = $stmt->fetch();
            if ($found) {
                $student = $found;
                $method = $mName;
                break;
            }
        }

        // QR içerisinden tam URL okutulduysa token parametresini ayıkla
        if (!$student && (str_contains($query, 'token=') || str_contains($query, 'qr='))) {
            $parts = parse_url($query);
            parse_str($parts['query'] ?? '', $qs);
            $extracted = trim((string) ($qs['token'] ?? $qs['qr'] ?? ''));
            if ($extracted !== '') {
                $stmt = $pdo->prepare('SELECT * FROM students WHERE qr_token = :v LIMIT 1 FOR UPDATE');
                $stmt->execute([':v' => $extracted]);
                $found = $stmt->fetch();
                if ($found) {
                    $student = $found;
                    $method = 'qr';
                }
            }
        }

        // Ad Soyad ile arama
        if (!$student) {
            $like = '%' . escape_like($query) . '%';
            $stmt = $pdo->prepare(
                "SELECT * FROM students
                 WHERE CONCAT(first_name, ' ', last_name) LIKE :q1 ESCAPE '!'
                    OR first_name LIKE :q2 ESCAPE '!'
                    OR last_name LIKE :q3 ESCAPE '!'
                 LIMIT 10"
            );
            $stmt->execute([':q1' => $like, ':q2' => $like, ':q3' => $like]);
            $matches = $stmt->fetchAll();

            if (count($matches) === 1) {
                // Tek eşleşme varsa kilitleyip kullan
                $stmt = $pdo->prepare('SELECT * FROM students WHERE id = :id FOR UPDATE');
                $stmt->execute([':id' => $matches[0]['id']]);
                $student = $stmt->fetch();
                $method = 'name';
            } elseif (count($matches) > 1) {
                $pdo->rollBack();
                json_response([
                    'ok'      => false,
                    'status'  => 'multiple',
                    'message' => count($matches) . ' öğrenci bulundu. Lütfen listeden seçim yapınız.',
                    'matches' => array_map('format_student_payload', $matches),
                ]);
            }
        }
    }

    if (!$student) {
        $pdo->rollBack();
        json_response([
            'ok'      => false,
            'status'  => 'not_found',
            'message' => 'Girilen bilgiye ait öğrenci kaydı bulunamadı.',
            'query'   => $query,
        ]);
    }

    // Pasif öğrenci kontrolü
    if ($student['status'] !== 'active') {
        $pdo->rollBack();
        json_response([
            'ok'      => false,
            'status'  => 'inactive',
            'message' => 'Bu öğrenci kaydı pasif durumda. Yemek hakkı kullanılamaz.',
            'student' => format_student_payload($student),
        ]);
    }

    // Mükerrer geçiş kontrolü
    $preventDup = get_setting('prevent_duplicate_meal', '1') === '1';
    if ($preventDup && !$allowDuplicate) {
        $dupStmt = $pdo->prepare(
            "SELECT id, created_at FROM meal_transactions
             WHERE student_id = :sid
               AND tx_type = 'consume'
               AND meal_type = :meal
               AND is_reverted = 0
               AND DATE(created_at) = CURDATE()
             ORDER BY id DESC LIMIT 1"
        );
        $dupStmt->execute([':sid' => $student['id'], ':meal' => $mealType]);
        $dup = $dupStmt->fetch();
        if ($dup) {
            $pdo->rollBack();
            json_response([
                'ok'           => false,
                'status'       => 'duplicate',
                'message'      => 'Bu öğrenci bugün ' . meal_label($mealType) . ' öğününü saat ' . date('H:i', strtotime($dup['created_at'])) . ' itibarıyla kullanmış!',
                'student'      => format_student_payload($student),
                'duplicate_at' => date('H:i', strtotime($dup['created_at'])),
                'meal_type'    => $mealType,
                'method'       => $method,
            ]);
        }
    }

    // Yeterli yemek hakkı kontrolü
    $before = (int) $student['meal_credits'];
    if ($before <= 0) {
        $pdo->rollBack();
        json_response([
            'ok'      => false,
            'status'  => 'no_credit',
            'message' => 'Yetersiz yemek hakkı! Öğrencinin kalan hakkı bulunmuyor.',
            'student' => format_student_payload($student),
            'method'  => $method,
        ]);
    }

    // 1 yemek hakkı düş
    $after = $before - 1;
    $pdo->prepare('UPDATE students SET meal_credits = :after WHERE id = :id')
        ->execute([':after' => $after, ':id' => $student['id']]);

    $ins = $pdo->prepare(
        'INSERT INTO meal_transactions
         (student_id, user_id, tx_type, meal_type, method, amount, balance_before, balance_after, description)
         VALUES (:sid, :uid, :type, :meal, :method, :amount, :before, :after, :desc)'
    );
    $ins->execute([
        ':sid'    => $student['id'],
        ':uid'    => $user['id'],
        ':type'   => 'consume',
        ':meal'   => $mealType,
        ':method' => $method,
        ':amount' => -1,
        ':before' => $before,
        ':after'  => $after,
        ':desc'   => meal_label($mealType) . ' geçişi (' . method_label($method) . ')',
    ]);
    $txId = (int) $pdo->lastInsertId();

    $pdo->commit();

    // Güncel bugünkü toplam sayıyı getir
    $todayCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM meal_transactions
         WHERE tx_type = 'consume' AND is_reverted = 0 AND DATE(created_at) = CURDATE()"
    )->fetchColumn();

    $student['meal_credits'] = $after;
    $lowThreshold = (int) get_setting('low_credit_threshold', '3');
    $msg = 'Afiyet olsun! 1 yemek hakkı düşüldü.';
    if ($after === 0) {
        $msg = 'Geçiş onaylandı. Uyarı: Öğrencinin son yemek hakkı kullanıldı!';
    } elseif ($after <= $lowThreshold) {
        $msg = 'Geçiş onaylandı. Uyarı: Kalan hak azaldı (' . $after . ' hak).';
    }

    json_response([
        'ok'             => true,
        'status'         => 'approved',
        'message'        => $msg,
        'student'        => format_student_payload($student),
        'balance_before' => $before,
        'balance_after'  => $after,
        'tx_id'          => $txId,
        'meal_type'      => $mealType,
        'meal_label'     => meal_label($mealType),
        'method'         => $method,
        'method_label'   => method_label($method),
        'today_count'    => $todayCount,
        'timestamp'      => date('H:i:s'),
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_response(['ok' => false, 'status' => 'error', 'message' => 'İşlem sırasında beklenmeyen bir hata oluştu.'], 500);
}
