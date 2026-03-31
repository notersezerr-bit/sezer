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
        header("Location: kategoriler.php?hata=csrf");
        exit;
    }
}

// Kategorileri getir
$kategoriler_query = "SELECT k.*,
    (SELECT COUNT(*) FROM kategoriler AS alt WHERE alt.ust_kategori_id = k.kategori_id) as alt_kategori_sayisi,
    (SELECT kategori_adi FROM kategoriler WHERE kategori_id = k.ust_kategori_id) as ust_kategori_adi
    FROM kategoriler k 
    WHERE k.kategori_id != 20
    ORDER BY k.sira ASC, k.kategori_id ASC";
$stmt = $db->prepare($kategoriler_query);
$stmt->execute();
$kategoriler = $stmt->fetchAll();

// Üst kategorileri getir (select için)
$ust_kategoriler_query = "SELECT kategori_id, kategori_adi 
    FROM kategoriler 
    WHERE ust_kategori_id IS NULL 
    AND kategori_id != 20";
$stmt = $db->prepare($ust_kategoriler_query);
$stmt->execute();
$ust_kategoriler = $stmt->fetchAll();

// Kategori Ekleme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'ekle') {
    $kategoriAdi = $_POST['kategoriAdi'];
    $ustKategori = !empty($_POST['ustKategori']) ? $_POST['ustKategori'] : null;
    $durum = isset($_POST['durum']) ? 1 : 0;
    $icon = isset($_POST['icon']) ? $_POST['icon'] : ''; // Icon boş olabilir

    // Kategori adı kontrolü
    if (empty($kategoriAdi)) {
        echo json_encode(['success' => false, 'message' => 'Kategori adı boş olamaz']);
        exit;
    }

    try {
        $sql = "INSERT INTO kategoriler (kategori_adi, ust_kategori_id, durum, icon) VALUES (:kategori_adi, :ust_kategori_id, :durum, :icon)";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            'kategori_adi' => $kategoriAdi,
            'ust_kategori_id' => $ustKategori,
            'durum' => $durum,
            'icon' => $icon // Boş string olarak da eklenebilir
        ]);

        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Kategori eklendi: ' . $kategoriAdi,
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);

        echo json_encode(['success' => true, 'message' => 'Kategori başarıyla eklendi']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Kategori eklenirken bir hata oluştu: ' . $e->getMessage()]);
    }
    exit;
}

// Kategori Güncelleme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'guncelle') {
    $kategoriId = $_POST['kategoriId'];
    $kategoriAdi = $_POST['kategoriAdi'];
    $ustKategori = !empty($_POST['ustKategori']) ? $_POST['ustKategori'] : null;
    $durum = isset($_POST['durum']) ? 1 : 0;
    $icon = isset($_POST['icon']) ? $_POST['icon'] : ''; // Icon boş olabilir

    if (empty($kategoriAdi)) {
        echo json_encode(['success' => false, 'message' => 'Kategori adı boş olamaz']);
        exit;
    }

    try {
        $sql = "UPDATE kategoriler SET kategori_adi = :kategori_adi, ust_kategori_id = :ust_kategori_id, durum = :durum, icon = :icon WHERE kategori_id = :kategori_id";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            'kategori_adi' => $kategoriAdi,
            'ust_kategori_id' => $ustKategori,
            'durum' => $durum,
            'icon' => $icon, // Boş string olarak da güncellenebilir
            'kategori_id' => $kategoriId
        ]);

        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Kategori güncellendi: ' . $kategoriAdi,
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);

        echo json_encode(['success' => true, 'message' => 'Kategori başarıyla güncellendi']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Kategori güncellenirken bir hata oluştu: ' . $e->getMessage()]);
    }
    exit;
}

// Kategori Silme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'sil') {
    $kategori_id = $_POST['kategoriId'];
    
    $response = ['success' => false, 'message' => ''];
    
    try {
        // Alt kategori kontrolü
        $kontrol_query = "SELECT COUNT(*) FROM kategoriler WHERE ust_kategori_id = :kategori_id";
        $stmt = $db->prepare($kontrol_query);
        $stmt->execute(['kategori_id' => $kategori_id]);
        
        if ($stmt->fetchColumn() > 0) {
            $response['message'] = 'Alt kategorisi olan bir kategori silinemez!';
        } else {
            $sil_query = "DELETE FROM kategoriler WHERE kategori_id = :kategori_id";
            $stmt = $db->prepare($sil_query);
            $stmt->execute(['kategori_id' => $kategori_id]);

            // Log kaydı
            $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
            $stmt = $db->prepare($log_query);
            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'islem' => 'Kategori silindi: ' . $kategori_id,
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);

            $response['success'] = true;
            $response['message'] = 'Kategori başarıyla silindi!';
        }
    } catch(PDOException $e) {
        $response['message'] = 'Kategori silinirken bir hata oluştu!';
    }
    
    echo json_encode($response);
    exit;
}

// Kategori Sıralama İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'siralama') {
    $kategoriler = json_decode($_POST['kategoriler'], true);
    $response = ['success' => false, 'message' => ''];
    
    try {
        function kategoriSiralamaGuncelle($kategoriler, $ustKategoriId = null, $sira = 0) {
            global $db;
            foreach ($kategoriler as $kategori) {
                $sira++;
                $stmt = $db->prepare("UPDATE kategoriler SET ust_kategori_id = ?, sira = ? WHERE kategori_id = ?");
                $stmt->execute([$ustKategoriId, $sira, $kategori['id']]);
                
                if (isset($kategori['children']) && !empty($kategori['children'])) {
                    kategoriSiralamaGuncelle($kategori['children'], $kategori['id']);
                }
            }
        }
        
        kategoriSiralamaGuncelle($kategoriler);
        
        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Kategori sıralaması güncellendi',
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);
        
        $response['success'] = true;
        $response['message'] = 'Sıralama başarıyla güncellendi';
    } catch(PDOException $e) {
        $response['message'] = 'Sıralama güncellenirken bir hata oluştu: ' . $e->getMessage();
    }
    
    echo json_encode($response);
    exit;
}

// Kategori Bilgilerini Getirme
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['islem']) && $_GET['islem'] === 'getir') {
    $kategori_id = $_GET['kategoriId'];
    
    $getir_query = "SELECT * FROM kategoriler WHERE kategori_id = :kategori_id";
    $stmt = $db->prepare($getir_query);
    $stmt->execute(['kategori_id' => $kategori_id]);
    
    if ($row = $stmt->fetch()) {
        echo json_encode(['success' => true, 'data' => $row]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Kategori bulunamadı!']);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kategoriler - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/nestable2/1.6.0/jquery.nestable.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        .dd { 
            max-width: 100%; 
            width: 100%;
            padding-left: 30px;
        }
        .dd-handle { 
            height: auto; 
            padding: 10px 15px;
            background: #fff;
            border: 1px solid #e9ecef;
            border-radius: 6px;
            margin: 4px 0;
            cursor: move;
            transition: all 0.2s ease;
            position: relative;
            z-index: 1;
        }
        .dd-handle:hover { 
            background: #f8f9fa;
            border-color: #dee2e6;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        .dd-item { 
            position: relative;
            margin-bottom: 2px;
        }
        .dd-item > button { 
            margin: 8px 0;
            height: 24px;
            width: 24px;
            padding: 0;
            text-align: center;
            border-radius: 4px;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            cursor: pointer;
            position: absolute;
            left: -25px;
            top: 8px;
            z-index: 2;
            font-size: 14px;
            line-height: 1;
            color: transparent;
            text-indent: -9999px;
            overflow: hidden;
        }
        .dd-item > button:before {
            display: block;
            position: absolute;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            text-align: center;
            line-height: 22px;
            font-size: 14px;
            color: #333;
            text-indent: 0;
        }
        .dd-item > button[data-action="collapse"]:before {
            content: "-";
        }
        .dd-item > button[data-action="expand"]:before {
            content: "+";
        }
        .dd-list { 
            position: relative;
            z-index: 1;
            min-height: 8px;
        }
        .dd-list .dd-list {
            padding-left: 30px;
            position: relative;
        }
        .dd-list .dd-list:before {
            content: '';
            position: absolute;
            left: 12px;
            top: 0;
            bottom: 0;
            width: 1px;
            background: #e9ecef;
            z-index: 0;
        }
        .dd-item-btns {
            position: absolute;
            right: 8px;
            top: 8px;
            z-index: 3;
            display: flex;
            gap: 4px;
            background: rgba(255, 255, 255, 0.9);
            padding: 3px;
            border-radius: 4px;
        }
        .dd-item-btns .btn {
            position: relative;
            z-index: 3;
            padding: 4px 8px;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            transition: all 0.2s ease;
            font-size: 14px;
            line-height: 1;
        }
        .dd-item-btns .btn:hover {
            background: #e9ecef;
            transform: translateY(-1px);
        }
        .kategori-baslik {
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: calc(100% - 80px);
            min-height: 30px;
        }
        .kategori-bilgi {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.95em;
        }
        .kategori-durum {
            margin-left: auto;
            margin-right: 15px;
        }
        .badge {
            padding: 0.35em 0.65em;
            font-size: 0.75em;
        }
        .dd-placeholder,
        .dd-empty { 
            margin: 8px 0;
            padding: 0;
            min-height: 60px;
            border: 2px dashed #dee2e6;
            border-radius: 8px;
            background: #f8f9fa;
        }
        .card-body {
            padding: 1.5rem;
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
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h4 class="mb-0">Kategoriler</h4>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#kategoriEkleModal">
                        <i class="bi bi-plus"></i> Yeni Kategori
                    </button>
                </div>

                <div class="card">
                    <div class="card-body">
                        <div class="dd" id="kategori-listesi">
                            <ol class="dd-list">
                                <?php 
                                function kategoriAgaciniOlustur($kategoriler, $ustKategoriId = null) {
                                    $html = '';
                                    foreach ($kategoriler as $kategori) {
                                        if ($kategori['ust_kategori_id'] == $ustKategoriId) {
                                            $html .= '<li class="dd-item" data-id="' . $kategori['kategori_id'] . '">';
                                            
                                            // Butonları dd-handle dışına taşıyoruz
                                            $html .= '<div class="dd-item-btns">';
                                            $html .= '<button type="button" class="btn btn-sm" onclick="kategoriDuzenle(' . $kategori['kategori_id'] . ')" data-bs-toggle="modal" data-bs-target="#kategoriDuzenleModal" title="Düzenle">';
                                            $html .= '<i class="bi bi-pencil"></i>';
                                            $html .= '</button>';
                                            $html .= '<button type="button" class="btn btn-sm" onclick="kategoriSil(' . $kategori['kategori_id'] . ')" title="Sil">';
                                            $html .= '<i class="bi bi-trash"></i>';
                                            $html .= '</button>';
                                            $html .= '</div>';
                                            
                                            $html .= '<div class="dd-handle">';
                                            $html .= '<div class="kategori-baslik">';
                                            $html .= '<div class="kategori-bilgi">';
                                            $html .= '<span>' . htmlspecialchars($kategori['kategori_adi']) . '</span>';
                                            if ($kategori['icon']) {
                                                $html .= ' <i class="bi ' . htmlspecialchars($kategori['icon']) . '"></i>';
                                            }
                                            $html .= '</div>';
                                            $html .= '<div class="kategori-durum">';
                                            $html .= '<span class="badge bg-' . ($kategori['durum'] ? 'success' : 'danger') . '">';
                                            $html .= $kategori['durum'] ? 'Aktif' : 'Pasif';
                                            $html .= '</span>';
                                            $html .= '</div>';
                                            $html .= '</div>';
                                            $html .= '</div>';

                                            // Alt kategorileri kontrol et
                                            $altKategorilerHTML = kategoriAgaciniOlustur($kategoriler, $kategori['kategori_id']);
                                            if ($altKategorilerHTML != '') {
                                                $html .= '<ol class="dd-list">' . $altKategorilerHTML . '</ol>';
                                            }

                                            $html .= '</li>';
                                        }
                                    }
                                    return $html;
                                }
                                echo kategoriAgaciniOlustur($kategoriler);
                                ?>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Kategori Ekleme Modal -->
    <div class="modal fade" id="kategoriEkleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Yeni Kategori Ekle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="kategoriEkleForm">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <div class="mb-3">
                            <label class="form-label">Üst Kategori</label>
                            <select class="form-select" name="ustKategori">
                                <option value="">Ana Kategori</option>
                                <?php foreach ($ust_kategoriler as $ust): ?>
                                <option value="<?php echo $ust['kategori_id']; ?>">
                                    <?php echo htmlspecialchars($ust['kategori_adi']); ?>
                                </option>
                                <?php endforeach; ?>
                           </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Kategori Adı</label>
                            <input type="text" class="form-control" name="kategoriAdi" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">İkon</label>
                            <div class="input-group">
                                <input type="text" class="form-control" name="icon" readonly>
                                <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#iconSeciciModal">
                                    <i class="bi bi-box-arrow-up-right"></i>
                                </button>
                            </div>
                            <div class="form-text">Seçilen ikon: <i class="bi" id="secilenIcon"></i></div>
                        </div>
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="durum" checked>
                                <label class="form-check-label">Aktif</label>
                            </div>
                        </div>
                        <div class="text-end">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                            <button type="submit" class="btn btn-primary">Kaydet</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Kategori Düzenleme Modal -->
    <div class="modal fade" id="kategoriDuzenleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Kategori Düzenle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="kategoriDuzenleForm">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="kategoriId">
                        <div class="mb-3">
                            <label class="form-label">Üst Kategori</label>
                            <select class="form-select" name="ustKategori">
                                <option value="">Ana Kategori</option>
                                <?php foreach ($ust_kategoriler as $ust): ?>
                                <option value="<?php echo $ust['kategori_id']; ?>">
                                    <?php echo htmlspecialchars($ust['kategori_adi']); ?>
                                </option>
                                <?php endforeach; ?>
                           </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Kategori Adı</label>
                            <input type="text" class="form-control" name="kategoriAdi" required>
                        </div>
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="durum">
                                <label class="form-check-label">Aktif</label>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">İkon</label>
                            <div class="input-group">
                                <input type="text" class="form-control" name="icon" readonly>
                                <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#iconSeciciModal">
                                    <i class="bi bi-box-arrow-up-right"></i>
                                </button>
                            </div>
                            <div class="form-text">Seçilen ikon: <i class="bi" id="secilenIcon"></i></div>
                        </div>
                        <div class="text-end">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                            <button type="submit" class="btn btn-primary">Güncelle</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- İkon Seçici Modal -->
    <div class="modal fade" id="iconSeciciModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">İkon Seç</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <input type="text" class="form-control" id="iconArama" placeholder="İkon ara...">
                    </div>
                    <div class="row row-cols-3 row-cols-md-6 g-3" id="iconListesi">
                        <!-- Çiçek ve Doğa -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-flower1">
                                <i class="bi bi-flower1 fs-2"></i>
                                <small class="d-block">flower1</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-flower2">
                                <i class="bi bi-flower2 fs-2"></i>
                                <small class="d-block">flower2</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-flower3">
                                <i class="bi bi-flower3 fs-2"></i>
                                <small class="d-block">flower3</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-tree">
                                <i class="bi bi-tree fs-2"></i>
                                <small class="d-block">tree</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-tree-fill">
                                <i class="bi bi-tree-fill fs-2"></i>
                                <small class="d-block">tree-fill</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-sun">
                                <i class="bi bi-sun fs-2"></i>
                                <small class="d-block">sun</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-sun-fill">
                                <i class="bi bi-sun-fill fs-2"></i>
                                <small class="d-block">sun-fill</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-cloud-sun">
                                <i class="bi bi-cloud-sun fs-2"></i>
                                <small class="d-block">cloud-sun</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-rainbow">
                                <i class="bi bi-rainbow fs-2"></i>
                                <small class="d-block">rainbow</small>
                            </div>
                        </div>
                        <!-- Hediye ve Kutlama -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-gift">
                                <i class="bi bi-gift fs-2"></i>
                                <small class="d-block">gift</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-gift-fill">
                                <i class="bi bi-gift-fill fs-2"></i>
                                <small class="d-block">gift-fill</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-balloon">
                                <i class="bi bi-balloon fs-2"></i>
                                <small class="d-block">balloon</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-balloon-fill">
                                <i class="bi bi-balloon-fill fs-2"></i>
                                <small class="d-block">balloon-fill</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-balloon-heart">
                                <i class="bi bi-balloon-heart fs-2"></i>
                                <small class="d-block">balloon-heart</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-balloon-heart-fill">
                                <i class="bi bi-balloon-heart-fill fs-2"></i>
                                <small class="d-block">balloon-heart-fill</small>
                            </div>
                        </div>
                        <!-- Kalp ve Sevgi -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-heart">
                                <i class="bi bi-heart fs-2"></i>
                                <small class="d-block">heart</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-heart-fill">
                                <i class="bi bi-heart-fill fs-2"></i>
                                <small class="d-block">heart-fill</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-hearts">
                                <i class="bi bi-hearts fs-2"></i>
                                <small class="d-block">hearts</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-emoji-smile">
                                <i class="bi bi-emoji-smile fs-2"></i>
                                <small class="d-block">emoji-smile</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-emoji-laughing">
                                <i class="bi bi-emoji-laughing fs-2"></i>
                                <small class="d-block">emoji-laughing</small>
                            </div>
                        </div>
                        <!-- Alışveriş ve E-ticaret -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-cart">
                                <i class="bi bi-cart fs-2"></i>
                                <small class="d-block">cart</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-cart-fill">
                                <i class="bi bi-cart-fill fs-2"></i>
                                <small class="d-block">cart-fill</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-bag">
                                <i class="bi bi-bag fs-2"></i>
                                <small class="d-block">bag</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-bag-fill">
                                <i class="bi bi-bag-fill fs-2"></i>
                                <small class="d-block">bag-fill</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-bag-heart">
                                <i class="bi bi-bag-heart fs-2"></i>
                                <small class="d-block">bag-heart</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-basket">
                                <i class="bi bi-basket fs-2"></i>
                                <small class="d-block">basket</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-basket-fill">
                                <i class="bi bi-basket-fill fs-2"></i>
                                <small class="d-block">basket-fill</small>
                            </div>
                        </div>
                        <!-- Özel Günler ve Kutlamalar -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-calendar-heart">
                                <i class="bi bi-calendar-heart fs-2"></i>
                                <small class="d-block">calendar-heart</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-calendar-event">
                                <i class="bi bi-calendar-event fs-2"></i>
                                <small class="d-block">calendar-event</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-star">
                                <i class="bi bi-star fs-2"></i>
                                <small class="d-block">star</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-star-fill">
                                <i class="bi bi-star-fill fs-2"></i>
                                <small class="d-block">star-fill</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-stars">
                                <i class="bi bi-stars fs-2"></i>
                                <small class="d-block">stars</small>
                            </div>
                        </div>
                        <!-- Süslemeler -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-gem">
                                <i class="bi bi-gem fs-2"></i>
                                <small class="d-block">gem</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-award">
                                <i class="bi bi-award fs-2"></i>
                                <small class="d-block">award</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-bookmark-heart">
                                <i class="bi bi-bookmark-heart fs-2"></i>
                                <small class="d-block">bookmark-heart</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-patch-check">
                                <i class="bi bi-patch-check fs-2"></i>
                                <small class="d-block">patch-check</small>
                            </div>
                        </div>
                        <!-- Mevsimler ve Hava -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-snow">
                                <i class="bi bi-snow fs-2"></i>
                                <small class="d-block">snow</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-wind">
                                <i class="bi bi-wind fs-2"></i>
                                <small class="d-block">wind</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-umbrella">
                                <i class="bi bi-umbrella fs-2"></i>
                                <small class="d-block">umbrella</small>
                            </div>
                        </div>
                        <!-- Diğer -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-house-heart">
                                <i class="bi bi-house-heart fs-2"></i>
                                <small class="d-block">house-heart</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-box-seam">
                                <i class="bi bi-box-seam fs-2"></i>
                                <small class="d-block">box-seam</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-truck">
                                <i class="bi bi-truck fs-2"></i>
                                <small class="d-block">truck</small>
                            </div>
                        </div>
                        <!-- Pasta ve Tatlılar -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-cake">
                                <i class="bi bi-cake fs-2"></i>
                                <small class="d-block">cake</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-cake-fill">
                                <i class="bi bi-cake-fill fs-2"></i>
                                <small class="d-block">cake-fill</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-cup-hot">
                                <i class="bi bi-cup-hot fs-2"></i>
                                <small class="d-block">cup-hot</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-cup-hot-fill">
                                <i class="bi bi-cup-hot-fill fs-2"></i>
                                <small class="d-block">cup-hot-fill</small>
                            </div>
                        </div>
                        <!-- Sevgi ve İlişki -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-heart-half">
                                <i class="bi bi-heart-half fs-2"></i>
                                <small class="d-block">heart-half</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-heart-pulse">
                                <i class="bi bi-heart-pulse fs-2"></i>
                                <small class="d-block">heart-pulse</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-heart-arrow">
                                <i class="bi bi-heart-arrow fs-2"></i>
                                <small class="d-block">heart-arrow</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-heartbreak">
                                <i class="bi bi-heartbreak fs-2"></i>
                                <small class="d-block">heartbreak</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-heartbreak-fill">
                                <i class="bi bi-heartbreak-fill fs-2"></i>
                                <small class="d-block">heartbreak-fill</small>
                            </div>
                        </div>
                        <!-- Kutlama ve Parti -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-party">
                                <i class="bi bi-party fs-2"></i>
                                <small class="d-block">party</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-music-note">
                                <i class="bi bi-music-note fs-2"></i>
                                <small class="d-block">music-note</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-music-note-beamed">
                                <i class="bi bi-music-note-beamed fs-2"></i>
                                <small class="d-block">music-note-beamed</small>
                            </div>
                        </div>
                        <!-- Özel Günler -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-calendar-heart-fill">
                                <i class="bi bi-calendar-heart-fill fs-2"></i>
                                <small class="d-block">calendar-heart-fill</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-calendar-check">
                                <i class="bi bi-calendar-check fs-2"></i>
                                <small class="d-block">calendar-check</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-calendar-date">
                                <i class="bi bi-calendar-date fs-2"></i>
                                <small class="d-block">calendar-date</small>
                            </div>
                        </div>
                        <!-- Hediye ve Paket -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-box-heart">
                                <i class="bi bi-box-heart fs-2"></i>
                                <small class="d-block">box-heart</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-box-heart-fill">
                                <i class="bi bi-box-heart-fill fs-2"></i>
                                <small class="d-block">box-heart-fill</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-gift-heart">
                                <i class="bi bi-gift-heart fs-2"></i>
                                <small class="d-block">gift-heart</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-gift-heart-fill">
                                <i class="bi bi-gift-heart-fill fs-2"></i>
                                <small class="d-block">gift-heart-fill</small>
                            </div>
                        </div>
                        <!-- Emojiler ve Yüzler -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-emoji-heart-eyes">
                                <i class="bi bi-emoji-heart-eyes fs-2"></i>
                                <small class="d-block">emoji-heart-eyes</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-emoji-heart-eyes-fill">
                                <i class="bi bi-emoji-heart-eyes-fill fs-2"></i>
                                <small class="d-block">emoji-heart-eyes-fill</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-emoji-kiss">
                                <i class="bi bi-emoji-kiss fs-2"></i>
                                <small class="d-block">emoji-kiss</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-emoji-kiss-fill">
                                <i class="bi bi-emoji-kiss-fill fs-2"></i>
                                <small class="d-block">emoji-kiss-fill</small>
                            </div>
                        </div>
                        <!-- Süslemeler ve Dekorasyon -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-stars">
                                <i class="bi bi-stars fs-2"></i>
                                <small class="d-block">stars</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-sparkle">
                                <i class="bi bi-sparkle fs-2"></i>
                                <small class="d-block">sparkle</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-sparkles">
                                <i class="bi bi-sparkles fs-2"></i>
                                <small class="d-block">sparkles</small>
                            </div>
                        </div>
                        <!-- Diğer Semboller -->
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-infinity">
                                <i class="bi bi-infinity fs-2"></i>
                                <small class="d-block">infinity</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-peace">
                                <i class="bi bi-peace fs-2"></i>
                                <small class="d-block">peace</small>
                            </div>
                        </div>
                        <div class="col text-center">
                            <div class="icon-item" data-icon="bi-peace-fill">
                                <i class="bi bi-peace-fill fs-2"></i>
                                <small class="d-block">peace-fill</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <style>
    .icon-item {
        padding: 1rem;
        cursor: pointer;
        border-radius: 0.5rem;
        transition: all 0.2s;
    }
    .icon-item:hover {
        background-color: #f8f9fa;
    }
    .icon-item.selected {
        background-color: #e9ecef;
    }
    </style>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/nestable2/1.6.0/jquery.nestable.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/main.js"></script>
    <script>
        $(document).ready(function() {
            // Nestable2 başlatma
            var updateOutput = function(e) {
                var list = e.length ? e : $(e.target);
                if (window.JSON) {
                    var data = window.JSON.stringify(list.nestable('serialize'));
                    // Sıralama değişikliğini sunucuya gönder
                    $.ajax({
                        url: 'kategoriler.php',
                        type: 'POST',
                        data: {
                            islem: 'siralama',
                            kategoriler: data,
                            csrf_token: '<?php echo $_SESSION['csrf_token']; ?>'
                        },
                        success: function(response) {
                            try {
                                const result = JSON.parse(response);
                                if (result.success) {
                                    Swal.fire({
                                        icon: 'success',
                                        title: 'Başarılı!',
                                        text: 'Kategori sıralaması güncellendi',
                                        showConfirmButton: false,
                                        timer: 1500
                                    });
                                } else {
                                    Swal.fire({
                                        icon: 'error',
                                        title: 'Hata!',
                                        text: result.message
                                    });
                                }
                            } catch (e) {
                                console.error('JSON parse error:', e);
                            }
                        }
                    });
                }
            };

            $('#kategori-listesi').nestable({
                group: 1,
                maxDepth: 2
            }).on('change', updateOutput);

            // Başlangıçta tüm kategorileri genişlet
            $('.dd').nestable('expandAll');

            // Butonlar için olay dinleyicileri
            $(document).on('mousedown', '.kategori-islemler button', function(e) {
                e.stopPropagation();
            });

            $(document).on('click', '.kategori-islemler button', function(e) {
                e.preventDefault();
                e.stopPropagation();
                
                const action = $(this).attr('onclick');
                if (action) {
                    const match = action.match(/kategoriDuzenle\((\d+)\)/);
                    if (match) {
                        kategoriDuzenle(match[1]);
                    }
                    const matchSil = action.match(/kategoriSil\((\d+)\)/);
                    if (matchSil) {
                        kategoriSil(matchSil[1]);
                    }
                }
            });
        });

        document.addEventListener('DOMContentLoaded', () => {
            // Form Validasyonları
            document.getElementById('kategoriEkleForm').addEventListener('submit', function(e) {
                e.preventDefault();
                kategoriKaydet();
            });

            document.getElementById('kategoriDuzenleForm').addEventListener('submit', function(e) {
                e.preventDefault();
                kategoriGuncelle();
            });

            // İkon seçici için event listener'lar
            let sonAcilanModal = null;

            // İkon seçici modal açıldığında hangi formdan açıldığını kaydet
            document.querySelectorAll('[data-bs-target="#iconSeciciModal"]').forEach(btn => {
                btn.addEventListener('click', function() {
                    sonAcilanModal = this.closest('.modal');
                });
            });

            // İkon seçme işlemi
            document.querySelectorAll('.icon-item').forEach(item => {
                item.addEventListener('click', function() {
                    const icon = this.dataset.icon;
                    let parentForm;
                    let parentModal;

                    if (sonAcilanModal) {
                        parentForm = sonAcilanModal.querySelector('form');
                        parentModal = sonAcilanModal;
                    } else {
                        parentForm = document.getElementById('kategoriEkleForm');
                        parentModal = document.getElementById('kategoriEkleModal');
                    }
                    
                    // Seçili ikonu input'a ve önizlemeye ekle
                    const iconInput = parentForm.querySelector('input[name="icon"]');
                    const iconPreview = parentForm.querySelector('#secilenIcon');
                    
                    if (iconInput && iconPreview) {
                        iconInput.value = icon;
                        iconPreview.className = `bi ${icon}`;
                    }
                    
                    // Seçili ikonu vurgula
                    document.querySelectorAll('.icon-item').forEach(i => i.classList.remove('selected'));
                    this.classList.add('selected');
                    
                    // İkon seçici modalı kapat ve ana modalı tekrar aç
                    const iconModal = bootstrap.Modal.getInstance(document.getElementById('iconSeciciModal'));
                    iconModal.hide();

                    // Ana modalı tekrar aç
                    setTimeout(() => {
                        const parentModalInstance = new bootstrap.Modal(parentModal);
                        parentModalInstance.show();
                    }, 150);
                });
            });

            // İkon seçici modalı açıldığında mevcut seçili ikonu işaretle
            document.getElementById('iconSeciciModal').addEventListener('show.bs.modal', function() {
                let parentForm;
                if (sonAcilanModal) {
                    parentForm = sonAcilanModal.querySelector('form');
                } else {
                    parentForm = document.getElementById('kategoriEkleForm');
                }
                
                if (parentForm) {
                    const selectedIcon = parentForm.querySelector('input[name="icon"]').value;
                    if (selectedIcon) {
                        document.querySelectorAll('.icon-item').forEach(item => {
                            item.classList.remove('selected');
                            if (item.dataset.icon === selectedIcon) {
                                item.classList.add('selected');
                            }
                        });
                    }
                }
            });

            // İkon arama
            document.getElementById('iconArama').addEventListener('input', function() {
                const aramaMetni = this.value.toLowerCase();
                document.querySelectorAll('.icon-item').forEach(item => {
                    const iconAdi = item.dataset.icon.toLowerCase();
                    if (iconAdi.includes(aramaMetni)) {
                        item.closest('.col').style.display = '';
                    } else {
                        item.closest('.col').style.display = 'none';
                    }
                });
            });
        });

        // Kategori Ekleme
        function kategoriKaydet() {
            const form = document.getElementById('kategoriEkleForm');
            const formData = new FormData(form);
            formData.append('islem', 'ekle');
            formData.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');

            fetch('kategoriler.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Başarılı!',
                        text: data.message,
                        showConfirmButton: false,
                        timer: 1500
                    }).then(() => {
                        const modal = bootstrap.Modal.getInstance(document.getElementById('kategoriEkleModal'));
                        modal.hide();
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: data.message
                    });
                }
            })
            .catch(error => {
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Bir hata oluştu: ' + error.message
                });
            });
        }

        // Kategori Düzenleme
        function kategoriDuzenle(id) {
            fetch(`kategoriler.php?islem=getir&kategoriId=${id}&csrf_token=<?php echo $_SESSION['csrf_token']; ?>`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const form = document.getElementById('kategoriDuzenleForm');
                        form.kategoriId.value = data.data.kategori_id;
                        form.kategoriAdi.value = data.data.kategori_adi;
                        form.ustKategori.value = data.data.ust_kategori_id || '';
                        form.durum.checked = data.data.durum == 1;
                        
                        // İkon bilgisini doldur
                        if (data.data.icon) {
                            form.icon.value = data.data.icon;
                            form.querySelector('#secilenIcon').className = `bi ${data.data.icon}`;
                        } else {
                            form.icon.value = '';
                            form.querySelector('#secilenIcon').className = 'bi';
                        }
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Hata!',
                            text: data.message
                        });
                    }
                })
                .catch(error => {
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: 'Bir hata oluştu: ' + error.message
                    });
                });
        }

        // Kategori Güncelleme
        function kategoriGuncelle() {
            const form = document.getElementById('kategoriDuzenleForm');
            const formData = new FormData(form);
            formData.append('islem', 'guncelle');
            formData.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');

            fetch('kategoriler.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Başarılı!',
                        text: data.message,
                        showConfirmButton: false,
                        timer: 1500
                    }).then(() => {
                        const modal = bootstrap.Modal.getInstance(document.getElementById('kategoriDuzenleModal'));
                        modal.hide();
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Hata!',
                        text: data.message
                    });
                }
            })
            .catch(error => {
                Swal.fire({
                    icon: 'error',
                    title: 'Hata!',
                    text: 'Bir hata oluştu: ' + error.message
                });
            });
        }

        // Kategori Silme
        function kategoriSil(id) {
            Swal.fire({
                title: 'Emin misiniz?',
                text: "Bu kategoriyi silmek istediğinizden emin misiniz?",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Evet, sil!',
                cancelButtonText: 'İptal'
            }).then((result) => {
                if (result.isConfirmed) {
                    const formData = new FormData();
                    formData.append('islem', 'sil');
                    formData.append('kategoriId', id);
                    formData.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');

                    fetch('kategoriler.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({
                                icon: 'success',
                                title: 'Başarılı!',
                                text: data.message,
                                showConfirmButton: false,
                                timer: 1500
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Hata!',
                                text: data.message
                            });
                        }
                    })
                    .catch(error => {
                        Swal.fire({
                            icon: 'error',
                            title: 'Hata!',
                            text: 'Bir hata oluştu: ' + error.message
                        });
                    });
                }
            });
        } 
    </script>
</body>
</html>
