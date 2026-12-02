<?php
require_once "config.php";
require_once "fcm_helper.php";

$nik = isset($_POST['nik']) ? trim($_POST['nik']) : '';
$nama = isset($_POST['nama_lengkap']) ? trim($_POST['nama_lengkap']) : '';
$phone = isset($_POST['no_hp']) ? trim($_POST['no_hp']) : '';
$password = isset($_POST['password']) ? trim($_POST['password']) : '';
$kecamatan_id = isset($_POST['kecamatan_id']) ? intval($_POST['kecamatan_id']) : 1;
$kelurahan_id = isset($_POST['kelurahan_id']) ? intval($_POST['kelurahan_id']) : 1;
$rw_id = isset($_POST['rw_id']) ? intval($_POST['rw_id']) : 0;
$rt_id = isset($_POST['rt_id']) ? intval($_POST['rt_id']) : 0;
$tipe_penduduk = isset($_POST['tipe_penduduk']) ? trim($_POST['tipe_penduduk']) : 'tetap';
$alamat_ktp = isset($_POST['alamat_ktp']) ? trim($_POST['alamat_ktp']) : '';
$alamat_domisili = isset($_POST['alamat_domisili']) ? trim($_POST['alamat_domisili']) : '';

// 1. Tarik data dari database master Kartu Keluarga (data_warga_kk) atau data_penduduk
$rtNomor = '01';
$rwNomor = '03';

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
    if (empty($alamat_ktp)) {
        $alamat_ktp = $dataKK['alamat_lengkap'] ?? ($dataKK['alamat_ktp'] ?? '');
    }
    if (empty($alamat_domisili)) {
        $alamat_domisili = $alamat_ktp;
    }
}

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

// Cek apakah NIK sudah pernah terdaftar
$check = $pdo->prepare("SELECT id, nama_lengkap FROM users WHERE nik = ?");
$check->execute([$nik]);
if ($existing = $check->fetch()) {
    responseJson(false, "NIK $nik sudah terdaftar di sistem SIPANTAS atas nama {$existing['nama_lengkap']}!");
}

// 2. Pemetaan Wilayah RT dan RW secara Akurat
if ($rw_id <= 0) {
    $findRw = $pdo->prepare("SELECT id FROM wilayah_rw WHERE nomor_rw = ? AND kelurahan_id = 1 LIMIT 1");
    $findRw->execute([$rwNomor]);
    $rwRow = $findRw->fetch();
    if ($rwRow) {
        $rw_id = (int)$rwRow['id'];
    } else {
        $insRw = $pdo->prepare("INSERT INTO wilayah_rw (kelurahan_id, nomor_rw) VALUES (1, ?)");
        $insRw->execute([$rwNomor]);
        $rw_id = (int)$pdo->lastInsertId();
    }
}

if ($rt_id <= 0) {
    $findRt = $pdo->prepare("SELECT id FROM wilayah_rt WHERE nomor_rt = ? AND rw_id = ? LIMIT 1");
    $findRt->execute([$rtNomor, $rw_id]);
    $rtRow = $findRt->fetch();
    if ($rtRow) {
        $rt_id = (int)$rtRow['id'];
    } else {
        $insRt = $pdo->prepare("INSERT INTO wilayah_rt (rw_id, nomor_rt) VALUES (?, ?)");
        $insRt->execute([$rw_id, $rtNomor]);
        $rt_id = (int)$pdo->lastInsertId();
    }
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

// Simpan akun warga dengan status 'menunggu_verifikasi'
$insert = "INSERT INTO users 
           (nik, nama_lengkap, no_hp, password, role, kecamatan_id, kelurahan_id, rw_id, rt_id, status_akun, tipe_penduduk, alamat_ktp, alamat_domisili, foto_ktp, created_at, updated_at) 
           VALUES (?, ?, ?, ?, 'warga', ?, ?, ?, ?, 'menunggu_verifikasi', ?, ?, ?, ?, NOW(), NOW())";

$stmt = $pdo->prepare($insert);
$executed = $stmt->execute([
    $nik, $nama, $phone, $hashedPassword, 
    $kecamatan_id, $kelurahan_id, $rw_id, $rt_id, 
    $tipe_penduduk, $alamat_ktp, $alamat_domisili, $foto_ktp
]);

if ($executed) {
    $newId = (int)$pdo->lastInsertId();

    // 3. Kirim notifikasi HANYA ke Ketua RT di wilayah domisili warga bersangkutan
    $targetRt = null;
    if ($rt_id > 0) {
        $rtStmt = $pdo->prepare("SELECT id, nama_lengkap FROM users WHERE role IN ('rt', 'rtrw') AND rt_id = ? AND (rw_id = ? OR rw_id IS NULL) LIMIT 1");
        $rtStmt->execute([$rt_id, $rw_id]);
        $targetRt = $rtStmt->fetch();

        if (!$targetRt) {
            $rtStmt = $pdo->prepare("SELECT id, nama_lengkap FROM users WHERE role IN ('rt', 'rtrw') AND rt_id = ? LIMIT 1");
            $rtStmt->execute([$rt_id]);
            $targetRt = $rtStmt->fetch();
        }
    }

    if ($targetRt) {
        $notifTitle = "👤 Warga Baru Menunggu Verifikasi";
        $notifBody = "Warga {$nama} (RT {$rtNomor} / RW {$rwNomor}) baru saja mendaftar. Silakan periksa dokumen KTP/KK dan verifikasi akun.";
        createInAppNotification($pdo, $targetRt['id'], $notifTitle, $notifBody, 'warga_verifikasi', $newId);
    }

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
