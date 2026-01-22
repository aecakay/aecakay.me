<?php
// Scriptin zaman aşımına uğramasını engelle (Büyük dosyalar için)
set_time_limit(0);
ini_set('memory_limit', '1024M'); // Hafıza limitini artır

session_start();
// if (!isset($_SESSION['admin_logged_in'])) { die("Erişim Engellendi"); }

// --- AYARLAR ---
$dbHost = 'localhost';
$dbName = 'veritabanim';
$dbUser = 'veritabanimadmin';
$dbPass = '+00Abd00+';

// Yedeklenecek Ana Dizin (Scriptin bir üst dizini kök dizin ise)
// Eğer script kök dizindeyse __DIR__ kullanın.
$rootPath = realpath(__DIR__); 

$backupDir = __DIR__ . '/backups/';
if (!file_exists($backupDir)) {
    mkdir($backupDir, 0755, true);
    file_put_contents($backupDir . '.htaccess', 'Deny from all');
}

$message = "";
$msgType = "";

// --- YARDIMCI FONKSİYONLAR ---

function getTurkishDateFileName() {
    $months = [
        'January' => 'ocak', 'February' => 'subat', 'March' => 'mart',
        'April' => 'nisan', 'May' => 'mayis', 'June' => 'haziran',
        'July' => 'temmuz', 'August' => 'agustos', 'September' => 'eylul',
        'October' => 'ekim', 'November' => 'kasim', 'December' => 'aralik'
    ];
    $monthName = $months[date('F')];
    return date('d') . '_' . $monthName . '_' . date('Y');
}

// Klasörleri Zip'e Ekleme Fonksiyonu
function zipFolder($folder, $zipFile, $exclusiveDir) {
    $rootPath = realpath($folder);
    $zip = new ZipArchive();
    
    // Zip'i aç (Varsa üzerine ekle, yoksa yarat)
    if ($zip->open($zipFile, ZipArchive::CREATE) !== TRUE) {
        return false;
    }

    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($rootPath, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );

    foreach ($files as $name => $file) {
        $filePath = $file->getRealPath();
        
        // ÖNEMLİ: Yedekler klasörünü yedekleme (Sonsuz döngüden kaçın)
        if (strpos($filePath, realpath($exclusiveDir)) !== false) {
            continue;
        }

        // Dosyanın zip içindeki yolu
        $relativePath = substr($filePath, strlen($rootPath) + 1);

        if (!$file->isDir()) {
            $zip->addFile($filePath, $relativePath);
        }
    }
    return $zip->close();
}

// --- İŞLEMLER ---

// 1. YEDEKLEME
if (isset($_POST['action']) && $_POST['action'] == 'backup') {
    $fileNameBase = getTurkishDateFileName();
    $includeFiles = isset($_POST['include_files']); // Checkbox kontrolü
    
    // Dosya ismine türünü ekle (Örn: _FULL veya _DB) ayrım yapmak için
    $suffix = $includeFiles ? '_FULL' : '_DB';
    
    $sqlFile = $backupDir . $fileNameBase . '.sql';
    $zipFile = $backupDir . $fileNameBase . $suffix . '.zip';

    // 1. Veritabanını Dump Et
    $command = "mysqldump --host='{$dbHost}' --user='{$dbUser}' --password='{$dbPass}' {$dbName} > {$sqlFile}";
    system($command, $retval);

    if ($retval == 0 && file_exists($sqlFile)) {
        
        // 2. Önce SQL'i ziple
        $zip = new ZipArchive();
        if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
            $zip->addFile($sqlFile, basename($sqlFile));
            $zip->close();
            
            // 3. Eğer Dosyalar istendiyse, onları da ekle
            if ($includeFiles) {
                // Mevcut zip'in üzerine dosyaları ekle
                zipFolder($rootPath, $zipFile, $backupDir);
            }

            unlink($sqlFile); // Ham SQL'i sil
            $message = "Yedek başarıyla oluşturuldu: " . basename($zipFile);
            $msgType = "success";
        } else {
            $message = "Zip oluşturulamadı.";
            $msgType = "danger";
        }
    } else {
        $message = "Veritabanı dökümü alınamadı.";
        $msgType = "danger";
    }
}

// 2. SİLME
if (isset($_GET['delete'])) {
    $fileToDelete = $backupDir . basename($_GET['delete']);
    if (file_exists($fileToDelete)) unlink($fileToDelete);
    header("Location: " . $_SERVER['PHP_SELF']); exit;
}

// 3. İNDİRME
if (isset($_GET['download'])) {
    $file = $backupDir . basename($_GET['download']);
    if (file_exists($file)) {
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="'.basename($file).'"');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }
}

// 4. YENİDEN ADLANDIRMA
if (isset($_POST['action']) && $_POST['action'] == 'rename') {
    $oldName = $backupDir . basename($_POST['old_name']);
    $newNameClean = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_POST['new_name']);
    $newName = $backupDir . $newNameClean . '.zip';
    if (file_exists($oldName)) rename($oldName, $newName);
    $message = "İsim güncellendi."; $msgType = "success";
}

// 5. GERİ YÜKLEME (Sadece DB)
if (isset($_GET['restore'])) {
    $zipFile = $backupDir . basename($_GET['restore']);
    if (file_exists($zipFile)) {
        $zip = new ZipArchive;
        if ($zip->open($zipFile) === TRUE) {
            // Sadece .sql uzantılı dosyayı bul ve çıkar
            $foundSQL = false;
            for($i = 0; $i < $zip->numFiles; $i++) {
                $filename = $zip->getNameIndex($i);
                if (pathinfo($filename, PATHINFO_EXTENSION) == 'sql') {
                    $zip->extractTo($backupDir, $filename);
                    $extractedSql = $backupDir . $filename;
                    $foundSQL = true;
                    break;
                }
            }
            $zip->close();

            if ($foundSQL) {
                $command = "mysql --host='{$dbHost}' --user='{$dbUser}' --password='{$dbPass}' {$dbName} < {$extractedSql}";
                system($command, $retval);
                unlink($extractedSql); // Temizlik
                
                if ($retval == 0) {
                    $message = "Veritabanı başarıyla geri yüklendi! (Dosyalar manuel yüklenmelidir)";
                    $msgType = "success";
                } else {
                    $message = "MySQL Geri yükleme hatası."; $msgType = "danger";
                }
            } else {
                $message = "Zip içinde SQL dosyası bulunamadı."; $msgType = "warning";
            }
        }
    }
}

$files = glob($backupDir . '*.zip');
usort($files, function($a, $b) { return filemtime($b) - filemtime($a); });
?>

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gelişmiş Yedekleme Paneli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        body { background: #eef2f7; font-family: 'Segoe UI', sans-serif; }
        .main-card { border: none; border-radius: 12px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); }
        .action-btn { width: 32px; height: 32px; line-height: 32px; text-align: center; border-radius: 50%; border:none; margin: 0 3px; color:white; transition: 0.2s;}
        .action-btn:hover { transform: scale(1.1); }
        .badge-type { font-size: 0.8em; padding: 5px 10px; border-radius: 20px; }
    </style>
</head>
<body>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            
            <div class="card main-card p-4 mb-4">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                    <h3 class="mb-0 text-secondary"><i class="fa-solid fa-server text-primary"></i> Sistem Yedekleme</h3>
                    
                    <form method="post" class="d-flex align-items-center gap-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="include_files" name="include_files" value="1">
                            <label class="form-check-label fw-bold text-muted" for="include_files">Dosyaları da Yedekle</label>
                        </div>
                        <input type="hidden" name="action" value="backup">
                        <button type="submit" class="btn btn-primary px-4 shadow-sm" onclick="startBackupLoader()">
                            <i class="fa-solid fa-cloud-arrow-down"></i> Yedek Al
                        </button>
                    </form>
                </div>
                <div class="text-muted small mt-2"><i class="fa-solid fa-info-circle"></i> "Dosyaları da yedekle" seçilirse tüm site klasörleri sıkıştırılır. Bu işlem sitenizin boyutuna göre uzun sürebilir.</div>
            </div>

            <?php if ($message): ?>
                <script>Swal.fire({ icon: '<?php echo ($msgType == "success") ? "success" : "error"; ?>', title: 'Sonuç', text: '<?php echo $message; ?>', timer: 3000, showConfirmButton: false });</script>
            <?php endif; ?>

            <div class="card main-card p-0 overflow-hidden">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="bg-light">
                        <tr>
                            <th class="ps-4">Dosya Adı</th>
                            <th>İçerik</th>
                            <th>Boyut</th>
                            <th>Tarih</th>
                            <th class="text-end pe-4">İşlemler</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($files)): ?>
                            <tr><td colspan="5" class="text-center py-5 text-muted">Henüz yedek bulunmuyor.</td></tr>
                        <?php else: ?>
                            <?php foreach ($files as $file): 
                                $filename = basename($file);
                                $isFull = strpos($filename, 'FULL') !== false;
                                $size = round(filesize($file) / 1024 / 1024, 2); // MB cinsinden
                                $sizeStr = ($size < 1) ? round(filesize($file) / 1024, 2) . ' KB' : $size . ' MB';
                                $date = date("d.m.Y H:i", filemtime($file));
                            ?>
                            <tr>
                                <td class="ps-4 fw-bold text-dark"><?php echo $filename; ?></td>
                                <td>
                                    <?php if($isFull): ?>
                                        <span class="badge bg-success badge-type"><i class="fa-solid fa-folder-tree"></i> Dosya + DB</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary badge-type"><i class="fa-solid fa-database"></i> Sadece DB</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $sizeStr; ?></td>
                                <td><?php echo $date; ?></td>
                                <td class="text-end pe-4">
                                    <a href="?download=<?php echo $filename; ?>" class="action-btn bg-primary" title="İndir"><i class="fa-solid fa-download"></i></a>
                                    <button onclick="renameFile('<?php echo $filename; ?>')" class="action-btn bg-success" title="Ad Değiştir"><i class="fa-solid fa-pen"></i></button>
                                    <button onclick="confirmRestore('<?php echo $filename; ?>', <?php echo $isFull ? 'true' : 'false'; ?>)" class="action-btn bg-warning text-dark" title="Geri Yükle"><i class="fa-solid fa-rotate-left"></i></button>
                                    <button onclick="confirmDelete('<?php echo $filename; ?>')" class="action-btn bg-danger" title="Sil"><i class="fa-solid fa-trash"></i></button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    function startBackupLoader() {
        let isFull = document.getElementById('include_files').checked;
        let text = isFull ? "Dosyalar sıkıştırılıyor, bu işlem biraz sürebilir..." : "Veritabanı yedekleniyor...";
        
        Swal.fire({
            title: 'Yedekleniyor...',
            html: text,
            allowOutsideClick: false,
            didOpen: () => { Swal.showLoading(); }
        });
    }

    function confirmDelete(filename) {
        Swal.fire({ title: 'Silinecek?', text: "Bu yedek kalıcı olarak silinecek!", icon: 'warning', showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'Sil' }).then((r) => {
            if (r.isConfirmed) window.location.href = "?delete=" + filename;
        })
    }

    function confirmRestore(filename, isFull) {
        let warningText = "Veritabanınız silinip bu yedekten geri yüklenecektir.";
        if(isFull) {
            warningText += " <br><strong>NOT:</strong> Bu işlem dosyalarınızı geri yüklemez, sadece veritabanını yükler. Dosyaları indirdikten sonra FTP ile manuel yüklemelisiniz.";
        }

        Swal.fire({
            title: 'Geri Yükle',
            html: warningText,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ffc107',
            confirmButtonText: 'DB Geri Yükle'
        }).then((r) => {
            if (r.isConfirmed) {
                 Swal.fire({ title: 'İşleniyor...', didOpen: () => { Swal.showLoading(); window.location.href = "?restore=" + filename; } });
            }
        })
    }

    function renameFile(oldName) {
        let nameClean = oldName.replace('.zip', '');
        Swal.fire({
            title: 'Yeni İsim', input: 'text', inputValue: nameClean, showCancelButton: true, confirmButtonText: 'Kaydet',
            preConfirm: (newName) => {
                const form = document.createElement('form'); form.method = 'POST';
                form.innerHTML = `<input type="hidden" name="action" value="rename"><input type="hidden" name="old_name" value="${oldName}"><input type="hidden" name="new_name" value="${newName}">`;
                document.body.appendChild(form); form.submit();
            }
        });
    }
</script>
</body>
</html>