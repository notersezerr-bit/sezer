<?php
session_start();
require_once '../admin/includes/db.php';

if (!isset($_SESSION['kurye_id'])) {
    echo json_encode(['success' => false, 'message' => 'Oturum sonlandı!']);
    exit;
}

if (isset($_GET['siparis_kodu'])) {
    try {
        $siparis_kodu = trim($_GET['siparis_kodu']);
        
        // Hata ayıklama için log tutalım
        error_log("Gelen QR Kod: " . $siparis_kodu);
        
        // Önce siparişin var olup olmadığını kontrol edelim
        $stmt = $db->prepare("SELECT s.*, 
            COALESCE(ks.kurye_id, 0) as atanmis_kurye_id 
            FROM siparisler s 
            LEFT JOIN kurye_siparisler ks ON s.siparis_id = ks.siparis_id 
            WHERE s.siparis_kodu = ?");
        $stmt->execute([$siparis_kodu]);
        $siparis = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($siparis) {
            // Sipariş bulundu, durumunu kontrol edelim
            if ($siparis['atanmis_kurye_id'] > 0) {
                echo json_encode(['success' => false, 'message' => 'Bu sipariş zaten başka bir kuryeye atanmış!']);
            } elseif ($siparis['siparis_durum'] == 'teslim_edildi') {
                echo json_encode(['success' => false, 'message' => 'Bu sipariş şu anda teslim alınamaz! Durum: ' . $siparis['durum']]);
            } else {
                // Tüm kontroller başarılı, siparişi döndür
                echo json_encode([
                    'success' => true, 
                    'siparis' => [
                        'siparis_id' => $siparis['siparis_id'],
                        'musteri_ad' => $siparis['alici_ad_soyad'],
                        'teslimat_adresi' => $siparis['teslimat_adresi'],
                        'teslimat_telefon' => $siparis['teslimat_telefon'],
                        'toplam_tutar' => number_format($siparis['toplam_tutar'], 2, ',', '.'),
                        'durum' => $siparis['durum']
                    ]
                ]);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Sipariş bulunamadı!']);
        }
    } catch (PDOException $e) {
        error_log("Sipariş Sorgulama Hatası: " . $e->getMessage());
        echo json_encode([
            'success' => false, 
            'message' => 'Veritabanı hatası: ' . $e->getMessage()
        ]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Sipariş kodu gönderilmedi!']);
}