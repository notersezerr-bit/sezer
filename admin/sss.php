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

// SSS Listesi
$sql = "SELECT * FROM sss ORDER BY sira ASC";
$stmt = $db->prepare($sql);
$stmt->execute();
$sorular = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Soru Ekleme İşlemi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['soru_ekle'])) {
    $soru = htmlspecialchars(trim($_POST['soru']));
    $cevap = $_POST['cevap'];
    $durum = isset($_POST['durum']) ? 'aktif' : 'pasif';
    $sira = intval($_POST['sira']);

    try {
        $sql = "INSERT INTO sss (soru, cevap, durum, sira, olusturan_admin_id) 
                VALUES (:soru, :cevap, :durum, :sira, :admin_id)";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':soru' => $soru,
            ':cevap' => $cevap,
            ':durum' => $durum,
            ':sira' => $sira,
            ':admin_id' => $_SESSION['admin_id']
        ]);
        
        $_SESSION['success'] = "Soru başarıyla eklendi.";
    } catch(PDOException $e) {
        $_SESSION['error'] = "Soru eklenirken bir hata oluştu.";
    }
    
    header("Location: sss.php");
    exit;
}

// Soru Güncelleme İşlemi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['soru_guncelle'])) {
    $id = intval($_POST['id']);
    $soru = htmlspecialchars(trim($_POST['soru']));
    $cevap = $_POST['cevap'];
    $durum = isset($_POST['durum']) ? 'aktif' : 'pasif';
    $sira = intval($_POST['sira']);

    try {
        $sql = "UPDATE sss SET 
                soru = :soru, 
                cevap = :cevap,
                durum = :durum,
                sira = :sira,
                guncelleyen_admin_id = :admin_id
                WHERE id = :id";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':soru' => $soru,
            ':cevap' => $cevap,
            ':durum' => $durum,
            ':sira' => $sira,
            ':admin_id' => $_SESSION['admin_id'],
            ':id' => $id
        ]);
        
        $_SESSION['success'] = "Soru başarıyla güncellendi.";
    } catch(PDOException $e) {
        $_SESSION['error'] = "Soru güncellenirken bir hata oluştu.";
    }
    
    header("Location: sss.php");
    exit;
}

// Soru Silme İşlemi
if (isset($_GET['sil']) && is_numeric($_GET['sil'])) {
    $id = intval($_GET['sil']);
    
    try {
        $kontrol_sql = "SELECT id FROM sss WHERE id = :id";
        $kontrol_stmt = $db->prepare($kontrol_sql);
        $kontrol_stmt->execute([':id' => $id]);
        
        if ($kontrol_stmt->rowCount() > 0) {
            $sql = "DELETE FROM sss WHERE id = :id";
            $stmt = $db->prepare($sql);
            $stmt->execute([':id' => $id]);
            
            if ($stmt->rowCount() > 0) {
                $_SESSION['success'] = "Soru başarıyla silindi.";
            } else {
                $_SESSION['error'] = "Soru silinirken bir hata oluştu.";
            }
        } else {
            $_SESSION['error'] = "Silinecek soru bulunamadı.";
        }
    } catch(PDOException $e) {
        $_SESSION['error'] = "Soru silinirken bir hata oluştu: " . $e->getMessage();
    }
    
    header("Location: sss.php");
    exit;
}

// Soru Detayı Getirme (AJAX için)
if (isset($_GET['soru_getir']) && is_numeric($_GET['soru_getir'])) {
    $id = intval($_GET['soru_getir']);
    
    $sql = "SELECT * FROM sss WHERE id = :id";
    $stmt = $db->prepare($sql);
    $stmt->execute([':id' => $id]);
    $soru = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($soru) {
        echo json_encode($soru);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sık Sorulan Sorular - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        .ql-editor {
            min-height: 200px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            font-size: 14px;
        }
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
                    <h4 class="mb-0">Sık Sorulan Sorular</h4>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#soruEkleModal">
                        <i class="bi bi-plus"></i> Yeni Soru
                    </button>
                </div>

                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Soru</th>
                                        <th>Durum</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($sorular as $soru): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($soru['id']); ?></td>
                                        <td><?php echo htmlspecialchars($soru['soru']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $soru['durum'] == 'aktif' ? 'success' : 'danger'; ?>">
                                                <?php echo ucfirst(htmlspecialchars($soru['durum'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-2">
                                                <button class="btn btn-sm btn-light" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#soruDuzenleModal"
                                                        data-soru-id="<?php echo htmlspecialchars($soru['id']); ?>"
                                                        title="Düzenle">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-light delete-btn" 
                                                        onclick="soruSil(<?php echo htmlspecialchars($soru['id']); ?>)"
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

        <!-- Soru Ekleme Modal -->
        <div class="modal fade" id="soruEkleModal" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Yeni Soru Ekle</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <form id="soruEkleForm" method="POST" action="">
                            <div class="mb-3">
                                <label class="form-label">Soru</label>
                                <input type="text" class="form-control" name="soru" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Cevap</label>
                                <div id="editor1"></div>
                                <input type="hidden" name="cevap">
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
                            <input type="hidden" name="soru_ekle" value="1">
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                        <button type="button" class="btn btn-primary" onclick="soruKaydet()">Kaydet</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Soru Düzenleme Modal -->
        <div class="modal fade" id="soruDuzenleModal" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Soru Düzenle</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <form id="soruDuzenleForm" method="POST" action="">
                            <input type="hidden" name="id">
                            <div class="mb-3">
                                <label class="form-label">Soru</label>
                                <input type="text" class="form-control" name="soru" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Cevap</label>
                                <div id="editor2"></div>
                                <input type="hidden" name="cevap">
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
                            <input type="hidden" name="soru_guncelle" value="1">
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                        <button type="button" class="btn btn-primary" onclick="soruGuncelle()">Güncelle</button>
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

        // Soru kaydetme
        function soruKaydet() {
            document.querySelector('#soruEkleForm input[name="cevap"]').value = quill1.root.innerHTML;
            document.getElementById('soruEkleForm').submit();
        }

        // Soru güncelleme
        function soruGuncelle() {
            document.querySelector('#soruDuzenleForm input[name="cevap"]').value = quill2.root.innerHTML;
            document.getElementById('soruDuzenleForm').submit();
        }

        // Düzenleme modalını doldur
        document.querySelectorAll('[data-bs-target="#soruDuzenleModal"]').forEach(button => {
            button.addEventListener('click', function() {
                const soruId = this.getAttribute('data-soru-id');
                
                fetch('sss.php?soru_getir=' + soruId)
                    .then(response => response.json())
                    .then(data => {
                        const form = document.getElementById('soruDuzenleForm');
                        form.querySelector('input[name="id"]').value = data.id;
                        form.querySelector('input[name="soru"]').value = data.soru;
                        quill2.root.innerHTML = data.cevap;
                        form.querySelector('input[name="sira"]').value = data.sira;
                        form.querySelector('input[name="durum"]').checked = data.durum === 'aktif';
                    });
            });
        });

        // Silme işlemi için fonksiyon
        function soruSil(id) {
            Swal.fire({
                title: 'Emin misiniz?',
                text: "Bu soruyu silmek istediğinizden emin misiniz?",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Evet, Sil!',
                cancelButtonText: 'İptal'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'sss.php?sil=' + id;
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
