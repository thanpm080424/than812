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

// Xử lý tìm kiếm
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? 'all';

// Query danh sách hội viên
$sql = "SELECT 
    hv.ma_hoi_vien,
    nd.ho_ten,
    nd.email,
    nd.so_dien_thoai,
    hv.gioi_tinh,
    hv.ma_qr,
    MAX(dk.ngay_ket_thuc) as ngay_het_han,
    CASE 
        WHEN MAX(dk.ngay_ket_thuc) < CURDATE() THEN 'het_han'
        WHEN MAX(dk.ngay_ket_thuc) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 'sap_het_han'
        ELSE 'hoat_dong'
    END as trang_thai
FROM hoi_vien hv
INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung
LEFT JOIN dang_ky_goi dk ON hv.ma_hoi_vien = dk.ma_hoi_vien
WHERE 1=1";

$params = [];

if (!empty($search)) {
    $sql .= " AND (nd.ho_ten LIKE :search OR nd.email LIKE :search OR nd.so_dien_thoai LIKE :search)";
    $params[':search'] = "%$search%";
}

$sql .= " GROUP BY hv.ma_hoi_vien, nd.ho_ten, nd.email, nd.so_dien_thoai, hv.gioi_tinh, hv.ma_qr";

if ($status != 'all') {
    $sql .= " HAVING trang_thai = :status";
    $params[':status'] = $status;
}

$sql .= " ORDER BY nd.ho_ten ASC";

$members = $db->select($sql, $params);

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Hội viên - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f5f5f5; }
        .sidebar {
            background: #2d3748;
            min-height: 100vh;
            color: white;
            position: fixed;
            width: 250px;
        }
        .sidebar .nav-link {
            color: rgba(255,255,255,0.8);
            padding: 12px 20px;
            border-radius: 8px;
            margin: 5px 0;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background: #ffc107;
            color: #2d3748;
        }
        .main-content {
            margin-left: 250px;
            padding: 30px;
        }
        .member-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            transition: all 0.3s;
        }
        .member-card:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            transform: translateY(-2px);
        }
        .badge-status {
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 12px;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="p-4 text-center border-bottom">
            <h4>🐒 MONKEY GYM</h4>
            <small>Admin Panel</small>
        </div>
        
        <div class="p-3">
            <div class="mb-3 text-center">
                <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($user['ho_ten']); ?>&background=ffc107&color=2d3748&size=80" 
                     class="rounded-circle mb-2" alt="Avatar">
                <div><strong><?php echo htmlspecialchars($user['ho_ten']); ?></strong></div>
                <small class="text-muted">Admin</small>
            </div>
            
            <nav class="nav flex-column">
                <a class="nav-link" href="bang-dieu-khien.php">
                    <i class="fas fa-home me-2"></i> Dashboard
                </a>
                <a class="nav-link active" href="hoi-vien.php">
                    <i class="fas fa-users me-2"></i> Hội viên
                </a>
                <a class="nav-link" href="goi-tap.php">
                    <i class="fas fa-box me-2"></i> Gói tập
                </a>
                <a class="nav-link" href="huan-luyen-vien.php">
                    <i class="fas fa-dumbbell me-2"></i> HLV
                </a>
                <a class="nav-link" href="nhan-vien.php">
                    <i class="fas fa-user-tie me-2"></i> Nhân viên
                </a>
                <a class="nav-link" href="bao-cao.php">
                    <i class="fas fa-chart-bar me-2"></i> Báo cáo
                </a>
                <hr>
                <a class="nav-link" href="../public/logout.php">
                    <i class="fas fa-sign-out-alt me-2"></i> Đăng xuất
                </a>
            </nav>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <?php if ($flash): ?>
        <div class="alert alert-<?php echo $flash['type']; ?> alert-dismissible fade show">
            <?php echo $flash['message']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-users me-2"></i> Quản lý Hội viên</h2>
            <a href="them-hoi-vien.php" class="btn btn-primary">
                <i class="fas fa-plus me-2"></i> Thêm hội viên mới
            </a>
        </div>
        
        <!-- Filter & Search -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-6">
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                            <input type="text" class="form-control" name="search" 
                                   placeholder="Tìm theo tên, email, SĐT..." 
                                   value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <select name="status" class="form-select">
                            <option value="all" <?php echo $status == 'all' ? 'selected' : ''; ?>>Tất cả trạng thái</option>
                            <option value="hoat_dong" <?php echo $status == 'hoat_dong' ? 'selected' : ''; ?>>Đang hoạt động</option>
                            <option value="sap_het_han" <?php echo $status == 'sap_het_han' ? 'selected' : ''; ?>>Sắp hết hạn</option>
                            <option value="het_han" <?php echo $status == 'het_han' ? 'selected' : ''; ?>>Hết hạn</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-filter me-2"></i> Lọc
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Member List -->
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Họ tên</th>
                                <th>Email</th>
                                <th>Số điện thoại</th>
                                <th>Giới tính</th>
                                <th>Ngày hết hạn</th>
                                <th>Trạng thái</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($members)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5">
                                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                    <p class="text-muted">Chưa có hội viên nào</p>
                                    <a href="them-hoi-vien.php" class="btn btn-primary">
                                        <i class="fas fa-plus me-2"></i> Thêm hội viên đầu tiên
                                    </a>
                                </td>
                            </tr>
                            <?php else: ?>
                            <?php foreach ($members as $member): ?>
                            <tr>
                                <td><strong>#<?php echo $member['ma_hoi_vien']; ?></strong></td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($member['ho_ten']); ?>&size=40" 
                                             class="rounded-circle me-2" alt="">
                                        <strong><?php echo htmlspecialchars($member['ho_ten']); ?></strong>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($member['email']); ?></td>
                                <td><?php echo htmlspecialchars($member['so_dien_thoai']); ?></td>
                                <td>
                                    <?php if ($member['gioi_tinh'] == 'nam'): ?>
                                        <i class="fas fa-mars text-primary"></i> Nam
                                    <?php else: ?>
                                        <i class="fas fa-venus text-danger"></i> Nữ
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($member['ngay_het_han']): ?>
                                        <?php echo formatDate($member['ngay_het_han']); ?>
                                    <?php else: ?>
                                        <span class="text-muted">Chưa đăng ký</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $statusClass = [
                                        'hoat_dong' => 'success',
                                        'sap_het_han' => 'warning',
                                        'het_han' => 'danger'
                                    ];
                                    $statusText = [
                                        'hoat_dong' => 'Hoạt động',
                                        'sap_het_han' => 'Sắp hết hạn',
                                        'het_han' => 'Hết hạn'
                                    ];
                                    ?>
                                    <span class="badge bg-<?php echo $statusClass[$member['trang_thai']]; ?>">
                                        <?php echo $statusText[$member['trang_thai']]; ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="btn-group btn-group-sm">
                                        <a href="member-view.php?id=<?php echo $member['ma_hoi_vien']; ?>" 
                                           class="btn btn-info" title="Xem chi tiết">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="member-edit.php?id=<?php echo $member['ma_hoi_vien']; ?>" 
                                           class="btn btn-warning" title="Sửa">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="member-qr.php?id=<?php echo $member['ma_hoi_vien']; ?>" 
                                           class="btn btn-success" title="QR Code">
                                            <i class="fas fa-qrcode"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
        <!-- Stats -->
        <div class="row mt-4">
            <div class="col-md-12">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                    Tổng số: <strong><?php echo count($members); ?></strong> hội viên
                </div>
            </div>
        </div>
    </div>
    
    <!-- Credentials Modal -->
    <?php if (isset($_SESSION['new_member_credentials'])): 
        $creds = $_SESSION['new_member_credentials'];
    ?>
    <div class="modal fade" id="credentialsModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-user-check me-2"></i>Thông tin Đăng nhập
                    </h5>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Quan trọng:</strong> Vui lòng ghi nhớ hoặc in thông tin này. Thông tin chỉ hiển thị một lần.
                    </div>
                    
                    <div class="card bg-light">
                        <div class="card-body">
                            <h6 class="text-muted mb-3">Hội viên: <?php echo htmlspecialchars($creds['ho_ten']); ?></h6>
                            
                            <div class="mb-3">
                                <label class="form-label fw-bold">Email:</label>
                                <div class="input-group">
                                    <input type="text" class="form-control" id="credEmail" 
                                           value="<?php echo htmlspecialchars($creds['email']); ?>" readonly>
                                    <button class="btn btn-outline-secondary" type="button" onclick="copyToClipboard('credEmail')">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label fw-bold">Tên đăng nhập:</label>
                                <div class="input-group">
                                    <input type="text" class="form-control" id="credUsername" 
                                           value="<?php echo htmlspecialchars($creds['username']); ?>" readonly>
                                    <button class="btn btn-outline-secondary" type="button" onclick="copyToClipboard('credUsername')">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label fw-bold">Mật khẩu:</label>
                                <div class="input-group">
                                    <input type="text" class="form-control" id="credPassword" 
                                           value="<?php echo htmlspecialchars($creds['password']); ?>" readonly>
                                    <button class="btn btn-outline-secondary" type="button" onclick="copyToClipboard('credPassword')">
                                        <i class="fas fa-copy"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <div class="alert alert-info mb-0">
                                <small>
                                    <i class="fas fa-info-circle me-1"></i>
                                    Hội viên có thể đổi mật khẩu sau khi đăng nhập lần đầu.
                                </small>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" onclick="printCredentials()">
                        <i class="fas fa-print me-2"></i>In thông tin
                    </button>
                    <button type="button" class="btn btn-success" onclick="copyAllCredentials()">
                        <i class="fas fa-copy me-2"></i>Copy tất cả
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-check me-2"></i>Đã lưu
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
    // Show modal on page load if credentials exist
    document.addEventListener('DOMContentLoaded', function() {
        const modal = document.getElementById('credentialsModal');
        if (modal) {
            new bootstrap.Modal(modal).show();
        }
    });
    
    // Copy single field to clipboard
    function copyToClipboard(elementId) {
        const input = document.getElementById(elementId);
        input.select();
        document.execCommand('copy');
        
        // Visual feedback
        const button = event.currentTarget;
        const originalHTML = button.innerHTML;
        button.innerHTML = '<i class="fas fa-check"></i>';
        setTimeout(() => button.innerHTML = originalHTML, 1500);
    }
    
    // Copy all credentials to clipboard
    function copyAllCredentials() {
        const email = document.getElementById('credEmail').value;
        const username = document.getElementById('credUsername').value;
        const password = document.getElementById('credPassword').value;
        
        const text = `THÔNG TIN ĐĂNG NHẬP MONKEY GYM\n\nEmail: ${email}\nTên đăng nhập: ${username}\nMật khẩu: ${password}\n\nVui lòng đổi mật khẩu sau khi đăng nhập lần đầu.`;
        
        navigator.clipboard.writeText(text).then(() => {
            alert('Đã copy thông tin đăng nhập!');
        });
    }
    
    // Print credentials
    function printCredentials() {
        const email = document.getElementById('credEmail').value;
        const username = document.getElementById('credUsername').value;
        const password = document.getElementById('credPassword').value;
        const name = '<?php echo htmlspecialchars($creds['ho_ten']); ?>';
        
        const printWindow = window.open('', '', 'height=600,width=800');
        printWindow.document.write('<html><head><title>Thông tin Đăng nhập</title>');
        printWindow.document.write('<style>body{font-family:Arial;padding:20px;}h2{color:#28a745;}.info{margin:20px 0;}.label{font-weight:bold;margin-top:10px;}.warning{background:#fff3cd;padding:10px;border-left:4px solid #ffc107;margin:20px 0;}</style>');
        printWindow.document.write('</head><body>');
        printWindow.document.write('<h2>MONKEY GYM - Thông tin Đăng nhập</h2>');
        printWindow.document.write('<div class="info">');
        printWindow.document.write('<p><span class="label">Hội viên:</span> ' + name + '</p>');
        printWindow.document.write('<p><span class="label">Email:</span> ' + email + '</p>');
        printWindow.document.write('<p><span class="label">Tên đăng nhập:</span> ' + username + '</p>');
        printWindow.document.write('<p><span class="label">Mật khẩu:</span> ' + password + '</p>');
        printWindow.document.write('</div>');
        printWindow.document.write('<div class="warning"><strong>Lưu ý:</strong> Vui lòng đổi mật khẩu sau khi đăng nhập lần đầu tiên.</div>');
        printWindow.document.write('<p style="color:#666;font-size:12px;">Ngày in: ' + new Date().toLocaleString('vi-VN') + '</p>');
        printWindow.document.write('</body></html>');
        printWindow.document.close();
        printWindow.print();
    }
    </script>
    
    <?php 
    // Clear credentials from session after displaying
    unset($_SESSION['new_member_credentials']); 
    endif; 
    ?>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
