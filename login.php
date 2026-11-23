<?php
require 'db.php';

// منع تخزين صفحة الدخول في كاش المتصفح
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

// إذا كان الأدمن مسجل دخوله بالفعل، يحوله للوحة التحكم مباشرة
if (isset($_SESSION['admin_logged']) && $_SESSION['admin_logged'] === true) {
    header("Location: add-movie.php");
    exit;
}

// إنشاء رمز حماية CSRF لفورم تسجيل الدخول
if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

// =========================================================================
// 🔐 قراءة الـ Hash من ملف خارجي (خارج فولدر المشروع و GitHub)
// =========================================================================
$hash_file = dirname(__DIR__) . '/config/admin_hash.php';
$hashed_password = is_file($hash_file) ? (string)(require $hash_file) : '';

$max_attempts    = 5;  // أقصى عدد للمحاولات الخاطئة
$lockout_minutes = 15; // مدة الحظر بالدقائق
$ip              = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

$error             = '';
$notice            = '';
$is_locked         = false;
$remaining_minutes = 0;
$db_rate_ok        = true;

if (isset($_GET['timeout']) && $_GET['timeout'] === '1') {
    $notice = '⏳ انتهت صلاحية الجلسة بسبب الخمول لمدة 30 دقيقة، يرجى تسجيل الدخول مجدداً.';
}

$is_valid_hash = (strpos($hashed_password, '$2y$') === 0 || strpos($hashed_password, '$argon2') === 0);
if (!$is_valid_hash) {
    $is_locked = true;
    $error = '⚠️ تنبيه إعداد: ملف كلمة المرور (../config/admin_hash.php) غير موجود أو غير مضبوط.';
}

// فحص حالة الحظر بالـ IP من قاعدة البيانات (Fail-Closed: لا يوجد fallback للسيشن)
if (!$is_locked) {
    try {
        $chk = $pdo->prepare("
            SELECT COUNT(*) AS cnt, TIMESTAMPDIFF(SECOND, MAX(attempted_at), NOW()) AS secs_since_last
            FROM login_attempts
            WHERE ip = ? AND attempted_at > (NOW() - INTERVAL " . (int)$lockout_minutes . " MINUTE)
        ");
        $chk->execute([$ip]);
        $row = $chk->fetch(PDO::FETCH_ASSOC);

        if (intval($row['cnt'] ?? 0) >= $max_attempts) {
            $is_locked = true;
            $secs_passed = max(0, intval($row['secs_since_last'] ?? 0));
            $remaining_secs = max(60, ($lockout_minutes * 60) - $secs_passed);
            $remaining_minutes = (int)ceil($remaining_secs / 60);
            $error = "🚫 تم حظر الدخول مؤقتاً بسبب كثرة المحاولات الخاطئة. يرجى الانتظار ($remaining_minutes) دقيقة.";
        }
    } catch (PDOException $e) {
        $db_rate_ok = false;
        $is_locked  = true;
        error_log('Login RateLimit DB Error: ' . $e->getMessage());
        $error = '⚠️ نظام الحماية غير متاح حالياً (تأكد من إنشاء جدول login_attempts).';
    }
}

// معالجة طلب تسجيل الدخول (تسجيل المحاولة أولاً لمنع الـ Race Condition)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$is_locked && $is_valid_hash && $db_rate_ok) {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['login_csrf'], $token)) {
        $error = '❌ طلب غير صالح، يرجى إعادة تحميل الصفحة والمحاولة مرة أخرى.';
    } else {
        try {
            // 1. تسجيل المحاولة قبل التحقق من كلمة المرور لمنع الهجمات المتوازية
            $pdo->prepare("INSERT INTO login_attempts (ip, attempted_at) VALUES (?, NOW())")->execute([$ip]);

            // 2. حساب المحاولات بعد التسجيل مباشرة
            $c = $pdo->prepare("
                SELECT COUNT(*)
                FROM login_attempts
                WHERE ip = ? AND attempted_at > (NOW() - INTERVAL " . (int)$lockout_minutes . " MINUTE)
            ");
            $c->execute([$ip]);
            $attempts_used = (int)$c->fetchColumn();

            // تنظيف تلقائي خفيف للسجلات الأقدم من يوم
            if (mt_rand(1, 20) === 1) {
                $pdo->exec("DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)");
            }

            if ($attempts_used > $max_attempts) {
                $is_locked = true;
                $error = "🚫 تم حظر الدخول مؤقتاً، يرجى المحاولة بعد $lockout_minutes دقيقة.";
            } else {
                $input_pass = (string)($_POST['password'] ?? '');

                if ($input_pass !== '' && strlen($input_pass) <= 72 && password_verify($input_pass, $hashed_password)) {
                    // نجاح الدخول: مسح محاولات الـ IP وتجديد الجلسة بالكامل
                    $pdo->prepare("DELETE FROM login_attempts WHERE ip = ?")->execute([$ip]);

                    session_regenerate_id(true);
                    $_SESSION['admin_logged']        = true;
                    $_SESSION['admin_last_activity'] = time();
                    $_SESSION['admin_csrf']          = bin2hex(random_bytes(32));
                    unset($_SESSION['login_csrf']);

                    header("Location: add-movie.php");
                    exit;
                } else {
                    usleep(400000);
                    $left = $max_attempts - $attempts_used;
                    if ($left <= 0) {
                        $is_locked = true;
                        $error = "🚫 لقد استنفدت جميع المحاولات! تم حظر الدخول لمدة $lockout_minutes دقيقة.";
                    } else {
                        $error = "❌ كلمة المرور غير صحيحة! متبقي لك ($left) محاولات قبل الحظر.";
                    }
                }
            }
        } catch (PDOException $e) {
            $is_locked = true;
            error_log('Login Process DB Error: ' . $e->getMessage());
            $error = '⚠️ حدث خطأ مؤقت في نظام الحماية، حاول لاحقاً.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>تسجيل دخول الإدارة | All In One 🔒</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;900&display=swap" rel="stylesheet">
    <style>
        body {
            background: #141414;
            color: #fff;
            font-family: 'Cairo', sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
        }
        .login-card {
            background: #1f1f1f;
            padding: 35px 30px;
            border-radius: 12px;
            width: 90%;
            max-width: 380px;
            text-align: center;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.7);
            border: 1px solid #333;
            border-top: 4px solid #e50914;
        }
        .login-card h2 {
            margin-top: 0;
            color: #fff;
            font-size: 22px;
        }
        .login-card h2 span {
            color: #e50914;
        }
        .input-group {
            margin: 20px 0;
            text-align: right;
        }
        .input-group label {
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
            color: #bbb;
            font-weight: bold;
        }
        .input-group input {
            width: 100%;
            padding: 12px 15px;
            border-radius: 8px;
            border: 1px solid #444;
            background: #2b2b2b;
            color: #fff;
            font-family: 'Cairo', sans-serif;
            font-size: 16px;
            box-sizing: border-box;
            transition: 0.3s;
        }
        .input-group input:focus {
            outline: none;
            border-color: #e50914;
            box-shadow: 0 0 8px rgba(229, 9, 20, 0.3);
        }
        .login-btn {
            background: #e50914;
            color: #fff;
            border: none;
            padding: 12px;
            width: 100%;
            border-radius: 8px;
            font-family: 'Cairo', sans-serif;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
        }
        .login-btn:hover {
            background: #b80710;
        }
        .login-btn:disabled {
            background: #555;
            cursor: not-allowed;
            color: #999;
        }
        .error-msg {
            background: rgba(220, 53, 69, 0.15);
            color: #ff6b6b;
            border: 1px solid #dc3545;
            padding: 10px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 15px;
        }
        .notice-msg {
            background: rgba(255, 193, 7, 0.15);
            color: #ffc107;
            border: 1px solid #ffc107;
            padding: 10px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 15px;
        }
        .back-link {
            display: inline-block;
            margin-top: 20px;
            color: #888;
            text-decoration: none;
            font-size: 13px;
            transition: 0.3s;
        }
        .back-link:hover {
            color: #fff;
        }
    </style>
</head>
<body>

<div class="login-card">
    <h2>🔒 لوحة تحكم <span>All In One</span></h2>
    <p style="color: #888; font-size: 13px; margin-bottom: 20px;">منطقة محمية، يرجى إدخال كلمة المرور للمتابعة</p>

    <?php if ($notice !== ''): ?>
        <div class="notice-msg"><?php echo e($notice); ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="error-msg"><?php echo e($error); ?></div>
    <?php endif; ?>

    <form method="POST" action="">
        <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['login_csrf']); ?>">
        <div class="input-group">
            <label>كلمة المرور:</label>
            <input type="password" name="password" maxlength="72" autocomplete="current-password" placeholder="••••••••" required <?php echo $is_locked ? 'disabled' : 'autofocus'; ?>>
        </div>

        <button type="submit" class="login-btn" <?php echo $is_locked ? 'disabled' : ''; ?>>
            <?php echo $is_locked ? '🔒 الدخول محظور مؤقتاً' : '🚀 تسجيل الدخول'; ?>
        </button>
    </form>

    <a href="index.php" class="back-link">🏠 العودة للصفحة الرئيسية</a>
</div>

</body>
</html>
