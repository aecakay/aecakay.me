<?php
include 'baglanti.php';
if(!session_id()) session_start();

// Güvenlik Kontrolü
if (!isset($_COOKIE['giris_izni'])) {
    header("Location: giris.php");
    exit;
}

date_default_timezone_set('Europe/Istanbul');

$duzenle_id = $_GET['duzenle'] ?? null;
$duzenle_veri = null;

// --- VERİ TABANI İŞLEMLERİ ---

if ($duzenle_id) {
    $sorgu = $db->prepare("SELECT * FROM kindle_yazilar WHERE id = ?");
    $sorgu->execute([$duzenle_id]);
    $duzenle_veri = $sorgu->fetch(PDO::FETCH_ASSOC);
}

if (isset($_POST['yazi_kaydet'])) {
    $baslik = htmlspecialchars($_POST['baslik']);
    $icerik = $_POST['icerik']; 
    $id = $_POST['guncelleme_id'] ?? null;

    if ($id) {
        $db->prepare("UPDATE kindle_yazilar SET baslik = ?, icerik = ? WHERE id = ?")->execute([$baslik, $icerik, $id]);
        header("Location: kindle_yonet.php"); exit;
    } else {
        // Yeni eklerken tarihi de otomatik şu anki zaman yapıyoruz (default timestamp yoksa diye)
        $db->prepare("INSERT INTO kindle_yazilar (baslik, icerik, tarih) VALUES (?, ?, NOW())")->execute([$baslik, $icerik]);
        header("Location: kindle_yonet.php"); exit;
    }
}

if (isset($_GET['sil'])) {
    $db->prepare("DELETE FROM kindle_yazilar WHERE id = ?")->execute([$_GET['sil']]);
    header("Location: kindle_yonet.php"); exit;
}

// Yazıları çekerken içeriği de alıyoruz ki kelime sayısını hesaplayalım
$yazilar = $db->query("SELECT * FROM kindle_yazilar ORDER BY tarih DESC")->fetchAll(PDO::FETCH_ASSOC);

// Okuma süresi hesaplama fonksiyonu (Türkçe karakter uyumlu)
function tahminiSure($metin) {
    // Ortalama 5 karakter 1 kelime sayılır, dakikada 230 kelime okuma hızı
    $kelime_sayisi = mb_strlen(strip_tags($metin), 'UTF-8') / 5;
    $dakika = ceil($kelime_sayisi / 230);
    return $dakika . " dk";
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kindle Yönetimi</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="stil.css?v=<?php echo time(); ?>">
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: sans-serif; }
        .yonet-konteyner { width: 700px; max-width: 95%; margin: 20px auto; padding: 0 10px; }
        .ust-buton-alani { display: flex; justify-content: center; gap: 15px; margin-bottom: 25px; }
        .editor-kart { background: white; padding: 20px; border-radius: 12px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); margin-bottom: 30px; }
        #editor { height: 315px; font-size: 1.15rem; }
        
        .liste-kart { background: white; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden; }
        .yazi-satir { display: flex; justify-content: space-between; align-items: center; padding: 15px 20px; border-bottom: 1px solid #f1f5f9; }
        .yazi-satir:hover { background: #f8fafc; }
        
        /* Liste Tasarımı Güncellemesi */
        .yazi-bilgi { display: flex; flex-direction: column; gap: 5px; flex: 1; overflow: hidden; }
        .yazi-baslik { font-weight: 600; color: #1e293b; font-size: 1.1rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        
        /* Yeni Eklenen Detay Alanı (Tarih ve Süre) */
        .yazi-detay { font-size: 0.85rem; color: #64748b; display: flex; align-items: center; gap: 15px; }
        .yazi-detay i { font-size: 0.8rem; margin-right: 4px; color: #94a3b8; }
        
        .islem-butonlari { display: flex; gap: 10px; margin-left: 15px; }
        .btn-simge { width: 36px; height: 36px; border-radius: 8px; text-decoration: none; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; transition: all 0.2s; }
        .btn-duzenle { color: #6366f1; background: #eef2ff; }
        .btn-duzenle:hover { background: #6366f1; color: white; }
        .btn-sil { color: #ef4444; background: #fef2f2; }
        .btn-sil:hover { background: #ef4444; color: white; }
        
        .ust-nav-btn { padding: 12px 25px; border-radius: 10px; text-decoration: none; font-weight: 700; font-size: 1rem; display: inline-flex; align-items: center; gap: 10px; }
        .btn-ana { background: white; color: #334155; border: 1px solid #e2e8f0; }
        .btn-kindle { background: #1e293b; color: white; }
        .kaydet-btn { background: #6366f1; color: white; border: none; padding: 15px; border-radius: 10px; font-weight: 700; cursor: pointer; width: 100%; margin-top: 15px; font-size: 1.1rem; }
    </style>
</head>
<body>

    <div class="yonet-konteyner">
        <div class="ust-buton-alani">
            <a href="index.php" class="ust-nav-btn btn-ana" title="Ana Sayfa'ya döner">
                <i class="fas fa-house"></i> Ana Sayfa
            </a>
            <a href="kindle.php" target="_blank" class="ust-nav-btn btn-kindle" title="Kindle Reader okuma sayfasını açar">
                <i class="fas fa-book-open-reader"></i> Reader
            </a>
        </div>

        <div class="editor-kart">
            <form method="POST" id="kindleForm" onsubmit="hazirla()">
                <input type="text" name="baslik" placeholder="Başlık" 
                       class="arama-input" style="margin-bottom:15px; width:100%; font-size: 1.2rem; padding: 12px;" 
                       value="<?php echo $duzenle_veri ? htmlspecialchars($duzenle_veri['baslik']) : ''; ?>" required>
                
                <div id="editor"><?php echo $duzenle_veri ? $duzenle_veri['icerik'] : ''; ?></div>
                
                <input type="hidden" name="icerik" id="icerik_input">
                <?php if($duzenle_veri): ?>
                    <input type="hidden" name="guncelleme_id" value="<?php echo $duzenle_veri['id']; ?>">
                <?php endif; ?>
                
                <button type="submit" name="yazi_kaydet" class="kaydet-btn" title="Yazıyı kütüphaneye kaydeder">
                    <i class="fas fa-save"></i> <?php echo $duzenle_veri ? 'Güncelle' : 'Kaydet'; ?>
                </button>
            </form>
        </div>

        <div class="liste-kart">
            <?php foreach($yazilar as $y): ?>
                <div class="yazi-satir">
                    <div class="yazi-bilgi">
                        <span class="yazi-baslik"><?php echo $y['baslik']; ?></span>
                        <div class="yazi-detay">
                            <span>
                                <i class="far fa-calendar-alt"></i> 
                                <?php echo date('d.m.Y', strtotime($y['tarih'])); ?>
                            </span>
                            <span>
                                <i class="far fa-clock"></i> 
                                <?php echo tahminiSure($y['icerik']); ?> okuma
                            </span>
                        </div>
                    </div>
                    
                    <div class="islem-butonlari">
                        <a href="?duzenle=<?php echo $y['id']; ?>" class="btn-simge btn-duzenle" title="Düzenle">
                            <i class="fas fa-pen-to-square"></i>
                        </a>
                        <a href="?sil=<?php echo $y['id']; ?>" class="btn-simge btn-sil" title="Sil" 
                           onclick="return confirm('Silmek istediğinize emin misiniz?')">
                            <i class="fas fa-trash-can"></i>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>
    <script>
        var quill = new Quill('#editor', {
            theme: 'snow',
            placeholder: '', 
            modules: {
                toolbar: [
                    ['bold', 'italic', 'underline'],
                    [{ 'header': [1, 2, false] }],
                    [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                    ['clean']
                ]
            }
        });

        function hazirla() {
            var icerik = document.querySelector('#icerik_input');
            icerik.value = quill.root.innerHTML;
        }
    </script>
</body>
</html>