<?php include 'includes/header.php';

// Müşteri bilgilerini getir
$musteri = null;
if(isset($_SESSION['musteri_id'])) {
    $musteri_sorgu = $db->prepare("SELECT * FROM musteriler WHERE musteri_id = ?");
    $musteri_sorgu->execute([$_SESSION['musteri_id']]);
    $musteri = $musteri_sorgu->fetch(PDO::FETCH_ASSOC);
}

// Sepete ürün ekleme işlemi
if(isset($_POST['sepete_ekle'])) {
    $urun_id = (int)$_POST['urun_id'];
    $adet = (int)$_POST['adet'];
    $teslimat_semt = (int)$_POST['teslimat_semt'];
    $teslimat_tarih = htmlspecialchars($_POST['teslimat_tarih']);
    $teslimat_saat = htmlspecialchars($_POST['teslimat_saat']);

    // Özel alanları al
    $ozel_alanlar = [];
    if(isset($_POST['ozel_alan']) && is_array($_POST['ozel_alan'])) {
        foreach($_POST['ozel_alan'] as $alan_id => $alan_bilgi) {
            if(isset($_POST['ozel_alan'][$alan_id]['deger'])) {
                $ozel_alanlar[] = [
                    'alan_id' => $alan_id,
                    'alan_adi' => $alan_bilgi['alan_adi'],
                    'alan_tipi' => $alan_bilgi['alan_tipi'],
                    'deger' => htmlspecialchars($_POST['ozel_alan'][$alan_id]['deger'])
                ];
            }
        }
    }

    // Tarih formatını kontrol et
    $tarih_kontrol = DateTime::createFromFormat('d.m.Y', $teslimat_tarih);
    if ($tarih_kontrol === false) {
        header("Location: " . $_SERVER['HTTP_REFERER'] . "?hata=gecersiz_tarih");
        exit;
    }
    
    // Teslimat semtinin ücretini al
    $stmt = $db->prepare("SELECT g.*, i.adi as il_adi, ic.adi as ilce_adi, m.adi as mahalle_adi 
                          FROM gonderim g
                          LEFT JOIN iller i ON g.il_id = i.id
                          LEFT JOIN ilceler ic ON g.ilce_id = ic.id
                          LEFT JOIN mahalleler m ON g.mahalle_id = m.id
                          WHERE g.id = :semt_id AND g.durum = 'aktif'");
    $stmt->bindParam(':semt_id', $teslimat_semt, PDO::PARAM_INT);
    $stmt->execute();
    $teslimat_bilgisi = $stmt->fetch(PDO::FETCH_ASSOC);

    if($teslimat_bilgisi) {
        // Mahalle adından "MAHALLESİ" kelimesini kaldır
        $mahalle_adi = str_replace(' MAHALLESİ', '', $teslimat_bilgisi['mahalle_adi']);
        
        // Tam adres oluştur
        $tam_adres = $teslimat_bilgisi['il_adi'] . ' / ' . 
                     $teslimat_bilgisi['ilce_adi'] . ' / ' . 
                     $mahalle_adi;
                 
        // Ürün bilgilerini veritabanından çek
        $stmt = $db->prepare("SELECT * FROM urunler WHERE urun_id = :urun_id AND durum = 1");
        $stmt->bindParam(':urun_id', $urun_id, PDO::PARAM_INT);
        $stmt->execute();
        $urun = $stmt->fetch(PDO::FETCH_ASSOC);

        if($urun) {
            // Session'da sepet yoksa oluştur
            if(!isset($_SESSION['sepet'])) {
                $_SESSION['sepet'] = array();
            }

            // Ürünü sepete ekle
            $sepet_urunu = array(
                'urun_id' => $urun_id,
                'urun_adi' => $urun['urun_adi'],
                'fiyat' => $urun['indirimli_fiyat'] ? $urun['indirimli_fiyat'] : $urun['fiyat'],
                'adet' => $adet,
                'resim_url' => $urun['resim_url'],
                'teslimat_semt' => $teslimat_semt,
                'teslimat_semt_adi' => $tam_adres,
                'teslimat_ucreti' => $teslimat_bilgisi['fiyat'],
                'teslimat_tarih' => $teslimat_tarih,
                'teslimat_saat' => $teslimat_saat,
                'ozel_alanlar' => $ozel_alanlar
            );

            // Aynı ürün varsa güncelle, yoksa ekle
            $urun_var = false;
            foreach($_SESSION['sepet'] as $key => $item) {
                if($item['urun_id'] == $urun_id && 
                   $item['teslimat_semt'] == $teslimat_semt && 
                   $item['teslimat_tarih'] == $teslimat_tarih && 
                   $item['teslimat_saat'] == $teslimat_saat) {
                    $_SESSION['sepet'][$key]['adet'] += $adet;
                    $urun_var = true;
                    break;
                }
            }

            if(!$urun_var) {
                $_SESSION['sepet'][] = $sepet_urunu;
            }
        }
    } else {
        header("Location: " . $_SERVER['HTTP_REFERER'] . "?hata=gecersiz_semt");
        exit;
    }
}

// Adet artırma işlemi
if(isset($_POST['adet_artir']) && isset($_POST['urun_id'])) {
    $urun_id = (int)$_POST['urun_id'];
    foreach($_SESSION['sepet'] as $key => $item) {
        if($item['urun_id'] == $urun_id) {
            $_SESSION['sepet'][$key]['adet']++;
            break;
        }
    }
}

// Adet azaltma işlemi
if(isset($_POST['adet_azalt']) && isset($_POST['urun_id'])) {
    $urun_id = (int)$_POST['urun_id'];
    foreach($_SESSION['sepet'] as $key => $item) {
        if($item['urun_id'] == $urun_id) {
            if($_SESSION['sepet'][$key]['adet'] > 1) {
                $_SESSION['sepet'][$key]['adet']--;
            }
            break;
        }
    }
}

// Sepetten ürün silme işlemi
if(isset($_POST['urun_sil']) && isset($_POST['urun_id'])) {
    $silinecek_urun_id = (int)$_POST['urun_id'];
    foreach($_SESSION['sepet'] as $key => $item) {
        if($item['urun_id'] == $silinecek_urun_id) {
            unset($_SESSION['sepet'][$key]);
            break;
        }
    }
    // Sepet boşsa array'i yeniden indexle
    if(empty($_SESSION['sepet'])) {
        $_SESSION['sepet'] = array_values($_SESSION['sepet']);
    }
}

// Sepet toplamını hesapla
$sepet_toplam = 0;
$teslimat_toplam = 0;
$teslimat_semtleri = array();

if(isset($_SESSION['sepet']) && !empty($_SESSION['sepet'])) {
    // Önce ürün toplamlarını hesapla
    foreach($_SESSION['sepet'] as $item) {
        $sepet_toplam += $item['fiyat'] * $item['adet'];
        
        // Her semt için sadece bir kere teslimat ücreti ekle
        if(!in_array($item['teslimat_semt'], $teslimat_semtleri)) {
            $teslimat_toplam += $item['teslimat_ucreti'];
            $teslimat_semtleri[] = $item['teslimat_semt'];
        }
    }
}

// Ek ürünleri getir
$ek_urunler = [];
if(isset($_SESSION['sepet']) && !empty($_SESSION['sepet'])) {
    try {
        $ek_urun_sorgu = $db->prepare("SELECT * FROM urunler WHERE urun_kodu LIKE 'EK%' AND durum = 1 ORDER BY RAND()");
        $ek_urun_sorgu->execute();
        $ek_urunler = $ek_urun_sorgu->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        // Hata durumunda sessizce devam et
    }
}
?>
    <title><?php echo $ayarlar['firma_adi']; ?> - Sepetim</title>
    <style>
        .additional-products {
            background: #fff;
            border: 1px solid rgba(0,0,0,.08);
            border-radius: 16px;
            padding: 1.5rem;
            margin-top: 2rem;
        }
        
        .additional-products .section-title {
            margin-bottom: 1.5rem;
        }
        
        .additional-products .section-title span {
            font-size: 0.9rem;
            color: #666;
            font-weight: 500;
            text-align: center;
        }

        .scroll-controls .btn-scroll {
            width: 32px;
            height: 32px;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: #fff;
            border: 1px solid rgba(108,92,231,0.2);
            color: var(--primary-purple);
            transition: all 0.2s ease;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }

        .scroll-controls .btn-scroll:hover {
            background:var(--primary-purple);
            color: #fff;
            border-color: var(--primary-purple);
        }

        .scroll-controls .btn-scroll.disabled {
            opacity: 0.5;
            cursor: not-allowed;
            pointer-events: none;
        }

        .scroll-controls .btn-scroll i {
            font-size: 0.8rem;
        }

        .products-scroll {
            margin: 0 -1.5rem;
            padding: 0 1.5rem;
            position: relative;
        }

        .products-scroll .d-flex {
            gap: 1rem;
            -ms-overflow-style: none;
            scrollbar-width: none;
            scroll-behavior: smooth;
        }

        .products-scroll .d-flex::-webkit-scrollbar {
            display: none;
        }

        .col-scroll {
            flex: 0 0 auto;
            width: 220px;
        }
        
        .additional-products .card {
            transition: all 0.2s ease;
            border: 1px solid rgba(0,0,0,.06);
            border-radius: 12px;
            overflow: hidden;
            height: 100%;
            background: #fff;
        }
        
        .additional-products .card:hover {
            border-color: var(--primary-purple);
        }
        
        .additional-products .card-img-wrapper {
            position: relative;
            padding-top: 100%;
            overflow: hidden;
            margin-bottom: -0.5rem;
        }
        
        .additional-products .card-img-top {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            padding: 0.5rem;
        }
        
        .additional-products .card-body {
            padding: 0.35rem;
            background: #fff;
            text-align: center !important;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: auto;
        }
        
        .additional-products .product-info {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 35px;
            width: 100%;
            text-align: center !important;
        }
        
        .additional-products .card-title {
            font-size: 0.75rem;
            line-height: 1.1;
            font-weight: 500;
            color: #333;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            max-height: 2.2em;
            margin-bottom: 0.1rem;
            width: 100%;
            text-align: center !important;
            padding: 0;
        }
        
        .additional-products .card-title.mb-2 {
            margin-bottom: 0.2rem !important;
        }
        
        .additional-products .card-text {
            text-align: center !important;
            width: 100%;
            margin: 0;
            line-height: 1;
        }
        
        .additional-products .price {
            color: var(--primary-purple);
            font-weight: 600;
            font-size: 0.9rem;
            display: block;
        }
        
        .additional-products .btn-light {
            width: 32px;
            height: 32px;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff;
            border: 1px solid rgba(108,92,231,0.3);
            border-radius: 50%;
            position: absolute;
            bottom: 0.75rem;
            right: 0.75rem;
            z-index: 2;
            transition: all 0.2s ease;
        }
        
        .additional-products .btn-light:hover {
            background: var(--primary-purple);
            border-color: var(--primary-purple);
            transform: scale(1.1);
        }
        
        .additional-products .btn-light:hover .fa-plus {
            color: #fff;
        }
        
        .additional-products .fa-plus {
            font-size: 0.8rem;
            color: var(--primary-purple); 
            transition: all 0.2s ease;
        }
        
        @media (max-width: 768px) {
            .additional-products {
                padding: 0.75rem;
                margin-top: 1rem;
            }

            .products-scroll {
                margin: 0 -0.75rem;
                padding: 0 0.75rem;
            }
            
            .col-scroll {
                width: 140px;
            }
            
            .additional-products .product-info {
                min-height: 32px;
            }
            
            .additional-products .card-title {
                font-size: 0.7rem;
                line-height: 1.1;
                margin-bottom: 0.1rem;
                max-height: 2.2em;
            }
            
            .additional-products .card-body {
                padding: 0.25rem;
            }

            .additional-products .price {
                font-size: 0.75rem;
            }
            
            .additional-products .btn-light {
                width: 24px;
                height: 24px;
                bottom: 0.35rem;
                right: 0.35rem;
            }

            .additional-products .card-img-top {
                padding: 0.35rem;
            }

            .section-title {
                margin-bottom: 0.75rem;
            }

            .scroll-controls .btn-scroll {
                width: 24px;
                height: 24px;
            }

            .scroll-controls .btn-scroll i {
                font-size: 0.65rem;
            }
        }

        .text-success {
            color: var(--primary-purple) !important;
            font-weight: 500;
            font-size: 0.95em;
        }
    </style>
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

 <!-- Sepet -->
 <section class="cart-section py-5">
    <div class="container">
    <?php if(isset($_SESSION['siparis_hata'])): ?>
            <div class="alert alert-warning alert-dismissible fade show mt-3" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php 
                echo $_SESSION['siparis_hata']; 
                unset($_SESSION['siparis_hata']); 
                ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
            </div>
        <?php endif; ?>
      <div class="row">
        <!-- Sepet Özeti -->
        <div class="col-lg-4 order-lg-2">
          <div class="card cart-summary">
            <div class="card-body">
              <h4 class="card-title mb-4">Sipariş Özeti</h4>
              
              <div class="summary-item d-flex justify-content-between mb-3">
                  <span>Ara Toplam</span>
                  <span>₺<?php echo number_format($sepet_toplam, 2); ?></span>
              </div>

              <?php
              $toplam_fiyat = 0;
              $indirim_tutari = 0;
              
              // Sepetteki ürünlerin toplam tutarını hesapla
              if(isset($_SESSION['sepet']) && count($_SESSION['sepet']) > 0) {
                  foreach($_SESSION['sepet'] as $urun) {
                      $toplam_fiyat += $urun['fiyat'] * $urun['adet'];
                  }
              }

              // Kupon işlemleri
              if(isset($_POST['kupon_uygula'])) {
                  if(!isset($_SESSION['musteri_id'])) {
                      echo '<div class="alert alert-warning">Kupon kullanmak için lütfen üye girişi yapın.</div>';
                  } else {
                      $kupon_kodu = htmlspecialchars(trim($_POST['kupon_kodu']));
                      
                      // Kupon kontrolü
                      $stmt = $db->prepare("SELECT * FROM indirim_kuponlari WHERE kupon_kodu = ? AND durum = 1 
                                           AND baslangic_tarihi <= CURRENT_DATE AND bitis_tarihi >= CURRENT_DATE 
                                           AND (kullanim_limiti = 0 OR kullanim_sayisi < kullanim_limiti)");
                      $stmt->execute([$kupon_kodu]);
                      $kupon = $stmt->fetch(PDO::FETCH_ASSOC);

                      if($kupon) {
                          // Minimum sepet tutarı kontrolü
                          if($toplam_fiyat >= $kupon['minimum_sepet_tutari']) {
                              // Email ile daha önce bu kupon kullanılmış mı kontrol et
                              $kupon_kontrol = $db->prepare("SELECT COUNT(*) as sayi FROM kupon_kullanimlari WHERE kupon_kodu = ? AND (email = ? OR ip_adresi = ?)");
                              $kupon_kontrol->execute([$kupon_kodu, $musteri['email'], $_SERVER['REMOTE_ADDR']]);
                              $kupon_kullanim = $kupon_kontrol->fetch(PDO::FETCH_ASSOC);

                              if($kupon_kullanim['sayi'] > 0) {
                                  echo '<div class="alert alert-danger">Bu kupon kodunu daha önce kullandınız veya aynı IP adresinden başka bir kullanım mevcut. Her kupon kodu sadece bir kez kullanılabilir.</div>';
                              } else {
                                  $_SESSION['kupon_kodu'] = $kupon_kodu;
                                  $_SESSION['kupon'] = $kupon;
                              }
                          } else {
                              echo '<div class="alert alert-warning">Bu kuponu kullanmak için minimum sepet tutarı ₺' . number_format($kupon['minimum_sepet_tutari'], 2) . ' olmalıdır.</div>';
                          }
                      } else {
                          echo '<div class="alert alert-danger">Geçersiz kupon kodu veya kupon süresi dolmuş.</div>';
                      }
                  }
              }

              // Kupon kaldırma
              if(isset($_POST['kupon_kaldir'])) {
                  unset($_SESSION['kupon_kodu']);
                  unset($_SESSION['kupon']);
              }

              // Eğer aktif kupon varsa indirim tutarını hesapla
              if(isset($_SESSION['kupon'])) {
                  $kupon = $_SESSION['kupon'];
                  if($kupon['indirim_tipi'] == 'yuzde') {
                      $indirim_tutari = $toplam_fiyat * ($kupon['indirim_miktari'] / 100);
                  } else {
                      $indirim_tutari = $kupon['indirim_miktari'];
                  }
              }
              ?>

            <?php if (isset($_SESSION['sepet']) && count($_SESSION['sepet']) > 0): ?>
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

            <?php endif; ?>
              <hr>
              
              <div class="summary-item d-flex justify-content-between mb-4">
                  <strong>Toplam</strong>
                  <strong>₺<?php echo number_format($sepet_toplam + $teslimat_toplam - $indirim_tutari, 2); ?></strong>
              </div>

              <?php if(isset($_SESSION['sepet']) && count($_SESSION['sepet']) > 0): ?>
              <div class="promo-code mb-4">
                  <form action="" method="POST">
                      <label class="form-label">İndirim Kodu</label>
                      <div class="input-group mb-2">
                          <input type="text" name="kupon_kodu" class="form-control" placeholder="İndirim kodu girin" value="<?php echo isset($_SESSION['kupon_kodu']) ? htmlspecialchars($_SESSION['kupon_kodu']) : ''; ?>">
                          <?php if(isset($_SESSION['kupon_kodu'])): ?>
                              <button type="submit" name="kupon_kaldir" class="btn btn-danger">Kaldır</button>
                          <?php else: ?>
                              <button type="submit" name="kupon_uygula" class="btn btn-outline-secondary">Uygula</button>
                          <?php endif; ?>
                      </div>
                  </form>
              </div>

              <?php if(isset($_SESSION['musteri_id'])): ?>
                <a href="<?php echo $domain; ?>/siparis" class="btn btn-order w-100">Ödemeye Geç</a>
              <?php else: ?>
                <button class="btn btn-order w-100" data-bs-toggle="modal" data-bs-target="#loginModal">Ödemeye Geç</button>
              <?php endif; ?>
              <?php else: ?>
              <a href="<?php echo $domain; ?>" class="btn btn-order w-100">
                <i class="fas fa-shopping-cart me-2"></i>
                Alışverişe Başla
              </a>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <!-- Üyelik Modal -->
        <div class="modal fade" id="loginModal" tabindex="-1" aria-labelledby="loginModalLabel" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
              <div class="modal-header border-0">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
              </div>
              <div class="modal-body text-center p-4">
                <div class="modal-icon mb-3">
                  <i class="fas fa-lock"></i>
                </div>
                <h5 class="modal-title mb-2" id="loginModalLabel"><span class="text-success">Ödeme Yöntemi</span></h5>
                <div class="d-flex flex-column gap-2">
                  <a href="<?php echo $domain; ?>/uye-giris" class="btn btn-primary login-btn">
                    <i class="fas fa-user me-2"></i>
                    Üye Girişi
                  </a>
                  <div class="position-relative my-1">
                    <hr>
                    <span class="position-absolute top-50 start-50 translate-middle px-2 bg-white text-muted small">veya</span>
                  </div>
                  <a href="<?php echo $domain; ?>/siparis" class="btn btn-light guest-btn">
                    <i class="fas fa-arrow-right me-2"></i>
                    Üye Olmadan Devam
                  </a>
                </div>
                <div class="mt-3">
                  <small class="text-muted">
                    <i class="fas fa-shield-alt me-1"></i>
                    Güvenli Ödeme
                  </small>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Sepet Ürünleri -->
        <div class="col-lg-8 order-lg-1">
          <div class="cart-items">
            <h2 class="mb-4">Sepetim (<?php echo isset($_SESSION['sepet']) ? count($_SESSION['sepet']) : 0; ?> Ürün)</h2>

            <?php if(isset($_SESSION['sepet']) && count($_SESSION['sepet']) > 0): ?>
                <?php foreach($_SESSION['sepet'] as $urun): ?>
                <!-- Sepet Ürün -->
                <div class="cart-item mb-3">
                    <div class="card">
                        <div class="card-body">
                            <div class="row">
                                <!-- Ürün Resmi -->
                                <div class="col-md-2">
                                    <img src="<?php echo $domain; ?>/<?php echo htmlspecialchars($urun['resim_url'] == 'img/default.jpg' ? 'img/urun-resmi-yok.jpg' : $urun['resim_url']); ?>" 
                                         alt="<?php echo htmlspecialchars($urun['urun_adi']); ?>" 
                                         class="img-fluid">
                                </div>
                                
                                <!-- Ürün Bilgileri -->
                                <div class="col-md-4">
                                    <div class="title-container">
                                        <h5 class="card-title"><?php echo htmlspecialchars(ucwords(strtolower($urun['urun_adi']))); ?></h5>
                                        <!-- Mobil için silme butonu -->
                                        <form action="" method="POST" class="d-md-none">
                                            <input type="hidden" name="urun_id" value="<?php echo $urun['urun_id']; ?>">
                                            <button type="submit" name="urun_sil" class="btn btn-link">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                    <p class="card-text text-muted">
                                        Teslimat: <?php echo htmlspecialchars($urun['teslimat_tarih']); ?> 
                                        <?php echo htmlspecialchars($urun['teslimat_saat']); ?>
                                    </p>
                                    <p class="card-text text-muted">
                                        Bölge: <?php echo htmlspecialchars($urun['teslimat_semt_adi']); ?>
                                    </p>

                                     <!-- Özel Alanlar -->
                                     <?php if(isset($urun['ozel_alanlar'])): ?>
                                        <?php foreach($urun['ozel_alanlar'] as $alan): ?>
                                            <p class="card-text text-muted">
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
                                    
                                    <!-- Mobil için adet ve fiyat -->
                                    <div class="quantity-price-container d-md-none">
                                        <div class="quantity-selector">
                                            <form action="" method="POST" class="d-flex align-items-center">
                                                <input type="hidden" name="urun_id" value="<?php echo $urun['urun_id']; ?>">
                                                <button type="submit" name="adet_azalt" class="btn btn-sm btn-outline-secondary" <?php echo $urun['adet'] <= 1 ? 'disabled' : ''; ?>>-</button>
                                                <input type="number" class="form-control form-control-sm mx-2" value="<?php echo $urun['adet']; ?>" readonly>
                                                <button type="submit" name="adet_artir" class="btn btn-sm btn-outline-secondary">+</button>
                                            </form>
                                        </div>
                                        <span class="price">₺<?php echo number_format($urun['fiyat'] * $urun['adet'], 2); ?></span>
                                    </div>
                                </div>
                                
                                <!-- Desktop için adet seçici -->
                                <div class="col-md-2 d-none d-md-block">
                                    <div class="quantity-selector">
                                        <form action="" method="POST" class="d-flex align-items-center">
                                            <input type="hidden" name="urun_id" value="<?php echo $urun['urun_id']; ?>">
                                            <button type="submit" name="adet_azalt" class="btn btn-sm btn-outline-secondary" <?php echo $urun['adet'] <= 1 ? 'disabled' : ''; ?>>-</button>
                                            <input type="number" class="form-control form-control-sm mx-2" value="<?php echo $urun['adet']; ?>" readonly style="width: 50px; text-align: center;">
                                            <button type="submit" name="adet_artir" class="btn btn-sm btn-outline-secondary">+</button>
                                        </form>
                                    </div>
                                </div>
                                
                                <!-- Desktop için fiyat -->
                                <div class="col-md-2 d-none d-md-block">
                                    <span class="price d-flex justify-content-end align-items-end h-100 pb-2">₺<?php echo number_format($urun['fiyat'] * $urun['adet'], 2); ?></span>
                                </div>
                                
                                <!-- Desktop için silme butonu -->
                                <div class="col-md-2 text-end d-none d-md-block">
                                    <form action="" method="POST">
                                        <input type="hidden" name="urun_id" value="<?php echo $urun['urun_id']; ?>">
                                        <button type="submit" name="urun_sil" class="btn btn-link text-danger">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-cart-alert">
                    <div class="empty-cart-icon">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                    <h4>Sepetinizde Ürün Bulunmamaktadır</h4>
                    <p>Hemen alışverişe başlayarak sepetinizi doldurun.</p>
                    <a href="<?php echo $domain; ?>" class="btn btn-order">
                        <i class="fas fa-shopping-bag me-2"></i>
                        Alışverişe Başla
                    </a>
                </div>
            <?php endif; ?>

            <?php if(isset($_SESSION['sepet']) && !empty($_SESSION['sepet']) && !empty($ek_urunler)): ?>
            <!-- Ek Ürünler Bölümü -->
            <div class="additional-products">
                <div class="section-title d-flex justify-content-between align-items-center">
                    <span>Birlikte İyi Gider</span>
                    <div class="scroll-controls d-flex">
                        <button class="btn btn-scroll me-2" id="scrollLeft">
                            <i class="fas fa-chevron-left"></i>
                        </button>
                        <button class="btn btn-scroll" id="scrollRight">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    </div>
                </div>

                <div class="products-scroll">
                    <div class="d-flex flex-nowrap overflow-auto pb-2" id="productsContainer">
                        <?php foreach($ek_urunler as $ek_urun): ?>
                        <div class="col-scroll">
                            <div class="card h-100">
                                <div class="card-img-wrapper">
                                    <img src="<?php echo $domain . '/' . ($ek_urun['resim_url'] == 'img/default.jpg' ? 'img/urun-resmi-yok.jpg' : $ek_urun['resim_url']); ?>" 
                                         class="card-img-top" 
                                         alt="<?php echo htmlspecialchars($ek_urun['urun_adi']); ?>">
                                    <form action="" method="POST">
                                        <input type="hidden" name="urun_id" value="<?php echo $ek_urun['urun_id']; ?>">
                                        <input type="hidden" name="adet" value="1">
                                        <?php
                                        $ilk_urun = reset($_SESSION['sepet']);
                                        ?>
                                        <input type="hidden" name="teslimat_semt" value="<?php echo $ilk_urun['teslimat_semt']; ?>">
                                        <input type="hidden" name="teslimat_tarih" value="<?php echo $ilk_urun['teslimat_tarih']; ?>">
                                        <input type="hidden" name="teslimat_saat" value="<?php echo $ilk_urun['teslimat_saat']; ?>">
                                        <button type="submit" name="sepete_ekle" class="btn btn-light" title="Sepete Ekle">
                                            <i class="fas fa-plus"></i>
                                        </button>
                                    </form>
                                </div>
                                <div class="card-body p-2 text-center">
                                    <div class="product-info">
                                        <h6 class="card-title mb-2"><?php echo htmlspecialchars(ucwords(strtolower($ek_urun['urun_adi']))); ?></h6>
                                        <p class="card-text mb-0">
                                            <span class="price">₺<?php echo number_format($ek_urun['indirimli_fiyat'] ? $ek_urun['indirimli_fiyat'] : $ek_urun['fiyat'], 2); ?></span>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </section>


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

// Kaydırma kontrolleri için script
document.addEventListener('DOMContentLoaded', function() {
    const container = document.getElementById('productsContainer');
    const scrollLeftBtn = document.getElementById('scrollLeft');
    const scrollRightBtn = document.getElementById('scrollRight');
    const scrollAmount = 220; // Bir kart genişliği kadar kaydır

    if(scrollLeftBtn && scrollRightBtn) {
        scrollLeftBtn.addEventListener('click', () => {
            container.scrollBy({
                left: -scrollAmount,
                behavior: 'smooth'
            });
        });

        scrollRightBtn.addEventListener('click', () => {
            container.scrollBy({
                left: scrollAmount,
                behavior: 'smooth'
            });
        });

        // Kaydırma durumuna göre butonları göster/gizle
        container.addEventListener('scroll', () => {
            scrollLeftBtn.classList.toggle('disabled', container.scrollLeft <= 0);
            scrollRightBtn.classList.toggle('disabled', 
                container.scrollLeft + container.clientWidth >= container.scrollWidth);
        });

        // Sayfa yüklendiğinde kontrol et
        setTimeout(() => {
            scrollLeftBtn.classList.toggle('disabled', container.scrollLeft <= 0);
            scrollRightBtn.classList.toggle('disabled', 
                container.scrollLeft + container.clientWidth >= container.scrollWidth);
        }, 100);
    }
});
</script>
    <!-- Footer -->
<?php include 'includes/footer.php'; ?>
