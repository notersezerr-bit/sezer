<?php
session_start();
require_once '../includes/db.php';

// Oturum kontrolü
if (!isset($_SESSION['admin_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Yetkisiz erişim']);
    exit;
}

try {
    // Telegram ayarlarını veritabanından al
    $stmt = $db->query("SELECT telegram_bot_token, telegram_chat_id, telegram_durum FROM ayarlar WHERE id = 1");
    $ayarlar = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($ayarlar['telegram_durum'] != 1) {
        echo json_encode(['success' => false, 'message' => 'Telegram bildirimleri aktif değil']);
        exit;
    }

    if (empty($ayarlar['telegram_bot_token']) || empty($ayarlar['telegram_chat_id'])) {
        echo json_encode(['success' => false, 'message' => 'Telegram bot token veya chat ID eksik']);
        exit;
    }

    // Test mesajını hazırla
    $message = "🔔 *Test Bildirimi*\n\n";
    $message .= "Bu bir test mesajıdır. Telegram bildirimleri başarıyla çalışıyor.\n";
    $message .= "📅 Tarih: " . date('d.m.Y H:i:s');

    // Telegram API'ye gönder
    $url = "https://api.telegram.org/bot" . $ayarlar['telegram_bot_token'] . "/sendMessage";
    $data = [
        'chat_id' => $ayarlar['telegram_chat_id'],
        'text' => $message,
        'parse_mode' => 'Markdown'
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode == 200) {
        echo json_encode(['success' => true]);
    } else {
        $response = json_decode($response, true);
        echo json_encode(['success' => false, 'message' => 'Telegram API Hatası: ' . ($response['description'] ?? 'Bilinmeyen hata')]);
    }

} catch(Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Bir hata oluştu: ' . $e->getMessage()]);
}
?> 