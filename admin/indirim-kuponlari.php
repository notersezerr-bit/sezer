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
        header("Location: indirim-kuponlari.php?hata=csrf");
        exit;
    }
}

// Kuponları listele
$sql = "SELECT * FROM indirim_kuponlari ORDER BY olusturulma_tarihi DESC";
$stmt = $db->prepare($sql);
$stmt->execute();
$kuponlar = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Kupon ekleme işlemi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['kupon_ekle'])) {
    $kupon_kodu = strtoupper(trim(htmlspecialchars($_POST['kupon_kodu'])));
    $indirim_tipi = htmlspecialchars($_POST['indirim_tipi']);
    $indirim_miktari = floatval($_POST['indirim_miktari']);
    $minimum_sepet_tutari = floatval($_POST['minimum_sepet_tutari']);
    $baslangic_tarihi = htmlspecialchars($_POST['baslangic_tarihi']);
    $bitis_tarihi = htmlspecialchars($_POST['bitis_tarihi']);
    $kullanim_limiti = intval($_POST['kullanim_limiti']);

    $sql = "INSERT INTO indirim_kuponlari (kupon_kodu, indirim_tipi, indirim_miktari, minimum_sepet_tutari, 
            baslangic_tarihi, bitis_tarihi, kullanim_limiti) 
            VALUES (:kupon_kodu, :indirim_tipi, :indirim_miktari, :minimum_sepet_tutari, 
                    :baslangic_tarihi, :bitis_tarihi, :kullanim_limiti)";
    
    $stmt = $db->prepare($sql);
    
    try {
        $stmt->execute([
            ':kupon_kodu' => $kupon_kodu,
            ':indirim_tipi' => $indirim_tipi,
            ':indirim_miktari' => $indirim_miktari,
            ':minimum_sepet_tutari' => $minimum_sepet_tutari,
            ':baslangic_tarihi' => $baslangic_tarihi,
            ':bitis_tarihi' => $bitis_tarihi,
            ':kullanim_limiti' => $kullanim_limiti
        ]);

        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Kupon eklendi: ' . $kupon_kodu,
            'ip' => $_SERVER['REMOTE_ADDR']
        ]); 

        $_SESSION['success'] = "Kupon başarıyla eklendi.";
    } catch(PDOException $e) {
        $_SESSION['error'] = "Kupon eklenirken bir hata oluştu.";
    }
    
    header("Location: indirim-kuponlari.php");
    exit;
}

// Kupon güncelleme işlemi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['kupon_guncelle'])) {
    $id = intval($_POST['kupon_id']);
    $indirim_tipi = htmlspecialchars($_POST['indirim_tipi']);
    $indirim_miktari = floatval($_POST['indirim_miktari']);
    $minimum_sepet_tutari = floatval($_POST['minimum_sepet_tutari']);
    $bitis_tarihi = htmlspecialchars($_POST['bitis_tarihi']);
    $kullanim_limiti = intval($_POST['kullanim_limiti']);
    $durum = htmlspecialchars($_POST['durum']);

    $sql = "UPDATE indirim_kuponlari SET 
            indirim_tipi = :indirim_tipi, 
            indirim_miktari = :indirim_miktari, 
            minimum_sepet_tutari = :minimum_sepet_tutari,
            bitis_tarihi = :bitis_tarihi,
            kullanim_limiti = :kullanim_limiti,
            durum = :durum
            WHERE id = :id";
    
    $stmt = $db->prepare($sql);
    
    try {
        $stmt->execute([
            ':indirim_tipi' => $indirim_tipi,
            ':indirim_miktari' => $indirim_miktari,
            ':minimum_sepet_tutari' => $minimum_sepet_tutari,
            ':bitis_tarihi' => $bitis_tarihi,
            ':kullanim_limiti' => $kullanim_limiti,
            ':durum' => $durum,
            ':id' => $id
        ]);

        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Kupon güncellendi: ' . $kupon_kodu,
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);

        $_SESSION['success'] = "Kupon başarıyla güncellendi.";
    } catch(PDOException $e) {
        $_SESSION['error'] = "Kupon güncellenirken bir hata oluştu.";
    }
    
    header("Location: indirim-kuponlari.php");
    exit;
}

// Kupon silme işlemi
if (isset($_GET['sil']) && is_numeric($_GET['sil'])) {
    $id = intval($_GET['sil']);
    
    $sql = "DELETE FROM indirim_kuponlari WHERE id = :id";
    $stmt = $db->prepare($sql);
    
    try {
        $stmt->execute([':id' => $id]);

        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Kupon silindi: ' . $id,
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);

        $_SESSION['success'] = "Kupon başarıyla silindi.";
    } catch(PDOException $e) {
        $_SESSION['error'] = "Kupon silinirken bir hata oluştu.";
    }
    
    header("Location: indirim-kuponlari.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>İndirim Kuponları - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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
                    <h4 class="mb-0">İndirim Kuponları</h4>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#yeniKuponModal">
                        <i class="bi bi-plus"></i> Yeni Kupon
                    </button>
                </div>

                <!-- Kupon Listesi -->
                <div class="card">
                    <div class="card-body">
                        <?php if (isset($_SESSION['success']) || isset($_SESSION['error'])): ?>
                            <script>
                                document.addEventListener('DOMContentLoaded', function() {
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
                            </script>
                        <?php endif; ?>

                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Kupon Kodu</th>
                                        <th>İndirim Tipi</th>
                                        <th>İndirim Miktarı</th>
                                        <th>Min. Sepet Tutarı</th>
                                        <th>Başlangıç Tarihi</th>
                                        <th>Bitiş Tarihi</th>
                                        <th>Kullanım Limiti</th>
                                        <th>Kullanım Sayısı</th>
                                        <th>Durum</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($kuponlar as $kupon): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($kupon['kupon_kodu']); ?></td>
                                        <td><?php echo $kupon['indirim_tipi'] == 'yuzde' ? 'Yüzde' : 'Tutar'; ?></td>
                                        <td><?php echo $kupon['indirim_tipi'] == 'yuzde' ? '%' . htmlspecialchars($kupon['indirim_miktari']) : htmlspecialchars($kupon['indirim_miktari']) . ' TL'; ?></td>
                                        <td><?php echo htmlspecialchars($kupon['minimum_sepet_tutari']); ?> TL</td>
                                        <td><?php echo date('d.m.Y', strtotime($kupon['baslangic_tarihi'])); ?></td>
                                        <td><?php echo date('d.m.Y', strtotime($kupon['bitis_tarihi'])); ?></td>
                                        <td><?php echo htmlspecialchars($kupon['kullanim_limiti']); ?></td>
                                        <td><?php echo htmlspecialchars($kupon['kullanim_sayisi']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $kupon['durum'] == 'aktif' ? 'success' : 'danger'; ?>">
                                                <?php echo ucfirst(htmlspecialchars($kupon['durum'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-2">
                                                <button class="btn btn-sm btn-light" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#kuponDuzenleModal"
                                                        data-kupon='<?php echo htmlspecialchars(json_encode($kupon), ENT_QUOTES); ?>'>
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <a href="?sil=<?php echo intval($kupon['id']); ?>" 
                                                   class="btn btn-sm btn-light"
                                                   onclick="return confirm('Bu kuponu silmek istediğinizden emin misiniz?')">
                                                    <i class="bi bi-trash"></i>
                                                </a>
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

    <!-- Yeni Kupon Modal -->
    <div class="modal fade" id="yeniKuponModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Yeni Kupon Ekle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="yeniKuponForm" method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <div class="mb-3">
                            <label class="form-label">Kupon Kodu</label>
                            <input type="text" name="kupon_kodu" class="form-control" required 
                                   placeholder="Kupon kodunu giriniz" pattern="[A-Za-z0-9]+" 
                                   title="Sadece harf ve rakam kullanabilirsiniz">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">İndirim Tipi</label>
                            <select name="indirim_tipi" class="form-select" required>
                                <option value="yuzde">Yüzde İndirim</option>
                                <option value="tutar">Tutar İndirim</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">İndirim Miktarı</label>
                            <input type="number" name="indirim_miktari" class="form-control" required 
                                   step="0.01" min="0" placeholder="İndirim miktarını giriniz">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Minimum Sepet Tutarı</label>
                            <input type="number" name="minimum_sepet_tutari" class="form-control" required 
                                   step="0.01" min="0" placeholder="Minimum sepet tutarını giriniz">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Başlangıç Tarihi</label>
                            <input type="date" name="baslangic_tarihi" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Bitiş Tarihi</label>
                            <input type="date" name="bitis_tarihi" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Kullanım Limiti</label>
                            <input type="number" name="kullanim_limiti" class="form-control" required 
                                   min="0" placeholder="Kullanım limitini giriniz">
                        </div>
                        <input type="hidden" name="kupon_ekle" value="1">
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" form="yeniKuponForm" class="btn btn-primary">Kaydet</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Kupon Düzenleme Modal -->
    <div class="modal fade" id="kuponDuzenleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Kupon Düzenle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="kuponDuzenleForm" method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="kupon_id" id="duzenle_kupon_id">
                        <div class="mb-3">
                            <label class="form-label">Kupon Kodu</label>
                            <input type="text" id="duzenle_kupon_kodu" class="form-control" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">İndirim Tipi</label>
                            <select name="indirim_tipi" id="duzenle_indirim_tipi" class="form-select" required>
                                <option value="yuzde">Yüzde İndirim</option>
                                <option value="tutar">Tutar İndirim</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">İndirim Miktarı</label>
                            <input type="number" name="indirim_miktari" id="duzenle_indirim_miktari" 
                                   class="form-control" required step="0.01" min="0">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Minimum Sepet Tutarı</label>
                            <input type="number" name="minimum_sepet_tutari" id="duzenle_minimum_sepet_tutari" 
                                   class="form-control" required step="0.01" min="0">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Bitiş Tarihi</label>
                            <input type="date" name="bitis_tarihi" id="duzenle_bitis_tarihi" 
                                   class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Kullanım Limiti</label>
                            <input type="number" name="kullanim_limiti" id="duzenle_kullanim_limiti" 
                                   class="form-control" required min="0">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Durum</label>
                            <select name="durum" id="duzenle_durum" class="form-select" required>
                                <option value="aktif">Aktif</option>
                                <option value="pasif">Pasif</option>
                            </select>
                        </div>
                        <input type="hidden" name="kupon_guncelle" value="1">
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" form="kuponDuzenleForm" class="btn btn-primary">Güncelle</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Düzenleme modalını doldur
        document.querySelectorAll('[data-bs-target="#kuponDuzenleModal"]').forEach(button => {
            button.addEventListener('click', function() {
                const kupon = JSON.parse(this.getAttribute('data-kupon'));
                document.getElementById('duzenle_kupon_id').value = kupon.id;
                document.getElementById('duzenle_kupon_kodu').value = kupon.kupon_kodu;
                document.getElementById('duzenle_indirim_tipi').value = kupon.indirim_tipi;
                document.getElementById('duzenle_indirim_miktari').value = kupon.indirim_miktari;
                document.getElementById('duzenle_minimum_sepet_tutari').value = kupon.minimum_sepet_tutari;
                document.getElementById('duzenle_bitis_tarihi').value = kupon.bitis_tarihi;
                document.getElementById('duzenle_kullanim_limiti').value = kupon.kullanim_limiti;
                document.getElementById('duzenle_durum').value = kupon.durum;
            });
        });

        // Tarih alanları için minimum değer ayarla
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date().toISOString().split('T')[0];
            document.querySelector('input[name="baslangic_tarihi"]').min = today;
            document.querySelector('input[name="bitis_tarihi"]').min = today;
            document.querySelector('input[name="bitis_tarihi"]').min = today;
        });

        // Silme işlemi için onay
        document.querySelectorAll('a[href*="?sil="]').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                const href = this.getAttribute('href');
                
                Swal.fire({
                    title: 'Emin misiniz?',
                    text: "Bu kuponu silmek istediğinizden emin misiniz?",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'Evet, Sil!',
                    cancelButtonText: 'İptal'
                }).then((result) => {
                    if (result.isConfirmed) {
                        // CSRF token'ı URL'ye ekle
                        const csrfToken = '<?php echo $_SESSION['csrf_token']; ?>';
                        window.location.href = href + '&csrf_token=' + csrfToken;
                    }
                });
            });
        });
    </script>
    <script src="js/main.js"></script>
</body>
</html>
