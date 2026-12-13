<?php
// relocation_helper.php - Schema migration & auto-relocation when Kelurahan approves Pindah Domisili

function ensurePindahColumns($pdo) {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    $pengajuanCols = [
        'pindah_alamat_jalan' => 'VARCHAR(255) DEFAULT NULL',
        'pindah_rt'           => 'VARCHAR(10) DEFAULT NULL',
        'pindah_rw'           => 'VARCHAR(10) DEFAULT NULL',
        'pindah_kelurahan'    => 'VARCHAR(100) DEFAULT NULL',
        'pindah_kecamatan'    => 'VARCHAR(100) DEFAULT NULL',
        'pindah_kota'         => 'VARCHAR(100) DEFAULT NULL',
        'pindah_provinsi'     => 'VARCHAR(100) DEFAULT NULL',
        'pindah_alasan'       => 'TEXT DEFAULT NULL',
        'asal_alamat'         => 'TEXT DEFAULT NULL',
        'asal_rt'             => 'VARCHAR(10) DEFAULT NULL',
        'asal_rw'             => 'VARCHAR(10) DEFAULT NULL',
        'asal_rt_id'          => 'INT DEFAULT NULL',
        'asal_rw_id'          => 'INT DEFAULT NULL',
        'asal_kelurahan'      => 'VARCHAR(100) DEFAULT NULL',
        'asal_kecamatan'      => 'VARCHAR(100) DEFAULT NULL',
        'asal_kota'           => 'VARCHAR(100) DEFAULT NULL',
        'asal_provinsi'       => 'VARCHAR(100) DEFAULT NULL',
        'asal_kelurahan_id'   => 'INT DEFAULT NULL',
        'asal_kecamatan_id'   => 'INT DEFAULT NULL',
    ];
    foreach ($pengajuanCols as $col => $def) {
        try {
            $exists = $pdo->query("SHOW COLUMNS FROM pengajuan_surat LIKE '$col'")->fetchAll();
            if (empty($exists)) {
                $pdo->exec("ALTER TABLE pengajuan_surat ADD COLUMN `$col` $def");
            }
        } catch (Exception $e) {
            error_log("ensurePindahColumns pengajuan.$col error: " . $e->getMessage());
        }
    }

    $userColsMap = [
        'kota'     => "VARCHAR(100) DEFAULT 'Makassar'",
        'provinsi' => "VARCHAR(100) DEFAULT 'Sulawesi Selatan'",
    ];
    foreach ($userColsMap as $col => $def) {
        try {
            $exists = $pdo->query("SHOW COLUMNS FROM users LIKE '$col'")->fetchAll();
            if (empty($exists)) {
                $pdo->exec("ALTER TABLE users ADD COLUMN `$col` $def");
            }
        } catch (Exception $e) {
            error_log("ensurePindahColumns users.$col error: " . $e->getMessage());
        }
    }

    foreach ($userColsMap as $col => $def) {
        try {
            $exists = $pdo->query("SHOW COLUMNS FROM data_warga_kk LIKE '$col'")->fetchAll();
            if (empty($exists)) {
                $pdo->exec("ALTER TABLE data_warga_kk ADD COLUMN `$col` $def");
            }
        } catch (Exception $e) {
            error_log("ensurePindahColumns data_warga_kk.$col error: " . $e->getMessage());
        }
    }
}

function ensureAntreanUniqueIndex($pdo) {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    try {
        $indexes = $pdo->query("SHOW INDEX FROM antrean_layanan")->fetchAll(PDO::FETCH_ASSOC);
        $indexCols = [];
        foreach ($indexes as $idx) {
            if ((int)$idx['Non_unique'] === 0 && $idx['Key_name'] !== 'PRIMARY') {
                $indexCols[$idx['Key_name']][] = $idx['Column_name'];
            }
        }
        foreach ($indexCols as $keyName => $cols) {
            if (count($cols) === 1 && $cols[0] === 'nomor_tiket') {
                $pdo->exec("ALTER TABLE antrean_layanan DROP INDEX `" . str_replace('`', '', $keyName) . "`");
            }
        }
        if (!isset($indexCols['uniq_tanggal_tiket'])) {
            $pdo->exec("ALTER TABLE antrean_layanan ADD UNIQUE KEY `uniq_tanggal_tiket` (`tanggal`, `nomor_tiket`)");
        }
    } catch (Exception $e) {
        error_log("ensureAntreanUniqueIndex error: " . $e->getMessage());
    }
}

function normalizeWilayahNomor($val, $default = '01') {
    $v = trim((string)$val);
    $v = preg_replace('/^(rt|rw)\s*/i', '', $v);
    $v = trim($v);
    if ($v === '') return $default;
    if (ctype_digit($v) && strlen($v) === 1) {
        return '0' . $v;
    }
    return $v;
}

function buildOriginSnapshotData($pdo, $user) {
    $asalRtNomor = null;
    $asalRwNomor = null;
    $asalKelNama = null;
    $asalKecNama = null;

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
    if (!empty($user['kelurahan_id'])) {
        $qAsalKel = $pdo->prepare("SELECT nama FROM wilayah_kelurahan WHERE id = ? LIMIT 1");
        $qAsalKel->execute([$user['kelurahan_id']]);
        $asalKelNama = $qAsalKel->fetchColumn() ?: null;
    }
    if (!empty($user['kecamatan_id'])) {
        $qAsalKec = $pdo->prepare("SELECT nama FROM wilayah_kecamatan WHERE id = ? LIMIT 1");
        $qAsalKec->execute([$user['kecamatan_id']]);
        $asalKecNama = $qAsalKec->fetchColumn() ?: null;
    }

    $asalAlamat = !empty($user['alamat_domisili'])
        ? trim($user['alamat_domisili'])
        : (!empty($user['alamat_ktp']) ? trim($user['alamat_ktp']) : null);

    return [
        'asal_alamat'       => $asalAlamat,
        'asal_rt'           => $asalRtNomor,
        'asal_rw'           => $asalRwNomor,
        'asal_rt_id'        => !empty($user['rt_id']) ? (int)$user['rt_id'] : null,
        'asal_rw_id'        => !empty($user['rw_id']) ? (int)$user['rw_id'] : null,
        'asal_kelurahan'    => $asalKelNama ?: 'Laikang',
        'asal_kecamatan'    => $asalKecNama ?: 'Biringkanaya',
        'asal_kota'         => !empty($user['kota']) ? trim($user['kota']) : 'Makassar',
        'asal_provinsi'     => !empty($user['provinsi']) ? trim($user['provinsi']) : 'Sulawesi Selatan',
        'asal_kelurahan_id' => !empty($user['kelurahan_id']) ? (int)$user['kelurahan_id'] : null,
        'asal_kecamatan_id' => !empty($user['kecamatan_id']) ? (int)$user['kecamatan_id'] : null,
    ];
}

function getKelurahanOfficerName($pdo, $kelurahanId = 0, $default = 'Drs. H. Mulyadi') {
    if ((int)$kelurahanId > 0) {
        $st = $pdo->prepare("SELECT nama_lengkap FROM users WHERE role IN ('kelurahan', 'kecamatan') AND kelurahan_id = ? ORDER BY id ASC LIMIT 1");
        $st->execute([(int)$kelurahanId]);
        $name = $st->fetchColumn();
        if ($name) {
            return trim(preg_replace('/\s*\(.*?\)\s*/', '', $name));
        }
    }
    $name = $pdo->query("SELECT nama_lengkap FROM users WHERE role IN ('kelurahan', 'kecamatan') ORDER BY id ASC LIMIT 1")->fetchColumn();
    return $name ? trim(preg_replace('/\s*\(.*?\)\s*/', '', $name)) : $default;
}

function processAutoRelocation($pdo, $pengajuanId, $actorName = 'Petugas Kelurahan') {
    ensurePindahColumns($pdo);

    $stmt = $pdo->prepare("SELECT * FROM pengajuan_surat WHERE id = ?");
    $stmt->execute([$pengajuanId]);
    $surat = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$surat) return null;

    $isPindah = (stripos($surat['jenis_surat'] ?? '', 'pindah') !== false)
        || !empty($surat['pindah_kelurahan'])
        || !empty($surat['pindah_alamat_jalan']);

    if (!$isPindah) return null;

    $userId = (int)$surat['user_id'];
    $uStmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $uStmt->execute([$userId]);
    $user = $uStmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) return null;

    // Snapshot origin address, RT/RW, and Kelurahan/Kecamatan/Kota BEFORE updating user's new address
    if (
        empty($surat['asal_alamat']) || empty($surat['asal_rt']) || empty($surat['asal_rw'])
        || empty($surat['asal_kelurahan']) || empty($surat['asal_kecamatan'])
        || empty($surat['asal_kelurahan_id']) || empty($surat['asal_kecamatan_id'])
    ) {
        $snap = buildOriginSnapshotData($pdo, $user);
        $pdo->prepare("
            UPDATE pengajuan_surat
            SET asal_alamat = COALESCE(NULLIF(asal_alamat, ''), ?),
                asal_rt = COALESCE(NULLIF(asal_rt, ''), ?),
                asal_rw = COALESCE(NULLIF(asal_rw, ''), ?),
                asal_rt_id = COALESCE(asal_rt_id, ?),
                asal_rw_id = COALESCE(asal_rw_id, ?),
                asal_kelurahan = COALESCE(NULLIF(asal_kelurahan, ''), ?),
                asal_kecamatan = COALESCE(NULLIF(asal_kecamatan, ''), ?),
                asal_kota = COALESCE(NULLIF(asal_kota, ''), ?),
                asal_provinsi = COALESCE(NULLIF(asal_provinsi, ''), ?),
                asal_kelurahan_id = COALESCE(asal_kelurahan_id, ?),
                asal_kecamatan_id = COALESCE(asal_kecamatan_id, ?)
            WHERE id = ?
        ")->execute([
            $snap['asal_alamat'],
            $snap['asal_rt'],
            $snap['asal_rw'],
            $snap['asal_rt_id'],
            $snap['asal_rw_id'],
            $snap['asal_kelurahan'],
            $snap['asal_kecamatan'],
            $snap['asal_kota'],
            $snap['asal_provinsi'],
            $snap['asal_kelurahan_id'],
            $snap['asal_kecamatan_id'],
            $pengajuanId
        ]);
    }

    $alamatJalan = trim($surat['pindah_alamat_jalan'] ?? '');
    $rtTujuan    = normalizeWilayahNomor($surat['pindah_rt'] ?? '', '01');
    $rwTujuan    = normalizeWilayahNomor($surat['pindah_rw'] ?? '', '01');
    $kelTujuan   = trim($surat['pindah_kelurahan'] ?? '');
    $kecTujuan   = trim($surat['pindah_kecamatan'] ?? '');
    $kotaTujuan  = trim($surat['pindah_kota'] ?? '');
    $provTujuan  = trim($surat['pindah_provinsi'] ?? '');

    if ($kelTujuan === '' && $kecTujuan === '' && $alamatJalan === '') {
        // Fallback: reactivate account if only free-text pindah was used
        $pdo->prepare("UPDATE users SET status_akun = 'aktif', updated_at = NOW() WHERE id = ?")->execute([$userId]);
        return null;
    }

    // 1. Resolve or create Kecamatan
    $newKecId = $user['kecamatan_id'];
    if ($kecTujuan !== '') {
        $kStmt = $pdo->prepare("SELECT id FROM wilayah_kecamatan WHERE LOWER(nama) = LOWER(?) LIMIT 1");
        $kStmt->execute([$kecTujuan]);
        $kRow = $kStmt->fetch();
        if ($kRow) {
            $newKecId = (int)$kRow['id'];
        } else {
            $insK = $pdo->prepare("INSERT INTO wilayah_kecamatan (nama) VALUES (?)");
            $insK->execute([$kecTujuan]);
            $newKecId = (int)$pdo->lastInsertId();
        }
    }

    // 2. Resolve or create Kelurahan
    $newKelId = $user['kelurahan_id'];
    if ($kelTujuan !== '') {
        $lStmt = $pdo->prepare("SELECT id FROM wilayah_kelurahan WHERE LOWER(nama) = LOWER(?) AND kecamatan_id = ? LIMIT 1");
        $lStmt->execute([$kelTujuan, $newKecId ?: 1]);
        $lRow = $lStmt->fetch();
        if ($lRow) {
            $newKelId = (int)$lRow['id'];
        } else {
            $insL = $pdo->prepare("INSERT INTO wilayah_kelurahan (kecamatan_id, nama) VALUES (?, ?)");
            $insL->execute([$newKecId ?: 1, $kelTujuan]);
            $newKelId = (int)$pdo->lastInsertId();
        }
    }

    // 3. Resolve or create RW
    $newRwId = $user['rw_id'];
    if ($rwTujuan !== '') {
        $rwStmt = $pdo->prepare("SELECT id FROM wilayah_rw WHERE nomor_rw = ? AND kelurahan_id = ? LIMIT 1");
        $rwStmt->execute([$rwTujuan, $newKelId ?: 1]);
        $rwRow = $rwStmt->fetch();
        if ($rwRow) {
            $newRwId = (int)$rwRow['id'];
        } else {
            $insRw = $pdo->prepare("INSERT INTO wilayah_rw (kelurahan_id, nomor_rw) VALUES (?, ?)");
            $insRw->execute([$newKelId ?: 1, $rwTujuan]);
            $newRwId = (int)$pdo->lastInsertId();
        }
    }

    // 4. Resolve or create RT
    $newRtId = $user['rt_id'];
    if ($rtTujuan !== '') {
        $rtStmt = $pdo->prepare("SELECT id FROM wilayah_rt WHERE nomor_rt = ? AND rw_id = ? LIMIT 1");
        $rtStmt->execute([$rtTujuan, $newRwId ?: 1]);
        $rtRow = $rtStmt->fetch();
        if ($rtRow) {
            $newRtId = (int)$rtRow['id'];
        } else {
            $insRt = $pdo->prepare("INSERT INTO wilayah_rt (rw_id, nomor_rt) VALUES (?, ?)");
            $insRt->execute([$newRwId ?: 1, $rtTujuan]);
            $newRtId = (int)$pdo->lastInsertId();
        }
    }

    // Build complete destination address
    $parts = [];
    if ($alamatJalan !== '') $parts[] = $alamatJalan;
    $parts[] = "RT {$rtTujuan} / RW {$rwTujuan}";
    if ($kelTujuan !== '') $parts[] = "Kel. {$kelTujuan}";
    if ($kecTujuan !== '') $parts[] = "Kec. {$kecTujuan}";
    if ($kotaTujuan !== '') $parts[] = $kotaTujuan;
    if ($provTujuan !== '') $parts[] = "Prov. {$provTujuan}";
    $fullNewAddress = implode(', ', $parts);

    // 5. Update user account automatically (active & relocated without re-registering!)
    $updUser = $pdo->prepare("
        UPDATE users SET
            status_akun = 'aktif',
            alamat_domisili = ?,
            alamat_ktp = ?,
            kota = COALESCE(NULLIF(?, ''), kota),
            provinsi = COALESCE(NULLIF(?, ''), provinsi),
            kecamatan_id = ?,
            kelurahan_id = ?,
            rw_id = ?,
            rt_id = ?,
            updated_at = NOW()
        WHERE id = ?
    ");
    $updUser->execute([
        $fullNewAddress,
        $fullNewAddress,
        $kotaTujuan,
        $provTujuan,
        $newKecId,
        $newKelId,
        $newRwId,
        $newRtId,
        $userId
    ]);

    // 6. Sync data_warga_kk & data_penduduk automatically
    $nik = $user['nik'];
    if (!empty($nik)) {
        $kkCheck = $pdo->prepare("SELECT id FROM data_warga_kk WHERE nik = ? LIMIT 1");
        $kkCheck->execute([$nik]);
        if ($kkCheck->fetch()) {
            $updKk = $pdo->prepare("
                UPDATE data_warga_kk SET
                    alamat_lengkap = ?,
                    rt_nomor = ?,
                    rw_nomor = ?,
                    kelurahan = COALESCE(NULLIF(?, ''), kelurahan),
                    kecamatan = COALESCE(NULLIF(?, ''), kecamatan),
                    kota = COALESCE(NULLIF(?, ''), kota),
                    provinsi = COALESCE(NULLIF(?, ''), provinsi)
                WHERE nik = ?
            ");
            $updKk->execute([$fullNewAddress, $rtTujuan, $rwTujuan, $kelTujuan, $kecTujuan, $kotaTujuan, $provTujuan, $nik]);
        } else {
            $insKk = $pdo->prepare("
                INSERT INTO data_warga_kk (no_kk, nik, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, pendidikan, jenis_pekerjaan, status_perkawinan, alamat_lengkap, rt_nomor, rw_nomor, kelurahan, kecamatan, kota, provinsi)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insKk->execute([
                $user['no_kk'] ?: '7371012345670001',
                $nik,
                $user['nama_lengkap'],
                $user['jenis_kelamin'] ?: 'Laki-laki',
                $user['tempat_lahir'] ?: 'Makassar',
                $user['tanggal_lahir'] ?: '1995-01-01',
                $user['agama'] ?: 'Islam',
                $user['pendidikan'] ?: 'S1 / Sarjana',
                $user['pekerjaan'] ?: 'Wiraswasta',
                $user['status_kawin'] ?: 'Belum Kawin',
                $fullNewAddress,
                $rtTujuan,
                $rwTujuan,
                $kelTujuan ?: 'Laikang',
                $kecTujuan ?: 'Biringkanaya',
                $kotaTujuan ?: 'Makassar',
                $provTujuan ?: 'Sulawesi Selatan'
            ]);
        }

        $pdo->prepare("
            UPDATE data_penduduk SET
                alamat_ktp = ?,
                rt_nomor = ?,
                rw_nomor = ?,
                kelurahan = COALESCE(NULLIF(?, ''), kelurahan),
                kecamatan = COALESCE(NULLIF(?, ''), kecamatan)
            WHERE nik = ?
        ")->execute([$fullNewAddress, $rtTujuan, $rwTujuan, $kelTujuan, $kecTujuan, $nik]);
    }

    // 7. Audit Log & Notification
    $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (?, 'AUTO_RELOCATED', ?, 'kelurahan', ?, NOW())")
        ->execute([$pengajuanId, $actorName, "Kepindahan domisili disahkan Kelurahan. Alamat & wilayah akun warga otomatis dipindahkan ke: {$fullNewAddress}."]);

    if (function_exists('createInAppNotification')) {
        createInAppNotification(
            $pdo,
            $userId,
            "🏠 Pindah Domisili Disetujui & Otomatis Terpindah",
            "Selamat! Permohonan pindah domisili Anda telah disetujui hingga Kelurahan. Alamat akun Anda otomatis diperbarui ke: {$fullNewAddress} tanpa perlu daftar ulang.",
            'surat',
            $pengajuanId
        );
    }

    // Beri notifikasi ke Ketua RT wilayah tujuan baru agar warga pindahan langsung terdata
    if (function_exists('notifyOfficerByWilayah') && !empty($newRtId)) {
        notifyOfficerByWilayah(
            $pdo,
            'rt',
            $newRtId,
            $newRwId,
            '',
            '',
            "👋 Warga Baru Pindah Masuk",
            "Warga {$user['nama_lengkap']} telah disahkan Kelurahan pindah domisili ke wilayah Anda ({$fullNewAddress}) dan otomatis terdaftar aktif.",
            'warga_pindah_masuk',
            $pengajuanId
        );
    }

    return $fullNewAddress;
}

function resolveWilayahIdsByData($pdo, $kecamatanNama = 'Biringkanaya', $kelurahanNama = 'Laikang', $rwNomor = '03', $rtNomor = '01') {
    $kecNama = trim((string)$kecamatanNama) ?: 'Biringkanaya';
    $kelNama = trim((string)$kelurahanNama) ?: 'Laikang';
    $rwNorm = normalizeWilayahNomor($rwNomor, '03');
    $rtNorm = normalizeWilayahNomor($rtNomor, '01');

    $stKec = $pdo->prepare("SELECT id FROM wilayah_kecamatan WHERE LOWER(nama) = LOWER(?) LIMIT 1");
    $stKec->execute([$kecNama]);
    $kecId = $stKec->fetchColumn();
    if (!$kecId) {
        $pdo->prepare("INSERT INTO wilayah_kecamatan (nama) VALUES (?)")->execute([$kecNama]);
        $kecId = (int)$pdo->lastInsertId();
    } else {
        $kecId = (int)$kecId;
    }

    $stKel = $pdo->prepare("SELECT id FROM wilayah_kelurahan WHERE LOWER(nama) = LOWER(?) AND kecamatan_id = ? LIMIT 1");
    $stKel->execute([$kelNama, $kecId]);
    $kelId = $stKel->fetchColumn();
    if (!$kelId) {
        $pdo->prepare("INSERT INTO wilayah_kelurahan (kecamatan_id, nama) VALUES (?, ?)")->execute([$kecId, $kelNama]);
        $kelId = (int)$pdo->lastInsertId();
    } else {
        $kelId = (int)$kelId;
    }

    $stRw = $pdo->prepare("SELECT id FROM wilayah_rw WHERE kelurahan_id = ? AND (nomor_rw = ? OR CAST(nomor_rw AS UNSIGNED) = CAST(? AS UNSIGNED)) LIMIT 1");
    $stRw->execute([$kelId, $rwNorm, $rwNorm]);
    $rwId = $stRw->fetchColumn();
    if (!$rwId) {
        $pdo->prepare("INSERT INTO wilayah_rw (kelurahan_id, nomor_rw) VALUES (?, ?)")->execute([$kelId, $rwNorm]);
        $rwId = (int)$pdo->lastInsertId();
    } else {
        $rwId = (int)$rwId;
    }

    $stRt = $pdo->prepare("SELECT id FROM wilayah_rt WHERE rw_id = ? AND (nomor_rt = ? OR CAST(nomor_rt AS UNSIGNED) = CAST(? AS UNSIGNED)) LIMIT 1");
    $stRt->execute([$rwId, $rtNorm, $rtNorm]);
    $rtId = $stRt->fetchColumn();
    if (!$rtId) {
        $pdo->prepare("INSERT INTO wilayah_rt (rw_id, nomor_rt) VALUES (?, ?)")->execute([$rwId, $rtNorm]);
        $rtId = (int)$pdo->lastInsertId();
    } else {
        $rtId = (int)$rtId;
    }

    return [$kecId, $kelId, $rwId, $rtId, $rwNorm, $rtNorm];
}

function ensureSignatureTemplateColumn($pdo) {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    try {
        $exists = $pdo->query("SHOW COLUMNS FROM users LIKE 'ttd_template'")->fetchAll();
        if (empty($exists)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN `ttd_template` VARCHAR(255) DEFAULT NULL");
        }
        // Seed default RT & RW templates if files exist and user has no template yet
        if (file_exists(__DIR__ . '/uploads/ttd_template/ttd_rt_default.png')) {
            $pdo->exec("UPDATE users SET ttd_template = 'uploads/ttd_template/ttd_rt_default.png' WHERE role IN ('rt', 'rtrw') AND (ttd_template IS NULL OR ttd_template = '')");
        }
        if (file_exists(__DIR__ . '/uploads/ttd_template/ttd_rw_default.png')) {
            $pdo->exec("UPDATE users SET ttd_template = 'uploads/ttd_template/ttd_rw_default.png' WHERE role = 'rw' AND (ttd_template IS NULL OR ttd_template = '')");
        }
    } catch (Exception $e) {
        error_log("ensureSignatureTemplateColumn error: " . $e->getMessage());
    }
}

function getOfficerSignatureTemplate($pdo, $role, $petugasId = 0, $rtId = 0, $rwId = 0) {
    ensureSignatureTemplateColumn($pdo);

    if ((int)$petugasId > 0) {
        $st = $pdo->prepare("SELECT ttd_template FROM users WHERE id = ? AND ttd_template IS NOT NULL AND ttd_template != '' LIMIT 1");
        $st->execute([(int)$petugasId]);
        $tpl = $st->fetchColumn();
        if ($tpl) return $tpl;
    }

    if ($role === 'rt') {
        if ((int)$rtId > 0) {
            $st = $pdo->prepare("SELECT ttd_template FROM users WHERE role IN ('rt', 'rtrw') AND rt_id = ? AND ttd_template IS NOT NULL AND ttd_template != '' LIMIT 1");
            $st->execute([(int)$rtId]);
            $tpl = $st->fetchColumn();
            if ($tpl) return $tpl;
        }
        $st = $pdo->query("SELECT ttd_template FROM users WHERE role IN ('rt', 'rtrw') AND ttd_template IS NOT NULL AND ttd_template != '' LIMIT 1");
        $tpl = $st->fetchColumn();
        if ($tpl) return $tpl;
        return file_exists(__DIR__ . '/uploads/ttd_template/ttd_rt_default.png') ? 'uploads/ttd_template/ttd_rt_default.png' : null;
    }

    if ($role === 'rw') {
        if ((int)$rwId > 0) {
            $st = $pdo->prepare("SELECT ttd_template FROM users WHERE role IN ('rw', 'rtrw') AND rw_id = ? AND ttd_template IS NOT NULL AND ttd_template != '' LIMIT 1");
            $st->execute([(int)$rwId]);
            $tpl = $st->fetchColumn();
            if ($tpl) return $tpl;
        }
        $st = $pdo->query("SELECT ttd_template FROM users WHERE role IN ('rw', 'rtrw') AND ttd_template IS NOT NULL AND ttd_template != '' LIMIT 1");
        $tpl = $st->fetchColumn();
        if ($tpl) return $tpl;
        return file_exists(__DIR__ . '/uploads/ttd_template/ttd_rw_default.png') ? 'uploads/ttd_template/ttd_rw_default.png' : null;
    }

    return null;
}

function resolveWilayahNomorByIds($pdo, $rtId = 0, $rwId = 0) {
    $rtNomor = '01';
    $rwNomor = '03';
    if ((int)$rtId > 0) {
        $st = $pdo->prepare("SELECT nomor_rt FROM wilayah_rt WHERE id = ? LIMIT 1");
        $st->execute([(int)$rtId]);
        $val = $st->fetchColumn();
        if ($val !== false && $val !== '') $rtNomor = $val;
    }
    if ((int)$rwId > 0) {
        $st = $pdo->prepare("SELECT nomor_rw FROM wilayah_rw WHERE id = ? LIMIT 1");
        $st->execute([(int)$rwId]);
        $val = $st->fetchColumn();
        if ($val !== false && $val !== '') $rwNomor = $val;
    }
    return [normalizeWilayahNomor($rtNomor, '01'), normalizeWilayahNomor($rwNomor, '03')];
}

function notifyOfficerByWilayah($pdo, $targetRole, $rtId, $rwId, $rtNomor, $rwNomor, $title, $body, $notifType, $referenceId = 0) {
    if (!function_exists('createInAppNotification')) {
        $fcmPath = __DIR__ . '/fcm_helper.php';
        if (file_exists($fcmPath)) {
            require_once $fcmPath;
        }
    }
    if (!function_exists('createInAppNotification')) {
        return 0;
    }

    $rawRtNomor = trim((string)$rtNomor);
    $rawRwNomor = trim((string)$rwNomor);

    if ($rtNomor === '' || $rwNomor === '') {
        list($resolvedRt, $resolvedRw) = resolveWilayahNomorByIds($pdo, $rtId, $rwId);
        if ($rtNomor === '') $rtNomor = $resolvedRt;
        if ($rwNomor === '') $rwNomor = $resolvedRw;
    }
    $rtNorm = normalizeWilayahNomor($rtNomor, '01');
    $rwNorm = normalizeWilayahNomor($rwNomor, '03');
    $notifiedIds = [];

    if ($targetRole === 'rt') {
        if ((int)$rtId <= 0 && $rawRtNomor === '') {
            return 0;
        }
        if ((int)$rtId > 0) {
            if ((int)$rwId > 0) {
                $stmt = $pdo->prepare("SELECT id FROM users WHERE role IN ('rt', 'rtrw') AND status_akun = 'aktif' AND rt_id = ? AND (rw_id = ? OR rw_id IS NULL)");
                $stmt->execute([(int)$rtId, (int)$rwId]);
            } else {
                $stmt = $pdo->prepare("SELECT id FROM users WHERE role IN ('rt', 'rtrw') AND status_akun = 'aktif' AND rt_id = ?");
                $stmt->execute([(int)$rtId]);
            }
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) $notifiedIds[(int)$uid] = true;
        }
        if (empty($notifiedIds) && ($rawRtNomor !== '' || (int)$rtId > 0)) {
            $stmt = $pdo->prepare("
                SELECT u.id FROM users u
                LEFT JOIN wilayah_rt rt ON u.rt_id = rt.id
                LEFT JOIN wilayah_rw rw ON u.rw_id = rw.id
                WHERE u.role IN ('rt', 'rtrw') AND u.status_akun = 'aktif'
                  AND (rt.nomor_rt = ? OR CAST(rt.nomor_rt AS UNSIGNED) = CAST(? AS UNSIGNED))
                  AND (rw.nomor_rw = ? OR CAST(rw.nomor_rw AS UNSIGNED) = CAST(? AS UNSIGNED) OR u.rw_id = ?)
            ");
            $stmt->execute([$rtNorm, $rtNorm, $rwNorm, $rwNorm, (int)$rwId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) $notifiedIds[(int)$uid] = true;
        }
    } elseif ($targetRole === 'rw') {
        if ((int)$rwId <= 0 && $rawRwNomor === '') {
            return 0;
        }
        if ((int)$rwId > 0) {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE role IN ('rw', 'rtrw') AND status_akun = 'aktif' AND rw_id = ?");
            $stmt->execute([(int)$rwId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) $notifiedIds[(int)$uid] = true;
        }
        if (empty($notifiedIds) && ($rawRwNomor !== '' || (int)$rwId > 0)) {
            $stmt = $pdo->prepare("
                SELECT u.id FROM users u
                LEFT JOIN wilayah_rw rw ON u.rw_id = rw.id
                WHERE u.role IN ('rw', 'rtrw') AND u.status_akun = 'aktif'
                  AND (rw.nomor_rw = ? OR CAST(rw.nomor_rw AS UNSIGNED) = CAST(? AS UNSIGNED))
            ");
            $stmt->execute([$rwNorm, $rwNorm]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) $notifiedIds[(int)$uid] = true;
        }
    } else {
        $stmt = $pdo->query("SELECT id FROM users WHERE role IN ('kelurahan', 'kecamatan', 'admin') AND status_akun = 'aktif'");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) $notifiedIds[(int)$uid] = true;
    }

    $sentCount = 0;
    foreach (array_keys($notifiedIds) as $uid) {
        createInAppNotification($pdo, $uid, $title, $body, $notifType, (int)$referenceId);
        $sentCount++;
    }
    return $sentCount;
}

function notifyKetuaRtWargaVerifikasi($pdo, $rtId, $rwId, $rtNomor, $rwNomor, $title, $body, $referenceId = 0) {
    return notifyOfficerByWilayah($pdo, 'rt', $rtId, $rwId, $rtNomor, $rwNomor, $title, $body, 'warga_verifikasi', $referenceId);
}

/**
 * Otomatis membuat / memperbarui tiket antrean di tabel antrean_layanan saat surat disahkan Kelurahan ('selesai'),
 * sehingga warga langsung mendapatkan nomor antrean (misal B-001) dan muncul di Antrean Loket Pelayanan.
 */
function ensureAutoQueueForApprovedLetter($pdo, $pengajuanId, $jadwalTanggal = null, $jadwalWaktu = null, $nomorLoket = null) {
    ensureAntreanUniqueIndex($pdo);

    $stmt = $pdo->prepare("
        SELECT id, user_id, nomor_surat, jenis_surat, jadwal_tanggal_kedatangan, jadwal_waktu_kedatangan
        FROM pengajuan_surat
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$pengajuanId]);
    $surat = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$surat || empty($surat['user_id'])) {
        return null;
    }

    $tanggal = !empty($jadwalTanggal)
        ? $jadwalTanggal
        : (!empty($surat['jadwal_tanggal_kedatangan']) ? $surat['jadwal_tanggal_kedatangan'] : date('Y-m-d'));
    $sesi = !empty($jadwalWaktu)
        ? $jadwalWaktu
        : (!empty($surat['jadwal_waktu_kedatangan']) ? $surat['jadwal_waktu_kedatangan'] : '09:00 - 11:30 WITA');

    $loketVal = ($nomorLoket !== null && trim((string)$nomorLoket) !== '') ? trim((string)$nomorLoket) : '2';
    $refTag = !empty($surat['nomor_surat']) ? $surat['nomor_surat'] : ('ID-' . $pengajuanId);
    $layananLabel = $surat['jenis_surat'] . " (" . $refTag . ")";

    // Cek apakah tiket antrean untuk surat ini sudah pernah dibuat
    $chk = $pdo->prepare("SELECT id, nomor_tiket FROM antrean_layanan WHERE user_id = ? AND layanan LIKE ? LIMIT 1");
    $chk->execute([(int)$surat['user_id'], '%' . $refTag . '%']);
    $existing = $chk->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        $upd = $pdo->prepare("
            UPDATE antrean_layanan
            SET tanggal = ?, sesi = ?, nomor_loket = ?, layanan = ?
            WHERE id = ?
        ");
        $upd->execute([$tanggal, $sesi, $loketVal, $layananLabel, (int)$existing['id']]);
        return $existing['nomor_tiket'];
    }

    // Kategori prefix sesuai loket: 1 -> A (KTP/KK), 2 -> B (Surat Pengantar), 3 -> C (Pengaduan/Khusus)
    $prefix = ($loketVal === '1') ? 'A' : (($loketVal === '3') ? 'C' : 'B');
    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM antrean_layanan WHERE tanggal = ? AND nomor_tiket LIKE ?");
    $cntStmt->execute([$tanggal, $prefix . '-%']);
    $num = (int)$cntStmt->fetchColumn() + 1;
    $tiket = $prefix . '-' . str_pad($num, 3, '0', STR_PAD_LEFT);

    while (true) {
        $dup = $pdo->prepare("SELECT id FROM antrean_layanan WHERE tanggal = ? AND nomor_tiket = ? LIMIT 1");
        $dup->execute([$tanggal, $tiket]);
        if (!$dup->fetch()) {
            break;
        }
        $num++;
        $tiket = $prefix . '-' . str_pad($num, 3, '0', STR_PAD_LEFT);
    }

    $ins = $pdo->prepare("
        INSERT INTO antrean_layanan (user_id, nomor_tiket, tanggal, sesi, nomor_loket, status, layanan, created_at)
        VALUES (?, ?, ?, ?, ?, 'menunggu', ?, NOW())
    ");
    $ins->execute([(int)$surat['user_id'], $tiket, $tanggal, $sesi, $loketVal, $layananLabel]);

    return $tiket;
}



