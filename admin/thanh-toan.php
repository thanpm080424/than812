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

// Xử lý xác nhận thanh toán tiền mặt
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['confirm_cash_payment'])) {
    try {
        $registrationId = $_POST['ma_dang_ky'];
        
        $db->beginTransaction();
        
        // Insert thanh toán
        $sqlPayment = "INSERT INTO thanh_toan (ma_dang_ky, ma_hoi_vien, so_tien, phuong_thuc, trang_thai, ngay_thanh_toan, nguoi_xac_nhan) 
                       VALUES (?, ?, ?, 'tien_mat', 'thanh_cong', NOW(), ?)";
        $db->insert($sqlPayment, [
            $registrationId,
            $_POST['ma_hoi_vien'],
            $_POST['so_tien'],
            $user['id']
        ]);
        
        // Update trạng thái gói tập
        $sqlUpdate = "UPDATE dang_ky_goi SET trang_thai = 'dang_hoat_dong' WHERE ma_dang_ky = ?";
        $db->update($sqlUpdate, [$registrationId]);
        
        $db->commit();
        
        logActivity($user['id'], 'Xác nhận thanh toán tiền mặt', 'Đăng ký #' . $registrationId);
        setFlash('success', 'Xác nhận thanh toán thành công!');
        
    } catch (Exception $e) {
        $db->rollback();
        setFlash('danger', 'Lỗi: ' . $e->getMessage());
    }
    redirect('admin/thanh-toan.php');
}

// Xử lý duyệt chuyển khoản
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['approve_transfer'])) {
    try {
        $paymentId = $_POST['ma_thanh_toan'];
        
        $db->beginTransaction();
        
        // Update trạng thái thanh toán
        $sqlUpdatePayment = "UPDATE thanh_toan 
                            SET trang_thai = 'thanh_cong', 
                                nguoi_xac_nhan = ?,
                                ngay_xac_nhan = NOW()
                            WHERE ma_thanh_toan = ?";
        $db->update($sqlUpdatePayment, [$user['id'], $paymentId]);
        
        // Get registration ID
        $payment = $db->selectOne("SELECT ma_dang_ky FROM thanh_toan WHERE ma_thanh_toan = ?", [$paymentId]);
        
        // Update trạng thái gói tập
        $sqlUpdateReg = "UPDATE dang_ky_goi SET trang_thai = 'dang_hoat_dong' WHERE ma_dang_ky = ?";
        $db->update($sqlUpdateReg, [$payment['ma_dang_ky']]);
        
        $db->commit();
        
        logActivity($user['id'], 'Duyệt thanh toán chuyển khoản', 'Payment #' . $paymentId);
        setFlash('success', 'Duyệt thanh toán thành công!');
        
    } catch (Exception $e) {
        $db->rollback();
        setFlash('danger', 'Lỗi: ' . $e->getMessage());
    }
    redirect('admin/thanh-toan.php');
}

// Xử lý từ chối
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reject_transfer'])) {
    try {
        $paymentId = $_POST['ma_thanh_toan'];
        $reason = sanitize($_POST['reason'] ?? 'Không rõ lý do');
        
        $sql = "UPDATE thanh_toan 
                SET trang_thai = 'that_bai', 
                    ghi_chu = ?,
                    nguoi_xac_nhan = ?,
                    ngay_xac_nhan = NOW()
                WHERE ma_thanh_toan = ?";
        $db->update($sql, [$reason, $user['id'], $paymentId]);
        
        setFlash('warning', 'Đã từ chối thanh toán!');
        
    } catch (Exception $e) {
        setFlash('danger', 'Lỗi: ' . $e->getMessage());
    }
    redirect('admin/thanh-toan.php');
}

// Lấy danh sách chờ thanh toán tiền mặt
// Lấy danh sách chờ thanh toán tiền mặt
$pendingCash = $db->select("
    SELECT 
        dk.*,
        gt.ten_goi,
        gt.gia,
        hv.ma_hoi_vien,
        nd.ho_ten,
        nd.email,
        nd.so_dien_thoai
    FROM dang_ky_goi dk
    INNER JOIN goi_tap gt ON dk.ma_goi = gt.ma_goi
    INNER JOIN hoi_vien hv ON dk.ma_hoi_vien = hv.ma_hoi_vien
    INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung
    WHERE dk.trang_thai = 'cho_thanh_toan'
    AND NOT EXISTS (
        SELECT 1 FROM thanh_toan tt 
        WHERE tt.ma_dang_ky = dk.ma_dang_ky
    )
    ORDER BY dk.ngay_dang_ky DESC
");

// Error handling
if ($pendingCash === false || !is_array($pendingCash)) {
    error_log("Error loading pending cash payments");
    $pendingCash = [];
}

// Lấy danh sách chờ duyệt chuyển khoản
$pendingTransfer = $db->select("
    SELECT 
        tt.*,
        dk.ma_dang_ky,
        gt.ten_goi,
        hv.ma_hoi_vien,
        nd.ho_ten,
        nd.email,
        nd.so_dien_thoai
    FROM thanh_toan tt
    INNER JOIN dang_ky_goi dk ON tt.ma_dang_ky = dk.ma_dang_ky
    INNER JOIN goi_tap gt ON dk.ma_goi = gt.ma_goi
    INNER JOIN hoi_vien hv ON dk.ma_hoi_vien = hv.ma_hoi_vien
    INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung
    WHERE tt.phuong_thuc = 'chuyen_khoan'
    AND tt.trang_thai = 'cho_xac_nhan'
    ORDER BY tt.ngay_thanh_toan DESC
");

// Error handling
if ($pendingTransfer === false || !is_array($pendingTransfer)) {
    error_log("Error loading pending transfer payments");
    $pendingTransfer = [];
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Thanh toán - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; }
        .content-card { background: white; border-radius: 15px; padding: 30px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); margin-bottom: 20px; }
        .payment-item { background: #f8f9fa; border-left: 4px solid #ffc107; padding: 20px; border-radius: 8px; margin-bottom: 15px; }
        .transfer-item { border-left-color: #17a2b8; }
        .proof-img { max-width: 300px; border: 2px solid #dee2e6; border-radius: 8px; cursor: pointer; }
        .proof-img:hover { border-color: #ffc107; }
        .tab-custom { border-bottom: 3px solid #ffc107; }
        .tab-custom .nav-link { color: #6c757d; border: none; border-bottom: 3px solid transparent; }
        .tab-custom .nav-link.active { color: #ffc107; border-bottom-color: #ffc107; font-weight: bold; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="bang-dieu-khien.php">
                <i class="fas fa-dumbbell me-2"></i> MONKEY GYM - Admin Panel
            </a>
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <a class="nav-link" href="bang-dieu-khien.php">Dashboard</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="hoi-vien.php">Hội viên</a>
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
            <h2 class="mb-4"><i class="fas fa-money-bill-wave me-2"></i> Quản lý Thanh toán</h2>

            <ul class="nav nav-tabs tab-custom mb-4">
                <li class="nav-item">
                    <a class="nav-link active" data-bs-toggle="tab" href="#cash">
                        <i class="fas fa-money-bill me-2"></i> Tiền mặt (<?php echo count($pendingCash); ?>)
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" data-bs-toggle="tab" href="#transfer">
                        <i class="fas fa-exchange-alt me-2"></i> Chuyển khoản (<?php echo count($pendingTransfer); ?>)
                    </a>
                </li>
            </ul>

            <div class="tab-content">
                <!-- Tab Tiền mặt -->
                <div class="tab-pane fade show active" id="cash">
                    <h5 class="mb-3">Chờ thanh toán tiền mặt</h5>
                    
                    <?php if (empty($pendingCash)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-check-circle fa-4x text-success mb-3"></i>
                        <p class="text-muted">Không có giao dịch chờ xác nhận</p>
                    </div>
                    <?php else: ?>
                    <?php foreach ($pendingCash as $item): ?>
                    <div class="payment-item">
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <h6 class="mb-2">
                                    <i class="fas fa-user me-2"></i>
                                    <?php echo htmlspecialchars($item['ho_ten']); ?>
                                </h6>
                                <p class="mb-1 small text-muted">
                                    <i class="fas fa-phone me-2"></i><?php echo $item['so_dien_thoai']; ?>
                                    <i class="fas fa-envelope ms-3 me-2"></i><?php echo $item['email']; ?>
                                </p>
                                <p class="mb-0">
                                    <span class="badge bg-warning text-dark"><?php echo htmlspecialchars($item['ten_goi']); ?></span>
                                    <span class="text-muted ms-2">Đăng ký: <?php echo date('d/m/Y', strtotime($item['ngay_dang_ky'])); ?></span>
                                </p>
                            </div>
                            <div class="col-md-3 text-center">
                                <h4 class="text-success mb-0"><?php echo number_format($item['gia']); ?>đ</h4>
                            </div>
                            <div class="col-md-3 text-end">
                                <button class="btn btn-success" data-bs-toggle="modal" 
                                        data-bs-target="#confirmCash<?php echo $item['ma_dang_ky']; ?>">
                                    <i class="fas fa-check me-2"></i> Xác nhận
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Modal xác nhận -->
                    <div class="modal fade" id="confirmCash<?php echo $item['ma_dang_ky']; ?>" tabindex="-1">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header bg-success text-white">
                                    <h5 class="modal-title">Xác nhận thanh toán tiền mặt</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <form method="POST">
                                    <div class="modal-body">
                                        <p><strong>Hội viên:</strong> <?php echo htmlspecialchars($item['ho_ten']); ?></p>
                                        <p><strong>Gói tập:</strong> <?php echo htmlspecialchars($item['ten_goi']); ?></p>
                                        <p><strong>Số tiền:</strong> <span class="text-success"><?php echo number_format($item['gia']); ?>đ</span></p>
                                        <hr>
                                        <p class="text-danger mb-0">
                                            <i class="fas fa-exclamation-triangle me-2"></i>
                                            Xác nhận đã nhận tiền mặt từ hội viên?
                                        </p>
                                        <input type="hidden" name="ma_dang_ky" value="<?php echo $item['ma_dang_ky']; ?>">
                                        <input type="hidden" name="ma_hoi_vien" value="<?php echo $item['ma_hoi_vien']; ?>">
                                        <input type="hidden" name="so_tien" value="<?php echo $item['gia']; ?>">
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                                        <button type="submit" name="confirm_cash_payment" class="btn btn-success">
                                            <i class="fas fa-check me-2"></i> Xác nhận đã nhận tiền
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Tab Chuyển khoản -->
                <div class="tab-pane fade" id="transfer">
                    <h5 class="mb-3">Chờ duyệt chuyển khoản</h5>
                    
                    <?php if (empty($pendingTransfer)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-check-circle fa-4x text-success mb-3"></i>
                        <p class="text-muted">Không có giao dịch chờ duyệt</p>
                    </div>
                    <?php else: ?>
                    <?php foreach ($pendingTransfer as $transfer): ?>
                    <div class="payment-item transfer-item">
                        <div class="row">
                            <div class="col-md-5">
                                <h6 class="mb-2">
                                    <i class="fas fa-user me-2"></i>
                                    <?php echo htmlspecialchars($transfer['ho_ten']); ?>
                                </h6>
                                <p class="mb-1 small">
                                    <i class="fas fa-phone me-2"></i><?php echo $transfer['so_dien_thoai']; ?>
                                </p>
                                <p class="mb-2">
                                    <span class="badge bg-info"><?php echo htmlspecialchars($transfer['ten_goi']); ?></span>
                                </p>
                                <p class="mb-0">
                                    <strong>Số tiền:</strong> <span class="text-success"><?php echo number_format($transfer['so_tien']); ?>đ</span><br>
                                    <strong>Nội dung:</strong> <?php echo htmlspecialchars($transfer['noi_dung_ck'] ?? 'N/A'); ?><br>
                                    <strong>Ngày:</strong> <?php echo date('d/m/Y H:i', strtotime($transfer['ngay_thanh_toan'])); ?>
                                </p>
                            </div>
                            <div class="col-md-4">
                                <?php if (!empty($transfer['anh_xac_nhan'])): ?>
                                <img src="../<?php echo htmlspecialchars($transfer['anh_xac_nhan']); ?>" 
                                     class="proof-img img-fluid" 
                                     onclick="window.open(this.src, '_blank')"
                                     alt="Ảnh xác nhận">
                                <small class="d-block text-muted mt-1">Click để phóng to</small>
                                <?php else: ?>
                                <div class="alert alert-warning mb-0">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    Chưa có ảnh xác nhận
                                </div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-3 text-end">
                                <button class="btn btn-success mb-2 w-100" data-bs-toggle="modal" 
                                        data-bs-target="#approve<?php echo $transfer['ma_thanh_toan']; ?>">
                                    <i class="fas fa-check me-2"></i> Duyệt
                                </button>
                                <button class="btn btn-danger w-100" data-bs-toggle="modal" 
                                        data-bs-target="#reject<?php echo $transfer['ma_thanh_toan']; ?>">
                                    <i class="fas fa-times me-2"></i> Từ chối
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Modal duyệt -->
                    <div class="modal fade" id="approve<?php echo $transfer['ma_thanh_toan']; ?>" tabindex="-1">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header bg-success text-white">
                                    <h5 class="modal-title">Duyệt thanh toán</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <form method="POST">
                                    <div class="modal-body">
                                        <p>Xác nhận đã kiểm tra và duyệt giao dịch này?</p>
                                        <input type="hidden" name="ma_thanh_toan" value="<?php echo $transfer['ma_thanh_toan']; ?>">
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                                        <button type="submit" name="approve_transfer" class="btn btn-success">Duyệt</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Modal từ chối -->
                    <div class="modal fade" id="reject<?php echo $transfer['ma_thanh_toan']; ?>" tabindex="-1">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header bg-danger text-white">
                                    <h5 class="modal-title">Từ chối thanh toán</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <form method="POST">
                                    <div class="modal-body">
                                        <div class="mb-3">
                                            <label class="form-label">Lý do từ chối</label>
                                            <textarea name="reason" class="form-control" rows="3" required></textarea>
                                        </div>
                                        <input type="hidden" name="ma_thanh_toan" value="<?php echo $transfer['ma_thanh_toan']; ?>">
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                                        <button type="submit" name="reject_transfer" class="btn btn-danger">Từ chối</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
