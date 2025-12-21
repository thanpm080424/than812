<?php
/**
 * Payment Management Page - WITH STANDARDIZED SIDEBAR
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

// Handle payment processing
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    // CSRF Protection
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid CSRF token');
        redirect('admin/thanh-toan.php');
    }
    
    if ($_POST['action'] === 'process_payment') {
        try {
            $db->beginTransaction();
            
            $maDangKy = (int)$_POST['ma_dang_ky'];
            $soTien = (float)$_POST['so_tien'];
            $phuongThuc = sanitize($_POST['phuong_thuc']);
            
            // Insert payment record
            $paymentId = $db->insert("
                INSERT INTO thanh_toan 
                (ma_dang_ky, so_tien, phuong_thuc, trang_thai, nguoi_thu, ngay_thanh_toan, ghi_chu)
                VALUES (?, ?, ?, 'thanh_cong', ?, NOW(), ?)
            ", [
                $maDangKy,
                $soTien,
                $phuongThuc,
                $user['id'],
                sanitize($_POST['ghi_chu'] ?? '')
            ]);
            
            // Update registration status
            $db->update("
                UPDATE dang_ky_goi 
                SET trang_thai = 'dang_hoat_dong'
                WHERE ma_dang_ky = ?
            ", [$maDangKy]);
            
            $db->commit();
            
            logActivity($user['id'], 'PROCESS_PAYMENT', 
                "Xử lý thanh toán: {$soTien}đ cho đăng ký ID: {$maDangKy}");
            
            setFlash('success', 'Thanh toán thành công!');
            redirect('admin/thanh-toan.php');
            
        } catch (Exception $e) {
            $db->rollback();
            setFlash('danger', 'Lỗi: ' . $e->getMessage());
            redirect('admin/thanh-toan.php');
        }
    }
}

// Get pending payments
$pendingPayments = $db->select("
    SELECT 
        dk.*,
        nd.ho_ten,
        gt.ten_goi,
        gt.gia
    FROM dang_ky_goi dk
    INNER JOIN hoi_vien hv ON dk.ma_hoi_vien = hv.ma_hoi_vien
    INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung
    INNER JOIN goi_tap gt ON dk.ma_goi = gt.ma_goi
    WHERE dk.trang_thai = 'cho_thanh_toan'
    ORDER BY dk.ngay_bat_dau DESC
");

// Get recent payments
$recentPayments = $db->select("
    SELECT 
        tt.*,
        nd.ho_ten,
        gt.ten_goi,
        nd2.ho_ten as nguoi_thu_ten
    FROM thanh_toan tt
    INNER JOIN dang_ky_goi dk ON tt.ma_dang_ky = dk.ma_dang_ky
    INNER JOIN hoi_vien hv ON dk.ma_hoi_vien = hv.ma_hoi_vien
    INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung
    INNER JOIN goi_tap gt ON dk.ma_goi = gt.ma_goi
    LEFT JOIN nguoi_dung nd2 ON tt.nguoi_thu = nd2.ma_nguoi_dung
    ORDER BY tt.ngay_thanh_toan DESC
    LIMIT 20
");

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thanh toán - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f5f7fa; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/admin-sidebar.php'; ?>
    
    <div class="main-content">
        <h2 class="mb-4 fw-bold">
            <i class="fas fa-money-bill-wave me-2 text-success"></i> Quản lý Thanh toán
        </h2>
        
        <?php if ($flash): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show">
            <?= $flash['message'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>
        
        <!-- Pending Payments -->
        <div class="card mb-4">
            <div class="card-header bg-warning-subtle">
                <h5 class="mb-0 fw-bold text-warning">
                    <i class="fas fa-clock me-2"></i> Chờ thanh toán
                    <span class="badge bg-warning"><?= count($pendingPayments) ?></span>
                </h5>
            </div>
            <div class="card-body p-0">
                <?php if (empty($pendingPayments)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                    <p class="text-muted">Không có khoản thanh toán nào đang chờ</p>
                </div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th>Hội viên</th>
                                <th>Gói tập</th>
                                <th>Số tiền</th>
                                <th>Ngày bắt đầu</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingPayments as $payment): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <img src="https://ui-avatars.com/api/?name=<?= urlencode($payment['ho_ten']) ?>&size=32" 
                                             class="rounded-circle me-2">
                                        <strong><?= htmlspecialchars($payment['ho_ten']) ?></strong>
                                    </div>
                                </td>
                                <td><?= htmlspecialchars($payment['ten_goi']) ?></td>
                                <td>
                                    <span class="fw-bold text-success">
                                        <?= formatCurrency($payment['gia_thanh_toan']) ?>
                                    </span>
                                </td>
                                <td><?= formatDate($payment['ngay_bat_dau']) ?></td>
                                <td>
                                    <button class="btn btn-sm btn-success" 
                                            onclick="processPayment(<?= $payment['ma_dang_ky'] ?>, <?= $payment['gia_thanh_toan'] ?>, '<?= htmlspecialchars($payment['ho_ten'], ENT_QUOTES) ?>')">
                                        <i class="fas fa-check me-1"></i> Thanh toán
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Recent Payments -->
        <div class="card">
            <div class="card-header bg-white">
                <h5 class="mb-0 fw-bold">
                    <i class="fas fa-history me-2"></i> Lịch sử thanh toán
                </h5>
            </div>
            <div class="card-body p-0">
                <?php if (empty($recentPayments)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                    <p class="text-muted">Chưa có giao dịch nào</p>
                </div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th>Ngày thanh toán</th>
                                <th>Hội viên</th>
                                <th>Gói tập</th>
                                <th>Số tiền</th>
                                <th>Phương thức</th>
                                <th>Người thu</th>
                                <th>Trạng thái</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentPayments as $payment): ?>
                            <tr>
                                <td><?= formatDateTime($payment['ngay_thanh_toan']) ?></td>
                                <td><?= htmlspecialchars($payment['ho_ten']) ?></td>
                                <td><?= htmlspecialchars($payment['ten_goi']) ?></td>
                                <td>
                                    <strong class="text-success">
                                        <?= formatCurrency($payment['so_tien']) ?>
                                    </strong>
                                </td>
                                <td>
                                    <?php
                                    $methodIcons = [
                                        'tien_mat' => 'fa-money-bill',
                                        'chuyen_khoan' => 'fa-exchange-alt',
                                        'the' => 'fa-credit-card'
                                    ];
                                    $icon = $methodIcons[$payment['phuong_thuc']] ?? 'fa-money-bill';
                                    ?>
                                    <i class="fas <?= $icon ?> me-1"></i>
                                    <?= ucfirst(str_replace('_', ' ', $payment['phuong_thuc'])) ?>
                                </td>
                                <td><?= htmlspecialchars($payment['nguoi_thu_ten'] ?? 'N/A') ?></td>
                                <td>
                                    <span class="badge bg-<?= $payment['trang_thai'] == 'thanh_cong' ? 'success' : 'warning' ?>">
                                        <?= $payment['trang_thai'] == 'thanh_cong' ? 'Thành công' : 'Chờ xử lý' ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Payment Modal -->
    <div class="modal fade" id="paymentModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Xác nhận thanh toán</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="process_payment">
                    <input type="hidden" name="ma_dang_ky" id="payment_ma_dang_ky">
                    <input type="hidden" name="so_tien" id="payment_so_tien">
                    
                    <div class="modal-body">
                        <div class="alert alert-info">
                            <strong>Hội viên:</strong> <span id="payment_ho_ten"></span><br>
                            <strong>Số tiền:</strong> <span id="payment_amount_display"></span>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Phương thức thanh toán</label>
                            <select name="phuong_thuc" class="form-select" required>
                                <option value="tien_mat">Tiền mặt</option>
                                <option value="chuyen_khoan">Chuyển khoản</option>
                                <option value="the">Thẻ</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Ghi chú</label>
                            <textarea name="ghi_chu" class="form-control" rows="3"></textarea>
                        </div>
                    </div>
                    
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-check me-2"></i> Xác nhận thanh toán
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function processPayment(maDangKy, soTien, hoTen) {
            document.getElementById('payment_ma_dang_ky').value = maDangKy;
            document.getElementById('payment_so_tien').value = soTien;
            document.getElementById('payment_ho_ten').textContent = hoTen;
            document.getElementById('payment_amount_display').textContent = soTien.toLocaleString('vi-VN') + 'đ';
            
            new bootstrap.Modal(document.getElementById('paymentModal')).show();
        }
    </script>
</body>
</html>
