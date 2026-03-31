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

// Hazır notları listele
try {
    $stmt = $db->query("SELECT * FROM hazir_notlar ORDER BY kategori, sira ASC");
    $notlar = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = "Veriler çekilirken bir hata oluştu.";
}

// Kategori listesini al
try {
    $stmt = $db->query("SELECT DISTINCT kategori FROM hazir_notlar ORDER BY kategori");
    $kategoriler = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch(PDOException $e) {
    $error = "Kategoriler çekilirken bir hata oluştu.";
}

// AJAX İşlemleri
if(isset($_POST['action'])) {
    try {
        switch($_POST['action']) {
            case 'ekle':
                $stmt = $db->prepare("INSERT INTO hazir_notlar (kategori, baslik, mesaj, sira, durum) VALUES (?, ?, ?, ?, ?)");
                $sonuc = $stmt->execute([
                    htmlspecialchars($_POST['kategori']),
                    htmlspecialchars($_POST['baslik']),
                    htmlspecialchars($_POST['mesaj']),
                    intval($_POST['sira']),
                    1
                ]);
                echo json_encode(['success' => $sonuc]);
                exit;

            case 'guncelle':
                $stmt = $db->prepare("UPDATE hazir_notlar SET kategori = ?, baslik = ?, mesaj = ?, sira = ?, durum = ? WHERE id = ?");
                $sonuc = $stmt->execute([
                    htmlspecialchars($_POST['kategori']),
                    htmlspecialchars($_POST['baslik']),
                    htmlspecialchars($_POST['mesaj']),
                    intval($_POST['sira']),
                    intval($_POST['durum']),
                    intval($_POST['id'])
                ]);
                echo json_encode(['success' => $sonuc]);
                exit;

            case 'sil':
                $stmt = $db->prepare("DELETE FROM hazir_notlar WHERE id = ?");
                $sonuc = $stmt->execute([intval($_POST['id'])]);
                echo json_encode(['success' => $sonuc]);
                exit;

            case 'getir':
                $stmt = $db->prepare("SELECT * FROM hazir_notlar WHERE id = ?");
                $stmt->execute([intval($_POST['id'])]);
                $not = $stmt->fetch(PDO::FETCH_ASSOC);
                echo json_encode($not);
                exit;
        }
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hazır Notlar - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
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
                    <h4 class="mb-0">Hazır Notlar</h4>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#notEkleModal">
                        <i class="bi bi-plus"></i> Yeni Hazır Not
                    </button>
                </div>

                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Kategori</th>
                                        <th>Başlık</th>
                                        <th>Mesaj</th>
                                        <th>Sıra</th>
                                        <th>Durum</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($notlar as $not): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($not['id']); ?></td>
                                        <td><?php echo htmlspecialchars($not['kategori']); ?></td>
                                        <td><?php echo htmlspecialchars($not['baslik']); ?></td>
                                        <td><?php echo mb_substr(htmlspecialchars($not['mesaj']), 0, 30) . '...'; ?></td>
                                        <td><?php echo htmlspecialchars($not['sira']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $not['durum'] == 1 ? 'success' : 'danger'; ?>">
                                                <?php echo $not['durum'] == 1 ? 'Aktif' : 'Pasif'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-2">
                                                <button class="btn btn-sm btn-light duzenle-btn" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#notDuzenleModal"
                                                        data-id="<?php echo htmlspecialchars($not['id']); ?>"
                                                        title="Düzenle">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <button class="btn btn-sm btn-light sil-btn" 
                                                        data-id="<?php echo htmlspecialchars($not['id']); ?>"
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
    </div>

    <!-- Not Ekle Modal -->
    <div class="modal fade" id="notEkleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Yeni Hazır Not Ekle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="notEkleForm">
                        <div class="mb-3">
                            <label class="form-label">Kategori</label>
                            <input type="text" class="form-control" name="kategori" list="kategoriler" required>
                            <datalist id="kategoriler">
                                <?php foreach($kategoriler as $kategori): ?>
                                    <option value="<?php echo htmlspecialchars($kategori); ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Başlık</label>
                            <input type="text" class="form-control" name="baslik" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Mesaj</label>
                            <textarea class="form-control" name="mesaj" rows="4" required></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Sıra</label>
                            <input type="number" class="form-control" name="sira" value="0" required>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="button" class="btn btn-primary" id="notEkleBtn">Kaydet</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Not Düzenle Modal -->
    <div class="modal fade" id="notDuzenleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Not Düzenle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="notDuzenleForm">
                        <input type="hidden" name="id">
                        <div class="mb-3">
                            <label class="form-label">Kategori</label>
                            <input type="text" class="form-control" name="kategori" list="kategoriler" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Başlık</label>
                            <input type="text" class="form-control" name="baslik" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Mesaj</label>
                            <textarea class="form-control" name="mesaj" rows="4" required></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Sıra</label>
                            <input type="number" class="form-control" name="sira" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Durum</label>
                            <select class="form-select" name="durum">
                                <option value="1">Aktif</option>
                                <option value="0">Pasif</option>
                            </select>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="button" class="btn btn-primary" id="notDuzenleBtn">Güncelle</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>
    <script src="js/main.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Not Ekleme
        document.getElementById('notEkleBtn').addEventListener('click', function() {
            const form = document.getElementById('notEkleForm');
            const formData = new FormData(form);
            formData.append('action', 'ekle');

            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if(data.success) {
                    Swal.fire({
                        title: 'Başarılı!',
                        text: 'Not başarıyla eklendi.',
                        icon: 'success'
                    }).then(() => {
                        window.location.reload();
                    });
                }
            });
        });

        // Not Düzenleme
        document.querySelectorAll('.duzenle-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const id = this.dataset.id;
                const formData = new FormData();
                formData.append('action', 'getir');
                formData.append('id', id);

                fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    const form = document.getElementById('notDuzenleForm');
                    form.id.value = data.id;
                    form.kategori.value = data.kategori;
                    form.baslik.value = data.baslik;
                    form.mesaj.value = data.mesaj;
                    form.sira.value = data.sira;
                    form.durum.value = data.durum;
                });
            });
        });

        // Not Güncelleme
        document.getElementById('notDuzenleBtn').addEventListener('click', function() {
            const form = document.getElementById('notDuzenleForm');
            const formData = new FormData(form);
            formData.append('action', 'guncelle');

            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if(data.success) {
                    Swal.fire({
                        title: 'Başarılı!',
                        text: 'Not başarıyla güncellendi.',
                        icon: 'success'
                    }).then(() => {
                        window.location.reload();
                    });
                }
            });
        });

        // Not Silme
        document.querySelectorAll('.sil-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const id = this.dataset.id;
                
                Swal.fire({
                    title: 'Emin misiniz?',
                    text: "Bu notu silmek istediğinizden emin misiniz?",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Evet, Sil',
                    cancelButtonText: 'İptal'
                }).then((result) => {
                    if (result.isConfirmed) {
                        const formData = new FormData();
                        formData.append('action', 'sil');
                        formData.append('id', id);

                        fetch(window.location.href, {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => {
                            if(data.success) {
                                Swal.fire({
                                    title: 'Başarılı!',
                                    text: 'Not başarıyla silindi.',
                                    icon: 'success'
                                }).then(() => {
                                    window.location.reload();
                                });
                            }
                        });
                    }
                });
            });
        });
    });
    </script>
</body>
</html>
