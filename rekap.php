<?php
require_once __DIR__ . '/config/database.php';
require_login();

$pdo = get_db();
$isOwner = is_owner();

// Toggle status setor bank uang Cash
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'setor_cash') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Token keamanan tidak valid.');
    } else {
        $idBayar = (int) ($_POST['id_pembayaran'] ?? 0);
        if ($idBayar > 0) {
            $pdo->prepare("UPDATE pembayaran SET status_setor_bank = 'sudah_setor' WHERE id_pembayaran = ? AND metode_bayar = 'cash'")
                ->execute([$idBayar]);
            set_flash('success', 'Setoran tunai (Cash) berhasil ditandai Sudah Setor Bank.');
        } elseif (($_POST['setor_semua'] ?? '') === '1') {
            $pdo->exec("UPDATE pembayaran SET status_setor_bank = 'sudah_setor' WHERE metode_bayar = 'cash' AND status_setor_bank = 'belum_setor'");
            set_flash('success', 'Seluruh transaksi Cash yang tertunda berhasil ditandai Sudah Setor Bank.');
        }
    }
    $redirect = 'rekap.php?' . http_build_query([
        'mode' => $_POST['mode'] ?? 'harian',
        'tgl'  => $_POST['tgl'] ?? date('Y-m-d'),
        'bln'  => $_POST['bln'] ?? date('Y-m'),
        'tab'  => $_POST['tab'] ?? 'ringkasan',
    ]);
    header('Location: ' . $redirect);
    exit;
}

$mode = ($_GET['mode'] ?? 'harian') === 'bulanan' ? 'bulanan' : 'harian';
$tgl = trim($_GET['tgl'] ?? date('Y-m-d'));
$bln = trim($_GET['bln'] ?? date('Y-m'));
$tab = trim($_GET['tab'] ?? 'ringkasan');
if ($tab === 'profit' && !$isOwner) {
    $tab = 'ringkasan';
}

$dateCond = $mode === 'bulanan'
    ? 'SUBSTR(t.tanggal_transaksi, 1, 7) = ?'
    : 'SUBSTR(t.tanggal_transaksi, 1, 10) = ?';
$dateParam = $mode === 'bulanan' ? $bln : $tgl;

// Export CSV aman sesuai RBAC (Kasir CSV TIDAK mengandung modal/profit!)
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    $fname = 'rekap_avegapro_' . $dateParam . ($isOwner ? '_owner' : '_kasir') . '.csv';
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    $out = fopen('php://output', 'w');
    if ($isOwner) {
        fputcsv($out, ['No Nota', 'Tanggal', 'Sales', 'Pembeli', 'No WA', 'Status', 'Total Tagihan', 'Total Profit Bersih']);
        $st = $pdo->prepare("
            SELECT t.no_nota, t.tanggal_transaksi, u.nama_lengkap, t.nama_pembeli, t.no_wa_pembeli, t.status_transaksi, t.total_tagihan,
                   COALESCE((SELECT SUM(d.subtotal_profit) FROM detail_transaksi d WHERE d.id_transaksi = t.id_transaksi), 0) AS total_profit
            FROM transaksi t JOIN users u ON u.id_user = t.id_user
            WHERE $dateCond AND t.status_transaksi != 'batal'
            ORDER BY t.tanggal_transaksi ASC
        ");
    } else {
        fputcsv($out, ['No Nota', 'Tanggal', 'Sales', 'Pembeli', 'No WA', 'Status', 'Total Tagihan']);
        $st = $pdo->prepare("
            SELECT t.no_nota, t.tanggal_transaksi, u.nama_lengkap, t.nama_pembeli, t.no_wa_pembeli, t.status_transaksi, t.total_tagihan
            FROM transaksi t JOIN users u ON u.id_user = t.id_user
            WHERE $dateCond AND t.status_transaksi != 'batal'
            ORDER BY t.tanggal_transaksi ASC
        ");
    }
    $st->execute([$dateParam]);
    while ($row = $st->fetch(PDO::FETCH_NUM)) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

// Ringkasan omset periode
$sumStmt = $pdo->prepare("
    SELECT COUNT(*) AS jml_tx, COALESCE(SUM(total_tagihan), 0) AS total_omset
    FROM transaksi t
    WHERE $dateCond AND t.status_transaksi != 'batal'
");
$sumStmt->execute([$dateParam]);
$summary = $sumStmt->fetch();

// Uang masuk per metode pembayaran (periode terpilih)
$payCond = $mode === 'bulanan'
    ? 'SUBSTR(p.waktu_bayar, 1, 7) = ?'
    : 'SUBSTR(p.waktu_bayar, 1, 10) = ?';
$pmStmt = $pdo->prepare("
    SELECT p.metode_bayar, COALESCE(SUM(p.nominal_bayar), 0) AS total, COUNT(*) AS cnt
    FROM pembayaran p
    JOIN transaksi t ON t.id_transaksi = p.id_transaksi
    WHERE $payCond AND t.status_transaksi != 'batal'
    GROUP BY p.metode_bayar
");
$pmStmt->execute([$dateParam]);
$pmMap = [];
$totalMasuk = 0;
foreach ($pmStmt->fetchAll() as $row) {
    $pmMap[$row['metode_bayar']] = $row;
    $totalMasuk += (int)$row['total'];
}

// Daftar pembayaran Cash (untuk rekonsiliasi setor bank saat tutup toko)
$cashRows = $pdo->query("
    SELECT p.id_pembayaran, p.nominal_bayar, p.status_setor_bank, p.waktu_bayar,
           t.id_transaksi, t.no_nota, t.nama_pembeli, u.nama_lengkap AS kasir
    FROM pembayaran p
    JOIN transaksi t ON t.id_transaksi = p.id_transaksi
    JOIN users u ON u.id_user = t.id_user
    WHERE p.metode_bayar = 'cash' AND t.status_transaksi != 'batal'
    ORDER BY CASE p.status_setor_bank WHEN 'belum_setor' THEN 0 ELSE 1 END, p.waktu_bayar DESC
    LIMIT 30
")->fetchAll();
$cashPendingCount = count(array_filter($cashRows, fn($c) => $c['status_setor_bank'] === 'belum_setor'));
$cashPendingSum = array_sum(array_map(fn($c) => $c['status_setor_bank'] === 'belum_setor' ? (int)$c['nominal_bayar'] : 0, $cashRows));

// Data Profit & Margin — HANYA DIHITUNG UNTUK OWNER
$profitByCat = [];
$minusItems = [];
$totalModalPeriod = 0;
$totalProfitPeriod = 0;
if ($isOwner) {
    $prStmt = $pdo->prepare("
        SELECT d.kategori_item, COUNT(*) AS jml_baris,
               COALESCE(SUM(d.harga_modal_snapshot * d.qty), 0) AS total_modal,
               COALESCE(SUM(d.harga_jual * d.qty), 0) AS total_jual,
               COALESCE(SUM(d.subtotal_profit), 0) AS total_profit
        FROM detail_transaksi d
        JOIN transaksi t ON t.id_transaksi = d.id_transaksi
        WHERE $dateCond AND t.status_transaksi != 'batal'
        GROUP BY d.kategori_item
        ORDER BY total_profit DESC
    ");
    $prStmt->execute([$dateParam]);
    $profitByCat = $prStmt->fetchAll();
    foreach ($profitByCat as $pc) {
        $totalModalPeriod += (int)$pc['total_modal'];
        $totalProfitPeriod += (int)$pc['total_profit'];
    }

    $minStmt = $pdo->prepare("
        SELECT d.nama_item_snapshot, d.kategori_item, d.qty, d.harga_modal_snapshot, d.harga_jual, d.subtotal_profit,
               t.no_nota, t.id_transaksi, t.tanggal_transaksi
        FROM detail_transaksi d
        JOIN transaksi t ON t.id_transaksi = d.id_transaksi
        WHERE $dateCond AND t.status_transaksi != 'batal' AND d.subtotal_profit < 0
        ORDER BY t.tanggal_transaksi DESC
    ");
    $minStmt->execute([$dateParam]);
    $minusItems = $minStmt->fetchAll();
}

$pageTitle = 'Rekap Penjualan & Tutup Toko';
include __DIR__ . '/includes/header.php';
?>

<div class="card no-print" style="margin-bottom:20px;">
  <div class="card-body">
    <form method="get" action="rekap.php" class="filter-bar" style="margin-bottom:0;justify-content:space-between;">
      <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
        <input type="hidden" name="tab" value="<?= e($tab) ?>">
        <div class="form-group">
          <label class="form-label">Periode Rekap</label>
          <select name="mode" class="form-control" onchange="this.form.submit()">
            <option value="harian" <?= $mode === 'harian' ? 'selected' : '' ?>>Harian</option>
            <option value="bulanan" <?= $mode === 'bulanan' ? 'selected' : '' ?>>Bulanan</option>
          </select>
        </div>
        <?php if ($mode === 'harian'): ?>
        <div class="form-group">
          <label class="form-label">Pilih Tanggal</label>
          <input type="date" name="tgl" class="form-control" value="<?= e($tgl) ?>" onchange="this.form.submit()">
        </div>
        <?php else: ?>
        <div class="form-group">
          <label class="form-label">Pilih Bulan</label>
          <input type="month" name="bln" class="form-control" value="<?= e($bln) ?>" onchange="this.form.submit()">
        </div>
        <?php endif; ?>
        <button type="submit" class="btn btn-navy">Tampilkan</button>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a href="rekap.php?<?= http_build_query(['mode'=>$mode,'tgl'=>$tgl,'bln'=>$bln,'export'=>'csv']) ?>" class="btn btn-outline btn-sm">Export CSV</a>
        <button type="button" class="btn btn-navy btn-sm" onclick="window.print()">Cetak Rekap</button>
      </div>
    </form>
  </div>
</div>

<!-- Tabs -->
<div class="tab-pills no-print" style="margin-bottom:18px;">
  <a href="rekap.php?<?= http_build_query(['mode'=>$mode,'tgl'=>$tgl,'bln'=>$bln,'tab'=>'ringkasan']) ?>" class="tab-pill <?= $tab === 'ringkasan' ? 'active' : '' ?>">Ringkasan &amp; Metode Bayar</a>
  <a href="rekap.php?<?= http_build_query(['mode'=>$mode,'tgl'=>$tgl,'bln'=>$bln,'tab'=>'cash']) ?>" class="tab-pill <?= $tab === 'cash' ? 'active' : '' ?>">
    Rekonsiliasi Cash Bank <?= $cashPendingCount > 0 ? "($cashPendingCount)" : '' ?>
  </a>
  <?php if ($isOwner): ?>
  <a href="rekap.php?<?= http_build_query(['mode'=>$mode,'tgl'=>$tgl,'bln'=>$bln,'tab'=>'profit']) ?>" class="tab-pill <?= $tab === 'profit' ? 'active' : '' ?>">
    Laporan Profit Bersih (Owner)
  </a>
  <?php endif; ?>
</div>

<!-- KPI Summary Bar -->
<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Total Omset (<?= e($dateParam) ?>)</div>
    <div class="kpi-value"><?= format_rp($summary['total_omset']) ?></div>
    <div class="kpi-meta"><?= (int)$summary['jml_tx'] ?> transaksi aktif</div>
  </div>
  <div class="kpi-card emerald">
    <div class="kpi-label">Uang Masuk Tercatat</div>
    <div class="kpi-value"><?= format_rp($totalMasuk) ?></div>
    <div class="kpi-meta">Termasuk DP &amp; pelunasan</div>
  </div>
  <div class="kpi-card amber">
    <div class="kpi-label">Cash Belum Setor Bank</div>
    <div class="kpi-value text-amber"><?= format_rp($cashPendingSum) ?></div>
    <div class="kpi-meta"><?= $cashPendingCount ?> pembayaran tunai menunggu setor</div>
  </div>
  <?php if ($isOwner): ?>
  <div class="kpi-card emerald">
    <div class="kpi-label">Profit Bersih (Owner)</div>
    <div class="kpi-value text-emerald"><?= format_rp($totalProfitPeriod) ?></div>
    <?php $mg = ((int)$summary['total_omset'] > 0) ? round(($totalProfitPeriod / (int)$summary['total_omset']) * 100, 2) : 0; ?>
    <div class="kpi-meta">Margin <?= $mg ?>% • Modal <?= format_rp($totalModalPeriod) ?></div>
  </div>
  <?php else: ?>
  <div class="kpi-card">
    <div class="kpi-label">Mode Akses</div>
    <div class="kpi-value" style="font-size:18px;margin-top:4px;">Kasir / Staf</div>
    <div class="kpi-meta">Modal &amp; profit disembunyikan (RBAC)</div>
  </div>
  <?php endif; ?>
</div>

<?php if ($tab === 'ringkasan'): ?>
<div class="card">
  <div class="card-header">
    <div>
      <div class="card-title">Rincian Tutup Toko per Metode Pembayaran</div>
      <div class="card-subtitle">Mempermudah pencocokan mutasi rekening BCA, Mandiri, EDC Debit/Kredit, dan Cash setor bank</div>
    </div>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Metode Pembayaran</th>
          <th class="text-center">Jumlah Bayar</th>
          <th class="text-right">Total Nominal</th>
          <th class="text-right">Persentase</th>
          <th>Keterangan</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach (get_payment_labels() as $key => $label):
          $val = (int) ($pmMap[$key]['total'] ?? 0);
          $cnt = (int) ($pmMap[$key]['cnt'] ?? 0);
          $pct = $totalMasuk > 0 ? round(($val / $totalMasuk) * 100, 1) : 0;
        ?>
        <tr>
          <td class="fw-700"><?= e($label) ?></td>
          <td class="text-center"><?= $cnt ?>x</td>
          <td class="text-right fw-700 num"><?= format_rp($val) ?></td>
          <td class="text-right num"><?= $pct ?>%</td>
          <td class="text-sm text-muted">
            <?= $key === 'cash' ? 'Wajib disetor ke bank saat tutup toko' : 'Masuk langsung ke rekening / settlement EDC' ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php elseif ($tab === 'cash'): ?>
<div class="card">
  <div class="card-header">
    <div>
      <div class="card-title">Rekonsiliasi Uang Tunai (Cash) ke Bank</div>
      <div class="card-subtitle">Sesuai SOP Avega Pro: uang tunai disetor ke rekening bank agar keamanan kas terjaga</div>
    </div>
    <?php if ($cashPendingCount > 0): ?>
    <form method="post" action="rekap.php" onsubmit="return confirm('Tandai seluruh Cash belum setor sebagai Sudah Setor Bank?');">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="setor_cash">
      <input type="hidden" name="setor_semua" value="1">
      <input type="hidden" name="mode" value="<?= e($mode) ?>">
      <input type="hidden" name="tgl" value="<?= e($tgl) ?>">
      <input type="hidden" name="bln" value="<?= e($bln) ?>">
      <input type="hidden" name="tab" value="cash">
      <button type="submit" class="btn btn-primary btn-sm">Tandai Semua Sudah Setor</button>
    </form>
    <?php endif; ?>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Nota</th>
          <th>Waktu Bayar</th>
          <th>Pembeli</th>
          <th>Kasir</th>
          <th class="text-right">Nominal Cash</th>
          <th>Status Setor</th>
          <th class="text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$cashRows): ?>
        <tr><td colspan="7" class="text-center text-muted" style="padding:28px;">Belum ada pembayaran tunai (Cash).</td></tr>
        <?php endif; ?>
        <?php foreach ($cashRows as $cr): ?>
        <tr>
          <td><a href="nota.php?id=<?= (int)$cr['id_transaksi'] ?>" class="mono fw-700"><?= e($cr['no_nota']) ?></a></td>
          <td class="text-sm"><?= e(format_tanggal($cr['waktu_bayar'])) ?></td>
          <td><?= e($cr['nama_pembeli']) ?></td>
          <td><?= e($cr['kasir']) ?></td>
          <td class="text-right fw-700 num"><?= format_rp($cr['nominal_bayar']) ?></td>
          <td>
            <?php if ($cr['status_setor_bank'] === 'belum_setor'): ?>
              <span class="badge badge-amber">Belum Setor</span>
            <?php else: ?>
              <span class="badge badge-emerald">Sudah Setor</span>
            <?php endif; ?>
          </td>
          <td class="text-right">
            <?php if ($cr['status_setor_bank'] === 'belum_setor'): ?>
            <form method="post" action="rekap.php" style="display:inline;">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="action" value="setor_cash">
              <input type="hidden" name="id_pembayaran" value="<?= (int)$cr['id_pembayaran'] ?>">
              <input type="hidden" name="mode" value="<?= e($mode) ?>">
              <input type="hidden" name="tgl" value="<?= e($tgl) ?>">
              <input type="hidden" name="bln" value="<?= e($bln) ?>">
              <input type="hidden" name="tab" value="cash">
              <button type="submit" class="btn btn-primary btn-sm">Sudah Setor</button>
            </form>
            <?php else: ?>
              <span class="text-xs text-muted">Selesai</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php elseif ($tab === 'profit' && $isOwner): ?>
<div class="grid-equal">
  <div class="card">
    <div class="card-header">
      <div>
        <div class="card-title">Profit Bersih per Kategori Item</div>
        <div class="card-subtitle">Termasuk beban modal item Bonus Free (Rp0)</div>
      </div>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Kategori</th>
            <th class="text-center">Baris</th>
            <th class="text-right">Total Modal</th>
            <th class="text-right">Total Jual</th>
            <th class="text-right">Profit</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$profitByCat): ?>
          <tr><td colspan="5" class="text-center text-muted" style="padding:24px;">Belum ada data pada periode ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($profitByCat as $pc): ?>
          <tr>
            <td class="fw-600"><?= e(get_category_label($pc['kategori_item'])) ?></td>
            <td class="text-center"><?= (int)$pc['jml_baris'] ?></td>
            <td class="text-right num"><?= format_rp($pc['total_modal']) ?></td>
            <td class="text-right num"><?= format_rp($pc['total_jual']) ?></td>
            <td class="text-right fw-700 num <?= (int)$pc['total_profit'] < 0 ? 'text-rose' : 'text-emerald' ?>">
              <?= format_rp($pc['total_profit']) ?>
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
        <div class="card-title">Item Margin Minus (Bonus Free / Rugi)</div>
        <div class="card-subtitle">Transparan memantau beban bonus agar profit laporan tidak bias</div>
      </div>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Nota</th>
            <th>Item</th>
            <th class="text-right">Modal</th>
            <th class="text-right">Profit</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$minusItems): ?>
          <tr><td colspan="4" class="text-center text-muted" style="padding:24px;">Tidak ada item bermargin minus pada periode ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($minusItems as $mi): ?>
          <tr>
            <td><a href="nota.php?id=<?= (int)$mi['id_transaksi'] ?>" class="mono fw-700"><?= e($mi['no_nota']) ?></a></td>
            <td>
              <div class="fw-600"><?= e($mi['nama_item_snapshot']) ?></div>
              <div class="text-xs text-muted"><?= e(get_category_label($mi['kategori_item'])) ?></div>
            </td>
            <td class="text-right num"><?= format_rp($mi['harga_modal_snapshot']) ?></td>
            <td class="text-right fw-700 num text-rose"><?= format_rp($mi['subtotal_profit']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>

