<?php

// Gemini API ile açıklama oluşturma fonksiyonu
function generateProductDescription($product_title) {
    $api_key = ""; // API anahtarınız
    $api_url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key=" . $api_key;

    $data = [
        "contents" => [
            [
                "parts" => [
                    [
                        "text" => "Aşağıdaki çiçek ürünü için SEO dostu, etkileyici bir Türkçe paragraflı boşluklu, en altlara etiketler koyarak ve harilka bir ürün açıklaması yaz, vurgulama yapma: '$product_title'"
                    ]
                ]
            ]
        ]
    ];

    // cURL kullanarak istek gönder
    $ch = curl_init($api_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_SSL_VERIFYPEER => false // Geliştirme ortamında SSL doğrulamasını devre dışı bırak
    ]);

    $response = curl_exec($ch);
    
    if (curl_errno($ch)) {
        throw new Exception('Curl error: ' . curl_error($ch));
    }
    
    curl_close($ch);
    
    $result = json_decode($response, true);
    
    if (isset($result['error'])) {
        throw new Exception('API error: ' . json_encode($result['error']));
    }

    // API yanıtından metni çıkar
    $generated_text = $result['candidates'][0]['content']['parts'][0]['text'] ?? null;
    
    if (!$generated_text) {
        throw new Exception('No text generated from API');
    }

    return $generated_text;
}

?>