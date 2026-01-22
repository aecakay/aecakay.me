<?php
include 'baglanti.php';
// AI önbelleği için session başlatıyoruz
if(!session_id()) session_start(); 

// Güvenlik
if (!isset($_COOKIE['giris_izni'])) {
    header("Location: giris.php");
    exit;
}

date_default_timezone_set('Europe/Istanbul');

// --- YENİ: KELİME YÖNETİM İŞLEMLERİ (POST) ---
if (isset($_POST['g_kelime_ekle']) && !empty($_POST['g_yeni_kelime'])) {
    $db->prepare("INSERT INTO kelimeler (kelime) VALUES (?)")->execute([htmlspecialchars($_POST['g_yeni_kelime'])]);
    header("Location: index.php"); exit;
}
if (isset($_POST['g_kelime_sil'])) {
    $db->prepare("DELETE FROM kelimeler WHERE id = ?")->execute([$_POST['g_kelime_id']]);
    header("Location: index.php"); exit;
}

// --- VERİLERİ ÇEK ---
$takvim = $db->query("SELECT * FROM takvim_ayarlari WHERE id=1")->fetch(PDO::FETCH_ASSOC);
$hava_ayar = $db->query("SELECT * FROM hava_ayarlari WHERE id=1")->fetch(PDO::FETCH_ASSOC);
if(!$hava_ayar) { $hava_ayar = ['sehir_adi' => 'Keçiören', 'lat' => '39.97', 'lon' => '32.86']; }

$bugun_ts = time(); 
$suanki_durum = "okul_yok"; 
$aktif_hafta_no = 0;
$tatil_mesaji = "";

// TAKVİM HESAPLAMA (Pazar Günü Sınırı Düzeltilmiş Hali)
if (empty($takvim['d1_bas'])) {
    $suanki_durum = "ayar_yok";
} else {
    $temp_ts = strtotime($takvim['d1_bas']);
    $bitis_ts = strtotime($takvim['d2_bit']);
    $hafta_sayaci = 1;

    if ($bugun_ts < $temp_ts) {
        $suanki_durum = "okul_yok"; $tatil_mesaji = "Okullar henüz açılmadı.";
    } elseif ($bugun_ts > $bitis_ts) {
        $suanki_durum = "okul_yok"; $tatil_mesaji = "Yaz tatili başladı!";
    } else {
        while ($temp_ts <= $bitis_ts) {
            // Hafta sonunu Pazar 23:59:59 yapıyoruz (+7 gün - 1 saniye)
            $hafta_sonu = strtotime('+7 days', $temp_ts) - 1; 
            if ($bugun_ts >= $temp_ts && $bugun_ts <= $hafta_sonu) {
                if ($bugun_ts >= strtotime($takvim['d1_ara_bas']) && $bugun_ts <= strtotime($takvim['d1_ara_bit'])) $suanki_durum = "tatil";
                elseif ($bugun_ts > strtotime($takvim['d1_bit']) && $bugun_ts < strtotime($takvim['d2_bas'])) $suanki_durum = "tatil";
                elseif ($bugun_ts >= strtotime($takvim['d2_ara_bas']) && $bugun_ts <= strtotime($takvim['d2_ara_bit'])) $suanki_durum = "tatil";
                else { $suanki_durum = "ders"; $aktif_hafta_no = $hafta_sayaci; }
                break;
            }
            $bu_hafta_tatil_mi = false;
            if ($temp_ts >= strtotime($takvim['d1_ara_bas']) && $temp_ts <= strtotime($takvim['d1_ara_bit'])) $bu_hafta_tatil_mi = true;
            if ($temp_ts > strtotime($takvim['d1_bit']) && $temp_ts < strtotime($takvim['d2_bas'])) $bu_hafta_tatil_mi = true;
            if ($temp_ts >= strtotime($takvim['d2_ara_bas']) && $temp_ts <= strtotime($takvim['d2_ara_bit'])) $bu_hafta_tatil_mi = true;
            if (!$bu_hafta_tatil_mi) $hafta_sayaci++;
            $temp_ts = strtotime('+1 week', $temp_ts);
        }
    }
}
if ($suanki_durum == 'tatil') $tatil_mesaji = "İyi Tatiller!"; 

// KONU ÇEK
if ($suanki_durum == 'ayar_yok') $haftanin_konusu_html = "<a href='konu_duzenle.php'>Ayarlar Eksik</a>";
elseif ($suanki_durum == 'tatil' || $suanki_durum == 'okul_yok') $haftanin_konusu_html = "<span>$tatil_mesaji</span>";
else {
    $konu_sorgu = $db->prepare("SELECT konu FROM haftalik_konular WHERE hafta_no = ?");
    $konu_sorgu->execute([$aktif_hafta_no]);
    $haftanin_konusu = $konu_sorgu->fetchColumn();
    $haftanin_konusu_html = (!$haftanin_konusu) ? "<span>Veri yok.</span>" : nl2br(htmlspecialchars($haftanin_konusu));
}

// DERS PROGRAMI & SAYAÇ
$gunler_db = ['Pazar', 'Pazartesi', 'Sali', 'Carsamba', 'Persembe', 'Cuma', 'Cumartesi'];
$gunler_tr = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];
$bugun_index = date('w'); $su_an_saat = date('H:i:s');
$gosterilen_dersler = []; $gosterilen_gun_adi = ""; $gun_farki = 0;

for ($i = 0; $i < 7; $i++) {
    $kontrol_index = ($bugun_index + $i) % 7; $db_gun_adi = $gunler_db[$kontrol_index];
    $sql = "SELECT * FROM ders_programi WHERE gun_adi = :gun AND ders_adi != '' ";
    if ($i === 0) { $sql .= "AND bitis_saati > :suan "; }
    $sql .= "ORDER BY baslangic_saati ASC";
    $stmt = $db->prepare($sql); $params = ['gun' => $db_gun_adi];
    if ($i === 0) $params['suan'] = $su_an_saat;
    $stmt->execute($params); $sonuclar = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($sonuclar)) { $gosterilen_dersler = $sonuclar; $gosterilen_gun_adi = $gunler_tr[$kontrol_index]; $gun_farki = $i; break; }
}
$baslik_metni = "Ders Programı";
$sayac_html = ""; $js_hedef_zaman = ""; 
if (!empty($gosterilen_dersler)) {
    if ($gun_farki === 0) {
        $su_an_ts = strtotime($su_an_saat);
        foreach ($gosterilen_dersler as $ders) {
            $bas_ts = strtotime($ders['baslangic_saati']); $bit_ts = strtotime($ders['bitis_saati']);
            if ($su_an_ts >= $bas_ts && $su_an_ts < $bit_ts) {
                $js_hedef_zaman = date('Y-m-d') . ' ' . $ders['bitis_saati'];
                $sayac_html = "<div style='text-align:center; padding:15px;'><div style='font-size:0.95rem; color:#64748b; font-weight:700; letter-spacing:1px; margin-bottom:5px; text-transform:uppercase;'>DERSİN BİTİMİNE</div><div id='js-sayac' style='font-size:3.5rem; line-height:1; font-weight:800; color:#1e293b;'>Hesaplanıyor...</div></div>"; break;
            } elseif ($su_an_ts < $bas_ts) {
                $js_hedef_zaman = date('Y-m-d') . ' ' . $ders['baslangic_saati'];
                $sayac_html = "<div style='text-align:center; padding:15px;'><div style='font-size:0.95rem; color:#64748b; font-weight:700; letter-spacing:1px; margin-bottom:5px; text-transform:uppercase;'>DERSE KALAN SÜRE</div><div id='js-sayac' style='font-size:3.5rem; line-height:1; font-weight:800; color:#1e293b;'>Hesaplanıyor...</div></div>"; break;
            }
        }
    } else {
        $ilk = $gosterilen_dersler[0];
        $js_hedef_zaman = date('Y-m-d', strtotime("+$gun_farki days")) . ' ' . $ilk['baslangic_saati'];
        $sayac_html = "<div style='text-align:center; padding:15px;'><div style='font-size:0.95rem; color:#64748b; font-weight:700; letter-spacing:1px; margin-bottom:5px; text-transform:uppercase;'>DERSE KALAN SÜRE</div><div id='js-sayac' style='font-size:3.5rem; line-height:1; font-weight:800; color:#1e293b;'>Hesaplanıyor...</div></div>";
    }
}

// --- YENİ: GEMINI 2.5 FLASH LITE AI MANTIĞI ---
$g_rastgele_sorgu = $db->query("SELECT * FROM kelimeler ORDER BY RAND() LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$g_ai_cevabi = "Henüz kelime eklenmedi.";
if ($g_rastgele_sorgu) {
    $g_aktif_kelime = $g_rastgele_sorgu['kelime'];
    if (!isset($_SESSION['g_ai_cache_'.$g_aktif_kelime])) {
        $g_api_key = "AIzaSyAjmgJntvUAdMcXuYn26k2vnO4T0IRfuO8";
        $g_url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-lite:generateContent?key=" . $g_api_key;
        $g_body = json_encode(["contents" => [["parts" => [["text" => "'$g_aktif_kelime' kelimesinin Türkçe anlamını ve bir örnek cümleyi çok kısa açıkla."]]]]]);
        
        $g_ch = curl_init($g_url);
        curl_setopt($g_ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($g_ch, CURLOPT_POSTFIELDS, $g_body);
        curl_setopt($g_ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($g_ch, CURLOPT_SSL_VERIFYPEER, false); 
        curl_setopt($g_ch, CURLOPT_TIMEOUT, 15);
        $g_res_raw = curl_exec($g_ch);
        $g_res_data = json_decode($g_res_raw, true);
        curl_close($g_ch);
        
        $g_ai_cevabi = $g_res_data['candidates'][0]['content']['parts'][0]['text'] ?? "Anlam alınamadı.";
        $_SESSION['g_ai_cache_'.$g_aktif_kelime] = $g_ai_cevabi;
    } else { $g_ai_cevabi = $_SESSION['g_ai_cache_'.$g_aktif_kelime]; }
}
$g_tum_kelimeler = $db->query("SELECT * FROM kelimeler ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="stil.css?v=<?php echo time(); ?>">
    <style>
        /* YENİ MENÜ KARTI STİLLERİ */
        .menu-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            padding: 15px;
        }
        .menu-item {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 15px 5px;
            text-align: center;
            text-decoration: none;
            color: #334155;
            transition: all 0.2s;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
        }
        .menu-item:hover {
            background: #eef2ff;
            border-color: #6366f1;
            transform: translateY(-2px);
        }
        .menu-item i { font-size: 1.5rem; color: #6366f1; }
        .menu-item span { font-size: 0.9rem; font-weight: 700; }
        
        /* Modal ve Konular için stiller */
        .modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.6); backdrop-filter: blur(4px); }
        .modal-icerik { background-color: #fff; margin: 10% auto; padding: 25px; border-radius: 12px; width: 90%; max-width: 400px; position: relative; animation: slideDown 0.3s ease-out; }
        @keyframes slideDown { from {opacity: 0; transform: translateY(-20px);} to {opacity: 1; transform: translateY(0);} }
        .kapat-btn { position: absolute; top: 15px; right: 20px; font-size: 24px; color: #94a3b8; cursor: pointer; }
        .arama-input { width: 100%; padding: 12px; border: 2px solid #e2e8f0; border-radius: 8px; font-size: 1rem; box-sizing: border-box; }
        .arama-btn { padding: 12px 15px; background: #3b82f6; color: white; border: none; border-radius: 8px; cursor: pointer; margin-left: 5px; }
        .sonuc-listesi { list-style: none; padding: 0; margin-top: 10px; max-height: 200px; overflow-y: auto; border: 1px solid #f1f5f9; display: none; }
        .sonuc-listesi li { padding: 10px; border-bottom: 1px solid #f1f5f9; cursor: pointer; }
        .sonuc-listesi li:hover { background: #f8fafc; }
        
        .konu-konteyner { display: flex; align-items: center; justify-content: center; gap: 15px; padding: 25px 15px; text-align: center; flex-wrap: wrap; }
        .hafta-etiketi { background: #6366f1; color: white; padding: 6px 14px; border-radius: 20px; font-weight: 700; font-size: 0.85rem; white-space: nowrap; }
        .tatil-etiketi { background: #ea580c; color: white; padding: 6px 14px; border-radius: 20px; font-weight: 700; font-size: 0.85rem; }
        .konu-metni { font-size: 1.1rem; font-weight: 600; color: #334155; line-height: 1.4; }
    </style>
</head>
<body>
    <div class="konteyner" style="margin-top: 20px;">
        <div class="kart-izgara">
            
            <div class="kart">
                <div class="hava-ust-panel">
                    <div class="sol-kisim">
                        <span class="sehir-adi"><i class="fas fa-location-dot"></i> <?php echo htmlspecialchars($hava_ayar['sehir_adi']); ?></span>
                        <a href="#" onclick="konumModalAc()" style="color:white; opacity:0.7; margin-left:8px;"><i class="fas fa-cog"></i></a>
                        <div class="anlik-bilgi"><span id="anlik-ikon-span" style="font-size: 1.5rem;"></span><span id="anlik-derece-span" style="font-size: 1.2rem; font-weight:bold;">--°</span></div>
                    </div>
                    <div class="sag-kisim"><select class="ozel-select" onchange="havaModuDegistir(this.value)"><option value="saatlik">Saatlik</option><option value="haftalik">Haftalık</option></select></div>
                </div>
                <div class="kart-icerik"><div id="hava-liste-konteyner"><p style="text-align:center; color: #64748b;">Yükleniyor...</p></div></div>
            </div>

            <div class="kart">
                <div class="kart-baslik-alani"><h2><?php echo $baslik_metni; ?></h2><a href="ders_duzenle.php" style="text-decoration:none; font-size:1.1rem; color:white; opacity:0.8;"><i class="fas fa-gear"></i></a></div>
                <div class="kart-icerik">
                    <?php if($sayac_html): ?><div class="sayac" style="padding: 10px; background: transparent; border: none; margin-bottom: 0;"><?php echo $sayac_html; ?></div><?php endif; ?>
                    <?php if (!empty($gosterilen_dersler)): ?>
                        <ul style="border-top: 1px solid #e2e8f0; padding-top: 10px;">
                            <?php foreach($gosterilen_dersler as $ders): 
                                $vurgu = ($gun_farki===0 && strtotime($su_an_saat)>=strtotime($ders['baslangic_saati']) && strtotime($su_an_saat)<strtotime($ders['bitis_saati'])) ? "border-left: 5px solid #1e293b; background: #f8fafc; padding-left:15px;" : ""; ?>
                                <li style="<?php echo $vurgu; ?>"><span style="font-weight:700; font-size:1.1rem; color: #334155;"><?php echo $ders['ders_adi']; ?></span><span style="font-size: 0.9em; color: #64748b; font-weight:600;"><?php echo substr($ders['baslangic_saati'],0,5)." - ".substr($ders['bitis_saati'],0,5); ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?><div style="text-align:center; padding: 20px; color:#64748b;">Ders programı boş.</div><?php endif; ?>
                </div>
            </div>

            <div class="kart">
                <div class="kart-baslik-alani">
                    <h2><i class="fas fa-user-astronaut"></i> Kişisel Takip</h2>
                </div>
                <div class="menu-grid">
                    <a href="gunluk.php" class="menu-item">
                        <i class="fas fa-book-open"></i>
                        <span>Günlük</span>
                    </a>
                    <a href="aktiviteler.php" class="menu-item">
                        <i class="fas fa-person-running"></i>
                        <span>Aktiviteler</span>
                    </a>
                    <a href="okuduklarim.php" class="menu-item">
                        <i class="fas fa-book-bookmark"></i>
                        <span>Okumalar</span>
                    </a>
                </div>
            </div>

            <div class="kart">
                <div class="kart-baslik-alani">
                    <h2><i class="fas fa-language"></i> Günün Kelimesi</h2>
                    <a href="#" onclick="g_kelimeModalAc()" style="color:white; opacity:0.8;"><i class="fas fa-cog"></i></a>
                </div>
                <div class="kart-icerik" style="padding: 20px;">
                    <?php if($g_rastgele_sorgu): ?>
                        <div style="text-align:center; margin-bottom:10px;"><span style="font-size:1.5rem; font-weight:800; color:#6366f1; text-transform:uppercase;"><?php echo $g_aktif_kelime; ?></span></div>
                        <div style="background:#f1f5f9; padding:15px; border-radius:10px; font-size:0.9rem; line-height:1.4; color:#334155; border-left:4px solid #6366f1;"><?php echo nl2br($g_ai_cevabi); ?></div>
                    <?php else: ?><div style="text-align:center; color:#64748b;">Henüz kelime eklenmedi.</div><?php endif; ?>
                </div>
            </div>
            
            <div class="kart">
                <div class="kart-baslik-alani"><h2><i class="fas fa-bullseye"></i> Haftanın Konusu</h2><a href="konu_duzenle.php" style="text-decoration:none; font-size:1rem; color:white; opacity:0.8;"><i class="fas fa-edit"></i></a></div>
                <div class="kart-icerik">
                    <div class="konu-konteyner" style="<?php echo ($suanki_durum=='tatil')?'border-left-color:#ea580c; background:#fff7ed;':''; ?>">
                        <?php if($suanki_durum == 'tatil'): ?><span class="tatil-etiketi">TATİL</span>
                        <?php elseif($suanki_durum == 'ders' && $aktif_hafta_no > 0): ?><span class="hafta-etiketi"><?php echo $aktif_hafta_no; ?>. HAFTA</span><?php endif; ?>
                        <div class="konu-metni"><?php echo $haftanin_konusu_html; ?></div>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <div id="konumModal" class="modal"><div class="modal-icerik"><span class="kapat-btn" onclick="konumModalKapat()">&times;</span><h3 style="margin-top:0; color:#334155;">Şehir Ara</h3><div style="display:flex; gap:5px;"><input type="text" id="sehirInput" class="arama-input" placeholder="Şehir adı..."><button onclick="sehirAra()" class="arama-btn"><i class="fas fa-search"></i></button></div><ul id="sonucListesi" class="sonuc-listesi"></ul><form method="POST" id="konumForm" style="display:none;"><input type="hidden" name="kaydet_konum" value="1"><input type="hidden" name="sehir_adi" id="formSehir"><input type="hidden" name="lat" id="formLat"><input type="hidden" name="lon" id="formLon"></form></div></div>

    <div id="g_kelimeModal" class="modal"><div class="modal-icerik"><span class="kapat-btn" onclick="g_kelimeModalKapat()">&times;</span><h3>Kelime Haznem</h3><form method="POST" style="display:flex; gap:5px; margin-bottom:15px;"><input type="text" name="g_yeni_kelime" class="arama-input" placeholder="Yeni kelime..." required><button type="submit" name="g_kelime_ekle" class="arama-btn">Ekle</button></form><div style="max-height:250px; overflow-y:auto;"><ul style="list-style:none; padding:0;"><?php foreach($g_tum_kelimeler as $k): ?><li style="display:flex; justify-content:space-between; padding:10px; border-bottom:1px solid #f1f5f9;"><span><?php echo $k['kelime']; ?></span><form method="POST" style="margin:0;"><input type="hidden" name="g_kelime_id" value="<?php echo $k['id']; ?>"><button type="submit" name="g_kelime_sil" style="background:none; border:none; color:#ef4444; cursor:pointer;"><i class="fas fa-trash"></i></button></form></li><?php endforeach; ?></ul></div></div></div>

    <script>
        const lat=<?php echo $hava_ayar['lat']; ?>, lon=<?php echo $hava_ayar['lon']; ?>;
        const url=`https://api.open-meteo.com/v1/forecast?latitude=${lat}&longitude=${lon}&current_weather=true&hourly=temperature_2m,weathercode&daily=temperature_2m_max,temperature_2m_min,weathercode&timezone=auto`;
        function havaDurumuIkonu(k){if(k==0)return'☀️';if(k>=1&&k<=3)return'☁️';if(k>=45&&k<=48)return'🌫️';if(k>=51&&k<=67)return'🌧️';if(k>=71&&k<=77)return'🌨️';if(k>=95)return'⛈️';return'🌤️';}
        function gunIsmiBul(t){const g=['Pazar','Pazartesi','Salı','Çarşamba','Perşembe','Cuma','Cumartesi'];return g[new Date(t).getDay()];}
        fetch(url).then(r=>r.json()).then(d=>{
            document.getElementById('anlik-ikon-span').innerHTML=havaDurumuIkonu(d.current_weather.weathercode);
            document.getElementById('anlik-derece-span').innerHTML=d.current_weather.temperature+"°C";
            let idx=d.hourly.time.findIndex(t=>t.startsWith(new Date().toISOString().slice(0,13))); if(idx===-1)idx=0;
            let sHtml='<div id="panel-saatlik" class="yatay-scroll-alani">';
            for(let i=idx;i<idx+12;i++){if(d.hourly.time[i]){sHtml+=`<div class="saat-kutusu"><span class="zaman">${new Date(d.hourly.time[i]).getHours().toString().padStart(2,'0')}:00</span><span class="ikon">${havaDurumuIkonu(d.hourly.weathercode[i])}</span><span class="derece">${d.hourly.temperature_2m[i]}°</span></div>`;}} sHtml+='</div>';
            let hHtml='<div id="panel-haftalik" class="yatay-scroll-alani gizle">';
            for(let i=0;i<7;i++){hHtml+=`<div class="saat-kutusu"><span class="zaman">${gunIsmiBul(d.daily.time[i])}</span><span class="ikon">${havaDurumuIkonu(d.daily.weathercode[i])}</span><span class="derece">${Math.round(d.daily.temperature_2m_max[i])}°</span></div>`;} hHtml+='</div>';
            document.getElementById("hava-liste-konteyner").innerHTML=sHtml+hHtml;
        });
        function havaModuDegistir(m){const s=document.getElementById('panel-saatlik'),h=document.getElementById('panel-haftalik');if(m==='saatlik'){s?.classList.remove('gizle');h?.classList.add('gizle');}else{s?.classList.add('gizle');h?.classList.remove('gizle');}}
        const hedef="<?php echo $js_hedef_zaman; ?>", el=document.getElementById('js-sayac');
        if(hedef&&el){ function say(){const f=new Date(hedef.replace(/-/g,"/")).getTime()-new Date().getTime(); if(f<0){el.innerHTML="00:00:00";return;} el.innerHTML = `${Math.floor(f/86400000)>0?Math.floor(f/86400000)+'g ':''}${Math.floor((f%86400000)/3600000).toString().padStart(2,'0')}:${Math.floor((f%3600000)/60000).toString().padStart(2,'0')}:${Math.floor((f%60000)/1000).toString().padStart(2,'0')}`; requestAnimationFrame(say); } say(); }
        const kModal=document.getElementById("konumModal"); function konumModalAc(){kModal.style.display="block";document.getElementById("sehirInput").focus();} function konumModalKapat(){kModal.style.display="none";} 
        function sehirAra(){const inp=document.getElementById("sehirInput").value; if(inp.length<2)return; const lst=document.getElementById("sonucListesi"); lst.style.display="block"; lst.innerHTML="<li style='color:#666;'>Aranıyor...</li>"; fetch(`https://geocoding-api.open-meteo.com/v1/search?name=${inp}&count=5&language=tr&format=json`).then(r=>r.json()).then(d=>{lst.innerHTML="";if(!d.results){lst.innerHTML="<li>Sonuç yok.</li>";return;}d.results.forEach(c=>{const li=document.createElement("li");li.innerHTML=`<b>${c.name}</b> <span style='font-size:0.8em;color:#666;'>(${c.country||''})</span>`;li.onclick=function(){document.getElementById("formSehir").value=c.name;document.getElementById("formLat").value=c.latitude;document.getElementById("formLon").value=c.longitude;document.getElementById("konumForm").submit();};lst.appendChild(li);});});} document.getElementById("sehirInput").addEventListener("keypress",function(e){if(e.key==="Enter")sehirAra();});

        // YENİ MODAL JS
        const gKelModal=document.getElementById("g_kelimeModal");
        function g_kelimeModalAc(){gKelModal.style.display="block";}
        function g_kelimeModalKapat(){g_kelimeModal.style.display="none";}
        window.onclick=function(e){
            if(e.target==kModal)kModal.style.display="none";
            if(e.target==gKelModal)gKelModal.style.display="none";
        }
    </script>
</body>
</html>