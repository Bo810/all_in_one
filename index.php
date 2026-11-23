<?php
require 'db.php';

// إنشاء رمز حماية CSRF للجلسة لمنع الطلبات الوهمية
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 0. معالجة إرسال طلب فيلم أو عرض جديد مع حماية CSRF + Rate Limit بالـ IP والـ Session
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_request') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        echo "error";
        exit;
    }

    if (isset($_SESSION['last_req_time']) && (time() - $_SESSION['last_req_time']) < 120) {
        echo "spam";
        exit;
    }

    $ip        = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $req_title = mb_substr(trim($_POST['req_title'] ?? ''), 0, 100);
    $req_cat   = trim($_POST['req_cat'] ?? 'movies');
    $req_notes = mb_substr(trim($_POST['req_notes'] ?? ''), 0, 250);

    $allowed_cats = ['movies', 'series', 'wrestling', 'cartoons'];
    if (!in_array($req_cat, $allowed_cats, true)) {
        $req_cat = 'movies';
    }

    if ($req_title !== '') {
        try {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM requests WHERE ip = ? AND created_at > (NOW() - INTERVAL 2 MINUTE)");
            $chk->execute([$ip]);
            if ((int)$chk->fetchColumn() > 0) {
                echo "spam";
                exit;
            }

            $stmt = $pdo->prepare("INSERT INTO requests (title, category, notes, ip, created_at) VALUES (?, ?, ?, ?, NOW())");
            $stmt->execute([$req_title, $req_cat, $req_notes, $ip]);
            $_SESSION['last_req_time'] = time();
            echo "success";
        } catch (PDOException $e) {
            error_log('Request Insert Error: ' . $e->getMessage());
            echo "error";
        }
    } else {
        echo "empty";
    }
    exit;
}

// 1. إعدادات تقسيم الصفحات (Pagination) والبحث الآمن لأفلام قاعدة البيانات
$limit          = 12;
$page_db        = isset($_GET['p']) && is_numeric($_GET['p']) ? max(1, intval($_GET['p'])) : 1;
$search_q       = mb_substr(trim($_GET['q'] ?? ''), 0, 100);
$total_movies   = 0;
$total_pages_db = 1;
$movies         = [];
$trending_movies = [];

// نسحب الأعمدة العامة فقط بدون روابط التحميل
$public_cols = "id, title, tmdb_id, category, views, created_at";

try {
    if ($search_q !== '') {
        $like = '%' . addcslashes($search_q, '%_\\') . '%';
        $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM movies WHERE title LIKE ?");
        $count_stmt->execute([$like]);
        $total_movies = intval($count_stmt->fetchColumn());
    } else {
        $total_movies = intval($pdo->query("SELECT COUNT(*) FROM movies")->fetchColumn());
    }

    $total_pages_db = max(1, (int)ceil($total_movies / $limit));
    if ($page_db > $total_pages_db) {
        $page_db = $total_pages_db;
    }
    $offset = ($page_db - 1) * $limit;

    if ($search_q !== '') {
        $stmt = $pdo->prepare("SELECT $public_cols FROM movies WHERE title LIKE ? ORDER BY id DESC LIMIT ? OFFSET ?");
        $stmt->bindValue(1, $like, PDO::PARAM_STR);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $movies = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $pdo->prepare("SELECT $public_cols FROM movies ORDER BY id DESC LIMIT ? OFFSET ?");
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $movies = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // 2. سحب أعلى 5 أعمال مشاهدة لقسم (الأكثر مشاهدة 🔥)
    if ($search_q === '' && $page_db === 1) {
        $trend_stmt = $pdo->query("SELECT $public_cols FROM movies WHERE views > 0 ORDER BY views DESC LIMIT 5");
        $trending_movies = $trend_stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    error_log('Index Query Error: ' . $e->getMessage());
    $movies = [];
    $trending_movies = [];
    $total_pages_db = 1;
}


?>
<!DOCTYPE html>
<html lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>All In One | مشاهدة وتحميل أفلام ومسلسلات ومصارعة</title>

    <link rel="stylesheet" href="assets/css/Allinone.css?v=4">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;900&display=swap" rel="stylesheet">

    <meta name="description" content="موقع All In One هو الأفضل لمشاهدة وتحميل أحدث الأفلام العربية والأجنبية المترجمة، مسلسلات رمضان، وعروض المصارعة الحرة بجودات متعددة وروابط مباشرة وسريعة.">
    <meta name="keywords" content="افلام, مسلسلات, تحميل, مشاهدة, اون لاين, مترجم, اكشن, دراما, رعب, مصارعة, WWE, افلام 2026, All In One">
    <meta name="author" content="All In One">
    <meta name="robots" content="index, follow">
    <meta name="theme-color" content="#141414">

    <style>
        .db-pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            margin: 15px 0 40px;
            flex-wrap: wrap;
        }
        .db-page-link {
            background: #1f1f1f;
            color: #fff;
            border: 1px solid #333;
            padding: 8px 14px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: bold;
            font-size: 14px;
            transition: 0.3s;
        }
        .db-page-link:hover, .db-page-link.active {
            background: #e50914;
            border-color: #e50914;
            color: #fff;
        }
        .db-page-dots {
            color: #888;
            padding: 0 4px;
            font-weight: bold;
        }
        .views-badge {
            position: absolute;
            bottom: 10px;
            left: 10px;
            background: rgba(0, 0, 0, 0.8);
            color: #10b981;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: bold;
            z-index: 2;
        }

        /* ضبط الأعمدة الجانبية لتشمل 4 بانرات */
        .ad-sidebar {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        .sticky-ad-3 {
            position: sticky;
            top: 20px;
        }
        .sticky-ad-4 {
            position: sticky;
            top: 360px;
        }

        /* تنسيق نافذة طلب فيلم أو عرض مصارعة */
        .req-modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0;
            width: 100%; height: 100%;
            background: rgba(0, 0, 0, 0.85);
            z-index: 999999;
            justify-content: center;
            align-items: center;
            direction: rtl;
        }
        .req-modal-box {
            background: #1f1f1f;
            padding: 25px 30px;
            border-radius: 12px;
            width: 90%;
            max-width: 420px;
            border: 1px solid #333;
            border-top: 4px solid #ff9900;
            box-shadow: 0 10px 30px rgba(0,0,0,0.8);
            position: relative;
            text-align: right;
            font-family: 'Cairo', sans-serif;
        }
        .req-close-btn {
            position: absolute;
            top: 12px; left: 15px;
            background: none; border: none;
            color: #aaa; font-size: 22px;
            cursor: pointer;
        }
        .req-close-btn:hover { color: #fff; }
        .req-modal-box h3 {
            margin-top: 0;
            color: #ff9900;
            font-size: 20px;
            text-align: center;
        }
        .req-modal-box label {
            display: block;
            margin: 12px 0 5px;
            font-size: 14px;
            font-weight: bold;
            color: #ddd;
        }
        .req-modal-box input, .req-modal-box select, .req-modal-box textarea {
            width: 100%;
            padding: 10px 12px;
            border-radius: 6px;
            border: 1px solid #444;
            background: #2b2b2b;
            color: #fff;
            font-family: 'Cairo', sans-serif;
            font-size: 14px;
            box-sizing: border-box;
        }
        .req-submit-btn {
            background: #ff9900;
            color: #000;
            border: none;
            padding: 12px;
            width: 100%;
            border-radius: 6px;
            font-family: 'Cairo', sans-serif;
            font-size: 16px;
            font-weight: 900;
            cursor: pointer;
            margin-top: 18px;
            transition: 0.3s;
        }
        .req-submit-btn:hover { background: #e68a00; }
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

<div class="search-container" style="text-align: center; margin: 20px 0;">
    <form method="GET" action="index.php" id="db-search-form" style="display: inline;">
        <input type="text" name="q" id="search-input" value="<?php echo e($search_q); ?>" maxlength="100" placeholder="اكتب اسم الفيلم أو عرض المصارعة..." style="padding: 10px; width: 60%; border-radius: 5px;">
        <button type="submit" id="search-btn" style="padding: 10px 20px; background: #e50914; color: white; border: none; cursor: pointer; border-radius: 5px; font-family: 'Cairo', sans-serif; font-weight: bold;">بحث 🔍</button>
        <?php if ($search_q !== ''): ?>
            <a href="index.php" style="color: #ffc107; margin-right: 10px; text-decoration: none; font-size: 14px; font-weight: bold;">✖ إلغاء البحث</a>
        <?php endif; ?>
    </form>
</div>

<nav>
    <a href="wrestling.php">مصارعه</a> 
    <a href="cartoons.php">كرتون</a>   
    <a href="index.php">الرئيسية 🏠</a> 
    <a href="series.php">مسلسلات اجنبيه</a> 
    <a href="movies.php">افلام اجنبيه</a>
    <a href="javascript:void(0)" onclick="openRequestModal()" style="background: #ff9900; color: #000; padding: 4px 12px; border-radius: 4px; font-weight: bold;">📩 اطلب فيلم أو عرض</a>
    <?php if (isset($_SESSION['admin_logged']) && $_SESSION['admin_logged'] === true): ?>
        <a href="add-movie.php" target="_blank" rel="noopener noreferrer" style="background: #e50914; color: #fff; padding: 4px 10px; border-radius: 4px;">⚙️ لوحة التحكم</a>
    <?php endif; ?>
</nav>

<div class="main-layout">

    <!-- 4 بانرات إعلانية على اليمين -->
    <aside class="ad-sidebar right-sidebar">
        <div class="ad-placeholder ad-160">إعلان ثابت 1</div>
        <div class="ad-placeholder ad-160">إعلان ثابت 2</div>
        <div class="ad-placeholder ad-160 sticky-ad-3">إعلان ثابت 3</div>
        <div class="ad-placeholder ad-160 sticky-ad-4">إعلان ثابت 4</div>
    </aside>

    <section class="content-area">

        <!-- 1. قسم الأكثر مشاهدة -->
        <?php if (!empty($trending_movies)): ?>
            <h2 class="section-title" style="color: #ff9900;">الأكثر مشاهدة هذا الأسبوع 🔥</h2>
            <div class="movies-grid" id="trending-grid" style="margin-bottom: 40px;">
                <?php foreach ($trending_movies as $t_movie): ?>
                    <?php 
                        $t_id = intval($t_movie['id']);
                        $t_tmdb_id = intval($t_movie['tmdb_id']);
                        $t_type = ($t_movie['category'] === 'series') ? 'tv' : 'movie';
                        $t_click = ($t_tmdb_id > 0) 
                            ? "window.location.href='movie-details.php?db_id={$t_id}&id={$t_tmdb_id}&type={$t_type}'" 
                            : "window.location.href='watch.php?db_id={$t_id}'";
                    ?>
                    <div class="movie-card" onclick="<?php echo $t_click; ?>" style="cursor: pointer; border: 1px solid rgba(255, 153, 0, 0.3);">
                        <div class="poster-container">
                            <img class="db-custom-poster" 
                                 loading="lazy"
                                 data-id="<?php echo $t_tmdb_id; ?>" 
                                 data-type="<?php echo $t_type; ?>"
                                 src="https://placehold.co/300x450/1e1e1e/ffffff?text=Loading..." 
                                 alt="<?php echo e($t_movie['title']); ?>">
                            <span class="quality" style="background: #ff9900; color: #000; font-weight: bold;">رائج 🔥</span>
                            <span class="views-badge">👁️ <?php echo number_format(intval($t_movie['views'] ?? 0)); ?></span>
                            <div class="play-btn">▶</div>
                        </div>
                        <div class="movie-info">
                            <h3><?php echo e($t_movie['title']); ?></h3>
                            <p><?php echo !empty($t_movie['created_at']) ? date('Y-m-d', strtotime($t_movie['created_at'])) : ''; ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- 2. قسم أفلامك المضافة من قاعدة البيانات -->
        <?php if (!empty($movies)): ?>
            <h2 class="section-title" style="color: #28a745;">
                <?php echo $search_q !== '' ? 'نتائج البحث الحصرية عن: "' . e($search_q) . '" 🔍' : 'أحدث الإضافات الحصرية 🌟'; ?>
            </h2>
            <div class="movies-grid" id="custom-grid" style="margin-bottom: 20px;">
                <?php foreach ($movies as $movie): ?>
                    <?php 
                        $m_id = intval($movie['id']);
                        $tmdb_id = intval($movie['tmdb_id']);
                        $item_type = ($movie['category'] === 'series') ? 'tv' : 'movie';
                        $click_action = ($tmdb_id > 0) 
                            ? "window.location.href='movie-details.php?db_id={$m_id}&id={$tmdb_id}&type={$item_type}'" 
                            : "window.location.href='watch.php?db_id={$m_id}'";
                    ?>
                    <div class="movie-card db-searchable-card" onclick="<?php echo $click_action; ?>" style="cursor: pointer;">
                        <div class="poster-container">
                            <img class="db-custom-poster" 
                                 loading="lazy"
                                 data-id="<?php echo $tmdb_id; ?>" 
                                 data-type="<?php echo $item_type; ?>"
                                 src="https://placehold.co/300x450/1e1e1e/ffffff?text=Loading..." 
                                 alt="<?php echo e($movie['title']); ?>">
                            <span class="quality" style="background: #28a745; color: #fff;">حصري ✨</span>
                            <?php if (!empty($movie['views'])): ?>
                                <span class="views-badge">👁️ <?php echo number_format(intval($movie['views'])); ?></span>
                            <?php endif; ?>
                            <div class="play-btn">▶</div>
                        </div>
                        <div class="movie-info">
                            <h3><?php echo e($movie['title']); ?></h3>
                            <p><?php echo !empty($movie['created_at']) ? date('Y-m-d', strtotime($movie['created_at'])) : ''; ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($total_pages_db > 1): ?>
                <?php
                    $q_param    = ($search_q !== '') ? '&q=' . urlencode($search_q) : '';
                    $start_page = max(1, $page_db - 2);
                    $end_page   = min($total_pages_db, $page_db + 2);
                ?>
                <div class="db-pagination">
                    <?php if ($page_db > 1): ?>
                        <a href="?p=<?php echo ($page_db - 1) . $q_param; ?>" class="db-page-link">❮ السابق</a>
                    <?php endif; ?>

                    <?php if ($start_page > 1): ?>
                        <a href="?p=1<?php echo $q_param; ?>" class="db-page-link">1</a>
                        <?php if ($start_page > 2): ?>
                            <span class="db-page-dots">...</span>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                        <a href="?p=<?php echo $i . $q_param; ?>" class="db-page-link <?php echo ($i === $page_db) ? 'active' : ''; ?>">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($end_page < $total_pages_db): ?>
                        <?php if ($end_page < $total_pages_db - 1): ?>
                            <span class="db-page-dots">...</span>
                        <?php endif; ?>
                        <a href="?p=<?php echo $total_pages_db . $q_param; ?>" class="db-page-link"><?php echo $total_pages_db; ?></a>
                    <?php endif; ?>

                    <?php if ($page_db < $total_pages_db): ?>
                        <a href="?p=<?php echo ($page_db + 1) . $q_param; ?>" class="db-page-link">التالي ❯</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

        <?php elseif ($search_q !== ''): ?>
            <p style="text-align: center; color: #ffc107; margin-bottom: 30px; font-weight: bold;">
                ⚠️ لا توجد نتائج مطابقة في الإضافات الحصرية.. <a href="javascript:void(0)" onclick="openRequestModal()" style="color: #ff9900; text-decoration: underline;">اضغط هنا لطلب إضافته للموقع فوراً!</a>
            </p>
        <?php endif; ?>

        <!-- 3. قسم أفلام TMDB العامة المعتادة -->
        <h2 class="section-title">أحدث أفلام ومسلسلات السينما 🎬</h2>
        <div class="movies-grid" id="main-grid"></div>
    </section>

    <!-- 4 بانرات إعلانية على اليسار -->
    <aside class="ad-sidebar left-sidebar">
        <div class="ad-placeholder ad-160">إعلان ثابت 1</div>
        <div class="ad-placeholder ad-160">إعلان ثابت 2</div>
        <div class="ad-placeholder ad-160 sticky-ad-3">إعلان ثابت 3</div>
        <div class="ad-placeholder ad-160 sticky-ad-4">إعلان ثابت 4</div>
    </aside>
</div>
<br>

<div class="pagination">
    <a href="#" id="prev-btn" class="page-btn disable">❮ السابق</a>
    <div class="page-counter">صفحة <span id="current-page">1</span></div>
    <a href="#" id="next-btn" class="page-btn">التالي ❯</a>
</div>

<div class="wide-ad-banner">إعلان بالعرض (728x90)</div>

<a class="Telegram" href="https://t.me/+emHi2wKpsdM2Zjlk" target="_blank" rel="noopener noreferrer"> Telegram </a>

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
            <a href="contatc.html">اتصل بنا</a>
            <a href="privacy.html">سياسة الخصوصية</a>
        </div>
        <p class="copyright">© 2026 All In One - Made with ❤️ by You</p>
    </div>
</footer>

<!-- نافذة طلب فيلم أو عرض مصارعة -->
<div id="request-modal" class="req-modal-overlay">
    <div class="req-modal-box">
        <button class="req-close-btn" onclick="closeRequestModal()">✖</button>
        <h3>📩 اطلب فيلم أو عرض مصارعة</h3>
        <p style="color: #aaa; font-size: 13px; text-align: center; margin-bottom: 15px;">اكتب اسم العمل الذي تبحث عنه وسنقوم برفعه لك في أسرع وقت!</p>
        
        <form id="request-form" onsubmit="submitMediaRequest(event)">
            <input type="hidden" id="req_csrf" value="<?php echo e($_SESSION['csrf_token']); ?>">

            <label>اسم الفيلم / المسلسل / عرض المصارعة:</label>
            <input type="text" id="req_title" required maxlength="100" placeholder="مثال: WrestleMania 41 أو John Wick 4">

            <label>القسم:</label>
            <select id="req_cat">
                <option value="movies">أفلام أجنبية</option>
                <option value="series">مسلسلات أجنبية</option>
                <option value="wrestling">عروض مصارعة WWE</option>
                <option value="cartoons">كرتون وأنمي</option>
            </select>

            <label>ملاحظات إضافية (اختياري):</label>
            <textarea id="req_notes" rows="2" maxlength="250" placeholder="مثال: أرجو توفير جودة 1080p مترجم..."></textarea>

            <button type="submit" id="req_submit_btn" class="req-submit-btn">🚀 إرسال الطلب للإدارة</button>
        </form>
    </div>
</div>

<button id="scrollToTopBtn" onclick="window.scrollTo(0, 0)">⬆</button>
<div class="loader-container" id="loadingSpinner">
    <div class="spinner"></div>
</div> 

<script>
    try {
        localStorage.setItem('customMoviesDB', JSON.stringify(<?php echo json_encode($movies, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>));
    } catch (e) {}
</script>
<script src="assets/main.js?v=4"></script>

<script>
function openRequestModal() {
    document.getElementById('request-modal').style.display = 'flex';
}
function closeRequestModal() {
    document.getElementById('request-modal').style.display = 'none';
}
function submitMediaRequest(e) {
    e.preventDefault();
    const btn = document.getElementById('req_submit_btn');
    const title = document.getElementById('req_title').value;
    const cat = document.getElementById('req_cat').value;
    const notes = document.getElementById('req_notes').value;
    const csrf = document.getElementById('req_csrf').value;

    btn.disabled = true;
    btn.innerText = "⏳ جاري إرسال طلبك...";

    const params = new URLSearchParams();
    params.append('action', 'submit_request');
    params.append('csrf_token', csrf);
    params.append('req_title', title);
    params.append('req_cat', cat);
    params.append('req_notes', notes);

    fetch('index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: params.toString()
    })
    .then(res => res.text())
    .then(data => {
        if (data.trim() === 'success') {
            btn.style.background = '#28a745';
            btn.style.color = '#fff';
            btn.innerText = "✅ تم استلام طلبك بنجاح! سنضيفه قريباً";
            document.getElementById('request-form').reset();
            setTimeout(() => {
                closeRequestModal();
                btn.disabled = false;
                btn.style.background = '#ff9900';
                btn.style.color = '#000';
                btn.innerText = "🚀 إرسال الطلب للإدارة";
            }, 2000);
        } else if (data.trim() === 'spam') {
            btn.disabled = false;
            btn.style.background = '#dc3545';
            btn.style.color = '#fff';
            btn.innerText = "⏳ يرجى الانتظار دقيقتين قبل إرسال طلب آخر";
        } else {
            btn.disabled = false;
            btn.style.background = '#dc3545';
            btn.style.color = '#fff';
            btn.innerText = "❌ حدث خطأ، حاول مرة أخرى";
        }
    })
    .catch(() => {
        btn.disabled = false;
        btn.innerText = "❌ تعذر الاتصال، حاول مرة أخرى";
    });
}

function savePosterCache(cacheObj) {
    try {
        const keys = Object.keys(cacheObj);
        if (keys.length > 200) {
            delete cacheObj[keys[0]];
        }
        sessionStorage.setItem('tmdbPosterCache', JSON.stringify(cacheObj));
    } catch (e) {
        try { sessionStorage.removeItem('tmdbPosterCache'); } catch (_) {}
    }
}

document.addEventListener("DOMContentLoaded", () => {
    const apiKey = "69a5732e7325f05ad1e04c5d44edc1c1";
    let posterCache = {};
    try {
        posterCache = JSON.parse(sessionStorage.getItem('tmdbPosterCache') || '{}');
    } catch (e) { posterCache = {}; }

    document.querySelectorAll('.db-custom-poster').forEach(async (img) => {
        const numId = parseInt(img.getAttribute('data-id'), 10);
        const type = img.getAttribute('data-type');
        const card = img.closest('.movie-card');
        
        if (!Number.isNaN(numId) && numId > 0) {
            const cacheKey = `${type}_${numId}`;
            if (posterCache[cacheKey]) {
                img.src = posterCache[cacheKey].src;
                if (posterCache[cacheKey].isTv && card) {
                    const currentOnclick = card.getAttribute('onclick');
                    if (currentOnclick) card.setAttribute('onclick', currentOnclick.replace('type=movie', 'type=tv'));
                }
                return;
            }

            try {
                if (type === 'tv') {
                    const res = await fetch(`https://api.themoviedb.org/3/tv/${numId}?api_key=${apiKey}&language=ar-SA`);
                    const data = await res.json();
                    if (data.poster_path) {
                        const src = `https://image.tmdb.org/t/p/w500${data.poster_path}`;
                        img.src = src;
                        posterCache[cacheKey] = { src, isTv: true };
                        savePosterCache(posterCache);
                    }
                } else {
                    let res = await fetch(`https://api.themoviedb.org/3/movie/${numId}?api_key=${apiKey}&language=ar-SA`);
                    let data = await res.json();
                    let isTv = false;
                    if (!data.poster_path) {
                        res = await fetch(`https://api.themoviedb.org/3/tv/${numId}?api_key=${apiKey}&language=ar-SA`);
                        data = await res.json();
                        if (data.poster_path) {
                            isTv = true;
                            if (card) {
                                const currentOnclick = card.getAttribute('onclick');
                                if (currentOnclick) card.setAttribute('onclick', currentOnclick.replace('type=movie', 'type=tv'));
                            }
                        }
                    }
                    if (data.poster_path) {
                        const src = `https://image.tmdb.org/t/p/w500${data.poster_path}`;
                        img.src = src;
                        posterCache[cacheKey] = { src, isTv };
                        savePosterCache(posterCache);
                    }
                }
            } catch (e) {}
        }
    });
});
</script>

</body> 
</html>