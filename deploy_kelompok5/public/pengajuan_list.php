<?php
require_once 'config.php';
require_once 'relocation_helper.php';

$userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$role = isset($_GET['role']) ? trim($_GET['role']) : '';
$status = isset($_GET['status']) ? trim($_GET['status']) : '';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

try {
    $whereClauses = [];
    $params = [];

    $officerRtId = isset($_GET['rt_id']) ? (int)$_GET['rt_id'] : 0;
    $officerRwId = isset($_GET['rw_id']) ? (int)$_GET['rw_id'] : 0;

    // Ambil data penugasan wilayah jika userId diberikan
    if ($userId > 0) {
        $uStmt = $pdo->prepare("SELECT role, rt_id, rw_id FROM users WHERE id = ?");
        $uStmt->execute([$userId]);
        $currUser = $uStmt->fetch();
        if ($currUser) {
            if (empty($role)) {
                $role = $currUser['role'];
            }
            if ($officerRtId <= 0 && !empty($currUser['rt_id'])) {
                $officerRtId = (int)$currUser['rt_id'];
            }
            if ($officerRwId <= 0 && !empty($currUser['rw_id'])) {
                $officerRwId = (int)$currUser['rw_id'];
            }
        }
    }

    // Filter by user for warga role
    if ($userId > 0 && ($role === 'warga' || empty($role))) {
        $whereClauses[] = "p.user_id = ?";
        $params[] = $userId;
    }

    list($offRtNorm, $offRwNorm) = resolveWilayahNomorByIds($pdo, $officerRtId, $officerRwId);

    // Role-based territorial filtering for officers
    if ($role === 'rt') {
        if ($officerRtId > 0) {
            $whereClauses[] = "(u.rt_id = ? OR ((rt.nomor_rt = ? OR CAST(rt.nomor_rt AS UNSIGNED) = CAST(? AS UNSIGNED)) AND (rw.nomor_rw = ? OR CAST(rw.nomor_rw AS UNSIGNED) = CAST(? AS UNSIGNED) OR u.rw_id = ?)))";
            array_push($params, $officerRtId, $offRtNorm, $offRtNorm, $offRwNorm, $offRwNorm, $officerRwId);
        }
        if (!empty($status)) {
            $whereClauses[] = "p.status = ?";
            $params[] = $status;
        } else {
            $whereClauses[] = "p.status IN ('menunggu_rt', 'menunggu_rw', 'menunggu_kelurahan', 'menunggu_kecamatan', 'siap_diambil', 'selesai', 'ditolak_rt')";
        }
    } elseif ($role === 'rw') {
        if ($officerRwId > 0) {
            $whereClauses[] = "(u.rw_id = ? OR rw.nomor_rw = ? OR CAST(rw.nomor_rw AS UNSIGNED) = CAST(? AS UNSIGNED))";
            array_push($params, $officerRwId, $offRwNorm, $offRwNorm);
        }
        if (!empty($status)) {
            $whereClauses[] = "p.status = ?";
            $params[] = $status;
        } else {
            $whereClauses[] = "p.status IN ('menunggu_rw', 'menunggu_kelurahan', 'menunggu_kecamatan', 'siap_diambil', 'selesai', 'ditolak_rw')";
        }
    } elseif ($role === 'rtrw') {
        if ($officerRtId > 0) {
            $whereClauses[] = "u.rt_id = ?";
            $params[] = $officerRtId;
        }
        if (!empty($status)) {
            $whereClauses[] = "p.status = ?";
            $params[] = $status;
        }
    } elseif ($role === 'kelurahan' || $role === 'kecamatan') {
        if (!empty($status)) {
            if ($status === 'menunggu_kelurahan' || $status === 'menunggu_kecamatan') {
                $whereClauses[] = "p.status IN ('menunggu_kelurahan', 'menunggu_kecamatan')";
            } else {
                $whereClauses[] = "p.status = ?";
                $params[] = $status;
            }
        } else {
            $whereClauses[] = "p.status IN ('menunggu_kelurahan', 'menunggu_kecamatan', 'siap_diambil', 'selesai', 'ditolak_kelurahan', 'ditolak_kecamatan')";
        }
    }

    // Explicit status filter if provided and not already handled
    if (!empty($status) && $role !== 'rt' && $role !== 'rw' && $role !== 'rtrw' && $role !== 'kelurahan' && $role !== 'kecamatan') {
        $whereClauses[] = "p.status = ?";
        $params[] = $status;
    }

    if (!empty($search)) {
        $whereClauses[] = "(p.nomor_surat LIKE ? OR p.jenis_surat LIKE ? OR u.nama_lengkap LIKE ? OR u.nik LIKE ?)";
        $searchTerm = "%$search%";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }

    $whereSql = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

    $sql = "SELECT 
                p.*,
                u.nama_lengkap,
                u.nik,
                u.no_hp,
                u.tipe_penduduk,
                u.alamat_domisili,
                k.nama as nama_kecamatan,
                l.nama as nama_kelurahan,
                rw.nomor_rw,
                rt.nomor_rt
            FROM pengajuan_surat p
            LEFT JOIN users u ON p.user_id = u.id
            LEFT JOIN wilayah_kecamatan k ON u.kecamatan_id = k.id
            LEFT JOIN wilayah_kelurahan l ON u.kelurahan_id = l.id
            LEFT JOIN wilayah_rw rw ON u.rw_id = rw.id
            LEFT JOIN wilayah_rt rt ON u.rt_id = rt.id
            $whereSql
            ORDER BY p.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll();

    // Map photo and signature URLs
    foreach ($results as &$item) {
        if (!empty($item['dokumen_lampiran'])) {
            $item['dokumen_lampiran_url'] = getBaseUrl() . '/' . $item['dokumen_lampiran'];
        }
        if (!empty($item['tanda_tangan_rt'])) {
            $item['tanda_tangan_rt_url'] = getBaseUrl() . '/' . $item['tanda_tangan_rt'];
        }
        if (!empty($item['tanda_tangan_rw'])) {
            $item['tanda_tangan_rw_url'] = getBaseUrl() . '/' . $item['tanda_tangan_rw'];
        }
    }

    responseJson(true, "Data pengajuan berhasil dimuat", $results);

} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
