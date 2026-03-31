<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Ana slider ve alt sliderları çek
try {
    $stmt = $db->prepare("SELECT * FROM slider WHERE pozisyon = 'ana'");
    $stmt->execute();
    $anaSlider = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $db->prepare("SELECT * FROM slider WHERE pozisyon IN ('alt1', 'alt2', 'alt3', 'alt4') ORDER BY pozisyon");
    $stmt->execute();
    $altSliderlar = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Tüm gönderim bölgelerini çek
    $stmt = $db->prepare("SELECT g.id, i.adi as il_adi, ic.adi as ilce_adi, m.adi as mahalle_adi 
                          FROM gonderim g
                          LEFT JOIN iller i ON g.il_id = i.id
                          LEFT JOIN ilceler ic ON g.ilce_id = ic.id
                          LEFT JOIN mahalleler m ON g.mahalle_id = m.id
                          WHERE g.durum = 'aktif'
                          ORDER BY i.adi, ic.adi, m.adi ASC");
    $stmt->execute();
    $gonderimBolgeleri = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // İllere göre grupla
    $grupluBolgeler = [];
    $iller = [];
    $ilceler = [];
    $mahalleler = [];

    // Debug için ham veriyi kontrol et
    error_log('Ham Veri: ' . print_r($gonderimBolgeleri, true));

    foreach($gonderimBolgeleri as $bolge) {
        // İlleri topla
        if(!in_array($bolge['il_adi'], $iller)) {
            $iller[] = $bolge['il_adi'];
        }
        
        // İlçeleri topla
        if(!empty($bolge['ilce_adi'])) {
            if(!isset($ilceler[$bolge['il_adi']])) {
                $ilceler[$bolge['il_adi']] = [];
            }
            if(!in_array($bolge['ilce_adi'], $ilceler[$bolge['il_adi']])) {
                $ilceler[$bolge['il_adi']][] = $bolge['ilce_adi'];
            }
        }
        
        // Mahalleleri topla
        if(!empty($bolge['ilce_adi']) && !empty($bolge['mahalle_adi'])) {
            if(!isset($mahalleler[$bolge['ilce_adi']])) {
                $mahalleler[$bolge['ilce_adi']] = [];
            }
            $mahalleler[$bolge['ilce_adi']][] = [
                'id' => $bolge['id'],
                'adi' => str_replace(' MAHALLESİ', '', $bolge['mahalle_adi'])
            ];
        }
    }

    // Debug için ilçeleri kontrol et
    error_log('İlçeler Array: ' . print_r($ilceler, true));

} catch(PDOException $e) {
    echo "Veritabanı hatası: " . $e->getMessage();
    $grupluBolgeler = [];
    $anaSlider = [];
    $altSliderlar = [];
}

// AJAX isteklerini işle
if(isset($_POST['action'])) {
    try {
        if($_POST['action'] == 'getIlceler' && isset($_POST['il_id'])) {
            $stmt = $db->prepare("SELECT DISTINCT ic.id as ilce_id, ic.adi as ilce_adi 
                                 FROM gonderim g
                                 LEFT JOIN ilceler ic ON g.ilce_id = ic.id
                                 WHERE g.il_id = ? AND g.durum = 'aktif'
                                 ORDER BY ic.adi ASC");
            $stmt->execute([$_POST['il_id']]);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
            exit;
        }
        
        if($_POST['action'] == 'getMahalleler' && isset($_POST['ilce_id'])) {
            $stmt = $db->prepare("SELECT g.id, m.adi as mahalle_adi 
                                 FROM gonderim g
                                 LEFT JOIN mahalleler m ON g.mahalle_id = m.id
                                 WHERE g.ilce_id = ? AND g.durum = 'aktif'
                                 ORDER BY m.adi ASC");
            $stmt->execute([$_POST['ilce_id']]);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
            exit;
        }
    } catch(PDOException $e) {
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
}
?>
<section class="delivery-features">
        <div class="container">
            <div class="row align-items-center g-4">
                <div class="col-md-6">
                    <div class="location-selector">
                        <label><b>Gönderim</b> yaptığımız bölgeleri listeden görebilirsiniz.</label>
                        <div class="input-group">
                            <span class="input-group-text arama-form"><i class="fas fa-map-marker-alt"></i></span>
                            <select class="delivery-region-select form-select" autocomplete="off" required>
                                <option value="">Bölge seçiniz</option>
                                <?php foreach($iller as $il): ?>
                                    <option value="<?php echo htmlspecialchars($il); ?>" data-type="il">
                                        <?php echo htmlspecialchars($il); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="row g-3">
                        <div class="col-6 col-sm-3">
                            <div class="feature-item">
                                <i class="bi bi-alarm"></i>
                                <h5>Tam<br> Saatinde Teslimat</h5>
                            </div>
                        </div>
                        <div class="col-6 col-sm-3">
                            <div class="feature-item">
                                <i class="bi bi-emoji-smile"></i>
                                <h5>Müşteri<br> Memnuniyeti</h5>
                            </div>
                        </div>
                        <div class="col-6 col-sm-3">
                            <div class="feature-item">
                                <i class="bi bi-shield-check"></i>
                                <h5>Güvenilir<br> Alışveriş</h5>
                            </div>
                        </div>
                        <div class="col-6 col-sm-3">
                            <div class="feature-item">
                                <i class="bi bi-flower1"></i>
                                <h5>Hep<br> Taze Çiçekler</h5>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Category Showcase -->
    <section class="category-section">
        <div class="container">
            <div class="row g-4">
                <div class="col-md-6">
                    <div class="category-container">
                        <a href="<?php echo htmlspecialchars($anaSlider['link_url']); ?>">
                            <img src="<?php echo htmlspecialchars($anaSlider['resim_url']); ?>" alt="<?php echo htmlspecialchars($anaSlider['baslik']); ?>" class="category-main-img">
                            <div class="category-overlay">
                                <h3><?php echo htmlspecialchars($anaSlider['baslik']); ?></h3>
                                <p><?php echo htmlspecialchars($anaSlider['aciklama']); ?></p>
                                <button class="btn btn-primary">Ürünleri İncele <i class="bi bi-arrow-right"></i></button>
                            </div>
                        </a>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="row g-4">
                        <?php foreach ($altSliderlar as $slider): ?>
                        <div class="col-6">
                            <div class="category-container">
                                <a href="<?php echo htmlspecialchars($slider['link_url']); ?>">
                                    <img src="<?php echo htmlspecialchars($slider['resim_url']); ?>" alt="<?php echo htmlspecialchars($slider['baslik']); ?>" class="category-small-img">
                                    <div class="category-overlay">
                                        <h3><?php echo htmlspecialchars($slider['baslik']); ?></h3>
                                        <p><?php echo htmlspecialchars($slider['aciklama']); ?></p>
                                        <button class="btn btn-light btn-sm">İncele <i class="bi bi-arrow-right"></i></button>
                                    </div>
                                </a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <style>
    .category-container {
        position: relative;
        overflow: hidden;
    }

    .category-overlay {
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
        background: linear-gradient(to top, 
            rgba(0,0,0,0.6) 0%, 
            rgba(0,0,0,0.4) 40%, 
            rgba(0,0,0,0.2) 70%,
            transparent 100%);
        padding: 30px 20px;
    }

    .category-overlay h3 {
        color: #fff;
        margin-bottom: 2px;
        font-weight: 600;
        text-shadow: 2px 2px 4px rgba(0,0,0,0.5);
        font-size:1.3rem;
    }

    .category-overlay p {
        color: #fff;
        margin: 0;
        font-size: 0.95rem;
        text-shadow: 1px 1px 3px rgba(0,0,0,0.3);
        opacity: 0.95;
    }

    /* Tom Select Özelleştirmeleri */
    .ts-wrapper {
                            margin-bottom: 1rem;
                        }

                        .ts-control {
                            border: 2px solid #e0e0e0;
                            padding: 8px;
                            border-radius: 8px;
                            font-size: 15px;
                            transition: all 0.3s ease;
                            background-color: #fff;
                        }

                        .ts-control:hover {
                            border-color: var(--primary-purple);
                        }

                        .ts-control.focus {
                            border-color: var(--primary-purple);
                            box-shadow: 0 0 0 0.2rem rgba(var(--primary-purple), 0.15);
                        }

                        .ts-dropdown {
                            border: 2px solid #e0e0e0;
                            border-radius: 8px;
                            margin-top: 4px;
                            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
                            background: #fff;
                        }

                        .ts-dropdown .option {
                            padding: 10px 15px;
                            font-size: 14px;
                            border-bottom: 1px solid #f0f0f0;
                            transition: all 0.2s ease;
                        }

                        .ts-dropdown .option:hover {
                            background-color: #f8f9fa;
                            color: var(--primary-purple);
                        }

                        .ts-dropdown .active {
                            background-color: var(--primary-purple) !important;
                            color: #fff !important;
                        }

                        .ts-dropdown .no-results {
                            padding: 15px;
                            font-size: 14px;
                            color: #666;
                            text-align: center;
                            background: #f8f9fa;
                        }

                        .ts-wrapper.single .ts-control::after {
                            border-color: #666 transparent transparent;
                            margin-top: -3px;
                        }

                        .ts-wrapper.single.dropdown-active .ts-control::after {
                            border-color: transparent transparent #666;
                            margin-top: -7px;
                        }

                        .ts-wrapper .ts-control input {
                            color: #333;
                            font-size: 15px;
                        }

                        .ts-wrapper.focus .ts-control {
                            box-shadow: none;
                            border-color: var(--primary-purple);
                        }

                        .ts-wrapper .ts-control > input:focus {
                            outline: none !important;
                        }

                        .ts-wrapper.has-items .ts-control {
                            padding: 8px 12px;
                        }

                        @media (max-width: 768px) {
                            .ts-control {
                                padding: 8px;
                                font-size: 14px;
                            }

                            .ts-dropdown .option {
                                padding: 8px 12px;
                                font-size: 13px;
                            }

                            .ts-wrapper .ts-control input {
                                font-size: 14px;
                            }
                        }
                        .arama-form{
                            height: 40.7px;
                        }
                        @media (max-width: 768px) {
                            .arama-form{
                                height: 40px;
                            }
                        }

    .ts-dropdown .optgroup-header {
        padding: 8px 12px;
        font-weight: bold;
        background-color: var(--primary-purple);
        color: white;
    }

    .ts-dropdown .option {
        padding-left: 24px;
    }

    

    @media (max-width: 767px) {
        .delivery-features .col-6 {
            flex: 0 0 25%;
            max-width: 25%;
            padding: 0 3px;
            margin-bottom: -10px;
            margin-top: -10px;
        }
        
        .delivery-features .row {
            margin: 0 -3px;
        }
        
        .feature-item {
            padding: 5px 2px;
        }
        
        .feature-item i {
            font-size: 1.2rem;
            margin-bottom: 4px;
            margin-top: 6px;
        }
        
        .feature-item h5 {
            font-size: 0.65rem;
            line-height: 1.5;
        }
        
        .feature-item h5 br {
            display: none;
        }
    }

    .category-overlay button {
        margin-top: 15px;
        border-radius: 25px;
        padding: 8px 20px;
        font-size: 14px;
        transition: all 0.3s ease;
    }

    .category-overlay .btn-primary {
        background-color: var(--primary-purple);
        border-color: var(--primary-purple);
        box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        font-weight: 500;
    }

    .category-overlay .btn-light {
        background-color: #ffffff;
        border-color: #ffffff;
        color: var(--primary-purple);
        box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        font-weight: 500;
    }

    .category-overlay button:hover {
        transform: translateX(5px);
    }

    .category-overlay button i {
        margin-left: 5px;
        transition: all 0.3s ease;
    }

    .category-overlay button:hover i {
        transform: translateX(3px);
    }

    @media (max-width: 767px) {
        .category-overlay {
            padding: 20px 15px;
        }
        
        .category-overlay h3 {
            font-size: 1.1rem;
            margin-bottom: 5px;
        }
        
        .category-overlay p {
            font-size: 0.85rem;
        }
    }
    </style>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
    $(document).ready(function() {
        const ilceler = <?php echo json_encode($ilceler); ?>;
        const mahalleler = <?php echo json_encode($mahalleler); ?>;
        let currentLevel = 'il';
        let selectedIl = '';
        let selectedIlce = '';

        let ts = new TomSelect('.delivery-region-select', {
            create: false,
            searchField: ['text'],
            closeAfterSelect: false,
            onChange: function(value) {
                if(!value) return;

                if(currentLevel === 'il' && value) {
                    selectedIl = value;
                    ts.clear(true);
                    ts.clearOptions();
                    
                    // Geri butonu ekle
                    ts.addOption({value: 'back', text: '← ' + selectedIl});
                    
                    // İlçeleri ekle
                    ilceler[value].forEach(ilce => {
                        ts.addOption({value: ilce, text: ilce});
                    });
                    
                    currentLevel = 'ilce';
                    ts.refreshOptions(false);
                    ts.focus();
                }
                else if(currentLevel === 'ilce' && value) {
                    if(value === 'back') {
                        ts.clear(true);
                        showIller();
                    } else {
                        selectedIlce = value;
                        ts.clear(true);
                        ts.clearOptions();
                        
                        // Geri butonu ekle
                        ts.addOption({value: 'back', text: '← ' + selectedIl + ' / ' + selectedIlce});
                        
                        // Mahalleleri ekle
                        mahalleler[value].forEach(mahalle => {
                            ts.addOption({value: mahalle.id, text: mahalle.adi});
                        });
                        
                        currentLevel = 'mahalle';
                        ts.refreshOptions(false);
                        ts.focus();
                    }
                }
                else if(currentLevel === 'mahalle' && value === 'back') {
                    ts.clear(true);
                    showIlceler(selectedIl);
                } else if(currentLevel === 'mahalle' && value !== 'back') {
                    // Mahalle seçildiğinde direkt olarak değeri ve text'i set et
                    const selectedMahalle = mahalleler[selectedIlce].find(m => m.id == value);
                    if(selectedMahalle) {
                        ts.setValue(value, true);
                        ts.setTextboxValue(selectedMahalle.adi);
                    }
                    ts.close();
                }
            }
        });

        function showIller() {
            currentLevel = 'il';
            ts.clear(true);
            ts.clearOptions();
            <?php foreach($iller as $il): ?>
                ts.addOption({value: '<?php echo $il; ?>', text: '<?php echo $il; ?>'});
            <?php endforeach; ?>
            ts.refreshOptions(false);
            ts.focus();
        }

        function showIlceler(il) {
            currentLevel = 'ilce';
            ts.clear(true);
            ts.clearOptions();
            ts.addOption({value: 'back', text: '← ' + il});
            ilceler[il].forEach(ilce => {
                ts.addOption({value: ilce, text: ilce});
            });
            ts.refreshOptions(false);
            ts.focus();
        }
    });
    </script>

    <style>
    .ts-dropdown .option[data-value="back"] {
        color: var(--primary-purple);
        font-weight: bold;
        border-bottom: 1px solid #eee;
    }
    </style>

<!-- Kutucuklar -->


<div class="order-steps">
    <div class="container">
        <div class="row">
            <div class="col-lg-3 col-6 mb-3 mb-lg-0">
                <div class="step-box">
                    <div class="step-icon">
                        <i class="bi bi-flower1"></i>
                    </div>
                    <div class="step-content">
                        <h5>Çiçeğini Seç</h5>
                        <p>Taze çiçeklerden seçim yapın</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-6 mb-3 mb-lg-0">
                <div class="step-box">
                    <div class="step-icon">
                        <i class="bi bi-credit-card"></i>
                    </div>
                    <div class="step-content">
                        <h5>Kolayca Öde</h5>
                        <p>Güvenli ödeme seçenekleri</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="step-box">
                    <div class="step-icon">
                        <i class="bi bi-truck"></i>
                    </div>
                    <div class="step-content">
                        <h5>Yola Çıksın</h5>
                        <p>Aynı gün hızlı ve anında teslimat</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-6">
                <div class="step-box">
                    <div class="step-icon">
                        <i class="bi bi-emoji-smile"></i>
                    </div>
                    <div class="step-content">
                        <h5>Memnuniyet</h5>
                        <p>%100 müşteri memnuniyeti</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.order-steps {
    padding: 30px 0;
    background: #fff;
}

.step-box {
    display: flex;
    align-items: center;
    padding: 15px;
    transition: all 0.3s ease;
    border-radius: 8px;
    transform: translateY(-5px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.08);
    margin-bottom: -30px;
}

.step-icon {
    width: 50px;
    height: 50px;
    min-width: 50px;
    border-radius: 50%;
    background: var(--primary-purple);
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 15px;
}

.step-icon i {
    font-size: 24px;
    color: #fff;
}

.step-content {
    flex: 1;
}

.step-content h5 {
    margin: 0 0 5px 0;
    font-size: 16px;
    color: var(--primary-purple);
    font-weight: 600;
}

.step-content p {
    margin: 0;
    font-size: 13px;
    color: #666;
    line-height: 1.4;
}

@media (max-width: 991px) {
    .step-box {
        margin-bottom: 10px;
    }
    
    .step-content h5 {
        font-size: 14px;
    }
    
    .step-content p {
        font-size: 12px;
    }
    
    .step-icon {
        width: 40px;
        height: 40px;
        min-width: 40px;
    }
    
    .step-icon i {
        font-size: 20px;
    }
}

@media (max-width: 575px) {
    .order-steps {
        margin-top: -15px;
        margin-bottom: -45px;
    }
}
</style>