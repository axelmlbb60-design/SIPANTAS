<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../relocation_helper.php';
header("Content-Type: text/html; charset=UTF-8");

try {
    ensurePindahColumns($pdo);
} catch (Throwable $e) {
    // ignore
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    die("ID surat tidak valid.");
}

$stmt = $pdo->prepare("
    SELECT p.*, u.nama_lengkap, u.nik, u.no_kk, u.tempat_lahir, u.tanggal_lahir, 
           u.agama, u.status_kawin, u.pekerjaan, u.alamat_ktp, u.alamat_domisili,
           u.rt_id, u.rw_id, u.kelurahan_id, u.kecamatan_id, u.kota, u.provinsi,
           rt.nomor_rt, rw.nomor_rw, k.nama as nama_kecamatan, l.nama as nama_kelurahan
    FROM pengajuan_surat p
    LEFT JOIN users u ON p.user_id = u.id
    LEFT JOIN wilayah_kecamatan k ON COALESCE(p.asal_kecamatan_id, u.kecamatan_id) = k.id
    LEFT JOIN wilayah_kelurahan l ON COALESCE(p.asal_kelurahan_id, u.kelurahan_id) = l.id
    LEFT JOIN wilayah_rt rt ON COALESCE(p.asal_rt_id, u.rt_id) = rt.id
    LEFT JOIN wilayah_rw rw ON COALESCE(p.asal_rw_id, u.rw_id) = rw.id
    WHERE p.id = ?
");
$stmt->execute([$id]);
$surat = $stmt->fetch();

if (!$surat) {
    die("Data surat pengantar tidak ditemukan.");
}

$rt = !empty($surat['asal_rt']) ? $surat['asal_rt'] : ($surat['nomor_rt'] ?: '01');
$rw = !empty($surat['asal_rw']) ? $surat['asal_rw'] : ($surat['nomor_rw'] ?: '03');
$signerRtId = !empty($surat['asal_rt_id']) ? $surat['asal_rt_id'] : $surat['rt_id'];
$signerRwId = !empty($surat['asal_rw_id']) ? $surat['asal_rw_id'] : $surat['rw_id'];
$signerKelId = !empty($surat['asal_kelurahan_id']) ? $surat['asal_kelurahan_id'] : $surat['kelurahan_id'];
$alamatAsalSurat = !empty($surat['asal_alamat']) ? $surat['asal_alamat'] : ($surat['alamat_domisili'] ?? $surat['alamat_ktp'] ?? 'Jl. Paccerakkang No. 12');

$rawKel = !empty($surat['asal_kelurahan']) ? $surat['asal_kelurahan'] : (!empty($surat['nama_kelurahan']) ? $surat['nama_kelurahan'] : 'Laikang');
$rawKec = !empty($surat['asal_kecamatan']) ? $surat['asal_kecamatan'] : (!empty($surat['nama_kecamatan']) ? $surat['nama_kecamatan'] : 'Biringkanaya');
$kelurahan = (stripos($rawKel, 'kelurahan') === false) ? 'Kelurahan ' . $rawKel : $rawKel;
$kecamatan = (stripos($rawKec, 'kecamatan') === false) ? 'Kecamatan ' . $rawKec : $rawKec;
$kota = !empty($surat['asal_kota']) ? $surat['asal_kota'] : (!empty($surat['kota']) ? $surat['kota'] : 'Kota Makassar');
$kotaSingkat = trim(preg_replace('/^(kota|kabupaten|kab\.?)\s+/i', '', $kota)) ?: 'Makassar';

// Pejabat RT, RW, Lurah dinamis dari DB jika tersedia (untuk Pindah Domisili gunakan RT/RW/Kelurahan asal sebelum pindah)
$namaRt = 'DAHLIA';
if (!empty($signerRtId)) {
    $qRt = $pdo->prepare("SELECT nama_lengkap FROM users WHERE role IN ('rt','rtrw') AND rt_id = ? LIMIT 1");
    $qRt->execute([$signerRtId]);
    $rowRt = $qRt->fetchColumn();
    if ($rowRt) $namaRt = strtoupper(preg_replace('/\s*\(.*?\)\s*/', '', $rowRt));
}

$namaRw = 'IR. MUH TAMRIN';
if (!empty($signerRwId)) {
    $qRw = $pdo->prepare("SELECT nama_lengkap FROM users WHERE role IN ('rw','rtrw') AND rw_id = ? LIMIT 1");
    $qRw->execute([$signerRwId]);
    $rowRw = $qRw->fetchColumn();
    if ($rowRw) $namaRw = strtoupper(preg_replace('/\s*\(.*?\)\s*/', '', $rowRw));
}

$namaLurah = getKelurahanOfficerName($pdo, $signerKelId, 'Drs. H. Mulyadi');

$tahun = date('Y');
$romawiList = [1=>'I',2=>'II',3=>'III',4=>'IV',5=>'V',6=>'VI',7=>'VII',8=>'VIII',9=>'IX',10=>'X',11=>'XI',12=>'XII'];
$bulanRomawi = $romawiList[(int)date('n')] ?? 'XI';

// Checklist item mapping (1 - 11)
$jenis = strtolower($surat['jenis_surat']);
$selectedChecklist = 11;

if (strpos($jenis, 'domisili') !== false || strpos($jenis, 'ktp sementara') !== false) {
    $selectedChecklist = 1;
} elseif (strpos($jenis, 'skck') !== false || strpos($jenis, 'kelakuan') !== false || strpos($jenis, 'berkelakuan') !== false) {
    $selectedChecklist = 2;
} elseif (strpos($jenis, 'belum pernah menikah') !== false || strpos($jenis, 'belum menikah') !== false) {
    $selectedChecklist = 3;
} elseif (strpos($jenis, 'menikah') !== false) {
    $selectedChecklist = 4;
} elseif (strpos($jenis, 'tidak mampu') !== false || strpos($jenis, 'kurang mampu') !== false || strpos($jenis, 'sktm') !== false) {
    $selectedChecklist = 5;
} elseif (strpos($jenis, 'penghasilan') !== false) {
    $selectedChecklist = 6;
} elseif (strpos($jenis, 'keramaian') !== false) {
    $selectedChecklist = 7;
} elseif (strpos($jenis, 'pbb') !== false || strpos($jenis, 'sppt') !== false) {
    $selectedChecklist = 8;
} elseif (strpos($jenis, 'waris') !== false) {
    $selectedChecklist = 9;
} elseif (strpos($jenis, 'tanah') !== false || strpos($jenis, 'rumah') !== false) {
    $selectedChecklist = 10;
} else {
    $selectedChecklist = 11;
}

$qrToken = $surat['qr_code_token'] ?: 'SIP-LK-2026-RESMI-VERIFIKASI';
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
            margin: 12mm 16mm;
        }
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 13.5px;
            line-height: 1.4;
            color: #000;
            background: #f0f0f0;
            padding: 20px 0;
            margin: 0;
        }
        .paper-sheet {
            background: #fff;
            width: 215mm;
            min-height: 330mm;
            padding: 14mm 18mm;
            margin: 0 auto;
            box-shadow: 0 0 10px rgba(0,0,0,0.15);
            box-sizing: border-box;
            position: relative;
        }
        @media print {
            body { background: none; padding: 0; }
            .paper-sheet { width: 100%; min-height: auto; box-shadow: none; margin: 0; padding: 0; }
            .no-print { display: none !important; }
        }
        .header-table {
            width: 100%;
            border-bottom: 3px double #000;
            padding-bottom: 8px;
            margin-bottom: 12px;
            border-collapse: collapse;
        }
        .header-title {
            text-align: center;
        }
        .header-title h4 {
            margin: 1px 0;
            font-size: 14px;
            font-weight: bold;
            letter-spacing: 0.4px;
            text-transform: uppercase;
        }
        .header-title h3 {
            margin: 2px 0;
            font-size: 15px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .header-title p {
            margin: 2px 0 0 0;
            font-size: 11px;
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
        .prose-justify {
            text-align: justify;
            margin-bottom: 8px;
        }
        .bio-table {
            width: 100%;
            padding-left: 18px;
            margin-bottom: 12px;
            border-collapse: collapse;
        }
        .bio-table td {
            padding: 2.5px 4px;
            vertical-align: top;
        }
        .checklist-table {
            width: 100%;
            margin-top: 6px;
            margin-bottom: 14px;
            border-collapse: collapse;
        }
        .checklist-table td {
            vertical-align: top;
            padding: 2px 4px;
            font-size: 12.2px;
            line-height: 1.55;
        }
        .check-box {
            display: inline-block;
            width: 13px;
            height: 13px;
            border: 1px solid #000;
            text-align: center;
            line-height: 13px;
            font-size: 10.5px;
            font-weight: bold;
            margin-right: 4px;
            vertical-align: middle;
        }
        .ttd-table {
            width: 100%;
            margin-top: 18px;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .ttd-table td {
            text-align: center;
            vertical-align: top;
            width: 50%;
            padding: 0 10px;
        }
        .pengesahan-kelurahan {
            margin-top: 18px;
            border: 1px dashed #444;
            padding: 10px 14px;
            text-align: center;
            border-radius: 6px;
            background: #fafafa;
        }
        .footer-notes {
            margin-top: 16px;
            font-size: 11.5px;
            line-height: 1.45;
            text-align: justify;
        }
    </style>
</head>
<body>

<div class="no-print" style="text-align: center; margin-bottom: 16px;">
    <button onclick="window.print()" style="padding: 10px 24px; background: #2563EB; color: #fff; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; font-size: 14px;">
        🖨️ Cetak / Simpan PDF (F4)
    </button>
    <button onclick="window.close()" style="padding: 10px 18px; background: #64748B; color: #fff; border: none; border-radius: 8px; cursor: pointer; font-size: 14px; margin-left: 8px;">
        Tutup
    </button>
</div>

<div class="paper-sheet">
    <!-- KOP RESMI (CENTERED) -->
    <table class="header-table">
        <tr>
            <td style="width: 72px; text-align: center; vertical-align: middle;">
                <img src="../uploads/ktp/logo_makassar.png" alt="Logo Kota Makassar" style="width: 62px; height: auto;" onerror="this.src='https://upload.wikimedia.org/wikipedia/commons/e/e4/Lambang_Kota_Makassar.png'; this.onerror=null;">
            </td>
            <td class="header-title">
                <h4>ORGANISASI RUKUN TETANGGA (ORT) <?= htmlspecialchars($rt) ?></h4>
                <h4>ORGANISASI RUKUN WARGA (ORW) <?= htmlspecialchars($rw) ?></h4>
                <h3><?= htmlspecialchars(strtoupper($kelurahan)) ?> <?= htmlspecialchars(strtoupper($kecamatan)) ?></h3>
                <h3><?= htmlspecialchars(strtoupper($kota)) ?></h3>
                <p>Sekretariat : Jl. P. Kemerdekaan KM. 11 Lr. 9 Makassar 90245</p>
            </td>
            <td style="width: 72px;"></td>
        </tr>
    </table>

    <!-- JUDUL SURAT -->
    <div class="doc-title">
        <h3>SURAT PENGANTAR</h3>
        <p>No: <?= htmlspecialchars($surat['nomor_surat']) ?> / ORT <?= htmlspecialchars($rt) ?> / ORW <?= htmlspecialchars($rw) ?> / <?= $bulanRomawi ?> / <?= $tahun ?></p>
    </div>

    <!-- PENGANTAR BIODATA -->
    <p class="prose-justify">Yang bertanda tangan di bawah ini, Ketua ORT <?= htmlspecialchars($rt) ?> dan Ketua ORW <?= htmlspecialchars($rw) ?> <?= htmlspecialchars($kelurahan) ?> <?= htmlspecialchars($kecamatan) ?> <?= htmlspecialchars($kota) ?>, menerangkan dengan sebenarnya bahwa :</p>

    <table class="bio-table">
        <tr>
            <td style="width: 170px;">Nama</td>
            <td style="width: 15px;">:</td>
            <td><strong><?= htmlspecialchars($surat['nama_lengkap'] ?? '-') ?></strong></td>
        </tr>
        <tr>
            <td>Tempat / Tgl. Lahir</td>
            <td>:</td>
            <td><?= htmlspecialchars($surat['tempat_lahir'] ?? 'Makassar') ?>, <?= htmlspecialchars($surat['tanggal_lahir'] ?? '1995-05-12') ?></td>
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
            <td style="text-align: justify;"><?= htmlspecialchars($alamatAsalSurat) ?></td>
        </tr>
        <?php if (!empty($surat['pindah_kelurahan']) || !empty($surat['pindah_alamat_jalan'])): ?>
        <tr>
            <td>Tujuan Pindah</td>
            <td>:</td>
            <td style="text-align: justify;">
                <?= htmlspecialchars($surat['pindah_alamat_jalan'] ?: '-') ?>, RT <?= htmlspecialchars($surat['pindah_rt'] ?: '-') ?> / RW <?= htmlspecialchars($surat['pindah_rw'] ?: '-') ?>, Kel. <?= htmlspecialchars($surat['pindah_kelurahan'] ?: '-') ?>, Kec. <?= htmlspecialchars($surat['pindah_kecamatan'] ?: '-') ?>, <?= htmlspecialchars($surat['pindah_kota'] ?: '-') ?>, Prov. <?= htmlspecialchars($surat['pindah_provinsi'] ?: '-') ?>
            </td>
        </tr>
        <?php endif; ?>
    </table>

    <p class="prose-justify" style="margin-top: 10px; margin-bottom: 8px;">
        Benar adalah warga ORT <?= htmlspecialchars($rt) ?> ORW <?= htmlspecialchars($rw) ?> <?= htmlspecialchars($kelurahan) ?> <?= htmlspecialchars($kecamatan) ?> <?= htmlspecialchars($kota) ?> dan telah memenuhi persyaratan administrasi kependudukan untuk diberikan pelayanan berupa :
    </p>

    <!-- CHECKLIST 1 - 11 -->
    <table class="checklist-table">
        <tr>
            <td style="width: 50%;">
                <span class="check-box"><?= ($selectedChecklist == 1) ? '✓' : '' ?></span> Surat Keterangan Berdomisili/KTP Sementara<br>
                <span class="check-box"><?= ($selectedChecklist == 2) ? '✓' : '' ?></span> Surat Pengantar Penerbitan Keterangan Berkelakuan Baik (SKCK)<br>
                <span class="check-box"><?= ($selectedChecklist == 3) ? '✓' : '' ?></span> Surat Pengantar Belum Pernah Menikah<br>
                <span class="check-box"><?= ($selectedChecklist == 4) ? '✓' : '' ?></span> Surat Pengantar untuk Menikah<br>
                <span class="check-box"><?= ($selectedChecklist == 5) ? '✓' : '' ?></span> Surat Keterangan Kurang Mampu/Tidak Mampu<br>
                <span class="check-box"><?= ($selectedChecklist == 6) ? '✓' : '' ?></span> Surat Keterangan Belum Berpenghasilan Tetap
            </td>
            <td style="width: 50%;">
                <span class="check-box"><?= ($selectedChecklist == 7) ? '✓' : '' ?></span> Surat Pengantar untuk Penerbitan Surat Izin Keramaian<br>
                <span class="check-box"><?= ($selectedChecklist == 8) ? '✓' : '' ?></span> Surat Pengantar untuk Penerbitan SPPT-PBB<br>
                <span class="check-box"><?= ($selectedChecklist == 9) ? '✓' : '' ?></span> Surat Keterangan Ahli Waris<br>
                <span class="check-box"><?= ($selectedChecklist == 10) ? '✓' : '' ?></span> Surat Keterangan Kepemilikan Tanah/rumah<br>
                <span class="check-box"><?= ($selectedChecklist == 11) ? '✓' : '' ?></span> <?= ($selectedChecklist == 11) ? htmlspecialchars($surat['jenis_surat'] . ' — ' . $surat['keperluan']) : '' ?>
            </td>
        </tr>
    </table>

    <p class="prose-justify">
        Demikian surat pengantar ini dibuat dengan penuh tanggung jawab untuk dipergunakan sebagaimana mestinya sesuai ketentuan peraturan yang berlaku.
    </p>

    <!-- TANDA TANGAN RT & RW (SELARAS KIRI - KANAN) -->
    <table class="ttd-table">
        <tr>
            <td>
                Reg No : <?= htmlspecialchars($surat['nomor_surat']) ?>/RW <?= htmlspecialchars($rw) ?>/<?= $bulanRomawi ?>/<?= $tahun ?><br>
                <strong>KETUA RW <?= htmlspecialchars($rw) ?></strong>
                <div style="height: 62px; margin: 4px 0; display: flex; align-items: center; justify-content: center;">
                    <?php if (!empty($surat['tanda_tangan_rw'])): ?>
                        <img src="../<?= htmlspecialchars($surat['tanda_tangan_rw']) ?>" alt="TTD RW" style="max-height: 56px;">
                    <?php else: ?>
                        <div style="font-style: italic; font-size: 11px; color: #555;">[ Tanda Tangan Digital ]</div>
                    <?php endif; ?>
                </div>
                <strong><?= htmlspecialchars($namaRw) ?></strong>
            </td>
            <td>
                <?= htmlspecialchars($kotaSingkat) ?>, <?= date('d F Y') ?><br>
                <strong>KETUA RT <?= htmlspecialchars($rt) ?></strong>
                <div style="height: 62px; margin: 4px 0; display: flex; align-items: center; justify-content: center;">
                    <?php if (!empty($surat['tanda_tangan_rt'])): ?>
                        <img src="../<?= htmlspecialchars($surat['tanda_tangan_rt']) ?>" alt="TTD RT" style="max-height: 56px;">
                    <?php else: ?>
                        <div style="font-style: italic; font-size: 11px; color: #555;">[ Tanda Tangan Digital ]</div>
                    <?php endif; ?>
                </div>
                <strong><?= htmlspecialchars($namaRt) ?></strong>
            </td>
        </tr>
    </table>

    <!-- PENGESAHAN ELEKTRONIK KELURAHAN -->
    <div class="pengesahan-kelurahan">
        <div style="display: flex; align-items: center; justify-content: center; gap: 20px;">
            <div>
                <img src="<?= $qrUrl ?>" alt="QR Code Pengesahan Resmi" style="width: 78px; height: 78px; border: 1px solid #ccc; padding: 2px; background: #fff;">
            </div>
            <div style="text-align: left;">
                <div style="font-weight: bold; font-size: 13px; text-transform: uppercase;">PENGESAHAN ELEKTRONIK <?= htmlspecialchars(strtoupper($kelurahan)) ?></div>
                <div style="font-size: 11px; color: #333;">Dokumen Resmi Terverifikasi Sistem Informasi Pelayanan SIPANTAS</div>
                <div style="font-size: 11px; font-weight: bold; color: #000; margin-top: 2px;">Token Keaslian: <?= htmlspecialchars($qrToken) ?></div>
                <div style="font-size: 11px; margin-top: 2px;">Lurah / Pejabat Berwenang: <strong><?= htmlspecialchars($namaLurah) ?></strong></div>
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
