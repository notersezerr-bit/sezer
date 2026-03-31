<?php
require_once '../includes/db.php';
session_start();

// Oturum kontrolü
if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'Oturum geçersiz']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['id']) && isset($_POST['durum'])) {
    $id = intval($_POST['id']);
    $durum = $_POST['durum'] === 'aktif' ? 'aktif' : 'pasif';
    
    try {
        $sql = "UPDATE gonderim SET durum = :durum WHERE id = :id";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':durum' => $durum,
            ':id' => $id
        ]);

        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Gönderi ücreti durumu güncellendi: ID-' . $id . ' -> ' . $durum,
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);

        echo json_encode(['success' => true]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Veritabanı hatası']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Geçersiz istek']);
} 