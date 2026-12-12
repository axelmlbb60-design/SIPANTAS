<?php
require_once "config.php";
require_once "relocation_helper.php";
ensurePindahColumns($pdo);

$userId = isset($_REQUEST['user_id']) ? (int)$_REQUEST['user_id'] : 0;
if ($userId <= 0) {
    responseJson(false, "User ID wajib diisi!");
}

try {
    $stmt = $pdo->prepare("
        SELECT u.*,
               k.nama AS nama_kecamatan,
               kel.nama AS nama_kelurahan,
               rw.nomor_rw,
               rt.nomor_rt
        FROM users u
        LEFT JOIN wilayah_kecamatan k ON u.kecamatan_id = k.id
        LEFT JOIN wilayah_kelurahan kel ON u.kelurahan_id = kel.id
        LEFT JOIN wilayah_rw rw ON u.rw_id = rw.id
        LEFT JOIN wilayah_rt rt ON u.rt_id = rt.id
        WHERE u.id = ?
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        responseJson(false, "Pengguna tidak ditemukan");
    }

    unset($row['password']);

    if (!empty($row['foto_ktp'])) {
        $row['foto_ktp_url'] = getBaseUrl() . '/' . ltrim($row['foto_ktp'], '/');
    }
    if (!empty($row['foto_profil'])) {
        $row['foto_profil_url'] = getBaseUrl() . '/' . ltrim($row['foto_profil'], '/');
    }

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

    responseJson(true, "Profil berhasil dimuat", $row);
} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage());
}
