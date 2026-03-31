<?php 
include 'includes/header.php';

// Oturum kontrolü
if(isset($_SESSION['musteri_id'])) {
    header("Location: hesabim");
    exit;
}

// Giriş işlemi
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    ob_clean(); // Önceki çıktıları temizle
    header('Content-Type: application/json; charset=utf-8');
    
    // Şifre sıfırlama isteği
    if(isset($_POST['sifremi_unuttum'])) {

        try {
            if($ayarlar['recaptcha_durum'] == 1){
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

            if(!isset($_POST['email']) || empty($_POST['email'])) {
                throw new Exception('E-posta adresi gereklidir!');
            }

            $email = htmlspecialchars(trim($_POST['email']));

            // E-posta kontrolü
            $sorgu = $db->prepare("SELECT * FROM musteriler WHERE email = ? AND durum = 'Aktif'");
            $sorgu->execute([$email]);
            $musteri = $sorgu->fetch(PDO::FETCH_ASSOC);

            if(!$musteri) {
                throw new Exception('Bu e-posta adresiyle kayıtlı aktif bir hesap bulunamadı!');
            }

            // Yeni şifre oluştur (8 karakter)
            $yeni_sifre = substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 8);
            $md5_sifre = md5($yeni_sifre);

            // Şifreyi güncelle
            $guncelle = $db->prepare("UPDATE musteriler SET sifre = ? WHERE musteri_id = ?");
            $guncelle->execute([$md5_sifre, $musteri['musteri_id']]);

            // Mail gönderimi
            require_once 'includes/class.mail.php';
            $mail = new Mail($db);
            
            $mailData = [
                'musteri_adi' => $musteri['ad_soyad'],
                'logo' => $domain . '/uploads/' . $ayarlar['firma_logo'],
                'sifre' => $yeni_sifre
            ];
            
            if($mail->send($email, 'yeni_sifre', $mailData)) {
                die(json_encode([
                    'durum' => 'basarili',
                    'mesaj' => 'Yeni şifreniz e-posta adresinize gönderildi!'
                ]));
            } else {
                throw new Exception('E-posta gönderilirken bir hata oluştu!');
            }

        } catch(Exception $e) {
            die(json_encode([
                'durum' => 'hata',
                'mesaj' => $e->getMessage()
            ]));
        }
    }
    
    try {    
      
        // POST verilerini kontrol et
        if (!isset($_POST['email']) || !isset($_POST['sifre'])) {
            throw new Exception('Gerekli alanlar boş bırakılamaz!');
        }

        $email = htmlspecialchars(trim($_POST['email']));
        $sifre = md5($_POST['sifre']);
        
        if (empty($email) || empty($sifre)) {
            throw new Exception('E-posta ve şifre alanları zorunludur!');
        }
        
        $sorgu = $db->prepare("SELECT * FROM musteriler WHERE email = ? AND sifre = ? AND durum = 'Aktif'");
        $sorgu->execute([$email, $sifre]);
        $musteri = $sorgu->fetch(PDO::FETCH_ASSOC);
        
        if ($musteri) {
            // Oturum değişkenlerini ayarla
            $_SESSION['musteri_id'] = $musteri['musteri_id'];
            $_SESSION['musteri_email'] = $musteri['email'];
            $_SESSION['musteri_adsoyad'] = $musteri['ad_soyad'];
            $_SESSION['last_activity'] = time();

            // CSRF token oluştur
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            
            // Son giriş tarihini güncelle
            $guncelle = $db->prepare("UPDATE musteriler SET son_giris_tarihi = NOW() WHERE musteri_id = ?");
            $guncelle->execute([$musteri['musteri_id']]);

            // Sepet kontrolü yap
            $yonlendir = 'hesabim';
            if(isset($_SESSION['sepet']) && count($_SESSION['sepet']) > 0) {
                $yonlendir = 'sepet';
            }
            
            die(json_encode([
                'durum' => 'basarili',
                'mesaj' => 'Başarıyla Giriş Yapıldı! Yönlendiriliyorsunuz.',
                'yonlendir' => $yonlendir
            ]));
        } else {
            throw new Exception('E-posta Adresi veya Şifre Hatalı!');
        }
        
    } catch (Exception $e) {
        die(json_encode([
            'durum' => 'hata',
            'mesaj' => $e->getMessage()
        ]));
    }
}

require_once 'includes/class.google.php';
$googleLogin = new GoogleLogin($db);
try {
    $googleAuthUrl = $googleLogin->getAuthUrl();
    $googleLoginEnabled = true;
} catch (Exception $e) {
    $googleLoginEnabled = false;
}

require_once 'includes/class.facebook.php';
$facebookLogin = new FacebookLogin($db);
try {
    $facebookAuthUrl = $facebookLogin->getLoginUrl();
    $facebookLoginEnabled = true;
} catch (Exception $e) {
    $facebookLoginEnabled = false;
}

// Sosyal giriş aktif mi kontrolü
$socialLoginEnabled = $googleLoginEnabled || $facebookLoginEnabled;

?>
    <title><?php echo $ayarlar['firma_adi']; ?> - Üye Girişi</title>
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

  <!-- Üye Girişi -->
  <div class="container my-5">
    <div class="row justify-content-center">
      <div class="col-md-6">
        <!-- Bildirim Alanı -->
        <div id="bildirim" class="alert d-none"></div>
        
        <!-- Giriş Kartı -->
        <div class="card border-0 shadow-sm">
          <div class="card-body p-4">
            <div class="text-center mb-4">
              <div class="auth-icon mb-3">
                <i class="fas fa-user-circle" style="font-size: 3rem; color: var(--primary-purple);"></i>
              </div>
              <h3 class="card-title">Üye Girişi</h3>
              <p class="text-muted">Hesabınıza giriş yapın</p>
            </div>

            <form id="loginForm">
              <div class="mb-3">
                <label class="form-label">E-posta Adresi</label>
                <div class="input-group">
                  <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                  <input type="email" name="email" class="form-control" placeholder="ornek@email.com" required>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label">Şifre</label>
                <div class="input-group">
                  <span class="input-group-text"><i class="fas fa-lock"></i></span>
                  <input type="password" name="sifre" class="form-control" placeholder="••••••••" required>
                  <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                    <i class="fas fa-eye"></i>
                  </button>
                </div>
              </div>

              <div class="d-flex justify-content-between align-items-center mb-4">
                <div class="form-check">
                  <input type="checkbox" class="form-check-input" id="rememberMe">
                  <label class="form-check-label" for="rememberMe">Beni Hatırla</label>
                </div>
                <a href="#" class="text-decoration-none">Şifremi Unuttum</a>
              </div>

              <button type="submit" form="loginForm" class="btn btn-order w-100 mb-3">
                <i class="fas fa-sign-in-alt me-2"></i>Giriş Yap
              </button>
            </form>

            <div class="text-center mt-4">
              <p class="mb-0">Henüz üye değil misiniz?</p>
              <a href="<?php echo $domain; ?>/uye-ol" class="btn btn-outline-secondary mt-2">
                <i class="fas fa-user-plus me-2"></i>Yeni Üyelik Oluştur
              </a>
            </div>

            <?php if($socialLoginEnabled): ?>
            <div class="social-login mt-4">
              <div class="position-relative mb-3">
                <hr>
                <span class="position-absolute top-50 start-50 translate-middle px-3 bg-white text-muted">veya</span>
              </div>
              <div class="d-grid gap-2">
                <?php if($googleLoginEnabled): ?>
                <button onclick="window.location.href='<?php echo $googleAuthUrl; ?>'" class="btn btn-outline-dark">
                  <i class="fab fa-google me-2"></i>Google ile Giriş Yap
                </button>
                <?php endif; ?>
                
                <?php if($facebookLoginEnabled): ?>
                <button onclick="window.location.href='<?php echo $facebookAuthUrl; ?>'" class="btn btn-outline-primary">
                  <i class="fab fa-facebook me-2"></i>Facebook ile Giriş Yap
                </button>
                <?php endif; ?>
              </div>
            </div>
            <?php endif; ?>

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
          </div>
        </div>
      </div>
    </div>
  </div>

    <!-- Şifremi Unuttum Modal -->
    <div class="modal fade" id="sifremiUnuttumModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Şifremi Unuttum</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-4">
                        <i class="fas fa-key fa-3x" style="color: var(--primary-purple);"></i>
                        <p class="mt-3">E-posta adresinizi girin, yeni şifrenizi gönderelim.</p>
                    </div>
                    <form id="sifremiUnuttumForm">
                        <input type="hidden" name="sifremi_unuttum" value="1">
                        <div class="mb-3">
                            <label class="form-label">E-posta Adresiniz</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                <input type="email" name="email" class="form-control" required>
                            </div>
                        </div>
                        <div class="d-grid">
                        <?php if($ayarlar['recaptcha_durum'] == 1): ?>
                            <?php 
                                if(isset($_SESSION['captcha_error'])) {
                                    echo '<div class="alert alert-danger">'.$_SESSION['captcha_error'].'</div>';
                                    unset($_SESSION['captcha_error']);
                                }
                            ?>
                            <div class="g-recaptcha mb-3" data-sitekey="<?php echo $ayarlar['recaptcha_site_key']; ?>" data-hl="tr"></div>
                        <?php endif; ?>
                            <button type="submit" form="sifremiUnuttumForm" class="btn btn-order">
                                <i class="fas fa-paper-plane me-2"></i>Yeni Şifre Gönder
                            </button>
                            <?php if($ayarlar['recaptcha_durum'] == 1): ?>
                            <script src="https://www.google.com/recaptcha/api.js?hl=tr" async defer></script>
                            <style>
                                @keyframes shake {
                                    0%, 100% { transform: translateX(0); }
                                    10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
                                    20%, 40%, 60%, 80% { transform: translateX(5px); }
                                }
                                
                                .shake-animation {
                                    animation: shake 0.82s cubic-bezier(.36,.07,.19,.97) both;
                                }
                            </style>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Şifre göster/gizle
    const togglePassword = document.querySelector('#togglePassword');
    const password = document.querySelector('input[name="sifre"]');
    
    togglePassword.addEventListener('click', function() {
        const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
        password.setAttribute('type', type);
        this.querySelector('i').classList.toggle('fa-eye');
        this.querySelector('i').classList.toggle('fa-eye-slash');
    });
    
    // Form gönderimi
    const loginForm = document.querySelector('#loginForm');
    const bildirim = document.querySelector('#bildirim');
    
    loginForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData(this);
        
        fetch('uye-giris.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            bildirim.classList.remove('d-none', 'alert-success', 'alert-danger');
            bildirim.classList.add('alert');
            
            if (data.durum === 'basarili') {
                bildirim.classList.add('alert-success');
                bildirim.textContent = data.mesaj;
                
                // Bildirime yumuşak kaydırma
                bildirim.scrollIntoView({ behavior: 'smooth', block: 'center' });
                
                // 2 saniye sonra yönlendir
                setTimeout(() => {
                    window.location.href = data.yonlendir;
                }, 2000);
            } else {
                bildirim.classList.add('alert-danger');
                bildirim.textContent = data.mesaj;
                
                // Bildirime yumuşak kaydırma
                bildirim.scrollIntoView({ behavior: 'smooth', block: 'center' });
                
                // 2 saniye sonra bildirimi kaldır
                setTimeout(() => {
                    bildirim.classList.add('d-none');
                }, 2000);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            bildirim.classList.remove('d-none');
            bildirim.classList.add('alert', 'alert-danger');
            bildirim.textContent = 'Bir hata oluştu. Lütfen tekrar deneyin.';
            
            // Bildirime yumuşak kaydırma
            bildirim.scrollIntoView({ behavior: 'smooth', block: 'center' });
            
            // 2 saniye sonra bildirimi kaldır
            setTimeout(() => {
                bildirim.classList.add('d-none');
            }, 2000);
        });
    });

    // Şifremi Unuttum Modal Tetikleyici
    document.querySelector('a[href="#"]').setAttribute('data-bs-toggle', 'modal');
    document.querySelector('a[href="#"]').setAttribute('data-bs-target', '#sifremiUnuttumModal');
    
    // Şifremi Unuttum Form
    const sifremiUnuttumForm = document.querySelector('#sifremiUnuttumForm');
    
    sifremiUnuttumForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData(this);
        
        fetch('uye-giris.php', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            credentials: 'same-origin'
        })
        .then(response => response.json())
        .then(data => {
            if (data.durum === 'basarili') {
                // Modal'ı kapat
                bootstrap.Modal.getInstance(document.getElementById('sifremiUnuttumModal')).hide();
                
                Swal.fire({
                    icon: 'success',
                    title: 'Başarılı!',
                    text: data.mesaj,
                    confirmButtonText: 'Tamam',
                    confirmButtonColor: 'var(--primary-purple)',
                    willOpen: () => {
                        // SweetAlert açılırken sayfayı yukarı kaydır
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    }
                });
                
                // Formu sıfırla
                this.reset();
                // reCAPTCHA'yı sıfırla
                if(typeof grecaptcha !== 'undefined') {
                    grecaptcha.reset();
                }
            } else {
                // Hata durumunda reCAPTCHA'yı sıfırla
                if(typeof grecaptcha !== 'undefined') {
                    grecaptcha.reset();
                }
                
                // Hata mesajını göster
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: data.mesaj,
                    confirmButtonText: 'Tamam',
                    confirmButtonColor: 'var(--primary-purple)',
                    willOpen: () => {
                        // SweetAlert açılırken sayfayı yukarı kaydır
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    }
                });
                
                // reCAPTCHA elementine titreşim efekti ekle
                if(data.mesaj.includes('robot')) {
                    const recaptchaDiv = document.querySelector('.g-recaptcha');
                    if(recaptchaDiv) {
                        recaptchaDiv.classList.add('shake-animation');
                        setTimeout(() => {
                            recaptchaDiv.classList.remove('shake-animation');
                        }, 820);
                    }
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
                confirmButtonColor: 'var(--primary-purple)',
                willOpen: () => {
                    // SweetAlert açılırken sayfayı yukarı kaydır
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
            });
        });
    });
});
</script>