<?php
/**
 * HLV Management - WITH PERMANENT DELETE FEATURE
 * MonkeyGym Management System
 * - Fix đúng schema DB
 * - Thêm username tự động (ten_dang_nhap)
 * - trinh_do -> chung_chi
 * - Delete chuyển sang TẠM NGƯNG để tránh FK
 * - Thêm nút MỞ LẠI hoạt động
 * - Thêm nút XÓA VĨNH VIỄN (chỉ cho HLV đã tạm ngừng)
 */

require_once '../config/config.php';
require_once '../includes/helpers.php';

startSession();

if (!isLoggedIn() || !hasRole(['quan_tri', 'nhan_vien'])) {
    redirect('public/login.php');
}

// ============================================================================
// DIRECT PDO CONNECTION
// ============================================================================
try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

$user = getUserInfo();

// ============================================================================
// HELPER: AUTO GENERATE UNIQUE USERNAME
// ============================================================================
function generateUsername(PDO $pdo, string $hoTen, string $email): string
{
    $base = trim(strtolower(explode('@', $email)[0] ?? ''));
    if ($base === '') $base = 'hlv';

    // loại ký tự lạ
    $base = preg_replace('/[^a-z0-9_]+/', '', $base);
    if ($base === '') $base = 'hlv';

    $username = $base;

    while (true) {
        $stmt = $pdo->prepare("SELECT 1 FROM nguoi_dung WHERE ten_dang_nhap = ? LIMIT 1");
        $stmt->execute([$username]);
        if (!$stmt->fetch()) {
            return $username;
        }
        $username = $base . random_int(100, 999);
    }
}

// ============================================================================
// ADD HLV
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    try {
        if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
            throw new Exception('CSRF token không hợp lệ');
        }

        $hoTen = trim($_POST['ho_ten'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $soDienThoai = trim($_POST['so_dien_thoai'] ?? '');

        if ($hoTen === '' || $email === '' || $soDienThoai === '') {
            throw new Exception('Vui lòng điền đầy đủ thông tin');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Email không hợp lệ');
        }

        if (!preg_match('/^0[0-9]{9}$/', $soDienThoai)) {
            throw new Exception('SĐT phải 10 số, bắt đầu bằng 0');
        }

        // Check email exists
        $stmt = $pdo->prepare("SELECT ma_nguoi_dung FROM nguoi_dung WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            throw new Exception('Email đã tồn tại');
        }

        $pdo->beginTransaction();

        $password = bin2hex(random_bytes(4));
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        // Username required by DB
        $tenDangNhap = generateUsername($pdo, $hoTen, $email);

        // Insert user (đúng schema)
        $stmt = $pdo->prepare("
            INSERT INTO nguoi_dung
                (ten_dang_nhap, mat_khau, email, so_dien_thoai, vai_tro, ho_ten, trang_thai, require_password_change)
            VALUES
                (?, ?, ?, ?, 'huan_luyen_vien', ?, 1, 1)
        ");
        $stmt->execute([$tenDangNhap, $hashedPassword, $email, $soDienThoai, $hoTen]);
        $userId = (int)$pdo->lastInsertId();

        if ($userId <= 0) {
            throw new Exception('Không thể tạo tài khoản');
        }

        // Insert trainer (đúng schema)
        $kinhNghiem = ($_POST['kinh_nghiem'] ?? '') !== '' ? (int)$_POST['kinh_nghiem'] : null;
        $chuyenMon = trim($_POST['chuyen_mon'] ?? '');
        $chungChi  = trim($_POST['chung_chi'] ?? '');

        $stmt = $pdo->prepare("
            INSERT INTO huan_luyen_vien
                (ma_nguoi_dung, chuyen_mon, kinh_nghiem, chung_chi, trang_thai)
            VALUES
                (?, ?, ?, ?, 1)
        ");
        $stmt->execute([$userId, $chuyenMon, $kinhNghiem, $chungChi]);

        $pdo->commit();

        setFlash('success', "✓ Thêm HLV thành công! Username: <strong>{$tenDangNhap}</strong> | Mật khẩu: <strong>{$password}</strong>");
        header('Location: huan-luyen-vien.php');
        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', '✗ Lỗi: ' . $e->getMessage());
        header('Location: huan-luyen-vien.php');
        exit;
    }
}

// ============================================================================
// DISABLE HLV (thay delete cứng)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    try {
        if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
            throw new Exception('CSRF token không hợp lệ');
        }

        $maHlv = (int)($_POST['ma_hlv'] ?? 0);
        if ($maHlv <= 0) {
            throw new Exception('ID không hợp lệ');
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            UPDATE huan_luyen_vien hlv
            INNER JOIN nguoi_dung nd ON hlv.ma_nguoi_dung = nd.ma_nguoi_dung
            SET hlv.trang_thai = 0, nd.trang_thai = 0
            WHERE hlv.ma_hlv = ?
        ");
        $stmt->execute([$maHlv]);

        $pdo->commit();

        setFlash('success', '✓ Đã tạm ngưng HLV');
        header('Location: huan-luyen-vien.php');
        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', '✗ Lỗi: ' . $e->getMessage());
        header('Location: huan-luyen-vien.php');
        exit;
    }
}

// ============================================================================
// ENABLE HLV (MỞ LẠI HOẠT ĐỘNG)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'enable') {
    try {
        if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
            throw new Exception('CSRF token không hợp lệ');
        }

        $maHlv = (int)($_POST['ma_hlv'] ?? 0);
        if ($maHlv <= 0) {
            throw new Exception('ID không hợp lệ');
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            UPDATE huan_luyen_vien hlv
            INNER JOIN nguoi_dung nd ON hlv.ma_nguoi_dung = nd.ma_nguoi_dung
            SET hlv.trang_thai = 1, nd.trang_thai = 1
            WHERE hlv.ma_hlv = ?
        ");
        $stmt->execute([$maHlv]);

        $pdo->commit();

        setFlash('success', '✓ Đã mở lại HLV hoạt động');
        header('Location: huan-luyen-vien.php');
        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', '✗ Lỗi: ' . $e->getMessage());
        header('Location: huan-luyen-vien.php');
        exit;
    }
}

// ============================================================================
// PERMANENT DELETE HLV
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'permanent_delete') {
    try {
        if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
            throw new Exception('CSRF token không hợp lệ');
        }

        $maHlv = (int)($_POST['ma_hlv'] ?? 0);
        $maNguoiDung = (int)($_POST['ma_nguoi_dung'] ?? 0);
        
        if ($maHlv <= 0 || $maNguoiDung <= 0) {
            throw new Exception('ID không hợp lệ');
        }

        // Kiểm tra HLV đã bị tạm ngừng chưa
        $stmt = $pdo->prepare("
            SELECT hlv.trang_thai, nd.trang_thai as nd_trang_thai
            FROM huan_luyen_vien hlv
            INNER JOIN nguoi_dung nd ON hlv.ma_nguoi_dung = nd.ma_nguoi_dung
            WHERE hlv.ma_hlv = ?
        ");
        $stmt->execute([$maHlv]);
        $checkStatus = $stmt->fetch();

        if (!$checkStatus || $checkStatus['trang_thai'] != 0 || $checkStatus['nd_trang_thai'] != 0) {
            throw new Exception('Chỉ có thể xóa vĩnh viễn HLV đã tạm ngừng hoạt động');
        }

        $pdo->beginTransaction();

        // 1) Xóa huan_luyen_vien trước (FK constraint)
        $stmt = $pdo->prepare("DELETE FROM huan_luyen_vien WHERE ma_hlv = ?");
        $stmt->execute([$maHlv]);

        // 2) Xóa nguoi_dung
        $stmt = $pdo->prepare("DELETE FROM nguoi_dung WHERE ma_nguoi_dung = ?");
        $stmt->execute([$maNguoiDung]);

        $pdo->commit();

        setFlash('warning', '⚠️ Đã xóa vĩnh viễn HLV khỏi hệ thống');
        header('Location: huan-luyen-vien.php');
        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', '✗ Lỗi: ' . $e->getMessage());
        header('Location: huan-luyen-vien.php');
        exit;
    }
}

// ============================================================================
// FETCH DATA
// ============================================================================
$trainers = [];
$error = null;

try {
    $stmt = $pdo->prepare("
        SELECT
            hlv.ma_hlv,
            hlv.ma_nguoi_dung,
            hlv.chuyen_mon,
            hlv.kinh_nghiem,
            hlv.chung_chi,
            hlv.gia_thue,
            hlv.danh_gia,
            hlv.so_luong_danh_gia,
            hlv.trang_thai AS hlv_trang_thai,
            nd.ho_ten,
            nd.ten_dang_nhap,
            nd.email,
            nd.so_dien_thoai,
            nd.trang_thai AS nd_trang_thai,
            nd.deleted_at
        FROM huan_luyen_vien hlv
        INNER JOIN nguoi_dung nd ON hlv.ma_nguoi_dung = nd.ma_nguoi_dung
        WHERE nd.deleted_at IS NULL
        ORDER BY nd.ho_ten ASC
    ");
    $stmt->execute();
    $trainers = $stmt->fetchAll();

} catch (PDOException $e) {
    $error = "Database error: " . $e->getMessage();
    error_log($error);
}

// Generate CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Huấn luyện viên - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f5f7fa; }
        .trainer-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            transition: transform 0.3s;
            height: 100%;
        }
        .trainer-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        }
        .trainer-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            margin-bottom: 10px;
        }
        .empty-state {
            background: white;
            border-radius: 12px;
            padding: 60px 20px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .empty-state i {
            font-size: 80px;
            color: #cbd5e0;
            margin-bottom: 20px;
        }
        .meta-line i { width: 18px; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/admin-sidebar.php'; ?>

    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="mb-1 fw-bold">
                    <i class="fas fa-dumbbell me-2 text-primary"></i> Quản lý Huấn luyện viên
                </h2>
                <p class="text-muted mb-0">Danh sách huấn luyện viên trong hệ thống</p>
            </div>
            <button class="btn btn-primary btn-lg shadow-sm" data-bs-toggle="modal" data-bs-target="#addModal">
                <i class="fas fa-plus me-2"></i> Thêm HLV mới
            </button>
        </div>

        <?php if ($flash): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show">
            <?= $flash['message'] ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if ($error): ?>
        <div class="alert alert-danger">
            <strong>Lỗi:</strong> <?= htmlspecialchars($error) ?>
        </div>
        <?php endif; ?>

        <?php if (empty($trainers)): ?>
        <div class="empty-state">
            <i class="fas fa-user-tie"></i>
            <h4 class="text-muted mb-2">Chưa có huấn luyện viên nào</h4>
            <p class="text-muted">Bắt đầu bằng cách thêm huấn luyện viên đầu tiên</p>
            <button class="btn btn-primary btn-lg mt-3" data-bs-toggle="modal" data-bs-target="#addModal">
                <i class="fas fa-plus me-2"></i> Thêm HLV đầu tiên
            </button>
        </div>
        <?php else: ?>
        <div class="row">
            <?php foreach ($trainers as $t): ?>
            <?php
                $isActive = ((int)$t['nd_trang_thai'] === 1) && ((int)$t['hlv_trang_thai'] === 1);
            ?>
            <div class="col-md-6 col-lg-4 col-xl-3 mb-4">
                <div class="trainer-card">
                    <div class="text-center mb-3">
                        <img src="https://ui-avatars.com/api/?name=<?= urlencode($t['ho_ten']) ?>&size=80&background=667eea&color=fff"
                             class="trainer-avatar" alt="">
                        <h5 class="mb-0 fw-bold"><?= htmlspecialchars($t['ho_ten']) ?></h5>
                        <small class="text-muted"><?= htmlspecialchars($t['chuyen_mon'] ?: 'Chưa cập nhật') ?></small>
                    </div>

                    <div class="mb-2 meta-line">
                        <i class="fas fa-user text-muted me-2"></i>
                        <small><?= htmlspecialchars($t['ten_dang_nhap']) ?></small>
                    </div>
                    <div class="mb-2 meta-line">
                        <i class="fas fa-envelope text-muted me-2"></i>
                        <small><?= htmlspecialchars($t['email']) ?></small>
                    </div>
                    <div class="mb-2 meta-line">
                        <i class="fas fa-phone text-muted me-2"></i>
                        <small><?= htmlspecialchars($t['so_dien_thoai'] ?: 'N/A') ?></small>
                    </div>
                    <div class="mb-3 meta-line">
                        <i class="fas fa-certificate text-muted me-2"></i>
                        <small><?= htmlspecialchars($t['chung_chi'] ?: 'N/A') ?></small>
                    </div>

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span class="badge bg-<?= $isActive ? 'success' : 'secondary' ?>">
                            <?= $isActive ? 'Hoạt động' : 'Tạm dừng' ?>
                        </span>

                        <div class="btn-group">
                            <?php if ($isActive): ?>
                                <!-- Nút cho HLV đang hoạt động -->
                                <button class="btn btn-sm btn-outline-danger"
                                        onclick="disableHLV(<?= $t['ma_hlv'] ?>, '<?= addslashes($t['ho_ten']) ?>')"
                                        title="Tạm ngưng HLV">
                                    <i class="fas fa-ban"></i>
                                </button>
                            <?php else: ?>
                                <!-- Nút cho HLV tạm ngưng -->
                                <button class="btn btn-sm btn-outline-success"
                                        onclick="enableHLV(<?= $t['ma_hlv'] ?>, '<?= addslashes($t['ho_ten']) ?>')"
                                        title="Mở lại HLV hoạt động">
                                    <i class="fas fa-rotate-left"></i>
                                </button>
                                <button class="btn btn-sm btn-outline-dark"
                                        onclick="openPermanentDeleteModal(<?= $t['ma_hlv'] ?>, <?= $t['ma_nguoi_dung'] ?>, '<?= addslashes($t['ho_ten']) ?>')"
                                        title="Xóa vĩnh viễn">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="text-center mt-3">
            <small class="text-muted">Hiển thị <?= count($trainers) ?> huấn luyện viên</small>
        </div>
        <?php endif; ?>
    </div>

    <!-- Add Modal -->
    <div class="modal fade" id="addModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-plus me-2"></i> Thêm HLV mới</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="action" value="add">

                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Họ tên <span class="text-danger">*</span></label>
                                <input type="text" name="ho_ten" class="form-control" required placeholder="Nguyễn Văn A">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Email <span class="text-danger">*</span></label>
                                <input type="email" name="email" class="form-control" required placeholder="trainer@gym.com">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">SĐT <span class="text-danger">*</span></label>
                                <input type="tel" name="so_dien_thoai" class="form-control" pattern="0[0-9]{9}"
                                       placeholder="0912345678" required>
                                <small class="text-muted">10 số, bắt đầu bằng 0</small>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Chuyên môn</label>
                                <input type="text" name="chuyen_mon" class="form-control" placeholder="VD: Yoga, Gym">
                            </div>

                            <!-- Đúng schema DB: chung_chi -->
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Chứng chỉ / Trình độ</label>
                                <input type="text" name="chung_chi" class="form-control" placeholder="VD: NASM, ACE, PT quốc tế...">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-bold">Kinh nghiệm (năm)</label>
                                <input type="number" name="kinh_nghiem" class="form-control" min="0" max="50" placeholder="5">
                            </div>
                        </div>

                        <div class="alert alert-info mb-0">
                            <i class="fas fa-info-circle me-2"></i>
                            Username và mật khẩu sẽ được tạo tự động và hiển thị sau khi thêm thành công
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i> Lưu
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Permanent Delete Modal -->
    <div class="modal fade" id="permanentDeleteModal" tabindex="-1">
        <div class="modal-dialog">
            <form method="POST" class="modal-content border-danger">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="action" value="permanent_delete">
                <input type="hidden" name="ma_hlv" id="pd_ma_hlv">
                <input type="hidden" name="ma_nguoi_dung" id="pd_ma_nguoi_dung">

                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-exclamation-triangle me-2"></i>Xóa vĩnh viễn HLV
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="alert alert-danger">
                        <i class="fas fa-skull-crossbones me-2"></i>
                        <strong>CẢNH BÁO: Hành động này KHÔNG THỂ HOÀN TÁC!</strong>
                    </div>

                    <p>Bạn chắc chắn muốn <strong class="text-danger">XÓA VĨNH VIỄN</strong> HLV:</p>
                    <div class="text-center my-3">
                        <h5 class="text-danger"><b id="pd_ho_ten"></b></h5>
                    </div>

                    <div class="bg-light p-3 rounded">
                        <p class="mb-2"><strong>Dữ liệu bị xóa vĩnh viễn:</strong></p>
                        <ul class="mb-0 small">
                            <li>Tất cả thông tin cá nhân</li>
                            <li>Tài khoản đăng nhập</li>
                            <li>Lịch sử huấn luyện</li>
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

    <!-- Toggle Form (Disable/Enable) -->
    <form method="POST" id="toggleForm" style="display:none;">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        <input type="hidden" name="action" id="toggle_action" value="">
        <input type="hidden" name="ma_hlv" id="toggle_id" value="">
    </form>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Enable permanent delete button only when checkbox is checked
        document.getElementById('confirmPermanentDelete')?.addEventListener('change', function() {
            document.getElementById('btnConfirmPermanentDelete').disabled = !this.checked;
        });

        // Reset checkbox when modal closes
        document.getElementById('permanentDeleteModal')?.addEventListener('hidden.bs.modal', function() {
            document.getElementById('confirmPermanentDelete').checked = false;
            document.getElementById('btnConfirmPermanentDelete').disabled = true;
        });

        function disableHLV(id, name) {
            if (confirm(`Tạm ngưng HLV "${name}"?\n\nHLV sẽ không thể đăng nhập và không hiển thị ở các chức năng liên quan.`)) {
                document.getElementById('toggle_id').value = id;
                document.getElementById('toggle_action').value = 'delete';
                document.getElementById('toggleForm').submit();
            }
        }

        function enableHLV(id, name) {
            if (confirm(`Mở lại HLV "${name}" hoạt động?\n\nHLV sẽ đăng nhập và sử dụng lại các chức năng liên quan.`)) {
                document.getElementById('toggle_id').value = id;
                document.getElementById('toggle_action').value = 'enable';
                document.getElementById('toggleForm').submit();
            }
        }

        function openPermanentDeleteModal(maHlv, maNguoiDung, hoTen) {
            document.getElementById('pd_ma_hlv').value = maHlv;
            document.getElementById('pd_ma_nguoi_dung').value = maNguoiDung;
            document.getElementById('pd_ho_ten').textContent = hoTen;
            
            const modal = new bootstrap.Modal(document.getElementById('permanentDeleteModal'));
            modal.show();
        }
    </script>
</body>
</html>