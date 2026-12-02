<?php
require_once "config.php";
require_once "fcm_helper.php";
require_once "relocation_helper.php";

$nik = isset($_POST['nik']) ? trim($_POST['nik']) : '';
$nama = isset($_POST['nama_lengkap']) ? trim($_POST['nama_lengkap']) : '';
$phone = isset($_POST['no_hp']) ? trim($_POST['no_hp']) : '';
$password = isset($_POST['password']) ? trim($_POST['password']) : '';
$kecamatan_id = isset($_POST['kecamatan_id']) ? intval($_POST['kecamatan_id']) : 1;
$kelurahan_id = isset($_POST['kelurahan_id']) ? intval($_POST['kelurahan_id']) : 1;
$rw_id = isset($_POST['rw_id']) ? intval($_POST['rw_id']) : 0;
$rt_id = isset($_POST['rt_id']) ? intval($_POST['rt_id']) : 0;
$postRtNomor = isset($_POST['rt_nomor']) ? trim($_POST['rt_nomor']) : '';
$postRwNomor = isset($_POST['rw_nomor']) ? trim($_POST['rw_nomor']) : '';
$tipe_penduduk = isset($_POST['tipe_penduduk']) ? trim($_POST['tipe_penduduk']) : 'tetap';
$alamat_ktp = isset($_POST['alamat_ktp']) ? trim($_POST['alamat_ktp']) : '';
$alamat_domisili = isset($_POST['alamat_domisili']) ? trim($_POST['alamat_domisili']) : '';

// 1. Tarik data dari database master Kartu Keluarga (data_warga_kk) atau data_penduduk
$rtNomor = $postRtNomor !== '' ? $postRtNomor : '01';
$rwNomor = $postRwNomor !== '' ? $postRwNomor : '03';
$kelNama = 'Laikang';
$kecNama = 'Biringkanaya';

$kkStmt = $pdo->prepare("SELECT * FROM data_warga_kk WHERE nik = ? LIMIT 1");
$kkStmt->execute([$nik]);
$dataKK = $kkStmt->fetch();

if (!$dataKK) {
    $penStmt = $pdo->prepare("SELECT * FROM data_penduduk WHERE nik = ? LIMIT 1");
    $penStmt->execute([$nik]);
    $dataKK = $penStmt->fetch();
}

if ($dataKK) {
    if (empty($nama)) {
        $nama = $dataKK['nama_lengkap'];
    }
    if (!empty($dataKK['rt_nomor'])) {
        $rtNomor = $dataKK['rt_nomor'];
    }
    if (!empty($dataKK['rw_nomor'])) {
        $rwNomor = $dataKK['rw_nomor'];
    }
    if (!empty($dataKK['kelurahan'])) {
        $kelNama = $dataKK['kelurahan'];
    }
    if (!empty($dataKK['kecamatan'])) {
        $kecNama = $dataKK['kecamatan'];
    }
    if (empty($alamat_ktp)) {
        $alamat_ktp = $dataKK['alamat_lengkap'] ?? ($dataKK['alamat_ktp'] ?? '');
    }
    if (empty($alamat_domisili)) {
        $alamat_domisili = $alamat_ktp;
    }
}

$rtNomor = normalizeWilayahNomor($rtNomor, '01');
$rwNomor = normalizeWilayahNomor($rwNomor, '03');

// Validasi kelengkapan form
if (empty($nik) || empty($nama) || empty($phone) || empty($password)) {
    responseJson(false, "NIK, Nama Lengkap, Nomor HP, dan Password wajib diisi!");
}

// Validasi NIK (harus 16 digit angka)
if (strlen($nik) !== 16 || !ctype_digit($nik)) {
    responseJson(false, "Format NIK tidak valid! NIK harus terdiri dari tepat 16 digit angka.");
}

// Validasi bahwa NIK harus terdaftar di database kependudukan Kelurahan Laikang
if (!$dataKK) {
    responseJson(false, "NIK $nik tidak terdaftar dalam database kependudukan Kelurahan Laikang. Hubungi pengurus RT/RW setempat.");
}

// Cek apakah NIK sudah pernah terdaftar lengkap
$check = $pdo->prepare("SELECT id, nama_lengkap, no_hp, status_akun FROM users WHERE nik = ?");
$check->execute([$nik]);
$existingUserRow = $check->fetch();
if ($existingUserRow && (!empty($existingUserRow['no_hp']) || $existingUserRow['status_akun'] === 'aktif')) {
    responseJson(false, "NIK $nik sudah terdaftar di sistem SIPANTAS atas nama {$existingUserRow['nama_lengkap']}!");
}

// 2. Pemetaan Wilayah Kec/Kel/RW/RT secara Akurat (selalu prioritaskan data kependudukan/input nomor)
if ($rw_id <= 0 || $rt_id <= 0 || !empty($dataKK['rt_nomor']) || $postRtNomor !== '') {
    list($kecamatan_id, $kelurahan_id, $rw_id, $rt_id, $rwNomor, $rtNomor) = resolveWilayahIdsByData(
        $pdo,
        $kecNama,
        $kelNama,
        $rwNomor,
        $rtNomor
    );
}

// Handle upload foto KTP / dokumen (Maks 5 MB, JPG/PNG/PDF)
$foto_ktp = "uploads/ktp/ktp_7371234567890123_1795494207.jpg";
if (isset($_FILES['foto_ktp']) && $_FILES['foto_ktp']['error'] === UPLOAD_ERR_OK) {
    $fileTmp = $_FILES['foto_ktp']['tmp_name'];
    $fileName = $_FILES['foto_ktp']['name'];
    $fileSize = $_FILES['foto_ktp']['size'];
    $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    if ($fileSize > 5242880) {
        responseJson(false, "Ukuran file dokumen KTP melebihi batas maksimal 5 MB!");
    }

    $allowedExt = ['jpg', 'jpeg', 'png', 'pdf'];
    if (!in_array($fileExt, $allowedExt)) {
        responseJson(false, "Format file tidak didukung! Harap unggah format PDF, JPG, JPEG, atau PNG.");
    }

    $uploadDir = __DIR__ . "/uploads/ktp/";
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $newFileName = "ktp_" . $nik . "_" . time() . "." . $fileExt;
    if (move_uploaded_file($fileTmp, $uploadDir . $newFileName)) {
        $foto_ktp = "uploads/ktp/" . $newFileName;
    }
}

// Hash password dengan bcrypt
$hashedPassword = password_hash($password, PASSWORD_BCRYPT);

$noKk = $dataKK['no_kk'] ?? null;
$jenisKelamin = $dataKK['jenis_kelamin'] ?? null;
$tempatLahir = $dataKK['tempat_lahir'] ?? null;
$tanggalLahir = $dataKK['tanggal_lahir'] ?? null;
$agama = $dataKK['agama'] ?? null;
$pendidikan = $dataKK['pendidikan'] ?? null;
$pekerjaan = $dataKK['jenis_pekerjaan'] ?? ($dataKK['pekerjaan'] ?? null);
$statusKawin = $dataKK['status_perkawinan'] ?? ($dataKK['status_kawin'] ?? null);
$kota = $dataKK['kota'] ?? 'Makassar';
$provinsi = $dataKK['provinsi'] ?? 'Sulawesi Selatan';

if ($existingUserRow) {
    $upd = $pdo->prepare("
        UPDATE users SET
            nama_lengkap = ?, no_kk = COALESCE(?, no_kk), no_hp = ?, password = ?,
            kecamatan_id = ?, kelurahan_id = ?, rw_id = ?, rt_id = ?,
            status_akun = 'menunggu_verifikasi', tipe_penduduk = ?,
            jenis_kelamin = COALESCE(?, jenis_kelamin), tempat_lahir = COALESCE(?, tempat_lahir),
            tanggal_lahir = COALESCE(?, tanggal_lahir), agama = COALESCE(?, agama),
            pendidikan = COALESCE(?, pendidikan), pekerjaan = COALESCE(?, pekerjaan),
            status_kawin = COALESCE(?, status_kawin),
            alamat_ktp = ?, alamat_domisili = ?, kota = ?, provinsi = ?, foto_ktp = ?, updated_at = NOW()
        WHERE id = ?
    ");
    $executed = $upd->execute([
        $nama, $noKk, $phone, $hashedPassword,
        $kecamatan_id, $kelurahan_id, $rw_id, $rt_id,
        $tipe_penduduk, $jenisKelamin, $tempatLahir, $tanggalLahir, $agama,
        $pendidikan, $pekerjaan, $statusKawin,
        $alamat_ktp, $alamat_domisili, $kota, $provinsi, $foto_ktp,
        $existingUserRow['id']
    ]);
    $newId = (int)$existingUserRow['id'];
} else {
    // Simpan akun warga dengan status 'menunggu_verifikasi' beserta biodata dari KK
    $insert = "INSERT INTO users 
               (nik, no_kk, username, nama_lengkap, no_hp, password, role, kecamatan_id, kelurahan_id, rw_id, rt_id, status_akun, tipe_penduduk, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, pendidikan, pekerjaan, status_kawin, alamat_ktp, alamat_domisili, kota, provinsi, foto_ktp, created_at, updated_at) 
               VALUES (?, ?, ?, ?, ?, ?, 'warga', ?, ?, ?, ?, 'menunggu_verifikasi', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())";

    $stmt = $pdo->prepare($insert);
    $executed = $stmt->execute([
        $nik, $noKk, $nik, $nama, $phone, $hashedPassword, 
        $kecamatan_id, $kelurahan_id, $rw_id, $rt_id, 
        $tipe_penduduk, $jenisKelamin, $tempatLahir, $tanggalLahir, $agama,
        $pendidikan, $pekerjaan, $statusKawin,
        $alamat_ktp, $alamat_domisili, $kota, $provinsi, $foto_ktp
    ]);
    $newId = $executed ? (int)$pdo->lastInsertId() : 0;
}

if ($executed) {
    // 3. Kirim notifikasi ke Ketua RT di wilayah domisili warga bersangkutan (dengan fallback RT/RW terkait)
    $notifTitle = "👤 Warga Baru Menunggu Verifikasi";
    $notifBody = "Warga {$nama} (RT {$rtNomor} / RW {$rwNomor}) baru saja mendaftar. Silakan periksa dokumen KTP/KK dan verifikasi akun.";
    notifyKetuaRtWargaVerifikasi($pdo, $rt_id, $rw_id, $rtNomor, $rwNomor, $notifTitle, $notifBody, $newId);

    responseJson(true, "Registrasi berhasil! Akun Anda sedang dalam proses verifikasi oleh Ketua RT setempat.", [
        "id" => $newId,
        "nik" => $nik,
        "nama_lengkap" => $nama,
        "status_akun" => "menunggu_verifikasi",
        "foto_ktp_url" => getBaseUrl() . '/' . $foto_ktp
    ]);
} else {
    responseJson(false, "Terjadi kesalahan saat menyimpan data akun.");
}
