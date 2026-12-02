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
ensureSignatureTemplateColumn($pdo);

function saveTtdTemplateInput($role, $userId) {
    $dir = __DIR__ . '/../uploads/ttd_template';
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    $safeRole = preg_replace('/[^a-z]/', '', strtolower((string)$role)) ?: 'rt';
    $filename = 'ttd_' . $safeRole . '_' . (int)$userId . '_' . time() . '.png';

    if (!empty($_POST['ttd_canvas_base64'])) {
        $cleaned = preg_replace('#^data:image/\w+;base64,#i', '', trim($_POST['ttd_canvas_base64']));
        $decoded = base64_decode($cleaned);
        if ($decoded !== false && strlen($decoded) > 50) {
            file_put_contents($dir . '/' . $filename, $decoded);
            return 'uploads/ttd_template/' . $filename;
        }
    }

    if (isset($_FILES['ttd_file']) && $_FILES['ttd_file']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['ttd_file']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['png', 'jpg', 'jpeg'])) {
            $fileOut = 'ttd_' . $safeRole . '_' . (int)$userId . '_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['ttd_file']['tmp_name'], $dir . '/' . $fileOut)) {
                return 'uploads/ttd_template/' . $fileOut;
            }
        }
    }
    return null;
}

function resolveOrCreateWilayah($pdo, $kecamatanNama, $kelurahanNama, $rwNomor, $rtNomor, $role) {
    $kecNama = trim($kecamatanNama) ?: 'Biringkanaya';
    $kelNama = trim($kelurahanNama) ?: 'Laikang';

    $stKec = $pdo->prepare("SELECT id FROM wilayah_kecamatan WHERE LOWER(nama) = LOWER(?) LIMIT 1");
    $stKec->execute([$kecNama]);
    $kecId = $stKec->fetchColumn();
    if (!$kecId) {
        $pdo->prepare("INSERT INTO wilayah_kecamatan (nama) VALUES (?)")->execute([$kecNama]);
        $kecId = (int)$pdo->lastInsertId();
    }

    $stKel = $pdo->prepare("SELECT id FROM wilayah_kelurahan WHERE kecamatan_id = ? AND LOWER(nama) = LOWER(?) LIMIT 1");
    $stKel->execute([$kecId, $kelNama]);
    $kelId = $stKel->fetchColumn();
    if (!$kelId) {
        $pdo->prepare("INSERT INTO wilayah_kelurahan (kecamatan_id, nama) VALUES (?, ?)")->execute([$kecId, $kelNama]);
        $kelId = (int)$pdo->lastInsertId();
    }

    $rwId = null;
    $rtId = null;
    if (in_array($role, ['warga', 'rt', 'rw', 'rtrw']) && !empty(trim($rwNomor))) {
        $rwVal = trim($rwNomor);
        $stRw = $pdo->prepare("SELECT id FROM wilayah_rw WHERE kelurahan_id = ? AND nomor_rw = ? LIMIT 1");
        $stRw->execute([$kelId, $rwVal]);
        $rwId = $stRw->fetchColumn();
        if (!$rwId) {
            $pdo->prepare("INSERT INTO wilayah_rw (kelurahan_id, nomor_rw) VALUES (?, ?)")->execute([$kelId, $rwVal]);
            $rwId = (int)$pdo->lastInsertId();
        }
        if (in_array($role, ['warga', 'rt', 'rtrw']) && !empty(trim($rtNomor))) {
            $rtVal = trim($rtNomor);
            $stRt = $pdo->prepare("SELECT id FROM wilayah_rt WHERE rw_id = ? AND nomor_rt = ? LIMIT 1");
            $stRt->execute([$rwId, $rtVal]);
            $rtId = $stRt->fetchColumn();
            if (!$rtId) {
                $pdo->prepare("INSERT INTO wilayah_rt (rw_id, nomor_rt) VALUES (?, ?)")->execute([$rwId, $rtVal]);
                $rtId = (int)$pdo->lastInsertId();
            }
        }
    }

    return [$kecId, $kelId, $rwId, $rtId];
}

// Handle CRUD & Verification
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int)($_POST['user_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($action === 'add_user') {
        $nik = trim($_POST['nik'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
        $noHp = trim($_POST['no_hp'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = trim($_POST['role'] ?? 'warga');
        $statusAkun = ($role === 'warga') ? 'menunggu_verifikasi' : trim($_POST['status_akun'] ?? 'aktif');
        $password = trim($_POST['password'] ?? 'password123');
        $kelurahan = trim($_POST['kelurahan'] ?? 'Laikang');
        $kecamatan = trim($_POST['kecamatan'] ?? 'Biringkanaya');
        $rwNomor = trim($_POST['nomor_rw'] ?? '03');
        $rtNomor = trim($_POST['nomor_rt'] ?? '01');
        $kota = trim($_POST['kota'] ?? 'Makassar');
        $provinsi = trim($_POST['provinsi'] ?? 'Sulawesi Selatan');
        $alamat = trim($_POST['alamat'] ?? "Kelurahan {$kelurahan}, Kecamatan {$kecamatan}");

        if (empty($nik) || empty($namaLengkap) || empty($username) || empty($password)) {
            $msg = "NIK, nama lengkap, username, dan kata sandi wajib diisi!";
            $msgType = 'danger';
        } else {
            try {
                $chk = $pdo->prepare("SELECT id FROM users WHERE username = ? OR nik = ? LIMIT 1");
                $chk->execute([$username, $nik]);
                if ($chk->fetch()) {
                    $msg = "Username atau NIK sudah terdaftar di sistem!";
                    $msgType = 'warning';
                } else {
                    list($kecId, $kelId, $rwId, $rtId) = resolveOrCreateWilayah($pdo, $kecamatan, $kelurahan, $rwNomor, $rtNomor, $role);
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $stmtIns = $pdo->prepare("
                        INSERT INTO users (nik, username, nama_lengkap, no_hp, email, password, role, kecamatan_id, kelurahan_id, rw_id, rt_id, status_akun, tipe_penduduk, alamat_ktp, alamat_domisili, kota, provinsi, created_at, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'tetap', ?, ?, ?, ?, NOW(), NOW())
                    ");
                    $stmtIns->execute([$nik, $username, $namaLengkap, $noHp, $email, $hash, $role, $kecId, $kelId, $rwId, $rtId, $statusAkun, $alamat, $alamat, $kota, $provinsi]);
                    $newUserId = (int)$pdo->lastInsertId();

                    if (in_array($role, ['rt', 'rw', 'rtrw'])) {
                        $savedTtd = saveTtdTemplateInput($role, $newUserId);
                        if (!empty($savedTtd)) {
                            $pdo->prepare("UPDATE users SET ttd_template = ? WHERE id = ?")->execute([$savedTtd, $newUserId]);
                        }
                    }

                    if ($role === 'warga') {
                        $rtNorm = normalizeWilayahNomor($rtNomor, '01');
                        $rwNorm = normalizeWilayahNomor($rwNomor, '03');
                        notifyKetuaRtWargaVerifikasi(
                            $pdo,
                            $rtId,
                            $rwId,
                            $rtNorm,
                            $rwNorm,
                            "👤 Warga Baru Menunggu Verifikasi",
                            "Warga {$namaLengkap} (RT {$rtNorm} / RW {$rwNorm}) baru saja ditambahkan Admin Sistem dan wajib diverifikasi oleh Ketua RT.",
                            $newUserId
                        );
                        $msg = "Akun warga {$namaLengkap} berhasil ditambahkan dengan status Menunggu Verifikasi Ketua RT {$rtNorm} / RW {$rwNorm}.";
                    } else {
                        $msg = "Pengguna baru {$namaLengkap} ({$role} - Kel. {$kelurahan}, Kec. {$kecamatan}) berhasil ditambahkan!";
                    }
                    $msgType = 'success';
                }
            } catch (PDOException $e) {
                $msg = "Gagal menambahkan pengguna: " . $e->getMessage();
                $msgType = 'danger';
            }
        }
    } elseif ($action === 'edit_user' && $userId > 0) {
        $nik = trim($_POST['nik'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
        $noHp = trim($_POST['no_hp'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = trim($_POST['role'] ?? 'warga');
        $statusAkun = trim($_POST['status_akun'] ?? 'aktif');
        $kelurahan = trim($_POST['kelurahan'] ?? 'Laikang');
        $kecamatan = trim($_POST['kecamatan'] ?? 'Biringkanaya');
        $rwNomor = trim($_POST['nomor_rw'] ?? '03');
        $rtNomor = trim($_POST['nomor_rt'] ?? '01');
        $kota = trim($_POST['kota'] ?? 'Makassar');
        $provinsi = trim($_POST['provinsi'] ?? 'Sulawesi Selatan');
        $alamat = trim($_POST['alamat'] ?? '');
        $newPassword = trim($_POST['new_password'] ?? '');

        try {
            $chk = $pdo->prepare("SELECT id FROM users WHERE (username = ? OR nik = ?) AND id != ? LIMIT 1");
            $chk->execute([$username, $nik, $userId]);
            if ($chk->fetch()) {
                $msg = "Username atau NIK sudah dipakai oleh akun lain!";
                $msgType = 'warning';
            } else {
                list($kecId, $kelId, $rwId, $rtId) = resolveOrCreateWilayah($pdo, $kecamatan, $kelurahan, $rwNomor, $rtNomor, $role);

                if (!empty($newPassword)) {
                    $hash = password_hash($newPassword, PASSWORD_BCRYPT);
                    $stmtUpd = $pdo->prepare("
                        UPDATE users SET nik = ?, username = ?, nama_lengkap = ?, no_hp = ?, email = ?, role = ?, status_akun = ?, kecamatan_id = ?, kelurahan_id = ?, rw_id = ?, rt_id = ?, alamat_domisili = ?, kota = ?, provinsi = ?, password = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmtUpd->execute([$nik, $username, $namaLengkap, $noHp, $email, $role, $statusAkun, $kecId, $kelId, $rwId, $rtId, $alamat, $kota, $provinsi, $hash, $userId]);
                } else {
                    $stmtUpd = $pdo->prepare("
                        UPDATE users SET nik = ?, username = ?, nama_lengkap = ?, no_hp = ?, email = ?, role = ?, status_akun = ?, kecamatan_id = ?, kelurahan_id = ?, rw_id = ?, rt_id = ?, alamat_domisili = ?, kota = ?, provinsi = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmtUpd->execute([$nik, $username, $namaLengkap, $noHp, $email, $role, $statusAkun, $kecId, $kelId, $rwId, $rtId, $alamat, $kota, $provinsi, $userId]);
                }

                $savedTtd = saveTtdTemplateInput($role, $userId);
                if (!empty($savedTtd)) {
                    $pdo->prepare("UPDATE users SET ttd_template = ? WHERE id = ?")->execute([$savedTtd, $userId]);
                }

                $msg = "Data pengguna #{$userId} ({$namaLengkap}) berhasil diperbarui!";
                $msgType = 'success';
            }
        } catch (PDOException $e) {
            $msg = "Gagal memperbarui pengguna: " . $e->getMessage();
            $msgType = 'danger';
        }
    } elseif ($action === 'delete_user' && $userId > 0) {
        if ($userId === (int)$_SESSION['admin_user_id']) {
            $msg = "Anda tidak dapat menghapus akun yang sedang aktif Anda gunakan.";
            $msgType = 'warning';
        } else {
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
            $msg = "Akun pengguna #{$userId} berhasil dihapus dari sistem.";
            $msgType = 'warning';
        }
    } elseif ($userId > 0 && $action === 'aktifkan') {
        $stmtUser = $pdo->prepare("SELECT nik, role, ttd_template FROM users WHERE id = ?");
        $stmtUser->execute([$userId]);
        $warga = $stmtUser->fetch();
        $targetRole = $warga['role'] ?? 'warga';
        $savedTtd = saveTtdTemplateInput($targetRole, $userId);

        if (in_array($targetRole, ['rt', 'rw', 'rtrw']) && empty($savedTtd) && empty($warga['ttd_template'])) {
            $msg = "Akun Ketua RT/RW wajib melampirkan tanda tangan asli saat verifikasi!";
            $msgType = 'danger';
        } else {
            if ($warga && !empty($warga['nik'])) {
                $stmtKK = $pdo->prepare("SELECT * FROM data_warga_kk WHERE nik = ?");
                $stmtKK->execute([$warga['nik']]);
                $dataKK = $stmtKK->fetch();

                if ($dataKK) {
                    $pdo->prepare("
                        UPDATE users SET status_akun = 'aktif', nama_lengkap = ?, no_kk = ?, jenis_kelamin = ?, tempat_lahir = ?, tanggal_lahir = ?, agama = ?, pendidikan = ?, pekerjaan = ?, status_kawin = ?, alamat_ktp = ?, updated_at = NOW()
                        WHERE id = ?
                    ")->execute([
                        $dataKK['nama_lengkap'], $dataKK['no_kk'], $dataKK['jenis_kelamin'], $dataKK['tempat_lahir'], $dataKK['tanggal_lahir'],
                        $dataKK['agama'], $dataKK['pendidikan'], $dataKK['jenis_pekerjaan'], $dataKK['status_perkawinan'], $dataKK['alamat_lengkap'], $userId
                    ]);
                } else {
                    $pdo->prepare("UPDATE users SET status_akun = 'aktif', updated_at = NOW() WHERE id = ?")->execute([$userId]);
                }
            } else {
                $pdo->prepare("UPDATE users SET status_akun = 'aktif', updated_at = NOW() WHERE id = ?")->execute([$userId]);
            }

            if (!empty($savedTtd)) {
                $pdo->prepare("UPDATE users SET ttd_template = ? WHERE id = ?")->execute([$savedTtd, $userId]);
            }

            createInAppNotification($pdo, $userId, "✅ Akun SIPANTAS Aktif", "Akun Anda telah diverifikasi dan diaktifkan oleh Administrator Sistem {$adminKelurahan}.", 'akun_aktif', 0);
            $msg = "Akun pengguna ID #$userId berhasil diaktifkan / diverifikasi" . (!empty($savedTtd) ? " beserta template TTD resmi." : ".");
            $msgType = 'success';
        }
    } elseif ($userId > 0 && $action === 'nonaktifkan') {
        $pdo->prepare("UPDATE users SET status_akun = 'menunggu_verifikasi', updated_at = NOW() WHERE id = ?")->execute([$userId]);
        $msg = "Akun pengguna ID #$userId dinonaktifkan (menunggu verifikasi).";
        $msgType = 'warning';
    }
}

// Search & Filter
$roleFilter = trim($_GET['role'] ?? '');
$search = trim($_GET['search'] ?? '');

$sqlUsers = "
    SELECT u.*, rt.nomor_rt, rw.nomor_rw,
           COALESCE(NULLIF(k.nama, ''), 'Biringkanaya') as nama_kecamatan,
           COALESCE(NULLIF(l.nama, ''), 'Laikang') as nama_kelurahan
    FROM users u
    LEFT JOIN wilayah_rt rt ON u.rt_id = rt.id
    LEFT JOIN wilayah_rw rw ON u.rw_id = rw.id
    LEFT JOIN wilayah_kecamatan k ON u.kecamatan_id = k.id
    LEFT JOIN wilayah_kelurahan l ON u.kelurahan_id = l.id
    WHERE 1=1
";
$params = [];
if (!empty($roleFilter)) {
    $sqlUsers .= " AND u.role = ?";
    $params[] = $roleFilter;
}
if (!empty($search)) {
    $sqlUsers .= " AND (u.nama_lengkap LIKE ? OR u.username LIKE ? OR u.nik LIKE ? OR l.nama LIKE ? OR k.nama LIKE ?)";
    $params = array_merge($params, ["%$search%", "%$search%", "%$search%", "%$search%", "%$search%"]);
}
$sqlUsers .= " ORDER BY u.id ASC";

$stmtUsers = $pdo->prepare($sqlUsers);
$stmtUsers->execute($params);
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
    <div class="row g-2 align-items-center justify-content-between mb-3">
        <div class="col-12 col-lg-auto">
            <h6 class="fw-bold mb-0">Daftar Pengguna Sistem SIPANTAS (<?= count($users) ?> Akun)</h6>
            <small class="text-muted">Admin Sistem: <?= htmlspecialchars($adminKelurahan) ?> · <?= htmlspecialchars($adminKecamatan) ?></small>
        </div>

        <div class="col-12 col-lg-auto d-flex flex-wrap gap-2">
            <form method="GET" action="pengguna.php" class="d-flex flex-wrap gap-2">
                <select name="role" class="form-select form-select-sm" style="width: auto;">
                    <option value="">Semua Peran</option>
                    <option value="admin" <?= ($roleFilter === 'admin') ? 'selected' : '' ?>>Admin Sistem</option>
                    <option value="kelurahan" <?= ($roleFilter === 'kelurahan') ? 'selected' : '' ?>>Kelurahan</option>
                    <option value="rw" <?= ($roleFilter === 'rw') ? 'selected' : '' ?>>Ketua RW</option>
                    <option value="rt" <?= ($roleFilter === 'rt') ? 'selected' : '' ?>>Ketua RT</option>
                    <option value="warga" <?= ($roleFilter === 'warga') ? 'selected' : '' ?>>Warga</option>
                </select>
                <input type="text" name="search" class="form-control form-control-sm" style="width: 190px;" placeholder="Cari nama / NIK / wilayah..." value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
            </form>
            <button type="button" class="btn btn-primary btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#modalTambahUser">
                <i class="fa-solid fa-user-plus me-1"></i>Tambah Pengguna
            </button>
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
                    <th>Kelurahan</th>
                    <th>Kecamatan</th>
                    <th>RT / RW</th>
                    <th>Status Akun</th>
                    <th class="text-center">Aksi (CRUD)</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="9" class="text-center py-4 text-muted">Tidak ditemukan data pengguna yang sesuai filter.</td>
                    </tr>
                <?php else: ?>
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
                                    echo '<span class="badge bg-success-subtle text-success">Petugas Kelurahan</span>';
                                } elseif ($role === 'admin') {
                                    echo '<span class="badge bg-danger-subtle text-danger fw-bold">Admin Sistem</span>';
                                } else {
                                    echo '<span class="badge bg-secondary-subtle text-secondary">' . htmlspecialchars($role) . '</span>';
                                }
                                ?>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($u['nama_kelurahan']) ?></div>
                                <?php if (!empty($u['kota'])): ?>
                                    <div class="text-muted" style="font-size: 10px;"><?= htmlspecialchars($u['kota']) ?><?= !empty($u['provinsi']) ? ', ' . htmlspecialchars($u['provinsi']) : '' ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($u['nama_kecamatan']) ?></div>
                            </td>
                            <td>
                                <?php if (in_array($role, ['admin', 'kelurahan', 'kecamatan'])): ?>
                                    <span class="badge bg-light text-secondary border">Tingkat Kelurahan/Sistem</span>
                                <?php else: ?>
                                    RT <?= htmlspecialchars($u['nomor_rt'] ?? '-') ?> / RW <?= htmlspecialchars($u['nomor_rw'] ?? '-') ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                $statusAkun = $u['status_akun'];
                                if ($statusAkun === 'aktif') {
                                    echo '<span class="badge bg-success"><i class="fa-solid fa-check me-1"></i>Aktif</span>';
                                } elseif ($statusAkun === 'proses_pindah') {
                                    echo '<span class="badge bg-warning text-dark"><i class="fa-solid fa-truck-moving me-1"></i>Pindah Domisili</span>';
                                } else {
                                    echo '<span class="badge bg-secondary"><i class="fa-solid fa-clock me-1"></i>Menunggu Verifikasi</span>';
                                }
                                if (in_array($role, ['rt', 'rw', 'rtrw'])) {
                                    if (!empty($u['ttd_template'])) {
                                        echo '<div class="mt-1"><span class="badge bg-info-subtle text-info border border-info-subtle" style="font-size:10px;"><i class="fa-solid fa-signature me-1"></i>TTD Tersimpan</span></div>';
                                    } else {
                                        echo '<div class="mt-1"><span class="badge bg-danger-subtle text-danger" style="font-size:10px;">Belum ada TTD</span></div>';
                                    }
                                }
                                ?>
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <?php if ($statusAkun !== 'aktif'): ?>
                                        <?php if (in_array($role, ['rt', 'rw', 'rtrw'])): ?>
                                            <button type="button" class="btn btn-outline-success" title="Verifikasi &amp; Simpan TTD Asli"
                                                    onclick='openVerifyOfficerTtdModal(<?= (int)$u["id"] ?>, <?= json_encode($u["nama_lengkap"]) ?>, <?= json_encode($role) ?>)'>
                                                <i class="fa-solid fa-user-check"></i>
                                            </button>
                                        <?php else: ?>
                                            <form method="POST" action="pengguna.php" class="d-inline">
                                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                <button type="submit" name="action" value="aktifkan" class="btn btn-outline-success" title="Verifikasi / Aktifkan">
                                                    <i class="fa-solid fa-user-check"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <form method="POST" action="pengguna.php" class="d-inline">
                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                            <button type="submit" name="action" value="nonaktifkan" class="btn btn-outline-warning" title="Suspend" onclick="return confirm('Nonaktifkan akun ini?');">
                                                <i class="fa-solid fa-user-xmark"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-outline-primary"
                                            onclick='openEditUserModal(<?= json_encode($u, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
                                            title="Ubah Data Pengguna">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </button>
                                    <?php if ($u['id'] != $_SESSION['admin_user_id']): ?>
                                        <form method="POST" action="pengguna.php" class="d-inline" onsubmit="return confirm('Hapus pengguna <?= htmlspecialchars($u['nama_lengkap']) ?> secara permanen?');">
                                            <input type="hidden" name="action" value="delete_user">
                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger" title="Hapus">
                                                <i class="fa-solid fa-trash"></i>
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

<!-- Modal Tambah Pengguna -->
<div class="modal fade" id="modalTambahUser" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-user-plus me-2"></i>Tambah Pengguna Baru</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="pengguna.php" enctype="multipart/form-data">
                <input type="hidden" name="action" value="add_user">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nama Lengkap</label>
                            <input type="text" name="nama_lengkap" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">NIK (16 Digit)</label>
                            <input type="text" name="nik" class="form-control form-control-sm" maxlength="16" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Username</label>
                            <input type="text" name="username" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Kata Sandi Awal</label>
                            <input type="text" name="password" class="form-control form-control-sm" value="password123" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Peran (Role)</label>
                            <select name="role" id="addUserRole" class="form-select form-select-sm" required onchange="document.getElementById('addUserStatus').value = (this.value === 'warga') ? 'menunggu_verifikasi' : 'aktif';">
                                <option value="warga">Warga</option>
                                <option value="rt">Ketua RT</option>
                                <option value="rw">Ketua RW</option>
                                <option value="kelurahan">Petugas Kelurahan</option>
                                <option value="admin">Admin Sistem</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">No. HP / WhatsApp</label>
                            <input type="text" name="no_hp" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Email</label>
                            <input type="email" name="email" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Status Akun</label>
                            <select name="status_akun" id="addUserStatus" class="form-select form-select-sm">
                                <option value="menunggu_verifikasi" selected>Menunggu Verifikasi RT</option>
                                <option value="aktif">Aktif (Khusus Petugas)</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Kelurahan</label>
                            <input type="text" name="kelurahan" class="form-control form-control-sm" value="Laikang" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Kecamatan</label>
                            <input type="text" name="kecamatan" class="form-control form-control-sm" value="Biringkanaya" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">RT</label>
                            <input type="text" name="nomor_rt" class="form-control form-control-sm" value="01">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">RW</label>
                            <input type="text" name="nomor_rw" class="form-control form-control-sm" value="03">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Kota / Kabupaten</label>
                            <input type="text" name="kota" class="form-control form-control-sm" value="Makassar">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Provinsi</label>
                            <input type="text" name="provinsi" class="form-control form-control-sm" value="Sulawesi Selatan">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Alamat</label>
                            <input type="text" name="alamat" class="form-control form-control-sm" placeholder="Contoh: Jl. Poros Laikang No. 12">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Template Tanda Tangan Asli (Wajib jika Peran RT / RW)</label>
                            <input type="file" name="ttd_file" class="form-control form-control-sm" accept="image/png,image/jpeg">
                            <small class="text-muted">Unggah gambar TTD asli pejabat RT/RW agar otomatis tertempel saat menyetujui surat.</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm fw-bold">
                        <i class="fa-solid fa-save me-1"></i>Simpan Pengguna
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Edit Pengguna -->
<div class="modal fade" id="modalEditUser" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-pen-to-square me-2"></i>Ubah Data Pengguna &amp; Wilayah</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="pengguna.php" enctype="multipart/form-data">
                <input type="hidden" name="action" value="edit_user">
                <input type="hidden" name="user_id" id="editUserId">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nama Lengkap</label>
                            <input type="text" name="nama_lengkap" id="editUserNama" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">NIK</label>
                            <input type="text" name="nik" id="editUserNik" class="form-control form-control-sm" maxlength="16" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Username</label>
                            <input type="text" name="username" id="editUserUsername" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Peran (Role)</label>
                            <select name="role" id="editUserRole" class="form-select form-select-sm" required>
                                <option value="warga">Warga</option>
                                <option value="rt">Ketua RT</option>
                                <option value="rw">Ketua RW</option>
                                <option value="kelurahan">Petugas Kelurahan</option>
                                <option value="admin">Admin Sistem</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Status Akun</label>
                            <select name="status_akun" id="editUserStatus" class="form-select form-select-sm">
                                <option value="aktif">Aktif</option>
                                <option value="menunggu_verifikasi">Menunggu Verifikasi</option>
                                <option value="proses_pindah">Proses Pindah</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">No. HP / WhatsApp</label>
                            <input type="text" name="no_hp" id="editUserHp" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Email</label>
                            <input type="email" name="email" id="editUserEmail" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Kelurahan</label>
                            <input type="text" name="kelurahan" id="editUserKelurahan" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Kecamatan</label>
                            <input type="text" name="kecamatan" id="editUserKecamatan" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Nomor RW</label>
                            <input type="text" name="nomor_rw" id="editUserRw" class="form-control form-control-sm" placeholder="RW">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Nomor RT</label>
                            <input type="text" name="nomor_rt" id="editUserRt" class="form-control form-control-sm" placeholder="RT">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Kota / Kabupaten</label>
                            <input type="text" name="kota" id="editUserKota" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Provinsi</label>
                            <input type="text" name="provinsi" id="editUserProvinsi" class="form-control form-control-sm">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Alamat Domisili</label>
                            <input type="text" name="alamat" id="editUserAlamat" class="form-control form-control-sm">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Template Tanda Tangan Asli (Khusus Ketua RT / RW)</label>
                            <div class="d-flex align-items-center gap-3">
                                <img id="editUserTtdPreview" src="" alt="Preview TTD" style="height:48px;display:none;border:1px solid #cbd5e1;border-radius:6px;padding:2px;background:#fff;">
                                <input type="file" name="ttd_file" class="form-control form-control-sm" accept="image/png,image/jpeg">
                            </div>
                            <small class="text-muted">Unggah gambar TTD asli (PNG/JPG) jika ingin mengganti template TTD pejabat RT/RW.</small>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold text-danger">Reset Kata Sandi (Opsional)</label>
                            <input type="password" name="new_password" class="form-control form-control-sm" placeholder="Kosongkan jika tidak ingin mengganti password">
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

<!-- Modal Verifikasi Akun RT/RW dengan Tanda Tangan Asli -->
<div class="modal fade" id="modalVerifyTtdOfficer" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-success text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-signature me-2"></i>Verifikasi &amp; Simpan TTD Asli RT/RW</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="pengguna.php" enctype="multipart/form-data" onsubmit="return prepareVerifyTtdSubmit();">
                <input type="hidden" name="action" value="aktifkan">
                <input type="hidden" name="user_id" id="verifyOfficerId">
                <input type="hidden" name="ttd_canvas_base64" id="verifyOfficerCanvasBase64">
                <div class="modal-body p-4">
                    <div class="alert alert-info small py-2 mb-3">
                        Akun <strong id="verifyOfficerName">-</strong> (<span id="verifyOfficerRole">-</span>) wajib memiliki <strong>tanda tangan asli</strong> sebagai template otomatis pada setiap persetujuan surat.
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">1. Gambar Tanda Tangan Langsung di Bawah</label>
                        <div class="border rounded bg-white p-1 text-center">
                            <canvas id="verifyTtdCanvas" width="380" height="150" style="touch-action:none;cursor:crosshair;max-width:100%;"></canvas>
                        </div>
                        <button type="button" class="btn btn-outline-secondary btn-xs mt-1" onclick="clearVerifyTtdCanvas()">
                            <i class="fa-solid fa-eraser me-1"></i>Bersihkan Kanvas
                        </button>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">2. Atau Unggah Gambar TTD Asli (PNG/JPG)</label>
                        <input type="file" name="ttd_file" id="verifyTtdFile" class="form-control form-control-sm" accept="image/png,image/jpeg">
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm fw-bold">
                        <i class="fa-solid fa-user-check me-1"></i>Verifikasi &amp; Simpan TTD
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Swap label fix check
document.addEventListener('DOMContentLoaded', function() {
    var rwEl = document.getElementById('editUserRw');
    var rtEl = document.getElementById('editUserRt');
    if (rwEl && rtEl) {
        rwEl.previousElementSibling.innerText = 'Nomor RW';
        rtEl.previousElementSibling.innerText = 'Nomor RT';
    }
    initVerifyTtdCanvas();
});

var verifyCanvasHasStroke = false;
function initVerifyTtdCanvas() {
    var canvas = document.getElementById('verifyTtdCanvas');
    if (!canvas) return;
    var ctx = canvas.getContext('2d');
    ctx.strokeStyle = '#0f172a';
    ctx.lineWidth = 3;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    var drawing = false;
    function getPos(e) {
        var r = canvas.getBoundingClientRect();
        var clientX = e.touches ? e.touches[0].clientX : e.clientX;
        var clientY = e.touches ? e.touches[0].clientY : e.clientY;
        return { x: (clientX - r.left) * (canvas.width / r.width), y: (clientY - r.top) * (canvas.height / r.height) };
    }
    function start(e) { drawing = true; verifyCanvasHasStroke = true; var p = getPos(e); ctx.beginPath(); ctx.moveTo(p.x, p.y); e.preventDefault(); }
    function move(e) { if (!drawing) return; var p = getPos(e); ctx.lineTo(p.x, p.y); ctx.stroke(); e.preventDefault(); }
    function end() { drawing = false; }
    canvas.addEventListener('mousedown', start);
    canvas.addEventListener('mousemove', move);
    window.addEventListener('mouseup', end);
    canvas.addEventListener('touchstart', start, { passive: false });
    canvas.addEventListener('touchmove', move, { passive: false });
    canvas.addEventListener('touchend', end);
}

function clearVerifyTtdCanvas() {
    var canvas = document.getElementById('verifyTtdCanvas');
    if (!canvas) return;
    canvas.getContext('2d').clearRect(0, 0, canvas.width, canvas.height);
    verifyCanvasHasStroke = false;
    document.getElementById('verifyOfficerCanvasBase64').value = '';
}

function openVerifyOfficerTtdModal(id, nama, role) {
    document.getElementById('verifyOfficerId').value = id;
    document.getElementById('verifyOfficerName').innerText = nama;
    document.getElementById('verifyOfficerRole').innerText = role.toUpperCase();
    document.getElementById('verifyTtdFile').value = '';
    clearVerifyTtdCanvas();
    new bootstrap.Modal(document.getElementById('modalVerifyTtdOfficer')).show();
}

function prepareVerifyTtdSubmit() {
    var fileInput = document.getElementById('verifyTtdFile');
    if (verifyCanvasHasStroke) {
        var canvas = document.getElementById('verifyTtdCanvas');
        document.getElementById('verifyOfficerCanvasBase64').value = canvas.toDataURL('image/png');
        return true;
    }
    if (fileInput && fileInput.files && fileInput.files.length > 0) {
        return true;
    }
    alert('Harap gambar tanda tangan asli pada kanvas atau unggah file gambar TTD terlebih dahulu.');
    return false;
}

function openEditUserModal(data) {
    document.getElementById('editUserId').value = data.id || '';
    document.getElementById('editUserNama').value = data.nama_lengkap || '';
    document.getElementById('editUserNik').value = data.nik || '';
    document.getElementById('editUserUsername').value = data.username || '';
    document.getElementById('editUserRole').value = data.role || 'warga';
    document.getElementById('editUserStatus').value = data.status_akun || 'aktif';
    document.getElementById('editUserHp').value = data.no_hp || '';
    document.getElementById('editUserEmail').value = data.email || '';
    document.getElementById('editUserKelurahan').value = data.nama_kelurahan || 'Laikang';
    document.getElementById('editUserKecamatan').value = data.nama_kecamatan || 'Biringkanaya';
    document.getElementById('editUserRw').value = data.nomor_rw || '03';
    document.getElementById('editUserRt').value = data.nomor_rt || '01';
    document.getElementById('editUserKota').value = data.kota || 'Makassar';
    document.getElementById('editUserProvinsi').value = data.provinsi || 'Sulawesi Selatan';
    document.getElementById('editUserAlamat').value = data.alamat_domisili || data.alamat_ktp || '';
    var preview = document.getElementById('editUserTtdPreview');
    if (preview) {
        if (data.ttd_template) {
            preview.src = '../' + data.ttd_template;
            preview.style.display = 'inline-block';
        } else {
            preview.style.display = 'none';
        }
    }
    new bootstrap.Modal(document.getElementById('modalEditUser')).show();
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
