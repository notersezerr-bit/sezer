<?php
session_start();
require_once '../admin/includes/db.php';

if (!isset($_SESSION['kurye_id'])) {
    echo json_encode(['success' => false, 'message' => 'Oturum sonlandı!']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['siparis_id'])) {
    try {
        $siparis_id = (int)$_POST['siparis_id'];
        $kurye_id = $_SESSION['kurye_id'];

        $stmt = $db->prepare("DELETE FROM kurye_siparisler WHERE kurye_id = ? AND siparis_id = ?");
        $stmt->execute([$kurye_id, $siparis_id]);

        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Silme işlemi başarısız!']);
    }
} 