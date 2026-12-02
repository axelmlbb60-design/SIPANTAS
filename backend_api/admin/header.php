<?php
require_once __DIR__ . '/auth.php';
checkAdminAuth();

$currentUser = getLoggedInUser($pdo);
$adminRole = $_SESSION['admin_role'] ?? 'kelurahan';
$adminNama = $_SESSION['admin_nama'] ?? 'Petugas Kelurahan';
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?? 'Portal Web' ?> - SIPANTAS Kelurahan Laikang</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome 6 -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts Poppins -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --brand-primary: #1E3A8A;
            --brand-accent: #2563EB;
            --sidebar-width: 260px;
        }
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #F8FAFC;
            color: #1E293B;
            min-height: 100vh;
        }
        /* Sidebar Styling */
        #sidebar-wrapper {
            width: var(--sidebar-width);
            min-height: 100vh;
            background: #0F172A;
            position: fixed;
            top: 0;
            left: 0;
            z-index: 1000;
            transition: all 0.3s;
        }
        .sidebar-brand {
            padding: 24px 20px;
            border-bottom: 1px solid #1E293B;
        }
        .sidebar-nav {
            padding: 16px 12px;
            list-style: none;
            margin: 0;
        }
        .sidebar-nav .nav-item {
            margin-bottom: 6px;
        }
        .sidebar-nav .nav-link {
            color: #94A3B8;
            font-size: 13.5px;
            font-weight: 500;
            padding: 12px 16px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            transition: all 0.2s;
            text-decoration: none;
        }
        .sidebar-nav .nav-link i {
            width: 24px;
            font-size: 16px;
            margin-end: 12px;
        }
        .sidebar-nav .nav-link:hover {
            color: #ffffff;
            background: #1E293B;
        }
        .sidebar-nav .nav-link.active {
            color: #ffffff;
            background: linear-gradient(135deg, #1D4ED8 0%, #2563EB 100%);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.35);
        }
        /* Main Content */
        #page-content-wrapper {
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .top-navbar {
            background: #ffffff;
            border-bottom: 1px solid #E2E8F0;
            padding: 14px 28px;
            position: sticky;
            top: 0;
            z-index: 999;
        }
        .card-custom {
            background: #ffffff;
            border: 1px solid #E2E8F0;
            border-radius: 14px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.02);
            transition: all 0.2s;
        }
        .card-custom:hover {
            box-shadow: 0 6px 16px rgba(0,0,0,0.05);
        }
        .stat-icon-box {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }
        .badge-status {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        /* Custom modal preview styling */
        .preview-img-container {
            max-height: 420px;
            overflow-y: auto;
            border: 1px solid #E2E8F0;
            border-radius: 10px;
            padding: 10px;
            background: #F1F5F9;
            text-align: center;
        }
        .preview-img-container img {
            max-width: 100%;
            height: auto;
            border-radius: 6px;
        }
    </style>
</head>
<body>

<!-- Sidebar -->
<div id="sidebar-wrapper">
    <div class="sidebar-brand d-flex align-items-center">
        <div class="bg-primary text-white rounded-3 p-2 me-3 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
            <i class="fa-solid fa-landmark"></i>
        </div>
        <div>
            <div class="fw-bold text-white fs-6 mb-0">SIPANTAS</div>
            <div class="text-white-50" style="font-size: 11px;">Kelurahan Laikang</div>
        </div>
    </div>

    <ul class="sidebar-nav">
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'dashboard.php') ? 'active' : '' ?>" href="dashboard.php">
                <i class="fa-solid fa-chart-pie me-2"></i> Dashboard
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'surat.php') ? 'active' : '' ?>" href="surat.php">
                <i class="fa-solid fa-envelope-open-text me-2"></i> Monitoring Surat Masuk
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'antrean.php') ? 'active' : '' ?>" href="antrean.php">
                <i class="fa-solid fa-ticket me-2"></i> Antrean Loket Pelayanan
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'laporan.php') ? 'active' : '' ?>" href="laporan.php">
                <i class="fa-solid fa-bullhorn me-2"></i> Laporan Pengaduan
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'warga_kk.php') ? 'active' : '' ?>" href="warga_kk.php">
                <i class="fa-solid fa-address-card me-2"></i> Pangkalan Data Warga (KK)
            </a>
        </li>
        <?php if ($adminRole === 'admin'): ?>
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'petugas_kelurahan.php') ? 'active' : '' ?>" href="petugas_kelurahan.php">
                <i class="fa-solid fa-building-user me-2"></i> Kelola Petugas Kelurahan
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'pejabat_rtrw.php') ? 'active' : '' ?>" href="pejabat_rtrw.php">
                <i class="fa-solid fa-user-tie me-2"></i> Kelola Pejabat RT &amp; RW
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'pengguna.php') ? 'active' : '' ?>" href="pengguna.php">
                <i class="fa-solid fa-users-gear me-2"></i> Manajemen Semua Pengguna
            </a>
        </li>
        <?php endif; ?>
        <li class="nav-item mt-4 pt-3 border-top border-secondary">
            <a class="nav-link text-danger" href="logout.php" onclick="return confirm('Apakah Anda yakin ingin keluar?')">
                <i class="fa-solid fa-arrow-right-from-bracket me-2"></i> Keluar Portal
            </a>
        </li>
    </ul>
</div>

<!-- Main Content Area -->
<div id="page-content-wrapper">
    <!-- Top Navbar -->
    <nav class="top-navbar d-flex align-items-center justify-content-between">
        <div>
            <h5 class="fw-bold mb-0 text-dark"><?= $pageHeading ?? 'Dashboard Monitoring' ?></h5>
            <small class="text-muted">Kecamatan Biringkanaya, Kota Makassar · Sistem Pelayanan Administrasi Terpadu</small>
        </div>

        <div class="d-flex align-items-center gap-3">
            <div class="d-none d-md-block text-end">
                <div class="fw-semibold small text-dark"><?= htmlspecialchars($adminNama) ?></div>
                <div class="badge bg-primary-subtle text-primary text-uppercase" style="font-size: 10px;">
                    <?= htmlspecialchars($adminRole) ?>
                </div>
            </div>
            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 40px; height: 40px; font-weight: 600;">
                <?= strtoupper(substr($adminNama, 0, 1)) ?>
            </div>
        </div>
    </nav>

    <!-- Page Body Container -->
    <div class="container-fluid p-4">
