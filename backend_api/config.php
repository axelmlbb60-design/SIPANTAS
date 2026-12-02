<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=UTF-8");

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$host = "localhost";
$user = "root";
$pass = "";
$db   = "sipantas_db";

try {
    $koneksi = @mysqli_connect($host, $user, $pass, $db);
    if (!$koneksi) {
        echo json_encode([
            "success" => false,
            "message" => "Database MySQL belum berjalan atau database 'sipantas_db' belum di-import. Pastikan MySQL di XAMPP sudah aktif dan sipantas_db.sql telah di-import!"
        ]);
        exit;
    }
    mysqli_set_charset($koneksi, "utf8mb4");

    // Also initialize PDO for scripts utilizing PDO
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => "Koneksi ke MySQL gagal: " . $e->getMessage()
    ]);
    exit;
}

function getBaseUrl() {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (!empty($_SERVER['HTTP_CF_VISITOR']) && strpos($_SERVER['HTTP_CF_VISITOR'], 'https') !== false);
    $protocol = $isHttps ? "https://" : "http://";
    $host = !empty($_SERVER['HTTP_X_FORWARDED_HOST'])
        ? trim(explode(',', $_SERVER['HTTP_X_FORWARDED_HOST'])[0])
        : (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost');
    return $protocol . $host . '/api_sipantas';
}

function responseJson($success, $message, $data = null, $httpCode = 200) {
    $res = [
        "success" => $success,
        "message" => $message
    ];
    if ($data !== null) {
        $res["data"] = $data;
    }
    echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// Konfigurasi Token API Fonnte.com untuk pengiriman OTP WhatsApp
if (!defined('FONNTE_TOKEN')) {
    define('FONNTE_TOKEN', getenv('FONNTE_TOKEN') ?: 'MASUKKAN_TOKEN_FONNTE_ANDA');
}

function sendWhatsAppFonnte($targetPhone, $message) {
    $token = defined('FONNTE_TOKEN') ? trim(FONNTE_TOKEN) : '';
    if (empty($token) || $token === 'MASUKKAN_TOKEN_FONNTE_ANDA') {
        return [
            'sent' => false,
            'configured' => false,
            'reason' => 'Token Fonnte belum dikonfigurasi pada config.php (FONNTE_TOKEN).'
        ];
    }

    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL => 'https://api.fonnte.com/send',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => [
            'target' => $targetPhone,
            'message' => $message,
            'countryCode' => '62',
        ],
        CURLOPT_HTTPHEADER => [
            'Authorization: ' . $token
        ],
    ]);

    $response = curl_exec($curl);
    $curlErr = curl_error($curl);
    curl_close($curl);

    if ($curlErr) {
        return [
            'sent' => false,
            'configured' => true,
            'reason' => 'Gagal menghubungi server Fonnte: ' . $curlErr
        ];
    }

    $decoded = json_decode((string)$response, true);
    if (is_array($decoded) && !empty($decoded['status'])) {
        return [
            'sent' => true,
            'configured' => true,
            'reason' => 'Pesan WhatsApp berhasil dikirim via Fonnte',
            'response' => $decoded
        ];
    }

    return [
        'sent' => false,
        'configured' => true,
        'reason' => is_array($decoded) && !empty($decoded['reason']) ? $decoded['reason'] : 'Gagal mengirim WhatsApp via Fonnte',
        'response' => $decoded
    ];
}
?>
