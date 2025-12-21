<?php
/**
 * Staff Management Page - FULL CRUD + PERMANENT DELETE
 * MonkeyGym Management System
 * Admin Only - Modern UI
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

/**
 * CSRF helper fallback
 */
if (!function_exists('generateCSRFToken')) {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    function generateCSRFToken() {
        return $_SESSION['csrf_token'] ?? '';
    }
}
$csrfToken = generateCSRFToken();

// ============================================================================
// FETCH DEPARTMENTS
// ============================================================================
$departments = [];
try {
    $departments = $db->select("
        SELECT ma_phong_ban, ten_phong_ban
        FROM phong_ban
        ORDER BY ten_phong_ban ASC
    ") ?: [];
} catch (Exception $e) {
    error_log("Department query error: " . $e->getMessage());
}

// ============================================================================
// HANDLE CRUD ACTIONS
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid CSRF token');
        redirect('admin/nhan-vien.php');
    }

    $action = $_POST['action'] ?? '';

    try {
        // -------------------- ADD STAFF --------------------
        if ($action === 'add_staff') {

            $db->beginTransaction();

            $hoTen = trim($_POST['ho_ten'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $sdt   = trim($_POST['so_dien_thoai'] ?? '');
            $chucVu = trim($_POST['chuc_vu'] ?? 'Nhân viên');
            $maPhongBan = ($_POST['ma_phong_ban'] ?? '') !== '' ? (int)$_POST['ma_phong_ban'] : null;
            
            // Ngày vào làm: bắt buộc (NOT NULL trong DB)
            $ngayVaoLam = !empty($_POST['ngay_vao_lam']) ? $_POST['ngay_vao_lam'] : date('Y-m-d');

            // mật khẩu cho bảng nguoi_dung
            $matKhau = $_POST['mat_khau'] ?? '';

            if ($hoTen === '' || $email === '' || $sdt === '' || $matKhau === '') {
                throw new Exception('Vui lòng nhập đầy đủ Họ tên, Email, SĐT và Mật khẩu');
            }

            // Check trùng email
            $exist = $db->selectOne("SELECT ma_nguoi_dung FROM nguoi_dung WHERE email = ?", [$email]);
            if ($exist) {
                throw new Exception('Email đã tồn tại');
            }

            // Tạo tên đăng nhập tự động từ email (phần trước @) + random số
            $emailPrefix = explode('@', $email)[0];
            $emailPrefix = preg_replace('/[^a-z0-9]/i', '', $emailPrefix); // loại ký tự đặc biệt
            $tenDangNhap = strtolower($emailPrefix) . rand(100, 999);
            
            // Check trùng username
            $count = 0;
            while ($db->selectOne("SELECT ma_nguoi_dung FROM nguoi_dung WHERE ten_dang_nhap = ?", [$tenDangNhap])) {
                $tenDangNhap = strtolower($emailPrefix) . rand(1000, 9999);
                $count++;
                if ($count > 10) {
                    throw new Exception('Không thể tạo tên đăng nhập unique. Vui lòng thử lại.');
                }
            }

            $hash = password_hash($matKhau, PASSWORD_DEFAULT);

            // 1) Tạo người dùng - DÙNG insert() để có lastInsertId
            $maNguoiDung = $db->insert("
                INSERT INTO nguoi_dung (ten_dang_nhap, ho_ten, email, so_dien_thoai, mat_khau, vai_tro, trang_thai)
                VALUES (?, ?, ?, ?, ?, 'nhan_vien', 1)
            ", [$tenDangNhap, $hoTen, $email, $sdt, $hash]);

            if (!$maNguoiDung) {
                throw new Exception('Không thể tạo người dùng mới');
            }

            // 2) Tạo nhân viên - DÙNG insert()
            $maNhanVien = $db->insert("
                INSERT INTO nhan_vien (ma_nguoi_dung, ma_phong_ban, chuc_vu, ngay_vao_lam)
                VALUES (?, ?, ?, ?)
            ", [$maNguoiDung, $maPhongBan, $chucVu, $ngayVaoLam]);

            if (!$maNhanVien) {
                throw new Exception('Không thể tạo nhân viên mới');
            }

            $db->commit();

            $safeUsername = htmlspecialchars($tenDangNhap, ENT_QUOTES, 'UTF-8');
            setFlash('success', "Thêm nhân viên thành công! Username: <strong>{$safeUsername}</strong>");
            redirect('admin/nhan-vien.php');
        }

        // -------------------- UPDATE STAFF --------------------
        if ($action === 'update_staff') {

            $db->beginTransaction();

            $maNguoiDung = (int)($_POST['ma_nguoi_dung'] ?? 0);
            $maNhanVien  = (int)($_POST['ma_nhan_vien'] ?? 0);

            $hoTen = trim($_POST['ho_ten'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $sdt   = trim($_POST['so_dien_thoai'] ?? '');
            $chucVu = trim($_POST['chuc_vu'] ?? 'Nhân viên');
            $maPhongBan = ($_POST['ma_phong_ban'] ?? '') !== '' ? (int)$_POST['ma_phong_ban'] : null;
            $ngayVaoLam = !empty($_POST['ngay_vao_lam']) ? $_POST['ngay_vao_lam'] : null;
            $trangThai = isset($_POST['trang_thai']) ? (int)$_POST['trang_thai'] : 1;

            if ($maNguoiDung <= 0 || $maNhanVien <= 0) {
                throw new Exception('Thiếu mã nhân viên hoặc mã người dùng');
            }
            if ($hoTen === '' || $email === '' || $sdt === '') {
                throw new Exception('Vui lòng nhập đầy đủ Họ tên, Email, SĐT');
            }

            // Check trùng email với người khác
            $exist = $db->selectOne("
                SELECT ma_nguoi_dung FROM nguoi_dung
                WHERE email = ? AND ma_nguoi_dung <> ?
            ", [$email, $maNguoiDung]);
            if ($exist) {
                throw new Exception('Email đã được dùng bởi tài khoản khác');
            }

            // Update nguoi_dung - DÙNG update()
            $rows1 = $db->update("
                UPDATE nguoi_dung
                SET ho_ten = ?, email = ?, so_dien_thoai = ?, trang_thai = ?
                WHERE ma_nguoi_dung = ?
            ", [$hoTen, $email, $sdt, $trangThai, $maNguoiDung]);

            // Update nhan_vien - DÙNG update()
            $rows2 = $db->update("
                UPDATE nhan_vien
                SET ma_phong_ban = ?, chuc_vu = ?, ngay_vao_lam = ?
                WHERE ma_nhan_vien = ?
            ", [$maPhongBan, $chucVu, $ngayVaoLam, $maNhanVien]);

            $db->commit();

            setFlash('success', 'Cập nhật nhân viên thành công');
            redirect('admin/nhan-vien.php');
        }

        // -------------------- DELETE STAFF (SOFT) --------------------
        if ($action === 'delete_staff') {
            $maNguoiDung = (int)($_POST['ma_nguoi_dung'] ?? 0);

            if ($maNguoiDung <= 0) {
                throw new Exception('Thiếu mã người dùng');
            }

            // Xóa mềm: ngừng hoạt động - DÙNG update()
            $rows = $db->update("
                UPDATE nguoi_dung SET trang_thai = 0
                WHERE ma_nguoi_dung = ?
            ", [$maNguoiDung]);

            setFlash('success', 'Đã ngừng hoạt động nhân viên');
            redirect('admin/nhan-vien.php');
        }

        // -------------------- REACTIVATE STAFF --------------------
        if ($action === 'reactivate_staff') {
            $maNguoiDung = (int)($_POST['ma_nguoi_dung'] ?? 0);

            if ($maNguoiDung <= 0) {
                throw new Exception('Thiếu mã người dùng');
            }

            // Kích hoạt lại: chuyển trạng thái về 1
            $rows = $db->update("
                UPDATE nguoi_dung SET trang_thai = 1
                WHERE ma_nguoi_dung = ?
            ", [$maNguoiDung]);

            setFlash('success', 'Đã kích hoạt lại nhân viên thành công');
            redirect('admin/nhan-vien.php');
        }

        // -------------------- PERMANENT DELETE STAFF --------------------
        if ($action === 'permanent_delete_staff') {
            $maNguoiDung = (int)($_POST['ma_nguoi_dung'] ?? 0);
            $maNhanVien  = (int)($_POST['ma_nhan_vien'] ?? 0);

            if ($maNguoiDung <= 0 || $maNhanVien <= 0) {
                throw new Exception('Thiếu mã người dùng hoặc mã nhân viên');
            }

            // Kiểm tra nhân viên đã bị ngừng hoạt động chưa
            $checkStatus = $db->selectOne("
                SELECT trang_thai FROM nguoi_dung WHERE ma_nguoi_dung = ?
            ", [$maNguoiDung]);

            if (!$checkStatus || $checkStatus['trang_thai'] != 0) {
                throw new Exception('Chỉ có thể xóa vĩnh viễn nhân viên đã ngừng hoạt động');
            }

            $db->beginTransaction();

            // 1) Xóa record nhan_vien trước (FK constraint)
            $stmt = $db->query("DELETE FROM nhan_vien WHERE ma_nhan_vien = ?", [$maNhanVien]);

            // 2) Xóa record nguoi_dung
            $stmt = $db->query("DELETE FROM nguoi_dung WHERE ma_nguoi_dung = ?", [$maNguoiDung]);

            $db->commit();

            setFlash('warning', '⚠️ Đã xóa vĩnh viễn nhân viên khỏi hệ thống');
            redirect('admin/nhan-vien.php');
        }

    } catch (Exception $e) {
        if (method_exists($db, 'rollBack')) {
            try { $db->rollBack(); } catch (Exception $ignore) {}
        }
        setFlash('danger', $e->getMessage());
        redirect('admin/nhan-vien.php');
    }
}

// ============================================================================
// FETCH STAFF DATA WITH ROBUST ERROR HANDLING
// ============================================================================
$staff = [];
try {
    $result = $db->select("
        SELECT
            nv.*,
            nd.ho_ten,
            nd.email,
            nd.so_dien_thoai,
            nd.trang_thai,
            pb.ten_phong_ban
        FROM nhan_vien nv
        INNER JOIN nguoi_dung nd ON nv.ma_nguoi_dung = nd.ma_nguoi_dung
        LEFT JOIN phong_ban pb ON nv.ma_phong_ban = pb.ma_phong_ban
        ORDER BY nd.ho_ten ASC
    ");

    if ($result !== false && is_array($result)) {
        $staff = $result;
    }
} catch (Exception $e) {
    error_log("Staff query error: " . $e->getMessage());
}

$flash = getFlash();

// helper đếm phòng ban thật sự (loại null/0)
$uniqueDepartments = array_filter(array_unique(array_map(function($s){
    $v = $s['ma_phong_ban'] ?? null;
    return ($v === null || $v === '' ? null : (int)$v);
}, $staff)));
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nhân viên - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: #f5f7fa;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        /* Staff Cards */
        .staff-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
            height: 100%;
        }

        .staff-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.15);
        }

        .staff-avatar {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            font-weight: bold;
            color: white;
            margin: 0 auto 15px;
        }

        .staff-name {
            font-size: 18px;
            font-weight: 600;
            color: #2d3748;
            margin-bottom: 5px;
        }

        .staff-position {
            color: #718096;
            font-size: 14px;
            margin-bottom: 15px;
        }

        .staff-info {
            background: #f7fafc;
            border-radius: 8px;
            padding: 12px;
            margin-top: 15px;
        }

        .staff-info-item {
            display: flex;
            align-items: center;
            margin-bottom: 8px;
            font-size: 13px;
            color: #4a5568;
        }

        .staff-info-item:last-child {
            margin-bottom: 0;
        }

        .staff-info-item i {
            width: 20px;
            color: #a0aec0;
            margin-right: 8px;
        }

        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
        }

        .status-active {
            background: #c6f6d5;
            color: #22543d;
        }

        .status-inactive {
            background: #fed7d7;
            color: #742a2a;
        }

        .stats-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            margin-bottom: 25px;
        }

        .stats-number {
            font-size: 32px;
            font-weight: bold;
            color: #2d3748;
            margin-bottom: 5px;
        }

        .stats-label {
            color: #718096;
            font-size: 14px;
        }

        .empty-state {
            background: white;
            border-radius: 12px;
            padding: 60px 20px;
            text-align: center;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }

        .empty-state i {
            font-size: 64px;
            color: #cbd5e0;
            margin-bottom: 20px;
        }

        .empty-state h4 {
            color: #4a5568;
            margin-bottom: 10px;
        }

        .empty-state p {
            color: #a0aec0;
        }

        .action-buttons {
            margin-top: 15px;
        }

        .action-buttons .btn {
            margin: 0 3px;
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/../includes/admin-sidebar.php'; ?>

<div class="main-content">

    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show">
            <?= $flash['message'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Page Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="mb-1 fw-bold">
                <i class="fas fa-user-tie me-2 text-primary"></i> Quản lý Nhân viên
            </h2>
            <p class="text-muted mb-0">Danh sách toàn bộ nhân viên trong hệ thống</p>
        </div>
        <button class="btn btn-primary btn-lg shadow-sm"
                data-bs-toggle="modal" data-bs-target="#modalAddStaff">
            <i class="fas fa-plus me-2"></i> Thêm nhân viên mới
        </button>
    </div>

    <!-- Statistics -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stats-card">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <div class="stats-number"><?= count($staff) ?></div>
                        <div class="stats-label">Tổng nhân viên</div>
                    </div>
                    <div class="text-primary" style="font-size: 40px; opacity: 0.2;">
                        <i class="fas fa-users"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="stats-card">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <div class="stats-number text-success">
                            <?= count(array_filter($staff, fn($s) => ($s['trang_thai'] ?? 0) == 1)) ?>
                        </div>
                        <div class="stats-label">Đang hoạt động</div>
                    </div>
                    <div class="text-success" style="font-size: 40px; opacity: 0.2;">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="stats-card">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <div class="stats-number text-info">
                            <?= count($uniqueDepartments) ?>
                        </div>
                        <div class="stats-label">Phòng ban</div>
                    </div>
                    <div class="text-info" style="font-size: 40px; opacity: 0.2;">
                        <i class="fas fa-building"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="stats-card">
                <div class="d-flex align-items-center">
                    <div class="flex-grow-1">
                        <div class="stats-number text-warning">
                            <?= count(array_filter($staff, fn($s) => ($s['trang_thai'] ?? 1) == 0)) ?>
                        </div>
                        <div class="stats-label">Ngừng hoạt động</div>
                    </div>
                    <div class="text-warning" style="font-size: 40px; opacity: 0.2;">
                        <i class="fas fa-user-slash"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Staff Grid -->
    <?php if (empty($staff)): ?>
        <div class="empty-state">
            <i class="fas fa-user-friends"></i>
            <h4>Chưa có nhân viên nào</h4>
            <p>Bắt đầu bằng cách thêm nhân viên đầu tiên vào hệ thống</p>
            <button class="btn btn-primary btn-lg mt-3"
                    data-bs-toggle="modal" data-bs-target="#modalAddStaff">
                <i class="fas fa-plus me-2"></i> Thêm nhân viên đầu tiên
            </button>
        </div>
    <?php else: ?>
        <div class="row">
            <?php foreach ($staff as $s):

                $fullName = trim((string)($s['ho_ten'] ?? ''));
                $nameParts = preg_split('/\s+/', $fullName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $initials = 'NV';
                if (count($nameParts) >= 1) {
                    $first = $nameParts[0];
                    $last  = end($nameParts);
                    $initials = strtoupper(mb_substr($first, 0, 1, 'UTF-8'));
                    if ($last && $last !== $first) {
                        $initials .= strtoupper(mb_substr($last, 0, 1, 'UTF-8'));
                    }
                }

                $status = ($s['trang_thai'] ?? 1) == 1 ? 'active' : 'inactive';
                $statusText = $status == 'active' ? 'Đang làm việc' : 'Ngừng làm việc';
            ?>
                <div class="col-md-4 col-lg-3 mb-4">
                    <div class="staff-card">
                        <div class="text-center">
                            <div class="staff-avatar">
                                <?= htmlspecialchars($initials) ?>
                            </div>

                            <div class="staff-name">
                                <?= htmlspecialchars($s['ho_ten']) ?>
                            </div>

                            <div class="staff-position">
                                <?= htmlspecialchars($s['chuc_vu'] ?? 'Nhân viên') ?>
                            </div>

                            <span class="status-badge status-<?= $status ?>">
                                <?= $statusText ?>
                            </span>
                        </div>

                        <div class="staff-info">
                            <div class="staff-info-item">
                                <i class="fas fa-envelope"></i>
                                <span><?= htmlspecialchars($s['email'] ?? '') ?></span>
                            </div>

                            <div class="staff-info-item">
                                <i class="fas fa-phone"></i>
                                <span><?= htmlspecialchars($s['so_dien_thoai'] ?? '') ?></span>
                            </div>

                            <div class="staff-info-item">
                                <i class="fas fa-building"></i>
                                <span><?= htmlspecialchars($s['ten_phong_ban'] ?? 'Chưa phân công') ?></span>
                            </div>

                            <?php if (!empty($s['ngay_vao_lam'])): ?>
                                <div class="staff-info-item">
                                    <i class="fas fa-calendar"></i>
                                    <span>Vào làm: <?= date('d/m/Y', strtotime($s['ngay_vao_lam'])) ?></span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="action-buttons d-flex justify-content-center flex-wrap"
                             data-ma-nhan-vien="<?= (int)($s['ma_nhan_vien'] ?? 0) ?>"
                             data-ma-nguoi-dung="<?= (int)($s['ma_nguoi_dung'] ?? 0) ?>"
                             data-ho-ten="<?= htmlspecialchars($s['ho_ten'] ?? '', ENT_QUOTES) ?>"
                             data-email="<?= htmlspecialchars($s['email'] ?? '', ENT_QUOTES) ?>"
                             data-so-dien-thoai="<?= htmlspecialchars($s['so_dien_thoai'] ?? '', ENT_QUOTES) ?>"
                             data-chuc-vu="<?= htmlspecialchars($s['chuc_vu'] ?? 'Nhân viên', ENT_QUOTES) ?>"
                             data-ma-phong-ban="<?= htmlspecialchars($s['ma_phong_ban'] ?? '', ENT_QUOTES) ?>"
                             data-ten-phong-ban="<?= htmlspecialchars($s['ten_phong_ban'] ?? 'Chưa phân công', ENT_QUOTES) ?>"
                             data-ngay-vao-lam="<?= htmlspecialchars($s['ngay_vao_lam'] ?? '', ENT_QUOTES) ?>"
                             data-trang-thai="<?= (int)($s['trang_thai'] ?? 1) ?>"
                        >
                            <button class="btn btn-sm btn-outline-primary btn-view m-1" title="Xem chi tiết"
                                    data-bs-toggle="modal" data-bs-target="#modalViewStaff">
                                <i class="fas fa-eye"></i>
                            </button>
                            
                            <?php if ($status == 'active'): ?>
                                <!-- Nút cho nhân viên đang hoạt động -->
                                <button class="btn btn-sm btn-outline-warning btn-edit m-1" title="Chỉnh sửa"
                                        data-bs-toggle="modal" data-bs-target="#modalEditStaff">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-sm btn-outline-danger btn-delete m-1" title="Ngừng hoạt động"
                                        data-bs-toggle="modal" data-bs-target="#modalDeleteStaff">
                                    <i class="fas fa-user-slash"></i>
                                </button>
                            <?php else: ?>
                                <!-- Nút cho nhân viên ngừng hoạt động -->
                                <button class="btn btn-sm btn-outline-success btn-reactivate m-1" title="Kích hoạt lại"
                                        data-bs-toggle="modal" data-bs-target="#modalReactivateStaff">
                                    <i class="fas fa-user-check"></i>
                                </button>
                                <button class="btn btn-sm btn-outline-dark btn-permanent-delete m-1" title="Xóa vĩnh viễn"
                                        data-bs-toggle="modal" data-bs-target="#modalPermanentDeleteStaff">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

</div>

<!-- ========================= MODALS ========================= -->

<!-- ADD STAFF MODAL -->
<div class="modal fade" id="modalAddStaff" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="action" value="add_staff">

            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-plus me-2"></i>Thêm nhân viên</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Họ tên</label>
                        <input name="ho_ten" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Chức vụ</label>
                        <input name="chuc_vu" class="form-control" placeholder="Lễ tân / PT / Kế toán...">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Email</label>
                        <input name="email" type="email" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Số điện thoại</label>
                        <input name="so_dien_thoai" class="form-control" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Phòng ban</label>
                        <select name="ma_phong_ban" class="form-select">
                            <option value="">-- Chưa phân công --</option>
                            <?php foreach ($departments as $pb): ?>
                                <option value="<?= (int)$pb['ma_phong_ban'] ?>">
                                    <?= htmlspecialchars($pb['ten_phong_ban']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Ngày vào làm <span class="text-danger">*</span></label>
                        <input name="ngay_vao_lam" type="date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        <div class="form-text">Bắt buộc phải có ngày vào làm</div>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label">Mật khẩu đăng nhập <span class="text-danger">*</span></label>
                        <input name="mat_khau" type="password" class="form-control" required>
                        <div class="form-text">
                            <strong>Tên đăng nhập</strong> sẽ được tạo tự động từ email (ví dụ: nhanvien@gmail.com → nhanvien123).
                            Mật khẩu sẽ được mã hóa tự động khi lưu.
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                <button class="btn btn-primary" type="submit">Lưu</button>
            </div>
        </form>
    </div>
</div>

<!-- VIEW STAFF MODAL -->
<div class="modal fade" id="modalViewStaff" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-eye me-2"></i>Chi tiết nhân viên</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <ul class="list-group">
                    <li class="list-group-item d-flex justify-content-between">
                        <span>Họ tên</span><b id="v-ho-ten"></b>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <span>Email</span><b id="v-email"></b>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <span>SĐT</span><b id="v-sdt"></b>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <span>Chức vụ</span><b id="v-chuc-vu"></b>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <span>Phòng ban</span><b id="v-phong-ban"></b>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <span>Ngày vào làm</span><b id="v-ngay-vao-lam"></b>
                    </li>
                    <li class="list-group-item d-flex justify-content-between">
                        <span>Trạng thái</span><b id="v-trang-thai"></b>
                    </li>
                </ul>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>

<!-- EDIT STAFF MODAL -->
<div class="modal fade" id="modalEditStaff" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="action" value="update_staff">
            <input type="hidden" name="ma_nhan_vien" id="e-ma-nhan-vien">
            <input type="hidden" name="ma_nguoi_dung" id="e-ma-nguoi-dung">

            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Chỉnh sửa nhân viên</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Họ tên</label>
                        <input name="ho_ten" id="e-ho-ten" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Chức vụ</label>
                        <input name="chuc_vu" id="e-chuc-vu" class="form-control">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Email</label>
                        <input name="email" id="e-email" type="email" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Số điện thoại</label>
                        <input name="so_dien_thoai" id="e-sdt" class="form-control" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Phòng ban</label>
                        <select name="ma_phong_ban" id="e-ma-phong-ban" class="form-select">
                            <option value="">-- Chưa phân công --</option>
                            <?php foreach ($departments as $pb): ?>
                                <option value="<?= (int)$pb['ma_phong_ban'] ?>">
                                    <?= htmlspecialchars($pb['ten_phong_ban']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Ngày vào làm</label>
                        <input name="ngay_vao_lam" id="e-ngay-vao-lam" type="date" class="form-control">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Trạng thái</label>
                        <select name="trang_thai" id="e-trang-thai" class="form-select">
                            <option value="1">Đang làm việc</option>
                            <option value="0">Ngừng làm việc</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                <button class="btn btn-primary" type="submit">Lưu thay đổi</button>
            </div>
        </form>
    </div>
</div>

<!-- DELETE STAFF MODAL (SOFT DELETE) -->
<div class="modal fade" id="modalDeleteStaff" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="action" value="delete_staff">
            <input type="hidden" name="ma_nguoi_dung" id="d-ma-nguoi-dung">

            <div class="modal-header">
                <h5 class="modal-title text-danger">
                    <i class="fas fa-user-slash me-2"></i>Ngừng hoạt động nhân viên
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                Bạn chắc chắn muốn ngừng hoạt động:
                <b id="d-ho-ten"></b> ?
                <div class="text-muted small mt-2">
                    Hệ thống sẽ chuyển trạng thái tài khoản về <b>0</b> (xóa mềm).
                </div>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                <button class="btn btn-danger" type="submit">Xác nhận</button>
            </div>
        </form>
    </div>
</div>

<!-- REACTIVATE STAFF MODAL -->
<div class="modal fade" id="modalReactivateStaff" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="action" value="reactivate_staff">
            <input type="hidden" name="ma_nguoi_dung" id="r-ma-nguoi-dung">

            <div class="modal-header">
                <h5 class="modal-title text-success">
                    <i class="fas fa-user-check me-2"></i>Kích hoạt lại nhân viên
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                Bạn chắc chắn muốn kích hoạt lại nhân viên:
                <b id="r-ho-ten"></b> ?
                <div class="text-muted small mt-2">
                    Hệ thống sẽ chuyển trạng thái tài khoản về <b>1</b> (hoạt động).
                    Nhân viên sẽ có thể đăng nhập và làm việc trở lại.
                </div>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                <button class="btn btn-success" type="submit">
                    <i class="fas fa-check me-2"></i>Kích hoạt lại
                </button>
            </div>
        </form>
    </div>
</div>

<!-- PERMANENT DELETE STAFF MODAL -->
<div class="modal fade" id="modalPermanentDeleteStaff" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content border-danger">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="action" value="permanent_delete_staff">
            <input type="hidden" name="ma_nguoi_dung" id="p-ma-nguoi-dung">
            <input type="hidden" name="ma_nhan_vien" id="p-ma-nhan-vien">

            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    <i class="fas fa-exclamation-triangle me-2"></i>Xóa vĩnh viễn nhân viên
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="alert alert-danger">
                    <i class="fas fa-skull-crossbones me-2"></i>
                    <strong>CẢNH BÁO: Hành động này KHÔNG THỂ HOÀN TÁC!</strong>
                </div>

                <p>Bạn chắc chắn muốn <strong class="text-danger">XÓA VĨNH VIỄN</strong> nhân viên:</p>
                <div class="text-center my-3">
                    <h5 class="text-danger"><b id="p-ho-ten"></b></h5>
                </div>

                <div class="bg-light p-3 rounded">
                    <p class="mb-2"><strong>Dữ liệu bị xóa vĩnh viễn:</strong></p>
                    <ul class="mb-0 small">
                        <li>Tất cả thông tin cá nhân</li>
                        <li>Tài khoản đăng nhập</li>
                        <li>Lịch sử làm việc</li>
                        <li>Các dữ liệu liên quan khác</li>
                    </ul>
                </div>

                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" id="confirmPermanentDelete" required>
                    <label class="form-check-label text-danger" for="confirmPermanentDelete">
                        Tôi hiểu rằng hành động này không thể hoàn tác
                    </label>
                </div>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                <button class="btn btn-danger" type="submit" id="btnConfirmPermanentDelete" disabled>
                    <i class="fas fa-trash-alt me-2"></i>Xóa vĩnh viễn
                </button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Enable permanent delete button only when checkbox is checked
document.getElementById('confirmPermanentDelete')?.addEventListener('change', function() {
    document.getElementById('btnConfirmPermanentDelete').disabled = !this.checked;
});

// Reset checkbox when modal closes
document.getElementById('modalPermanentDeleteStaff')?.addEventListener('hidden.bs.modal', function() {
    document.getElementById('confirmPermanentDelete').checked = false;
    document.getElementById('btnConfirmPermanentDelete').disabled = true;
});

document.addEventListener('click', function(e) {
    const btnView = e.target.closest('.btn-view');
    const btnEdit = e.target.closest('.btn-edit');
    const btnDelete = e.target.closest('.btn-delete');
    const btnReactivate = e.target.closest('.btn-reactivate');
    const btnPermanentDelete = e.target.closest('.btn-permanent-delete');

    if (!(btnView || btnEdit || btnDelete || btnReactivate || btnPermanentDelete)) return;

    const wrap = e.target.closest('.action-buttons');
    if (!wrap) return;

    const data = {
        maNhanVien: wrap.dataset.maNhanVien || '',
        maNguoiDung: wrap.dataset.maNguoiDung || '',
        hoTen: wrap.dataset.hoTen || '',
        email: wrap.dataset.email || '',
        sdt: wrap.dataset.soDienThoai || '',
        chucVu: wrap.dataset.chucVu || '',
        maPhongBan: wrap.dataset.maPhongBan || '',
        tenPhongBan: wrap.dataset.tenPhongBan || '',
        ngayVaoLam: wrap.dataset.ngayVaoLam || '',
        trangThai: wrap.dataset.trangThai || '1'
    };

    // VIEW
    if (btnView) {
        document.getElementById('v-ho-ten').textContent = data.hoTen;
        document.getElementById('v-email').textContent = data.email;
        document.getElementById('v-sdt').textContent = data.sdt;
        document.getElementById('v-chuc-vu').textContent = data.chucVu || 'Nhân viên';
        document.getElementById('v-phong-ban').textContent = data.tenPhongBan || 'Chưa phân công';
        document.getElementById('v-ngay-vao-lam').textContent = data.ngayVaoLam ? data.ngayVaoLam : '—';
        document.getElementById('v-trang-thai').textContent = data.trangThai == '1' ? 'Đang làm việc' : 'Ngừng làm việc';
    }

    // EDIT
    if (btnEdit) {
        document.getElementById('e-ma-nhan-vien').value = data.maNhanVien;
        document.getElementById('e-ma-nguoi-dung').value = data.maNguoiDung;
        document.getElementById('e-ho-ten').value = data.hoTen;
        document.getElementById('e-email').value = data.email;
        document.getElementById('e-sdt').value = data.sdt;
        document.getElementById('e-chuc-vu').value = data.chucVu;
        document.getElementById('e-ngay-vao-lam').value = data.ngayVaoLam;
        document.getElementById('e-trang-thai').value = data.trangThai;

        const selectPB = document.getElementById('e-ma-phong-ban');
        if (selectPB) selectPB.value = data.maPhongBan;
    }

    // DELETE (SOFT)
    if (btnDelete) {
        document.getElementById('d-ma-nguoi-dung').value = data.maNguoiDung;
        document.getElementById('d-ho-ten').textContent = data.hoTen;
    }

    // REACTIVATE
    if (btnReactivate) {
        document.getElementById('r-ma-nguoi-dung').value = data.maNguoiDung;
        document.getElementById('r-ho-ten').textContent = data.hoTen;
    }

    // PERMANENT DELETE
    if (btnPermanentDelete) {
        document.getElementById('p-ma-nguoi-dung').value = data.maNguoiDung;
        document.getElementById('p-ma-nhan-vien').value = data.maNhanVien;
        document.getElementById('p-ho-ten').textContent = data.hoTen;
    }
});
</script>

</body>
</html>