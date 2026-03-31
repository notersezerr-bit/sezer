<?php
session_start();
require_once '../admin/includes/db.php';

if (!isset($_SESSION['kurye_id'])) {
    echo json_encode(['success' => false, 'message' => 'Oturum bulunamadı!']);
    exit;
}

$stmt = $db->query("SELECT * FROM ayarlar WHERE id = 1");
$ayarlar = $stmt->fetch(PDO::FETCH_ASSOC);

// Durum metni dönüştürme fonksiyonu
function getDurumText($durum) {
    $durumlar = [
        'beklemede' => 'Beklemede',
        'hazirlaniyor' => 'Hazırlanıyor',
        'yolda' => 'Yolda',
        'teslim_edildi' => 'Teslim Edildi',
        'iptal_edildi' => 'İptal Edildi'
    ];
    return $durumlar[$durum] ?? 'Bilinmiyor';
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $siparis_id = isset($_POST['siparis_id']) ? (int)$_POST['siparis_id'] : 0;
        $durum = isset($_POST['durum']) ? $_POST['durum'] : '';
        $teslim_alan = isset($_POST['teslim_alan']) ? htmlspecialchars(trim($_POST['teslim_alan'])) : '';

        if ($siparis_id <= 0 || empty($durum)) {
            throw new Exception('Geçersiz parametreler!');
        }

        // Kurye yetkisi ve sipariş bilgilerini kontrol et
        $kontrol = $db->prepare("
            SELECT s.*, 
                   m.email, m.telefon, m.ad_soyad,
                   mg.email as misafir_email, mg.telefon as misafir_telefon, mg.ad_soyad as misafir_ad_soyad,
                   s.siparis_kodu
            FROM siparisler s 
            LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id
            LEFT JOIN misafir_musteriler mg ON s.misafir_id = mg.misafir_id
            INNER JOIN kurye_siparisler ks ON s.siparis_id = ks.siparis_id 
            WHERE s.siparis_id = ? AND ks.kurye_id = ?
        ");
        $kontrol->execute([$siparis_id, $_SESSION['kurye_id']]);
        $siparis = $kontrol->fetch(PDO::FETCH_ASSOC);
        
        if (!$siparis) {
            throw new Exception('Bu sipariş için yetkiniz bulunmuyor!');
        }

        $db->beginTransaction();

        // Siparişi güncelle
        $guncelle_stmt = $db->prepare("
            UPDATE siparisler 
            SET 
                siparis_durumu = ?,
                teslim_alan = ?,
                teslim_tarihi = NOW(),
                guncelleme_tarihi = NOW()
            WHERE siparis_id = ?
        ");
        $guncelle_stmt->execute([$durum, $teslim_alan, $siparis_id]);

        // Mail ve SMS bildirimleri
        require_once '../includes/class.mail.php';
        require_once '../includes/class.sms.php';
        
        $mail = new Mail($db);
        $sms = new SMS($db);

        // Müşteri bilgilerini belirle
        $musteri_email = $siparis['email'] ?? $siparis['misafir_email'];
        $musteri_telefon = $siparis['telefon'] ?? $siparis['misafir_telefon'];
        $musteri_adi = $siparis['ad_soyad'] ?? $siparis['misafir_ad_soyad'];

        if($musteri_email) {
            // Mail gönderimi
            $mailData = [
                'musteri_adi' => $musteri_adi,
                'siparis_no' => $siparis['siparis_kodu'],
                'yeni_durum' => getDurumText($durum),
                'guncelleme_tarihi' => date('d.m.Y H:i'),
                'siparis_takip_link' => $domain . '/siparis-takibi',
                'logo' => $domain . '/uploads/' . $ayarlar['firma_logo']
            ];

            try {
                $mail->send($musteri_email, 'siparis_guncelleme', $mailData);
            } catch (Exception $e) {
                error_log("Mail gönderimi hatası: " . $e->getMessage());
                // Mail hatası durumunda işlemi durdurmuyoruz
            }
        }

        if($musteri_telefon) {
            // SMS gönderimi
            $smsData = [
                'musteri_adi' => $musteri_adi,
                'siparis_no' => $siparis['siparis_kodu'],
                'yeni_durum' => getDurumText($durum),
                'siparis_takip_link' => $domain . '/siparis-takibi'
            ];

            try {
                $sms->send($musteri_telefon, 'siparis_guncelleme', $smsData);
            } catch (Exception $e) {
                error_log("SMS gönderimi hatası: " . $e->getMessage());
                // SMS hatası durumunda işlemi durdurmuyoruz
            }
        }

        $db->commit();
        
        echo json_encode(['success' => true, 'message' => 'Sipariş durumu güncellendi.']);
    } else {
        throw new Exception('Geçersiz istek metodu!');
    }
} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?> 