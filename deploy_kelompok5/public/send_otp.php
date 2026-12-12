<?php
require_once 'config.php';

$no_hp = isset($_POST['no_hp']) ? trim($_POST['no_hp']) : (isset($_GET['no_hp']) ? trim($_GET['no_hp']) : '');

if (empty($no_hp)) {
    responseJson(false, "Nomor ponsel wajib diisi!", null, 200);
}

// Bersihkan nomor ponsel (hanya digit)
$cleanPhone = preg_replace('/[^0-9]/', '', $no_hp);

// Standarisasi format 08... dan 628...
if (substr($cleanPhone, 0, 1) === '0') {
    $formattedPhone = $cleanPhone;
    $intlPhone = '62' . substr($cleanPhone, 1);
} elseif (substr($cleanPhone, 0, 2) === '62') {
    $formattedPhone = '0' . substr($cleanPhone, 2);
    $intlPhone = $cleanPhone;
} else {
    $formattedPhone = '0' . $cleanPhone;
    $intlPhone = '62' . $cleanPhone;
}

// Generate 6 digit angka random
$otp = sprintf("%06d", mt_rand(100000, 999999));

// Susun isi pesan SMS resmi SIPANTAS
$pesanSms = "SIPANTAS KELURAHAN LAIKANG: Kode verifikasi pendaftaran Anda adalah {$otp}. Berlaku 10 menit. RAHASIA, jangan berikan kepada siapapun.";

try {
    // Nonaktifkan OTP lama yang belum diverifikasi untuk nomor ini
    $stmtExpire = $pdo->prepare("UPDATE otp_verifikasi SET status = 'expired' WHERE (no_hp = ? OR no_hp = ?) AND status = 'pending'");
    $stmtExpire->execute([$formattedPhone, $intlPhone]);

    // Simpan OTP SMS baru ke database (berlaku 10 menit)
    $stmtInsert = $pdo->prepare("INSERT INTO otp_verifikasi (no_hp, kode_otp, status, pesan_wa, expires_at, created_at) 
                                 VALUES (?, ?, 'pending', ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE), NOW())");
    $stmtInsert->execute([$formattedPhone, $otp, $pesanSms]);

    // Format intent SMS lokal untuk membuka aplikasi pesan bawaan di Android
    $smsUri = "sms:" . $formattedPhone . "?body=" . urlencode($pesanSms);

    responseJson(true, "Kode verifikasi telah dikirim melalui Pesan SMS ke nomor {$formattedPhone}", [
        'no_hp' => $formattedPhone,
        'intl_phone' => $intlPhone,
        'kode_otp' => $otp,
        'pesan_sms' => $pesanSms,
        'sms_uri' => $smsUri,
        'expires_in_minutes' => 10
    ]);

} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
