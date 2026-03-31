<!-- Header -->
<?php include 'includes/header.php'; ?>
<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<!-- Ürün Detayı Çekimi -->
<?php
// URL'den gelen kodu kontrol et
if(isset($_GET['kod'])) {
    $kod = htmlspecialchars($_GET['kod']);
} else {
    header("Location: $domain/index.php");
    exit;
}

// Ürün bilgilerini çek
$stmt = $db->prepare("SELECT u.*, GROUP_CONCAT(k.kategori_adi) as kategoriler 
                     FROM urunler u 
                     LEFT JOIN urun_kategoriler uk ON u.urun_id = uk.urun_id 
                     LEFT JOIN kategoriler k ON uk.kategori_id = k.kategori_id 
                     WHERE u.urun_kodu = :kod AND u.durum = 1 
                     GROUP BY u.urun_id");
$stmt->bindParam(':kod', $kod, PDO::PARAM_STR);
$stmt->execute();
$urun = $stmt->fetch(PDO::FETCH_ASSOC);

// SSS'leri çek
$stmt = $db->prepare("SELECT * FROM sss WHERE durum = 1 ORDER BY sira ASC");
$stmt->execute();
$sss_listesi = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Ürün bulunamadıysa ana sayfaya yönlendir
if(!$urun) {
    header("Location: $domain/index.php");
    exit;
}

// Ürün resimlerini çek
$stmt = $db->prepare("SELECT * FROM urun_resimleri WHERE urun_id = :urun_id ORDER BY sira ASC");
$stmt->bindParam(':urun_id', $urun['urun_id'], PDO::PARAM_INT);
$stmt->execute();
$urun_resimleri = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Benzer ürünleri çek (Aynı kategoriden 4 ürün)
$stmt = $db->prepare("SELECT DISTINCT u.* 
                     FROM urunler u 
                     INNER JOIN urun_kategoriler uk1 ON u.urun_id = uk1.urun_id 
                     INNER JOIN urun_kategoriler uk2 ON uk1.kategori_id = uk2.kategori_id 
                     WHERE uk2.urun_id = :urun_id 
                     AND u.urun_id != :urun_id 
                     AND u.durum = 1 
                     ORDER BY RAND() 
                     LIMIT 4");
$stmt->bindParam(':urun_id', $urun['urun_id'], PDO::PARAM_INT);
$stmt->execute();
$benzer_urunler = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Mevcut ürün bilgileri çekildikten sonra teslimat saatlerini çekelim
$stmt = $db->query("SELECT * FROM teslimat_saatleri ORDER BY baslangic_saat");
$teslimat_saatleri = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
    <title><?php echo htmlspecialchars($urun['urun_adi']) . ' - ' . $ayarlar['firma_adi']; ?></title>
    <meta name="description" content="<?php 
        $desc = $urun['aciklama'];
        if (strlen($desc) > 155) {
            $desc = substr($desc, 0, 152) . '...';
        }
        echo htmlspecialchars($desc);
    ?>">
    <meta name="keywords" content="<?php echo htmlspecialchars($urun['kategoriler']); ?> <?php echo $ayarlar['sehir']; ?> Çiçekçi, Çiçek Siparişi, Çiçek Satışı, Çiçek Satın Al, Çiçek Satın Almak, Çiçek Satın Almak İçin, Çiçek Satın Almak İçin En Uygun, Çiçek Satın Almak İçin En Uygun Çiçekçi, Çiçek Satın Almak İçin En Uygun Çiçekçi <?php echo $ayarlar['sehir']; ?>">
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

    <!-- Ürün Detay Section -->
    <section class="product-detail py-5">
        <div class="container">
            <div class="row">
                <!-- Ürün Görselleri -->
                <div class="col-md-6">
                    <div class="swiper product-gallery">
                        <div class="swiper-wrapper">
                            <!-- Ana Ürün Resmi -->
                            <div class="swiper-slide">
                                <img src="<?php echo $domain; ?>/<?php echo htmlspecialchars($urun['resim_url'] == 'img/default.jpg' ? 'img/urun-resmi-yok.jpg' : $urun['resim_url']); ?>" 
                                     class="img-fluid" 
                                     alt="<?php echo htmlspecialchars($urun['urun_adi']); ?>">
                            </div>
                            <!-- Ek Ürün Resimleri -->
                            <?php if(!empty($urun_resimleri)): ?>
                                <?php foreach($urun_resimleri as $resim): ?>
                                    <div class="swiper-slide">
                                        <img src="<?php echo $domain; ?>/<?php echo htmlspecialchars($resim['resim_url']); ?>" 
                                             class="img-fluid" 
                                             alt="<?php echo htmlspecialchars($urun['urun_adi']); ?>">
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <?php if(!empty($urun_resimleri)): ?>
                        <div class="swiper-pagination"></div>
                        <div class="swiper-button-next"></div>
                        <div class="swiper-button-prev"></div>
                        <?php endif; ?>
                    </div>
                    <?php if(!empty($urun_resimleri)): ?>
                    <div class="swiper product-gallery-thumbs mt-3">
                        <div class="swiper-wrapper">
                            <!-- Ana Ürün Resmi -->
                            <div class="swiper-slide">
                                <img src="<?php echo $domain; ?>/<?php echo htmlspecialchars($urun['resim_url'] == 'img/default.jpg' ? 'img/urun-resmi-yok.jpg' : $urun['resim_url']); ?>" 
                                     class="img-fluid" 
                                     alt="<?php echo htmlspecialchars($urun['urun_adi']); ?>" style="width: 100%; height: 135px; object-fit: cover;">
                            </div>
                            <!-- Ek Ürün Resimleri -->
                            <?php foreach($urun_resimleri as $resim): ?>
                                <div class="swiper-slide">
                                    <img src="<?php echo $domain; ?>/<?php echo htmlspecialchars($resim['resim_url']); ?>" 
                                         class="img-fluid" 
                                         alt="<?php echo htmlspecialchars($urun['urun_adi']); ?>" style="width: 100%; height: 135px; object-fit: cover;">
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Ürün Bilgileri -->
                <div class="col-md-6">
                    <div class="product-info">
                        <?php if($urun['stok_miktari'] > 0): ?>
                        <div class="same-day-info">
                            <i class="fas fa-truck"></i>
                            Her Gün Hızlı Teslimat
                        </div>
                        <?php endif; ?>
                        
                        <h1 class="product-title"><?php echo htmlspecialchars(ucwords(strtolower($urun['urun_adi']))); ?></h1>
                        <div class="stock-code">
                            <span><b>Çiçek Kodu:</b> <?php echo htmlspecialchars($urun['urun_kodu']); ?></span>
                        </div>
                        <div class="product-price">
                            <?php if($urun['indirimli_fiyat']): ?>
                                <div class="price-wrapper">
                                    <span class="big-price"><?php echo floor($urun['indirimli_fiyat']); ?></span>
                                    <div class="price-details">
                                        <span class="decimal-part">,<?php echo substr(number_format($urun['indirimli_fiyat'], 2), -2); ?> ₺</span>
                                        <span class="kdv-text">(KDV Dahil)</span>
                                    </div>
                                </div>
                                <span class="original-price"><?php echo number_format($urun['fiyat'], 2); ?> ₺</span>
                            <?php else: ?>
                                <div class="price-wrapper">
                                    <span class="big-price"><?php echo floor($urun['fiyat']); ?></span>
                                    <div class="price-details">
                                        <span class="decimal-part">,<?php echo substr(number_format($urun['fiyat'], 2), -2); ?> ₺</span>
                                        <span class="kdv-text">(KDV Dahil)</span>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <style>
                        .product-status-alert {
                            display: flex;
                            align-items: center;
                            padding: 25px;
                            border-radius: 12px;
                            margin: 25px 0;
                            transition: all 0.3s ease;
                            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
                            width: 100%;
                        }

                        .product-status-alert .status-icon {
                            font-size: 28px;
                            margin-right: 20px;
                            width: 56px;
                            height: 56px;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            border-radius: 50%;
                            transition: transform 0.3s ease;
                        }

                        .product-status-alert:hover .status-icon {
                            transform: scale(1.1);
                        }

                        .product-status-alert .status-content {
                            flex: 1;
                        }

                        .product-status-alert .status-title {
                            margin: 0;
                            font-size: 20px;
                            font-weight: 700;
                            letter-spacing: -0.5px;
                        }

                        .product-status-alert .status-text {
                            margin: 8px 0 0;
                            font-size: 15px;
                            line-height: 1.5;
                            opacity: 0.9;
                        }

                        /* Satışa Kapalı Stili */
                        .sales-closed {
                            background-color: #fff8e5;
                            border: 2px solid #ffeeba;
                            color: #856404;
                        }

                        .sales-closed .status-icon {
                            background-color: rgba(133, 100, 4, 0.15);
                            color: #856404;
                            border: 2px solid rgba(133, 100, 4, 0.2);
                        }

                        /* Stokta Yok Stili */
                        .out-of-stock {
                            background-color: #fef2f2;
                            border: 2px solid #f5c6cb;
                            color: #721c24;
                        }

                        .out-of-stock .status-icon {
                            background-color: rgba(114, 28, 36, 0.15);
                            color: #721c24;
                            border: 2px solid rgba(114, 28, 36, 0.2);
                        }

                        /* Yeni Minimal Stokta Var Stili */
                        .stock-badge {
                            display: inline-flex;
                            align-items: center;
                            gap: 8px;
                            padding: 8px 16px;
                            background-color: #f0fff4;
                            border: 1px solid #c3e6cb;
                            border-radius: 50px;
                            color: #155724;
                            font-size: 14px;
                            font-weight: 500;
                            margin-bottom: 5px;
                        }

                        .stock-badge i {
                            font-size: 16px;
                        }

                        @media (max-width: 768px) {
                            .product-status-alert {
                                padding: 20px;
                                margin: 15px 0;
                            }
                            
                            .product-status-alert .status-icon {
                                width: 48px;
                                height: 48px;
                                font-size: 24px;
                                margin-right: 15px;
                            }

                            .product-status-alert .status-title {
                                font-size: 18px;
                            }

                            .product-status-alert .status-text {
                                font-size: 14px;
                            }

                            .stock-badge {
                                padding: 6px 12px;
                                font-size: 13px;
                            }

                            .stock-badge i {
                                font-size: 14px;
                            }
                        }

                        /* Teslimat Tarihi Butonları Stilleri */
                        .delivery-date-buttons .btn-group {
                            gap: 8px;
                        }

                        .delivery-date-buttons .btn {
                            flex: 1;
                            padding: 12px;
                            border-radius: 8px !important;
                            transition: all 0.3s ease;
                            background-color: #fff;
                            border: 2px solid #e0e0e0;
                            color: #333;
                        }

                        .delivery-date-buttons .btn i {
                            display: block;
                            font-size: 20px;
                            margin-bottom: 5px;
                            color: var(--primary-purple);
                        }

                        .delivery-date-buttons .btn-check:checked + .btn {
                            background-color: var(--primary-purple);
                            border-color: var(--primary-purple);
                            color: #fff;
                        }

                        .delivery-date-buttons .btn-check:checked + .btn i {
                            color: #fff;
                        }

                        .delivery-date-buttons .btn:hover {
                            transform: translateY(-2px);
                            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
                            background-color: var(--primary-purple);
                            border-color: var(--primary-purple);
                            color: #fff;
                        }

                        .delivery-date-buttons .btn:hover i {
                            color: #fff;
                        }

                        .custom-date-picker {
                            transition: all 0.3s ease;
                        }

                        .custom-date-picker.d-none {
                            opacity: 0;
                            transform: translateY(-10px);
                        }

                        .custom-date-picker:not(.d-none) {
                            opacity: 1;
                            transform: translateY(0);
                        }

                        @media (max-width: 768px) {
                            .delivery-date-buttons .btn {
                                padding: 8px;
                                font-size: 14px;
                            }

                            .delivery-date-buttons .btn i {
                                font-size: 16px;
                                margin-bottom: 3px;
                            }
                        }

                        /* Tom Select Özelleştirmeleri */
                        .ts-wrapper {
                            margin-bottom: 1rem;
                            min-height: 45px; /* Başlangıç yüksekliğini sınırla */
                        }

                        .ts-wrapper .ts-control {
                            border: 2px solid #e0e0e0;
                            padding: 8px 12px; /* Padding'i azalt */
                            border-radius: 8px;
                            font-size: 15px;
                            transition: all 0.3s ease;
                            background-color: #fff;
                            min-height: 45px; /* Minimum yükseklik */
                            height: 45px; /* Sabit yükseklik */
                            display: flex;
                            align-items: center;
                            position: relative; /* Position relative ekle */
                        }

                        /* Seçim yapılmadan önceki input boyutu */
                        .ts-wrapper:not(.has-items) .ts-control input {
                            height: 28px !important; /* Input yüksekliğini sınırla */
                            min-height: 28px !important;
                            padding: 0 !important;
                        }

                        /* Seçim yapıldıktan sonraki görünüm */
                        .ts-wrapper.has-items .ts-control {
                            height: auto;
                            min-height: 45px;
                            padding: 8px 12px;
                        }

                        .ts-control:hover {
                            border-color: var(--primary-purple);
                        }

                        .ts-control.focus {
                            border-color: var(--primary-purple);
                            box-shadow: 0 0 0 0.2rem rgba(var(--primary-purple), 0.15);
                        }

                        .ts-dropdown {
                            border: 2px solid #e0e0e0;
                            border-radius: 8px;
                            margin-top: 4px;
                            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
                            background: #fff;
                        }

                        .ts-dropdown .option {
                            padding: 10px 15px;
                            font-size: 14px;
                            border-bottom: 1px solid #f0f0f0;
                            transition: all 0.2s ease;
                        }

                        .ts-dropdown .option:hover {
                            background-color: #f8f9fa;
                            color: var(--primary-purple);
                        }

                        .ts-dropdown .active {
                            background-color: var(--primary-purple) !important;
                            color: #fff !important;
                        }

                        .ts-dropdown .no-results {
                            padding: 15px;
                            font-size: 14px;
                            color: #666;
                            text-align: center;
                            background: #f8f9fa;
                        }

                        .ts-wrapper.single .ts-control::after {
                            border-color: #666 transparent transparent;
                            margin-top: -3px;
                        }

                        .ts-wrapper.single.dropdown-active .ts-control::after {
                            border-color: transparent transparent #666;
                            margin-top: -7px;
                        }

                        .ts-wrapper .ts-control input {
                            color:#333;
                            font-size: 15px;
                            margin-left: 20px !important; /* Icon genişliği + boşluk */
                            position: relative; /* Position relative */
                            z-index: 2; /* Icon'un üzerinde görünmesi için */
                        }

                        .ts-wrapper.focus .ts-control {
                            box-shadow: none;
                            border-color: var(--primary-purple);
                        }

                        .ts-wrapper .ts-control > input:focus {
                            outline: none !important;
                        }

                        .ts-wrapper.has-items .ts-control {
                            padding: 8px 12px;
                        }

                        @media (max-width: 768px) {
                            .ts-control {
                                padding: 10px;
                                font-size: 14px;
                            }

                            .ts-dropdown .option {
                                padding: 8px 12px;
                                font-size: 13px;
                            }

                            .ts-wrapper .ts-control input {
                                font-size: 14px;
                            }
                        }

                        /* Tom Select Özelleştirmeleri bölümüne ekleyin */
                        .ts-wrapper .ts-control input::placeholder {
                            color: #444 !important;
                            opacity: 1 !important;
                            font-weight: 400 !important;
                        }

                        .ts-wrapper.input-active .ts-control input::placeholder {
                            color: #444 !important;
                            opacity: 1 !important;
                            font-weight: 400 !important;
                        }

                        .ts-wrapper .ts-control input {
                            color: #444 !important;
                            opacity: 1 !important;
                            font-weight: 400 !important;
                        }

                        /* Placeholder stil güncellemesi */
                        .ts-wrapper.single .ts-control::after {
                            border-color: #444 transparent transparent !important;
                        }

                        .ts-wrapper.single.dropdown-active .ts-control::after {
                            border-color: transparent transparent #444 !important;
                        }

                        .ts-wrapper .ts-control {
                            color: #444 !important;
                        }

                        .ts-wrapper.form-control, 
                        .ts-wrapper.form-select {
                            color: #444 !important;
                        }

                        /* Placeholder metin stili */
                        .ts-wrapper .ts-control > input {
                            color: #444 !important;
                            font-weight: 500 !important;
                        }
                        
                        /* Özel Alan Stilleri */
                        .custom-field-wrapper {
                            position: relative;
                            margin-bottom: 1.5rem;
                        }

                        .custom-field-wrapper label {
                            font-size: 0.9rem;
                            font-weight: 500;
                            color: #555;
                            margin-bottom: 0.5rem;
                            display: flex;
                            align-items: center;
                            gap: 0.5rem;
                        }

                        .custom-field-wrapper label i {
                            color: var(--primary-purple);
                            font-size: 1rem;
                        }

                        .custom-field-wrapper .form-control,
                        .custom-field-wrapper .form-select {
                            border: 1px solid #e0e0e0;
                            border-radius: 10px;
                            padding: 0.8rem 1rem;
                            font-size: 0.95rem;
                            transition: all 0.3s ease;
                            background-color:rgb(252, 252, 252);
                        }

                        .custom-field-wrapper .form-control:focus,
                        .custom-field-wrapper .form-select:focus {
                            border-color: var(--primary-purple);
                            box-shadow: 0 0 0 0.2rem rgba(var(--primary-purple-rgb), 0.15);
                            background-color: #fff;
                        }

                        .custom-field-wrapper .form-control::placeholder {
                            color: #adb5bd;
                            font-size: 0.9rem;
                        }

                        .custom-field-wrapper textarea.form-control {
                            min-height: 100px;
                            resize: vertical;
                        }

                        .custom-field-wrapper .form-select {
                            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23343a40' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M2 5l6 6 6-6'/%3e%3c/svg%3e");
                            background-repeat: no-repeat;
                            background-position: right 1rem center;
                            background-size: 16px 12px;
                        }

                        .custom-field-wrapper .form-control.is-invalid,
                        .custom-field-wrapper .form-select.is-invalid {
                            border-color: #dc3545;
                            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12' width='12' height='12' fill='none' stroke='%23dc3545'%3e%3ccircle cx='6' cy='6' r='4.5'/%3e%3cpath stroke-linejoin='round' d='M5.8 3.6h.4L6 6.5z'/%3e%3ccircle cx='6' cy='8.2' r='.6' fill='%23dc3545' stroke='none'/%3e%3c/svg%3e");
                            background-repeat: no-repeat;
                            background-position: right 1rem center;
                            background-size: 16px 16px;
                            padding-right: 2.5rem;
                        }

                        .custom-field-wrapper .invalid-feedback {
                            display: none;
                            color: #dc3545;
                            font-size: 0.875rem;
                            margin-top: 0.25rem;
                        }

                        .custom-field-wrapper .form-control.is-invalid ~ .invalid-feedback {
                            display: block;
                        }

                        /* Animasyonlu focus efekti */
                        .custom-field-wrapper .form-control:focus ~ .focus-border,
                        .custom-field-wrapper .form-select:focus ~ .focus-border {
                            width: 100%;
                            transition: 0.4s;
                            left: 0;
                        }

                        .custom-field-wrapper .focus-border {
                            position: absolute;
                            bottom: 0;
                            left: 50%;
                            width: 0;
                            height: 2px;
                            background-color: var(--primary-purple);
                            transition: 0.4s;
                        }

                        @media (max-width: 768px) {
                            .custom-field-wrapper {
                                margin-bottom: 1rem;
                            }
                            
                            .custom-field-wrapper .form-control,
                            .custom-field-wrapper .form-select {
                                padding: 0.7rem 0.9rem;
                                font-size: 0.9rem;
                            }
                        }

                        /* Onaylıyorum Checkbox Stili */
                        .approval-wrapper {
                            display: flex;
                            align-items: flex-start;
                            gap: 10px;
                            margin: 20px 0;
                            padding: 15px;
                            background-color: rgb(252, 252, 252);
                            border: 1px solid #e0e0e0;
                            border-radius: 10px;
                        }

                        .approval-wrapper input[type="checkbox"] {
                            width: 20px;
                            height: 20px;
                            margin-top: 2px;
                            accent-color: var(--primary-purple);
                            cursor: pointer;
                        }

                        .approval-wrapper label {
                            font-size: 0.95rem;
                            color: #555;
                            cursor: pointer;
                            user-select: none;
                            margin: 0;
                        }

                        /* Checkbox için özel stil */
                        .approval-wrapper input[type="checkbox"] {
                            -webkit-appearance: none;
                            appearance: none;
                            background-color: #fff;
                            border: 1px solid #e0e0e0;
                            border-radius: 4px;
                            display: inline-block;
                            position: relative;
                            transition: all 0.2s ease;
                        }

                        .approval-wrapper input[type="checkbox"]:checked {
                            background-color: var(--primary-purple);
                            border-color: var(--primary-purple);
                        }

                        .approval-wrapper input[type="checkbox"]:checked::after {
                            content: '✓';
                            font-size: 14px;
                            color: white;
                            position: absolute;
                            left: 50%;
                            top: 50%;
                            transform: translate(-50%, -50%);
                        }

                        .approval-wrapper input[type="checkbox"]:focus {
                            outline: none;
                            box-shadow: 0 0 0 2px rgba(var(--primary-purple-rgb), 0.2);
                        }

                        @media (max-width: 768px) {
                            .approval-wrapper {
                                padding: 12px;
                            }
                            
                            .approval-wrapper label {
                                font-size: 0.9rem;
                            }
                            
                            .approval-wrapper input[type="checkbox"] {
                                width: 18px;
                                height: 18px;
                            }
                        }

                        /* Çelenk Yazısı Box Stili */
                        .celenk-yazisi-box {
                            background-color: rgb(252, 252, 252);
                            border: 1px solid #e0e0e0;
                            border-radius: 10px;
                            padding: 20px;
                            margin-bottom: 20px;
                        }

                        .celenk-yazisi-box h4 {
                            font-size: 1.1rem;
                            color: #333;
                            margin-bottom: 15px;
                            font-weight: 500;
                        }

                        .celenk-yazisi-box .form-control {
                            border: 1px solid #e0e0e0;
                            border-radius: 10px;
                            padding: 15px;
                            font-size: 0.95rem;
                            transition: all 0.3s ease;
                            background-color: #fff;
                            margin-bottom: 15px;
                        }

                        .celenk-yazisi-box .form-control:focus {
                            border-color: var(--primary-purple);
                            box-shadow: 0 0 0 0.2rem rgba(var(--primary-purple-rgb), 0.15);
                        }

                        .celenk-yazisi-box .karakter-sayaci {
                            text-align: right;
                            color: #6c757d;
                            font-size: 0.9rem;
                            margin-bottom: 15px;
                        }

                        .celenk-yazisi-box .approval-wrapper {
                            margin: 0;
                            padding: 0;
                            border: none;
                            background: none;
                        }

                        @media (max-width: 768px) {
                            .celenk-yazisi-box {
                                padding: 15px;
                            }
                            
                            .celenk-yazisi-box h4 {
                                font-size: 1rem;
                            }
                        }

                        /* Onay Kutusu Hata Stili */
                        .approval-wrapper.is-invalid {
                            background-color: #fff8f8;
                            border-color: #dc3545;
                            animation: shake 0.5s;
                        }

                        .approval-wrapper.is-invalid input[type="checkbox"] {
                            border-color: #dc3545;
                        }

                        @keyframes shake {
                            0%, 100% { transform: translateX(0); }
                            25% { transform: translateX(-5px); }
                            75% { transform: translateX(5px); }
                        }

                        /* Textarea Container ve Karakter Sayacı Stilleri */
                        .textarea-container {
                            position: relative;
                            margin-bottom: 15px;
                        }

                        .textarea-container textarea {
                            width: 100%;
                            min-height: 35px;
                            resize: vertical;
                            padding-bottom: 25px;
                        }

                        .textarea-container .karakter-sayaci {
                            position: absolute;
                            bottom: 5px;
                            right: 10px;
                            font-size: 0.8rem;
                            color: #6c757d;
                            background: rgba(255, 255, 255, 0.9);
                            padding: 2px 5px;
                            border-radius: 3px;
                            pointer-events: none;
                        }

                        /* Text input için karakter sayacını gizle */
                        .celenk-yazisi-box input + .karakter-sayaci {
                            display: none;
                        }

                        /* Tom Select placeholder icon stili */
                        .ts-wrapper .ts-control::before {
                            content: '\f3c5';
                            font-family: "Font Awesome 5 Free";
                            font-weight: 900;
                            color: var(--primary-purple);
                            font-size: 16px;
                            position: absolute; /* Absolute pozisyon */
                            left: 12px; /* Sol boşluk */
                            top: 50%; /* Dikey ortalama */
                            transform: translateY(-50%); /* Dikey ortalama */
                            z-index: 1; /* Input'un üzerinde görünmesi için */
                        }

                        /* Seçim yapıldıktan sonra icon'u gizle */
                        .ts-wrapper.has-items .ts-control::before {
                            display: none;
                        }

                        /* Input alanı için margin ayarı */
                        .ts-wrapper .ts-control input {
                            margin-left: 20px !important; /* Icon genişliği + boşluk */
                            position: relative; /* Position relative */
                            z-index: 2; /* Icon'un üzerinde görünmesi için */
                        }

                        /* Has-items durumunda input margin'i sıfırla */
                        .ts-wrapper.has-items .ts-control input {
                            margin-left: 0 !important;
                        }

                        /* Seçilen öğe için stil */
                        .ts-wrapper.has-items .ts-control > div:first-child {
                            margin-left: 0;
                            padding-left: 0;
                        }

                        @media (max-width: 768px) {
                            .same-day-info{
                                margin-top: 10px;
                            }
                        }

                        /* Hızlı Özellikler Stil Güncellemesi */
                        .quick-features {
                            margin-top: 2rem;
                        }

                        .feature-item {
                            display: flex;
                            align-items: center;
                            justify-content: center; /* Merkeze hizalama */
                            gap: 12px;
                            padding: 15px;
                            background-color: #f8f9fa;
                            border-radius: 10px;
                            transition: all 0.3s ease;
                            height: 100%;
                            text-align: center;
                        }

                        .feature-item i {
                            font-size: 24px;
                            color: var(--primary-purple);
                            width: 24px;
                            text-align: center;
                            flex-shrink: 0;
                            margin-left: auto; /* İkonu merkeze almak için */
                        }

                        .feature-item span {
                            font-size: 14px;
                            color: #333;
                            font-weight: 500;
                            line-height: 1.2;
                            flex: 0 1 auto; /* flex-grow:0, flex-shrink:1, flex-basis:auto */
                            margin-right: auto; /* Metni merkeze almak için */
                        }

                        /* Mobil Düzenlemeler */
                        @media (max-width: 768px) {
                            .quick-features .row {
                                margin: -6px;
                            }
                            
                            .quick-features .col-6 {
                                padding: 6px;
                            }

                            .feature-item {
                                padding: 12px 8px;
                                gap: 8px;
                                min-height: 64px;
                            }

                            .feature-item i {
                                font-size: 20px;
                                width: 20px;
                            }

                            .feature-item span {
                                font-size: 12px;
                                line-height: 1.3;
                            }
                        }

                        @media (max-width: 375px) {
                            .feature-item {
                                padding: 10px 6px;
                                gap: 6px;
                                min-height: 56px;
                            }

                            .feature-item i {
                                font-size: 18px;
                                width: 18px;
                            }

                            .feature-item span {
                                font-size: 11px;
                            }
                        }
                        </style>
                        
                        <?php if($ayarlar['kredi_karti_odeme'] == 0 && $ayarlar['havale_odeme'] == 0 && $ayarlar['whatsapp_odeme'] == 0): ?>
                                <div class="product-status-alert sales-closed">
                                    <div class="status-icon">
                                        <i class="fas fa-store-slash"></i>
                                    </div>
                                    <div class="status-content">
                                        <h6 class="status-title">Sipariş Alımı Kapalı</h6>
                                        <p class="status-text">Şu anda sipariş alımı geçici olarak durdurulmuştur.</p>
                                    </div>
                                </div>
                            <?php else: ?>
                        <!-- Teslimat Seçenekleri -->
                        <div class="stock-control">
                            <?php if($urun['satis'] == 0): ?>
                            <div class="product-status-alert sales-closed">
                                <div class="status-icon">
                                    <i class="fas fa-store-slash"></i>
                                </div>
                                <div class="status-content">
                                    <h6 class="status-title">Satışa Kapalı</h6>
                                    <p class="status-text">Bu ürün şu anda satışa kapalıdır.</p>
                                </div>
                            </div>
                            <?php elseif($urun['stok_miktari'] <= 0): ?>
                            <div class="product-status-alert out-of-stock">
                                <div class="status-icon">
                                    <i class="fas fa-box-open"></i>
                                </div>
                                <div class="status-content">
                                    <h6 class="status-title">Stokta Yok</h6>
                                    <p class="status-text">Bu ürün şu anda stokta bulunmamaktadır.</p>
                                </div>
                            </div>
                            <?php else: ?>
                            <div class="stock-badge">
                                <i class="fas fa-check-circle"></i>
                                <span>Stokta</span>
                            </div>
                            <?php if($ayarlar['kredi_karti_odeme'] == 1 || $ayarlar['havale_odeme'] == 1): ?>
                            <div class="quantity-control" id="quantity-control">
                                <button type="button" class="quantity-btn minus-btn" data-action="decrease">-</button>
                                <input type="number" class="quantity-input" value="1" min="1" max="<?php echo $urun['stok_miktari']; ?>" readonly>
                                <button type="button" class="quantity-btn plus-btn" data-action="increase">+</button>
                            </div>
                            <?php endif; ?>
                            <?php endif; ?>
                        </div>


                        <?php if($urun['satis'] == 1 && $urun['stok_miktari'] > 0): ?>
                        <!-- Özel alanlar yeni form tasarımı -->
                        <?php
                        $ozel_alanlar_query = $db->prepare("SELECT * FROM urun_ozel_alanlar WHERE urun_id = :urun_id ORDER BY id");
                        $ozel_alanlar_query->execute(['urun_id' => $urun['urun_id']]);
                        $ozel_alanlar = $ozel_alanlar_query->fetchAll(PDO::FETCH_ASSOC);

                        if(!empty($ozel_alanlar)): ?>
                        <?php if($ayarlar['kredi_karti_odeme'] == 1 || $ayarlar['havale_odeme'] == 1): ?>
                        <div class="product-custom-fields mb-4">
                            <?php foreach($ozel_alanlar as $alan): ?>
                                <div class="celenk-yazisi-box">
                                    <h4><?php echo htmlspecialchars($alan['alan_adi']); ?></h4>
                                    
                                    <?php if($alan['alan_tipi'] == 'text'): ?>
                                        <input type="text" 
                                               class="form-control ozel-alan" 
                                               placeholder="<?php echo htmlspecialchars($alan['alan_adi']); ?> yazınız"
                                               name="ozel_alan[<?php echo $alan['id']; ?>][alan_id]"
                                               data-alan-id="<?php echo $alan['id']; ?>"
                                               data-alan-adi="<?php echo htmlspecialchars($alan['alan_adi']); ?>"
                                               required>
                                        <div class="approval-wrapper">
                                            <input type="checkbox" 
                                                   id="approval_<?php echo $alan['id']; ?>" 
                                                   class="alan-onay" 
                                                   required>
                                            <label for="approval_<?php echo $alan['id']; ?>">
                                                Yazdıklarımı Onaylıyorum
                                            </label>
                                        </div>
                                    <?php elseif($alan['alan_tipi'] == 'textarea'): ?>
                                        <div class="textarea-container">
                                            <textarea class="form-control ozel-alan"
                                                      name="ozel_alan[<?php echo $alan['id']; ?>][alan_id]"
                                                      data-alan-id="<?php echo $alan['id']; ?>"
                                                      data-alan-adi="<?php echo htmlspecialchars($alan['alan_adi']); ?>"
                                                      placeholder="<?php echo htmlspecialchars($alan['alan_adi']); ?> yazınız"
                                                      maxlength="200"
                                                      rows="1"
                                                      required></textarea>
                                            <div class="karakter-sayaci">0/200</div>
                                        </div>
                                        <div class="approval-wrapper">
                                            <input type="checkbox" 
                                                   id="approval_<?php echo $alan['id']; ?>" 
                                                   class="alan-onay" 
                                                   required>
                                            <label for="approval_<?php echo $alan['id']; ?>">
                                                Yazdıklarımı Onaylıyorum
                                            </label>
                                        </div>
                                    <?php elseif($alan['alan_tipi'] == 'select'): ?>
                                        <select class="form-select ozel-alan"
                                                name="ozel_alan[<?php echo $alan['id']; ?>][alan_id]"
                                                data-alan-id="<?php echo $alan['id']; ?>"
                                                data-alan-adi="<?php echo htmlspecialchars($alan['alan_adi']); ?>"
                                                required>
                                            <option value="">Seçim yapınız</option>
                                            <?php 
                                            $secenekler = explode(',', $alan['secenekler']);
                                            foreach($secenekler as $secenek): 
                                            ?>
                                                <option value="<?php echo htmlspecialchars(trim($secenek)); ?>">
                                                    <?php echo htmlspecialchars(trim($secenek)); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php elseif($alan['alan_tipi'] == 'resim'): ?>
                                        <div class="resim-upload-alani">
                                            <input type="file" 
                                                   class="form-control ozel-alan resim-input" 
                                                   name="ozel_alan_resim[<?php echo $alan['id']; ?>]"
                                                   data-alan-id="<?php echo $alan['id']; ?>"
                                                   data-alan-adi="<?php echo htmlspecialchars($alan['alan_adi']); ?>"
                                                   accept="image/jpeg,image/png"
                                                   required>
                                            <div class="resim-onizleme mt-2" style="display:none;">
                                                <img src="" class="img-fluid rounded" style="max-height: 200px;">
                                                <button type="button" class="btn btn-sm btn-danger resim-kaldir mt-2">
                                                    <i class="fas fa-times"></i> Resmi Kaldır
                                                </button>
                                            </div>
                                            <small class="text-muted d-block mt-1">
                                                <i class="fas fa-info-circle"></i> 
                                                Maksimum dosya boyutu: 500KB. İzin verilen formatlar: JPG, PNG
                                            </small>
                                            <input type="hidden" name="ozel_alan[<?php echo $alan['id']; ?>][deger]" class="resim-url-input">
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        <?php endif; ?>

                        <?php if($ayarlar['kredi_karti_odeme'] == 1 || $ayarlar['havale_odeme'] == 1): ?>
                        <!-- Teslimat Bölgesi Seçimi -->
                        <div class="delivery-region">
                            <?php
                            // Tüm gönderim bölgelerini çek
                            $stmt = $db->prepare("SELECT g.id, i.adi as il_adi, ic.adi as ilce_adi, m.adi as mahalle_adi, g.fiyat 
                                                  FROM gonderim g
                                                  LEFT JOIN iller i ON g.il_id = i.id
                                                  LEFT JOIN ilceler ic ON g.ilce_id = ic.id
                                                  LEFT JOIN mahalleler m ON g.mahalle_id = m.id
                                                  WHERE g.durum = 'aktif'
                                                  ORDER BY i.adi, ic.adi, m.adi ASC");
                            $stmt->execute();
                            $gonderimBolgeleri = $stmt->fetchAll(PDO::FETCH_ASSOC);

                            // İllere göre grupla
                            $iller = [];
                            $ilceler = [];
                            $mahalleler = [];

                            foreach($gonderimBolgeleri as $bolge) {
                                // İlleri topla
                                if(!in_array($bolge['il_adi'], $iller)) {
                                    $iller[] = $bolge['il_adi'];
                                }
                                
                                // İlçeleri topla
                                if(!empty($bolge['ilce_adi'])) {
                                    if(!isset($ilceler[$bolge['il_adi']])) {
                                        $ilceler[$bolge['il_adi']] = [];
                                    }
                                    if(!in_array($bolge['ilce_adi'], $ilceler[$bolge['il_adi']])) {
                                        $ilceler[$bolge['il_adi']][] = $bolge['ilce_adi'];
                                    }
                                }
                                
                                // Mahalleleri topla
                                if(!empty($bolge['ilce_adi']) && !empty($bolge['mahalle_adi'])) {
                                    if(!isset($mahalleler[$bolge['ilce_adi']])) {
                                        $mahalleler[$bolge['ilce_adi']] = [];
                                    }
                                    $mahalleler[$bolge['ilce_adi']][] = [
                                        'id' => $bolge['id'],
                                        'adi' => str_replace(' MAHALLESİ', '', $bolge['mahalle_adi']),
                                        'fiyat' => $bolge['fiyat']
                                    ];
                                }
                            }
                            ?>
                            <select class="delivery-region-select form-select" placeholder="Göndereceğiniz semti seçiniz" autocomplete="off" required>
                                <option value="">Göndereceğiniz semti seçiniz</option>
                                <?php foreach($iller as $il): ?>
                                    <option value="<?php echo htmlspecialchars($il); ?>" data-type="il">
                                        <?php echo htmlspecialchars($il); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Teslimat Seçenekleri -->
                        <div class="delivery-options">
                        <!-- Teslimat Tarihi Seçimi -->
                        <div class="delivery-date-selection mt-4">
                            <h5>Teslimat Tarihi ve Saati</h5>
                            <div class="delivery-date-buttons mb-3">
                                <div class="btn-group w-100" role="group">
                                            <input type="radio" class="btn-check" name="delivery-date-btn" id="today" value="today" autocomplete="off">
                                    <label class="btn btn-outline-primary" for="today">
                                        <i class="fas fa-truck-fast"></i> Bugün
                                    </label>

                                            <input type="radio" class="btn-check" name="delivery-date-btn" id="tomorrow" value="tomorrow" autocomplete="off">
                                    <label class="btn btn-outline-primary" for="tomorrow">
                                        <i class="fas fa-calendar-day"></i> Yarın
                                    </label>

                                            <input type="radio" class="btn-check" name="delivery-date-btn" id="pick-date" value="pick-date" autocomplete="off">
                                    <label class="btn btn-outline-primary" for="pick-date">
                                        <i class="fas fa-calendar"></i> Tarih Seç
                                    </label>
                                </div>
                            </div>
                            <div class="custom-date-picker d-none mb-3">
                                <div class="input-group">
                                    <span class="input-group-text"><i class="far fa-calendar"></i></span>
                                            <input type="text" class="form-control delivery-date-picker" placeholder="Teslimat tarihi seçin">
                                </div>
                            </div>
                            <div class="input-group">
                                <span class="input-group-text"><i class="far fa-clock"></i></span>
                                <select class="form-select delivery-time-picker" required>
                                    <option value="">Teslimat saati seçin</option>
                                    <?php foreach($teslimat_saatleri as $saat): ?>
                                        <option value="<?php echo substr($saat['baslangic_saat'], 0, 5).'-'.substr($saat['bitis_saat'], 0, 5); ?>" 
                                                data-start="<?php echo $saat['baslangic_saat']; ?>">
                                            <?php echo substr($saat['baslangic_saat'], 0, 5).' - '.substr($saat['bitis_saat'], 0, 5); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                     </div>
                    
                        <!-- Sipariş Butonları -->
                        <div class="order-buttons">
                            <?php if($urun['satis'] == 1 && $urun['stok_miktari'] > 0): ?>
                            <form action="<?php echo $domain; ?>/sepet" method="POST">
                                <input type="hidden" name="urun_id" value="<?php echo $urun['urun_id']; ?>">
                                <input type="hidden" name="adet" class="quantity-input-hidden" value="1">
                                <input type="hidden" name="teslimat_semt" class="delivery-region-hidden">
                                <input type="hidden" name="teslimat_tarih" class="delivery-date-hidden" value="">
                                <input type="hidden" name="teslimat_saat" class="delivery-time-hidden">
                                <?php if(!empty($ozel_alanlar)): ?>
                                    <?php foreach($ozel_alanlar as $alan): ?>
                                        <input type="hidden" name="ozel_alan[<?php echo $alan['id']; ?>][alan_id]" value="<?php echo $alan['id']; ?>">
                                        <input type="hidden" name="ozel_alan[<?php echo $alan['id']; ?>][alan_adi]" value="<?php echo htmlspecialchars($alan['alan_adi']); ?>">
                                        <input type="hidden" name="ozel_alan[<?php echo $alan['id']; ?>][alan_tipi]" value="<?php echo htmlspecialchars($alan['alan_tipi']); ?>">
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                <div class="product-actions">
                                <?php if($ayarlar['kredi_karti_odeme'] == 1 || $ayarlar['havale_odeme'] == 1): ?>
                                <button type="submit" name="sepete_ekle" class="btn btn-order">
                                    <i class="fas fa-shopping-cart"></i>
                                    Sipariş Ver
                                </button>
                                <?php endif; ?>
                        </form>
                        <?php endif; ?>
                            <?php if($ayarlar['whatsapp_odeme'] == 1): ?>
                            <?php
                            $whatsapp_mesaj = "Merhaba, " . $urun['urun_adi'] . " ürününü satın almak istiyorum.\n\n";
                            $whatsapp_mesaj .= "Ürün Kodu: " . $urun['urun_kodu'] . "\n";
                            $whatsapp_mesaj .= "Fiyat: " . ($urun['indirimli_fiyat'] ? number_format($urun['indirimli_fiyat'], 2) : number_format($urun['fiyat'], 2)) . " TL\n";
                            $whatsapp_mesaj .= "\nDetaylı bilgi alabilir miyim?";
                            ?>
                            <a href="https://wa.me/<?php echo preg_replace('/[^0-9]/', '', $ayarlar['whatsapp']); ?>?text=<?php echo urlencode($whatsapp_mesaj); ?>" 
                               class="btn btn-whatsapp" 
                               target="_blank">
                                <i class="fab fa-whatsapp"></i>
                                WhatsApp Sipariş
                            </a>
                            <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php endif; ?>

                        <!-- Hızlı Özellikler -->
                        <div class="quick-features mt-4">
                            <div class="row g-3">
                                <div class="col-6">
                                    <div class="feature-item">
                                        <i class="far fa-clock"></i>
                                        <span>Aynı Gün Teslimat</span>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="feature-item">
                                        <i class="fas fa-lock"></i>
                                        <span>Güvenli Ödeme</span>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="feature-item">
                                        <i class="fas fa-undo"></i>
                                        <span>Taze Çiçekler</span>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="feature-item">
                                        <i class="fas fa-headset"></i>
                                        <span>7/24 Destek</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Ödeme Detayları -->
                        <div class="payment-details mt-4">
                            <img src="<?php echo $domain; ?>/img/odeme-detay.png" alt="Ödeme Seçenekleri" class="img-fluid mb-2">
                            <p align="center" class="text-muted small">
                                Tüm banka ve kredi kartlarıyla uyumlu 3D Secure ödeme sistemi ile güvenle ödemenizi yapabilirsiniz.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Ürün Detay Tabları -->
            <div class="product-tabs mt-5">
                <ul class="nav nav-tabs" id="productTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#description">
                            Ürün Açıklaması
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#faq">
                            Sık Sorulan Sorular
                        </button>
                    </li>
                </ul>
                <div class="tab-content" id="productTabsContent">
                    <div class="tab-pane fade show active" id="description">
                        <div class="product-details p-4">                           
                            <div class="detail-box mt-4">
                                <h5><i class="fas fa-gift" style="color: var(--primary-purple);"></i> Özel Notlar</h5>
                                <ul class="special-notes">
                                    <li>Tüm çiçeklerimiz özenle seçilmiş, birinci kalite çiçeklerdir.</li>
                                    <li>Mevsim şartlarına göre çiçek renk tonlarında küçük farklılıklar olabilir.</li>
                                    <li>Stok durumuna göre bazı çiçekler, görünümü bozmayacak şekilde benzerleriyle değiştirilebilir.</li>
                                    <li>Özel gün ve tarihlerde erken sipariş vermenizi öneririz.</li>
                                </ul>
                            </div>
                            <?php if(!empty($urun['aciklama'])): ?>
                            <div class="detail-box mt-4">
                                <h5><i class="fas fa-comment" style="color: var(--primary-purple);"></i> Ek Açıklama</h5>
                                <div class="additional-info">
                                    <?php echo nl2br(htmlspecialchars($urun['aciklama'])); ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="faq">
                        <div class="p-4">
                            <h4>Sık Sorulan Sorular</h4>
                            <div class="accordion" id="faqAccordion">
                                <?php foreach($sss_listesi as $index => $sss): ?>
                                <div class="accordion-item">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button <?php echo $index === 0 ? '' : 'collapsed'; ?>" type="button" data-bs-toggle="collapse" data-bs-target="#faq<?php echo $index; ?>">
                                            <?php echo htmlspecialchars($sss['soru']); ?>
                                        </button>
                                    </h2>
                                    <div id="faq<?php echo $index; ?>" class="accordion-collapse collapse <?php echo $index === 0 ? 'show' : ''; ?>" data-bs-parent="#faqAccordion">
                                        <div class="accordion-body">
                                            <?php echo guvenli_icerik($sss['cevap']); ?>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Benzer Ürünler -->
            <section class="similar-products mt-5">
                <h3 class="section-title">Benzer Ürünler</h3>
                <div class="row">
                    <?php foreach($benzer_urunler as $benzer_urun): ?>
                    <div class="col-md-3">
                        <div class="card product-card">

                                <?php 
                            if($benzer_urun['stok_miktari'] > 29): ?>
                                <div class="product-badge badge-bestseller">En Çok Satan</div>
                            <?php 
                            elseif($benzer_urun['indirimli_fiyat']): 
                                $indirim_yuzdesi = round(100 - (($benzer_urun['indirimli_fiyat'] / $benzer_urun['fiyat']) * 100));
                                if($indirim_yuzdesi >= 5):
                            ?>
                                <div class="product-badge badge-discount">%<?php echo $indirim_yuzdesi; ?> İndirim</div>
                            <?php endif; endif; ?>
                            <a href="/urun/<?php echo $benzer_urun['urun_kodu']; ?>/<?php echo seo_url($benzer_urun['urun_adi']); ?>">
                            <img src="<?php echo $domain; ?>/<?php echo htmlspecialchars($benzer_urun['resim_url'] == 'img/default.jpg' ? 'img/urun-resmi-yok.jpg' : $benzer_urun['resim_url']); ?>" 
                                 class="card-img-top" 
                                 alt="<?php echo htmlspecialchars($benzer_urun['urun_adi']); ?>">
                            </a>
                            <div class="card-body">
                                <div class="same-day-delivery">
                                    <i class="fas fa-truck"></i>Aynı Gün Teslimat
                                </div>
                                <h5 class="card-title"><?php 
                                    $urun_adi = ucwords(strtolower($benzer_urun['urun_adi']));
                                    echo htmlspecialchars(mb_strlen($urun_adi) > 40 ? mb_substr($urun_adi, 0, 40) . '...' : $urun_adi); 
                                ?></h5>
                                <span class="kdv-text">Çiçek Kodu: <?php echo $benzer_urun['urun_kodu']; ?></span>
                                <div class="product-price">
                                    <div class="price-wrapper">
                                        <span class="big-price">
                                            <?php echo floor($benzer_urun['indirimli_fiyat'] ? $benzer_urun['indirimli_fiyat'] : $benzer_urun['fiyat']); ?>
                                        </span>
                                        <div class="price-details">
                                            <div class="current-price">
                                                <span class="decimal-part">
                                                    ,<?php echo substr(number_format($benzer_urun['indirimli_fiyat'] ? $benzer_urun['indirimli_fiyat'] : $benzer_urun['fiyat'], 2), -2); ?> ₺
                                                </span>
                                                <?php if($benzer_urun['indirimli_fiyat']): ?>
                                                    <span class="original-price"><?php echo number_format($benzer_urun['fiyat'], 2); ?> ₺</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>                           
                                </div>
                                <a href="/urun/<?php echo $benzer_urun['urun_kodu']; ?>/<?php echo seo_url($benzer_urun['urun_adi']); ?>" class="btn btn-order w-100">
                                    <i class="fas fa-shopping-cart me-2"></i>Gönder
                                </a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    </section>

    <!-- Footer -->
<?php include 'includes/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // İl-İlçe-Mahalle seçimi için Tom Select
    const ilceler = <?php echo json_encode($ilceler); ?>;
    const mahalleler = <?php echo json_encode($mahalleler); ?>;
    let currentLevel = 'il';
    let selectedIl = '';
    let selectedIlce = '';

    let ts = new TomSelect('.delivery-region-select', {
        create: false,
        searchField: ['text', 'group'],
        valueField: 'value',
        labelField: 'text',
        optgroupField: 'group',
        optgroupLabelField: 'name',
        optgroupValueField: 'id',
        closeAfterSelect: false,
        render: {
            option: function(item, escape) {
                // Mahalle seçeneği için özel render (fiyatlı olanlar)
                if (item.text.includes('₺')) {
                    const [mahalleBilgi, fiyatBilgi] = item.text.split(' ₺');
                    const fiyat = parseFloat(fiyatBilgi);
                    return `<div class="option">
                        <span class="option-text">${escape(mahalleBilgi)}</span>
                        <span class="option-price">${fiyat === 0 ? 'Ücretsiz Teslimat' : '₺' + escape(fiyatBilgi)}</span>
                    </div>`;
                }
                // Normal seçenekler için standart render
                return `<div class="option">
                    <span class="option-text">${escape(item.text)}</span>
                </div>`;
            },
            item: function(item, escape) {
                if (item.text.includes('₺')) {
                    const [mahalleBilgi, fiyatBilgi] = item.text.split(' ₺');
                    const fiyat = parseFloat(fiyatBilgi);
                    return `<div>
                        ${escape(mahalleBilgi)}
                        <span class="selected-price">${fiyat === 0 ? '(Ücretsiz Teslimat)' : '(₺' + escape(fiyatBilgi) + ')'}</span>
                    </div>`;
                }
                return `<div>${escape(item.text)}</div>`;
            },
            optgroup_header: function(data, escape) {
                return '<div class="optgroup-header">' + escape(data.name) + '</div>';
            }
        },
        load: function(query, callback) {
            if (!query.length) {
                // Arama yoksa normal hiyerarşik görünümü göster
                let options = [];
                
                if (currentLevel === 'il') {
                    <?php foreach($iller as $il): ?>
                        options.push({
                            value: '<?php echo $il; ?>',
                            text: '<?php echo $il; ?>'
                        });
                    <?php endforeach; ?>
                } else if (currentLevel === 'ilce' && selectedIl) {
                    options.push({value: 'back', text: '← ' + selectedIl});
                    ilceler[selectedIl].forEach(ilce => {
                        options.push({value: ilce, text: ilce});
                    });
                } else if (currentLevel === 'mahalle' && selectedIlce) {
                    options.push({value: 'back', text: '← ' + selectedIl + ' / ' + selectedIlce});
                    mahalleler[selectedIlce].forEach(mahalle => {
                        const fiyat = parseFloat(mahalle.fiyat);
                        options.push({
                            value: mahalle.id,
                            text: mahalle.adi + ' ₺' + (fiyat === 0 ? '0' : fiyat.toFixed(2))
                        });
                    });
                }
                
                return callback(options);
            }
            
            // Arama yapılıyorsa tüm sonuçları göster
            let results = [];
            
            // İlleri ara
            Object.keys(ilceler).forEach(il => {
                if (il.toLowerCase().includes(query.toLowerCase())) {
                    results.push({
                        value: il,
                        text: il,
                        group: 'İller'
                    });
                }
            });

            // İlçeleri ara
            Object.keys(ilceler).forEach(il => {
                ilceler[il].forEach(ilce => {
                    if (ilce.toLowerCase().includes(query.toLowerCase())) {
                        results.push({
                            value: ilce,
                            text: ilce + ' (' + il + ')',
                            group: 'İlçeler'
                        });
                    }
                });
            });

            // Mahalleleri ara
            Object.keys(mahalleler).forEach(ilce => {
                mahalleler[ilce].forEach(mahalle => {
                    if (mahalle.adi.toLowerCase().includes(query.toLowerCase())) {
                        const fiyat = parseFloat(mahalle.fiyat);
                        results.push({
                            value: mahalle.id,
                            text: mahalle.adi + ' - ' + ilce + ' ₺' + (fiyat === 0 ? '0' : fiyat.toFixed(2)),
                            group: 'Mahalleler'
                        });
                    }
                });
            });

            callback(results);
        },
        onChange: function(value) {
            if(!value) return;

            // Mahalle ID'si seçildiyse direkt kaydet ve sadece input'u readonly yap
            if(!isNaN(value)) {
                document.querySelector('.delivery-region-hidden').value = value;
                ts.close();
                
                // Input'u readonly yap ve boyutlarını sıfırla
                const control = ts.control_input;
                control.setAttribute('readonly', 'readonly');
                control.style.cssText = `
                    cursor: pointer !important;
                    width: 4px !important;
                    padding: 0 !important;
                    margin: 0 !important;
                    height: 0 !important;
                    min-height: 0 !important;
                    opacity: 0 !important;
                `;
                
                return;
            }

            if(currentLevel === 'il' && value) {
                if(value === 'back') {
                    showIller();
                } else {
                    selectedIl = value;
                    showIlceler(value);
                }
            }
            else if(currentLevel === 'ilce' && value) {
                if(value === 'back') {
                    showIller();
                } else {
                    selectedIlce = value;
                    showMahalleler(value);
                }
            }
            else if(currentLevel === 'mahalle' && value === 'back') {
                showIlceler(selectedIl);
            }
        }
    });

    // Hiyerarşik gezinme fonksiyonları
    function showIller() {
        currentLevel = 'il';
        ts.clear(true);
        ts.clearOptions();
        ts.load('');
    }

    function showIlceler(il) {
        currentLevel = 'ilce';
        selectedIl = il;
        ts.clear(true);
        ts.clearOptions();
        ts.load('');
    }

    function showMahalleler(ilce) {
        currentLevel = 'mahalle';
        selectedIlce = ilce;
        ts.clear(true);
        ts.clearOptions();
        ts.load('');
    }

    // Arama kutusuna stil ekle
    const searchStyle = document.createElement('style');
    searchStyle.textContent = `
        .ts-wrapper .ts-control input {
            width: 100% !important;
            padding: 8px !important;
        }
        .optgroup-header {
            font-weight: bold;
            padding: 8px;
            background: #f8f9fa;
            border-bottom: 1px solid #dee2e6;
        }
        .option {
            padding: 8px 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
        }
        .option-text {
            flex: 1;
            min-width: 0;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .option-price {
            color: var(--primary-purple);
            font-weight: 500;
            white-space: nowrap;
        }
        .option:hover {
            background-color: #f8f9fa;
        }
        .ts-dropdown .active {
            background-color: var(--primary-purple) !important;
            color: white !important;
        }
        .ts-dropdown .active .option-price {
            color: white !important;
        }
    `;
    document.head.appendChild(searchStyle);

    // Stil güncellemesi
    searchStyle.textContent += `
        .selected-price {
            color: var(--primary-purple);
            margin-left: 8px;
            font-size: 0.9em;
        }
    `;

    // Form elemanlarını seç
    const orderForm = document.querySelector('form[action*="sepet"]');
    const quantityInput = document.querySelector('.quantity-input');
    const quantityHidden = document.querySelector('.quantity-input-hidden');
    const maxQuantity = parseInt(quantityInput.getAttribute('max'));
    const deliveryRegionSelect = document.querySelector('.delivery-region-select');
    const deliveryRegionHidden = document.querySelector('.delivery-region-hidden');
    const deliveryOptions = document.querySelector('.delivery-options');
    const deliveryDatePicker = document.querySelector('.delivery-date-picker');
    const deliveryDateHidden = document.querySelector('.delivery-date-hidden');
    const deliveryTimePicker = document.querySelector('.delivery-time-picker');
    const deliveryTimeHidden = document.querySelector('.delivery-time-hidden');
    const customDatePicker = document.querySelector('.custom-date-picker');
    const dateButtons = document.querySelectorAll('input[name="delivery-date-btn"]');
    
    // Tarih formatını ayarla (d.m.Y)
    const formatDate = (date) => {
        const day = String(date.getDate()).padStart(2, '0');
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const year = date.getFullYear();
        return `${day}.${month}.${year}`;
    };

    // Tarih butonları için event listener
    dateButtons.forEach(button => {
        button.addEventListener('change', function() {
            const today = new Date();
            const tomorrow = new Date(today);
            tomorrow.setDate(tomorrow.getDate() + 1);

            if (this.value === 'today') {
                deliveryDateHidden.value = formatDate(today);
                customDatePicker.classList.add('d-none');
            } else if (this.value === 'tomorrow') {
                deliveryDateHidden.value = formatDate(tomorrow);
                customDatePicker.classList.add('d-none');
            } else if (this.value === 'pick-date') {
                customDatePicker.classList.remove('d-none');
                deliveryDatePicker.focus();
            }
        });
    });

    // Miktar kontrol butonlarına event listener ekle
    document.querySelector('.minus-btn').addEventListener('click', function() {
        let currentValue = parseInt(quantityInput.value);
        if (currentValue > 1) {
            currentValue--;
            quantityInput.value = currentValue;
            quantityHidden.value = currentValue;
        }
    });

    document.querySelector('.plus-btn').addEventListener('click', function() {
        let currentValue = parseInt(quantityInput.value);
        if (currentValue < maxQuantity) {
            currentValue++;
            quantityInput.value = currentValue;
            quantityHidden.value = currentValue;
        }
    });

    // Bölge seçimi değiştiğinde teslimat seçeneklerini göster/gizle
    deliveryRegionSelect.addEventListener('change', function() {
        deliveryRegionHidden.value = this.value;
        if (this.value) {
            deliveryOptions.classList.add('active');
        } else {
            deliveryOptions.classList.remove('active');
            // Seçimleri sıfırla
            dateButtons.forEach(btn => btn.checked = false);
            deliveryDateHidden.value = '';
            deliveryTimeHidden.value = '';
            deliveryTimePicker.value = '';
            customDatePicker.classList.add('d-none');
        }
    });

    // Teslimat saati seçeneklerini güncelleme fonksiyonu
    function updateDeliveryTimeOptions() {
        const selectedDateBtn = document.querySelector('input[name="delivery-date-btn"]:checked');
        const timeSelect = document.querySelector('.delivery-time-picker');
        const timeOptions = timeSelect.querySelectorAll('option[value]');
        
        // Bugünün tarihini al
        const now = new Date();
        const currentHour = now.getHours();
        const currentMinutes = now.getMinutes();
        
        // Seçilen tarih bugün mü kontrol et
        const isToday = selectedDateBtn && selectedDateBtn.value === 'today';
        
        timeOptions.forEach(option => {
            if (option.value === '') return; // Placeholder seçeneğini atla
            
            const startTime = option.getAttribute('data-start');
            const [startHour] = startTime.split(':').map(Number);
            
            if (isToday && (currentHour > startHour || (currentHour === startHour && currentMinutes > 0))) {
                option.disabled = true;
                option.style.color = '#999';
                option.textContent = option.value + ' (Geçti)';
            } else {
                option.disabled = false;
                option.style.color = '';
                option.textContent = option.value;
            }
        });
        
        // Eğer seçili bir saat varsa ve disabled ise seçimi kaldır
        if (timeSelect.selectedIndex > 0 && timeSelect.options[timeSelect.selectedIndex].disabled) {
            timeSelect.value = '';
            deliveryTimeHidden.value = '';
        }
    }

    // Tarih seçimi değiştiğinde teslimat saatlerini güncelle
    dateButtons.forEach(button => {
        button.addEventListener('change', function() {
            const today = new Date();
            const tomorrow = new Date(today);
            tomorrow.setDate(tomorrow.getDate() + 1);

            if (this.value === 'today') {
                deliveryDateHidden.value = formatDate(today);
                customDatePicker.classList.add('d-none');
            } else if (this.value === 'tomorrow') {
                deliveryDateHidden.value = formatDate(tomorrow);
                customDatePicker.classList.add('d-none');
            } else if (this.value === 'pick-date') {
                customDatePicker.classList.remove('d-none');
                deliveryDatePicker.focus();
            }
            
            // Teslimat saatlerini güncelle
            updateDeliveryTimeOptions();
        });
    });

    // Sayfa yüklendiğinde ve her dakika başı teslimat saatlerini güncelle
    updateDeliveryTimeOptions();
    setInterval(updateDeliveryTimeOptions, 60000);

    // Form gönderilmeden önce kontrol
    if(orderForm) {
        orderForm.addEventListener('submit', function(e) {
            try {
                // Özel alanları kontrol et
                const ozelAlanlar = document.querySelectorAll('.ozel-alan');
                const alanOnaylar = document.querySelectorAll('.alan-onay');
                let ozelAlanHatasi = false;

                ozelAlanlar.forEach(alan => {
                    const alanId = alan.dataset.alanId;
                    if(!alan.value.trim() && !alan.classList.contains('resim-input')) {
                        e.preventDefault();
                        ozelAlanHatasi = true;
                        alan.classList.add('is-invalid');
                    } else {
                        alan.classList.remove('is-invalid');
                        
                        // Resim input kontrolü
                        if (alan.classList.contains('resim-input')) {
                            const resimUrlInput = alan.closest('.resim-upload-alani').querySelector('.resim-url-input');
                            if (resimUrlInput && resimUrlInput.value) {
                                const hiddenInput = document.createElement('input');
                                hiddenInput.type = 'hidden';
                                hiddenInput.name = `ozel_alan[${alanId}][deger]`;
                                hiddenInput.value = resimUrlInput.value;
                                orderForm.appendChild(hiddenInput);
                            }
                        } else {
                            // Diğer alan tipleri için
                            const hiddenInput = document.createElement('input');
                            hiddenInput.type = 'hidden';
                            hiddenInput.name = `ozel_alan[${alanId}][deger]`;
                            hiddenInput.value = alan.value.trim();
                            orderForm.appendChild(hiddenInput);
                        }
                    }
                });

                // Onay kutusu kontrolü
                alanOnaylar.forEach(onay => {
                    if(!onay.checked) {
                        e.preventDefault();
                        formHatasi = true;
                        onay.closest('.approval-wrapper').classList.add('is-invalid');
                    } else {
                        onay.closest('.approval-wrapper').classList.remove('is-invalid');
                    }
                });

                if(ozelAlanHatasi) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: 'Lütfen tüm özel alanları doldurun.'
                    });
                    return false;
                }

                // Zorunlu alanları kontrol et
                if (!deliveryRegionSelect.value) {
                    e.preventDefault();
                    alert('Lütfen teslimat semtini seçin');
                    return false;
                }
            
                // Tarih kontrolü
                const selectedDateBtn = document.querySelector('input[name="delivery-date-btn"]:checked');
                if (!selectedDateBtn) {
                e.preventDefault();
                    alert('Lütfen teslimat tarihini seçin');
                    return false;
                }

                if (selectedDateBtn.value === 'pick-date' && !deliveryDatePicker.value) {
                    e.preventDefault();
                    alert('Lütfen teslimat tarihini seçin');
                    return false;
                }

                if (!deliveryTimePicker.value) {
                    e.preventDefault();
                    alert('Lütfen teslimat saatini seçin');
                    return false;
                }

                // Tüm form değerlerini hidden input'lara aktar
                deliveryRegionHidden.value = deliveryRegionSelect.value;
                deliveryTimeHidden.value = deliveryTimePicker.value;
                quantityHidden.value = quantityInput.value;

                // Seçilen tarihe göre hidden input'u güncelle
                const today = new Date();
                const tomorrow = new Date(today);
                tomorrow.setDate(tomorrow.getDate() + 1);

                if (selectedDateBtn.value === 'today') {
                    deliveryDateHidden.value = formatDate(today);
                } else if (selectedDateBtn.value === 'tomorrow') {
                    deliveryDateHidden.value = formatDate(tomorrow);
                } else if (selectedDateBtn.value === 'pick-date' && deliveryDatePicker.value) {
                    deliveryDateHidden.value = deliveryDatePicker.value;
                }

                return true;
            } catch (error) {
                console.error('Form gönderimi sırasında hata:', error);
                return false;
            }
        });
    }

    // Tarih seçici için flatpickr
    if(typeof flatpickr !== 'undefined') {
        flatpickr('.delivery-date-picker', {
            dateFormat: 'd.m.Y',
            minDate: 'today',
            locale: 'tr',
            onChange: function(selectedDates) {
                if (selectedDates[0]) {
                    deliveryDateHidden.value = selectedDates[0].toLocaleDateString('tr-TR', {
                        day: '2-digit',
                        month: '2-digit',
                        year: 'numeric'
                    }).replace(/\//g, '.');
                }
            }
        });
    }

    // Karakter sayacı için fonksiyon
    function updateCharacterCount(input) {
        if (input.tagName === 'TEXTAREA') {
            const maxLength = input.getAttribute('maxlength');
            const currentLength = input.value.length;
            const counter = input.parentElement.querySelector('.karakter-sayaci');
            if (counter) {
                counter.textContent = `${currentLength}/${maxLength}`;
                
                // Karakter limitine yaklaşıldığında uyarı rengi
                if (currentLength >= maxLength - 20) {
                    counter.style.color = '#dc3545';
                } else {
                    counter.style.color = '#6c757d';
                }
            }
        }
    }

    // Text ve textarea inputları için karakter sayacı
    document.querySelectorAll('.ozel-alan').forEach(input => {
        if (input.tagName === 'TEXTAREA') {
            input.addEventListener('input', function() {
                updateCharacterCount(this);
            });
            // Sayfa yüklendiğinde başlangıç değerini göster
            updateCharacterCount(input);
        }
    });

    // Select elementleri için Tom Select inicializasyonu
    document.querySelectorAll('.ozel-alan[data-alan-tipi="select"]').forEach(select => {
        new TomSelect(select, {
            create: false,
            sortField: {
                field: "text",
                direction: "asc"
            },
            placeholder: "Seçim yapınız",
            plugins: ['dropdown_input']
        });
    });

    // Resim yükleme işlemleri
    document.querySelectorAll('.resim-input').forEach(input => {
        input.addEventListener('change', async function() {
            const file = this.files[0];
            const resimAlani = this.closest('.resim-upload-alani');
            const onizleme = resimAlani.querySelector('.resim-onizleme');
            const onizlemeImg = onizleme.querySelector('img');
            const resimUrlInput = resimAlani.querySelector('.resim-url-input');

            // Dosya boyutu kontrolü (500KB = 512000 bytes)
            if (file.size > 512000) {
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Dosya boyutu 500KB\'dan büyük olamaz!'
                });
                this.value = '';
                onizleme.style.display = 'none';
                return;
            }

            // Dosya formatı kontrolü
            if (!['image/jpeg', 'image/png'].includes(file.type)) {
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Sadece JPG ve PNG formatları kabul edilmektedir!'
                });
                this.value = '';
                onizleme.style.display = 'none';
                return;
            }

            // Resmi yükle
            const formData = new FormData();
            formData.append('resim', file);
            formData.append('islem', 'ozel_alan_resim_yukle');

            try {
                const response = await fetch('<?php echo $domain; ?>/ajax/resim-yukle.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    // Önizleme göster
                    onizlemeImg.src = '<?php echo $domain; ?>/' + data.resim_url;
                    onizleme.style.display = 'block';
                    resimUrlInput.value = data.resim_url;
                    
                    // Input değerini temizle ve required özelliğini kaldır
                    this.value = '';
                    this.removeAttribute('required');
                    this.classList.remove('is-invalid');
                    
                    // Başarılı mesajı göster
                    Swal.fire({
                        icon: 'success',
                        title: 'Başarılı!',
                        text: 'Resim başarıyla yüklendi.',
                        timer: 1500,
                        showConfirmButton: false
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: data.message
                    });
                    this.value = '';
                    onizleme.style.display = 'none';
                }
            } catch (error) {
                console.error('Resim yükleme hatası:', error);
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Resim yüklenirken bir hata oluştu!'
                });
                this.value = '';
                onizleme.style.display = 'none';
            }
        });
    });

    // Resim kaldırma işlemi
    document.querySelectorAll('.resim-kaldir').forEach(button => {
        button.addEventListener('click', function() {
            const resimAlani = this.closest('.resim-upload-alani');
            const input = resimAlani.querySelector('.resim-input');
            const onizleme = resimAlani.querySelector('.resim-onizleme');
            const resimUrlInput = resimAlani.querySelector('.resim-url-input');

            input.value = '';
            onizleme.style.display = 'none';
            resimUrlInput.value = '';
            input.setAttribute('required', 'required');
            input.classList.add('is-invalid');
        });
    });

    // Form gönderilmeden önce resim kontrolü
    if(orderForm) {
        const eskiSubmitHandler = orderForm.onsubmit;
        orderForm.onsubmit = function(e) {
            if (eskiSubmitHandler && !eskiSubmitHandler(e)) {
                return false;
            }

            const resimInputlar = document.querySelectorAll('.resim-input[required]');
            let resimHatasi = false;

            resimInputlar.forEach(input => {
                const resimUrlInput = input.closest('.resim-upload-alani').querySelector('.resim-url-input');
                if (!resimUrlInput.value) {
                    resimHatasi = true;
                    input.classList.add('is-invalid');
                } else {
                    input.classList.remove('is-invalid');
                }
            });

            if (resimHatasi) {
                e.preventDefault();
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Lütfen gerekli resimleri yükleyin!'
                });
                return false;
            }

            return true;
        };
    }
});
</script>
</body>
</html>