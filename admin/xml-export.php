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
        header("Location: xml-export.php?hata=csrf");
        exit;
    }

    // XML Link oluşturma işlemi
    if (isset($_POST['xml_link_olustur'])) {
        $baslik = htmlspecialchars($_POST['baslik']);
        $stok_durumu = htmlspecialchars($_POST['stok_durumu']);
        $token = bin2hex(random_bytes(32)); // Güvenli token oluştur

        try {
            $db->beginTransaction();

            // Ana XML link kaydını oluştur
            $stmt = $db->prepare("INSERT INTO xml_linkler (baslik, stok_durumu, token) VALUES (?, ?, ?)");
            if ($stmt->execute([$baslik, $stok_durumu, $token])) {
                $xml_link_id = $db->lastInsertId();

                // Seçilen kategorileri kaydet
                if (!empty($_POST['kategori_id']) && is_array($_POST['kategori_id'])) {
                    $kategori_ids = array_filter($_POST['kategori_id']); // Boş değerleri temizle
                    if (!empty($kategori_ids)) {
                        $stmt = $db->prepare("INSERT INTO xml_link_kategoriler (xml_link_id, kategori_id) VALUES (?, ?)");
                        foreach ($kategori_ids as $kategori_id) {
                            $stmt->execute([$xml_link_id, $kategori_id]);
                        }
                    }
                }

                $db->commit();
                header("Location: xml-export.php?basari=link_olusturuldu");
                exit;
            }
        } catch (Exception $e) {
            $db->rollBack();
            header("Location: xml-export.php?hata=link_olusturulamadi");
            exit;
        }
    }

    // XML Link silme işlemi
    if (isset($_POST['xml_link_sil'])) {
        $link_id = (int)$_POST['link_id'];
        try {
            $db->beginTransaction();
            
            // Önce ilişkili kategorileri sil
            $stmt = $db->prepare("DELETE FROM xml_link_kategoriler WHERE xml_link_id = ?");
            $stmt->execute([$link_id]);
            
            // Sonra ana kaydı sil
            $stmt = $db->prepare("DELETE FROM xml_linkler WHERE id = ?");
            if ($stmt->execute([$link_id])) {
                $db->commit();
                header("Location: xml-export.php?basari=link_silindi");
                exit;
            }
        } catch (Exception $e) {
            $db->rollBack();
            header("Location: xml-export.php?hata=link_silinemedi");
            exit;
        }
    }
}

// Mevcut XML linklerini getir
$xml_linkler = $db->query("SELECT xl.*, GROUP_CONCAT(k.kategori_adi) as kategori_adlari 
                          FROM xml_linkler xl 
                          LEFT JOIN xml_link_kategoriler xlk ON xl.id = xlk.xml_link_id 
                          LEFT JOIN kategoriler k ON xlk.kategori_id = k.kategori_id 
                          WHERE xl.durum = 1 
                          GROUP BY xl.id 
                          ORDER BY xl.olusturma_tarihi DESC")->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>XML Export - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        .table-responsive {
            overflow: visible !important;
        }
        .kategori-wrapper {
            cursor: pointer;
            position: relative;
        }
        .kategori-liste {
            display: none;
            top: 100%;
            left: 0;
            position: absolute;
            background: white;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            border-radius: 0.375rem;
            padding: 0.5rem 0;
            z-index: 9999;
            min-width: 200px;
        }
        .kategori-wrapper:hover .kategori-liste {
            display: block;
        }
        .kategori-liste .py-1 {
            padding: 0.5rem 1rem;
            color: #495057;
        }
        .kategori-liste .py-1:hover {
            background-color: #f8f9fa;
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

            <!-- XML Export -->
            <div class="content">
                <div class="row">
                    <!-- XML Linkler -->
                    <div class="col-12 mb-4">
                        <div class="card shadow-sm border-0">
                            <div class="card-header bg-gradient-primary py-3">
                                <div class="d-flex align-items-center justify-content-between">
                                    <div>
                                        <h5 class="mb-0">Canlı XML Linkler</h5>
                                        <small class="text-purple-50">Mevcut XML linklerini görüntüleyin ve yönetin.</small>
                                    </div>
                                    <div>
                                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#yeniLinkModal">
                                            <i class="bi bi-plus-circle me-2"></i>Yeni XML Link Oluştur
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="card-body p-4">
                                <!-- XML Linkler Tablosu -->
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Başlık</th>
                                                <th>Kategori</th>
                                                <th>Stok Durumu</th>
                                                <th>XML Link</th>
                                                <th>Tarih</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($xml_linkler as $link): ?>
                                            <tr>
                                                <td class="fw-medium"><?php echo htmlspecialchars($link['baslik']); ?></td>
                                                <td>
                                                    <?php 
                                                    $kategoriler = explode(',', $link['kategori_adlari']);
                                                    if (!empty($kategoriler[0])) {
                                                        echo '<div class="kategori-wrapper">';
                                                        echo '<span class="d-inline-block">' . htmlspecialchars(trim($kategoriler[0]));
                                                        if (count($kategoriler) > 1) {
                                                            echo ' <span class="text-muted"><i class="bi bi-three-dots"></i></span>';
                                                        }
                                                        echo '</span>';
                                                        
                                                        if (count($kategoriler) > 1) {
                                                            echo '<div class="kategori-liste">';
                                                            foreach ($kategoriler as $index => $kategori) {
                                                                if ($index > 0) {
                                                                    echo '<div class="py-1">' . htmlspecialchars(trim($kategori)) . '</div>';
                                                                }
                                                            }
                                                            echo '</div>';
                                                        }
                                                        echo '</div>';
                                                    } else {
                                                        echo '<span class="text-muted">Tüm Kategoriler</span>';
                                                    }
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php
                                                    switch($link['stok_durumu']) {
                                                        case 'var':
                                                            echo '<span class="badge bg-success-subtle text-success">Stokta Var</span>';
                                                            break;
                                                        case 'yok':
                                                            echo '<span class="badge bg-danger-subtle text-danger">Stokta Yok</span>';
                                                            break;
                                                        default:
                                                            echo '<span class="badge bg-secondary-subtle text-secondary">Tümü</span>';
                                                    }
                                                    ?>
                                                </td>
                                                <td>
                                                    <div class="input-group input-group-sm" style="max-width: 400px;">
                                                        <input type="text" class="form-control" value="<?php echo $domain; ?>/xml.php?token=<?php echo $link['token']; ?>" readonly>
                                                        <button class="btn btn-outline-primary copy-btn" type="button" data-clipboard-text="<?php echo $domain; ?>/xml.php?token=<?php echo $link['token']; ?>">
                                                            <i class="bi bi-clipboard me-1"></i>Kopyala
                                                        </button>
                                                    </div>
                                                </td>
                                                <td><?php echo date('d.m.Y H:i', strtotime($link['olusturma_tarihi'])); ?></td>
                                                <td>
                                                    <form action="" method="POST" class="d-inline">
                                                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                                        <input type="hidden" name="link_id" value="<?php echo $link['id']; ?>">
                                                        <button type="submit" name="xml_link_sil" class="btn btn-sm btn-danger" onclick="return confirm('Bu XML linki silmek istediğinize emin misiniz?')">
                                                            <i class="bi bi-trash me-1"></i>Sil
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                            <?php if (empty($xml_linkler)): ?>
                                            <tr>
                                                <td colspan="6" class="text-center py-4 text-muted">
                                                    <i class="bi bi-info-circle me-2"></i>Henüz oluşturulmuş XML link bulunmuyor.
                                                </td>
                                            </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Yeni Link Modal -->
                    <div class="modal fade" id="yeniLinkModal" tabindex="-1">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Yeni XML Link Oluştur</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <form action="" method="POST">
                                    <div class="modal-body">
                                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                        
                                        <div class="mb-3">
                                            <label class="form-label">Başlık</label>
                                            <input type="text" name="baslik" class="form-control" required>
                                                <div class="form-text">XML linki için tanımlayıcı bir başlık girin.</div>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label">Kategori</label>
                                            <select class="form-select" name="kategori_id[]" multiple size="6">
                                                    <option value="">Tüm Kategoriler</option>
                                                    <?php
                                                    $kategoriler_query = "SELECT * FROM kategoriler WHERE durum = 1 ORDER BY kategori_adi ASC";
                                                    $stmt = $db->query($kategoriler_query);
                                                    while ($kategori = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                                        echo '<option value="' . $kategori['kategori_id'] . '">' . htmlspecialchars($kategori['kategori_adi']) . '</option>';
                                                    }
                                                    ?>
                                                </select>
                                                <div class="form-text">Birden fazla kategori seçmek için CTRL (Windows) veya CMD (Mac) tuşuna basılı tutarak seçim yapabilirsiniz.</div>
                                            </div>

                                        <div class="mb-3">
                                            <label class="form-label">Stok Durumu</label>
                                            <select class="form-select" name="stok_durumu">
                                                    <option value="tumu">Tümü</option>
                                                    <option value="var">Stokta Var</option>
                                                    <option value="yok">Stokta Yok</option>
                                                </select>
                                                <div class="form-text">XML'de listelenecek ürünlerin stok durumunu seçin.</div>

                                            </div>
                                        </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">İptal</button>
                                        <button type="submit" name="xml_link_olustur" class="btn btn-primary">
                                            <i class="bi bi-plus-circle me-1"></i>Oluştur
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- XML İndir -->
                    <div class="col-12">
                        <div class="card shadow-sm border-0">
                            <div class="card-header bg-gradient-primary py-3">
                                <div class="d-flex align-items-center">
                                    <i class="bi bi-file-earmark-code fs-3 me-2"></i>
                                    <div>
                                        <h5 class="mb-0">XML İndir</h5>
                                        <small class="text-purple-50">Ürünleri XML formatında indirin.</small>
                                    </div>
                                </div>
                            </div>
                            <div class="card-body p-4">
                                <form action="xml-download.php" method="POST" class="w-100">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label fw-medium">Kategori</label>
                                                <select class="form-select" name="kategori_id[]" multiple size="8">
                                                    <option value="">Tüm Kategoriler</option>
                                                    <?php
                                                    $kategoriler_query = "SELECT * FROM kategoriler WHERE durum = 1 ORDER BY kategori_adi ASC";
                                                    $stmt = $db->query($kategoriler_query);
                                                    while ($kategori = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                                        echo '<option value="' . $kategori['kategori_id'] . '">' . htmlspecialchars($kategori['kategori_adi']) . '</option>';
                                                    }
                                                    ?>
                                                </select>
                                                <div class="form-text">Birden fazla kategori seçmek için CTRL (Windows) veya CMD (Mac) tuşuna basılı tutarak seçim yapabilirsiniz.</div>
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label fw-medium">Stok Durumu</label>
                                                <select class="form-select" name="stok_durumu">
                                                    <option value="">Tümü</option>
                                                    <option value="var">Stokta Var</option>
                                                    <option value="yok">Stokta Yok</option>
                                                </select>
                                            </div>
                                            
                                            <div class="mb-3 mt-4">
                                                <button type="submit" name="xml_export" class="btn btn-primary w-100">
                                                    <i class="bi bi-download me-2"></i>XML İndir
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/clipboard@2.0.8/dist/clipboard.min.js"></script>
    <script>
        // Clipboard.js başlatma
        new ClipboardJS('.copy-btn').on('success', function(e) {
            Swal.fire({
                title: 'Başarılı!',
                text: 'Link kopyalandı.',
                icon: 'success',
                timer: 1500,
                showConfirmButton: false
            });
            e.clearSelection();
        });
    </script>
    <script src="js/main.js"></script>
</body>
</html>
