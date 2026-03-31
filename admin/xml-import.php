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
        header("Location: xml-import.php?hata=csrf");
        exit;
    }
}

// XML dosyasını oku
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>XML Import - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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

            <!-- XML Import -->
            <div class="content">
                <div class="row">
                    <div class="col-12">
                        <div class="card shadow-sm border-0">
                            <div class="card-header bg-gradient-primary py-3">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-file-earmark-code fs-3 me-2"></i>
                                    <div>
                                        <h5 class="mb-0">XML İçeri Aktar</h5>
                                        <small class="text-purple-50">XML Belgesindeki ürünleri içeri aktar.</small>
                                    </div>
                                </div>
                            </div>
                            <div class="card-body p-4">
                                <form action="" method="POST" enctype="multipart/form-data" class="row">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    
                                    <!-- XML Belge URL -->
                                    <div class="col-12">
                                        <div class="form-group mb-4">
                                            <label class="form-label fw-500">XML Belge URL</label>
                                            <input type="url" class="form-control shadow-none" name="xml_url" placeholder="https://www." />
                                            <div class="form-text bg-light rounded p-2 mt-2 small">
                                                <i class="bi bi-info-circle me-1"></i>
                                                XML Belgesinin URL'si.
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Ana Ürün Etiketi -->
                                    <div class="col-12">
                                        <div class="form-group mb-4">
                                            <label class="form-label fw-500">Ana Ürün Etiketi</label>
                                            <input type="text" class="form-control shadow-none" name="ana_etiket" value="<urun>" />
                                            <div class="form-text bg-light rounded p-2 mt-2 small">
                                                <i class="bi bi-info-circle me-1"></i>
                                                XML belgesinde ürünlerin döndüğü etiket ismi.
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Ürün Adı -->
                                    <div class="col-12">
                                        <div class="form-group mb-4">
                                            <label class="form-label fw-500">Ürün Adı</label>
                                            <input type="text" class="form-control shadow-none" name="urun_adi" value="<ad>" />
                                            <div class="form-text bg-light rounded p-2 mt-2 small">
                                                <i class="bi bi-info-circle me-1"></i>
                                                XML belgesindeki ürün başlık etiketi.
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Ürün Stok Sayısı -->
                                    <div class="col-12">
                                        <div class="form-group mb-4">
                                            <label class="form-label fw-500">Ürün Stok Sayısı</label>
                                            <input type="text" class="form-control shadow-none" name="urun_stok" value="<stok_miktari>" />
                                            <div class="form-text bg-light rounded p-2 mt-2 small">
                                                <i class="bi bi-info-circle me-1"></i>
                                                XML belgesindeki ürün stok etiketi.
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Ürün Fiyatı -->
                                    <div class="col-12">
                                        <div class="form-group mb-4">
                                            <label class="form-label fw-500">Ürün Fiyatı</label>
                                            <input type="text" class="form-control shadow-none" name="urun_fiyat" value="<fiyat>" />
                                            <div class="form-text bg-light rounded p-2 mt-2 small">
                                                <i class="bi bi-info-circle me-1"></i>
                                                XML belgesindeki ürün fiyat etiketi.
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Ürün Açıklaması -->
                                    <div class="col-12">
                                        <div class="form-group mb-4">
                                            <label class="form-label fw-500">Ürün Açıklaması</label>
                                            <input type="text" class="form-control shadow-none" name="urun_aciklama" value="<aciklama>" />
                                            <div class="form-text bg-light rounded p-2 mt-2 small">
                                                <i class="bi bi-info-circle me-1"></i>
                                                XML belgesindeki ürün açıklama etiketi.
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Ürün Resimleri -->
                                    <div class="col-12">
                                        <div class="form-group mb-4">
                                            <label class="form-label fw-500">Ürün Resmi</label>
                                            <input type="text" class="form-control shadow-none" name="urun_resim" value="<resim>" />
                                            <div class="form-text bg-light rounded p-2 mt-2 small">
                                                <i class="bi bi-info-circle me-1"></i>
                                                XML belgesindeki ürün resmi etiketi.
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Ürün Kategorisi -->
                                    <div class="col-12">
                                        <div class="form-group mb-4">
                                            <label class="form-label fw-500">Ürün Kategorisi</label>
                                            <input type="text" class="form-control shadow-none" name="urun_kategori" value="<kategoriler>" />
                                            <div class="form-text bg-light rounded p-2 mt-2 small">
                                                <i class="bi bi-info-circle me-1"></i>
                                                XML belgesindeki ürün kategori etiketi. Fazla ise virgül ile ayrılmış kategoriler olmalıdır. Örnek: <kategoriler>Kategori1,Kategori2,Kategori3</kategoriler>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-12">
                                        <button type="submit" class="btn btn-primary btn-lg w-100">
                                            <i class="bi bi-cloud-arrow-down-fill me-2"></i>Ürünleri İçeri Aktar
                                        </button>
                                    </div>
                                </form>

                                <?php
                                if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                                    try {
                                        // XML URL'den veri çekme
                                        $xml_url = filter_var($_POST['xml_url'], FILTER_SANITIZE_URL);
                                        
                                        if (!filter_var($xml_url, FILTER_VALIDATE_URL)) {
                                            throw new Exception('Geçerli bir URL giriniz.');
                                        }

                                        // cURL ile XML verilerini çek
                                        $ch = curl_init();
                                        curl_setopt($ch, CURLOPT_URL, $xml_url);
                                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                                        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                                        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
                                        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
                                        
                                        $xml_content = curl_exec($ch);
                                        
                                        if (curl_errno($ch)) {
                                            throw new Exception('XML dosyası çekilemedi: ' . curl_error($ch));
                                        }
                                        
                                        curl_close($ch);
                                        
                                        if (empty($xml_content)) {
                                            throw new Exception('XML içeriği boş geldi.');
                                        }

                                        // XML içeriğini kontrol et
                                        libxml_use_internal_errors(true);
                                        $xml = simplexml_load_string($xml_content);
                                        
                                        if ($xml === false) {
                                            $errors = libxml_get_errors();
                                            libxml_clear_errors();
                                            $error_msg = '';
                                            foreach ($errors as $error) {
                                                $error_msg .= "XML Hata satır {$error->line}: {$error->message}\n";
                                            }
                                            throw new Exception('XML formatı hatalı: ' . $error_msg);
                                        }

                                        $ana_etiket = trim($_POST['ana_etiket'], '<>');
                                        $basarili = 0;
                                        $hatali = 0;

                                        // Toplam ürün sayısını al
                                        $toplam_urun = count($xml->{$ana_etiket});
                                        
                                        // İşlem başlangıç bildirimi
                                        echo '<script>
                                        Swal.fire({
                                            title: "XML İçe Aktarma",
                                            html: "İşlem başlatılıyor...",
                                            allowOutsideClick: false,
                                            allowEscapeKey: false,
                                            showConfirmButton: false,
                                            didOpen: () => {
                                                Swal.showLoading();
                                            }
                                        });
                                        </script>';
                                        ob_flush();
                                        flush();

                                        $current_index = 0;
                                        foreach ($xml->{$ana_etiket} as $urun) {
                                            $current_index++;
                                            try {
                                                // Anlık durum güncelleme
                                                echo '<script>
                                                Swal.update({
                                                    html: "Ürün işleniyor: ' . $current_index . '/' . $toplam_urun . '<br>Başarılı: ' . $basarili . '<br>Hatalı: ' . $hatali . '"
                                                });
                                                </script>';
                                                ob_flush();
                                                flush();

                                                // Etiketleri al
                                                $urun_adi_tag = trim($_POST['urun_adi'], '<>');
                                                $urun_stok_tag = trim($_POST['urun_stok'], '<>');
                                                $urun_fiyat_tag = trim($_POST['urun_fiyat'], '<>');
                                                $urun_aciklama_tag = trim($_POST['urun_aciklama'], '<>');
                                                $urun_resim_tag = trim($_POST['urun_resim'], '<>');
                                                $urun_kategori_tag = trim($_POST['urun_kategori'], '<>');
                                                
                                                // Son ürün kodunu al
                                                $son_kod_query = "SELECT urun_kodu FROM urunler WHERE urun_kodu LIKE 'CK%' ORDER BY urun_id DESC LIMIT 1";
                                                $stmt = $db->prepare($son_kod_query);
                                                $stmt->execute();
                                                $son_kod = $stmt->fetchColumn();
                                                
                                                if ($son_kod) {
                                                    $son_numara = intval(substr($son_kod, 2));
                                                    $yeni_numara = $son_numara + 1;
                                                } else {
                                                    $yeni_numara = 1;
                                                }
                                                
                                                $urun_kodu = 'CK' . str_pad($yeni_numara, 3, '0', STR_PAD_LEFT);
                                                
                                                // Verileri al
                                                $urun_adi = htmlspecialchars((string)$urun->{$urun_adi_tag});
                                                $stok = intval($urun->{$urun_stok_tag});
                                                $fiyat = floatval($urun->{$urun_fiyat_tag});
                                                $aciklama = htmlspecialchars((string)$urun->{$urun_aciklama_tag});
                                                
                                                // Resmi indir ve kaydet
                                                $resim_url_xml = (string)$urun->{$urun_resim_tag};
                                                $resim_url = '';
                                                
                                                if (!empty($resim_url_xml)) {
                                                    // cURL ile resmi indir
                                                    $ch = curl_init();
                                                    curl_setopt($ch, CURLOPT_URL, $resim_url_xml);
                                                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                                                    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                                                    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
                                                    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
                                                    
                                                    $resim_data = curl_exec($ch);
                                                    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                                                    
                                                    if (!curl_errno($ch) && $http_code == 200 && !empty($resim_data)) {
                                                        $content_type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
                                                        $uzanti = '';
                                                        
                                                        // Content type'a göre uzantı belirle
                                                        switch($content_type) {
                                                            case 'image/jpeg':
                                                            case 'image/jpg':
                                                                $uzanti = 'jpg';
                                                                break;
                                                            case 'image/png':
                                                                $uzanti = 'png';
                                                                break;
                                                            case 'image/webp':
                                                                $uzanti = 'webp';
                                                                break;
                                                        }
                                                        
                                                        // Eğer content type'dan uzantı belirlenemezse URL'den almayı dene
                                                        if (empty($uzanti)) {
                                                            $path_info = pathinfo($resim_url_xml);
                                                            if (isset($path_info['extension'])) {
                                                                $uzanti = strtolower($path_info['extension']);
                                                            }
                                                        }
                                                        
                                                        if (!empty($uzanti) && in_array($uzanti, ['jpg', 'jpeg', 'png', 'webp'])) {
                                                            // Uploads klasörünün varlığını kontrol et
                                                            $upload_dir = '../uploads/urunler/';
                                                            if (!file_exists($upload_dir)) {
                                                                mkdir($upload_dir, 0755, true);
                                                            }
                                                            
                                                            $resim_adi = 'urun_' . time() . '_' . uniqid() . '.' . $uzanti;
                                                            $resim_yolu = $upload_dir . $resim_adi;
                                                            
                                                            if (file_put_contents($resim_yolu, $resim_data)) {
                                                                $resim_url = 'uploads/urunler/' . $resim_adi;
                                                                
                                                                // Resim boyutlarını kontrol et ve gerekirse yeniden boyutlandır
                                                                list($width, $height) = getimagesize($resim_yolu);
                                                                if ($width > 800 || $height > 800) {
                                                                    $image = null;
                                                                    
                                                                    switch($uzanti) {
                                                                        case 'jpg':
                                                                        case 'jpeg':
                                                                            $image = imagecreatefromjpeg($resim_yolu);
                                                                            break;
                                                                        case 'png':
                                                                            $image = imagecreatefrompng($resim_yolu);
                                                                            break;
                                                                        case 'webp':
                                                                            $image = imagecreatefromwebp($resim_yolu);
                                                                            break;
                                                                    }
                                                                    
                                                                    if ($image) {
                                                                        $ratio = min(600/$width, 800/$height);
                                                                        $new_width = round($width * $ratio);
                                                                        $new_height = round($height * $ratio);
                                                                        
                                                                        $new_image = imagecreatetruecolor($new_width, $new_height);
                                                                        
                                                                        // PNG ve WebP için şeffaflığı koru
                                                                        if ($uzanti == 'png' || $uzanti == 'webp') {
                                                                            imagealphablending($new_image, false);
                                                                            imagesavealpha($new_image, true);
                                                                        }
                                                                        
                                                                        imagecopyresampled($new_image, $image, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
                                                                        
                                                                        switch($uzanti) {
                                                                            case 'jpg':
                                                                            case 'jpeg':
                                                                                imagejpeg($new_image, $resim_yolu, 90);
                                                                                break;
                                                                            case 'png':
                                                                                imagepng($new_image, $resim_yolu, 9);
                                                                                break;
                                                                            case 'webp':
                                                                                imagewebp($new_image, $resim_yolu, 90);
                                                                                break;
                                                                        }
                                                                        
                                                                        imagedestroy($image);
                                                                        imagedestroy($new_image);
                                                                    }
                                                                }
                                                            }
                                                        }
                                                    }
                                                    curl_close($ch);
                                                }

                                                // Veritabanına ekle
                                                $sql = "INSERT INTO urunler (urun_adi, urun_kodu, fiyat, stok_miktari, aciklama, resim_url, durum, satis) 
                                                        VALUES (:urun_adi, :urun_kodu, :fiyat, :stok, :aciklama, :resim_url, 1, 1)";
                                                
                                                $stmt = $db->prepare($sql);
                                                $stmt->execute([
                                                    ':urun_adi' => $urun_adi,
                                                    ':urun_kodu' => $urun_kodu,
                                                    ':fiyat' => $fiyat,
                                                    ':stok' => $stok,
                                                    ':aciklama' => $aciklama,
                                                    ':resim_url' => $resim_url
                                                ]);

                                                $urun_id = $db->lastInsertId();

                                                // Kategori işlemleri
                                                $kategori_adi = htmlspecialchars((string)$urun->{$urun_kategori_tag});
                                                if (!empty($kategori_adi)) {
                                                    // Kategorileri virgülle ayır
                                                    $kategoriler = array_map('trim', explode(',', $kategori_adi));
                                                    
                                                    foreach ($kategoriler as $kategori) {
                                                        if (!empty($kategori)) {
                                                            // Önce kategoriyi kontrol et
                                                            $kategori_query = "SELECT kategori_id FROM kategoriler WHERE kategori_adi = :kategori_adi AND durum = 1";
                                                            $stmt = $db->prepare($kategori_query);
                                                            $stmt->execute(['kategori_adi' => $kategori]);
                                                            $kategori_id = $stmt->fetchColumn();

                                                            // Kategori yoksa oluştur
                                                            if (!$kategori_id) {
                                                                $kategori_ekle = "INSERT INTO kategoriler (kategori_adi, durum) VALUES (:kategori_adi, 1)";
                                                                $stmt = $db->prepare($kategori_ekle);
                                                                $stmt->execute(['kategori_adi' => $kategori]);
                                                                $kategori_id = $db->lastInsertId();

                                                                // Kategori log
                                                                $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
                                                                $stmt = $db->prepare($log_query);
                                                                $stmt->execute([
                                                                    'admin_id' => $_SESSION['admin_id'],
                                                                    'islem' => 'XML import - Yeni kategori eklendi: ' . $kategori,
                                                                    'ip' => $_SERVER['REMOTE_ADDR']
                                                                ]);
                                                            }

                                                            // Ürün-kategori ilişkisini kur
                                                            $urun_kategori_sql = "INSERT INTO urun_kategoriler (urun_id, kategori_id) VALUES (:urun_id, :kategori_id)";
                                                            $stmt = $db->prepare($urun_kategori_sql);
                                                            $stmt->execute([
                                                                ':urun_id' => $urun_id,
                                                                ':kategori_id' => $kategori_id
                                                            ]);
                                                        }
                                                    }
                                                }

                                                // Log kaydı
                                                $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
                                                $stmt = $db->prepare($log_query);
                                                $stmt->execute([
                                                    'admin_id' => $_SESSION['admin_id'],
                                                    'islem' => 'XML import: ' . $urun_adi . ' (Kategori: ' . $kategori_adi . ')',
                                                    'ip' => $_SERVER['REMOTE_ADDR']
                                                ]);
                                                
                                                $basarili++;
                                            } catch (Exception $e) {
                                                $hatali++;
                                                error_log("XML Import Hatası: " . $e->getMessage());
                                            }
                                        }

                                        // Final bildirim
                                        echo '<script>
                                        Swal.fire({
                                            title: "XML İçe Aktarma Tamamlandı",
                                            html: "Toplam: ' . $toplam_urun . ' ürün<br>Başarılı: ' . $basarili . ' ürün<br>Hatalı: ' . $hatali . ' ürün",
                                            icon: "success",
                                            confirmButtonText: "Tamam"
                                        }).then((result) => {
                                            if (result.isConfirmed) {
                                                window.location.reload();
                                            }
                                        });
                                        </script>';
                                        ob_flush();
                                        flush();
                                        exit;

                                    } catch (Exception $e) {
                                        echo '<script>
                                        Swal.fire({
                                            title: "Hata!",
                                            text: "' . $e->getMessage() . '",
                                            icon: "error",
                                            confirmButtonText: "Tamam"
                                        });
                                        </script>';
                                        ob_flush();
                                        flush();
                                        exit;
                                    }
                                }
                                ?>

                                <?php if (isset($_SESSION['success']) || isset($_SESSION['error'])): ?>
                                    <script>
                                        document.addEventListener('DOMContentLoaded', function() {
                                            <?php if (isset($_SESSION['success'])): ?>
                                                Swal.fire({
                                                    title: 'Başarılı!',
                                                    text: '<?php echo $_SESSION['success']; ?>',
                                                    icon: 'success',
                                                    confirmButtonText: 'Tamam'
                                                });
                                                <?php unset($_SESSION['success']); ?>
                                            <?php endif; ?>

                                            <?php if (isset($_SESSION['error'])): ?>
                                                Swal.fire({
                                                    title: 'Hata!',
                                                    text: '<?php echo $_SESSION['error']; ?>',
                                                    icon: 'error',
                                                    confirmButtonText: 'Tamam'
                                                });
                                                <?php unset($_SESSION['error']); ?>
                                            <?php endif; ?>
                                        });
                                    </script>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
            </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/main.js"></script>
</body>
</html>
