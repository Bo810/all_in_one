<?php
require 'db.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function setContactFlash($msg, $type = 'success', $old = []) {
    $_SESSION['contact_flash'] = [
        'msg'  => $msg,
        'type' => $type,
        'old'  => $old
    ];
    header("Location: contact.php");
    exit;
}

// =========================================================================
// 📩 معالجة إرسال رسالة التواصل أو البلاغ
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        setContactFlash('❌ طلب غير صالح أو انتهت صلاحية الجلسة، حاول مرة أخرى.', 'error');
    }

    // فخ صامت للبوتات (Honeypot)
    if (!empty($_POST['website'])) {
        setContactFlash('✅ تم استلام رسالتك بنجاح! سنقوم بمراجعتها في أقرب وقت.', 'success');
    }

    $old_data = [
        'name'    => mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80),
        'email'   => mb_substr(trim((string)($_POST['email'] ?? '')), 0, 120),
        'subject' => mb_substr(trim((string)($_POST['subject'] ?? '')), 0, 120),
        'message' => mb_substr(trim((string)($_POST['message'] ?? '')), 0, 1000),
    ];

    // 1. طبقة Rate Limit بالسيشن (رسالة كل دقيقتين)
    if (isset($_SESSION['last_contact_time']) && (time() - $_SESSION['last_contact_time']) < 120) {
        setContactFlash('⏳ يرجى الانتظار دقيقتين قبل إرسال رسالة أخرى.', 'error', $old_data);
    }

    // 2. التحقق من الحقول المطلوبة وصحة الإيميل
    if ($old_data['name'] === '' || $old_data['email'] === '' || $old_data['subject'] === '' || $old_data['message'] === '') {
        setContactFlash('⚠️ يرجى ملء جميع الحقول المطلوبة قبل الإرسال.', 'error', $old_data);
    }

    if (preg_match('/[\r\n]/', $old_data['email']) || !filter_var($old_data['email'], FILTER_VALIDATE_EMAIL)) {
        setContactFlash('⚠️ يرجى إدخال بريد إلكتروني صحيح.', 'error', $old_data);
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    try {
        // 3. طبقة Rate Limit بالـ IP (حد أقصى 3 رسائل في الساعة)
        $chk = $pdo->prepare("SELECT COUNT(*) FROM contact_messages WHERE ip = ? AND created_at > (NOW() - INTERVAL 1 HOUR)");
        $chk->execute([$ip]);
        if ((int)$chk->fetchColumn() >= 3) {
            setContactFlash('🚫 لقد تجاوزت الحد المسموح للرسائل في الساعة، حاول لاحقاً.', 'error', $old_data);
        }

        // 4. حفظ الرسالة في قاعدة البيانات
        $stmt = $pdo->prepare("
            INSERT INTO contact_messages (name, email, subject, message, ip, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $old_data['name'],
            $old_data['email'],
            $old_data['subject'],
            $old_data['message'],
            $ip
        ]);

        // تسجيل إشعار فوري في رادار الزوار
        $ua = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');
        $device = (strpos($ua, 'mobile') !== false || strpos($ua, 'android') !== false || strpos($ua, 'iphone') !== false) ? 'موبايل 📱' : 'كمبيوتر 💻';
        $sess_id = session_id() ?: hash('sha256', $ip . $ua);

        $log_stmt = $pdo->prepare("INSERT INTO analytics_logs (session_id, ip_address, device, action_type, action_text, created_at) VALUES (?, ?, ?, 'contact', ?, NOW())");
        $log_stmt->execute([$sess_id, $ip, $device, '📩 رسالة تواصل جديدة: ' . mb_substr($old_data['subject'], 0, 70)]);

        $_SESSION['last_contact_time'] = time();
        setContactFlash('✅ تم إرسال رسالتك بنجاح! شكراً لتواصلك مع إدارة All In One.', 'success');
    } catch (PDOException $e) {
        error_log('Contact Form DB Error: ' . $e->getMessage());
        setContactFlash('❌ تعذر إرسال الرسالة حالياً، يرجى المحاولة لاحقاً.', 'error', $old_data);
    }
}

$flash_msg  = '';
$flash_type = '';
$old        = ['name' => '', 'email' => '', 'subject' => '', 'message' => ''];

if (!empty($_SESSION['contact_flash'])) {
    $flash_msg  = $_SESSION['contact_flash']['msg'] ?? '';
    $flash_type = $_SESSION['contact_flash']['type'] ?? 'success';
    if (!empty($_SESSION['contact_flash']['old']) && is_array($_SESSION['contact_flash']['old'])) {
        $old = array_merge($old, $_SESSION['contact_flash']['old']);
    }
    unset($_SESSION['contact_flash']);
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>اتصل بنا | All In One</title>
    <link rel="stylesheet" href="assets/css/Allinone.css?v=4">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;900&display=swap" rel="stylesheet">
    <style>
        .contact-wrapper {
            max-width: 560px;
            margin: 40px auto;
            padding: 0 15px;
        }
        .contact-container {
            background: #1f1f1f;
            padding: 30px 25px;
            border-radius: 12px;
            border: 1px solid #333;
            border-top: 4px solid #e50914;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.75);
            font-family: 'Cairo', sans-serif;
        }
        .contact-container h2 {
            margin-top: 0;
            text-align: center;
            color: #fff;
            font-size: 24px;
        }
        .contact-container h2 span {
            color: #e50914;
        }
        .contact-sub {
            text-align: center;
            color: #aaa;
            font-size: 13px;
            margin-bottom: 22px;
        }
        .contact-form label {
            display: block;
            margin: 12px 0 6px;
            font-size: 14px;
            font-weight: bold;
            color: #ddd;
        }
        .contact-form input,
        .contact-form textarea {
            width: 100%;
            padding: 12px 14px;
            border-radius: 8px;
            border: 1px solid #444;
            background: #2b2b2b;
            color: #fff;
            font-family: 'Cairo', sans-serif;
            font-size: 14px;
            box-sizing: border-box;
            transition: 0.3s;
        }
        .contact-form input:focus,
        .contact-form textarea:focus {
            outline: none;
            border-color: #e50914;
            box-shadow: 0 0 8px rgba(229, 9, 20, 0.3);
        }
        .contact-form button {
            background: #e50914;
            color: #fff;
            border: none;
            padding: 13px;
            width: 100%;
            border-radius: 8px;
            font-family: 'Cairo', sans-serif;
            font-size: 16px;
            font-weight: 900;
            cursor: pointer;
            margin-top: 18px;
            transition: 0.3s;
        }
        .contact-form button:hover {
            background: #b80710;
        }
        .alert-box {
            padding: 12px;
            border-radius: 8px;
            text-align: center;
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 18px;
        }
        .alert-success {
            background: rgba(40, 167, 69, 0.15);
            color: #4ade80;
            border: 1px solid #28a745;
        }
        .alert-error {
            background: rgba(220, 53, 69, 0.15);
            color: #ff6b6b;
            border: 1px solid #dc3545;
        }
        .hp-field {
            position: absolute;
            left: -9999px;
            opacity: 0;
            height: 0;
            width: 0;
            pointer-events: none;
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

<nav>
    <a href="wrestling.php">مصارعه</a>
    <a href="cartoons.php">كرتون</a>
    <a href="index.php">الرئيسية 🏠</a>
    <a href="series.php">مسلسلات اجنبيه</a>
    <a href="movies.php">افلام اجنبيه</a>
</nav>

<div class="contact-wrapper">
    <div class="contact-container">
        <h2>📩 اتصل بنا / <span>إبلاغ عن مشكلة</span></h2>
        <p class="contact-sub">هل لديك اقتراح، استفسار إعلاني، أو مشكلة في أحد الروابط؟ اكتب لنا وسنرد عليك في أسرع وقت.</p>

        <?php if ($flash_msg !== ''): ?>
            <div class="alert-box <?php echo $flash_type === 'success' ? 'alert-success' : 'alert-error'; ?>">
                <?php echo e($flash_msg); ?>
            </div>
        <?php endif; ?>

        <form class="contact-form" method="POST" action="contact.php">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">

            <!-- حقل مخفي لاصطياد البوتات -->
            <div class="hp-field" aria-hidden="true">
                <label for="website">Website</label>
                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>

            <label for="c_name">الاسم:</label>
            <input type="text" id="c_name" name="name" maxlength="80" value="<?php echo e($old['name']); ?>" placeholder="اكتب اسمك..." required>

            <label for="c_email">البريد الإلكتروني:</label>
            <input type="email" id="c_email" name="email" maxlength="120" value="<?php echo e($old['email']); ?>" placeholder="example@email.com" required>

            <label for="c_subject">اسم الفيلم / عنوان الرسالة:</label>
            <input type="text" id="c_subject" name="subject" maxlength="120" value="<?php echo e($old['subject']); ?>" placeholder="مثال: مشكلة في تحميل فيلم... أو استفسار" required>

            <label for="c_message">تفاصيل الرسالة:</label>
            <textarea id="c_message" name="message" rows="5" maxlength="1000" placeholder="اكتب تفاصيل رسالتك هنا..." required><?php echo e($old['message']); ?></textarea>

            <button type="submit">🚀 إرسال الرسالة</button>
        </form>
    </div>
</div>

<footer class="site-footer">
    <div class="footer-content">
        <h3>All In <span class="highlight">One</span></h3>
        <div class="footer-links">
            <a href="index.php">الرئيسية</a>
            <a href="dmca.html">إخلاء المسؤولية (DMCA)</a>
            <a href="privacy.html">سياسة الخصوصية</a>
        </div>
        <p class="copyright">© 2026 All In One</p>
    </div>
</footer>

</body>
</html>
