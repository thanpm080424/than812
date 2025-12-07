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

// Lấy thông tin hội viên và kiểm tra gói tập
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

// Kiểm tra gói còn hạn
$activePackage = $db->selectOne("
    SELECT 
        dk.*,
        gt.ten_goi,
        gt.so_buoi_pt
    FROM dang_ky_goi dk
    INNER JOIN goi_tap gt ON dk.ma_goi = gt.ma_goi
    WHERE dk.ma_hoi_vien = ? 
    AND dk.trang_thai IN ('dang_hoat_dong', 'cho_thanh_toan')
    AND dk.ngay_ket_thuc >= CURDATE()
    ORDER BY dk.ngay_ket_thuc DESC
    LIMIT 1
", [$member['ma_hoi_vien']]);

// Đếm số buổi đã dùng
$usedSessions = 0;
if ($activePackage && $activePackage['so_buoi_pt'] > 0) {
    $count = $db->selectOne("
        SELECT COUNT(*) as total 
        FROM lich_day_pt 
        WHERE ma_hoi_vien = ? 
        AND trang_thai != 'huy'
        AND ngay_day >= ?
    ", [$member['ma_hoi_vien'], $activePackage['ngay_bat_dau']]);
    $usedSessions = $count['total'] ?? 0;
}

$remainingSessions = ($activePackage['so_buoi_pt'] ?? 0) - $usedSessions;

// Xử lý đặt lịch
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['book_trainer'])) {
    try {
        if (!$activePackage) {
            throw new Exception('Bạn chưa có gói tập!');
        }
        
        if ($remainingSessions <= 0) {
            throw new Exception('Bạn đã hết số buổi PT trong gói!');
        }
        
        $trainerId = $_POST['ma_hlv'];
        $bookingDate = $_POST['ngay_day'];
        $startTime = $_POST['gio_bat_dau'];
        
        // Tính giờ kết thúc (1 tiếng)
        $endTime = date('H:i:s', strtotime($startTime) + 3600);
        
        // Check xem trainer có rảnh không
        $conflict = $db->selectOne("
            SELECT * FROM lich_day_pt 
            WHERE ma_hlv = ? 
            AND ngay_day = ? 
            AND trang_thai != 'huy'
            AND (
                (gio_bat_dau <= ? AND gio_ket_thuc > ?)
                OR (gio_bat_dau < ? AND gio_ket_thuc >= ?)
            )
        ", [$trainerId, $bookingDate, $startTime, $startTime, $endTime, $endTime]);
        
        if ($conflict) {
            throw new Exception('Huấn luyện viên đã có lịch vào thời gian này!');
        }
        
        // Insert booking
        $sql = "INSERT INTO lich_day_pt (ma_hoi_vien, ma_hlv, ngay_day, gio_bat_dau, gio_ket_thuc, trang_thai) 
                VALUES (?, ?, ?, ?, ?, 'da_dat')";
        $db->insert($sql, [$member['ma_hoi_vien'], $trainerId, $bookingDate, $startTime, $endTime]);
        
        setFlash('success', 'Đặt lịch thành công!');
        redirect('hoi-vien/lich-tap.php');
        
    } catch (Exception $e) {
        setFlash('danger', $e->getMessage());
    }
}

// Lấy danh sách HLV
$trainers = $db->select("
    SELECT 
        hlv.*,
        nd.ho_ten,
        nd.email,
        nd.so_dien_thoai,
        AVG(dg.diem_so) as rating
    FROM huan_luyen_vien hlv
    INNER JOIN nguoi_dung nd ON hlv.ma_nguoi_dung = nd.ma_nguoi_dung
    LEFT JOIN danh_gia_hlv dg ON hlv.ma_hlv = dg.ma_hlv
    WHERE hlv.trang_thai = 1
    GROUP BY hlv.ma_hlv
    ORDER BY rating DESC
");

// Error handling
if ($trainers === false || !is_array($trainers)) {
    error_log("Error loading trainers list");
    $trainers = [];
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đặt Lịch PT - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); min-height: 100vh; }
        .content-card { background: white; border-radius: 15px; padding: 30px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); margin-bottom: 20px; }
        .trainer-card { border: 2px solid #e9ecef; border-radius: 10px; padding: 20px; margin-bottom: 15px; transition: all 0.3s; cursor: pointer; }
        .trainer-card:hover { border-color: #ffc107; box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        .trainer-card.selected { border-color: #ffc107; background: #fff3cd; }
        .rating { color: #ffc107; }
        .time-slot { display: inline-block; padding: 10px 20px; border: 2px solid #e9ecef; border-radius: 8px; margin: 5px; cursor: pointer; transition: all 0.3s; }
        .time-slot:hover { border-color: #ffc107; }
        .time-slot.selected { border-color: #ffc107; background: #fff3cd; }
        .time-slot.disabled { opacity: 0.5; cursor: not-allowed; }
        .package-info { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; border-radius: 10px; margin-bottom: 20px; }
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
                    <a class="nav-link" href="bang-dieu-khien.php">Dashboard</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="lich-tap.php">Lịch tập</a>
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

        <!-- Package Info -->
        <?php if ($activePackage): ?>
        <div class="package-info">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h5 class="mb-0">
                        <i class="fas fa-box-open me-2"></i>
                        <?php echo htmlspecialchars($activePackage['ten_goi']); ?>
                    </h5>
                    <small>Còn lại: <?php echo $remainingSessions; ?>/<?php echo $activePackage['so_buoi_pt']; ?> buổi PT</small>
                </div>
                <div class="col-md-4 text-end">
                    <p class="mb-0">Hết hạn: <?php echo date('d/m/Y', strtotime($activePackage['ngay_ket_thuc'])); ?></p>
                </div>
            </div>
        </div>
        <?php else: ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            Bạn chưa có gói tập! Vui lòng <a href="#">đăng ký gói tập</a> để đặt lịch PT.
        </div>
        <?php endif; ?>

        <div class="content-card">
            <h2 class="mb-4"><i class="fas fa-calendar-plus me-2"></i> Đặt Lịch PT</h2>
            
            <form method="POST" id="bookingForm">
                <!-- Step 1: Chọn HLV -->
                <div class="mb-4">
                    <h5>Bước 1: Chọn Huấn luyện viên</h5>
                    <div class="row">
                        <?php foreach ($trainers as $trainer): ?>
                        <div class="col-md-6 mb-3">
                            <div class="trainer-card" onclick="selectTrainer(<?php echo $trainer['ma_hlv']; ?>)">
                                <div class="d-flex align-items-start">
                                    <div class="flex-grow-1">
                                        <h6 class="mb-1"><?php echo htmlspecialchars($trainer['ho_ten']); ?></h6>
                                        <p class="mb-1 small text-muted">
                                            <i class="fas fa-dumbbell me-1"></i>
                                            <?php echo htmlspecialchars($trainer['chuyen_mon']); ?>
                                        </p>
                                        <p class="mb-0 small">
                                            <span class="rating">
                                                <?php 
                                                $rating = $trainer['rating'] ? round($trainer['rating'], 1) : 0;
                                                for ($i = 1; $i <= 5; $i++) {
                                                    echo $i <= $rating ? '★' : '☆';
                                                }
                                                echo ' ' . $rating;
                                                ?>
                                            </span>
                                        </p>
                                    </div>
                                    <div>
                                        <span class="badge bg-success">Đang hoạt động</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <input type="hidden" name="ma_hlv" id="selectedTrainer" required>
                </div>

                <!-- Step 2: Chọn ngày -->
                <div class="mb-4" id="step2" style="display: none;">
                    <h5>Bước 2: Chọn Ngày</h5>
                    <div class="row">
                        <div class="col-md-6">
                            <input type="date" name="ngay_day" id="bookingDate" class="form-control" 
                                   min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>"
                                   max="<?php echo date('Y-m-d', strtotime('+30 days')); ?>"
                                   onchange="loadTimeSlots()" required>
                        </div>
                    </div>
                </div>

                <!-- Step 3: Chọn giờ -->
                <div class="mb-4" id="step3" style="display: none;">
                    <h5>Bước 3: Chọn Giờ</h5>
                    <div id="timeSlots">
                        <!-- Dynamically loaded -->
                    </div>
                    <input type="hidden" name="gio_bat_dau" id="selectedTime" required>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" name="book_trainer" class="btn btn-primary" 
                            id="submitBtn" style="display: none;">
                        <i class="fas fa-check me-2"></i> Xác nhận đặt lịch
                    </button>
                    <a href="lich-tap.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left me-2"></i> Quay lại
                    </a>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    function selectTrainer(trainerId) {
        // Remove previous selection
        document.querySelectorAll('.trainer-card').forEach(card => {
            card.classList.remove('selected');
        });
        
        // Add selection
        event.currentTarget.classList.add('selected');
        document.getElementById('selectedTrainer').value = trainerId;
        
        // Show step 2
        document.getElementById('step2').style.display = 'block';
    }

    function loadTimeSlots() {
        const date = document.getElementById('bookingDate').value;
        const trainerId = document.getElementById('selectedTrainer').value;
        
        if (!date || !trainerId) return;
        
        // Show step 3
        document.getElementById('step3').style.display = 'block';
        
        // Generate time slots (7am - 9pm)
        const slots = [];
        for (let hour = 7; hour <= 21; hour++) {
            slots.push(hour + ':00:00');
            slots.push(hour + ':30:00');
        }
        
        const container = document.getElementById('timeSlots');
        container.innerHTML = '';
        
        slots.forEach(time => {
            const displayTime = time.substring(0, 5);
            const slot = document.createElement('div');
            slot.className = 'time-slot';
            slot.textContent = displayTime;
            slot.onclick = () => selectTime(time, slot);
            container.appendChild(slot);
        });
    }

    function selectTime(time, element) {
        // Remove previous selection
        document.querySelectorAll('.time-slot').forEach(slot => {
            slot.classList.remove('selected');
        });
        
        // Add selection
        element.classList.add('selected');
        document.getElementById('selectedTime').value = time;
        
        // Show submit button
        document.getElementById('submitBtn').style.display = 'block';
    }
    </script>
</body>
</html>
