<?php
require 'db.php';
// منع المواقع الخارجية من استخدام روابط التحويل مباشرة
if (!empty($_SERVER['HTTP_REFERER'])) {
    $referer_host = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST);
    $current_host = $_SERVER['HTTP_HOST'];
    if ($referer_host !== $current_host) {
        // لو جاي من موقع خارجي، حوله لصفحة الفيلم في موقعك عشان يشوف إعلاناتك!
        $id = intval($_GET['id'] ?? 0);
        header("Location: watch.php?db_id=" . $id);
        exit;
    }
}

$movie_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$quality  = $_GET['q'] ?? '';

if ($movie_id <= 0 || empty($quality)) {
    header("Location: index.php");
    exit;
}

// تحديد العمود المطلوب سحبه بناءً على الجودة
$allowed_qualities = [
    '1080' => 'link_1080',
    '720'  => 'link_720',
    '480'  => 'link_480',
    'vip'  => 'link_server3'
];

if (!array_key_exists($quality, $allowed_qualities)) {
    header("Location: index.php");
    exit;
}

$column = $allowed_qualities[$quality];

// سحب الرابط من قاعدة البيانات
$stmt = $pdo->prepare("SELECT $column, download_link FROM movies WHERE id = ?");
$stmt->execute([$movie_id]);
$movie = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$movie) {
    header("Location: index.php");
    exit;
}

// إذا كانت الجودة لها رابط خاص نستخدمه، وإلا نستخدم الرابط الأساسي الاحتياطي
$target_url = !empty(trim($movie[$column] ?? '')) ? trim($movie[$column]) : trim($movie['download_link'] ?? '');

if (!empty($target_url)) {
    // التأكد من وجود http أو https
    if (!preg_match("~^(?:f|ht)tps?://~i", $target_url)) {
        $target_url = "https://" . $target_url;
    }
    // تحويل الزائر للرابط الأصلي بشكل مخفي
    header("Location: " . $target_url);
    exit;
} else {
    // لو مفيش رابط خالص يرجعه لصفحة الفيلم مع تنبيه
    echo "<script>alert('⚠️ عفواً، لم يتم رفع رابط هذه الجودة بعد!'); window.history.back();</script>";
    exit;
}
?>