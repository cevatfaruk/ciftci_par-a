<?php
/**
 * Çiftçi Parça - Ürün API
 */

require_once '../config.php';

$db = getDBConnection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    // Status kolonunu kontrol et ve yoksa ekle
    checkStatusColumn($db);
    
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

function checkStatusColumn($db) {
    try {
        $stmt = $db->query("SHOW COLUMNS FROM products LIKE 'status'");
        if ($stmt->rowCount() == 0) {
            $db->exec("ALTER TABLE products ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'approved' AFTER user_id");
            $db->exec("ALTER TABLE products ADD INDEX status (status)");
        }
    } catch (PDOException $e) {
        // Tablo yoksa veya hata varsa devam et
    }
}

function handleGet($db) {
    $id = $_GET['id'] ?? null;
    
    if ($id) {
        getProduct($db, $id);
    } else {
        getProducts($db);
    }
}

function getProduct($db, $id) {
    $stmt = $db->prepare("
        SELECT p.*, u.name as user_name
        FROM products p
        LEFT JOIN users u ON p.user_id = u.id
        WHERE p.id = ?
    ");
    $stmt->execute([$id]);
    $product = $stmt->fetch();
    
    if (!$product) {
        sendError('Ürün bulunamadı', 404);
    }
    
    sendResponse([
        'success' => true,
        'product' => $product
    ]);
}

function getProducts($db) {
    $category = $_GET['category'] ?? '';
    $search = $_GET['search'] ?? '';
    $userId = $_GET['user_id'] ?? null;
    $status = $_GET['status'] ?? null;
    $orderBy = $_GET['order_by'] ?? 'created_at';
    $orderDir = strtoupper($_GET['order_dir'] ?? 'DESC');
    $page = intval($_GET['page'] ?? 1);
    $limit = intval($_GET['limit'] ?? 20);
    
    // Güvenlik: order_by whitelist
    $allowedOrderBy = ['name', 'price', 'created_at', 'category'];
    if (!in_array($orderBy, $allowedOrderBy)) {
        $orderBy = 'created_at';
    }
    
    // Güvenlik: order_dir kontrolü
    if (!in_array($orderDir, ['ASC', 'DESC'])) {
        $orderDir = 'DESC';
    }
    
    // Limit kontrolü
    $limit = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;
    
    $where = [];
    $params = [];
    
    // Ana sayfada sadece approved ürünler gösterilir (status parametresi yoksa)
    if (!$status && !$userId) {
        $where[] = "p.status = 'approved'";
    } elseif ($status) {
        $where[] = "p.status = ?";
        $params[] = $status;
    }
    
    if ($category) {
        $where[] = "p.category = ?";
        $params[] = $category;
    }
    
    if ($search) {
        $where[] = "(p.name LIKE ? OR p.description LIKE ?)";
        $searchParam = "%$search%";
        $params[] = $searchParam;
        $params[] = $searchParam;
    }
    
    if ($userId !== null) {
        $where[] = "p.user_id = ?";
        $params[] = $userId;
    }
    
    $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
    
    // Toplam sayı
    $countStmt = $db->prepare("SELECT COUNT(*) as total FROM products p $whereClause");
    $countStmt->execute($params);
    $total = $countStmt->fetch()['total'];
    
    // Ürünler
    $sql = "
        SELECT p.*, u.name as user_name
        FROM products p
        LEFT JOIN users u ON p.user_id = u.id
        $whereClause
        ORDER BY p.$orderBy $orderDir
        LIMIT ? OFFSET ?
    ";
    
    $params[] = $limit;
    $params[] = $offset;
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll();
    
    sendResponse([
        'success' => true,
        'products' => $products,
        'pagination' => [
            'total' => (int)$total,
            'page' => $page,
            'limit' => $limit,
            'pages' => ceil($total / $limit)
        ]
    ]);
}

function handlePost($db) {
    $user = validateSession($db);
    $data = getRequestData();
    
    $name = trim($data['name'] ?? '');
    $category = trim($data['category'] ?? '');
    $price = floatval($data['price'] ?? 0);
    $description = trim($data['description'] ?? '');
    $imageUrl = trim($data['image_url'] ?? '');
    $emoji = trim($data['emoji'] ?? '');
    $isImage = isset($data['is_image']) ? (int)$data['is_image'] : 1;
    $userId = $data['user_id'] ?? ($user ? $user['id'] : null);
    
    if (empty($name) || empty($category) || $price <= 0) {
        sendError('İsim, kategori ve fiyat zorunludur', 400);
    }
    
    $allowedCategories = ['tohum', 'gubre', 'aletler', 'sulama'];
    if (!in_array($category, $allowedCategories)) {
        sendError('Geçersiz kategori', 400);
    }
    
    // Kullanıcı ürünü ise pending, admin ürünü ise approved
    $isUserProduct = ($userId && (!$user || $user['id'] != $userId || !$user['is_admin'])) ? 1 : 0;
    $status = ($isUserProduct || ($user && !$user['is_admin'])) ? 'pending' : 'approved';
    
    $stmt = $db->prepare("
        INSERT INTO products (name, category, price, description, image_url, emoji, is_image, is_user_product, user_id, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    $stmt->execute([
        $name, $category, $price, $description, $imageUrl, $emoji, $isImage, $isUserProduct, $userId, $status
    ]);
    
    $productId = $db->lastInsertId();
    
    sendResponse([
        'success' => true,
        'message' => 'Ürün eklendi',
        'product_id' => $productId,
        'status' => $status
    ], 201);
}

function handlePut($db) {
    $user = validateSession($db);
    $data = getRequestData();
    
    if (!$user) {
        sendError('Oturum gerekli', 401);
    }
    
    $id = intval($data['id'] ?? 0);
    
    if (!$id) {
        sendError('Ürün ID gerekli', 400);
    }
    
    // Ürünü kontrol et
    $stmt = $db->prepare("SELECT user_id, is_user_product FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $product = $stmt->fetch();
    
    if (!$product) {
        sendError('Ürün bulunamadı', 404);
    }
    
    // Sadece sahibi veya admin güncelleyebilir
    if ($product['user_id'] != $user['id'] && !$user['is_admin']) {
        sendError('Yetkiniz yok', 403);
    }
    
    $name = trim($data['name'] ?? '');
    $category = trim($data['category'] ?? '');
    $price = floatval($data['price'] ?? 0);
    $description = trim($data['description'] ?? '');
    $imageUrl = trim($data['image_url'] ?? '');
    $emoji = trim($data['emoji'] ?? '');
    $isImage = isset($data['is_image']) ? (int)$data['is_image'] : 1;
    
    if (empty($name) || empty($category) || $price <= 0) {
        sendError('İsim, kategori ve fiyat zorunludur', 400);
    }
    
    $allowedCategories = ['tohum', 'gubre', 'aletler', 'sulama'];
    if (!in_array($category, $allowedCategories)) {
        sendError('Geçersiz kategori', 400);
    }
    
    $stmt = $db->prepare("
        UPDATE products 
        SET name = ?, category = ?, price = ?, description = ?, image_url = ?, emoji = ?, is_image = ?
        WHERE id = ?
    ");
    
    $stmt->execute([$name, $category, $price, $description, $imageUrl, $emoji, $isImage, $id]);
    
    sendResponse([
        'success' => true,
        'message' => 'Ürün güncellendi'
    ]);
}

function handleDelete($db) {
    $user = validateSession($db);
    $data = getRequestData();
    
    if (!$user) {
        sendError('Oturum gerekli', 401);
    }
    
    $id = intval($data['id'] ?? $_GET['id'] ?? 0);
    
    if (!$id) {
        sendError('Ürün ID gerekli', 400);
    }
    
    // Ürünü kontrol et
    $stmt = $db->prepare("SELECT user_id FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $product = $stmt->fetch();
    
    if (!$product) {
        sendError('Ürün bulunamadı', 404);
    }
    
    // Sadece sahibi veya admin silebilir
    if ($product['user_id'] != $user['id'] && !$user['is_admin']) {
        sendError('Yetkiniz yok', 403);
    }
    
    $stmt = $db->prepare("DELETE FROM products WHERE id = ?");
    $stmt->execute([$id]);
    
    sendResponse([
        'success' => true,
        'message' => 'Ürün silindi'
    ]);
}
