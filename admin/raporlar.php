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

// Toplam Satış
$sql_toplam_satis = "SELECT COALESCE(SUM(toplam_tutar), 0) as toplam_satis,
                     COUNT(*) as siparis_sayisi,
                     COALESCE(AVG(toplam_tutar), 0) as ortalama_siparis
                     FROM siparisler 
                     WHERE siparis_durumu = 'teslim_edildi'";
$stmt = $db->prepare($sql_toplam_satis);
$stmt->execute();
$satis_ozeti = $stmt->fetch();

// Yeni Müşteri Sayısı
$sql_yeni_musteriler = "SELECT COUNT(*) as yeni_musteri FROM musteriler";
$stmt = $db->prepare($sql_yeni_musteriler);
$stmt->execute();
$yeni_musteriler = $stmt->fetch();

// Önceki dönem karşılaştırması için (son 30 gün vs önceki 30 gün)
$son_30_gun = date('Y-m-d', strtotime('-30 days'));
$onceki_30_gun = date('Y-m-d', strtotime('-60 days'));

$sql_onceki_donem = "SELECT 
    (SELECT COALESCE(SUM(toplam_tutar), 0) FROM siparisler WHERE siparis_tarihi >= :son_30_gun AND siparis_durumu = 'teslim_edildi') as son_donem_satis,
    (SELECT COALESCE(SUM(toplam_tutar), 0) FROM siparisler WHERE siparis_tarihi BETWEEN :onceki_30_gun AND :son_30_gun AND siparis_durumu = 'teslim_edildi') as onceki_donem_satis,
    (SELECT COUNT(*) FROM siparisler WHERE siparis_tarihi >= :son_30_gun AND siparis_durumu = 'teslim_edildi') as son_donem_siparis,
    (SELECT COUNT(*) FROM siparisler WHERE siparis_tarihi BETWEEN :onceki_30_gun AND :son_30_gun AND siparis_durumu = 'teslim_edildi') as onceki_donem_siparis,
    (SELECT COUNT(*) FROM musteriler WHERE kayit_tarihi >= :son_30_gun) as son_donem_musteri,
    (SELECT COUNT(*) FROM musteriler WHERE kayit_tarihi BETWEEN :onceki_30_gun AND :son_30_gun) as onceki_donem_musteri";
$stmt = $db->prepare($sql_onceki_donem);
$stmt->execute(['son_30_gun' => $son_30_gun, 'onceki_30_gun' => $onceki_30_gun]);
$donem_karsilastirma = $stmt->fetch();

// Artış/Azalış Yüzdeleri Hesaplama
$satis_degisim = $donem_karsilastirma['onceki_donem_satis'] > 0 ? 
    (($donem_karsilastirma['son_donem_satis'] - $donem_karsilastirma['onceki_donem_satis']) / $donem_karsilastirma['onceki_donem_satis']) * 100 : 0;
$siparis_degisim = $donem_karsilastirma['onceki_donem_siparis'] > 0 ? 
    (($donem_karsilastirma['son_donem_siparis'] - $donem_karsilastirma['onceki_donem_siparis']) / $donem_karsilastirma['onceki_donem_siparis']) * 100 : 0;
$musteri_degisim = $donem_karsilastirma['onceki_donem_musteri'] > 0 ? 
    (($donem_karsilastirma['son_donem_musteri'] - $donem_karsilastirma['onceki_donem_musteri']) / $donem_karsilastirma['onceki_donem_musteri']) * 100 : 0;

// En Çok Satan Ürünler
$sql_cok_satanlar = "SELECT u.urun_id, u.urun_adi, 
                     COUNT(sd.urun_id) as satis_adedi,
                     SUM(sd.toplam_fiyat) as toplam_tutar
                     FROM urunler u
                     INNER JOIN siparis_detaylari sd ON u.urun_id = sd.urun_id
                     INNER JOIN siparisler s ON sd.siparis_id = s.siparis_id
                     WHERE s.siparis_durumu = 'teslim_edildi'
                     GROUP BY u.urun_id
                     ORDER BY satis_adedi DESC
                     LIMIT 5";
$stmt = $db->prepare($sql_cok_satanlar);
$stmt->execute();
$cok_satanlar = $stmt->fetchAll();

// En İyi Müşteriler
$sql_en_iyi_musteriler = "SELECT 
                          CASE 
                              WHEN m.musteri_id IS NOT NULL THEN m.ad_soyad
                              ELSE mm.ad_soyad
                          END as musteri_adi,
                          COUNT(s.siparis_id) as siparis_sayisi,
                          SUM(s.toplam_tutar) as toplam_harcama
                          FROM siparisler s
                          LEFT JOIN musteriler m ON s.musteri_id = m.musteri_id
                          LEFT JOIN misafir_musteriler mm ON s.misafir_id = mm.misafir_id
                          WHERE s.siparis_durumu = 'teslim_edildi'
                          GROUP BY CASE 
                              WHEN m.musteri_id IS NOT NULL THEN m.musteri_id
                              ELSE mm.misafir_id
                          END
                          ORDER BY toplam_harcama DESC
                          LIMIT 5";
$stmt = $db->prepare($sql_en_iyi_musteriler);
$stmt->execute();
$en_iyi_musteriler = $stmt->fetchAll();

// Kategori Dağılımı
$sql_kategori_dagilimi = "SELECT k.kategori_adi, COUNT(DISTINCT sd.detay_id) as satis_adedi
                          FROM kategoriler k
                          INNER JOIN urun_kategoriler uk ON k.kategori_id = uk.kategori_id
                          INNER JOIN urunler u ON uk.urun_id = u.urun_id
                          INNER JOIN siparis_detaylari sd ON u.urun_id = sd.urun_id
                          INNER JOIN siparisler s ON sd.siparis_id = s.siparis_id
                          WHERE s.siparis_durumu = 'teslim_edildi'
                          GROUP BY k.kategori_id, k.kategori_adi
                          ORDER BY satis_adedi DESC";
$stmt = $db->prepare($sql_kategori_dagilimi);
$stmt->execute();
$kategori_dagilimi = $stmt->fetchAll();

// Günlük Satış Grafiği için Veriler (son 30 gün)
$sql_gunluk_satislar = "SELECT DATE(siparis_tarihi) as tarih, 
                        SUM(toplam_tutar) as gunluk_satis
                        FROM siparisler
                        WHERE siparis_tarihi >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                        AND siparis_durumu = 'teslim_edildi'
                        GROUP BY DATE(siparis_tarihi)
                        ORDER BY tarih DESC";
$stmt = $db->prepare($sql_gunluk_satislar);
$stmt->execute();
$gunluk_satislar = $stmt->fetchAll();

// Tarihleri Türkçe formatlama
$formatli_tarihler = array();
$formatli_satislar = array();
foreach (array_reverse($gunluk_satislar) as $satis) {
    $tarih = new DateTime($satis['tarih']);
    $formatli_tarihler[] = $tarih->format('d.m');
    $formatli_satislar[] = $satis['gunluk_satis'];
}

?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Raporlar - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <link rel="stylesheet" href="css/style.css">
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
            <div class="content">
                <!-- Özet Kartlar -->
                <div class="row g-4 mb-4">
                    <div class="col-md-3">
                        <div class="card dashboard-card">
                            <div class="card-body">
                                <div class="d-flex align-items-center">
                                    <div class="card-icon bg-light-purple">
                                        <i class="bi bi-shop text-purple"></i>
                                    </div>
                                    <div class="ms-3">
                                        <div class="card-label">Toplam Satış</div>
                                        <div class="card-value">₺<?php echo number_format($satis_ozeti['toplam_satis'], 2); ?></div>
                                        <div class="card-trend <?php echo $satis_degisim >= 0 ? 'up' : 'down'; ?>">
                                            <i class="bi bi-arrow-<?php echo $satis_degisim >= 0 ? 'up' : 'down'; ?>"></i>
                                            <?php echo abs(round($satis_degisim)); ?>% <?php echo $satis_degisim >= 0 ? 'artış' : 'düşüş'; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card dashboard-card">
                            <div class="card-body">
                                <div class="d-flex align-items-center">
                                    <div class="card-icon bg-light-blue">
                                        <i class="bi bi-cart-check text-blue"></i>
                                    </div>
                                    <div class="ms-3">
                                        <div class="card-label">Sipariş Sayısı</div>
                                        <div class="card-value"><?php echo $satis_ozeti['siparis_sayisi']; ?></div>
                                        <div class="card-trend <?php echo $siparis_degisim >= 0 ? 'up' : 'down'; ?>">
                                            <i class="bi bi-arrow-<?php echo $siparis_degisim >= 0 ? 'up' : 'down'; ?>"></i>
                                            <?php echo abs(round($siparis_degisim)); ?>% <?php echo $siparis_degisim >= 0 ? 'artış' : 'düşüş'; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card dashboard-card">
                            <div class="card-body">
                                <div class="d-flex align-items-center">
                                    <div class="card-icon bg-light-orange">
                                        <i class="bi bi-people text-orange"></i>
                                    </div>
                                    <div class="ms-3">
                                        <div class="card-label">Yeni Müşteri</div>
                                        <div class="card-value"><?php echo $yeni_musteriler['yeni_musteri']; ?></div>
                                        <div class="card-trend <?php echo $musteri_degisim >= 0 ? 'up' : 'down'; ?>">
                                            <i class="bi bi-arrow-<?php echo $musteri_degisim >= 0 ? 'up' : 'down'; ?>"></i>
                                            <?php echo abs(round($musteri_degisim)); ?>% <?php echo $musteri_degisim >= 0 ? 'artış' : 'düşüş'; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card dashboard-card">
                            <div class="card-body">
                                <div class="d-flex align-items-center">
                                    <div class="card-icon bg-light-green">
                                        <i class="bi bi-bar-chart text-green"></i>
                                    </div>
                                    <div class="ms-3">
                                        <div class="card-label">Ortalama Sipariş</div>
                                        <div class="card-value">₺<?php echo number_format($satis_ozeti['ortalama_siparis'], 2); ?></div>
                                        <div class="card-trend <?php echo $satis_degisim >= 0 ? 'up' : 'down'; ?>">
                                            <i class="bi bi-arrow-<?php echo $satis_degisim >= 0 ? 'up' : 'down'; ?>"></i>
                                            <?php echo abs(round($satis_degisim)); ?>% <?php echo $satis_degisim >= 0 ? 'artış' : 'düşüş'; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Grafikler -->
                <div class="row g-4 mb-4">
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">Satış Grafiği</h5>
                            </div>
                            <div class="card-body">
                                <canvas id="satisGrafigi" height="300"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">Kategori Dağılımı</h5>
                            </div>
                            <div class="card-body">
                                <canvas id="kategoriGrafigi" height="300"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tablo Raporları -->
                <div class="row g-4">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">En Çok Satan Ürünler</h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Ürün</th>
                                                <th>Satış Adedi</th>
                                                <th>Toplam Tutar</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($cok_satanlar as $urun): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($urun['urun_adi']); ?></td>
                                                <td><?php echo $urun['satis_adedi']; ?></td>
                                                <td>₺<?php echo number_format($urun['toplam_tutar'], 2); ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">En İyi Müşteriler</h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Müşteri</th>
                                                <th>Sipariş Sayısı</th>
                                                <th>Toplam Harcama</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($en_iyi_musteriler as $musteri): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($musteri['musteri_adi']); ?></td>
                                                <td><?php echo $musteri['siparis_sayisi']; ?></td>
                                                <td>₺<?php echo number_format($musteri['toplam_harcama'], 2); ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="js/main.js"></script>
    <script>
        // Rapor indirme fonksiyonu
        function raporIndir(tip) {
            const tarihAraligi = document.getElementById('tarihAraligi').value;
            const [baslangic, bitis] = tarihAraligi.split(' - ');
            
            // AJAX isteği ile raporu indir
            fetch(`rapor_indir.php?tip=${tip}&baslangic=${baslangic}&bitis=${bitis}`)
                .then(response => response.blob())
                .then(blob => {
                    const url = window.URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = `${tip}_raporu_${baslangic}_${bitis}.xlsx`;
                    document.body.appendChild(a);
                    a.click();
                    window.URL.revokeObjectURL(url);
                    document.body.removeChild(a);
                })
                .catch(error => {
                    console.error('Rapor indirme hatası:', error);
                    alert('Rapor indirilirken bir hata oluştu!');
                });
        }

        // Sayfa yüklendiğinde çalışacak kodlar
        document.addEventListener('DOMContentLoaded', function() {
            // İndir butonlarına tıklama olaylarını ekle
            const indirButonlari = document.querySelectorAll('.btn-outline-primary');
            indirButonlari.forEach(buton => {
                buton.addEventListener('click', function() {
                    const tip = this.closest('.card').querySelector('.card-title').textContent.toLowerCase().replace(/\s+/g, '_');
                    raporIndir(tip);
                });
            });
        });
    </script>
    <script>
    // Satış Grafiği
    const satisCtx = document.getElementById('satisGrafigi').getContext('2d');
    const satisGrafigi = new Chart(satisCtx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($formatli_tarihler); ?>,
            datasets: [{
                label: 'Günlük Satış',
                data: <?php echo json_encode($formatli_satislar); ?>,
                borderColor: 'rgb(75, 192, 192)',
                backgroundColor: 'rgba(75, 192, 192, 0.1)',
                tension: 0.3,
                fill: true,
                pointRadius: 4,
                pointBackgroundColor: 'rgb(75, 192, 192)',
                pointBorderColor: '#fff',
                pointBorderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                title: {
                    display: true,
                    text: 'Son 30 Günlük Satış Grafiği',
                    font: {
                        size: 16
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return '₺' + value.toLocaleString('tr-TR');
                        }
                    }
                },
                x: {
                    grid: {
                        display: false
                    }
                }
            }
        }
    });

    // Kategori Dağılımı Grafiği
    const kategoriCtx = document.getElementById('kategoriGrafigi').getContext('2d');
    const kategoriGrafigi = new Chart(kategoriCtx, {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode(array_column($kategori_dagilimi, 'kategori_adi')); ?>,
            datasets: [{
                data: <?php echo json_encode(array_column($kategori_dagilimi, 'satis_adedi')); ?>,
                backgroundColor: [
                    'rgb(255, 99, 132)',
                    'rgb(54, 162, 235)',
                    'rgb(255, 206, 86)',
                    'rgb(75, 192, 192)',
                    'rgb(153, 102, 255)'
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false
        }
    });
    </script>
</body>
</html>
