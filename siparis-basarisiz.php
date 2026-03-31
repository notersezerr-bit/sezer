<?php include 'includes/header.php';

// Session'ları temizle
unset($_SESSION['son_siparis_kodu']);

// Sipariş bilgilerini getir
$siparis_kodu = htmlspecialchars($_GET['kod']);
$siparis_sorgu = $db->prepare("SELECT s.*, m.ad_soyad as musteri_adi 
                              FROM siparisler s 
                              LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id 
                              WHERE s.siparis_kodu = ?");
$siparis_sorgu->execute([$siparis_kodu]);
$siparis = $siparis_sorgu->fetch(PDO::FETCH_ASSOC);

//Siparişi iptal_edildi olarak güncelle
$db->prepare("UPDATE siparisler SET siparis_durumu = 'iptal_edildi' WHERE siparis_kodu = ?")->execute([$siparis_kodu]);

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

?>
    <title><?php echo $ayarlar['firma_adi']; ?> - Ödeme Başarısız</title>
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

    <!-- Sipariş Sonucu -->
    <div class="container my-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card border-0 shadow-sm">
                    <div class="card-body text-center p-5">
                        <div class="error-animation mb-4">
                            <i class="fas fa-times-circle text-danger" style="font-size: 5rem;"></i>
                        </div>
                        
                        <h2 class="mb-4">Ödeme İşlemi Başarısız!</h2>
                        <p class="text-muted mb-4">Üzgünüz, ödeme işleminiz sırasında bir hata oluştu. Lütfen tekrar deneyiniz veya farklı bir ödeme yöntemi seçiniz.</p>
                        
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
                                <div class="col-md-6">
                                    <a href="<?php echo $domain; ?>" class="btn btn-order w-100">
                                        <i class="fas fa-home me-2"></i>Anasayfaya Dön
                                    </a>
                                </div>
                                <div class="col-md-6">
                                    <a href="<?php echo $domain; ?>/sepet" class="btn btn-order w-100">
                                        <i class="fas fa-shopping-cart me-2"></i>Sepete Dön
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
<?php include 'includes/footer.php'; ?> 