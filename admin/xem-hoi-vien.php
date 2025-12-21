<?php
/**
 * Member Detail Page - WITH STANDARDIZED SIDEBAR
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

$memberId = $_GET['id'] ?? 0;

// Get member info
$member = $db->selectOne("
    SELECT 
        hv.*,
        nd.ho_ten,
        nd.email,
        nd.so_dien_thoai,
        nd.ngay_tao
    FROM hoi_vien hv
    INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung
    WHERE hv.ma_hoi_vien = ? AND hv.deleted_at IS NULL
", [$memberId]);

if (!$member) {
    setFlash('danger', 'Không tìm thấy hội viên!');
    redirect('admin/hoi-vien.php');
}

// Get package history
$packages = $db->select("
    SELECT 
        dk.*,
        gt.ten_goi,
        gt.gia,
        nd.ho_ten as nguoi_dang_ky
    FROM dang_ky_goi dk
    INNER JOIN goi_tap gt ON dk.ma_goi = gt.ma_goi
    LEFT JOIN nguoi_dung nd ON dk.nguoi_dang_ky = nd.ma_nguoi_dung
    WHERE dk.ma_hoi_vien = ?
    ORDER BY dk.ngay_bat_dau DESC
", [$memberId]);

// Get payment history
$payments = $db->select("
    SELECT * FROM thanh_toan
    WHERE ma_dang_ky IN (SELECT ma_dang_ky FROM dang_ky_goi WHERE ma_hoi_vien = ?)
    ORDER BY ngay_thanh_toan DESC
    LIMIT 10
", [$memberId]);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chi tiết Hội viên - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f5f7fa; }
        .profile-header { 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); 
            color: white; 
            padding: 40px; 
            border-radius: 15px; 
            margin-bottom: 30px; 
        }
        .profile-avatar { 
            width: 120px; 
            height: 120px; 
            border: 5px solid white; 
        }
        .info-card { 
            background: white; 
            border-radius: 10px; 
            padding: 20px; 
            margin-bottom: 20px; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.1); 
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/admin-sidebar.php'; ?>
    
    <div class="main-content">
        <div class="mb-3">
            <a href="hoi-vien.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-2"></i> Quay lại
            </a>
        </div>
        
        <!-- Profile Header -->
        <div class="profile-header">
            <div class="row align-items-center">
                <div class="col-auto">
                    <img src="https://ui-avatars.com/api/?name=<?= urlencode($member['ho_ten']) ?>&size=120&background=ffc107&color=2d3748" 
                         class="rounded-circle profile-avatar" alt="">
                </div>
                <div class="col">
                    <h2 class="mb-1"><?= htmlspecialchars($member['ho_ten']) ?></h2>
                    <p class="mb-0">
                        <i class="fas fa-id-card me-2"></i> Mã HV: #<?= $member['ma_hoi_vien'] ?>
                    </p>
                    <p class="mb-0">
                        <i class="fas fa-calendar me-2"></i> Ngày tham gia: <?= formatDate($member['ngay_tao']) ?>
                    </p>
                </div>
                <div class="col-auto">
                    <a href="member-edit.php?id=<?= $member['ma_hoi_vien'] ?>" class="btn btn-warning btn-lg">
                        <i class="fas fa-edit me-2"></i> Chỉnh sửa
                    </a>
                </div>
            </div>
        </div>
        
        <div class="row">
            <!-- Personal Info -->
            <div class="col-md-6">
                <div class="info-card">
                    <h5 class="mb-3"><i class="fas fa-user me-2"></i> Thông tin cá nhân</h5>
                    <table class="table table-borderless">
                        <tr>
                            <th width="150">Email:</th>
                            <td><?= htmlspecialchars($member['email']) ?></td>
                        </tr>
                        <tr>
                            <th>Số điện thoại:</th>
                            <td><?= htmlspecialchars($member['so_dien_thoai']) ?></td>
                        </tr>
                        <tr>
                            <th>Giới tính:</th>
                            <td>
                                <?php if ($member['gioi_tinh'] == 'nam'): ?>
                                    <i class="fas fa-mars text-primary"></i> Nam
                                <?php else: ?>
                                    <i class="fas fa-venus text-danger"></i> Nữ
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th>Ngày sinh:</th>
                            <td><?= $member['ngay_sinh'] ? formatDate($member['ngay_sinh']) : 'Chưa cập nhật' ?></td>
                        </tr>
                        <tr>
                            <th>Địa chỉ:</th>
                            <td><?= htmlspecialchars($member['dia_chi']) ?: 'Chưa cập nhật' ?></td>
                        </tr>
                    </table>
                </div>
                
                <!-- QR Code -->
                <div class="info-card text-center">
                    <h5 class="mb-3"><i class="fas fa-qrcode me-2"></i> Mã QR điểm danh</h5>
                    <div class="qr-code bg-light p-4 rounded">
                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=<?= urlencode($member['ma_qr']) ?>" 
                             alt="QR Code" class="img-fluid">
                    </div>
                    <small class="text-muted mt-2 d-block"><?= htmlspecialchars($member['ma_qr']) ?></small>
                    <button class="btn btn-sm btn-primary mt-2" onclick="window.print()">
                        <i class="fas fa-print me-1"></i> In QR Code
                    </button>
                </div>
            </div>
            
            <!-- Package & Payment Info -->
            <div class="col-md-6">
                <!-- Package History -->
                <div class="info-card">
                    <h5 class="mb-3"><i class="fas fa-box me-2"></i> Lịch sử gói tập</h5>
                    <?php if (empty($packages)): ?>
                    <p class="text-muted">Chưa đăng ký gói tập nào</p>
                    <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($packages as $pkg): ?>
                        <div class="list-group-item px-0">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <strong><?= htmlspecialchars($pkg['ten_goi']) ?></strong>
                                <?php
                                $statusClass = [
                                    'dang_hoat_dong' => 'success',
                                    'cho_thanh_toan' => 'warning',
                                    'da_huy' => 'danger',
                                    'het_han' => 'secondary'
                                ];
                                $statusText = [
                                    'dang_hoat_dong' => 'Đang hoạt động',
                                    'cho_thanh_toan' => 'Chờ thanh toán',
                                    'da_huy' => 'Đã hủy',
                                    'het_han' => 'Hết hạn'
                                ];
                                ?>
                                <span class="badge bg-<?= $statusClass[$pkg['trang_thai']] ?>">
                                    <?= $statusText[$pkg['trang_thai']] ?>
                                </span>
                            </div>
                            <div class="small text-muted">
                                <i class="fas fa-calendar me-1"></i>
                                <?= formatDate($pkg['ngay_bat_dau']) ?> - <?= formatDate($pkg['ngay_ket_thuc']) ?>
                            </div>
                            <div class="small text-muted">
                                <i class="fas fa-dollar-sign me-1"></i>
                                <?= formatCurrency($pkg['gia_thanh_toan']) ?>
                            </div>
                            <?php if ($pkg['nguoi_dang_ky']): ?>
                            <div class="small text-muted">
                                <i class="fas fa-user me-1"></i>
                                Đăng ký bởi: <?= htmlspecialchars($pkg['nguoi_dang_ky']) ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Payment History -->
                <div class="info-card">
                    <h5 class="mb-3"><i class="fas fa-money-bill me-2"></i> Lịch sử thanh toán</h5>
                    <?php if (empty($payments)): ?>
                    <p class="text-muted">Chưa có giao dịch nào</p>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Ngày</th>
                                    <th>Số tiền</th>
                                    <th>Phương thức</th>
                                    <th>Trạng thái</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($payments as $payment): ?>
                                <tr>
                                    <td><?= formatDate($payment['ngay_thanh_toan']) ?></td>
                                    <td><strong><?= formatCurrency($payment['so_tien']) ?></strong></td>
                                    <td><?= ucfirst($payment['phuong_thuc']) ?></td>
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
        
        <!-- Actions -->
        <div class="card mt-4">
            <div class="card-body">
                <h5 class="mb-3">Thao tác</h5>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="member-edit.php?id=<?= $member['ma_hoi_vien'] ?>" class="btn btn-warning">
                        <i class="fas fa-edit me-2"></i> Chỉnh sửa thông tin
                    </a>
                    <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#renewModal">
                        <i class="fas fa-sync me-2"></i> Gia hạn gói tập
                    </button>
                    <a href="diem-danh.php?member=<?= $member['ma_hoi_vien'] ?>" class="btn btn-primary">
                        <i class="fas fa-qrcode me-2"></i> Điểm danh
                    </a>
                    <button class="btn btn-danger" onclick="if(confirm('Bạn có chắc muốn xóa?')) location.href='member-delete.php?id=<?= $member['ma_hoi_vien'] ?>'">
                        <i class="fas fa-trash me-2"></i> Xóa hội viên
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
