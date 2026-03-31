<!-- Header -->
<?php include 'includes/header.php'; ?>
    
    <title>Hakkımızda - <?php echo $ayarlar['firma_adi']; ?></title>
    <meta name="description" content="<?php 
        $desc = $ayarlar['firma_aciklama'];
        if (strlen($desc) > 155) {
            $desc = substr($desc, 0, 152) . '...';
        }
        echo htmlspecialchars($desc);
    ?>">
    <meta name="keywords" content="<?php echo $ayarlar['sehir']; ?> Çiçekçi, Çiçek Siparişi, Çiçek Satışı, Çiçek Satın Al, Çiçek Satın Almak, Çiçek Satın Almak İçin, Çiçek Satın Almak İçin En Uygun, Çiçek Satın Almak İçin En Uygun Çiçekçi, Çiçek Satın Almak İçin En Uygun Çiçekçi <?php echo $ayarlar['sehir']; ?>">
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

  <!-- Hakkımızda -->
  <section class="about-section py-5">
        <div class="container">
            <!-- Başlık ve Hikayemiz -->
            <div class="row mb-5">
                <div class="col-lg-6">
                    <div class="about-content">
                        <h1 class="section-title mb-4">Hikayemiz</h1>
                        <p class="lead mb-4">2010 yılından beri <?php echo $ayarlar['sehir']; ?> için tüm semtlere mutluluk taşıyoruz.</p>
                        <p class="mb-4"><?php echo $ayarlar['firma_adi']; ?> olarak, her özel anınızda yanınızda olmaktan ve sevdiklerinize olan duygularınızı en güzel çiçeklerle ifade etmenize yardımcı olmaktan mutluluk duyuyoruz.</p>
                        <div class="achievements d-flex flex-wrap gap-4 mt-5">
                            <div class="achievement-item text-center">
                                <div class="achievement-icon mb-3">
                                    <i class="fas fa-truck"></i>
                                </div>
                                <h4>Hızlı Teslimat</h4>
                                <p><?php echo $ayarlar['sehir']; ?> İçi Hızlı Teslimat</p>
                            </div>
                            <div class="achievement-item text-center">
                                <div class="achievement-icon mb-3">
                                    <i class="fas fa-users"></i>
                                </div>
                                <h4>1000+</h4>
                                <p>Mutlu Müşteri</p>
                            </div>
                            <div class="achievement-item text-center">
                                <div class="achievement-icon mb-3">
                                    <i class="fas fa-seedling"></i>
                                </div>
                                <h4>5000+</h4>
                                <p>Çiçek Çeşidi</p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="about-image position-relative">
                        <img src="https://images.unsplash.com/photo-1561181286-d3fee7d55364?ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D&auto=format&fit=crop&w=800&q=80" alt="Çiçek Sepeti Mağaza" class="img-fluid rounded-3 shadow-sm">
                        <div class="experience-badge">
                            <span class="years">13</span>
                            <span class="text">Yıllık<br>Deneyim</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Değerlerimiz -->
            <div class="row">
                <div class="col-12">
                    <h2 class="section-title text-center mb-5">Değerlerimiz</h2>
                </div>
                <div class="col-md-4 mb-4">
                    <div class="value-card bg-white rounded-3 shadow-sm p-4 h-100">
                        <div class="value-icon mb-3">
                            <i class="fas fa-heart"></i>
                        </div>
                        <h4>Müşteri Memnuniyeti</h4>
                        <p>Müşterilerimizin mutluluğu bizim önceliğimizdir. Her siparişte en iyi hizmeti sunmak için çalışıyoruz.</p>
                    </div>
                </div>
                <div class="col-md-4 mb-4">
                    <div class="value-card bg-white rounded-3 shadow-sm p-4 h-100">
                        <div class="value-icon mb-3">
                            <i class="fas fa-award"></i>
                        </div>
                        <h4>Kalite</h4>
                        <p>En taze çiçekleri, en özenli şekilde hazırlayarak sevdiklerinize ulaştırıyoruz.</p>
                    </div>
                </div>
                <div class="col-md-4 mb-4">
                    <div class="value-card bg-white rounded-3 shadow-sm p-4 h-100">
                        <div class="value-icon mb-3">
                            <i class="fas fa-clock"></i>
                        </div>
                        <h4>Hızlı Teslimat</h4>
                        <p>Aynı gün teslimat seçeneğiyle siparişlerinizi en hızlı şekilde teslim ediyoruz.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
<?php include 'includes/footer.php'; ?>