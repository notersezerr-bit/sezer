<?php
include 'includes/config.php';

?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Swiper CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@8/swiper-bundle.min.css">
    <!-- Flatpickr CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo $domain; ?>/css/style.css?v=1.0.2">
    <!-- Favicon -->
    <link rel="icon" href="<?php echo $domain; ?>/uploads/<?php echo $ayarlar['favicon']; ?>" type="image/x-icon">
    <!-- Canonical -->
    <link rel="canonical" href="<?php echo $domain; ?><?php echo $_SERVER['REQUEST_URI']; ?>">
     <!-- Tom Select CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/tr.js"></script>
    <!-- Tom Select JS -->
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>

    <?php echo $ayarlar['analytics_kodu']; ?>
    <style>
	

:root {
    --primary-pink: #FF69B4;
    --primary-purple: <?php echo $ayarlar['renk1']; ?>;
    --primary-black:<?php echo $ayarlar['renk2']; ?>;
    --primary-gray: #f5f5f5;
    --secondary-purple: <?php echo $ayarlar['renk1']; ?>;
    --text-color: #333;
}

.footer {
  background: <?php echo $ayarlar['renk2']; ?> !important;
  
}
.main-nav {
  background:<?php echo $ayarlar['renk1']; ?> !important;;

}

.top-bar {
  background: <?php echo $ayarlar['renk2']; ?> !important;
 
}
.mobile-menu {
  background: <?php echo $ayarlar['renk2']; ?> !important;
}


	</style>