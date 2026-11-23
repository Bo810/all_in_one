<?php
require 'db.php';

// 1. التأكد من تسجيل دخول الأدمن
if (!isset($_SESSION['admin_logged']) || $_SESSION['admin_logged'] !== true) {
    header("Location: login.php");
    exit;
}

// 2. منع تخزين صفحات لوحة التحكم في كاش المتصفح + إغلاق الجلسة بعد 30 دقيقة خمول
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

$idle_timeout = 1800; // 30 دقيقة
if (isset($_SESSION['admin_last_activity']) && (time() - $_SESSION['admin_last_activity']) > $idle_timeout) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header("Location: login.php?timeout=1");
    exit;
}
$_SESSION['admin_last_activity'] = time();

// 3. إنشاء رمز حماية CSRF للوحة التحكم
if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
}

function setFlash($msg, $color = '#28a745') {
    $_SESSION['admin_flash'] = ['msg' => $msg, 'color' => $color];
}

function redirectBack() {
    $params = [];
    if (!empty($_GET['filter_cat'])) $params['filter_cat'] = $_GET['filter_cat'];
    if (!empty($_GET['admin_q']))    $params['admin_q']    = $_GET['admin_q'];
    if (!empty($_GET['p']) && intval($_GET['p']) > 1) $params['p'] = intval($_GET['p']);
    $qs = !empty($params) ? '?' . http_build_query($params) : '';
    header("Location: add-movie.php" . $qs);
    exit;
}

$allowed_cats = ['movies', 'series', 'wrestling', 'cartoons'];
$max_bulk_delete = 50;

// =========================================================================
// 🛡️ معالجة كافة العمليات عبر POST فقط + التحقق الإجباري من CSRF Token
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['admin_csrf'], $token)) {
        setFlash('❌ طلب غير صالح أو انتهت صلاحية الجلسة، حاول مرة أخرى.', '#dc3545');
        redirectBack();
    }

    $action = $_POST['action'] ?? '';

    // 0. تسجيل الخروج الآمن
    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        header("Location: login.php");
        exit;
    }

    // 1. الحذف الفردي
    if ($action === 'delete_movie') {
        $del_id = intval($_POST['id'] ?? 0);
        if ($del_id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM movies WHERE id = ?");
                $stmt->execute([$del_id]);
                if ($stmt->rowCount() > 0) {
                    setFlash('🗑️ تم حذف المحتوى بنجاح!', '#28a745');
                } else {
                    setFlash('⚠️ المحتوى غير موجود أو تم حذفه مسبقاً.', '#ffc107');
                }
            } catch (PDOException $e) {
                error_log('Delete Movie Error: ' . $e->getMessage());
                setFlash('❌ حدث خطأ أثناء حذف المحتوى.', '#dc3545');
            }
        }
        redirectBack();
    }

    // 2. إدارة طلبات الزوار (تلبية / حذف)
    if ($action === 'done_req') {
        $req_id = intval($_POST['id'] ?? 0);
        if ($req_id > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE requests SET status = 1 WHERE id = ? AND status = 0");
                $stmt->execute([$req_id]);
                if ($stmt->rowCount() > 0) {
                    setFlash('✅ تم تحديد الطلب كمكتمل!', '#28a745');
                } else {
                    setFlash('⚠️ الطلب مكتمل بالفعل أو غير موجود.', '#ffc107');
                }
            } catch (PDOException $e) {
                error_log('Done Request Error: ' . $e->getMessage());
                setFlash('❌ تعذر تحديث حالة الطلب.', '#dc3545');
            }
        }
        redirectBack();
    }

    if ($action === 'del_req') {
        $req_id = intval($_POST['id'] ?? 0);
        if ($req_id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM requests WHERE id = ?");
                $stmt->execute([$req_id]);
                if ($stmt->rowCount() > 0) {
                    setFlash('🗑️ تم حذف الطلب من القائمة!', '#28a745');
                } else {
                    setFlash('⚠️ الطلب غير موجود أو تم حذفه مسبقاً.', '#ffc107');
                }
            } catch (PDOException $e) {
                error_log('Delete Request Error: ' . $e->getMessage());
                setFlash('❌ تعذر حذف الطلب.', '#dc3545');
            }
        }
        redirectBack();
    }

    // 3. إلغاء بلاغ الرابط التالف يدوياً
    if ($action === 'clear_report') {
        $rep_id = intval($_POST['id'] ?? 0);
        if ($rep_id > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE movies SET broken_report = 0 WHERE id = ? AND broken_report = 1");
                $stmt->execute([$rep_id]);
                if ($stmt->rowCount() > 0) {
                    setFlash('✅ تم إزالة تنبيه العطل عن المحتوى!', '#28a745');
                } else {
                    setFlash('⚠️ لا يوجد بلاغ نشط لهذا المحتوى.', '#ffc107');
                }
            } catch (PDOException $e) {
                error_log('Clear Report Error: ' . $e->getMessage());
                setFlash('❌ تعذر إزالة البلاغ.', '#dc3545');
            }
        }
        redirectBack();
    }

    // 4. الحذف الجماعي مع حد أقصى (50 عنصر في الطلب الواحد)
    if ($action === 'bulk_delete') {
        if (!empty($_POST['selected_movies']) && is_array($_POST['selected_movies'])) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $_POST['selected_movies']), fn($v) => $v > 0)));
            if (count($ids) > $max_bulk_delete) {
                setFlash("⚠️ الحد الأقصى للحذف الجماعي هو $max_bulk_delete عنصراً في المرة الواحدة.", '#dc3545');
                redirectBack();
            }
            if (!empty($ids)) {
                try {
                    $placeholders = implode(',', array_fill(0, count($ids), '?'));
                    $stmt = $pdo->prepare("DELETE FROM movies WHERE id IN ($placeholders)");
                    $stmt->execute($ids);
                    $deleted_count = $stmt->rowCount();
                    if ($deleted_count > 0) {
                        setFlash("🗑️ تم حذف ($deleted_count) عنصر بنجاح!", '#28a745');
                    } else {
                        setFlash('⚠️ لم يتم حذف أي عنصر (قد تكون محذوفة مسبقاً).', '#ffc107');
                    }
                } catch (PDOException $e) {
                    error_log('Bulk Delete Error: ' . $e->getMessage());
                    setFlash('❌ حدث خطأ أثناء الحذف الجماعي.', '#dc3545');
                }
            } else {
                setFlash('⚠️ لم يتم تحديد عناصر صالحة للحذف.', '#ffc107');
            }
        } else {
            setFlash('⚠️ لم تقم بتحديد أي محتوى للحذف.', '#ffc107');
        }
        redirectBack();
    }

    // 5. تعديل محتوى حالي (مع فحص التكرار + عدم تصفير البلاغ إلا إذا تغيرت الروابط فعلياً)
    if ($action === 'edit') {
        $edit_id  = intval($_POST['edit_id'] ?? 0);
        $title    = mb_substr(trim($_POST['title'] ?? ''), 0, 200);
        $tmdb_id  = max(0, intval($_POST['tmdb_id'] ?? 0));
        $category = $_POST['category'] ?? 'movies';
        if (!in_array($category, $allowed_cats, true)) $category = 'movies';

        $link_1080    = validateUrl($_POST['link_1080'] ?? '');
        $link_720     = validateUrl($_POST['link_720'] ?? '');
        $link_480     = validateUrl($_POST['link_480'] ?? '');
        $link_server3 = validateUrl($_POST['link_server3'] ?? '');

        if ($title === '' || $edit_id <= 0) {
            setFlash('⚠️ يرجى إدخال اسم المحتوى على الأقل.', '#ffc107');
            header("Location: add-movie.php?edit_id=" . $edit_id);
            exit;
        }
        if ($link_1080 === false || $link_720 === false || $link_480 === false || $link_server3 === false) {
            setFlash('⚠️ أحد الروابط غير صالح أو أطول من 1000 حرف! يجب أن يبدأ بـ https:// أو http://', '#dc3545');
            header("Location: add-movie.php?edit_id=" . $edit_id);
            exit;
        }

        try {
            // جلب القيم القديمة لمقارنة الروابط قبل تصفير broken_report
            $cur_stmt = $pdo->prepare("SELECT link_1080, link_720, link_480, link_server3, broken_report FROM movies WHERE id = ? LIMIT 1");
            $cur_stmt->execute([$edit_id]);
            $current_row = $cur_stmt->fetch(PDO::FETCH_ASSOC);

            if (!$current_row) {
                setFlash('⚠️ المحتوى المطلوب تعديله غير موجود.', '#ffc107');
                header("Location: add-movie.php");
                exit;
            }

            // فحص تكرار (tmdb_id + category) مع استثناء الفيلم الحالي
            if ($tmdb_id > 0) {
                $dup_stmt = $pdo->prepare("SELECT id FROM movies WHERE tmdb_id = ? AND category = ? AND id != ? LIMIT 1");
                $dup_stmt->execute([$tmdb_id, $category, $edit_id]);
                if ($dup_stmt->fetch()) {
                    setFlash('⚠️ يوجد عمل آخر بنفس رقم TMDB ID في نفس القسم بالفعل!', '#ffc107');
                    header("Location: add-movie.php?edit_id=" . $edit_id);
                    exit;
                }
            }

            $links_changed = (
                trim((string)($current_row['link_1080'] ?? '')) !== $link_1080 ||
                trim((string)($current_row['link_720'] ?? '')) !== $link_720 ||
                trim((string)($current_row['link_480'] ?? '')) !== $link_480 ||
                trim((string)($current_row['link_server3'] ?? '')) !== $link_server3
            );

            $was_broken = intval($current_row['broken_report']) === 1;
            $new_broken = $links_changed ? 0 : intval($current_row['broken_report']);
            $primary_link = $link_1080 ?: ($link_720 ?: ($link_480 ?: $link_server3));

            $stmt = $pdo->prepare("UPDATE movies SET tmdb_id = ?, title = ?, download_link = ?, category = ?, link_1080 = ?, link_720 = ?, link_480 = ?, link_server3 = ?, broken_report = ? WHERE id = ?");
            $stmt->execute([$tmdb_id, $title, $primary_link, $category, $link_1080, $link_720, $link_480, $link_server3, $new_broken, $edit_id]);

            if ($stmt->rowCount() > 0) {
                if ($was_broken && $links_changed) {
                    setFlash('✏️ تم تعديل البيانات وتحديث الروابط وإغلاق بلاغ العطل بنجاح!', '#28a745');
                } elseif ($was_broken && !$links_changed) {
                    setFlash('✏️ تم حفظ التعديلات (بقي بلاغ العطل مفتوحاً لأن الروابط لم تتغير).', '#007bff');
                } else {
                    setFlash('✏️ تم تعديل البيانات بنجاح!', '#28a745');
                }
            } else {
                setFlash('ℹ️ لم يتم إجراء أي تغيير على البيانات.', '#6c757d');
            }
        } catch (PDOException $e) {
            error_log('Edit Movie Error: ' . $e->getMessage());
            setFlash('❌ حدث خطأ أثناء حفظ التعديلات.', '#dc3545');
        }
        header("Location: add-movie.php");
        exit;
    }

    // 6. إضافة محتوى جديد (مع حفظ المدخلات في السيشن عند فشل التحقق + منع التكرار)
    if ($action === 'add') {
        $raw_input = [
            'title'        => mb_substr(trim($_POST['title'] ?? ''), 0, 200),
            'tmdb_id'      => max(0, intval($_POST['tmdb_id'] ?? 0)),
            'category'     => in_array($_POST['category'] ?? 'movies', $allowed_cats, true) ? $_POST['category'] : 'movies',
            'link_1080'    => trim($_POST['link_1080'] ?? ''),
            'link_720'     => trim($_POST['link_720'] ?? ''),
            'link_480'     => trim($_POST['link_480'] ?? ''),
            'link_server3' => trim($_POST['link_server3'] ?? ''),
        ];

        $link_1080    = validateUrl($raw_input['link_1080']);
        $link_720     = validateUrl($raw_input['link_720']);
        $link_480     = validateUrl($raw_input['link_480']);
        $link_server3 = validateUrl($raw_input['link_server3']);

        if ($raw_input['title'] === '') {
            $_SESSION['old_input'] = $raw_input;
            setFlash('⚠️ يرجى إدخال اسم المحتوى.', '#ffc107');
            redirectBack();
        }
        if ($link_1080 === false || $link_720 === false || $link_480 === false || $link_server3 === false) {
            $_SESSION['old_input'] = $raw_input;
            setFlash('⚠️ أحد الروابط غير صالح أو أطول من 1000 حرف! تم الاحتفاظ ببياناتك لتصحيح الرابط.', '#dc3545');
            redirectBack();
        }

        try {
            // فحص تكرار الفيلم (tmdb_id + category)
            if ($raw_input['tmdb_id'] > 0) {
                $dup_stmt = $pdo->prepare("SELECT id FROM movies WHERE tmdb_id = ? AND category = ? LIMIT 1");
                $dup_stmt->execute([$raw_input['tmdb_id'], $raw_input['category']]);
                if ($dup_stmt->fetch()) {
                    $_SESSION['old_input'] = $raw_input;
                    setFlash('⚠️ هذا العمل مضاف مسبقاً في نفس القسم (نفس رقم TMDB ID)!', '#ffc107');
                    redirectBack();
                }
            }

            $primary_link = $link_1080 ?: ($link_720 ?: ($link_480 ?: $link_server3));

            $stmt = $pdo->prepare("INSERT INTO movies (tmdb_id, title, download_link, category, link_1080, link_720, link_480, link_server3) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $raw_input['tmdb_id'],
                $raw_input['title'],
                $primary_link,
                $raw_input['category'],
                $link_1080,
                $link_720,
                $link_480,
                $link_server3
            ]);
            unset($_SESSION['old_input']);
            setFlash('✅ تم إضافة (' . $raw_input['title'] . ') بنجاح مع روابط الجودات!', '#28a745');
        } catch (PDOException $e) {
            error_log('Add Movie Error: ' . $e->getMessage());
            $_SESSION['old_input'] = $raw_input;
            setFlash('❌ حدث خطأ في قاعدة البيانات أثناء الإضافة.', '#dc3545');
        }
        redirectBack();
    }
}

// استرجاع رسالة التنبيه والمدخلات المحفوظة (إن وجدت)
$message = '';
$msg_color = '#28a745';
if (!empty($_SESSION['admin_flash'])) {
    $message   = $_SESSION['admin_flash']['msg'];
    $msg_color = $_SESSION['admin_flash']['color'];
    unset($_SESSION['admin_flash']);
}

$old_input = [];
if (!empty($_SESSION['old_input']) && is_array($_SESSION['old_input'])) {
    $old_input = $_SESSION['old_input'];
    unset($_SESSION['old_input']);
}

// فحص جلب بيانات فيلم للتعديل
$editing_movie = null;
if (isset($_GET['edit_id']) && is_numeric($_GET['edit_id'])) {
    $e_id = intval($_GET['edit_id']);
    if ($e_id > 0) {
        try {
            $st_edit = $pdo->prepare("SELECT * FROM movies WHERE id = ? LIMIT 1");
            $st_edit->execute([$e_id]);
            $editing_movie = $st_edit->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (PDOException $e) {
            error_log('Fetch Edit Movie Error: ' . $e->getMessage());
        }
    }
}

// تحديد القيم الافتراضية للحقول (تعديل أو استرجاع مدخلات فاشلة)
$form_vals = $editing_movie ?: $old_input;

// الفلترة + البحث + تقسيم الصفحات
$allowed_filters = ['all', 'broken', 'movies', 'series', 'wrestling', 'cartoons'];
$filter_cat = $_GET['filter_cat'] ?? 'all';
if (!in_array($filter_cat, $allowed_filters, true)) $filter_cat = 'all';

$admin_q = mb_substr(trim($_GET['admin_q'] ?? ''), 0, 100);
$per_page = 25;
$page = isset($_GET['p']) && is_numeric($_GET['p']) ? max(1, intval($_GET['p'])) : 1;

$all_movies = [];
$total_filtered = 0;
$total_pages = 1;
$broken_count = 0;
$all_requests = [];
$pending_req_count = 0;

try {
    $where_parts = [];
    $params = [];

    if ($filter_cat === 'broken') {
        $where_parts[] = "broken_report = 1";
    } elseif ($filter_cat !== 'all') {
        $where_parts[] = "category = ?";
        $params[] = $filter_cat;
    }

    if ($admin_q !== '') {
        $where_parts[] = "title LIKE ?";
        $params[] = '%' . addcslashes($admin_q, '%_\\') . '%';
    }

    $where_sql = !empty($where_parts) ? 'WHERE ' . implode(' AND ', $where_parts) : '';

    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM movies $where_sql");
    $count_stmt->execute($params);
    $total_filtered = intval($count_stmt->fetchColumn());

    $total_pages = max(1, (int)ceil($total_filtered / $per_page));
    if ($page > $total_pages) $page = $total_pages;
    $offset = ($page - 1) * $per_page;

    $order_sql = ($filter_cat === 'all') ? "ORDER BY broken_report DESC, id DESC" : "ORDER BY id DESC";
    $list_stmt = $pdo->prepare("SELECT id, title, category, views, broken_report, link_1080, link_720, link_480 FROM movies $where_sql $order_sql LIMIT ? OFFSET ?");
    $bind_idx = 1;
    foreach ($params as $p_val) {
        $list_stmt->bindValue($bind_idx++, $p_val, PDO::PARAM_STR);
    }
    $list_stmt->bindValue($bind_idx++, $per_page, PDO::PARAM_INT);
    $list_stmt->bindValue($bind_idx, $offset, PDO::PARAM_INT);
    $list_stmt->execute();
    $all_movies = $list_stmt->fetchAll(PDO::FETCH_ASSOC);

    $broken_count = intval($pdo->query("SELECT COUNT(*) FROM movies WHERE broken_report = 1")->fetchColumn());

    $all_requests = $pdo->query("SELECT id, title, category, notes, status FROM requests ORDER BY status ASC, id DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
    $pending_req_count = intval($pdo->query("SELECT COUNT(*) FROM requests WHERE status = 0")->fetchColumn());
} catch (PDOException $e) {
    error_log('Admin Dashboard Load Error: ' . $e->getMessage());
}

function getCategoryName($cat) {
    $cats = ['movies' => 'أفلام أجنبية', 'series' => 'مسلسلات أجنبية', 'wrestling' => 'مصارعة', 'cartoons' => 'كرتون'];
    return $cats[$cat] ?? e($cat);
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة التحكم | إدارة الجودات والطلبات</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body { background: #141414; color: #fff; font-family: 'Cairo', sans-serif; padding: 20px; }
        .admin-container { max-width: 1050px; margin: 0 auto; }
        .admin-box { background: #1f1f1f; padding: 25px; border-radius: 10px; margin-bottom: 20px; position: relative; }
        .top-nav-bar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 18px; padding-bottom: 12px; border-bottom: 1px solid #333; }
        .top-nav-links { display: flex; gap: 8px; flex-wrap: wrap; }
        .nav-pill { background: #2b2b2b; color: #fff; padding: 6px 12px; border-radius: 5px; text-decoration: none; font-size: 13px; font-weight: bold; border: 1px solid #444; }
        .nav-pill:hover { background: #3a3a3a; }
        h2 { color: #e50914; text-align: center; margin-top: 0; }
        label { display: block; margin: 10px 0 5px; font-weight: bold; font-size: 14px; }
        input, select { width: 100%; padding: 10px; border-radius: 5px; border: 1px solid #444; background: #2b2b2b; color: #fff; font-family: 'Cairo', sans-serif; box-sizing: border-box; }
        button { background: #e50914; color: #fff; border: none; padding: 12px; border-radius: 5px; cursor: pointer; font-weight: bold; width: 100%; margin-top: 15px; font-family: 'Cairo', sans-serif; }
        .search-box { display: flex; gap: 10px; margin-bottom: 15px; }
        .search-box button { width: auto; margin-top: 0; background: #007bff; }
        .results-list { display: flex; gap: 10px; overflow-x: auto; padding: 10px 0; }
        .result-item { cursor: pointer; background: #2b2b2b; padding: 8px; border-radius: 6px; text-align: center; min-width: 110px; border: 2px solid transparent; }
        .result-item img { width: 90px; height: 135px; object-fit: cover; border-radius: 4px; }
        .msg { padding: 12px; border-radius: 5px; text-align: center; margin-bottom: 15px; font-weight: bold; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 13px; background: #222; }
        .data-table th, .data-table td { padding: 10px; border: 1px solid #444; text-align: center; }
        .data-table th { background: #e50914; color: #fff; }
        .data-table tr:nth-child(even) { background: #2b2b2b; }
        .btn-delete { background: #dc3545; color: white; padding: 5px 10px; text-decoration: none; border-radius: 4px; font-size: 12px; display: inline-block; border: none; width: auto; margin: 0; cursor: pointer; }
        .btn-edit { background: #ffc107; color: #000; padding: 5px 10px; text-decoration: none; border-radius: 4px; font-size: 12px; font-weight: bold; display: inline-block; margin-left: 5px; border: none; width: auto; margin-top: 0; cursor: pointer; }
        .btn-fill { background: #10b981; color: #fff; padding: 5px 10px; text-decoration: none; border-radius: 4px; font-size: 12px; font-weight: bold; display: inline-block; cursor: pointer; border: none; width: auto; margin: 0 0 0 5px; }
        .btn-bulk-delete { background: #dc3545; color: white; padding: 8px 15px; border: none; border-radius: 4px; font-weight: bold; cursor: pointer; margin-top: 15px; width: auto; }
        .logout-btn { background: #333; color: #ff4d4d; padding: 6px 12px; border-radius: 4px; font-size: 13px; font-weight: bold; border: 1px solid #555; width: auto; margin: 0; cursor: pointer; }
        .badge { background: #007bff; padding: 3px 6px; border-radius: 4px; font-size: 11px; }
        .broken-alert { background: #dc3545; color: #fff; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: bold; display: inline-block; }
        .filter-bar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 15px; background: #262626; padding: 10px; border-radius: 6px; }
        .inline-form { display: inline; margin: 0; }
        .admin-pagination { display: flex; justify-content: center; gap: 6px; margin-top: 18px; flex-wrap: wrap; }
        .admin-page-link { background: #2b2b2b; color: #fff; padding: 6px 12px; border-radius: 4px; text-decoration: none; font-size: 13px; font-weight: bold; border: 1px solid #444; }
        .admin-page-link.active, .admin-page-link:hover { background: #e50914; border-color: #e50914; }
    </style>
</head>
<body>

<div class="admin-container">

    <div class="admin-box" id="top-form-box">
        <div class="top-nav-bar">
            <div class="top-nav-links">
                <a href="index.php" class="nav-pill">🏠 الرئيسية</a>
                <a href="bulk-import.php" class="nav-pill" style="border-color:#28a745; color:#10b981;">⚡ الإدخال الجماعي</a>
                <a href="stats.php" class="nav-pill" style="border-color:#ff9900; color:#ff9900;">📡 رادار الزوار</a>
            </div>
            <form method="POST" action="" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['admin_csrf']); ?>">
                <input type="hidden" name="action" value="logout">
                <button type="submit" class="logout-btn">🚪 تسجيل خروج</button>
            </form>
        </div>

        <h2><?php echo $editing_movie ? '✏️ تعديل محتوى والجودات' : '🎬 إضافة محتوى وروابط الجودات'; ?></h2>
        
        <?php if ($message): ?>
            <div class="msg" style="background: <?php echo e($msg_color); ?>; color: #fff;"><?php echo e($message); ?></div>
        <?php endif; ?>

        <?php if (!$editing_movie): ?>
            <label>🔍 الخطوة 1: ابحث لجلب البوستر تلقائياً (اختياري):</label>
            <div class="search-box">
                <input type="text" id="tmdb-search" placeholder="اكتب الاسم هنا ثم اضغط بحث...">
                <button type="button" onclick="searchTMDB()">بحث سريع</button>
            </div>
            <div id="tmdb-results" class="results-list"></div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['admin_csrf']); ?>">
            <input type="hidden" name="action" value="<?php echo $editing_movie ? 'edit' : 'add'; ?>">
            <?php if ($editing_movie): ?>
                <input type="hidden" name="edit_id" value="<?php echo intval($editing_movie['id']); ?>">
            <?php endif; ?>

            <label>حدد القسم:</label>
            <select name="category" id="category-select" required>
                <option value="movies" <?php echo (($form_vals['category'] ?? 'movies') === 'movies') ? 'selected' : ''; ?>>أفلام أجنبية</option>
                <option value="series" <?php echo (($form_vals['category'] ?? '') === 'series') ? 'selected' : ''; ?>>مسلسلات أجنبية</option>
                <option value="wrestling" <?php echo (($form_vals['category'] ?? '') === 'wrestling') ? 'selected' : ''; ?>>مصارعة</option>
                <option value="cartoons" <?php echo (($form_vals['category'] ?? '') === 'cartoons') ? 'selected' : ''; ?>>كرتون</option>
            </select>

            <label>اسم المحتوى:</label>
            <input type="text" name="title" id="movie-title" required maxlength="200" value="<?php echo e($form_vals['title'] ?? ''); ?>" placeholder="مثال: John Wick">

            <?php if ($editing_movie): ?>
                <label>رقم TMDB ID (اختياري - 0 لو بدون بوستر TMDB):</label>
                <input type="number" name="tmdb_id" id="movie-tmdb-id" min="0" value="<?php echo intval($form_vals['tmdb_id'] ?? 0); ?>">
            <?php else: ?>
                <input type="hidden" name="tmdb_id" id="movie-tmdb-id" value="<?php echo intval($form_vals['tmdb_id'] ?? 0); ?>">
            <?php endif; ?>

            <hr style="border-color: #444; margin: 20px 0;">
            <h3 style="color: #28a745; font-size: 16px; margin-bottom: 10px;">🔗 تخصيص روابط التحميل حسب الجودة:</h3>

            <label>رابط جودة 1080p (FHD):</label>
            <input type="url" name="link_1080" maxlength="1000" value="<?php echo e($form_vals['link_1080'] ?? ''); ?>" placeholder="https://...">

            <label>رابط جودة 720p (HD):</label>
            <input type="url" name="link_720" maxlength="1000" value="<?php echo e($form_vals['link_720'] ?? ''); ?>" placeholder="https://...">

            <label>رابط جودة 480p (SD):</label>
            <input type="url" name="link_480" maxlength="1000" value="<?php echo e($form_vals['link_480'] ?? ''); ?>" placeholder="https://...">

            <label>رابط سيرفر بديل / جودة أخرى:</label>
            <input type="url" name="link_server3" maxlength="1000" value="<?php echo e($form_vals['link_server3'] ?? ''); ?>" placeholder="https://...">

            <button type="submit" style="background: <?php echo $editing_movie ? '#ffc107; color:#000;' : '#e50914; color:#fff;'; ?>">
                <?php echo $editing_movie ? '💾 حفظ التعديلات' : '🚀 نشر في الموقع'; ?>
            </button>
            
            <?php if ($editing_movie): ?>
                <a href="add-movie.php" style="display:block; text-align:center; color:#aaa; margin-top:10px; text-decoration:none;">إلغاء التعديل</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- جدول طلبات الزوار -->
    <div class="admin-box">
        <h2 style="color: #ff9900;">📩 طلبات الزوار للأفلام والعروض (<?php echo $pending_req_count; ?> طلب جديد)</h2>
        <div style="overflow-x: auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="background: #ff9900; color: #000;">#</th>
                        <th style="background: #ff9900; color: #000;">العمل المطلوب</th>
                        <th style="background: #ff9900; color: #000;">القسم</th>
                        <th style="background: #ff9900; color: #000;">ملاحظات الزائر</th>
                        <th style="background: #ff9900; color: #000;">الحالة</th>
                        <th style="background: #ff9900; color: #000;">الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($all_requests)): ?>
                        <?php foreach ($all_requests as $req): ?>
                            <tr style="<?php echo intval($req['status']) === 0 ? 'background: rgba(255, 153, 0, 0.1);' : 'opacity: 0.6;'; ?>">
                                <td><?php echo intval($req['id']); ?></td>
                                <td style="font-weight: bold; color: #fff;"><?php echo e($req['title']); ?></td>
                                <td><span class="badge"><?php echo getCategoryName($req['category']); ?></span></td>
                                <td style="color: #ccc; font-size: 12px;"><?php echo !empty($req['notes']) ? e($req['notes']) : '—'; ?></td>
                                <td>
                                    <?php if (intval($req['status']) === 0): ?>
                                        <span style="color: #ffc107; font-weight: bold;">⏳ قيد الانتظار</span>
                                    <?php else: ?>
                                        <span style="color: #28a745; font-weight: bold;">✅ تم التلبية</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (intval($req['status']) === 0): ?>
                                        <button type="button" class="btn-fill"
                                            data-title="<?php echo e($req['title']); ?>"
                                            data-cat="<?php echo e($req['category']); ?>"
                                            onclick="fulfillRequest(this)">⚡ تلبية وملء تلقائي</button>

                                        <form method="POST" action="" class="inline-form">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['admin_csrf']); ?>">
                                            <input type="hidden" name="action" value="done_req">
                                            <input type="hidden" name="id" value="<?php echo intval($req['id']); ?>">
                                            <button type="submit" class="btn-edit" style="background:#28a745; color:#fff;">✔️ تم</button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="POST" action="" class="inline-form" onsubmit="return confirm('حذف هذا الطلب؟');">
                                        <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['admin_csrf']); ?>">
                                        <input type="hidden" name="action" value="del_req">
                                        <input type="hidden" name="id" value="<?php echo intval($req['id']); ?>">
                                        <button type="submit" class="btn-delete">🗑️ حذف</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="color: #aaa;">لا توجد طلبات من الزوار حتى الآن.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- جدول الإدارة الرئيسي -->
    <div class="admin-box">
        <h2>⚙️ إدارة المحتوى والمشاهدات والبلاغات (الإجمالي: <?php echo number_format($total_filtered); ?>)</h2>
        
        <div class="filter-bar">
            <div>
                <span>فلترة: </span>
                <?php if ($broken_count > 0): ?>
                    <span class="broken-alert">⚠️ يوجد <?php echo $broken_count; ?> بلاغ عن رابط تالف!</span>
                <?php endif; ?>
            </div>

            <form method="GET" action="add-movie.php" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <input type="text" name="admin_q" value="<?php echo e($admin_q); ?>" placeholder="بحث سريع في أفلامك..." style="width:200px; padding:6px 10px;">
                <select name="filter_cat" style="width: 210px; padding: 6px;" onchange="this.form.submit()">
                    <option value="all" <?php echo $filter_cat === 'all' ? 'selected' : ''; ?>>جميع الأقسام</option>
                    <option value="broken" <?php echo $filter_cat === 'broken' ? 'selected' : ''; ?>>⚠️ روابط تالفة (<?php echo $broken_count; ?>)</option>
                    <option value="movies" <?php echo $filter_cat === 'movies' ? 'selected' : ''; ?>>أفلام أجنبية</option>
                    <option value="series" <?php echo $filter_cat === 'series' ? 'selected' : ''; ?>>مسلسلات أجنبية</option>
                    <option value="wrestling" <?php echo $filter_cat === 'wrestling' ? 'selected' : ''; ?>>مصارعة</option>
                    <option value="cartoons" <?php echo $filter_cat === 'cartoons' ? 'selected' : ''; ?>>كرتون</option>
                </select>
                <button type="submit" style="width:auto; margin:0; padding:6px 14px; background:#007bff;">🔍</button>
                <?php if ($admin_q !== '' || $filter_cat !== 'all'): ?>
                    <a href="add-movie.php" style="color:#ffc107; font-size:12px; text-decoration:none; font-weight:bold;">✖ إعادة ضبط</a>
                <?php endif; ?>
            </form>
        </div>

        <form method="POST" action="" id="bulk-delete-form" onsubmit="return confirm('هل أنت متأكد من حذف العناصر المحددة؟');">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['admin_csrf']); ?>">
            <input type="hidden" name="action" value="bulk_delete">
            <div style="overflow-x: auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width: 30px;"><input type="checkbox" id="select-all" onclick="toggleAll(this)"></th>
                            <th>ID</th>
                            <th>اسم المحتوى</th>
                            <th>القسم</th>
                            <th>👁️ المشاهدات</th>
                            <th>حالة الروابط</th>
                            <th>1080p</th>
                            <th>720p</th>
                            <th>480p</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($all_movies)): ?>
                            <?php foreach ($all_movies as $row): ?>
                                <?php $r_id = intval($row['id']); ?>
                                <tr style="<?php echo !empty($row['broken_report']) ? 'background: rgba(220, 53, 69, 0.15);' : ''; ?>">
                                    <td><input type="checkbox" name="selected_movies[]" value="<?php echo $r_id; ?>"></td>
                                    <td><?php echo $r_id; ?></td>
                                    <td style="font-weight: bold;"><?php echo e($row['title']); ?></td>
                                    <td><span class="badge"><?php echo getCategoryName($row['category']); ?></span></td>
                                    <td style="color: #10b981; font-weight: bold;"><?php echo number_format(intval($row['views'] ?? 0)); ?></td>
                                    <td>
                                        <?php if (!empty($row['broken_report'])): ?>
                                            <span class="broken-alert">⚠️ رابط تالف</span>
                                            <button type="button" onclick="postRowAction('clear_report', <?php echo $r_id; ?>)" style="background:none; color:#aaa; font-size:11px; padding:2px; margin-top:3px; width:auto;">تجاهل ✔️</button>
                                        <?php else: ?>
                                            <span style="color: #28a745; font-size: 12px;">سليم ✔️</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo !empty($row['link_1080']) ? '✅' : '❌'; ?></td>
                                    <td><?php echo !empty($row['link_720']) ? '✅' : '❌'; ?></td>
                                    <td><?php echo !empty($row['link_480']) ? '✅' : '❌'; ?></td>
                                    <td>
                                        <a href="?edit_id=<?php echo $r_id; ?>" class="btn-edit">✏️ تعديل</a>
                                        <button type="button" class="btn-delete"
                                            data-id="<?php echo $r_id; ?>"
                                            data-title="<?php echo e($row['title']); ?>"
                                            onclick="confirmDeleteMovie(this)">🗑️ حذف</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="10" style="color: #aaa;">لا يوجد محتوى مطابق حتى الآن.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!empty($all_movies)): ?>
                <button type="submit" class="btn-bulk-delete">🗑️ حذف العناصر المحددة</button>
            <?php endif; ?>
        </form>

        <!-- تقسيم صفحات ذكي للوحة التحكم -->
        <?php if ($total_pages > 1): ?>
            <?php
                $base_q = '&filter_cat=' . urlencode($filter_cat) . ($admin_q !== '' ? '&admin_q=' . urlencode($admin_q) : '');
                $start_p = max(1, $page - 2);
                $end_p   = min($total_pages, $page + 2);
            ?>
            <div class="admin-pagination">
                <?php if ($page > 1): ?>
                    <a href="?p=<?php echo ($page - 1) . $base_q; ?>" class="admin-page-link">❮ السابق</a>
                <?php endif; ?>
                <?php if ($start_p > 1): ?>
                    <a href="?p=1<?php echo $base_q; ?>" class="admin-page-link">1</a>
                    <?php if ($start_p > 2): ?><span style="color:#888;">...</span><?php endif; ?>
                <?php endif; ?>
                <?php for ($i = $start_p; $i <= $end_p; $i++): ?>
                    <a href="?p=<?php echo $i . $base_q; ?>" class="admin-page-link <?php echo $i === $page ? 'active' : ''; ?>"><?php echo $i; ?></a>
                <?php endfor; ?>
                <?php if ($end_p < $total_pages): ?>
                    <?php if ($end_p < $total_pages - 1): ?><span style="color:#888;">...</span><?php endif; ?>
                    <a href="?p=<?php echo $total_pages . $base_q; ?>" class="admin-page-link"><?php echo $total_pages; ?></a>
                <?php endif; ?>
                <?php if ($page < $total_pages): ?>
                    <a href="?p=<?php echo ($page + 1) . $base_q; ?>" class="admin-page-link">التالي ❯</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <a href="index.php" style="display:block; text-align:center; color:#aaa; margin-top:20px; text-decoration:none;">العودة للرئيسية 🏠</a>
    </div>
</div>

<!-- فورم خفي موحد لتنفيذ عمليات الحذف الفردي وإزالة البلاغات بأمان عبر POST + CSRF -->
<form id="row-action-form" method="POST" action="" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['admin_csrf']); ?>">
    <input type="hidden" name="action" id="row-action-name" value="">
    <input type="hidden" name="id" id="row-action-id" value="">
</form>

<script>
function toggleAll(source) {
    const checkboxes = document.querySelectorAll('input[name="selected_movies[]"]');
    checkboxes.forEach(cb => { cb.checked = source.checked; });
}

function postRowAction(actionName, id) {
    document.getElementById('row-action-name').value = actionName;
    document.getElementById('row-action-id').value = id;
    document.getElementById('row-action-form').submit();
}

function confirmDeleteMovie(btn) {
    const title = btn.dataset.title || '';
    const id = btn.dataset.id || '';
    if (confirm('هل أنت متأكد من حذف (' + title + ')؟')) {
        postRowAction('delete_movie', id);
    }
}

function fulfillRequest(btn) {
    const title = btn.dataset.title || '';
    const category = btn.dataset.cat || 'movies';
    window.scrollTo({ top: 0, behavior: 'smooth' });

    const titleInput = document.getElementById('movie-title');
    const catSelect = document.getElementById('category-select');
    const tmdbSearch = document.getElementById('tmdb-search');
    const tmdbIdInput = document.getElementById('movie-tmdb-id');
    const resultsDiv = document.getElementById('tmdb-results');

    // تصفير الـ TMDB ID القديم لمنع تلوث العمل الجديد ببوستر سابق
    if (tmdbIdInput) tmdbIdInput.value = '0';
    if (resultsDiv) resultsDiv.textContent = '';

    if (titleInput) titleInput.value = title;
    if (catSelect) catSelect.value = category;
    if (tmdbSearch) {
        tmdbSearch.value = title;
        searchTMDB();
    }
}

const API_KEY = "69a5732e7325f05ad1e04c5d44edc1c1";
async function searchTMDB() {
    const query = document.getElementById('tmdb-search').value.trim();
    const resultsDiv = document.getElementById('tmdb-results');
    if (!query) return;
    resultsDiv.textContent = 'جاري البحث...';
    try {
        const res = await fetch(`https://api.themoviedb.org/3/search/multi?api_key=${API_KEY}&language=ar-SA&query=${encodeURIComponent(query)}`);
        const data = await res.json();
        resultsDiv.textContent = '';
        (data.results || []).slice(0, 6).forEach(item => {
            if (item.media_type === 'person') return;
            const title = item.title || item.name || '';
            const poster = item.poster_path ? `https://image.tmdb.org/t/p/w200${item.poster_path}` : 'https://placehold.co/90x135/111/fff?text=No+Image';

            const div = document.createElement('div');
            div.className = 'result-item';

            const img = document.createElement('img');
            img.src = poster;
            img.alt = title;

            const badge = document.createElement('span');
            badge.style.fontSize = '11px';
            badge.style.color = '#28a745';
            badge.style.display = 'block';
            badge.textContent = item.media_type === 'tv' ? '📺 مسلسل' : '🎬 فيلم';

            const titleSpan = document.createElement('span');
            titleSpan.style.fontSize = '12px';
            titleSpan.textContent = title;

            div.appendChild(img);
            div.appendChild(badge);
            div.appendChild(titleSpan);

            div.onclick = () => {
                document.getElementById('movie-title').value = title;
                document.getElementById('movie-tmdb-id').value = item.id;

                const categorySelect = document.getElementById('category-select');
                if (item.media_type === 'tv') {
                    categorySelect.value = 'series';
                } else if (item.media_type === 'movie') {
                    categorySelect.value = 'movies';
                }

                document.querySelectorAll('.result-item').forEach(el => { el.style.borderColor = 'transparent'; });
                div.style.borderColor = '#28a745';
            };
            resultsDiv.appendChild(div);
        });
    } catch (err) {
        resultsDiv.textContent = 'تعذر البحث.';
    }
}
</script>
</body>
</html>