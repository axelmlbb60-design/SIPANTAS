<?php
require_once 'config.php';

$no_hp = isset($_POST['no_hp']) ? trim($_POST['no_hp']) : (isset($_GET['no_hp']) ? trim($_GET['no_hp']) : '');
$otp = isset($_POST['kode_otp']) ? trim($_POST['kode_otp']) : (isset($_GET['kode_otp']) ? trim($_GET['kode_otp']) : '');

if (empty($no_hp) || empty($otp)) {
    responseJson(false, "Nomor ponsel dan kode verifikasi wajib diisi!", null, 200);
}

// Bersihkan nomor ponsel (hanya digit)
$cleanPhone = preg_replace('/[^0-9]/', '', $no_hp);
if (substr($cleanPhone, 0, 1) === '0') {
    $localPhone = $cleanPhone;
    $intlPhone = '62' . substr($cleanPhone, 1);
} elseif (substr($cleanPhone, 0, 2) === '62') {
    $localPhone = '0' . substr($cleanPhone, 2);
    $intlPhone = $cleanPhone;
} else {
    $localPhone = '0' . $cleanPhone;
    $intlPhone = '62' . $cleanPhone;
}

try {
    // Cari OTP pending yang masih berlaku
    $stmt = $pdo->prepare("SELECT * FROM otp_verifikasi 
                           WHERE (no_hp = ? OR no_hp = ? OR no_hp = ?) 
                             AND kode_otp = ? 
                             AND status = 'pending' 
                             AND expires_at >= NOW() 
                           ORDER BY id DESC LIMIT 1");
    $stmt->execute([$no_hp, $localPhone, $intlPhone, $otp]);
    $row = $stmt->fetch();

    if ($row) {
        // Tandai sebagai verified
        $stmtUpdate = $pdo->prepare("UPDATE otp_verifikasi SET status = 'verified' WHERE id = ?");
        $stmtUpdate->execute([$row['id']]);

        responseJson(true, "Nomor ponsel berhasil diverifikasi via SMS!", [
            'verified' => true,
            'no_hp' => $no_hp
        ]);
    } else {
        responseJson(false, "Kode verifikasi salah atau sudah kadaluarsa! Silakan minta kode SMS baru.", [
            'verified' => false
        ], 200);
    }

} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
