<?php
require_once __DIR__ . '/../vendor/autoload.php';

use Google\Client;
use Google\Service\Oauth2;

class GoogleLogin {
    private $client;
    private $db;
    private $isConfigured = false;
    
    public function __construct($db) {
        global $domain;
        $this->db = $db;
        
        // Google API ayarlarını al
        $sorgu = $db->prepare("SELECT google_client_id, google_client_secret FROM ayarlar WHERE id = 1");
        $sorgu->execute();
        $ayarlar = $sorgu->fetch(PDO::FETCH_ASSOC);
        
        // API bilgilerinin boş olup olmadığını kontrol et
        if (!empty($ayarlar['google_client_id']) && !empty($ayarlar['google_client_secret'])) {
            $this->client = new Client();
            $this->client->setClientId($ayarlar['google_client_id']);
            $this->client->setClientSecret($ayarlar['google_client_secret']);
            $this->client->setRedirectUri($domain . '/google-callback.php');
            $this->client->addScope("email");
            $this->client->addScope("profile");
            $this->isConfigured = true;
        }
    }
    
    public function getAuthUrl() {
        if (!$this->isConfigured) {
            throw new Exception('Google API bilgileri eksik veya hatalı!');
        }
        return $this->client->createAuthUrl();
    }
    
    public function handleCallback($code) {
        if (!$this->isConfigured) {
            return [
                'durum' => 'hata',
                'mesaj' => 'Google API bilgileri eksik veya hatalı!'
            ];
        }
        
        try {
            $token = $this->client->fetchAccessTokenWithAuthCode($code);
            $this->client->setAccessToken($token);
            
            $google_oauth = new Oauth2($this->client);
            $google_account_info = $google_oauth->userinfo->get();
            
            $email = $google_account_info->email;
            $name = $google_account_info->name;
            
            // Kullanıcı var mı kontrol et
            $stmt = $this->db->prepare("SELECT * FROM musteriler WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user) {
                // Kullanıcı varsa giriş yap
                $_SESSION['musteri_id'] = $user['musteri_id'];
                $_SESSION['musteri_email'] = $user['email'];
                $_SESSION['musteri_adsoyad'] = $user['ad_soyad'];
                $_SESSION['last_activity'] = time();

                // CSRF token oluştur
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                
                return [
                    'durum' => 'basarili',
                    'mesaj' => 'Giriş başarılı!',
                    'yonlendir' => 'hesabim'
                ];
            } else {
                // Yeni kullanıcı oluştur
                $sifre = md5(uniqid()); // Rastgele şifre
                
                $stmt = $this->db->prepare("INSERT INTO musteriler (email, ad_soyad, sifre, kayit_tarihi, durum) VALUES (?, ?, ?, NOW(), 'Aktif')");
                $stmt->execute([$email, $name, $sifre]);
                
                $musteri_id = $this->db->lastInsertId();
                
                $_SESSION['musteri_id'] = $musteri_id;
                $_SESSION['musteri_email'] = $email;
                $_SESSION['musteri_adsoyad'] = $name;
                $_SESSION['last_activity'] = time();

                // CSRF token oluştur
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                
                return [
                    'durum' => 'basarili',
                    'mesaj' => 'Hesabınız oluşturuldu ve giriş yapıldı!',
                    'yonlendir' => 'hesabim'
                ];
            }
        } catch (Exception $e) {
            return [
                'durum' => 'hata',
                'mesaj' => 'Google ile giriş yapılırken bir hata oluştu: ' . $e->getMessage()
            ];
        }
    }
} 