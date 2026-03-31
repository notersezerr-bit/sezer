<?php
session_start();
require_once 'includes/db.php';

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

// Oturum kontrolü
if (!isset($_SESSION['admin_id'])) {
    header("Location: giris.php");
    exit;
}

// Oturum süresini kontrol et
$max_idle_time = 30 * 60; // 30 dakika
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $max_idle_time)) {
    session_unset();
    session_destroy();
    header("Location: giris.php?timeout=1");
    exit;
}
$_SESSION['last_activity'] = time();

// CSRF token kontrolü
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || 
        $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        header("Location: index.php?hata=csrf");
        exit;
    }
}

// AJAX İsteklerini Kontrol Et
if(isset($_GET['action']) || isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    $action = isset($_POST['action']) ? $_POST['action'] : $_GET['action'];
    
    switch($action) {
        case 'getSiparisDetay':
            if(!isset($_GET['siparis_kodu'])) {
                echo json_encode(['success' => false, 'message' => 'Sipariş kodu gerekli']);
                exit;
            }
            
            try {
                $stmt = $db->prepare("
                    SELECT 
                        s.*,
                        COALESCE(m.ad_soyad, mm.ad_soyad) as musteri_adi,
                        COALESCE(m.telefon, mm.telefon) as musteri_telefon,
                        COALESCE(m.email, mm.email) as musteri_email,
                        ob.gonderen_adsoyad as havale_gonderen,
                        ob.tutar as havale_tutar,
                        ob.banka as havale_banka,
                        ob.islem_tarihi as havale_tarih,
                        ob.musteri_notu as havale_not,
                        ob.durum as havale_durum
                    FROM siparisler s
                    LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id
                    LEFT JOIN misafir_musteriler mm ON s.misafir_id = mm.misafir_id
                    LEFT JOIN odeme_bildirimleri ob ON s.siparis_id = ob.siparis_id
                    WHERE s.siparis_kodu = ?
                    ORDER BY ob.bildirim_tarihi DESC
                    LIMIT 1
                ");
                $stmt->execute([$_GET['siparis_kodu']]);
                $siparis = $stmt->fetch(PDO::FETCH_ASSOC);

                if($siparis) {
                    // Sipariş ürünlerini çek
                    $stmt = $db->prepare("
                        SELECT 
                            sd.*,
                            u.urun_adi,
                            u.urun_kodu,
                            u.resim_url,
                            i.adi as teslimat_il,
                            ilc.adi as teslimat_ilce,
                            mh.adi as teslimat_semt_adi,
                            g.fiyat as teslimat_ucreti
                        FROM siparis_detaylari sd
                        JOIN urunler u ON sd.urun_id = u.urun_id
                        LEFT JOIN gonderim g ON sd.teslimat_semt = g.id
                        LEFT JOIN iller i ON g.il_id = i.id
                        LEFT JOIN ilceler ilc ON g.ilce_id = ilc.id
                        LEFT JOIN mahalleler mh ON g.mahalle_id = mh.id
                        WHERE sd.siparis_id = ?
                    ");
                    $stmt->execute([$siparis['siparis_id']]);
                    $urunler = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    // Özel alanları çek
                    $stmt = $db->prepare("SELECT soa.* FROM siparis_ozel_alanlar soa 
                        INNER JOIN siparis_detaylari sd ON soa.siparis_detay_id = sd.detay_id 
                        WHERE sd.siparis_id = ?");
                    $stmt->execute([$siparis['siparis_id']]);
                    $ozel_alanlar = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    echo json_encode([
                        'success' => true,
                        'siparis' => $siparis,
                        'urunler' => $urunler,
                        'ozel_alanlar' => $ozel_alanlar
                    ]);
                } else {
                    echo json_encode([
                        'success' => false,
                        'message' => 'Sipariş bulunamadı'
                    ]);
                }
            } catch(PDOException $e) {
                error_log("Sipariş detay hatası: " . $e->getMessage());
                echo json_encode([
                    'success' => false,
                    'message' => 'Veritabanı hatası'
                ]);
            }
            exit;
            break;
            
        case 'updateSiparisDurumu':
            if(!isset($_POST['siparis_kodu']) || !isset($_POST['yeni_durum'])) {
                echo json_encode(['success' => false, 'message' => 'Eksik parametreler']);
                exit;
            }
            
            $izinli_durumlar = ['beklemede', 'hazirlaniyor', 'yolda', 'teslim_edildi', 'iptal_edildi'];
            if(!in_array($_POST['yeni_durum'], $izinli_durumlar)) {
                echo json_encode(['success' => false, 'message' => 'Geçersiz durum']);
                exit;
            }
            
            try {
                $db->beginTransaction();

                // Sipariş bilgilerini al
                $siparis_sorgu = $db->prepare("SELECT s.*, m.ad_soyad, m.email, m.telefon, mm.ad_soyad as misafir_ad_soyad, mm.email as misafir_email, mm.telefon as misafir_telefon 
                    FROM siparisler s 
                    LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id 
                    LEFT JOIN misafir_musteriler mm ON s.misafir_id = mm.misafir_id 
                    WHERE s.siparis_kodu = ?");
                $siparis_sorgu->execute([$_POST['siparis_kodu']]);
                $siparis = $siparis_sorgu->fetch(PDO::FETCH_ASSOC);

                if(!$siparis) {
                    throw new Exception("Sipariş bulunamadı");
                }

                // Siparişi güncelle
                $update_sql = "UPDATE siparisler SET 
                    siparis_durumu = ?,
                    guncelleme_tarihi = NOW()";
                
                $params = [$_POST['yeni_durum']];
                
                // Eğer durum teslim edildi ise ve teslim alan belirtilmişse
                if($_POST['yeni_durum'] === 'teslim_edildi' && isset($_POST['teslim_alan'])) {
                    $update_sql .= ", teslim_alan = ?";
                    $params[] = htmlspecialchars(trim($_POST['teslim_alan']));
                }
                
                $update_sql .= " WHERE siparis_kodu = ?";
                $params[] = $_POST['siparis_kodu'];
                
                $siparis_guncelle = $db->prepare($update_sql);
                $siparis_guncelle->execute($params);

                // Ödeme durumunu güncelle
                if(in_array($_POST['yeni_durum'], ['hazirlaniyor', 'yolda', 'teslim_edildi'])) {
                    $stmt = $db->prepare("UPDATE siparisler SET odeme_durumu = 'onaylandı' WHERE siparis_kodu = ? AND odeme_durumu = 'beklemede'");
                    $stmt->execute([$_POST['siparis_kodu']]);
                } elseif($_POST['yeni_durum'] === 'beklemede') {
                    $stmt = $db->prepare("UPDATE siparisler SET odeme_durumu = 'beklemede' WHERE siparis_kodu = ?");
                    $stmt->execute([$_POST['siparis_kodu']]);
                } elseif($_POST['yeni_durum'] === 'iptal_edildi') {
                    $stmt = $db->prepare("UPDATE siparisler SET odeme_durumu = 'iptal_edildi' WHERE siparis_kodu = ?");
                    $stmt->execute([$_POST['siparis_kodu']]);
                }

                // Bildirim gönderme işlemi
                if(isset($_POST['bildirim_gonder']) && $_POST['bildirim_gonder'] == 'true') {
                    // Mail gönderimi için gerekli bilgileri hazırla
                    require_once '../includes/class.mail.php';
                    $mail = new Mail($db);

                    // SMS gönderimi için gerekli bilgileri hazırla
                    require_once '../includes/class.sms.php';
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
                            'yeni_durum' => getDurumText($_POST['yeni_durum']),
                            'guncelleme_tarihi' => date('d.m.Y H:i'),
                            'siparis_takip_link' => $domain . '/siparis-takibi',
                            'logo' => $domain . '/uploads/' . $ayarlar['firma_logo']
                        ];

                        $mail->send($musteri_email, 'siparis_guncelleme', $mailData);
                    }

                    if($musteri_telefon) {
                        // SMS gönderimi
                        $smsData = [
                            'musteri_adi' => $musteri_adi,
                            'siparis_no' => $siparis['siparis_kodu'],
                            'yeni_durum' => getDurumText($_POST['yeni_durum']),
                            'siparis_takip_link' => $domain . '/siparis-takibi'
                        ];

                        $sms->send($musteri_telefon, 'siparis_guncelleme', $smsData);
                    }
                }

                $db->commit();
                
                echo json_encode([
                    'success' => true,
                    'message' => 'Sipariş durumu güncellendi'
                ]);
            } catch(Exception $e) {
                $db->rollBack();
                error_log("Sipariş durumu güncelleme hatası: " . $e->getMessage());
                echo json_encode([
                    'success' => false,
                    'message' => 'Veritabanı hatası'
                ]);
            }
            exit;
            break;
        case 'paytrSorgula':
            if(!isset($_POST['siparis_kodu'])) {
                echo json_encode(['success' => false, 'message' => 'Sipariş kodu gerekli']);
                exit;
            }

            try {
                // Sipariş bilgilerini çek
                $stmt = $db->prepare("SELECT s.*, a.paytr_merchant_id, a.paytr_merchant_key, a.paytr_merchant_salt 
                    FROM siparisler s 
                    CROSS JOIN ayarlar a 
                    WHERE s.siparis_kodu = ?");
                $stmt->execute([$_POST['siparis_kodu']]);
                $siparis = $stmt->fetch(PDO::FETCH_ASSOC);

                if(!$siparis) {
                    echo json_encode(['success' => false, 'message' => 'Sipariş bulunamadı']);
                    exit;
                }

                if(!$siparis['paytr_merchant_id'] || !$siparis['paytr_merchant_key'] || !$siparis['paytr_merchant_salt']) {
                    echo json_encode(['success' => false, 'message' => 'PayTR API bilgileri eksik']);
                    exit;
                }

                // Hash oluştur
                $hash_str = $siparis['paytr_merchant_id'] . $siparis['siparis_kodu'] . $siparis['paytr_merchant_salt'];
                $paytr_token = base64_encode(hash_hmac('sha256', $hash_str, $siparis['paytr_merchant_key'], true));

                // API isteği için veri
                $post_vals = [
                    'merchant_id' => $siparis['paytr_merchant_id'],
                    'merchant_oid' => $siparis['siparis_kodu'],
                    'paytr_token' => $paytr_token
                ];

                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, "https://www.paytr.com/odeme/durum-sorgu");
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt($ch, CURLOPT_POST, 1);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $post_vals);
                curl_setopt($ch, CURLOPT_FRESH_CONNECT, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 90);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 90);

                $result = curl_exec($ch);

                if(curl_errno($ch)) {
                    echo json_encode(['success' => false, 'message' => 'PayTR API hatası: ' . curl_error($ch)]);
                    exit;
                }

                curl_close($ch);

                $result = json_decode($result, true);

                if($result['status'] === 'success') {
                    // Eğer ödeme durumu beklemede ise güncelle
                    if($siparis['odeme_durumu'] === 'beklemede') {
                        $stmt = $db->prepare("UPDATE siparisler SET odeme_durumu = 'onaylandı' WHERE siparis_kodu = ?");
                        $stmt->execute([$siparis['siparis_kodu']]);
                    }

                    echo json_encode([
                        'success' => true,
                        'status' => 'Başarılı',
                        'total_amount' => number_format($result['total_amount'] / 100, 2, ',', '.'),
                        'message' => 'Ödeme başarılı, sipariş durumu güncellendi.'
                    ]);
                } else {
                    echo json_encode([
                        'success' => true,
                        'status' => 'Başarısız',
                        'error' => $result['failed_reason_msg'] ?? 'Bilinmeyen hata'
                    ]);
                }
            } catch(PDOException $e) {
                error_log("PayTR sorgulama hatası: " . $e->getMessage());
                echo json_encode([
                    'success' => false,
                    'message' => 'Veritabanı hatası'
                ]);
            }
            exit;
            break;
        case 'updateSiparisDetay':
            try {
                $db->beginTransaction();
                
                // Sipariş bilgilerini güncelle
                $stmt = $db->prepare("UPDATE siparisler SET 
                    alici_ad_soyad = ?,
                    teslimat_telefon = ?,
                    teslimat_adresi = ?,
                    teslimat_notu = ?
                    WHERE siparis_kodu = ?");
                $stmt->execute([
                    htmlspecialchars($_POST['alici_adsoyad']),
                    htmlspecialchars($_POST['alici_telefon']),
                    htmlspecialchars($_POST['teslimat_adresi']),
                    htmlspecialchars($_POST['teslimat_notu']),
                    $_POST['siparis_id']
                ]);
                
                // Önce siparişin hangi müşteri tipine ait olduğunu kontrol et
                $stmt = $db->prepare("SELECT musteri_id, misafir_id FROM siparisler WHERE siparis_kodu = ?");
                $stmt->execute([$_POST['siparis_id']]);
                $musteri_bilgi = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($musteri_bilgi['musteri_id']) {
                    // Kayıtlı müşteri ise musteriler tablosunu güncelle
                    $stmt = $db->prepare("UPDATE musteriler SET 
                        ad_soyad = ?,
                        telefon = ?,
                        email = ?
                        WHERE musteri_id = ?");
                    $stmt->execute([
                        htmlspecialchars($_POST['gonderici_adsoyad']),
                        htmlspecialchars($_POST['gonderici_telefon']),
                        htmlspecialchars($_POST['gonderici_email']),
                        $musteri_bilgi['musteri_id']
                    ]);
                } elseif ($musteri_bilgi['misafir_id']) {
                    // Misafir müşteri ise misafir_musteriler tablosunu güncelle
                    $stmt = $db->prepare("UPDATE misafir_musteriler SET 
                        ad_soyad = ?,
                        telefon = ?,
                        email = ?
                        WHERE misafir_id = ?");
                    $stmt->execute([
                        htmlspecialchars($_POST['gonderici_adsoyad']),
                        htmlspecialchars($_POST['gonderici_telefon']),
                        htmlspecialchars($_POST['gonderici_email']),
                        $musteri_bilgi['misafir_id']
                    ]);
                }
                
                // Teslimat detaylarını güncelle
                $stmt = $db->prepare("UPDATE siparis_detaylari SET 
                    teslimat_tarih = ?,
                    teslimat_saat = ?
                    WHERE siparis_id = (SELECT siparis_id FROM siparisler WHERE siparis_kodu = ?)");
                $stmt->execute([
                    $_POST['teslimat_tarih'],
                    htmlspecialchars(trim($_POST['teslimat_saat'])),
                    $_POST['siparis_id']
                ]);
                
                $db->commit();
                
                echo json_encode(['success' => true]);
            } catch(PDOException $e) {
                $db->rollBack();
                error_log("Sipariş güncelleme hatası: " . $e->getMessage());
                echo json_encode([
                    'success' => false,
                    'message' => 'Veritabanı hatası: ' . $e->getMessage()
                ]);
            }
            exit;
            break;
    }
    exit;
}

// İstatistikleri çek
try {
    // Toplam satış tutarı
    $stmt = $db->query("SELECT COALESCE(SUM(toplam_tutar), 0) as toplam_satis FROM siparisler WHERE siparis_durumu = 'teslim_edildi'");
    $toplam_satis = $stmt->fetch(PDO::FETCH_ASSOC)['toplam_satis'];

    // Aktif siparişler
    $stmt = $db->query("SELECT 
        COUNT(*) as aktif_siparis,
        SUM(CASE WHEN siparis_durumu = 'beklemede' THEN 1 ELSE 0 END) as bekleyen_siparis
        FROM siparisler 
        WHERE siparis_durumu IN ('beklemede', 'hazirlaniyor', 'yolda')");
    $siparis_bilgi = $stmt->fetch(PDO::FETCH_ASSOC);

    // Toplam ürün ve stok durumu
    $stmt = $db->query("SELECT 
        COUNT(*) as toplam_urun,
        SUM(CASE WHEN stok_miktari < 10 THEN 1 ELSE 0 END) as stok_az
        FROM urunler 
        WHERE durum = 1");
    $urun_bilgi = $stmt->fetch(PDO::FETCH_ASSOC);

    // Toplam müşteri ve son 30 gündeki artış
    $stmt = $db->query("SELECT 
        COUNT(*) as toplam_musteri,
        COUNT(CASE WHEN kayit_tarihi >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as yeni_musteri
        FROM musteriler 
        WHERE durum = 'Aktif'");
    $musteri_bilgi = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Son siparişleri çek
    $stmt = $db->query("SELECT 
        s.siparis_kodu,
        s.siparis_tarihi,
        s.toplam_tutar,
        s.siparis_durumu,
        s.odeme_durumu,
        COALESCE(m.ad_soyad, mm.ad_soyad) as musteri_adi,
        GROUP_CONCAT(u.urun_adi SEPARATOR ', ') as urunler,
        MIN(sd.teslimat_tarih) as teslimat_tarih,
        MIN(sd.teslimat_saat) as teslimat_saat
        FROM siparisler s
        LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id
        LEFT JOIN misafir_musteriler mm ON s.misafir_id = mm.misafir_id
        LEFT JOIN siparis_detaylari sd ON s.siparis_id = sd.siparis_id
        LEFT JOIN urunler u ON sd.urun_id = u.urun_id
        WHERE s.siparis_durumu != 'teslim_edildi' 
        AND s.siparis_durumu != 'iptal_edildi'
        AND DATE(sd.teslimat_tarih) = CURDATE()
        GROUP BY s.siparis_id
        ORDER BY sd.teslimat_saat ASC");
    $bugunki_teslimatlar = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Gelecek teslimatlar
    $stmt = $db->query("SELECT 
        s.siparis_kodu,
        s.siparis_tarihi,
        s.toplam_tutar,
        s.siparis_durumu,
        s.odeme_durumu,
        COALESCE(m.ad_soyad, mm.ad_soyad) as musteri_adi,
        GROUP_CONCAT(u.urun_adi SEPARATOR ', ') as urunler,
        MIN(sd.teslimat_tarih) as teslimat_tarih,
        MIN(sd.teslimat_saat) as teslimat_saat
        FROM siparisler s
        LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id
        LEFT JOIN misafir_musteriler mm ON s.misafir_id = mm.misafir_id
        LEFT JOIN siparis_detaylari sd ON s.siparis_id = sd.siparis_id
        LEFT JOIN urunler u ON sd.urun_id = u.urun_id
        WHERE s.siparis_durumu != 'teslim_edildi' 
        AND s.siparis_durumu != 'iptal_edildi'
        AND DATE(sd.teslimat_tarih) > CURDATE()
        GROUP BY s.siparis_id
        ORDER BY sd.teslimat_tarih ASC, sd.teslimat_saat ASC");
    $gelecek_teslimatlar = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Geçmiş bekleyen siparişler
    $stmt = $db->query("SELECT 
        s.siparis_kodu,
        s.siparis_tarihi,
        s.toplam_tutar,
        s.siparis_durumu,
        s.odeme_durumu,
        COALESCE(m.ad_soyad, mm.ad_soyad) as musteri_adi,
        MIN(sd.teslimat_tarih) as teslimat_tarih,
        MIN(sd.teslimat_saat) as teslimat_saat
        FROM siparisler s
        LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id
        LEFT JOIN misafir_musteriler mm ON s.misafir_id = mm.misafir_id
        LEFT JOIN siparis_detaylari sd ON s.siparis_id = sd.siparis_id
        WHERE s.siparis_durumu != 'teslim_edildi' 
        AND s.siparis_durumu != 'iptal_edildi'
        AND DATE(sd.teslimat_tarih) < CURDATE()
        GROUP BY s.siparis_id
        ORDER BY sd.teslimat_tarih DESC, sd.teslimat_saat DESC");
    $gecmis_teslimatlar = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Son 30 günlük müşteri artış yüzdesi
    $musteri_artis = ($musteri_bilgi['toplam_musteri'] > 0) 
        ? round(($musteri_bilgi['yeni_musteri'] / $musteri_bilgi['toplam_musteri']) * 100)
        : 0;

} catch(PDOException $e) {
    // Hata durumunda varsayılan değerler
    error_log("Veritabanı hatası: " . $e->getMessage());
    $toplam_satis = 0;
    $siparis_bilgi = ['aktif_siparis' => 0, 'bekleyen_siparis' => 0];
    $urun_bilgi = ['toplam_urun' => 0, 'stok_az' => 0];
    $musteri_bilgi = ['toplam_musteri' => 0];
    $musteri_artis = 0;
    $bugunki_teslimatlar = [];
    $gelecek_teslimatlar = [];
    $gecmis_teslimatlar = [];
}

?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        .urun-resim {
            cursor: pointer;
            transition: transform 0.3s ease;
        }
        .buyuk-resim {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 9999;
            max-width: 90%;
            max-height: 90vh;
            width: auto;
            height: auto;
            border: 5px solid #fff;
            border-radius: 10px;
            box-shadow: 0 0 20px rgba(0,0,0,0.3);
            object-fit: contain;
        }
        .resim-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.7);
            z-index: 9998;
            display: none;
        }
        .teslimat-notu { 
            margin-top: 10px; 
            font-style: italic;
            padding: 5px;
            background: #f8f9fa;
            border-radius: 3px;
            font-size: 11px;
        }
        .teslimat-bilgi {
            margin-top: 5px;
            font-size: 11px;
            color: #333;
        }
        .siparis-no { 
            margin-top: 10px; 
            font-size: 10px; 
            color: #666; 
        }
        .urun-resim-container {
            width: 150px;
            margin-right: 15px;
        }
        .urun-resim-container img {
            max-width: 150px;
            max-height: 150px;
            width: auto;
            height: auto;
            object-fit: contain;
            border-radius: 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        .ozel-alan-satir img {
            max-width: 150px;
            max-height: 150px;
            width: auto;
            height: auto;
            object-fit: contain;
            display: block;
            margin: 5px 0;
            border-radius: 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        #yazdirQR {
            text-align: center;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px dashed #ddd;
        }
        #yazdirQR img {
            width: 100px;
            height: 100px;
            margin: 0 auto;
        }
        #yazdirQR div {
            font-size: 10px;
            color: #666;
            margin-top: 5px;
        }
        @media print {
            body {
                padding: 10px;
                margin: 0;
            }
            .bilgi-blogu {
                page-break-inside: avoid;
            }
            .urun-bilgi {
                page-break-inside: avoid;
            }
            .ozel-alan-satir {
                page-break-inside: avoid;
            }
            .col-9 {
                width: 75%;
                float: left;
            }
            .col-3 {
                width: 25%;
                float: right;
            }
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <!-- Overlay -->
        <div class="overlay"></div>
        
        <!-- Sidebar -->
            <?php include 'includes/sidebar.php'; ?>

        <!-- Main Content -->
        <div class="main">
            <!-- Top Bar -->
            <?php include 'includes/topbar.php'; ?>

            <!-- Content Area -->
            <div class="content">
                <div class="dashboard-cards">
                    <div class="card">
                        <div class="card-body">
                            <div class="card-icon bg-light-purple">
                                <i class="bi bi-shop text-purple"></i>
                            </div>
                            <div class="card-info">
                                <h6>Toplam Satış</h6>
                                <h3>₺<?php echo number_format($toplam_satis, 2, ',', '.'); ?></h3>
                                <p class="text-success"><i class="bi bi-arrow-up"></i> Son 30 gün</p>
                            </div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            <div class="card-icon bg-light-blue">
                                <i class="bi bi-box-seam text-blue"></i>
                            </div>
                            <div class="card-info">
                                <h6>Aktif Siparişler</h6>
                                <h3><?php echo $siparis_bilgi['aktif_siparis']; ?></h3>
                                <p class="text-primary"><?php echo $siparis_bilgi['bekleyen_siparis']; ?> beklemede</p>
                            </div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            <div class="card-icon bg-light-green">
                                <i class="bi bi-flower1 text-green"></i>
                            </div>
                            <div class="card-info">
                                <h6>Toplam Ürün</h6>
                                <h3><?php echo $urun_bilgi['toplam_urun']; ?></h3>
                                <p class="text-info"><?php echo $urun_bilgi['stok_az']; ?> stok az</p>
                            </div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            <div class="card-icon bg-light-orange">
                                <i class="bi bi-people text-orange"></i>
                            </div>
                            <div class="card-info">
                                <h6>Müşteriler</h6>
                                <h3><?php echo $musteri_bilgi['toplam_musteri']; ?></h3>
                                <p class="text-success"><i class="bi bi-arrow-up"></i> <?php echo $musteri_artis; ?>% artış</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Bugünkü Teslimatlar Tablosu -->
                <div class="card table-card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="bi bi-calendar-check text-primary"></i> 
                            Bugünkü Teslimatlar
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Sipariş No</th>
                                        <th>Tarih</th>
                                        <th>Müşteri</th>
                                        <th>Tutar</th>
                                        <th>Teslimat Saati</th>
                                        <th>Durum</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(empty($bugunki_teslimatlar)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center py-4">
                                            <i class="bi bi-emoji-smile" style="font-size: 2rem; color: #6c757d;"></i>
                                            <p class="mt-2 mb-0" style="color: #6c757d;">Bugün için bekleyen teslimat bulunmuyor.</p>
                                        </td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach($bugunki_teslimatlar as $siparis): 
                                        // Teslimat saati kontrolü
                                        $saat_class = '';
                                        $current_time = strtotime('now');
                                        $delivery_time = strtotime(date('Y-m-d ') . $siparis['teslimat_saat']);
                                        $time_diff = $delivery_time - $current_time;
                                        
                                        if($time_diff < 0) {
                                            $saat_class = 'text-danger fw-bold'; // Geçmiş saat
                                        } elseif($time_diff < 3600) { // 1 saatten az
                                            $saat_class = 'text-warning fw-bold';
                                        }
                                    ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($siparis['siparis_kodu']); ?></td>
                                        <td><?php echo date('d.m.Y H:i', strtotime($siparis['siparis_tarihi'])); ?></td>
                                        <td><?php echo htmlspecialchars($siparis['musteri_adi']); ?></td>
                                        <td>₺<?php echo number_format($siparis['toplam_tutar'], 2, ',', '.'); ?> 
                                            <?php if($siparis['odeme_durumu'] == 'onaylandı') { 
                                                echo '<i class="bi bi-check-circle text-success"></i>'; 
                                            } else { 
                                                echo '<i class="bi bi-x-circle text-danger"></i>'; 
                                            } ?>
                                        </td>
                                        <td class="<?php echo $saat_class; ?>">
                                            <?php echo $siparis['teslimat_saat']; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                $durum_renk = '';
                                                switch($siparis['siparis_durumu']) {
                                                    case 'teslim_edildi':
                                                        $durum_renk = 'success';
                                                        break;
                                                    case 'yolda':
                                                        $durum_renk = 'info';
                                                        break;
                                                    case 'hazirlaniyor':
                                                        $durum_renk = 'warning text-dark';
                                                        break;
                                                    default:
                                                        $durum_renk = 'secondary';
                                                }
                                                echo $durum_renk;
                                            ?>"><?php echo getDurumText($siparis['siparis_durumu']); ?></span>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-eye" data-bs-toggle="tooltip" title="Detayları Görüntüle">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <button class="btn btn-sm btn-payment" data-bs-toggle="tooltip" title="Ödeme Bilgilerini Görüntüle">
                                                <i class="bi bi-credit-card"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Gelecek Teslimatlar Tablosu -->
                <div class="card table-card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="bi bi-calendar-date text-success"></i> 
                            Gelecek Teslimatlar
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Sipariş No</th>
                                        <th>Tarih</th>
                                        <th>Müşteri</th>
                                        <th>Tutar</th>
                                        <th>Teslimat Tarihi</th>
                                        <th>Teslimat Saati</th>
                                        <th>Durum</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(empty($gelecek_teslimatlar)): ?>
                                    <tr>
                                        <td colspan="9" class="text-center py-4">
                                            <i class="bi bi-calendar-x" style="font-size: 2rem; color: #6c757d;"></i>
                                            <p class="mt-2 mb-0" style="color: #6c757d;">Gelecek teslimat bulunmuyor.</p>
                                        </td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach($gelecek_teslimatlar as $siparis): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($siparis['siparis_kodu']); ?></td>
                                        <td><?php echo date('d.m.Y H:i', strtotime($siparis['siparis_tarihi'])); ?></td>
                                        <td><?php echo htmlspecialchars($siparis['musteri_adi']); ?></td>
                                        <td>₺<?php echo number_format($siparis['toplam_tutar'], 2, ',', '.'); ?> 
                                            <?php if($siparis['odeme_durumu'] == 'onaylandı') { 
                                                echo '<i class="bi bi-check-circle text-success"></i>'; 
                                            } else { 
                                                echo '<i class="bi bi-x-circle text-danger"></i>'; 
                                            } ?>
                                        </td>
                                        <td><?php echo date('d.m.Y', strtotime($siparis['teslimat_tarih'])); ?></td>
                                        <td><?php echo $siparis['teslimat_saat']; ?></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                $durum_renk = '';
                                                switch($siparis['siparis_durumu']) {
                                                    case 'teslim_edildi':
                                                        $durum_renk = 'success';
                                                        break;
                                                    case 'yolda':
                                                        $durum_renk = 'info';
                                                        break;
                                                    case 'hazirlaniyor':
                                                        $durum_renk = 'warning text-dark';
                                                        break;
                                                    default:
                                                        $durum_renk = 'secondary';
                                                }
                                                echo $durum_renk;
                                            ?>"><?php echo getDurumText($siparis['siparis_durumu']); ?></span>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-eye" data-bs-toggle="tooltip" title="Detayları Görüntüle">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <button class="btn btn-sm btn-payment" data-bs-toggle="tooltip" title="Ödeme Bilgilerini Görüntüle">
                                                <i class="bi bi-credit-card"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Geçmiş Bekleyen Teslimatlar Tablosu -->
                <div class="card table-card mt-4">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="bi bi-exclamation-triangle text-danger"></i> 
                            Geçmiş Bekleyen Teslimatlar
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Sipariş No</th>
                                        <th>Tarih</th>
                                        <th>Müşteri</th>
                                        <th>Tutar</th>
                                        <th>Teslimat Tarihi</th>
                                        <th>Teslimat Saati</th>
                                        <th>Durum</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(empty($gecmis_teslimatlar)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center py-4">
                                            <i class="bi bi-check-circle" style="font-size: 2rem; color: #28a745;"></i>
                                            <p class="mt-2 mb-0" style="color: #28a745;">Geçmiş bekleyen teslimat bulunmuyor.</p>
                                        </td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach($gecmis_teslimatlar as $siparis): ?>
                                    <tr class="table-danger">
                                        <td><?php echo htmlspecialchars($siparis['siparis_kodu']); ?></td>
                                        <td><?php echo date('d.m.Y H:i', strtotime($siparis['siparis_tarihi'])); ?></td>
                                        <td><?php echo htmlspecialchars($siparis['musteri_adi']); ?></td>
                                        <td>₺<?php echo number_format($siparis['toplam_tutar'], 2, ',', '.'); ?> 
                                            <?php if($siparis['odeme_durumu'] == 'onaylandı') { 
                                                echo '<i class="bi bi-check-circle text-success"></i>'; 
                                            } else { 
                                                echo '<i class="bi bi-x-circle text-danger"></i>'; 
                                            } ?>
                                        </td>
                                        <td class="text-danger fw-bold"><?php echo date('d.m.Y', strtotime($siparis['teslimat_tarih'])); ?></td>
                                        <td class="text-danger fw-bold"><?php echo $siparis['teslimat_saat']; ?></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                $durum_renk = '';
                                                switch($siparis['siparis_durumu']) {
                                                    case 'teslim_edildi':
                                                        $durum_renk = 'success';
                                                        break;
                                                    case 'yolda':
                                                        $durum_renk = 'info';
                                                        break;
                                                    case 'hazirlaniyor':
                                                        $durum_renk = 'warning text-dark';
                                                        break;
                                                    default:
                                                        $durum_renk = 'secondary';
                                                }
                                                echo $durum_renk;
                                            ?>"><?php echo getDurumText($siparis['siparis_durumu']); ?></span>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-eye" data-bs-toggle="tooltip" title="Detayları Görüntüle">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <button class="btn btn-sm btn-payment" data-bs-toggle="tooltip" title="Ödeme Bilgilerini Görüntüle">
                                                <i class="bi bi-credit-card"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

<!-- Sipariş Detay Modal -->
<div class="modal fade" id="siparisDetayModal" tabindex="-1" aria-labelledby="siparisDetayModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="siparisDetayModalLabel">Sipariş Detayı #<span id="siparisNo"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <div class="row mb-4">
                <div class="col-md-4">
                    <i class="bi bi-person-circle"></i>
                        <h6 style="color:purple;" class="mb-3">Müşteri Bilgileri</h6>
                        <p><strong>Ad Soyad:</strong><br> <span id="musteriAdi"></span></p>
                        <p><strong>Telefon:</strong><br> <span id="musteriTelefon"></span></p>
                        <p><strong>E-posta:</strong><br> <span id="musteriEmail"></span></p>
                        <img src="qr/<?php echo $siparis['siparis_kodu']; ?>.png" alt="Sipariş QR Kodu" class="qr-kod">
                    </div>
                    <div class="col-md-4">
                        <i class="bi bi-calendar-date"></i>
                        <h6 style="color:purple;" class="mb-3">Sipariş Bilgileri</h6>
                        <p><strong>Tarih:</strong><br> <span id="siparisTarihi"></span></p>
                        <p><strong>Durum:</strong><br> <span id="siparisDurumu"></span></p>
                        <p id="teslimAlanBilgisi" style="display: none;">
                            <strong>Teslim Alan:</strong><br> 
                            <span id="teslimAlanKisi"></span>
                        </p>
                        <p><strong>Ödeme Yöntemi:</strong><br> <span id="odemeYontemi"></span></p>
                        <p><strong>Toplam Tutar:</strong><br> <span id="toplamTutar"></span></p>
                        <p><strong>Teslimat Tarihi:</strong><br> <span id="teslimatTarihi"></span></p>
                        <p><strong>Teslimat Saati:</strong><br> <span id="teslimatSaati"></span></p>
                        <div id="ozelAlanlarDiv" style="display: none;">
                            <p><strong style="color:purple;">Özel Alanlar:</strong><br>
                            <span id="ozelAlanlar" class="small"></span></p>
                        </div>
                        <div id="indirimBilgileri" style="display: none;">
                            <p><strong>İndirim Kuponu:</strong><br> <span id="indirimKuponu"></span></p>
                            <p><strong>İndirim Tutarı:</strong><br> <span id="indirimTutari"></span></p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <i class="bi bi-box-seam"></i>
                        <h6 style="color:purple;" class="mb-3">Teslimat Bilgileri</h6>
                        <p><strong>Adres:</strong><br> <span id="teslimatAdresi"></span></p>
                        <p><strong>Alıcı Ad Soyad:</strong><br> <span id="aliciAdi"></span></p>
                        <p><strong>Alıcı Telefon:</strong><br> <span id="aliciTelefon"></span></p>
                        <p><strong>Teslimat Notu:</strong><br> <span id="teslimatNotu"></span></p>
                        <p><strong>Teslimat Bölgesi:</strong><br> 
                            <span id="teslimatIl"></span> / 
                            <span id="teslimatIlce"></span> / 
                            <span id="teslimatSemt"></span>
                        </p>
                        <p><strong>Teslimat Ücreti:</strong><br> <span id="teslimatFiyat"></span></p>
                    </div>
                </div>
                <div class="row">
                    <div class="col-12">
                        <i class="bi bi-box-seam"></i>
                        <h6 style="color:purple;" class="mb-3">Ürünler</h6>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Ürün</th>
                                        <th>Resim</th>
                                        <th>Adet</th>
                                        <th>Birim Fiyat</th>
                                        <th>Toplam</th>
                                    </tr>
                                </thead>
                                <tbody id="urunlerTablosu">
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
           
            <div class="modal-footer">
                
                <button type="button" class="btn btn-success" id="yazdirButon">
                    <i class="bi bi-printer"></i> Fiş Yazdır
                </button>
                <button type="button" class="btn btn-info" id="kartNotuYazdir">
                    <i class="bi bi-printer"></i> Kart Notu Yazdır
                </button>
                <button type="button" class="btn btn-warning" id="siparisDetayDuzenle">
                    <i class="bi bi-pencil"></i> Düzenle
                </button>
                <button type="button" class="btn btn-primary" id="durumGuncelle">Durumu Güncelle</button>
            </div>
            <div id="yazdirAlani" style="display: none;">
                <div class="row mb-4">
                    <div class="col-6">
                        <div class="adres-baslik">TESLİMAT BİLGİLERİ</div>
                        <div class="musteri-bilgi">
                            <strong>Alıcı:</strong> <span id="yazdirAliciAdi"></span>
                        </div>
                        <div class="musteri-bilgi">
                            <strong>Tel:</strong> <span id="yazdirAliciTelefon"></span>
                        </div>
                        <div class="adres-detay" id="yazdirTeslimatAdresi"></div>
                        <div class="teslimat-notu">
                            <strong>Not:</strong> <span id="yazdirTeslimatNotu"></span>
                        </div>
                        <div class="teslimat-bilgi">
                            <strong>Bölge:</strong> <span id="yazdirTeslimatSemt"></span>
                        </div>
                        <div class="teslimat-bilgi">
                            <strong>Teslimat Ücreti:</strong> <span id="yazdirTeslimatFiyat"></span>
                        </div>
                        <div class="teslimat-bilgi">
                            <strong>Teslimat Tarihi:</strong> <span id="yazdirTeslimatTarihi"></span>
                        </div>
                        <div class="teslimat-bilgi">
                            <strong>Teslimat Saati:</strong> <span id="yazdirTeslimatSaati"></span>
                        </div>
                        <div class="siparis-no">
                            Sipariş No: #<span id="yazdirSiparisNo"></span>
                        </div>

                        <div class="gonderici-baslik mt-4">GÖNDERİCİ BİLGİLERİ</div>
                        <div class="gonderici-bilgi">
                            <strong>Ad Soyad:</strong> <span id="yazdirGondericiAdi"></span>
                        </div>
                        <div class="gonderici-bilgi">
                            <strong>Telefon:</strong> <span id="yazdirGondericiTelefon"></span>
                        </div>
                        <div class="gonderici-bilgi">
                            <strong>E-posta:</strong> <span id="yazdirGondericiEmail"></span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="urun-baslik">ÜRÜN BİLGİLERİ</div>
                        <div id="yazdirUrunBilgileri"></div>
                    </div>
                </div>
            </div>
        </div>
        </div>
    </div>
</div>
<!-- Durum Güncelleme Modal -->
<div class="modal fade" id="durumGuncellemeModal" tabindex="-1" aria-labelledby="durumGuncellemeModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="durumGuncellemeModalLabel">Sipariş Durumunu Güncelle</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <select class="form-select" id="yeniDurum">
                    <option value="">Durum Seçiniz</option>
                    <option value="beklemede">Beklemede</option>
                    <option value="hazirlaniyor">Hazırlanıyor</option>
                    <option value="yolda">Yolda</option>
                    <option value="teslim_edildi">Teslim Edildi</option>
                    <option value="iptal_edildi">İptal Edildi</option>
                </select>
                
                <div id="teslimAlanContainer" class="mt-3" style="display: none;">
                    <label for="teslimAlan" class="form-label">Teslim Alan Kişi</label>
                    <input type="text" class="form-control" id="teslimAlan" name="teslim_alan" placeholder="Teslim alan kişinin adını giriniz">
                </div>

                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" id="bildirimGonder">
                    <label class="form-check-label" for="bildirimGonder">
                        Müşteriye bildirim gönder (Mail ve Aktifse SMS)
                    </label>
                </div>
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                <button type="button" class="btn btn-primary" id="durumKaydet">Kaydet</button>
            </div>
        </div>
    </div>
</div>

    <!-- Ödeme Bilgileri Modal -->
    <div class="modal fade" id="odemeBilgileriModal" tabindex="-1" aria-labelledby="odemeBilgileriModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="odemeBilgileriModalLabel">Ödeme Bilgileri #<span id="odeme_siparis_no"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-12">
                            <div class="mb-3">
                                <strong>Ödeme Yöntemi:</strong>
                                <span id="odeme_yontemi_detay"></span>
                                <button type="button" id="paytrSorgula" class="btn btn-sm btn-info ms-2" style="display: none;">
                                    <i class="bi bi-search"></i> Ödeme Sorgula
                                </button>
                            </div>
                            <div class="mb-3">
                                <strong>Ödeme Durumu:</strong>
                                <span id="odeme_durumu_detay" class="badge"></span>
                            </div>
                            <div class="mb-3">
                                <strong>Toplam Tutar:</strong>
                                <span id="odeme_tutar_detay"></span>
                            </div>
                            <div id="havale_eft_detay" style="display: none;">
                                <div class="alert alert-info">
                                    <h6 class="mb-3">Havale/EFT Bilgileri</h6>
                                    <p><strong>Gönderen Ad Soyad:</strong> <span id="gonderen_adsoyad"></span></p>
                                    <p><strong>Gönderim Tarihi:</strong> <span id="gonderim_tarihi"></span></p>
                                    <p><strong>Banka:</strong> <span id="gonderim_banka"></span></p>
                                    <p><strong>Müşteri Notu:</strong> <span id="musteri_notu"></span></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Sipariş Düzenleme Modal -->
    <div class="modal fade" id="siparisDuzenleModal" tabindex="-1" aria-labelledby="siparisDuzenleModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="siparisDuzenleModalLabel">Sipariş Düzenle #<span id="duzenle_siparis_no"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body">
                    <form id="siparisDuzenleForm">
                        <div class="row">
                            <!-- Gönderici Bilgileri -->
                            <div class="col-md-6">
                                <h6 class="mb-3 text-purple"><i class="bi bi-person"></i> Gönderici Bilgileri</h6>
                                <div class="mb-3">
                                    <label class="form-label">Ad Soyad</label>
                                    <input type="text" class="form-control" name="gonderici_adsoyad" id="duzenle_gonderici_adsoyad">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Telefon</label>
                                    <input type="text" class="form-control" name="gonderici_telefon" id="duzenle_gonderici_telefon">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">E-posta</label>
                                    <input type="email" class="form-control" name="gonderici_email" id="duzenle_gonderici_email">
                                </div>
                            </div>
                            
                            <!-- Alıcı Bilgileri -->
                            <div class="col-md-6">
                                <h6 class="mb-3 text-purple"><i class="bi bi-person-check"></i> Alıcı Bilgileri</h6>
                                <div class="mb-3">
                                    <label class="form-label">Ad Soyad</label>
                                    <input type="text" class="form-control" name="alici_adsoyad" id="duzenle_alici_adsoyad">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Telefon</label>
                                    <input type="text" class="form-control" name="alici_telefon" id="duzenle_alici_telefon">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Adres</label>
                                    <textarea class="form-control" name="teslimat_adresi" id="duzenle_teslimat_adresi" rows="3"></textarea>
                                </div>
                            </div>

                            <!-- Teslimat Bilgileri -->
                            <div class="col-md-12">
                                <h6 class="mb-3 mt-3 text-purple"><i class="bi bi-truck"></i> Teslimat Bilgileri</h6>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Teslimat Tarihi</label>
                                            <input type="date" class="form-control" name="teslimat_tarih" id="duzenle_teslimat_tarih">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Teslimat Saati</label>
                                            <input type="text" class="form-control" name="teslimat_saat" id="duzenle_teslimat_saat" placeholder="15:00-18:00">
                                        </div>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Teslimat Notu</label>
                                    <textarea class="form-control" name="teslimat_notu" id="duzenle_teslimat_notu" rows="3"></textarea>
                                </div>
                            </div>
                        </div>
                        <input type="hidden" name="siparis_id" id="duzenle_siparis_id">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="button" class="btn btn-primary" id="siparisDuzenleKaydet">Kaydet</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    $(document).ready(function() {
        // Domain ve logo yolunu PHP'den al
        const domain = window.location.origin;
        const firmaLogo = '<?php echo $ayarlar["firma_logo"]; ?>';
        
        // Tooltip'leri aktifleştir
        $('[data-bs-toggle="tooltip"]').tooltip();

        // Detay butonuna tıklandığında
        $('.btn-eye').on('click', function() {
            const siparisKodu = $(this).closest('tr').find('td:first').text();
            
            // AJAX isteği
            $.get('index.php', {
                action: 'getSiparisDetay',
                siparis_kodu: siparisKodu,
                csrf_token: '<?php echo $_SESSION['csrf_token']; ?>'
            })
            .done(function(response) {
                if(response.success) {
                    const siparis = response.siparis;
                    const urunler = response.urunler;
                    const ozel_alanlar = response.ozel_alanlar;

                    // Modal başlığını güncelle
                    $('#siparisNo').text(siparis.siparis_kodu);
                    
                    // QR kodu güncelle
                    $('.qr-kod').attr('src', `qr/${siparis.siparis_kodu}.png`);
                    
                    // Sipariş bilgilerini doldur
                    $('#siparisTarihi').text(new Date(siparis.siparis_tarihi).toLocaleString('tr-TR'));
                    $('#siparisDurumu').text(getDurumText(siparis.siparis_durumu));
                    if(siparis.siparis_durumu === 'teslim_edildi' && siparis.teslim_alan) {
                        $('#teslimAlanKisi').text(siparis.teslim_alan);
                        $('#teslimAlanBilgisi').show();
                    } else {
                        $('#teslimAlanBilgisi').hide();
                    }
                    $('#odemeYontemi').text(siparis.odeme_yontemi || '-');
                    $('#teslimatTarihi').text(siparis.teslimat_tarih ? new Date(siparis.teslimat_tarih).toLocaleDateString('tr-TR') : '-');
                    $('#teslimatSaati').text(siparis.teslimat_saat || '-');
                    $('#toplamTutar').text('₺' + Number(siparis.toplam_tutar).toLocaleString('tr-TR', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    }));
                    
                    // Özel alanları doldur
                    if(ozel_alanlar && ozel_alanlar.length > 0) {
                        let ozelAlanHTML = '';
                        ozel_alanlar.forEach(function(alan) {
                            if(alan.alan_degeri.includes('.png') || alan.alan_degeri.includes('.jpg') || alan.alan_degeri.includes('.jpeg')) {
                                ozelAlanHTML += `<div class="mb-1"><strong>${alan.alan_adi}:</strong> <a href="javascript:void(0)" class="resim-link" data-resim="${domain}/${alan.alan_degeri}">Resmi Görüntüle</a></div>`;
                            } else {
                                ozelAlanHTML += `<div class="mb-1"><strong>${alan.alan_adi}:</strong> ${alan.alan_degeri}</div>`;
                            }
                        });
                        $('#ozelAlanlar').html(ozelAlanHTML);
                        $('#ozelAlanlarDiv').show();
                    } else {
                        $('#ozelAlanlarDiv').hide();
                    }
                    
                    // İndirim bilgilerini göster
                    if(siparis.indirim_kuponu) {
                        $('#indirimKuponu').text(siparis.indirim_kuponu);
                        $('#indirimTutari').text('₺' + Number(siparis.indirim_tutari).toLocaleString('tr-TR', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        }));
                        $('#indirimBilgileri').show();
                    } else {
                        $('#indirimBilgileri').hide();
                    }
                    
                    // Müşteri bilgilerini doldur
                    $('#musteriAdi').text(siparis.musteri_adi);
                    $('#musteriTelefon').text(siparis.musteri_telefon);
                    $('#musteriEmail').text(siparis.musteri_email);
                    
                    // Teslimat bilgilerini doldur
                    $('#teslimatAdresi').text(siparis.teslimat_adresi || '-');
                    $('#aliciAdi').text(siparis.alici_ad_soyad || '-');
                    $('#aliciTelefon').text(siparis.teslimat_telefon || '-');
                    $('#teslimatNotu').html(siparis.teslimat_notu || '-');
                    $('#teslimatIl').text(urunler[0].teslimat_il || '-');
                    $('#teslimatIlce').text(urunler[0].teslimat_ilce || '-');
                    $('#teslimatSemt').text(urunler[0].teslimat_semt_adi || '-');
                    $('#teslimatFiyat').text('₺' + (urunler[0].teslimat_ucreti ? Number(urunler[0].teslimat_ucreti).toLocaleString('tr-TR', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    }) : '0.00'));
                    $('#teslimatTarihi').text(urunler[0].teslimat_tarih ? new Date(urunler[0].teslimat_tarih).toLocaleDateString('tr-TR') : '-')
                        .data('raw-date', urunler[0].teslimat_tarih ? urunler[0].teslimat_tarih.split(' ')[0] : '');
                    $('#teslimatSaati').text(urunler[0].teslimat_saat || '-')
                        .data('raw-time', urunler[0].teslimat_saat);

                    // Yazdırma alanını doldur
                    $('#yazdirAliciAdi').text(siparis.alici_ad_soyad || '-');
                    $('#yazdirAliciTelefon').text(siparis.teslimat_telefon || '-');
                    $('#yazdirTeslimatAdresi').text(siparis.teslimat_adresi || '-');
                    $('#yazdirTeslimatNotu').html(siparis.teslimat_notu || '-');
                    $('#yazdirTeslimatTarihi').text(urunler[0].teslimat_tarih ? new Date(urunler[0].teslimat_tarih).toLocaleDateString('tr-TR') : '-');
                    $('#yazdirTeslimatSaati').text(urunler[0].teslimat_saat || '-');
                    $('#yazdirSiparisNo').text(siparis.siparis_kodu);
                    $('#yazdirGondericiAdi').text(siparis.musteri_adi || '-');
                    $('#yazdirGondericiTelefon').text(siparis.musteri_telefon || '-');
                    $('#yazdirGondericiEmail').text(siparis.musteri_email || '-');
                    $('#yazdirTeslimatSemt').html(`
                        ${urunler[0].teslimat_il || '-'} / 
                        ${urunler[0].teslimat_ilce || '-'} / 
                        ${urunler[0].teslimat_semt_adi || '-'}
                    `);
                    $('#yazdirTeslimatFiyat').text('₺' + (urunler[0].teslimat_ucreti ? Number(urunler[0].teslimat_ucreti).toLocaleString('tr-TR', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    }) : '0.00'));
                    
                    // Ürünler tablosunu doldur
                    let urunlerHTML = '';
                    urunler.forEach(function(urun) {
                        urunlerHTML += `
                            <tr>
                                <td>${urun.urun_adi} (${urun.urun_kodu})</td>
                                <td><img src="${domain}/${urun.resim_url || 'img/no-image.jpg'}" alt="${urun.urun_adi}" class="urun-resim" style="width: 50px; height: 50px; object-fit: cover; border-radius: 5px;"></td>
                                <td>${urun.adet}</td>
                                <td>₺${Number(urun.birim_fiyat).toLocaleString('tr-TR', {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2
                                })}</td>
                                <td>₺${Number(urun.toplam_fiyat).toLocaleString('tr-TR', {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2
                                })}</td>
                            </tr>
                        `;
                    });
                    $('#urunlerTablosu').html(urunlerHTML);
                    
                    // Durum seçimini güncelle
                    $('#yeniDurum').val(siparis.siparis_durumu);
                    
                    // QR kod kontrolü
                    $.get(`qr/${siparis.siparis_kodu}.png`)
                        .done(function() {
                            $('.qr-kod').show();
                        })
                        .fail(function() {
                            $('.qr-kod').hide();
                        });
                    
                    // Modalı göster
                    $('#siparisDetayModal').modal('show');
                } else {
                    Swal.fire({
                        title: 'Hata!',
                        text: response.message || 'Sipariş detayları alınamadı',
                        icon: 'error',
                        confirmButtonText: 'Tamam'
                    });
                }
            })
            .fail(function() {
                Swal.fire({
                    title: 'Hata!',
                    text: 'Sipariş detayları alınırken bir hata oluştu',
                    icon: 'error',
                    confirmButtonText: 'Tamam'
                });
            });
        });

        // Durum güncelleme butonuna tıklandığında
        $('#durumGuncelle').on('click', function() {
            $('#durumGuncellemeModal').modal('show');
        });

        // Durum kaydet butonuna tıklandığında
        $('#durumKaydet').on('click', function() {
            const yeniDurum = $('#yeniDurum').val();
            const siparisKodu = $('#siparisNo').text();
            const bildirimGonder = $('#bildirimGonder').is(':checked');
            const teslimAlan = $('#teslimAlan').val();
            
            if(!yeniDurum) {
                Swal.fire({
                    title: 'Uyarı!',
                    text: 'Lütfen bir durum seçin',
                    icon: 'warning',
                    confirmButtonText: 'Tamam'
                });
                return;
            }

            if(yeniDurum === 'teslim_edildi' && !teslimAlan.trim()) {
                Swal.fire({
                    title: 'Uyarı!',
                    text: 'Lütfen teslim alan kişiyi belirtin',
                    icon: 'warning',
                    confirmButtonText: 'Tamam'
                });
                return;
            }

            Swal.fire({
                title: 'Onay',
                text: 'Sipariş durumunu güncellemek istediğinize emin misiniz?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Evet, Güncelle',
                cancelButtonText: 'İptal'
            }).then((result) => {
                if (result.isConfirmed) {
                    // AJAX isteği
                    fetch('index.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: new URLSearchParams({
                            'action': 'updateSiparisDurumu',
                            'siparis_kodu': siparisKodu,
                            'yeni_durum': yeniDurum,
                            'bildirim_gonder': bildirimGonder,
                            'teslim_alan': teslimAlan,
                            'csrf_token': '<?php echo $_SESSION['csrf_token']; ?>'
                        })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if(data.success && data.success !== false) {
                            Swal.fire({
                                title: 'Başarılı!',
                                text: data.message || 'Sipariş durumu güncellendi',
                                icon: 'success',
                                confirmButtonText: 'Tamam'
                            }).then(() => {
                                $('#durumGuncellemeModal').modal('hide');
                                location.reload();
                            });
                        } else {
                            throw new Error(data.message || 'Durum güncellenirken bir hata oluştu');
                        }
                    })
                    .catch(error => {
                        console.error('Hata:', error);
                        Swal.fire({
                            title: 'Hata!',
                            text: error.message || 'Durum güncellenirken bir hata oluştu',
                            icon: 'error',
                            confirmButtonText: 'Tamam'
                        });
                    });
                }
            });
        });

        // Yazdır butonuna tıklandığında
        $('#yazdirButon').on('click', function() {
            // Ürün bilgilerini hazırla
            let urunBilgileriHTML = '';
            $('#urunlerTablosu tr').each(function() {
                const urunAdi = $(this).find('td:first').text();
                const resimSrc = $(this).find('img').attr('src');
                const adet = $(this).find('td:nth-child(3)').text();
                const birimFiyat = $(this).find('td:nth-child(4)').text();
                const toplamFiyat = $(this).find('td:nth-child(5)').text();
                
                urunBilgileriHTML += `
                    <div class="urun-bilgi">
                        <div class="urun-resim-container">
                            <img src="${resimSrc}" alt="${urunAdi}" style="width: 100px; height: 100px; object-fit: cover; border-radius: 5px; margin-bottom: 10px;">
                        </div>
                        <div class="urun-detay">
                            <div class="urun-adi">${urunAdi}</div>
                            <div class="urun-adet">Adet: ${adet} | Birim Fiyat: ${birimFiyat} | Toplam: ${toplamFiyat}</div>
                        </div>
                    </div>
                `;
            });

            // Özel alanları hazırla
            let ozelAlanlarHTML = '';
            if ($('#ozelAlanlarDiv').is(':visible')) {
                ozelAlanlarHTML = `
                    <div class="row">
                        <div class="col-12">
                            <div class="bilgi-blogu">
                                <div class="baslik">ÖZEL ALAN BİLGİLERİ</div>
                                <div class="ozel-alan-icerik">`;
                
                $('#ozelAlanlar .mb-1').each(function() {
                    const baslik = $(this).find('strong').text();
                    const icerik = $(this).find('a.resim-link').length > 0 
                        ? `<img src="${$(this).find('a.resim-link').data('resim')}" style="max-width: 150px; max-height: 150px; width: auto; height: auto; object-fit: contain; border-radius: 5px; margin: 5px 0;">`
                        : $(this).contents().filter(function() {
                            return this.nodeType === 3;
                        }).text().trim();
                    
                    ozelAlanlarHTML += `
                        <div class="ozel-alan-satir">
                            <strong>${baslik}</strong> ${icerik}
                        </div>`;
                });
                
                ozelAlanlarHTML += `
                                </div>
                            </div>
                        </div>
                    </div>`;
            }

            // QR kod kontrolü
            const qrKodPath = `${domain}/admin/qr/${$('#siparisNo').text()}.png`;
            const qrKodHTML = `
                <div style="text-align: center; margin-top: 15px; padding-top: 15px; border-top: 1px dashed #ddd;">
                    <img src="${qrKodPath}" alt="Sipariş QR Kodu" style="width: 100px; height: 100px; margin: 0 auto;">
                </div>
            `;

            const printWindow = window.open('', '_blank');
            
            printWindow.document.write(`
                <html>
                    <head>
                        <title>Teslimat Adresi ve Ürün Bilgileri</title>
                        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
                        <style>
                            body { 
                                font-family: Arial, sans-serif;
                                padding: 20px;
                                font-size: 12px;
                            }
                            .bilgi-blogu {
                                margin-bottom: 20px;
                                padding: 15px;
                                border: 1px solid #ddd;
                                border-radius: 5px;
                                background: #fff;
                            }
                            .baslik { 
                                font-size: 14px; 
                                font-weight: bold; 
                                margin-bottom: 10px;
                                padding-bottom: 5px;
                                border-bottom: 1px solid #ddd;
                                color: purple;
                            }
                            .urun-baslik { 
                                font-size: 16px; 
                                font-weight: bold; 
                                margin: 20px 0;
                                padding-bottom: 10px;
                                border-bottom: 2px solid purple;
                                color: purple;
                            }
                            .bilgi-satir { 
                                margin-bottom: 5px;
                                font-size: 11px;
                            }
                            .adres-detay { 
                                margin: 10px 0; 
                                line-height: 1.3;
                                font-size: 11px;
                            }
                            .teslimat-notu { 
                                margin-top: 10px; 
                                font-style: italic;
                                padding: 5px;
                                background: #f8f9fa;
                                border-radius: 3px;
                                font-size: 11px;
                            }
                            .siparis-no { 
                                margin-top: 10px; 
                                font-size: 10px; 
                                color: #666; 
                            }
                            .urun-bilgi {
                                display: flex;
                                margin-bottom: 15px;
                                padding: 10px;
                                border: 1px solid #ddd;
                                border-radius: 5px;
                                background: #fff;
                            }
                            .urun-resim-container {
                                width: 150px;
                                margin-right: 15px;
                            }
                            .urun-resim-container img {
                                max-width: 150px;
                                max-height: 150px;
                                width: auto;
                                height: auto;
                                object-fit: contain;
                                border-radius: 5px;
                                box-shadow: 0 2px 5px rgba(0,0,0,0.1);
                            }
                            .urun-detay {
                                flex: 1;
                            }
                            .urun-adi {
                                font-size: 14px;
                                font-weight: bold;
                                margin-bottom: 5px;
                                color: #333;
                            }
                            .urun-adet {
                                font-size: 12px;
                                color: #666;
                            }
                            .ozel-alan-icerik {
                                font-size: 11px;
                                line-height: 1.4;
                            }
                            .ozel-alan-satir {
                                margin-bottom: 10px;
                                padding-bottom: 5px;
                                border-bottom: 1px dashed #eee;
                            }
                            .ozel-alan-satir strong {
                                color: #333;
                                display: block;
                                margin-bottom: 3px;
                            }
                            .ozel-alan-satir img {
                                max-width: 150px;
                                max-height: 150px;
                                width: auto;
                                height: auto;
                                object-fit: contain;
                                display: block;
                                margin: 5px 0;
                                border-radius: 5px;
                                box-shadow: 0 2px 5px rgba(0,0,0,0.1);
                            }
                            @media print {
                                body {
                                    padding: 10px;
                                    margin: 0;
                                }
                                .bilgi-blogu {
                                    page-break-inside: avoid;
                                }
                                .urun-bilgi {
                                    page-break-inside: avoid;
                                }
                                .ozel-alan-satir {
                                    page-break-inside: avoid;
                                }
                            }
                        </style>
                    </head>
                    <body>
                        <div class="container-fluid">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="bilgi-blogu">
                                        <div class="baslik">MÜŞTERİ BİLGİLERİ</div>
                                        <div class="bilgi-satir">
                                            <strong>Ad Soyad:</strong> ${$('#yazdirGondericiAdi').text()}
                                        </div>
                                        <div class="bilgi-satir">
                                            <strong>Telefon:</strong> ${$('#yazdirGondericiTelefon').text()}
                                        </div>
                                        <div class="bilgi-satir">
                                            <strong>E-posta:</strong> ${$('#yazdirGondericiEmail').text()}
                                        </div>
                                        <div class="siparis-no">
                                            Sipariş No: #${$('#yazdirSiparisNo').text()}
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="bilgi-blogu">
                                        <div class="baslik">TESLİMAT BİLGİLERİ</div>
                                        <div class="bilgi-satir">
                                            <strong>Alıcı:</strong> ${$('#yazdirAliciAdi').text()}
                                        </div>
                                        <div class="bilgi-satir">
                                            <strong>Telefon:</strong> ${$('#yazdirAliciTelefon').text()}
                                        </div>
                                        <div class="adres-detay">${$('#yazdirTeslimatAdresi').text()}</div>
                                        <div class="teslimat-notu">
                                            <strong>Not:</strong> ${$('#yazdirTeslimatNotu').html()}
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="bilgi-blogu">
                                        <div class="baslik">TESLİMAT DETAYLARI</div>
                                        <div class="bilgi-satir">
                                            <strong>Bölge:</strong> ${$('#yazdirTeslimatSemt').text()}
                                        </div>
                                        <div class="bilgi-satir">
                                            <strong>Teslimat Ücreti:</strong> ${$('#yazdirTeslimatFiyat').text()}
                                        </div>
                                        <div class="bilgi-satir">
                                            <strong>Teslimat Tarihi:</strong> ${$('#yazdirTeslimatTarihi').text()}
                                        </div>
                                        <div class="bilgi-satir">
                                            <strong>Teslimat Saati:</strong> ${$('#yazdirTeslimatSaati').text()}
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-9">
                                    <div class="urun-baslik">ÜRÜN BİLGİLERİ</div>
                                    ${urunBilgileriHTML}
                                </div>
                                <div class="col-3">
                                    <div style="text-align: center;">
                                        <img src="${qrKodPath}" style="width: 120px; height: 120px; margin: 10px auto;">
                                    </div>
                                </div>
                            </div>
                            ${ozelAlanlarHTML}
                        </div>
                    </body>
                </html>
            `);
            
            printWindow.document.close();
            printWindow.focus();
            
            // Yazdırma işlemi için kısa bir gecikme
            setTimeout(() => {
                printWindow.print();
                printWindow.close();
            }, 500);
        });

        // Ödeme bilgileri butonuna tıklandığında
        $('.btn-payment').on('click', function() {
            const siparisKodu = $(this).closest('tr').find('td:first').text();
            
            // AJAX isteği
            $.get('index.php', {
                action: 'getSiparisDetay',
                siparis_kodu: siparisKodu,
                csrf_token: '<?php echo $_SESSION['csrf_token']; ?>'
            })
            .done(function(response) {
                if(response.success) {
                    const siparis = response.siparis;
                    
                    // Modal başlığını güncelle
                    $('#odeme_siparis_no').text(siparis.siparis_kodu);
                    
                    // Ödeme bilgilerini doldur
                    $('#odeme_yontemi_detay').text(getOdemeYontemiText(siparis.odeme_yontemi));
                    
                    // PayTR sorgulama butonu kontrolü
                    $('#paytrSorgula').hide();
                    if(siparis.odeme_yontemi.includes('paytr')) {
                        $('#paytrSorgula').show();
                        // Sipariş kodunu butona data olarak ekle
                        $('#paytrSorgula').data('siparis-kodu', siparis.siparis_kodu);
                    }

                    // Ödeme durumu badge rengini ayarla
                    const durumBadge = $('#odeme_durumu_detay');
                    durumBadge.text(getOdemeText(siparis.odeme_durumu));
                    durumBadge.removeClass().addClass('badge');
                    
                    if(siparis.odeme_durumu === 'onaylandı') {
                        durumBadge.addClass('bg-success');
                    } else if(siparis.odeme_durumu === 'beklemede') {
                        durumBadge.addClass('bg-warning text-dark');
                    } else {
                        durumBadge.addClass('bg-danger');
                    }
                    
                    $('#odeme_tutar_detay').text('₺' + Number(siparis.toplam_tutar).toLocaleString('tr-TR', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    }));
                    
                    // Havale/EFT detaylarını göster/gizle
                    $('#havale_eft_detay').hide();
                    
                    if(siparis.odeme_yontemi.includes('Banka Havalesi')) {
                        if(siparis.havale_gonderen) {
                            $('#havale_eft_detay').show();
                            $('#gonderen_adsoyad').text(siparis.havale_gonderen);
                            $('#gonderim_tarihi').text(siparis.havale_tarih ? new Date(siparis.havale_tarih).toLocaleDateString('tr-TR') : '-');
                            $('#gonderim_banka').text(siparis.havale_banka);
                            $('#musteri_notu').text(siparis.havale_not || '-');
                        }
                    }
                    
                    // Modalı göster
                    $('#odemeBilgileriModal').modal('show');
                } else {
                    Swal.fire({
                        title: 'Hata!',
                        text: response.message || 'Ödeme bilgileri alınamadı',
                        icon: 'error',
                        confirmButtonText: 'Tamam'
                    });
                }
            })
            .fail(function() {
                Swal.fire({
                    title: 'Hata!',
                    text: 'Ödeme bilgileri alınırken bir hata oluştu',
                    icon: 'error',
                    confirmButtonText: 'Tamam'
                });
            });
        });

        // PayTR Sorgulama butonu tıklama olayı
        $('#paytrSorgula').on('click', function() {
            const siparisKodu = $(this).data('siparis-kodu');
            
            // AJAX isteği
            $.post('index.php', {
                action: 'paytrSorgula',
                siparis_kodu: siparisKodu,
                csrf_token: '<?php echo $_SESSION['csrf_token']; ?>'
            })
            .done(function(response) {
                if(response.success) {
                    Swal.fire({
                        title: 'PayTR Ödeme Durumu',
                        html: `
                            <div class="text-start">
                                <p><strong>Durum:</strong> ${response.status}</p>
                                <p><strong>Tutar:</strong> ₺${response.total_amount}</p>
                                ${response.message ? `<p class="text-success"><strong>Bilgi:</strong> ${response.message}</p>` : ''}
                                ${response.error ? `<p class="text-danger"><strong>Hata:</strong> ${response.error}</p>` : ''}
                            </div>
                        `,
                        icon: response.status === 'success' ? 'success' : 'info',
                        confirmButtonText: 'Tamam'
                    }).then((result) => {
                        if(response.status === 'Başarılı') {
                            location.reload(); // Sayfayı yenile
                        }
                    });
                } else {
                    Swal.fire({
                        title: 'Hata!',
                        text: response.message || 'Ödeme durumu sorgulanırken bir hata oluştu',
                        icon: 'error',
                        confirmButtonText: 'Tamam'
                    });
                }
            })
            .fail(function() {
                Swal.fire({
                    title: 'Hata!',
                    text: 'Ödeme durumu sorgulanırken bir hata oluştu',
                    icon: 'error',
                    confirmButtonText: 'Tamam'
                });
            });
        });

        // Resim tıklama olayı
        $(document).on('click', '.urun-resim', function() {
            const resimSrc = $(this).attr('src');
            const resimAlt = $(this).attr('alt');
            
            // Overlay ve büyük resmi göster
            $('.resim-overlay').show();
            
            // Eğer zaten büyük resim varsa kaldır
            $('.buyuk-resim').remove();
            
            // Yeni büyük resmi ekle
            $('body').append(`<img src="${resimSrc}" alt="${resimAlt}" class="buyuk-resim">`);
        });
        
        // Overlay'e tıklandığında resmi kapat
        $('.resim-overlay').on('click', function() {
            $(this).hide();
            $('.buyuk-resim').remove();
        });
        
        // ESC tuşuna basıldığında resmi kapat
        $(document).keyup(function(e) {
            if (e.key === "Escape") {
                $('.resim-overlay').hide();
                $('.buyuk-resim').remove();
            }
        });

        // Resim linkine tıklama olayı
        $(document).on('click', '.resim-link', function() {
            const resimSrc = $(this).data('resim');
            
            // Overlay ve büyük resmi göster
            $('.resim-overlay').show();
            
            // Eğer zaten büyük resim varsa kaldır
            $('.buyuk-resim').remove();
            
            // Yeni büyük resmi ekle
            $('body').append(`<img src="${resimSrc}" class="buyuk-resim">`);
        });

        // Kart notu yazdır butonuna tıklandığında
        $('#kartNotuYazdir').on('click', function() {
            const teslimatNotu = $('#teslimatNotu').html();
            const siparisNo = $('#siparisNo').text();
            const aliciAdi = $('#aliciAdi').text();
            const teslimatTarihi = $('#teslimatTarihi').text();
            const teslimatSaati = $('#teslimatSaati').text();
            
            const printWindow = window.open('', '_blank');
            
            printWindow.document.write(`
                <html>
                    <head>
                        <title>Kart Notu</title>
                        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
                        <style>
                            @page {
                                size: A4;
                                margin: 0;
                            }
                            body {
                                margin: 0;
                                padding: 0;
                                background: #fff;
                                font-family: Arial, sans-serif;
                            }
                            .sayfa {
                                width: 210mm;
                                min-height: 297mm;
                                padding: 5mm;
                                display: grid;
                                grid-template-columns: repeat(2, calc(95mm - 7mm));
                                grid-template-rows: repeat(4, calc(74.25mm - 7mm));
                                gap: 5mm;
                                page-break-after: always;
                            }
                            .kart-container {
                                background: #fff;
                                padding: 15px;
                                position: relative;
                                height: 100%;
                                display: flex;
                                flex-direction: column;
                            }
                            .logo {
                                position: absolute;
                                bottom: 20px;
                                right: 10px;
                                width: 80px;
                                height: auto;
                                opacity: 0.8;
                            }
                            .kart-icerik {
                                font-size: 14px;
                                line-height: 1.4;
                                margin-bottom: 10px;
                                flex-grow: 1;
                                white-space: pre-wrap;
                                overflow: hidden;
                            }
                            .kart-no {
                                font-size: 10px;
                                color: #999;
                                position: absolute;
                                bottom: 20px;
                                left: 15px;
                            }
                            @media print {
                                body {
                                    -webkit-print-color-adjust: exact;
                                    print-color-adjust: exact;
                                }
                                .sayfa {
                                    page-break-after: always;
                                }
                                .kart-container {
                                    break-inside: avoid;
                                }
                            }
                        </style>
                    </head>
                    <body>
                    <div class="sayfa">
                        <div class="kart-container">                           
                            <div class="kart-icerik">
                                ${teslimatNotu || 'Kart notu bulunmamaktadır.'}
                            </div>
                            <div class="kart-no">
                                 #${siparisNo}
                            </div>
                           
                            <img src="${domain}/uploads/${firmaLogo}" alt="Logo" class="logo">
                        </div>
                    </div>
                    </body>
                </html>
            `);
            
            printWindow.document.close();
            printWindow.focus();
            
            // Yazdırma işlemi için kısa bir gecikme
            setTimeout(() => {
                printWindow.print();
                printWindow.close();
            }, 500);
        });

        // Düzenleme butonuna tıklandığında
        $('#siparisDetayDuzenle').on('click', function() {
            const siparisKodu = $('#siparisNo').text();
            $('#duzenle_siparis_no').text(siparisKodu);
            
            // Form alanlarını doldur
            $('#duzenle_gonderici_adsoyad').val($('#musteriAdi').text().trim());
            $('#duzenle_gonderici_telefon').val($('#musteriTelefon').text().trim());
            $('#duzenle_gonderici_email').val($('#musteriEmail').text().trim());
            
            $('#duzenle_alici_adsoyad').val($('#aliciAdi').text().trim());
            $('#duzenle_alici_telefon').val($('#aliciTelefon').text().trim());
            $('#duzenle_teslimat_adresi').val($('#teslimatAdresi').text().trim());
            
            // Tarih ve saat verilerini data attribute'dan al
            $('#duzenle_teslimat_tarih').val($('#teslimatTarihi').data('raw-date'));
            $('#duzenle_teslimat_saat').val($('#teslimatSaati').text().trim() || '');
            $('#duzenle_teslimat_notu').val($('#teslimatNotu').text().trim());
            
            // Sipariş ID'sini güncelle
            $('#duzenle_siparis_id').val(siparisKodu);
            
            // Detay modalını kapat ve düzenleme modalını aç
            $('#siparisDetayModal').modal('hide');
            $('#siparisDuzenleModal').modal('show');
        });

        // Kaydet butonuna tıklandığında
        $('#siparisDuzenleKaydet').on('click', function() {
            // Saat formatını kontrol et
            const saatDegeri = $('#duzenle_teslimat_saat').val().trim();
            const saatRegex = /^([0-1]?[0-9]|2[0-3]):[0-5][0-9]-([0-1]?[0-9]|2[0-3]):[0-5][0-9]$/;
            
            if (!saatRegex.test(saatDegeri)) {
                Swal.fire({
                    title: 'Hata!',
                    text: 'Lütfen geçerli bir saat aralığı girin (Örnek: 15:00-18:00)',
                    icon: 'error',
                    confirmButtonText: 'Tamam'
                });
                return;
            }

            const formData = new FormData($('#siparisDuzenleForm')[0]);
            formData.append('action', 'updateSiparisDetay');
            
            Swal.fire({
                title: 'Onay',
                text: 'Sipariş bilgilerini güncellemek istediğinize emin misiniz?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Evet, Güncelle',
                cancelButtonText: 'İptal'
            }).then((result) => {
                if (result.isConfirmed) {
                    $.ajax({
                        url: 'index.php',
                        type: 'POST',
                        data: formData,
                        processData: false,
                        contentType: false,
                        success: function(response) {
                            if(response.success) {
                                Swal.fire({
                                    title: 'Başarılı!',
                                    text: 'Sipariş bilgileri güncellendi',
                                    icon: 'success',
                                    confirmButtonText: 'Tamam'
                                }).then(() => {
                                    location.reload();
                                });
                            } else {
                                Swal.fire({
                                    title: 'Hata!',
                                    text: response.message || 'Güncelleme sırasında bir hata oluştu',
                                    icon: 'error',
                                    confirmButtonText: 'Tamam'
                                });
                            }
                        },
                        error: function() {
                            Swal.fire({
                                title: 'Hata!',
                                text: 'Sunucu hatası oluştu',
                                icon: 'error',
                                confirmButtonText: 'Tamam'
                            });
                        }
                    });
                }
            });
        });

        // Durum seçimi değiştiğinde
        $('#yeniDurum').on('change', function() {
            if($(this).val() === 'teslim_edildi') {
                $('#teslimAlanContainer').slideDown();
            } else {
                $('#teslimAlanContainer').slideUp();
            }
        });
    });

    // Yardımcı fonksiyonlar
    function getDurumText(durum) {
        const durumlar = {
            'beklemede': 'Beklemede',
            'hazirlaniyor': 'Hazırlanıyor',
            'yolda': 'Yolda',
            'teslim_edildi': 'Teslim Edildi',
            'iptal_edildi': 'İptal Edildi'
        };
        return durumlar[durum] || 'Bilinmiyor';
    }

    function getOdemeText(durum) {
        const durumlar = {
            'beklemede': 'Beklemede',
            'onaylandı': 'Onaylandı',
            'iptal_edildi': 'İptal Edildi'
        };
        return durumlar[durum] || 'Bilinmiyor';
    }

    // Ödeme yöntemi metni
    function getOdemeYontemiText(yontem) {
        if(yontem.includes('Banka Havalesi')) {
            return 'Havale/EFT';
        } else if(yontem.includes('Kredi Kartı')) {
            return yontem; // Direkt veritabanından gelen değeri göster (örn: "Kredi Kartı (iyzico)")
        }
        return yontem;
    }
    </script>
    <script src="js/main.js"></script>
    <div class="resim-overlay"></div>
</body>
</html>