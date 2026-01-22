<?php
// gunluk.php - Zen Modu Full Screen & Buton Düzenlemeleri
ob_start();

include 'baglanti.php';

// --- GÜVENLİK ---
if (!isset($_COOKIE['giris_izni'])) {
    if(isset($_POST['ajax_action'])) { echo json_encode(['status'=>'error', 'msg'=>'Oturum kapalı']); exit; }
    header("Location: giris.php");
    exit;
}

$db->exec("SET NAMES 'utf8mb4'");
set_time_limit(300);
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);

// --- EXPORT MODÜLÜ ---
if (isset($_GET['export_mode'])) {
    $mode = $_GET['export_mode'];
    $sql = "SELECT * FROM gunlukler ORDER BY tarih ASC";
    $rows = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    if ($mode === 'excel') {
        header("Content-Type: application/vnd.ms-excel; charset=utf-8");
        header("Content-Disposition: attachment; filename=gunluk_arsivi_".date('Ymd').".xls");
        echo "\xEF\xBB\xBF"; 
        echo "<table border='1'><thead><tr style='background:#f0f0f0;'><th>Tarih</th><th>İçerik</th><th>Kilo</th><th>Alışkanlıklar</th><th>Görevler</th></tr></thead><tbody>";
        foreach($rows as $r) {
            $meta = json_decode($r['meta_data'] ?? '{}', true);
            $habits = implode(", ", $meta['habits'] ?? []);
            $habits = str_replace(['? Kitap', '? Yürüyüş', '? Film', '? Dizi'], ['📚 Kitap', '🚶 Yürüyüş', '🎬 Film', '📺 Dizi'], $habits);
            $todos = []; if(!empty($meta['todos'])) foreach($meta['todos'] as $t) $todos[] = ($t['done']?'[x] ':'[ ] ').$t['text'];
            echo "<tr><td>{$r['tarih']}</td><td>{$r['icerik']}</td><td>".($meta['metrics']['kilo']??'-')."</td><td>{$habits}</td><td>".implode(" | ", $todos)."</td></tr>";
        }
        echo "</tbody></table>"; exit;
    }

    if ($mode === 'print') {
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Günlük Dökümü</title><style>@page{size:A4;margin:15mm;}body{font-family:"Segoe UI",sans-serif;font-size:11pt;line-height:1.5;color:#333;}.entry{margin-bottom:20px;border-bottom:1px solid #eee;padding-bottom:15px;page-break-inside:avoid;}.header{display:flex;justify-content:space-between;margin-bottom:8px;border-bottom:1px dashed #ccc;padding-bottom:5px;}.date{font-weight:bold;color:#1e293b;font-size:1.1em;}.meta{font-size:0.85em;color:#64748b;}.content{white-space:pre-wrap;text-align:justify;}h1{text-align:center;font-size:16pt;margin-bottom:30px;color:#1e293b;}</style></head><body onload="window.print()"><h1>Günlük Kayıtlarım</h1>';
        foreach($rows as $r) {
            setlocale(LC_TIME, 'tr_TR.UTF-8');
            $t = date('d.m.Y', strtotime($r['tarih']));
            $meta = json_decode($r['meta_data'] ?? '{}', true);
            $info = []; 
            if(!empty($meta['metrics']['kilo'])) $info[] = "⚖️ ".$meta['metrics']['kilo']."kg";
            if(!empty($meta['habits'])) {
                $fixedHabits = str_replace(['? Kitap', '? Yürüyüş', '? Film', '? Dizi'], ['📚 Kitap', '🚶 Yürüyüş', '🎬 Film', '📺 Dizi'], $meta['habits']);
                $info[] = implode(", ", $fixedHabits);
            }
            $clean = preg_replace('/\*\*(.*?)\*\*/', '<b>$1</b>', $r['icerik']);
            echo "<div class='entry'><div class='header'><span class='date'>$t</span><span class='meta'>".implode(" | ", $info)."</span></div><div class='content'>$clean</div></div>";
        }
        echo '</body></html>'; exit;
    }
}

// --- AJAX İŞLEMLERİ ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json');
    $action = $_POST['ajax_action'];
    try {
        if ($action === 'add') {
            $tarih = $_POST['tarih']; $icerik = trim($_POST['icerik']); $newMeta = json_decode($_POST['meta_data'], true);
            $check = $db->prepare("SELECT * FROM gunlukler WHERE tarih = ?"); $check->execute([$tarih]); $exist = $check->fetch(PDO::FETCH_ASSOC);
            if ($exist) {
                $mergedContent = $exist['icerik'];
                if (!empty($icerik)) { if(!empty($mergedContent)) $mergedContent .= "\n\n--- ".date("H:i")." ---\n"; $mergedContent .= $icerik; }
                $oldMeta = json_decode($exist['meta_data'], true) ?? [];
                $mergedHabits = array_unique(array_merge($oldMeta['habits']??[], $newMeta['habits']??[]));
                $mergedTodos = array_merge($oldMeta['todos']??[], $newMeta['todos']??[]);
                $mergedMetrics = $oldMeta['metrics']??[];
                if(!empty($newMeta['metrics']['kilo'])) $mergedMetrics['kilo'] = $newMeta['metrics']['kilo'];
                $finalMeta = json_encode(['habits' => array_values($mergedHabits),'todos' => $mergedTodos,'metrics' => $mergedMetrics], JSON_UNESCAPED_UNICODE);
                $db->prepare("UPDATE gunlukler SET icerik=?, meta_data=? WHERE id=?")->execute([$mergedContent, $finalMeta, $exist['id']]);
                echo json_encode(['status'=>'success', 'msg'=>'Günlük güncellendi.']);
            } else {
                $db->prepare("INSERT INTO gunlukler (tarih, icerik, meta_data) VALUES (?, ?, ?)")->execute([$tarih, $icerik, $_POST['meta_data']]);
                echo json_encode(['status'=>'success', 'msg'=>'Günlük kaydedildi.']);
            } exit;
        }
        if ($action === 'update') { $db->prepare("UPDATE gunlukler SET tarih=?, icerik=?, meta_data=? WHERE id=?")->execute([$_POST['tarih'], trim($_POST['icerik']), $_POST['meta_data'], $_POST['id']]); echo json_encode(['status'=>'success', 'msg'=>'Güncellendi.']); exit; }
        if ($action === 'delete') { $db->prepare("DELETE FROM gunlukler WHERE id=?")->execute([$_POST['id']]); echo json_encode(['status'=>'success', 'msg'=>'Silindi.']); exit; }
        if ($action === 'get_data') {
            $year = $_POST['year']; $sql = "SELECT * FROM gunlukler "; $p = [];
            if ($year !== 'all') { $sql .= "WHERE YEAR(tarih) = ? "; $p[] = $year; }
            $sql .= "ORDER BY tarih DESC";
            $stmt = $db->prepare($sql); $stmt->execute($p);
            $list = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $years = $db->query("SELECT DISTINCT YEAR(tarih) FROM gunlukler ORDER BY 1 DESC")->fetchAll(PDO::FETCH_COLUMN);
            echo json_encode(['status'=>'success', 'list'=>$list, 'years'=>$years]); exit;
        }
    } catch (Exception $e) { echo json_encode(['status'=>'error', 'msg'=>$e->getMessage()]); exit; }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gelişmiş Günlük</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        /* ANA TEMA */
        body { font-family: 'Segoe UI', sans-serif; background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%); padding: 20px 10px; color: #334155; margin: 0; min-height: 100vh; }
        .top-nav { max-width: 900px; margin: 0 auto 15px auto; display: flex; align-items: center; }
        .back-btn { text-decoration: none; color: #334155; font-weight: 700; display: flex; align-items: center; gap: 8px; background: rgba(255,255,255,0.8); padding: 8px 15px; border-radius: 8px; transition: 0.2s; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
        .container { max-width: 900px; margin: 0 auto; padding-bottom: 50px; }
        .card-std { border: none; border-radius: 12px; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1); background: rgba(255, 255, 255, 0.98); margin-bottom: 20px; overflow: hidden; border: 1px solid rgba(255,255,255,0.5); }
        .theme-header-bg { background: linear-gradient(135deg, #1e293b, #334155); color: #fff; padding: 0 20px; font-weight: 600; display: flex; justify-content: space-between; align-items: center; height: 50px; cursor: pointer; user-select: none; }
        .header-right { display: flex; align-items: center; gap: 12px; }
        .year-select { padding: 4px 10px; border-radius: 6px; border: none; font-weight: 600; color: #1e293b; background: #fff; outline: none; font-size: 0.9rem; cursor:pointer;}
        .accordion-content { display: none; } .accordion-content.open { display: block; animation: fadeIn 0.3s ease; } .rotate-icon { transform: rotate(-180deg); transition: transform 0.3s; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(-5px); } to { opacity: 1; transform: translateY(0); } }
        .form-body { padding: 20px; }
        input, textarea { width: 100%; padding: 12px; margin-bottom: 15px; border: 1px solid #e2e8f0 !important; border-radius: 8px !important; background: #f8fafc; transition: all 0.2s ease; box-sizing: border-box; font-size: 1rem; font-family: inherit; color: #334155; }
        input:focus, textarea:focus { border-color: #6366f1 !important; background: #fff; box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1); outline: none; }
        textarea { resize: vertical; min-height: 150px; line-height: 1.6; }
        label { font-weight: 700; font-size: 0.75rem; color: #64748b; display: block; margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.5px; }
        .btn { width: 100%; padding: 14px; border: none; border-radius: 8px; font-weight: 700; cursor: pointer; color: #fff; background: #475569; transition: 0.2s; font-size: 1rem; } 
        .btn:hover { background: #334155; transform: translateY(-1px); }
        .btn-cancel { background: #ef4444; margin-top: 10px; display: none; }

        /* --- ZEN MODE TASARIMI (GÜNCELLENDİ) --- */
        
        /* 1. Zen Modunda GİZLENECEKLER: */
        body.zen-active .container > *:not(#form-card), 
        body.zen-active .theme-header-bg, 
        body.zen-active .habit-container, 
        body.zen-active .todo-section, 
        body.zen-active .date-label-row,
        body.zen-active .label-row, 
        body.zen-active .habit-container-label,
        body.zen-active .btn-cancel, 
        body.zen-active #btnSubmit, 
        body.zen-active .word-stats, 
        body.zen-active .top-nav { display: none !important; }
        
        /* 2. Zen Modunda GÖVDE VE YAPI */
        body.zen-active { background: #fff; padding: 0; overflow: hidden; }
        body.zen-active .container { max-width: 1000px; padding: 20px; margin: 0 auto; height: 100vh; display: flex; flex-direction: column; }
        body.zen-active #form-card { box-shadow: none; border: none; height: 100%; background: #fff; display: flex; flex-direction: column; }
        body.zen-active .form-body { padding: 0; flex-grow: 1; display: flex; flex-direction: column; }
        body.zen-active #addForm { height: 100%; display: flex; flex-direction: column; }
        
        /* 3. Zen Modunda YAZI ALANI (Tam Boy) */
        body.zen-active .textarea-wrapper { flex-grow: 1; display: flex; flex-direction: column; position: relative; margin-top: 10px; height: auto !important; }
        body.zen-active textarea { 
            border: 2px solid #cbd5e1 !important;
            border-radius: 12px !important;
            height: 90vh !important; /* Dikeyde 2 katına çıktı (Ekranı kaplıyor) */
            flex-grow: 1;
            font-size: 1.2rem; 
            line-height: 1.8; 
            resize: none; 
            outline: none; 
            padding: 30px; 
            background: #fdfdfd; 
            box-shadow: inset 0 2px 10px rgba(0,0,0,0.03);
        }
        
        /* 4. Zen Toggle Butonu (Sağ Alt - Mikrofonun Yanına) */
        #zenToggleBtn { width: 50px; height: 50px; display: flex; align-items: center; justify-content: center; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; cursor: pointer; color: #64748b; font-size: 1.2rem; transition: 0.2s; }
        
        body.zen-active #zenToggleBtn { 
            position: fixed; 
            bottom: 25px; 
            right: 90px; /* Mikrofonun solunda */
            top: auto; 
            z-index: 10000; 
            background: #f1f5f9; 
            border-radius: 50%; 
            box-shadow: 0 4px 15px rgba(0,0,0,0.2); 
            border: 1px solid #e2e8f0;
        }

        /* 5. Mikrofon Butonu (Sağ Alt - Her iki modda da) */
        .mic-btn { 
            position: absolute; 
            right: 15px; 
            bottom: 15px; /* Alt köşede */
            top: auto; /* Üst iptal */
            background: #fff; 
            border-radius: 50%; 
            width: 40px; height: 40px; 
            display: flex; align-items: center; justify-content: center; 
            box-shadow: 0 2px 5px rgba(0,0,0,0.1); 
            cursor: pointer; color: #64748b; 
            transition:0.2s; 
            z-index: 10; 
            border: 1px solid #e2e8f0; 
        }
        
        /* Zen modunda mikrofon biraz daha büyük */
        body.zen-active .mic-btn {
            bottom: 25px;
            right: 25px;
            width: 50px; height: 50px; font-size: 1.3rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .mic-btn.listening { background: #ef4444; color: #fff; animation: pulse 1.5s infinite; border-color: #ef4444; }
        @keyframes pulse { 0% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.7); } 70% { box-shadow: 0 0 0 10px rgba(239, 68, 68, 0); } 100% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); } }

        .textarea-wrapper { position: relative; }
        
        /* Diğer Stiller */
        .date-row { display: flex; gap: 10px; align-items: stretch; margin-bottom: 15px; }
        .date-input-wrapper { flex-grow: 1; }
        body.zen-active .date-input-wrapper { display: none; } 
        .date-input { height: 50px !important; margin-bottom: 0 !important; }
        
        .todo-section { background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px dashed #cbd5e1; margin-bottom: 20px; }
        .todo-input-row { display: flex; gap: 5px; margin-bottom: 10px; }
        .todo-inp { flex: 1; padding: 10px; border: 1px solid #cbd5e1 !important; border-radius: 8px; margin-bottom: 0; height: 40px; }
        .btn-add-todo { background: #6366f1; color: #fff; border: none; padding: 0 20px; border-radius: 8px; cursor: pointer; height: 40px; }
        .todo-list { list-style: none; padding: 0; margin: 0; }
        .todo-item { display: flex; align-items: center; gap: 8px; padding: 8px 0; border-bottom: 1px solid #eee; font-size: 0.95rem; }
        .todo-item.done span { text-decoration: line-through; color: #94a3b8; }
        .todo-check { cursor: pointer; width: 18px; height: 18px; }
        .todo-del { margin-left: auto; color: #ef4444; cursor: pointer; font-size: 0.8rem; }

        .habit-container { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 20px; }
        .habit-btn { padding: 8px 15px; border: 1px solid #cbd5e1; border-radius: 20px; background: #fff; cursor: pointer; font-size: 0.9rem; color: #64748b; transition: 0.2s; font-weight: 500; }
        .habit-btn.active { background: #10b981; color: white; border-color: #10b981; box-shadow: 0 4px 10px rgba(16, 185, 129, 0.3); }
        .weight-box { margin-left: auto; display: flex; align-items: center; background: #fff; border: 1px solid #cbd5e1; border-radius: 20px; padding: 5px 15px; }
        .weight-icon { color: #6366f1; margin-right: 8px; font-size: 1.1rem; }
        .weight-inp { border: none !important; width: 60px; text-align: center; font-weight: bold; font-size: 1rem; color: #334155; margin-bottom: 0; padding: 0 !important; outline: none; background: transparent !important; box-shadow: none !important; }

        /* Fikir Ver Butonu Kaldırıldığı İçin Bu Sınıf Gizlendi */
        .toolbar-btn { display: none; }
        
        .word-stats { font-size: 0.8rem; color: #94a3b8; text-align: right; margin-bottom: 15px; font-weight: 600; }
        
        .list-container { padding: 0; background: #fff; }
        .entry-item { padding: 20px; border-bottom: 1px solid #f1f5f9; transition: 0.2s; display: flex; gap: 15px; align-items: flex-start; }
        .entry-item:hover { background: #f8fafc; }
        .entry-date-box { width: 60px; flex-shrink: 0; text-align: center; background: #f1f5f9; border-radius: 8px; padding: 10px 0; border: 1px solid #e2e8f0; }
        .ed-day { font-size: 1.5rem; font-weight: 800; color: #334155; line-height: 1; display: block; }
        .ed-month { font-size: 0.7rem; font-weight: 700; text-transform: uppercase; color: #94a3b8; display: block; margin-top: 4px; }
        .ed-year { font-size: 0.7rem; color: #cbd5e1; display: block; margin-top: 2px;}
        .entry-content { flex-grow: 1; }
        .entry-text { color: #334155; line-height: 1.6; white-space: pre-wrap; font-size: 0.95rem; }
        .entry-meta-tags { display: flex; gap: 6px; margin-bottom: 8px; flex-wrap: wrap; }
        .meta-tag { font-size: 0.7rem; padding: 2px 8px; border-radius: 12px; background: #f1f5f9; color: #64748b; font-weight: 600; display:flex; align-items:center; gap:4px; }
        .meta-tag.habit { background: #dcfce7; color: #166534; }
        .entry-actions { display: flex; gap: 8px; margin-top: 10px; justify-content: flex-end; }
        .btn-icon-sm { width: 30px; height: 30px; display: flex; align-items: center; justify-content: center; border-radius: 6px; border: 1px solid #e2e8f0; background: #fff; color: #94a3b8; cursor: pointer; transition: 0.2s; } 
        .btn-icon-sm:hover { background: #f1f5f9; color: #334155; }
        .btn-del:hover { background: #fee2e2; color: #ef4444; border-color: #fecaca; }

        .toast-container { position: fixed; top: 20px; right: 20px; z-index: 10000; }
        .toast { background: #1e293b; color: #fff; padding: 15px 20px; border-radius: 10px; display: flex; align-items: center; gap: 10px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); animation: slideIn 0.3s forwards; }
        @keyframes slideIn { from { transform: translateX(100%); } to { transform: translateX(0); } }
        
        .filter-toolbar { background: #fff; padding: 15px; border-bottom: 1px solid #f1f5f9; display:flex; gap:10px; align-items:center; }
        .search-inp { height: 40px; padding: 0 15px; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box; margin-bottom: 0; flex-grow:1; }
        .btn-tool { height:40px; width:40px; display:flex; align-items:center; justify-content:center; border:1px solid #cbd5e1; border-radius:6px; background:#fff; cursor:pointer; color:#64748b; } .btn-tool:hover{background:#f1f5f9; color:#334155;}
        
        #printFrame { display:none; }
    </style>
</head>
<body>

<div class="toast-container" id="toastArea"></div>
<iframe id="printFrame" name="printFrame"></iframe>

<div class="top-nav">
    <a href="index.php" class="back-btn"><i class="fas fa-arrow-left"></i> Ana Sayfa</a>
</div>

<div class="container">
    <div class="card-std" id="form-card">
        <div class="theme-header-bg" onclick="toggleAccordion('add')">
            <span>YENİ GÜNLÜK YAZ</span>
            <div class="header-right"><i id="icon-add" class="fas fa-chevron-down rotate-icon"></i></div>
        </div>
        <div id="content-add" class="accordion-content open">
            <div class="form-body">
                <form id="addForm" onsubmit="handleFormSubmit(event)">
                    <input type="hidden" name="id" id="editId">
                    <input type="hidden" name="ajax_action" id="formAction" value="add">
                    <input type="hidden" name="meta_data" id="hidMetaData">

                    <div class="label-row date-label-row"><label>TARİH</label></div>
                    <div class="date-row">
                        <div class="date-input-wrapper">
                            <input type="date" name="tarih" id="inpTarih" class="date-input" value="<?=date('Y-m-d')?>" required>
                        </div>
                        <button type="button" id="zenToggleBtn" onclick="toggleZenMode()" title="Zen Modu (Genişlet)"><i class="fas fa-expand"></i></button>
                    </div>

                    <div class="todo-section">
                        <label>GÜNLÜK GÖREVLER</label>
                        <div class="todo-input-row">
                            <input type="text" id="inpTodo" class="todo-inp" placeholder="Yeni görev ekle...">
                            <button type="button" class="btn-add-todo" onclick="addTodo()"><i class="fas fa-plus"></i></button>
                        </div>
                        <ul id="todoList" class="todo-list"></ul>
                    </div>

                    <label class="habit-container-label">BUGÜN NELER YAPTIN?</label>
                    <div class="habit-container">
                        <div class="habit-btn" onclick="toggleHabit(this, '📚 Kitap Okudum')">📚 Kitap Okudum</div>
                        <div class="habit-btn" onclick="toggleHabit(this, '🚶 Yürüyüş Yaptım')">🚶 Yürüyüş Yaptım</div>
                        <div class="habit-btn" onclick="toggleHabit(this, '🎬 Film İzledim')">🎬 Film İzledim</div>
                        <div class="habit-btn" onclick="toggleHabit(this, '📺 Dizi İzledim')">📺 Dizi İzledim</div>
                        
                        <div class="weight-box">
                            <i class="fas fa-weight-scale weight-icon"></i>
                            <input type="number" id="inpKilo" class="weight-inp" placeholder="Kg" step="0.1">
                        </div>
                    </div>

                    <div class="label-row">
                        <label>GÜNLÜK İÇERİĞİ</label>
                        </div>
                    
                    <div class="textarea-wrapper">
                        <textarea name="icerik" id="inpIcerik" placeholder="Bugün neler oldu? İçini dök..." oninput="updateWordCount()"></textarea>
                        <div class="mic-btn" id="btnMic" onclick="toggleSpeech()" title="Sesle Yaz"><i class="fas fa-microphone"></i></div>
                    </div>
                    <div class="word-stats" id="wordStats">0 kelime</div>

                    <button type="submit" class="btn" id="btnSubmit">KAYDET</button>
                    <button type="button" class="btn btn-cancel" id="btnCancel" onclick="resetForm()">VAZGEÇ</button>
                </form>
            </div>
        </div>
    </div>

    <div class="card-std">
        <div class="theme-header-bg" onclick="toggleAccordion('list')">
            <span>GÜNLÜK KAYITLARI</span>
            <div class="header-right">
                <select class="year-select" id="year-select" onchange="loadData(this.value)" onclick="event.stopPropagation()"><option value="all">TÜMÜ</option></select>
                <i id="icon-list" class="fas fa-chevron-down rotate-icon"></i>
            </div>
        </div>
        <div id="content-list" class="accordion-content open">
            <div class="filter-toolbar">
                <input type="text" id="searchInput" class="search-inp" placeholder="İçeriklerde ara..." onkeyup="filterList()">
                <button class="btn-tool" title="PDF Yazdır" onclick="triggerExport('print')"><i class="fas fa-print"></i></button>
                <button class="btn-tool" title="Excel İndir" onclick="triggerExport('excel')" style="margin-left:5px;"><i class="fas fa-file-excel"></i></button>
            </div>
            <div class="list-container" id="list-grid"></div>
        </div>
    </div>
</div>

<script>
    let globalData = [];
    let currentTodos = [];
    let currentHabits = [];
    let recognition = null;

    document.addEventListener("DOMContentLoaded", () => {
        loadData("<?=date('Y')?>");
        initSpeechRecognition();
    });

    function triggerExport(mode) {
        if(mode === 'excel') window.location.href = 'gunluk.php?export_mode=excel';
        else { const frame = document.getElementById('printFrame'); frame.src = 'gunluk.php?export_mode=print'; }
    }

    function apiReq(data) {
        const fd = new FormData(); for(let k in data) fd.append(k, data[k]);
        return fetch('gunluk.php', {method:'POST', body:fd}).then(r=>r.json());
    }

    function handleFormSubmit(e) {
        e.preventDefault();
        const meta = { habits: currentHabits, todos: currentTodos, metrics: { kilo: document.getElementById('inpKilo').value } };
        document.getElementById('hidMetaData').value = JSON.stringify(meta);
        apiReq(Object.fromEntries(new FormData(document.getElementById('addForm')))).then(d => {
            if(d.status === 'success') { showToast(d.msg); resetForm(); loadData(document.getElementById('year-select').value); } 
            else { showToast(d.msg, 'error'); }
        });
    }

    function loadData(year) {
        apiReq({ajax_action:'get_data', year:year}).then(d => {
            if(d.status === 'success') {
                globalData = d.list;
                updateYearSelect(d.years, year);
                renderList(globalData);
            }
        });
    }

    function renderList(list) {
        const c = document.getElementById('list-grid');
        if(list.length === 0) { c.innerHTML = '<div style="text-align:center; padding:40px; color:#94a3b8;">Kayıt yok.</div>'; return; }
        
        let html = '';
        list.forEach(i => {
            const date = new Date(i.tarih);
            const meta = JSON.parse(i.meta_data || '{}');
            
            let metaHtml = '';
            if(meta.metrics?.kilo) metaHtml += `<span class="meta-tag"><i class="fas fa-weight-scale"></i> ${meta.metrics.kilo}kg</span>`;
            
            if(meta.habits) {
                meta.habits.forEach(h => {
                    let fixedH = h.replace('? Kitap', '📚 Kitap').replace('? Yürüyüş', '🚶 Yürüyüş').replace('? Film', '🎬 Film').replace('? Dizi', '📺 Dizi');
                    metaHtml += `<span class="meta-tag habit">${fixedH}</span>`;
                });
            }

            if(meta.todos && meta.todos.length > 0) {
                const total = meta.todos.length;
                const done = meta.todos.filter(t => t.done).length;
                metaHtml += `<span class="meta-tag" style="background:#fee2e2; color:#b91c1c;">${done}/${total} Görev</span>`;
            }

            html += `
            <div class="entry-item">
                <div class="entry-date-box">
                    <span class="ed-day">${date.getDate()}</span>
                    <span class="ed-month">${date.toLocaleDateString('tr-TR', {month:'short'})}</span>
                    <span class="ed-year">${date.getFullYear()}</span>
                </div>
                <div class="entry-content">
                    <div class="entry-meta-tags">${metaHtml}</div>
                    <div class="entry-text">${i.icerik}</div>
                    <div class="entry-actions">
                        <button class="btn-icon-sm" onclick="editEntry(${i.id})"><i class="fas fa-pen"></i></button>
                        <button class="btn-icon-sm btn-del" onclick="deleteEntry(${i.id})"><i class="fas fa-trash"></i></button>
                    </div>
                </div>
            </div>`;
        });
        c.innerHTML = html;
    }

    function toggleZenMode() {
        document.body.classList.toggle('zen-active');
        const icon = document.querySelector('#zenToggleBtn i');
        icon.className = document.body.classList.contains('zen-active') ? 'fas fa-compress' : 'fas fa-expand';
    }

    function toggleHabit(btn, habitName) {
        btn.classList.toggle('active');
        if(btn.classList.contains('active')) {
            if(!currentHabits.includes(habitName)) currentHabits.push(habitName);
        } else {
            currentHabits = currentHabits.filter(h => h !== habitName);
        }
    }

    function addTodo() {
        const inp = document.getElementById('inpTodo');
        const text = inp.value.trim();
        if(!text) return;
        currentTodos.push({text: text, done: false});
        inp.value = '';
        renderTodos();
    }

    function toggleTodo(index) {
        currentTodos[index].done = !currentTodos[index].done;
        renderTodos();
    }

    function removeTodo(index) {
        currentTodos.splice(index, 1);
        renderTodos();
    }

    function renderTodos() {
        const ul = document.getElementById('todoList');
        ul.innerHTML = currentTodos.map((todo, idx) => `
            <li class="todo-item ${todo.done ? 'done' : ''}">
                <input type="checkbox" class="todo-check" ${todo.done ? 'checked' : ''} onchange="toggleTodo(${idx})">
                <span>${todo.text}</span>
                <i class="fas fa-times todo-del" onclick="removeTodo(${idx})"></i>
            </li>
        `).join('');
    }

    function editEntry(id) {
        const item = globalData.find(x => x.id == id);
        if(!item) return;
        const meta = JSON.parse(item.meta_data || '{}');
        document.getElementById('editId').value = item.id;
        document.getElementById('formAction').value = 'update';
        document.getElementById('inpTarih').value = item.tarih;
        document.getElementById('inpIcerik').value = item.icerik;
        document.getElementById('inpKilo').value = meta.metrics?.kilo || '';
        
        currentHabits = meta.habits || [];
        currentHabits = currentHabits.map(h => h.replace('? Kitap', '📚 Kitap').replace('? Yürüyüş', '🚶 Yürüyüş').replace('? Film', '🎬 Film').replace('? Dizi', '📺 Dizi'));

        document.querySelectorAll('.habit-btn').forEach(btn => {
            btn.classList.toggle('active', currentHabits.includes(btn.innerText.trim()));
        });
        currentTodos = meta.todos || [];
        renderTodos();
        document.getElementById('btnSubmit').innerText = 'GÜNCELLE';
        document.getElementById('btnCancel').style.display = 'inline-block';
        document.getElementById('form-card').scrollIntoView({behavior:'smooth'});
        if(!document.getElementById('content-add').classList.contains('open')) toggleAccordion('add');
    }

    function deleteEntry(id) {
        if(confirm('Silmek istediğine emin misin?')) apiReq({ajax_action:'delete', id:id}).then(d => loadData(document.getElementById('year-select').value));
    }

    function resetForm() {
        document.getElementById('addForm').reset();
        document.getElementById('formAction').value = 'add';
        document.getElementById('editId').value = '';
        document.getElementById('inpTarih').value = new Date().toISOString().split('T')[0];
        document.getElementById('btnSubmit').innerText = 'KAYDET';
        document.getElementById('btnCancel').style.display = 'none';
        currentTodos = []; renderTodos(); currentHabits = [];
        document.querySelectorAll('.habit-btn').forEach(b => b.classList.remove('active'));
        updateWordCount();
    }

    function initSpeechRecognition() {
        if ('webkitSpeechRecognition' in window) {
            recognition = new webkitSpeechRecognition();
            recognition.lang = 'tr-TR';
            recognition.continuous = true; 
            recognition.interimResults = false;
            recognition.onstart = () => { document.getElementById('btnMic').classList.add('listening'); showToast("Dinleniyor...", "success"); };
            recognition.onend = () => { document.getElementById('btnMic').classList.remove('listening'); };
            recognition.onresult = (event) => {
                let finalTranscript = '';
                for (let i = event.resultIndex; i < event.results.length; ++i) {
                    if (event.results[i].isFinal) finalTranscript += event.results[i][0].transcript;
                }
                const area = document.getElementById('inpIcerik');
                area.value += (area.value ? ' ' : '') + finalTranscript;
                updateWordCount();
            };
        } else { document.getElementById('btnMic').style.display = 'none'; }
    }

    function toggleSpeech() {
        if (!recognition) return;
        if (document.getElementById('btnMic').classList.contains('listening')) recognition.stop(); else recognition.start();
    }

    function updateWordCount() {
        const words = document.getElementById('inpIcerik').value.trim().split(/\s+/).filter(w=>w.length>0).length;
        document.getElementById('wordStats').innerText = words + " kelime";
    }

    function filterList() {
        const term = document.getElementById('searchInput').value.toLowerCase();
        const filtered = globalData.filter(i => i.icerik.toLowerCase().includes(term));
        renderList(filtered);
    }

    function updateYearSelect(years, current) {
        let uniqueYears = [...new Set(years)].filter(y => !isNaN(y) && y !== 'all').sort((a,b)=>b-a);
        let html = '<option value="all">TÜMÜ</option>';
        uniqueYears.forEach(y => html += `<option value="${y}">${y}</option>`);
        
        const select = document.getElementById('year-select');
        select.innerHTML = html;
        select.value = current;
    }
    
    function toggleAccordion(id) {
        document.getElementById('content-'+id).classList.toggle('open');
        document.getElementById('icon-'+id).classList.toggle('rotate-icon');
    }
    function showToast(msg, type='success') {
        const div = document.createElement('div'); div.className=`toast ${type}`; div.innerHTML=msg;
        document.getElementById('toastArea').appendChild(div);
        setTimeout(()=>div.remove(), 3000);
    }
</script>
</body>
</html>