<?php
require_once 'config.php';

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

            $resultSlots = [];
            $totalBookedToday = 0;
            foreach ($slotsConfig as $idx => $s) {
                $booked = isset($bookedCounts[$s['sesi']]) ? $bookedCounts[$s['sesi']] : 0;
                $totalBookedToday += $booked;
                $remaining = max(0, $s['quota'] - $booked);
                $prefix = (stripos($layanan, 'Loket 2') !== false) ? 'B' : ((stripos($layanan, 'Loket 3') !== false) ? 'C' : 'A');
                $predictedNo = $prefix . '-' . str_pad($booked + 1, 3, '0', STR_PAD_LEFT);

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
            $prefix = 'A';
            if (stripos($layanan, 'Loket 2') !== false || stripos($layanan, 'Kependudukan') !== false) {
                $prefix = 'B';
            } elseif (stripos($layanan, 'Loket 3') !== false || stripos($layanan, 'Pengaduan') !== false) {
                $prefix = 'C';
            }

            if (!empty($pilihanNomor)) {
                $nomorTiket = $pilihanNomor;
                // Cek apakah nomor tiket sudah dipakai pada tanggal yang sama
                $checkStmt = $pdo->prepare("SELECT id FROM antrean_layanan WHERE tanggal = ? AND nomor_tiket = ?");
                $checkStmt->execute([$tanggal, $nomorTiket]);
                if ($checkStmt->fetch()) {
                    // Jika sudah dipakai, generate nomor berikutnya
                    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM antrean_layanan WHERE tanggal = ? AND nomor_tiket LIKE ?");
                    $stmtCount->execute([$tanggal, "$prefix-%"]);
                    $count = (int)$stmtCount->fetchColumn();
                    $nomorTiket = $prefix . '-' . str_pad($count + 1, 3, '0', STR_PAD_LEFT);
                }
            } else {
                // Generate next ticket number for the loket & day
                $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM antrean_layanan WHERE tanggal = ? AND nomor_tiket LIKE ?");
                $stmtCount->execute([$tanggal, "$prefix-%"]);
                $count = (int)$stmtCount->fetchColumn();
                $nomorTiket = $prefix . '-' . str_pad($count + 1, 3, '0', STR_PAD_LEFT);
            }

            $stmt = $pdo->prepare("INSERT INTO antrean_layanan (nomor_tiket, user_id, layanan, tanggal, sesi, status, created_at) VALUES (?, ?, ?, ?, ?, 'menunggu', NOW())");
            $stmt->execute([$nomorTiket, $userId, $layanan, $tanggal, $sesi]);
            $id = $pdo->lastInsertId();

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

        } elseif ($action === 'cancel') {
            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;

            if ($id <= 0) {
                responseJson(false, "ID antrean tidak valid", null, 400);
            }

            $stmt = $pdo->prepare("UPDATE antrean_layanan SET status = 'batal' WHERE id = ? AND (user_id = ? OR ? = 0)");
            $stmt->execute([$id, $userId, $userId]);

            responseJson(true, "Nomor antrean berhasil dibatalkan");

        } elseif ($action === 'update_status') {
            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            $status = isset($_POST['status']) ? trim($_POST['status']) : ''; // 'menunggu', 'selesai', 'batal'

            if ($id <= 0 || empty($status)) {
                responseJson(false, "ID dan status wajib diisi", null, 400);
            }

            $stmt = $pdo->prepare("UPDATE antrean_layanan SET status = ? WHERE id = ?");
            $stmt->execute([$status, $id]);

            responseJson(true, "Status antrean berhasil diperbarui");
        } else {
            responseJson(false, "Aksi antrean tidak dikenali", null, 400);
        }
    }
} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
