<?php include 'includes/header.php';

// Sepet kontrolü
if(!isset($_SESSION['sepet']) || empty($_SESSION['sepet'])) {
    header("Location: sepet.php");
    exit;
}

// Müşteri bilgilerini getir
$musteri = null;
if(isset($_SESSION['musteri_id'])) {
    $musteri_id = $_SESSION['musteri_id'];
    $musteri_sorgu = $db->prepare("SELECT * FROM musteriler WHERE musteri_id = ?");
    $musteri_sorgu->execute([$musteri_id]);
    $musteri = $musteri_sorgu->fetch(PDO::FETCH_ASSOC);
}

// Kullanıcı IP adresini al
$user_ip = $_SERVER['REMOTE_ADDR'];

// Sipariş işlemi
if(isset($_POST['siparis_tamamla'])) {

    try {
        // Form token kontrolü
        if (!isset($_POST['form_token']) || !isset($_SESSION['form_token']) || 
            $_POST['form_token'] !== $_SESSION['form_token']) {
            // Token geçersizse veya eşleşmiyorsa sepet sayfasına yönlendir ve hata mesajı göster
            $_SESSION['siparis_hata'] = "Ödeme işlemi yarıda kaldı. Lütfen sipariş işlemini yeniden yapınız.";
            header("Location: sepet.php");
            exit;
        }
        
        // Form token'ı kullanıldı, session'dan sil
        unset($_SESSION['form_token']);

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

        // Kredi kartı ile ödeme ve iyzico seçili ise
        if($_POST['odeme_tipi'] == 'kredi_karti' && $ayarlar['aktif_pos'] == 'iyzico') {
            try {
                // Sipariş kodunu oluştur
                $siparis_kodu = 'SIP' . date('Ymd') . rand(100, 999);


                require_once('vendor/iyzico/iyzipay-php/IyzipayBootstrap.php');
                IyzipayBootstrap::init();

                $options = new \Iyzipay\Options();
                $options->setApiKey($ayarlar['iyzico_api_key']);
                $options->setSecretKey($ayarlar['iyzico_secret_key']);
                $options->setBaseUrl($ayarlar['iyzico_test_modu'] ? 'https://sandbox-api.iyzipay.com' : 'https://api.iyzipay.com');

                // Toplam tutarı hesapla
                $toplam_tutar = 0;
                $teslimat_toplam = 0;
                $indirim_tutari = 0;
                $teslimat_semtleri = array();

                if(isset($_SESSION['sepet']) && !empty($_SESSION['sepet'])) {
                    foreach($_SESSION['sepet'] as $urun) {
                        $toplam_tutar += $urun['fiyat'] * $urun['adet'];
                        
                        if(!in_array($urun['teslimat_semt'], $teslimat_semtleri)) {
                            $teslimat_toplam += $urun['teslimat_ucreti'];
                            $teslimat_semtleri[] = $urun['teslimat_semt'];
                        }
                    }
                }

                $toplam_tutar += $teslimat_toplam;

                // İndirim kuponu işlemleri
                if(isset($_SESSION['kupon'])) {
                    $kupon = $_SESSION['kupon'];
                    if($kupon['indirim_tipi'] == 'yuzde') {
                        $indirim_tutari = ($toplam_tutar - $teslimat_toplam) * ($kupon['indirim_miktari'] / 100);
                    } else {
                        $indirim_tutari = $kupon['indirim_miktari'];
                    }
                    $toplam_tutar -= $indirim_tutari;
                }

                $request = new \Iyzipay\Request\CreateCheckoutFormInitializeRequest();
                $request->setLocale(\Iyzipay\Model\Locale::TR);
                $request->setConversationId('SIP' . date('Ymd') . rand(100, 999));
                $request->setPrice($toplam_tutar);
                $request->setPaidPrice($toplam_tutar);
                $request->setCurrency(\Iyzipay\Model\Currency::TL);
                $request->setBasketId($siparis_kodu);
                $request->setPaymentGroup(\Iyzipay\Model\PaymentGroup::PRODUCT);
                $request->setCallbackUrl($domain . "/siparis-sonuc.php?kod=" . $siparis_kodu);
                $request->setEnabledInstallments(array(2, 3, 6, 9));

                // Müşteri bilgileri
                $buyer = new \Iyzipay\Model\Buyer();
                $buyer->setId(isset($musteri) ? $musteri['musteri_id'] : 'GUEST_' . time());

                // Ad ve soyad ayırma işlemi
                if(isset($musteri)) {
                    $ad_soyad_array = explode(' ', $_POST['gonderici_adsoyad']);
                    $ad = $ad_soyad_array[0];
                    $soyad = end($ad_soyad_array);
                } else {
                    $gonderici_ad_soyad = explode(' ', $_POST['gonderici_adsoyad']);
                    $ad = $gonderici_ad_soyad[0];
                    $soyad = end($gonderici_ad_soyad);
                }

                $buyer->setName($ad);
                $buyer->setSurname($soyad);
                $buyer->setGsmNumber($_POST['gonderici_telefon']);
                $buyer->setEmail($_POST['gonderici_email']);
                $buyer->setIdentityNumber('11111111111');
                $buyer->setLastLoginDate(date('Y-m-d H:i:s'));
                $buyer->setRegistrationDate(date('Y-m-d H:i:s'));
                $buyer->setRegistrationAddress($_POST['gonderici_adres']);
                $buyer->setIp($user_ip);
                $buyer->setCity($_POST['gonderici_sehir']);
                $buyer->setCountry("Turkey");
                $request->setBuyer($buyer);

                // Kargo adresi
                $shippingAddress = new \Iyzipay\Model\Address();
                $shippingAddress->setContactName($_POST['alici_adsoyad']);
                $shippingAddress->setCity($_POST['teslimat_sehir']);
                $shippingAddress->setCountry("Turkey");
                $shippingAddress->setAddress($_POST['teslimat_adres']);
                $request->setShippingAddress($shippingAddress);

                // Fatura adresi
                $billingAddress = new \Iyzipay\Model\Address();
                $billingAddress->setContactName($_POST['gonderici_adsoyad']);
                $billingAddress->setCity($_POST['gonderici_sehir']);
                $billingAddress->setCountry("Turkey");
                $billingAddress->setAddress($_POST['gonderici_adres']);
                $request->setBillingAddress($billingAddress);

                // Sepet ürünleri
                $basketItems = array();
                foreach($_SESSION['sepet'] as $urun) {
                    $basketItem = new \Iyzipay\Model\BasketItem();
                    $basketItem->setId($urun['urun_id']);
                    $basketItem->setName($urun['urun_adi']);
                    $basketItem->setCategory1("Çiçek");
                    $basketItem->setItemType(\Iyzipay\Model\BasketItemType::PHYSICAL);
                    $basketItem->setPrice($urun['fiyat'] * $urun['adet']);
                    $basketItems[] = $basketItem;
                }

                // Teslimat ücreti ekle
                if($teslimat_toplam > 0) {
                    $basketItem = new \Iyzipay\Model\BasketItem();
                    $basketItem->setId('SHIPPING');
                    $basketItem->setName('Teslimat Ücreti');
                    $basketItem->setCategory1("Teslimat");
                    $basketItem->setItemType(\Iyzipay\Model\BasketItemType::VIRTUAL);
                    $basketItem->setPrice($teslimat_toplam);
                    $basketItems[] = $basketItem;
                }

                // İndirim varsa ekle
                if($indirim_tutari > 0) {
                    $basketItem = new \Iyzipay\Model\BasketItem();
                    $basketItem->setId('DISCOUNT');
                    $basketItem->setName('İndirim');
                    $basketItem->setCategory1("İndirim");
                    $basketItem->setItemType(\Iyzipay\Model\BasketItemType::VIRTUAL);
                    $basketItem->setPrice(-$indirim_tutari);
                    $basketItems[] = $basketItem;
                }

                $request->setBasketItems($basketItems);

                // İyzico ödeme formunu başlat
                $checkoutFormInitialize = \Iyzipay\Model\CheckoutFormInitialize::create($request, $options);

                if ($checkoutFormInitialize->getStatus() == 'success') {
                    // Siparişi kaydet
                    $db->beginTransaction();
                    try {
                        // Misafir müşteri kaydı
                        $musteri_id = null;
                        $misafir_id = null;
                        
                        if(!isset($_SESSION['musteri_id'])) {
                            // Misafir müşteri olarak kaydet
                            $misafir_ekle = $db->prepare("INSERT INTO misafir_musteriler (
                                ad_soyad, email, telefon, adres, sehir, kayit_tarihi
                            ) VALUES (?, ?, ?, ?, ?, NOW())");
                            
                            $misafir_ekle->execute([
                                htmlspecialchars($_POST['gonderici_adsoyad']),
                                htmlspecialchars($_POST['gonderici_email']),
                                htmlspecialchars($_POST['gonderici_telefon']),
                                htmlspecialchars($_POST['gonderici_adres']),
                                htmlspecialchars($_POST['gonderici_sehir'])
                            ]);
                            
                            $misafir_id = $db->lastInsertId();
                        } else {
                            $musteri_id = $_SESSION['musteri_id'];
                        }

                        // Siparişi kaydet
                        $siparis_ekle = $db->prepare("INSERT INTO siparisler (
                            musteri_id, misafir_id, siparis_kodu, toplam_tutar, 
                            alici_ad_soyad, teslimat_adresi, teslimat_sehir, teslimat_telefon,
                            teslimat_notu, odeme_durumu, siparis_durumu, odeme_yontemi,
                            siparis_tarihi, indirim_kuponu, indirim_tutari
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)");

                        $siparis_ekle->execute([
                            $musteri_id,
                            $misafir_id,
                            $siparis_kodu,
                            $toplam_tutar,
                            htmlspecialchars($_POST['alici_adsoyad']),
                            htmlspecialchars($_POST['teslimat_adres']),
                            htmlspecialchars($_POST['teslimat_sehir']),
                            htmlspecialchars($_POST['alici_telefon']),
                            nl2br(htmlspecialchars($_POST['kart_notu'])) . "<br><br><strong>" . (isset($_POST['isimsiz_gonder']) ? 'İsimsiz Gönderim' : htmlspecialchars($_POST['gonderici_ismi'])) . "</strong>",
                            'beklemede',
                            'beklemede',
                            'Kredi Kartı (iyzico)',
                            isset($_SESSION['kupon_kodu']) ? $_SESSION['kupon_kodu'] : null,
                            isset($_SESSION['kupon']) ? $_SESSION['kupon']['indirim_tutari'] : 0
                        ]);

                        $siparis_id = $db->lastInsertId();

                        // Sipariş detaylarını kaydet ve stokları güncelle
                        $detay_ekle = $db->prepare("INSERT INTO siparis_detaylari (
                            siparis_id, urun_id, adet, birim_fiyat, toplam_fiyat,
                            teslimat_tarih, teslimat_saat, teslimat_semt, teslimat_semt_adi
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");

                        $stok_guncelle = $db->prepare("UPDATE urunler SET stok_miktari = stok_miktari - ? WHERE urun_id = ?");
                        
                        if(isset($_SESSION['sepet']) && !empty($_SESSION['sepet'])) {
                            foreach($_SESSION['sepet'] as $urun) {
                                // Stok kontrolü
                                $stok_kontrol = $db->prepare("SELECT stok_miktari FROM urunler WHERE urun_id = ?");
                                $stok_kontrol->execute([$urun['urun_id']]);
                                $stok = $stok_kontrol->fetch(PDO::FETCH_ASSOC);
                                
                                if($stok['stok_miktari'] < $urun['adet']) {
                                    throw new Exception('Üzgünüz, ' . $urun['urun_adi'] . ' ürününün stok miktarı yetersiz.');
                                }
                                
                                $toplam_fiyat = $urun['fiyat'] * $urun['adet'];
                                
                                // Tarihi MySQL formatına çevir (d.m.Y -> Y-m-d)
                                $teslimat_tarih = DateTime::createFromFormat('d.m.Y', $urun['teslimat_tarih']);
                                if ($teslimat_tarih === false) {
                                    throw new Exception('Geçersiz teslimat tarihi formatı');
                                }
                                
                                $detay_ekle->execute([
                                    $siparis_id,
                                    $urun['urun_id'],
                                    $urun['adet'],
                                    $urun['fiyat'],
                                    $toplam_fiyat,
                                    $teslimat_tarih->format('Y-m-d'),
                                    $urun['teslimat_saat'],
                                    $urun['teslimat_semt'],
                                    $urun['teslimat_semt_adi']
                                ]);

                                $siparis_detay_id = $db->lastInsertId();

                                // Özel alanları kaydet
                                if(!empty($urun['ozel_alanlar'])) {
                                    $stmt = $db->prepare("INSERT INTO siparis_ozel_alanlar (siparis_detay_id, alan_adi, alan_degeri) VALUES (?, ?, ?)");
                                    foreach($urun['ozel_alanlar'] as $ozel_alan) {
                                        $stmt->execute([
                                            $siparis_detay_id,
                                            $ozel_alan['alan_adi'],
                                            $ozel_alan['deger']
                                        ]);
                                    }
                                }

                                // Stok miktarını güncelle
                                $stok_guncelle->execute([$urun['adet'], $urun['urun_id']]);
                            }
                        }

                        $db->commit();

                        // Form bilgilerini session'a kaydet
                        $_SESSION['iyzico_form'] = array(
                            'token' => $checkoutFormInitialize->getToken(),
                            'form_content' => $checkoutFormInitialize->getCheckoutFormContent(),
                            'siparis_kodu' => $siparis_kodu
                        );
                    } catch(Exception $e) {
                        $db->rollBack();
                        throw new Exception("Sipariş kaydedilirken bir hata oluştu: " . $e->getMessage());
                    }
                    
                    ?>
                    <!DOCTYPE html>
                    <html lang="tr">
                    <head>
                        <meta charset="UTF-8">
                        <meta name="viewport" content="width=device-width, initial-scale=1.0">
                        <title><?php echo $ayarlar['firma_adi']; ?> - Güvenli Ödeme</title>
                        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
                        <link href="<?php echo $domain; ?>/css/style.css" rel="stylesheet">
                        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
                    </head>
                    <body>
                        <!-- Top Bar -->
                        <?php include 'includes/navbar.php'; ?>

                        <!-- Ödeme Ekranı -->
                        <section class="payment-section py-5">
                            <div class="container">
                                <div class="row justify-content-center">
                                    <div class="col-lg-8">
                                        <div class="card shadow-sm">
                                            <div class="card-body p-4">
                                                <h4 class="text-center mb-3">Güvenli Ödeme Sayfası</h4>
                                                
                                                <div class="alert alert-info color-purple mb-4">
                                                    <i class="fas fa-info-circle me-2"></i>
                                                    Lütfen ödeme yaparken sayfadan ayrılmayın ve sayfayı yenilemeyin.
                                                </div>
                                                
                                                <div id="iyzipay-checkout-form" class="responsive">
                                                    <?php echo $checkoutFormInitialize->getCheckoutFormContent(); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- Footer -->
                        <?php include 'includes/footer.php'; ?>
                    </body>
                    </html>
                    <?php
                    exit;
                } else {
                    throw new Exception("iyzico form oluşturma hatası: " . $checkoutFormInitialize->getErrorMessage() . " - Hata Kodu: " . $checkoutFormInitialize->getErrorCode());
                }
            } catch(Exception $e) {
                // Hata durumunda yeni token oluştur
                $_SESSION['form_token'] = bin2hex(random_bytes(32));
                error_log("iyzico Hatası: " . $e->getMessage() . "\nTam Hata: " . print_r($e, true));
                $hata = "Ödeme formu oluşturulurken bir hata oluştu. Lütfen daha sonra tekrar deneyiniz. Hata detayı: " . $e->getMessage();
            }
        } else {
            // Normal sipariş işlemleri devam etsin
            $db->beginTransaction();
            
            // Sipariş kodunu oluştur (Örnek: SIP20240101001)
            $siparis_kodu = 'SIP' . date('Ymd') . rand(100, 999);
            
            // Misafir müşteri kaydı
            $musteri_id = null;
            $misafir_id = null;
            
            if(!isset($_SESSION['musteri_id'])) {
                // Misafir müşteri olarak kaydet
                $misafir_ekle = $db->prepare("INSERT INTO misafir_musteriler (
                    ad_soyad, email, telefon, adres, sehir, kayit_tarihi
                ) VALUES (?, ?, ?, ?, ?, NOW())");
                
                $misafir_ekle->execute([
                    htmlspecialchars($_POST['gonderici_adsoyad']),
                    htmlspecialchars($_POST['gonderici_email']),
                    htmlspecialchars($_POST['gonderici_telefon']),
                    htmlspecialchars($_POST['gonderici_adres']),
                    htmlspecialchars($_POST['gonderici_sehir'])
                ]);
                
                $misafir_id = $db->lastInsertId();
            } else {
                $musteri_id = $_SESSION['musteri_id'];
                
                // Üye müşterinin adres ve şehir bilgilerini güncelle
                $musteri_guncelle = $db->prepare("UPDATE musteriler SET 
                    adres = ?, 
                    sehir = ? 
                    WHERE musteri_id = ?");
                
                $musteri_guncelle->execute([
                    htmlspecialchars($_POST['gonderici_adres']),
                    htmlspecialchars($_POST['gonderici_sehir']),
                    $musteri_id
                ]);
            }
            
            // Siparişi kaydet
            $siparis_ekle = $db->prepare("INSERT INTO siparisler (
                musteri_id, misafir_id, siparis_kodu, toplam_tutar, 
                alici_ad_soyad, teslimat_adresi, teslimat_sehir, teslimat_telefon,
                teslimat_notu, odeme_durumu, siparis_durumu, odeme_yontemi,
                siparis_tarihi, indirim_kuponu, indirim_tutari
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)");
            
            $toplam_tutar = 0;
            $teslimat_toplam = 0;
            $indirim_tutari = 0;
            $kupon_kodu = null;

            if(isset($_SESSION['sepet']) && !empty($_SESSION['sepet'])) {
                foreach($_SESSION['sepet'] as $urun) {
                    $toplam_tutar += $urun['fiyat'] * $urun['adet'];
                }
                
                // Her semt için teslimat ücretini bir kere ekle
                $teslimat_semtleri = array();
                foreach($_SESSION['sepet'] as $urun) {
                    if(!in_array($urun['teslimat_semt'], $teslimat_semtleri)) {
                        $teslimat_toplam += $urun['teslimat_ucreti'];
                        $teslimat_semtleri[] = $urun['teslimat_semt'];
                    }
                }
            }

            $toplam_tutar += $teslimat_toplam;

            // İndirim kuponu işlemleri
            if(isset($_SESSION['kupon'])) {
                $kupon = $_SESSION['kupon'];
                $kupon_kodu = $_SESSION['kupon_kodu'];

                if($kupon['indirim_tipi'] == 'yuzde') {
                    $indirim_tutari = ($toplam_tutar - $teslimat_toplam) * ($kupon['indirim_miktari'] / 100);
                } else {
                    $indirim_tutari = $kupon['indirim_miktari'];
                }

                $toplam_tutar -= $indirim_tutari;

                // Kupon kullanımını kaydet
                $kupon_kullanim_ekle = $db->prepare("INSERT INTO kupon_kullanimlari (kupon_kodu, musteri_id, email, ip_adresi, kullanim_tarihi) VALUES (?, ?, ?, ?, NOW())");
                $kupon_kullanim_ekle->execute([
                    $kupon_kodu,
                    $musteri_id,
                    isset($musteri) ? $musteri['email'] : $_POST['gonderici_email'],
                    $user_ip
                ]);

                // Kupon kullanım sayısını artır
                $kupon_guncelle = $db->prepare("UPDATE indirim_kuponlari SET kullanim_sayisi = kullanim_sayisi + 1 WHERE kupon_kodu = ?");
                $kupon_guncelle->execute([$kupon_kodu]);
            }
            
            // Ödeme yöntemini belirle
            if($_POST['odeme_tipi'] == 'havale') {
                // Seçilen bankanın bilgilerini al
                $banka_sorgu = $db->query("SELECT * FROM banka_hesaplari WHERE durum = 1");
                $bankalar = $banka_sorgu->fetchAll(PDO::FETCH_ASSOC);
                
                // Seçilen banka hesabını bul
                $secilen_banka = null;
                if(isset($_POST['banka_hesap'])) {
                    foreach($bankalar as $banka) {
                        if($banka['id'] == $_POST['banka_hesap']) {
                            $secilen_banka = $banka;
                            break;
                        }
                    }
                }
                
                // Eğer seçilen banka varsa onu, yoksa ilk bankayı kullan
                $odeme_yontemi = 'Banka Havalesi: ' . ($secilen_banka ? $secilen_banka['banka_adi'] : $bankalar[0]['banka_adi']);
            } else {
                $odeme_yontemi = 'Kredi Kartı (paytr)';
            }
            
            $siparis_ekle->execute([
                $musteri_id,
                $misafir_id,
                $siparis_kodu,
                $toplam_tutar,
                htmlspecialchars($_POST['alici_adsoyad']),
                htmlspecialchars($_POST['teslimat_adres']),
                htmlspecialchars($_POST['teslimat_sehir']),
                htmlspecialchars($_POST['alici_telefon']),
                nl2br(htmlspecialchars($_POST['kart_notu'])) . "<br><br><strong>" . (isset($_POST['isimsiz_gonder']) ? 'İsimsiz Gönderim' : htmlspecialchars($_POST['gonderici_ismi'])) . "</strong>",
                'beklemede',
                'beklemede',
                $odeme_yontemi,
                $kupon_kodu,
                $indirim_tutari
            ]);
            
            $siparis_id = $db->lastInsertId();
            
            // Sipariş detaylarını kaydet ve stokları güncelle
            $detay_ekle = $db->prepare("INSERT INTO siparis_detaylari (
                siparis_id, urun_id, adet, birim_fiyat, toplam_fiyat,
                teslimat_tarih, teslimat_saat, teslimat_semt, teslimat_semt_adi
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");

            $stok_guncelle = $db->prepare("UPDATE urunler SET stok_miktari = stok_miktari - ? WHERE urun_id = ?");
            
            if(isset($_SESSION['sepet']) && !empty($_SESSION['sepet'])) {
                foreach($_SESSION['sepet'] as $urun) {
                    // Stok kontrolü
                    $stok_kontrol = $db->prepare("SELECT stok_miktari FROM urunler WHERE urun_id = ?");
                    $stok_kontrol->execute([$urun['urun_id']]);
                    $stok = $stok_kontrol->fetch(PDO::FETCH_ASSOC);
                    
                    if($stok['stok_miktari'] < $urun['adet']) {
                        throw new Exception('Üzgünüz, ' . $urun['urun_adi'] . ' ürününün stok miktarı yetersiz.');
                    }
                    
                    $toplam_fiyat = $urun['fiyat'] * $urun['adet'];
                    
                    // Tarihi MySQL formatına çevir (d.m.Y -> Y-m-d)
                    $teslimat_tarih = DateTime::createFromFormat('d.m.Y', $urun['teslimat_tarih']);
                    if ($teslimat_tarih === false) {
                        throw new Exception('Geçersiz teslimat tarihi formatı');
                    }
                    
                    $detay_ekle->execute([
                        $siparis_id,
                        $urun['urun_id'],
                        $urun['adet'],
                        $urun['fiyat'],
                        $toplam_fiyat,
                        $teslimat_tarih->format('Y-m-d'),
                        $urun['teslimat_saat'],
                        $urun['teslimat_semt'],
                        $urun['teslimat_semt_adi']
                    ]);

                    $siparis_detay_id = $db->lastInsertId();

                    // Özel alanları kaydet
                    if(!empty($urun['ozel_alanlar'])) {
                        $stmt = $db->prepare("INSERT INTO siparis_ozel_alanlar (siparis_detay_id, alan_adi, alan_degeri) VALUES (?, ?, ?)");
                        foreach($urun['ozel_alanlar'] as $ozel_alan) {
                            $stmt->execute([
                                $siparis_detay_id,
                                $ozel_alan['alan_adi'],
                                $ozel_alan['deger']
                            ]);
                        }
                    }

                    // Stok miktarını güncelle
                    $stok_guncelle->execute([$urun['adet'], $urun['urun_id']]);
                }
            }
            
            $db->commit();

            // PayTR entegrasyonu
            if($_POST['odeme_tipi'] == 'kredi_karti' && $ayarlar['aktif_pos'] == 'paytr') {
                try {
                        
                    // PayTR için gerekli bilgileri hazırla
                    $merchant_id = $ayarlar['paytr_merchant_id'];
                    $merchant_key = $ayarlar['paytr_merchant_key'];
                    $merchant_salt = $ayarlar['paytr_merchant_salt'];
                    $test_mode = $ayarlar['paytr_test_modu'];

                    // Sipariş detaylarını hazırla
                    $payment_amount = $toplam_tutar * 100; // PayTR kuruş cinsinden istiyor
                    $currency = "TL";
                    $merchant_oid = $siparis_kodu;
                    $user_name = $_POST['gonderici_adsoyad']; // Formdan al
                    $user_address = $_POST['gonderici_adres']; // Formdan al
                    $user_phone = $_POST['gonderici_telefon']; // Formdan al
                    $user_email = $_POST['gonderici_email']; // Formdan al
                    $merchant_ok_url = $domain . "/siparis-sonuc.php?kod=" . $siparis_kodu;
                    $merchant_fail_url = $domain . "/siparis-basarisiz.php?kod=" . $siparis_kodu . "&hata=1";
                    $user_basket = [];

                    // Sepet ürünlerini PayTR formatına çevir
                    if(isset($_SESSION['sepet']) && !empty($_SESSION['sepet'])) {
                        foreach($_SESSION['sepet'] as $urun) {
                            $user_basket[] = array($urun['urun_adi'], $urun['fiyat'], $urun['adet']);
                        }

                        // Teslimat ücreti ekle
                        if($teslimat_toplam > 0) {
                            $user_basket[] = array("Teslimat Ücreti", $teslimat_toplam, 1);
                        }

                        // İndirim varsa ekle
                        if($indirim_tutari > 0) {
                            $user_basket[] = array("İndirim", -$indirim_tutari, 1);
                        }
                    }

                    $user_basket = base64_encode(json_encode($user_basket));
                    $timeout_limit = "30";
                    $debug_on = 1;
                    $test_mode = $test_mode;
                    $no_installment = 0;
                    $max_installment = 0;
                    $currency = "TL";

                    $hash_str = $merchant_id . $user_ip . $merchant_oid . $user_email . $payment_amount . $user_basket . $no_installment . $max_installment . $currency . $test_mode;
                    $paytr_token = base64_encode(hash_hmac('sha256', $hash_str . $merchant_salt, $merchant_key, true));

                    $post_vals = array(
                        'merchant_id' => $merchant_id,
                        'user_ip' => $user_ip,
                        'merchant_oid' => $merchant_oid,
                        'email' => $user_email,
                        'payment_amount' => $payment_amount,
                        'paytr_token' => $paytr_token,
                        'user_basket' => $user_basket,
                        'debug_on' => $debug_on,
                        'no_installment' => $no_installment,
                        'max_installment' => $max_installment,
                        'user_name' => $user_name,
                        'user_address' => $user_address,
                        'user_phone' => $user_phone,
                        'merchant_ok_url' => $merchant_ok_url,
                        'merchant_fail_url' => $merchant_fail_url,
                        'timeout_limit' => $timeout_limit,
                        'currency' => $currency,
                        'test_mode' => $test_mode
                    );

                    $ch = curl_init();
                    curl_setopt($ch, CURLOPT_URL, "https://www.paytr.com/odeme/api/get-token");
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                    curl_setopt($ch, CURLOPT_POST, 1);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_vals);
                    curl_setopt($ch, CURLOPT_FRESH_CONNECT, true);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
                    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);

                    $result = @curl_exec($ch);

                    if(curl_errno($ch)) {
                        throw new Exception("PAYTR IFRAME connection error. err:" . curl_error($ch));
                    }

                    curl_close($ch);

                    $result = json_decode($result, 1);

                    if($result['status'] == 'success') {
                        $token = $result['token'];
                        ?>
                        <title><?php echo $ayarlar['firma_adi']; ?> - Güvenli Ödeme</title>
                        </head>
                        <body>
                            <!-- Top Bar -->
                            <?php include 'includes/navbar.php'; ?>

                            <!-- Ödeme Ekranı -->
                            <section class="payment-section py-5">
                                <div class="container">
                                    <div class="row justify-content-center">
                                        <div class="col-lg-8">
                                            <div class="card shadow-sm">
                                                <div class="card-body p-4">
                                                    <h4 class="text-center mb-3">Güvenli Ödeme Sayfası</h4>
                                                    <p class="text-muted text-center mb-4">Sipariş Kodu: <?php echo $siparis_kodu; ?></p>
                                                    
                                                    <div class="alert alert-info mb-4">
                                                        <i class="fas fa-info-circle me-2"></i>
                                                        Lütfen ödeme yaparken sayfadan ayrılmayın ve sayfayı yenilemeyin.
                                                    </div>
                                                    
                                                    <iframe src="https://www.paytr.com/odeme/guvenli/<?php echo $token;?>" 
                                                            id="paytriframe" 
                                                            frameborder="0" 
                                                            scrolling="no" 
                                                            style="width: 100%; min-height: 800px;"></iframe>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </section>

                            <!-- Footer -->
                            <?php include 'includes/footer.php'; ?>

                            <script>
                                iFrameResize({
                                    heightCalculationMethod: 'lowestElement',
                                    sizeHeight: true,
                                    checkOrigin: false,
                                    warningTimeout: 0,
                                    minHeight: 900
                                }, '#paytriframe');
                            </script>
                        </body>
                        </html>
                    <?php
                    exit;
                } else {
                    throw new Exception("PAYTR IFRAME failed. reason:" . $result['reason']);
                    }
                } catch(Exception $e) {
                    error_log("PayTR Hatası: " . $e->getMessage());
                    header("Location: siparis-sonuc.php?kod=" . $siparis_kodu . "&hata=1");
                    exit;
                }
            } else {
            // Başarılı sayfasına yönlendir
            header("Location: siparis-sonuc.php?kod=" . $siparis_kodu);
            exit;
            }
        }
    } catch(PDOException $e) {
        if($db->inTransaction()) {
            $db->rollBack();
        }
        $hata = "Sipariş oluşturulurken bir hata oluştu: " . $e->getMessage();
        error_log("Sipariş Hatası: " . $e->getMessage() . "\nSQL State: " . $e->errorInfo[0] . "\nHata Kodu: " . $e->errorInfo[1]);
    } catch(Exception $e) {
        if($db->inTransaction()) {
            $db->rollBack();
        }
        // Hata durumunda yeni token oluştur
        $_SESSION['form_token'] = bin2hex(random_bytes(32));
        $hata = $e->getMessage();
        error_log("Sipariş Hatası: " . $e->getMessage());
    }
}

// Yeni sipariş formu için token oluştur
if (!isset($_SESSION['form_token'])) {
    $_SESSION['form_token'] = bin2hex(random_bytes(32));
}

?>
    <title><?php echo $ayarlar['firma_adi']; ?> - Siparişim</title>
    <script src="https://www.paytr.com/js/iframeResizer.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

 
 <!-- Sipariş -->
 <section class="order-section py-5">
    <div class="container">
        <?php if(isset($hata)): ?>
        <div class="alert alert-danger"><?php echo $hata; ?></div>
        <?php endif; ?>
        
        <div class="row">
            <!-- Sipariş Formu -->
            <div class="col-lg-8 order-lg-1">
                <div class="order-form">
                    <h2 class="mb-4">Sipariş Bilgileri</h2>
                    
                    <!-- Sepetteki Ürünler -->
                    <div class="card mb-4">
                        <div class="card-body">
                            <h5 class="card-title mb-3">
                                <i class="fas fa-shopping-basket"></i> Sepetinizdeki Ürünler
                            </h5>
                            <?php foreach($_SESSION['sepet'] as $urun): ?>
                            <div class="d-flex align-items-center mb-3 pb-3 border-bottom">
                            <img src="<?php echo $domain; ?>/<?php echo htmlspecialchars($urun['resim_url'] == 'img/default.jpg' ? 'img/urun-resmi-yok.jpg' : $urun['resim_url']); ?>" 
                                     alt="<?php echo htmlspecialchars($urun['urun_adi']); ?>" 
                                     class="img-fluid me-3" style="width: 80px; height: 80px; object-fit: cover;">
                                <div class="flex-grow-1">
                                    <h6 class="mb-1"><?php echo htmlspecialchars(ucwords(strtolower($urun['urun_adi']))); ?></h6>
                                    <p class="text-muted small mb-1">
                                        Teslimat: <?php echo htmlspecialchars($urun['teslimat_tarih']); ?> 
                                        <?php echo htmlspecialchars($urun['teslimat_saat']); ?>
                                    </p>
                                    <p class="text-muted small mb-0">
                                        Bölge: <?php echo htmlspecialchars($urun['teslimat_semt_adi']); ?>
                                    </p>
                                    <!-- Özel Alanlar -->
                                    <?php if(isset($urun['ozel_alanlar'])): ?>
                                        <?php foreach($urun['ozel_alanlar'] as $alan): ?>
                                            <p class="text-muted small mb-0">
                                                <strong><?php echo htmlspecialchars($alan['alan_adi']); ?>:</strong>
                                                <?php if($alan['alan_tipi'] == 'resim'): ?>
                                                    <a href="javascript:void(0)" onclick="openImageModal('<?php echo $domain . '/' . $alan['deger']; ?>')" class="purple">
                                                        <i class="fas fa-image me-1"></i>Resmi Görüntüle
                                                    </a>
                                                <?php else: ?>
                                                    <?php echo htmlspecialchars($alan['deger']); ?>
                                                <?php endif; ?>
                                                </p>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                                <div class="text-end">
                                    <div class="fw-bold mb-1">₺<?php echo number_format($urun['fiyat'] * $urun['adet'], 2); ?></div>
                                    <small class="text-muted"><?php echo $urun['adet']; ?> Adet</small>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <form method="POST" action="" id="orderForm">
                        <!-- Gizli token input -->
                        <input type="hidden" name="form_token" value="<?php echo $_SESSION['form_token']; ?>">
                        <!-- Alıcı Bilgileri -->
                        <div class="card mb-4">
                            <div class="card-body">
                                <h5 class="card-title mb-3">
                                    <i class="fas fa-user me-2"></i>Alıcı Bilgileri
                                </h5>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Ad Soyad</label>
                                            <input type="text" name="alici_adsoyad" class="form-control" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Telefon</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                                <input type="tel" name="alici_telefon" class="form-control" required>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <div class="mb-3">
                                            <label class="form-label">Teslimat Adresi</label>
                                            <textarea name="teslimat_adres" class="form-control" rows="3" required></textarea>
                                        </div>
                                    </div>
                                    <div class="col-md-12">
                                        <div class="mb-3">
                                            <label class="form-label">Teslimat Bölgesi</label>
                                            <?php
                                            $teslimat_semt_adi = '';
                                            $teslimat_semt = '';
                                            if(isset($_SESSION['sepet']) && !empty($_SESSION['sepet'])) {
                                                $ilk_urun = reset($_SESSION['sepet']); // İlk ürünü al
                                                if(isset($ilk_urun['teslimat_semt_adi']) && isset($ilk_urun['teslimat_semt'])) {
                                                    $teslimat_semt_adi = $ilk_urun['teslimat_semt_adi'];
                                                    $teslimat_semt = $ilk_urun['teslimat_semt'];
                                                }
                                            }
                                            ?>
                                            <input type="text" class="form-control" 
                                                   value="<?php echo htmlspecialchars($teslimat_semt_adi); ?>" readonly>
                                            <input type="hidden" name="teslimat_sehir" 
                                                   value="<?php echo htmlspecialchars($teslimat_semt); ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Gönderici Bilgileri -->
                        <div class="card mb-4">
                            <div class="card-body">
                                <h5 class="card-title mb-3">
                                    <i class="fas fa-user-edit me-2"></i>Gönderici Bilgileri
                                </h5>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Ad Soyad</label>
                                            <input type="text" name="gonderici_adsoyad" class="form-control" required 
                                                   value="<?php echo isset($musteri) ? htmlspecialchars($musteri['ad_soyad']) : ''; ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Telefon</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                                <input type="tel" name="gonderici_telefon" class="form-control" required>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-12">
                                        <div class="mb-3">
                                            <label class="form-label">E-posta</label>
                                            <input type="email" name="gonderici_email" class="form-control" required 
                                                   value="<?php echo isset($musteri) ? htmlspecialchars($musteri['email']) : ''; ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-12">
                                        <div class="mb-3">
                                            <label class="form-label">Adres</label>
                                            <textarea name="gonderici_adres" class="form-control" rows="3" required><?php echo isset($musteri) ? htmlspecialchars($musteri['adres']) : ''; ?></textarea>
                                        </div>
                                    </div>
                                    <div class="col-md-12">
                                        <div class="mb-3">
                                            <label class="form-label">Şehir</label>
                                            <select name="gonderici_sehir" class="form-control" required>
                                                <option value="" selected disabled>Seçiniz</option>
                                                <?php
                                                $iller = $db->query("SELECT * FROM iller");
                                                foreach($iller as $il):
                                                    echo '<option ' . (isset($musteri) && $musteri['sehir'] == $il['adi'] ? 'selected' : '') . ' value="' . htmlspecialchars($il['adi']) . '">' . htmlspecialchars($il['adi']) . '</option>';
                                                endforeach;
                                                ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Kart Notu -->
                        <div class="card mb-4">
                            <div class="card-body">
                                <h5 class="card-title mb-3">
                                    <i class="fas fa-envelope me-2"></i>Kart Notu
                                </h5>
                                <div class="mb-3">
                                    <label class="form-label">Hazır Mesaj Seçin</label>
                                    <select class="form-select mb-3" id="hazir_mesajlar">
                                        <option value="">Hazır mesaj seçebilirsiniz</option>
                                        <?php
                                        try {
                                            // Benzersiz kategorileri tek sorguda al
                                            $kategori_sorgu = $db->query("
                                                SELECT 
                                                    MIN(kategori) as kategori_adi,
                                                    LOWER(kategori) as kategori_key
                                                FROM hazir_notlar 
                                                WHERE durum = 1 
                                                GROUP BY LOWER(kategori)
                                                ORDER BY MIN(kategori)
                                            ");
                                            
                                            while($kategori = $kategori_sorgu->fetch(PDO::FETCH_ASSOC)) {
                                                echo "<optgroup label=\"" . htmlspecialchars($kategori['kategori_adi']) . "\">";
                                                
                                                // Bu kategoriye ait tüm notları getir
                                                $notlar_sorgu = $db->prepare("
                                                    SELECT id, baslik, mesaj 
                                                    FROM hazir_notlar 
                                                    WHERE LOWER(kategori) = ? 
                                                    AND durum = 1 
                                                    ORDER BY sira, baslik
                                                ");
                                                $notlar_sorgu->execute([$kategori['kategori_key']]);
                                                
                                                while($not = $notlar_sorgu->fetch(PDO::FETCH_ASSOC)) {
                                                    echo "<option value=\"{$not['id']}\" data-mesaj=\"" . htmlspecialchars($not['mesaj']) . "\">" . htmlspecialchars($not['baslik']) . "</option>";
                                                }
                                                
                                                echo "</optgroup>";
                                            }
                                        } catch(PDOException $e) {
                                            error_log("Hazır notlar listesi alınırken hata: " . $e->getMessage());
                                        }
                                        ?>
                                    </select>
                                    <textarea name="kart_notu" id="kart_notu" class="form-control" rows="3" 
                                              placeholder="Çiçeğinizle birlikte gönderilecek notu yazın" 
                                              maxlength="100" required></textarea>
                                    <small class="text-muted">En fazla 100 karakter</small>
                                </div>
                            </div>
                        </div>

                        <!-- İsimsiz Gönder -->
                        <div class="card mb-4">
                            <div class="card-body">
                                <h5 class="card-title mb-3">
                                    <i class="fas fa-envelope me-2"></i>Gönderen Ad Soyad
                                </h5>
                                <div class="mb-3">
                                    <label class="form-label">Gönderen Ad Soyad</label>
                                    <input type="text" name="gonderici_ismi" class="form-control" required 
                                    placeholder="Gönderenin Ad Soyadı">
                                </div>
                                <div class="mb-3">
                                    <input type="checkbox" name="isimsiz_gonder" id="isimsiz_gonder">
                                    <label for="isimsiz_gonder">İsimsiz Gönder</label>
                                </div>
                            </div>
                        </div>

                        <!-- Ödeme Seçenekleri -->
                        <div class="card mb-4">
                            <div class="card-body">
                                <h5 class="card-title mb-3">
                                    <i class="fas fa-credit-card me-2"></i>Ödeme Seçenekleri
                                </h5>
                                <div class="payment-options">
                                    <?php if($ayarlar['kredi_karti_odeme']): ?>
                                    <div class="form-check mb-3">
                                        <input class="form-check-input" type="radio" name="odeme_tipi" 
                                               value="kredi_karti" id="krediKarti" checked>
                                        <label class="form-check-label" for="krediKarti">
                                            Kredi Kartı
                                        </label>
                                    </div>
                                    <?php endif; ?>

                                    <?php if($ayarlar['havale_odeme']): ?>
                                    <div class="form-check mb-3">
                                        <input class="form-check-input" type="radio" name="odeme_tipi" 
                                               value="havale" id="havale" <?php echo !$ayarlar['kredi_karti_odeme'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="havale">
                                            Havale/EFT
                                        </label>
                                    </div>
                                    <?php endif; ?>
                                </div>

                                <?php if($ayarlar['kredi_karti_odeme']): ?>
                                <!-- Kredi Kartı Formu -->
                                <div id="krediKartiForm">
                                    <?php if($ayarlar['aktif_pos'] == 'paytr'): ?>
                                        <div class="alert alert-info mt-3">
                                            <i class="fas fa-info-circle me-2"></i>
                                            Güvenli ödeme işlemi PayTR ile gerçekleştirilecektir. Ödeme sayfasına yönlendirileceksiniz.
                                        </div>
                                    <?php elseif($ayarlar['aktif_pos'] == 'iyzico'): ?>
                                        <div class="alert alert-info mt-3">
                                            <i class="fas fa-info-circle me-2"></i>
                                            Güvenli ödeme işlemi iyzico ile gerçekleştirilecektir. Ödeme sayfasına yönlendirileceksiniz.
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>

                                <?php if($ayarlar['havale_odeme']): ?>
                                <!-- Havale Bilgileri -->
                                <div id="havaleForm" style="display: <?php echo !$ayarlar['kredi_karti_odeme'] ? 'block' : 'none'; ?>">
                                    <div class="alert alert-info mt-3">
                                        <i class="fas fa-info-circle me-2"></i>
                                        Havale/EFT ile ödeme seçeneğinde siparişiniz ödemeniz bize ulaştıktan sonra hazırlanacaktır.
                                    </div>
                                    <?php
                                    // Banka hesaplarını getir
                                    $banka_sorgu = $db->query("SELECT * FROM banka_hesaplari WHERE durum = 1");
                                    $bankalar = $banka_sorgu->fetchAll(PDO::FETCH_ASSOC);
                                    ?>
                                    <?php foreach($bankalar as $banka): ?>
                                    <div class="form-check mb-3">
                                        <input class="form-check-input" type="radio" name="banka_hesap" 
                                               value="<?php echo $banka['id']; ?>" 
                                               id="banka<?php echo $banka['id']; ?>" 
                                               <?php echo $banka === reset($bankalar) ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="banka<?php echo $banka['id']; ?>">
                                            <strong><?php echo htmlspecialchars($banka['banka_adi']); ?></strong><br>
                                            <small class="text-muted">
                                                IBAN: <?php echo htmlspecialchars($banka['iban']); ?><br>
                                                Hesap Sahibi: <?php echo htmlspecialchars($banka['hesap_sahibi']); ?>
                                            </small>
                                        </label>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>

                                <?php if($ayarlar['recaptcha_durum'] == 1): ?>
                                <div class="mb-3">
                                    <div class="g-recaptcha" data-sitekey="<?php echo $ayarlar['recaptcha_site_key']; ?>" data-hl="tr"></div>
                                    <div id="recaptcha-error" class="invalid-feedback" style="display: none;">
                                        Lütfen "Ben robot değilim" kutusunu işaretleyin.
                                    </div>
                                </div>
                                <script src="https://www.google.com/recaptcha/api.js?hl=tr" async defer></script>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Sipariş Özeti -->
            <div class="col-lg-4 order-lg-2">
                <div class="card cart-summary">
                    <div class="card-body">
                        <h4 class="card-title mb-4">Sipariş Özeti</h4>
                        
                        <?php
                        $ara_toplam = 0;
                        $teslimat_toplam = 0;
                        $teslimat_semtleri = array();
                        $indirim_tutari = 0;
                        
                        if(isset($_SESSION['sepet']) && !empty($_SESSION['sepet'])) {
                            foreach($_SESSION['sepet'] as $urun) {
                                $ara_toplam += $urun['fiyat'] * $urun['adet'];
                                
                                // Her semt için sadece bir kere teslimat ücreti ekle
                                if(!in_array($urun['teslimat_semt'], $teslimat_semtleri)) {
                                    $teslimat_toplam += $urun['teslimat_ucreti'];
                                    $teslimat_semtleri[] = $urun['teslimat_semt'];
                                }
                            }
                        }

                        // İndirim kuponu kontrolü
                        if(isset($_SESSION['kupon'])) {
                            $kupon = $_SESSION['kupon'];
                            if($kupon['indirim_tipi'] == 'yuzde') {
                                $indirim_tutari = $ara_toplam * ($kupon['indirim_miktari'] / 100);
                            } else {
                                $indirim_tutari = $kupon['indirim_miktari'];
                            }
                        }
                        
                        $toplam = $ara_toplam + $teslimat_toplam - $indirim_tutari;
                        ?>
                        
                        <div class="summary-item d-flex justify-content-between mb-3">
                            <span>Ara Toplam</span>
                            <span>₺<?php echo number_format($ara_toplam, 2); ?></span>
                        </div>
                        
                        <div class="summary-item d-flex justify-content-between mb-3">
                            <span>Teslimat Ücreti <?php echo count($teslimat_semtleri) > 1 ? '(' . count($teslimat_semtleri) . ' Farklı Bölge)' : ''; ?></span>
                            <span><?php 
                                if ($teslimat_toplam > 0) {
                                    echo '₺' . number_format($teslimat_toplam, 2);
                                } else {
                                    echo '<span class="text-success">Ücretsiz Teslimat</span>';
                                }
                            ?></span>
                        </div>

                        <?php if($indirim_tutari > 0): ?>
                        <div class="summary-item d-flex justify-content-between mb-3 text-success">
                            <span>İndirim (<?php echo htmlspecialchars($_SESSION['kupon_kodu']); ?>)</span>
                            <span>-₺<?php echo number_format($indirim_tutari, 2); ?></span>
                        </div>
                        <?php endif; ?>
                        
                        <hr>
                        
                        <div class="summary-item d-flex justify-content-between mb-4">
                            <strong>Toplam</strong>
                            <strong>₺<?php echo number_format($toplam, 2); ?></strong>
                        </div>

                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="terms" required>
                            <label class="form-check-label" for="terms">
                                <small>
                                    <a href="#" class="text-decoration-none" data-bs-toggle="modal" data-bs-target="#distanceSaleModal">Mesafeli satış sözleşmesini</a> ve
                                    <a href="#" class="text-decoration-none" data-bs-toggle="modal" data-bs-target="#privacyModal">gizlilik politikasını</a> okudum, onaylıyorum.
                                </small>
                            </label>
                        </div>

                        <button type="submit" name="siparis_tamamla" form="orderForm" class="btn btn-order w-100">
                            <i class="fas fa-check me-2"></i>Siparişi Tamamla
                        </button>
                        <div class="text-center mt-3">
                            <small class="text-muted">
                                <i class="fas fa-lock me-1"></i>
                                256-bit SSL ile güvenli ödeme
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Mesafeli Satış Sözleşmesi Modal -->
<div class="modal fade" id="distanceSaleModal" tabindex="-1" aria-labelledby="distanceSaleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="distanceSaleModalLabel">Mesafeli Satış Sözleşmesi</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <h6>1. TARAFLAR</h6>
                <p>İşbu Mesafeli Satış Sözleşmesi ("Sözleşme"); aşağıda bilgileri bulunan taraflar arasında aşağıda belirtilen hüküm ve şartlar çerçevesinde imzalanmıştır.</p>

                <p><strong>SATICI:</strong><br>
                <?php echo htmlspecialchars($ayarlar['firma_adi']); ?><br>
                Adres: <?php echo htmlspecialchars($ayarlar['adres']); ?><br>
                Tel: <?php echo htmlspecialchars($ayarlar['telefon']); ?><br>
                E-posta: <?php echo htmlspecialchars($ayarlar['email']); ?></p>

                <h6>2. KONU</h6>
                <p>İşbu sözleşmenin konusu, ALICI'nın SATICI'ya ait internet sitesinden elektronik ortamda siparişini yaptığı aşağıda nitelikleri ve satış fiyatı belirtilen ürünün satışı ve teslimi ile ilgili olarak 6502 sayılı Tüketicinin Korunması Hakkında Kanun ve Mesafeli Sözleşmeler Yönetmeliği hükümleri gereğince tarafların hak ve yükümlülüklerinin saptanmasıdır.</p>

                <h6>3. SÖZLEŞME KONUSU ÜRÜN</h6>
                <p>Ürünlerin cinsi ve türü, miktarı, marka/modeli, satış bedeli ve teslimat bilgileri sipariş formunda belirtildiği gibidir.</p>

                <h6>4. GENEL HÜKÜMLER</h6>
                <p>4.1. ALICI, internet sitesinde sözleşme konusu ürünün temel nitelikleri, satış fiyatı ve ödeme şekli ile teslimat ve kargo bedeline ilişkin olarak SATICI tarafından yüklenilen ön bilgileri okuyup bilgi sahibi olduğunu ve elektronik ortamda gerekli teyidi verdiğini beyan eder.</p>
                
                <p>4.2. Sözleşme konusu ürün, yasal 30 günlük süreyi aşmamak koşulu ile her bir ürün için ALICI'nın yerleşim yerinin uzaklığına bağlı olarak internet sitesinde ön bilgiler içinde açıklanan süre içinde ALICI veya gösterdiği adresteki kişi/kuruluşa teslim edilir.</p>

                <h6>5. CAYMA HAKKI</h6>
                <p>5.1. ALICI, hiçbir hukuki ve cezai sorumluluk üstlenmeksizin ve hiçbir gerekçe göstermeksizin, mal satışına ilişkin işlemlerde teslimat tarihinden itibaren 14 (on dört) gün içerisinde cayma hakkını kullanabilir.</p>

                <h6>6. UYUŞMAZLIK ÇÖZÜMÜ</h6>
                <p>İşbu sözleşme ile ilgili çıkacak ihtilaflarda; her yıl Ticaret Bakanlığı tarafından ilan edilen değere kadar Tüketici Hakem Heyetleri, bu değerin üzerindeki ihtilaflarda ise Tüketici Mahkemeleri yetkilidir.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
            </div>
        </div>
    </div>
</div>

<!-- Gizlilik Politikası Modal -->
<div class="modal fade" id="privacyModal" tabindex="-1" aria-labelledby="privacyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="privacyModalLabel">Gizlilik Politikası</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <h6>1. GİZLİLİK POLİTİKASI NEDİR?</h6>
                <p>Bu gizlilik politikası, web sitemizi ziyaret ettiğinizde veya hizmetlerimizi kullandığınızda kişisel verilerinizin nasıl toplandığını, kullanıldığını ve korunduğunu açıklar.</p>

                <h6>2. TOPLANAN BİLGİLER</h6>
                <p>Sizden aşağıdaki bilgileri toplayabiliriz:</p>
                <ul>
                    <li>Ad ve soyadınız</li>
                    <li>İletişim bilgileriniz (e-posta adresi, telefon numarası)</li>
                    <li>Teslimat adresi</li>
                    <li>Ödeme bilgileri</li>
                    <li>Sipariş geçmişi</li>
                </ul>

                <h6>3. BİLGİLERİN KULLANIMI</h6>
                <p>Topladığımız bilgileri aşağıdaki amaçlar için kullanırız:</p>
                <ul>
                    <li>Siparişlerinizi işleme almak ve teslim etmek</li>
                    <li>Müşteri hizmetleri sağlamak</li>
                    <li>Size özel teklifler ve promosyonlar sunmak (izin vermeniz halinde)</li>
                    <li>Hizmetlerimizi geliştirmek</li>
                </ul>

                <h6>4. BİLGİLERİN KORUNMASI</h6>
                <p>Kişisel verilerinizin güvenliği bizim için önemlidir. Bilgilerinizi korumak için uygun teknik ve organizasyonel önlemler alıyoruz.</p>

                <h6>5. BİLGİLERİN PAYLAŞIMI</h6>
                <p>Kişisel verilerinizi, yasal zorunluluklar dışında üçüncü taraflarla paylaşmıyoruz. Verileriniz sadece sipariş sürecinde ilgili kargo firması ile paylaşılmaktadır.</p>

                <h6>6. HAKLARINIZ</h6>
                <p>6698 sayılı Kişisel Verilerin Korunması Kanunu kapsamında aşağıdaki haklara sahipsiniz:</p>
                <ul>
                    <li>Kişisel verilerinizin işlenip işlenmediğini öğrenme</li>
                    <li>Kişisel verileriniz işlenmişse buna ilişkin bilgi talep etme</li>
                    <li>Kişisel verilerinizin işlenme amacını ve bunların amacına uygun kullanılıp kullanılmadığını öğrenme</li>
                    <li>Kişisel verilerinizin düzeltilmesini veya silinmesini isteme</li>
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
            </div>
        </div>
    </div>
</div>

<!-- Footer -->
<?php include 'includes/footer.php'; ?>

<?php if(isset($_SESSION['paytr_token'])): ?>
<script>
    // PayTR iframe'i mevcut sayfaya yükle
    var iframeContainer = document.getElementById('paytr_frame_container');
    if(iframeContainer) {
        iframeContainer.innerHTML = '<iframe src="https://www.paytr.com/odeme/guvenli/<?php echo $_SESSION['paytr_token'];?>" id="paytriframe" frameborder="0" scrolling="no" style="width: 100%;"></iframe>';
        iFrameResize({}, '#paytriframe');
    }
</script>
<?php 
    unset($_SESSION['paytr_token']); // Token'ı temizle
endif; 
?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Telefon formatı için fonksiyonlar
    const aliciTelefonInput = document.querySelector('input[name="alici_telefon"]');
    const gondericiTelefonInput = document.querySelector('input[name="gonderici_telefon"]');
    const siparisForm = document.getElementById('orderForm');
    const termsCheckbox = document.getElementById('terms');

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

    function setupPhoneInput(input) {
        if (!input) return;

        let previousValue = '';
        let previousCursor = 0;
        input.placeholder = '05XX XXX XX XX';

        input.addEventListener('input', function(e) {
            const currentCursor = e.target.selectionStart;
            let value = e.target.value.replace(/\D/g, '');
            
            // Silme işlemi kontrolü
            if (value.length < previousValue.replace(/\D/g, '').length) {
                // Boşluk karakterinde silme yapılıyorsa, bir önceki rakamı da sil
                const deletedChar = previousValue[currentCursor];
                if (deletedChar === ' ') {
                    value = value.slice(0, currentCursor - 1) + value.slice(currentCursor - 1);
                }
            }

            // Temel kuralları uygula
            if (value.length > 0 && value[0] !== '0') value = '0' + value;
            if (value.length > 1 && value[1] !== '5') value = value[0];
            if (value.length > 11) value = value.slice(0, 11);

            // Formatlanmış değeri ayarla
            const formattedValue = formatPhoneNumber(value);
            input.value = formattedValue;

            // Cursor pozisyonunu ayarla
            let newCursor = currentCursor;
            
            // Silme işleminde
            if (value.length < previousValue.replace(/\D/g, '').length) {
                if (previousValue[currentCursor] === ' ') {
                    newCursor = Math.max(currentCursor - 1, 0);
                } else {
                    newCursor = currentCursor;
                }
            } 
            // Ekleme işleminde
            else {
                // Boşluk eklendiyse cursor'ı bir ileri al
                const addedSpace = formattedValue.length > previousValue.length && 
                                 formattedValue[currentCursor] === ' ';
                
                // Yeni rakam eklendiğinde cursor'ı bir ileri al
                const addedDigit = formattedValue.length > previousValue.length;
                
                if (addedSpace) {
                    newCursor = currentCursor + 1;
                } else if (addedDigit) {
                    newCursor = currentCursor + 1;
                }

                // Maksimum cursor pozisyonunu kontrol et
                newCursor = Math.min(newCursor, formattedValue.length);
            }

            // Cursor'ı ayarla (daha güvenilir yöntem)
            const finalCursor = newCursor;
            setTimeout(() => {
                input.setSelectionRange(finalCursor, finalCursor);
            }, 0);

            previousValue = formattedValue;
            previousCursor = newCursor;
        });

        // Paste olayını engelle ve düzenle
        input.addEventListener('paste', function(e) {
            e.preventDefault();
            const pastedText = (e.clipboardData || window.clipboardData).getData('text');
            const numericValue = pastedText.replace(/\D/g, '').slice(0, 11);
            
            if (numericValue) {
                const formattedValue = formatPhoneNumber(numericValue);
                input.value = formattedValue;
                
                // Cursor'ı sona al
                const finalPosition = formattedValue.length;
                setTimeout(() => {
                    input.setSelectionRange(finalPosition, finalPosition);
                }, 0);
            }
        });
    }

    // Her iki telefon input'u için format kontrolünü uygula
    setupPhoneInput(aliciTelefonInput);
    setupPhoneInput(gondericiTelefonInput);

    if(siparisForm) {
        siparisForm.addEventListener('submit', function(e) {
            // Sözleşme kontrolü
            if(!termsCheckbox.checked) {
                e.preventDefault();
                const termsError = document.createElement('div');
                termsError.className = 'invalid-feedback d-block';
                termsError.textContent = 'Lütfen mesafeli satış sözleşmesini ve gizlilik politikasını onaylayın.';
                termsCheckbox.parentElement.appendChild(termsError);
                termsCheckbox.focus();
                return;
            }

            <?php if($ayarlar['recaptcha_durum'] == 1): ?>
            // reCAPTCHA kontrolü
            const recaptchaResponse = grecaptcha.getResponse();
            const recaptchaError = document.getElementById('recaptcha-error');
            const recaptchaElement = document.querySelector('.g-recaptcha');
            
            if(!recaptchaResponse) {
                e.preventDefault();
                recaptchaError.style.display = 'block';
                // reCAPTCHA elementine scroll
                if(recaptchaElement) {
                    recaptchaElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return;
            } else {
                recaptchaError.style.display = 'none';
            }
            <?php endif; ?>

            // Telefon numaralarını kontrol et
            const aliciTelefon = aliciTelefonInput.value.replace(/\D/g, '');
            const gondericiTelefon = gondericiTelefonInput.value.replace(/\D/g, '');
            
            let hataVar = false;
            let hataMetni = '';

            // Alıcı telefon kontrolü
            if (aliciTelefon.length !== 11 || !aliciTelefon.startsWith('05')) {
                hataVar = true;
                hataMetni = 'Alıcı telefon numarası 05 ile başlamalı ve 11 haneli olmalıdır.';
            }
            
            // Gönderici telefon kontrolü
            if (gondericiTelefon.length !== 11 || !gondericiTelefon.startsWith('05')) {
                hataVar = true;
                hataMetni = hataMetni ? hataMetni + '\nGönderici telefon numarası 05 ile başlamalı ve 11 haneli olmalıdır.' : 'Gönderici telefon numarası 05 ile başlamalı ve 11 haneli olmalıdır.';
            }

            if (hataVar) {
                e.preventDefault();
                alert(hataMetni);
                return;
            }
        });
    }

    // Modal işlemleri için Bootstrap'i başlat
    var myModals = [].slice.call(document.querySelectorAll('.modal'));
    var modalInstances = myModals.map(function(modal) {
        return new bootstrap.Modal(modal);
    });

    <?php if($ayarlar['kredi_karti_odeme'] && $ayarlar['havale_odeme']): ?>
    // Ödeme seçenekleri arasında geçiş
    const krediKarti = document.getElementById('krediKarti');
    const havale = document.getElementById('havale');
    const krediKartiForm = document.getElementById('krediKartiForm');
    const havaleForm = document.getElementById('havaleForm');
    
    if(krediKarti && havale) {
        krediKarti.addEventListener('change', function() {
            krediKartiForm.style.display = 'block';
            havaleForm.style.display = 'none';
        });

        havale.addEventListener('change', function() {
            krediKartiForm.style.display = 'none';
            havaleForm.style.display = 'block';
        });
            }
    
    // Kredi kartı numarası formatı
    const kartNo = document.querySelector('input[name="kart_no"]');
    if(kartNo) {
        kartNo.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            value = value.replace(/(.{4})/g, '$1 ');
            e.target.value = value.trim();
        });
    }
    <?php endif; ?>
});
</script>
<!-- Resim Modal -->
<div class="modal fade" id="imageModal" tabindex="-1" aria-labelledby="imageModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header border-0">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body text-center p-0">
                <img src="" id="modalImage" class="img-fluid" alt="Özel Alan Resmi">
            </div>
        </div>
    </div>
</div>

<script>
function openImageModal(imageUrl) {
    document.getElementById('modalImage').src = imageUrl;
    var imageModal = new bootstrap.Modal(document.getElementById('imageModal'));
    imageModal.show();
}
</script>

<script>
document.getElementById('isimsiz_gonder').addEventListener('change', function() {
    var gondericiInput = document.querySelector('input[name="gonderici_ismi"]');
    if (this.checked) {
        gondericiInput.value = 'İsimsiz Gönderim';
        gondericiInput.readOnly = true;
    } else {
        gondericiInput.value = '';
        gondericiInput.readOnly = false;
    }
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Hazır mesaj seçimi
    const hazirMesajSelect = document.getElementById('hazir_mesajlar');
    const kartNotuTextarea = document.getElementById('kart_notu');

    hazirMesajSelect.addEventListener('change', function() {
        const secilenOption = this.options[this.selectedIndex];
        if (secilenOption && secilenOption.dataset.mesaj) {
            kartNotuTextarea.value = secilenOption.dataset.mesaj;
            kartNotuTextarea.focus();
        }
    });
});
</script>

<!-- Stil ekleyelim -->
<style>
.text-success {
    color: var(--primary-purple) !important;
    font-weight: 500;
    font-size: 0.95em;
}

/* Mobil için stil */
@media (max-width: 768px) {
    .text-success {
        font-size: 0.9em;
    }
}
</style>