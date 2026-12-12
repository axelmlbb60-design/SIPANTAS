<?php
// Halaman Web Reset Kata Sandi (dibuka dari link WhatsApp Fonnte)
require_once __DIR__ . '/config.php';
header("Content-Type: text/html; charset=UTF-8");

$token = isset($_REQUEST['token']) ? trim($_REQUEST['token']) : '';
$errorMsg = '';
$successMsg = '';
$tokenRow = null;

try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `password_resets` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `user_id` int(11) NOT NULL,
            `nik` varchar(16) NOT NULL,
            `token` varchar(64) NOT NULL,
            `expires_at` datetime NOT NULL,
            `used_at` datetime DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_token` (`token`),
            KEY `user_id` (`user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    if (empty($token)) {
        $errorMsg = "Token pemulihan kata sandi tidak ditemukan. Silakan ajukan ulang melalui aplikasi SIPANTAS.";
    } else {
        $stmt = $pdo->prepare("
            SELECT pr.*, u.nama_lengkap, u.nik AS user_nik, u.username
            FROM password_resets pr
            JOIN users u ON pr.user_id = u.id
            WHERE pr.token = ?
            LIMIT 1
        ");
        $stmt->execute([$token]);
        $tokenRow = $stmt->fetch();

        if (!$tokenRow) {
            $errorMsg = "Link ubah kata sandi tidak valid. Silakan ajukan permintaan baru di aplikasi SIPANTAS.";
        } elseif (!empty($tokenRow['used_at'])) {
            $errorMsg = "Link ubah kata sandi ini sudah pernah digunakan. Silakan ajukan ulang jika ingin mengganti kata sandi lagi.";
        } elseif (strtotime($tokenRow['expires_at']) < time()) {
            $errorMsg = "Link ubah kata sandi sudah kedaluwarsa (batas waktu 15 menit). Silakan minta link baru melalui aplikasi SIPANTAS.";
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($errorMsg) && $tokenRow) {
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (strlen($newPassword) < 6) {
            $errorMsg = "Kata sandi baru minimal harus terdiri dari 6 karakter.";
        } elseif ($newPassword !== $confirmPassword) {
            $errorMsg = "Konfirmasi kata sandi baru tidak cocok.";
        } else {
            $hash = password_hash($newPassword, PASSWORD_BCRYPT);
            $pdo->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?")
                ->execute([$hash, (int)$tokenRow['user_id']]);

            $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE id = ?")
                ->execute([(int)$tokenRow['id']]);

            $pdo->prepare("INSERT INTO notifikasi (user_id, judul, pesan, tipe, data_id, is_read, created_at) VALUES (?, '✅ Kata Sandi Berhasil Diubah', 'Kata sandi akun SIPANTAS Anda telah diperbarui melalui link pemulihan WhatsApp.', 'info', 0, 0, NOW())")
                ->execute([(int)$tokenRow['user_id']]);

            $successMsg = "Kata sandi untuk akun <strong>" . htmlspecialchars($tokenRow['nama_lengkap']) . "</strong> berhasil diubah! Silakan buka aplikasi SIPANTAS dan masuk menggunakan kata sandi baru Anda.";
        }
    }
} catch (Exception $e) {
    $errorMsg = "Terjadi kesalahan pada server: " . $e->getMessage();
}

$maskedNik = '';
if ($tokenRow && !empty($tokenRow['user_nik'])) {
    $n = $tokenRow['user_nik'];
    $maskedNik = substr($n, 0, 4) . str_repeat('*', max(0, strlen($n) - 8)) . substr($n, -4);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ubah Kata Sandi - SIPANTAS Kelurahan Laikang</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
        }
        .reset-card {
            max-width: 440px;
            width: 100%;
            background: #ffffff;
            border-radius: 18px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.25);
            overflow: hidden;
        }
        .reset-header {
            background: #195685;
            color: #ffffff;
            padding: 24px;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="reset-card">
        <div class="reset-header">
            <div class="mb-2"><i class="fa-solid fa-shield-halved fa-2x"></i></div>
            <h5 class="fw-bold mb-1">Ubah Kata Sandi SIPANTAS</h5>
            <small class="opacity-75">Kelurahan Laikang · Kec. Biringkanaya</small>
        </div>

        <div class="p-4">
            <?php if (!empty($successMsg)): ?>
                <div class="text-center py-3">
                    <div class="text-success mb-3"><i class="fa-solid fa-circle-check fa-3x"></i></div>
                    <h6 class="fw-bold text-dark mb-2">Kata Sandi Berhasil Diperbarui</h6>
                    <p class="small text-secondary mb-3"><?= $successMsg ?></p>
                    <div class="alert alert-success small mb-0">
                        Anda dapat menutup halaman ini dan login kembali di aplikasi SIPANTAS.
                    </div>
                </div>
            <?php elseif (!empty($errorMsg) && (!$tokenRow || !empty($tokenRow['used_at']) || strtotime($tokenRow['expires_at']) < time())): ?>
                <div class="text-center py-3">
                    <div class="text-danger mb-3"><i class="fa-solid fa-circle-xmark fa-3x"></i></div>
                    <h6 class="fw-bold text-dark mb-2">Link Tidak Dapat Digunakan</h6>
                    <p class="small text-secondary mb-0"><?= htmlspecialchars($errorMsg) ?></p>
                </div>
            <?php else: ?>
                <div class="alert alert-light border small mb-3">
                    <div class="fw-bold text-dark"><?= htmlspecialchars($tokenRow['nama_lengkap'] ?? '') ?></div>
                    <div class="text-muted">NIK: <span class="font-monospace"><?= htmlspecialchars($maskedNik) ?></span></div>
                </div>

                <?php if (!empty($errorMsg)): ?>
                    <div class="alert alert-danger small py-2 mb-3"><?= htmlspecialchars($errorMsg) ?></div>
                <?php endif; ?>

                <form method="POST" action="">
                    <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                    <div class="mb-3">
                        <label class="form-label small fw-bold">Kata Sandi Baru</label>
                        <div class="input-group">
                            <input type="password" name="new_password" id="newPass" class="form-control" minlength="6" required placeholder="Minimal 6 karakter">
                            <button type="button" class="btn btn-outline-secondary" onclick="togglePass('newPass', this)">
                                <i class="fa-solid fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label small fw-bold">Konfirmasi Kata Sandi Baru</label>
                        <div class="input-group">
                            <input type="password" name="confirm_password" id="confirmPass" class="form-control" minlength="6" required placeholder="Ketik ulang kata sandi baru">
                            <button type="button" class="btn btn-outline-secondary" onclick="togglePass('confirmPass', this)">
                                <i class="fa-solid fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 fw-bold py-2" style="background: #195685; border-color: #195685;">
                        <i class="fa-solid fa-key me-1"></i>Simpan Kata Sandi Baru
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <script>
    function togglePass(id, btn) {
        var el = document.getElementById(id);
        var icon = btn.querySelector('i');
        if (el.type === 'password') {
            el.type = 'text';
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        } else {
            el.type = 'password';
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        }
    }
    </script>
</body>
</html>
