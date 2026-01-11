<?php
/**
 * Çiftçi Parça - Kullanıcı Kimlik Doğrulama API
 */

require_once '../config.php';

$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

try {
    switch ($method) {
        case 'POST':
            handlePost($db, $action);
            break;
        case 'GET':
            handleGet($db, $action);
            break;
        default:
            sendError('Geçersiz istek metodu', 405);
    }
} catch (Exception $e) {
    sendError('Sunucu hatası: ' . $e->getMessage(), 500);
}

function handlePost($db, $action) {
    $data = getRequestData();
    
    switch ($action) {
        case 'register':
            registerUser($db, $data);
            break;
        case 'login':
            loginUser($db, $data);
            break;
        case 'check-session':
            checkSession($db, $data);
            break;
        case 'logout':
            logoutUser($db, $data);
            break;
        case 'update-profile':
            updateProfile($db, $data);
            break;
        case 'change-password':
            changePassword($db, $data);
            break;
        default:
            sendError('Geçersiz işlem', 400);
    }
}

function handleGet($db, $action) {
    switch ($action) {
        case 'check-session':
            $token = getSessionToken();
            checkSession($db, ['session_token' => $token]);
            break;
        default:
            sendError('Geçersiz işlem', 400);
    }
}

function registerUser($db, $data) {
    $name = trim($data['name'] ?? '');
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';
    
    if (empty($name) || empty($email) || empty($password)) {
        sendError('Tüm alanlar zorunludur', 400);
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendError('Geçersiz e-posta adresi', 400);
    }
    
    if (strlen($password) < 6) {
        sendError('Şifre en az 6 karakter olmalıdır', 400);
    }
    
    // Email kontrolü
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        sendError('Bu e-posta adresi zaten kullanılıyor', 400);
    }
    
    // Kullanıcı oluştur
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $db->prepare("INSERT INTO users (name, email, password) VALUES (?, ?, ?)");
    $stmt->execute([$name, $email, $hashedPassword]);
    
    $userId = $db->lastInsertId();
    
    // Session oluştur
    $sessionToken = createSession($db, $userId);
    
    sendResponse([
        'success' => true,
        'message' => 'Kayıt başarılı',
        'session_token' => $sessionToken,
        'user' => [
            'id' => $userId,
            'name' => $name,
            'email' => $email
        ]
    ], 201);
}

function loginUser($db, $data) {
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';
    
    if (empty($email) || empty($password)) {
        sendError('E-posta ve şifre gereklidir', 400);
    }
    
    // Kullanıcıyı bul
    $stmt = $db->prepare("SELECT id, name, email, password, is_admin, is_banned FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    if (!$user) {
        sendError('E-posta veya şifre hatalı', 401);
    }
    
    if ($user['is_banned']) {
        sendError('Hesabınız engellenmiştir', 403);
    }
    
    if (!password_verify($password, $user['password'])) {
        sendError('E-posta veya şifre hatalı', 401);
    }
    
    // Session oluştur
    $sessionToken = createSession($db, $user['id']);
    
    sendResponse([
        'success' => true,
        'message' => 'Giriş başarılı',
        'session_token' => $sessionToken,
        'user' => [
            'id' => $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'is_admin' => (bool)$user['is_admin']
        ]
    ]);
}

function checkSession($db, $data) {
    $token = $data['session_token'] ?? getSessionToken();
    
    if (!$token) {
        sendError('Session token gerekli', 401);
    }
    
    $user = validateSession($db, $token);
    
    if (!$user) {
        sendError('Geçersiz veya süresi dolmuş session', 401);
    }
    
    sendResponse([
        'success' => true,
        'user' => [
            'id' => $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'is_admin' => (bool)$user['is_admin']
        ]
    ]);
}

function logoutUser($db, $data) {
    $token = $data['session_token'] ?? getSessionToken();
    
    if ($token) {
        $stmt = $db->prepare("DELETE FROM sessions WHERE session_token = ?");
        $stmt->execute([$token]);
    }
    
    sendResponse([
        'success' => true,
        'message' => 'Çıkış başarılı'
    ]);
}

function updateProfile($db, $data) {
    $user = validateSession($db);
    
    if (!$user) {
        sendError('Oturum gerekli', 401);
    }
    
    $userId = $user['id'];
    $name = trim($data['name'] ?? '');
    $email = trim($data['email'] ?? '');
    $phone = trim($data['phone'] ?? '');
    
    if (empty($name) || empty($email)) {
        sendError('İsim ve e-posta zorunludur', 400);
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendError('Geçersiz e-posta adresi', 400);
    }
    
    // Email kontrolü (kendi email'i hariç)
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
    $stmt->execute([$email, $userId]);
    if ($stmt->fetch()) {
        sendError('Bu e-posta adresi zaten kullanılıyor', 400);
    }
    
    $stmt = $db->prepare("UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?");
    $stmt->execute([$name, $email, $phone, $userId]);
    
    sendResponse([
        'success' => true,
        'message' => 'Profil güncellendi',
        'user' => [
            'id' => $userId,
            'name' => $name,
            'email' => $email,
            'phone' => $phone
        ]
    ]);
}

function changePassword($db, $data) {
    $user = validateSession($db);
    
    if (!$user) {
        sendError('Oturum gerekli', 401);
    }
    
    $userId = $user['id'];
    $oldPassword = $data['old_password'] ?? '';
    $newPassword = $data['new_password'] ?? '';
    
    if (empty($oldPassword) || empty($newPassword)) {
        sendError('Eski ve yeni şifre gereklidir', 400);
    }
    
    if (strlen($newPassword) < 6) {
        sendError('Yeni şifre en az 6 karakter olmalıdır', 400);
    }
    
    // Mevcut şifreyi kontrol et
    $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $userData = $stmt->fetch();
    
    if (!password_verify($oldPassword, $userData['password'])) {
        sendError('Eski şifre hatalı', 400);
    }
    
    // Yeni şifreyi kaydet
    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
    $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
    $stmt->execute([$hashedPassword, $userId]);
    
    sendResponse([
        'success' => true,
        'message' => 'Şifre değiştirildi'
    ]);
}

function createSession($db, $userId) {
    // Eski session'ları temizle
    $stmt = $db->prepare("DELETE FROM sessions WHERE user_id = ? OR expires_at < NOW()");
    $stmt->execute([$userId]);
    
    // Yeni session oluştur
    $token = bin2hex(random_bytes(32));
    $expiresAt = date('Y-m-d H:i:s', strtotime('+30 days'));
    
    try {
        $stmt = $db->prepare("INSERT INTO sessions (user_id, session_token, expires_at) VALUES (?, ?, ?)");
        $stmt->execute([$userId, $token, $expiresAt]);
    } catch (PDOException $e) {
        // Sessions tablosu yoksa sadece token döndür
        if (strpos($e->getMessage(), "doesn't exist") !== false) {
            return $token;
        }
        throw $e;
    }
    
    return $token;
}
