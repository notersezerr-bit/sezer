<!-- Header -->
<?php 
// Veritabanı bağlantısı
include 'includes/header.php';

// URL'den sayfa anahtarını al
$url_key = isset($_GET['url']) ? htmlspecialchars($_GET['url']) : '';

// Sayfayı veritabanından çek
$sayfa_sorgu = $db->prepare("SELECT * FROM bilgi_sayfalari WHERE url_key = ? AND durum = 'aktif' LIMIT 1");
$sayfa_sorgu->execute([$url_key]);
$sayfa = $sayfa_sorgu->fetch(PDO::FETCH_ASSOC);

// Sayfa bulunamadıysa 404 sayfasına yönlendir
if (!$sayfa) {
    header("Location: /404");
    exit;
}

// Header'da gösterilecek aktif sayfaları çek
$diger_sayfalar_sorgu = $db->prepare("SELECT baslik, url_key FROM bilgi_sayfalari WHERE durum = 'aktif' AND header_goster = 1 ORDER BY sira ASC");
$diger_sayfalar_sorgu->execute();
$diger_sayfalar = $diger_sayfalar_sorgu->fetchAll(PDO::FETCH_ASSOC);

// Eğer gösterilecek sayfa yoksa sağ kolonu gizle
$goster_sidebar = count($diger_sayfalar) > 0;
?>
    <title><?php echo htmlspecialchars($sayfa['meta_title'] ? $sayfa['meta_title'] : $sayfa['baslik']); ?> - <?php echo htmlspecialchars($ayarlar['firma_adi']); ?></title>
    <meta name="description" content="<?php echo htmlspecialchars($sayfa['meta_description']); ?>">
    <meta name="keywords" content="<?php echo htmlspecialchars($sayfa['meta_keywords']); ?>">
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

  <!-- Sayfa İçeriği -->
  <section class="page-section py-5">
        <div class="container">
            <div class="row">
                <!-- Sol Kolon - Sayfa İçeriği -->
                <div class="<?php echo $goster_sidebar ? 'col-lg-8 col-md-7' : 'col-12'; ?>">
                    <div class="content-box bg-white p-4 rounded-3 shadow-sm mb-4">
                        <nav aria-label="breadcrumb" class="mb-4">
                            <ol class="breadcrumb mb-0">
                                <li class="breadcrumb-item"><a href="<?php echo $domain; ?>" class="text-purple">Ana Sayfa</a></li>
                                <li class="breadcrumb-item active"><?php echo htmlspecialchars($sayfa['baslik']); ?></li>
                            </ol>
                        </nav>
                        <h1 class="section-title text-purple mb-4"><?php echo htmlspecialchars($sayfa['baslik']); ?></h1>
                        <div class="page-content">
                            <?php echo guvenli_icerik($sayfa['icerik']); ?>
                        </div>
                    </div>
                </div>
                
                <?php if ($goster_sidebar): ?>
                <!-- Sağ Kolon - Sayfalar Menüsü -->
                <div class="col-lg-4 col-md-5">
                    <div class="sidebar-box bg-white p-0 rounded-3 shadow-sm overflow-hidden">
                        <div class="sidebar-header p-3 border-bottom bg-gradient-purple">
                            <h5 class="sidebar-title mb-0 text-white">
                                <i class="fas fa-file-alt me-2"></i>
                                Hızlı Linkler
                            </h5>
                        </div>
                        <div class="sidebar-content">
                            <ul class="list-unstyled mb-0">
                            <li class="border-bottom">
                                    <a href="<?php echo $domain; ?>/hakkimizda" 
                                       class="d-block p-3 text-decoration-none <?php echo ($diger_sayfa['url_key'] == $url_key) ? 'active bg-light text-purple fw-bold' : 'text-dark hover-bg-light'; ?>">
                                        <i class="fas fa-angle-right me-2 <?php echo ($diger_sayfa['url_key'] == $url_key) ? 'text-purple' : ''; ?>"></i>
                                        Hakkımızda
                                    </a>
                                </li>
                                <?php foreach ($diger_sayfalar as $diger_sayfa): ?>
                                <li class="border-bottom">
                                    <a href="<?php echo $domain; ?>/sayfa/<?php echo htmlspecialchars($diger_sayfa['url_key']); ?>" 
                                       class="d-block p-3 text-decoration-none <?php echo ($diger_sayfa['url_key'] == $url_key) ? 'active bg-light text-purple fw-bold' : 'text-dark hover-bg-light'; ?>">
                                        <i class="fas fa-angle-right me-2 <?php echo ($diger_sayfa['url_key'] == $url_key) ? 'text-purple' : ''; ?>"></i>
                                        <?php echo htmlspecialchars($diger_sayfa['baslik']); ?>
                                    </a>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Footer -->
<?php include 'includes/footer.php'; ?> 