<?php
require 'db.php';

// 1. منع تخزين التحويل في الكاش ومنع جوجل من أرشفة روابط التحويل
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Robots-Tag: noindex, nofollow');
}

$movie_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$quality  = trim((string)($_GET['q'] ?? ''));
$dl_token = trim((string)($_GET['t'] ?? ''));

$allowed_qualities = [
    '1080' => 'link_1080',
    '720'  => 'link_720',
    '480'  => 'link_480',
    'vip'  => 'link_server3'
];

if ($movie_id <= 0 || !array_key_exists($quality, $allowed_qualities)) {
    header("Location: index.php", true, 302);
    exit;
}

// 2. التحقق الصارم من توكن الانتظار الصادر من watch.php + انتهاء وقت العداد على السيرفر
$now = time();
$tok = ($dl_token !== '' && isset($_SESSION['dl_tokens'][$dl_token])) ? $_SESSION['dl_tokens'][$dl_token] : null;

if (
    !$tok ||
    intval($tok['movie_id'] ?? 0) !== $movie_id ||
    ($tok['q'] ?? '') !== $quality ||
    $now > intval($tok['expires_at'] ?? 0) ||
    $now < intval($tok['ready_at'] ?? PHP_INT_MAX)
) {
    // أي دخول مباشر أو تخطي للعداد يرجّع الزائر فوراً لصفحة الفيلم
    header("Location: watch.php?db_id=" . $movie_id, true, 302);
    exit;
}

// 3. حماية ضد سكربتات سحب الروابط (حد أقصى 12 تحميل في الدقيقة للجلسة)
$dl_times = array_values(array_filter(
    $_SESSION['go_dl_times'] ?? [],
    fn($ts) => ($now - (int)$ts) < 60
));
if (count($dl_times) >= 12) {
    http_response_code(429);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>تمهل قليلاً</title></head><body style="background:#141414;color:#fff;font-family:sans-serif;display:flex;justify-content:center;align-items:center;height:100vh;margin:0;text-align:center;"><div style="background:#1f1f1f;padding:30px;border-radius:10px;border-top:4px solid #ffc107;max-width:380px;"><h3>⏳ طلبات تحميل كثيرة جداً</h3><p style="color:#bbb;">يرجى الانتظار دقيقة ثم المحاولة مرة أخرى.</p><a href="watch.php?db_id=' . $movie_id . '" style="display:inline-block;margin-top:15px;padding:10px 20px;background:#e50914;color:#fff;text-decoration:none;border-radius:6px;font-weight:bold;">العودة لصفحة الفيلم</a></div></body></html>';
    exit;
}
$dl_times[] = $now;
$_SESSION['go_dl_times'] = $dl_times;

// 4. سحب الرابط من قاعدة البيانات بأمان
$column = $allowed_qualities[$quality];
$movie  = false;

try {
    $stmt = $pdo->prepare("SELECT $column, download_link FROM movies WHERE id = ? LIMIT 1");
    $stmt->execute([$movie_id]);
    $movie = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Go Redirect DB Error: ' . $e->getMessage());
    header("Location: watch.php?db_id=" . $movie_id, true, 302);
    exit;
}

if (!$movie) {
    header("Location: index.php", true, 302);
    exit;
}

// 5. اختيار رابط الجودة المطلوبة (أو الاحتياطي) وفحص صلاحيته بدقة
$raw_url = trim((string)($movie[$column] ?? ''));
if ($raw_url === '') {
    $raw_url = trim((string)($movie['download_link'] ?? ''));
}

$safe_url = false;
if ($raw_url !== '') {
    if (!preg_match('/^[a-z][a-z0-9+\-.]*:/i', $raw_url)) {
        $raw_url = 'https://' . ltrim($raw_url, '/');
    }
    $safe_url = validateUrl($raw_url);
}

if ($safe_url !== false && $safe_url !== '') {
    header("Location: " . $safe_url, true, 302);
    exit;
}

// في حال عدم توفر رابط صالح لهذه الجودة
http_response_code(404);
header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>الرابط غير متاح | All In One</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body { background: #141414; color: #fff; font-family: 'Cairo', sans-serif; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; text-align: center; }
        .box { background: #1f1f1f; padding: 30px 25px; border-radius: 12px; border: 1px solid #333; border-top: 4px solid #e50914; max-width: 380px; width: 90%; }
        .btn { display: inline-block; margin-top: 18px; padding: 10px 22px; background: #e50914; color: #fff; text-decoration: none; border-radius: 6px; font-weight: bold; }
    </style>
</head>
<body>
    <div class="box">
        <h3 style="margin-top:0; color:#ffc107;">⚠️ الرابط غير متاح حالياً</h3>
        <p style="color:#ccc; font-size:14px;">عفواً، لم يتم رفع رابط هذه الجودة بعد أو أن الرابط قيد التحديث.</p>
        <a href="watch.php?db_id=<?php echo $movie_id; ?>" class="btn">🔙 العودة لصفحة الفيلم</a>
    </div>
</body>
</html>
