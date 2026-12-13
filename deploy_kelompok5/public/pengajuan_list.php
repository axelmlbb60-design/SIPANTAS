<?php
require_once 'config.php';
require_once 'relocation_helper.php';

$userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$role = isset($_GET['role']) ? trim($_GET['role']) : '';
$status = isset($_GET['status']) ? trim($_GET['status']) : '';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

try {
    ensurePindahColumns($pdo);

    $whereClauses = [];
    $params = [];

    $officerRtId = isset($_GET['rt_id']) ? (int)$_GET['rt_id'] : 0;
    $officerRwId = isset($_GET['rw_id']) ? (int)$_GET['rw_id'] : 0;
    $officerKelId = 0;

    // Ambil data penugasan wilayah jika userId diberikan
    if ($userId > 0) {
        $uStmt = $pdo->prepare("SELECT role, rt_id, rw_id, kelurahan_id FROM users WHERE id = ?");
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
            if (!empty($currUser['kelurahan_id'])) {
                $officerKelId = (int)$currUser['kelurahan_id'];
            }
        }
    }

    // Filter by user for warga role
    if ($userId > 0 && ($role === 'warga' || empty($role))) {
        $whereClauses[] = "p.user_id = ?";
        $params[] = $userId;
    }

    list($offRtNorm, $offRwNorm) = resolveWilayahNomorByIds($pdo, $officerRtId, $officerRwId);

    // Role-based territorial filtering for officers (strictly origin wilayah for Pindah Domisili)
    if ($role === 'rt') {
        if ($officerRtId > 0) {
            if ($officerKelId > 0) {
                $whereClauses[] = "(COALESCE(p.asal_rt_id, u.rt_id) = ? OR (COALESCE(p.asal_kelurahan_id, u.kelurahan_id) = ? AND (rt.nomor_rt = ? OR CAST(rt.nomor_rt AS UNSIGNED) = CAST(? AS UNSIGNED)) AND (rw.nomor_rw = ? OR CAST(rw.nomor_rw AS UNSIGNED) = CAST(? AS UNSIGNED) OR COALESCE(p.asal_rw_id, u.rw_id) = ?)))";
                array_push($params, $officerRtId, $officerKelId, $offRtNorm, $offRtNorm, $offRwNorm, $offRwNorm, $officerRwId);
            } else {
                $whereClauses[] = "(COALESCE(p.asal_rt_id, u.rt_id) = ? OR ((rt.nomor_rt = ? OR CAST(rt.nomor_rt AS UNSIGNED) = CAST(? AS UNSIGNED)) AND (rw.nomor_rw = ? OR CAST(rw.nomor_rw AS UNSIGNED) = CAST(? AS UNSIGNED) OR COALESCE(p.asal_rw_id, u.rw_id) = ?)))";
                array_push($params, $officerRtId, $offRtNorm, $offRtNorm, $offRwNorm, $offRwNorm, $officerRwId);
            }
        } else {
            $whereClauses[] = "1 = 0";
        }
        if (!empty($status)) {
            $whereClauses[] = "p.status = ?";
            $params[] = $status;
        } else {
            $whereClauses[] = "p.status IN ('menunggu_rt', 'menunggu_rw', 'menunggu_kelurahan', 'menunggu_kecamatan', 'siap_diambil', 'selesai', 'ditolak_rt')";
        }
    } elseif ($role === 'rw') {
        if ($officerRwId > 0) {
            if ($officerKelId > 0) {
                $whereClauses[] = "(COALESCE(p.asal_rw_id, u.rw_id) = ? OR (COALESCE(p.asal_kelurahan_id, u.kelurahan_id) = ? AND (rw.nomor_rw = ? OR CAST(rw.nomor_rw AS UNSIGNED) = CAST(? AS UNSIGNED))))";
                array_push($params, $officerRwId, $officerKelId, $offRwNorm, $offRwNorm);
            } else {
                $whereClauses[] = "(COALESCE(p.asal_rw_id, u.rw_id) = ? OR rw.nomor_rw = ? OR CAST(rw.nomor_rw AS UNSIGNED) = CAST(? AS UNSIGNED))";
                array_push($params, $officerRwId, $offRwNorm, $offRwNorm);
            }
        } else {
            $whereClauses[] = "1 = 0";
        }
        if (!empty($status)) {
            $whereClauses[] = "p.status = ?";
            $params[] = $status;
        } else {
            $whereClauses[] = "p.status IN ('menunggu_rw', 'menunggu_kelurahan', 'menunggu_kecamatan', 'siap_diambil', 'selesai', 'ditolak_rw')";
        }
    } elseif ($role === 'rtrw') {
        if ($officerRtId > 0) {
            $whereClauses[] = "COALESCE(p.asal_rt_id, u.rt_id) = ?";
            $params[] = $officerRtId;
        } else {
            $whereClauses[] = "1 = 0";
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
                COALESCE(NULLIF(p.asal_alamat, ''), u.alamat_domisili) as alamat_domisili,
                COALESCE(NULLIF(p.asal_kecamatan, ''), k.nama) as nama_kecamatan,
                COALESCE(NULLIF(p.asal_kelurahan, ''), l.nama) as nama_kelurahan,
                COALESCE(NULLIF(p.asal_rw, ''), rw.nomor_rw) as nomor_rw,
                COALESCE(NULLIF(p.asal_rt, ''), rt.nomor_rt) as nomor_rt
            FROM pengajuan_surat p
            LEFT JOIN users u ON p.user_id = u.id
            LEFT JOIN wilayah_kecamatan k ON COALESCE(p.asal_kecamatan_id, u.kecamatan_id) = k.id
            LEFT JOIN wilayah_kelurahan l ON COALESCE(p.asal_kelurahan_id, u.kelurahan_id) = l.id
            LEFT JOIN wilayah_rw rw ON COALESCE(p.asal_rw_id, u.rw_id) = rw.id
            LEFT JOIN wilayah_rt rt ON COALESCE(p.asal_rt_id, u.rt_id) = rt.id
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
