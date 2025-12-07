<?php
require_once '../config/config.php';
require_once '../includes/Database.php';
require_once '../includes/helpers.php';

startSession();

if (!isLoggedIn() || !hasRole(['quan_tri', 'nhan_vien'])) {
    redirect('public/login.php');
}

$db = new Database();
$user = getUserInfo();

// Lấy danh sách gói tập
$packages = $db->select("SELECT * FROM goi_tap WHERE trang_thai = 1 ORDER BY gia ASC");

// Lấy danh sách nhân viên PT
$trainers = $db->select("SELECT * FROM nhan_vien WHERE vai_tro = 'huan_luyen_vien' AND trang_thai = 1 ORDER BY ho_ten ASC");

$errors = [];
$success = '';
$newMemberCredentials = null;

// Xử lý form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate
        $errors = [];
        if (empty($_POST['ho_ten'])) $errors[] = "Họ tên không được trống";
        if (empty($_POST['email'])) $errors[] = "Email không được trống";
        if (empty($_POST['so_dien_thoai'])) $errors[] = "SĐT không được trống";
        
        // Kiểm tra email trùng
        $checkEmail = $db->selectOne("SELECT ma_nguoi_dung FROM nguoi_dung WHERE email = :email", 
            [':email' => $_POST['email']]);
        if ($checkEmail) $errors[] = "Email đã tồn tại!";
        
        if (!empty($errors)) {
            throw new Exception(implode(", ", $errors));
        }
        
        // Tạo username từ họ tên và đảm bảo không trùng trong database
        $baseUsername = strtolower(str_replace(' ', '', $_POST['ho_ten'] ?? ''));

        // Nếu họ tên rỗng thì dùng chuỗi mặc định
        if ($baseUsername === '') {
            $baseUsername = 'member';
        }

        // Giới hạn độ dài base để username không quá dài
        $baseUsername = substr($baseUsername, 0, 20);

        // Tìm username chưa tồn tại trong bảng nguoi_dung
        $attempt = 0;
        do {
            $suffix = rand(100, 999);
            $username = $baseUsername . $suffix;

            $checkUsername = $db->selectOne(
                "SELECT ma_nguoi_dung FROM nguoi_dung WHERE ten_dang_nhap = :u",
                [':u' => $username]
            );

            $attempt++;
            if ($attempt > 10) {
                throw new Exception("Không tạo được username duy nhất, vui lòng thử lại.");
            }
        } while ($checkUsername);

        // Tạo password
        $password = 'gym' . rand(1000, 9999);
        
        // Insert nguoi_dung
        $sqlUser = "INSERT INTO nguoi_dung (ten_dang_nhap, mat_khau, email, so_dien_thoai, ho_ten, vai_tro) 
                    VALUES (:username, :password, :email, :phone, :ho_ten, 'hoi_vien')";
        $userId = $db->insert($sqlUser, [
            ':username' => $username,
            ':password' => hashPassword($password),
            ':email' => sanitize($_POST['email']),
            ':phone' => sanitize($_POST['so_dien_thoai']),
            ':ho_ten' => sanitize($_POST['ho_ten'])
        ]);
        
        if (!$userId) throw new Exception("Lỗi tạo tài khoản");
        
        // Tạo QR Code (đơn giản hóa - chỉ lưu text)
        $qrCode = "MEMBER_" . $userId . "_" . time();
        
        // Insert hội viên
        $sqlMember = "INSERT INTO hoi_vien (ma_nguoi_dung, ngay_sinh, gioi_tinh, dia_chi, ma_goi_tap, ngay_bat_dau, ngay_ket_thuc, ghi_chu, ma_nv_pt, qr_code) 
                      VALUES (:ma_nguoi_dung, :ngay_sinh, :gioi_tinh, :dia_chi, :ma_goi_tap, :ngay_bat_dau, :ngay_ket_thuc, :ghi_chu, :ma_nv_pt, :qr_code)";
        
        // Tính ngày kết thúc theo gói tập
        $package = $db->selectOne("SELECT * FROM goi_tap WHERE ma_goi_tap = :ma_goi_tap", [
            ':ma_goi_tap' => $_POST['ma_goi_tap']
        ]);
        
        if (!$package) throw new Exception("Gói tập không hợp lệ");
        
        $ngayBatDau = $_POST['ngay_bat_dau'];
        $ngayKetThuc = date('Y-m-d', strtotime($ngayBatDau . ' + ' . $package['so_ngay'] . ' days'));
        
        $memberId = $db->insert($sqlMember, [
            ':ma_nguoi_dung' => $userId,
            ':ngay_sinh' => $_POST['ngay_sinh'],
            ':gioi_tinh' => $_POST['gioi_tinh'],
            ':dia_chi' => $_POST['dia_chi'],
            ':ma_goi_tap' => $_POST['ma_goi_tap'],
            ':ngay_bat_dau' => $ngayBatDau,
            ':ngay_ket_thuc' => $ngayKetThuc,
            ':ghi_chu' => $_POST['ghi_chu'],
            ':ma_nv_pt' => !empty($_POST['ma_nv_pt']) ? $_POST['ma_nv_pt'] : null,
            ':qr_code' => $qrCode
        ]);
        
        if (!$memberId) throw new Exception("Lỗi tạo hội viên");
        
        // Store credentials in session for display on next page
        $_SESSION['new_member_credentials'] = [
            'ho_ten' => $_POST['ho_ten'],
            'email' => $_POST['email'],
            'username' => $username,
            'password' => $password,
            'ma_hoi_vien' => $memberId
        ];
        
        setFlash('success', "Thêm hội viên thành công! Vui lòng ghi nhớ hoặc in thông tin tài khoản cho khách.");
        redirect('hoi-vien.php');
        
    } catch (Exception $e) {
        $errors[] = $e->getMessage();
    }
}

// Lấy credentials nếu có
if (isset($_SESSION['new_member_credentials'])) {
    $newMemberCredentials = $_SESSION['new_member_credentials'];
    unset($_SESSION['new_member_credentials']);
}

?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <title>Thêm hội viên mới - Monkey Gym</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body class="bg-light">
    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="fw-bold mb-0">
                <i class="fas fa-user-plus me-2"></i> Thêm hội viên mới
            </h2>
            <a href="hoi-vien.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-2"></i> Quay lại danh sách
            </a>
        </div>
        
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <h6 class="fw-bold">Có lỗi xảy ra:</h6>
                <ul class="mb-0">
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        
        <?php if ($newMemberCredentials): ?>
            <div class="alert alert-success">
                <h5 class="fw-bold mb-2">Tài khoản hội viên mới:</h5>
                <p class="mb-1">Họ tên: <strong><?= htmlspecialchars($newMemberCredentials['ho_ten']) ?></strong></p>
                <p class="mb-1">Email: <strong><?= htmlspecialchars($newMemberCredentials['email']) ?></strong></p>
                <p class="mb-1">Username: <strong><?= htmlspecialchars($newMemberCredentials['username']) ?></strong></p>
                <p class="mb-1">Password: <strong><?= htmlspecialchars($newMemberCredentials['password']) ?></strong></p>
                <p class="mb-0">Mã hội viên: <strong><?= htmlspecialchars($newMemberCredentials['ma_hoi_vien']) ?></strong></p>
            </div>
        <?php endif; ?>
        
        <form method="POST" class="card shadow-sm">
            <div class="card-body">
                <h5 class="card-title mb-3">Thông tin cá nhân</h5>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Họ tên <span class="text-danger">*</span></label>
                        <input type="text" name="ho_ten" class="form-control" required value="<?= htmlspecialchars($_POST['ho_ten'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Ngày sinh</label>
                        <input type="date" name="ngay_sinh" class="form-control" value="<?= htmlspecialchars($_POST['ngay_sinh'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Giới tính</label>
                        <select name="gioi_tinh" class="form-select">
                            <option value="nam" <?= (($_POST['gioi_tinh'] ?? '') == 'nam') ? 'selected' : '' ?>>Nam</option>
                            <option value="nu" <?= (($_POST['gioi_tinh'] ?? '') == 'nu') ? 'selected' : '' ?>>Nữ</option>
                            <option value="khac" <?= (($_POST['gioi_tinh'] ?? '') == 'khac') ? 'selected' : '' ?>>Khác</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Số điện thoại <span class="text-danger">*</span></label>
                        <input type="text" name="so_dien_thoai" class="form-control" required value="<?= htmlspecialchars($_POST['so_dien_thoai'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Địa chỉ</label>
                        <input type="text" name="dia_chi" class="form-control" value="<?= htmlspecialchars($_POST['dia_chi'] ?? '') ?>">
                    </div>
                </div>
                
                <hr>
                
                <h5 class="card-title mb-3">Thông tin gói tập</h5>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Gói tập <span class="text-danger">*</span></label>
                        <select name="ma_goi_tap" class="form-select" required>
                            <option value="">-- Chọn gói tập --</option>
                            <?php foreach ($packages as $package): ?>
                                <option value="<?= $package['ma_goi_tap'] ?>" <?= (($_POST['ma_goi_tap'] ?? '') == $package['ma_goi_tap']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($package['ten_goi']) ?> - <?= number_format($package['gia']) ?>đ / <?= $package['so_ngay'] ?> ngày
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Ngày bắt đầu <span class="text-danger">*</span></label>
                        <input type="date" name="ngay_bat_dau" class="form-control" required value="<?= htmlspecialchars($_POST['ngay_bat_dau'] ?? date('Y-m-d')) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Huấn luyện viên (nếu có)</label>
                        <select name="ma_nv_pt" class="form-select">
                            <option value="">-- Không chọn --</option>
                            <?php foreach ($trainers as $trainer): ?>
                                <option value="<?= $trainer['ma_nhan_vien'] ?>" <?= (($_POST['ma_nv_pt'] ?? '') == $trainer['ma_nhan_vien']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($trainer['ho_ten']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Ghi chú</label>
                        <textarea name="ghi_chu" class="form-control" rows="3"><?= htmlspecialchars($_POST['ghi_chu'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="card-footer text-end">
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-lg flex-grow-1">
                        <i class="fas fa-save me-2"></i> Lưu hội viên
                    </button>
                    <a href="hoi-vien.php" class="btn btn-secondary btn-lg">
                        <i class="fas fa-times me-2"></i> Hủy
                    </a>
                </div>
            </div>
        </form>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
