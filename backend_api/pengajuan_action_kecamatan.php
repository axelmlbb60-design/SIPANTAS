<?php
require_once 'config.php';
require_once 'fcm_helper.php';
require_once 'relocation_helper.php';

ensurePindahColumns($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responseJson(false, "Method tidak diizinkan", null, 405);
}

$pengajuanId = isset($_POST['pengajuan_id']) ? (int)$_POST['pengajuan_id'] : 0;
$action = isset($_POST['action']) ? trim($_POST['action']) : ''; // 'setujui' or 'tolak'
$petugasNama = isset($_POST['petugas_nama']) ? trim($_POST['petugas_nama']) : 'Petugas Kelurahan';
$alasan = isset($_POST['alasan']) ? trim($_POST['alasan']) : '';

// Jadwal Kedatangan dari Kelurahan
$jadwalHari = isset($_POST['jadwal_hari']) ? trim($_POST['jadwal_hari']) : '';
$jadwalTanggal = isset($_POST['jadwal_tanggal']) ? trim($_POST['jadwal_tanggal']) : '';
$jadwalWaktu = isset($_POST['jadwal_waktu']) ? trim($_POST['jadwal_waktu']) : '';
$catatanKelurahan = isset($_POST['catatan_kelurahan']) ? trim($_POST['catatan_kelurahan']) : '';

if ($pengajuanId <= 0) {
    responseJson(false, "ID Pengajuan wajib diisi", null, 400);
}

if ($action !== 'setujui' && $action !== 'tolak') {
    responseJson(false, "Aksi tidak valid (pilih setujui atau tolak)", null, 400);
}

try {
    $stmtCheck = $pdo->prepare("SELECT * FROM pengajuan_surat WHERE id = ?");
    $stmtCheck->execute([$pengajuanId]);
    $current = $stmtCheck->fetch();

    if (!$current) {
        responseJson(false, "Data pengajuan tidak ditemukan", null, 404);
    }

    if ($action === 'setujui') {
        $qrToken = 'SIPANTAS-' . date('Ymd') . '-' . str_pad($pengajuanId, 5, '0', STR_PAD_LEFT) . '-' . strtoupper(bin2hex(random_bytes(4)));
        $newStatus = 'siap_diambil';

        if (empty($jadwalTanggal)) {
            $jadwalTanggal = date('Y-m-d', strtotime('+1 weekday'));
        }
        if (empty($jadwalHari)) {
            $hariIndo = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
            $jadwalHari = $hariIndo[date('w', strtotime($jadwalTanggal))];
        }
        if (empty($jadwalWaktu)) {
            $jadwalWaktu = '09.00 – 11.00 WITA';
        }
        $kelLabel = !empty($current['asal_kelurahan'])
            ? (stripos($current['asal_kelurahan'], 'kelurahan') === false ? 'Kelurahan ' . $current['asal_kelurahan'] : $current['asal_kelurahan'])
            : 'Kelurahan Laikang';
        if (empty($catatanKelurahan)) {
            $catatanKelurahan = "Silakan datang ke Kantor {$kelLabel} dengan membawa dokumen asli KTP & KK untuk pengambilan berkas.";
        }

        $stmtUpdate = $pdo->prepare("
            UPDATE pengajuan_surat 
            SET status = ?, 
                qr_code_token = ?, 
                jadwal_hari_kedatangan = ?, 
                jadwal_tanggal_kedatangan = ?, 
                jadwal_waktu_kedatangan = ?, 
                catatan_kelurahan = ?, 
                tanggal_selesai = NOW(), 
                catatan_penolakan = NULL, 
                updated_at = NOW() 
            WHERE id = ?
        ");
        $stmtUpdate->execute([$newStatus, $qrToken, $jadwalHari, $jadwalTanggal, $jadwalWaktu, $catatanKelurahan, $pengajuanId]);

        $nomorLoket = isset($_POST['nomor_loket']) ? trim($_POST['nomor_loket']) : '2';
        $tiketNo = ensureAutoQueueForApprovedLetter($pdo, $pengajuanId, $jadwalTanggal, $jadwalWaktu, $nomorLoket);
        $queueInfo = $tiketNo ? " Nomor Antrean: $tiketNo (Loket $nomorLoket)." : "";

        // Audit log
        $stmtLog = $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (?, 'APPROVED_KELURAHAN', ?, 'kelurahan', ?, NOW())");
        $notes = "Surat telah disetujui & disahkan Kelurahan. Jadwal pengambilan: $jadwalHari, $jadwalTanggal ($jadwalWaktu).{$queueInfo} Token QR: $qrToken";
        $stmtLog->execute([$pengajuanId, $petugasNama, $notes]);

        // Notifikasi ke warga
        $notifBody = "Surat {$current['nomor_surat']} ({$current['jenis_surat']}) telah disahkan Kelurahan! Jadwal kedatangan Anda: Hari $jadwalHari, tanggal $jadwalTanggal pukul $jadwalWaktu di Kantor {$kelLabel}.{$queueInfo}";
        createInAppNotification($pdo, $current['user_id'], "🎉 Surat Selesai & Nomor Antrean Terbit", $notifBody, 'surat', $pengajuanId);

        // Otomatis pindahkan alamat & wilayah warga jika ini permohonan Pindah Domisili
        $relocatedAddress = processAutoRelocation($pdo, $pengajuanId, $petugasNama);

        responseJson(true, $relocatedAddress ? "Surat pindah domisili disahkan & alamat warga otomatis dipindahkan ke: $relocatedAddress.{$queueInfo}" : "Surat resmi berhasil disetujui, jadwal & nomor antrean warga telah ditetapkan.{$queueInfo}", [
            'pengajuan_id' => $pengajuanId,
            'status' => $newStatus,
            'qr_code_token' => $qrToken,
            'jadwal_hari' => $jadwalHari,
            'jadwal_tanggal' => $jadwalTanggal,
            'jadwal_waktu' => $jadwalWaktu,
            'nomor_tiket' => $tiketNo,
            'nomor_loket' => $nomorLoket,
            'catatan_kelurahan' => $catatanKelurahan,
            'relocated_address' => $relocatedAddress
        ]);

    } else { // 'tolak'
        if (empty($alasan)) {
            responseJson(false, "Alasan penolakan wajib diisi oleh pihak Kelurahan", null, 400);
        }

        $newStatus = 'ditolak_kelurahan';
        $stmtUpdate = $pdo->prepare("UPDATE pengajuan_surat SET status = ?, catatan_penolakan = ?, updated_at = NOW() WHERE id = ?");
        $stmtUpdate->execute([$newStatus, $alasan, $pengajuanId]);

        // Jika pindah domisili ditolak, kembalikan status_akun ke 'aktif'
        if (stripos($current['jenis_surat'] ?? '', 'pindah') !== false) {
            $pdo->prepare("UPDATE users SET status_akun = 'aktif', updated_at = NOW() WHERE id = ? AND status_akun = 'proses_pindah'")
                ->execute([$current['user_id']]);
        }

        // Audit log
        $stmtLog = $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (?, 'REJECTED_KELURAHAN', ?, 'kelurahan', ?, NOW())");
        $stmtLog->execute([$pengajuanId, $petugasNama, "Ditolak oleh Kelurahan: " . $alasan]);

        // Notifikasi ke warga
        createInAppNotification($pdo, $current['user_id'], "❌ Pengesahan Surat Ditolak", "Surat {$current['nomor_surat']} ditolak oleh Kelurahan. Catatan: $alasan", 'surat', $pengajuanId);

        responseJson(true, "Pengajuan ditolak oleh pihak Kelurahan", [
            'pengajuan_id' => $pengajuanId,
            'status' => $newStatus,
            'catatan_penolakan' => $alasan
        ]);
    }

} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
