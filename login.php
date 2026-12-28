<?php
require_once __DIR__ . '/config/database.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$error = '';
$usernameInput = '';
$next = $_GET['next'] ?? 'index.php';
// Sanitasi redirect agar tidak terjadi open redirect
if (!str_starts_with($next, '/') && !preg_match('/^[a-zA-Z0-9_\-\.]+\.php(\?.*)?$/', $next)) {
    $next = 'index.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Sesi formulir tidak valid. Silakan coba lagi.';
    } else {
        $usernameInput = trim($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');

        if ($usernameInput === '' || $password === '') {
            $error = 'Username dan kata sandi wajib diisi.';
        } else {
            $pdo = get_db();
            $stmt = $pdo->prepare('SELECT id_user, nama_lengkap, username, password_hash, role, aktif FROM users WHERE username = ? LIMIT 1');
            $stmt->execute([$usernameInput]);
            $row = $stmt->fetch();

            if (!$row || !(int)$row['aktif'] || !password_verify($password, $row['password_hash'])) {
                $error = 'Username atau kata sandi tidak cocok.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user'] = [
                    'id_user'      => (int) $row['id_user'],
                    'nama_lengkap' => $row['nama_lengkap'],
                    'username'     => $row['username'],
                    'role'         => $row['role'],
                ];
                set_flash('success', 'Selamat datang, ' . $row['nama_lengkap'] . ' (' . ($row['role'] === 'owner' ? 'Owner' : 'Kasir') . ').');
                header('Location: ' . $next);
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk — <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="login-page">
  <section class="login-hero">
    <div style="display:flex;align-items:center;gap:12px;">
      <div class="brand-mark" style="width:46px;height:46px;font-size:23px;">A</div>
      <div>
        <div style="font-size:18px;font-weight:800;letter-spacing:0.06em;">AVEGA PRO</div>
        <div style="font-size:12px;color:#A7DEC5;letter-spacing:0.04em;">mobile solution</div>
      </div>
    </div>

    <div style="position:relative;z-index:1;">
      <h1>Sistem Informasi<br>Kasir &amp; Nota Digital</h1>
      <p class="lead">
        Menggantikan pencatatan nota kertas &amp; spreadsheet manual dengan satu sistem web terpusat, pencarian cepat IMEI/SN, nota digital otomatis, serta proteksi harga modal berbasis hak akses (RBAC).
      </p>

      <div class="login-features">
        <div class="login-feat">
          <strong>Nota Digital Otomatis</strong>
          <span>Format INV-YYYYMM-XXXX, garansi New/Second otomatis &amp; kirim WhatsApp.</span>
        </div>
        <div class="login-feat">
          <strong>Proteksi Harga Modal</strong>
          <span>RBAC memisahkan akses Owner (Andi C Akbar) vs Kasir secara server-side.</span>
        </div>
        <div class="login-feat">
          <strong>Sinkronisasi Inventaris</strong>
          <span>Status unit otomatis berubah Ready → Booked / Terjual saat transaksi.</span>
        </div>
        <div class="login-feat">
          <strong>Rekap Tutup Toko</strong>
          <span>Pisahkan Transfer BCA, Mandiri, Debit, Kredit, &amp; setoran Cash ke bank.</span>
        </div>
      </div>
    </div>

    <div style="font-size:12px;color:rgba(255,255,255,0.68);position:relative;z-index:1;">
      <?= e(STORE_ADDRESS) ?><br>
      Telp/WA: <?= e(STORE_PHONE) ?> • Jam Operasional: <?= e(STORE_HOURS) ?>
    </div>
  </section>

  <section class="login-panel">
    <div class="login-card">
      <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px;">
        <div class="brand-mark dark" style="width:38px;height:38px;font-size:19px;">A</div>
        <div>
          <h2 style="font-size:19px;">Masuk ke Avega Pro POS</h2>
          <p class="text-sm text-muted">Gunakan akun Owner atau Kasir terdaftar</p>
        </div>
      </div>

      <?php if ($error): ?>
      <div class="alert alert-error" style="margin-bottom:14px;">
        <span><?= e($error) ?></span>
      </div>
      <?php endif; ?>

      <form method="post" action="login.php?next=<?= urlencode($next) ?>" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="form-group">
          <label class="form-label" for="username">Username</label>
          <input type="text" id="username" name="username" class="form-control" placeholder="contoh: andi atau nita" value="<?= e($usernameInput) ?>" required autofocus>
        </div>

        <div class="form-group">
          <label class="form-label" for="password">Kata Sandi</label>
          <input type="password" id="password" name="password" class="form-control" placeholder="Masukkan kata sandi" required>
        </div>

        <button type="submit" class="btn btn-primary btn-lg btn-block" style="margin-top:8px;">
          Masuk ke Sistem
        </button>
      </form>

      <div class="demo-accounts">
        <div class="text-xs fw-700 text-muted" style="text-transform:uppercase;letter-spacing:0.05em;">Akun Uji Coba (Klik untuk isi otomatis)</div>
        <div class="demo-chip-row">
          <button type="button" class="demo-chip" onclick="fillDemo('andi','owner123')">
            <strong>Owner — Andi C Akbar</strong>
            <span>andi / owner123 (Penuh + Profit)</span>
          </button>
          <button type="button" class="demo-chip" onclick="fillDemo('nita','kasir123')">
            <strong>Kasir — Nita</strong>
            <span>nita / kasir123 (Tanpa Modal)</span>
          </button>
        </div>
        <p class="text-xs text-muted" style="margin-top:10px;text-align:center;">
          Kasir lain: <span class="mono">wulan</span> / <span class="mono">vita</span> (sandi: <span class="mono">kasir123</span>)
        </p>
      </div>
    </div>
  </section>
</div>

<script>
function fillDemo(u, p) {
  document.getElementById('username').value = u;
  document.getElementById('password').value = p;
}
</script>
</body>
</html>

