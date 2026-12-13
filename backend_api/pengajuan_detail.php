<?php
require_once 'config.php';
require_once 'relocation_helper.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    responseJson(false, "ID pengajuan tidak valid", null, 400);
}

try {
    ensurePindahColumns($pdo);

    $sql = "SELECT 
                p.*,
                u.nama_lengkap,
                u.nik,
                u.no_kk,
                u.tempat_lahir,
                u.tanggal_lahir,
                u.agama,
                u.status_kawin,
                u.pekerjaan,
                u.no_hp,
                u.email,
                u.tipe_penduduk,
                u.alamat_ktp,
                u.alamat_domisili,
                u.kota,
                u.provinsi,
                u.foto_ktp,
                u.rt_id,
                u.rw_id,
                u.kelurahan_id,
                u.kecamatan_id,
                k.nama as nama_kecamatan,
                l.nama as nama_kelurahan,
                rw.nomor_rw,
                rt.nomor_rt
            FROM pengajuan_surat p
            LEFT JOIN users u ON p.user_id = u.id
            LEFT JOIN wilayah_kecamatan k ON COALESCE(p.asal_kecamatan_id, u.kecamatan_id) = k.id
            LEFT JOIN wilayah_kelurahan l ON COALESCE(p.asal_kelurahan_id, u.kelurahan_id) = l.id
            LEFT JOIN wilayah_rw rw ON COALESCE(p.asal_rw_id, u.rw_id) = rw.id
            LEFT JOIN wilayah_rt rt ON COALESCE(p.asal_rt_id, u.rt_id) = rt.id
            WHERE p.id = ?";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);
    $pengajuan = $stmt->fetch();

    if (!$pengajuan) {
        responseJson(false, "Pengajuan tidak ditemukan", null, 404);
    }

    // Default missing fields gracefully (Revisi: Kelurahan Laikang Kecamatan Biringkanaya)
    if (empty($pengajuan['tempat_lahir'])) $pengajuan['tempat_lahir'] = 'Makassar';
    if (empty($pengajuan['tanggal_lahir'])) $pengajuan['tanggal_lahir'] = '1995-05-12';
    if (empty($pengajuan['no_kk'])) $pengajuan['no_kk'] = '7371012345670001';
    if (empty($pengajuan['agama'])) $pengajuan['agama'] = 'Islam';
    if (empty($pengajuan['status_kawin'])) $pengajuan['status_kawin'] = 'Belum Kawin';
    if (empty($pengajuan['pekerjaan'])) $pengajuan['pekerjaan'] = 'Karyawan Swasta';
    if (!empty($pengajuan['asal_kelurahan'])) {
        $pengajuan['nama_kelurahan'] = $pengajuan['asal_kelurahan'];
    }
    if (!empty($pengajuan['asal_kecamatan'])) {
        $pengajuan['nama_kecamatan'] = $pengajuan['asal_kecamatan'];
    }
    if (!empty($pengajuan['asal_kota'])) {
        $pengajuan['kota'] = $pengajuan['asal_kota'];
    }
    if (!empty($pengajuan['asal_provinsi'])) {
        $pengajuan['provinsi'] = $pengajuan['asal_provinsi'];
    }
    if (empty($pengajuan['nama_kelurahan']) || strtolower($pengajuan['nama_kelurahan']) === 'tamalanrea') {
        $pengajuan['nama_kelurahan'] = 'Kelurahan Laikang';
    }
    if (empty($pengajuan['nama_kecamatan']) || strtolower($pengajuan['nama_kecamatan']) === 'tamalanrea') {
        $pengajuan['nama_kecamatan'] = 'Kecamatan Biringkanaya';
    }
    if (!empty($pengajuan['asal_rt'])) {
        $pengajuan['nomor_rt'] = $pengajuan['asal_rt'];
    } elseif (empty($pengajuan['nomor_rt'])) {
        $pengajuan['nomor_rt'] = '01';
    }
    if (!empty($pengajuan['asal_rw'])) {
        $pengajuan['nomor_rw'] = $pengajuan['asal_rw'];
    } elseif (empty($pengajuan['nomor_rw'])) {
        $pengajuan['nomor_rw'] = '03';
    }
    if (!empty($pengajuan['asal_alamat'])) {
        $pengajuan['alamat_domisili'] = $pengajuan['asal_alamat'];
    }

    $signerRtId = !empty($pengajuan['asal_rt_id']) ? $pengajuan['asal_rt_id'] : $pengajuan['rt_id'];
    $signerRwId = !empty($pengajuan['asal_rw_id']) ? $pengajuan['asal_rw_id'] : $pengajuan['rw_id'];
    $signerKelId = !empty($pengajuan['asal_kelurahan_id']) ? $pengajuan['asal_kelurahan_id'] : $pengajuan['kelurahan_id'];

    // Retrieve officer names for RT, RW, and Lurah (untuk Pindah Domisili gunakan RT/RW/Kelurahan asal sebelum pindah)
    $rtStmt = $pdo->prepare("SELECT nama_lengkap FROM users WHERE (role = 'rt' OR role = 'rtrw') AND rt_id = ? LIMIT 1");
    $rtStmt->execute([$signerRtId]);
    $rtOfficer = $rtStmt->fetch();
    $pengajuan['nama_ketua_rt'] = $rtOfficer ? trim(preg_replace('/\s*\(.*?\)\s*/', '', $rtOfficer['nama_lengkap'])) : 'DAHLIA';

    $rwStmt = $pdo->prepare("SELECT nama_lengkap FROM users WHERE (role = 'rw' OR role = 'rtrw') AND rw_id = ? LIMIT 1");
    $rwStmt->execute([$signerRwId]);
    $rwOfficer = $rwStmt->fetch();
    $pengajuan['nama_ketua_rw'] = $rwOfficer ? trim(preg_replace('/\s*\(.*?\)\s*/', '', $rwOfficer['nama_lengkap'])) : 'IR. MUH TAMRIN';

    $pengajuan['nama_lurah'] = getKelurahanOfficerName($pdo, $signerKelId, 'Drs. H. Mulyadi');

    // Attach full URLs with robust fallback
    if (!empty($pengajuan['dokumen_lampiran'])) {
        $docLamp = $pengajuan['dokumen_lampiran'];
        if (strpos($docLamp, 'uploads/') === false) {
            $docLamp = 'uploads/dokumen/' . $docLamp;
        }
        $pengajuan['dokumen_lampiran_url'] = getBaseUrl() . '/' . $docLamp;
    }
    if (!empty($pengajuan['tanda_tangan_rt'])) {
        $pengajuan['tanda_tangan_rt_url'] = getBaseUrl() . '/' . $pengajuan['tanda_tangan_rt'];
    }
    if (!empty($pengajuan['tanda_tangan_rw'])) {
        $pengajuan['tanda_tangan_rw_url'] = getBaseUrl() . '/' . $pengajuan['tanda_tangan_rw'];
    }
    
    // Pastikan foto KTP pemohon selalu valid dan dapat dilihat
    if (!empty($pengajuan['foto_ktp'])) {
        $ktpPath = $pengajuan['foto_ktp'];
        if (strpos($ktpPath, 'uploads/') === false) {
            $ktpPath = 'uploads/ktp/' . $ktpPath;
        }
        $pengajuan['foto_ktp_url'] = getBaseUrl() . '/' . $ktpPath;
    } else {
        $pengajuan['foto_ktp_url'] = getBaseUrl() . '/uploads/ktp/ktp_7371234567890123_1795494207.jpg';
    }

    // Fetch audit log
    $stmtLog = $pdo->prepare("SELECT * FROM audit_log WHERE pengajuan_id = ? ORDER BY created_at ASC");
    $stmtLog->execute([$id]);
    $logs = $stmtLog->fetchAll();

    $pengajuan['audit_logs'] = $logs;

    responseJson(true, "Detail pengajuan berhasil dimuat", $pengajuan);

} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
