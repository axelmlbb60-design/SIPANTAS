<?php
require_once "config.php";
require_once "fcm_helper.php";
require_once "relocation_helper.php";

$user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
$jenis_surat = isset($_POST['jenis_surat']) ? trim($_POST['jenis_surat']) : '';
$keperluan = isset($_POST['keperluan']) ? trim($_POST['keperluan']) : '';
$tujuan_wilayah = isset($_POST['tujuan_wilayah']) ? trim($_POST['tujuan_wilayah']) : 'ktp_asli';

if ($user_id <= 0 || empty($jenis_surat) || empty($keperluan)) {
    responseJson(false, "User ID, jenis surat, dan keperluan wajib diisi!");
}

try {
    ensurePindahColumns($pdo);

    // Cek data user
    $uStmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $uStmt->execute([$user_id]);
    $user = $uStmt->fetch();

    if (!$user) {
        responseJson(false, "Pengguna tidak ditemukan!");
    }

    // Handle Upload Dokumen Lampiran (Maksimal 5MB, format PDF, JPG, JPEG, PNG)
    $dokumenPath = null;
    if (isset($_FILES['dokumen_lampiran']) && $_FILES['dokumen_lampiran']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['dokumen_lampiran'];
        $maxSize = 5 * 1024 * 1024; // 5 MB
        if ($file['size'] > $maxSize) {
            responseJson(false, "Ukuran dokumen lampiran melebihi batas maksimal 5 MB!");
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['pdf', 'jpg', 'jpeg', 'png'];
        if (!in_array($ext, $allowed)) {
            responseJson(false, "Format berkas tidak didukung! Harap unggah format PDF, JPG, JPEG, atau PNG.");
        }

        $uploadDir = __DIR__ . '/uploads/dokumen';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        $filename = 'dokumen_' . $user_id . '_' . time() . '.' . $ext;
        $targetFile = $uploadDir . '/' . $filename;
        if (move_uploaded_file($file['tmp_name'], $targetFile)) {
            $dokumenPath = 'uploads/dokumen/' . $filename;
        }
    }

    // Generate nomor surat otomatis
    $prefix = "SRT";
    if (stripos($jenis_surat, "Domisili") !== false || stripos($jenis_surat, "KTP Sementara") !== false) $prefix = "SKD";
    else if (stripos($jenis_surat, "SKCK") !== false || stripos($jenis_surat, "Berkelakuan") !== false) $prefix = "SKCK";
    else if (stripos($jenis_surat, "Belum Pernah Menikah") !== false) $prefix = "SPBM";
    else if (stripos($jenis_surat, "Menikah") !== false) $prefix = "SPN";
    else if (stripos($jenis_surat, "Tidak Mampu") !== false || stripos($jenis_surat, "Kurang Mampu") !== false || stripos($jenis_surat, "SKTM") !== false) $prefix = "SKTM";
    else if (stripos($jenis_surat, "Berpenghasilan") !== false) $prefix = "SKBP";
    else if (stripos($jenis_surat, "Keramaian") !== false) $prefix = "SPIK";
    else if (stripos($jenis_surat, "SPPT") !== false || stripos($jenis_surat, "PBB") !== false) $prefix = "SPBB";
    else if (stripos($jenis_surat, "Ahli Waris") !== false) $prefix = "SKAW";
    else if (stripos($jenis_surat, "Tanah") !== false || stripos($jenis_surat, "Rumah") !== false) $prefix = "SKKT";
    else if (stripos($jenis_surat, "Usaha") !== false || stripos($jenis_surat, "SKU") !== false) $prefix = "SKU";
    else if (stripos($jenis_surat, "Pengantar") !== false) $prefix = "SP";

    $nomor_surat = $prefix . "-" . date("ymd") . "-" . rand(100, 999);

    $origin = buildOriginSnapshotData($pdo, $user);

    $insert = "INSERT INTO pengajuan_surat (
                   nomor_surat, user_id, jenis_surat, keperluan, tujuan_wilayah,
                   asal_alamat, asal_rt, asal_rw, asal_rt_id, asal_rw_id,
                   asal_kelurahan, asal_kecamatan, asal_kota, asal_provinsi, asal_kelurahan_id, asal_kecamatan_id,
                   dokumen_lampiran, status, created_at, updated_at
               ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'menunggu_rt', NOW(), NOW())";
    $stmt = $pdo->prepare($insert);
    $stmt->execute([
        $nomor_surat, $user_id, $jenis_surat, $keperluan, $tujuan_wilayah,
        $origin['asal_alamat'], $origin['asal_rt'], $origin['asal_rw'], $origin['asal_rt_id'], $origin['asal_rw_id'],
        $origin['asal_kelurahan'], $origin['asal_kecamatan'], $origin['asal_kota'], $origin['asal_provinsi'], $origin['asal_kelurahan_id'], $origin['asal_kecamatan_id'],
        $dokumenPath
    ]);
    $pengajuan_id = $pdo->lastInsertId();

    // Catat Jejak Audit (Audit Trail)
    $logSql = "INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) 
               VALUES (?, 'SUBMITTED', ?, 'warga', 'Permohonan surat diajukan mandiri via aplikasi SIPANTAS', NOW())";
    $logStmt = $pdo->prepare($logSql);
    $logStmt->execute([$pengajuan_id, $user['nama_lengkap']]);

    // Kirim Push Notification & In-App Alert ke Ketua RT wilayah warga bersangkutan
    $notifTitle = "📬 Permohonan Surat Baru Masuk!";
    $notifBody = "Warga {$user['nama_lengkap']} baru saja mengajukan {$jenis_surat} ({$nomor_surat}). Menunggu persetujuan Ketua RT.";
    notifyOfficerByWilayah($pdo, 'rt', $user['rt_id'], $user['rw_id'], '', '', $notifTitle, $notifBody, 'pengajuan_baru', $pengajuan_id);

    // Beri konfirmasi notifikasi kepada warga pemohon
    createInAppNotification($pdo, $user_id, "📬 Permohonan Surat Terkirim", "Permohonan {$jenis_surat} ({$nomor_surat}) berhasil diajukan dan sedang menunggu verifikasi Ketua RT wilayah Anda.", 'pengajuan_baru', $pengajuan_id);

    responseJson(true, "Permohonan $jenis_surat berhasil diajukan dengan nomor $nomor_surat!", [
        "id" => $pengajuan_id,
        "nomor_surat" => $nomor_surat,
        "status" => "menunggu_rt",
        "tujuan_wilayah" => $tujuan_wilayah,
        "dokumen_lampiran" => $dokumenPath ? getBaseUrl() . '/' . $dokumenPath : null
    ]);

} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
