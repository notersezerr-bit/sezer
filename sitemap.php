<?php
require_once 'admin/includes/db.php';
require_once 'includes/functions.php';

header("Content-Type: application/xml; charset=utf-8");

// Son güncelleme zamanını kontrol et
$lastmod = date("Y-m-d");

// XML başlangıç
echo '<?xml version="1.0" encoding="UTF-8"?>';
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

// Ana Sayfa
echo '<url>
    <loc>' . htmlspecialchars($domain) . '</loc>
    <lastmod>' . $lastmod . '</lastmod>
    <changefreq>daily</changefreq>
    <priority>1.0</priority>
</url>';

// Statik Sayfalar
$static_pages = array(
    'hakkimizda.php' => 0.8,
    'iletisim.php' => 0.8,
    'uye-giris.php' => 0.6,
    'uye-ol.php' => 0.6,
    'sepet.php' => 0.7,
    'siparis-takibi.php' => 0.6,
    'banka.php' => 0.6
);

foreach ($static_pages as $page => $priority) {
    echo '<url>
        <loc>' . htmlspecialchars($domain . '/' . str_replace('.php', '', $page)) . '</loc>
        <lastmod>' . $lastmod . '</lastmod>
        <changefreq>weekly</changefreq>
        <priority>' . $priority . '</priority>
    </url>';
}

// Kategoriler
$query = $db->query("SELECT * FROM kategoriler WHERE durum = 1");
while ($kategori = $query->fetch(PDO::FETCH_ASSOC)) {
    $kategori_url = seo_url($kategori['kategori_adi']);
    echo '<url>
        <loc>' . htmlspecialchars($domain . '/kategori/' . $kategori_url) . '</loc>
        <lastmod>' . $lastmod . '</lastmod>
        <changefreq>weekly</changefreq>
        <priority>0.8</priority>
    </url>';
}

// Ürünler
$query = $db->query("SELECT * FROM urunler WHERE durum = 1");
while ($urun = $query->fetch(PDO::FETCH_ASSOC)) {
    echo '<url>
        <loc>' . htmlspecialchars($domain . '/urun/' . $urun['urun_kodu'] . '/' . seo_url($urun['urun_adi'])) . '</loc>
        <lastmod>' . $lastmod . '</lastmod>
        <changefreq>weekly</changefreq>
        <priority>0.9</priority>
    </url>';
}

// Sayfalar (bilgi_sayfalari tablosundan)
$query = $db->query("SELECT * FROM bilgi_sayfalari WHERE durum = 'aktif'");
while ($sayfa = $query->fetch(PDO::FETCH_ASSOC)) {
    echo '<url>
        <loc>' . htmlspecialchars($domain . '/sayfa/' . $sayfa['url_key']) . '</loc>
        <lastmod>' . $lastmod . '</lastmod>
        <changefreq>monthly</changefreq>
        <priority>0.7</priority>
    </url>';
}

// XML bitiş
echo '</urlset>'; 