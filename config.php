<?php
/**
 * Çiftçi Parça - Veritabanı Konfigürasyonu
 * Otomatik localhost/production algılama
 */

// Hata raporlamayı aç (production'da kapatılmalı)
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Output buffering başlat
ob_start();

// CORS ayarları
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Session-Token');
header('Content-Type: application/json; charset=utf-8');

// OPTIONS isteğini handle et
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Otomatik ortam algılama
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$isLocalhost = in_array($host, ['localhost', '127.0.0.1', 'localhost:80', 'localhost:8080', '127.0.0.1:80', '127.0.0.1:8080']);

if ($isLocalhost) {
    // XAMPP ayarları
    define('DB_HOST', 'localhost');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_NAME', 'cifci_parca');
} else {
    // InfinityFree/Production ayarları
    define('DB_HOST', 'sql200.infinityfree.com');
    define('DB_USER', 'if0_12345678'); // Kullanıcı adınızı güncelleyin
    define('DB_PASS', 'your_password'); // Şifrenizi güncelleyin
    define('DB_NAME', 'if0_12345678_cifci_parca'); // Veritabanı adınızı güncelleyin
}

/**
 * Veritabanı bağlantısı oluştur
 */
function getDBConnection() {
    try {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        return new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        sendError('Veritabanı bağlantı hatası: ' . $e->getMessage(), 500);
        exit();
    }
}

/**
 * JSON response gönder
 */
function sendResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    ob_clean();
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}

/**
 * JSON error response gönder
 */
function sendError($message, $statusCode = 400) {
    http_response_code($statusCode);
    ob_clean();
    echo json_encode([
        'success' => false,
        'error' => $message
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}

/**
 * Request data'yı al (GET, POST, PUT, DELETE)
 */
function getRequestData() {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    
    if ($method === 'GET') {
        return $_GET;
    }
    
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        // JSON değilse, form data olabilir
        parse_str($input, $data);
    }
    
    return $data ?? [];
}

/**
 * Session token'ı al (header veya body'den)
 */
function getSessionToken() {
    $headers = getallheaders();
    if (isset($headers['X-Session-Token'])) {
        return $headers['X-Session-Token'];
    }
    
    $data = getRequestData();
    return $data['session_token'] ?? null;
}

/**
 * Kullanıcı session'ını doğrula
 */
function validateSession($db, $token = null) {
    if (!$token) {
        $token = getSessionToken();
    }
    
    if (!$token) {
        return null;
    }
    
    try {
        $stmt = $db->prepare("
            SELECT s.user_id, u.id, u.name, u.email, u.is_admin, u.is_banned
            FROM sessions s
            INNER JOIN users u ON s.user_id = u.id
            WHERE s.session_token = ? AND s.expires_at > NOW() AND u.is_banned = 0
        ");
        $stmt->execute([$token]);
        $user = $stmt->fetch();
        
        return $user ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Admin session'ını doğrula
 */
function validateAdminSession($db, $token = null) {
    $user = validateSession($db, $token);
    
    if (!$user || !$user['is_admin']) {
        return null;
    }
    
    return $user;
}

// Global error handler
set_error_handler(function($severity, $message, $file, $line) {
    if (error_reporting() & $severity) {
        sendError("Hata: $message", 500);
    }
});

// Fatal error handler
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== NULL && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        ob_clean();
        sendError("Kritik hata: " . $error['message'], 500);
    }
});
