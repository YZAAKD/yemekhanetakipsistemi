<?php
require_once __DIR__ . '/inc/layout.php';

$me = require_admin();
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        set_flash('error', 'Güvenlik doğrulaması başarısız.');
        redirect('users.php');
    }

    $action = (string) ($_POST['action'] ?? 'create');

    if ($action === 'create') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $email    = trim((string) ($_POST['email'] ?? ''));
        $role     = ($_POST['role'] ?? 'personel') === 'admin' ? 'admin' : 'personel';
        $password = (string) ($_POST['password'] ?? '');

        if (strlen($username) < 3 || $fullName === '' || strlen($password) < 6) {
            set_flash('error', 'Kullanıcı adı (min 3), ad soyad ve şifre (min 6) zorunludur.');
        } else {
            try {
                $pdo->prepare(
                    'INSERT INTO users (username, full_name, email, password_hash, role, is_active)
                     VALUES (:u, :n, :e, :p, :r, 1)'
                )->execute([
                    ':u' => $username,
                    ':n' => $fullName,
                    ':e' => $email ?: null,
                    ':p' => password_hash($password, PASSWORD_DEFAULT),
                    ':r' => $role,
                ]);
                set_flash('success', 'Yeni yetkili kullanıcı oluşturuldu.');
            } catch (Throwable $e) {
                set_flash('error', 'Bu kullanıcı adı zaten kullanımda.');
            }
        }
    } elseif ($action === 'toggle') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        if ($uid === (int) $me['id']) {
            set_flash('warning', 'Kendi hesabınızı pasife alamazsınız.');
        } else {
            $targetStmt = $pdo->prepare('SELECT role, is_active FROM users WHERE id = :id');
            $targetStmt->execute([':id' => $uid]);
            $target = $targetStmt->fetch();
            if ($target && $target['role'] === 'admin' && (int) $target['is_active'] === 1) {
                $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
                if ($adminCount <= 1) {
                    set_flash('error', 'Sistemde en az bir aktif yönetici kalmalıdır.');
                    redirect('users.php');
                }
            }
            $pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE id = :id')->execute([':id' => $uid]);
            set_flash('success', 'Kullanıcı durumu güncellendi.');
        }
    } elseif ($action === 'reset_pass') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        $newPass = (string) ($_POST['new_password'] ?? '');
        if ($uid > 0 && strlen($newPass) >= 6) {
            $pdo->prepare('UPDATE users SET password_hash = :p WHERE id = :id')
                ->execute([':p' => password_hash($newPass, PASSWORD_DEFAULT), ':id' => $uid]);
            set_flash('success', 'Şifre güncellendi.');
        } else {
            set_flash('error', 'Yeni şifre en az 6 karakter olmalıdır.');
        }
    }

    redirect('users.php');
}

$users = $pdo->query('SELECT id, username, full_name, email, role, is_active, last_login_at, created_at FROM users ORDER BY id ASC')->fetchAll();

render_header('Yetkili Hesaplar', 'users');
?>

<div class="grid-asym">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= icon('shield', 'ico-sm') ?> Sistem Kullanıcıları</h2>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Kullanıcı</th>
            <th>Rol</th>
            <th>Durum</th>
            <th>Son Giriş</th>
            <th style="text-align:right;">İşlem</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td>
                <span class="cell-primary"><?= e($u['full_name']) ?></span>
                <span class="cell-sub mono">@<?= e($u['username']) ?></span>
              </td>
              <td>
                <span class="badge <?= $u['role'] === 'admin' ? 'badge-info' : 'badge-neutral' ?>">
                  <?= $u['role'] === 'admin' ? 'Yönetici' : 'Görevli' ?>
                </span>
              </td>
              <td>
                <span class="badge <?= (int) $u['is_active'] === 1 ? 'badge-success' : 'badge-danger' ?>">
                  <?= (int) $u['is_active'] === 1 ? 'Aktif' : 'Pasif' ?>
                </span>
              </td>
              <td class="cell-sub"><?= e(format_dt($u['last_login_at'])) ?></td>
              <td style="text-align:right;white-space:nowrap;">
                <div class="btn-group">
                  <button
                    type="button"
                    class="btn btn-outline btn-sm js-reset-pass"
                    data-id="<?= (int) $u['id'] ?>"
                    data-name="<?= e($u['full_name']) ?>"
                  >
                    Şifre
                  </button>
                  <?php if ((int) $u['id'] !== (int) $me['id']): ?>
                    <form method="post" action="users.php" style="display:inline;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="toggle">
                      <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                      <button type="submit" class="btn btn-outline btn-sm">
                        <?= (int) $u['is_active'] === 1 ? 'Pasif Yap' : 'Aktif Yap' ?>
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
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= icon('user-plus', 'ico-sm') ?> Yeni Kullanıcı Ekle</h2>
    </div>
    <div class="card-body">
      <form method="post" action="users.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <div class="form-group mb-2">
          <label class="form-label" for="full_name">Adı Soyadı</label>
          <input class="form-control" type="text" id="full_name" name="full_name" required>
        </div>
        <div class="form-group mb-2">
          <label class="form-label" for="username">Kullanıcı Adı</label>
          <input class="form-control" type="text" id="username" name="username" required>
        </div>
        <div class="form-group mb-2">
          <label class="form-label" for="email">E-posta (İsteğe bağlı)</label>
          <input class="form-control" type="email" id="email" name="email">
        </div>
        <div class="form-group mb-2">
          <label class="form-label" for="role">Yetki Rolü</label>
          <select class="form-control" id="role" name="role">
            <option value="personel">Yemekhane Görevlisi (QR okutma & liste)</option>
            <option value="admin">Yönetici (Tam yetki)</option>
          </select>
        </div>
        <div class="form-group mb-3">
          <label class="form-label" for="password">Şifre (min 6 karakter)</label>
          <input class="form-control" type="password" id="password" name="password" minlength="6" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Kullanıcı Oluştur</button>
      </form>
    </div>
  </div>
</div>

<!-- Güvenli Şifre Sıfırlama Modalı -->
<div class="modal-overlay" id="rpModal">
  <div class="modal">
    <div class="card-header">
      <h3 class="card-title"><?= icon('shield', 'ico-sm') ?> Şifre Güncelle</h3>
      <button type="button" class="icon-btn" onclick="closeModal('rpModal')"><?= icon('x') ?></button>
    </div>
    <form method="post" action="users.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="reset_pass">
      <input type="hidden" name="user_id" id="rpUserId" value="">
      <div class="card-body">
        <p class="cell-sub mb-2">Kullanıcı: <strong id="rpUserName" style="color:var(--text);"></strong></p>
        <div class="form-group mb-3">
          <label class="form-label" for="rpNewPass">Yeni Şifre (en az 6 karakter)</label>
          <input class="form-control" type="password" id="rpNewPass" name="new_password" minlength="6" required autocomplete="new-password">
        </div>
        <div style="display:flex;gap:0.5rem;justify-content:flex-end;">
          <button type="button" class="btn btn-outline" onclick="closeModal('rpModal')">Vazgeç</button>
          <button type="submit" class="btn btn-primary">Şifreyi Kaydet</button>
        </div>
      </div>
    </form>
  </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.querySelectorAll('.js-reset-pass').forEach(btn => {
  btn.addEventListener('click', () => {
    document.getElementById('rpUserId').value = btn.dataset.id;
    document.getElementById('rpUserName').textContent = btn.dataset.name;
    document.getElementById('rpNewPass').value = '';
    openModal('rpModal');
    setTimeout(() => document.getElementById('rpNewPass').focus(), 80);
  });
});
</script>
HTML;
render_footer('users', $extraScripts); ?>
