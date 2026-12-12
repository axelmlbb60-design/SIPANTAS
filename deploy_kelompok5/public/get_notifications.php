<?php
require_once "config.php";

$userId = isset($_REQUEST['user_id']) ? (int)$_REQUEST['user_id'] : 0;
$action = isset($_REQUEST['action']) ? trim($_REQUEST['action']) : '';
$filter = isset($_REQUEST['filter']) ? trim($_REQUEST['filter']) : 'semua';

if ($userId <= 0) {
    responseJson(false, "User ID wajib diisi!");
}

// Handle Mark All as Read action
if ($action === 'mark_all_read') {
    $stmtMark = mysqli_prepare($koneksi, "UPDATE notifikasi SET is_read = 1 WHERE user_id = ?");
    mysqli_stmt_bind_param($stmtMark, "i", $userId);
    mysqli_stmt_execute($stmtMark);
    responseJson(true, "Semua notifikasi ditandai telah dibaca.");
}

// Query notifications with optional filter
$query = "SELECT id, user_id, judul, pesan, tipe, data_id, is_read, created_at FROM notifikasi WHERE user_id = ?";
if ($filter !== '' && $filter !== 'semua') {
    if ($filter === 'surat') {
        $query .= " AND (tipe = 'surat' OR tipe LIKE 'pengajuan_%')";
    } else {
        $query .= " AND tipe = '" . mysqli_real_escape_string($koneksi, $filter) . "'";
    }
}
$query .= " ORDER BY created_at DESC LIMIT 50";

$stmt = mysqli_prepare($koneksi, $query);
mysqli_stmt_bind_param($stmt, "i", $userId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$notifications = [];
while ($row = mysqli_fetch_assoc($result)) {
    // Format human-friendly time
    $createdTime = strtotime($row['created_at']);
    $diff = time() - $createdTime;
    if ($diff < 60) {
        $timeStr = "Baru saja";
    } elseif ($diff < 3600) {
        $timeStr = floor($diff / 60) . " mnt yang lalu";
    } elseif ($diff < 86400) {
        $timeStr = floor($diff / 3600) . " jam yang lalu";
    } else {
        $timeStr = floor($diff / 86400) . " hari yang lalu";
    }
    $row['waktu_lalu'] = $timeStr;
    $notifications[] = $row;
}

responseJson(true, "Daftar notifikasi berhasil dimuat", $notifications);
?>
