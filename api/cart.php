<?php
/**
 * Çiftçi Parça - Sepet API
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
    
    // Sadece kendi sepetini görebilir
    if ($userId != $user['id'] && !$user['is_admin']) {
        sendError('Yetkiniz yok', 403);
    }
    
    $stmt = $db->prepare("
        SELECT c.*, p.name, p.price, p.image_url, p.emoji, p.is_image, p.status
        FROM cart c
        INNER JOIN products p ON c.product_id = p.id
        WHERE c.user_id = ? AND p.status = 'approved'
        ORDER BY c.created_at DESC
    ");
    $stmt->execute([$userId]);
    $items = $stmt->fetchAll();
    
    $total = 0;
    foreach ($items as &$item) {
        $item['subtotal'] = floatval($item['price']) * intval($item['quantity']);
        $total += $item['subtotal'];
    }
    
    sendResponse([
        'success' => true,
        'items' => $items,
        'total' => $total,
        'item_count' => count($items)
    ]);
}

function handlePost($db) {
    $user = validateSession($db);
    
    if (!$user) {
        sendError('Oturum gerekli', 401);
    }
    
    $data = getRequestData();
    $userId = intval($data['user_id'] ?? $user['id']);
    $productId = intval($data['product_id'] ?? 0);
    $quantity = intval($data['quantity'] ?? 1);
    
    if (!$productId) {
        sendError('Ürün ID gerekli', 400);
    }
    
    if ($quantity < 1) {
        sendError('Miktar en az 1 olmalıdır', 400);
    }
    
    // Sadece kendi sepetine ekleyebilir
    if ($userId != $user['id']) {
        sendError('Yetkiniz yok', 403);
    }
    
    // Ürünü kontrol et
    $stmt = $db->prepare("SELECT id, price, status FROM products WHERE id = ?");
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    
    if (!$product) {
        sendError('Ürün bulunamadı', 404);
    }
    
    if ($product['status'] != 'approved') {
        sendError('Bu ürün sepete eklenemez', 400);
    }
    
    // Sepette var mı kontrol et
    $stmt = $db->prepare("SELECT id, quantity FROM cart WHERE user_id = ? AND product_id = ?");
    $stmt->execute([$userId, $productId]);
    $existing = $stmt->fetch();
    
    if ($existing) {
        // Miktarı güncelle
        $newQuantity = $existing['quantity'] + $quantity;
        $stmt = $db->prepare("UPDATE cart SET quantity = ? WHERE id = ?");
        $stmt->execute([$newQuantity, $existing['id']]);
        $cartId = $existing['id'];
    } else {
        // Yeni ekle
        $stmt = $db->prepare("INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)");
        $stmt->execute([$userId, $productId, $quantity]);
        $cartId = $db->lastInsertId();
    }
    
    sendResponse([
        'success' => true,
        'message' => 'Ürün sepete eklendi',
        'cart_id' => $cartId
    ], 201);
}

function handlePut($db) {
    $user = validateSession($db);
    
    if (!$user) {
        sendError('Oturum gerekli', 401);
    }
    
    $data = getRequestData();
    $id = intval($data['id'] ?? 0);
    $quantity = intval($data['quantity'] ?? 1);
    
    if (!$id) {
        sendError('Sepet ID gerekli', 400);
    }
    
    if ($quantity < 1) {
        sendError('Miktar en az 1 olmalıdır', 400);
    }
    
    // Sepet öğesini kontrol et
    $stmt = $db->prepare("SELECT user_id FROM cart WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch();
    
    if (!$item) {
        sendError('Sepet öğesi bulunamadı', 404);
    }
    
    // Sadece sahibi güncelleyebilir
    if ($item['user_id'] != $user['id'] && !$user['is_admin']) {
        sendError('Yetkiniz yok', 403);
    }
    
    $stmt = $db->prepare("UPDATE cart SET quantity = ? WHERE id = ?");
    $stmt->execute([$quantity, $id]);
    
    sendResponse([
        'success' => true,
        'message' => 'Sepet güncellendi'
    ]);
}

function handleDelete($db) {
    $user = validateSession($db);
    
    if (!$user) {
        sendError('Oturum gerekli', 401);
    }
    
    $data = getRequestData();
    $id = $data['id'] ?? null;
    $userId = isset($data['user_id']) ? intval($data['user_id']) : null;
    
    // Tüm sepeti temizle
    if ($userId !== null) {
        if ($userId != $user['id'] && !$user['is_admin']) {
            sendError('Yetkiniz yok', 403);
        }
        
        $stmt = $db->prepare("DELETE FROM cart WHERE user_id = ?");
        $stmt->execute([$userId]);
        
        sendResponse([
            'success' => true,
            'message' => 'Sepet temizlendi'
        ]);
    }
    
    // Tek öğe sil
    if (!$id) {
        sendError('Sepet ID veya user_id gerekli', 400);
    }
    
    $id = intval($id);
    
    // Sepet öğesini kontrol et
    $stmt = $db->prepare("SELECT user_id FROM cart WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch();
    
    if (!$item) {
        sendError('Sepet öğesi bulunamadı', 404);
    }
    
    // Sadece sahibi silebilir
    if ($item['user_id'] != $user['id'] && !$user['is_admin']) {
        sendError('Yetkiniz yok', 403);
    }
    
    $stmt = $db->prepare("DELETE FROM cart WHERE id = ?");
    $stmt->execute([$id]);
    
    sendResponse([
        'success' => true,
        'message' => 'Ürün sepetten çıkarıldı'
    ]);
}
