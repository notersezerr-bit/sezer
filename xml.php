<?php
require_once 'admin/includes/db.php';

// Token kontrolü
if (!isset($_GET['token'])) {
    header('HTTP/1.0 403 Forbidden');
    exit('Erişim engellendi.');
}

$token = htmlspecialchars($_GET['token']);

// XML link bilgilerini al
$stmt = $db->prepare("SELECT * FROM xml_linkler WHERE token = ? AND durum = 1");
$stmt->execute([$token]);
$xml_link = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$xml_link) {
    header('HTTP/1.0 403 Forbidden');
    exit('Geçersiz token.');
}

// XML başlık
header('Content-Type: application/xml; charset=utf-8');

// XML oluştur
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urunler>' . "\n";

// SQL sorgusu oluştur
$sql = "SELECT u.*, GROUP_CONCAT(k.kategori_adi SEPARATOR ', ') as kategoriler 
        FROM urunler u 
        LEFT JOIN urun_kategoriler uk ON u.urun_id = uk.urun_id 
        LEFT JOIN kategoriler k ON uk.kategori_id = k.kategori_id 
        WHERE u.durum = 1";

$params = [];

// Kategori filtresi
$kategori_ids = [];
$stmt = $db->prepare("SELECT kategori_id FROM xml_link_kategoriler WHERE xml_link_id = ?");
$stmt->execute([$xml_link['id']]);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $kategori_ids[] = $row['kategori_id'];
}

if (!empty($kategori_ids)) {
    $placeholders = str_repeat('?,', count($kategori_ids) - 1) . '?';
    $sql .= " AND uk.kategori_id IN ($placeholders)";
    $params = array_merge($params, $kategori_ids);
}

// Stok durumu filtresi
if ($xml_link['stok_durumu'] !== 'tumu') {
    if ($xml_link['stok_durumu'] === 'var') {
        $sql .= " AND u.stok_miktari > 0";
    } else {
        $sql .= " AND u.stok_miktari = 0";
    }
}

$sql .= " GROUP BY u.urun_id";

// Sorguyu çalıştır
$stmt = $db->prepare($sql);
$stmt->execute($params);

// Ürünleri XML'e ekle
while ($urun = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "\t<urun>\n";
    echo "\t\t<id>" . htmlspecialchars($urun['urun_id']) . "</id>\n";
    echo "\t\t<kod>" . htmlspecialchars($urun['urun_kodu']) . "</kod>\n";
    echo "\t\t<ad>" . htmlspecialchars($urun['urun_adi']) . "</ad>\n";
    echo "\t\t<fiyat>" . number_format($urun['fiyat'], 2, '.', '') . "</fiyat>\n";
    
    if ($urun['indirimli_fiyat']) {
        echo "\t\t<indirimli_fiyat>" . number_format($urun['indirimli_fiyat'], 2, '.', '') . "</indirimli_fiyat>\n";
    }
    
    echo "\t\t<stok_miktari>" . htmlspecialchars($urun['stok_miktari']) . "</stok_miktari>\n";
    echo "\t\t<stok_durumu>" . ($urun['stok_miktari'] > 0 ? 'Stokta Var' : 'Stokta Yok') . "</stok_durumu>\n";
    
    if ($urun['kategoriler']) {
        echo "\t\t<kategoriler>" . htmlspecialchars($urun['kategoriler']) . "</kategoriler>\n";
    }
    
    if ($urun['aciklama']) {
        echo "\t\t<aciklama><![CDATA[" . $urun['aciklama'] . "]]></aciklama>\n";
    }
    
    if ($urun['resim_url']) {
        echo "\t\t<resim>" . $domain . '/' . htmlspecialchars($urun['resim_url']) . "</resim>\n";
    }
    
    echo "\t</urun>\n";
}

echo '</urunler>'; 