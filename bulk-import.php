<?php
session_start();
require 'db.php';

// حماية الصفحة: التأكد من تسجيل دخول الأدمن (نفس حماية لوحة التحكم)
if (!isset($_SESSION['admin_logged']) || $_SESSION['admin_logged'] !== true) {
    header("Location: add-movie.php");
    exit;
}

// =========================================================================
// ⚙️ معالجة إدخال الفيلم في قاعدة البيانات عبر AJAX (تتكيف تلقائياً مع أعمدتك)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'insert_single') {
    header('Content-Type: application/json; charset=utf-8');

    $title     = trim($_POST['title'] ?? '');
    $tmdb_id   = intval($_POST['tmdb_id'] ?? 0);
    $category  = trim($_POST['category'] ?? 'movies');
    $link1     = trim($_POST['link1'] ?? '');
    $link2     = trim($_POST['link2'] ?? '');
    $link3     = trim($_POST['link3'] ?? '');
    $skip_dup  = ($_POST['skip_dup'] ?? '1') === '1';

    if (empty($title) || empty($link1)) {
        echo json_encode(['status' => 'error', 'msg' => 'الاسم أو الرابط الأساسي فارغ']);
        exit;
    }

    try {
        // 1. فحص التكرار (لو الفيلم مضاف مسبقاً بنفس الاسم أو نفس الـ TMDB ID في نفس القسم)
        if ($skip_dup) {
            if ($tmdb_id > 0) {
                $check = $pdo->prepare("SELECT id FROM movies WHERE (tmdb_id = ? AND category = ?) OR title = ? LIMIT 1");
                $check->execute([$tmdb_id, $category, $title]);
            } else {
                $check = $pdo->prepare("SELECT id FROM movies WHERE title = ? LIMIT 1");
                $check->execute([$title]);
            }
            if ($check->fetch()) {
                echo json_encode(['status' => 'skipped', 'msg' => 'موجود مسبقاً']);
                exit;
            }
        }

        // 2. قراءة أعمدة جدول movies تلقائياً لمنع أي خطأ في أسماء الأعمدة
        $cols_stmt = $pdo->query("SHOW COLUMNS FROM movies");
        $existing_cols = $cols_stmt->fetchAll(PDO::FETCH_COLUMN);

        $insert_data = [
            'title'    => $title,
            'tmdb_id'  => $tmdb_id,
            'category' => $category
        ];

        // توزيع الروابط بذكاء على الأعمدة الموجودة فعلياً في جدولك
        if (in_array('download_link', $existing_cols)) $insert_data['download_link'] = $link1;
        if (in_array('link_1080', $existing_cols))     $insert_data['link_1080']     = $link1;
        if (in_array('server_1', $existing_cols))      $insert_data['server_1']      = $link1;

        if (!empty($link2)) {
            if (in_array('link_720', $existing_cols))  $insert_data['link_720']  = $link2;
            if (in_array('server_2', $existing_cols))  $insert_data['server_2']  = $link2;
        }
        if (!empty($link3)) {
            if (in_array('link_480', $existing_cols))     $insert_data['link_480']     = $link3;
            if (in_array('link_server3', $existing_cols)) $insert_data['link_server3'] = $link3;
        }

        $fields = implode(", ", array_keys($insert_data));
        $placeholders = implode(", ", array_fill(0, count($insert_data), "?"));

        $stmt = $pdo->prepare("INSERT INTO movies ($fields) VALUES ($placeholders)");
        $stmt->execute(array_values($insert_data));

        echo json_encode(['status' => 'success', 'id' => $pdo->lastInsertId()]);
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>أداة الإدخال الجماعي الذكي (Bulk Import) | All In One</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;900&display=swap" rel="stylesheet">
    <style>
        body {
            background: #121212;
            color: #fff;
            font-family: 'Cairo', sans-serif;
            margin: 0;
            padding: 25px;
        }
        .container {
            max-width: 1000px;
            margin: 0 auto;
            background: #1e1e1e;
            padding: 30px;
            border-radius: 12px;
            border: 1px solid #333;
            box-shadow: 0 10px 30px rgba(0,0,0,0.7);
        }
        .header-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #2b2b2b;
            padding-bottom: 15px;
            margin-bottom: 20px;
        }
        .header-bar h1 { margin: 0; color: #ff9900; font-size: 24px; }
        .back-btn {
            background: #333; color: #fff; text-decoration: none;
            padding: 8px 16px; border-radius: 6px; font-weight: bold;
        }
        .back-btn:hover { background: #e50914; }
        .controls-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-bottom: 15px;
        }
        label { display: block; font-weight: bold; margin-bottom: 6px; color: #ddd; font-size: 14px; }
        select, textarea, input[type="file"] {
            width: 100%;
            background: #2b2b2b;
            color: #fff;
            border: 1px solid #444;
            padding: 12px;
            border-radius: 8px;
            font-family: 'Cairo', sans-serif;
            box-sizing: border-box;
        }
        textarea {
            height: 240px;
            direction: ltr;
            text-align: left;
            font-family: monospace;
            font-size: 13px;
            line-height: 1.6;
        }
        .hint-box {
            background: rgba(255, 153, 0, 0.1);
            border-right: 4px solid #ff9900;
            padding: 12px 15px;
            border-radius: 6px;
            font-size: 13px;
            color: #ccc;
            margin-bottom: 15px;
        }
        .hint-box code { color: #10b981; font-weight: bold; direction: ltr; display: inline-block; }
        .start-btn {
            background: #28a745;
            color: #fff;
            border: none;
            padding: 14px 25px;
            width: 100%;
            border-radius: 8px;
            font-family: 'Cairo', sans-serif;
            font-size: 18px;
            font-weight: 900;
            cursor: pointer;
            transition: 0.3s;
            margin-top: 10px;
        }
        .start-btn:hover { background: #218838; }
        .start-btn:disabled { background: #555; cursor: not-allowed; }
        .progress-wrapper {
            display: none;
            margin-top: 25px;
            background: #141414;
            padding: 20px;
            border-radius: 8px;
            border: 1px solid #333;
        }
        .progress-bar-bg {
            width: 100%;
            height: 22px;
            background: #2b2b2b;
            border-radius: 11px;
            overflow: hidden;
            margin: 10px 0;
        }
        .progress-bar-fill {
            height: 100%;
            width: 0%;
            background: linear-gradient(90deg, #ff9900, #28a745);
            transition: width 0.2s;
        }
        .stats-row {
            display: flex;
            gap: 20px;
            font-weight: bold;
            font-size: 14px;
            margin-bottom: 10px;
        }
        .log-box {
            max-height: 250px;
            overflow-y: auto;
            background: #0d0d0d;
            padding: 12px;
            border-radius: 6px;
            font-size: 13px;
            border: 1px solid #222;
        }
        .log-item { padding: 4px 0; border-bottom: 1px solid #1a1a1a; }
        .ok { color: #10b981; }
        .skip { color: #ffc107; }
        .err { color: #ef4444; }
    </style>
</head>
<body>

<div class="container">
    <div class="header-bar">
        <h1>⚡ أداة الإدخال الجماعي الذكي (5000 فيلم بضغطة زر)</h1>
        <div>
            <a href="add-movie.php" class="back-btn">⚙️ لوحة التحكم</a>
            <a href="index.php" class="back-btn" style="background:#e50914;">🏠 الرئيسية</a>
        </div>
    </div>

    <div class="hint-box">
        <strong>💡 كيف تعمل الأداة؟</strong><br>
        ضع كل فيلم في سطر مستقل بصيغة: <code>Movie Name | Link 1080p | Link 720p (اختياري)</code><br>
        • حتى لو كان اسم الفيلم عبارة عن اسم ملف طويل مثل <code>The.Batman.2022.1080p.WEB-DL.mp4 | https://...</code> ستقوم الأداة بتنظيف الاسم تلقائياً، والبحث عنه في <strong>TMDB</strong> لجلب البوستر والقصة والـ ID تلقائياً!
    </div>

    <div class="controls-grid">
        <div>
            <label>📂 اختر القسم الذي سيتم الإضافة إليه:</label>
            <select id="bulk_category">
                <option value="movies">أفلام أجنبية (Movies)</option>
                <option value="series">مسلسلات أجنبية (Series)</option>
                <option value="wrestling">عروض مصارعة (Wrestling)</option>
                <option value="cartoons">كرتون وأنمي (Cartoons)</option>
            </select>
        </div>
        <div>
            <label>🛡️ إعدادات التكرار والبحث:</label>
            <select id="skip_duplicates">
                <option value="1">تخطي الأفلام الموجودة مسبقاً في موقعي (منع التكرار)</option>
                <option value="0">إضافة الكل حتى لو كان مكرراً</option>
            </select>
        </div>
    </div>

    <div style="margin-bottom: 15px;">
        <label>📄 رفع ملف نصي (.txt أو .csv) أو الصق القائمة مباشرة بالأسفل:</label>
        <input type="file" id="file_input" accept=".txt,.csv" onchange="loadFileToTextarea(event)">
    </div>

    <label>📋 قائمة الأفلام والروابط (سطر لكل عمل):</label>
    <textarea id="bulk_list" placeholder="John Wick Chapter 4 2023 | https://streamtape.com/v/xxxx1
The.Dark.Knight.2008.1080p.BluRay.mp4 | https://streamtape.com/v/xxxx2 | https://vidhide.com/v/yyyy2
WWE WrestleMania 41 | https://streamtape.com/v/xxxx3"></textarea>

    <button id="start_btn" class="start-btn" onclick="startBulkImport()">🚀 بدء الاستيراد الذكي والربط مع TMDB الآن</button>

    <div id="progress_wrapper" class="progress-wrapper">
        <div class="stats-row">
            <span>📊 الإجمالي: <span id="stat_total">0</span></span>
            <span class="ok">✅ تم إضافته: <span id="stat_added">0</span></span>
            <span class="skip">⏭️ تم تخطيه (مكرر): <span id="stat_skipped">0</span></span>
            <span class="err">❌ أخطاء: <span id="stat_errors">0</span></span>
        </div>
        <div class="progress-bar-bg">
            <div id="progress_fill" class="progress-bar-fill"></div>
        </div>
        <div id="log_box" class="log-box"></div>
    </div>
</div>

<script>
const TMDB_API_KEY = "69a5732e7325f05ad1e04c5d44edc1c1";

// قراءة ملف TXT أو CSV ووضعه في المربع النصي
function loadFileToTextarea(event) {
    const file = event.target.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = function(e) {
        document.getElementById('bulk_list').value = e.target.result;
    };
    reader.readAsText(file);
}

// دالة ذكية لتنظيف اسم ملف الفيديو واستخراج اسم الفيلم الصافي وسنة الإصدار
function cleanMovieFilename(rawName) {
    let name = rawName.trim();
    // إزالة امتدادات الفيديو
    name = name.replace(/\.(mp4|mkv|avi|webm|mov|flv)$/i, '');
    // استبدال النقط والشرطات السفلية بمسافات
    name = name.replace(/[._]/g, ' ');
    
    // استخراج سنة الإصدار لو موجودة (مثل 2023 أو 2024)
    let yearMatch = name.match(/\b(19\d{2}|20\d{2})\b/);
    let year = yearMatch ? yearMatch[1] : '';

    // قطع أي كلمات تقنية تأتي بعد اسم الفيلم أو السنة (مثل 1080p, BluRay, WEB-DL, x264...)
    name = name.replace(/\b(1080p|720p|480p|2160p|4k|bluray|web-dl|webrip|hdrip|brrip|dvdrip|x264|x265|hevc|aac|dts|proper|repack|extended|unrated|hc|sub|arabic|مترجم|مدبلج).*$/i, '');
    
    // لو السنة كانت في آخر الاسم، نحذفها من نص البحث عشان نرسلها كفلتر مستقل لـ TMDB
    if (year) {
        name = name.replace(year, '');
    }

    name = name.replace(/[\[\]\(\)]/g, ' ').replace(/\s+/g, ' ').trim();
    return { cleanTitle: name || rawName.trim(), year: year };
}

// البحث التلقائي في TMDB لجلب الـ ID والاسم الرسمي
async function fetchTmdbInfo(rawTitle, category) {
    // عروض المصارعة غالباً لا تحتاج بحث TMDB إلا لو كانت أفلام وثائقية
    const { cleanTitle, year } = cleanMovieFilename(rawTitle);
    const searchType = (category === 'series') ? 'tv' : 'movie';
    
    try {
        let url = `https://api.themoviedb.org/3/search/${searchType}?api_key=${TMDB_API_KEY}&query=${encodeURIComponent(cleanTitle)}&language=ar-SA`;
        if (year && searchType === 'movie') url += `&year=${year}`;
        
        let res = await fetch(url);
        let data = await res.json();

        // لو لم يجد نتيجة في الأفلام وكان القسم كرتون، يجرب البحث في مسلسلات التلفزيون
        if ((!data.results || data.results.length === 0) && category === 'cartoons') {
            res = await fetch(`https://api.themoviedb.org/3/search/tv?api_key=${TMDB_API_KEY}&query=${encodeURIComponent(cleanTitle)}&language=ar-SA`);
            data = await res.json();
        }

        if (data.results && data.results.length > 0) {
            const best = data.results[0];
            const officialTitle = best.title || best.name || cleanTitle;
            return { tmdb_id: best.id, final_title: officialTitle };
        }
    } catch (e) {}

    // في حال عدم العثور عليه في TMDB، نستخدم الاسم المنظف و tmdb_id = 0
    return { tmdb_id: 0, final_title: cleanTitle };
}

async function startBulkImport() {
    const rawText = document.getElementById('bulk_list').value.trim();
    if (!rawText) {
        alert("⚠️ يرجى لصق قائمة الأفلام والروابط أولاً!");
        return;
    }

    const category = document.getElementById('bulk_category').value;
    const skipDup  = document.getElementById('skip_duplicates').value;
    const lines = rawText.split('\n').map(l => l.trim()).filter(l => l !== '');

    const btn = document.getElementById('start_btn');
    btn.disabled = true;
    btn.innerText = "⏳ جاري المعالجة والربط مع TMDB... لا تغلق الصفحة";

    document.getElementById('progress_wrapper').style.display = 'block';
    const logBox = document.getElementById('log_box');
    logBox.innerHTML = '';

    let total = lines.length;
    let added = 0, skipped = 0, errors = 0;
    document.getElementById('stat_total').innerText = total;
    document.getElementById('stat_added').innerText = 0;
    document.getElementById('stat_skipped').innerText = 0;
    document.getElementById('stat_errors').innerText = 0;

    for (let i = 0; i < total; i++) {
        const line = lines[i];
        // يقبل الفصل بعلامة | أو فاصلة , أو Tab
        let parts = line.includes('|') ? line.split('|') : (line.includes('\t') ? line.split('\t') : line.split(','));
        parts = parts.map(p => p.trim()).filter(p => p !== '');

        if (parts.length < 2) {
            errors++;
            document.getElementById('stat_errors').innerText = errors;
            logBox.innerHTML = `<div class="log-item err">❌ سطر غير مكتمل (يحتاج اسم ورابط): ${line}</div>` + logBox.innerHTML;
            continue;
        }

        const rawTitle = parts[0];
        const link1    = parts[1] || '';
        const link2    = parts[2] || '';
        const link3    = parts[3] || '';

        // 1. جلب بيانات الفيلم من TMDB
        const tmdbInfo = await fetchTmdbInfo(rawTitle, category);

        // 2. إرسال البيانات للسيرفر لحفظها في الداتا بيز
        const formData = new URLSearchParams();
        formData.append('action', 'insert_single');
        formData.append('title', tmdbInfo.final_title);
        formData.append('tmdb_id', tmdbInfo.tmdb_id);
        formData.append('category', category);
        formData.append('link1', link1);
        formData.append('link2', link2);
        formData.append('link3', link3);
        formData.append('skip_dup', skipDup);

        try {
            const res = await fetch('bulk-import.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData.toString()
            });
            const result = await res.json();

            if (result.status === 'success') {
                added++;
                document.getElementById('stat_added').innerText = added;
                const tmdbBadge = tmdbInfo.tmdb_id > 0 ? `(TMDB: ${tmdbInfo.tmdb_id})` : `(بدون TMDB)`;
                logBox.innerHTML = `<div class="log-item ok">✅ [${i+1}/${total}] تم إضافة: <strong>${tmdbInfo.final_title}</strong> ${tmdbBadge}</div>` + logBox.innerHTML;
            } else if (result.status === 'skipped') {
                skipped++;
                document.getElementById('stat_skipped').innerText = skipped;
                logBox.innerHTML = `<div class="log-item skip">⏭️ [${i+1}/${total}] مكرر (تم تخطيه): ${tmdbInfo.final_title}</div>` + logBox.innerHTML;
            } else {  
                errors++;
                document.getElementById('stat_errors').innerText = errors;
                logBox.innerHTML = `<div class="log-item err">❌ [${i+1}/${total}] خطأ في (${rawTitle}): ${result.msg}</div>` + logBox.innerHTML;
            }
        } catch (err) {
            errors++;
            document.getElementById('stat_errors').innerText = errors;
        }

        // تحديث شريط التقدم
        const percent = Math.round(((i + 1) / total) * 100);
        document.getElementById('progress_fill').style.width = percent + '%';
    }

    btn.disabled = false;
    btn.innerText = "🎉 اكتمل الاستيراد بنجاح! اضغط لاستيراد دفعة أخرى";
}
</script>

</body>
</html>