<?php
$pageTitle = 'Pangkalan Data Warga (KK)';
$pageHeading = 'Pangkalan Data Warga (Kartu Keluarga)';
require_once __DIR__ . '/header.php';

$msg = '';
$msgType = '';

// Handle Tambah / Edit / Hapus Data Warga KK
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_warga' || $action === 'edit_warga') {
        $noKk = trim($_POST['no_kk'] ?? '');
        $nik = trim($_POST['nik'] ?? '');
        $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
        $jenisKelamin = trim($_POST['jenis_kelamin'] ?? 'Laki-laki');
        $tempatLahir = trim($_POST['tempat_lahir'] ?? 'Makassar');
        $tanggalLahir = trim($_POST['tanggal_lahir'] ?? '2000-01-01');
        $agama = trim($_POST['agama'] ?? 'Islam');
        $pendidikan = trim($_POST['pendidikan'] ?? 'S1 / Sarjana');
        $pekerjaan = trim($_POST['jenis_pekerjaan'] ?? 'Wiraswasta');
        $statusPerkawinan = trim($_POST['status_perkawinan'] ?? 'Belum Kawin');
        $statusHubungan = trim($_POST['status_hubungan_keluarga'] ?? 'Kepala Keluarga');
        $alamat = trim($_POST['alamat_lengkap'] ?? 'Jl. Poros Laikang');
        $rt = trim($_POST['rt_nomor'] ?? '01');
        $rw = trim($_POST['rw_nomor'] ?? '03');
        $kelurahan = trim($_POST['kelurahan'] ?? 'Laikang');
        $kecamatan = trim($_POST['kecamatan'] ?? 'Biringkanaya');
        $kota = trim($_POST['kota'] ?? 'Makassar');
        $provinsi = trim($_POST['provinsi'] ?? 'Sulawesi Selatan');
        $namaAyah = trim($_POST['nama_ayah'] ?? '-');
        $namaIbu = trim($_POST['nama_ibu'] ?? '-');

        if (empty($nik) || empty($noKk) || empty($namaLengkap)) {
            $msg = "NIK, No. KK, dan Nama Lengkap wajib diisi!";
            $msgType = 'danger';
        } elseif (strlen($nik) !== 16 || !ctype_digit($nik)) {
            $msg = "NIK harus terdiri dari 16 digit angka!";
            $msgType = 'danger';
        } elseif (strlen($noKk) !== 16 || !ctype_digit($noKk)) {
            $msg = "Nomor Kartu Keluarga (KK) harus terdiri dari 16 digit angka!";
            $msgType = 'danger';
        } else {
            try {
                if ($action === 'add_warga') {
                    // Cek apakah NIK sudah ada
                    $check = $pdo->prepare("SELECT id FROM data_warga_kk WHERE nik = ?");
                    $check->execute([$nik]);
                    if ($check->fetch()) {
                        $msg = "NIK {$nik} sudah terdaftar di database Kartu Keluarga!";
                        $msgType = 'warning';
                    } else {
                        // Simpan ke data_warga_kk
                        $stmt = $pdo->prepare("
                            INSERT INTO data_warga_kk 
                            (no_kk, nik, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, pendidikan, jenis_pekerjaan, status_perkawinan, status_hubungan_keluarga, kewarganegaraan, alamat_lengkap, rt_nomor, rw_nomor, kelurahan, kecamatan, kota, provinsi, nama_ayah, nama_ibu)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'WNI', ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $noKk, $nik, $namaLengkap, $jenisKelamin, $tempatLahir, $tanggalLahir, 
                            $agama, $pendidikan, $pekerjaan, $statusPerkawinan, $statusHubungan, 
                            $alamat, $rt, $rw, $kelurahan, $kecamatan, $kota, $provinsi, $namaAyah, $namaIbu
                        ]);

                        // Sinkronkan juga ke data_penduduk
                        $stmtPenduduk = $pdo->prepare("
                            INSERT INTO data_penduduk (nik, no_kk, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, pendidikan, pekerjaan, status_kawin, alamat_ktp, rt_nomor, rw_nomor, kelurahan, kecamatan)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE no_kk = VALUES(no_kk), nama_lengkap = VALUES(nama_lengkap), pekerjaan = VALUES(pekerjaan), pendidikan = VALUES(pendidikan), alamat_ktp = VALUES(alamat_ktp), rt_nomor = VALUES(rt_nomor), rw_nomor = VALUES(rw_nomor), kelurahan = VALUES(kelurahan), kecamatan = VALUES(kecamatan)
                        ");
                        $jkCode = ($jenisKelamin === 'Perempuan') ? 'P' : 'L';
                        $stmtPenduduk->execute([
                            $nik, $noKk, $namaLengkap, $jkCode, $tempatLahir, $tanggalLahir, 
                            $agama, $pendidikan, $pekerjaan, $statusPerkawinan, $alamat, $rt, $rw, $kelurahan, $kecamatan
                        ]);

                        $msg = "Data biodata warga {$namaLengkap} (NIK {$nik}) berhasil disimpan ke Pangkalan Data KK! Warga dapat melakukan registrasi di aplikasi menggunakan NIK ini agar datanya ditarik otomatis untuk diverifikasi Ketua RT.";
                        $msgType = 'success';
                    }
                } else {
                    // Update data_warga_kk
                    $wargaId = (int)($_POST['warga_id'] ?? 0);
                    $stmt = $pdo->prepare("
                        UPDATE data_warga_kk SET
                            no_kk = ?, nik = ?, nama_lengkap = ?, jenis_kelamin = ?, tempat_lahir = ?, tanggal_lahir = ?,
                            agama = ?, pendidikan = ?, jenis_pekerjaan = ?, status_perkawinan = ?, status_hubungan_keluarga = ?,
                            alamat_lengkap = ?, rt_nomor = ?, rw_nomor = ?, kelurahan = ?, kecamatan = ?, kota = ?, provinsi = ?, nama_ayah = ?, nama_ibu = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $noKk, $nik, $namaLengkap, $jenisKelamin, $tempatLahir, $tanggalLahir, 
                        $agama, $pendidikan, $pekerjaan, $statusPerkawinan, $statusHubungan, 
                        $alamat, $rt, $rw, $kelurahan, $kecamatan, $kota, $provinsi, $namaAyah, $namaIbu, $wargaId
                    ]);

                    // Update data_penduduk
                    $jkCode = ($jenisKelamin === 'Perempuan') ? 'P' : 'L';
                    $stmtPenduduk = $pdo->prepare("
                        UPDATE data_penduduk SET
                            no_kk = ?, nama_lengkap = ?, jenis_kelamin = ?, tempat_lahir = ?, tanggal_lahir = ?,
                            agama = ?, pendidikan = ?, pekerjaan = ?, status_kawin = ?, alamat_ktp = ?, rt_nomor = ?, rw_nomor = ?, kelurahan = ?, kecamatan = ?
                        WHERE nik = ?
                    ");
                    $stmtPenduduk->execute([
                        $noKk, $namaLengkap, $jkCode, $tempatLahir, $tanggalLahir,
                        $agama, $pendidikan, $pekerjaan, $statusPerkawinan, $alamat, $rt, $rw, $kelurahan, $kecamatan, $nik
                    ]);

                    // Sinkronkan juga ke users jika sudah punya akun
                    $pdo->prepare("
                        UPDATE users SET no_kk = ?, nama_lengkap = ?, jenis_kelamin = ?, tempat_lahir = ?, tanggal_lahir = ?, agama = ?, pendidikan = ?, pekerjaan = ?, status_kawin = ?, alamat_ktp = ?, kota = ?, provinsi = ?, updated_at = NOW()
                        WHERE nik = ?
                    ")->execute([$noKk, $namaLengkap, $jenisKelamin, $tempatLahir, $tanggalLahir, $agama, $pendidikan, $pekerjaan, $statusPerkawinan, $alamat, $kota, $provinsi, $nik]);

                    $msg = "Data Kartu Keluarga warga berhasil diperbarui!";
                    $msgType = 'success';
                }
            } catch (PDOException $e) {
                $msg = "Database Error: " . $e->getMessage();
                $msgType = 'danger';
            }
        }
    } elseif ($action === 'delete_warga') {
        $wargaId = (int)($_POST['warga_id'] ?? 0);
        $nikHapus = trim($_POST['nik'] ?? '');
        if ($wargaId > 0) {
            $pdo->prepare("DELETE FROM data_warga_kk WHERE id = ?")->execute([$wargaId]);
            if (!empty($nikHapus)) {
                $pdo->prepare("DELETE FROM data_penduduk WHERE nik = ?")->execute([$nikHapus]);
            }
            $msg = "Data warga berhasil dihapus dari database Kartu Keluarga.";
            $msgType = 'warning';
        }
    }
}

// Search & Filter
$search = trim($_GET['search'] ?? '');
$rtFilter = trim($_GET['rt'] ?? '');

$sql = "SELECT *, TIMESTAMPDIFF(YEAR, tanggal_lahir, CURDATE()) AS umur FROM data_warga_kk WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (nik LIKE ? OR no_kk LIKE ? OR nama_lengkap LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($rtFilter)) {
    $sql .= " AND rt_nomor = ?";
    $params[] = $rtFilter;
}

$sql .= " ORDER BY id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$wargaList = $stmt->fetchAll();

// Ambil hanya RW yang sudah memiliki akun pejabat aktif
$rwOptions = $pdo->query("
    SELECT DISTINCT rw.id, rw.nomor_rw
    FROM users u
    INNER JOIN wilayah_rw rw ON u.rw_id = rw.id
    WHERE LOWER(u.role) IN ('rw', 'rtrw') AND u.status_akun = 'aktif'
    ORDER BY rw.nomor_rw ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Ambil hanya RT yang sudah memiliki akun pejabat aktif
$rtOptions = $pdo->query("
    SELECT DISTINCT rt.id, rt.nomor_rt, rt.rw_id, rw.nomor_rw
    FROM users u
    INNER JOIN wilayah_rt rt ON u.rt_id = rt.id
    LEFT JOIN wilayah_rw rw ON rt.rw_id = rw.id
    WHERE LOWER(u.role) IN ('rt', 'rtrw') AND u.status_akun = 'aktif'
    ORDER BY rw.nomor_rw ASC, rt.nomor_rt ASC
")->fetchAll(PDO::FETCH_ASSOC);
?>

<?php if (!empty($msg)): ?>
    <div class="alert alert-<?= $msgType ?> alert-dismissible fade show d-flex align-items-center mb-4" role="alert">
        <i class="fa-solid fa-circle-check me-2 fa-lg"></i>
        <div><?= htmlspecialchars($msg) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Banner Penjelasan Alur Pendataan Warga Baru -->
<div class="card-custom p-4 mb-4 border-0 shadow-sm" style="background: linear-gradient(135deg, #F0FDF4 0%, #DCFCE7 100%); border-left: 5px solid #16A34A !important;">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
        <div class="d-flex align-items-start gap-3">
            <div class="bg-success text-white rounded-circle p-3 d-flex align-items-center justify-content-center flex-shrink-0 shadow-sm" style="width: 52px; height: 52px;">
                <i class="fa-brands fa-whatsapp fa-2xl"></i>
            </div>
            <div>
                <h6 class="fw-bold text-success-emphasis mb-1">
                    <i class="fa-solid fa-circle-info me-1"></i>Alur Pendataan Warga Baru (Foto KTP / KK via WhatsApp RT)
                </h6>
                <div class="small text-secondary mb-0">
                    <div class="mb-1">
                        1. Apabila ada warga baru datang / berdomisili di Kelurahan Laikang, <strong>Ketua RT setempat memfoto dokumen fisik KTP &amp; Kartu Keluarga</strong> warga lalu mengirimkannya langsung kepada <strong>Admin Sistem via WhatsApp</strong>.
                    </div>
                    <div>
                        2. Admin menginputkan data dari foto KTP/KK tersebut ke database ini melalui tombol <strong>"+ Tambah Data Warga Baru (KK)"</strong>. Setelah tersimpan, warga dapat mendaftar mandiri di aplikasi SIPANTAS dengan NIK yang telah dicocokkan otomatis.
                    </div>
                </div>
            </div>
        </div>
        <div class="flex-shrink-0 text-md-end">
            <button type="button" class="btn btn-success btn-sm fw-bold px-3 py-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalTambahWarga">
                <i class="fa-solid fa-user-plus me-1"></i>+ Tambah Data Warga Baru (KK)
            </button>
        </div>
    </div>
</div>

<!-- Tabel Pangkalan Data Master Kartu Keluarga -->
<div class="card-custom p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h5 class="fw-bold mb-0">Database Warga Kartu Keluarga (<?= count($wargaList) ?> Jiwa)</h5>
            <small class="text-muted">Kelurahan Laikang · Kecamatan Biringkanaya, Kota Makassar</small>
        </div>
        <div class="d-flex gap-2">
            <!-- Tombol Tambah Warga Baru -->
            <button type="button" class="btn btn-primary btn-sm fw-bold px-3" data-bs-toggle="modal" data-bs-target="#modalTambahWarga">
                <i class="fa-solid fa-user-plus me-1"></i>Tambah Warga Baru (KK)
            </button>
        </div>
    </div>

    <!-- Filter & Search Toolbar -->
    <form method="GET" action="warga_kk.php" class="row g-2 mb-3">
        <div class="col-md-6">
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-white"><i class="fa-solid fa-search text-muted"></i></span>
                <input type="text" name="search" class="form-control" placeholder="Cari NIK, Nomor KK, atau Nama Warga..." value="<?= htmlspecialchars($search) ?>">
            </div>
        </div>
        <div class="col-md-3">
            <select name="rt" class="form-select form-select-sm">
                <option value="">Semua RT (Kelurahan Laikang)</option>
                <option value="01" <?= ($rtFilter === '01') ? 'selected' : '' ?>>RT 01</option>
                <option value="02" <?= ($rtFilter === '02') ? 'selected' : '' ?>>RT 02</option>
                <option value="03" <?= ($rtFilter === '03') ? 'selected' : '' ?>>RT 03</option>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-1">
            <button type="submit" class="btn btn-secondary btn-sm flex-grow-1">Filter</button>
            <?php if (!empty($search) || !empty($rtFilter)): ?>
                <a href="warga_kk.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>No</th>
                    <th>Nama Lengkap &amp; NIK</th>
                    <th>No. Kartu Keluarga</th>
                    <th>JK</th>
                    <th>Tempat &amp; Tanggal Lahir (Umur)</th>
                    <th>Pendidikan &amp; Pekerjaan</th>
                    <th>Agama &amp; Status</th>
                    <th>Alamat (RT/RW)</th>
                    <th>Kelurahan</th>
                    <th>Kecamatan</th>
                    <th class="text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($wargaList)): ?>
                    <tr>
                        <td colspan="11" class="text-center py-4 text-muted">Tidak ada data warga Kartu Keluarga yang sesuai.</td>
                    </tr>
                <?php else: ?>
                    <?php $no = 1; foreach ($wargaList as $w): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($w['nama_lengkap']) ?></div>
                                <span class="badge bg-light text-secondary border font-monospace"><?= htmlspecialchars($w['nik']) ?></span>
                            </td>
                            <td>
                                <span class="font-monospace text-primary fw-semibold"><?= htmlspecialchars($w['no_kk']) ?></span>
                                <div class="text-muted" style="font-size: 11px;"><?= htmlspecialchars($w['status_hubungan_keluarga'] ?? 'Anggota') ?></div>
                            </td>
                            <td>
                                <?php if ($w['jenis_kelamin'] === 'Perempuan'): ?>
                                    <span class="badge bg-danger-subtle text-danger">P</span>
                                <?php else: ?>
                                    <span class="badge bg-primary-subtle text-primary">L</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= htmlspecialchars($w['tempat_lahir']) ?>, <?= date('d/m/Y', strtotime($w['tanggal_lahir'])) ?></div>
                                <span class="badge bg-success-subtle text-success fw-bold"><?= $w['umur'] ?> Tahun</span>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= htmlspecialchars($w['jenis_pekerjaan'] ?? '-') ?></div>
                                <small class="text-muted"><?= htmlspecialchars($w['pendidikan'] ?? '-') ?></small>
                            </td>
                            <td>
                                <div><?= htmlspecialchars($w['agama'] ?? 'Islam') ?></div>
                                <small class="text-muted"><?= htmlspecialchars($w['status_perkawinan'] ?? 'Belum Kawin') ?></small>
                            </td>
                            <td>
                                <div class="text-truncate" style="max-width: 180px;"><?= htmlspecialchars($w['alamat_lengkap']) ?></div>
                                <small class="text-primary fw-bold">RT <?= htmlspecialchars($w['rt_nomor']) ?> / RW <?= htmlspecialchars($w['rw_nomor']) ?></small>
                            </td>
                            <td><?= htmlspecialchars(!empty($w['kelurahan']) ? $w['kelurahan'] : 'Laikang') ?></td>
                            <td><?= htmlspecialchars(!empty($w['kecamatan']) ? $w['kecamatan'] : 'Biringkanaya') ?></td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-outline-primary" 
                                            onclick='editWargaModal(<?= json_encode($w, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </button>
                                    <form method="POST" action="warga_kk.php" onsubmit="return confirm('Hapus data warga ini dari database Kartu Keluarga?');" style="display:inline;">
                                        <input type="hidden" name="action" value="delete_warga">
                                        <input type="hidden" name="warga_id" value="<?= $w['id'] ?>">
                                        <input type="hidden" name="nik" value="<?= $w['nik'] ?>">
                                        <button type="submit" class="btn btn-outline-danger">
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

<!-- Modal Tambah Data Warga (Kartu Keluarga) -->
<div class="modal fade" id="modalTambahWarga" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-address-card me-2"></i>Tambah Data Warga Baru (Kartu Keluarga)</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="warga_kk.php">
                <input type="hidden" name="action" value="add_warga">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nomor Kartu Keluarga (KK) · 16 Digit</label>
                            <input type="text" name="no_kk" id="modalInputNoKk" class="form-control form-control-sm" maxlength="16" placeholder="Contoh: 7371012400010001" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nomor Induk Kependudukan (NIK) · 16 Digit</label>
                            <input type="text" name="nik" id="modalInputNik" class="form-control form-control-sm" maxlength="16" placeholder="Contoh: 7371471240100001" required>
                        </div>

                        <div class="col-md-8">
                            <label class="form-label small fw-bold">Nama Lengkap (Sesuai KTP/KK)</label>
                            <input type="text" name="nama_lengkap" id="modalInputNama" class="form-control form-control-sm" placeholder="Nama lengkap warga baru" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Jenis Kelamin</label>
                            <select name="jenis_kelamin" class="form-select form-select-sm" required>
                                <option value="Laki-laki">Laki-laki</option>
                                <option value="Perempuan">Perempuan</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Tempat Lahir</label>
                            <input type="text" name="tempat_lahir" class="form-control form-control-sm" value="Makassar" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Tanggal Lahir (Dasar Hitung Umur)</label>
                            <input type="date" name="tanggal_lahir" class="form-control form-control-sm" value="2004-01-10" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Agama</label>
                            <select name="agama" class="form-select form-select-sm">
                                <option value="Islam">Islam</option>
                                <option value="Kristen Protestan">Kristen Protestan</option>
                                <option value="Katolik">Katolik</option>
                                <option value="Hindu">Hindu</option>
                                <option value="Buddha">Buddha</option>
                                <option value="Khonghucu">Khonghucu</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Pendidikan Terakhir</label>
                            <select name="pendidikan" class="form-select form-select-sm">
                                <option value="SD / Sederajat">SD / Sederajat</option>
                                <option value="SMP / Sederajat">SMP / Sederajat</option>
                                <option value="SMA / SMK / Sederajat">SMA / SMK / Sederajat</option>
                                <option value="D3 / Diploma III">D3 / Diploma III</option>
                                <option value="Diploma IV / S1 (Sedang Menempuh)">Diploma IV / S1 (Sedang Menempuh)</option>
                                <option value="S1 / Sarjana" selected>S1 / Sarjana</option>
                                <option value="S2 / Magister">S2 / Magister</option>
                                <option value="S3 / Doktor">S3 / Doktor</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Jenis Pekerjaan</label>
                            <input type="text" name="jenis_pekerjaan" class="form-control form-control-sm" placeholder="Contoh: Mahasiswa / Wiraswasta" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Status Perkawinan</label>
                            <select name="status_perkawinan" class="form-select form-select-sm">
                                <option value="Belum Kawin" selected>Belum Kawin</option>
                                <option value="Kawin">Kawin</option>
                                <option value="Cerai Hidup">Cerai Hidup</option>
                                <option value="Cerai Mati">Cerai Mati</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Status Hubungan dalam Keluarga</label>
                            <select name="status_hubungan_keluarga" class="form-select form-select-sm">
                                <option value="Kepala Keluarga">Kepala Keluarga</option>
                                <option value="Istri">Istri</option>
                                <option value="Anak" selected>Anak</option>
                                <option value="Famili Lain">Famili Lain</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-bold">Alamat Lengkap Rumah di Kelurahan Laikang</label>
                            <input type="text" name="alamat_lengkap" id="modalInputAlamat" class="form-control form-control-sm" placeholder="Contoh: Jl. Poros Laikang Blok D No. 5" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nomor RT</label>
                            <select name="rt_nomor" id="modalSelectRt" class="form-select form-select-sm" required>
                                <?php if (empty($rtOptions)): ?>
                                    <option value="">Belum ada akun RT aktif</option>
                                <?php else: ?>
                                    <?php foreach ($rtOptions as $rtOpt): ?>
                                        <option value="<?= htmlspecialchars($rtOpt['nomor_rt']) ?>" data-rw="<?= htmlspecialchars($rtOpt['nomor_rw'] ?? '') ?>">
                                            RT <?= htmlspecialchars($rtOpt['nomor_rt']) ?><?= !empty($rtOpt['nomor_rw']) ? ' (RW ' . htmlspecialchars($rtOpt['nomor_rw']) . ')' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                            <div class="form-text" style="font-size: 11px;">Hanya menampilkan RT yang sudah memiliki akun aktif.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nomor RW</label>
                            <select name="rw_nomor" id="modalSelectRw" class="form-select form-select-sm" required>
                                <?php if (empty($rwOptions)): ?>
                                    <option value="">Belum ada akun RW aktif</option>
                                <?php else: ?>
                                    <?php foreach ($rwOptions as $rwOpt): ?>
                                        <option value="<?= htmlspecialchars($rwOpt['nomor_rw']) ?>">
                                            RW <?= htmlspecialchars($rwOpt['nomor_rw']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                            <div class="form-text" style="font-size: 11px;">Hanya menampilkan RW yang sudah memiliki akun aktif.</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nama Ayah (Opsional)</label>
                            <input type="text" name="nama_ayah" class="form-control form-control-sm" value="-">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nama Ibu (Opsional)</label>
                            <input type="text" name="nama_ibu" class="form-control form-control-sm" value="-">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm fw-bold">
                        <i class="fa-solid fa-save me-1"></i>Simpan ke Database KK
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Edit Data Warga -->
<div class="modal fade" id="modalEditWarga" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-pen-to-square me-2"></i>Perbarui Data Kartu Keluarga</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="warga_kk.php">
                <input type="hidden" name="action" value="edit_warga">
                <input type="hidden" name="warga_id" id="editWargaId" value="">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nomor Kartu Keluarga (KK)</label>
                            <input type="text" name="no_kk" id="editNoKk" class="form-control form-control-sm" maxlength="16" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">NIK</label>
                            <input type="text" name="nik" id="editNik" class="form-control form-control-sm" maxlength="16" required>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small fw-bold">Nama Lengkap</label>
                            <input type="text" name="nama_lengkap" id="editNama" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Jenis Kelamin</label>
                            <select name="jenis_kelamin" id="editJk" class="form-select form-select-sm" required>
                                <option value="Laki-laki">Laki-laki</option>
                                <option value="Perempuan">Perempuan</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Tempat Lahir</label>
                            <input type="text" name="tempat_lahir" id="editTempatLahir" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Tanggal Lahir</label>
                            <input type="date" name="tanggal_lahir" id="editTanggalLahir" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Agama</label>
                            <input type="text" name="agama" id="editAgama" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Pendidikan Terakhir</label>
                            <input type="text" name="pendidikan" id="editPendidikan" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Jenis Pekerjaan</label>
                            <input type="text" name="jenis_pekerjaan" id="editPekerjaan" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Status Perkawinan</label>
                            <select name="status_perkawinan" id="editStatusKawin" class="form-select form-select-sm">
                                <option value="Belum Kawin">Belum Kawin</option>
                                <option value="Kawin">Kawin</option>
                                <option value="Cerai Hidup">Cerai Hidup</option>
                                <option value="Cerai Mati">Cerai Mati</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Status Hubungan Keluarga</label>
                            <select name="status_hubungan_keluarga" id="editStatusHubungan" class="form-select form-select-sm">
                                <option value="Kepala Keluarga">Kepala Keluarga</option>
                                <option value="Istri">Istri</option>
                                <option value="Anak">Anak</option>
                                <option value="Famili Lain">Famili Lain</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Alamat Lengkap</label>
                            <input type="text" name="alamat_lengkap" id="editAlamat" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Nomor RT</label>
                            <input type="text" name="rt_nomor" id="editRt" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Nomor RW</label>
                            <input type="text" name="rw_nomor" id="editRw" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Kelurahan</label>
                            <input type="text" name="kelurahan" id="editKelurahan" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Kecamatan</label>
                            <input type="text" name="kecamatan" id="editKecamatan" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Kota / Kabupaten</label>
                            <input type="text" name="kota" id="editKota" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Provinsi</label>
                            <input type="text" name="provinsi" id="editProvinsi" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nama Ayah</label>
                            <input type="text" name="nama_ayah" id="editAyah" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Nama Ibu</label>
                            <input type="text" name="nama_ibu" id="editIbu" class="form-control form-control-sm">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-dark btn-sm fw-bold">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editWargaModal(data) {
    document.getElementById('editWargaId').value = data.id || '';
    document.getElementById('editNoKk').value = data.no_kk || '';
    document.getElementById('editNik').value = data.nik || '';
    document.getElementById('editNama').value = data.nama_lengkap || '';
    document.getElementById('editJk').value = data.jenis_kelamin || 'Laki-laki';
    document.getElementById('editTempatLahir').value = data.tempat_lahir || '';
    document.getElementById('editTanggalLahir').value = data.tanggal_lahir || '';
    document.getElementById('editAgama').value = data.agama || 'Islam';
    document.getElementById('editPendidikan').value = data.pendidikan || '';
    document.getElementById('editPekerjaan').value = data.jenis_pekerjaan || data.pekerjaan || '';
    document.getElementById('editStatusKawin').value = data.status_perkawinan || 'Belum Kawin';
    document.getElementById('editStatusHubungan').value = data.status_hubungan_keluarga || 'Anak';
    document.getElementById('editAlamat').value = data.alamat_lengkap || '';
    document.getElementById('editRt').value = data.rt_nomor || '01';
    document.getElementById('editRw').value = data.rw_nomor || '03';
    document.getElementById('editKelurahan').value = data.kelurahan || 'Laikang';
    document.getElementById('editKecamatan').value = data.kecamatan || 'Biringkanaya';
    document.getElementById('editKota').value = data.kota || 'Makassar';
    document.getElementById('editProvinsi').value = data.provinsi || 'Sulawesi Selatan';
    document.getElementById('editAyah').value = data.nama_ayah || '-';
    document.getElementById('editIbu').value = data.nama_ibu || '-';

    var myModal = new bootstrap.Modal(document.getElementById('modalEditWarga'));
    myModal.show();
}

function filterModalRtByRw() {
    var rwSelect = document.getElementById('modalSelectRw');
    var rtSelect = document.getElementById('modalSelectRt');
    if (!rwSelect || !rtSelect) return;

    var selectedRw = rwSelect.value;
    var firstVisible = null;
    Array.prototype.forEach.call(rtSelect.options, function(opt) {
        var optRw = opt.getAttribute('data-rw') || '';
        if (!opt.value) return;
        var match = (!selectedRw || !optRw || optRw === selectedRw);
        opt.hidden = !match;
        opt.disabled = !match;
        if (match && !firstVisible) {
            firstVisible = opt;
        }
    });
    if (firstVisible && (!rtSelect.selectedOptions.length || rtSelect.selectedOptions[0].disabled)) {
        rtSelect.value = firstVisible.value;
    }
}

document.addEventListener('DOMContentLoaded', function() {
    var rwSelect = document.getElementById('modalSelectRw');
    if (rwSelect) {
        rwSelect.addEventListener('change', filterModalRtByRw);
        filterModalRtByRw();
    }
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
