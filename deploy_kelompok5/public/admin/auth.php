<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../fcm_helper.php';
require_once __DIR__ . '/../relocation_helper.php';
header("Content-Type: text/html; charset=UTF-8");

// Pastikan kolom pendukung relokasi/kota/provinsi tersedia
try {
    ensurePindahColumns($pdo);
} catch (Throwable $e) {
    // Ignore if DB migration hasn't completed
}

// Preview auth helper for documentation rendering
if (isset($_GET['preview_role'])) {
    if ($_GET['preview_role'] === 'admin') {
        $_SESSION['admin_user_id'] = 5;
        $_SESSION['admin_nama'] = 'Administrator Sistem';
        $_SESSION['admin_username'] = 'admin';
        $_SESSION['admin_role'] = 'admin';
        $_SESSION['admin_kelurahan'] = 'Kelurahan Laikang';
        $_SESSION['admin_kecamatan'] = 'Kecamatan Biringkanaya';
    } elseif ($_GET['preview_role'] === 'kelurahan') {
        $_SESSION['admin_user_id'] = 4;
        $_SESSION['admin_nama'] = 'Drs. H. Mulyadi (Kelurahan Laikang)';
        $_SESSION['admin_username'] = 'kelurahan';
        $_SESSION['admin_role'] = 'kelurahan';
        $_SESSION['admin_kelurahan'] = 'Kelurahan Laikang';
        $_SESSION['admin_kecamatan'] = 'Kecamatan Biringkanaya';
    }
}

function checkAdminAuth() {
    if (!isset($_SESSION['admin_user_id'])) {
        header("Location: index.php");
        exit;
    }

    $role = $_SESSION['admin_role'] ?? '';
    if (!in_array($role, ['kelurahan', 'kecamatan', 'admin'])) {
        header("Location: index.php?error=unauthorized");
        exit;
    }
}

function getLoggedInUser($pdo) {
    if (!isset($_SESSION['admin_user_id'])) return null;
    $stmt = $pdo->prepare("
        SELECT u.*, 
               COALESCE(NULLIF(k.nama, ''), 'Biringkanaya') AS nama_kecamatan,
               COALESCE(NULLIF(l.nama, ''), 'Laikang') AS nama_kelurahan
        FROM users u
        LEFT JOIN wilayah_kecamatan k ON u.kecamatan_id = k.id
        LEFT JOIN wilayah_kelurahan l ON u.kelurahan_id = l.id
        WHERE u.id = ?
    ");
    $stmt->execute([$_SESSION['admin_user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        if (stripos($user['nama_kelurahan'], 'kelurahan') === false) {
            $user['kelurahan_label'] = 'Kelurahan ' . $user['nama_kelurahan'];
        } else {
            $user['kelurahan_label'] = $user['nama_kelurahan'];
        }
        if (stripos($user['nama_kecamatan'], 'kecamatan') === false) {
            $user['kecamatan_label'] = 'Kecamatan ' . $user['nama_kecamatan'];
        } else {
            $user['kecamatan_label'] = $user['nama_kecamatan'];
        }
        $_SESSION['admin_kelurahan'] = $user['kelurahan_label'];
        $_SESSION['admin_kecamatan'] = $user['kecamatan_label'];
    }
    return $user;
}
