<?php
date_default_timezone_set('Europe/Istanbul'); // Türkiye saat dilimini ayarla
session_start();

require_once 'admin/includes/db.php';
require_once 'includes/functions.php';

// Site ayarlarını global değişkene atama
$ayarlarQuery = $db->prepare("SELECT * FROM ayarlar WHERE id = ?");
$ayarlarQuery->execute([1]);
$ayarlar = $ayarlarQuery->fetch(PDO::FETCH_ASSOC);

// IP kontrolü
// Log kontrolü rate_limit_log.txt dosyasında yapılıyor.
// Ban listesi banned_ips.txt dosyasında yapılıyor.
// Ban kaldırma işlemi için banned_ips.txt dosyasından ip adresi kaldırabilirsiniz. Log kontrolü rate_limit_log.txt dosyasından ip adresi kaldırabilirsiniz.
// İstek sayısı dakikada seçilen sayıdan fazla ise warning.php sayfasına yönlendiriliyor.
if ($ayarlar['guvenlik_modu'] == 1) {
    require_once 'security/ban_list.php';
    require_once 'security/rate_limiter.php';
}

// Bakım modu kontrolü
$current_page = basename($_SERVER['PHP_SELF']);
if ($current_page != 'bakim.php' && $current_page != 'admin') {
    $bakim = bakim_kontrol();
    if ($bakim) {
        header('Location: bakim.php');
        exit;
    }
}
?>