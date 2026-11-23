<?php
ob_start();
session_start();
require 'db.php';

$STATS_PIN = "123456"; // 👈 غير الرقم السري للرقم اللي تحبه

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pin'])) {
    if ($_POST['pin'] === $STATS_PIN) {
        $_SESSION['admin_logged'] = true;
        header("Location: stats.php");
        exit;
    } else {
        $error = "الرقم السري غير صحيح!";
    }
}

if (!isset($_SESSION['admin_logged']) || $_SESSION['admin_logged'] !== true):
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>دخول غرفة العمليات | All In One</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;900&display=swap" rel="stylesheet">
    <style>
        body { background: #0f0f0f; color: #fff; font-family: 'Cairo', sans-serif; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .login-card { background: #1a1a1a; padding: 30px; border-radius: 16px; width: 85%; max-width: 340px; text-align: center; border: 1px solid #333; box-shadow: 0 10px 30px rgba(0,0,0,0.8); }
        .login-card h2 { color: #e50914; margin-top: 0; }
        input { width: 100%; padding: 14px; border-radius: 10px; border: 1px solid #444; background: #262626; color: #fff; font-size: 18px; text-align: center; box-sizing: border-box; margin: 15px 0; }
        button { width: 100%; padding: 14px; border-radius: 10px; border: none; background: #e50914; color: #fff; font-family: 'Cairo', sans-serif; font-size: 16px; font-weight: bold; cursor: pointer; }
    </style>
</head>
<body>
    <div class="login-card">
        <h2>📡 رادار الزوار المباشر</h2>
        <p style="color:#aaa; font-size:13px;">أدخل الرقم السري لمتابعة إحصائيات موقعك</p>
        <?php if (!empty($error)) echo "<p style='color:#ef4444; font-size:14px;'>$error</p>"; ?>
        <form method="POST">
            <input type="password" name="pin" placeholder="••••••" required autofocus>
            <button type="submit">دخول للرادار 🚀</button>
        </form>
    </div>
</body>
</html>
<?php
exit;
endif;

// =========================================================================
// 🔄 معالج البيانات الحية (AJAX Live Endpoint)
// =========================================================================
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    ob_clean(); // مسح أي مسافات أو تحذيرات قد تفسد الـ JSON
    header('Content-Type: application/json; charset=utf-8');

    try {
        // التأكد من وجود الجداول حتى لو فُتحت صفحة الإحصائيات أولاً
        $pdo->exec("CREATE TABLE IF NOT EXISTS analytics_online (
            session_id VARCHAR(64) PRIMARY KEY,
            ip_address VARCHAR(45),
            device VARCHAR(30),
            action_text VARCHAR(255),
            last_seen DATETIME
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $pdo->exec("CREATE TABLE IF NOT EXISTS analytics_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id VARCHAR(64),
            ip_address VARCHAR(45),
            device VARCHAR(30),
            action_type VARCHAR(30),
            action_text VARCHAR(255),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_date (created_at),
            INDEX idx_session (session_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $now = date('Y-m-d H:i:s');
        $today = date('Y-m-d');

        $pdo->exec("DELETE FROM analytics_online WHERE last_seen < DATE_SUB('$now', INTERVAL 5 MINUTE)");

        $online_users = $pdo->query("SELECT device, action_text, last_seen, ip_address FROM analytics_online ORDER BY last_seen DESC")->fetchAll(PDO::FETCH_ASSOC);
        $online_count = count($online_users);

        $uv_stmt = $pdo->prepare("SELECT COUNT(DISTINCT session_id) FROM analytics_logs WHERE DATE(created_at) = ?");
        $uv_stmt->execute([$today]);
        $today_visitors = intval($uv_stmt->fetchColumn());

        $pv_stmt = $pdo->prepare("SELECT COUNT(*) FROM analytics_logs WHERE DATE(created_at) = ?");
        $pv_stmt->execute([$today]);
        $today_pageviews = intval($pv_stmt->fetchColumn());

        $dl_stmt = $pdo->prepare("SELECT COUNT(*) FROM analytics_logs WHERE DATE(created_at) = ? AND action_type = 'download'");
        $dl_stmt->execute([$today]);
        $today_downloads = intval($dl_stmt->fetchColumn());

        $mob_stmt = $pdo->prepare("SELECT COUNT(DISTINCT session_id) FROM analytics_logs WHERE DATE(created_at) = ? AND device LIKE '%موبايل%'");
        $mob_stmt->execute([$today]);
        $mobile_count = intval($mob_stmt->fetchColumn());
        $mobile_percent = $today_visitors > 0 ? round(($mobile_count / $today_visitors) * 100) : 0;

        $recent_logs = $pdo->query("SELECT device, action_type, action_text, TIME(created_at) as time_str FROM analytics_logs ORDER BY id DESC LIMIT 35")->fetchAll(PDO::FETCH_ASSOC);

        // جلب الأكثر مشاهدة بأمان حتى لو عمود views غير موجود
        $top_movies = [];
        try {
            $top_movies = $pdo->query("SELECT title, views, category FROM movies ORDER BY views DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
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
        ]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#121212">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>رادار الزوار المباشر 📱 | All In One</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;900&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { background: #0d0d0d; color: #fff; font-family: 'Cairo', sans-serif; margin: 0; padding: 15px; }
        .app-container { max-width: 900px; margin: 0 auto; }
        .top-bar { display: flex; justify-content: space-between; align-items: center; background: #181818; padding: 12px 18px; border-radius: 14px; border: 1px solid #2a2a2a; margin-bottom: 15px; }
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
        .nav-btns a { color: #fff; background: #2b2b2b; text-decoration: none; padding: 6px 12px; border-radius: 8px; font-size: 12px; font-weight: bold; }
        #error_banner { display:none; background:#7f1d1d; color:#fff; padding:12px; border-radius:10px; margin-bottom:15px; font-size:13px; }
    </style>
</head>
<body>

<div class="app-container">
    <div id="error_banner"></div>

    <div class="top-bar">
        <h1><span class="live-dot"></span> رادار All In One المباشر</h1>
        <div class="nav-btns">
            <span id="clock" style="color:#888; font-size:12px; margin-left:8px;">--:--</span>
            <a href="add-movie.php">⚙️ اللوحة</a>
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
            <p style="text-align:center; color:#666; font-size:13px;">جاري فحص المتواجدين...</p>
        </div>
    </div>

    <div class="section-box">
        <h3>🕵️ سجل تحركات الزوار اليوم (آخر 35 حركة)</h3>
        <div id="logs_list" class="feed-list">
            <p style="text-align:center; color:#666; font-size:13px;">جاري تحميل السجل...</p>
        </div>
    </div>

    <div class="section-box">
        <h3>🔥 أكثر 5 أعمال مشاهدة في الموقع</h3>
        <div id="top_movies_list" class="feed-list"></div>
    </div>
</div>

<script>
async function fetchLiveStats() {
    const errBox = document.getElementById('error_banner');
    try {
        const res = await fetch('stats.php?ajax=1&_=' + Date.now());
        const text = await res.text();
        let data;
        try {
            data = JSON.parse(text);
        } catch (parseErr) {
            errBox.style.display = 'block';
            errBox.innerText = '⚠️ خطأ في استجابة السيرفر: ' + text.substring(0, 200);
            return;
        }

        if (data.status === 'error') {
            errBox.style.display = 'block';
            errBox.innerText = '⚠️ خطأ قاعدة بيانات: ' + data.msg;
            return;
        }
        errBox.style.display = 'none';

        document.getElementById('online_count').innerText = data.online_count;
        document.getElementById('today_visitors').innerText = data.today_visitors;
        document.getElementById('today_pageviews').innerText = data.today_pageviews;
        document.getElementById('today_downloads').innerText = data.today_downloads;
        document.getElementById('mobile_percent').innerText = data.mobile_percent;
        document.getElementById('clock').innerText = data.server_time;

        const onlineBox = document.getElementById('online_list');
        if (data.online_users.length === 0) {
            onlineBox.innerHTML = '<p style="text-align:center; color:#777; font-size:13px; margin:10px 0;">لا يوجد زوار نشطون في هذه اللحظة.</p>';
        } else {
            onlineBox.innerHTML = data.online_users.map(u => `
                <div class="feed-item">
                    <div>
                        <span class="badge-device">${u.device}</span>
                        <span style="margin-right:6px; font-weight:bold; color:#10b981;">${u.action_text}</span>
                    </div>
                    <span class="badge-time">${u.ip_address}</span>
                </div>
            `).join('');
        }

        const logsBox = document.getElementById('logs_list');
        if (data.recent_logs.length === 0) {
            logsBox.innerHTML = '<p style="text-align:center; color:#777; font-size:13px;">لا توجد تحركات مسجلة اليوم بعد.</p>';
        } else {
            logsBox.innerHTML = data.recent_logs.map(l => {
                let colorClass = '';
                if (l.action_type === 'download') colorClass = 'type-download';
                else if (l.action_type === 'search') colorClass = 'type-search';
                else if (l.action_type === 'watch') colorClass = 'type-watch';

                return `
                <div class="feed-item">
                    <div>
                        <span class="badge-device">${l.device}</span>
                        <span class="${colorClass}" style="margin-right:6px;">${l.action_text}</span>
                    </div>
                    <span class="badge-time">${l.time_str}</span>
                </div>`;
            }).join('');
        }

        const topBox = document.getElementById('top_movies_list');
        if (data.top_movies.length === 0) {
            topBox.innerHTML = '<p style="text-align:center; color:#777; font-size:13px;">لا توجد مشاهدات مسجلة بعد.</p>';
        } else {
            topBox.innerHTML = data.top_movies.map((m, idx) => `
                <div class="feed-item">
                    <div><strong>#${idx+1} - ${m.title}</strong></div>
                    <span style="color:#10b981; font-weight:bold;">👁️ ${m.views} مشاهدة</span>
                </div>
            `).join('');
        }

    } catch (e) {
        errBox.style.display = 'block';
        errBox.innerText = '⚠️ تعذر الاتصال بالرادار: ' + e.message;
    }
}

fetchLiveStats();
setInterval(fetchLiveStats, 5000);
</script>

</body>
</html>