<?php
require_once __DIR__ . '/config/database.php';
require_owner(); // RBAC Keras: Kasir mendapat HTTP 403

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: users.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'tambah') {
        $nama = trim($_POST['nama_lengkap'] ?? '');
        $username = strtolower(trim($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $role = ($_POST['role'] ?? 'kasir') === 'owner' ? 'owner' : 'kasir';

        if ($nama === '' || $username === '' || strlen($password) < 6) {
            set_flash('error', 'Nama, username, dan kata sandi (minimal 6 karakter) wajib diisi.');
        } else {
            try {
                $stmt = $pdo->prepare('INSERT INTO users (nama_lengkap, username, password_hash, role, aktif, created_at) VALUES (?, ?, ?, ?, 1, ?)');
                $stmt->execute([$nama, $username, password_hash($password, PASSWORD_DEFAULT), $role, date('Y-m-d H:i:s')]);
                set_flash('success', "Akun {$nama} ({$username}) berhasil ditambahkan.");
            } catch (Throwable $e) {
                set_flash('error', 'Username sudah terdaftar. Gunakan username lain.');
            }
        }
    } elseif ($action === 'toggle_aktif') {
        $uid = (int) ($_POST['id_user'] ?? 0);
        if ($uid === (int) current_user()['id_user']) {
            set_flash('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
        } elseif ($uid > 0) {
            $pdo->prepare('UPDATE users SET aktif = CASE WHEN aktif = 1 THEN 0 ELSE 1 END WHERE id_user = ?')
                ->execute([$uid]);
            set_flash('success', 'Status aktif akun pengguna berhasil diperbarui.');
        }
    } elseif ($action === 'reset_pass') {
        $uid = (int) ($_POST['id_user'] ?? 0);
        $newPass = (string) ($_POST['new_password'] ?? '');
        if ($uid > 0 && strlen($newPass) >= 6) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id_user = ?')
                ->execute([password_hash($newPass, PASSWORD_DEFAULT), $uid]);
            set_flash('success', 'Kata sandi pengguna berhasil direset (terenkripsi bcrypt).');
        } else {
            set_flash('error', 'Kata sandi baru minimal 6 karakter.');
        }
    }
    header('Location: users.php');
    exit;
}

$users = $pdo->query('SELECT id_user, nama_lengkap, username, role, aktif, created_at FROM users ORDER BY role DESC, nama_lengkap ASC')->fetchAll();

$pageTitle = 'Kelola Pengguna & Hak Akses';
include __DIR__ . '/includes/header.php';
?>

<div class="grid-2">
  <div class="card">
    <div class="card-header">
      <div>
        <div class="card-title">Daftar Akun Pengguna</div>
        <div class="card-subtitle">Seluruh kata sandi disimpan dalam bentuk hash bcrypt aman (bukan plaintext)</div>
      </div>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Nama Lengkap</th>
            <th>Username</th>
            <th>Peran (Role)</th>
            <th>Status</th>
            <th class="text-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
          <tr>
            <td class="fw-700"><?= e($u['nama_lengkap']) ?></td>
            <td class="mono"><?= e($u['username']) ?></td>
            <td>
              <span class="badge <?= $u['role'] === 'owner' ? 'badge-amber' : 'badge-navy' ?>">
                <?= $u['role'] === 'owner' ? 'Owner (Penuh)' : 'Kasir' ?>
              </span>
            </td>
            <td>
              <span class="badge <?= (int)$u['aktif'] ? 'badge-emerald' : 'badge-rose' ?>">
                <?= (int)$u['aktif'] ? 'Aktif' : 'Nonaktif' ?>
              </span>
            </td>
            <td class="text-right">
              <div style="display:inline-flex;gap:6px;">
                <button type="button" class="btn btn-outline btn-sm" onclick='openResetModal(<?= (int)$u['id_user'] ?>, <?= json_encode($u['nama_lengkap']) ?>)'>Reset Sandi</button>
                <?php if ((int)$u['id_user'] !== (int)current_user()['id_user']): ?>
                <form method="post" action="users.php" style="display:inline;">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="toggle_aktif">
                  <input type="hidden" name="id_user" value="<?= (int)$u['id_user'] ?>">
                  <button type="submit" class="btn <?= (int)$u['aktif'] ? 'btn-danger-outline' : 'btn-primary' ?> btn-sm">
                    <?= (int)$u['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?>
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
      <div>
        <div class="card-title">Tambah Akun Baru</div>
        <div class="card-subtitle">Berikan akses Kasir untuk pegawai tanpa membuka harga modal</div>
      </div>
    </div>
    <div class="card-body">
      <form method="post" action="users.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="tambah">

        <div class="form-group">
          <label class="form-label">Nama Lengkap <span class="req">*</span></label>
          <input type="text" name="nama_lengkap" class="form-control" placeholder="Contoh: Rina Sari" required>
        </div>
        <div class="form-group">
          <label class="form-label">Username <span class="req">*</span></label>
          <input type="text" name="username" class="form-control mono" placeholder="contoh: rina" required>
        </div>
        <div class="form-group">
          <label class="form-label">Kata Sandi <span class="req">*</span></label>
          <input type="password" name="password" class="form-control" placeholder="Minimal 6 karakter" minlength="6" required>
        </div>
        <div class="form-group">
          <label class="form-label">Peran (RBAC)</label>
          <select name="role" class="form-control">
            <option value="kasir">Kasir / Pegawai Toko (Modal &amp; Profit Tersembunyi)</option>
            <option value="owner">Owner / Pemilik Toko (Akses Penuh)</option>
          </select>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Tambah Akun Pengguna</button>
      </form>
    </div>
  </div>
</div>

<!-- Modal Reset Password -->
<div class="modal-backdrop" id="resetModal">
  <div class="modal-box" style="max-width:400px;">
    <form method="post" action="users.php">
      <div class="modal-header">
        <h3>Reset Kata Sandi</h3>
        <button type="button" class="modal-close" onclick="closeModal('resetModal')">&times;</button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="reset_pass">
        <input type="hidden" name="id_user" id="rpUserId">
        <p class="text-sm text-muted" style="margin-bottom:12px;">Masukkan kata sandi baru untuk <strong id="rpUserName"></strong>.</p>
        <div class="form-group">
          <label class="form-label">Kata Sandi Baru</label>
          <input type="password" name="new_password" class="form-control" minlength="6" placeholder="Minimal 6 karakter" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal('resetModal')">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Sandi</button>
      </div>
    </form>
  </div>
</div>

<script>
function openResetModal(id, nama) {
  document.getElementById('rpUserId').value = id;
  document.getElementById('rpUserName').textContent = nama;
  openModal('resetModal');
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

