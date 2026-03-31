<?php include 'includes/header.php';

// Oturum kontrolü
if(!isset($_SESSION['musteri_id'])) {
  header("Location: uye-giris");
  exit;
}

// Oturumun süresini kontrol et
$max_idle_time = 30 * 60; // 30 dakika
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $max_idle_time)) {
    session_unset();
    session_destroy();
    header("Location: uye-giris?timeout=1");
    exit;
}
$_SESSION['last_activity'] = time();

// CSRF token kontrolü
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || 
      $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
      header("Location: hesabim.php?hata=csrf");
      exit;
  }
}

// Müşteri bilgilerini getir
$musteri_id = $_SESSION['musteri_id'];
$musteri_sorgu = $db->prepare("SELECT * FROM musteriler WHERE musteri_id = ?");
$musteri_sorgu->execute([$musteri_id]);
$musteri = $musteri_sorgu->fetch(PDO::FETCH_ASSOC);

// Siparişleri getir
$siparis_sorgu = $db->prepare("SELECT s.*, sd.adet, sd.birim_fiyat, sd.toplam_fiyat, u.urun_adi, u.urun_kodu 
                              FROM siparisler s 
                              LEFT JOIN siparis_detaylari sd ON s.siparis_id = sd.siparis_id 
                              LEFT JOIN urunler u ON sd.urun_id = u.urun_id 
                              WHERE s.musteri_id = ? 
                              GROUP BY s.siparis_id
                              ORDER BY s.siparis_tarihi DESC");
$siparis_sorgu->execute([$musteri_id]);
$siparisler = $siparis_sorgu->fetchAll(PDO::FETCH_ASSOC);

// AJAX isteği kontrolü
if(isset($_GET['ajax']) && isset($_GET['siparis_id'])) {
    $siparis_id = intval($_GET['siparis_id']);
    
    // Sipariş bilgilerini getir
    $siparis_detay_sorgu = $db->prepare("SELECT s.*, sd.*, u.urun_adi, u.urun_kodu, 
                                        g.fiyat as teslimat_ucreti,
                                        CONCAT(i.adi, ' ', ilc.adi, ' ', m.adi) as teslimat_semt
                                        FROM siparisler s 
                                        LEFT JOIN siparis_detaylari sd ON s.siparis_id = sd.siparis_id 
                                        LEFT JOIN urunler u ON sd.urun_id = u.urun_id 
                                        LEFT JOIN gonderim g ON s.teslimat_sehir = g.id
                                        LEFT JOIN iller i ON g.il_id = i.id
                                        LEFT JOIN ilceler ilc ON g.ilce_id = ilc.id
                                        LEFT JOIN mahalleler m ON g.mahalle_id = m.id
                                        WHERE s.siparis_id = ? AND s.musteri_id = ?");
    $siparis_detay_sorgu->execute([$siparis_id, $musteri_id]);
    $siparis_detay = $siparis_detay_sorgu->fetch(PDO::FETCH_ASSOC);
    
    if($siparis_detay) {
        // Durum badge rengi belirleme
        $durum_renk = '';
        switch($siparis_detay['siparis_durumu']) {
            case 'beklemede': $durum_renk = 'warning'; break;
            case 'hazirlaniyor': $durum_renk = 'info'; break;
            case 'yolda': $durum_renk = 'primary'; break;
            case 'teslim_edildi': $durum_renk = 'success'; break;
            case 'iptal_edildi': $durum_renk = 'danger'; break;
        }
        
        ob_start();
        ?>
        <style>
        .text-theme { color: var(--primary-purple) !important; }
        .border-theme { border-color: var(--primary-purple) !important; }
        .bg-theme { background-color: var(--primary-purple) !important; }
        </style>
        
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body">
                        <h6 class="card-title d-flex align-items-center mb-3">
                            <i class="fas fa-info-circle me-2 text-theme"></i>
                            <span class="text-theme">Sipariş Bilgileri</span>
                        </h6>
                        <div class="mb-2 pb-2 border-bottom">
                            <small class="text-muted d-block">Sipariş No</small>
                            <strong class="text-theme">#<?php echo htmlspecialchars($siparis_detay['siparis_kodu']); ?></strong>
                        </div>
                        <div class="mb-2 pb-2 border-bottom">
                            <small class="text-muted d-block">Tarih</small>
                            <strong><?php echo date('d.m.Y H:i', strtotime($siparis_detay['siparis_tarihi'])); ?></strong>
                        </div>
                        <div class="mb-2 pb-2 border-bottom">
                            <small class="text-muted d-block">Ödeme Yöntemi</small>
                            <strong><?php echo htmlspecialchars($siparis_detay['odeme_yontemi']); ?></strong>
                        </div>
                        <div class="mb-2">
                            <small class="text-muted d-block">Durum</small>
                            <span class="badge bg-<?php echo $durum_renk; ?> mt-1">
                                <?php echo ucwords(str_replace('_', ' ', $siparis_detay['siparis_durumu'])); ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body">
                        <h6 class="card-title d-flex align-items-center mb-3">
                            <i class="fas fa-shipping-fast me-2 text-theme"></i>
                            <span class="text-theme">Teslimat Bilgileri</span>
                        </h6>
                        <div class="mb-2 pb-2 border-bottom">
                            <small class="text-muted d-block">Alıcı</small>
                            <strong><?php echo htmlspecialchars($siparis_detay['alici_ad_soyad']); ?></strong>
                        </div>
                        <div class="mb-2 pb-2 border-bottom">
                            <small class="text-muted d-block">Telefon</small>
                            <strong><?php echo htmlspecialchars($siparis_detay['teslimat_telefon']); ?></strong>
                        </div>
                        <div class="mb-2 pb-2 border-bottom">
                            <small class="text-muted d-block">Teslimat Bölgesi</small>
                            <strong><?php echo htmlspecialchars($siparis_detay['teslimat_semt']); ?></strong>
                        </div>
                        <div class="mb-2">
                            <small class="text-muted d-block">Adres</small>
                            <strong><?php echo htmlspecialchars($siparis_detay['teslimat_adresi']); ?></strong>
                        </div>
                        <?php if($siparis_detay['teslimat_notu']): ?>
                        <div class="mt-3 pt-2 border-top">
                            <small class="text-muted d-block">Not</small>
                            <strong><?php echo htmlspecialchars(strip_tags($siparis_detay['teslimat_notu'])); ?></strong>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <h6 class="card-title d-flex align-items-center mb-3">
                    <i class="fas fa-box me-2 text-theme"></i>
                    <span class="text-theme">Ürün Bilgileri</span>
                </h6>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead style="background-color: var(--primary-purple); color: white;">
                            <tr>
                                <th>Ürün Kodu</th>
                                <th>Ürün Adı</th>
                                <th class="text-center">Adet</th>
                                <th class="text-end">Birim Fiyat</th>
                                <th class="text-end">Toplam</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><?php echo htmlspecialchars($siparis_detay['urun_kodu']); ?></td>
                                <td><?php echo htmlspecialchars($siparis_detay['urun_adi']); ?></td>
                                <td class="text-center"><?php echo htmlspecialchars($siparis_detay['adet']); ?></td>
                                <td class="text-end"><?php echo number_format($siparis_detay['birim_fiyat'], 2, ',', '.'); ?> ₺</td>
                                <td class="text-end"><?php echo number_format($siparis_detay['toplam_fiyat'], 2, ',', '.'); ?> ₺</td>
                            </tr>
                        </tbody>
                        <tfoot style="background-color: rgba(108, 92, 231, 0.1);">
                            <?php if($siparis_detay['indirim_tutari'] > 0): ?>
                            <tr>
                                <td colspan="4" class="text-end"><strong>İndirim:</strong></td>
                                <td class="text-end text-danger">-<?php echo number_format($siparis_detay['indirim_tutari'], 2, ',', '.'); ?> ₺</td>
                            </tr>
                            <?php endif; ?>
                            <tr>
                                <td colspan="4" class="text-end"><strong>Teslimat Ücreti:</strong></td>
                                <td class="text-end"><?php echo number_format($siparis_detay['teslimat_ucreti'], 2, ',', '.'); ?> ₺</td>
                            </tr>
                            <tr>
                                <td colspan="4" class="text-end"><strong>Genel Toplam:</strong></td>
                                <td class="text-end"><strong class="text-theme fs-5"><?php echo number_format($siparis_detay['toplam_tutar'], 2, ',', '.'); ?> ₺</strong></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
        <?php
        $html = ob_get_clean();
        echo $html;
        exit;
    }
    exit;
}

// Adres güncelleme işlemi
if(isset($_POST['adres_guncelle'])) {
    if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || 
        $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['durum'] = [
            'tip' => 'error',
            'baslik' => 'Hata!',
            'mesaj' => 'Güvenlik doğrulaması başarısız oldu. Lütfen tekrar deneyin.'
        ];
        header("Location: hesabim.php");
        exit;
    }
    $adres = htmlspecialchars(trim($_POST['adres']));
    $sehir = htmlspecialchars(trim($_POST['sehir']));
    
    if(!empty($adres) && !empty($sehir)) {
        $guncelle = $db->prepare("UPDATE musteriler SET adres = ?, sehir = ? WHERE musteri_id = ?");
        if($guncelle->execute([$adres, $sehir, $musteri_id])) {
            $_SESSION['durum'] = [
                'tip' => 'success',
                'baslik' => 'Başarılı!',
                'mesaj' => 'Adres bilgileriniz başarıyla güncellendi.'
            ];
        } else {
            $_SESSION['durum'] = [
                'tip' => 'error',
                'baslik' => 'Hata!',
                'mesaj' => 'Adres bilgileriniz güncellenirken bir hata oluştu.'
            ];
        }
    } else {
        $_SESSION['durum'] = [
            'tip' => 'error',
            'baslik' => 'Hata!',
            'mesaj' => 'Lütfen tüm alanları doldurun.'
        ];
    }
    header("Location: hesabim.php");
    exit;
}

// Bilgi güncelleme işlemi
if(isset($_POST['bilgi_guncelle'])) {
    if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || 
        $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['durum'] = [
            'tip' => 'error',
            'baslik' => 'Hata!',
            'mesaj' => 'Güvenlik doğrulaması başarısız oldu. Lütfen tekrar deneyin.'
        ];
        header("Location: hesabim.php");
        exit;
    }
    $ad_soyad = htmlspecialchars(trim($_POST['ad_soyad']));
    $email = htmlspecialchars(trim($_POST['email']));
    $telefon = htmlspecialchars(trim($_POST['telefon']));
    
    // Telefon numarasını sadece rakamlardan oluşacak şekilde düzenle
    $telefon = preg_replace("/[^0-9]/", "", $telefon);
    
    if(!empty($ad_soyad) && !empty($email) && !empty($telefon)) {
        // Telefon format kontrolü
        if(strlen($telefon) !== 11 || !preg_match("/^05/", $telefon)) {
            $_SESSION['durum'] = [
                'tip' => 'error',
                'baslik' => 'Hata!',
                'mesaj' => 'Lütfen geçerli bir telefon numarası giriniz (05XX XXX XX XX formatında)'
            ];
            header("Location: hesabim.php");
            exit;
        }
        
        // Telefon kontrolü
        $telefon_kontrol = $db->prepare("SELECT COUNT(*) FROM musteriler WHERE telefon = ? AND musteri_id != ?");
        $telefon_kontrol->execute([$telefon, $musteri_id]);
        
        if($telefon_kontrol->fetchColumn() > 0) {
            $_SESSION['durum'] = [
                'tip' => 'error',
                'baslik' => 'Hata!',
                'mesaj' => 'Bu telefon numarası başka bir üye tarafından kullanılıyor.'
            ];
            header("Location: hesabim.php");
            exit;
        }
        
        // Email kontrolü
        $email_kontrol = $db->prepare("SELECT COUNT(*) FROM musteriler WHERE email = ? AND musteri_id != ?");
        $email_kontrol->execute([$email, $musteri_id]);
        
        if($email_kontrol->fetchColumn() > 0) {
            $_SESSION['durum'] = [
                'tip' => 'error',
                'baslik' => 'Hata!',
                'mesaj' => 'Bu e-posta adresi başka bir üye tarafından kullanılıyor.'
            ];
        } else {
            $guncelle = $db->prepare("UPDATE musteriler SET ad_soyad = ?, email = ?, telefon = ? WHERE musteri_id = ?");
            if($guncelle->execute([$ad_soyad, $email, $telefon, $musteri_id])) {
                $_SESSION['musteri_email'] = $email;
                $_SESSION['musteri_adsoyad'] = $ad_soyad;
                
                $_SESSION['durum'] = [
                    'tip' => 'success',
                    'baslik' => 'Başarılı!',
                    'mesaj' => 'Bilgileriniz başarıyla güncellendi.'
                ];
            } else {
                $_SESSION['durum'] = [
                    'tip' => 'error',
                    'baslik' => 'Hata!',
                    'mesaj' => 'Bilgileriniz güncellenirken bir hata oluştu.'
                ];
            }
        }
    } else {
        $_SESSION['durum'] = [
            'tip' => 'error',
            'baslik' => 'Hata!',
            'mesaj' => 'Lütfen tüm alanları doldurun.'
        ];
    }
    header("Location: hesabim.php");
    exit;
}

?>
    <title><?php echo $ayarlar['firma_adi']; ?> - Hesabım</title>
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

<!-- Üye Panel -->
<div class="container my-5">
    <?php if(isset($_GET['durum'])): ?>
    <div class="alert alert-<?php 
        echo in_array($_GET['durum'], ['bilgi-basarili', 'adres-basarili']) ? 'success' : 'danger'; 
    ?> alert-dismissible fade show" role="alert">
        <?php
        switch($_GET['durum']) {
            case 'bilgi-basarili':
                echo 'Bilgileriniz başarıyla güncellendi!';
                break;
            case 'bilgi-hata':
                echo 'Bilgileriniz güncellenirken bir hata oluştu!';
                break;
            case 'adres-basarili':
                echo 'Adres bilgileriniz başarıyla güncellendi!';
                break;
            case 'adres-hata':
                echo 'Adres bilgileriniz güncellenirken bir hata oluştu!';
                break;
            case 'email-mevcut':
                echo 'Bu e-posta adresi başka bir üye tarafından kullanılıyor!';
                break;
        }
        ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="row">
      <!-- Sol Menü -->
      <div class="col-lg-3 mb-4">
        <div class="card border-0 shadow-sm">
          <div class="card-body">
            <div class="text-center mb-4">
              <div class="user-avatar mb-3">
                <i class="fas fa-user-circle" style="font-size: 4rem; color: var(--primary-purple);"></i>
              </div>
              <h5 class="mb-1">Merhaba, <?php echo htmlspecialchars($musteri['ad_soyad']); ?></h5>
              <p class="text-muted small mb-0"><?php echo htmlspecialchars($musteri['email']); ?></p>
            </div>
            <hr>
            <ul class="nav flex-column nav-pills">
              <li class="nav-item mb-2">
                <a class="nav-link" href="#siparislerim" data-bs-toggle="pill">
                  <i class="fas fa-shopping-bag me-2"></i>Siparişlerim
                </a>
              </li>
              <li class="nav-item mb-2">
                <a class="nav-link" href="#adreslerim" data-bs-toggle="pill">
                  <i class="fas fa-map-marker-alt me-2"></i>Adreslerim
                </a>
              </li>
              <li class="nav-item mb-2">
                <a class="nav-link" href="#bilgilerim" data-bs-toggle="pill">
                  <i class="fas fa-user-edit me-2"></i>Bilgilerim
                </a>
              </li>
              <li class="nav-item">
                <a class="nav-link text-danger" href="javascript:void(0);" onclick="cikisOnay()" style="background: none;">
                  <i class="fas fa-sign-out-alt me-2"></i>Çıkış Yap
                </a>
              </li>
            </ul>
          </div>
        </div>
      </div>

      <!-- Sağ İçerik -->
      <div class="col-lg-9">
        <!-- Siparişlerim -->
        <div class="card border-0 shadow-sm mb-4" id="siparislerim">
          <div class="card-header bg-white py-3">
            <h5 class="mb-0">
              <div class="d-flex align-items-center">
                <i class="fas fa-shopping-bag me-2 fs-4"></i>
                Son Siparişlerim
              </div>
            </h5>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table class="table">
                <thead>
                  <tr>
                    <th>Sipariş No</th>
                    <th>Tarih</th>
                    <th>Tutar</th>
                    <th>Durum</th>
                    <th>İşlem</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if($siparisler): foreach($siparisler as $siparis): ?>
                  <tr>
                    <td>#<?php echo htmlspecialchars($siparis['siparis_kodu']); ?></td>
                    <td><?php echo date('d.m.Y', strtotime($siparis['siparis_tarihi'])); ?></td>
                    <td><?php echo number_format($siparis['toplam_tutar'], 2, ',', '.'); ?> ₺</td>
                    <td>
                      <?php
                      $durum_renk = '';
                      switch($siparis['siparis_durumu']) {
                          case 'beklemede': $durum_renk = 'warning'; break;
                          case 'hazirlaniyor': $durum_renk = 'info'; break;
                          case 'yolda': $durum_renk = 'primary'; break;
                          case 'teslim_edildi': $durum_renk = 'success'; break;
                          case 'iptal_edildi': $durum_renk = 'danger'; break;
                      }
                      $durum_text = str_replace('_', ' ', $siparis['siparis_durumu']);
                      $durum_text = ucwords($durum_text);
                      ?>
                      <span class="badge bg-<?php echo $durum_renk; ?>"><?php echo $durum_text; ?></span>
                    </td>
                    <td>
                      <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#siparisDetayModal" onclick="siparisDetayGoster('<?php echo $siparis['siparis_id']; ?>')">
                        Detay
                      </button>
                    </td>
                  </tr>
                  <?php endforeach; else: ?>
                  <tr>
                    <td colspan="5" class="text-center">Henüz siparişiniz bulunmuyor.</td>
                  </tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- Adreslerim -->
        <div class="card border-0 shadow-sm mb-4" id="adreslerim">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
              <div class="d-flex align-items-center">
                <i class="fas fa-map-marker-alt me-2 fs-4"></i>
                Kayıtlı Adresim
              </div>
            </h5>
          </div>
          <div class="card-body">
            <div class="row g-4">
              <div class="col-md-6">
                <div class="card h-100">
                  <div class="card-body">
                    <h6 class="card-title">Adres Bilgisi</h6>
                    <p class="card-text text-muted">
                      <?php echo nl2br(htmlspecialchars($musteri['adres'])); ?><br>
                      <?php echo htmlspecialchars($musteri['sehir']); ?>
                    </p>
                    <div class="btn-group w-100">
                      <button class="btn btn-order" data-bs-toggle="modal" data-bs-target="#adresModal">
                        <i class="fas fa-edit me-2"></i>Adresi Düzenle
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Bilgilerim -->
        <div class="card border-0 shadow-sm" id="bilgilerim">
          <div class="card-header bg-white py-3">
            <h5 class="mb-0">
              <div class="d-flex align-items-center">
                <i class="fas fa-user me-2 fs-4"></i>
                Kişisel Bilgilerim
              </div>
            </h5>
          </div>
          <div class="card-body">
            <form method="POST" action="">
              <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
              <div class="row">
                <div class="col-md-12 mb-3">
                  <label class="form-label">Ad Soyad</label>
                  <input type="text" name="ad_soyad" class="form-control" value="<?php echo htmlspecialchars($musteri['ad_soyad']); ?>" required>
                </div>
                <div class="col-md-6 mb-3">
                  <label class="form-label">E-posta</label>
                  <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($musteri['email']); ?>" required>
                </div>
                <div class="col-md-6 mb-3">
                  <label class="form-label">Telefon</label>
                  <input type="tel" name="telefon" class="form-control" value="<?php echo htmlspecialchars($musteri['telefon']); ?>" required>
                </div>
                <div class="col-12">
                  <button type="submit" name="bilgi_guncelle" class="btn btn-order">
                    <i class="fas fa-save me-2"></i>Değişiklikleri Kaydet
                  </button>
                </div>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>

<!-- Adres Düzenleme Modal -->
<div class="modal fade" id="adresModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header border-0">
        <h5 class="modal-title">
          <i class="fas fa-map-marker-alt me-2"></i>
          Adres Düzenle
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST" action="">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Adres</label>
            <textarea name="adres" class="form-control shadow-none" rows="3" required><?php echo htmlspecialchars($musteri['adres']); ?></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label">Şehir</label>
            <select name="sehir" class="form-control" required>
              <option value="" selected disabled>Seçiniz</option>
              <?php
              $iller = $db->query("SELECT * FROM iller");
              foreach($iller as $il):
                echo '<option ' . ($musteri['sehir'] == $il['adi'] ? 'selected' : '') . ' value="' . htmlspecialchars($il['adi']) . '">' . htmlspecialchars($il['adi']) . '</option>';
              endforeach;
              ?>
            </select>
          </div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Vazgeç</button>
          <button type="submit" name="adres_guncelle" class="btn btn-order">
            <i class="fas fa-save me-2"></i>Kaydet
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Sipariş Detay Modal -->
<div class="modal fade" id="siparisDetayModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header border-0">
        <h5 class="modal-title">
          <i class="fas fa-info-circle me-2"></i>
          Sipariş Detayı
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <!-- AJAX ile içerik yüklenecek -->
        <div class="text-center">
          <div class="spinner-border text-primary" role="status">
            <span class="visually-hidden">Yükleniyor...</span>
          </div>
        </div>
      </div>
      <div class="modal-footer border-0">
        <button type="button" class="btn btn-order" onclick="siparisYazdir()">
          <i class="fas fa-print me-2"></i>Yazdır
        </button>
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
      </div>
    </div>
  </div>
</div>

    <!-- Footer -->
<?php include 'includes/footer.php'; ?>

<!-- Sweetalert2 CDN -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Telefon formatı için fonksiyonlar
    const telefonInput = document.querySelector('input[name="telefon"]');
    const bilgiForm = document.querySelector('form[name="bilgi_guncelle"]');

    // Telefon input mask
    function formatPhoneNumber(value) {
        if (!value) return value;
        const phoneNumber = value.replace(/[^\d]/g, '');
        if (phoneNumber.length < 4) return phoneNumber;
        if (phoneNumber.length < 7) return `${phoneNumber.slice(0, 4)} ${phoneNumber.slice(4)}`;
        return `${phoneNumber.slice(0, 4)} ${phoneNumber.slice(4, 7)} ${phoneNumber.slice(7, 9)} ${phoneNumber.slice(9, 11)}`;
    }

    if(telefonInput) {
        telefonInput.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length > 0 && value[0] !== '0') value = '0' + value;
            if (value.length > 1 && value[1] !== '5') value = value[0];
            if (value.length > 11) value = value.slice(0, 11);
            e.target.value = formatPhoneNumber(value);
        });
    }

    if(bilgiForm) {
        bilgiForm.addEventListener('submit', function(e) {
            const phoneNumber = telefonInput.value.replace(/\D/g, '');
            
            if (phoneNumber.length !== 11) {
                e.preventDefault();
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Lütfen geçerli bir telefon numarası giriniz (05XX XXX XX XX formatında)',
                    confirmButtonColor: '#6c5ce7'
                });
                return;
            }

            if (!phoneNumber.startsWith('05')) {
                e.preventDefault();
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Telefon numarası 05 ile başlamalıdır',
                    confirmButtonColor: '#6c5ce7'
                });
                return;
            }
        });
    }

    <?php if(isset($_SESSION['durum'])): ?>
    Swal.fire({
        icon: '<?php echo $_SESSION['durum']['tip']; ?>',
        title: '<?php echo $_SESSION['durum']['baslik']; ?>',
        text: '<?php echo $_SESSION['durum']['mesaj']; ?>',
        confirmButtonText: 'Tamam',
        confirmButtonColor: '#6c5ce7'
    });
    <?php unset($_SESSION['durum']); endif; ?>
    
    // Enter tuşu ile modal formunun gönderilmesini engelle
    document.querySelector('#adresModal form').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
        }
    });

    // URL'deki hash'e göre ilgili tab'ı aktif et
    let hash = window.location.hash;
    if(hash) {
        document.querySelector('a[href="'+hash+'"]').classList.add('active');
        document.querySelector(hash).classList.add('show', 'active');
    } else {
        // Hash yoksa ilk tab'ı aktif et
        document.querySelector('a[href="#siparislerim"]').classList.add('active');
        document.querySelector('#siparislerim').classList.add('show', 'active');
    }

    // Tab değişiminde URL hash'ini güncelle
    document.querySelectorAll('a[data-bs-toggle="pill"]').forEach(tab => {
        tab.addEventListener('shown.bs.tab', function(e) {
            window.location.hash = e.target.getAttribute('href');
        });
    });
});

// Çıkış onay fonksiyonu
function cikisOnay() {
    Swal.fire({
        title: 'Çıkış Yapmak İstiyor musunuz?',
        text: 'Oturumunuz sonlandırılacak.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#6c5ce7',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Evet, Çıkış Yap',
        cancelButtonText: 'Vazgeç'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = 'cikis.php';
        }
    });
}

// Sipariş detay gösterme fonksiyonu
function siparisDetayGoster(siparisId) {
    const modalElement = document.getElementById('siparisDetayModal');
    const modal = new bootstrap.Modal(modalElement);
    const modalBody = modalElement.querySelector('.modal-body');
    
    // Modal kapatıldığında backdrop'ı temizle
    modalElement.addEventListener('hidden.bs.modal', function () {
        document.querySelector('.modal-backdrop').remove();
        document.body.classList.remove('modal-open');
        document.body.style.overflow = '';
        document.body.style.paddingRight = '';
    });
    
    // Modalı aç
    modal.show();
    
    // AJAX isteği gönder
    fetch('hesabim.php?ajax=1&siparis_id=' + siparisId)
        .then(response => response.text())
        .then(html => {
            modalBody.innerHTML = html;
        })
        .catch(error => {
            modalBody.innerHTML = '<div class="alert alert-danger">Sipariş detayları yüklenirken bir hata oluştu.</div>';
            console.error('Hata:', error);
        });
}

// Sipariş yazdırma fonksiyonu
function siparisYazdir() {
    const modalBody = document.querySelector('#siparisDetayModal .modal-body');
    const printWindow = window.open('', '', 'width=800,height=600');
    
    printWindow.document.write(`
        <!DOCTYPE html>
        <html lang="tr">
        <head>
            <meta charset="UTF-8">
            <title>Sipariş Detayı</title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
            <style>
                :root {
                    --primary-purple: #6c5ce7;
                }
                .text-theme { color: var(--primary-purple) !important; }
                .border-theme { border-color: var(--primary-purple) !important; }
                .bg-theme { background-color: var(--primary-purple) !important; }
                @media print {
                    .card {
                        border: 1px solid #dee2e6 !important;
                        break-inside: avoid;
                    }
                    .shadow-sm {
                        box-shadow: none !important;
                    }
                }
            </style>
        </head>
        <body class="bg-white p-4">
            <div class="container">
                <div class="text-center mb-4">
                    <h4 class="text-theme">Sipariş Detayı</h4>
                    <small class="text-muted">Yazdırma Tarihi: ${new Date().toLocaleString('tr-TR')}</small>
                </div>
                ${modalBody.innerHTML}
            </div>
            <script>
                window.onload = function() {
                    window.print();
                    window.onfocus = function() { window.close(); }
                }
            <\/script>
        </body>
        </html>
    `);
    
    printWindow.document.close();
}
</script>