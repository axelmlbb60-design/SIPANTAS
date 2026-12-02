<?php
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'POST') {
        $action = isset($_POST['action']) ? trim($_POST['action']) : '';
        $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;

        if ($userId <= 0) {
            responseJson(false, "User ID wajib diisi", null, 400);
        }

        if ($action === 'ajukan_pindah') {
            $alamatTujuan = isset($_POST['alamat_tujuan']) ? trim($_POST['alamat_tujuan']) : '';
            $alasanPindah = isset($_POST['alasan_pindah']) ? trim($_POST['alasan_pindah']) : '';

            if (empty($alamatTujuan)) {
                responseJson(false, "Alamat tujuan pindah wajib diisi", null, 400);
            }

            // Update user status to 'proses_pindah'
            $stmt = $pdo->prepare("UPDATE users SET status_akun = 'proses_pindah', alamat_domisili = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$alamatTujuan, $userId]);

            // Handle dokumen pendukung (KTP/KK/Surat Alasan Pindah)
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
                if ($decoded !== false) {
                    $filename = 'pindah_' . $userId . '_' . time() . '.jpg';
                    file_put_contents($uploadDir . $filename, $decoded);
                    $dokumenPath = 'uploads/dokumen/' . $filename;
                }
            }

            // Create Surat Keterangan Pindah Domisili automatically with optional dokumen_lampiran
            $stmtUser = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmtUser->execute([$userId]);
            $user = $stmtUser->fetch();

            $nomorSurat = 'SIP/' . date('Ym') . '/DOM/' . str_pad($userId, 4, '0', STR_PAD_LEFT);
            $stmtSurat = $pdo->prepare("INSERT INTO pengajuan_surat (user_id, nomor_surat, jenis_surat, keperluan, tujuan_wilayah, dokumen_lampiran, status, created_at, updated_at) VALUES (?, ?, 'Surat Keterangan Pindah Domisili', ?, 'ktp_asli', ?, 'menunggu_rt', NOW(), NOW())");
            $stmtSurat->execute([$userId, $nomorSurat, "Pindah domisili ke: " . $alamatTujuan . ". Alasan: " . $alasanPindah, $dokumenPath]);
            $pengajuanId = $pdo->lastInsertId();

            // Audit log
            $stmtLog = $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (?, 'SUBMITTED', ?, 'warga', 'Permohonan pindah domisili diajukan', NOW())");
            $stmtLog->execute([$pengajuanId, $user['nama_lengkap']]);

            responseJson(true, "Permohonan pindah domisili berhasil diajukan", [
                'user_id' => $userId,
                'status_akun' => 'proses_pindah',
                'pengajuan_id' => $pengajuanId,
                'nomor_surat' => $nomorSurat
            ]);

        } elseif ($action === 'terima_rt_baru') {
            // RT Baru accepts the relocated citizen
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
