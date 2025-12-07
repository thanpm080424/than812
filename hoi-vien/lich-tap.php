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

// Critical check - member must exist
if (!$member) {
    setFlash('danger', 'Không tìm thấy thông tin hội viên!');
    redirect('public/login.php');
    exit;
}

// Xử lý hủy lịch
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['cancel_schedule'])) {
    $scheduleId = $_POST['ma_lich'];
    
    // Check thời gian (phải >24h trước buổi tập)
    $schedule = $db->selectOne("
        SELECT * FROM lich_day_pt 
        WHERE ma_lich = ? AND ma_hoi_vien = ?
    ", [$scheduleId, $member['ma_hoi_vien']]);
    
    if ($schedule) {
        $scheduleTime = strtotime($schedule['ngay_day'] . ' ' . $schedule['gio_bat_dau']);
        $hoursDiff = ($scheduleTime - time()) / 3600;
        
        if ($hoursDiff >= 24) {
            $sql = "UPDATE lich_day_pt SET trang_thai = 'huy' WHERE ma_lich = ?";
            $db->update($sql, [$scheduleId]);
            setFlash('success', 'Hủy lịch thành công!');
        } else {
            setFlash('warning', 'Chỉ có thể hủy lịch trước 24 giờ!');
        }
    }
    redirect('hoi-vien/lich-tap.php');
}

// Lấy filter parameters
$month = $_GET['month'] ?? date('m');
$year = $_GET['year'] ?? date('Y');
$trainer = $_GET['trainer'] ?? 'all';
$status = $_GET['status'] ?? 'all';

// Query lịch tập
$sql = "
    SELECT 
        ld.*,
        nd.ho_ten as ten_hlv,
        hlv.chuyen_mon
    FROM lich_day_pt ld
    INNER JOIN huan_luyen_vien hlv ON ld.ma_hlv = hlv.ma_hlv
    INNER JOIN nguoi_dung nd ON hlv.ma_nguoi_dung = nd.ma_nguoi_dung
    WHERE ld.ma_hoi_vien = ?
    AND YEAR(ld.ngay_day) = ?
    AND MONTH(ld.ngay_day) = ?
";

$params = [$member['ma_hoi_vien'], $year, $month];

if ($trainer != 'all') {
    $sql .= " AND ld.ma_hlv = ?";
    $params[] = $trainer;
}

if ($status != 'all') {
    $sql .= " AND ld.trang_thai = ?";
    $params[] = $status;
}

$sql .= " ORDER BY ld.ngay_day ASC, ld.gio_bat_dau ASC";

$schedules = $db->select($sql, $params);

// Error handling - prevent TypeError
if ($schedules === false || !is_array($schedules)) {
    error_log("Error loading PT schedules for member: " . $member['ma_hoi_vien']);
    $schedules = [];
}

// Lấy danh sách trainer để filter
$trainers = $db->select("
    SELECT DISTINCT hlv.ma_hlv, nd.ho_ten
    FROM lich_day_pt ld
    INNER JOIN huan_luyen_vien hlv ON ld.ma_hlv = hlv.ma_hlv
    INNER JOIN nguoi_dung nd ON hlv.ma_nguoi_dung = nd.ma_nguoi_dung
    WHERE ld.ma_hoi_vien = ?
", [$member['ma_hoi_vien']]);

// Error handling
if ($trainers === false || !is_array($trainers)) {
    error_log("Error loading trainers list for member: " . $member['ma_hoi_vien']);
    $trainers = [];
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lịch Tập PT - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); min-height: 100vh; }
        .content-card { background: white; border-radius: 15px; padding: 30px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }
        .schedule-item { background: #f8f9fa; border-left: 4px solid #ffc107; padding: 15px; border-radius: 8px; margin-bottom: 15px; }
        .schedule-item:hover { background: #e9ecef; }
        .status-badge { display: inline-block; padding: 5px 15px; border-radius: 20px; font-size: 0.85rem; }
        .status-da_hoan_thanh { background: #d4edda; color: #155724; }
        .status-da_dat { background: #cce5ff; color: #004085; }
        .status-huy { background: #f8d7da; color: #721c24; }
        .filter-card { background: #fff3cd; padding: 20px; border-radius: 10px; margin-bottom: 20px; }
        .calendar-view { display: grid; grid-template-columns: repeat(7, 1fr); gap: 5px; margin-top: 20px; }
        .calendar-day { aspect-ratio: 1; border: 1px solid #dee2e6; padding: 5px; border-radius: 5px; font-size: 0.85rem; }
        .calendar-day.has-schedule { background: #fff3cd; font-weight: bold; cursor: pointer; }
        .calendar-day.today { border: 2px solid #ffc107; }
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
                    <a class="nav-link" href="../public/logout.php">
                        <i class="fas fa-sign-out-alt me-2"></i> Đăng xuất
                    </a>
                </li>
            </ul>
        </div>
    </nav>

    <div class="container mt-4">
        <?php if ($flash): ?>
        <div class="alert alert-<?php echo $flash['type']; ?> alert-dismissible fade show">
            <?php echo $flash['message']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <div class="content-card">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><i class="fas fa-calendar-alt me-2"></i> Lịch Tập PT</h2>
                <a href="dat-hlv.php" class="btn btn-primary">
                    <i class="fas fa-plus me-2"></i> Đặt lịch mới
                </a>
            </div>

            <!-- Filter -->
            <div class="filter-card">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Tháng</label>
                        <select name="month" class="form-select">
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                            <option value="<?php echo sprintf('%02d', $m); ?>" 
                                    <?php echo $month == sprintf('%02d', $m) ? 'selected' : ''; ?>>
                                Tháng <?php echo $m; ?>
                            </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Năm</label>
                        <select name="year" class="form-select">
                            <?php for ($y = date('Y') - 1; $y <= date('Y') + 1; $y++): ?>
                            <option value="<?php echo $y; ?>" <?php echo $year == $y ? 'selected' : ''; ?>>
                                <?php echo $y; ?>
                            </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Huấn luyện viên</label>
                        <select name="trainer" class="form-select">
                            <option value="all">Tất cả</option>
                            <?php foreach ($trainers as $t): ?>
                            <option value="<?php echo $t['ma_hlv']; ?>" 
                                    <?php echo $trainer == $t['ma_hlv'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($t['ho_ten']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Trạng thái</label>
                        <select name="status" class="form-select">
                            <option value="all">Tất cả</option>
                            <option value="da_dat" <?php echo $status == 'da_dat' ? 'selected' : ''; ?>>Đã đặt</option>
                            <option value="da_hoan_thanh" <?php echo $status == 'da_hoan_thanh' ? 'selected' : ''; ?>>Đã hoàn thành</option>
                            <option value="huy" <?php echo $status == 'huy' ? 'selected' : ''; ?>>Đã hủy</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-warning">
                            <i class="fas fa-filter me-2"></i> Lọc
                        </button>
                        <a href="lich-tap.php" class="btn btn-secondary">
                            <i class="fas fa-redo me-2"></i> Reset
                        </a>
                    </div>
                </form>
            </div>

            <!-- Schedule List -->
            <h5 class="mb-3">Danh sách lịch tập (<?php echo count($schedules); ?> buổi)</h5>
            
            <?php if (empty($schedules)): ?>
            <div class="text-center py-5">
                <i class="fas fa-calendar-times fa-4x text-muted mb-3"></i>
                <p class="text-muted">Chưa có lịch tập nào trong tháng này</p>
                <a href="dat-hlv.php" class="btn btn-primary">Đặt lịch ngay</a>
            </div>
            <?php else: ?>
            <div class="schedules-list">
                <?php foreach ($schedules as $sch): 
                    $scheduleTime = strtotime($sch['ngay_day'] . ' ' . $sch['gio_bat_dau']);
                    $canCancel = (($scheduleTime - time()) / 3600) >= 24 && $sch['trang_thai'] == 'da_dat';
                ?>
                <div class="schedule-item">
                    <div class="row align-items-center">
                        <div class="col-md-6">
                            <h6 class="mb-2">
                                <i class="fas fa-user-tie text-warning me-2"></i>
                                <?php echo htmlspecialchars($sch['ten_hlv']); ?>
                            </h6>
                            <p class="mb-1 small text-muted">
                                <i class="fas fa-dumbbell me-2"></i>
                                <?php echo htmlspecialchars($sch['chuyen_mon']); ?>
                            </p>
                            <p class="mb-0">
                                <i class="fas fa-calendar me-2"></i>
                                <?php echo date('d/m/Y', strtotime($sch['ngay_day'])); ?>
                                <i class="fas fa-clock ms-3 me-2"></i>
                                <?php echo date('H:i', strtotime($sch['gio_bat_dau'])); ?> - 
                                <?php echo date('H:i', strtotime($sch['gio_ket_thuc'])); ?>
                            </p>
                        </div>
                        <div class="col-md-3">
                            <span class="status-badge status-<?php echo $sch['trang_thai']; ?>">
                                <?php 
                                $statusText = [
                                    'da_dat' => 'Đã đặt',
                                    'da_hoan_thanh' => 'Hoàn thành',
                                    'huy' => 'Đã hủy'
                                ];
                                echo $statusText[$sch['trang_thai']] ?? $sch['trang_thai'];
                                ?>
                            </span>
                        </div>
                        <div class="col-md-3 text-end">
                            <?php if ($canCancel): ?>
                            <form method="POST" style="display: inline;" 
                                  onsubmit="return confirm('Bạn chắc chắn muốn hủy lịch này?');">
                                <input type="hidden" name="ma_lich" value="<?php echo $sch['ma_lich']; ?>">
                                <button type="submit" name="cancel_schedule" class="btn btn-sm btn-danger">
                                    <i class="fas fa-times me-1"></i> Hủy lịch
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
