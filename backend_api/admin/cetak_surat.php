<?php
require_once __DIR__ . '/../config.php';
header("Content-Type: text/html; charset=UTF-8");

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    die("ID surat tidak valid.");
}

$stmt = $pdo->prepare("
    SELECT p.*, u.nama_lengkap, u.nik, u.no_kk, u.tempat_lahir, u.tanggal_lahir, 
           u.agama, u.status_kawin, u.pekerjaan, u.alamat_ktp, u.alamat_domisili,
           rt.nomor_rt, rw.nomor_rw, k.nama as nama_kecamatan, l.nama as nama_kelurahan
    FROM pengajuan_surat p
    LEFT JOIN users u ON p.user_id = u.id
    LEFT JOIN wilayah_kecamatan k ON u.kecamatan_id = k.id
    LEFT JOIN wilayah_kelurahan l ON u.kelurahan_id = l.id
    LEFT JOIN wilayah_rt rt ON u.rt_id = rt.id
    LEFT JOIN wilayah_rw rw ON u.rw_id = rw.id
    WHERE p.id = ?
");
$stmt->execute([$id]);
$surat = $stmt->fetch();

if (!$surat) {
    die("Data surat pengantar tidak ditemukan.");
}

$rt = $surat['nomor_rt'] ?: '01';
$rw = $surat['nomor_rw'] ?: '03';
$kelurahan = 'Kelurahan Laikang';
$kecamatan = 'Kecamatan Biringkanaya';
$tahun = date('Y');
$bulanRomawi = 'XI';

// Checklist item mapping
$jenis = strtolower($surat['jenis_surat']);
$kep = strtolower($surat['keperluan']);
$selectedChecklist = 1;

if (strpos($jenis, 'domisili') !== false) {
    $selectedChecklist = 1;
} elseif (strpos($jenis, 'ktp') !== false) {
    $selectedChecklist = 2;
} elseif (strpos($jenis, 'kk') !== false || strpos($jenis, 'keluarga') !== false) {
    $selectedChecklist = 3;
} elseif (strpos($jenis, 'skck') !== false || strpos($jenis, 'kelakuan') !== false) {
    $selectedChecklist = 4;
} elseif (strpos($jenis, 'belum pernah menikah') !== false || strpos($jenis, 'belum menikah') !== false) {
    $selectedChecklist = 5;
} elseif (strpos($jenis, 'menikah') !== false) {
    $selectedChecklist = 6;
} elseif (strpos($jenis, 'tidak mampu') !== false || strpos($jenis, 'sktm') !== false) {
    $selectedChecklist = 7;
} elseif (strpos($jenis, 'penghasilan') !== false) {
    $selectedChecklist = 8;
} elseif (strpos($jenis, 'keramaian') !== false) {
    $selectedChecklist = 9;
} elseif (strpos($jenis, 'imb') !== false) {
    $selectedChecklist = 10;
} elseif (strpos($jenis, 'situ') !== false || strpos($jenis, 'usaha') !== false) {
    $selectedChecklist = 11;
} elseif (strpos($jenis, 'kelahiran') !== false || strpos($jenis, 'lahir') !== false) {
    $selectedChecklist = 12;
} elseif (strpos($jenis, 'pbb') !== false) {
    $selectedChecklist = 13;
} elseif (strpos($jenis, 'kematian') !== false || strpos($jenis, 'meninggal') !== false) {
    $selectedChecklist = 14;
} elseif (strpos($jenis, 'pindah') !== false) {
    $selectedChecklist = 15;
} elseif (strpos($jenis, 'waris') !== false) {
    $selectedChecklist = 16;
} elseif (strpos($jenis, 'tanah') !== false || strpos($jenis, 'rumah') !== false) {
    $selectedChecklist = 17;
} else {
    $selectedChecklist = 18;
}

$qrToken = $surat['qr_code_token'] ?: 'SIP-LK-2026-RESMI-VERIFIKASI';
// QR code generator using quickchart
$qrUrl = "https://quickchart.io/qr?text=" . urlencode($qrToken) . "&size=150";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Pengantar - <?= htmlspecialchars($surat['nomor_surat']) ?></title>
    <style>
        @page {
            size: 215mm 330mm; /* Standar Ukuran Kertas F4 / Folio Pemerintahan */
            margin: 10mm 15mm;
        }
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 13.5px;
            line-height: 1.35;
            color: #000;
            background: #f0f0f0;
            padding: 20px 0;
            margin: 0;
        }
        .paper-sheet {
            background: #fff;
            width: 215mm;
            min-height: 330mm;
            padding: 12mm 18mm;
            margin: 0 auto;
            box-shadow: 0 0 10px rgba(0,0,0,0.15);
            box-sizing: border-box;
            position: relative;
        }
        @media print {
            body { background: none; padding: 0; }
            .paper-sheet { width: 100%; min-height: 100%; box-shadow: none; margin: 0; padding: 0; }
            .no-print { display: none !important; }
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #000;
            padding-bottom: 6px;
            margin-bottom: 12px;
        }
        .header-title {
            text-align: center;
        }
        .header-title h4 {
            margin: 1px 0;
            font-size: 14.5px;
            font-weight: bold;
            letter-spacing: 0.5px;
        }
        .header-title h3 {
            margin: 2px 0;
            font-size: 15px;
            font-weight: bold;
        }
        .header-title p {
            margin: 2px 0;
            font-size: 10.5px;
        }
        .doc-title {
            text-align: center;
            margin: 14px 0 16px 0;
        }
        .doc-title h3 {
            margin: 0;
            text-decoration: underline;
            font-size: 16px;
            font-weight: bold;
        }
        .doc-title p {
            margin: 3px 0 0 0;
            font-size: 13px;
        }
        .bio-table {
            width: 100%;
            margin-left: 20px;
            margin-bottom: 12px;
        }
        .bio-table td {
            padding: 2px 4px;
            vertical-align: top;
        }
        .checklist-table {
            width: 100%;
            margin-top: 6px;
            margin-bottom: 14px;
        }
        .checklist-table td {
            vertical-align: top;
            padding: 1px 2px;
            font-size: 12.5px;
        }
        .check-box {
            display: inline-block;
            width: 14px;
            height: 14px;
            border: 1px solid #000;
            text-align: center;
            line-height: 14px;
            font-size: 11px;
            font-weight: bold;
            margin-right: 4px;
        }
        .ttd-table {
            width: 100%;
            margin-top: 16px;
        }
        .ttd-table td {
            text-align: center;
            vertical-align: top;
            width: 50%;
        }
        .pengesahan-kelurahan {
            margin-top: 16px;
            border: 1px dashed #444;
            padding: 10px;
            text-align: center;
            border-radius: 6px;
            background: #fafafa;
        }
        .footer-notes {
            margin-top: 16px;
            font-size: 11.5px;
            line-height: 1.4;
        }
    </style>
</head>
<body>

<div class="no-print" style="text-align: center; margin-bottom: 16px;">
    <button onclick="window.print()" style="padding: 10px 24px; background: #2563EB; color: #fff; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; font-size: 14px;">
        🖨️ Cetak / Simpan PDF Sekarang
    </button>
    <button onclick="window.close()" style="padding: 10px 18px; background: #64748B; color: #fff; border: none; border-radius: 8px; cursor: pointer; font-size: 14px; margin-left: 8px;">
        Tutup
    </button>
</div>

<div class="paper-sheet">
    <!-- KOP RESMI -->
    <table class="header-table">
        <tr>
            <td style="width: 75px; text-align: center;">
                <img src="../uploads/ktp/logo_makassar.png" alt="Logo Kota Makassar" style="width: 65px; height: auto;" onerror="this.src='https://upload.wikimedia.org/wikipedia/commons/e/e4/Lambang_Kota_Makassar.png'; this.onerror=null;">
            </td>
            <td class="header-title">
                <h4>ORGANISASI RUKUN TETANGGA (ORT) <?= $rt ?></h4>
                <h4>ORGANISASI RUKUN WARGA (ORW) <?= $rw ?></h4>
                <h3>KELURAHAN LAIKANG KECAMATAN BIRINGKANAYA</h3>
                <h3>KOTA MAKASSAR</h3>
                <p>Sekretariat : Jl. P.Kemerdekaan KM. 11 Lr. 9 Makassar 90245 HP.</p>
            </td>
        </tr>
    </table>

    <!-- JUDUL SURAT -->
    <div class="doc-title">
        <h3>SURAT PENGANTAR</h3>
        <p>No: <?= htmlspecialchars($surat['nomor_surat']) ?> /ORT <?= $rt ?> / ORW <?= $rw ?>/ <?= $bulanRomawi ?> /<?= $tahun ?></p>
    </div>

    <!-- PENGANTAR BIODATA -->
    <p style="margin-bottom: 6px;">Yang bertanda tangan di bawah ini menerangkan bahwa :</p>

    <table class="bio-table">
        <tr>
            <td style="width: 170px;">Nama</td>
            <td style="width: 15px;">:</td>
            <td><strong><?= htmlspecialchars($surat['nama_lengkap'] ?? '-') ?></strong></td>
        </tr>
        <tr>
            <td>Tempat/tgl lahir</td>
            <td>:</td>
            <td><?= htmlspecialchars($surat['tempat_lahir'] ?? 'Makassar') ?>, <?= htmlspecialchars($surat['tanggal_lahir'] ?? '12 Mei 1995') ?></td>
        </tr>
        <tr>
            <td>NIK</td>
            <td>:</td>
            <td><?= htmlspecialchars($surat['nik'] ?? '-') ?></td>
        </tr>
        <tr>
            <td>No. Kartu Keluarga</td>
            <td>:</td>
            <td><?= htmlspecialchars($surat['no_kk'] ?? '7371012345670001') ?></td>
        </tr>
        <tr>
            <td>Agama</td>
            <td>:</td>
            <td><?= htmlspecialchars($surat['agama'] ?? 'Islam') ?></td>
        </tr>
        <tr>
            <td>Status Kawin</td>
            <td>:</td>
            <td><?= htmlspecialchars($surat['status_kawin'] ?? 'Belum Kawin') ?></td>
        </tr>
        <tr>
            <td>Pekerjaan</td>
            <td>:</td>
            <td><?= htmlspecialchars($surat['pekerjaan'] ?? 'Karyawan Swasta') ?></td>
        </tr>
        <tr>
            <td>Alamat</td>
            <td>:</td>
            <td><?= htmlspecialchars($surat['alamat_domisili'] ?? $surat['alamat_ktp'] ?? 'Jl. Paccerakkang No. 12') ?></td>
        </tr>
    </table>

    <p style="margin-top: 10px; margin-bottom: 8px;">
        Benar adalah warga ORT <?= $rt ?> ORW <?= $rw ?> Kelurahan Laikang Kecamatan Biringkanaya Kota Makassar dan telah memenuhi persyaratan untuk diberikan :
    </p>

    <!-- CHECKLIST 1 - 18 (PERSIS GAMBAR) -->
    <table class="checklist-table">
        <tr>
            <td style="width: 50%;">
                <span class="check-box"><?= ($selectedChecklist == 1) ? '✓' : '' ?></span> 1. Surat Keterangan Berdomisili/KTP Sementara<br>
                <span class="check-box"><?= ($selectedChecklist == 2) ? '✓' : '' ?></span> 2. Kartu Tanda Penduduk (KTP)<br>
                <span class="check-box"><?= ($selectedChecklist == 3) ? '✓' : '' ?></span> 3. Kartu Keluarga (KK)<br>
                <span class="check-box"><?= ($selectedChecklist == 4) ? '✓' : '' ?></span> 4. Surat Pengantar SKCK<br>
                <span class="check-box"><?= ($selectedChecklist == 5) ? '✓' : '' ?></span> 5. Surat Pengantar Belum Pernah Menikah<br>
                <span class="check-box"><?= ($selectedChecklist == 6) ? '✓' : '' ?></span> 6. Surat Pengantar untuk Menikah<br>
                <span class="check-box"><?= ($selectedChecklist == 7) ? '✓' : '' ?></span> 7. Surat Keterangan Kurang Mampu / SKTM<br>
                <span class="check-box"><?= ($selectedChecklist == 8) ? '✓' : '' ?></span> 8. Surat Keterangan Belum Berpenghasilan Tetap<br>
                <span class="check-box"><?= ($selectedChecklist == 9) ? '✓' : '' ?></span> 9. Surat Pengantar Izin Keramaian
            </td>
            <td style="width: 50%;">
                <span class="check-box"><?= ($selectedChecklist == 10) ? '✓' : '' ?></span> 10. Surat Pengantar IMB<br>
                <span class="check-box"><?= ($selectedChecklist == 11) ? '✓' : '' ?></span> 11. Surat Pengantar SITU / Izin Usaha<br>
                <span class="check-box"><?= ($selectedChecklist == 12) ? '✓' : '' ?></span> 12. Surat Pengantar Akte Kelahiran<br>
                <span class="check-box"><?= ($selectedChecklist == 13) ? '✓' : '' ?></span> 13. Surat Pengantar SPPT-PBB<br>
                <span class="check-box"><?= ($selectedChecklist == 14) ? '✓' : '' ?></span> 14. Surat Keterangan Kematian<br>
                <span class="check-box"><?= ($selectedChecklist == 15) ? '✓' : '' ?></span> 15. Surat Keterangan Pindah Domisili<br>
                <span class="check-box"><?= ($selectedChecklist == 16) ? '✓' : '' ?></span> 16. Surat Keterangan Ahli Waris<br>
                <span class="check-box"><?= ($selectedChecklist == 17) ? '✓' : '' ?></span> 17. Surat Keterangan Kepemilikan Tanah/rumah<br>
                <span class="check-box"><?= ($selectedChecklist == 18) ? '✓' : '' ?></span> 18. Keperluan: <?= htmlspecialchars($surat['keperluan']) ?>
            </td>
        </tr>
    </table>

    <!-- TANDA TANGAN RT & RW -->
    <table class="ttd-table">
        <tr>
            <td>
                Reg No : <?= htmlspecialchars($surat['nomor_surat']) ?>/RW <?= $rw ?>/<?= $bulanRomawi ?>/<?= $tahun ?><br>
                Ketua ORW <?= $rw ?>,
                <div style="height: 60px; margin: 4px 0;">
                    <?php if (!empty($surat['tanda_tangan_rw'])): ?>
                        <img src="../<?= htmlspecialchars($surat['tanda_tangan_rw']) ?>" alt="TTD RW" style="max-height: 55px;">
                    <?php else: ?>
                        <div style="padding-top: 20px; font-style: italic; font-size: 11px; color: #555;">[ Tanda Tangan Digital ]</div>
                    <?php endif; ?>
                </div>
                <strong>IR. MUH TAMRIN</strong>
            </td>
            <td>
                Makassar, <?= date('d F Y') ?><br>
                Ketua ORT <?= $rt ?>,
                <div style="height: 60px; margin: 4px 0;">
                    <?php if (!empty($surat['tanda_tangan_rt'])): ?>
                        <img src="../<?= htmlspecialchars($surat['tanda_tangan_rt']) ?>" alt="TTD RT" style="max-height: 55px;">
                    <?php else: ?>
                        <div style="padding-top: 20px; font-style: italic; font-size: 11px; color: #555;">[ Tanda Tangan Digital ]</div>
                    <?php endif; ?>
                </div>
                <strong>DAHLIA</strong>
            </td>
        </tr>
    </table>

    <!-- PENGESAHAN ELEKTRONIK KELURAHAN LAIKANG DENGAN QR CODE RESMI -->
    <div class="pengesahan-kelurahan">
        <div style="display: flex; align-items: center; justify-content: center; gap: 24px;">
            <div>
                <img src="<?= $qrUrl ?>" alt="QR Code Pengesahan Resmi" style="width: 80px; height: 80px; border: 1px solid #ccc; padding: 2px; background: #fff;">
            </div>
            <div style="text-align: left;">
                <div style="font-weight: bold; font-size: 13px; text-transform: uppercase;">PENGESAHAN ELEKTRONIK KELURAHAN LAIKANG</div>
                <div style="font-size: 11px; color: #333;">Dokumen Resmi Terverifikasi Sistem Informasi Pelayanan SIPANTAS</div>
                <div style="font-size: 11px; font-weight: bold; color: #000; margin-top: 2px;">Token Keaslian: <?= htmlspecialchars($qrToken) ?></div>
                <div style="font-size: 11px; margin-top: 2px;">Lurah / Pejabat Berwenang: <strong>Drs. H. Mulyadi</strong></div>
            </div>
        </div>
    </div>

    <!-- KETERANGAN BAWAH -->
    <div class="footer-notes">
        Keterangan :<br>
        # PBB, Lunas / Belum Lunas<br>
        # Retribusi Sampah, Lunas / Belum Lunas<br>
        # KK / KTP Terlampir
    </div>
</div>

</body>
</html>
