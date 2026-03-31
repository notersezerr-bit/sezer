<?php
require_once __DIR__ . '/../vendor/autoload.php';

use Facebook\Facebook;
use Facebook\Exceptions\FacebookResponseException;
use Facebook\Exceptions\FacebookSDKException;

class FacebookLogin {
    private $fb;
    private $db;
    private $helper;
    private $isConfigured = false;
    
    public function __construct($db) {
        global $domain;
        $this->db = $db;
        
        // Ayarları al
        $sorgu = $this->db->prepare("SELECT facebook_app_id, facebook_app_secret FROM ayarlar WHERE id = 1");
        $sorgu->execute();
        $ayarlar = $sorgu->fetch(PDO::FETCH_ASSOC);
        
        // API bilgilerinin boş olup olmadığını kontrol et
        if (!empty($ayarlar['facebook_app_id']) && !empty($ayarlar['facebook_app_secret'])) {
            $this->fb = new Facebook([
                'app_id' => $ayarlar['facebook_app_id'],
                'app_secret' => $ayarlar['facebook_app_secret'],
                'default_graph_version' => 'v19.0'
            ]);
            
            $this->helper = $this->fb->getRedirectLoginHelper();
            $this->isConfigured = true;
        }
    }
    
    public function getLoginUrl() {
        if (!$this->isConfigured) {
            throw new Exception('Facebook API bilgileri eksik veya hatalı!');
        }
        
        global $domain;
        $permissions = ['email'];
        return $this->helper->getLoginUrl($domain . '/facebook-callback.php', $permissions);
    }
    
    public function handleCallback() {
        if (!$this->isConfigured) {
            return [
                'durum' => 'hata',
                'mesaj' => 'Facebook API bilgileri eksik veya hatalı!'
            ];
        }
        
        try {
            $accessToken = $this->helper->getAccessToken();
            
            if (!$accessToken) {
                throw new Exception('Facebook girişi başarısız oldu.');
            }
            
            // Access token bilgilerini al
            $oAuth2Client = $this->fb->getOAuth2Client();
            $tokenMetadata = $oAuth2Client->debugToken($accessToken);
            $tokenMetadata->validateAppId($this->fb->getApp()->getId());
            $tokenMetadata->validateExpiration();
            
            // Kullanıcı bilgilerini al
            $response = $this->fb->get('/me?fields=id,name,email', $accessToken);
            $user = $response->getGraphUser();
            
            // Kullanıcı kontrolü yap
            $sorgu = $this->db->prepare("SELECT * FROM musteriler WHERE facebook_id = ? OR email = ?");
            $sorgu->execute([$user['id'], $user['email']]);
            $musteri = $sorgu->fetch(PDO::FETCH_ASSOC);
            
            if ($musteri) {
                // Mevcut kullanıcı - Facebook ID'sini güncelle
                if (!$musteri['facebook_id']) {
                    $guncelle = $this->db->prepare("UPDATE musteriler SET facebook_id = ? WHERE musteri_id = ?");
                    $guncelle->execute([$user['id'], $musteri['musteri_id']]);
                }
                
                return $musteri;
            } else {
                // Yeni kullanıcı oluştur
                $sifre = md5(uniqid()); // Rastgele şifre
                $ekle = $this->db->prepare("INSERT INTO musteriler SET 
                    facebook_id = ?,
                    email = ?,
                    ad_soyad = ?,
                    sifre = ?,
                    durum = 'Aktif',
                    kayit_tarihi = NOW()");
                    
                $ekle->execute([
                    $user['id'],
                    $user['email'],
                    $user['name'],
                    $sifre
                ]);
                
                return [
                    'musteri_id' => $this->db->lastInsertId(),
                    'email' => $user['email'],
                    'ad_soyad' => $user['name']
                ];
            }
            
        } catch(FacebookResponseException $e) {
            throw new Exception('Facebook API Hatası: ' . $e->getMessage());
        } catch(FacebookSDKException $e) {
            throw new Exception('Facebook SDK Hatası: ' . $e->getMessage());
        } catch(Exception $e) {
            throw new Exception($e->getMessage());
        }
    }
} 