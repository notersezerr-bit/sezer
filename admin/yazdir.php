<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Sipariş</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            background-color: #f5f5f5;
            font-family: Arial, sans-serif;
            font-size: 12px;
        }
        
        .page {
            width: 210mm;
            min-height: 297mm;
            padding: 20px;
            margin: 1cm auto;
            border: 1px solid #D3D3D3;
            border-radius: 5px;
            background: white;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
        }
        
        .order {
            height: 91mm;
            margin-bottom: 20px;
            border-bottom: 1px dashed #eee;
        }
        
        .message {
            float: left;
            width: 81mm;
            height: 62mm;
            position: relative;
        }
        
        .message .inner {
            position: absolute;
            bottom: 12mm;
            left: 0;
            width: 100%;
            text-align: center;
            padding: 0 15px;
        }
        
        .message .inner h3 {
            font: 400 14px/20px Arial;
            margin: 0;
            color: #333;
        }
        
        .message .inner h2 {
            font: 700 16px/24px Arial;
            margin: 5px 0 0;
            color: #000;
        }
        
        .details {
            float: right;
            width: 118mm;
            height: 81mm;
            padding: 15px;
            border-left: 1px dashed #eee;
            display: flex;
            position: relative;
        }
        
        .details .inner {
            width: 100%;
        }
        
        .details .images {
            margin-bottom: 10px;
        }
        
        .details .images img {
            width: 50px;
            height: auto;
            border-radius: 4px;
        }
        
        .details .titles {
            font-weight: bold;
            margin-bottom: 10px;
            color: #333;
        }
        
        .details ul.information {
            margin: 15px 0 0;
            padding: 0;
            list-style: none;
        }
        
        .details ul.information li {
            margin: 8px 0;
            font-size: 12px;
            line-height: 1.4;
        }
        
        .details ul.information li strong {
            color: #444;
        }
        
        .details .signature {
            position: absolute;
            right: 20px;
            bottom: 20px;
            border-top: 1px solid #ddd;
            padding-top: 5px;
            font-size: 11px;
            color: #666;
        }
        
        @media print {
            body {
                background: none;
            }
            
            .page {
                margin: 0;
                border: none;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    <div class="page">
        <div class="order">
            <div class="message">
                <div class="inner"><h2>Erdem Kök</h2>
                    <h3>Yasadıgı tüm zorluklara ragmen ayakta dimdik duran, ısıgı ile etrafı aydınlatan güçlü kadına :) Kadınlar günün kutlu olsun seni seviyorum.
                    </h3>
                    <h2>  </h2>     <br>
                </div>
            </div>
            <div class="details">
                <div class="inner">
                    <div class="images"  0 0 10px">
                        <img src="../resimler/k1_img-e8119.jpg" alt="" width="50">
                    </div>
                    <div class="titles">
                        Seramik Güllü Karışık Arajman,    
                    </div>
                    <ul class="information">
                        <li><strong>Teslimat Tarihi : </strong> 08-03-2025<strong>
                            Sipariş No : </strong> <span  red;">
                            7863532</span></li>
                        <li>
                            <strong>Teslimat Saati : </strong>
                            19:00-23:00</li>
                        <li><strong>Alıcının Adı Soyadı : </strong> Ece Tezcan</li>
                        <li><strong>Alıcının Telefonu : </strong>numara</li>
                        <li><strong>Alıcının Adress : </strong> Bahçelievler Mah. Balkan Caddesi Saldan Apartmanı Bina No:64 Daire Numarası:33 Eskişehir Tepebaşı, Bahçelievler Mah. / ESKİŞEHİR</li>
                        <li><strong>Gönderilen Yer : </strong> Ev / Bahçelievler Balkan Cad. Bina No:64 Daire:33 Saldan Apartmanı Eskişehir/Tepebaşı</li>
                    </ul>
                    <div class="signature">Alıcı İmza</div>
                </div>
            </div>
        </div>
        <div class="order">
            <div class="message">
                <div class="inner"><h2>Ailen</h2>
                    <h3>Kadınlar günün kutlu olsun!
                        İyi ki varsın!
                        HAYATIM</h3>
                    <h2>  </h2>     <br>
                </div>
            </div>
            <div class="details">
                <div class="inner">
                    <div class="images"  0 0 10px">
                        <img src="../resimler/k1_eskisehir-5likirmizi-gul-8885.jpg" alt="" width="50">
                    </div>
                    <div class="titles">
                        5 Li Gül Buketi,    
                    </div>
                    <ul class="information">
                        <li><strong>Teslimat Tarihi : </strong> 08-03-2025<strong>
                            Sipariş No : </strong> <span  red;">
                            3515401</span></li>
                        <li>
                            <strong>Teslimat Saati : </strong>
                            19:00-23:00</li>
                        <li><strong>Alıcının Adı Soyadı : </strong> Zeynep Çınar </li>
                        <li><strong>Alıcının Telefonu : </strong>numara</li>
                        <li><strong>Alıcının Adress : </strong> Ömerağa Mahallesi Ova Sokak No:14/2, Ömerağa Mah. / ESKİŞEHİR</li>
                        <li><strong>Gönderilen Yer : </strong> Ev / Ömerağa mahallesi ova sokak no 14/2</li>
                    </ul>
                    <div class="signature">Alıcı İmza</div>
                </div>
            </div>
        </div>
        <div class="order">
            <div class="message">
                <div class="inner"><h2></h2>
                    <h3></h3>
                    <h2>  </h2>     <br>
                </div>
            </div>
            <div class="details">
                <div class="inner">
                    <div class="images"  0 0 10px">
                        <img src="../resimler/k1_img-e8065.jpg" alt="" width="50">
                    </div>
                    <div class="titles">
                        Kırmızı Gerbera Buketi,    
                    </div>
                    <ul class="information">
                        <li><strong>Teslimat Tarihi : </strong> 11-10-2024<strong>
                            Sipariş No : </strong> <span  red;">
                            836035</span></li>
                        <li>
                            <strong>Teslimat Saati : </strong>
                            18:00-21:00</li>
                        <li><strong>Alıcının Adı Soyadı : </strong> Alper Sezer</li>
                        <li><strong>Alıcının Telefonu : </strong>numara</li>
                        <li><strong>Alıcının Adress : </strong>  Eskişehir Teknik Üniversitesi 2 Eylül Kampüsü, 26555 Tepebaşı/Eskişehir
                            Yabancı diller okulu , Eskişehir Teknik Üniversitesi  / ESKİŞEHİR</li>
                        <li><strong>Gönderilen Yer : </strong> Okul / Eskişehir teknik üniversitesi </li>
                    </ul>
                    <div class="signature">Alıcı İmza</div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function getQR(sid, prodid) {
            fetch('/qrcode', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    id: sid,
                    prod: prodid
                })
            })
            .then(response => response.json())
            .then(data => {
                document.querySelector(".qrimg" + prodid).innerHTML = data.output;
            })
            .catch(error => {
                console.error('Hata:', error);
            });
        }
    </script>
</body>
</html>