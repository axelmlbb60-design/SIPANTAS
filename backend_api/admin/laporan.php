<?php
$pageTitle = 'Laporan Pengaduan Warga';
$pageHeading = 'Monitoring Laporan & Pengaduan Warga';
require_once __DIR__ . '/header.php';

$msg = '';
$msgType = '';

// Handle Status Update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $laporanId = (int)($_POST['laporan_id'] ?? 0);
    $newStatus = trim($_POST['status'] ?? 'diproses');

    if ($laporanId > 0) {
        $stmt = $pdo->prepare("UPDATE laporan_warga SET status = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$newStatus, $laporanId]);
        $msg = "Status laporan warga berhasil diperbarui menjadi '$newStatus'.";
        $msgType = 'success';
    }
}

// Fetch all reports
$stmtLaporan = $pdo->query("
    SELECT l.*, u.nama_lengkap, u.nik, u.no_hp
    FROM laporan_warga l
    LEFT JOIN users u ON l.user_id = u.id
    ORDER BY l.id DESC
");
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
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h6 class="fw-bold mb-0">Daftar Pengaduan &amp; Aspirasi Warga (<?= count($reports) ?> Laporan)</h6>
            <small class="text-muted">Kelurahan Laikang · Kecamatan Biringkanaya</small>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>No. Laporan</th>
                    <th>Nama Pelapor</th>
                    <th>Kategori / Judul</th>
                    <th>Lokasi &amp; Deskripsi</th>
                    <th>Foto Bukti</th>
                    <th>Status</th>
                    <th class="text-center">Aksi Tindak Lanjut</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($reports)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted">Belum ada laporan pengaduan dari warga.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($reports as $r): ?>
                        <tr>
                            <td class="fw-bold text-dark">#LAP-<?= str_pad($r['id'], 4, '0', STR_PAD_LEFT) ?></td>
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($r['nama_lengkap'] ?? 'Warga') ?></div>
                                <div class="text-muted" style="font-size: 11px;">HP: <?= htmlspecialchars($r['no_hp'] ?? '-') ?></div>
                            </td>
                            <td>
                                <span class="badge bg-secondary-subtle text-secondary"><?= htmlspecialchars($r['kategori']) ?></span>
                                <div class="fw-semibold text-dark mt-1"><?= htmlspecialchars($r['judul']) ?></div>
                            </td>
                            <td>
                                <div class="text-muted" style="font-size: 11px;"><i class="fa-solid fa-location-dot me-1 text-danger"></i><?= htmlspecialchars($r['lokasi']) ?></div>
                                <div class="text-dark mt-1"><?= htmlspecialchars($r['deskripsi']) ?></div>
                            </td>
                            <td>
                                <?php if (!empty($r['foto_lampiran'])): ?>
                                    <a href="../<?= htmlspecialchars($r['foto_lampiran']) ?>" target="_blank" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size: 11px;">
                                        <i class="fa-solid fa-image me-1"></i>Lihat Foto
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size: 11px;">Tanpa Foto</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                $st = $r['status'];
                                if ($st === 'terkirim') {
                                    echo '<span class="badge bg-warning-subtle text-warning">Terkirim</span>';
                                } elseif ($st === 'diproses') {
                                    echo '<span class="badge bg-primary-subtle text-primary">Sedang Diproses</span>';
                                } elseif ($st === 'selesai') {
                                    echo '<span class="badge bg-success-subtle text-success">Selesai Ditindak</span>';
                                } else {
                                    echo '<span class="badge bg-secondary-subtle text-secondary">' . htmlspecialchars($st) . '</span>';
                                }
                                ?>
                            </td>
                            <td class="text-center">
                                <form method="POST" action="laporan.php" class="d-inline-flex gap-1">
                                    <input type="hidden" name="laporan_id" value="<?= $r['id'] ?>">
                                    <?php if ($st === 'terkirim'): ?>
                                        <button type="submit" name="status" value="diproses" class="btn btn-sm btn-primary py-1 px-2" style="font-size: 11px;">
                                            <i class="fa-solid fa-screwdriver-wrench me-1"></i>Proses
                                        </button>
                                    <?php elseif ($st === 'diproses'): ?>
                                        <button type="submit" name="status" value="selesai" class="btn btn-sm btn-success py-1 px-2" style="font-size: 11px;">
                                            <i class="fa-solid fa-check me-1"></i>Selesaikan
                                        </button>
                                    <?php else: ?>
                                        <span class="text-muted" style="font-size: 11px;">✓ Tuntas</span>
                                    <?php endif; ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
