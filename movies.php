<?php
session_start();
require 'db.php';

// ==========================================
// ⚙️ إعدادات القسم (تتغير حسب كل صفحة)
// ==========================================
$category_filter = 'movies'; // القسم في الداتا بيز (movies, series, wrestling, cartoons)
$page_title_ar = 'أفلام أجنبية'; // اسم القسم اللي هيظهر للزائر
// ==========================================

// إعدادات تقسيم الصفحات (Pagination)
$limit = 12; // عدد الإضافات في كل صفحة
$page_db = isset($_GET['p']) && is_numeric($_GET['p']) ? max(1, intval($_GET['p'])) : 1;
$offset = ($page_db - 1) * $limit;

$search_q = trim($_GET['q'] ?? '');

if ($search_q !== '') {
    // بحث داخل القسم فقط
    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM movies WHERE category = ? AND title LIKE ?");
    $count_stmt->execute([$category_filter, "%$search_q%"]);
    $total_movies = $count_stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT * FROM movies WHERE category = ? AND title LIKE ? ORDER BY id DESC LIMIT $limit OFFSET $offset");
    $stmt->execute([$category_filter, "%$search_q%"]);
    $movies_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    // عرض إضافات القسم فقط
    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM movies WHERE category = ?");
    $count_stmt->execute([$category_filter]);
    $total_movies = $count_stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT * FROM movies WHERE category = ? ORDER BY id DESC LIMIT $limit OFFSET $offset");
    $stmt->execute([$category_filter]);
    $movies_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$total_pages_db = ceil($total_movies / $limit);
?>
<!doctype html> 
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All In One | <?php echo $page_title_ar; ?> 🍿🎥</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/Allinone.css">
    <meta name="description" content="All in one, You Will Find All what you want here, Movies, series, And More" />
    <style>
        /* تنسيق أزرار صفحات الداتا بيز */
        .db-pagination { display: flex; justify-content: center; align-items: center; gap: 8px; margin: 15px 0 40px; flex-wrap: wrap; }
        .db-page-link { background: #1f1f1f; color: #fff; border: 1px solid #333; padding: 8px 14px; border-radius: 6px; text-decoration: none; font-weight: bold; font-size: 14px; transition: 0.3s; }
        .db-page-link:hover, .db-page-link.active { background: #e50914; border-color: #e50914; color: #fff; }
        .views-badge { position: absolute; bottom: 10px; left: 10px; background: rgba(0, 0, 0, 0.8); color: #10b981; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: bold; z-index: 2; }
    </style>
</head>

<body>
    
    <header class="pro-header">
        <div class="logo-container">
            <a href="index.php" class="logo">
                <h1>All In <span class="highlight">One</span></h1>
            </a>
        </div>
    </header>

    <!-- شريط البحث المدمج مربوط بالداتا بيز -->
    <div class="search-container" style="text-align: center; margin: 20px 0;">
        <form method="GET" action="" style="display: inline;">
            <button type="submit" id="search-btn" style="padding: 10px 20px; background: #e50914; color: white; border: none; cursor: pointer; border-radius: 0 5px 5px 0;">بحث 🔍</button>
            <input type="text" name="q" id="search-input" value="<?php echo htmlspecialchars($search_q); ?>" placeholder="ابحث في قسم <?php echo $page_title_ar; ?>..." style="padding: 10px; width: 60%; border-radius: 5px 0 0 5px; border: 1px solid #444; background: #2b2b2b; color: #fff;">
            <?php if ($search_q !== ''): ?>
                <a href="?" style="color: #ffc107; margin-right: 10px; text-decoration: none; font-size: 14px; font-weight: bold;">✖ إلغاء البحث</a>
            <?php endif; ?>
        </form>
    </div>
    
    <nav>
        <a href="wrestling.php" <?php echo $category_filter == 'wrestling' ? 'style="color:#e50914;"' : ''; ?>>مصارعه</a> 
        <a href="cartoons.php" <?php echo $category_filter == 'cartoons' ? 'style="color:#e50914;"' : ''; ?>>كرتون</a>   
        <a href="index.php">الرئيسية 🏠</a> 
        <a href="series.php" <?php echo $category_filter == 'series' ? 'style="color:#e50914;"' : ''; ?>>مسلسلات اجنبيه</a> 
        <a href="movies.php" <?php echo $category_filter == 'movies' ? 'style="color:#e50914;"' : ''; ?>>افلام اجنبيه</a>   
        <?php if (isset($_SESSION['admin_logged']) && $_SESSION['admin_logged'] === true): ?>
            <a href="add-movie.php" target="_blank" style="background: #e50914; color: #fff; padding: 4px 10px; border-radius: 4px;">+ إضافة فيلم</a>
        <?php endif; ?>
    </nav>

    <div class="main-layout">

        <aside class="ad-sidebar right-sidebar">
            <div class="ad-placeholder ad-160">إعلان ثابت 1</div>
            <div class="ad-placeholder ad-160">إعلان ثابت 2</div>
        </aside>

        <section class="content-area">
            <h2 class="section-title">
                <?php echo $search_q !== '' ? 'نتائج البحث عن: "' . htmlspecialchars($search_q) . '"' : 'أحدث الـ ' . $page_title_ar . ' 🎬'; ?>
            </h2>
            
            <div class="movies-grid" id="movies-category-grid">
                <?php if (!empty($movies_list)): ?>
                    <?php foreach ($movies_list as $movie): ?>
                        <?php 
                            $tmdb_id = intval($movie['tmdb_id']); 
                            $item_type = ($movie['category'] === 'series') ? 'tv' : 'movie';
                            $click_action = ($tmdb_id > 0) 
                                ? "window.location.href='movie-details.php?db_id={$movie['id']}&id={$tmdb_id}&type={$item_type}'" 
                                : "window.location.href='watch.php?db_id={$movie['id']}'";
                        ?>
                        <div class="movie-card" onclick="<?php echo $click_action; ?>" style="cursor: pointer;">
                            <div class="poster-container">
                                <img class="db-custom-poster" 
                                     data-id="<?php echo $tmdb_id; ?>" 
                                     data-type="<?php echo $item_type; ?>"
                                     src="https://placehold.co/300x450/1e1e1e/ffffff?text=Loading..." 
                                     alt="<?php echo htmlspecialchars($movie['title']); ?>">
                                <span class="quality" style="background: #e50914; color: #fff;">حصري</span>
                                <?php if (!empty($movie['views'])): ?>
                                    <span class="views-badge">👁️ <?php echo number_format($movie['views']); ?></span>
                                <?php endif; ?>
                                <div class="play-btn">▶</div>
                            </div>
                            <div class="movie-info">
                                <h3><?php echo htmlspecialchars($movie['title']); ?></h3>
                                <p><?php echo date('Y-m-d', strtotime($movie['created_at'])); ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="text-align: center; width: 100%; color: #aaa;">لم يتم العثور على محتوى في هذا القسم.</p>
                <?php endif; ?>
            </div>
        </section>

        <aside class="ad-sidebar left-sidebar">
            <div class="ad-placeholder ad-160">إعلان ثابت 1</div>
            <div class="ad-placeholder ad-160">إعلان ثابت 2</div>
        </aside>

    </div>
        
    <br>

    <!-- تقسيم الصفحات الديناميكي -->
    <?php if ($total_pages_db > 1): ?>
        <div class="db-pagination">
            <?php if ($page_db > 1): ?>
                <a href="?p=<?php echo $page_db - 1; ?><?php echo $search_q !== '' ? '&q='.urlencode($search_q) : ''; ?>" class="db-page-link">❮ السابق</a>
            <?php endif; ?>

            <?php for ($i = 1; $i <= $total_pages_db; $i++): ?>
                <a href="?p=<?php echo $i; ?><?php echo $search_q !== '' ? '&q='.urlencode($search_q) : ''; ?>" class="db-page-link <?php echo ($i === $page_db) ? 'active' : ''; ?>">
                    <?php echo $i; ?>
                </a>
            <?php endfor; ?>

            <?php if ($page_db < $total_pages_db): ?>
                <a href="?p=<?php echo $page_db + 1; ?><?php echo $search_q !== '' ? '&q='.urlencode($search_q) : ''; ?>" class="db-page-link">التالي ❯</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="wide-ad-banner">
        إعلان بالعرض (728x90)
    </div>

    <div style="text-align: center; margin: 20px;">
        <a class="Telegram" href="https://t.me/+emHi2wKpsdM2Zjlk" style="color: #0088cc; font-size: 18px; text-decoration: none; font-weight: bold;">
            Join Telegram Channel 📢
        </a>
    </div>

    <footer class="site-footer">
        <div class="footer-content">
            <h3>All In <span class="highlight">One</span></h3>
            <p>
                موقع All In One هو الأفضل لمشاهدة الأفلام والمسلسلات. 
                <br>
                <span class="disclaimer">تنويه: نحن لا نستضيف أي ملفات فيديو على خوادمنا. جميع المحتويات هي روابط خارجية.</span>
            </p>
            <div class="footer-links">
                <a href="dmca.html">إخلاء المسؤولية (DMCA)</a>
                <a href="contact.html">اتصل بنا</a>
                <a href="#">سياسة الخصوصية</a>
            </div>
            <p class="copyright">© 2026 All In One</p>
        </div>
    </footer>

    <button id="scrollToTopBtn" onclick="window.scrollTo(0, 0)">⬆</button>

    <div class="loader-container" id="loadingSpinner">
        <div class="spinner"></div>
    </div>

    <script src="assets/main.js"></script>
    
    <!-- سكريبت جلب بوسترات TMDB -->
    <script>
    document.addEventListener("DOMContentLoaded", () => {
        const apiKey = "69a5732e7325f05ad1e04c5d44edc1c1";
        document.querySelectorAll('.db-custom-poster').forEach(async (img) => {
            const id = img.getAttribute('data-id');
            const type = img.getAttribute('data-type');
            const card = img.closest('.movie-card');
            
            if (id && id > 0) {
                try {
                    let res = await fetch(`https://api.themoviedb.org/3/${type}/${id}?api_key=${apiKey}&language=ar-SA`);
                    let data = await res.json();
                    
                    // محاولة بديلة لو كان مسجل كفيلم وهو مسلسل
                    if (!data.poster_path && type === 'movie') {
                        res = await fetch(`https://api.themoviedb.org/3/tv/${id}?api_key=${apiKey}&language=ar-SA`);
                        data = await res.json();
                        if (data.poster_path && card) {
                            const currentOnclick = card.getAttribute('onclick');
                            card.setAttribute('onclick', currentOnclick.replace('type=movie', 'type=tv'));
                        }
                    }
                    if (data.poster_path) {
                        img.src = `https://image.tmdb.org/t/p/w500${data.poster_path}`;
                    }
                } catch (e) {}
            }
        });
    });
    </script>
</body> 
</html>