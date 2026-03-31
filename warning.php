<?php
require_once 'admin/includes/db.php';
require_once 'includes/functions.php';

// IP kontrolü
$ipAddress = $_SERVER['REMOTE_ADDR'];
$bannedIpsFile = __DIR__ . '/security/banned_ips.txt';
$bannedIps = file_exists($bannedIpsFile) ? file($bannedIpsFile, FILE_IGNORE_NEW_LINES) : [];

// Eğer IP banlı değilse ana sayfaya yönlendir
if (!in_array($ipAddress, $bannedIps)) {
    header("Location: /");
    exit;
}

// İletişim bilgilerini veritabanından çek
$stmt = $db->prepare("SELECT * FROM ayarlar WHERE id = ?");
$stmt->execute([1]);
$ayarlar = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Erişim Engellendi</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #e4e8eb 100%);
            min-height: 100vh;
        }

        .warning-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .warning-box {
            background: white;
            padding: 50px;
            border-radius: 24px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.08);
            text-align: center;
            max-width: 600px;
            width: 100%;
            animation: slideIn 0.5s ease-out;
            border: 1px solid rgba(0,0,0,0.05);
        }

        @keyframes slideIn {
            from {
                transform: translateY(20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .warning-icon {
            font-size: 72px;
            background: linear-gradient(135deg,rgb(171, 75, 255) 0%,rgb(63, 14, 84) 100%);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 30px;
            animation: pulse 2s infinite;
            filter: drop-shadow(0 2px 8px rgba(255,75,75,0.3));
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }

        .warning-title {
            color: #1a1a1a;
            font-size: 32px;
            margin-bottom: 20px;
            font-weight: 700;
            letter-spacing: -0.5px;
        }

        .warning-text {
            color: #666;
            font-size: 17px;
            line-height: 1.8;
            margin-bottom: 35px;
            padding: 0 20px;
            font-weight: 400;
        }

        .contact-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin: 30px 0;
            text-align: left;
            padding: 0 20px;
        }

        .contact-item {
            display: flex;
            align-items: center;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 16px;
            transition: all 0.3s ease;
            border: 1px solid rgba(0,0,0,0.03);
        }

        .contact-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.08);
            background: #fff;
        }

        .contact-item i {
            font-size: 24px;
            background: linear-gradient(135deg,rgb(81, 19, 104) 0%,rgb(48, 7, 66) 100%);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-right: 15px;
            width: 24px;
            text-align: center;
            filter: drop-shadow(0 2px 4px rgba(255,75,75,0.2));
        }

        .contact-item .contact-detail {
            flex: 1;
        }

        .contact-item .contact-label {
            font-size: 13px;
            color: #999;
            margin-bottom: 5px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 500;
        }

        .contact-item .contact-value {
            font-size: 16px;
            color: #1a1a1a;
            font-weight: 500;
        }

        .contact-item a {
            color: #1a1a1a;
            text-decoration: none;
            transition: all 0.3s ease;
            position: relative;
        }

        .contact-item a:hover {
            color:rgb(110, 50, 131);
        }

        .contact-item a::after {
            content: '';
            position: absolute;
            width: 100%;
            height: 1px;
            bottom: -2px;
            left: 0;
            background: linear-gradient(135deg,rgb(81, 19, 104) 0%,rgb(48, 7, 66) 100%);
            transform: scaleX(0);
            transition: transform 0.3s ease;
        }

        .contact-item a:hover::after {
            transform: scaleX(1);
        }

        .warning-footer {
            margin-top: 30px;
            padding-top: 30px;
            border-top: 1px solid rgba(0,0,0,0.05);
            color: #999;
            font-size: 14px;
            font-weight: 400;
        }

        .warning-footer i {
            margin-right: 6px;
            font-size: 14px;
        }

        @media (max-width: 480px) {
            .warning-box {
                padding: 30px 20px;
            }
            .warning-title {
                font-size: 26px;
            }
            .warning-text {
                font-size: 15px;
            }
            .contact-item {
                padding: 15px;
            }
        }
    </style>
    <script>
        function closeWindow() {
            window.close();
            // Eğer window.close() çalışmazsa
            if (window.self === window.top) {
                window.location.href = 'about:blank';
            }
        }
    </script>
</head>
<body>
    <div class="warning-container">
        <div class="warning-box">
            <i class="fas fa-shield-alt warning-icon"></i>
            <h1 class="warning-title">Erişiminiz Engellendi</h1>
            <p class="warning-text">
                Güvenlik sebebiyle erişiminiz geçici olarak engellenmiştir. Sistemde anormal aktivite tespit edildi.
                Bunun bir hata olduğunu düşünüyorsanız lütfen bizimle iletişime geçin.
            </p>
            
            <div class="contact-info">
                <?php if(!empty($ayarlar['telefon'])): ?>
                <div class="contact-item">
                    <i class="fas fa-phone"></i>
                    <div class="contact-detail">
                        <div class="contact-label">Telefon</div>
                        <div class="contact-value">
                            <a href="tel:<?=htmlspecialchars($ayarlar['telefon'])?>"><?=htmlspecialchars($ayarlar['telefon'])?></a>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if(!empty($ayarlar['email'])): ?>
                <div class="contact-item">
                    <i class="fas fa-envelope"></i>
                    <div class="contact-detail">
                        <div class="contact-label">E-posta</div>
                        <div class="contact-value">
                            <a href="mailto:<?=htmlspecialchars($ayarlar['email'])?>"><?=htmlspecialchars($ayarlar['email'])?></a>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

            </div>

            <div class="warning-footer">
                <i class="fas fa-clock"></i> Bu kısıtlama geçici olup, kısa süre içinde kaldırılacaktır.
            </div>
        </div>
    </div>
</body>
</html> 