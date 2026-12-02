<?php
$pageTitle = 'Manajemen Antrean Loket';
$pageHeading = 'Manajemen & Panggilan Antrean Loket Kelurahan';
require_once __DIR__ . '/header.php';

$msg = '';
$msgType = '';
$audioCallText = '';

// Handle Antrean Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $antreanId = (int)($_POST['antrean_id'] ?? 0);
    $loket = trim($_POST['nomor_loket'] ?? '1');

    if ($action === 'panggil' && $antreanId > 0) {
        $stmt = $pdo->prepare("UPDATE antrean_layanan SET status = 'dipanggil', nomor_loket = ? WHERE id = ?");
        $stmt->execute([$loket, $antreanId]);

        // Get details for audio speech synthesis
        $stmtA = $pdo->prepare("SELECT nomor_tiket FROM antrean_layanan WHERE id = ?");
        $stmtA->execute([$antreanId]);
        $nomor = $stmtA->fetchColumn();

        $audioCallText = "Nomor antrean $nomor, silakan menuju ke loket $loket.";
        $msg = "Nomor antrean $nomor berhasil dipanggil ke Loket $loket!";
        $msgType = 'success';

    } elseif ($action === 'selesai' && $antreanId > 0) {
        $stmt = $pdo->prepare("UPDATE antrean_layanan SET status = 'selesai' WHERE id = ?");
        $stmt->execute([$antreanId]);
        $msg = "Layanan antrean berhasil diselesaikan.";
        $msgType = 'info';

    } elseif ($action === 'batal' && $antreanId > 0) {
        $stmt = $pdo->prepare("UPDATE antrean_layanan SET status = 'batal' WHERE id = ?");
        $stmt->execute([$antreanId]);
        $msg = "Antrean telah dibatalkan.";
        $msgType = 'warning';

    } elseif ($action === 'tambah_manual') {
        $nama = trim($_POST['nama_warga'] ?? 'Warga Datang Langsung');
        $layanan = trim($_POST['layanan'] ?? 'Pelayanan Administrasi');
        $kategori = trim($_POST['kategori'] ?? 'A'); // A: Kependudukan, B: Surat, C: Pengaduan

        // Count today's tickets in this category
        $stmtCount = $pdo->query("SELECT COUNT(*) FROM antrean_layanan WHERE tanggal = CURDATE() AND nomor_tiket LIKE '{$kategori}-%'");
        $curCount = $stmtCount->fetchColumn();
        $nextNomor = $kategori . '-' . str_pad($curCount + 1, 3, '0', STR_PAD_LEFT);

        $stmtIns = $pdo->prepare("
            INSERT INTO antrean_layanan (user_id, nomor_tiket, tanggal, sesi, status, layanan, created_at)
            VALUES (1, ?, CURDATE(), '09.00 – 10.00 WITA', 'menunggu', ?, NOW())
        ");
        $stmtIns->execute([$nextNomor, $layanan . " (" . $nama . ")"]);

        $msg = "Nomor antrean manual $nextNomor berhasil dicetak!";
        $msgType = 'success';
    }
}

// Fetch Today's Queues
$stmtQueues = $pdo->query("
    SELECT a.*, u.nama_lengkap, u.nik, u.no_hp
    FROM antrean_layanan a
    LEFT JOIN users u ON a.user_id = u.id
    WHERE a.tanggal = CURDATE()
    ORDER BY 
        CASE 
            WHEN a.status = 'dipanggil' THEN 1
            WHEN a.status = 'menunggu' THEN 2
            WHEN a.status = 'selesai' THEN 3
            ELSE 4
        END,
        a.id ASC
");
$queues = $stmtQueues->fetchAll();

// Get Current Active Calls
$stmtCurrentCalls = $pdo->query("
    SELECT * FROM antrean_layanan WHERE tanggal = CURDATE() AND status = 'dipanggil' ORDER BY id DESC
");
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
    <!-- Loket 1 -->
    <div class="col-12 col-md-4">
        <div class="card-custom p-4 text-center border-top border-4 border-primary shadow-sm">
            <span class="badge bg-primary px-3 py-1 mb-2 fw-bold">LOKET 1</span>
            <div class="text-muted small fw-semibold">Administrasi Kependudukan (KTP / KK)</div>
            <div class="display-4 fw-bold text-primary my-2" id="boxLoket1"><?= $loket1Current ?></div>
            <div class="badge bg-success-subtle text-success small mb-3">Status: Pelayanan Aktif</div>

            <form method="POST" action="antrean.php" class="d-flex gap-2 justify-content-center">
                <input type="hidden" name="nomor_loket" value="1">
                <!-- Dropdown antrean menunggu -->
                <select name="antrean_id" class="form-select form-select-sm" style="max-width: 140px;" required>
                    <option value="">Pilih No...</option>
                    <?php foreach ($queues as $q): if ($q['status'] === 'menunggu'): ?>
                        <option value="<?= $q['id'] ?>"><?= $q['nomor_tiket'] ?></option>
                    <?php endif; endforeach; ?>
                </select>
                <button type="submit" name="action" value="panggil" class="btn btn-sm btn-primary fw-bold">
                    <i class="fa-solid fa-volume-high me-1"></i>Panggil
                </button>
            </form>
        </div>
    </div>

    <!-- Loket 2 -->
    <div class="col-12 col-md-4">
        <div class="card-custom p-4 text-center border-top border-4 border-success shadow-sm">
            <span class="badge bg-success px-3 py-1 mb-2 fw-bold">LOKET 2</span>
            <div class="text-muted small fw-semibold">Surat Pengantar &amp; Rekomendasi</div>
            <div class="display-4 fw-bold text-success my-2" id="boxLoket2"><?= $loket2Current ?></div>
            <div class="badge bg-success-subtle text-success small mb-3">Status: Pelayanan Aktif</div>

            <form method="POST" action="antrean.php" class="d-flex gap-2 justify-content-center">
                <input type="hidden" name="nomor_loket" value="2">
                <select name="antrean_id" class="form-select form-select-sm" style="max-width: 140px;" required>
                    <option value="">Pilih No...</option>
                    <?php foreach ($queues as $q): if ($q['status'] === 'menunggu'): ?>
                        <option value="<?= $q['id'] ?>"><?= $q['nomor_tiket'] ?></option>
                    <?php endif; endforeach; ?>
                </select>
                <button type="submit" name="action" value="panggil" class="btn btn-sm btn-success fw-bold">
                    <i class="fa-solid fa-volume-high me-1"></i>Panggil
                </button>
            </form>
        </div>
    </div>

    <!-- Loket 3 -->
    <div class="col-12 col-md-4">
        <div class="card-custom p-4 text-center border-top border-4 border-warning shadow-sm">
            <span class="badge bg-warning text-dark px-3 py-1 mb-2 fw-bold">LOKET 3</span>
            <div class="text-muted small fw-semibold">Pengaduan, Konsultasi &amp; Khusus</div>
            <div class="display-4 fw-bold text-warning my-2" id="boxLoket3"><?= $loket3Current ?></div>
            <div class="badge bg-info-subtle text-info small mb-3">Status: Pelayanan Aktif</div>

            <form method="POST" action="antrean.php" class="d-flex gap-2 justify-content-center">
                <input type="hidden" name="nomor_loket" value="3">
                <select name="antrean_id" class="form-select form-select-sm" style="max-width: 140px;" required>
                    <option value="">Pilih No...</option>
                    <?php foreach ($queues as $q): if ($q['status'] === 'menunggu'): ?>
                        <option value="<?= $q['id'] ?>"><?= $q['nomor_tiket'] ?></option>
                    <?php endif; endforeach; ?>
                </select>
                <button type="submit" name="action" value="panggil" class="btn btn-sm btn-warning text-dark fw-bold">
                    <i class="fa-solid fa-volume-high me-1"></i>Panggil
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Controls & Queue Table -->
<div class="card-custom p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h6 class="fw-bold mb-0">Daftar Nomor Antrean Hari Ini (<?= date('d M Y') ?>)</h6>
            <small class="text-muted">Total: <?= count($queues) ?> orang terdaftar di kantor Kelurahan Laikang</small>
        </div>

        <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#modalTambahManual">
            <i class="fa-solid fa-plus me-1"></i>Cetak Antrean Walk-In (Manual)
        </button>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>Nomor Antrean</th>
                    <th>Nama Warga</th>
                    <th>Jenis Layanan</th>
                    <th>Sesi / Estimasi Waktu</th>
                    <th>Loket</th>
                    <th>Status</th>
                    <th class="text-center">Aksi Petugas</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($queues)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted">Belum ada antrean terdaftar untuk hari ini.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($queues as $q): ?>
                        <tr class="<?= ($q['status'] === 'dipanggil') ? 'table-warning' : '' ?>">
                            <td class="fw-bold fs-6 text-primary"><?= htmlspecialchars($q['nomor_tiket']) ?></td>
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($q['nama_lengkap'] ?? 'Warga Walk-in') ?></div>
                                <div class="text-muted" style="font-size: 11px;">HP: <?= htmlspecialchars($q['no_hp'] ?? '-') ?></div>
                            </td>
                            <td><?= htmlspecialchars($q['layanan']) ?></td>
                            <td><?= htmlspecialchars($q['sesi']) ?></td>
                            <td>
                                <?= !empty($q['nomor_loket']) ? '<span class="badge bg-primary">Loket ' . $q['nomor_loket'] . '</span>' : '-' ?>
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
                                                <i class="fa-solid fa-bullhorn"></i> Panggil
                                            </button>
                                        </form>
                                    <?php elseif ($q['status'] === 'dipanggil'): ?>
                                        <form method="POST" action="antrean.php" class="d-inline">
                                            <input type="hidden" name="action" value="selesai">
                                            <input type="hidden" name="antrean_id" value="<?= $q['id'] ?>">
                                            <button type="submit" class="btn btn-success fw-semibold">
                                                <i class="fa-solid fa-check me-1"></i>Selesaikan
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($q['status'] !== 'selesai' && $q['status'] !== 'batal'): ?>
                                        <form method="POST" action="antrean.php" class="d-inline ms-1" onsubmit="return confirm('Batalkan nomor antrean ini?');">
                                            <input type="hidden" name="action" value="batal">
                                            <input type="hidden" name="antrean_id" value="<?= $q['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger" title="Batalkan">
                                                <i class="fa-solid fa-xmark"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah Antrean Manual (Walk-in) -->
<div class="modal fade" id="modalTambahManual" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold">Tambah Antrean Manual (Walk-in)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="antrean.php">
                <input type="hidden" name="action" value="tambah_manual">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Nama Warga Pemohon</label>
                        <input type="text" name="nama_warga" class="form-control" placeholder="Contoh: Ibu Fatimah" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Kategori Pelayanan</label>
                        <select name="kategori" class="form-select" required>
                            <option value="A">Kategori A - Administrasi Kependudukan (KTP/KK)</option>
                            <option value="B">Kategori B - Surat Pengantar &amp; Rekomendasi</option>
                            <option value="C">Kategori C - Pengaduan &amp; Layanan Khusus</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Jenis Layanan</label>
                        <input type="text" name="layanan" class="form-control" placeholder="Contoh: Pengurusan Surat Pengantar Nikah" required>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm fw-bold">
                        <i class="fa-solid fa-print me-1"></i>Cetak Nomor Antrean
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Audio Speech Synthesis for Calling -->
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
