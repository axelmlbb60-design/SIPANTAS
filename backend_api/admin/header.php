<?php
require_once __DIR__ . '/auth.php';
checkAdminAuth();

$currentUser = getLoggedInUser($pdo);
$adminRole = $_SESSION['admin_role'] ?? 'kelurahan';
$adminNama = $_SESSION['admin_nama'] ?? ($currentUser['nama_lengkap'] ?? 'Petugas Kelurahan');
$adminKelurahan = $currentUser['kelurahan_label'] ?? ($_SESSION['admin_kelurahan'] ?? 'Kelurahan Laikang');
$adminKecamatan = $currentUser['kecamatan_label'] ?? ($_SESSION['admin_kecamatan'] ?? 'Kecamatan Biringkanaya');
$adminKota = !empty($currentUser['kota']) ? $currentUser['kota'] : 'Kota Makassar';
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Portal Web') ?> - SIPANTAS <?= htmlspecialchars($adminKelurahan) ?></title>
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
            --sidebar-width: 268px;
        }
        html {
            scroll-behavior: smooth;
        }
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #F8FAFC;
            color: #1E293B;
            min-height: 100vh;
            overflow-x: hidden;
        }
        /* Sidebar Styling with Independent Scroll */
        #sidebar-wrapper {
            width: var(--sidebar-width);
            height: 100vh;
            background: #0F172A;
            position: fixed;
            top: 0;
            left: 0;
            z-index: 1040;
            transition: transform 0.3s ease;
            overflow-y: auto;
            overflow-x: hidden;
            display: flex;
            flex-direction: column;
        }
        #sidebar-wrapper::-webkit-scrollbar {
            width: 5px;
        }
        #sidebar-wrapper::-webkit-scrollbar-thumb {
            background: #334155;
            border-radius: 10px;
        }
        .sidebar-brand {
            padding: 20px 18px;
            border-bottom: 1px solid #1E293B;
            flex-shrink: 0;
        }
        .sidebar-wilayah-box {
            margin: 12px 12px 0 12px;
            padding: 10px 12px;
            background: rgba(37, 99, 235, 0.14);
            border: 1px solid rgba(59, 130, 246, 0.3);
            border-radius: 10px;
            color: #CBD5E1;
            font-size: 11px;
            line-height: 1.45;
        }
        .sidebar-nav {
            padding: 14px 12px 24px 12px;
            list-style: none;
            margin: 0;
            flex: 1;
        }
        .sidebar-nav .nav-item {
            margin-bottom: 6px;
        }
        .sidebar-nav .nav-link {
            color: #94A3B8;
            font-size: 13.5px;
            font-weight: 500;
            padding: 11px 14px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            transition: all 0.2s;
            text-decoration: none;
        }
        .sidebar-nav .nav-link i {
            width: 24px;
            font-size: 15px;
            margin-right: 10px;
            text-align: center;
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
            transition: margin-left 0.3s ease;
        }
        .top-navbar {
            background: #ffffff;
            border-bottom: 1px solid #E2E8F0;
            padding: 12px 24px;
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
            flex-shrink: 0;
        }
        .badge-status {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        /* Balanced Left-Right Modal Footers & Action Rows */
        .modal-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
        }
        .btn-action-pair {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
        }
        .btn-action-pair > * {
            flex: 1;
        }
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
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
        /* Responsive Sidebar Backdrop */
        #sidebarBackdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.5);
            z-index: 1035;
        }
        @media (max-width: 991.98px) {
            #sidebar-wrapper {
                transform: translateX(-100%);
            }
            #sidebar-wrapper.show {
                transform: translateX(0);
            }
            #sidebarBackdrop.show {
                display: block;
            }
            #page-content-wrapper {
                margin-left: 0;
            }
            .top-navbar {
                padding: 12px 16px;
            }
        }
    </style>
</head>
<body>

<div id="sidebarBackdrop" onclick="toggleSidebar(false)"></div>

<!-- Sidebar -->
<div id="sidebar-wrapper">
    <div class="sidebar-brand d-flex align-items-center justify-content-between">
        <div class="d-flex align-items-center">
            <div class="bg-primary text-white rounded-3 p-2 me-3 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                <i class="fa-solid fa-landmark"></i>
            </div>
            <div>
                <div class="fw-bold text-white fs-6 mb-0">SIPANTAS</div>
                <div class="text-white-50" style="font-size: 11px;"><?= htmlspecialchars($adminKelurahan) ?></div>
            </div>
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary d-lg-none text-white border-secondary" onclick="toggleSidebar(false)">
            <i class="fa-solid fa-xmark"></i>
        </button>
    </div>

    <!-- Identitas Wilayah Admin Sistem / Petugas -->
    <div class="sidebar-wilayah-box">
        <div class="fw-semibold text-white mb-1">
            <i class="fa-solid fa-location-dot text-info me-1"></i>
            <?= ($adminRole === 'admin') ? 'Admin Sistem Wilayah' : 'Wilayah Kerja Petugas' ?>
        </div>
        <div><?= htmlspecialchars($adminKelurahan) ?></div>
        <div><?= htmlspecialchars($adminKecamatan) ?></div>
        <div class="text-white-50"><?= htmlspecialchars($adminKota) ?></div>
    </div>

    <ul class="sidebar-nav">
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'dashboard.php') ? 'active' : '' ?>" href="dashboard.php">
                <i class="fa-solid fa-chart-pie"></i> Dashboard
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'surat.php') ? 'active' : '' ?>" href="surat.php">
                <i class="fa-solid fa-envelope-open-text"></i> Monitoring Surat Masuk
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'antrean.php') ? 'active' : '' ?>" href="antrean.php">
                <i class="fa-solid fa-ticket"></i> Antrean Loket Pelayanan
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'laporan.php') ? 'active' : '' ?>" href="laporan.php">
                <i class="fa-solid fa-bullhorn"></i> Laporan Pengaduan
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'warga_kk.php') ? 'active' : '' ?>" href="warga_kk.php">
                <i class="fa-solid fa-address-card"></i> Pangkalan Data Warga (KK)
            </a>
        </li>
        <?php if ($adminRole === 'admin'): ?>
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'petugas_kelurahan.php') ? 'active' : '' ?>" href="petugas_kelurahan.php">
                <i class="fa-solid fa-building-user"></i> Kelola Petugas Kelurahan
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'pejabat_rtrw.php') ? 'active' : '' ?>" href="pejabat_rtrw.php">
                <i class="fa-solid fa-user-tie"></i> Kelola Pejabat RT &amp; RW
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= ($currentPage === 'pengguna.php') ? 'active' : '' ?>" href="pengguna.php">
                <i class="fa-solid fa-users-gear"></i> Manajemen Semua Pengguna
            </a>
        </li>
        <?php endif; ?>
        <li class="nav-item mt-4 pt-3 border-top border-secondary">
            <a class="nav-link text-danger" href="logout.php" onclick="return confirm('Apakah Anda yakin ingin keluar?')">
                <i class="fa-solid fa-arrow-right-from-bracket"></i> Keluar Portal
            </a>
        </li>
    </ul>
</div>

<!-- Main Content Area -->
<div id="page-content-wrapper">
    <!-- Top Navbar -->
    <nav class="top-navbar d-flex align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-3">
            <button type="button" class="btn btn-outline-primary btn-sm d-lg-none" onclick="toggleSidebar(true)" aria-label="Buka Menu">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div>
                <h5 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($pageHeading ?? 'Dashboard Monitoring') ?></h5>
                <small class="text-muted">
                    <?= htmlspecialchars($adminKelurahan) ?>, <?= htmlspecialchars($adminKecamatan) ?>, <?= htmlspecialchars($adminKota) ?> · Sistem Pelayanan Administrasi Terpadu
                </small>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3">
            <div class="d-none d-md-block text-end">
                <div class="fw-semibold small text-dark"><?= htmlspecialchars($adminNama) ?></div>
                <div class="d-flex align-items-center justify-content-end gap-1 mt-1">
                    <span class="badge bg-primary-subtle text-primary text-uppercase" style="font-size: 10px;">
                        <?= ($adminRole === 'admin') ? 'ADMIN SISTEM' : htmlspecialchars(strtoupper($adminRole)) ?>
                    </span>
                    <span class="badge bg-info-subtle text-info-emphasis" style="font-size: 10px;">
                        <?= htmlspecialchars($adminKelurahan) ?> · <?= htmlspecialchars($adminKecamatan) ?>
                    </span>
                </div>
            </div>
            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 40px; height: 40px; font-weight: 600;">
                <?= strtoupper(substr($adminNama, 0, 1)) ?>
            </div>
        </div>
    </nav>

    <!-- Page Body Container -->
    <div class="container-fluid p-3 p-md-4">
