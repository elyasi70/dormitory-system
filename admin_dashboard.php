<?php
require_once 'config.php';
checkRole(['admin']);

// ============ TIMEZONE SETTINGS ============
date_default_timezone_set('Asia/Tehran');
ini_set('date.timezone', 'Asia/Tehran');

if ($conn) {
    $conn->query("SET time_zone = '+03:30'");
}

// ============ HANDLE AJAX DATE REQUEST ============
if (isset($_GET['get_current_date']) && $_GET['get_current_date'] == '1') {
    header('Content-Type: text/plain; charset=utf-8');
    echo JDate::now('l d F Y');
    exit();
}
// ============ END AJAX HANDLER ============

$current_timestamp = time();

// ============ بررسی پیام‌های نشست ============
$success_message = '';
$error_message = '';
$active_tab = 'dashboard'; // تب پیش‌فرض

// بررسی پیام موفقیت از session
if (isset($_SESSION['success'])) {
    $success_message = $_SESSION['success'];
    unset($_SESSION['success']); // حذف پیام بعد از نمایش
}

// بررسی پیام خطا از session
if (isset($_SESSION['error'])) {
    $error_message = $_SESSION['error'];
    unset($_SESSION['error']); // حذف پیام بعد از نمایش
}

// بررسی تب فعال از session
if (isset($_SESSION['active_tab'])) {
    $active_tab = $_SESSION['active_tab'];
    unset($_SESSION['active_tab']); // حذف بعد از استفاده
}

// همچنین بررسی از پارامتر GET (برای سازگاری)
if (isset($_GET['tab'])) {
    $valid_tabs = ['dashboard', 'reports', 'users', 'food-menu', 'add-food', 'tickets'];
    if (in_array($_GET['tab'], $valid_tabs)) {
        $active_tab = $_GET['tab'];
    }
}

// ============ آماده کردن آمار با prepared statements ============
$openTicketsCount = getOpenTicketsCount();
$studentCount = 0;
$todayFood = 0;
$todayAttendance = 0;
$insideCount = 0;

// آمار دانشجویان
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM users WHERE role = 'student'");
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        $studentCount = $result->fetch_assoc()['count'];
    }
    $stmt->close();
}

// آمار غذاهای امروز
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM food_menu WHERE DATE(meal_date) = CURDATE()");
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        $todayFood = $result->fetch_assoc()['count'];
    }
    $stmt->close();
}

// آمار تردد امروز
$stmt = $conn->prepare("SELECT COUNT(DISTINCT student_id) as count FROM attendance WHERE DATE(entry_time) = CURDATE()");
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        $todayAttendance = $result->fetch_assoc()['count'];
    }
    $stmt->close();
}

// آمار دانشجویان داخل خوابگاه
$stmt = $conn->prepare("SELECT COUNT(DISTINCT student_id) as count FROM attendance WHERE exit_time IS NULL");
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        $insideCount = $result->fetch_assoc()['count'];
    }
    $stmt->close();
}

// ============ ایجاد لیست‌های کشویی برای تاریخ شمسی ============
$jalali_date = JDate::now('Y/m/d');
$jalali_parts = explode('/', $jalali_date);
$current_year = intval($jalali_parts[0]);
$current_month = intval($jalali_parts[1]);
$current_day = intval($jalali_parts[2]);

// لیست سال‌ها (از 1400 تا 1410)
$years = [];
for ($year = 1400; $year <= 1410; $year++) {
    $years[] = $year;
}

// لیست ماه‌های شمسی
$months = [
    1 => 'فروردین',
    2 => 'اردیبهشت',
    3 => 'خرداد',
    4 => 'تیر',
    5 => 'مرداد',
    6 => 'شهریور',
    7 => 'مهر',
    8 => 'آبان',
    9 => 'آذر',
    10 => 'دی',
    11 => 'بهمن',
    12 => 'اسفند'
];

// لیست روزهای ماه (حداکثر 31 روز)
$days = [];
for ($day = 1; $day <= 31; $day++) {
    $days[] = $day;
}
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>پنل مدیریت خوابگاه</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/vazirmatn@33.003/font.css">
    <style>
        /* استایل‌های جدید برای نمایش قیمت و تعداد غذا */
        .food-price-badge {
            background: linear-gradient(135deg, #FF9800 0%, #F57C00 100%);
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            display: inline-block;
        }
        
        .food-free-badge {
            background: linear-gradient(135deg, #4CAF50 0%, #2E7D32 100%);
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            display: inline-block;
        }
        
        .food-quantity {
            font-weight: bold;
            font-size: 14px;
            padding: 3px 8px;
            border-radius: 12px;
            display: inline-block;
        }
        
        .quantity-high {
            background-color: #d4edda;
            color: #155724;
        }
        
        .quantity-medium {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .quantity-low {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .quantity-zero {
            background-color: #dc3545;
            color: white;
        }
        
        /* استایل‌های جدید برای فرم افزودن غذا */
        .price-input-group {
            position: relative;
        }
        
        .price-input-group .input-group-text {
            border-right: 0;
            border-left: 2px solid #e0e0e0;
            background: #f8f9fa;
        }
        
        /* بقیه استایل‌ها همانند قبل */
        * {
            font-family: 'Vazirmatn', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background-color: #f8f9fa;
        }
        
        .sidebar {
            background: linear-gradient(180deg, #667eea 0%, #764ba2 100%);
            color: white;
            height: 100vh;
            position: fixed;
            right: 0;
            top: 0;
            width: 250px;
            padding-top: 20px;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
            z-index: 1000;
        }
        
        .sidebar-header {
            padding: 0 20px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 20px;
        }
        
        .sidebar-header h4 {
            color: white;
            font-weight: bold;
            margin: 0;
        }
        
        .nav-link {
            color: rgba(255, 255, 255, 0.8);
            padding: 12px 20px;
            margin: 5px 10px;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .nav-link:hover, .nav-link.active {
            color: white;
            background: rgba(255, 255, 255, 0.1);
        }
        
        .nav-link i {
            margin-left: 10px;
        }
        
        .main-content {
            margin-right: 250px;
            padding: 20px;
        }
        
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .date-display {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: bold;
        }
        
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.08);
            margin-bottom: 20px;
            transition: transform 0.3s;
        }
        
        .card:hover {
            transform: translateY(-5px);
        }
        
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-bottom: 2px solid #f0f0f0;
            font-weight: bold;
            color: white;
            padding: 15px 20px;
            border-radius: 10px 10px 0 0 !important;
        }
        
        .card-body {
            padding: 20px;
        }
        
        .table {
            margin-bottom: 0;
        }
        
        .table th {
            border-top: none;
            background-color: #f8f9fa;
            font-weight: 600;
            color: #495057;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 10px 25px;
            border-radius: 8px;
            font-weight: bold;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }
        
        .status-present {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-absent {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .form-control {
            border-radius: 8px;
            border: 2px solid #e0e0e0;
            padding: 10px 15px;
            transition: all 0.3s;
        }
        
        .form-control:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .alert {
            border-radius: 8px;
            border: none;
        }
        
        /* استایل جدید برای جدول کاربران */
        .user-actions .btn {
            padding: 5px 10px;
            margin-left: 5px;
            font-size: 12px;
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
        
        /* استایل برای Tab ها - ساده شده */
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
            animation: fadeIn 0.3s ease-in-out;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        /* استایل جدید برای چیدمان افقی تاریخ */
        .date-select-horizontal {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .date-select-horizontal .date-field {
            flex: 1;
        }
        
        .date-select-horizontal .form-label {
            font-size: 12px;
            margin-bottom: 5px;
            color: #666;
        }
        
        .date-preview-box {
            background-color: #f8f9fa;
            border: 2px dashed #667eea;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
            margin-top: 15px;
            font-size: 18px;
            font-weight: bold;
            color: #333;
            direction: rtl;
        }
        
        .date-separator {
            color: #667eea;
            font-weight: bold;
            font-size: 20px;
            margin-top: 25px;
        }
        
        /* استایل دکمه خروج */
        .logout-btn {
            position: absolute;
            bottom: 20px;
            right: 20px;
            left: 20px;
        }
        
        /* استایل پیام موفقیت */
        .success-message {
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            padding: 15px 30px;
            border-radius: 50px;
            box-shadow: 0 5px 20px rgba(40, 167, 69, 0.3);
            z-index: 9999;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: slideDown 0.5s ease-out, fadeOut 0.5s ease-in 4s forwards;
            max-width: 500px;
            text-align: center;
            font-weight: bold;
        }
        
        .success-message i {
            font-size: 24px;
        }
        
        /* استایل پیام خطا */
        .error-message {
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
            color: white;
            padding: 15px 30px;
            border-radius: 50px;
            box-shadow: 0 5px 20px rgba(220, 53, 69, 0.3);
            z-index: 9999;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: slideDown 0.5s ease-out, fadeOut 0.5s ease-in 5s forwards;
            max-width: 500px;
            text-align: center;
            font-weight: bold;
        }
        
        .error-message i {
            font-size: 24px;
        }
        
        @keyframes slideDown {
            from {
                top: -100px;
                opacity: 0;
            }
            to {
                top: 20px;
                opacity: 1;
            }
        }
        
        @keyframes fadeOut {
            from {
                opacity: 1;
            }
            to {
                opacity: 0;
                visibility: hidden;
            }
        }
        
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
                margin-bottom: 20px;
            }
            
            .main-content {
                margin-right: 0;
            }
            
            .user-actions {
                display: flex;
                flex-direction: column;
                gap: 5px;
            }
            
            .user-actions .btn {
                margin: 2px 0;
                width: 100%;
            }
            
            .date-select-horizontal {
                flex-direction: column;
            }
            
            .date-separator {
                display: none;
            }
            
            .logout-btn {
                position: relative;
                bottom: auto;
                margin-top: 20px;
            }
            
            .success-message,
            .error-message {
                width: 90%;
                padding: 12px 20px;
                font-size: 14px;
                top: 10px;
            }
        }
    </style>
</head>
<body>
    <!-- نمایش پیام موفقیت -->
    <?php if (!empty($success_message)): ?>
    <div class="success-message" id="successMessage">
        <i class="bi bi-check-circle-fill"></i>
        <span><?php echo htmlspecialchars($success_message); ?></span>
    </div>
    <?php endif; ?>

    <!-- نمایش پیام خطا -->
    <?php if (!empty($error_message)): ?>
    <div class="error-message" id="errorMessage">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <span><?php echo htmlspecialchars($error_message); ?></span>
    </div>
    <?php endif; ?>
    
    <div class="sidebar">
        <div class="sidebar-header">
            <h4><i class="bi bi-building"></i> مدیریت خوابگاه</h4>
            <small>پنل مدیر سیستم</small>
        </div>
        
        <nav class="nav flex-column">
            <a class="nav-link <?php echo $active_tab == 'dashboard' ? 'active' : ''; ?>" href="?tab=dashboard">
                <i class="bi bi-speedometer2"></i> داشبورد
            </a>
            <a class="nav-link <?php echo $active_tab == 'reports' ? 'active' : ''; ?>" href="?tab=reports">
                <i class="bi bi-clipboard-data"></i> گزارشات تردد
            </a>
            <a class="nav-link <?php echo $active_tab == 'users' ? 'active' : ''; ?>" href="?tab=users">
                <i class="bi bi-people"></i> مدیریت کاربران
            </a>
            <a class="nav-link <?php echo $active_tab == 'food-menu' ? 'active' : ''; ?>" href="?tab=food-menu">
                <i class="bi bi-egg-fried"></i> منوی غذا
            </a>
            <a class="nav-link <?php echo $active_tab == 'add-food' ? 'active' : ''; ?>" href="?tab=add-food">
                <i class="bi bi-plus-circle"></i> افزودن غذا
            </a>
            <a class="nav-link <?php echo $active_tab == 'tickets' ? 'active' : ''; ?>" href="?tab=tickets">
                <i class="bi bi-ticket-detailed"></i> مدیریت تیکت‌ها
                <?php
                $openTicketsCount = getOpenTicketsCount();
                if ($openTicketsCount > 0): ?>
                    <span class="badge bg-danger rounded-pill" style="font-size: 10px;">
                        <?php echo $openTicketsCount; ?>
                    </span>
                <?php endif; ?>
            </a>
        </nav>
        
        <div class="logout-btn">
            <a href="logout.php" class="btn btn-outline-light w-100">
                <i class="bi bi-box-arrow-left"></i> خروج
            </a>
        </div>
    </div>
    
    <div class="main-content">
        <div class="header">
            <div>
                <h4 class="mb-2" style="color: white; font-weight: 600;font-family: Titr;">
                    خوش آمدید ،  
                    <strong style="color: #e4b10aff; font-weight: 800; font-size:30px;font-family: Titr;">
                        <?php echo htmlspecialchars($_SESSION['full_name']); ?>
                    </strong>
                </h4>
                <p class="mb-0" style="color: rgba(255,255,255,0.9);font-family: Titr;">
                    نقش: مدیر سیستم
                </p>
            </div>
            <div class="date-display">
                <i class="bi bi-calendar3"></i>
                <span id="persian-date">
                    <?php echo JDate::date('l d F Y', $current_timestamp); ?>
                </span>
                - 
                <small id="current-time">
                    <?php echo JDate::date('H:i', $current_timestamp); ?>
                </small>
            </div>
        </div>
        
        <!-- محتوای اصلی با Tab ها - ساده شده -->
        
        <!-- داشبورد -->
        <div id="dashboard" class="tab-content <?php echo $active_tab == 'dashboard' ? 'active' : ''; ?>">
            <div class="row">
                <!-- کارت‌های آمار سریع -->
                <div class="col-md-3 col-sm-6 mb-3">
                    <div class="card text-white bg-primary">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="card-title"><?php echo $studentCount; ?></h5>
                                    <p class="card-text mb-0">دانشجو</p>
                                </div>
                                <i class="bi bi-people fs-1 opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6 mb-3">
                    <div class="card text-white bg-success">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="card-title"><?php echo $todayFood; ?></h5>
                                    <p class="card-text mb-0">غذای امروز</p>
                                </div>
                                <i class="bi bi-egg-fried fs-1 opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6 mb-3">
                    <div class="card text-white bg-warning">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="card-title"><?php echo $todayAttendance; ?></h5>
                                    <p class="card-text mb-0">تردد امروز</p>
                                </div>
                                <i class="bi bi-door-open fs-1 opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6 mb-3">
                    <div class="card text-white bg-info">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="card-title"><?php echo $insideCount; ?></h5>
                                    <p class="card-text mb-0">در خوابگاه</p>
                                </div>
                                <i class="bi bi-house-door fs-1 opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <i class="bi bi-info-circle"></i> راهنمای سریع
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="alert alert-info">
                                        <h5><i class="bi bi-clipboard-data"></i> گزارشات</h5>
                                        <p class="mb-0">برای مشاهده گزارشات تردد دانشجویان از منوی سمت راست استفاده کنید</p>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="alert alert-success">
                                        <h5><i class="bi bi-people"></i> کاربران</h5>
                                        <p class="mb-0">مدیریت کاربران سیستم و دانشجویان</p>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="alert alert-warning">
                                        <h5><i class="bi bi-egg-fried"></i> غذا</h5>
                                        <p class="mb-0">مدیریت منوی غذا و افزودن وعده‌های جدید</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- گزارشات تردد -->
        <div id="reports" class="tab-content <?php echo $active_tab == 'reports' ? 'active' : ''; ?>">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div>
                        <i class="bi bi-clipboard-data"></i> گزارشات تردد دانشجویان
                    </div>
                    <div class="btn-group" role="group">
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="filterReports('today')">
                            امروز
                        </button>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="filterReports('week')">
                            هفته جاری
                        </button>
                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="filterReports('all')">
                            همه
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <?php
                    $reportQuery = "SELECT a.*, u.full_name, u.student_id, u.room_number 
                                   FROM attendance a 
                                   JOIN users u ON a.student_id = u.id 
                                   ORDER BY a.entry_time DESC 
                                   LIMIT 15";
                    $stmt = $conn->prepare($reportQuery);
                    $stmt->execute();
                    $reportResult = $stmt->get_result();
                    ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>نام دانشجو</th>
                                    <th>شماره دانشجویی</th>
                                    <th>اتاق</th>
                                    <th>ورود</th>
                                    <th>خروج</th>
                                    <th>وضعیت</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($reportResult && $reportResult->num_rows > 0): 
                                    while($row = $reportResult->fetch_assoc()): 
                                        $status = $row['exit_time'] ? 'خارج شده' : 'در خوابگاه';
                                        $statusClass = $row['exit_time'] ? 'status-absent' : 'status-present';
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                                    <td><span class="badge bg-secondary"><?php echo htmlspecialchars($row['student_id']); ?></span></td>
                                    <td><?php echo htmlspecialchars($row['room_number']); ?></td>
                                    <td>
                                        <?php 
                                        $entry_timestamp = strtotime($row['entry_time']);
                                        echo JDate::date('H:i - Y/m/d', $entry_timestamp);
                                        ?>
                                    </td>
                                    <td>
                                        <?php 
                                        if ($row['exit_time']) {
                                            $exit_timestamp = strtotime($row['exit_time']);
                                            echo JDate::date('H:i - Y/m/d', $exit_timestamp);
                                        } else {
                                            echo '-';
                                        }
                                        ?>
                                    </td>
                                    <td><span class="badge <?php echo $statusClass == 'status-present' ? 'bg-success' : 'bg-danger'; ?>"><?php echo $status; ?></span></td>
                                </tr>
                                <?php endwhile; ?>
                                <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-3">
                                        <i class="bi bi-clipboard-x"></i> گزارشی یافت نشد
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- مدیریت کاربران -->
        <div id="users" class="tab-content <?php echo $active_tab == 'users' ? 'active' : ''; ?>">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div>
                        <i class="bi bi-people"></i> مدیریت کاربران
                    </div>
                    <a href="add_user.php" class="btn btn-primary btn-sm">
                        <i class="bi bi-person-plus"></i> افزودن کاربر
                    </a>
                </div>
                <div class="card-body">
                    <?php
                    $usersQuery = "SELECT id, username, full_name, student_id, role, status, created_at 
                                  FROM users 
                                  ORDER BY created_at DESC 
                                  LIMIT 10";
                    $stmt = $conn->prepare($usersQuery);
                    $stmt->execute();
                    $usersResult = $stmt->get_result();
                    ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>نام کاربری</th>
                                    <th>نام کامل</th>
                                    <th>شماره دانشجویی</th>
                                    <th>نقش</th>
                                    <th>وضعیت</th>
                                    <th>تاریخ ثبت</th>
                                    <th>عملیات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($usersResult && $usersResult->num_rows > 0): 
                                    while($user = $usersResult->fetch_assoc()): 
                                        $statusClass = $user['status'] == 'active' ? 'bg-success' : 'bg-danger';
                                        $created_timestamp = strtotime($user['created_at']);
                                ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($user['username']); ?></code></td>
                                    <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($user['student_id']); ?></td>
                                    <td>
                                        <?php 
                                        switch($user['role']) {
                                            case 'admin': echo '<span class="badge bg-danger">مدیر</span>'; break;
                                            case 'dorm_manager': echo '<span class="badge bg-warning">مسئول</span>'; break;
                                            case 'student': echo '<span class="badge bg-primary">دانشجو</span>'; break;
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo $statusClass; ?>">
                                            <?php echo $user['status'] == 'active' ? 'فعال' : 'غیرفعال'; ?>
                                        </span>
                                    </td>
                                    <td><?php echo JDate::date('Y/m/d', $created_timestamp); ?></td>
                                    <td>
                                        <div class="btn-group">
                                            <button type="button" class="btn btn-sm btn-warning" 
                                                    onclick="editUser(<?php echo $user['id']; ?>)">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-info"
                                                    onclick="viewUser(<?php echo $user['id']; ?>)">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-danger"
                                                    onclick="deleteUser(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['full_name'], ENT_QUOTES); ?>')">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                                <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-3">
                                        <i class="bi bi-people"></i> کاربری یافت نشد
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- منوی غذا -->
        <div id="food-menu" class="tab-content <?php echo $active_tab == 'food-menu' ? 'active' : ''; ?>">
            <div class="card">
                <div class="card-header">
                    <i class="bi bi-egg-fried"></i> منوی غذای هفته جاری
                    <div class="float-start">
                        <select class="form-select form-select-sm" id="foodMenuFilter" style="width: auto;" onchange="filterFoodMenu()">
                            <option value="all">همه</option>
                            <option value="breakfast">صبحانه</option>
                            <option value="lunch">ناهار</option>
                            <option value="dinner">شام</option>
                            <option value="available">موجود</option>
                            <option value="unavailable">ناموجود</option>
                        </select>
                    </div>
                </div>
                <div class="card-body">
                    <?php
                    $menuQuery = "SELECT f.*, u.full_name as created_by_name 
                                 FROM food_menu f 
                                 JOIN users u ON f.created_by = u.id 
                                 WHERE f.meal_date >= CURDATE() 
                                 ORDER BY f.meal_date, 
                                 CASE f.meal_type 
                                     WHEN 'breakfast' THEN 1 
                                     WHEN 'lunch' THEN 2 
                                     WHEN 'dinner' THEN 3 
                                 END";
                    $stmt = $conn->prepare($menuQuery);
                    $stmt->execute();
                    $menuResult = $stmt->get_result();
                    ?>
                    <div class="table-responsive">
                        <table class="table table-hover" id="foodMenuTable">
                            <thead>
                                <tr>
                                    <th>تاریخ</th>
                                    <th>وعده غذایی</th>
                                    <th>نام غذا</th>
                                    <th>تعداد</th>
                                    <th>قیمت</th>
                                    <th>ثبت شده توسط</th>
                                    <th>عملیات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($menuResult && $menuResult->num_rows > 0): 
                                    while($row = $menuResult->fetch_assoc()): 
                                        $meal_date_timestamp = strtotime($row['meal_date']);
                                        $created_at_timestamp = strtotime($row['created_at']);
                                        
                                        // تعیین کلاس تعداد
                                        $quantity_class = 'quantity-high';
                                        if ($row['quantity'] == 0) {
                                            $quantity_class = 'quantity-zero';
                                        } elseif ($row['quantity'] < 10) {
                                            $quantity_class = 'quantity-low';
                                        } elseif ($row['quantity'] < 20) {
                                            $quantity_class = 'quantity-medium';
                                        }
                                        
                                        // نمایش قیمت
                                        if ($row['price'] > 0) {
                                            $price_display = '<span class="food-price-badge">' . number_format($row['price']) . ' تومان</span>';
                                        } else {
                                            $price_display = '<span class="food-free-badge">رایگان</span>';
                                        }
                                        
                                        // تعیین بج وعده غذایی
                                        $meal_type_badge = '';
                                        switch($row['meal_type']) {
                                            case 'breakfast': 
                                                $meal_type_badge = '<span class="badge bg-warning text-dark">صبحانه</span>'; 
                                                break;
                                            case 'lunch': 
                                                $meal_type_badge = '<span class="badge bg-success">ناهار</span>'; 
                                                break;
                                            case 'dinner': 
                                                $meal_type_badge = '<span class="badge bg-info">شام</span>'; 
                                                break;
                                        }
                                ?>
                                <tr data-meal-type="<?php echo $row['meal_type']; ?>" data-available="<?php echo $row['quantity'] > 0 ? 'yes' : 'no'; ?>">
                                    <td>
                                        <span class="badge bg-primary">
                                            <?php echo JDate::date('Y/m/d', $meal_date_timestamp); ?>
                                        </span>
                                        <br>
                                        <small><?php echo JDate::date('l', $meal_date_timestamp); ?></small>
                                    </td>
                                    <td><?php echo $meal_type_badge; ?></td>
                                    <td><?php echo htmlspecialchars($row['food_name']); ?></td>
                                    <td>
                                        <span class="food-quantity <?php echo $quantity_class; ?>">
                                            <?php echo $row['quantity']; ?> عدد
                                        </span>
                                    </td>
                                    <td><?php echo $price_display; ?></td>
                                    <td><?php echo htmlspecialchars($row['created_by_name']); ?></td>
                                    <td>
                                        <div class="btn-group">
                                            <button type="button" class="btn btn-sm btn-warning"
                                                    onclick="editFood(<?php echo $row['id']; ?>)">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-danger"
                                                    onclick="deleteFood(<?php echo $row['id']; ?>, '<?php echo htmlspecialchars($row['food_name'], ENT_QUOTES); ?>')">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                                <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-3">
                                        <i class="bi bi-egg"></i> منوی غذایی برای هفته جاری یافت نشد
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- آمار غذاها -->
                    <div class="row mt-4">
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body text-center">
                                    <?php
                                    $totalQuantity = $conn->query("SELECT SUM(quantity) as total FROM food_menu WHERE meal_date >= CURDATE()")->fetch_assoc()['total'];
                                    ?>
                                    <h3 class="text-primary"><?php echo $totalQuantity ?: 0; ?></h3>
                                    <p class="text-muted mb-0">کل تعداد غذاها</p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body text-center">
                                    <?php
                                    $averagePrice = $conn->query("SELECT AVG(price) as avg_price FROM food_menu WHERE meal_date >= CURDATE() AND price > 0")->fetch_assoc()['avg_price'];
                                    ?>
                                    <h3 class="text-success"><?php echo $averagePrice ? number_format($averagePrice) : '0'; ?></h3>
                                    <p class="text-muted mb-0">میانگین قیمت (تومان)</p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body text-center">
                                    <?php
                                    $freeFoods = $conn->query("SELECT COUNT(*) as count FROM food_menu WHERE meal_date >= CURDATE() AND price = 0")->fetch_assoc()['count'];
                                    ?>
                                    <h3 class="text-warning"><?php echo $freeFoods; ?></h3>
                                    <p class="text-muted mb-0">غذاهای رایگان</p>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body text-center">
                                    <?php
                                    $outOfStock = $conn->query("SELECT COUNT(*) as count FROM food_menu WHERE meal_date >= CURDATE() AND quantity = 0")->fetch_assoc()['count'];
                                    ?>
                                    <h3 class="text-danger"><?php echo $outOfStock; ?></h3>
                                    <p class="text-muted mb-0">غذاهای ناموجود</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- افزودن غذا -->
        <div id="add-food" class="tab-content <?php echo $active_tab == 'add-food' ? 'active' : ''; ?>">
            <div class="card">
                <div class="card-header">
                    <i class="bi bi-plus-circle"></i> افزودن غذا به منو
                </div>
                <div class="card-body">
                    <form method="POST" action="add_food.php" id="addFoodForm">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">
                        <input type="hidden" name="meal_date" id="meal_date" value="<?php echo $jalali_date; ?>">
                        
                        <div class="row">
                            <!-- وعده غذایی -->
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label class="form-label">وعده غذایی *</label>
                                    <select name="meal_type" class="form-select" required>
                                        <option value="">انتخاب کنید</option>
                                        <option value="breakfast">صبحانه</option>
                                        <option value="lunch" selected>ناهار</option>
                                        <option value="dinner">شام</option>
                                    </select>
                                </div>
                            </div>
                            
                            <!-- تعداد -->
                            <div class="col-md-2">
                                <div class="mb-3">
                                    <label class="form-label">تعداد *</label>
                                    <input type="number" name="quantity" class="form-control" 
                                           min="1" max="1000" value="50" required>
                                    <small class="text-muted">۱ تا ۱۰۰۰</small>
                                </div>
                            </div>
                            
                            <!-- قیمت -->
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label class="form-label">قیمت (تومان)</label>
                                    <div class="input-group price-input-group">
                                        <input type="number" name="price" class="form-control" 
                                               min="0" max="1000000" step="1000" value="0">
                                        <span class="input-group-text">تومان</span>
                                    </div>
                                    <small class="text-muted">۰ = رایگان</small>
                                </div>
                            </div>
                            
                            <!-- نام غذا -->
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">نام غذا *</label>
                                    <input type="text" name="food_name" class="form-control" 
                                           placeholder="مثال: قیمه نثار + ماست" required
                                           maxlength="100">
                                    <small class="text-muted">حداقل ۳ حرف، حداکثر ۱۰۰ حرف</small>
                                </div>
                            </div>
                            
                            <!-- تاریخ -->
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label class="form-label">تاریخ (شمسی) *</label>
                                    <div class="date-select-horizontal">
                                        <!-- سال -->
                                        <div class="date-field">
                                            <label class="form-label">سال</label>
                                            <select class="form-select" id="yearSelect" onchange="updateDate()">
                                                <?php foreach ($years as $year): ?>
                                                <option value="<?php echo $year; ?>" <?php echo $year == $current_year ? 'selected' : ''; ?>>
                                                    <?php echo $year; ?>
                                                </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        
                                        <div class="date-separator">/</div>
                                        
                                        <!-- ماه -->
                                        <div class="date-field">
                                            <label class="form-label">ماه</label>
                                            <select class="form-select" id="monthSelect" onchange="updateDate(); updateDays()">
                                                <?php foreach ($months as $month_num => $month_name): ?>
                                                <option value="<?php echo $month_num; ?>" <?php echo $month_num == $current_month ? 'selected' : ''; ?>>
                                                    <?php echo $month_name; ?>
                                                </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        
                                        <div class="date-separator">/</div>
                                        
                                        <!-- روز -->
                                        <div class="date-field">
                                            <label class="form-label">روز</label>
                                            <select class="form-select" id="daySelect" onchange="updateDate()">
                                                <?php foreach ($days as $day): ?>
                                                <option value="<?php echo $day; ?>" <?php echo $day == $current_day ? 'selected' : ''; ?>>
                                                    <?php echo $day; ?>
                                                </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <!-- پیش‌نمایش تاریخ -->
                                    <div class="date-preview-box mt-3" id="datePreview">
                                        <i class="bi bi-calendar3 me-2"></i>
                                        <?php echo JDate::date('l d F Y', $current_timestamp); ?>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- دکمه ثبت -->
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-plus"></i> افزودن غذا به منو
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- مدیریت تیکت‌ها -->
        <div id="tickets" class="tab-content <?php echo $active_tab == 'tickets' ? 'active' : ''; ?>">
            <?php
            // دریافت آمار تیکت‌ها
            $ticketStats = getTicketStats();
            ?>
            
            <!-- کارت‌های آماری تیکت‌ها -->
            <div class="row mb-4">
                <div class="col-md-3 col-sm-6 mb-3">
                    <div class="card bg-primary text-white">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="card-title"><?php echo $ticketStats['total'] ?? 0; ?></h5>
                                    <p class="card-text mb-0">کل تیکت‌ها</p>
                                </div>
                                <i class="bi bi-ticket-detailed fs-1 opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6 mb-3">
                    <div class="card bg-warning text-dark">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="card-title"><?php echo ($ticketStats['open_count'] ?? 0) + ($ticketStats['in_progress_count'] ?? 0); ?></h5>
                                    <p class="card-text mb-0">در حال بررسی</p>
                                </div>
                                <i class="bi bi-clock fs-1 opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6 mb-3">
                    <div class="card bg-danger text-white">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="card-title"><?php echo ($ticketStats['urgent_count'] ?? 0) + ($ticketStats['high_count'] ?? 0); ?></h5>
                                    <p class="card-text mb-0">مهم / فوری</p>
                                </div>
                                <i class="bi bi-exclamation-triangle fs-1 opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3 col-sm-6 mb-3">
                    <div class="card bg-success text-white">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="card-title"><?php echo ($ticketStats['resolved_count'] ?? 0) + ($ticketStats['closed_count'] ?? 0); ?></h5>
                                    <p class="card-text mb-0">حل شده</p>
                                </div>
                                <i class="bi bi-check-circle fs-1 opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- لیست تیکت‌ها -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div>
                        <i class="bi bi-ticket-detailed"></i> لیست تیکت‌ها
                    </div>
                    <div class="btn-group">
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="refreshTickets()">
                            <i class="bi bi-arrow-clockwise"></i> به‌روزرسانی
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover" id="ticketsTable">
                            <thead>
                                <tr>
                                    <th>شماره</th>
                                    <th>موضوع</th>
                                    <th>فرستنده</th>
                                    <th>اولویت</th>
                                    <th>وضعیت</th>
                                    <th>تاریخ</th>
                                    <th>پاسخ‌ها</th>
                                    <th>عملیات</th>
                                </tr>
                            </thead>
                            <tbody id="ticketsList">
                                <?php
                                // دریافت تیکت‌ها
                                $statusFilter = $_GET['status'] ?? 'all';
                                $priorityFilter = $_GET['priority'] ?? 'all';
                                
                                $tickets = getTickets(
                                    $statusFilter != 'all' ? $statusFilter : null,
                                    $priorityFilter != 'all' ? $priorityFilter : null,
                                    20
                                );
                                
                                if ($tickets && $tickets->num_rows > 0):
                                    while($ticket = $tickets->fetch_assoc()):
                                        $created_timestamp = strtotime($ticket['created_at']);
                                        
                                        // رنگ اولویت
                                        $priorityClass = '';
                                        switch($ticket['priority']) {
                                            case 'urgent': $priorityClass = 'bg-danger'; break;
                                            case 'high': $priorityClass = 'bg-warning'; break;
                                            case 'medium': $priorityClass = 'bg-info'; break;
                                            case 'low': $priorityClass = 'bg-secondary'; break;
                                        }
                                        
                                        // رنگ وضعیت
                                        $statusClass = '';
                                        switch($ticket['status']) {
                                            case 'open': $statusClass = 'bg-primary'; break;
                                            case 'inprogress': $statusClass = 'bg-warning text-dark'; break;
                                            case 'resolved': $statusClass = 'bg-success'; break;
                                            case 'closed': $statusClass = 'bg-secondary'; break;
                                        }
                                        
                                        // متن وضعیت
                                        $statusText = '';
                                        switch($ticket['status']) {
                                            case 'open': $statusText = 'باز'; break;
                                            case 'inprogress': $statusText = 'در حال بررسی'; break;
                                            case 'resolved': $statusText = 'حل شده'; break;
                                            case 'closed': $statusText = 'بسته'; break;
                                        }
                                ?>
                                <tr data-ticket-id="<?php echo $ticket['id']; ?>">
                                    <td><code>#<?php echo str_pad($ticket['id'], 5, '0', STR_PAD_LEFT); ?></code></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($ticket['title']); ?></strong>
                                        <?php if($ticket['category']): ?>
                                            <br>
                                            <small class="text-muted">دسته: <?php echo htmlspecialchars($ticket['category']); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php echo htmlspecialchars($ticket['student_name']); ?>
                                        <br>
                                        <small class="text-muted">شماره: <?php echo htmlspecialchars($ticket['student_id']); ?></small>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo $priorityClass; ?>">
                                            <?php 
                                            switch($ticket['priority']) {
                                                case 'urgent': echo 'فوری'; break;
                                                case 'high': echo 'مهم'; break;
                                                case 'medium': echo 'متوسط'; break;
                                                case 'low': echo 'کم'; break;
                                            }
                                            ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo $statusClass; ?>">
                                            <?php echo $statusText; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php echo JDate::date('Y/m/d', $created_timestamp); ?>
                                        <br>
                                        <small><?php echo JDate::date('H:i', $created_timestamp); ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border">
                                            <i class="bi bi-chat-text"></i>
                                            <?php echo $ticket['reply_count']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-primary" 
                                                    onclick="viewTicket(<?php echo $ticket['id']; ?>)">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <button type="button" class="btn btn-warning" 
                                                    onclick="changeTicketStatus(<?php echo $ticket['id']; ?>)">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <button type="button" class="btn btn-success" 
                                                    onclick="replyToTicket(<?php echo $ticket['id']; ?>)">
                                                <i class="bi bi-reply"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                                <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-5">
                                        <i class="bi bi-inbox fs-1"></i><br>
                                        <h5 class="mt-3">تیکتی یافت نشد</h5>
                                        <p class="mb-0">هنوز هیچ تیکتی ارسال نشده است</p>
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        
    </div> <!-- پایان main-content -->
    
    <!-- Modal ها -->
    <div class="modal fade" id="viewTicketModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">مشاهده تیکت</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="ticketDetails">
                    <!-- محتوای تیکت اینجا لود می‌شود -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">بستن</button>
                    <button type="button" class="btn btn-primary" onclick="replyToCurrentTicket()">پاسخ</button>
                </div>
            </div>
        </div>
    </div>
    
    <div class="modal fade" id="replyTicketModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">پاسخ به تیکت</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="replyForm">
                        <input type="hidden" id="replyTicketId" name="ticket_id">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">
                        
                        <div class="mb-3">
                            <label class="form-label">پیام پاسخ *</label>
                            <textarea class="form-control" name="message" rows="6" 
                                      placeholder="پاسخ خود را اینجا بنویسید..." required></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">تغییر وضعیت</label>
                            <select class="form-select" name="status_change">
                                <option value="">-- بدون تغییر --</option>
                                <option value="inprogress">در حال بررسی</option>
                                <option value="resolved">حل شده</option>
                                <option value="closed">بسته</option>
                            </select>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                    <button type="button" class="btn btn-primary" onclick="submitReply()">ارسال پاسخ</button>
                </div>
            </div>
        </div>
    </div>
    
    <div class="modal fade" id="statusModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">تغییر وضعیت تیکت</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="statusForm">
                        <input type="hidden" id="statusTicketId" name="ticket_id">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">
                        
                        <div class="mb-3">
                            <label class="form-label">وضعیت جدید</label>
                            <select class="form-select" name="status" required>
                                <option value="open">باز</option>
                                <option value="inprogress">در حال بررسی</option>
                                <option value="resolved">حل شده</option>
                                <option value="closed">بسته</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">یادداشت (اختیاری)</label>
                            <textarea class="form-control" name="note" rows="3" 
                                      placeholder="یادداشت مربوط به تغییر وضعیت..."></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                    <button type="button" class="btn btn-primary" onclick="submitStatusChange()">اعمال تغییر</button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // ============ FUNCTIONS FOR TICKET MANAGEMENT ============
        
        let currentTicketId = null;
        
        // مشاهده جزئیات تیکت
        function viewTicket(ticketId) {
            currentTicketId = ticketId;
            
            // نمایش اسپینر لودینگ
            const modalBody = document.getElementById('ticketDetails');
            modalBody.innerHTML = `
                <div class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">در حال بارگذاری...</span>
                    </div>
                    <p class="mt-3 text-muted">در حال بارگذاری اطلاعات تیکت...</p>
                </div>
            `;
            
            // نمایش مودال
            const modal = new bootstrap.Modal(document.getElementById('viewTicketModal'));
            modal.show();
            
            // دریافت اطلاعات تیکت از API
            fetch(`api/get_ticket_details.php?id=${ticketId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('خطا در دریافت اطلاعات');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success && data.ticket) {
                        const ticket = data.ticket;
                        
                        // ایجاد HTML برای نمایش تیکت
                        let html = `
                            <div class="ticket-details">
                                <div class="mb-4">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div>
                                            <h5 class="fw-bold">${escapeHtml(ticket.title)}</h5>
                                            <div class="text-muted">
                                                <small>
                                                    <i class="bi bi-person"></i> ${escapeHtml(ticket.student_name)} 
                                                    (${escapeHtml(ticket.student_id)})
                                                </small>
                                                <br>
                                                <small>
                                                    <i class="bi bi-calendar"></i> ${ticket.created_at_jalali}
                                                </small>
                                                ${ticket.category ? `<br><small><i class="bi bi-tag"></i> ${escapeHtml(ticket.category)}</small>` : ''}
                                            </div>
                                        </div>
                                        <div>
                                            <span class="badge ${getPriorityBadgeClass(ticket.priority)} me-1">
                                                ${ticket.priority_persian}
                                            </span>
                                            <span class="badge ${getStatusBadgeClass(ticket.status)}">
                                                ${ticket.status_persian}
                                            </span>
                                        </div>
                                    </div>
                                    
                                    <div class="card mb-3">
                                        <div class="card-header bg-light">
                                            <strong>پیام اصلی</strong>
                                        </div>
                                        <div class="card-body">
                                            <p class="mb-0">${escapeHtml(ticket.message).replace(/\n/g, '<br>')}</p>
                                        </div>
                                    </div>
                                </div>
                        `;
                        
                        // نمایش پاسخ‌ها
                        if (ticket.replies && ticket.replies.length > 0) {
                            html += `
                                <h6 class="mb-3 border-bottom pb-2">
                                    <i class="bi bi-chat-text"></i> 
                                    پاسخ‌ها (${ticket.replies.length})
                                </h6>
                                <div class="ticket-replies" style="max-height: 400px; overflow-y: auto;">
                            `;
                            
                            ticket.replies.forEach(reply => {
                                const isAdmin = reply.is_admin_reply == 1 || reply.user_role === 'admin';
                                const bgClass = isAdmin ? 'bg-primary text-white' : 'bg-light';
                                const alignClass = isAdmin ? 'text-start' : 'text-end';
                                const adminBadge = isAdmin ? '<span class="badge bg-warning text-dark ms-2">مدیر</span>' : '';
                                
                                html += `
                                    <div class="card mb-2 ${bgClass}">
                                        <div class="card-body p-3">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <small>
                                                    <i class="bi bi-person-circle"></i>
                                                    ${escapeHtml(reply.user_name)}
                                                    ${adminBadge}
                                                </small>
                                                <small>${reply.created_at_jalali}</small>
                                            </div>
                                            <p class="mb-0 ${alignClass}">${escapeHtml(reply.message).replace(/\n/g, '<br>')}</p>
                                        </div>
                                    </div>
                                `;
                            });
                            
                            html += `</div>`;
                        } else {
                            html += `
                                <div class="alert alert-info text-center">
                                    <i class="bi bi-chat-text"></i>
                                    هنوز پاسخی برای این تیکت ارسال نشده است
                                </div>
                            `;
                        }
                        
                        html += `</div>`;
                        modalBody.innerHTML = html;
                        
                    } else {
                        modalBody.innerHTML = `
                            <div class="alert alert-danger text-center">
                                <i class="bi bi-exclamation-triangle"></i>
                                <h5>خطا در دریافت اطلاعات تیکت</h5>
                                <p>${data.error || 'خطای نامشخص'}</p>
                                <button class="btn btn-primary btn-sm mt-2" onclick="viewTicket(${ticketId})">
                                    تلاش مجدد
                                </button>
                            </div>
                        `;
                    }
                })
                .catch(error => {
                    modalBody.innerHTML = `
                        <div class="alert alert-danger text-center">
                            <i class="bi bi-exclamation-triangle"></i>
                            <h5>خطا در ارتباط با سرور</h5>
                            <p>${error.message}</p>
                            <button class="btn btn-primary btn-sm mt-2" onclick="viewTicket(${ticketId})">
                                تلاش مجدد
                            </button>
                        </div>
                    `;
                });
        }
        
        // پاسخ به تیکت
        function replyToTicket(ticketId) {
            document.getElementById('replyTicketId').value = ticketId;
            
            // ریست فرم
            document.getElementById('replyForm').reset();
            
            const modal = new bootstrap.Modal(document.getElementById('replyTicketModal'));
            modal.show();
        }
        
        // پاسخ به تیکت فعلی
        function replyToCurrentTicket() {
            if (currentTicketId) {
                replyToTicket(currentTicketId);
                bootstrap.Modal.getInstance(document.getElementById('viewTicketModal')).hide();
            }
        }
        
        // ارسال پاسخ
        function submitReply() {
            const form = document.getElementById('replyForm');
            const formData = new FormData(form);
            
            // نمایش لودینگ
            const submitBtn = document.querySelector('#replyTicketModal .btn-primary');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> در حال ارسال...';
            submitBtn.disabled = true;
            
            // ارسال به API
            fetch('api/add_ticket_reply.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // نمایش پیام موفقیت
                    showToast(data.message || 'پاسخ با موفقیت ارسال شد', 'success');
                    
                    // بستن مودال
                    bootstrap.Modal.getInstance(document.getElementById('replyTicketModal')).hide();
                    
                    // ریفرش اطلاعات تیکت
                    setTimeout(() => {
                        viewTicket(currentTicketId);
                    }, 100);
                    
                } else {
                    showToast(data.error || 'خطا در ارسال پاسخ', 'error');
                }
            })
            .catch(error => {
                showToast('خطا در ارتباط با سرور', 'error');
                console.error('Error:', error);
            })
            .finally(() => {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            });
        }
        
        // تغییر وضعیت تیکت
        function changeTicketStatus(ticketId) {
            document.getElementById('statusTicketId').value = ticketId;
            
            // ریست فرم
            document.getElementById('statusForm').reset();
            
            const modal = new bootstrap.Modal(document.getElementById('statusModal'));
            modal.show();
        }
        
        // ارسال تغییر وضعیت
        function submitStatusChange() {
            const form = document.getElementById('statusForm');
            const formData = new FormData(form);
            
            // نمایش لودینگ
            const submitBtn = document.querySelector('#statusModal .btn-primary');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> در حال تغییر...';
            submitBtn.disabled = true;
            
            // ارسال به API
            fetch('api/update_ticket_status.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message || 'وضعیت تیکت با موفقیت تغییر کرد', 'success');
                    
                    // بستن مودال
                    bootstrap.Modal.getInstance(document.getElementById('statusModal')).hide();
                    
                    // ریفرش صفحه
                    setTimeout(() => {
                        location.reload();
                    }, 1500);
                    
                } else {
                    showToast(data.error || 'خطا در تغییر وضعیت', 'error');
                }
            })
            .catch(error => {
                showToast('خطا در ارتباط با سرور', 'error');
                console.error('Error:', error);
            })
            .finally(() => {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            });
        }
        
        // ریفرش تیکت‌ها
        function refreshTickets() {
            const refreshBtn = document.querySelector('button[onclick="refreshTickets()"]');
            if (refreshBtn) {
                const originalText = refreshBtn.innerHTML;
                refreshBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
                refreshBtn.disabled = true;
                
                setTimeout(() => {
                    location.reload();
                }, 500);
            }
        }
        
        // ============ HELPER FUNCTIONS ============
        
        // دریافت کلاس badge برای اولویت
        function getPriorityBadgeClass(priority) {
            const classes = {
                'urgent': 'bg-danger',
                'high': 'bg-warning text-dark',
                'medium': 'bg-info',
                'low': 'bg-secondary'
            };
            return classes[priority] || 'bg-secondary';
        }
        
        // دریافت کلاس badge برای وضعیت
        function getStatusBadgeClass(status) {
            const classes = {
                'open': 'bg-primary',
                'inprogress': 'bg-warning text-dark',
                'resolved': 'bg-success',
                'closed': 'bg-secondary'
            };
            return classes[status] || 'bg-secondary';
        }
        
        // نمایش پیام toast
        function showToast(message, type = 'success') {
            // حذف toast قبلی
            const existingToast = document.querySelector('.toast-message');
            if (existingToast) {
                existingToast.remove();
            }
            
            // ایجاد toast جدید
            const toast = document.createElement('div');
            toast.className = `toast-message alert alert-${type} alert-dismissible fade show`;
            toast.style.cssText = `
                position: fixed;
                top: 20px;
                left: 50%;
                transform: translateX(-50%);
                z-index: 9999;
                min-width: 300px;
                max-width: 500px;
                box-shadow: 0 5px 20px rgba(0,0,0,0.2);
                border-radius: 10px;
                animation: slideDown 0.3s ease-out;
            `;
            
            const icon = type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill';
            toast.innerHTML = `
                <div class="d-flex align-items-center">
                    <i class="bi ${icon} me-2 fs-5"></i>
                    <span>${message}</span>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                </div>
            `;
            
            document.body.appendChild(toast);
            
            // حذف خودکار بعد از 5 ثانیه
            setTimeout(() => {
                if (toast.parentNode) {
                    toast.classList.remove('show');
                    setTimeout(() => toast.remove(), 300);
                }
            }, 5000);
        }
        
        // جلوگیری از XSS
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        // ============ GENERAL FUNCTIONS ============
        
        // به‌روزرسانی فیلد مخفی تاریخ
        function updateDate() {
            const year = document.getElementById('yearSelect').value;
            const month = document.getElementById('monthSelect').value;
            const day = document.getElementById('daySelect').value;
            
            const dateString = `${year}/${month.toString().padStart(2, '0')}/${day.toString().padStart(2, '0')}`;
            document.getElementById('meal_date').value = dateString;
            
            // به‌روزرسانی پیش‌نمایش تاریخ
            const monthNames = {
                1: 'فروردین', 2: 'اردیبهشت', 3: 'خرداد', 4: 'تیر',
                5: 'مرداد', 6: 'شهریور', 7: 'مهر', 8: 'آبان',
                9: 'آذر', 10: 'دی', 11: 'بهمن', 12: 'اسفند'
            };
            
            document.getElementById('datePreview').innerHTML = 
                `<i class="bi bi-calendar3 me-2"></i>${day} ${monthNames[month]} ${year}`;
        }
        
        // به‌روزرسانی لیست روزها
        function updateDays() {
            const month = parseInt(document.getElementById('monthSelect').value);
            const year = parseInt(document.getElementById('yearSelect').value);
            
            let daysInMonth = 31;
            
            if (month >= 1 && month <= 6) {
                daysInMonth = 31;
            } else if (month >= 7 && month <= 11) {
                daysInMonth = 30;
            } else if (month === 12) {
                daysInMonth = 29; // اسفند معمولی
            }
            
            const daySelect = document.getElementById('daySelect');
            const currentDay = parseInt(daySelect.value);
            const selectedDay = currentDay <= daysInMonth ? currentDay : daysInMonth;
            
            daySelect.innerHTML = '';
            for (let day = 1; day <= daysInMonth; day++) {
                const option = document.createElement('option');
                option.value = day;
                option.textContent = day;
                if (day === selectedDay) {
                    option.selected = true;
                }
                daySelect.appendChild(option);
            }
            
            updateDate();
        }
        
        // فیلتر منوی غذا
        function filterFoodMenu() {
            const filterValue = document.getElementById('foodMenuFilter').value;
            const rows = document.querySelectorAll('#foodMenuTable tbody tr');
            
            rows.forEach(row => {
                const mealType = row.getAttribute('data-meal-type');
                const available = row.getAttribute('data-available');
                let show = true;
                
                switch(filterValue) {
                    case 'breakfast':
                    case 'lunch':
                    case 'dinner':
                        show = mealType === filterValue;
                        break;
                    case 'available':
                        show = available === 'yes';
                        break;
                    case 'unavailable':
                        show = available === 'no';
                        break;
                    case 'all':
                    default:
                        show = true;
                }
                
                row.style.display = show ? '' : 'none';
            });
        }
        
        // به‌روزرسانی تاریخ و زمان
        function updateDateTime() {
            const now = new Date();
            
            // به‌روزرسانی ساعت
            const timeElements = document.querySelectorAll('#current-time');
            timeElements.forEach(el => {
                const hours = now.getHours().toString().padStart(2, '0');
                const minutes = now.getMinutes().toString().padStart(2, '0');
                el.textContent = hours + ':' + minutes;
            });
            
            // درخواست تاریخ از سرور هر 10 دقیقه
            const dateElement = document.getElementById('persian-date');
            if (dateElement && (!dateElement.dataset.lastUpdate || (now - new Date(dateElement.dataset.lastUpdate)) > 10 * 60 * 1000)) {
                fetch('?get_current_date=1&_=' + now.getTime())
                    .then(response => response.text())
                    .then(data => {
                        if (data) {
                            dateElement.textContent = data;
                            dateElement.dataset.lastUpdate = now.toISOString();
                        }
                    })
                    .catch(error => console.error('Error updating date:', error));
            }
        }
        
        // توابع مدیریت کاربران
        function editUser(userId) {
            window.location.href = 'edit_user.php?id=' + userId;
        }
        
        function viewUser(userId) {
            window.location.href = 'view_user.php?id=' + userId;
        }
        
        function deleteUser(userId, userName) {
            if (confirm('آیا از حذف کاربر "' + userName + '" مطمئن هستید؟')) {
                window.location.href = 'delete_user.php?id=' + userId;
            }
        }
        
        function editFood(foodId) {
            window.location.href = 'edit_food.php?id=' + foodId;
        }
        
        function deleteFood(foodId, foodName) {
            if (confirm('آیا از حذف غذا "' + foodName + '" مطمئن هستید؟')) {
                window.location.href = 'delete_food.php?id=' + foodId;
            }
        }
        
        function filterReports(type) {
            alert('فیلتر گزارشات برای ' + type + ' - این بخش نیاز به پیاده سازی دارد');
        }
        
        // اعتبارسنجی فرم غذا
        function validateFoodForm() {
            const mealDate = document.getElementById('meal_date').value;
            const datePattern = /^\d{4}\/\d{2}\/\d{2}$/;
            const quantity = document.querySelector('[name="quantity"]').value;
            const price = document.querySelector('[name="price"]').value;
            const foodName = document.querySelector('[name="food_name"]').value;
            
            // اعتبارسنجی تاریخ
            if (!datePattern.test(mealDate)) {
                alert('فرمت تاریخ نامعتبر است. لطفاً تاریخ را به درستی انتخاب کنید.');
                return false;
            }
            
            const year = parseInt(mealDate.split('/')[0]);
            if (year < 1400 || year > 1410) {
                alert('سال شمسی باید بین 1400 تا 1410 باشد');
                return false;
            }
            
            const month = parseInt(mealDate.split('/')[1]);
            if (month < 1 || month > 12) {
                alert('ماه شمسی نامعتبر است');
                return false;
            }
            
            const day = parseInt(mealDate.split('/')[2]);
            if (day < 1 || day > 31) {
                alert('روز شمسی نامعتبر است');
                return false;
            }
            
            // اعتبارسنجی تعداد
            if (quantity < 1 || quantity > 1000) {
                alert('تعداد باید بین ۱ تا ۱۰۰۰ باشد');
                return false;
            }
            
            // اعتبارسنجی قیمت
            if (price < 0 || price > 1000000) {
                alert('قیمت باید بین ۰ تا ۱,۰۰۰,۰۰۰ تومان باشد');
                return false;
            }
            
            // اعتبارسنجی نام غذا
            if (foodName.length < 3) {
                alert('نام غذا باید حداقل ۳ حرف باشد');
                return false;
            }
            
            return true;
        }
        
        // ============ INITIALIZATION ============
        
        document.addEventListener('DOMContentLoaded', function() {
            // تنظیم لیست روزها
            if (document.getElementById('daySelect')) {
                updateDays();
            }
            
            // به‌روزرسانی تاریخ و زمان
            updateDateTime();
            setInterval(updateDateTime, 60000);
            
            // اعتبارسنجی فرم غذا
            const addFoodForm = document.getElementById('addFoodForm');
            if (addFoodForm) {
                addFoodForm.addEventListener('submit', function(e) {
                    if (!validateFoodForm()) {
                        e.preventDefault();
                        return false;
                    }
                    return true;
                });
            }
            
            // اضافه کردن استایل‌های انیمیشن
            const style = document.createElement('style');
            style.textContent = `
                @keyframes slideDown {
                    from {
                        top: -100px;
                        opacity: 0;
                    }
                    to {
                        top: 20px;
                        opacity: 1;
                    }
                }
                
                .ticket-replies {
                    scrollbar-width: thin;
                    scrollbar-color: #667eea #f1f1f1;
                }
                
                .ticket-replies::-webkit-scrollbar {
                    width: 6px;
                }
                
                .ticket-replies::-webkit-scrollbar-track {
                    background: #f1f1f1;
                    border-radius: 10px;
                }
                
                .ticket-replies::-webkit-scrollbar-thumb {
                    background: #667eea;
                    border-radius: 10px;
                }
                
                .ticket-replies::-webkit-scrollbar-thumb:hover {
                    background: #764ba2;
                }
            `;
            document.head.appendChild(style);
        });
    </script>
</body>
</html>