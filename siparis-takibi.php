<?php include 'includes/header.php';

// Sipariş sorgulama işlemi
$siparis_detay = null;
$hata_mesaji = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ob_clean(); // Önceki çıktıları temizle
    header('Content-Type: application/json; charset=utf-8');

    try {
        // reCAPTCHA kontrolü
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

        if(!isset($_POST['email']) || empty($_POST['email'])) {
            throw new Exception('E-posta adresi gereklidir!');
        }

        $siparis_kodu = htmlspecialchars(trim($_POST['siparis_kodu']));
        $email = htmlspecialchars(trim($_POST['email']));

        // Sipariş bilgilerini sorgula
        $siparis_sorgu = $db->prepare("
            SELECT s.*, sd.*, u.urun_adi, u.resim_url
            FROM siparisler s
            LEFT JOIN siparis_detaylari sd ON s.siparis_id = sd.siparis_id
            LEFT JOIN urunler u ON sd.urun_id = u.urun_id
            LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id
            LEFT JOIN misafir_musteriler mm ON s.misafir_id = mm.misafir_id
            WHERE s.siparis_kodu = :siparis_kodu 
            AND (m.email = :email OR mm.email = :email)
        ");

        $siparis_sorgu->execute([
            ':siparis_kodu' => $siparis_kodu,
            ':email' => $email
        ]);

        $siparis_detay = $siparis_sorgu->fetch(PDO::FETCH_ASSOC);

        if (!$siparis_detay) {
            throw new Exception('Girdiğiniz bilgilerle eşleşen sipariş bulunamadı.');
        }

        // Sipariş detaylarını JSON olarak döndür
        die(json_encode([
            'durum' => 'basarili',
            'mesaj' => 'Sipariş bilgileri başarıyla getirildi.',
            'siparis' => $siparis_detay
        ]));

    } catch (Exception $e) {
        die(json_encode([
            'durum' => 'hata',
            'mesaj' => $e->getMessage()
        ]));
    }
}
?>
    <title><?php echo $ayarlar['firma_adi']; ?> - Sipariş Takibi</title>
    <style>
        .progress-track {
            margin: 30px 0;
            padding: 20px 0;
        }
        #progressbar {
            margin: 0;
            padding: 0;
            display: flex;
            justify-content: space-between;
            list-style: none;
            position: relative;
        }
        #progressbar li {
            text-align: center;
            width: 25%;
            position: relative;
            color: #999;
            transition: all 0.3s ease;
        }
        #progressbar li i {
            width: 50px;
            height: 50px;
            line-height: 50px;
            display: block;
            font-size: 20px;
            background: #f8f9fa;
            border-radius: 50%;
            margin: 0 auto 10px auto;
            position: relative;
            z-index: 2;
            color: #999;
            transition: all 0.3s ease;
            box-shadow: 0 0 0 3px #fff;
        }
        #progressbar li.active i {
            background: var(--primary-purple);
            color: #fff;
        }
        #progressbar li span {
            display: block;
            font-size: 14px;
            font-weight: 500;
            margin-top: 8px;
        }
        #progressbar li.active span {
            color: var(--primary-purple);
        }
        .order-product img {
            max-height: 120px;
            object-fit: cover;
        }
        .security-item i {
            font-size: 24px;
        }

        @media (max-width: 768px) {
            #progressbar li i {
                width: 40px;
                height: 40px;
                line-height: 40px;
                font-size: 16px;
            }
            #progressbar li span {
                font-size: 12px;
            }
        }
    </style>
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

    <!-- Sipariş Takibi -->
    <div class="container my-5">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <!-- Takip Kartı -->
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <div class="text-center mb-4">
                            <div class="auth-icon mb-3">
                                <i class="fas fa-box" style="font-size: 3rem; color: var(--primary-purple);"></i>
                            </div>
                            <h3 class="card-title">Sipariş Takibi</h3>
                            <p class="text-muted">Siparişinizin durumunu öğrenmek için bilgilerinizi giriniz</p>
                        </div>

                        <?php if ($hata_mesaji): ?>
                            <div class="alert alert-danger" role="alert">
                                <?php echo $hata_mesaji; ?>
                            </div>
                        <?php endif; ?>

                        <form id="trackingForm" method="POST" action="">
                            <div class="mb-3">
                                <label class="form-label">Sipariş Numarası</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-hashtag"></i></span>
                                    <input type="text" class="form-control" name="siparis_kodu" id="siparis_kodu" placeholder="Örn: SIP202501..." required>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label class="form-label">E-posta Adresi</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                    <input type="email" class="form-control" name="email" id="email" placeholder="ornek@email.com" required>
                                </div>
                            </div>

                            <?php if($ayarlar['recaptcha_durum'] == 1): ?>
                            <div class="col-12 mb-3">
                                <div class="g-recaptcha" data-sitekey="<?php echo $ayarlar['recaptcha_site_key']; ?>" data-hl="tr"></div>
                            </div>
                            <script src="https://www.google.com/recaptcha/api.js?hl=tr" async defer></script>
                            <?php endif; ?>

                            <button type="submit" form="trackingForm" class="btn btn-order w-100 mb-3">
                                <i class="fas fa-search me-2"></i>Siparişimi Sorgula
                            </button>
                        </form>

                        <div class="text-center mt-4">
                            <p class="mb-0">Henüz sipariş vermediniz mi?</p>
                            <a href="<?php echo $domain; ?>" class="btn btn-outline-secondary mt-2">
                                <i class="fas fa-shopping-cart me-2"></i>Alışverişe Başla
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Güvenli Alışveriş Bilgisi -->
                <div class="text-center mt-4">
                    <div class="d-flex justify-content-center gap-3">
                        <div class="security-item">
                            <i class="fas fa-shield-alt text-success"></i>
                            <small class="d-block mt-1">Güvenli Ödeme</small>
                        </div>
                        <div class="security-item">
                            <i class="fas fa-lock text-success"></i>
                            <small class="d-block mt-1">SSL Şifreleme</small>
                        </div>
                        <div class="security-item">
                            <i class="fas fa-user-shield text-success"></i>
                            <small class="d-block mt-1">Veri Güvenliği</small>
                        </div>
                    </div>
                </div>

                <!-- Sipariş Detayları (Başlangıçta gizli) -->
                <div id="orderDetails" class="card border-0 shadow-sm mt-4" style="display: none;">
                    <!-- Sipariş detayları buraya JavaScript ile eklenecek -->
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const trackingForm = document.getElementById('trackingForm');
    const orderDetails = document.getElementById('orderDetails');

    trackingForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const siparisKodu = document.getElementById('siparis_kodu').value.trim().toUpperCase();
        const email = document.getElementById('email').value.trim();

        // Form validasyonu
        if (!siparisKodu || !email) {
            Swal.fire({
                icon: 'error',
                title: 'Hata!',
                text: 'Lütfen sipariş numarası ve e-posta adresinizi giriniz.',
                confirmButtonText: 'Tamam',
                confirmButtonColor: 'var(--primary-purple)'
            });
            return;
        }

        // Email formatı kontrolü
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailRegex.test(email)) {
            Swal.fire({
                icon: 'error',
                title: 'Hata!',
                text: 'Lütfen geçerli bir e-posta adresi giriniz.',
                confirmButtonText: 'Tamam',
                confirmButtonColor: 'var(--primary-purple)'
            });
            return;
        }

        // Sipariş kodu formatı kontrolü
        if (!siparisKodu.startsWith('SIP')) {
            Swal.fire({
                icon: 'error',
                title: 'Hata!',
                text: 'Sipariş numarası SIP ile başlamalıdır.',
                confirmButtonText: 'Tamam',
                confirmButtonColor: 'var(--primary-purple)'
            });
            return;
        }

        const formData = new FormData(this);
        
        fetch('siparis-takibi.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.durum === 'basarili') {
                // Sipariş detaylarını göster
                const siparis = data.siparis;
                orderDetails.innerHTML = `
                    <div class="card-body p-4">
                        <h4 class="text-center mb-4 position-relative">
                            <i class="fas fa-box me-2"></i>Sipariş Detayları
                            <span class="heading-line"></span>
                        </h4>
                        
                        <div class="detail-list mb-4">
                            <div class="detail-item">
                                <span class="detail-label">Sipariş Numarası</span>
                                <span class="detail-value">${siparis.siparis_kodu}</span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Sipariş Tarihi</span>
                                <span class="detail-value">${new Date(siparis.siparis_tarihi).toLocaleDateString('tr-TR')}</span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Sipariş Durumu</span>
                                <span class="detail-value">
                                    <span class="badge bg-success">${siparis.siparis_durumu === 'beklemede' ? 'Sipariş Alındı' : 
                                        siparis.siparis_durumu === 'hazirlaniyor' ? 'Hazırlanıyor' : 
                                        siparis.siparis_durumu === 'yolda' ? 'Yolda' : 
                                        siparis.siparis_durumu === 'teslim_edildi' ? 'Teslim Edildi' : 
                                        siparis.siparis_durumu}</span>
                                </span>
                            </div>
                        </div>

                        <!-- Sipariş Durumu -->
                        <div class="order-status mb-4">
                            <div class="progress-track">
                                <ul id="progressbar">
                                    <li class="${['beklemede', 'hazirlaniyor', 'yolda', 'teslim_edildi'].indexOf(siparis.siparis_durumu) >= 0 ? 'active' : ''}">
                                        <i class="fas fa-box"></i>
                                        <span>Sipariş Alındı</span>
                                    </li>
                                    <li class="${['hazirlaniyor', 'yolda', 'teslim_edildi'].indexOf(siparis.siparis_durumu) >= 0 ? 'active' : ''}">
                                        <i class="fas fa-box-open"></i>
                                        <span>Hazırlanıyor</span>
                                    </li>
                                    <li class="${['yolda', 'teslim_edildi'].indexOf(siparis.siparis_durumu) >= 0 ? 'active' : ''}">
                                        <i class="fas fa-truck"></i>
                                        <span>Yolda</span>
                                    </li>
                                    <li class="${siparis.siparis_durumu === 'teslim_edildi' ? 'active' : ''}">
                                        <i class="fas fa-home"></i>
                                        <span>Teslim Edildi</span>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <!-- Ürün Bilgisi -->
                        <div class="product-info bg-light rounded p-4 mb-4">
                            <h5 class="mb-4 position-relative">
                                <i class="fas fa-shopping-bag me-2"></i>Ürün Bilgileri
                                <span class="heading-line"></span>
                            </h5>
                            <div class="row align-items-center">
                                <div class="col-md-3">
                                    <img src="${siparis.resim_url ? '<?php echo $domain; ?>/' + siparis.resim_url : '<?php echo $domain; ?>/img/default.jpg'}" 
                                         alt="${siparis.urun_adi}" 
                                         class="img-fluid rounded">
                                </div>
                                <div class="col-md-9">
                                    <div class="detail-list">
                                        <div class="detail-item">
                                            <span class="detail-label">Ürün Adı</span>
                                            <span class="detail-value">${siparis.urun_adi}</span>
                                        </div>
                                        <div class="detail-item">
                                            <span class="detail-label">Adet</span>
                                            <span class="detail-value">${siparis.adet}</span>
                                        </div>
                                        <div class="detail-item total">
                                            <span class="detail-label">Toplam Tutar</span>
                                            <span class="detail-value">${parseFloat(siparis.toplam_tutar).toLocaleString('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2})} ₺</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Teslimat Bilgileri -->
                        <div class="delivery-info bg-light rounded p-4">
                            <h5 class="mb-4 position-relative">
                                <i class="fas fa-map-marker-alt me-2"></i>Teslimat Bilgileri
                                <span class="heading-line"></span>
                            </h5>
                            <div class="detail-list">
                                <div class="detail-item">
                                    <span class="detail-label">Alıcı Ad Soyad</span>
                                    <span class="detail-value">${siparis.alici_ad_soyad}</span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Teslimat Adresi</span>
                                    <span class="detail-value">${siparis.teslimat_adresi}</span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Telefon</span>
                                    <span class="detail-value">${siparis.teslimat_telefon}</span>
                                </div>
                                ${siparis.teslimat_notu ? `
                                <div class="detail-item">
                                    <span class="detail-label">Teslimat Notu</span>
                                    <span class="detail-value">${siparis.teslimat_notu}</span>
                                </div>
                                ` : ''}
                            </div>
                        </div>
                    </div>
                `;
                
                orderDetails.style.display = 'block';
                orderDetails.scrollIntoView({ behavior: 'smooth', block: 'start' });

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