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
        header("Location: odeme-bildirimleri.php?hata=csrf");
        exit;
    }
}

// İstatistikleri al
$stats = [
    'total' => 0,
    'approved' => 0,
    'pending' => 0,
    'rejected' => 0
];

$sql_stats = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN durum = 'onaylandi' THEN 1 ELSE 0 END) as approved,
    SUM(CASE WHEN durum = 'beklemede' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN durum = 'reddedildi' THEN 1 ELSE 0 END) as rejected
FROM odeme_bildirimleri";

$result_stats = $db->query($sql_stats);
if ($row_stats = $result_stats->fetch(PDO::FETCH_ASSOC)) {
    $stats['total'] = $row_stats['total'];
    $stats['approved'] = $row_stats['approved'];
    $stats['pending'] = $row_stats['pending'];
    $stats['rejected'] = $row_stats['rejected'];
}

// Sayfalama için değişkenler
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Durum filtresi
$status_filter = "";
$params = [];
if (isset($_GET['durum']) && in_array($_GET['durum'], ['beklemede', 'onaylandi', 'reddedildi'])) {
    $status_filter = "WHERE odeme_bildirimleri.durum = :durum";
    $params[':durum'] = $_GET['durum'];
}

// Toplam kayıt sayısını hesapla
$sql_count = "SELECT COUNT(*) as total FROM odeme_bildirimleri $status_filter";
$stmt_count = $db->prepare($sql_count);
if ($status_filter) {
    $stmt_count->bindValue(':durum', $_GET['durum'], PDO::PARAM_STR);
}
$stmt_count->execute();
$row_count = $stmt_count->fetch(PDO::FETCH_ASSOC);
$total_records = $row_count['total'];

// Toplam sayfa sayısını hesapla
$total_pages = max(1, ceil($total_records / $limit));

// Geçerli sayfa numarasını kontrol et
if ($page > $total_pages) {
    header("Location: odeme-bildirimleri.php?page=1" . (isset($_GET['durum']) ? '&durum='.$_GET['durum'] : ''));
    exit;
}

// Bildirimleri al
$sql = "SELECT 
    odeme_bildirimleri.*,
    COALESCE(m.ad_soyad, mm.ad_soyad) as musteri_adi,
    COALESCE(m.email, mm.email) as musteri_email,
    COALESCE(m.telefon, mm.telefon) as musteri_telefon,
    s.siparis_kodu,
    s.toplam_tutar as siparis_tutari,
    GROUP_CONCAT(CONCAT(u.urun_adi, ' (', sd.adet, ' adet - ₺', u.fiyat, ')') SEPARATOR ', ') as siparis_urunleri,
    odeme_bildirimleri.gonderen_adsoyad,
    odeme_bildirimleri.tutar as odeme_tutari
FROM odeme_bildirimleri
LEFT JOIN musteriler m ON odeme_bildirimleri.musteri_id = m.musteri_id
LEFT JOIN misafir_musteriler mm ON odeme_bildirimleri.misafir_id = mm.misafir_id
LEFT JOIN siparisler s ON odeme_bildirimleri.siparis_id = s.siparis_id
LEFT JOIN siparis_detaylari sd ON s.siparis_id = sd.siparis_id
LEFT JOIN urunler u ON sd.urun_id = u.urun_id
$status_filter
GROUP BY odeme_bildirimleri.bildirim_id
ORDER BY odeme_bildirimleri.bildirim_tarihi DESC
LIMIT :offset, :limit";

$stmt = $db->prepare($sql);
if ($status_filter) {
    $stmt->bindValue(':durum', $_GET['durum'], PDO::PARAM_STR);
}
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->execute();
$result = $stmt;

?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ödeme Bildirimleri - E-Ticaret Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/style.css">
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
                <div class="dashboard-cards">
                    <div class="card">
                        <div class="card-body">
                            <div class="card-icon bg-light-blue">
                                <i class="bi bi-credit-card"></i>
                            </div>
                            <div class="card-info">
                                <h6>Toplam Bildirim</h6>
                                <h4><?php echo $stats['total']; ?></h4>
                            </div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            <div class="card-icon bg-light-green">
                                <i class="bi bi-check-circle"></i>
                            </div>
                            <div class="card-info">
                                <h6>Onaylanan</h6>
                                <h4><?php echo $stats['approved']; ?></h4>
                            </div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            <div class="card-icon bg-light-yellow">
                                <i class="bi bi-clock"></i>
                            </div>
                            <div class="card-info">
                                <h6>Bekleyen</h6>
                                <h4><?php echo $stats['pending']; ?></h4>
                            </div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-body">
                            <div class="card-icon bg-light-red">
                                <i class="bi bi-x-circle"></i>
                            </div>
                            <div class="card-info">
                                <h6>Reddedilen</h6>
                                <h4><?php echo $stats['rejected']; ?></h4>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card table-card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5>Ödeme Bildirimleri</h5>
                        <div class="d-flex gap-2">
                            <select id="durumFilter" class="form-select form-select-sm">
                                <option value="">Tüm Durumlar</option>
                                <option value="beklemede">Beklemede</option>
                                <option value="onaylandi">Onaylandı</option>
                                <option value="reddedildi">Reddedildi</option>
                            </select>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Bildirim No</th>
                                        <th>Müşteri</th>
                                        <th>Tutar</th>
                                        <th>Banka</th>
                                        <th>Tarih</th>
                                        <th>Durum</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($result->rowCount() == 0): ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-4">
                                            <div class="d-flex flex-column align-items-center">
                                                <i class="bi bi-inbox text-muted" style="font-size: 3rem;"></i>
                                                <h5 class="mt-3 mb-2">Henüz Ödeme Bildirimi Yok</h5>
                                                <p class="text-muted mb-0">Şu anda görüntülenecek ödeme bildirimi bulunmuyor.</p>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php else: ?>
                                    <?php while ($row = $result->fetch(PDO::FETCH_ASSOC)): ?>
                                    <tr>
                                        <td>#<?php echo htmlspecialchars($row['bildirim_no']); ?></td>
                                        <td><?php echo htmlspecialchars($row['musteri_adi']); ?></td>
                                        <td>₺<?php echo number_format($row['siparis_tutari'], 2, ',', '.'); ?></td>
                                        <td><?php echo htmlspecialchars($row['banka']); ?></td>
                                        <td><?php echo date('d.m.Y', strtotime($row['islem_tarihi'])); ?></td>
                                        <td>
                                            <?php
                                            $badge_class = 'bg-warning';
                                            if ($row['durum'] == 'onaylandi') {
                                                $badge_class = 'bg-success';
                                            } elseif ($row['durum'] == 'reddedildi') {
                                                $badge_class = 'bg-danger';
                                            }
                                            ?>
                                            <span class="badge <?php echo $badge_class; ?>">
                                                <?php echo ucfirst($row['durum']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <button class="btn btn-icon btn-light-info" data-bs-toggle="modal" data-bs-target="#bildirimDetayModal" 
                                                    data-bildirim-id="<?php echo $row['bildirim_id']; ?>"
                                                    data-bildirim-no="<?php echo $row['bildirim_no']; ?>"
                                                    data-musteri-adi="<?php echo $row['musteri_adi']; ?>"
                                                    data-musteri-email="<?php echo $row['musteri_email']; ?>"
                                                    data-musteri-telefon="<?php echo $row['musteri_telefon']; ?>"
                                                    data-tutar="<?php echo $row['siparis_tutari']; ?>"
                                                    data-banka="<?php echo $row['banka']; ?>"
                                                    data-islem-tarihi="<?php echo $row['islem_tarihi']; ?>"
                                                    data-dekont-url="<?php echo $row['dekont_url']; ?>"
                                                    data-musteri-notu="<?php echo $row['musteri_notu']; ?>"
                                                    data-siparis-kodu="<?php echo $row['siparis_kodu']; ?>"
                                                    data-siparis-urunleri="<?php echo htmlspecialchars($row['siparis_urunleri']); ?>"
                                                    data-gonderen-adsoyad="<?php echo htmlspecialchars($row['gonderen_adsoyad']); ?>"
                                                    data-durum="<?php echo $row['durum']; ?>"
                                                    data-odeme-tutari="<?php echo $row['odeme_tutari']; ?>">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                                <button class="btn btn-icon btn-light-success" data-bs-toggle="modal" data-bs-target="#durumGuncellemeModal" 
                                                    data-bildirim-id="<?php echo $row['bildirim_id']; ?>"
                                                    data-durum="<?php echo $row['durum']; ?>">
                                                    <i class="bi bi-arrow-repeat"></i>
                                                </button>
                                                <button class="btn btn-icon btn-light-danger btn-sil" 
                                                    data-bildirim-id="<?php echo $row['bildirim_id']; ?>"
                                                    data-bildirim-no="<?php echo $row['bildirim_no']; ?>">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center p-3">
                        <div class="text-muted">
                            Toplam <span class="fw-medium"><?php echo $total_records; ?></span> bildirim
                        </div>
                        <?php if ($total_pages > 1): ?>
                        <nav aria-label="Page navigation">
                            <ul class="pagination pagination-sm mb-0">
                                <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page-1; ?><?php echo isset($_GET['durum']) ? '&durum='.$_GET['durum'] : ''; ?>">Önceki</a>
                                </li>
                                <?php endif; ?>
                                
                                <?php
                                $start_page = max(1, min($page - 2, $total_pages - 4));
                                $end_page = min($total_pages, max(5, $page + 2));
                                
                                if ($start_page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=1<?php echo isset($_GET['durum']) ? '&durum='.$_GET['durum'] : ''; ?>">1</a>
                                    </li>
                                    <?php if ($start_page > 2): ?>
                                        <li class="page-item disabled"><span class="page-link">...</span></li>
                                    <?php endif; ?>
                                <?php endif; ?>
                                
                                <?php for($i = $start_page; $i <= $end_page; $i++): ?>
                                <li class="page-item <?php echo ($page == $i) ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?><?php echo isset($_GET['durum']) ? '&durum='.$_GET['durum'] : ''; ?>"><?php echo $i; ?></a>
                                </li>
                                <?php endfor; ?>
                                
                                <?php if ($end_page < $total_pages): ?>
                                    <?php if ($end_page < $total_pages - 1): ?>
                                        <li class="page-item disabled"><span class="page-link">...</span></li>
                                    <?php endif; ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $total_pages; ?><?php echo isset($_GET['durum']) ? '&durum='.$_GET['durum'] : ''; ?>"><?php echo $total_pages; ?></a>
                                    </li>
                                <?php endif; ?>
                                
                                <?php if ($page < $total_pages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page+1; ?><?php echo isset($_GET['durum']) ? '&durum='.$_GET['durum'] : ''; ?>">Sonraki</a>
                                </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bildirim Detay Modal -->
    <div class="modal fade" id="bildirimDetayModal" tabindex="-1" aria-labelledby="bildirimDetayModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="bildirimDetayModalLabel">Ödeme Bildirimi Detayı</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <h6>Bildirim Bilgileri</h6>
                            <table class="table table-sm">
                                <tr>
                                    <th>Bildirim No:</th>
                                    <td id="modalBildirimNo"></td>
                                </tr>
                                <tr>
                                    <th>Gönderen Ad Soyad:</th>
                                    <td id="modalGonderenAdSoyad"></td>
                                </tr>
                                <tr>
                                    <th>Durum:</th>
                                    <td id="modalDurum"></td>
                                </tr>
                                <tr>
                                    <th>Tarih:</th>
                                    <td id="modalTarih"></td>
                                </tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <h6>Müşteri Bilgileri</h6>
                            <table class="table table-sm">
                                <tr>
                                    <th>Ad Soyad:</th>
                                    <td id="modalMusteriAdi"></td>
                                </tr>
                                <tr>
                                    <th>E-posta:</th>
                                    <td id="modalMusteriEmail"></td>
                                </tr>
                                <tr>
                                    <th>Telefon:</th>
                                    <td id="modalMusteriTelefon"></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-md-6">
                            <h6>Ödeme Bilgileri</h6>
                            <table class="table table-sm">
                                <tr>
                                    <th>Banka:</th>
                                    <td id="modalBanka"></td>
                                </tr>
                                <tr>
                                    <th>Tutar:</th>
                                    <td id="modalTutar"></td>
                                </tr>
                                <tr>
                                    <th>İşlem Tarihi:</th>
                                    <td id="modalIslemTarihi"></td>
                                </tr>
                                <tr>
                                    <th>Sipariş Kodu:</th>
                                    <td id="modalSiparisKodu"></td>
                                </tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <h6>Dekont Görüntüsü</h6>
                            <img id="modalDekont" src="" alt="Dekont" class="img-fluid">
                        </div>
                    </div>
                    <div class="row mt-3">
                        <div class="col-12">
                            <h6>Sipariş Ürünleri ve Tutarı</h6>
                            <p class="mb-3" id="modalSiparisUrunleri"></p>
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div>
                                    <strong>Sipariş Tutarı:</strong>
                                    <span id="modalSiparisTutari"></span>
                                </div>
                                <div>
                                    <strong>Ödeme Tutarı:</strong>
                                    <span id="modalOdemeTutari"></span>
                                </div>
                            </div>
                            <h6>Müşteri Notu</h6>
                            <p class="mb-0" id="modalMusteriNotu"></p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-success" id="btnOnayla">Onayla</button>
                    <button type="button" class="btn btn-danger" id="btnReddet">Reddet</button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Durum Güncelleme Modal -->
    <div class="modal fade" id="durumGuncellemeModal" tabindex="-1" aria-labelledby="durumGuncellemeModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="durumGuncellemeModalLabel">Ödeme Durumu Güncelle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="durumGuncellemeForm">
                        <input type="hidden" id="bildirimId" name="bildirim_id">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <div class="mb-3">
                            <label class="form-label">Yeni Durum</label>
                            <select class="form-select" id="yeniDurum" name="yeni_durum">
                                <option value="onaylandi">Onaylandı</option>
                                <option value="reddedildi">Reddedildi</option>
                                <option value="beklemede">Beklemede</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Not</label>
                            <textarea class="form-control" id="durumNotu" name="admin_notu" rows="3" placeholder="Durum güncellemesi ile ilgili not ekleyin..."></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="button" class="btn btn-primary" id="durumGuncelle">Güncelle</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Yeni Bildirim Modal -->
    <div class="modal fade" id="yeniBildirimModal" tabindex="-1" aria-labelledby="yeniBildirimModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="yeniBildirimModalLabel">Yeni Ödeme Bildirimi</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="yeniBildirimForm">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <div class="mb-3">
                            <label class="form-label">Müşteri Bilgileri</label>
                            <input type="text" class="form-control mb-2" placeholder="Ad Soyad">
                            <input type="email" class="form-control mb-2" placeholder="E-posta">
                            <input type="tel" class="form-control" placeholder="Telefon">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Ödeme Bilgileri</label>
                            <select class="form-select mb-2">
                                <option value="">Banka Seçin</option>
                                <option value="garanti">Garanti Bankası</option>
                                <option value="isbank">İş Bankası</option>
                                <option value="akbank">Akbank</option>
                            </select>
                            <input type="number" class="form-control mb-2" placeholder="Tutar">
                            <input type="datetime-local" class="form-control" placeholder="İşlem Tarihi">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Dekont</label>
                            <input type="file" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Not</label>
                            <textarea class="form-control" rows="3" placeholder="Varsa eklemek istediğiniz not..."></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="button" class="btn btn-primary">Bildirim Oluştur</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // CSRF token'ı global olarak tanımla
            const csrfToken = '<?php echo $_SESSION['csrf_token']; ?>';
            
            // Durum filtresi değiştiğinde sayfayı yenile
            document.getElementById('durumFilter').addEventListener('change', function() {
                window.location.href = 'odeme-bildirimleri.php' + (this.value ? '?durum=' + this.value : '');
            });

            // Seçili durum varsa select'i güncelle
            const urlParams = new URLSearchParams(window.location.search);
            const durum = urlParams.get('durum');
            if (durum) {
                document.getElementById('durumFilter').value = durum;
            }

            // Bildirim detay modalı
            const bildirimDetayModal = document.getElementById('bildirimDetayModal');
            if (bildirimDetayModal) {
                bildirimDetayModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const bildirimId = button.getAttribute('data-bildirim-id');
                    const bildirimNo = button.getAttribute('data-bildirim-no');
                    const musteriAdi = button.getAttribute('data-musteri-adi');
                    const musteriEmail = button.getAttribute('data-musteri-email');
                    const musteriTelefon = button.getAttribute('data-musteri-telefon');
                    const tutar = button.getAttribute('data-tutar');
                    const banka = button.getAttribute('data-banka');
                    const islemTarihi = button.getAttribute('data-islem-tarihi');
                    const dekontUrl = button.getAttribute('data-dekont-url');
                    const musteriNotu = button.getAttribute('data-musteri-notu');
                    const siparisKodu = button.getAttribute('data-siparis-kodu');
                    const siparisUrunleri = button.getAttribute('data-siparis-urunleri');
                    const gonderenAdSoyad = button.getAttribute('data-gonderen-adsoyad');
                    const durum = button.getAttribute('data-durum');
                    const odemeTutari = button.getAttribute('data-odeme-tutari');

                    // Modal içeriğini güncelle
                    document.getElementById('modalBildirimNo').textContent = '#' + bildirimNo;
                    document.getElementById('modalGonderenAdSoyad').textContent = gonderenAdSoyad || 'Belirtilmemiş';
                    
                    // Durum badge'ini ayarla
                    let durumHtml = '';
                    let badgeClass = 'bg-warning';
                    if (durum === 'onaylandi') {
                        badgeClass = 'bg-success';
                    } else if (durum === 'reddedildi') {
                        badgeClass = 'bg-danger';
                    }
                    durumHtml = `<span class="badge ${badgeClass}">${durum.charAt(0).toUpperCase() + durum.slice(1)}</span>`;
                    document.getElementById('modalDurum').innerHTML = durumHtml;
                    
                    // Tarihi formatla
                    const tarih = new Date(islemTarihi);
                    document.getElementById('modalTarih').textContent = tarih.toLocaleDateString('tr-TR');
                    
                    document.getElementById('modalMusteriAdi').textContent = musteriAdi || 'Belirtilmemiş';
                    document.getElementById('modalMusteriEmail').textContent = musteriEmail || 'Belirtilmemiş';
                    document.getElementById('modalMusteriTelefon').textContent = musteriTelefon || 'Belirtilmemiş';
                    document.getElementById('modalBanka').textContent = banka;
                    document.getElementById('modalTutar').textContent = '₺' + parseFloat(tutar).toLocaleString('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    document.getElementById('modalIslemTarihi').textContent = new Date(islemTarihi).toLocaleString('tr-TR');
                    document.getElementById('modalSiparisKodu').textContent = siparisKodu || 'Belirtilmemiş';
                    document.getElementById('modalSiparisUrunleri').textContent = siparisUrunleri || 'Ürün bilgisi bulunamadı';
                    document.getElementById('modalSiparisTutari').textContent = '₺' + parseFloat(tutar).toLocaleString('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    document.getElementById('modalOdemeTutari').textContent = '₺' + parseFloat(odemeTutari).toLocaleString('tr-TR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    document.getElementById('modalMusteriNotu').textContent = musteriNotu || 'Not bulunmuyor';
                    
                    if (dekontUrl) {
                        document.getElementById('modalDekont').src = '../' + dekontUrl;
                        document.getElementById('modalDekont').style.display = 'block';
                    } else {
                        document.getElementById('modalDekont').style.display = 'none';
                    }

                    // Onay/Red butonlarını duruma göre ayarla
                    const btnOnayla = document.getElementById('btnOnayla');
                    const btnReddet = document.getElementById('btnReddet');
                    
                    if (durum === 'onaylandi') {
                        btnOnayla.disabled = true;
                        btnReddet.disabled = false;
                    } else if (durum === 'reddedildi') {
                        btnOnayla.disabled = false;
                        btnReddet.disabled = true;
                    } else {
                        btnOnayla.disabled = false;
                        btnReddet.disabled = false;
                    }

                    btnOnayla.setAttribute('data-bildirim-id', bildirimId);
                    btnReddet.setAttribute('data-bildirim-id', bildirimId);
                });
            }

            // Durum güncelleme modalı
            const durumGuncellemeModal = document.getElementById('durumGuncellemeModal');
            if (durumGuncellemeModal) {
                durumGuncellemeModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const bildirimId = button.getAttribute('data-bildirim-id');
                    const durum = button.getAttribute('data-durum');
                    
                    document.getElementById('bildirimId').value = bildirimId;
                    document.getElementById('yeniDurum').value = durum;
                    document.getElementById('durumNotu').value = '';
                });
            }

            // Durum güncelleme işlemi
            document.getElementById('durumGuncelle').addEventListener('click', function() {
                const formData = new FormData(document.getElementById('durumGuncellemeForm'));
                const yeniDurum = document.getElementById('yeniDurum').value;
                
                Swal.fire({
                    title: 'Emin misiniz?',
                    text: 'Ödeme bildirimi durumu güncellenecek.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Evet, Güncelle',
                    cancelButtonText: 'İptal',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        Swal.showLoading();
                        
                        fetch('ajax/odeme-bildirimi-guncelle.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                Swal.fire({
                                    title: 'Başarılı!',
                                    text: 'Bildirim durumu güncellendi.',
                                    icon: 'success',
                                    timer: 2000,
                                    showConfirmButton: false
                                }).then(() => {
                                    window.location.reload();
                                });
                            } else {
                                Swal.fire({
                                    title: 'Hata!',
                                    text: data.message || 'Bir hata oluştu.',
                                    icon: 'error'
                                });
                            }
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            Swal.fire({
                                title: 'Hata!',
                                text: 'Bir hata oluştu.',
                                icon: 'error'
                            });
                        });
                    }
                });
            });

            // Hızlı onaylama/reddetme işlemleri
            document.getElementById('btnOnayla').addEventListener('click', function() {
                const bildirimId = this.getAttribute('data-bildirim-id');
                Swal.fire({
                    title: 'Bildirimi Onayla',
                    text: 'Bu ödeme bildirimini onaylamak istediğinize emin misiniz?',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Evet, Onayla',
                    cancelButtonText: 'İptal',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        hizliDurumGuncelle(bildirimId, 'onaylandi');
                    }
                });
            });

            document.getElementById('btnReddet').addEventListener('click', function() {
                const bildirimId = this.getAttribute('data-bildirim-id');
                Swal.fire({
                    title: 'Bildirimi Reddet',
                    text: 'Bu ödeme bildirimini reddetmek istediğinize emin misiniz?',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Evet, Reddet',
                    cancelButtonText: 'İptal',
                    reverseButtons: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        hizliDurumGuncelle(bildirimId, 'reddedildi');
                    }
                });
            });

            function hizliDurumGuncelle(bildirimId, durum) {
                const formData = new FormData();
                formData.append('bildirim_id', bildirimId);
                formData.append('yeni_durum', durum);
                formData.append('csrf_token', csrfToken);
                
                Swal.showLoading();
                
                fetch('ajax/odeme-bildirimi-guncelle.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        Swal.fire({
                            title: 'Başarılı!',
                            text: 'Bildirim durumu güncellendi.',
                            icon: 'success',
                            timer: 2000,
                            showConfirmButton: false
                        }).then(() => {
                            window.location.reload();
                        });
                    } else {
                        Swal.fire({
                            title: 'Hata!',
                            text: data.message || 'Bir hata oluştu.',
                            icon: 'error'
                        });
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    Swal.fire({
                        title: 'Hata!',
                        text: 'Bir hata oluştu.',
                        icon: 'error'
                    });
                });
            }

            // Silme işlemi
            document.querySelectorAll('.btn-sil').forEach(button => {
                button.addEventListener('click', function() {
                    const bildirimId = this.getAttribute('data-bildirim-id');
                    const bildirimNo = this.getAttribute('data-bildirim-no');
                    
                    Swal.fire({
                        title: 'Emin misiniz?',
                        text: bildirimNo + ' numaralı ödeme bildirimini silmek istediğinize emin misiniz?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Evet, Sil',
                        cancelButtonText: 'İptal',
                        reverseButtons: true
                    }).then((result) => {
                        if (result.isConfirmed) {
                            const formData = new FormData();
                            formData.append('bildirim_id', bildirimId);
                            formData.append('csrf_token', csrfToken);
                            
                            fetch('ajax/odeme-bildirimi-sil.php', {
                                method: 'POST',
                                body: formData
                            })
                            .then(response => response.json())
                            .then(data => {
                                if (data.success) {
                                    Swal.fire({
                                        title: 'Başarılı!',
                                        text: data.message,
                                        icon: 'success',
                                        timer: 2000,
                                        showConfirmButton: false
                                    }).then(() => {
                                        window.location.reload();
                                    });
                                } else {
                                    Swal.fire({
                                        title: 'Hata!',
                                        text: data.message,
                                        icon: 'error'
                                    });
                                }
                            })
                            .catch(error => {
                                console.error('Error:', error);
                                Swal.fire({
                                    title: 'Hata!',
                                    text: 'Bir hata oluştu.',
                                    icon: 'error'
                                });
                            });
                        }
                    });
                });
            });
        });
    </script>
</body>
</html>
