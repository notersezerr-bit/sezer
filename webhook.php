<?php
require_once 'includes/header.php';

// Gelen webhook verilerini al
$rawData = file_get_contents("php://input");
$notificationData = json_decode($rawData, true);

// Log dosyasına gelen bildirimi kaydet
error_log("iyzico Webhook Bildirimi: " . $rawData);

try {
    // iyzico kütüphanesini yükle
    require_once('vendor/iyzico/iyzipay-php/IyzipayBootstrap.php');
    IyzipayBootstrap::init();

    $options = new \Iyzipay\Options();
    $options->setApiKey($ayarlar['iyzico_api_key']);
    $options->setSecretKey($ayarlar['iyzico_secret_key']);
    $options->setBaseUrl($ayarlar['iyzico_test_modu'] ? 'https://sandbox-api.iyzipay.com' : 'https://api.iyzipay.com');

    // Webhook imzasını doğrula
    $iyzicoSignature = $_SERVER['HTTP_X_IYZICO_SIGNATURE'] ?? '';
    $expectedSignature = base64_encode(hash_hmac('sha256', $rawData, $ayarlar['iyzico_secret_key'], true));

    if ($iyzicoSignature !== $expectedSignature) {
        error_log("iyzico webhook imza doğrulama hatası");
        http_response_code(400);
        die('Invalid signature');
    }

    // Event tipine göre işlem yap
    if (isset($notificationData['event']) && isset($notificationData['paymentId'])) {
        $event = $notificationData['event'];
        $paymentId = $notificationData['paymentId'];

        // Ödeme detaylarını al
        $request = new \Iyzipay\Request\RetrievePaymentRequest();
        $request->setLocale(\Iyzipay\Model\Locale::TR);
        $request->setPaymentId($paymentId);
        $payment = \Iyzipay\Model\Payment::retrieve($request, $options);

        if ($payment->getStatus() == 'success') {
            $siparis_kodu = $payment->getBasketId();
            
            $db->beginTransaction();
            
            try {
                // Siparişin mevcut durumunu kontrol et
                $siparis_kontrol = $db->prepare("SELECT s.*, m.telefon, m.ad_soyad, m.email 
                    FROM siparisler s 
                    LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id 
                    WHERE s.siparis_kodu = ?");
                $siparis_kontrol->execute([$siparis_kodu]);
                $siparis = $siparis_kontrol->fetch(PDO::FETCH_ASSOC);

                if ($siparis) {
                    switch ($event) {
                        case 'payment.success':
                            if ($siparis['odeme_durumu'] == 'beklemede') {
                                // Siparişi güncelle
                                $siparis_guncelle = $db->prepare("UPDATE siparisler SET 
                                    odeme_durumu = 'onaylandı',
                                    siparis_durumu = 'hazirlaniyor',
                                    guncelleme_tarihi = NOW()
                                    WHERE siparis_kodu = ?");
                                $siparis_guncelle->execute([$siparis_kodu]);
                            }
                            break;

                        case 'payment.failed':
                            // Siparişi iptal et
                            $siparis_guncelle = $db->prepare("UPDATE siparisler SET 
                                odeme_durumu = 'iptal_edildi',
                                siparis_durumu = 'iptal_edildi',
                                guncelleme_tarihi = NOW()
                                WHERE siparis_kodu = ?");
                            $siparis_guncelle->execute([$siparis_kodu]);
                            break;

                        case 'payment.refunded':
                            // İade durumunu güncelle
                            $siparis_guncelle = $db->prepare("UPDATE siparisler SET 
                                odeme_durumu = 'iptal_edildi',
                                siparis_durumu = 'iptal_edildi',
                                guncelleme_tarihi = NOW()
                                WHERE siparis_kodu = ?");
                            $siparis_guncelle->execute([$siparis_kodu]);
                            break;
                    }

                    // Log kaydı
                    $log_ekle = $db->prepare("INSERT INTO odeme_log (
                        siparis_kodu, islem_tipi, tutar, islem_sonucu, detay, ip_adresi, islem_tarihi
                    ) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                    $log_ekle->execute([
                        $siparis_kodu,
                        'iyzico_webhook',
                        $payment->getPrice(),
                        $event,
                        $rawData,
                        $_SERVER['REMOTE_ADDR']
                    ]);
                }

                $db->commit();
                http_response_code(200);
                echo "OK";

            } catch (Exception $e) {
                $db->rollBack();
                error_log("iyzico webhook işlem hatası: " . $e->getMessage());
                http_response_code(500);
                echo "ERROR";
            }
        }
    }

} catch (Exception $e) {
    error_log("iyzico webhook genel hata: " . $e->getMessage());
    http_response_code(500);
    echo "ERROR";
} 