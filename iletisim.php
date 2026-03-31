<?php 
include 'includes/header.php';

// İletişim formu gönderimi
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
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
        if(!isset($_POST['name']) || empty($_POST['name'])) {
            throw new Exception('Ad Soyad alanı gereklidir!');
        }

        if(!isset($_POST['email']) || empty($_POST['email'])) {
            throw new Exception('E-posta adresi gereklidir!');
        }

        if(!isset($_POST['phone']) || empty($_POST['phone'])) {
            throw new Exception('Telefon numarası gereklidir!');
        }

        if(!isset($_POST['subject']) || empty($_POST['subject'])) {
            throw new Exception('Konu seçimi gereklidir!');
        }

        if(!isset($_POST['message']) || empty($_POST['message'])) {
            throw new Exception('Mesaj alanı gereklidir!');
        }

        $ad_soyad = htmlspecialchars($_POST['name']);
        $email = htmlspecialchars($_POST['email']);
        $telefon = htmlspecialchars($_POST['phone']);
        $konu = htmlspecialchars($_POST['subject']);
        $mesaj = htmlspecialchars($_POST['message']);
        $ip_adresi = $_SERVER['REMOTE_ADDR'];

        // Veritabanına kaydet
        $sql = "INSERT INTO iletisim_merkezi (ad_soyad, email, telefon, konu, mesaj, ip_adresi) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $db->prepare($sql);
        $stmt->execute([$ad_soyad, $email, $telefon, $konu, $mesaj, $ip_adresi]);
        
        // Mail gönderimi
        require_once 'includes/class.mail.php';
        $mail = new Mail($db);
        
        $mailData = [
            'ad_soyad' => $ad_soyad,
            'email' => $email,
            'telefon' => $telefon,
            'konu' => $konu,
            'mesaj' => $mesaj,
            'logo' => $domain . '/uploads/' . $ayarlar['firma_logo']
        ];
        
        if($mail->send($ayarlar['email'], 'iletisim_formu', $mailData)) {
            die(json_encode([
                'durum' => 'basarili',
                'mesaj' => 'Mesajınız başarıyla gönderildi. En kısa sürede size dönüş yapacağız.'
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
    <title>Bize Ulaşın - <?php echo $ayarlar['firma_adi']; ?></title>
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

   <section class="contact-section py-5">
        <div class="container">
            <div class="row">
                <!-- İletişim Bilgileri -->
                <div class="col-lg-4 mb-4 mb-lg-0">
                    <div class="contact-info bg-white rounded-3 shadow-sm p-4">
                        <h3 class="section-title mb-4">İletişim Bilgileri</h3>
                        
                        <div class="contact-item mb-4">
                            <div class="d-flex align-items-center mb-3">
                                <div class="contact-icon me-3">
                                    <i class="fas fa-map-marker-alt"></i>
                                </div>
                                <div>
                                    <h5 class="mb-1">Adres</h5>
                                    <p class="mb-0"><?php echo $ayarlar['adres']; ?></p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="contact-item mb-4">
                            <div class="d-flex align-items-center mb-3">
                                <div class="contact-icon me-3">
                                    <i class="fas fa-phone-alt"></i>
                                </div>
                                <div>
                                    <h5 class="mb-1">Telefon</h5>
                                    <p class="mb-0"><?php echo $ayarlar['telefon']; ?></p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="contact-item mb-4">
                            <div class="d-flex align-items-center mb-3">
                                <div class="contact-icon me-3">
                                    <i class="fas fa-envelope"></i>
                                </div>
                                <div>
                                    <h5 class="mb-1">E-posta</h5>
                                    <p class="mb-0"><?php echo $ayarlar['email']; ?></p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="contact-item">
                            <div class="d-flex align-items-center">
                                <div class="contact-icon me-3">
                                    <i class="fas fa-clock"></i>
                                </div>
                                <div>
                                    <h5 class="mb-1">Çalışma Saatleri</h5>
                                    <p class="mb-0"><?php echo $ayarlar['calisma_saatleri']; ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- İletişim Formu -->
                <div class="col-lg-8">
                    <div class="contact-form bg-white rounded-3 shadow-sm p-4">
                        <h3 class="section-title mb-4">Bize Ulaşın</h3>
                        <form method="POST" action="" id="contactForm">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <div class="form-floating">
                                        <input type="text" class="form-control" id="name" name="name" placeholder="Adınız Soyadınız">
                                        <label for="name">Adınız Soyadınız</label>
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <div class="form-floating">
                                        <input type="email" class="form-control" id="email" name="email" placeholder="E-posta Adresiniz">
                                        <label for="email">E-posta Adresiniz</label>
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <div class="form-floating">
                                        <input type="tel" class="form-control" id="phone" name="phone" placeholder="Telefon Numaranız">
                                        <label for="phone">Telefon Numaranız</label>
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <div class="form-floating">
                                        <select class="form-select" id="subject" name="subject">
                                            <option value="">Seçiniz</option>
                                            <option value="Sipariş Hakkında">Sipariş Hakkında</option>
                                            <option value="Ürün Bilgisi">Ürün Bilgisi</option>
                                            <option value="Öneri ve Şikayet">Öneri ve Şikayet</option>
                                            <option value="Diğer">Diğer</option>
                                        </select>
                                        <label for="subject">Konu</label>
                                    </div>
                                </div>
                                <div class="col-12 mb-3">
                                    <div class="form-floating">
                                        <textarea class="form-control" id="message" name="message" style="height: 150px" placeholder="Mesajınız"></textarea>
                                        <label for="message">Mesajınız</label>
                                    </div>
                                </div>
                                <?php if($ayarlar['recaptcha_durum'] == 1): ?>
                                <div class="col-12 mb-3">
                                    <div class="g-recaptcha" data-sitekey="<?php echo $ayarlar['recaptcha_site_key']; ?>" data-hl="tr"></div>
                                </div>
                                <script src="https://www.google.com/recaptcha/api.js?hl=tr" async defer></script>
                                <?php endif; ?>
                                <div class="col-12">
                                    <button type="submit" form="contactForm" class="btn btn-primary btn-lg" id="submitBtn">
                                        <i class="fas fa-paper-plane me-2"></i>Mesaj Gönder
                                    </button>
                                </div>
                            </div>
                        </form>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const contactForm = document.getElementById('contactForm');
    const phoneInput = document.getElementById('phone');

    // Telefon input mask
    function formatPhoneNumber(value) {
        if (!value) return value;
        const phoneNumber = value.replace(/[^\d]/g, '');
        if (phoneNumber.length < 4) return phoneNumber;
        if (phoneNumber.length < 7) return `${phoneNumber.slice(0, 4)} ${phoneNumber.slice(4)}`;
        return `${phoneNumber.slice(0, 4)} ${phoneNumber.slice(4, 7)} ${phoneNumber.slice(7, 9)} ${phoneNumber.slice(9, 11)}`;
    }

    phoneInput.addEventListener('input', function(e) {
        let value = e.target.value.replace(/\D/g, '');
        if (value.length > 0 && value[0] !== '0') value = '0' + value;
        if (value.length > 1 && value[1] !== '5') value = value[0];
        if (value.length > 11) value = value.slice(0, 11);
        e.target.value = formatPhoneNumber(value);
    });

    contactForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const name = document.getElementById('name').value.trim();
        const email = document.getElementById('email').value.trim();
        const phone = phoneInput.value.replace(/\D/g, '');
        const subject = document.getElementById('subject').value.trim();
        const message = document.getElementById('message').value.trim();

        // Form validasyonu
        if (!name || !email || !phone || !subject || !message) {
            Swal.fire({
                icon: 'error',
                title: 'Hata!',
                text: 'Lütfen tüm alanları doldurunuz.',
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

        // Telefon kontrolü
        if (phone.length !== 11) {
            Swal.fire({
                icon: 'error',
                title: 'Hata!',
                text: 'Lütfen geçerli bir telefon numarası giriniz (05XX XXX XX XX formatında)',
                confirmButtonText: 'Tamam',
                confirmButtonColor: 'var(--primary-purple)'
            });
            return;
        }

        if (!phone.startsWith('05')) {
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
        
        fetch('iletisim.php', {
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
                        contactForm.reset();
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
                    </div>
                </div>
            </div>
            
            <!-- Harita -->
            <div class="row mt-5">
                <div class="col-12">
                    <div class="map-container rounded-3 shadow-sm overflow-hidden">
                        <iframe src="<?php echo $ayarlar['harita_kodu']; ?>" width="100%" height="450" style="border:0;" allowfullscreen="" loading="lazy"></iframe>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
<?php include 'includes/footer.php'; ?>
</body>
</html>