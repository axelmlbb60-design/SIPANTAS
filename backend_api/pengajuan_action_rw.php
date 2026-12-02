<?php
require_once 'config.php';
require_once 'fcm_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responseJson(false, "Method tidak diizinkan", null, 405);
}

$pengajuanId = isset($_POST['pengajuan_id']) ? (int)$_POST['pengajuan_id'] : 0;
$action = isset($_POST['action']) ? trim($_POST['action']) : ''; // 'setujui' or 'tolak'
$petugasNama = isset($_POST['petugas_nama']) ? trim($_POST['petugas_nama']) : 'Ketua RW';
$alasan = isset($_POST['alasan']) ? trim($_POST['alasan']) : '';
$signatureBase64 = isset($_POST['signature_base64']) ? trim($_POST['signature_base64']) : '';

if ($pengajuanId <= 0) {
    responseJson(false, "ID Pengajuan wajib diisi", null, 400);
}

if ($action !== 'setujui' && $action !== 'tolak') {
    responseJson(false, "Aksi tidak valid (pilih setujui atau tolak)", null, 400);
}

try {
    $stmtCheck = $pdo->prepare("SELECT id, status, nomor_surat, user_id FROM pengajuan_surat WHERE id = ?");
    $stmtCheck->execute([$pengajuanId]);
    $current = $stmtCheck->fetch();

    if (!$current) {
        responseJson(false, "Data pengajuan tidak ditemukan", null, 404);
    }

    if ($action === 'setujui') {
        $signaturePath = null;

        // Save digital canvas signature of RW if provided
        if (!empty($signatureBase64)) {
            $sigDir = __DIR__ . '/uploads/signatures';
            if (!is_dir($sigDir)) {
                mkdir($sigDir, 0777, true);
            }
            $cleaned = preg_replace('#^data:image/\w+;base64,#i', '', $signatureBase64);
            $sigData = base64_decode($cleaned);
            if ($sigData !== false) {
                $filename = 'sig_rw_' . $pengajuanId . '_' . time() . '.png';
                file_put_contents($sigDir . '/' . $filename, $sigData);
                $signaturePath = 'uploads/signatures/' . $filename;
            }
        }

        // Update status to 'menunggu_kelurahan' (or 'menunggu_kecamatan' for backwards compatibility)
        $newStatus = 'menunggu_kelurahan';
        $stmtUpdate = $pdo->prepare("UPDATE pengajuan_surat SET status = ?, tanda_tangan_rw = COALESCE(?, tanda_tangan_rw), catatan_penolakan = NULL, updated_at = NOW() WHERE id = ?");
        $stmtUpdate->execute([$newStatus, $signaturePath, $pengajuanId]);

        // Audit log
        $stmtLog = $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (?, 'APPROVED_RW', ?, 'rw', 'Disetujui oleh Ketua RW dengan tanda tangan digital kanvas. Diteruskan ke Kelurahan.', NOW())");
        $stmtLog->execute([$pengajuanId, $petugasNama]);

        // Kirim notifikasi ke Petugas Kelurahan
        $kelStmt = $pdo->prepare("SELECT id FROM users WHERE role IN ('kelurahan', 'kecamatan', 'admin') LIMIT 5");
        $kelStmt->execute();
        $kelList = $kelStmt->fetchAll();
        foreach ($kelList as $kel) {
            createInAppNotification($pdo, $kel['id'], "🏛️ Surat Siap Disahkan Kelurahan", "Surat {$current['nomor_surat']} telah disetujui Ketua RW ($petugasNama) dan menunggu pengesahan Kelurahan.", 'pengajuan_kelurahan', $pengajuanId);
        }

        // Kirim notifikasi ke warga pemohon
        createInAppNotification($pdo, $current['user_id'], "✅ Surat Disetujui Ketua RW", "Surat {$current['nomor_surat']} Anda telah disetujui Ketua RW ($petugasNama) dan sedang diteruskan ke Petugas Kelurahan untuk pengesahan akhir.", 'pengajuan_disetujui_rw', $pengajuanId);

        responseJson(true, "Pengajuan surat berhasil disetujui oleh Ketua RW dan diteruskan ke Kelurahan", [
            'pengajuan_id' => $pengajuanId,
            'status' => $newStatus,
            'signature_path' => $signaturePath ? getBaseUrl() . '/' . $signaturePath : null
        ]);

    } else { // 'tolak'
        if (empty($alasan)) {
            responseJson(false, "Alasan penolakan wajib diisi oleh Ketua RW", null, 400);
        }

        $newStatus = 'ditolak_rw';
        $stmtUpdate = $pdo->prepare("UPDATE pengajuan_surat SET status = ?, catatan_penolakan = ?, updated_at = NOW() WHERE id = ?");
        $stmtUpdate->execute([$newStatus, $alasan, $pengajuanId]);

        // Audit log
        $stmtLog = $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (?, 'REJECTED_RW', ?, 'rw', ?, NOW())");
        $stmtLog->execute([$pengajuanId, $petugasNama, "Ditolak oleh Ketua RW: " . $alasan]);

        // Kirim notifikasi ke Warga
        createInAppNotification($pdo, $current['user_id'], "❌ Pengajuan Ditolak Ketua RW", "Permohonan surat Anda {$current['nomor_surat']} ditolak oleh Ketua RW. Alasan: $alasan", 'pengajuan_ditolak', $pengajuanId);

        responseJson(true, "Pengajuan berhasil ditolak oleh Ketua RW", [
            'pengajuan_id' => $pengajuanId,
            'status' => $newStatus,
            'catatan_penolakan' => $alasan
        ]);
    }

} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
