<?php
require_once '../config/config.php';
require_once '../includes/Database.php';
require_once '../includes/helpers.php';

startSession();

if (!isLoggedIn() || !hasRole(['nhan_vien'])) {
    redirect('public/login.php');
}

$db = new Database();
$user = getUserInfo();

// Thống kê cho nhân viên
$stats = [
    'total_members' => 0,
    'checkins_today' => 0,
    'registrations_today' => 0,
    'current_time' => date('H:i')
];

try {
    // Tổng hội viên
    $result = $db->selectOne("SELECT COUNT(*) as total FROM hoi_vien");
    $stats['total_members'] = $result['total'] ?? 0;
    
   // Điểm danh hôm nay
$result = $db->selectOne("
    SELECT COUNT(*) as total 
    FROM diem_danh 
    WHERE ngay = CURDATE()
");
$stats['checkins_today'] = $result['total'] ?? 0;

    
    // Đăng ký hôm nay
    $result = $db->selectOne("SELECT COUNT(*) as total FROM hoi_vien hv 
        INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung 
        WHERE DATE(nd.ngay_tao) = CURDATE()");
    $stats['registrations_today'] = $result['total'] ?? 0;
    
} catch (Exception $e) {
    // Giữ giá trị mặc định
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nhân viên - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); 
            min-height: 100vh; 
            padding: 30px 0;
        }
        .dashboard-container { 
            background: white; 
            border-radius: 20px; 
            padding: 40px; 
            max-width: 1400px; 
            margin: 0 auto; 
            box-shadow: 0 10px 40px rgba(0,0,0,0.2); 
        }
        .header-section {
            background: linear-gradient(135deg, #ffc107 0%, #ff9800 100%);
            padding: 30px;
            border-radius: 15px;
            margin: -40px -40px 30px -40px;
            color: #2d3748;
        }
        .stat-box {
            background: linear-gradient(135deg, #ffc107 0%, #ff9800 100%);
            color: #2d3748;
            padding: 25px;
            border-radius: 15px;
            text-align: center;
            box-shadow: 0 5px 15px rgba(255,193,7,0.3);
            transition: all 0.3s;
            height: 100%;
        }
        .stat-box:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(255,193,7,0.4);
        }
        .stat-box h2 {
            font-size: 2.5rem;
            font-weight: bold;
            margin: 10px 0;
        }
        .stat-box i {
            font-size: 2rem;
            opacity: 0.7;
        }
        .menu-card {
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 15px;
            padding: 30px;
            text-align: center;
            transition: all 0.3s;
            cursor: pointer;
            height: 100%;
            text-decoration: none;
            display: block;
            color: inherit;
        }
        .menu-card:hover {
            border-color: #ffc107;
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(255,193,7,0.2);
            text-decoration: none;
        }
        .menu-card i {
            font-size: 3rem;
            color: #ffc107;
            margin-bottom: 15px;
        }
        .menu-card h5 {
            margin-bottom: 10px;
            color: #2d3748;
        }
        .menu-card p {
            color: #6c757d;
            font-size: 0.9rem;
            margin: 0;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">
                <i class="fas fa-dumbbell me-2"></i> MONKEY GYM - Nhân viên
            </a>
            <ul class="navbar-nav ms-auto">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                        <i class="fas fa-user-circle me-2"></i> <?php echo htmlspecialchars($user['ho_ten']); ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <a class="dropdown-item" href="#" onclick="confirmLogout(event)">
                                <i class="fas fa-sign-out-alt me-2"></i> Đăng xuất
                            </a>
                        </li>
                    </ul>
                </li>
            </ul>
        </div>
    </nav>
    
    <!-- Main Content -->
    <div class="container">
        <div class="dashboard-container">
            <?php if ($flash): ?>
            <div class="alert alert-<?php echo $flash['type']; ?> alert-dismissible fade show">
                <?php echo $flash['message']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            
            <!-- Header -->
            <div class="header-section">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-2">
                            <i class="fas fa-user-tie me-2"></i>
                            Xin chào, <?php echo htmlspecialchars($user['ho_ten']); ?>!
                        </h2>
                        <p class="mb-0">Bảng điều khiển nhân viên lễ tân</p>
                    </div>
                    <div class="text-end">
                        <div style="font-size: 2rem; font-weight: bold;">
                            <?php echo $stats['current_time']; ?>
                        </div>
                        <small><?php echo date('d/m/Y'); ?></small>
                    </div>
                </div>
            </div>
            
            <!-- Stats -->
            <div class="row mb-4">
                <div class="col-md-4 mb-3">
                    <div class="stat-box">
                        <i class="fas fa-users"></i>
                        <h2><?php echo number_format($stats['total_members']); ?></h2>
                        <p class="mb-0">Tổng hội viên</p>
                    </div>
                </div>
                <div class="col-md-4 mb-3">
                    <div class="stat-box">
                        <i class="fas fa-qrcode"></i>
                        <h2><?php echo number_format($stats['checkins_today']); ?></h2>
                        <p class="mb-0">Điểm danh hôm nay</p>
                    </div>
                </div>
                <div class="col-md-4 mb-3">
                    <div class="stat-box">
                        <i class="fas fa-user-plus"></i>
                        <h2><?php echo number_format($stats['registrations_today']); ?></h2>
                        <p class="mb-0">Đăng ký hôm nay</p>
                    </div>
                </div>
            </div>
            
            <!-- Menu Grid -->
            <h4 class="mb-3">Chức năng chính</h4>
            <div class="row">
                <div class="col-md-4 mb-4">
                    <a href="../admin/hoi-vien.php" class="menu-card">
                        <i class="fas fa-users"></i>
                        <h5>Quản lý Hội viên</h5>
                        <p>Xem danh sách, tìm kiếm, cập nhật thông tin hội viên</p>
                    </a>
                </div>
                
                <div class="col-md-4 mb-4">
                    <a href="../admin/them-hoi-vien.php" class="menu-card">
                        <i class="fas fa-user-plus"></i>
                        <h5>Đăng ký Hội viên</h5>
                        <p>Đăng ký hội viên mới, tạo tài khoản và gói tập</p>
                    </a>
                </div>
                
                <div class="col-md-4 mb-4">
                    <a href="../admin/goi-tap.php" class="menu-card">
                        <i class="fas fa-box"></i>
                        <h5>Gói tập</h5>
                        <p>Xem các gói tập, giá cả và thời hạn</p>
                    </a>
                </div>
                
                <div class="col-md-4 mb-4">
                    <a href="../admin/diem-danh.php" class="menu-card">
                        <i class="fas fa-qrcode"></i>
                        <h5>Điểm danh</h5>
                        <p>Quét QR code cho hội viên check-in</p>
                    </a>
                </div>
                
                <div class="col-md-4 mb-4">
                    <a href="#" class="menu-card">
                        <i class="fas fa-money-bill-wave"></i>
                        <h5>Thu tiền</h5>
                        <p>Xử lý thanh toán, gia hạn gói tập</p>
                    </a>
                </div>
                
                <div class="col-md-4 mb-4">
                    <a href="../admin/bao-cao.php" class="menu-card">
                        <i class="fas fa-chart-line"></i>
                        <h5>Báo cáo</h5>
                        <p>Xem thống kê và báo cáo hoạt động</p>
                    </a>
                </div>
            </div>
            
            <!-- Quick Info -->
            <div class="alert alert-info mt-4">
                <i class="fas fa-info-circle me-2"></i>
                <strong>Lưu ý:</strong> Nhân viên lễ tân có quyền quản lý hội viên, điểm danh và thu tiền. 
                Các chức năng quản trị hệ thống chỉ dành cho Admin.
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function confirmLogout(event) {
            event.preventDefault();
            if (confirm('Bạn có chắc muốn đăng xuất không?')) {
                window.location.href = '../public/logout.php';
            }
        }
    </script>
</body>
</html>
