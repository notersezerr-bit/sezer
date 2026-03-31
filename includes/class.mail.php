<?php
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class Mail {
    private $mailer;
    private $settings;
    private $db;

    public function __construct($db) {
        $this->db = $db;
        
        // Ayarları veritabanından al
        $stmt = $this->db->prepare("SELECT * FROM ayarlar WHERE id = 1");
        $stmt->execute();
        $this->settings = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // PHPMailer ayarları
        $this->mailer = new PHPMailer(true);
        $this->mailer->CharSet = 'UTF-8';
        $this->mailer->isSMTP();
        $this->mailer->SMTPDebug = SMTP::DEBUG_SERVER; // Debug modu aktif
        $this->mailer->Host = $this->settings['smtp_sunucu'];
        $this->mailer->SMTPAuth = true;
        $this->mailer->Username = $this->settings['smtp_email'];
        $this->mailer->Password = $this->settings['smtp_sifre'];
        $this->mailer->SMTPSecure = $this->settings['smtp_guvenlik'];
        $this->mailer->Port = $this->settings['smtp_port'];
        $this->mailer->setFrom($this->settings['smtp_email'], $this->settings['smtp_gonderen_adi']);
        
        // Hata mesajlarını error_log'a yazdır
        $this->mailer->Debugoutput = function($str, $level) {
            error_log("PHPMailer Debug: $str");
        };
    }

    // Mail Şablonları
    private function getTemplate($template, $data = []) {
        switch ($template) {
            case 'siparis_onay':
                return $this->siparisOnayTemplate($data);
            case 'siparis_onay_firma':
                return $this->siparisOnayFirmaTemplate($data);
            case 'siparis_guncelleme':
                return $this->siparisGuncellemeTemplate($data);
            case 'yeni_sifre':
                return $this->yeniSifreTemplate($data);
            case 'uyelik_onay':
                return $this->uyelikOnayTemplate($data);
            case 'iletisim_formu':
                return $this->iletisimFormuTemplate($data);
            default:
                return false;
        }
    }

    // Sipariş Onay Mail Şablonu
    private function siparisOnayTemplate($data) {
        $html = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>Sipariş Onayı</title>
        </head>
        <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333;">
            <div style="max-width: 600px; margin: 0 auto; padding: 20px;">
                <div style="text-align: center; margin-bottom: 20px;">
                    <img src="'.$data['logo'].'" alt="'.$this->settings['firma_adi'].'" style="max-width: 200px;">
                </div>
                
                <h2 style="color: #2c3e50; margin-bottom: 20px;">Siparişiniz Alındı!</h2>
                
                <p>Sayın '.$data['musteri_adi'].',</p>
                <p>Siparişiniz başarıyla alınmıştır. Sipariş detaylarınız aşağıdaki gibidir:</p>
                
                <div style="background: #f9f9f9; padding: 15px; border-radius: 5px; margin: 20px 0;">
                    <p><strong>Sipariş Numarası:</strong> '.$data['siparis_no'].'</p>
                    <p><strong>Toplam Tutar:</strong> '.$data['toplam_tutar'].' TL</p>
                    <p><strong>Ödeme Yöntemi:</strong> '.$data['odeme_yontemi'].'</p>
                </div>

                <div style="margin: 20px 0;">
                    <h3 style="color: #2c3e50;">Teslimat Bilgileri</h3>
                    <p><strong>Teslimat Adresi:</strong><br>'.$data['teslimat_adresi'].'</p>
                    <p><strong>Alıcı:</strong> '.$data['alici_adi'].'</p>
                    <p><strong>Telefon:</strong> '.$data['alici_telefon'].'</p>
                </div>

                <div style="margin: 20px 0;">
                    <h3 style="color: #2c3e50;">Sipariş Detayı</h3>
                    <table style="width: 100%; border-collapse: collapse;">
                        <tr style="background: #f5f5f5;">
                            <th style="padding: 10px; text-align: left;">Ürün</th>
                            <th style="padding: 10px; text-align: right;">Fiyat</th>
                        </tr>
                        '.$data['urunler'].'
                    </table>
                </div>

                <div style="margin: 20px 0; text-align: center;">
                    <a href="'.$data['siparis_takip_link'].'" style="background: #540d4e; color: white; padding: 12px 25px; text-decoration: none; border-radius: 5px; display: inline-block;">Siparişimi Takip Et</a>
                </div>

                <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; font-size: 12px; color: #666;">
                    <p>Bu e-posta '.$this->settings['firma_adi'].' tarafından gönderilmiştir.</p>
                    <p>Herhangi bir sorunuz olursa, lütfen bizimle iletişime geçin: '.$this->settings['email'].'</p>
                </div>
            </div>
        </body>
        </html>';
        
        return [
            'subject' => 'Siparişiniz Alındı - '.$data['siparis_no'],
            'body' => $html
        ];
    }

    // Firma için Sipariş Onay Mail Şablonu
    private function siparisOnayFirmaTemplate($data) {
        $html = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>Yeni Sipariş Bildirimi</title>
        </head>
        <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333;">
            <div style="max-width: 600px; margin: 0 auto; padding: 20px;">
                <div style="text-align: center; margin-bottom: 20px;">
                    <img src="'.$data['logo'].'" alt="'.$this->settings['firma_adi'].'" style="max-width: 200px;">
                </div>
                
                <div style="background: #4CAF50; color: white; padding: 15px; border-radius: 5px; margin-bottom: 20px; text-align: center;">
                    <h2 style="margin: 0;">Yeni Sipariş Alındı!</h2>
                </div>
                
                <div style="background: #f9f9f9; padding: 15px; border-radius: 5px; margin: 20px 0;">
                    <h3 style="color: #2c3e50; margin-top: 0;">Sipariş Bilgileri</h3>
                    <p><strong>Sipariş Numarası:</strong> '.$data['siparis_no'].'</p>
                    <p><strong>Sipariş Tarihi:</strong> '.date('d.m.Y H:i').'</p>
                    <p><strong>Toplam Tutar:</strong> '.$data['toplam_tutar'].' TL</p>
                    <p><strong>Ödeme Yöntemi:</strong> '.$data['odeme_yontemi'].'</p>
                </div>

                <div style="background: #f9f9f9; padding: 15px; border-radius: 5px; margin: 20px 0;">
                    <h3 style="color: #2c3e50; margin-top: 0;">Müşteri Bilgileri</h3>
                    <p><strong>Ad Soyad:</strong> '.$data['musteri_adi'].'</p>
                    <p><strong>Telefon:</strong> '.$data['alici_telefon'].'</p>
                    <p><strong>Teslimat Adresi:</strong><br>'.$data['teslimat_adresi'].'</p>
                </div>

                <div style="margin: 20px 0;">
                    <h3 style="color: #2c3e50;">Sipariş Detayı</h3>
                    <table style="width: 100%; border-collapse: collapse;">
                        <tr style="background: #f5f5f5;">
                            <th style="padding: 10px; text-align: left;">Ürün</th>
                            <th style="padding: 10px; text-align: right;">Fiyat</th>
                        </tr>
                        '.$data['urunler'].'
                    </table>
                </div>

                <div style="margin: 20px 0; text-align: center;">
                    <a href="'.$data['siparis_takip_link'].'" style="background: #4CAF50; color: white; padding: 12px 25px; text-decoration: none; border-radius: 5px; display: inline-block;">Siparişi Yönet</a>
                </div>

                <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; font-size: 12px; color: #666; text-align: center;">
                    <p>Bu e-posta '.$this->settings['firma_adi'].' sistemi tarafından otomatik olarak gönderilmiştir.</p>
                </div>
            </div>
        </body>
        </html>';
        
        return [
            'subject' => 'Yeni Sipariş Bildirimi - '.$data['siparis_no'],
            'body' => $html
        ];
    }

    // Sipariş Güncelleme Mail Şablonu
    private function siparisGuncellemeTemplate($data) {
        $html = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>Sipariş Durumu Güncellendi</title>
        </head>
        <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333;">
            <div style="max-width: 600px; margin: 0 auto; padding: 20px;">
                <div style="text-align: center; margin-bottom: 20px;">
                    <img src="'.$data['logo'].'" alt="'.$this->settings['firma_adi'].'" style="max-width: 200px;">
                </div>
                
                <h2 style="color: #2c3e50; margin-bottom: 20px;">Sipariş Durumu Güncellendi</h2>
                
                <p>Sayın '.$data['musteri_adi'].',</p>
                <p>'.$data['siparis_no'].' numaralı siparişinizin durumu güncellenmiştir.</p>
                
                <div style="background: #f9f9f9; padding: 15px; border-radius: 5px; margin: 20px 0;">
                    <p><strong>Yeni Durum:</strong> '.$data['yeni_durum'].'</p>
                    <p><strong>Güncelleme Tarihi:</strong> '.$data['guncelleme_tarihi'].'</p>
                    '.($data['aciklama'] ? '<p><strong>Açıklama:</strong> '.$data['aciklama'].'</p>' : '').'
                </div>

                <div style="margin: 20px 0; text-align: center;">
                    <a href="'.$data['siparis_takip_link'].'" style="background: #540d4e; color: white; padding: 12px 25px; text-decoration: none; border-radius: 5px; display: inline-block;">Siparişimi Takip Et</a>
                </div>

                <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; font-size: 12px; color: #666;">
                    <p>Bu e-posta '.$this->settings['firma_adi'].' tarafından gönderilmiştir.</p>
                    <p>Herhangi bir sorunuz olursa, lütfen bizimle iletişime geçin: '.$this->settings['email'].'</p>
                </div>
            </div>
        </body>
        </html>';
        
        return [
            'subject' => 'Sipariş Durumu Güncellendi - '.$data['siparis_no'],
            'body' => $html
        ];
    }

    // Yeni Şifre Mail Şablonu
    private function yeniSifreTemplate($data) {
        $html = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>Yeni Şifreniz</title>
        </head>
        <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333;">
            <div style="max-width: 600px; margin: 0 auto; padding: 20px;">
                <div style="text-align: center; margin-bottom: 20px;">
                    <img src="'.$data['logo'].'" alt="'.$this->settings['firma_adi'].'" style="max-width: 200px;">
                </div>
                
                <h2 style="color: #2c3e50; margin-bottom: 20px;">Yeni Şifreniz Oluşturuldu</h2>
                
                <p>Sayın '.$data['musteri_adi'].',</p>
                <p>Şifre sıfırlama talebiniz üzerine yeni şifreniz oluşturulmuştur.</p>
                
                <div style="background: #f9f9f9; padding: 15px; border-radius: 5px; margin: 20px 0;">
                    <p><strong>Yeni Şifreniz:</strong> '.$data['sifre'].'</p>
                </div>

                <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; font-size: 12px; color: #666;">
                    <p>Bu e-posta '.$this->settings['firma_adi'].' tarafından gönderilmiştir.</p>
                    <p>Herhangi bir sorunuz olursa, lütfen bizimle iletişime geçin: '.$this->settings['email'].'</p>
                </div>
            </div>
        </body>
        </html>';
        
        return [
            'subject' => $this->settings['firma_adi'] . ' - Yeni Şifreniz',
            'body' => $html
        ];
    }

    // Üyelik Onay Mail Şablonu
    private function uyelikOnayTemplate($data) {
        $html = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>Üyelik Bilgileriniz</title>
        </head>
        <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333;">
            <div style="max-width: 600px; margin: 0 auto; padding: 20px;">
                <div style="text-align: center; margin-bottom: 20px;">
                    <img src="'.$data['logo'].'" alt="'.$this->settings['firma_adi'].'" style="max-width: 200px;">
                </div>
                
                <h2 style="color: #2c3e50; margin-bottom: 20px;">Üyeliğiniz Oluşturuldu!</h2>
                
                <p>Sayın '.$data['musteri_adi'].',</p>
                <p>Üyeliğiniz başarıyla oluşturulmuştur. Giriş bilgileriniz aşağıdaki gibidir:</p>
                
                <div style="background: #f9f9f9; padding: 15px; border-radius: 5px; margin: 20px 0;">
                    <p><strong>Şifreniz:</strong> '.$data['sifre'].'</p>
                </div>
                
                <div style="margin: 20px 0; text-align: center;">
                    <a href="'.$data['onay_link'].'" style="background: #540d4e; color: white; padding: 12px 25px; text-decoration: none; border-radius: 5px; display: inline-block;">Giriş Yap</a>
                </div>

                <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; font-size: 12px; color: #666;">
                    <p>Bu e-posta '.$this->settings['firma_adi'].' tarafından gönderilmiştir.</p>
                    <p>Herhangi bir sorunuz olursa, lütfen bizimle iletişime geçin: '.$this->settings['email'].'</p>
                </div>
            </div>
        </body>
        </html>';
        
        return [
            'subject' => $this->settings['firma_adi'] . ' - Üyelik Bilgileriniz',
            'body' => $html
        ];
    }

    // İletişim Formu Mail Şablonu
    private function iletisimFormuTemplate($data) {
        $html = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>İletişim Formu Mesajı</title>
        </head>
        <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333;">
            <div style="max-width: 600px; margin: 0 auto; padding: 20px;">
                <div style="text-align: center; margin-bottom: 20px;">
                    <img src="'.$data['logo'].'" alt="'.$this->settings['firma_adi'].'" style="max-width: 200px;">
                </div>
                
                <h2 style="color: #2c3e50; margin-bottom: 20px;">Yeni İletişim Formu Mesajı</h2>
                
                <div style="background: #f9f9f9; padding: 15px; border-radius: 5px; margin: 20px 0;">
                    <p><strong>Gönderen:</strong> '.$data['ad_soyad'].'</p>
                    <p><strong>E-posta:</strong> '.$data['email'].'</p>
                    <p><strong>Telefon:</strong> '.$data['telefon'].'</p>
                    <p><strong>Konu:</strong> '.$data['konu'].'</p>
                    <p><strong>Mesaj:</strong><br>'.$data['mesaj'].'</p>
                </div>

                <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; font-size: 12px; color: #666;">
                    <p>Bu e-posta '.$this->settings['firma_adi'].' web sitesi iletişim formundan gönderilmiştir.</p>
                </div>
            </div>
        </body>
        </html>';
        
        return [
            'subject' => 'Yeni İletişim Formu Mesajı',
            'body' => $html
        ];
    }

    // Mail Gönderme Fonksiyonu
    public function send($to, $template, $data = []) {
        try {
            // Şablon bilgilerini al
            $mailContent = $this->getTemplate($template, $data);
            if (!$mailContent) {
                throw new Exception("Mail şablonu bulunamadı");
            }

            // Mail gönderme işlemi
            $this->mailer->clearAddresses();
            $this->mailer->addAddress($to);
            $this->mailer->isHTML(true);
            $this->mailer->Subject = $mailContent['subject'];
            $this->mailer->Body = $mailContent['body'];
            
            return $this->mailer->send();
        } catch (Exception $e) {
            error_log("Mail gönderme hatası: " . $e->getMessage());
            return false;
        }
    }
} 