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
        header("Location: admin-yonetimi.php?hata=csrf");
        exit;
    }
}

// Admin listesini getir
$adminler_query = "SELECT id, ad_soyad, email, son_giris FROM admin ORDER BY id ASC";
$stmt = $db->prepare($adminler_query);
$stmt->execute();
$adminler = $stmt->fetchAll();

// Admin Ekleme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'ekle') {
    $ad_soyad = htmlspecialchars(trim($_POST['adSoyad']));
    $email = htmlspecialchars(trim($_POST['email']));
    $sifre = $_POST['sifre'];
    $sifre_tekrar = $_POST['sifreTekrar'];
    
    $response = ['success' => false, 'message' => ''];
    
    // Şifre politikası kontrolü
    if (strlen($sifre) < 8) {
        $response['message'] = 'Şifre en az 8 karakter olmalıdır!';
    } elseif (!preg_match('/[A-Z]/', $sifre)) {
        $response['message'] = 'Şifre en az bir büyük harf içermelidir!';
    } elseif (!preg_match('/[a-z]/', $sifre)) {
        $response['message'] = 'Şifre en az bir küçük harf içermelidir!';
    } elseif (!preg_match('/[0-9]/', $sifre)) {
        $response['message'] = 'Şifre en az bir rakam içermelidir!';
    } elseif (!preg_match('/[!@#$%^&*()\-_=+{};:,<.>]/', $sifre)) {
        $response['message'] = 'Şifre en az bir özel karakter içermelidir!';
    } elseif ($sifre !== $sifre_tekrar) {
        $response['message'] = 'Şifreler eşleşmiyor!';
    } else {
        $kontrol_query = "SELECT id FROM admin WHERE email = :email";
        $stmt = $db->prepare($kontrol_query);
        $stmt->execute(['email' => $email]);
        
        if ($stmt->rowCount() > 0) {
            $response['message'] = 'Bu e-posta adresi zaten kullanımda!';
        } else {
            $sifre_hash = md5($sifre); // MD5 kullanıyoruz çünkü admin.sql'de MD5 kullanılmış
            $ekle_query = "INSERT INTO admin (ad_soyad, email, sifre) VALUES (:ad_soyad, :email, :sifre)";
            $stmt = $db->prepare($ekle_query);
            
            try {
                $stmt->execute([
                    'ad_soyad' => $ad_soyad,
                    'email' => $email,
                    'sifre' => $sifre_hash
                ]);
                $response['success'] = true;
                $response['message'] = 'Admin başarıyla eklendi!';
                
                // Log kaydı
                $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
                $stmt = $db->prepare($log_query);
                $stmt->execute([
                    'admin_id' => $_SESSION['admin_id'],
                    'islem' => 'Yeni admin eklendi: ' . $email,
                    'ip' => $_SERVER['REMOTE_ADDR']
                ]);
            } catch(PDOException $e) {
                $response['message'] = 'Admin eklenirken bir hata oluştu!';
            }
        }
    }
    
    echo json_encode($response);
    exit;
}

// Admin Güncelleme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'guncelle') {
    $admin_id = htmlspecialchars($_POST['adminId']);
    $ad_soyad = htmlspecialchars(trim($_POST['adSoyad']));
    $email = htmlspecialchars(trim($_POST['email']));
    $sifre = $_POST['sifre'];
    
    $response = ['success' => false, 'message' => ''];
    
    $kontrol_query = "SELECT id FROM admin WHERE email = :email AND id != :admin_id";
    $stmt = $db->prepare($kontrol_query);
    $stmt->execute([
        'email' => $email,
        'admin_id' => $admin_id
    ]);
    
    if ($stmt->rowCount() > 0) {
        $response['message'] = 'Bu e-posta adresi zaten kullanımda!';
    } else {
        try {
            if (!empty($sifre)) {
                // Şifre politikası kontrolü
                if (strlen($sifre) < 8) {
                    $response['message'] = 'Şifre en az 8 karakter olmalıdır!';
                    echo json_encode($response);
                    exit;
                }
                if (!preg_match('/[A-Z]/', $sifre) || !preg_match('/[a-z]/', $sifre) || 
                    !preg_match('/[0-9]/', $sifre) || !preg_match('/[!@#$%^&*()\-_=+{};:,<.>]/', $sifre)) {
                    $response['message'] = 'Şifre büyük harf, küçük harf, rakam ve özel karakter içermelidir!';
                    echo json_encode($response);
                    exit;
                }
                
                $sifre_hash = md5($sifre);
                $guncelle_query = "UPDATE admin SET ad_soyad = :ad_soyad, email = :email, sifre = :sifre WHERE id = :admin_id";
                $stmt = $db->prepare($guncelle_query);
                $stmt->execute([
                    'ad_soyad' => $ad_soyad,
                    'email' => $email,
                    'sifre' => $sifre_hash,
                    'admin_id' => $admin_id
                ]);
            } else {
                $guncelle_query = "UPDATE admin SET ad_soyad = :ad_soyad, email = :email WHERE id = :admin_id";
                $stmt = $db->prepare($guncelle_query);
                $stmt->execute([
                    'ad_soyad' => $ad_soyad,
                    'email' => $email,
                    'admin_id' => $admin_id
                ]);
            }
            
            $response['success'] = true;
            $response['message'] = 'Admin başarıyla güncellendi!';
            
            // Log kaydı
            $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
            $stmt = $db->prepare($log_query);
            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'islem' => 'Admin güncellendi: ' . $email,
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);
        } catch(PDOException $e) {
            $response['message'] = 'Admin güncellenirken bir hata oluştu!';
        }
    }
    
    echo json_encode($response);
    exit;
}

// Admin Silme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem']) && $_POST['islem'] === 'sil') {
    $admin_id = htmlspecialchars($_POST['adminId']);
    
    $response = ['success' => false, 'message' => ''];
    
    if ($admin_id == $_SESSION['admin_id']) {
        $response['message'] = 'Kendinizi silemezsiniz!';
    } else {
        try {
            // Transaction başlat
            $db->beginTransaction();
            
            // Önce admin_log kayıtlarını sil
            $log_sil_query = "DELETE FROM admin_log WHERE admin_id = :admin_id";
            $stmt = $db->prepare($log_sil_query);
            $stmt->execute(['admin_id' => $admin_id]);
            
            // Sonra admini sil
            $sil_query = "DELETE FROM admin WHERE id = :admin_id";
            $stmt = $db->prepare($sil_query);
            $stmt->execute(['admin_id' => $admin_id]);
            
            // İşlemleri onayla
            $db->commit();
            
            // Silinen adminin bilgilerini logla
            $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
            $stmt = $db->prepare($log_query);
            $stmt->execute([
                'admin_id' => $_SESSION['admin_id'],
                'islem' => 'Admin silindi (ID: ' . $admin_id . ')',
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);
            
            $response['success'] = true;
            $response['message'] = 'Admin başarıyla silindi!';
        } catch(PDOException $e) {
            // Hata durumunda işlemleri geri al
            $db->rollBack();
            $response['message'] = 'Admin silinirken bir hata oluştu!';
        }
    }
    
    echo json_encode($response);
    exit;
}

// Admin Bilgilerini Getirme
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['islem']) && $_GET['islem'] === 'getir') {
    if (!isset($_GET['csrf_token']) || $_GET['csrf_token'] !== $_SESSION['csrf_token']) {
        echo json_encode(['success' => false, 'message' => 'Güvenlik doğrulaması başarısız!']);
        exit;
    }
    
    $admin_id = $_GET['adminId'];
    
    $getir_query = "SELECT id, ad_soyad, email FROM admin WHERE id = :admin_id";
    $stmt = $db->prepare($getir_query);
    $stmt->execute(['admin_id' => $admin_id]);
    
    if ($row = $stmt->fetch()) {
        echo json_encode(['success' => true, 'data' => $row]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Admin bulunamadı!']);
    }
    exit;
}

?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Yönetimi - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        .table td {
            vertical-align: middle;
        }
        .btn-light {
            background-color: #f8f9fa;
            border-color: #f8f9fa;
        }
        .btn-light:hover {
            background-color: #e9ecef;
            border-color: #e9ecef;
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
                    <h4 class="mb-0">Admin Yönetimi</h4>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#adminEkleModal">
                        <i class="bi bi-plus"></i> Yeni Admin
                    </button>
                </div>

                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Ad Soyad</th>
                                        <th>E-posta</th>
                                        <th>Son Giriş</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($adminler as $admin): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($admin['id']); ?></td>
                                        <td><?php echo htmlspecialchars($admin['ad_soyad']); ?></td>
                                        <td><?php echo htmlspecialchars($admin['email']); ?></td>
                                        <td><?php echo $admin['son_giris'] ? date('d.m.Y H:i', strtotime($admin['son_giris'])) : '-'; ?></td>
                                        <td>
                                            <button class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#adminDuzenleModal" onclick="adminDuzenle(<?php echo $admin['id']; ?>)" title="Düzenle">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <button class="btn btn-sm btn-light btn-delete" onclick="adminSil(<?php echo $admin['id']; ?>)" title="Sil">
                                                <i class="bi bi-trash"></i>
                                            </button>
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

        <!-- Admin Ekleme Modal -->
        <div class="modal fade" id="adminEkleModal" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Yeni Admin Ekle</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <form id="adminEkleForm">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                            <div class="mb-3">
                                <label class="form-label">Ad Soyad</label>
                                <input type="text" class="form-control" name="adSoyad" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">E-posta</label>
                                <input type="email" class="form-control" name="email" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Şifre</label>
                                <input type="password" class="form-control" name="sifre" required>
                                <div class="form-text text-muted">
                                    <small>
                                        <i class="bi bi-info-circle"></i> Şifre kuralları:<br>
                                        - En az 8 karakter<br>
                                        - En az bir büyük harf<br>
                                        - En az bir küçük harf<br>
                                        - En az bir rakam<br>
                                        - En az bir özel karakter (!@#$%^&*()-_=+{};:,<.>)
                                    </small>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Şifre Tekrar</label>
                                <input type="password" class="form-control" name="sifreTekrar" required>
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

        <!-- Admin Düzenleme Modal -->
        <div class="modal fade" id="adminDuzenleModal" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Admin Düzenle</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <form id="adminDuzenleForm">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                            <input type="hidden" name="adminId">
                            <div class="mb-3">
                                <label class="form-label">Ad Soyad</label>
                                <input type="text" class="form-control" name="adSoyad" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">E-posta</label>
                                <input type="email" class="form-control" name="email" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Yeni Şifre</label>
                                <input type="password" class="form-control" name="sifre" placeholder="Değiştirmek istemiyorsanız boş bırakın">
                                <div class="form-text text-muted">
                                    <small>
                                        <i class="bi bi-info-circle"></i> Şifre kuralları:<br>
                                        - En az 8 karakter<br>
                                        - En az bir büyük harf<br>
                                        - En az bir küçük harf<br>
                                        - En az bir rakam<br>
                                        - En az bir özel karakter (!@#$%^&*()-_=+{};:,<.>)
                                    </small>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Yeni Şifre Tekrar</label>
                                <input type="password" class="form-control" name="sifreTekrar" placeholder="Değiştirmek istemiyorsanız boş bırakın">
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
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            // Form Validasyonları
            document.getElementById('adminEkleForm').addEventListener('submit', function(e) {
                e.preventDefault();
                
                const formData = new FormData(this);
                formData.append('islem', 'ekle');
                
                fetch('admin-yonetimi.php', {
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
                });
            });

            document.getElementById('adminDuzenleForm').addEventListener('submit', function(e) {
                e.preventDefault();
                
                const formData = new FormData(this);
                formData.append('islem', 'guncelle');
                
                fetch('admin-yonetimi.php', {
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
                            // URL'den parametreleri temizle
                            const url = new URL(window.location.href);
                            url.searchParams.delete('profil');
                            url.searchParams.delete('id');
                            window.history.replaceState({}, '', url);
                            
                            location.reload();
                        });
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Hata!',
                            text: data.message
                        });
                    }
                });
            });

            // Arama işlevini ekle
            document.getElementById('adminArama')?.addEventListener('input', (e) => {
                const aramaMetni = e.target.value.toLowerCase();
                const satirlar = document.querySelectorAll('.table tbody tr');
                
                satirlar.forEach(satir => {
                    const adSoyad = satir.querySelector('td:nth-child(2)').textContent.toLowerCase();
                    const email = satir.querySelector('td:nth-child(3)').textContent.toLowerCase();
                    
                    if (adSoyad.includes(aramaMetni) || email.includes(aramaMetni)) {
                        satir.style.display = '';
                    } else {
                        satir.style.display = 'none';
                    }
                });
            });
        });

        // Admin Silme
        function adminSil(id) {
            Swal.fire({
                title: 'Emin misiniz?',
                text: "Bu admin hesabını silmek istediğinize emin misiniz?",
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
                    formData.append('adminId', id);
                    formData.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
                    
                    fetch('admin-yonetimi.php', {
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
                    });
                }
            });
        }

        // Admin Düzenleme
        function adminDuzenle(id) {
            fetch(`admin-yonetimi.php?islem=getir&adminId=${id}&csrf_token=<?php echo $_SESSION['csrf_token']; ?>`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const form = document.getElementById('adminDuzenleForm');
                        form.querySelector('[name="adminId"]').value = data.data.id;
                        form.querySelector('[name="adSoyad"]').value = data.data.ad_soyad;
                        form.querySelector('[name="email"]').value = data.data.email;
                        // Şifre alanlarını temizle
                        form.querySelector('[name="sifre"]').value = '';
                        form.querySelector('[name="sifreTekrar"]').value = '';
                        // CSRF token'ı güncelle
                        form.querySelector('[name="csrf_token"]').value = '<?php echo $_SESSION['csrf_token']; ?>';
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Hata!',
                            text: data.message
                        });
                    }
                });
        }
    </script>
    <?php if (isset($_GET['profil']) && isset($_GET['id']) && !isset($_POST['islem'])): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            adminDuzenle(<?php echo (int)$_GET['id']; ?>);
            var adminDuzenleModal = new bootstrap.Modal(document.getElementById('adminDuzenleModal'));
            adminDuzenleModal.show();
        });
    </script>
    <?php endif; ?>
</body>
</html>
