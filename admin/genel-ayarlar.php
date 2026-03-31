<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/functions.php';

// Oturum kontrolü
if (!isset($_SESSION['admin_id'])) {
    header("Location: giris.php");
    exit;
}

// Oturum süresini kontrol et
$max_idle_time = 30 * 60; // 30 dakika
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $max_idle_time)) {
    session_unset();
    session_destroy();
    header("Location: giris.php?timeout=1");
    exit;
}
$_SESSION['last_activity'] = time();

// CSRF token kontrolü
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || 
        $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        header("Location: genel-ayarlar.php?hata=csrf");
        exit;
    }
}

// Mevcut ayarları getir
$stmt = $db->query("SELECT * FROM ayarlar WHERE id = 1");
$ayarlar = $stmt->fetch(PDO::FETCH_ASSOC);

// Form gönderildiğinde
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $mesaj = '';
        $mesaj_tur = '';
        
        // Hangi form gönderildi kontrolü
        if (isset($_POST['genel_ayarlar'])) {
            // Debug için log
            error_log('reCAPTCHA durumu: ' . (isset($_POST['recaptcha_durum']) ? '1' : '0'));
            
            // Genel ayarları güncelle
            $sql = "UPDATE ayarlar SET 
                    firma_adi = :firma_adi,
                    firma_slogan = :firma_slogan,
                    firma_aciklama = :firma_aciklama,
                    firma_keywords = :firma_keywords,
                    copyright = :copyright,
                    analytics_kodu = :analytics_kodu,
                    canli_destek_kodu = :canli_destek_kodu,
                    recaptcha_site_key = :recaptcha_site_key,
                    recaptcha_secret_key = :recaptcha_secret_key,
                    recaptcha_durum = :recaptcha_durum,
                    telegram_bot_token = :telegram_bot_token,
                    telegram_chat_id = :telegram_chat_id,
					renk1 = :renk1,
					renk2 = :renk2,
                    telegram_durum = :telegram_durum
                    WHERE id = 1";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'firma_adi' => htmlspecialchars($_POST['firma_adi']),
                'firma_slogan' => htmlspecialchars($_POST['firma_slogan']),
                'firma_aciklama' => $_POST['firma_aciklama'],
                'firma_keywords' => htmlspecialchars($_POST['firma_keywords']),
                'copyright' => htmlspecialchars($_POST['copyright']),
                'analytics_kodu' => $_POST['analytics_kodu'],
                'canli_destek_kodu' => $_POST['canli_destek_kodu'],
                'recaptcha_site_key' => $_POST['recaptcha_site_key'],
                'recaptcha_secret_key' => $_POST['recaptcha_secret_key'],
                'recaptcha_durum' => isset($_POST['recaptcha_durum']) ? 1 : 0,
                'telegram_bot_token' => $_POST['telegram_bot_token'],
                'telegram_chat_id' => $_POST['telegram_chat_id'],
				'renk1' => $_POST['renk1'],
				'renk2' => $_POST['renk2'],
                'telegram_durum' => isset($_POST['telegram_durum']) ? 1 : 0
            ]);

            // Logo yükleme işlemi
            if (isset($_FILES['firma_logo']) && $_FILES['firma_logo']['error'] === 0) {
                $izin_verilen_uzantilar = ['jpg', 'jpeg', 'png', 'webp'];
                $dosya_uzantisi = strtolower(pathinfo($_FILES['firma_logo']['name'], PATHINFO_EXTENSION));
                
                if (in_array($dosya_uzantisi, $izin_verilen_uzantilar)) {
                    $yeni_isim = 'logo_' . time() . '.' . $dosya_uzantisi;
                    $hedef_klasor = '../uploads/';
                    $hedef_dosya = $hedef_klasor . $yeni_isim;
                    
                    if (move_uploaded_file($_FILES['firma_logo']['tmp_name'], $hedef_dosya)) {
                        $db->prepare("UPDATE ayarlar SET firma_logo = ? WHERE id = 1")->execute([$yeni_isim]);
                    }
                }
            }

            // Favicon yükleme işlemi
            if (isset($_FILES['favicon']) && $_FILES['favicon']['error'] === 0) {
                $izin_verilen_uzantilar = ['ico', 'png'];
                $dosya_uzantisi = strtolower(pathinfo($_FILES['favicon']['name'], PATHINFO_EXTENSION));
                
                if (in_array($dosya_uzantisi, $izin_verilen_uzantilar)) {
                    $yeni_isim = 'favicon_' . time() . '.' . $dosya_uzantisi;
                    $hedef_klasor = '../uploads/';
                    $hedef_dosya = $hedef_klasor . $yeni_isim;
                    
                    if (move_uploaded_file($_FILES['favicon']['tmp_name'], $hedef_dosya)) {
                        $db->prepare("UPDATE ayarlar SET favicon = ? WHERE id = 1")->execute([$yeni_isim]);
                    }
                }
            }

            // Log kaydı
            $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
            $stmt = $db->prepare($log_query);
            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'islem' => 'Genel ayarlar güncellendi',
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);

            $mesaj = 'Genel ayarlar güncellendi.';
            $mesaj_tur = 'success';

        } elseif (isset($_POST['sosyal_medya'])) {
            // Sosyal medya ayarlarını güncelle
            $sql = "UPDATE ayarlar SET 
                    facebook = :facebook,
                    twitter = :twitter,
                    instagram = :instagram,
                    linkedin = :linkedin,
                    youtube = :youtube,
                    whatsapp = :whatsapp
                    WHERE id = 1";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'facebook' => htmlspecialchars($_POST['facebook']),
                'twitter' => htmlspecialchars($_POST['twitter']),
                'instagram' => htmlspecialchars($_POST['instagram']),
                'linkedin' => htmlspecialchars($_POST['linkedin']),
                'youtube' => htmlspecialchars($_POST['youtube']),
                'whatsapp' => htmlspecialchars($_POST['whatsapp'])
            ]);

            // Log kaydı
            $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
            $stmt = $db->prepare($log_query);
            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'islem' => 'Sosyal medya ayarları güncellendi',
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);

            $mesaj = 'Sosyal medya ayarları güncellendi.';
            $mesaj_tur = 'success';

        } elseif (isset($_POST['iletisim'])) {
            // İletişim ayarlarını güncelle
            $sql = "UPDATE ayarlar SET 
                    telefon = :telefon,
                    email = :email,
                    adres = :adres,
                    sehir = :sehir,
                    harita_kodu = :harita_kodu,
                    calisma_saatleri = :calisma_saatleri
                    WHERE id = 1";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'telefon' => htmlspecialchars($_POST['telefon']),
                'email' => htmlspecialchars($_POST['email']),
                'adres' => htmlspecialchars($_POST['adres']),
                'sehir' => htmlspecialchars($_POST['sehir']),
                'harita_kodu' => $_POST['harita_kodu'],
                'calisma_saatleri' => htmlspecialchars($_POST['calisma_saatleri'])
            ]);

            // Log kaydı
            $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
            $stmt = $db->prepare($log_query);
            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'islem' => 'İletişim ayarları güncellendi',
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);

            $mesaj = 'İletişim ayarları güncellendi.';
            $mesaj_tur = 'success';

        } elseif (isset($_POST['bakim'])) {
            // Bakım modu ayarlarını güncelle
            $sql = "UPDATE ayarlar SET 
                    bakim_modu = :bakim_modu,
                    bakim_icerik = :bakim_icerik,
                    bakim_baslangic = :bakim_baslangic,
                    bakim_bitis = :bakim_bitis
                    WHERE id = 1";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'bakim_modu' => isset($_POST['bakim_modu']) ? 1 : 0,
                'bakim_icerik' => $_POST['bakim_icerik'],
                'bakim_baslangic' => !empty($_POST['bakim_baslangic']) ? $_POST['bakim_baslangic'] : null,
                'bakim_bitis' => !empty($_POST['bakim_bitis']) ? $_POST['bakim_bitis'] : null
            ]);
            
            // Log kaydı
            $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
            $stmt = $db->prepare($log_query);
            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'islem' => 'Bakım modu ayarları güncellendi',
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);

            $mesaj = 'Bakım modu ayarları güncellendi.';
            $mesaj_tur = 'success';

        } elseif (isset($_POST['smtp'])) {
            // SMTP ayarlarını güncelle
            $sql = "UPDATE ayarlar SET 
                    smtp_sunucu = :smtp_sunucu,
                    smtp_port = :smtp_port,
                    smtp_email = :smtp_email,
                    smtp_sifre = :smtp_sifre,
                    smtp_guvenlik = :smtp_guvenlik,
                    smtp_gonderen_adi = :smtp_gonderen_adi
                    WHERE id = 1";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'smtp_sunucu' => htmlspecialchars($_POST['smtp_sunucu']),
                'smtp_port' => (int)$_POST['smtp_port'],
                'smtp_email' => htmlspecialchars($_POST['smtp_email']),
                'smtp_sifre' => htmlspecialchars($_POST['smtp_sifre']),
                'smtp_guvenlik' => htmlspecialchars($_POST['smtp_guvenlik']),
                'smtp_gonderen_adi' => htmlspecialchars($_POST['smtp_gonderen_adi'])
            ]);

            // Log kaydı
            $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
            $stmt = $db->prepare($log_query);
            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'islem' => 'SMTP ayarları güncellendi',
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);

            $mesaj = 'SMTP ayarları güncellendi.';
            $mesaj_tur = 'success';
        } elseif (isset($_POST['sosyal_giris'])) {
            // Sosyal giriş ayarlarını güncelle
            $sql = "UPDATE ayarlar SET 
                    facebook_app_id = :facebook_app_id,
                    facebook_app_secret = :facebook_app_secret,
                    google_client_id = :google_client_id,
                    google_client_secret = :google_client_secret
                    WHERE id = 1";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'facebook_app_id' => htmlspecialchars($_POST['facebook_app_id']),
                'facebook_app_secret' => htmlspecialchars($_POST['facebook_app_secret']),
                'google_client_id' => htmlspecialchars($_POST['google_client_id']),
                'google_client_secret' => htmlspecialchars($_POST['google_client_secret'])
            ]);

            // Log kaydı
            $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
            $stmt = $db->prepare($log_query);
            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'islem' => 'Sosyal giriş ayarları güncellendi',
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);

            $mesaj = 'Sosyal giriş ayarları güncellendi.';
            $mesaj_tur = 'success';
        } elseif (isset($_POST['guvenlik'])) {
            // Güvenlik ayarlarını güncelle
            $sql = "UPDATE ayarlar SET 
                    guvenlik_modu = :guvenlik_modu,
                    rate_limit = :rate_limit
                    WHERE id = 1";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'guvenlik_modu' => isset($_POST['guvenlik_modu']) ? 1 : 0,
                'rate_limit' => $_POST['rate_limit']
            ]);

            // Log kaydı
            $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
            $stmt = $db->prepare($log_query);
            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'islem' => 'Güvenlik ayarları güncellendi',
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);

            $mesaj = 'Güvenlik ayarları güncellendi.';
            $mesaj_tur = 'success';
        }

        // Ayarları yeniden yükle
        $stmt = $db->query("SELECT * FROM ayarlar WHERE id = 1");
        $ayarlar = $stmt->fetch(PDO::FETCH_ASSOC);

    } catch(PDOException $e) {
        $mesaj = 'Bir hata oluştu: ' . $e->getMessage();
        $mesaj_tur = 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Genel Ayarlar - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdn.quilljs.com/1.3.6/quill.snow.css">
    <style>
        :root {
            --bs-primary: #6f42c1;
            --bs-primary-rgb: 111, 66, 193;
        }
        .btn-primary {
            background-color: var(--bs-primary);
            border-color: var(--bs-primary);
        }
        .btn-primary:hover {
            background-color: #5a32a3;
            border-color: #5a32a3;
        }
        .nav-pills .nav-link.active {
            background-color: var(--bs-primary);
        }
        .nav-pills .nav-link {
            color: var(--bs-primary);
        }
        .editor-container {
            height: 300px;
        }
        /* Takvim için özel stil */
        input[type="datetime-local"] {
            position: relative;
        }
        input[type="datetime-local"]::-webkit-calendar-picker-indicator {
            position: absolute;
            right: 10px;
            cursor: pointer;
        }
        /* Takvimin yukarı doğru açılması için */
        input[type="datetime-local"]::-webkit-calendar-picker {
            position: absolute;
            bottom: 100%;
            left: 0;
        }
        /* Takvim popup'ı için */
        ::-webkit-datetime-edit-fields-wrapper {
            padding: 0;
        }
        ::-webkit-calendar-picker-indicator {
            margin: 0;
            padding: 0;
        }
        /* Takvim alanı için z-index ayarı */
        .bakim-tarih {
            position: relative;
            z-index: 1000;
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <!-- Overlay -->
        <div class="overlay"></div>
        
        <!-- Sidebar -->
            <?php include 'includes/sidebar.php'; ?>

        <!-- Main Content -->
        <div class="main">
            <!-- Top Bar -->
            <?php include 'includes/topbar.php'; ?>

        <!-- Content Area -->
        <div class="container-fluid p-4">
            <div class="row">
                <div class="col-12">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white">
                            <ul class="nav nav-pills" id="ayarlarTab" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active" id="genel-tab" data-bs-toggle="tab" data-bs-target="#genel" type="button" role="tab">
                                        <i class="bi bi-gear me-2"></i>Genel
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="sosyal-tab" data-bs-toggle="tab" data-bs-target="#sosyal" type="button" role="tab">
                                        <i class="bi bi-share me-2"></i>Sosyal Medya
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="iletisim-tab" data-bs-toggle="tab" data-bs-target="#iletisim" type="button" role="tab">
                                        <i class="bi bi-telephone me-2"></i>İletişim
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="bakim-tab" data-bs-toggle="tab" data-bs-target="#bakim" type="button" role="tab">
                                        <i class="bi bi-wrench me-2"></i>Bakım
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="smtp-tab" data-bs-toggle="tab" data-bs-target="#smtp" type="button" role="tab">
                                        <i class="bi bi-envelope me-2"></i>SMTP
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="sosyal-giris-tab" data-bs-toggle="tab" data-bs-target="#sosyal-giris" type="button" role="tab">
                                        <i class="bi bi-person-badge me-2"></i>Sosyal Giriş
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="guvenlik-tab" data-bs-toggle="tab" data-bs-target="#guvenlik" type="button" role="tab">
                                        <i class="bi bi-shield-lock me-2"></i>Güvenlik
                                    </button>
                                </li>
                            </ul>
                        </div>
                        <div class="card-body">
                            <div class="tab-content" id="ayarlarTabContent">
                                <div class="tab-pane fade show active" id="genel" role="tabpanel">
                                    <form class="row g-3" method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="genel_ayarlar" value="1">
                                        <div class="col-md-6">
                                            <label class="form-label">Firma Adı</label>
                                            <input type="text" class="form-control" name="firma_adi" value="<?= htmlspecialchars($ayarlar['firma_adi']) ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Footer Sloganı</label>
                                            <input type="text" class="form-control" name="firma_slogan" value="<?= htmlspecialchars($ayarlar['firma_slogan']) ?>">
                                        </div>
										
										      <div class="col-md-6">
                                            <label class="form-label">Ana Renk</label>
                                            <div class="input-group">
                                                <input type="color" class="form-control form-control-color" name="renk1" value="<?= htmlspecialchars($ayarlar['renk1']) ?>" title="Ana rengi seçin">
                                                <input type="text" class="form-control" id="ana_renk_text" value="<?= htmlspecialchars($ayarlar['renk1']) ?>" readonly>
                                                <button class="btn btn-outline-secondary" type="button" data-bs-toggle="tooltip" data-bs-placement="top" title="Renk kodunu kopyala" onclick="copyColor('ana_renk_text')">
                                                    <i class="bi bi-clipboard"></i>
                                                </button>
                                            </div>
                                            <div class="form-text">Sitenin ana rengini seçin</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Alt Renk</label>
                                            <div class="input-group">
                                                <input type="color" class="form-control form-control-color" name="renk2" value="<?= htmlspecialchars($ayarlar['renk2']) ?>" title="Alt rengi seçin">
                                                <input type="text" class="form-control" id="alt_renk_text" value="<?= htmlspecialchars($ayarlar['renk2']) ?>" readonly>
                                                <button class="btn btn-outline-secondary" type="button" data-bs-toggle="tooltip" data-bs-placement="top" title="Renk kodunu kopyala" onclick="copyColor('alt_renk_text')">
                                                    <i class="bi bi-clipboard"></i>
                                                </button>
                                            </div>
                                            <div class="form-text">Sitenin ikincil rengini seçin</div>
                                        </div>
										
										
                                        <div class="col-12">
                                            <label class="form-label">Firma Açıklaması</label>
                                            <textarea class="form-control" name="firma_aciklama" rows="3"><?= htmlspecialchars($ayarlar['firma_aciklama']) ?></textarea>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Firma Anahtar Kelimeleri</label>
                                            <input type="text" class="form-control" name="firma_keywords" placeholder="Virgül ile ayırarak yazınız" value="<?= htmlspecialchars($ayarlar['firma_keywords']) ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Firma Logo</label>
                                            <?php if(!empty($ayarlar['firma_logo'])): ?>
                                                <div class="mb-2">
                                                    <img src="../uploads/<?= htmlspecialchars($ayarlar['firma_logo']) ?>" alt="Mevcut Logo" style="max-height: 50px;">
                                                </div>
                                            <?php endif; ?>
                                            <input type="file" class="form-control" name="firma_logo">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Favicon</label>
                                            <?php if(!empty($ayarlar['favicon'])): ?>
                                                <div class="mb-2">
                                                    <img src="../uploads/<?= htmlspecialchars($ayarlar['favicon']) ?>" alt="Mevcut Favicon" style="max-height: 32px;">
                                                </div>
                                            <?php endif; ?>
                                            <input type="file" class="form-control" name="favicon">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">GTM Container Snippet - Header Kodu</label>
                                            <textarea class="form-control" name="analytics_kodu" rows="3"><?= $ayarlar['analytics_kodu'] ?></textarea>
                                            <div class="form-text">Google Tag Manager'da oluşturduğunuz GTM Container'ının Header kodunu buraya yapıştırın</div>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">GTM Noscript - Body Kodu</label>
                                            <textarea class="form-control" name="canli_destek_kodu" rows="3"><?= $ayarlar['canli_destek_kodu'] ?></textarea>
                                            <div class="form-text">Google Tag Manager'da oluşturduğunuz GTM Container'ının Noscript kodunu buraya yapıştırın</div>
                                        </div>
                                        <div class="col-md-12">
                                            <label class="form-label">Google reCaptchav2 Durumu</label>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="recaptcha_durum" id="recaptcha_durum" value="1" <?= $ayarlar['recaptcha_durum'] == 1 ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="recaptcha_durum">reCAPTCHA'yı Aktif Et</label>
                                            </div>
                                        </div>
                                        <div class="col-md-12 recaptcha-keys" style="display: <?= $ayarlar['recaptcha_durum'] == 1 ? 'block' : 'none' ?>;">
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <label class="form-label">Google reCaptchav2 Site Key</label>
                                                    <input type="text" class="form-control" name="recaptcha_site_key" value="<?= htmlspecialchars($ayarlar['recaptcha_site_key']) ?>">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Google reCaptchav2 Secret Key</label>
                                                    <input type="text" class="form-control" name="recaptcha_secret_key" value="<?= htmlspecialchars($ayarlar['recaptcha_secret_key']) ?>">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-12">
                                            <label class="form-label">Telegram Bildirimleri</label>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="telegram_durum" id="telegram_durum" value="1" <?= $ayarlar['telegram_durum'] == 1 ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="telegram_durum">Telegram Bildirimlerini Aktif Et</label>
                                            </div>
                                        </div>
                                        <div class="col-md-12 telegram-keys" style="display: <?= $ayarlar['telegram_durum'] == 1 ? 'block' : 'none' ?>;">
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <label class="form-label">Telegram Bot Token</label>
                                                    <div class="input-group">
                                                        <span class="input-group-text"><i class="bi bi-robot"></i></span>
                                                        <input type="text" class="form-control" name="telegram_bot_token" value="<?= htmlspecialchars($ayarlar['telegram_bot_token']) ?>" placeholder="123456789:ABCdefGHIjklMNOpqrsTUVwxyz">
                                                    </div>
                                                    <div class="form-text">@BotFather'dan aldığınız bot token'ını girin</div>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Telegram Chat ID</label>
                                                    <div class="input-group">
                                                        <span class="input-group-text"><i class="bi bi-chat-dots"></i></span>
                                                        <input type="text" class="form-control" name="telegram_chat_id" value="<?= htmlspecialchars($ayarlar['telegram_chat_id']) ?>" placeholder="100123456789">
                                                    </div>
                                                    <div class="form-text">Bildirimlerin gönderileceği grup/kanal ID'si</div>
                                                </div>
                                                <div class="col-12 mt-3">
                                                    <button type="button" class="btn btn-outline-primary btn-sm" id="testTelegram">
                                                        <i class="bi bi-send me-2"></i>Test Mesajı Gönder
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-12">
                                            <label class="form-label">Copyright Yazısı</label>
                                            <input type="text" class="form-control" name="copyright" value="<?= htmlspecialchars($ayarlar['copyright']) ?>">
                                        </div>
                                        <div class="col-12">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bi bi-check-circle me-2"></i>Kaydet
                                            </button>
                                        </div>
                                    </form>
                                </div>
                                <div class="tab-pane fade" id="sosyal" role="tabpanel">
                                    <form class="row g-3" method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="sosyal_medya" value="1">
                                        <div class="col-md-6">
                                            <label class="form-label">Facebook</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-facebook"></i></span>
                                                <input type="url" class="form-control" name="facebook" placeholder="https://facebook.com/..." value="<?= htmlspecialchars($ayarlar['facebook']) ?>">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Twitter</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-twitter"></i></span>
                                                <input type="url" class="form-control" name="twitter" placeholder="https://twitter.com/..." value="<?= htmlspecialchars($ayarlar['twitter']) ?>">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Instagram</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-instagram"></i></span>
                                                <input type="url" class="form-control" name="instagram" placeholder="https://instagram.com/..." value="<?= htmlspecialchars($ayarlar['instagram']) ?>">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">LinkedIn</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-linkedin"></i></span>
                                                <input type="url" class="form-control" name="linkedin" placeholder="https://linkedin.com/..." value="<?= htmlspecialchars($ayarlar['linkedin']) ?>">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">YouTube</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-youtube"></i></span>
                                                <input type="url" class="form-control" name="youtube" placeholder="https://youtube.com/..." value="<?= htmlspecialchars($ayarlar['youtube']) ?>">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">WhatsApp</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-whatsapp"></i></span>
                                                <input type="tel" class="form-control" name="whatsapp" placeholder="+905551234567" value="<?= htmlspecialchars($ayarlar['whatsapp']) ?>">
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bi bi-check-circle me-2"></i>Kaydet
                                            </button>
                                        </div>
                                    </form>
                                </div>
                                <div class="tab-pane fade" id="iletisim" role="tabpanel">
                                    <form class="row g-3" method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="iletisim" value="1">
                                        <div class="col-md-6">
                                            <label class="form-label">Telefon</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-telephone"></i></span>
                                                <input type="tel" class="form-control" name="telefon" value="<?= htmlspecialchars($ayarlar['telefon']) ?>">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">E-posta</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                                                <input type="email" class="form-control" name="email" value="<?= htmlspecialchars($ayarlar['email']) ?>">
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Adres</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-geo-alt"></i></span>
                                                <textarea class="form-control" name="adres" rows="3"><?= htmlspecialchars($ayarlar['adres']) ?></textarea>
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Şehir</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-geo-alt"></i></span>
                                                <input type="text" class="form-control" name="sehir" value="<?= htmlspecialchars($ayarlar['sehir']) ?>">
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Harita Kodu</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-map"></i></span>
                                                <textarea class="form-control" name="harita_kodu" rows="3" placeholder="Google Maps Embed Kodu"><?= $ayarlar['harita_kodu'] ?></textarea>
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Çalışma Saatleri</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-clock"></i></span>
                                                <input type="text" class="form-control" name="calisma_saatleri" placeholder="Örn: Hafta içi 09:00-18:00" value="<?= htmlspecialchars($ayarlar['calisma_saatleri']) ?>">
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bi bi-check-circle me-2"></i>Kaydet
                                            </button>
                                        </div>
                                    </form>
                                </div>
                                <div class="tab-pane fade" id="bakim" role="tabpanel">
                                    <form class="row g-3" method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="bakim" value="1">
                                        
                                        <div class="col-12 mb-4">
                                            <div class="alert alert-info">
                                                <i class="bi bi-info-circle me-2"></i>
                                                <strong>Bilgi:</strong> Bakım modu aktif edildiğinde, sitenize gelen ziyaretçiler belirlediğiniz bakım sayfasını göreceklerdir. 
                                                Admin paneline giriş yapan yöneticiler siteyi normal olarak görüntüleyebilir. 
                                                Planlı bakımlar için başlangıç ve bitiş tarihi belirleyebilirsiniz.
                                            </div>
                                        </div>

                                        <div class="col-12">
                                            <label class="form-label">Bakım Modu Durumu</label>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="bakim_modu" id="bakim_modu" value="1" <?= $ayarlar['bakim_modu'] == 1 ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="bakim_modu">Bakım Modunu Aktif Et</label>
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label">Bakım Sayfası İçeriği</label>
                                            <div id="bakimEditor" style="height: 300px;" data-content="<?= $ayarlar['bakim_icerik'] ?>"><?= $ayarlar['bakim_icerik'] ?></div>
                                            <input type="hidden" name="bakim_icerik" id="bakim_icerik">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Başlangıç Tarihi</label>
                                            <div class="bakim-tarih">
                                                <input type="datetime-local" class="form-control" name="bakim_baslangic" value="<?= $ayarlar['bakim_baslangic'] ? date('Y-m-d\TH:i', strtotime($ayarlar['bakim_baslangic'])) : '' ?>" step="60">
                                                <div class="form-text">Bakım modunun otomatik olarak başlayacağı tarih ve saat</div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Bitiş Tarihi</label>
                                            <div class="bakim-tarih">
                                                <input type="datetime-local" class="form-control" name="bakim_bitis" value="<?= $ayarlar['bakim_bitis'] ? date('Y-m-d\TH:i', strtotime($ayarlar['bakim_bitis'])) : '' ?>" step="60">
                                                <div class="form-text">Bakım modunun otomatik olarak sona ereceği tarih ve saat</div>
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bi bi-check-circle me-2"></i>Kaydet
                                            </button>
                                        </div>
                                    </form>
                                </div>
                                <div class="tab-pane fade" id="smtp" role="tabpanel">
                                    <form class="row g-3" method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="smtp" value="1">
                                        
                                        <div class="col-12 mb-4">
                                            <div class="alert alert-warning">
                                                <i class="bi bi-exclamation-triangle me-2"></i>
                                                <strong>Önemli:</strong> SMTP ayarlarını doğru bir şekilde yapılandırmanız gerekmektedir. 
                                                Boş bırakılan veya hatalı girilen SMTP bilgileri nedeniyle sipariş bildirimleri, üyelik aktivasyonları ve diğer sistem e-postaları gönderilemeyecektir.
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label">SMTP Sunucu</label>
                                            <input type="text" class="form-control" name="smtp_sunucu" value="<?= htmlspecialchars($ayarlar['smtp_sunucu']) ?>" placeholder="Örn: smtp.gmail.com">
                                            <div class="form-text">Mail sunucunuzun SMTP adresi</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">SMTP Port</label>
                                            <input type="number" class="form-control" name="smtp_port" placeholder="örn: 587" value="<?= htmlspecialchars($ayarlar['smtp_port']) ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">E-posta Adresi</label>
                                            <input type="email" class="form-control" name="smtp_email" placeholder="örn: info@siteadi.com" value="<?= htmlspecialchars($ayarlar['smtp_email']) ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Şifre</label>
                                            <input type="password" class="form-control" name="smtp_sifre" value="<?= htmlspecialchars($ayarlar['smtp_sifre']) ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Güvenlik</label>
                                            <select class="form-select" name="smtp_guvenlik">
                                                <option value="tls" <?= $ayarlar['smtp_guvenlik'] == 'tls' ? 'selected' : '' ?>>TLS</option>
                                                <option value="ssl" <?= $ayarlar['smtp_guvenlik'] == 'ssl' ? 'selected' : '' ?>>SSL</option>
                                                <option value="none" <?= $ayarlar['smtp_guvenlik'] == 'none' ? 'selected' : '' ?>>Yok</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Gönderen Adı</label>
                                            <input type="text" class="form-control" name="smtp_gonderen_adi" placeholder="örn: Site Adı" value="<?= htmlspecialchars($ayarlar['smtp_gonderen_adi']) ?>">
                                        </div>
                                        <div class="col-12">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bi bi-check-circle me-2"></i>Kaydet
                                            </button>
                                            <button type="button" class="btn btn-secondary ms-2" id="testEmail">
                                                <i class="bi bi-envelope me-2"></i>Test E-postası Gönder
                                            </button>
                                        </div>
                                    </form>
                                </div>
                                <div class="tab-pane fade" id="sosyal-giris" role="tabpanel">
                                    <form class="row g-3" method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="sosyal_giris" value="1">
                                        
                                        <div class="col-12 mb-4">
                                            <div class="alert alert-info">
                                                <i class="bi bi-info-circle me-2"></i>
                                                <strong>Bilgi:</strong> Sosyal medya ile giriş özelliğini kullanmak istemiyorsanız, ilgili alanları boş bırakabilirsiniz. 
                                                Boş bırakılan sosyal medya giriş seçenekleri kullanıcılara gösterilmeyecektir.
                                            </div>
                                        </div>

                                        <div class="col-12 mb-4">
                                            <h5>
                                                <i class="bi bi-facebook me-2 text-primary"></i>
                                                Facebook ile Giriş
                                            </h5>
                                            <hr>
                                            <p class="text-muted small">
                                                Facebook Developer hesabınızdan aldığınız uygulama bilgilerini giriniz. 
                                                Callback URL: <code><?= $domain ?>/facebook-callback.php</code>
                                            </p>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Facebook App ID</label>
                                            <input type="text" class="form-control" name="facebook_app_id" value="<?= htmlspecialchars($ayarlar['facebook_app_id']) ?>" placeholder="Örn: 123456789012345">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Facebook App Secret</label>
                                            <input type="text" class="form-control" name="facebook_app_secret" value="<?= htmlspecialchars($ayarlar['facebook_app_secret']) ?>" placeholder="Örn: ab12cd34ef56gh78ij90kl12mn34op56">
                                        </div>

                                        <div class="col-12 mb-4 mt-4">
                                            <h5>
                                                <i class="bi bi-google me-2 text-danger"></i>
                                                Google ile Giriş
                                            </h5>
                                            <hr>
                                            <p class="text-muted small">
                                                Google Cloud Console'dan aldığınız OAuth 2.0 bilgilerini giriniz. 
                                                Callback URL: <code><?= $domain ?>/google-callback.php</code>
                                            </p>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Google Client ID</label>
                                            <input type="text" class="form-control" name="google_client_id" value="<?= htmlspecialchars($ayarlar['google_client_id']) ?>" placeholder="Örn: your-client-id.apps.googleusercontent.com">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Google Client Secret</label>
                                            <input type="text" class="form-control" name="google_client_secret" value="<?= htmlspecialchars($ayarlar['google_client_secret']) ?>" placeholder="Örn: GOCSPX-xxxxxxxxxxxxxxxxxxxxxxxx">
                                        </div>

                                        <div class="col-12">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bi bi-check-circle me-2"></i>Kaydet
                                            </button>
                                        </div>
                                    </form>
                                </div>
                                <div class="tab-pane fade" id="guvenlik" role="tabpanel">
                                    <form class="row g-3" method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="guvenlik" value="1">
                                        
                                        <div class="col-md-12">
                                            <div class="card border-0 bg-light">
                                                <div class="card-body">
                                                    <h6 class="card-title"><i class="bi bi-shield-check me-2"></i>Gelişmiş Güvenlik Modu</h6>
                                                    <p class="card-text small text-muted">
                                                        Bu özellik aktif edildiğinde, sisteme yapılan tüm istekler için ek güvenlik kontrolleri uygulanır. 
                                                        Brute force saldırılarına karşı koruma sağlar ve şüpheli IP adreslerini otomatik olarak engeller.
                                                    </p>
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input" type="checkbox" name="guvenlik_modu" id="guvenlik_modu" value="1" <?= $ayarlar['guvenlik_modu'] == 1 ? 'checked' : '' ?>>
                                                        <label class="form-check-label" for="guvenlik_modu">Gelişmiş Güvenlik Modunu Aktif Et</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-12 mt-4">
                                            <div class="card border-0 bg-light">
                                                <div class="card-body">
                                                    <h6 class="card-title"><i class="bi bi-speedometer2 me-2"></i>İstek Limiti (Rate Limit)</h6>
                                                    <p class="card-text small text-muted">
                                                        Bir IP adresinden belirli bir süre içinde yapılabilecek maksimum istek sayısını belirler.
                                                        Önerilen değer: 60 istek/dakika. Çok düşük değerler normal kullanıcıları etkileyebilir.
                                                    </p>
                                                    <div class="input-group">
                                                        <input type="number" class="form-control" name="rate_limit" value="<?= htmlspecialchars($ayarlar['rate_limit']) ?>" min="10" max="1000">
                                                        <span class="input-group-text">istek/dakika</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-12 mt-4">
                                            <div class="row">
                                                <!-- Engellenen IP'ler -->
                                                <div class="col-12 col-md-6 mb-4">
                                                    <div class="card">
                                                        <div class="card-header bg-danger bg-opacity-10 border-0">
                                                            <h6 class="card-title mb-0">
                                                                <i class="bi bi-shield-x me-2"></i>
                                                                Engellenen IP'ler
                                                            </h6>
                                                        </div>
                                                        <div class="card-body p-0">
                                                            <div class="table-responsive" style="max-height: 300px; overflow-y: auto;">
                                                                <table class="table table-sm table-hover mb-0">
                                                                    <thead class="bg-light">
                                                                        <tr>
                                                                            <th class="border-0">IP Adresi</th>
                                                                            <th class="border-0 text-end">İşlem</th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        <?php
                                                                        $bannedIpsFile = __DIR__ . '/../security/banned_ips.txt';
                                                                        if (file_exists($bannedIpsFile)) {
                                                                            $bannedIps = file($bannedIpsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                                                                            if (empty($bannedIps)) {
                                                                                echo '<tr><td colspan="2" class="text-center text-muted py-3">Engellenen IP bulunmuyor</td></tr>';
                                                                            } else {
                                                                                foreach ($bannedIps as $ip) {
                                                                                    echo '<tr>';
                                                                                    echo '<td><code>' . htmlspecialchars($ip) . '</code></td>';
                                                                                    echo '<td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger remove-ip" data-ip="' . htmlspecialchars($ip) . '"><i class="bi bi-trash"></i></button></td>';
                                                                                    echo '</tr>';
                                                                                }
                                                                            }
                                                                        } else {
                                                                            echo '<tr><td colspan="2" class="text-center text-muted py-3">Kayıt dosyası bulunamadı</td></tr>';
                                                                        }
                                                                        ?>
                                                                    </tbody>
                                                                </table>
                                                            </div>
                                                        </div>
                                                        <div class="card-footer bg-transparent border-0 pt-0">
                                                            <button type="button" class="btn btn-outline-danger btn-sm w-100" id="clearBannedIps">
                                                                <i class="bi bi-trash me-2"></i>Tüm Engellenen IP'leri Temizle
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- İstek Logları -->
                                                <div class="col-12 col-md-6 mb-4">
                                                    <div class="card">
                                                        <div class="card-header bg-primary bg-opacity-10 border-0">
                                                            <h6 class="card-title mb-0">
                                                                <i class="bi bi-clock-history me-2"></i>
                                                                İstek Logları
                                                            </h6>
                                                        </div>
                                                        <div class="card-body p-0">
                                                            <div class="table-responsive" style="max-height: 300px; overflow-y: auto;">
                                                                <table class="table table-sm table-hover mb-0">
                                                                    <thead class="bg-light">
                                                                        <tr>
                                                                            <th class="border-0">IP Adresi</th>
                                                                            <th class="border-0 text-center">İstek</th>
                                                                            <th class="border-0">Son İstek</th>
                                                                        </tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        <?php
                                                                        $rateLimitLog = __DIR__ . '/../security/rate_limit_log.txt';
                                                                        if (file_exists($rateLimitLog)) {
                                                                            $logs = json_decode(file_get_contents($rateLimitLog), true) ?: [];
                                                                            if (empty($logs)) {
                                                                                echo '<tr><td colspan="3" class="text-center text-muted py-3">İstek kaydı bulunmuyor</td></tr>';
                                                                            } else {
                                                                                foreach ($logs as $ip => $data) {
                                                                                    echo '<tr>';
                                                                                    echo '<td><code>' . htmlspecialchars($ip) . '</code></td>';
                                                                                    echo '<td class="text-center"><span class="badge bg-primary">' . (isset($data['count']) ? htmlspecialchars($data['count']) : '0') . '</span></td>';
                                                                                    echo '<td><small class="text-muted">' . (isset($data['timestamp']) ? date('d.m.Y H:i:s', $data['timestamp']) : '-') . '</small></td>';
                                                                                    echo '</tr>';
                                                                                }
                                                                            }
                                                                        } else {
                                                                            echo '<tr><td colspan="3" class="text-center text-muted py-3">Kayıt dosyası bulunamadı</td></tr>';
                                                                        }
                                                                        ?>
                                                                    </tbody>
                                                                </table>
                                                            </div>
                                                        </div>
                                                        <div class="card-footer bg-transparent border-0 pt-0">
                                                            <button type="button" class="btn btn-outline-primary btn-sm w-100" id="clearRateLimitLogs">
                                                                <i class="bi bi-trash me-2"></i>Tüm İstek Loglarını Temizle
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-12">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bi bi-check-circle me-2"></i>Kaydet
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
        <script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script src="js/main.js"></script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                <?php if(!empty($mesaj)): ?>
                Swal.fire({
                    icon: '<?= $mesaj_tur ?>',
                    title: '<?= $mesaj_tur == 'success' ? 'Başarılı!' : 'Hata!' ?>',
                    text: '<?= $mesaj ?>',
                    showConfirmButton: <?= $mesaj_tur == 'error' ? 'true' : 'false' ?>,
                    timer: <?= $mesaj_tur == 'error' ? 'null' : '1500' ?>
                });
                <?php endif; ?>

                // Quill editör ayarları
                var quill = new Quill('#bakimEditor', {
                    theme: 'snow',
                    modules: {
                        toolbar: [
                            [{ 'header': [1, 2, 3, 4, 5, 6, false] }],
                            ['bold', 'italic', 'underline', 'strike'],
                            [{ 'color': [] }, { 'background': [] }],
                            [{ 'align': [] }],
                            [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                            ['link', 'image'],
                            ['clean']
                        ]
                    },
                    placeholder: 'Bakım sayfası içeriğini buraya yazın...'
                });

                // Sadece bakım formunda içeriği aktarma
                var bakimForm = document.querySelector('#bakim form');
                if (bakimForm) {
                    bakimForm.addEventListener('submit', function() {
                        var bakimIcerik = document.querySelector('#bakim_icerik');
                        bakimIcerik.value = quill.root.innerHTML;
                    });
                }

                // Mevcut içeriği editöre yükle - düzeltilmiş kod
                var bakimEditor = document.querySelector('#bakimEditor');
                if (bakimEditor) {
                    // Önce editörü temizle
                    quill.setText('');
                    // Sonra mevcut içeriği yükle
                    var existingContent = bakimEditor.getAttribute('data-content') || bakimEditor.innerHTML.trim();
                    if (existingContent) {
                        quill.clipboard.dangerouslyPasteHTML(0, existingContent);
                    }
                }

                // Test email butonu için CSRF token kontrolü
                document.getElementById('testEmail').addEventListener('click', function() {
                    fetch('test-email.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '<?= $_SESSION['csrf_token'] ?>'
                        },
                        body: JSON.stringify({
                            csrf_token: '<?= $_SESSION['csrf_token'] ?>'
                        })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if(data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Başarılı!',
                                text: 'Test e-postası gönderildi.'
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Hata!',
                                text: data.message || 'Bir hata oluştu.'
                            });
                        }
                    })
                    .catch(error => {
                        Swal.fire({
                            icon: 'error',
                            title: 'Hata!',
                            text: 'Bir hata oluştu: ' + error
                        });
                    });
                });

                // reCAPTCHA durumuna göre alanları göster/gizle
                const recaptchaDurum = document.getElementById('recaptcha_durum');
                const recaptchaKeys = document.querySelector('.recaptcha-keys');
                
                recaptchaDurum.addEventListener('change', function() {
                    recaptchaKeys.style.display = this.checked ? 'block' : 'none';
                });

                // IP kayıtları için işlemler
                document.getElementById('clearBannedIps').addEventListener('click', function() {
                    Swal.fire({
                        title: 'Emin misiniz?',
                        text: "Tüm engellenen IP'ler silinecek!",
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        cancelButtonColor: '#3085d6',
                        confirmButtonText: 'Evet, temizle!',
                        cancelButtonText: 'İptal'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            fetch('ajax/clear-security-logs.php', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': '<?= $_SESSION['csrf_token'] ?>'
                                },
                                body: JSON.stringify({
                                    action: 'clear_banned_ips',
                                    csrf_token: '<?= $_SESSION['csrf_token'] ?>'
                                })
                            })
                            .then(response => response.json())
                            .then(data => {
                                if(data.success) {
                                    Swal.fire('Başarılı!', 'Engellenen IP\'ler temizlendi.', 'success')
                                    .then(() => {
                                        location.reload();
                                    });
                                } else {
                                    Swal.fire('Hata!', data.message || 'Bir hata oluştu.', 'error');
                                }
                            });
                        }
                    });
                });

                document.getElementById('clearRateLimitLogs').addEventListener('click', function() {
                    Swal.fire({
                        title: 'Emin misiniz?',
                        text: "Tüm istek logları silinecek!",
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        cancelButtonColor: '#3085d6',
                        confirmButtonText: 'Evet, temizle!',
                        cancelButtonText: 'İptal'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            fetch('ajax/clear-security-logs.php', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': '<?= $_SESSION['csrf_token'] ?>'
                                },
                                body: JSON.stringify({
                                    action: 'clear_rate_limit_logs',
                                    csrf_token: '<?= $_SESSION['csrf_token'] ?>'
                                })
                            })
                            .then(response => response.json())
                            .then(data => {
                                if(data.success) {
                                    Swal.fire('Başarılı!', 'İstek logları temizlendi.', 'success')
                                    .then(() => {
                                        location.reload();
                                    });
                                } else {
                                    Swal.fire('Hata!', data.message || 'Bir hata oluştu.', 'error');
                                }
                            });
                        }
                    });
                });

                // Tekil IP silme işlemi
                document.querySelectorAll('.remove-ip').forEach(button => {
                    button.addEventListener('click', function() {
                        const ip = this.dataset.ip;
                        Swal.fire({
                            title: 'Emin misiniz?',
                            text: `${ip} adresi engellenmiş IP'lerden kaldırılacak!`,
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonColor: '#d33',
                            cancelButtonColor: '#3085d6',
                            confirmButtonText: 'Evet, kaldır!',
                            cancelButtonText: 'İptal'
                        }).then((result) => {
                            if (result.isConfirmed) {
                                fetch('ajax/clear-security-logs.php', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': '<?= $_SESSION['csrf_token'] ?>'
                                    },
                                    body: JSON.stringify({
                                        action: 'remove_ip',
                                        ip: ip,
                                        csrf_token: '<?= $_SESSION['csrf_token'] ?>'
                                    })
                                })
                                .then(response => response.json())
                                .then(data => {
                                    if(data.success) {
                                        Swal.fire('Başarılı!', 'IP adresi engellenenlerden kaldırıldı.', 'success')
                                        .then(() => {
                                            location.reload();
                                        });
                                    } else {
                                        Swal.fire('Hata!', data.message || 'Bir hata oluştu.', 'error');
                                    }
                                });
                            }
                        });
                    });
                });

                // Tooltips'i aktifleştir
                var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
                var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
                    return new bootstrap.Tooltip(tooltipTriggerEl);
                });

                // Telegram durumuna göre alanları göster/gizle
                const telegramDurum = document.getElementById('telegram_durum');
                const telegramKeys = document.querySelector('.telegram-keys');
                
                telegramDurum.addEventListener('change', function() {
                    telegramKeys.style.display = this.checked ? 'block' : 'none';
                });

                // Test Telegram butonu için
                document.getElementById('testTelegram').addEventListener('click', function() {
                    fetch('ajax/test-telegram.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '<?= $_SESSION['csrf_token'] ?>'
                        },
                        body: JSON.stringify({
                            csrf_token: '<?= $_SESSION['csrf_token'] ?>'
                        })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if(data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Başarılı!',
                                text: 'Test mesajı Telegram\'a gönderildi.'
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Hata!',
                                text: data.message || 'Bir hata oluştu.'
                            });
                        }
                    })
                    .catch(error => {
                        Swal.fire({
                            icon: 'error',
                            title: 'Hata!',
                            text: 'Bir hata oluştu: ' + error
                        });
                    });
                });
            });
        </script>
    </body>
</html>
