<?php
if (!function_exists('e')) {
    function e($str) {
        return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('validateUrl')) {
    function validateUrl($url, $max_len = 1000) {
        $url = trim((string)$url);
        if ($url === '') return '';
        if (mb_strlen($url, 'UTF-8') > $max_len) return false;

        // ترميز الحروف العربية أو غير اللاتينية في المسار قبل الفحص
        $encoded = preg_replace_callback('/[^\x20-\x7E]/u', function ($m) {
            return rawurlencode($m[0]);
        }, $url);

        if (!filter_var($encoded, FILTER_VALIDATE_URL)) return false;

        $scheme = strtolower(parse_url($encoded, PHP_URL_SCHEME) ?? '');
        return in_array($scheme, ['http', 'https'], true) ? $encoded : false;
    }
}
