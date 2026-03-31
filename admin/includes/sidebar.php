<?php
$current_page = basename($_SERVER['PHP_SELF']);

// Logo bilgisini ayarlar tablosundan çekiyoruz
$logo_query = $db->query("SELECT firma_logo FROM ayarlar WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
$site_logo = $logo_query['firma_logo'];
?>
<style>
.sidebar-header {
    padding: 15px;
    text-align: center;
}

.sidebar-logo {
    max-width: 150px;
    height: auto;
    filter: brightness(0) invert(1); /* Logo rengini beyaza çevirir */
    margin-bottom: 10px;
}

.quick-actions {
    display: flex;
    justify-content: center;
    gap: 15px;
    margin-top: 10px;
    padding-top: 10px;
    border-top: 1px solid rgba(255,255,255,0.1);
}

.quick-actions a {
    color: rgba(255,255,255,0.7);
    font-size: 18px;
    transition: color 0.3s ease;
}

.quick-actions a:hover {
    color: #fff;
}
</style>
<nav class="sidebar">
            <div class="sidebar-header">
                <img src="../uploads/<?php echo htmlspecialchars($site_logo); ?>" alt="Site Logo" class="sidebar-logo">
                <div class="quick-actions">
                    <a href="genel-ayarlar.php" title="Ayarlar"><i class="bi bi-gear"></i></a>
                    <a href="iletisim-merkezi.php" title="Mesajlar"><i class="bi bi-envelope"></i></a>
                    <a href="cikis.php" title="Çıkış Yap"><i class="bi bi-box-arrow-right"></i></a>
                </div>
            </div>
            <ul class="nav-list">
                <li class="nav-item <?php echo $current_page == 'index.php' ? 'active' : ''; ?>">
                    <a href="index.php">
                        <i class="bi bi-house-door"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'urunler.php' ? 'active' : ''; ?>">
                    <a href="urunler.php">
                        <i class="bi bi-flower1"></i>
                        <span>Ürünler</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'ek-urunler.php' ? 'active' : ''; ?>">
                    <a href="ek-urunler.php">
                        <i class="bi bi-plus-circle"></i>
                        <span>Ek Ürünler</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'kategoriler.php' ? 'active' : ''; ?>">
                    <a href="kategoriler.php">
                        <i class="bi bi-grid"></i>
                        <span>Kategoriler</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'siparisler.php' ? 'active' : ''; ?>">
                    <a href="siparisler.php">
                        <i class="bi bi-cart"></i>
                        <span>Siparişler</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'musteriler.php' ? 'active' : ''; ?>">
                    <a href="musteriler.php">
                        <i class="bi bi-person"></i>
                        <span>Müşteriler</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'gonderim-ucreti.php' ? 'active' : ''; ?>">
                    <a href="gonderim-ucreti.php">
                        <i class="bi bi-truck"></i>
                        <span>Gönderim Ücreti</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'hazir-notlar.php' ? 'active' : ''; ?>">
                    <a href="hazir-notlar.php">
                        <i class="bi bi-file"></i>
                        <span>Hazır Kart Notları</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'odeme-bildirimleri.php' ? 'active' : ''; ?>">
                    <a href="odeme-bildirimleri.php">
                        <i class="bi bi-credit-card"></i>
                        <span>Ödeme Bildirimleri</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'raporlar.php' ? 'active' : ''; ?>">
                    <a href="raporlar.php">
                        <i class="bi bi-bar-chart"></i>
                        <span>Raporlar</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'indirim-kuponlari.php' ? 'active' : ''; ?>">
                    <a href="indirim-kuponlari.php">
                        <i class="bi bi-tag"></i>
                        <span>İndirim Kuponları</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'bilgi-sayfalari.php' ? 'active' : ''; ?>">
                    <a href="bilgi-sayfalari.php">
                        <i class="bi bi-file-text"></i>
                        <span>Bilgi Sayfaları</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'sss.php' ? 'active' : ''; ?>">
                    <a href="sss.php">
                        <i class="bi bi-question-circle"></i>
                        <span>SSS</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'slider.php' ? 'active' : ''; ?>">
                    <a href="slider.php">
                        <i class="bi bi-images"></i>
                        <span>Slider Alanı</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'iletisim-merkezi.php' ? 'active' : ''; ?>">
                    <a href="iletisim-merkezi.php">
                        <i class="bi bi-headset"></i>
                        <span>İletişim Merkezi</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'kuryeler.php' ? 'active' : ''; ?>">
                    <a href="kuryeler.php">
                        <i class="bi bi-truck"></i>
                        <span>Kurye Yönetimi</span>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page == 'admin-yonetimi.php' ? 'active' : ''; ?>">
                    <a href="admin-yonetimi.php">
                        <i class="bi bi-person-badge"></i>
                        <span>Admin Yönetimi</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#" class="submenu-toggle">
                        <i class="bi bi-file-earmark-code"></i>
                        <span>XML</span>
                        <i class="bi bi-chevron-down submenu-arrow"></i>
                    </a>
                    <ul class="submenu">
                        <li>
                            <a href="xml-export.php">
                                <i class="bi bi-circle"></i>
                                <span>XML Export</span>
                            </a>
                        </li>
                        <li>
                            <a href="xml-import.php">
                                <i class="bi bi-circle"></i>
                                <span>XML Import</span>
                            </a>
                        </li>
                    </ul>
                </li>
                <li class="nav-item">
                    <a href="#" class="submenu-toggle">
                        <i class="bi bi-gear"></i>
                        <span>Ayarlar</span>
                        <i class="bi bi-chevron-down submenu-arrow"></i>
                    </a>
                    <ul class="submenu">
                        <li>
                            <a href="genel-ayarlar.php">
                                <i class="bi bi-circle"></i>
                                <span>Genel Ayarlar</span>
                            </a>
                        </li>
                        <li>
                            <a href="odeme-ayarlari.php">
                                <i class="bi bi-circle"></i>
                                <span>Ödeme Ayarları</span>
                            </a>
                        </li>
                    </ul>
                </li>
                <li class="nav-item">
                    <a href="cikis.php">
                        <i class="bi bi-box-arrow-right"></i>
                        <span>Sistemden Çıkış</span>
                    </a>
                </li>
            </ul>
        </nav>