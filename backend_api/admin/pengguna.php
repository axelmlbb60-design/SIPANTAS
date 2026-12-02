<?php
$pageTitle = 'Manajemen Pengguna';
$pageHeading = 'Manajemen Pengguna & Wilayah';
require_once __DIR__ . '/header.php';

// Only Admin can access
if ($adminRole !== 'admin') {
    echo "<div class='alert alert-danger'>Hanya Administrator Sistem yang memiliki hak akses ke halaman ini.</div>";
    require_once __DIR__ . '/footer.php';
    exit;
}

$msg = '';
$msgType = '';

// Handle Status Activation Toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int)($_POST['user_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($userId > 0) {
        if ($action === 'aktifkan') {
            // Tarik NIK dan data Kartu Keluarga jika tersedia
            $stmtUser = $pdo->prepare("SELECT nik FROM users WHERE id = ?");
            $stmtUser->execute([$userId]);
            $warga = $stmtUser->fetch();

            if ($warga && !empty($warga['nik'])) {
                $stmtKK = $pdo->prepare("SELECT * FROM data_warga_kk WHERE nik = ?");
                $stmtKK->execute([$warga['nik']]);
                $dataKK = $stmtKK->fetch();

                if ($dataKK) {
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
                        $dataKK['no_kk'],
                        $dataKK['jenis_kelamin'],
                        $dataKK['tempat_lahir'],
                        $dataKK['tanggal_lahir'],
                        $dataKK['agama'],
                        $dataKK['pendidikan'],
                        $dataKK['jenis_pekerjaan'],
                        $dataKK['status_perkawinan'],
                        $dataKK['alamat_lengkap'],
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

            $msg = "Akun pengguna ID #$userId berhasil diaktifkan / diverifikasi dan disinkronkan dengan data Kartu Keluarga.";
            $msgType = 'success';
        } elseif ($action === 'nonaktifkan') {
            $stmt = $pdo->prepare("UPDATE users SET status_akun = 'belum_verifikasi', updated_at = NOW() WHERE id = ?");
            $stmt->execute([$userId]);
            $msg = "Akun pengguna ID #$userId dinonaktifkan.";
            $msgType = 'warning';
        }
    }
}

// Fetch all users
$stmtUsers = $pdo->query("
    SELECT u.*, rt.nomor_rt, rw.nomor_rw, k.nama as nama_kecamatan, l.nama as nama_kelurahan
    FROM users u
    LEFT JOIN wilayah_rt rt ON u.rt_id = rt.id
    LEFT JOIN wilayah_rw rw ON u.rw_id = rw.id
    LEFT JOIN wilayah_kecamatan k ON u.kecamatan_id = k.id
    LEFT JOIN wilayah_kelurahan l ON u.kelurahan_id = l.id
    ORDER BY u.id ASC
");
$users = $stmtUsers->fetchAll();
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
            <h6 class="fw-bold mb-0">Daftar Pengguna Sistem SIPANTAS (<?= count($users) ?> Akun)</h6>
            <small class="text-muted">Kelurahan Laikang · Kecamatan Biringkanaya</small>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>ID</th>
                    <th>Nama &amp; Username</th>
                    <th>NIK / Kontak</th>
                    <th>Peran (Role)</th>
                    <th>Wilayah RT/RW</th>
                    <th>Status Akun</th>
                    <th class="text-center">Aksi Verifikasi</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td class="text-muted">#<?= $u['id'] ?></td>
                        <td>
                            <div class="fw-bold text-dark"><?= htmlspecialchars($u['nama_lengkap']) ?></div>
                            <div class="text-muted" style="font-size: 11px;">@<?= htmlspecialchars($u['username']) ?></div>
                        </td>
                        <td>
                            <div>NIK: <?= htmlspecialchars($u['nik'] ?? '-') ?></div>
                            <div class="text-muted" style="font-size: 11px;">HP: <?= htmlspecialchars($u['no_hp'] ?? '-') ?></div>
                        </td>
                        <td>
                            <?php
                            $role = $u['role'];
                            if ($role === 'warga') {
                                echo '<span class="badge bg-primary-subtle text-primary">Warga</span>';
                            } elseif ($role === 'rt') {
                                echo '<span class="badge bg-warning-subtle text-warning">Ketua RT</span>';
                            } elseif ($role === 'rw') {
                                echo '<span class="badge bg-info-subtle text-info">Ketua RW</span>';
                            } elseif ($role === 'kelurahan') {
                                echo '<span class="badge bg-success-subtle text-success">Kelurahan</span>';
                            } else {
                                echo '<span class="badge bg-danger-subtle text-danger">' . htmlspecialchars($role) . '</span>';
                            }
                            ?>
                        </td>
                        <td>
                            RT <?= htmlspecialchars($u['nomor_rt'] ?? '01') ?> / RW <?= htmlspecialchars($u['nomor_rw'] ?? '03') ?>
                            <div class="text-muted" style="font-size: 10px;">Kelurahan Laikang</div>
                        </td>
                        <td>
                            <?php
                            $statusAkun = $u['status_akun'];
                            if ($statusAkun === 'aktif') {
                                echo '<span class="badge bg-success"><i class="fa-solid fa-check me-1"></i>Aktif</span>';
                            } elseif ($statusAkun === 'proses_pindah') {
                                echo '<span class="badge bg-warning text-dark"><i class="fa-solid fa-truck-moving me-1"></i>Pindah Domisili</span>';
                            } else {
                                echo '<span class="badge bg-secondary"><i class="fa-solid fa-clock me-1"></i>Belum Verifikasi</span>';
                            }
                            ?>
                        </td>
                        <td class="text-center">
                            <form method="POST" action="pengguna.php" class="d-inline">
                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <?php if ($statusAkun !== 'aktif'): ?>
                                    <button type="submit" name="action" value="aktifkan" class="btn btn-sm btn-success py-1 px-2" style="font-size: 11px;">
                                        <i class="fa-solid fa-user-check me-1"></i>Verifikasi / Aktifkan
                                    </button>
                                <?php else: ?>
                                    <button type="submit" name="action" value="nonaktifkan" class="btn btn-sm btn-outline-danger py-1 px-2" style="font-size: 11px;" onclick="return confirm('Nonaktifkan akun ini?');">
                                        <i class="fa-solid fa-user-xmark me-1"></i>Suspend
                                    </button>
                                <?php endif; ?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
