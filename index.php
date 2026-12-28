<?php
require_once __DIR__ . '/config/database.php';
require_login();

$pdo = get_db();
$isOwner = is_owner();
$today = date('Y-m-d');
$thisMonth = date('Y-m');

// KPI Hari Ini (query RBAC: profit hanya dihitung/diambil bila Owner)
$stmtToday = $pdo->prepare("
    SELECT COUNT(*) AS jml_tx, COALESCE(SUM(total_tagihan), 0) AS omset
    FROM transaksi
    WHERE SUBSTR(tanggal_transaksi, 1, 10) = ? AND status_transaksi != 'batal'
");
$stmtToday->execute([$today]);
$kpiToday = $stmtToday->fetch();

$stmtMonth = $pdo->prepare("
    SELECT COUNT(*) AS jml_tx, COALESCE(SUM(total_tagihan), 0) AS omset
    FROM transaksi
    WHERE SUBSTR(tanggal_transaksi, 1, 7) = ? AND status_transaksi != 'batal'
");
$stmtMonth->execute([$thisMonth]);
$kpiMonth = $stmtMonth->fetch();

$profitToday = null;
$profitMonth = null;
$bonusMinusMonth = 0;
if ($isOwner) {
    $pToday = $pdo->prepare("
        SELECT COALESCE(SUM(d.subtotal_profit), 0)
        FROM detail_transaksi d
        JOIN transaksi t ON t.id_transaksi = d.id_transaksi
        WHERE SUBSTR(t.tanggal_transaksi, 1, 10) = ? AND t.status_transaksi != 'batal'
    ");
    $pToday->execute([$today]);
    $profitToday = (int) $pToday->fetchColumn();

    $pMonth = $pdo->prepare("
        SELECT COALESCE(SUM(d.subtotal_profit), 0)
        FROM detail_transaksi d
        JOIN transaksi t ON t.id_transaksi = d.id_transaksi
        WHERE SUBSTR(t.tanggal_transaksi, 1, 7) = ? AND t.status_transaksi != 'batal'
    ");
    $pMonth->execute([$thisMonth]);
    $profitMonth = (int) $pMonth->fetchColumn();

    $bm = $pdo->prepare("
        SELECT COALESCE(SUM(d.subtotal_profit), 0)
        FROM detail_transaksi d
        JOIN transaksi t ON t.id_transaksi = d.id_transaksi
        WHERE SUBSTR(t.tanggal_transaksi, 1, 7) = ? AND t.status_transaksi != 'batal' AND d.subtotal_profit < 0
    ");
    $bm->execute([$thisMonth]);
    $bonusMinusMonth = (int) $bm->fetchColumn();
}

// Cash belum setor ke bank (semua transaksi aktif)
$cashBelumSetor = (int) $pdo->query("
    SELECT COALESCE(SUM(p.nominal_bayar), 0)
    FROM pembayaran p
    JOIN transaksi t ON t.id_transaksi = p.id_transaksi
    WHERE p.metode_bayar = 'cash' AND p.status_setor_bank = 'belum_setor' AND t.status_transaksi != 'batal'
")->fetchColumn();

// Stok unit HP/Gadget
$stokStats = $pdo->query("
    SELECT status_stok, COUNT(*) AS jml
    FROM produk_stok
    WHERE kategori_produk IN ('hp_new', 'hp_second')
    GROUP BY status_stok
")->fetchAll(PDO::FETCH_KEY_PAIR);
$readyUnits = (int) ($stokStats['ready'] ?? 0);
$bookedUnits = (int) ($stokStats['booked'] ?? 0);
$soldUnits = (int) ($stokStats['sold'] ?? 0);

// Booking / DP menunggu pelunasan
$pendingDp = (int) $pdo->query("SELECT COUNT(*) FROM transaksi WHERE status_transaksi = 'booking_dp'")->fetchColumn();

// Distribusi metode bayar bulan ini
$payStmt = $pdo->prepare("
    SELECT p.metode_bayar, COALESCE(SUM(p.nominal_bayar), 0) AS total
    FROM pembayaran p
    JOIN transaksi t ON t.id_transaksi = p.id_transaksi
    WHERE SUBSTR(t.tanggal_transaksi, 1, 7) = ? AND t.status_transaksi != 'batal'
    GROUP BY p.metode_bayar
    ORDER BY total DESC
");
$payStmt->execute([$thisMonth]);
$payRows = $payStmt->fetchAll();
$payTotalAll = array_sum(array_column($payRows, 'total'));

// Transaksi terbaru (tanpa kolom profit bila Kasir!)
if ($isOwner) {
    $recentTx = $pdo->query("
        SELECT t.id_transaksi, t.no_nota, t.tanggal_transaksi, t.nama_pembeli, t.no_wa_pembeli,
               t.status_transaksi, t.total_tagihan, u.nama_lengkap AS kasir,
               COALESCE((SELECT SUM(d.subtotal_profit) FROM detail_transaksi d WHERE d.id_transaksi = t.id_transaksi), 0) AS total_profit
        FROM transaksi t
        JOIN users u ON u.id_user = t.id_user
        ORDER BY t.tanggal_transaksi DESC, t.id_transaksi DESC
        LIMIT 8
    ")->fetchAll();
} else {
    $recentTx = $pdo->query("
        SELECT t.id_transaksi, t.no_nota, t.tanggal_transaksi, t.nama_pembeli, t.no_wa_pembeli,
               t.status_transaksi, t.total_tagihan, u.nama_lengkap AS kasir
        FROM transaksi t
        JOIN users u ON u.id_user = t.id_user
        ORDER BY t.tanggal_transaksi DESC, t.id_transaksi DESC
        LIMIT 8
    ")->fetchAll();
}

$pageTitle = 'Dashboard';
include __DIR__ . '/includes/header.php';
?>

<div style="display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:20px;">
  <div>
    <h2 style="font-size:21px;color:var(--navy-950);">Halo, <?= e(current_user()['nama_lengkap']) ?></h2>
    <p class="text-sm text-muted">
      Ringkasan operasional <strong>Avega Pro ITC Fatmawati</strong> — <?= e(format_tanggal(date('Y-m-d H:i:s'))) ?> WIB
      <?php if (!$isOwner): ?>
        • <span class="text-xs fw-600">Mode Kasir: harga modal &amp; profit tersembunyi</span>
      <?php endif; ?>
    </p>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap;">
    <a href="pos.php" class="btn btn-primary">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      Transaksi Kasir Baru
    </a>
    <a href="rekap.php" class="btn btn-outline">
      Rekap Tutup Toko
    </a>
  </div>
</div>

<!-- KPI Cards -->
<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-top">
      <span class="kpi-label">Omset Hari Ini</span>
      <div class="kpi-icon">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
      </div>
    </div>
    <div class="kpi-value"><?= format_rp($kpiToday['omset']) ?></div>
    <div class="kpi-meta"><?= (int)$kpiToday['jml_tx'] ?> transaksi aktif • Bulan ini <?= format_rp($kpiMonth['omset']) ?></div>
  </div>

  <?php if ($isOwner): ?>
  <div class="kpi-card emerald">
    <div class="kpi-top">
      <span class="kpi-label">Profit Bersih Hari Ini</span>
      <div class="kpi-icon">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
      </div>
    </div>
    <div class="kpi-value text-emerald"><?= format_rp($profitToday) ?></div>
    <?php
      $marginMonth = ($kpiMonth['omset'] > 0) ? round(($profitMonth / $kpiMonth['omset']) * 100, 2) : 0;
    ?>
    <div class="kpi-meta">Bulan ini <?= format_rp($profitMonth) ?> (margin <?= $marginMonth ?>%)</div>
  </div>
  <?php else: ?>
  <div class="kpi-card emerald">
    <div class="kpi-top">
      <span class="kpi-label">Transaksi Bulan Ini</span>
      <div class="kpi-icon">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
      </div>
    </div>
    <div class="kpi-value"><?= (int)$kpiMonth['jml_tx'] ?> Nota</div>
    <div class="kpi-meta">Total omset <?= format_rp($kpiMonth['omset']) ?></div>
  </div>
  <?php endif; ?>

  <div class="kpi-card amber">
    <div class="kpi-top">
      <span class="kpi-label">Cash Belum Setor Bank</span>
      <div class="kpi-icon">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/></svg>
      </div>
    </div>
    <div class="kpi-value text-amber"><?= format_rp($cashBelumSetor) ?></div>
    <div class="kpi-meta">Segera konfirmasi setor saat tutup toko</div>
  </div>

  <div class="kpi-card rose">
    <div class="kpi-top">
      <span class="kpi-label">Stok Unit Gadget</span>
      <div class="kpi-icon">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
      </div>
    </div>
    <div class="kpi-value"><?= $readyUnits ?> Ready</div>
    <div class="kpi-meta"><?= $bookedUnits ?> Booked (<?= $pendingDp ?> DP aktif) • <?= $soldUnits ?> Terjual</div>
  </div>
</div>

<div class="grid-2">
  <!-- Transaksi Terbaru -->
  <div class="card">
    <div class="card-header">
      <div>
        <div class="card-title">Transaksi Terbaru</div>
        <div class="card-subtitle">Terhubung otomatis ke Nota Digital &amp; Inventaris</div>
      </div>
      <a href="riwayat.php" class="btn btn-outline btn-sm">Lihat Semua</a>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>No. Nota</th>
            <th>Pembeli &amp; WA</th>
            <th>Status</th>
            <th class="text-right">Total</th>
            <?php if ($isOwner): ?>
            <th class="text-right">Profit</th>
            <?php endif; ?>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$recentTx): ?>
          <tr><td colspan="<?= $isOwner ? 6 : 5 ?>" class="text-center text-muted">Belum ada transaksi.</td></tr>
          <?php endif; ?>
          <?php foreach ($recentTx as $tx): ?>
            <?php
              $stBadge = match ($tx['status_transaksi']) {
                'lunas'      => 'badge-emerald',
                'booking_dp' => 'badge-amber',
                'trade_in'   => 'badge-navy',
                'batal'      => 'badge-rose',
                default      => 'badge-slate',
              };
            ?>
          <tr>
            <td>
              <div class="mono fw-700" style="color:var(--navy-900);"><?= e($tx['no_nota']) ?></div>
              <div class="text-xs text-muted"><?= e(format_tanggal($tx['tanggal_transaksi'])) ?> • <?= e($tx['kasir']) ?></div>
            </td>
            <td>
              <div class="fw-600"><?= e($tx['nama_pembeli']) ?></div>
              <div class="text-xs text-muted mono"><?= e($tx['no_wa_pembeli']) ?></div>
            </td>
            <td><span class="badge <?= $stBadge ?>"><?= e(get_tx_status_label($tx['status_transaksi'])) ?></span></td>
            <td class="text-right fw-700 num"><?= format_rp($tx['total_tagihan']) ?></td>
            <?php if ($isOwner): ?>
            <td class="text-right fw-600 num <?= (int)$tx['total_profit'] < 0 ? 'text-rose' : 'text-emerald' ?>">
              <?= format_rp($tx['total_profit']) ?>
            </td>
            <?php endif; ?>
            <td class="text-right">
              <a href="nota.php?id=<?= (int)$tx['id_transaksi'] ?>" class="btn btn-outline btn-sm">Nota</a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Sidebar Panel: Metode Pembayaran & Info -->
  <div style="display:flex;flex-direction:column;gap:20px;">
    <div class="card">
      <div class="card-header">
        <div>
          <div class="card-title">Distribusi Metode Pembayaran</div>
          <div class="card-subtitle">Periode <?= date('F Y') ?> (uang masuk tercatat)</div>
        </div>
      </div>
      <div class="card-body">
        <?php if (!$payRows): ?>
          <p class="text-sm text-muted">Belum ada pembayaran bulan ini.</p>
        <?php else: ?>
        <div class="bar-list">
          <?php
            $colorMap = [
              'transfer_bca'     => '',
              'transfer_mandiri' => 'blue',
              'cash'             => 'amber',
              'debit'            => 'emerald',
              'kredit'           => 'slate',
            ];
            foreach ($payRows as $pr):
              $pct = $payTotalAll > 0 ? round(($pr['total'] / $payTotalAll) * 100, 1) : 0;
              $cls = $colorMap[$pr['metode_bayar']] ?? '';
          ?>
          <div>
            <div class="bar-item-head">
              <span class="fw-600"><?= e(get_payment_label($pr['metode_bayar'])) ?> <span class="text-muted text-xs">(<?= $pct ?>%)</span></span>
              <span class="fw-700 num"><?= format_rp($pr['total']) ?></span>
            </div>
            <div class="bar-track">
              <div class="bar-fill <?= $cls ?>" style="width: <?= max(2, $pct) ?>%;"></div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($isOwner): ?>
    <div class="card" style="border-left:4px solid var(--amber-700);">
      <div class="card-body">
        <div class="text-xs fw-700 text-amber" style="text-transform:uppercase;letter-spacing:0.05em;">Pengawasan Owner (Andi C Akbar)</div>
        <h3 style="font-size:15px;margin-top:4px;">Dampak Biaya Bonus Free Bulan Ini</h3>
        <p class="text-sm text-muted" style="margin-top:4px;">
          Item bonus gratis (<em>Rp0</em> ke pembeli) otomatis dihitung sebagai beban modal agar profit bersih akurat:
          <strong class="text-rose num"><?= format_rp($bonusMinusMonth) ?></strong>
        </p>
        <div style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;">
          <a href="rekap.php?tab=profit" class="btn btn-amber btn-sm">Lihat Laporan Profit</a>
          <a href="inventaris.php" class="btn btn-outline btn-sm">Kelola Harga Modal</a>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <div class="card">
      <div class="card-body">
        <div class="text-xs fw-700 text-muted" style="text-transform:uppercase;letter-spacing:0.05em;margin-bottom:6px;">Quick Search Transaksi / IMEI</div>
        <form action="riwayat.php" method="get" style="display:flex;gap:8px;">
          <input type="text" name="q" class="form-control" placeholder="Ketik no. nota, IMEI, atau nama..." required>
          <button type="submit" class="btn btn-navy">Cari</button>
        </form>
        <div class="text-xs text-muted" style="margin-top:8px;">
          Database aktif: <strong class="mono"><?= e(strtoupper(db_driver())) ?></strong> •
          <?= $pendingDp > 0 ? '<a href="riwayat.php?status=booking_dp" class="fw-600 text-amber">' . $pendingDp . ' Booking/DP perlu pelunasan</a>' : 'Tidak ada DP tertunda' ?>
        </div>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

