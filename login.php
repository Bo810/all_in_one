<?php
session_start();

// إذا كان الأدمن مسجل دخوله بالفعل، يحوله للوحة التحكم مباشرة
if (isset($_SESSION['admin_logged']) && $_SESSION['admin_logged'] === true) {
    header("Location: add-movie.php");
    exit;
}

// =========================================================================
// 🔐 إعدادات الباسورد والحماية
// الباسورد الافتراضي هنا هو: Admin@2026
// إذا أردت تغييره، غير الكلمة في السطر التالي فقط وسيتم تشفيرها تلقائياً
// =========================================================================
$my_secret_pass = "Admin@2026"; 
$hashed_password = password_hash($my_secret_pass, PASSWORD_DEFAULT);

$max_attempts = 5;       // أقصى عدد للمحاولات الخاطئة
$lockout_time = 15 * 60; // مدة الحظر بالثواني (15 دقيقة)

// تهيئة متغيرات التتبع في الجلسة
if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
    $_SESSION['last_attempt_time'] = 0;
}

$error = '';
$is_locked = false;
$remaining_minutes = 0;

// فحص ما إذا كان المستخدم محظوراً حالياً
if ($_SESSION['login_attempts'] >= $max_attempts) {
    $time_passed = time() - $_SESSION['last_attempt_time'];
    if ($time_passed < $lockout_time) {
        $is_locked = true;
        $remaining_minutes = ceil(($lockout_time - $time_passed) / 60);
        $error = "🚫 تم حظر الدخول مؤقتاً بسبب كثرة المحاولات الخاطئة. يرجى الانتظار ($remaining_minutes) دقيقة.";
    } else {
        // انتهت مدة الحظر، تصفير العداد
        $_SESSION['login_attempts'] = 0;
    }
}

// معالجة طلب تسجيل الدخول
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$is_locked) {
    $input_pass = $_POST['password'] ?? '';

    if (password_verify($input_pass, $hashed_password)) {
        // نجاح الدخول: تصفير المحاولات الخاطئة وتأمين الجلسة
        $_SESSION['login_attempts'] = 0;
        session_regenerate_id(true); // حماية ضد سرقة الجلسات (Session Fixation)
        $_SESSION['admin_logged'] = true;
        
        header("Location: add-movie.php");
        exit;
    } else {
        // فشل الدخول: زيادة عداد المحاولات الخاطئة
        $_SESSION['login_attempts']++;
        $_SESSION['last_attempt_time'] = time();
        $attempts_left = $max_attempts - $_SESSION['login_attempts'];

        if ($attempts_left <= 0) {
            $is_locked = true;
            $error = "🚫 لقد استنفدت جميع المحاولات! تم حظر الدخول لمدة 15 دقيقة.";
        } else {
            $error = "❌ كلمة المرور غير صحيحة! متبقي لك ($attempts_left) محاولات قبل الحظر.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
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

    <?php if ($error !== ''): ?>
        <div class="error-msg"><?php echo $error; ?></div>
    <?php endif; ?>

    <form method="POST" action="">
        <div class="input-group">
            <label>كلمة المرور:</label>
            <input type="password" name="password" placeholder="••••••••" required <?php echo $is_locked ? 'disabled' : 'autofocus'; ?>>
        </div>

        <button type="submit" class="login-btn" <?php echo $is_locked ? 'disabled' : ''; ?>>
            <?php echo $is_locked ? '🔒 الدخول محظور مؤقتاً' : '🚀 تسجيل الدخول'; ?>
        </button>
    </form>

    <a href="index.php" class="back-link">🏠 العودة للصفحة الرئيسية</a>
</div>

</body>
</html>