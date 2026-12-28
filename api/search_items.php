<?php
/**
 * API Pencarian Cepat Item Inventaris (Ready) untuk POS.
 * RBAC KETAT: Kolom harga_modal & sumber_supplier hanya dikembalikan untuk Owner.
 */
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Belum login.']);
    exit;
}

$pdo = get_db();
$isOwner = is_owner();
$q = trim($_GET['q'] ?? '');
$cat = trim($_GET['kategori'] ?? 'all');

$cols = 'id_produk, merek_tipe, warna_memori, kondisi, kategori_produk, imei_sn, harga_jual, status_stok';
if ($isOwner) {
    $cols .= ', harga_modal, sumber_supplier';
}

$where = ["status_stok = 'ready'"];
$params = [];

if ($cat !== 'all' && in_array($cat, ['hp_new', 'hp_second', 'acc', 'service'], true)) {
    $where[] = 'kategori_produk = ?';
    $params[] = $cat;
}

if ($q !== '') {
    $where[] = '(LOWER(merek_tipe) LIKE ? OR LOWER(warna_memori) LIKE ? OR LOWER(COALESCE(imei_sn, \'\')) LIKE ?)';
    $like = '%' . strtolower($q) . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql = "SELECT $cols FROM produk_stok WHERE " . implode(' AND ', $where) . " ORDER BY kategori_produk ASC, merek_tipe ASC LIMIT 60";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Type cast bersih
foreach ($rows as &$r) {
    $r['id_produk'] = (int) $r['id_produk'];
    $r['harga_jual'] = (int) $r['harga_jual'];
    if ($isOwner) {
        $r['harga_modal'] = (int) $r['harga_modal'];
    }
}

echo json_encode(['ok' => true, 'role' => current_user()['role'], 'items' => $rows]);

