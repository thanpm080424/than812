<?php
require_once '../config/config.php';
require_once '../includes/Database.php';
require_once '../includes/helpers.php';

startSession();

if (!isLoggedIn() || !hasRole('hoi_vien')) {
    redirect('public/login.php');
}

$db = new Database();
$user = getUserInfo();

// Lấy thông tin hội viên
$member = $db->selectOne("
    SELECT hv.*, nd.ho_ten 
    FROM hoi_vien hv
    INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung
    WHERE nd.ma_nguoi_dung = ?
", [$user['id']]);

// Critical check
if (!$member) {
    setFlash('danger', 'Không tìm thấy thông tin hội viên!');
    redirect('public/login.php');
    exit;
}

// Get filter parameters
$tab = $_GET['tab'] ?? 'checkin';
$fromDate = $_GET['from'] ?? date('Y-m-01'); // First day of month
$toDate = $_GET['to'] ?? date('Y-m-d');

// Check-in history
$checkins = $db->select("
    SELECT 
        dd.*,
        DATE(dd.thoi_gian_vao) as ngay_checkin,
        TIME(dd.thoi_gian_vao) as gio_vao,
        TIME(dd.thoi_gian_ra) as gio_ra,
        TIMESTAMPDIFF(MINUTE, dd.thoi_gian_vao, dd.thoi_gian_ra) as phut_tap
    FROM diem_danh dd
    WHERE dd.ma_hoi_vien = ?
    AND DATE(dd.thoi_gian_vao) BETWEEN ? AND ?
    ORDER BY dd.thoi_gian_vao DESC
", [$member['ma_hoi_vien'], $fromDate, $toDate]);

// Error handling
if ($checkins === false || !is_array($checkins)) {
    error_log("Error loading checkin history for member: " . $member['ma_hoi_vien']);
    $checkins = [];
}

// Check-in stats
$stats = $db->selectOne("
    SELECT 
        COUNT(*) as total_checkins,
        COUNT(DISTINCT DATE(thoi_gian_vao)) as unique_days,
        AVG(TIMESTAMPDIFF(MINUTE, thoi_gian_vao, thoi_gian_ra)) as avg_minutes
    FROM diem_danh
    WHERE ma_hoi_vien = ?
    AND thoi_gian_ra IS NOT NULL
    AND DATE(thoi_gian_vao) BETWEEN ? AND ?
", [$member['ma_hoi_vien'], $fromDate, $toDate]);

// Default stats if query fails
if (!$stats) {
    $stats = ['total_checkins' => 0, 'unique_days' => 0, 'avg_minutes' => 0];
}

// Payment history
$payments = $db->select("
    SELECT 
        tt.*,
        gt.ten_goi,
        dk.ngay_bat_dau,
        dk.ngay_ket_thuc
    FROM thanh_toan tt
    LEFT JOIN dang_ky_goi dk ON tt.ma_dang_ky = dk.ma_dang_ky
    LEFT JOIN goi_tap gt ON dk.ma_goi = gt.ma_goi
    WHERE tt.ma_hoi_vien = ?
    AND DATE(tt.ngay_thanh_toan) BETWEEN ? AND ?
    ORDER BY tt.ngay_thanh_toan DESC
", [$member['ma_hoi_vien'], $fromDate, $toDate]);

// Error handling
if ($payments === false || !is_array($payments)) {
    error_log("Error loading payment history for member: " . $member['ma_hoi_vien']);
    $payments = [];
}

// Payment stats
$paymentStats = $db->selectOne("
    SELECT 
        COUNT(*) as total_payments,
        SUM(so_tien) as total_amount
    FROM thanh_toan
    WHERE ma_hoi_vien = ?
    AND DATE(ngay_thanh_toan) BETWEEN ? AND ?
", [$member['ma_hoi_vien'], $fromDate, $toDate]);

// Default payment stats if query fails
if (!$paymentStats) {
    $paymentStats = ['total_payments' => 0, 'total_amount' => 0];
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lịch Sử - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); min-height: 100vh; }
        .content-card { background: white; border-radius: 15px; padding: 30px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }
        .stats-card { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 10px; padding: 20px; text-align: center; }
        .stats-card h3 { font-size: 2rem; margin-bottom: 5px; }
        .history-item { background: #f8f9fa; border-left: 4px solid #28a745; padding: 15px; border-radius: 8px; margin-bottom: 10px; }
        .payment-item { border-left-color: #ffc107; }
        .filter-card { background: #fff3cd; padding: 20px; border-radius: 10px; margin-bottom: 20px; }
        .tab-custom { border-bottom: 3px solid #ffc107; padding-bottom: 10px; margin-bottom: 20px; }
        .tab-custom .nav-link { color: #6c757d; border: none; border-bottom: 3px solid transparent; }
        .tab-custom .nav-link.active { color: #ffc107; border-bottom-color: #ffc107; font-weight: bold; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="bang-dieu-khien.php">
                <i class="fas fa-dumbbell me-2"></i> MONKEY GYM
            </a>
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <a class="nav-link" href="bang-dieu-khien.php">
                        <i class="fas fa-home me-2"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="lich-tap.php">Lịch tập</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="../public/logout.php">Đăng xuất</a>
                </li>
            </ul>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="content-card">
            <h2 class="mb-4"><i class="fas fa-history me-2"></i> Lịch Sử Hoạt Động</h2>

            <!-- Filter -->
            <div class="filter-card">
                <form method="GET" class="row g-3">
                    <input type="hidden" name="tab" value="<?php echo $tab; ?>">
                    <div class="col-md-4">
                        <label class="form-label">Từ ngày</label>
                        <input type="date" name="from" class="form-control" 
                               value="<?php echo $fromDate; ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Đến ngày</label>
                        <input type="date" name="to" class="form-control" 
                               value="<?php echo $toDate; ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">&nbsp;</label>
                        <div>
                            <button type="submit" class="btn btn-warning">
                                <i class="fas fa-filter me-2"></i> Lọc
                            </button>
                            <a href="?tab=<?php echo $tab; ?>" class="btn btn-secondary">
                                <i class="fas fa-redo me-2"></i> Reset
                            </a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Tabs -->
            <ul class="nav nav-tabs tab-custom">
                <li class="nav-item">
                    <a class="nav-link <?php echo $tab == 'checkin' ? 'active' : ''; ?>" 
                       href="?tab=checkin&from=<?php echo $fromDate; ?>&to=<?php echo $toDate; ?>">
                        <i class="fas fa-clipboard-check me-2"></i> Điểm danh
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $tab == 'payment' ? 'active' : ''; ?>" 
                       href="?tab=payment&from=<?php echo $fromDate; ?>&to=<?php echo $toDate; ?>">
                        <i class="fas fa-money-bill me-2"></i> Thanh toán
                    </a>
                </li>
            </ul>

            <!-- Check-in Tab -->
            <?php if ($tab == 'checkin'): ?>
            <div>
                <!-- Stats -->
                <div class="row mb-4">
                    <div class="col-md-4">
                        <div class="stats-card">
                            <i class="fas fa-check-circle fa-2x mb-2"></i>
                            <h3><?php echo $stats['total_checkins'] ?? 0; ?></h3>
                            <p class="mb-0">Tổng lượt check-in</p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="stats-card">
                            <i class="fas fa-calendar-day fa-2x mb-2"></i>
                            <h3><?php echo $stats['unique_days'] ?? 0; ?></h3>
                            <p class="mb-0">Số ngày tập</p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="stats-card">
                            <i class="fas fa-clock fa-2x mb-2"></i>
                            <h3><?php echo round($stats['avg_minutes'] ?? 0); ?> phút</h3>
                            <p class="mb-0">Thời gian TB/buổi</p>
                        </div>
                    </div>
                </div>

                <!-- History -->
                <h5 class="mb-3">Lịch sử check-in (<?php echo count($checkins); ?> lần)</h5>
                <?php if (empty($checkins)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                    <p class="text-muted">Chưa có lịch sử check-in trong khoảng thời gian này</p>
                </div>
                <?php else: ?>
                <?php foreach ($checkins as $checkin): ?>
                <div class="history-item">
                    <div class="row align-items-center">
                        <div class="col-md-3">
                            <h6 class="mb-0">
                                <i class="fas fa-calendar me-2 text-success"></i>
                                <?php echo date('d/m/Y', strtotime($checkin['ngay_checkin'])); ?>
                            </h6>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted">Giờ vào:</span>
                            <strong><?php echo $checkin['gio_vao']; ?></strong>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted">Giờ ra:</span>
                            <strong><?php echo $checkin['gio_ra'] ?: '-'; ?></strong>
                        </div>
                        <div class="col-md-3 text-end">
                            <?php if ($checkin['phut_tap']): ?>
                            <span class="badge bg-success">
                                <?php echo $checkin['phut_tap']; ?> phút
                            </span>
                            <?php else: ?>
                            <span class="badge bg-warning">Đang tập</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Payment Tab -->
            <?php if ($tab == 'payment'): ?>
            <div>
                <!-- Stats -->
                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="stats-card">
                            <i class="fas fa-receipt fa-2x mb-2"></i>
                            <h3><?php echo $paymentStats['total_payments'] ?? 0; ?></h3>
                            <p class="mb-0">Tổng giao dịch</p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="stats-card">
                            <i class="fas fa-coins fa-2x mb-2"></i>
                            <h3><?php echo number_format($paymentStats['total_amount'] ?? 0); ?>đ</h3>
                            <p class="mb-0">Tổng chi tiêu</p>
                        </div>
                    </div>
                </div>

                <!-- History -->
                <h5 class="mb-3">Lịch sử thanh toán (<?php echo count($payments); ?> giao dịch)</h5>
                <?php if (empty($payments)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                    <p class="text-muted">Chưa có giao dịch nào trong khoảng thời gian này</p>
                </div>
                <?php else: ?>
                <?php foreach ($payments as $payment): ?>
                <div class="history-item payment-item">
                    <div class="row align-items-center">
                        <div class="col-md-4">
                            <h6 class="mb-1">
                                <?php echo htmlspecialchars($payment['ten_goi'] ?? 'N/A'); ?>
                            </h6>
                            <small class="text-muted">
                                <i class="fas fa-calendar me-1"></i>
                                <?php echo date('d/m/Y', strtotime($payment['ngay_thanh_toan'])); ?>
                            </small>
                        </div>
                        <div class="col-md-3">
                            <span class="text-muted small">Phương thức:</span><br>
                            <strong><?php echo htmlspecialchars($payment['phuong_thuc']); ?></strong>
                        </div>
                        <div class="col-md-2">
                            <span class="badge bg-<?php echo $payment['trang_thai'] == 'thanh_cong' ? 'success' : 'warning'; ?>">
                                <?php echo $payment['trang_thai'] == 'thanh_cong' ? 'Thành công' : 'Chờ xử lý'; ?>
                            </span>
                        </div>
                        <div class="col-md-3 text-end">
                            <h5 class="mb-0 text-warning">
                                <?php echo number_format($payment['so_tien']); ?>đ
                            </h5>
                        </div>
                    </div>
                    <?php if ($payment['ngay_bat_dau'] && $payment['ngay_ket_thuc']): ?>
                    <small class="text-muted d-block mt-2">
                        <i class="fas fa-clock me-1"></i>
                        Thời hạn: <?php echo date('d/m/Y', strtotime($payment['ngay_bat_dau'])); ?> 
                        - <?php echo date('d/m/Y', strtotime($payment['ngay_ket_thuc'])); ?>
                    </small>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
