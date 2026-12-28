<?php
require_once __DIR__ . '/config/database.php';
require_login();

$pdo = get_db();
$isOwner = is_owner();

// Muat katalog awal (RBAC ketat: tanpa modal/supplier untuk Kasir)
$cols = 'id_produk, merek_tipe, warna_memori, kondisi, kategori_produk, imei_sn, harga_jual, status_stok';
if ($isOwner) {
    $cols .= ', harga_modal, sumber_supplier';
}
$initialItems = $pdo->query("
    SELECT $cols FROM produk_stok
    WHERE status_stok = 'ready'
    ORDER BY
      CASE kategori_produk WHEN 'hp_new' THEN 1 WHEN 'hp_second' THEN 2 WHEN 'acc' THEN 3 WHEN 'service' THEN 4 ELSE 5 END,
      merek_tipe ASC
")->fetchAll();

// Preset bonus free & ongkir cepat (harga modal dicatat di server saat simpan)
$quickPresets = [
    ['kategori_item' => 'bonus_free', 'nama_item' => 'Free Tempered Glass & Case', 'harga_jual' => 0, 'estimasi_modal' => 75000, 'desc' => 'Bonus pembelian unit HP'],
    ['kategori_item' => 'bonus_free', 'nama_item' => 'Free Tempered Glass Premium', 'harga_jual' => 0, 'estimasi_modal' => 30000, 'desc' => 'Bonus pelindung layar'],
    ['kategori_item' => 'bonus_free', 'nama_item' => 'Free Clear Case MagSafe', 'harga_jual' => 0, 'estimasi_modal' => 45000, 'desc' => 'Bonus casing pelindung'],
    ['kategori_item' => 'ongkir',     'nama_item' => 'Ongkos Kirim Delivery Order', 'harga_jual' => 50000, 'estimasi_modal' => 35000, 'desc' => 'Kurir instan Jabodetabek'],
];

$nextNotaPreview = generate_invoice_number($pdo);

$pageTitle = 'Transaksi Kasir (POS)';
include __DIR__ . '/includes/header.php';
?>

<div class="pos-layout" id="posApp"
     data-csrf="<?= e(csrf_token()) ?>"
     data-is-owner="<?= $isOwner ? '1' : '0' ?>">

  <!-- Kolom Kiri: Search Bar, Katalog Ready, & Keranjang Multi-Item -->
  <div style="display:flex;flex-direction:column;gap:18px;">
    <div class="card">
      <div class="card-header">
        <div>
          <div class="card-title">Pilih Unit Ready / Tambah Item</div>
          <div class="card-subtitle">Terhubung langsung ke modul Inventaris • No. Nota otomatis: <strong class="mono"><?= e($nextNotaPreview) ?></strong></div>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
          <a href="inventaris.php?tab=katalog" class="btn btn-outline btn-sm">Cek Katalog Tipe HP</a>
          <button type="button" class="btn btn-outline btn-sm" onclick="openCustomItemModal()">+ Item Manual / Ongkir</button>
        </div>
      </div>
      <div class="card-body">
        <div class="pos-search-box">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          <input type="text" id="posSearchInput" placeholder="Cari unit / IMEI / tipe... (contoh: iPhone 17 atau 357017...)" autocomplete="off">
        </div>

        <div class="tab-pills" id="catalogTabs">
          <button type="button" class="tab-pill active" data-cat="all">Semua Ready</button>
          <button type="button" class="tab-pill" data-cat="hp_new">HP / Gadget Baru</button>
          <button type="button" class="tab-pill" data-cat="hp_second">Unit Second</button>
          <button type="button" class="tab-pill" data-cat="acc">Aksesori</button>
          <button type="button" class="tab-pill" data-cat="service">Servis &amp; Pindah Data</button>
          <button type="button" class="tab-pill" data-cat="preset">Bonus Free &amp; Ongkir</button>
        </div>

        <div class="catalog-grid" id="catalogGrid"></div>
      </div>
    </div>

    <!-- Keranjang Transaksi -->
    <div class="card">
      <div class="card-header">
        <div>
          <div class="card-title">Keranjang Transaksi <span class="badge badge-navy" id="cartCountBadge">0 item</span></div>
          <div class="card-subtitle">Unit HP + Aksesori + Bonus Free (Rp0) + Jasa Servis dapat digabung dalam 1 nomor nota</div>
        </div>
        <button type="button" class="btn btn-danger-outline btn-sm" id="clearCartBtn" onclick="clearCart()">Kosongkan</button>
      </div>
      <div class="cart-table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>Item &amp; IMEI/SN</th>
              <th>Kategori</th>
              <th style="width:76px;">Qty</th>
              <th class="text-right">Harga Jual</th>
              <?php if ($isOwner): ?>
              <th class="text-right">Est. Profit</th>
              <?php endif; ?>
              <th style="width:44px;"></th>
            </tr>
          </thead>
          <tbody id="cartBody">
            <tr>
              <td colspan="<?= $isOwner ? 6 : 5 ?>" class="text-center text-muted" style="padding:28px;">
                Belum ada item di keranjang. Klik unit atau item di atas untuk menambahkan.
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Kolom Kanan: Data Pembeli (Wajib), Pembayaran, Garansi & Total -->
  <div class="card" style="position:sticky;top:82px;">
    <div class="card-header" style="background:var(--navy-900);border-radius:12px 12px 0 0;border-bottom:none;">
      <div>
        <div class="card-title" style="color:#FFFFFF;">Data Pembeli &amp; Pembayaran</div>
        <div class="card-subtitle" style="color:rgba(255,255,255,0.72);">Kasir: <?= e(current_user()['nama_lengkap']) ?> • Tanggal otomatis oleh sistem</div>
      </div>
      <span class="badge" style="background:rgba(255,255,255,0.16);color:#FFFFFF;"><?= date('d/m/Y H:i') ?></span>
    </div>

    <div class="card-body">
      <div id="posErrorAlert" class="alert alert-error" style="display:none;margin-bottom:14px;"></div>

      <div class="form-group">
        <label class="form-label" for="namaPembeli">Nama Pembeli <span class="req">*</span></label>
        <input type="text" id="namaPembeli" class="form-control" placeholder="Contoh: Budi Santoso" required>
      </div>

      <div class="form-group">
        <label class="form-label" for="noWaPembeli">No. WhatsApp Pembeli <span class="req">*</span></label>
        <input type="tel" id="noWaPembeli" class="form-control mono" placeholder="08xx-xxxx-xxxx" required>
        <div class="form-hint" id="waHint">Wajib diisi untuk arsip nota digital &amp; verifikasi klaim garansi.</div>
      </div>

      <hr style="border:none;border-top:1px dashed var(--slate-200);margin:14px 0;">

      <!-- Status Transaksi -->
      <div class="form-group">
        <label class="form-label">Status Transaksi</label>
        <div class="payment-methods-grid">
          <div class="pay-radio">
            <input type="radio" name="status_transaksi" id="st_lunas" value="lunas" checked>
            <label for="st_lunas">Lunas</label>
          </div>
          <div class="pay-radio">
            <input type="radio" name="status_transaksi" id="st_dp" value="booking_dp">
            <label for="st_dp">Booking / DP</label>
          </div>
          <div class="pay-radio">
            <input type="radio" name="status_transaksi" id="st_ti" value="trade_in">
            <label for="st_ti">Trade-In</label>
          </div>
        </div>
      </div>

      <!-- Mode Pembayaran Tunggal / Split -->
      <div class="form-group">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;">
          <label class="form-label" style="margin:0;">Metode Pembayaran</label>
          <label style="font-size:12px;font-weight:600;color:var(--navy-700);cursor:pointer;display:flex;align-items:center;gap:5px;">
            <input type="checkbox" id="toggleSplitPay"> Pembayaran Split / Campur
          </label>
        </div>

        <div id="singlePayBox">
          <div class="payment-methods-grid">
            <div class="pay-radio">
              <input type="radio" name="metode_single" id="pm_bca" value="transfer_bca" checked>
              <label for="pm_bca">Transfer BCA</label>
            </div>
            <div class="pay-radio">
              <input type="radio" name="metode_single" id="pm_mandiri" value="transfer_mandiri">
              <label for="pm_mandiri">Mandiri</label>
            </div>
            <div class="pay-radio">
              <input type="radio" name="metode_single" id="pm_cash" value="cash">
              <label for="pm_cash">Cash</label>
            </div>
            <div class="pay-radio">
              <input type="radio" name="metode_single" id="pm_debit" value="debit">
              <label for="pm_debit">Debit</label>
            </div>
            <div class="pay-radio">
              <input type="radio" name="metode_single" id="pm_kredit" value="kredit">
              <label for="pm_kredit">Kredit</label>
            </div>
          </div>

          <div id="dpNominalBox" style="display:none;margin-top:10px;">
            <label class="form-label" for="dpNominalInput">Nominal Uang Muka (DP) <span class="req">*</span></label>
            <input type="number" id="dpNominalInput" class="form-control mono" min="0" step="10000" placeholder="Contoh: 2500000">
            <div class="form-hint" id="sisaTagihanHint">Sisa tagihan akan tercatat pada nota digital.</div>
          </div>
        </div>

        <div id="splitPayBox" style="display:none;">
          <div id="splitRowsContainer"></div>
          <button type="button" class="btn btn-outline btn-sm" onclick="addSplitRow()" style="margin-top:4px;">+ Tambah Metode Bayar</button>
          <div class="form-hint" id="splitDiffHint">Total split: Rp0</div>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="catatanTambahan">Catatan Tambahan (Opsional)</label>
        <input type="text" id="catatanTambahan" class="form-control" placeholder="Mis. detail unit trade-in / alamat kirim kurir">
      </div>

      <div class="warranty-preview" id="warrantyPreview">
        <strong>Ketentuan Garansi Otomatis:</strong>
        Tambahkan item untuk melihat klausul garansi yang tercetak di Nota Digital.
      </div>

      <div class="pos-summary-box">
        <div class="pos-total-row">
          <span class="pos-total-label">Total Tagihan</span>
          <span class="pos-total-value" id="posTotalValue">Rp0</span>
        </div>
        <div id="posDpSummary" style="display:none;margin-top:6px;font-size:12.5px;color:var(--amber-700);font-weight:600;justify-content:space-between;">
          <span>Dibayar (DP): <span id="posDpPaid">Rp0</span></span>
          <span>Sisa: <span id="posDpRest">Rp0</span></span>
        </div>
      </div>

      <?php if ($isOwner): ?>
      <div class="rbac-notice owner-box" id="ownerProfitBox">
        <span>Est. Profit Bersih (Owner Only)</span>
        <strong class="mono" id="posOwnerProfit">Rp0</strong>
      </div>
      <?php else: ?>
      <div class="rbac-notice">
        <span>🔒 Kolom Modal &amp; Profit: <strong>TERSEMBUNYI (Kasir)</strong></span>
      </div>
      <?php endif; ?>

      <button type="button" class="btn btn-primary btn-lg btn-block" id="btnSubmitTx" onclick="submitTransaction()" style="margin-top:14px;">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        SIMPAN &amp; BUAT NOTA DIGITAL
      </button>
    </div>
  </div>
</div>

<!-- Modal Item Manual / Ongkir / Bonus -->
<div class="modal-backdrop" id="customItemModal">
  <div class="modal-box">
    <div class="modal-header">
      <h3>Tambah Item Manual / Jasa / Bonus</h3>
      <button type="button" class="modal-close" onclick="closeModal('customItemModal')">&times;</button>
    </div>
    <div class="modal-body">
      <div class="form-group">
        <label class="form-label">Kategori Item</label>
        <select id="ciKategori" class="form-control" onchange="onCustomCatChange()">
          <option value="bonus_free">Bonus Free (Rp0 ke pembeli)</option>
          <option value="ongkir">Ongkos Kirim / Delivery Order</option>
          <option value="service">Servis / Pindah Data Kustom</option>
          <option value="acc">Aksesori Kustom</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Nama Item <span class="req">*</span></label>
        <input type="text" id="ciNama" class="form-control" placeholder="Contoh: Free Tempered Glass &amp; Case">
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Qty</label>
          <input type="number" id="ciQty" class="form-control" min="1" value="1">
        </div>
        <div class="form-group">
          <label class="form-label">Harga Jual (Rp)</label>
          <input type="number" id="ciHarga" class="form-control mono" min="0" value="0">
        </div>
      </div>
      <?php if ($isOwner): ?>
      <div class="form-group">
        <label class="form-label">Harga Modal (Owner Only)</label>
        <input type="number" id="ciModal" class="form-control mono" min="0" value="0" placeholder="Isi modal agar profit bersih akurat">
      </div>
      <?php endif; ?>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline" onclick="closeModal('customItemModal')">Batal</button>
      <button type="button" class="btn btn-primary" onclick="addCustomItemToCart()">Tambahkan ke Keranjang</button>
    </div>
  </div>
</div>

<script>
window.AVEGA_INITIAL_ITEMS = <?= json_encode($initialItems, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
window.AVEGA_PRESETS = <?= json_encode($quickPresets, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
window.AVEGA_IS_OWNER = <?= $isOwner ? 'true' : 'false' ?>;
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

