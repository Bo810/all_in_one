<?php
require 'db.php';

// إخبار المتصفح ومحركات البحث أن هذا الملف هو خريطة موقع XML
header("Content-Type: application/xml; charset=utf-8");

// التعرف التلقائي على رابط موقعك سواء كنت على localhost أو استضافة حقيقية
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
$domain = $protocol . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">

    <!-- 1. الصفحات الرئيسية وأقسام الموقع -->
    <url>
        <loc><?php echo $domain; ?>/index.php</loc>
        <changefreq>daily</changefreq>
        <priority>1.0</priority>
    </url>
    <url>
        <loc><?php echo $domain; ?>/movies.php</loc>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
    <url>
        <loc><?php echo $domain; ?>/series.php</loc>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
    <url>
        <loc><?php echo $domain; ?>/wrestling.php</loc>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
    <url>
        <loc><?php echo $domain; ?>/cartoons.php</loc>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>

    <!-- 2. سحب جميع الأفلام والمسلسلات وعروض المصارعة تلقائياً من الداتا بيز -->
    <?php
    $stmt = $pdo->query("SELECT id, tmdb_id, category, created_at FROM movies ORDER BY id DESC");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)):
        $tmdb_id = intval($row['tmdb_id']);
        $type = ($row['category'] === 'series') ? 'tv' : 'movie';
        
        // تحديد الرابط المناسب لكل عمل
        if ($tmdb_id > 0) {
            $movie_url = $domain . "/movie-details.php?db_id=" . $row['id'] . "&amp;id=" . $tmdb_id . "&amp;type=" . $type;
        } else {
            $movie_url = $domain . "/watch.php?db_id=" . $row['id'];
        }
        
        $date = !empty($row['created_at']) ? date('Y-m-d', strtotime($row['created_at'])) : date('Y-m-d');
    ?>
    <url>
        <loc><?php echo $movie_url; ?></loc>
        <lastmod><?php echo $date; ?></lastmod>
        <changefreq>weekly</changefreq>
        <priority>0.8</priority>
    </url>
    <?php endwhile; ?>

</urlset>