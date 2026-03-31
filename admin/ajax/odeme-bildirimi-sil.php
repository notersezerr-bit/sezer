<?php
session_start();
require_once '../includes/db.php';

// Oturum ve CSRF kontrolü
if (!isset($_SESSION['admin_id']) || !isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    echo json_encode(['success' => false, 'message' => 'Yetkisiz erişim.']);
    exit;
}

if (!isset($_POST['bildirim_id']) || !is_numeric($_POST['bildirim_id'])) {
    echo json_encode(['success' => false, 'message' => 'Geçersiz bildirim ID.']);
    exit;
}

$bildirim_id = (int)$_POST['bildirim_id'];

try {
    // Önce bildirimin var olup olmadığını kontrol et
    $stmt = $db->prepare("SELECT bildirim_id FROM odeme_bildirimleri WHERE bildirim_id = ?");
    $stmt->execute([$bildirim_id]);
    
    if ($stmt->rowCount() === 0) {
        echo json_encode(['success' => false, 'message' => 'Bildirim bulunamadı.']);
        exit;
    }

    // Bildirimi sil
    $stmt = $db->prepare("DELETE FROM odeme_bildirimleri WHERE bildirim_id = ?");
    $stmt->execute([$bildirim_id]);

    // Admin log kaydı
    $admin_id = $_SESSION['admin_id'];
    $log_stmt = $db->prepare("INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (?, ?, ?)");
    $log_stmt->execute([$admin_id, "Ödeme bildirimi silindi: #" . $bildirim_id, $_SERVER['REMOTE_ADDR']]);

    echo json_encode(['success' => true, 'message' => 'Bildirim başarıyla silindi.']);
} catch (PDOException $e) {
    error_log($e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Bir hata oluştu.']);
} 