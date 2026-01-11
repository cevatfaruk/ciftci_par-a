<?php
/**
 * Çiftçi Parça - Veritabanı Yapısını Kontrol Et ve Düzelt
 */

require_once 'config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $db = getDBConnection();
    $fixes = [];
    
    // Status kolonunu kontrol et
    try {
        $stmt = $db->query("SHOW COLUMNS FROM products LIKE 'status'");
        if ($stmt->rowCount() == 0) {
            $db->exec("ALTER TABLE products ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'approved' AFTER user_id");
            $db->exec("ALTER TABLE products ADD INDEX status (status)");
            $fixes[] = "products.status kolonu eklendi";
        }
    } catch (PDOException $e) {
        $fixes[] = "products tablosu kontrol edilemedi: " . $e->getMessage();
    }
    
    // Sessions tablosunu kontrol et
    try {
        $stmt = $db->query("SHOW TABLES LIKE 'sessions'");
        if ($stmt->rowCount() == 0) {
            $db->exec("
                CREATE TABLE sessions (
                    id INT(11) NOT NULL AUTO_INCREMENT,
                    user_id INT(11) NOT NULL,
                    session_token VARCHAR(64) NOT NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    expires_at TIMESTAMP NOT NULL,
                    PRIMARY KEY (id),
                    UNIQUE KEY session_token (session_token),
                    KEY user_id (user_id),
                    KEY expires_at (expires_at),
                    CONSTRAINT sessions_ibfk_1 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $fixes[] = "sessions tablosu oluşturuldu";
        }
    } catch (PDOException $e) {
        $fixes[] = "sessions tablosu kontrol edilemedi: " . $e->getMessage();
    }
    
    // Süresi dolan session'ları temizle
    try {
        $stmt = $db->exec("DELETE FROM sessions WHERE expires_at < NOW()");
        if ($stmt > 0) {
            $fixes[] = "$stmt adet süresi dolmuş session temizlendi";
        }
    } catch (PDOException $e) {
        // Sessions tablosu yoksa devam et
    }
    
    sendResponse([
        'success' => true,
        'message' => 'Veritabanı kontrolü tamamlandı',
        'fixes' => $fixes
    ]);
    
} catch (Exception $e) {
    sendError('Hata: ' . $e->getMessage(), 500);
}
