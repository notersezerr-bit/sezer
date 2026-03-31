<?php
// Kullanıcı IP'sini al
$ipAddress = $_SERVER['REMOTE_ADDR'];

// Eğer warning.php sayfasındaysak kontrolü atla
$currentPage = basename($_SERVER['PHP_SELF']);
if ($currentPage === 'warning.php') {
    return;
}

// Banlı IP dosyasını oku
$bannedIpsFile = __DIR__ . '/banned_ips.txt';
$bannedIps = file_exists($bannedIpsFile) ? file($bannedIpsFile, FILE_IGNORE_NEW_LINES) : [];

// Eğer IP banlıysa, warning sayfasına yönlendir
if (in_array($ipAddress, $bannedIps)) {
    header("Location: /warning");
    exit;
}
