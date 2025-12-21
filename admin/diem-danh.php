<?php
/**
 * QR Check-in Page - HYBRID VERSION
 * MonkeyGym Management System
 * Working logic from document 3 + Enhanced features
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

// ============================================================================
// XỬ LÝ CHECK-IN (GIỮ NGUYÊN LOGIC DOCUMENT 3)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['qr_code'])) {
    
    // CSRF Protection (thêm mới)
    if (isset($_POST['csrf_token']) && !validateCSRFToken($_POST['csrf_token'])) {
        jsonResponse([
            'success' => false,
            'message' => 'Invalid CSRF token'
        ]);
        exit;
    }
    
    $qrCode = sanitize($_POST['qr_code']);
    
    try {
        // Tìm hội viên theo QR Code (LOGIC DOCUMENT 3)
        $member = $db->selectOne("
            SELECT 
                hv.ma_hoi_vien,
                hv.ma_nguoi_dung,
                nd.ho_ten,
                nd.email,
                nd.so_dien_thoai,
                hv.ma_qr
            FROM hoi_vien hv
            INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung
            WHERE hv.ma_qr = :qr
        ", [':qr' => $qrCode]);
        
        if (!$member) {
            jsonResponse([
                'success' => false,
                'message' => 'Không tìm thấy hội viên với mã QR này!'
            ]);
            exit;
        }
        
        // Kiểm tra gói tập (LOGIC DOCUMENT 3)
        $package = $db->selectOne("
            SELECT 
                dk.*,
                gt.ten_goi
            FROM dang_ky_goi dk
            INNER JOIN goi_tap gt ON dk.ma_goi = gt.ma_goi
            WHERE dk.ma_hoi_vien = :id 
            AND dk.trang_thai IN ('dang_hoat_dong', 'cho_thanh_toan')
            AND dk.ngay_ket_thuc >= CURDATE()
            ORDER BY dk.ngay_ket_thuc DESC
            LIMIT 1
        ", [':id' => $member['ma_hoi_vien']]);
        
        if (!$package) {
            jsonResponse([
                'success' => false,
                'message' => 'Hội viên chưa có gói tập hoặc đã hết hạn!',
                'data' => ['member' => $member]
            ]);
            exit;
        }
        
        // Check nếu gói chưa thanh toán (LOGIC DOCUMENT 3)
        if ($package['trang_thai'] == 'cho_thanh_toan') {
            jsonResponse([
                'success' => false,
                'message' => 'Gói tập chưa thanh toán! Vui lòng thanh toán để sử dụng dịch vụ.',
                'data' => [
                    'member' => $member,
                    'package' => $package
                ]
            ]);
            exit;
        }
        
        // Kiểm tra đã check-in hôm nay (LOGIC DOCUMENT 3 - TABLE STRUCTURE ĐÚNG)
        $today = date('Y-m-d');
        $checkedToday = $db->selectOne("
            SELECT * FROM diem_danh 
            WHERE ma_hoi_vien = :id 
            AND ngay = :today
        ", [':id' => $member['ma_hoi_vien'], ':today' => $today]);
        
        if ($checkedToday) {
            jsonResponse([
                'success' => false,
                'message' => 'Hội viên đã check-in hôm nay lúc ' . 
                             date('H:i', strtotime($checkedToday['gio_diem_danh'])),
                'data' => [
                    'member'  => $member,
                    'package' => $package,
                    'checkin' => $checkedToday
                ]
            ]);
            exit;
        }
        
        // Tạo check-in mới (LOGIC DOCUMENT 3 - TABLE STRUCTURE ĐÚNG)
        $sqlCheckin = "INSERT INTO diem_danh (ma_hoi_vien, ngay, gio_diem_danh, phuong_thuc, ghi_chu) 
                       VALUES (:member_id, CURDATE(), CURTIME(), 'qr_code', :note)";
        $checkinId = $db->insert($sqlCheckin, [
            ':member_id' => $member['ma_hoi_vien'],
            ':note'      => 'Check-in bởi ' . $user['ho_ten']
        ]);
        
        if ($checkinId) {
            logActivity($user['id'], 'Check-in hội viên', 'Hội viên: ' . $member['ho_ten']);
            
            jsonResponse([
                'success' => true,
                'message' => 'Check-in thành công!',
                'data' => [
                    'member'  => $member,
                    'package' => $package,
                    'checkin_id' => $checkinId,
                    'time' => date('H:i:s')
                ]
            ]);
            exit;
        } else {
            jsonResponse([
                'success' => false,
                'message' => 'Lỗi khi lưu check-in!'
            ]);
            exit;
        }
        
    } catch (Exception $e) {
        error_log("Check-in error: " . $e->getMessage());
        jsonResponse([
            'success' => false,
            'message' => 'Lỗi: ' . $e->getMessage()
        ]);
        exit;
    }
}

// ============================================================================
// GET PAGE DATA (THÊM FEATURES TỪ FIXED VERSION)
// ============================================================================

// Get date range from query params
$startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-7 days'));
$endDate = $_GET['end_date'] ?? date('Y-m-d');

// Get today's check-ins count (QUERY ĐÚNG VỚI TABLE STRUCTURE)
$todayStats = ['total' => 0];
try {
    $result = $db->selectOne("
        SELECT COUNT(*) as total FROM diem_danh 
        WHERE ngay = CURDATE()
    ");
    if ($result !== false && isset($result['total'])) {
        $todayStats = $result;
    }
} catch (Exception $e) {
    error_log("Stats query error: " . $e->getMessage());
}

// Get recent check-ins (QUERY ĐÚNG VỚI TABLE STRUCTURE)
$recentCheckins = [];
try {
    $result = $db->select("
        SELECT 
            dd.ma_diem_danh,
            dd.ma_hoi_vien,
            dd.ngay,
            dd.gio_diem_danh,
            dd.phuong_thuc,
            nd.ho_ten,
            nd.so_dien_thoai,
            gt.ten_goi
        FROM diem_danh dd
        INNER JOIN hoi_vien hv ON dd.ma_hoi_vien = hv.ma_hoi_vien
        INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung
        LEFT JOIN dang_ky_goi dk ON hv.ma_hoi_vien = dk.ma_hoi_vien 
            AND dk.trang_thai = 'dang_hoat_dong'
        LEFT JOIN goi_tap gt ON dk.ma_goi = gt.ma_goi
        WHERE dd.ngay BETWEEN :start AND :end
        ORDER BY dd.ngay DESC, dd.gio_diem_danh DESC
        LIMIT 50
    ", [':start' => $startDate, ':end' => $endDate]);
    
    if ($result !== false && is_array($result)) {
        $recentCheckins = $result;
    }
} catch (Exception $e) {
    error_log("Check-ins query error: " . $e->getMessage());
}

// Generate CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Điểm danh - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <style>
        body { background: #f5f7fa; }
        
        .scanner-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }
        
        .scanner-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px;
            border-radius: 12px;
            margin: -30px -30px 30px -30px;
            text-align: center;
        }
        
        #reader {
            border-radius: 10px;
            overflow: hidden;
            margin: 20px 0;
            border: 3px dashed #667eea;
        }
        
        .btn-scan {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 12px 30px;
            font-size: 18px;
            color: white;
        }
        
        .btn-scan:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
            color: white;
        }
        
        .stats-box {
            background: white;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        
        .stats-box h3 {
            color: #667eea;
            font-weight: bold;
            margin-bottom: 5px;
        }
        
        .result-card {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            margin-top: 20px;
            display: none;
            animation: slideIn 0.3s ease;
        }
        
        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .result-card.success {
            background: #d4edda;
            border: 2px solid #28a745;
        }
        
        .result-card.error {
            background: #f8d7da;
            border: 2px solid #dc3545;
        }
        
        .member-info {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-top: 15px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .checkin-list {
            max-height: 500px;
            overflow-y: auto;
        }
        
        .checkin-item {
            background: white;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 10px;
            border-left: 4px solid #667eea;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        
        .date-badge {
            background: #e7f3ff;
            color: #0066cc;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .method-badge {
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 11px;
        }
        
        .method-qr {
            background: #d4edda;
            color: #155724;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/admin-sidebar.php'; ?>
    
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="mb-1 fw-bold">
                    <i class="fas fa-qrcode me-2 text-primary"></i> Điểm danh hội viên
                </h2>
                <p class="text-muted mb-0">Quét QR hoặc nhập mã để check-in</p>
            </div>
        </div>
        
        <!-- Stats Row -->
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="stats-box">
                    <h3 id="today-checkins"><?= number_format((int)$todayStats['total']) ?></h3>
                    <small class="text-muted">Check-in hôm nay</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stats-box">
                    <h3 id="current-time"><?= date('H:i:s') ?></h3>
                    <small class="text-muted">Giờ hiện tại</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stats-box">
                    <h3><?= date('d/m/Y') ?></h3>
                    <small class="text-muted">Ngày hôm nay</small>
                </div>
            </div>
        </div>
        
        <div class="row">
            <!-- QR Scanner Section -->
            <div class="col-lg-7">
                <div class="scanner-card">
                    <div class="scanner-header">
                        <h3 class="mb-0">
                            <i class="fas fa-qrcode me-2"></i> QUÉT MÃ QR
                        </h3>
                        <p class="mb-0 mt-2">Đưa mã QR của hội viên vào khung quét</p>
                    </div>
                    
                    <!-- QR Scanner -->
                    <div id="reader"></div>
                    
                    <!-- Scanner Controls -->
                    <div class="text-center mb-3">
                        <button id="btn-start-scan" class="btn btn-scan btn-lg">
                            <i class="fas fa-camera me-2"></i> Bắt đầu quét
                        </button>
                        <button id="btn-stop-scan" class="btn btn-danger btn-lg" style="display: none;">
                            <i class="fas fa-stop me-2"></i> Dừng quét
                        </button>
                    </div>
                    
                    <!-- Manual Input -->
                    <div class="text-center">
                        <button class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#manualInput">
                            <i class="fas fa-keyboard me-2"></i> Nhập mã thủ công
                        </button>
                    </div>
                    
                    <div class="collapse mt-3" id="manualInput">
                        <div class="input-group">
                            <input type="text" id="manual-qr" class="form-control" placeholder="Nhập mã QR...">
                            <button class="btn btn-primary" onclick="checkInManual()">
                                <i class="fas fa-check me-2"></i> Check-in
                            </button>
                        </div>
                    </div>
                    
                    <!-- Result Display -->
                    <div id="result" class="result-card"></div>
                </div>
            </div>
            
            <!-- Check-ins List Section -->
            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header bg-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5 class="mb-0 fw-bold">
                                <i class="fas fa-list me-2"></i> Lịch sử điểm danh
                            </h5>
                            <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#dateFilterModal">
                                <i class="fas fa-filter me-1"></i> Lọc
                            </button>
                        </div>
                        <small class="text-muted">
                            Từ <?= date('d/m/Y', strtotime($startDate)) ?> đến <?= date('d/m/Y', strtotime($endDate)) ?>
                        </small>
                    </div>
                    <div class="card-body p-2">
                        <div class="checkin-list">
                            <?php if (empty($recentCheckins)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                <p class="text-muted">Không có dữ liệu điểm danh</p>
                                <small class="text-muted">
                                    Trong khoảng <?= date('d/m', strtotime($startDate)) ?> - <?= date('d/m', strtotime($endDate)) ?>
                                </small>
                            </div>
                            <?php else: ?>
                            <?php foreach ($recentCheckins as $checkin): ?>
                            <div class="checkin-item">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div class="flex-grow-1">
                                        <strong><?= htmlspecialchars($checkin['ho_ten']) ?></strong>
                                        <div class="small text-muted">
                                            <i class="fas fa-phone me-1"></i>
                                            <?= htmlspecialchars($checkin['so_dien_thoai'] ?? 'N/A') ?>
                                        </div>
                                        <div class="mt-1">
                                            <?php if (!empty($checkin['ten_goi'])): ?>
                                            <span class="badge bg-info"><?= htmlspecialchars($checkin['ten_goi']) ?></span>
                                            <?php endif; ?>
                                            <span class="method-badge method-qr">
                                                <i class="fas fa-qrcode"></i> <?= strtoupper($checkin['phuong_thuc'] ?? 'QR') ?>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="text-end">
                                        <span class="date-badge">
                                            <?= date('d/m/Y', strtotime($checkin['ngay'])) ?>
                                        </span>
                                        <div class="small text-muted mt-1">
                                            <i class="fas fa-clock me-1"></i>
                                            <?= date('H:i:s', strtotime($checkin['gio_diem_danh'])) ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            <div class="text-center mt-2">
                                <small class="text-muted">
                                    Hiển thị <?= count($recentCheckins) ?> bản ghi
                                </small>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Date Filter Modal -->
    <div class="modal fade" id="dateFilterModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-filter me-2"></i> Lọc theo ngày</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="GET">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Từ ngày</label>
                            <input type="date" name="start_date" class="form-control" 
                                   value="<?= htmlspecialchars($startDate) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Đến ngày</label>
                            <input type="date" name="end_date" class="form-control" 
                                   value="<?= htmlspecialchars($endDate) ?>" required>
                        </div>
                        <div class="d-grid gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="setToday()">Hôm nay</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="setThisWeek()">Tuần này</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="setThisMonth()">Tháng này</button>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-filter me-2"></i> Áp dụng</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script>
        const CSRF_TOKEN = '<?= $_SESSION['csrf_token'] ?>';
        
        // Date filter shortcuts
        function setToday() {
            const today = new Date().toISOString().split('T')[0];
            document.querySelector('input[name="start_date"]').value = today;
            document.querySelector('input[name="end_date"]').value = today;
        }
        
        function setThisWeek() {
            const today = new Date();
            const firstDay = new Date(today.setDate(today.getDate() - today.getDay() + 1));
            const lastDay = new Date(today.setDate(today.getDate() - today.getDay() + 7));
            document.querySelector('input[name="start_date"]').value = firstDay.toISOString().split('T')[0];
            document.querySelector('input[name="end_date"]').value = lastDay.toISOString().split('T')[0];
        }
        
        function setThisMonth() {
            const today = new Date();
            const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
            const lastDay = new Date(today.getFullYear(), today.getMonth() + 1, 0);
            document.querySelector('input[name="start_date"]').value = firstDay.toISOString().split('T')[0];
            document.querySelector('input[name="end_date"]').value = lastDay.toISOString().split('T')[0];
        }
        
        // Update time every second
        setInterval(() => {
            const now = new Date();
            document.getElementById('current-time').textContent = 
                now.toTimeString().split(' ')[0];
        }, 1000);
        
        let html5QrCode;
        let isScanning = false;
        
        document.getElementById('btn-start-scan').addEventListener('click', startScanning);
        document.getElementById('btn-stop-scan').addEventListener('click', stopScanning);
        
        function startScanning() {
            if (isScanning) return;
            
            html5QrCode = new Html5Qrcode("reader");
            
            html5QrCode.start(
                { facingMode: "environment" },
                { fps: 10, qrbox: { width: 250, height: 250 } },
                (decodedText) => {
                    console.log('QR detected:', decodedText);
                    processQRCode(decodedText);
                    stopScanning();
                },
                (err) => { /* Ignore scan errors */ }
            ).then(() => {
                isScanning = true;
                document.getElementById('btn-start-scan').style.display = 'none';
                document.getElementById('btn-stop-scan').style.display = 'inline-block';
            }).catch(err => {
                console.error('Camera error:', err);
                alert('Không thể mở camera. Vui lòng kiểm tra quyền truy cập camera hoặc dùng "Nhập mã thủ công"');
            });
        }
        
        function stopScanning() {
            if (!isScanning || !html5QrCode) return;
            
            html5QrCode.stop().then(() => {
                isScanning = false;
                document.getElementById('btn-start-scan').style.display = 'inline-block';
                document.getElementById('btn-stop-scan').style.display = 'none';
            }).catch(err => console.error('Stop error:', err));
        }
        
        function checkInManual() {
            const qrCode = document.getElementById('manual-qr').value.trim();
            if (!qrCode) {
                alert('Vui lòng nhập mã QR!');
                return;
            }
            processQRCode(qrCode);
        }
        
        function processQRCode(qrCode) {
            const resultDiv = document.getElementById('result');
            resultDiv.className = 'result-card';
            resultDiv.style.display = 'block';
            resultDiv.innerHTML = `
                <div class="text-center">
                    <i class="fas fa-spinner fa-spin fa-2x text-primary"></i>
                    <p class="mt-2">Đang xử lý...</p>
                </div>
            `;
            
            fetch('', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'qr_code=' + encodeURIComponent(qrCode) + '&csrf_token=' + encodeURIComponent(CSRF_TOKEN)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showSuccess(data);
                    const current = parseInt(document.getElementById('today-checkins').textContent.replace(/,/g, ''));
                    document.getElementById('today-checkins').textContent = (current + 1).toLocaleString('vi-VN');
                    setTimeout(() => location.reload(), 2500);
                } else {
                    showError(data);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showError({ message: 'Lỗi kết nối: ' + error });
            });
        }
        
        function showSuccess(data) {
            const resultDiv = document.getElementById('result');
            resultDiv.className = 'result-card success';
            resultDiv.innerHTML = `
                <div class="text-center">
                    <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                    <h4 class="text-success">✅ CHECK-IN THÀNH CÔNG!</h4>
                    <p class="mb-0">${data.message}</p>
                </div>
                <div class="member-info">
                    <div class="row">
                        <div class="col-md-6">
                            <p class="mb-1"><strong>Họ tên:</strong> ${data.data.member.ho_ten}</p>
                            <p class="mb-1"><strong>Email:</strong> ${data.data.member.email}</p>
                        </div>
                        <div class="col-md-6">
                            <p class="mb-1"><strong>Gói tập:</strong> ${data.data.package.ten_goi}</p>
                            <p class="mb-1"><strong>Thời gian:</strong> ${data.data.time}</p>
                        </div>
                    </div>
                </div>
            `;
            document.getElementById('manual-qr').value = '';
        }
        
        function showError(data) {
            const resultDiv = document.getElementById('result');
            resultDiv.className = 'result-card error';
            resultDiv.innerHTML = `
                <div class="text-center">
                    <i class="fas fa-times-circle fa-3x text-danger mb-3"></i>
                    <h4 class="text-danger">❌ KHÔNG THỂ CHECK-IN!</h4>
                    <p class="mb-0">${data.message}</p>
                </div>
                ${data.data && data.data.member ? `
                    <div class="member-info">
                        <p class="mb-1"><strong>Họ tên:</strong> ${data.data.member.ho_ten}</p>
                        <p class="mb-0"><strong>Email:</strong> ${data.data.member.email}</p>
                    </div>
                ` : ''}
            `;
            setTimeout(() => {
                resultDiv.style.display = 'none';
                document.getElementById('manual-qr').value = '';
            }, 5000);
        }
        
        document.getElementById('manualInput').addEventListener('shown.bs.collapse', () => {
            document.getElementById('manual-qr').focus();
        });
        
        document.getElementById('manual-qr').addEventListener('keypress', (e) => {
            if (e.key === 'Enter') checkInManual();
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>