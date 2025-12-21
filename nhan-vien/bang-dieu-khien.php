<?php
require_once '../config/config.php';
require_once '../includes/Database.php';
require_once '../includes/helpers.php';

startSession();

// Chỉ cho phép nhân viên truy cập
if (!isLoggedIn() || !hasRole(['nhan_vien'])) {
    redirect('public/login.php');
}

$db = new Database();
$user = getUserInfo();

// Thống kê đơn giản cho ca làm việc
$stats = [
    'members_active' => 0, // Khách đang tập
    'checkin_today' => 0,  // Tổng lượt check-in hôm nay
    'my_sales' => 0        // Doanh số cá nhân hôm nay (đếm số giao dịch)
];

try {
    // 1. Đếm số khách đang tập (Check-in nhưng chưa có giờ ra - giả định hoặc logic check-in gần đây)
    // Ở đây lấy số check-in trong 2 giờ qua để ước lượng khách đang có mặt
    $result = $db->selectOne("SELECT COUNT(*) as t FROM diem_danh WHERE ngay = CURDATE() AND gio_diem_danh >= DATE_SUB(NOW(), INTERVAL 2 HOUR)");
    $stats['members_active'] = $result['t'] ?? 0;

    // 2. Tổng lượt check-in hôm nay
    $result = $db->selectOne("SELECT COUNT(*) as t FROM diem_danh WHERE ngay = CURDATE()");
    $stats['checkin_today'] = $result['t'] ?? 0;

    // 3. Giao dịch do nhân viên này thực hiện hôm nay
    $result = $db->selectOne("
        SELECT COUNT(*) as t 
        FROM thanh_toan 
        WHERE nguoi_thu = ? AND DATE(ngay_thanh_toan) = CURDATE()", 
        [$user['id']]
    );
    $stats['my_sales'] = $result['t'] ?? 0;

} catch (Exception $e) { }
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Lễ Tân - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f4f6f9; font-family: 'Segoe UI', sans-serif; }
        
        /* Header đơn giản */
        .top-bar {
            background: white;
            padding: 15px 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            margin-bottom: 30px;
        }
        
        /* Card chức năng lớn */
        .task-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            text-align: center;
            height: 100%;
            transition: all 0.2s;
            border: 1px solid #eee;
            text-decoration: none;
            color: #333;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }
        .task-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
            border-color: #ffc107;
            color: #2d3748;
        }
        .task-icon {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: #fff9e6; /* Vàng nhạt */
            color: #ffc107;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            margin-bottom: 20px;
        }
        .task-title {
            font-weight: 700;
            font-size: 1.2rem;
            margin-bottom: 5px;
        }
        .task-desc {
            font-size: 0.9rem;
            color: #6c757d;
        }

        /* Card thống kê nhỏ */
        .stat-card {
            background: #2d3748;
            color: white;
            border-radius: 12px;
            padding: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .stat-number { font-size: 1.8rem; font-weight: bold; color: #ffc107; }
        .stat-label { opacity: 0.8; font-size: 0.9rem; }
    </style>
</head>
<body>
    
    <div class="top-bar">
        <div class="container d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <img src="https://ui-avatars.com/api/?name=<?= urlencode($user['ho_ten']) ?>&background=ffc107&color=2d3748" 
                     class="rounded-circle me-3" width="50">
                <div>
                    <div class="fw-bold fs-5"><?= htmlspecialchars($user['ho_ten']) ?></div>
                    <small class="text-muted">Nhân viên Lễ tân</small>
                </div>
            </div>
            <div>
                <a href="../public/logout.php" onclick="return confirm('Đăng xuất?')" class="btn btn-outline-danger btn-sm rounded-pill px-3">
                    <i class="fas fa-power-off me-1"></i> Thoát
                </a>
            </div>
        </div>
    </div>

    <div class="container">
        <div class="row g-3 mb-5">
            <div class="col-md-4">
                <div class="stat-card">
                    <div>
                        <div class="stat-number"><?= $stats['checkin_today'] ?></div>
                        <div class="stat-label">Lượt check-in hôm nay</div>
                    </div>
                    <i class="fas fa-qrcode fa-2x opacity-25"></i>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div>
                        <div class="stat-number"><?= $stats['members_active'] ?></div>
                        <div class="stat-label">Khách đang tập (ước tính)</div>
                    </div>
                    <i class="fas fa-users fa-2x opacity-25"></i>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div>
                        <div class="stat-number"><?= $stats['my_sales'] ?></div>
                        <div class="stat-label">Giao dịch của bạn</div>
                    </div>
                    <i class="fas fa-receipt fa-2x opacity-25"></i>
                </div>
            </div>
        </div>

        <h5 class="fw-bold text-muted mb-4 text-uppercase small">Nghiệp vụ thường dùng</h5>

        <div class="row g-4">
            <div class="col-md-4">
                <a href="../admin/diem-danh.php" class="task-card">
                    <div class="task-icon"><i class="fas fa-qrcode"></i></div>
                    <div class="task-title">Quét Check-in</div>
                    <div class="task-desc">Quét mã QR để hội viên vào phòng tập</div>
                </a>
            </div>

            <div class="col-md-4">
                <a href="../admin/them-hoi-vien.php" class="task-card">
                    <div class="task-icon"><i class="fas fa-user-plus"></i></div>
                    <div class="task-title">Đăng Ký Mới</div>
                    <div class="task-desc">Tạo tài khoản & Đăng ký gói tập mới</div>
                </a>
            </div>

            <div class="col-md-4">
                <a href="../admin/thanh-toan.php" class="task-card">
                    <div class="task-icon"><i class="fas fa-cash-register"></i></div>
                    <div class="task-title">Thu Tiền & Gia Hạn</div>
                    <div class="task-desc">Xử lý thanh toán, gia hạn thẻ</div>
                </a>
            </div>

            <div class="col-md-4">
                <a href="../admin/hoi-vien.php" class="task-card">
                    <div class="task-icon" style="background: #e3f2fd; color: #0d6efd;"><i class="fas fa-search"></i></div>
                    <div class="task-title">Tra Cứu Hội Viên</div>
                    <div class="task-desc">Tìm kiếm thông tin, lịch sử tập luyện</div>
                </a>
            </div>

            <div class="col-md-4">
                <a href="../admin/goi-tap.php" class="task-card">
                    <div class="task-icon" style="background: #e3f2fd; color: #0d6efd;"><i class="fas fa-tags"></i></div>
                    <div class="task-title">Bảng Giá Gói Tập</div>
                    <div class="task-desc">Xem danh sách gói tập để tư vấn</div>
                </a>
            </div>

            <div class="col-md-4">
                <a href="../admin/huan-luyen-vien.php" class="task-card">
                    <div class="task-icon" style="background: #e3f2fd; color: #0d6efd;"><i class="fas fa-dumbbell"></i></div>
                    <div class="task-title">Danh Sách HLV</div>
                    <div class="task-desc">Xem thông tin HLV để giới thiệu khách</div>
                </a>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>