<?php
require 'db.php';

// 1. ضبط الهيدرز لتعريف الملف كخريطة موقع XML قابلة للتخزين المؤقت لمحركات البحث
if (!headers_sent()) {
    header('Content-Type: application/xml; charset=UTF-8');
    header('Cache-Control: public, max-age=3600');
    header_remove('Pragma');
    header_remove('Expires');
}

// 2. التعرف الآمن على رابط الموقع ومنع حقن الهيدر (Host Header Injection)
$protocol   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
$safe_host  = preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
$script_dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$domain     = $protocol . $safe_host . $script_dir;

function xmlEsc($str) {
    return htmlspecialchars((string)$str, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

$today = date('Y-m-d');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">

    <!-- 1. الصفحات الرئيسية وأقسام الموقع -->
    <url>
        <loc><?php echo xmlEsc($domain . '/index.php'); ?></loc>
        <lastmod><?php echo $today; ?></lastmod>
        <changefreq>daily</changefreq>
        <priority>1.0</priority>
    </url>
    <url>
        <loc><?php echo xmlEsc($domain . '/movies.php'); ?></loc>
        <lastmod><?php echo $today; ?></lastmod>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
    <url>
        <loc><?php echo xmlEsc($domain . '/series.php'); ?></loc>
        <lastmod><?php echo $today; ?></lastmod>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
    <url>
        <loc><?php echo xmlEsc($domain . '/wrestling.php'); ?></loc>
        <lastmod><?php echo $today; ?></lastmod>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
    <url>
        <loc><?php echo xmlEsc($domain . '/cartoons.php'); ?></loc>
        <lastmod><?php echo $today; ?></lastmod>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>

    <!-- 2. سحب جميع الأعمال تلقائياً من قاعدة البيانات (بحد أقصى 49,900 رابط حسب معايير جوجل) -->
<?php
try {
    $stmt = $pdo->query("SELECT id, tmdb_id, category, created_at FROM movies ORDER BY id DESC LIMIT 49900");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)):
        $m_id    = intval($row['id']);
        $tmdb_id = max(0, intval($row['tmdb_id'] ?? 0));
        $type    = (($row['category'] ?? '') === 'series') ? 'tv' : 'movie';

        if ($tmdb_id > 0) {
            $movie_url = $domain . '/movie-details.php?db_id=' . $m_id . '&id=' . $tmdb_id . '&type=' . $type;
        } else {
            $movie_url = $domain . '/watch.php?db_id=' . $m_id;
        }

        $ts   = !empty($row['created_at']) ? strtotime((string)$row['created_at']) : false;
        $date = ($ts !== false && $ts > 0) ? date('Y-m-d', $ts) : $today;
?>
    <url>
        <loc><?php echo xmlEsc($movie_url); ?></loc>
        <lastmod><?php echo $date; ?></lastmod>
        <changefreq>weekly</changefreq>
        <priority>0.8</priority>
    </url>
<?php
    endwhile;
} catch (PDOException $e) {
    error_log('Sitemap DB Error: ' . $e->getMessage());
}
?>
</urlset>
