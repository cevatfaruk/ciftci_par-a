<?php
/**
 * Çiftçi Parça - Adres API
 */

require_once '../config.php';

$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    switch ($method) {
        case 'GET':
            handleGet($db);
            break;
        case 'POST':
            handlePost($db);
            break;
        case 'PUT':
            handlePut($db);
            break;
        case 'DELETE':
            handleDelete($db);
            break;
        default:
            sendError('Geçersiz istek metodu', 405);
    }
} catch (Exception $e) {
    sendError('Sunucu hatası: ' . $e->getMessage(), 500);
}

function handleGet($db) {
    $user = validateSession($db);
    
    if (!$user) {
        sendError('Oturum gerekli', 401);
    }
    
    $userId = intval($_GET['user_id'] ?? $user['id']);
    
    // Sadece kendi adreslerini görebilir
    if ($userId != $user['id'] && !$user['is_admin']) {
        sendError('Yetkiniz yok', 403);
    }
    
    $stmt = $db->prepare("
        SELECT * FROM addresses 
        WHERE user_id = ? 
        ORDER BY is_default DESC, created_at DESC
    ");
    $stmt->execute([$userId]);
    $addresses = $stmt->fetchAll();
    
    sendResponse([
        'success' => true,
        'addresses' => $addresses
    ]);
}

function handlePost($db) {
    $user = validateSession($db);
    
    if (!$user) {
        sendError('Oturum gerekli', 401);
    }
    
    $data = getRequestData();
    $userId = intval($data['user_id'] ?? $user['id']);
    
    // Sadece kendi adresini ekleyebilir
    if ($userId != $user['id']) {
        sendError('Yetkiniz yok', 403);
    }
    
    $title = trim($data['title'] ?? '');
    $fullName = trim($data['full_name'] ?? '');
    $phone = trim($data['phone'] ?? '');
    $address = trim($data['address'] ?? '');
    $city = trim($data['city'] ?? '');
    $district = trim($data['district'] ?? '');
    $postalCode = trim($data['postal_code'] ?? '');
    $isDefault = isset($data['is_default']) ? (int)$data['is_default'] : 0;
    
    if (empty($title) || empty($fullName) || empty($phone) || empty($address) || empty($city) || empty($district)) {
        sendError('Tüm zorunlu alanları doldurun', 400);
    }
    
    // Varsayılan adres yapılıyorsa, diğerlerini varsayılan olmaktan çıkar
    if ($isDefault) {
        $stmt = $db->prepare("UPDATE addresses SET is_default = 0 WHERE user_id = ?");
        $stmt->execute([$userId]);
    }
    
    $stmt = $db->prepare("
        INSERT INTO addresses (user_id, title, full_name, phone, address, city, district, postal_code, is_default)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    $stmt->execute([
        $userId, $title, $fullName, $phone, $address, $city, $district, $postalCode, $isDefault
    ]);
    
    $addressId = $db->lastInsertId();
    
    sendResponse([
        'success' => true,
        'message' => 'Adres eklendi',
        'address_id' => $addressId
    ], 201);
}

function handlePut($db) {
    $user = validateSession($db);
    
    if (!$user) {
        sendError('Oturum gerekli', 401);
    }
    
    $data = getRequestData();
    $id = intval($data['id'] ?? 0);
    
    if (!$id) {
        sendError('Adres ID gerekli', 400);
    }
    
    // Adresi kontrol et
    $stmt = $db->prepare("SELECT user_id FROM addresses WHERE id = ?");
    $stmt->execute([$id]);
    $address = $stmt->fetch();
    
    if (!$address) {
        sendError('Adres bulunamadı', 404);
    }
    
    // Sadece sahibi güncelleyebilir
    if ($address['user_id'] != $user['id'] && !$user['is_admin']) {
        sendError('Yetkiniz yok', 403);
    }
    
    $title = trim($data['title'] ?? '');
    $fullName = trim($data['full_name'] ?? '');
    $phone = trim($data['phone'] ?? '');
    $addressText = trim($data['address'] ?? '');
    $city = trim($data['city'] ?? '');
    $district = trim($data['district'] ?? '');
    $postalCode = trim($data['postal_code'] ?? '');
    $isDefault = isset($data['is_default']) ? (int)$data['is_default'] : 0;
    
    if (empty($title) || empty($fullName) || empty($phone) || empty($addressText) || empty($city) || empty($district)) {
        sendError('Tüm zorunlu alanları doldurun', 400);
    }
    
    // Varsayılan adres yapılıyorsa, diğerlerini varsayılan olmaktan çıkar
    if ($isDefault) {
        $stmt = $db->prepare("UPDATE addresses SET is_default = 0 WHERE user_id = ? AND id != ?");
        $stmt->execute([$address['user_id'], $id]);
    }
    
    $stmt = $db->prepare("
        UPDATE addresses 
        SET title = ?, full_name = ?, phone = ?, address = ?, city = ?, district = ?, postal_code = ?, is_default = ?
        WHERE id = ?
    ");
    
    $stmt->execute([
        $title, $fullName, $phone, $addressText, $city, $district, $postalCode, $isDefault, $id
    ]);
    
    sendResponse([
        'success' => true,
        'message' => 'Adres güncellendi'
    ]);
}

function handleDelete($db) {
    $user = validateSession($db);
    
    if (!$user) {
        sendError('Oturum gerekli', 401);
    }
    
    $data = getRequestData();
    $id = intval($data['id'] ?? $_GET['id'] ?? 0);
    
    if (!$id) {
        sendError('Adres ID gerekli', 400);
    }
    
    // Adresi kontrol et
    $stmt = $db->prepare("SELECT user_id FROM addresses WHERE id = ?");
    $stmt->execute([$id]);
    $address = $stmt->fetch();
    
    if (!$address) {
        sendError('Adres bulunamadı', 404);
    }
    
    // Sadece sahibi silebilir
    if ($address['user_id'] != $user['id'] && !$user['is_admin']) {
        sendError('Yetkiniz yok', 403);
    }
    
    $stmt = $db->prepare("DELETE FROM addresses WHERE id = ?");
    $stmt->execute([$id]);
    
    sendResponse([
        'success' => true,
        'message' => 'Adres silindi'
    ]);
}
