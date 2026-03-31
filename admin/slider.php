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
        header("Location: slider.php?hata=csrf");
        exit;
    }
}

// Slider güncelleme işlemi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'guncelle') {
    $pozisyon = $_POST['pozisyon'];
    $baslik = $_POST['baslik'];
    $aciklama = $_POST['aciklama'];
    $link_url = $_POST['link_url'];
    
    try {
        // Eğer yeni bir resim yüklendiyse
        if (isset($_FILES['resim']) && $_FILES['resim']['size'] > 0 && $_FILES['resim']['error'] == 0) {
            $resim = $_FILES['resim'];
            $izin_verilen_uzantilar = ['jpg', 'jpeg', 'png', 'gif'];
            $dosya_uzantisi = strtolower(pathinfo($resim['name'], PATHINFO_EXTENSION));
            
            if (!in_array($dosya_uzantisi, $izin_verilen_uzantilar)) {
                throw new Exception("Sadece JPG, JPEG, PNG ve GIF dosyaları yüklenebilir.");
            }
            
            // Benzersiz dosya adı oluştur
            $resim_adi = md5(uniqid(rand(), true)) . '.' . $dosya_uzantisi;
            $hedef_klasor = '../img/';
            
            // Klasör yoksa oluştur
            if (!file_exists($hedef_klasor)) {
                mkdir($hedef_klasor, 0755, true);
            }
            
            $hedef_dosya = $hedef_klasor . $resim_adi;
            
            // Eski resmi sil
            $eski_resim_sorgusu = "SELECT resim_url FROM slider WHERE pozisyon = ?";
            $stmt = $db->prepare($eski_resim_sorgusu);
            $stmt->execute([$pozisyon]);
            $eski_resim = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($eski_resim && file_exists('../' . $eski_resim['resim_url'])) {
                unlink('../' . $eski_resim['resim_url']);
            }
            
            // Yeni resmi yükle
            if (!move_uploaded_file($resim['tmp_name'], $hedef_dosya)) {
                throw new Exception("Resim yüklenirken bir hata oluştu.");
            }
            
            // Veritabanını güncelle
            $guncelleme_sorgusu = "UPDATE slider SET baslik = ?, aciklama = ?, link_url = ?, resim_url = ? WHERE pozisyon = ?";
            $stmt = $db->prepare($guncelleme_sorgusu);
            $stmt->execute([$baslik, $aciklama, $link_url, 'img/' . $resim_adi, $pozisyon]);
        } else {
            // Sadece başlık, açıklama ve link_url'yi güncelle
            $guncelleme_sorgusu = "UPDATE slider SET baslik = ?, aciklama = ?, link_url = ? WHERE pozisyon = ?";
            $stmt = $db->prepare($guncelleme_sorgusu);
            $stmt->execute([$baslik, $aciklama, $link_url, $pozisyon]);
        }
        
        header("Location: slider.php?durum=basarili");
        exit;
    } catch (Exception $e) {
        header("Location: slider.php?durum=hata&mesaj=" . urlencode($e->getMessage()));
        exit;
    }
}

// Slider verilerini çek
$slider_sorgusu = "SELECT * FROM slider ORDER BY FIELD(pozisyon, 'ana', 'alt1', 'alt2', 'alt3', 'alt4')";
$sliderlar = $db->query($slider_sorgusu)->fetchAll(PDO::FETCH_ASSOC);

// Slider verilerini pozisyona göre düzenle
$slider_data = [];
foreach ($sliderlar as $slider) {
    $slider_data[$slider['pozisyon']] = $slider;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Slider Alanı - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <style>
        .slider-preview {
            position: relative;
            border-radius: 8px;
            overflow: hidden;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            transition: transform 0.2s;
        }
        .slider-preview:hover {
            transform: translateY(-2px);
        }
        .slider-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .slider-preview .slider-content {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            padding: 20px;
            background: linear-gradient(transparent, rgba(0,0,0,0.7));
            color: white;
        }
        .slider-preview.large {
            margin-top: 25px;
            height: 470px;
            margin-bottom: 0;
        }
        .slider-preview.small {
            height: 220px;
            margin-bottom: 16px;
        }
        .slider-preview.small:last-child,
        .slider-preview.small:nth-last-child(2) {
            margin-bottom: 0;
        }
        .slider-preview h3 {
            margin: 0;
            font-size: 24px;
            font-weight: 600;
        }
        .slider-preview p {
            margin: 5px 0 0;
            font-size: 14px;
            opacity: 0.9;
        }
        .slider-preview.small h3 {
            font-size: 18px;
        }
        .slider-preview.small p {
            font-size: 12px;
        }
        .edit-overlay {
            position: absolute;
            top: 10px;
            right: 10px;
            background: rgba(0,0,0,0.5);
            padding: 5px;
            border-radius: 4px;
            display: none;
        }
        .slider-preview:hover .edit-overlay {
            display: block;
        }
        .row.g-3 {
            margin: 0;
            height: 100%;
        }
        .row.g-3 > [class*="col-"] {
            padding: 8px;
        }
        .content {
            padding: 20px;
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
                <?php if (isset($_GET['durum'])): ?>
                    <?php if ($_GET['durum'] == 'basarili'): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            Slider başarıyla güncellendi.
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php elseif ($_GET['durum'] == 'hata'): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <?php echo htmlspecialchars($_GET['mesaj'] ?? 'Bir hata oluştu.'); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h4 class="mb-0">Slider Alanı</h4>
                </div>

                <div class="row">
                    <!-- Ana Slider -->
                    <div class="col-md-6">
                        <div class="slider-preview large">
                            <img src="../<?php echo htmlspecialchars($slider_data['ana']['resim_url']); ?>" alt="<?php echo htmlspecialchars($slider_data['ana']['baslik']); ?>">
                            <div class="slider-content">
                                <h3><?php echo htmlspecialchars($slider_data['ana']['baslik']); ?></h3>
                                <p><?php echo htmlspecialchars($slider_data['ana']['aciklama']); ?></p>
                            </div>
                            <div class="edit-overlay">
                                <button class="btn btn-sm btn-light" onclick="sliderDuzenle('ana')">
                                    <i class="bi bi-pencil"></i> Düzenle
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Küçük Sliderlar -->
                    <div class="col-md-6">
                        <div class="row g-3">
                            <?php
                            $alt_pozisyonlar = ['alt1', 'alt2', 'alt3', 'alt4'];
                            foreach ($alt_pozisyonlar as $pozisyon):
                                $slider = $slider_data[$pozisyon];
                            ?>
                            <div class="col-md-6">
                                <div class="slider-preview small">
                                    <img src="../<?php echo htmlspecialchars($slider['resim_url']); ?>" alt="<?php echo htmlspecialchars($slider['baslik']); ?>">
                                    <div class="slider-content">
                                        <h3><?php echo htmlspecialchars($slider['baslik']); ?></h3>
                                        <p><?php echo htmlspecialchars($slider['aciklama']); ?></p>
                                    </div>
                                    <div class="edit-overlay">
                                        <button class="btn btn-sm btn-light" onclick="sliderDuzenle('<?php echo $pozisyon; ?>')">
                                            <i class="bi bi-pencil"></i> Düzenle
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Slider Düzenleme Modal -->
        <div class="modal fade" id="sliderDuzenleModal" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Slider Düzenle</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <form id="sliderDuzenleForm" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                            <input type="hidden" name="action" value="guncelle">
                            <input type="hidden" name="pozisyon" id="pozisyon">
                            
                            <div class="mb-3">
                                <label class="form-label">Başlık</label>
                                <input type="text" class="form-control" name="baslik" id="baslik" required>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Açıklama</label>
                                <input type="text" class="form-control" name="aciklama" id="aciklama" required>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Link URL</label>
                                <input type="url" class="form-control" name="link_url" id="link_url" placeholder="https://">
                                <small class="form-text text-muted">Slider'a tıklandığında yönlendirilecek adres (opsiyonel)</small>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Mevcut Resim</label>
                                <div class="text-center mb-2">
                                    <img id="mevcut-resim" src="" alt="Mevcut Resim" style="max-width: 100%; max-height: 200px; object-fit: contain;">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Yeni Resim (İsteğe Bağlı)</label>
                                <input type="file" class="form-control" name="resim" accept="image/*">
                                <small class="form-text text-muted">
                                    İzin Verilen Dosya Uzantıları: .jpg, .png,<br>
                                </small>
                            </div>

                            <div class="text-end">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                                <button type="submit" class="btn btn-primary">Kaydet</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/main.js"></script>
    <script>
        // Slider düzenleme modalını aç
        function sliderDuzenle(id) {
            const modal = new bootstrap.Modal(document.getElementById('sliderDuzenleModal'));
            const form = document.getElementById('sliderDuzenleForm');
            
            // Slider ID'sini kaydet
            form.sliderId.value = id;
            
            // Mevcut slider bilgilerini al
            let slider;
            if (id === 'ana') {
                slider = document.querySelector('.slider-preview.large');
            } else {
                const index = id.replace('alt', '');
                slider = document.querySelectorAll('.slider-preview.small')[index - 1];
            }
            
            // Form alanlarını doldur
            form.baslik.value = slider.querySelector('h3').textContent;
            form.aciklama.value = slider.querySelector('p').textContent;
            
            // Modalı göster
            modal.show();
        }

        // Slider kaydet
        function sliderKaydet() {
            const form = document.getElementById('sliderDuzenleForm');
            const formData = new FormData(form);
            const id = formData.get('sliderId');
            
            // Slider elementini bul
            let slider;
            if (id === 'ana') {
                slider = document.querySelector('.slider-preview.large');
            } else {
                const index = id.replace('alt', '');
                slider = document.querySelectorAll('.slider-preview.small')[index - 1];
            }
            
            // Başlık ve açıklamayı güncelle
            slider.querySelector('h3').textContent = formData.get('baslik');
            slider.querySelector('p').textContent = formData.get('aciklama');
            
            // Resim seçildiyse güncelle
            const resimDosyasi = form.resim.files[0];
            if (resimDosyasi) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    slider.querySelector('img').src = e.target.result;
                };
                reader.readAsDataURL(resimDosyasi);
            }
            
            // Modalı kapat
            bootstrap.Modal.getInstance(document.getElementById('sliderDuzenleModal')).hide();
            
            // Formu temizle
            form.reset();
        }
    </script>
    <script>
    function sliderDuzenle(pozisyon) {
        const modal = new bootstrap.Modal(document.getElementById('sliderDuzenleModal'));
        
        // PHP'den gelen slider verilerini kullan
        const sliderData = <?php echo json_encode($slider_data); ?>;
        const slider = sliderData[pozisyon];
        
        // Form alanlarını doldur
        document.getElementById('pozisyon').value = pozisyon;
        document.getElementById('baslik').value = slider.baslik;
        document.getElementById('aciklama').value = slider.aciklama;
        document.getElementById('link_url').value = slider.link_url || '';
        
        // Mevcut resmi göster
        document.getElementById('mevcut-resim').src = '../' + slider.resim_url;
        
        // CSRF token kontrolü için
        const form = document.getElementById('sliderDuzenleForm');
        if (!form.querySelector('input[name="csrf_token"]')) {
            const csrfInput = document.createElement('input');
            csrfInput.type = 'hidden';
            csrfInput.name = 'csrf_token';
            csrfInput.value = '<?php echo $_SESSION['csrf_token']; ?>';
            form.appendChild(csrfInput);
        }
        
        // Modalı göster
        modal.show();
    }

    // Sayfa yüklendiğinde çalışacak kod
    document.addEventListener('DOMContentLoaded', function() {
        // URL'den durum parametresini kaldır
        if (window.history.replaceState) {
            const cleanURL = window.location.protocol + "//" + 
                           window.location.host + 
                           window.location.pathname;
            window.history.replaceState({}, document.title, cleanURL);
        }

        // Alert mesajlarını 3 saniye sonra otomatik kaldır
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(function(alert) {
            setTimeout(function() {
                alert.remove();
            }, 3000);
        });
    });
    </script>
</body>
</html>
