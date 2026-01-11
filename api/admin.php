<?php
/**
 * Çiftçi Parça - Admin API
 * Tüm endpoint'ler admin session gerektirir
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
    
    // Login ve check-session için session kontrolü yok
    if (in_array($action, ['login', 'check-session'])) {
        switch ($action) {
            case 'login':
                adminLogin($db, $data);
                break;
            case 'check-session':
                checkAdminSession($db, $data);
                break;
        }
        return;
    }
    
    // Diğer tüm işlemler için admin session gerekli
    $admin = validateAdminSession($db);
    if (!$admin) {
        sendError('Admin oturumu gerekli', 401);
    }
    
    switch ($action) {
        case 'logout':
            adminLogout($db, $data);
            break;
        case 'approve-product':
            approveProduct($db, $data);
            break;
        case 'reject-product':
            rejectProduct($db, $data);
            break;
        case 'update-order-status':
            updateOrderStatus($db, $data);
            break;
        case 'ban-user':
            banUser($db, $data);
            break;
        case 'unban-user':
            unbanUser($db, $data);
            break;
        case 'delete-user':
            deleteUser($db, $data);
            break;
        default:
            sendError('Geçersiz işlem', 400);
    }
}

function handleGet($db, $action) {
    // Tüm GET işlemleri admin session gerektirir
    $admin = validateAdminSession($db);
    if (!$admin) {
        sendError('Admin oturumu gerekli', 401);
    }
    
    switch ($action) {
        case 'stats':
            getStats($db);
            break;
        case 'users':
            getUsers($db);
            break;
        case 'orders':
            getOrders($db);
            break;
        case 'recent-products':
            getRecentProducts($db);
            break;
        case 'pending-products':
            getPendingProducts($db);
            break;
        case 'categories':
            getCategoryStats($db);
            break;
        case 'product-sales':
            getProductSales($db);
            break;
        default:
            sendError('Geçersiz işlem', 400);
    }
}

function adminLogin($db, $data) {
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';
    
    if (empty($email) || empty($password)) {
        sendError('E-posta ve şifre gereklidir', 400);
    }
    
    // Admin kullanıcıyı bul
    $stmt = $db->prepare("SELECT id, name, email, password, is_admin, is_banned FROM users WHERE email = ? AND is_admin = 1");
    $stmt->execute([$email]);
    $admin = $stmt->fetch();
    
    if (!$admin) {
        sendError('E-posta veya şifre hatalı', 401);
    }
    
    if ($admin['is_banned']) {
        sendError('Hesabınız engellenmiştir', 403);
    }
    
    if (!password_verify($password, $admin['password'])) {
        sendError('E-posta veya şifre hatalı', 401);
    }
    
    // Admin session oluştur (24 saat)
    $token = bin2hex(random_bytes(32));
    $expiresAt = date('Y-m-d H:i:s', strtotime('+24 hours'));
    
    try {
        // Eski session'ları temizle
        $stmt = $db->prepare("DELETE FROM sessions WHERE user_id = ? OR expires_at < NOW()");
        $stmt->execute([$admin['id']]);
        
        $stmt = $db->prepare("INSERT INTO sessions (user_id, session_token, expires_at) VALUES (?, ?, ?)");
        $stmt->execute([$admin['id'], $token, $expiresAt]);
    } catch (PDOException $e) {
        // Sessions tablosu yoksa devam et
    }
    
    sendResponse([
        'success' => true,
        'message' => 'Admin girişi başarılı',
        'session_token' => $token,
        'admin' => [
            'id' => $admin['id'],
            'name' => $admin['name'],
            'email' => $admin['email']
        ]
    ]);
}

function checkAdminSession($db, $data) {
    $token = $data['session_token'] ?? getSessionToken();
    
    if (!$token) {
        sendError('Session token gerekli', 401);
    }
    
    $admin = validateAdminSession($db, $token);
    
    if (!$admin) {
        sendError('Geçersiz veya süresi dolmuş admin session', 401);
    }
    
    sendResponse([
        'success' => true,
        'admin' => [
            'id' => $admin['id'],
            'name' => $admin['name'],
            'email' => $admin['email']
        ]
    ]);
}

function adminLogout($db, $data) {
    $token = $data['session_token'] ?? getSessionToken();
    
    if ($token) {
        $stmt = $db->prepare("DELETE FROM sessions WHERE session_token = ?");
        $stmt->execute([$token]);
    }
    
    sendResponse([
        'success' => true,
        'message' => 'Admin çıkışı başarılı'
    ]);
}

function getStats($db) {
    // Toplam ürün sayısı
    $stmt = $db->query("SELECT COUNT(*) as total FROM products");
    $totalProducts = $stmt->fetch()['total'];
    
    // Toplam kullanıcı sayısı
    $stmt = $db->query("SELECT COUNT(*) as total FROM users WHERE is_admin = 0");
    $totalUsers = $stmt->fetch()['total'];
    
    // Toplam sipariş sayısı
    $stmt = $db->query("SELECT COUNT(*) as total FROM orders");
    $totalOrders = $stmt->fetch()['total'];
    
    // Toplam gelir
    $stmt = $db->query("SELECT SUM(total_amount) as total FROM orders WHERE status != 'cancelled'");
    $totalRevenue = $stmt->fetch()['total'] ?? 0;
    
    // Onay bekleyen ürünler
    $stmt = $db->query("SELECT COUNT(*) as total FROM products WHERE status = 'pending'");
    $pendingProducts = $stmt->fetch()['total'];
    
    sendResponse([
        'success' => true,
        'stats' => [
            'total_products' => (int)$totalProducts,
            'total_users' => (int)$totalUsers,
            'total_orders' => (int)$totalOrders,
            'total_revenue' => floatval($totalRevenue),
            'pending_products' => (int)$pendingProducts
        ]
    ]);
}

function getUsers($db) {
    $stmt = $db->query("
        SELECT id, name, email, phone, is_banned, created_at 
        FROM users 
        WHERE is_admin = 0 
        ORDER BY created_at DESC
    ");
    $users = $stmt->fetchAll();
    
    sendResponse([
        'success' => true,
        'users' => $users
    ]);
}

function getOrders($db) {
    $stmt = $db->query("
        SELECT o.*, u.name as user_name, u.email as user_email
        FROM orders o
        INNER JOIN users u ON o.user_id = u.id
        ORDER BY o.created_at DESC
        LIMIT 100
    ");
    $orders = $stmt->fetchAll();
    
    sendResponse([
        'success' => true,
        'orders' => $orders
    ]);
}

function getRecentProducts($db) {
    $stmt = $db->query("
        SELECT p.*, u.name as user_name
        FROM products p
        LEFT JOIN users u ON p.user_id = u.id
        ORDER BY p.created_at DESC
        LIMIT 20
    ");
    $products = $stmt->fetchAll();
    
    sendResponse([
        'success' => true,
        'products' => $products
    ]);
}

function getPendingProducts($db) {
    $stmt = $db->query("
        SELECT p.*, u.name as user_name, u.email as user_email
        FROM products p
        LEFT JOIN users u ON p.user_id = u.id
        WHERE p.status = 'pending'
        ORDER BY p.created_at ASC
    ");
    $products = $stmt->fetchAll();
    
    sendResponse([
        'success' => true,
        'products' => $products
    ]);
}

function approveProduct($db, $data) {
    $productId = intval($data['product_id'] ?? 0);
    
    if (!$productId) {
        sendError('Ürün ID gerekli', 400);
    }
    
    $stmt = $db->prepare("UPDATE products SET status = 'approved' WHERE id = ?");
    $stmt->execute([$productId]);
    
    if ($stmt->rowCount() == 0) {
        sendError('Ürün bulunamadı', 404);
    }
    
    sendResponse([
        'success' => true,
        'message' => 'Ürün onaylandı'
    ]);
}

function rejectProduct($db, $data) {
    $productId = intval($data['product_id'] ?? 0);
    
    if (!$productId) {
        sendError('Ürün ID gerekli', 400);
    }
    
    $stmt = $db->prepare("UPDATE products SET status = 'rejected' WHERE id = ?");
    $stmt->execute([$productId]);
    
    if ($stmt->rowCount() == 0) {
        sendError('Ürün bulunamadı', 404);
    }
    
    sendResponse([
        'success' => true,
        'message' => 'Ürün reddedildi'
    ]);
}

function updateOrderStatus($db, $data) {
    $orderId = intval($data['order_id'] ?? 0);
    $status = trim($data['status'] ?? '');
    
    if (!$orderId) {
        sendError('Sipariş ID gerekli', 400);
    }
    
    $allowedStatuses = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];
    if (!in_array($status, $allowedStatuses)) {
        sendError('Geçersiz durum', 400);
    }
    
    $stmt = $db->prepare("UPDATE orders SET status = ? WHERE id = ?");
    $stmt->execute([$status, $orderId]);
    
    if ($stmt->rowCount() == 0) {
        sendError('Sipariş bulunamadı', 404);
    }
    
    sendResponse([
        'success' => true,
        'message' => 'Sipariş durumu güncellendi'
    ]);
}

function banUser($db, $data) {
    $userId = intval($data['user_id'] ?? 0);
    
    if (!$userId) {
        sendError('Kullanıcı ID gerekli', 400);
    }
    
    // Admin kendini banlayamaz
    $stmt = $db->prepare("SELECT is_admin FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    
    if ($user && $user['is_admin']) {
        sendError('Admin kullanıcı banlanamaz', 400);
    }
    
    $stmt = $db->prepare("UPDATE users SET is_banned = 1 WHERE id = ?");
    $stmt->execute([$userId]);
    
    // Session'ları temizle
    $stmt = $db->prepare("DELETE FROM sessions WHERE user_id = ?");
    $stmt->execute([$userId]);
    
    sendResponse([
        'success' => true,
        'message' => 'Kullanıcı banlandı'
    ]);
}

function unbanUser($db, $data) {
    $userId = intval($data['user_id'] ?? 0);
    
    if (!$userId) {
        sendError('Kullanıcı ID gerekli', 400);
    }
    
    $stmt = $db->prepare("UPDATE users SET is_banned = 0 WHERE id = ?");
    $stmt->execute([$userId]);
    
    sendResponse([
        'success' => true,
        'message' => 'Kullanıcı banı kaldırıldı'
    ]);
}

function deleteUser($db, $data) {
    $userId = intval($data['user_id'] ?? 0);
    
    if (!$userId) {
        sendError('Kullanıcı ID gerekli', 400);
    }
    
    // Admin kendini silemez
    $stmt = $db->prepare("SELECT is_admin FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    
    if ($user && $user['is_admin']) {
        sendError('Admin kullanıcı silinemez', 400);
    }
    
    $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    
    sendResponse([
        'success' => true,
        'message' => 'Kullanıcı silindi'
    ]);
}

function getCategoryStats($db) {
    $stmt = $db->query("
        SELECT category, COUNT(*) as count, SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_count
        FROM products
        GROUP BY category
    ");
    $stats = $stmt->fetchAll();
    
    sendResponse([
        'success' => true,
        'categories' => $stats
    ]);
}

function getProductSales($db) {
    $stmt = $db->query("
        SELECT 
            oi.product_id,
            oi.product_name,
            SUM(oi.quantity) as total_sold,
            SUM(oi.product_price * oi.quantity) as total_revenue
        FROM order_items oi
        INNER JOIN orders o ON oi.order_id = o.id
        WHERE o.status != 'cancelled'
        GROUP BY oi.product_id, oi.product_name
        ORDER BY total_sold DESC
        LIMIT 20
    ");
    $sales = $stmt->fetchAll();
    
    sendResponse([
        'success' => true,
        'sales' => $sales
    ]);
}
