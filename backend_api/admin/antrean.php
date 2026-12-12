<?php
$pageTitle = 'Manajemen Antrean Loket';
$pageHeading = 'Manajemen & Panggilan Antrean Loket Kelurahan';
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../relocation_helper.php';
ensureAntreanUniqueIndex($pdo);

$msg = '';
$msgType = '';
$audioCallText = '';

// Handle Antrean Actions (Create, Call, Complete, Cancel, Edit, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $antreanId = (int)($_POST['antrean_id'] ?? 0);
    $loket = trim($_POST['nomor_loket'] ?? '1');

    if ($action === 'panggil' && $antreanId > 0) {
        $stmt = $pdo->prepare("UPDATE antrean_layanan SET status = 'dipanggil', nomor_loket = ? WHERE id = ?");
        $stmt->execute([$loket, $antreanId]);

        $stmtA = $pdo->prepare("SELECT nomor_tiket, user_id, layanan FROM antrean_layanan WHERE id = ?");
        $stmtA->execute([$antreanId]);
        $rowA = $stmtA->fetch();
        $nomor = $rowA['nomor_tiket'] ?? '';

        if ($rowA && !empty($rowA['user_id'])) {
            createInAppNotification($pdo, (int)$rowA['user_id'], "📢 Panggilan Antrean {$nomor}", "Nomor antrean Anda {$nomor} dipanggil ke Loket {$loket} ({$rowA['layanan']}). Silakan menuju loket.", 'antrean', $antreanId);
        }

        $audioCallText = "Nomor antrean $nomor, silakan menuju ke loket $loket.";
        $msg = "Nomor antrean $nomor berhasil dipanggil ke Loket $loket!";
        $msgType = 'success';
    } elseif ($action === 'selesai' && $antreanId > 0) {
        $stmt = $pdo->prepare("UPDATE antrean_layanan SET status = 'selesai' WHERE id = ?");
        $stmt->execute([$antreanId]);

        $stmtA = $pdo->prepare("SELECT nomor_tiket, user_id, layanan FROM antrean_layanan WHERE id = ?");
        $stmtA->execute([$antreanId]);
        $rowA = $stmtA->fetch();
        if ($rowA && !empty($rowA['user_id'])) {
            createInAppNotification($pdo, (int)$rowA['user_id'], "✅ Layanan Antrean Selesai", "Pelayanan untuk nomor antrean {$rowA['nomor_tiket']} telah selesai.", 'antrean', $antreanId);

            // Jika antrean terhubung dengan pengajuan_surat (siap_diambil), ubah status surat menjadi selesai
            if (!empty($rowA['layanan']) && preg_match('/\(([A-Z0-9\-]+)\)/', $rowA['layanan'], $m)) {
                $nomorSuratRef = $m[1];
                $updSurat = $pdo->prepare("UPDATE pengajuan_surat SET status = 'selesai', tanggal_selesai = COALESCE(tanggal_selesai, NOW()), updated_at = NOW() WHERE nomor_surat = ? AND status = 'siap_diambil'");
                $updSurat->execute([$nomorSuratRef]);
            }
        }

        $msg = "Layanan antrean berhasil diselesaikan.";
        $msgType = 'info';
    } elseif ($action === 'batal' && $antreanId > 0) {
        $stmt = $pdo->prepare("UPDATE antrean_layanan SET status = 'batal' WHERE id = ?");
        $stmt->execute([$antreanId]);
        $msg = "Antrean telah dibatalkan.";
        $msgType = 'warning';
    } elseif ($action === 'tambah_manual') {
        $userId = (int)($_POST['user_id'] ?? 1);
        $nama = trim($_POST['nama_warga'] ?? '');
        $layanan = trim($_POST['layanan'] ?? 'Pelayanan Administrasi');
        $kategori = trim($_POST['kategori'] ?? 'A');
        $tanggal = trim($_POST['tanggal'] ?? date('Y-m-d'));
        $sesi = trim($_POST['sesi'] ?? '09.00 – 10.00 WITA');

        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM antrean_layanan WHERE tanggal = ? AND nomor_tiket LIKE ?");
        $stmtCount->execute([$tanggal, $kategori . '-%']);
        $curCount = (int)$stmtCount->fetchColumn();
        $nextNomor = $kategori . '-' . str_pad($curCount + 1, 3, '0', STR_PAD_LEFT);
        while (true) {
            $chk = $pdo->prepare("SELECT id FROM antrean_layanan WHERE tanggal = ? AND nomor_tiket = ?");
            $chk->execute([$tanggal, $nextNomor]);
            if (!$chk->fetch()) break;
            $curCount++;
            $nextNomor = $kategori . '-' . str_pad($curCount + 1, 3, '0', STR_PAD_LEFT);
        }

        $layananLabel = !empty($nama) ? ($layanan . " (" . $nama . ")") : $layanan;
        $stmtIns = $pdo->prepare("
            INSERT INTO antrean_layanan (user_id, nomor_tiket, tanggal, sesi, status, layanan, created_at)
            VALUES (?, ?, ?, ?, 'menunggu', ?, NOW())
        ");
        $stmtIns->execute([$userId > 0 ? $userId : 1, $nextNomor, $tanggal, $sesi, $layananLabel]);
        $newId = (int)$pdo->lastInsertId();

        if ($userId > 0) {
            createInAppNotification($pdo, $userId, "🎫 Tiket Antrean {$nextNomor}", "Nomor antrean {$nextNomor} ({$layanan}) telah dibuat untuk tanggal {$tanggal} sesi {$sesi}.", 'antrean', $newId);
        }

        $msg = "Nomor antrean $nextNomor berhasil ditambahkan!";
        $msgType = 'success';
    } elseif ($action === 'edit_antrean' && $antreanId > 0) {
        $layanan = trim($_POST['layanan'] ?? '');
        $tanggal = trim($_POST['tanggal'] ?? date('Y-m-d'));
        $sesi = trim($_POST['sesi'] ?? '');
        $nomorLoket = trim($_POST['nomor_loket'] ?? '');
        $status = trim($_POST['status'] ?? 'menunggu');

        $stmtUpd = $pdo->prepare("
            UPDATE antrean_layanan SET layanan = ?, tanggal = ?, sesi = ?, nomor_loket = ?, status = ?
            WHERE id = ?
        ");
        $stmtUpd->execute([$layanan, $tanggal, $sesi, $nomorLoket ?: null, $status, $antreanId]);

        $msg = "Data antrean berhasil diperbarui!";
        $msgType = 'success';
    } elseif ($action === 'delete_antrean' && $antreanId > 0) {
        $pdo->prepare("DELETE FROM antrean_layanan WHERE id = ?")->execute([$antreanId]);
        $msg = "Data antrean berhasil dihapus.";
        $msgType = 'warning';
    }
}

$wargaOptions = $pdo->query("SELECT id, nama_lengkap, nik FROM users WHERE role = 'warga' ORDER BY nama_lengkap ASC")->fetchAll();

// Filter
$dateFilter = $_GET['tanggal'] ?? date('Y-m-d');
$showAllDates = (($_GET['semua'] ?? '') === '1');
$search = trim($_GET['search'] ?? '');

$sqlQueues = "
    SELECT a.*, u.nama_lengkap, u.nik, u.no_hp,
           COALESCE(NULLIF(k.nama, ''), 'Biringkanaya') AS nama_kecamatan,
           COALESCE(NULLIF(l.nama, ''), 'Laikang') AS nama_kelurahan
    FROM antrean_layanan a
    LEFT JOIN users u ON a.user_id = u.id
    LEFT JOIN wilayah_kecamatan k ON u.kecamatan_id = k.id
    LEFT JOIN wilayah_kelurahan l ON u.kelurahan_id = l.id
    WHERE 1=1
";
$params = [];

if (!$showAllDates && !empty($dateFilter)) {
    $sqlQueues .= " AND a.tanggal = ?";
    $params[] = $dateFilter;
}
if (!empty($search)) {
    $sqlQueues .= " AND (a.nomor_tiket LIKE ? OR a.layanan LIKE ? OR u.nama_lengkap LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sqlQueues .= " ORDER BY a.tanggal DESC,
        CASE 
            WHEN a.status = 'dipanggil' THEN 1
            WHEN a.status = 'menunggu' THEN 2
            WHEN a.status = 'selesai' THEN 3
            ELSE 4
        END,
        a.id ASC";

$stmtQueues = $pdo->prepare($sqlQueues);
$stmtQueues->execute($params);
$queues = $stmtQueues->fetchAll();

// Today's active waiting queues for loket boards
$waitingQueues = $pdo->query("SELECT id, nomor_tiket FROM antrean_layanan WHERE status = 'menunggu' ORDER BY tanggal DESC, id ASC")->fetchAll();
$stmtCurrentCalls = $pdo->query("SELECT * FROM antrean_layanan WHERE status = 'dipanggil' ORDER BY id DESC");
$currentCalls = $stmtCurrentCalls->fetchAll();

$loket1Current = '-';
$loket2Current = '-';
$loket3Current = '-';
foreach ($currentCalls as $call) {
    if ($call['nomor_loket'] == '1' && $loket1Current === '-') $loket1Current = $call['nomor_tiket'];
    if ($call['nomor_loket'] == '2' && $loket2Current === '-') $loket2Current = $call['nomor_tiket'];
    if ($call['nomor_loket'] == '3' && $loket3Current === '-') $loket3Current = $call['nomor_tiket'];
}
?>

<?php if (!empty($msg)): ?>
    <div class="alert alert-<?= $msgType ?> alert-dismissible fade show d-flex align-items-center mb-4" role="alert">
        <i class="fa-solid fa-circle-info me-2 fa-lg"></i>
        <div><?= htmlspecialchars($msg) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Loket Boards Display -->
<div class="row g-3 mb-4">
    <?php
    $loketConfigs = [
        1 => ['color' => 'primary', 'title' => 'Administrasi Kependudukan (KTP / KK)', 'current' => $loket1Current, 'badge' => 'success', 'status' => 'Status: Pelayanan Aktif'],
        2 => ['color' => 'success', 'title' => 'Surat Pengantar & Rekomendasi', 'current' => $loket2Current, 'badge' => 'success', 'status' => 'Status: Pelayanan Aktif'],
        3 => ['color' => 'warning', 'title' => 'Pengaduan, Konsultasi & Khusus', 'current' => $loket3Current, 'badge' => 'info', 'status' => 'Status: Pelayanan Aktif'],
    ];
    foreach ($loketConfigs as $num => $cfg): ?>
        <div class="col-12 col-md-4">
            <div class="card-custom p-4 text-center border-top border-4 border-<?= $cfg['color'] ?> shadow-sm h-100">
                <span class="badge bg-<?= $cfg['color'] ?> <?= ($num === 3) ? 'text-dark' : '' ?> px-3 py-1 mb-2 fw-bold">LOKET <?= $num ?></span>
                <div class="text-muted small fw-semibold"><?= $cfg['title'] ?></div>
                <div class="display-4 fw-bold text-<?= $cfg['color'] ?> my-2"><?= $cfg['current'] ?></div>
                <div class="badge bg-<?= $cfg['badge'] ?>-subtle text-<?= $cfg['badge'] ?> small mb-3"><?= $cfg['status'] ?></div>

                <form method="POST" action="antrean.php" class="d-flex gap-2 justify-content-center">
                    <input type="hidden" name="nomor_loket" value="<?= $num ?>">
                    <select name="antrean_id" class="form-select form-select-sm" style="max-width: 140px;" required>
                        <option value="">Pilih No...</option>
                        <?php foreach ($waitingQueues as $wq): ?>
                            <option value="<?= $wq['id'] ?>"><?= htmlspecialchars($wq['nomor_tiket']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" name="action" value="panggil" class="btn btn-sm btn-<?= $cfg['color'] ?> <?= ($num === 3) ? 'text-dark' : '' ?> fw-bold">
                        <i class="fa-solid fa-volume-high me-1"></i>Panggil
                    </button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Controls & Queue Table -->
<div class="card-custom p-4">
    <div class="row g-2 align-items-center justify-content-between mb-3">
        <div class="col-12 col-lg-auto">
            <h6 class="fw-bold mb-0">Daftar Nomor Antrean (<?= count($queues) ?> Data)</h6>
            <small class="text-muted"><?= htmlspecialchars($adminKelurahan) ?> · <?= htmlspecialchars($adminKecamatan) ?></small>
        </div>

        <div class="col-12 col-lg-auto d-flex flex-wrap gap-2">
            <form method="GET" action="antrean.php" class="d-flex flex-wrap gap-2">
                <input type="date" name="tanggal" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($dateFilter) ?>">
                <input type="text" name="search" class="form-control form-control-sm" style="width: 180px;" placeholder="Cari tiket / warga..." value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
                <a href="antrean.php?semua=1" class="btn btn-outline-secondary btn-sm <?= $showAllDates ? 'active' : '' ?>">Semua Tanggal</a>
            </form>
            <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#modalTambahManual">
                <i class="fa-solid fa-plus me-1"></i>Tambah Antrean
            </button>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>No. Tiket</th>
                    <th>Nama Warga</th>
                    <th>Kelurahan</th>
                    <th>Kecamatan</th>
                    <th>Jenis Layanan</th>
                    <th>Tanggal &amp; Sesi</th>
                    <th>Loket</th>
                    <th>Status</th>
                    <th class="text-center">Aksi (CRUD)</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($queues)): ?>
                    <tr>
                        <td colspan="9" class="text-center py-4 text-muted">Belum ada antrean pada filter tanggal ini. Klik "Semua Tanggal" atau tambah antrean baru.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($queues as $q): ?>
                        <tr class="<?= ($q['status'] === 'dipanggil') ? 'table-warning' : '' ?>">
                            <td class="fw-bold fs-6 text-primary"><?= htmlspecialchars($q['nomor_tiket']) ?></td>
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($q['nama_lengkap'] ?? 'Warga Walk-in') ?></div>
                                <div class="text-muted" style="font-size: 11px;">HP: <?= htmlspecialchars($q['no_hp'] ?? '-') ?></div>
                            </td>
                            <td><?= htmlspecialchars($q['nama_kelurahan'] ?? 'Laikang') ?></td>
                            <td><?= htmlspecialchars($q['nama_kecamatan'] ?? 'Biringkanaya') ?></td>
                            <td><?= htmlspecialchars($q['layanan']) ?></td>
                            <td>
                                <div><?= htmlspecialchars($q['tanggal']) ?></div>
                                <small class="text-muted"><?= htmlspecialchars($q['sesi']) ?></small>
                            </td>
                            <td>
                                <?= !empty($q['nomor_loket']) ? '<span class="badge bg-primary">Loket ' . htmlspecialchars($q['nomor_loket']) . '</span>' : '-' ?>
                            </td>
                            <td>
                                <?php
                                if ($q['status'] === 'menunggu') {
                                    echo '<span class="badge bg-warning-subtle text-warning"><i class="fa-solid fa-clock me-1"></i>Menunggu</span>';
                                } elseif ($q['status'] === 'dipanggil') {
                                    echo '<span class="badge bg-primary-subtle text-primary fw-bold"><i class="fa-solid fa-volume-high me-1"></i>Sedang Dilayani</span>';
                                } elseif ($q['status'] === 'selesai') {
                                    echo '<span class="badge bg-success-subtle text-success"><i class="fa-solid fa-check me-1"></i>Selesai</span>';
                                } else {
                                    echo '<span class="badge bg-danger-subtle text-danger">Batal</span>';
                                }
                                ?>
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <?php if ($q['status'] === 'menunggu'): ?>
                                        <form method="POST" action="antrean.php" class="d-inline">
                                            <input type="hidden" name="action" value="panggil">
                                            <input type="hidden" name="antrean_id" value="<?= $q['id'] ?>">
                                            <input type="hidden" name="nomor_loket" value="1">
                                            <button type="submit" class="btn btn-outline-primary" title="Panggil ke Loket 1">
                                                <i class="fa-solid fa-bullhorn"></i>
                                            </button>
                                        </form>
                                    <?php elseif ($q['status'] === 'dipanggil'): ?>
                                        <form method="POST" action="antrean.php" class="d-inline">
                                            <input type="hidden" name="action" value="selesai">
                                            <input type="hidden" name="antrean_id" value="<?= $q['id'] ?>">
                                            <button type="submit" class="btn btn-success" title="Selesaikan">
                                                <i class="fa-solid fa-check"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <button type="button" class="btn btn-outline-secondary"
                                            onclick='openEditAntreanModal(<?= json_encode($q, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
                                            title="Ubah Antrean">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </button>

                                    <?php if ($q['status'] !== 'selesai' && $q['status'] !== 'batal'): ?>
                                        <form method="POST" action="antrean.php" class="d-inline" onsubmit="return confirm('Batalkan nomor antrean ini?');">
                                            <input type="hidden" name="action" value="batal">
                                            <input type="hidden" name="antrean_id" value="<?= $q['id'] ?>">
                                            <button type="submit" class="btn btn-outline-warning" title="Batalkan">
                                                <i class="fa-solid fa-ban"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="POST" action="antrean.php" class="d-inline" onsubmit="return confirm('Hapus data antrean <?= htmlspecialchars($q['nomor_tiket']) ?> secara permanen?');">
                                        <input type="hidden" name="action" value="delete_antrean">
                                        <input type="hidden" name="antrean_id" value="<?= $q['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger" title="Hapus">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah Antrean -->
<div class="modal fade" id="modalTambahManual" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-ticket me-2"></i>Tambah Antrean Loket</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="antrean.php">
                <input type="hidden" name="action" value="tambah_manual">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Akun Warga (Opsional untuk notifikasi HP)</label>
                        <select name="user_id" class="form-select form-select-sm">
                            <?php foreach ($wargaOptions as $wOpt): ?>
                                <option value="<?= $wOpt['id'] ?>"><?= htmlspecialchars($wOpt['nama_lengkap']) ?> (<?= htmlspecialchars($wOpt['nik']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Nama Warga Walk-in (Opsional jika berbeda)</label>
                        <input type="text" name="nama_warga" class="form-control form-control-sm" placeholder="Contoh: Ibu Fatimah">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Tanggal Kunjungan</label>
                            <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Sesi Waktu</label>
                            <select name="sesi" class="form-select form-select-sm">
                                <option value="08.30 – 09.00 WITA">08.30 – 09.00 WITA</option>
                                <option value="09.00 – 10.00 WITA" selected>09.00 – 10.00 WITA</option>
                                <option value="10.00 – 11.30 WITA">10.00 – 11.30 WITA</option>
                                <option value="13.30 – 15.00 WITA">13.30 – 15.00 WITA</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Kategori Pelayanan</label>
                        <select name="kategori" class="form-select form-select-sm" required>
                            <option value="A">Kategori A - Administrasi Kependudukan (KTP/KK)</option>
                            <option value="B">Kategori B - Surat Pengantar &amp; Rekomendasi</option>
                            <option value="C">Kategori C - Pengaduan &amp; Layanan Khusus</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Jenis Layanan</label>
                        <input type="text" name="layanan" class="form-control form-control-sm" placeholder="Contoh: Pengurusan Surat Pengantar Nikah" required>
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm fw-bold">
                        <i class="fa-solid fa-print me-1"></i>Simpan &amp; Cetak Antrean
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Edit Antrean -->
<div class="modal fade" id="modalEditAntrean" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-pen-to-square me-2"></i>Ubah Data Antrean</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="antrean.php">
                <input type="hidden" name="action" value="edit_antrean">
                <input type="hidden" name="antrean_id" id="editAntreanId">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Jenis Layanan</label>
                        <input type="text" name="layanan" id="editAntreanLayanan" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Tanggal</label>
                            <input type="date" name="tanggal" id="editAntreanTanggal" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Sesi</label>
                            <input type="text" name="sesi" id="editAntreanSesi" class="form-control form-control-sm" required>
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Loket</label>
                            <select name="nomor_loket" id="editAntreanLoket" class="form-select form-select-sm">
                                <option value="">Belum Ditentukan</option>
                                <option value="1">Loket 1</option>
                                <option value="2">Loket 2</option>
                                <option value="3">Loket 3</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Status</label>
                            <select name="status" id="editAntreanStatus" class="form-select form-select-sm">
                                <option value="menunggu">Menunggu</option>
                                <option value="dipanggil">Sedang Dilayani</option>
                                <option value="selesai">Selesai</option>
                                <option value="batal">Batal</option>
                            </select>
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

<script>
function openEditAntreanModal(data) {
    document.getElementById('editAntreanId').value = data.id || '';
    document.getElementById('editAntreanLayanan').value = data.layanan || '';
    document.getElementById('editAntreanTanggal').value = data.tanggal || '';
    document.getElementById('editAntreanSesi').value = data.sesi || '';
    document.getElementById('editAntreanLoket').value = data.nomor_loket || '';
    document.getElementById('editAntreanStatus').value = data.status || 'menunggu';
    new bootstrap.Modal(document.getElementById('modalEditAntrean')).show();
}
</script>

<?php if (!empty($audioCallText)): ?>
<script>
window.addEventListener('DOMContentLoaded', () => {
    if ('speechSynthesis' in window) {
        const text = <?= json_encode($audioCallText) ?>;
        const utterance = new SpeechSynthesisUtterance(text);
        utterance.lang = 'id-ID';
        utterance.rate = 0.9;
        window.speechSynthesis.speak(utterance);
    }
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/footer.php'; ?>
