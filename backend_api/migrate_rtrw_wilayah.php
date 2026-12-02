<?php
require_once __DIR__ . '/config.php';

try {
    // 1. Pastikan RW 01, 02, 03 ada di wilayah_rw
    $rws = ['01', '02', '03'];
    foreach ($rws as $rw) {
        $stmt = $pdo->prepare("SELECT id FROM wilayah_rw WHERE nomor_rw = ? AND kelurahan_id = 1");
        $stmt->execute([$rw]);
        if (!$stmt->fetch()) {
            $ins = $pdo->prepare("INSERT INTO wilayah_rw (kelurahan_id, nomor_rw) VALUES (1, ?)");
            $ins->execute([$rw]);
        }
    }

    // Ambil ID RW 03
    $rw3Stmt = $pdo->prepare("SELECT id FROM wilayah_rw WHERE nomor_rw = '03' LIMIT 1");
    $rw3Stmt->execute();
    $rw3 = $rw3Stmt->fetch();
    $rw3Id = $rw3['id']; // id 3

    // 2. Pastikan di bawah RW 03 ada RT 01, RT 02, RT 03
    $rts = ['01', '02', '03'];
    $rtMap = [];
    foreach ($rts as $rt) {
        $stmt = $pdo->prepare("SELECT id FROM wilayah_rt WHERE nomor_rt = ? AND rw_id = ?");
        $stmt->execute([$rt, $rw3Id]);
        $row = $stmt->fetch();
        if (!$row) {
            $ins = $pdo->prepare("INSERT INTO wilayah_rt (rw_id, nomor_rt) VALUES (?, ?)");
            $ins->execute([$rw3Id, $rt]);
            $rtMap[$rt] = $pdo->lastInsertId();
        } else {
            $rtMap[$rt] = $row['id'];
        }
    }

    $rt01_rw03_id = $rtMap['01'];

    // 3. Update Dahlia (Ketua RT 01) agar menaungi RT 01 di bawah RW 03
    $stmt = $pdo->prepare("UPDATE users SET rw_id = ?, rt_id = ? WHERE id = 3");
    $stmt->execute([$rw3Id, $rt01_rw03_id]);

    // 4. Update Ir. Muh Tamrin (Ketua RW 03)
    $stmt = $pdo->prepare("UPDATE users SET rw_id = ?, rt_id = NULL WHERE id = 7");
    $stmt->execute([$rw3Id]);

    // 5. Update warga contoh (Axel, Khusnul, Budi, Siti) agar berada di RT 01 / RW 03
    $stmt = $pdo->prepare("UPDATE users SET rw_id = ?, rt_id = ? WHERE nik IN ('7371471240100001', '7371234567890123', '7371010101010001', '7371010101010002')");
    $stmt->execute([$rw3Id, $rt01_rw03_id]);

    echo "MIGRATION SUCCESS!\n";
    echo "RW 03 ID: $rw3Id\n";
    echo "RT Map under RW 03: " . json_encode($rtMap) . "\n";
    
    // Tampilkan data pejabat & warga
    echo "\nPejabat RT & RW:\n";
    $stmt = $pdo->query("SELECT id, username, nama_lengkap, role, rt_id, rw_id FROM users WHERE role IN ('rt', 'rw', 'rtrw')");
    print_r($stmt->fetchAll(PDO::FETCH_ASSOC));

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
