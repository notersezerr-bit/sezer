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
        header("Location: iletisim-merkezi.php?hata=csrf");
        exit;
    }
}

// Mesaj silme işlemi
if (isset($_POST['sil']) && isset($_POST['id'])) {
    $id = intval($_POST['id']);
    $stmt = $db->prepare("DELETE FROM iletisim_merkezi WHERE id = ?");
    $stmt->execute([$id]);
    header("Location: iletisim-merkezi.php?durum=silindi");
    exit;
}

// Mesaj okuma işlemi
if (isset($_POST['oku']) && isset($_POST['id'])) {
    $id = intval($_POST['id']);
    $stmt = $db->prepare("UPDATE iletisim_merkezi SET durum = 1 WHERE id = ?");
    $stmt->execute([$id]);
    
    // Mesaj detaylarını getir
    $stmt = $db->prepare("SELECT * FROM iletisim_merkezi WHERE id = ?");
    $stmt->execute([$id]);
    $mesaj = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($mesaj) {
        echo json_encode([
            'durum' => 'basarili',
            'mesaj' => $mesaj
        ]);
    } else {
        echo json_encode([
            'durum' => 'hata',
            'mesaj' => 'Mesaj bulunamadı'
        ]);
    }
    exit;
}

// Tüm mesajları getir
$stmt = $db->query("SELECT * FROM iletisim_merkezi ORDER BY olusturma_tarihi DESC");
$mesajlar = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>İletişim Merkezi - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <style>
        .message-preview {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 300px;
        }
        .badge.bg-new {
            background-color: #0d6efd;
        }
        .badge.bg-read {
            background-color: #198754;
        }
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
                    <h4 class="mb-0">İletişim Merkezi</h4>
                </div>

                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <?php if (empty($mesajlar)): ?>
                                <div class="text-center py-5">
                                    <i class="bi bi-envelope-open text-muted" style="font-size: 4rem;"></i>
                                    <h5 class="mt-3">Henüz Mesaj Bulunmuyor</h5>
                                    <p class="text-muted">İletişim merkezinde görüntülenecek mesaj bulunmamaktadır.</p>
                                </div>
                            <?php else: ?>
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Gönderen</th>
                                        <th>Konu</th>
                                        <th>Mesaj</th>
                                        <th>Tarih</th>
                                        <th>Durum</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($mesajlar as $mesaj): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($mesaj['id']); ?></td>
                                        <td><?php echo htmlspecialchars($mesaj['ad_soyad']); ?></td>
                                        <td><?php echo htmlspecialchars($mesaj['konu']); ?></td>
                                        <td class="message-preview"><?php echo htmlspecialchars($mesaj['mesaj']); ?></td>
                                        <td><?php echo date('d.m.Y H:i', strtotime($mesaj['olusturma_tarihi'])); ?></td>
                                        <td>
                                            <span class="badge <?php echo $mesaj['durum'] == 0 ? 'bg-new' : 'bg-read'; ?>">
                                                <?php echo $mesaj['durum'] == 0 ? 'Yeni' : 'Okundu'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-light" onclick="mesajOku(<?php echo $mesaj['id']; ?>)" title="Oku">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <button class="btn btn-sm btn-light btn-delete" onclick="mesajSil(<?php echo $mesaj['id']; ?>)" title="Sil">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Mesaj Okuma Modal -->
        <div class="modal fade" id="mesajOkuModal" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Mesaj Detayı</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <strong>Gönderen:</strong>
                            <p id="modalGonderen"></p>
                        </div>
                        <div class="mb-3">
                            <strong>E-posta:</strong>
                            <p id="modalEmail"></p>
                        </div>
                        <div class="mb-3">
                            <strong>Telefon:</strong>
                            <p id="modalTelefon"></p>
                        </div>
                        <div class="mb-3">
                            <strong>Konu:</strong>
                            <p id="modalKonu"></p>
                        </div>
                        <div class="mb-3">
                            <strong>Mesaj:</strong>
                            <p id="modalMesaj"></p>
                        </div>
                        <div>
                            <strong>Tarih:</strong>
                            <p id="modalTarih"></p>
                        </div>
                        <div>
                            <strong>IP Adresi:</strong>
                            <p id="modalIp"></p>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="js/main.js"></script>
    <script>
        // Mesaj okuma fonksiyonu
        function mesajOku(id) {
            const formData = new FormData();
            formData.append('oku', '1');
            formData.append('id', id);
            formData.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');

            fetch('iletisim-merkezi.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.durum === 'basarili') {
                    const mesaj = data.mesaj;
                    document.getElementById('modalGonderen').textContent = mesaj.ad_soyad;
                    document.getElementById('modalEmail').textContent = mesaj.email;
                    document.getElementById('modalTelefon').textContent = mesaj.telefon || '-';
                    document.getElementById('modalKonu').textContent = mesaj.konu;
                    document.getElementById('modalMesaj').textContent = mesaj.mesaj;
                    document.getElementById('modalTarih').textContent = new Date(mesaj.olusturma_tarihi).toLocaleString('tr-TR');
                    document.getElementById('modalIp').textContent = mesaj.ip_adresi || 'Belirtilmemiş';
                    
                    // Modalı göster
                    const mesajModal = new bootstrap.Modal(document.getElementById('mesajOkuModal'));
                    mesajModal.show();
                    
                    // Modal kapatıldığında sayfayı yenile
                    document.getElementById('mesajOkuModal').addEventListener('hidden.bs.modal', function () {
                        location.reload();
                    });
                }
            });
        }

        // Mesaj silme fonksiyonu
        function mesajSil(id) {
            if (confirm('Bu mesajı silmek istediğinizden emin misiniz?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="hidden" name="sil" value="1">
                    <input type="hidden" name="id" value="${id}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
    </script>
</body>
</html>
