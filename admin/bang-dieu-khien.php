<?php
/**
 * Admin Dashboard - WITH STANDARDIZED SIDEBAR
 * MonkeyGym Management System
 */

require_once '../config/config.php';
require_once '../includes/Database.php';
require_once '../includes/helpers.php';

startSession();

if (!isLoggedIn() || !hasRole(['quan_tri', 'nhan_vien'])) {
    redirect('public/login.php');
}

$db = new Database();
$user = getUserInfo();

// Get statistics
$stats = [
    'total_revenue' => 0,
    'total_members' => 0,
    'new_members_month' => 0,
    'active_packages' => 0,
    'expiring_soon' => 0
];

try {
    // Total revenue
    $result = $db->selectOne("SELECT COALESCE(SUM(so_tien), 0) as total FROM thanh_toan WHERE trang_thai = 'thanh_cong'");
    $stats['total_revenue'] = $result['total'];
    
    // Total members
    $result = $db->selectOne("SELECT COUNT(*) as total FROM hoi_vien WHERE deleted_at IS NULL");
    $stats['total_members'] = $result['total'];
    
    // New members this month
    $result = $db->selectOne("
        SELECT COUNT(*) as total FROM hoi_vien hv 
        INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung 
        WHERE MONTH(nd.ngay_tao) = MONTH(CURDATE()) 
        AND YEAR(nd.ngay_tao) = YEAR(CURDATE())
        AND hv.deleted_at IS NULL
    ");
    $stats['new_members_month'] = $result['total'];
    
    // Active packages
    $result = $db->selectOne("SELECT COUNT(*) as total FROM dang_ky_goi WHERE trang_thai = 'dang_hoat_dong'");
    $stats['active_packages'] = $result['total'];
    
    // Expiring soon (within 7 days)
    $result = $db->selectOne("
        SELECT COUNT(*) as total FROM dang_ky_goi 
        WHERE trang_thai = 'dang_hoat_dong' 
        AND DATEDIFF(ngay_ket_thuc, CURDATE()) <= 7 
        AND DATEDIFF(ngay_ket_thuc, CURDATE()) >= 0
    ");
    $stats['expiring_soon'] = $result['total'];
    
} catch (Exception $e) {
    error_log("Dashboard stats error: " . $e->getMessage());
}

// Get recent members
$recentMembers = $db->select("
    SELECT hv.ma_hoi_vien, nd.ho_ten, nd.email, nd.ngay_tao
    FROM hoi_vien hv
    INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung
    WHERE hv.deleted_at IS NULL
    ORDER BY nd.ngay_tao DESC
    LIMIT 5
");

// Get expiring packages
$expiringPackages = $db->select("
    SELECT 
        dk.ma_dang_ky,
        dk.ngay_ket_thuc,
        nd.ho_ten,
        gt.ten_goi
    FROM dang_ky_goi dk
    INNER JOIN hoi_vien hv ON dk.ma_hoi_vien = hv.ma_hoi_vien
    INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung
    INNER JOIN goi_tap gt ON dk.ma_goi = gt.ma_goi
    WHERE dk.trang_thai = 'dang_hoat_dong'
    AND DATEDIFF(dk.ngay_ket_thuc, CURDATE()) <= 7
    AND DATEDIFF(dk.ngay_ket_thuc, CURDATE()) >= 0
    ORDER BY dk.ngay_ket_thuc ASC
    LIMIT 5
");
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tổng quan - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f5f7fa; }
        .stat-card { 
            background: white; 
            border-radius: 12px; 
            padding: 25px; 
            box-shadow: 0 4px 12px rgba(0,0,0,0.05); 
            transition: transform 0.3s;
            height: 100%;
        }
        .stat-card:hover { transform: translateY(-5px); }
        .stat-icon { 
            width: 60px; 
            height: 60px; 
            border-radius: 12px; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            font-size: 24px;
        }
        .chart-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/admin-sidebar.php'; ?>
    
    <div class="main-content">
        <h2 class="mb-4 fw-bold">
            <i class="fas fa-chart-line me-2 text-primary"></i> Tổng quan hệ thống
        </h2>
        
        <!-- Statistics Cards -->
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 small">Tổng doanh thu</p>
                            <h3 class="fw-bold mb-0 text-success">
                                <?= formatCurrency($stats['total_revenue']) ?>
                            </h3>
                        </div>
                        <div class="stat-icon bg-success-subtle text-success">
                            <i class="fas fa-dollar-sign"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 small">Tổng hội viên</p>
                            <h3 class="fw-bold mb-0 text-primary">
                                <?= number_format($stats['total_members']) ?>
                            </h3>
                        </div>
                        <div class="stat-icon bg-primary-subtle text-primary">
                            <i class="fas fa-users"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 small">HV mới tháng này</p>
                            <h3 class="fw-bold mb-0 text-info">
                                <?= number_format($stats['new_members_month']) ?>
                            </h3>
                        </div>
                        <div class="stat-icon bg-info-subtle text-info">
                            <i class="fas fa-user-plus"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 small">Gói đang hoạt động</p>
                            <h3 class="fw-bold mb-0 text-warning">
                                <?= number_format($stats['active_packages']) ?>
                            </h3>
                        </div>
                        <div class="stat-icon bg-warning-subtle text-warning">
                            <i class="fas fa-box"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Alert for expiring packages -->
        <?php if ($stats['expiring_soon'] > 0): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <strong>Cảnh báo:</strong> Có <?= $stats['expiring_soon'] ?> gói tập sắp hết hạn trong 7 ngày tới!
            <a href="hoi-vien.php?status=sap_het_han" class="alert-link">Xem chi tiết →</a>
        </div>
        <?php endif; ?>
        
        <div class="row">
            <!-- Recent Members -->
            <div class="col-md-6">
                <div class="chart-card">
                    <h5 class="mb-3 fw-bold">
                        <i class="fas fa-user-friends me-2 text-primary"></i> Hội viên mới nhất
                    </h5>
                    <div class="list-group list-group-flush">
                        <?php if (empty($recentMembers)): ?>
                        <p class="text-muted">Chưa có hội viên nào</p>
                        <?php else: ?>
                        <?php foreach ($recentMembers as $member): ?>
                        <div class="list-group-item px-0 border-0">
                            <div class="d-flex align-items-center">
                                <img src="https://ui-avatars.com/api/?name=<?= urlencode($member['ho_ten']) ?>&size=40" 
                                     class="rounded-circle me-3">
                                <div class="flex-grow-1">
                                    <div class="fw-bold"><?= htmlspecialchars($member['ho_ten']) ?></div>
                                    <small class="text-muted"><?= htmlspecialchars($member['email']) ?></small>
                                </div>
                                <div class="text-end">
                                    <small class="text-muted"><?= formatDate($member['ngay_tao']) ?></small>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="mt-3">
                        <a href="hoi-vien.php" class="btn btn-outline-primary btn-sm">
                            Xem tất cả <i class="fas fa-arrow-right ms-1"></i>
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Expiring Packages -->
            <div class="col-md-6">
                <div class="chart-card">
                    <h5 class="mb-3 fw-bold">
                        <i class="fas fa-clock me-2 text-warning"></i> Gói tập sắp hết hạn
                    </h5>
                    <div class="list-group list-group-flush">
                        <?php if (empty($expiringPackages)): ?>
                        <p class="text-muted">Không có gói nào sắp hết hạn</p>
                        <?php else: ?>
                        <?php foreach ($expiringPackages as $pkg): ?>
                        <div class="list-group-item px-0 border-0">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="fw-bold"><?= htmlspecialchars($pkg['ho_ten']) ?></div>
                                    <small class="text-muted"><?= htmlspecialchars($pkg['ten_goi']) ?></small>
                                </div>
                                <div class="text-end">
                                    <?php 
                                    $days = daysDifference($pkg['ngay_ket_thuc']);
                                    ?>
                                    <span class="badge bg-warning">
                                        <?= $days ?> ngày
                                    </span>
                                    <div>
                                        <small class="text-muted"><?= formatDate($pkg['ngay_ket_thuc']) ?></small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="mt-3">
                        <a href="hoi-vien.php?status=sap_het_han" class="btn btn-outline-warning btn-sm">
                            Xem tất cả <i class="fas fa-arrow-right ms-1"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="chart-card">
            <h5 class="mb-3 fw-bold">
                <i class="fas fa-bolt me-2 text-primary"></i> Thao tác nhanh
            </h5>
            <div class="row g-3">
                <div class="col-md-3">
                    <a href="them-hoi-vien.php" class="btn btn-primary w-100">
                        <i class="fas fa-user-plus me-2"></i> Thêm hội viên
                    </a>
                </div>
                <div class="col-md-3">
                    <a href="diem-danh.php" class="btn btn-success w-100">
                        <i class="fas fa-qrcode me-2"></i> Điểm danh
                    </a>
                </div>
                <div class="col-md-3">
                    <a href="thanh-toan.php" class="btn btn-warning w-100">
                        <i class="fas fa-money-bill me-2"></i> Thanh toán
                    </a>
                </div>
                <div class="col-md-3">
                    <a href="bao-cao.php" class="btn btn-info w-100">
                        <i class="fas fa-chart-bar me-2"></i> Báo cáo
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
