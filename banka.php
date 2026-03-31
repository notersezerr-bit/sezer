<?php include 'includes/header.php';

// Banka hesaplarını getir
$banka_sorgu = $db->query("SELECT * FROM banka_hesaplari WHERE durum = 1");
$bankalar = $banka_sorgu->fetchAll(PDO::FETCH_ASSOC);

// Banka logoları için helper fonksiyon
function getBankaLogo($banka_adi) {
    $banka_adi = strtolower(str_replace([' ', 'ı', 'ğ', 'ü', 'ş', 'ö', 'ç'], ['', 'i', 'g', 'u', 's', 'o', 'c'], $banka_adi));
    return $banka_adi . '.png';
}

// Ödeme bildirimi işlemi
if(isset($_POST['odeme_bildir'])) {
    ob_clean(); // Önceki çıktıları temizle
    header('Content-Type: application/json; charset=utf-8');

    try {
        if($ayarlar['recaptcha_durum'] == 1) {
            if(!isset($_POST['g-recaptcha-response']) || empty($_POST['g-recaptcha-response'])) {
                throw new Exception('Lütfen "Ben robot değilim" kutusunu işaretleyin.');
            }
            
            $recaptchaResponse = $_POST['g-recaptcha-response'];
            $secretKey = $ayarlar['recaptcha_secret_key'];
            $verify = file_get_contents("https://www.google.com/recaptcha/api/siteverify?secret=$secretKey&response=$recaptchaResponse");
            $captchaSuccess = json_decode($verify);
            
            if (!$captchaSuccess->success) {
                throw new Exception('Robot doğrulaması başarısız oldu. Lütfen tekrar deneyin.');
            }
        }

        // Form verilerini kontrol et
        if(!isset($_POST['siparis_kodu']) || empty($_POST['siparis_kodu'])) {
            throw new Exception('Sipariş kodu gereklidir!');
        }

        if(!isset($_POST['gonderen_adsoyad']) || empty($_POST['gonderen_adsoyad'])) {
            throw new Exception('Gönderen Ad Soyad alanı gereklidir!');
        }

        if(!isset($_POST['banka_id']) || empty($_POST['banka_id'])) {
            throw new Exception('Banka seçimi gereklidir!');
        }

        if(!isset($_POST['odeme_tarihi']) || empty($_POST['odeme_tarihi'])) {
            throw new Exception('Ödeme tarihi gereklidir!');
        }

        if(!isset($_POST['odeme_tutari']) || empty($_POST['odeme_tutari'])) {
            throw new Exception('Ödeme tutarı gereklidir!');
        }

        if(!isset($_FILES['dekont']) || $_FILES['dekont']['error'] != 0) {
            throw new Exception('Dekont dosyası gereklidir!');
        }

        // Sipariş kontrolü
        $siparis_kodu = htmlspecialchars($_POST['siparis_kodu']);
        $siparis_sorgu = $db->prepare("SELECT s.siparis_id, s.musteri_id, s.misafir_id 
                                      FROM siparisler s 
                                      WHERE s.siparis_kodu = ?");
        $siparis_sorgu->execute([$siparis_kodu]);
        $siparis = $siparis_sorgu->fetch(PDO::FETCH_ASSOC);
        
        if(!$siparis) {
            throw new Exception('Geçersiz sipariş kodu. Lütfen kontrol ediniz.');
        }

        // Dosya kontrolü
        $izin_verilen_uzantilar = array('jpg', 'jpeg', 'png', 'pdf');
        $dosya_uzantisi = strtolower(pathinfo($_FILES['dekont']['name'], PATHINFO_EXTENSION));
        
        if(!in_array($dosya_uzantisi, $izin_verilen_uzantilar)) {
            throw new Exception('Sadece JPG, JPEG, PNG ve PDF dosyaları yüklenebilir.');
        }

        if($_FILES['dekont']['size'] > 5242880) { // 5MB
            throw new Exception('Dekont dosyası 5MB\'dan büyük olamaz.');
        }

        $yeni_isim = uniqid() . '.' . $dosya_uzantisi;
        $hedef_klasor = 'uploads/dekont/';
        $hedef_dosya = $hedef_klasor . $yeni_isim;
        
        if(!file_exists($hedef_klasor)) {
            mkdir($hedef_klasor, 0777, true);
        }
        
        if(!move_uploaded_file($_FILES['dekont']['tmp_name'], $hedef_dosya)) {
            throw new Exception('Dekont yüklenirken bir hata oluştu.');
        }

        // Bildirim numarası oluştur (BLD20240101001)
        $bildirim_no = 'BLD' . date('Ymd') . rand(100, 999);
        
        // Ödeme bildirimini kaydet
        $bildirim_ekle = $db->prepare("INSERT INTO odeme_bildirimleri (
            bildirim_no, musteri_id, misafir_id, siparis_id, gonderen_adsoyad,
            tutar, banka, islem_tarihi, bildirim_tarihi, 
            durum, dekont_url, musteri_notu
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'beklemede', ?, ?)");
        
        $bildirim_ekle->execute([
            $bildirim_no,
            $siparis['musteri_id'],
            $siparis['misafir_id'],
            $siparis['siparis_id'],
            htmlspecialchars($_POST['gonderen_adsoyad']),
            htmlspecialchars($_POST['odeme_tutari']),
            htmlspecialchars($_POST['banka_id']),
            htmlspecialchars($_POST['odeme_tarihi']),
            $hedef_dosya,
            htmlspecialchars($_POST['aciklama'])
        ]);

        die(json_encode([
            'durum' => 'basarili',
            'mesaj' => 'Ödeme bildiriminiz başarıyla alınmıştır. En kısa sürede kontrol edilecektir.'
        ]));
        
    } catch(Exception $e) {
        die(json_encode([
            'durum' => 'hata',
            'mesaj' => $e->getMessage()
        ]));
    }
}

// Sipariş kodu varsa getir
$siparis_kodu = isset($_GET['kod']) ? htmlspecialchars($_GET['kod']) : '';

?>
    <title><?php echo $ayarlar['firma_adi']; ?> - Ödeme Bildirimi</title>
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

 <!-- Banka Hesapları -->
 <div class="container my-5">
    <?php if(isset($hata) && $hata != ''): ?>
    <div class="alert alert-danger"><?php echo $hata; ?></div>
    <?php endif; ?>
    
    <?php if(isset($basarili) && $basarili != ''): ?>
    <div class="alert alert-success"><?php echo $basarili; ?></div>
    <?php endif; ?>
    
    <div class="row">
      <!-- Banka Hesapları Listesi -->
      <div class="col-lg-6 mb-4">
        <div class="card border-0 shadow-sm">
          <div class="card-body">
            <h4 class="card-title mb-4">
              <i class="fas fa-university purple me-2"></i>
              Banka Hesaplarımız
            </h4>
            
            <?php foreach($bankalar as $banka): ?>
            <div class="bank-account-item mb-4">
              <div class="d-flex align-items-center mb-2">
                <img src="<?php echo $domain; ?>/img/banka/<?php echo getBankaLogo($banka['banka_adi']); ?>" 
                     alt="<?php echo htmlspecialchars($banka['banka_adi']); ?>" 
                     class="me-3" style="width: 100px; height: 30px; object-fit: contain;">
                <h5 class="mb-0"><?php echo htmlspecialchars($banka['banka_adi']); ?></h5>
              </div>
              <div class="account-details bg-light p-3 rounded">
                <div class="row mb-2">
                  <div class="col-sm-4"><strong>Hesap Sahibi:</strong></div>
                  <div class="col-sm-8"><?php echo htmlspecialchars($banka['hesap_sahibi']); ?></div>
                </div>
                <div class="row mb-2">
                  <div class="col-sm-4"><strong>IBAN:</strong></div>
                  <div class="col-sm-8"><?php echo htmlspecialchars($banka['iban']); ?></div>
                </div>
                <button class="btn btn-sm btn-outline-secondary copy-btn" 
                        data-clipboard-text="<?php echo htmlspecialchars($banka['iban']); ?>">
                  <i class="fas fa-copy me-1"></i>Kopyala
                </button>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- Ödeme Bildirimi Formu -->
      <div class="col-lg-6">
        <div class="card border-0 shadow-sm">
          <div class="card-body">
            <h4 class="card-title mb-4">
              <i class="fas fa-receipt purple me-2"></i>
              Ödeme Bildirimi
            </h4>
            
            <form id="paymentForm" method="POST" enctype="multipart/form-data">
              <div class="mb-3">
                <label class="form-label">Sipariş Numarası</label>
                <input type="text" name="siparis_kodu" class="form-control" 
                       value="<?php echo $siparis_kodu; ?>" 
                       placeholder="Örn: SIP202403001" required>
              </div>

              <div class="mb-3">
                <label class="form-label">Gönderen Ad Soyad</label>
                <input type="text" name="gonderen_adsoyad" class="form-control" 
                       placeholder="Ödemeyi yapan kişinin adı soyadı" required>
              </div>

              <div class="mb-3">
                <label class="form-label">Banka Seçiniz</label>
                <select name="banka_id" class="form-select" required>
                  <option value="">Banka seçiniz</option>
                  <?php foreach($bankalar as $banka): ?>
                  <option value="<?php echo htmlspecialchars($banka['banka_adi']); ?>">
                    <?php echo htmlspecialchars($banka['banka_adi']); ?>
                  </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="row">
                <div class="col-md-6 mb-3">
                  <label class="form-label">Ödeme Tarihi</label>
                  <input type="date" name="odeme_tarihi" class="form-control" required>
                </div>
                <div class="col-md-6 mb-3">
                  <label class="form-label">Ödeme Tutarı</label>
                  <div class="input-group">
                    <input type="number" name="odeme_tutari" class="form-control" 
                           step="0.01" min="0" placeholder="0.00" required>
                    <span class="input-group-text">₺</span>
                  </div>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label">Açıklama</label>
                <textarea name="aciklama" class="form-control" rows="3" 
                          placeholder="Eklemek istediğiniz notlar..."></textarea>
              </div>

              <div class="mb-3">
                <label class="form-label">Dekont</label>
                <input type="file" name="dekont" class="form-control" 
                       accept="image/*,.pdf" required>
                <div class="form-text">Maksimum dosya boyutu: 5MB (PDF veya resim dosyası)</div>
              </div>

              <?php if($ayarlar['recaptcha_durum'] == 1): ?>
              <div class="col-12 mb-3">
                  <div class="g-recaptcha" data-sitekey="<?php echo $ayarlar['recaptcha_site_key']; ?>" data-hl="tr"></div>
              </div>
              <script src="https://www.google.com/recaptcha/api.js?hl=tr" async defer></script>
              <?php endif; ?>

              <button type="submit" form="paymentForm" name="odeme_bildir" class="btn btn-order w-100">
                <i class="fas fa-paper-plane me-2"></i>
                Ödeme Bildirimini Gönder
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>

    <!-- Footer -->
<?php include 'includes/footer.php'; ?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/clipboard.js/2.0.8/clipboard.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // IBAN kopyalama
    var clipboard = new ClipboardJS('.copy-btn');
    
    clipboard.on('success', function(e) {
        var btn = e.trigger;
        btn.innerHTML = '<i class="fas fa-check me-1"></i>Kopyalandı';
        setTimeout(function() {
            btn.innerHTML = '<i class="fas fa-copy me-1"></i>Kopyala';
        }, 2000);
    });

    // Form gönderimi
    const paymentForm = document.getElementById('paymentForm');
    
    paymentForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const siparis_kodu = document.querySelector('input[name="siparis_kodu"]').value.trim();
        const gonderen_adsoyad = document.querySelector('input[name="gonderen_adsoyad"]').value.trim();
        const banka_id = document.querySelector('select[name="banka_id"]').value;
        const odeme_tarihi = document.querySelector('input[name="odeme_tarihi"]').value;
        const odeme_tutari = document.querySelector('input[name="odeme_tutari"]').value;
        const dekont = document.querySelector('input[name="dekont"]').files[0];

        // Form validasyonu
        if (!siparis_kodu || !gonderen_adsoyad || !banka_id || !odeme_tarihi || !odeme_tutari || !dekont) {
            Swal.fire({
                icon: 'error',
                title: 'Hata!',
                text: 'Lütfen tüm zorunlu alanları doldurunuz.',
                confirmButtonText: 'Tamam',
                confirmButtonColor: 'var(--primary-purple)'
            });
            return;
        }

        // Sipariş kodu formatı kontrolü
        if (!siparis_kodu.startsWith('SIP')) {
            Swal.fire({
                icon: 'error',
                title: 'Hata!',
                text: 'Sipariş numarası SIP ile başlamalıdır.',
                confirmButtonText: 'Tamam',
                confirmButtonColor: 'var(--primary-purple)'
            });
            return;
        }

        // Dosya boyutu kontrolü
        if (dekont.size > 5242880) { // 5MB
            Swal.fire({
                icon: 'error',
                title: 'Hata!',
                text: 'Dekont dosyası 5MB\'dan büyük olamaz.',
                confirmButtonText: 'Tamam',
                confirmButtonColor: 'var(--primary-purple)'
            });
            return;
        }

        // Dosya uzantısı kontrolü
        const izin_verilen_uzantilar = ['jpg', 'jpeg', 'png', 'pdf'];
        const dosya_uzantisi = dekont.name.split('.').pop().toLowerCase();
        if (!izin_verilen_uzantilar.includes(dosya_uzantisi)) {
            Swal.fire({
                icon: 'error',
                title: 'Hata!',
                text: 'Sadece JPG, JPEG, PNG ve PDF dosyaları yüklenebilir.',
                confirmButtonText: 'Tamam',
                confirmButtonColor: 'var(--primary-purple)'
            });
            return;
        }

        const formData = new FormData(this);
        formData.append('odeme_bildir', '1');
        
        fetch('banka.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.durum === 'basarili') {
                Swal.fire({
                    icon: 'success',
                    title: 'Başarılı!',
                    text: data.mesaj,
                    confirmButtonText: 'Tamam',
                    confirmButtonColor: 'var(--primary-purple)'
                }).then((result) => {
                    if (result.isConfirmed) {
                        // Formu temizle
                        paymentForm.reset();
                        if(typeof grecaptcha !== 'undefined') {
                            grecaptcha.reset();
                        }
                    }
                });
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: data.mesaj,
                    confirmButtonText: 'Tamam',
                    confirmButtonColor: 'var(--primary-purple)'
                });
                if(typeof grecaptcha !== 'undefined') {
                    grecaptcha.reset();
                }
            }
        })
        .catch(error => {
            console.error('Error:', error);
            Swal.fire({
                icon: 'error',
                title: 'Hata!',
                text: 'Bir hata oluştu. Lütfen tekrar deneyin.',
                confirmButtonText: 'Tamam',
                confirmButtonColor: 'var(--primary-purple)'
            });
            if(typeof grecaptcha !== 'undefined') {
                grecaptcha.reset();
            }
        });
    });
});
</script>
</body>
</html>