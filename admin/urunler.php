<?php
session_start();
require_once 'includes/db.php';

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
        header("Location: urunler.php?hata=csrf");
        exit;
    }
}

// Teslimat Saatlerini Getir
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['islem']) && $_GET['islem'] === 'teslimat_saatleri_getir') {
    try {
        $sql = "SELECT * FROM teslimat_saatleri ORDER BY baslangic_saat";
        $stmt = $db->query($sql);
        $saatler = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'saatler' => $saatler]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Teslimat saatleri alınırken bir hata oluştu']);
    }
    exit;
}

// Teslimat Saati Ekle/Güncelle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'teslimat_saati_ekle') {
    try {
        if (isset($_POST['id'])) {
            // Güncelleme
            $sql = "UPDATE teslimat_saatleri SET baslangic_saat = ?, bitis_saat = ? WHERE id = ?";
            $stmt = $db->prepare($sql);
            $stmt->execute([$_POST['baslangic_saat'], $_POST['bitis_saat'], $_POST['id']]);
            
            echo json_encode([
                'success' => true,
                'message' => 'Teslimat saati güncellendi',
                'id' => $_POST['id']
            ]);
        } else {
            // Yeni ekle
            $sql = "INSERT INTO teslimat_saatleri (baslangic_saat, bitis_saat) VALUES (?, ?)";
            $stmt = $db->prepare($sql);
            $stmt->execute([$_POST['baslangic_saat'], $_POST['bitis_saat']]);
            
            echo json_encode([
                'success' => true,
                'message' => 'Teslimat saati eklendi',
                'id' => $db->lastInsertId()
            ]);
        }
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'İşlem sırasında bir hata oluştu']);
    }
    exit;
}

// Teslimat Saati Sil
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'teslimat_saati_sil') {
    try {
        $sql = "DELETE FROM teslimat_saatleri WHERE id = ?";
        $stmt = $db->prepare($sql);
        $stmt->execute([$_POST['id']]);
        
        echo json_encode(['success' => true, 'message' => 'Teslimat saati silindi']);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Silme işlemi sırasında bir hata oluştu']);
    }
    exit;
}

// Kategorileri getir (select için)
$kategoriler_query = "SELECT kategori_id, kategori_adi FROM kategoriler WHERE durum = 1 AND kategori_id != 20";
$stmt = $db->prepare($kategoriler_query);
$stmt->execute();
$kategoriler = $stmt->fetchAll();

// Ürünleri Listeleme
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$where = "WHERE u.urun_kodu LIKE 'CK%' AND u.urun_kodu NOT LIKE 'EK%'";
$params = [];

// Arama filtresi
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search = $_GET['search'];
    $where .= " AND (u.urun_kodu LIKE :search OR u.urun_adi LIKE :search)";
    $params['search'] = "%{$search}%";
}

// Kategori filtresi
if (isset($_GET['kategori']) && !empty($_GET['kategori'])) {
    $where .= " AND uk.kategori_id = :kategori_id";
    $params['kategori_id'] = $_GET['kategori'];
}

// Stok filtresi
if (isset($_GET['stok']) && !empty($_GET['stok'])) {
    switch($_GET['stok']) {
        case 'var':
            $where .= " AND u.stok_miktari > 0";
            break;
        case 'az':
            $where .= " AND u.stok_miktari > 0 AND u.stok_miktari <= 5"; // Düzeltildi
            break;
        case 'yok':
            $where .= " AND u.stok_miktari = 0";
            break;
    }
}

// Toplam ürün sayısı
$count_query = "SELECT COUNT(DISTINCT u.urun_id) 
                FROM urunler u 
                LEFT JOIN urun_kategoriler uk ON u.urun_id = uk.urun_id 
                LEFT JOIN kategoriler k ON uk.kategori_id = k.kategori_id 
                $where";
$stmt = $db->prepare($count_query);
$stmt->execute($params);
$total_items = $stmt->fetchColumn();
$total_pages = ceil($total_items / $limit);

// Ürünleri getir
$urunler_query = "SELECT u.*, GROUP_CONCAT(DISTINCT k.kategori_adi SEPARATOR ', ') as kategori_adlari 
                  FROM urunler u 
                  LEFT JOIN urun_kategoriler uk ON u.urun_id = uk.urun_id 
                  LEFT JOIN kategoriler k ON uk.kategori_id = k.kategori_id 
                  $where 
                  GROUP BY u.urun_id
                  ORDER BY u.urun_id DESC 
                  LIMIT :limit OFFSET :offset";
$stmt = $db->prepare($urunler_query);
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
foreach($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$urunler = $stmt->fetchAll();

// Ürün Ekleme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'ekle') {
    $urun_adi = $_POST['urunAdi'];
    $kategoriler = $_POST['kategori'];  // Artık bir dizi
    $fiyat = $_POST['fiyat'];
    $indirimli_fiyat = !empty($_POST['indirimliFiyat']) ? $_POST['indirimliFiyat'] : null;
    $stok = $_POST['stok'];
    $durum = $_POST['durum'];
    $aciklama = $_POST['aciklama'];
    $vitrin_durumu = isset($_POST['vitrinDurumu']) && $_POST['vitrinDurumu'] == '1' ? 1 : 0;
    $vitrin_sirasi = !empty($_POST['vitrinSira']) ? $_POST['vitrinSira'] : null;
    $vitrin_bitis = !empty($_POST['vitrinSuresi']) ? $_POST['vitrinSuresi'] : null;

    try {
        // Eğer açıklama boşsa, Gemini ile açıklama üret
        if (empty(trim($aciklama))) {
            require_once 'includes/gemini.php';
            try {
                $aciklama = generateProductDescription($urun_adi);
            } catch (Exception $e) {
                // Gemini API hatası durumunda varsayılan bir açıklama kullan
                $aciklama = "Özenle seçilmiş, taze ve kaliteli çiçeklerimizden oluşan bu özel aranjman, sevdiklerinize unutulmaz anlar yaşatacak.";
                error_log("Gemini API Hatası: " . $e->getMessage());
            }
        }

        // Ürün kodu oluştur (örnek: CK001)
        $kod_query = "SELECT MAX(CAST(SUBSTRING(urun_kodu, 3) AS UNSIGNED)) as son_kod FROM urunler WHERE urun_kodu LIKE 'CK%'";
        $stmt = $db->query($kod_query);
        $son_kod = $stmt->fetch()['son_kod'];
        $yeni_kod = 'CK' . str_pad(($son_kod + 1), 3, '0', STR_PAD_LEFT);

        // Varsayılan resim URL'si
        $resim_url = 'img/default.jpg';

        $sql = "INSERT INTO urunler (urun_kodu, urun_adi, fiyat, indirimli_fiyat, stok_miktari, aciklama, vitrin_durumu, vitrin_sirasi, vitrin_bitis_tarihi, durum, resim_url) 
                VALUES (:urun_kodu, :urun_adi, :fiyat, :indirimli_fiyat, :stok, :aciklama, :vitrin_durumu, :vitrin_sirasi, :vitrin_bitis, :durum, :resim_url)";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            'urun_kodu' => $yeni_kod,
            'urun_adi' => $urun_adi,
            'fiyat' => $fiyat,
            'indirimli_fiyat' => $indirimli_fiyat,
            'stok' => $stok,
            'aciklama' => $aciklama,
            'vitrin_durumu' => $vitrin_durumu,
            'vitrin_sirasi' => $vitrin_sirasi,
            'vitrin_bitis' => $vitrin_bitis,
            'durum' => $durum,
            'resim_url' => $resim_url
        ]);

        $urun_id = $db->lastInsertId();

        // Özel alanları kaydet
        if (isset($_POST['ozel_alan_adi']) && is_array($_POST['ozel_alan_adi'])) {
            $ozel_alan_sql = "INSERT INTO urun_ozel_alanlar (urun_id, alan_adi, alan_tipi, secenekler) VALUES (?, ?, ?, ?)";
            $stmt = $db->prepare($ozel_alan_sql);
            
            foreach ($_POST['ozel_alan_adi'] as $key => $alan_adi) {
                if (!empty($alan_adi)) {
                    $alan_tipi = $_POST['ozel_alan_tipi'][$key];
                    $secenekler = ($alan_tipi == 'select' && isset($_POST['ozel_alan_secenekler'][$key])) ? $_POST['ozel_alan_secenekler'][$key] : null;
                    $stmt->execute([$urun_id, $alan_adi, $alan_tipi, $secenekler]);
                }
            }
        }

        // Resim yükleme işlemi - ürün ID'si oluşturulduktan sonra
        if (isset($_FILES['anaGorsel']) && $_FILES['anaGorsel']['error'] === 0) {
            $yuklenen_resim = resimYukle($_FILES['anaGorsel'], $urun_id, true);
            if ($yuklenen_resim) {
                $db->prepare("UPDATE urunler SET resim_url = ? WHERE urun_id = ?")->execute([$yuklenen_resim, $urun_id]);
            }
        }

        // Kategorileri ekle
        foreach ($kategoriler as $kategori_id) {
            $db->prepare("INSERT INTO urun_kategoriler (urun_id, kategori_id) VALUES (?, ?)")
               ->execute([$urun_id, $kategori_id]);
        }

        // Ek görseller için
        if (isset($_FILES['ekGorseller'])) {
            foreach($_FILES['ekGorseller']['tmp_name'] as $key => $tmp_name) {
                if ($_FILES['ekGorseller']['error'][$key] === 0) {
                    $resim_url = resimYukle([
                        'tmp_name' => $tmp_name,
                        'name' => $_FILES['ekGorseller']['name'][$key],
                        'type' => $_FILES['ekGorseller']['type'][$key]
                    ], $urun_id, false);
                    
                    if ($resim_url) {
                        $db->prepare("INSERT INTO urun_resimleri (urun_id, resim_url, sira) VALUES (?, ?, ?)")
                           ->execute([$urun_id, $resim_url, $key]);
                    }
                }
            }
        }
        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Ürün eklendi: ' . $urun_adi,
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);
        echo json_encode(['success' => true, 'message' => 'Ürün başarıyla eklendi']);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Ürün eklenirken bir hata oluştu: ' . $e->getMessage()]);
    }
    exit;
}

// Ürün Güncelleme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'guncelle') {
    $urun_id = $_POST['urunId'];
    $urun_adi = $_POST['urunAdi'];
    $kategoriler = $_POST['kategori'];  // Artık bir dizi
    $fiyat = $_POST['fiyat'];
    $indirimli_fiyat = !empty($_POST['indirimliFiyat']) ? $_POST['indirimliFiyat'] : null;
    $stok = $_POST['stok'];
    $durum = $_POST['durum'];
    $aciklama = $_POST['aciklama'];
    $vitrin_durumu = isset($_POST['vitrinDurumu']) && $_POST['vitrinDurumu'] == '1' ? 1 : 0;
    $vitrin_sirasi = !empty($_POST['vitrinSira']) ? $_POST['vitrinSira'] : null;
    $vitrin_bitis = !empty($_POST['vitrinSuresi']) ? $_POST['vitrinSuresi'] : null;

    try {
        // Eğer açıklama boşsa, Gemini ile açıklama üret
        if (empty(trim($aciklama))) {
            require_once 'includes/gemini.php';
            try {
                $aciklama = generateProductDescription($urun_adi);
            } catch (Exception $e) {
                // Gemini API hatası durumunda varsayılan bir açıklama kullan
                $aciklama = "Özenle seçilmiş, taze ve kaliteli çiçeklerimizden oluşan bu özel aranjman, sevdiklerinize unutulmaz anlar yaşatacak.";
                error_log("Gemini API Hatası: " . $e->getMessage());
            }
        }

        // Mevcut resim URL'sini kontrol et
        $resim_kontrol = $db->prepare("SELECT resim_url FROM urunler WHERE urun_id = ?");
        $resim_kontrol->execute([$urun_id]);
        $mevcut_resim = $resim_kontrol->fetchColumn();

        // Eğer mevcut resim boşsa veya silinmişse default.jpg kullan
        if (empty($mevcut_resim) || !file_exists("../" . $mevcut_resim)) {
            $mevcut_resim = 'img/default.jpg';
        }

        // Resim güncelleme işlemi
        if (isset($_FILES['anaGorsel']) && $_FILES['anaGorsel']['error'] === 0) {
            $yuklenen_resim = resimYukle($_FILES['anaGorsel'], $urun_id, true);
            if ($yuklenen_resim) {
                $mevcut_resim = $yuklenen_resim;
            }
        }

        $sql = "UPDATE urunler SET 
                urun_adi = :urun_adi,
                fiyat = :fiyat,
                indirimli_fiyat = :indirimli_fiyat,
                stok_miktari = :stok,
                aciklama = :aciklama,
                vitrin_durumu = :vitrin_durumu,
                vitrin_sirasi = :vitrin_sirasi,
                vitrin_bitis_tarihi = :vitrin_bitis,
                durum = :durum,
                resim_url = :resim_url
                WHERE urun_id = :urun_id";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            'urun_adi' => $urun_adi,
            'fiyat' => $fiyat,
            'indirimli_fiyat' => $indirimli_fiyat,
            'stok' => $stok,
            'aciklama' => $aciklama,
            'vitrin_durumu' => $vitrin_durumu,
            'vitrin_sirasi' => $vitrin_sirasi,
            'vitrin_bitis' => $vitrin_bitis,
            'durum' => $durum,
            'resim_url' => $mevcut_resim,
            'urun_id' => $urun_id
        ]);

        // Özel alanları güncelle
        // Önce mevcut özel alanları sil
        $db->prepare("DELETE FROM urun_ozel_alanlar WHERE urun_id = ?")->execute([$urun_id]);
        
        // Yeni özel alanları ekle
        if (isset($_POST['ozel_alan_adi']) && is_array($_POST['ozel_alan_adi'])) {
            $ozel_alan_sql = "INSERT INTO urun_ozel_alanlar (urun_id, alan_adi, alan_tipi, secenekler) VALUES (?, ?, ?, ?)";
            $stmt = $db->prepare($ozel_alan_sql);
            
            foreach ($_POST['ozel_alan_adi'] as $key => $alan_adi) {
                if (!empty($alan_adi)) {
                    $alan_tipi = $_POST['ozel_alan_tipi'][$key];
                    $secenekler = ($alan_tipi == 'select' && isset($_POST['ozel_alan_secenekler'][$key])) ? $_POST['ozel_alan_secenekler'][$key] : null;
                    $stmt->execute([$urun_id, $alan_adi, $alan_tipi, $secenekler]);
                }
            }
        }

        // Kategorileri güncelle
        $db->prepare("DELETE FROM urun_kategoriler WHERE urun_id = ?")->execute([$urun_id]);
        foreach ($kategoriler as $kategori_id) {
            $db->prepare("INSERT INTO urun_kategoriler (urun_id, kategori_id) VALUES (?, ?)")
               ->execute([$urun_id, $kategori_id]);
        }

        // Ek görseller için
        if (isset($_FILES['ekGorseller'])) {
            foreach($_FILES['ekGorseller']['tmp_name'] as $key => $tmp_name) {
                if ($_FILES['ekGorseller']['error'][$key] === 0) {
                    $resim_url = resimYukle([
                        'tmp_name' => $tmp_name,
                        'name' => $_FILES['ekGorseller']['name'][$key],
                        'type' => $_FILES['ekGorseller']['type'][$key]
                    ], $urun_id, false);
                    
                    if ($resim_url) {
                        $db->prepare("INSERT INTO urun_resimleri (urun_id, resim_url, sira) VALUES (?, ?, ?)")
                           ->execute([$urun_id, $resim_url, $key]);
                    }
                }
            }
        }
        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Ürün güncellendi: ' . $urun_adi,
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);
        echo json_encode(['success' => true, 'message' => 'Ürün başarıyla güncellendi']);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Ürün güncellenirken bir hata oluştu: ' . $e->getMessage()]);
    }
    exit;
}

// Ürün Bilgilerini Getirme
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['islem']) && $_GET['islem'] === 'getir') {
    $urun_id = intval($_GET['urunId']); // ID'yi integer'a çevir
    
    try {
        // Ürün bilgilerini ve kategorilerini getir
        $sql = "SELECT u.*, GROUP_CONCAT(DISTINCT uk.kategori_id) as kategori_ids 
                FROM urunler u 
                LEFT JOIN urun_kategoriler uk ON u.urun_id = uk.urun_id 
                WHERE u.urun_id = :urun_id
                GROUP BY u.urun_id";
                
        $stmt = $db->prepare($sql);
        $stmt->bindValue(':urun_id', $urun_id, PDO::PARAM_INT);
        $stmt->execute();
        $urun = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($urun) {
            // Kategori ID'lerini diziye çevir
            $urun['kategori_ids'] = $urun['kategori_ids'] ? array_map('intval', explode(',', $urun['kategori_ids'])) : [];
            
            // Ek görselleri getir
            $sql = "SELECT resim_url FROM urun_resimleri WHERE urun_id = :urun_id ORDER BY sira";
            $stmt = $db->prepare($sql);
            $stmt->bindValue(':urun_id', $urun_id, PDO::PARAM_INT);
            $stmt->execute();
            $urun['ek_gorseller'] = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            // Özel alanları getir
            $sql = "SELECT * FROM urun_ozel_alanlar WHERE urun_id = :urun_id ORDER BY id";
            $stmt = $db->prepare($sql);
            $stmt->bindValue(':urun_id', $urun_id, PDO::PARAM_INT);
            $stmt->execute();
            $urun['ozel_alanlar'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode(['success' => true, 'urun' => $urun]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Ürün bulunamadı']);
        }
    } catch(PDOException $e) {
        error_log('Ürün getirme hatası: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Veritabanı hatası: ' . $e->getMessage()]);
    } catch(Exception $e) {
        error_log('Genel hata: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Bir hata oluştu: ' . $e->getMessage()]);
    }
    exit;
}

// Toplu İşlemler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'toplu_guncelle') {
    $tip = $_POST['islemTipi'];
    $urun_ids = json_decode($_POST['urunIds']);
    
    try {
        if ($tip === 'sil') {
            // Önce siparişi olan ürünleri kontrol et
            $check_sql = "SELECT u.urun_id, u.urun_adi, COUNT(sd.siparis_id) as siparis_sayisi 
                         FROM urunler u 
                         LEFT JOIN siparis_detaylari sd ON u.urun_id = sd.urun_id 
                         WHERE u.urun_id IN (" . implode(',', $urun_ids) . ")
                         GROUP BY u.urun_id, u.urun_adi
                         HAVING siparis_sayisi > 0";
            
            $stmt = $db->query($check_sql);
            $siparisi_olan_urunler = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if (!empty($siparisi_olan_urunler)) {
                $urun_listesi = array_map(function($urun) {
                    return $urun['urun_adi'] . ' (' . $urun['siparis_sayisi'] . ' sipariş)';
                }, $siparisi_olan_urunler);
                
                $siparisi_olan_ids = array_column($siparisi_olan_urunler, 'urun_id');
                $silinebilir_ids = array_diff($urun_ids, $siparisi_olan_ids);
                
                if (empty($silinebilir_ids)) {
                    echo json_encode([
                        'success' => false,
                        'message' => 'Seçili ürünler silinemez çünkü siparişlerde kullanılıyor, bunun yerine pasif yapınız: ' . implode(', ', $urun_listesi)
                    ]);
                    exit;
                }
                
                // Önce ürün resimlerini sil
                $db->exec("DELETE FROM urun_resimleri WHERE urun_id IN (" . implode(',', $silinebilir_ids) . ")");
                
                // Sonra ürünleri sil
                $db->exec("DELETE FROM urunler WHERE urun_id IN (" . implode(',', $silinebilir_ids) . ")");
                
                echo json_encode([
                    'success' => true,
                    'warning' => true,
                    'message' => 'Bazı ürünler siparişlerde kullanıldığı için silinemedi, bunun yerine pasif yapınız: ' . implode(', ', $urun_listesi) . '. Diğer ürünler başarıyla silindi.'
                ]);
                exit;
            }
            
            // Hiç siparişi olmayan ürünleri sil
            // Önce ürün resimlerini sil
            $db->exec("DELETE FROM urun_resimleri WHERE urun_id IN (" . implode(',', $urun_ids) . ")");
            
            // Sonra ürünleri sil
            $sql = "DELETE FROM urunler WHERE urun_id IN (" . implode(',', $urun_ids) . ")";
        } else {
            switch($tip) {
                case 'aktif':
                    $sql = "UPDATE urunler SET durum = 1 WHERE urun_id IN (" . implode(',', $urun_ids) . ")";
                    break;
                case 'pasif':
                    $sql = "UPDATE urunler SET durum = 0 WHERE urun_id IN (" . implode(',', $urun_ids) . ")";
                    break;
            }
        }
        
        $db->exec($sql);

        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Toplu işlem: ' . $tip,
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);
        echo json_encode(['success' => true, 'message' => 'Toplu işlem başarıyla tamamlandı']);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Toplu işlem sırasında bir hata oluştu: ' . $e->getMessage()]);
    }
    exit;
}

// Resim yükleme fonksiyonu
function resimYukle($file, $urun_id, $is_main = false) {
    $izin_verilen_tipler = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $max_boyut = 5 * 1024 * 1024; // 5MB

    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return false;
    }

    // Dosya tipini ve boyutunu kontrol et
    $dosya_tipi = mime_content_type($file['tmp_name']);
    if (!in_array($dosya_tipi, $izin_verilen_tipler)) {
        return false;
    }

    if (filesize($file['tmp_name']) > $max_boyut) {
        return false;
    }

    // Hedef klasörü oluştur
    $hedef_klasor = "../uploads/urunler/" . $urun_id;
    if (!file_exists($hedef_klasor)) {
        mkdir($hedef_klasor, 0755, true);
    }

    // Benzersiz dosya adı oluştur
    $uzanti = pathinfo($file['name'], PATHINFO_EXTENSION);
    if ($dosya_tipi === 'image/webp') {
        $uzanti = 'webp';
    }
    $yeni_isim = uniqid() . '_' . time() . '.' . $uzanti;
    $hedef_yol = $hedef_klasor . '/' . $yeni_isim;

    // Resmi yüklemeden önce boyutlandır
    $kaynak_resim = null;
    if ($dosya_tipi === 'image/jpeg') {
        $kaynak_resim = imagecreatefromjpeg($file['tmp_name']);
    } elseif ($dosya_tipi === 'image/png') {
        $kaynak_resim = imagecreatefrompng($file['tmp_name']);
    } elseif ($dosya_tipi === 'image/gif') {
        $kaynak_resim = imagecreatefromgif($file['tmp_name']);
    } elseif ($dosya_tipi === 'image/webp') {
        $kaynak_resim = imagecreatefromwebp($file['tmp_name']);
    }

    if ($kaynak_resim) {
        $genislik = imagesx($kaynak_resim);
        $yukseklik = imagesy($kaynak_resim);
        
        $yeni_genislik = 800;
        $yeni_yukseklik = floor($yukseklik * ($yeni_genislik / $genislik));
        
        $yeni_resim = imagecreatetruecolor($yeni_genislik, $yeni_yukseklik);
        
        // PNG ve WebP için şeffaflığı koru
        if ($dosya_tipi === 'image/png' || $dosya_tipi === 'image/webp') {
            imagealphablending($yeni_resim, false);
            imagesavealpha($yeni_resim, true);
        }
        
        imagecopyresampled($yeni_resim, $kaynak_resim, 0, 0, 0, 0, $yeni_genislik, $yeni_yukseklik, $genislik, $yukseklik);
        
        // Yeni resmi kaydet
        if ($dosya_tipi === 'image/jpeg') {
            imagejpeg($yeni_resim, $hedef_yol, 90);
        } elseif ($dosya_tipi === 'image/png') {
            imagepng($yeni_resim, $hedef_yol, 9);
        } elseif ($dosya_tipi === 'image/gif') {
            imagegif($yeni_resim, $hedef_yol);
        } elseif ($dosya_tipi === 'image/webp') {
            imagewebp($yeni_resim, $hedef_yol, 90);
        }
        
        imagedestroy($kaynak_resim);
        imagedestroy($yeni_resim);
    } else {
        move_uploaded_file($file['tmp_name'], $hedef_yol);
    }

    return 'uploads/urunler/' . $urun_id . '/' . $yeni_isim;
}

// Satışları Toplu Açma/Kapama
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'satislar_guncelle') {
    $durum = $_POST['durum'] ? 1 : 0;
    
    try {
        $sql = "UPDATE urunler SET satis = :durum";
        $stmt = $db->prepare($sql);
        $stmt->execute(['durum' => $durum]);
        
        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Satışların durumu güncellendi: ' . ($durum ? 'Açık' : 'Kapalı'),
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);

        echo json_encode(['success' => true, 'message' => 'Tüm ürünlerin satış durumu güncellendi']);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Satış durumu güncellenirken bir hata oluştu: ' . $e->getMessage()]);
    }
    exit;
}

// Toplu Fiyat Güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'toplu_fiyat_guncelle') {
    $tip = $_POST['guncellemeTipi'];
    $deger = floatval($_POST['guncellemeDegeri']);
    $islem = $_POST['islemTipi'];
    
    try {
        if ($tip === 'yuzde') {
            if ($islem === 'artir') {
                $sql = "UPDATE urunler SET fiyat = ROUND(fiyat * (1 + :deger / 100), 2) WHERE urun_kodu LIKE 'CK%' AND urun_kodu NOT LIKE 'EK%'";
            } else {
                $sql = "UPDATE urunler SET fiyat = ROUND(fiyat * (1 - :deger / 100), 2) WHERE urun_kodu LIKE 'CK%' AND urun_kodu NOT LIKE 'EK%'";
            }
        } else {
            if ($islem === 'artir') {
                $sql = "UPDATE urunler SET fiyat = ROUND(fiyat + :deger, 2) WHERE urun_kodu LIKE 'CK%' AND urun_kodu NOT LIKE 'EK%'";
            } else {
                $sql = "UPDATE urunler SET fiyat = ROUND(fiyat - :deger, 2) WHERE urun_kodu LIKE 'CK%' AND urun_kodu NOT LIKE 'EK%'";
            }
        }
        
        // Fiyatın 0'ın altına düşmesini engelle
        $sql .= " AND (";
        if ($tip === 'yuzde') {
            if ($islem === 'azalt') {
                $sql .= "fiyat * (1 - :deger / 100) > 0";
            } else {
                $sql .= "1=1";
            }
        } else {
            if ($islem === 'azalt') {
                $sql .= "fiyat - :deger > 0";
            } else {
                $sql .= "1=1";
            }
        }
        $sql .= ")";
        
        $stmt = $db->prepare($sql);
        $stmt->execute(['deger' => $deger]);
        
        echo json_encode(['success' => true, 'message' => 'Tüm ürünlerin fiyatları güncellendi']);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Fiyatlar güncellenirken bir hata oluştu: ' . $e->getMessage()]);
    }
    exit;
}

// Ek Görsel Silme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'resim_sil') {
    $resim_url = $_POST['resim_url'];
    
    try {
        // Resmi veritabanından sil
        $stmt = $db->prepare("DELETE FROM urun_resimleri WHERE resim_url = ?");
        $stmt->execute([$resim_url]);
        
        // Fiziksel dosyayı sil
        $dosya_yolu = "../" . $resim_url;
        if (file_exists($dosya_yolu)) {
            unlink($dosya_yolu);
        }
        
        echo json_encode(['success' => true, 'message' => 'Resim başarıyla silindi']);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Resim silinirken bir hata oluştu: ' . $e->getMessage()]);
    }
    exit;
}

// Tekil Ürün Silme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'tekil_sil') {
    $urun_id = intval($_POST['urunId']);
    
    try {
        // Önce siparişi olan ürünü kontrol et
        $check_sql = "SELECT u.urun_id, u.urun_adi, COUNT(sd.siparis_id) as siparis_sayisi 
                     FROM urunler u 
                     LEFT JOIN siparis_detaylari sd ON u.urun_id = sd.urun_id 
                     WHERE u.urun_id = :urun_id
                     GROUP BY u.urun_id, u.urun_adi
                     HAVING siparis_sayisi > 0";
        
        $stmt = $db->prepare($check_sql);
        $stmt->bindValue(':urun_id', $urun_id, PDO::PARAM_INT);
        $stmt->execute();
        $siparisi_olan_urun = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($siparisi_olan_urun) {
            echo json_encode([
                'success' => false,
                'message' => 'Bu ürün silinemez çünkü ' . $siparisi_olan_urun['siparis_sayisi'] . ' adet siparişte kullanılıyor.'
            ]);
            exit;
        }
        
        // Önce ürün resimlerini sil
        $sql = "SELECT resim_url FROM urun_resimleri WHERE urun_id = :urun_id";
        $stmt = $db->prepare($sql);
        $stmt->bindValue(':urun_id', $urun_id, PDO::PARAM_INT);
        $stmt->execute();
        $resimler = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        // Fiziksel resimleri sil
        foreach ($resimler as $resim) {
            $dosya_yolu = "../" . $resim;
            if (file_exists($dosya_yolu)) {
                unlink($dosya_yolu);
            }
        }
        
        // Ana resmi sil
        $sql = "SELECT resim_url FROM urunler WHERE urun_id = :urun_id";
        $stmt = $db->prepare($sql);
        $stmt->bindValue(':urun_id', $urun_id, PDO::PARAM_INT);
        $stmt->execute();
        $ana_resim = $stmt->fetchColumn();
        
        if ($ana_resim) {
            $dosya_yolu = "../" . $ana_resim;
            if (file_exists($dosya_yolu)) {
                unlink($dosya_yolu);
            }
        }
        
        // Veritabanından kayıtları sil
        $db->beginTransaction();
        
        // Ürün resimlerini sil
        $sql = "DELETE FROM urun_resimleri WHERE urun_id = :urun_id";
        $stmt = $db->prepare($sql);
        $stmt->bindValue(':urun_id', $urun_id, PDO::PARAM_INT);
        $stmt->execute();
        
        // Ürün kategorilerini sil
        $sql = "DELETE FROM urun_kategoriler WHERE urun_id = :urun_id";
        $stmt = $db->prepare($sql);
        $stmt->bindValue(':urun_id', $urun_id, PDO::PARAM_INT);
        $stmt->execute();
        
        // Ürünü sil
        $sql = "DELETE FROM urunler WHERE urun_id = :urun_id";
        $stmt = $db->prepare($sql);
        $stmt->bindValue(':urun_id', $urun_id, PDO::PARAM_INT);
        $stmt->execute();
        
        $db->commit();
        
        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Ürün silindi: ID-' . $urun_id,
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);
        
        echo json_encode(['success' => true, 'message' => 'Ürün başarıyla silindi']);
    } catch(PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        echo json_encode(['success' => false, 'message' => 'Ürün silinirken bir hata oluştu: ' . $e->getMessage()]);
    }
    exit;
}

// Resim URL Güncelleme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'resim_guncelle') {
    $urun_id = $_POST['urunId'];
    $resim_url = $_POST['resimUrl'];
    
    try {
        $stmt = $db->prepare("UPDATE urunler SET resim_url = ? WHERE urun_id = ?");
        $stmt->execute([$resim_url, $urun_id]);
        
        echo json_encode(['success' => true, 'message' => 'Resim başarıyla güncellendi']);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Resim güncellenirken bir hata oluştu: ' . $e->getMessage()]);
    }
    exit;
}

// Satış Durumu Kontrolü
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['islem']) && $_GET['islem'] === 'satis_durum_kontrol') {
    try {
        $sql = "SELECT COUNT(*) as total, SUM(CASE WHEN satis = 1 THEN 1 ELSE 0 END) as aktif FROM urunler";
        $stmt = $db->query($sql);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Tüm ürünler satışta ise true, değilse false
        $durum = ($result['total'] > 0 && $result['total'] == $result['aktif']);
        
        echo json_encode(['success' => true, 'satis_acik' => $durum]);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Durum kontrol edilirken bir hata oluştu']);
    }
    exit;
}

// Satış Durumu Güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'satis_guncelle') {
    $urun_id = intval($_POST['urunId']);
    $satis_durum = intval($_POST['satisDurum']);
    
    try {
        $sql = "UPDATE urunler SET satis = :satis WHERE urun_id = :urun_id";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            'satis' => $satis_durum,
            'urun_id' => $urun_id
        ]);
        
        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Ürün satış durumu güncellendi: ID-' . $urun_id . ' - ' . ($satis_durum ? 'Satışta' : 'Satış Dışı'),
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);

        echo json_encode(['success' => true, 'message' => 'Satış durumu güncellendi']);
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Satış durumu güncellenirken bir hata oluştu: ' . $e->getMessage()]);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ürünler - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <!-- SweetAlert2 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <!-- Arama kutusu stilleri -->
    <style>
        /* Arama kutusu stilleri */
        .search-box {
            position: relative;
            height: 100%;
            display: flex;
            align-items: center;
            max-width: 200px; /* Maksimum genişlik ekledim */
            margin: 0 auto; /* Ortalamak için */
        }

        .search-box input {
            padding-right: 28px;
            padding-left: 28px;
            height: 38px;
            font-size: 14px; /* Font boyutunu küçülttüm */
        }

        .search-box .bi-search {
            position: absolute;
            left: 8px;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
            font-size: 13px;
            z-index: 1;
        }

        .search-box .clear-search {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: none;
            color: #6c757d;
            cursor: pointer;
            padding: 0;
            display: none;
            font-size: 13px;
            z-index: 1;
        }

        .search-box .clear-search:hover {
            color: #dc3545;
        }

        /* Form elemanlarının yüksekliklerini eşitle */
        .filters-card .form-select,
        .filters-card .form-control,
        .filters-card .btn {
            height: 38px;
            line-height: 1.5;
            font-size: 14px; /* Font boyutunu küçülttüm */
        }

        /* Filtreler kartının içindeki boşlukları ayarla */
        .filters-card {
            padding: 15px;
            margin-bottom: 20px;
        }

        .filters-card .row {
            margin: 0 -8px;
        }

        .filters-card [class*="col-"] {
            padding: 0 8px;
        }

        /* Filtre kartı stilleri */
        .filters-card {
            background: #fff;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,.1);
        }

        /* Tablo stilleri */
        .table-responsive {
            overflow: visible !important;
        }

        .table td {
            position: relative;
        }

        .filters-card .input-group-text {
            background: #fff;
            border-right: 0;
        }

        .filters-card .form-control {
            border-left: 0;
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

        .filters-card .form-select:focus {
            border-color: #dee2e6;
            box-shadow: none;
        }

        .filters-card .btn-secondary {
            background: #6c757d;
            border-color: #6c757d;
        }

        .filters-card .btn-secondary:hover {
            background: #5a6268;
            border-color: #545b62;
        }

        /* Kategori hover stilleri */
        .kategori-wrapper {
            position: relative;
            
        }
        
        /* Ürün adı stili */
        .urun-adi {
            font-size: 14px;
            color: #333;
        }
        
        .kategori-badge {
            display: inline-block;
            padding: 4px 8px;
            background: #e9ecef;
            border-radius: 4px;
            font-size: 0.875em;
            color: #495057;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        
        .kategori-badge:hover {
            background: #dee2e6;
        }
        
        .diger-kategori {
            display: inline-flex;
            align-items: center;
            background: #6c757d;
            color: #fff;
            padding: 4px 8px;
            border-radius: 4px;
            margin-left: 4px;
            font-size: 0.875em;
        }
        
        .kategori-liste {
            display: none;
            position: absolute;
            left: 0;
            top: 100%;
            background: #fff;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            padding: 8px;
            min-width: 200px;
            z-index: 1000;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-top: 4px;
        }
        
        .kategori-wrapper:hover .kategori-liste {
            display: block;
        }
        
        .kategori-liste ul {
            list-style: none;
            margin: 0;
            padding: 0;
        }
        
        .kategori-liste li {
            padding: 6px 8px;
            border-radius: 4px;
            transition: all 0.2s ease;
        }
        
        .kategori-liste li:hover {
            background: #f8f9fa;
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
                <!-- Üst Kısım -->
                <div class="content-header">
                    <div class="d-flex align-items-center gap-3">
                        <h1 class="content-title">Ürünler</h1>
                    </div>
                    <!-- Butonlar için yeni responsive yapı -->
                    <div class="d-flex flex-wrap gap-2 action-buttons">
                        <button class="btn btn-outline-primary btn-sm btn-icon-text" data-bs-toggle="modal" data-bs-target="#teslimatSaatleriModal">
                            <i class="bi bi-clock"></i>
                            <span class="d-none d-sm-inline ms-1">Teslimat Saatleri</span>
                        </button>
                        <button class="btn btn-outline-danger btn-sm btn-icon-text" data-bs-toggle="modal" data-bs-target="#satislarKapatModal" id="satislarDurumBtn">
                            <i class="bi bi-power"></i>
                            <span class="d-none d-sm-inline ms-1" id="satislarDurumText">Satışları Kapat</span>
                        </button>
                        <button class="btn btn-outline-primary btn-sm btn-icon-text" data-bs-toggle="modal" data-bs-target="#topluFiyatModal">
                            <i class="bi bi-cash-coin"></i>
                            <span class="d-none d-sm-inline ms-1">Toplu Fiyat Güncelle</span>
                        </button>
                        <button class="btn btn-purple btn-sm btn-icon-text" data-bs-toggle="modal" data-bs-target="#yeniUrunModal">
                            <i class="bi bi-plus-circle"></i>
                            <span class="d-none d-sm-inline ms-1">Yeni Ürün</span>
                        </button>
                    </div>
                </div>

                <!-- Filtreler -->
                <div class="filters-card">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" id="searchInput" placeholder="Ürün ara..." value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>">
                                <button type="button" class="btn btn-light clear-search" style="display: none;">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <select class="form-select" id="kategoriFilter">
                                <option value="">Kategori Seçin</option>
                                <?php foreach ($kategoriler as $kategori): ?>
                                <option value="<?php echo $kategori['kategori_id']; ?>" <?php echo (isset($_GET['kategori']) && $_GET['kategori'] == $kategori['kategori_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($kategori['kategori_adi']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select class="form-select" id="stokFilter">
                                <option value="">Stok Durumu</option>
                                <option value="var" <?php echo (isset($_GET['stok']) && $_GET['stok'] == 'var') ? 'selected' : ''; ?>>Stokta Var</option>
                                <option value="az" <?php echo (isset($_GET['stok']) && $_GET['stok'] == 'az') ? 'selected' : ''; ?>>Stok Az</option>
                                <option value="yok" <?php echo (isset($_GET['stok']) && $_GET['stok'] == 'yok') ? 'selected' : ''; ?>>Stokta Yok</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-secondary w-100" id="filtreTemizle">
                                <i class="bi bi-x-lg"></i> Temizle
                            </button>
                        </div>
                    </div>
                </div>

                <div class="bulk-actions mb-3" style="display: none;">
                    <div class="d-flex align-items-center gap-2">
                        <span class="text-muted selected-count">0 ürün seçildi</span>
                        <button class="btn btn-outline-primary btn-sm bulk-activate">
                            <i class="bi bi-check-circle me-1"></i>Seçilenleri Aktif Yap
                        </button>
                        <button class="btn btn-outline-warning btn-sm bulk-deactivate">
                            <i class="bi bi-dash-circle me-1"></i>Seçilenleri Pasif Yap
                        </button>
                        <button class="btn btn-outline-danger btn-sm bulk-delete">
                            <i class="bi bi-trash me-1"></i>Seçilenleri Sil
                        </button>
                    </div>
                </div>

                <!-- Ürün Listesi -->
                <div class="table-card">
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>
                                        <div class="form-check">
                                            <input class="form-check-input select-all" type="checkbox">
                                        </div>
                                    </th>
                                    <th>Ürün Kodu</th>
                                    <th>Görsel</th>
                                    <th>Ürün Adı</th>
                                    <th>Kategoriler</th>
                                    <th>Stok</th>
                                    <th>Fiyat</th>
                                    <th>Durum</th>
                                    <th>Satış</th>
                                    <th class="actions-column">İşlemler</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($urunler as $urun): ?>
                                <tr>
                                    <td>
                                        <div class="form-check">
                                            <input class="form-check-input select-item" type="checkbox" value="<?php echo $urun['urun_id']; ?>">
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($urun['urun_kodu']); ?></td>
                                    <td>
                                        <img src="<?php echo htmlspecialchars($urun['resim_url'] == 'img/default.jpg' ? '../img/none.jpg' : '../' . $urun['resim_url']); ?>" 
                                             alt="<?php echo htmlspecialchars($urun['urun_adi']); ?>" 
                                             class="product-img">
                                    </td>
                                    <td title="<?php echo htmlspecialchars($urun['urun_adi']); ?>" class="urun-adi"><?php echo strlen($urun['urun_adi']) > 30 ? htmlspecialchars(substr($urun['urun_adi'], 0, 30)) . '..' : htmlspecialchars($urun['urun_adi']); ?></td>
                                    <td>
                                        <?php 
                                        $kategoriler_array = explode(', ', $urun['kategori_adlari'] ?? '');
                                        if (!empty($kategoriler_array)) {
                                            echo '<div class="kategori-wrapper">';
                                            echo '<div class="d-flex align-items-center gap-1">';
                                            echo '<span class="kategori-badge">' . htmlspecialchars($kategoriler_array[0]) . '</span>';
                                            if (count($kategoriler_array) > 1) {
                                                echo '<span class="diger-kategori">+' . (count($kategoriler_array) - 1) . '</span>';
                                            }
                                            echo '</div>';
                                            if (count($kategoriler_array) > 1) {
                                                echo '<div class="kategori-liste"><ul>';
                                                foreach ($kategoriler_array as $kategori) {
                                                    echo '<li>' . htmlspecialchars($kategori) . '</li>';
                                                }
                                                echo '</ul></div>';
                                            }
                                            echo '</div>';
                                        }
                                        ?>
                                    </td>
                                    <td data-stok="<?php echo $urun['stok_miktari']; ?>">
                                        <?php 
                                        if ($urun['stok_miktari'] <= 0) {
                                            echo '<span class="badge bg-danger">Stokta Yok</span>';
                                        } elseif ($urun['stok_miktari'] <= 5) {
                                            echo '<span class="badge bg-warning">Kritik Stok</span>';
                                        } else {
                                            echo $urun['stok_miktari'];
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <div class="price-display">
                                            <span class="current-price">₺<?php echo number_format($urun['fiyat'], 2, ',', '.'); ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-column gap-1">
                                            <span class="badge bg-<?php echo $urun['durum'] ? 'success' : 'danger'; ?>">
                                                <?php echo $urun['durum'] ? 'Aktif' : 'Pasif'; ?>
                                            </span>
                                            <?php if ($urun['vitrin_durumu']): ?>
                                            <span class="badge bg-primary">Vitrinde</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input satis-switch" type="checkbox" 
                                                   data-urun-id="<?php echo $urun['urun_id']; ?>"
                                                   <?php echo $urun['satis'] ? 'checked' : ''; ?>>
                                        </div>
                                    </td>
                                    <td>
                                        <button class="btn btn-sm btn-light" onclick="urunDuzenle(<?php echo $urun['urun_id']; ?>)" data-bs-toggle="modal" data-bs-target="#duzenleModal" title="Düzenle">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button class="btn btn-sm btn-light" onclick="urunSil(<?php echo $urun['urun_id']; ?>)" title="Sil">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <div class="d-flex justify-content-between align-items-center p-3">
                            <div class="text-muted">
                                Toplam <span class="fw-medium"><?php echo $total_items; ?></span> ürün
                            </div>
                            <nav>
                                <ul class="pagination mb-0">
                                    <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo ($page-1); ?><?php echo isset($_GET['search']) ? '&search='.$_GET['search'] : ''; ?><?php echo isset($_GET['kategori']) ? '&kategori='.$_GET['kategori'] : ''; ?><?php echo isset($_GET['stok']) ? '&stok='.$_GET['stok'] : ''; ?>">
                                            <i class="bi bi-chevron-left"></i>
                                        </a>
                                    </li>
                                    <?php endif; ?>

                                    <?php
                                    $start_page = max(1, $page - 2);
                                    $end_page = min($total_pages, $page + 2);

                                    for ($i = $start_page; $i <= $end_page; $i++):
                                    ?>
                                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?><?php echo isset($_GET['search']) ? '&search='.$_GET['search'] : ''; ?><?php echo isset($_GET['kategori']) ? '&kategori='.$_GET['kategori'] : ''; ?><?php echo isset($_GET['stok']) ? '&stok='.$_GET['stok'] : ''; ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                    <?php endfor; ?>

                                    <?php if ($page < $total_pages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo ($page+1); ?><?php echo isset($_GET['search']) ? '&search='.$_GET['search'] : ''; ?><?php echo isset($_GET['kategori']) ? '&kategori='.$_GET['kategori'] : ''; ?><?php echo isset($_GET['stok']) ? '&stok='.$_GET['stok'] : ''; ?>">
                                            <i class="bi bi-chevron-right"></i>
                                        </a>
                                    </li>
                                    <?php endif; ?>
                                </ul>
                            </nav>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Teslimat Saatleri Modalı -->
    <div class="modal fade" id="teslimatSaatleriModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-clock me-2"></i>
                        Teslimat Saatleri
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <button type="button" class="btn btn-sm btn-primary" id="yeniSaatEkle">
                            <i class="bi bi-plus-circle me-1"></i>
                            Yeni Saat Aralığı Ekle
                        </button>
                    </div>
                    <div id="teslimatSaatleriListe" class="list-group">
                        <!-- Saat aralıkları buraya dinamik olarak eklenecek -->
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Satışları Kapat Modalı -->
    <div class="modal fade" id="satislarKapatModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-power me-2"></i>
                        Satışları Yönet
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="satislarKapatForm">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="satisDurumu">
                            <label class="form-check-label" for="satisDurumu">Tüm Ürünlerin Satışını Aç/Kapat</label>
                        </div>
                        <small class="text-muted d-block mt-2">
                            Bu işlem tüm ürünlerin satış durumunu değiştirecektir. Ürünlerin aktif/pasif durumu değişmeyecektir.
                        </small>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="button" class="btn btn-warning" id="satislarKapatBtn">Kaydet</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Toplu Fiyat Güncelle Modalı -->
    <div class="modal fade" id="topluFiyatModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-currency-lira me-2"></i>
                        Toplu Fiyat Güncelle
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="topluFiyatForm">
                        <div class="mb-3">
                            <label class="form-label">Güncelleme Tipi</label>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="guncellemeTipi" id="yuzdeGuncelle" value="yuzde" checked>
                                <label class="form-check-label" for="yuzdeGuncelle">Yüzde ile Güncelle</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="guncellemeTipi" id="tutarGuncelle" value="tutar">
                                <label class="form-check-label" for="tutarGuncelle">Tutar ile Güncelle</label>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">İşlem Tipi</label>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="islemTipi" id="artir" value="artir" checked>
                                <label class="form-check-label" for="artir">Artır</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="islemTipi" id="azalt" value="azalt">
                                <label class="form-check-label" for="azalt">Azalt</label>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="guncellemeDegeri">Değer</label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="guncellemeDegeri" required>
                                <span class="input-group-text" id="birimText">%</span>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="button" class="btn btn-info" id="topluFiyatGuncelleBtn">Güncelle</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Yeni Ürün Modalı -->
    <div class="modal fade" id="yeniUrunModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-plus-circle me-2"></i>
                        Yeni Ürün Ekle
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="yeniUrunForm" class="needs-validation" novalidate>
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <div class="row">
                            <div class="col-md-8">
                                <div class="form-group">
                                    <label class="form-label" for="urunAdi">Ürün Adı</label>
                                    <input type="text" class="form-control" id="urunAdi" required>
                                    <div class="invalid-feedback">Lütfen ürün adı girin.</div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label" for="kategori">Kategoriler</label>
                                            <select class="form-select" id="kategori" name="kategori[]" multiple required>
                                                <?php foreach ($kategoriler as $kategori): ?>
                                                <option value="<?php echo $kategori['kategori_id']; ?>">
                                                    <?php echo htmlspecialchars($kategori['kategori_adi']); ?>
                                                </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="invalid-feedback">Lütfen en az bir kategori seçin.</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label" for="stok">Stok Adedi</label>
                                            <input type="number" class="form-control" id="stok" required min="0">
                                            <div class="invalid-feedback">Geçerli bir stok adedi girin.</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label" for="fiyat">Fiyat</label>
                                            <div class="input-group price-input">
                                                <input type="number" class="form-control" id="fiyat" required min="0" step="0.01">
                                                <span class="input-group-text">₺</span>
                                            </div>
                                            <div class="invalid-feedback">Geçerli bir fiyat girin.</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label" for="indirimliFiyat">İndirimli Fiyat</label>
                                            <div class="input-group price-input">
                                                <input type="number" class="form-control" id="indirimliFiyat" min="0" step="0.01">
                                                <span class="input-group-text">₺</span>
                                            </div>
                                            <div class="form-text">İndirim yoksa boş bırakın</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" id="urunVitrin">
                                            <label class="form-check-label" for="urunVitrin">Vitrine Çıkar</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group mb-3 vitrin-detay" style="display: none;">
                                            <label class="form-label" for="vitrinSira">Vitrin Sırası</label>
                                            <input type="number" class="form-control" id="vitrinSira" min="0">
                                        </div>
                                    </div>
                                </div>
                                <div class="row vitrin-detay" style="display: none;">
                                    <div class="col-md-12">
                                        <div class="form-group mb-3">
                                            <label class="form-label" for="vitrinSuresi">Vitrin Bitiş Tarihi</label>
                                            <input type="datetime-local" class="form-control" id="vitrinSuresi">
                                            <small class="form-text text-muted">Boş bırakılırsa süresiz vitrine çıkar</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label" for="durum">Durum</label>
                                            <select class="form-select" id="durum" required>
                                                <option value="1">Aktif</option>
                                                <option value="0">Pasif</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group mb-4">
                                    <label class="form-label">Ana Ürün Görseli</label>
                                    <div class="main-image-preview mb-2" style="display: none;">
                                        <img src="" alt="Ana Görsel" class="img-fluid rounded">
                                        <button type="button" class="btn btn-sm btn-danger remove-main-image" style="position: absolute; top: 5px; right: 5px;">
                                            <i class="bi bi-x"></i>
                                        </button>
                                    </div>
                                    <div class="dropzone-container">
                                        <div class="dropzone border rounded-3 d-flex flex-column align-items-center justify-content-center p-4" id="anaUrunGorsel">
                                            <i class="bi bi-cloud-upload display-4 mb-2"></i>
                                            <p class="mb-0">Resmi seçin</p>
                                            <small class="text-muted">PNG, JPG, WebP veya JPEG. Max 2MB</small>
                                            <input type="file" class="d-none" accept="image/*" id="anaGorselInput">
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Ek Görseller</label>
                                    <div class="additional-images-preview mb-2 row g-2">
                                        <!-- Ek görseller buraya dinamik olarak eklenecek -->
                                    </div>
                                    <div class="dropzone-container">
                                        <div class="dropzone border rounded-3 d-flex flex-column align-items-center justify-content-center p-4" id="ekUrunGorsel">
                                            <i class="bi bi-images display-4 mb-2"></i>
                                            <p class="mb-0">Resimleri seçin</p>
                                            <small class="text-muted">En fazla 5 resim. Her biri max 2MB</small>
                                            <input type="file" class="d-none" accept="image/*" id="ekGorselInput" multiple>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 mt-3">
                                <div class="form-group mb-0">
                                    <label class="form-label" for="aciklama">Açıklama</label>
                                    <textarea class="form-control" id="aciklama" rows="3"></textarea>
                                    <div class="form-text">Boş bırakılırsa yapay zeka ile oluşturulur</div>
                                </div>
                            </div>
                            <div class="col-12 mt-3">
                                <div class="form-group mb-3">
                                    <label class="form-label">Özel Alanlar</label>
                                    <div class="ozel-alanlar">
                                        <!-- Özel alanlar buraya dinamik olarak eklenecek -->
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="yeniOzelAlanEkle">
                                        <i class="bi bi-plus-circle me-1"></i>Özel Alan Ekle
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="bi bi-x me-1"></i>
                        İptal
                    </button>
                    <button type="submit" class="btn btn-primary" form="yeniUrunForm">
                        <i class="bi bi-check2 me-1"></i>
                        Kaydet
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Düzenleme Modalı -->
    <div class="modal fade" id="duzenleModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-pencil-square me-2"></i>
                        Ürün Düzenle
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="duzenleForm" class="needs-validation" novalidate>
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <div class="row">
                            <div class="col-md-8">
                                <div class="form-group">
                                    <label class="form-label" for="duzenleUrunAdi">Ürün Adı</label>
                                    <input type="text" class="form-control" id="duzenleUrunAdi" required>
                                    <div class="invalid-feedback">Lütfen ürün adı girin.</div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label" for="duzenleKategori">Kategoriler</label>
                                            <select class="form-select" id="duzenleKategori" name="kategori[]" multiple required>
                                                <?php foreach ($kategoriler as $kategori): ?>
                                                <option value="<?php echo $kategori['kategori_id']; ?>">
                                                    <?php echo htmlspecialchars($kategori['kategori_adi']); ?>
                                                </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="invalid-feedback">Lütfen en az bir kategori seçin.</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label" for="duzenleStok">Stok Adedi</label>
                                            <input type="number" class="form-control" id="duzenleStok" required min="0">
                                            <div class="invalid-feedback">Geçerli bir stok adedi girin.</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label" for="duzenleFiyat">Fiyat</label>
                                            <div class="input-group price-input">
                                                <input type="number" class="form-control" id="duzenleFiyat" required min="0" step="0.01">
                                                <span class="input-group-text">₺</span>
                                            </div>
                                            <div class="invalid-feedback">Geçerli bir fiyat girin.</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label" for="duzenleIndirimliFiyat">İndirimli Fiyat</label>
                                            <div class="input-group price-input">
                                                <input type="number" class="form-control" id="duzenleIndirimliFiyat" min="0" step="0.01">
                                                <span class="input-group-text">₺</span>
                                            </div>
                                            <div class="form-text">İndirim yoksa boş bırakın</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" id="duzenleUrunVitrin">
                                            <label class="form-check-label" for="duzenleUrunVitrin">Vitrine Çıkar</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group mb-3 vitrin-detay" style="display: none;">
                                            <label class="form-label" for="duzenleVitrinSira">Vitrin Sırası</label>
                                            <input type="number" class="form-control" id="duzenleVitrinSira" min="0">
                                        </div>
                                    </div>
                                </div>
                                <div class="row vitrin-detay" style="display: none;">
                                    <div class="col-md-12">
                                        <div class="form-group mb-3">
                                            <label class="form-label" for="duzenleVitrinSuresi">Vitrin Bitiş Tarihi</label>
                                            <input type="datetime-local" class="form-control" id="duzenleVitrinSuresi">
                                            <small class="form-text text-muted">Boş bırakılırsa süresiz vitrine çıkar</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="form-label" for="duzenleDurum">Durum</label>
                                            <select class="form-select" id="duzenleDurum" required>
                                                <option value="1">Aktif</option>
                                                <option value="0">Pasif</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group mb-4">
                                    <label class="form-label">Ana Ürün Görseli</label>
                                    <div class="main-image-preview mb-2">
                                        <img src="" alt="Ana Görsel" class="img-fluid rounded">
                                        <button type="button" class="btn btn-sm btn-danger remove-main-image" style="position: absolute; top: 5px; right: 5px;">
                                            <i class="bi bi-x"></i>
                                        </button>
                                    </div>
                                    <div class="dropzone-container">
                                        <div class="dropzone border rounded-3 d-flex flex-column align-items-center justify-content-center p-4" id="duzenleAnaUrunGorsel">
                                            <i class="bi bi-cloud-upload display-4 mb-2"></i>
                                            <p class="mb-0">Resmi seçin</p>
                                            <small class="text-muted">PNG, JPG, WebP veya JPEG. Max 2MB</small>
                                            <input type="file" class="d-none" accept="image/*" id="duzenleAnaGorselInput">
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Ek Görseller</label>
                                    <div class="additional-images-preview mb-2 row g-2">
                                        <!-- Ek görseller buraya dinamik olarak eklenecek -->
                                    </div>
                                    <div class="dropzone-container">
                                        <div class="dropzone border rounded-3 d-flex flex-column align-items-center justify-content-center p-4" id="duzenleEkUrunGorsel">
                                            <i class="bi bi-images display-4 mb-2"></i>
                                            <p class="mb-0">Resimleri seçin</p>
                                            <small class="text-muted">En fazla 5 resim. Her biri max 2MB</small>
                                            <input type="file" class="d-none" accept="image/*" id="duzenleEkGorselInput" multiple>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 mt-3">
                                <div class="form-group mb-0">
                                    <label class="form-label" for="duzenleAciklama">Açıklama</label>
                                    <textarea class="form-control" id="duzenleAciklama" rows="3"></textarea>
                                    <div class="form-text">Boş bırakılırsa yapay zeka ile oluşturulur</div>
                                </div>
                            </div>
                            <div class="col-12 mt-3">
                                <div class="form-group mb-3">
                                    <label class="form-label">Özel Alanlar</label>
                                    <div class="ozel-alanlar">
                                        <!-- Özel alanlar buraya dinamik olarak eklenecek -->
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="duzenleOzelAlanEkle">
                                        <i class="bi bi-plus-circle me-1"></i>Özel Alan Ekle
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="bi bi-x me-1"></i>
                        İptal
                    </button>
                    <button type="submit" class="btn btn-primary" form="duzenleForm">
                        <i class="bi bi-check2 me-1"></i>
                        Kaydet
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.js"></script>
    <script src="js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            // Ana görsel silme işlemi
            document.querySelectorAll('.remove-main-image').forEach(button => {
                button.addEventListener('click', function(e) {
                    e.preventDefault();
                    const preview = this.closest('.main-image-preview');
                    const img = preview.querySelector('img');
                    const input = this.closest('.form-group').querySelector('input[type="file"]');
                    
                    // Input'u temizle
                    input.value = '';
                    
                    // Görüntüyü default.jpg yap
                    img.src = '../img/default.jpg';
                    
                    // Eğer düzenleme modalındaysak ve ürün ID'si varsa
                    const duzenleForm = this.closest('#duzenleForm');
                    if (duzenleForm) {
                        const urunId = duzenleForm.querySelector('input[name="urunId"]')?.value;
                        if (urunId) {
                            // Resmi veritabanında güncelle
                            const formData = new FormData();
                            formData.append('islem', 'resim_guncelle');
                            formData.append('urunId', urunId);
                            formData.append('resimUrl', 'img/default.jpg');
                            formData.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);
                            
                            fetch('urunler.php', {
                                method: 'POST',
                                body: formData
                            })
                            .then(response => response.json())
                            .then(data => {
                                if (!data.success) {
                                    Swal.fire({
                                        icon: 'error',
                                        title: 'Hata!',
                                        text: data.message
                                    });
                                }
                            })
                            .catch(error => {
                                console.error('Hata:', error);
                            });
                        }
                    }
                });
            });

            // Dropzone tıklama olayları
            document.getElementById('anaUrunGorsel')?.addEventListener('click', function() {
                document.getElementById('anaGorselInput').click();
            });

            document.getElementById('ekUrunGorsel')?.addEventListener('click', function() {
                document.getElementById('ekGorselInput').click();
            });

            document.getElementById('duzenleAnaUrunGorsel')?.addEventListener('click', function() {
                document.getElementById('duzenleAnaGorselInput').click();
            });

            document.getElementById('duzenleEkUrunGorsel')?.addEventListener('click', function() {
                document.getElementById('duzenleEkGorselInput').click();
            });

            // Form Validasyonları
            const yeniUrunForm = document.getElementById('yeniUrunForm');
            yeniUrunForm?.addEventListener('submit', function(e) {
                e.preventDefault();
                if (!this.checkValidity()) {
                    e.stopPropagation();
                    this.classList.add('was-validated');
                    return;
                }
                urunKaydet();
            });

            document.getElementById('duzenleForm')?.addEventListener('submit', function(e) {
                e.preventDefault();
                if (!this.checkValidity()) {
                    e.stopPropagation();
                    this.classList.add('was-validated');
                    return;
                }
                urunGuncelle();
            });

            // Arama işlevi
            const searchInput = document.getElementById('searchInput');
            const clearSearch = document.querySelector('.clear-search');
            let searchTimeout;

            searchInput?.addEventListener('input', function() {
                clearSearch.style.display = this.value ? 'block' : 'none';
                
                // Debounce uygula
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    // URL'i güncelle ve sayfayı yeniden yükle
                    const url = new URL(window.location);
                    if (this.value) {
                        url.searchParams.set('search', this.value);
                    } else {
                        url.searchParams.delete('search');
                    }
                    url.searchParams.delete('page'); // Sayfa numarasını sıfırla
                    window.location.href = url.toString();
                }, 500); // 500ms debounce süresi
            });

            // Arama temizleme butonu
            clearSearch?.addEventListener('click', function() {
                searchInput.value = '';
                const url = new URL(window.location);
                url.searchParams.delete('search');
                url.searchParams.delete('page');
                window.location.href = url.toString();
            });

            // Metni vurgulama fonksiyonu
            function highlightText(row, searchText) {
                const cellsToSearch = [
                    row.querySelector('td:nth-child(2)'), // Ürün Kodu
                    row.querySelector('td:nth-child(4)')  // Ürün Adı
                ];

                cellsToSearch.forEach(cell => {
                    if (cell) {
                        const text = cell.textContent;
                        const regex = new RegExp(`(${searchText})`, 'gi');
                        cell.innerHTML = text.replace(regex, '<mark>$1</mark>');
                    }
                });
            }

            // Vurgulamaları temizleme fonksiyonu
            function clearHighlights(row) {
                const cellsToSearch = [
                    row.querySelector('td:nth-child(2)'), // Ürün Kodu
                    row.querySelector('td:nth-child(4)')  // Ürün Adı
                ];

                cellsToSearch.forEach(cell => {
                    if (cell) {
                        cell.innerHTML = cell.textContent;
                    }
                });
            }

            // Görünen ürün sayısını güncelleme fonksiyonu
            function updateVisibleCount(tableRows) {
                const visibleCount = Array.from(tableRows).filter(row => row.style.display !== 'none').length;
                const countElement = document.querySelector('.text-muted .fw-medium');
                if (countElement) {
                    countElement.textContent = visibleCount;
                }
            }

            // Filtreler
            document.getElementById('kategoriFilter')?.addEventListener('change', function() {
                const url = new URL(window.location);
                if (this.value) {
                    url.searchParams.set('kategori', this.value);
                } else {
                    url.searchParams.delete('kategori');
                }
                url.searchParams.delete('page'); // Sayfa numarasını sıfırla
                window.location.href = url.toString();
            });

            document.getElementById('stokFilter')?.addEventListener('change', function() {
                const url = new URL(window.location);
                if (this.value) {
                    url.searchParams.set('stok', this.value);
                } else {
                    url.searchParams.delete('stok');
                }
                url.searchParams.delete('page'); // Sayfa numarasını sıfırla
                window.location.href = url.toString();
            });

            // Filtreleri temizle
            document.getElementById('filtreTemizle')?.addEventListener('click', function() {
                const url = new URL(window.location);
                url.searchParams.delete('kategori');
                url.searchParams.delete('stok');
                url.searchParams.delete('search');
                url.searchParams.delete('page'); // Sayfa numarasını sıfırla
                window.location.href = url.toString();
            });

            // Ürünleri filtreleme fonksiyonu
            function filterProducts() {
                const tableRows = document.querySelectorAll('.table tbody tr');
                const kategoriFilter = document.getElementById('kategoriFilter').value;
                const stokFilter = document.getElementById('stokFilter').value;
                
                tableRows.forEach(row => {
                    let showRow = true;
                    
                    // Kategori filtresi
                    if (kategoriFilter) {
                        const kategoriId = row.querySelector('td:nth-child(5)').getAttribute('data-kategori-id');
                        if (kategoriId !== kategoriFilter) {
                            showRow = false;
                        }
                    }
                    
                    // Stok filtresi
                    if (stokFilter && showRow) {
                        const stokMiktari = parseInt(row.querySelector('td:nth-child(6)').getAttribute('data-stok'));
                        switch(stokFilter) {
                            case 'var':
                                if (stokMiktari <= 0) showRow = false;
                                break;
                            case 'az':
                                if (stokMiktari <= 0 || stokMiktari > 5) showRow = false; // Düzeltildi
                                break;
                            case 'yok':
                                if (stokMiktari > 0) showRow = false;
                                break;
                        }
                    }
                    
                    row.style.display = showRow ? '' : 'none';
                });
                
                // Görünen ürün sayısını güncelle
                updateVisibleCount(tableRows);
            }

            // Vitrin checkbox kontrolü
            document.getElementById('urunVitrin')?.addEventListener('change', function() {
                const vitrinDetay = document.querySelectorAll('#yeniUrunForm .vitrin-detay');
                vitrinDetay.forEach(el => {
                    el.style.display = this.checked ? 'block' : 'none';
                });
            });

            document.getElementById('duzenleUrunVitrin')?.addEventListener('change', function() {
                const vitrinDetay = document.querySelectorAll('#duzenleForm .vitrin-detay');
                vitrinDetay.forEach(el => {
                    el.style.display = this.checked ? 'block' : 'none';
                });
            });

            // Resim yükleme önizleme
            setupImagePreview('anaGorselInput', 'main-image-preview');
            setupImagePreview('duzenleAnaGorselInput', 'main-image-preview');
            setupMultipleImagePreview('ekGorselInput', 'additional-images-preview');
            setupMultipleImagePreview('duzenleEkGorselInput', 'additional-images-preview');

            // Toplu seçim işlemleri
            setupBulkActions();

            // Özel Alan İşlemleri
            function ozelAlanSatiriEkle(container, data = null) {
                const yeniSatir = document.createElement('div');
                yeniSatir.className = 'row mb-2 ozel-alan-satir';
                yeniSatir.innerHTML = `
                    <div class="col-md-3">
                        <input type="text" class="form-control" name="ozel_alan_adi[]" placeholder="Alan Adı" value="${data ? data.alan_adi : ''}" required>
                    </div>
                    <div class="col-md-3">
                        <select class="form-select" name="ozel_alan_tipi[]" required>
                            <option value="text" ${data && data.alan_tipi === 'text' ? 'selected' : ''}>Metin</option>
                            <option value="textarea" ${data && data.alan_tipi === 'textarea' ? 'selected' : ''}>Uzun Metin</option>
                            <option value="select" ${data && data.alan_tipi === 'select' ? 'selected' : ''}>Seçim Kutusu</option>
                            <option value="resim" ${data && data.alan_tipi === 'resim' ? 'selected' : ''}>Resim</option>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <input type="text" class="form-control secenekler-input" name="ozel_alan_secenekler[]" 
                            placeholder="Seçenekler (virgülle ayırın)" 
                            value="${data && data.secenekler ? data.secenekler : ''}" 
                            style="display: ${data && data.alan_tipi === 'select' ? 'block' : 'none'}"
                            ${data && data.alan_tipi === 'select' ? 'required' : ''}>
                    </div>
                    <div class="col-md-1">
                        <button type="button" class="btn btn-danger btn-sm ozel-alan-sil">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                `;

                container.appendChild(yeniSatir);

                // Alan tipi değiştiğinde seçenekler input'unu göster/gizle
                const tipSelect = yeniSatir.querySelector('select[name="ozel_alan_tipi[]"]');
                const seceneklerInput = yeniSatir.querySelector('.secenekler-input');
                
                tipSelect.addEventListener('change', function() {
                    seceneklerInput.style.display = this.value === 'select' ? 'block' : 'none';
                    seceneklerInput.required = this.value === 'select';
                    if (this.value !== 'select') {
                        seceneklerInput.value = '';
                    }
                });

                // Silme butonu işlevi
                yeniSatir.querySelector('.ozel-alan-sil').addEventListener('click', function() {
                    Swal.fire({
                        title: 'Emin misiniz?',
                        text: "Bu özel alanı silmek istediğinizden emin misiniz?",
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#3085d6',
                        cancelButtonColor: '#d33',
                        confirmButtonText: 'Evet, sil!',
                        cancelButtonText: 'İptal'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            yeniSatir.remove();
                        }
                    });
                });

                return yeniSatir;
            }

            // Yeni özel alan ekleme butonu
            document.getElementById('yeniOzelAlanEkle')?.addEventListener('click', function() {
                const container = this.closest('.form-group').querySelector('.ozel-alanlar');
                ozelAlanSatiriEkle(container);
            });

            document.getElementById('duzenleOzelAlanEkle')?.addEventListener('click', function() {
                const container = this.closest('.form-group').querySelector('.ozel-alanlar');
                ozelAlanSatiriEkle(container);
            });

            // Düzenleme modalında özel alanları doldur
            const eskiUrunDuzenle = window.urunDuzenle;
            window.urunDuzenle = function(id) {
                eskiUrunDuzenle(id);
                
                fetch(`urunler.php?islem=getir&urunId=${id}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.urun.ozel_alanlar) {
                        const container = document.querySelector('#duzenleForm .ozel-alanlar');
                        container.innerHTML = ''; // Mevcut alanları temizle
                        
                        data.urun.ozel_alanlar.forEach(alan => {
                            ozelAlanSatiriEkle(container, alan);
                        });
                    }
                });
            };

            // Satış durumu switch kontrolü
            document.querySelectorAll('.satis-switch').forEach(switchEl => {
                switchEl.addEventListener('change', function() {
                    const urunId = this.dataset.urunId;
                    const yeniDurum = this.checked ? 1 : 0;
                    
                    const formData = new FormData();
                    formData.append('islem', 'satis_guncelle');
                    formData.append('urunId', urunId);
                    formData.append('satisDurum', yeniDurum);
                    formData.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);

                    fetch('urunler.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Başarılı!',
                                text: data.message,
                                showConfirmButton: false,
                                timer: 1500
                            });
                        } else {
                            // Hata durumunda switch'i eski haline getir
                            this.checked = !this.checked;
                            Swal.fire({
                                icon: 'error',
                                title: 'Hata!',
                                text: data.message
                            });
                        }
                    })
                    .catch(error => {
                        // Hata durumunda switch'i eski haline getir
                        this.checked = !this.checked;
                        Swal.fire({
                            icon: 'error',
                            title: 'Hata!',
                            text: 'Bir hata oluştu: ' + error.message
                        });
                    });
                });
            });
        });

        // Ürün Ekleme
        function urunKaydet() {
            // Yükleme göstergesini göster
            Swal.fire({
                title: 'Lütfen Bekleyiniz',
                text: 'Ürün kaydediliyor...',
                allowOutsideClick: false,
                showConfirmButton: false,
                willOpen: () => {
                    Swal.showLoading();
                }
            });

            const form = document.getElementById('yeniUrunForm');
            const formData = new FormData();
            
            // Form verilerini topla
            formData.append('islem', 'ekle');
            formData.append('csrf_token', form.querySelector('input[name="csrf_token"]').value);
            formData.append('urunAdi', form.querySelector('#urunAdi').value);
            
            // Seçili kategorileri al
            const selectedCategories = Array.from(form.querySelector('#kategori').selectedOptions).map(option => option.value);
            selectedCategories.forEach((categoryId, index) => {
                formData.append(`kategori[${index}]`, categoryId);
            });

            formData.append('fiyat', form.querySelector('#fiyat').value);
            formData.append('indirimliFiyat', form.querySelector('#indirimliFiyat').value || '');
            formData.append('stok', form.querySelector('#stok').value);
            formData.append('durum', form.querySelector('#durum').value);
            formData.append('aciklama', form.querySelector('#aciklama').value);

            const vitrinDurumu = form.querySelector('#urunVitrin').checked;
            formData.append('vitrinDurumu', vitrinDurumu ? '1' : '0');

            if (vitrinDurumu) {
                formData.append('vitrinSira', form.querySelector('#vitrinSira').value || '');
                formData.append('vitrinSuresi', form.querySelector('#vitrinSuresi').value || '');
            }

            // Özel alanları ekle
            const ozelAlanlar = form.querySelectorAll('.ozel-alan-satir');
            ozelAlanlar.forEach((alan, index) => {
                const alanAdi = alan.querySelector('input[name="ozel_alan_adi[]"]').value;
                const alanTipi = alan.querySelector('select[name="ozel_alan_tipi[]"]').value;
                const alanSecenekler = alan.querySelector('input[name="ozel_alan_secenekler[]"]').value;

                if (alanAdi) {
                    formData.append(`ozel_alan_adi[${index}]`, alanAdi);
                    formData.append(`ozel_alan_tipi[${index}]`, alanTipi);
                    if (alanTipi === 'select' && alanSecenekler) {
                        formData.append(`ozel_alan_secenekler[${index}]`, alanSecenekler);
                    }
                }
            });

            // Ana görsel
            const anaGorselInput = form.querySelector('#anaGorselInput');
            if (anaGorselInput.files.length > 0) {
                formData.append('anaGorsel', anaGorselInput.files[0]);
            }

            // Ek görseller
            const ekGorsellerInput = form.querySelector('#ekGorselInput');
            if (ekGorsellerInput.files.length > 0) {
                Array.from(ekGorsellerInput.files).forEach((file, index) => {
                    formData.append(`ekGorseller[${index}]`, file);
                });
            }

            fetch('urunler.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                // Yükleme göstergesini kapat
                Swal.close();
                
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Başarılı!',
                        text: data.message,
                        showConfirmButton: false,
                        timer: 1500
                    }).then(() => {
                        window.location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: data.message
                    });
                }
            })
            .catch(error => {
                // Yükleme göstergesini kapat
                Swal.close();
                
                console.error('Hata:', error);
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Bir hata oluştu. Lütfen tekrar deneyin.'
                });
            });
        }

        // Ürün Güncelleme
        function urunGuncelle() {
            // Yükleme göstergesini göster
            Swal.fire({
                title: 'Lütfen Bekleyiniz',
                text: 'Ürün güncelleniyor...',
                allowOutsideClick: false,
                showConfirmButton: false,
                willOpen: () => {
                    Swal.showLoading();
                }
            });

            const form = document.getElementById('duzenleForm');
            const formData = new FormData();

            formData.append('islem', 'guncelle');
            formData.append('csrf_token', form.querySelector('input[name="csrf_token"]').value);
            formData.append('urunId', form.querySelector('input[name="urunId"]').value);
            formData.append('urunAdi', form.querySelector('#duzenleUrunAdi').value);
            
            // Seçili kategorileri al
            const selectedCategories = Array.from(form.querySelector('#duzenleKategori').selectedOptions).map(option => option.value);
            selectedCategories.forEach((categoryId, index) => {
                formData.append(`kategori[${index}]`, categoryId);
            });

            formData.append('fiyat', form.querySelector('#duzenleFiyat').value);
            formData.append('indirimliFiyat', form.querySelector('#duzenleIndirimliFiyat').value || '');
            formData.append('stok', form.querySelector('#duzenleStok').value);
            formData.append('durum', form.querySelector('#duzenleDurum').value);
            formData.append('aciklama', form.querySelector('#duzenleAciklama').value);

            const vitrinDurumu = form.querySelector('#duzenleUrunVitrin').checked;
            formData.append('vitrinDurumu', vitrinDurumu ? '1' : '0');

            if (vitrinDurumu) {
                formData.append('vitrinSira', form.querySelector('#duzenleVitrinSira').value || '');
                formData.append('vitrinSuresi', form.querySelector('#duzenleVitrinSuresi').value || '');
            }

            // Özel alanları ekle
            const ozelAlanlar = form.querySelectorAll('.ozel-alan-satir');
            ozelAlanlar.forEach((alan, index) => {
                const alanAdi = alan.querySelector('input[name="ozel_alan_adi[]"]').value;
                const alanTipi = alan.querySelector('select[name="ozel_alan_tipi[]"]').value;
                const alanSecenekler = alan.querySelector('input[name="ozel_alan_secenekler[]"]').value;

                if (alanAdi) {
                    formData.append(`ozel_alan_adi[${index}]`, alanAdi);
                    formData.append(`ozel_alan_tipi[${index}]`, alanTipi);
                    if (alanTipi === 'select' && alanSecenekler) {
                        formData.append(`ozel_alan_secenekler[${index}]`, alanSecenekler);
                    }
                }
            });

            // Ana görsel
            const anaGorselInput = form.querySelector('#duzenleAnaGorselInput');
            if (anaGorselInput.files.length > 0) {
                formData.append('anaGorsel', anaGorselInput.files[0]);
            }

            // Ek görseller
            const ekGorsellerInput = form.querySelector('#duzenleEkGorselInput');
            if (ekGorsellerInput.files.length > 0) {
                Array.from(ekGorsellerInput.files).forEach((file, index) => {
                    formData.append(`ekGorseller[${index}]`, file);
                });
            }

            fetch('urunler.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                // Yükleme göstergesini kapat
                Swal.close();
                
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Başarılı!',
                        text: data.message,
                        showConfirmButton: false,
                        timer: 1500
                    }).then(() => {
                        window.location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: data.message
                    });
                }
            })
            .catch(error => {
                // Yükleme göstergesini kapat
                Swal.close();
                
                console.error('Hata:', error);
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Bir hata oluştu. Lütfen tekrar deneyin.'
                });
            });
        }

        // Ürün Silme
        function urunSil(id) {
            Swal.fire({
                title: 'Emin misiniz?',
                text: "Bu ürünü silmek istediğinizden emin misiniz?",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Evet, sil!',
                cancelButtonText: 'İptal'
            }).then((result) => {
                if (result.isConfirmed) {
                    const formData = new FormData();
                    formData.append('islem', 'tekil_sil');
                    formData.append('urunId', id);
                    formData.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);

                    fetch('urunler.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Başarılı!',
                                text: data.message,
                                showConfirmButton: false,
                                timer: 1500
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Hata!',
                                text: data.message
                            });
                        }
                    })
                    .catch(error => {
                        console.error('Hata:', error);
                        Swal.fire({
                            icon: 'error',
                            title: 'Hata!',
                            text: 'Bir hata oluştu: ' + error.message
                        });
                    });
                }
            });
        }

        // Resim önizleme fonksiyonu
        function setupImagePreview(inputId, previewClass) {
            const input = document.getElementById(inputId);
            if (!input) return;

            input.addEventListener('change', function() {
                const preview = this.closest('.form-group').querySelector('.' + previewClass);
                if (this.files && this.files[0]) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        preview.querySelector('img').src = e.target.result;
                        preview.style.display = 'block';
                    }
                    reader.readAsDataURL(this.files[0]);
                }
            });

            // Resim kaldırma
            const removeButton = document.querySelector('.' + previewClass + ' .remove-main-image');
            if (removeButton) {
                removeButton.addEventListener('click', function() {
                    input.value = '';
                    this.closest('.' + previewClass).style.display = 'none';
                });
            }
        }

        // Çoklu resim önizleme
        function setupMultipleImagePreview(inputId, previewClass) {
            const input = document.getElementById(inputId);
            if (!input) return;

            let selectedFiles = new DataTransfer();

            input.addEventListener('change', function() {
                const preview = this.closest('.form-group').querySelector('.' + previewClass);
                preview.innerHTML = '';
                
                // Mevcut dosyaları DataTransfer nesnesine ekle
                if (this.files) {
                    Array.from(this.files).forEach(file => {
                        selectedFiles.items.add(file);
                    });
                }

                // Tüm seçili dosyaları göster
                Array.from(selectedFiles.files).forEach((file, index) => {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        preview.innerHTML += `
                            <div class="col-4">
                                <div class="position-relative">
                                    <img src="${e.target.result}" class="img-fluid rounded" alt="Ek görsel ${index + 1}">
                                    <button type="button" class="btn btn-sm btn-danger remove-image" data-index="${index}" style="position: absolute; top: 5px; right: 5px;">
                                        <i class="bi bi-x"></i>
                                    </button>
                                </div>
                            </div>
                        `;
                    }
                    reader.readAsDataURL(file);
                });

                // Input'un files özelliğini güncelle
                this.files = selectedFiles.files;
            });

            // Tekil resim kaldırma
            document.addEventListener('click', function(e) {
                if (e.target.closest('.remove-image')) {
                    const button = e.target.closest('.remove-image');
                    const resimUrl = button.dataset.image;
                    
                    if (resimUrl) {
                        // Mevcut bir resmi silme
                        const formData = new FormData();
                        formData.append('islem', 'resim_sil');
                        formData.append('resim_url', resimUrl);
                        formData.append('csrf_token', document.querySelector('#yeniUrunForm input[name="csrf_token"]').value);
                        
                        fetch('urunler.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                button.closest('.col-4').remove();
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Hata!',
                                    text: data.message
                                });
                            }
                        })
                        .catch(error => {
                            console.error('Hata:', error);
                            Swal.fire({
                                icon: 'error',
                                title: 'Hata!',
                                text: 'Resim silinirken bir hata oluştu'
                            });
                        });
                    } else {
                        // Yeni eklenmiş ama henüz kaydedilmemiş bir resmi silme
                        const index = parseInt(button.dataset.index);
                        button.closest('.col-4').remove();

                        // Yeni bir DataTransfer nesnesi oluştur
                        const newFiles = new DataTransfer();
                        
                        // Seçili dosyaları güncelle (silinen hariç)
                        Array.from(selectedFiles.files).forEach((file, i) => {
                            if (i !== index) {
                                newFiles.items.add(file);
                            }
                        });
                        
                        // DataTransfer nesnesini güncelle
                        selectedFiles = newFiles;
                        
                        // Input'un files özelliğini güncelle
                        input.files = selectedFiles.files;

                        // Kalan resimlerin indekslerini güncelle
                        const remainingButtons = document.querySelectorAll('.remove-image');
                        remainingButtons.forEach((btn, i) => {
                            btn.dataset.index = i;
                        });
                    }
                }
            });
        }

        // Teslimat Saatleri İşlemleri
document.addEventListener('DOMContentLoaded', function() {
    const teslimatSaatleriModal = document.getElementById('teslimatSaatleriModal');
    const teslimatSaatleriListe = document.getElementById('teslimatSaatleriListe');
    const yeniSaatEkle = document.getElementById('yeniSaatEkle');

    // Modal açıldığında mevcut saatleri yükle
    teslimatSaatleriModal?.addEventListener('show.bs.modal', function() {
        loadTeslimatSaatleri();
    });

    // Yeni saat aralığı ekleme
    yeniSaatEkle?.addEventListener('click', function() {
        const yeniSaatHTML = createSaatAraligi();
        teslimatSaatleriListe.insertAdjacentHTML('beforeend', yeniSaatHTML);
        
        // Yeni eklenen satırın kaydet butonuna event listener ekle
        const yeniSatir = teslimatSaatleriListe.lastElementChild;
        setupSaatEventListeners(yeniSatir);
    });

    // Saat aralığı HTML'i oluştur
    function createSaatAraligi(data = null) {
        return `
            <div class="list-group-item d-flex align-items-center gap-2" ${data ? `data-id="${data.id}"` : ''}>
                <div class="row w-100 align-items-center">
                    <div class="col">
                        <div class="input-group input-group-sm">
                            <input type="time" class="form-control baslangic-saat" value="${data ? data.baslangic_saat : ''}" required>
                            <span class="input-group-text">-</span>
                            <input type="time" class="form-control bitis-saat" value="${data ? data.bitis_saat : ''}" required>
                        </div>
                    </div>
                    <div class="col-auto">
                        <button type="button" class="btn btn-sm btn-success kaydet-btn" ${data ? 'style="display:none"' : ''}>
                            <i class="bi bi-check-lg"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-danger sil-btn">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </div>
            </div>
        `;
    }

    // Saat aralığı event listener'ları
    function setupSaatEventListeners(satirElement) {
        const kaydetBtn = satirElement.querySelector('.kaydet-btn');
        const silBtn = satirElement.querySelector('.sil-btn');
        const inputs = satirElement.querySelectorAll('input');

        // Input değişikliklerini izle
        inputs.forEach(input => {
            input.addEventListener('change', () => {
                kaydetBtn.style.display = 'inline-block';
            });
        });

        // Kaydet butonu
        kaydetBtn?.addEventListener('click', function() {
            const baslangicSaat = satirElement.querySelector('.baslangic-saat').value;
            const bitisSaat = satirElement.querySelector('.bitis-saat').value;

            if (!baslangicSaat || !bitisSaat) {
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Lütfen başlangıç ve bitiş saatlerini doldurun.'
                });
                return;
            }

            const formData = new FormData();
            formData.append('islem', 'teslimat_saati_ekle');
            formData.append('baslangic_saat', baslangicSaat);
            formData.append('bitis_saat', bitisSaat);
            formData.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);

            if (satirElement.dataset.id) {
                formData.append('id', satirElement.dataset.id);
            }

            fetch('urunler.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    kaydetBtn.style.display = 'none';
                    if (data.id) {
                        satirElement.dataset.id = data.id;
                    }
                    Swal.fire({
                        icon: 'success',
                        title: 'Başarılı!',
                        text: data.message,
                        showConfirmButton: false,
                        timer: 1500
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: data.message
                    });
                }
            })
            .catch(error => {
                console.error('Hata:', error);
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Bir hata oluştu.'
                });
            });
        });

        // Sil butonu
        silBtn?.addEventListener('click', function() {
            Swal.fire({
                title: 'Emin misiniz?',
                text: "Bu saat aralığını silmek istediğinizden emin misiniz?",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Evet, sil!',
                cancelButtonText: 'İptal'
            }).then((result) => {
                if (result.isConfirmed) {
                    if (satirElement.dataset.id) {
                        const formData = new FormData();
                        formData.append('islem', 'teslimat_saati_sil');
                        formData.append('id', satirElement.dataset.id);
                        formData.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);

                        fetch('urunler.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                satirElement.remove();
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Başarılı!',
                                    text: data.message,
                                    showConfirmButton: false,
                                    timer: 1500
                                });
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Hata!',
                                    text: data.message
                                });
                            }
                        });
                    } else {
                        satirElement.remove();
                    }
                }
            });
        });
    }

    // Mevcut teslimat saatlerini yükle
    function loadTeslimatSaatleri() {
        fetch('urunler.php?islem=teslimat_saatleri_getir')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                teslimatSaatleriListe.innerHTML = '';
                data.saatler.forEach(saat => {
                    const saatHTML = createSaatAraligi(saat);
                    teslimatSaatleriListe.insertAdjacentHTML('beforeend', saatHTML);
                    setupSaatEventListeners(teslimatSaatleriListe.lastElementChild);
                });
            }
        })
        .catch(error => {
            console.error('Hata:', error);
        });
    }
});

        // Toplu işlemler
        function setupBulkActions() {
            const selectAll = document.querySelector('.select-all');
            const bulkActions = document.querySelector('.bulk-actions');
            const selectedCount = document.querySelector('.selected-count');

            // Tümünü seç/kaldır
            selectAll?.addEventListener('change', function() {
                const visibleRows = Array.from(document.querySelectorAll('.table tbody tr')).filter(row => row.style.display !== 'none');
                visibleRows.forEach(row => {
                    const checkbox = row.querySelector('.select-item');
                    if (checkbox) {
                        checkbox.checked = this.checked;
                    }
                });
                updateBulkActionsVisibility();
            });

            // Tekil seçimler
            document.querySelectorAll('.select-item').forEach(item => {
                item.addEventListener('change', function() {
                    const visibleRows = Array.from(document.querySelectorAll('.table tbody tr')).filter(row => row.style.display !== 'none');
                    const visibleCheckboxes = visibleRows.map(row => row.querySelector('.select-item'));
                    const allChecked = visibleCheckboxes.every(checkbox => checkbox.checked);
                    const anyChecked = visibleCheckboxes.some(checkbox => checkbox.checked);
                    
                    selectAll.checked = allChecked;
                    selectAll.indeterminate = anyChecked && !allChecked;
                    
                    updateBulkActionsVisibility();
                });
            });

            // Toplu işlem butonları
            document.querySelector('.bulk-activate')?.addEventListener('click', () => bulkUpdate('aktif'));
            document.querySelector('.bulk-deactivate')?.addEventListener('click', () => bulkUpdate('pasif'));
            document.querySelector('.bulk-delete')?.addEventListener('click', () => bulkUpdate('sil'));

            function updateBulkActionsVisibility() {
                // Sadece görünür satırlardaki seçili checkbox'ları say
                const visibleCheckedItems = Array.from(document.querySelectorAll('.table tbody tr'))
                    .filter(row => row.style.display !== 'none')
                    .map(row => row.querySelector('.select-item'))
                    .filter(checkbox => checkbox && checkbox.checked);

                if (visibleCheckedItems.length > 0) {
                    bulkActions.style.display = 'block';
                    selectedCount.textContent = visibleCheckedItems.length + ' ürün seçildi';
                } else {
                    bulkActions.style.display = 'none';
                }
            }

            function bulkUpdate(islemTipi) {
                // Sadece görünür satırlardaki seçili checkbox'ların değerlerini al
                const visibleCheckedItems = Array.from(document.querySelectorAll('.table tbody tr'))
                    .filter(row => row.style.display !== 'none')
                    .map(row => row.querySelector('.select-item'))
                    .filter(checkbox => checkbox && checkbox.checked);

                const urunIds = visibleCheckedItems.map(item => item.value);

                if (urunIds.length === 0) return;

                let confirmMessage = '';
                switch(islemTipi) {
                    case 'aktif':
                        confirmMessage = 'Seçili ürünleri aktif yapmak istediğinizden emin misiniz?';
                        break;
                    case 'pasif':
                        confirmMessage = 'Seçili ürünleri pasif yapmak istediğinizden emin misiniz?';
                        break;
                    case 'sil':
                        confirmMessage = 'Seçili ürünleri silmek istediğinizden emin misiniz?';
                        break;
                }

                Swal.fire({
                    title: 'Emin misiniz?',
                    text: confirmMessage,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'Evet',
                    cancelButtonText: 'İptal'
                }).then((result) => {
                    if (result.isConfirmed) {
                        const formData = new FormData();
                        formData.append('islem', 'toplu_guncelle');
                        formData.append('islemTipi', islemTipi);
                        formData.append('urunIds', JSON.stringify(urunIds));
                        formData.append('csrf_token', document.querySelector('#yeniUrunForm input[name="csrf_token"]').value);

                        fetch('urunler.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                let icon = data.warning ? 'warning' : 'success';
                                Swal.fire({
                                    icon: icon,
                                    title: data.warning ? 'Kısmen Başarılı!' : 'Başarılı!',
                                    text: data.message,
                                    showConfirmButton: true,
                                    confirmButtonText: 'Tamam'
                                }).then(() => {
                                    location.reload();
                                });
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Hata!',
                                    text: data.message
                                });
                            }
                        })
                        .catch(error => {
                            Swal.fire({
                                icon: 'error',
                                title: 'Hata!',
                                text: 'Bir hata oluştu: ' + error.message
                            });
                        });
                    }
                });
            }
        }

        // Satışları Toplu Açma/Kapama
        document.getElementById('satislarKapatBtn')?.addEventListener('click', function() {
            const durum = document.getElementById('satisDurumu').checked;
            
            const formData = new FormData();
            formData.append('islem', 'satislar_guncelle');
            formData.append('durum', durum ? '1' : '0');
            formData.append('csrf_token', document.querySelector('#yeniUrunForm input[name="csrf_token"]').value);

            fetch('urunler.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Başarılı!',
                        text: data.message,
                        showConfirmButton: false,
                        timer: 1500
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: data.message
                    });
                }
            });
        });

        // Toplu Fiyat Güncelleme
        document.getElementById('topluFiyatGuncelleBtn')?.addEventListener('click', function() {
            const tip = document.querySelector('input[name="guncellemeTipi"]:checked').value;
            const islem = document.querySelector('input[name="islemTipi"]:checked').value;
            const deger = document.getElementById('guncellemeDegeri').value;

            if (!deger) {
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Lütfen bir değer girin'
                });
                return;
            }

            // Onay mesajı oluştur
            let confirmMessage = '';
            if (tip === 'yuzde') {
                confirmMessage = `Tüm ürünlerin fiyatını %${deger} oranında ${islem === 'artir' ? 'artırmak' : 'azaltmak'} istediğinizden emin misiniz?`;
            } else {
                confirmMessage = `Tüm ürünlerin fiyatını ${deger}₺ ${islem === 'artir' ? 'artırmak' : 'azaltmak'} istediğinizden emin misiniz?`;
            }

            Swal.fire({
                title: 'Emin misiniz?',
                text: confirmMessage,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Evet',
                cancelButtonText: 'İptal'
            }).then((result) => {
                if (result.isConfirmed) {
                    const formData = new FormData();
                    formData.append('islem', 'toplu_fiyat_guncelle');
                    formData.append('guncellemeTipi', tip);
                    formData.append('islemTipi', islem);
                    formData.append('guncellemeDegeri', deger);
                    formData.append('csrf_token', document.querySelector('#yeniUrunForm input[name="csrf_token"]').value);

                    fetch('urunler.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Başarılı!',
                                text: data.message,
                                showConfirmButton: false,
                                timer: 1500
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Hata!',
                                text: data.message
                            });
                        }
                    })
                    .catch(error => {
                        Swal.fire({
                            icon: 'error',
                            title: 'Hata!',
                            text: 'Bir hata oluştu: ' + error.message
                        });
                    });
                }
            });
        });

        // Güncelleme tipi değiştiğinde birim metnini güncelle
        document.querySelectorAll('input[name="guncellemeTipi"]').forEach(radio => {
            radio.addEventListener('change', function() {
                document.getElementById('birimText').textContent = this.value === 'yuzde' ? '%' : '₺';
            });
        });

        // Ürün Düzenleme
        function urunDuzenle(id) {
            // Hidden input ekle (eğer yoksa)
            let hiddenInput = document.querySelector('#duzenleForm input[name="urunId"]');
            if (!hiddenInput) {
                hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'urunId';
                document.querySelector('#duzenleForm').appendChild(hiddenInput);
            }

            fetch(`urunler.php?islem=getir&urunId=${id}`)
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    const urun = data.urun;
                    
                    // Form elemanlarını doldur
                    hiddenInput.value = id;
                    document.querySelector('#duzenleUrunAdi').value = urun.urun_adi || '';
                    document.querySelector('#duzenleFiyat').value = urun.fiyat || '';
                    document.querySelector('#duzenleIndirimliFiyat').value = urun.indirimli_fiyat || '';
                    document.querySelector('#duzenleStok').value = urun.stok_miktari || '';
                    document.querySelector('#duzenleDurum').value = urun.durum || '1';
                    document.querySelector('#duzenleAciklama').value = urun.aciklama || '';
                    
                    // Vitrin durumunu ayarla
                    const vitrinCheckbox = document.querySelector('#duzenleUrunVitrin');
                    vitrinCheckbox.checked = urun.vitrin_durumu == 1;
                    
                    // Vitrin detaylarını göster/gizle ve doldur
                    const vitrinDetay = document.querySelectorAll('#duzenleForm .vitrin-detay');
                    vitrinDetay.forEach(el => {
                        el.style.display = vitrinCheckbox.checked ? 'block' : 'none';
                    });
                    
                    if (vitrinCheckbox.checked) {
                        document.querySelector('#duzenleVitrinSira').value = urun.vitrin_sirasi || '';
                        document.querySelector('#duzenleVitrinSuresi').value = urun.vitrin_bitis_tarihi || '';
                    }
                    
                    // Kategorileri seç
                    const kategoriSelect = document.querySelector('#duzenleKategori');
                    if (kategoriSelect) {
                        Array.from(kategoriSelect.options).forEach(option => {
                            option.selected = urun.kategori_ids && urun.kategori_ids.includes(parseInt(option.value));
                        });
                    }
                    
                    // Ana görsel önizleme
                    const mainImagePreview = document.querySelector('#duzenleForm .main-image-preview');
                    if (mainImagePreview) {
                        const img = mainImagePreview.querySelector('img');
                        if (urun.resim_url && img) {
                            img.src = '../' + urun.resim_url;
                            mainImagePreview.style.display = 'block';
                        } else {
                            mainImagePreview.style.display = 'none';
                        }
                    }
                    
                    // Ek görseller önizleme
                    const additionalImagesPreview = document.querySelector('#duzenleForm .additional-images-preview');
                    if (additionalImagesPreview) {
                        additionalImagesPreview.innerHTML = '';
                        if (urun.ek_gorseller && urun.ek_gorseller.length > 0) {
                            urun.ek_gorseller.forEach((resim, index) => {
                                additionalImagesPreview.innerHTML += `
                                    <div class="col-4">
                                        <div class="position-relative">
                                            <img src="../${resim}" class="img-fluid rounded" alt="Ek görsel ${index + 1}">
                                            <button type="button" class="btn btn-sm btn-danger remove-image" data-image="${resim}" style="position: absolute; top: 5px; right: 5px;">
                                                <i class="bi bi-x"></i>
                                            </button>
                                        </div>
                                    </div>
                                `;
                            });
                        }
                    }
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: data.message || 'Ürün bilgileri alınamadı'
                    });
                }
            })
            .catch(error => {
                console.error('Hata:', error);
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Ürün bilgileri alınırken bir hata oluştu: ' + error.message
                });
            });
        }

        // Satışlar modalı açıldığında mevcut durumu kontrol et
        document.getElementById('satislarKapatModal').addEventListener('show.bs.modal', function () {
            fetch('urunler.php?islem=satis_durum_kontrol')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('satisDurumu').checked = data.satis_acik;
                        // Buton metnini güncelle
                        document.getElementById('satislarDurumText').textContent = data.satis_acik ? 'Satışları Kapat' : 'Satışları Aç';
                        document.getElementById('satislarDurumBtn').classList.toggle('btn-outline-danger', data.satis_acik);
                        document.getElementById('satislarDurumBtn').classList.toggle('btn-outline-success', !data.satis_acik);
                    }
                })
                .catch(error => {
                    console.error('Hata:', error);
                });
        });

        // Sayfa yüklendiğinde satış durumunu kontrol et
        document.addEventListener('DOMContentLoaded', function() {
            fetch('urunler.php?islem=satis_durum_kontrol')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Buton metnini güncelle
                        document.getElementById('satislarDurumText').textContent = data.satis_acik ? 'Satışları Kapat' : 'Satışları Aç';
                        document.getElementById('satislarDurumBtn').classList.toggle('btn-outline-danger', data.satis_acik);
                        document.getElementById('satislarDurumBtn').classList.toggle('btn-outline-success', !data.satis_acik);
                    }
                })
                .catch(error => {
                    console.error('Hata:', error);
                });
        });
    </script>
</body>
</html>
