<?php
include 'includes/config.php';
require_once 'includes/class.google.php';

if (!isset($_GET['code'])) {
    header('Location: uye-giris');
    exit;
}

$googleLogin = new GoogleLogin($db);
$result = $googleLogin->handleCallback($_GET['code']);

if ($result['durum'] === 'basarili') {
    header('Location: ' . $result['yonlendir']);
} else {
    $_SESSION['error'] = $result['mesaj'];
    header('Location: uye-giris');
}
exit; 