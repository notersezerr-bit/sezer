<?php
session_start();
require_once '../admin/includes/db.php';

if (!isset($_SESSION['kurye_id'])) {
    header("Location: giris.php");
    exit;
}

if (!isset($_GET['siparis_id'])) {
    header("Location: index.php");
    exit;
}

try {
    $siparis_id = (int)$_GET['siparis_id'];
    $kurye_id = $_SESSION['kurye_id'];

    // Debug için hata mesajlarını loglayalım
    error_log("Sipariş ID: " . $siparis_id);
    error_log("Kurye ID: " . $kurye_id);

    // Önce sipariş bilgilerini alalım
    $siparis_stmt = $db->prepare("
        SELECT s.*, ks.atama_tarihi
        FROM siparisler s 
        INNER JOIN kurye_siparisler ks ON s.siparis_id = ks.siparis_id 
        WHERE s.siparis_id = ? AND ks.kurye_id = ?
        LIMIT 1
    ");
    $siparis_stmt->execute([$siparis_id, $kurye_id]);
    $siparis = $siparis_stmt->fetch(PDO::FETCH_ASSOC);

    // Debug için sipariş bilgilerini loglayalım
    error_log("Sipariş Bilgileri: " . print_r($siparis, true));

    if (!$siparis) {
        error_log("Sipariş bulunamadı veya bu kuryeye ait değil!");
        header("Location: index.php?hata=siparis_bulunamadi");
        exit;
    }

    // Sipariş ürünlerini alalım
    $urunler_stmt = $db->prepare("
        SELECT 
            u.urun_adi, 
            sd.adet, 
            sd.birim_fiyat,
            sd.teslimat_saat,
            sd.toplam_fiyat
        FROM siparis_detaylari sd
        INNER JOIN urunler u ON sd.urun_id = u.urun_id
        WHERE sd.siparis_id = ?
    ");
    $urunler_stmt->execute([$siparis_id]);
    $siparis_urunler = $urunler_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Debug için ürün bilgilerini loglayalım
    error_log("Ürün Bilgileri: " . print_r($siparis_urunler, true));

} catch (PDOException $e) {
    error_log("Sipariş detay hatası: " . $e->getMessage());
    header("Location: index.php?hata=sistem_hatasi");
    exit;
}

// Debug için session bilgilerini kontrol edelim
error_log("Session bilgileri: " . print_r($_SESSION, true));
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sipariş Detayı - #<?= htmlspecialchars($siparis['siparis_kodu']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f5f5f5;
            padding-bottom: 80px;
        }
        .navbar {
            background-color: #6f42c1;
            box-shadow: 0 2px 10px rgba(111, 66, 193, 0.2);
        }
        .navbar-brand, .nav-link {
            color: white !important;
        }
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 0 20px rgba(0,0,0,0.05);
            margin-bottom: 20px;
            transition: transform 0.2s;
        }
        .card:hover {
            transform: translateY(-2px);
        }
        .musteri-bilgi {
            background-color: white;
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 20px;
            box-shadow: 0 0 20px rgba(0,0,0,0.05);
        }
        .urun-listesi {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 15px;
        }
        .urun-item {
            background-color: white;
            padding: 15px;
            margin-bottom: 15px;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.03);
            transition: transform 0.2s;
        }
        .urun-item:hover {
            transform: translateY(-2px);
        }
        .fixed-bottom {
            background-color: white;
            padding: 20px;
            box-shadow: 0 -5px 20px rgba(0,0,0,0.08);
        }
        .btn-kart, .btn-nakit {
            padding: 12px 25px;
            border-radius: 12px;
            font-weight: 500;
            transition: all 0.3s;
            width: 48%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .btn-kart {
            background-color: #6f42c1;
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 12px;
            font-weight: 500;
            transition: all 0.3s;
            width: 48%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 4px 15px rgba(111, 66, 193, 0.2);
        }
        .btn-kart:hover {
            background-color: #5a32a3;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(111, 66, 193, 0.3);
        }
        .btn-nakit {
            background-color: #198754;
            color: white;
            border: none;
        }
        .btn-kart:hover, .btn-nakit:hover {
            transform: translateY(-2px);
            color: white;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .toplam-tutar {
            font-size: 1.3rem;
            font-weight: 600;
            color: #6f42c1;
        }
        .badge {
            padding: 10px 15px;
            font-size: 0.9rem;
            border-radius: 8px;
            font-weight: 500;
        }
        .btn-outline-primary {
            border-radius: 10px;
            padding: 8px 20px;
            transition: all 0.3s;
            color: #6f42c1;
            border-color: #6f42c1;
        }
        .btn-outline-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(111, 66, 193, 0.2);
            background-color: #6f42c1;
            border-color: #6f42c1;
        }
        .text-primary {
            color: #6f42c1 !important;
        }
        .text-muted {
            color: #6c757d !important;
        }
        .bg-light {
            background-color: #f8f9fa !important;
            border-radius: 8px;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg mb-4">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center" href="index.php">
                <i class="bi bi-arrow-left me-2"></i> Anasayfa
            </a>
            <div class="navbar-text text-white fw-500">
                Sipariş #<?= htmlspecialchars($siparis['siparis_kodu']) ?>
            </div>
            <div style="width: 40px;"></div>
        </div>
    </nav>

    <div class="container mb-5">
        <!-- Müşteri Bilgileri -->
        <div class="musteri-bilgi">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="mb-1 fw-600"><?= htmlspecialchars($siparis['alici_ad_soyad']) ?></h5>
                    <p class="mb-1 text-muted"><i class="bi bi-telephone me-1"></i><?= htmlspecialchars($siparis['teslimat_telefon']) ?></p>
                </div>
                <a href="tel:<?= htmlspecialchars($siparis['teslimat_telefon']) ?>" class="btn btn-outline-primary">
                    <i class="bi bi-telephone-fill"></i> Alıcıyı Ara
                </a>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                <p class="mb-1 text-muted" style="font-size:11px; width: 180px;"><i class="bi bi-geo-fill me-1"></i> <?= htmlspecialchars($siparis['teslimat_adresi']) ?></p>
                </div>
                <a href="https://www.google.com/maps/search/?api=1&query=<?= urlencode($siparis['teslimat_adresi']) ?>" target="_blank" class="btn btn-outline-primary" style="font-size:12.5px;">
                    <i class="bi bi-geo-fill"></i> Harita'da Bak
                </a>
            </div>
        </div>

        <!-- Ürün Listesi -->
        <div class="urun-listesi">
            <?php foreach ($siparis_urunler as $urun): ?>
            <div class="urun-item">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="mb-2 fw-600"><?= htmlspecialchars($urun['urun_adi']) ?></h6>
                        <div class="d-flex align-items-center text-muted">
                            <i class="bi bi-box me-1"></i>
                            <small><?= $urun['adet'] ?> Adet</small>
                        </div>
                        <?php if (!empty($urun['teslimat_saat'])): ?>
                        <div class="mt-2">
                            <small class="text-primary">
                                <i class="bi bi-clock me-1"></i>
                                <?= htmlspecialchars($urun['teslimat_saat']) ?>
                            </small>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="text-end">
                        <div class="fw-bold fs-5 text-primary"><?= number_format($urun['toplam_fiyat'], 2, ',', '.') ?> ₺</div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Sabit Footer -->
    <div class="fixed-bottom">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="fs-5">Toplam Tutar:</span>
                <span class="toplam-tutar"><?= number_format($siparis['toplam_tutar'], 2, ',', '.') ?> ₺</span>
            </div>
            <?php if ($siparis['siparis_durumu'] == 'yolda'): ?>
            <div class="d-flex justify-content-between">
                <a href="index.php" class="btn-kart text-decoration-none">
                    <i class="bi bi-arrow-left"></i> Geri Dön
                </a>
                <button type="button" class="btn-nakit" onclick="teslimat_tamamla(<?= $siparis['siparis_id'] ?>)">
                    <i class="bi bi-check2-circle"></i> Teslimatı Tamamla
                </button>
            </div>
            <?php else: ?>
            <div class="text-center">
                <span class="badge <?php 
                    switch($siparis['siparis_durumu']) {
                        case 'beklemede':
                            echo 'bg-warning';
                            break;
                        case 'hazirlaniyor':
                            echo 'bg-info';
                            break;
                        case 'teslim_edildi':
                            echo 'bg-success';
                            break;
                        case 'iptal_edildi':
                            echo 'bg-danger';
                            break;
                    }
                ?>">
                    <i class="bi bi-<?php 
                    switch($siparis['siparis_durumu']) {
                        case 'beklemede':
                            echo 'clock';
                            break;
                        case 'hazirlaniyor':
                            echo 'gear';
                            break;
                        case 'teslim_edildi':
                            echo 'check2-circle';
                            break;
                        case 'iptal_edildi':
                            echo 'x-circle';
                            break;
                    }
                    ?> me-1"></i>
                    <?php 
                    switch($siparis['siparis_durumu']) {
                        case 'beklemede':
                            echo 'Beklemede';
                            break;
                        case 'hazirlaniyor':
                            echo 'Hazırlanıyor';
                            break;
                        case 'teslim_edildi':
                            echo 'Teslim Edildi';
                            break;
                        case 'iptal_edildi':
                            echo 'İptal Edildi';
                            break;
                    }
                    ?>
                </span>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.all.min.js"></script>
    <script>
        function teslimat_tamamla(siparis_id) {
            Swal.fire({
                title: 'Teslim Alan Kişi',
                input: 'text',
                inputLabel: 'Siparişi teslim alan kişinin adını giriniz',
                inputPlaceholder: 'Teslim alan kişi...',
                showCancelButton: true,
                confirmButtonText: 'Teslimatı Tamamla',
                cancelButtonText: 'İptal',
                confirmButtonColor: '#198754',
                cancelButtonColor: '#6c757d',
                inputValidator: (value) => {
                    if (!value) {
                        return 'Teslim alan kişi bilgisi gereklidir!'
                    }
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    fetch('siparis_durum_guncelle.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `siparis_id=${siparis_id}&durum=teslim_edildi&teslim_alan=${encodeURIComponent(result.value)}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                title: 'Başarılı!',
                                text: 'Teslimat başarıyla tamamlandı.',
                                icon: 'success',
                                confirmButtonColor: '#198754'
                            }).then(() => {
                                window.location.href = 'index.php';
                            });
                        } else {
                            Swal.fire('Hata!', data.message, 'error');
                        }
                    })
                    .catch(error => {
                        Swal.fire('Hata!', 'İşlem sırasında bir hata oluştu.', 'error');
                    });
                }
            });
        }
    </script>
</body>
</html> 