<?php
// ============ ENVIRONMENT LOADER ============
$ENV_CONFIG = [];
$ENV_FILE_LOADED = false;
$envCandidates = [
    __DIR__ . '/env.php',
    dirname(__DIR__, 1) . '/env.php',
    dirname(__DIR__, 2) . '/env.php',
    dirname(__DIR__, 3) . '/baby-env.php',
    dirname(__DIR__, 3) . '/env.php',
];
foreach ($envCandidates as $envFile) {
    if (is_file($envFile)) {
        $loadedEnv = require $envFile;
        if (is_array($loadedEnv)) {
            $ENV_CONFIG = $loadedEnv;
            $ENV_FILE_LOADED = true;
            break;
        }
    }
}

function envVal($key, $default = '') {
    global $ENV_CONFIG;
    if (array_key_exists($key, $ENV_CONFIG) && $ENV_CONFIG[$key] !== null && $ENV_CONFIG[$key] !== '') {
        return $ENV_CONFIG[$key];
    }
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return $val;
    }
    return $default;
}

// ============ TIMEZONE ============
$APP_TIMEZONE = envVal('APP_TIMEZONE', 'Asia/Riyadh');
date_default_timezone_set($APP_TIMEZONE);

// ============ SESSION SECURITY ============
function startSecureSession() {
    if (session_status() === PHP_SESSION_NONE) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && intval($_SERVER['SERVER_PORT']) === 443)
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

if (php_sapi_name() !== 'cli') {
    startSecureSession();

    // ============ CORS & HEADERS ============
    header('Content-Type: application/json; charset=utf-8');

    $allowedOrigin = trim((string) envVal('ALLOWED_ORIGIN', ''));
    $requestOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($allowedOrigin !== '' && $requestOrigin !== '' && strcasecmp($allowedOrigin, $requestOrigin) === 0) {
        header('Access-Control-Allow-Origin: ' . $requestOrigin);
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    }

    header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-Setup-Token');

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(200);
        exit;
    }
}

// ============ HELPER FUNCTIONS ============
function jsonResponse($data, $code = 200) {
    if (php_sapi_name() !== 'cli') {
        http_response_code($code);
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function getJsonInput() {
    $input = file_get_contents('php://input');
    $decoded = json_decode($input, true);
    return is_array($decoded) ? $decoded : [];
}

function sanitize($str) {
    return htmlspecialchars(strip_tags(trim((string) ($str ?? ''))), ENT_QUOTES, 'UTF-8');
}

function requireAuth() {
    if (!isset($_SESSION['user_id'])) {
        jsonResponse(['error' => 'غير مصرح بالوصول، يرجى تسجيل الدخول'], 401);
    }
    return intval($_SESSION['user_id']);
}

function isEventExpired(array $event) {
    $status = $event['subscription_status'] ?? 'expired';
    if ($status === 'expired') {
        return true;
    }
    $trialEndTs = !empty($event['trial_ends_at']) ? strtotime($event['trial_ends_at']) : 0;
    return ($status === 'trial' || $status === 'active') && $trialEndTs <= time();
}

function formatTargetDateIso($mysqlDate) {
    if (empty($mysqlDate)) {
        return null;
    }
    $ts = strtotime($mysqlDate);
    if ($ts === false) {
        return null;
    }
    return date('c', $ts);
}

function isValidCustomCardImage($str) {
    if ($str === null || $str === '') {
        return true;
    }
    if (!is_string($str)) {
        return false;
    }
    if (strlen($str) > 7 * 1024 * 1024) {
        return false;
    }
    return preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,[A-Za-z0-9+\/=]+$/', $str) === 1;
}

// ============ DATABASE CONNECTION ============
function createPdoConnection() {
    $dbHost = envVal('DB_HOST', 'localhost');
    $dbName = envVal('DB_NAME', '');
    $dbUser = envVal('DB_USER', '');
    $dbPass = envVal('DB_PASS', '');

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
    ];

    try {
        $conn = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, $options);
    } catch (PDOException $e) {
        if ($dbHost === 'localhost' && intval($e->getCode()) === 2002) {
            $conn = new PDO("mysql:host=127.0.0.1;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, $options);
        } else {
            throw $e;
        }
    }

    $conn->exec("SET time_zone = " . $conn->quote(date('P')));
    return $conn;
}

$pdo = null;
if (!defined('MIGRATE_DEFER_DB')) {
    try {
        $pdo = createPdoConnection();
    } catch (PDOException $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        jsonResponse(['error' => 'حدث خطأ في الاتصال بقاعدة البيانات'], 500);
    }
}
