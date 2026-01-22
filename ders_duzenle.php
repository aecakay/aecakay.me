<?php
include 'baglanti.php';

// Güvenlik
if (!isset($_COOKIE['giris_izni'])) {
    header("Location: giris.php");
    exit;
}

$mesaj = "";
$hata_mesaji = "";

// Günler Map
$gunler_map = [
    'Pazartesi' => 'Pazartesi',
    'Sali'      => 'Salı',
    'Carsamba'  => 'Çarşamba',
    'Persembe'  => 'Perşembe',
    'Cuma'      => 'Cuma'
];

// --- KAYDETME İŞLEMİ ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        $db->exec("DELETE FROM ders_programi");
        
        $saatler = isset($_POST['saatler']) ? $_POST['saatler'] : [];
        $dersler = isset($_POST['dersler']) ? $_POST['dersler'] : [];
        
        $eklenen = 0;
        
        // 1'den 8'e kadar saatleri (SÜTUNLARI) dönüyoruz
        for ($i = 1; $i <= 8; $i++) {
            $bas = !empty($saatler[$i]['bas']) ? $saatler[$i]['bas'] : '00:00';
            $bit = !empty($saatler[$i]['bit']) ? $saatler[$i]['bit'] : '00:00';
            
            // O saatin içindeki günleri (SATIRLARI) dönüyoruz
            foreach ($gunler_map as $db_key => $tr_ad) {
                $ders_adi = isset($dersler[$db_key][$i]) ? trim($dersler[$db_key][$i]) : "";
                
                $sql = "INSERT INTO ders_programi (gun_adi, ders_adi, baslangic_saati, bitis_saati) VALUES (?, ?, ?, ?)";
                $stmt = $db->prepare($sql);
                $stmt->execute([$db_key, $ders_adi, $bas, $bit]);
                $eklenen++;
            }
        }
        $mesaj = "Program başarıyla güncellendi.";
        
    } catch (PDOException $e) {
        $hata_mesaji = "Hata: " . $e->getMessage();
    }
}

// --- VERİ ÇEKME ---
$mevcut_veriler = $db->query("SELECT * FROM ders_programi ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

// Verileri matrise hazırlama
$dolu_dersler = [];
$dolu_saatler = [];

// Boşsa varsayılan yap
if (empty($mevcut_veriler)) {
    for($i=1; $i<=8; $i++) {
        $dolu_saatler[$i] = ['bas'=>'', 'bit'=>''];
        foreach($gunler_map as $k=>$v) $dolu_dersler[$k][$i] = '';
    }
} else {
    // 1. Saatleri al (Pazartesi referans alınır)
    $i = 1;
    foreach($mevcut_veriler as $v) {
        if($v['gun_adi'] == 'Pazartesi') {
            if($i <= 8) {
                $bas = ($v['baslangic_saati'] == '00:00:00') ? '' : substr($v['baslangic_saati'], 0, 5);
                $bit = ($v['bitis_saati'] == '00:00:00') ? '' : substr($v['bitis_saati'], 0, 5);
                $dolu_saatler[$i] = ['bas'=>$bas, 'bit'=>$bit];
                $i++;
            }
        }
    }
    
    // 2. Dersleri al
    $pointers = [];
    foreach($gunler_map as $k=>$v) $pointers[$k] = 1;
    
    foreach($mevcut_veriler as $v) {
        $gun = $v['gun_adi'];
        $sira = $pointers[$gun];
        if($sira <= 8) {
            $dolu_dersler[$gun][$sira] = $v['ders_adi'];
            $pointers[$gun]++;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Düzenle</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="stil.css">
    
    <style>
        .genis-konteyner { max-width: 98%; padding: 20px; }
        
        /* Tablo Kapsayıcı */
        .tablo-kapsayici {
            overflow-x: auto;
            background: #fff;
            border-radius: 8px;
            border: 1px solid var(--border-color);
        }

        .duzenleme-tablosu {
            width: 100%;
            border-collapse: separate; 
            border-spacing: 0;
            min-width: 1000px;
        }

        /* 1. SATIR: SAATLER (Sticky Top) */
        .duzenleme-tablosu th {
            position: sticky; top: 0; z-index: 5;
            background: #f8fafc;
            color: var(--text-secondary);
            font-weight: 700;
            padding: 10px 5px;
            font-size: 0.8rem;
            text-transform: uppercase;
            border-bottom: 2px solid var(--border-color);
            border-right: 1px solid var(--border-color);
            text-align: center;
        }

        /* KÖŞE HÜCRESİ (Sol Üst) */
        .kose-hucre {
            position: sticky; left: 0; top: 0; z-index: 10 !important;
            background: #e2e8f0 !important;
            width: 120px;
            vertical-align: middle;
        }

        /* 1. SÜTUN: GÜNLER (Sticky Left) */
        .gun-hucre {
            position: sticky; left: 0; z-index: 4;
            background: #f1f5f9;
            width: 120px;
            padding: 0 10px;
            border-right: 2px solid var(--border-color);
            border-bottom: 1px solid var(--border-color);
            font-weight: 700;
            color: var(--text-primary);
            text-align: left;
            vertical-align: middle;
        }

        .duzenleme-tablosu td {
            padding: 0;
            border-bottom: 1px solid var(--border-color);
            border-right: 1px solid var(--border-color);
            vertical-align: middle;
        }

        /* Saat Giriş Alanları (Header İçinde) */
        .saat-wrapper {
            display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px;
        }
        .ders-baslik { display: block; margin-bottom: 2px; color: var(--accent-color); font-weight: 800; }
        .saat-input-grup { display: flex; gap: 2px; align-items: center; justify-content: center; }
        
        .input-saat-tek {
            width: 55px; font-size: 0.75rem; text-align: center;
            padding: 3px 0; border: 1px solid #cbd5e1; border-radius: 4px;
            color: var(--text-primary); background: #fff;
        }

        /* Ders Inputları */
        .tablo-input-text {
            width: 100%; height: 50px;
            border: none; border-radius: 0;
            background: transparent; margin: 0;
            text-align: center; font-size: 0.9rem; color: var(--text-primary);
        }
        .tablo-input-text:focus {
            background: #eef2ff;
            box-shadow: inset 0 0 0 2px var(--accent-color);
            outline: none;
        }
        .tablo-input-text:hover { background: #f8fafc; }

        .bilgi-mesaji { background: #10b981; color: white; padding: 10px; border-radius: 8px; text-align: center; margin-bottom: 15px; }
        .hata-mesaji { background: #ef4444; color: white; padding: 10px; border-radius: 8px; text-align: center; margin-bottom: 15px; }

        /* KAYDET BUTONU (HEADER İLE AYNI RENK) */
        .kaydet-alani { margin-top: 20px; text-align: center; padding-bottom: 20px; }
        .kaydet-btn {
            width: auto; padding: 12px 60px; font-size: 1.1rem;
            background: linear-gradient(135deg, #1e293b, #334155); 
            color: white; border:none; border-radius:8px; cursor:pointer; font-weight:700;
            letter-spacing: 1px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.2);
            transition: all 0.3s;
        }
        .kaydet-btn:hover {
            background: linear-gradient(135deg, #0f172a, #1e293b); 
            transform: translateY(-2px);
            box-shadow: 0 6px 12px rgba(0,0,0,0.3);
        }
    </style>
</head>
<body>
    <div class="konteyner genis-konteyner">
        <div class="kart">
            <div class="baslik-cubugu">
                <span><i class="fas fa-edit"></i> DERS PROGRAMI DÜZENLE</span>
                <a href="index.php" class="geri-btn"><i class="fas fa-arrow-left"></i> Vazgeç</a>
            </div>

            <div class="kart-icerik">
                <?php if($mesaj): ?> <div class="bilgi-mesaji"><i class="fas fa-check"></i> <?php echo $mesaj; ?></div> <?php endif; ?>
                <?php if($hata_mesaji): ?> <div class="hata-mesaji"><i class="fas fa-exclamation-triangle"></i> <?php echo $hata_mesaji; ?></div> <?php endif; ?>

                <form method="POST">
                    <div class="tablo-kapsayici">
                        <table class="duzenleme-tablosu">
                            <thead>
                                <tr>
                                    <th class="kose-hucre">GÜN / SAAT</th>
                                    
                                    <?php for($i=1; $i<=8; $i++): 
                                        $m_bas = isset($dolu_saatler[$i]['bas']) ? $dolu_saatler[$i]['bas'] : '';
                                        $m_bit = isset($dolu_saatler[$i]['bit']) ? $dolu_saatler[$i]['bit'] : '';
                                    ?>
                                        <th>
                                            <div class="saat-wrapper">
                                                <span class="ders-baslik"><?php echo $i; ?>. DERS</span>
                                                <div class="saat-input-grup">
                                                    <input type="time" name="saatler[<?php echo $i; ?>][bas]" 
                                                           value="<?php echo $m_bas; ?>" class="input-saat-tek">
                                                    <span>-</span>
                                                    <input type="time" name="saatler[<?php echo $i; ?>][bit]" 
                                                           value="<?php echo $m_bit; ?>" class="input-saat-tek">
                                                </div>
                                            </div>
                                        </th>
                                    <?php endfor; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($gunler_map as $db_key => $tr_ad): ?>
                                    <tr>
                                        <td class="gun-hucre"><?php echo mb_strtoupper($tr_ad, 'UTF-8'); ?></td>

                                        <?php for($i=1; $i<=8; $i++): 
                                            $val = isset($dolu_dersler[$db_key][$i]) ? $dolu_dersler[$db_key][$i] : '';
                                        ?>
                                            <td>
                                                <input type="text" 
                                                       name="dersler[<?php echo $db_key; ?>][<?php echo $i; ?>]" 
                                                       value="<?php echo $val; ?>" 
                                                       class="tablo-input-text">
                                            </td>
                                        <?php endfor; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="kaydet-alani">
                        <button type="submit" class="kaydet-btn"><i class="fas fa-save"></i> KAYDET</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>