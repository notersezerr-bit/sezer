<?php
session_start();
require_once 'includes/db.php';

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
        header("Location: odeme-ayarlari.php?hata=csrf");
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
        if (isset($_POST['odeme_yontemleri'])) {
            // Ödeme yöntemlerini güncelle
            $sql = "UPDATE ayarlar SET 
                    kredi_karti_odeme = :kredi_karti_odeme,
                    havale_odeme = :havale_odeme,
                    whatsapp_odeme = :whatsapp_odeme
                    WHERE id = 1";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'kredi_karti_odeme' => isset($_POST['kredi_karti_odeme']) ? 1 : 0,
                'havale_odeme' => isset($_POST['havale_odeme']) ? 1 : 0,
                'whatsapp_odeme' => isset($_POST['whatsapp_odeme']) ? 1 : 0
            ]);

            // Log kaydı
            $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
            $stmt = $db->prepare($log_query);
            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'islem' => 'Ödeme yöntemleri güncellendi.',
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);

            $mesaj = 'Ödeme yöntemleri güncellendi.';
            $mesaj_tur = 'success';

        } elseif (isset($_POST['banka_hesabi'])) {
            // Hesap ID varsa güncelle, yoksa yeni ekle
            if (isset($_POST['hesap_id'])) {
                // Banka hesabını güncelle
                $sql = "UPDATE banka_hesaplari SET 
                        banka_adi = :banka_adi,
                        hesap_sahibi = :hesap_sahibi,
                        iban = :iban,
                        sube_kodu = :sube_kodu,
                        hesap_no = :hesap_no
                        WHERE id = :id";
                
                $stmt = $db->prepare($sql);
                $stmt->execute([
                    'banka_adi' => htmlspecialchars($_POST['banka_adi']),
                    'hesap_sahibi' => htmlspecialchars($_POST['hesap_sahibi']),
                    'iban' => htmlspecialchars($_POST['iban']),
                    'sube_kodu' => htmlspecialchars($_POST['sube_kodu']),
                    'hesap_no' => htmlspecialchars($_POST['hesap_no']),
                    'id' => (int)$_POST['hesap_id']
                ]);

                // Log kaydı
                $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
                $stmt = $db->prepare($log_query);
                $stmt->execute([
                    'admin_id' => $_SESSION['admin_id'],
                    'islem' => 'Banka hesabı güncellendi.',
                    'ip' => $_SERVER['REMOTE_ADDR']
                ]);

                $mesaj = 'Banka hesabı güncellendi.';
                $mesaj_tur = 'success';
            } else {
                // Yeni banka hesabı ekle
                $sql = "INSERT INTO banka_hesaplari (banka_adi, hesap_sahibi, iban, sube_kodu, hesap_no) 
                        VALUES (:banka_adi, :hesap_sahibi, :iban, :sube_kodu, :hesap_no)";
                
                $stmt = $db->prepare($sql);
                $stmt->execute([
                    'banka_adi' => htmlspecialchars($_POST['banka_adi']),
                    'hesap_sahibi' => htmlspecialchars($_POST['hesap_sahibi']),
                    'iban' => htmlspecialchars($_POST['iban']),
                    'sube_kodu' => htmlspecialchars($_POST['sube_kodu']),
                    'hesap_no' => htmlspecialchars($_POST['hesap_no'])
                ]);

                // Log kaydı
                $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
                $stmt = $db->prepare($log_query);
                $stmt->execute([
                    'admin_id' => $_SESSION['admin_id'],
                    'islem' => 'Banka hesabı eklendi.',
                    'ip' => $_SERVER['REMOTE_ADDR']
                ]);

                $mesaj = 'Banka hesabı eklendi.';
                $mesaj_tur = 'success';
            }

        } elseif (isset($_POST['banka_hesabi_sil'])) {
            // Banka hesabını sil
            $sql = "DELETE FROM banka_hesaplari WHERE id = :id";
            $stmt = $db->prepare($sql);
            $stmt->execute(['id' => (int)$_POST['hesap_id']]);

            // Log kaydı
            $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
            $stmt = $db->prepare($log_query);
            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'islem' => 'Banka hesabı silindi.',
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);

            $mesaj = 'Banka hesabı silindi.';
            $mesaj_tur = 'success';

        } elseif (isset($_POST['pos_ayarlari'])) {
            // POS ayarlarını güncelle
            $sql = "UPDATE ayarlar SET 
                    iyzico_api_key = :iyzico_api_key,
                    iyzico_secret_key = :iyzico_secret_key,
                    iyzico_test_modu = :iyzico_test_modu,
                    paytr_merchant_id = :paytr_merchant_id,
                    paytr_merchant_key = :paytr_merchant_key,
                    paytr_merchant_salt = :paytr_merchant_salt,
                    paytr_test_modu = :paytr_test_modu,
                    aktif_pos = :aktif_pos
                    WHERE id = 1";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'iyzico_api_key' => htmlspecialchars($_POST['iyzico_api_key']),
                'iyzico_secret_key' => htmlspecialchars($_POST['iyzico_secret_key']),
                'iyzico_test_modu' => isset($_POST['iyzico_test_modu']) ? 1 : 0,
                'paytr_merchant_id' => htmlspecialchars($_POST['paytr_merchant_id']),
                'paytr_merchant_key' => htmlspecialchars($_POST['paytr_merchant_key']),
                'paytr_merchant_salt' => htmlspecialchars($_POST['paytr_merchant_salt']),
                'paytr_test_modu' => isset($_POST['paytr_test_modu']) ? 1 : 0,
                'aktif_pos' => htmlspecialchars($_POST['aktif_pos'])
            ]);

            // Log kaydı
            $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
            $stmt = $db->prepare($log_query);
            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'islem' => 'POS ayarları güncellendi.',
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);

            $mesaj = 'POS ayarları güncellendi.';
            $mesaj_tur = 'success';

        } elseif (isset($_POST['sms_ayarlari'])) {
            // SMS ayarlarını güncelle
            $sql = "UPDATE ayarlar SET 
                    sms_bildirim = :sms_bildirim,
                    netgsm_kullanici = :netgsm_kullanici,
                    netgsm_sifre = :netgsm_sifre,
                    netgsm_baslik = :netgsm_baslik,
                    iletimerkezi_kullanici = :iletimerkezi_kullanici,
                    iletimerkezi_sifre = :iletimerkezi_sifre,
                    iletimerkezi_baslik = :iletimerkezi_baslik,
                    aktif_sms = :aktif_sms
                    WHERE id = 1";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([
                'sms_bildirim' => isset($_POST['sms_bildirim']) ? 1 : 0,
                'netgsm_kullanici' => htmlspecialchars($_POST['netgsm_kullanici']),
                'netgsm_sifre' => htmlspecialchars($_POST['netgsm_sifre']),
                'netgsm_baslik' => htmlspecialchars($_POST['netgsm_baslik']),
                'iletimerkezi_kullanici' => htmlspecialchars($_POST['iletimerkezi_kullanici']),
                'iletimerkezi_sifre' => htmlspecialchars($_POST['iletimerkezi_sifre']),
                'iletimerkezi_baslik' => htmlspecialchars($_POST['iletimerkezi_baslik']),
                'aktif_sms' => htmlspecialchars($_POST['aktif_sms'])
            ]);

            // Log kaydı
            $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
            $stmt = $db->prepare($log_query);
            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'islem' => 'SMS ayarları güncellendi.',
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);

            $mesaj = 'SMS ayarları güncellendi.';
            $mesaj_tur = 'success';
        }

        // Ayarları yeniden yükle
        $stmt = $db->query("SELECT * FROM ayarlar WHERE id = 1");
        $ayarlar = $stmt->fetch(PDO::FETCH_ASSOC);

        // Banka hesaplarını getir
        $stmt = $db->query("SELECT * FROM banka_hesaplari ORDER BY id DESC");
        $banka_hesaplari = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch(PDOException $e) {
        $mesaj = 'Bir hata oluştu: ' . $e->getMessage();
        $mesaj_tur = 'error';
    }
} else {
    // Banka hesaplarını getir
    $stmt = $db->query("SELECT * FROM banka_hesaplari ORDER BY id DESC");
    $banka_hesaplari = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ödeme Ayarları - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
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
        .payment-method {
            border: 1px solid #dee2e6;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            width: 100%;
            background: #fff;
        }
        .bank-account {
            background: #fff;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            border: 1px solid #e0e0e0;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
        }
        .bank-account:hover {
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
            transform: translateY(-2px);
        }
        .bank-logo {
            width: 120px;
            height: 40px;
            object-fit: contain;
            margin-bottom: 15px;
        }
        .bank-info {
            margin-bottom: 15px;
        }
        .bank-info p {
            margin-bottom: 5px;
            color: #666;
        }
        .bank-info p strong {
            color: #333;
            margin-right: 5px;
        }
        .bank-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
        }
        .bank-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        .tab-pane {
            width: 100%;
        }
        .tab-content {
            width: 100%;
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
                                        <button class="nav-link active" id="odeme-tab" data-bs-toggle="tab" data-bs-target="#odeme" type="button" role="tab">
                                            <i class="bi bi-credit-card me-2"></i>Ödeme Yöntemleri
                                        </button>
                                    </li>
                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link" id="banka-tab" data-bs-toggle="tab" data-bs-target="#banka" type="button" role="tab">
                                            <i class="bi bi-bank me-2"></i>Banka Hesapları
                                        </button>
                                    </li>
                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link" id="pos-tab" data-bs-toggle="tab" data-bs-target="#pos" type="button" role="tab">
                                            <i class="bi bi-currency-exchange me-2"></i>Sanal POS
                                        </button>
                                    </li>
                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link" id="sms-tab" data-bs-toggle="tab" data-bs-target="#sms" type="button" role="tab">
                                            <i class="bi bi-chat-dots me-2"></i>SMS Ayarları
                                        </button>
                                    </li>
                                </ul>
                            </div>
                            <div class="card-body">
                                <div class="tab-content" id="ayarlarTabContent">
                                    <!-- Ödeme Yöntemleri -->
                                    <div class="tab-pane fade show active" id="odeme" role="tabpanel">
                                        <form class="row g-3" method="POST">
                                            <input type="hidden" name="odeme_yontemleri" value="1">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                            <div class="payment-method">
                                                <div class="d-flex justify-content-between align-items-center mb-3">
                                                    <h5 class="mb-0">
                                                        <i class="bi bi-credit-card me-2"></i>
                                                        Kredi Kartı ile Ödeme
                                                    </h5>
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input" type="checkbox" name="kredi_karti_odeme" id="kredikartSwitch" <?= $ayarlar['kredi_karti_odeme'] == 1 ? 'checked' : '' ?>>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="payment-method">
                                                <div class="d-flex justify-content-between align-items-center mb-3">
                                                    <h5 class="mb-0">
                                                        <i class="bi bi-bank me-2"></i>
                                                        Banka Havalesi/EFT ile Ödeme
                                                    </h5>
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input" type="checkbox" name="havale_odeme" id="havaleSwitch" <?= $ayarlar['havale_odeme'] == 1 ? 'checked' : '' ?>>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="payment-method">
                                                <div class="d-flex justify-content-between align-items-center mb-3">
                                                    <h5 class="mb-0">
                                                        <i class="bi bi-whatsapp me-2"></i>
                                                        WhatsApp ile Ödeme
                                                    </h5>
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input" type="checkbox" name="whatsapp_odeme" id="whatsappSwitch" <?= $ayarlar['whatsapp_odeme'] == 1 ? 'checked' : '' ?>>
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

                                    <!-- Banka Hesapları -->
                                    <div class="tab-pane fade" id="banka" role="tabpanel">
                                        <form class="row g-3" method="POST">
                                            <input type="hidden" name="banka_hesabi" value="1">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                            <div class="d-flex justify-content-end mb-4">
                                                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#bankModal">
                                                    <i class="bi bi-plus-circle me-2"></i>Yeni Hesap Ekle
                                                </button>
                                            </div>

                                            <div class="bank-grid">
                                                <?php foreach($banka_hesaplari as $hesap): ?>
                                                <div class="bank-account">
                                                    <img src="../img/banka/<?= strtolower($hesap['banka_adi']) ?>.png" alt="<?= htmlspecialchars($hesap['banka_adi']) ?>" class="bank-logo">
                                                    <div class="bank-info">
                                                        <p><strong>Hesap Sahibi:</strong> <?= htmlspecialchars($hesap['hesap_sahibi']) ?></p>
                                                        <p><strong>IBAN:</strong> <?= htmlspecialchars($hesap['iban']) ?></p>
                                                        <p><strong>Şube Kodu:</strong> <?= htmlspecialchars($hesap['sube_kodu']) ?></p>
                                                        <p><strong>Hesap No:</strong> <?= htmlspecialchars($hesap['hesap_no']) ?></p>
                                                    </div>
                                                    <div class="bank-actions">
                                                        <button type="button" class="btn btn-sm btn-primary" onclick="duzenleHesap(<?= $hesap['id'] ?>)">
                                                            <i class="bi bi-pencil me-1"></i>Düzenle
                                                        </button>
                                                        <button type="button" class="btn btn-sm btn-danger" onclick="silHesap(<?= $hesap['id'] ?>)">
                                                            <i class="bi bi-trash me-1"></i>Sil
                                                        </button>
                                                    </div>
                                                </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </form>
                                    </div>

                                    <!-- Sanal POS -->
                                    <div class="tab-pane fade w-100" id="pos" role="tabpanel">
                                        <div class="container-fluid p-0">
                                            <form method="POST" class="w-100">
                                                <input type="hidden" name="pos_ayarlari" value="1">
                                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                                
                                                <div class="payment-method mb-4">
                                                    <div class="row g-3">
                                                        <div class="col-md-6">
                                                            <h5 class="mb-3">iyzico Ayarları</h5>
                                                            <div class="mb-3">
                                                                <label class="form-label">API Anahtarı</label>
                                                                <input type="text" class="form-control" name="iyzico_api_key" value="<?= htmlspecialchars($ayarlar['iyzico_api_key']) ?>">
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label">Güvenlik Anahtarı</label>
                                                                <input type="text" class="form-control" name="iyzico_secret_key" value="<?= htmlspecialchars($ayarlar['iyzico_secret_key']) ?>">
                                                            </div>
                                                            <div class="form-check form-switch mb-3">
                                                                <input class="form-check-input" type="checkbox" name="iyzico_test_modu" id="iyzicoTestSwitch" <?= $ayarlar['iyzico_test_modu'] == 1 ? 'checked' : '' ?>>
                                                                <label class="form-check-label">Test Modu</label>
                                                            </div>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <h5>PayTR Ayarları</h5>
                                                            <div class="mb-3">
                                                                <label class="form-label">Merchant ID</label>
                                                                <input type="text" class="form-control" name="paytr_merchant_id" value="<?= htmlspecialchars($ayarlar['paytr_merchant_id']) ?>">
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label">Merchant Key</label>
                                                                <input type="text" class="form-control" name="paytr_merchant_key" value="<?= htmlspecialchars($ayarlar['paytr_merchant_key']) ?>">
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label">Merchant Salt</label>
                                                                <input type="text" class="form-control" name="paytr_merchant_salt" value="<?= htmlspecialchars($ayarlar['paytr_merchant_salt']) ?>">
                                                            </div>
                                                            <div class="form-check form-switch mb-3">
                                                                <input class="form-check-input" type="checkbox" name="paytr_test_modu" id="paytrTestSwitch" <?= $ayarlar['paytr_test_modu'] == 1 ? 'checked' : '' ?>>
                                                                <label class="form-check-label">Test Modu</label>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <div class="payment-method mb-4">
                                                    <h5>Aktif Sanal POS</h5>
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="radio" name="aktif_pos" id="iyzicoPOS" value="iyzico" <?= $ayarlar['aktif_pos'] == 'iyzico' ? 'checked' : '' ?>>
                                                        <label class="form-check-label" for="iyzicoPOS">
                                                            iyzico
                                                        </label>
                                                    </div>
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="radio" name="aktif_pos" id="paytrPOS" value="paytr" <?= $ayarlar['aktif_pos'] == 'paytr' ? 'checked' : '' ?>>
                                                        <label class="form-check-label" for="paytrPOS">
                                                            PayTR
                                                        </label>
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

                                    <!-- SMS Ayarları -->
                                    <div class="tab-pane fade" id="sms" role="tabpanel">
                                        <form class="row g-3" method="POST">
                                            <input type="hidden" name="sms_ayarlari" value="1">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                            <div class="payment-method mb-4">
                                                <div class="d-flex justify-content-between align-items-center mb-3">
                                                    <h5 class="mb-0">SMS Bildirimleri</h5>
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input" type="checkbox" name="sms_bildirim" id="smsSwitch" <?= $ayarlar['sms_bildirim'] == 1 ? 'checked' : '' ?>>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="payment-method">
                                                        <h5>NetGSM Ayarları</h5>
                                                        <div class="mb-3">
                                                            <label class="form-label">Kullanıcı Adı</label>
                                                            <input type="text" class="form-control" name="netgsm_kullanici" value="<?= htmlspecialchars($ayarlar['netgsm_kullanici']) ?>">
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Şifre</label>
                                                            <input type="password" class="form-control" name="netgsm_sifre" value="<?= htmlspecialchars($ayarlar['netgsm_sifre']) ?>">
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Başlık</label>
                                                            <input type="text" class="form-control" name="netgsm_baslik" value="<?= htmlspecialchars($ayarlar['netgsm_baslik']) ?>">
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="payment-method">
                                                        <h5>İleti Merkezi Ayarları</h5>
                                                        <div class="mb-3">
                                                            <label class="form-label">Kullanıcı Adı</label>
                                                            <input type="text" class="form-control" name="iletimerkezi_kullanici" value="<?= htmlspecialchars($ayarlar['iletimerkezi_kullanici']) ?>">
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Şifre</label>
                                                            <input type="password" class="form-control" name="iletimerkezi_sifre" value="<?= htmlspecialchars($ayarlar['iletimerkezi_sifre']) ?>">
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Başlık</label>
                                                            <input type="text" class="form-control" name="iletimerkezi_baslik" value="<?= htmlspecialchars($ayarlar['iletimerkezi_baslik']) ?>">
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <div class="payment-method">
                                                        <h5>Aktif SMS Servisi</h5>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="aktif_sms" id="netgsmRadio" value="netgsm" <?= $ayarlar['aktif_sms'] == 'netgsm' ? 'checked' : '' ?>>
                                                            <label class="form-check-label" for="netgsmRadio">
                                                                NetGSM
                                                            </label>
                                                        </div>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="aktif_sms" id="iletimerkeziRadio" value="iletimerkezi" <?= $ayarlar['aktif_sms'] == 'iletimerkezi' ? 'checked' : '' ?>>
                                                            <label class="form-check-label" for="iletimerkeziRadio">
                                                                İleti Merkezi
                                                            </label>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <button type="submit" class="btn btn-primary">
                                                        <i class="bi bi-check-circle me-2"></i>Kaydet
                                                    </button>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Banka Hesabı Modal -->
    <div class="modal fade" id="bankModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Banka Hesabı Ekle/Düzenle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="bankForm" method="POST">
                    <input type="hidden" name="banka_hesabi" value="1">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Banka Seçin</label>
                            <select class="form-select" name="banka_adi" required>
                                <option value="">Banka Seçin</option>
                                <option value="Garanti">Garanti Bankası</option>
                                <option value="Isbank">İş Bankası</option>
                                <option value="Ziraat">Ziraat Bankası</option>
                                <option value="Akbank">Akbank</option>
                                <option value="Yapikredi">Yapı Kredi</option>
                                <option value="Vakifbank">VakıfBank</option>
                                <option value="Halkbank">HalkBank</option>
                                <option value="TEB">TEB</option>
                                <option value="QNB">QNB Finansbank</option>
                                <option value="Denizbank">DenizBank</option>
                                <option value="TurkiyeFinans">Türkiye Finans</option>
                                <option value="Albaraka">Albaraka</option>
                                <option value="Anadolubank">Anadolu Bank</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Hesap Sahibi</label>
                            <input type="text" class="form-control" name="hesap_sahibi" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">IBAN</label>
                            <input type="text" class="form-control" name="iban" required placeholder="TR__ ____ ____ ____ ____ ____ __">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Şube Kodu</label>
                            <input type="text" class="form-control" name="sube_kodu" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Hesap No</label>
                            <input type="text" class="form-control" name="hesap_no" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-circle me-2"></i>Kaydet
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="js/main.js"></script>
    <script>
        // Banka hesabı silme fonksiyonu
        function silHesap(id) {
            Swal.fire({
                title: 'Emin misiniz?',
                text: "Bu banka hesabını silmek istediğinize emin misiniz?",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Evet, sil!',
                cancelButtonText: 'İptal',
                showLoaderOnConfirm: true,
                preConfirm: () => {
                    const formData = new FormData();
                    formData.append('banka_hesabi_sil', '1');
                    formData.append('hesap_id', id);
                    formData.append('csrf_token', '<?= $_SESSION['csrf_token'] ?>');

                    return fetch(window.location.href, {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => {
                        if (!response.ok) {
                            throw new Error('Silme işlemi başarısız oldu');
                        }
                        return response.text();
                    })
                    .catch(error => {
                        Swal.showValidationMessage(`Hata: ${error.message}`);
                    });
                },
                allowOutsideClick: () => !Swal.isLoading()
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Silindi!',
                        text: 'Banka hesabı başarıyla silindi.',
                        showConfirmButton: false,
                        timer: 1500
                    }).then(() => {
                        window.location.reload();
                    });
                }
            });
        }

        // Banka hesabı düzenleme fonksiyonu
        function duzenleHesap(id) {


            // AJAX ile hesap bilgilerini getir
            fetch('ajax/get_banka_hesabi.php?id=' + id + '&csrf_token=<?= $_SESSION['csrf_token'] ?>')
                .then(response => response.json())
                .then(data => {

                    if(data.success) {
                        // Modal başlığını güncelle
                        document.querySelector('.modal-title').textContent = 'Banka Hesabı Düzenle';
                        
                        // Modal'ı aç ve bilgileri doldur
                        var modal = document.querySelector('#bankModal');
                        modal.querySelector('[name="banka_adi"]').value = data.hesap.banka_adi;
                        modal.querySelector('[name="hesap_sahibi"]').value = data.hesap.hesap_sahibi;
                        modal.querySelector('[name="iban"]').value = data.hesap.iban;
                        modal.querySelector('[name="sube_kodu"]').value = data.hesap.sube_kodu;
                        modal.querySelector('[name="hesap_no"]').value = data.hesap.hesap_no;
                        
                        // Hesap ID'sini gizli input'a ekle
                        var hiddenInput = document.createElement('input');
                        hiddenInput.type = 'hidden';
                        hiddenInput.name = 'hesap_id';
                        hiddenInput.value = id;
                        modal.querySelector('form').appendChild(hiddenInput);
                        
                        // Modal'ı göster
                        var modalInstance = new bootstrap.Modal(modal);
                        modalInstance.show();
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Hata!',
                            text: 'Hesap bilgileri alınamadı.',
                            confirmButtonText: 'Tamam'
                        });
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: 'Bir hata oluştu.',
                        confirmButtonText: 'Tamam'
                    });
                });
        }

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

            // Modal kapandığında formu sıfırla
            document.getElementById('bankModal').addEventListener('hidden.bs.modal', function () {
                document.getElementById('bankForm').reset();
                // Gizli hesap_id input'unu kaldır
                var hiddenInput = document.querySelector('[name="hesap_id"]');
                if(hiddenInput) hiddenInput.remove();
                // Modal başlığını sıfırla
                document.querySelector('.modal-title').textContent = 'Banka Hesabı Ekle';
            });

            // Form submit işlemi
            document.getElementById('bankForm').addEventListener('submit', function(e) {
                e.preventDefault();
                
                // IBAN format kontrolü
                const iban = this.querySelector('[name="iban"]').value.replace(/\s/g, '');
                if (!/^TR[0-9]{24}$/.test(iban)) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: 'Lütfen geçerli bir IBAN numarası giriniz.',
                        confirmButtonText: 'Tamam'
                    });
                    return false;
                }

                // IBAN algoritma kontrolü
                function isValidIBAN(iban) {
                    // Basit format kontrolü
                    if (!/^TR[0-9]{24}$/.test(iban)) {
                        return false;
                    }
                    return true;
                }

                if (!isValidIBAN(iban)) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: 'Girdiğiniz IBAN numarası geçersiz. Lütfen kontrol ediniz.',
                        confirmButtonText: 'Tamam'
                    });
                    return false;
                }

                // Form verilerini al
                const formData = new FormData(this);
                const isUpdate = formData.has('hesap_id');

                // Form gönder
                fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.text())
                .then(html => {
                    // Modal'ı kapat
                    const modal = bootstrap.Modal.getInstance(document.getElementById('bankModal'));
                    modal.hide();
                    
                    // Başarılı mesajı göster
                    Swal.fire({
                        icon: 'success',
                        title: 'Başarılı!',
                        text: isUpdate ? 'Banka hesabı güncellendi.' : 'Banka hesabı eklendi.',
                        showConfirmButton: false,
                        timer: 1500
                    }).then(() => {
                        // Sayfayı yenile
                        window.location.reload();
                    });
                })
                .catch(error => {
                    console.error('Error:', error);
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: 'Bir hata oluştu. Lütfen tekrar deneyin.',
                        confirmButtonText: 'Tamam'
                    });
                });
            });

            // IBAN formatla
            document.querySelector('[name="iban"]').addEventListener('input', function(e) {
                // Sadece rakamları ve harfleri al, büyük harfe çevir
                let value = e.target.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
                
                // Eğer TR ile başlamıyorsa ve 2 karakterden uzunsa, TR ekle
                if (!value.startsWith('TR') && value.length > 0) {
                    value = 'TR' + value;
                }
                
                // Maksimum 26 karakter (TR dahil)
                if (value.length > 26) {
                    value = value.slice(0, 26);
                }

                // Boşlukları ekle (TR12 3456 ...)
                if (value.length > 0) {
                    value = value.match(/.{1,4}/g).join(' ');
                }
                
                e.target.value = value;
                
                // IBAN uzunluk kontrolü (26 karakter + 6 boşluk = 32)
                const cleanValue = value.replace(/\s/g, '');
                if (cleanValue.length === 26) {
                    e.target.classList.remove('is-invalid');
                    e.target.classList.add('is-valid');
                } else {
                    e.target.classList.remove('is-valid');
                    if (value.length > 0) {
                        e.target.classList.add('is-invalid');
                    } else {
                        e.target.classList.remove('is-invalid');
                    }
                }
            });
        });
    </script>
</body>
</html>
