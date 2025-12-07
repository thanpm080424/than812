<?php
session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/XuLyOAuth.php';

// Nếu đã đăng nhập, chuyển đến dashboard
if (isset($_SESSION['user_id'])) {
    $vaiTro = $_SESSION['vai_tro'] ?? 'Member';
    chuyenDenDashboard($vaiTro);
}

$db = new Database();
$cauHinhOAuth = new CauHinhOAuth($db);

// Kiểm tra Google và Facebook có được bật không
$batGoogle = $cauHinhOAuth->daKichHoat('google');
$batFacebook = $cauHinhOAuth->daKichHoat('facebook');

$duongDanGoogle = '';
$duongDanFacebook = '';

if ($batGoogle) {
    $cauHinhGoogle = $cauHinhOAuth->layNhaCungCap('google');
    $google = new GoogleOAuth($cauHinhGoogle);
    $duongDanGoogle = $google->layDuongDanXacThuc();
}

if ($batFacebook) {
    $cauHinhFacebook = $cauHinhOAuth->layNhaCungCap('facebook');
    $facebook = new FacebookOAuth($cauHinhFacebook);
    $duongDanFacebook = $facebook->layDuongDanXacThuc();
}

// Xử lý đăng nhập thông thường
$thongBaoLoi = $_SESSION['thong_bao_loi'] ?? '';
$thongBaoThanhCong = $_SESSION['thong_bao_thanh_cong'] ?? '';
unset($_SESSION['thong_bao_loi'], $_SESSION['thong_bao_thanh_cong']);

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['dang_nhap'])) {
    $tenDangNhap = trim($_POST['ten_dang_nhap'] ?? '');
    $matKhau = $_POST['mat_khau'] ?? '';
    
    if (empty($tenDangNhap) || empty($matKhau)) {
        $thongBaoLoi = 'Vui lòng nhập đầy đủ thông tin!';
    } else {
        $nguoiDung = $db->selectOne("
            SELECT * 
            FROM nguoi_dung
            WHERE ten_dang_nhap = ? AND trang_thai = 1
        ", [$tenDangNhap]);
        
        if ($nguoiDung && password_verify($matKhau, $nguoiDung['mat_khau'])) {
            // Map vai_tro từ tiếng Việt sang tiếng Anh
            $vaiTroMap = [
                'quan_tri' => 'Admin',
                'nhan_vien' => 'Staff',
                'huan_luyen_vien' => 'Trainer',
                'hoi_vien' => 'Member'
            ];
            $vaiTro = $vaiTroMap[$nguoiDung['vai_tro']] ?? 'Member';
            
            // Đăng nhập thành công
            $_SESSION['user_id'] = $nguoiDung['ma_nguoi_dung'];
            $_SESSION['vai_tro'] = $vaiTro;
            $_SESSION['ten_dang_nhap'] = $nguoiDung['ten_dang_nhap'];
            $_SESSION['ho_ten'] = $nguoiDung['ho_ten'];
            
            // Cập nhật lần đăng nhập cuối
            $db->execute("
                UPDATE nguoi_dung SET lan_dang_nhap_cuoi = NOW() 
                WHERE ma_nguoi_dung = ?
            ", [$nguoiDung['ma_nguoi_dung']]);
            
            chuyenDenDashboard($vaiTro);
        } else {
            $thongBaoLoi = 'Tên đăng nhập hoặc mật khẩu không đúng!';
        }
    }
}

function chuyenDenDashboard($vaiTro) {
    switch ($vaiTro) {
        case 'Admin':
            header('Location: ../admin/dashboard.php');
            break;
        case 'Staff':
            header('Location: ../staff/dashboard.php');
            break;
        case 'Trainer':
            header('Location: ../trainer/dashboard.php');
            break;
        case 'Member':
            header('Location: ../member/dashboard.php');
            break;
        default:
            header('Location: login.php');
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng Nhập - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .khung-dang-nhap {
            background: white;
            border-radius: 20px;
            box-shadow: 0 15px 50px rgba(0,0,0,0.2);
            overflow: hidden;
            max-width: 900px;
            width: 100%;
            display: flex;
        }
        .phan-trai {
            background: linear-gradient(135deg, #FDB750 0%, #FFA93E 100%);
            padding: 50px;
            flex: 1;
            color: #2d3748;
        }
        .phan-trai h2 {
            font-size: 2.5rem;
            font-weight: bold;
            margin-bottom: 20px;
        }
        .phan-trai .tinh-nang {
            margin-top: 30px;
        }
        .phan-trai .tinh-nang li {
            margin: 15px 0;
            display: flex;
            align-items: center;
        }
        .phan-trai .tinh-nang i {
            margin-right: 10px;
            font-size: 1.2rem;
        }
        .phan-phai {
            padding: 50px;
            flex: 1;
        }
        .phan-phai h3 {
            margin-bottom: 30px;
            color: #2d3748;
        }
        .form-control {
            padding: 12px 15px;
            border-radius: 10px;
            border: 1px solid #ddd;
        }
        .form-control:focus {
            border-color: #FFA93E;
            box-shadow: 0 0 0 0.2rem rgba(255, 169, 62, 0.25);
        }
        .nut-dang-nhap {
            background: linear-gradient(135deg, #FDB750 0%, #FFA93E 100%);
            color: white;
            padding: 12px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            width: 100%;
            transition: all 0.3s;
        }
        .nut-dang-nhap:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 169, 62, 0.4);
            color: white;
        }
        .phan-cach {
            text-align: center;
            margin: 25px 0;
            position: relative;
        }
        .phan-cach span {
            background: white;
            padding: 0 15px;
            color: #999;
            position: relative;
            z-index: 1;
        }
        .phan-cach::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 1px;
            background: #ddd;
        }
        .nut-oauth {
            display: flex;
            gap: 10px;
        }
        .nut-google {
            flex: 1;
            background: white;
            border: 1px solid #ddd;
            padding: 12px;
            border-radius: 10px;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            transition: all 0.3s;
            text-decoration: none;
            color: #333;
        }
        .nut-google:hover {
            background: #f8f9fa;
            border-color: #DB4437;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(219, 68, 55, 0.2);
            color: #333;
        }
        .nut-google img {
            width: 20px;
            height: 20px;
        }
        .nut-facebook {
            flex: 1;
            background: #1877F2;
            color: white;
            border: none;
            padding: 12px;
            border-radius: 10px;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            transition: all 0.3s;
            text-decoration: none;
        }
        .nut-facebook:hover {
            background: #145dbf;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(24, 119, 242, 0.3);
            color: white;
        }
        .nut-facebook i {
            font-size: 20px;
        }
        .hop-demo {
            background: #e7f3ff;
            border-radius: 10px;
            padding: 15px;
            margin-top: 20px;
            font-size: 0.9rem;
        }
        .hop-demo strong {
            display: block;
            margin-bottom: 10px;
            color: #0066cc;
        }
        .hop-demo div {
            margin: 5px 0;
        }
        .hop-demo code {
            background: white;
            padding: 2px 6px;
            border-radius: 3px;
            color: #d63384;
        }
    </style>
</head>
<body>
    <div class="khung-dang-nhap">
        <!-- Phần Trái -->
        <div class="phan-trai">
            <h2>🏋️ MONKEY GYM</h2>
            <p class="lead">Hệ thống quản lý phòng gym hiện đại</p>
            
            <ul class="tinh-nang list-unstyled">
                <li><i class="fas fa-check-circle"></i> Quản lý hội viên thông minh</li>
                <li><i class="fas fa-check-circle"></i> Điểm danh bằng QR Code</li>
                <li><i class="fas fa-check-circle"></i> Báo cáo chi tiết</li>
                <li><i class="fas fa-check-circle"></i> Giao diện thân thiện</li>
            </ul>
        </div>
        
        <!-- Phần Phải -->
        <div class="phan-phai">
            <h3>Đăng Nhập</h3>
            
            <?php if ($thongBaoLoi): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?php echo htmlspecialchars($thongBaoLoi); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            
            <?php if ($thongBaoThanhCong): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <?php echo htmlspecialchars($thongBaoThanhCong); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            
            <!-- Nút OAuth -->
            <?php if ($batGoogle || $batFacebook): ?>
            <div class="nut-oauth mb-3">
                <?php if ($batGoogle): ?>
                <a href="<?php echo htmlspecialchars($duongDanGoogle); ?>" class="nut-google">
                    <svg width="20" height="20" viewBox="0 0 48 48">
                        <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                        <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                        <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
                        <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
                    </svg>
                    Google
                </a>
                <?php endif; ?>
                
                <?php if ($batFacebook): ?>
                <a href="<?php echo htmlspecialchars($duongDanFacebook); ?>" class="nut-facebook">
                    <i class="fab fa-facebook-f"></i>
                    Facebook
                </a>
                <?php endif; ?>
            </div>
            
            <div class="phan-cach">
                <span>hoặc đăng nhập bằng email</span>
            </div>
            <?php endif; ?>
            
            <!-- Form Đăng Nhập Thông Thường -->
            <form method="POST" autocomplete="off">
                <div class="mb-3">
                    <label class="form-label">Tên đăng nhập</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-user"></i></span>
                        <input type="text" name="ten_dang_nhap" class="form-control" 
                               placeholder="admin" autocomplete="off" required>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Mật khẩu</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" name="mat_khau" class="form-control" 
                               placeholder="••••••" autocomplete="off" required>
                    </div>
                </div>
                
                <div class="mb-3 form-check">
                    <input type="checkbox" class="form-check-input" id="ghi_nho">
                    <label class="form-check-label" for="ghi_nho">Ghi nhớ đăng nhập</label>
                </div>
                
                <button type="submit" name="dang_nhap" class="nut-dang-nhap">
                    <i class="fas fa-sign-in-alt me-2"></i> Đăng Nhập
                </button>
            </form>
            
            <div class="text-center mt-3">
                <a href="quen-mat-khau.php" class="text-decoration-none">Quên mật khẩu?</a>
            </div>
            
            <!-- Tài Khoản Demo -->
            <div class="hop-demo">
                <strong>Tài khoản demo:</strong>
                <div>Admin: <code>admin / password</code></div>
                <div>Nhân viên: <code>nhanvien01 / password</code></div>
                <div>HLV: <code>hlv01 / password</code></div>
                <div>Hội viên: <code>hoivien01 / password</code></div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
