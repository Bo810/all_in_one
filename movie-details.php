<?php
require 'db.php';

// 1. سحب رقم العمل من الرابط
$movie_id = isset($_GET['db_id']) ? intval($_GET['db_id']) : (isset($_GET['id']) ? intval($_GET['id']) : 0);
$movie    = null;

if ($movie_id > 0) {
    try {
        // سحب الأعمدة العامة فقط بدون روابط التحميل
        $stmt = $pdo->prepare("SELECT id, tmdb_id, title, category, views FROM movies WHERE id = ? LIMIT 1");
        $stmt->execute([$movie_id]);
        $movie = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('Movie Details DB Error: ' . $e->getMessage());
        $movie = null;
    }
}

// في حالة عدم وجود العمل (إرجاع 404 صحيح بترميز UTF-8)
if (!$movie) {
    http_response_code(404);
    header('Content-Type: text/html; charset=UTF-8');
    ?>
    <!DOCTYPE html>
    <html lang="ar" dir="rtl">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="robots" content="noindex, nofollow">
        <title>المحتوى غير موجود | All In One</title>
        <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700&display=swap" rel="stylesheet">
    </head>
    <body style="background:#141414; color:#fff; font-family:'Cairo', sans-serif; display:flex; justify-content:center; align-items:center; height:100vh; margin:0; text-align:center;">
        <div style="background:#1f1f1f; padding:35px 25px; border-radius:12px; border:1px solid #333; border-top:4px solid #e50914; max-width:400px; width:90%;">
            <h2 style="color:#e50914; margin-top:0;">❌ عذراً، هذا المحتوى غير موجود أو تم حذفه.</h2>
            <a href="index.php" style="display:inline-block; margin-top:15px; padding:10px 22px; background:#007bff; color:#fff; text-decoration:none; border-radius:6px; font-weight:bold;">العودة للرئيسية 🏠</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// =========================================================================
// 🌐 تجهيز الروابط الأساسية وبيانات المعاينة الذكية (Dynamic Meta Tags + Cache)
// =========================================================================
$safe_movie_id = intval($movie['id']);
$tmdb_id       = max(0, intval($movie['tmdb_id'] ?? 0));
$media_type    = ((isset($_GET['type']) && $_GET['type'] === 'tv') || ($movie['category'] === 'series')) ? 'tv' : 'movie';

$protocol    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
$safe_host   = preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
$script_dir  = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$base_url    = $protocol . $safe_host . $script_dir;

$canonical_params = ['db_id' => $safe_movie_id];
if ($tmdb_id > 0) {
    $canonical_params['id']   = $tmdb_id;
    $canonical_params['type'] = $media_type;
}
$current_url = $base_url . '/movie-details.php?' . http_build_query($canonical_params);

$og_title     = "مشاهدة وتحميل " . $movie['title'] . " | All In One";
$og_desc      = "شاهد وحمل الآن " . $movie['title'] . " بجودات متعددة (1080p, 720p, 480p) وروابط مباشرة وسريعة على موقع All In One.";
$og_image     = $base_url . "/assets/images/placeholder.jpg";
$release_date = "--";
$vote_average = "0.0";

// دالة جلب بيانات TMDB مع كاش محلي لمدة 24 ساعة لتسريع الفتح ومنع حظر API
function getCachedTmdbDetails($tmdb_id, $media_type, $api_key) {
    $cache_dir = sys_get_temp_dir() . '/allinone_tmdb_cache';
    if (!is_dir($cache_dir)) {
        @mkdir($cache_dir, 0755, true);
    }

    $cache_file = $cache_dir . '/' . $media_type . '_' . intval($tmdb_id) . '.json';
    if (is_file($cache_file) && (time() - filemtime($cache_file)) < 86400) {
        $cached = @file_get_contents($cache_file);
        if ($cached !== false) {
            $decoded = json_decode($cached, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
    }

    $fetch_url = function ($url) {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 3,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $res  = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return ($res !== false && $code === 200) ? $res : false;
        }
        $ctx = stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true]]);
        return @file_get_contents($url, false, $ctx);
    };

    $raw = $fetch_url("https://api.themoviedb.org/3/{$media_type}/{$tmdb_id}?api_key={$api_key}&language=ar-SA");
    $data = $raw ? json_decode($raw, true) : null;

    // لو مسجل كفيلم وهو مسلسل في TMDB نجرب tv تلقائياً
    $detected_type = $media_type;
    if (empty($data['poster_path']) && $media_type === 'movie') {
        $raw_tv = $fetch_url("https://api.themoviedb.org/3/tv/{$tmdb_id}?api_key={$api_key}&language=ar-SA");
        $data_tv = $raw_tv ? json_decode($raw_tv, true) : null;
        if (!empty($data_tv['poster_path'])) {
            $data = $data_tv;
            $detected_type = 'tv';
        }
    }

    if (is_array($data) && (!empty($data['poster_path']) || !empty($data['overview']))) {
        $payload = [
            'media_type'     => $detected_type,
            'overview'       => $data['overview'] ?? '',
            'poster_path'    => $data['poster_path'] ?? '',
            'release_date'   => $data['release_date'] ?? ($data['first_air_date'] ?? ''),
            'vote_average'   => $data['vote_average'] ?? 0,
        ];
        @file_put_contents($cache_file, json_encode($payload, JSON_UNESCAPED_UNICODE), LOCK_EX);
        return $payload;
    }

    return null;
}

if ($tmdb_id > 0) {
    $api_key   = "69a5732e7325f05ad1e04c5d44edc1c1";
    $tmdb_info = getCachedTmdbDetails($tmdb_id, $media_type, $api_key);

    if ($tmdb_info) {
        $media_type = $tmdb_info['media_type'];
        if (!empty($tmdb_info['overview'])) {
            $og_desc = trim(preg_replace('/\s+/', ' ', strip_tags((string)$tmdb_info['overview'])));
        }
        if (!empty($tmdb_info['poster_path'])) {
            $og_image = "https://image.tmdb.org/t/p/w500" . $tmdb_info['poster_path'];
        }
        if (!empty($tmdb_info['release_date'])) {
            $release_date = (string)$tmdb_info['release_date'];
        }
        if (!empty($tmdb_info['vote_average'])) {
            $vote_average = (string)round((float)$tmdb_info['vote_average'], 1);
        }
    }
}

$og_type = ($media_type === 'tv') ? 'video.tv_show' : 'video.movie';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($og_title); ?></title>

    <!-- وسوم محركات البحث SEO -->
    <meta name="description" content="<?php echo e(mb_substr($og_desc, 0, 160)); ?>">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="<?php echo e($current_url); ?>">

    <!-- وسوم Open Graph لفيسبوك وتليجرام وواتساب -->
    <meta property="og:type" content="<?php echo e($og_type); ?>">
    <meta property="og:title" content="<?php echo e($og_title); ?>">
    <meta property="og:description" content="<?php echo e(mb_substr($og_desc, 0, 200)); ?>">
    <meta property="og:image" content="<?php echo e($og_image); ?>">
    <meta property="og:url" content="<?php echo e($current_url); ?>">
    <meta property="og:site_name" content="All In One">

    <!-- وسوم Twitter / X Cards -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo e($og_title); ?>">
    <meta name="twitter:description" content="<?php echo e(mb_substr($og_desc, 0, 200)); ?>">
    <meta name="twitter:image" content="<?php echo e($og_image); ?>">

    <link rel="stylesheet" href="assets/css/Allinone.css?v=4">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;900&display=swap" rel="stylesheet">
</head>
<body>

    <header class="pro-header">
        <div class="logo-container">
            <a href="index.php" class="logo">
                <h1>All In <span class="highlight">One</span></h1>
            </a>
        </div>
        <nav>
            <a href="wrestling.php" target="_blank" rel="noopener noreferrer">مصارعه</a> 
            <a href="cartoons.php" target="_blank" rel="noopener noreferrer">كرتون</a>  
            <a href="index.php">الرئيسية 🏠</a> 
            <a href="series.php" target="_blank" rel="noopener noreferrer">مسلسلات اجنبيه</a> 
            <a href="movies.php" target="_blank" rel="noopener noreferrer">افلام اجنبيه</a>   
        </nav>
    </header>

    <div class="ad-box ad-banner top-ad">
      مساحة إعلانية (728x90)
    </div>

<div class="details-layout-wrapper">

    <aside class="ad-sidebar right-ad">
        <div class="ad-placeholder vertical-ad">
            مساحة إعلانية (160x600)
        </div>
    </aside>

    <div class="movie-container">

        <div class="movie-details-grid">

            <div class="poster-side">
                <img id="details-poster" src="<?php echo e($og_image); ?>" alt="<?php echo e($movie['title']); ?>">
            </div>

            <div class="info-side">
                <h1 id="details-title"><?php echo e($movie['title']); ?></h1>

                <ul class="meta-data">
                    <li><strong>تاريخ الإصدار:</strong> <span id="details-date"><?php echo e($release_date); ?></span></li>
                    <li><strong>التقييم:</strong> <span class="rating" id="details-rating"><?php echo e($vote_average); ?></span></li>
                    <li style="color: #10b981;"><strong>المشاهدات:</strong> <span><?php echo number_format(intval($movie['views'] ?? 0)); ?> 👁️</span></li>
                </ul>

                <h3>القصة:</h3>
                <p class="story-line" id="details-overview">
                    <?php echo e($og_desc); ?>
                </p>

                <!-- تمرير الرقمين والـ type لصفحة المشاهدة والتحميل -->
                <a id="watch-db-btn" href="watch.php?db_id=<?php echo $safe_movie_id; ?>&id=<?php echo $tmdb_id; ?>&type=<?php echo e($media_type); ?>" class="dl-btn quality-1080" target="_blank" rel="noopener noreferrer">
                   مشاهدة وتحميل الآن 📥
                </a>
            </div>
        </div>

    </div>

    <aside class="ad-sidebar left-ad">
        <div class="ad-placeholder vertical-ad">
            مساحة إعلانية (160x600)
        </div>
    </aside>

</div>

    <div class="ad-box ad-banner bottom-ad">
      مساحة إعلانية (728x90)
    </div>

    <footer class="site-footer">
        <h3>All In One Movies</h3>
        <p>Copyright © 2026</p>
    </footer>

    <script>
        const currentTmdbId = <?php echo $tmdb_id; ?>;
    </script>
    <script src="assets/main.js?v=4"></script>

</body>
</html>
