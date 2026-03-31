<!-- Header -->
<?php include 'includes/header.php'; ?>
    
    <title><?php echo $ayarlar['firma_adi']; ?></title>
    <meta name="description" content="<?php 
        $desc = $ayarlar['firma_aciklama'];
        if (strlen($desc) > 155) {
            $desc = substr($desc, 0, 152) . '...';
        }
        echo htmlspecialchars($desc);
    ?>">
    <meta name="keywords" content="<?php echo $ayarlar['sehir']; ?> Çiçekçi, Çiçek Siparişi, Çiçek Satışı, Çiçek Satın Al, Çiçek Satın Almak, Çiçek Satın Almak İçin, Çiçek Satın Almak İçin En Uygun, Çiçek Satın Almak İçin En Uygun Çiçekçi, Çiçek Satın Almak İçin En Uygun Çiçekçi <?php echo $ayarlar['sehir']; ?>">
</head>
<style>
    .section-title-box {
        background: linear-gradient(135deg, #f8f9fa 0%, #f1e8ff 100%);
        padding: 15px;
        border-radius: 15px;
        box-shadow: 0 4px 15px rgba(128, 0, 255, 0.1);
        text-align: center;
        position: relative;
        overflow: hidden;
    }
    .section-title-box .title-wrapper {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
    }
    .section-title-box .title-icon {
        font-size: 24px;
        color: #4B0082;
    }
    .section-title-box h2 {
        font-size: 25px;
        color:rgb(55, 54, 54);
        font-weight: 600;
        margin-bottom: 0;
    }
    .section-title-box .bottom-line {
        position: absolute;
        bottom: 0;
        left: 0;
        width: 100%;
        height: 3px;
        background: linear-gradient(90deg, transparent 0%, #4B0082 50%, transparent 100%);
    }
</style>
<body>

<?php include 'includes/navbar.php'; ?>

    <!-- Semt Seçimi ve Slider -->
<?php include 'includes/slider.php'; ?>

    <!-- Ana Sayfa Ürünleri -->
    <?php
    // Vitrin ürünlerini çek
    $stmt = $db->prepare("SELECT * FROM urunler 
                        WHERE vitrin_durumu = 1 AND durum = 1
                        AND (vitrin_bitis_tarihi IS NULL OR vitrin_bitis_tarihi > NOW())
                        ORDER BY vitrin_durumu DESC, vitrin_sirasi ASC");
    $stmt->execute();
    $urunler = $stmt->fetchAll(PDO::FETCH_ASSOC);
    ?>

<section class="products-section py-5">
    <div class="container">
        <div class="row g-4">
            <?php foreach($urunler as $urun): ?>
            <div class="col-6 col-md-4 col-lg-3">
                <div class="card product-card">
                

                    <?php 
                    if($urun['stok_miktari'] > 29): ?>
                        <div class="product-badge badge-bestseller">En Çok Satan</div>
                    <?php 
                    elseif($urun['indirimli_fiyat']): 
                        $indirim_yuzdesi = round(100 - (($urun['indirimli_fiyat'] / $urun['fiyat']) * 100));
                        if($indirim_yuzdesi >= 5):
                    ?>
                        <div class="product-badge badge-discount">%<?php echo $indirim_yuzdesi; ?> İndirim</div>
                    <?php endif; endif; ?>
                    
                    <a href="urun/<?php echo $urun['urun_kodu']; ?>/<?php echo seo_url($urun['urun_adi']); ?>">
                    <img src="<?php echo htmlspecialchars($urun['resim_url'] == 'img/default.jpg' ? 'img/urun-resmi-yok.jpg' : $urun['resim_url']); ?>" 
                         class="card-img-top" 
                         alt="<?php echo htmlspecialchars($urun['urun_adi']); ?>">
                    </a>
                    
                    <div class="card-body">
                        
                            <div class="same-day-delivery">
                                <i class="fas fa-truck"></i>Aynı Gün Teslimat
                            </div>

                        <h5 class="card-title" ><?php 
                            $urun_adi = ucwords(strtolower($urun['urun_adi']));
                            echo htmlspecialchars(mb_strlen($urun_adi) > 40 ? mb_substr($urun_adi, 0, 40) . '...' : $urun_adi); 
                        ?></h5>
                        
                        <span class="kdv-text">Çiçek Kodu: <?php echo $urun['urun_kodu']; ?></span>
                        <div class="product-price">
                            <div class="price-wrapper">
                                <span class="big-price">
                                    <?php echo floor($urun['indirimli_fiyat'] ? $urun['indirimli_fiyat'] : $urun['fiyat']); ?>
                                </span>
                                <div class="price-details">
                                    <div class="current-price">
                                        <span class="decimal-part">
                                            ,<?php echo substr(number_format($urun['indirimli_fiyat'] ? $urun['indirimli_fiyat'] : $urun['fiyat'], 2), -2); ?> ₺
                                        </span>
                                        <?php if($urun['indirimli_fiyat']): ?>
                                            <span class="original-price"><?php echo number_format($urun['fiyat'], 2); ?> ₺</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>                           
                        </div>
                        
                        <a href="urun/<?php echo $urun['urun_kodu']; ?>/<?php echo seo_url($urun['urun_adi']); ?>" class="btn btn-order w-100">
                            <i class="fas fa-shopping-cart me-2"></i>Gönder
                        </a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

    <!-- Yazı ve Etiket Bulutu -->
    <section class="content-section py-5">
        <div class="container">
            <div class="row">
                <!-- SEO Yazı Alanı -->
                <div class="col-lg-8 pe-lg-4">
                    <div class="content-box">
                        <h2 class="content-title"><?php echo $ayarlar['firma_slogan']; ?></h2>
                        <div class="content-text">
                            <p><?php echo nl2br(htmlspecialchars($ayarlar['firma_aciklama'])); ?></p>
                        </div>
                    </div>
                </div>
                <!-- Etiket Bulutu -->
                <div class="col-lg-4 ps-lg-4">
                    <div class="tag-box">
                        <h3 class="tag-title">Etiket Bulutu</h3>
                        <div class="tag-cloud">
                            <?php foreach($kategoriler as $kategori): ?>
                                <a href="kategori/<?php echo seo_url($kategori['kategori_adi']); ?>" class="tag-item"><?php echo $kategori['kategori_adi']; ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
<?php include 'includes/footer.php'; ?>