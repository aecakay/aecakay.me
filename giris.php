<?php
include 'baglanti.php';

if (isset($_COOKIE['giris_izni'])) {
    header("Location: index.php");
    exit;
}

$hata = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $girilen_sifre = $_POST['sifre'];
    $sorgu = $db->prepare("SELECT * FROM yonetici LIMIT 1");
    $sorgu->execute();
    $yonetici = $sorgu->fetch(PDO::FETCH_ASSOC);

    if ($yonetici && $girilen_sifre == $yonetici['sifre']) {
        setcookie("giris_izni", "aktif", time() + (30 * 24 * 3600), "/");
        header("Location: index.php");
        exit;
    } else {
        $hata = "Hatalı şifre!";
    }
}
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Giriş - aecakay.me</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="stil.css">
</head>
<body>
    <div class="konteyner">
        <div class="giris-kutusu">
            <h2><i class="fas fa-lock"></i> GÜVENLİ GİRİŞ</h2>
            <div class="giris-form-body">
                <form method="POST">
                    <input type="password" name="sifre" placeholder="Yönetici şifresi" required>
                    <br>
                    <button type="submit">GİRİŞ YAP</button>
                </form>
                <?php if($hata): ?>
                    <p style="color: #ef4444; margin-top:15px; font-weight:bold; font-size:0.9rem;">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $hata; ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>