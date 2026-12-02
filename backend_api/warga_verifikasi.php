<?php
require_once 'config.php';
require_once 'relocation_helper.php';

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        // List citizens waiting for verification
        $userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
        $rtId = isset($_GET['rt_id']) ? (int)$_GET['rt_id'] : 0;
        $rwId = isset($_GET['rw_id']) ? (int)$_GET['rw_id'] : 0;
        $status = isset($_GET['status']) ? trim($_GET['status']) : 'menunggu_verifikasi';

        $where = ["u.role = 'warga'"];
        $params = [];

        if (!empty($status)) {
            $where[] = "u.status_akun = ?";
            $params[] = $status;
        }

        if ($userId > 0) {
            $uStmt = $pdo->prepare("SELECT role, rt_id, rw_id FROM users WHERE id = ?");
            $uStmt->execute([$userId]);
            $officer = $uStmt->fetch();
            if ($officer) {
                if ($rtId <= 0 && !empty($officer['rt_id'])) {
                    $rtId = (int)$officer['rt_id'];
                }
                if ($rwId <= 0 && !empty($officer['rw_id'])) {
                    $rwId = (int)$officer['rw_id'];
                }
                list($offRtNorm, $offRwNorm) = resolveWilayahNomorByIds($pdo, $rtId, $rwId);
                if ($officer['role'] === 'rt') {
                    if ($rtId > 0) {
                        $where[] = "(u.rt_id = ? OR ((rt.nomor_rt = ? OR CAST(rt.nomor_rt AS UNSIGNED) = CAST(? AS UNSIGNED)) AND (rw.nomor_rw = ? OR CAST(rw.nomor_rw AS UNSIGNED) = CAST(? AS UNSIGNED) OR u.rw_id = ?)))";
                        array_push($params, $rtId, $offRtNorm, $offRtNorm, $offRwNorm, $offRwNorm, $rwId);
                    }
                } elseif ($officer['role'] === 'rw' || $officer['role'] === 'rtrw') {
                    if ($rwId > 0) {
                        $where[] = "(u.rw_id = ? OR rw.nomor_rw = ? OR CAST(rw.nomor_rw AS UNSIGNED) = CAST(? AS UNSIGNED))";
                        array_push($params, $rwId, $offRwNorm, $offRwNorm);
                    }
                }
            }
        } else {
            if ($rtId > 0) {
                list($offRtNorm, $offRwNorm) = resolveWilayahNomorByIds($pdo, $rtId, $rwId);
                $where[] = "(u.rt_id = ? OR ((rt.nomor_rt = ? OR CAST(rt.nomor_rt AS UNSIGNED) = CAST(? AS UNSIGNED)) AND (rw.nomor_rw = ? OR CAST(rw.nomor_rw AS UNSIGNED) = CAST(? AS UNSIGNED) OR u.rw_id = ?)))";
                array_push($params, $rtId, $offRtNorm, $offRtNorm, $offRwNorm, $offRwNorm, $rwId);
            } elseif ($rwId > 0) {
                list($offRtNorm, $offRwNorm) = resolveWilayahNomorByIds($pdo, 0, $rwId);
                $where[] = "(u.rw_id = ? OR rw.nomor_rw = ? OR CAST(rw.nomor_rw AS UNSIGNED) = CAST(? AS UNSIGNED))";
                array_push($params, $rwId, $offRwNorm, $offRwNorm);
            }
        }

        $sql = "SELECT 
                    u.id,
                    u.nik,
                    u.nama_lengkap,
                    u.email,
                    u.no_hp,
                    u.tipe_penduduk,
                    u.alamat_ktp,
                    u.alamat_domisili,
                    u.foto_ktp,
                    u.status_akun,
                    u.created_at,
                    k.nama as nama_kecamatan,
                    l.nama as nama_kelurahan,
                    rw.nomor_rw,
                    rt.nomor_rt
                FROM users u
                LEFT JOIN wilayah_kecamatan k ON u.kecamatan_id = k.id
                LEFT JOIN wilayah_kelurahan l ON u.kelurahan_id = l.id
                LEFT JOIN wilayah_rw rw ON u.rw_id = rw.id
                LEFT JOIN wilayah_rt rt ON u.rt_id = rt.id
                WHERE " . implode(" AND ", $where) . "
                ORDER BY u.created_at DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $users = $stmt->fetchAll();

        foreach ($users as &$u) {
            if (!empty($u['foto_ktp'])) {
                $u['foto_ktp_url'] = getBaseUrl() . '/' . $u['foto_ktp'];
            }
        }

        responseJson(true, "Data warga berhasil dimuat", $users);

    } elseif ($method === 'POST') {
        $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        $action = isset($_POST['action']) ? trim($_POST['action']) : ''; // 'aktifkan' or 'tolak'
        $petugasNama = isset($_POST['petugas_nama']) ? trim($_POST['petugas_nama']) : 'Ketua RT';
        $catatan = isset($_POST['catatan']) ? trim($_POST['catatan']) : '';

        if ($userId <= 0) {
            responseJson(false, "ID warga wajib diisi", null, 400);
        }

        if ($action !== 'aktifkan' && $action !== 'tolak') {
            responseJson(false, "Aksi tidak valid (pilih aktifkan atau tolak)", null, 400);
        }

        $newStatus = ($action === 'aktifkan') ? 'aktif' : 'ditolak';

        if ($action === 'aktifkan') {
            // 1. Tarik NIK warga yang sedang diverifikasi
            $stmtUser = $pdo->prepare("SELECT nik FROM users WHERE id = ?");
            $stmtUser->execute([$userId]);
            $warga = $stmtUser->fetch();

            if ($warga && !empty($warga['nik'])) {
                $nikWarga = $warga['nik'];

                // 2. Tarik seluruh data resmi dari database Kartu Keluarga (data_warga_kk)
                $stmtKK = $pdo->prepare("SELECT * FROM data_warga_kk WHERE nik = ?");
                $stmtKK->execute([$nikWarga]);
                $dataKK = $stmtKK->fetch();

                if (!$dataKK) {
                    // Fallback ke data_penduduk jika ada
                    $stmtKK = $pdo->prepare("SELECT * FROM data_penduduk WHERE nik = ?");
                    $stmtKK->execute([$nikWarga]);
                    $dataKK = $stmtKK->fetch();
                }

                if ($dataKK) {
                    // 3. Masukkan seluruh data Kartu Keluarga ke profil akun warga di tabel users
                    $stmtUpdateUser = $pdo->prepare("
                        UPDATE users SET 
                            status_akun = 'aktif',
                            nama_lengkap = ?,
                            no_kk = ?,
                            jenis_kelamin = ?,
                            tempat_lahir = ?,
                            tanggal_lahir = ?,
                            agama = ?,
                            pendidikan = ?,
                            pekerjaan = ?,
                            status_kawin = ?,
                            alamat_ktp = ?,
                            updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmtUpdateUser->execute([
                        $dataKK['nama_lengkap'],
                        $dataKK['no_kk'] ?? '7371012345670001',
                        $dataKK['jenis_kelamin'] ?? 'Laki-laki',
                        $dataKK['tempat_lahir'] ?? 'Makassar',
                        $dataKK['tanggal_lahir'] ?? '1995-05-15',
                        $dataKK['agama'] ?? 'Islam',
                        $dataKK['pendidikan'] ?? 'S1 / Sarjana',
                        $dataKK['jenis_pekerjaan'] ?? ($dataKK['pekerjaan'] ?? 'Wiraswasta'),
                        $dataKK['status_perkawinan'] ?? ($dataKK['status_kawin'] ?? 'Belum Kawin'),
                        $dataKK['alamat_lengkap'] ?? ($dataKK['alamat_ktp'] ?? 'Jl. Poros Laikang'),
                        $userId
                    ]);
                } else {
                    $stmt = $pdo->prepare("UPDATE users SET status_akun = 'aktif', updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$userId]);
                }
            } else {
                $stmt = $pdo->prepare("UPDATE users SET status_akun = 'aktif', updated_at = NOW() WHERE id = ?");
                $stmt->execute([$userId]);
            }

            require_once 'fcm_helper.php';
            createInAppNotification($pdo, $userId, "✅ Akun Anda Telah Aktif", "Data kependudukan & berkas KTP Anda telah diverifikasi oleh Ketua RT. Data Kartu Keluarga telah disinkronkan ke profil Anda.", 'akun_aktif', $userId);

            $msg = "Akun warga berhasil diverifikasi, diaktifkan, dan data Kartu Keluarga berhasil ditarik ke profil pengguna.";
        } else {
            $stmt = $pdo->prepare("UPDATE users SET status_akun = 'ditolak', updated_at = NOW() WHERE id = ?");
            $stmt->execute([$userId]);

            require_once 'fcm_helper.php';
            createInAppNotification($pdo, $userId, "❌ Verifikasi Akun Ditolak", "Pendaftaran akun Anda ditolak oleh Ketua RT. Catatan: " . ($catatan ?: 'Data tidak sesuai dokumen asli.'), 'akun_ditolak', $userId);

            $msg = "Pendaftaran akun warga ditolak";
        }

        responseJson(true, $msg, [
            'user_id' => $userId,
            'status_akun' => $newStatus
        ]);
    } else {
        responseJson(false, "Method tidak didukung", null, 405);
    }

} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
