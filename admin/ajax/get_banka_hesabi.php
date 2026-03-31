<?php
session_start();
require_once '../includes/db.php';

// Oturum kontrolü
if (!isset($_SESSION['admin_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Oturum bulunamadı']);
    exit;
}

// CSRF token kontrolü
if (!isset($_GET['csrf_token']) || !isset($_SESSION['csrf_token']) || 
    $_GET['csrf_token'] !== $_SESSION['csrf_token']) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'CSRF token geçersiz']);
    exit;
}

// ID kontrolü
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Geçersiz ID']);
    exit;
}

try {
    // Banka hesabı bilgilerini getir
    $stmt = $db->prepare("SELECT * FROM banka_hesaplari WHERE id = ?");
    $stmt->execute([(int)$_GET['id']]);
    $hesap = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($hesap) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'hesap' => $hesap]);
    } else {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Hesap bulunamadı']);
    }
} catch(PDOException $e) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Veritabanı hatası: ' . $e->getMessage()]);
} 