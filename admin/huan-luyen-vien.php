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

// Xử lý thêm HLV mới
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_trainer'])) {
    try {
        $db->beginTransaction();
        
        // Tạo tài khoản người dùng
        $password = $_POST['mat_khau'];
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        
        $sqlUser = "INSERT INTO nguoi_dung (ho_ten, email, so_dien_thoai, mat_khau, vai_tro, trang_thai) 
                    VALUES (?, ?, ?, ?, 'huan_luyen_vien', 1)";
        $userId = $db->insert($sqlUser, [
            $_POST['ho_ten'],
            $_POST['email'],
            $_POST['so_dien_thoai'],
            $hashedPassword
        ]);
        
        // Tạo hồ sơ HLV
        $sqlTrainer = "INSERT INTO huan_luyen_vien (ma_nguoi_dung, chuyen_mon, kinh_nghiem, bang_cap, trang_thai) 
                       VALUES (?, ?, ?, ?, 1)";
        $db->insert($sqlTrainer, [
            $userId,
            $_POST['chuyen_mon'],
            $_POST['kinh_nghiem'],
            $_POST['bang_cap'] ?? null
        ]);
        
        $db->commit();
        setFlash('success', 'Thêm huấn luyện viên thành công!');
        redirect('admin/huan-luyen-vien.php');
        
    } catch (Exception $e) {
        $db->rollback();
        setFlash('danger', 'Lỗi: ' . $e->getMessage());
    }
}

// Xử lý cập nhật HLV
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_trainer'])) {
    try {
        $db->beginTransaction();
        
        // Update nguoi_dung
        $sqlUser = "UPDATE nguoi_dung SET 
                    ho_ten = ?, 
                    email = ?, 
                    so_dien_thoai = ?
                    WHERE ma_nguoi_dung = ?";
        $db->update($sqlUser, [
            $_POST['ho_ten'],
            $_POST['email'],
            $_POST['so_dien_thoai'],
            $_POST['ma_nguoi_dung']
        ]);
        
        // Update huan_luyen_vien
        $sqlTrainer = "UPDATE huan_luyen_vien SET 
                       chuyen_mon = ?, 
                       kinh_nghiem = ?, 
                       bang_cap = ?
                       WHERE ma_hlv = ?";
        $db->update($sqlTrainer, [
            $_POST['chuyen_mon'],
            $_POST['kinh_nghiem'],
            $_POST['bang_cap'],
            $_POST['ma_hlv']
        ]);
        
        // Update password if provided
        if (!empty($_POST['mat_khau_moi'])) {
            $hashedPassword = password_hash($_POST['mat_khau_moi'], PASSWORD_DEFAULT);
            $sqlPassword = "UPDATE nguoi_dung SET mat_khau = ? WHERE ma_nguoi_dung = ?";
            $db->update($sqlPassword, [$hashedPassword, $_POST['ma_nguoi_dung']]);
        }
        
        $db->commit();
        setFlash('success', 'Cập nhật thông tin thành công!');
        redirect('admin/huan-luyen-vien.php');
        
    } catch (Exception $e) {
        $db->rollback();
        setFlash('danger', 'Lỗi: ' . $e->getMessage());
    }
}

// Xử lý vô hiệu hóa/kích hoạt HLV
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['toggle_status'])) {
    $trainerId = $_POST['ma_hlv'];
    $newStatus = $_POST['new_status'];
    
    $sql = "UPDATE huan_luyen_vien SET trang_thai = ? WHERE ma_hlv = ?";
    $db->update($sql, [$newStatus, $trainerId]);
    
    $message = $newStatus == 1 ? 'Đã kích hoạt HLV' : 'Đã vô hiệu hóa HLV';
    setFlash('success', $message);
    redirect('admin/huan-luyen-vien.php');
}

// Lấy danh sách HLV
$trainers = $db->select("
    SELECT 
        hlv.ma_hlv,
        hlv.ma_nguoi_dung,
        hlv.chuyen_mon,
        hlv.kinh_nghiem,
        hlv.bang_cap,
        hlv.trang_thai,
        nd.ho_ten,
        nd.email,
        nd.so_dien_thoai,
        COUNT(DISTINCT ld.ma_lich) as so_buoi_day,
        AVG(dg.diem_so) as diem_trung_binh
    FROM huan_luyen_vien hlv
    INNER JOIN nguoi_dung nd ON hlv.ma_nguoi_dung = nd.ma_nguoi_dung
    LEFT JOIN lich_day_pt ld ON hlv.ma_hlv = ld.ma_hlv
    LEFT JOIN danh_gia_hlv dg ON hlv.ma_hlv = dg.ma_hlv
    GROUP BY hlv.ma_hlv, hlv.ma_nguoi_dung, hlv.chuyen_mon, hlv.kinh_nghiem, 
             hlv.bang_cap, hlv.trang_thai, nd.ho_ten, nd.email, nd.so_dien_thoai
    ORDER BY nd.ho_ten ASC
");

// Error handling & debugging
if ($trainers === false) {
    error_log("ERROR: Query failed to load trainers");
    error_log("Last error: " . ($db->error ?? 'No error message'));
    $trainers = [];
} elseif (!is_array($trainers)) {
    error_log("ERROR: Trainers is not array, type: " . gettype($trainers));
    $trainers = [];
}

// Debug: Log count
error_log("DEBUG: Loaded " . count($trainers) . " trainers");

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý HLV - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f5f5f5; }
        .sidebar {
            background: #2d3748;
            min-height: 100vh;
            color: white;
            position: fixed;
            width: 250px;
        }
        .sidebar .nav-link {
            color: rgba(255,255,255,0.8);
            padding: 12px 20px;
            border-radius: 8px;
            margin: 5px 0;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background: #ffc107;
            color: #2d3748;
        }
        .main-content {
            margin-left: 250px;
            padding: 30px;
        }
        .stats-card {
            border-radius: 15px;
            padding: 25px;
            color: white;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .stats-card h3 {
            font-size: 2.5rem;
            font-weight: bold;
            margin-bottom: 10px;
        }
        .trainer-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: all 0.3s;
            height: 100%;
        }
        .trainer-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.2);
        }
        .rating-stars {
            color: #ffc107;
        }
        .status-badge {
            display: inline-block;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }
        .empty-state {
            background: #e7f3ff;
            border-radius: 15px;
            padding: 60px 20px;
            text-align: center;
        }
        .empty-state i {
            font-size: 5rem;
            color: #6c757d;
            opacity: 0.5;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="p-4 text-center border-bottom">
            <h4>🏋️ MONKEY GYM</h4>
            <small>Admin Panel</small>
        </div>
        
        <div class="p-3">
            <div class="mb-3 text-center">
                <div class="rounded-circle bg-warning d-inline-flex align-items-center justify-content-center" 
                     style="width: 80px; height: 80px; font-size: 2rem;">
                    <?php echo strtoupper(substr($user['ho_ten'], 0, 2)); ?>
                </div>
                <div class="mt-2"><strong><?php echo htmlspecialchars($user['ho_ten']); ?></strong></div>
                <small class="text-muted">Quản trị viên</small>
            </div>
            
            <nav class="nav flex-column">
                <a class="nav-link" href="bang-dieu-khien.php">
                    <i class="fas fa-home me-2"></i> Dashboard
                </a>
                <a class="nav-link" href="hoi-vien.php">
                    <i class="fas fa-users me-2"></i> Hội viên
                </a>
                <a class="nav-link" href="goi-tap.php">
                    <i class="fas fa-box me-2"></i> Gói tập
                </a>
                <a class="nav-link active" href="huan-luyen-vien.php">
                    <i class="fas fa-dumbbell me-2"></i> HLV
                </a>
                <a class="nav-link" href="nhan-vien.php">
                    <i class="fas fa-user-tie me-2"></i> Nhân viên
                </a>
                <a class="nav-link" href="bao-cao.php">
                    <i class="fas fa-chart-bar me-2"></i> Báo cáo
                </a>
                <hr>
                <a class="nav-link" href="ho-so.php">
                    <i class="fas fa-user me-2"></i> Hồ sơ
                </a>
                <a class="nav-link" href="dang-xuat.php">
                    <i class="fas fa-sign-out-alt me-2"></i> Đăng xuất
                </a>
            </nav>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <?php if ($flash): ?>
        <div class="alert alert-<?php echo $flash['type']; ?> alert-dismissible fade show">
            <?php echo $flash['message']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-dumbbell me-2"></i> Quản lý Huấn luyện viên</h2>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTrainerModal">
                <i class="fas fa-plus me-2"></i> Thêm HLV mới
            </button>
        </div>
        
        <!-- Stats Cards -->
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <div class="stats-card" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                    <div class="d-flex align-items-center">
                        <div class="flex-grow-1">
                            <h3><?php echo count($trainers); ?></h3>
                            <p class="mb-0">Tổng số HLV</p>
                        </div>
                        <i class="fas fa-users fa-3x opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="stats-card" style="background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);">
                    <div class="d-flex align-items-center">
                        <div class="flex-grow-1">
                            <h3><?php echo count(array_filter($trainers, fn($t) => ($t['trang_thai'] ?? 0) == 1)); ?></h3>
                            <p class="mb-0">Đang hoạt động</p>
                        </div>
                        <i class="fas fa-check-circle fa-3x opacity-50"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="stats-card" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
                    <div class="d-flex align-items-center">
                        <div class="flex-grow-1">
                            <h3><?php echo array_sum(array_column($trainers, 'so_buoi_day')); ?></h3>
                            <p class="mb-0">Tổng buổi dạy</p>
                        </div>
                        <i class="fas fa-calendar-check fa-3x opacity-50"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Trainers Grid -->
        <?php if (empty($trainers)): ?>
        <div class="empty-state">
            <i class="fas fa-user-slash mb-3"></i>
            <h4>Chưa có HLV nào</h4>
            <p class="text-muted">Hãy thêm huấn luyện viên đầu tiên cho phòng gym của bạn!</p>
            <button class="btn btn-primary btn-lg mt-3" data-bs-toggle="modal" data-bs-target="#addTrainerModal">
                <i class="fas fa-plus me-2"></i> Thêm HLV đầu tiên
            </button>
        </div>
        <?php else: ?>
        <div class="row">
            <?php foreach ($trainers as $trainer): ?>
            <div class="col-md-4 mb-4">
                <div class="trainer-card">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div class="text-center flex-grow-1">
                            <div class="rounded-circle bg-warning d-inline-flex align-items-center justify-content-center mb-2" 
                                 style="width: 80px; height: 80px; font-size: 1.8rem;">
                                <?php echo strtoupper(substr($trainer['ho_ten'], 0, 2)); ?>
                            </div>
                            <h5 class="mb-1"><?php echo htmlspecialchars($trainer['ho_ten']); ?></h5>
                            <p class="text-muted mb-2"><?php echo htmlspecialchars($trainer['chuyen_mon'] ?? 'Đa năng'); ?></p>
                            <span class="status-badge <?php echo $trainer['trang_thai'] == 1 ? 'status-active' : 'status-inactive'; ?>">
                                <?php echo $trainer['trang_thai'] == 1 ? 'Hoạt động' : 'Ngừng hoạt động'; ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <div class="d-flex justify-content-between mb-2">
                            <small class="text-muted"><i class="fas fa-clock me-1"></i> Kinh nghiệm:</small>
                            <strong><?php echo $trainer['kinh_nghiem'] ?? 0; ?> năm</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <small class="text-muted"><i class="fas fa-calendar me-1"></i> Buổi dạy:</small>
                            <strong><?php echo $trainer['so_buoi_day']; ?> buổi</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <small class="text-muted"><i class="fas fa-star me-1"></i> Đánh giá:</small>
                            <div class="rating-stars">
                                <?php 
                                $rating = round($trainer['diem_trung_binh'] ?? 0);
                                for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="fas fa-star<?php echo $i <= $rating ? '' : ' text-muted'; ?>"></i>
                                <?php endfor; ?>
                                <small class="text-muted">(<?php echo number_format($trainer['diem_trung_binh'] ?? 0, 1); ?>)</small>
                            </div>
                        </div>
                        <?php if ($trainer['bang_cap']): ?>
                        <div class="d-flex justify-content-between mb-2">
                            <small class="text-muted"><i class="fas fa-certificate me-1"></i> Bằng cấp:</small>
                            <strong><?php echo htmlspecialchars($trainer['bang_cap']); ?></strong>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <hr>
                    
                    <div class="small mb-3">
                        <p class="mb-1"><i class="fas fa-envelope me-2 text-muted"></i> <?php echo htmlspecialchars($trainer['email']); ?></p>
                        <p class="mb-0"><i class="fas fa-phone me-2 text-muted"></i> <?php echo htmlspecialchars($trainer['so_dien_thoai']); ?></p>
                    </div>
                    
                    <div class="row g-2">
                        <div class="col-6">
                            <button class="btn btn-sm btn-outline-primary w-100" 
                                    onclick="viewSchedule(<?php echo $trainer['ma_hlv']; ?>, '<?php echo htmlspecialchars($trainer['ho_ten']); ?>')">
                                <i class="fas fa-calendar me-1"></i> Lịch dạy
                            </button>
                        </div>
                        <div class="col-6">
                            <button class="btn btn-sm btn-outline-warning w-100" 
                                    onclick="editTrainer(<?php echo htmlspecialchars(json_encode($trainer)); ?>)">
                                <i class="fas fa-edit me-1"></i> Sửa
                            </button>
                        </div>
                        <div class="col-12">
                            <form method="POST" class="d-inline-block w-100" onsubmit="return confirm('Bạn có chắc chắn?')">
                                <input type="hidden" name="ma_hlv" value="<?php echo $trainer['ma_hlv']; ?>">
                                <input type="hidden" name="new_status" value="<?php echo $trainer['trang_thai'] == 1 ? 0 : 1; ?>">
                                <button type="submit" name="toggle_status" class="btn btn-sm btn-outline-<?php echo $trainer['trang_thai'] == 1 ? 'danger' : 'success'; ?> w-100">
                                    <i class="fas fa-<?php echo $trainer['trang_thai'] == 1 ? 'ban' : 'check'; ?> me-1"></i>
                                    <?php echo $trainer['trang_thai'] == 1 ? 'Vô hiệu hóa' : 'Kích hoạt'; ?>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Add Trainer Modal -->
    <div class="modal fade" id="addTrainerModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-plus me-2"></i> Thêm Huấn luyện viên mới</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Họ tên <span class="text-danger">*</span></label>
                                <input type="text" name="ho_ten" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email <span class="text-danger">*</span></label>
                                <input type="email" name="email" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Số điện thoại <span class="text-danger">*</span></label>
                                <input type="tel" name="so_dien_thoai" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Mật khẩu <span class="text-danger">*</span></label>
                                <input type="password" name="mat_khau" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Chuyên môn <span class="text-danger">*</span></label>
                                <select name="chuyen_mon" class="form-select" required>
                                    <option value="">-- Chọn --</option>
                                    <option value="Bodybuilding">Bodybuilding</option>
                                    <option value="Cardio">Cardio</option>
                                    <option value="Yoga">Yoga</option>
                                    <option value="CrossFit">CrossFit</option>
                                    <option value="Boxing">Boxing</option>
                                    <option value="Powerlifting">Powerlifting</option>
                                    <option value="Đa năng">Đa năng</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Kinh nghiệm (năm)</label>
                                <input type="number" name="kinh_nghiem" class="form-control" min="0" value="0">
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label">Bằng cấp</label>
                                <input type="text" name="bang_cap" class="form-control" placeholder="VD: Chứng chỉ PT quốc tế">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" name="add_trainer" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i> Thêm HLV
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Edit Trainer Modal -->
    <div class="modal fade" id="editTrainerModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-warning">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i> Chỉnh sửa thông tin HLV</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="ma_hlv" id="edit_ma_hlv">
                    <input type="hidden" name="ma_nguoi_dung" id="edit_ma_nguoi_dung">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Họ tên</label>
                                <input type="text" name="ho_ten" id="edit_ho_ten" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" id="edit_email" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Số điện thoại</label>
                                <input type="tel" name="so_dien_thoai" id="edit_so_dien_thoai" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Mật khẩu mới (để trống nếu không đổi)</label>
                                <input type="password" name="mat_khau_moi" class="form-control">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Chuyên môn</label>
                                <select name="chuyen_mon" id="edit_chuyen_mon" class="form-select" required>
                                    <option value="Bodybuilding">Bodybuilding</option>
                                    <option value="Cardio">Cardio</option>
                                    <option value="Yoga">Yoga</option>
                                    <option value="CrossFit">CrossFit</option>
                                    <option value="Boxing">Boxing</option>
                                    <option value="Powerlifting">Powerlifting</option>
                                    <option value="Đa năng">Đa năng</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Kinh nghiệm (năm)</label>
                                <input type="number" name="kinh_nghiem" id="edit_kinh_nghiem" class="form-control" min="0">
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label">Bằng cấp</label>
                                <input type="text" name="bang_cap" id="edit_bang_cap" class="form-control">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" name="update_trainer" class="btn btn-warning">
                            <i class="fas fa-save me-2"></i> Cập nhật
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- View Schedule Modal -->
    <div class="modal fade" id="scheduleModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title"><i class="fas fa-calendar me-2"></i> Lịch dạy - <span id="schedule_trainer_name"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="schedule_content">
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editTrainer(trainer) {
            document.getElementById('edit_ma_hlv').value = trainer.ma_hlv;
            document.getElementById('edit_ma_nguoi_dung').value = trainer.ma_nguoi_dung;
            document.getElementById('edit_ho_ten').value = trainer.ho_ten;
            document.getElementById('edit_email').value = trainer.email;
            document.getElementById('edit_so_dien_thoai').value = trainer.so_dien_thoai;
            document.getElementById('edit_chuyen_mon').value = trainer.chuyen_mon || 'Đa năng';
            document.getElementById('edit_kinh_nghiem').value = trainer.kinh_nghiem || 0;
            document.getElementById('edit_bang_cap').value = trainer.bang_cap || '';
            
            new bootstrap.Modal(document.getElementById('editTrainerModal')).show();
        }
        
        function viewSchedule(trainerId, trainerName) {
            document.getElementById('schedule_trainer_name').textContent = trainerName;
            
            const modal = new bootstrap.Modal(document.getElementById('scheduleModal'));
            modal.show();
            
            // Fetch schedule via AJAX
            fetch('ajax/lay-lich-hlv.php?trainer_id=' + trainerId)
                .then(response => response.json())
                .then(data => {
                    let html = '';
                    
                    if (data.schedules && data.schedules.length > 0) {
                        html = '<div class="table-responsive"><table class="table table-hover">';
                        html += '<thead><tr><th>Ngày</th><th>Giờ</th><th>Hội viên</th><th>Trạng thái</th></tr></thead><tbody>';
                        
                        data.schedules.forEach(schedule => {
                            let statusClass = schedule.trang_thai == 'da_hoan_thanh' ? 'success' : 
                                            schedule.trang_thai == 'da_dat' ? 'primary' : 'secondary';
                            let statusText = schedule.trang_thai == 'da_hoan_thanh' ? 'Hoàn thành' : 
                                           schedule.trang_thai == 'da_dat' ? 'Đã đặt' : 'Đã hủy';
                            
                            html += `<tr>
                                <td>${schedule.ngay_day}</td>
                                <td>${schedule.gio_bat_dau} - ${schedule.gio_ket_thuc}</td>
                                <td>${schedule.ten_hoi_vien}</td>
                                <td><span class="badge bg-${statusClass}">${statusText}</span></td>
                            </tr>`;
                        });
                        
                        html += '</tbody></table></div>';
                    } else {
                        html = '<div class="alert alert-info text-center">Chưa có lịch dạy nào</div>';
                    }
                    
                    document.getElementById('schedule_content').innerHTML = html;
                })
                .catch(error => {
                    document.getElementById('schedule_content').innerHTML = 
                        '<div class="alert alert-danger">Không thể tải lịch dạy</div>';
                });
        }
    </script>
</body>
</html>