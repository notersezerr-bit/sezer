<!-- Header -->
<?php 
include 'includes/header.php';
$durum = isset($_GET['durum']) ? $_GET['durum'] : '';
?>
    <title><?php echo ($durum == 'hata' ? 'Mesaj Gönderilemedi' : 'Mesajınız Gönderildi'); ?> - <?php echo $ayarlar['firma_adi']; ?></title>
</head>
<body>
    <!-- Top Bar -->
<?php include 'includes/navbar.php'; ?>

    <!-- Mesaj Sonuç -->
    <section class="message-result-section py-5">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-8 col-lg-6">
                    <div class="empty-category text-center">
                        <?php if ($durum == 'hata'): ?>
                            <div class="empty-icon text-danger">
                                <i class="fas fa-exclamation-circle"></i>
                            </div>
                            <h3 class="text-danger">Mesajınız Gönderilemedi!</h3>
                            <p class="text-muted">Mesajınız gönderilirken bir hata oluştu. Lütfen daha sonra tekrar deneyiniz veya farklı bir iletişim yöntemi kullanınız.</p>
                            <div class="d-flex justify-content-center gap-3">
                                <a href="<?php echo $domain; ?>/iletisim" class="btn btn-primary">
                                    <i class="fas fa-redo me-2"></i>Tekrar Dene
                                </a>
                                <a href="<?php echo $domain; ?>" class="btn btn-outline-primary">
                                    <i class="fas fa-home me-2"></i>Anasayfa
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="empty-icon text-success">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <h3 class="text-success">Mesajınız Başarıyla Gönderildi!</h3>
                            <p class="text-muted">En kısa sürede size geri dönüş yapılacaktır. Bizi tercih ettiğiniz için teşekkür ederiz.</p>
                            <a href="<?php echo $domain; ?>" class="btn btn-primary">
                                <i class="fas fa-home me-2"></i>Anasayfaya Dön
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
<?php include 'includes/footer.php'; ?> 