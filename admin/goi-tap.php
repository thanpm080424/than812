<?php
/**
 * Package Management Page - ENHANCED VERSION
 * MonkeyGym Management System
 * Updated: 09/12/2025 - Security fixes applied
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
// HANDLE FORM SUBMISSIONS
// ============================================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    // CSRF Protection
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlash('danger', 'Invalid CSRF token. Vui lòng thử lại.');
        redirect('admin/goi-tap.php');
    }
    
    // Rate Limiting
    if (!checkRateLimit('package_action', 20, 300)) {
        setFlash('danger', 'Quá nhiều yêu cầu. Vui lòng thử lại sau 5 phút.');
        redirect('admin/goi-tap.php');
    }
    
    // --------------------------------------------------------------------
    // ADD NEW PACKAGE
    // --------------------------------------------------------------------
    if ($_POST['action'] === 'add') {
        try {
            // Validate inputs
            $errors = [];
            
            if (empty($_POST['ten_goi']) || !validateLength($_POST['ten_goi'], 2, 100)) {
                $errors[] = "Tên gói phải từ 2-100 ký tự";
            }
            
            if (!validateNumericRange($_POST['thoi_han'], 1, 24)) {
                $errors[] = "Thời hạn phải từ 1-24 tháng";
            }
            
            if (!validateNumericRange($_POST['gia'], 0, 100000000)) {
                $errors[] = "Giá phải từ 0-100,000,000đ";
            }
            
            if (!validateNumericRange($_POST['so_buoi_pt'], 0, 100)) {
                $errors[] = "Số buổi PT phải từ 0-100";
            }
            
            if (!empty($errors)) {
                throw new Exception(implode("<br>", $errors));
            }
            
            // Insert using array method
            $db->insertArray('goi_tap', [
                'ten_goi' => sanitize($_POST['ten_goi']),
                'thoi_han' => (int)$_POST['thoi_han'],
                'gia' => (float)$_POST['gia'],
                'so_buoi_pt' => (int)$_POST['so_buoi_pt'],
                'mo_ta' => sanitize($_POST['mo_ta']),
                'trang_thai' => 1
            ]);
            
            logActivity($user['id'], 'CREATE_PACKAGE', 
                "Tạo gói tập: {$_POST['ten_goi']}");
            
            setFlash('success', 'Thêm gói tập thành công!');
            redirect('admin/goi-tap.php');
            
        } catch (Exception $e) { 
            setFlash('danger', 'Lỗi: ' . $e->getMessage()); 
            redirect('admin/goi-tap.php');
        }
    }
    
    // --------------------------------------------------------------------
    // EDIT PACKAGE
    // --------------------------------------------------------------------
    if ($_POST['action'] === 'edit') {
        try {
            // Validate inputs
            $errors = [];
            
            if (empty($_POST['ten_goi']) || !validateLength($_POST['ten_goi'], 2, 100)) {
                $errors[] = "Tên gói phải từ 2-100 ký tự";
            }
            
            if (!validateNumericRange($_POST['thoi_han'], 1, 24)) {
                $errors[] = "Thời hạn phải từ 1-24 tháng";
            }
            
            if (!validateNumericRange($_POST['gia'], 0, 100000000)) {
                $errors[] = "Giá phải từ 0-100,000,000đ";
            }
            
            if (!validateNumericRange($_POST['so_buoi_pt'], 0, 100)) {
                $errors[] = "Số buổi PT phải từ 0-100";
            }
            
            if (!empty($errors)) {
                throw new Exception(implode("<br>", $errors));
            }
            
            // Update using array method
            $db->updateArray('goi_tap', 
                [
                    'ten_goi' => sanitize($_POST['ten_goi']),
                    'thoi_han' => (int)$_POST['thoi_han'],
                    'gia' => (float)$_POST['gia'],
                    'so_buoi_pt' => (int)$_POST['so_buoi_pt'],
                    'mo_ta' => sanitize($_POST['mo_ta']),
                    'trang_thai' => (int)$_POST['trang_thai']
                ],
                ['ma_goi' => (int)$_POST['ma_goi']]
            );
            
            logActivity($user['id'], 'UPDATE_PACKAGE', 
                "Cập nhật gói tập ID: {$_POST['ma_goi']}");
            
            setFlash('success', 'Cập nhật thành công!');
            redirect('admin/goi-tap.php');
            
        } catch (Exception $e) { 
            setFlash('danger', 'Lỗi: ' . $e->getMessage()); 
            redirect('admin/goi-tap.php');
        }
    }
    
    // --------------------------------------------------------------------
    // DELETE PACKAGE
    // --------------------------------------------------------------------
    if ($_POST['action'] === 'delete') {
        try {
            // Check if package is in use
            $check = $db->selectOne(
                "SELECT COUNT(*) as count FROM dang_ky_goi 
                 WHERE ma_goi = ? AND trang_thai IN ('dang_hoat_dong', 'sap_het_han')", 
                [(int)$_POST['ma_goi']]
            );
            
            if ($check['count'] > 0) {
                throw new Exception('Không thể xóa! Đang có ' . $check['count'] . ' hội viên sử dụng gói này.');
            }
            
            // Soft delete instead of hard delete
            $db->updateArray('goi_tap',
                ['deleted_at' => date('Y-m-d H:i:s')],
                ['ma_goi' => (int)$_POST['ma_goi']]
            );
            
            logActivity($user['id'], 'DELETE_PACKAGE', 
                "Xóa gói tập ID: {$_POST['ma_goi']}");
            
            setFlash('success', 'Xóa thành công!');
            redirect('admin/goi-tap.php');
            
        } catch (Exception $e) { 
            setFlash('danger', 'Lỗi: ' . $e->getMessage()); 
            redirect('admin/goi-tap.php');
        }
    }
}

// ============================================================================
// LOAD PACKAGES LIST
// ============================================================================

$packages = $db->select("
    SELECT gt.*, COUNT(DISTINCT dk.ma_dang_ky) as so_hoi_vien
    FROM goi_tap gt
    LEFT JOIN dang_ky_goi dk ON gt.ma_goi = dk.ma_goi AND dk.trang_thai != 'huy'
    WHERE gt.deleted_at IS NULL
    GROUP BY gt.ma_goi 
    ORDER BY gt.gia ASC
");

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gói Tập - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f5f7fa; font-family: 'Segoe UI', sans-serif; }
        .package-card { background: white; border-radius: 12px; padding: 30px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); transition: all 0.3s; height: 100%; border-top: 4px solid #ffc107; position: relative; }
        .package-card:hover { transform: translateY(-5px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
        .package-price { font-size: 2rem; font-weight: 800; color: #2d3748; margin: 15px 0; }
        .popular-badge { position: absolute; top: -12px; right: 20px; background: #28a745; color: white; padding: 4px 12px; border-radius: 20px; font-size: 11px; font-weight: bold; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/admin-sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show">
                <?= $flash['message'] ?>
                <button class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="mb-0 fw-bold text-dark">Quản Lý Gói Tập</h2>
            <button class="btn btn-warning fw-bold text-dark shadow-sm" data-bs-toggle="modal" data-bs-target="#addPackageModal">
                <i class="fas fa-plus me-2"></i> Thêm gói mới
            </button>
        </div>

        <div class="row g-4">
            <?php foreach ($packages as $idx => $pkg): ?>
            <div class="col-md-4">
                <div class="package-card">
                    <?php if ($idx == 1): ?>
                        <div class="popular-badge"><i class="fas fa-star me-1"></i>PHỔ BIẾN</div>
                    <?php endif; ?>
                    
                    <?php if (!$pkg['trang_thai']): ?>
                        <span class="badge bg-danger mb-2">Ngừng bán</span>
                    <?php endif; ?>
                    
                    <h4 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($pkg['ten_goi']) ?></h4>
                    <div class="package-price"><?= formatCurrency($pkg['gia']) ?></div>
                    <div class="text-muted small mb-4">
                        <i class="far fa-clock me-1"></i> <?= $pkg['thoi_han'] ?> tháng
                    </div>
                    
                    <ul class="list-unstyled text-secondary small mb-4">
                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i>Sử dụng mọi thiết bị</li>
                        <?php if ($pkg['so_buoi_pt'] > 0): ?>
                        <li class="mb-2"><i class="fas fa-star text-warning me-2"></i><strong><?= $pkg['so_buoi_pt'] ?></strong> buổi PT kèm riêng</li>
                        <?php endif; ?>
                        <li class="mb-2"><i class="fas fa-user-friends text-info me-2"></i><?= $pkg['so_hoi_vien'] ?> người đang tập</li>
                        <?php if ($pkg['mo_ta']): ?>
                        <li class="mb-2"><i class="fas fa-info-circle text-muted me-2"></i><?= htmlspecialchars($pkg['mo_ta']) ?></li>
                        <?php endif; ?>
                    </ul>
                    
                    <div class="d-flex gap-2 pt-3 border-top mt-auto">
                        <button class="btn btn-outline-warning flex-grow-1" 
                                onclick='editPackage(<?= json_encode($pkg, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                            <i class="fas fa-edit me-1"></i>Sửa
                        </button>
                        <button class="btn btn-outline-danger" 
                                onclick="deletePackage(<?= $pkg['ma_goi'] ?>, '<?= htmlspecialchars($pkg['ten_goi'], ENT_QUOTES) ?>')">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Add Package Modal -->
    <div class="modal fade" id="addPackageModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Thêm Gói Mới</h5>
                    <button class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Tên gói <span class="text-danger">*</span></label>
                            <input type="text" name="ten_goi" class="form-control" required maxlength="100">
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label fw-bold">Thời hạn (tháng) <span class="text-danger">*</span></label>
                                <input type="number" name="thoi_han" class="form-control" required min="1" max="24">
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label fw-bold">Giá (VNĐ) <span class="text-danger">*</span></label>
                                <input type="number" name="gia" class="form-control" required min="0" max="100000000" step="1000">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Số buổi PT</label>
                            <input type="number" name="so_buoi_pt" class="form-control" value="0" min="0" max="100">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Mô tả</label>
                            <textarea name="mo_ta" class="form-control" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary">Lưu lại</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Package Modal -->
    <div class="modal fade" id="editPackageModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Sửa Gói Tập</h5>
                    <button class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="ma_goi" id="edit_ma_goi">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Tên gói</label>
                            <input type="text" name="ten_goi" id="edit_ten_goi" class="form-control" required maxlength="100">
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label fw-bold">Thời hạn</label>
                                <input type="number" name="thoi_han" id="edit_thoi_han" class="form-control" required min="1" max="24">
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label fw-bold">Giá</label>
                                <input type="number" name="gia" id="edit_gia" class="form-control" required min="0" max="100000000">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Số buổi PT</label>
                            <input type="number" name="so_buoi_pt" id="edit_so_buoi_pt" class="form-control" min="0" max="100">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Mô tả</label>
                            <textarea name="mo_ta" id="edit_mo_ta" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Trạng thái</label>
                            <select name="trang_thai" id="edit_trang_thai" class="form-select">
                                <option value="1">Đang bán</option>
                                <option value="0">Ngừng bán</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary">Cập nhật</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Form -->
    <form id="deleteForm" method="POST" style="display:none;">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="ma_goi" id="delete_ma_goi">
    </form>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    function editPackage(pkg) {
        document.getElementById('edit_ma_goi').value = pkg.ma_goi;
        document.getElementById('edit_ten_goi').value = pkg.ten_goi;
        document.getElementById('edit_thoi_han').value = pkg.thoi_han;
        document.getElementById('edit_gia').value = pkg.gia;
        document.getElementById('edit_so_buoi_pt').value = pkg.so_buoi_pt;
        document.getElementById('edit_mo_ta').value = pkg.mo_ta || '';
        document.getElementById('edit_trang_thai').value = pkg.trang_thai;
        new bootstrap.Modal(document.getElementById('editPackageModal')).show();
    }
    
    function deletePackage(id, name) {
        if(confirm('Xóa gói "' + name + '"?\n\nLưu ý: Chỉ có thể xóa gói chưa có hội viên nào sử dụng.')) {
            document.getElementById('delete_ma_goi').value = id;
            document.getElementById('deleteForm').submit();
        }
    }
    </script>
</body>
</html>
