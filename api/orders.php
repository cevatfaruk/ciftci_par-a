<?php
/**
 * Çiftçi Parça - Sipariş API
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
    
    $orderId = $_GET['order_id'] ?? null;
    $userId = $_GET['user_id'] ?? null;
    
    if ($orderId) {
        getOrderDetail($db, $orderId, $user);
    } elseif ($userId) {
        // Sadece kendi siparişlerini veya admin tüm siparişleri görebilir
        if ($userId != $user['id'] && !$user['is_admin']) {
            sendError('Yetkiniz yok', 403);
        }
        getUserOrders($db, $userId);
    } else {
        sendError('order_id veya user_id gerekli', 400);
    }
}

function getOrderDetail($db, $orderId, $user) {
    $stmt = $db->prepare("SELECT * FROM orders WHERE id = ?");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    
    if (!$order) {
        sendError('Sipariş bulunamadı', 404);
    }
    
    // Sadece sahibi veya admin görebilir
    if ($order['user_id'] != $user['id'] && !$user['is_admin']) {
        sendError('Yetkiniz yok', 403);
    }
    
    // Sipariş öğelerini getir
    $stmt = $db->prepare("
        SELECT oi.*, p.name as current_name, p.image_url, p.emoji, p.is_image
        FROM order_items oi
        LEFT JOIN products p ON oi.product_id = p.id
        WHERE oi.order_id = ?
    ");
    $stmt->execute([$orderId]);
    $items = $stmt->fetchAll();
    
    $order['items'] = $items;
    
    sendResponse([
        'success' => true,
        'order' => $order
    ]);
}

function getUserOrders($db, $userId) {
    $stmt = $db->prepare("
        SELECT * FROM orders 
        WHERE user_id = ? 
        ORDER BY created_at DESC
    ");
    $stmt->execute([$userId]);
    $orders = $stmt->fetchAll();
    
    sendResponse([
        'success' => true,
        'orders' => $orders
    ]);
}

function handlePost($db) {
    $user = validateSession($db);
    
    if (!$user) {
        sendError('Oturum gerekli', 401);
    }
    
    $data = getRequestData();
    $userId = intval($data['user_id'] ?? $user['id']);
    $items = $data['items'] ?? [];
    
    // Sadece kendi siparişini oluşturabilir
    if ($userId != $user['id']) {
        sendError('Yetkiniz yok', 403);
    }
    
    if (empty($items)) {
        sendError('Sepet boş', 400);
    }
    
    // Sepeti kontrol et ve sipariş öğelerini hazırla
    $stmt = $db->prepare("
        SELECT c.*, p.name, p.price, p.status
        FROM cart c
        INNER JOIN products p ON c.product_id = p.id
        WHERE c.user_id = ? AND p.status = 'approved'
    ");
    $stmt->execute([$userId]);
    $cartItems = $stmt->fetchAll();
    
    if (empty($cartItems)) {
        sendError('Sepet boş', 400);
    }
    
    // Toplam hesapla
    $totalAmount = 0;
    $itemCount = 0;
    $orderItems = [];
    
    foreach ($cartItems as $cartItem) {
        $quantity = intval($cartItem['quantity']);
        $price = floatval($cartItem['price']);
        $subtotal = $price * $quantity;
        
        $totalAmount += $subtotal;
        $itemCount += $quantity;
        
        $orderItems[] = [
            'product_id' => $cartItem['product_id'],
            'product_name' => $cartItem['name'],
            'product_price' => $price,
            'quantity' => $quantity
        ];
    }
    
    // Transaction başlat
    $db->beginTransaction();
    
    try {
        // Sipariş oluştur
        $stmt = $db->prepare("
            INSERT INTO orders (user_id, total_amount, item_count, status)
            VALUES (?, ?, ?, 'pending')
        ");
        $stmt->execute([$userId, $totalAmount, $itemCount]);
        $orderId = $db->lastInsertId();
        
        // Sipariş öğelerini ekle
        $stmt = $db->prepare("
            INSERT INTO order_items (order_id, product_id, product_name, product_price, quantity)
            VALUES (?, ?, ?, ?, ?)
        ");
        
        foreach ($orderItems as $item) {
            $stmt->execute([
                $orderId,
                $item['product_id'],
                $item['product_name'],
                $item['product_price'],
                $item['quantity']
            ]);
        }
        
        // Sepeti temizle
        $stmt = $db->prepare("DELETE FROM cart WHERE user_id = ?");
        $stmt->execute([$userId]);
        
        $db->commit();
        
        sendResponse([
            'success' => true,
            'message' => 'Sipariş oluşturuldu',
            'order_id' => $orderId,
            'total_amount' => $totalAmount,
            'item_count' => $itemCount
        ], 201);
        
    } catch (Exception $e) {
        $db->rollBack();
        throw $e;
    }
}

function handlePut($db) {
    $user = validateSession($db);
    
    if (!$user) {
        sendError('Oturum gerekli', 401);
    }
    
    // Sadece admin sipariş durumunu güncelleyebilir
    if (!$user['is_admin']) {
        sendError('Yetkiniz yok', 403);
    }
    
    $data = getRequestData();
    $orderId = intval($data['order_id'] ?? 0);
    $status = trim($data['status'] ?? '');
    
    if (!$orderId) {
        sendError('Sipariş ID gerekli', 400);
    }
    
    $allowedStatuses = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];
    if (!in_array($status, $allowedStatuses)) {
        sendError('Geçersiz durum', 400);
    }
    
    // Siparişi kontrol et
    $stmt = $db->prepare("SELECT id FROM orders WHERE id = ?");
    $stmt->execute([$orderId]);
    if (!$stmt->fetch()) {
        sendError('Sipariş bulunamadı', 404);
    }
    
    $stmt = $db->prepare("UPDATE orders SET status = ? WHERE id = ?");
    $stmt->execute([$status, $orderId]);
    
    sendResponse([
        'success' => true,
        'message' => 'Sipariş durumu güncellendi'
    ]);
}
