<?php
// Hata raporlamasını kapat
error_reporting(0);
ini_set('display_errors', 0);

// Session başlat (rate limiting için)
session_start();

// Çıktı tamponlamayı başlat
ob_start();

header('Content-Type: application/json');

// Rate limiting kontrolü
$max_uploads = 10; // 1 saatte maksimum yükleme sayısı
$time_window = 3600; // 1 saat (saniye cinsinden)

if (!isset($_SESSION['upload_history'])) {
    $_SESSION['upload_history'] = [];
}

// Eski kayıtları temizle
$_SESSION['upload_history'] = array_filter($_SESSION['upload_history'], function($time) use ($time_window) {
    return $time > (time() - $time_window);
});

if (count($_SESSION['upload_history']) >= $max_uploads) {
    echo json_encode(['success' => false, 'message' => 'Çok fazla yükleme denemesi. Lütfen daha sonra tekrar deneyin.']);
    exit;
}

// Upload hatalarını kontrol et
if (!isset($_FILES) || empty($_FILES)) {
    echo json_encode(['success' => false, 'message' => 'Dosya yükleme devre dışı veya POST_MAX_SIZE aşıldı']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['islem']) || $_POST['islem'] !== 'ozel_alan_resim_yukle') {
    echo json_encode(['success' => false, 'message' => 'Geçersiz istek']);
    exit;
}

if (!isset($_FILES['resim'])) {
    echo json_encode(['success' => false, 'message' => 'Resim yüklenmedi']);
    exit;
}

$file = $_FILES['resim'];

// Detaylı hata kontrolü
switch ($file['error']) {
    case UPLOAD_ERR_OK:
        break;
    case UPLOAD_ERR_INI_SIZE:
        echo json_encode(['success' => false, 'message' => 'Dosya boyutu PHP yapılandırma limitini aşıyor']);
        exit;
    case UPLOAD_ERR_FORM_SIZE:
        echo json_encode(['success' => false, 'message' => 'Dosya boyutu form limitini aşıyor']);
        exit;
    case UPLOAD_ERR_PARTIAL:
        echo json_encode(['success' => false, 'message' => 'Dosya kısmen yüklendi']);
        exit;
    case UPLOAD_ERR_NO_FILE:
        echo json_encode(['success' => false, 'message' => 'Dosya yüklenmedi']);
        exit;
    case UPLOAD_ERR_NO_TMP_DIR:
        echo json_encode(['success' => false, 'message' => 'Geçici klasör bulunamadı']);
        exit;
    case UPLOAD_ERR_CANT_WRITE:
        echo json_encode(['success' => false, 'message' => 'Dosya diske yazılamadı']);
        exit;
    case UPLOAD_ERR_EXTENSION:
        echo json_encode(['success' => false, 'message' => 'PHP uzantısı dosya yüklemesini durdurdu']);
        exit;
    default:
        echo json_encode(['success' => false, 'message' => 'Bilinmeyen bir hata oluştu']);
        exit;
}

// Boyut kontrolü (500KB = 512000 bytes)
if ($file['size'] > 512000) {
    echo json_encode(['success' => false, 'message' => 'Dosya boyutu 500KB\'dan büyük olamaz']);
    exit;
}

// Format kontrolü
$allowed_types = ['image/jpeg', 'image/png'];
if (!in_array($file['type'], $allowed_types)) {
    echo json_encode(['success' => false, 'message' => 'Sadece JPG ve PNG formatları kabul edilmektedir']);
    exit;
}

// Gerçek resim kontrolü
$image_info = @getimagesize($file['tmp_name']);
if ($image_info === false) {
    echo json_encode(['success' => false, 'message' => 'Geçerli bir resim dosyası değil']);
    exit;
}

// Yükleme klasörünü web kök dizininin dışında oluştur
$upload_dir = dirname(dirname(__FILE__)) . '/secure_uploads/resim/';

// Klasör yoksa oluştur
if (!file_exists($upload_dir)) {
    if (!@mkdir($upload_dir, 0755, true)) {
        $error = error_get_last();
        echo json_encode(['success' => false, 'message' => 'Klasör oluşturulamadı: ' . htmlspecialchars($error['message'])]);
        exit;
    }
    
    // .htaccess dosyasını oluştur
    $htaccess_content = "Options -Indexes\nDeny from all\n<FilesMatch \"\\.(jpg|jpeg|png|gif)\$\">\nOrder Allow,Deny\nAllow from all\n</FilesMatch>";
    file_put_contents($upload_dir . '.htaccess', $htaccess_content);
}

// Klasör yazma izni kontrolü
if (!is_writable($upload_dir)) {
    echo json_encode(['success' => false, 'message' => 'Klasöre yazma izni yok. Lütfen ' . $upload_dir . ' klasörünün izinlerini kontrol edin']);
    exit;
}

// Benzersiz dosya adı oluştur
$extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$filename = uniqid() . '.' . $extension;
$filepath = $upload_dir . $filename;

// Resmi yükle
if (!@move_uploaded_file($file['tmp_name'], $filepath)) {
    $error = error_get_last();
    echo json_encode(['success' => false, 'message' => 'Resim kaydedilirken hata: ' . htmlspecialchars($error['message'])]);
    exit;
}

// Dosya başarıyla yüklendi, izinleri ayarla
if (!@chmod($filepath, 0644)) {
    $error = error_get_last();
    echo json_encode(['success' => false, 'message' => 'Dosya izinleri ayarlanamadı: ' . $error['message']]);
    exit;
}

// Rate limiting için yükleme zamanını kaydet
$_SESSION['upload_history'][] = time();

// Başarılı yanıt
echo json_encode([
    'success' => true,
    'message' => 'Resim başarıyla yüklendi',
    'resim_url' => 'secure_uploads/resim/' . htmlspecialchars($filename)
]);

// Çıktı tamponunu temizle ve gönder
ob_end_flush(); 