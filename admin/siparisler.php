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
        header("Location: siparisler.php?hata=csrf");
        exit;
    }
}

// AJAX isteklerini işle
if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['action'])) {
    $response = ['status' => false, 'message' => ''];

    try {
        if (isset($_POST['action']) || isset($_GET['action'])) {
            $action = isset($_POST['action']) ? $_POST['action'] : $_GET['action'];
            
            switch ($action) {
                case 'listele':
                    // Filtreleme parametreleri
                    $durum = isset($_POST['durum']) ? $_POST['durum'] : '';
                    $tarih = isset($_POST['tarih']) ? $_POST['tarih'] : '';
                    $arama = isset($_POST['arama']) ? $_POST['arama'] : '';
                    $sayfa = isset($_POST['sayfa']) ? (int)$_POST['sayfa'] : 1;
                    $limit = isset($_POST['limit']) ? (int)$_POST['limit'] : 10; // Limit parametresini al
                    $offset = ($sayfa - 1) * $limit;
                    
                    // SQL sorgusu oluşturma
                    $where = "WHERE 1=1";
                    $params = [];
                    
                    if ($durum) {
                        $where .= " AND s.siparis_durumu = ?";
                        $params[] = $durum;
                    }
                    
                    if ($tarih) {
                        switch($tarih) {
                            case 'bugun':
                                $where .= " AND DATE(s.siparis_tarihi) = CURDATE()";
                                break;
                            case 'bu_hafta':
                                $where .= " AND YEARWEEK(s.siparis_tarihi, 1) = YEARWEEK(CURDATE(), 1)";
                                break;
                            case 'bu_ay':
                                $where .= " AND MONTH(s.siparis_tarihi) = MONTH(CURRENT_DATE()) AND YEAR(s.siparis_tarihi) = YEAR(CURRENT_DATE())";
                                break;
                        }
                    }
                    
                    if ($arama) {
                        $where .= " AND (s.siparis_kodu LIKE ? OR s.alici_ad_soyad LIKE ? OR COALESCE(m.ad_soyad, mm.ad_soyad) LIKE ?)";
                        $params[] = "%$arama%";
                        $params[] = "%$arama%";
                        $params[] = "%$arama%";
                    }

                    // Toplam kayıt sayısını al
                    $countSql = "SELECT COUNT(DISTINCT s.siparis_id) as total FROM siparisler s
                        LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id
                        LEFT JOIN misafir_musteriler mm ON s.misafir_id = mm.misafir_id
                        $where";
                    $stmt = $db->prepare($countSql);
                    $stmt->execute($params);
                    $totalCount = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
                    $totalPages = ceil($totalCount / $limit);
                    
                    // Siparişleri getir
                    $sql = "SELECT 
                        s.*,
                        COALESCE(m.ad_soyad, mm.ad_soyad) as musteri_adi,
                        COALESCE(m.telefon, mm.telefon) as musteri_telefon,
                        COALESCE(m.email, mm.email) as musteri_email,
                        i.adi as teslimat_il,
                        ilc.adi as teslimat_ilce,
                        mh.adi as teslimat_semt_adi,
                        g.fiyat as teslimat_ucreti,
                        sd.teslimat_tarih,
                        sd.teslimat_saat,
                        GROUP_CONCAT(u.urun_adi SEPARATOR ', ') as urunler
                    FROM siparisler s
                    LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id
                    LEFT JOIN misafir_musteriler mm ON s.misafir_id = mm.misafir_id
                    LEFT JOIN siparis_detaylari sd ON s.siparis_id = sd.siparis_id
                    LEFT JOIN gonderim g ON sd.teslimat_semt = g.id
                    LEFT JOIN iller i ON g.il_id = i.id
                    LEFT JOIN ilceler ilc ON g.ilce_id = ilc.id
                    LEFT JOIN mahalleler mh ON g.mahalle_id = mh.id
                    LEFT JOIN urunler u ON sd.urun_id = u.urun_id
                    $where
                    GROUP BY s.siparis_id
                    ORDER BY s.siparis_tarihi DESC
                    LIMIT $limit OFFSET $offset";

                    $stmt = $db->prepare($sql);
                    $stmt->execute($params);
                    $siparisler = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    $response = [
                        'status' => true,
                        'data' => $siparisler,
                        'pagination' => [
                            'current_page' => $sayfa,
                            'total_pages' => $totalPages,
                            'total_records' => $totalCount,
                            'per_page' => $limit
                        ]
                    ];
                    break;

                case 'getSelectedOrders':
                    if(!isset($_GET['siparis_kodlari'])) {
                        $response = ['success' => false, 'message' => 'Sipariş kodları gerekli'];
                        break;
                    }
                    
                    $siparis_kodlari = explode(',', $_GET['siparis_kodlari']);
                    $placeholders = str_repeat('?,', count($siparis_kodlari) - 1) . '?';
                    
                    try {
                        // Siparişleri getir
                        $stmt = $db->prepare("
                            SELECT 
                                s.*,
                                COALESCE(m.ad_soyad, mm.ad_soyad) as musteri_adi,
                                COALESCE(m.telefon, mm.telefon) as musteri_telefon,
                                COALESCE(m.email, mm.email) as musteri_email,
                                i.adi as teslimat_il,
                                ilc.adi as teslimat_ilce,
                                mh.adi as teslimat_semt_adi,
                                g.fiyat as teslimat_ucreti,
                                sd.teslimat_tarih,
                                sd.teslimat_saat
                            FROM siparisler s
                            LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id
                            LEFT JOIN misafir_musteriler mm ON s.misafir_id = mm.misafir_id
                            LEFT JOIN siparis_detaylari sd ON s.siparis_id = sd.siparis_id
                            LEFT JOIN gonderim g ON sd.teslimat_semt = g.id
                            LEFT JOIN iller i ON g.il_id = i.id
                            LEFT JOIN ilceler ilc ON g.ilce_id = ilc.id
                            LEFT JOIN mahalleler mh ON g.mahalle_id = mh.id
                            WHERE s.siparis_kodu IN ($placeholders)
                        ");
                        $stmt->execute($siparis_kodlari);
                        $siparisler = $stmt->fetchAll(PDO::FETCH_ASSOC);

                        // Her sipariş için ürünleri getir
                        foreach($siparisler as &$siparis) {
                            $stmt = $db->prepare("
                                SELECT 
                                    sd.*,
                                    u.urun_adi,
                                    u.urun_kodu,
                                    u.resim_url
                                FROM siparis_detaylari sd
                                JOIN urunler u ON sd.urun_id = u.urun_id
                                WHERE sd.siparis_id = ?
                            ");
                            $stmt->execute([$siparis['siparis_id']]);
                            $siparis['urunler'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

                            // Özel alanları getir
                            $stmt = $db->prepare("SELECT soa.* FROM siparis_ozel_alanlar soa 
                                INNER JOIN siparis_detaylari sd ON soa.siparis_detay_id = sd.detay_id 
                                WHERE sd.siparis_id = ?");
                            $stmt->execute([$siparis['siparis_id']]);
                            $siparis['ozel_alanlar'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        }

                        $response = [
                            'success' => true,
                            'siparisler' => $siparisler
                        ];
                    } catch(PDOException $e) {
                        error_log("Sipariş detayları hatası: " . $e->getMessage());
                        $response = [
                            'success' => false,
                            'message' => 'Veritabanı hatası'
                        ];
                    }
                    break;

                case 'getSiparisDetay':
                    if(!isset($_GET['siparis_kodu'])) {
                        $response = ['success' => false, 'message' => 'Sipariş kodu gerekli'];
                        break;
                    }

                    try {
                        // Sipariş detaylarını getir
                        $stmt = $db->prepare("
                            SELECT 
                                s.*,
                                COALESCE(m.ad_soyad, mm.ad_soyad) as musteri_adi,
                                COALESCE(m.telefon, mm.telefon) as musteri_telefon,
                                COALESCE(m.email, mm.email) as musteri_email,
                                i.adi as teslimat_il,
                                ilc.adi as teslimat_ilce,
                                mh.adi as teslimat_semt_adi,
                                g.fiyat as teslimat_ucreti,
                                sd.teslimat_tarih,
                                sd.teslimat_saat
                            FROM siparisler s
                            LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id
                            LEFT JOIN misafir_musteriler mm ON s.misafir_id = mm.misafir_id
                            LEFT JOIN siparis_detaylari sd ON s.siparis_id = sd.siparis_id
                            LEFT JOIN gonderim g ON sd.teslimat_semt = g.id
                            LEFT JOIN iller i ON g.il_id = i.id
                            LEFT JOIN ilceler ilc ON g.ilce_id = ilc.id
                            LEFT JOIN mahalleler mh ON g.mahalle_id = mh.id
                            WHERE s.siparis_kodu = ?
                        ");
                        $stmt->execute([$_GET['siparis_kodu']]);
                        $siparis = $stmt->fetch(PDO::FETCH_ASSOC);

                        if (!$siparis) {
                            $response = [
                                'success' => false,
                                'message' => 'Sipariş bulunamadı'
                            ];
                            break;
                        }

                        // Sipariş ürünlerini getir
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

                        // Özel alanları getir
                        $stmt = $db->prepare("SELECT soa.* FROM siparis_ozel_alanlar soa 
                            INNER JOIN siparis_detaylari sd ON soa.siparis_detay_id = sd.detay_id 
                            WHERE sd.siparis_id = ?");
                        $stmt->execute([$siparis['siparis_id']]);
                        $ozel_alanlar = $stmt->fetchAll(PDO::FETCH_ASSOC);

                        $response = [
                            'success' => true,
                            'siparis' => $siparis,
                            'urunler' => $urunler,
                            'ozel_alanlar' => $ozel_alanlar
                        ];
                    } catch(PDOException $e) {
                        error_log("Sipariş detayları hatası: " . $e->getMessage());
                        $response = [
                            'success' => false,
                            'message' => 'Veritabanı hatası'
                        ];
                    }
                    break;

                case 'excel_export':
                    $filtreler = isset($_POST['filtreler']) ? $_POST['filtreler'] : [];
                    $secili_siparisler = isset($_POST['secili_siparisler']) ? $_POST['secili_siparisler'] : [];
                    
                    // SQL sorgusu oluşturma
                    $where = "WHERE 1=1";
                    $params = [];
                    
                    // Seçili siparişler varsa
                    if (!empty($secili_siparisler)) {
                        $placeholders = str_repeat('?,', count($secili_siparisler) - 1) . '?';
                        $where .= " AND s.siparis_kodu IN ($placeholders)";
                        $params = array_merge($params, $secili_siparisler);
                    }
                    
                    // Filtreler
                    if (!empty($filtreler['durum'])) {
                        $where .= " AND s.siparis_durumu = ?";
                        $params[] = $filtreler['durum'];
                    }

                    if (!empty($filtreler['tarih'])) {
                        switch($filtreler['tarih']) {
                            case 'bugun':
                                $where .= " AND DATE(s.siparis_tarihi) = CURDATE()";
                                break;
                            case 'bu_hafta':
                                $where .= " AND YEARWEEK(s.siparis_tarihi, 1) = YEARWEEK(CURDATE(), 1)";
                                break;
                            case 'bu_ay':
                                $where .= " AND MONTH(s.siparis_tarihi) = MONTH(CURRENT_DATE()) AND YEAR(s.siparis_tarihi) = YEAR(CURRENT_DATE())";
                                break;
                        }
                    }
                    
                    if (!empty($filtreler['arama'])) {
                        $where .= " AND (s.siparis_kodu LIKE ? OR COALESCE(m.ad_soyad, mm.ad_soyad) LIKE ? OR s.teslimat_telefon LIKE ?)";
                        $arama = "%{$filtreler['arama']}%";
                        $params[] = $arama;
                        $params[] = $arama;
                        $params[] = $arama;
                    }

                    // Siparişleri çek
                    $sql = "SELECT 
                        s.siparis_kodu as 'Sipariş No',
                        s.siparis_tarihi as 'Sipariş Tarihi',
                        COALESCE(m.ad_soyad, mm.ad_soyad) as 'Müşteri',
                        s.teslimat_telefon as 'Telefon',
                        s.teslimat_adresi as 'Teslimat Adresi',
                        s.teslimat_notu as 'Not',
                        s.toplam_tutar as 'Toplam Tutar',
                        s.siparis_durumu as 'Durum',
                        s.odeme_durumu as 'Ödeme Durumu',
                        GROUP_CONCAT(CONCAT(u.urun_adi, ' (', sd.adet, ' adet)') SEPARATOR ', ') as 'Ürünler',
                        GROUP_CONCAT(CONCAT(soa.alan_adi, ': ', soa.alan_degeri) SEPARATOR ', ') as 'Özel Alanlar'
                        FROM siparisler s
                        LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id
                        LEFT JOIN misafir_musteriler mm ON s.misafir_id = mm.misafir_id
                        LEFT JOIN siparis_detaylari sd ON s.siparis_id = sd.siparis_id
                        LEFT JOIN urunler u ON sd.urun_id = u.urun_id
                        LEFT JOIN siparis_ozel_alanlar soa ON sd.detay_id = soa.siparis_detay_id
                        $where
                        GROUP BY s.siparis_id
                        ORDER BY s.siparis_tarihi DESC";

                    $stmt = $db->prepare($sql);
                    $stmt->execute($params);
                    $siparisler = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    // Tarihleri formatla
                    foreach ($siparisler as &$siparis) {
                        $siparis['Sipariş Tarihi'] = date('d.m.Y H:i', strtotime($siparis['Sipariş Tarihi']));
                        $siparis['Toplam Tutar'] = number_format($siparis['Toplam Tutar'], 2, ',', '.') . ' ₺';
                        
                        // Durumları Türkçeleştir
                        switch ($siparis['Durum']) {
                            case 'beklemede':
                                $siparis['Durum'] = 'Beklemede';
                                break;
                            case 'hazirlaniyor':
                                $siparis['Durum'] = 'Hazırlanıyor';
                                break;
                            case 'yolda':
                                $siparis['Durum'] = 'Yolda';
                                break;
                            case 'teslim_edildi':
                                $siparis['Durum'] = 'Teslim Edildi';
                                break;
                            case 'iptal_edildi':
                                $siparis['Durum'] = 'İptal Edildi';
                                break;
                        }
                    }
                    
                    $response = [
                        'status' => true,
                        'data' => $siparisler
                    ];
                    break;

                case 'durumGuncelle':
                    if (!isset($_POST['siparis_kodu']) || !isset($_POST['yeni_durum'])) {
                        $response = ['status' => false, 'message' => 'Gerekli parametreler eksik'];
                        break;
                    }

                    // Geçerli durum değerlerini kontrol et
                    $gecerli_durumlar = ['beklemede', 'hazirlaniyor', 'yolda', 'teslim_edildi', 'iptal_edildi'];
                    if (!in_array($_POST['yeni_durum'], $gecerli_durumlar)) {
                        $response = ['status' => false, 'message' => 'Geçersiz sipariş durumu'];
                        break;
                    }

                    try {
                        // Önce siparişin var olduğunu kontrol et
                        $stmt = $db->prepare("SELECT siparis_id FROM siparisler WHERE siparis_kodu = ?");
                        $stmt->execute([$_POST['siparis_kodu']]);
                        
                        if (!$stmt->fetch()) {
                            $response = ['status' => false, 'message' => 'Sipariş bulunamadı'];
                            break;
                        }

                        // Durumu güncelle
                        $stmt = $db->prepare("UPDATE siparisler SET siparis_durumu = ? WHERE siparis_kodu = ?");
                        $guncelleme = $stmt->execute([$_POST['yeni_durum'], $_POST['siparis_kodu']]);

                        if ($guncelleme) {
                            $response = [
                                'status' => true,
                                'message' => 'Sipariş durumu başarıyla güncellendi',
                                'yeni_durum' => $_POST['yeni_durum']
                            ];
                        } else {
                            $response = [
                                'status' => false,
                                'message' => 'Sipariş durumu güncellenirken bir hata oluştu'
                            ];
                        }
                    } catch (PDOException $e) {
                        $response = [
                            'status' => false,
                            'message' => 'Veritabanı hatası: ' . $e->getMessage()
                        ];
                    }
                    break;

                case 'updateSiparisDurumu':
                    if(!isset($_POST['siparis_kodu']) || !isset($_POST['yeni_durum'])) {
                        $response = ['success' => false, 'message' => 'Eksik parametreler'];
                        break;
                    }
                    
                    $izinli_durumlar = ['beklemede', 'hazirlaniyor', 'yolda', 'teslim_edildi', 'iptal_edildi'];
                    if(!in_array($_POST['yeni_durum'], $izinli_durumlar)) {
                        $response = ['success' => false, 'message' => 'Geçersiz durum'];
                        break;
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
                        $siparis_guncelle = $db->prepare("UPDATE siparisler SET 
                            siparis_durumu = ?,
                            guncelleme_tarihi = NOW()
                            WHERE siparis_kodu = ?");
                        $siparis_guncelle->execute([$_POST['yeni_durum'], $_POST['siparis_kodu']]);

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
                        
                        $response = [
                            'success' => true,
                            'message' => 'Sipariş durumu güncellendi'
                        ];
                    } catch(Exception $e) {
                        $db->rollBack();
                        error_log("Sipariş durumu güncelleme hatası: " . $e->getMessage());
                        $response = [
                            'success' => false,
                            'message' => 'Veritabanı hatası'
                        ];
                    }
                    break;
            }
        }
    } catch (PDOException $e) {
        $response = ['status' => false, 'message' => 'Bir hata oluştu: ' . $e->getMessage()];
    }

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Siparişler - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- SweetAlert2 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <!-- Filtre Stilleri -->
    <style>
        /* Filtre kartı stilleri */
        .filters-card {
            background: #fff;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,.1);
        }

        .filters-card .input-group-text {
            background: #fff;
            border-right: 0;
        }

        .filters-card .form-control {
            border-left: 0;
            height: 38px;
            font-size: 14px;
        }

        .filters-card .form-control:focus {
            border-color: #dee2e6;
            box-shadow: none;
        }

        .filters-card .input-group .clear-search {
            border-left: 0;
            border-color: #dee2e6;
        }

        .filters-card .input-group .clear-search:hover {
            background: #f8f9fa;
        }

        .filters-card .form-select {
            height: 38px;
            font-size: 14px;
        }

        .filters-card .form-select:focus {
            border-color: #dee2e6;
            box-shadow: none;
        }

        .filters-card .btn {
            height: 38px;
            font-size: 14px;
        }

        .filters-card .btn-secondary {
            background: #6c757d;
            border-color: #6c757d;
        }

        .filters-card .btn-secondary:hover {
            background: #5a6268;
            border-color: #545b62;
        }

        .filters-card .row {
            margin: 0 -8px;
        }

        .filters-card [class*="col-"] {
            padding: 0 8px;
        }

        .pagination-wrapper {
            background: #fff;
            padding: 1rem;
            border-radius: 0.5rem;
            box-shadow: 0 1px 3px rgba(0,0,0,.1);
        }

        .pagination {
            margin: 0;
        }

        .pagination .page-link {
            padding: 0.5rem 0.75rem;
            margin-left: -1px;
            line-height: 1.25;
            color: #6c757d;
            background-color: #fff;
            border: 1px solid #dee2e6;
            cursor: pointer;
            transition: all 0.2s ease-in-out;
        }

        .pagination .page-link:hover {
            z-index: 2;
            color: #fff;
            background-color: #6c757d;
            border-color: #6c757d;
        }

        .pagination .page-item.active .page-link {
            z-index: 3;
            color: #fff;
            background-color: #6c757d;
            border-color: #6c757d;
        }

        .pagination .page-item.disabled .page-link {
            color: #6c757d;
            pointer-events: none;
            cursor: auto;
            background-color: #fff;
            border-color: #dee2e6;
        }

        .sayfa-bilgisi {
            color: #6c757d;
            font-size: 0.875rem;
            font-weight: 500;
        }

        /* Resim görüntüleme stilleri */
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

        /* Sadece CSS kısmını güncelliyoruz */
        .sayfa {
            width: 210mm;
            min-height: 297mm;
            padding: 5mm;
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            grid-template-rows: repeat(4, 1fr);
            gap: 5mm;
            page-break-after: always;
        }
        .kart-container {
            background: #fff;
            padding: 15px;
            position: relative;
            height: 69mm;  /* Sabit yükseklik */
            display: flex;
            flex-direction: column;
            border: 1px solid #eee;
        }
        .kart-container.empty {
            visibility: hidden;
            border: none;
        }
        .logo {
            position: absolute;
            top: 15px;      /* Üstte konumlandır */
            right: 15px;
            width: 60px;
            height: auto;
            opacity: 0.8;
        }
        .kart-icerik {
            font-size: 14px;
            padding: 15px;
            margin-top: 15px;  /* Logo için üstte boşluk */
            line-height: 1.4;
            flex-grow: 1;
            white-space: pre-wrap;
            overflow: hidden;
            text-align: center;  /* Metni ortala */
        }
        .kart-no {
            font-size: 10px;
            color: #999;
            position: absolute;
            top: 15px;       /* Üstte konumlandır */
            left: 15px;
        }
        .qr-code {
            position: absolute;
            right: 30px;
            bottom: 30px;
            width: 65px;
            height: 65px;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .qr-code img {
            max-width: 100%;
            max-height: 100%;
            width: auto;
            height: auto;
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <!-- Sidebar -->
        <?php include 'includes/sidebar.php'; ?>

        <!-- Main Content -->
        <div class="main">
            <!-- Top Bar -->
            <?php include 'includes/topbar.php'; ?>

            <!-- Content Area -->
            <div class="content">
                <!-- Üst Kısım -->
                <div class="content-header">
                    <h1 class="content-title">Siparişler</h1>
                    <div class="d-flex gap-2">
                        <div class="dropdown">
                            <button class="btn btn-primary dropdown-toggle" type="button" id="topluIslemBtn" data-bs-toggle="dropdown" aria-expanded="false">
                                Toplu İşlem
                            </button>
                            <ul class="dropdown-menu" aria-labelledby="topluIslemBtn">
                                <li><a class="dropdown-item" href="#" onclick="topluSil()"><i class="bi bi-trash"></i> Seçilenleri Sil</a></li>
                                <li><a class="dropdown-item" href="#" onclick="topluDurumGuncelle()"><i class="bi bi-arrow-repeat"></i> Durum Güncelle</a></li>
                                <li><a class="dropdown-item" href="#" onclick="topluKartNotuYazdir()"><i class="bi bi-printer"></i> Kart Notlarını Yazdır</a></li>
                                <li><a class="dropdown-item" href="#" onclick="topluFisYazdir()"><i class="bi bi-receipt"></i> Fişleri Yazdır</a></li>
                            </ul>
                        </div>
                        <button class="btn btn-success" onclick="exportToExcel()">
                            <i class="bi bi-file-excel"></i> Excel'e Aktar
                        </button>
                        <button class="btn btn-danger" onclick="printSelected()">
                            <i class="bi bi-printer"></i> Seçilenleri Yazdır
                        </button>
                    </div>
                </div>

                <!-- Filtreler -->
                <div class="filters-card mb-4">
                    <div class="row g-3">
                        <div class="col-md-2">
                            <select class="form-select" id="durumFilter">
                                <option value="">Sipariş Durumu</option>
                                <option value="beklemede">Beklemede</option>
                                <option value="hazirlaniyor">Hazırlanıyor</option>
                                <option value="yolda">Yolda</option>
                                <option value="teslim_edildi">Teslim Edildi</option>
                                <option value="iptal_edildi">İptal Edildi</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <select class="form-select" id="tarihFilter">
                                <option value="">Tarih Seçin</option>
                                <option value="bugun">Bugün</option>
                                <option value="bu_hafta">Bu Hafta</option>
                                <option value="bu_ay">Bu Ay</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <input type="text" class="form-control" id="searchInput" placeholder="Sipariş no, müşteri adı veya telefon...">
                        </div>
                        <div class="col-md-2">
                            <select class="form-select" id="sayfaLimit">
                                <option value="10">10 Kayıt</option>
                                <option value="25">25 Kayıt</option>
                                <option value="50">50 Kayıt</option>
                                <option value="100">100 Kayıt</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button class="btn btn-secondary w-100" id="filtreTemizle">
                                <i class="bi bi-x-lg"></i> Filtreleri Temizle
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Siparişler Tablosu -->
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>
                                            <div class="form-check">
                                                <input class="form-check-input select-all" type="checkbox">
                                            </div>
                                        </th>
                                        <th>Sipariş No</th>
                                        <th>Tarih</th>
                                        <th>Müşteri</th>
                                        <th>Alıcı</th>
                                        <th>Tutar</th>
                                        <th>Durum</th>
                                        <th class="actions-column">İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody id="siparislerTablo">
                                    <!-- JavaScript ile doldurulacak -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Sayfalama -->
                <div class="pagination-wrapper mt-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="sayfa-bilgisi">
                            Toplam <span id="toplamKayit">0</span> kayıttan <span id="gosterilenKayitlar">0-0</span> arası gösteriliyor
                        </div>
                        <nav aria-label="Sayfalama">
                            <ul class="pagination mb-0" id="sayfalamaListesi">
                                <!-- JavaScript ile doldurulacak -->
                            </ul>
                        </nav>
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
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
                    <button type="button" class="btn btn-success" id="yazdirButon">
                        <i class="bi bi-printer"></i> Adres Yazdır
                    </button>
                    <button type="button" class="btn btn-info" id="kartNotuYazdir">
                    <i class="bi bi-printer"></i> Kart Notu Yazdır
                </button>
                    <button type="button" class="btn btn-primary" id="durumGuncelle">Durumu Güncelle</button>
                </div>
                <!-- Yazdırma Alanı -->
                <div id="yazdirAlani" style="display: none;">
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <div class="bilgi-blogu">
                                <div class="baslik">MÜŞTERİ BİLGİLERİ</div>
                                <div class="bilgi-satir">
                                    <strong>Ad Soyad:</strong> <span id="yazdirGondericiAdi"></span>
                                </div>
                                <div class="bilgi-satir">
                                    <strong>Telefon:</strong> <span id="yazdirGondericiTelefon"></span>
                                </div>
                                <div class="bilgi-satir">
                                    <strong>E-posta:</strong> <span id="yazdirGondericiEmail"></span>
                                </div>
                                <div class="siparis-no">
                                    Sipariş No: #<span id="yazdirSiparisNo"></span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="bilgi-blogu">
                                <div class="baslik">TESLİMAT BİLGİLERİ</div>
                                <div class="bilgi-satir">
                                    <strong>Alıcı:</strong> <span id="yazdirAliciAdi"></span>
                                </div>
                                <div class="bilgi-satir">
                                    <strong>Telefon:</strong> <span id="yazdirAliciTelefon"></span>
                                </div>
                                <div class="adres-detay" id="yazdirTeslimatAdresi"></div>
                                <div class="teslimat-notu">
                                    <strong>Not:</strong> <span id="yazdirTeslimatNotu"></span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="bilgi-blogu">
                                <div class="baslik">TESLİMAT DETAYLARI</div>
                                <div class="bilgi-satir">
                                    <strong>Bölge:</strong> <span id="yazdirTeslimatSemt"></span>
                                </div>
                                <div class="bilgi-satir">
                                    <strong>Teslimat Ücreti:</strong> <span id="yazdirTeslimatFiyat"></span>
                                </div>
                                <div class="bilgi-satir">
                                    <strong>Teslimat Tarihi:</strong> <span id="yazdirTeslimatTarihi"></span>
                                </div>
                                <div class="bilgi-satir">
                                    <strong>Teslimat Saati:</strong> <span id="yazdirTeslimatSaati"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-9">
                            <div class="urun-baslik">ÜRÜN BİLGİLERİ</div>
                            <div id="yazdirUrunBilgileri"></div>
                            <div id="yazdirOzelAlanlar"></div>
                        </div>
                        <div class="col-3">
                            <div style="text-align: center;">
                                <img id="yazdirmaQrKod" style="width: 120px; height: 120px; margin: 10px auto;">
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

    <!-- Resim Overlay -->
    <div class="resim-overlay" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.8); z-index: 9999; cursor: pointer;"></div>

    <!-- Toplu Durum Güncelleme Modal -->
    <div class="modal fade" id="topluDurumGuncellemeModal" tabindex="-1" aria-labelledby="topluDurumGuncellemeModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="topluDurumGuncellemeModalLabel">Seçili Siparişlerin Durumunu Güncelle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body">
                    <select class="form-select" id="topluYeniDurum">
                        <option value="">Durum Seçiniz</option>
                        <option value="beklemede">Beklemede</option>
                        <option value="hazirlaniyor">Hazırlanıyor</option>
                        <option value="yolda">Yolda</option>
                        <option value="teslim_edildi">Teslim Edildi</option>
                        <option value="iptal_edildi">İptal Edildi</option>
                    </select>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="button" class="btn btn-primary" id="topluDurumKaydet">Kaydet</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/xlsx.full.min.js"></script>
    <script>
        $(document).ready(function() {
            // Domain ve logo yolunu PHP'den al
        const domain = window.location.origin;
        const firmaLogo = '<?php echo $ayarlar["firma_logo"]; ?>';
            // CSRF token'ı tüm AJAX isteklerine otomatik olarak ekle
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': '<?php echo $_SESSION['csrf_token']; ?>'
                }
            });
            
            // İlk yüklemede siparişleri getir
            listeSiparisleri();

            // Filtreleme olayları
            $('#durumFilter, #tarihFilter, #sayfaLimit').change(function() {
                listeSiparisleri();
            });

            $('#searchInput').on('keyup', function() {
                clearTimeout($(this).data('timeout'));
                $(this).data('timeout', setTimeout(function() {
                    listeSiparisleri();
                }, 500));
            });

            // Filtreleri temizle
            $('#filtreTemizle').click(function() {
                $('#durumFilter').val('');
                $('#tarihFilter').val('');
                $('#searchInput').val('');
                $('#sayfaLimit').val('10'); // Sayfa limitini varsayılana döndür
                listeSiparisleri();
            });

            // Tümünü seç
            $('.select-all').change(function() {
                $('.siparis-check').prop('checked', $(this).prop('checked'));
                toggleBulkActions();
            });

            // Tekli seçim
            $(document).on('change', '.siparis-check', function() {
                toggleBulkActions();
            });
        });

        // Siparişleri listele
        function listeSiparisleri(sayfa = 1) {
            $.ajax({
                url: 'siparisler.php',
                type: 'POST',
                data: {
                    action: 'listele',
                    durum: $('#durumFilter').val(),
                    tarih: $('#tarihFilter').val(),
                    arama: $('#searchInput').val(),
                    sayfa: sayfa,
                    limit: $('#sayfaLimit').val(), // Sayfa limitini ekle
                    csrf_token: '<?php echo $_SESSION['csrf_token']; ?>'
                },
                success: function(response) {
                    if (response.status) {
                        let html = '';
                        if (response.data.length === 0) {
                            html = '<tr><td colspan="8" class="text-center">Sipariş bulunamadı</td></tr>';
                        } else {
                            response.data.forEach(function(siparis) {
                                let durumRenk = getDurumRenk(siparis.siparis_durumu);
                                let durumText = getDurumText(siparis.siparis_durumu);
                                
                                html += `
                                    <tr>
                                        <td>
                                            <div class="form-check">
                                                <input class="form-check-input siparis-check" type="checkbox" value="${siparis.siparis_kodu}">
                                            </div>
                                        </td>
                                        <td>${siparis.siparis_kodu}</td>
                                        <td>${formatTarih(siparis.siparis_tarihi)}</td>
                                        <td>${siparis.musteri_adi || 'Misafir Müşteri'}</td>
                                        <td>${siparis.alici_ad_soyad || '-'}</td>
                                        <td>₺${formatPara(siparis.toplam_tutar)}</td>
                                        <td><span class="badge bg-${durumRenk}">${durumText}</span></td>
                                        <td>
                                            <button class="btn btn-sm btn-light" onclick="siparisDetay('${siparis.siparis_kodu}')" title="Detay">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <button class="btn btn-icon btn-light-danger btn-sil" 
                                                onclick="siparisSil('${siparis.siparis_kodu}')" 
                                                title="Sil">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                `;
                            });
                        }
                        $('#siparislerTablo').html(html);

                        // Sayfalama bilgilerini güncelle
                        const pagination = response.pagination;
                        const baslangic = ((pagination.current_page - 1) * pagination.per_page) + 1;
                        const bitis = Math.min(baslangic + pagination.per_page - 1, pagination.total_records);
                        
                        $('#toplamKayit').text(pagination.total_records);
                        $('#gosterilenKayitlar').text(`${baslangic}-${bitis}`);
                        
                        // Sayfalama butonlarını oluştur
                        let paginationHtml = '';
                        
                        // Önceki sayfa butonu
                        paginationHtml += `
                            <li class="page-item ${pagination.current_page === 1 ? 'disabled' : ''}">
                                <a class="page-link" onclick="listeSiparisleri(${pagination.current_page - 1})" aria-label="Önceki">
                                    <span aria-hidden="true">&laquo;</span>
                                </a>
                            </li>
                        `;

                        // Sayfa numaraları
                        for (let i = 1; i <= pagination.total_pages; i++) {
                            if (
                                i === 1 || // İlk sayfa
                                i === pagination.total_pages || // Son sayfa
                                (i >= pagination.current_page - 2 && i <= pagination.current_page + 2) // Aktif sayfanın ±2 komşusu
                            ) {
                                paginationHtml += `
                                    <li class="page-item ${pagination.current_page === i ? 'active' : ''}">
                                        <a class="page-link" onclick="listeSiparisleri(${i})">${i}</a>
                                    </li>
                                `;
                            } else if (
                                i === pagination.current_page - 3 || 
                                i === pagination.current_page + 3
                            ) {
                                paginationHtml += `
                                    <li class="page-item disabled">
                                        <a class="page-link">...</a>
                                    </li>
                                `;
                            }
                        }

                        // Sonraki sayfa butonu
                        paginationHtml += `
                            <li class="page-item ${pagination.current_page === pagination.total_pages ? 'disabled' : ''}">
                                <a class="page-link" onclick="listeSiparisleri(${pagination.current_page + 1})" aria-label="Sonraki">
                                    <span aria-hidden="true">&raquo;</span>
                                </a>
                            </li>
                        `;

                        $('#sayfalamaListesi').html(paginationHtml);
                    } else {
                        Swal.fire('Hata!', response.message, 'error');
                    }
                },
                error: function() {
                    Swal.fire('Hata!', 'Siparişler yüklenirken bir hata oluştu.', 'error');
                }
            });
        }

        // Sipariş durumu rengini belirle
        function getDurumRenk(durum) {
            switch(durum) {
                case 'teslim_edildi': return 'success';
                case 'yolda': return 'info';
                case 'hazirlaniyor': return 'warning text-dark';
                case 'iptal_edildi': return 'danger';
                default: return 'secondary';
            }
        }

        // Sipariş durumu metnini belirle
        function getDurumText(durum) {
            switch(durum) {
                case 'teslim_edildi': return 'Teslim Edildi';
                case 'yolda': return 'Yolda';
                case 'hazirlaniyor': return 'Hazırlanıyor';
                case 'beklemede': return 'Beklemede';
                case 'iptal_edildi': return 'İptal Edildi';
                default: return 'Bilinmiyor';
            }
        }

        // Tarih formatla
        function formatTarih(tarih) {
            return new Date(tarih).toLocaleString('tr-TR');
        }

        // Para formatla
        function formatPara(tutar) {
            return parseFloat(tutar).toLocaleString('tr-TR', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        // Toplu işlem butonlarını göster/gizle
        function toggleBulkActions() {
            let seciliSayisi = $('.siparis-check:checked').length;
            if (seciliSayisi > 0) {
                $('.bulk-actions').show();
            } else {
                $('.bulk-actions').hide();
            }
        }

        // Excel'e aktar
        function exportToExcel() {
            // Seçili siparişleri al
            const seciliSiparisler = $('.siparis-check:checked').map(function() {
                return $(this).val();
            }).get();

            // Hiç sipariş seçilmemişse tüm siparişleri al
            if (seciliSiparisler.length === 0) {
                Swal.fire({
                    title: 'Bilgi',
                    text: 'Hiç sipariş seçilmedi. Tüm siparişler Excel\'e aktarılacak.',
                    icon: 'info',
                    showCancelButton: true,
                    confirmButtonText: 'Devam Et',
                    cancelButtonText: 'İptal'
                }).then((result) => {
                    if (result.isConfirmed) {
                        getExcelData();
                    }
                });
            } else {
                getExcelData(seciliSiparisler);
            }
        }

        function getExcelData(seciliSiparisler = []) {
            // Mevcut filtreleri al
            const filtreler = {
                durum: $('#durumFilter').val(),
                tarih: $('#tarihFilter').val(),
                arama: $('#searchInput').val()
            };

            // AJAX isteği
            $.ajax({
                url: 'siparisler.php',
                type: 'POST',
                data: {
                    action: 'excel_export',
                    filtreler: filtreler,
                    secili_siparisler: seciliSiparisler,
                    csrf_token: '<?php echo $_SESSION['csrf_token']; ?>'
                },
                success: function(response) {
                    if (response.status) {
                        // Excel dosyasını oluştur
                        const worksheet = XLSX.utils.json_to_sheet(response.data);
                        const workbook = XLSX.utils.book_new();
                        XLSX.utils.book_append_sheet(workbook, worksheet, "Siparişler");
                        
                        // Dosyayı indir
                        const date = new Date().toLocaleDateString('tr-TR').replace(/\./g, '-');
                        XLSX.writeFile(workbook, `Siparisler_${date}.xlsx`);
                    } else {
                        Swal.fire('Hata!', response.message || 'Excel dosyası oluşturulurken bir hata oluştu.', 'error');
                    }
                },
                error: function() {
                    Swal.fire('Hata!', 'Excel dosyası oluşturulurken bir hata oluştu.', 'error');
                }
            });
        }

        // Seçili siparişleri yazdır
        function printSelected() {
            // Benzersiz sipariş kodlarını al
            let seciliSiparisler = [...new Set($('.siparis-check:checked').map(function() {
                return $(this).val();
            }).get())];

            if (seciliSiparisler.length === 0) {
                Swal.fire('Uyarı!', 'Lütfen yazdırılacak siparişleri seçin.', 'warning');
                return;
            }

            // Seçili siparişlerin detaylarını getir
            $.get('siparisler.php', {
                action: 'getSelectedOrders',
                siparis_kodlari: seciliSiparisler.join(',')
            })
            .done(function(response) {
                if(response.success && response.siparisler && response.siparisler.length > 0) {
                    const siparisler = [...new Set(response.siparisler)]; // Benzersiz siparişler
                    let yazdirIcerik = '';

                    // Her sipariş için sadece bir kez yazdır
                    const yazdirilanSiparisler = new Set();
                    siparisler.forEach(function(siparis) {
                        if (!yazdirilanSiparisler.has(siparis.siparis_kodu)) {
                            yazdirilanSiparisler.add(siparis.siparis_kodu);
                            yazdirIcerik += `
                                <div class="siparis-grup" style="page-break-after: always;">
                                    <div class="row mb-4">
                                        <div class="col-md-4">
                                            <div class="bilgi-blogu">
                                                <div class="baslik">MÜŞTERİ BİLGİLERİ</div>
                                                <div class="bilgi-satir">
                                                    <strong>Ad Soyad:</strong> ${siparis.musteri_adi}
                                                </div>
                                                <div class="bilgi-satir">
                                                    <strong>Telefon:</strong> ${siparis.musteri_telefon}
                                                </div>
                                                <div class="bilgi-satir">
                                                    <strong>E-posta:</strong> ${siparis.musteri_email}
                                                </div>
                                                <div class="siparis-no">
                                                    Sipariş No: #${siparis.siparis_kodu}
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="bilgi-blogu">
                                                <div class="baslik">TESLİMAT BİLGİLERİ</div>
                                                <div class="bilgi-satir">
                                                    <strong>Alıcı:</strong> ${siparis.alici_ad_soyad || '-'}
                                                </div>
                                                <div class="bilgi-satir">
                                                    <strong>Telefon:</strong> ${siparis.teslimat_telefon}
                                                </div>
                                                <div class="adres-detay">${siparis.teslimat_adresi}</div>
                                                <div class="teslimat-notu">
                                                    <strong>Not:</strong> ${siparis.teslimat_notu || '-'}
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="bilgi-blogu">
                                                <div class="baslik">TESLİMAT DETAYLARI</div>
                                                <div class="bilgi-satir">
                                                    <strong>Bölge:</strong> ${siparis.teslimat_il || '-'} / ${siparis.teslimat_ilce || '-'} / ${siparis.teslimat_semt_adi || '-'}
                                                </div>
                                                <div class="bilgi-satir">
                                                    <strong>Teslimat Ücreti:</strong> ${siparis.teslimat_ucreti ? '₺' + formatPara(siparis.teslimat_ucreti) : '-'}
                                                </div>
                                                <div class="bilgi-satir">
                                                    <strong>Teslimat Tarihi:</strong> ${siparis.teslimat_tarih ? new Date(siparis.teslimat_tarih).toLocaleDateString('tr-TR') : '-'}
                                                </div>
                                                <div class="bilgi-satir">
                                                    <strong>Teslimat Saati:</strong> ${siparis.teslimat_saat || '-'}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-9">
                                            <div class="urun-baslik">ÜRÜN BİLGİLERİ</div>
                                            ${siparis.urunler.map(urun => `
                                                <div class="urun-bilgi">
                                                    <div class="urun-resim-container">
                                                        <img src="../${urun.resim_url || 'img/no-image.jpg'}" alt="${urun.urun_adi}">
                                                    </div>
                                                    <div class="urun-detay">
                                                        <div class="urun-adi">${urun.urun_adi} (${urun.urun_kodu})</div>
                                                        <div class="urun-adet">
                                                            Adet: ${urun.adet} | 
                                                            Birim Fiyat: ₺${formatPara(urun.birim_fiyat)} | 
                                                            Toplam: ₺${formatPara(urun.birim_fiyat * urun.adet)}
                                                        </div>
                                                    </div>
                                                </div>
                                            `).join('')}
                                            ${siparis.ozel_alanlar && siparis.ozel_alanlar.length > 0 ? `
                                                <div class="bilgi-blogu mt-3">
                                                    <div class="baslik">ÖZEL ALAN BİLGİLERİ</div>
                                                    <div class="ozel-alan-icerik">
                                                        ${siparis.ozel_alanlar.map(alan => {
                                                            if(alan.alan_degeri.includes('.png') || alan.alan_degeri.includes('.jpg') || alan.alan_degeri.includes('.jpeg')) {
                                                                return `
                                                                    <div class="mb-1">
                                                                        <strong>${alan.alan_adi}:</strong>
                                                                        <img src="<?php echo $domain; ?>/${alan.alan_degeri}" alt="${alan.alan_adi}" style="max-width: 150px; max-height: 150px; width: auto; height: auto; object-fit: contain; border-radius: 5px; margin: 5px 0;">
                                                                    </div>`;
                                                            } else {
                                                                return `
                                                                    <div class="mb-1">
                                                                        <strong>${alan.alan_adi}:</strong> ${alan.alan_degeri}
                                                                    </div>`;
                                                            }
                                                        }).join('')}
                                                    </div>
                                                </div>
                                            ` : ''}
                                        </div>
                                        <div class="col-3">
                                            <div style="text-align: center;">
                                                <img src="qr/${siparis.siparis_kodu}.png" style="width: 120px; height: 120px; margin: 10px auto;">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            `;
                        }
                    });

                    // Özel alanları hazırla
                    let ozelAlanlarHTML = '';
                    if ($('#ozelAlanlarDiv').is(':visible')) {
                        ozelAlanlarHTML = `
                            <div class="row">
                                <div class="col-12">
                                    <div class="bilgi-blogu">
                                        <div class="baslik">ÖZEL ALAN BİLGİLERİ</div>
                                        <div class="ozel-alan-icerik">
                                            ${$('#ozelAlanlar').html()}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        `;
                    }

                    const printWindow = window.open('', '_blank');
                    printWindow.document.write(`
                        <html>
                            <head>
                                <title>Teslimat Adresleri ve Ürün Bilgileri</title>
                                <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
                                <style>
                                    body { 
                                        font-family: Arial, sans-serif;
                                        padding: 20px;
                                        font-size: 12px;
                                    }
                                    .siparis-grup {
                                        margin-bottom: 30px;
                                        page-break-after: always;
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
                                        width: 100px;
                                        margin-right: 15px;
                                    }
                                    .urun-resim-container img {
                                        width: 100px;
                                        height: 100px;
                                        object-fit: cover;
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
                                    .siparis-toplam {
                                        margin-top: 20px;
                                        padding: 15px;
                                        border-top: 2px dashed #ddd;
                                        text-align: right;
                                    }
                                    .toplam-tutar, .teslimat-tutar {
                                        font-size: 13px;
                                        margin-bottom: 5px;
                                        color: #666;
                                    }
                                    .genel-toplam {
                                        font-size: 16px;
                                        font-weight: bold;
                                        color: purple;
                                        margin-top: 10px;
                                        padding-top: 10px;
                                        border-top: 1px solid #ddd;
                                    }
                                    .ozel-alan-icerik {
                                        font-size: 11px;
                                        line-height: 1.4;
                                        margin-top: 5px;
                                    }
                                    .ozel-alan-icerik strong {
                                        color: #333;
                                        margin-right: 5px;
                                    }
                                    .ozel-alan-icerik .mb-1 {
                                        margin-bottom: 5px !important;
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
                                        .siparis-grup {
                                            page-break-after: always;
                                        }
                                    }
                                </style>
                            </head>
                            <body>
                                <div class="container-fluid">
                                    ${yazdirIcerik}
                                    ${ozelAlanlarHTML}
                                </div>
                            </body>
                        </html>
                    `);
                    
                    printWindow.document.close();
                    printWindow.focus();
                    setTimeout(() => {
                        printWindow.print();
                        printWindow.close();
                    }, 500);
                } else {
                    Swal.fire('Hata!', response.message || 'Sipariş detayları alınamadı', 'error');
                }
            })
            .fail(function() {
                Swal.fire('Hata!', 'Sipariş detayları alınırken bir hata oluştu', 'error');
            });
        }

        // Sipariş detaylarını getir
        function siparisDetay(siparisKodu) {
            $.get('siparisler.php', {
                action: 'getSiparisDetay',
                siparis_kodu: siparisKodu
            })
            .done(function(response) {
                if(response.success) {
                    const siparis = response.siparis;
                    const urunler = response.urunler;

                    // Modal başlığını güncelle
                    $('#siparisNo').text(siparis.siparis_kodu);
                    
                    // QR kodu güncelle - Hem modal hem de yazdırma alanı için
                    const qrImageUrl = `qr/${siparis.siparis_kodu}.png`;
                    $('.qr-kod').attr('src', qrImageUrl);
                    
                    // Yazdırma alanındaki QR kodu güncelle
                    $('.yazdirma-qr-kod').html(`
                        <div style="text-align: center;">
                            <img src="${qrImageUrl}" style="width: 120px; height: 120px; margin: 10px auto;">
                        </div>
                    `);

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
                    if(response.ozel_alanlar && response.ozel_alanlar.length > 0) {
                        let ozelAlanHTML = '';
                        response.ozel_alanlar.forEach(function(alan) {
                            if(alan.alan_degeri.includes('.png') || alan.alan_degeri.includes('.jpg') || alan.alan_degeri.includes('.jpeg')) {
                                ozelAlanHTML += `<div class="mb-1"><strong>${alan.alan_adi}:</strong> <a href="javascript:void(0)" class="resim-link" data-resim="/${alan.alan_degeri}">Resmi Görüntüle</a></div>`;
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
                    $('#teslimatTarihi').text(urunler[0].teslimat_tarih ? new Date(urunler[0].teslimat_tarih).toLocaleDateString('tr-TR') : '-');
                    $('#teslimatSaati').text(urunler[0].teslimat_saat || '-');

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

                    // Özel alanları yazdırma alanına ekle
                    let yazdirOzelAlanlarHTML = '';
                    if(response.ozel_alanlar && response.ozel_alanlar.length > 0) {
                        yazdirOzelAlanlarHTML = `
                            <div class="bilgi-blogu">
                                <div class="baslik">ÖZEL ALAN BİLGİLERİ</div>
                                <div class="ozel-alan-icerik">
                                    ${response.ozel_alanlar.map(alan => {
                                        if(alan.alan_degeri.includes('.png') || alan.alan_degeri.includes('.jpg') || alan.alan_degeri.includes('.jpeg')) {
                                            return `
                                                <div class="ozel-alan-satir">
                                                    <strong>${alan.alan_adi}:</strong>
                                                    <img src="/${alan.alan_degeri}" alt="${alan.alan_adi}">
                                                </div>`;
                                        } else {
                                            return `
                                                <div class="ozel-alan-satir">
                                                    <strong>${alan.alan_adi}:</strong> ${alan.alan_degeri}
                                                </div>`;
                                        }
                                    }).join('')}
                                </div>
                            </div>
                        `;
                    }
                    $('#yazdirOzelAlanlar').html(yazdirOzelAlanlarHTML);
                    
                    // Ürünler tablosunu doldur
                    let urunlerHTML = '';
                    urunler.forEach(function(urun) {
                        urunlerHTML += `
                            <tr>
                                <td>${urun.urun_adi} (${urun.urun_kodu})</td>
                                <td><img src="../${urun.resim_url || 'img/no-image.jpg'}" alt="${urun.urun_adi}" class="urun-resim" style="width: 50px; height: 50px; object-fit: cover; border-radius: 5px;"></td>
                                <td>${urun.adet}</td>
                                <td>₺${formatPara(urun.birim_fiyat)}</td>
                                <td>₺${formatPara(urun.toplam_fiyat)}</td>
                            </tr>
                        `;
                    });
                    $('#urunlerTablosu').html(urunlerHTML);

                    // Durum seçimini güncelle
                    $('#yeniDurum').val(siparis.siparis_durumu);

                    // QR kod kontrolü
                    $.get(qrImageUrl)
                        .done(function() {
                            $('.qr-kod, .yazdirma-qr-kod').show();
                        })
                        .fail(function() {
                            $('.qr-kod, .yazdirma-qr-kod').hide();
                        });
                    
                    // Modalı göster
                    $('#siparisDetayModal').modal('show');
                } else {
                    Swal.fire('Hata!', response.message || 'Sipariş detayları alınamadı', 'error');
                }
            })
            .fail(function() {
                Swal.fire('Hata!', 'Sipariş detayları alınırken bir hata oluştu', 'error');
            });
        }

        // Durum güncelleme
        $(document).ready(function() {
            // Durum güncelleme butonuna tıklandığında
            $('#durumGuncelle').on('click', function() {
                $('#durumGuncellemeModal').modal('show');
            });

            // Durum kaydet butonuna tıklandığında
            $('#durumKaydet').on('click', function() {
                const yeniDurum = $('#yeniDurum').val();
                const siparisKodu = $('#siparisNo').text();
                const bildirimGonder = $('#bildirimGonder').is(':checked');
                
                if(!yeniDurum) {
                    Swal.fire({
                        title: 'Uyarı!',
                        text: 'Lütfen bir durum seçin',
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
                        $.ajax({
                            url: 'siparisler.php',
                            type: 'POST',
                            data: {
                                action: 'updateSiparisDurumu',
                                siparis_kodu: siparisKodu,
                                yeni_durum: yeniDurum,
                                bildirim_gonder: bildirimGonder,
                                csrf_token: $('input[name="csrf_token"]').val()
                            },
                            success: function(response) {
                                if(response.success) {
                                    Swal.fire({
                                        title: 'Başarılı!',
                                        text: response.message,
                                        icon: 'success',
                                        confirmButtonText: 'Tamam'
                                    }).then(() => {
                                        location.reload();
                                    });
                                } else {
                                    Swal.fire({
                                        title: 'Hata!',
                                        text: response.message,
                                        icon: 'error',
                                        confirmButtonText: 'Tamam'
                                    });
                                }
                            },
                            error: function() {
                                Swal.fire({
                                    title: 'Hata!',
                                    text: 'Bir hata oluştu, lütfen tekrar deneyin.',
                                    icon: 'error',
                                    confirmButtonText: 'Tamam'
                                });
                            }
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

                    const siparisKodu = $('#siparisNo').text();
                    const qrImageUrl = `qr/${siparisKodu}.png`;
                    $('#yazdirmaQrKod').attr('src', qrImageUrl);
                    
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
                $('#yazdirUrunBilgileri').html(urunBilgileriHTML);

                const printWindow = window.open('', '_blank');
                const yazdirIcerik = $('#yazdirAlani').html();
                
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
                                    width: 100px;
                                    margin-right: 15px;
                                }
                                .urun-resim-container img {
                                    width: 100px;
                                    height: 100px;
                                    object-fit: cover;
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
                                .siparis-toplam {
                                    margin-top: 20px;
                                    padding: 15px;
                                    border-top: 2px dashed #ddd;
                                    text-align: right;
                                }
                                .toplam-tutar, .teslimat-tutar {
                                    font-size: 13px;
                                    margin-bottom: 5px;
                                    color: #666;
                                }
                                .genel-toplam {
                                    font-size: 16px;
                                    font-weight: bold;
                                    color: purple;
                                    margin-top: 10px;
                                    padding-top: 10px;
                                    border-top: 1px solid #ddd;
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
                                }
                            </style>
                        </head>
                        <body>
                            <div class="container-fluid">
                                ${yazdirIcerik}
                            </div>
                        </body>
                    </html>
                `);
                
                printWindow.document.close();
                printWindow.focus();
                printWindow.print();
                printWindow.close();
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
        });

        // Sipariş silme fonksiyonu
        function siparisSil(siparisKodu) {
            Swal.fire({
                title: 'Emin misiniz?',
                text: siparisKodu + ' numaralı siparişi silmek istediğinize emin misiniz? Bu işlem geri alınamaz!',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Evet, Sil',
                cancelButtonText: 'İptal',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    const formData = new FormData();
                    formData.append('siparis_kodu', siparisKodu);
                    formData.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
                    
                    fetch('ajax/siparis-sil.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                title: 'Başarılı!',
                                text: data.message,
                                icon: 'success',
                                timer: 2000,
                                showConfirmButton: false
                            }).then(() => {
                                listeSiparisleri();
                            });
                        } else {
                            Swal.fire({
                                title: 'Hata!',
                                text: data.message,
                                icon: 'error'
                            });
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        Swal.fire({
                            title: 'Hata!',
                            text: 'Bir hata oluştu.',
                            icon: 'error'
                        });
                    });
                }
            });
        }

        // Toplu silme fonksiyonu
        function topluSil() {
            const seciliSiparisler = $('.siparis-check:checked').map(function() {
                return $(this).val();
            }).get();

            if (seciliSiparisler.length === 0) {
                Swal.fire('Uyarı!', 'Lütfen silinecek siparişleri seçin.', 'warning');
                return;
            }

            Swal.fire({
                title: 'Emin misiniz?',
                text: seciliSiparisler.length + ' adet siparişi silmek istediğinize emin misiniz? Bu işlem geri alınamaz!',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Evet, Sil',
                cancelButtonText: 'İptal',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    const formData = new FormData();
                    formData.append('siparis_kodlari', JSON.stringify(seciliSiparisler));
                    formData.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
                    
                    fetch('ajax/siparis-sil.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                title: 'Başarılı!',
                                text: data.message,
                                icon: 'success',
                                timer: 2000,
                                showConfirmButton: false
                            }).then(() => {
                                $('.select-all').prop('checked', false);
                                listeSiparisleri();
                            });
                        } else {
                            Swal.fire({
                                title: 'Hata!',
                                text: data.message,
                                icon: 'error'
                            });
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        Swal.fire({
                            title: 'Hata!',
                            text: 'Bir hata oluştu.',
                            icon: 'error'
                        });
                    });
                }
            });
        }

        // Ödeme durumu metnini belirle
        function getOdemeText(durum) {
            switch(durum) {
                case 'beklemede': return 'Beklemede';
                case 'onaylandı': return 'Onaylandı';
                case 'iptal_edildi': return 'İptal Edildi';
                default: return 'Bilinmiyor';
            }
        }

        // Toplu durum güncelleme fonksiyonu
        function topluDurumGuncelle() {
            const seciliSiparisler = $('.siparis-check:checked').map(function() {
                return $(this).val();
            }).get();

            if (seciliSiparisler.length === 0) {
                Swal.fire('Uyarı!', 'Lütfen durumu güncellenecek siparişleri seçin.', 'warning');
                return;
            }

            $('#topluDurumGuncellemeModal').modal('show');
        }

        // Toplu durum güncelleme kaydet butonu tıklandığında
        $(document).ready(function() {
            $('#topluDurumKaydet').on('click', function() {
                const yeniDurum = $('#topluYeniDurum').val();
                const seciliSiparisler = $('.siparis-check:checked').map(function() {
                    return $(this).val();
                }).get();
                
                if(!yeniDurum) {
                    Swal.fire('Uyarı!', 'Lütfen bir durum seçin', 'warning');
                    return;
                }

                Swal.fire({
                    title: 'Onay',
                    text: seciliSiparisler.length + ' adet siparişin durumunu güncellemek istediğinize emin misiniz?',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Evet, Güncelle',
                    cancelButtonText: 'İptal'
                }).then((result) => {
                    if (result.isConfirmed) {
                        const formData = new FormData();
                        formData.append('siparis_kodlari', JSON.stringify(seciliSiparisler));
                        formData.append('yeni_durum', yeniDurum);
                        formData.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
                        
                        fetch('ajax/toplu-durum-guncelle.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                $('#topluDurumGuncellemeModal').modal('hide');
                                Swal.fire({
                                    title: 'Başarılı!',
                                    text: data.message,
                                    icon: 'success',
                                    timer: 2000,
                                    showConfirmButton: false
                                }).then(() => {
                                    $('.select-all').prop('checked', false);
                                    listeSiparisleri();
                                });
                            } else {
                                Swal.fire({
                                    title: 'Hata!',
                                    text: data.message,
                                    icon: 'error'
                                });
                            }
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            Swal.fire({
                                title: 'Hata!',
                                text: 'Bir hata oluştu.',
                                icon: 'error'
                            });
                        });
                    }
                });
            });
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

        // Yazdır butonuna tıklandığında
        $('#kartNotuYazdir').on('click', function() {
            const teslimatNotu = $('#teslimatNotu').html();
            const siparisNo = $('#siparisNo').text();
            const domain = window.location.origin;
            const firmaLogo = '<?php echo $ayarlar["firma_logo"]; ?>';
            
            const printWindow = window.open('', '_blank');
            
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                    <head>
                        <meta charset="UTF-8">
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
                                <img src="${domain}/uploads/${firmaLogo}" alt="Logo" class="logo" onerror="this.style.display='none'">
                            </div>
                        </div>
                    </body>
                </html>
            `);
            
            printWindow.document.close();
            
            setTimeout(() => {
                printWindow.focus();
                printWindow.print();
                setTimeout(() => {
                    printWindow.close();
                }, 250);
            }, 500);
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

        // Kart notu yazdırma fonksiyonunu güncelle
        function topluKartNotuYazdir() {
            // Seçili sipariş kodlarını al ve benzersiz yap
            const seciliSiparisler = [...new Set($('.siparis-check:checked').map(function() {
                return $(this).val();
            }).get())];

            if (seciliSiparisler.length === 0) {
                Swal.fire('Uyarı!', 'Lütfen kart notu yazdırılacak siparişleri seçin.', 'warning');
                return;
            }

            const domain = window.location.origin;
            const firmaLogo = '<?php echo $ayarlar["firma_logo"]; ?>';

            $.get('siparisler.php', {
                action: 'getSelectedOrders',
                siparis_kodlari: seciliSiparisler.join(',')
            })
            .done(function(response) {
                if(response.success && response.siparisler && response.siparisler.length > 0) {
                    // Siparişleri sipariş koduna göre benzersiz hale getir
                    const benzersizSiparisler = Array.from(
                        new Map(response.siparisler.map(item => [item.siparis_kodu, item])).values()
                    );
                    
                    const printWindow = window.open('', '_blank');
                    let sayfalar = '';
                    
                    // Siparişleri 8'li gruplara böl
                    for(let i = 0; i < benzersizSiparisler.length; i += 8) {
                        const sayfaSiparisleri = benzersizSiparisler.slice(i, i + 8);
                        let kartNotlariHTML = '';
                        
                        // Her sayfa için 8 kart alanı oluştur
                        for(let j = 0; j < 8; j++) {
                            const siparis = sayfaSiparisleri[j];
                            if(siparis) {
                                kartNotlariHTML += `
                                    <div class="kart-container">
                                        <div class="kart-icerik">
                                            ${siparis.teslimat_notu || 'Kart notu bulunmamaktadır.'}
                                        </div>
                                        <div class="kart-no">
                                            #${siparis.siparis_kodu}
                                        </div>
                                        <img src="${domain}/uploads/${firmaLogo}" alt="Logo" class="logo" onerror="this.style.display='none'">
                                    </div>
                                `;
                            } else {
                                // Boş kart alanı
                                kartNotlariHTML += '<div class="kart-container empty"></div>';
                            }
                        }
                        
                        sayfalar += `<div class="sayfa">${kartNotlariHTML}</div>`;
                    }

                    // Yazdırma penceresinin içeriğini oluştur
                    printWindow.document.write(`
                        <!DOCTYPE html>
                        <html>
                            <head>
                                <meta charset="UTF-8">
                                <title>Kart Notları</title>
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
                                    .kart-container.empty {
                                        visibility: hidden;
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
                                        .empty {
                                            visibility: hidden;
                                        }
                                    }
                                </style>
                            </head>
                            <body>
                                ${sayfalar}
                            </body>
                        </html>
                    `);
                    
                    printWindow.document.close();
                    
                    setTimeout(() => {
                        printWindow.focus();
                        printWindow.print();
                        setTimeout(() => {
                            printWindow.close();
                        }, 250);
                    }, 1000);
                } else {
                    Swal.fire('Hata!', 'Sipariş detayları alınamadı veya siparişler boş', 'error');
                }
            })
            .fail(function(jqXHR, textStatus, errorThrown) {
                console.error('Ajax hatası:', textStatus, errorThrown);
                Swal.fire('Hata!', 'Sipariş detayları alınırken bir hata oluştu', 'error');
            });
        }

        function topluFisYazdir() {
            const seciliSiparisler = [...new Set($('.siparis-check:checked').map(function() {
                return $(this).val();
            }).get())];

            if (seciliSiparisler.length === 0) {
                Swal.fire('Uyarı!', 'Lütfen fiş yazdırılacak siparişleri seçin.', 'warning');
                return;
            }

            $.get('siparisler.php', {
                action: 'getSelectedOrders',
                siparis_kodlari: seciliSiparisler.join(',')
            })
            .done(function(response) {
                if(response.success && response.siparisler && response.siparisler.length > 0) {
                    const benzersizSiparisler = Array.from(
                        new Map(response.siparisler.map(item => [item.siparis_kodu, item])).values()
                    );
                    
                    const printWindow = window.open('', '_blank');
                    let sayfalar = '';
                    
                    for(let i = 0; i < benzersizSiparisler.length; i += 3) {
                        const sayfaSiparisleri = benzersizSiparisler.slice(i, i + 3);
                        let siparislerHTML = '';
                        
                        sayfaSiparisleri.forEach(siparis => {
                            siparislerHTML += `
                                <div class="order">
                                    <div class="message">
                                        <div class="inner">
                                            <h3>${siparis.teslimat_notu || ''}</h3>
                                        </div>
                                    </div>
                                    <div class="details">
                                        <div class="inner">
                                            <div class="content-area">
                                                <div class="images">
                                                    ${siparis.urunler.map(urun => `
                                                        <img src="../${urun.resim_url || 'img/no-image.jpg'}" alt="${urun.urun_adi}" width="50">
                                                    `).join('')}
                                                </div>
                                                <div class="titles">
                                                    ${siparis.urunler.map(urun => urun.urun_adi).join(', ')}
                                                </div>
                                                <ul class="information">
                                                    <li>
                                                        <strong>Teslimat Tarihi: </strong>${new Date(siparis.teslimat_tarih).toLocaleDateString('tr-TR')}
                                                        <strong>Sipariş No: </strong><span>${siparis.siparis_kodu}</span>
                                                    </li>
                                                    <li>
                                                        <strong>Teslimat Saati: </strong>${siparis.teslimat_saat || '-'}
                                                    </li>
                                                    <li><strong>Alıcının Adı Soyadı: </strong>${siparis.alici_ad_soyad || '-'}</li>
                                                    <li><strong>Alıcının Telefonu: </strong>${siparis.teslimat_telefon || '-'}</li>
                                                    <li><strong>Alıcının Adresi: </strong>${siparis.teslimat_adresi || '-'}</li>
                                                    <li><strong>Gönderilen Yer: </strong>${siparis.teslimat_il || '-'} / ${siparis.teslimat_ilce || '-'}</li>
                                                </ul>
                                            </div>
                                            <div class="qr-code">
                                                <img src="qr/${siparis.siparis_kodu}.png" alt="QR Kod">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            `;
                        });
                        
                        sayfalar += `<div class="page">${siparislerHTML}</div>`;
                    }

                    printWindow.document.write(`
                        <!DOCTYPE html>
                        <html>
                        <head>
                            <meta charset="utf-8">
                            <title>Siparişler</title>
                            <style>
                                body {
                                    margin: 0;
                                    padding: 0;
                                    background-color: #f5f5f5;
                                    font-family: Arial, sans-serif;
                                    font-size: 12px;
                                }
                                
                                .page {
                                    width: 210mm;
                                    min-height: 297mm;
                                    padding: 20px;
                                    margin: 1cm auto;
                                    border: 1px solid #D3D3D3;
                                    border-radius: 5px;
                                    background: white;
                                    box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
                                }
                                
                                .order {
                                    height: 91mm;
                                    margin-bottom: 20px;
                                    border-bottom: 1px dashed #eee;
                                }
                                
                                .message {
                                    float: left;
                                    width: 81mm;
                                    height: 62mm;
                                    position: relative;
                                }
                                
                                .message .inner {
                                    position: absolute;
                                    bottom: 12mm;
                                    left: 0;
                                    width: 100%;
                                    text-align: center;
                                    padding: 0 15px;
                                }
                                
                                .message .inner h3 {
                                    font: 400 14px/20px Arial;
                                    margin: 0;
                                    color: #333;
                                }
                                
                                .message .inner h2 {
                                    font: 700 16px/24px Arial;
                                    margin: 5px 0 0;
                                    color: #000;
                                }
                                
                                .details {
                                    float: right;
                                    width: 118mm;
                                    height: 81mm;
                                    padding: 15px;
                                    border-left: 1px dashed #eee;
                                    display: flex;
                                    position: relative;
                                }
                                
                                .details .inner {
                                    width: 100%;
                                    display: flex;
                                    justify-content: space-between;
                                }
                                
                                .details .content-area {
                                    flex: 1;
                                    padding-right: 20px;
                                }
                                
                                .qr-code {
                                    width: 65px;
                                    height: 65px;
                                    display: flex;
                                    justify-content: center;
                                    align-items: center;
                                    margin-top: 15px;
                                }
                                
                                .qr-code img {
                                    max-width: 100%;
                                    max-height: 100%;
                                    width: auto;
                                    height: auto;
                                }
                                
                                .details .titles {
                                    font-weight: bold;
                                    margin-bottom: 10px;
                                    color: #333;
                                }
                                
                                .details ul.information {
                                    margin: 15px 0 0;
                                    padding: 0;
                                    list-style: none;
                                }
                                
                                .details ul.information li {
                                    margin: 8px 0;
                                    font-size: 12px;
                                    line-height: 1.4;
                                }
                                
                                .details ul.information li strong {
                                    color: #444;
                                }
                                
                                .details .signature {
                                    position: absolute;
                                    right: 20px;
                                    bottom: 20px;
                                    border-top: 1px solid #ddd;
                                    padding-top: 5px;
                                    font-size: 11px;
                                    color: #666;
                                }
                                
                                @media print {
                                    body {
                                        background: none;
                                    }
                                    
                                    .page {
                                        margin: 0;
                                        border: none;
                                        box-shadow: none;
                                        page-break-after: always;
                                    }

                                    .order {
                                        page-break-inside: avoid;
                                    }
                                }
                            </style>
                        </head>
                        <body>
                            ${sayfalar}
                        </body>
                        </html>
                    `);
                    
                    printWindow.document.close();
                    
                    setTimeout(() => {
                        printWindow.focus();
                        printWindow.print();
                        setTimeout(() => {
                            printWindow.close();
                        }, 250);
                    }, 1000);
                } else {
                    Swal.fire('Hata!', 'Sipariş detayları alınamadı veya siparişler boş', 'error');
                }
            })
            .fail(function(jqXHR, textStatus, errorThrown) {
                console.error('Ajax hatası:', textStatus, errorThrown);
                Swal.fire('Hata!', 'Sipariş detayları alınırken bir hata oluştu', 'error');
            });
        }
    </script>
    <script src="js/main.js"></script>
</body>
</html>
