<?php
session_start();
require_once 'includes/db.php';

// Zaten giriş yapmışsa ana sayfaya yönlendir
if (isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit;
}

// Giriş işlemi kontrolü
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = htmlspecialchars(trim($_POST['email']));
    $sifre = $_POST['sifre'];
    
    // Boş alan kontrolü
    if (empty($email) || empty($sifre)) {
        $hata = "Lütfen tüm alanları doldurun!";
    } else {
        // Admin bilgilerini kontrol et
        $query = "SELECT id, ad_soyad, email, sifre FROM admin WHERE email = :email LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->execute(['email' => $email]);
        
        if ($row = $stmt->fetch()) {
            if (md5($sifre) === $row['sifre']) { // MD5 kullanılıyor, ileride password_verify'a geçilebilir
                // Oturum bilgilerini oluştur
                $_SESSION['admin_id'] = $row['id'];
                $_SESSION['admin_adsoyad'] = $row['ad_soyad'];
                $_SESSION['admin_email'] = $row['email'];
                $_SESSION['last_activity'] = time();
                
                // CSRF token oluştur
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                
                // Son giriş zamanını güncelle
                $guncelle_query = "UPDATE admin SET son_giris = NOW() WHERE id = :id";
                $stmt = $db->prepare($guncelle_query);
                $stmt->execute(['id' => $row['id']]);
                
                // Log kaydı
                $log_query = "INSERT INTO admin_log (admin_id, islem, ip_adresi) VALUES (:admin_id, :islem, :ip)";
                $stmt = $db->prepare($log_query);
                $stmt->execute([
                    'admin_id' => $row['id'],
                    'islem' => 'Giriş yapıldı',
                    'ip' => $_SERVER['REMOTE_ADDR']
                ]);
                
                // Başarılı girişte yönlendir
                header("Location: index.php");
                exit;
            } else {
                $hata = "Geçersiz e-posta veya şifre!";
            }
        } else {
            $hata = "Geçersiz e-posta veya şifre!";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Yönetici Girişi | Yönetim Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #6a1b9a;
            --secondary-color: #8e24aa;
            --accent-color: #f3e5f5;
            --hover-color: #4a148c;
            --gradient-start: #7b1fa2;
            --gradient-end: #9c27b0;
        }
        
        body {
            background: linear-gradient(135deg, var(--gradient-start) 0%, var(--gradient-end) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        }
        
        .login-container {
            background: rgba(255, 255, 255, 0.97);
            padding: 2.5rem;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(106, 27, 154, 0.2);
            width: 100%;
            max-width: 420px;
            position: relative;
            overflow: hidden;
            animation: fadeIn 0.5s ease-out;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .login-header {
            text-align: center;
            margin-bottom: 2.5rem;
        }
        
        .login-header h1 {
            color: var(--primary-color);
            font-size: 2.2rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            letter-spacing: -0.5px;
        }
        
        .login-header p {
            color: #6c757d;
            font-size: 1.1rem;
        }
        
        .form-floating {
            margin-bottom: 1.2rem;
        }
        
        .form-floating > .form-control {
            padding: 1rem 0.75rem;
            height: calc(3.5rem + 2px);
            line-height: 1.25;
            border: 2px solid #dee2e6;
            transition: all 0.2s ease-in-out;
        }
        
        .form-floating > .form-control:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 0.2rem rgba(142, 36, 170, 0.15);
        }
        
        .password-container {
            position: relative;
        }
        
        .toggle-password {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            z-index: 10;
            color: #6c757d;
            transition: color 0.2s ease;
            padding: 5px;
        }
        
        .toggle-password:hover {
            color: var(--secondary-color);
        }
        
        .btn-login {
            background: linear-gradient(to right, var(--primary-color), var(--secondary-color));
            border: none;
            padding: 0.8rem;
            font-size: 1.1rem;
            font-weight: 500;
            letter-spacing: 0.3px;
            transition: all 0.3s ease;
            color: white;
        }
        
        .btn-login:hover {
            background: linear-gradient(to right, var(--hover-color), var(--primary-color));
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(106, 27, 154, 0.3);
        }
        
        .btn-login:active {
            transform: translateY(0);
        }
        
        .alert {
            border: none;
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1.5rem;
            animation: slideIn 0.3s ease-out;
        }
        
        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .alert-danger {
            background-color: #fff5f5;
            color: var(--primary-color);
            border-left: 4px solid var(--primary-color);
        }
        
        .alert-success {
            background-color: #f3e5f5;
            color: var(--primary-color);
            border-left: 4px solid var(--secondary-color);
            animation: slideIn 0.3s ease-out, glowPulse 1.5s infinite;
        }
        
        @keyframes glowPulse {
            0% { box-shadow: 0 0 5px rgba(142, 36, 170, 0.3); }
            50% { box-shadow: 0 0 15px rgba(142, 36, 170, 0.5); }
            100% { box-shadow: 0 0 5px rgba(142, 36, 170, 0.3); }
        }
        
        .form-floating > label {
            padding: 1rem 0.75rem;
        }
        
        .flower-bg {
            position: absolute;
            width: 300px;
            height: 300px;
            background: var(--accent-color);
            border-radius: 50%;
            top: -150px;
            right: -150px;
            z-index: 0;
            opacity: 0.7;
        }
        
        .flower-bg::before {
            content: '';
            position: absolute;
            width: 200px;
            height: 200px;
            background: var(--accent-color);
            border-radius: 50%;
            bottom: -100px;
            left: -150px;
        }
        
        .login-form {
            position: relative;
            z-index: 1;
        }
        
        @media (max-width: 576px) {
            .login-container {
                margin: 1rem;
                padding: 2rem;
            }
            
            .login-header h1 {
                font-size: 2rem;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="flower-bg"></div>
        <div class="login-header">
            <h1>Çiçek Panel</h1>
            <p>Yönetici Girişi</p>
        </div>
        
        <?php if (isset($success)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($hata)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo htmlspecialchars($hata); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <form method="POST" action="" autocomplete="off" class="login-form">
            <div class="form-floating mb-3">
                <input type="email" class="form-control" id="email" name="email" 
                       placeholder="name@example.com" required>
                <label for="email"><i class="fas fa-envelope me-2"></i>E-posta Adresi</label>
            </div>
            
            <div class="form-floating mb-4 password-container">
                <input type="password" class="form-control" id="sifre" name="sifre" 
                       placeholder="Şifre" required>
                <label for="sifre"><i class="fas fa-lock me-2"></i>Şifre</label>
                <i class="fas fa-eye-slash toggle-password" onclick="togglePassword()"></i>
            </div>

            <button type="submit" name="giris_yap" class="btn btn-success w-100 btn-login">
                <i class="fas fa-sign-in-alt me-2"></i>Giriş Yap
            </button>
        </form>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('sifre');
            const toggleIcon = document.querySelector('.toggle-password');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            }
        }
    </script>
</body>
</html>