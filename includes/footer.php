<?php
// Bilgi Sayfaları
$bilgi_sayfalar = $db->query("SELECT * FROM bilgi_sayfalari WHERE durum = 'aktif' AND footer_goster = 1 ORDER BY sira ASC")->fetchAll(PDO::FETCH_ASSOC);
?>
<footer class="footer">
        <div class="container">
            <div class="row">
                <div class="col-lg-3 col-md-6 mb-4 mb-md-0">
                    <img src="/uploads/<?php echo $ayarlar['firma_logo']; ?>" alt="<?php echo $ayarlar['firma_adi']; ?>" class="footer-logo">
                    <p style="font-size: 14px;" class="mb-4"><?php echo $ayarlar['sehir']; ?> çiçek gönderimi için en güvenilir çiçekçi sitesi. Aynı gün hızlı ve güvenli teslimat.</p>
                    <div class="social-icons">
                        <a href="<?php echo $ayarlar['facebook']; ?>" target="_blank" class="me-3"><i class="fab fa-facebook-f"></i></a>
                        <a href="<?php echo $ayarlar['instagram']; ?>" target="_blank" class="me-3"><i class="fab fa-instagram"></i></a>
                        <a href="<?php echo $ayarlar['twitter']; ?>" target="_blank" class="me-3"><i class="fab fa-twitter"></i></a>
                    </div>
                </div>
                <?php if (count($bilgi_sayfalar) > 0): ?>
                <div class="col-lg-3 col-md-6 mb-4 mb-md-0 footer-links">
                    <div class="footer-menu-wrapper d-block d-lg-none">
                        <h5 data-bs-toggle="collapse" data-bs-target="#hizliLinkler" aria-expanded="false">
                            Hızlı Linkler <i class="fas fa-chevron-down float-end"></i>
                        </h5>
                        <div class="collapse" id="hizliLinkler">
                            <ul>
                                <li><a href="<?php echo $domain; ?>/hakkimizda"><i class="fas fa-angle-right me-2"></i>Hakkımızda</a></li>
                                <?php foreach($bilgi_sayfalar as $bilgi): ?>
                                <li><a href="<?php echo $domain; ?>/sayfa/<?php echo htmlspecialchars($bilgi['url_key']); ?>"><i class="fas fa-angle-right me-2"></i><?php echo htmlspecialchars($bilgi['baslik']); ?></a></li>
                                <?php endforeach; ?>
                                <li><a href="<?php echo $domain; ?>/banka"><i class="fas fa-angle-right me-2"></i>Ödeme</a></li>
                                <li><a href="<?php echo $domain; ?>/iletisim"><i class="fas fa-angle-right me-2"></i>Bize Ulaşın</a></li>
                            </ul>
                        </div>
                    </div>
                    <div class="d-none d-lg-block">
                        <h5>Hızlı Linkler</h5>
                        <ul>
                            <li><a href="<?php echo $domain; ?>/hakkimizda"><i class="fas fa-angle-right me-2"></i>Hakkımızda</a></li>
                            <?php foreach($bilgi_sayfalar as $bilgi): ?>
                            <li><a href="<?php echo $domain; ?>/sayfa/<?php echo htmlspecialchars($bilgi['url_key']); ?>"><i class="fas fa-angle-right me-2"></i><?php echo htmlspecialchars($bilgi['baslik']); ?></a></li>
                            <?php endforeach; ?>
                            <li><a href="<?php echo $domain; ?>/banka"><i class="fas fa-angle-right me-2"></i>Ödeme</a></li>
                            <li><a href="<?php echo $domain; ?>/iletisim"><i class="fas fa-angle-right me-2"></i>Bize Ulaşın</a></li>
                        </ul>
                    </div>
                </div>
                <?php endif; ?>
                <div class="col-lg-3 col-md-6 mb-4 mb-md-0 footer-links">
                    <div class="footer-menu-wrapper d-block d-lg-none">
                        <h5 data-bs-toggle="collapse" data-bs-target="#populerKategoriler" aria-expanded="false">
                            Popüler Kategoriler <i class="fas fa-chevron-down float-end"></i>
                        </h5>
                        <div class="collapse" id="populerKategoriler">
                            <ul>
                                <?php foreach($kategoriler as $kategori): ?>
                                <li><a href="<?php echo $domain; ?>/kategori/<?php echo seo_url($kategori['kategori_adi']); ?>"><i class="fas fa-angle-right me-2"></i><?php echo htmlspecialchars($kategori['kategori_adi']); ?></a></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                    <div class="d-none d-lg-block">
                        <h5>Popüler Kategoriler</h5>
                        <ul>
                            <?php foreach($kategoriler as $kategori): ?>
                            <li><a href="<?php echo $domain; ?>/kategori/<?php echo seo_url($kategori['kategori_adi']); ?>"><i class="fas fa-angle-right me-2"></i><?php echo htmlspecialchars($kategori['kategori_adi']); ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="whatsapp-box">
                        <h5><i class="fab fa-whatsapp me-2"></i>WhatsApp İletişim</h5>
                        <p>7/24 müşteri hizmetleri desteği için hemen mesaj gönderin</p>
                        <a href="https://wa.me/<?php echo $ayarlar['whatsapp']; ?>" class="btn btn-success w-100">
                            <i class="fab fa-whatsapp me-2"></i>Mesaj Gönder
                        </a>
                    </div>
                </div>
            </div>
            <div class="footer-bottom">
                <div class="d-block d-md-none text-center mb-3">
                    <p style="font-size: 13px;" class="mb-0"><?php echo $ayarlar['copyright']; ?></p>
                </div>
                <div class="row">
                    <div class="col-12">
                        <div class="payment-methods">
                            <div class="row align-items-center">
                                <div class="col-md-4 text-md-start d-none d-md-block">
                                    <p style="font-size: 13px;" class="mb-0"><?php echo $ayarlar['copyright']; ?></p>
                                </div>
                                <div class="col-md-4 text-center">
                                    <img src="<?php echo $domain; ?>/img/payment.png" alt="Ödeme Yöntemleri" class="img-fluid">
                                </div>
                                <div class="col-md-4 text-md-end d-none d-md-block">
                                    <div class="developer-signature">
                                        <a href="https://mertdogan.com.tr/" target="_blank" class="signature-link">
                                            <img src="<?php echo $domain; ?>/img/cicekpro-logo.png" alt="Mert Doğan" class="signature-logo">
                                            <span class="signature-text">E-Ticaret Sistemleri</span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="d-block d-md-none text-center mt-3">
                    <div class="developer-signature">
                        <a href="https://www.cicekpro.com.tr" target="_blank" class="signature-link">
                            <img src="<?php echo $domain; ?>/img/cicekpro-logo.png" alt="ÇiçekPro" class="signature-logo">
                            <span class="signature-text">E-Ticaret Sistemleri</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </footer>
 <style>
    .developer-signature {
    padding: 10px 0;
    opacity: 0.8;
    transition: opacity 0.3s ease;
}

.developer-signature:hover {
    opacity: 1;
}

.signature-link {
    display: inline-flex;
    align-items: center;
    text-decoration: none;
    color: #fff;
    gap: 8px;
}

.signature-logo {
    height: 34px;
    width: auto;
    filter: brightness(0) invert(1);
}

.signature-text {
    font-size: 13px;
    font-weight: 500;
    color: #fff;
}

.footer-menu-wrapper h5 {
    cursor: pointer;
    position: relative;
    padding: 10px 0;
    border-bottom: 1px solid rgba(255,255,255,0.1);
    margin-bottom: 0;
}

.footer-menu-wrapper h5 i {
    transition: transform 0.3s ease;
}

.footer-menu-wrapper h5[aria-expanded="true"] i {
    transform: rotate(180deg);
}

.footer-menu-wrapper .collapse {
    padding: 10px 0;
}

@media (max-width: 991px) {
    .footer-links ul {
        padding-left: 0;
    }
    
    .footer-menu-wrapper h5 {
        font-size: 16px;
        margin: 0;
    }
}
 </style>
    <!-- Scroll to Top Button -->
    <div class="scroll-to-top">
        <i class="fas fa-arrow-up"></i>
    </div>
    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/swiper@8/swiper-bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/tr.js"></script>
    <script src="<?php echo $domain; ?>/js/script.js?v=1.0.1"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        if (!localStorage.getItem('cookieConsent')) {
            setTimeout(function() {
                document.querySelector('.cookie-consent').classList.add('active');
            }, 1000);
        }

        document.getElementById('accept-cookies').addEventListener('click', function() {
            localStorage.setItem('cookieConsent', 'true');
            const consent = document.querySelector('.cookie-consent');
            consent.style.transform = 'translateY(100%)';
            consent.style.transition = 'transform 0.5s ease-in';
            setTimeout(() => {
                consent.classList.remove('active');
            }, 500);
        });
    });
    </script>
        <div class="cookie-consent">
        <div class="cookie-content">
            <span>🔒 Bu internet sitesinde, kullanıcı deneyimini geliştirmek ve internet sitesinin verimli çalışmasını sağlamak amacıyla çerezler kullanılmaktadır.</span>
            <button id="accept-cookies">Tamam</button>
        </div>
    </div>
</body>
</html> 