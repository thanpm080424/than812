<?php
/**
 * Helper Functions - ENHANCED VERSION
 * MonkeyGym Management System
 * Updated: 09/12/2025 - Security fixes applied
 */

// ============================================================================
// SESSION MANAGEMENT
// ============================================================================

/**
 * Start session if not already started
 */
function startSession() {
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    startSession();
    return isset($_SESSION['user_id']) && isset($_SESSION['vai_tro']);
}

/**
 * Check if user has specific role(s)
 */
function hasRole($roles) {
    startSession();
    if (!isLoggedIn()) return false;
    
    if (is_array($roles)) {
        return in_array($_SESSION['vai_tro'], $roles);
    }
    return $_SESSION['vai_tro'] === $roles;
}

// ============================================================================
// CSRF PROTECTION
// ============================================================================

/**
 * Generate CSRF token
 */
function generateCSRFToken() {
    startSession();
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate CSRF token
 */
function validateCSRFToken($token) {
    startSession();
    if (!isset($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Output CSRF token input field
 */
function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(generateCSRFToken()) . '">';
}

// ============================================================================
// RATE LIMITING
// ============================================================================

/**
 * Check rate limit for an action
 * 
 * @param string $action Action identifier
 * @param int $limit Max requests allowed
 * @param int $window Time window in seconds
 * @return bool True if allowed, false if exceeded
 */
function checkRateLimit($action, $limit = 5, $window = 60) {
    startSession();
    
    $key = $action . '_' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    
    if (!isset($_SESSION['rate_limit'][$key])) {
        $_SESSION['rate_limit'][$key] = [
            'count' => 1,
            'start_time' => time()
        ];
        return true;
    }
    
    $data = $_SESSION['rate_limit'][$key];
    
    // Reset if window expired
    if (time() - $data['start_time'] > $window) {
        $_SESSION['rate_limit'][$key] = [
            'count' => 1,
            'start_time' => time()
        ];
        return true;
    }
    
    // Check limit
    if ($data['count'] >= $limit) {
        return false;
    }
    
    // Increment counter
    $_SESSION['rate_limit'][$key]['count']++;
    return true;
}

// ============================================================================
// NAVIGATION
// ============================================================================

/**
 * Redirect to URL
 */
function redirect($url) {
    header("Location: " . SITE_URL . "/" . $url);
    exit();
}

/**
 * JSON response
 */
function jsonResponse($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit();
}

// ============================================================================
// INPUT SANITIZATION & VALIDATION
// ============================================================================

/**
 * Sanitize input data
 * 
 * @param mixed $data Data to sanitize
 * @param string $context Context: html, url, js, filename
 * @return mixed Sanitized data
 */
function sanitize($data, $context = 'html') {
    if (is_array($data)) {
        return array_map(function($item) use ($context) {
            return sanitize($item, $context);
        }, $data);
    }
    
    $data = trim($data);
    $data = stripslashes($data);
    
    switch ($context) {
        case 'html':
            return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
        case 'url':
            return urlencode($data);
        case 'js':
            return json_encode($data);
        case 'filename':
            return preg_replace('/[^a-zA-Z0-9_.-]/', '', $data);
        default:
            return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Validate email format
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate Vietnamese phone number
 */
function validatePhone($phone) {
    $phone = preg_replace('/[^0-9]/', '', $phone);
    return preg_match('/^(0|84)(3|5|7|8|9)[0-9]{8}$/', $phone);
}

/**
 * Validate date format and range
 */
function validateDate($date, $minDate = null, $maxDate = null) {
    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) {
        return false;
    }
    
    if ($minDate && $d < new DateTime($minDate)) {
        return false;
    }
    
    if ($maxDate && $d > new DateTime($maxDate)) {
        return false;
    }
    
    return true;
}

/**
 * Validate numeric range
 */
function validateNumericRange($value, $min, $max) {
    if (!is_numeric($value)) {
        return false;
    }
    $value = floatval($value);
    return $value >= $min && $value <= $max;
}

/**
 * Validate string length
 */
function validateLength($string, $min, $max) {
    $length = mb_strlen($string, 'UTF-8');
    return $length >= $min && $length <= $max;
}

// ============================================================================
// PASSWORD MANAGEMENT
// ============================================================================

/**
 * Hash password
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

/**
 * Verify password
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Generate strong random password
 */
function generateStrongPassword($length = 12) {
    $lowercase = 'abcdefghijklmnopqrstuvwxyz';
    $uppercase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $numbers = '0123456789';
    $special = '!@#$%';
    
    $all = $lowercase . $uppercase . $numbers . $special;
    $password = '';
    
    // Ensure at least 1 of each type
    $password .= $lowercase[random_int(0, strlen($lowercase) - 1)];
    $password .= $uppercase[random_int(0, strlen($uppercase) - 1)];
    $password .= $numbers[random_int(0, strlen($numbers) - 1)];
    $password .= $special[random_int(0, strlen($special) - 1)];
    
    // Fill the rest
    for ($i = 4; $i < $length; $i++) {
        $password .= $all[random_int(0, strlen($all) - 1)];
    }
    
    // Shuffle
    return str_shuffle($password);
}

// ============================================================================
// FILE UPLOAD - ENHANCED SECURITY
// ============================================================================

/**
 * Upload file with security checks
 */
function uploadFile($file, $folder = 'uploads') {
    // 1. Validate file was uploaded
    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return ['success' => false, 'message' => 'File không hợp lệ'];
    }
    
    // 2. Check file size
    if ($file['size'] > MAX_FILE_SIZE) {
        return ['success' => false, 'message' => 'File quá lớn (max 5MB)'];
    }
    
    // 3. Check MIME type (real check)
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'application/pdf' => 'pdf'
    ];
    
    if (!array_key_exists($mimeType, $allowedMimes)) {
        return ['success' => false, 'message' => 'File type không được phép'];
    }
    
    // 4. Setup target directory with safe permissions
    $target_dir = __DIR__ . "/../public/" . $folder . "/";
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0755, true);
    }
    
    // 5. Sanitize and create safe filename
    $extension = $allowedMimes[$mimeType];
    $basename = pathinfo($file['name'], PATHINFO_FILENAME);
    $basename = preg_replace('/[^a-zA-Z0-9_-]/', '', $basename);
    $basename = substr($basename, 0, 50); // Limit length
    
    if (empty($basename)) {
        $basename = 'file';
    }
    
    $filename = uniqid() . '_' . $basename . '.' . $extension;
    $target_file = $target_dir . $filename;
    
    // 6. Move file
    if (move_uploaded_file($file['tmp_name'], $target_file)) {
        // Set proper permissions
        chmod($target_file, 0644);
        return ['success' => true, 'path' => $folder . '/' . $filename];
    }
    
    return ['success' => false, 'message' => 'Lỗi upload file'];
}

// ============================================================================
// QR CODE
// ============================================================================

/**
 * Generate QR Code
 */
function generateQRCode($data, $filename) {
    require_once __DIR__ . '/../vendor/autoload.php';
    
    try {
        $qrCode = new \Endroid\QrCode\QrCode($data);
        $qrCode->setSize(300);
        $qrCode->setMargin(10);
        
        $path = QR_PATH . $filename . '.png';
        $qrCode->writeFile($path);
        
        return 'uploads/qr/' . $filename . '.png';
    } catch (Exception $e) {
        error_log("QR Code generation failed: " . $e->getMessage());
        return false;
    }
}

// ============================================================================
// FORMATTING FUNCTIONS
// ============================================================================

/**
 * Format currency VND
 */
function formatCurrency($amount) {
    return number_format($amount, 0, ',', '.') . 'đ';
}

/**
 * Format date
 */
function formatDate($date, $format = 'd/m/Y') {
    if (!$date) return '';
    return date($format, strtotime($date));
}

/**
 * Format datetime
 */
function formatDateTime($datetime, $format = 'd/m/Y H:i') {
    if (!$datetime) return '';
    return date($format, strtotime($datetime));
}

/**
 * Calculate days difference
 */
function daysDifference($date1, $date2 = null) {
    if (!$date2) $date2 = date('Y-m-d');
    
    $datetime1 = new DateTime($date1);
    $datetime2 = new DateTime($date2);
    $interval = $datetime2->diff($datetime1);
    
    return $interval->days * ($interval->invert ? -1 : 1);
}

/**
 * Get package status
 */
function getPackageStatus($endDate) {
    $days = daysDifference($endDate);
    
    if ($days < 0) {
        return ['status' => 'het_han', 'class' => 'danger', 'text' => 'Hết hạn'];
    } elseif ($days <= 7) {
        return ['status' => 'sap_het_han', 'class' => 'warning', 'text' => 'Sắp hết hạn'];
    } else {
        return ['status' => 'dang_hoat_dong', 'class' => 'success', 'text' => 'Hoạt động'];
    }
}

// ============================================================================
// USER MANAGEMENT
// ============================================================================

/**
 * Get user info from session
 */
function getUserInfo() {
    startSession();
    if (!isLoggedIn()) return null;
    
    return [
        'id' => $_SESSION['user_id'],
        'username' => $_SESSION['username'] ?? '',
        'email' => $_SESSION['email'] ?? '',
        'ho_ten' => $_SESSION['ho_ten'] ?? '',
        'vai_tro' => $_SESSION['vai_tro'] ?? '',
        'avatar' => $_SESSION['avatar'] ?? null
    ];
}

// ============================================================================
// FLASH MESSAGES
// ============================================================================

/**
 * Set flash message
 */
function setFlash($type, $message) {
    startSession();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/**
 * Get and clear flash message
 */
function getFlash() {
    startSession();
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// ============================================================================
// UTILITY FUNCTIONS
// ============================================================================

/**
 * Generate random string
 */
function generateRandomString($length = 10) {
    return substr(str_shuffle(str_repeat($x='0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', ceil($length/strlen($x)) )),1,$length);
}

/**
 * Send email (basic)
 */
function sendEmail($to, $subject, $message) {
    $headers = "From: " . SITE_NAME . " <noreply@monkeygym.vn>\r\n";
    $headers .= "Reply-To: noreply@monkeygym.vn\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    
    return mail($to, $subject, $message, $headers);
}

/**
 * Log activity
 */
function logActivity($userId, $action, $details = '') {
    global $db;
    
    if (!isset($db)) return false;
    
    try {
        $sql = "INSERT INTO log_hoat_dong (ma_nguoi_dung, hanh_dong, chi_tiet, ip_address, user_agent) 
                VALUES (?, ?, ?, ?, ?)";
        
        $params = [
            $userId,
            $action,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? '',
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ];
        
        $db->query($sql, $params);
        return true;
    } catch (Exception $e) {
        error_log("Log activity failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Convert Vietnamese to English characters
 */
function convert_vi_to_en($str) {
    $str = preg_replace("/(à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ)/", "a", $str);
    $str = preg_replace("/(è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ)/", "e", $str);
    $str = preg_replace("/(ì|í|ị|ỉ|ĩ)/", "i", $str);
    $str = preg_replace("/(ò|ó|ọ|ỏ|õ|ô|ồ|ố|ộ|ổ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ)/", "o", $str);
    $str = preg_replace("/(ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ)/", "u", $str);
    $str = preg_replace("/(ỳ|ý|ỵ|ỷ|ỹ)/", "y", $str);
    $str = preg_replace("/(đ)/", "d", $str);
    $str = preg_replace("/(À|Á|Ạ|Ả|Ã|Â|Ầ|Ấ|Ậ|Ẩ|Ẫ|Ă|Ằ|Ắ|Ặ|Ẳ|Ẵ)/", "A", $str);
    $str = preg_replace("/(È|É|Ẹ|Ẻ|Ẽ|Ê|Ề|Ế|Ệ|Ể|Ễ)/", "E", $str);
    $str = preg_replace("/(Ì|Í|Ị|Ỉ|Ĩ)/", "I", $str);
    $str = preg_replace("/(Ò|Ó|Ọ|Ỏ|Õ|Ô|Ồ|Ố|Ộ|Ổ|Ỗ|Ơ|Ờ|Ớ|Ợ|Ở|Ỡ)/", "O", $str);
    $str = preg_replace("/(Ù|Ú|Ụ|Ủ|Ũ|Ư|Ừ|Ứ|Ự|Ử|Ữ)/", "U", $str);
    $str = preg_replace("/(Ỳ|Ý|Ỵ|Ỷ|Ỹ)/", "Y", $str);
    $str = preg_replace("/(Đ)/", "D", $str);
    return $str;
}
?>
