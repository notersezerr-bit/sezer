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
        header("Location: kuryeler.php?hata=csrf");
        exit;
    }
}

// Kurye Ekleme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kurye_ekle'])) {
    try {
        $ad = htmlspecialchars(trim($_POST['ad']));
        $telefon = htmlspecialchars(trim($_POST['telefon']));
        $email = htmlspecialchars(trim($_POST['email']));
        $sifre = password_hash($_POST['sifre'], PASSWORD_DEFAULT);

        $stmt = $db->prepare("INSERT INTO kuryeler (ad, telefon, email, sifre) VALUES (?, ?, ?, ?)");
        $stmt->execute([$ad, $telefon, $email, $sifre]);

        // Log kaydı
        $admin_log_stmt = $db->prepare("INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (?, ?, ?)");
        $admin_log_stmt->execute([$_SESSION['admin_id'], "Kurye eklendi: $email", $_SERVER['REMOTE_ADDR']]);

        header("Location: kuryeler.php?basarili=eklendi");
        exit;
    } catch (PDOException $e) {
        header("Location: kuryeler.php?hata=eklenemedi");
        exit;
    }
}

// Kurye Silme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kurye_sil'])) {
    try {
        $kurye_id = (int)$_POST['kurye_id'];
        
        $stmt = $db->prepare("DELETE FROM kuryeler WHERE id = ?");
        $stmt->execute([$kurye_id]);

        // Log kaydı
        $admin_log_stmt = $db->prepare("INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (?, ?, ?)");
        $admin_log_stmt->execute([$_SESSION['admin_id'], "Kurye silindi: ID-$kurye_id", $_SERVER['REMOTE_ADDR']]);

        header("Location: kuryeler.php?basarili=silindi");
        exit;
    } catch (PDOException $e) {
        header("Location: kuryeler.php?hata=silinemedi");
        exit;
    }
}

// Kurye Düzenleme İşlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kurye_duzenle'])) {
    try {
        $kurye_id = (int)$_POST['kurye_id'];
        $ad = htmlspecialchars(trim($_POST['ad']));
        $telefon = htmlspecialchars(trim($_POST['telefon']));
        $email = htmlspecialchars(trim($_POST['email']));
        $aktif = (int)$_POST['aktif'];
        
        $sql = "UPDATE kuryeler SET ad = ?, telefon = ?, email = ?, aktif = ? WHERE id = ?";
        $params = [$ad, $telefon, $email, $aktif, $kurye_id];
        
        // Şifre değiştirilecekse
        if (!empty($_POST['sifre'])) {
            $sql = "UPDATE kuryeler SET ad = ?, telefon = ?, email = ?, aktif = ?, sifre = ? WHERE id = ?";
            $sifre = password_hash($_POST['sifre'], PASSWORD_DEFAULT);
            $params = [$ad, $telefon, $email, $aktif, $sifre, $kurye_id];
        }
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        // Log kaydı
        $admin_log_stmt = $db->prepare("INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (?, ?, ?)");
        $admin_log_stmt->execute([$_SESSION['admin_id'], "Kurye güncellendi: $email", $_SERVER['REMOTE_ADDR']]);

        header("Location: kuryeler.php?basarili=guncellendi");
        exit;
    } catch (PDOException $e) {
        header("Location: kuryeler.php?hata=guncellenemedi");
        exit;
    }
}

// Kurye Bilgilerini Getirme (AJAX için)
if (isset($_GET['kurye_getir']) && isset($_GET['id'])) {
    try {
        $kurye_id = (int)$_GET['id'];
        $stmt = $db->prepare("SELECT * FROM kuryeler WHERE id = ?");
        $stmt->execute([$kurye_id]);
        $kurye = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($kurye) {
            echo json_encode(['success' => true, 'kurye' => $kurye]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Kurye bulunamadı']);
        }
        exit;
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Veritabanı hatası']);
        exit;
    }
}

// Kurye Listesi
try {
    $stmt = $db->query("SELECT * FROM kuryeler ORDER BY id DESC");
    $kuryeler = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $hata = "Kuryeler listelenemedi.";
}

?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kurye Yönetimi - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.min.css" rel="stylesheet">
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
                    <h4 class="mb-0">Kurye Yönetimi</h4>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#kuryeEkleModal">
                        <i class="bi bi-plus-lg"></i> Yeni Kurye Ekle
                    </button>
                </div>

                <!-- Kurye Listesi -->
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Ad</th>
                                        <th>Telefon</th>
                                        <th>E-posta</th>
                                        <th>Durum</th>
                                        <th>Kayıt Tarihi</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($kuryeler as $kurye): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($kurye['id']) ?></td>
                                        <td><?= htmlspecialchars($kurye['ad']) ?></td>
                                        <td><?= htmlspecialchars($kurye['telefon']) ?></td>
                                        <td><?= htmlspecialchars($kurye['email']) ?></td>
                                        <td>
                                            <?php if ($kurye['aktif']): ?>
                                                <span class="badge bg-success">Aktif</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">Pasif</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= date('d.m.Y H:i', strtotime($kurye['created_at'])) ?></td>
                                        <td>
                                            <div class="btn-group">
                                                <button type="button" class="btn btn-sm btn-light" 
                                                        onclick="kurye_duzenle(<?= $kurye['id'] ?>)">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-light" 
                                                        onclick="kurye_sil(<?= $kurye['id'] ?>)">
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
    </div>

    <!-- Kurye Ekle Modal -->
    <div class="modal fade" id="kuryeEkleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Yeni Kurye Ekle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="" method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        
                        <div class="mb-3">
                            <label for="ad" class="form-label">Ad Soyad</label>
                            <input type="text" class="form-control" id="ad" name="ad" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="telefon" class="form-label">Telefon</label>
                            <input type="tel" class="form-control" id="telefon" name="telefon" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="email" class="form-label">E-posta</label>
                            <input type="email" class="form-control" id="email" name="email" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="sifre" class="form-label">Şifre</label>
                            <input type="password" class="form-control" id="sifre" name="sifre" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                        <button type="submit" name="kurye_ekle" class="btn btn-primary">Kaydet</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Kurye Düzenle Modal -->
    <div class="modal fade" id="kuryeDuzenleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Kurye Düzenle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="" method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <input type="hidden" name="kurye_id" id="duzenle_kurye_id">
                        
                        <div class="mb-3">
                            <label for="duzenle_ad" class="form-label">Ad Soyad</label>
                            <input type="text" class="form-control" id="duzenle_ad" name="ad" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="duzenle_telefon" class="form-label">Telefon</label>
                            <input type="tel" class="form-control" id="duzenle_telefon" name="telefon" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="duzenle_email" class="form-label">E-posta</label>
                            <input type="email" class="form-control" id="duzenle_email" name="email" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="duzenle_sifre" class="form-label">Şifre (Değiştirmek istemiyorsanız boş bırakın)</label>
                            <input type="password" class="form-control" id="duzenle_sifre" name="sifre">
                        </div>

                        <div class="mb-3">
                            <label for="duzenle_aktif" class="form-label">Durum</label>
                            <select class="form-select" id="duzenle_aktif" name="aktif" required>
                                <option value="1">Aktif</option>
                                <option value="0">Pasif</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                        <button type="submit" name="kurye_duzenle" class="btn btn-primary">Kaydet</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/main.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.all.min.js"></script>
    <script>
        // Kurye silme fonksiyonu
        function kurye_sil(id) {
            Swal.fire({
                title: 'Emin misiniz?',
                text: "Bu kurye silinecek!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Evet, sil!',
                cancelButtonText: 'İptal'
            }).then((result) => {
                if (result.isConfirmed) {
                    let form = document.createElement('form');
                    form.method = 'POST';
                    form.innerHTML = `
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <input type="hidden" name="kurye_id" value="${id}">
                        <input type="hidden" name="kurye_sil" value="1">
                    `;
                    document.body.append(form);
                    form.submit();
                }
            });
        }

        // Kurye düzenleme fonksiyonu
        function kurye_duzenle(id) {
            fetch(`kuryeler.php?kurye_getir=1&id=${id}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const kurye = data.kurye;
                        document.getElementById('duzenle_kurye_id').value = kurye.id;
                        document.getElementById('duzenle_ad').value = kurye.ad;
                        document.getElementById('duzenle_telefon').value = kurye.telefon;
                        document.getElementById('duzenle_email').value = kurye.email;
                        document.getElementById('duzenle_aktif').value = kurye.aktif;
                        
                        // Modalı aç
                        new bootstrap.Modal(document.getElementById('kuryeDuzenleModal')).show();
                    } else {
                        Swal.fire('Hata!', data.message, 'error');
                    }
                })
                .catch(error => {
                    Swal.fire('Hata!', 'Kurye bilgileri alınamadı.', 'error');
                });
        }

        // Başarılı/hata mesajları için SweetAlert
        <?php if (isset($_GET['basarili'])): ?>
            Swal.fire({
                icon: 'success',
                title: 'Başarılı!',
                text: '<?php
                    if ($_GET['basarili'] == 'eklendi') echo 'Kurye başarıyla eklendi.';
                    elseif ($_GET['basarili'] == 'silindi') echo 'Kurye başarıyla silindi.';
                    elseif ($_GET['basarili'] == 'guncellendi') echo 'Kurye başarıyla güncellendi.';
                ?>',
                showConfirmButton: false,
                timer: 1500
            });
        <?php endif; ?>

        <?php if (isset($_GET['hata'])): ?>
            Swal.fire({
                icon: 'error',
                title: 'Hata!',
                text: '<?php
                    if ($_GET['hata'] == 'eklenemedi') echo 'Kurye eklenirken bir hata oluştu.';
                    elseif ($_GET['hata'] == 'silinemedi') echo 'Kurye silinirken bir hata oluştu.';
                    elseif ($_GET['hata'] == 'guncellenemedi') echo 'Kurye güncellenirken bir hata oluştu.';
                ?>'
            });
        <?php endif; ?>
    </script>
</body>
</html>
