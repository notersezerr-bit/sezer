<?php
session_start();
require_once '../admin/includes/db.php';

// Oturum kontrolü
if (!isset($_SESSION['kurye_id'])) {
    header("Location: giris.php");
    exit;
}

// Kurye bilgilerini al
$kurye_id = $_SESSION['kurye_id'];
try {
    $stmt = $db->prepare("SELECT * FROM kuryeler WHERE id = ?");
    $stmt->execute([$kurye_id]);
    $kurye = $stmt->fetch(PDO::FETCH_ASSOC);

    // Kurye siparişlerini al
    $siparis_stmt = $db->prepare("
        SELECT s.*, ks.atama_tarihi, s.teslimat_telefon 
        FROM siparisler s 
        INNER JOIN kurye_siparisler ks ON s.siparis_id = ks.siparis_id 
        WHERE ks.kurye_id = ? 
        ORDER BY ks.atama_tarihi DESC
    ");
    $siparis_stmt->execute([$kurye_id]);
    $siparisler = $siparis_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $hata = "Veriler alınırken bir hata oluştu!";
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kurye Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.min.css" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.4/html5-qrcode.min.js" integrity="sha512-k/KAe4Yff9EUdYI5/IAHlwUswqeipP+Cp5qnrsUjTPCgl51La2/JhyyjNciztD7mWNKLSXci48m7cctATKfLlQ==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f5f5f5;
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
        .card-header {
            background: none;
            border-bottom: 1px solid rgba(0,0,0,0.05);
            padding: 20px;
        }
        .nav-tabs {
            border: none;
            gap: 10px;
        }
        .nav-tabs .nav-link {
            border: none;
            color: #6c757d;
            font-weight: 500;
            padding: 10px 20px;
            border-radius: 10px;
            transition: all 0.3s;
            white-space: nowrap;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .nav-tabs .nav-link i {
            font-size: 1.1rem;
            color: #6f42c1;
            border: 2px solid #6f42c1;
            border-radius: 50%;
            width: 28px;
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
        }
        .nav-tabs .nav-link:hover {
            background-color: #f8f9fa;
        }
        .nav-tabs .nav-link.active {
            background-color: #f8f9fa;
            color: #6f42c1;
        }
        .nav-tabs .nav-link.active i {
            background: #6f42c1;
            color: white;
        }
        .badge {
            padding: 6px 12px;
            border-radius: 8px;
            font-weight: 500;
        }
        .btn-group .btn {
            border-radius: 10px !important;
            margin: 0 2px;
            padding: 8px 15px;
            transition: all 0.3s;
        }
        .btn-group .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .table {
            vertical-align: middle;
        }
        .table th {
            font-weight: 600;
            color: #495057;
            border-bottom: 2px solid #dee2e6;
        }
        .table td {
            padding: 15px 10px;
        }
        .quick-actions a:hover {
            transform: translateY(-2px);
            color: #fff !important;
        }
        .btn-outline-primary, .btn-outline-success, .btn-outline-danger {
            border-width: 2px;
        }
        .btn-outline-primary:hover, .btn-outline-success:hover, .btn-outline-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .btn-qr {
            background-color: #6f42c1;
            border: none;
            color: white;
            padding: 15px 30px;
            border-radius: 12px;
            font-weight: 500;
            transition: all 0.3s;
            box-shadow: 0 4px 15px rgba(111, 66, 193, 0.2);
        }
        .btn-qr:hover {
            background-color: #5a32a3;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(111, 66, 193, 0.3);
        }
        .qr-card {
            border: 2px dashed rgba(111, 66, 193, 0.2);
            background-color: rgba(111, 66, 193, 0.02);
        }
        .ozet-kartlar {
            display: flex;
            gap: 10px;
            margin-bottom: 1.5rem;
        }
        .ozet-kart {
            flex: 1;
            background: white;
            border-radius: 12px;
            padding: 15px;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            transition: all 0.3s;
        }
        .ozet-kart:hover {
            transform: translateY(-2px);
        }
        .ozet-kart h5 {
            font-size: 0.85rem;
            color: #6c757d;
            margin-bottom: 8px;
        }
        .ozet-kart h3 {
            font-size: 1.5rem;
            margin: 0;
            font-weight: 600;
        }
        @media (max-width: 768px) {
            .ozet-kartlar {
                margin: 0 -5px 1rem -5px;
            }
            .ozet-kart {
                padding: 10px;
                margin: 0 5px;
            }
            .ozet-kart h5 {
                font-size: 0.7rem;
                margin-bottom: 5px;
            }
            .ozet-kart h3 {
                font-size: 1.1rem;
            }
            .nav-tabs {
                gap: 5px;
            }
            .nav-tabs .nav-link {
                padding: 8px 12px;
                font-size: 0.9rem;
            }
            .nav-tabs .nav-link .tab-text {
                display: none;
            }
            .nav-tabs .nav-link .badge {
                margin-left: 0 !important;
                padding: 5px 8px;
                font-size: 0.8rem;
            }
            .nav-tabs .nav-link i {
                width: 24px;
                height: 24px;
                font-size: 0.9rem;
                margin-right: 0;
            }
            .table thead {
                display: none;
            }
            .table tbody tr {
                display: grid;
                grid-template-columns: auto 80px;
                grid-gap: 5px;
                padding: 10px;
                border-bottom: 1px solid #dee2e6;
                align-items: center;
            }
            .table td {
                padding: 0;
                border: none;
            }
            .table td:nth-child(1) { /* Sipariş No */
                font-weight: 600;
                font-size: 0.9rem;
                color: #6f42c1;
                grid-column: 1;
                grid-row: 1;
            }
            .table td:nth-child(2) { /* Alıcı */
                font-size: 0.85rem;
                grid-column: 1;
                grid-row: 2;
                display: flex;
                align-items: center;
            }
            .table td:nth-child(3) { /* Durum */
                grid-column: 2;
                grid-row: 1;
                text-align: right;
            }
            .table td:nth-child(4) { /* İşlemler */
                grid-column: 2;
                grid-row: 2;
                display: flex;
                justify-content: flex-end;
                gap: 5px;
            }
            .table .badge {
                font-size: 0.7rem;
                padding: 4px 8px;
            }
            .table .btn-group .btn {
                padding: 6px 12px;
            }
            .table .btn i {
                font-size: 0.9rem;
            }
        }
        .search-box {
            position: relative;
            margin-bottom: 1rem;
        }
        .search-box input {
            padding-left: 40px;
            border-radius: 10px;
            border: 1px solid #dee2e6;
            padding-top: 10px;
            padding-bottom: 10px;
        }
        .search-box i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
        }
        .search-box input:focus {
            border-color: #6f42c1;
            box-shadow: 0 0 0 0.25rem rgba(111, 66, 193, 0.25);
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark mb-4">
        <div class="container">
            <a class="navbar-brand" href="index.php">Kurye Paneli</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <button class="nav-link btn" data-bs-toggle="modal" data-bs-target="#qrModal">
                            <i class="bi bi-qr-code-scan"></i> QR Kod Okut
                        </button>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#">
                            <i class="bi bi-person"></i> <?= htmlspecialchars($kurye['ad']) ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="cikis.php">
                            <i class="bi bi-box-arrow-right"></i> Çıkış Yap
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container">
        <!-- Özet Kartları -->
        <div class="ozet-kartlar">
            <div class="ozet-kart">
                <h5>Aktif Siparişler</h5>
                <h3 class="text-primary">
                    <?= count(array_filter($siparisler, function($s) { return $s['siparis_durumu'] == 'beklemede' || $s['siparis_durumu'] == 'hazirlaniyor' || $s['siparis_durumu'] == 'yolda'; })) ?>
                </h3>
            </div>
            <div class="ozet-kart">
                <h5>Teslim Edilen</h5>
                <h3 class="text-success">
                    <?= count(array_filter($siparisler, function($s) { return $s['siparis_durumu'] == 'teslim_edildi'; })) ?>
                </h3>
            </div>
            <div class="ozet-kart">
                <h5>İptal Edilen</h5>
                <h3 class="text-danger">
                    <?= count(array_filter($siparisler, function($s) { return $s['siparis_durumu'] == 'iptal_edildi'; })) ?>
                </h3>
            </div>
        </div>

        <!-- QR Kod Okutma Butonu -->
        <div class="card qr-card mb-4">
            <div class="card-body d-flex align-items-center justify-content-between p-4">
                <div>
                    <h5 class="mb-1">Hızlı Sipariş Teslim Alma</h5>
                    <p class="text-muted mb-0">Siparişleri QR kod ile hızlıca teslim alabilirsiniz</p>
                </div>
                <button class="btn btn-lg btn-qr d-flex align-items-center gap-2" 
                        data-bs-toggle="modal" 
                        data-bs-target="#qrModal">
                    <i class="bi bi-qr-code-scan"></i>
                    QR Kod Okut
                </button>
            </div>
        </div>

        <!-- Sipariş Listesi -->
        <div class="card">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs" id="siparisTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="bekleyen-tab" data-bs-toggle="tab" data-bs-target="#bekleyen" type="button" role="tab">
                            <i class="bi bi-clock"></i>
                            <span class="tab-text" style="color: #6f42c1;">Bekleyen</span>
                            <span class="badge bg-primary ms-1">
                                <?= count(array_filter($siparisler, function($s) { 
                                    return $s['siparis_durumu'] == 'beklemede' || $s['siparis_durumu'] == 'hazirlaniyor' || $s['siparis_durumu'] == 'yolda'; 
                                })) ?>
                            </span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="teslim-tab" data-bs-toggle="tab" data-bs-target="#teslim" type="button" role="tab">
                            <i class="bi bi-check-circle"></i>
                            <span class="tab-text" style="color: #6f42c1;">Teslim</span>
                            <span class="badge bg-success ms-1">
                                <?= count(array_filter($siparisler, function($s) { return $s['siparis_durumu'] == 'teslim_edildi'; })) ?>
                            </span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="iptal-tab" data-bs-toggle="tab" data-bs-target="#iptal" type="button" role="tab">
                            <i class="bi bi-x-circle"></i>
                            <span class="tab-text" style="color: #6f42c1;">İptal</span>
                            <span class="badge bg-danger ms-1">
                                <?= count(array_filter($siparisler, function($s) { return $s['siparis_durumu'] == 'iptal_edildi'; })) ?>
                            </span>
                        </button>
                    </li>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content" id="siparisTabsContent">
                    <!-- Bekleyen Siparişler Tab -->
                    <div class="tab-pane fade show active" id="bekleyen" role="tabpanel">
                        <div class="search-box">
                            <i class="bi bi-search"></i>
                            <input type="text" class="form-control" id="searchInput" placeholder="Sipariş veya müşteri ara...">
                        </div>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Sipariş No</th>
                                        <th>Alıcı</th>
                                        <th>Durum</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($siparisler as $siparis): ?>
                                    <?php if ($siparis['siparis_durumu'] == 'beklemede' || $siparis['siparis_durumu'] == 'hazirlaniyor' || $siparis['siparis_durumu'] == 'yolda'): ?>
                                    <tr>
                                        <td>#<?= htmlspecialchars($siparis['siparis_kodu']) ?></td>
                                        <td>
                                            <i class="bi bi-person me-1 text-muted"></i>
                                            <?= htmlspecialchars($siparis['alici_ad_soyad']) ?>
                                        </td>
                                        <td>
                                            <?php
                                            $durum_class = '';
                                            $durum_text = '';
                                            switch($siparis['siparis_durumu']) {
                                                case 'beklemede':
                                                    $durum_class = 'bg-warning';
                                                    $durum_text = 'Beklemede';
                                                    break;
                                                case 'hazirlaniyor':
                                                    $durum_class = 'bg-info';
                                                    $durum_text = 'Hazırlanıyor';
                                                    break;
                                                case 'yolda':
                                                    $durum_class = 'bg-primary';
                                                    $durum_text = 'Yolda';
                                                    break;
                                            }
                                            ?>
                                            <span class="badge <?= $durum_class ?>"><?= $durum_text ?></span>
                                        </td>
                                        <td>
                                            <div class="btn-group">
                                                <a href="siparis_detay.php?siparis_id=<?= $siparis['siparis_id'] ?>" class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                <?php if ($siparis['siparis_durumu'] == 'beklemede' || $siparis['siparis_durumu'] == 'hazirlaniyor'): ?>
                                                <button type="button" class="btn btn-sm btn-outline-success" 
                                                        onclick="siparis_teslim_et(<?= $siparis['siparis_id'] ?>)">
                                                    <i class="bi bi-check-lg"></i>
                                                </button>
                                                <?php endif; ?>
                                                <?php if ($siparis['siparis_durumu'] == 'yolda'): ?>
                                                <button type="button" class="btn btn-sm btn-outline-success" 
                                                        onclick="teslimat_tamamla(<?= $siparis['siparis_id'] ?>)">
                                                    <i class="bi bi-bag-check"></i>
                                                </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Teslim Edilenler Tab -->
                    <div class="tab-pane fade" id="teslim" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Sipariş No</th>
                                        <th>Alıcı</th>
                                        <th>Teslim Tarihi</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($siparisler as $siparis): ?>
                                    <?php if ($siparis['siparis_durumu'] == 'teslim_edildi'): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($siparis['siparis_kodu']) ?></td>
                                        <td><?= htmlspecialchars($siparis['alici_ad_soyad']) ?></td>
                                        <td><?= date('d.m.Y H:i', strtotime($siparis['teslim_tarihi'])) ?></td>
                                        <td>
                                            <a href="siparis_detay.php?siparis_id=<?= $siparis['siparis_id'] ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- İptal Edilenler Tab -->
                    <div class="tab-pane fade" id="iptal" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Sipariş No</th>
                                        <th>Alıcı</th>
                                        <th>İptal Tarihi</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($siparisler as $siparis): ?>
                                    <?php if ($siparis['siparis_durumu'] == 'iptal_edildi'): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($siparis['siparis_kodu']) ?></td>
                                        <td><?= htmlspecialchars($siparis['alici_ad_soyad']) ?></td>
                                        <td><?= date('d.m.Y H:i', strtotime($siparis['guncelleme_tarihi'])) ?></td>
                                        <td>
                                            <a href="siparis_detay.php?siparis_id=<?= $siparis['siparis_id'] ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- QR Kod Modal -->
    <div class="modal fade" id="qrModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">QR Kod Okut</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="reader"></div>
                    <div id="result"></div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.all.min.js"></script>
    <script>
        // QR Kod Okuyucu
        function startQRScanner() {
            const scanner = new Html5QrcodeScanner('reader', {
                qrbox: {
                    width: 250,
                    height: 250,
                },
                fps: 20,
            });

            scanner.render(success, error);

            function success(result) {
                console.log("QR Kod Okundu:", result);

                scanner.clear();
                
                const qrModal = bootstrap.Modal.getInstance(document.getElementById('qrModal'));
                if (qrModal) {
                    qrModal.hide();
                }

                fetch('siparis_sorgula.php?siparis_kodu=' + encodeURIComponent(result))
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                title: 'Sipariş Bulundu!',
                                html: `
                                    <p><strong>Sipariş No:</strong> ${data.siparis.siparis_id}</p>
                                    <p><strong>Müşteri:</strong> ${data.siparis.musteri_ad}</p>
                                    <p><strong>Telefon:</strong> ${data.siparis.teslimat_telefon}</p>
                                    <p><strong>Adres:</strong> ${data.siparis.teslimat_adresi}</p>
                                    <p><strong>Tutar:</strong> ${data.siparis.toplam_tutar} ₺</p>
                                `,
                                icon: 'success',
                                showCancelButton: true,
                                confirmButtonText: 'Teslim Al',
                                cancelButtonText: 'İptal'
                            }).then((result) => {
                                if (result.isConfirmed) {
                                    siparis_teslim_et(data.siparis.siparis_id);
                                }
                            });
                        } else {
                            Swal.fire('Hata!', data.message, 'error');
                        }
                    })
                    .catch(error => {
                        Swal.fire('Hata!', 'Sipariş sorgulanırken bir hata oluştu.', 'error');
                    });
            }

            function error(err) {
                console.error("QR Kod Okuma Hatası:", err);
            }
        }

        // QR Modal açıldığında scanner'ı başlat
        document.getElementById('qrModal').addEventListener('show.bs.modal', function () {
            startQRScanner();
        });

        // Sipariş Teslim Alma Fonksiyonu
        function siparis_teslim_et(siparis_id) {
            Swal.fire({
                title: 'Emin misiniz?',
                text: "Bu siparişi teslim almak istediğinize emin misiniz?",
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Evet, Teslim Al',
                cancelButtonText: 'İptal'
            }).then((result) => {
                if (result.isConfirmed) {
                    fetch('siparis_teslim_al.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `siparis_id=${siparis_id}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                title: 'Başarılı!',
                                text: data.message,
                                icon: 'success'
                            }).then(() => {
                                location.reload();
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

        // Teslimat Tamamlama Fonksiyonu
        function teslimat_tamamla(siparis_id) {
            Swal.fire({
                title: 'Teslim Alan Kişi',
                input: 'text',
                inputLabel: 'Siparişi teslim alan kişinin adını giriniz',
                inputPlaceholder: 'Teslim alan kişi...',
                showCancelButton: true,
                confirmButtonText: 'Teslimatı Tamamla',
                cancelButtonText: 'İptal',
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
                                icon: 'success'
                            }).then(() => {
                                location.reload();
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

        // Arama fonksiyonu
        document.getElementById('searchInput').addEventListener('input', function(e) {
            const searchText = e.target.value.toLowerCase();
            const rows = document.querySelectorAll('.table tbody tr');
            
            rows.forEach(row => {
                const siparisNo = row.querySelector('td:nth-child(1)').textContent.toLowerCase();
                const aliciAd = row.querySelector('td:nth-child(2)').textContent.toLowerCase();
                
                if (siparisNo.includes(searchText) || aliciAd.includes(searchText)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });
    </script>
</body>
</html>
