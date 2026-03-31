<?php 
// Hata raporlamasını kapat
error_reporting(0);
ini_set('display_errors', 0);

// domain adını / kullanmadan giriniz örnekteki gibi.
$domain = "https://yenispecialcicek.nullvipsx.com";

$servername = "localhost";
$username = "doganwo1_yenispecialcicek";
$password = "yenispecialcicek";
$dbname = "doganwo1_yenispecialcicek";

try {
    $db = new PDO("mysql:host=$servername;dbname=$dbname;charset=utf8", $username, $password);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    error_log("DB Error: " . $e->getMessage());
    die("Veritabanı bağlantı hatası nullvips forumumuzdan destek alabilirsiniz!");
}
?>