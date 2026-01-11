<?php
/**
 * Çiftçi Parça - Resim Yükleme Endpoint'i
 */

require_once 'config.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Session-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Session kontrolü
$user = validateSession($db = getDBConnection());
if (!$user) {
    sendError('Oturum gerekli', 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Sadece POST istekleri kabul edilir', 405);
}

if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    sendError('Resim yüklenemedi', 400);
}

$file = $_FILES['image'];
$maxSize = 5 * 1024 * 1024; // 5MB

// Dosya boyutu kontrolü
if ($file['size'] > $maxSize) {
    sendError('Dosya boyutu 5MB\'dan büyük olamaz', 400);
}

// MIME type kontrolü
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

$allowedMimes = [
    'image/jpeg',
    'image/jpg',
    'image/png',
    'image/gif',
    'image/webp'
];

if (!in_array($mimeType, $allowedMimes)) {
    sendError('Geçersiz dosya tipi. Sadece JPG, PNG, GIF ve WEBP kabul edilir', 400);
}

// Dosya uzantısı kontrolü
$extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

if (!in_array($extension, $allowedExtensions)) {
    sendError('Geçersiz dosya uzantısı', 400);
}

// Tehlikeli dosya adı kontrolü
$filename = pathinfo($file['name'], PATHINFO_FILENAME);
$dangerousExtensions = ['php', 'exe', 'sh', 'bat', 'cmd'];
if (in_array(strtolower($filename), $dangerousExtensions) || in_array($extension, $dangerousExtensions)) {
    sendError('Güvenlik nedeniyle bu dosya tipi kabul edilmez', 400);
}

// Uploads klasörünü oluştur
$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Benzersiz dosya adı oluştur
$newFilename = uniqid('img_', true) . '.' . $extension;
$targetPath = $uploadDir . $newFilename;

// Dosyayı taşı
if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
    sendError('Dosya kaydedilemedi', 500);
}

// URL oluştur
$baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'];
$relativePath = '/uploads/' . $newFilename;
$imageUrl = $baseUrl . dirname($_SERVER['SCRIPT_NAME']) . $relativePath;

sendResponse([
    'success' => true,
    'message' => 'Resim yüklendi',
    'image_url' => $imageUrl,
    'filename' => $newFilename
], 201);
