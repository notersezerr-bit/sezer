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
        header("Location: musteriler.php?hata=csrf");
        exit;
    }
}

// CRUD İşlemleri
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $response = ['status' => false, 'message' => ''];

    try {
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'ekle':
                    $ad_soyad = $_POST['ad_soyad'];
                    $email = $_POST['email'];
                    $telefon = $_POST['telefon'];
                    $adres = $_POST['adres'];
                    $sehir = $_POST['sehir'];
                    $sifre = md5($_POST['sifre']);
                    $durum = $_POST['durum'];

                    // Email kontrolü
                    $stmt = $db->prepare("SELECT COUNT(*) FROM musteriler WHERE email = ?");
                    $stmt->execute([$email]);
                    if ($stmt->fetchColumn() > 0) {
                        $response = ['status' => false, 'message' => 'Bu e-posta adresi zaten kullanılıyor.'];
                        break;
                    }

                    $stmt = $db->prepare("INSERT INTO musteriler (ad_soyad, email, telefon, sifre, adres, sehir, durum) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$ad_soyad, $email, $telefon, $sifre, $adres, $sehir, $durum]);

                    // Log kaydı
                    $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
                    $stmt = $db->prepare($log_query);
                    $stmt->execute([
                        'admin_id' => $_SESSION['admin_id'],
                        'islem' => 'Müşteri eklendi: ' . $email,
                        'ip' => $_SERVER['REMOTE_ADDR']
                    ]);
                    
                    $response = ['status' => true, 'message' => 'Müşteri başarıyla eklendi.'];
                    break;

                case 'guncelle':
                    $musteri_id = $_POST['musteri_id'];
                    $ad_soyad = $_POST['ad_soyad'];
                    $email = $_POST['email'];
                    $telefon = $_POST['telefon'];
                    $adres = $_POST['adres'];
                    $sehir = $_POST['sehir'];
                    $durum = $_POST['durum'];

                    // Email kontrolü (kendi emaili hariç)
                    $stmt = $db->prepare("SELECT COUNT(*) FROM musteriler WHERE email = ? AND musteri_id != ?");
                    $stmt->execute([$email, $musteri_id]);
                    if ($stmt->fetchColumn() > 0) {
                        $response = ['status' => false, 'message' => 'Bu e-posta adresi zaten kullanılıyor.'];
                        break;
                    }

                    $sql = "UPDATE musteriler SET ad_soyad = ?, email = ?, telefon = ?, adres = ?, sehir = ?, durum = ?";
                    $params = [$ad_soyad, $email, $telefon, $adres, $sehir, $durum];

                    // Şifre güncelleme kontrolü
                    if (!empty($_POST['sifre'])) {
                        $sifre = md5($_POST['sifre']);
                        $sql .= ", sifre = ?";
                        $params[] = $sifre;
                    }

                    $sql .= " WHERE musteri_id = ?";
                    $params[] = $musteri_id;

                    $stmt = $db->prepare($sql);
                    $stmt->execute($params);

                    // Log kaydı
                    $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
                    $stmt = $db->prepare($log_query);
                    $stmt->execute([
                        'admin_id' => $_SESSION['admin_id'],
                        'islem' => 'Müşteri güncellendi: ' . $email,
                        'ip' => $_SERVER['REMOTE_ADDR']
                    ]);
                    
                    $response = ['status' => true, 'message' => 'Müşteri başarıyla güncellendi.'];
                    break;

                case 'sil':
                    $musteri_id = $_POST['musteri_id'];
                    $stmt = $db->prepare("DELETE FROM musteriler WHERE musteri_id = ?");
                    $stmt->execute([$musteri_id]);

                    // Log kaydı
                    $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
                    $stmt = $db->prepare($log_query);
                    $stmt->execute([
                        'admin_id' => $_SESSION['admin_id'],
                        'islem' => 'Müşteri silindi: ' . $musteri_id,
                        'ip' => $_SERVER['REMOTE_ADDR']
                    ]);
                    
                    $response = ['status' => true, 'message' => 'Müşteri başarıyla silindi.'];
                    break;

                case 'toplu_sil':
                    $musteri_ids = explode(',', $_POST['musteri_ids']);
                    if (empty($musteri_ids)) {
                        $response = ['status' => false, 'message' => 'Silinecek müşteri seçilmedi.'];
                        break;
                    }
                    
                    $ids = implode(',', array_map('intval', $musteri_ids));
                    $stmt = $db->prepare("DELETE FROM musteriler WHERE musteri_id IN ($ids)");
                    $stmt->execute();

                    // Log kaydı
                    $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
                    $stmt = $db->prepare($log_query);
                    $stmt->execute([
                        'admin_id' => $_SESSION['admin_id'],
                        'islem' => 'Müşteri silindi: ' . $ids,
                        'ip' => $_SERVER['REMOTE_ADDR']
                    ]);
                    
                    $response = ['status' => true, 'message' => count($musteri_ids) . ' müşteri başarıyla silindi.'];
                    break;

                case 'getir':
                    $musteri_id = $_POST['musteri_id'];
                    
                    // Müşteri bilgilerini getir
                    $stmt = $db->prepare("SELECT * FROM musteriler WHERE musteri_id = ?");
                    $stmt->execute([$musteri_id]);
                    $musteri = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($musteri) {
                        // Sipariş istatistiklerini getir
                        $stmt = $db->prepare("
                            SELECT 
                                COUNT(*) as siparis_sayisi,
                                COALESCE(SUM(toplam_tutar), 0) as toplam_harcama
                            FROM siparisler 
                            WHERE musteri_id = ?
                        ");
                        $stmt->execute([$musteri_id]);
                        $istatistikler = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        // Son 5 siparişi getir
                        $stmt = $db->prepare("
                            SELECT 
                                siparis_id,
                                siparis_kodu,
                                toplam_tutar,
                                siparis_durumu,
                                siparis_tarihi
                            FROM siparisler 
                            WHERE musteri_id = ?
                            ORDER BY siparis_tarihi DESC 
                            LIMIT 5
                        ");
                        $stmt->execute([$musteri_id]);
                        $siparisler = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        
                        $response = [
                            'status' => true,
                            'data' => [
                                'musteri' => $musteri,
                                'istatistikler' => $istatistikler,
                                'siparisler' => $siparisler
                            ]
                        ];
                    } else {
                        $response = ['status' => false, 'message' => 'Müşteri bulunamadı.'];
                    }
                    break;

                case 'listele':
                    $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
                    $limit = isset($_POST['limit']) ? (int)$_POST['limit'] : 10;
                    $offset = ($page - 1) * $limit;
                    
                    // Filtreleme parametreleri
                    $durum = isset($_POST['durum']) ? $_POST['durum'] : '';
                    $siralama = isset($_POST['siralama']) ? $_POST['siralama'] : '';
                    $siparis = isset($_POST['siparis']) ? $_POST['siparis'] : '';
                    $arama = isset($_POST['arama']) ? $_POST['arama'] : '';
                    
                    // SQL sorgusu oluşturma
                    $where = "WHERE 1=1";
                    $params = [];
                    
                    if ($durum) {
                        $where .= " AND durum = ?";
                        $params[] = $durum;
                    }

                    // Sipariş durumu kontrolü
                    if ($siparis === 'var') {
                        $where .= " AND musteri_id IN (SELECT musteri_id FROM siparisler WHERE musteri_id IS NOT NULL)";
                    } else if ($siparis === 'yok') {
                        $where .= " AND musteri_id NOT IN (SELECT musteri_id FROM siparisler WHERE musteri_id IS NOT NULL)";
                    }
                    
                    if ($arama) {
                        $where .= " AND (ad_soyad LIKE ? OR email LIKE ? OR telefon LIKE ?)";
                        $params[] = "%$arama%";
                        $params[] = "%$arama%";
                        $params[] = "%$arama%";
                    }
                    
                    // Sıralama
                    $order = "ORDER BY musteri_id DESC";
                    switch ($siralama) {
                        case 'yeni':
                            $order = "ORDER BY musteri_id DESC, kayit_tarihi DESC";
                            break;
                        case 'eski':
                            $order = "ORDER BY musteri_id ASC, kayit_tarihi ASC";
                            break;
                    }
                    
                    // Toplam kayıt sayısı
                    $stmt = $db->prepare("SELECT COUNT(*) FROM musteriler $where");
                    $stmt->execute($params);
                    $total = $stmt->fetchColumn();
                    
                    // Verileri çekme
                    $stmt = $db->prepare("SELECT * FROM musteriler $where $order LIMIT $offset, $limit");
                    $stmt->execute($params);
                    $musteriler = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    $response = [
                        'status' => true,
                        'data' => $musteriler,
                        'total' => $total,
                        'page' => $page,
                        'limit' => $limit
                    ];
                    break;
            }
        }
    } catch (PDOException $e) {
        $response = ['status' => false, 'message' => 'Bir hata oluştu: ' . $e->getMessage()];
    }

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Müşteriler - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <!-- SweetAlert2 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <!-- Filtre Stilleri -->
    <style>
        /* Filtre kartı stilleri */
        .filters-card {
            background: #fff;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,.1);
        }

        .filters-card .input-group-text {
            background: #fff;
            border-right: 0;
        }

        .filters-card .form-control {
            border-left: 0;
            height: 38px;
            font-size: 14px;
        }

        .filters-card .form-control:focus {
            border-color: #dee2e6;
            box-shadow: none;
        }

        .filters-card .input-group .clear-search {
            border-left: 0;
            border-color: #dee2e6;
        }

        .filters-card .input-group .clear-search:hover {
            background: #f8f9fa;
        }

        .filters-card .form-select {
            height: 38px;
            font-size: 14px;
        }

        .filters-card .form-select:focus {
            border-color: #dee2e6;
            box-shadow: none;
        }

        .filters-card .btn {
            height: 38px;
            font-size: 14px;
        }

        .filters-card .btn-secondary {
            background: #6c757d;
            border-color: #6c757d;
        }

        .filters-card .btn-secondary:hover {
            background: #5a6268;
            border-color: #545b62;
        }

        .filters-card .row {
            margin: 0 -8px;
        }

        .filters-card [class*="col-"] {
            padding: 0 8px;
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
            <div class="content">
                <!-- Üst Kısım -->
                <div class="content-header">
                    <h1 class="content-title">Müşteriler</h1>
                    <div class="d-flex gap-2">
                        <button class="btn btn-danger bulk-delete" style="display: none;">
                            <i class="bi bi-trash"></i> Seçilenleri Sil
                        </button>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#yeniMusteriModal">
                            <i class="bi bi-plus-lg"></i> Yeni Müşteri Ekle
                        </button>
                    </div>
                </div>

                <!-- Filtreler -->
                <div class="filters-card mb-4">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <select class="form-select" id="durumFilter">
                                <option value="">Müşteri Durumu</option>
                                <option value="Aktif">Aktif</option>
                                <option value="Pasif">Pasif</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select class="form-select" id="siparisFilter">
                                <option value="">Sipariş Durumu</option>
                                <option value="var">Siparişi Var</option>
                                <option value="yok">Siparişi Yok</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select class="form-select" id="siralamaFilter">
                                <option value="">Sıralama</option>
                                <option value="yeni">En Yeni Üyeler</option>
                                <option value="eski">En Eski Üyeler</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button class="btn btn-secondary w-100" id="filtreTemizle">
                                <i class="bi bi-x-lg"></i> Filtreleri Temizle
                            </button>
                        </div>
                    </div>
                </div>
                <!-- Müşteri Listesi -->
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>
                                            <div class="form-check">
                                                <input class="form-check-input select-all" type="checkbox">
                                            </div>
                                        </th>
                                        <th>Müşteri ID</th>
                                        <th>Ad Soyad</th>
                                        <th>E-posta</th>
                                        <th>Telefon</th>
                                        <th>Durum</th>
                                        <th class="actions-column">İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <!-- Sayfalama -->
                    <div class="d-flex justify-content-between align-items-center p-3">
                        <div class="text-muted">
                            Toplam <span class="fw-medium">245</span> müşteri
                        </div>
                        <nav>
                            <ul class="pagination mb-0">
                                <li class="page-item disabled">
                                    <a class="page-link" href="#"><i class="bi bi-chevron-left"></i></a>
                                </li>
                                <li class="page-item active"><a class="page-link" href="#">1</a></li>
                                <li class="page-item"><a class="page-link" href="#">2</a></li>
                                <li class="page-item"><a class="page-link" href="#">3</a></li>
                                <li class="page-item">
                                    <a class="page-link" href="#"><i class="bi bi-chevron-right"></i></a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Müşteri Detay Modal -->
    <div class="modal fade" id="musteriDetayModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-person-circle me-2"></i>
                        Müşteri Detayı
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="customer-info mb-4">
                                <h6 class="mb-3">Kişisel Bilgiler</h6>
                                <div class="d-flex align-items-center mb-3">
                                    <img id="detayAvatar" src="" class="rounded-circle me-3" style="width: 64px; height: 64px;">
                                    <div>
                                        <h5 class="mb-1" id="detayAdSoyad"></h5>
                                        <p class="text-muted mb-0" id="detayMusteriId"></p>
                                    </div>
                                </div>
                                <div class="info-item mb-2">
                                    <i class="bi bi-envelope text-muted me-2"></i>
                                    <span id="detayEmail"></span>
                                </div>
                                <div class="info-item mb-2">
                                    <i class="bi bi-telephone text-muted me-2"></i>
                                    <span id="detayTelefon"></span>
                                </div>
                                <div class="info-item mb-2">
                                    <i class="bi bi-geo-alt text-muted me-2"></i>
                                    <span id="detayAdres"></span>
                                </div>
                                <div class="info-item mb-2">
                                    <i class="bi bi-calendar text-muted me-2"></i>
                                    Kayıt Tarihi: <span id="detayKayitTarihi"></span>
                                </div>
                                <div class="info-item">
                                    <i class="bi bi-circle-fill text-muted me-2"></i>
                                    Durum: <span id="detayDurum"></span>
                                </div>
                            </div>
                            <div class="customer-stats">
                                <h6 class="mb-3">İstatistikler</h6>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <div class="stat-card bg-light p-3 rounded">
                                            <div class="d-flex align-items-center">
                                                <div class="stat-icon text-primary me-2">
                                                    <i class="bi bi-cart h4 mb-0"></i>
                                                </div>
                                                <div class="stat-info">
                                                    <h3 class="mb-0" id="detaySiparisSayisi">0</h3>
                                                    <p class="text-muted mb-0">Toplam Sipariş</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="stat-card bg-light p-3 rounded">
                                            <div class="d-flex align-items-center">
                                                <div class="stat-icon text-success me-2">
                                                    <i class="bi bi-currency-try h4 mb-0"></i>
                                                </div>
                                                <div class="stat-info">
                                                    <h3 class="mb-0" id="detayToplamHarcama">₺0</h3>
                                                    <p class="text-muted mb-0">Toplam Harcama</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="recent-orders mb-4">
                                <h6 class="mb-3">Son Siparişler</h6>
                                <div class="table-responsive">
                                    <table class="table table-sm">
                                        <thead>
                                            <tr>
                                                <th>Sipariş No</th>
                                                <th>Tarih</th>
                                                <th>Tutar</th>
                                                <th>Durum</th>
                                            </tr>
                                        </thead>
                                        <tbody id="detaySiparislerTablo">
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Müşteri Düzenle Modal -->
    <div class="modal fade" id="musteriDuzenleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-pencil-square me-2"></i>
                        Müşteri Düzenle
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="musteriDuzenleForm">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="musteri_id">
                        <div class="mb-3">
                            <label class="form-label">Ad Soyad</label>
                            <input type="text" class="form-control" name="ad_soyad" id="duzenleAdSoyad" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">E-posta</label>
                            <input type="email" class="form-control" name="email" id="duzenleEposta" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Telefon</label>
                            <input type="tel" class="form-control" name="telefon" id="duzenleTelefon" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Şehir</label>
                            <input type="text" class="form-control" name="sehir" id="duzenleSehir" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Adres</label>
                            <textarea class="form-control" name="adres" id="duzenleAdres" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Şifre</label>
                            <input type="password" class="form-control" name="sifre" id="duzenleSifre" placeholder="Değiştirmek istemiyorsanız boş bırakın">
                            <small class="text-muted">Şifreyi değiştirmek istemiyorsanız boş bırakın</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Durum</label>
                            <select class="form-select" name="durum" id="duzenleDurum">
                                <option value="Aktif">Aktif</option>
                                <option value="Pasif">Pasif</option>
                            </select>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" form="musteriDuzenleForm" class="btn btn-primary">Kaydet</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Yeni Müşteri Modal -->
    <div class="modal fade" id="yeniMusteriModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-person-plus me-2"></i>
                        Yeni Müşteri Ekle
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="yeniMusteriForm">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <div class="mb-3">
                            <label class="form-label">Ad Soyad</label>
                            <input type="text" class="form-control" name="ad_soyad" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">E-posta</label>
                            <input type="email" class="form-control" name="email" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Telefon</label>
                            <input type="tel" class="form-control" name="telefon" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Şehir</label>
                            <input type="text" class="form-control" name="sehir" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Adres</label>
                            <textarea class="form-control" name="adres" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Şifre</label>
                            <input type="password" class="form-control" name="sifre" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Durum</label>
                            <select class="form-select" name="durum">
                                <option value="Aktif">Aktif</option>
                                <option value="Pasif">Pasif</option>
                            </select>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" form="yeniMusteriForm" class="btn btn-primary">Kaydet</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Değişkenler
            window.currentPage = 1;
            const limit = 10;
            let selectedIds = new Set();
            const csrfToken = '<?php echo $_SESSION['csrf_token']; ?>';

            // Sayfa yüklendiğinde müşterileri listele
            window.listMusteriler = function() {
                const formData = new FormData();
                formData.append('action', 'listele');
                formData.append('page', window.currentPage);
                formData.append('limit', limit);
                formData.append('durum', document.getElementById('durumFilter').value);
                formData.append('siparis', document.getElementById('siparisFilter').value);
                formData.append('siralama', document.getElementById('siralamaFilter').value);
                formData.append('csrf_token', csrfToken);

                fetch('musteriler.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.status) {
                        renderMusteriler(data.data, data.total);
                        renderPagination(data.total, data.page, data.limit);
                    }
                });
            }

            // İlk yükleme
            listMusteriler();

            // Filtre değişikliklerini dinle
            document.getElementById('durumFilter').addEventListener('change', function() {
                window.currentPage = 1;
                window.listMusteriler();
            });

            document.getElementById('siparisFilter').addEventListener('change', function() {
                window.currentPage = 1;
                window.listMusteriler();
            });

            document.getElementById('siralamaFilter').addEventListener('change', function() {
                window.currentPage = 1;
                window.listMusteriler();
            });

            document.getElementById('filtreTemizle').addEventListener('click', function() {
                document.getElementById('durumFilter').value = '';
                document.getElementById('siparisFilter').value = '';
                document.getElementById('siralamaFilter').value = '';
                window.currentPage = 1;
                window.listMusteriler();
            });

            // Sayfalama
            function renderPagination(total, currentPage, limit) {
                const totalPages = Math.ceil(total / limit);
                const pagination = document.querySelector('.pagination');
                pagination.innerHTML = '';

                // Önceki sayfa
                const prevLi = document.createElement('li');
                prevLi.className = `page-item ${currentPage === 1 ? 'disabled' : ''}`;
                const prevLink = document.createElement('a');
                prevLink.className = 'page-link';
                prevLink.href = 'javascript:void(0)';
                prevLink.innerHTML = '<i class="bi bi-chevron-left"></i>';
                if (currentPage > 1) {
                    prevLink.addEventListener('click', function() {
                        window.currentPage--;
                        window.listMusteriler();
                    });
                }
                prevLi.appendChild(prevLink);
                pagination.appendChild(prevLi);

                // Sayfa numaraları
                for (let i = 1; i <= totalPages; i++) {
                    const li = document.createElement('li');
                    li.className = `page-item ${i === currentPage ? 'active' : ''}`;
                    const link = document.createElement('a');
                    link.className = 'page-link';
                    link.href = 'javascript:void(0)';
                    link.textContent = i;
                    link.addEventListener('click', function() {
                        window.currentPage = i;
                        window.listMusteriler();
                    });
                    li.appendChild(link);
                    pagination.appendChild(li);
                }

                // Sonraki sayfa
                const nextLi = document.createElement('li');
                nextLi.className = `page-item ${currentPage === totalPages ? 'disabled' : ''}`;
                const nextLink = document.createElement('a');
                nextLink.className = 'page-link';
                nextLink.href = 'javascript:void(0)';
                nextLink.innerHTML = '<i class="bi bi-chevron-right"></i>';
                if (currentPage < totalPages) {
                    nextLink.addEventListener('click', function() {
                        window.currentPage++;
                        window.listMusteriler();
                    });
                }
                nextLi.appendChild(nextLink);
                pagination.appendChild(nextLi);
            }

            // Müşteri listesini render etme
            function renderMusteriler(musteriler, total) {
                const tbody = document.querySelector('table tbody');
                tbody.innerHTML = '';

                if (musteriler.length === 0) {
                    const tableContainer = document.querySelector('.table-responsive');
                    tableContainer.innerHTML = `
                        <div class="text-center py-4">
                            <i class="bi bi-people text-muted mb-3" style="font-size: 2.5rem;"></i>
                            <p class="text-muted mb-3">Henüz müşteri bulunmuyor</p>
                        </div>
                    `;
                    document.querySelector('.pagination').style.display = 'none';
                    // Toplam müşteri sayısını sıfırla
                    document.querySelector('.text-muted .fw-medium').textContent = '0';
                    return;
                }

                document.querySelector('.pagination').style.display = 'flex';
                document.querySelector('.table-responsive').innerHTML = `
                    <table class="table">
                        <thead>
                            <tr>
                                <th>
                                    <div class="form-check">
                                        <input class="form-check-input select-all" type="checkbox">
                                    </div>
                                </th>
                                <th>Müşteri ID</th>
                                <th>Ad Soyad</th>
                                <th>E-posta</th>
                                <th>Telefon</th>
                                <th>Durum</th>
                                <th class="actions-column">İşlemler</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                `;

                const newTbody = document.querySelector('table tbody');

                musteriler.forEach(musteri => {
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td>
                            <div class="form-check">
                                <input class="form-check-input select-item" type="checkbox" data-musteri-id="${musteri.musteri_id}">
                            </div>
                        </td>
                        <td>${musteri.musteri_id}</td>
                        <td>
                            <div class="d-flex align-items-center">
                                <img src="https://ui-avatars.com/api/?name=${encodeURIComponent(musteri.ad_soyad)}&background=6D28D9&color=fff" 
                                    class="rounded-circle me-2" style="width: 32px; height: 32px;">
                                <div>
                                    <div class="fw-medium">${musteri.ad_soyad}</div>
                                    <div class="text-muted small">${musteri.sehir || ''}</div>
                                </div>
                            </div>
                        </td>
                        <td>${musteri.email}</td>
                        <td>${musteri.telefon || ''}</td>
                        <td><span class="badge bg-${musteri.durum === 'Aktif' ? 'success' : 'danger'}">${musteri.durum}</span></td>
                        <td>
                            <button class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#musteriDetayModal" title="Detay">
                                <i class="bi bi-eye"></i>
                            </button>
                            <button class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#musteriDuzenleModal" title="Düzenle">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <button class="btn btn-sm btn-light btn-delete" title="Sil" data-musteri-id="${musteri.musteri_id}">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    `;
                    newTbody.appendChild(tr);
                });

                // Toplam müşteri sayısını güncelle
                document.querySelector('.text-muted .fw-medium').textContent = total || '0';
            }

            // Toplu seçim
            document.addEventListener('change', function(e) {
                if (e.target.classList.contains('select-all')) {
                    const checkboxes = document.querySelectorAll('.select-item');
                    checkboxes.forEach(checkbox => {
                        checkbox.checked = e.target.checked;
                        const musteriId = checkbox.dataset.musteriId;
                        if (e.target.checked) {
                            selectedIds.add(musteriId);
                        } else {
                            selectedIds.delete(musteriId);
                        }
                    });
                    toggleBulkDeleteButton();
                } else if (e.target.classList.contains('select-item')) {
                    const musteriId = e.target.dataset.musteriId;
                    if (e.target.checked) {
                        selectedIds.add(musteriId);
                    } else {
                        selectedIds.delete(musteriId);
                        // Tümünü seç checkbox'ını kaldır
                        document.querySelector('.select-all').checked = false;
                    }
                    
                    // Tüm checkboxlar seçili mi kontrol et
                    const allCheckboxes = document.querySelectorAll('.select-item');
                    const allChecked = Array.from(allCheckboxes).every(cb => cb.checked);
                    document.querySelector('.select-all').checked = allChecked;
                    
                    toggleBulkDeleteButton();
                }
            });

            // Toplu silme butonu görünürlüğü
            function toggleBulkDeleteButton() {
                const bulkDeleteBtn = document.querySelector('.bulk-delete');
                if (selectedIds.size > 0) {
                    bulkDeleteBtn.style.display = 'block';
                } else {
                    bulkDeleteBtn.style.display = 'none';
                }
            }

            // Toplu silme işlemi
            document.querySelector('.bulk-delete').addEventListener('click', function() {
                const selectedCount = selectedIds.size;
                if (selectedCount === 0) {
                    Swal.fire({
                        title: 'Uyarı!',
                        text: 'Lütfen silmek istediğiniz müşterileri seçin.',
                        icon: 'warning'
                    });
                    return;
                }

                Swal.fire({
                    title: 'Emin misiniz?',
                    text: `${selectedCount} müşteriyi silmek istediğinize emin misiniz?`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Evet, Sil',
                    cancelButtonText: 'İptal',
                    confirmButtonColor: '#dc3545',
                    cancelButtonColor: '#6c757d'
                }).then((result) => {
                    if (result.isConfirmed) {
                        const formData = new FormData();
                        formData.append('action', 'toplu_sil');
                        formData.append('musteri_ids', Array.from(selectedIds).join(','));
                        formData.append('csrf_token', csrfToken);

                        fetch('musteriler.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.status) {
                                Swal.fire({
                                    title: 'Başarılı!',
                                    text: data.message,
                                    icon: 'success',
                                    timer: 2000,
                                    showConfirmButton: false
                                });
                                selectedIds.clear();
                                toggleBulkDeleteButton();
                                listMusteriler();
                            } else {
                                Swal.fire({
                                    title: 'Hata!',
                                    text: data.message,
                                    icon: 'error'
                                });
                            }
                        })
                        .catch(error => {
                            Swal.fire({
                                title: 'Hata!',
                                text: 'Bir hata oluştu: ' + error.message,
                                icon: 'error'
                            });
                        });
                    }
                });
            });

            // Müşteri detaylarını getirme ve düzenleme modalı
            document.addEventListener('click', function(e) {
                const target = e.target.closest('[data-bs-target]');
                if (!target) return;

                const modalTarget = target.dataset.bsTarget;
                const musteriId = target.closest('tr').querySelector('.select-item').dataset.musteriId;
                const formData = new FormData();
                formData.append('action', 'getir');
                formData.append('musteri_id', musteriId);
                formData.append('csrf_token', csrfToken);

                fetch('musteriler.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.status) {
                        if (modalTarget === '#musteriDetayModal') {
                            const musteri = data.data.musteri;
                            const istatistikler = data.data.istatistikler;
                            const siparisler = data.data.siparisler;

                            // Avatar ve kişisel bilgiler
                            document.getElementById('detayAvatar').src = `https://ui-avatars.com/api/?name=${encodeURIComponent(musteri.ad_soyad)}&background=6D28D9&color=fff`;
                            document.getElementById('detayAdSoyad').textContent = musteri.ad_soyad;
                            document.getElementById('detayMusteriId').textContent = `Müşteri ID: ${musteri.musteri_id}`;
                            document.getElementById('detayEmail').textContent = musteri.email;
                            document.getElementById('detayTelefon').textContent = musteri.telefon || '-';
                            document.getElementById('detayAdres').textContent = musteri.adres ? `${musteri.adres}, ${musteri.sehir}` : musteri.sehir;
                            document.getElementById('detayKayitTarihi').textContent = new Date(musteri.kayit_tarihi).toLocaleDateString('tr-TR');
                            document.getElementById('detayDurum').innerHTML = `<span class="badge bg-${musteri.durum === 'Aktif' ? 'success' : 'danger'}">${musteri.durum}</span>`;

                            // İstatistikler
                            document.getElementById('detaySiparisSayisi').textContent = istatistikler.siparis_sayisi;
                            document.getElementById('detayToplamHarcama').textContent = `₺${parseFloat(istatistikler.toplam_harcama).toLocaleString('tr-TR', {minimumFractionDigits: 2})}`;

                            // Siparişler tablosu
                            const siparislerTablo = document.getElementById('detaySiparislerTablo');
                            siparislerTablo.innerHTML = '';

                            if (siparisler.length > 0) {
                                siparisler.forEach(siparis => {
                                    const tr = document.createElement('tr');
                                    tr.innerHTML = `
                                        <td>${siparis.siparis_kodu}</td>
                                        <td>${new Date(siparis.siparis_tarihi).toLocaleDateString('tr-TR')}</td>
                                        <td>₺${parseFloat(siparis.toplam_tutar).toLocaleString('tr-TR', {minimumFractionDigits: 2})}</td>
                                        <td><span class="badge bg-${getSiparisDurumuClass(siparis.siparis_durumu)}">${siparis.siparis_durumu}</span></td>
                                    `;
                                    siparislerTablo.appendChild(tr);
                                });
                            } else {
                                siparislerTablo.innerHTML = '<tr><td colspan="4" class="text-center">Henüz sipariş bulunmuyor.</td></tr>';
                            }
                        } else if (modalTarget === '#musteriDuzenleModal') {
                            const musteri = data.data.musteri;
                            document.querySelector('#musteriDuzenleForm input[name="musteri_id"]').value = musteri.musteri_id;
                            document.getElementById('duzenleAdSoyad').value = musteri.ad_soyad;
                            document.getElementById('duzenleEposta').value = musteri.email;
                            document.getElementById('duzenleTelefon').value = musteri.telefon || '';
                            document.getElementById('duzenleSehir').value = musteri.sehir || '';
                            document.getElementById('duzenleAdres').value = musteri.adres || '';
                            document.getElementById('duzenleSifre').value = '';
                            document.getElementById('duzenleDurum').value = musteri.durum;
                        }
                    } else {
                        Swal.fire({
                            title: 'Hata!',
                            text: data.message,
                            icon: 'error'
                        });
                    }
                });
            });

            // Yeni müşteri ekleme
            document.getElementById('yeniMusteriForm').addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(this);
                formData.append('action', 'ekle');

                fetch('musteriler.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.status) {
                        Swal.fire({
                            title: 'Başarılı!',
                            text: data.message,
                            icon: 'success',
                            timer: 2000,
                            showConfirmButton: false
                        }).then(() => {
                            bootstrap.Modal.getInstance(document.getElementById('yeniMusteriModal')).hide();
                            this.reset();
                            listMusteriler();
                        });
                    } else {
                        Swal.fire({
                            title: 'Hata!',
                            text: data.message,
                            icon: 'error'
                        });
                    }
                });
            });

            // Müşteri düzenleme
            document.getElementById('musteriDuzenleForm').addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(this);
                formData.append('action', 'guncelle');

                fetch('musteriler.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.status) {
                        Swal.fire({
                            title: 'Başarılı!',
                            text: data.message,
                            icon: 'success',
                            timer: 2000,
                            showConfirmButton: false
                        }).then(() => {
                            bootstrap.Modal.getInstance(document.getElementById('musteriDuzenleModal')).hide();
                            listMusteriler();
                        });
                    } else {
                        Swal.fire({
                            title: 'Hata!',
                            text: data.message,
                            icon: 'error'
                        });
                    }
                });
            });

            // Müşteri silme
            document.addEventListener('click', function(e) {
                if (e.target.closest('.btn-delete')) {
                    const musteriId = e.target.closest('.btn-delete').dataset.musteriId;
                    
                    Swal.fire({
                        title: 'Emin misiniz?',
                        text: 'Bu müşteriyi silmek istediğinize emin misiniz?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Evet, Sil',
                        cancelButtonText: 'İptal',
                        confirmButtonColor: '#dc3545',
                        cancelButtonColor: '#6c757d'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            const formData = new FormData();
                            formData.append('action', 'sil');
                            formData.append('musteri_id', musteriId);
                            formData.append('csrf_token', csrfToken);

                            fetch('musteriler.php', {
                                method: 'POST',
                                body: formData
                            })
                            .then(response => response.json())
                            .then(data => {
                                if (data.status) {
                                    Swal.fire({
                                        title: 'Başarılı!',
                                        text: data.message,
                                        icon: 'success',
                                        timer: 2000,
                                        showConfirmButton: false
                                    });
                                    listMusteriler();
                                } else {
                                    Swal.fire({
                                        title: 'Hata!',
                                        text: data.message,
                                        icon: 'error'
                                    });
                                }
                            });
                        }
                    });
                }
            });

            // Sipariş durumu için renk sınıfı
            function getSiparisDurumuClass(durum) {
                switch (durum) {
                    case 'beklemede':
                        return 'warning';
                    case 'hazirlaniyor':
                        return 'info';
                    case 'yolda':
                        return 'primary';
                    case 'teslim_edildi':
                        return 'success';
                    case 'iptal_edildi':
                        return 'danger';
                    default:
                        return 'secondary';
                }
            }
        });
    </script>
</body>
</html>
