<?php
$pageTitle = 'Dashboard Utama';
$pageHeading = 'Dashboard Monitoring & Pengesahan';
require_once __DIR__ . '/header.php';

// Fetch Statistics
$totalSurat = $pdo->query("SELECT COUNT(*) FROM pengajuan_surat")->fetchColumn();
$menungguKelurahan = $pdo->query("SELECT COUNT(*) FROM pengajuan_surat WHERE status IN ('menunggu_kelurahan', 'disetujui_rw', 'menunggu_kecamatan')")->fetchColumn();
$selesaiSurat = $pdo->query("SELECT COUNT(*) FROM pengajuan_surat WHERE status = 'selesai'")->fetchColumn();

$totalAntreanHariIni = $pdo->query("SELECT COUNT(*) FROM antrean_layanan WHERE tanggal = CURDATE()")->fetchColumn();
$antreanDipanggil = $pdo->query("SELECT COUNT(*) FROM antrean_layanan WHERE tanggal = CURDATE() AND status = 'dipanggil'")->fetchColumn();
$totalLaporan = $pdo->query("SELECT COUNT(*) FROM laporan_warga")->fetchColumn();
$totalWargaKK = $pdo->query("SELECT COUNT(*) FROM data_warga_kk")->fetchColumn();

// Fetch Latest Letters
$stmtRecent = $pdo->query("
    SELECT p.*, u.nama_lengkap, u.nik, rt.nomor_rt, rw.nomor_rw,
           COALESCE(NULLIF(k.nama, ''), 'Biringkanaya') AS nama_kecamatan,
           COALESCE(NULLIF(l.nama, ''), 'Laikang') AS nama_kelurahan
    FROM pengajuan_surat p
    LEFT JOIN users u ON p.user_id = u.id
    LEFT JOIN wilayah_rt rt ON u.rt_id = rt.id
    LEFT JOIN wilayah_rw rw ON u.rw_id = rw.id
    LEFT JOIN wilayah_kecamatan k ON u.kecamatan_id = k.id
    LEFT JOIN wilayah_kelurahan l ON u.kelurahan_id = l.id
    ORDER BY p.id DESC
    LIMIT 6
");
$recentLetters = $stmtRecent->fetchAll();

// Fetch Active Queues by Desk
$stmtLoket = $pdo->query("
    SELECT nomor_tiket, status, nomor_loket, layanan, sesi
    FROM antrean_layanan 
    WHERE tanggal = CURDATE() AND status = 'dipanggil'
    ORDER BY id DESC
");
$activeCalls = $stmtLoket->fetchAll();

$loket1Current = '-';
$loket2Current = '-';
$loket3Current = '-';

foreach ($activeCalls as $call) {
    if ($call['nomor_loket'] == '1' && $loket1Current === '-') $loket1Current = $call['nomor_tiket'];
    if ($call['nomor_loket'] == '2' && $loket2Current === '-') $loket2Current = $call['nomor_tiket'];
    if ($call['nomor_loket'] == '3' && $loket3Current === '-') $loket3Current = $call['nomor_tiket'];
}
?>

<!-- Admin / Petugas Wilayah Identity Banner -->
<div class="card-custom p-3 p-md-4 mb-4 border-0 shadow-sm text-white" style="background: linear-gradient(135deg, #1E3A8A 0%, #2563EB 100%);">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <span class="badge bg-white text-primary fw-bold">
                    <?= ($adminRole === 'admin') ? 'ADMINISTRATOR SISTEM' : 'PETUGAS KELURAHAN' ?>
                </span>
                <span class="badge bg-info text-dark fw-semibold">
                    <i class="fa-solid fa-location-dot me-1"></i><?= htmlspecialchars($adminKelurahan) ?> · <?= htmlspecialchars($adminKecamatan) ?>
                </span>
            </div>
            <h5 class="fw-bold mb-1">Selamat Datang, <?= htmlspecialchars($adminNama) ?></h5>
            <p class="mb-0 small text-white-50">
                Wilayah Tugas Resmi: <?= htmlspecialchars($adminKelurahan) ?>, <?= htmlspecialchars($adminKecamatan) ?>, <?= htmlspecialchars($adminKota) ?> · Database Kependudukan Terdaftar: <strong class="text-white"><?= $totalWargaKK ?> Jiwa</strong>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="surat.php" class="btn btn-light btn-sm fw-bold text-primary">
                <i class="fa-solid fa-plus me-1"></i>Kelola Surat
            </a>
            <a href="warga_kk.php" class="btn btn-outline-light btn-sm fw-semibold">
                <i class="fa-solid fa-address-card me-1"></i>Data Warga (KK)
            </a>
        </div>
    </div>
</div>

<!-- Statistics Overview Row -->
<div class="row g-3 mb-4">
    <!-- Card 1: Menunggu Kelurahan (High Priority) -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card-custom p-3 border-start border-4 border-warning h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Menunggu Pengesahan</div>
                    <div class="fs-3 fw-bold text-dark mt-1"><?= $menungguKelurahan ?></div>
                    <span class="badge bg-warning-subtle text-warning small mt-1">Persetujuan Kelurahan</span>
                </div>
                <div class="stat-icon-box bg-warning-subtle text-warning">
                    <i class="fa-solid fa-stamp"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 2: Total Surat Masuk -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card-custom p-3 border-start border-4 border-primary h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Total Pengajuan Surat</div>
                    <div class="fs-3 fw-bold text-dark mt-1"><?= $totalSurat ?></div>
                    <span class="badge bg-primary-subtle text-primary small mt-1"><?= $selesaiSurat ?> Telah Disahkan (QR)</span>
                </div>
                <div class="stat-icon-box bg-primary-subtle text-primary">
                    <i class="fa-solid fa-envelope-open-text"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 3: Antrean Hari Ini -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card-custom p-3 border-start border-4 border-info h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Antrean Hari Ini</div>
                    <div class="fs-3 fw-bold text-dark mt-1"><?= $totalAntreanHariIni ?></div>
                    <span class="badge bg-info-subtle text-info small mt-1"><?= $antreanDipanggil ?> Sedang Dilayani</span>
                </div>
                <div class="stat-icon-box bg-info-subtle text-info">
                    <i class="fa-solid fa-users-line"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 4: Pengaduan Warga -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card-custom p-3 border-start border-4 border-success h-100">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Laporan Warga</div>
                    <div class="fs-3 fw-bold text-dark mt-1"><?= $totalLaporan ?></div>
                    <span class="badge bg-success-subtle text-success small mt-1">Aspirasi &amp; Aduan</span>
                </div>
                <div class="stat-icon-box bg-success-subtle text-success">
                    <i class="fa-solid fa-bullhorn"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Queue Monitors & Action Shortcuts Row -->
<div class="row g-4 mb-4">
    <!-- Loket Monitor Live Cards -->
    <div class="col-12 col-lg-8">
        <div class="card-custom p-4 h-100">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h6 class="fw-bold mb-1"><i class="fa-solid fa-desktop text-primary me-2"></i>Status Loket Pelayanan <?= htmlspecialchars($adminKelurahan) ?></h6>
                    <small class="text-muted">Panggilan antrean aktif di ruang pelayanan kantor kelurahan</small>
                </div>
                <a href="antrean.php" class="btn btn-sm btn-outline-primary fw-semibold">
                    <i class="fa-solid fa-gear me-1"></i>Kelola Loket Antrean
                </a>
            </div>

            <div class="row g-3">
                <!-- Loket 1 -->
                <div class="col-md-4">
                    <div class="p-3 rounded-3 bg-light border text-center">
                        <span class="badge bg-primary px-3 py-1 mb-2">LOKET 1</span>
                        <div class="small text-muted fw-semibold">Administrasi Kependudukan</div>
                        <div class="fs-2 fw-bold text-primary my-2"><?= $loket1Current ?></div>
                        <span class="badge bg-<?= ($loket1Current !== '-') ? 'success' : 'secondary' ?>-subtle text-<?= ($loket1Current !== '-') ? 'success' : 'secondary' ?> small">
                            <?= ($loket1Current !== '-') ? 'Sedang Dilayani' : 'Menunggu Panggilan' ?>
                        </span>
                    </div>
                </div>

                <!-- Loket 2 -->
                <div class="col-md-4">
                    <div class="p-3 rounded-3 bg-light border text-center">
                        <span class="badge bg-primary px-3 py-1 mb-2">LOKET 2</span>
                        <div class="small text-muted fw-semibold">Surat Pengantar &amp; Rekomendasi</div>
                        <div class="fs-2 fw-bold text-success my-2"><?= $loket2Current ?></div>
                        <span class="badge bg-<?= ($loket2Current !== '-') ? 'success' : 'secondary' ?>-subtle text-<?= ($loket2Current !== '-') ? 'success' : 'secondary' ?> small">
                            <?= ($loket2Current !== '-') ? 'Sedang Dilayani' : 'Menunggu Panggilan' ?>
                        </span>
                    </div>
                </div>

                <!-- Loket 3 -->
                <div class="col-md-4">
                    <div class="p-3 rounded-3 bg-light border text-center">
                        <span class="badge bg-primary px-3 py-1 mb-2">LOKET 3</span>
                        <div class="small text-muted fw-semibold">Pengaduan &amp; Khusus</div>
                        <div class="fs-2 fw-bold text-warning my-2"><?= $loket3Current ?></div>
                        <span class="badge bg-<?= ($loket3Current !== '-') ? 'success' : 'secondary' ?>-subtle text-<?= ($loket3Current !== '-') ? 'success' : 'secondary' ?> small">
                            <?= ($loket3Current !== '-') ? 'Sedang Dilayani' : 'Menunggu Panggilan' ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Shortcuts Card -->
    <div class="col-12 col-lg-4">
        <div class="card-custom p-4 h-100">
            <h6 class="fw-bold mb-3"><i class="fa-solid fa-bolt text-warning me-2"></i>Aksi Cepat Petugas</h6>
            <div class="d-flex flex-column gap-2">
                <a href="surat.php?filter=menunggu_kelurahan" class="btn btn-light text-start p-3 border d-flex align-items-center">
                    <i class="fa-solid fa-file-signature text-warning fa-lg me-3"></i>
                    <div>
                        <div class="fw-semibold small text-dark">Sahkan &amp; Kelola Surat Masuk</div>
                        <div class="text-muted" style="font-size: 11px;">Tambah, edit, verifikasi &amp; terbitkan QR</div>
                    </div>
                </a>

                <a href="antrean.php" class="btn btn-light text-start p-3 border d-flex align-items-center">
                    <i class="fa-solid fa-bullhorn text-primary fa-lg me-3"></i>
                    <div>
                        <div class="fw-semibold small text-dark">Panggil &amp; Kelola Antrean</div>
                        <div class="text-muted" style="font-size: 11px;">Panggil, ubah sesi, atau tambah antrean</div>
                    </div>
                </a>

                <a href="laporan.php" class="btn btn-light text-start p-3 border d-flex align-items-center">
                    <i class="fa-solid fa-comments text-success fa-lg me-3"></i>
                    <div>
                        <div class="fw-semibold small text-dark">Tanggapi Laporan Warga</div>
                        <div class="text-muted" style="font-size: 11px;">Catat, ubah &amp; update status aduan</div>
                    </div>
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Recent Incoming Letters Table -->
<div class="card-custom p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h6 class="fw-bold mb-1"><i class="fa-solid fa-inbox text-primary me-2"></i>Pengajuan Surat Terbaru</h6>
            <small class="text-muted">Daftar permohonan surat masuk terbaru di <?= htmlspecialchars($adminKelurahan) ?></small>
        </div>
        <a href="surat.php" class="btn btn-sm btn-primary fw-semibold">
            Kelola Semua Surat <i class="fa-solid fa-arrow-right ms-1"></i>
        </a>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>No. Surat</th>
                    <th>Nama Pemohon</th>
                    <th>Jenis Surat</th>
                    <th>Wilayah RT/RW</th>
                    <th>Kelurahan</th>
                    <th>Kecamatan</th>
                    <th>Status Saat Ini</th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($recentLetters)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-4 text-muted">Belum ada pengajuan surat yang masuk.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentLetters as $row): ?>
                        <tr>
                            <td class="fw-bold text-dark"><?= htmlspecialchars($row['nomor_surat']) ?></td>
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($row['nama_lengkap'] ?? 'Warga') ?></div>
                                <div class="text-muted" style="font-size: 11px;">NIK: <?= htmlspecialchars($row['nik'] ?? '-') ?></div>
                            </td>
                            <td><?= htmlspecialchars($row['jenis_surat']) ?></td>
                            <td>RT <?= htmlspecialchars($row['nomor_rt'] ?? '01') ?> / RW <?= htmlspecialchars($row['nomor_rw'] ?? '03') ?></td>
                            <td><?= htmlspecialchars($row['nama_kelurahan'] ?? 'Laikang') ?></td>
                            <td><?= htmlspecialchars($row['nama_kecamatan'] ?? 'Biringkanaya') ?></td>
                            <td>
                                <?php
                                $status = $row['status'];
                                if ($status === 'menunggu_rt') {
                                    echo '<span class="badge bg-warning-subtle text-warning">Menunggu RT</span>';
                                } elseif ($status === 'menunggu_rw' || $status === 'disetujui_rt') {
                                    echo '<span class="badge bg-primary-subtle text-primary">Menunggu RW</span>';
                                } elseif ($status === 'menunggu_kelurahan' || $status === 'disetujui_rw' || $status === 'menunggu_kecamatan') {
                                    echo '<span class="badge bg-info-subtle text-info fw-bold">Menunggu Kelurahan</span>';
                                } elseif ($status === 'selesai') {
                                    echo '<span class="badge bg-success-subtle text-success">Selesai (Resmi)</span>';
                                } else {
                                    echo '<span class="badge bg-danger-subtle text-danger">' . htmlspecialchars($status) . '</span>';
                                }
                                ?>
                            </td>
                            <td class="text-center">
                                <a href="surat.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-primary">
                                    <i class="fa-solid fa-eye me-1"></i>Kelola
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
