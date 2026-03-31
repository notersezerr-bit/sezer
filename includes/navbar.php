<?php 
// Canlı destek kodu değil aslında google tag manager kodu (sonradan değiştirdim :) uğraşmak istemedim)
echo $ayarlar['canli_destek_kodu']; 
?>
<?php
// Ana kategorileri çek
$kategoriler_query = $db->query("SELECT * FROM kategoriler WHERE durum = 1 AND ust_kategori_id IS NULL AND kategori_id != 20 ORDER BY sira ASC");
$kategoriler = $kategoriler_query->fetchAll(PDO::FETCH_ASSOC);

// Alt kategorileri çek
$alt_kategoriler = [];
foreach ($kategoriler as $kategori) {
    $alt_query = $db->query("SELECT * FROM kategoriler WHERE durum = 1 AND ust_kategori_id = {$kategori['kategori_id']} ORDER BY sira ASC");
    $alt_kategoriler[$kategori['kategori_id']] = $alt_query->fetchAll(PDO::FETCH_ASSOC);
}
?>

<div class="top-bar">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <small><i class="fas fa-map-marker-alt me-2"></i><?php echo $ayarlar['adres']; ?></small>
                    <small class="ms-3"><i class="fas fa-phone me-2"></i><?php echo $ayarlar['telefon']; ?></small>
                </div>
                <div class="col-md-6 text-end social-icons">
                    <a href="<?php echo $ayarlar['facebook']; ?>" target="_blank"><i class="fab fa-facebook"></i></a>
                    <a href="<?php echo $ayarlar['instagram']; ?>" target="_blank"><i class="fab fa-instagram"></i></a>
                    <a href="<?php echo $ayarlar['twitter']; ?>" target="_blank"><i class="fab fa-twitter"></i></a>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Header -->
    <header class="main-header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-6 col-lg-3">
                   <a href="<?php echo $domain; ?>/"><img src="<?php echo $domain; ?>/uploads/<?php echo $ayarlar['firma_logo']; ?>" alt="<?php echo $ayarlar['firma_adi']; ?>" class="header-logo"></a>
                </div>
                <div class="col-12 col-lg-6 order-3 order-lg-2">
                    <form class="search-form" action="<?php echo $domain; ?>/arama" method="get">
                        <div class="input-group">
                            <input type="text" name="q" class="form-control" placeholder="Ürün ara..." required>
                            <div class="input-group-append">
                                <button type="submit" class="btn search-btn">
                                    <i class="fas fa-search"></i>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="col-6 col-lg-3 text-end header-icons order-2 order-lg-3">
                    <a href="<?php echo $domain; ?>/hesabim">
                        <i class="bi bi-person"></i>
                        <span><?php echo isset($_SESSION['musteri_adsoyad']) ? $_SESSION['musteri_adsoyad'] : 'Hesabım'; ?></span>
                    </a>
                    <a href="<?php echo $domain; ?>/siparis-takibi">
                        <i class="bi bi-box-seam"></i>
                        <span class="d-none d-lg-inline">Sipariş Takibi</span>
                    </a>
                    <a href="<?php echo $domain; ?>/banka">
                        <i class="bi bi-credit-card-2-front"></i>
                        <span class="d-none d-lg-inline">Ödeme</span>
                    </a>
                    <a href="<?php echo $domain; ?>/sepet" class="position-relative">
                        <i class="bi bi-basket2"></i>
                        <span class="d-none d-lg-inline">Sepetim</span>
                        <?php if(isset($_SESSION['sepet']) && count($_SESSION['sepet']) > 0): ?>
                        <div class="cart-badge">
                            <?php 
                            $sepet_urun_adedi = 0;
                            foreach($_SESSION['sepet'] as $item) {
                                $sepet_urun_adedi += $item['adet'];
                            }
                            echo $sepet_urun_adedi;
                            ?>
                        </div>
                        <?php endif; ?>
                    </a>
                </div>
            </div>
        </div>
    </header>

    <!-- Navigation -->
    <nav class="main-nav">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-10">
                    <div class="d-flex align-items-center justify-content-between w-100">
                        <div class="d-flex align-items-center">
                            <button class="navbar-toggler d-lg-none" type="button">
                                <i class="fas fa-bars"></i>
                            </button>
                        </div>
                        <a href="tel:<?php echo preg_replace('/[^0-9]/', '', $ayarlar['telefon']); ?>" class="mobile-phone-link d-lg-none text-decoration-none">
                            <i class="fas fa-phone-alt me-1"></i>
                            <span><?php echo $ayarlar['telefon']; ?></span>
                        </a>
                    </div>
                    <ul class="nav d-none d-lg-flex">
                        <?php foreach ($kategoriler as $kategori): 
                            $has_children = !empty($alt_kategoriler[$kategori['kategori_id']]);
                        ?>
                        <li class="nav-item <?php echo $has_children ? 'dropdown' : ''; ?>">
                            <a class="nav-link <?php echo $has_children ? 'dropdown-toggle' : ''; ?>" href="/kategori/<?php echo seo_url($kategori['kategori_adi']); ?>" <?php echo $has_children ? 'data-bs-toggle="dropdown"' : ''; ?>>
                                <?php if (!empty($kategori['icon'])): ?>
                                    <i class="bi <?php echo htmlspecialchars($kategori['icon']); ?> me-2"></i>
                                <?php endif; ?>
                                <?php echo htmlspecialchars($kategori['kategori_adi']); ?>
                            </a>
                            <?php if ($has_children): ?>
                            <ul class="dropdown-menu">
                              
                                <?php foreach ($alt_kategoriler[$kategori['kategori_id']] as $alt_kategori): ?>
                                <li><a class="dropdown-item" href="/kategori/<?php echo seo_url($alt_kategori['kategori_adi']); ?>"><?php echo htmlspecialchars($alt_kategori['kategori_adi']); ?></a></li>
                                <?php endforeach; ?>
								  <li><a class="dropdown-item fw-bold" href="/kategori/<?php echo seo_url($kategori['kategori_adi']); ?>">Tüm Ürünleri İncele</a></li>
								
                            </ul>
                            <?php endif; ?>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="col-md-2 text-end">
                    <div class="call-us d-none d-lg-flex">
                        <i class="fas fa-phone-alt me-2"></i>
                        <?php echo $ayarlar['telefon']; ?>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <!-- Mobile Menu -->
    <div class="mobile-menu">
        <div class="mobile-menu-header">
            <h5>En Güzel Çiçekler</h5>
            <button class="mobile-menu-close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <ul class="mobile-nav">
    <?php foreach ($kategoriler as $kategori): 
        $has_children = !empty($alt_kategoriler[$kategori['kategori_id']]);
    ?>
    <li class="mobile-nav-item <?php echo $has_children ? 'has-submenu' : ''; ?>">
        <a href="/kategori/<?php echo seo_url($kategori['kategori_adi']); ?>" class="mobile-nav-link">
            <span>
                <?php if (!empty($kategori['icon'])): ?>
                    <i class="<?php echo htmlspecialchars($kategori['icon']); ?> me-2"></i>
                <?php endif; ?>
                <?php echo htmlspecialchars($kategori['kategori_adi']); ?>
            </span>
            <?php if ($has_children): ?>
                <i class="fas fa-chevron-down submenu-toggle"></i>
            <?php endif; ?>
        </a>
        <?php if ($has_children): ?>
        <ul class="mobile-submenu">
                    <li><a class="fw-bold" href="/kategori/<?php echo seo_url($kategori['kategori_adi']); ?>">Tüm <?php echo htmlspecialchars($kategori['kategori_adi']); ?></a></li>
                    <?php foreach ($alt_kategoriler[$kategori['kategori_id']] as $alt_kategori): ?>
                    <li><a href="/kategori/<?php echo seo_url($alt_kategori['kategori_adi']); ?>"><?php echo htmlspecialchars($alt_kategori['kategori_adi']); ?></a></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
        <div class="mobile-menu-footer">
            <div class="mobile-contact">
                <i class="fas fa-phone-alt me-2"></i>
                <?php echo $ayarlar['telefon']; ?>
            </div>
        </div>
    </div>

    <!-- Mobil Alt Menü -->
<style>
.mobile-bottom-menu {
    display: none;
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    background: #fff;
    padding: 8px 0;
    box-shadow: 0 -1px 6px rgba(0,0,0,0.08);
    z-index: 1000;
}

.mobile-bottom-menu .menu-items {
    display: flex;
    justify-content: space-around;
    align-items: center;
    list-style: none;
    margin: 0;
    padding: 0;
}

.mobile-bottom-menu .menu-item {
    text-align: center;
    flex: 1;
}

.mobile-bottom-menu .menu-link {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-decoration: none;
    color: #666;
    font-size: 10px;
    padding: 3px;
    transition: all 0.3s ease;
}

.mobile-bottom-menu .menu-link:active {
    transform: scale(0.95);
}

.mobile-bottom-menu .menu-icon {
    font-size: 18px;
    margin-bottom: 2px;
}

/* Mobil cihazlarda göster */
@media (max-width: 768px) {
    .mobile-bottom-menu {
        display: block;
    }
    
    /* Sayfa içeriğine bottom padding ekle */
    body {
        padding-bottom: 50px;
    }
}

.navbar-toggler {
    background: none;
    border: none;
    color: white;
    font-size: 1.5rem;
    padding: 0;
    margin-right: 15px;
}

.mobile-phone-link {
    color: white;
    font-size: 0.9rem;
    display: flex;
    align-items: center;
    padding: 5px 10px;
    border-radius: 20px;
    background: rgba(255,255,255,0.1);
    transition: all 0.3s ease;
}

.mobile-phone-link:hover {
    background: rgba(255,255,255,0.2);
    color: white;
}

.mobile-phone-link i {
    font-size: 1rem;
}

.mobile-phone-link span {
    margin-left: 5px;
}

@media (max-width: 576px) {
    .mobile-phone-link span {
        font-size: 0.8rem;
    }
}

.mobile-cart-badge {
    position: absolute;
    top: -5px;
    right: 50%;
    transform: translateX(8px);
    background: var(--primary-purple);
    color: white;
    font-size: 10px;
    padding: 2px 6px;
    border-radius: 10px;
    min-width: 18px;
    height: 18px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.menu-link.position-relative {
    padding-top: 3px;
}
</style>

<div class="mobile-bottom-menu">
    <ul class="menu-items">
        <li class="menu-item">
            <a href="<?php echo $domain; ?>" class="menu-link">
                <i class="bi bi-house menu-icon"></i>
                <span>Anasayfa</span>
            </a>
        </li>
        <li class="menu-item">
            <a href="<?php echo $domain; ?>/sepet" class="menu-link position-relative">
                <i class="bi bi-basket2 menu-icon"></i>
                <?php if(isset($_SESSION['sepet']) && count($_SESSION['sepet']) > 0): ?>
                    <span class="mobile-cart-badge"><?php echo $sepet_urun_adedi; ?></span>
                <?php endif; ?>
                <span>Sepetim</span> 
            </a>
        </li>
        <li class="menu-item">
            <a href="https://wa.me/<?php echo preg_replace('/[^0-9]/', '', $ayarlar['whatsapp']); ?>" class="menu-link" target="_blank">
                <i class="bi bi-whatsapp menu-icon" style="color: #25D366;"></i>
                <span>Whatsapp</span>
            </a>
        </li>
        <li class="menu-item">
            <a href="tel:<?php echo preg_replace('/[^0-9]/', '', $ayarlar['telefon']); ?>" class="menu-link">
                <i class="bi bi-telephone menu-icon"></i>
                <span>Telefon</span>
            </a>
        </li>
        <li class="menu-item">
            <a href="javascript:void(0)" onclick="toggleHeaderLoginModal()" class="menu-link">
                <i class="bi bi-person menu-icon"></i>
                <span>Hesabım</span>
            </a>
        </li>
    </ul>
</div>

<div class="login-modal" id="headerLoginModal">
    <div class="login-modal-content">
        <div class="login-modal-header">
            <?php if(isset($_SESSION['musteri_adsoyad'])): ?>
                <h5>Hoş Geldiniz</h5>
            <?php else: ?>
                <h5>Üyelik</h5>
            <?php endif; ?>
            <button type="button" class="close-modal" onclick="toggleHeaderLoginModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="login-modal-body">
            <?php if(isset($_SESSION['musteri_adsoyad'])): ?>
                <a href="<?php echo $domain; ?>/hesabim" class="btn btn-primary-purple w-100 mb-2">
                    <i class="bi bi-person me-2"></i>Hesabım
                </a>
                <a href="<?php echo $domain; ?>/siparislerim" class="btn btn-outline-primary-purple w-100 mb-2">
                    <i class="bi bi-box-seam me-2"></i>Siparişlerim
                </a>
                <a href="<?php echo $domain; ?>/cikis" class="btn btn-outline-danger w-100">
                    <i class="bi bi-box-arrow-right me-2"></i>Çıkış
                </a>
            <?php else: ?>
                <a href="<?php echo $domain; ?>/uye-giris" class="btn btn-primary-purple w-100 mb-2">
                    <i class="bi bi-box-arrow-in-right me-2"></i>Giriş Yap
                </a>
                <a href="<?php echo $domain; ?>/uye-ol" class="btn btn-outline-primary-purple w-100">
                    <i class="bi bi-person-plus me-2"></i>Üye Ol
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.login-modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.5);
    z-index: 1050;
}

.login-modal-content {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    background: white;
    padding: 20px;
    border-radius: 8px;
    width: 280px;
    max-width: 320px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
}

.login-modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 12px;
    border-bottom: 1px solid #eee;
    text-align: center;
    position: relative;
}

.login-modal-header h5 {
    margin: 0;
    font-size: 1.1rem;
    font-weight: 600;
    color: var(--primary-purple);
    width: 100%;
    text-align: center;
}

.close-modal {
    background: none;
    border: none;
    font-size: 1.2rem;
    cursor: pointer;
    padding: 5px;
    color: #666;
    transition: all 0.3s ease;
    position: absolute;
    right: 0;
}

.close-modal:hover {
    color: var(--primary-purple);
    transform: scale(1.1);
}

.login-modal-body .btn {
    padding: 10px;
    font-size: 0.9rem;
    transition: all 0.3s ease;
}

.login-modal-body .btn:hover {
    transform: translateY(-2px);
}

.login-modal-body .btn-primary-purple {
    background: var(--primary-purple);
    border-color: var(--primary-purple);
    color: white;
}

.login-modal-body .btn-primary-purple:hover {
    background: var(--primary-purple);
    border-color: var(--primary-purple);
    color: white;
    opacity: 0.9;
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.login-modal-body .btn-outline-primary-purple {
    color: var(--primary-purple);
    border-color: var(--primary-purple);
    background: transparent;
}

.login-modal-body .btn-outline-primary-purple:hover {
    background: var(--primary-purple);
    color: white;
    transform: translateY(-2px);
}

.account-link {
    cursor: pointer;
}

.btn-outline-danger {
    color: #dc3545;
    border-color: #dc3545;
    background: transparent;
}

.btn-outline-danger:hover {
    background: #dc3545;
    color: white;
    transform: translateY(-2px);
}

hr {
    border-color: #eee;
    margin: 15px 0;
}
</style>

<script>
function toggleHeaderLoginModal() {
    <?php if(!isset($_SESSION['musteri_adsoyad'])): ?>
    const modal = document.getElementById('headerLoginModal');
    if(modal.style.display === 'block') {
        modal.style.display = 'none';
        document.body.style.overflow = 'auto';
    } else {
        modal.style.display = 'block';
        document.body.style.overflow = 'hidden';
    }
    <?php else: ?>
    window.location.href = '<?php echo $domain; ?>/hesabim';
    <?php endif; ?>
}

document.addEventListener('DOMContentLoaded', function() {
    // Header'daki hesabım linki için
    const hesabimLink = document.querySelector('.header-icons a:first-child');
    hesabimLink.addEventListener('click', function(e) {
        <?php if(!isset($_SESSION['musteri_adsoyad'])): ?>
        e.preventDefault();
        toggleHeaderLoginModal();
        <?php endif; ?>
    });
});

// Modal dışına tıklandığında kapatma
document.addEventListener('click', function(event) {
    const modal = document.getElementById('headerLoginModal');
    if (event.target === modal) {
        toggleHeaderLoginModal();
    }
});
</script>