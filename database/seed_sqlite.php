<?php
/**
 * Schema & Seed Data Otomatis untuk SQLite (identik dengan database/avega_pro.sql MySQL).
 * Seluruh data produk, nama kasir, dan skenario transaksi diselaraskan dengan
 * Laporan Kerja Praktik Avega Pro (ITC Fatmawati).
 */

function seed_sqlite_database(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id_user INTEGER PRIMARY KEY AUTOINCREMENT,
            nama_lengkap VARCHAR(100) NOT NULL,
            username VARCHAR(50) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(10) NOT NULL CHECK (role IN ('owner','kasir')),
            aktif INTEGER NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL
        );

        CREATE TABLE IF NOT EXISTS produk_stok (
            id_produk INTEGER PRIMARY KEY AUTOINCREMENT,
            merek_tipe VARCHAR(120) NOT NULL,
            warna_memori VARCHAR(80) NOT NULL,
            kondisi VARCHAR(10) NOT NULL CHECK (kondisi IN ('new','second')),
            kategori_produk VARCHAR(20) NOT NULL DEFAULT 'hp_new' CHECK (kategori_produk IN ('hp_new','hp_second','acc','service')),
            imei_sn VARCHAR(50) NULL,
            sumber_supplier VARCHAR(100) NULL,
            harga_modal BIGINT NOT NULL DEFAULT 0,
            harga_jual BIGINT NOT NULL DEFAULT 0,
            status_stok VARCHAR(10) NOT NULL DEFAULT 'ready' CHECK (status_stok IN ('ready','booked','sold')),
            created_at DATETIME NOT NULL
        );

        CREATE TABLE IF NOT EXISTS transaksi (
            id_transaksi INTEGER PRIMARY KEY AUTOINCREMENT,
            no_nota VARCHAR(30) NOT NULL UNIQUE,
            tanggal_transaksi DATETIME NOT NULL,
            id_user INTEGER NOT NULL,
            nama_pembeli VARCHAR(100) NOT NULL,
            no_wa_pembeli VARCHAR(25) NOT NULL,
            status_transaksi VARCHAR(15) NOT NULL CHECK (status_transaksi IN ('lunas','booking_dp','trade_in','batal')),
            total_tagihan BIGINT NOT NULL DEFAULT 0,
            total_dp BIGINT NOT NULL DEFAULT 0,
            catatan_garansi TEXT NOT NULL,
            catatan_tambahan TEXT NULL,
            FOREIGN KEY (id_user) REFERENCES users(id_user)
        );

        CREATE TABLE IF NOT EXISTS detail_transaksi (
            id_detail INTEGER PRIMARY KEY AUTOINCREMENT,
            id_transaksi INTEGER NOT NULL,
            id_produk INTEGER NULL,
            kategori_item VARCHAR(20) NOT NULL CHECK (kategori_item IN ('hp_new','hp_second','acc','service','ongkir','bonus_free')),
            nama_item_snapshot VARCHAR(150) NOT NULL,
            imei_sn_snapshot VARCHAR(50) NULL,
            qty INTEGER NOT NULL DEFAULT 1,
            harga_modal_snapshot BIGINT NOT NULL DEFAULT 0,
            harga_jual BIGINT NOT NULL DEFAULT 0,
            subtotal_profit BIGINT NOT NULL DEFAULT 0,
            FOREIGN KEY (id_transaksi) REFERENCES transaksi(id_transaksi) ON DELETE CASCADE,
            FOREIGN KEY (id_produk) REFERENCES produk_stok(id_produk) ON DELETE SET NULL
        );

        CREATE TABLE IF NOT EXISTS pembayaran (
            id_pembayaran INTEGER PRIMARY KEY AUTOINCREMENT,
            id_transaksi INTEGER NOT NULL,
            metode_bayar VARCHAR(25) NOT NULL CHECK (metode_bayar IN ('cash','transfer_bca','transfer_mandiri','debit','kredit')),
            nominal_bayar BIGINT NOT NULL DEFAULT 0,
            status_setor_bank VARCHAR(15) NOT NULL DEFAULT 'rekening' CHECK (status_setor_bank IN ('rekening','belum_setor','sudah_setor')),
            waktu_bayar DATETIME NOT NULL,
            FOREIGN KEY (id_transaksi) REFERENCES transaksi(id_transaksi) ON DELETE CASCADE
        );
    ");

    $check = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($check > 0) {
        return;
    }

    $now = '2026-12-27 10:30:00';
    $ownerHash = password_hash('owner123', PASSWORD_DEFAULT);
    $kasirHash = password_hash('kasir123', PASSWORD_DEFAULT);

    // 1. Seed Users (Andi C Akbar = Owner; Nita, Wulan, Vita = Kasir sesuai Laporan KP)
    $uStmt = $pdo->prepare("INSERT INTO users (nama_lengkap, username, password_hash, role, aktif, created_at) VALUES (?,?,?,?,1,?)");
    $users = [
        ['Andi C Akbar', 'andi', $ownerHash, 'owner'],
        ['Nita',         'nita', $kasirHash, 'kasir'],
        ['Wulan',        'wulan', $kasirHash, 'kasir'],
        ['Vita',         'vita', $kasirHash, 'kasir'],
    ];
    foreach ($users as $u) {
        $uStmt->execute([$u[0], $u[1], $u[2], $u[3], $now]);
    }

    // 2. Seed Produk Stok (Integrasi Modul Inventaris — Ananda Nayla Rizkiah)
    $pStmt = $pdo->prepare("INSERT INTO produk_stok (merek_tipe, warna_memori, kondisi, kategori_produk, imei_sn, sumber_supplier, harga_modal, harga_jual, status_stok, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)");
    $produk = [
        // Unit HP/Gadget yang sudah terjual (untuk riwayat transaksi realistis)
        ['iPhone 17 Pro',              '256GB Blue',                 'new',    'hp_new',    '357017913487594', 'Distributor Resmi Jakarta', 22250000, 23500000, 'sold',   '2026-12-20 11:00:00'],
        ['Samsung Galaxy S25 Ultra',   '512GB Titanium Gray',        'new',    'hp_new',    '358912044510293', 'SEIN Partner Fatmawati',    20400000, 21750000, 'sold',   '2026-12-20 11:15:00'],
        ['iPhone 15 Pro Max',          '256GB Natural Titanium',     'second', 'hp_second', '354820193746512', 'Trade-In Customer',         14800000, 15900000, 'sold',   '2026-12-21 12:00:00'],
        ['MacBook Pro M1 13"',         '8/256GB Space Gray',         'second', 'hp_second', 'C02F821MQ05D',    'Supplier Roxy Mas',         10200000, 11400000, 'sold',   '2026-12-22 10:45:00'],
        ['iPhone 14 Pro Max',          '256GB Deep Purple',          'second', 'hp_second', '352918475601928', 'Trade-In Customer',         11500000, 12600000, 'booked', '2026-12-23 13:20:00'],
        ['Xiaomi Redmi Note 14 Pro 5G','256GB Midnight Black',       'new',    'hp_new',    '867419052831047', 'Distributor Xiaomi Jaksel',  4150000,  4650000, 'sold',   '2026-12-23 15:00:00'],
        ['iPhone 16 Pro',              '256GB Desert Titanium',      'new',    'hp_new',    '356190482736154', 'Distributor Resmi Jakarta', 19300000, 20500000, 'sold',   '2026-12-24 11:00:00'],

        // Unit HP/Gadget READY untuk dijual di POS
        ['iPhone 17 Pro',              '512GB Natural Titanium',     'new',    'hp_new',    '357017913889011', 'Distributor Resmi Jakarta', 25800000, 27200000, 'ready',  '2026-12-24 14:00:00'],
        ['iPhone 17 Air',              '256GB Starlight',            'new',    'hp_new',    '357018220194857', 'Distributor Resmi Jakarta', 17900000, 18950000, 'ready',  '2026-12-25 10:40:00'],
        ['iPhone 16 Pro Max',          '256GB Black Titanium',       'new',    'hp_new',    '356190884726190', 'Distributor Resmi Jakarta', 21000000, 22300000, 'ready',  '2026-12-25 11:00:00'],
        ['iPhone 16e',                 '128GB White',                'second', 'hp_second', '355901238475610', 'Supplier Roxy Mas',          7600000,  8450000, 'ready',  '2026-12-25 11:30:00'],
        ['iPhone 15 Pro',              '128GB Blue Titanium',        'second', 'hp_second', '354719283645019', 'Trade-In Customer',         11900000, 12950000, 'ready',  '2026-12-25 12:15:00'],
        ['Samsung Galaxy Z Fold 7',    '1TB Jetblack',               'new',    'hp_new',    '359102837465910', 'SEIN Partner Fatmawati',    28900000, 30500000, 'ready',  '2026-12-26 10:35:00'],
        ['Samsung Galaxy S25',         '256GB Icyblue',              'new',    'hp_new',    '358912098712345', 'SEIN Partner Fatmawati',    12600000, 13650000, 'ready',  '2026-12-26 11:00:00'],
        ['Samsung Galaxy Tab S9',      '128GB Graphite',             'second', 'hp_second', 'R52W4098KLP',     'Supplier ITC Ambassador',    7400000,  8250000, 'ready',  '2026-12-26 11:45:00'],
        ['iPad Air M2 11"',            '128GB Blue',                 'new',    'hp_new',    'DLXMQ92817H',     'Distributor Resmi Jakarta',  9250000, 10100000, 'ready',  '2026-12-26 13:00:00'],
        ['Redmi Pad SE',               '128GB Lavender Purple',      'new',    'hp_new',    '867901234987651', 'Distributor Xiaomi Jaksel',  1950000,  2299000, 'ready',  '2026-12-26 14:20:00'],
        ['Vivo V40 5G',                '256GB Chrome Purple',        'new',    'hp_new',    '864310982736455', 'Distributor Vivo Jaksel',    5450000,  5999000, 'ready',  '2026-12-26 15:10:00'],
        ['Apple Watch Series 10',      '46mm Jet Black GPS',         'new',    'hp_new',    'GY9K21048F2Q',    'Distributor Resmi Jakarta',  6400000,  7100000, 'ready',  '2026-12-27 10:30:00'],

        // Aksesori & Layanan (stok berulang — tidak berubah jadi sold)
        ['Adaptor Apple 20W USB-C Original', 'Putih • Original',     'new',    'acc',       null, 'Supplier Aksesori Glodok',  240000,  375000, 'ready', '2026-12-20 10:00:00'],
        ['Kabel USB-C to Lightning 1m',      'Original Braided',     'new',    'acc',       null, 'Supplier Aksesori Glodok',  165000,  275000, 'ready', '2026-12-20 10:00:00'],
        ['Tempered Glass Premium',           'All Type Full Cover',  'new',    'acc',       null, 'Supplier Aksesori Glodok',   30000,  100000, 'ready', '2026-12-20 10:00:00'],
        ['Clear Case MagSafe',               'iPhone Series',        'new',    'acc',       null, 'Supplier Aksesori Glodok',   45000,  150000, 'ready', '2026-12-20 10:00:00'],
        ['Jasa Pindah Data Lengkap',         'WhatsApp + Galeri',    'new',    'service',   null, 'Internal Avega Pro',             0,  200000, 'ready', '2026-12-20 10:00:00'],
        ['Ganti LCD iPhone Original',        'Unit & Pemasangan',    'new',    'service',   null, 'Teknisi Internal',          650000,  950000, 'ready', '2026-12-20 10:00:00'],
        ['Ganti Baterai High Capacity',      'Unit & Pemasangan',    'new',    'service',   null, 'Teknisi Internal',          220000,  450000, 'ready', '2026-12-20 10:00:00'],
        ['Ganti Back Door / Konektor',       'All Smartphone',       'new',    'service',   null, 'Teknisi Internal',          180000,  375000, 'ready', '2026-12-20 10:00:00'],
    ];
    foreach ($produk as $p) {
        $pStmt->execute($p);
    }

    // 3. Helper insert transaksi lengkap
    $txStmt = $pdo->prepare("INSERT INTO transaksi (no_nota, tanggal_transaksi, id_user, nama_pembeli, no_wa_pembeli, status_transaksi, total_tagihan, total_dp, catatan_garansi, catatan_tambahan) VALUES (?,?,?,?,?,?,?,?,?,?)");
    $dtStmt = $pdo->prepare("INSERT INTO detail_transaksi (id_transaksi, id_produk, kategori_item, nama_item_snapshot, imei_sn_snapshot, qty, harga_modal_snapshot, harga_jual, subtotal_profit) VALUES (?,?,?,?,?,?,?,?,?)");
    $pbStmt = $pdo->prepare("INSERT INTO pembayaran (id_transaksi, metode_bayar, nominal_bayar, status_setor_bank, waktu_bayar) VALUES (?,?,?,?,?)");

    $seedTx = [
        // INV-202612-0001 — Contoh tepat seperti Wireframe Gambar 5.3!
        [
            'no_nota' => 'INV-202612-0001',
            'tgl' => '2026-12-26 14:32:00',
            'id_user' => 2, // Nita
            'pembeli' => 'Budi Santoso',
            'wa' => '081288994411',
            'status' => 'lunas',
            'dp' => 0,
            'catatan' => '',
            'items' => [
                [1, 'hp_new',     'iPhone 17 Pro 256GB Blue',      '357017913487594', 1, 22250000, 23500000],
                [null, 'bonus_free', 'Free Tempered Glass & Case', null,              1,    75000,        0],
                [24, 'service',   'Jasa Pindah Data Lengkap',      null,              1,        0,   200000],
            ],
            'bayar' => [
                ['transfer_bca', 23700000, 'rekening', '2026-12-26 14:32:00'],
            ],
        ],
        // INV-202612-0002 — Samsung S25 Ultra (Transfer Mandiri)
        [
            'no_nota' => 'INV-202612-0002',
            'tgl' => '2026-12-26 17:15:00',
            'id_user' => 3, // Wulan
            'pembeli' => 'Bu Farah',
            'wa' => '081311223344',
            'status' => 'lunas',
            'dp' => 0,
            'catatan' => 'Pengiriman via kurir instan area Kebayoran Baru.',
            'items' => [
                [2, 'hp_new',     'Samsung Galaxy S25 Ultra 512GB Titanium Gray', '358912044510293', 1, 20400000, 21750000],
                [20, 'acc',       'Adaptor Apple 20W USB-C Original',             null,              1,   240000,   375000],
                [null, 'ongkir',  'Ongkos Kirim Delivery Order',                   null,              1,    35000,    50000],
            ],
            'bayar' => [
                ['transfer_mandiri', 22175000, 'rekening', '2026-12-26 17:15:00'],
            ],
        ],
        // INV-202612-0003 — Trade-In Unit Second + Split Payment (Cash Sudah Setor + Transfer BCA)
        [
            'no_nota' => 'INV-202612-0003',
            'tgl' => '2026-12-26 19:05:00',
            'id_user' => 1, // Andi C Akbar
            'pembeli' => 'Rizky Pratama',
            'wa' => '085677889900',
            'status' => 'trade_in',
            'dp' => 0,
            'catatan' => 'Tukar tambah dengan iPhone 13 128GB (dinilai Rp6.000.000, sisa bayar langsung).',
            'items' => [
                [3, 'hp_second',  'iPhone 15 Pro Max 256GB Natural Titanium', '354820193746512', 1, 14800000, 15900000],
                [null, 'bonus_free', 'Free Tempered Glass Premium',           null,              1,    30000,        0],
            ],
            'bayar' => [
                ['transfer_bca', 10900000, 'rekening',    '2026-12-26 19:05:00'],
                ['cash',          5000000, 'sudah_setor', '2026-12-26 19:05:00'],
            ],
        ],
        // INV-202612-0004 — Booking / DP Unit Second
        [
            'no_nota' => 'INV-202612-0004',
            'tgl' => '2026-12-27 11:20:00',
            'id_user' => 4, // Vita
            'pembeli' => 'Dina Marlina',
            'wa' => '087899001122',
            'status' => 'booking_dp',
            'dp' => 2500000,
            'catatan' => 'Rencana pelunasan maksimal 29 Desember 2026 di toko.',
            'items' => [
                [5, 'hp_second', 'iPhone 14 Pro Max 256GB Deep Purple', '352918475601928', 1, 11500000, 12600000],
            ],
            'bayar' => [
                ['transfer_bca', 2500000, 'rekening', '2026-12-27 11:20:00'],
            ],
        ],
        // INV-202612-0005 — Penjualan Hari Ini (Cash belum setor bank untuk uji rekonsiliasi tutup toko)
        [
            'no_nota' => 'INV-202612-0005',
            'tgl' => '2026-12-27 13:10:00',
            'id_user' => 2, // Nita
            'pembeli' => 'Hendra Wijaya',
            'wa' => '081944556677',
            'status' => 'lunas',
            'dp' => 0,
            'catatan' => '',
            'items' => [
                [6, 'hp_new', 'Xiaomi Redmi Note 14 Pro 5G 256GB', '867419052831047', 1, 4150000, 4650000],
                [22, 'acc',   'Tempered Glass Premium',             null,              1,   30000,  100000],
                [23, 'acc',   'Clear Case MagSafe',                 null,              1,   45000,  150000],
            ],
            'bayar' => [
                ['cash', 4900000, 'belum_setor', '2026-12-27 13:10:00'],
            ],
        ],
        // INV-202612-0006 — Penjualan Hari Ini (MacBook Second + Debit)
        [
            'no_nota' => 'INV-202612-0006',
            'tgl' => '2026-12-27 15:40:00',
            'id_user' => 3, // Wulan
            'pembeli' => 'Arif Hidayat',
            'wa' => '082133445566',
            'status' => 'lunas',
            'dp' => 0,
            'catatan' => '',
            'items' => [
                [4, 'hp_second', 'MacBook Pro M1 13" 8/256GB Space Gray', 'C02F821MQ05D', 1, 10200000, 11400000],
                [24, 'service',  'Jasa Pindah Data Lengkap',               null,           1,        0,   200000],
            ],
            'bayar' => [
                ['debit', 11600000, 'rekening', '2026-12-27 15:40:00'],
            ],
        ],
        // INV-202612-0007 — Penjualan Hari Ini (iPhone 16 Pro New + Bonus + Kredit)
        [
            'no_nota' => 'INV-202612-0007',
            'tgl' => '2026-12-27 17:25:00',
            'id_user' => 2, // Nita
            'pembeli' => 'Nadia Kusuma',
            'wa' => '081266778899',
            'status' => 'lunas',
            'dp' => 0,
            'catatan' => '',
            'items' => [
                [7, 'hp_new',        'iPhone 16 Pro 256GB Desert Titanium', '356190482736154', 1, 19300000, 20500000],
                [null, 'bonus_free', 'Free Tempered Glass & Clear Case',    null,              1,    75000,        0],
                [20, 'acc',          'Adaptor Apple 20W USB-C Original',    null,              1,   240000,   375000],
            ],
            'bayar' => [
                ['kredit', 20875000, 'rekening', '2026-12-27 17:25:00'],
            ],
        ],
        // INV-202612-0008 — Servis Saja Hari Ini (Cash belum setor)
        [
            'no_nota' => 'INV-202612-0008',
            'tgl' => '2026-12-27 18:50:00',
            'id_user' => 4, // Vita
            'pembeli' => 'Bagas Saputra',
            'wa' => '085211002233',
            'status' => 'lunas',
            'dp' => 0,
            'catatan' => '',
            'items' => [
                [25, 'service', 'Ganti LCD iPhone Original', null, 1, 650000, 950000],
            ],
            'bayar' => [
                ['cash', 950000, 'belum_setor', '2026-12-27 18:50:00'],
            ],
        ],
    ];

    foreach ($seedTx as $tx) {
        $total = 0;
        $hasNew = false;
        $hasSecond = false;
        $hasService = false;
        foreach ($tx['items'] as $it) {
            $total += ($it[6] * $it[4]);
            if ($it[1] === 'hp_new') $hasNew = true;
            if ($it[1] === 'hp_second') $hasSecond = true;
            if ($it[1] === 'service') $hasService = true;
        }
        $garansi = build_warranty_text($hasNew, $hasSecond, $hasService);
        $txStmt->execute([
            $tx['no_nota'], $tx['tgl'], $tx['id_user'], $tx['pembeli'], $tx['wa'],
            $tx['status'], $total, $tx['dp'], $garansi, $tx['catatan']
        ]);
        $idTx = (int) $pdo->lastInsertId();

        foreach ($tx['items'] as $it) {
            $profit = ($it[6] - $it[5]) * $it[4];
            $dtStmt->execute([$idTx, $it[0], $it[1], $it[2], $it[3], $it[4], $it[5], $it[6], $profit]);
        }
        foreach ($tx['bayar'] as $b) {
            $pbStmt->execute([$idTx, $b[0], $b[1], $b[2], $b[3]]);
        }
    }
}

