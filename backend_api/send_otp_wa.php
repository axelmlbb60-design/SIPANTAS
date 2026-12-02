<?php
require_once 'config.php';

$no_hp = isset($_POST['no_hp']) ? trim($_POST['no_hp']) : (isset($_GET['no_hp']) ? trim($_GET['no_hp']) : '');

if (empty($no_hp)) {
    responseJson(false, "Nomor ponsel wajib diisi!", null, 400);
}

// Bersihkan nomor ponsel (hanya digit)
$cleanPhone = preg_replace('/[^0-9]/', '', $no_hp);

// Standarisasi awalan 62
if (substr($cleanPhone, 0, 1) === '0') {
    $waPhone = '62' . substr($cleanPhone, 1);
} elseif (substr($cleanPhone, 0, 2) === '62') {
    $waPhone = $cleanPhone;
} else {
    $waPhone = '62' . $cleanPhone;
}

// Generate 6 digit angka random
$otp = sprintf("%06d", mt_rand(100000, 999999));

// Susun template pesan resmi WhatsApp SIPANTAS (WA Ku)
$pesanWa = "*SIPANTAS - KELURAHAN LAIKANG*\n"
         . "Kecamatan Biringkanaya, Kota Makassar\n\n"
         . "Halo Warga Laikang,\n"
         . "Kode verifikasi pendaftaran akun SIPANTAS Anda adalah:\n\n"
         . "👉 *{$otp}*\n\n"
         . "Kode ini berlaku selama 10 menit.\n"
         . "Demi keamanan akun Anda, JANGAN memberikan kode ini kepada siapapun.\n\n"
         . "Salam,\n"
         . "Layanan Publik Digital SIPANTAS";

try {
    // Nonaktifkan OTP lama yang belum diverifikasi untuk nomor ini
    $stmtExpire = $pdo->prepare("UPDATE otp_verifikasi SET status = 'expired' WHERE (no_hp = ? OR no_hp = ?) AND status = 'pending'");
    $stmtExpire->execute([$no_hp, $waPhone]);

    // Simpan OTP baru ke database (berlaku 10 menit)
    $stmtInsert = $pdo->prepare("INSERT INTO otp_verifikasi (no_hp, kode_otp, status, pesan_wa, expires_at, created_at) 
                                 VALUES (?, ?, 'pending', ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE), NOW())");
    $stmtInsert->execute([$waPhone, $otp, $pesanWa]);

    // Buat deep link WhatsApp (WA Ku)
    $waUrl = "https://api.whatsapp.com/send?phone=" . $waPhone . "&text=" . urlencode($pesanWa);
    $waShortUrl = "https://wa.me/" . $waPhone . "?text=" . urlencode($pesanWa);

    responseJson(true, "Kode verifikasi berhasil dibuat dan dikirim otomatis melalui WA Ku ke nomor {$no_hp}", [
        'no_hp' => $no_hp,
        'wa_phone' => $waPhone,
        'kode_otp' => $otp,
        'pesan_wa' => $pesanWa,
        'wa_url' => $waUrl,
        'wa_short_url' => $waShortUrl,
        'expires_in_minutes' => 10
    ]);

} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
