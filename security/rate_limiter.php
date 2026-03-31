<?php

// Kullanıcı IP'si
$ipAddress = $_SERVER['REMOTE_ADDR'];
$time = time();
$rateLimitLog = __DIR__ . '/rate_limit_log.txt'; // İstek kayıtlarını tutacağımız dosya
$bannedIpsFile = __DIR__ . '/banned_ips.txt';

// Dakikada izin verilen maksimum istek sayısı
// Normal kullanıcı: Sayfa gezinme (15-20) + AJAX istekleri (10-15) + Otomatik yenilenen içerikler (5-10)
$maxRequestsPerMinute = $ayarlar['rate_limit'];

// Eski logları oku
$logs = [];
if (file_exists($rateLimitLog)) {
    $fileContent = file_get_contents($rateLimitLog);
    if (!empty($fileContent)) {
        $logs = json_decode($fileContent, true) ?: [];
    }
}

// Mevcut IP için istek sayısını kontrol et
$clientIP = $_SERVER['REMOTE_ADDR'];
$currentTime = time();

// Son bir dakika içindeki istekleri temizle
foreach ($logs as $ip => $data) {
    if ($currentTime - $data['timestamp'] > 60) {
        unset($logs[$ip]);
    }
}

// Mevcut IP için istek sayısını güncelle
if (!isset($logs[$clientIP])) {
    $logs[$clientIP] = [
        'count' => 1,
        'timestamp' => $currentTime
    ];
} else {
    // Son istekten bu yana 1 dakika geçtiyse sayacı sıfırla
    if ($currentTime - $logs[$clientIP]['timestamp'] > 60) {
        $logs[$clientIP] = [
            'count' => 1,
            'timestamp' => $currentTime
        ];
    } else {
        $logs[$clientIP]['count']++;
        $logs[$clientIP]['timestamp'] = $currentTime;
    }
}

// Logları kaydet
file_put_contents($rateLimitLog, json_encode($logs));

// İstek limitini aştı mı kontrol et
if (isset($logs[$clientIP]) && $logs[$clientIP]['count'] > $maxRequestsPerMinute) {
    // IP'yi engelle
    $bannedIps = file_exists($bannedIpsFile) ? file($bannedIpsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
    if (!in_array($clientIP, $bannedIps)) {
        file_put_contents($bannedIpsFile, $clientIP . PHP_EOL, FILE_APPEND);
    }
    
    // Hata sayfasına yönlendir
    header('HTTP/1.1 429 Too Many Requests');
    header('Retry-After: 60');
    header("Location: /warning");
    exit;
}
