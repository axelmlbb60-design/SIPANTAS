<?php
/**
 * Konfigurasi koneksi database & environment SIPANTAS (di luar folder public).
 * Membaca kredensial dari file .env di root proyek.
 */

if (!function_exists('loadEnvFile')) {
    function loadEnvFile($path) {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || $trimmed[0] === '#') {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));
            if (strlen($val) >= 2 && (($val[0] === '"' && $val[strlen($val) - 1] === '"') || ($val[0] === "'" && $val[strlen($val) - 1] === "'"))) {
                $val = substr($val, 1, -1);
            }
            if ($key !== '' && getenv($key) === false) {
                putenv("$key=$val");
                $_ENV[$key] = $val;
            }
        }
    }
}

loadEnvFile(__DIR__ . '/../.env');

$appDebug = filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN);
if (!$appDebug) {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(0);
}

$secureCookie = filter_var(getenv('SESSION_SECURE_COOKIE') ?: 'true', FILTER_VALIDATE_BOOLEAN);
if ($secureCookie && PHP_SAPI !== 'cli') {
    ini_set('session.cookie_secure', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
}

if (PHP_SAPI !== 'cli') {
    header("Access-Control-Allow-Origin: *");
    header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
    header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
    header("Content-Type: application/json; charset=UTF-8");

    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit;
    }
}

$host = getenv('DB_HOST') ?: 'localhost';
$user = getenv('DB_USERNAME') ?: '';
$pass = getenv('DB_PASSWORD') ?: '';
$db   = getenv('DB_DATABASE') ?: '';

try {
    $koneksi = @mysqli_connect($host, $user, $pass, $db);
    if (!$koneksi) {
        http_response_code(500);
        echo json_encode([
            "success" => false,
            "message" => $appDebug ? ("Koneksi database gagal: " . mysqli_connect_error()) : "Terjadi gangguan koneksi ke server database."
        ]);
        exit;
    }
    mysqli_set_charset($koneksi, "utf8mb4");

    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => $appDebug ? ("Koneksi ke MySQL gagal: " . $e->getMessage()) : "Terjadi gangguan koneksi ke server database."
    ]);
    exit;
}

function getBaseUrl() {
    $appUrl = getenv('APP_URL');
    if (!empty($appUrl)) {
        return rtrim($appUrl, '/');
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (!empty($_SERVER['HTTP_CF_VISITOR']) && strpos($_SERVER['HTTP_CF_VISITOR'], 'https') !== false);
    $protocol = $isHttps ? "https://" : "http://";
    $host = !empty($_SERVER['HTTP_X_FORWARDED_HOST'])
        ? trim(explode(',', $_SERVER['HTTP_X_FORWARDED_HOST'])[0])
        : (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost');
    return $protocol . $host;
}

function responseJson($success, $message, $data = null, $httpCode = 200) {
    http_response_code($httpCode);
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

if (!defined('FONNTE_TOKEN')) {
    define('FONNTE_TOKEN', getenv('FONNTE_TOKEN') ?: 'MASUKKAN_TOKEN_FONNTE_ANDA');
}

function sendWhatsAppFonnte($targetPhone, $message) {
    $token = defined('FONNTE_TOKEN') ? trim(FONNTE_TOKEN) : '';
    if (empty($token) || $token === 'MASUKKAN_TOKEN_FONNTE_ANDA') {
        return [
            'sent' => false,
            'configured' => false,
            'reason' => 'Token Fonnte belum dikonfigurasi pada .env (FONNTE_TOKEN).'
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
