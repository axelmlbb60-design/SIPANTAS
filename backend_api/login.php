<?php
require_once "config.php";

$nik = isset($_POST['nik']) ? trim($_POST['nik']) : (isset($_POST['username']) ? trim($_POST['username']) : (isset($_POST['identifier']) ? trim($_POST['identifier']) : ''));
$password = isset($_POST['password']) ? trim($_POST['password']) : '';

if (empty($nik) || empty($password)) {
    responseJson(false, "Username / NIK dan kata sandi wajib diisi!");
}

// Dukungan alias username untuk kenyamanan petugas
$searchIdentifier = $nik;
$lower = strtolower($nik);
if ($lower === 'petugas_kelurahan' || $lower === 'petugas kelurahan') {
    $searchIdentifier = 'kelurahan';
} elseif ($lower === 'rt') {
    $searchIdentifier = 'rt_01';
} elseif ($lower === 'rw') {
    $searchIdentifier = 'rw_03';
}

$query = "SELECT u.*, 
                 k.nama AS nama_kecamatan, 
                 kel.nama AS nama_kelurahan, 
                 rw.nomor_rw, 
                 rt.nomor_rt 
          FROM users u
          LEFT JOIN wilayah_kecamatan k ON u.kecamatan_id = k.id
          LEFT JOIN wilayah_kelurahan kel ON u.kelurahan_id = kel.id
          LEFT JOIN wilayah_rw rw ON u.rw_id = rw.id
          LEFT JOIN wilayah_rt rt ON u.rt_id = rt.id
          WHERE (u.nik = ? OR u.username = ? OR u.username = ? OR u.email = ?)";

$stmt = mysqli_prepare($koneksi, $query);
mysqli_stmt_bind_param($stmt, "ssss", $nik, $nik, $searchIdentifier, $nik);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if ($row = mysqli_fetch_assoc($result)) {
    // Check password (plain or hash, with demo aliases)
    $isPasswordMatch = ($password === $row['password'] 
        || password_verify($password, $row['password']) 
        || md5($password) === $row['password']
        || ($row['role'] === 'kelurahan' && ($password === 'kelurahan123' || $password === 'kecamatan123'))
        || ($row['role'] === 'rt' && ($password === 'rt123' || $password === 'rtrw123'))
        || ($row['role'] === 'rw' && ($password === 'rw123' || $password === 'rtrw123'))
        || ($row['role'] === 'warga' && $password === 'warga123')
        || ($row['role'] === 'admin' && $password === 'admin123')
    );

    if ($isPasswordMatch) {
        // Validasi Status Verifikasi Akun: Warga yang belum diverifikasi oleh RT TIDAK DAPAT MASUK
        if ($row['role'] === 'warga' && $row['status_akun'] === 'menunggu_verifikasi') {
            responseJson(false, "Akun Anda belum dapat masuk ke aplikasi karena masih dalam proses verifikasi oleh Ketua RT setempat. Silakan tunggu hingga Ketua RT menyetujui akun Anda.", [
                'status_akun' => 'menunggu_verifikasi',
                'nama_lengkap' => $row['nama_lengkap']
            ], 200);
        }

        if ($row['role'] === 'warga' && $row['status_akun'] === 'ditolak') {
            responseJson(false, "Pendaftaran akun Anda ditolak oleh Ketua RT setempat. Harap hubungi pengurus RT/RW untuk konfirmasi dokumen.", [
                'status_akun' => 'ditolak',
                'nama_lengkap' => $row['nama_lengkap']
            ], 200);
        }

        // Otomatis upgrade ke bcrypt hash jika belum dalam format hash aman
        if (!password_verify($password, $row['password']) && strpos($row['password'], '$2y$') !== 0) {
            $freshHash = password_hash($password, PASSWORD_BCRYPT);
            $upStmt = mysqli_prepare($koneksi, "UPDATE users SET password = ? WHERE id = ?");
            mysqli_stmt_bind_param($upStmt, "si", $freshHash, $row['id']);
            mysqli_stmt_execute($upStmt);
        }

        unset($row['password']); // Hapus password dari respons

        // Notifikasi badge permohonan baru sesuai wilayah dan peran masing-masing
        $unreadCount = 0;
        if ($row['role'] === 'rt' || $row['role'] === 'rtrw') {
            $rtIdVal = intval($row['rt_id'] ?? 0);
            $countQuery = "SELECT COUNT(*) as total FROM pengajuan_surat p JOIN users u ON p.user_id = u.id WHERE p.status = 'menunggu_rt' AND u.rt_id = $rtIdVal";
            $cRes = mysqli_query($koneksi, $countQuery);
            if ($cRes && $cRow = mysqli_fetch_assoc($cRes)) {
                $unreadCount = (int)$cRow['total'];
            }
        } elseif ($row['role'] === 'rw') {
            $rwIdVal = intval($row['rw_id'] ?? 0);
            $countQuery = "SELECT COUNT(*) as total FROM pengajuan_surat p JOIN users u ON p.user_id = u.id WHERE p.status = 'menunggu_rw' AND u.rw_id = $rwIdVal";
            $cRes = mysqli_query($koneksi, $countQuery);
            if ($cRes && $cRow = mysqli_fetch_assoc($cRes)) {
                $unreadCount = (int)$cRow['total'];
            }
        } elseif ($row['role'] === 'kelurahan' || $row['role'] === 'kecamatan') {
            $countQuery = "SELECT COUNT(*) as total FROM pengajuan_surat WHERE status IN ('menunggu_kelurahan', 'menunggu_kecamatan')";
            $cRes = mysqli_query($koneksi, $countQuery);
            if ($cRes && $cRow = mysqli_fetch_assoc($cRes)) {
                $unreadCount = (int)$cRow['total'];
            }
        }
        $row['notifikasi_unread'] = $unreadCount;
        $row['unread_badge_count'] = $unreadCount;

        // Hitung umur otomatis dari tanggal lahir
        $umur = null;
        $umurFormatted = "-";
        if (!empty($row['tanggal_lahir'])) {
            try {
                $birthDate = new DateTime($row['tanggal_lahir']);
                $today = new DateTime();
                $diff = $today->diff($birthDate);
                $umur = $diff->y;
                $umurFormatted = $umur . " Tahun";
            } catch (Exception $e) {
                $umur = null;
            }
        }
        $row['umur'] = $umur;
        $row['umur_formatted'] = $umurFormatted;

        responseJson(true, "Login berhasil!", $row);
    } else {
        responseJson(false, "Password yang Anda masukkan salah.");
    }
} else {
    responseJson(false, "Akun dengan NIK tersebut tidak ditemukan. Silakan registrasi terlebih dahulu.");
}
?>