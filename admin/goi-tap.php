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

// Xử lý thêm gói tập
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add') {
        try {
            $data = [
                'ten_goi' => sanitize($_POST['ten_goi']),
                'thoi_han' => (int)$_POST['thoi_han'],
                'gia' => (float)$_POST['gia'],
                'so_buoi_pt' => (int)$_POST['so_buoi_pt'],
                'mo_ta' => sanitize($_POST['mo_ta']),
                'trang_thai' => 1
            ];
            
            // Build proper INSERT SQL with prepared statement
            $sql = "INSERT INTO goi_tap (ten_goi, thoi_han, gia, so_buoi_pt, mo_ta, trang_thai) 
                    VALUES (?, ?, ?, ?, ?, ?)";
            
            $params = [
                $data['ten_goi'],
                $data['thoi_han'],
                $data['gia'],
                $data['so_buoi_pt'],
                $data['mo_ta'],
                $data['trang_thai']
            ];
            
            // Execute insert and get new ID
            $result = $db->insert($sql, $params);
            
            if ($result !== false && $result > 0) {
                setFlash('success', 'Thêm gói tập thành công!');
            } else {
                setFlash('danger', 'Lỗi: Không thể thêm gói tập. Vui lòng thử lại.');
            }
            
            redirect('admin/goi-tap.php');
        } catch (Exception $e) {
            error_log("Insert exception: " . $e->getMessage());
            setFlash('danger', 'Lỗi: ' . $e->getMessage());
            redirect('admin/goi-tap.php');
        }
    }
    
    if ($_POST['action'] === 'edit') {
        try {
            $data = [
                'ten_goi' => sanitize($_POST['ten_goi']),
                'thoi_han' => (int)$_POST['thoi_han'],
                'gia' => (float)$_POST['gia'],
                'so_buoi_pt' => (int)$_POST['so_buoi_pt'],
                'mo_ta' => sanitize($_POST['mo_ta']),
                'trang_thai' => (int)$_POST['trang_thai']
            ];
            
            // Build proper SQL query with prepared statement
            $sql = "UPDATE goi_tap SET 
                    ten_goi = ?, 
                    thoi_han = ?, 
                    gia = ?, 
                    so_buoi_pt = ?, 
                    mo_ta = ?, 
                    trang_thai = ? 
                    WHERE ma_goi = ?";
            
            $params = [
                $data['ten_goi'],
                $data['thoi_han'],
                $data['gia'],
                $data['so_buoi_pt'],
                $data['mo_ta'],
                $data['trang_thai'],
                $_POST['ma_goi']
            ];
            
            // Execute update and get affected rows
            $result = $db->update($sql, $params);
            
            // Verify update was successful
            if ($result !== false && $result > 0) {
                setFlash('success', 'Cập nhật gói tập thành công!');
            } else if ($result === 0) {
                // Query succeeded but no rows changed (data identical)
                setFlash('info', 'Không có thay đổi nào (dữ liệu giống với bản gốc).');
            } else {
                // Query failed
                setFlash('danger', 'Lỗi cập nhật. Vui lòng thử lại.');
            }
            
            redirect('admin/goi-tap.php');
        } catch (Exception $e) {
            error_log("Update exception: " . $e->getMessage());
            setFlash('danger', 'Lỗi: ' . $e->getMessage());
            redirect('admin/goi-tap.php');
        }
    }
    
    if ($_POST['action'] === 'delete') {
        try {
            // Check if package is in use before deletion
            $check = $db->select("SELECT COUNT(*) as count FROM dang_ky_goi WHERE ma_goi = ? AND trang_thai IN ('dang_hoat_dong', 'sap_het_han')", [$_POST['ma_goi']]);
            
            if ($check[0]['count'] > 0) {
                setFlash('warning', 'Không thể xóa! Còn ' . $check[0]['count'] . ' hội viên đang sử dụng gói này.');
            } else {
                // Build proper DELETE SQL with prepared statement
                $sql = "DELETE FROM goi_tap WHERE ma_goi = ?";
                $params = [$_POST['ma_goi']];
                
                // Execute delete and check result
                $result = $db->delete($sql, $params);
                
                if ($result !== false && $result > 0) {
                    setFlash('success', 'Xóa gói tập thành công!');
                } else if ($result === 0) {
                    setFlash('warning', 'Không tìm thấy gói tập để xóa.');
                } else {
                    setFlash('danger', 'Lỗi: Không thể xóa gói tập.');
                }
            }
            redirect('admin/goi-tap.php');
        } catch (Exception $e) {
            error_log("Delete exception: " . $e->getMessage());
            setFlash('danger', 'Lỗi: ' . $e->getMessage());
            redirect('admin/goi-tap.php');
        }
    }
}

// Lấy danh sách gói tập
$packages = $db->select("
    SELECT 
        gt.*,
        COUNT(DISTINCT dk.ma_dang_ky) as so_hoi_vien
    FROM goi_tap gt
    LEFT JOIN dang_ky_goi dk ON gt.ma_goi = dk.ma_goi AND dk.trang_thai != 'huy'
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
    <title>Quản lý Gói tập - Monkey Gym</title>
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
        .package-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: all 0.3s;
            height: 100%;
            position: relative;
        }
        .package-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        }
        .package-popular {
            border: 3px solid #ffc107;
        }
        .popular-badge {
            position: absolute;
            top: -15px;
            right: 20px;
            background: #ffc107;
            color: #2d3748;
            padding: 5px 20px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 12px;
        }
        .price {
            font-size: 2.5rem;
            font-weight: bold;
            color: #ffc107;
        }
        .badge-inactive {
            position: absolute;
            top: 10px;
            left: 10px;
            background: #dc3545;
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 11px;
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
                <small class="text-muted">Quản Trị Viên</small>
            </div>
            
            <nav class="nav flex-column">
                <a class="nav-link" href="bang-dieu-khien.php">
                    <i class="fas fa-home me-2"></i> Dashboard
                </a>
                <a class="nav-link" href="hoi-vien.php">
                    <i class="fas fa-users me-2"></i> Hội viên
                </a>
                <a class="nav-link active" href="goi-tap.php">
                    <i class="fas fa-box me-2"></i> Gói tập
                </a>
                <a class="nav-link" href="thanh-toan.php">
                    <i class="fas fa-money-bill-wave me-2"></i> Thanh toán
                </a>
                <a class="nav-link" href="diem-danh.php">
                    <i class="fas fa-clipboard-check me-2"></i> Điểm danh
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
            <h2><i class="fas fa-box me-2"></i> Gói Tập</h2>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addPackageModal">
                <i class="fas fa-plus me-2"></i> Thêm gói mới
            </button>
        </div>
        
        <!-- Packages Grid -->
        <div class="row">
            <?php if (empty($packages)): ?>
            <div class="col-12">
                <div class="alert alert-info text-center">
                    <i class="fas fa-inbox fa-3x mb-3"></i>
                    <p>Chưa có gói tập nào. Hãy thêm gói đầu tiên!</p>
                </div>
            </div>
            <?php else: ?>
            <?php foreach ($packages as $index => $pkg): ?>
            <div class="col-md-4 mb-4">
                <div class="package-card <?php echo $index == 1 ? 'package-popular' : ''; ?>">
                    <?php if (!$pkg['trang_thai']): ?>
                    <div class="badge-inactive">NGỪNG BÁN</div>
                    <?php endif; ?>
                    
                    <?php if ($index == 1 && $pkg['trang_thai']): ?>
                    <div class="popular-badge">
                        <i class="fas fa-star me-1"></i> PHỔ BIẾN
                    </div>
                    <?php endif; ?>
                    
                    <div class="text-center mb-4">
                        <h3><?php echo htmlspecialchars($pkg['ten_goi']); ?></h3>
                        <div class="price">
                            <?php echo formatCurrency($pkg['gia']); ?>
                        </div>
                        <p class="text-muted">
                            <i class="fas fa-clock me-1"></i>
                            <?php echo $pkg['thoi_han']; ?> tháng
                        </p>
                    </div>
                    
                    <div class="mb-4">
                        <p class="text-muted"><?php echo htmlspecialchars($pkg['mo_ta']); ?></p>
                    </div>
                    
                    <div class="mb-4">
                        <p class="mb-2"><strong>Quyền lợi:</strong></p>
                        <p class="mb-1">
                            <i class="fas fa-check-circle text-success me-2"></i>
                            Sử dụng đầy đủ thiết bị tập luyện
                        </p>
                        <p class="mb-1">
                            <i class="fas fa-check-circle text-success me-2"></i>
                            Tham gia lớp tập nhóm miễn phí
                        </p>
                        <?php if ($pkg['so_buoi_pt'] > 0): ?>
                        <p class="mb-1">
                            <i class="fas fa-check-circle text-success me-2"></i>
                            <?php echo $pkg['so_buoi_pt']; ?> buổi PT miễn phí
                        </p>
                        <?php endif; ?>
                        <p class="mb-1">
                            <i class="fas fa-check-circle text-success me-2"></i>
                            Tủ đồ cá nhân
                        </p>
                        <?php if ($pkg['thoi_han'] >= 6): ?>
                        <p class="mb-1">
                            <i class="fas fa-check-circle text-success me-2"></i>
                            Tặng áo tập thể thao
                        </p>
                        <?php endif; ?>
                    </div>
                    
                    <div class="border-top pt-3 mt-auto">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <small class="text-muted">Đã đăng ký:</small>
                            <strong class="text-primary"><?php echo $pkg['so_hoi_vien']; ?> người</strong>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button class="btn btn-warning btn-sm" onclick='editPackage(<?php echo json_encode($pkg, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                <i class="fas fa-edit me-2"></i> Chỉnh sửa
                            </button>
                            <button class="btn btn-danger btn-sm" onclick="deletePackage(<?php echo $pkg['ma_goi']; ?>, '<?php echo htmlspecialchars($pkg['ten_goi'], ENT_QUOTES); ?>')">
                                <i class="fas fa-trash me-2"></i> Xóa
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Modal Thêm Gói Tập -->
    <div class="modal fade" id="addPackageModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-plus me-2"></i> Thêm Gói Tập Mới</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="add">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Tên gói tập <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="ten_goi" required 
                                   placeholder="VD: Gói 6 tháng">
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Thời hạn (tháng) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="thoi_han" required min="1" value="1">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Giá (VNĐ) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="gia" required min="0" step="1000" value="500000">
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Số buổi PT miễn phí</label>
                            <input type="number" class="form-control" name="so_buoi_pt" min="0" value="0">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Mô tả</label>
                            <textarea class="form-control" name="mo_ta" rows="3" 
                                      placeholder="Mô tả chi tiết về gói tập..."></textarea>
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
    
    <!-- Modal Sửa Gói Tập -->
    <div class="modal fade" id="editPackageModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i> Chỉnh Sửa Gói Tập</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="ma_goi" id="edit_ma_goi">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Tên gói tập <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="ten_goi" id="edit_ten_goi" required>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Thời hạn (tháng) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="thoi_han" id="edit_thoi_han" required min="1">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Giá (VNĐ) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control" name="gia" id="edit_gia" required min="0" step="1000">
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Số buổi PT miễn phí</label>
                            <input type="number" class="form-control" name="so_buoi_pt" id="edit_so_buoi_pt" min="0">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Mô tả</label>
                            <textarea class="form-control" name="mo_ta" id="edit_mo_ta" rows="3"></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Trạng thái</label>
                            <select class="form-select" name="trang_thai" id="edit_trang_thai">
                                <option value="1">Đang bán</option>
                                <option value="0">Ngừng bán</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i> Cập nhật
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Form ẩn để xóa -->
    <form id="deleteForm" method="POST" action="" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="ma_goi" id="delete_ma_goi">
    </form>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    function editPackage(pkg) {
        try {
            console.log('editPackage called with:', pkg);
            
            // Verify all required elements exist
            const requiredIds = ['edit_ma_goi', 'edit_ten_goi', 'edit_thoi_han', 'edit_gia', 'edit_so_buoi_pt', 'edit_mo_ta', 'edit_trang_thai'];
            for (let id of requiredIds) {
                if (!document.getElementById(id)) {
                    throw new Error('Missing element: ' + id);
                }
            }
            
            // Populate form fields
            document.getElementById('edit_ma_goi').value = pkg.ma_goi;
            document.getElementById('edit_ten_goi').value = pkg.ten_goi;
            document.getElementById('edit_thoi_han').value = pkg.thoi_han;
            document.getElementById('edit_gia').value = pkg.gia;
            document.getElementById('edit_so_buoi_pt').value = pkg.so_buoi_pt || 0;
            document.getElementById('edit_mo_ta').value = pkg.mo_ta || '';
            document.getElementById('edit_trang_thai').value = pkg.trang_thai;
            
            console.log('Form fields populated successfully');
            
            // Show modal
            const modalElement = document.getElementById('editPackageModal');
            if (!modalElement) {
                throw new Error('Modal element not found');
            }
            
            const modal = new bootstrap.Modal(modalElement);
            modal.show();
            console.log('Modal shown successfully');
            
        } catch (error) {
            console.error('Error in editPackage:', error);
            alert('Lỗi: ' + error.message + '\n\nVui lòng mở Console (F12) để xem chi tiết.');
        }
    }
    
    function deletePackage(maGoi, tenGoi) {
        if (confirm('Bạn có chắc chắn muốn xóa gói "' + tenGoi + '"?\n\nLưu ý: Chỉ có thể xóa nếu không có hội viên nào đang sử dụng.')) {
            document.getElementById('delete_ma_goi').value = maGoi;
            document.getElementById('deleteForm').submit();
        }
    }
    </script>
</body>
</html>
