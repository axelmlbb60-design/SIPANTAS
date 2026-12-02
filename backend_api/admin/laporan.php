<?php
$pageTitle = 'Laporan Pengaduan Warga';
$pageHeading = 'Monitoring Laporan & Pengaduan Warga';
require_once __DIR__ . '/header.php';

$msg = '';
$msgType = '';

// Handle CRUD & Status Update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'quick_status';
    $laporanId = (int)($_POST['laporan_id'] ?? 0);

    if ($action === 'add_laporan') {
        $userId = (int)($_POST['user_id'] ?? 1);
        $judul = trim($_POST['judul'] ?? '');
        $kategori = trim($_POST['kategori'] ?? 'lainnya');
        $lokasi = trim($_POST['lokasi'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');
        $status = trim($_POST['status'] ?? 'menunggu');

        if (empty($judul) || empty($lokasi) || empty($deskripsi)) {
            $msg = "Judul, lokasi, dan deskripsi laporan wajib diisi!";
            $msgType = 'danger';
        } else {
            $stmtIns = $pdo->prepare("
                INSERT INTO laporan_warga (user_id, judul, deskripsi, kategori, lokasi, status, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
            ");
            $stmtIns->execute([$userId > 0 ? $userId : 1, $judul, $deskripsi, $kategori, $lokasi, $status]);
            $newId = (int)$pdo->lastInsertId();

            if ($userId > 0) {
                createInAppNotification($pdo, $userId, "📢 Laporan Warga Dicatat", "Laporan \"{$judul}\" telah dicatat oleh petugas {$adminKelurahan}.", 'laporan', $newId);
            }

            $msg = "Laporan warga baru berhasil ditambahkan!";
            $msgType = 'success';
        }
    } elseif ($action === 'edit_laporan' && $laporanId > 0) {
        $judul = trim($_POST['judul'] ?? '');
        $kategori = trim($_POST['kategori'] ?? 'lainnya');
        $lokasi = trim($_POST['lokasi'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');
        $newStatus = trim($_POST['status'] ?? 'diproses');
        $tanggapan = trim($_POST['tanggapan_petugas'] ?? '');

        $stmtUpd = $pdo->prepare("
            UPDATE laporan_warga SET
                judul = ?,
                kategori = ?,
                lokasi = ?,
                deskripsi = ?,
                status = ?,
                tanggapan_petugas = ?,
                tanggal_penanganan = CASE WHEN ? IN ('diproses','selesai') THEN COALESCE(tanggal_penanganan, NOW()) ELSE tanggal_penanganan END,
                updated_at = NOW()
            WHERE id = ?
        ");
        $stmtUpd->execute([$judul, $kategori, $lokasi, $deskripsi, $newStatus, $tanggapan, $newStatus, $laporanId]);

        $stmtL = $pdo->prepare("SELECT user_id FROM laporan_warga WHERE id = ?");
        $stmtL->execute([$laporanId]);
        $pelaporId = (int)$stmtL->fetchColumn();
        if ($pelaporId > 0) {
            createInAppNotification($pdo, $pelaporId, "📢 Pembaruan Laporan Warga", "Laporan \"{$judul}\" kini berstatus: {$newStatus}." . (!empty($tanggapan) ? " Tanggapan: {$tanggapan}" : ""), 'laporan', $laporanId);
        }

        $msg = "Data laporan warga #LAP-" . str_pad($laporanId, 4, '0', STR_PAD_LEFT) . " berhasil diperbarui!";
        $msgType = 'success';
    } elseif ($action === 'delete_laporan' && $laporanId > 0) {
        $pdo->prepare("DELETE FROM laporan_warga WHERE id = ?")->execute([$laporanId]);
        $msg = "Laporan warga berhasil dihapus.";
        $msgType = 'warning';
    } elseif ($laporanId > 0) {
        $newStatus = trim($_POST['status'] ?? 'diproses');
        $stmt = $pdo->prepare("UPDATE laporan_warga SET status = ?, tanggal_penanganan = COALESCE(tanggal_penanganan, NOW()), updated_at = NOW() WHERE id = ?");
        $stmt->execute([$newStatus, $laporanId]);

        $stmtL = $pdo->prepare("SELECT user_id, judul FROM laporan_warga WHERE id = ?");
        $stmtL->execute([$laporanId]);
        $lapData = $stmtL->fetch();
        if ($lapData && !empty($lapData['user_id'])) {
            createInAppNotification($pdo, (int)$lapData['user_id'], "📢 Status Laporan Diperbarui", "Laporan \"{$lapData['judul']}\" diperbarui menjadi '{$newStatus}' oleh {$adminKelurahan}.", 'laporan', $laporanId);
        }

        $msg = "Status laporan warga berhasil diperbarui menjadi '$newStatus'.";
        $msgType = 'success';
    }
}

$wargaOptions = $pdo->query("SELECT id, nama_lengkap, nik FROM users WHERE role = 'warga' ORDER BY nama_lengkap ASC")->fetchAll();

// Search & Filter
$statusFilter = trim($_GET['status'] ?? '');
$search = trim($_GET['search'] ?? '');

$sqlLaporan = "
    SELECT l.*, u.nama_lengkap, u.nik, u.no_hp,
           COALESCE(NULLIF(k.nama, ''), 'Biringkanaya') AS nama_kecamatan,
           COALESCE(NULLIF(kl.nama, ''), 'Laikang') AS nama_kelurahan
    FROM laporan_warga l
    LEFT JOIN users u ON l.user_id = u.id
    LEFT JOIN wilayah_kecamatan k ON u.kecamatan_id = k.id
    LEFT JOIN wilayah_kelurahan kl ON u.kelurahan_id = kl.id
    WHERE 1=1
";
$params = [];
if (!empty($statusFilter)) {
    $sqlLaporan .= " AND l.status = ?";
    $params[] = $statusFilter;
}
if (!empty($search)) {
    $sqlLaporan .= " AND (l.judul LIKE ? OR l.lokasi LIKE ? OR l.deskripsi LIKE ? OR u.nama_lengkap LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
$sqlLaporan .= " ORDER BY l.id DESC";

$stmtLaporan = $pdo->prepare($sqlLaporan);
$stmtLaporan->execute($params);
$reports = $stmtLaporan->fetchAll();
?>

<?php if (!empty($msg)): ?>
    <div class="alert alert-<?= $msgType ?> alert-dismissible fade show d-flex align-items-center mb-4" role="alert">
        <i class="fa-solid fa-circle-check me-2 fa-lg"></i>
        <div><?= htmlspecialchars($msg) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="card-custom p-4">
    <div class="row g-2 align-items-center justify-content-between mb-3">
        <div class="col-12 col-lg-auto">
            <h6 class="fw-bold mb-0">Daftar Pengaduan &amp; Aspirasi Warga (<?= count($reports) ?> Laporan)</h6>
            <small class="text-muted"><?= htmlspecialchars($adminKelurahan) ?> · <?= htmlspecialchars($adminKecamatan) ?></small>
        </div>

        <div class="col-12 col-lg-auto d-flex flex-wrap gap-2">
            <form method="GET" action="laporan.php" class="d-flex flex-wrap gap-2">
                <select name="status" class="form-select form-select-sm" style="width: auto;">
                    <option value="">Semua Status</option>
                    <option value="menunggu" <?= ($statusFilter === 'menunggu') ? 'selected' : '' ?>>Menunggu</option>
                    <option value="terkirim" <?= ($statusFilter === 'terkirim') ? 'selected' : '' ?>>Terkirim</option>
                    <option value="diproses" <?= ($statusFilter === 'diproses') ? 'selected' : '' ?>>Diproses</option>
                    <option value="selesai" <?= ($statusFilter === 'selesai') ? 'selected' : '' ?>>Selesai</option>
                    <option value="ditolak" <?= ($statusFilter === 'ditolak') ? 'selected' : '' ?>>Ditolak</option>
                </select>
                <input type="text" name="search" class="form-control form-control-sm" style="width: 190px;" placeholder="Cari judul / lokasi / pelapor..." value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
            </form>
            <button type="button" class="btn btn-success btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#modalTambahLaporan">
                <i class="fa-solid fa-plus me-1"></i>Tambah Laporan
            </button>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>No. Laporan</th>
                    <th>Nama Pelapor</th>
                    <th>Kelurahan</th>
                    <th>Kecamatan</th>
                    <th>Kategori / Judul</th>
                    <th>Lokasi, Deskripsi &amp; Tanggapan</th>
                    <th>Foto Bukti</th>
                    <th>Status</th>
                    <th class="text-center">Aksi (CRUD)</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($reports)): ?>
                    <tr>
                        <td colspan="9" class="text-center py-4 text-muted">Belum ada laporan pengaduan warga yang sesuai filter.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($reports as $r): ?>
                        <?php
                        $fotoPath = !empty($r['foto_bukti']) ? $r['foto_bukti'] : (!empty($r['foto']) ? $r['foto'] : ($r['foto_lampiran'] ?? ''));
                        $tanggapanShow = !empty($r['tanggapan_petugas']) ? $r['tanggapan_petugas'] : ($r['tanggapan'] ?? '');
                        ?>
                        <tr>
                            <td class="fw-bold text-dark">#LAP-<?= str_pad($r['id'], 4, '0', STR_PAD_LEFT) ?></td>
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($r['nama_lengkap'] ?? 'Warga') ?></div>
                                <div class="text-muted" style="font-size: 11px;">HP: <?= htmlspecialchars($r['no_hp'] ?? '-') ?></div>
                            </td>
                            <td><?= htmlspecialchars($r['nama_kelurahan'] ?? 'Laikang') ?></td>
                            <td><?= htmlspecialchars($r['nama_kecamatan'] ?? 'Biringkanaya') ?></td>
                            <td>
                                <span class="badge bg-secondary-subtle text-secondary text-capitalize"><?= htmlspecialchars($r['kategori']) ?></span>
                                <div class="fw-semibold text-dark mt-1"><?= htmlspecialchars($r['judul']) ?></div>
                            </td>
                            <td>
                                <div class="text-muted" style="font-size: 11px;"><i class="fa-solid fa-location-dot me-1 text-danger"></i><?= htmlspecialchars($r['lokasi']) ?></div>
                                <div class="text-dark mt-1"><?= htmlspecialchars($r['deskripsi']) ?></div>
                                <?php if (!empty($tanggapanShow)): ?>
                                    <div class="mt-1 p-1 px-2 bg-light border-start border-3 border-primary rounded small text-primary-emphasis" style="font-size: 11px;">
                                        <strong>Tanggapan:</strong> <?= htmlspecialchars($tanggapanShow) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($fotoPath)): ?>
                                    <a href="../<?= htmlspecialchars($fotoPath) ?>" target="_blank" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size: 11px;">
                                        <i class="fa-solid fa-image me-1"></i>Lihat Foto
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size: 11px;">Tanpa Foto</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                $st = $r['status'];
                                if ($st === 'terkirim' || $st === 'menunggu') {
                                    echo '<span class="badge bg-warning-subtle text-warning">' . ucfirst($st) . '</span>';
                                } elseif ($st === 'diproses') {
                                    echo '<span class="badge bg-primary-subtle text-primary">Sedang Diproses</span>';
                                } elseif ($st === 'selesai') {
                                    echo '<span class="badge bg-success-subtle text-success">Selesai Ditindak</span>';
                                } else {
                                    echo '<span class="badge bg-danger-subtle text-danger">' . ucfirst(htmlspecialchars($st)) . '</span>';
                                }
                                ?>
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <?php if ($st === 'terkirim' || $st === 'menunggu'): ?>
                                        <form method="POST" action="laporan.php" class="d-inline">
                                            <input type="hidden" name="action" value="quick_status">
                                            <input type="hidden" name="laporan_id" value="<?= $r['id'] ?>">
                                            <button type="submit" name="status" value="diproses" class="btn btn-outline-primary" title="Proses">
                                                <i class="fa-solid fa-screwdriver-wrench"></i>
                                            </button>
                                        </form>
                                    <?php elseif ($st === 'diproses'): ?>
                                        <form method="POST" action="laporan.php" class="d-inline">
                                            <input type="hidden" name="action" value="quick_status">
                                            <input type="hidden" name="laporan_id" value="<?= $r['id'] ?>">
                                            <button type="submit" name="status" value="selesai" class="btn btn-success" title="Selesaikan">
                                                <i class="fa-solid fa-check"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <button type="button" class="btn btn-outline-secondary"
                                            onclick='openEditLaporanModal(<?= json_encode($r, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
                                            title="Ubah &amp; Tanggapi Laporan">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </button>

                                    <form method="POST" action="laporan.php" class="d-inline" onsubmit="return confirm('Hapus laporan ini?');">
                                        <input type="hidden" name="action" value="delete_laporan">
                                        <input type="hidden" name="laporan_id" value="<?= $r['id'] ?>">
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

<!-- Modal Tambah Laporan -->
<div class="modal fade" id="modalTambahLaporan" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-success text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-bullhorn me-2"></i>Tambah Laporan Warga Baru</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="laporan.php">
                <input type="hidden" name="action" value="add_laporan">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Warga Pelapor</label>
                            <select name="user_id" class="form-select form-select-sm" required>
                                <?php foreach ($wargaOptions as $wOpt): ?>
                                    <option value="<?= $wOpt['id'] ?>"><?= htmlspecialchars($wOpt['nama_lengkap']) ?> (<?= htmlspecialchars($wOpt['nik']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Kategori</label>
                            <select name="kategori" class="form-select form-select-sm" required>
                                <option value="kebersihan">Kebersihan</option>
                                <option value="keamanan">Keamanan</option>
                                <option value="infrastruktur" selected>Infrastruktur</option>
                                <option value="sosial">Sosial</option>
                                <option value="lainnya">Lainnya</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Status Awal</label>
                            <select name="status" class="form-select form-select-sm">
                                <option value="menunggu">Menunggu</option>
                                <option value="diproses">Diproses</option>
                                <option value="selesai">Selesai</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Judul Laporan</label>
                            <input type="text" name="judul" class="form-control form-control-sm" placeholder="Contoh: Lampu Jalan Mati di RT 02" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Lokasi Kejadian</label>
                            <input type="text" name="lokasi" class="form-control form-control-sm" placeholder="Contoh: Jl. Poros Laikang RT 02 / RW 03" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Deskripsi Lengkap</label>
                            <textarea name="deskripsi" class="form-control form-control-sm" rows="3" required></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm fw-bold">
                        <i class="fa-solid fa-save me-1"></i>Simpan Laporan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Edit & Tindak Lanjut Laporan -->
<div class="modal fade" id="modalEditLaporan" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-pen-to-square me-2"></i>Ubah &amp; Tindak Lanjut Laporan</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="laporan.php">
                <input type="hidden" name="action" value="edit_laporan">
                <input type="hidden" name="laporan_id" id="editLaporanId">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Judul Laporan</label>
                            <input type="text" name="judul" id="editLaporanJudul" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Kategori</label>
                            <select name="kategori" id="editLaporanKategori" class="form-select form-select-sm" required>
                                <option value="kebersihan">Kebersihan</option>
                                <option value="keamanan">Keamanan</option>
                                <option value="infrastruktur">Infrastruktur</option>
                                <option value="sosial">Sosial</option>
                                <option value="lainnya">Lainnya</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Status Penanganan</label>
                            <select name="status" id="editLaporanStatus" class="form-select form-select-sm">
                                <option value="menunggu">Menunggu</option>
                                <option value="terkirim">Terkirim</option>
                                <option value="diproses">Diproses</option>
                                <option value="selesai">Selesai</option>
                                <option value="ditolak">Ditolak</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Lokasi</label>
                            <input type="text" name="lokasi" id="editLaporanLokasi" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Deskripsi Aduan</label>
                            <textarea name="deskripsi" id="editLaporanDeskripsi" class="form-control form-control-sm" rows="3" required></textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold text-primary">Tanggapan Resmi Petugas Kelurahan</label>
                            <textarea name="tanggapan_petugas" id="editLaporanTanggapan" class="form-control form-control-sm" rows="2" placeholder="Masukkan catatan penanganan petugas untuk warga..."></textarea>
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
function openEditLaporanModal(data) {
    document.getElementById('editLaporanId').value = data.id || '';
    document.getElementById('editLaporanJudul').value = data.judul || '';
    document.getElementById('editLaporanKategori').value = data.kategori || 'lainnya';
    document.getElementById('editLaporanStatus').value = data.status || 'menunggu';
    document.getElementById('editLaporanLokasi').value = data.lokasi || '';
    document.getElementById('editLaporanDeskripsi').value = data.deskripsi || '';
    document.getElementById('editLaporanTanggapan').value = data.tanggapan_petugas || data.tanggapan || '';
    new bootstrap.Modal(document.getElementById('modalEditLaporan')).show();
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
