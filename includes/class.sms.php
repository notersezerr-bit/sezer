<?php
class SMS {
    private $settings;
    private $db;

    public function __construct($db) {
        $this->db = $db;
        
        // Ayarları veritabanından al
        $stmt = $this->db->prepare("SELECT * FROM ayarlar WHERE id = 1");
        $stmt->execute();
        $this->settings = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // SMS Şablonları
    private function getTemplate($template, $data = []) {
        switch ($template) {
            case 'siparis_onay':
                return $this->siparisOnayTemplate($data);
            case 'siparis_guncelleme':
                return $this->siparisGuncellemeTemplate($data);
            case 'yeni_sifre':
                return $this->yeniSifreTemplate($data);
            case 'uyelik_onay':
                return $this->uyelikOnayTemplate($data);
            default:
                return false;
        }
    }

    // Sipariş Onay SMS Şablonu
    private function siparisOnayTemplate($data) {
        return "Sayin {$data['musteri_adi']}, {$data['siparis_no']} nolu siparisiniz alinmistir. Siparisinizi {$data['siparis_takip_link']} adresinden takip edebilirsiniz. - {$this->settings['firma_adi']}";
    }

    // Sipariş Güncelleme SMS Şablonu
    private function siparisGuncellemeTemplate($data) {
        return "Sayin {$data['musteri_adi']}, {$data['siparis_no']} nolu siparisinizin durumu: {$data['yeni_durum']}. Detayli bilgi: {$data['siparis_takip_link']} - {$this->settings['firma_adi']}";
    }

    // Yeni Şifre SMS Şablonu
    private function yeniSifreTemplate($data) {
        return "Sayin {$data['musteri_adi']}, yeni sifreniz: {$data['sifre']} - {$this->settings['firma_adi']}";
    }

    // Üyelik Onay SMS Şablonu
    private function uyelikOnayTemplate($data) {
        return "Sayin {$data['musteri_adi']}, uyeliginiz basariyla olusturulmustur. Sifreniz: {$data['sifre']} - {$this->settings['firma_adi']}";
    }

    // NetGSM ile SMS Gönderimi
    private function sendWithNetGSM($phone, $message) {
        try {
            $username = $this->settings['netgsm_kullanici'];
            $password = $this->settings['netgsm_sifre'];
            $header = $this->settings['netgsm_baslik'];
            
            // Telefon numarasını formatla
            $phone = preg_replace('/[^0-9]/', '', $phone); // Sadece rakamları al
            $phone = ltrim($phone, '0'); // Baştaki 0'ı kaldır
            if (substr($phone, 0, 2) == '90') {
                $phone = substr($phone, 2);
            }
            
            $curl = curl_init();
            curl_setopt_array($curl, [
                CURLOPT_URL => 'https://api.netgsm.com.tr/sms/send/get',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING => '',
                CURLOPT_MAXREDIRS => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => 'GET',
                CURLOPT_POSTFIELDS => '',
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/x-www-form-urlencoded'
                ]
            ]);

            $url = "https://api.netgsm.com.tr/sms/send/get/?usercode=" . urlencode($username) . 
                   "&password=" . urlencode($password) . 
                   "&gsmno=" . urlencode($phone) . 
                   "&message=" . urlencode($message) . 
                   "&msgheader=" . urlencode($header) . 
                   "&dil=TR";

            curl_setopt($curl, CURLOPT_URL, $url);
            
            $response = curl_exec($curl);
            $err = curl_error($curl);
            
            curl_close($curl);
            
            if ($err) {
                throw new Exception("NetGSM API Hatası: " . $err);
            }
            
            // NetGSM yanıt kodlarını kontrol et
            if (substr($response, 0, 2) == "00") {
                return true;
            } else {
                throw new Exception("NetGSM Hata Kodu: " . $response);
            }
            
        } catch (Exception $e) {
            error_log("SMS gönderme hatası (NetGSM): " . $e->getMessage());
            return false;
        }
    }

    // İleti Merkezi Request Fonksiyonu
    private function sendRequest($url, $xml) {
        $ch = curl_init();
        @curl_setopt($ch, CURLOPT_URL, $url);
        @curl_setopt($ch, CURLOPT_POST, 1);
        @curl_setopt($ch, CURLOPT_POSTFIELDS, $xml);
        @curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        @curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        @curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        @curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: text/xml'));
        @curl_setopt($ch, CURLOPT_HEADER, 0);
        @curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        @curl_setopt($ch, CURLOPT_TIMEOUT, 120);

        return @curl_exec($ch);
    }

    // İleti Merkezi ile SMS Gönderimi
    private function sendWithIletiMerkezi($phone, $message) {
        try {
            $api_key = $this->settings['iletimerkezi_kullanici'];
            $api_hash = $this->settings['iletimerkezi_sifre'];
            $sender = $this->settings['iletimerkezi_baslik'];
            
            // Telefon numarasını formatla
            $phone = preg_replace('/[^0-9]/', '', $phone); // Sadece rakamları al
            $phone = ltrim($phone, '0'); // Baştaki 0'ı kaldır
            if (substr($phone, 0, 2) == '90') {
                $phone = substr($phone, 2);
            }

            $xml = '<?xml version="1.0" encoding="UTF-8"?>
                    <request>
                        <authentication>
                            <key>' . $api_key . '</key>
                            <hash>' . $api_hash . '</hash>
                        </authentication>
                        <order>
                            <sender>' . $sender . '</sender>
                            <sendDateTime></sendDateTime>
                            <message>
                                <text><![CDATA[' . $message . ']]></text>
                                <receipents>
                                    <number>' . $phone . '</number>
                                </receipents>
                            </message>
                        </order>
                    </request>';
            
            $response = $this->sendRequest('https://api.iletimerkezi.com/v1/send-sms', $xml);
            
            if (!$response) {
                throw new Exception("İleti Merkezi API yanıt vermedi");
            }
            
            // XML yanıtı parse et
            $xml = simplexml_load_string($response);
            if ($xml->status->code == '200') {
                return true;
            } else {
                throw new Exception("İleti Merkezi Hata: " . $xml->status->message);
            }
            
        } catch (Exception $e) {
            error_log("SMS gönderme hatası (İleti Merkezi): " . $e->getMessage());
            return false;
        }
    }

    // SMS Gönderme Fonksiyonu
    public function send($phone, $template, $data = []) {
        try {
            // SMS bildirimi aktif değilse gönderme
            if (!$this->settings['sms_bildirim']) {
                return false;
            }

            // Şablon içeriğini al
            $message = $this->getTemplate($template, $data);
            if (!$message) {
                throw new Exception("SMS şablonu bulunamadı");
            }

            // Aktif SMS sağlayıcısına göre gönderim yap
            if ($this->settings['aktif_sms'] == 'netgsm') {
                return $this->sendWithNetGSM($phone, $message);
            } else {
                return $this->sendWithIletiMerkezi($phone, $message);
            }
            
        } catch (Exception $e) {
            error_log("SMS gönderme hatası: " . $e->getMessage());
            return false;
        }
    }
} 