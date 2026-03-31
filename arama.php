<!-- Header -->
<?php include 'includes/header.php'; ?>

    <?php
    // URL'den arama terimini ve sıralama parametresini al
    $arama_terimi = isset($_GET['q']) ? trim($_GET['q']) : '';
    $siralama = isset($_GET['siralama']) ? $_GET['siralama'] : 'yeni';
    $min_fiyat = isset($_GET['min_fiyat']) ? floatval($_GET['min_fiyat']) : null;
    $max_fiyat = isset($_GET['max_fiyat']) ? floatval($_GET['max_fiyat']) : null;
    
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

    // Arama sorgusunu hazırla ve çalıştır
    $params = [];
    $where_conditions = [];
    
    // Arama terimi koşulu
    if (!empty($arama_terimi)) {
        $where_conditions[] = "(u.urun_adi LIKE ? OR u.aciklama LIKE ?)";
        $params[] = '%' . $arama_terimi . '%';
        $params[] = '%' . $arama_terimi . '%';
    }
    
    // Durum koşulu
    $where_conditions[] = "u.durum = 1";
    
    // Fiyat filtresi koşulları
    if ($min_fiyat !== null) {
        $where_conditions[] = "(CASE WHEN u.indirimli_fiyat > 0 THEN u.indirimli_fiyat ELSE u.fiyat END) >= ?";
        $params[] = $min_fiyat;
    }
    
    if ($max_fiyat !== null) {
        $where_conditions[] = "(CASE WHEN u.indirimli_fiyat > 0 THEN u.indirimli_fiyat ELSE u.fiyat END) <= ?";
        $params[] = $max_fiyat;
    }
    
    // WHERE koşullarını birleştir
    $where_clause = implode(" AND ", $where_conditions);
    
    $urun_sorgu = $db->prepare("
        SELECT u.*, 
               CASE 
                   WHEN u.indirimli_fiyat IS NOT NULL AND u.indirimli_fiyat > 0 
                   THEN u.indirimli_fiyat 
                   ELSE u.fiyat 
               END AS gosterim_fiyati
        FROM urunler u
        WHERE $where_clause
        AND u.urun_kodu NOT LIKE 'EK%'
        ORDER BY $siralama_kosulu
    ");
    
    $urun_sorgu->execute($params);
    $urunler = $urun_sorgu->fetchAll(PDO::FETCH_ASSOC);
    ?>
    
    <title>Arama Sonuçları: <?php echo htmlspecialchars($arama_terimi); ?> - <?php echo htmlspecialchars($ayarlar['firma_adi']); ?></title>
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

<section class="products-section">
    <div class="container">
        <div class="filter-section">
            <div class="filter-header">
                <h2 class="filter-title">
                    <i class="fas fa-search purple me-2"></i>
                    "<?php echo htmlspecialchars($arama_terimi); ?>" için Arama Sonuçları
                    <small class="text-muted">(<?php echo count($urunler); ?> ürün bulundu)</small>
                </h2>
                <div class="filter-group">
                    <!-- Fiyat Filtresi -->
                    <form class="price-filter" method="get">
                        <input type="hidden" name="q" value="<?php echo htmlspecialchars($arama_terimi); ?>">
                        <div class="input-container">
                            <input type="number" name="min_fiyat" step="100" placeholder="Min Fiyat ₺" value="<?php echo $min_fiyat ?? ''; ?>">
                            <input type="number" name="max_fiyat" step="100" placeholder="Max Fiyat ₺" value="<?php echo $max_fiyat ?? ''; ?>">
                        </div>
                        <?php if(isset($min_fiyat) || isset($max_fiyat)): ?>
                        <a href="<?php echo $domain; ?>/arama?q=<?php echo urlencode($arama_terimi); ?>" class="clear-filter-btn" style="margin-top: 0px;">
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
                        <option value="<?php echo $domain; ?>/arama?q=<?php echo urlencode($arama_terimi); ?>&siralama=yeni" <?php echo $siralama == 'yeni' ? 'selected' : ''; ?>>En Yeniler</option>
                        <option value="<?php echo $domain; ?>/arama?q=<?php echo urlencode($arama_terimi); ?>&siralama=eski" <?php echo $siralama == 'eski' ? 'selected' : ''; ?>>En Eskiler</option>
                        <option value="<?php echo $domain; ?>/arama?q=<?php echo urlencode($arama_terimi); ?>&siralama=fiyat-artan" <?php echo $siralama == 'fiyat-artan' ? 'selected' : ''; ?>>Fiyat (Düşükten Yükseğe)</option>
                        <option value="<?php echo $domain; ?>/arama?q=<?php echo urlencode($arama_terimi); ?>&siralama=fiyat-azalan" <?php echo $siralama == 'fiyat-azalan' ? 'selected' : ''; ?>>Fiyat (Yüksekten Düşüğe)</option>
                    </select>
                </div>
            </div>
        </div>

        <?php if(empty($urunler)): ?>
        <div class="empty-category">
            <div class="empty-icon">
                <i class="fas fa-search"></i>
            </div>
            <h3>Sonuç Bulunamadı</h3>
            <p>Aramanızla eşleşen ürün bulunamadı. Lütfen farklı anahtar kelimeler ile tekrar deneyin.</p>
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
                        
                        <a href="urun/<?php echo $urun['urun_kodu']; ?>/<?php echo seo_url($urun['urun_adi']); ?>" class="btn btn-order w-100">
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