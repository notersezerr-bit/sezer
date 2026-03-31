<?php
session_start();
require_once '../admin/includes/db.php';

// Zaten giriş yapmışsa ana sayfaya yönlendir
if (isset($_SESSION['kurye_id'])) {
    header("Location: index.php");
    exit;
}

// Giriş işlemi
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $email = htmlspecialchars(trim($_POST['email']));
        $sifre = $_POST['sifre'];

        $stmt = $db->prepare("SELECT * FROM kuryeler WHERE email = ? AND aktif = 1");
        $stmt->execute([$email]);
        $kurye = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($kurye && password_verify($sifre, $kurye['sifre'])) {
            $_SESSION['kurye_id'] = $kurye['id'];
            $_SESSION['kurye_ad'] = $kurye['ad'];
            $_SESSION['last_activity'] = time();

            header("Location: index.php");
            exit;
        } else {
            $hata = "Geçersiz e-posta veya şifre!";
        }
    } catch (PDOException $e) {
        $hata = "Bir hata oluştu!";
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kurye Girişi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #6f42c1 0%, #6610f2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
        }
        .login-container {
            max-width: 400px;
            margin: 0 auto;
            padding: 20px;
        }
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            backdrop-filter: blur(10px);
            background: rgba(255, 255, 255, 0.95);
        }
        .card-header {
            background: linear-gradient(45deg, #6f42c1, #6610f2);
            color: white;
            text-align: center;
            padding: 25px;
            border-radius: 15px 15px 0 0;
            border-bottom: none;
        }
        .card-header h4 {
            margin: 0;
            font-weight: 600;
            letter-spacing: 1px;
        }
        .card-body {
            padding: 30px;
        }
        .form-label {
            color: #495057;
            font-weight: 500;
        }
        .form-control {
            border-radius: 8px;
            padding: 12px;
            border: 2px solid #e9ecef;
            transition: all 0.3s;
        }
        .form-control:focus {
            border-color: #6f42c1;
            box-shadow: 0 0 0 0.2rem rgba(111, 66, 193, 0.25);
        }
        .btn-primary {
            background: linear-gradient(45deg, #6f42c1, #6610f2);
            border: none;
            border-radius: 8px;
            padding: 12px;
            font-weight: 500;
            letter-spacing: 0.5px;
            transition: all 0.3s;
        }
        .btn-primary:hover {
            background: linear-gradient(45deg, #6610f2, #6f42c1);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(111, 66, 193, 0.4);
        }
        .input-group-text {
            background: transparent;
            border: 2px solid #e9ecef;
            border-left: none;
        }
        .password-toggle {
            cursor: pointer;
            color: #6f42c1;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="login-container">
            <div class="card">
                <div class="card-header">
                    <h4><i class="bi bi-person-circle me-2"></i>Kurye Girişi</h4>
                </div>
                <div class="card-body">
                    <form method="POST" action="">
                        <div class="mb-4">
                            <label for="email" class="form-label">
                                <i class="bi bi-envelope-fill me-2"></i>E-posta
                            </label>
                            <input type="email" class="form-control" id="email" name="email" 
                                   placeholder="E-posta adresinizi giriniz" required>
                        </div>
                        <div class="mb-4">
                            <label for="sifre" class="form-label">
                                <i class="bi bi-lock-fill me-2"></i>Şifre
                            </label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="sifre" name="sifre" 
                                       placeholder="Şifrenizi giriniz" required>
                                <span class="input-group-text">
                                    <i class="bi bi-eye-slash password-toggle" 
                                       onclick="togglePassword()"></i>
                                </span>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-box-arrow-in-right me-2"></i>Giriş Yap
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.all.min.js"></script>
    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('sifre');
            const toggleIcon = document.querySelector('.password-toggle');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('bi-eye-slash');
                toggleIcon.classList.add('bi-eye');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('bi-eye');
                toggleIcon.classList.add('bi-eye-slash');
            }
        }
    </script>
    <?php if (isset($hata)): ?>
    <script>
        Swal.fire({
            icon: 'error',
            title: 'Hata!',
            text: '<?= $hata ?>',
            confirmButtonText: 'Tamam',
            confirmButtonColor: '#6f42c1'
        });
    </script>
    <?php endif; ?>
</body>
</html>
