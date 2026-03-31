<!-- Header -->
<?php include 'includes/header.php'; ?>

    <!-- Kategori Ürünleri -->
    <?php
    // URL'den kategori adını ve sıralama parametresini al
    $kategori_url = isset($_GET['kategori']) ? $_GET['kategori'] : '';
    $siralama = isset($_GET['siralama']) ? $_GET['siralama'] : 'yeni';
    $min_fiyat = isset($_GET['min_fiyat']) ? floatval($_GET['min_fiyat']) : null;
    $max_fiyat = isset($_GET['max_fiyat']) ? floatval($_GET['max_fiyat']) : null;
    
    // Kategori adından kategori ID'sini bul
    $kategori_sorgu = $db->prepare("SELECT k1.kategori_id, k1.kategori_adi, k1.ust_kategori_id, 
                                          k2.kategori_adi as ust_kategori_adi, k2.kategori_id as ust_kategori_id 
                                   FROM kategoriler k1 
                                   LEFT JOIN kategoriler k2 ON k1.ust_kategori_id = k2.kategori_id 
                                   WHERE k1.durum = 1");
    $kategori_sorgu->execute();
    $kategoriler = $kategori_sorgu->fetchAll(PDO::FETCH_ASSOC);
    
    $kategori = null;
    foreach($kategoriler as $kat) {
        if(seo_url($kat['kategori_adi']) === $kategori_url) {
            $kategori = $kat;
            break;
        }
    }
    
    if (!$kategori) {
        header('Location: ' . $domain);
        exit;
    }
    
    // Alt kategorileri kontrol et
    $alt_kategori_sorgu = $db->prepare("SELECT kategori_id FROM kategoriler WHERE ust_kategori_id = :kategori_id AND durum = 1");
    $alt_kategori_sorgu->execute(['kategori_id' => $kategori['kategori_id']]);
    $alt_kategoriler = $alt_kategori_sorgu->fetchAll(PDO::FETCH_COLUMN);
    
    // Tüm kategori ID'lerini bir diziye al (ana kategori + alt kategoriler)
    $kategori_idleri = array_merge([$kategori['kategori_id']], $alt_kategoriler);
    
    // Sıralama sorgusunu oluştur
    switch($siralama) {
        case 'fiyat-artan':
            $siralama_kosulu = 'CASE WHEN u.indirimli_fiyat > 0 THEN u.indirimli_fiyat ELSE u.fiyat END ASC';
            break;
        case 'fiyat-azalan':
            $siralama_kosulu = 'CASE WHEN u.indirimli_fiyat > 0 THEN u.indirimli_fiyat ELSE u.fiyat END DESC';
            break;
        case 'eski':
            $siralama_kosulu = 'u.olusturma_tarihi ASC';
            break;
        default:
            $siralama_kosulu = 'u.olusturma_tarihi DESC';
    }

    // Fiyat filtresi için WHERE koşulunu oluştur
    $fiyat_kosulu = '';
    $params = $kategori_idleri;
    
    if ($min_fiyat !== null) {
        $fiyat_kosulu .= ' AND (CASE WHEN u.indirimli_fiyat > 0 THEN u.indirimli_fiyat ELSE u.fiyat END) >= ?';
        $params[] = $min_fiyat;
    }
    
    if ($max_fiyat !== null) {
        $fiyat_kosulu .= ' AND (CASE WHEN u.indirimli_fiyat > 0 THEN u.indirimli_fiyat ELSE u.fiyat END) <= ?';
        $params[] = $max_fiyat;
    }
    
    // Kategoriye ve alt kategorilerine ait ürünleri getir
    $urun_sorgu = $db->prepare("
        SELECT u.*, 
               CASE 
                   WHEN u.indirimli_fiyat IS NOT NULL AND u.indirimli_fiyat > 0 
                   THEN u.indirimli_fiyat 
                   ELSE u.fiyat 
               END AS gosterim_fiyati
        FROM urunler u
        INNER JOIN urun_kategoriler uk ON u.urun_id = uk.urun_id
        WHERE uk.kategori_id IN (" . implode(',', array_fill(0, count($kategori_idleri), '?')) . ")
        AND u.durum = 1 
        $fiyat_kosulu
        GROUP BY u.urun_id
        ORDER BY $siralama_kosulu
    ");
    $urun_sorgu->execute($params);
    $urunler = $urun_sorgu->fetchAll(PDO::FETCH_ASSOC);

    // Başlık için kategori türünü belirle
    $is_ana_kategori = is_null($kategori['ust_kategori_id']);
    $kategori_baslik =  $kategori['kategori_adi'];
    ?>
    
    
    <title><?php echo htmlspecialchars($kategori_baslik); ?> - <?php echo htmlspecialchars($ayarlar['firma_adi']); ?></title>
    <meta name="description" content="<?php echo $kategori_baslik; ?> ürünleri için en uygun <?php echo $ayarlar['sehir']; ?> çiçekçisi. <?php echo $ayarlar['firma_adi']; ?>">
    <meta name="keywords" content="<?php echo $ayarlar['sehir']; ?> Çiçekçi, Çiçek Siparişi, Çiçek Satışı, Çiçek Satın Al, Çiçek Satın Almak, Çiçek Satın Almak İçin, Çiçek Satın Almak İçin En Uygun, Çiçek Satın Almak İçin En Uygun Çiçekçi, Çiçek Satın Almak İçin En Uygun Çiçekçi <?php echo $ayarlar['sehir']; ?>">
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

<section class="products-section">
    <div class="container">
        <div class="filter-section">
            <div class="filter-header">
                <h2 class="filter-title">
                    <i class="fas fa-tag purple me-2"></i>
                    <?php echo htmlspecialchars($kategori_baslik); ?>
                </h2>
                <div class="filter-group">
                    <!-- Fiyat Filtresi -->
                    <form class="price-filter" method="get">
                        <input type="hidden" name="kategori" value="<?php echo htmlspecialchars($kategori_url); ?>">
                        <div class="input-container">
                            <input type="number" name="min_fiyat" step="100" placeholder="Min Fiyat ₺" value="<?php echo $min_fiyat ?? ''; ?>">
                            <input type="number" name="max_fiyat" step="100" placeholder="Max Fiyat ₺" value="<?php echo $max_fiyat ?? ''; ?>">
                        </div>
                        <?php if(isset($min_fiyat) || isset($max_fiyat)): ?>
                        <a href="<?php echo $domain; ?>/kategori/<?php echo $kategori_url; ?>" class="clear-filter-btn">
                            <i class="fas fa-times"></i>
                            Filtreyi Temizle
                        </a>
                        <?php endif; ?>
                        <button type="submit" class="filter-btn">
                            <i class="fas fa-filter"></i>
                            Filtrele
                        </button>
                    </form>
                    
                    <!-- Sıralama -->
                    <select class="sort-select" onchange="window.location.href=this.value">
                        <option value="<?php echo $domain; ?>/kategori/<?php echo $kategori_url; ?>?siralama=yeni" <?php echo $siralama == 'yeni' ? 'selected' : ''; ?>>En Yeniler</option>
                        <option value="<?php echo $domain; ?>/kategori/<?php echo $kategori_url; ?>?siralama=eski" <?php echo $siralama == 'eski' ? 'selected' : ''; ?>>En Eskiler</option>
                        <option value="<?php echo $domain; ?>/kategori/<?php echo $kategori_url; ?>?siralama=fiyat-artan" <?php echo $siralama == 'fiyat-artan' ? 'selected' : ''; ?>>Fiyat (Düşükten Yükseğe)</option>
                        <option value="<?php echo $domain; ?>/kategori/<?php echo $kategori_url; ?>?siralama=fiyat-azalan" <?php echo $siralama == 'fiyat-azalan' ? 'selected' : ''; ?>>Fiyat (Yüksekten Düşüğe)</option>
                    </select>
                </div>
            </div>
        </div>

        <?php if(empty($urunler)): ?>
        <div class="empty-category">
            <div class="empty-icon">
                <i class="fas fa-box-open"></i>
            </div>
            <h3>Henüz Ürün Bulunmuyor</h3>
            <p>Bu kategoride şu an için ürün bulunmamaktadır. Lütfen daha sonra tekrar kontrol ediniz.</p>
            <a href="<?php echo $domain; ?>" class="btn btn-primary">Ana Sayfaya Dön</a>
        </div>
        <?php else: ?>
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
                    <a href="/urun/<?php echo $urun['urun_kodu']; ?>/<?php echo seo_url($urun['urun_adi']); ?>">
                    <img src="<?php echo $domain; ?>/<?php echo htmlspecialchars($urun['resim_url'] == 'img/default.jpg' ? 'img/urun-resmi-yok.jpg' : $urun['resim_url']); ?>" 
                         class="card-img-top" 
                         alt="<?php echo htmlspecialchars($urun['urun_adi']); ?>">
                    </a>
                    
                    <div class="card-body">

                            <div class="same-day-delivery">
                                <i class="fas fa-truck"></i>Aynı Gün Teslimat
                            </div>

                        
                        <h5 class="card-title"><?php 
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
                        
                        <a href="/urun/<?php echo $urun['urun_kodu']; ?>/<?php echo seo_url($urun['urun_adi']); ?>" class="btn btn-order w-100">
                            <i class="fas fa-shopping-cart me-2"></i>Gönder
                        </a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>

    <!-- Footer -->
<?php include 'includes/footer.php'; ?>