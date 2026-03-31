<?php
require_once 'includes/functions.php';
require_once 'admin/includes/db.php';

$bakim = bakim_kontrol();
if (!$bakim) {
    header('Location: index.php');
    exit;
}


?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bakım Modu - Site Bakımda</title>
    <link rel="stylesheet" href="<?php echo $domain; ?>css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        body {
            margin: 0;
            font-family: 'Poppins', sans-serif;
        }
        .bakim-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 20px;
            background-image: url('https://images.unsplash.com/photo-1557683311-eac922347aa1?auto=format&fit=crop&w=1920');
            background-size: cover;
            background-position: center;
            position: relative;
        }
        .bakim-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
        }
        .bakim-content {
            position: relative;
            background: rgba(255, 255, 255, 0.95);
            padding: 3rem;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            max-width: 600px;
            width: 90%;
            transform: translateY(0);
            animation: float 6s ease-in-out infinite;
        }
        @keyframes float {
            0% { transform: translateY(0px); }
            50% { transform: translateY(-20px); }
            100% { transform: translateY(0px); }
        }
        .bakim-icon {
            font-size: 5rem;
            color: #2d3436;
            margin-bottom: 2rem;
            animation: spin 3s linear infinite;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        .bakim-title {
            font-size: 2.5rem;
            color: #2d3436;
            margin-bottom: 1.5rem;
            font-weight: 600;
        }
        .bakim-text {
            color: #636e72;
            line-height: 1.8;
            margin-bottom: 2rem;
            font-size: 1.1rem;
        }
        .bakim-time {
            font-size: 0.95rem;
            color: #b2bec3;
            padding: 1rem;
            border-top: 1px solid #eee;
            margin-top: 1rem;
        }
        .bakim-time strong {
            color: #636e72;
            font-weight: 500;
        }
        @media (max-width: 768px) {
            .bakim-content {
                padding: 2rem;
            }
            .bakim-title {
                font-size: 2rem;
            }
            .bakim-icon {
                font-size: 3rem;
            }
        }
    </style>
</head>
<body>
    <div class="bakim-container">
        <div class="bakim-content">
            <div class="bakim-icon">
                <i class="fas fa-cog"></i>
            </div>
            <h1 class="bakim-title">Sitemiz Bakımda</h1>
            <div class="bakim-text">
                <?php echo htmlspecialchars_decode($bakim['icerik']); ?>
            </div>
            <div class="bakim-time">
                <?php if ($bakim['bitis']): ?>
                    <br><strong>Tahmini Bakım Bitiş Zamanı:</strong> <?php echo htmlspecialchars($bakim['bitis']); ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html> 