<?php
/**
 * API Simpan Transaksi Kasir & Terbitkan Nota Digital.
 * Seluruh validasi kritis, nomor nota, tanggal otomatis, harga modal snapshot,
 * perhitungan profit, dan pembaruan status stok dilakukan secara atomik di server.
 */
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesi berakhir. Silakan login kembali.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Metode tidak diizinkan.']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '', true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Format data tidak valid.']);
    exit;
}

if (!verify_csrf($data['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Token keamanan tidak valid. Muat ulang halaman.']);
    exit;
}

$namaPembeli = trim((string) ($data['nama_pembeli'] ?? ''));
$noWaPembeli = trim((string) ($data['no_wa_pembeli'] ?? ''));
$waDigits = preg_replace('/\D+/', '', $noWaPembeli) ?? '';
$statusTx = (string) ($data['status_transaksi'] ?? 'lunas');
$catatanTambahan = trim((string) ($data['catatan_tambahan'] ?? ''));
$customGaransi = trim((string) ($data['catatan_garansi_tambahan'] ?? ''));
$items = $data['items'] ?? [];
$payments = $data['payments'] ?? [];

// Validasi wajib isi (mencegah kasus kosong seperti laporan Januari 2026)
if ($namaPembeli === '') {
    echo json_encode(['ok' => false, 'field' => 'nama_pembeli', 'error' => 'Nama pembeli wajib diisi.']);
    exit;
}
if ($noWaPembeli === '' || strlen($waDigits) < 8) {
    echo json_encode(['ok' => false, 'field' => 'no_wa_pembeli', 'error' => 'Nomor WhatsApp pembeli wajib diisi dengan benar (minimal 8 digit) untuk arsip nota & garansi.']);
    exit;
}
if (!in_array($statusTx, ['lunas', 'booking_dp', 'trade_in'], true)) {
    echo json_encode(['ok' => false, 'error' => 'Status transaksi tidak valid.']);
    exit;
}
if (!is_array($items) || count($items) === 0) {
    echo json_encode(['ok' => false, 'error' => 'Keranjang transaksi masih kosong. Tambahkan minimal 1 item.']);
    exit;
}
if (!is_array($payments) || count($payments) === 0) {
    echo json_encode(['ok' => false, 'error' => 'Pilih minimal 1 metode pembayaran.']);
    exit;
}

$pdo = get_db();
$isOwner = is_owner();
$allowedCats = ['hp_new', 'hp_second', 'acc', 'service', 'ongkir', 'bonus_free'];
$allowedPay = ['cash', 'transfer_bca', 'transfer_mandiri', 'debit', 'kredit'];

try {
    $pdo->beginTransaction();

    $preparedItems = [];
    $totalTagihan = 0;
    $hasNew = false;
    $hasSecond = false;
    $hasService = false;
    $seenProductIds = [];
    $now = date('Y-m-d H:i:s');

    $prodStmt = $pdo->prepare('SELECT * FROM produk_stok WHERE id_produk = ? LIMIT 1');

    foreach ($items as $idx => $it) {
        $cat = (string) ($it['kategori_item'] ?? '');
        if (!in_array($cat, $allowedCats, true)) {
            throw new RuntimeException('Kategori item tidak valid pada baris #' . ($idx + 1));
        }
        $qty = max(1, (int) ($it['qty'] ?? 1));
        $idProduk = !empty($it['id_produk']) ? (int) $it['id_produk'] : null;
        $namaItem = trim((string) ($it['nama_item'] ?? ''));
        $imei = trim((string) ($it['imei_sn'] ?? ''));
        $hargaJual = max(0, (int) ($it['harga_jual'] ?? 0));
        $hargaModal = 0;

        if ($idProduk !== null) {
            $prodStmt->execute([$idProduk]);
            $prod = $prodStmt->fetch();
            if (!$prod) {
                throw new RuntimeException("Produk #{$idProduk} tidak ditemukan di inventaris.");
            }
            $isUnit = in_array($prod['kategori_produk'], ['hp_new', 'hp_second'], true);
            if ($isUnit) {
                if (in_array($idProduk, $seenProductIds, true)) {
                    throw new RuntimeException("Unit {$prod['merek_tipe']} sudah ada di keranjang (unit IMEI unik tidak boleh duplikat).");
                }
                if ($prod['status_stok'] !== 'ready') {
                    throw new RuntimeException("Unit {$prod['merek_tipe']} (IMEI: {$prod['imei_sn']}) sudah tidak Ready (status: {$prod['status_stok']}).");
                }
                $qty = 1;
                $seenProductIds[] = $idProduk;
                $imei = (string) ($prod['imei_sn'] ?? $imei);
                $namaItem = $namaItem !== '' ? $namaItem : trim($prod['merek_tipe'] . ' ' . $prod['warna_memori']);
                if ($cat !== 'bonus_free') {
                    $cat = $prod['kategori_produk'];
                }
            } else {
                $namaItem = $namaItem !== '' ? $namaItem : trim($prod['merek_tipe']);
            }
            // Harga modal selalu diambil dari database server!
            $hargaModal = (int) $prod['harga_modal'];
        } else {
            // Item manual (bonus_free / ongkir / jasa kustom)
            if ($namaItem === '') {
                throw new RuntimeException('Nama item wajib diisi pada baris #' . ($idx + 1));
            }
            if ($cat === 'bonus_free') {
                // Estimasi beban modal bonus default atau dari input owner
                $defaultBonusModal = (int) ($it['estimasi_modal'] ?? 0);
                $hargaModal = $defaultBonusModal > 0 ? $defaultBonusModal : 0;
            } elseif ($isOwner && isset($it['harga_modal'])) {
                $hargaModal = max(0, (int) $it['harga_modal']);
            }
        }

        // Aturan wajib IMEI/SN untuk HP/gadget unit
        if (in_array($cat, ['hp_new', 'hp_second'], true) && $imei === '') {
            throw new RuntimeException("IMEI/SN wajib diisi untuk unit {$namaItem} guna mencegah kendala klaim garansi.");
        }

        // Aturan bonus_free selalu Rp0 ke pembeli
        if ($cat === 'bonus_free') {
            $hargaJual = 0;
        }

        if ($cat === 'hp_new') $hasNew = true;
        if ($cat === 'hp_second') $hasSecond = true;
        if ($cat === 'service') $hasService = true;

        $totalTagihan += ($hargaJual * $qty);
        $subtotalProfit = ($hargaJual - $hargaModal) * $qty;

        $preparedItems[] = [
            'id_produk'       => $idProduk,
            'kategori_item'   => $cat,
            'nama_item'       => $namaItem,
            'imei_sn'         => $imei !== '' ? $imei : null,
            'qty'             => $qty,
            'harga_modal'     => $hargaModal,
            'harga_jual'      => $hargaJual,
            'subtotal_profit' => $subtotalProfit,
            'mark_unit'       => ($idProduk !== null && in_array($idProduk, $seenProductIds, true)),
        ];
    }

    // Validasi pembayaran
    $preparedPayments = [];
    $totalBayar = 0;
    foreach ($payments as $p) {
        $metode = (string) ($p['metode_bayar'] ?? '');
        if (!in_array($metode, $allowedPay, true)) {
            throw new RuntimeException('Metode pembayaran tidak valid.');
        }
        $nominal = max(0, (int) ($p['nominal_bayar'] ?? 0));
        if ($nominal <= 0) {
            continue;
        }
        $totalBayar += $nominal;
        $statusSetor = ($metode === 'cash') ? 'belum_setor' : 'rekening';
        $preparedPayments[] = [
            'metode_bayar'      => $metode,
            'nominal_bayar'     => $nominal,
            'status_setor_bank' => $statusSetor,
        ];
    }

    if (count($preparedPayments) === 0 && $totalTagihan > 0) {
        throw new RuntimeException('Nominal pembayaran harus lebih dari Rp0.');
    }

    if ($statusTx === 'booking_dp') {
        if ($totalBayar <= 0) {
            throw new RuntimeException('Untuk status Booking / DP, nominal uang muka (DP) wajib diisi.');
        }
        if ($totalBayar >= $totalTagihan && $totalTagihan > 0) {
            // Jika ternyata sudah dibayar penuh, ubah jadi lunas
            $statusTx = 'lunas';
        }
    } else {
        if ($totalBayar < $totalTagihan) {
            throw new RuntimeException('Total pembayaran (' . format_rp($totalBayar) . ') kurang dari total tagihan (' . format_rp($totalTagihan) . '). Ubah status ke Booking / DP jika belum lunas.');
        }
    }

    $totalDp = ($statusTx === 'booking_dp') ? $totalBayar : 0;
    $noNota = generate_invoice_number($pdo, $now);
    $garansiText = build_warranty_text($hasNew, $hasSecond, $hasService, $customGaransi);

    $txStmt = $pdo->prepare('
        INSERT INTO transaksi (no_nota, tanggal_transaksi, id_user, nama_pembeli, no_wa_pembeli, status_transaksi, total_tagihan, total_dp, catatan_garansi, catatan_tambahan)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $txStmt->execute([
        $noNota,
        $now,
        (int) current_user()['id_user'],
        $namaPembeli,
        $noWaPembeli,
        $statusTx,
        $totalTagihan,
        $totalDp,
        $garansiText,
        $catatanTambahan,
    ]);
    $idTransaksi = (int) $pdo->lastInsertId();

    $dtStmt = $pdo->prepare('
        INSERT INTO detail_transaksi (id_transaksi, id_produk, kategori_item, nama_item_snapshot, imei_sn_snapshot, qty, harga_modal_snapshot, harga_jual, subtotal_profit)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $updStock = $pdo->prepare('UPDATE produk_stok SET status_stok = ? WHERE id_produk = ?');
    $newStockStatus = ($statusTx === 'booking_dp') ? 'booked' : 'sold';

    foreach ($preparedItems as $pi) {
        $dtStmt->execute([
            $idTransaksi,
            $pi['id_produk'],
            $pi['kategori_item'],
            $pi['nama_item'],
            $pi['imei_sn'],
            $pi['qty'],
            $pi['harga_modal'],
            $pi['harga_jual'],
            $pi['subtotal_profit'],
        ]);
        if ($pi['mark_unit']) {
            $updStock->execute([$newStockStatus, $pi['id_produk']]);
        }
    }

    $pbStmt = $pdo->prepare('
        INSERT INTO pembayaran (id_transaksi, metode_bayar, nominal_bayar, status_setor_bank, waktu_bayar)
        VALUES (?, ?, ?, ?, ?)
    ');
    foreach ($preparedPayments as $pp) {
        $pbStmt->execute([
            $idTransaksi,
            $pp['metode_bayar'],
            $pp['nominal_bayar'],
            $pp['status_setor_bank'],
            $now,
        ]);
    }

    $pdo->commit();
    set_flash('success', "Transaksi {$noNota} berhasil disimpan dan Nota Digital telah diterbitkan!");
    echo json_encode([
        'ok'           => true,
        'id_transaksi' => $idTransaksi,
        'no_nota'      => $noNota,
        'total'        => $totalTagihan,
        'redirect'     => 'nota.php?id=' . $idTransaksi,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}

