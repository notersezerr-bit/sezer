<?php
session_start();
require_once 'includes/db.php';
require '../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// JSON verisini al
$json = file_get_contents('php://input');
$data = json_decode($json, true);

// CSRF token kontrolü
if (!isset($data['csrf_token']) || !isset($_SESSION['csrf_token']) || 
    $data['csrf_token'] !== $_SESSION['csrf_token']) {
    echo json_encode(['success' => false, 'message' => 'Güvenlik doğrulaması başarısız']);
    exit;
}

// SMTP ayarlarını veritabanından al
$stmt = $db->query("SELECT * FROM ayarlar WHERE id = 1");
$ayarlar = $stmt->fetch(PDO::FETCH_ASSOC);

try {
    $mail = new PHPMailer(true);
    
    // SMTP ayarları
    $mail->isSMTP();
    $mail->Host = $ayarlar['smtp_sunucu'];
    $mail->SMTPAuth = true;
    $mail->Username = $ayarlar['smtp_email'];
    $mail->Password = $ayarlar['smtp_sifre'];
    $mail->SMTPSecure = $ayarlar['smtp_guvenlik'];
    $mail->Port = $ayarlar['smtp_port'];
    $mail->CharSet = 'UTF-8';

    // Gönderici ve alıcı
    $mail->setFrom($ayarlar['smtp_email'], $ayarlar['smtp_gonderen_adi']);
    $mail->addAddress($ayarlar['email']); // Test maili sitede kayıtlı olan email adresine gönderelim

    // Mail içeriği
    $mail->isHTML(true);
    $mail->Subject = 'SMTP Test E-postası';
    $mail->Body = '
        <h3>SMTP Ayarları Test E-postası</h3>
        <p>Bu e-posta, SMTP ayarlarınızın doğru çalıştığını test etmek için gönderilmiştir.</p>
        <hr>
        <p><strong>Sunucu:</strong> '.$ayarlar['smtp_sunucu'].'</p>
        <p><strong>Port:</strong> '.$ayarlar['smtp_port'].'</p>
        <p><strong>Güvenlik:</strong> '.$ayarlar['smtp_guvenlik'].'</p>
        <p><strong>Gönderen:</strong> '.$ayarlar['smtp_email'].'</p>
        <p><strong>Gönderim Tarihi:</strong> '.date('d.m.Y H:i:s').'</p>
    ';

    $mail->send();
    echo json_encode(['success' => true, 'message' => 'Test e-postası başarıyla gönderildi']);

} catch (Exception $e) {
    echo json_encode([
        'success' => false, 
        'message' => 'E-posta gönderilemedi: '.$mail->ErrorInfo
    ]);
} 