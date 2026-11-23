<?php
require 'db.php';

// سحب رقم الفيلم من الرابط
$movie_id = isset($_GET['db_id']) ? intval($_GET['db_id']) : (isset($_GET['id']) ? intval($_GET['id']) : 0);
$movie = null;

// معالجة طلب الإبلاغ عن رابط تالف (AJAX)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'report_broken') {
    $rep_id = intval($_POST['movie_id'] ?? 0);
    if ($rep_id > 0) {
        $stmt = $pdo->prepare("UPDATE movies SET broken_report = 1 WHERE id = ?");
        $stmt->execute([$rep_id]);
        echo "success";
    }
    exit;
}

if ($movie_id > 0) {
    // 1. زيادة عداد المشاهدات مرة واحدة فقط لكل زائر خلال جلسته
    if (!isset($_SESSION['viewed_movies'])) {
        $_SESSION['viewed_movies'] = [];
    }
    if (!in_array($movie_id, $_SESSION['viewed_movies'])) {
        $update_views = $pdo->prepare("UPDATE movies SET views = views + 1 WHERE id = ?");
        $update_views->execute([$movie_id]);
        $_SESSION['viewed_movies'][] = $movie_id;
    }

    // 2. جلب بيانات الفيلم
    $stmt = $pdo->prepare("SELECT * FROM movies WHERE id = ?");
    $stmt->execute([$movie_id]);
    $movie = $stmt->fetch(PDO::FETCH_ASSOC);
}

// في حالة عدم وجود الفيلم
if (!$movie) {
    die("<div style='text-align:center; padding: 50px; font-family: Cairo, sans-serif; color: white; background: #141414; height: 100vh;'>
            <h2 style='color: #e50914;'>❌ عذراً، هذا المحتوى غير موجود أو تم حذفه.</h2>
            <a href='index.php' style='color: #007bff; text-decoration: none; font-size: 20px;'>العودة للرئيسية 🏠</a>
         </div>");
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All In One | <?php echo htmlspecialchars($movie['title']); ?> 📥</title>
    <link rel="stylesheet" href="assets/css/Allinone.css">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;900&display=swap" rel="stylesheet">
    
    <style>
        /* تنسيق النافذة المنبثقة للإعلان */
        .modal-overlay {
            display: none; position: fixed; top: 0; left: 0;
            width: 100%; height: 100%; 
            background: rgba(0, 0, 0, 0.95); 
            z-index: 999999; 
            justify-content: center; align-items: center;
        }

        .modal-content {
            background: #1f1f1f; 
            padding: 20px; 
            border: 2px solid #0e050585;
            border-radius: 10px; 
            text-align: center; 
            color: white;
            position: relative;
            width: 95%; 
            max-width: 350px;
        }
        
        .modal-ad-box {
            background: #000; 
            margin: 15px auto;
            display: flex; align-items: center; justify-content: center;
            border-radius: 5px; border: 1px dashed #333;
            width: 300px;
            height: 250px;
        }

        .timer-text { font-size: 20px; margin: 20px 0; color: #fff; }
        #countdown { color: #e50914; font-weight: bold; font-size: 30px; }

        .close-modal-btn {
            position: absolute;
            top: 10px;
            left: 15px;
            color: #aaa;
            font-size: 24px;
            cursor: pointer;
            background: none;
            border: none;
        }
        .close-modal-btn:hover { color: #fff; }

        /* ========================================================
           ✨ تصميم أزرار الجودات والأيقونات
           ======================================================== */
        .quality-buttons-list {
            display: flex;
            flex-direction: column;
            gap: 14px;
            width: 100%;
            max-width: 440px;
            margin-top: 15px;
        }

        .q-btn-pro {
            background: linear-gradient(145deg, #222222, #161616);
            color: #fff;
            border: 1px solid #383838;
            padding: 14px 18px;
            border-radius: 12px;
            cursor: pointer;
            font-family: 'Cairo', sans-serif;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all 0.3s ease;
            box-shadow: 0 5px 12px rgba(0, 0, 0, 0.5);
            width: 100%;
        }

        .q-info-right {
            display: flex;
            align-items: center;
            gap: 14px;
            text-align: right;
        }

        .q-res-badge {
            padding: 6px 12px;
            border-radius: 8px;
            font-weight: 900;
            font-size: 15px;
            min-width: 68px;
            text-align: center;
            box-shadow: 0 3px 6px rgba(0,0,0,0.4);
        }

        .q-text-group {
            display: flex;
            flex-direction: column;
        }

        .q-main-title {
            font-size: 16px;
            font-weight: 700;
            color: #fff;
        }

        .q-sub-desc {
            font-size: 12px;
            color: #aaa;
        }

        .q-dl-capsule {
            display: flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.08);
            padding: 8px 16px;
            border-radius: 50px;
            font-size: 14px;
            font-weight: 700;
            color: #fff;
            border: 1px solid rgba(255,255,255,0.1);
            transition: all 0.3s ease;
        }

        .q-dl-capsule svg {
            width: 20px;
            height: 20px;
            fill: currentColor;
            transition: transform 0.3s ease;
        }

        /* 1080p - أحمر */
        .q-1080-style { border-right: 5px solid #e50914; }
        .q-1080-style .q-res-badge { background: #e50914; color: #fff; }
        .q-1080-style:hover { border-color: #e50914; box-shadow: 0 6px 20px rgba(229, 9, 20, 0.3); transform: translateX(-5px); }
        .q-1080-style:hover .q-dl-capsule { background: #e50914; border-color: #e50914; }

        /* 720p - أزرق */
        .q-720-style { border-right: 5px solid #0088ff; }
        .q-720-style .q-res-badge { background: #0088ff; color: #fff; }
        .q-720-style:hover { border-color: #0088ff; box-shadow: 0 6px 20px rgba(0, 136, 255, 0.3); transform: translateX(-5px); }
        .q-720-style:hover .q-dl-capsule { background: #0088ff; border-color: #0088ff; }

        /* 480p - ذهبي */
        .q-480-style { border-right: 5px solid #ff9900; }
        .q-480-style .q-res-badge { background: #ff9900; color: #000; }
        .q-480-style:hover { border-color: #ff9900; box-shadow: 0 6px 20px rgba(255, 153, 0, 0.3); transform: translateX(-5px); }
        .q-480-style:hover .q-dl-capsule { background: #ff9900; color: #000; border-color: #ff9900; }

        /* سيرفر بديل - أخضر */
        .q-srv-style { border-right: 5px solid #10b981; }
        .q-srv-style .q-res-badge { background: #10b981; color: #fff; }
        .q-srv-style:hover { border-color: #10b981; box-shadow: 0 6px 20px rgba(16, 185, 129, 0.3); transform: translateX(-5px); }
        .q-srv-style:hover .q-dl-capsule { background: #10b981; border-color: #10b981; }

        .q-btn-pro:hover .q-dl-capsule svg {
            transform: translateY(3px);
        }

        /* تصميم زر الإبلاغ عن رابط تالف */
        .report-btn {
            background: transparent;
            color: #aaa;
            border: 1px dashed #555;
            padding: 8px 15px;
            border-radius: 8px;
            cursor: pointer;
            font-family: 'Cairo', sans-serif;
            font-size: 13px;
            margin-top: 15px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: 0.3s;
        }
        .report-btn:hover {
            color: #ffc107;
            border-color: #ffc107;
            background: rgba(255, 193, 7, 0.05);
        }
        
        @media (min-width: 768px) {
            .modal-content { max-width: 600px; padding: 40px; }
            .modal-ad-box { width: 500px; height: 400px; }
            .timer-text { font-size: 24px; }
            #countdown { font-size: 40px; }
        }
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

    <div class="ad-box ad-banner watch-top-ad">مساحة إعلانية علوية</div>

    <div class="details-layout-wrapper">
        <aside class="ad-sidebar watch-right-ad">
            <div class="ad-box ad-tall" style="margin: 0;">إعلان يمين</div>
        </aside>

        <div class="content-area" style="flex: 1; max-width: 1000px;">
            <div class="details-card-layout">
                <div class="top-split">
                    <div class="info-side">
                        <div class="header-row">
                            <h1 id="watch-title"><?php echo htmlspecialchars($movie['title']); ?></h1>
                            <span class="quality-badge red-badge">BluRay</span>
                        </div>
                        <ul class="meta-data-row">
                            <li>📅 <span id="watch-date">--</span></li>
                            <li>⭐ <span id="watch-rating">0.0</span></li>
                            <!-- عداد المشاهدات -->
                            <li style="color: #10b981; font-weight: bold;">👁️ <span><?php echo number_format($movie['views'] ?? 1); ?></span> مشاهدة</li>
                        </ul>
                        <h3>قصة العمل:</h3>
                        <p id="watch-overview" class="story-line">...</p>
                        
                        <div class="download-section">
                            <h3 style="color: var(--main-color); margin-bottom: 10px;">
                                📥 اختر الجودة المناسبة للتحميل:
                            </h3>
                            
                            <!-- أزرار الجودات المؤمنة بملف go.php -->
                            <div class="quality-buttons-list" id="real-db-downloads">
                                
                                <!-- زر 1080p -->
                                <button class="q-btn-pro q-1080-style" onclick="startAdTimer('go.php?id=<?php echo $movie['id']; ?>&q=1080', '1080p FHD')">
                                    <div class="q-info-right">
                                        <span class="q-res-badge">1080p</span>
                                        <div class="q-text-group">
                                            <span class="q-main-title">تحميل بجودة 1080p FHD</span>
                                            <span class="q-sub-desc">أعلى نقاء للصورة والصوت (Full HD)</span>
                                        </div>
                                    </div>
                                    <div class="q-dl-capsule">
                                        <span>تحميل</span>
                                        <svg viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
                                    </div>
                                </button>

                                <!-- زر 720p -->
                                <button class="q-btn-pro q-720-style" onclick="startAdTimer('go.php?id=<?php echo $movie['id']; ?>&q=720', '720p HD')">
                                    <div class="q-info-right">
                                        <span class="q-res-badge">720p</span>
                                        <div class="q-text-group">
                                            <span class="q-main-title">تحميل بجودة 720p HD</span>
                                            <span class="q-sub-desc">جودة عالية وحجم متوسط ومناسب</span>
                                        </div>
                                    </div>
                                    <div class="q-dl-capsule">
                                        <span>تحميل</span>
                                        <svg viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
                                    </div>
                                </button>

                                <!-- زر 480p -->
                                <button class="q-btn-pro q-480-style" onclick="startAdTimer('go.php?id=<?php echo $movie['id']; ?>&q=480', '480p SD')">
                                    <div class="q-info-right">
                                        <span class="q-res-badge">480p</span>
                                        <div class="q-text-group">
                                            <span class="q-main-title">تحميل بجودة 480p SD</span>
                                            <span class="q-sub-desc">جودة متوسطة لتوفير باقة الإنترنت</span>
                                        </div>
                                    </div>
                                    <div class="q-dl-capsule">
                                        <span>تحميل</span>
                                        <svg viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
                                    </div>
                                </button>

                                <!-- زر السيرفر البديل -->
                                <button class="q-btn-pro q-srv-style" onclick="startAdTimer('go.php?id=<?php echo $movie['id']; ?>&q=vip', 'السيرفر السريع')">
                                    <div class="q-info-right">
                                        <span class="q-res-badge">VIP</span>
                                        <div class="q-text-group">
                                            <span class="q-main-title">سيرفر تحميل مباشر</span>
                                            <span class="q-sub-desc">سيرفر بديل فائق السرعة</span>
                                        </div>
                                    </div>
                                    <div class="q-dl-capsule">
                                        <span>تحميل</span>
                                        <svg viewBox="0 0 24 24"><path d="M19 9h-4V3H9v6H5l7 7 7-7zM5 18v2h14v-2H5z"/></svg>
                                    </div>
                                </button>

                            </div>

                            <!-- زر الإبلاغ عن رابط لا يعمل -->
                            <button id="report-broken-btn" class="report-btn" onclick="reportBrokenLink(<?php echo $movie['id']; ?>)">
                                ⚠️ هل واجهت مشكلة في التحميل؟ اضغط للإبلاغ عن رابط تالف
                            </button>

                            <!-- عنصر مخفي لمنع تعارض ملف main.js -->
                            <div id="watch-downloads" style="display: none;"></div>
                        </div>
                    </div>
                    <div class="poster-side-watch">
                        <img id="watch-poster" src="assets/images/placeholder.jpg" alt="Poster">
                    </div>
                </div>

                <hr style="border-color: #333; margin: 40px 0;">

                <section class="internal-section">
                    <h2 class="section-gold-title">👥 طاقم العمل</h2>
                    <div class="cast-grid" id="watch-cast"></div>
                </section>

                <hr style="border-color: #333; margin: 40px 0;">

                <section class="internal-section">
                    <h2 class="section-gold-title">🔥 أعمال مشابهة</h2>
                    <div class="movies-grid" id="watch-recommendations"></div>
                </section>
            </div> 
        </div> 

        <aside class="ad-sidebar watch-left-ad">
            <div class="ad-box ad-tall" style="margin: 0;">إعلان يسار</div>
        </aside>
    </div>

    <div class="ad-box ad-banner watch-bottom-ad">مساحة إعلانية سفلية</div>

    <footer class="site-footer">
        <p>© 2026 All In One Movies</p>
    </footer>

    <!-- نافذة الإعلان والعداد -->
    <div id="ad-modal" class="modal-overlay">
        <div class="modal-content">
            <button class="close-modal-btn" onclick="closeAdModal()" title="إغلاق">✖</button>
            <h3 id="modal-quality-title" style="color: #e50914;">⏳ جاري تجهيز الرابط الخاص بك...</h3>
            
            <div class="modal-ad-box">
                <span style="color:#777">مساحة إعلان 300x250</span>
            </div>

            <div id="timer-msg" class="timer-text">
                الرابط يجهز بعد: <br><span id="countdown">30</span> ثانية
            </div>

            <a id="final-download-btn" href="#" target="_blank" class="dl-btn q-1080" 
               style="display: none; justify-content: center; width: 100%; text-decoration: none; padding: 15px; border-radius: 5px; background: #27ae60; color: white; font-weight: bold; font-size: 18px; box-sizing: border-box;">
               🚀 الذهاب للرابط الآن
            </a>
        </div>
    </div>

    <script>
        const currentTmdbId = <?php echo isset($_GET['id']) ? intval($_GET['id']) : (isset($movie['tmdb_id']) ? intval($movie['tmdb_id']) : 0); ?>;
        let activeTimer = null;

        function startAdTimer(selectedQualityLink, qualityName) {
            const modal = document.getElementById("ad-modal");
            const countdownEl = document.getElementById("countdown");
            const finalBtn = document.getElementById("final-download-btn");
            const timerMsg = document.getElementById("timer-msg");
            const modalTitle = document.getElementById("modal-quality-title");
            
            if (activeTimer) {
                clearInterval(activeTimer);
            }

            modalTitle.innerText = "⏳ تجهيز رابط جودة (" + qualityName + ")...";
            finalBtn.href = selectedQualityLink;   
            finalBtn.style.display = "none";
            timerMsg.style.display = "block";
            modal.style.display = "flex"; 
            
            let timeLeft = 30;
            countdownEl.innerText = timeLeft;
            
            activeTimer = setInterval(() => {
                timeLeft--;
                countdownEl.innerText = timeLeft;
            
                if (timeLeft <= 0) {
                    clearInterval(activeTimer);
                    timerMsg.style.display = "none"; 
                    finalBtn.style.display = "flex"; 
                }
            }, 1000);
        }

        function closeAdModal() {
            const modal = document.getElementById("ad-modal");
            modal.style.display = "none";
            if (activeTimer) {
                clearInterval(activeTimer);
            }
        }

        // دالة إرسال بلاغ الرابط التالف بدون ريفرش
        function reportBrokenLink(movieId) {
            const btn = document.getElementById('report-broken-btn');
            btn.disabled = true;
            btn.innerText = "⏳ جاري إرسال البلاغ للإدارة...";

            fetch('watch.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=report_broken&movie_id=' + movieId
            })
            .then(response => response.text())
            .then(data => {
                btn.style.color = "#28a745";
                btn.style.borderColor = "#28a745";
                btn.innerText = "✅ تم إبلاغ الإدارة، سيتم إصلاح الرابط قريباً!";
            })
            .catch(err => {
                btn.innerText = "❌ حدث خطأ، حاول لاحقاً.";
            });
        }
    </script>

    <script src="assets/main.js"></script>

</body>
</html>