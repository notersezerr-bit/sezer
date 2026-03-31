<?php
// Session kontrolü 
if (!isset($_SESSION['admin_id'])) {
    header("Location: giris.php");
    exit;
}

require_once __DIR__ . '/functions.php';

// Giriş yapan adminin bilgilerini al
$admin_query = "SELECT ad_soyad FROM admin WHERE id = :admin_id";
$stmt = $db->prepare($admin_query);
$stmt->execute(['admin_id' => $_SESSION['admin_id']]);
$admin = $stmt->fetch();

// Son bildirimleri al
$notifications = [];

// 1. Teslim edilmeyen siparişler (kalıcı bildirim)
$bekleyen_query = "SELECT COUNT(*) as beklemede FROM siparisler WHERE siparis_durumu = 'beklemede'";
$stmt = $db->query($bekleyen_query);
$bekleyen = $stmt->fetch();
if($bekleyen['beklemede'] > 0) {
    $notifications[] = [
        'type' => 'beklemede',
        'icon' => 'bi-hourglass-split',
        'bg' => 'bg-light-warning',
        'text' => 'text-warning',
        'message' => $bekleyen['beklemede'] . ' adet beklemede olan sipariş',
        'time' => date('Y-m-d H:i:s')
    ];
}

// 1.1 Bekleyen ödeme bildirimleri
$bekleyen_odeme_query = "SELECT COUNT(*) as bekleyen_odeme FROM odeme_bildirimleri WHERE durum = 'beklemede'";
$stmt = $db->query($bekleyen_odeme_query);
$bekleyen_odeme = $stmt->fetch();
if($bekleyen_odeme['bekleyen_odeme'] > 0) {
    $notifications[] = [
        'type' => 'odeme_bildirim',
        'icon' => 'bi-credit-card',
        'bg' => 'bg-light-info',
        'text' => 'text-info',
        'message' => $bekleyen_odeme['bekleyen_odeme'] . ' adet bekleyen ödeme bildirimi',
        'time' => date('Y-m-d H:i:s')
    ];
}

// 1.2 Okunmamış iletişim merkezi mesajları
$iletisim_query = "SELECT COUNT(*) as okunmamis FROM iletisim_merkezi WHERE durum = 0";
$stmt = $db->query($iletisim_query);
$iletisim = $stmt->fetch();
if($iletisim['okunmamis'] > 0) {
    $notifications[] = [
        'type' => 'iletisim',
        'icon' => 'bi-envelope',
        'bg' => 'bg-light-primary',
        'text' => 'text-primary',
        'message' => $iletisim['okunmamis'] . ' adet okunmamış mesaj',
        'time' => date('Y-m-d H:i:s'),
        'link' => 'iletisim-merkezi.php'
    ];
}

// 2. Yeni siparişler (son 24 saat)
$siparis_query = "SELECT COUNT(*) as yeni_siparis FROM siparisler WHERE DATE(siparis_tarihi) = CURDATE()";
$stmt = $db->query($siparis_query);
$siparis = $stmt->fetch();
if($siparis['yeni_siparis'] > 0) {
    $notifications[] = [
        'type' => 'siparis',
        'icon' => 'bi-cart',
        'bg' => 'bg-light-purple',
        'text' => 'text-purple',
        'message' => 'Bugün ' . $siparis['yeni_siparis'] . ' yeni sipariş',
        'time' => date('Y-m-d H:i:s')
    ];
}

// 3. Stok uyarıları (stok < 5 olan ürünler)
$stok_query = "SELECT COUNT(*) as dusuk_stok FROM urunler WHERE stok_miktari > 0 AND stok_miktari <= 5";
$stmt = $db->query($stok_query);
$stok = $stmt->fetch();
if($stok['dusuk_stok'] > 0) {
    $notifications[] = [
        'type' => 'stok',
        'icon' => 'bi-exclamation-circle',
        'bg' => 'bg-light-orange',
        'text' => 'text-orange',
        'message' => $stok['dusuk_stok'] . ' üründe stok kritik seviyede',
        'time' => date('Y-m-d H:i:s')
    ];
}

// 4. Yeni müşteriler (son 24 saat)
$musteri_query = "SELECT COUNT(*) as yeni_musteri FROM musteriler WHERE DATE(kayit_tarihi) = CURDATE()";
$stmt = $db->query($musteri_query);
$musteri = $stmt->fetch();
if($musteri['yeni_musteri'] > 0) {
    $notifications[] = [
        'type' => 'musteri',
        'icon' => 'bi-person',
        'bg' => 'bg-light-green',
        'text' => 'text-green',
        'message' => 'Bugün ' . $musteri['yeni_musteri'] . ' yeni üye kaydı',
        'time' => date('Y-m-d H:i:s')
    ];
}

// Bildirimleri tarihe göre sırala
usort($notifications, function($a, $b) {
    return strtotime($b['time']) - strtotime($a['time']);
});

$total_notifications = count($notifications);
?>

<div class="topbar">
                <div class="topbar-left">
                    <button class="btn menu-btn" id="menu-toggle">
                        <i class="bi bi-list"></i>
                    </button>
                </div>
                <div class="topbar-right">
                    <div class="notifications">
                        <button class="btn notification-btn" id="notification-toggle">
                            <i class="bi bi-bell"></i>
                            <?php if($total_notifications > 0): ?>
                            <span class="badge"><?php echo $total_notifications; ?></span>
                            <?php endif; ?>
                        </button>
                        <div class="notification-dropdown">
                            <div class="notification-header">
                                <h6>Bildirimler</h6>
                            </div>
                            <div class="notification-list custom-scroll">
                                <?php if($total_notifications > 0): ?>
                                    <?php foreach($notifications as $notification): ?>
                                        <?php 
                                        $link = '#';
                                        switch($notification['type']) {
                                            case 'beklemede':
                                            case 'siparis':
                                                $link = 'siparisler.php';
                                                break;
                                            case 'odeme_bildirim':
                                                $link = 'odeme-bildirimleri.php';
                                                break;
                                            case 'stok':
                                                $link = 'urunler.php';
                                                break;
                                            case 'musteri':
                                                $link = 'musteriler.php';
                                                break;
                                            case 'iletisim':
                                                $link = $notification['link'];
                                                break;
                                        }
                                        ?>
                                        <a href="<?php echo $link; ?>" class="notification-item">
                                            <div class="notification-icon <?php echo $notification['bg']; ?>">
                                                <i class="bi <?php echo $notification['icon']; ?> <?php echo $notification['text']; ?>"></i>
                                            </div>
                                            <div class="notification-content">
                                                <p><?php echo htmlspecialchars($notification['message']); ?></p>
                                            </div>
                                        </a>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center p-3">
                                        <p class="text-muted">Yeni bildirim yok</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="user-menu">
                        <button class="btn user-btn" id="user-toggle">
                            <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($admin['ad_soyad']); ?>&background=6D28D9&color=fff" alt="<?php echo htmlspecialchars($admin['ad_soyad']); ?>" class="user-avatar">
                            <span class="user-name"></span>
                            <i class="bi bi-chevron-down"></i>
                        </button>
                        <div class="user-dropdown">
                            <a href="admin-yonetimi.php?profil=1&id=<?php echo $_SESSION['admin_id']; ?>" class="dropdown-item">
                                <i class="bi bi-gear"></i>
                                Ayarlar
                            </a>
                            <div class="dropdown-divider"></div>
                            <a href="cikis.php" class="dropdown-item text-danger">
                                <i class="bi bi-box-arrow-right"></i>
                                Çıkış Yap
                            </a>
                        </div>
                    </div>
                </div>
            </div>