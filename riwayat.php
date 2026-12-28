<?php
require_once __DIR__ . '/config/database.php';
require_login();

$pdo = get_db();
$isOwner = is_owner();

// Tangani aksi POST: Pelunasan DP atau Batalkan (Khusus Owner)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: riwayat.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    $idTx = (int) ($_POST['id_transaksi'] ?? 0);

    if ($action === 'lunasi_dp' && $idTx > 0) {
        $metode = $_POST['metode_bayar'] ?? 'transfer_bca';
        if (!in_array($metode, ['cash', 'transfer_bca', 'transfer_mandiri', 'debit', 'kredit'], true)) {
            $metode = 'transfer_bca';
        }
        try {
            $pdo->beginTransaction();
            $txRow = $pdo->prepare('SELECT * FROM transaksi WHERE id_transaksi = ? LIMIT 1');
            $txRow->execute([$idTx]);
            $tx = $txRow->fetch();
            if (!$tx || $tx['status_transaksi'] !== 'booking_dp') {
                throw new RuntimeException('Transaksi tidak dalam status Booking / DP.');
            }
            $paidStmt = $pdo->prepare('SELECT COALESCE(SUM(nominal_bayar), 0) FROM pembayaran WHERE id_transaksi = ?');
            $paidStmt->execute([$idTx]);
            $alreadyPaid = (int) $paidStmt->fetchColumn();
            $sisa = max(0, (int)$tx['total_tagihan'] - $alreadyPaid);

            if ($sisa > 0) {
                $statusSetor = $metode === 'cash' ? 'belum_setor' : 'rekening';
                $pdo->prepare('INSERT INTO pembayaran (id_transaksi, metode_bayar, nominal_bayar, status_setor_bank, waktu_bayar) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$idTx, $metode, $sisa, $statusSetor, date('Y-m-d H:i:s')]);
            }
            $pdo->prepare("UPDATE transaksi SET status_transaksi = 'lunas', total_dp = 0 WHERE id_transaksi = ?")
                ->execute([$idTx]);

            // Ubah status unit HP terkait dari booked -> sold
            $unitIds = $pdo->prepare("
                SELECT id_produk FROM detail_transaksi
                WHERE id_transaksi = ? AND id_produk IS NOT NULL AND kategori_item IN ('hp_new', 'hp_second')
            ");
            $unitIds->execute([$idTx]);
            $updUnit = $pdo->prepare("UPDATE produk_stok SET status_stok = 'sold' WHERE id_produk = ?");
            foreach ($unitIds->fetchAll(PDO::FETCH_COLUMN) as $pid) {
                $updUnit->execute([$pid]);
            }
            $pdo->commit();
            set_flash('success', "Pelunasan {$tx['no_nota']} sebesar " . format_rp($sisa) . " berhasil dicatat. Status berubah menjadi Lunas.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('error', $e->getMessage());
        }
        header('Location: riwayat.php');
        exit;
    }

    if ($action === 'batalkan' && $idTx > 0) {
        if (!$isOwner) {
            http_response_code(403);
            set_flash('error', 'Hanya Owner (Andi C Akbar) yang dapat membatalkan transaksi.');
            header('Location: riwayat.php');
            exit;
        }
        try {
            $pdo->beginTransaction();
            $txRow = $pdo->prepare('SELECT * FROM transaksi WHERE id_transaksi = ? LIMIT 1');
            $txRow->execute([$idTx]);
            $tx = $txRow->fetch();
            if (!$tx || $tx['status_transaksi'] === 'batal') {
                throw new RuntimeException('Transaksi tidak ditemukan atau sudah dibatalkan.');
            }
            $pdo->prepare("UPDATE transaksi SET status_transaksi = 'batal' WHERE id_transaksi = ?")
                ->execute([$idTx]);

            // Kembalikan status unit HP ke ready agar bisa dijual kembali
            $unitIds = $pdo->prepare("
                SELECT id_produk FROM detail_transaksi
                WHERE id_transaksi = ? AND id_produk IS NOT NULL AND kategori_item IN ('hp_new', 'hp_second')
            ");
            $unitIds->execute([$idTx]);
            $updUnit = $pdo->prepare("UPDATE produk_stok SET status_stok = 'ready' WHERE id_produk = ?");
            foreach ($unitIds->fetchAll(PDO::FETCH_COLUMN) as $pid) {
                $updUnit->execute([$pid]);
            }
            $pdo->commit();
            set_flash('success', "Transaksi {$tx['no_nota']} dibatalkan dan unit HP terkait dikembalikan menjadi Ready.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('error', $e->getMessage());
        }
        header('Location: riwayat.php');
        exit;
    }
}

// Parameter pencarian & filter
$q = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? 'all');
$dateFrom = trim($_GET['dari'] ?? '');
$dateTo = trim($_GET['sampai'] ?? '');

$where = ['1=1'];
$params = [];

if ($statusFilter !== 'all' && in_array($statusFilter, ['lunas', 'booking_dp', 'trade_in', 'batal'], true)) {
    $where[] = 't.status_transaksi = ?';
    $params[] = $statusFilter;
}
if ($dateFrom !== '') {
    $where[] = 'SUBSTR(t.tanggal_transaksi, 1, 10) >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'SUBSTR(t.tanggal_transaksi, 1, 10) <= ?';
    $params[] = $dateTo;
}
if ($q !== '') {
    $like = '%' . strtolower($q) . '%';
    $where[] = "(
        LOWER(t.no_nota) LIKE ?
        OR LOWER(t.nama_pembeli) LIKE ?
        OR LOWER(t.no_wa_pembeli) LIKE ?
        OR EXISTS (
            SELECT 1 FROM detail_transaksi dx
            WHERE dx.id_transaksi = t.id_transaksi
              AND (LOWER(dx.nama_item_snapshot) LIKE ? OR LOWER(COALESCE(dx.imei_sn_snapshot, '')) LIKE ?)
        )
    )";
    array_push($params, $like, $like, $like, $like, $like);
}

$profitSelect = $isOwner
    ? ", COALESCE((SELECT SUM(d.subtotal_profit) FROM detail_transaksi d WHERE d.id_transaksi = t.id_transaksi), 0) AS total_profit"
    : '';

$gcItems = db_driver() === 'mysql'
    ? "GROUP_CONCAT(d.nama_item_snapshot SEPARATOR ' | ')"
    : "GROUP_CONCAT(d.nama_item_snapshot, ' | ')";
$gcMethods = db_driver() === 'mysql'
    ? "GROUP_CONCAT(p.metode_bayar SEPARATOR ', ')"
    : "GROUP_CONCAT(p.metode_bayar, ', ')";

$sql = "
    SELECT t.id_transaksi, t.no_nota, t.tanggal_transaksi, t.nama_pembeli, t.no_wa_pembeli,
           t.status_transaksi, t.total_tagihan, t.total_dp, u.nama_lengkap AS kasir,
           (SELECT COUNT(*) FROM detail_transaksi d WHERE d.id_transaksi = t.id_transaksi) AS jml_item,
           (SELECT $gcItems FROM detail_transaksi d WHERE d.id_transaksi = t.id_transaksi) AS ringkasan_item,
           (SELECT $gcMethods FROM pembayaran p WHERE p.id_transaksi = t.id_transaksi) AS metode_list,
           COALESCE((SELECT SUM(p.nominal_bayar) FROM pembayaran p WHERE p.id_transaksi = t.id_transaksi), 0) AS total_dibayar
           $profitSelect
    FROM transaksi t
    JOIN users u ON u.id_user = t.id_user
    WHERE " . implode(' AND ', $where) . "
    ORDER BY t.tanggal_transaksi DESC, t.id_transaksi DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$pageTitle = 'Riwayat Transaksi & Nota Digital';
include __DIR__ . '/includes/header.php';
?>

<div class="card">
  <div class="card-header">
    <div>
      <div class="card-title">Daftar Transaksi &amp; Arsip Nota Digital</div>
      <div class="card-subtitle">Cari berdasarkan nomor nota, nama pembeli, nomor WhatsApp, tipe item, maupun IMEI/SN</div>
    </div>
    <a href="pos.php" class="btn btn-primary btn-sm">+ Transaksi Baru</a>
  </div>

  <div class="card-body">
    <form method="get" action="riwayat.php" class="filter-bar">
      <div class="form-group" style="flex:1;min-width:220px;">
        <label class="form-label">Cari Cepat (Multi-Atribut)</label>
        <input type="text" name="q" class="form-control" placeholder="INV-..., nama, WA, iPhone, IMEI..." value="<?= e($q) ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Status</label>
        <select name="status" class="form-control">
          <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Semua Status</option>
          <option value="lunas" <?= $statusFilter === 'lunas' ? 'selected' : '' ?>>Lunas</option>
          <option value="booking_dp" <?= $statusFilter === 'booking_dp' ? 'selected' : '' ?>>Booking / DP</option>
          <option value="trade_in" <?= $statusFilter === 'trade_in' ? 'selected' : '' ?>>Trade-In</option>
          <option value="batal" <?= $statusFilter === 'batal' ? 'selected' : '' ?>>Dibatalkan</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Dari Tanggal</label>
        <input type="date" name="dari" class="form-control" value="<?= e($dateFrom) ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Sampai</label>
        <input type="date" name="sampai" class="form-control" value="<?= e($dateTo) ?>">
      </div>
      <div class="form-group" style="display:flex;gap:6px;">
        <button type="submit" class="btn btn-navy">Filter</button>
        <a href="riwayat.php" class="btn btn-outline">Reset</a>
      </div>
    </form>

    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Nota &amp; Waktu</th>
            <th>Pembeli &amp; WA</th>
            <th>Ringkasan Item</th>
            <th>Metode &amp; Status</th>
            <th class="text-right">Total Tagihan</th>
            <?php if ($isOwner): ?>
            <th class="text-right">Profit Bersih</th>
            <?php endif; ?>
            <th class="text-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?>
          <tr>
            <td colspan="<?= $isOwner ? 7 : 6 ?>" class="text-center text-muted" style="padding:32px;">
              Tidak ada transaksi yang cocok dengan filter pencarian.
            </td>
          </tr>
          <?php endif; ?>
          <?php foreach ($rows as $r): ?>
            <?php
              $stBadge = match ($r['status_transaksi']) {
                'lunas'      => 'badge-emerald',
                'booking_dp' => 'badge-amber',
                'trade_in'   => 'badge-navy',
                'batal'      => 'badge-rose',
                default      => 'badge-slate',
              };
              $metodeLabels = array_filter(array_map(
                fn($m) => get_payment_label(trim($m)),
                explode(',', (string)($r['metode_list'] ?? ''))
              ));
              $sisaDp = max(0, (int)$r['total_tagihan'] - (int)$r['total_dibayar']);
            ?>
          <tr>
            <td>
              <div class="mono fw-700" style="color:var(--navy-900);"><?= e($r['no_nota']) ?></div>
              <div class="text-xs text-muted"><?= e(format_tanggal($r['tanggal_transaksi'])) ?></div>
              <div class="text-xs text-muted">Sales: <?= e($r['kasir']) ?></div>
            </td>
            <td>
              <div class="fw-600"><?= e($r['nama_pembeli']) ?></div>
              <div class="text-xs mono text-muted"><?= e($r['no_wa_pembeli']) ?></div>
            </td>
            <td style="max-width:260px;">
              <div class="text-sm" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= e($r['ringkasan_item']) ?>">
                <?= e($r['ringkasan_item']) ?>
              </div>
              <div class="text-xs text-muted"><?= (int)$r['jml_item'] ?> item dalam 1 nota</div>
            </td>
            <td>
              <span class="badge <?= $stBadge ?>"><?= e(get_tx_status_label($r['status_transaksi'])) ?></span>
              <div class="text-xs text-muted" style="margin-top:3px;"><?= e(implode(' + ', $metodeLabels) ?: '-') ?></div>
              <?php if ($r['status_transaksi'] === 'booking_dp' && $sisaDp > 0): ?>
              <div class="text-xs text-amber fw-600">Sisa: <?= format_rp($sisaDp) ?></div>
              <?php endif; ?>
            </td>
            <td class="text-right fw-700 num"><?= format_rp($r['total_tagihan']) ?></td>
            <?php if ($isOwner): ?>
            <td class="text-right fw-700 num <?= (int)$r['total_profit'] < 0 ? 'text-rose' : 'text-emerald' ?>">
              <?= format_rp($r['total_profit']) ?>
            </td>
            <?php endif; ?>
            <td class="text-right">
              <div style="display:inline-flex;gap:5px;flex-wrap:wrap;justify-content:flex-end;">
                <a href="nota.php?id=<?= (int)$r['id_transaksi'] ?>" class="btn btn-navy btn-sm">Nota</a>
                <?php if ($r['status_transaksi'] === 'booking_dp'): ?>
                <button type="button" class="btn btn-amber btn-sm"
                  onclick='openDpModal(<?= (int)$r['id_transaksi'] ?>, <?= json_encode($r['no_nota']) ?>, <?= $sisaDp ?>)'>
                  Lunasi
                </button>
                <?php endif; ?>
                <?php if ($isOwner && $r['status_transaksi'] !== 'batal'): ?>
                <form method="post" action="riwayat.php" style="display:inline;" onsubmit="return confirm('Batalkan transaksi <?= e($r['no_nota']) ?>? Unit HP akan dikembalikan ke status Ready.');">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="batalkan">
                  <input type="hidden" name="id_transaksi" value="<?= (int)$r['id_transaksi'] ?>">
                  <button type="submit" class="btn btn-danger-outline btn-sm">Batal</button>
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
</div>

<!-- Modal Pelunasan DP -->
<div class="modal-backdrop" id="dpModal">
  <div class="modal-box" style="max-width:420px;">
    <form method="post" action="riwayat.php">
      <div class="modal-header">
        <h3>Pelunasan Booking / DP</h3>
        <button type="button" class="modal-close" onclick="closeModal('dpModal')">&times;</button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="lunasi_dp">
        <input type="hidden" name="id_transaksi" id="dpTxId">
        <p class="text-sm text-muted" style="margin-bottom:12px;">
          Selesaikan pembayaran sisa untuk nota <strong class="mono" id="dpTxNo"></strong> sebesar <strong class="text-navy num" id="dpTxSisa"></strong>.
        </p>
        <div class="form-group">
          <label class="form-label">Metode Pembayaran Pelunasan</label>
          <select name="metode_bayar" class="form-control">
            <option value="transfer_bca">Transfer BCA</option>
            <option value="transfer_mandiri">Transfer Mandiri</option>
            <option value="cash">Cash (Tunai)</option>
            <option value="debit">Debit</option>
            <option value="kredit">Kredit</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal('dpModal')">Tutup</button>
        <button type="submit" class="btn btn-primary">Konfirmasi Lunas</button>
      </div>
    </form>
  </div>
</div>

<script>
function openDpModal(id, noNota, sisa) {
  document.getElementById('dpTxId').value = id;
  document.getElementById('dpTxNo').textContent = noNota;
  document.getElementById('dpTxSisa').textContent = formatRp(sisa);
  openModal('dpModal');
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
