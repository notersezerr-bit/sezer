<?php

// QR kod kaydetme işlemini en başa alıyoruz
if(isset($_POST['qr_data']) && isset($_POST['qr_filename'])) {
    try {
        $qr_data = $_POST['qr_data'];
        $qr_filename = $_POST['qr_filename'];
        
        // Base64'ü temizle
        $qr_data = str_replace('data:image/png;base64,', '', $qr_data);
        $qr_data = str_replace(' ', '+', $qr_data);
        
        // Base64'ü decode et
        $qr_decoded = base64_decode($qr_data);
        
        // Dosyayı kaydet
        $qr_klasor = 'admin/qr';
        if (!file_exists($qr_klasor)) {
            mkdir($qr_klasor, 0755, true);
        }
        
        file_put_contents($qr_klasor . '/' . $qr_filename . '.png', $qr_decoded);
        
        exit;
    } catch(Exception $e) {
        error_log("QR kod oluşturma hatası: " . $e->getMessage());
        exit;
    }
}

include 'includes/header.php';

if(isset($_POST['token'])) {
    try {
        // Log dosyasına gelen bildirimi kaydet
        error_log("iyzico Bildirimi: " . json_encode($_POST));

        require_once('vendor/iyzico/iyzipay-php/IyzipayBootstrap.php');
        IyzipayBootstrap::init();

        $options = new \Iyzipay\Options();
        $options->setApiKey($ayarlar['iyzico_api_key']);
        $options->setSecretKey($ayarlar['iyzico_secret_key']);
        $options->setBaseUrl($ayarlar['iyzico_test_modu'] ? 'https://sandbox-api.iyzipay.com' : 'https://api.iyzipay.com');

        $request = new \Iyzipay\Request\RetrieveCheckoutFormRequest();
        $request->setLocale(\Iyzipay\Model\Locale::TR);
        $request->setToken($_POST['token']);

        $checkoutForm = \Iyzipay\Model\CheckoutForm::retrieve($request, $options);

        if ($checkoutForm->getStatus() == 'success' && $checkoutForm->getPaymentStatus() == 'SUCCESS') {
            $siparis_kodu = $checkoutForm->getBasketId();
            
            // Siparişi onayla
            $db->beginTransaction();
            
            try {
                // Önce siparişin durumunu kontrol et
                $siparis_kontrol = $db->prepare("SELECT s.*, m.telefon, m.ad_soyad, m.email 
                    FROM siparisler s 
                    LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id 
                    WHERE s.siparis_kodu = ?");
                $siparis_kontrol->execute([$siparis_kodu]);
                $siparis = $siparis_kontrol->fetch(PDO::FETCH_ASSOC);
                
                if($siparis && $siparis['odeme_durumu'] == 'beklemede') {
                    // Siparişi güncelle
                    $siparis_guncelle = $db->prepare("UPDATE siparisler SET 
                        odeme_durumu = 'onaylandı',
                        siparis_durumu = 'hazirlaniyor',
                        guncelleme_tarihi = NOW()
                        WHERE siparis_kodu = ?");
                    $siparis_guncelle->execute([$siparis_kodu]);

                    // Log kaydı
                    $log_ekle = $db->prepare("INSERT INTO odeme_log (
                        siparis_kodu, islem_tipi, tutar, islem_sonucu, detay, ip_adresi, islem_tarihi
                    ) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                    $log_ekle->execute([
                        $siparis_kodu,
                        'iyzico_odeme',
                        $checkoutForm->getPrice(),
                        'basarili',
                        json_encode($_POST),
                        $_SERVER['REMOTE_ADDR']
                    ]);
                    
                    $db->commit();

                }
            } catch(Exception $e) {
                $db->rollBack();
                error_log("iyzico güncelleme hatası: " . $e->getMessage());
            }
        } else {
            // Başarısız ödeme
            $db->beginTransaction();
            
            try {
                $siparis_guncelle = $db->prepare("UPDATE siparisler SET 
                    odeme_durumu = 'iptal_edildi',
                    siparis_durumu = 'iptal_edildi',
                    guncelleme_tarihi = NOW()
                    WHERE siparis_kodu = ?");
                $siparis_guncelle->execute([$siparis_kodu]);

                // Log kaydı
                $log_ekle = $db->prepare("INSERT INTO odeme_log (
                    siparis_kodu, islem_tipi, tutar, islem_sonucu, detay, ip_adresi, islem_tarihi
                ) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                $log_ekle->execute([
                    $siparis_kodu,
                    'iyzico_odeme',
                    $checkoutForm->getPrice(),
                    'basarisiz',
                    json_encode($_POST),
                    $_SERVER['REMOTE_ADDR']
                ]);
                
                $db->commit();
            } catch(Exception $e) {
                $db->rollBack();
                error_log("iyzico güncelleme hatası: " . $e->getMessage());
            }
        }
    } catch(Exception $e) {
        error_log("iyzico genel hata: " . $e->getMessage());
    }
}

// Session'ları temizle
unset($_SESSION['son_siparis_kodu']);
unset($_SESSION['sepet']);
unset($_SESSION['kupon_kodu']);
unset($_SESSION['kupon']);
unset($_SESSION['kupon_email']);

// Sipariş bilgilerini getir
$siparis_kodu = htmlspecialchars($_GET['kod']);
$siparis_sorgu = $db->prepare("SELECT s.*, m.ad_soyad as musteri_adi 
                              FROM siparisler s 
                              LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id 
                              WHERE s.siparis_kodu = ?");
$siparis_sorgu->execute([$siparis_kodu]);
$siparis = $siparis_sorgu->fetch(PDO::FETCH_ASSOC);

if(!$siparis) {
  header("Location: index.php");
  exit;
}

// Sipariş tarihinden 5 dakika geçmiş mi kontrol et
$siparis_tarihi = strtotime($siparis['siparis_tarihi']);
$simdi = time();
$fark = $simdi - $siparis_tarihi;

if($fark > 300) { // 5 dakika = 300 saniye
  header("Location: index.php");
  exit;
}

//SMS Gönderimi
require_once('includes/class.sms.php');
$sms = new SMS($db);

// SMS gönderilip gönderilmediğini kontrol et
$sms_kontrol = $db->prepare("SELECT id FROM odeme_log WHERE siparis_kodu = ? AND islem_tipi = 'sms_bildirim' LIMIT 1");
$sms_kontrol->execute([$siparis_kodu]);
$sms_gonderildi = $sms_kontrol->fetch(PDO::FETCH_ASSOC);

// Mail gönderilip gönderilmediğini kontrol et
$mail_kontrol = $db->prepare("SELECT id FROM odeme_log WHERE siparis_kodu = ? AND islem_tipi = 'mail_bildirim' LIMIT 1");
$mail_kontrol->execute([$siparis_kodu]);
$mail_gonderildi = $mail_kontrol->fetch(PDO::FETCH_ASSOC);

// Firma mailini al
$firma_mail = $ayarlar['email'];

// Daha önce mail gönderilmemişse devam et
if(!$mail_gonderildi) {
        // Ürünleri getir
        $detay_sorgu = $db->prepare("SELECT sd.*, u.urun_adi 
            FROM siparis_detaylari sd 
            LEFT JOIN urunler u ON sd.urun_id = u.urun_id 
            WHERE sd.siparis_id = ?");
        $detay_sorgu->execute([$siparis['siparis_id']]);
        $detaylar = $detay_sorgu->fetchAll(PDO::FETCH_ASSOC);

        // Ürünleri mail için hazırla
        $urunler_html = '';
        foreach($detaylar as $detay) {
            $urunler_html .= '
            <tr>
                <td style="padding: 10px; border-bottom: 1px solid #eee;">'.$detay['urun_adi'].' x '.$detay['adet'].'</td>
                <td style="padding: 10px; text-align: right; border-bottom: 1px solid #eee;">'.number_format($detay['toplam_fiyat'], 2, ',', '.').' TL</td>
            </tr>';
        }

        // İndirim varsa ekle
        if($siparis['indirim_tutari'] > 0) {
            $urunler_html .= '
            <tr>
                <td style="padding: 10px; border-bottom: 1px solid #eee;">İndirim ('.htmlspecialchars($siparis['indirim_kuponu']).')</td>
                <td style="padding: 10px; text-align: right; border-bottom: 1px solid #eee;">-'.number_format($siparis['indirim_tutari'], 2, ',', '.').' TL</td>
            </tr>';
        }

        // Teslimat ücreti ekle
        $teslimat_ucret_sorgu = $db->prepare("SELECT fiyat FROM gonderim WHERE id = ? LIMIT 1");
        $teslimat_ucret_sorgu->execute([$siparis['teslimat_sehir']]);
        $teslimat_ucreti = $teslimat_ucret_sorgu->fetch(PDO::FETCH_COLUMN);

        if($teslimat_ucreti > 0) {
            $urunler_html .= '
            <tr>
                <td style="padding: 10px; border-bottom: 1px solid #eee;">Teslimat Ücreti</td>
                <td style="padding: 10px; text-align: right; border-bottom: 1px solid #eee;">'.number_format($teslimat_ucreti, 2, ',', '.').' TL</td>
            </tr>';
        }

        // Genel toplamı ekle
        $urunler_html .= '
        <tr>
            <td style="padding: 10px; font-weight: bold;">Genel Toplam</td>
            <td style="padding: 10px; text-align: right; font-weight: bold;">'.number_format($siparis['toplam_tutar'], 2, ',', '.').' TL</td>
        </tr>';

        // Mail gönderimi için gerekli bilgileri hazırla
        require_once 'includes/class.mail.php';
        $mail = new Mail($db);

        // Müşteri bilgilerini al
        $musteri_email = '';
        $musteri_adi = '';
        
        if($siparis['musteri_id']) {
            $musteri_sorgu = $db->prepare("SELECT email, ad_soyad FROM musteriler WHERE musteri_id = ?");
            $musteri_sorgu->execute([$siparis['musteri_id']]);
            $musteri = $musteri_sorgu->fetch(PDO::FETCH_ASSOC);
            $musteri_email = $musteri['email'];
            $musteri_adi = $musteri['ad_soyad'];
        } elseif($siparis['misafir_id']) {
            $misafir_sorgu = $db->prepare("SELECT email, ad_soyad FROM misafir_musteriler WHERE misafir_id = ?");
            $misafir_sorgu->execute([$siparis['misafir_id']]);
            $misafir = $misafir_sorgu->fetch(PDO::FETCH_ASSOC);
            $musteri_email = $misafir['email'];
            $musteri_adi = $misafir['ad_soyad'];
        }

        if($musteri_email) {
            $mailData = [
                'musteri_adi' => $musteri_adi,
                'logo' => $domain . '/uploads/' . $ayarlar['firma_logo'],
                'siparis_no' => $siparis['siparis_kodu'],
                'siparis_tarihi' => date('d.m.Y H:i', strtotime($siparis['siparis_tarihi'])),
                'toplam_tutar' => number_format($siparis['toplam_tutar'], 2, ',', '.'),
                'teslimat_adresi' => htmlspecialchars($siparis['teslimat_adresi']),
                'alici_adi' => htmlspecialchars($siparis['alici_ad_soyad']),
                'alici_telefon' => htmlspecialchars($siparis['teslimat_telefon']),
                'urunler' => $urunler_html,
                'siparis_takip_link' => $domain . '/siparis-takibi',
                'odeme_yontemi' => $siparis['odeme_yontemi']
            ];

            // Müşteriye mail gönder
            if($mail->send($musteri_email, 'siparis_onay', $mailData)) {
              // Firma mailine de gönder
              $mail->send($firma_mail, 'siparis_onay_firma', $mailData);

                // Mail gönderim logu oluştur
                $log_ekle = $db->prepare("INSERT INTO odeme_log (
                    siparis_kodu, islem_tipi, tutar, islem_sonucu, detay, ip_adresi, islem_tarihi
                ) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                $log_ekle->execute([
                    $siparis_kodu,
                    'mail_bildirim',
                    0,
                    'basarili',
                    'Sipariş onay maili müşteriye ve firmaya gönderildi',
                    $_SERVER['REMOTE_ADDR']
                ]);

                // Telegram bildirimi gönder
                sendTelegramMessage(
                    $siparis['siparis_kodu'],
                    $siparis['alici_ad_soyad'],
                    number_format($siparis['toplam_tutar'], 2, ',', '.')
                );
            }
        }
}

// Daha önce SMS gönderilmemişse devam et
if(!$sms_gonderildi) {
    // Müşteri türüne göre telefon numarasını al
    $telefon = '';
    if($siparis['musteri_id']) {
        // Kayıtlı müşteri ise
        $musteri_sorgu = $db->prepare("SELECT telefon FROM musteriler WHERE musteri_id = ?");
        $musteri_sorgu->execute([$siparis['musteri_id']]);
        $musteri = $musteri_sorgu->fetch(PDO::FETCH_ASSOC);
        $telefon = $musteri['telefon'];
    } elseif($siparis['misafir_id']) {
        // Misafir müşteri ise
        $misafir_sorgu = $db->prepare("SELECT telefon FROM misafir_musteriler WHERE misafir_id = ?");
        $misafir_sorgu->execute([$siparis['misafir_id']]);
        $misafir = $misafir_sorgu->fetch(PDO::FETCH_ASSOC);
        $telefon = $misafir['telefon'];
    }

    // Telefon numarası varsa SMS gönder
    if($telefon) {
        $sms_data = [
            'musteri_adi' => $siparis['alici_ad_soyad'],
            'siparis_no' => $siparis['siparis_kodu'],
            'siparis_takip_link' => $domain . '/siparis-takibi'
        ];
        
        // SMS gönderimi yap
        if($sms->send($telefon, 'siparis_onay', $sms_data)) {
            // SMS gönderim logu oluştur
            $log_ekle = $db->prepare("INSERT INTO odeme_log (
                siparis_kodu, islem_tipi, tutar, islem_sonucu, detay, ip_adresi, islem_tarihi
            ) VALUES (?, ?, ?, ?, ?, ?, NOW())");
            $log_ekle->execute([
                $siparis_kodu,
                'sms_bildirim',
                0, // SMS maliyeti varsa buraya eklenebilir
                'basarili',
                'Sipariş onay SMS\'i gönderildi',
                $_SERVER['REMOTE_ADDR']
            ]);
        }
    }
}

// QR kod oluşturma kodunu sipariş kontrolünden sonra yerleştiriyoruz
if($siparis) {
    $qr_klasor = 'admin/qr';
    if (!file_exists($qr_klasor)) {
        mkdir($qr_klasor, 0755, true);
    }

    $qr_dosya = $qr_klasor . '/' . $siparis_kodu . '.png';

    if (!file_exists($qr_dosya)) {
        $qr_script = "
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                var qr = new QRious({
                    element: document.createElement('canvas'),
                    value: '".$siparis_kodu."',
                    size: 100
                });
                
                var img = new Image();
                img.src = qr.toDataURL();
                
                fetch('".$domain."/siparis-sonuc.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'qr_data=' + encodeURIComponent(img.src) + '&qr_filename=" . $siparis_kodu . "'
                }).then(response => {
                    console.log('QR kod oluşturuldu');
                }).catch(error => {
                    console.error('QR kod oluşturma hatası:', error);
                });
            });
        </script>";
        
        echo $qr_script;
    }
}

// Havale mi kontrol et
$is_havale = strpos($siparis['odeme_yontemi'], 'Banka Havalesi') !== false;

?>
    <title><?php echo $ayarlar['firma_adi']; ?> - Siparişim</title>
    <script src="https://cdn.jsdelivr.net/npm/qrious@4.0.2/dist/qrious.min.js"></script>
    <style>
        .order-success-page {
            padding: 20px 0;
        }
        
        @media (max-width: 768px) {
            .order-success-page .col-md-8 {
                padding: 0 10px;
            }
            
            .card-body {
                padding: 15px !important;
            }
            
            .order-details {
                padding: 15px !important;
                margin: 0 -10px;
                border-radius: 0;
            }
            
            .detail-item {
                display: flex;
                flex-direction: column;
                margin-bottom: 15px;
                padding-bottom: 10px;
                border-bottom: 1px solid rgba(0,0,0,0.1);
            }
            
            .detail-label {
                font-weight: bold;
                margin-bottom: 5px;
                color: #666;
            }
            
            .detail-value {
                font-size: 1.1em;
            }
            
            .detail-item.total {
                margin-top: 20px;
                border-top: 2px solid #ddd;
                padding-top: 15px;
            }
            
            .detail-item.total .detail-value {
                font-size: 1.3em;
                font-weight: bold;
                color: #333;
            }
            
            .next-steps {
                padding: 15px 0 0;
            }
            
            .btn-order {
                padding: 12px;
                font-size: 0.9em;
                white-space: nowrap;
                background: #8e44ad;
                border: none;
                color: #fff;
                transition: all 0.3s ease;
            }
            
            .btn-order:hover {
                background: #7d3c98;
                color: #fff;
            }
        }

        /* Mobil dışı görünüm için de buton stillerini ekleyelim */
        .btn-order {
          background: linear-gradient(45deg, var(--secondary-purple), var(--primary-purple));
    border: none;
    color: white;
    padding: 12px 25px;
    border-radius: 25px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    transition: all 0.3s ease;
    box-shadow: 0 4px 15px rgba(75, 0, 130, 0.2);
        }
        
        .btn-order:hover {
          background: linear-gradient(45deg, var(--primary-purple), var(--secondary-purple));
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(75, 0, 130, 0.3);
    color: white;
        }
    </style>
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

  <!-- Sipariş Sonucu -->
  <div class="container order-success-page">
    <div class="row justify-content-center">
      <div class="col-md-8">
        <div class="card border-0 shadow-sm">
          <div class="card-body text-center p-5">
            <div class="success-animation mb-4">
              <?php if($is_havale): ?>
              <i class="fas fa-info-circle text-primary" style="font-size: 5rem;"></i>
              <?php else: ?>
              <i class="fas fa-check-circle text-success" style="font-size: 5rem;"></i>
              <?php endif; ?>
            </div>
            
            <?php if($is_havale): ?>
            <h2 class="mb-4">Siparişiniz Alındı!</h2>
            <p class="text-muted mb-4">Siparişiniz için teşekkür ederiz. Ödemeniz bize ulaştıktan sonra siparişiniz hazırlanacak ve size ulaştırılacaktır. Lütfen havale/EFT işleminizi yaptıktan sonra ödeme bildiriminde bulununuz.</p>
            <?php else: ?>
            <h2 class="mb-4">Ödemeniz İşleniyor!</h2>
            <p class="text-muted mb-4">Siparişiniz için teşekkür ederiz. Gerekli kontroller sonrası siparişiniz en kısa sürede hazırlanacak ve ulaştırılacaktır.</p>
            <?php endif; ?>
            
            <div class="order-details bg-light p-4 rounded mb-4">
              <h5 class="mb-4 text-center">Sipariş Detayları</h5>
              <div class="detail-list">
                <div class="detail-item">
                  <span class="detail-label">Sipariş Numarası:</span>
                  <span class="detail-value"><?php echo htmlspecialchars($siparis['siparis_kodu']); ?></span>
                </div>
                <div class="detail-item">
                  <span class="detail-label">Sipariş Tarihi:</span>
                  <span class="detail-value"><?php echo date('d.m.Y H:i', strtotime($siparis['siparis_tarihi'])); ?></span>
                </div>
                <div class="detail-item">
                  <span class="detail-label">Alıcı Ad Soyad:</span>
                  <span class="detail-value"><?php echo htmlspecialchars($siparis['alici_ad_soyad']); ?></span>
                </div>
                <div class="detail-item">
                  <span class="detail-label">Teslimat Adresi:</span>
                  <span class="detail-value"><?php echo htmlspecialchars($siparis['teslimat_adresi']); ?></span>
                </div>
                <div class="detail-item">
                  <span class="detail-label">Teslimat Telefon:</span>
                  <span class="detail-value"><?php echo htmlspecialchars($siparis['teslimat_telefon']); ?></span>
                </div>
                <div class="detail-item">
                  <span class="detail-label">Ödeme Yöntemi:</span>
                  <span class="detail-value"><?php echo htmlspecialchars($siparis['odeme_yontemi']); ?></span>
                </div>
                <div class="detail-item total">
                  <span class="detail-label">Toplam Tutar:</span>
                  <span class="detail-value">₺<?php echo number_format($siparis['toplam_tutar'], 2); ?></span>
                </div>
              </div>
            </div>

            <div class="next-steps">
              <div class="row g-3">
                <?php if($is_havale): ?><div class="col-md-4"><?php else: ?><div class="col-md-6"><?php endif; ?>
                  <a href="<?php echo $domain; ?>" class="btn btn-order w-100">
                    <i class="fas fa-home me-2"></i>Anasayfaya Dön
                  </a>
                </div>
                <?php if($is_havale): ?><div class="col-md-4"><?php else: ?><div class="col-md-6"><?php endif; ?>
                  <a href="<?php echo $domain; ?>/hesabim" class="btn btn-order w-100">
                    <i class="fas fa-box me-2"></i>Hesabıma Git
                  </a>
                </div>
                <?php if($is_havale): ?>
                <div class="col-md-4">
                  <a href="<?php echo $domain; ?>/banka" class="btn btn-order w-100">
                    <i class="fas fa-money-bill-wave me-2"></i>Ödeme Bildirimi
                  </a>
                </div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

    <!-- Footer -->
<?php include 'includes/footer.php'; ?>