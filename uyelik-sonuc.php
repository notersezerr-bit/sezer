<?php include 'includes/header.php'; ?>
    <title><?php echo $ayarlar['firma_adi']; ?> - Üyelik Sonucu</title>
</head>
<body>
    <!-- Top Bar -->
    <?php include 'includes/navbar.php'; ?>

    <!-- Sonuç -->
    <div class="container my-5">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-5 text-center">
                        <?php
                        $durum = isset($_GET['durum']) ? $_GET['durum'] : '';

                        switch ($durum) {
                            case 'basarili':
                                echo '<div class="mb-4"><i class="fas fa-check-circle text-success" style="font-size: 4rem;"></i></div>';
                                echo '<h3 class="mb-3">Üyeliğiniz Oluşturuldu!</h3>';
                                echo '<p class="text-muted mb-4">Üyelik bilgileriniz e-posta adresinize gönderilmiştir.</p>';
                                break;

                            case 'email-mevcut':
                                echo '<div class="mb-4"><i class="fas fa-exclamation-circle text-warning" style="font-size: 4rem;"></i></div>';
                                echo '<h3 class="mb-3">E-posta Adresi Kayıtlı</h3>';
                                echo '<p class="text-muted mb-4">Bu e-posta adresi ile daha önce kayıt yapılmış.</p>';
                                break;

                            case 'telefon-mevcut':
                                echo '<div class="mb-4"><i class="fas fa-exclamation-circle text-warning" style="font-size: 4rem;"></i></div>';
                                echo '<h3 class="mb-3">Telefon Numarası Kayıtlı</h3>';
                                echo '<p class="text-muted mb-4">Bu telefon numarasına ait üye kaydı mevcut. Mail adresinizi biliyorsanız lütfen <a href="'.$domain.'/uye-giris" class="text-primary">giriş yapınız.</a></p>';
                                break;

                            case 'mail-hata':
                                echo '<div class="mb-4"><i class="fas fa-exclamation-triangle text-warning" style="font-size: 4rem;"></i></div>';
                                echo '<h3 class="mb-3">Mail Gönderilemedi</h3>';
                                echo '<p class="text-muted mb-4">Üyeliğiniz oluşturuldu ancak bilgilendirme maili gönderilemedi. Lütfen bizimle iletişime geçin.</p>';
                                break;

                            case 'hata':
                                echo '<div class="mb-4"><i class="fas fa-times-circle text-danger" style="font-size: 4rem;"></i></div>';
                                echo '<h3 class="mb-3">Bir Hata Oluştu</h3>';
                                echo '<p class="text-muted mb-4">İşlem sırasında bir hata oluştu. Lütfen tekrar deneyin.</p>';
                                break;

                            default:
                                echo '<div class="mb-4"><i class="fas fa-question-circle text-info" style="font-size: 4rem;"></i></div>';
                                echo '<h3 class="mb-3">Geçersiz İşlem</h3>';
                                echo '<p class="text-muted mb-4">Geçersiz bir işlem gerçekleştirildi.</p>';
                        }
                        ?>

                        <div class="mt-4">
                            <?php if ($durum == 'basarili'): ?>
                                <a href="<?php echo $domain; ?>/uye-giris" class="btn btn-order px-4">
                                    <i class="fas fa-sign-in-alt me-2"></i>Giriş Yap
                                </a><br>
                            <?php else: ?>
                                <a href="<?php echo $domain; ?>/uye-ol" class="btn btn-order px-4">
                                    <i class="fas fa-user-plus me-2"></i>Tekrar Dene
                                </a><br>
                            <?php endif; ?>
                                <br>
                            <a href="<?php echo $domain; ?>" class="btn btn-light px-4 ms-2">
                                <i class="fas fa-home me-2"></i>Ana Sayfa
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <?php include 'includes/footer.php'; ?> 