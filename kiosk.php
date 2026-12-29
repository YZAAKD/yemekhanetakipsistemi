<?php
require_once __DIR__ . '/inc/layout.php';

$user = require_login();
$pdo = get_db();

$defaultMeal = get_setting('default_meal', 'ogle');
$soundEnabled = get_setting('sound_enabled', '1') === '1';

$todayCount = (int) $pdo->query("
    SELECT COUNT(*) FROM meal_transactions
    WHERE tx_type = 'consume' AND is_reverted = 0 AND DATE(created_at) = CURDATE()
")->fetchColumn();

$recentToday = $pdo->query("
    SELECT t.id, t.student_id, t.meal_type, t.method, t.balance_before, t.balance_after,
           t.is_reverted, t.created_at,
           s.first_name, s.last_name, s.school_no, s.school_card_id, s.class_name, s.photo_path
    FROM meal_transactions t
    INNER JOIN students s ON s.id = t.student_id
    WHERE t.tx_type = 'consume' AND DATE(t.created_at) = CURDATE()
    ORDER BY t.id DESC
    LIMIT 10
")->fetchAll();

render_header('Yemekhane Geçiş & QR Okutma', 'kiosk');
?>

<div class="kiosk-grid">
  <!-- Sol: Giriş, Öğün Seçimi, Kamera ve Canlı Arama -->
  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= icon('scan', 'ico-sm') ?> Hızlı Geçiş / Hak Düşme</h2>
      <span class="badge badge-success" id="todayCounterBadge">Bugün: <strong id="todayCountVal"><?= $todayCount ?></strong> geçiş</span>
    </div>
    <div class="card-body">
      <div class="meal-tabs" role="tablist" aria-label="Öğün seçimi">
        <?php foreach (['sabah' => 'Sabah Kahvaltısı', 'ogle' => 'Öğle Yemeği', 'aksam' => 'Akşam Yemeği'] as $mKey => $mText): ?>
          <button type="button" class="meal-tab <?= $defaultMeal === $mKey ? 'active' : '' ?>" data-meal="<?= e($mKey) ?>">
            <?= e($mText) ?>
          </button>
        <?php endforeach; ?>
      </div>

      <form id="scanForm" autocomplete="off">
        <div class="scan-input-box">
          <input
            type="text"
            id="scanInput"
            class="scan-input"
            placeholder="QR okutun, Okul No, Kart ID veya Ad Soyad yazın..."
            autofocus
            enterkeyhint="done"
          >
          <button type="submit" class="btn btn-primary btn-lg" id="scanSubmitBtn">
            <?= icon('check', 'ico-sm') ?>
            <span>Hak Düş</span>
          </button>
        </div>
      </form>

      <div class="kiosk-tools">
        <div class="btn-group">
          <button type="button" class="btn btn-dark btn-sm" id="cameraToggleBtn">
            <?= icon('camera', 'ico-sm') ?>
            <span>Kamera ile QR Oku</span>
          </button>
          <button type="button" class="btn btn-outline btn-sm" id="soundToggleBtn" data-enabled="<?= $soundEnabled ? '1' : '0' ?>">
            <span id="soundIconWrap"><?= icon($soundEnabled ? 'volume' : 'volume-off', 'ico-sm') ?></span>
            <span id="soundLabel"><?= $soundEnabled ? 'Ses Açık' : 'Ses Kapalı' ?></span>
          </button>
        </div>
        <span class="cell-sub">USB QR / Barkod okuyucular doğrudan çalışır.</span>
      </div>

      <!-- Kamera QR Tarayıcı Alanı -->
      <div class="camera-box" id="cameraBox">
        <video id="cameraVideo" playsinline muted></video>
        <div class="camera-frame"></div>
        <div class="camera-status" id="cameraStatus">Kamera başlatılıyor...</div>
      </div>

      <!-- Canlı Arama / Çoklu Eşleşme Sonuçları -->
      <div class="search-results" id="searchResults"></div>
    </div>
  </div>

  <!-- Sağ: Büyük Onay / Uyarı / Red Sonuç Kartı -->
  <div>
    <div class="scan-result" id="scanResultCard">
      <div class="stat-icon emerald" style="width:64px;height:64px;border-radius:18px;">
        <?= icon('qr', 'ico-lg') ?>
      </div>
      <h3 style="margin:0;font-size:1.25rem;">Okutma Bekleniyor</h3>
      <p class="cell-sub" style="max-width:340px;font-size:0.9rem;">
        Öğrencinin <strong>QR kodunu</strong>, <strong>okul kimlik kartını</strong>, <strong>okul numarasını</strong> veya <strong>ad soyadını</strong> girerek yemek hakkını anında düşebilirsiniz.
      </p>
    </div>

    <!-- Bugünün Son Geçişleri -->
    <div class="card mt-2">
      <div class="card-header">
        <h2 class="card-title"><?= icon('history', 'ico-sm') ?> Bugünkü Son Geçişler</h2>
        <a href="transactions.php" class="btn btn-outline btn-sm">Tümü</a>
      </div>
      <div class="table-wrap">
        <table class="table">
          <tbody id="recentScansBody">
            <?php if (empty($recentToday)): ?>
              <tr id="emptyRecentRow">
                <td colspan="3" class="empty-state" style="padding:1.2rem;">Bugün henüz yemek geçişi yapılmadı.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($recentToday as $row): ?>
                <tr data-tx-id="<?= (int) $row['id'] ?>">
                  <td>
                    <span class="cell-primary"><?= e($row['first_name'] . ' ' . $row['last_name']) ?></span>
                    <span class="cell-sub">No: <?= e($row['school_no']) ?> &middot; <?= e(method_label($row['method'])) ?> &middot; <?= e(date('H:i', strtotime($row['created_at']))) ?></span>
                  </td>
                  <td style="text-align:right;white-space:nowrap;">
                    <span class="credit-pill <?= credit_badge_class((int) $row['balance_after']) ?>"><?= (int) $row['balance_after'] ?></span>
                  </td>
                  <td style="text-align:right;white-space:nowrap;width:1%;">
                    <?php if ((int) $row['is_reverted'] === 1): ?>
                      <span class="badge badge-neutral">İade</span>
                    <?php else: ?>
                      <button type="button" class="btn btn-outline btn-sm js-revert-tx" data-tx-id="<?= (int) $row['id'] ?>" title="Geri al / İade et">
                        <?= icon('undo', 'ico-xs') ?>
                      </button>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php
$csrf = e(csrf_token());
$lowThresholdJs = (int) get_setting('low_credit_threshold', '3');
$extraScripts = <<<HTML
<script>
(function () {
  const CSRF_TOKEN = "{$csrf}";
  const LOW_THRESHOLD = {$lowThresholdJs};
  const scanForm = document.getElementById('scanForm');
  const scanInput = document.getElementById('scanInput');
  const scanSubmitBtn = document.getElementById('scanSubmitBtn');
  const resultCard = document.getElementById('scanResultCard');
  const searchResults = document.getElementById('searchResults');
  const recentBody = document.getElementById('recentScansBody');
  const todayCountVal = document.getElementById('todayCountVal');
  const soundToggleBtn = document.getElementById('soundToggleBtn');
  const soundLabel = document.getElementById('soundLabel');
  const cameraToggleBtn = document.getElementById('cameraToggleBtn');
  const cameraBtnDefaultHtml = cameraToggleBtn.innerHTML;
  const cameraBox = document.getElementById('cameraBox');
  const cameraVideo = document.getElementById('cameraVideo');
  const cameraStatus = document.getElementById('cameraStatus');

  let currentMeal = document.querySelector('.meal-tab.active')?.dataset.meal || 'ogle';
  let soundOn = soundToggleBtn.dataset.enabled === '1';
  let searchTimer = null;
  let cameraStream = null;
  let cameraActive = false;
  let cameraScanTimer = null;
  let lastQrValue = '';
  let lastQrTime = 0;

  // Öğün seçimi
  document.querySelectorAll('.meal-tab').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.meal-tab').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      currentMeal = btn.dataset.meal;
      scanInput.focus();
    });
  });

  // Ses aç / kapat
  soundToggleBtn.addEventListener('click', () => {
    soundOn = !soundOn;
    soundLabel.textContent = soundOn ? 'Ses Açık' : 'Ses Kapalı';
    soundToggleBtn.dataset.enabled = soundOn ? '1' : '0';
    if (soundOn) YemekAudio.tone(660, 0.08, 'sine', 0);
  });

  function playSound(kind) {
    if (!soundOn || !window.YemekAudio) return;
    if (kind === 'success') YemekAudio.success();
    else if (kind === 'warning') YemekAudio.warning();
    else YemekAudio.error();
  }

  function esc(str) {
    const d = document.createElement('div');
    d.textContent = str == null ? '' : String(str);
    return d.innerHTML;
  }

  function avatarHtml(s, lg) {
    const cls = lg ? 'avatar avatar-lg' : 'avatar';
    if (s.photo_path) {
      return '<div class="' + cls + '"><img src="' + esc(s.photo_path) + '" alt=""></div>';
    }
    return '<div class="' + cls + '">' + esc(s.initials || '?') + '</div>';
  }

  function creditClass(val) {
    if (val <= 0) return 'credit-empty';
    if (val <= LOW_THRESHOLD) return 'credit-low';
    return 'credit-ok';
  }

  async function apiPost(payload) {
    payload.csrf_token = CSRF_TOKEN;
    const res = await fetch('api/meal_scan.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    let json = null;
    try {
      json = await res.json();
    } catch (e) {
      throw new Error('Geçersiz sunucu yanıtı.');
    }
    if (res.status === 401) {
      showToast(json.message || 'Oturum süresi doldu, giriş ekranına yönlendiriliyorsunuz...', 'error');
      setTimeout(() => { window.location.href = 'login.php'; }, 1200);
    }
    return json;
  }

  function renderResult(data) {
    resultCard.className = 'scan-result';

    if (data.status === 'approved') {
      resultCard.classList.add('state-approved');
      playSound(data.balance_after === 0 ? 'warning' : 'success');
      const s = data.student;
      resultCard.innerHTML =
        '<span class="result-badge approved">Geçiş Onaylandı</span>' +
        avatarHtml(s, true) +
        '<h3 class="result-name">' + esc(s.full_name) + '</h3>' +
        '<div class="result-meta">' +
          '<span>Okul No: ' + esc(s.school_no) + '</span>' +
          '<span>Kart: ' + esc(s.school_card_id) + '</span>' +
          '<span>Sınıf: ' + esc(s.class_name || '-') + '</span>' +
          '<span>' + esc(data.method_label) + '</span>' +
        '</div>' +
        '<div class="result-credits-box">' +
          '<span class="cell-sub">' + esc(data.balance_before) + ' &rarr;</span>' +
          '<strong style="color:' + (data.balance_after <= 0 ? 'var(--danger)' : 'var(--primary)') + ';">' + esc(data.balance_after) + '</strong>' +
          '<span style="font-weight:700;">hak kaldı</span>' +
        '</div>' +
        '<p style="margin:0;font-weight:600;color:#065f46;">' + esc(data.message) + '</p>' +
        '<div class="btn-group mt-1">' +
          '<button type="button" class="btn btn-outline btn-sm" id="undoLastBtn" data-tx-id="' + esc(data.tx_id) + '">Yanlış Okutma — Geri Al</button>' +
          '<a href="student_card.php?id=' + esc(s.id) + '" target="_blank" class="btn btn-outline btn-sm">QR Kartı</a>' +
        '</div>';

      const undoBtn = document.getElementById('undoLastBtn');
      if (undoBtn) {
        undoBtn.addEventListener('click', () => revertTx(data.tx_id, undoBtn));
      }

      if (typeof data.today_count === 'number') {
        todayCountVal.textContent = data.today_count;
      }
      prependRecentRow(data);
      return;
    }

    if (data.status === 'duplicate') {
      resultCard.classList.add('state-duplicate');
      playSound('warning');
      const s = data.student;
      resultCard.innerHTML =
        '<span class="result-badge warning">Mükerrer Geçiş Uyarısı</span>' +
        avatarHtml(s, true) +
        '<h3 class="result-name">' + esc(s.full_name) + '</h3>' +
        '<div class="result-meta">' +
          '<span>Okul No: ' + esc(s.school_no) + '</span>' +
          '<span>Kalan: ' + esc(s.meal_credits) + ' hak</span>' +
        '</div>' +
        '<p style="margin:0;font-weight:600;color:#92400e;">' + esc(data.message) + '</p>' +
        '<button type="button" class="btn btn-warning-soft mt-1" id="forceDupBtn">Yine de 1 Hak Düş</button>';
      document.getElementById('forceDupBtn').addEventListener('click', () => {
        consume({ student_id: s.id, method: data.method || 'manual', force_duplicate: true });
      });
      return;
    }

    if (data.status === 'reverted') {
      resultCard.classList.add('state-approved');
      playSound('success');
      const s = data.student;
      resultCard.innerHTML =
        '<span class="result-badge approved">İade Edildi</span>' +
        avatarHtml(s, true) +
        '<h3 class="result-name">' + esc(s.full_name) + '</h3>' +
        '<div class="result-credits-box"><strong>' + esc(s.meal_credits) + '</strong><span>hak mevcut</span></div>' +
        '<p style="margin:0;font-weight:600;color:#065f46;">' + esc(data.message) + '</p>';
      return;
    }

    resultCard.classList.add('state-error');
    playSound('error');
    const stuHtml = data.student
      ? avatarHtml(data.student, true) +
        '<h3 class="result-name">' + esc(data.student.full_name) + '</h3>' +
        '<div class="result-meta">' +
          '<span>Okul No: ' + esc(data.student.school_no) + '</span>' +
          '<span>Kalan: ' + esc(data.student.meal_credits) + ' hak</span>' +
        '</div>' +
        '<a href="students.php?q=' + encodeURIComponent(data.student.school_no) + '" class="btn btn-dark btn-sm mt-1">Öğrenciye Hak Yükle</a>'
      : '';

    resultCard.innerHTML =
      '<span class="result-badge error">İşlem Gerçekleşmedi</span>' +
      stuHtml +
      '<p style="margin:0;font-weight:600;color:#9f1239;">' + esc(data.message || 'Bir hata oluştu.') + '</p>';
  }

  function prependRecentRow(data) {
    const emptyRow = document.getElementById('emptyRecentRow');
    if (emptyRow) emptyRow.remove();

    const s = data.student;
    const tr = document.createElement('tr');
    tr.dataset.txId = data.tx_id;
    tr.innerHTML =
      '<td>' +
        '<span class="cell-primary">' + esc(s.full_name) + '</span>' +
        '<span class="cell-sub">No: ' + esc(s.school_no) + ' &middot; ' + esc(data.method_label) + ' &middot; ' + esc(data.timestamp) + '</span>' +
      '</td>' +
      '<td style="text-align:right;white-space:nowrap;">' +
        '<span class="credit-pill ' + creditClass(data.balance_after) + '">' + esc(data.balance_after) + '</span>' +
      '</td>' +
      '<td style="text-align:right;white-space:nowrap;width:1%;">' +
        '<button type="button" class="btn btn-outline btn-sm js-revert-tx" data-tx-id="' + esc(data.tx_id) + '" title="Geri al / İade et">&#8630;</button>' +
      '</td>';
    recentBody.prepend(tr);
    while (recentBody.children.length > 10) {
      recentBody.lastElementChild.remove();
    }
  }

  function renderMatchList(list, titleText) {
    if (!list || !list.length) {
      searchResults.innerHTML = '';
      return;
    }
    let html = '';
    if (titleText) {
      html += '<div class="cell-sub" style="font-weight:700;margin-top:0.25rem;">' + esc(titleText) + '</div>';
    }
    list.forEach(s => {
      html +=
        '<div class="search-result-item">' +
          '<div style="display:flex;align-items:center;gap:0.65rem;min-width:0;">' +
            avatarHtml(s, false) +
            '<div style="min-width:0;">' +
              '<span class="cell-primary">' + esc(s.full_name) + '</span>' +
              '<span class="cell-sub">No: ' + esc(s.school_no) + ' &middot; Kart: ' + esc(s.school_card_id) + ' &middot; ' + esc(s.class_name || '-') + '</span>' +
            '</div>' +
          '</div>' +
          '<div style="display:flex;align-items:center;gap:0.5rem;flex-shrink:0;">' +
            '<span class="credit-pill ' + creditClass(s.meal_credits) + '">' + esc(s.meal_credits) + '</span>' +
            '<button type="button" class="btn btn-primary btn-sm js-pick-student" data-id="' + esc(s.id) + '">Hak Düş</button>' +
          '</div>' +
        '</div>';
    });
    searchResults.innerHTML = html;

    searchResults.querySelectorAll('.js-pick-student').forEach(btn => {
      btn.addEventListener('click', () => {
        consume({ student_id: parseInt(btn.dataset.id, 10), method: 'name' });
      });
    });
  }

  async function consume(payload) {
    payload.action = 'consume';
    payload.meal_type = currentMeal;
    scanSubmitBtn.disabled = true;
    try {
      const data = await apiPost(payload);
      if (data.status === 'multiple') {
        renderMatchList(data.matches, data.message);
        playSound('warning');
      } else {
        renderResult(data);
        if (data.ok) {
          scanInput.value = '';
          searchResults.innerHTML = '';
        }
      }
    } catch (e) {
      showToast('Sunucu ile bağlantı kurulamadı.', 'error');
    } finally {
      scanSubmitBtn.disabled = false;
      if (!cameraActive) {
        scanInput.focus();
      }
    }
  }

  async function revertTx(txId, btn) {
    if (!confirm('Bu yemek düşümünü iptal edip 1 hakkı öğrenciye iade etmek istiyor musunuz?')) return;
    if (btn) btn.disabled = true;
    try {
      const data = await apiPost({ action: 'revert', tx_id: parseInt(txId, 10) });
      if (data.ok) {
        renderResult(data);
        showToast('1 yemek hakkı öğrenciye iade edildi.', 'success');
        const tr = recentBody.querySelector('tr[data-tx-id="' + txId + '"]');
        if (tr) {
          const td = tr.lastElementChild;
          td.innerHTML = '<span class="badge badge-neutral">İade</span>';
        }
        const curr = parseInt(todayCountVal.textContent, 10) || 0;
        if (curr > 0) todayCountVal.textContent = curr - 1;
      } else {
        showToast(data.message || 'İade edilemedi.', 'error');
        if (btn) btn.disabled = false;
      }
    } catch (e) {
      showToast('Bağlantı hatası.', 'error');
      if (btn) btn.disabled = false;
    }
  }

  recentBody.addEventListener('click', (e) => {
    const btn = e.target.closest('.js-revert-tx');
    if (btn) revertTx(btn.dataset.txId, btn);
  });

  scanForm.addEventListener('submit', (e) => {
    e.preventDefault();
    const q = scanInput.value.trim();
    if (!q) return;
    consume({ query: q });
  });

  // Yazarken canlı arama (ad soyad veya kısmi numara için)
  scanInput.addEventListener('input', () => {
    clearTimeout(searchTimer);
    const q = scanInput.value.trim();
    if (q.length < 2) {
      searchResults.innerHTML = '';
      return;
    }
    searchTimer = setTimeout(async () => {
      try {
        const data = await apiPost({ action: 'search', query: q });
        if (data.ok && scanInput.value.trim() === q) {
          renderMatchList(data.students, data.students.length ? 'Bulunan öğrenciler (seçip hak düşebilirsiniz):' : '');
        }
      } catch (e) {}
    }, 220);
  });

  // Kamera ile canlı QR okutma (BarcodeDetector API - pil dostu 180ms aralık)
  async function stopCamera() {
    cameraActive = false;
    if (cameraScanTimer) {
      clearTimeout(cameraScanTimer);
      cameraScanTimer = null;
    }
    cameraBox.classList.remove('active');
    cameraToggleBtn.innerHTML = cameraBtnDefaultHtml;
    if (cameraStream) {
      cameraStream.getTracks().forEach(t => t.stop());
      cameraStream = null;
    }
  }

  async function startCamera() {
    if (!('BarcodeDetector' in window)) {
      showToast('Bu tarayıcı doğrudan QR kamera taramayı desteklemiyor. Chrome/Edge kullanın veya USB okuyucu/manuel giriş yapın.', 'error');
      return;
    }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      showToast('Kamera erişimi için HTTPS veya localhost bağlantısı gereklidir.', 'error');
      return;
    }

    try {
      cameraStream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: { ideal: 'environment' } },
        audio: false
      });
      cameraVideo.srcObject = cameraStream;
      await cameraVideo.play();
      cameraActive = true;
      cameraBox.classList.add('active');
      cameraStatus.textContent = 'QR kodu yeşil çerçevenin içine tutunuz...';
      cameraToggleBtn.innerHTML = '<span>Kamerayı Kapat</span>';

      const detector = new BarcodeDetector({ formats: ['qr_code'] });
      const tick = async () => {
        if (!cameraActive) return;
        try {
          if (cameraVideo.readyState >= 2) {
            const codes = await detector.detect(cameraVideo);
            if (codes && codes.length > 0) {
              const val = (codes[0].rawValue || '').trim();
              const now = Date.now();
              if (val && (val !== lastQrValue || now - lastQrTime > 3000)) {
                lastQrValue = val;
                lastQrTime = now;
                cameraStatus.textContent = 'Okundu: ' + val;
                scanInput.value = val;
                await consume({ query: val });
              }
            }
          }
        } catch (err) {}
        if (cameraActive) {
          cameraScanTimer = setTimeout(tick, 180);
        }
      };
      tick();
    } catch (err) {
      showToast('Kamera açılamadı. Kamera iznini kontrol ediniz.', 'error');
      stopCamera();
    }
  }

  cameraToggleBtn.addEventListener('click', () => {
    if (cameraActive) stopCamera();
    else startCamera();
  });

  window.addEventListener('beforeunload', stopCamera);
})();
</script>
HTML;

render_footer('kiosk', $extraScripts);
