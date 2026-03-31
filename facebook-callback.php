<?php
include 'includes/config.php';
require_once 'includes/class.facebook.php';

try {
    $facebookLogin = new FacebookLogin($db);
    $userData = $facebookLogin->handleCallback();
    
    if ($userData) {
        // Oturum değişkenlerini ayarla
        $_SESSION['musteri_id'] = $userData['musteri_id'];
        $_SESSION['musteri_email'] = $userData['email'];
        $_SESSION['musteri_adsoyad'] = $userData['ad_soyad'];
        
        // Son giriş tarihini güncelle
        $guncelle = $db->prepare("UPDATE musteriler SET son_giris_tarihi = NOW() WHERE musteri_id = ?");
        $guncelle->execute([$userData['musteri_id']]);
        
        // Yönlendirme yap
        if (isset($_SESSION['sepet']) && count($_SESSION['sepet']) > 0) {
            header("Location: sepet");
        } else {
            header("Location: hesabim");
        }
        exit;
    }
    
} catch (Exception $e) {
    $_SESSION['hata'] = $e->getMessage();
    header("Location: uye-giris");
    exit;
} 