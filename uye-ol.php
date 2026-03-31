<?php include 'includes/header.php';

// Oturum kontrolü
if(isset($_SESSION['musteri_id'])) {
    header("Location: hesabim");
    exit;
}

require_once 'includes/class.google.php';
$googleLogin = new GoogleLogin($db);
try {
    $googleAuthUrl = $googleLogin->getAuthUrl();
    $googleLoginEnabled = true;
} catch (Exception $e) {
    $googleAuthUrl = '#';
    $googleLoginEnabled = false;
}

require_once 'includes/class.facebook.php';
$facebookLogin = new FacebookLogin($db);
try {
    $facebookAuthUrl = $facebookLogin->getLoginUrl();
    $facebookLoginEnabled = true;
} catch (Exception $e) {
    $facebookAuthUrl = '#';
    $facebookLoginEnabled = false;
}

// Sosyal giriş aktif mi kontrolü
$socialLoginEnabled = $googleLoginEnabled || $facebookLoginEnabled;

// Üyelik işlemleri
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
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
        if(!isset($_POST['ad_soyad']) || empty($_POST['ad_soyad'])) {
            throw new Exception('Ad Soyad alanı gereklidir!');
        }

        if(!isset($_POST['email']) || empty($_POST['email'])) {
            throw new Exception('E-posta adresi gereklidir!');
        }

        if(!isset($_POST['telefon']) || empty($_POST['telefon'])) {
            throw new Exception('Telefon numarası gereklidir!');
        }

        if(!isset($_POST['terms']) || $_POST['terms'] != 'on') {
            throw new Exception('Üyelik sözleşmesi ve KVKK metnini kabul etmelisiniz!');
        }

        $ad_soyad = htmlspecialchars(trim($_POST['ad_soyad']));
        $email = htmlspecialchars(trim($_POST['email']));
        $telefon = htmlspecialchars(trim($_POST['telefon']));
        
        // Telefon numarasını sadece rakamlardan oluşacak şekilde düzenle
        $telefon = preg_replace("/[^0-9]/", "", $telefon);
        
        // Email kontrolü
        $email_kontrol = $db->prepare("SELECT COUNT(*) FROM musteriler WHERE email = ?");
        $email_kontrol->execute([$email]);
        $email_sayisi = $email_kontrol->fetchColumn();
        
        if ($email_sayisi > 0) {
            throw new Exception('Bu e-posta adresi zaten kayıtlı!');
        }
        
        // Telefon kontrolü
        $telefon_kontrol = $db->prepare("SELECT COUNT(*) FROM musteriler WHERE telefon = ?");
        $telefon_kontrol->execute([$telefon]);
        $telefon_sayisi = $telefon_kontrol->fetchColumn();
        
        if ($telefon_sayisi > 0) {
            throw new Exception('Bu telefon numarası zaten kayıtlı!');
        }
        
        // Random şifre oluştur
        $sifre = substr(str_shuffle("0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ"), 0, 10);
        $md5_sifre = md5($sifre);
        
        // Üye kaydı
        $kayit = $db->prepare("INSERT INTO musteriler (ad_soyad, email, telefon, sifre) VALUES (?, ?, ?, ?)");
        $kayit->execute([$ad_soyad, $email, $telefon, $md5_sifre]);

        // SMS gönderimi
        require_once 'includes/class.sms.php';
        $sms = new Sms($db);
        $sms->send($telefon, 'uyelik_onay', [
            'musteri_adi' => $ad_soyad,
            'onay_link' => $domain . '/uye-giris',
            'sifre' => $sifre
        ]);
        
        // Mail gönderimi
        require_once 'includes/class.mail.php';
        $mail = new Mail($db);
        
        $mailData = [
            'musteri_adi' => $ad_soyad,
            'logo' => $domain . '/uploads/' . $ayarlar['firma_logo'],
            'onay_link' => $domain . '/uye-giris',
            'sifre' => $sifre
        ];
        
        if($mail->send($email, 'uyelik_onay', $mailData)) {
            die(json_encode([
                'durum' => 'basarili',
                'mesaj' => 'Üyeliğiniz başarıyla oluşturuldu. Şifreniz e-posta adresinize gönderildi.',
                'yonlendir' => 'uye-giris'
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

?>
    <title><?php echo $ayarlar['firma_adi']; ?> - Üye Ol</title>
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

 <!-- Üye Ol -->
 <div class="container my-5">
    <div class="row justify-content-center">
      <div class="col-md-8">
        <!-- Üyelik Kartı -->
        <div class="card border-0 shadow-sm">
          <div class="card-body p-4">
            <div class="text-center mb-4">
              <div class="auth-icon mb-3">
                <i class="fas fa-user-plus" style="font-size: 3rem; color: var(--primary-purple);"></i>
              </div>
              <h3 class="card-title">Yeni Üyelik</h3>
              <p class="text-muted">Hemen üye olun, avantajlardan yararlanın</p>
            </div>

            <form id="registerForm" method="POST" action="">
              <div class="row">
                <!-- Kişisel Bilgiler -->
                <div class="col-md-12 mb-3">
                  <label class="form-label">Ad Soyad</label>
                  <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-user"></i></span>
                    <input type="text" name="ad_soyad" class="form-control" placeholder="Adınız Soyadınız" required>
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label class="form-label">E-posta Adresi</label>
                  <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                    <input type="email" name="email" class="form-control" placeholder="ornek@email.com" required>
                  </div>
                </div>

                <div class="col-md-6 mb-3">
                  <label class="form-label">Telefon</label>
                  <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-phone"></i></span>
                    <input type="tel" name="telefon" class="form-control" placeholder="05XX XXX XX XX" required>
                  </div>
                </div>

                <!-- İletişim Tercihleri -->
                <div class="col-12 mb-3">
                  <div class="form-check">
                    <input type="checkbox" class="form-check-input" id="newsletter">
                    <label class="form-check-label" for="newsletter">
                      Kampanya ve indirimlerden haberdar olmak istiyorum
                    </label>
                  </div>
                </div>

                <div class="col-12 mb-4">
                  <div class="form-check">
                    <input type="checkbox" class="form-check-input" id="terms" name="terms" required>
                    <label class="form-check-label" for="terms">
                      <a href="#" data-bs-toggle="modal" data-bs-target="#uyelikSozlesmesiModal" class="text-decoration-none">Üyelik sözleşmesini</a> ve 
                      <a href="#" data-bs-toggle="modal" data-bs-target="#kvkkModal" class="text-decoration-none">KVKK metnini</a> okudum, kabul ediyorum
                    </label>
                  </div>
                </div>

                <?php if($ayarlar['recaptcha_durum'] == 1): ?>
                <div class="col-12 mb-3">
                    <div class="g-recaptcha" data-sitekey="<?php echo $ayarlar['recaptcha_site_key']; ?>" data-hl="tr"></div>
                </div>
                <script src="https://www.google.com/recaptcha/api.js?hl=tr" async defer></script>
                <?php endif; ?>

                <div class="col-12">
                    <button type="submit" form="registerForm" class="btn btn-order w-100 mb-3">
                        <i class="fas fa-user-plus me-2"></i>Üye Ol
                    </button>
                </div>
              </div>
            </form>

            <div class="text-center mt-4">
              <p class="mb-0">Zaten üye misiniz?</p>
              <a href="<?php echo $domain; ?>/uye-giris" class="btn btn-outline-secondary mt-2">
                <i class="fas fa-sign-in-alt me-2"></i>Giriş Yap
              </a>
            </div>

            <?php if($socialLoginEnabled): ?>
            <div class="social-register mt-4">
              <div class="position-relative mb-3">
                <hr>
                <span class="position-absolute top-50 start-50 translate-middle px-3 bg-white text-muted">veya</span>
              </div>
              <div class="d-grid gap-2">
                <?php if($googleLoginEnabled): ?>
                <button onclick="window.location.href='<?php echo $googleAuthUrl; ?>'" class="btn btn-outline-dark">
                  <i class="fab fa-google me-2"></i>Google ile Üye Ol
                </button>
                <?php endif; ?>
                
                <?php if($facebookLoginEnabled): ?>
                <button onclick="window.location.href='<?php echo $facebookAuthUrl; ?>'" class="btn btn-outline-primary">
                  <i class="fab fa-facebook me-2"></i>Facebook ile Üye Ol
                </button>
                <?php endif; ?>
              </div>
            </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Üyelik Avantajları -->
        <div class="card border-0 shadow-sm mt-4">
          <div class="card-body p-4">
            <h5 class="card-title mb-4">
              <i class="fas fa-gift me-2 text-success"></i>
              Üyelik Avantajları
            </h5>
            <div class="row g-4">
              <div class="col-md-6">
                <div class="d-flex align-items-center">
                  <i class="fas fa-percent text-success me-3 fa-2x"></i>
                  <div>
                    <h6 class="mb-1">Özel İndirimler</h6>
                    <p class="mb-0 text-muted small">Üyelere özel kampanya ve indirimler</p>
                  </div>
                </div>
              </div>
              <div class="col-md-6">
                <div class="d-flex align-items-center">
                  <i class="fas fa-truck text-success me-3 fa-2x"></i>
                  <div>
                    <h6 class="mb-1">Hızlı Teslimat</h6>
                    <p class="mb-0 text-muted small">Aynı gün teslimat imkanı</p>
                  </div>
                </div>
              </div>
              <div class="col-md-6">
                <div class="d-flex align-items-center">
                  <i class="fas fa-history text-success me-3 fa-2x"></i>
                  <div>
                    <h6 class="mb-1">Sipariş Takibi</h6>
                    <p class="mb-0 text-muted small">Siparişlerinizi kolayca takip edin</p>
                  </div>
                </div>
              </div>
              <div class="col-md-6">
                <div class="d-flex align-items-center">
                  <i class="fas fa-bell text-success me-3 fa-2x"></i>
                  <div>
                    <h6 class="mb-1">Sipariş Bildirimleri</h6>
                    <p class="mb-0 text-muted small">Siparişleriniz için bildirim alın</p>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

<!-- Üyelik Sözleşmesi Modal -->
<div class="modal fade" id="uyelikSozlesmesiModal" tabindex="-1" aria-labelledby="uyelikSozlesmesiModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="uyelikSozlesmesiModalLabel">Üyelik Sözleşmesi</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
      </div>
      <div class="modal-body">
        <h6>1. TARAFLAR</h6>
        <p>İşbu Üyelik Sözleşmesi ("Sözleşme"), <?php echo $ayarlar['firma_adi']; ?> ("Şirket") ile siteye üye olan kullanıcı ("Üye") arasında düzenlenmiştir.</p>

        <h6>2. KONU</h6>
        <p>İşbu sözleşmenin konusu, sitenin kullanımına ilişkin koşulların ve tarafların hak ve yükümlülüklerinin belirlenmesidir.</p>

        <h6>3. ÜYENİN HAK VE YÜKÜMLÜLÜKLERİ</h6>
        <p>3.1. Üye, site üzerinde gerçekleştirdiği tüm işlemlerde işbu sözleşme hükümlerine ve site içinde yer alan kullanım şartlarına uygun olarak hareket edeceğini kabul ve taahhüt eder.</p>
        <p>3.2. Üye, sisteme üye olurken verdiği kişisel ve diğer bilgilerin doğru olduğunu beyan ve taahhüt eder.</p>

        <h6>4. HİZMETİN KAPSAMI</h6>
        <p>4.1. Şirket, üyeye sunduğu hizmetlerin içeriğini ve kapsamını değiştirme hakkını saklı tutar.</p>
        <p>4.2. Üye, sitenin kullanımında yasalara uygun hareket edeceğini kabul eder.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
      </div>
    </div>
  </div>
</div>

<!-- KVKK Modal -->
<div class="modal fade" id="kvkkModal" tabindex="-1" aria-labelledby="kvkkModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="kvkkModalLabel">Kişisel Verilerin Korunması</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
      </div>
      <div class="modal-body">
        <h6>KİŞİSEL VERİLERİN İŞLENMESİ AYDINLATMA METNİ</h6>
        <p>6698 sayılı Kişisel Verilerin Korunması Kanunu ("KVKK") uyarınca, <?php echo $ayarlar['firma_adi']; ?> olarak, veri sorumlusu sıfatıyla, kişisel verilerinizi aşağıda açıklanan amaçlar kapsamında;</p>

        <h6>1. VERİ SORUMLUSU</h6>
        <p><?php echo $ayarlar['firma_adi']; ?> olarak kişisel verilerinizi, KVKK ve ilgili mevzuat kapsamında, veri sorumlusu sıfatı ile işlemekteyiz.</p>

        <h6>2. KİŞİSEL VERİLERİN İŞLENME AMACI</h6>
        <p>Kişisel verileriniz:</p>
        <ul>
          <li>Üyelik işlemlerinizin gerçekleştirilmesi</li>
          <li>Sipariş takibi ve teslimatı</li>
          <li>Müşteri hizmetleri süreçlerinin yürütülmesi</li>
          <li>Pazarlama faaliyetlerinin yürütülmesi</li>
        </ul>
        amaçlarıyla işlenmektedir.

        <h6>3. KİŞİSEL VERİLERİN AKTARILMASI</h6>
        <p>Kişisel verileriniz, yasal yükümlülüklerimiz kapsamında yetkili kamu kurum ve kuruluşlarıyla ve iş ortaklarımızla paylaşılabilmektedir.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
      </div>
    </div>
  </div>
</div>

    <!-- Footer -->
<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const registerForm = document.getElementById('registerForm');
    const telefonInput = document.querySelector('input[name="telefon"]');

    // Telefon input mask
    function formatPhoneNumber(value) {
        if (!value) return value;
        const phoneNumber = value.replace(/[^\d]/g, '');
        const parts = [];
        
        if (phoneNumber.length > 0) parts.push(phoneNumber.slice(0, 4));
        if (phoneNumber.length > 4) parts.push(phoneNumber.slice(4, 7));
        if (phoneNumber.length > 7) parts.push(phoneNumber.slice(7, 9));
        if (phoneNumber.length > 9) parts.push(phoneNumber.slice(9, 11));
        
        return parts.join(' ').trim();
    }

    let previousValue = '';
    let previousCursor = 0;

    telefonInput.addEventListener('input', function(e) {
        let cursorPosition = e.target.selectionStart;
        let value = e.target.value.replace(/\D/g, '');
        
        // Silme işlemi kontrolü
        if (value.length < previousValue.replace(/\D/g, '').length) {
            // Boşluk karakterinde silme yapılıyorsa, bir önceki rakamı da sil
            if (previousValue[cursorPosition] === ' ') {
                value = value.slice(0, cursorPosition - 1) + value.slice(cursorPosition - 1);
                cursorPosition--;
            }
        }

        // Temel kuralları uygula
        if (value.length > 0 && value[0] !== '0') value = '0' + value;
        if (value.length > 1 && value[1] !== '5') value = value[0];
        if (value.length > 11) value = value.slice(0, 11);

        // Formatlanmış değeri ayarla
        const formattedValue = formatPhoneNumber(value);
        e.target.value = formattedValue;

        // Cursor pozisyonunu ayarla
        if (value.length < previousValue.replace(/\D/g, '').length) {
            // Silme işleminde
            cursorPosition = Math.max(cursorPosition, 0);
        } else {
            // Ekleme işleminde
            if (formattedValue.length > previousValue.length) {
                cursorPosition++;
            }
            // Boşluk eklendiğinde cursor'ı bir ileri al
            if (formattedValue[cursorPosition] === ' ') {
                cursorPosition++;
            }
        }

        // Cursor'ı ayarla
        setTimeout(() => {
            e.target.setSelectionRange(cursorPosition, cursorPosition);
        }, 0);

        previousValue = formattedValue;
        previousCursor = cursorPosition;
    });

    registerForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const phoneNumber = telefonInput.value.replace(/\D/g, '');
        
        if (phoneNumber.length !== 11) {
            Swal.fire({
                icon: 'error',
                title: 'Hata!',
                text: 'Lütfen geçerli bir telefon numarası giriniz (05XX XXX XX XX formatında)',
                confirmButtonText: 'Tamam',
                confirmButtonColor: 'var(--primary-purple)'
            });
            return;
        }

        if (!phoneNumber.startsWith('05')) {
            Swal.fire({
                icon: 'error',
                title: 'Hata!',
                text: 'Telefon numarası 05 ile başlamalıdır',
                confirmButtonText: 'Tamam',
                confirmButtonColor: 'var(--primary-purple)'
            });
            return;
        }

        const formData = new FormData(this);
        
        fetch('uye-ol.php', {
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
                        window.location.href = '<?php echo $domain; ?>/' + data.yonlendir;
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