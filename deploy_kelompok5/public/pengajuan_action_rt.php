<?php
require_once 'config.php';
require_once 'fcm_helper.php';
require_once 'relocation_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responseJson(false, "Method tidak diizinkan", null, 405);
}

$pengajuanId = isset($_POST['pengajuan_id']) ? (int)$_POST['pengajuan_id'] : 0;
$action = isset($_POST['action']) ? trim($_POST['action']) : ''; // 'setujui' or 'tolak'
$petugasNama = isset($_POST['petugas_nama']) ? trim($_POST['petugas_nama']) : 'Ketua RT/RW';
$petugasId = isset($_POST['petugas_id']) ? (int)$_POST['petugas_id'] : 0;
$alasan = isset($_POST['alasan']) ? trim($_POST['alasan']) : '';
$signatureBase64 = isset($_POST['signature_base64']) ? trim($_POST['signature_base64']) : '';

if ($pengajuanId <= 0) {
    responseJson(false, "ID Pengajuan wajib diisi", null, 400);
}

if ($action !== 'setujui' && $action !== 'tolak') {
    responseJson(false, "Aksi tidak valid (pilih setujui atau tolak)", null, 400);
}

try {
    ensurePindahColumns($pdo);

    // Check current state of submission along with citizen's origin territorial data
    $stmtCheck = $pdo->prepare("
        SELECT p.id, p.status, p.nomor_surat, p.jenis_surat, p.user_id,
               p.asal_rt_id, p.asal_rw_id,
               u.rw_id, u.rt_id, u.nama_lengkap as nama_warga 
        FROM pengajuan_surat p 
        JOIN users u ON p.user_id = u.id 
        WHERE p.id = ?
    ");
    $stmtCheck->execute([$pengajuanId]);
    $current = $stmtCheck->fetch();

    if (!$current) {
        responseJson(false, "Data pengajuan tidak ditemukan", null, 404);
    }

    $originRtId = !empty($current['asal_rt_id']) ? (int)$current['asal_rt_id'] : (int)$current['rt_id'];
    $originRwId = !empty($current['asal_rw_id']) ? (int)$current['asal_rw_id'] : (int)$current['rw_id'];

    if ($petugasId > 0) {
        $offStmt = $pdo->prepare("SELECT role, rt_id, rw_id FROM users WHERE id = ? LIMIT 1");
        $offStmt->execute([$petugasId]);
        $officer = $offStmt->fetch(PDO::FETCH_ASSOC);
        if ($officer && in_array(strtolower($officer['role']), ['rt', 'rtrw'], true) && !empty($officer['rt_id']) && $originRtId > 0 && (int)$officer['rt_id'] !== $originRtId) {
            responseJson(false, "Surat ini hanya dapat diproses oleh Ketua RT asal pemohon.", null, 403);
        }
    }

    if ($action === 'setujui') {
        $signaturePath = null;

        // Save digital canvas signature if provided; otherwise attach saved RT template signature
        if (!empty($signatureBase64)) {
            $sigDir = __DIR__ . '/uploads/signatures';
            if (!is_dir($sigDir)) {
                mkdir($sigDir, 0777, true);
            }
            $cleaned = preg_replace('#^data:image/\w+;base64,#i', '', $signatureBase64);
            $sigData = base64_decode($cleaned);
            if ($sigData !== false) {
                $filename = 'sig_rt_' . $pengajuanId . '_' . time() . '.png';
                file_put_contents($sigDir . '/' . $filename, $sigData);
                $signaturePath = 'uploads/signatures/' . $filename;
            }
        }
        if (empty($signaturePath)) {
            $signaturePath = getOfficerSignatureTemplate($pdo, 'rt', $petugasId, $originRtId, $originRwId);
        }

        // Update status to 'menunggu_rw' (approved by RT, forwarded to Ketua RW)
        $newStatus = 'menunggu_rw';
        $stmtUpdate = $pdo->prepare("UPDATE pengajuan_surat SET status = ?, tanda_tangan_rt = COALESCE(?, tanda_tangan_rt), catatan_penolakan = NULL, updated_at = NOW() WHERE id = ?");
        $stmtUpdate->execute([$newStatus, $signaturePath, $pengajuanId]);

        // Audit log
        $stmtLog = $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (?, 'APPROVED_RT', ?, 'rt', 'Disetujui oleh Ketua RT dengan tanda tangan template resmi. Diteruskan ke Ketua RW.', NOW())");
        $stmtLog->execute([$pengajuanId, $petugasNama]);

        // Kirim notifikasi ke Ketua RW wilayah asal terkait
        notifyOfficerByWilayah(
            $pdo,
            'rw',
            $originRtId,
            $originRwId,
            '',
            '',
            "✍️ Surat Menunggu Persetujuan Ketua RW",
            "Surat {$current['nomor_surat']} (Warga {$current['nama_warga']}) telah disetujui Ketua RT ($petugasNama) dan menunggu persetujuan Ketua RW.",
            'pengajuan_rw',
            $pengajuanId
        );

        // Notifikasi ke warga pemohon
        createInAppNotification($pdo, $current['user_id'], "✅ Surat Disetujui & Ditandatangani Ketua RT", "Surat {$current['nomor_surat']} telah disetujui Ketua RT ($petugasNama) dan diteruskan ke Ketua RW.", 'pengajuan_disetujui_rt', $pengajuanId);

        responseJson(true, "Pengajuan surat berhasil disetujui oleh Ketua RT dan diteruskan ke Ketua RW", [
            'pengajuan_id' => $pengajuanId,
            'status' => $newStatus,
            'signature_path' => $signaturePath ? getBaseUrl() . '/' . $signaturePath : null
        ]);

    } else { // 'tolak'
        if (empty($alasan)) {
            responseJson(false, "Alasan penolakan wajib diisi oleh Ketua RT", null, 400);
        }

        $newStatus = 'ditolak_rt';
        $stmtUpdate = $pdo->prepare("UPDATE pengajuan_surat SET status = ?, catatan_penolakan = ?, updated_at = NOW() WHERE id = ?");
        $stmtUpdate->execute([$newStatus, $alasan, $pengajuanId]);

        if (stripos($current['jenis_surat'] ?? '', 'pindah') !== false) {
            $pdo->prepare("UPDATE users SET status_akun = 'aktif', updated_at = NOW() WHERE id = ? AND status_akun = 'proses_pindah'")
                ->execute([$current['user_id']]);
        }

        // Audit log
        $stmtLog = $pdo->prepare("INSERT INTO audit_log (pengajuan_id, action, actor_name, actor_role, notes, created_at) VALUES (?, 'REJECTED_RT', ?, 'rt', ?, NOW())");
        $stmtLog->execute([$pengajuanId, $petugasNama, "Ditolak oleh Ketua RT: " . $alasan]);

        // Kirim notifikasi ke Warga pemohon
        require_once 'fcm_helper.php';
        createInAppNotification($pdo, $current['user_id'], "❌ Pengajuan Ditolak Ketua RT", "Permohonan surat {$current['nomor_surat']} ditolak oleh Ketua RT. Alasan: " . $alasan, 'pengajuan_ditolak', $pengajuanId);

        responseJson(true, "Pengajuan berhasil ditolak dengan alasan tersimpan", [
            'pengajuan_id' => $pengajuanId,
            'status' => $newStatus,
            'catatan_penolakan' => $alasan
        ]);
    }

} catch (PDOException $e) {
    responseJson(false, "Database error: " . $e->getMessage(), null, 500);
}
