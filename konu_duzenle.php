<?php
include 'baglanti.php';

// Güvenlik
if (!isset($_COOKIE['giris_izni'])) {
    header("Location: giris.php");
    exit;
}

$mesaj = "";

// --- İŞLEM 1: TAKVİM AYARLARINI KAYDETME ---
if (isset($_POST['kaydet_ayarlar'])) {
    // Önce tablo boş mu kontrol et, boşsa oluştur
    $kontrol = $db->query("SELECT count(*) FROM takvim_ayarlari")->fetchColumn();
    if($kontrol == 0) {
        $db->exec("INSERT INTO takvim_ayarlari (id) VALUES (1)");
    }

    $sql = "UPDATE takvim_ayarlari SET 
            d1_bas=?, d1_ara_bas=?, d1_ara_bit=?, d1_bit=?, 
            d2_bas=?, d2_ara_bas=?, d2_ara_bit=?, d2_bit=? 
            WHERE id=1";
    
    $stmt = $db->prepare($sql);
    $sonuc = $stmt->execute([
        $_POST['d1_bas'], $_POST['d1_ara_bas'], $_POST['d1_ara_bit'], $_POST['d1_bit'],
        $_POST['d2_bas'], $_POST['d2_ara_bas'], $_POST['d2_ara_bit'], $_POST['d2_bit']
    ]);

    if($sonuc) $mesaj = "✅ Takvim tarihleri güncellendi ve haftalar yeniden hesaplandı.";
}

// --- İŞLEM 2: HAFTALIK KONULARI KAYDETME ---
if (isset($_POST['kaydet_plan'])) {
    $db->exec("DELETE FROM haftalik_konular");
    $konular = $_POST['konular']; 
    $eklenen = 0;
    
    foreach ($konular as $hafta => $icerik) {
        $icerik = trim($icerik);
        if ($icerik !== "") {
            $stmt = $db->prepare("INSERT INTO haftalik_konular (hafta_no, konu) VALUES (?, ?)");
            $stmt->execute([$hafta, $icerik]);
            $eklenen++;
        }
    }
    $mesaj = "✅ Yıllık plan başarıyla kaydedildi!";
}

// --- VERİLERİ ÇEKME ---
// 1. Takvim Ayarlarını Çek
$takvim = $db->query("SELECT * FROM takvim_ayarlari WHERE id=1")->fetch(PDO::FETCH_ASSOC);

// Varsayılan değerler (Eğer veritabanı boşsa hata vermesin diye)
if(!$takvim) {
    $takvim = [
        'd1_bas' => date('Y-09-09'), 'd1_ara_bas' => date('Y-11-11'), 'd1_ara_bit' => date('Y-11-15'), 'd1_bit' => date('Y-01-17'),
        'd2_bas' => date('Y-02-03'), 'd2_ara_bas' => date('Y-03-31'), 'd2_ara_bit' => date('Y-04-04'), 'd2_bit' => date('Y-06-20')
    ];
    $uyari_modal_ac = true; // İlk girişte ayar penceresini otomatik aç
} else {
    $uyari_modal_ac = false;
}

// 2. Konuları Çek
$mevcut_konular = [];
$rows = $db->query("SELECT * FROM haftalik_konular");
while($row = $rows->fetch(PDO::FETCH_ASSOC)){
    $mevcut_konular[$row['hafta_no']] = $row['konu'];
}

// --- HAFTA HESAPLAMA MOTORU ---
function takvim_olustur($takvim) {
    $haftalar = [];
    $suanki_tarih = strtotime($takvim['d1_bas']);
    $bitis_tarihi = strtotime($takvim['d2_bit']);
    $hafta_sayaci = 1;
    $max_loop = 0;

    while ($suanki_tarih <= $bitis_tarihi && $max_loop < 60) {
        $max_loop++;
        $hafta_bitis = strtotime('+6 days', $suanki_tarih);
        $durum = 'ders'; $aciklama = '';

        if ($suanki_tarih >= strtotime($takvim['d1_ara_bas']) && $suanki_tarih <= strtotime($takvim['d1_ara_bit'])) {
            $durum = 'tatil'; $aciklama = '1. Dönem Ara Tatil';
        } elseif ($suanki_tarih > strtotime($takvim['d1_bit']) && $suanki_tarih < strtotime($takvim['d2_bas'])) {
            $durum = 'tatil'; $aciklama = 'Yarıyıl Tatili';
        } elseif ($suanki_tarih >= strtotime($takvim['d2_ara_bas']) && $suanki_tarih <= strtotime($takvim['d2_ara_bit'])) {
            $durum = 'tatil'; $aciklama = '2. Dönem Ara Tatil';
        }

        $haftalar[] = ['hafta_no'=>($durum=='ders')?$hafta_sayaci:null, 'baslangic'=>$suanki_tarih, 'bitis'=>$hafta_bitis, 'durum'=>$durum, 'aciklama'=>$aciklama];
        if ($durum == 'ders') $hafta_sayaci++;
        $suanki_tarih = strtotime('+1 week', $suanki_tarih);
    }
    return $haftalar;
}

$akademik_takvim = takvim_olustur($takvim);

// Tarih Formatlayıcı
function tr_tarih($ts) {
    $aylar = ['Jan'=>'Oca','Feb'=>'Şub','Mar'=>'Mart','Apr'=>'Nis','May'=>'May','Jun'=>'Haz','Jul'=>'Tem','Aug'=>'Ağu','Sep'=>'Eyl','Oct'=>'Ekim','Nov'=>'Kas','Dec'=>'Ara'];
    $str = date('d M', $ts);
    foreach($aylar as $en=>$tr) $str = str_replace($en, $tr, $str);
    return $str;
}
$bugun_ts = time();
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Yıllık Plan - aecakay.me</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="stil.css">
    <style>
        .genis-konteyner { max-width: 1200px; padding: 20px; }
        
        /* Grid Yapısı */
        .hafta-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 15px; padding: 10px;
        }
        
        /* Kartlar */
        .hafta-kutu { background: #fff; border: 1px solid var(--border-color); border-radius: 8px; padding: 12px; display: flex; flex-direction: column; gap: 8px; }
        .hafta-kutu.simdi { border: 2px solid var(--accent-color); background: #eef2ff; }
        .hafta-kutu.tatil { background: #fff7ed; border-color: #fdba74; align-items: center; justify-content: center; min-height: 80px; }
        
        .hafta-header { display: flex; justify-content: space-between; border-bottom: 1px solid #f1f5f9; padding-bottom: 5px; }
        .hafta-sayi { font-weight: 800; color: var(--text-primary); font-size: 0.95rem; }
        .hafta-tarih { font-size: 0.75rem; color: var(--text-secondary); font-weight: 600; }
        
        .konu-input { width: 100%; border: 1px solid #cbd5e1; border-radius: 4px; padding: 8px; font-size: 0.9rem; color: var(--text-primary); background: #fff; min-height: 60px; resize: vertical; box-sizing: border-box; }
        .konu-input:focus { outline: none; border-color: var(--accent-color); box-shadow: 0 0 0 2px rgba(99, 102, 241, 0.1); }
        
        .kaydet-btn { background: linear-gradient(135deg, #1e293b, #334155); color: #fff; border:none; padding: 15px 50px; border-radius: 8px; font-weight: 700; cursor: pointer; margin-top: 20px; font-size: 1.1rem; }
        .kaydet-btn:hover { transform: translateY(-2px); }
        
        .bilgi-mesaji { background: #10b981; color: white; padding: 10px; border-radius: 8px; text-align: center; margin-bottom: 15px; }

        /* --- MODAL (POPUP) STİLLERİ --- */
        .modal {
            display: none; position: fixed; z-index: 1000; left: 0; top: 0;
            width: 100%; height: 100%; overflow: auto;
            background-color: rgba(0,0,0,0.5); backdrop-filter: blur(3px);
        }
        .modal-icerik {
            background-color: #fff; margin: 5% auto; padding: 25px;
            border: 1px solid #888; width: 90%; max-width: 500px;
            border-radius: 12px; box-shadow: 0 5px 15px rgba(0,0,0,0.3);
            position: relative; animation: slideDown 0.3s ease-out;
        }
        @keyframes slideDown { from {top: -50px; opacity: 0;} to {top: 0; opacity: 1;} }
        
        .kapat-btn { position: absolute; top: 15px; right: 20px; font-size: 28px; font-weight: bold; color: #aaa; cursor: pointer; }
        .kapat-btn:hover { color: #000; }
        
        .modal-baslik { font-size: 1.2rem; font-weight: 800; color: #1e293b; margin-bottom: 20px; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px; }
        .form-grup { margin-bottom: 15px; }
        .form-etiket { display: block; font-size: 0.85rem; font-weight: 700; color: #475569; margin-bottom: 5px; }
        .tarih-input { width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box; }
        .bolum-etiket { background: #f1f5f9; padding: 5px 10px; border-radius: 4px; color: #6366f1; font-weight: 700; margin: 15px 0 10px 0; font-size: 0.9rem; }
        .modal-kaydet-btn { width: 100%; padding: 12px; background: #6366f1; color: white; border: none; border-radius: 6px; font-weight: 700; cursor: pointer; margin-top: 10px; }
        
        .ayarlar-btn { background: rgba(255,255,255,0.2); color: white; border: 1px solid rgba(255,255,255,0.4); padding: 5px 15px; border-radius: 6px; text-decoration: none; font-size: 0.9rem; cursor: pointer; margin-right: 10px; display: inline-flex; align-items: center; gap: 5px; }
        .ayarlar-btn:hover { background: rgba(255,255,255,0.3); }
    </style>
</head>
<body>

    <div class="konteyner genis-konteyner">
        <div class="kart">
            <div class="baslik-cubugu">
                <span><i class="fas fa-calendar-alt"></i> YILLIK PLANLAMA</span>
                <div style="display:flex; align-items:center;">
                    <button onclick="modalAc()" class="ayarlar-btn">
                        <i class="fas fa-cog"></i> Takvim Ayarları
                    </button>
                    <a href="index.php" class="geri-btn"><i class="fas fa-arrow-left"></i> Geri</a>
                </div>
            </div>

            <div class="kart-icerik">
                <?php if($mesaj): ?> <div class="bilgi-mesaji"><?php echo $mesaj; ?></div> <?php endif; ?>

                <form method="POST">
                    <input type="hidden" name="kaydet_plan" value="1">
                    <div class="hafta-grid">
                        <?php foreach($akademik_takvim as $hafta): 
                            $tarih_str = tr_tarih($hafta['baslangic']) . " - " . tr_tarih($hafta['bitis']);
                            $aktif_mi = ($bugun_ts >= $hafta['baslangic'] && $bugun_ts <= $hafta['bitis']) ? 'simdi' : '';
                        ?>
                            <?php if($hafta['durum'] == 'tatil'): ?>
                                <div class="hafta-kutu tatil <?php echo $aktif_mi; ?>">
                                    <i class="fas fa-umbrella-beach" style="color:#ea580c; font-size:1.5rem;"></i>
                                    <span style="color:#c2410c; font-weight:700; text-align:center;"><?php echo $hafta['aciklama']; ?></span>
                                    <span style="font-size:0.8rem; color:#9a3412;"><?php echo $tarih_str; ?></span>
                                </div>
                            
                            <?php else: 
                                $val = isset($mevcut_konular[$hafta['hafta_no']]) ? $mevcut_konular[$hafta['hafta_no']] : '';
                            ?>
                                <div class="hafta-kutu <?php echo $aktif_mi; ?>">
                                    <div class="hafta-header">
                                        <span class="hafta-sayi"><?php echo $hafta['hafta_no']; ?>. HAFTA</span>
                                        <span class="hafta-tarih"><?php echo $tarih_str; ?></span>
                                    </div>
                                    <textarea name="konular[<?php echo $hafta['hafta_no']; ?>]" class="konu-input" placeholder="Konu gir..."><?php echo htmlspecialchars($val); ?></textarea>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>

                    <div style="text-align:center;">
                        <button type="submit" class="kaydet-btn"><i class="fas fa-save"></i> KONULARI KAYDET</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div id="ayarModal" class="modal" <?php if($uyari_modal_ac) echo 'style="display:block;"'; ?>>
        <div class="modal-icerik">
            <span class="kapat-btn" onclick="modalKapat()">&times;</span>
            <div class="modal-baslik">📅 Akademik Takvim Ayarları</div>
            
            <form method="POST">
                <input type="hidden" name="kaydet_ayarlar" value="1">
                
                <div class="bolum-etiket">1. DÖNEM</div>
                <div class="form-grup">
                    <label class="form-etiket">Okul Açılış (İlk Ders)</label>
                    <input type="date" name="d1_bas" class="tarih-input" value="<?php echo $takvim['d1_bas']; ?>" required>
                </div>
                <div style="display:flex; gap:10px;">
                    <div class="form-grup" style="flex:1;">
                        <label class="form-etiket">1. Ara Tatil Başlangıç</label>
                        <input type="date" name="d1_ara_bas" class="tarih-input" value="<?php echo $takvim['d1_ara_bas']; ?>">
                    </div>
                    <div class="form-grup" style="flex:1;">
                        <label class="form-etiket">1. Ara Tatil Bitiş</label>
                        <input type="date" name="d1_ara_bit" class="tarih-input" value="<?php echo $takvim['d1_ara_bit']; ?>">
                    </div>
                </div>
                <div class="form-grup">
                    <label class="form-etiket">1. Dönem Bitiş (Karne)</label>
                    <input type="date" name="d1_bit" class="tarih-input" value="<?php echo $takvim['d1_bit']; ?>" required>
                </div>

                <div class="bolum-etiket">2. DÖNEM</div>
                <div class="form-grup">
                    <label class="form-etiket">2. Dönem Başlangıç</label>
                    <input type="date" name="d2_bas" class="tarih-input" value="<?php echo $takvim['d2_bas']; ?>" required>
                </div>
                <div style="display:flex; gap:10px;">
                    <div class="form-grup" style="flex:1;">
                        <label class="form-etiket">2. Ara Tatil Başlangıç</label>
                        <input type="date" name="d2_ara_bas" class="tarih-input" value="<?php echo $takvim['d2_ara_bas']; ?>">
                    </div>
                    <div class="form-grup" style="flex:1;">
                        <label class="form-etiket">2. Ara Tatil Bitiş</label>
                        <input type="date" name="d2_ara_bit" class="tarih-input" value="<?php echo $takvim['d2_ara_bit']; ?>">
                    </div>
                </div>
                <div class="form-grup">
                    <label class="form-etiket">Okul Kapanış (Yaz Tatili)</label>
                    <input type="date" name="d2_bit" class="tarih-input" value="<?php echo $takvim['d2_bit']; ?>" required>
                </div>

                <button type="submit" class="modal-kaydet-btn">TAKVİMİ GÜNCELLE</button>
            </form>
        </div>
    </div>

    <script>
        var modal = document.getElementById("ayarModal");
        function modalAc() { modal.style.display = "block"; }
        function modalKapat() { modal.style.display = "none"; }
        // Modal dışına tıklayınca kapat
        window.onclick = function(event) { if (event.target == modal) { modal.style.display = "none"; } }
    </script>

</body>
</html>