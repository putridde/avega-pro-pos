-- =====================================================================
-- Avega Pro (Mobile Solution) — Sistem Informasi Kasir & Nota Digital
-- Schema MySQL (Siap impor di phpMyAdmin / XAMPP)
-- Sesuai ERD Gambar 5.2 & Tabel 5.2 - 5.5 Laporan Kerja Praktik
-- Penulis: Dede Putri Ramadhani (41824010074)
-- Integrasi Modul Inventaris: Ananda Nayla Rizkiah
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `avega_pro`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `avega_pro`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `pembayaran`;
DROP TABLE IF EXISTS `detail_transaksi`;
DROP TABLE IF EXISTS `transaksi`;
DROP TABLE IF EXISTS `produk_stok`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- Tabel 5.2: users (Akun dan Hak Akses)
CREATE TABLE `users` (
  `id_user` INT AUTO_INCREMENT PRIMARY KEY,
  `nama_lengkap` VARCHAR(100) NOT NULL,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('owner','kasir') NOT NULL DEFAULT 'kasir',
  `aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel Integrasi Modul Inventaris (produk_stok)
CREATE TABLE `produk_stok` (
  `id_produk` INT AUTO_INCREMENT PRIMARY KEY,
  `merek_tipe` VARCHAR(120) NOT NULL,
  `warna_memori` VARCHAR(80) NOT NULL,
  `kondisi` ENUM('new','second') NOT NULL DEFAULT 'new',
  `kategori_produk` ENUM('hp_new','hp_second','acc','service') NOT NULL DEFAULT 'hp_new',
  `imei_sn` VARCHAR(50) NULL,
  `sumber_supplier` VARCHAR(100) NULL,
  `harga_modal` BIGINT NOT NULL DEFAULT 0,
  `harga_jual` BIGINT NOT NULL DEFAULT 0,
  `status_stok` ENUM('ready','booked','sold') NOT NULL DEFAULT 'ready',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_produk_status` (`status_stok`),
  INDEX `idx_produk_imei` (`imei_sn`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel 5.3: transaksi (Header Nota Penjualan)
CREATE TABLE `transaksi` (
  `id_transaksi` INT AUTO_INCREMENT PRIMARY KEY,
  `no_nota` VARCHAR(30) NOT NULL UNIQUE,
  `tanggal_transaksi` DATETIME NOT NULL,
  `id_user` INT NOT NULL,
  `nama_pembeli` VARCHAR(100) NOT NULL,
  `no_wa_pembeli` VARCHAR(25) NOT NULL,
  `status_transaksi` ENUM('lunas','booking_dp','trade_in','batal') NOT NULL DEFAULT 'lunas',
  `total_tagihan` BIGINT NOT NULL DEFAULT 0,
  `total_dp` BIGINT NOT NULL DEFAULT 0,
  `catatan_garansi` TEXT NOT NULL,
  `catatan_tambahan` TEXT NULL,
  INDEX `idx_tx_tanggal` (`tanggal_transaksi`),
  INDEX `idx_tx_status` (`status_transaksi`),
  CONSTRAINT `fk_transaksi_user` FOREIGN KEY (`id_user`) REFERENCES `users`(`id_user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel 5.4: detail_transaksi (Rincian Item per Nota)
CREATE TABLE `detail_transaksi` (
  `id_detail` INT AUTO_INCREMENT PRIMARY KEY,
  `id_transaksi` INT NOT NULL,
  `id_produk` INT NULL,
  `kategori_item` ENUM('hp_new','hp_second','acc','service','ongkir','bonus_free') NOT NULL,
  `nama_item_snapshot` VARCHAR(150) NOT NULL,
  `imei_sn_snapshot` VARCHAR(50) NULL,
  `qty` INT NOT NULL DEFAULT 1,
  `harga_modal_snapshot` BIGINT NOT NULL DEFAULT 0,
  `harga_jual` BIGINT NOT NULL DEFAULT 0,
  `subtotal_profit` BIGINT NOT NULL DEFAULT 0,
  INDEX `idx_dt_imei` (`imei_sn_snapshot`),
  CONSTRAINT `fk_detail_transaksi` FOREIGN KEY (`id_transaksi`) REFERENCES `transaksi`(`id_transaksi`) ON DELETE CASCADE,
  CONSTRAINT `fk_detail_produk` FOREIGN KEY (`id_produk`) REFERENCES `produk_stok`(`id_produk`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel 5.5: pembayaran (Rincian Metode Bayar)
CREATE TABLE `pembayaran` (
  `id_pembayaran` INT AUTO_INCREMENT PRIMARY KEY,
  `id_transaksi` INT NOT NULL,
  `metode_bayar` ENUM('cash','transfer_bca','transfer_mandiri','debit','kredit') NOT NULL,
  `nominal_bayar` BIGINT NOT NULL DEFAULT 0,
  `status_setor_bank` ENUM('rekening','belum_setor','sudah_setor') NOT NULL DEFAULT 'rekening',
  `waktu_bayar` DATETIME NOT NULL,
  CONSTRAINT `fk_pembayaran_transaksi` FOREIGN KEY (`id_transaksi`) REFERENCES `transaksi`(`id_transaksi`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- DATA AWAL (SEED)
-- Akun Demo:
--   Owner : username `andi`  | password `owner123`
--   Kasir : username `nita`  | password `kasir123`
--   Kasir : username `wulan` | password `kasir123`
--   Kasir : username `vita`  | password `kasir123`
-- =====================================================================

INSERT INTO `users` (`id_user`, `nama_lengkap`, `username`, `password_hash`, `role`, `aktif`, `created_at`) VALUES
(1, 'Andi C Akbar', 'andi',  '$2y$10$D.erlA7jvuUPQrI100o2neF113IHShkBroYyaxy7NdlMZHNCefy32', 'owner', 1, '2026-12-27 10:30:00'),
(2, 'Nita',         'nita',  '$2y$10$SbxeQwzC9DfDSydQysx2dOvoAfqDUsBuNr6tocHcpZpwfIMAIP9Fm', 'kasir', 1, '2026-12-27 10:30:00'),
(3, 'Wulan',        'wulan', '$2y$10$SbxeQwzC9DfDSydQysx2dOvoAfqDUsBuNr6tocHcpZpwfIMAIP9Fm', 'kasir', 1, '2026-12-27 10:30:00'),
(4, 'Vita',         'vita',  '$2y$10$SbxeQwzC9DfDSydQysx2dOvoAfqDUsBuNr6tocHcpZpwfIMAIP9Fm', 'kasir', 1, '2026-12-27 10:30:00');
-- Catatan: Hash bcrypt valid akan diperbarui otomatis sesaat setelah file ini di-generate.

INSERT INTO `produk_stok` (`id_produk`, `merek_tipe`, `warna_memori`, `kondisi`, `kategori_produk`, `imei_sn`, `sumber_supplier`, `harga_modal`, `harga_jual`, `status_stok`, `created_at`) VALUES
(1,  'iPhone 17 Pro',               '256GB Blue',             'new',    'hp_new',    '357017913487594', 'Distributor Resmi Jakarta', 22250000, 23500000, 'sold',   '2026-12-20 11:00:00'),
(2,  'Samsung Galaxy S25 Ultra',    '512GB Titanium Gray',    'new',    'hp_new',    '358912044510293', 'SEIN Partner Fatmawati',    20400000, 21750000, 'sold',   '2026-12-20 11:15:00'),
(3,  'iPhone 15 Pro Max',           '256GB Natural Titanium', 'second', 'hp_second', '354820193746512', 'Trade-In Customer',         14800000, 15900000, 'sold',   '2026-12-21 12:00:00'),
(4,  'MacBook Pro M1 13"',          '8/256GB Space Gray',     'second', 'hp_second', 'C02F821MQ05D',    'Supplier Roxy Mas',         10200000, 11400000, 'sold',   '2026-12-22 10:45:00'),
(5,  'iPhone 14 Pro Max',           '256GB Deep Purple',      'second', 'hp_second', '352918475601928', 'Trade-In Customer',         11500000, 12600000, 'booked', '2026-12-23 13:20:00'),
(6,  'Xiaomi Redmi Note 14 Pro 5G', '256GB Midnight Black',   'new',    'hp_new',    '867419052831047', 'Distributor Xiaomi Jaksel',  4150000,  4650000, 'sold',   '2026-12-23 15:00:00'),
(7,  'iPhone 16 Pro',               '256GB Desert Titanium',  'new',    'hp_new',    '356190482736154', 'Distributor Resmi Jakarta', 19300000, 20500000, 'sold',   '2026-12-24 11:00:00'),
(8,  'iPhone 17 Pro',               '512GB Natural Titanium', 'new',    'hp_new',    '357017913889011', 'Distributor Resmi Jakarta', 25800000, 27200000, 'ready',  '2026-12-24 14:00:00'),
(9,  'iPhone 17 Air',               '256GB Starlight',        'new',    'hp_new',    '357018220194857', 'Distributor Resmi Jakarta', 17900000, 18950000, 'ready',  '2026-12-25 10:40:00'),
(10, 'iPhone 16 Pro Max',           '256GB Black Titanium',   'new',    'hp_new',    '356190884726190', 'Distributor Resmi Jakarta', 21000000, 22300000, 'ready',  '2026-12-25 11:00:00'),
(11, 'iPhone 16e',                  '128GB White',            'second', 'hp_second', '355901238475610', 'Supplier Roxy Mas',          7600000,  8450000, 'ready',  '2026-12-25 11:30:00'),
(12, 'iPhone 15 Pro',               '128GB Blue Titanium',    'second', 'hp_second', '354719283645019', 'Trade-In Customer',         11900000, 12950000, 'ready',  '2026-12-25 12:15:00'),
(13, 'Samsung Galaxy Z Fold 7',     '1TB Jetblack',           'new',    'hp_new',    '359102837465910', 'SEIN Partner Fatmawati',    28900000, 30500000, 'ready',  '2026-12-26 10:35:00'),
(14, 'Samsung Galaxy S25',          '256GB Icyblue',          'new',    'hp_new',    '358912098712345', 'SEIN Partner Fatmawati',    12600000, 13650000, 'ready',  '2026-12-26 11:00:00'),
(15, 'Samsung Galaxy Tab S9',       '128GB Graphite',         'second', 'hp_second', 'R52W4098KLP',     'Supplier ITC Ambassador',    7400000,  8250000, 'ready',  '2026-12-26 11:45:00'),
(16, 'iPad Air M2 11"',             '128GB Blue',             'new',    'hp_new',    'DLXMQ92817H',     'Distributor Resmi Jakarta',  9250000, 10100000, 'ready',  '2026-12-26 13:00:00'),
(17, 'Redmi Pad SE',                '128GB Lavender Purple',  'new',    'hp_new',    '867901234987651', 'Distributor Xiaomi Jaksel',  1950000,  2299000, 'ready',  '2026-12-26 14:20:00'),
(18, 'Vivo V40 5G',                 '256GB Chrome Purple',    'new',    'hp_new',    '864310982736455', 'Distributor Vivo Jaksel',    5450000,  5999000, 'ready',  '2026-12-26 15:10:00'),
(19, 'Apple Watch Series 10',       '46mm Jet Black GPS',     'new',    'hp_new',    'GY9K21048F2Q',    'Distributor Resmi Jakarta',  6400000,  7100000, 'ready',  '2026-12-27 10:30:00'),
(20, 'Adaptor Apple 20W USB-C Original', 'Putih • Original',  'new',    'acc',       NULL,              'Supplier Aksesori Glodok',    240000,   375000, 'ready',  '2026-12-20 10:00:00'),
(21, 'Kabel USB-C to Lightning 1m',      'Original Braided',  'new',    'acc',       NULL,              'Supplier Aksesori Glodok',    165000,   275000, 'ready',  '2026-12-20 10:00:00'),
(22, 'Tempered Glass Premium',           'All Type Full Cover','new',   'acc',       NULL,              'Supplier Aksesori Glodok',     30000,   100000, 'ready',  '2026-12-20 10:00:00'),
(23, 'Clear Case MagSafe',               'iPhone Series',     'new',    'acc',       NULL,              'Supplier Aksesori Glodok',     45000,   150000, 'ready',  '2026-12-20 10:00:00'),
(24, 'Jasa Pindah Data Lengkap',         'WhatsApp + Galeri', 'new',    'service',   NULL,              'Internal Avega Pro',               0,   200000, 'ready',  '2026-12-20 10:00:00'),
(25, 'Ganti LCD iPhone Original',        'Unit & Pemasangan', 'new',    'service',   NULL,              'Teknisi Internal',            650000,   950000, 'ready',  '2026-12-20 10:00:00'),
(26, 'Ganti Baterai High Capacity',      'Unit & Pemasangan', 'new',    'service',   NULL,              'Teknisi Internal',            220000,   450000, 'ready',  '2026-12-20 10:00:00'),
(27, 'Ganti Back Door / Konektor',       'All Smartphone',    'new',    'service',   NULL,              'Teknisi Internal',            180000,   375000, 'ready',  '2026-12-20 10:00:00');

INSERT INTO `transaksi` (`id_transaksi`, `no_nota`, `tanggal_transaksi`, `id_user`, `nama_pembeli`, `no_wa_pembeli`, `status_transaksi`, `total_tagihan`, `total_dp`, `catatan_garansi`, `catatan_tambahan`) VALUES
(1, 'INV-202612-0001', '2026-12-26 14:32:00', 2, 'Budi Santoso', '081288994411', 'lunas', 23700000, 0, 'Unit Baru (New): Garansi toko 1x24 jam sebelum aktivasi; setelah dibuka/aktivasi berlaku garansi resmi.\nLayanan Servis: Garansi jasa/pemasangan 7 hari untuk kendala yang sama.\nGaransi tidak mencakup: LCD pecah/retak, jatuh, kena cairan/air, baterai, spare part habis pakai, dan kerusakan akibat pemakaian.', ''),
(2, 'INV-202612-0002', '2026-12-26 17:15:00', 3, 'Bu Farah', '081311223344', 'lunas', 22175000, 0, 'Unit Baru (New): Garansi toko 1x24 jam sebelum aktivasi; setelah dibuka/aktivasi berlaku garansi resmi.\nGaransi tidak mencakup: LCD pecah/retak, jatuh, kena cairan/air, baterai, spare part habis pakai, dan kerusakan akibat pemakaian.', 'Pengiriman via kurir instan area Kebayoran Baru.'),
(3, 'INV-202612-0003', '2026-12-26 19:05:00', 1, 'Rizky Pratama', '085677889900', 'trade_in', 15900000, 0, 'Unit Second: Garansi toko 7 hari sejak tanggal transaksi (unit wajib sesuai IMEI/SN pada nota).\nGaransi tidak mencakup: LCD pecah/retak, jatuh, kena cairan/air, baterai, spare part habis pakai, dan kerusakan akibat pemakaian.', 'Tukar tambah dengan iPhone 13 128GB (dinilai Rp6.000.000, sisa bayar langsung).'),
(4, 'INV-202612-0004', '2026-12-27 11:20:00', 4, 'Dina Marlina', '087899001122', 'booking_dp', 12600000, 2500000, 'Unit Second: Garansi toko 7 hari sejak tanggal transaksi (unit wajib sesuai IMEI/SN pada nota).\nGaransi tidak mencakup: LCD pecah/retak, jatuh, kena cairan/air, baterai, spare part habis pakai, dan kerusakan akibat pemakaian.', 'Rencana pelunasan maksimal 29 Desember 2026 di toko.'),
(5, 'INV-202612-0005', '2026-12-27 13:10:00', 2, 'Hendra Wijaya', '081944556677', 'lunas', 4900000, 0, 'Unit Baru (New): Garansi toko 1x24 jam sebelum aktivasi; setelah dibuka/aktivasi berlaku garansi resmi.\nGaransi tidak mencakup: LCD pecah/retak, jatuh, kena cairan/air, baterai, spare part habis pakai, dan kerusakan akibat pemakaian.', ''),
(6, 'INV-202612-0006', '2026-12-27 15:40:00', 3, 'Arif Hidayat', '082133445566', 'lunas', 11600000, 0, 'Unit Second: Garansi toko 7 hari sejak tanggal transaksi (unit wajib sesuai IMEI/SN pada nota).\nLayanan Servis: Garansi jasa/pemasangan 7 hari untuk kendala yang sama.\nGaransi tidak mencakup: LCD pecah/retak, jatuh, kena cairan/air, baterai, spare part habis pakai, dan kerusakan akibat pemakaian.', ''),
(7, 'INV-202612-0007', '2026-12-27 17:25:00', 2, 'Nadia Kusuma', '081266778899', 'lunas', 20875000, 0, 'Unit Baru (New): Garansi toko 1x24 jam sebelum aktivasi; setelah dibuka/aktivasi berlaku garansi resmi.\nGaransi tidak mencakup: LCD pecah/retak, jatuh, kena cairan/air, baterai, spare part habis pakai, dan kerusakan akibat pemakaian.', ''),
(8, 'INV-202612-0008', '2026-12-27 18:50:00', 4, 'Bagas Saputra', '085211002233', 'lunas', 950000, 0, 'Layanan Servis: Garansi jasa/pemasangan 7 hari untuk kendala yang sama.', '');

INSERT INTO `detail_transaksi` (`id_transaksi`, `id_produk`, `kategori_item`, `nama_item_snapshot`, `imei_sn_snapshot`, `qty`, `harga_modal_snapshot`, `harga_jual`, `subtotal_profit`) VALUES
(1, 1,    'hp_new',     'iPhone 17 Pro 256GB Blue',                     '357017913487594', 1, 22250000, 23500000, 1250000),
(1, NULL, 'bonus_free', 'Free Tempered Glass & Case',                   NULL,              1,    75000,        0,  -75000),
(1, 24,   'service',    'Jasa Pindah Data Lengkap',                     NULL,              1,        0,   200000,  200000),
(2, 2,    'hp_new',     'Samsung Galaxy S25 Ultra 512GB Titanium Gray', '358912044510293', 1, 20400000, 21750000, 1350000),
(2, 20,   'acc',        'Adaptor Apple 20W USB-C Original',             NULL,              1,   240000,   375000,  135000),
(2, NULL, 'ongkir',     'Ongkos Kirim Delivery Order',                  NULL,              1,    35000,    50000,   15000),
(3, 3,    'hp_second',  'iPhone 15 Pro Max 256GB Natural Titanium',     '354820193746512', 1, 14800000, 15900000, 1100000),
(3, NULL, 'bonus_free', 'Free Tempered Glass Premium',                  NULL,              1,    30000,        0,  -30000),
(4, 5,    'hp_second',  'iPhone 14 Pro Max 256GB Deep Purple',          '352918475601928', 1, 11500000, 12600000, 1100000),
(5, 6,    'hp_new',     'Xiaomi Redmi Note 14 Pro 5G 256GB',            '867419052831047', 1,  4150000,  4650000,  500000),
(5, 22,   'acc',        'Tempered Glass Premium',                       NULL,              1,    30000,   100000,   70000),
(5, 23,   'acc',        'Clear Case MagSafe',                           NULL,              1,    45000,   150000,  105000),
(6, 4,    'hp_second',  'MacBook Pro M1 13" 8/256GB Space Gray',        'C02F821MQ05D',    1, 10200000, 11400000, 1200000),
(6, 24,   'service',    'Jasa Pindah Data Lengkap',                     NULL,              1,        0,   200000,  200000),
(7, 7,    'hp_new',     'iPhone 16 Pro 256GB Desert Titanium',          '356190482736154', 1, 19300000, 20500000, 1200000),
(7, NULL, 'bonus_free', 'Free Tempered Glass & Clear Case',             NULL,              1,    75000,        0,  -75000),
(7, 20,   'acc',        'Adaptor Apple 20W USB-C Original',             NULL,              1,   240000,   375000,  135000),
(8, 25,   'service',    'Ganti LCD iPhone Original',                    NULL,              1,   650000,   950000,  300000);

INSERT INTO `pembayaran` (`id_transaksi`, `metode_bayar`, `nominal_bayar`, `status_setor_bank`, `waktu_bayar`) VALUES
(1, 'transfer_bca',     23700000, 'rekening',    '2026-12-26 14:32:00'),
(2, 'transfer_mandiri', 22175000, 'rekening',    '2026-12-26 17:15:00'),
(3, 'transfer_bca',     10900000, 'rekening',    '2026-12-26 19:05:00'),
(3, 'cash',              5000000, 'sudah_setor', '2026-12-26 19:05:00'),
(4, 'transfer_bca',      2500000, 'rekening',    '2026-12-27 11:20:00'),
(5, 'cash',              4900000, 'belum_setor', '2026-12-27 13:10:00'),
(6, 'debit',            11600000, 'rekening',    '2026-12-27 15:40:00'),
(7, 'kredit',           20875000, 'rekening',    '2026-12-27 17:25:00'),
(8, 'cash',               950000, 'belum_setor', '2026-12-27 18:50:00');
