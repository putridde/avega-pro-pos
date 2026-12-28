<?php
/**
 * Avega Pro — Sistem Informasi Kasir & Nota Digital
 * Konfigurasi aplikasi, autentikasi RBAC, CSRF, dan fungsi bantu.
 */

if (session_status() === PHP_SESSION_NONE) {
    $currentSavePath = session_save_path();
    if ($currentSavePath === '' || !is_writable($currentSavePath)) {
        $fallbackPath = sys_get_temp_dir() . '/avega_pro_sessions';
        if (!is_dir($fallbackPath)) {
            @mkdir($fallbackPath, 0700, true);
        }
        if (is_dir($fallbackPath) && is_writable($fallbackPath)) {
            session_save_path($fallbackPath);
        }
    }
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}

date_default_timezone_set('Asia/Jakarta');

// Identitas resmi toko (sesuai Laporan KP Avega Pro)
define('APP_NAME', 'Avega Pro POS');
define('STORE_NAME', 'AVEGA PRO');
define('STORE_SUBTITLE', 'mobile solution');
define('STORE_TAGLINE', 'cellular sales, service, accessories, delivery order');
define('STORE_ADDRESS', 'ITC Fatmawati Lantai Dasar No. 124, Jakarta Selatan 12150');
define('STORE_PHONE', '0838 07 888 888 / 0888 8989 789');
define('STORE_WA_PRIMARY', '6283807888888');
define('STORE_SOCIAL', '@avegapro / avega.pro');
define('STORE_HOURS', 'Setiap hari 10.30 – 21.00 WIB');

// Label & konfigurasi kategori item
function get_category_labels(): array {
    return [
        'hp_new'     => 'Unit Baru',
        'hp_second'  => 'Unit Second',
        'acc'        => 'Aksesori',
        'service'    => 'Servis / Jasa',
        'ongkir'     => 'Ongkir',
        'bonus_free' => 'Bonus Free',
    ];
}

function get_category_label(string $key): string {
    return get_category_labels()[$key] ?? ucfirst(str_replace('_', ' ', $key));
}

function get_payment_labels(): array {
    return [
        'transfer_bca'     => 'Transfer BCA',
        'transfer_mandiri' => 'Transfer Mandiri',
        'cash'             => 'Cash',
        'debit'            => 'Debit',
        'kredit'           => 'Kredit',
    ];
}

function get_payment_label(string $key): string {
    return get_payment_labels()[$key] ?? ucfirst(str_replace('_', ' ', $key));
}

function get_tx_status_labels(): array {
    return [
        'lunas'      => 'Lunas',
        'booking_dp' => 'Booking / DP',
        'trade_in'   => 'Trade-In',
        'batal'      => 'Dibatalkan',
    ];
}

function get_tx_status_label(string $key): string {
    return get_tx_status_labels()[$key] ?? ucfirst($key);
}

/**
 * Format angka ke Rupiah Indonesia.
 */
function format_rp(int|float|null $amount): string {
    $val = (int) round((float) ($amount ?? 0));
    if ($val < 0) {
        return '-Rp' . number_format(abs($val), 0, ',', '.');
    }
    return 'Rp' . number_format($val, 0, ',', '.');
}

/**
 * Format tanggal Indonesia yang rapi dari DATETIME string.
 */
function format_tanggal(string $datetime, bool $withTime = true): string {
    $ts = strtotime($datetime);
    if ($ts === false) return $datetime;
    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'
    ];
    $d = date('d', $ts);
    $m = $bulan[(int) date('n', $ts)] ?? date('M', $ts);
    $y = date('Y', $ts);
    $str = "$d $m $y";
    if ($withTime) {
        $str .= ' ' . date('H:i', $ts);
    }
    return $str;
}

/**
 * Normalisasi nomor WhatsApp ke format 62xxxxxxxxx untuk tautan wa.me.
 */
function normalize_wa(string $phone): string {
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if ($digits === '') return '';
    if (str_starts_with($digits, '0')) {
        return '62' . substr($digits, 1);
    }
    if (str_starts_with($digits, '8')) {
        return '62' . $digits;
    }
    return $digits;
}

/**
 * Generate ketentuan garansi otomatis berdasarkan kategori item pada transaksi.
 */
function build_warranty_text(bool $hasNew, bool $hasSecond, bool $hasService, string $custom = ''): string {
    $lines = [];
    if ($hasNew) {
        $lines[] = 'Unit Baru (New): Garansi toko 1x24 jam sebelum aktivasi; setelah dibuka/aktivasi berlaku garansi resmi.';
    }
    if ($hasSecond) {
        $lines[] = 'Unit Second: Garansi toko 7 hari sejak tanggal transaksi (unit wajib sesuai IMEI/SN pada nota).';
    }
    if ($hasService) {
        $lines[] = 'Layanan Servis: Garansi jasa/pemasangan 7 hari untuk kendala yang sama.';
    }
    if ($hasNew || $hasSecond) {
        $lines[] = 'Garansi tidak mencakup: LCD pecah/retak, jatuh, kena cairan/air, baterai, spare part habis pakai, dan kerusakan akibat pemakaian.';
    }
    if (!$lines) {
        $lines[] = 'Barang/aksesori yang sudah dibeli mohon dicek kembali. Klaim berlaku dengan menunjukkan nota digital ini.';
    }
    if (trim($custom) !== '') {
        $lines[] = 'Catatan: ' . trim($custom);
    }
    return implode("\n", $lines);
}

/**
 * Escaping HTML aman.
 */
function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * CSRF protection helpers.
 */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool {
    return !empty($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Flash notification helpers.
 */
function set_flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

/**
 * Auth & RBAC helpers.
 */
function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool {
    return isset($_SESSION['user']['id_user']);
}

function is_owner(): bool {
    return is_logged_in() && ($_SESSION['user']['role'] ?? '') === 'owner';
}

function require_login(): void {
    if (!is_logged_in()) {
        $next = urlencode($_SERVER['REQUEST_URI'] ?? 'index.php');
        header('Location: login.php?next=' . $next);
        exit;
    }
}

function require_owner(bool $isJson = false): void {
    require_login();
    if (!is_owner()) {
        http_response_code(403);
        if ($isJson) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Akses ditolak: fitur ini khusus untuk Owner.']);
            exit;
        }
        $pageTitle = 'Akses Ditolak';
        include __DIR__ . '/../includes/header.php';
        echo '<div class="card empty-state" style="margin-top:2rem;">
            <div class="empty-icon">🔒</div>
            <h2>Akses Terbatas (Khusus Owner)</h2>
            <p class="text-muted">Akun Anda berperan sebagai <strong>Kasir</strong>. Berdasarkan aturan Role-Based Access Control (RBAC) Avega Pro, halaman ini hanya dapat diakses oleh Pemilik Toko.</p>
            <a href="index.php" class="btn btn-primary" style="margin-top:1rem;">Kembali ke Dashboard</a>
        </div>';
        include __DIR__ . '/../includes/footer.php';
        exit;
    }
}

/**
 * Generate nomor nota otomatis unik: INV-YYYYMM-XXXX
 */
function generate_invoice_number(PDO $pdo, ?string $dateStr = null): string {
    $ym = $dateStr ? date('Ym', strtotime($dateStr)) : date('Ym');
    $prefix = "INV-{$ym}-";
    $stmt = $pdo->prepare("SELECT no_nota FROM transaksi WHERE no_nota LIKE ? ORDER BY no_nota DESC LIMIT 1");
    $stmt->execute([$prefix . '%']);
    $last = $stmt->fetchColumn();
    $nextNum = 1;
    if ($last && preg_match('/-(\d+)$/', (string)$last, $m)) {
        $nextNum = ((int)$m[1]) + 1;
    }
    return $prefix . str_pad((string)$nextNum, 4, '0', STR_PAD_LEFT);
}

/**
 * Base URL helper agar bekerja baik di root (php -S) maupun subfolder XAMPP.
 */
function active_nav(string $page): string {
    $current = basename($_SERVER['PHP_SELF'] ?? 'index.php');
    return $current === $page ? 'active' : '';
}
