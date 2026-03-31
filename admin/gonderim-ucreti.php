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
        header("Location: gonderim-ucreti.php?hata=csrf");
        exit;
    }
}

// İlleri getir
$sql = "SELECT * FROM iller ORDER BY adi ASC";
$stmt = $db->prepare($sql);
$stmt->execute();
$iller = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Debug için il sayısını ve son ili kontrol edelim
error_log("Toplam il sayısı: " . count($iller));
if (!empty($iller)) {
    error_log("Son il: " . end($iller)['adi']);
}

// Gönderi ücretlerini listele (il, ilçe ve mahalle bilgileriyle)
$sql = "SELECT g.*, i.adi as il_adi, ilc.adi as ilce_adi, m.adi as mahalle_adi 
        FROM gonderim g
        LEFT JOIN iller i ON g.il_id = i.id
        LEFT JOIN ilceler ilc ON g.ilce_id = ilc.id
        LEFT JOIN mahalleler m ON g.mahalle_id = m.id
        ORDER BY i.adi, ilc.adi, m.adi ASC";
$stmt = $db->prepare($sql);
$stmt->execute();
$gonderimler = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Gönderi ücreti ekleme işlemi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['gonderim_ekle'])) {
    $il_id = intval($_POST['il_id']);
    $ilce_id = intval($_POST['ilce_id']);
    $mahalle_id = intval($_POST['mahalle_id']);
    $fiyat = floatval($_POST['fiyat']);
    $durum = isset($_POST['durum']) ? 'aktif' : 'pasif';

    $sql = "INSERT INTO gonderim (il_id, ilce_id, mahalle_id, fiyat, durum) 
            VALUES (:il_id, :ilce_id, :mahalle_id, :fiyat, :durum)";
    $stmt = $db->prepare($sql);
    
    try {
        $stmt->execute([
            ':il_id' => $il_id,
            ':ilce_id' => $ilce_id,
            ':mahalle_id' => $mahalle_id,
            ':fiyat' => $fiyat,
            ':durum' => $durum
        ]);

        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Gönderi ücreti eklendi: İl-' . $gonderimler[$il_id - 1]['il_adi'] . ', İlçe-' . $gonderimler[$il_id - 1]['ilce_adi'] . ', Mahalle-' . $gonderimler[$il_id - 1]['mahalle_adi'],
            'ip' => $_SERVER['REMOTE_ADDR']
        ]); 

        $_SESSION['success'] = "Gönderi ücreti başarıyla eklendi.";
    } catch(PDOException $e) {
        $_SESSION['error'] = "Gönderi ücreti eklenirken bir hata oluştu.";
    }
    
    header("Location: gonderim-ucreti.php");
    exit;
}

// Gönderi ücreti güncelleme işlemi
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['gonderim_guncelle'])) {
    $id = intval($_POST['gonderim_id']);
    $il_id = intval($_POST['il_id']);
    $ilce_id = intval($_POST['ilce_id']);
    $mahalle_id = intval($_POST['mahalle_id']);
    $fiyat = floatval($_POST['fiyat']);
    $durum = isset($_POST['durum']) ? 'aktif' : 'pasif';

    $sql = "UPDATE gonderim SET 
            il_id = :il_id,
            ilce_id = :ilce_id,
            mahalle_id = :mahalle_id,
            fiyat = :fiyat,
            durum = :durum
            WHERE id = :id";
    
    $stmt = $db->prepare($sql);
    
    try {
        $stmt->execute([
            ':il_id' => $il_id,
            ':ilce_id' => $ilce_id,
            ':mahalle_id' => $mahalle_id,
            ':fiyat' => $fiyat,
            ':durum' => $durum,
            ':id' => $id
        ]);

        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Gönderi ücreti güncellendi: İl-' . $gonderimler[$il_id - 1]['il_adi'] . ', İlçe-' . $gonderimler[$il_id - 1]['ilce_adi'] . ', Mahalle-' . $gonderimler[$il_id - 1]['mahalle_adi'],
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);

        $_SESSION['success'] = "Gönderi ücreti başarıyla güncellendi.";
    } catch(PDOException $e) {
        $_SESSION['error'] = "Gönderi ücreti güncellenirken bir hata oluştu.";
    }
    
    header("Location: gonderim-ucreti.php");
    exit;
}

// Gönderi ücreti silme işlemi
if (isset($_GET['sil']) && is_numeric($_GET['sil'])) {
    $id = intval($_GET['sil']);
    
    $sql = "DELETE FROM gonderim WHERE id = :id";
    $stmt = $db->prepare($sql);
    
    try {
        $stmt->execute([':id' => $id]);

        // Log kaydı
        $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
        $stmt = $db->prepare($log_query);
        $stmt->execute([
            'admin_id' => $_SESSION['admin_id'],
            'islem' => 'Gönderi ücreti silindi: ID-' . $id,
            'ip' => $_SERVER['REMOTE_ADDR']
        ]);

        $_SESSION['success'] = "Gönderi ücreti başarıyla silindi.";
    } catch(PDOException $e) {
        $_SESSION['error'] = "Gönderi ücreti silinirken bir hata oluştu.";
    }
    
    header("Location: gonderim-ucreti.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gönderi Ücretleri - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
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
                    <h4 class="mb-0">Gönderi Ücretleri</h4>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#yeniGonderimModal">
                        <i class="bi bi-plus"></i> Yeni Gönderi Ücreti
                    </button>
                </div>

                <!-- Gönderi Ücretleri Listesi -->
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
                                        <th>İl</th>
                                        <th>İlçe</th>
                                        <th>Mahalle</th>
                                        <th>Fiyat</th>
                                        <th>Durum</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($gonderimler as $gonderim): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($gonderim['il_adi']); ?></td>
                                        <td><?php echo htmlspecialchars($gonderim['ilce_adi']); ?></td>
                                        <td><?php echo htmlspecialchars($gonderim['mahalle_adi']); ?></td>
                                        <td><?php echo htmlspecialchars($gonderim['fiyat']); ?> TL</td>
                                        <td>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" role="switch" 
                                                       onchange="durumDegistir(<?php echo $gonderim['id']; ?>, this.checked)"
                                                       <?php echo $gonderim['durum'] == 'aktif' ? 'checked' : ''; ?>>
                                            </div>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-light" onclick="duzenleModal(<?php echo htmlspecialchars(json_encode($gonderim)); ?>)">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <a href="#" class="btn btn-sm btn-light" onclick="silmeOnayi(<?php echo $gonderim['id']; ?>)">
                                                <i class="bi bi-trash"></i>
                                            </a>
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

    <!-- Yeni Gönderi Ücreti Modal -->
    <div class="modal fade" id="yeniGonderimModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Yeni Gönderi Ücreti Ekle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">İl</label>
                            <select class="form-select" name="il_id" id="il_select" required>
                                <option value="">İl Seçiniz</option>
                                <?php foreach ($iller as $il): ?>
                                <option value="<?php echo $il['id']; ?>"><?php echo $il['adi']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">İlçe</label>
                            <select class="form-select" name="ilce_id" id="ilce_select" required disabled>
                                <option value="">Önce İl Seçiniz</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Mahalle</label>
                            <select class="form-select" name="mahalle_id" id="mahalle_select" required disabled>
                                <option value="">Önce İlçe Seçiniz</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Fiyat (TL)</label>
                            <input type="number" step="0.01" class="form-control" name="fiyat" required>
                            <small class="text-muted"><b>Örnek:</b> 100 (0 Yazarak Ücretsiz Teslimat Yapabilirsiniz)</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Durum</label>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" name="durum" id="durum_switch" value="aktif" checked>
                                <label class="form-check-label" for="durum_switch">Aktif/Pasif</label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                        <button type="submit" name="gonderim_ekle" class="btn btn-primary">Ekle</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Düzenleme Modal -->
    <div class="modal fade" id="duzenleGonderimModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Gönderi Ücreti Düzenle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="gonderim_id" id="duzenle_id">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">İl</label>
                            <select class="form-select" name="il_id" id="duzenle_il_id" required>
                                <option value="">İl Seçiniz</option>
                                <?php foreach ($iller as $il): ?>
                                <option value="<?php echo $il['id']; ?>"><?php echo $il['adi']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">İlçe</label>
                            <select class="form-select" name="ilce_id" id="duzenle_ilce_id" required>
                                <option value="">İlçe Seçiniz</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Mahalle</label>
                            <select class="form-select" name="mahalle_id" id="duzenle_mahalle_id" required>
                                <option value="">Mahalle Seçiniz</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Fiyat (TL)</label>
                            <input type="number" step="0.01" class="form-control" name="fiyat" id="duzenle_fiyat" required>
                            <small class="text-muted"><b>Örnek:</b> 100 (0 Yazarak Ücretsiz Teslimat Yapabilirsiniz)</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Durum</label>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" name="durum" id="duzenle_durum_switch" value="aktif">
                                <label class="form-check-label" for="duzenle_durum_switch">Aktif/Pasif</label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                        <button type="submit" name="gonderim_guncelle" class="btn btn-primary">Güncelle</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/main.js"></script>
    <script>
        function silmeOnayi(id) {
            Swal.fire({
                title: 'Emin misiniz?',
                text: "Bu gönderi ücreti kaydını silmek istediğinize emin misiniz?",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Evet, sil!',
                cancelButtonText: 'İptal'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'gonderim-ucreti.php?sil=' + id;
                }
            })
        }

        // TomSelect initialization
        document.addEventListener('DOMContentLoaded', function() {
            // Yeni ekleme modalı için TomSelect
            new TomSelect('#il_select', {
                placeholder: 'İl Aramak İçin Tıklayın...',
                allowEmptyOption: true,
                plugins: ['clear_button'],
                persist: false,
                createOnBlur: false,
                create: false,
                maxItems: 1,
                maxOptions: null, // Tüm seçenekleri göster
                searchField: 'text',
                render: {
                    option: function(data, escape) {
                        return '<div>' + escape(data.text) + '</div>';
                    }
                },
                onChange: function(value) {
                    const ilceSelect = document.querySelector('#ilce_select').tomselect;
                    const mahalleSelect = document.querySelector('#mahalle_select').tomselect;
                    
                    if (value) {
                        fetch(`ajax/get_ilceler.php?il_id=${value}`)
                            .then(response => response.json())
                            .then(data => {
                                ilceSelect.clear();
                                ilceSelect.clearOptions();
                                ilceSelect.addOption({value: '', text: 'İlçe Aramak İçin Tıklayın...'});
                                data.forEach(ilce => {
                                    ilceSelect.addOption({value: ilce.id, text: ilce.adi});
                                });
                                ilceSelect.enable();
                                mahalleSelect.disable();
                                mahalleSelect.clear();
                            });
                    } else {
                        ilceSelect.disable();
                        ilceSelect.clear();
                        mahalleSelect.disable();
                        mahalleSelect.clear();
                    }
                }
            });

            new TomSelect('#ilce_select', {
                placeholder: 'İlçe Aramak İçin Tıklayın...',
                allowEmptyOption: true,
                plugins: ['clear_button'],
                persist: false,
                createOnBlur: false,
                create: false,
                onChange: function(value) {
                    const mahalleSelect = document.querySelector('#mahalle_select').tomselect;
                    
                    if (value) {
                        fetch(`ajax/get_mahalleler.php?ilce_id=${value}`)
                            .then(response => response.json())
                            .then(data => {
                                mahalleSelect.clear();
                                mahalleSelect.clearOptions();
                                mahalleSelect.addOption({value: '', text: 'Mahalle Aramak İçin Tıklayın...'});
                                data.forEach(mahalle => {
                                    mahalleSelect.addOption({value: mahalle.id, text: mahalle.adi});
                                });
                                mahalleSelect.enable();
                            });
                    } else {
                        mahalleSelect.disable();
                        mahalleSelect.clear();
                    }
                }
            });

            new TomSelect('#mahalle_select', {
                placeholder: 'Mahalle Aramak İçin Tıklayın...',
                allowEmptyOption: true,
                plugins: ['clear_button'],
                persist: false,
                createOnBlur: false,
                create: false
            });

            // Düzenleme modalı için TomSelect
            new TomSelect('#duzenle_il_id', {
                placeholder: 'İl Aramak İçin Tıklayın...',
                allowEmptyOption: true,
                plugins: ['clear_button'],
                persist: false,
                createOnBlur: false,
                create: false,
                maxItems: 1,
                maxOptions: null, // Tüm seçenekleri göster
                searchField: 'text',
                render: {
                    option: function(data, escape) {
                        return '<div>' + escape(data.text) + '</div>';
                    }
                },
                onChange: function(value) {
                    const ilceSelect = document.querySelector('#duzenle_ilce_id').tomselect;
                    const mahalleSelect = document.querySelector('#duzenle_mahalle_id').tomselect;
                    
                    if (value) {
                        fetch(`ajax/get_ilceler.php?il_id=${value}`)
                            .then(response => response.json())
                            .then(data => {
                                ilceSelect.clear();
                                ilceSelect.clearOptions();
                                ilceSelect.addOption({value: '', text: 'İlçe Aramak İçin Tıklayın...'});
                                data.forEach(ilce => {
                                    ilceSelect.addOption({value: ilce.id, text: ilce.adi});
                                });
                                ilceSelect.enable();
                                mahalleSelect.disable();
                                mahalleSelect.clear();
                            });
                    } else {
                        ilceSelect.disable();
                        ilceSelect.clear();
                        mahalleSelect.disable();
                        mahalleSelect.clear();
                    }
                }
            });

            new TomSelect('#duzenle_ilce_id', {
                placeholder: 'İlçe Aramak İçin Tıklayın...',
                allowEmptyOption: true,
                plugins: ['clear_button'],
                persist: false,
                createOnBlur: false,
                create: false,
                onChange: function(value) {
                    const mahalleSelect = document.querySelector('#duzenle_mahalle_id').tomselect;
                    
                    if (value) {
                        fetch(`ajax/get_mahalleler.php?ilce_id=${value}`)
                            .then(response => response.json())
                            .then(data => {
                                mahalleSelect.clear();
                                mahalleSelect.clearOptions();
                                mahalleSelect.addOption({value: '', text: 'Mahalle Aramak İçin Tıklayın...'});
                                data.forEach(mahalle => {
                                    mahalleSelect.addOption({value: mahalle.id, text: mahalle.adi});
                                });
                                mahalleSelect.enable();
                            });
                    } else {
                        mahalleSelect.disable();
                        mahalleSelect.clear();
                    }
                }
            });

            new TomSelect('#duzenle_mahalle_id', {
                placeholder: 'Mahalle Aramak İçin Tıklayın...',
                allowEmptyOption: true,
                plugins: ['clear_button'],
                persist: false,
                createOnBlur: false,
                create: false
            });
        });

        // Düzenleme modalı açıldığında seçimleri ayarla
        function duzenleModal(gonderim) {
            document.getElementById('duzenle_id').value = gonderim.id;
            
            const ilSelect = document.querySelector('#duzenle_il_id').tomselect;
            const ilceSelect = document.querySelector('#duzenle_ilce_id').tomselect;
            const mahalleSelect = document.querySelector('#duzenle_mahalle_id').tomselect;

            // İl seçimini ayarla
            ilSelect.setValue(gonderim.il_id);
            
            // İlçeleri yükle ve seç
            fetch(`ajax/get_ilceler.php?il_id=${gonderim.il_id}`)
                .then(response => response.json())
                .then(data => {
                    ilceSelect.clear();
                    ilceSelect.clearOptions();
                    data.forEach(ilce => {
                        ilceSelect.addOption({value: ilce.id, text: ilce.adi});
                    });
                    ilceSelect.setValue(gonderim.ilce_id);
                    
                    // Mahalleleri yükle ve seç
                    return fetch(`ajax/get_mahalleler.php?ilce_id=${gonderim.ilce_id}`);
                })
                .then(response => response.json())
                .then(data => {
                    mahalleSelect.clear();
                    mahalleSelect.clearOptions();
                    data.forEach(mahalle => {
                        mahalleSelect.addOption({value: mahalle.id, text: mahalle.adi});
                    });
                    mahalleSelect.setValue(gonderim.mahalle_id);
                });

            document.getElementById('duzenle_fiyat').value = gonderim.fiyat;
            
            // Durum switch'ini ayarla
            document.getElementById('duzenle_durum_switch').checked = gonderim.durum === 'aktif';
            
            var duzenleModal = new bootstrap.Modal(document.getElementById('duzenleGonderimModal'));
            duzenleModal.show();
        }

        function durumDegistir(id, durum) {
            fetch('ajax/gonderim_durum_guncelle.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `id=${id}&durum=${durum ? 'aktif' : 'pasif'}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        title: 'Başarılı!',
                        text: 'Durum güncellendi',
                        icon: 'success',
                        timer: 1500,
                        showConfirmButton: false
                    });
                } else {
                    Swal.fire({
                        title: 'Hata!',
                        text: 'Durum güncellenirken bir hata oluştu',
                        icon: 'error'
                    });
                }
            })
            .catch(error => {
                Swal.fire({
                    title: 'Hata!',
                    text: 'Bir hata oluştu',
                    icon: 'error'
                });
            });
        }
    </script>
</body>
</html> 