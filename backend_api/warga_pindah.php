<?php
require_once 'config.php';
require_once 'fcm_helper.php';
require_once 'relocation_helper.php';

ensurePindahColumns($pdo);

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'POST') {
        $action = isset($_POST['action']) ? trim($_POST['action']) : 'ajukan_pindah';
        $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;

        if ($userId <= 0) {
            responseJson(false, "User ID wajib diisi", null, 400);
        }

        if ($action === 'ajukan_pindah') {
            $alamatJalan = isset($_POST['alamat_jalan']) ? trim($_POST['alamat_jalan']) : '';
            $rtTujuan = normalizeWilayahNomor($_POST['rt_tujuan'] ?? '', '');
            $rwTujuan = normalizeWilayahNomor($_POST['rw_tujuan'] ?? '', '');
            $kelTujuan = isset($_POST['kelurahan_tujuan']) ? trim($_POST['kelurahan_tujuan']) : '';
            $kecTujuan = isset($_POST['kecamatan_tujuan']) ? trim($_POST['kecamatan_tujuan']) : '';
            $kotaTujuan = isset($_POST['kota_tujuan']) ? trim($_POST['kota_tujuan']) : '';
            $provTujuan = isset($_POST['provinsi_tujuan']) ? trim($_POST['provinsi_tujuan']) : '';
            $alamatTujuanLegacy = isset($_POST['alamat_tujuan']) ? trim($_POST['alamat_tujuan']) : '';
            $alasanPindah = isset($_POST['alasan_pindah']) ? trim($_POST['alasan_pindah']) : '';

            // If structured fields are provided, build complete destination address
            if ($rtTujuan !== '' || $rwTujuan !== '' || $kelTujuan !== '' || $kecTujuan !== '' || $kotaTujuan !== '' || $provTujuan !== '') {
                if ($rtTujuan === '' || $rwTujuan === '' || $kelTujuan === '' || $kecTujuan === '' || $kotaTujuan === '' || $provTujuan === '') {
                    responseJson(false, "Harap lengkapi seluruh kolom alamat tujuan pindah: RT, RW, Kelurahan, Kecamatan, Kota, dan Provinsi!", null, 400);
                }
                $parts = [];
                if ($alamatJalan !== '') $parts[] = $alamatJalan;
                $parts[] = "RT {$rtTujuan} / RW {$rwTujuan}";
                $parts[] = "Kel. {$kelTujuan}";
                $parts[] = "Kec. {$kecTujuan}";
                $parts[] = $kotaTujuan;
                $parts[] = "Prov. {$provTujuan}";
                $alamatTujuan = implode(', ', $parts);
            } else {
                $alamatTujuan = $alamatTujuanLegacy;
                if ($alamatJalan === '' && $alamatTujuan !== '') {
                    $alamatJalan = $alamatTujuan;
                }
            }

            if (empty($alamatTujuan)) {
                responseJson(false, "Alamat tujuan pindah wajib diisi", null, 400);
            }

            // Ambil data warga saat ini (sebelum pindah)
            $stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmtUser->execute([$userId]);
            $user = $stmtUser->fetch();

            if (!$user) {
                responseJson(false, "Data pengguna tidak ditemukan", null, 404);
            }

            // Handle dokumen pendukung (KTP/KK/Surat Alasan Pindah) terlebih dahulu sebelum ubah status
            $dokumenPath = null;
            $uploadDir = __DIR__ . '/uploads/dokumen/';
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0777, true);
            }

            if (isset($_FILES['dokumen_pendukung']) && $_FILES['dokumen_pendukung']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['dokumen_pendukung'];
                $maxSize = 5 * 1024 * 1024; // 5 MB
                if ($file['size'] > $maxSize) {
                    responseJson(false, "Ukuran dokumen pendukung pindah melebihi batas maksimal 5 MB!", null, 400);
                }

                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if (empty($ext) && function_exists('mime_content_type')) {
                    $mime = @mime_content_type($file['tmp_name']);
                    if ($mime === 'application/pdf') $ext = 'pdf';
                    elseif ($mime === 'image/png') $ext = 'png';
                    elseif ($mime === 'image/jpeg' || $mime === 'image/jpg') $ext = 'jpg';
                }
                if (empty($ext)) {
                    $ext = 'jpg';
                }
                $allowed = ['pdf', 'jpg', 'jpeg', 'png'];
                if (!in_array($ext, $allowed)) {
                    responseJson(false, "Format berkas tidak didukung! Harap unggah format PDF, JPG, JPEG, atau PNG.", null, 400);
                }

                $filename = 'pindah_' . $userId . '_' . time() . '.' . $ext;
                if (move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
                    $dokumenPath = 'uploads/dokumen/' . $filename;
                }
            } elseif (!empty($_POST['dokumen_pendukung_base64'])) {
                $b64 = $_POST['dokumen_pendukung_base64'];
                if (strpos($b64, 'base64,') !== false) {
                    $b64 = explode('base64,', $b64)[1];
                }
                $decoded = base64_decode($b64);
                if ($decoded !== false && strlen($decoded) > 32) {
                    $filename = 'pindah_' . $userId . '_' . time() . '.jpg';
                    file_put_contents($uploadDir . $filename, $decoded);
                    $dokumenPath = 'uploads/dokumen/' . $filename;
                }
            }

            $nomorSurat = 'PINDAH-' . date('ymd') . '-' . str_pad($userId, 3, '0', STR_PAD_LEFT) . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
            $keperluanText = "Pindah domisili ke: {$alamatTujuan}" . ($alasanPindah !== '' ? ". Alasan: {$alasanPindah}" : "");

            // Snapshot origin RT/RW & address at submission time
            $asalRtNomor = null;
            $asalRwNomor = null;
            if (!empty($user['rt_id'])) {
                $qAsalRt = $pdo->prepare("SELECT nomor_rt FROM wilayah_rt WHERE id = ? LIMIT 1");
                $qAsalRt->execute([$user['rt_id']]);
                $asalRtNomor = $qAsalRt->fetchColumn() ?: null;
            }
            if (!empty($user['rw_id'])) {
                $qAsalRw = $pdo->prepare("SELECT nomor_rw FROM wilayah_rw WHERE id = ? LIMIT 1");
                $qAsalRw->execute([$user['rw_id']]);
                $asalRwNomor = $qAsalRw->fetchColumn() ?: null;
            }
            $asalAlamat = $user['alamat_domisili'] ?: ($user['alamat_ktp'] ?: null);

            $stmtSurat = $pdo->prepare("
                INSERT INTO pengajuan_surat
                (user_id, nomor_surat, jenis_surat, keperluan, tujuan_wilayah,
                 pindah_alamat_jalan, pindah_rt, pindah_rw, pindah_kelurahan, pindah_kecamatan, pindah_kota, pindah_provinsi, pindah_alasan,
                 asal_alamat, asal_rt, asal_rw, asal_rt_id, asal_rw_id,
                 dokumen_lampiran, status, created_at, updated_at)
                VALUES (?, ?, 'Surat Keterangan Pindah Domisili', ?, 'ktp_asli', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'menunggu_rt', NOW(), NOW())
            ");
            $stmtSurat->execute([
                $userId,
                $nomorSurat,
                $keperluanText,
                $alamatJalan,
                $rtTujuan ?: null,
                $rwTujuan ?: null,
                $kelTujuan ?: null,
                $kecTujuan ?: null,
                $kotaTujuan ?: null,
                $provTujuan ?: null,
                $alasanPindah ?: null,
                $asalAlamat,
                $asalRtNomor,
                $asalRwNomor,
                $user['rt_id'] ?: null,
                $user['rw_id'] ?: null,
                $dokumenPath
            ]);
            $pengajuanId = (int)$pdo->lastInsertId();

            // Update status_akun menjadi 'proses_pindah' setelah pengajuan berhasil tersimpan
            $stmt = $pdo->prepare("UPDATE users SET status_akun = 'proses_pindah', updated_at = NOW() WHERE id = ?");
            $stmt->execute([$userId]);

            // Audit log
            $stmtLog = $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (?, 'SUBMITTED', ?, 'warga', ?, NOW())");
            $stmtLog->execute([$pengajuanId, $user['nama_lengkap'], "Permohonan pindah domisili diajukan ke tujuan: {$alamatTujuan}"]);

            // Notifikasi ke semua Ketua RT wilayah asal warga (atau fallback kelurahan)
            $rtNotified = false;
            if (!empty($user['rt_id'])) {
                $rtStmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(role) IN ('rt', 'rtrw') AND rt_id = ?");
                $rtStmt->execute([$user['rt_id']]);
                foreach ($rtStmt->fetchAll() as $rtUser) {
                    $rtNotified = true;
                    createInAppNotification(
                        $pdo,
                        $rtUser['id'],
                        "🚚 Permohonan Pindah Domisili Baru",
                        "Warga {$user['nama_lengkap']} mengajukan pindah domisili ke {$alamatTujuan} ({$nomorSurat}). Menunggu verifikasi Ketua RT.",
                        'surat',
                        $pengajuanId
                    );
                }
            }
            if (!$rtNotified) {
                $rtAll = $pdo->query("SELECT id FROM users WHERE LOWER(role) IN ('rt', 'rtrw')")->fetchAll();
                foreach ($rtAll as $rtUser) {
                    createInAppNotification(
                        $pdo,
                        $rtUser['id'],
                        "🚚 Permohonan Pindah Domisili Baru",
                        "Warga {$user['nama_lengkap']} mengajukan pindah domisili ke {$alamatTujuan} ({$nomorSurat}). Menunggu verifikasi Ketua RT.",
                        'surat',
                        $pengajuanId
                    );
                }
            }

            // Notifikasi ke warga pemohon
            createInAppNotification(
                $pdo,
                $userId,
                "🚚 Permohonan Pindah Domisili Terkirim",
                "Permohonan pindah domisili ke {$alamatTujuan} ({$nomorSurat}) telah dikirim. Setelah disetujui RT, RW, hingga Kelurahan, alamat Anda akan otomatis berpindah.",
                'surat',
                $pengajuanId
            );

            responseJson(true, "Permohonan pindah domisili berhasil diajukan dan diteruskan ke Ketua RT", [
                'user_id' => $userId,
                'status_akun' => 'proses_pindah',
                'pengajuan_id' => $pengajuanId,
                'nomor_surat' => $nomorSurat,
                'alamat_tujuan' => $alamatTujuan
            ]);

        } elseif ($action === 'terima_rt_baru') {
            $newKecamatan = isset($_POST['kecamatan_id']) ? (int)$_POST['kecamatan_id'] : null;
            $newKelurahan = isset($_POST['kelurahan_id']) ? (int)$_POST['kelurahan_id'] : null;
            $newRw = isset($_POST['rw_id']) ? (int)$_POST['rw_id'] : null;
            $newRt = isset($_POST['rt_id']) ? (int)$_POST['rt_id'] : null;

            $stmt = $pdo->prepare("UPDATE users SET status_akun = 'aktif', kecamatan_id = COALESCE(?, kecamatan_id), kelurahan_id = COALESCE(?, kelurahan_id), rw_id = COALESCE(?, rw_id), rt_id = COALESCE(?, rt_id), updated_at = NOW() WHERE id = ?");
            $stmt->execute([$newKecamatan, $newKelurahan, $newRw, $newRt, $userId]);

            responseJson(true, "Warga berhasil diterima di wilayah RT baru dan status akun telah Aktif kembali", [
                'user_id' => $userId,
                'status_akun' => 'aktif'
            ]);

        } else {
            responseJson(false, "Aksi tidak dikenali", null, 400);
        }
    } else {
        responseJson(false, "Method tidak didukung", null, 405);
    }
} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
