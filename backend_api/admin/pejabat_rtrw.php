<?php
$pageTitle = 'Kelola Pejabat RT & RW';
$pageHeading = 'Manajemen Akun Pejabat RT & RW';
require_once __DIR__ . '/header.php';

// Only Admin can access
if ($adminRole !== 'admin') {
    echo "<div class='alert alert-danger'>Hanya Administrator Sistem yang memiliki hak akses untuk mengelola akun pejabat RT/RW.</div>";
    require_once __DIR__ . '/footer.php';
    exit;
}

$msg = '';
$msgType = '';

// Handle Tambah / Edit / Hapus Akun RT / RW
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // TAMBAH AKUN RT / RW BARU
    if ($action === 'add_pejabat') {
        $role = trim($_POST['role'] ?? 'rt');
        $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
        $nik = trim($_POST['nik'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? '');
        $noHp = trim($_POST['no_hp'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $nomorRw = trim($_POST['nomor_rw'] ?? '03');
        $nomorRt = trim($_POST['nomor_rt'] ?? '01');

        if (!in_array($role, ['rt', 'rw'])) {
            $role = 'rt';
        }

        if (empty($namaLengkap) || empty($nik) || empty($username) || empty($password)) {
            $msg = "Nama lengkap, NIK, username, dan kata sandi wajib diisi!";
            $msgType = 'danger';
        } elseif (strlen($nik) !== 16 || !ctype_digit($nik)) {
            $msg = "Nomor NIK harus terdiri dari 16 digit angka!";
            $msgType = 'danger';
        } else {
            try {
                // Cek apakah username sudah ada
                $checkUser = $pdo->prepare("SELECT id FROM users WHERE username = ?");
                $checkUser->execute([$username]);
                if ($checkUser->fetch()) {
                    $msg = "Username '{$username}' sudah digunakan. Silakan pilih username lain.";
                    $msgType = 'warning';
                } else {
                    // Cari atau buat nomor_rw di wilayah_rw
                    $rwStmt = $pdo->prepare("SELECT id FROM wilayah_rw WHERE nomor_rw = ? AND kelurahan_id = 1 LIMIT 1");
                    $rwStmt->execute([$nomorRw]);
                    $rwRow = $rwStmt->fetch();
                    if ($rwRow) {
                        $rwId = $rwRow['id'];
                    } else {
                        $insRw = $pdo->prepare("INSERT INTO wilayah_rw (kelurahan_id, nomor_rw) VALUES (1, ?)");
                        $insRw->execute([$nomorRw]);
                        $rwId = $pdo->lastInsertId();
                    }

                    $rtId = null;
                    if ($role === 'rt') {
                        // Cari atau buat nomor_rt di wilayah_rt
                        $rtStmt = $pdo->prepare("SELECT id FROM wilayah_rt WHERE nomor_rt = ? AND rw_id = ? LIMIT 1");
                        $rtStmt->execute([$nomorRt, $rwId]);
                        $rtRow = $rtStmt->fetch();
                        if ($rtRow) {
                            $rtId = $rtRow['id'];
                        } else {
                            $insRt = $pdo->prepare("INSERT INTO wilayah_rt (rw_id, nomor_rt) VALUES (?, ?)");
                            $insRt->execute([$rwId, $nomorRt]);
                            $rtId = $pdo->lastInsertId();
                        }
                    }

                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $wilayahLabel = ($role === 'rt') ? "RT {$nomorRt} / RW {$nomorRw}" : "RW {$nomorRw}";
                    $alamatTugas = "Wilayah Penugasan {$wilayahLabel}, Kelurahan Laikang";

                    $stmt = $pdo->prepare("
                        INSERT INTO users 
                        (nik, nama_lengkap, username, no_hp, email, password, role, status_akun, tipe_penduduk, kecamatan_id, kelurahan_id, rw_id, rt_id, alamat_ktp, alamat_domisili, created_at, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'aktif', 'tetap', 1, 1, ?, ?, ?, ?, NOW(), NOW())
                    ");
                    $stmt->execute([$nik, $namaLengkap, $username, $noHp, $email, $hash, $role, $rwId, $rtId, $alamatTugas, $alamatTugas]);

                    // Audit Log
                    $newId = $pdo->lastInsertId();
                    $roleLabel = ($role === 'rt') ? "Ketua RT {$nomorRt} / RW {$nomorRw}" : "Ketua RW {$nomorRw}";
                    $logStmt = $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (0, 'CREATE_OFFICER', ?, 'admin', ?, NOW())");
                    $logStmt->execute([$adminNama, "Administrator menambahkan akun {$roleLabel} baru: {$namaLengkap} (@{$username})"]);

                    $msg = "Akun {$roleLabel} baru ({$namaLengkap}) berhasil ditambahkan ke sistem! Pejabat bersangkutan dapat langsung login.";
                    $msgType = 'success';
                }
            } catch (PDOException $e) {
                $msg = "Gagal menambahkan akun pejabat: " . $e->getMessage();
                $msgType = 'danger';
            }
        }
    }

    // UPDATE DATA PEJABAT / RESET PASSWORD
    elseif ($action === 'update_pejabat') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
        $nik = trim($_POST['nik'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $noHp = trim($_POST['no_hp'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $newPassword = trim($_POST['new_password'] ?? '');

        if ($userId <= 0 || empty($namaLengkap) || empty($nik) || empty($username)) {
            $msg = "Nama lengkap, NIK, dan username wajib diisi!";
            $msgType = 'danger';
        } else {
            try {
                // Cek username duplicate
                $check = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
                $check->execute([$username, $userId]);
                if ($check->fetch()) {
                    $msg = "Username '{$username}' sudah digunakan oleh akun lain.";
                    $msgType = 'warning';
                } else {
                    if (!empty($newPassword)) {
                        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
                        $stmt = $pdo->prepare("UPDATE users SET nama_lengkap = ?, nik = ?, username = ?, no_hp = ?, email = ?, password = ?, updated_at = NOW() WHERE id = ?");
                        $stmt->execute([$namaLengkap, $nik, $username, $noHp, $email, $hash, $userId]);
                    } else {
                        $stmt = $pdo->prepare("UPDATE users SET nama_lengkap = ?, nik = ?, username = ?, no_hp = ?, email = ?, updated_at = NOW() WHERE id = ?");
                        $stmt->execute([$namaLengkap, $nik, $username, $noHp, $email, $userId]);
                    }

                    // Audit Log
                    $logStmt = $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (0, 'UPDATE_OFFICER', ?, 'admin', ?, NOW())");
                    $note = "Administrator memperbarui data akun pejabat ID #{$userId} ({$namaLengkap})" . (!empty($newPassword) ? " dan mereset kata sandi" : "");
                    $logStmt->execute([$adminNama, $note]);

                    $msg = "Data pejabat dan kata sandi berhasil diperbarui! Pejabat dapat langsung login menggunakan data terbaru.";
                    $msgType = 'success';
                }
            } catch (PDOException $e) {
                $msg = "Gagal memperbarui data: " . $e->getMessage();
                $msgType = 'danger';
            }
        }
    }

    // HAPUS AKUN PEJABAT
    elseif ($action === 'delete_pejabat') {
        $userId = (int)($_POST['user_id'] ?? 0);
        if ($userId > 0) {
            try {
                $stmtCheck = $pdo->prepare("SELECT role, nama_lengkap FROM users WHERE id = ?");
                $stmtCheck->execute([$userId]);
                $pejabat = $stmtCheck->fetch();

                if ($pejabat) {
                    $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
                    $logStmt = $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (0, 'DELETE_OFFICER', ?, 'admin', ?, NOW())");
                    $logStmt->execute([$adminNama, "Administrator menghapus akun pejabat {$pejabat['role']}: {$pejabat['nama_lengkap']}"]);

                    $msg = "Akun pejabat ({$pejabat['nama_lengkap']}) berhasil dihapus dari sistem.";
                    $msgType = 'warning';
                }
            } catch (PDOException $e) {
                $msg = "Gagal menghapus akun: " . $e->getMessage();
                $msgType = 'danger';
            }
        }
    }
}

// Fetch all RT & RW Accounts
$stmt = $pdo->query("
    SELECT u.*, rt.nomor_rt, rw.nomor_rw
    FROM users u
    LEFT JOIN wilayah_rt rt ON u.rt_id = rt.id
    LEFT JOIN wilayah_rw rw ON u.rw_id = rw.id
    WHERE u.role IN ('rt', 'rw')
    ORDER BY u.role ASC, rw.nomor_rw ASC, rt.nomor_rt ASC
");
$officers = $stmt->fetchAll();

$totalRt = 0;
$totalRw = 0;
foreach ($officers as $off) {
    if ($off['role'] === 'rt') $totalRt++;
    if ($off['role'] === 'rw') $totalRw++;
}
?>

<?php if (!empty($msg)): ?>
    <div class="alert alert-<?= $msgType ?> alert-dismissible fade show d-flex align-items-center mb-4" role="alert">
        <i class="fa-solid fa-circle-check me-2 fa-lg"></i>
        <div><?= htmlspecialchars($msg) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Banner Penjelasan & Tombol Tambah Pejabat -->
<div class="card-custom p-4 mb-4 border-0 shadow-sm" style="background: linear-gradient(135deg, #FFFBEB 0%, #FEF3C7 100%); border-left: 5px solid #F59E0B !important;">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
        <div class="d-flex align-items-start gap-3">
            <div class="bg-warning text-dark rounded-circle p-3 d-flex align-items-center justify-content-center flex-shrink-0 shadow-sm" style="width: 52px; height: 52px;">
                <i class="fa-solid fa-users-viewfinder fa-2xl"></i>
            </div>
            <div>
                <h6 class="fw-bold text-dark mb-1">
                    <i class="fa-solid fa-circle-info me-1 text-warning"></i>Manajemen Akun Pejabat RT &amp; RW
                </h6>
                <div class="small text-secondary mb-0">
                    <p class="mb-1">
                        1. <strong>Pergantian Pejabat:</strong> Apabila masa jabatan Ketua RT/RW berganti, Administrator cukup memperbarui nama, NIK, dan kata sandi melalui tombol <em>"Ubah Data &amp; Sandi"</em> tanpa perlu membuat akun baru agar riwayat surat tetap utuh.
                    </p>
                    <p class="mb-0">
                        2. <strong>Penambahan Akun Baru:</strong> Administrator juga dapat <strong>menambahkan akun Ketua RT atau Ketua RW baru</strong> untuk pemekaran wilayah atau penambahan RT/RW lainnya di Kelurahan Laikang melalui tombol <strong>"+ Tambah Akun RT / RW"</strong>.
                    </p>
                </div>
            </div>
        </div>
        <div class="flex-shrink-0 text-md-end">
            <button type="button" class="btn btn-warning btn-sm fw-bold px-3 py-2 shadow-sm text-dark" data-bs-toggle="modal" data-bs-target="#modalTambahPejabat">
                <i class="fa-solid fa-user-plus me-1"></i>+ Tambah Akun RT / RW
            </button>
        </div>
    </div>
</div>

<!-- Statistik Ringkas RT & RW -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-md-4">
        <div class="card-custom p-3 border-start border-4 border-warning shadow-sm">
            <div class="text-muted small fw-semibold">Total Pejabat Terdaftar</div>
            <div class="fs-4 fw-bold text-dark mt-1"><?= count($officers) ?> Akun</div>
            <small class="text-muted">Ketua RT &amp; Ketua RW Aktif</small>
        </div>
    </div>
    <div class="col-sm-6 col-md-4">
        <div class="card-custom p-3 border-start border-4 border-primary shadow-sm">
            <div class="text-muted small fw-semibold">Ketua Rukun Tetangga (RT)</div>
            <div class="fs-4 fw-bold text-primary mt-1"><?= $totalRt ?> Akun</div>
            <small class="text-muted">Persetujuan Surat Tahap 1</small>
        </div>
    </div>
    <div class="col-sm-6 col-md-4">
        <div class="card-custom p-3 border-start border-4 border-info shadow-sm">
            <div class="text-muted small fw-semibold">Ketua Rukun Warga (RW)</div>
            <div class="fs-4 fw-bold text-info mt-1"><?= $totalRw ?> Akun</div>
            <small class="text-muted">Persetujuan Surat Tahap 2</small>
        </div>
    </div>
</div>

<!-- Daftar Akun Pejabat RT / RW -->
<div class="row g-4">
    <?php if (empty($officers)): ?>
        <div class="col-12">
            <div class="card-custom p-4 text-center text-muted">
                Belum ada data akun pejabat RT/RW yang terdaftar.
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($officers as $off): ?>
            <?php 
                $isRt = ($off['role'] === 'rt');
                $badgeColor = $isRt ? 'warning' : 'info';
                $nomorRtVal = $off['nomor_rt'] ?: '01';
                $nomorRwVal = $off['nomor_rw'] ?: '03';
                $roleLabel = $isRt ? "Ketua Rukun Tetangga (RT {$nomorRtVal})" : "Ketua Rukun Warga (RW {$nomorRwVal})";
                $avatarIcon = $isRt ? 'fa-user-tie' : 'fa-user-shield';
                $wilayahLabel = $isRt ? "RT {$nomorRtVal} / RW {$nomorRwVal}" : "RW {$nomorRwVal}";
            ?>
            <div class="col-md-6 col-lg-6">
                <div class="card-custom p-4 h-100 position-relative shadow-sm border">
                    <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-3">
                        <div class="d-flex align-items-center">
                            <div class="bg-<?= $badgeColor ?>-subtle text-<?= $badgeColor ?> rounded-circle p-3 me-3 d-flex align-items-center justify-content-center" style="width: 54px; height: 54px;">
                                <i class="fa-solid <?= $avatarIcon ?> fa-xl"></i>
                            </div>
                            <div>
                                <span class="badge bg-<?= $badgeColor ?> text-dark fw-bold mb-1"><?= $roleLabel ?></span>
                                <h5 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($off['nama_lengkap']) ?></h5>
                                <small class="text-muted">Wilayah: <?= $wilayahLabel ?>, Kelurahan Laikang</small>
                            </div>
                        </div>
                        <span class="badge bg-success-subtle text-success fw-bold">Aktif</span>
                    </div>

                    <div class="mb-3">
                        <div class="row g-2 small text-secondary">
                            <div class="col-5 fw-semibold">Username Login:</div>
                            <div class="col-7 text-dark fw-bold"><code><?= htmlspecialchars($off['username'] ?? '-') ?></code></div>

                            <div class="col-5 fw-semibold">Nomor Induk (NIK):</div>
                            <div class="col-7 text-dark font-monospace"><?= htmlspecialchars($off['nik'] ?? '-') ?></div>

                            <div class="col-5 fw-semibold">No. WhatsApp / HP:</div>
                            <div class="col-7 text-dark"><?= htmlspecialchars($off['no_hp'] ?? '-') ?></div>

                            <div class="col-5 fw-semibold">Email:</div>
                            <div class="col-7 text-dark"><?= htmlspecialchars($off['email'] ?: '-') ?></div>

                            <div class="col-5 fw-semibold">Wilayah Tugas:</div>
                            <div class="col-7 text-dark fw-semibold"><?= $wilayahLabel ?>, Kelurahan Laikang</div>

                            <div class="col-5 fw-semibold">Keamanan Sandi:</div>
                            <div class="col-7 text-success"><i class="fa-solid fa-lock me-1"></i>Terenkripsi Bcrypt</div>
                        </div>
                    </div>

                    <div class="mt-4 pt-3 border-top d-flex gap-2">
                        <button class="btn btn-outline-primary btn-sm flex-grow-1 fw-bold" 
                                onclick='openEditModal(<?= json_encode($off, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                            <i class="fa-solid fa-pen-to-square me-1"></i>Ubah Data &amp; Sandi
                        </button>

                        <?php if (count($officers) > 2): ?>
                            <form method="POST" action="" onsubmit="return confirm('Hapus akun pejabat ini?');" style="display:inline;">
                                <input type="hidden" name="action" value="delete_pejabat">
                                <input type="hidden" name="user_id" value="<?= $off['id'] ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus Akun">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Modal Tambah Akun Pejabat RT / RW Baru -->
<div class="modal fade" id="modalTambahPejabat" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-warning text-dark">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-user-plus me-2"></i>Tambah Akun Pejabat RT / RW Baru</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="add_pejabat">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Pilih Jabatan / Peran</label>
                            <select name="role" id="addRoleSelect" class="form-select form-select-sm" onchange="toggleAddWilayah(this.value)" required>
                                <option value="rt" selected>Ketua Rukun Tetangga (RT)</option>
                                <option value="rw">Ketua Rukun Warga (RW)</option>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Nomor RW</label>
                            <input type="text" name="nomor_rw" class="form-control form-control-sm" maxlength="10" value="03" placeholder="03" required>
                        </div>

                        <div class="col-md-3" id="fieldNomorRt">
                            <label class="form-label small fw-bold">Nomor RT</label>
                            <input type="text" name="nomor_rt" class="form-control form-control-sm" maxlength="10" value="02" placeholder="02">
                        </div>

                        <div class="col-md-7">
                            <label class="form-label small fw-bold">Nama Lengkap Pejabat &amp; Gelar</label>
                            <input type="text" name="nama_lengkap" class="form-control form-control-sm" placeholder="Contoh: Muhammad Yusuf (Ketua RT 02)" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold">Nomor Induk Kependudukan (NIK) · 16 Digit</label>
                            <input type="text" name="nik" class="form-control form-control-sm" maxlength="16" placeholder="Contoh: 7371012304050001" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Username Login</label>
                            <input type="text" name="username" class="form-control form-control-sm" placeholder="Contoh: rt_02 atau rw_02" required>
                            <div class="text-muted" style="font-size: 11px;">Digunakan pejabat untuk login ke aplikasi SIPANTAS.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Kata Sandi Awal</label>
                            <input type="text" name="password" class="form-control form-control-sm" value="rt123" required>
                            <div class="text-muted" style="font-size: 11px;">Default: <code>rt123</code> atau <code>rw123</code> (dapat diubah kapan saja)</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold">No. HP / WhatsApp Aktif</label>
                            <input type="text" name="no_hp" class="form-control form-control-sm" placeholder="Contoh: 082188899900" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Email (Opsional)</label>
                            <input type="email" name="email" class="form-control form-control-sm" placeholder="Contoh: rt02.laikang@gmail.com">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light p-3">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-warning btn-sm fw-bold text-dark">
                        <i class="fa-solid fa-save me-1"></i>Simpan Akun Pejabat
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Edit Pejabat & Password -->
<div class="modal fade" id="modalEditPejabat" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h6 class="modal-title fw-bold" id="modalTitle">Perbarui Data Pejabat RT/RW</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="update_pejabat">
                <input type="hidden" name="user_id" id="modalUserId">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Nama Lengkap Pejabat Baru</label>
                        <input type="text" name="nama_lengkap" id="modalNama" class="form-control form-control-sm" required placeholder="Contoh: Dahlia (Ketua RT 01)">
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">NIK (16 Digit)</label>
                            <input type="text" name="nik" id="modalNik" class="form-control form-control-sm" maxlength="16" required placeholder="7371010202020001">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Username Login</label>
                            <input type="text" name="username" id="modalUsername" class="form-control form-control-sm" required placeholder="rt_01">
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Nomor WhatsApp / HP</label>
                            <input type="text" name="no_hp" id="modalNoHp" class="form-control form-control-sm" required placeholder="082155566677">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Email</label>
                            <input type="email" name="email" id="modalEmail" class="form-control form-control-sm" placeholder="rt01.laikang@gmail.com">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-danger">
                            <i class="fa-solid fa-key me-1"></i>Kata Sandi Baru (Opsional)
                        </label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light"><i class="fa-solid fa-lock text-muted"></i></span>
                            <input type="password" name="new_password" class="form-control" placeholder="Kosongkan jika tidak ingin mengubah password">
                        </div>
                        <div class="form-text text-muted" style="font-size: 11px;">Jika diisi, kata sandi akan otomatis dienkripsi dengan standar Bcrypt Hash.</div>
                    </div>
                </div>

                <div class="modal-footer bg-light p-3">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm fw-bold">
                        <i class="fa-solid fa-save me-1"></i>Simpan Perubahan Pejabat
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function toggleAddWilayah(role) {
    var fieldRt = document.getElementById('fieldNomorRt');
    if (role === 'rw') {
        fieldRt.style.display = 'none';
    } else {
        fieldRt.style.display = 'block';
    }
}

function openEditModal(data) {
    document.getElementById('modalUserId').value = data.id;
    document.getElementById('modalNama').value = data.nama_lengkap;
    document.getElementById('modalNik').value = data.nik || '';
    document.getElementById('modalUsername').value = data.username || '';
    document.getElementById('modalNoHp').value = data.no_hp || '';
    document.getElementById('modalEmail').value = data.email || '';
    
    var roleName = data.role === 'rt' ? 'Ketua RT' : 'Ketua RW';
    document.getElementById('modalTitle').innerText = 'Perbarui Data Pejabat ' + roleName;
    
    var myModal = new bootstrap.Modal(document.getElementById('modalEditPejabat'));
    myModal.show();
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
