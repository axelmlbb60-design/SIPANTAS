<?php
require_once 'config.php';

$nik = isset($_POST['nik']) ? trim($_POST['nik']) : (isset($_GET['nik']) ? trim($_GET['nik']) : '');

if (empty($nik)) {
    responseJson(false, "NIK wajib diisi!", null, 200);
}

if (strlen($nik) !== 16 || !ctype_digit($nik)) {
    responseJson(false, "NIK harus tepat 16 digit angka!", null, 200);
}

try {
    // 1. Cek apakah NIK sudah pernah didaftarkan di akun pengguna SIPANTAS
    $stmtUser = $pdo->prepare("SELECT id, username, nama_lengkap FROM users WHERE nik = ?");
    $stmtUser->execute([$nik]);
    $existingUser = $stmtUser->fetch();

    if ($existingUser) {
        responseJson(false, "NIK {$nik} sudah terdaftar sebagai akun SIPANTAS atas nama {$existingUser['nama_lengkap']}. Silakan masuk melalui halaman Login.", [
            'already_registered' => true,
            'nama_lengkap' => $existingUser['nama_lengkap']
        ], 200);
    }

    // 2. Cocokkan NIK dengan master database kependudukan Kartu Keluarga (data_warga_kk)
    $stmtPenduduk = $pdo->prepare("SELECT * FROM data_warga_kk WHERE nik = ?");
    $stmtPenduduk->execute([$nik]);
    $penduduk = $stmtPenduduk->fetch();

    if (!$penduduk) {
        // Fallback cek data_penduduk
        $stmtFallback = $pdo->prepare("SELECT * FROM data_penduduk WHERE nik = ?");
        $stmtFallback->execute([$nik]);
        $penduduk = $stmtFallback->fetch();
    }

    if (!$penduduk) {
        responseJson(false, "NIK {$nik} tidak terdaftar dalam database Kartu Keluarga (KK) Kelurahan Laikang. Pastikan NIK Anda sesuai KK/KTP atau laporkan ke Ketua RT/RW setempat.", [
            'found' => false
        ], 200);
    }

    // Hitung umur otomatis dari tanggal lahir
    $umur = null;
    $umurFormatted = "-";
    if (!empty($penduduk['tanggal_lahir'])) {
        $birthDate = new DateTime($penduduk['tanggal_lahir']);
        $today = new DateTime();
        $diff = $today->diff($birthDate);
        $umur = $diff->y;
        $umurFormatted = $umur . " Tahun";
    }

    // NIK Terverifikasi Lolos Langkah 1
    responseJson(true, "NIK Terverifikasi! Identitas kependudukan sah tercatat di Kartu Keluarga Kelurahan Laikang.", [
        'found' => true,
        'nik' => $penduduk['nik'],
        'no_kk' => $penduduk['no_kk'] ?? '7371012345670001',
        'nama_lengkap' => $penduduk['nama_lengkap'],
        'jenis_kelamin' => $penduduk['jenis_kelamin'] ?? 'Laki-laki',
        'tempat_lahir' => $penduduk['tempat_lahir'] ?? 'Makassar',
        'tanggal_lahir' => $penduduk['tanggal_lahir'] ?? '1995-05-15',
        'umur' => $umur,
        'umur_formatted' => $umurFormatted,
        'agama' => $penduduk['agama'] ?? 'Islam',
        'pendidikan' => $penduduk['pendidikan'] ?? 'S1 / Sarjana',
        'pekerjaan' => $penduduk['jenis_pekerjaan'] ?? ($penduduk['pekerjaan'] ?? 'Wiraswasta'),
        'status_kawin' => $penduduk['status_perkawinan'] ?? ($penduduk['status_kawin'] ?? 'Belum Kawin'),
        'status_hubungan_keluarga' => $penduduk['status_hubungan_keluarga'] ?? 'Anggota Keluarga',
        'alamat_ktp' => $penduduk['alamat_lengkap'] ?? ($penduduk['alamat_ktp'] ?? 'Jl. Poros Laikang'),
        'rt_nomor' => $penduduk['rt_nomor'] ?? '01',
        'rw_nomor' => $penduduk['rw_nomor'] ?? '03',
        'kelurahan' => $penduduk['kelurahan'] ?? 'Laikang',
        'kecamatan' => $penduduk['kecamatan'] ?? 'Biringkanaya'
    ]);

} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
