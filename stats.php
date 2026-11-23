<?php
require 'db.php';

// منع تخزين بيانات الرادار في كاش المتصفح ومنع أرشفته
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Robots-Tag: noindex, nofollow');
}

$is_ajax = (isset($_GET['ajax']) && $_GET['ajax'] === '1');

// 1. التحقق من تسجيل دخول الأدمن عبر البوابة الموحدة (login.php) + مهلة الخمول (30 دقيقة)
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
            'reason' => $is_timed_out ? 'timeout' : 'auth'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    header('Location: login.php' . ($is_timed_out ? '?timeout=1' : ''));
    exit;
}

// تحديث وقت النشاط عند فتح الصفحة فقط (وليس مع طلبات AJAX الخلفية لكي لا تتعطل مهلة الخمول)
if (!$is_ajax) {
    $_SESSION['admin_last_activity'] = time();
}

// =========================================================================
// 🔄 معالج البيانات الحية (AJAX Live Endpoint)
// =========================================================================
if ($is_ajax) {
    header('Content-Type: application/json; charset=UTF-8');

    try {
        // تنظيف خفيف لغير النشطين (احتمال 10% في كل تحديث لتقليل الكتابة على الداتا بيز)
        if (mt_rand(1, 10) === 1) {
            $pdo->exec("DELETE FROM analytics_online WHERE last_seen < (NOW() - INTERVAL 5 MINUTE)");
        }

        // 1. عدد المتواجدين الحقيقي + أحدث 100 زائر نشط فقط لحماية المتصفح
        $online_count = intval($pdo->query("
            SELECT COUNT(*)
            FROM analytics_online
            WHERE last_seen >= (NOW() - INTERVAL 5 MINUTE)
        ")->fetchColumn());

        $online_users = $pdo->query("
            SELECT device, action_text, last_seen, ip_address
            FROM analytics_online
            WHERE last_seen >= (NOW() - INTERVAL 5 MINUTE)
            ORDER BY last_seen DESC
            LIMIT 100
        ")->fetchAll(PDO::FETCH_ASSOC);

        // 2. دمج كافة إحصائيات اليوم في استعلام واحد سريع يستخدم الـ Index على created_at
        $daily = $pdo->query("
            SELECT
                COUNT(DISTINCT session_id) AS today_visitors,
                COUNT(*) AS today_pageviews,
                COALESCE(SUM(CASE WHEN action_type = 'download' THEN 1 ELSE 0 END), 0) AS today_downloads,
                COUNT(DISTINCT CASE WHEN device LIKE '%موبايل%' THEN session_id ELSE NULL END) AS mobile_count
            FROM analytics_logs
            WHERE created_at >= CURDATE() AND created_at < (CURDATE() + INTERVAL 1 DAY)
        ")->fetch(PDO::FETCH_ASSOC);

        $today_visitors  = intval($daily['today_visitors'] ?? 0);
        $today_pageviews = intval($daily['today_pageviews'] ?? 0);
        $today_downloads = intval($daily['today_downloads'] ?? 0);
        $mobile_count    = intval($daily['mobile_count'] ?? 0);
        $mobile_percent  = $today_visitors > 0 ? (int)round(($mobile_count / $today_visitors) * 100) : 0;

        // 3. آخر 35 حركة في الموقع
        $recent_logs = $pdo->query("
            SELECT device, action_type, action_text, TIME(created_at) AS time_str
            FROM analytics_logs
            ORDER BY id DESC
            LIMIT 35
        ")->fetchAll(PDO::FETCH_ASSOC);

        // 4. أكثر 5 أعمال مشاهدة
        $top_movies = [];
        try {
            $top_movies = $pdo->query("
                SELECT title, views, category
                FROM movies
                WHERE views > 0
                ORDER BY views DESC
                LIMIT 5
            ")->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Stats Top Movies Error: ' . $e->getMessage());
            $top_movies = [];
        }

        echo json_encode([
            'status'          => 'ok',
            'online_count'    => $online_count,
            'online_users'    => $online_users,
            'today_visitors'  => $today_visitors,
            'today_pageviews' => $today_pageviews,
            'today_downloads' => $today_downloads,
            'mobile_percent'  => $mobile_percent,
            'recent_logs'     => $recent_logs,
            'top_movies'      => $top_movies,
            'server_time'     => date('h:i:s A')
        ], JSON_UNESCAPED_UNICODE);
    } catch (PDOException $e) {
        error_log('Stats AJAX Error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'msg'    => 'تعذر جلب البيانات من قاعدة البيانات حالياً.'
        ], JSON_UNESCAPED_UNICODE);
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
    <meta name="theme-color" content="#121212">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>رادار الزوار المباشر 📱 | All In One</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;900&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { background: #0d0d0d; color: #fff; font-family: 'Cairo', sans-serif; margin: 0; padding: 15px; }
        .app-container { max-width: 900px; margin: 0 auto; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; background: #181818; padding: 12px 18px; border-radius: 14px; border: 1px solid #2a2a2a; margin-bottom: 15px; }
        .top-bar h1 { margin: 0; font-size: 18px; display: flex; align-items: center; gap: 8px; }
        .live-dot { width: 12px; height: 12px; background: #10b981; border-radius: 50%; display: inline-block; box-shadow: 0 0 10px #10b981; animation: pulse 1.5s infinite; }
        @keyframes pulse { 0% { transform: scale(0.95); opacity: 0.7; } 50% { transform: scale(1.2); opacity: 1; } 100% { transform: scale(0.95); opacity: 0.7; } }
        .stats-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 18px; }
        @media (min-width: 650px) { .stats-grid { grid-template-columns: repeat(4, 1fr); } }
        .stat-card { background: #181818; padding: 16px; border-radius: 14px; border: 1px solid #2a2a2a; text-align: center; }
        .stat-card.live-card { border-color: #10b981; background: linear-gradient(145deg, #181818, rgba(16, 185, 129, 0.12)); }
        .stat-num { font-size: 30px; font-weight: 900; margin: 5px 0; line-height: 1.1; }
        .stat-label { color: #aaa; font-size: 12px; font-weight: bold; }
        .section-box { background: #181818; border-radius: 14px; border: 1px solid #2a2a2a; padding: 16px; margin-bottom: 16px; }
        .section-box h3 { margin: 0 0 12px 0; font-size: 16px; color: #ff9900; border-bottom: 1px solid #2a2a2a; padding-bottom: 8px; display: flex; justify-content: space-between; }
        .feed-list { max-height: 360px; overflow-y: auto; }
        .feed-item { display: flex; justify-content: space-between; align-items: center; padding: 10px 8px; border-bottom: 1px solid #222; font-size: 13px; gap: 10px; }
        .feed-item:last-child { border-bottom: none; }
        .badge-device { background: #262626; padding: 3px 8px; border-radius: 6px; font-size: 11px; white-space: nowrap; color: #ccc; }
        .badge-time { color: #888; font-size: 11px; white-space: nowrap; direction: ltr; }
        .type-download { color: #10b981; font-weight: bold; }
        .type-search { color: #ffc107; }
        .type-watch { color: #38bdf8; }
        .type-report { color: #ff6b6b; font-weight: bold; }
        .nav-btns { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .nav-btns a { color: #fff; background: #2b2b2b; text-decoration: none; padding: 6px 12px; border-radius: 8px; font-size: 12px; font-weight: bold; }
        #error_banner { display:none; background:#7f1d1d; color:#fff; padding:12px; border-radius:10px; margin-bottom:15px; font-size:13px; }
        .empty-msg { text-align: center; color: #777; font-size: 13px; margin: 10px 0; }
    </style>
</head>
<body>

<div class="app-container">
    <div id="error_banner"></div>

    <div class="top-bar">
        <h1><span class="live-dot"></span> رادار All In One المباشر</h1>
        <div class="nav-btns">
            <span id="clock" style="color:#888; font-size:12px;">--:--</span>
            <a href="add-movie.php">⚙️ اللوحة</a>
            <a href="bulk-import.php" style="color:#10b981;">⚡ الإدخال الجماعي</a>
            <a href="index.php">🏠 الرئيسية</a>
        </div>
    </div>

    <div class="stats-grid">
        <div class="stat-card live-card">
            <div class="stat-label">🟢 متواجدون الآن</div>
            <div class="stat-num" id="online_count" style="color:#10b981;">0</div>
            <div class="stat-label" style="font-size:10px;">خلال آخر 5 دقائق</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">👥 زوار اليوم</div>
            <div class="stat-num" id="today_visitors" style="color:#fff;">0</div>
            <div class="stat-label" style="font-size:10px;">موبايل: <span id="mobile_percent">0</span>%</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">📄 تصفح اليوم</div>
            <div class="stat-num" id="today_pageviews" style="color:#38bdf8;">0</div>
            <div class="stat-label" style="font-size:10px;">إجمالي الصفحات</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">📥 تحميلات اليوم</div>
            <div class="stat-num" id="today_downloads" style="color:#ff9900;">0</div>
            <div class="stat-label" style="font-size:10px;">ضغطات التحميل الفعلية</div>
        </div>
    </div>

    <div class="section-box">
        <h3>
            <span>👀 ماذا يفعل المتواجدون الآن بالموقع؟</span>
            <span style="font-size:11px; color:#10b981;">يتحدث تلقائياً</span>
        </h3>
        <div id="online_list" class="feed-list">
            <p class="empty-msg">جاري فحص المتواجدين...</p>
        </div>
    </div>

    <div class="section-box">
        <h3>🕵️ سجل تحركات الزوار (آخر 35 حركة)</h3>
        <div id="logs_list" class="feed-list">
            <p class="empty-msg">جاري تحميل السجل...</p>
        </div>
    </div>

    <div class="section-box">
        <h3>🔥 أكثر 5 أعمال مشاهدة في الموقع</h3>
        <div id="top_movies_list" class="feed-list"></div>
    </div>
</div>

<script>
let pollTimer = null;
let isFetching = false;

function renderEmpty(container, message) {
    container.textContent = '';
    const p = document.createElement('p');
    p.className = 'empty-msg';
    p.textContent = message;
    container.appendChild(p);
}

function scheduleNextPoll() {
    if (pollTimer) clearTimeout(pollTimer);
    if (!document.hidden) {
        pollTimer = setTimeout(fetchLiveStats, 5000);
    }
}

async function fetchLiveStats() {
    if (isFetching || document.hidden) return;
    isFetching = true;

    const errBox = document.getElementById('error_banner');
    try {
        const res = await fetch('stats.php?ajax=1&_=' + Date.now(), {
            credentials: 'same-origin'
        });

        let data = null;
        try {
            data = await res.json();
        } catch (parseErr) {
            errBox.style.display = 'block';
            errBox.textContent = '⚠️ استجابة غير متوقعة من السيرفر.';
            return;
        }

        if (res.status === 401 || (data && data.status === 'unauthorized')) {
            window.location.href = (data && data.reason === 'timeout') ? 'login.php?timeout=1' : 'login.php';
            return;
        }

        if (!data || data.status !== 'ok') {
            errBox.style.display = 'block';
            errBox.textContent = '⚠️ ' + ((data && data.msg) ? data.msg : 'حدث خطأ أثناء تحديث الرادار.');
            return;
        }

        errBox.style.display = 'none';

        document.getElementById('online_count').textContent = String(data.online_count ?? 0);
        document.getElementById('today_visitors').textContent = String(data.today_visitors ?? 0);
        document.getElementById('today_pageviews').textContent = String(data.today_pageviews ?? 0);
        document.getElementById('today_downloads').textContent = String(data.today_downloads ?? 0);
        document.getElementById('mobile_percent').textContent = String(data.mobile_percent ?? 0);
        document.getElementById('clock').textContent = data.server_time || '--:--';

        // 1. بناء قائمة المتواجدين الآن بأمان (بدون innerHTML)
        const onlineBox = document.getElementById('online_list');
        const onlineUsers = Array.isArray(data.online_users) ? data.online_users : [];
        if (onlineUsers.length === 0) {
            renderEmpty(onlineBox, 'لا يوجد زوار نشطون في هذه اللحظة.');
        } else {
            onlineBox.textContent = '';
            onlineUsers.forEach(u => {
                const item = document.createElement('div');
                item.className = 'feed-item';

                const rightWrap = document.createElement('div');
                const devSpan = document.createElement('span');
                devSpan.className = 'badge-device';
                devSpan.textContent = u.device || '';

                const actSpan = document.createElement('span');
                actSpan.style.marginRight = '6px';
                actSpan.style.fontWeight = 'bold';
                actSpan.style.color = '#10b981';
                actSpan.textContent = u.action_text || '';

                rightWrap.appendChild(devSpan);
                rightWrap.appendChild(actSpan);

                const ipSpan = document.createElement('span');
                ipSpan.className = 'badge-time';
                ipSpan.textContent = u.ip_address || '';

                item.appendChild(rightWrap);
                item.appendChild(ipSpan);
                onlineBox.appendChild(item);
            });
        }

        // 2. بناء سجل التحركات بأمان
        const logsBox = document.getElementById('logs_list');
        const recentLogs = Array.isArray(data.recent_logs) ? data.recent_logs : [];
        if (recentLogs.length === 0) {
            renderEmpty(logsBox, 'لا توجد تحركات مسجلة بعد.');
        } else {
            logsBox.textContent = '';
            recentLogs.forEach(l => {
                const item = document.createElement('div');
                item.className = 'feed-item';

                const rightWrap = document.createElement('div');
                const devSpan = document.createElement('span');
                devSpan.className = 'badge-device';
                devSpan.textContent = l.device || '';

                const actSpan = document.createElement('span');
                actSpan.style.marginRight = '6px';
                if (l.action_type === 'download') actSpan.className = 'type-download';
                else if (l.action_type === 'search') actSpan.className = 'type-search';
                else if (l.action_type === 'watch') actSpan.className = 'type-watch';
                else if (l.action_type === 'report') actSpan.className = 'type-report';
                actSpan.textContent = l.action_text || '';

                rightWrap.appendChild(devSpan);
                rightWrap.appendChild(actSpan);

                const timeSpan = document.createElement('span');
                timeSpan.className = 'badge-time';
                timeSpan.textContent = l.time_str || '';

                item.appendChild(rightWrap);
                item.appendChild(timeSpan);
                logsBox.appendChild(item);
            });
        }

        // 3. بناء قائمة أكثر 5 أعمال مشاهدة بأمان
        const topBox = document.getElementById('top_movies_list');
        const topMovies = Array.isArray(data.top_movies) ? data.top_movies : [];
        if (topMovies.length === 0) {
            renderEmpty(topBox, 'لا توجد مشاهدات مسجلة بعد.');
        } else {
            topBox.textContent = '';
            topMovies.forEach((m, idx) => {
                const item = document.createElement('div');
                item.className = 'feed-item';

                const titleWrap = document.createElement('div');
                const strong = document.createElement('strong');
                strong.textContent = '#' + (idx + 1) + ' - ' + (m.title || '');
                titleWrap.appendChild(strong);

                const viewsSpan = document.createElement('span');
                viewsSpan.style.color = '#10b981';
                viewsSpan.style.fontWeight = 'bold';
                viewsSpan.textContent = '👁️ ' + Number(m.views || 0).toLocaleString('en-US') + ' مشاهدة';

                item.appendChild(titleWrap);
                item.appendChild(viewsSpan);
                topBox.appendChild(item);
            });
        }
    } catch (e) {
        errBox.style.display = 'block';
        errBox.textContent = '⚠️ تعذر الاتصال بالرادار، سيتم إعادة المحاولة...';
    } finally {
        isFetching = false;
        scheduleNextPoll();
    }
}

document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
        fetchLiveStats();
    } else if (pollTimer) {
        clearTimeout(pollTimer);
        pollTimer = null;
    }
});

fetchLiveStats();
</script>

</body>
</html>
