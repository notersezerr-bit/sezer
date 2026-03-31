<?php
session_start();
require_once 'includes/db.php';

// Oturum kontrolü
if (!isset($_SESSION['admin_id'])) {
    header("Location: giris.php");
    exit;
}

// CSRF token kontrolü
if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || 
    $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    header("Location: xml-export.php?hata=csrf");
    exit;
}

try {
    // SQL sorgusunu oluştur
    $sql = "SELECT u.*, GROUP_CONCAT(k.kategori_adi) as kategoriler 
            FROM urunler u 
            LEFT JOIN urun_kategoriler uk ON u.urun_id = uk.urun_id 
            LEFT JOIN kategoriler k ON uk.kategori_id = k.kategori_id 
            WHERE 1=1";
    $params = [];

    // Kategori filtresi
    if (!empty($_POST['kategori_id']) && is_array($_POST['kategori_id'])) {
        $kategori_ids = array_filter($_POST['kategori_id']); // Boş değerleri temizle
        if (!empty($kategori_ids)) {
            $placeholders = str_repeat('?,', count($kategori_ids) - 1) . '?';
            $sql .= " AND uk.kategori_id IN ($placeholders)";
            $params = array_merge($params, $kategori_ids);
        }
    }

    // Stok filtresi
    if (!empty($_POST['stok_durumu'])) {
        if ($_POST['stok_durumu'] == 'var') {
            $sql .= " AND u.stok_miktari > 0";
        } elseif ($_POST['stok_durumu'] == 'yok') {
            $sql .= " AND u.stok_miktari = 0";
        }
    }

    $sql .= " GROUP BY u.urun_id ORDER BY u.urun_id DESC";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $urunler = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Log kaydı
    $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
    $stmt = $db->prepare($log_query);
    $stmt->execute([
        'admin_id' => $_SESSION['admin_id'],
        'islem' => 'XML export: ' . count($urunler) . ' ürün',
        'ip' => $_SERVER['REMOTE_ADDR']
    ]);

    // XML oluştur
    $xml = new SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><urunler></urunler>');

    foreach ($urunler as $urun) {
        $urun_xml = $xml->addChild('urun');
        $urun_xml->addChild('urun_kodu', htmlspecialchars($urun['urun_kodu']));
        $urun_xml->addChild('urun_adi', htmlspecialchars($urun['urun_adi']));
        $urun_xml->addChild('fiyat', number_format($urun['fiyat'], 2, '.', ''));
        $urun_xml->addChild('stok', (int)$urun['stok_miktari']);
        
        // Açıklama için CDATA kullan
        $aciklama = $urun_xml->addChild('aciklama');
        $aciklama_cdata = dom_import_simplexml($aciklama);
        $aciklama_cdata->appendChild($aciklama_cdata->ownerDocument->createCDATASection($urun['aciklama']));
        
        $urun_xml->addChild('resim', htmlspecialchars($domain . '/' . $urun['resim_url']));
        
        // Kategoriler için CDATA kullan
        $kategori = $urun_xml->addChild('kategori');
        $kategori_cdata = dom_import_simplexml($kategori);
        $kategori_cdata->appendChild($kategori_cdata->ownerDocument->createCDATASection($urun['kategoriler']));
    }

    // XML'i indir
    header('Content-Type: application/xml; charset=utf-8');
    header('Content-Disposition: attachment; filename="urunler_' . date('Y-m-d_H-i-s') . '.xml"');
    echo $xml->asXML();
    exit;

} catch (Exception $e) {
    header("Location: xml-export.php?hata=" . urlencode($e->getMessage()));
    exit;
} 