<?php
// 1. منع ظهور أخطاء PHP للزوار وتسجيلها في ملف أخطاء السيرفر فقط
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

// 2. رؤوس الحماية (Security Headers) قبل أي Output
if (!headers_sent()) {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// 3. تشغيل الجلسة بإعدادات أمان موحدة لكل الصفحات
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (!empty($_SERVER['HTTPS']) &&$_SERVER['HTTPS'] !== 'off')
    ]);
    session_start();
}

$host    = 'localhost';
$db      = 'all_in_one';$user    = 'root';
$pass    = '';$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn,$user, $pass,$options);
} catch (\PDOException $e) {
    error_log('Database Connection Failed: ' . $e->getMessage());
    http_response_code(503);
    die('عذراً، الموقع تحت الصيانة المؤقتة. يرجى المحاولة بعد قليل.');
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/tracker.php';