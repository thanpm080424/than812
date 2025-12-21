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
$status = $_GET['status'] ?? 'all';  // Query danh sách theo trạng thái

// Xử lý phân trang
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 12;
$offset = ($page - 1) * $limit;

// Build query
$sql = "
SELECT 
    hv.ma_hoi_vien,
    nd.ho_ten,
    nd.email,
    nd.so_dien_thoai,
    hv.gioi_tinh,
    MAX(dk.ngay_ket_thuc) as ngay_het_han,
    CASE 
        WHEN MAX(dk.ngay_ket_thuc) IS NULL THEN 'het_han'
        WHEN MAX(dk.ngay_ket_thuc) < CURDATE() THEN 'het_han'
        WHEN DATEDIFF(MAX(dk.ngay_ket_thuc), CURDATE()) <= 7 THEN 'sap_het_han'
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

$sql .= " GROUP BY hv.ma_hoi_vien, nd.ho_ten, nd.email, nd.so_dien_thoai, hv.gioi_tinh";

if ($status == 'hoat_dong') {
    $sql .= " HAVING trang_thai = 'hoat_dong'";
} elseif ($status == 'sap_het_han') {
    $sql .= " HAVING trang_thai = 'sap_het_han'";
} elseif ($status == 'het_han') {
    $sql .= " HAVING trang_thai = 'het_han'";
}

// Đếm tổng
$countSql = "SELECT COUNT(*) as total FROM ($sql) as temp";
$countRow = $db->selectOne($countSql, $params);
$totalMembers = $countRow['total'] ?? 0;
$totalPages = ceil($totalMembers / $limit);

// Thêm limit
$sql .= " ORDER BY nd.ho_ten ASC LIMIT $limit OFFSET $offset";
$members = $db->select($sql, $params);

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Quản lý Hội viên - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f5f7fa; font-family: 'Segoe UI', sans-serif; }
        .sidebar { background: #2d3748; min-height: 100vh; color: white; position: fixed; width: 250px; z-index: 1000; box-shadow: 2px 0 5px rgba(0,0,0,0.1); }
        .sidebar .nav-link { color: rgba(255,255,255,0.8); padding: 12px 20px; margin: 5px 10px; border-radius: 8px; transition: all 0.3s; }
        .sidebar .nav-link:hover, .sidebar .nav-link.active { background: #ffc107; color: #2d3748; font-weight: bold; transform: translateX(5px); }
        .main-content { margin-left: 250px; padding: 30px; }
        .member-card { border-radius: 12px; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.03); margin-bottom: 20px; }
        .status-dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; margin-right: 6px; }
        .status-active { background: #28a745; }
        .status-warning { background: #ffc107; }
        .status-expired { background: #dc3545; }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="p-4 text-center border-bottom">
            <h4>🐒 MONKEY GYM</h4>
            <small class="text-white-50">Admin Panel</small>
        </div>
        <div class="p-3">
            <div class="mb-4 text-center">
                <img src="https://ui-avatars.com/api/?name=<?= urlencode($user['ho_ten']) ?>&background=ffc107&color=2d3748" class="rounded-circle mb-2 shadow" width="70">
                <div class="fw-bold"><?php echo htmlspecialchars($user['ho_ten']); ?></div>
                <small class="text-white-50 text-uppercase"><?= htmlspecialchars($user['vai_tro']) ?></small>
            </div>
            <nav class="nav flex-column">
                <a class="nav-link" href="bang-dieu-khien.php"><i class="fas fa-home me-2"></i> Tổng quan</a>
                <a class="nav-link active" href="hoi-vien.php"><i class="fas fa-users me-2"></i> Hội viên</a>
                <a class="nav-link" href="goi-tap.php"><i class="fas fa-box me-2"></i> Gói tập</a>
                <a class="nav-link" href="diem-danh.php"><i class="fas fa-qrcode"></i> Điểm danh</a>
                <a class="nav-link" href="thanh-toan.php"><i class="fas fa-money-bill-wave"></i> Thanh toán</a>
                <a class="nav-link" href="huan-luyen-vien.php"><i class="fas fa-dumbbell"></i> HLV</a>
                <?php if ($user['vai_tro'] === 'quan_tri'): ?>
                    <a class="nav-link" href="nhan-vien.php"><i class="fas fa-user-tie"></i> Nhân viên</a>
                    <a class="nav-link" href="bao-cao.php"><i class="fas fa-chart-line"></i> Báo cáo</a>
                <?php endif; ?>
                <hr>
                <a class="nav-link" href="../public/logout.php"><i class="fas fa-sign-out-alt me-2"></i> Đăng xuất</a>
            </nav>
        </div>
    </div>

    <div class="main-content">
        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show">
                <?= $flash['message'] ?>
                <button class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="mb-0 fw-bold text-dark">Quản Lý Hội Viên</h2>
            <a href="them-hoi-vien.php" class="btn btn-warning fw-bold text-dark shadow-sm">
                <i class="fas fa-plus me-2"></i> Thêm hội viên mới
            </a>
        </div>

        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-6">
                        <label class="form-label text-muted small fw-bold">TÌM KIẾM</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" class="form-control border-start-0" name="search" placeholder="Họ tên, email, số điện thoại..." value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label text-muted small fw-bold">TRẠNG THÁI</label>
                        <select name="status" class="form-select">
                            <option value="all" <?php echo $status == 'all' ? 'selected' : ''; ?>>Tất cả trạng thái</option>
                            <option value="hoat_dong" <?php echo $status == 'hoat_dong' ? 'selected' : ''; ?>>Đang hoạt động</option>
                            <option value="sap_het_han" <?php echo $status == 'sap_het_han' ? 'selected' : ''; ?>>Sắp hết hạn</option>
                            <option value="het_han" <?php echo $status == 'het_han' ? 'selected' : ''; ?>>Hết hạn</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-secondary w-100 fw-bold">Lọc dữ liệu</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="bg-light">
                            <tr>
                                <th class="ps-4">Thành viên</th>
                                <th>Liên hệ</th>
                                <th>Giới tính</th>
                                <th>Ngày hết hạn</th>
                                <th>Trạng thái</th>
                                <th class="text-end pe-4">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($members)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-5">
                                    <i class="fas fa-inbox fa-3x mb-3"></i>
                                    <p>Không tìm thấy dữ liệu</p>
                                </td>
                            </tr>
                            <?php else: ?>
                            <?php foreach ($members as $member): ?>
                            <tr>
                                <td class="ps-4">
                                    <div class="d-flex align-items-center">
                                        <img src="https://ui-avatars.com/api/?name=<?= urlencode($member['ho_ten']) ?>&size=40&background=random" class="rounded-circle me-3 shadow-sm">
                                        <div>
                                            <div class="fw-bold text-dark"><?php echo htmlspecialchars($member['ho_ten']); ?></div>
                                            <div class="text-muted small">ID: #<?php echo $member['ma_hoi_vien']; ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div><i class="fas fa-phone-alt me-2 text-muted"></i> <?php echo htmlspecialchars($member['so_dien_thoai']); ?></div>
                                    <div class="text-muted small"><?php echo htmlspecialchars($member['email']); ?></div>
                                </td>
                                <td>
                                    <?php if ($member['gioi_tinh'] == 'nam'): ?>
                                        <span class="badge bg-light text-primary border"><i class="fas fa-mars"></i> Nam</span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-danger border"><i class="fas fa-venus"></i> Nữ</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($member['ngay_het_han']): ?>
                                        <div class="fw-bold text-dark"><?php echo date('d/m/Y', strtotime($member['ngay_het_han'])); ?></div>
                                        <?php
                                        $days = daysDifference($member['ngay_het_han']);
                                        if ($days < 0) {
                                            echo '<span class="badge bg-danger-subtle text-danger border border-danger-subtle small mt-1">Đã hết hạn ' . abs($days) . ' ngày</span>';
                                        } elseif ($days <= 7) {
                                            echo '<span class="badge bg-warning-subtle text-warning border border-warning-subtle small mt-1">Còn ' . $days . ' ngày</span>';
                                        } else {
                                            echo '<span class="badge bg-success-subtle text-success border border-success-subtle small mt-1">Còn ' . $days . ' ngày</span>';
                                        }
                                        ?>
                                    <?php else: ?>
                                        <span class="text-muted">Chưa đăng ký gói</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $stt = [
                                        'hoat_dong' => ['success', 'Hoạt động'],
                                        'sap_het_han' => ['warning', 'Sắp hết hạn'],
                                        'het_han' => ['danger', 'Hết hạn']
                                    ];
                                    $s = $stt[$member['trang_thai']] ?? ['secondary', 'N/A'];
                                    ?>
                                    <span class="badge bg-<?php echo $s[0]; ?>-subtle text-<?php echo $s[0]; ?> border border-<?php echo $s[0]; ?>-subtle">
                                        <?php echo $s[1]; ?>
                                    </span>
                                </td>
                                <td class="text-end pe-4">
                                    <div class="btn-group">
                                        <a href="xem-hoi-vien.php?id=<?php echo $member['ma_hoi_vien']; ?>" class="btn btn-sm btn-outline-primary" title="Xem"><i class="fas fa-eye"></i></a>
                                        <a href="member-edit.php?id=<?php echo $member['ma_hoi_vien']; ?>" class="btn btn-sm btn-outline-secondary" title="Sửa"><i class="fas fa-edit"></i></a>
                                        <a href="member-qr.php?id=<?php echo $member['ma_hoi_vien']; ?>" class="btn btn-sm btn-outline-dark" title="QR Code"><i class="fas fa-qrcode"></i></a>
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

        <?php if ($totalPages > 1): ?>
        <nav class="mt-4">
            <ul class="pagination justify-content-center">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>">
                            <?php echo $i; ?>
                        </a>
                    </li>
                <?php endfor; ?>
            </ul>
        </nav>
        <?php endif; ?>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
