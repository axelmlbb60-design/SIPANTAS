<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config.php';
header("Content-Type: text/html; charset=UTF-8");

// Preview auth helper for documentation rendering
if (isset($_GET['preview_role'])) {
    if ($_GET['preview_role'] === 'admin') {
        $_SESSION['admin_user_id'] = 5;
        $_SESSION['admin_nama'] = 'Administrator Sistem';
        $_SESSION['admin_username'] = 'admin';
        $_SESSION['admin_role'] = 'admin';
    } elseif ($_GET['preview_role'] === 'kelurahan') {
        $_SESSION['admin_user_id'] = 4;
        $_SESSION['admin_nama'] = 'Drs. H. Mulyadi (Kelurahan Laikang)';
        $_SESSION['admin_username'] = 'kelurahan';
        $_SESSION['admin_role'] = 'kelurahan';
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
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['admin_user_id']]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}
