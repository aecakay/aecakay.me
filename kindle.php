<?php
include 'baglanti.php';
if(!session_id()) session_start();

if (!isset($_COOKIE['giris_izni'])) {
    header("Location: giris.php");
    exit;
}

// --- EYLEMLER ---
if (isset($_GET['islem'])) {
    $islem_id = $_GET['id_islem'];
    if ($_GET['islem'] == 'sil') {
        $db->prepare("DELETE FROM kindle_yazilar WHERE id = ?")->execute([$islem_id]);
        header("Location: kindle.php"); exit;
    }
    if ($_GET['islem'] == 'arsivle') {
        $db->prepare("UPDATE kindle_yazilar SET durum = 1 WHERE id = ?")->execute([$islem_id]);
        header("Location: kindle.php"); exit;
    }
    if ($_GET['islem'] == 'aktif_et') {
        $db->prepare("UPDATE kindle_yazilar SET durum = 0 WHERE id = ?")->execute([$islem_id]);
        header("Location: kindle.php"); exit;
    }
}

$id = $_GET['id'] ?? null;
$view = $_GET['view'] ?? 'aktif'; 

if ($id) {
    $yazi = $db->prepare("SELECT * FROM kindle_yazilar WHERE id = ?");
    $yazi->execute([$id]);
    $veri = $yazi->fetch(PDO::FETCH_ASSOC);
} else {
    $durum_filtre = ($view == 'arsiv') ? 1 : 0;
    $yazilar = $db->prepare("SELECT id, baslik, icerik, tarih FROM kindle_yazilar WHERE durum = ? ORDER BY tarih DESC");
    $yazilar->execute([$durum_filtre]);
    $yazilar = $yazilar->fetchAll(PDO::FETCH_ASSOC);
}

// Okuma süresi hesaplama (Dakikada 230 kelime)
function okumaSuresi($metin) {
    $kelime_sayisi = mb_strlen(strip_tags($metin), 'UTF-8') / 5;
    $dakika = ceil($kelime_sayisi / 230); 
    return $dakika . " dk";
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Kindle Reader</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        html, body { height: 100%; margin: 0; padding: 0; background: white; color: black; font-family: "Georgia", serif; overflow: hidden; }
        body.dark-mode { background: black !important; color: white !important; }
        
        .tabs { display: flex; border-bottom: 2px solid black; background: white; height: 60px; }
        .tab-link { flex: 1; padding: 15px; text-align: center; text-decoration: none; color: black; font-weight: bold; font-size: 20px; border-right: 1px solid black; }
        .tab-link.active { background: black; color: white; }

        .liste-modu { padding: 0; overflow-y: auto; height: calc(100% - 60px); }
        .yazi-satir { display: flex; align-items: center; border-bottom: 1px solid black; background: white; padding: 10px 0; }
        
        /* Liste Link ve Detay Alanı */
        .liste-link { flex: 1; padding: 10px 20px; text-decoration: none; color: black; display: flex; flex-direction: column; gap: 4px; overflow: hidden; }
        .liste-baslik { font-weight: bold; font-size: 20px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        
        /* Tarih ve Süre Bilgisi (Küçük Font) */
        .liste-detay { font-size: 13px; color: #666; font-weight: normal; display: flex; gap: 12px; }
        body.dark-mode .liste-detay { color: #aaa; }

        .liste-butonlar { display: flex; gap: 10px; padding-right: 15px; align-items: center; }
        .btn-kucuk { padding: 8px 12px; border: 1px solid black; text-decoration: none; color: black; font-size: 14px; font-weight: bold; text-transform: uppercase; background: white; }
        .btn-sil.ready { background: #000 !important; color: #fff !important; }

        .reader-modu { flex: 1; padding: 25px 40px 0 40px; box-sizing: border-box; column-width: calc(100vw - 80px); column-gap: 80px; column-fill: auto; overflow-x: scroll; scroll-snap-type: x mandatory; height: calc(100vh - 65px); display: block; }
        .reader-modu h1 { font-size: 26px; margin: 0 0 15px 0; border-bottom: 2px solid black; padding-bottom: 5px; }
        .icerik { font-size: 16px; line-height: 1.6; text-align: justify; padding-bottom: 50px; }

        .footer-nav { position: fixed; bottom: 0; left: 0; width: 100%; height: 50px; background: white; border-top: 1px solid black; display: flex; align-items: center; justify-content: space-between; padding: 0 15px; z-index: 1001; }
        .nav-sol { display: flex; align-items: center; gap: 40px; } 
        .nav-sag { display: flex; align-items: center; gap: 15px; }
        .nav-orta { font-weight: bold; font-size: 14px; text-align: center; }
        
        .nav-btn { text-decoration: none; color: black; border: 1px solid black; padding: 4px 12px; font-weight: bold; font-size: 15px; background: white; display: flex; align-items: center; justify-content: center; height: 32px; min-width: 40px; }
        
        body.dark-mode .reader-modu, body.dark-mode .footer-nav, body.dark-mode .tabs, body.dark-mode .liste-modu, body.dark-mode .yazi-satir { background: black !important; color: white !important; }
        body.dark-mode .nav-btn, body.dark-mode .tab-link, body.dark-mode .btn-kucuk, body.dark-mode .liste-link, body.dark-mode .liste-baslik { color: white !important; border-color: white !important; background: black !important; }
    </style>
</head>
<body onclick="sayfaDegistir(event)">

<?php if ($id && $veri): ?>
    <div class="reader-modu" id="reader">
        <h1><?php echo $veri['baslik']; ?></h1>
        <div class="icerik" id="metin-alani"><?php echo $veri['icerik']; ?></div>
    </div>
    <div class="footer-nav">
        <div class="nav-sol">
            <a href="kindle.php" class="nav-btn">Menü</a>
            <button class="nav-btn" onclick="toggleDarkMode()"><i class="fas fa-moon"></i></button>
        </div>
        <div class="nav-orta">
            <div id="sayfa-bilgi">1 / 1</div>
            <div style="font-size: 10px;"><?php echo okumaSuresi($veri['icerik']); ?> kaldı</div>
        </div>
        <div class="nav-sag">
            <button class="nav-btn" onclick="punto(2)">A+</button>
            <button class="nav-btn" onclick="punto(-2)">A-</button>
        </div>
    </div>

<?php else: ?>
    <div class="tabs">
        <a href="?view=aktif" class="tab-link <?php echo ($view == 'aktif' ? 'active' : ''); ?>">Okuma Listesi</a>
        <a href="?view=arsiv" class="tab-link <?php echo ($view == 'arsiv' ? 'active' : ''); ?>">Arşiv</a>
    </div>
    <div class="liste-modu">
        <?php foreach($yazilar as $y): ?>
            <div class="yazi-satir">
                <a href="?id=<?php echo $y['id']; ?>" class="liste-link">
                    <span class="liste-baslik"><?php echo $y['baslik']; ?></span>
                    <div class="liste-detay">
                        <span><i class="far fa-calendar"></i> <?php echo date('d.m.Y', strtotime($y['tarih'])); ?></span>
                        <span><i class="far fa-clock"></i> <?php echo okumaSuresi($y['icerik']); ?></span>
                    </div>
                </a>
                <div class="liste-butonlar">
                    <a href="?id_islem=<?php echo $y['id']; ?>&islem=<?php echo ($view=='aktif'?'arsivle':'aktif_et'); ?>" class="btn-kucuk"><?php echo ($view=='aktif'?'Arşivle':'Geri'); ?></a>
                    <a href="javascript:void(0)" class="btn-kucuk btn-sil" onclick="hizliSil(this, '<?php echo $y['id']; ?>')">Sil</a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<script>
let fontBoyutu = 16;
const reader = document.getElementById('reader');
const sayfaBilgi = document.getElementById('sayfa-bilgi');

function hizliSil(btn, id) {
    if (btn.classList.contains('ready')) {
        window.location.href = `kindle.php?id_islem=${id}&islem=sil`;
    } else {
        btn.classList.add('ready');
        btn.innerText = "SİL?";
        setTimeout(() => { btn.classList.remove('ready'); btn.innerText = "Sil"; }, 3000);
    }
}

function toggleDarkMode() {
    const isDark = document.body.classList.toggle('dark-mode');
    localStorage.setItem('kindle_dark_mode', isDark ? 'enabled' : 'disabled');
}

function ayariYukle() {
    if (localStorage.getItem('kindle_dark_mode') === 'enabled') document.body.classList.add('dark-mode');
    if(reader) {
        reader.scrollLeft = 0;
        setTimeout(sayfaGuncelle, 150);
    }
}

function sayfaGuncelle() {
    if(!reader) return;
    const scrollX = reader.scrollLeft;
    const width = window.innerWidth;
    const current = Math.round(scrollX / width) + 1;
    const total = Math.ceil(reader.scrollWidth / width);
    sayfaBilgi.innerText = current + " / " + (total || 1);
}

function sayfaDegistir(e) {
    if (!reader || e.target.closest('.footer-nav') || e.target.closest('.liste-butonlar') || e.target.closest('.tabs')) return; 
    const width = window.innerWidth;
    const x = e.clientX;
    const maxScroll = reader.scrollWidth - width;
    let newPos = reader.scrollLeft;
    if (x > width * 0.3) { newPos = (Math.floor(newPos / width) + 1) * width; } 
    else { newPos = (Math.ceil(newPos / width) - 1) * width; }
    if (newPos > maxScroll) newPos = Math.floor(maxScroll / width) * width;
    if (newPos < 0) newPos = 0;
    reader.scrollTo({ left: newPos, behavior: 'instant' });
    setTimeout(sayfaGuncelle, 100);
}

function punto(artis) {
    fontBoyutu += artis;
    document.getElementById('metin-alani').style.fontSize = fontBoyutu + "px";
    setTimeout(sayfaGuncelle, 250);
}

window.onload = ayariYukle;
if(reader) reader.onscroll = sayfaGuncelle;
</script>
</body>
</html>