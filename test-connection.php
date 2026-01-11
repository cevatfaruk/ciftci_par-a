<?php
/**
 * Çiftçi Parça - Veritabanı Bağlantı Testi
 */

require_once 'config.php';

header('Content-Type: text/html; charset=utf-8');

echo "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <title>Veritabanı Bağlantı Testi</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; }
        .success { color: green; }
        .error { color: red; }
        .info { background: #f0f0f0; padding: 10px; margin: 10px 0; border-radius: 5px; }
    </style>
</head>
<body>
    <h1>🌾 Çiftçi Parça - Veritabanı Bağlantı Testi</h1>";

try {
    $db = getDBConnection();
    echo "<div class='success'>✓ Veritabanı bağlantısı başarılı!</div>";
    
    echo "<div class='info'>";
    echo "<strong>Bağlantı Bilgileri:</strong><br>";
    echo "Host: " . DB_HOST . "<br>";
    echo "Database: " . DB_NAME . "<br>";
    echo "User: " . DB_USER . "<br>";
    echo "</div>";
    
    // Tabloları kontrol et
    $tables = ['users', 'sessions', 'products', 'cart', 'orders', 'order_items', 'addresses'];
    echo "<h2>Tablo Kontrolü:</h2>";
    
    foreach ($tables as $table) {
        try {
            $stmt = $db->query("SELECT COUNT(*) as count FROM $table");
            $count = $stmt->fetch()['count'];
            echo "<div class='success'>✓ $table tablosu mevcut ($count kayıt)</div>";
        } catch (PDOException $e) {
            echo "<div class='error'>✗ $table tablosu bulunamadı</div>";
        }
    }
    
    // Admin kullanıcı kontrolü
    echo "<h2>Admin Kullanıcı Kontrolü:</h2>";
    $stmt = $db->prepare("SELECT id, name, email FROM users WHERE is_admin = 1");
    $stmt->execute();
    $admins = $stmt->fetchAll();
    
    if (empty($admins)) {
        echo "<div class='error'>✗ Admin kullanıcı bulunamadı</div>";
    } else {
        foreach ($admins as $admin) {
            echo "<div class='success'>✓ Admin: {$admin['name']} ({$admin['email']})</div>";
        }
    }
    
} catch (Exception $e) {
    echo "<div class='error'>✗ Hata: " . htmlspecialchars($e->getMessage()) . "</div>";
}

echo "</body></html>";
