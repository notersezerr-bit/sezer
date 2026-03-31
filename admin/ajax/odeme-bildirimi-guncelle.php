<?php
session_start();
require_once '../includes/db.php';

// Oturum kontrolü
if (!isset($_SESSION['admin_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Yetkisiz erişim']);
    exit;
}

// CSRF token kontrolü
if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || 
    $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Geçersiz token']);
    exit;
}

// POST verilerini al
$bildirim_id = isset($_POST['bildirim_id']) ? (int)$_POST['bildirim_id'] : 0;
$yeni_durum = isset($_POST['yeni_durum']) ? $_POST['yeni_durum'] : '';
$admin_notu = isset($_POST['admin_notu']) ? $_POST['admin_notu'] : '';

// Verileri kontrol et
if (!$bildirim_id || !in_array($yeni_durum, ['beklemede', 'onaylandi', 'reddedildi'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Geçersiz parametreler']);
    exit;
}

try {
    $db->beginTransaction();

    // Bildirimi güncelle
    $sql = "UPDATE odeme_bildirimleri SET 
            durum = :durum, 
            admin_notu = :admin_notu, 
            guncelleyen_admin_id = :admin_id, 
            guncelleme_tarihi = NOW() 
            WHERE bildirim_id = :bildirim_id";
    
    $stmt = $db->prepare($sql);
    $stmt->bindParam(':durum', $yeni_durum, PDO::PARAM_STR);
    $stmt->bindParam(':admin_notu', $admin_notu, PDO::PARAM_STR);
    $stmt->bindParam(':admin_id', $_SESSION['admin_id'], PDO::PARAM_INT);
    $stmt->bindParam(':bildirim_id', $bildirim_id, PDO::PARAM_INT);
    
    if ($stmt->execute()) {
        // Bildirim başarıyla güncellendi
        
        // Sipariş durumunu da güncelle
        if ($yeni_durum == 'onaylandi' || $yeni_durum == 'reddedildi') {
            $sql_siparis = "UPDATE siparisler s 
                           INNER JOIN odeme_bildirimleri ob ON s.siparis_id = ob.siparis_id 
                           SET s.odeme_durumu = :odeme_durumu 
                           WHERE ob.bildirim_id = :bildirim_id";
            
            $stmt_siparis = $db->prepare($sql_siparis);
            $odeme_durumu = ($yeni_durum == 'onaylandi') ? 'onaylandı' : 'iptal_edildi';
            $stmt_siparis->bindParam(':odeme_durumu', $odeme_durumu, PDO::PARAM_STR);
            $stmt_siparis->bindParam(':bildirim_id', $bildirim_id, PDO::PARAM_INT);
            $stmt_siparis->execute();
        }
        
        $db->commit();
        
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
    } else {
        throw new Exception("Güncelleme başarısız");
    }
} catch (Exception $e) {
    $db->rollBack();
    
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} 