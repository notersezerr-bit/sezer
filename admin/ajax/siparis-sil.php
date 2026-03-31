<?php
session_start();
require_once '../includes/db.php';

// Oturum ve CSRF kontrolü
if (!isset($_SESSION['admin_id']) || !isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    echo json_encode(['success' => false, 'message' => 'Yetkisiz erişim!']);
    exit;
}

try {
    // Tekli silme işlemi
    if (isset($_POST['siparis_kodu'])) {
        $siparis_kodu = $_POST['siparis_kodu'];
        
        // Önce siparişin var olduğunu kontrol et
        $stmt = $db->prepare("SELECT siparis_id FROM siparisler WHERE siparis_kodu = ?");
        $stmt->execute([$siparis_kodu]);
        $siparis = $stmt->fetch();
        
        if (!$siparis) {
            echo json_encode(['success' => false, 'message' => 'Sipariş bulunamadı!']);
            exit;
        }
        
        // Sipariş detaylarını sil
        $stmt = $db->prepare("DELETE FROM siparis_detaylari WHERE siparis_id = ?");
        $stmt->execute([$siparis['siparis_id']]);
        
        // Siparişi sil
        $stmt = $db->prepare("DELETE FROM siparisler WHERE siparis_id = ?");
        $stmt->execute([$siparis['siparis_id']]);
        
        echo json_encode(['success' => true, 'message' => 'Sipariş başarıyla silindi.']);
    }
    // Toplu silme işlemi
    elseif (isset($_POST['siparis_kodlari'])) {
        $siparis_kodlari = json_decode($_POST['siparis_kodlari'], true);
        
        if (!is_array($siparis_kodlari) || empty($siparis_kodlari)) {
            echo json_encode(['success' => false, 'message' => 'Geçersiz sipariş kodları!']);
            exit;
        }
        
        $db->beginTransaction();
        
        try {
            // Siparişlerin var olduğunu kontrol et
            $placeholders = str_repeat('?,', count($siparis_kodlari) - 1) . '?';
            $stmt = $db->prepare("SELECT siparis_id FROM siparisler WHERE siparis_kodu IN ($placeholders)");
            $stmt->execute($siparis_kodlari);
            $siparisler = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if (count($siparisler) !== count($siparis_kodlari)) {
                throw new Exception('Bazı siparişler bulunamadı!');
            }
            
            // Sipariş detaylarını sil
            $placeholders = str_repeat('?,', count($siparisler) - 1) . '?';
            $stmt = $db->prepare("DELETE FROM siparis_detaylari WHERE siparis_id IN ($placeholders)");
            $stmt->execute($siparisler);
            
            // Siparişleri sil
            $stmt = $db->prepare("DELETE FROM siparisler WHERE siparis_id IN ($placeholders)");
            $stmt->execute($siparisler);
            
            $db->commit();
            echo json_encode(['success' => true, 'message' => count($siparisler) . ' adet sipariş başarıyla silindi.']);
        } catch (Exception $e) {
            $db->rollBack();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Geçersiz istek!']);
    }
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Veritabanı hatası: ' . $e->getMessage()]);
} 