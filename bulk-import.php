<?php
require 'db.php';

// منع تخزين الصفحة في كاش المتصفح ومنع أرشفتها
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Robots-Tag: noindex, nofollow');
}

$is_ajax = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'insert_single');

// 1. حماية الصفحة: التأكد من تسجيل دخول الأدمن + مهلة الخمول (30 دقيقة)
$idle_timeout = 1800;
$is_logged    = (isset($_SESSION['admin_logged']) && $_SESSION['admin_logged'] === true);
$is_timed_out = ($is_logged && isset($_SESSION['admin_last_activity']) && (time() - $_SESSION['admin_last_activity']) > $idle_timeout);

if (!$is_logged || $is_timed_out) {
    if ($is_timed_out) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    if ($is_ajax) {
        http_response_code(401);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'status' => 'unauthorized',
            'msg'    => $is_timed_out ? 'انتهت الجلسة للخمول، أعد تسجيل الدخول.' : 'غير مصرح.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    header('Location: login.php' . ($is_timed_out ? '?timeout=1' : ''));
    exit;
}

$_SESSION['admin_last_activity'] = time();

if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
}

$allowed_cats = ['movies', 'series', 'wrestling', 'cartoons'];

// =========================================================================
// ⚙️ معالجة إدخال العمل في قاعدة البيانات عبر AJAX
// =========================================================================
if ($is_ajax) {
    header('Content-Type: application/json; charset=UTF-8');

    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['admin_csrf'], $token)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'msg' => 'رمز الأمان غير صالح، حدّث الصفحة.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $title    = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200);
    $tmdb_id  = max(0, intval($_POST['tmdb_id'] ?? 0));
    $category = trim((string)($_POST['category'] ?? 'movies'));
    if (!in_array($category, $allowed_cats, true)) {
        $category = 'movies';
    }

    $link1    = validateUrl($_POST['link1'] ?? '');
    $link2    = validateUrl($_POST['link2'] ?? '');
    $link3    = validateUrl($_POST['link3'] ?? '');
    $link4    = validateUrl($_POST['link4'] ?? '');
    $skip_dup = (($_POST['skip_dup'] ?? '1') === '1');

    if ($title === '') {
        echo json_encode(['status' => 'error', 'msg' => 'اسم العمل فارغ'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($link1 === false || $link1 === '') {
        echo json_encode(['status' => 'error', 'msg' => 'الرابط الأساسي (1080p) غير صالح أو فارغ'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($link2 === false || $link3 === false || $link4 === false) {
        echo json_encode(['status' => 'error', 'msg' => 'أحد الروابط الإضافية غير صالح'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        // 1. فحص التكرار داخل نفس القسم فقط
        if ($skip_dup) {
            if ($tmdb_id > 0) {
                $check = $pdo->prepare("SELECT id FROM movies WHERE (tmdb_id = ? AND category = ?) OR (title = ? AND category = ?) LIMIT 1");
                $check->execute([$tmdb_id, $category, $title, $category]);
            } else {
                $check = $pdo->prepare("SELECT id FROM movies WHERE title = ? AND category = ? LIMIT 1");
                $check->execute([$title, $category]);
            }
            if ($check->fetch()) {
                echo json_encode(['status' => 'skipped', 'msg' => 'موجود مسبقاً'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        // 2. الإدخال المباشر في أعمدة جدول movies
        $stmt = $pdo->prepare("
            INSERT INTO movies (tmdb_id, title, download_link, category, link_1080, link_720, link_480, link_server3)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $tmdb_id,
            $title,
            $link1,
            $category,
            $link1,
            $link2 !== '' ? $link2 : null,
            $link3 !== '' ? $link3 : null,
            $link4 !== '' ? $link4 : null
        ]);

        echo json_encode(['status' => 'success', 'id' => $pdo->lastInsertId()], JSON_UNESCAPED_UNICODE);
    } catch (PDOException $e) {
        error_log('Bulk Import Insert Error: ' . $e->getMessage());
        echo json_encode(['status' => 'error', 'msg' => 'خطأ أثناء الحفظ في قاعدة البيانات'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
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
            flex-wrap: wrap;
            gap: 10px;
            border-bottom: 2px solid #2b2b2b;
            padding-bottom: 15px;
            margin-bottom: 20px;
        }
        .header-bar h1 { margin: 0; color: #ff9900; font-size: 22px; }
        .back-btn {
            background: #333; color: #fff; text-decoration: none;
            padding: 8px 16px; border-radius: 6px; font-weight: bold; font-size: 13px;
        }
        .back-btn:hover { background: #e50914; }
        .controls-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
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
        .actions-row {
            display: flex;
            gap: 12px;
            margin-top: 10px;
        }
        .start-btn {
            background: #28a745;
            color: #fff;
            border: none;
            padding: 14px 25px;
            flex: 1;
            border-radius: 8px;
            font-family: 'Cairo', sans-serif;
            font-size: 17px;
            font-weight: 900;
            cursor: pointer;
            transition: 0.3s;
        }
        .start-btn:hover { background: #218838; }
        .start-btn:disabled { background: #555; cursor: not-allowed; }
        .stop-btn {
            display: none;
            background: #dc3545;
            color: #fff;
            border: none;
            padding: 14px 20px;
            border-radius: 8px;
            font-family: 'Cairo', sans-serif;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }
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
            flex-wrap: wrap;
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
        <div style="display:flex; gap:8px;">
            <a href="add-movie.php" class="back-btn">⚙️ لوحة التحكم</a>
            <a href="stats.php" class="back-btn" style="color:#ff9900;">📡 الرادار</a>
            <a href="index.php" class="back-btn" style="background:#e50914;">🏠 الرئيسية</a>
        </div>
    </div>

    <div class="hint-box">
        <strong>💡 كيف تعمل الأداة؟</strong><br>
        ضع كل عمل في سطر مستقل بصيغة: <code>Movie Name | Link 1080p | Link 720p (اختياري) | Link 480p (اختياري)</code><br>
        • حتى لو كان الاسم عبارة عن اسم ملف طويل مثل <code>The.Batman.2022.1080p.WEB-DL.mp4 | https://...</code> ستقوم الأداة بتنظيف الاسم تلقائياً، والبحث عنه في <strong>TMDB</strong> لجلب البوستر والقصة والـ ID تلقائياً!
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
            <label>🛡️ إعدادات التكرار:</label>
            <select id="skip_duplicates">
                <option value="1">تخطي الأعمال الموجودة مسبقاً في نفس القسم (منع التكرار)</option>
                <option value="0">إضافة الكل حتى لو كان مكرراً</option>
            </select>
        </div>
        <div>
            <label>🎬 الربط التلقائي مع TMDB:</label>
            <select id="use_tmdb">
                <option value="1">تفعيل البحث في TMDB لجلب البوسترات</option>
                <option value="0">إدخال سريع بدون بحث TMDB (مناسب للمصارعة)</option>
            </select>
        </div>
    </div>

    <div style="margin-bottom: 15px;">
        <label>📄 رفع ملف نصي (.txt أو .csv) أو الصق القائمة مباشرة بالأسفل:</label>
        <input type="file" id="file_input" accept=".txt,.csv" onchange="loadFileToTextarea(event)">
    </div>

    <label>📋 قائمة الأعمال والروابط (سطر لكل عمل):</label>
    <textarea id="bulk_list" placeholder="John Wick Chapter 4 2023 | https://streamtape.com/v/xxxx1
The.Dark.Knight.2008.1080p.BluRay.mp4 | https://streamtape.com/v/xxxx2 | https://vidhide.com/v/yyyy2
WWE WrestleMania 41 | https://streamtape.com/v/xxxx3"></textarea>

    <div class="actions-row">
        <button type="button" id="start_btn" class="start-btn" onclick="startBulkImport()">🚀 بدء الاستيراد الذكي والربط مع TMDB الآن</button>
        <button type="button" id="stop_btn" class="stop-btn" onclick="stopBulkImport()">⏹️ إيقاف</button>
    </div>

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
const BULK_CSRF    = <?php echo json_encode($_SESSION['admin_csrf']); ?>;
let stopRequested  = false;

function sleep(ms) {
    return new Promise(resolve => setTimeout(resolve, ms));
}

function appendLog(typeClass, text) {
    const logBox = document.getElementById('log_box');
    const div = document.createElement('div');
    div.className = 'log-item ' + typeClass;
    div.textContent = text;
    logBox.prepend(div);

    // الاحتفاظ بآخر 150 سطر في الشاشة فقط لمنع تجمّد المتصفح مع 5000 عنصر
    while (logBox.children.length > 150) {
        logBox.removeChild(logBox.lastChild);
    }
}

function loadFileToTextarea(event) {
    const file = event.target.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = function(e) {
        document.getElementById('bulk_list').value = e.target.result;
    };
    reader.readAsText(file);
}

function cleanMovieFilename(rawName) {
    let name = rawName.trim();
    name = name.replace(/\.(mp4|mkv|avi|webm|mov|flv)$/i, '');
    name = name.replace(/[._]/g, ' ');

    const yearMatch = name.match(/\b(19\d{2}|20\d{2})\b/);
    const year = yearMatch ? yearMatch[1] : '';

    name = name.replace(/\b(1080p|720p|480p|2160p|4k|bluray|web-dl|webrip|hdrip|brrip|dvdrip|x264|x265|hevc|aac|dts|proper|repack|extended|unrated|hc|sub|arabic|مترجم|مدبلج).*$/i, '');

    if (year) {
        name = name.replace(year, '');
    }

    name = name.replace(/[\[\]\(\)]/g, ' ').replace(/\s+/g, ' ').trim();
    return { cleanTitle: name || rawName.trim(), year: year };
}

async function fetchTmdbInfo(rawTitle, category, useTmdb) {
    const { cleanTitle, year } = cleanMovieFilename(rawTitle);
    if (!useTmdb) {
        return { tmdb_id: 0, final_title: cleanTitle };
    }

    const searchType = (category === 'series') ? 'tv' : 'movie';

    try {
        let url = `https://api.themoviedb.org/3/search/${searchType}?api_key=${TMDB_API_KEY}&query=${encodeURIComponent(cleanTitle)}&language=ar-SA`;
        if (year && searchType === 'movie') url += `&year=${year}`;

        let res = await fetch(url);
        if (res.status === 429) {
            await sleep(2500);
            res = await fetch(url);
        }
        let data = await res.json();

        if ((!data.results || data.results.length === 0) && category === 'cartoons') {
            await sleep(260);
            res = await fetch(`https://api.themoviedb.org/3/search/tv?api_key=${TMDB_API_KEY}&query=${encodeURIComponent(cleanTitle)}&language=ar-SA`);
            if (res.status === 429) {
                await sleep(2500);
                res = await fetch(`https://api.themoviedb.org/3/search/tv?api_key=${TMDB_API_KEY}&query=${encodeURIComponent(cleanTitle)}&language=ar-SA`);
            }
            data = await res.json();
        }

        if (data.results && data.results.length > 0) {
            const best = data.results[0];
            const officialTitle = best.title || best.name || cleanTitle;
            return { tmdb_id: best.id, final_title: officialTitle };
        }
    } catch (e) {}

    return { tmdb_id: 0, final_title: cleanTitle };
}

function stopBulkImport() {
    stopRequested = true;
    const stopBtn = document.getElementById('stop_btn');
    stopBtn.disabled = true;
    stopBtn.textContent = '⏳ جاري الإيقاف...';
}

async function startBulkImport() {
    const rawText = document.getElementById('bulk_list').value.trim();
    if (!rawText) {
        alert("⚠️ يرجى لصق قائمة الأعمال والروابط أولاً!");
        return;
    }

    const category = document.getElementById('bulk_category').value;
    const skipDup  = document.getElementById('skip_duplicates').value;
    const useTmdb  = document.getElementById('use_tmdb').value === '1';
    const lines    = rawText.split(/\r?\n/).map(l => l.trim()).filter(l => l !== '');

    const btn     = document.getElementById('start_btn');
    const stopBtn = document.getElementById('stop_btn');
    stopRequested = false;

    btn.disabled = true;
    btn.textContent = "⏳ جاري المعالجة والربط... لا تغلق الصفحة";
    stopBtn.style.display = 'inline-block';
    stopBtn.disabled = false;
    stopBtn.textContent = '⏹️ إيقاف';

    document.getElementById('progress_wrapper').style.display = 'block';
    const logBox = document.getElementById('log_box');
    logBox.textContent = '';

    const total = lines.length;
    let added = 0, skipped = 0, errors = 0;
    document.getElementById('stat_total').textContent   = total;
    document.getElementById('stat_added').textContent   = 0;
    document.getElementById('stat_skipped').textContent = 0;
    document.getElementById('stat_errors').textContent  = 0;
    document.getElementById('progress_fill').style.width = '0%';

    for (let i = 0; i < total; i++) {
        if (stopRequested) {
            appendLog('skip', `⏹️ تم إيقاف الاستيراد يدوياً عند العنصر [${i}/${total}].`);
            break;
        }

        const line = lines[i];
        let parts = line.includes('|') ? line.split('|') : (line.includes('\t') ? line.split('\t') : line.split(','));
        parts = parts.map(p => p.trim()).filter(p => p !== '');

        if (parts.length < 2) {
            errors++;
            document.getElementById('stat_errors').textContent = errors;
            appendLog('err', `❌ سطر غير مكتمل (يحتاج اسم ورابط): ${line}`);
            continue;
        }

        const rawTitle = parts[0];
        const link1    = parts[1] || '';
        const link2    = parts[2] || '';
        const link3    = parts[3] || '';
        const link4    = parts[4] || '';

        const tmdbInfo = await fetchTmdbInfo(rawTitle, category, useTmdb);

        const formData = new URLSearchParams();
        formData.append('action', 'insert_single');
        formData.append('csrf_token', BULK_CSRF);
        formData.append('title', tmdbInfo.final_title);
        formData.append('tmdb_id', String(tmdbInfo.tmdb_id));
        formData.append('category', category);
        formData.append('link1', link1);
        formData.append('link2', link2);
        formData.append('link3', link3);
        formData.append('link4', link4);
        formData.append('skip_dup', skipDup);

        try {
            const res = await fetch('bulk-import.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData.toString()
            });

            if (res.status === 401) {
                appendLog('err', '🔒 انتهت جلسة الإدارة، سيتم تحويلك لتسجيل الدخول...');
                setTimeout(() => { window.location.href = 'login.php?timeout=1'; }, 1500);
                break;
            }

            const result = await res.json();

            if (result.status === 'success') {
                added++;
                document.getElementById('stat_added').textContent = added;
                const tmdbBadge = tmdbInfo.tmdb_id > 0 ? `(TMDB: ${tmdbInfo.tmdb_id})` : `(بدون TMDB)`;
                appendLog('ok', `✅ [${i + 1}/${total}] تم إضافة: ${tmdbInfo.final_title} ${tmdbBadge}`);
            } else if (result.status === 'skipped') {
                skipped++;
                document.getElementById('stat_skipped').textContent = skipped;
                appendLog('skip', `⏭️ [${i + 1}/${total}] مكرر (تم تخطيه): ${tmdbInfo.final_title}`);
            } else {
                errors++;
                document.getElementById('stat_errors').textContent = errors;
                appendLog('err', `❌ [${i + 1}/${total}] خطأ في (${rawTitle}): ${result.msg || 'فشل الإدخال'}`);
            }
        } catch (err) {
            errors++;
            document.getElementById('stat_errors').textContent = errors;
            appendLog('err', `❌ [${i + 1}/${total}] تعذر الاتصال بالسيرفر أثناء إضافة: ${rawTitle}`);
        }

        const percent = Math.round(((i + 1) / total) * 100);
        document.getElementById('progress_fill').style.width = percent + '%';

        // فاصل زمني بسيط عند تفعيل TMDB لتجنب حظر Rate Limit (40 طلب / 10 ثواني)
        if (useTmdb && i < total - 1 && !stopRequested) {
            await sleep(260);
        }
    }

    stopBtn.style.display = 'none';
    btn.disabled = false;
    btn.textContent = stopRequested
        ? "🚀 استئناف / بدء استيراد جديد"
        : "🎉 اكتمل الاستيراد! اضغط لاستيراد دفعة أخرى";
}
</script>

</body>
</html>
