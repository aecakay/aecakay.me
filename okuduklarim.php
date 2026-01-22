<?php
// okuduklarim.php - v13.0 (Detaylı Analiz Toplam Kartı Eklendi)
session_start();
include 'baglanti.php'; 

// --- GÜVENLİK ---
if (!isset($_COOKIE['giris_izni'])) {
    header("Location: giris.php"); 
    exit;
}

date_default_timezone_set('Europe/Istanbul');
$db->exec("SET NAMES 'utf8mb4'");

$todayDate = date('Y-m-d'); 
$currentYear = date('Y');

// --- HEDEF BELİRLEME ---
$targetGoal = 50;
try {
    $stmtGoal = $db->prepare("SELECT hedef FROM okuma_hedefleri WHERE yil = ?");
    $stmtGoal->execute([$currentYear]);
    $resGoal = $stmtGoal->fetch(PDO::FETCH_ASSOC);
    if ($resGoal) { $targetGoal = (int)$resGoal['hedef']; }
} catch (Exception $e) {}

// --- LOG FONKSİYONU ---
function recordReadingLog($db, $date) {
    if (!$date) return;
    $stmt = $db->prepare("INSERT IGNORE INTO okuma_loglari (tarih) VALUES (?)");
    $stmt->execute([$date]);
}

// --- ZİNCİR HESAPLAMALARI ---
function calculateRealStreak($db) {
    $dates = $db->query("SELECT DISTINCT tarih FROM okuma_loglari ORDER BY tarih DESC")->fetchAll(PDO::FETCH_COLUMN);
    if (empty($dates)) return 0;
    $streak = 0;
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $checkDate = in_array($today, $dates) ? $today : $yesterday;
    while (in_array($checkDate, $dates)) { $streak++; $checkDate = date('Y-m-d', strtotime($checkDate . ' -1 day')); }
    return $streak;
}

function calculateBestStreak($db) {
    $dates = $db->query("SELECT DISTINCT tarih FROM okuma_loglari ORDER BY tarih ASC")->fetchAll(PDO::FETCH_COLUMN);
    if (empty($dates)) return 0;
    $maxStreak = 0; $currentStreak = 0; $prevDate = null;
    foreach ($dates as $date) {
        if ($prevDate) {
            $diff = (strtotime($date) - strtotime($prevDate)) / (60 * 60 * 24);
            if ($diff == 1) { $currentStreak++; } else { $currentStreak = 1; }
        } else { $currentStreak = 1; }
        if ($currentStreak > $maxStreak) { $maxStreak = $currentStreak; }
        $prevDate = $date;
    }
    return $maxStreak;
}

// --- İŞLEMLER ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';

    if ($act === 'ajax_streak_toggle') {
        $type = $_POST['type']; 
        if ($type === 'do') { recordReadingLog($db, date('Y-m-d')); } 
        else { $db->prepare("DELETE FROM okuma_loglari WHERE tarih = ?")->execute([date('Y-m-d')]); }
        echo json_encode(['status' => 'success', 'new_streak' => calculateRealStreak($db)]); exit;
    }

    if ($act === 'toggle_day') {
        $date = $_POST['date'];
        $check = $db->prepare("SELECT id FROM okuma_loglari WHERE tarih = ?"); $check->execute([$date]);
        if ($check->rowCount() > 0) { $db->prepare("DELETE FROM okuma_loglari WHERE tarih = ?")->execute([$date]); }
        else { $db->prepare("INSERT INTO okuma_loglari (tarih) VALUES (?)")->execute([$date]); }
        echo json_encode(['status' => 'success']); exit;
    }

    if ($act === 'update_goal') {
        $stmt = $db->prepare("INSERT INTO okuma_hedefleri (yil, hedef) VALUES (?, ?) ON DUPLICATE KEY UPDATE hedef = ?");
        $stmt->execute([$_POST['year'], (int)$_POST['goal'], (int)$_POST['goal']]);
        echo json_encode(['status' => 'success']); exit;
    }
    if ($act === 'add') {
        $stmt = $db->prepare("INSERT INTO okuma_listesi (title, type, page_count, start_date, end_date, status) VALUES (?, ?, ?, ?, ?, ?)");
        $end = !empty($_POST['end_date']) ? $_POST['end_date'] : null;
        $status = ($end) ? 'finished' : 'reading'; 
        $stmt->execute([trim($_POST['title']), $_POST['type'], (int)$_POST['page_count'], $_POST['start_date'], $end, $status]);
        recordReadingLog($db, $_POST['start_date']); if($end) recordReadingLog($db, $end);
        header("Location: okuduklarim.php"); exit;
    }
    if ($act === 'delete') { $db->prepare("DELETE FROM okuma_listesi WHERE id = ?")->execute([$_POST['id']]); header("Location: okuduklarim.php#gecmis-bolumu"); exit; }
    if ($act === 'finish') {
        $db->prepare("UPDATE okuma_listesi SET end_date = ?, status = 'finished' WHERE id = ?")->execute([date('Y-m-d'), $_POST['id']]);
        recordReadingLog($db, date('Y-m-d')); header("Location: okuduklarim.php#gecmis-bolumu"); exit;
    }
    if ($act === 'edit') {
        $stmt = $db->prepare("UPDATE okuma_listesi SET title=?, type=?, page_count=?, start_date=?, end_date=?, status=? WHERE id=?");
        $end = !empty($_POST['end_date']) ? $_POST['end_date'] : null;
        $status = ($end) ? 'finished' : 'reading';
        $stmt->execute([trim($_POST['title']), $_POST['type'], (int)$_POST['page_count'], $_POST['start_date'], $end, $status, $_POST['id']]);
        header("Location: okuduklarim.php#gecmis-bolumu"); exit;
    }
    if ($act === 'add_inventory') {
        $k = mb_strtoupper(trim($_POST['kitap_adi']), 'UTF-8'); $y = mb_strtoupper(trim($_POST['yazar_adi']), 'UTF-8');
        $c = $db->prepare("SELECT id FROM ev_kitaplari WHERE kitap_adi = ? AND yazar_adi = ?"); $c->execute([$k, $y]);
        if ($c->rowCount() == 0) { $db->prepare("INSERT INTO ev_kitaplari (kitap_adi, yazar_adi) VALUES (?, ?)")->execute([$k, $y]); }
        header("Location: okuduklarim.php#kitaplik-bolumu"); exit;
    }
    if ($act === 'delete_inventory') { $db->prepare("DELETE FROM ev_kitaplari WHERE id = ?")->execute([$_POST['id']]); header("Location: okuduklarim.php#kitaplik-bolumu"); exit; }
}

// --- VERİ ÇEKME ---
$rows = $db->query("SELECT * FROM okuma_listesi ORDER BY CASE WHEN status = 'reading' THEN 1 ELSE 2 END, end_date DESC, start_date DESC")->fetchAll(PDO::FETCH_ASSOC);
$libraryData = $db->query("SELECT * FROM ev_kitaplari ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

// --- İSTATİSTİK ---
$stats = ['Kitap'=>['count'=>0,'pages'=>0], 'Dergi'=>['count'=>0,'pages'=>0], 'Gazete'=>['count'=>0,'pages'=>0]];
$monthlyBooks = array_fill(1, 12, 0); 
$monthlyMags = array_fill(1, 12, 0); 
$monthlyNews = array_fill(1, 12, 0); 
$thisYearBookCount = 0; $totalDays = 0; $finishedCount = 0; $totalPagesAll = 0; $daysElapsed = date('z') + 1; 

foreach ($rows as $r) {
    if ($r['status'] === 'finished') {
        $endY = date('Y', strtotime($r['end_date']));
        if ($endY == $currentYear) {
            $rawType = trim($r['type']); $typeLower = mb_strtolower($rawType, 'UTF-8');
            $statKey = 'Kitap';
            if (strpos($typeLower, 'dergi') !== false) { $statKey = 'Dergi'; }
            elseif (strpos($typeLower, 'gazete') !== false) { $statKey = 'Gazete'; }
            else { $statKey = 'Kitap'; }

            $stats[$statKey]['count']++; $stats[$statKey]['pages'] += (int)$r['page_count'];
            $m = (int)date('n', strtotime($r['end_date'])); 
            if ($statKey === 'Kitap') { $thisYearBookCount++; $monthlyBooks[$m]++; }
            elseif ($statKey === 'Dergi') { $monthlyMags[$m]++; }
            elseif ($statKey === 'Gazete') { $monthlyNews[$m]++; }
        }
        if ($r['start_date'] && $r['end_date']) { $diff = strtotime($r['end_date']) - strtotime($r['start_date']); $totalDays += round($diff / (60 * 60 * 24)); $finishedCount++; }
    }
    $totalPagesAll += (int)$r['page_count'];
}

// GENEL TOPLAMLAR (YILLIK)
$totalCountYear = $stats['Kitap']['count'] + $stats['Dergi']['count'] + $stats['Gazete']['count'];
$totalPagesYear = $stats['Kitap']['pages'] + $stats['Dergi']['pages'] + $stats['Gazete']['pages'];
$totalAvg = ($daysElapsed > 0) ? round($totalPagesYear / $daysElapsed, 1) : 0;

$avgFinishTime = ($finishedCount > 0) ? round($totalDays / $finishedCount) . " Gün" : "-";
$totalHours = round(($totalPagesAll * 2) / 60); 
$goalPercent = min(100, round(($thisYearBookCount / $targetGoal) * 100));

// --- ZİNCİR ---
$reqMonth = isset($_GET['m']) ? (int)$_GET['m'] : (int)date('m'); $reqYear = isset($_GET['y']) ? (int)$_GET['y'] : (int)date('Y');
$prevM = $reqMonth - 1; $prevY = $reqYear; if ($prevM < 1) { $prevM = 12; $prevY--; }
$nextM = $reqMonth + 1; $nextY = $reqYear; if ($nextM > 12) { $nextM = 1; $nextY++; }
$trMonths = [1=>'Ocak', 2=>'Şubat', 3=>'Mart', 4=>'Nisan', 5=>'Mayıs', 6=>'Haziran', 7=>'Temmuz', 8=>'Ağustos', 9=>'Eylül', 10=>'Ekim', 11=>'Kasım', 12=>'Aralık'];
$daysInMonth = cal_days_in_month(CAL_GREGORIAN, $reqMonth, $reqYear);
$firstDayOfMonth = date('N', strtotime("$reqYear-$reqMonth-01"));
$logsRaw = $db->query("SELECT tarih FROM okuma_loglari WHERE MONTH(tarih) = '$reqMonth' AND YEAR(tarih) = '$reqYear'")->fetchAll(PDO::FETCH_COLUMN);
$logs = array_map(function($d) { return date('Y-m-d', strtotime($d)); }, $logsRaw);

$currentStreak = calculateRealStreak($db);
$bestStreak = calculateBestStreak($db);
$isReadToday = $db->query("SELECT COUNT(*) FROM okuma_loglari WHERE tarih = '$todayDate'")->fetchColumn() > 0;
$readDaysYear = $db->query("SELECT COUNT(DISTINCT tarih) FROM okuma_loglari WHERE YEAR(tarih) = '$currentYear'")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Okumalarım</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>

    <style>
        body { font-family: 'Segoe UI', sans-serif; background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%); padding: 20px 10px; color: #334155; margin:0; }
        .container { max-width: 950px; margin: 0 auto; padding-bottom: 50px; }
        .top-nav { max-width: 950px; margin: 0 auto 15px auto; display: flex; align-items: center; }
        .back-btn { text-decoration: none; color: #334155; font-weight: 700; display: flex; align-items: center; gap: 8px; background: rgba(255,255,255,0.8); padding: 8px 15px; border-radius: 8px; transition: 0.2s; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
        .back-btn:hover { background: #fff; transform: translateX(-3px); }
        .card-std { background: #fff; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; margin-bottom: 25px; overflow: hidden; }
        .theme-header-bg { background: linear-gradient(135deg, #1e293b, #334155); color: #fff; padding: 15px 20px; font-weight: 700; display: flex; justify-content: space-between; align-items: center; cursor: pointer; transition: opacity 0.2s; }
        .accordion-content { display: none; } .accordion-content.open { display: block !important; animation: fadeIn 0.3s ease; } .rotate-icon { transform: rotate(-180deg); }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(-5px); } to { opacity: 1; transform: translateY(0); } }

        /* DETAYLI ANALİZ GRID (4 SÜTUN) */
        .stats-grid-container { display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; padding: 20px; }
        .stat-card-detail { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 15px 10px; text-align: center; box-shadow: 0 2px 10px rgba(0,0,0,0.03); transition: 0.2s; display:flex; flex-direction:column; justify-content:center; }
        .stat-card-detail:hover { transform: translateY(-3px); border-color: #cbd5e1; }
        .sc-icon { font-size: 1.8rem; margin-bottom: 8px; display: inline-block; }
        .sc-title { font-weight: 800; font-size: 1rem; color: #334155; margin-bottom: 12px; border-bottom: 2px solid #f1f5f9; padding-bottom: 5px; display: block; }
        .sc-row { display: flex; justify-content: space-between; margin-bottom: 6px; font-size: 0.85rem; color: #64748b; }
        .sc-val { font-weight: 700; color: #1e293b; }

        .streak-content-layout { display: flex; flex-wrap: wrap; align-items: stretch; }
        .streak-stats-col { flex: 1; min-width: 300px; border-right: 1px solid #f1f5f9; box-sizing: border-box; }
        .streak-cal-col { flex: 1; min-width: 300px; box-sizing: border-box; }
        .analytics-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; padding: 20px; height: 100%; box-sizing: border-box; }
        .stat-box { padding: 15px 10px; background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; text-align: center; display: flex; flex-direction: column; justify-content: center; align-items: center; box-shadow: 0 4px 6px rgba(0,0,0,0.02); min-height: 90px; }
        .stat-icon { font-size: 1.5rem; color: #6366f1; margin-bottom: 5px; opacity: 0.8; }
        .stat-val { font-size: 1.3rem; font-weight: 800; color: #334155; margin-bottom: 2px; }
        .stat-label { font-size: 0.7rem; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px; }
        
        .calendar-wrapper { padding: 20px; background: #fff; height: 100%; box-sizing: border-box; display: flex; flex-direction: column; align-items: center; justify-content: center; }
        .cal-header { display: flex; align-items: center; justify-content: space-between; width: 100%; max-width: 320px; margin-bottom: 15px; font-weight: 800; color: #334155; text-transform: uppercase; letter-spacing: 1px; }
        .cal-nav-btn { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 50%; width: 35px; height: 35px; display: flex; align-items: center; justify-content: center; color: #64748b; text-decoration: none; }
        .calendar-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 5px; max-width: 320px; width: 100%; }
        .cal-day { aspect-ratio: 1; display: flex; align-items: center; justify-content: center; border-radius: 6px; font-size: 0.85rem; background: #f8fafc; border:1px solid #f1f5f9; font-weight: 600; color: #64748b; cursor: pointer; transition: 0.2s; }
        .cal-day:hover { background: #eef2ff; border-color: #6366f1; }
        .cal-day.active { background: #475569; color: #fff; border-color: #334155; } .cal-day.today { border: 2px solid #ea580c; color: #ea580c; font-weight: 800; background: #fff7ed; }

        .form-body { padding: 20px; }
        input, select { width: 100%; padding: 12px; margin-bottom: 15px; border: 1px solid #cbd5e1; border-radius: 8px; box-sizing: border-box; }
        .btn { width: 100%; padding: 12px; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; color: #fff; background: #475569; transition: background 0.2s; } .btn:hover { background: #334155; }

        .list-container { padding: 20px; background: #fff; }
        .item-row { display: flex; justify-content: space-between; align-items: center; padding: 15px; margin-bottom: 10px; background: #fff; border-radius: 8px; border: 1px solid #e2e8f0; flex-wrap: wrap; }
        .item-row.reading { border-left: 5px solid #475569; }
        .item-row.finished { border-left: 5px solid #10b981; background-color: #fcfcfc; opacity: 0.9; }
        .item-title { font-weight: 800; color: #334155; font-size: 1rem; display: block; margin-bottom: 5px;}
        .badge-std { background: #f1f5f9; color: #334155; padding: 2px 6px; border-radius: 4px; font-size: 0.7rem; font-weight: bold; }
        .btn-icon { width: 34px; height: 34px; padding: 0; display: flex; align-items: center; justify-content: center; background: #f1f5f9; border: 1px solid #e2e8f0; border-radius:6px; cursor: pointer; font-size: 0.9rem; color: #334155; }
        
        .header-btn { padding: 6px 16px; border-radius: 20px; border: none; font-weight: 800; font-size: 0.7rem; cursor: pointer; margin-left: 5px; }
        .btn-status-do { background-color: #f1f5f9; color: #334155; } .btn-status-undo { background-color: #fca5a5; color: #7f1d1d; }
        .btn-export { background: #16a34a; color: #fff; } .btn-export:hover { background: #15803d; }
        .btn-export-pdf { background: #dc2626; color: #fff; } .btn-export-pdf:hover { background: #b91c1c; }

        .lib-search-box { padding: 15px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
        .lib-scroll-area { max-height: 400px; overflow-y: auto; }
        .lib-row { border-left: 4px solid #6366f1; padding: 12px 15px; }

        .modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); backdrop-filter: blur(3px); align-items: center; justify-content: center; }
        .modal-content { background-color: #fff; border-radius: 12px; width: 90%; max-width: 500px; box-shadow: 0 10px 25px rgba(0,0,0,0.2); }
        .modal-header { padding: 15px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; font-weight: bold; border-radius: 12px 12px 0 0; }
        
        .actions { display: flex; gap: 5px; } 

        @media (max-width: 900px) { .stats-grid-container { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 650px) {
            .streak-content-layout { flex-direction: column; }
            .streak-stats-col { border-right: none; border-bottom: 1px solid #f1f5f9; min-width: 100%; }
            .streak-cal-col { min-width: 100%; border-top: 1px solid #f1f5f9; }
            .stats-grid-container { grid-template-columns: 1fr; }
            .item-row { flex-direction: column; align-items: flex-start; gap: 10px; }
            .actions { width: 100%; justify-content: flex-start; }
        }
    </style>
</head>
<body>

<div class="top-nav"><a href="index.php" class="back-btn"><i class="fas fa-arrow-left"></i> Ana Sayfa</a></div>

<div class="container">
    
    <div class="card-std" id="zincir-bolumu">
        <div class="theme-header-bg" onclick="toggleAccordion(this)">
            <div style="display:flex; align-items:center; gap:10px;"><i class="fas fa-fire"></i> <span id="streak-display"><?=$currentStreak?> GÜN ZİNCİR</span></div>
            <div style="display:flex; align-items:center; gap:15px; margin-left:auto; margin-right:15px;" onclick="event.stopPropagation()">
                <div id="streak-status-icon">
                    <?php if($isReadToday): ?> <i class="fas fa-check-circle" style="color:#4ade80; font-size:1.5rem;"></i>
                    <?php else: ?> <i class="far fa-circle" style="color:#cbd5e1; font-size:1.5rem;"></i> <?php endif; ?>
                </div>
                <button id="btn-streak-toggle" class="header-btn <?=$isReadToday?'btn-status-undo':'btn-status-do'?>" onclick="toggleStreak()">
                    <?=$isReadToday?'İPTAL':'OKUDUM'?>
                </button>
            </div>
            <i class="fas fa-chevron-down accordion-icon"></i>
        </div>
        <div class="accordion-content open">
            <div class="streak-content-layout">
                <div class="streak-stats-col">
                    <div class="analytics-grid">
                        <div class="stat-box"><i class="fas fa-trophy stat-icon"></i><div class="stat-val"><?=$bestStreak?> Gün</div><div class="stat-label">REKOR</div></div>
                        <div class="stat-box"><i class="fas fa-hourglass-half stat-icon"></i><div class="stat-val"><?=$totalHours?> Saat</div><div class="stat-label">TOPLAM</div></div>
                        <div class="stat-box"><i class="fas fa-stopwatch stat-icon"></i><div class="stat-val"><?=$avgFinishTime?></div><div class="stat-label">ORT. BİTİRME</div></div>
                        <div class="stat-box"><i class="fas fa-calendar-check stat-icon"></i><div class="stat-val"><?=$readDaysYear?> Gün</div><div class="stat-label">BU YIL OKUMA</div></div>
                    </div>
                </div>
                <div class="streak-cal-col">
                    <div class="calendar-wrapper">
                        <div class="cal-header">
                            <a href="?m=<?=$prevM?>&y=<?=$prevY?>#zincir-bolumu" class="cal-nav-btn"><i class="fas fa-chevron-left"></i></a>
                            <span><?=$trMonths[$reqMonth]?> <?=$reqYear?></span>
                            <a href="?m=<?=$nextM?>&y=<?=$nextY?>#zincir-bolumu" class="cal-nav-btn"><i class="fas fa-chevron-right"></i></a>
                        </div>
                        <div class="calendar-grid">
                            <?php for ($i = 1; $i < $firstDayOfMonth; $i++) { echo "<div></div>"; } for ($d = 1; $d <= $daysInMonth; $d++) { $checkDate = date('Y-m-d', strtotime("$reqYear-$reqMonth-$d")); $isActive = in_array($checkDate, $logs) ? 'active' : ''; $isToday = ($checkDate == $todayDate) ? 'today' : ''; echo "<div class='cal-day $isActive $isToday' onclick=\"toggleDay('$checkDate')\" title='Durumu Değiştir'>$d</div>"; } ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card-std">
        <div class="theme-header-bg" onclick="toggleAccordion(this)">
            <span><i class="fas fa-chart-bar"></i> DETAYLI ANALİZ</span>
            <i class="fas fa-chevron-down accordion-icon"></i>
        </div>
        <div class="accordion-content">
            <div class="stats-grid-container">
                <div class="stat-card-detail" style="border-top: 4px solid #10b981;">
                    <span class="sc-icon">📚</span><span class="sc-title">KİTAP</span>
                    <div class="sc-row"><span>Biten:</span> <span class="sc-val"><?=$stats['Kitap']['count']?> Adet</span></div>
                    <div class="sc-row"><span>Sayfa:</span> <span class="sc-val"><?=number_format($stats['Kitap']['pages'],0,',','.')?></span></div>
                    <div class="sc-row"><span>Günlük Ort:</span> <span class="sc-val"><?=($daysElapsed>0?round($stats['Kitap']['pages']/$daysElapsed,1):0)?></span></div>
                </div>
                <div class="stat-card-detail" style="border-top: 4px solid #3b82f6;">
                    <span class="sc-icon">📑</span><span class="sc-title">DERGİ</span>
                    <div class="sc-row"><span>Biten:</span> <span class="sc-val"><?=$stats['Dergi']['count']?> Adet</span></div>
                    <div class="sc-row"><span>Sayfa:</span> <span class="sc-val"><?=number_format($stats['Dergi']['pages'],0,',','.')?></span></div>
                    <div class="sc-row"><span>Günlük Ort:</span> <span class="sc-val"><?=($daysElapsed>0?round($stats['Dergi']['pages']/$daysElapsed,1):0)?></span></div>
                </div>
                <div class="stat-card-detail" style="border-top: 4px solid #f97316;">
                    <span class="sc-icon">📰</span><span class="sc-title">GAZETE</span>
                    <div class="sc-row"><span>Biten:</span> <span class="sc-val"><?=$stats['Gazete']['count']?> Adet</span></div>
                    <div class="sc-row"><span>Sayfa:</span> <span class="sc-val"><?=number_format($stats['Gazete']['pages'],0,',','.')?></span></div>
                    <div class="sc-row"><span>Günlük Ort:</span> <span class="sc-val"><?=($daysElapsed>0?round($stats['Gazete']['pages']/$daysElapsed,1):0)?></span></div>
                </div>
                <div class="stat-card-detail" style="border-top: 4px solid #8b5cf6;">
                    <span class="sc-icon">∑</span><span class="sc-title">TOPLAM</span>
                    <div class="sc-row"><span>Biten:</span> <span class="sc-val"><?=$totalCountYear?> Adet</span></div>
                    <div class="sc-row"><span>Sayfa:</span> <span class="sc-val"><?=number_format($totalPagesYear,0,',','.')?></span></div>
                    <div class="sc-row"><span>Günlük Ort:</span> <span class="sc-val"><?=$totalAvg?></span></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card-std">
        <div class="theme-header-bg" onclick="toggleAccordion(this)">
            <span><i class="fas fa-plus-circle"></i> YENİ OKUMA EKLE</span>
            <i class="fas fa-chevron-down accordion-icon"></i>
        </div>
        <div class="accordion-content">
            <div class="form-body">
                <form method="POST">
                    <input type="hidden" name="action" value="add">
                    <label>ESER ADI</label><input type="text" name="title" required>
                    <div style="display:flex; gap:10px;">
                        <div style="flex:1;"><label>TÜR</label><select name="type"><option value="Kitap">Kitap</option><option value="Dergi">Dergi</option><option value="Gazete">Gazete</option></select></div>
                        <div style="flex:1;"><label>SAYFA</label><input type="number" name="page_count" required></div>
                    </div>
                    <div style="display:flex; gap:10px;">
                        <div style="flex:1;"><label>BAŞLAMA</label><input type="date" name="start_date" value="<?=date('Y-m-d')?>" required></div>
                        <div style="flex:1;"><label>BİTİŞ</label><input type="date" name="end_date"></div>
                    </div>
                    <button type="submit" class="btn">KAYDET</button>
                </form>
            </div>
        </div>
    </div>

    <div class="card-std">
        <div class="theme-header-bg" onclick="toggleAccordion(this)">
            <span><i class="fas fa-chart-pie"></i> DURUM (<?=$thisYearBookCount?>/<?=$targetGoal?>)</span>
            <i class="fas fa-chevron-down accordion-icon"></i>
        </div>
        <div class="accordion-content">
            <div style="padding:20px;">
                <div style="background:#e2e8f0; height:20px; border-radius:10px; overflow:hidden;"><div style="width:<?=$goalPercent?>%; height:100%; background:#10b981;"></div></div>
                <div style="display:flex; justify-content:space-between; margin-top:5px; font-size:0.8rem; color:#64748b;"><span>Hedef: <?=$targetGoal?> Kitap</span><span style="cursor:pointer; color:#6366f1;" onclick="changeGoal()">Hedefi Düzenle</span></div>
                <div style="height:250px; margin-top:20px;"><canvas id="monthlyChart"></canvas></div>
            </div>
        </div>
    </div>

    <div class="card-std" id="gecmis-bolumu">
        <div class="theme-header-bg" onclick="toggleAccordion(this)">
            <div style="display:flex; align-items:center; gap:10px;">
                <span><i class="fas fa-history"></i> OKUMA GEÇMİŞİ</span>
                <div class="actions">
                    <button type="button" class="header-btn btn-export" onclick="exportToExcel(event)" title="Excel İndir"><i class="fas fa-file-excel"></i> XLS</button>
                    <button type="button" class="header-btn btn-export-pdf" onclick="exportToPDF(event)" title="PDF Yazdır"><i class="fas fa-print"></i> PDF</button>
                </div>
            </div>
            <i class="fas fa-chevron-down accordion-icon"></i>
        </div>
        <div class="accordion-content">
            <div class="lib-search-box"><input type="text" id="historySearch" placeholder="Geçmişte ara..." onkeyup="filterHistory()" style="margin-bottom:0;"></div>
            <div class="list-container">
                <?php foreach($rows as $item): ?>
                    <div class="item-row history-row <?=$item['status']?>">
                        <div class="item-info">
                            <span class="item-title"><?=$item['title']?></span>
                            <div style="font-size:0.8rem; color:#64748b;">
                                <span class="badge-std" data-type><?=$item['type']?></span> • <span data-page><?=$item['page_count']?></span> syf • 
                                <span data-start><?=date('d.m.Y', strtotime($item['start_date']))?></span> 
                                <span data-end><?=$item['end_date'] ? ' - '.date('d.m.Y', strtotime($item['end_date'])) : ' (Okunuyor)'?></span>
                            </div>
                        </div>
                        <div class="actions">
                            <?php if($item['status'] == 'reading'): ?>
                                <form method="POST" style="display:inline;"><input type="hidden" name="action" value="finish"><input type="hidden" name="id" value="<?=$item['id']?>"><button class="btn-icon"><i class="fas fa-check"></i></button></form>
                            <?php endif; ?>
                            <button class="btn-icon" onclick='openEditModal(<?=json_encode($item)?>)'><i class="fas fa-pen"></i></button>
                            <form method="POST" onsubmit="return confirm('Silinsin mi?');" style="display:inline;"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$item['id']?>"><button class="btn-icon"><i class="fas fa-trash"></i></button></form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="card-std" id="kitaplik-bolumu">
        <div class="theme-header-bg" onclick="toggleAccordion(this)">
            <span><i class="fas fa-book"></i> EV KİTAPLIĞI</span>
            <i class="fas fa-chevron-down accordion-icon"></i>
        </div>
        <div class="accordion-content">
            <div class="lib-search-box">
                <input type="text" id="libSearch" placeholder="Kitaplıkta ara..." onkeyup="filterLibrary()" style="margin-bottom:10px;">
                <form method="POST" style="display:flex; gap:10px; margin:0;">
                    <input type="hidden" name="action" value="add_inventory">
                    <input type="text" name="kitap_adi" placeholder="Kitap Adı" required style="margin:0; flex:2;">
                    <input type="text" name="yazar_adi" placeholder="Yazar Adı" style="margin:0; flex:1;">
                    <button type="submit" class="btn" style="width:auto; padding:0 20px;"><i class="fas fa-plus"></i></button>
                </form>
            </div>
            <div class="list-container lib-scroll-area" id="libList">
                <?php foreach($libraryData as $lib): ?>
                    <div class="item-row lib-row">
                        <div class="item-info"><span class="item-title"><?=$lib['kitap_adi']?></span><div style="font-size:0.8rem; color:#64748b;"><i class="fas fa-pen-nib"></i> <?=$lib['yazar_adi'] ? $lib['yazar_adi'] : 'Yazar Belirtilmemiş'?></div></div>
                        <div class="actions"><form method="POST" onsubmit="return confirm('Silinsin mi?');"><input type="hidden" name="action" value="delete_inventory"><input type="hidden" name="id" value="<?=$lib['id']?>"><button class="btn-icon" style="color:#ef4444;"><i class="fas fa-trash"></i></button></form></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

</div>

<div id="editModal" class="modal">
    <div class="modal-content">
        <div class="modal-header"><span>DÜZENLE</span> <span onclick="closeEditModal()" style="cursor:pointer;">&times;</span></div>
        <div class="form-body">
            <form method="POST">
                <input type="hidden" name="action" value="edit"><input type="hidden" name="id" id="edit_id">
                <label>ESER ADI</label><input type="text" name="title" id="edit_title" required>
                <div style="display:flex; gap:10px;">
                    <div style="flex:1;"><label>TÜR</label><select name="type" id="edit_type"><option value="Kitap">Kitap</option><option value="Dergi">Dergi</option><option value="Gazete">Gazete</option></select></div>
                    <div style="flex:1;"><label>SAYFA</label><input type="number" name="page_count" id="edit_page_count" required></div>
                </div>
                <div style="display:flex; gap:10px;">
                    <div style="flex:1;"><label>BAŞLAMA</label><input type="date" name="start_date" id="edit_start_date" required></div>
                    <div style="flex:1;"><label>BİTİŞ</label><input type="date" name="end_date" id="edit_end_date"></div>
                </div>
                <button type="submit" class="btn">GÜNCELLE</button>
            </form>
        </div>
    </div>
</div>

<script>
    // AJAX: ZİNCİR
    function toggleStreak() {
        const btn = document.getElementById('btn-streak-toggle');
        const iconContainer = document.getElementById('streak-status-icon');
        const currentType = btn.innerText === 'OKUDUM' ? 'do' : 'undo';
        if(currentType === 'do') { btn.innerText = 'İPTAL'; btn.className = 'header-btn btn-status-undo'; iconContainer.innerHTML = '<i class="fas fa-check-circle" style="color:#4ade80; font-size:1.5rem;"></i>'; } 
        else { btn.innerText = 'OKUDUM'; btn.className = 'header-btn btn-status-do'; iconContainer.innerHTML = '<i class="far fa-circle" style="color:#cbd5e1; font-size:1.5rem;"></i>'; }
        const fd = new FormData(); fd.append('action', 'ajax_streak_toggle'); fd.append('type', currentType);
        fetch('okuduklarim.php', {method:'POST', body:fd}).then(r=>r.json()).then(d => { if(d.status === 'success') { document.getElementById('streak-display').innerText = d.new_streak + ' GÜN ZİNCİR'; } });
    }

    // AJAX: GÜN
    function toggleDay(date) {
        if(confirm(date + ' tarihi için durumu değiştirmek istiyor musun?')) {
            const fd = new FormData(); fd.append('action', 'toggle_day'); fd.append('date', date);
            fetch('okuduklarim.php', {method:'POST', body:fd}).then(r=>r.json()).then(d=>{ location.reload(); });
        }
    }

    function toggleAccordion(el) { el.nextElementSibling.classList.toggle('open'); el.querySelector('.accordion-icon').classList.toggle('rotate-icon'); }
    function changeGoal() { const g = prompt("Yeni yıllık hedefiniz:", <?=$targetGoal?>); if(g) { const fd=new FormData(); fd.append('action','update_goal'); fd.append('year',<?=$currentYear?>); fd.append('goal',g); fetch('okuduklarim.php',{method:'POST',body:fd}).then(r=>r.json()).then(d=>{location.reload();}); } }
    function filterLibrary() { const term = document.getElementById('libSearch').value.toLowerCase(); document.querySelectorAll('.lib-row').forEach(row => { row.style.display = row.innerText.toLowerCase().includes(term) ? 'flex' : 'none'; }); }
    function filterHistory() { const term = document.getElementById('historySearch').value.toLowerCase(); document.querySelectorAll('.history-row').forEach(row => { row.style.display = row.innerText.toLowerCase().includes(term) ? 'flex' : 'none'; }); }

    function exportToExcel(e) { e.stopPropagation(); var data = [["Başlık", "Tür", "Sayfa", "Başlangıç", "Bitiş", "Durum"]]; document.querySelectorAll('.history-row').forEach(row => { var title = row.querySelector('.item-title').innerText; var type = row.querySelector('[data-type]').innerText; var page = row.querySelector('[data-page]').innerText; var start = row.querySelector('[data-start]').innerText; var endText = row.querySelector('[data-end]').innerText; var end = endText.includes('Okunuyor') ? '' : endText.replace(' - ', ''); var status = row.classList.contains('finished') ? 'Bitti' : 'Okunuyor'; data.push([title, type, page, start, end, status]); }); var wb = XLSX.utils.book_new(); var ws = XLSX.utils.aoa_to_sheet(data); XLSX.utils.book_append_sheet(wb, ws, "Okuma Listesi"); XLSX.writeFile(wb, "Okumalarim_<?=$currentYear?>.xlsx"); }

    function exportToPDF(e) {
        e.stopPropagation();
        
        var dd = {
            content: [
                { text: 'Okuma Geçmişi (<?=$currentYear?>)', style: 'header' },
                { text: 'Oluşturulma Tarihi: ' + new Date().toLocaleDateString('tr-TR'), style: 'subheader' },
                {
                    table: {
                        headerRows: 1,
                        widths: ['*', 'auto', 'auto', 'auto', 'auto', 'auto'],
                        body: [
                            [
                                { text: 'Başlık', style: 'tableHeader' }, 
                                { text: 'Tür', style: 'tableHeader' }, 
                                { text: 'Sayfa', style: 'tableHeader' },
                                { text: 'Başlangıç', style: 'tableHeader' },
                                { text: 'Bitiş', style: 'tableHeader' },
                                { text: 'Durum', style: 'tableHeader' }
                            ]
                        ]
                    }
                }
            ],
            styles: {
                header: { fontSize: 18, bold: true, margin: [0, 0, 0, 10] },
                subheader: { fontSize: 10, margin: [0, 0, 0, 20], color: 'gray' },
                tableHeader: { bold: true, fontSize: 11, color: 'black', fillColor: '#f1f5f9' },
                cell: { fontSize: 10 }
            },
            defaultStyle: { font: 'Roboto' }
        };

        document.querySelectorAll('.history-row').forEach(row => {
            var title = row.querySelector('.item-title').innerText;
            var type = row.querySelector('[data-type]').innerText;
            var page = row.querySelector('[data-page]').innerText;
            var start = row.querySelector('[data-start]').innerText;
            var endText = row.querySelector('[data-end]').innerText;
            var end = endText.includes('Okunuyor') ? '-' : endText.replace(' - ', '').trim();
            var status = row.classList.contains('finished') ? 'Bitti' : 'Okunuyor';
            
            dd.content[2].table.body.push([
                { text: title, style: 'cell' },
                { text: type, style: 'cell' },
                { text: page, style: 'cell' },
                { text: start, style: 'cell' },
                { text: end, style: 'cell' },
                { text: status, style: 'cell' }
            ]);
        });

        // Direkt yazdırma ekranını aç
        pdfMake.createPdf(dd).print();
    }

    function openEditModal(data) { document.getElementById('edit_id').value = data.id; document.getElementById('edit_title').value = data.title; document.getElementById('edit_page_count').value = data.page_count; document.getElementById('edit_type').value = data.type; document.getElementById('edit_start_date').value = data.start_date; document.getElementById('edit_end_date').value = data.end_date ? data.end_date : ''; document.getElementById('editModal').style.display = 'flex'; }
    function closeEditModal() { document.getElementById('editModal').style.display = 'none'; }
    window.onclick = function(e) { if(e.target == document.getElementById('editModal')) closeEditModal(); }

    const ctx = document.getElementById('monthlyChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: ['Oca','Şub','Mar','Nis','May','Haz','Tem','Ağu','Eyl','Eki','Kas','Ara'],
            datasets: [
                { label: 'Kitap', data: <?=json_encode(array_values($monthlyBooks))?>, borderColor: '#10b981', backgroundColor: '#10b981', fill: false, tension: 0.3, pointRadius: 5, borderWidth: 3 },
                { label: 'Dergi', data: <?=json_encode(array_values($monthlyMags))?>, borderColor: '#3b82f6', backgroundColor: '#3b82f6', fill: false, tension: 0.3, pointRadius: 5, borderWidth: 3 },
                { label: 'Gazete', data: <?=json_encode(array_values($monthlyNews))?>, borderColor: '#f97316', backgroundColor: '#f97316', fill: false, tension: 0.3, pointRadius: 5, borderWidth: 3 }
            ]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
    });
    
    document.addEventListener("DOMContentLoaded", function() {
        if (new URLSearchParams(window.location.search).has('m')) {
            const z = document.querySelector('#zincir-bolumu .theme-header-bg');
            if (z && !z.nextElementSibling.classList.contains('open')) toggleAccordion(z);
        }
    });
</script>
</body>
</html>