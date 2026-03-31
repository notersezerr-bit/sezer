<?php
session_start();
require_once '../admin/includes/db.php';

if (!isset($_SESSION['kurye_id'])) {
    echo json_encode(['success' => false, 'message' => 'Oturum sonlandı!']);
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['siparis_id'])) {
    try {
        $db->beginTransaction();

        $siparis_id = (int)$_POST['siparis_id'];
        $kurye_id = $_SESSION['kurye_id'];

        // Önce siparişin durumunu ve varlığını kontrol et
        $siparis_kontrol = $db->prepare("SELECT s.*, 
            m.email, m.telefon, m.ad_soyad,
            mg.email as misafir_email, mg.telefon as misafir_telefon, mg.ad_soyad as misafir_ad_soyad,
            s.siparis_kodu,
            s.siparis_durumu
            FROM siparisler s 
            LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id
            LEFT JOIN misafir_musteriler mg ON s.misafir_id = mg.misafir_id
            WHERE s.siparis_id = ?");
        $siparis_kontrol->execute([$siparis_id]);
        $siparis = $siparis_kontrol->fetch(PDO::FETCH_ASSOC);

        if (!$siparis) {
            throw new Exception('Sipariş bulunamadı!');
        }

        if ($siparis['siparis_durumu'] == 'teslim_edildi' || $siparis['siparis_durumu'] == 'iptal_edildi') {
            throw new Exception('Bu sipariş teslim alınamaz! Durum: ' . $siparis['siparis_durumu']);
        }

        // Kurye-sipariş ilişkisini kontrol et
        $kurye_kontrol = $db->prepare("SELECT id FROM kurye_siparisler WHERE kurye_id = ? AND siparis_id = ?");
        $kurye_kontrol->execute([$kurye_id, $siparis_id]);
        
        if ($kurye_kontrol->rowCount() > 0) {
            throw new Exception('Bu sipariş zaten size atanmış!');
        }

        // Siparişin durumunu güncelle
        $stmt = $db->prepare("UPDATE siparisler SET siparis_durumu = 'yolda' WHERE siparis_id = ?");
        $stmt->execute([$siparis_id]);

        // Kurye-sipariş ilişkisini kaydet
        $stmt = $db->prepare("INSERT INTO kurye_siparisler (kurye_id, siparis_id, atama_tarihi) VALUES (?, ?, NOW())");
        $stmt->execute([$kurye_id, $siparis_id]);

        // Mail gönderimi için gerekli bilgileri hazırla
        require_once '../includes/class.mail.php';
        $mail = new Mail($db);

        // SMS gönderimi için gerekli bilgileri hazırla
        require_once '../includes/class.sms.php';
        $sms = new SMS($db);

        // Mail ve SMS için değişkenleri doğrudan sipariş sorgusundan al
        $musteri_email = $siparis['email'] ?? $siparis['misafir_email'];
        $musteri_telefon = $siparis['telefon'] ?? $siparis['misafir_telefon'];
        $musteri_adi = $siparis['ad_soyad'] ?? $siparis['misafir_ad_soyad'];
        $yeni_durum = 'yolda';

        if($musteri_email) {
            // Mail gönderimi
            $mailData = [
                'musteri_adi' => $musteri_adi,
                'siparis_no' => $siparis['siparis_kodu'],
                'yeni_durum' => getDurumText($yeni_durum),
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
                'yeni_durum' => getDurumText($yeni_durum),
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
        echo json_encode(['success' => true, 'message' => 'Sipariş başarıyla teslim alındı.']);
    } catch (Exception $e) {
        $db->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Geçersiz istek!']);
} 