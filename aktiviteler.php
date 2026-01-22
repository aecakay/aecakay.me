<?php
// aktiviteler.php - Senin Kodun + Tamamla Butonu Eklendi
ob_start();
session_start(); 

include 'baglanti.php';

// --- GÜVENLİK ---
if (!isset($_COOKIE['giris_izni'])) {
    if(isset($_POST['ajax_action'])) { echo json_encode(['status'=>'error', 'msg'=>'Oturum kapalı']); exit; }
    header("Location: giris.php");
    exit;
}

// Ayarlar
set_time_limit(300);
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
$db->exec("SET NAMES 'utf8mb4'");

// --- API KEY ---
$tmdbApiKey = '136338404305d861edcee6a491baf53b'; 

// ==========================================
// --- DIŞA AKTARIM (EXPORT) ---
// ==========================================
if (isset($_GET['export_mode'])) {
    $type = $_GET['export_type'];
    $year = $_GET['year'];
    
    $sql = "SELECT * FROM etkinlikler ";
    $params = [];
    if ($year !== 'all') { $sql .= "WHERE YEAR(tarih) = ? "; $params[] = $year; }
    $sql .= "ORDER BY tarih DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($type === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=etkinlikler_'.date('Ymd').'.csv');
        $output = fopen('php://output', 'w');
        fputs($output, "\xEF\xBB\xBF");
        fputcsv($output, ['ID', 'Başlık', 'Tür', 'Yer', 'Tarih', 'Puan', 'Fiyat', 'Durum', 'Sezon', 'Bölüm', 'Süre (dk)']);
        foreach ($rows as $row) {
            fputcsv($output, [
                $row['id'], $row['baslik'], $row['tur'], $row['yer'], $row['tarih'], 
                $row['puan'], $row['fiyat'], $row['durum'], $row['sezon'], $row['bolum'], $row['toplam_dakika']
            ]);
        }
        fclose($output); exit;
    }
}

// --- YARDIMCI FONKSİYONLAR ---
function makeRequest($url) {
    $ch = curl_init();
    curl_setopt_array($ch, [CURLOPT_URL=>$url, CURLOPT_RETURNTRANSFER=>true, CURLOPT_SSL_VERIFYPEER=>false, CURLOPT_TIMEOUT=>15]);
    $res = curl_exec($ch); curl_close($ch);
    return json_decode($res, true);
}

function formatDuration($minutes) {
    if ($minutes <= 0) return "0 dk";
    $d = floor($minutes / 1440);
    $h = floor(($minutes - $d * 1440) / 60);
    $m = $minutes - ($d * 1440) - ($h * 60);
    $str = "";
    if ($d > 0) $str .= "{$d} Gün ";
    if ($h > 0) $str .= "{$h} Sa ";
    $str .= "{$m} Dk";
    return trim($str);
}

function getTmdbID($imdbID) {
    global $tmdbApiKey;
    if (ctype_digit((string)$imdbID)) return $imdbID;
    $url = "https://api.themoviedb.org/3/find/$imdbID?api_key=$tmdbApiKey&external_source=imdb_id";
    $data = makeRequest($url);
    if (!empty($data['tv_results'][0]['id'])) return $data['tv_results'][0]['id'];
    if (!empty($data['movie_results'][0]['id'])) return $data['movie_results'][0]['id'];
    return null;
}

function calculateExactSeriesRuntime($tmdbID, $targetSeason, $targetEpisode) {
    global $tmdbApiKey;
    if (!$tmdbID) return 0;
    $grandTotalMinutes = 0;
    for ($s = 1; $s <= $targetSeason; $s++) {
        $seasonData = makeRequest("https://api.themoviedb.org/3/tv/$tmdbID/season/$s?api_key=$tmdbApiKey");
        if (isset($seasonData['episodes'])) {
            foreach ($seasonData['episodes'] as $ep) {
                $epNum = $ep['episode_number'];
                $run = $ep['runtime'] ?? 0;
                if ($s < $targetSeason) { $grandTotalMinutes += $run; }
                elseif ($s == $targetSeason && $epNum <= $targetEpisode) { $grandTotalMinutes += $run; }
            }
        }
    }
    return $grandTotalMinutes;
}

// --- AJAX İŞLEMLERİ ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json');
    $action = $_POST['ajax_action'];

    try {
        if ($action === 'add') {
            $imdb_id = $_POST['imdb_id'] ?? ''; $sezon = (int)($_POST['sezon']??1); $bolum = (int)($_POST['bolum']??1); $tur = $_POST['tur']; $sure = (int)($_POST['sure']??0);
            $toplamDakika = 0;
            if ($tur === 'Dizi' && !empty($imdb_id)) {
                $tmdbID = getTmdbID($imdb_id);
                if($tmdbID) $toplamDakika = calculateExactSeriesRuntime($tmdbID, $sezon, $bolum);
                if($toplamDakika == 0 && $sure > 0) $toplamDakika = ((($sezon-1)*20) + $bolum) * $sure;
            } elseif ($sure > 0) { $toplamDakika = $sure; }
            $stmt = $db->prepare("INSERT INTO etkinlikler (baslik, tur, yer, tarih, puan, fiyat, yorum, durum, imdb_id, poster, sezon, bolum, sezon_finali, sure, toplam_dakika) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([trim($_POST['baslik']), $tur, trim($_POST['yer']), $_POST['tarih'], (int)$_POST['puan'], (float)$_POST['fiyat'], $_POST['yorum']??'', $_POST['durum'], $imdb_id, $_POST['poster']??'', $sezon, $bolum, 20, $sure, $toplamDakika]);
            echo json_encode(['status'=>'success', 'msg'=>'Kaydedildi!']); exit;
        }

        if ($action === 'update') {
            $id = $_POST['id']; $imdb_id = $_POST['imdb_id']??''; $sezon = (int)($_POST['sezon']??1); $bolum = (int)($_POST['bolum']??1); $tur = $_POST['tur']; $sure = (int)($_POST['sure']??0);
            $toplamDakika = 0;
            if ($tur === 'Dizi' && !empty($imdb_id)) {
                $tmdbID = getTmdbID($imdb_id);
                if($tmdbID) $toplamDakika = calculateExactSeriesRuntime($tmdbID, $sezon, $bolum);
                if($toplamDakika == 0 && $sure > 0) $toplamDakika = ((($sezon-1)*20) + $bolum) * $sure;
            } elseif ($sure > 0) { $toplamDakika = $sure; }
            $stmt = $db->prepare("UPDATE etkinlikler SET baslik=?, tur=?, yer=?, tarih=?, puan=?, fiyat=?, yorum=?, durum=?, imdb_id=?, poster=?, sezon=?, bolum=?, sure=?, toplam_dakika=? WHERE id=?");
            $stmt->execute([trim($_POST['baslik']), $tur, trim($_POST['yer']), $_POST['tarih'], (int)$_POST['puan'], (float)$_POST['fiyat'], $_POST['yorum']??'', $_POST['durum'], $imdb_id, $_POST['poster']??'', $sezon, $bolum, $sure, $toplamDakika, $id]);
            echo json_encode(['status'=>'success', 'msg'=>'Güncellendi!']); exit;
        }

        if ($action === 'get_data') {
            $year = $_POST['year']; $params = [];
            $sql = "SELECT * FROM etkinlikler ";
            if ($year !== 'all') { $sql .= "WHERE YEAR(tarih) = ? "; $params[] = $year; }
            // Sıralama: Önce planlananlar (yapilacak/plan), sonra tarih sırasına göre diğerleri
            $sql .= "ORDER BY CASE WHEN durum != 'izlendi' THEN 0 ELSE 1 END, tarih DESC";
            
            $rows = $db->prepare($sql); $rows->execute($params); $list = $rows->fetchAll(PDO::FETCH_ASSOC);
            $stats = []; $monthly = array_fill(1,12,0); $cost=0; $count=0; $mins=0; $target=100;
            if ($year !== 'all') { $q=$db->prepare("SELECT hedef FROM hedefler WHERE yil=?"); $q->execute([$year]); $r=$q->fetch(); if($r) $target=$r['hedef']; }
            foreach($list as $r) { 
                if($r['durum']==='izlendi') { 
                    $stats[$r['tur']] = ($stats[$r['tur']] ?? 0) + 1; 
                    $m = (int)date('n', strtotime($r['tarih'])); 
                    $monthly[$m] += $r['fiyat']; $cost += $r['fiyat']; $count++; 
                    $mins += (int)$r['toplam_dakika']; 
                } 
            }
            $years = $db->query("SELECT DISTINCT YEAR(tarih) FROM etkinlikler ORDER BY 1 DESC")->fetchAll(PDO::FETCH_COLUMN);
            $percent = ($target > 0) ? min(100, round(($count/$target)*100)) : 0;
            echo json_encode(['status'=>'success', 'list'=>$list, 'stats'=>$stats, 'monthly'=>array_values($monthly), 'total_cost'=>$cost, 'total_count'=>$count, 'years'=>$years, 'goal_percent'=>$percent, 'target_goal'=>$target, 'total_time_str'=>formatDuration($mins)]); exit;
        }

        if ($action === 'fetch_imdb') {
            $link = $_POST['link']; preg_match('/tt\d{7,8}/', $link, $matches);
            if (!isset($matches[0])) { echo json_encode(['status'=>'error', 'msg'=>'ID Yok']); exit; }
            $imdbID = $matches[0];
            $data = makeRequest("https://api.themoviedb.org/3/find/$imdbID?api_key=$tmdbApiKey&external_source=imdb_id&language=tr-TR");
            $result = [];
            if (!empty($data['tv_results'])) {
                $tv = $data['tv_results'][0]; $result['Title'] = $tv['name']; $result['Type'] = 'series';
                $result['Poster'] = "https://image.tmdb.org/t/p/w200" . $tv['poster_path']; $result['imdbID'] = $imdbID; $result['imdbRating'] = $tv['vote_average'];
                $detail = makeRequest("https://api.themoviedb.org/3/tv/{$tv['id']}?api_key=$tmdbApiKey");
                $result['clean_runtime'] = $detail['episode_run_time'][0] ?? 45;
            } elseif (!empty($data['movie_results'])) {
                $mv = $data['movie_results'][0]; $result['Title'] = $mv['title']; $result['Type'] = 'movie';
                $result['Poster'] = "https://image.tmdb.org/t/p/w200" . $mv['poster_path']; $result['imdbID'] = $imdbID; $result['imdbRating'] = $mv['vote_average'];
                $detail = makeRequest("https://api.themoviedb.org/3/movie/{$mv['id']}?api_key=$tmdbApiKey");
                $result['clean_runtime'] = $detail['runtime'] ?? 0;
            } else { echo json_encode(['status'=>'error', 'msg'=>'Bulunamadı']); exit; }
            echo json_encode(['status'=>'success', 'data'=>$result]); exit;
        }

        if ($action === 'inc_episode' || $action === 'inc_season' || $action === 'delete' || $action === 'complete' || $action === 'update_goal') {
            if($action === 'delete') { $db->prepare("DELETE FROM etkinlikler WHERE id=?")->execute([$_POST['id']]); }
            if($action === 'complete') { 
                // Tamamla butonu için işlem: Tarihi bugüne çek, durumu izlendi yap
                $db->prepare("UPDATE etkinlikler SET durum='izlendi', tarih=CURDATE() WHERE id=?")->execute([$_POST['id']]); 
            }
            if($action === 'update_goal') { $db->prepare("INSERT INTO hedefler (yil, hedef) VALUES (?, ?) ON DUPLICATE KEY UPDATE hedef=?")->execute([$_POST['year'], $_POST['goal'], $_POST['goal']]); }
            if($action === 'inc_episode') {
                $id=$_POST['id']; $row=$db->query("SELECT * FROM etkinlikler WHERE id=$id")->fetch();
                $yeniSezon=$row['sezon']; $yeniBolum=$row['bolum']+1; $eklenen=($row['sure']>0)?$row['sure']:45;
                $yeniToplam=$row['toplam_dakika']+$eklenen;
                $db->prepare("UPDATE etkinlikler SET sezon=?, bolum=?, toplam_dakika=?, tarih=CURDATE(), durum='izlendi' WHERE id=?")->execute([$yeniSezon, $yeniBolum, $yeniToplam, $id]);
            }
            echo json_encode(['status'=>'success', 'msg'=>'İşlem başarılı']); exit;
        }

    } catch (Exception $e) { echo json_encode(['status'=>'error', 'msg'=>$e->getMessage()]); exit; }
}

$qMaxYear = $db->query("SELECT MAX(YEAR(tarih)) FROM etkinlikler");
$initialYear = $qMaxYear->fetchColumn() ?: date('Y');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aktivitelerim</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%); padding: 20px 10px; color: #334155; margin:0; }
        .container { max-width: 950px; margin: 0 auto; padding-bottom: 50px; }
        
        .top-nav { max-width: 950px; margin: 0 auto 15px auto; display: flex; align-items: center; }
        .back-btn { text-decoration: none; color: #334155; font-weight: 700; display: flex; align-items: center; gap: 8px; background: rgba(255,255,255,0.8); padding: 8px 15px; border-radius: 8px; transition: 0.2s; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
        .back-btn:hover { background: #fff; transform: translateX(-3px); }

        .card-std { background: #fff; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; margin-bottom: 25px; overflow: hidden; }
        .theme-header-bg { background: linear-gradient(135deg, #1e293b, #334155); color: #fff; padding: 0 20px; font-weight: 700; display: flex; justify-content: space-between; align-items: center; height: 55px; cursor: pointer; user-select: none; }
        .header-right { display: flex; align-items: center; gap: 12px; }
        .year-select { padding: 5px 10px; border-radius: 6px; border: none; font-weight: 600; color: #1e293b; background: #fff; outline: none; cursor:pointer; }
        .accordion-content { display: none; } .accordion-content.open { display: block !important; animation: fadeIn 0.4s ease; } .rotate-icon { transform: rotate(-180deg); transition: transform 0.3s; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        
        .loading-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(255,255,255,0.7); backdrop-filter: blur(5px); z-index: 9999; display: none; justify-content: center; align-items: center; flex-direction: column; }
        .loading-overlay.active { display: flex; }
        .spinner { width: 50px; height: 50px; border: 5px solid #cbd5e1; border-top: 5px solid #6366f1; border-radius: 50%; animation: spin 1s linear infinite; margin-bottom: 15px; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
        
        .form-body { padding: 25px; }
        .imdb-fetch-box { display: flex; gap: 10px; margin-bottom: 25px; background: #f8fafc; padding: 20px; border-radius: 10px; border: 2px dashed #cbd5e1; flex-wrap:wrap; }
        .btn-fetch { background: #f5c518; color: #000; font-weight: 800; border: none; cursor: pointer; white-space: nowrap; padding: 12px 20px; border-radius: 8px; transition: 0.2s; flex-grow:1; } 
        input, select.inp-std { width: 100%; padding: 12px; margin-bottom: 15px; border: 1px solid #cbd5e1; border-radius: 8px; box-sizing: border-box; font-size: 0.95rem; }
        label { font-weight: 700; font-size: 0.75rem; color: #64748b; display: block; margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.5px; }
        .btn { width: 100%; padding: 14px; border: none; border-radius: 8px; font-weight: 700; cursor: pointer; color: #fff; background: #475569; transition: 0.2s; font-size: 1rem; } .btn:hover { background: #334155; }
        .btn-cancel { background: #ef4444; margin-top: 10px; display: none; }
        .series-fields { display: none; gap: 15px; background: #f1f5f9; padding: 15px; border-radius: 8px; margin-bottom: 15px; border: 1px solid #e2e8f0; } .series-fields.show { display: flex; }
        
        .filter-toolbar { background: #fff; padding: 15px; border-bottom: 1px solid #f1f5f9; display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .search-inp { flex-grow: 1; height: 45px; padding: 0 15px; border: 1px solid #cbd5e1; border-radius: 8px; }
        
        .list-container { padding: 0; background: #fff; }
        .item-row { display: flex; align-items: center; padding: 15px; border-bottom: 1px solid #f1f5f9; gap: 15px; transition: background 0.2s; flex-wrap:wrap; } 
        .item-row:hover { background: #f8fafc; } .item-row.planned { background: #fffbeb; border-left: 5px solid #f59e0b; padding-left: 10px; }
        .poster-thumb { width: 50px; height: 75px; border-radius: 6px; object-fit: cover; background: #e2e8f0; display: block; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .no-poster { width: 50px; height: 75px; background: #f1f5f9; border-radius: 6px; display: flex; align-items: center; justify-content: center; color: #cbd5e1; font-size: 1.5rem; border: 1px solid #e2e8f0; }
        .item-info { flex-grow: 1; min-width: 0; } .item-title { font-weight: 700; font-size: 1.05rem; color: #1e293b; margin-bottom: 6px; } 
        .item-meta { display: flex; gap: 8px; font-size: 0.85rem; align-items: center; flex-wrap: wrap; }
        .date-box { width: 60px; height: 60px; background: #f8fafc; border-radius: 10px; border: 1px solid #e2e8f0; display: flex; flex-direction: column; align-items: center; justify-content: center; flex-shrink: 0; } .d-day { font-size: 1.4rem; font-weight: 800; color: #334155; line-height: 1; } .d-month { font-size: 0.7rem; font-weight: 700; text-transform: uppercase; color: #94a3b8; margin-top: 3px; }
        
        .actions-col { display: flex; gap: 6px; align-items: center; margin-left: auto; flex-shrink: 0; }
        .btn-icon { width: 34px; height: 34px; display: flex; align-items: center; justify-content: center; background: transparent; color: #94a3b8; border: 1px solid #cbd5e1; border-radius: 8px; cursor: pointer; transition: 0.2s; font-size: 0.9rem; } 
        .btn-icon:hover { background: #f1f5f9; color: #334155; }
        
        /* ÖZEL TAMAMLA BUTONU */
        .btn-check { color: #10b981; border-color: #10b981; }
        .btn-check:hover { background: #dcfce7; color: #059669; }
        
        .badge { display: inline-flex; align-items: center; padding: 4px 10px; border-radius: 6px; font-weight: 600; font-size: 0.75rem; border: 1px solid transparent; } 
        .badge-type { background: #eef2ff; color: #4f46e5; border-color: #c7d2fe; } .badge-series { background: #faf5ff; color: #9333ea; border-color: #e9d5ff; } 
        .badge-plan { background: #fffbeb; color: #d97706; border-color: #fde68a; } .badge-place { background: #f0fdf4; color: #16a34a; border-color: #dcfce7; }
        
        .goal-wrapper { padding: 20px 20px 0 20px; } .goal-label { font-size: 0.75rem; font-weight: 700; color: #64748b; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center; }
        .goal-container { display: flex; align-items: center; gap: 15px; } .progress-track { flex: 1; background: #f1f5f9; height: 10px; border-radius: 5px; overflow: hidden; } .progress-fill { height: 100%; background: linear-gradient(90deg, #6366f1, #8b5cf6); width: 0%; transition: width 1s ease-in-out; }
        .goal-text-area { white-space: nowrap; font-size: 0.9rem; font-weight: 700; color: #334155; } .goal-edit-icon { cursor: pointer; color: #94a3b8; transition: 0.2s; } .goal-edit-icon:hover { color: #6366f1; }
        .analytics-grid { display: flex; gap: 15px; padding: 20px; background: #fff; flex-wrap: wrap; } .stat-card { flex: 1; min-width: 150px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; text-align: center; } .stat-val { font-size: 1.6rem; font-weight: 800; color: #1e293b; margin-bottom: 5px; display: block; } .stat-lbl { font-size: 0.75rem; color: #64748b; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; }
        .charts-row { display: flex; gap: 20px; padding: 0 20px 20px 20px; flex-wrap: wrap; } .chart-box { flex: 1; min-width: 300px; height: 250px; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 15px; position: relative; }
        .status-toggle { display: flex; gap: 10px; margin-bottom: 20px; background: #f1f5f9; padding: 5px; border-radius: 10px; } .status-opt { flex: 1; text-align: center; padding: 12px; border-radius: 8px; cursor: pointer; font-weight: 600; color: #64748b; transition: 0.2s; } .status-opt:hover { background: #e2e8f0; } .status-opt.active { background: #fff; color: #334155; box-shadow: 0 2px 5px rgba(0,0,0,0.05); font-weight: 700; } .status-opt input { display: none; }
        .toast-container { position: fixed; top: 20px; right: 20px; z-index: 10000; display: flex; flex-direction: column; gap: 10px; } .toast { min-width: 280px; background: #1e293b; color: #fff; padding: 15px 20px; border-radius: 10px; display: flex; align-items: center; gap: 12px; animation: slideIn 0.3s forwards; box-shadow: 0 10px 30px rgba(0,0,0,0.2); } .toast.success { background: #10b981; } .toast.error { background: #ef4444; }
        @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        
        @media (max-width: 600px) {
            .actions-col { width: 100%; justify-content: flex-end; margin-top: 10px; border-top: 1px dashed #f1f5f9; padding-top: 10px; }
            .item-row { align-items: flex-start; }
            .charts-row { flex-direction: column; }
        }
    </style>
</head>
<body>

<div class="loading-overlay" id="loadingOverlay"><div class="spinner"></div><div class="loading-text">İşleniyor...</div></div>
<div class="toast-container" id="toastArea"></div>

<div class="top-nav">
    <a href="index.php" class="back-btn"><i class="fas fa-arrow-left"></i> Ana Sayfa</a>
</div>

<div class="container">
    <div class="card-std" id="form-card">
        <div class="theme-header-bg" onclick="toggleAccordion('add')"><span>YENİ ETKİNLİK EKLE</span><div class="header-right"><i id="icon-add" class="fas fa-chevron-down rotate-icon"></i></div></div>
        <div id="content-add" class="accordion-content open"><div class="form-body">
            <div class="imdb-fetch-box"><input type="text" id="inpImdb" class="inp-std" placeholder="IMDb Linki (örn: tt0903747)" style="margin:0; flex-grow:1;"><button type="button" class="btn btn-fetch" onclick="fetchImdb()">GETİR</button></div>
            <form id="addForm" onsubmit="handleFormSubmit(event)">
                <input type="hidden" name="id" id="editId"><input type="hidden" name="ajax_action" id="formAction" value="add">
                <input type="hidden" name="imdb_id" id="hidImdbId"><input type="hidden" name="poster" id="hidPoster">
                <input type="hidden" name="sezon_finali" id="hidSezonFinali" value="20"><input type="hidden" name="sure" id="hidSure" value="0">
                <div class="status-toggle"><label class="status-opt active" onclick="setStatus('izlendi')"><input type="radio" name="durum" value="izlendi" checked> İzledim</label><label class="status-opt" onclick="setStatus('plan')"><input type="radio" name="durum" value="plan"> Planlıyorum</label></div>
                <div><label>İÇERİK ADI</label><input type="text" name="baslik" id="inpBaslik" class="inp-std" required></div>
                <div style="display:flex; gap:15px; flex-wrap:wrap;">
                    <div style="flex:1; min-width:140px;"><label>TÜR</label>
                        <select name="tur" id="inpTur" class="inp-std" onchange="toggleSeriesFields()">
                            <option value="Film">Film</option><option value="Dizi">Dizi</option><option value="Tiyatro">Tiyatro</option><option value="Müzikal">Müzikal</option><option value="Opera">Opera</option><option value="Konser">Konser</option><option value="Sinema">Sinema</option><option value="Spor">Spor</option><option value="Stand-Up">Stand-Up</option>
                        </select>
                    </div>
                    <div style="flex:1; min-width:140px;"><label>MEKAN / PLATFORM</label><input type="text" name="yer" id="inpYer" class="inp-std"></div>
                </div>
                <div class="series-fields" id="seriesFields"><div style="flex:1"><label>SEZON</label><input type="number" name="sezon" id="inpSezon" class="inp-std" value="1"></div><div style="flex:1"><label>BÖLÜM</label><input type="number" name="bolum" id="inpBolum" class="inp-std" value="1"></div></div>
                <div style="display:flex; gap:15px; flex-wrap:wrap;">
                    <div style="flex:1;"><label>TARİH</label><input type="date" name="tarih" id="inpTarih" value="<?=date('Y-m-d')?>" class="inp-std" required></div>
                    <div style="flex:1;"><label>FİYAT (TL)</label><input type="number" name="fiyat" id="inpFiyat" class="inp-std" value="0" step="0.01"></div>
                    <div style="flex:1;"><label>PUAN</label><select name="puan" id="inpPuan" class="inp-std"><option value="0">-</option><?php for($i=10; $i>=1; $i--) echo "<option value='$i'>$i</option>"; ?></select></div>
                </div>
                <button type="submit" class="btn" id="btnSubmit">KAYDET</button><button type="button" class="btn btn-cancel" id="btnCancel" onclick="resetForm()">VAZGEÇ</button>
            </form>
        </div></div>
    </div>

    <div class="card-std">
        <div class="theme-header-bg" onclick="toggleAccordion('stats')"><span>ANALİZ</span><div class="header-right"><select class="year-select" id="year-stats" onchange="loadData(this.value)"><option value="all">TÜMÜ</option></select><i id="icon-stats" class="fas fa-chevron-down"></i></div></div>
        <div id="content-stats" class="accordion-content">
            <div class="goal-wrapper">
                <div class="goal-label"><span>YILLIK HEDEF</span> <i class="fas fa-cog goal-edit-icon" onclick="changeGoal()" title="Hedefi Düzenle"></i></div>
                <div class="goal-container"><div class="progress-track"><div class="progress-fill" id="goal-bar"></div></div><div class="goal-text-area"><span id="goal-text">0 / 100</span></div></div>
            </div>
            <div class="analytics-grid" id="stats-summary"></div><div class="charts-row"><div class="chart-box"><canvas id="typeChart"></canvas></div><div class="chart-box"><canvas id="monthChart"></canvas></div></div>
        </div>
    </div>

    <div class="card-std">
        <div class="theme-header-bg" onclick="toggleAccordion('list')"><span>LİSTE</span><div class="header-right"><select class="year-select" id="year-list" onchange="loadData(this.value)"><option value="all">TÜMÜ</option></select><i id="icon-list" class="fas fa-chevron-down"></i></div></div>
        <div id="content-list" class="accordion-content open">
            <div class="filter-toolbar">
                <input type="text" id="searchInput" class="search-inp" placeholder="Ara..." onkeyup="filterList()">
                <button class="btn-icon" style="height:45px; width:45px;" onclick="triggerExport('excel')" title="Excel İndir"><i class="fas fa-file-excel"></i></button>
            </div>
            <div class="list-container" id="list-grid"></div>
        </div>
    </div>
</div>

<script>
    let globalListData=[], charts={}; const initialYear="<?=$initialYear?>";
    const iconMap={ 'Film':'fas fa-film', 'Dizi':'fas fa-tv', 'Tiyatro':'fas fa-masks-theater', 'Müzikal':'fas fa-music', 'Sinema':'fas fa-video', 'Konser':'fas fa-guitar', 'Default':'fas fa-calendar' };
    
    document.addEventListener("DOMContentLoaded",()=>loadData(initialYear));

    function apiReq(data, btn=null, load=false){
        if(load) document.getElementById('loadingOverlay').classList.add('active');
        const fd=new FormData(); for(let k in data) fd.append(k, data[k]);
        return fetch('aktiviteler.php', {method:'POST', body:fd}).then(r=>r.json()).finally(()=>{
            if(load) document.getElementById('loadingOverlay').classList.remove('active');
        });
    }

    function fetchImdb(){
        const l=document.getElementById('inpImdb').value; if(!l){ showToast('Lütfen link girin!','error'); return; }
        apiReq({ajax_action:'fetch_imdb', link:l}, null, true).then(d=>{
            if(d.status==='success'){
                const dt=d.data; document.getElementById('inpBaslik').value=dt.Title; document.getElementById('hidImdbId').value=dt.imdbID; document.getElementById('hidPoster').value=(dt.Poster!=='N/A')?dt.Poster:''; document.getElementById('hidSure').value=dt.clean_runtime;
                const sc=Math.round(parseFloat(dt.imdbRating)); if(sc>0) document.getElementById('inpPuan').value=sc;
                if(dt.Type==='series'){ document.getElementById('inpTur').value='Dizi'; toggleSeriesFields(); document.getElementById('inpSezon').value=1; document.getElementById('inpBolum').value=1; } else { document.getElementById('inpTur').value='Film'; toggleSeriesFields(); }
                showToast('Bilgiler başarıyla çekildi!');
            } else showToast(d.msg,'error');
        });
    }

    function handleFormSubmit(e){
        e.preventDefault(); const form=document.getElementById('addForm');
        apiReq(Object.fromEntries(new FormData(form)), document.getElementById('btnSubmit'), true).then(d=>{ if(d.status==='success'){ resetForm(); loadData(document.getElementById('year-list').value); showToast(d.msg); } else showToast(d.msg,'error'); });
    }

    function incEpisode(id){ apiReq({ajax_action:'inc_episode',id:id},null,true).then(d=>{ if(d.status==='success'){ loadData(document.getElementById('year-list').value); showToast(d.msg); }}); }
    function incSeason(id){ apiReq({ajax_action:'inc_season',id:id},null,true).then(d=>{ if(d.status==='success'){ loadData(document.getElementById('year-list').value); showToast(d.msg); }}); }
    function deleteEvent(id){ if(confirm('Silinsin mi?')) apiReq({ajax_action:'delete',id:id}).then(d=>loadData(document.getElementById('year-list').value)); }
    function completeEvent(id){ apiReq({ajax_action:'complete',id:id}).then(d=>loadData(document.getElementById('year-list').value)); }

    function loadData(y){
        apiReq({ajax_action:'get_data', year:y}).then(d=>{
            if(d.status==='success'){
                globalListData=d.list;
                renderStats(d.total_count, d.total_cost, d.goal_percent, d.target_goal, d.total_time_str);
                renderCharts(d.stats, d.monthly, d.total_count);
                renderListHTML(globalListData); updateYearSelects(d.years, y);
            }
        });
    }

    function renderListHTML(l){
        const c=document.getElementById('list-grid'); if(l.length===0){ c.innerHTML='<div style="text-align:center;padding:40px;color:#94a3b8;">Kayıt bulunamadı.</div>'; return; }
        let h='';
        l.forEach(i=>{
            const d=new Date(i.tarih), ic=iconMap[i.tur]||iconMap['Default'], isPlan=(i.durum==='plan');
            const poster=i.poster ? `<img src="${i.poster}" class="poster-thumb">` : `<div class="no-poster"><i class="${ic}"></i></div>`;
            let badges=isPlan ? `<span class="badge badge-plan"><i class="fas fa-clock"></i> Plan</span>` : (i.tur==='Dizi' ? `<span class="badge badge-series">S${i.sezon} B${i.bolum}</span>` : '');
            if(!isPlan && i.puan>0) badges+=` <span class="badge" style="color:#f59e0b"><i class="fas fa-star"></i> ${i.puan}</span>`;
            
            let acts = `<div class="actions-col">`;
            
            // --- YENİ EKLENEN TAMAMLA BUTONU ---
            if(i.durum !== 'izlendi'){
                acts+=`<button class="btn-icon btn-check" onclick="completeEvent(${i.id})" title="Tamamlandı Olarak İşaretle"><i class="fas fa-check"></i></button>`;
            }
            
            if(i.tur==='Dizi'){ acts+=`<button class="btn-icon" onclick="incEpisode(${i.id})" title="Bölüm Ekle"><i class="fas fa-plus"></i></button>`; }
            acts+=`<button class="btn-icon" onclick="editEvent(${i.id})" title="Düzenle"><i class="fas fa-pen"></i></button>`;
            acts+=`<button class="btn-icon btn-del" onclick="deleteEvent(${i.id})" title="Sil"><i class="fas fa-trash-alt"></i></button></div>`;
            
            h+=`<div class="item-row ${isPlan?'planned':''}"><div style="margin-right:10px;">${poster}</div><div class="date-box"><span class="d-day">${d.getDate()}</span><span class="d-month">${d.toLocaleDateString('tr-TR',{month:'short'})}</span></div><div class="item-info" style="margin-left:10px;"><div class="item-title">${i.baslik}</div><div class="item-meta"><span class="badge badge-type">${i.tur}</span> ${badges}</div></div>${acts}</div>`;
        });
        c.innerHTML=h;
    }

    function renderStats(c,t,gp,tg,timeStr){
        document.getElementById('stats-summary').innerHTML=`<div class="stat-card"><span class="stat-val" style="color:#6366f1;">${c}</span><span class="stat-lbl">Toplam</span></div><div class="stat-card"><span class="stat-val" style="color:#10b981;">${t.toLocaleString('tr-TR')} ₺</span><span class="stat-lbl">Harcama</span></div>`;
        document.getElementById('goal-text').innerText=`${c} / ${tg} (%${gp})`; document.getElementById('goal-bar').style.width=`${gp}%`;
    }
    
    function triggerExport(type) { const year = document.getElementById('year-list').value; window.location.href = `aktiviteler.php?export_mode=1&export_type=${type}&year=${year}`; }
    function toggleSeriesFields(){ const t=document.getElementById('inpTur').value; document.getElementById('seriesFields').className = (t==='Dizi' ? 'series-fields show' : 'series-fields'); }
    function setStatus(v){ document.querySelectorAll('.status-opt').forEach(e=>e.classList.remove('active')); document.querySelector(`.status-opt input[value="${v}"]`).parentElement.classList.add('active'); }
    function resetForm(){ document.getElementById('addForm').reset(); document.getElementById('formAction').value='add'; document.getElementById('editId').value=''; setStatus('izlendi'); document.getElementById('inpTarih').value=new Date().toISOString().split('T')[0]; toggleSeriesFields(); document.getElementById('btnSubmit').innerText='KAYDET'; document.getElementById('btnCancel').style.display='none'; }
    function showToast(m,t='success'){ const c=document.getElementById('toastArea'); const e=document.createElement('div'); e.className=`toast ${t}`; e.innerHTML=(t=='success'?'<i class="fas fa-check-circle"></i> ':'<i class="fas fa-exclamation-circle"></i> ')+m; c.appendChild(e); setTimeout(()=>e.remove(),3500); }
    function toggleAccordion(id){ document.getElementById('content-'+id).classList.toggle('open'); document.getElementById('icon-'+id).classList.toggle('rotate-icon'); }
    function changeGoal(){ const y=document.getElementById('year-stats').value; const g=prompt("Hedef?",100); if(g) apiReq({ajax_action:'update_goal',year:y,goal:g}).then(d=>loadData(y)); }
    function editEvent(id){ 
        const i=globalListData.find(x=>x.id==id); document.getElementById('editId').value=i.id; document.getElementById('formAction').value='update';
        document.getElementById('inpBaslik').value=i.baslik; document.getElementById('inpTur').value=i.tur;
        document.getElementById('inpYer').value=i.yer; document.getElementById('inpTarih').value=i.tarih;
        document.getElementById('inpFiyat').value=i.fiyat; document.getElementById('inpPuan').value=i.puan;
        document.getElementById('hidImdbId').value=i.imdb_id; document.getElementById('hidPoster').value=i.poster;
        document.getElementById('inpSezon').value=i.sezon; document.getElementById('inpBolum').value=i.bolum;
        document.getElementById('hidSure').value=i.sure; toggleSeriesFields(); setStatus(i.durum);
        document.getElementById('btnSubmit').innerText='GÜNCELLE'; document.getElementById('btnCancel').style.display='inline-block';
        document.getElementById('form-card').scrollIntoView({behavior:'smooth'}); if(!document.getElementById('content-add').classList.contains('open')) toggleAccordion('add');
    }
    function filterList(){ const t=document.getElementById('searchInput').value.toLowerCase(); renderListHTML(globalListData.filter(i=>i.baslik.toLowerCase().includes(t)||i.tur.toLowerCase().includes(t))); }
    function updateYearSelects(y,c){ let s=new Set(y); s.add(c); let h=`<option value="all">TÜMÜ</option>`+Array.from(s).sort((a,b)=>b-a).map(v=>`<option value="${v}">${v}</option>`).join(''); document.getElementById('year-stats').innerHTML=h; document.getElementById('year-list').innerHTML=h; document.getElementById('year-stats').value=c; document.getElementById('year-list').value=c; }

    Chart.register({id:'centerText',beforeDraw:function(c){if(c.config.type!=='doughnut')return;var ctx=c.ctx,w=c.width,h=c.height;ctx.restore();var f=(c.height/114).toFixed(2);ctx.font="bold "+f+"em sans-serif";ctx.textBaseline="middle";ctx.textAlign="center";ctx.fillStyle="#334155";var t=c.config.data.datasets[0].totalCount||"0";ctx.fillText(t,(c.chartArea.left+c.chartArea.right)/2,(c.chartArea.top+c.chartArea.bottom)/2);ctx.save();}});
    function renderCharts(sd,ms,tc){
        if(charts.pie)charts.pie.destroy(); if(charts.bar)charts.bar.destroy();
        charts.pie=new Chart(document.getElementById('typeChart'),{type:'doughnut',data:{labels:Object.keys(sd),datasets:[{data:Object.values(sd),backgroundColor:['#6366f1','#ec4899','#f59e0b','#10b981','#3b82f6'],borderWidth:2,borderColor:'#fff',cutout:'75%',totalCount:tc}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'right',labels:{boxWidth:10,usePointStyle:true}}}}});
        const gr=document.getElementById('monthChart').getContext('2d').createLinearGradient(0,0,0,200);gr.addColorStop(0,'#6366f1');gr.addColorStop(1,'#e0e7ff');
        charts.bar=new Chart(document.getElementById('monthChart'),{type:'bar',data:{labels:['Oca','Şub','Mar','Nis','May','Haz','Tem','Ağu','Eyl','Eki','Kas','Ara'],datasets:[{data:ms,backgroundColor:gr,borderRadius:4}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{display:false}},y:{beginAtZero:true,grid:{display:false}}}}});
    }
</script>
</body>
</html>