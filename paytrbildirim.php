<?php

require_once 'admin/includes/db.php';
date_default_timezone_set('Europe/Istanbul'); // Türkiye saat dilimini ayarla

// Site ayarlarını global değişkene atama
$ayarlarQuery = $db->prepare("SELECT * FROM ayarlar WHERE id = ?");
$ayarlarQuery->execute([1]);
$ayarlar = $ayarlarQuery->fetch(PDO::FETCH_ASSOC);

?>
	
	<?php 

	## 2. ADIM için örnek kodlar ##

	## ÖNEMLİ UYARILAR ##
	## 1) Bu sayfaya oturum (SESSION) ile veri taşıyamazsınız. Çünkü bu sayfa müşterilerin yönlendirildiği bir sayfa değildir.
	## 2) Entegrasyonun 1. ADIM'ında gönderdiğniz merchant_oid değeri bu sayfaya POST ile gelir. Bu değeri kullanarak
	## veri tabanınızdan ilgili siparişi tespit edip onaylamalı veya iptal etmelisiniz.
	## 3) Aynı sipariş için birden fazla bildirim ulaşabilir (Ağ bağlantı sorunları vb. nedeniyle). Bu nedenle öncelikle
	## siparişin durumunu veri tabanınızdan kontrol edin, eğer onaylandıysa tekrar işlem yapmayın. Örneği aşağıda bulunmaktadır.
	$post = $_POST;

	####################### DÜZENLEMESİ ZORUNLU ALANLAR #######################
	#
	## API Entegrasyon Bilgileri - Mağaza paneline giriş yaparak BİLGİ sayfasından alabilirsiniz.	$yontem['paykey']= $paykey;	$yontem['paysalt']= $paysalt;	$merchant_key 	= $paykey;	$merchant_salt	= $paysalt;
	
    $merchant_id = $ayarlar['paytr_merchant_id'];
    $merchant_key = $ayarlar['paytr_merchant_key'];
    $merchant_salt = $ayarlar['paytr_merchant_salt'];
	
	###########################################################################

	####### Bu kısımda herhangi bir değişiklik yapmanıza gerek yoktur. #######
	#
	## POST değerleri ile hash oluştur.
	$hash = base64_encode( hash_hmac('sha256', $post['merchant_oid'].$merchant_salt.$post['status'].$post['total_amount'], $merchant_key, true) );
	#
	## Oluşturulan hash'i, paytr'dan gelen post içindeki hash ile karşılaştır (isteğin paytr'dan geldiğine ve değişmediğine emin olmak için)
	## Bu işlemi yapmazsanız maddi zarara uğramanız olasıdır.
	if( $hash != $post['hash'] )
		die('PAYTR notification failed: bad hash');
	###########################################################################

	## BURADA YAPILMASI GEREKENLER
	## 1) Siparişin durumunu $post['merchant_oid'] değerini kullanarak veri tabanınızdan sorgulayın.
	## 2) Eğer sipariş zaten daha önceden onaylandıysa veya iptal edildiyse  echo "OK"; exit; yaparak sonlandırın.

	/* Sipariş durum sorgulama örnek
 	   $durum = SQL
	   if($durum == "onay" || $durum == "iptal"){
			echo "OK";
			exit;
		}
	 */

	
	if( $_POST['status'] == 'success' ) { ## Ödeme Onaylandı
		$siparis_kodu = $_POST['merchant_oid'];
		$durum = "onaylandı";
		echo "OK";
			
		// Siparişi güncelle
        $siparis_guncelle = $db->prepare("UPDATE siparisler SET 
        odeme_durumu = 'onaylandı',
        siparis_durumu = 'hazirlaniyor',
        guncelleme_tarihi = NOW()
        WHERE siparis_kodu = ?");
        $siparis_guncelle->execute([$siparis_kodu]);

        // Log kaydı
        $log_ekle = $db->prepare("INSERT INTO odeme_log (
            siparis_kodu, islem_tipi, tutar, islem_sonucu, detay, ip_adresi, islem_tarihi
        ) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $log_ekle->execute([
            $siparis_kodu,
            'paytr_odeme',
            $_POST['total_amount'] / 100, // Kuruş -> TL
            'basarili',
            json_encode($_POST),
            $_SERVER['REMOTE_ADDR']
        ]);
        
        $db->commit(); 

	}else { ## Ödemeye Onay Verilmedi

		## BURADA YAPILMASI GEREKENLER
		## 1) Siparişi iptal edin.
		## 2) Eğer ödemenin onaylanmama sebebini kayıt edecekseniz aşağıdaki değerleri kullanabilirsiniz.
		## $post['failed_reason_code'] - başarısız hata kodu
		## $post['failed_reason_msg'] - başarısız hata mesajı

		$siparis_kodu = $_POST['merchant_oid'];
		$durum = "iptal_edildi";
			
		// Siparişi güncelle
        $siparis_guncelle = $db->prepare("UPDATE siparisler SET 
        odeme_durumu = 'iptal_edildi',
        siparis_durumu = 'iptal_edildi',
        guncelleme_tarihi = NOW()
        WHERE siparis_kodu = ?");
        $siparis_guncelle->execute([$siparis_kodu]);

        // Log kaydı
        $log_ekle = $db->prepare("INSERT INTO odeme_log (
            siparis_kodu, islem_tipi, tutar, islem_sonucu, detay, ip_adresi, islem_tarihi
        ) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $log_ekle->execute([
            $siparis_kodu,
            'paytr_odeme',
            '0',
            $post['failed_reason_msg'],
            json_encode($_POST),
            $_SERVER['REMOTE_ADDR']
        ]);
        
        $db->commit(); 

}
	## Bildirimin alındığını PayTR sistemine bildir.
	echo "OK";
	exit;
?>