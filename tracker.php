<?php
if (defined('ALLINONE_TRACKER_LOADED')) {
    return;
}
define('ALLINONE_TRACKER_LOADED', true);

$is_direct_search = (basename($_SERVER['PHP_SELF']) === 'tracker.php' && isset($_GET['ajax_search']));

if ($is_direct_search && !isset($pdo)) {
    require_once __DIR__ . '/db.php';
}

$current_script = basename($_SERVER['PHP_SELF']);
$ignored_pages  = ['add-movie.php', 'bulk-import.php', 'stats.php', 'sitemap.php'];

if (($is_direct_search || !in_array($current_script, $ignored_pages, true)) && $_SERVER['REQUEST_METHOD'] === 'GET' && isset($pdo)) {
    try {
        $ua = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');

        // استبعاد عناكب البحث
        if (strpos($ua, 'bot') !== false || strpos($ua, 'crawl') !== false || strpos($ua, 'spider') !== false) {
            if ($is_direct_search) exit;
            return;
        }

        $ip      = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $sess_id = session_id() ?: hash('sha256', $ip . $ua);

        $is_mobile = (strpos($ua, 'mobile') !== false || strpos($ua, 'android') !== false || strpos($ua, 'iphone') !== false);
        $device    = $is_mobile ? 'موبايل 📱' : 'كمبيوتر 💻';

        // دالة تنظيف لنص البحث
        $clean_query = function ($raw) {
            $txt = strip_tags((string)$raw);
            $txt = preg_replace('/[\x00-\x1F\x7F]/u', '', $txt);
            return mb_substr(trim($txt), 0, 50);
        };

        $action_type = 'view';
        $action_text = 'يتصفح الموقع';

        if ($is_direct_search) {
            // 1. طبقة Rate Limit سريعة بالسيشن (مرة كل 3 ثواني)
            if (isset($_SESSION['last_ajax_search_ts']) && (time() - $_SESSION['last_ajax_search_ts']) < 3) {
                http_response_code(429);
                exit;
            }

            $q_text = $clean_query($_GET['ajax_search']);
            if (mb_strlen($q_text) < 2) {
                exit;
            }

            // 2. طبقة Rate Limit حقيقية بالـ IP (حد أقصى 10 عمليات بحث في الدقيقة)
            $chk = $pdo->prepare("SELECT COUNT(*) FROM analytics_logs WHERE ip_address = ? AND action_type = 'search' AND created_at > (NOW() - INTERVAL 1 MINUTE)");
            $chk->execute([$ip]);
            if ((int)$chk->fetchColumn() >= 10) {
                http_response_code(429);
                exit;
            }

            $_SESSION['last_ajax_search_ts'] = time();
            $action_type = 'search';
            $action_text = '🔍 يبحث عن: "' . $q_text . '"';
        } elseif ($current_script === 'index.php') {
            $q_text = !empty($_GET['q']) ? $clean_query($_GET['q']) : '';
            if ($q_text !== '') {
                $action_type = 'search';
                $action_text = '🔍 يبحث في الرئيسية عن: "' . $q_text . '"';
            } else {
                $action_text = '🏠 يتصفح الصفحة الرئيسية';
            }
        } elseif ($current_script === 'movies.php') {
            $q_text = !empty($_GET['q']) ? $clean_query($_GET['q']) : '';
            $action_type = $q_text !== '' ? 'search' : 'view';
            $action_text = $q_text !== '' ? '🔍 يبحث في الأفلام عن: ' . $q_text : '🎬 يتصفح قسم الأفلام الأجنبية';
        } elseif ($current_script === 'series.php') {
            $q_text = !empty($_GET['q']) ? $clean_query($_GET['q']) : '';
            $action_type = $q_text !== '' ? 'search' : 'view';
            $action_text = $q_text !== '' ? '🔍 يبحث في المسلسلات عن: ' . $q_text : '📺 يتصفح قسم المسلسلات';
        } elseif ($current_script === 'wrestling.php') {
            $q_text = !empty($_GET['q']) ? $clean_query($_GET['q']) : '';
            $action_type = $q_text !== '' ? 'search' : 'view';
            $action_text = $q_text !== '' ? '🔍 يبحث في المصارعة عن: ' . $q_text : '🤼‍♂️ يتصفح قسم المصارعة WWE';
        } elseif ($current_script === 'cartoons.php') {
            $q_text = !empty($_GET['q']) ? $clean_query($_GET['q']) : '';
            $action_type = $q_text !== '' ? 'search' : 'view';
            $action_text = $q_text !== '' ? '🔍 يبحث في الكرتون عن: ' . $q_text : '🦁 يتصفح قسم الكرتون';
        } elseif ($current_script === 'movie-details.php' || $current_script === 'watch.php') {
            $m_id = intval($_GET['db_id'] ?? ($_GET['id'] ?? 0));
            $m_title = 'عمل فني';
            if ($m_id > 0) {
                $st = $pdo->prepare("SELECT title FROM movies WHERE id = ? LIMIT 1");
                $st->execute([$m_id]);
                $m_title = $st->fetchColumn() ?: 'عمل فني';
            }
            $action_type = ($current_script === 'watch.php') ? 'watch' : 'details';
            $action_text = ($current_script === 'watch.php' ? '🍿 في صفحة تحميل ومشاهدة: ' : '📄 يشاهد تفاصيل: ') . $m_title;
        } elseif ($current_script === 'go.php') {
            $m_id = intval($_GET['id'] ?? 0);
            $q_label = $clean_query($_GET['q'] ?? 'مباشر');
            $m_title = 'ملف';
            if ($m_id > 0) {
                $st = $pdo->prepare("SELECT title FROM movies WHERE id = ? LIMIT 1");
                $st->execute([$m_id]);
                $m_title = $st->fetchColumn() ?: 'ملف';
            }
            $action_type = 'download';
            $action_text = "📥 بدأ تحميل ($q_label): " . $m_title;
        }

        // تحديث جدول المتواجدين الآن باستخدام توقيت قاعدة البيانات الموحد
        $stmt_online = $pdo->prepare("REPLACE INTO analytics_online (session_id, ip_address, device, action_text, last_seen) VALUES (?, ?, ?, ?, NOW())");
        $stmt_online->execute([$sess_id, $ip, $device, $action_text]);

        // تسجيل الحركة في سجل اليوم
        $last_logged = $_SESSION['last_tracked_action'] ?? '';
        if ($last_logged !== $action_text) {
            $stmt_log = $pdo->prepare("INSERT INTO analytics_logs (session_id, ip_address, device, action_type, action_text, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            $stmt_log->execute([$sess_id, $ip, $device, $action_type, $action_text]);
            $_SESSION['last_tracked_action'] = $action_text;
        }

        // تنظيف تلقائي خفيف (1% من الزيارات) لحذف غير النشطين والسجلات الأقدم من 7 أيام
        if (mt_rand(1, 100) === 1) {
            $pdo->exec("DELETE FROM analytics_online WHERE last_seen < (NOW() - INTERVAL 5 MINUTE)");
            $pdo->exec("DELETE FROM analytics_logs WHERE created_at < (NOW() - INTERVAL 7 DAY)");
        }
    } catch (Exception $e) {
        error_log('Tracker Error: ' . $e->getMessage());
    }

    if ($is_direct_search) {
        echo 'ok';
        exit;
    }
}