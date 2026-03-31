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
        header("Location: bilgi-sayfalari.php?hata=csrf");
        exit;
    }
}

// Sayfa Listesi
$sql = "SELECT * FROM bilgi_sayfalari ORDER BY sira ASC";
$stmt = $db->prepare($sql);
$stmt->execute();
$sayfalar = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Sayfa Ekleme İşlemi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['sayfa_ekle'])) {
    $baslik = htmlspecialchars(trim($_POST['baslik']));
    $url_key = strtolower(str_replace([' ', 'ı', 'ğ', 'ü', 'ş', 'ö', 'ç', 'İ', 'Ğ', 'Ü', 'Ş', 'Ö', 'Ç'], 
                                    ['-', 'i', 'g', 'u', 's', 'o', 'c', 'i', 'g', 'u', 's', 'o', 'c'], 
                                    $baslik));
    $icerik = $_POST['icerik'];
    $meta_title = htmlspecialchars(trim($_POST['meta_title']));
    $meta_description = htmlspecialchars(trim($_POST['meta_description']));
    $meta_keywords = htmlspecialchars(trim($_POST['meta_keywords']));
    $durum = isset($_POST['durum']) ? 'aktif' : 'pasif';
    $sira = intval($_POST['sira']);
    $footer_goster = isset($_POST['footer_goster']) ? 1 : 0;
    $header_goster = isset($_POST['header_goster']) ? 1 : 0;

    try {
        $sql = "INSERT INTO bilgi_sayfalari (baslik, url_key, icerik, meta_title, meta_description, meta_keywords, 
                durum, sira, footer_goster, header_goster, olusturan_admin_id) 
                VALUES (:baslik, :url_key, :icerik, :meta_title, :meta_description, :meta_keywords, 
                :durum, :sira, :footer_goster, :header_goster, :admin_id)";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':baslik' => $baslik,
            ':url_key' => $url_key,
            ':icerik' => $icerik,
            ':meta_title' => $meta_title,
            ':meta_description' => $meta_description,
            ':meta_keywords' => $meta_keywords,
            ':durum' => $durum,
            ':sira' => $sira,
            ':footer_goster' => $footer_goster,
            ':header_goster' => $header_goster,
            ':admin_id' => $_SESSION['admin_id']
        ]);
        
        $_SESSION['success'] = "Sayfa başarıyla eklendi.";

        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Sayfa eklendi: ' . $baslik,
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);
    } catch(PDOException $e) {
        $_SESSION['error'] = "Sayfa eklenirken bir hata oluştu.";
    }
    
    header("Location: bilgi-sayfalari.php");
    exit;
}

// Sayfa Güncelleme İşlemi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['sayfa_guncelle'])) {
    $id = intval($_POST['id']);
    $baslik = htmlspecialchars(trim($_POST['baslik']));
    $icerik = $_POST['icerik'];
    $meta_title = htmlspecialchars(trim($_POST['meta_title']));
    $meta_description = htmlspecialchars(trim($_POST['meta_description']));
    $meta_keywords = htmlspecialchars(trim($_POST['meta_keywords']));
    $durum = isset($_POST['durum']) ? 'aktif' : 'pasif';
    $sira = intval($_POST['sira']);
    $footer_goster = isset($_POST['footer_goster']) ? 1 : 0;
    $header_goster = isset($_POST['header_goster']) ? 1 : 0;

    try {
        $sql = "UPDATE bilgi_sayfalari SET 
                baslik = :baslik, 
                icerik = :icerik,
                meta_title = :meta_title,
                meta_description = :meta_description,
                meta_keywords = :meta_keywords,
                durum = :durum,
                sira = :sira,
                footer_goster = :footer_goster,
                header_goster = :header_goster,
                guncelleyen_admin_id = :admin_id
                WHERE id = :id";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':baslik' => $baslik,
            ':icerik' => $icerik,
            ':meta_title' => $meta_title,
            ':meta_description' => $meta_description,
            ':meta_keywords' => $meta_keywords,
            ':durum' => $durum,
            ':sira' => $sira,
            ':footer_goster' => $footer_goster,
            ':header_goster' => $header_goster,
            ':admin_id' => $_SESSION['admin_id'],
            ':id' => $id
        ]);
        
        $_SESSION['success'] = "Sayfa başarıyla güncellendi.";

        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Sayfa güncellendi: ' . $baslik,
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);
    } catch(PDOException $e) {
        $_SESSION['error'] = "Sayfa güncellenirken bir hata oluştu.";
    }
    
    header("Location: bilgi-sayfalari.php");
    exit;
}

// Sayfa Silme İşlemi
if (isset($_GET['sil']) && is_numeric($_GET['sil'])) {
    // CSRF token kontrolü
    if (!isset($_GET['csrf_token']) || !isset($_SESSION['csrf_token']) || $_GET['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['error'] = "Güvenlik doğrulaması başarısız oldu.";
        header("Location: bilgi-sayfalari.php");
        exit;
    }

    $id = intval($_GET['sil']);
    
    try {
        // Önce sayfanın var olup olmadığını kontrol et
        $kontrol_sql = "SELECT id FROM bilgi_sayfalari WHERE id = :id";
        $kontrol_stmt = $db->prepare($kontrol_sql);
        $kontrol_stmt->execute([':id' => $id]);
        
        if ($kontrol_stmt->rowCount() > 0) {
            $sql = "DELETE FROM bilgi_sayfalari WHERE id = :id";
            $stmt = $db->prepare($sql);
            $stmt->execute([':id' => $id]);
            
            if ($stmt->rowCount() > 0) {
                // Log kaydı
                $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
                $stmt = $db->prepare($log_query);
                $stmt->execute([
                    'admin_id' => $_SESSION['admin_id'],
                    'islem' => 'Sayfa silindi: ' . $baslik,
                    'ip' => $_SERVER['REMOTE_ADDR']
                ]);
                $_SESSION['success'] = "Sayfa başarıyla silindi.";
            } else {
                $_SESSION['error'] = "Sayfa silinirken bir hata oluştu.";
            }
        } else {
            $_SESSION['error'] = "Silinecek sayfa bulunamadı.";
        }
    } catch(PDOException $e) {
        $_SESSION['error'] = "Sayfa silinirken bir hata oluştu: " . $e->getMessage();
    }
    
    header("Location: bilgi-sayfalari.php");
    exit;
}

// Sayfa Detayı Getirme (AJAX için)
if (isset($_GET['sayfa_getir']) && is_numeric($_GET['sayfa_getir'])) {
    $id = intval($_GET['sayfa_getir']);
    
    $sql = "SELECT * FROM bilgi_sayfalari WHERE id = :id";
    $stmt = $db->prepare($sql);
    $stmt->execute([':id' => $id]);
    $sayfa = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($sayfa) {
        echo json_encode($sayfa);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bilgi Sayfaları - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        .ql-editor {
            min-height: 200px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            font-size: 14px;
        }
        /* SweetAlert z-index ayarı */
        .swal2-container {
            z-index: 9999 !important;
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
                    <h4 class="mb-0">Bilgi Sayfaları</h4>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#sayfaEkleModal">
                        <i class="bi bi-plus"></i> Yeni Sayfa
                    </button>
                </div>

                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Sayfa Adı</th>
                                        <th>Durum</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($sayfalar as $sayfa): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($sayfa['id']); ?></td>
                                        <td><?php echo htmlspecialchars($sayfa['baslik']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $sayfa['durum'] == 'aktif' ? 'success' : 'danger'; ?>">
                                                <?php echo ucfirst(htmlspecialchars($sayfa['durum'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-2">
                                                <button class="btn btn-sm btn-light" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#sayfaDuzenleModal"
                                                        data-sayfa-id="<?php echo htmlspecialchars($sayfa['id']); ?>"
                                                        title="Düzenle">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-light delete-btn" 
                                                        onclick="sayfaSil(<?php echo htmlspecialchars($sayfa['id']); ?>)"
                                                        title="Sil">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sayfa Ekleme Modal -->
        <div class="modal fade" id="sayfaEkleModal" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Yeni Sayfa Ekle</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <form id="sayfaEkleForm" method="POST" action="">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                            <div class="mb-3">
                                <label class="form-label">Sayfa Başlığı</label>
                                <input type="text" class="form-control" name="baslik" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">İçerik</label>
                                <div id="editor1"></div>
                                <input type="hidden" name="icerik">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Meta Title</label>
                                <input type="text" class="form-control" name="meta_title">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Meta Description</label>
                                <textarea class="form-control" name="meta_description" rows="2"></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Meta Keywords</label>
                                <input type="text" class="form-control" name="meta_keywords">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Sıra</label>
                                <input type="number" class="form-control" name="sira" value="0" min="0">
                            </div>
                            <div class="mb-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="durum" checked>
                                    <label class="form-check-label">Aktif</label>
                                </div>
                            </div>
                            <div class="mb-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="footer_goster" checked>
                                    <label class="form-check-label">Footer'da Göster</label>
                                </div>
                            </div>
                            <div class="mb-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="header_goster">
                                    <label class="form-check-label">Header'da Göster</label>
                                </div>
                            </div>
                            <input type="hidden" name="sayfa_ekle" value="1">
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                        <button type="button" class="btn btn-primary" onclick="sayfaKaydet()">Kaydet</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sayfa Düzenleme Modal -->
        <div class="modal fade" id="sayfaDuzenleModal" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Sayfa Düzenle</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <form id="sayfaDuzenleForm" method="POST" action="">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                            <input type="hidden" name="id">
                            <div class="mb-3">
                                <label class="form-label">Sayfa Başlığı</label>
                                <input type="text" class="form-control" name="baslik" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">İçerik</label>
                                <div id="editor2"></div>
                                <input type="hidden" name="icerik">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Meta Title</label>
                                <input type="text" class="form-control" name="meta_title">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Meta Description</label>
                                <textarea class="form-control" name="meta_description" rows="2"></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Meta Keywords</label>
                                <input type="text" class="form-control" name="meta_keywords">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Sıra</label>
                                <input type="number" class="form-control" name="sira" min="0">
                            </div>
                            <div class="mb-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="durum">
                                    <label class="form-check-label">Aktif</label>
                                </div>
                            </div>
                            <div class="mb-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="footer_goster">
                                    <label class="form-check-label">Footer'da Göster</label>
                                </div>
                            </div>
                            <div class="mb-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="header_goster">
                                    <label class="form-check-label">Header'da Göster</label>
                                </div>
                            </div>
                            <input type="hidden" name="sayfa_guncelle" value="1">
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                        <button type="button" class="btn btn-primary" onclick="sayfaGuncelle()">Güncelle</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>
    <script>
        // Quill editörleri
        var quill1 = new Quill('#editor1', {
            theme: 'snow',
            modules: {
                toolbar: [
                    [{ 'header': [1, 2, 3, 4, 5, 6, false] }],
                    ['bold', 'italic', 'underline', 'strike'],
                    [{ 'color': [] }, { 'background': [] }],
                    [{ 'align': [] }],
                    ['link'],
                    [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                    ['clean']
                ]
            }
        });

        var quill2 = new Quill('#editor2', {
            theme: 'snow',
            modules: {
                toolbar: [
                    [{ 'header': [1, 2, 3, 4, 5, 6, false] }],
                    ['bold', 'italic', 'underline', 'strike'],
                    [{ 'color': [] }, { 'background': [] }],
                    [{ 'align': [] }],
                    ['link'],
                    [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                    ['clean']
                ]
            }
        });

        // Sayfa kaydetme
        function sayfaKaydet() {
            document.querySelector('#sayfaEkleForm input[name="icerik"]').value = quill1.root.innerHTML;
            document.getElementById('sayfaEkleForm').submit();
        }

        // Sayfa güncelleme
        function sayfaGuncelle() {
            document.querySelector('#sayfaDuzenleForm input[name="icerik"]').value = quill2.root.innerHTML;
            document.getElementById('sayfaDuzenleForm').submit();
        }

        // Düzenleme modalını doldur
        document.querySelectorAll('[data-bs-target="#sayfaDuzenleModal"]').forEach(button => {
            button.addEventListener('click', function() {
                const sayfaId = this.getAttribute('data-sayfa-id');
                
                fetch('bilgi-sayfalari.php?sayfa_getir=' + sayfaId)
                    .then(response => response.json())
                    .then(data => {
                        const form = document.getElementById('sayfaDuzenleForm');
                        form.querySelector('input[name="id"]').value = data.id;
                        form.querySelector('input[name="baslik"]').value = data.baslik;
                        quill2.root.innerHTML = data.icerik;
                        form.querySelector('input[name="meta_title"]').value = data.meta_title;
                        form.querySelector('textarea[name="meta_description"]').value = data.meta_description;
                        form.querySelector('input[name="meta_keywords"]').value = data.meta_keywords;
                        form.querySelector('input[name="sira"]').value = data.sira;
                        form.querySelector('input[name="durum"]').checked = data.durum === 'aktif';
                        form.querySelector('input[name="footer_goster"]').checked = data.footer_goster === '1';
                        form.querySelector('input[name="header_goster"]').checked = data.header_goster === '1';
                    });
            });
        });

        // Silme işlemi için fonksiyon
        function sayfaSil(id) {
            Swal.fire({
                title: 'Emin misiniz?',
                text: "Bu sayfayı silmek istediğinizden emin misiniz?",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Evet, Sil!',
                cancelButtonText: 'İptal'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'bilgi-sayfalari.php?sil=' + id + '&csrf_token=' + '<?php echo $_SESSION['csrf_token']; ?>';
                }
            });
        }

        // SweetAlert2 bildirimleri
        <?php if (isset($_SESSION['success']) || isset($_SESSION['error'])): ?>
            window.addEventListener('load', function() {
                <?php if (isset($_SESSION['success'])): ?>
                    Swal.fire({
                        title: 'Başarılı!',
                        text: '<?php echo $_SESSION['success']; ?>',
                        icon: 'success',
                        confirmButtonText: 'Tamam'
                    });
                    <?php unset($_SESSION['success']); ?>
                <?php endif; ?>

                <?php if (isset($_SESSION['error'])): ?>
                    Swal.fire({
                        title: 'Hata!',
                        text: '<?php echo $_SESSION['error']; ?>',
                        icon: 'error',
                        confirmButtonText: 'Tamam'
                    });
                    <?php unset($_SESSION['error']); ?>
                <?php endif; ?>
            });
        <?php endif; ?>
    </script>
    <script src="js/main.js"></script>
</body>
</html>