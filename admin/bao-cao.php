<?php
/**
 * Reports Page - PRODUCTION VERSION
 * MonkeyGym Management System
 * Admin Only - With Robust Error Handling
 */

require_once '../config/config.php';
require_once '../includes/Database.php';
require_once '../includes/helpers.php';

startSession();

if (!isLoggedIn() || !hasRole(['quan_tri'])) {
    redirect('public/login.php');
}

$db = new Database();
$user = getUserInfo();

// Get date range
$startDate = $_GET['start_date'] ?? date('Y-m-01'); // First day of month
$endDate = $_GET['end_date'] ?? date('Y-m-d'); // Today

// ============================================================================
// REVENUE STATISTICS - WITH ROBUST ERROR HANDLING
// ============================================================================
$revenueStats = [
    'tong_doanh_thu' => 0,
    'so_giao_dich' => 0,
    'doanh_thu_trung_binh' => 0
];

try {
    $result = $db->selectOne("
        SELECT 
            COALESCE(SUM(so_tien), 0) as tong_doanh_thu,
            COUNT(*) as so_giao_dich,
            COALESCE(AVG(so_tien), 0) as doanh_thu_trung_binh
        FROM thanh_toan
        WHERE trang_thai = 'thanh_cong'
        AND DATE(ngay_thanh_toan) BETWEEN ? AND ?
    ", [$startDate, $endDate]);
    
    if ($result !== false) {
        $revenueStats = [
            'tong_doanh_thu' => (float)($result['tong_doanh_thu'] ?? 0),
            'so_giao_dich' => (int)($result['so_giao_dich'] ?? 0),
            'doanh_thu_trung_binh' => (float)($result['doanh_thu_trung_binh'] ?? 0)
        ];
    }
} catch (Exception $e) {
    error_log("Revenue stats error: " . $e->getMessage());
}

// ============================================================================
// REVENUE BY PAYMENT METHOD
// ============================================================================
$revenueByMethod = [];
try {
    $result = $db->select("
        SELECT 
            phuong_thuc,
            COUNT(*) as so_luong,
            SUM(so_tien) as tong_tien
        FROM thanh_toan
        WHERE trang_thai = 'thanh_cong'
        AND DATE(ngay_thanh_toan) BETWEEN ? AND ?
        GROUP BY phuong_thuc
    ", [$startDate, $endDate]);
    
    if ($result !== false && is_array($result)) {
        $revenueByMethod = $result;
    }
} catch (Exception $e) {
    error_log("Payment method stats error: " . $e->getMessage());
}

// ============================================================================
// MEMBER STATISTICS
// ============================================================================
$memberStats = [
    'tong_hoi_vien' => 0,
    'hoi_vien_moi' => 0
];

try {
    $result = $db->selectOne("
        SELECT 
            COUNT(*) as tong_hoi_vien,
            SUM(CASE WHEN nd.ngay_tao >= ? THEN 1 ELSE 0 END) as hoi_vien_moi
        FROM hoi_vien hv
        INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung
        WHERE hv.deleted_at IS NULL
    ", [$startDate]);
    
    if ($result !== false) {
        $memberStats = [
            'tong_hoi_vien' => (int)($result['tong_hoi_vien'] ?? 0),
            'hoi_vien_moi' => (int)($result['hoi_vien_moi'] ?? 0)
        ];
    }
} catch (Exception $e) {
    error_log("Member stats error: " . $e->getMessage());
}

// ============================================================================
// PACKAGE STATISTICS
// ============================================================================
$packageStats = [];
try {
    $result = $db->select("
        SELECT 
            gt.ten_goi,
            COUNT(*) as so_luong,
            SUM(dk.gia_thanh_toan) as doanh_thu
        FROM dang_ky_goi dk
        INNER JOIN goi_tap gt ON dk.ma_goi = gt.ma_goi
        WHERE DATE(dk.ngay_bat_dau) BETWEEN ? AND ?
        GROUP BY gt.ma_goi
        ORDER BY so_luong DESC
    ", [$startDate, $endDate]);
    
    if ($result !== false && is_array($result)) {
        $packageStats = $result;
    }
} catch (Exception $e) {
    error_log("Package stats error: " . $e->getMessage());
}

// ============================================================================
// DAILY REVENUE CHART DATA
// ============================================================================
$dailyRevenue = [];
try {
    $result = $db->select("
        SELECT 
            DATE(ngay_thanh_toan) as ngay,
            SUM(so_tien) as doanh_thu
        FROM thanh_toan
        WHERE trang_thai = 'thanh_cong'
        AND DATE(ngay_thanh_toan) BETWEEN ? AND ?
        GROUP BY DATE(ngay_thanh_toan)
        ORDER BY ngay ASC
    ", [$startDate, $endDate]);
    
    if ($result !== false && is_array($result)) {
        $dailyRevenue = $result;
    }
} catch (Exception $e) {
    error_log("Daily revenue error: " . $e->getMessage());
}

// ============================================================================
// CHECK-IN STATISTICS
// ============================================================================
$checkinStats = [
    'tong_diem_danh' => 0,
    'hoi_vien_diem_danh' => 0
];

try {
    $result = $db->selectOne("
        SELECT 
            COUNT(*) as tong_diem_danh,
            COUNT(DISTINCT ma_hoi_vien) as hoi_vien_diem_danh
        FROM diem_danh
        WHERE ngay BETWEEN ? AND ?
    ", [$startDate, $endDate]);
    
    if ($result !== false) {
        $checkinStats = [
            'tong_diem_danh' => (int)($result['tong_diem_danh'] ?? 0),
            'hoi_vien_diem_danh' => (int)($result['hoi_vien_diem_danh'] ?? 0)
        ];
    }
} catch (Exception $e) {
    error_log("Checkin stats error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Báo cáo - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        body { background: #f5f7fa; }
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            height: 100%;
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
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="mb-0 fw-bold">
                <i class="fas fa-chart-line me-2 text-primary"></i> Báo cáo & Thống kê
            </h2>
            <button class="btn btn-outline-primary" onclick="window.print()">
                <i class="fas fa-print me-2"></i> In báo cáo
            </button>
        </div>
        
        <!-- Date Range Filter -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label fw-bold">Từ ngày</label>
                        <input type="date" name="start_date" class="form-control" 
                               value="<?= htmlspecialchars($startDate) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold">Đến ngày</label>
                        <input type="date" name="end_date" class="form-control" 
                               value="<?= htmlspecialchars($endDate) ?>">
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-filter me-2"></i> Lọc
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Summary Statistics -->
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 small">Tổng doanh thu</p>
                            <h3 class="fw-bold mb-0 text-success">
                                <?= formatCurrency($revenueStats['tong_doanh_thu']) ?>
                            </h3>
                            <small class="text-muted"><?= number_format((int)$revenueStats['so_giao_dich']) ?> giao dịch</small>
                        </div>
                        <div class="bg-success-subtle text-success p-3 rounded">
                            <i class="fas fa-dollar-sign fa-2x"></i>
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
                                <?= number_format((int)$memberStats['tong_hoi_vien']) ?>
                            </h3>
                            <small class="text-success">+<?= number_format((int)$memberStats['hoi_vien_moi']) ?> mới</small>
                        </div>
                        <div class="bg-primary-subtle text-primary p-3 rounded">
                            <i class="fas fa-users fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 small">Lượt điểm danh</p>
                            <h3 class="fw-bold mb-0 text-info">
                                <?= number_format((int)$checkinStats['tong_diem_danh']) ?>
                            </h3>
                            <small class="text-muted"><?= number_format((int)$checkinStats['hoi_vien_diem_danh']) ?> HV</small>
                        </div>
                        <div class="bg-info-subtle text-info p-3 rounded">
                            <i class="fas fa-qrcode fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1 small">DTB / giao dịch</p>
                            <h3 class="fw-bold mb-0 text-warning">
                                <?= formatCurrency($revenueStats['doanh_thu_trung_binh']) ?>
                            </h3>
                            <small class="text-muted">Trung bình</small>
                        </div>
                        <div class="bg-warning-subtle text-warning p-3 rounded">
                            <i class="fas fa-chart-bar fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Charts Row -->
        <div class="row">
            <!-- Revenue Chart -->
            <div class="col-md-8">
                <div class="chart-card">
                    <h5 class="mb-3 fw-bold">Doanh thu theo ngày</h5>
                    <canvas id="revenueChart"></canvas>
                </div>
            </div>
            
            <!-- Payment Method Chart -->
            <div class="col-md-4">
                <div class="chart-card">
                    <h5 class="mb-3 fw-bold">Phương thức thanh toán</h5>
                    <canvas id="paymentMethodChart"></canvas>
                </div>
            </div>
        </div>
        
        <!-- Package Statistics -->
        <div class="chart-card">
            <h5 class="mb-3 fw-bold">Thống kê gói tập</h5>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead class="bg-light">
                        <tr>
                            <th>Tên gói</th>
                            <th>Số lượng bán</th>
                            <th>Doanh thu</th>
                            <th>% Doanh thu</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $totalRevenue = array_sum(array_column($packageStats, 'doanh_thu'));
                        foreach ($packageStats as $pkg): 
                            $percent = $totalRevenue > 0 ? ($pkg['doanh_thu'] / $totalRevenue * 100) : 0;
                        ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($pkg['ten_goi']) ?></strong></td>
                            <td><?= number_format((int)$pkg['so_luong']) ?></td>
                            <td class="text-success fw-bold"><?= formatCurrency((float)$pkg['doanh_thu']) ?></td>
                            <td>
                                <div class="d-flex align-items-center">
                                    <div class="progress flex-grow-1 me-2" style="height: 8px;">
                                        <div class="progress-bar" style="width: <?= number_format($percent, 1) ?>%"></div>
                                    </div>
                                    <small><?= number_format($percent, 1) ?>%</small>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($packageStats)): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted">Không có dữ liệu</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Revenue Chart
        const revenueCtx = document.getElementById('revenueChart').getContext('2d');
        new Chart(revenueCtx, {
            type: 'line',
            data: {
                labels: <?= json_encode(array_column($dailyRevenue, 'ngay')) ?>,
                datasets: [{
                    label: 'Doanh thu (VNĐ)',
                    data: <?= json_encode(array_map(function($d) { 
                        return (float)($d['doanh_thu'] ?? 0); 
                    }, $dailyRevenue)) ?>,
                    borderColor: 'rgb(75, 192, 192)',
                    backgroundColor: 'rgba(75, 192, 192, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return value.toLocaleString('vi-VN');
                            }
                        }
                    }
                }
            }
        });
        
        // Payment Method Chart
        const paymentCtx = document.getElementById('paymentMethodChart').getContext('2d');
        new Chart(paymentCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode(array_map(function($m) { 
                    $method = $m['phuong_thuc'] ?? 'unknown';
                    return ucfirst(str_replace('_', ' ', $method)); 
                }, $revenueByMethod)) ?>,
                datasets: [{
                    data: <?= json_encode(array_map(function($m) { 
                        return (float)($m['tong_tien'] ?? 0); 
                    }, $revenueByMethod)) ?>,
                    backgroundColor: [
                        'rgb(255, 99, 132)',
                        'rgb(54, 162, 235)',
                        'rgb(255, 205, 86)'
                    ]
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });
    </script>
</body>
</html>