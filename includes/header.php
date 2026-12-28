<?php
require_once __DIR__ . '/../config/config.php';
$user = current_user();
$isOwner = is_owner();
$flash = get_flash();
$pageTitle = $pageTitle ?? APP_NAME;
$searchVal = $_GET['q'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — <?= e(STORE_NAME) ?></title>
  <link rel="stylesheet" href="assets/css/style.css">
  <link rel="stylesheet" href="assets/css/print.css">
</head>
<body>
<div class="app-shell">
  <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

  <aside class="sidebar" id="sidebar">
    <a href="index.php" class="sidebar-brand">
      <div class="brand-mark">A</div>
      <div class="brand-text">
        <strong>AVEGA PRO</strong>
        <span>mobile solution • POS</span>
      </div>
    </a>

    <nav class="sidebar-nav">
      <div class="nav-section-label">Operasional Kasir</div>
      <a href="index.php" class="nav-link <?= active_nav('index.php') ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
        <span>Dashboard</span>
      </a>
      <a href="pos.php" class="nav-link <?= active_nav('pos.php') ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
        <span>Kasir / POS</span>
        <span class="nav-badge">Baru</span>
      </a>
      <a href="riwayat.php" class="nav-link <?= active_nav('riwayat.php') ?> <?= active_nav('nota.php') ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
        <span>Riwayat &amp; Nota</span>
      </a>

      <div class="nav-section-label">Stok &amp; Laporan</div>
      <a href="inventaris.php" class="nav-link <?= (active_nav('inventaris.php') && ($_GET['tab'] ?? 'stok') !== 'katalog') ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
        <span>Inventaris Unit</span>
      </a>
      <a href="inventaris.php?tab=katalog" class="nav-link <?= (active_nav('inventaris.php') && ($_GET['tab'] ?? '') === 'katalog') ? 'active' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
        <span>Katalog Tipe HP</span>
        <span class="nav-badge">695</span>
      </a>
      <a href="rekap.php" class="nav-link <?= active_nav('rekap.php') ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
        <span>Rekap &amp; Tutup Toko</span>
      </a>

      <?php if ($isOwner): ?>
      <div class="nav-section-label">Khusus Owner</div>
      <a href="users.php" class="nav-link <?= active_nav('users.php') ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        <span>Kelola Pengguna</span>
        <span class="nav-badge owner">Owner</span>
      </a>
      <?php endif; ?>
    </nav>

    <?php if ($user): ?>
    <div class="sidebar-footer">
      <div class="user-mini">
        <div class="user-avatar"><?= e(strtoupper(substr($user['nama_lengkap'], 0, 1))) ?></div>
        <div class="user-mini-info">
          <strong><?= e($user['nama_lengkap']) ?></strong>
          <span><?= $isOwner ? 'Pemilik Toko (Owner)' : 'Kasir / Pegawai Toko' ?></span>
        </div>
      </div>
      <a href="logout.php" class="btn-logout">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        Keluar
      </a>
    </div>
    <?php endif; ?>
  </aside>

  <div class="main-area">
    <header class="topbar">
      <div class="topbar-left">
        <button type="button" class="menu-toggle" id="menuToggle" aria-label="Buka menu">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
        </button>
        <h1 class="page-heading"><?= e($pageTitle) ?></h1>
      </div>

      <div class="topbar-right">
        <form action="riwayat.php" method="get" class="topbar-search">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          <input type="text" name="q" placeholder="Cari nota, IMEI, nama pembeli..." value="<?= active_nav('riwayat.php') ? e($searchVal) : '' ?>">
        </form>
        <?php if ($user): ?>
        <span class="role-pill <?= $isOwner ? 'owner' : 'kasir' ?>">
          <?= $isOwner ? 'OWNER' : 'KASIR' ?>
          <span class="role-extra">• <?= $isOwner ? 'Akses Penuh + Profit' : 'Modal Tersembunyi' ?></span>
        </span>
        <?php endif; ?>
      </div>
    </header>

    <main class="content">
      <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>">
        <span><?= e($flash['message']) ?></span>
        <button type="button" onclick="this.parentElement.remove()" style="background:none;border:none;font-size:18px;cursor:pointer;color:inherit;">&times;</button>
      </div>
      <?php endif; ?>

