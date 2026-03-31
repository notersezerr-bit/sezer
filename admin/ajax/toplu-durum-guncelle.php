<?php
session_start();
require_once '../includes/db.php';

// Oturum ve CSRF kontrolü
if (!isset($_SESSION['admin_id']) || !isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    echo json_encode(['success' => false, 'message' => 'Yetkisiz erişim']);
    exit;
}

if (!isset($_POST['siparis_kodlari']) || !isset($_POST['yeni_durum'])) {
    echo json_encode(['success' => false, 'message' => 'Eksik parametreler']);
    exit;
}

$siparis_kodlari = json_decode($_POST['siparis_kodlari'], true);
$yeni_durum = $_POST['yeni_durum'];

// Durum kontrolü
$izinli_durumlar = ['beklemede', 'hazirlaniyor', 'yolda', 'teslim_edildi', 'iptal_edildi'];
if (!in_array($yeni_durum, $izinli_durumlar)) {
    echo json_encode(['success' => false, 'message' => 'Geçersiz durum']);
    exit;
}

try {
    $db->beginTransaction();

    // Sipariş kodlarını güvenli hale getir
    $placeholders = str_repeat('?,', count($siparis_kodlari) - 1) . '?';
    
    // Sipariş durumlarını güncelle
    $stmt = $db->prepare("UPDATE siparisler SET siparis_durumu = ? WHERE siparis_kodu IN ($placeholders)");
    $params = array_merge([$yeni_durum], $siparis_kodlari);
    $stmt->execute($params);

    // Ödeme durumlarını güncelle
    if (in_array($yeni_durum, ['hazirlaniyor', 'yolda', 'teslim_edildi'])) {
        // Hazırlanıyor, yolda veya teslim edildi durumlarında ödeme durumunu onaylandı yap
        $stmt = $db->prepare("UPDATE siparisler SET odeme_durumu = 'onaylandı' WHERE siparis_kodu IN ($placeholders) AND odeme_durumu = 'beklemede'");
        $stmt->execute($siparis_kodlari);
    } elseif ($yeni_durum === 'beklemede') {
        // Beklemede durumunda ödeme durumunu da beklemede yap
        $stmt = $db->prepare("UPDATE siparisler SET odeme_durumu = 'beklemede' WHERE siparis_kodu IN ($placeholders)");
        $stmt->execute($siparis_kodlari);
    } elseif ($yeni_durum === 'iptal_edildi') {
        // İptal edildi durumunda ödeme durumunu da iptal edildi yap
        $stmt = $db->prepare("UPDATE siparisler SET odeme_durumu = 'iptal_edildi' WHERE siparis_kodu IN ($placeholders)");
        $stmt->execute($siparis_kodlari);
    }

    $db->commit();
    
    echo json_encode([
        'success' => true,
        'message' => count($siparis_kodlari) . ' adet siparişin durumu başarıyla güncellendi'
    ]);
} catch(PDOException $e) {
    $db->rollBack();
    error_log("Toplu sipariş durumu güncelleme hatası: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Veritabanı hatası'
    ]);
} 