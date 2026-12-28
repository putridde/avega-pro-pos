# Avega Pro POS — Sistem Informasi Kasir dan Nota Digital

Implementasi aplikasi web **Sistem Informasi Kasir dan Nota Digital Berbasis Web pada Avega Pro (Mobile Solution)** sesuai dokumen Laporan Kerja Praktik oleh **Dede Putri Ramadhani (41824010074)** — Program Studi Sistem Informasi, Fakultas Ilmu Komputer, Universitas Mercu Buana (2026).

## Identitas Toko
- **Nama Usaha**: Avega Pro (Mobile Solution)
- **Alamat**: ITC Fatmawati Lantai Dasar No. 124, Jakarta Selatan 12150
- **Telepon / WhatsApp**: 0838 07 888 888 / 0888 8989 789
- **Media Sosial**: `@avegapro` / `avega.pro`
- **Jam Operasional**: Setiap hari pukul 10.30 – 21.00 WIB

## Fitur Utama (FR-K01 s.d. FR-K09)
1. **Autentikasi & Role-Based Access Control (RBAC)** — Pemisahan ketat `owner` (Andi C Akbar) vs `kasir` (Nita, Wulan, Vita). Data **harga modal**, **sumber supplier**, dan **profit bersih** disembunyikan di sisi **server (SQL/HTML/JSON)** untuk akun Kasir.
2. **Pencarian Cepat Multi-Atribut** — Cari unit Ready, transaksi, nama pembeli, nomor WhatsApp, tipe item, atau IMEI/SN dalam satu search bar.
3. **Kasir (POS) Multi-Item** — Gabungkan Unit HP/Gadget (Ready dari tabel `produk_stok`), Aksesori, Bonus Free (`Rp0` dengan pelacakan modal otomatis), Jasa Servis/Pindah Data, dan Ongkir dalam **1 nomor nota**.
4. **Validasi Wajib Isi Data Kritis** — Tanggal otomatis dari sistem (mencegah typo seperti `26/1/0206`), nomor WhatsApp pembeli wajib diisi, dan IMEI/SN wajib untuk unit HP/Laptop.
5. **Sinkronisasi Status Stok Otomatis** — Saat transaksi disimpan, status unit otomatis berubah `ready` → `sold` (Lunas / Trade-In) atau `booked` (Booking / DP), dan kembali `ready` bila transaksi dibatalkan Owner.
6. **Nota Digital (E-Receipt) & Surat Serah Terima** — Format resmi Avega Pro (`INV-YYYYMM-XXXX`), ketentuan garansi otomatis (New vs Second), tombol **Cetak Nota**, **Unduh PDF**, dan **Kirim WhatsApp** (`wa.me`).
7. **Pembayaran Tunggal, Split/Campur & DP** — Mendukung `Transfer BCA`, `Transfer Mandiri`, `Cash`, `Debit`, dan `Kredit`, termasuk pelunasan sisa transaksi `Booking / DP`.
8. **Rekap Tutup Toko & Laporan Profit (Owner)** — Rekap harian/bulanan per metode bayar, rekonsiliasi setoran tunai `belum_setor` → `sudah_setor`, export CSV aman RBAC, serta laporan profit bersih termasuk item margin minus (`bonus_free`).
9. **Inventaris Stok & Kelola Pengguna** — Integrasi tabel `produk_stok` (modul Ananda Nayla Rizkiah) serta manajemen akun khusus Owner.

## Akun Demo Bawaan
| Peran | Nama | Username | Password |
|---|---|---|---|
| **Owner** | Andi C Akbar | `andi` | `owner123` |
| **Kasir** | Nita | `nita` | `kasir123` |
| **Kasir** | Wulan | `wulan` | `kasir123` |
| **Kasir** | Vita | `vita` | `kasir123` |

## Cara Menjalankan

### Opsi 1 — Langsung Jalan (Tanpa Setup MySQL)
Aplikasi menggunakan **dual-mode PDO** (`config/database.php`): jika MySQL belum aktif, sistem otomatis memakai SQLite (`database/avega_pro.sqlite`) yang terisi data awal lengkap.
```bash
/Applications/XAMPP/xamppfiles/bin/php -S 127.0.0.1:8080 -t /Users/macbookpro/Desktop/kp
```
Lalu buka **http://127.0.0.1:8080**.

### Opsi 2 — Menggunakan XAMPP + MySQL (phpMyAdmin)
1. Nyalakan **Apache** dan **MySQL** di XAMPP.
2. Buka **phpMyAdmin** → tab **Import** → pilih file `database/avega_pro.sql` → klik **Go**.
3. Salin/symlink folder ini ke `/Applications/XAMPP/xamppfiles/htdocs/avega-pro`.
4. Buka **http://localhost/avega-pro** (sistem otomatis terhubung ke database MySQL `avega_pro`).

## Struktur Basis Data (5 Tabel Relasional)
1. `users` — Akun pengguna & peran (`owner` / `kasir`), password ter-hash bcrypt.
2. `produk_stok` — Integrasi inventaris unit HP/gadget, aksesori, jasa, IMEI/SN, modal & status stok.
3. `transaksi` — Header nota penjualan otomatis (`INV-YYYYMM-XXXX`), kontak pembeli WA, status & garansi.
4. `detail_transaksi` — Rincian multi-item per nota, snapshot modal/jual & `subtotal_profit`.
5. `pembayaran` — Rincian metode pembayaran (tunggal/split) & status setor bank untuk Cash.

