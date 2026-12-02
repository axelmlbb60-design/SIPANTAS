<?php
require_once "config.php";

function ensurePasswordResetsTable($pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `password_resets` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `user_id` int(11) NOT NULL,
            `nik` varchar(16) NOT NULL,
            `token` varchar(64) NOT NULL,
            `expires_at` datetime NOT NULL,
            `used_at` datetime DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_token` (`token`),
            KEY `user_id` (`user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function normalizePhoneForWa($phone) {
    $clean = preg_replace('/[^0-9]/', '', (string)$phone);
    if ($clean === '') return '';
    if (substr($clean, 0, 1) === '0') {
        return '62' . substr($clean, 1);
    }
    if (substr($clean, 0, 2) === '62') {
        return $clean;
    }
    return '62' . $clean;
}

function maskPhoneDisplay($phone) {
    $clean = preg_replace('/[^0-9]/', '', (string)$phone);
    $len = strlen($clean);
    if ($len <= 6) return $phone;
    return substr($clean, 0, 4) . str_repeat('*', max(3, $len - 7)) . substr($clean, -3);
}

$identifier = isset($_POST['identifier']) ? trim($_POST['identifier']) : (isset($_POST['nik']) ? trim($_POST['nik']) : '');

if (empty($identifier)) {
    responseJson(false, "Nomor NIK (16 digit) wajib diisi!", null, 400);
}

if (strlen($identifier) !== 16 || !ctype_digit($identifier)) {
    responseJson(false, "Nomor NIK harus terdiri dari 16 digit angka!", null, 400);
}

try {
    ensurePasswordResetsTable($pdo);

    $stmt = $pdo->prepare("SELECT id, nama_lengkap, no_hp, email, nik FROM users WHERE nik = ? LIMIT 1");
    $stmt->execute([$identifier]);
    $user = $stmt->fetch();

    if (!$user) {
        responseJson(false, "Akun dengan NIK '$identifier' tidak ditemukan dalam sistem SIPANTAS.", null, 404);
    }

    $rawPhone = trim((string)($user['no_hp'] ?? ''));
    $waPhone = normalizePhoneForWa($rawPhone);
    if (empty($waPhone)) {
        responseJson(false, "Nomor WhatsApp yang terhubung dengan NIK tersebut belum terdaftar. Silakan hubungi Ketua RT atau Admin Sistem.", null, 400);
    }

    // Nonaktifkan token reset sebelumnya yang belum dipakai
    $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")
        ->execute([(int)$user['id']]);

    // Buat token unik baru berlaku 15 menit
    $token = bin2hex(random_bytes(24));
    $ins = $pdo->prepare("
        INSERT INTO password_resets (user_id, nik, token, expires_at, created_at)
        VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE), NOW())
    ");
    $ins->execute([(int)$user['id'], $user['nik'], $token]);

    $resetLink = getBaseUrl() . '/reset_password.php?token=' . urlencode($token);
    $maskedPhone = maskPhoneDisplay($rawPhone);

    $pesanWa = "*SIPANTAS - KELURAHAN LAIKANG*\n"
             . "Kecamatan Biringkanaya, Kota Makassar\n\n"
             . "Halo *{$user['nama_lengkap']}*,\n"
             . "Kami menerima permintaan pengaturan ulang kata sandi untuk akun SIPANTAS Anda (NIK: {$user['nik']}).\n\n"
             . "Klik link berikut untuk mengubah kata sandi Anda:\n"
             . "{$resetLink}\n\n"
             . "Link ini berlaku selama *15 menit* dan hanya dapat digunakan satu kali.\n"
             . "Jika Anda tidak merasa meminta reset kata sandi, abaikan pesan ini.\n\n"
             . "Salam,\n"
             . "Layanan Publik Digital SIPANTAS";

    $fonnte = sendWhatsAppFonnte($waPhone, $pesanWa);
    $fonnteSent = !empty($fonnte['sent']);
    $fonnteConfigured = !empty($fonnte['configured']);

    if ($fonnteConfigured && !$fonnteSent) {
        responseJson(false, "Gagal mengirim link ubah kata sandi ke WhatsApp via Fonnte: " . ($fonnte['reason'] ?? 'Periksa token & koneksi perangkat Fonnte Anda.'), [
            'user_id' => (int)$user['id'],
            'masked_phone' => $maskedPhone,
            'fonnte_sent' => false,
            'fonnte_configured' => true,
            'fonnte_reason' => $fonnte['reason'] ?? ''
        ], 502);
    }

    // Catat notifikasi in-app
    $pesanNotif = "Link ubah kata sandi telah dibuat dan dikirim ke WhatsApp {$maskedPhone}. Berlaku 15 menit.";
    $notifStmt = $pdo->prepare("INSERT INTO notifikasi (user_id, judul, pesan, tipe, data_id, is_read, created_at) VALUES (?, 'Link Ubah Kata Sandi', ?, 'info', 0, 0, NOW())");
    $notifStmt->execute([(int)$user['id'], $pesanNotif]);

    $msgText = $fonnteSent
        ? "Link ubah kata sandi telah dikirim otomatis ke WhatsApp ({$maskedPhone}) yang terhubung dengan NIK {$user['nik']}."
        : "Link ubah kata sandi dibuat, namun Token Fonnte belum diisi di config.php (FONNTE_TOKEN).";

    $payload = [
        'user_id' => (int)$user['id'],
        'nama_lengkap' => $user['nama_lengkap'],
        'nik' => $user['nik'],
        'masked_phone' => $maskedPhone,
        'wa_phone' => $waPhone,
        'fonnte_sent' => $fonnteSent,
        'fonnte_configured' => $fonnteConfigured,
        'expires_in_minutes' => 15
    ];

    if (!$fonnteSent) {
        $payload['reset_link'] = $resetLink;
    }

    responseJson(true, $msgText, $payload);

} catch (Exception $e) {
    responseJson(false, "Gagal memproses pemulihan kata sandi: " . $e->getMessage(), null, 500);
}
?>