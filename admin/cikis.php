<?php
session_start();

// Tüm session değişkenlerini temizle
$_SESSION = array();

// Session'ı sonlandır
session_destroy();

// Çerezi sil
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time()-3600, '/');
}

// Login sayfasına yönlendir
header("Location: giris.php");
exit;
?>
