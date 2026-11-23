<?php
require 'db.php';

// سحب db_id عشان ميتعارضش مع الجافاسكريبت
$movie_id = isset($_GET['db_id']) ? intval($_GET['db_id']) : (isset($_GET['id']) ? intval($_GET['id']) : 0);
$movie = null;

if ($movie_id > 0) {
    // جلب بيانات الفيلم من قاعدة البيانات
    $stmt = $pdo->prepare("SELECT * FROM movies WHERE id = ?");
    $stmt->execute([$movie_id]);
    $movie = $stmt->fetch(PDO::FETCH_ASSOC);
}

// في حالة عدم وجود الفيلم أو خطأ في الرابط
if (!$movie) {
    die("<div style='text-align:center; padding: 50px; font-family: Cairo, sans-serif; color: white; background: #141414; height: 100vh;'>
            <h2 style='color: #e50914;'>❌ عذراً، هذا المحتوى غير موجود أو تم حذفه.</h2>
            <a href='index.php' style='color: #007bff; text-decoration: none; font-size: 20px;'>العودة للرئيسية 🏠</a>
         </div>");
}

// =========================================================================
// 🌐 تجهيز بيانات المعاينة الذكية (Dynamic Meta Tags) للسوشيال ميديا وجوجل
// =========================================================================
$tmdb_id = intval($movie['tmdb_id'] ?? 0);
$media_type = (isset($_GET['type']) && $_GET['type'] === 'tv') || ($movie['category'] === 'series') ? 'tv' : 'movie';

$og_title = "مشاهدة وتحميل " . $movie['title'] . " | All In One";
$og_desc = "شاهد وحمل الآن " . $movie['title'] . " بجودات متعددة (1080p, 720p, 480p) وروابط مباشرة وسريعة على موقع All In One.";
$og_image = "assets/images/placeholder.jpg"; 
$release_date = "--";
$vote_average = "0.0";

// جلب البوستر والقصة من TMDB عبر السيرفر لتظهر في تليجرام وفيسبوك وواتساب
if ($tmdb_id > 0) {
    $api_key = "69a5732e7325f05ad1e04c5d44edc1c1";
    $tmdb_url = "https://api.themoviedb.org/3/{$media_type}/{$tmdb_id}?api_key={$api_key}&language=ar-SA";
    
    $ctx = stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true]]);
    $response = @file_get_contents($tmdb_url, false, $ctx);
    
    if ($response) {
        $tmdb_data = json_decode($response, true);
        
        // لو كان مسجلاً كفيلم وهو مسلسل (أو العكس)، نجرب القسم الآخر تلقائياً
        if (empty($tmdb_data['poster_path']) && $media_type === 'movie') {
            $response = @file_get_contents("https://api.themoviedb.org/3/tv/{$tmdb_id}?api_key={$api_key}&language=ar-SA", false, $ctx);
            if ($response) {
                $tmdb_data = json_decode($response, true);
                $media_type = 'tv';
            }
        }

        if (!empty($tmdb_data['overview'])) {
            $og_desc = $tmdb_data['overview'];
        }
        if (!empty($tmdb_data['poster_path'])) {
            $og_image = "https://image.tmdb.org/t/p/w500" . $tmdb_data['poster_path'];
        }
        if (!empty($tmdb_data['release_date'])) {
            $release_date = $tmdb_data['release_date'];
        } elseif (!empty($tmdb_data['first_air_date'])) {
            $release_date = $tmdb_data['first_air_date'];
        }
        if (!empty($tmdb_data['vote_average'])) {
            $vote_average = round($tmdb_data['vote_average'], 1);
        }
    }
}

// تكوين الرابط الكامل للصفحة الحالية
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
$current_url = $protocol . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($og_title); ?></title>
    
    <!-- وسوم محركات البحث SEO -->
    <meta name="description" content="<?php echo htmlspecialchars(mb_substr($og_desc, 0, 160)); ?>">
    <meta name="robots" content="index, follow">

    <!-- وسوم Open Graph لفيسبوك وتليجرام وواتساب -->
    <meta property="og:type" content="video.movie">
    <meta property="og:title" content="<?php echo htmlspecialchars($og_title); ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars(mb_substr($og_desc, 0, 200)); ?>">
    <meta property="og:image" content="<?php echo htmlspecialchars($og_image); ?>">
    <meta property="og:url" content="<?php echo htmlspecialchars($current_url); ?>">
    <meta property="og:site_name" content="All In One">

    <!-- وسوم Twitter / X Cards -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo htmlspecialchars($og_title); ?>">
    <meta name="twitter:description" content="<?php echo htmlspecialchars(mb_substr($og_desc, 0, 200)); ?>">
    <meta name="twitter:image" content="<?php echo htmlspecialchars($og_image); ?>">

    <link rel="stylesheet" href="assets/css/Allinone.css">
</head>
<body>

    <header class="pro-header">
        <div class="logo-container">
            <a href="index.php" class="logo">
                <h1>All In <span class="highlight">One</span></h1>
            </a>
        </div>
        <nav>
            <a href="wrestling.php" target="_blank">مصارعه</a> 
            <a href="cartoons.php" target="_blank">كرتون</a>  
            <a href="index.php">الرئيسية 🏠</a> 
            <a href="series.php" target="_blank">مسلسلات اجنبيه</a> 
            <a href="movies.php" target="_blank">افلام اجنبيه</a>   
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
                <img id="details-poster" src="<?php echo htmlspecialchars($og_image); ?>" alt="<?php echo htmlspecialchars($movie['title']); ?>">
            </div>

            <div class="info-side">
                <h1 id="details-title"><?php echo htmlspecialchars($movie['title']); ?></h1>
                
                <ul class="meta-data">
                    <li><strong>تاريخ الإصدار:</strong> <span id="details-date"><?php echo htmlspecialchars($release_date); ?></span></li>
                    <li><strong>التقييم:</strong> <span class="rating" id="details-rating"><?php echo htmlspecialchars($vote_average); ?></span></li>
                    <li style="color: #10b981;"><strong>المشاهدات:</strong> <span><?php echo number_format($movie['views'] ?? 0); ?> 👁️</span></li>
                </ul>

                <h3>القصة:</h3>
                <p class="story-line" id="details-overview">
                    <?php echo htmlspecialchars($og_desc); ?>
                </p>

                <!-- تمرير الرقمين والـ type لصفحة المشاهدة والتحميل -->
                <a id="watch-db-btn" href="watch.php?db_id=<?php echo $movie['id']; ?>&id=<?php echo $tmdb_id; ?>&type=<?php echo $media_type; ?>" class="dl-btn quality-1080" target="_blank">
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

    <!-- المتغير ده بيساعد ملف main.js إنه يجيب القصة والتقييم من TMDB -->
    <script>
        const currentTmdbId = <?php echo $tmdb_id; ?>;
    </script>
    <script src="assets/main.js"></script>

</body>
</html>