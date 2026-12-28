/**
 * Avega Pro POS — Client-side interactivity
 * Mobile sidebar drawer, toast alerts, modals, POS cart, search & split payment
 */

function formatRp(n) {
  const num = Math.round(Number(n) || 0);
  const abs = Math.abs(num).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  return (num < 0 ? '-Rp' : 'Rp') + abs;
}

function escapeHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function showToast(msg, type = 'success') {
  const box = document.getElementById('toastContainer');
  if (!box) return;
  const el = document.createElement('div');
  el.className = 'toast ' + type;
  el.textContent = msg;
  box.appendChild(el);
  setTimeout(() => {
    el.style.opacity = '0';
    el.style.transition = 'opacity 0.2s ease';
    setTimeout(() => el.remove(), 220);
  }, 3200);
}

function openModal(id) {
  const m = document.getElementById(id);
  if (m) m.classList.add('open');
}

function closeModal(id) {
  const m = document.getElementById(id);
  if (m) m.classList.remove('open');
}

// Sidebar mobile drawer
document.addEventListener('DOMContentLoaded', () => {
  const toggle = document.getElementById('menuToggle');
  const sidebar = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebarBackdrop');

  if (toggle && sidebar && backdrop) {
    toggle.addEventListener('click', () => {
      sidebar.classList.toggle('open');
      backdrop.classList.toggle('open');
    });
    backdrop.addEventListener('click', () => {
      sidebar.classList.remove('open');
      backdrop.classList.remove('open');
    });
  }

  // Close modal when clicking backdrop
  document.querySelectorAll('.modal-backdrop').forEach(mb => {
    mb.addEventListener('click', e => {
      if (e.target === mb) mb.classList.remove('open');
    });
  });

  // Inisialisasi halaman POS jika ada
  if (document.getElementById('posApp')) {
    initPOS();
  }
});

/* ============================================================================
   POS (Kasir) Logic
   ============================================================================ */
let posItems = [];
let posPresets = [];
let posCart = [];
let activeCat = 'all';
let posIsOwner = false;
let searchTimer = null;

const CAT_LABELS = {
  hp_new: 'Unit Baru',
  hp_second: 'Unit Second',
  acc: 'Aksesori',
  service: 'Servis / Jasa',
  ongkir: 'Ongkir',
  bonus_free: 'Bonus Free',
};

const CAT_BADGES = {
  hp_new: 'badge-navy',
  hp_second: 'badge-amber',
  acc: 'badge-slate',
  service: 'badge-emerald',
  ongkir: 'badge-slate',
  bonus_free: 'badge-emerald',
};

function initPOS() {
  posItems = window.AVEGA_INITIAL_ITEMS || [];
  posPresets = window.AVEGA_PRESETS || [];
  posIsOwner = Boolean(window.AVEGA_IS_OWNER);

  renderCatalog(posItems);
  renderCart();

  // Tabs filter
  document.querySelectorAll('#catalogTabs .tab-pill').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#catalogTabs .tab-pill').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      activeCat = btn.dataset.cat;
      if (activeCat === 'preset') {
        renderPresets();
      } else {
        fetchCatalog();
      }
    });
  });

  // Search bar live query ke server
  const searchInput = document.getElementById('posSearchInput');
  if (searchInput) {
    searchInput.addEventListener('input', () => {
      if (activeCat === 'preset') return;
      clearTimeout(searchTimer);
      searchTimer = setTimeout(fetchCatalog, 180);
    });
  }

  // Status transaksi listener (Booking/DP)
  document.querySelectorAll('input[name="status_transaksi"]').forEach(r => {
    r.addEventListener('change', updatePaymentUI);
  });

  // Toggle split payment
  const splitToggle = document.getElementById('toggleSplitPay');
  if (splitToggle) {
    splitToggle.addEventListener('change', () => {
      const isSplit = splitToggle.checked;
      document.getElementById('singlePayBox').style.display = isSplit ? 'none' : 'block';
      document.getElementById('splitPayBox').style.display = isSplit ? 'block' : 'none';
      if (isSplit && document.querySelectorAll('#splitRowsContainer .split-row').length === 0) {
        const total = getCartTotal();
        addSplitRow('transfer_bca', total);
        addSplitRow('cash', 0);
      }
      updateTotalsUI();
    });
  }

  // Nominal DP listener
  const dpInput = document.getElementById('dpNominalInput');
  if (dpInput) {
    dpInput.addEventListener('input', updateTotalsUI);
  }
}

async function fetchCatalog() {
  const q = document.getElementById('posSearchInput')?.value.trim() || '';
  const url = `api/search_items.php?q=${encodeURIComponent(q)}&kategori=${encodeURIComponent(activeCat)}`;
  try {
    const res = await fetch(url);
    const json = await res.json();
    if (json.ok) {
      posItems = json.items || [];
      renderCatalog(posItems);
    }
  } catch (err) {
    showToast('Gagal memuat pencarian item.', 'error');
  }
}

function renderCatalog(items) {
  const grid = document.getElementById('catalogGrid');
  if (!grid) return;

  if (!items || items.length === 0) {
    grid.innerHTML = `<div class="text-muted text-sm" style="grid-column:1/-1;text-align:center;padding:24px;">
      Tidak ada unit / item Ready yang cocok dengan pencarian.
    </div>`;
    return;
  }

  grid.innerHTML = items.map(it => {
    const isUnit = it.kategori_produk === 'hp_new' || it.kategori_produk === 'hp_second';
    const badgeCls = CAT_BADGES[it.kategori_produk] || 'badge-slate';
    const label = CAT_LABELS[it.kategori_produk] || it.kategori_produk;
    const imeiHtml = it.imei_sn
      ? `<div class="catalog-item-meta mono">IMEI/SN: ${escapeHtml(it.imei_sn)}</div>`
      : `<div class="catalog-item-meta">${escapeHtml(it.warna_memori || '')}</div>`;
    const modalHtml = (posIsOwner && typeof it.harga_modal !== 'undefined')
      ? `<span class="text-xs text-amber fw-600">Modal: ${formatRp(it.harga_modal)}</span>`
      : '';

    return `
      <button type="button" class="catalog-item" onclick='addCatalogItem(${Number(it.id_produk)})'>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
          <span class="badge ${badgeCls}">${escapeHtml(label)}</span>
          ${isUnit ? '<span class="badge badge-emerald">READY</span>' : ''}
        </div>
        <div class="catalog-item-title">${escapeHtml(it.merek_tipe)} ${isUnit ? escapeHtml(it.warna_memori) : ''}</div>
        ${imeiHtml}
        <div class="catalog-item-bottom">
          <span class="catalog-price">${formatRp(it.harga_jual)}</span>
          ${modalHtml}
        </div>
      </button>
    `;
  }).join('');
}

function renderPresets() {
  const grid = document.getElementById('catalogGrid');
  if (!grid) return;

  grid.innerHTML = posPresets.map((p, i) => `
    <button type="button" class="catalog-item" onclick="addPresetItem(${i})">
      <div><span class="badge ${CAT_BADGES[p.kategori_item] || 'badge-slate'}">${escapeHtml(CAT_LABELS[p.kategori_item])}</span></div>
      <div class="catalog-item-title">${escapeHtml(p.nama_item)}</div>
      <div class="catalog-item-meta">${escapeHtml(p.desc)}</div>
      <div class="catalog-item-bottom">
        <span class="catalog-price">${p.harga_jual === 0 ? 'Rp0 (Bonus)' : formatRp(p.harga_jual)}</span>
        <span class="text-xs text-emerald fw-600">+ Tambah</span>
      </div>
    </button>
  `).join('');
}

function addCatalogItem(idProduk) {
  const it = posItems.find(x => Number(x.id_produk) === Number(idProduk));
  if (!it) return;
  const isUnit = it.kategori_produk === 'hp_new' || it.kategori_produk === 'hp_second';

  if (isUnit) {
    if (posCart.some(c => Number(c.id_produk) === Number(idProduk))) {
      showToast('Unit HP ini sudah ada di keranjang (IMEI unik).', 'error');
      return;
    }
    posCart.push({
      id_produk: it.id_produk,
      kategori_item: it.kategori_produk,
      nama_item: `${it.merek_tipe} ${it.warna_memori}`.trim(),
      imei_sn: it.imei_sn || '',
      qty: 1,
      harga_jual: Number(it.harga_jual),
      harga_modal: posIsOwner ? Number(it.harga_modal || 0) : undefined,
      is_unit: true,
    });
  } else {
    const existing = posCart.find(c => Number(c.id_produk) === Number(idProduk) && c.kategori_item === it.kategori_produk);
    if (existing) {
      existing.qty += 1;
    } else {
      posCart.push({
        id_produk: it.id_produk,
        kategori_item: it.kategori_produk,
        nama_item: it.merek_tipe,
        imei_sn: '',
        qty: 1,
        harga_jual: Number(it.harga_jual),
        harga_modal: posIsOwner ? Number(it.harga_modal || 0) : undefined,
        is_unit: false,
      });
    }
  }
  renderCart();
  showToast(`${it.merek_tipe} ditambahkan`);
}

function addPresetItem(idx) {
  const p = posPresets[idx];
  if (!p) return;
  posCart.push({
    id_produk: null,
    kategori_item: p.kategori_item,
    nama_item: p.nama_item,
    imei_sn: '',
    qty: 1,
    harga_jual: Number(p.harga_jual),
    estimasi_modal: Number(p.estimasi_modal || 0),
    harga_modal: posIsOwner ? Number(p.estimasi_modal || 0) : undefined,
    is_unit: false,
  });
  renderCart();
  showToast(`${p.nama_item} ditambahkan`);
}

function openCustomItemModal() {
  document.getElementById('ciNama').value = '';
  document.getElementById('ciQty').value = '1';
  document.getElementById('ciKategori').value = 'bonus_free';
  onCustomCatChange();
  const mInput = document.getElementById('ciModal');
  if (mInput) mInput.value = '0';
  openModal('customItemModal');
}

function onCustomCatChange() {
  const cat = document.getElementById('ciKategori').value;
  const hInput = document.getElementById('ciHarga');
  if (cat === 'bonus_free') {
    hInput.value = '0';
    hInput.disabled = true;
  } else {
    hInput.disabled = false;
    if (cat === 'ongkir' && hInput.value === '0') hInput.value = '50000';
  }
}

function addCustomItemToCart() {
  const cat = document.getElementById('ciKategori').value;
  const nama = document.getElementById('ciNama').value.trim();
  const qty = Math.max(1, parseInt(document.getElementById('ciQty').value || '1', 10));
  const harga = cat === 'bonus_free' ? 0 : Math.max(0, parseInt(document.getElementById('ciHarga').value || '0', 10));
  const modalEl = document.getElementById('ciModal');
  const modal = modalEl ? Math.max(0, parseInt(modalEl.value || '0', 10)) : (cat === 'bonus_free' ? 50000 : 0);

  if (!nama) {
    showToast('Nama item wajib diisi.', 'error');
    return;
  }
  posCart.push({
    id_produk: null,
    kategori_item: cat,
    nama_item: nama,
    imei_sn: '',
    qty,
    harga_jual: harga,
    estimasi_modal: modal,
    harga_modal: posIsOwner ? modal : undefined,
    is_unit: false,
  });
  closeModal('customItemModal');
  renderCart();
}

function updateCartQty(idx, val) {
  const item = posCart[idx];
  if (!item || item.is_unit) return;
  item.qty = Math.max(1, parseInt(val || '1', 10));
  renderCart();
}

function updateCartPrice(idx, val) {
  const item = posCart[idx];
  if (!item || item.kategori_item === 'bonus_free') return;
  item.harga_jual = Math.max(0, parseInt(val || '0', 10));
  renderCart();
}

function removeCartItem(idx) {
  posCart.splice(idx, 1);
  renderCart();
}

function clearCart() {
  posCart = [];
  renderCart();
}

function getCartTotal() {
  return posCart.reduce((acc, it) => acc + (Number(it.harga_jual) * Number(it.qty)), 0);
}

function renderCart() {
  const body = document.getElementById('cartBody');
  const badge = document.getElementById('cartCountBadge');
  if (!body) return;

  if (badge) badge.textContent = `${posCart.length} item`;

  if (posCart.length === 0) {
    body.innerHTML = `<tr>
      <td colspan="${posIsOwner ? 6 : 5}" class="text-center text-muted" style="padding:28px;">
        Belum ada item di keranjang. Klik unit atau item di atas untuk menambahkan.
      </td>
    </tr>`;
  } else {
    body.innerHTML = posCart.map((it, idx) => {
      const sub = Number(it.harga_jual) * Number(it.qty);
      const profit = posIsOwner ? (Number(it.harga_jual) - Number(it.harga_modal || 0)) * Number(it.qty) : 0;
      return `
        <tr>
          <td>
            <div class="fw-600" style="color:var(--slate-900);">${escapeHtml(it.nama_item)}</div>
            ${it.imei_sn ? `<div class="text-xs mono text-muted">IMEI/SN: ${escapeHtml(it.imei_sn)}</div>` : ''}
          </td>
          <td><span class="badge ${CAT_BADGES[it.kategori_item] || 'badge-slate'}">${escapeHtml(CAT_LABELS[it.kategori_item])}</span></td>
          <td>
            ${it.is_unit
              ? `<span class="fw-700">1</span>`
              : `<input type="number" class="form-control" style="padding:4px 7px;width:62px;" min="1" value="${it.qty}" onchange="updateCartQty(${idx}, this.value)">`
            }
          </td>
          <td class="text-right">
            ${it.kategori_item === 'bonus_free'
              ? `<span class="fw-700 text-emerald">Rp0</span>`
              : `<input type="number" class="form-control mono text-right" style="padding:4px 7px;width:128px;margin-left:auto;" min="0" step="1000" value="${it.harga_jual}" onchange="updateCartPrice(${idx}, this.value)">
                 <div class="text-xs text-muted" style="margin-top:2px;">Subtotal: ${formatRp(sub)}</div>`
            }
          </td>
          ${posIsOwner ? `<td class="text-right num fw-600 ${profit < 0 ? 'text-rose' : 'text-emerald'}">${formatRp(profit)}</td>` : ''}
          <td class="text-right">
            <button type="button" class="btn btn-danger-outline btn-sm" style="padding:4px 8px;" onclick="removeCartItem(${idx})" title="Hapus">&times;</button>
          </td>
        </tr>
      `;
    }).join('');
  }

  updateWarrantyPreview();
  updateTotalsUI();
}

function updateWarrantyPreview() {
  const box = document.getElementById('warrantyPreview');
  if (!box) return;
  const hasNew = posCart.some(c => c.kategori_item === 'hp_new');
  const hasSec = posCart.some(c => c.kategori_item === 'hp_second');
  const hasSrv = posCart.some(c => c.kategori_item === 'service');

  const lines = [];
  if (hasNew) lines.push('• Unit Baru (New): Garansi toko 1x24 jam sebelum aktivasi; setelah dibuka berlaku garansi resmi.');
  if (hasSec) lines.push('• Unit Second: Garansi toko 7 hari sejak tanggal transaksi.');
  if (hasSrv) lines.push('• Layanan Servis: Garansi jasa/pemasangan 7 hari.');
  if (hasNew || hasSec) lines.push('• Tidak mencakup: LCD, jatuh, kena air, baterai, spare part habis pakai.');
  if (lines.length === 0) lines.push('Tambahkan item untuk melihat klausul garansi otomatis yang tercetak pada Nota Digital.');

  box.innerHTML = `<strong>Ketentuan Garansi Otomatis:</strong>\n${lines.join('\n')}`;
}

function updatePaymentUI() {
  const st = document.querySelector('input[name="status_transaksi"]:checked')?.value || 'lunas';
  const dpBox = document.getElementById('dpNominalBox');
  if (dpBox) dpBox.style.display = st === 'booking_dp' ? 'block' : 'none';
  updateTotalsUI();
}

function addSplitRow(method = 'transfer_bca', amount = 0) {
  const cont = document.getElementById('splitRowsContainer');
  if (!cont) return;
  const row = document.createElement('div');
  row.className = 'split-row';
  row.innerHTML = `
    <select class="form-control split-method">
      <option value="transfer_bca" ${method === 'transfer_bca' ? 'selected' : ''}>Transfer BCA</option>
      <option value="transfer_mandiri" ${method === 'transfer_mandiri' ? 'selected' : ''}>Transfer Mandiri</option>
      <option value="cash" ${method === 'cash' ? 'selected' : ''}>Cash</option>
      <option value="debit" ${method === 'debit' ? 'selected' : ''}>Debit</option>
      <option value="kredit" ${method === 'kredit' ? 'selected' : ''}>Kredit</option>
    </select>
    <input type="number" class="form-control mono split-amount" min="0" step="1000" value="${amount}" oninput="updateTotalsUI()">
    <button type="button" class="btn btn-danger-outline btn-sm" onclick="this.parentElement.remove(); updateTotalsUI();">&times;</button>
  `;
  cont.appendChild(row);
  updateTotalsUI();
}

function updateTotalsUI() {
  const total = getCartTotal();
  const totalEl = document.getElementById('posTotalValue');
  if (totalEl) totalEl.textContent = formatRp(total);

  if (posIsOwner) {
    const pEl = document.getElementById('posOwnerProfit');
    if (pEl) {
      const estProfit = posCart.reduce((a, it) => a + (Number(it.harga_jual) - Number(it.harga_modal || 0)) * Number(it.qty), 0);
      pEl.textContent = formatRp(estProfit);
      pEl.className = 'mono ' + (estProfit < 0 ? 'text-rose' : 'text-emerald');
    }
  }

  const st = document.querySelector('input[name="status_transaksi"]:checked')?.value || 'lunas';
  const isSplit = document.getElementById('toggleSplitPay')?.checked || false;

  let paid = total;
  if (isSplit) {
    paid = Array.from(document.querySelectorAll('.split-amount'))
      .reduce((a, inp) => a + Math.max(0, parseInt(inp.value || '0', 10)), 0);
    const diff = total - paid;
    const hint = document.getElementById('splitDiffHint');
    if (hint) {
      if (diff === 0) hint.innerHTML = `<span class="text-emerald fw-600">Pas! Total split: ${formatRp(paid)}</span>`;
      else if (diff > 0) hint.innerHTML = `<span class="text-amber fw-600">Total split: ${formatRp(paid)} (kurang ${formatRp(diff)})</span>`;
      else hint.innerHTML = `<span class="text-rose fw-600">Total split: ${formatRp(paid)} (lebih ${formatRp(Math.abs(diff))})</span>`;
    }
  } else if (st === 'booking_dp') {
    paid = Math.max(0, parseInt(document.getElementById('dpNominalInput')?.value || '0', 10));
    const restHint = document.getElementById('sisaTagihanHint');
    if (restHint) restHint.textContent = `Sisa tagihan: ${formatRp(Math.max(0, total - paid))}`;
  }

  const dpSum = document.getElementById('posDpSummary');
  if (dpSum) {
    if (st === 'booking_dp') {
      dpSum.style.display = 'flex';
      document.getElementById('posDpPaid').textContent = formatRp(paid);
      document.getElementById('posDpRest').textContent = formatRp(Math.max(0, total - paid));
    } else {
      dpSum.style.display = 'none';
    }
  }
}

async function submitTransaction() {
  const errBox = document.getElementById('posErrorAlert');
  const namaEl = document.getElementById('namaPembeli');
  const waEl = document.getElementById('noWaPembeli');
  const btn = document.getElementById('btnSubmitTx');

  errBox.style.display = 'none';
  namaEl.classList.remove('is-invalid');
  waEl.classList.remove('is-invalid');

  const nama = namaEl.value.trim();
  const wa = waEl.value.trim();
  const waDigits = wa.replace(/\D+/g, '');

  if (!nama) {
    errBox.textContent = 'Nama pembeli wajib diisi.';
    errBox.style.display = 'flex';
    namaEl.classList.add('is-invalid');
    namaEl.focus();
    return;
  }
  if (!wa || waDigits.length < 8) {
    errBox.textContent = 'Nomor WhatsApp pembeli wajib diisi (min. 8 digit) untuk arsip nota digital & garansi.';
    errBox.style.display = 'flex';
    waEl.classList.add('is-invalid');
    waEl.focus();
    return;
  }
  if (posCart.length === 0) {
    errBox.textContent = 'Keranjang masih kosong. Tambahkan minimal 1 barang atau layanan.';
    errBox.style.display = 'flex';
    return;
  }

  const statusTx = document.querySelector('input[name="status_transaksi"]:checked')?.value || 'lunas';
  const total = getCartTotal();
  const isSplit = document.getElementById('toggleSplitPay')?.checked || false;
  let payments = [];

  if (isSplit) {
    document.querySelectorAll('#splitRowsContainer .split-row').forEach(row => {
      const m = row.querySelector('.split-method').value;
      const amt = Math.max(0, parseInt(row.querySelector('.split-amount').value || '0', 10));
      if (amt > 0) payments.push({ metode_bayar: m, nominal_bayar: amt });
    });
  } else {
    const m = document.querySelector('input[name="metode_single"]:checked')?.value || 'transfer_bca';
    const amt = statusTx === 'booking_dp'
      ? Math.max(0, parseInt(document.getElementById('dpNominalInput')?.value || '0', 10))
      : total;
    payments = [{ metode_bayar: m, nominal_bayar: amt }];
  }

  const payload = {
    csrf_token: document.getElementById('posApp').dataset.csrf,
    nama_pembeli: nama,
    no_wa_pembeli: wa,
    status_transaksi: statusTx,
    catatan_tambahan: document.getElementById('catatanTambahan').value.trim(),
    items: posCart.map(it => ({
      id_produk: it.id_produk,
      kategori_item: it.kategori_item,
      nama_item: it.nama_item,
      imei_sn: it.imei_sn,
      qty: it.qty,
      harga_jual: it.harga_jual,
      estimasi_modal: it.estimasi_modal || 0,
      ...(posIsOwner && typeof it.harga_modal !== 'undefined' ? { harga_modal: it.harga_modal } : {}),
    })),
    payments,
  };

  btn.disabled = true;
  btn.textContent = 'Menyimpan Transaksi...';

  try {
    const res = await fetch('api/transaksi_save.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const json = await res.json();
    if (!json.ok) {
      errBox.textContent = json.error || 'Gagal menyimpan transaksi.';
      errBox.style.display = 'flex';
      if (json.field === 'nama_pembeli') namaEl.classList.add('is-invalid');
      if (json.field === 'no_wa_pembeli') waEl.classList.add('is-invalid');
      btn.disabled = false;
      btn.textContent = 'SIMPAN & BUAT NOTA DIGITAL';
      return;
    }
    window.location.href = json.redirect;
  } catch (err) {
    errBox.textContent = 'Terjadi gangguan jaringan saat menyimpan transaksi.';
    errBox.style.display = 'flex';
    btn.disabled = false;
    btn.textContent = 'SIMPAN & BUAT NOTA DIGITAL';
  }
}

