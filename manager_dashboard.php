<?php
require_once 'config.php';
checkRole(['dorm_manager']);

// ============ TIMEZONE SETTINGS ============
date_default_timezone_set('Asia/Tehran');
ini_set('date.timezone', 'Asia/Tehran');

if ($conn) {
    $conn->query("SET time_zone = '+03:30'");
}

// ============ HANDLE AJAX DATE REQUEST ============
if (isset($_GET['get_current_date']) && $_GET['get_current_date'] == '1') {
    header('Content-Type: text/plain; charset=utf-8');
    require_once 'JDate.php';
    echo JDate::now('l d F Y');
    exit();
}
// ============ END AJAX HANDLER ============

// ============ FOOD MANAGEMENT HANDLERS ============
// پردازش اضافه کردن غذا
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_food'])) {
    // اعتبارسنجی CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        header('Location: manager_dashboard.php?error=توکن امنیتی نامعتبر است&tab=food');
        exit();
    }
    
    $meal_type = $_POST['meal_type'] ?? '';
    $food_name = trim($_POST['food_name'] ?? '');
    $quantity = intval($_POST['quantity'] ?? 0);
    $price = floatval($_POST['price'] ?? 0);
    $jalali_date = $_POST['jalali_date'] ?? '';
    $created_by = $_SESSION['user_id'];
    
    // اعتبارسنجی داده‌ها
    $errors = [];
    
    if(empty($meal_type) || empty($food_name) || empty($jalali_date)) {
        $errors[] = 'لطفا همه فیلدهای ضروری را پر کنید';
    }
    
    if(strlen($food_name) < 3) {
        $errors[] = 'نام غذا باید حداقل ۳ حرف باشد';
    }
    
    if(strlen($food_name) > 100) {
        $errors[] = 'نام غذا نباید بیشتر از ۱۰۰ حرف باشد';
    }
    
    if ($quantity < 1 || $quantity > 1000) {
        $errors[] = 'تعداد باید بین ۱ تا ۱۰۰۰ باشد';
    }
    
    if ($price < 0 || $price > 1000000) {
        $errors[] = 'قیمت باید بین ۰ تا ۱,۰۰۰,۰۰۰ تومان باشد';
    }
    
    // اعتبارسنجی فرمت تاریخ شمسی
    $datePattern = '/^\d{4}\/\d{2}\/\d{2}$/';
    if (!preg_match($datePattern, $jalali_date)) {
        $errors[] = 'فرمت تاریخ نامعتبر است. فرمت صحیح: ۱۴۰۳/۰۱/۰۱';
    }
    
    // اعتبارسنجی سال شمسی
    $year = (int)explode('/', $jalali_date)[0];
    if ($year < 1400 || $year > 1410) {
        $errors[] = 'سال شمسی باید بین ۱۴۰۰ تا ۱۴۱۰ باشد';
    }
    
    if (!empty($errors)) {
        $_SESSION['error'] = implode('<br>', $errors);
        header('Location: manager_dashboard.php?tab=food');
        exit();
    }
    
    // تبدیل تاریخ شمسی به میلادی
    try {
        require_once 'JDate.php';
        if (class_exists('JDate') && method_exists('JDate', 'jalaliToGregorian')) {
            $gregorian_date = JDate::jalaliToGregorian($jalali_date);
        } else {
            $parts = explode('/', $jalali_date);
            if (count($parts) === 3) {
                $year = $parts[0];
                $month = $parts[1];
                $day = $parts[2];
                
                $gregorianYear = $year + 621;
                $timestamp = mktime(0, 0, 0, $month, $day, $gregorianYear);
                $gregorian_date = date('Y-m-d', $timestamp);
            } else {
                $gregorian_date = date('Y-m-d');
            }
        }
        
        $gregorian_date = date('Y-m-d', strtotime($gregorian_date));
        
    } catch (Exception $e) {
        $_SESSION['error'] = 'خطا در تبدیل تاریخ: ' . $e->getMessage();
        header('Location: manager_dashboard.php?tab=food');
        exit();
    }
    
    // بررسی تکراری نبودن غذا
    $checkStmt = $conn->prepare("SELECT id FROM food_menu WHERE meal_date = ? AND meal_type = ? AND food_name = ?");
    $checkStmt->bind_param("sss", $gregorian_date, $meal_type, $food_name);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult && $checkResult->num_rows > 0) {
        $_SESSION['error'] = 'برای این تاریخ و وعده غذایی قبلاً این غذا ثبت شده است';
        $checkStmt->close();
        header('Location: manager_dashboard.php?tab=food');
        exit();
    }
    $checkStmt->close();
    
    // ذخیره در دیتابیس
    $stmt = $conn->prepare("INSERT INTO food_menu (meal_type, food_name, meal_date, quantity, price, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param("sssidi", $meal_type, $food_name, $gregorian_date, $quantity, $price, $created_by);
    
    if ($stmt->execute()) {
        $_SESSION['success'] = 'غذا با موفقیت به منو اضافه شد';
        header('Location: manager_dashboard.php?tab=food');
    } else {
        $_SESSION['error'] = 'خطا در اضافه کردن غذا: ' . $stmt->error;
        header('Location: manager_dashboard.php?tab=food');
    }
    exit();
}

// ============ HELPER FUNCTIONS ============
// تابع برای محاسبه نرخ اشغال


// تابع برای تعیین کلاس ظرفیت


// تابع دریافت تمام ساختمان‌ها


// تابع بررسی ظرفیت اتاق


// تابع دریافت اطلاعات اتاق


// تابع آپدیت occupancy اتاق




// تابع کاهش occupancy

// تابع دریافت اتاق‌های قابل استفاده


// ============================================
// پردازش فرم‌ها
// ============================================

// بررسی CSRF token


// پردازش اضافه کردن دانشجوی جدید
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_student'])) {
    if (!verifyCSRFToken()) {
        header('Location: manager_dashboard.php?error=توکن امنیتی نامعتبر است&tab=students');
        exit();
    }
    
    $full_name = trim($_POST['full_name']);
    $student_id = trim($_POST['student_id']);
    $room_id = intval($_POST['room_id']);
    $gender = $_POST['gender'];
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $username = $student_id;
    $password = password_hash($student_id, PASSWORD_DEFAULT);
    
    // اعتبارسنجی ایمیل
    if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        header('Location: manager_dashboard.php?error=ایمیل نامعتبر است&tab=students');
        exit();
    }
    
    // اعتبارسنجی شماره تلفن
    if ($phone && !preg_match('/^09[0-9]{9}$/', $phone)) {
        header('Location: manager_dashboard.php?error=شماره تلفن نامعتبر است&tab=students');
        exit();
    }
    
    // بررسی تکراری نبودن شماره دانشجویی
    $checkQuery = "SELECT id FROM users WHERE student_id = ? OR username = ?";
    $stmt = $conn->prepare($checkQuery);
    $stmt->bind_param("ss", $student_id, $username);
    $stmt->execute();
    
    if ($stmt->get_result()->num_rows > 0) {
        header('Location: manager_dashboard.php?error=شماره دانشجویی تکراری است&tab=students');
        exit();
    }
    
    // بررسی ظرفیت اتاق
    if (!checkRoomCapacity($room_id)) {
        header('Location: manager_dashboard.php?error=اتاق انتخابی ظرفیت ندارد&tab=students');
        exit();
    }
    
    // دریافت اطلاعات اتاق
    $roomInfo = getRoomInfo($room_id);
    if (!$roomInfo) {
        header('Location: manager_dashboard.php?error=اتاق انتخابی معتبر نیست&tab=students');
        exit();
    }
    
    // درج دانشجوی جدید
    $insertQuery = "INSERT INTO users (username, password, full_name, role, student_id, room_id, room_number, building, gender, phone, email, status) 
                    VALUES (?, ?, ?, 'student', ?, ?, ?, ?, ?, ?, ?, 'active')";
    $stmt = $conn->prepare($insertQuery);
    $stmt->bind_param("ssssisssss", 
        $username,
        $password,
        $full_name,
        $student_id,
        $room_id,
        $roomInfo['room_number'],
        $roomInfo['building'],
        $gender,
        $phone,
        $email
    );
    
    if ($stmt->execute()) {
        updateRoomOccupancy($room_id);
        header('Location: manager_dashboard.php?success=دانشجوی جدید با موفقیت اضافه شد&tab=students');
    } else {
        header('Location: manager_dashboard.php?error=خطا در اضافه کردن دانشجو&tab=students');
    }
    exit();
}

// پردازش ویرایش دانشجو
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_student'])) {
    if (!verifyCSRFToken()) {
        header('Location: manager_dashboard.php?error=توکن امنیتی نامعتبر است&tab=students');
        exit();
    }
    
    $user_id = intval($_POST['edit_student_id']);
    $full_name = trim($_POST['edit_full_name']);
    $room_id = intval($_POST['edit_room_id']);
    $phone = trim($_POST['edit_phone']);
    $email = trim($_POST['edit_email']);
    $status = $_POST['edit_status'];
    
    // اعتبارسنجی ایمیل
    if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        header('Location: manager_dashboard.php?error=ایمیل نامعتبر است&tab=students');
        exit();
    }
    
    // اعتبارسنجی شماره تلفن
    if ($phone && !preg_match('/^09[0-9]{9}$/', $phone)) {
        header('Location: manager_dashboard.php?error=شماره تلفن نامعتبر است&tab=students');
        exit();
    }
    
    // دریافت اطلاعات فعلی دانشجو
    $currentQuery = "SELECT room_id, status FROM users WHERE id = ?";
    $stmt = $conn->prepare($currentQuery);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $current = $stmt->get_result()->fetch_assoc();
    
    // اگر اتاق تغییر کرده
    if ($current['room_id'] != $room_id) {
        if ($current['room_id']) {
            decrementRoomOccupancy($current['room_id']);
        }
        
        if (!checkRoomCapacity($room_id)) {
            header('Location: manager_dashboard.php?error=اتاق انتخابی ظرفیت ندارد&tab=students');
            exit();
        }
        
        incrementRoomOccupancy($room_id);
        
        $roomInfo = getRoomInfo($room_id);
        $room_number = $roomInfo['room_number'];
        $building = $roomInfo['building'];
    } else {
        $room_number = $_POST['edit_room_number'];
        $building = $_POST['edit_building'];
    }
    
    $updateQuery = "UPDATE users SET 
                    full_name = ?, 
                    room_id = ?, 
                    room_number = ?, 
                    building = ?, 
                    phone = ?, 
                    email = ?, 
                    status = ? 
                    WHERE id = ?";
    $stmt = $conn->prepare($updateQuery);
    $stmt->bind_param("sississi", $full_name, $room_id, $room_number, $building, $phone, $email, $status, $user_id);
    
    if ($stmt->execute()) {
        header('Location: manager_dashboard.php?success=اطلاعات دانشجو با موفقیت ویرایش شد&tab=students');
    } else {
        header('Location: manager_dashboard.php?error=خطا در ویرایش اطلاعات دانشجو&tab=students');
    }
    exit();
}

// پردازش تغییر اتاق
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_room'])) {
    if (!verifyCSRFToken()) {
        header('Location: manager_dashboard.php?error=توکن امنیتی نامعتبر است&tab=students');
        exit();
    }
    
    $user_id = intval($_POST['change_room_student_id']);
    $new_room_id = intval($_POST['new_room_id']);
    
    // دریافت اطلاعات فعلی دانشجو
    $studentQuery = "SELECT room_id FROM users WHERE id = ?";
    $stmt = $conn->prepare($studentQuery);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $student = $stmt->get_result()->fetch_assoc();
    
    $old_room_id = $student['room_id'];
    
    // بررسی ظرفیت اتاق جدید
    if (!checkRoomCapacity($new_room_id)) {
        header('Location: manager_dashboard.php?error=اتاق جدید ظرفیت ندارد&tab=students');
        exit();
    }
    
    // دریافت اطلاعات اتاق جدید
    $roomInfo = getRoomInfo($new_room_id);
    
    // آپدیت اتاق دانشجو
    $updateQuery = "UPDATE users SET room_id = ?, room_number = ?, building = ? WHERE id = ?";
    $stmt = $conn->prepare($updateQuery);
    $stmt->bind_param("issi", $new_room_id, $roomInfo['room_number'], $roomInfo['building'], $user_id);
    
    if ($stmt->execute()) {
        if ($old_room_id) {
            decrementRoomOccupancy($old_room_id);
        }
        
        incrementRoomOccupancy($new_room_id);
        
        header('Location: manager_dashboard.php?success=اتاق دانشجو با موفقیت تغییر کرد&tab=students');
    } else {
        header('Location: manager_dashboard.php?error=خطا در تغییر اتاق دانشجو&tab=students');
    }
    exit();
}

// پردازش حذف دانشجو
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_student'])) {
    if (!verifyCSRFToken()) {
        header('Location: manager_dashboard.php?error=توکن امنیتی نامعتبر است&tab=students');
        exit();
    }
    
    $user_id = intval($_POST['delete_student_id']);
    
    // بررسی اینکه دانشجو در خوابگاه نیست
    $checkQuery = "SELECT id FROM attendance WHERE student_id = ? AND exit_time IS NULL";
    $stmt = $conn->prepare($checkQuery);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    
    if ($stmt->get_result()->num_rows > 0) {
        header('Location: manager_dashboard.php?error=امکان حذف دانشجوی داخل خوابگاه وجود ندارد. ابتدا خروج وی را ثبت کنید.&tab=students');
        exit();
    }
    
    // شروع تراکنش
    $conn->begin_transaction();
    
    try {
        // ۱. دریافت اطلاعات اتاق دانشجو قبل از حذف
        $getRoomQuery = "SELECT room_id FROM users WHERE id = ?";
        $stmt = $conn->prepare($getRoomQuery);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $room_id = $student['room_id'] ?? null;
        
        // ۲. حذف سوابق حضور
        $deleteAttendanceQuery = "DELETE FROM attendance WHERE student_id = ?";
        $stmt = $conn->prepare($deleteAttendanceQuery);
        $stmt->bind_param("i", $user_id);
        
        if (!$stmt->execute()) {
            throw new Exception("خطا در حذف سوابق حضور دانشجو");
        }
        
        // ۳. حذف خود دانشجو
        $deleteUserQuery = "DELETE FROM users WHERE id = ?";
        $stmt = $conn->prepare($deleteUserQuery);
        $stmt->bind_param("i", $user_id);
        
        if (!$stmt->execute()) {
            throw new Exception("خطا در حذف دانشجو");
        }
        
        // ۴. کاهش occupancy اتاق
        if ($room_id) {
            decrementRoomOccupancy($room_id);
        }
        
        // تایید تراکنش
        $conn->commit();
        
        header('Location: manager_dashboard.php?success=دانشجو با موفقیت حذف شد&tab=students');
        
    } catch (Exception $e) {
        $conn->rollback();
        if (ENVIRONMENT === 'development') {
            error_log("Error deleting student ID {$user_id}: " . $e->getMessage());
        }
        header('Location: manager_dashboard.php?error=خطا در حذف دانشجو. لطفاً با مدیر سیستم تماس بگیرید.&tab=students');
    }
    exit();
}

// پردازش ثبت ورود
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['student_id']) && !isset($_POST['exit_student_id'])) {
    if (!verifyCSRFToken()) {
        header('Location: manager_dashboard.php?error=توکن امنیتی نامعتبر است&tab=attendance');
        exit();
    }
    
    $user_id = intval($_POST['student_id']);
    $entry_time = date('Y-m-d H:i:s');
    
    // بررسی آیا دانشجو قبلا وارد شده و خارج نشده
    $checkQuery = "SELECT id FROM attendance WHERE student_id = ? AND exit_time IS NULL";
    $stmt = $conn->prepare($checkQuery);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    
    if ($stmt->get_result()->num_rows == 0) {
        $insertQuery = "INSERT INTO attendance (student_id, entry_time) VALUES (?, ?)";
        $stmt = $conn->prepare($insertQuery);
        $stmt->bind_param("is", $user_id, $entry_time);
        
        if ($stmt->execute()) {
            header('Location: manager_dashboard.php?success=ورود با موفقیت ثبت شد&tab=attendance');
        } else {
            header('Location: manager_dashboard.php?error=خطا در ثبت ورود&tab=attendance');
        }
    } else {
        header('Location: manager_dashboard.php?warning=دانشجو قبلا وارد شده است&tab=attendance');
    }
    exit();
}

// پردازش ثبت خروج
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['exit_student_id'])) {
    if (!verifyCSRFToken()) {
        header('Location: manager_dashboard.php?error=توکن امنیتی نامعتبر است&tab=attendance');
        exit();
    }
    
    $user_id = intval($_POST['exit_student_id']);
    $exit_time = date('Y-m-d H:i:s');
    
    // پیدا کردن آخرین ورود بدون خروج
    $findQuery = "SELECT id FROM attendance 
                  WHERE student_id = ? AND exit_time IS NULL 
                  ORDER BY entry_time DESC LIMIT 1";
    $stmt = $conn->prepare($findQuery);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $attendance = $result->fetch_assoc();
        $updateQuery = "UPDATE attendance SET exit_time = ? WHERE id = ?";
        $stmt = $conn->prepare($updateQuery);
        $stmt->bind_param("si", $exit_time, $attendance['id']);
        
        if ($stmt->execute()) {
            header('Location: manager_dashboard.php?success=خروج با موفقیت ثبت شد&tab=attendance');
        } else {
            header('Location: manager_dashboard.php?error=خطا در ثبت خروج&tab=attendance');
        }
    } else {
        header('Location: manager_dashboard.php?warning=ورودی برای این دانشجو یافت نشد&tab=attendance');
    }
    exit();
}

// پردازش اضافه کردن اتاق
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_room'])) {
    if (!verifyCSRFToken()) {
        header('Location: manager_dashboard.php?error=توکن امنیتی نامعتبر است&tab=rooms');
        exit();
    }
    
    $building = trim($_POST['building']);
    $room_number = trim($_POST['room_number']);
    $capacity = intval($_POST['capacity']);
    $gender = $_POST['gender'];
    $floor = $_POST['floor'] ? intval($_POST['floor']) : null;
    $room_type = $_POST['room_type'];
    $status = $_POST['status'];
    $description = trim($_POST['description']);
    
    // بررسی تکراری نبودن اتاق
    $checkQuery = "SELECT id FROM rooms WHERE building = ? AND room_number = ?";
    $stmt = $conn->prepare($checkQuery);
    $stmt->bind_param("ss", $building, $room_number);
    $stmt->execute();
    
    if ($stmt->get_result()->num_rows > 0) {
        header('Location: manager_dashboard.php?error=این اتاق قبلا تعریف شده است&tab=rooms');
        exit();
    }
    
    // درج اتاق جدید
    $insertQuery = "INSERT INTO rooms (building, room_number, capacity, gender, floor, room_type, status, description) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($insertQuery);
    $stmt->bind_param("ssisiss", $building, $room_number, $capacity, $gender, $floor, $room_type, $status, $description);
    
    if ($stmt->execute()) {
        header('Location: manager_dashboard.php?success=اتاق با موفقیت اضافه شد&tab=rooms');
    } else {
        header('Location: manager_dashboard.php?error=خطا در اضافه کردن اتاق&tab=rooms');
    }
    exit();
}

// ============================================
// دریافت داده‌ها برای نمایش
// ============================================

// تولید CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// آمار برای نمایش
$insideStmt = $conn->prepare("SELECT COUNT(DISTINCT student_id) as count FROM attendance WHERE exit_time IS NULL");
$insideStmt->execute();
$insideCount = $insideStmt->get_result()->fetch_assoc()['count'];

$todayStmt = $conn->prepare("SELECT COUNT(*) as count FROM attendance WHERE DATE(entry_time) = CURDATE()");
$todayStmt->execute();
$todayAttendance = $todayStmt->get_result()->fetch_assoc()['count'];

$studentsStmt = $conn->prepare("SELECT COUNT(*) as count FROM users WHERE role = 'student' AND status = 'active'");
$studentsStmt->execute();
$totalStudents = $studentsStmt->get_result()->fetch_assoc()['count'];

$roomsStmt = $conn->prepare("SELECT COUNT(*) as count FROM rooms WHERE status = 'active'");
$roomsStmt->execute();
$totalRooms = $roomsStmt->get_result()->fetch_assoc()['count'];

$outsideCount = $totalStudents - $insideCount;

// تعیین تب فعال
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'students';

// زمان فعلی برای نمایش
$current_timestamp = time();
require_once 'JDate.php';
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>پنل مسئول خوابگاه</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/vazirmatn@33.003/font.css">
    <style>
        * {
            font-family: 'Vazirmatn', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #fdfcfb 0%, #e2d1c3 100%);
            min-height: 100vh;
        }
        
        .header {
            background: linear-gradient(135deg, #F0A07C 0%, #4A274F 100%);
            color: white;
            padding: 25px 0;
            margin-bottom: 30px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        }
        
        .manager-info {
            background: rgba(255, 255, 255, 0.1);
            padding: 15px;
            border-radius: 10px;
            backdrop-filter: blur(10px);
        }
        
        .date-display {
            background: rgba(0, 0, 0, 0.2);
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: bold;
        }
        
        .dashboard-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 25px;
            transition: transform 0.3s;
            overflow: hidden;
        }
        
        .dashboard-card:hover {
            transform: translateY(-5px);
        }
        
        .card-header {
            background: linear-gradient(135deg,  #F0A07C 0%, #4A274F 100%);
            color: white;
            padding: 20px;
            font-weight: bold;
            font-size: 1.1rem;
            border-bottom: none;
        }
        
        .card-body {
            padding: 25px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #F0A07C 0%, #4A274F 100%);
            border: none;
            padding: 12px 30px;
            border-radius: 8px;
            font-weight: bold;
            transition: all 0.3s;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 152, 0, 0.4);
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #f44336 0%, #d32f2f 100%);
            border: none;
            padding: 8px 20px;
            border-radius: 6px;
            font-weight: bold;
            transition: all 0.3s;
        }
        
        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(244, 67, 54, 0.4);
        }
        
        .btn-food {
            background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%);
            border: none;
        }
        
        .table th {
            border-top: none;
            background-color: #f8f9fa;
            font-weight: 600;
            color: #495057;
        }
        
        .student-list {
            max-height: 400px;
            overflow-y: auto;
            padding-right: 10px;
        }
        
        .student-item {
            background: white;
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all 0.3s;
        }
        
        .student-item:hover {
            border-color: #FF9800;
            background: #fff8e1;
        }
        
        .inside-badge {
            background: #4CAF50;
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }
        
        .outside-badge {
            background: #f44336;
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }
        
        .stat-card {
            text-align: center;
            padding: 20px;
            border-radius: 10px;
            color: white;
            margin-bottom: 20px;
        }
        
        .stat-card h2 {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }
        
        .stat-1 { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .stat-2 { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); }
        .stat-3 { background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); }
        .stat-4 { background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%); }
        
        .form-control {
            border-radius: 8px;
            border: 2px solid #e0e0e0;
            padding: 12px 15px;
            transition: all 0.3s;
        }
        
        .form-control:focus {
            border-color: #FF9800;
            box-shadow: 0 0 0 3px rgba(255, 152, 0, 0.1);
        }
        
        .alert {
            border-radius: 10px;
            border: none;
            padding: 15px 20px;
        }
        
        .room-badge {
            background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%);
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-weight: bold;
            display: inline-block;
        }
        
        .student-status {
            padding: 3px 10px;
            border-radius: 15px;
            font-size: 12px;
            font-weight: bold;
        }
        
        .status-active {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-inactive {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .status-graduated {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .search-box {
            position: relative;
            margin-bottom: 20px;
        }
        
        .search-box input {
            padding-right: 40px;
        }
        
        .search-box i {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #666;
        }
        
        .action-buttons .btn {
            padding: 5px 10px;
            margin-left: 5px;
            font-size: 12px;
        }
        
        .tab-content {
            padding: 20px 0;
        }
        
        .capacity-badge {
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: bold;
        }
        
        .capacity-low {
            background-color: #d4edda;
            color: #155724;
        }
        
        .capacity-medium {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .capacity-high {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .room-available {
            color: #28a745;
            font-weight: bold;
        }
        
        .room-full {
            color: #dc3545;
            font-weight: bold;
        }
        
        .filter-section {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .meal-badge {
            padding: 4px 10px;
            border-radius: 15px;
            font-size: 12px;
            font-weight: bold;
        }
        
        .meal-breakfast {
            background: linear-gradient(135deg, #ffb74d 0%, #ff9800 100%);
            color: #333;
        }
        
        .meal-lunch {
            background: linear-gradient(135deg, #4caf50 0%, #2e7d32 100%);
            color: white;
        }
        
        .meal-dinner {
            background: linear-gradient(135deg, #2196f3 0%, #1976d2 100%);
            color: white;
        }
        
        .badge-food {
            background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%);
        }
        
        .card-header .search-box {
            position: relative;
        }
        
        .card-header .search-box input {
            padding-right: 35px;
            padding-left: 10px;
            font-size: 0.9rem;
            height: 32px;
        }
        
        .card-header .search-box i {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 0.9rem;
        }
        
        #attendance .search-box {
            margin-bottom: 15px;
        }
        
        #attendance .search-box input {
            border: 2px solid #e0e0e0;
            border-radius: 6px;
            padding: 8px 35px 8px 15px;
            font-size: 0.9rem;
        }
        
        #attendance .search-box i {
            color: #666;
        }
        
        .selectable-student {
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .selectable-student:hover {
            background: #f8f9fa;
            border-color: #FF9800;
        }
        
        .selectable-student .btn-primary {
            background: linear-gradient(135deg, #FF9800 0%, #F57C00 100%);
            border: none;
            padding: 6px 15px;
            font-size: 0.85rem;
        }
        
        .selectable-student .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 3px 10px rgba(255, 152, 0, 0.3);
        }
        
        #selectedStudentInfo {
            animation: fadeIn 0.3s ease-in-out;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .btn-pink {
            background: linear-gradient(135deg, #ec407a 0%, #d81b60 100%);
            color: white;
            border: none;
        }
        
        .badge.bg-pink {
            background: linear-gradient(135deg, #ec407a 0%, #d81b60 100%);
        }
        
        @media (max-width: 768px) {
            .header {
                padding: 20px 0;
            }
            
            .student-item {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .student-item > div {
                margin-bottom: 10px;
            }
            
            .card-header .search-box {
                width: 200px !important;
                float: none !important;
                margin: 10px auto !important;
                display: block !important;
            }
            
            #attendance .search-box {
                margin: 10px 0;
            }
        }
    </style>
</head>
<body>
    <!-- هدر -->
    <div class="header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h3 class="mb-2"><i class="bi bi-person-badge"></i> پنل مسئول خوابگاه</h3>
                    <div class="manager-info d-inline-block">
                        <i class="bi bi-person-circle"></i>
                        <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong>
                        | مسئول خوابگاه
                    </div>
                </div>
                <div class="col-md-4 text-md-start text-center mt-3 mt-md-0">
                    <div class="date-display d-inline-block">
                        <i class="bi bi-calendar3"></i>
                        <span id="persian-date" data-timestamp="<?php echo $current_timestamp; ?>">
                            <?php echo JDate::date('l d F Y', $current_timestamp); ?>
                        </span>
                        <br>
                        <small id="current-time" data-timestamp="<?php echo $current_timestamp; ?>">
                            <?php echo JDate::date('H:i', $current_timestamp); ?>
                        </small>
                    </div>
                    <a href="logout.php" class="btn btn-outline-light me-2"
                        style="background: linear-gradient(135deg, #960413a6 0%, #800410b2 100%);
                            border: none; 
                                padding: 10px 25px;
                                font-size: 15px;
                                font-weight: 700;
                                font-family: 'Vazirmatn', sans-serif;
                                border-radius: 8px;
                                box-shadow: 0 4px 10px rgba(134, 88, 93, 0.12);
                                transition: all 0.3s ease;">
                        <i class="bi bi-box-arrow-left"></i> خروج
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- محتوای اصلی -->
    <div class="container">
        <!-- پیام‌ها -->
        <?php 
        if (isset($_GET['success'])) {
            showMessage('success', htmlspecialchars($_GET['success']));
        }
        if (isset($_GET['error'])) {
            showMessage('danger', htmlspecialchars($_GET['error']));
        }
        if (isset($_GET['warning'])) {
            showMessage('warning', htmlspecialchars($_GET['warning']));
        }
        ?>
        
        <!-- آمار -->
        <div class="row mb-4">
            <div class="col-md-3 col-sm-6">
                <div class="stat-card stat-1">
                    <h2><?php echo $insideCount; ?></h2>
                    <p><i class="bi bi-house-door"></i> داخل خوابگاه</p>
                </div>
            </div>
            
            <div class="col-md-3 col-sm-6">
                <div class="stat-card stat-2">
                    <h2><?php echo $outsideCount; ?></h2>
                    <p><i class="bi bi-door-closed"></i> خارج از خوابگاه</p>
                </div>
            </div>
            
            <div class="col-md-3 col-sm-6">
                <div class="stat-card stat-3">
                    <h2><?php echo $todayAttendance; ?></h2>
                    <p><i class="bi bi-arrow-left-right"></i> تردد امروز</p>
                </div>
            </div>
            
            <div class="col-md-3 col-sm-6">
                <div class="stat-card stat-4">
                    <h2><?php echo $totalStudents; ?></h2>
                    <p><i class="bi bi-people"></i> کل دانشجویان</p>
                </div>
            </div>
        </div>
        
        <!-- تب‌ها -->
        <ul class="nav nav-tabs mb-4" id="managerTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $active_tab == 'students' ? 'active' : ''; ?>" 
                        id="students-tab" data-bs-toggle="tab" data-bs-target="#students" type="button">
                    <i class="bi bi-people"></i> مدیریت دانشجویان
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $active_tab == 'attendance' ? 'active' : ''; ?>" 
                        id="attendance-tab" data-bs-toggle="tab" data-bs-target="#attendance" type="button">
                    <i class="bi bi-door-open"></i> ثبت تردد
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $active_tab == 'reports' ? 'active' : ''; ?>" 
                        id="reports-tab" data-bs-toggle="tab" data-bs-target="#reports" type="button">
                    <i class="bi bi-clipboard-data"></i> گزارشات
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $active_tab == 'rooms' ? 'active' : ''; ?>" 
                        id="rooms-tab" data-bs-toggle="tab" data-bs-target="#rooms" type="button">
                    <i class="bi bi-building"></i> مدیریت اتاق‌ها
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $active_tab == 'food' ? 'active' : ''; ?>" 
                        id="food-tab" data-bs-toggle="tab" data-bs-target="#food" type="button">
                    <i class="bi bi-egg-fried"></i> مدیریت غذا
                </button>
            </li>
        </ul>
        
        <div class="tab-content" id="managerTabContent">
            <!-- تب مدیریت دانشجویان -->
            <div class="tab-pane fade <?php echo $active_tab == 'students' ? 'show active' : ''; ?>" 
                 id="students" role="tabpanel">
                <div class="row">
                    <!-- فرم اضافه کردن دانشجو -->
                    <div class="col-lg-4">
                        <div class="dashboard-card">
                            <div class="card-header">
                                <i class="bi bi-person-plus"></i> افزودن دانشجوی جدید
                            </div>
                            <div class="card-body">
                                <form method="POST" action="">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    
                                    <div class="mb-3">
                                        <label class="form-label">نام و نام خانوادگی *</label>
                                        <input type="text" name="full_name" class="form-control" required>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label">شماره دانشجویی *</label>
                                            <input type="text" name="student_id" class="form-control" required 
                                                   pattern="[0-9]{6,}" title="شماره دانشجویی باید عددی باشد">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">جنسیت *</label>
                                            <select name="gender" class="form-select" required id="genderSelect">
                                                <option value="">انتخاب کنید</option>
                                                <option value="male">مرد</option>
                                                <option value="female">زن</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <!-- فیلترهای اتاق -->
                                    <div class="filter-section mb-3">
                                        <h6><i class="bi bi-filter"></i> فیلتر اتاق‌ها</h6>
                                        <div class="row g-2">
                                            <div class="col-6">
                                                <select class="form-select form-select-sm" id="filterBuilding">
                                                    <option value="">همه ساختمان‌ها</option>
                                                    <?php
                                                    $buildings = getAllBuildings();
                                                    while($b = $buildings->fetch_assoc()):
                                                    ?>
                                                    <option value="<?php echo htmlspecialchars($b['building']); ?>">
                                                        <?php echo htmlspecialchars($b['building']); ?>
                                                    </option>
                                                    <?php endwhile; ?>
                                                </select>
                                            </div>
                                            <div class="col-6">
                                                <select class="form-select form-select-sm" id="filterCapacity">
                                                    <option value="">همه ظرفیت‌ها</option>
                                                    <option value="1">۱ نفره</option>
                                                    <option value="2">۲ نفره</option>
                                                    <option value="3">۳ نفره</option>
                                                    <option value="4">۴ نفره</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">اتاق *</label>
                                        <select name="room_id" class="form-select" required id="roomSelect">
                                            <option value="">ابتدا جنسیت را انتخاب کنید</option>
                                        </select>
                                        <small class="text-muted" id="roomInfo"></small>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label">تلفن همراه</label>
                                            <input type="tel" name="phone" class="form-control" pattern="09[0-9]{9}" 
                                                   title="شماره تلفن باید با 09 شروع شود و 11 رقمی باشد">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">ایمیل</label>
                                            <input type="email" name="email" class="form-control">
                                        </div>
                                    </div>
                                    
                                    <div class="alert alert-info">
                                        <small>
                                            <i class="bi bi-info-circle"></i>
                                            رمز عبور اولیه: شماره دانشجویی
                                        </small>
                                    </div>
                                    
                                    <button type="submit" name="add_student" class="btn btn-primary w-100">
                                        <i class="bi bi-plus-circle"></i> افزودن دانشجو
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <!-- لیست دانشجویان -->
                    <div class="col-lg-8">
                        <div class="dashboard-card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <div>
                                    <i class="bi bi-people"></i> لیست دانشجویان
                                </div>
                                <div class="search-box">
                                    <input type="text" id="searchStudents" class="form-control" placeholder="جستجوی دانشجو...">
                                    <i class="bi bi-search"></i>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover" id="studentsTable">
                                        <thead>
                                            <tr>
                                                <th>نام دانشجو</th>
                                                <th>شماره دانشجویی</th>
                                                <th>اتاق</th>
                                                <th>ظرفیت</th>
                                                <th>وضعیت</th>
                                                <th>عملیات</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $studentsQuery = "SELECT u.*, 
                                                              COALESCE(r.capacity, 1) as capacity, 
                                                              COALESCE(r.current_occupancy, 0) as current_occupancy 
                                                              FROM users u 
                                                              LEFT JOIN rooms r ON u.room_id = r.id 
                                                              WHERE u.role = 'student' 
                                                              ORDER BY u.full_name";
                                            $studentsResult = $conn->query($studentsQuery);
                                            
                                            while($student = $studentsResult->fetch_assoc()):
                                                $attendanceQuery = "SELECT id FROM attendance WHERE student_id = ? AND exit_time IS NULL";
                                                $stmt = $conn->prepare($attendanceQuery);
                                                $stmt->bind_param("i", $student['id']);
                                                $stmt->execute();
                                                $isInside = $stmt->get_result()->num_rows > 0;
                                                
                                                $statusClass = '';
                                                switch($student['status']) {
                                                    case 'active': $statusClass = 'status-active'; break;
                                                    case 'inactive': $statusClass = 'status-inactive'; break;
                                                    case 'graduated': $statusClass = 'status-graduated'; break;
                                                }
                                                
                                                $occupancyRate = calculateOccupancy($student['current_occupancy'], $student['capacity']);
                                                $capacityClass = getCapacityClass($occupancyRate);
                                            ?>
                                            <tr>
                                                <td>
                                                    <?php echo htmlspecialchars($student['full_name']); ?>
                                                    <?php if($isInside): ?>
                                                        <span class="badge bg-success">داخل</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><code><?php echo htmlspecialchars($student['student_id']); ?></code></td>
                                                <td>
                                                    <span class="room-badge">
                                                        <?php 
                                                        if (!empty($student['building']) && !empty($student['room_number'])) {
                                                            echo htmlspecialchars($student['building']) . ' - ' . htmlspecialchars($student['room_number']);
                                                        } else {
                                                            echo 'اتاق ندارد';
                                                        }
                                                        ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if($student['capacity']): ?>
                                                        <span class="capacity-badge <?php echo $capacityClass; ?>">
                                                            <?php echo htmlspecialchars($student['current_occupancy']) . '/' . htmlspecialchars($student['capacity']); ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="student-status <?php echo $statusClass; ?>">
                                                        <?php 
                                                        switch($student['status']) {
                                                            case 'active': echo 'فعال'; break;
                                                            case 'inactive': echo 'غیرفعال'; break;
                                                            case 'graduated': echo 'فارغ التحصیل'; break;
                                                        }
                                                        ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <button type="button" class="btn btn-sm btn-warning" 
                                                                data-bs-toggle="modal" data-bs-target="#editStudentModal"
                                                                onclick="editStudent(
                                                                    '<?php echo $student['id']; ?>',
                                                                    '<?php echo htmlspecialchars($student['full_name'], ENT_QUOTES); ?>',
                                                                    '<?php echo $student['room_id']; ?>',
                                                                    '<?php echo htmlspecialchars($student['room_number'] ?? ''); ?>',
                                                                    '<?php echo htmlspecialchars($student['building'] ?? ''); ?>',
                                                                    '<?php echo htmlspecialchars($student['phone'] ?? ''); ?>',
                                                                    '<?php echo htmlspecialchars($student['email'] ?? ''); ?>',
                                                                    '<?php echo $student['status']; ?>'
                                                                )">
                                                            <i class="bi bi-pencil"></i>
                                                        </button>
                                                        
                                                        <button type="button" class="btn btn-sm btn-info" 
                                                                data-bs-toggle="modal" data-bs-target="#changeRoomModal"
                                                                onclick="changeRoom(
                                                                    '<?php echo $student['id']; ?>',
                                                                    '<?php echo htmlspecialchars($student['full_name'], ENT_QUOTES); ?>',
                                                                    '<?php echo $student['room_id']; ?>',
                                                                    '<?php echo htmlspecialchars($student['room_number'] ?? ''); ?>',
                                                                    '<?php echo htmlspecialchars($student['building'] ?? ''); ?>'
                                                                )">
                                                            <i class="bi bi-house-door"></i>
                                                        </button>
                                                        
                                                        <button type="button" class="btn btn-sm btn-danger" 
                                                                data-bs-toggle="modal" data-bs-target="#deleteStudentModal"
                                                                onclick="deleteStudent(
                                                                    '<?php echo $student['id']; ?>',
                                                                    '<?php echo htmlspecialchars($student['full_name'], ENT_QUOTES); ?>'
                                                                )">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- تب ثبت تردد -->
            <div class="tab-pane fade <?php echo $active_tab == 'attendance' ? 'show active' : ''; ?>" 
                 id="attendance" role="tabpanel">
                <div class="row">
                    <!-- کارت ثبت ورود -->
                    <div class="col-lg-6">
                        <div class="dashboard-card">
                            <div class="card-header">
                                <i class="bi bi-door-open"></i> ثبت ورود دانشجو
                            </div>
                            <div class="card-body">
                                <div class="search-box mb-3">
                                    <input type="text" id="searchEntryStudents" class="form-control" 
                                           placeholder="جستجوی دانشجوی خارج از خوابگاه...">
                                    <i class="bi bi-search"></i>
                                </div>
                                
                                <form method="POST" action="" id="entryForm">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    <input type="hidden" name="student_id" id="selected_student_id">
                                    
                                    <div class="student-list" id="outsideStudentsList" style="max-height: 300px;">
                                        <?php
                                        $outsideStudents = $conn->query("SELECT u.* FROM users u 
                                                                        WHERE u.role = 'student' 
                                                                        AND u.status = 'active'
                                                                        AND u.id NOT IN (
                                                                            SELECT a.student_id 
                                                                            FROM attendance a 
                                                                            WHERE a.exit_time IS NULL
                                                                        )
                                                                        ORDER BY u.full_name");
                                        
                                        if($outsideStudents->num_rows > 0):
                                        ?>
                                            <?php while($student = $outsideStudents->fetch_assoc()): 
                                                $searchText = strtolower(
                                                    $student['full_name'] . ' ' . 
                                                    $student['student_id'] . ' ' . 
                                                    ($student['room_number'] ?? '') . ' ' . 
                                                    ($student['building'] ?? '')
                                                );
                                            ?>
                                            <div class="student-item selectable-student" 
                                                 data-id="<?php echo $student['id']; ?>"
                                                 data-search="<?php echo htmlspecialchars($searchText); ?>">
                                                <div>
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($student['full_name']); ?></h6>
                                                    <small class="text-muted">
                                                        شماره دانشجویی: <?php echo htmlspecialchars($student['student_id']); ?>
                                                        <?php if($student['room_number']): ?>
                                                            | اتاق: <?php echo htmlspecialchars($student['room_number']); ?>
                                                        <?php endif; ?>
                                                        <?php if($student['building']): ?>
                                                            | ساختمان: <?php echo htmlspecialchars($student['building']); ?>
                                                        <?php endif; ?>
                                                    </small>
                                                    <br>
                                                    <span class="outside-badge">خارج از خوابگاه</span>
                                                </div>
                                                <div>
                                                    <button type="button" class="btn btn-primary btn-sm" 
                                                            onclick="selectStudentForEntry(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['full_name']); ?>')">
                                                        <i class="bi bi-check-lg"></i> انتخاب
                                                    </button>
                                                </div>
                                            </div>
                                            <?php endwhile; ?>
                                        <?php else: ?>
                                        <div class="text-center py-5">
                                            <i class="bi bi-people" style="font-size: 3rem; color: #ddd;"></i>
                                            <h5 class="mt-3 text-muted">همه دانشجویان داخل خوابگاه هستند</h5>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="mt-3" id="selectedStudentInfo" style="display: none;">
                                        <div class="alert alert-success">
                                            <h6><i class="bi bi-check-circle"></i> دانشجوی انتخاب شده:</h6>
                                            <p class="mb-1" id="selectedStudentName"></p>
                                            <small class="text-muted" id="selectedStudentDetails"></small>
                                        </div>
                                        
                                        <div class="d-grid gap-2">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bi bi-check-lg"></i> ثبت ورود دانشجو انتخاب شده
                                            </button>
                                            <button type="button" onclick="clearSelectedStudent()" class="btn btn-secondary">
                                                <i class="bi bi-x-circle"></i> تغییر دانشجو
                                            </button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <!-- کارت دانشجویان داخل خوابگاه -->
                    <div class="col-lg-6">
                        <div class="dashboard-card">
                            <div class="card-header">
                                <i class="bi bi-house-door"></i> دانشجویان داخل خوابگاه
                            </div>
                            <div class="card-body">
                                <div class="search-box">
                                    <input type="text" id="searchInsideStudents" class="form-control" 
                                           placeholder="جستجو در دانشجویان داخل خوابگاه...">
                                    <i class="bi bi-search"></i>
                                </div>
                                
                                <div class="student-list" id="insideStudentsList">
                                    <?php
                                    $insideQuery = "SELECT a.*, u.id as user_id, u.full_name, u.student_id, u.room_number, u.building 
                                                   FROM attendance a 
                                                   JOIN users u ON a.student_id = u.id 
                                                   WHERE a.exit_time IS NULL 
                                                   ORDER BY a.entry_time DESC";
                                    $insideResult = $conn->query($insideQuery);
                                    
                                    if($insideResult->num_rows > 0):
                                    ?>
                                        <?php while($row = $insideResult->fetch_assoc()): ?>
                                        <div class="student-item">
                                            <div>
                                                <h6 class="mb-1"><?php echo htmlspecialchars($row['full_name']); ?></h6>
                                                <small class="text-muted">
                                                    شماره دانشجویی: <?php echo htmlspecialchars($row['student_id']); ?>
                                                    <?php if($row['room_number']): ?>
                                                        | اتاق: <?php echo htmlspecialchars($row['room_number']); ?>
                                                    <?php endif; ?>
                                                    <?php if($row['building']): ?>
                                                        | ساختمان: <?php echo htmlspecialchars($row['building']); ?>
                                                    <?php endif; ?>
                                                </small>
                                                <br>
                                                <small class="text-muted">
                                                    زمان ورود: <?php 
                                                    $timestamp = strtotime($row['entry_time']);
                                                    echo JDate::date('H:i - Y/m/d', $timestamp);
                                                    ?>
                                                </small>
                                            </div>
                                            <div>
                                                <form method="POST" action="" class="d-inline" id="exitForm<?php echo $row['user_id']; ?>">
                                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                                    <input type="hidden" name="exit_student_id" value="<?php echo $row['user_id']; ?>">
                                                    <button type="button" onclick="confirmExit(<?php echo $row['user_id']; ?>, '<?php echo htmlspecialchars($row['full_name']); ?>')" class="btn btn-danger">
                                                        <i class="bi bi-box-arrow-right"></i> ثبت خروج
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                    <div class="text-center py-5">
                                        <i class="bi bi-house" style="font-size: 3rem; color: #ddd;"></i>
                                        <h5 class="mt-3 text-muted">هیچ دانشجویی در خوابگاه نیست</h5>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- تب گزارشات -->
            <div class="tab-pane fade <?php echo $active_tab == 'reports' ? 'show active' : ''; ?>" 
                 id="reports" role="tabpanel">
                <div class="dashboard-card">
                    <div class="card-header">
                        <i class="bi bi-clock-history"></i> گزارش تردد امروز
                        <span class="badge bg-primary float-start">
                            <?php 
                            echo JDate::now('d F Y');
                            ?>
                        </span>
                        
                        <div class="search-box" style="display: inline-block; width: 250px; float: left; margin-left: 15px;">
                            <input type="text" id="searchReports" class="form-control form-control-sm" 
                                   placeholder="جستجو در گزارشات...">
                            <i class="bi bi-search"></i>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php
                        $today = date('Y-m-d');
                        $stmt = $conn->prepare("SELECT a.*, u.full_name, u.student_id, u.room_number, u.building 
                                               FROM attendance a 
                                               JOIN users u ON a.student_id = u.id 
                                               WHERE DATE(a.entry_time) = ? 
                                               ORDER BY a.entry_time DESC");
                        $stmt->bind_param("s", $today);
                        $stmt->execute();
                        $todayResult = $stmt->get_result();
                        ?>
                        
                        <div class="table-responsive">
                            <table class="table table-hover" id="reportsTable">
                                <thead>
                                    <tr>
                                        <th>نام دانشجو</th>
                                        <th>شماره دانشجویی</th>
                                        <th>اتاق</th>
                                        <th>تاریخ ورود</th>
                                        <th>ساعت ورود</th>
                                        <th>تاریخ خروج</th>
                                        <th>ساعت خروج</th>
                                        <th>مدت اقامت</th>
                                        <th>وضعیت</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($row = $todayResult->fetch_assoc()): 
                                        $duration = '';
                                        $status = $row['exit_time'] ? 'خارج شده' : 'در خوابگاه';
                                        
                                        if($row['exit_time']) {
                                            $entry = new DateTime($row['entry_time'], new DateTimeZone('Asia/Tehran'));
                                            $exit = new DateTime($row['exit_time'], new DateTimeZone('Asia/Tehran'));
                                            $interval = $entry->diff($exit);
                                            $hours = $interval->h;
                                            $minutes = $interval->i;
                                            $days = $interval->d;
                                            
                                            if($days > 0) {
                                                $duration = $days . ' روز و ' . $hours . ' ساعت';
                                            } elseif($hours > 0 && $minutes > 0) {
                                                $duration = $hours . ' ساعت و ' . $minutes . ' دقیقه';
                                            } elseif($hours > 0) {
                                                $duration = $hours . ' ساعت';
                                            } else {
                                                $duration = $minutes . ' دقیقه';
                                            }
                                        }
                                        
                                        $searchText = strtolower(
                                            $row['full_name'] . ' ' . 
                                            $row['student_id'] . ' ' . 
                                            $row['room_number'] . ' ' . 
                                            ($row['building'] ?? '')
                                        );
                                    ?>
                                    <tr data-search="<?php echo htmlspecialchars($searchText); ?>">
                                        <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                                        <td><span class="badge bg-secondary"><?php echo htmlspecialchars($row['student_id']); ?></span></td>
                                        <td>
                                            <?php echo htmlspecialchars($row['room_number']); ?>
                                            <?php if($row['building']): ?>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($row['building']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-info">
                                                <?php 
                                                $timestamp = strtotime($row['entry_time']);
                                                echo JDate::date('Y/m/d', $timestamp);
                                                ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge bg-primary">
                                                <?php 
                                                echo JDate::date('H:i', $timestamp);
                                                ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if($row['exit_time']): ?>
                                                <span class="badge bg-warning">
                                                    <?php 
                                                    $exit_timestamp = strtotime($row['exit_time']);
                                                    echo JDate::date('Y/m/d', $exit_timestamp);
                                                    ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if($row['exit_time']): ?>
                                                <span class="badge bg-danger">
                                                    <?php 
                                                    echo JDate::date('H:i', $exit_timestamp);
                                                    ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($duration) ?: '-'; ?></td>
                                        <td>
                                            <?php if($row['exit_time']): ?>
                                                <span class="outside-badge">خارج شده</span>
                                            <?php else: ?>
                                                <span class="inside-badge">در خوابگاه</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- تب مدیریت اتاق‌ها -->
            <div class="tab-pane fade <?php echo $active_tab == 'rooms' ? 'show active' : ''; ?>" 
                 id="rooms" role="tabpanel">
                <div class="row">
                    <!-- فرم تعریف اتاق جدید -->
                    <div class="col-lg-4">
                        <div class="dashboard-card">
                            <div class="card-header">
                                <i class="bi bi-plus-circle"></i> تعریف اتاق جدید
                            </div>
                            <div class="card-body">
                                <form method="POST" action="">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    <input type="hidden" name="add_room" value="1">
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label">ساختمان *</label>
                                            <input type="text" name="building" class="form-control" required 
                                                   list="buildingList" autocomplete="off">
                                            <datalist id="buildingList">
                                                <option value="ساختمان A">
                                                <option value="ساختمان B">
                                                <option value="ساختمان C">
                                                <option value="ساختمان D">
                                                <option value="ساختمان E">
                                            </datalist>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">شماره اتاق *</label>
                                            <input type="text" name="room_number" class="form-control" required>
                                        </div>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-4">
                                            <label class="form-label">ظرفیت *</label>
                                            <select name="capacity" class="form-select" required>
                                                <option value="1">۱ نفر</option>
                                                <option value="2" selected>۲ نفر</option>
                                                <option value="3">۳ نفر</option>
                                                <option value="4">۴ نفر</option>
                                                <option value="5">۵ نفر</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">جنسیت</label>
                                            <select name="gender" class="form-select">
                                                <option value="male">مرد</option>
                                                <option value="female">زن</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">طبقه</label>
                                            <input type="number" name="floor" class="form-control" min="1" max="10">
                                        </div>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label">نوع اتاق</label>
                                            <select name="room_type" class="form-select">
                                                <option value="standard">استاندارد</option>
                                                <option value="superior">سوپریور</option>
                                                <option value="suite">سوئیت</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">وضعیت</label>
                                            <select name="status" class="form-select">
                                                <option value="active">فعال</option>
                                                <option value="under_maintenance">در حال تعمیر</option>
                                                <option value="reserved">رزرو شده</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">توضیحات</label>
                                        <textarea name="description" class="form-control" rows="2"></textarea>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="bi bi-save"></i> ذخیره اتاق
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <!-- لیست اتاق‌ها -->
                    <div class="col-lg-8">
                        <div class="dashboard-card">
                            <div class="card-header">
                                <i class="bi bi-door-closed"></i> لیست اتاق‌ها
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>ساختمان</th>
                                                <th>شماره اتاق</th>
                                                <th>ظرفیت</th>
                                                <th>اشغال</th>
                                                <th>جنسیت</th>
                                                <th>نوع</th>
                                                <th>وضعیت</th>
                                                <th>عملیات</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $roomsQuery = "SELECT * FROM rooms ORDER BY building, room_number";
                                            $roomsResult = $conn->query($roomsQuery);
                                            
                                            while($room = $roomsResult->fetch_assoc()):
                                                $occupancyRate = calculateOccupancy($room['current_occupancy'], $room['capacity']);
                                                $capacityClass = getCapacityClass($occupancyRate);
                                                
                                                $statusClass = '';
                                                switch($room['status']) {
                                                    case 'active': $statusClass = 'status-active'; break;
                                                    case 'under_maintenance': $statusClass = 'status-inactive'; break;
                                                    case 'reserved': $statusClass = 'status-graduated'; break;
                                                }
                                            ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($room['building']); ?></td>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($room['room_number']); ?></strong>
                                                    <?php if($room['floor']): ?>
                                                        <br><small class="text-muted">طبقه <?php echo htmlspecialchars($room['floor']); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-primary">
                                                        <?php echo htmlspecialchars($room['capacity']); ?> نفر
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="capacity-badge <?php echo $capacityClass; ?>">
                                                        <?php echo htmlspecialchars($room['current_occupancy']) . '/' . htmlspecialchars($room['capacity']); ?>
                                                    </span>
                                                    <?php if($room['current_occupancy'] < $room['capacity']): ?>
                                                        <br>
                                                        <small class="room-available">
                                                            <?php echo htmlspecialchars($room['capacity'] - $room['current_occupancy']); ?> جای خالی
                                                        </small>
                                                    <?php else: ?>
                                                        <br>
                                                        <small class="room-full">اتاق پر است</small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php 
                                                    switch($room['gender']) {
                                                        case 'male': echo '<span class="badge bg-info">مرد</span>'; break;
                                                        case 'female': echo '<span class="badge bg-pink">زن</span>'; break;
                                                        case 'mixed': echo '<span class="badge bg-secondary">مختلط</span>'; break;
                                                    }
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php 
                                                    switch($room['room_type']) {
                                                        case 'standard': echo '<span class="badge bg-secondary">استاندارد</span>'; break;
                                                        case 'superior': echo '<span class="badge bg-warning">سوپریور</span>'; break;
                                                        case 'suite': echo '<span class="badge bg-success">سوئیت</span>'; break;
                                                    }
                                                    ?>
                                                </td>
                                                <td>
                                                    <span class="student-status <?php echo $statusClass; ?>">
                                                        <?php 
                                                        switch($room['status']) {
                                                            case 'active': echo 'فعال'; break;
                                                            case 'under_maintenance': echo 'تعمیر'; break;
                                                            case 'reserved': echo 'رزرو'; break;
                                                        }
                                                        ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-info" 
                                                            onclick="viewRoomDetails(<?php echo $room['id']; ?>)">
                                                        <i class="bi bi-eye"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-warning"
                                                            onclick="editRoom(<?php echo $room['id']; ?>)">
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- تب مدیریت غذا -->
            <div class="tab-pane fade <?php echo $active_tab == 'food' ? 'show active' : ''; ?>" 
                 id="food" role="tabpanel">
                <div class="row">
                    <!-- فرم اضافه کردن غذا -->
                    <div class="col-lg-4">
                        <div class="dashboard-card">
                            <div class="card-header">
                                <i class="bi bi-plus-circle"></i> افزودن غذای جدید
                            </div>
                            <div class="card-body">
                                <form method="POST" action="">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    
                                    <div class="mb-3">
                                        <label class="form-label">نام غذا *</label>
                                        <input type="text" name="food_name" class="form-control" required 
                                               maxlength="100" placeholder="مثال: قیمه نثار + ماست">
                                        <small class="text-muted">حداقل ۳ حرف، حداکثر ۱۰۰ حرف</small>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label">وعده غذایی *</label>
                                            <select name="meal_type" class="form-select" required>
                                                <option value="">انتخاب کنید</option>
                                                <option value="breakfast">صبحانه</option>
                                                <option value="lunch">ناهار</option>
                                                <option value="dinner">شام</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">تاریخ (شمسی) *</label>
                                            <input type="text" name="jalali_date" class="form-control" 
                                                   id="jalaliDatePicker" required
                                                   placeholder="۱۴۰۳/۰۱/۰۱">
                                        </div>
                                    </div>
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label">تعداد (ظرفیت) *</label>
                                            <input type="number" name="quantity" class="form-control" 
                                                   required min="1" max="1000" value="100">
                                            <small class="text-muted">بین ۱ تا ۱۰۰۰</small>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">قیمت (تومان) *</label>
                                            <input type="number" name="price" class="form-control" 
                                                   required min="0" max="1000000" step="1000" value="15000">
                                            <small class="text-muted">بین ۰ تا ۱,۰۰۰,۰۰۰ تومان</small>
                                        </div>
                                    </div>
                                    
                                    <div class="alert alert-info">
                                        <small>
                                            <i class="bi bi-info-circle"></i>
                                            تاریخ باید به صورت شمسی وارد شود (مثال: ۱۴۰۳/۰۱/۰۱)
                                        </small>
                                    </div>
                                    
                                    <button type="submit" name="add_food" class="btn btn-primary w-100">
                                        <i class="bi bi-plus-circle"></i> افزودن غذا به منو
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <!-- لیست غذاهای روز -->
                    <div class="col-lg-8">
                        <div class="dashboard-card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <div>
                                    <i class="bi bi-egg-fried"></i> منوی غذا
                                    <span class="badge bg-primary me-2">
                                        <?php echo JDate::now('d F Y'); ?>
                                    </span>
                                </div>
                                <div class="d-flex">
                                    <div class="input-group me-2" style="width: 200px;">
                                        <input type="text" id="searchFood" class="form-control form-control-sm" 
                                               placeholder="جستجوی غذا...">
                                        <span class="input-group-text">
                                            <i class="bi bi-search"></i>
                                        </span>
                                    </div>
                                    <div class="input-group" style="width: 150px;">
                                        <input type="text" id="filterFoodDate" class="form-control form-control-sm" 
                                               placeholder="تاریخ شمسی">
                                        <span class="input-group-text">
                                            <i class="bi bi-calendar3"></i>
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover" id="foodTable">
                                        <thead>
                                            <tr>
                                                <th>نام غذا</th>
                                                <th>وعده</th>
                                                <th>تاریخ</th>
                                                <th>قیمت</th>
                                                <th>ظرفیت</th>
                                                <th>ثبت شده توسط</th>
                                                <th>عملیات</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $foodQuery = "SELECT fm.*, u.full_name as creator_name 
                                                          FROM food_menu fm 
                                                          LEFT JOIN users u ON fm.created_by = u.id 
                                                          WHERE fm.meal_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                                                          ORDER BY fm.meal_date DESC, 
                                                                   CASE fm.meal_type 
                                                                       WHEN 'breakfast' THEN 1
                                                                       WHEN 'lunch' THEN 2
                                                                       WHEN 'dinner' THEN 3
                                                                   END";
                                            $foodResult = $conn->query($foodQuery);
                                            
                                            while($food = $foodResult->fetch_assoc()):
                                                $jalaliDate = '';
                                                if (class_exists('JDate')) {
                                                    $timestamp = strtotime($food['meal_date']);
                                                    $jalaliDate = JDate::date('Y/m/d', $timestamp);
                                                } else {
                                                    $parts = explode('-', $food['meal_date']);
                                                    if (count($parts) === 3) {
                                                        $jalaliDate = ($parts[0] - 621) . '/' . $parts[1] . '/' . $parts[2];
                                                    }
                                                }
                                                
                                                $mealBadgeClass = '';
                                                switch($food['meal_type']) {
                                                    case 'breakfast': $mealBadgeClass = 'meal-breakfast'; break;
                                                    case 'lunch': $mealBadgeClass = 'meal-lunch'; break;
                                                    case 'dinner': $mealBadgeClass = 'meal-dinner'; break;
                                                }
                                                
                                                $mealTypeText = '';
                                                switch($food['meal_type']) {
                                                    case 'breakfast': $mealTypeText = 'صبحانه'; break;
                                                    case 'lunch': $mealTypeText = 'ناهار'; break;
                                                    case 'dinner': $mealTypeText = 'شام'; break;
                                                }
                                            ?>
                                            <tr data-search="<?php echo htmlspecialchars(strtolower($food['food_name'] . ' ' . $jalaliDate . ' ' . $mealTypeText)); ?>">
                                                <td>
                                                    <strong><?php echo htmlspecialchars($food['food_name']); ?></strong>
                                                </td>
                                                <td>
                                                    <span class="meal-badge <?php echo $mealBadgeClass; ?>">
                                                        <?php echo $mealTypeText; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-secondary">
                                                        <?php echo htmlspecialchars($jalaliDate); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="text-success fw-bold">
                                                        <?php echo number_format($food['price']); ?> تومان
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info">
                                                        <?php echo htmlspecialchars($food['quantity']); ?> پرس
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php echo htmlspecialchars($food['creator_name'] ?? 'سیستم'); ?>
                                                    <br>
                                                    <small class="text-muted">
                                                        <?php 
                                                        if (class_exists('JDate')) {
                                                            $createdTimestamp = strtotime($food['created_at']);
                                                            echo JDate::date('H:i', $createdTimestamp);
                                                        } else {
                                                            echo date('H:i', strtotime($food['created_at']));
                                                        }
                                                        ?>
                                                    </small>
                                                </td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <button type="button" class="btn btn-sm btn-warning" 
                                                                onclick="editFood(<?php echo $food['id']; ?>)">
                                                            <i class="bi bi-pencil"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-sm btn-danger" 
                                                                onclick="deleteFood(<?php echo $food['id']; ?>, '<?php echo htmlspecialchars($food['food_name'], ENT_QUOTES); ?>')">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="card-footer">
                                <small class="text-muted">
                                    <i class="bi bi-info-circle"></i>
                                    غذاهای ۷ روز اخیر نمایش داده می‌شوند
                                </small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- مودال‌ها -->
    <!-- مودال ویرایش دانشجو -->
    <div class="modal fade" id="editStudentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="bi bi-pencil"></i> ویرایش اطلاعات دانشجو</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="edit_student_id" id="edit_student_id">
                        <input type="hidden" name="edit_room_number" id="edit_room_number">
                        <input type="hidden" name="edit_building" id="edit_building">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">نام و نام خانوادگی</label>
                                <input type="text" name="edit_full_name" id="edit_full_name" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">وضعیت</label>
                                <select name="edit_status" id="edit_status" class="form-select">
                                    <option value="active">فعال</option>
                                    <option value="inactive">غیرفعال</option>
                                    <option value="graduated">فارغ التحصیل</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">اتاق</label>
                            <select name="edit_room_id" id="edit_room_id" class="form-select" onchange="showEditRoomInfo()">
                                <option value="">انتخاب کنید...</option>
                                <?php
                                $allRooms = $conn->query("SELECT * FROM rooms WHERE status = 'active' ORDER BY building, room_number");
                                while($room = $allRooms->fetch_assoc()):
                                    $roomInfo = htmlspecialchars("{$room['building']} - اتاق {$room['room_number']} ({$room['current_occupancy']}/{$room['capacity']})");
                                ?>
                                <option value="<?php echo $room['id']; ?>" 
                                        data-capacity="<?php echo $room['capacity']; ?>"
                                        data-occupancy="<?php echo $room['current_occupancy']; ?>">
                                    <?php echo $roomInfo; ?>
                                </option>
                                <?php endwhile; ?>
                            </select>
                            <small class="text-muted" id="editRoomInfo"></small>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">تلفن همراه</label>
                                <input type="tel" name="edit_phone" id="edit_phone" class="form-control" pattern="09[0-9]{9}">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">ایمیل</label>
                                <input type="email" name="edit_email" id="edit_email" class="form-control">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                        <button type="submit" name="edit_student" class="btn btn-primary">ذخیره تغییرات</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- مودال تغییر اتاق -->
    <div class="modal fade" id="changeRoomModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="bi bi-house-door"></i> تغییر اتاق دانشجو</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="change_room_student_id" id="change_room_student_id">
                        
                        <div class="mb-3">
                            <label class="form-label">دانشجو</label>
                            <input type="text" id="change_room_student_name" class="form-control" disabled>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">اتاق فعلی</label>
                                <input type="text" id="current_room" class="form-control" disabled>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">ساختمان فعلی</label>
                                <input type="text" id="current_building" class="form-control" disabled>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">اتاق جدید *</label>
                            <select name="new_room_id" class="form-select" required id="new_room_select" onchange="showNewRoomInfo()">
                                <option value="">انتخاب کنید...</option>
                                <?php
                                $availableRooms = getAvailableRooms();
                                while($room = $availableRooms->fetch_assoc()):
                                    $roomInfo = htmlspecialchars("{$room['building']} - اتاق {$room['room_number']} ({$room['current_occupancy']}/{$room['capacity']})");
                                ?>
                                <option value="<?php echo $room['id']; ?>"
                                        data-capacity="<?php echo $room['capacity']; ?>"
                                        data-occupancy="<?php echo $room['current_occupancy']; ?>">
                                    <?php echo $roomInfo; ?>
                                </option>
                                <?php endwhile; ?>
                            </select>
                            <small class="text-muted" id="newRoomInfo"></small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                        <button type="submit" name="change_room" class="btn btn-primary">تغییر اتاق</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- مودال حذف دانشجو -->
    <div class="modal fade" id="deleteStudentModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="bi bi-trash"></i> حذف دانشجو</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="delete_student_id" id="delete_student_id">
                        
                        <div class="alert alert-danger">
                            <i class="bi bi-exclamation-triangle"></i>
                            <strong>هشدار!</strong> آیا از حذف دانشجوی زیر مطمئن هستید؟
                        </div>
                        
                        <div class="text-center mb-3">
                            <h5 id="delete_student_name"></h5>
                        </div>
                        
                        <div class="alert alert-warning">
                            <small>
                                <i class="bi bi-info-circle"></i>
                                توجه: این عمل غیرقابل بازگشت است و تمام اطلاعات دانشجو حذف می‌شود.
                            </small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                        <button type="submit" name="delete_student" class="btn btn-danger">حذف دانشجو</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- JavaScript -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // تابع تأیید خروج
        function confirmExit(userId, studentName) {
            if (confirm('آیا از ثبت خروج دانشجوی "' + studentName + '" مطمئن هستید؟')) {
                document.getElementById('exitForm' + userId).submit();
            }
        }
        
        // بارگذاری اتاق‌ها بر اساس فیلتر
        function loadRooms() {
            const gender = document.getElementById('genderSelect').value;
            const building = document.getElementById('filterBuilding').value;
            const capacity = document.getElementById('filterCapacity').value;
            const roomSelect = document.getElementById('roomSelect');
            
            if (!gender) {
                roomSelect.innerHTML = '<option value="">ابتدا جنسیت را انتخاب کنید</option>';
                return;
            }
            
            roomSelect.innerHTML = '<option value="">در حال بارگذاری...</option>';
            
            let url = 'get_rooms.php?gender=' + encodeURIComponent(gender);
            if (building) url += '&building=' + encodeURIComponent(building);
            if (capacity) url += '&capacity=' + encodeURIComponent(capacity);
            
            fetch(url)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('خطا در دریافت داده‌ها');
                    }
                    return response.json();
                })
                .then(data => {
                    roomSelect.innerHTML = '';
                    
                    if (data.length === 0) {
                        roomSelect.innerHTML = '<option value="">اتاقی یافت نشد</option>';
                        return;
                    }
                    
                    data.forEach(room => {
                        const option = document.createElement('option');
                        option.value = room.id;
                        option.textContent = room.room_info;
                        option.setAttribute('data-capacity', room.capacity);
                        option.setAttribute('data-occupancy', room.current_occupancy);
                        option.setAttribute('data-available', room.available);
                        roomSelect.appendChild(option);
                    });
                    
                    showRoomInfo();
                })
                .catch(error => {
                    console.error('Error:', error);
                    roomSelect.innerHTML = '<option value="">خطا در بارگذاری</option>';
                });
        }
        
        // نمایش اطلاعات اتاق انتخاب شده
        function showRoomInfo() {
            const select = document.getElementById('roomSelect');
            const infoDiv = document.getElementById('roomInfo');
            const selectedOption = select.options[select.selectedIndex];
            
            if (selectedOption && selectedOption.value) {
                const capacity = selectedOption.getAttribute('data-capacity');
                const occupancy = selectedOption.getAttribute('data-occupancy');
                const available = selectedOption.getAttribute('data-available');
                
                infoDiv.innerHTML = `
                    <span class="text-success">
                        <i class="bi bi-check-circle"></i> ظرفیت: ${capacity} نفر | اشغال: ${occupancy} نفر | خالی: ${available} نفر
                    </span>
                `;
            } else {
                infoDiv.innerHTML = '';
            }
        }
        
        // نمایش اطلاعات اتاق در ویرایش
        function showEditRoomInfo() {
            const select = document.getElementById('edit_room_id');
            const infoDiv = document.getElementById('editRoomInfo');
            const selectedOption = select.options[select.selectedIndex];
            
            if (selectedOption.value) {
                const capacity = selectedOption.getAttribute('data-capacity');
                const occupancy = selectedOption.getAttribute('data-occupancy');
                const available = capacity - occupancy;
                
                infoDiv.innerHTML = `
                    <span class="text-success">
                        <i class="bi bi-info-circle"></i> ظرفیت: ${capacity} نفر | اشغال: ${occupancy} نفر | خالی: ${available} نفر
                    </span>
                `;
            } else {
                infoDiv.innerHTML = '';
            }
        }
        
        // نمایش اطلاعات اتاق جدید در تغییر اتاق
        function showNewRoomInfo() {
            const select = document.getElementById('new_room_select');
            const infoDiv = document.getElementById('newRoomInfo');
            const selectedOption = select.options[select.selectedIndex];
            
            if (selectedOption.value) {
                const capacity = selectedOption.getAttribute('data-capacity');
                const occupancy = selectedOption.getAttribute('data-occupancy');
                const available = capacity - occupancy;
                
                infoDiv.innerHTML = `
                    <span class="text-success">
                        <i class="bi bi-info-circle"></i> ظرفیت: ${capacity} نفر | اشغال: ${occupancy} نفر | خالی: ${available} نفر
                    </span>
                `;
            } else {
                infoDiv.innerHTML = '';
            }
        }
        
        // تابع انتخاب دانشجو برای ثبت ورود
        function selectStudentForEntry(studentId, studentName) {
            document.getElementById('selected_student_id').value = studentId;
            document.getElementById('selectedStudentName').textContent = studentName;
            
            const studentItem = document.querySelector(`.selectable-student[data-id="${studentId}"]`);
            if (studentItem) {
                const details = studentItem.querySelector('small').textContent;
                document.getElementById('selectedStudentDetails').textContent = details;
            }
            
            document.getElementById('selectedStudentInfo').style.display = 'block';
            document.getElementById('selectedStudentInfo').scrollIntoView({ behavior: 'smooth' });
        }
        
        // تابع پاک کردن انتخاب دانشجو
        function clearSelectedStudent() {
            document.getElementById('selected_student_id').value = '';
            document.getElementById('selectedStudentInfo').style.display = 'none';
            document.getElementById('searchEntryStudents').value = '';
            document.getElementById('searchEntryStudents').focus();
            
            const items = document.querySelectorAll('#outsideStudentsList .selectable-student');
            items.forEach(item => {
                item.style.display = '';
            });
        }
        
        // تابع ویرایش دانشجو
        function editStudent(id, fullName, roomId, roomNumber, building, phone, email, status) {
            document.getElementById('edit_student_id').value = id;
            document.getElementById('edit_full_name').value = fullName;
            document.getElementById('edit_room_id').value = roomId;
            document.getElementById('edit_room_number').value = roomNumber;
            document.getElementById('edit_building').value = building;
            document.getElementById('edit_phone').value = phone || '';
            document.getElementById('edit_email').value = email || '';
            document.getElementById('edit_status').value = status;
            
            if (roomId) {
                setTimeout(() => {
                    const select = document.getElementById('edit_room_id');
                    select.value = roomId;
                    showEditRoomInfo();
                }, 100);
            }
        }
        
        // تابع تغییر اتاق
        function changeRoom(id, fullName, roomId, roomNumber, building) {
            document.getElementById('change_room_student_id').value = id;
            document.getElementById('change_room_student_name').value = fullName;
            document.getElementById('current_room').value = roomNumber;
            document.getElementById('current_building').value = building || '';
            
            loadAvailableRooms(id);
        }
        
        // بارگذاری اتاق‌های موجود برای تغییر
        function loadAvailableRooms(studentId) {
            fetch('get_available_rooms.php?student_id=' + studentId)
                .then(response => response.json())
                .then(data => {
                    const select = document.getElementById('new_room_select');
                    select.innerHTML = '<option value="">انتخاب کنید...</option>';
                    
                    data.forEach(room => {
                        const option = document.createElement('option');
                        option.value = room.id;
                        option.textContent = room.room_info;
                        option.setAttribute('data-capacity', room.capacity);
                        option.setAttribute('data-occupancy', room.current_occupancy);
                        select.appendChild(option);
                    });
                });
        }
        
        // تابع حذف دانشجو
        function deleteStudent(id, fullName) {
            document.getElementById('delete_student_id').value = id;
            document.getElementById('delete_student_name').textContent = fullName;
        }
        
        // تابع ویرایش غذا
        function editFood(foodId) {
            window.open('edit_food.php?id=' + foodId, '_blank');
        }
        
        // تابع حذف غذا
        function deleteFood(foodId, foodName) {
            if (confirm('آیا از حذف غذا "' + foodName + '" مطمئن هستید؟')) {
                fetch('delete_food.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'csrf_token=' + encodeURIComponent('<?php echo $_SESSION['csrf_token']; ?>') + 
                          '&food_id=' + foodId
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert(data.message);
                        location.reload();
                    } else {
                        alert(data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('خطا در حذف غذا');
                });
            }
        }
        
        // جستجوی دانشجویان
        document.getElementById('searchStudents').addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = document.querySelectorAll('#studentsTable tbody tr');
            
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchTerm) ? '' : 'none';
            });
        });
        
        // جستجو در لیست دانشجویان خارج از خوابگاه
        document.getElementById('searchEntryStudents').addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            const items = document.querySelectorAll('#outsideStudentsList .selectable-student');
            
            items.forEach(item => {
                const searchData = item.getAttribute('data-search') || '';
                if (searchData.includes(searchTerm)) {
                    item.style.display = '';
                } else {
                    item.style.display = 'none';
                }
            });
        });
        
        // جستجو در گزارشات
        document.getElementById('searchReports').addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = document.querySelectorAll('#reportsTable tbody tr');
            
            rows.forEach(row => {
                const searchData = row.getAttribute('data-search') || '';
                if (searchData.includes(searchTerm)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });
        
        // جستجو در دانشجویان داخل خوابگاه
        document.getElementById('searchInsideStudents').addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            const items = document.querySelectorAll('#insideStudentsList .student-item');
            
            items.forEach(item => {
                const text = item.textContent.toLowerCase();
                item.style.display = text.includes(searchTerm) ? '' : 'none';
            });
        });
        
        // جستجو در لیست غذاها
        document.getElementById('searchFood').addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = document.querySelectorAll('#foodTable tbody tr');
            
            rows.forEach(row => {
                const searchData = row.getAttribute('data-search') || '';
                if (searchData.includes(searchTerm)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });
        
        // فیلتر بر اساس تاریخ غذا
        document.getElementById('filterFoodDate').addEventListener('keyup', function() {
            const dateTerm = this.value.replace(/\D/g, '');
            const rows = document.querySelectorAll('#foodTable tbody tr');
            
            rows.forEach(row => {
                const searchData = row.getAttribute('data-search') || '';
                if (dateTerm === '' || searchData.includes(dateTerm)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });
        
        // تابع دریافت تاریخ امروز به شمسی
        function getTodayJalali() {
            const today = new Date();
            const year = today.getFullYear() - 621;
            const month = String(today.getMonth() + 1).padStart(2, '0');
            const day = String(today.getDate()).padStart(2, '0');
            return year + '/' + month + '/' + day;
        }
        
        // تنظیم event listeners
        document.getElementById('genderSelect').addEventListener('change', loadRooms);
        document.getElementById('filterBuilding').addEventListener('change', loadRooms);
        document.getElementById('filterCapacity').addEventListener('change', loadRooms);
        document.getElementById('roomSelect').addEventListener('change', showRoomInfo);
        
        // تابع به‌روزرسانی کامل تاریخ و زمان
        function updateDateTime() {
            const now = new Date();
            
            // به‌روزرسانی ساعت
            const timeElements = document.querySelectorAll('#current-time');
            timeElements.forEach(el => {
                const hours = now.getHours().toString().padStart(2, '0');
                const minutes = now.getMinutes().toString().padStart(2, '0');
                const currentTime = hours + ':' + minutes;
                
                if (el.textContent !== currentTime) {
                    el.textContent = currentTime;
                }
            });
            
            // به‌روزرسانی تاریخ
            const dateElement = document.getElementById('persian-date');
            if (dateElement) {
                const lastUpdate = parseInt(dateElement.dataset.lastUpdate) || 0;
                const currentHour = now.getHours();
                
                if (currentHour === 0 || (now.getTime() - lastUpdate > 24 * 60 * 60 * 1000)) {
                    fetch('?get_current_date=1&_=' + now.getTime())
                        .then(response => response.text())
                        .then(data => {
                            if (data && data.trim() !== '') {
                                dateElement.textContent = data;
                                dateElement.dataset.lastUpdate = now.getTime();
                            }
                        })
                        .catch(error => console.error('Error updating date:', error));
                }
            }
        }
        
        // فعال‌سازی تب‌ها و datepicker
        document.addEventListener('DOMContentLoaded', function() {
            loadRooms();
            
            updateDateTime();
            setInterval(updateDateTime, 60000);
            
            setInterval(() => {
                const dateElement = document.getElementById('persian-date');
                if (dateElement) {
                    fetch('?get_current_date=1&_=' + Date.now())
                        .then(response => response.text())
                        .then(date => {
                            if (date) {
                                dateElement.textContent = date;
                                dateElement.dataset.lastUpdate = Date.now();
                            }
                        });
                }
            }, 21600000);
            
            // تنظیم تاریخ امروز در datepicker
            const todayJalali = getTodayJalali();
            document.getElementById('jalaliDatePicker').value = todayJalali;
            
            if (document.getElementById('attendance').classList.contains('active')) {
                document.getElementById('searchEntryStudents').focus();
            }
        });
        
        // تابع نمایش جزئیات اتاق
        function viewRoomDetails(roomId) {
            fetch('room_details.php?id=' + roomId)
                .then(response => response.text())
                .then(html => {
                    const modal = new bootstrap.Modal(document.getElementById('roomDetailsModal'));
                    document.getElementById('roomDetailsContent').innerHTML = html;
                    modal.show();
                });
        }
        
        // تابع ویرایش اتاق
        function editRoom(roomId) {
            fetch('edit_room.php?id=' + roomId)
                .then(response => response.text())
                .then(html => {
                    const modal = new bootstrap.Modal(document.getElementById('editRoomModal'));
                    document.getElementById('editRoomContent').innerHTML = html;
                    modal.show();
                });
        }
    </script>
    
    <!-- مودال جزئیات اتاق -->
    <div class="modal fade" id="roomDetailsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-door-closed"></i> جزئیات اتاق</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="roomDetailsContent">
                    <!-- محتوا از طریق AJAX لود می‌شود -->
                </div>
            </div>
        </div>
    </div>
    
    <!-- مودال ویرایش اتاق -->
    <div class="modal fade" id="editRoomModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-pencil"></i> ویرایش اتاق</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="editRoomContent">
                    <!-- محتوا از طریق AJAX لود می‌شود -->
                </div>
            </div>
        </div>
    </div>
</body>
</html>