<?php
require_once 'config.php';
checkRole(['student']);

// ============ TIMEZONE SETTINGS ============
try {
    date_default_timezone_set('Asia/Tehran');
    if ($conn) {
        $conn->query("SET time_zone = '+03:30'");
    }
} catch (Exception $e) {
    error_log("Timezone setting failed: " . $e->getMessage());
}

// ============ CSRF PROTECTION ============
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ============ HANDLE AJAX DATE REQUEST ============
if (isset($_GET['get_current_date']) && $_GET['get_current_date'] == '1') {
    header('Content-Type: text/plain; charset=utf-8');
    
    $weekdays = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];
    $months = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    $day = $weekdays[date('w')];
    $date = date('d');
    $month = $months[date('n') - 1];
    $year = date('Y');
    echo "$day $date $month $year";
    exit();
}

// ============ CREATE REQUIRED TABLES IF NOT EXIST ============
function createRequiredTables($conn) {
    // جدول کیف پول
    $walletTableQuery = "
    CREATE TABLE IF NOT EXISTS student_wallet (
        id INT PRIMARY KEY AUTO_INCREMENT,
        student_id INT NOT NULL,
        balance DECIMAL(12,2) DEFAULT 0.00,
        last_updated DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_student (student_id),
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";
    
    // جدول تراکنش‌ها
    $transactionsTableQuery = "
    CREATE TABLE IF NOT EXISTS wallet_transactions (
        id INT PRIMARY KEY AUTO_INCREMENT,
        student_id INT NOT NULL,
        type ENUM('deposit', 'withdrawal', 'food_payment', 'tuition_payment', 'refund', 'food_cancel') NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        description VARCHAR(255),
        reference_id VARCHAR(50),
        status ENUM('pending', 'completed', 'failed', 'cancelled') DEFAULT 'completed',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";
    
    // جدول پرداخت شهریه
    $tuitionTableQuery = "
    CREATE TABLE IF NOT EXISTS tuition_payments (
        id INT PRIMARY KEY AUTO_INCREMENT,
        student_id INT NOT NULL,
        amount DECIMAL(12,2) NOT NULL,
        month YEAR NOT NULL,
        payment_method ENUM('wallet', 'cash', 'bank_transfer') DEFAULT 'wallet',
        transaction_id INT,
        status ENUM('pending', 'paid', 'overdue', 'cancelled') DEFAULT 'pending',
        due_date DATE NOT NULL,
        paid_at DATETIME,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (transaction_id) REFERENCES wallet_transactions(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";
    
    // جدول تیکت‌ها
    $ticketsTableQuery = "
    CREATE TABLE IF NOT EXISTS tickets (
        id INT PRIMARY KEY AUTO_INCREMENT,
        student_id INT NOT NULL,
        title VARCHAR(255) NOT NULL,
        message TEXT NOT NULL,
        category ENUM('general', 'food', 'facility', 'technical', 'financial', 'other') DEFAULT 'general',
        priority ENUM('low', 'medium', 'high') DEFAULT 'medium',
        status ENUM('open', 'inprogress', 'closed') DEFAULT 'open',
        admin_reply TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        replied_at DATETIME,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";
    
    // جدول لاگ فعالیت‌ها
    $activityLogsQuery = "
    CREATE TABLE IF NOT EXISTS activity_logs (
        id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT NOT NULL,
        action VARCHAR(100) NOT NULL,
        details TEXT,
        ip_address VARCHAR(45),
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";
    
    // جدول رزرو غذا
    $foodSelectionTableQuery = "
    CREATE TABLE IF NOT EXISTS food_selection (
        id INT PRIMARY KEY AUTO_INCREMENT,
        student_id INT NOT NULL,
        menu_id INT NOT NULL,
        selection_date DATE NOT NULL,
        status ENUM('active', 'cancelled') DEFAULT 'active',
        cancelled_at DATETIME,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_selection (student_id, menu_id, selection_date),
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (menu_id) REFERENCES food_menu(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";
    
    // بررسی وجود ستون‌های جدید در جدول food_menu
    $columns = [
        'price' => "ALTER TABLE food_menu ADD COLUMN price DECIMAL(10,2) DEFAULT 0",
        'description' => "ALTER TABLE food_menu ADD COLUMN description TEXT",
        'calories' => "ALTER TABLE food_menu ADD COLUMN calories INT DEFAULT 0",
        'is_vegetarian' => "ALTER TABLE food_menu ADD COLUMN is_vegetarian BOOLEAN DEFAULT FALSE",
        'image_url' => "ALTER TABLE food_menu ADD COLUMN image_url VARCHAR(500)",
        'cancel_deadline_hours' => "ALTER TABLE food_menu ADD COLUMN cancel_deadline_hours INT DEFAULT 2"
    ];
    
    foreach ($columns as $column => $query) {
        $checkColumn = "SHOW COLUMNS FROM food_menu LIKE '$column'";
        $result = $conn->query($checkColumn);
        if ($result->num_rows == 0) {
            $conn->query($query);
        }
    }
    
    // بررسی و اضافه کردن ستون status به جدول food_selection اگر وجود ندارد
    $checkStatusColumn = "SHOW COLUMNS FROM food_selection LIKE 'status'";
    $result = $conn->query($checkStatusColumn);
    if ($result->num_rows == 0) {
        $addStatusColumn = "ALTER TABLE food_selection 
                            ADD COLUMN status ENUM('active', 'cancelled') DEFAULT 'active',
                            ADD COLUMN cancelled_at DATETIME";
        $conn->query($addStatusColumn);
    }
    
    // ایجاد جداول جدید
    $tables = [
        'student_wallet' => $walletTableQuery,
        'wallet_transactions' => $transactionsTableQuery,
        'tuition_payments' => $tuitionTableQuery,
        'tickets' => $ticketsTableQuery,
        'activity_logs' => $activityLogsQuery,
        'food_selection' => $foodSelectionTableQuery
    ];
    
    foreach ($tables as $tableName => $query) {
        $checkTable = "SHOW TABLES LIKE '$tableName'";
        $result = $conn->query($checkTable);
        
        if ($result->num_rows == 0) {
            try {
                if ($conn->query($query) === TRUE) {
                    error_log("Table '$tableName' created successfully");
                } else {
                    error_log("Error creating table '$tableName': " . $conn->error);
                }
            } catch (Exception $e) {
                error_log("Exception creating table '$tableName': " . $e->getMessage());
            }
        }
    }
}

// ایجاد جداول در صورت نیاز
createRequiredTables($conn);

// اطلاعات دانشجو
$student_id = $_SESSION['user_id'];

// ============ توابع کیف پول ============
function getWalletBalance($conn, $student_id) {
    $query = "SELECT balance FROM student_wallet WHERE student_id = ?";
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            return $row['balance'];
        }
        $stmt->close();
    }
    return 0;
}

function getRecentTransactions($conn, $student_id, $limit = 5) {
    $query = "SELECT * FROM wallet_transactions 
              WHERE student_id = ? 
              ORDER BY created_at DESC 
              LIMIT ?";
    $stmt = $conn->prepare($query);
    $transactions = [];
    if ($stmt) {
        $stmt->bind_param("ii", $student_id, $limit);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $transactions[] = $row;
        }
        $stmt->close();
    }
    return $transactions;
}

function getTuitionStatus($conn, $student_id) {
    $query = "SELECT * FROM tuition_payments 
              WHERE student_id = ? 
              ORDER BY month DESC 
              LIMIT 6";
    $stmt = $conn->prepare($query);
    $payments = [];
    if ($stmt) {
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $payments[] = $row;
        }
        $stmt->close();
    }
    return $payments;
}

// ============ تابع بررسی امکان لغو غذا ============
function canCancelFood($conn, $selection_id, $student_id) {
    $query = "SELECT fs.*, fm.cancel_deadline_hours, fm.meal_type,
                     TIMESTAMPDIFF(HOUR, fs.created_at, NOW()) as hours_passed
              FROM food_selection fs
              JOIN food_menu fm ON fs.menu_id = fm.id
              WHERE fs.id = ? AND fs.student_id = ? AND fs.status = 'active'";
    
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("ii", $selection_id, $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $deadline_hours = $row['cancel_deadline_hours'] ?? 2;
            $hours_passed = $row['hours_passed'];
            
            if ($hours_passed <= $deadline_hours) {
                return [
                    'can_cancel' => true,
                    'deadline_hours' => $deadline_hours,
                    'hours_passed' => $hours_passed,
                    'remaining_hours' => $deadline_hours - $hours_passed,
                    'selection' => $row
                ];
            }
        }
        $stmt->close();
    }
    
    return ['can_cancel' => false];
}

// ============ پردازش POST ============
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $errors[] = "خطای امنیتی. لطفا دوباره تلاش کنید.";
    } else {
        // پردازش انتخاب غذا
        if (isset($_POST['menu_id'])) {
            $menu_id = filter_var($_POST['menu_id'], FILTER_VALIDATE_INT, ['min_range' => 1]);
            
            if ($menu_id) {
                $student_id = $_SESSION['user_id'];
                $selection_date = date('Y-m-d');
                
                // دریافت قیمت غذا
                $priceQuery = "SELECT price FROM food_menu WHERE id = ?";
                $stmt = $conn->prepare($priceQuery);
                $food_price = 0;
                if ($stmt) {
                    $stmt->bind_param("i", $menu_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $food_price = $row['price'] ?? 0;
                    }
                    $stmt->close();
                }
                
                // بررسی آیا قبلا انتخاب فعال دارد
                $checkQuery = "SELECT * FROM food_selection 
                               WHERE student_id = ? AND menu_id = ? AND selection_date = ? AND status = 'active'";
                $stmt = $conn->prepare($checkQuery);
                
                if ($stmt) {
                    $stmt->bind_param("iis", $student_id, $menu_id, $selection_date);
                    $stmt->execute();
                    
                    if ($stmt->get_result()->num_rows == 0) {
                        // بررسی موجودی کیف پول
                        $wallet_balance = getWalletBalance($conn, $student_id);
                        
                        if ($wallet_balance >= $food_price || $food_price == 0) {
                            // شروع تراکنش
                            $conn->begin_transaction();
                            
                            try {
                                // ثبت انتخاب غذا
                                $insertQuery = "INSERT INTO food_selection (student_id, menu_id, selection_date, status) VALUES (?, ?, ?, 'active')";
                                $insertStmt = $conn->prepare($insertQuery);
                                $insertStmt->bind_param("iis", $student_id, $menu_id, $selection_date);
                                $insertStmt->execute();
                                $selection_id = $conn->insert_id;
                                
                                // اگر غذا قیمت دارد، از کیف پول کسر کن
                                if ($food_price > 0) {
                                    // ثبت تراکنش
                                    $transQuery = "INSERT INTO wallet_transactions 
                                                   (student_id, type, amount, description, reference_id, status) 
                                                   VALUES (?, 'food_payment', ?, 'پرداخت هزینه غذا', ?, 'completed')";
                                    $transStmt = $conn->prepare($transQuery);
                                    $reference_id = 'FOOD-' . date('Ymd') . '-' . $menu_id . '-' . $selection_id;
                                    $transStmt->bind_param("ids", $student_id, $food_price, $reference_id);
                                    $transStmt->execute();
                                    $transaction_id = $conn->insert_id;
                                    
                                    // به‌روزرسانی کیف پول
                                    $updateWallet = "UPDATE student_wallet 
                                                     SET balance = balance - ?, 
                                                     last_updated = NOW() 
                                                     WHERE student_id = ?";
                                    $walletStmt = $conn->prepare($updateWallet);
                                    $walletStmt->bind_param("di", $food_price, $student_id);
                                    $walletStmt->execute();
                                    
                                    // اگر رکورد کیف پول وجود ندارد، ایجاد کن
                                    if ($walletStmt->affected_rows == 0) {
                                        $insertWallet = "INSERT INTO student_wallet (student_id, balance) 
                                                         VALUES (?, -?) 
                                                         ON DUPLICATE KEY UPDATE 
                                                         balance = balance - VALUES(balance)";
                                        $insWalletStmt = $conn->prepare($insertWallet);
                                        $insWalletStmt->bind_param("id", $student_id, $food_price);
                                        $insWalletStmt->execute();
                                    }
                                }
                                
                                // ثبت لاگ
                                $logQuery = "INSERT INTO activity_logs (user_id, action, details, ip_address) 
                                             VALUES (?, 'food_selection', ?, ?)";
                                $logStmt = $conn->prepare($logQuery);
                                $details = "انتخاب غذا با ID: $menu_id - قیمت: " . number_format($food_price) . " تومان";
                                $logStmt->bind_param("iss", $student_id, $details, $_SERVER['REMOTE_ADDR']);
                                $logStmt->execute();
                                
                                // تایید تراکنش
                                $conn->commit();
                                
                                $_SESSION['success'] = "غذا با موفقیت انتخاب شد" . ($food_price > 0 ? " و مبلغ " . number_format($food_price) . " تومان از کیف پول شما کسر شد." : "");
                                header('Location: student_dashboard.php?success=1');
                                exit();
                                
                            } catch (Exception $e) {
                                $conn->rollback();
                                $errors[] = "خطا در ثبت انتخاب غذا: " . $e->getMessage();
                            }
                        } else {
                            $errors[] = "موجودی کیف پول شما کافی نیست. لطفا کیف پول خود را شارژ کنید.";
                        }
                    } else {
                        $errors[] = "این غذا قبلاً انتخاب شده است";
                    }
                    $stmt->close();
                }
            }
        }
        // پردازش لغو انتخاب غذا
        elseif (isset($_POST['cancel_food'])) {
            $selection_id = filter_var($_POST['selection_id'], FILTER_VALIDATE_INT, ['min_range' => 1]);
            
            if ($selection_id) {
                $student_id = $_SESSION['user_id'];
                
                // بررسی امکان لغو
                $cancel_check = canCancelFood($conn, $selection_id, $student_id);
                
                if ($cancel_check['can_cancel']) {
                    $selection = $cancel_check['selection'];
                    $menu_id = $selection['menu_id'];
                    
                    // دریافت قیمت غذا
                    $priceQuery = "SELECT price FROM food_menu WHERE id = ?";
                    $stmt = $conn->prepare($priceQuery);
                    $food_price = 0;
                    if ($stmt) {
                        $stmt->bind_param("i", $menu_id);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        if ($row = $result->fetch_assoc()) {
                            $food_price = $row['price'] ?? 0;
                        }
                        $stmt->close();
                    }
                    
                    // شروع تراکنش
                    $conn->begin_transaction();
                    
                    try {
                        // آپدیت وضعیت انتخاب غذا به لغو شده
                        $updateQuery = "UPDATE food_selection 
                                        SET status = 'cancelled', 
                                        cancelled_at = NOW() 
                                        WHERE id = ? AND student_id = ?";
                        $updateStmt = $conn->prepare($updateQuery);
                        $updateStmt->bind_param("ii", $selection_id, $student_id);
                        $updateStmt->execute();
                        
                        // اگر غذا قیمت داشته، مبلغ به کیف پول برگردانده شود
                        if ($food_price > 0) {
                            // ثبت تراکنش بازگشت وجه
                            $transQuery = "INSERT INTO wallet_transactions 
                                           (student_id, type, amount, description, reference_id, status) 
                                           VALUES (?, 'food_cancel', ?, 'لغو انتخاب غذا و بازگشت وجه', ?, 'completed')";
                            $transStmt = $conn->prepare($transQuery);
                            $reference_id = 'CANCEL-' . date('Ymd') . '-' . $selection_id;
                            $transStmt->bind_param("ids", $student_id, $food_price, $reference_id);
                            $transStmt->execute();
                            
                            // بازگرداندن مبلغ به کیف پول
                            $updateWallet = "UPDATE student_wallet 
                                             SET balance = balance + ?, 
                                             last_updated = NOW() 
                                             WHERE student_id = ?";
                            $walletStmt = $conn->prepare($updateWallet);
                            $walletStmt->bind_param("di", $food_price, $student_id);
                            $walletStmt->execute();
                        }
                        
                        // ثبت لاگ
                        $logQuery = "INSERT INTO activity_logs (user_id, action, details, ip_address) 
                                     VALUES (?, 'food_cancellation', ?, ?)";
                        $logStmt = $conn->prepare($logQuery);
                        $details = "لغو انتخاب غذا با ID: $selection_id - غذا ID: $menu_id";
                        $logStmt->bind_param("iss", $student_id, $details, $_SERVER['REMOTE_ADDR']);
                        $logStmt->execute();
                        
                        // تایید تراکنش
                        $conn->commit();
                        
                        $_SESSION['success'] = "انتخاب غذا با موفقیت لغو شد" . ($food_price > 0 ? " و مبلغ " . number_format($food_price) . " تومان به کیف پول شما بازگردانده شد." : "");
                        header('Location: student_dashboard.php?success=cancel');
                        exit();
                        
                    } catch (Exception $e) {
                        $conn->rollback();
                        $errors[] = "خطا در لغو انتخاب غذا: " . $e->getMessage();
                    }
                } else {
                    if (isset($cancel_check['selection'])) {
                        $deadline = $cancel_check['selection']['cancel_deadline_hours'] ?? 2;
                        $errors[] = "مهلت لغو این غذا گذشته است. حداکثر تا $deadline ساعت پس از انتخاب امکان لغو وجود دارد.";
                    } else {
                        $errors[] = "انتخاب غذا یافت نشد یا قبلاً لغو شده است.";
                    }
                }
            } else {
                $errors[] = "شناسه انتخاب نامعتبر است";
            }
        }
        // پردازش شارژ کیف پول
        elseif (isset($_POST['charge_wallet'])) {
            $amount = filter_var($_POST['amount'], FILTER_VALIDATE_FLOAT);
            
            if ($amount && $amount > 0) {
                $student_id = $_SESSION['user_id'];
                
                $conn->begin_transaction();
                
                try {
                    // ثبت تراکنش واریز
                    $transQuery = "INSERT INTO wallet_transactions 
                                   (student_id, type, amount, description, status) 
                                   VALUES (?, 'deposit', ?, 'شارژ کیف پول', 'completed')";
                    $transStmt = $conn->prepare($transQuery);
                    $transStmt->bind_param("id", $student_id, $amount);
                    $transStmt->execute();
                    
                    // به‌روزرسانی کیف پول
                    $updateQuery = "INSERT INTO student_wallet (student_id, balance) 
                                    VALUES (?, ?) 
                                    ON DUPLICATE KEY UPDATE 
                                    balance = balance + VALUES(balance), 
                                    last_updated = NOW()";
                    $updateStmt = $conn->prepare($updateQuery);
                    $updateStmt->bind_param("id", $student_id, $amount);
                    $updateStmt->execute();
                    
                    // ثبت لاگ
                    $logQuery = "INSERT INTO activity_logs (user_id, action, details, ip_address) 
                                 VALUES (?, 'wallet_charge', ?, ?)";
                    $logStmt = $conn->prepare($logQuery);
                    $details = "شارژ کیف پول به مبلغ " . number_format($amount) . " تومان";
                    $logStmt->bind_param("iss", $student_id, $details, $_SERVER['REMOTE_ADDR']);
                    $logStmt->execute();
                    
                    $conn->commit();
                    
                    $_SESSION['success'] = "کیف پول شما با موفقیت به مبلغ " . number_format($amount) . " تومان شارژ شد.";
                    header('Location: student_dashboard.php#wallet');
                    exit();
                    
                } catch (Exception $e) {
                    $conn->rollback();
                    $errors[] = "خطا در شارژ کیف پول: " . $e->getMessage();
                }
            } else {
                $errors[] = "مبلغ وارد شده نامعتبر است";
            }
        }
        // پردازش پرداخت شهریه
        elseif (isset($_POST['pay_tuition'])) {
            $payment_id = filter_var($_POST['payment_id'], FILTER_VALIDATE_INT);
            
            if ($payment_id) {
                $student_id = $_SESSION['user_id'];
                
                // دریافت اطلاعات پرداخت
                $paymentQuery = "SELECT amount, month FROM tuition_payments 
                                WHERE id = ? AND student_id = ? AND status = 'pending'";
                $stmt = $conn->prepare($paymentQuery);
                
                if ($stmt) {
                    $stmt->bind_param("ii", $payment_id, $student_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    
                    if ($row = $result->fetch_assoc()) {
                        $amount = $row['amount'];
                        $month = $row['month'];
                        
                        // بررسی موجودی کیف پول
                        $wallet_balance = getWalletBalance($conn, $student_id);
                        
                        if ($wallet_balance >= $amount) {
                            $conn->begin_transaction();
                            
                            try {
                                // ثبت تراکنش پرداخت
                                $transQuery = "INSERT INTO wallet_transactions 
                                               (student_id, type, amount, description, status) 
                                               VALUES (?, 'tuition_payment', ?, 'پرداخت شهریه ماه $month', 'completed')";
                                $transStmt = $conn->prepare($transQuery);
                                $transStmt->bind_param("id", $student_id, $amount);
                                $transStmt->execute();
                                $transaction_id = $conn->insert_id;
                                
                                // کسر از کیف پول
                                $updateWallet = "UPDATE student_wallet 
                                                 SET balance = balance - ?, 
                                                 last_updated = NOW() 
                                                 WHERE student_id = ?";
                                $walletStmt = $conn->prepare($updateWallet);
                                $walletStmt->bind_param("di", $amount, $student_id);
                                $walletStmt->execute();
                                
                                // به‌روزرسانی وضعیت پرداخت
                                $updatePayment = "UPDATE tuition_payments 
                                                  SET status = 'paid', 
                                                  payment_method = 'wallet', 
                                                  transaction_id = ?, 
                                                  paid_at = NOW() 
                                                  WHERE id = ?";
                                $paymentStmt = $conn->prepare($updatePayment);
                                $paymentStmt->bind_param("ii", $transaction_id, $payment_id);
                                $paymentStmt->execute();
                                
                                // ثبت لاگ
                                $logQuery = "INSERT INTO activity_logs (user_id, action, details, ip_address) 
                                             VALUES (?, 'tuition_payment', ?, ?)";
                                $logStmt = $conn->prepare($logQuery);
                                $details = "پرداخت شهریه ماه $month به مبلغ " . number_format($amount) . " تومان";
                                $logStmt->bind_param("iss", $student_id, $details, $_SERVER['REMOTE_ADDR']);
                                $logStmt->execute();
                                
                                $conn->commit();
                                
                                $_SESSION['success'] = "شهریه ماه $month با موفقیت پرداخت شد.";
                                header('Location: student_dashboard.php#wallet');
                                exit();
                                
                            } catch (Exception $e) {
                                $conn->rollback();
                                $errors[] = "خطا در پرداخت شهریه: " . $e->getMessage();
                            }
                        } else {
                            $errors[] = "موجودی کیف پول شما کافی نیست. لطفا کیف پول خود را شارژ کنید.";
                        }
                    } else {
                        $errors[] = "پرداخت مورد نظر یافت نشد یا قبلاً پرداخت شده است.";
                    }
                    $stmt->close();
                }
            }
        }
        // پردازش تغییر رمز عبور
        elseif (isset($_POST['change_password'])) {
            $current_password = $_POST['current_password'] ?? '';
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            $user_id = $_SESSION['user_id'];
            
            $errors = [];
            
            if (empty($current_password)) {
                $errors[] = "رمز عبور فعلی را وارد کنید";
            }
            if (empty($new_password)) {
                $errors[] = "رمز عبور جدید را وارد کنید";
            } elseif (strlen($new_password) < 6) {
                $errors[] = "رمز عبور جدید باید حداقل ۶ کاراکتر باشد";
            }
            if ($new_password !== $confirm_password) {
                $errors[] = "رمز عبور جدید با تأییدیه مطابقت ندارد";
            }
            
            if (empty($errors)) {
                // بررسی رمز فعلی
                $checkQuery = "SELECT password FROM users WHERE id = ?";
                $stmt = $conn->prepare($checkQuery);
                if ($stmt) {
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    
                    if ($result->num_rows > 0) {
                        $user = $result->fetch_assoc();
                        
                        if (password_verify($current_password, $user['password'])) {
                            // بروزرسانی رمز جدید
                            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                            $updateQuery = "UPDATE users SET password = ? WHERE id = ?";
                            $updateStmt = $conn->prepare($updateQuery);
                            
                            if ($updateStmt) {
                                $updateStmt->bind_param("si", $hashed_password, $user_id);
                                
                                if ($updateStmt->execute()) {
                                    $password_success = "رمز عبور با موفقیت تغییر یافت";
                                } else {
                                    $errors[] = "خطا در بروزرسانی رمز عبور: " . $conn->error;
                                }
                                $updateStmt->close();
                            } else {
                                $errors[] = "خطا در آماده‌سازی کوئری بروزرسانی";
                            }
                        } else {
                            $errors[] = "رمز عبور فعلی اشتباه است";
                        }
                    } else {
                        $errors[] = "کاربر یافت نشد";
                    }
                    $stmt->close();
                } else {
                    $errors[] = "خطا در آماده‌سازی کوئری: " . $conn->error;
                }
            }
        }
        // پردازش ثبت تیکت جدید
        elseif (isset($_POST['submit_ticket'])) {
            $student_id = $_SESSION['user_id'];
            $ticket_title = trim($_POST['ticket_title'] ?? '');
            $ticket_message = trim($_POST['ticket_message'] ?? '');
            $ticket_category = $_POST['ticket_category'] ?? 'general';
            $ticket_priority = $_POST['ticket_priority'] ?? 'medium';
            
            // اعتبارسنجی
            if (empty($ticket_title)) {
                $errors[] = "عنوان تیکت را وارد کنید";
            } elseif (strlen($ticket_title) < 5) {
                $errors[] = "عنوان تیکت باید حداقل ۵ کاراکتر باشد";
            }
            
            if (empty($ticket_message)) {
                $errors[] = "پیام تیکت را وارد کنید";
            } elseif (strlen($ticket_message) < 10) {
                $errors[] = "پیام تیکت باید حداقل ۱۰ کاراکتر باشد";
            }
            
            if (empty($errors)) {
                // ثبت تیکت جدید
                $insertQuery = "INSERT INTO tickets (student_id, title, message, category, priority, status, created_at) 
                                VALUES (?, ?, ?, ?, ?, 'open', NOW())";
                $stmt = $conn->prepare($insertQuery);
                
                if ($stmt) {
                    $stmt->bind_param("issss", $student_id, $ticket_title, $ticket_message, $ticket_category, $ticket_priority);
                    
                    if ($stmt->execute()) {
                        $ticket_success = "تیکت شما با موفقیت ثبت شد. پاسخ مدیریت به زودی ارسال می‌شود.";
                    } else {
                        $errors[] = "خطا در ثبت تیکت: " . $conn->error;
                    }
                    $stmt->close();
                } else {
                    $errors[] = "خطا در آماده‌سازی کوئری ثبت تیکت";
                }
            }
        }
    }
}

// نمایش پیام‌های session
if (isset($_SESSION['success'])) {
    $success_message = $_SESSION['success'];
    unset($_SESSION['success']);
}

if (isset($_SESSION['error'])) {
    $errors[] = $_SESSION['error'];
    unset($_SESSION['error']);
}

// تاریخ امروز برای کوئری‌ها
$today = date('Y-m-d');

// ============ دریافت اطلاعات آماری ============
// آمار غذایی امروز
$statsQuery = "SELECT 
    (SELECT COUNT(*) FROM food_selection WHERE student_id = ? AND selection_date = ? AND status = 'active') as selected_today,
    (SELECT COUNT(*) FROM food_menu WHERE meal_date = ?) as total_meals";

$stmt = $conn->prepare($statsQuery);
if ($stmt) {
    $stmt->bind_param("iss", $student_id, $today, $today);
    $stmt->execute();
    $statsResult = $stmt->get_result();
    $stats = $statsResult->fetch_assoc();
    $stmt->close();
} else {
    $stats = ['selected_today' => 0, 'total_meals' => 0];
}

// ============ دریافت اطلاعات کیف پول ============
$wallet_balance = getWalletBalance($conn, $student_id);
$recent_transactions = getRecentTransactions($conn, $student_id, 5);
$tuition_status = getTuitionStatus($conn, $student_id);

// ============ دریافت اطلاعات تیکت‌ها ============
$tickets = [];
$open_tickets_count = 0;

$checkTicketsTable = "SHOW TABLES LIKE 'tickets'";
$result = $conn->query($checkTicketsTable);
if ($result->num_rows > 0) {
    $ticketsQuery = "SELECT * FROM tickets WHERE student_id = ? ORDER BY created_at DESC LIMIT 10";
    $stmt = $conn->prepare($ticketsQuery);
    if ($stmt) {
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $ticketsResult = $stmt->get_result();
        while ($ticket = $ticketsResult->fetch_assoc()) {
            $tickets[] = $ticket;
        }
        $stmt->close();
    }
    
    $openTicketsQuery = "SELECT COUNT(*) as open_count FROM tickets WHERE student_id = ? AND status = 'open'";
    $stmt = $conn->prepare($openTicketsQuery);
    if ($stmt) {
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $open_tickets_count = $result->fetch_assoc()['open_count'];
        $stmt->close();
    }
}

// ============ دریافت غذاهای انتخاب شده امروز ============
$selected_foods_today = [];
$foodQuery = "SELECT fs.*, fm.food_name, fm.meal_type, fm.price, fm.cancel_deadline_hours,
                     TIMESTAMPDIFF(HOUR, fs.created_at, NOW()) as hours_passed
              FROM food_selection fs
              JOIN food_menu fm ON fs.menu_id = fm.id
              WHERE fs.student_id = ? 
              AND fs.selection_date = ? 
              AND fs.status = 'active'
              ORDER BY fm.meal_type";

$stmt = $conn->prepare($foodQuery);
if ($stmt) {
    $stmt->bind_param("is", $student_id, $today);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $selected_foods_today[] = $row;
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>پنل دانشجویی خوابگاه</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        * {
            font-family: Vazirmatn;
        }
        
        body {
            background-color: #f8f9fa;
        }
        
        .header {
            background-color: #2c3e50;
            color: white;
            padding: 15px 0;
            margin-bottom: 20px;
        }
        
        .date-display {
            background-color: rgba(255,255,255,0.1);
            padding: 8px 15px;
            border-radius: 5px;
        }
        
        .nav-tabs .nav-link {
            color: #555;
        }
        
        .nav-tabs .nav-link.active {
            background-color: #2c3e50;
            color: white;
            border-color: #2c3e50;
        }
        
        .card {
            border: none;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .card-header {
            background-color: #34495e;
            color: white;
            font-weight: bold;
        }
        
        .wallet-card {
            background: linear-gradient(135deg, #3498db, #2c3e50);
            color: white;
            border-radius: 10px;
            padding: 20px;
        }
        
        .wallet-amount {
            font-size: 2rem;
            font-weight: bold;
        }
        
        .meal-badge {
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 0.8rem;
        }
        
        .breakfast-badge { background-color: #f39c12; color: white; }
        .lunch-badge { background-color: #27ae60; color: white; }
        .dinner-badge { background-color: #8e44ad; color: white; }
        
        .food-item {
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            background-color: white;
        }
        
        .selected-food {
            border-color: #27ae60;
            background-color: #f8fff8;
        }
        
        .price-tag {
            color: #e74c3c;
            font-weight: bold;
        }
        
        .transaction-item {
            border-right: 4px solid #3498db;
            padding: 10px;
            margin-bottom: 8px;
            background-color: white;
        }
        
        .transaction-deposit {
            border-right-color: #27ae60;
        }
        
        .transaction-payment {
            border-right-color: #e74c3c;
        }
        
        .btn-primary {
            background-color: #2c3e50;
            border-color: #2c3e50;
        }
        
        .btn-primary:hover {
            background-color: #1a252f;
            border-color: #1a252f;
        }
        
        .btn-success {
            background-color: #27ae60;
            border-color: #27ae60;
        }
        
        .btn-danger {
            background-color: #e74c3c;
            border-color: #e74c3c;
        }
        
        .alert {
            border-radius: 8px;
        }
    </style>
</head>
<body>
    <!-- هدر -->
    <div class="header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h4 class="mb-2">پنل دانشجویی خوابگاه</h4>
                    <div class="user-info">
                        <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong>
                        | شماره دانشجویی: <?php echo htmlspecialchars($_SESSION['student_id']); ?>
                    </div>
                </div>
                <div class="col-md-6 text-md-start text-center">
                    <div class="date-display d-inline-block">
                        <span id="persian-date">
                            <?php 
                            $weekdays = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];
                            $months = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
                            echo $weekdays[date('w')] . ' ' . date('d') . ' ' . $months[date('n') - 1] . ' ' . date('Y');
                            ?>
                        </span>
                        <br>
                        <small id="current-time"><?php echo date('H:i'); ?></small>
                    </div>
                    <a href="logout.php" class="btn btn-outline-light me-2 mt-2">
                        خروج
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- محتوای اصلی -->
    <div class="container">
        <!-- پیام‌ها -->
        <?php if (isset($success_message)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($success_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>
        
        <?php if (!empty($errors)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?php echo htmlspecialchars($error); ?></li>
                <?php endforeach; ?>
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>
        
        <!-- تب‌ها -->
        <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
            <li class="nav-item">
                <button class="nav-link active" id="home-tab" data-bs-toggle="tab" data-bs-target="#home">
                    منوی غذا
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" id="selected-tab" data-bs-toggle="tab" data-bs-target="#selected">
                    انتخاب‌های من
                    <?php if (count($selected_foods_today) > 0): ?>
                    <span class="badge bg-success"><?php echo count($selected_foods_today); ?></span>
                    <?php endif; ?>
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" id="wallet-tab" data-bs-toggle="tab" data-bs-target="#wallet">
                    کیف پول
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" id="ticket-tab" data-bs-toggle="tab" data-bs-target="#ticket">
                    پشتیبانی
                    <?php if ($open_tickets_count > 0): ?>
                    <span class="badge bg-danger"><?php echo $open_tickets_count; ?></span>
                    <?php endif; ?>
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" id="password-tab" data-bs-toggle="tab" data-bs-target="#password">
                    تغییر رمز
                </button>
            </li>
        </ul>
        
        <div class="tab-content" id="myTabContent">
            <!-- تب منوی غذا -->
            <div class="tab-pane fade show active" id="home" role="tabpanel">
                <div class="card">
                    <div class="card-header">
                        منوی غذای امروز - <?php echo date('Y/m/d'); ?>
                        <span class="float-start">
                            موجودی: <strong><?php echo number_format($wallet_balance); ?> تومان</strong>
                        </span>
                    </div>
                    <div class="card-body">
                        <?php
                        // دریافت منوی امروز
                        $foodQuery = "SELECT f.*, 
                                     (SELECT COUNT(*) FROM food_selection fs 
                                      WHERE fs.menu_id = f.id AND fs.student_id = ? 
                                      AND fs.selection_date = ? AND fs.status = 'active') as is_selected
                                     FROM food_menu f 
                                     WHERE f.meal_date = ? 
                                     ORDER BY CASE f.meal_type 
                                         WHEN 'breakfast' THEN 1 
                                         WHEN 'lunch' THEN 2 
                                         WHEN 'dinner' THEN 3 
                                     END";
                        
                        $stmt = $conn->prepare($foodQuery);
                        if ($stmt) {
                            $stmt->bind_param("iss", $student_id, $today, $today);
                            $stmt->execute();
                            $foodResult = $stmt->get_result();
                            
                            if($foodResult->num_rows > 0):
                        ?>
                        <div class="row">
                            <?php while($food = $foodResult->fetch_assoc()): 
                                $isSelected = $food['is_selected'] > 0;
                                $badgeClass = '';
                                $mealName = '';
                                $price = isset($food['price']) ? number_format($food['price']) : '0';
                                $canAfford = ($price == 0 || $wallet_balance >= $food['price']);
                                
                                switch($food['meal_type']) {
                                    case 'breakfast': 
                                        $badgeClass = 'breakfast-badge';
                                        $mealName = 'صبحانه';
                                        break;
                                    case 'lunch': 
                                        $badgeClass = 'lunch-badge';
                                        $mealName = 'ناهار';
                                        break;
                                    case 'dinner': 
                                        $badgeClass = 'dinner-badge';
                                        $mealName = 'شام';
                                        break;
                                }
                            ?>
                            <div class="col-md-6 mb-3">
                                <div class="food-item <?php echo $isSelected ? 'selected-food' : ''; ?>">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <span class="meal-badge <?php echo $badgeClass; ?>">
                                                <?php echo $mealName; ?>
                                            </span>
                                            <h5 class="mt-2"><?php echo htmlspecialchars($food['food_name']); ?></h5>
                                            <?php if(isset($food['description']) && $food['description']): ?>
                                            <p class="text-muted"><?php echo htmlspecialchars($food['description']); ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-end">
                                            <div class="price-tag"><?php echo $price; ?> تومان</div>
                                            <?php if(isset($food['calories']) && $food['calories'] > 0): ?>
                                            <small class="text-muted"><?php echo $food['calories']; ?> کالری</small>
                                            <?php endif; ?>
                                            <?php if(isset($food['is_vegetarian']) && $food['is_vegetarian']): ?>
                                            <div><small class="text-success">گیاهی</small></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    
                                    <div class="mt-3">
                                        <?php if(!$isSelected): ?>
                                            <form method="POST" action="">
                                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                                <input type="hidden" name="menu_id" value="<?php echo $food['id']; ?>">
                                                
                                                <button type="submit" class="btn btn-primary w-100 <?php echo $canAfford ? '' : 'disabled'; ?>"
                                                        <?php echo $canAfford ? '' : 'disabled'; ?>>
                                                    <?php if($canAfford): ?>
                                                        انتخاب این غذا
                                                        <?php if($price > 0): ?>
                                                        <small>(<?php echo $price; ?> تومان)</small>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        موجودی کافی نیست
                                                    <?php endif; ?>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <div class="d-grid gap-2">
                                                <button type="button" class="btn btn-success" disabled>
                                                    انتخاب شده
                                                </button>
                                                <a href="#selected" class="btn btn-outline-danger" onclick="switchToSelectedTab()">
                                                    مشاهده و لغو
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        </div>
                        <?php else: ?>
                        <div class="text-center py-5">
                            <h5 class="text-muted">منوی غذای امروز هنوز اضافه نشده است</h5>
                        </div>
                        <?php endif; 
                            $stmt->close();
                        } else {
                            echo '<div class="alert alert-danger">خطا در دریافت اطلاعات منو</div>';
                        }
                        ?>
                    </div>
                </div>
                
                <!-- آمار غذایی -->
                <div class="row">
                    <?php
                    $selectedToday = $stats['selected_today'] ?? 0;
                    $totalMeals = $stats['total_meals'] ?? 0;
                    ?>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-body text-center">
                                <h3 class="text-success"><?php echo $selectedToday; ?></h3>
                                <p class="text-muted">غذای انتخاب شده امروز</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-body text-center">
                                <h3 class="text-primary"><?php echo $totalMeals; ?></h3>
                                <p class="text-muted">کل وعده‌های امروز</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- تب انتخاب‌های من -->
            <div class="tab-pane fade" id="selected" role="tabpanel">
                <div class="card">
                    <div class="card-header">
                        غذاهای انتخاب شده امروز - <?php echo date('Y/m/d'); ?>
                    </div>
                    <div class="card-body">
                        <?php if(!empty($selected_foods_today)): ?>
                        <div class="alert alert-info">
                            شما می‌توانید انتخاب‌های خود را تا ۲ ساعت پس از ثبت، لغو کنید.
                        </div>
                        
                        <div class="row">
                            <?php foreach($selected_foods_today as $selected): 
                                $mealName = '';
                                $price = isset($selected['price']) ? number_format($selected['price']) : '0';
                                $deadline_hours = $selected['cancel_deadline_hours'] ?? 2;
                                $hours_passed = $selected['hours_passed'] ?? 0;
                                $can_cancel = ($hours_passed <= $deadline_hours);
                                $remaining_hours = $deadline_hours - $hours_passed;
                                
                                switch($selected['meal_type']) {
                                    case 'breakfast': $mealName = 'صبحانه'; break;
                                    case 'lunch': $mealName = 'ناهار'; break;
                                    case 'dinner': $mealName = 'شام'; break;
                                }
                            ?>
                            <div class="col-md-6 mb-3">
                                <div class="food-item selected-food">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h5><?php echo htmlspecialchars($selected['food_name']); ?></h5>
                                            <span class="badge bg-info"><?php echo $mealName; ?></span>
                                            <div class="mt-2">
                                                <span class="text-warning fw-bold">
                                                    <?php echo $price; ?> تومان
                                                </span>
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <small class="text-muted">
                                                <?php echo date('H:i', strtotime($selected['created_at'])); ?>
                                            </small>
                                        </div>
                                    </div>
                                    
                                    <div class="mt-3">
                                        <?php if($can_cancel): ?>
                                            <form method="POST" action="" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                                <input type="hidden" name="cancel_food" value="1">
                                                <input type="hidden" name="selection_id" value="<?php echo $selected['id']; ?>">
                                                
                                                <button type="submit" class="btn btn-danger w-100" 
                                                        onclick="return confirm('آیا مطمئن هستید؟')">
                                                    لغو انتخاب
                                                </button>
                                            </form>
                                            
                                            <div class="text-center mt-2">
                                                <small class="text-muted">
                                                    زمان باقی‌مانده برای لغو: 
                                                    <?php 
                                                    if ($remaining_hours > 0) {
                                                        echo $remaining_hours . ' ساعت';
                                                    } else {
                                                        $remaining_minutes = 60 - (($hours_passed - $deadline_hours) * 60);
                                                        echo round($remaining_minutes) . ' دقیقه';
                                                    }
                                                    ?>
                                                </small>
                                            </div>
                                        <?php else: ?>
                                            <button class="btn btn-secondary w-100" disabled>
                                                مهلت لغو گذشته است
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <?php else: ?>
                        <div class="text-center py-5">
                            <h5 class="text-muted">هیچ غذایی برای امروز انتخاب نکرده‌اید</h5>
                            <p class="text-muted">به تب "منوی غذا" مراجعه کنید و غذای خود را انتخاب نمایید.</p>
                            <a href="#home" class="btn btn-primary" onclick="switchToHomeTab()">
                                بازگشت به منوی غذا
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- تب کیف پول -->
            <div class="tab-pane fade" id="wallet" role="tabpanel">
                <div class="row">
                    <!-- موجودی کیف پول -->
                    <div class="col-md-4">
                        <div class="wallet-card">
                            <h5>موجودی کیف پول</h5>
                            <div class="wallet-amount"><?php echo number_format($wallet_balance); ?> تومان</div>
                            
                            <form method="POST" action="" class="mt-3">
                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                <div class="mb-3">
                                    <label class="form-label">مبلغ شارژ (تومان)</label>
                                    <input type="number" name="amount" id="chargeAmount" class="form-control" 
                                           min="10000" step="10000" required>
                                </div>
                                <div class="mb-3">
                                    <button type="button" class="btn btn-outline-light me-2 charge-btn" data-amount="100000">
                                        ۱۰۰,۰۰۰
                                    </button>
                                    <button type="button" class="btn btn-outline-light me-2 charge-btn" data-amount="200000">
                                        ۲۰۰,۰۰۰
                                    </button>
                                    <button type="button" class="btn btn-outline-light charge-btn" data-amount="500000">
                                        ۵۰۰,۰۰۰
                                    </button>
                                </div>
                                <button type="submit" name="charge_wallet" class="btn btn-light w-100">
                                    شارژ کیف پول
                                </button>
                            </form>
                        </div>
                    </div>
                    
                    <!-- تراکنش‌ها -->
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header">
                                آخرین تراکنش‌ها
                            </div>
                            <div class="card-body">
                                <?php if(!empty($recent_transactions)): ?>
                                <div class="transaction-list">
                                    <?php foreach($recent_transactions as $transaction): 
                                        $typeClass = '';
                                        $typeText = '';
                                        switch($transaction['type']) {
                                            case 'deposit': 
                                                $typeClass = 'transaction-deposit';
                                                $typeText = 'واریز';
                                                break;
                                            case 'food_payment': 
                                                $typeClass = 'transaction-payment';
                                                $typeText = 'پرداخت غذا';
                                                break;
                                            case 'tuition_payment': 
                                                $typeClass = 'transaction-payment';
                                                $typeText = 'پرداخت شهریه';
                                                break;
                                            case 'food_cancel': 
                                                $typeClass = 'transaction-deposit';
                                                $typeText = 'بازگشت وجه';
                                                break;
                                        }
                                    ?>
                                    <div class="transaction-item <?php echo $typeClass; ?>">
                                        <div class="d-flex justify-content-between">
                                            <div>
                                                <strong><?php echo $typeText; ?></strong>
                                                <div class="text-muted">
                                                    <?php echo $transaction['description']; ?>
                                                </div>
                                            </div>
                                            <div class="text-end">
                                                <div class="<?php echo $transaction['type'] == 'deposit' || $transaction['type'] == 'food_cancel' ? 'text-success' : 'text-danger'; ?>">
                                                    <?php echo ($transaction['type'] == 'deposit' || $transaction['type'] == 'food_cancel' ? '+' : '-'); ?>
                                                    <?php echo number_format($transaction['amount']); ?> تومان
                                                </div>
                                                <small class="text-muted">
                                                    <?php echo date('Y/m/d H:i', strtotime($transaction['created_at'])); ?>
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php else: ?>
                                <p class="text-muted">تراکنشی یافت نشد.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- وضعیت شهریه -->
                        <div class="card mt-3">
                            <div class="card-header">
                                وضعیت پرداخت شهریه
                            </div>
                            <div class="card-body">
                                <?php if(!empty($tuition_status)): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>ماه</th>
                                                <th>مبلغ</th>
                                                <th>تاریخ سررسید</th>
                                                <th>وضعیت</th>
                                                <th>عملیات</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach($tuition_status as $payment): 
                                                $statusClass = '';
                                                $statusText = '';
                                                switch($payment['status']) {
                                                    case 'paid': 
                                                        $statusClass = 'badge bg-success';
                                                        $statusText = 'پرداخت شده';
                                                        break;
                                                    case 'pending': 
                                                        $statusClass = 'badge bg-warning';
                                                        $statusText = 'در انتظار پرداخت';
                                                        break;
                                                    case 'overdue': 
                                                        $statusClass = 'badge bg-danger';
                                                        $statusText = 'معوق';
                                                        break;
                                                }
                                            ?>
                                            <tr>
                                                <td><?php echo $payment['month']; ?></td>
                                                <td><?php echo number_format($payment['amount']); ?> تومان</td>
                                                <td><?php echo $payment['due_date']; ?></td>
                                                <td><span class="<?php echo $statusClass; ?>"><?php echo $statusText; ?></span></td>
                                                <td>
                                                    <?php if($payment['status'] == 'pending'): ?>
                                                    <form method="POST" action="" class="d-inline">
                                                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                                        <input type="hidden" name="pay_tuition" value="1">
                                                        <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-primary" 
                                                                onclick="return confirm('آیا از پرداخت شهریه ماه <?php echo $payment['month']; ?> اطمینان دارید؟')">
                                                            پرداخت
                                                        </button>
                                                    </form>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php else: ?>
                                <p class="text-muted">هیچ صورتحساب شهریه‌ای یافت نشد.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- تب پشتیبانی -->
            <div class="tab-pane fade" id="ticket" role="tabpanel">
                <div class="row">
                    <!-- ثبت تیکت جدید -->
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                ثبت تیکت جدید
                            </div>
                            <div class="card-body">
                                <?php if (isset($ticket_success)): ?>
                                <div class="alert alert-success">
                                    <?php echo htmlspecialchars($ticket_success); ?>
                                </div>
                                <?php endif; ?>
                                
                                <form method="POST" action="" id="ticketForm">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    
                                    <div class="mb-3">
                                        <label class="form-label">عنوان تیکت</label>
                                        <input type="text" name="ticket_title" id="ticket_title" 
                                               class="form-control" required>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">دسته‌بندی</label>
                                        <select name="ticket_category" class="form-select">
                                            <option value="general">عمومی</option>
                                            <option value="food">غذا</option>
                                            <option value="financial">مالی</option>
                                            <option value="technical">فنی</option>
                                            <option value="other">سایر</option>
                                        </select>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">اولویت</label>
                                        <select name="ticket_priority" class="form-select">
                                            <option value="low">کم</option>
                                            <option value="medium" selected>متوسط</option>
                                            <option value="high">بالا</option>
                                        </select>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">پیام</label>
                                        <textarea name="ticket_message" id="ticket_message" 
                                                  class="form-control" rows="4" required></textarea>
                                    </div>
                                    
                                    <button type="submit" name="submit_ticket" class="btn btn-primary w-100">
                                        ثبت تیکت
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <!-- تیکت‌های قبلی -->
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                تیکت‌های قبلی
                            </div>
                            <div class="card-body">
                                <?php if(!empty($tickets)): ?>
                                <div class="ticket-list">
                                    <?php foreach($tickets as $ticket): 
                                        $statusClass = '';
                                        $statusText = '';
                                        switch($ticket['status']) {
                                            case 'open': 
                                                $statusClass = 'badge bg-success';
                                                $statusText = 'باز';
                                                break;
                                            case 'inprogress': 
                                                $statusClass = 'badge bg-warning';
                                                $statusText = 'در دست بررسی';
                                                break;
                                            case 'closed': 
                                                $statusClass = 'badge bg-secondary';
                                                $statusText = 'بسته';
                                                break;
                                        }
                                        
                                        $priorityClass = '';
                                        switch($ticket['priority']) {
                                            case 'high': $priorityClass = 'badge bg-danger'; break;
                                            case 'medium': $priorityClass = 'badge bg-warning'; break;
                                            case 'low': $priorityClass = 'badge bg-info'; break;
                                        }
                                    ?>
                                    <div class="card mb-2">
                                        <div class="card-body">
                                            <div class="d-flex justify-content-between align-items-start">
                                                <div>
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($ticket['title']); ?></h6>
                                                    <span class="<?php echo $priorityClass; ?> me-1">
                                                        <?php echo $ticket['priority']; ?>
                                                    </span>
                                                    <span class="<?php echo $statusClass; ?>">
                                                        <?php echo $statusText; ?>
                                                    </span>
                                                </div>
                                                <small class="text-muted">
                                                    <?php echo date('Y/m/d', strtotime($ticket['created_at'])); ?>
                                                </small>
                                            </div>
                                            <p class="mt-2 mb-1"><?php echo htmlspecialchars(substr($ticket['message'], 0, 100)) . '...'; ?></p>
                                            <?php if($ticket['admin_reply']): ?>
                                            <div class="alert alert-info mt-2 p-2">
                                                <strong>پاسخ مدیریت:</strong><br>
                                                <?php echo htmlspecialchars($ticket['admin_reply']); ?>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php else: ?>
                                <p class="text-muted">هیچ تیکتی ثبت نکرده‌اید.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- تب تغییر رمز -->
            <div class="tab-pane fade" id="password" role="tabpanel">
                <div class="card">
                    <div class="card-header">
                        تغییر رمز عبور
                    </div>
                    <div class="card-body">
                        <?php if (isset($password_success)): ?>
                        <div class="alert alert-success">
                            <?php echo htmlspecialchars($password_success); ?>
                        </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="" id="passwordForm">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                            
                            <div class="mb-3">
                                <label class="form-label">رمز عبور فعلی</label>
                                <input type="password" name="current_password" 
                                       class="form-control" required>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">رمز عبور جدید</label>
                                <input type="password" name="new_password" id="new_password" 
                                       class="form-control" minlength="6" required>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">تکرار رمز عبور جدید</label>
                                <input type="password" name="confirm_password" id="confirm_password" 
                                       class="form-control" required>
                                <div id="passwordMatch" class="form-text"></div>
                            </div>
                            
                            <button type="submit" name="change_password" class="btn btn-primary w-100">
                                تغییر رمز عبور
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // مدیریت انتخاب مبلغ شارژ
        document.querySelectorAll('.charge-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.querySelectorAll('.charge-btn').forEach(b => {
                    b.classList.remove('active');
                    b.classList.remove('btn-light');
                    b.classList.add('btn-outline-light');
                });
                
                this.classList.add('active');
                this.classList.remove('btn-outline-light');
                this.classList.add('btn-light');
                
                const amount = this.getAttribute('data-amount');
                document.getElementById('chargeAmount').value = amount;
            });
        });
        
        // تغییر تب‌ها
        function switchToSelectedTab() {
            const tab = new bootstrap.Tab(document.querySelector('#selected-tab'));
            tab.show();
        }
        
        function switchToHomeTab() {
            const tab = new bootstrap.Tab(document.querySelector('#home-tab'));
            tab.show();
        }
        
        // اعتبارسنجی فرم تیکت
        const ticketForm = document.getElementById('ticketForm');
        if (ticketForm) {
            ticketForm.addEventListener('submit', function(e) {
                const title = document.getElementById('ticket_title').value.trim();
                const message = document.getElementById('ticket_message').value.trim();
                
                if (title.length < 5) {
                    e.preventDefault();
                    alert('عنوان تیکت باید حداقل ۵ کاراکتر باشد!');
                    document.getElementById('ticket_title').focus();
                    return false;
                }
                
                if (message.length < 10) {
                    e.preventDefault();
                    alert('پیام تیکت باید حداقل ۱۰ کاراکتر باشد!');
                    document.getElementById('ticket_message').focus();
                    return false;
                }
                
                return true;
            });
        }
        
        // بررسی تطابق رمز عبور
        document.getElementById('confirm_password').addEventListener('keyup', function() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = this.value;
            const matchDiv = document.getElementById('passwordMatch');
            
            if (confirmPassword === '') {
                matchDiv.innerHTML = '';
                return;
            }
            
            if (newPassword === confirmPassword) {
                matchDiv.innerHTML = '<span class="text-success">رمزها مطابقت دارند</span>';
            } else {
                matchDiv.innerHTML = '<span class="text-danger">رمزها مطابقت ندارند</span>';
            }
        });
        
        // به‌روزرسانی زمان
        function updateTime() {
            const now = new Date();
            const hours = now.getHours().toString().padStart(2, '0');
            const minutes = now.getMinutes().toString().padStart(2, '0');
            const timeElement = document.getElementById('current-time');
            
            if (timeElement) {
                timeElement.textContent = hours + ':' + minutes;
            }
        }
        
        setInterval(updateTime, 60000);
        
        // هشدار موجودی کم
        const walletAmount = <?php echo $wallet_balance; ?>;
        if (walletAmount < 100000) {
            setTimeout(() => {
                const alertDiv = document.createElement('div');
                alertDiv.className = 'alert alert-warning alert-dismissible fade show position-fixed bottom-0 end-0 m-3';
                alertDiv.style.zIndex = '9999';
                alertDiv.style.maxWidth = '300px';
                alertDiv.innerHTML = `
                    <strong>موجودی کم!</strong><br>
                    موجودی کیف پول شما کمتر از ۱۰۰,۰۰۰ تومان است.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                `;
                document.body.appendChild(alertDiv);
            }, 3000);
        }
    </script>
</body>
</html>