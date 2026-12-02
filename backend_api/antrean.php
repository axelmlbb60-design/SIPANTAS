<?php
require_once 'config.php';
require_once 'fcm_helper.php';
require_once 'relocation_helper.php';

ensureAntreanUniqueIndex($pdo);

function getLoketPrefix($layanan) {
    if (stripos($layanan, 'Loket 2') !== false || stripos($layanan, 'Kependudukan') !== false) {
        return 'B';
    }
    if (stripos($layanan, 'Loket 3') !== false || stripos($layanan, 'Pengaduan') !== false) {
        return 'C';
    }
    return 'A';
}

function getNextAvailableTicketSeq($pdo, $tanggal, $prefix) {
    $stmtMax = $pdo->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING(nomor_tiket, 3) AS UNSIGNED)), 0) FROM antrean_layanan WHERE tanggal = ? AND nomor_tiket LIKE ?");
    $stmtMax->execute([$tanggal, "$prefix-%"]);
    return max(1, (int)$stmtMax->fetchColumn() + 1);
}

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        $action = isset($_GET['action']) ? trim($_GET['action']) : 'list';

        if ($action === 'slots') {
            $tanggal = isset($_GET['tanggal']) ? trim($_GET['tanggal']) : date('Y-m-d');
            $layanan = isset($_GET['layanan']) ? trim($_GET['layanan']) : 'Loket 1 · Pelayanan Surat & Legalisir';

            $slotsConfig = [
                ['sesi' => '08.00 – 09.00 WITA', 'label' => 'Sesi 1 (Pagi Awal)', 'quota' => 10],
                ['sesi' => '09.00 – 10.00 WITA', 'label' => 'Sesi 2 (Pagi)', 'quota' => 10],
                ['sesi' => '10.00 – 11.30 WITA', 'label' => 'Sesi 3 (Menjelang Siang)', 'quota' => 10],
                ['sesi' => '13.00 – 14.30 WITA', 'label' => 'Sesi 4 (Siang)', 'quota' => 10]
            ];

            $stmtCount = $pdo->prepare("SELECT sesi, COUNT(*) as total FROM antrean_layanan WHERE tanggal = ? AND status != 'batal' GROUP BY sesi");
            $stmtCount->execute([$tanggal]);
            $bookedCounts = [];
            while ($row = $stmtCount->fetch()) {
                $bookedCounts[$row['sesi']] = (int)$row['total'];
            }

            $prefix = getLoketPrefix($layanan);
            $nextPrefixSeq = getNextAvailableTicketSeq($pdo, $tanggal, $prefix);

            $resultSlots = [];
            $totalBookedToday = 0;
            foreach ($slotsConfig as $idx => $s) {
                $booked = isset($bookedCounts[$s['sesi']]) ? $bookedCounts[$s['sesi']] : 0;
                $totalBookedToday += $booked;
                $remaining = max(0, $s['quota'] - $booked);
                $predictedNo = $prefix . '-' . str_pad($nextPrefixSeq, 3, '0', STR_PAD_LEFT);

                $resultSlots[] = [
                    'id' => $idx + 1,
                    'sesi' => $s['sesi'],
                    'label' => $s['label'],
                    'quota' => $s['quota'],
                    'terisi' => $booked,
                    'sisa' => $remaining,
                    'estimasi_nomor' => $predictedNo,
                    'is_available' => $remaining > 0
                ];
            }

            responseJson(true, "Informasi slot antrean berhasil dimuat", [
                'tanggal' => $tanggal,
                'layanan' => $layanan,
                'slots' => $resultSlots
            ]);
            exit;
        }

        $userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
        $tanggal = isset($_GET['tanggal']) ? trim($_GET['tanggal']) : '';

        $where = [];
        $params = [];

        if ($userId > 0) {
            $where[] = "a.user_id = ?";
            $params[] = $userId;
        }

        if (!empty($tanggal)) {
            $where[] = "a.tanggal = ?";
            $params[] = $tanggal;
        }

        $whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

        $sql = "SELECT 
                    a.*,
                    u.nama_lengkap,
                    u.nik,
                    u.no_hp
                FROM antrean_layanan a
                LEFT JOIN users u ON a.user_id = u.id
                $whereSql
                ORDER BY a.tanggal DESC, a.nomor_tiket ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $antrean = $stmt->fetchAll();

        responseJson(true, "Daftar antrean berhasil dimuat", $antrean);

    } elseif ($method === 'POST') {
        $action = isset($_POST['action']) ? trim($_POST['action']) : 'create';

        if ($action === 'create') {
            $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
            $layanan = isset($_POST['layanan']) ? trim($_POST['layanan']) : 'Loket 1 · Pelayanan Surat & Legalisir';
            $tanggal = isset($_POST['tanggal']) ? trim($_POST['tanggal']) : date('Y-m-d');
            $sesi = isset($_POST['sesi']) ? trim($_POST['sesi']) : '08.00 – 09.00 WITA';
            $pilihanNomor = isset($_POST['nomor_tiket']) ? trim($_POST['nomor_tiket']) : '';

            if ($userId <= 0) {
                responseJson(false, "User ID wajib diisi", null, 400);
            }

            // Determine prefix based on loket
            $prefix = getLoketPrefix($layanan);

            // Cari nomor tiket yang belum dipakai pada tanggal dipilih (dan bebas bentrok constraint)
            $seq = getNextAvailableTicketSeq($pdo, $tanggal, $prefix);

            $nomorTiket = !empty($pilihanNomor) ? $pilihanNomor : ($prefix . '-' . str_pad($seq, 3, '0', STR_PAD_LEFT));
            $checkStmt = $pdo->prepare("SELECT id FROM antrean_layanan WHERE tanggal = ? AND nomor_tiket = ? LIMIT 1");

            $inserted = false;
            $attempts = 0;
            while ($attempts < 200) {
                $checkStmt->execute([$tanggal, $nomorTiket]);
                if (!$checkStmt->fetch()) {
                    try {
                        $stmt = $pdo->prepare("INSERT INTO antrean_layanan (nomor_tiket, user_id, layanan, tanggal, sesi, status, created_at) VALUES (?, ?, ?, ?, ?, 'menunggu', NOW())");
                        $stmt->execute([$nomorTiket, $userId, $layanan, $tanggal, $sesi]);
                        $inserted = true;
                        break;
                    } catch (PDOException $insEx) {
                        if ($insEx->getCode() == '23000') {
                            $seq++;
                            $nomorTiket = $prefix . '-' . str_pad($seq, 3, '0', STR_PAD_LEFT);
                            $attempts++;
                            continue;
                        }
                        throw $insEx;
                    }
                }
                $nomorTiket = $prefix . '-' . str_pad($seq, 3, '0', STR_PAD_LEFT);
                $seq++;
                $attempts++;
            }

            if (!$inserted) {
                responseJson(false, "Gagal membuat nomor antrean baru karena kuota nomor penuh.", null, 500);
            }
            $id = $pdo->lastInsertId();

            createInAppNotification($pdo, $userId, "🎫 Tiket Antrean {$nomorTiket} Terdaftar", "Jadwal kunjungan Anda pada {$tanggal} ({$sesi}) untuk {$layanan} telah tercatat.", 'antrean', (int)$id);

            responseJson(true, "Tiket antrean berhasil dibuat", [
                'id' => (int)$id,
                'nomor_tiket' => $nomorTiket,
                'user_id' => (int)$userId,
                'layanan' => $layanan,
                'tanggal' => $tanggal,
                'sesi' => $sesi,
                'status' => 'menunggu',
                'created_at' => date('Y-m-d H:i:s')
            ], 201);

        } elseif ($action === 'update') {
            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
            $layanan = isset($_POST['layanan']) ? trim($_POST['layanan']) : '';
            $tanggal = isset($_POST['tanggal']) ? trim($_POST['tanggal']) : '';
            $sesi = isset($_POST['sesi']) ? trim($_POST['sesi']) : '';

            if ($id <= 0 || $userId <= 0 || empty($layanan) || empty($tanggal) || empty($sesi)) {
                responseJson(false, "ID antrean, user, layanan, tanggal, dan sesi wajib diisi", null, 400);
            }

            $stmtCur = $pdo->prepare("SELECT * FROM antrean_layanan WHERE id = ? AND user_id = ? LIMIT 1");
            $stmtCur->execute([$id, $userId]);
            $existing = $stmtCur->fetch();
            if (!$existing) {
                responseJson(false, "Data antrean tidak ditemukan", null, 404);
            }
            if ($existing['status'] !== 'menunggu') {
                responseJson(false, "Hanya antrean berstatus Menunggu yang dapat diubah jadwalnya", null, 400);
            }

            $stmtQuota = $pdo->prepare("SELECT COUNT(*) FROM antrean_layanan WHERE tanggal = ? AND sesi = ? AND status != 'batal' AND id != ?");
            $stmtQuota->execute([$tanggal, $sesi, $id]);
            if ((int)$stmtQuota->fetchColumn() >= 10) {
                responseJson(false, "Kuota sesi {$sesi} pada tanggal {$tanggal} sudah penuh. Silakan pilih sesi lain.", null, 400);
            }

            $newPrefix = getLoketPrefix($layanan);
            $oldPrefix = strtoupper(substr($existing['nomor_tiket'], 0, 1));
            $nomorTiket = $existing['nomor_tiket'];

            if ($tanggal === $existing['tanggal'] && $newPrefix === $oldPrefix) {
                $stmtUpd = $pdo->prepare("UPDATE antrean_layanan SET layanan = ?, tanggal = ?, sesi = ? WHERE id = ? AND user_id = ?");
                $stmtUpd->execute([$layanan, $tanggal, $sesi, $id, $userId]);
            } else {
                $seq = getNextAvailableTicketSeq($pdo, $tanggal, $newPrefix);
                $nomorTiket = $newPrefix . '-' . str_pad($seq, 3, '0', STR_PAD_LEFT);
                $checkStmt = $pdo->prepare("SELECT id FROM antrean_layanan WHERE tanggal = ? AND nomor_tiket = ? AND id != ? LIMIT 1");

                $updated = false;
                $attempts = 0;
                while ($attempts < 200) {
                    $checkStmt->execute([$tanggal, $nomorTiket, $id]);
                    if (!$checkStmt->fetch()) {
                        try {
                            $stmtUpd = $pdo->prepare("UPDATE antrean_layanan SET nomor_tiket = ?, layanan = ?, tanggal = ?, sesi = ? WHERE id = ? AND user_id = ?");
                            $stmtUpd->execute([$nomorTiket, $layanan, $tanggal, $sesi, $id, $userId]);
                            $updated = true;
                            break;
                        } catch (PDOException $updEx) {
                            if ($updEx->getCode() == '23000') {
                                $seq++;
                                $nomorTiket = $newPrefix . '-' . str_pad($seq, 3, '0', STR_PAD_LEFT);
                                $attempts++;
                                continue;
                            }
                            throw $updEx;
                        }
                    }
                    $seq++;
                    $nomorTiket = $newPrefix . '-' . str_pad($seq, 3, '0', STR_PAD_LEFT);
                    $attempts++;
                }

                if (!$updated) {
                    responseJson(false, "Gagal memperbarui nomor antrean karena kuota penuh.", null, 500);
                }
            }

            createInAppNotification($pdo, $userId, "🔄 Jadwal Antrean {$nomorTiket} Diperbarui", "Jadwal kunjungan Anda diperbarui ke {$tanggal} ({$sesi}) untuk {$layanan}.", 'antrean', $id);

            responseJson(true, "Jadwal antrean berhasil diperbarui", [
                'id' => $id,
                'nomor_tiket' => $nomorTiket,
                'user_id' => $userId,
                'layanan' => $layanan,
                'tanggal' => $tanggal,
                'sesi' => $sesi,
                'status' => 'menunggu',
                'created_at' => $existing['created_at']
            ]);

        } elseif ($action === 'cancel') {
            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;

            if ($id <= 0) {
                responseJson(false, "ID antrean tidak valid", null, 400);
            }

            $stmtCheck = $pdo->prepare("SELECT id, user_id, nomor_tiket, status FROM antrean_layanan WHERE id = ? AND (user_id = ? OR ? = 0) LIMIT 1");
            $stmtCheck->execute([$id, $userId, $userId]);
            $row = $stmtCheck->fetch();
            if (!$row) {
                responseJson(false, "Data antrean tidak ditemukan", null, 404);
            }
            if ($row['status'] === 'selesai') {
                responseJson(false, "Antrean yang sudah selesai tidak dapat dibatalkan", null, 400);
            }

            $stmt = $pdo->prepare("UPDATE antrean_layanan SET status = 'batal' WHERE id = ? AND (user_id = ? OR ? = 0)");
            $stmt->execute([$id, $userId, $userId]);

            createInAppNotification($pdo, (int)$row['user_id'], "❌ Antrean {$row['nomor_tiket']} Dibatalkan", "Nomor antrean {$row['nomor_tiket']} telah Anda batalkan. Anda dapat memesan ulang kapan saja.", 'antrean', $id);

            responseJson(true, "Nomor antrean berhasil dibatalkan");

        } elseif ($action === 'update_status') {
            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $status = isset($_POST['status']) ? trim($_POST['status']) : ''; // 'menunggu', 'selesai', 'batal'

            if ($id <= 0 || empty($status)) {
                responseJson(false, "ID dan status wajib diisi", null, 400);
            }

            $stmt = $pdo->prepare("UPDATE antrean_layanan SET status = ? WHERE id = ?");
            $stmt->execute([$status, $id]);

            $aStmt = $pdo->prepare("SELECT user_id, nomor_tiket, nomor_loket FROM antrean_layanan WHERE id = ?");
            $aStmt->execute([$id]);
            if ($aRow = $aStmt->fetch()) {
                $loketInfo = !empty($aRow['nomor_loket']) ? " ke Loket {$aRow['nomor_loket']}" : "";
                createInAppNotification($pdo, (int)$aRow['user_id'], "🔔 Status Antrean {$aRow['nomor_tiket']}", "Nomor antrean Anda {$aRow['nomor_tiket']} kini berstatus: " . ucfirst($status) . $loketInfo . ".", 'antrean', $id);
            }

            responseJson(true, "Status antrean berhasil diperbarui");
        } else {
            responseJson(false, "Aksi antrean tidak dikenali", null, 400);
        }
    }
} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
