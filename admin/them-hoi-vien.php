<?php
/**
 * Add New Member Page - ENHANCED VERSION
 * MonkeyGym Management System
 * Updated: 09/12/2025 - Security fixes applied
 */

require_once '../config/config.php';
require_once '../includes/Database.php';
require_once '../includes/helpers.php';

startSession();

// Check authentication and authorization
if (!isLoggedIn() || !hasRole(['quan_tri', 'nhan_vien'])) {
    redirect('public/login.php');
}

$db = new Database();
$user = getUserInfo();

// Get list of active packages
$packages = $db->select("SELECT * FROM goi_tap WHERE trang_thai = 1 ORDER BY gia ASC");

// Get list of active trainers
$trainers = $db->select("
    SELECT hlv.ma_hlv, nd.ho_ten 
    FROM huan_luyen_vien hlv
    INNER JOIN nguoi_dung nd ON hlv.ma_nguoi_dung = nd.ma_nguoi_dung
    WHERE hlv.trang_thai = 1
    ORDER BY nd.ho_ten ASC
");

$errors = [];
$success = '';

// ============================================================================
// HANDLE FORM SUBMISSION
// ============================================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // CSRF Protection
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = "Invalid CSRF token. Vui lòng thử lại.";
    } else {
        
        // Rate Limiting
        if (!checkRateLimit('create_member', 10, 300)) {
            $errors[] = "Quá nhiều yêu cầu. Vui lòng thử lại sau 5 phút.";
        } else {
            
            try {
                $db->beginTransaction();
                
                // ====================================================================
                // VALIDATE INPUT
                // ====================================================================
                
                // Validate name
                if (empty($_POST['ho_ten'])) {
                    $errors[] = "Họ tên không được trống";
                } elseif (!validateLength($_POST['ho_ten'], 2, 100)) {
                    $errors[] = "Họ tên phải từ 2-100 ký tự";
                }
                
                // Validate email
                if (empty($_POST['email'])) {
                    $errors[] = "Email không được trống";
                } elseif (!validateEmail($_POST['email'])) {
                    $errors[] = "Email không hợp lệ";
                }
                
                // Validate phone
                if (empty($_POST['so_dien_thoai'])) {
                    $errors[] = "Số điện thoại không được trống";
                } elseif (!validatePhone($_POST['so_dien_thoai'])) {
                    $errors[] = "Số điện thoại không hợp lệ (phải là số VN: 0xxx hoặc 84xxx)";
                }
                
                // Validate package selection
                if (empty($_POST['ma_goi'])) {
                    $errors[] = "Vui lòng chọn gói tập";
                }
                
                // Validate birth date if provided
                if (!empty($_POST['ngay_sinh'])) {
                    $minDate = date('Y-m-d', strtotime('-100 years'));
                    $maxDate = date('Y-m-d', strtotime('-15 years'));
                    
                    if (!validateDate($_POST['ngay_sinh'], $minDate, $maxDate)) {
                        $errors[] = "Ngày sinh không hợp lệ (phải từ 15-100 tuổi)";
                    }
                }
                
                // Validate start date
                if (!empty($_POST['ngay_bat_dau'])) {
                    $minDate = date('Y-m-d', strtotime('-30 days'));
                    $maxDate = date('Y-m-d', strtotime('+90 days'));
                    
                    if (!validateDate($_POST['ngay_bat_dau'], $minDate, $maxDate)) {
                        $errors[] = "Ngày bắt đầu không hợp lệ (không quá 30 ngày trước hoặc 90 ngày sau)";
                    }
                } else {
                    $_POST['ngay_bat_dau'] = date('Y-m-d'); // Default to today
                }
                
                // Check for duplicate email
                if (empty($errors)) {
                    $checkEmail = $db->selectOne(
                        "SELECT ma_nguoi_dung FROM nguoi_dung WHERE email = ?", 
                        [sanitize($_POST['email'])]
                    );
                    if ($checkEmail) {
                        $errors[] = "Email đã tồn tại trong hệ thống!";
                    }
                }
                
                // Stop if there are validation errors
                if (!empty($errors)) {
                    throw new Exception(implode("<br>", $errors));
                }
                
                // ====================================================================
                // GENERATE USERNAME
                // ====================================================================
                
                $baseUsername = strtolower(str_replace(' ', '', convert_vi_to_en($_POST['ho_ten'] ?? '')));
                if ($baseUsername === '') $baseUsername = 'member';
                $baseUsername = substr($baseUsername, 0, USERNAME_MAX_LENGTH);
                
                // Generate unique username with retry logic
                $username = '';
                $attempt = 0;
                $maxAttempts = USERNAME_GENERATION_MAX_ATTEMPTS;
                
                do {
                    $suffix = rand(100, 999);
                    $username = $baseUsername . $suffix;
                    
                    $checkUser = $db->selectOne(
                        "SELECT ma_nguoi_dung FROM nguoi_dung WHERE ten_dang_nhap = ?", 
                        [$username]
                    );
                    
                    $attempt++;
                    
                    if ($attempt > $maxAttempts) {
                        throw new Exception("Không thể tạo username sau $maxAttempts lần thử. Vui lòng thử lại.");
                    }
                } while ($checkUser);
                
                // ====================================================================
                // GENERATE STRONG PASSWORD
                // ====================================================================
                
                $password = generateStrongPassword(10);
                
                // ====================================================================
                // INSERT USER
                // ====================================================================
                
                $sqlUser = "INSERT INTO nguoi_dung 
                    (ten_dang_nhap, mat_khau, email, so_dien_thoai, ho_ten, vai_tro) 
                    VALUES (?, ?, ?, ?, ?, 'hoi_vien')";
                
                $userId = $db->insert($sqlUser, [
                    $username,
                    hashPassword($password),
                    sanitize($_POST['email']),
                    sanitize($_POST['so_dien_thoai']),
                    sanitize($_POST['ho_ten'])
                ]);
                
                if (!$userId) {
                    throw new Exception("Lỗi tạo tài khoản người dùng");
                }
                
                // ====================================================================
                // INSERT MEMBER
                // ====================================================================
                
                $qrCode = "MEMBER_" . $userId . "_" . time();
                
                $sqlMember = "INSERT INTO hoi_vien 
                    (ma_nguoi_dung, ngay_sinh, gioi_tinh, dia_chi, ma_qr) 
                    VALUES (?, ?, ?, ?, ?)";
                
                $memberId = $db->insert($sqlMember, [
                    $userId,
                    !empty($_POST['ngay_sinh']) ? $_POST['ngay_sinh'] : null,
                    sanitize($_POST['gioi_tinh']),
                    sanitize($_POST['dia_chi']),
                    $qrCode
                ]);
                
                if (!$memberId) {
                    throw new Exception("Lỗi tạo hồ sơ hội viên");
                }
                
                // ====================================================================
                // GET PACKAGE INFO AND CALCULATE DATES
                // ====================================================================
                
                $package = $db->selectOne(
                    "SELECT * FROM goi_tap WHERE ma_goi = ?", 
                    [sanitize($_POST['ma_goi'])]
                );
                
                if (!$package) {
                    throw new Exception("Gói tập không hợp lệ");
                }
                
                $ngayBatDau = $_POST['ngay_bat_dau'];
                $ngayKetThuc = date('Y-m-d', strtotime($ngayBatDau . ' + ' . $package['thoi_han'] . ' months'));
                
                // ====================================================================
                // INSERT PACKAGE REGISTRATION
                // ====================================================================
                
                $sqlReg = "INSERT INTO dang_ky_goi 
                    (ma_hoi_vien, ma_goi, ma_hlv, ngay_bat_dau, ngay_ket_thuc, 
                     gia_goc, gia_thanh_toan, trang_thai, nguoi_dang_ky, ghi_chu) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'cho_thanh_toan', ?, ?)";
                
                $regId = $db->insert($sqlReg, [
                    $memberId,
                    $package['ma_goi'],
                    !empty($_POST['ma_nv_pt']) ? $_POST['ma_nv_pt'] : null,
                    $ngayBatDau,
                    $ngayKetThuc,
                    $package['gia'],
                    $package['gia'],
                    $user['id'],
                    sanitize($_POST['ghi_chu'] ?? '')
                ]);
                
                if (!$regId) {
                    throw new Exception("Lỗi tạo đăng ký gói tập");
                }
                
                // ====================================================================
                // CREATE PAYMENT RECORD
                // ====================================================================
                
                $sqlPayment = "INSERT INTO thanh_toan 
                    (ma_dang_ky, so_tien, phuong_thuc, trang_thai, nguoi_thu, ghi_chu) 
                    VALUES (?, ?, 'chua_thanh_toan', 'cho_xu_ly', ?, ?)";
                
                $paymentId = $db->insert($sqlPayment, [
                    $regId,
                    $package['gia'],
                    $user['id'],
                    'Thanh toán gói ' . $package['ten_goi'] . ' - ' . $_POST['ho_ten']
                ]);
                
                if (!$paymentId) {
                    throw new Exception("Lỗi tạo phiếu thanh toán");
                }
                
                // ====================================================================
                // COMMIT TRANSACTION
                // ====================================================================
                
                $db->commit();
                
                // ====================================================================
                // LOG ACTIVITY
                // ====================================================================
                
                logActivity(
                    $user['id'], 
                    'CREATE_MEMBER', 
                    "Tạo hội viên: {$_POST['ho_ten']} (ID: $memberId, Username: $username)"
                );
                
                // ====================================================================
                // SAVE CREDENTIALS TO SESSION FOR DISPLAY
                // ====================================================================
                
                $_SESSION['new_member_credentials'] = [
                    'ho_ten' => $_POST['ho_ten'],
                    'email' => $_POST['email'],
                    'username' => $username,
                    'password' => $password,
                    'ma_hoi_vien' => $memberId
                ];
                
                // ====================================================================
                // SUCCESS MESSAGE
                // ====================================================================
                
                setFlash('success', 
                    "Thêm hội viên thành công!<br>" .
                    "Tài khoản: <strong>$username</strong><br>" .
                    "Mật khẩu: <strong>$password</strong><br>" .
                    "<em>Vui lòng ghi chú thông tin đăng nhập để giao cho hội viên.</em>"
                );
                
                redirect('admin/hoi-vien.php');
                
            } catch (Exception $e) {
                $db->rollback();
                $errors[] = $e->getMessage();
                
                // Log error
                error_log("Create member failed: " . $e->getMessage());
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thêm hội viên mới - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f5f7fa; }
        .form-card { background: white; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/admin-sidebar.php'; ?>
    
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="fw-bold mb-0">
                <i class="fas fa-user-plus me-2 text-primary"></i> Thêm hội viên mới
            </h2>
            <a href="hoi-vien.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-2"></i> Quay lại danh sách
            </a>
        </div>
        
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <h6 class="fw-bold"><i class="fas fa-exclamation-triangle me-2"></i>Có lỗi xảy ra:</h6>
                <ul class="mb-0">
                    <?php foreach ($errors as $error): ?>
                        <li><?= $error ?></li>
                    <?php endforeach; ?>
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <form method="POST" class="form-card p-4">
            <?= csrfField() ?>
            
            <h5 class="card-title mb-3 pb-2 border-bottom">
                <i class="fas fa-user me-2 text-primary"></i>Thông tin cá nhân
            </h5>
            
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="form-label fw-bold">Họ tên <span class="text-danger">*</span></label>
                    <input type="text" name="ho_ten" class="form-control" required 
                           value="<?= htmlspecialchars($_POST['ho_ten'] ?? '') ?>"
                           maxlength="100">
                    <small class="text-muted">2-100 ký tự</small>
                </div>
                
                <div class="col-md-3">
                    <label class="form-label fw-bold">Ngày sinh</label>
                    <input type="date" name="ngay_sinh" class="form-control" 
                           value="<?= htmlspecialchars($_POST['ngay_sinh'] ?? '') ?>"
                           min="<?= date('Y-m-d', strtotime('-100 years')) ?>"
                           max="<?= date('Y-m-d', strtotime('-15 years')) ?>">
                    <small class="text-muted">15-100 tuổi</small>
                </div>
                
                <div class="col-md-3">
                    <label class="form-label fw-bold">Giới tính</label>
                    <select name="gioi_tinh" class="form-select">
                        <option value="nam" <?= (($_POST['gioi_tinh'] ?? '') == 'nam') ? 'selected' : '' ?>>Nam</option>
                        <option value="nu" <?= (($_POST['gioi_tinh'] ?? '') == 'nu') ? 'selected' : '' ?>>Nữ</option>
                        <option value="khac" <?= (($_POST['gioi_tinh'] ?? '') == 'khac') ? 'selected' : '' ?>>Khác</option>
                    </select>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label fw-bold">Email <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control" required 
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                    <small class="text-muted">Email hợp lệ</small>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label fw-bold">Số điện thoại <span class="text-danger">*</span></label>
                    <input type="text" name="so_dien_thoai" class="form-control" required 
                           value="<?= htmlspecialchars($_POST['so_dien_thoai'] ?? '') ?>"
                           pattern="[0-9]{10,11}" placeholder="0xxxxxxxxx">
                    <small class="text-muted">Số VN: 0xxx hoặc 84xxx</small>
                </div>
                
                <div class="col-12">
                    <label class="form-label fw-bold">Địa chỉ</label>
                    <input type="text" name="dia_chi" class="form-control" 
                           value="<?= htmlspecialchars($_POST['dia_chi'] ?? '') ?>">
                </div>
            </div>

            <hr class="my-4">

            <h5 class="card-title mb-3 pb-2 border-bottom">
                <i class="fas fa-box me-2 text-success"></i>Thông tin gói tập
            </h5>
            
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-bold">Gói tập <span class="text-danger">*</span></label>
                    <select name="ma_goi" class="form-select" required>
                        <option value="">-- Chọn gói tập --</option>
                        <?php foreach ($packages as $pkg): ?>
                            <option value="<?= htmlspecialchars($pkg['ma_goi']) ?>" 
                                    <?= (($_POST['ma_goi'] ?? '') == $pkg['ma_goi']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($pkg['ten_goi']) ?> - 
                                <?= formatCurrency($pkg['gia']) ?> / 
                                <?= $pkg['thoi_han'] ?> tháng
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-4">
                    <label class="form-label fw-bold">Ngày bắt đầu <span class="text-danger">*</span></label>
                    <input type="date" name="ngay_bat_dau" class="form-control" required 
                           value="<?= htmlspecialchars($_POST['ngay_bat_dau'] ?? date('Y-m-d')) ?>"
                           min="<?= date('Y-m-d', strtotime('-30 days')) ?>"
                           max="<?= date('Y-m-d', strtotime('+90 days')) ?>">
                    <small class="text-muted">Trong vòng 30 ngày trước - 90 ngày sau</small>
                </div>
                
                <div class="col-md-4">
                    <label class="form-label fw-bold">Huấn luyện viên (tùy chọn)</label>
                    <select name="ma_nv_pt" class="form-select">
                        <option value="">-- Không chọn --</option>
                        <?php foreach ($trainers as $tr): ?>
                            <option value="<?= htmlspecialchars($tr['ma_hlv']) ?>"
                                    <?= (($_POST['ma_nv_pt'] ?? '') == $tr['ma_hlv']) ? 'selected' : '' ?>>
                                HLV: <?= htmlspecialchars($tr['ho_ten']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-12">
                    <label class="form-label fw-bold">Ghi chú</label>
                    <textarea name="ghi_chu" class="form-control" rows="2"><?= htmlspecialchars($_POST['ghi_chu'] ?? '') ?></textarea>
                </div>
            </div>
            
            <div class="mt-4 pt-3 border-top text-end">
                <button type="reset" class="btn btn-outline-secondary me-2">
                    <i class="fas fa-redo me-2"></i>Làm lại
                </button>
                <button type="submit" class="btn btn-primary btn-lg">
                    <i class="fas fa-save me-2"></i>Lưu hội viên
                </button>
            </div>
        </form>
        
        <div class="alert alert-info mt-4">
            <i class="fas fa-info-circle me-2"></i>
            <strong>Lưu ý:</strong> Hệ thống sẽ tự động tạo tài khoản đăng nhập với username và mật khẩu mạnh. 
            Vui lòng ghi chú thông tin để giao cho hội viên.
        </div>
    </div> <!-- end main-content -->
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
