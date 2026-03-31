<?php
session_start();
require_once '../includes/db.php';

// JSON verilerini al
$input = json_decode(file_get_contents('php://input'), true);

// CSRF kontrolü
if (!isset($input['csrf_token']) || !isset($_SESSION['csrf_token']) || 
    $input['csrf_token'] !== $_SESSION['csrf_token']) {
    echo json_encode(['success' => false, 'message' => 'Güvenlik doğrulaması başarısız.']);
    exit;
}

// Oturum kontrolü
if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'Oturum süreniz dolmuş.']);
    exit;
}

try {
    $response = ['success' => false, 'message' => ''];
    
    switch($input['action']) {
        case 'clear_banned_ips':
            $bannedIpsFile = __DIR__ . '/../../security/banned_ips.txt';
            if (file_exists($bannedIpsFile)) {
                file_put_contents($bannedIpsFile, '');
                $response = ['success' => true];
                
                // Log kaydı
                $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
                $stmt = $db->prepare($log_query);
                $stmt->execute([
                    'admin_id' => $_SESSION['admin_id'],
                    'islem' => 'Engellenen IP listesi temizlendi',
                    'ip' => $_SERVER['REMOTE_ADDR']
                ]);
            } else {
                $response = ['success' => false, 'message' => 'Dosya bulunamadı.'];
            }
            break;
            
        case 'clear_rate_limit_logs':
            $rateLimitLog = __DIR__ . '/../../security/rate_limit_log.txt';
            if (file_exists($rateLimitLog)) {
                file_put_contents($rateLimitLog, '{}');
                $response = ['success' => true];
                
                // Log kaydı
                $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
                $stmt = $db->prepare($log_query);
                $stmt->execute([
                    'admin_id' => $_SESSION['admin_id'],
                    'islem' => 'İstek logları temizlendi',
                    'ip' => $_SERVER['REMOTE_ADDR']
                ]);
            } else {
                $response = ['success' => false, 'message' => 'Dosya bulunamadı.'];
            }
            break;
            
        case 'remove_ip':
            if (!isset($input['ip'])) {
                $response = ['success' => false, 'message' => 'IP adresi belirtilmedi.'];
                break;
            }
            
            $bannedIpsFile = __DIR__ . '/../../security/banned_ips.txt';
            if (file_exists($bannedIpsFile)) {
                $ips = file($bannedIpsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                $ips = array_diff($ips, [$input['ip']]);
                file_put_contents($bannedIpsFile, implode(PHP_EOL, $ips));
                $response = ['success' => true];
                
                // Log kaydı
                $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
                $stmt = $db->prepare($log_query);
                $stmt->execute([
                    'admin_id' => $_SESSION['admin_id'],
                    'islem' => 'IP adresi engellenenlerden kaldırıldı: ' . $input['ip'],
                    'ip' => $_SERVER['REMOTE_ADDR']
                ]);
            } else {
                $response = ['success' => false, 'message' => 'Dosya bulunamadı.'];
            }
            break;
            
        default:
            $response = ['success' => false, 'message' => 'Geçersiz işlem.'];
    }
    
    echo json_encode($response);
    
} catch(Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Bir hata oluştu: ' . $e->getMessage()]);
} 