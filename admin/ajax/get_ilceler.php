<?php
require_once '../includes/db.php';

if (isset($_GET['il_id'])) {
    $il_id = intval($_GET['il_id']);
    
    try {
        $sql = "SELECT * FROM ilceler WHERE il_id = :il_id ORDER BY adi ASC";
        $stmt = $db->prepare($sql);
        $stmt->execute([':il_id' => $il_id]);
        $ilceler = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        header('Content-Type: application/json');
        echo json_encode($ilceler);
    } catch(PDOException $e) {
        header('HTTP/1.1 500 Internal Server Error');
        echo json_encode(['error' => 'Veritabanı hatası']);
    }
} else {
    header('HTTP/1.1 400 Bad Request');
    echo json_encode(['error' => 'İl ID gerekli']);
} 