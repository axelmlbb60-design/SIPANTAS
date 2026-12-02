<?php
require_once 'config.php';
require_once 'fcm_helper.php';

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
        $status = isset($_GET['status']) ? trim($_GET['status']) : '';
        $rtId = isset($_GET['rt_id']) ? (int)$_GET['rt_id'] : 0;
        $rwId = isset($_GET['rw_id']) ? (int)$_GET['rw_id'] : 0;

        $where = [];
        $params = [];

        if ($userId > 0) {
            $where[] = "l.user_id = ?";
            $params[] = $userId;
        }

        if ($rtId > 0) {
            $where[] = "u.rt_id = ?";
            $params[] = $rtId;
        }

        if ($rwId > 0) {
            $where[] = "u.rw_id = ?";
            $params[] = $rwId;
        }

        if (!empty($status)) {
            $where[] = "l.status = ?";
            $params[] = $status;
        }

        $whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

        $sql = "SELECT 
                    l.*,
                    u.nama_lengkap,
                    u.nik,
                    u.no_hp,
                    u.rt_id,
                    u.rw_id
                FROM laporan_warga l
                LEFT JOIN users u ON l.user_id = u.id
                $whereSql
                ORDER BY l.created_at DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $laporan = $stmt->fetchAll();

        foreach ($laporan as &$item) {
            if (!empty($item['foto_bukti'])) {
                $item['foto_bukti_url'] = getBaseUrl() . '/' . $item['foto_bukti'];
            }
            if (!empty($item['foto_penanganan'])) {
                $item['foto_penanganan_url'] = getBaseUrl() . '/' . $item['foto_penanganan'];
            }
        }

        responseJson(true, "Daftar laporan warga berhasil dimuat", $laporan);

    } elseif ($method === 'POST') {
        $action = isset($_POST['action']) ? trim($_POST['action']) : 'create';

        if ($action === 'create') {
            $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
            $judul = isset($_POST['judul']) ? trim($_POST['judul']) : '';
            $rawKategori = strtolower(trim($_POST['kategori'] ?? 'infrastruktur'));
            if (strpos($rawKategori, 'bersih') !== false || strpos($rawKategori, 'sampah') !== false) {
                $kategori = 'kebersihan';
            } elseif (strpos($rawKategori, 'aman') !== false) {
                $kategori = 'keamanan';
            } elseif (strpos($rawKategori, 'sosial') !== false) {
                $kategori = 'sosial';
            } elseif (strpos($rawKategori, 'infrastruktur') !== false || strpos($rawKategori, 'fasilitas') !== false || strpos($rawKategori, 'jalan') !== false || strpos($rawKategori, 'lampu') !== false) {
                $kategori = 'infrastruktur';
            } else {
                $kategori = 'lainnya';
            }
            $deskripsi = isset($_POST['deskripsi']) ? trim($_POST['deskripsi']) : '';
            $lokasi = isset($_POST['lokasi']) ? trim($_POST['lokasi']) : '';

            if ($userId <= 0 || empty($judul) || empty($deskripsi)) {
                responseJson(false, "User ID, judul, dan deskripsi laporan wajib diisi", null, 400);
            }

            $fotoBuktiPath = null;
            if (isset($_FILES['foto_bukti']) && $_FILES['foto_bukti']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['foto_bukti'];
                $maxSize = 5 * 1024 * 1024; // 5 MB
                if ($file['size'] > $maxSize) {
                    responseJson(false, "Ukuran file berkas bukti melebihi batas maksimal 5MB", null, 400);
                }

                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $allowed = ['pdf', 'jpg', 'jpeg', 'png'];
                if (!in_array($ext, $allowed)) {
                    responseJson(false, "Format berkas tidak didukung (harus PDF, JPG, JPEG, atau PNG)", null, 400);
                }

                $uploadDir = __DIR__ . '/uploads/laporan';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }

                $filename = 'laporan_' . $userId . '_' . time() . '.' . $ext;
                $targetFile = $uploadDir . '/' . $filename;

                if (move_uploaded_file($file['tmp_name'], $targetFile)) {
                    $fotoBuktiPath = 'uploads/laporan/' . $filename;
                }
            }

            $stmt = $pdo->prepare("INSERT INTO laporan_warga (user_id, judul, kategori, deskripsi, lokasi, foto_bukti, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, 'terkirim', NOW(), NOW())");
            $stmt->execute([$userId, $judul, $kategori, $deskripsi, $lokasi, $fotoBuktiPath]);
            $id = (int)$pdo->lastInsertId();

            // Notifikasi ke warga pelapor, semua Ketua RT wilayah pelapor (atau fallback), dan petugas kelurahan
            $uStmt = $pdo->prepare("SELECT nama_lengkap, rt_id, rw_id, kelurahan_id FROM users WHERE id = ?");
            $uStmt->execute([$userId]);
            $pelapor = $uStmt->fetch();
            $namaPelapor = $pelapor ? $pelapor['nama_lengkap'] : 'Warga';

            createInAppNotification($pdo, $userId, "📢 Laporan Warga Terkirim", "Laporan \"{$judul}\" telah diterima sistem dan diteruskan ke Ketua RT & Kelurahan.", 'laporan', $id);

            $rtRecipients = [];
            if ($pelapor && !empty($pelapor['rt_id'])) {
                $rtStmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(role) IN ('rt', 'rtrw') AND rt_id = ?");
                $rtStmt->execute([$pelapor['rt_id']]);
                $rtRecipients = $rtStmt->fetchAll(PDO::FETCH_COLUMN);
            }
            if (empty($rtRecipients) && $pelapor && !empty($pelapor['rw_id'])) {
                $rtStmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(role) IN ('rt', 'rtrw') AND rw_id = ?");
                $rtStmt->execute([$pelapor['rw_id']]);
                $rtRecipients = $rtStmt->fetchAll(PDO::FETCH_COLUMN);
            }
            if (empty($rtRecipients)) {
                $rtRecipients = $pdo->query("SELECT id FROM users WHERE LOWER(role) IN ('rt', 'rtrw')")->fetchAll(PDO::FETCH_COLUMN);
            }
            foreach (array_unique($rtRecipients) as $rtUid) {
                createInAppNotification($pdo, (int)$rtUid, "📢 Laporan Baru dari Warga", "Warga {$namaPelapor} melaporkan: \"{$judul}\" di {$lokasi}.", 'laporan', $id);
            }

            // Teruskan notifikasi laporan juga ke RW dan Kelurahan
            if ($pelapor && !empty($pelapor['rw_id'])) {
                $rwStmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(role) = 'rw' AND rw_id = ?");
                $rwStmt->execute([$pelapor['rw_id']]);
                foreach ($rwStmt->fetchAll(PDO::FETCH_COLUMN) as $rwUid) {
                    createInAppNotification($pdo, (int)$rwUid, "📢 Laporan Baru Warga RW", "Warga {$namaPelapor} melaporkan: \"{$judul}\" di {$lokasi}.", 'laporan', $id);
                }
            }
            $kelUsers = $pdo->query("SELECT id FROM users WHERE LOWER(role) IN ('kelurahan', 'kecamatan')")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($kelUsers as $kelUid) {
                createInAppNotification($pdo, (int)$kelUid, "📢 Laporan Warga Masuk", "Warga {$namaPelapor} melaporkan: \"{$judul}\" di {$lokasi}.", 'laporan', $id);
            }

            responseJson(true, "Laporan warga berhasil dikirim", [
                'id' => $id,
                'judul' => $judul,
                'status' => 'terkirim',
                'foto_bukti' => $fotoBuktiPath ? getBaseUrl() . '/' . $fotoBuktiPath : null
            ], 201);

        } elseif ($action === 'update_status' || $action === 'selesai_penanganan') {
            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $status = isset($_POST['status']) ? trim($_POST['status']) : 'selesai';
            $tanggapan = isset($_POST['tanggapan']) ? trim($_POST['tanggapan']) : (isset($_POST['catatan_penanganan']) ? trim($_POST['catatan_penanganan']) : '');

            if ($id <= 0 || empty($status)) {
                responseJson(false, "ID laporan dan status wajib diisi", null, 400);
            }

            // Handle Foto Penanganan oleh RT / RW (Maksimal 5MB, format PDF, JPG, JPEG, PNG)
            $fotoPenangananPath = null;
            $uploadDir = __DIR__ . '/uploads/laporan';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            if (isset($_FILES['foto_penanganan']) && $_FILES['foto_penanganan']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['foto_penanganan'];
                $maxSize = 5 * 1024 * 1024; // 5 MB
                if ($file['size'] > $maxSize) {
                    responseJson(false, "Ukuran file bukti penanganan melebihi 5MB", null, 400);
                }
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $allowed = ['pdf', 'jpg', 'jpeg', 'png'];
                if (!in_array($ext, $allowed)) {
                    responseJson(false, "Format berkas penanganan tidak didukung (harus PDF, JPG, JPEG, atau PNG)", null, 400);
                }
                $filename = 'penanganan_' . $id . '_' . time() . '.' . $ext;
                if (move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename)) {
                    $fotoPenangananPath = 'uploads/laporan/' . $filename;
                }
            } elseif (!empty($_POST['foto_penanganan_base64'])) {
                $b64 = $_POST['foto_penanganan_base64'];
                if (strpos($b64, 'base64,') !== false) {
                    $b64 = explode('base64,', $b64)[1];
                }
                $decoded = base64_decode($b64);
                if ($decoded !== false) {
                    $filename = 'penanganan_' . $id . '_' . time() . '.jpg';
                    file_put_contents($uploadDir . '/' . $filename, $decoded);
                    $fotoPenangananPath = 'uploads/laporan/' . $filename;
                }
            }

            if ($fotoPenangananPath) {
                $stmt = $pdo->prepare("UPDATE laporan_warga SET status = ?, tanggapan_petugas = ?, foto_penanganan = ?, tanggal_penanganan = NOW(), updated_at = NOW() WHERE id = ?");
                $stmt->execute([$status, $tanggapan, $fotoPenangananPath, $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE laporan_warga SET status = ?, tanggapan_petugas = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$status, $tanggapan, $id]);
            }

            // Kirim notifikasi ke warga pelapor
            $lapStmt = $pdo->prepare("SELECT user_id, judul FROM laporan_warga WHERE id = ?");
            $lapStmt->execute([$id]);
            if ($lapRow = $lapStmt->fetch()) {
                $statusText = ($status === 'selesai') ? 'Selesai Ditindaklanjuti' : (($status === 'diproses') ? 'Sedang Diproses' : ucfirst($status));
                $pesanNotif = "Laporan Anda \"{$lapRow['judul']}\" berstatus: {$statusText}." . (!empty($tanggapan) ? " Tanggapan: {$tanggapan}" : "");
                createInAppNotification($pdo, (int)$lapRow['user_id'], "🛠️ Pembaruan Status Laporan", $pesanNotif, 'laporan', $id);
            }

            responseJson(true, "Laporan penanganan warga berhasil diperbarui!", [
                'id' => $id,
                'status' => $status,
                'tanggapan' => $tanggapan,
                'foto_penanganan' => $fotoPenangananPath ? getBaseUrl() . '/' . $fotoPenangananPath : null
            ]);

        } elseif ($action === 'delete') {
            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;

            $stmt = $pdo->prepare("DELETE FROM laporan_warga WHERE id = ? AND (user_id = ? OR ? = 0)");
            $stmt->execute([$id, $userId, $userId]);

            responseJson(true, "Laporan berhasil dihapus");
        } else {
            responseJson(false, "Aksi laporan tidak dikenali", null, 400);
        }
    } else {
        responseJson(false, "Method tidak didukung", null, 405);
    }
} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
