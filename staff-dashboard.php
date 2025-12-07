<?php
require_once '../config/config.php';
require_once '../includes/Database.php';
require_once '../includes/helpers.php';

startSession();

// Kiểm tra đăng nhập và quyền nhân viên
if (!isLoggedIn() || !hasRole(['quan_tri', 'nhan_vien'])) {
    redirect('public/login.php');
}

$db = new Database();
$user = getUserInfo();

// Lấy thống kê
$stats = [
    'total_members' => 0,
    'registrations_today' => 0,
    'expiring_soon' => 0
];

try {
    // Tổng số hội viên
    $result = $db->selectOne("SELECT COUNT(*) as total FROM hoi_vien");
    $stats['total_members'] = $result['total'] ?? 0;
    
    // Đăng ký hôm nay
    $result = $db->selectOne("
        SELECT COUNT(*) as total 
        FROM hoi_vien 
        WHERE DATE(ngay_dang_ky) = CURDATE()
    ");
    $stats['registrations_today'] = $result['total'] ?? 0;
    
    // Sắp hết hạn (trong 7 ngày)
    $result = $db->selectOne("
        SELECT COUNT(DISTINCT hv.ma_hoi_vien) as total 
        FROM hoi_vien hv
        INNER JOIN dang_ky_goi dk ON hv.ma_hoi_vien = dk.ma_hoi_vien
        WHERE dk.trang_thai = 'dang_hoat_dong'
        AND dk.ngay_ket_thuc BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
    ");
    $stats['expiring_soon'] = $result['total'] ?? 0;
    
} catch (Exception $e) {
    // Nếu có lỗi, giữ giá trị mặc định
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Nhân viên - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .navbar-custom {
            background: rgba(255, 255, 255, 0.95);
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            padding: 15px 0;
        }
        .navbar-brand {
            font-weight: bold;
            color: #667eea !important;
            font-size: 1.5rem;
        }
        .container-main {
            padding: 30px;
            max-width: 1400px;
            margin: 0 auto;
        }
        .welcome-header {
            color: white;
            margin-bottom: 30px;
            text-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .stat-box {
            background: #ffc107;
            border-radius: 15px;
            padding: 25px;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            color: #2d3748;
            margin-bottom: 20px;
            transition: transform 0.3s;
        }
        .stat-box:hover {
            transform: translateY(-5px);
        }
        .stat-box h2 {
            font-size: 2.5rem;
            font-weight: bold;
            margin-bottom: 5px;
        }
        .stat-box p {
            font-size: 0.9rem;
            margin: 0;
            opacity: 0.8;
        }
        .menu-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.15);
            transition: all 0.3s;
            height: 100%;
            cursor: pointer;
            text-decoration: none;
            display: block;
        }
        .menu-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.25);
        }
        .menu-card i {
            font-size: 3rem;
            color: #ffc107;
            margin-bottom: 15px;
        }
        .menu-card h5 {
            color: #2d3748;
            font-weight: bold;
            margin-bottom: 10px;
        }
        .menu-card p {
            color: #718096;
            font-size: 0.9rem;
            margin: 0;
        }
        .section-title {
            color: white;
            font-weight: bold;
            margin-bottom: 20px;
            text-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-custom">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php">
                🐒 MONKEY GYM
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($user['ho_ten']); ?>&background=ffc107&color=2d3748&size=32" 
                                 class="rounded-circle me-2" alt="">
                            <?php echo htmlspecialchars($user['ho_ten']); ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="../public/profile.php"><i class="fas fa-user me-2"></i> Thông tin cá nhân</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="../public/logout.php"><i class="fas fa-sign-out-alt me-2"></i> Đăng xuất</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-main">
        <!-- Welcome Header -->
        <div class="welcome-header">
            <h2>
                <i class="fas fa-user-tie me-2"></i> Dashboard Nhân viên
            </h2>
            <p class="mb-0">Xin chào, <?php echo htmlspecialchars($user['ho_ten']); ?> Vien! 👋</p>
        </div>

        <?php if ($flash): ?>
        <div class="alert alert-<?php echo $flash['type']; ?> alert-dismissible fade show" role="alert">
            <?php echo $flash['message']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Stats -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stat-box">
                    <h2><?php echo number_format($stats['total_members']); ?></h2>
                    <p>Tổng hội viên</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-box">
                    <h2><?php echo number_format($stats['registrations_today']); ?></h2>
                    <p>Đăng ký hôm nay</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-box">
                    <h2><?php echo number_format($stats['expiring_soon']); ?></h2>
                    <p>Sắp hết hạn</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-box">
                    <h2><i class="fas fa-clock"></i></h2>
                    <p><?php echo date('H:i'); ?></p>
                </div>
            </div>
        </div>

        <!-- Chức năng -->
        <h4 class="section-title">Chức năng</h4>
        <div class="row">
            <div class="col-md-4 mb-4">
                <a href="../admin/members.php" class="menu-card text-decoration-none">
                    <i class="fas fa-users"></i>
                    <h5>Quản lý Hội viên</h5>
                    <p>Xem, thêm, sửa thông tin</p>
                </a>
            </div>
            <div class="col-md-4 mb-4">
                <a href="../admin/member-add.php" class="menu-card text-decoration-none">
                    <i class="fas fa-user-plus"></i>
                    <h5>Đăng ký Hội viên</h5>
                    <p>Thêm hội viên mới</p>
                </a>
            </div>
            <div class="col-md-4 mb-4">
                <a href="../admin/packages.php" class="menu-card text-decoration-none">
                    <i class="fas fa-box"></i>
                    <h5>Gói tập</h5>
                    <p>Xem các gói tập</p>
                </a>
            </div>
            <div class="col-md-4 mb-4">
                <a href="../admin/qr-checkin.php" class="menu-card text-decoration-none">
                    <i class="fas fa-qrcode"></i>
                    <h5>Điểm danh</h5>
                    <p>Quét QR Code</p>
                </a>
            </div>
            <div class="col-md-4 mb-4">
                <a href="../admin/payments.php" class="menu-card text-decoration-none">
                    <i class="fas fa-dollar-sign"></i>
                    <h5>Thu tiền</h5>
                    <p>Thanh toán, gia hạn</p>
                </a>
            </div>
            <div class="col-md-4 mb-4">
                <a href="../admin/reports.php" class="menu-card text-decoration-none">
                    <i class="fas fa-chart-bar"></i>
                    <h5>Báo cáo</h5>
                    <p>Xem thống kê</p>
                </a>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
