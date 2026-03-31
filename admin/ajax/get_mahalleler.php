<?php
require_once '../includes/db.php';

if (isset($_GET['ilce_id'])) {
    $ilce_id = intval($_GET['ilce_id']);
    
    try {
        $sql = "SELECT * FROM mahalleler WHERE ilce_id = :ilce_id ORDER BY adi ASC";
        $stmt = $db->prepare($sql);
        $stmt->execute([':ilce_id' => $ilce_id]);
        $mahalleler = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        header('Content-Type: application/json');
        echo json_encode($mahalleler);
    } catch(PDOException $e) {
        header('HTTP/1.1 500 Internal Server Error');
        echo json_encode(['error' => 'Veritabanı hatası']);
    }
} else {
    header('HTTP/1.1 400 Bad Request');
    echo json_encode(['error' => 'İlçe ID gerekli']);
} 