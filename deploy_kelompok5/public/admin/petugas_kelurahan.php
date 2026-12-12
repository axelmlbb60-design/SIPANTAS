<?php
$pageTitle = 'Kelola Petugas Kelurahan';
$pageHeading = 'Manajemen Akun Petugas Kelurahan';
require_once __DIR__ . '/header.php';

// Only Admin can access
if ($adminRole !== 'admin') {
    echo "<div class='alert alert-danger'>Hanya Administrator Sistem yang memiliki hak akses untuk mengelola akun Petugas Kelurahan.</div>";
    require_once __DIR__ . '/footer.php';
    exit;
}

$msg = '';
$msgType = '';

// Handle Tambah / Edit / Hapus Akun Petugas Kelurahan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_petugas') {
        $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? '');
        $nip = trim($_POST['nip'] ?? '');
        $nik = trim($_POST['nik'] ?? '');
        $noHp = trim($_POST['no_hp'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $jabatan = trim($_POST['jabatan'] ?? 'Staf Pelayanan Kelurahan');

        if (empty($namaLengkap) || empty($username) || empty($password)) {
            $msg = "Nama lengkap, username, dan kata sandi wajib diisi!";
            $msgType = 'danger';
        } else {
            try {
                // Cek apakah username sudah dipakai
                $check = $pdo->prepare("SELECT id FROM users WHERE username = ?");
                $check->execute([$username]);
                if ($check->fetch()) {
                    $msg = "Username '{$username}' sudah digunakan oleh pengguna lain. Silakan pilih username berbeda.";
                    $msgType = 'warning';
                } else {
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $dummyNik = !empty($nik) ? $nik : ('737101' . str_pad((string)rand(1000000000, 9999999999), 10, '0', STR_PAD_LEFT));

                    $stmt = $pdo->prepare("
                        INSERT INTO users 
                        (nik, nama_lengkap, username, nip, no_hp, email, password, role, status_akun, tipe_penduduk, kecamatan_id, kelurahan_id, pekerjaan, alamat_ktp, created_at, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'kelurahan', 'aktif', 'tetap', 1, 1, ?, 'Kantor Kelurahan Laikang', NOW(), NOW())
                    ");
                    $stmt->execute([$dummyNik, $namaLengkap, $username, $nip, $noHp, $email, $hash, $jabatan]);

                    // Audit Log
                    $newId = $pdo->lastInsertId();
                    $logStmt = $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (0, 'CREATE_OFFICER', ?, 'admin', ?, NOW())");
                    $logStmt->execute([$adminNama, "Administrator menambahkan akun Petugas Kelurahan baru: {$namaLengkap} (@{$username})"]);

                    $msg = "Akun Petugas Kelurahan baru berhasil ditambahkan! Petugas dapat langsung login menggunakan username '{$username}'.";
                    $msgType = 'success';
                }
            } catch (PDOException $e) {
                $msg = "Gagal menambahkan akun: " . $e->getMessage();
                $msgType = 'danger';
            }
        }
    } elseif ($action === 'update_petugas') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $nip = trim($_POST['nip'] ?? '');
        $nik = trim($_POST['nik'] ?? '');
        $noHp = trim($_POST['no_hp'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $jabatan = trim($_POST['jabatan'] ?? 'Staf Pelayanan Kelurahan');
        $newPassword = trim($_POST['new_password'] ?? '');

        if ($userId <= 0 || empty($namaLengkap) || empty($username)) {
            $msg = "Nama lengkap dan username wajib diisi!";
            $msgType = 'danger';
        } else {
            try {
                // Cek username duplicate pada user lain
                $check = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
                $check->execute([$username, $userId]);
                if ($check->fetch()) {
                    $msg = "Username '{$username}' sudah digunakan oleh pengguna lain.";
                    $msgType = 'warning';
                } else {
                    if (!empty($newPassword)) {
                        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
                        $stmt = $pdo->prepare("
                            UPDATE users SET 
                                nama_lengkap = ?, username = ?, nip = ?, nik = ?, no_hp = ?, email = ?, pekerjaan = ?, password = ?, updated_at = NOW() 
                            WHERE id = ? AND role = 'kelurahan'
                        ");
                        $stmt->execute([$namaLengkap, $username, $nip, $nik, $noHp, $email, $jabatan, $hash, $userId]);
                    } else {
                        $stmt = $pdo->prepare("
                            UPDATE users SET 
                                nama_lengkap = ?, username = ?, nip = ?, nik = ?, no_hp = ?, email = ?, pekerjaan = ?, updated_at = NOW() 
                            WHERE id = ? AND role = 'kelurahan'
                        ");
                        $stmt->execute([$namaLengkap, $username, $nip, $nik, $noHp, $email, $jabatan, $userId]);
                    }

                    // Audit Log
                    $logStmt = $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (0, 'UPDATE_OFFICER', ?, 'admin', ?, NOW())");
                    $note = "Administrator memperbarui data akun Petugas Kelurahan ID #{$userId} ({$namaLengkap})" . (!empty($newPassword) ? " dan mereset kata sandi" : "");
                    $logStmt->execute([$adminNama, $note]);

                    $msg = "Data akun Petugas Kelurahan dan kata sandi berhasil diperbarui!";
                    $msgType = 'success';
                }
            } catch (PDOException $e) {
                $msg = "Gagal memperbarui data: " . $e->getMessage();
                $msgType = 'danger';
            }
        }
    } elseif ($action === 'delete_petugas') {
        $userId = (int)($_POST['user_id'] ?? 0);
        if ($userId > 0) {
            // Pastikan setidaknya tersisa 1 akun kelurahan
            $countKel = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'kelurahan'")->fetchColumn();
            if ($countKel <= 1) {
                $msg = "Tidak dapat menghapus akun ini karena sistem membutuhkan setidaknya 1 akun Petugas Kelurahan aktif.";
                $msgType = 'warning';
            } else {
                $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'kelurahan'")->execute([$userId]);
                $msg = "Akun Petugas Kelurahan berhasil dihapus dari sistem.";
                $msgType = 'warning';
            }
        }
    }
}

// Fetch all Petugas Kelurahan with search
$search = trim($_GET['search'] ?? '');
$sqlPetugas = "SELECT * FROM users WHERE role = 'kelurahan'";
$params = [];
if (!empty($search)) {
    $sqlPetugas .= " AND (nama_lengkap LIKE ? OR username LIKE ? OR nip LIKE ? OR nik LIKE ?)";
    $params = ["%$search%", "%$search%", "%$search%", "%$search%"];
}
$sqlPetugas .= " ORDER BY id ASC";
$stmt = $pdo->prepare($sqlPetugas);
$stmt->execute($params);
$petugasList = $stmt->fetchAll();
?>

<?php if (!empty($msg)): ?>
    <div class="alert alert-<?= $msgType ?> alert-dismissible fade show d-flex align-items-center mb-4" role="alert">
        <i class="fa-solid fa-circle-check me-2 fa-lg"></i>
        <div><?= htmlspecialchars($msg) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Banner Penjelasan Fitur -->
<div class="card-custom p-4 mb-4 border-0 shadow-sm" style="background: linear-gradient(135deg, #EFF6FF 0%, #DBEAFE 100%); border-left: 5px solid #2563EB !important;">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
        <div class="d-flex align-items-start gap-3">
            <div class="bg-primary text-white rounded-circle p-3 d-flex align-items-center justify-content-center flex-shrink-0 shadow-sm" style="width: 52px; height: 52px;">
                <i class="fa-solid fa-building-user fa-2xl"></i>
            </div>
            <div>
                <h6 class="fw-bold text-primary mb-1">
                    <i class="fa-solid fa-circle-info me-1"></i>Manajemen Akun Petugas Kelurahan Laikang
                </h6>
                <div class="small text-secondary mb-0">
                    Administrator Sistem memiliki wewenang penuh untuk <strong>menambahkan akun Petugas Kelurahan baru</strong> serta <strong>mengubah data profil dan mereset kata sandi</strong> petugas. Petugas Kelurahan bertugas memverifikasi surat permohonan tingkat akhir, menjadwalkan kehadiran fisik warga di kantor, serta memanggil antrean loket pelayanan.
                </div>
            </div>
        </div>
        <div class="flex-shrink-0 text-md-end">
            <button type="button" class="btn btn-primary btn-sm fw-bold px-3 py-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalTambahPetugas">
                <i class="fa-solid fa-user-plus me-1"></i>+ Tambah Petugas Kelurahan
            </button>
        </div>
    </div>
</div>

<!-- Search Toolbar -->
<div class="card-custom p-3 mb-4">
    <form method="GET" action="petugas_kelurahan.php" class="row g-2 align-items-center justify-content-between">
        <div class="col-md-6">
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-white"><i class="fa-solid fa-search text-muted"></i></span>
                <input type="text" name="search" class="form-control" placeholder="Cari nama petugas, username, NIP, atau NIK..." value="<?= htmlspecialchars($search) ?>">
            </div>
        </div>
        <div class="col-md-auto d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm">Cari</button>
            <?php if (!empty($search)): ?>
                <a href="petugas_kelurahan.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Daftar Petugas Kelurahan Cards -->
<div class="row g-4 mb-4">
    <?php if (empty($petugasList)): ?>
        <div class="col-12">
            <div class="card-custom p-4 text-center text-muted">
                Belum ada data Petugas Kelurahan yang terdaftar.
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($petugasList as $p): ?>
            <div class="col-md-6 col-lg-6">
                <div class="card-custom p-4 h-100 position-relative shadow-sm border">
                    <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-3">
                        <div class="d-flex align-items-center">
                            <div class="bg-primary-subtle text-primary rounded-circle p-3 me-3 d-flex align-items-center justify-content-center" style="width: 54px; height: 54px;">
                                <i class="fa-solid fa-landmark fa-xl"></i>
                            </div>
                            <div>
                                <span class="badge bg-primary text-white fw-semibold mb-1">Petugas Kelurahan</span>
                                <h5 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($p['nama_lengkap']) ?></h5>
                                <small class="text-muted"><?= htmlspecialchars($p['pekerjaan'] ?: 'Staf Pelayanan Kelurahan') ?></small>
                            </div>
                        </div>
                        <span class="badge bg-success-subtle text-success fw-bold">Aktif</span>
                    </div>

                    <div class="mb-3">
                        <div class="row g-2 small text-secondary">
                            <div class="col-5 fw-semibold">Username Login:</div>
                            <div class="col-7 text-dark fw-bold"><code><?= htmlspecialchars($p['username']) ?></code></div>

                            <div class="col-5 fw-semibold">NIP Pegawai:</div>
                            <div class="col-7 text-dark"><?= htmlspecialchars($p['nip'] ?: '-') ?></div>

                            <div class="col-5 fw-semibold">Nomor NIK:</div>
                            <div class="col-7 text-dark"><?= htmlspecialchars($p['nik'] ?: '-') ?></div>

                            <div class="col-5 fw-semibold">No. WhatsApp / HP:</div>
                            <div class="col-7 text-dark"><?= htmlspecialchars($p['no_hp'] ?: '-') ?></div>

                            <div class="col-5 fw-semibold">Email Dinas:</div>
                            <div class="col-7 text-dark"><?= htmlspecialchars($p['email'] ?: '-') ?></div>

                            <div class="col-5 fw-semibold">Wilayah Tugas:</div>
                            <div class="col-7 text-dark">Kelurahan Laikang, Biringkanaya</div>

                            <div class="col-5 fw-semibold">Status Sandi:</div>
                            <div class="col-7 text-success"><i class="fa-solid fa-shield-check me-1"></i>Terenkripsi Bcrypt</div>
                        </div>
                    </div>

                    <div class="mt-4 pt-3 border-top d-flex gap-2">
                        <button class="btn btn-outline-primary btn-sm flex-grow-1 fw-bold" 
                                onclick='openEditPetugasModal(<?= json_encode($p, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                            <i class="fa-solid fa-pen-to-square me-1"></i>Ubah Data &amp; Reset Password
                        </button>

                        <?php if (count($petugasList) > 1): ?>
                            <form method="POST" action="" onsubmit="return confirm('Hapus akun petugas kelurahan ini?');" style="display:inline;">
                                <input type="hidden" name="action" value="delete_petugas">
                                <input type="hidden" name="user_id" value="<?= $p['id'] ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm">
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

<!-- Modal Tambah Petugas Kelurahan -->
<div class="modal fade" id="modalTambahPetugas" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-user-plus me-2"></i>Tambah Akun Petugas Kelurahan Baru</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="add_petugas">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label small fw-bold">Nama Lengkap &amp; Gelar</label>
                            <input type="text" name="nama_lengkap" class="form-control form-control-sm" placeholder="Contoh: Drs. H. Mulyadi, M.Si" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold">Jabatan / Seksi</label>
                            <input type="text" name="jabatan" class="form-control form-control-sm" placeholder="Contoh: Kasi Pelayanan &amp; Kesejahteraan" value="Staf Pelayanan Kelurahan" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Username Login Web &amp; Aplikasi</label>
                            <input type="text" name="username" class="form-control form-control-sm" placeholder="Contoh: mulyadi_kelurahan" required>
                            <div class="text-muted" style="font-size: 11px;">Digunakan petugas untuk login ke portal.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Kata Sandi Awal</label>
                            <input type="text" name="password" class="form-control form-control-sm" value="kelurahan123" required>
                            <div class="text-muted" style="font-size: 11px;">Default: <code>kelurahan123</code> (dapat diganti kapan saja)</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold">NIP Pegawai (Opsional)</label>
                            <input type="text" name="nip" class="form-control form-control-sm" placeholder="Contoh: 19780512 200501 1 002">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nomor NIK (Opsional)</label>
                            <input type="text" name="nik" class="form-control form-control-sm" maxlength="16" placeholder="Contoh: 7371010303030002">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold">No. HP / WhatsApp Aktif</label>
                            <input type="text" name="no_hp" class="form-control form-control-sm" placeholder="Contoh: 081377788899" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Email Dinas (Opsional)</label>
                            <input type="email" name="email" class="form-control form-control-sm" placeholder="Contoh: mulyadi@laikang.makassar.go.id">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm fw-bold">
                        <i class="fa-solid fa-save me-1"></i>Simpan Akun Petugas
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Edit Petugas & Reset Password -->
<div class="modal fade" id="modalEditPetugas" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-user-pen me-2"></i>Perbarui Data &amp; Kata Sandi Petugas Kelurahan</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="action" value="update_petugas">
                <input type="hidden" name="user_id" id="editPetugasId">

                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label small fw-bold">Nama Lengkap &amp; Gelar</label>
                            <input type="text" name="nama_lengkap" id="editPetugasNama" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold">Jabatan / Seksi</label>
                            <input type="text" name="jabatan" id="editPetugasJabatan" class="form-control form-control-sm" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Username Login</label>
                            <input type="text" name="username" id="editPetugasUsername" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-danger">
                                <i class="fa-solid fa-key me-1"></i>Ganti Kata Sandi Baru
                            </label>
                            <input type="password" name="new_password" class="form-control form-control-sm" placeholder="Kosongkan jika tidak ingin mengubah kata sandi">
                            <div class="text-muted" style="font-size: 11px;">Masukkan sandi baru hanya jika ingin mereset password petugas.</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold">NIP Pegawai</label>
                            <input type="text" name="nip" id="editPetugasNip" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nomor NIK</label>
                            <input type="text" name="nik" id="editPetugasNik" class="form-control form-control-sm" maxlength="16">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold">No. HP / WhatsApp</label>
                            <input type="text" name="no_hp" id="editPetugasHp" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Email Dinas</label>
                            <input type="email" name="email" id="editPetugasEmail" class="form-control form-control-sm">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-dark btn-sm fw-bold">
                        <i class="fa-solid fa-check me-1"></i>Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openEditPetugasModal(data) {
    document.getElementById('editPetugasId').value = data.id || '';
    document.getElementById('editPetugasNama').value = data.nama_lengkap || '';
    document.getElementById('editPetugasJabatan').value = data.pekerjaan || 'Staf Pelayanan Kelurahan';
    document.getElementById('editPetugasUsername').value = data.username || '';
    document.getElementById('editPetugasNip').value = data.nip || '';
    document.getElementById('editPetugasNik').value = data.nik || '';
    document.getElementById('editPetugasHp').value = data.no_hp || '';
    document.getElementById('editPetugasEmail').value = data.email || '';

    var myModal = new bootstrap.Modal(document.getElementById('modalEditPetugas'));
    myModal.show();
}
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
