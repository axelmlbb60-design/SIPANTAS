<?php
$pageTitle = 'Monitoring Surat Masuk';
$pageHeading = 'Monitoring & Pengesahan Surat Masuk';
require_once __DIR__ . '/header.php';

$msg = '';
$msgType = '';

$allowedLetterTypes = [
    'Surat Keterangan Berdomisili/KTP Sementara',
    'Surat Pengantar Penerbitan Keterangan Berkelakuan Baik (SKCK)',
    'Surat Pengantar Belum Pernah Menikah',
    'Surat Pengantar untuk Menikah',
    'Surat Keterangan Kurang Mampu/Tidak Mampu',
    'Surat Keterangan Belum Berpenghasilan Tetap',
    'Surat Pengantar untuk Penerbitan Surat Izin Keramaian',
    'Surat Pengantar untuk Penerbitan SPPT-PBB',
    'Surat Keterangan Ahli Waris',
    'Surat Keterangan Kepemilikan Tanah/rumah',
    'Tambahkan sendiri'
];

// Handle Create / Update / Approve / Reject / Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $pengajuanId = (int)($_POST['pengajuan_id'] ?? 0);
    $actorName = $adminNama ?? 'Drs. H. Mulyadi (Kelurahan)';
    $actorRole = ($adminRole === 'admin') ? 'admin' : 'kelurahan';

    if ($action === 'create_surat') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $jenisSelect = trim($_POST['jenis_surat_select'] ?? '');
        $jenisCustom = trim($_POST['jenis_surat_custom'] ?? '');
        $jenisSurat = (stripos($jenisSelect, 'Tambahkan sendiri') !== false && !empty($jenisCustom)) ? $jenisCustom : $jenisSelect;
        $keperluan = trim($_POST['keperluan'] ?? '');
        $tujuanWilayah = trim($_POST['tujuan_wilayah'] ?? 'ktp_asli');
        $status = trim($_POST['status'] ?? 'menunggu_kelurahan');

        if ($userId <= 0 || empty($jenisSurat) || empty($keperluan)) {
            $msg = "Pemohon, jenis surat, dan keperluan wajib diisi!";
            $msgType = 'danger';
        } else {
            // Prefix nomor surat
            $prefix = "SRT";
            if (stripos($jenisSurat, "Domisili") !== false || stripos($jenisSurat, "KTP Sementara") !== false) $prefix = "SKD";
            elseif (stripos($jenisSurat, "SKCK") !== false || stripos($jenisSurat, "Berkelakuan") !== false) $prefix = "SKCK";
            elseif (stripos($jenisSurat, "Belum Pernah Menikah") !== false) $prefix = "SPBM";
            elseif (stripos($jenisSurat, "Menikah") !== false) $prefix = "SPN";
            elseif (stripos($jenisSurat, "Tidak Mampu") !== false || stripos($jenisSurat, "Kurang Mampu") !== false) $prefix = "SKTM";
            elseif (stripos($jenisSurat, "Berpenghasilan") !== false) $prefix = "SKBP";
            elseif (stripos($jenisSurat, "Keramaian") !== false) $prefix = "SPIK";
            elseif (stripos($jenisSurat, "SPPT") !== false || stripos($jenisSurat, "PBB") !== false) $prefix = "SPBB";
            elseif (stripos($jenisSurat, "Ahli Waris") !== false) $prefix = "SKAW";
            elseif (stripos($jenisSurat, "Tanah") !== false || stripos($jenisSurat, "Rumah") !== false) $prefix = "SKKT";

            $nomorSurat = $prefix . "-" . date("ymd") . "-" . rand(100, 999);
            $qrToken = ($status === 'selesai') ? ('SIP-LK-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6))) : null;
            $tglSelesai = ($status === 'selesai') ? date('Y-m-d H:i:s') : null;

            $stmt = $pdo->prepare("
                INSERT INTO pengajuan_surat (nomor_surat, user_id, jenis_surat, keperluan, tujuan_wilayah, status, qr_code_token, tanggal_selesai, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ");
            $stmt->execute([$nomorSurat, $userId, $jenisSurat, $keperluan, $tujuanWilayah, $status, $qrToken, $tglSelesai]);
            $newId = (int)$pdo->lastInsertId();

            $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (?, 'CREATED_WEB', ?, ?, ?, NOW())")
                ->execute([$newId, $actorName, $actorRole, "Pengajuan surat ditambahkan melalui portal web ($nomorSurat)."]);

            createInAppNotification($pdo, $userId, "📬 Permohonan Surat Dibuat", "Permohonan {$jenisSurat} ({$nomorSurat}) telah dicatat oleh petugas {$adminKelurahan}.", 'surat', $newId);

            $msg = "Pengajuan surat baru berhasil ditambahkan dengan nomor {$nomorSurat}!";
            $msgType = 'success';
        }
    } elseif ($action === 'edit_surat' && $pengajuanId > 0) {
        $jenisSurat = trim($_POST['jenis_surat'] ?? '');
        $keperluan = trim($_POST['keperluan'] ?? '');
        $status = trim($_POST['status'] ?? 'menunggu_kelurahan');
        $jadwalHari = trim($_POST['jadwal_hari'] ?? '');
        $jadwalTanggal = trim($_POST['jadwal_tanggal'] ?? '');
        $jadwalWaktu = trim($_POST['jadwal_waktu'] ?? '');
        $nomorLoket = trim($_POST['nomor_loket'] ?? '2');
        $catatanKelurahan = trim($_POST['catatan_kelurahan'] ?? '');

        if (empty($jenisSurat) || empty($keperluan)) {
            $msg = "Jenis surat dan keperluan tidak boleh kosong!";
            $msgType = 'danger';
        } else {
            $stmtCur = $pdo->prepare("SELECT user_id, qr_code_token FROM pengajuan_surat WHERE id = ?");
            $stmtCur->execute([$pengajuanId]);
            $cur = $stmtCur->fetch();

            $qrToken = $cur['qr_code_token'] ?? null;
            if (in_array($status, ['siap_diambil', 'selesai'], true) && empty($qrToken)) {
                $qrToken = 'SIP-LK-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
            }
            $tglTanggalVal = !empty($jadwalTanggal) ? $jadwalTanggal : null;

            $stmtUpd = $pdo->prepare("
                UPDATE pengajuan_surat SET
                    jenis_surat = ?,
                    keperluan = ?,
                    status = ?,
                    jadwal_hari_kedatangan = ?,
                    jadwal_tanggal_kedatangan = ?,
                    jadwal_waktu_kedatangan = ?,
                    catatan_kelurahan = ?,
                    qr_code_token = ?,
                    tanggal_selesai = CASE WHEN ? IN ('siap_diambil', 'selesai') AND tanggal_selesai IS NULL THEN NOW() ELSE tanggal_selesai END,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $stmtUpd->execute([
                $jenisSurat, $keperluan, $status,
                $jadwalHari ?: null, $tglTanggalVal, $jadwalWaktu ?: null, $catatanKelurahan ?: null,
                $qrToken, $status, $pengajuanId
            ]);

            $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (?, 'UPDATED_WEB', ?, ?, ?, NOW())")
                ->execute([$pengajuanId, $actorName, $actorRole, "Data pengajuan diperbarui melalui portal web. Status: {$status}."]);

            $relocMsg = '';
            $queueMsg = '';
            if (in_array($status, ['siap_diambil', 'selesai'], true)) {
                $tiketNo = ensureAutoQueueForApprovedLetter($pdo, $pengajuanId, $tglTanggalVal, $jadwalWaktu ?: null, $nomorLoket ?: null);
                if (!empty($tiketNo)) {
                    $loketTxt = !empty($nomorLoket) ? " (Loket {$nomorLoket})" : "";
                    $queueMsg = " Masuk ke daftar antrean loket dengan nomor {$tiketNo}{$loketTxt}.";
                }
                $relocAddr = processAutoRelocation($pdo, $pengajuanId, $actorName);
                if (!empty($relocAddr)) {
                    $relocMsg = " Akun & alamat warga otomatis dipindahkan ke {$relocAddr}.";
                }
            }

            if ($cur && !empty($cur['user_id'])) {
                $statusLabel = ($status === 'siap_diambil') ? 'Ambil Berkas' : $status;
                createInAppNotification($pdo, (int)$cur['user_id'], "📄 Pembaruan Data Surat", "Permohonan {$jenisSurat} Anda diperbarui (Status: {$statusLabel}).{$queueMsg}", 'surat', $pengajuanId);
            }

            $msg = "Data pengajuan surat #{$pengajuanId} berhasil diperbarui!" . $queueMsg . $relocMsg;
            $msgType = 'success';
        }
    } elseif ($action === 'approve' && $pengajuanId > 0) {
        $jadwalHari = trim($_POST['jadwal_hari'] ?? 'Senin');
        $jadwalTanggal = trim($_POST['jadwal_tanggal'] ?? date('Y-m-d', strtotime('+1 day')));
        $jadwalWaktu = trim($_POST['jadwal_waktu'] ?? '09:00 - 11:30 WITA');
        $nomorLoket = trim($_POST['nomor_loket'] ?? '2');
        $catatanKelurahan = trim($_POST['catatan_kelurahan'] ?? 'Harap membawa fotokopi Kartu Keluarga dan KTP asli saat pengambilan berkas fisik.');

        $qrToken = 'SIP-LK-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

        $stmt = $pdo->prepare("
            UPDATE pengajuan_surat 
            SET status = 'siap_diambil', 
                qr_code_token = ?, 
                jadwal_hari_kedatangan = ?, 
                jadwal_tanggal_kedatangan = ?, 
                jadwal_waktu_kedatangan = ?, 
                catatan_kelurahan = ?, 
                tanggal_selesai = NOW(), 
                updated_at = NOW() 
            WHERE id = ?
        ");
        $stmt->execute([$qrToken, $jadwalHari, $jadwalTanggal, $jadwalWaktu, $catatanKelurahan, $pengajuanId]);

        $tiketNo = ensureAutoQueueForApprovedLetter($pdo, $pengajuanId, $jadwalTanggal, $jadwalWaktu, $nomorLoket);
        $queueInfo = $tiketNo ? " Nomor Antrean: {$tiketNo} (Loket {$nomorLoket})." : "";

        $notes = "Surat disahkan {$adminKelurahan} (Status: Ambil Berkas / Menunggu Dipanggil). Jadwal kedatangan warga: $jadwalHari, $jadwalTanggal pukul $jadwalWaktu.{$queueInfo}";
        $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (?, 'APPROVED_KELURAHAN', ?, 'kelurahan', ?, NOW())")
            ->execute([$pengajuanId, $actorName, $notes]);

        $stmtUser = $pdo->prepare("SELECT user_id, jenis_surat FROM pengajuan_surat WHERE id = ?");
        $stmtUser->execute([$pengajuanId]);
        $suratData = $stmtUser->fetch();
        if ($suratData) {
            $notifMsg = "Pengajuan {$suratData['jenis_surat']} siap diambil di {$adminKelurahan}. Jadwal pengambilan: {$jadwalHari}, {$jadwalTanggal} pukul {$jadwalWaktu}.{$queueInfo}";
            createInAppNotification($pdo, (int)$suratData['user_id'], '📄 Berkas Siap Diambil & Nomor Antrean Terbit', $notifMsg, 'surat', $pengajuanId);
        }

        // Proses pindah domisili otomatis jika ini surat pindah domisili
        $relocAddr = processAutoRelocation($pdo, $pengajuanId, $actorName);
        $extraReloc = !empty($relocAddr) ? " Alamat & akun warga otomatis dipindahkan ke {$relocAddr} tanpa perlu daftar ulang." : "";

        $msg = "Surat disahkan & masuk antrean Ambil Berkas! Jadwal kedatangan: $jadwalHari, $jadwalTanggal pukul $jadwalWaktu.{$queueInfo}" . $extraReloc;
        $msgType = 'success';
    } elseif ($action === 'mark_selesai' && $pengajuanId > 0) {
        $stmt = $pdo->prepare("UPDATE pengajuan_surat SET status = 'selesai', tanggal_selesai = COALESCE(tanggal_selesai, NOW()), updated_at = NOW() WHERE id = ?");
        $stmt->execute([$pengajuanId]);

        $stmtUser = $pdo->prepare("SELECT user_id, nomor_surat, jenis_surat FROM pengajuan_surat WHERE id = ?");
        $stmtUser->execute([$pengajuanId]);
        $suratData = $stmtUser->fetch();
        if ($suratData && !empty($suratData['nomor_surat'])) {
            $pdo->prepare("UPDATE antrean_layanan SET status = 'selesai' WHERE layanan LIKE ? AND status IN ('menunggu', 'dipanggil')")
                ->execute(['%' . $suratData['nomor_surat'] . '%']);
        }
        if ($suratData && !empty($suratData['user_id'])) {
            createInAppNotification($pdo, (int)$suratData['user_id'], '✅ Pengambilan Berkas Selesai', "Berkas {$suratData['jenis_surat']} telah selesai diambil dan pelayanan dinyatakan selesai.", 'surat', $pengajuanId);
        }
        $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (?, 'COMPLETED_PICKUP', ?, 'kelurahan', 'Warga telah datang mengambil berkas. Status diubah menjadi Selesai.', NOW())")
            ->execute([$pengajuanId, $actorName]);

        $msg = "Pengajuan surat #{$pengajuanId} ditandai Selesai (berkas sudah diambil warga).";
        $msgType = 'success';
    } elseif ($action === 'reject' && $pengajuanId > 0) {
        $alasan = trim($_POST['alasan_penolakan'] ?? 'Persyaratan belum lengkap');

        $stmt = $pdo->prepare("
            UPDATE pengajuan_surat 
            SET status = 'ditolak_kelurahan', catatan_penolakan = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $stmt->execute([$alasan, $pengajuanId]);

        $stmtUser = $pdo->prepare("SELECT user_id, jenis_surat FROM pengajuan_surat WHERE id = ?");
        $stmtUser->execute([$pengajuanId]);
        $suratData = $stmtUser->fetch();
        if ($suratData) {
            if (stripos($suratData['jenis_surat'], 'pindah') !== false) {
                $pdo->prepare("UPDATE users SET status_akun = 'aktif' WHERE id = ? AND status_akun = 'proses_pindah'")
                    ->execute([$suratData['user_id']]);
            }
            createInAppNotification($pdo, (int)$suratData['user_id'], '❌ Pengajuan Surat Ditolak', "Pengajuan {$suratData['jenis_surat']} ditolak {$adminKelurahan}. Alasan: {$alasan}", 'surat', $pengajuanId);
        }

        $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (?, 'REJECTED_KELURAHAN', ?, 'kelurahan', ?, NOW())")
            ->execute([$pengajuanId, $actorName, "Ditolak Kelurahan: " . $alasan]);

        $msg = "Surat pengajuan telah ditolak dengan catatan alasan tersimpan dan notifikasi dikirim ke warga.";
        $msgType = 'warning';
    } elseif ($action === 'delete_surat' && $pengajuanId > 0) {
        $pdo->prepare("DELETE FROM audit_log WHERE pengajuan_id = ?")->execute([$pengajuanId]);
        $pdo->prepare("DELETE FROM pengajuan_surat WHERE id = ?")->execute([$pengajuanId]);
        $msg = "Data pengajuan surat #{$pengajuanId} berhasil dihapus.";
        $msgType = 'warning';
    }
}

// Fetch warga list for modal create
$wargaOptions = $pdo->query("SELECT id, nama_lengkap, nik FROM users WHERE role = 'warga' ORDER BY nama_lengkap ASC")->fetchAll();

// Filter
$filter = $_GET['filter'] ?? 'semua';
$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT p.*, u.nama_lengkap, u.nik, u.no_kk, u.tempat_lahir, u.tanggal_lahir, 
           u.agama, u.status_kawin, u.pekerjaan, u.alamat_ktp, u.foto_ktp,
           COALESCE(NULLIF(p.asal_alamat, ''), NULLIF(u.alamat_domisili, ''), u.alamat_ktp) as alamat_domisili,
           COALESCE(NULLIF(p.asal_kota, ''), u.kota) as kota,
           COALESCE(NULLIF(p.asal_provinsi, ''), u.provinsi) as provinsi,
           COALESCE(NULLIF(p.asal_rt, ''), rt.nomor_rt) as nomor_rt,
           COALESCE(NULLIF(p.asal_rw, ''), rw.nomor_rw) as nomor_rw,
           COALESCE(NULLIF(p.asal_kecamatan, ''), k.nama) as nama_kecamatan,
           COALESCE(NULLIF(p.asal_kelurahan, ''), l.nama) as nama_kelurahan
    FROM pengajuan_surat p
    LEFT JOIN users u ON p.user_id = u.id
    LEFT JOIN wilayah_rt rt ON COALESCE(p.asal_rt_id, u.rt_id) = rt.id
    LEFT JOIN wilayah_rw rw ON COALESCE(p.asal_rw_id, u.rw_id) = rw.id
    LEFT JOIN wilayah_kecamatan k ON COALESCE(p.asal_kecamatan_id, u.kecamatan_id) = k.id
    LEFT JOIN wilayah_kelurahan l ON COALESCE(p.asal_kelurahan_id, u.kelurahan_id) = l.id
    WHERE 1=1
";
$params = [];

if ($filter === 'menunggu_kelurahan') {
    $sql .= " AND p.status IN ('menunggu_kelurahan', 'disetujui_rw', 'menunggu_kecamatan')";
} elseif ($filter === 'menunggu_rt_rw') {
    $sql .= " AND p.status IN ('menunggu_rt', 'menunggu_rw', 'disetujui_rt')";
} elseif ($filter === 'siap_diambil') {
    $sql .= " AND p.status = 'siap_diambil'";
} elseif ($filter === 'selesai') {
    $sql .= " AND p.status = 'selesai'";
} elseif ($filter === 'ditolak') {
    $sql .= " AND p.status LIKE 'ditolak%'";
}

if (!empty($search)) {
    $sql .= " AND (p.nomor_surat LIKE ? OR p.jenis_surat LIKE ? OR u.nama_lengkap LIKE ? OR u.nik LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " ORDER BY p.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$letters = $stmt->fetchAll();

$selectedId = (int)($_GET['id'] ?? 0);
?>

<?php if (!empty($msg)): ?>
    <div class="alert alert-<?= $msgType ?> alert-dismissible fade show d-flex align-items-center mb-4" role="alert">
        <i class="fa-solid fa-circle-check me-2 fa-lg"></i>
        <div><?= htmlspecialchars($msg) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Filter, Search & Tambah Surat Toolbar -->
<div class="card-custom p-3 mb-4">
    <div class="row g-2 align-items-center justify-content-between">
        <div class="col-12 col-xl-auto">
            <div class="d-flex flex-wrap gap-1" role="group">
                <a href="surat.php?filter=semua" class="btn btn-sm <?= ($filter === 'semua') ? 'btn-primary' : 'btn-outline-secondary' ?>">
                    Semua Surat
                </a>
                <a href="surat.php?filter=menunggu_kelurahan" class="btn btn-sm <?= ($filter === 'menunggu_kelurahan') ? 'btn-warning text-dark fw-bold' : 'btn-outline-warning text-dark' ?>">
                    <i class="fa-solid fa-stamp me-1"></i>Menunggu Kelurahan
                </a>
                <a href="surat.php?filter=menunggu_rt_rw" class="btn btn-sm <?= ($filter === 'menunggu_rt_rw') ? 'btn-secondary' : 'btn-outline-secondary' ?>">
                    Proses RT/RW
                </a>
                <a href="surat.php?filter=siap_diambil" class="btn btn-sm <?= ($filter === 'siap_diambil') ? 'btn-info text-white fw-bold' : 'btn-outline-info' ?>">
                    <i class="fa-solid fa-ticket me-1"></i>Ambil Berkas
                </a>
                <a href="surat.php?filter=selesai" class="btn btn-sm <?= ($filter === 'selesai') ? 'btn-success' : 'btn-outline-success' ?>">
                    <i class="fa-solid fa-check me-1"></i>Selesai (Resmi)
                </a>
                <a href="surat.php?filter=ditolak" class="btn btn-sm <?= ($filter === 'ditolak') ? 'btn-danger' : 'btn-outline-danger' ?>">
                    Ditolak
                </a>
            </div>
        </div>

        <div class="col-12 col-xl-5 d-flex flex-wrap gap-2 justify-content-xl-end">
            <form method="GET" action="surat.php" class="d-flex flex-grow-1" style="max-width: 300px;">
                <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
                <div class="input-group input-group-sm">
                    <input type="text" name="search" class="form-control" placeholder="Cari No. Surat / Pemohon / NIK..." value="<?= htmlspecialchars($search) ?>">
                    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
                </div>
            </form>
            <button type="button" class="btn btn-success btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#modalTambahSurat">
                <i class="fa-solid fa-plus me-1"></i>Tambah Surat
            </button>
        </div>
    </div>
</div>

<!-- Letters Table -->
<div class="card-custom p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h6 class="fw-bold mb-0">Daftar Pengajuan Surat Masuk (<?= count($letters) ?> data)</h6>
        <small class="text-muted"><?= htmlspecialchars($adminKelurahan) ?> · <?= htmlspecialchars($adminKecamatan) ?></small>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>No. Surat</th>
                    <th>Nama Pemohon</th>
                    <th>Jenis Surat</th>
                    <th>RT / RW</th>
                    <th>Kelurahan</th>
                    <th>Kecamatan</th>
                    <th>Tanggal Masuk</th>
                    <th>Status Berkas</th>
                    <th class="text-center">Aksi (CRUD)</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($letters)): ?>
                    <tr>
                        <td colspan="9" class="text-center py-4 text-muted">Tidak ditemukan data pengajuan surat yang sesuai kriteria.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($letters as $row): ?>
                        <tr>
                            <td class="fw-bold text-dark"><?= htmlspecialchars($row['nomor_surat']) ?></td>
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($row['nama_lengkap'] ?? 'Warga') ?></div>
                                <div class="text-muted" style="font-size: 11px;">NIK: <?= htmlspecialchars($row['nik'] ?? '-') ?></div>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= htmlspecialchars($row['jenis_surat']) ?></div>
                                <div class="text-muted small text-truncate" style="max-width: 220px;">Keperluan: <?= htmlspecialchars($row['keperluan']) ?></div>
                            </td>
                            <td>RT <?= htmlspecialchars($row['nomor_rt'] ?? '01') ?> / RW <?= htmlspecialchars($row['nomor_rw'] ?? '03') ?></td>
                            <td><?= htmlspecialchars($row['nama_kelurahan'] ?? 'Laikang') ?></td>
                            <td><?= htmlspecialchars($row['nama_kecamatan'] ?? 'Biringkanaya') ?></td>
                            <td><?= substr($row['created_at'], 0, 16) ?></td>
                            <td>
                                <?php
                                $st = $row['status'];
                                if ($st === 'menunggu_rt') {
                                    echo '<span class="badge bg-warning-subtle text-warning">Menunggu RT</span>';
                                } elseif ($st === 'menunggu_rw' || $st === 'disetujui_rt') {
                                    echo '<span class="badge bg-primary-subtle text-primary">Menunggu RW</span>';
                                } elseif ($st === 'menunggu_kelurahan' || $st === 'disetujui_rw' || $st === 'menunggu_kecamatan') {
                                    echo '<span class="badge bg-info-subtle text-info fw-bold">Menunggu Kelurahan</span>';
                                } elseif ($st === 'siap_diambil') {
                                    echo '<span class="badge bg-warning-subtle text-dark fw-bold"><i class="fa-solid fa-ticket me-1"></i>Ambil Berkas</span>';
                                } elseif ($st === 'selesai') {
                                    echo '<span class="badge bg-success-subtle text-success"><i class="fa-solid fa-qrcode me-1"></i>Selesai (Resmi)</span>';
                                } else {
                                    echo '<span class="badge bg-danger-subtle text-danger">' . htmlspecialchars($st) . '</span>';
                                }
                                ?>
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalDetail<?= $row['id'] ?>" title="Detail & Sahkan">
                                        <i class="fa-solid fa-eye"></i>
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary"
                                            onclick='openEditSuratModal(<?= json_encode($row, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
                                            title="Ubah Data Surat">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </button>
                                    <?php if ($st === 'selesai'): ?>
                                        <a href="cetak_surat.php?id=<?= $row['id'] ?>" target="_blank" class="btn btn-outline-success" title="Cetak F4 PDF">
                                            <i class="fa-solid fa-print"></i>
                                        </a>
                                    <?php endif; ?>
                                    <form method="POST" action="surat.php" onsubmit="return confirm('Hapus pengajuan surat <?= htmlspecialchars($row['nomor_surat']) ?>?');" style="display:inline;">
                                        <input type="hidden" name="action" value="delete_surat">
                                        <input type="hidden" name="pengajuan_id" value="<?= $row['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger" title="Hapus">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>

                        <!-- Modal Detail Pengajuan -->
                        <div class="modal fade" id="modalDetail<?= $row['id'] ?>" tabindex="-1">
                            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                                <div class="modal-content">
                                    <div class="modal-header bg-light">
                                        <div>
                                            <h5 class="modal-title fw-bold text-dark">Detail Pengajuan: <?= htmlspecialchars($row['nomor_surat']) ?></h5>
                                            <small class="text-muted"><?= htmlspecialchars($row['jenis_surat']) ?> · Kel. <?= htmlspecialchars($row['nama_kelurahan'] ?? 'Laikang') ?></small>
                                        </div>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body p-4">
                                        <!-- Alur Persetujuan Stepper -->
                                        <div class="card p-3 mb-4 bg-light border-0">
                                            <div class="fw-bold small text-dark mb-2">Hierarki Alur Persetujuan Surat:</div>
                                            <div class="d-flex flex-wrap align-items-center justify-content-between text-center small gap-2">
                                                <div class="px-2">
                                                    <span class="badge bg-success rounded-pill px-2 py-1">✓ Tahap 1</span>
                                                    <div class="fw-semibold mt-1">Warga</div>
                                                    <div class="text-muted" style="font-size: 10px;">Diajukan</div>
                                                </div>
                                                <i class="fa-solid fa-arrow-right text-muted d-none d-sm-inline"></i>
                                                <div class="px-2">
                                                    <?php if (in_array($st, ['menunggu_rw', 'disetujui_rt', 'menunggu_kelurahan', 'disetujui_rw', 'menunggu_kecamatan', 'selesai'])): ?>
                                                        <span class="badge bg-success rounded-pill px-2 py-1">✓ Tahap 2</span>
                                                        <div class="fw-semibold mt-1">Ketua RT</div>
                                                        <div class="text-success" style="font-size: 10px;">Disetujui</div>
                                                    <?php elseif ($st === 'ditolak_rt'): ?>
                                                        <span class="badge bg-danger rounded-pill px-2 py-1">✗ Tahap 2</span>
                                                        <div class="fw-semibold mt-1">Ketua RT</div>
                                                        <div class="text-danger" style="font-size: 10px;">Ditolak</div>
                                                    <?php else: ?>
                                                        <span class="badge bg-warning rounded-pill px-2 py-1">⏳ Tahap 2</span>
                                                        <div class="fw-semibold mt-1">Ketua RT</div>
                                                        <div class="text-warning" style="font-size: 10px;">Menunggu</div>
                                                    <?php endif; ?>
                                                </div>
                                                <i class="fa-solid fa-arrow-right text-muted d-none d-sm-inline"></i>
                                                <div class="px-2">
                                                    <?php if (in_array($st, ['menunggu_kelurahan', 'disetujui_rw', 'menunggu_kecamatan', 'selesai'])): ?>
                                                        <span class="badge bg-success rounded-pill px-2 py-1">✓ Tahap 3</span>
                                                        <div class="fw-semibold mt-1">Ketua RW</div>
                                                        <div class="text-success" style="font-size: 10px;">Disetujui</div>
                                                    <?php elseif ($st === 'ditolak_rw'): ?>
                                                        <span class="badge bg-danger rounded-pill px-2 py-1">✗ Tahap 3</span>
                                                        <div class="fw-semibold mt-1">Ketua RW</div>
                                                        <div class="text-danger" style="font-size: 10px;">Ditolak</div>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary rounded-pill px-2 py-1">Tahap 3</span>
                                                        <div class="fw-semibold mt-1">Ketua RW</div>
                                                        <div class="text-muted" style="font-size: 10px;">Menunggu</div>
                                                    <?php endif; ?>
                                                </div>
                                                <i class="fa-solid fa-arrow-right text-muted d-none d-sm-inline"></i>
                                                <div class="px-2">
                                                    <?php if ($st === 'selesai'): ?>
                                                        <span class="badge bg-success rounded-pill px-2 py-1">✓ Tahap 4</span>
                                                        <div class="fw-semibold mt-1">Kelurahan</div>
                                                        <div class="text-success" style="font-size: 10px;">Selesai (QR)</div>
                                                    <?php elseif ($st === 'siap_diambil'): ?>
                                                        <span class="badge bg-info text-white rounded-pill px-2 py-1">🎫 Tahap 4</span>
                                                        <div class="fw-semibold mt-1">Kelurahan</div>
                                                        <div class="text-info fw-bold" style="font-size: 10px;">Ambil Berkas</div>
                                                    <?php elseif (in_array($st, ['menunggu_kelurahan', 'disetujui_rw', 'menunggu_kecamatan'])): ?>
                                                        <span class="badge bg-primary rounded-pill px-2 py-1">⏳ Tahap 4</span>
                                                        <div class="fw-semibold mt-1">Kelurahan</div>
                                                        <div class="text-primary fw-bold" style="font-size: 10px;">Siap Disahkan</div>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary rounded-pill px-2 py-1">Tahap 4</span>
                                                        <div class="fw-semibold mt-1">Kelurahan</div>
                                                        <div class="text-muted" style="font-size: 10px;">Menunggu</div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>

                                        <?php if (!empty($row['pindah_kelurahan']) || stripos($row['jenis_surat'], 'pindah') !== false): ?>
                                            <div class="alert alert-warning border mb-4 small">
                                                <div class="fw-bold text-dark mb-1">
                                                    <i class="fa-solid fa-truck-moving me-1"></i>Detail Tujuan Pindah Domisili (Relokasi Otomatis saat Disahkan Kelurahan):
                                                </div>
                                                <div><strong>Alamat Tujuan:</strong> <?= htmlspecialchars($row['pindah_alamat_jalan'] ?: '-') ?></div>
                                                <div><strong>RT / RW Tujuan:</strong> RT <?= htmlspecialchars($row['pindah_rt'] ?: '-') ?> / RW <?= htmlspecialchars($row['pindah_rw'] ?: '-') ?></div>
                                                <div><strong>Kelurahan / Kecamatan:</strong> Kel. <?= htmlspecialchars($row['pindah_kelurahan'] ?: '-') ?>, Kec. <?= htmlspecialchars($row['pindah_kecamatan'] ?: '-') ?></div>
                                                <div><strong>Kota / Provinsi:</strong> <?= htmlspecialchars($row['pindah_kota'] ?: '-') ?>, Prov. <?= htmlspecialchars($row['pindah_provinsi'] ?: '-') ?></div>
                                                <?php if (!empty($row['pindah_alasan'])): ?>
                                                    <div><strong>Alasan Pindah:</strong> <?= htmlspecialchars($row['pindah_alasan']) ?></div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>

                                        <!-- Biodata Pemohon -->
                                        <h6 class="fw-bold text-primary mb-3">Biodata Pemohon Surat</h6>
                                        <div class="row g-2 mb-4 small">
                                            <div class="col-md-6">
                                                <span class="text-muted">Nama Lengkap:</span>
                                                <div class="fw-semibold text-dark"><?= htmlspecialchars($row['nama_lengkap'] ?? '-') ?></div>
                                            </div>
                                            <div class="col-md-6">
                                                <span class="text-muted">NIK:</span>
                                                <div class="fw-semibold text-dark"><?= htmlspecialchars($row['nik'] ?? '-') ?></div>
                                            </div>
                                            <div class="col-md-6">
                                                <span class="text-muted">No. Kartu Keluarga:</span>
                                                <div class="fw-semibold text-dark"><?= htmlspecialchars($row['no_kk'] ?? '7371012345670001') ?></div>
                                            </div>
                                            <div class="col-md-6">
                                                <span class="text-muted">Tempat &amp; Tanggal Lahir:</span>
                                                <div class="fw-semibold text-dark"><?= htmlspecialchars($row['tempat_lahir'] ?? 'Makassar') ?>, <?= htmlspecialchars($row['tanggal_lahir'] ?? '1995-05-12') ?></div>
                                            </div>
                                            <div class="col-md-6">
                                                <span class="text-muted">Agama / Status Kawin:</span>
                                                <div class="fw-semibold text-dark"><?= htmlspecialchars($row['agama'] ?? 'Islam') ?> / <?= htmlspecialchars($row['status_kawin'] ?? 'Belum Kawin') ?></div>
                                            </div>
                                            <div class="col-md-6">
                                                <span class="text-muted">Pekerjaan:</span>
                                                <div class="fw-semibold text-dark"><?= htmlspecialchars($row['pekerjaan'] ?? 'Karyawan Swasta') ?></div>
                                            </div>
                                            <div class="col-12">
                                                <span class="text-muted">Alamat Pemohon:</span>
                                                <div class="fw-semibold text-dark">
                                                    <?= htmlspecialchars($row['alamat_domisili'] ?? $row['alamat_ktp'] ?? 'Jl. Paccerakkang No. 12') ?>
                                                    (RT <?= htmlspecialchars($row['nomor_rt'] ?? '01') ?> / RW <?= htmlspecialchars($row['nomor_rw'] ?? '03') ?>, Kel. <?= htmlspecialchars($row['nama_kelurahan'] ?? 'Laikang') ?>, Kec. <?= htmlspecialchars($row['nama_kecamatan'] ?? 'Biringkanaya') ?>)
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Dokumen Pendukung & KTP -->
                                        <h6 class="fw-bold text-primary mb-3">Dokumen Pendukung &amp; Lampiran Pemohon</h6>
                                        <div class="row g-3 mb-4">
                                            <div class="col-md-6">
                                                <div class="p-3 border rounded-3 bg-light text-center">
                                                    <div class="fw-semibold small text-dark mb-2">Kartu Tanda Penduduk (KTP)</div>
                                                    <div class="preview-img-container mb-2">
                                                        <?php
                                                        $ktpPath = !empty($row['foto_ktp']) ? $row['foto_ktp'] : 'uploads/ktp/ktp_default.jpg';
                                                        if (strpos($ktpPath, 'uploads/') === false) $ktpPath = 'uploads/ktp/' . $ktpPath;
                                                        ?>
                                                        <img src="../<?= htmlspecialchars($ktpPath) ?>" alt="KTP Pemohon" class="img-fluid" onerror="this.src='https://via.placeholder.com/400x250?text=Dokumen+KTP+Terdaftar'">
                                                    </div>
                                                    <a href="../<?= htmlspecialchars($ktpPath) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                                        <i class="fa-solid fa-up-right-from-square me-1"></i>Buka KTP Penuh
                                                    </a>
                                                </div>
                                            </div>

                                            <div class="col-md-6">
                                                <div class="p-3 border rounded-3 bg-light text-center">
                                                    <div class="fw-semibold small text-dark mb-2">Berkas Pendukung / Lampiran</div>
                                                    <div class="preview-img-container mb-2">
                                                        <?php
                                                        $docPath = !empty($row['dokumen_lampiran']) ? $row['dokumen_lampiran'] : 'uploads/dokumen/berkas_pendukung_sample.jpg';
                                                        if (strpos($docPath, 'uploads/') === false) $docPath = 'uploads/dokumen/' . $docPath;
                                                        ?>
                                                        <img src="../<?= htmlspecialchars($docPath) ?>" alt="Berkas Lampiran" class="img-fluid" onerror="this.src='https://via.placeholder.com/400x250?text=Berkas+Pendukung+Terlampir'">
                                                    </div>
                                                    <a href="../<?= htmlspecialchars($docPath) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                                        <i class="fa-solid fa-up-right-from-square me-1"></i>Buka Berkas Penuh
                                                    </a>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Tanda Tangan RT & RW -->
                                        <h6 class="fw-bold text-primary mb-3">Tanda Tangan Digital Pengantar RT &amp; RW</h6>
                                        <div class="row g-3 mb-4">
                                            <div class="col-md-6 text-center">
                                                <div class="p-2 border rounded-3 bg-light">
                                                    <small class="text-muted d-block fw-semibold">Tanda Tangan Ketua RT <?= htmlspecialchars($row['nomor_rt'] ?? '01') ?></small>
                                                    <?php if (!empty($row['tanda_tangan_rt'])): ?>
                                                        <img src="../<?= htmlspecialchars($row['tanda_tangan_rt']) ?>" alt="TTD RT" style="max-height: 80px;" class="my-2">
                                                    <?php else: ?>
                                                        <div class="py-3 text-muted small fst-italic">Belum/Menunggu TTD RT</div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>

                                            <div class="col-md-6 text-center">
                                                <div class="p-2 border rounded-3 bg-light">
                                                    <small class="text-muted d-block fw-semibold">Tanda Tangan Ketua RW <?= htmlspecialchars($row['nomor_rw'] ?? '03') ?></small>
                                                    <?php if (!empty($row['tanda_tangan_rw'])): ?>
                                                        <img src="../<?= htmlspecialchars($row['tanda_tangan_rw']) ?>" alt="TTD RW" style="max-height: 80px;" class="my-2">
                                                    <?php else: ?>
                                                        <div class="py-3 text-muted small fst-italic">Belum/Menunggu TTD RW</div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>

                                        <?php if ($st === 'siap_diambil'): ?>
                                            <div class="alert alert-info d-flex align-items-center mb-3">
                                                <i class="fa-solid fa-ticket fa-2x me-3"></i>
                                                <div class="flex-grow-1">
                                                    <div class="fw-bold">Ambil Berkas — Menunggu Kedatangan &amp; Panggilan Antrean Warga</div>
                                                    <small>Token Keaslian: <strong><?= htmlspecialchars($row['qr_code_token']) ?></strong> · Jadwal: <?= htmlspecialchars($row['jadwal_hari_kedatangan'] ?? '-') ?>, <?= htmlspecialchars($row['jadwal_tanggal_kedatangan'] ?? '-') ?> (<?= htmlspecialchars($row['jadwal_waktu_kedatangan'] ?? '-') ?>)</small>
                                                </div>
                                            </div>
                                        <?php elseif ($st === 'selesai'): ?>
                                            <div class="alert alert-success d-flex align-items-center mb-3">
                                                <i class="fa-solid fa-circle-check fa-2x me-3"></i>
                                                <div class="flex-grow-1">
                                                    <div class="fw-bold">Surat Telah Sah &amp; Diterbitkan QR Code</div>
                                                    <small>Token Keaslian: <strong><?= htmlspecialchars($row['qr_code_token']) ?></strong></small>
                                                </div>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (in_array($st, ['menunggu_kelurahan', 'disetujui_rw', 'menunggu_kecamatan'])): ?>
                                            <div class="collapse border rounded-3 p-3 bg-light mt-3" id="collapseJadwal_<?= $row['id'] ?>">
                                                <h6 class="fw-bold text-primary mb-3">
                                                    <i class="fa-solid fa-calendar-days me-1"></i>Tentukan Jadwal Kehadiran Warga ke Kantor Kelurahan:
                                                </h6>
                                                <form method="POST" action="surat.php">
                                                    <input type="hidden" name="action" value="approve">
                                                    <input type="hidden" name="pengajuan_id" value="<?= $row['id'] ?>">
                                                    
                                                    <div class="row g-2 mb-2">
                                                        <div class="col-md-4">
                                                            <label class="form-label small fw-bold">Hari</label>
                                                            <select name="jadwal_hari" class="form-select form-select-sm" required>
                                                                <option value="Senin">Senin</option>
                                                                <option value="Selasa">Selasa</option>
                                                                <option value="Rabu">Rabu</option>
                                                                <option value="Kamis">Kamis</option>
                                                                <option value="Jumat">Jumat</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <label class="form-label small fw-bold">Tanggal</label>
                                                            <input type="date" name="jadwal_tanggal" class="form-control form-control-sm" value="<?= date('Y-m-d', strtotime('+1 day')) ?>" required>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <label class="form-label small fw-bold">Waktu / Sesi</label>
                                                            <select name="jadwal_waktu" class="form-select form-select-sm" required>
                                                                <option value="08:30 - 10:00 WITA">08:30 - 10:00 WITA</option>
                                                                <option value="10:00 - 11:30 WITA" selected>10:00 - 11:30 WITA</option>
                                                                <option value="13:30 - 15:30 WITA">13:30 - 15:30 WITA</option>
                                                            </select>
                                                        </div>
                                                    </div>

                                                    <div class="mb-2">
                                                        <label class="form-label small fw-bold">Loket Pelayanan Tujuan</label>
                                                        <select name="nomor_loket" class="form-select form-select-sm" required>
                                                            <option value="1">Loket 1 - Administrasi Kependudukan (KTP / KK)</option>
                                                            <option value="2" selected>Loket 2 - Surat Pengantar &amp; Rekomendasi</option>
                                                            <option value="3">Loket 3 - Pengaduan, Konsultasi &amp; Khusus</option>
                                                        </select>
                                                    </div>

                                                    <div class="mb-3">
                                                        <label class="form-label small fw-bold">Catatan Pengambilan Berkas</label>
                                                        <input type="text" name="catatan_kelurahan" class="form-control form-control-sm" value="Harap membawa berkas asli &amp; fotokopi KK/KTP untuk pengambilan fisik." required>
                                                    </div>

                                                    <div class="d-flex justify-content-between gap-2">
                                                        <button type="button" class="btn btn-sm btn-secondary" data-bs-toggle="collapse" data-bs-target="#collapseJadwal_<?= $row['id'] ?>">Batal</button>
                                                        <button type="submit" class="btn btn-sm btn-success fw-bold">
                                                            <i class="fa-solid fa-check me-1"></i>Konfirmasi Sahkan &amp; Kirim Jadwal
                                                        </button>
                                                    </div>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="modal-footer bg-light justify-content-between">
                                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                                        <div class="d-flex flex-wrap gap-2">
                                            <?php if (in_array($st, ['menunggu_kelurahan', 'disetujui_rw', 'menunggu_kecamatan'])): ?>
                                                <button type="button" class="btn btn-danger btn-sm" onclick="showRejectPrompt(<?= $row['id'] ?>)">
                                                    <i class="fa-solid fa-xmark me-1"></i>Tolak
                                                </button>
                                                <button type="button" class="btn btn-primary btn-sm fw-bold" data-bs-toggle="collapse" data-bs-target="#collapseJadwal_<?= $row['id'] ?>">
                                                    <i class="fa-solid fa-stamp me-1"></i>Sahkan &amp; Jadwalkan
                                                </button>
                                            <?php endif; ?>
                                            <?php if ($st === 'siap_diambil'): ?>
                                                <form method="POST" action="surat.php" class="d-inline">
                                                    <input type="hidden" name="action" value="mark_selesai">
                                                    <input type="hidden" name="pengajuan_id" value="<?= $row['id'] ?>">
                                                    <button type="submit" class="btn btn-primary btn-sm fw-bold">
                                                        <i class="fa-solid fa-check-double me-1"></i>Tandai Selesai (Sudah Diambil)
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($st === 'selesai' || $st === 'siap_diambil'): ?>
                                                <a href="cetak_surat.php?id=<?= $row['id'] ?>" target="_blank" class="btn btn-success btn-sm fw-bold">
                                                    <i class="fa-solid fa-print me-1"></i>Cetak Surat F4 (PDF)
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah Pengajuan Surat Baru -->
<div class="modal fade" id="modalTambahSurat" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-success text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-file-circle-plus me-2"></i>Tambah Pengajuan Surat Warga</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="surat.php">
                <input type="hidden" name="action" value="create_surat">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Warga Pemohon</label>
                            <select name="user_id" class="form-select form-select-sm" required>
                                <option value="">-- Pilih Warga Terdaftar --</option>
                                <?php foreach ($wargaOptions as $wOpt): ?>
                                    <option value="<?= $wOpt['id'] ?>"><?= htmlspecialchars($wOpt['nama_lengkap']) ?> (<?= htmlspecialchars($wOpt['nik']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Status Awal Surat</label>
                            <select name="status" class="form-select form-select-sm">
                                <option value="menunggu_rt">Menunggu Ketua RT</option>
                                <option value="menunggu_rw">Menunggu Ketua RW</option>
                                <option value="menunggu_kelurahan" selected>Menunggu Pengesahan Kelurahan</option>
                                <option value="siap_diambil">Ambil Berkas (Menunggu Dipanggil)</option>
                                <option value="selesai">Selesai / Langsung Sah (QR)</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Jenis Surat Resmi</label>
                            <select name="jenis_surat_select" id="selectCreateJenisSurat" class="form-select form-select-sm" onchange="toggleCustomLetterInput(this.value)" required>
                                <?php foreach ($allowedLetterTypes as $type): ?>
                                    <option value="<?= htmlspecialchars($type) ?>"><?= htmlspecialchars($type) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12" id="wrapCreateCustomJenis" style="display: none;">
                            <label class="form-label small fw-bold">Nama Jenis Surat (Isi Sendiri)</label>
                            <input type="text" name="jenis_surat_custom" id="inputCreateCustomJenis" class="form-control form-control-sm" placeholder="Contoh: Surat Keterangan Usaha Mikro">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-bold">Keperluan / Keterangan Pengajuan</label>
                            <textarea name="keperluan" class="form-control form-control-sm" rows="3" placeholder="Jelaskan keperluan pengajuan surat..." required></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Tujuan Wilayah</label>
                            <select name="tujuan_wilayah" class="form-select form-select-sm">
                                <option value="ktp_asli" selected>Wilayah KTP Asli</option>
                                <option value="tempat_kos">Tempat Domisili / Kos</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm fw-bold">
                        <i class="fa-solid fa-save me-1"></i>Simpan Pengajuan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Edit Pengajuan Surat -->
<div class="modal fade" id="modalEditSurat" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-pen-to-square me-2"></i>Ubah Data Pengajuan Surat</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="surat.php">
                <input type="hidden" name="action" value="edit_surat">
                <input type="hidden" name="pengajuan_id" id="editSuratId">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-bold">Jenis Surat</label>
                            <input type="text" name="jenis_surat" id="editSuratJenis" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Status Berkas</label>
                            <select name="status" id="editSuratStatus" class="form-select form-select-sm">
                                <option value="menunggu_rt">Menunggu RT</option>
                                <option value="menunggu_rw">Menunggu RW</option>
                                <option value="menunggu_kelurahan">Menunggu Kelurahan</option>
                                <option value="siap_diambil">Ambil Berkas (Menunggu Dipanggil)</option>
                                <option value="selesai">Selesai (Resmi)</option>
                                <option value="ditolak_kelurahan">Ditolak Kelurahan</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Keperluan</label>
                            <textarea name="keperluan" id="editSuratKeperluan" class="form-control form-control-sm" rows="2" required></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Hari Kedatangan</label>
                            <input type="text" name="jadwal_hari" id="editSuratHari" class="form-control form-control-sm" placeholder="Senin">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Tanggal Kedatangan</label>
                            <input type="date" name="jadwal_tanggal" id="editSuratTanggal" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Waktu Kedatangan</label>
                            <input type="text" name="jadwal_waktu" id="editSuratWaktu" class="form-control form-control-sm" placeholder="09:00 - 11:30 WITA">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Loket Pelayanan (Untuk Antrean Jika Selesai)</label>
                            <select name="nomor_loket" id="editSuratLoket" class="form-select form-select-sm">
                                <option value="1">Loket 1 - Administrasi Kependudukan (KTP / KK)</option>
                                <option value="2" selected>Loket 2 - Surat Pengantar &amp; Rekomendasi</option>
                                <option value="3">Loket 3 - Pengaduan, Konsultasi &amp; Khusus</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Catatan Kelurahan</label>
                            <input type="text" name="catatan_kelurahan" id="editSuratCatatan" class="form-control form-control-sm">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-dark btn-sm fw-bold">
                        <i class="fa-solid fa-save me-1"></i>Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Hidden Rejection Form -->
<form id="formRejectSurat" method="POST" action="surat.php" style="display: none;">
    <input type="hidden" name="action" value="reject">
    <input type="hidden" name="pengajuan_id" id="rejectPengajuanId" value="">
    <input type="hidden" name="alasan_penolakan" id="rejectAlasan" value="">
</form>

<script>
function toggleCustomLetterInput(val) {
    var wrap = document.getElementById('wrapCreateCustomJenis');
    var input = document.getElementById('inputCreateCustomJenis');
    if (val.toLowerCase().includes('tambahkan sendiri')) {
        wrap.style.display = 'block';
        input.required = true;
    } else {
        wrap.style.display = 'none';
        input.required = false;
    }
}

function openEditSuratModal(data) {
    document.getElementById('editSuratId').value = data.id || '';
    document.getElementById('editSuratJenis').value = data.jenis_surat || '';
    document.getElementById('editSuratStatus').value = data.status || 'menunggu_kelurahan';
    document.getElementById('editSuratKeperluan').value = data.keperluan || '';
    document.getElementById('editSuratHari').value = data.jadwal_hari_kedatangan || '';
    document.getElementById('editSuratTanggal').value = data.jadwal_tanggal_kedatangan || '';
    document.getElementById('editSuratWaktu').value = data.jadwal_waktu_kedatangan || '';
    document.getElementById('editSuratCatatan').value = data.catatan_kelurahan || '';
    new bootstrap.Modal(document.getElementById('modalEditSurat')).show();
}

function showRejectPrompt(id) {
    const alasan = prompt("Masukkan alasan penolakan surat (Wajib diisi agar pemohon mengetahui):");
    if (alasan && alasan.trim().length > 0) {
        document.getElementById('rejectPengajuanId').value = id;
        document.getElementById('rejectAlasan').value = alasan.trim();
        document.getElementById('formRejectSurat').submit();
    }
}

<?php if ($selectedId > 0): ?>
window.addEventListener('DOMContentLoaded', () => {
    var targetModal = document.getElementById('modalDetail<?= $selectedId ?>');
    if (targetModal) {
        new bootstrap.Modal(targetModal).show();
    }
});
<?php endif; ?>
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
