<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/hp_catalog.php';
require_login();

$pdo = get_db();
$isOwner = is_owner();

// CRUD Inventaris — HANYA OWNER yang dapat menambah / mengubah harga modal & supplier
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isOwner) {
        http_response_code(403);
        set_flash('error', 'Hanya Owner (Andi C Akbar) yang dapat mengelola data stok dan harga modal.');
        header('Location: inventaris.php');
        exit;
    }
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: inventaris.php');
        exit;
    }

    $idProduk = (int) ($_POST['id_produk'] ?? 0);
    $merek = trim($_POST['merek_tipe'] ?? '');
    $warna = trim($_POST['warna_memori'] ?? '');
    $kondisi = in_array($_POST['kondisi'] ?? '', ['new', 'second'], true) ? $_POST['kondisi'] : 'new';
    $kat = in_array($_POST['kategori_produk'] ?? '', ['hp_new', 'hp_second', 'acc', 'service'], true) ? $_POST['kategori_produk'] : 'hp_new';
    $imei = trim($_POST['imei_sn'] ?? '');
    $supplier = trim($_POST['sumber_supplier'] ?? '');
    $modal = max(0, (int) ($_POST['harga_modal'] ?? 0));
    $jual = max(0, (int) ($_POST['harga_jual'] ?? 0));
    $status = in_array($_POST['status_stok'] ?? '', ['ready', 'booked', 'sold'], true) ? $_POST['status_stok'] : 'ready';
    $returnTab = ($_POST['return_tab'] ?? 'stok') === 'katalog' ? 'katalog' : 'stok';

    if ($merek === '' || $jual <= 0) {
        set_flash('error', 'Merek/Tipe dan Harga Jual wajib diisi.');
    } elseif (in_array($kat, ['hp_new', 'hp_second'], true) && $imei === '') {
        set_flash('error', 'Nomor IMEI/SN wajib diisi untuk unit HP / Gadget.');
    } else {
        if ($idProduk > 0) {
            $stmt = $pdo->prepare('
                UPDATE produk_stok
                SET merek_tipe=?, warna_memori=?, kondisi=?, kategori_produk=?, imei_sn=?, sumber_supplier=?, harga_modal=?, harga_jual=?, status_stok=?
                WHERE id_produk=?
            ');
            $stmt->execute([$merek, $warna, $kondisi, $kat, $imei !== '' ? $imei : null, $supplier !== '' ? $supplier : null, $modal, $jual, $status, $idProduk]);
            set_flash('success', "Data unit {$merek} berhasil diperbarui.");
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO produk_stok (merek_tipe, warna_memori, kondisi, kategori_produk, imei_sn, sumber_supplier, harga_modal, harga_jual, status_stok, created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?)
            ');
            $stmt->execute([$merek, $warna, $kondisi, $kat, $imei !== '' ? $imei : null, $supplier !== '' ? $supplier : null, $modal, $jual, $status, date('Y-m-d H:i:s')]);
            set_flash('success', "Unit baru {$merek} ({$warna}) berhasil ditambahkan ke Inventaris.");
        }
    }
    header('Location: inventaris.php?tab=' . $returnTab);
    exit;
}

$activeTab = ($_GET['tab'] ?? 'stok') === 'katalog' ? 'katalog' : 'stok';
$q = trim($_GET['q'] ?? '');
$stFilter = trim($_GET['status'] ?? 'all');
$katFilter = trim($_GET['kategori'] ?? 'all');

$where = ['1=1'];
$params = [];

if ($stFilter !== 'all' && in_array($stFilter, ['ready', 'booked', 'sold'], true)) {
    $where[] = 'status_stok = ?';
    $params[] = $stFilter;
}
if ($katFilter !== 'all' && in_array($katFilter, ['hp_new', 'hp_second', 'acc', 'service'], true)) {
    $where[] = 'kategori_produk = ?';
    $params[] = $katFilter;
}
if ($q !== '') {
    $like = '%' . strtolower($q) . '%';
    $where[] = "(LOWER(merek_tipe) LIKE ? OR LOWER(warna_memori) LIKE ? OR LOWER(COALESCE(imei_sn, '')) LIKE ?)";
    array_push($params, $like, $like, $like);
}

// RBAC KETAT: Harga Modal & Sumber Supplier hanya diambil dari DB untuk Owner
$cols = 'id_produk, merek_tipe, warna_memori, kondisi, kategori_produk, imei_sn, harga_jual, status_stok, created_at';
if ($isOwner) {
    $cols .= ', harga_modal, sumber_supplier';
}

$stmt = $pdo->prepare("
    SELECT $cols FROM produk_stok
    WHERE " . implode(' AND ', $where) . "
    ORDER BY
      CASE status_stok WHEN 'ready' THEN 1 WHEN 'booked' THEN 2 ELSE 3 END,
      CASE kategori_produk WHEN 'hp_new' THEN 1 WHEN 'hp_second' THEN 2 WHEN 'acc' THEN 3 ELSE 4 END,
      merek_tipe ASC
");
$stmt->execute($params);
$items = $stmt->fetchAll();

// Data ringkas stok fisik untuk pencocokan live di tab Katalog Tipe HP (tanpa modal/supplier!)
$liveUnitsRaw = $pdo->query("
    SELECT merek_tipe, status_stok, harga_jual
    FROM produk_stok
    WHERE kategori_produk IN ('hp_new', 'hp_second')
")->fetchAll();

function norm_hp_key(string $name): string {
    $s = strtolower($name);
    // Hilangkan catatan dalam kurung seperti (Model Lipat)
    $s = preg_replace('/\([^)]*\)/', '', $s) ?? $s;
    // Hilangkan prefix "xiaomi " bila diikuti redmi/poco agar cocok dengan katalog
    $s = preg_replace('/^xiaomi\s+(redmi|poco)\b/', '$1', $s) ?? $s;
    // Rapikan spasi antara kata Fold/Flip dan angka (Fold 7 -> fold7)
    $s = preg_replace('/\b(fold|flip|reno)\s+(\d+)/', '$1$2', $s) ?? $s;
    $s = preg_replace('/[^a-z0-9]+/', ' ', $s) ?? $s;
    return trim($s);
}

$stockSummary = [];
foreach ($liveUnitsRaw as $lu) {
    $k = norm_hp_key($lu['merek_tipe']);
    if (!isset($stockSummary[$k])) {
        $stockSummary[$k] = ['ready' => 0, 'booked' => 0, 'sold' => 0, 'min_price' => 0, 'sample' => $lu['merek_tipe']];
    }
    $st = $lu['status_stok'];
    if (isset($stockSummary[$k][$st])) {
        $stockSummary[$k][$st]++;
    }
    $price = (int) $lu['harga_jual'];
    if ($st === 'ready' && $price > 0) {
        if ($stockSummary[$k]['min_price'] === 0 || $price < $stockSummary[$k]['min_price']) {
            $stockSummary[$k]['min_price'] = $price;
        }
    }
}

$hpTree = get_hp_catalog_tree();
$hpTotalModels = get_hp_catalog_count();

// Hitung metrik katalog per merek & ketersediaan
$brandCounts = [];
$catalogFlatWithKey = [];
$readyModelCount = 0;
foreach ($hpTree as $brand => $seriesMap) {
    $bCount = 0;
    foreach ($seriesMap as $series => $models) {
        foreach ($models as $m) {
            $bCount++;
            $key = norm_hp_key($m);
            $matched = $stockSummary[$key] ?? null;
            // Fallback ringan jika nama produk stok punya tambahan "5G" (mis. Vivo V40 5G -> Vivo V40)
            if (!$matched && isset($stockSummary[$key . ' 5g'])) {
                $matched = $stockSummary[$key . ' 5g'];
            }
            $rCnt = (int) ($matched['ready'] ?? 0);
            $bkCnt = (int) ($matched['booked'] ?? 0);
            $sdCnt = (int) ($matched['sold'] ?? 0);
            $minPrice = (int) ($matched['min_price'] ?? 0);
            if ($rCnt > 0) $readyModelCount++;

            $catalogFlatWithKey[] = [
                'brand'     => $brand,
                'series'    => $series,
                'model'     => $m,
                'ready'     => $rCnt,
                'booked'    => $bkCnt,
                'sold'      => $sdCnt,
                'min_price' => $minPrice,
            ];
        }
    }
    $brandCounts[$brand] = $bCount;
}

$pageTitle = 'Inventaris & Katalog Tipe HP';
include __DIR__ . '/includes/header.php';
?>

<div class="alert alert-info" style="margin-bottom:16px;">
  <span>
    <strong>Integrasi Modul Inventaris (Ananda Nayla Rizkiah):</strong>
    Tabel <span class="mono fw-700">produk_stok</span> tersinkronisasi otomatis dengan Kasir.
    Katalog referensi mencakup <strong><?= $hpTotalModels ?> tipe HP</strong> (Apple iPhone, Samsung, Vivo / iQOO, Oppo, Xiaomi / Redmi / POCO, Realme) yang bisa dipilih Owner saat tambah stok &amp; dicek langsung oleh Kasir.
    <?php if (!$isOwner): ?>
      <br><span class="text-xs">🔒 Mode Kasir aktif: kolom Harga Modal &amp; Sumber Supplier disembunyikan secara server-side.</span>
    <?php endif; ?>
  </span>
</div>

<!-- Tab Navigasi Inventaris -->
<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
  <div class="tab-pills" style="margin-bottom:0;">
    <a href="inventaris.php?tab=stok" class="tab-pill <?= $activeTab === 'stok' ? 'active' : '' ?>">
      Stok Fisik Toko (<?= count($liveUnitsRaw) ?> unit HP)
    </a>
    <a href="inventaris.php?tab=katalog" class="tab-pill <?= $activeTab === 'katalog' ? 'active' : '' ?>">
      Katalog Tipe HP (<?= $hpTotalModels ?> model • <?= $readyModelCount ?> Ready)
    </a>
  </div>

  <?php if ($isOwner): ?>
  <button type="button" class="btn btn-primary btn-sm" onclick="openProdModal(null)">
    + Tambah Stok Baru
  </button>
  <?php endif; ?>
</div>

<?php if ($activeTab === 'stok'): ?>
<!-- ==================== TAB 1: STOK FISIK TOKO ==================== -->
<div class="card">
  <div class="card-header">
    <div>
      <div class="card-title">Daftar Unit HP, Aksesori &amp; Layanan (<?= count($items) ?> item)</div>
      <div class="card-subtitle">Cek ketersediaan stok &amp; nomor IMEI/SN secara cepat tanpa tanya supplier manual</div>
    </div>
    <a href="inventaris.php?tab=katalog" class="btn btn-outline btn-sm">Cek Katalog 695 Tipe HP &rarr;</a>
  </div>

  <div class="card-body">
    <form method="get" action="inventaris.php" class="filter-bar">
      <input type="hidden" name="tab" value="stok">
      <div class="form-group" style="flex:1;min-width:220px;">
        <label class="form-label">Cari Tipe / Warna / IMEI</label>
        <input type="text" name="q" class="form-control" placeholder="Contoh: iPhone 18 Pro, S26, Fold 7, 3570..." value="<?= e($q) ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Kategori</label>
        <select name="kategori" class="form-control">
          <option value="all" <?= $katFilter === 'all' ? 'selected' : '' ?>>Semua Kategori</option>
          <option value="hp_new" <?= $katFilter === 'hp_new' ? 'selected' : '' ?>>Unit Baru</option>
          <option value="hp_second" <?= $katFilter === 'hp_second' ? 'selected' : '' ?>>Unit Second</option>
          <option value="acc" <?= $katFilter === 'acc' ? 'selected' : '' ?>>Aksesori</option>
          <option value="service" <?= $katFilter === 'service' ? 'selected' : '' ?>>Servis / Jasa</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Status Stok</label>
        <select name="status" class="form-control">
          <option value="all" <?= $stFilter === 'all' ? 'selected' : '' ?>>Semua</option>
          <option value="ready" <?= $stFilter === 'ready' ? 'selected' : '' ?>>Ready</option>
          <option value="booked" <?= $stFilter === 'booked' ? 'selected' : '' ?>>Booked</option>
          <option value="sold" <?= $stFilter === 'sold' ? 'selected' : '' ?>>Sold (Terjual)</option>
        </select>
      </div>
      <div class="form-group" style="display:flex;gap:6px;">
        <button type="submit" class="btn btn-navy">Filter</button>
        <a href="inventaris.php?tab=stok" class="btn btn-outline">Reset</a>
      </div>
    </form>

    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Merek / Tipe &amp; Varian</th>
            <th>Kategori</th>
            <th>IMEI / SN</th>
            <?php if ($isOwner): ?>
            <th>Sumber Supplier</th>
            <th class="text-right">Harga Modal</th>
            <?php endif; ?>
            <th class="text-right">Harga Jual</th>
            <th>Status</th>
            <?php if ($isOwner): ?>
            <th class="text-right">Aksi</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php if (!$items): ?>
          <tr><td colspan="<?= $isOwner ? 8 : 5 ?>" class="text-center text-muted" style="padding:28px;">Tidak ada data stok ditemukan.</td></tr>
          <?php endif; ?>
          <?php foreach ($items as $it): ?>
            <?php
              $stBadge = match ($it['status_stok']) {
                'ready'  => 'badge-emerald',
                'booked' => 'badge-amber',
                'sold'   => 'badge-slate',
                default  => 'badge-slate',
              };
            ?>
          <tr>
            <td>
              <div class="fw-700" style="color:var(--slate-900);"><?= e($it['merek_tipe']) ?></div>
              <div class="text-xs text-muted"><?= e($it['warna_memori']) ?></div>
            </td>
            <td><span class="badge <?= $it['kategori_produk'] === 'hp_second' ? 'badge-amber' : 'badge-navy' ?>"><?= e(get_category_label($it['kategori_produk'])) ?></span></td>
            <td class="mono text-sm"><?= !empty($it['imei_sn']) ? e($it['imei_sn']) : '<span class="text-muted">—</span>' ?></td>
            <?php if ($isOwner): ?>
            <td class="text-sm text-muted"><?= e($it['sumber_supplier'] ?: '—') ?></td>
            <td class="text-right num text-amber fw-600"><?= format_rp($it['harga_modal']) ?></td>
            <?php endif; ?>
            <td class="text-right num fw-700"><?= format_rp($it['harga_jual']) ?></td>
            <td><span class="badge <?= $stBadge ?>"><?= e(strtoupper($it['status_stok'])) ?></span></td>
            <?php if ($isOwner): ?>
            <td class="text-right">
              <button type="button" class="btn btn-outline btn-sm"
                onclick='openProdModal(<?= json_encode($it, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>)'>Edit</button>
            </td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php else: ?>
<!-- ==================== TAB 2: KATALOG REFERENSI TIPE HP (KASIR & OWNER) ==================== -->
<div class="card">
  <div class="card-header">
    <div>
      <div class="card-title">Katalog Referensi Tipe HP Avega Pro</div>
      <div class="card-subtitle">
        <?= $isOwner
          ? 'Cari model HP lalu klik "+ Tambah Stok" untuk mengisi form stok otomatis.'
          : 'Kasir dapat mengecek semua tipe HP dan status stok Ready di toko secara real-time (harga modal tersembunyi).' ?>
      </div>
    </div>
    <span class="badge badge-navy" id="catResultCount"><?= $hpTotalModels ?> model</span>
  </div>

  <div class="card-body">
    <div class="pos-search-box" style="margin-bottom:12px;">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
      <input type="text" id="catSearchInput" placeholder="Cari tipe HP... (contoh: iPhone Duo, S26 Ultra, Reno15 Pro, POCO F8, Y31d, Realme C100)">
    </div>

    <div class="tab-pills" id="catBrandPills" style="margin-bottom:12px;">
      <button type="button" class="tab-pill active" data-brand="all">Semua (<?= $hpTotalModels ?>)</button>
      <?php foreach ($brandCounts as $bName => $bCnt): ?>
      <button type="button" class="tab-pill" data-brand="<?= e($bName) ?>"><?= e($bName) ?> (<?= $bCnt ?>)</button>
      <?php endforeach; ?>
    </div>

    <div class="filter-bar" style="margin-bottom:16px;">
      <div class="form-group" style="min-width:220px;">
        <label class="form-label">Filter Seri</label>
        <select id="catSeriesFilter" class="form-control">
          <option value="all">Semua Seri</option>
        </select>
      </div>
      <div class="form-group" style="min-width:190px;">
        <label class="form-label">Status Ketersediaan</label>
        <select id="catStockFilter" class="form-control">
          <option value="all">Semua Model</option>
          <option value="ready">Ada Stok Ready</option>
          <option value="booked">Ada Booking / DP</option>
          <option value="kosong">Kosong / Pre-Order</option>
        </select>
      </div>
      <div class="form-group">
        <button type="button" class="btn btn-outline" onclick="resetCatalogFilters()">Reset Filter</button>
      </div>
    </div>

    <div class="hp-dir-grid" id="hpDirGrid"></div>
    <div id="hpDirMoreWrap" style="text-align:center;margin-top:16px;display:none;">
      <button type="button" class="btn btn-outline" id="hpDirMoreBtn" onclick="loadMoreCatalog()">Tampilkan Lebih Banyak</button>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($isOwner): ?>
<!-- Modal Tambah / Edit Stok (Owner Only) dengan Pemilih Merek → Seri → Model HP -->
<div class="modal-backdrop" id="prodModal">
  <div class="modal-box" style="max-width:600px;">
    <form method="post" action="inventaris.php">
      <div class="modal-header">
        <h3 id="prodModalTitle">Tambah Stok Unit Baru</h3>
        <button type="button" class="modal-close" onclick="closeModal('prodModal')">&times;</button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="id_produk" id="pId" value="0">
        <input type="hidden" name="return_tab" value="<?= e($activeTab) ?>">

        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Kategori Produk</label>
            <select name="kategori_produk" id="pKat" class="form-control" onchange="toggleHpPicker()">
              <option value="hp_new">HP / Gadget Baru</option>
              <option value="hp_second">Unit Second</option>
              <option value="acc">Aksesori</option>
              <option value="service">Servis / Jasa</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Kondisi</label>
            <select name="kondisi" id="pKondisi" class="form-control">
              <option value="new">New (Baru)</option>
              <option value="second">Second (Bekas)</option>
            </select>
          </div>
        </div>

        <!-- Panel Pemilih Cepat Unit Handphone (695 Model) -->
        <div id="hpPickerBox" class="hp-picker-box">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px;">
            <strong style="font-size:12.5px;color:var(--navy-900);">Pilih Unit Handphone dari Katalog (<?= $hpTotalModels ?> tipe)</strong>
            <span class="text-xs text-muted">Otomatis mengisi kolom Merek/Tipe</span>
          </div>

          <div style="position:relative;margin-bottom:8px;">
            <input type="text" id="pickerSearch" class="form-control" placeholder="Ketik cepat: mis. S26 Ultra, iPhone Duo, Reno15, POCO F8, Y31d..." autocomplete="off">
            <div id="pickerSuggestions" class="picker-suggestions"></div>
          </div>

          <div class="form-row-3" style="gap:8px;">
            <div class="form-group" style="margin-bottom:0;">
              <label class="form-label text-xs">Merek</label>
              <select id="pickerBrand" class="form-control" style="padding:7px 9px;font-size:12.5px;" onchange="onPickerBrandChange()">
                <option value="">— Pilih Merek —</option>
                <?php foreach (array_keys($hpTree) as $bName): ?>
                <option value="<?= e($bName) ?>"><?= e($bName) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
              <label class="form-label text-xs">Seri</label>
              <select id="pickerSeries" class="form-control" style="padding:7px 9px;font-size:12.5px;" onchange="onPickerSeriesChange()" disabled>
                <option value="">— Pilih Seri —</option>
              </select>
            </div>
            <div class="form-group" style="margin-bottom:0;">
              <label class="form-label text-xs">Tipe / Model</label>
              <select id="pickerModel" class="form-control" style="padding:7px 9px;font-size:12.5px;" onchange="onPickerModelSelect()" disabled>
                <option value="">— Pilih Tipe —</option>
              </select>
            </div>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Merek / Tipe <span class="req">*</span></label>
          <input type="text" name="merek_tipe" id="pMerek" class="form-control" placeholder="Terisi otomatis dari pilihan katalog atau ketik manual" required>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Warna / Memori</label>
            <input type="text" name="warna_memori" id="pWarna" class="form-control" placeholder="Contoh: 256GB Natural Titanium">
          </div>
          <div class="form-group">
            <label class="form-label">IMEI / Serial Number</label>
            <input type="text" name="imei_sn" id="pImei" class="form-control mono" placeholder="Wajib untuk unit HP/Laptop">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Sumber / Supplier (Rahasia — Owner Only)</label>
          <input type="text" name="sumber_supplier" id="pSupplier" class="form-control" placeholder="Contoh: Distributor Resmi Jakarta">
        </div>

        <div class="form-row-3">
          <div class="form-group">
            <label class="form-label">Harga Modal</label>
            <input type="number" name="harga_modal" id="pModal" class="form-control mono" min="0" required>
          </div>
          <div class="form-group">
            <label class="form-label">Harga Jual <span class="req">*</span></label>
            <input type="number" name="harga_jual" id="pJual" class="form-control mono" min="0" required>
          </div>
          <div class="form-group">
            <label class="form-label">Status</label>
            <select name="status_stok" id="pStatus" class="form-control">
              <option value="ready">Ready</option>
              <option value="booked">Booked</option>
              <option value="sold">Sold</option>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal('prodModal')">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Data Stok</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
const HP_TREE = <?= json_encode($hpTree, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const HP_FLAT = <?= json_encode($catalogFlatWithKey, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const INV_IS_OWNER = <?= $isOwner ? 'true' : 'false' ?>;

/* ---- Tab Katalog Referensi HP (Owner & Kasir) ---- */
let catBrand = 'all';
let catSeries = 'all';
let catStock = 'all';
let catQuery = '';
let catLimit = 60;

function updateCatSeriesOptions() {
  const sel = document.getElementById('catSeriesFilter');
  if (!sel) return;
  const current = catSeries;
  sel.innerHTML = '<option value="all">Semua Seri</option>';
  const brands = catBrand === 'all' ? Object.keys(HP_TREE) : [catBrand];
  brands.forEach(b => {
    if (!HP_TREE[b]) return;
    Object.keys(HP_TREE[b]).forEach(s => {
      const opt = document.createElement('option');
      opt.value = b + '||' + s;
      opt.textContent = catBrand === 'all' ? `${b} — ${s}` : s;
      if (opt.value === current) opt.selected = true;
      sel.appendChild(opt);
    });
  });
}

function getFilteredCatalog() {
  const q = catQuery.toLowerCase();
  return HP_FLAT.filter(it => {
    if (catBrand !== 'all' && it.brand !== catBrand) return false;
    if (catSeries !== 'all' && (it.brand + '||' + it.series) !== catSeries) return false;
    if (catStock === 'ready' && it.ready <= 0) return false;
    if (catStock === 'booked' && it.booked <= 0) return false;
    if (catStock === 'kosong' && (it.ready > 0 || it.booked > 0)) return false;
    if (q) {
      const hay = (it.brand + ' ' + it.series + ' ' + it.model).toLowerCase();
      return q.split(/\s+/).every(tok => hay.includes(tok));
    }
    return true;
  });
}

function renderCatalogDir() {
  const grid = document.getElementById('hpDirGrid');
  if (!grid) return;

  const list = getFilteredCatalog();
  const countEl = document.getElementById('catResultCount');
  if (countEl) countEl.textContent = `${list.length} model`;

  if (list.length === 0) {
    grid.innerHTML = `<div class="text-muted text-sm" style="grid-column:1/-1;text-align:center;padding:30px;">
      Tidak ada tipe HP yang cocok dengan pencarian Anda.
    </div>`;
    document.getElementById('hpDirMoreWrap').style.display = 'none';
    return;
  }

  const slice = list.slice(0, catLimit);
  grid.innerHTML = slice.map(it => {
    let badgeHtml = '<span class="badge badge-slate">Kosong / PO</span>';
    if (it.ready > 0) {
      badgeHtml = `<span class="badge badge-emerald">${it.ready} READY</span>`;
    } else if (it.booked > 0) {
      badgeHtml = `<span class="badge badge-amber">${it.booked} BOOKED</span>`;
    } else if (it.sold > 0) {
      badgeHtml = `<span class="badge badge-navy">Sold Out (${it.sold})</span>`;
    }

    const priceHtml = it.min_price > 0
      ? `<div class="text-xs fw-700" style="color:var(--navy-900);margin-top:2px;">Mulai ${formatRp(it.min_price)}</div>`
      : `<div class="text-xs text-muted" style="margin-top:2px;">Belum ada unit ready di toko</div>`;

    const modelEsc = escapeHtml(it.model);
    const viewQuery = encodeURIComponent(it.model.replace(/\s*\([^)]*\)/g, '').trim());
    const ownerBtn = INV_IS_OWNER
      ? `<button type="button" class="btn btn-primary btn-sm" onclick='openAddFromCatalog(${JSON.stringify(it.brand)}, ${JSON.stringify(it.series)}, ${JSON.stringify(it.model)})'>+ Tambah Stok</button>`
      : '';
    const checkBtn = it.ready > 0
      ? `<a href="inventaris.php?tab=stok&status=ready&q=${viewQuery}" class="btn btn-navy btn-sm">Lihat Unit</a>`
      : (it.booked > 0 ? `<a href="inventaris.php?tab=stok&status=booked&q=${viewQuery}" class="btn btn-outline btn-sm">Cek DP</a>` : '');

    return `
      <div class="hp-dir-card ${it.ready > 0 ? 'in-stock' : ''}">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:8px;">
          <span class="text-xs fw-600 text-muted">${escapeHtml(it.brand)} • ${escapeHtml(it.series)}</span>
          ${badgeHtml}
        </div>
        <div class="hp-dir-model">${modelEsc}</div>
        ${priceHtml}
        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:10px;">
          ${checkBtn}
          ${ownerBtn}
        </div>
      </div>
    `;
  }).join('');

  const moreWrap = document.getElementById('hpDirMoreWrap');
  const moreBtn = document.getElementById('hpDirMoreBtn');
  if (list.length > catLimit) {
    moreWrap.style.display = 'block';
    moreBtn.textContent = `Tampilkan Lebih Banyak (${list.length - catLimit} tersisa)`;
  } else {
    moreWrap.style.display = 'none';
  }
}

function loadMoreCatalog() {
  catLimit += 60;
  renderCatalogDir();
}

function resetCatalogFilters() {
  catBrand = 'all';
  catSeries = 'all';
  catStock = 'all';
  catQuery = '';
  catLimit = 60;
  const s = document.getElementById('catSearchInput');
  if (s) s.value = '';
  document.getElementById('catStockFilter').value = 'all';
  document.querySelectorAll('#catBrandPills .tab-pill').forEach(p => {
    p.classList.toggle('active', p.dataset.brand === 'all');
  });
  updateCatSeriesOptions();
  renderCatalogDir();
}

document.addEventListener('DOMContentLoaded', () => {
  if (document.getElementById('hpDirGrid')) {
    updateCatSeriesOptions();
    renderCatalogDir();

    document.querySelectorAll('#catBrandPills .tab-pill').forEach(btn => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('#catBrandPills .tab-pill').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        catBrand = btn.dataset.brand;
        catSeries = 'all';
        catLimit = 60;
        updateCatSeriesOptions();
        renderCatalogDir();
      });
    });

    document.getElementById('catSeriesFilter').addEventListener('change', e => {
      catSeries = e.target.value;
      catLimit = 60;
      renderCatalogDir();
    });

    document.getElementById('catStockFilter').addEventListener('change', e => {
      catStock = e.target.value;
      catLimit = 60;
      renderCatalogDir();
    });

    document.getElementById('catSearchInput').addEventListener('input', e => {
      catQuery = e.target.value.trim();
      catLimit = 60;
      renderCatalogDir();
    });
  }

  <?php if ($isOwner): ?>
  // Pencarian cepat di modal Tambah Stok Owner
  const pSearch = document.getElementById('pickerSearch');
  if (pSearch) {
    pSearch.addEventListener('input', onPickerSearch);
    pSearch.addEventListener('focus', onPickerSearch);
    document.addEventListener('click', e => {
      if (!e.target.closest('#pickerSearch') && !e.target.closest('#pickerSuggestions')) {
        const box = document.getElementById('pickerSuggestions');
        if (box) box.classList.remove('open');
      }
    });
  }
  <?php endif; ?>
});

<?php if ($isOwner): ?>
/* ---- Modal Tambah/Edit Stok Owner ---- */
function toggleHpPicker() {
  const kat = document.getElementById('pKat')?.value || 'hp_new';
  const box = document.getElementById('hpPickerBox');
  if (box) {
    box.style.display = (kat === 'hp_new' || kat === 'hp_second') ? 'block' : 'none';
  }
  const kon = document.getElementById('pKondisi');
  if (kon) {
    if (kat === 'hp_second') kon.value = 'second';
    else if (kat === 'hp_new') kon.value = 'new';
  }
}

function onPickerBrandChange(presetSeries = '') {
  const brand = document.getElementById('pickerBrand').value;
  const sSel = document.getElementById('pickerSeries');
  const mSel = document.getElementById('pickerModel');
  sSel.innerHTML = '<option value="">— Pilih Seri —</option>';
  mSel.innerHTML = '<option value="">— Pilih Tipe —</option>';
  mSel.disabled = true;

  if (!brand || !HP_TREE[brand]) {
    sSel.disabled = true;
    return;
  }
  sSel.disabled = false;
  Object.keys(HP_TREE[brand]).forEach(s => {
    const opt = document.createElement('option');
    opt.value = s;
    opt.textContent = s;
    if (s === presetSeries) opt.selected = true;
    sSel.appendChild(opt);
  });
}

function onPickerSeriesChange(presetModel = '') {
  const brand = document.getElementById('pickerBrand').value;
  const series = document.getElementById('pickerSeries').value;
  const mSel = document.getElementById('pickerModel');
  mSel.innerHTML = '<option value="">— Pilih Tipe —</option>';

  if (!brand || !series || !HP_TREE[brand] || !HP_TREE[brand][series]) {
    mSel.disabled = true;
    return;
  }
  mSel.disabled = false;
  HP_TREE[brand][series].forEach(m => {
    const opt = document.createElement('option');
    opt.value = m;
    opt.textContent = m;
    if (m === presetModel) opt.selected = true;
    mSel.appendChild(opt);
  });
}

function onPickerModelSelect() {
  const m = document.getElementById('pickerModel').value;
  if (m) {
    document.getElementById('pMerek').value = m;
  }
}

function onPickerSearch() {
  const q = (document.getElementById('pickerSearch').value || '').trim().toLowerCase();
  const box = document.getElementById('pickerSuggestions');
  if (!box) return;
  if (q.length < 1) {
    box.classList.remove('open');
    return;
  }
  const tokens = q.split(/\s+/);
  const matches = HP_FLAT.filter(it => {
    const hay = (it.brand + ' ' + it.series + ' ' + it.model).toLowerCase();
    return tokens.every(t => hay.includes(t));
  }).slice(0, 12);

  if (matches.length === 0) {
    box.innerHTML = '<div class="picker-sug-empty">Tidak ditemukan di katalog — Anda tetap bisa ketik manual di kolom Merek/Tipe.</div>';
  } else {
    box.innerHTML = matches.map(m => `
      <button type="button" class="picker-sug-item"
        onclick='selectPickerSuggestion(${JSON.stringify(m.brand)}, ${JSON.stringify(m.series)}, ${JSON.stringify(m.model)})'>
        <strong>${escapeHtml(m.model)}</strong>
        <span>${escapeHtml(m.brand)} • ${escapeHtml(m.series)}</span>
      </button>
    `).join('');
  }
  box.classList.add('open');
}

function selectPickerSuggestion(brand, series, model) {
  document.getElementById('pickerBrand').value = brand;
  onPickerBrandChange(series);
  onPickerSeriesChange(model);
  document.getElementById('pMerek').value = model;
  document.getElementById('pickerSearch').value = '';
  document.getElementById('pickerSuggestions').classList.remove('open');
  document.getElementById('pWarna').focus();
}

function openAddFromCatalog(brand, series, model) {
  openProdModal(null);
  document.getElementById('pKat').value = 'hp_new';
  document.getElementById('pKondisi').value = 'new';
  toggleHpPicker();
  selectPickerSuggestion(brand, series, model);
}

function openProdModal(item) {
  document.getElementById('prodModalTitle').textContent = item ? 'Edit Data Unit Inventaris' : 'Tambah Stok Unit Baru';
  document.getElementById('pId').value = item ? item.id_produk : 0;
  document.getElementById('pKat').value = item ? item.kategori_produk : 'hp_new';
  document.getElementById('pKondisi').value = item ? item.kondisi : 'new';
  document.getElementById('pMerek').value = item ? item.merek_tipe : '';
  document.getElementById('pWarna').value = item ? item.warna_memori : '';
  document.getElementById('pImei').value = item ? (item.imei_sn || '') : '';
  document.getElementById('pSupplier').value = item ? (item.sumber_supplier || '') : '';
  document.getElementById('pModal').value = item ? item.harga_modal : 0;
  document.getElementById('pJual').value = item ? item.harga_jual : 0;
  document.getElementById('pStatus').value = item ? item.status_stok : 'ready';

  // Reset picker
  const pSearch = document.getElementById('pickerSearch');
  if (pSearch) pSearch.value = '';
  const pBrand = document.getElementById('pickerBrand');
  if (pBrand) {
    pBrand.value = '';
    onPickerBrandChange('');
  }
  toggleHpPicker();
  openModal('prodModal');
}
<?php endif; ?>
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
