<?php
function seo_url($string) {
    $find = array('Ç', 'Ş', 'Ğ', 'Ü', 'İ', 'Ö', 'ç', 'ş', 'ğ', 'ü', 'ö', 'ı', '+', '#');
    $replace = array('c', 's', 'g', 'u', 'i', 'o', 'c', 's', 'g', 'u', 'o', 'i', 'plus', 'sharp');
    $string = strtolower(str_replace($find, $replace, $string));
    $string = preg_replace("@[^A-Za-z0-9\-_\.\+]@i", ' ', $string);
    $string = trim(preg_replace('/\s+/', ' ', $string));
    $string = str_replace(' ', '-', $string);
    return $string;
}

/**
 * Quill editör içeriğini güvenli bir şekilde temizler ve gösterir
 * @param string $content Temizlenecek içerik
 * @return string Temizlenmiş içerik
 */
function guvenli_icerik($content) {
    // İzin verilen HTML etiketleri
    $izinli_etiketler = array(
        'p', 'br', 'strong', 'em', 'u', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'ul', 'ol', 'li', 'blockquote', 'a', 'img', 'span', 'div',
        'table', 'thead', 'tbody', 'tr', 'td', 'th'
    );

    // İzin verilen özellikler
    $izinli_ozellikler = array(
        'src', 'href', 'class', 'style', 'target', 'rel', 'alt', 'title'
    );

    // HTML içeriğini ayrıştır
    $dom = new DOMDocument();
    libxml_use_internal_errors(true); // HTML5 etiketleri için hata gösterimini engelle
    $dom->loadHTML(mb_convert_encoding($content, 'HTML-ENTITIES', 'UTF-8'), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    // Tüm etiketleri dolaş
    $xpath = new DOMXPath($dom);
    $nodes = $xpath->query('//*');

    foreach ($nodes as $node) {
        // İzin verilmeyen etiketleri kaldır
        if (!in_array($node->nodeName, $izinli_etiketler)) {
            $node->parentNode->removeChild($node);
            continue;
        }

        // Özellikleri kontrol et
        if ($node->hasAttributes()) {
            foreach ($node->attributes as $attr) {
                if (!in_array($attr->nodeName, $izinli_ozellikler)) {
                    $node->removeAttribute($attr->nodeName);
                }
            }
        }

        // Link güvenliği
        if ($node->nodeName === 'a') {
            $node->setAttribute('rel', 'noopener noreferrer');
            $node->setAttribute('target', '_blank');
        }

        // Resim güvenliği
        if ($node->nodeName === 'img') {
            if (!$node->hasAttribute('alt')) {
                $node->setAttribute('alt', 'Resim');
            }
        }
    }

    // Temizlenmiş HTML'i döndür
    $temiz_html = $dom->saveHTML();
    return trim($temiz_html);
}

/**
 * Bakım modu kontrolü yapar
 * @return bool|array false veya bakım bilgileri
 */
function bakim_kontrol() {
    global $db;
    date_default_timezone_set('Europe/Istanbul'); // Türkiye saat dilimini ayarla
    
    $query = $db->query("SELECT bakim_modu, bakim_icerik, bakim_baslangic, bakim_bitis FROM ayarlar WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    
    if ($query['bakim_modu'] == 1) {
        $simdi = new DateTime();
        $baslangic = new DateTime($query['bakim_baslangic']);
        $bitis = new DateTime($query['bakim_bitis']);
        
        if ($simdi >= $baslangic && ($bitis == null || $simdi <= $bitis)) {
            return [
                'icerik' => htmlspecialchars($query['bakim_icerik']),
                'baslangic' => $baslangic->format('d.m.Y H:i'),
                'bitis' => $bitis ? $bitis->format('d.m.Y H:i') : null
            ];
        }
    }
    
    return false;
}

function postValue($key, $default = '') {
    return isset($_POST[$key]) ? htmlspecialchars($_POST[$key]) : $default;
}

function sendTelegramMessage($orderId, $customerName, $orderTotal) {
    global $db;
    
    // Telegram ayarlarını veritabanından al
    $query = $db->query("SELECT telegram_bot_token, telegram_chat_id, telegram_durum FROM ayarlar WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    
    // Telegram bildirimi kapalıysa veya gerekli bilgiler eksikse işlemi sonlandır
    if ($query['telegram_durum'] != 1 || empty($query['telegram_bot_token']) || empty($query['telegram_chat_id'])) {
        return false;
    }

    try {
        $botToken = $query['telegram_bot_token'];
        $chatId = $query['telegram_chat_id'];
        
        // Mesaj içeriği
        $message = "📦 <b>Yeni Sipariş Geldi!</b>\n\n"
                 . "🆔 Sipariş No: #$orderId\n"
                 . "👤 Müşteri: $customerName\n"
                 . "💰 Tutar: $orderTotal TL\n"
                 . "🕒 Zaman: " . date("d-m-Y H:i");

        // Telegram API URL
        $url = "https://api.telegram.org/bot$botToken/sendMessage";

        // Gönderilecek veri
        $data = [
            'chat_id' => $chatId,
            'text' => $message,
            'parse_mode' => 'HTML'
        ];

        // cURL isteği başlat
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        // İstek gönder ve cevabı al
        $response = curl_exec($ch);
        
        if (curl_errno($ch)) {
            throw new Exception('Telegram API Hatası: ' . curl_error($ch));
        }
        
        curl_close($ch);
        
        $responseData = json_decode($response, true);
        
        if (!$responseData['ok']) {
            throw new Exception('Telegram Mesaj Gönderilemedi: ' . ($responseData['description'] ?? 'Bilinmeyen Hata'));
        }

        return true;

    } catch (Exception $e) {
        error_log("Telegram Bildirim Hatası: " . $e->getMessage());
        return false;
    }
}