<?php
require_once __DIR__ . '/config/database.php';
require_login();

$pdo = get_db();
$isOwner = is_owner();
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$no = trim($_GET['no'] ?? '');
$mode = ($_GET['mode'] ?? 'nota') === 'serah_terima' ? 'serah_terima' : 'nota';

if ($id > 0) {
    $stmt = $pdo->prepare('
        SELECT t.*, u.nama_lengkap AS nama_kasir
        FROM transaksi t
        JOIN users u ON u.id_user = t.id_user
        WHERE t.id_transaksi = ? LIMIT 1
    ');
    $stmt->execute([$id]);
} elseif ($no !== '') {
    $stmt = $pdo->prepare('
        SELECT t.*, u.nama_lengkap AS nama_kasir
        FROM transaksi t
        JOIN users u ON u.id_user = t.id_user
        WHERE t.no_nota = ? LIMIT 1
    ');
    $stmt->execute([$no]);
} else {
    header('Location: riwayat.php');
    exit;
}

$tx = $stmt->fetch();
if (!$tx) {
    set_flash('error', 'Nota transaksi tidak ditemukan.');
    header('Location: riwayat.php');
    exit;
}

// RBAC ketat pada query detail_transaksi
$dtCols = 'id_detail, id_produk, kategori_item, nama_item_snapshot, imei_sn_snapshot, qty, harga_jual';
if ($isOwner) {
    $dtCols .= ', harga_modal_snapshot, subtotal_profit';
}
$dtStmt = $pdo->prepare("SELECT $dtCols FROM detail_transaksi WHERE id_transaksi = ? ORDER BY id_detail ASC");
$dtStmt->execute([$tx['id_transaksi']]);
$details = $dtStmt->fetchAll();

$pbStmt = $pdo->prepare('SELECT * FROM pembayaran WHERE id_transaksi = ? ORDER BY id_pembayaran ASC');
$pbStmt->execute([$tx['id_transaksi']]);
$payments = $pbStmt->fetchAll();

$totalPaid = array_sum(array_map(fn($p) => (int)$p['nominal_bayar'], $payments));
$sisaTagihan = max(0, (int)$tx['total_tagihan'] - $totalPaid);
$totalProfitOwner = $isOwner ? array_sum(array_map(fn($d) => (int)$d['subtotal_profit'], $details)) : null;

// Susun teks WhatsApp Nota Digital otomatis
$waLines = [
    '*AVEGA PRO — MOBILE SOLUTION*',
    STORE_ADDRESS,
    'Telp/WA: ' . STORE_PHONE,
    '--------------------------------',
    'NOTA No.: *' . $tx['no_nota'] . '*',
    'Tanggal : ' . format_tanggal($tx['tanggal_transaksi']) . ' WIB',
    'Kasir   : ' . $tx['nama_kasir'],
    'Pembeli : ' . $tx['nama_pembeli'],
    'Status  : ' . strtoupper(get_tx_status_label($tx['status_transaksi'])),
    '--------------------------------',
    '*Rincian Barang / Layanan:*',
];
foreach ($details as $d) {
    $sub = (int)$d['harga_jual'] * (int)$d['qty'];
    $waLines[] = '• ' . $d['qty'] . 'x ' . $d['nama_item_snapshot'] . ' — ' . ($d['kategori_item'] === 'bonus_free' ? 'Rp0 (Bonus)' : format_rp($sub));
    if (!empty($d['imei_sn_snapshot'])) {
        $waLines[] = '  IMEI/SN: ' . $d['imei_sn_snapshot'];
    }
}
$waLines[] = '--------------------------------';
$waLines[] = '*TOTAL TAGIHAN: ' . format_rp($tx['total_tagihan']) . '*';
foreach ($payments as $p) {
    $waLines[] = 'Bayar (' . get_payment_label($p['metode_bayar']) . '): ' . format_rp($p['nominal_bayar']);
}
if ($sisaTagihan > 0 && $tx['status_transaksi'] === 'booking_dp') {
    $waLines[] = '*Sisa Tagihan: ' . format_rp($sisaTagihan) . '*';
}
$waLines[] = '--------------------------------';
$waLines[] = '*Ketentuan Garansi:*';
$waLines[] = $tx['catatan_garansi'];
$waLines[] = '';
$waLines[] = 'Terima kasih telah berbelanja di Avega Pro (' . STORE_SOCIAL . '). Simpan nota digital ini untuk keperluan klaim garansi.';

$waPhone = normalize_wa($tx['no_wa_pembeli']);
$waUrl = 'https://wa.me/' . $waPhone . '?text=' . rawurlencode(implode("\n", $waLines));

$paySummaryLabel = count($payments) > 0
    ? implode(' + ', array_map(fn($p) => get_payment_label($p['metode_bayar']), $payments))
    : '-';

$pageTitle = ($mode === 'serah_terima' ? 'Surat Serah Terima ' : 'Nota Digital ') . $tx['no_nota'];
include __DIR__ . '/includes/header.php';
?>

<div class="receipt-toolbar no-print">
  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
    <a href="riwayat.php" class="btn btn-outline btn-sm">&larr; Riwayat</a>
    <a href="nota.php?id=<?= (int)$tx['id_transaksi'] ?>&mode=nota" class="btn <?= $mode === 'nota' ? 'btn-navy' : 'btn-outline' ?> btn-sm">Nota Digital</a>
    <a href="nota.php?id=<?= (int)$tx['id_transaksi'] ?>&mode=serah_terima" class="btn <?= $mode === 'serah_terima' ? 'btn-navy' : 'btn-outline' ?> btn-sm">Surat Serah Terima</a>
    <a href="pos.php" class="btn btn-outline btn-sm">+ Transaksi Baru</a>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap;">
    <button type="button" class="btn btn-navy btn-sm" onclick="window.print()">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
      Cetak Nota
    </button>
    <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
      Unduh PDF
    </button>
    <a href="<?= e($waUrl) ?>" target="_blank" rel="noopener" class="btn btn-primary btn-sm">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
      Kirim WhatsApp
    </a>
  </div>
</div>

<!-- Kertas Nota Digital / Surat Serah Terima -->
<article class="receipt-paper">
  <div class="receipt-header">
    <div class="receipt-brand-row">
      <div class="brand-mark" style="width:40px;height:40px;font-size:21px;">A</div>
      <h1><?= e(STORE_NAME) ?></h1>
    </div>
    <div class="receipt-sub"><?= e(STORE_SUBTITLE) ?> • <?= e(STORE_TAGLINE) ?></div>
    <div class="receipt-contact">
      <?= e(STORE_ADDRESS) ?><br>
      Telp. <?= e(STORE_PHONE) ?> | IG: <?= e(STORE_SOCIAL) ?>
    </div>
  </div>

  <div class="receipt-body">
    <?php if ($tx['status_transaksi'] === 'batal'): ?>
    <div class="alert alert-error" style="justify-content:center;font-weight:800;letter-spacing:0.06em;">
      TRANSAKSI INI TELAH DIBATALKAN (VOID)
    </div>
    <?php endif; ?>

    <div style="text-align:center;margin-bottom:16px;">
      <span class="badge <?= $mode === 'serah_terima' ? 'badge-navy' : 'badge-emerald' ?>" style="font-size:12px;padding:5px 14px;">
        <?= $mode === 'serah_terima' ? 'SURAT SERAH TERIMA BARANG' : 'NOTA PENJUALAN DIGITAL (E-RECEIPT)' ?>
      </span>
    </div>

    <div class="receipt-meta-grid">
      <div class="receipt-meta-block">
        <strong>Nomor Nota / Invoice</strong>
        <div class="val mono" style="color:var(--navy-900);"><?= e($tx['no_nota']) ?></div>
        <div class="text-xs text-muted" style="margin-top:2px;">Tanggal: <?= e(format_tanggal($tx['tanggal_transaksi'])) ?> WIB</div>
        <div class="text-xs text-muted">Sales / Kasir: <?= e($tx['nama_kasir']) ?></div>
      </div>
      <div class="receipt-meta-block" style="text-align:right;">
        <strong>Kepada Yth.</strong>
        <div class="val"><?= e($tx['nama_pembeli']) ?></div>
        <div class="text-xs text-muted mono" style="margin-top:2px;">WA: <?= e($tx['no_wa_pembeli']) ?></div>
        <div class="text-xs" style="margin-top:4px;">
          Status:
          <strong style="color:<?= $tx['status_transaksi'] === 'lunas' ? 'var(--emerald-700)' : ($tx['status_transaksi'] === 'batal' ? 'var(--rose-700)' : 'var(--amber-700)') ?>;">
            <?= e(strtoupper(get_tx_status_label($tx['status_transaksi']))) ?>
          </strong>
        </div>
      </div>
    </div>

    <table class="receipt-table">
      <thead>
        <tr>
          <th style="width:46px;text-align:center;">Qty</th>
          <th>Nama Barang / Layanan &amp; IMEI/SN</th>
          <?php if ($mode === 'nota'): ?>
          <th class="text-right" style="width:130px;">Harga Satuan</th>
          <th class="text-right" style="width:140px;">Jumlah</th>
          <?php else: ?>
          <th style="width:140px;">Kategori</th>
          <th style="width:120px;text-align:center;">Kondisi Cek</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($details as $d): ?>
          <?php $sub = (int)$d['harga_jual'] * (int)$d['qty']; ?>
        <tr>
          <td class="text-center fw-700"><?= (int)$d['qty'] ?></td>
          <td>
            <div class="fw-600" style="color:var(--slate-900);"><?= e($d['nama_item_snapshot']) ?></div>
            <?php if (!empty($d['imei_sn_snapshot'])): ?>
            <div class="text-xs mono text-muted">IMEI/SN: <?= e($d['imei_sn_snapshot']) ?></div>
            <?php endif; ?>
            <?php if ($d['kategori_item'] === 'bonus_free'): ?>
            <span class="badge badge-emerald" style="margin-top:3px;">Bonus Gratis</span>
            <?php endif; ?>
          </td>
          <?php if ($mode === 'nota'): ?>
          <td class="text-right num"><?= $d['kategori_item'] === 'bonus_free' ? 'Rp0' : format_rp($d['harga_jual']) ?></td>
          <td class="text-right fw-700 num"><?= $d['kategori_item'] === 'bonus_free' ? 'Rp0' : format_rp($sub) ?></td>
          <?php else: ?>
          <td><span class="badge badge-navy"><?= e(get_category_label($d['kategori_item'])) ?></span></td>
          <td class="text-center text-xs text-muted">[ &check; ] Baik &amp; Lengkap</td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <?php if ($mode === 'nota'): ?>
    <div class="receipt-totals">
      <div class="receipt-total-line">
        <span class="text-muted">Metode Pembayaran</span>
        <strong><?= e($paySummaryLabel) ?> (<?= e(strtoupper(get_tx_status_label($tx['status_transaksi']))) ?>)</strong>
      </div>
      <?php foreach ($payments as $p): ?>
      <div class="receipt-total-line text-sm">
        <span class="text-muted">&bull; <?= e(get_payment_label($p['metode_bayar'])) ?> <span class="text-xs">(<?= e(format_tanggal($p['waktu_bayar'])) ?>)</span></span>
        <span class="num fw-600"><?= format_rp($p['nominal_bayar']) ?></span>
      </div>
      <?php endforeach; ?>
      <div class="receipt-total-line grand">
        <span>TOTAL</span>
        <span class="num"><?= format_rp($tx['total_tagihan']) ?></span>
      </div>
      <?php if ($tx['status_transaksi'] === 'booking_dp' && $sisaTagihan > 0): ?>
      <div class="receipt-total-line" style="color:var(--amber-700);font-weight:700;margin-top:4px;">
        <span>Total DP Masuk: <?= format_rp($totalPaid) ?></span>
        <span>Sisa Pelunasan: <?= format_rp($sisaTagihan) ?></span>
      </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($tx['catatan_tambahan'])): ?>
    <div style="background:var(--slate-50);border:1px solid var(--border);border-radius:8px;padding:10px 14px;font-size:12.5px;margin-bottom:14px;">
      <strong>Catatan Transaksi:</strong> <?= e($tx['catatan_tambahan']) ?>
    </div>
    <?php endif; ?>

    <div class="receipt-warranty">
      <strong>Keterangan &amp; Ketentuan Garansi Avega Pro:</strong>
      <?= e($tx['catatan_garansi']) ?>
    </div>

    <div class="receipt-sign-grid">
      <div>
        <div class="text-muted"><?= $mode === 'serah_terima' ? 'Yang Menyerahkan (Avega Pro)' : 'Hormat Kami (Kasir / Toko)' ?></div>
        <div class="receipt-sign-space"></div>
        <strong style="color:var(--slate-900);"><?= e($tx['nama_kasir']) ?></strong>
      </div>
      <div>
        <div class="text-muted"><?= $mode === 'serah_terima' ? 'Yang Menerima (Pembeli)' : 'Pembeli / Pelanggan' ?></div>
        <div class="receipt-sign-space"></div>
        <strong style="color:var(--slate-900);"><?= e($tx['nama_pembeli']) ?></strong>
      </div>
    </div>
  </div>

  <div class="receipt-footer-note">
    Nota digital sah diterbitkan oleh Sistem Informasi Kasir Avega Pro • <?= e($tx['no_nota']) ?> • <?= e(STORE_HOURS) ?>
  </div>
</article>

<!-- Ringkasan Audit Modal & Profit — HANYA DIREKDER UNTUK OWNER (RBAC Server-Side) -->
<?php if ($isOwner): ?>
<div class="card no-print" style="max-width:720px;margin:20px auto 0;border-left:4px solid var(--amber-700);">
  <div class="card-header">
    <div>
      <div class="card-title">Ringkasan Modal &amp; Profit (Khusus Owner)</div>
      <div class="card-subtitle">Blok ini tidak pernah ditampilkan atau dikirim ke browser saat login sebagai Kasir</div>
    </div>
    <span class="badge badge-amber">Total Profit: <?= format_rp($totalProfitOwner) ?></span>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Item</th>
          <th class="text-right">Modal Snapshot</th>
          <th class="text-right">Harga Jual</th>
          <th class="text-right">Qty</th>
          <th class="text-right">Profit Bersih</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($details as $d): ?>
        <tr>
          <td><?= e($d['nama_item_snapshot']) ?> <span class="badge badge-slate"><?= e(get_category_label($d['kategori_item'])) ?></span></td>
          <td class="text-right num"><?= format_rp($d['harga_modal_snapshot']) ?></td>
          <td class="text-right num"><?= format_rp($d['harga_jual']) ?></td>
          <td class="text-right"><?= (int)$d['qty'] ?></td>
          <td class="text-right fw-700 num <?= (int)$d['subtotal_profit'] < 0 ? 'text-rose' : 'text-emerald' ?>">
            <?= format_rp($d['subtotal_profit']) ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>

