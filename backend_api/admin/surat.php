<?php
$pageTitle = 'Monitoring Surat Masuk';
$pageHeading = 'Monitoring & Pengesahan Surat Masuk';
require_once __DIR__ . '/header.php';

$msg = '';
$msgType = '';

// Handle Approval / Rejection Action
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $pengajuanId = (int)($_POST['pengajuan_id'] ?? 0);
    $actorName = $adminNama ?? 'Drs. H. Mulyadi (Kelurahan)';

    if ($pengajuanId > 0) {
        if ($action === 'approve') {
            $jadwalHari = trim($_POST['jadwal_hari'] ?? 'Senin');
            $jadwalTanggal = trim($_POST['jadwal_tanggal'] ?? date('Y-m-d', strtotime('+1 day')));
            $jadwalWaktu = trim($_POST['jadwal_waktu'] ?? '09:00 - 11:30 WITA');
            $catatanKelurahan = trim($_POST['catatan_kelurahan'] ?? 'Harap membawa fotokopi Kartu Keluarga dan KTP asli saat pengambilan berkas fisik.');

            // Generate QR Token
            $qrToken = 'SIP-LK-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

            $stmt = $pdo->prepare("
                UPDATE pengajuan_surat 
                SET status = 'selesai', 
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

            // Add Audit Log
            $logStmt = $pdo->prepare("
                INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) 
                VALUES (?, 'APPROVED_KELURAHAN', ?, 'kelurahan', ?, NOW())
            ");
            $notes = "Surat resmi disahkan oleh Kelurahan Laikang. Jadwal kedatangan warga: $jadwalHari, $jadwalTanggal pukul $jadwalWaktu.";
            $logStmt->execute([$pengajuanId, $actorName, $notes]);

            // Tambahkan notifikasi ke pemohon
            $stmtUser = $pdo->prepare("SELECT user_id, jenis_surat FROM pengajuan_surat WHERE id = ?");
            $stmtUser->execute([$pengajuanId]);
            $suratData = $stmtUser->fetch();
            if ($suratData) {
                $notifStmt = $pdo->prepare("
                    INSERT INTO notifikasi (user_id, judul, pesan, tipe, data_id, is_read, created_at)
                    VALUES (?, 'Surat Telah Disahkan Kelurahan', ?, 'surat', ?, 0, NOW())
                ");
                $notifMsg = "Pengajuan {$suratData['jenis_surat']} telah disahkan. Anda dijadwalkan hadir ke Kantor Kelurahan pada hari {$jadwalHari}, {$jadwalTanggal} pukul {$jadwalWaktu}.";
                $notifStmt->execute([$suratData['user_id'], $notifMsg, $pengajuanId]);
            }

            $msg = "Surat berhasil disahkan secara resmi oleh Kelurahan Laikang! Jadwal kedatangan warga telah ditetapkan ($jadwalHari, $jadwalTanggal pukul $jadwalWaktu).";
            $msgType = 'success';

        } elseif ($action === 'reject') {
            $alasan = trim($_POST['alasan_penolakan'] ?? 'Persyaratan belum lengkap');

            $stmt = $pdo->prepare("
                UPDATE pengajuan_surat 
                SET status = 'ditolak_kelurahan', catatan_penolakan = ?, updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$alasan, $pengajuanId]);

            // Add Audit Log
            $logStmt = $pdo->prepare("
                INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) 
                VALUES (?, 'REJECTED_KELURAHAN', ?, 'kelurahan', ?, NOW())
            ");
            $logStmt->execute([$pengajuanId, $actorName, "Ditolak Kelurahan: " . $alasan]);

            $msg = "Surat pengajuan telah ditolak dengan catatan alasan tersimpan.";
            $msgType = 'warning';
        }
    }
}

// Filter
$filter = $_GET['filter'] ?? 'semua';
$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT p.*, u.nama_lengkap, u.nik, u.no_kk, u.tempat_lahir, u.tanggal_lahir, 
           u.agama, u.status_kawin, u.pekerjaan, u.alamat_ktp, u.alamat_domisili, u.foto_ktp,
           rt.nomor_rt, rw.nomor_rw
    FROM pengajuan_surat p
    LEFT JOIN users u ON p.user_id = u.id
    LEFT JOIN wilayah_rt rt ON u.rt_id = rt.id
    LEFT JOIN wilayah_rw rw ON u.rw_id = rw.id
    WHERE 1=1
";
$params = [];

if ($filter === 'menunggu_kelurahan') {
    $sql .= " AND p.status IN ('menunggu_kelurahan', 'disetujui_rw', 'menunggu_kecamatan')";
} elseif ($filter === 'menunggu_rt_rw') {
    $sql .= " AND p.status IN ('menunggu_rt', 'menunggu_rw', 'disetujui_rt')";
} elseif ($filter === 'selesai') {
    $sql .= " AND p.status = 'selesai'";
} elseif ($filter === 'ditolak') {
    $sql .= " AND p.status LIKE 'ditolak%'";
}

if (!empty($search)) {
    $sql .= " AND (p.nomor_surat LIKE ? OR u.nama_lengkap LIKE ? OR u.nik LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " ORDER BY p.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$letters = $stmt->fetchAll();

// Check if a specific letter detail modal should be opened
$selectedId = (int)($_GET['id'] ?? 0);
?>

<?php if (!empty($msg)): ?>
    <div class="alert alert-<?= $msgType ?> alert-dismissible fade show d-flex align-items-center mb-4" role="alert">
        <i class="fa-solid fa-circle-check me-2 fa-lg"></i>
        <div><?= htmlspecialchars($msg) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Filter & Search Toolbar -->
<div class="card-custom p-3 mb-4">
    <div class="row g-2 align-items-center justify-content-between">
        <div class="col-12 col-md-auto">
            <div class="btn-group" role="group">
                <a href="surat.php?filter=semua" class="btn btn-sm <?= ($filter === 'semua') ? 'btn-primary' : 'btn-outline-secondary' ?>">
                    Semua Surat
                </a>
                <a href="surat.php?filter=menunggu_kelurahan" class="btn btn-sm <?= ($filter === 'menunggu_kelurahan') ? 'btn-warning text-dark fw-bold' : 'btn-outline-warning text-dark' ?>">
                    <i class="fa-solid fa-stamp me-1"></i>Menunggu Kelurahan
                </a>
                <a href="surat.php?filter=menunggu_rt_rw" class="btn btn-sm <?= ($filter === 'menunggu_rt_rw') ? 'btn-secondary' : 'btn-outline-secondary' ?>">
                    Proses RT/RW
                </a>
                <a href="surat.php?filter=selesai" class="btn btn-sm <?= ($filter === 'selesai') ? 'btn-success' : 'btn-outline-success' ?>">
                    <i class="fa-solid fa-check me-1"></i>Selesai (Resmi)
                </a>
                <a href="surat.php?filter=ditolak" class="btn btn-sm <?= ($filter === 'ditolak') ? 'btn-danger' : 'btn-outline-danger' ?>">
                    Ditolak
                </a>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <form method="GET" action="surat.php" class="d-flex gap-2">
                <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
                <div class="input-group input-group-sm">
                    <input type="text" name="search" class="form-control" placeholder="Cari No. Surat / Pemohon / NIK..." value="<?= htmlspecialchars($search) ?>">
                    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Letters Table -->
<div class="card-custom p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0">Daftar Pengajuan Surat Masuk (<?= count($letters) ?> data)</h6>
        <small class="text-muted">Kelurahan Laikang · Kecamatan Biringkanaya</small>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>No. Surat</th>
                    <th>Nama Pemohon</th>
                    <th>Jenis Surat</th>
                    <th>Wilayah RT/RW</th>
                    <th>Tanggal Masuk</th>
                    <th>Status Berkas</th>
                    <th class="text-center">Aksi Kelurahan</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($letters)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted">Tidak ditemukan data pengajuan surat yang sesuai kriteria.</td>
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
                                <div class="text-muted small text-truncate" style="max-width: 200px;">Keperluan: <?= htmlspecialchars($row['keperluan']) ?></div>
                            </td>
                            <td>RT <?= htmlspecialchars($row['nomor_rt'] ?? '01') ?> / RW <?= htmlspecialchars($row['nomor_rw'] ?? '03') ?></td>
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
                                } elseif ($st === 'selesai') {
                                    echo '<span class="badge bg-success-subtle text-success"><i class="fa-solid fa-qrcode me-1"></i>Selesai (Resmi)</span>';
                                } else {
                                    echo '<span class="badge bg-danger-subtle text-danger">' . htmlspecialchars($st) . '</span>';
                                }
                                ?>
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalDetail<?= $row['id'] ?>">
                                        <i class="fa-solid fa-eye me-1"></i>Detail &amp; Berkas
                                    </button>
                                    <?php if ($st === 'selesai'): ?>
                                        <a href="cetak_surat.php?id=<?= $row['id'] ?>" target="_blank" class="btn btn-outline-success">
                                            <i class="fa-solid fa-print me-1"></i>Cetak PDF
                                        </a>
                                    <?php endif; ?>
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
                                            <small class="text-muted"><?= htmlspecialchars($row['jenis_surat']) ?> · Kelurahan Laikang</small>
                                        </div>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body p-4">
                                        <!-- Alur Persetujuan Stepper (RT -> RW -> Kelurahan) -->
                                        <div class="card p-3 mb-4 bg-light border-0">
                                            <div class="fw-bold small text-dark mb-2">Hierarki Alur Persetujuan Surat:</div>
                                            <div class="d-flex align-items-center justify-content-between text-center small">
                                                <div class="px-2">
                                                    <span class="badge bg-success rounded-pill px-2 py-1">✓ Tahap 1</span>
                                                    <div class="fw-semibold mt-1">Warga</div>
                                                    <div class="text-muted" style="font-size: 10px;">Diajukan</div>
                                                </div>
                                                <i class="fa-solid fa-arrow-right text-muted"></i>
                                                <div class="px-2">
                                                    <?php if (in_array($st, ['menunggu_rw', 'disetujui_rt', 'menunggu_kelurahan', 'disetujui_rw', 'selesai'])): ?>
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
                                                <i class="fa-solid fa-arrow-right text-muted"></i>
                                                <div class="px-2">
                                                    <?php if (in_array($st, ['menunggu_kelurahan', 'disetujui_rw', 'selesai'])): ?>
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
                                                <i class="fa-solid fa-arrow-right text-muted"></i>
                                                <div class="px-2">
                                                    <?php if ($st === 'selesai'): ?>
                                                        <span class="badge bg-success rounded-pill px-2 py-1">✓ Tahap 4</span>
                                                        <div class="fw-semibold mt-1">Kelurahan</div>
                                                        <div class="text-success" style="font-size: 10px;">Disahkan (QR)</div>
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
                                                <div class="fw-semibold text-dark"><?= htmlspecialchars($row['tempat_lahir'] ?? 'Makassar') ?>, <?= htmlspecialchars($row['tanggal_lahir'] ?? '12-05-1995') ?></div>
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
                                                <div class="fw-semibold text-dark"><?= htmlspecialchars($row['alamat_domisili'] ?? $row['alamat_ktp'] ?? 'Jl. Paccerakkang No. 12') ?> (RT <?= htmlspecialchars($row['nomor_rt'] ?? '01') ?> / RW <?= htmlspecialchars($row['nomor_rw'] ?? '03') ?>, Kelurahan Laikang)</div>
                                            </div>
                                        </div>

                                        <!-- Dokumen Pendukung & KTP Pemohon (Dapat Dilihat) -->
                                        <h6 class="fw-bold text-primary mb-3">Dokumen Pendukung &amp; Lampiran Pemohon</h6>
                                        <div class="row g-3 mb-4">
                                            <!-- Foto KTP Pemohon -->
                                            <div class="col-md-6">
                                                <div class="p-3 border rounded-3 bg-light text-center">
                                                    <div class="fw-semibold small text-dark mb-2">Kartu Tanda Penduduk (KTP) Pemohon</div>
                                                    <div class="preview-img-container mb-2">
                                                        <?php
                                                        $ktpPath = !empty($row['foto_ktp']) ? $row['foto_ktp'] : 'uploads/ktp/ktp_7371234567890123_1795494207.jpg';
                                                        if (strpos($ktpPath, 'uploads/') === false) $ktpPath = 'uploads/ktp/' . $ktpPath;
                                                        ?>
                                                        <img src="../<?= htmlspecialchars($ktpPath) ?>" alt="KTP Pemohon" class="img-fluid" onerror="this.src='https://via.placeholder.com/400x250?text=Dokumen+KTP+Terdaftar'">
                                                    </div>
                                                    <a href="../<?= htmlspecialchars($ktpPath) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                                        <i class="fa-solid fa-up-right-from-square me-1"></i>Buka KTP Penuh
                                                    </a>
                                                </div>
                                            </div>

                                            <!-- Dokumen Lampiran Pengajuan -->
                                            <div class="col-md-6">
                                                <div class="p-3 border rounded-3 bg-light text-center">
                                                    <div class="fw-semibold small text-dark mb-2">Berkas Pendukung / Lampiran Surat</div>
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
                                                    <small class="text-muted d-block fw-semibold">Tanda Tangan Ketua RT 01</small>
                                                    <?php if (!empty($row['tanda_tangan_rt'])): ?>
                                                        <img src="../<?= htmlspecialchars($row['tanda_tangan_rt']) ?>" alt="TTD RT" style="max-height: 80px;" class="my-2">
                                                    <?php else: ?>
                                                        <div class="py-3 text-muted small fst-italic">Disetujui secara digital</div>
                                                    <?php endif; ?>
                                                    <div class="fw-bold small text-dark">DAHLIA</div>
                                                </div>
                                            </div>

                                            <div class="col-md-6 text-center">
                                                <div class="p-2 border rounded-3 bg-light">
                                                    <small class="text-muted d-block fw-semibold">Tanda Tangan Ketua RW 03</small>
                                                    <?php if (!empty($row['tanda_tangan_rw'])): ?>
                                                        <img src="../<?= htmlspecialchars($row['tanda_tangan_rw']) ?>" alt="TTD RW" style="max-height: 80px;" class="my-2">
                                                    <?php else: ?>
                                                        <div class="py-3 text-muted small fst-italic">Disetujui secara digital</div>
                                                    <?php endif; ?>
                                                    <div class="fw-bold small text-dark">IR. MUH TAMRIN</div>
                                                </div>
                                            </div>
                                        </div>

                                        <?php if ($st === 'selesai'): ?>
                                            <div class="alert alert-success d-flex align-items-center mb-3">
                                                <i class="fa-solid fa-circle-check fa-2x me-3"></i>
                                                <div class="flex-grow-1">
                                                    <div class="fw-bold">Surat Telah Sah &amp; Diterbitkan QR Code</div>
                                                    <small>Token Keaslian: <strong><?= htmlspecialchars($row['qr_code_token']) ?></strong></small>
                                                </div>
                                            </div>

                                            <?php if (!empty($row['jadwal_hari_kedatangan']) || !empty($row['jadwal_waktu_kedatangan'])): ?>
                                                <div class="card border-primary-subtle bg-primary-subtle p-3 mb-0">
                                                    <div class="d-flex align-items-center mb-2">
                                                        <i class="fa-solid fa-calendar-check text-primary me-2 fa-lg"></i>
                                                        <h6 class="fw-bold text-primary mb-0">Jadwal Kedatangan Warga ke Kantor Kelurahan:</h6>
                                                    </div>
                                                    <div class="row g-2 small text-dark">
                                                        <div class="col-sm-6">
                                                            <strong>Hari/Tanggal:</strong> <?= htmlspecialchars($row['jadwal_hari_kedatangan'] ?? '-') ?>, <?= htmlspecialchars($row['jadwal_tanggal_kedatangan'] ?? '-') ?>
                                                        </div>
                                                        <div class="col-sm-6">
                                                            <strong>Waktu / Sesi:</strong> <?= htmlspecialchars($row['jadwal_waktu_kedatangan'] ?? '-') ?>
                                                        </div>
                                                        <?php if (!empty($row['catatan_kelurahan'])): ?>
                                                            <div class="col-12 mt-1">
                                                                <strong>Catatan:</strong> <?= htmlspecialchars($row['catatan_kelurahan']) ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>

                                    <div class="modal-footer bg-light justify-content-between">
                                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>

                                        <div class="d-flex gap-2">
                                            <?php if (in_array($st, ['menunggu_kelurahan', 'disetujui_rw', 'menunggu_kecamatan'])): ?>
                                                <!-- Tolak Form -->
                                                <button type="button" class="btn btn-danger btn-sm" onclick="showRejectPrompt(<?= $row['id'] ?>)">
                                                    <i class="fa-solid fa-xmark me-1"></i>Tolak Surat
                                                </button>

                                                <!-- Sahkan Form dengan Penentuan Jadwal Kedatangan -->
                                                <button type="button" class="btn btn-primary btn-sm fw-bold" data-bs-toggle="collapse" data-bs-target="#collapseJadwal_<?= $row['id'] ?>">
                                                    <i class="fa-solid fa-stamp me-1"></i>Sahkan &amp; Jadwalkan Warga
                                                </button>
                                            <?php endif; ?>

                                            <?php if ($st === 'selesai'): ?>
                                                <a href="cetak_surat.php?id=<?= $row['id'] ?>" target="_blank" class="btn btn-success btn-sm fw-bold">
                                                    <i class="fa-solid fa-print me-1"></i>Cetak Surat Resmi (PDF/A4)
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <?php if (in_array($st, ['menunggu_kelurahan', 'disetujui_rw', 'menunggu_kecamatan'])): ?>
                                        <!-- Form Penentuan Jadwal Pengambilan Berkas -->
                                        <div class="collapse border-top p-3 bg-light" id="collapseJadwal_<?= $row['id'] ?>">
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
                                                        <input type="date" name="jadwal_tanggal" class="form-select form-select-sm" value="<?= date('Y-m-d', strtotime('+1 day')) ?>" required>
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

                                                <div class="mb-3">
                                                    <label class="form-label small fw-bold">Catatan Pengambilan Berkas</label>
                                                    <input type="text" name="catatan_kelurahan" class="form-control form-control-sm" value="Harap membawa berkas asli &amp; fotokopi KK/KTP untuk pengambilan fisik." required>
                                                </div>

                                                <div class="d-flex justify-content-end gap-2">
                                                    <button type="button" class="btn btn-sm btn-secondary" data-bs-toggle="collapse" data-bs-target="#collapseJadwal_<?= $row['id'] ?>">Batal</button>
                                                    <button type="submit" class="btn btn-sm btn-success fw-bold">
                                                        <i class="fa-solid fa-check me-1"></i>Konfirmasi Sahkan &amp; Kirim Jadwal
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Hidden Rejection Form -->
<form id="formRejectSurat" method="POST" action="surat.php" style="display: none;">
    <input type="hidden" name="action" value="reject">
    <input type="hidden" name="pengajuan_id" id="rejectPengajuanId" value="">
    <input type="hidden" name="alasan_penolakan" id="rejectAlasan" value="">
</form>

<script>
function showRejectPrompt(id) {
    const alasan = prompt("Masukkan alasan penolakan surat (Wajib diisi agar pemohon mengetahui):");
    if (alasan && alasan.trim().length > 0) {
        document.getElementById('rejectPengajuanId').value = id;
        document.getElementById('rejectAlasan').value = alasan.trim();
        document.getElementById('formRejectSurat').submit();
    }
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
