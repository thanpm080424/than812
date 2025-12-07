<?php
/**
 * TRANG LIÊN KẾT OAUTH
 * Member vào đây để liên kết/hủy liên kết tài khoản Google/Facebook
 */

session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/XuLyOAuth.php';

// Kiểm tra đăng nhập
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$db = new Database();
$cauHinhOAuth = new CauHinhOAuth($db);
$quanLyOAuth = new QuanLyOAuth($db);

$maNguoiDung = $_SESSION['user_id'];
$hoTen = $_SESSION['ho_ten'] ?? '';

// Lấy danh sách kết nối hiện tại
$cacKetNoi = $quanLyOAuth->layKetNoiCuaNguoiDung($maNguoiDung);

// Tạo mảng trạng thái liên kết
$trangThaiLienKet = [
    'google' => null,
    'facebook' => null
];

foreach ($cacKetNoi as $ketNoi) {
    $trangThaiLienKet[$ketNoi['ma_ncc']] = $ketNoi;
}

// Xử lý hủy liên kết
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['huy_lien_ket'])) {
    $nhaCungCap = $_POST['nha_cung_cap'] ?? '';
    
    if ($trangThaiLienKet[$nhaCungCap]) {
        $quanLyOAuth->xoaKetNoi($trangThaiLienKet[$nhaCungCap]['ma_ket_noi']);
        $_SESSION['thong_bao_thanh_cong'] = "Đã hủy liên kết với " . ucfirst($nhaCungCap) . "!";
        header('Location: lien-ket-oauth.php');
        exit;
    }
}

// Lấy cấu hình OAuth và tạo redirect_uri cho liên kết
$googleConfig = $cauHinhOAuth->layNhaCungCap('google');
$facebookConfig = $cauHinhOAuth->layNhaCungCap('facebook');

// Tạo URL liên kết với redirect_uri riêng cho liên kết
$googleOAuth = null;
$facebookOAuth = null;

if ($googleConfig) {
    $googleConfig['duong_dan_tra_ve'] = 'http://localhost/MonkeyGym_Full/public/xu-ly-lien-ket.php?ncc=google';
    $googleOAuth = new GoogleOAuth($googleConfig);
}

if ($facebookConfig) {
    $facebookConfig['duong_dan_tra_ve'] = 'http://localhost/MonkeyGym_Full/public/xu-ly-lien-ket.php?ncc=facebook';
    $facebookOAuth = new FacebookOAuth($facebookConfig);
}

$urlLienKetGoogle = $googleOAuth ? $googleOAuth->layDuongDanXacThuc('lien_ket') : null;
$urlLienKetFacebook = $facebookOAuth ? $facebookOAuth->layDuongDanXacThuc('lien_ket') : null;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Liên Kết Tài Khoản - Monkey Gym</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 40px 0;
        }
        .khung-lien-ket {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
        }
        .tieu-de {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        .noi-dung {
            padding: 40px;
        }
        .the-oauth {
            border: 2px solid #e0e0e0;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            transition: all 0.3s;
        }
        .the-oauth:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .the-oauth.da-lien-ket {
            border-color: #28a745;
            background: #f0fff4;
        }
        .the-oauth.chua-lien-ket {
            border-color: #ffc107;
            background: #fffdf0;
        }
        .logo-oauth {
            font-size: 48px;
            margin-bottom: 15px;
        }
        .logo-oauth.google {
            color: #db4437;
        }
        .logo-oauth.facebook {
            color: #1877f2;
        }
        .trang-thai {
            display: inline-block;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
        }
        .trang-thai.da-lien-ket {
            background: #28a745;
            color: white;
        }
        .trang-thai.chua-lien-ket {
            background: #ffc107;
            color: #333;
        }
        .nut-lien-ket {
            padding: 12px 30px;
            border-radius: 25px;
            font-weight: 600;
            border: none;
            transition: all 0.3s;
        }
        .nut-lien-ket.google {
            background: #db4437;
            color: white;
        }
        .nut-lien-ket.google:hover {
            background: #c1351d;
            transform: translateY(-2px);
        }
        .nut-lien-ket.facebook {
            background: #1877f2;
            color: white;
        }
        .nut-lien-ket.facebook:hover {
            background: #0d5dbd;
            transform: translateY(-2px);
        }
        .nut-huy {
            padding: 8px 20px;
            border-radius: 20px;
            background: #dc3545;
            color: white;
            border: none;
            font-size: 14px;
        }
        .nut-huy:hover {
            background: #c82333;
        }
        .thong-tin-lien-ket {
            margin-top: 15px;
            padding: 15px;
            background: white;
            border-radius: 10px;
            font-size: 14px;
        }
        .thong-tin-lien-ket i {
            color: #28a745;
            margin-right: 8px;
        }
        .alert {
            border-radius: 15px;
        }
        .nut-quay-lai {
            display: inline-block;
            padding: 10px 25px;
            background: #6c757d;
            color: white;
            border-radius: 20px;
            text-decoration: none;
            transition: all 0.3s;
        }
        .nut-quay-lai:hover {
            background: #5a6268;
            color: white;
            transform: translateY(-2px);
        }
    </style>
</head>
<body>
    <div class="khung-lien-ket">
        <div class="tieu-de">
            <h2><i class="fas fa-link"></i> Liên Kết Tài Khoản</h2>
            <p class="mb-0">Xin chào, <?= htmlspecialchars($hoTen) ?>!</p>
        </div>
        
        <div class="noi-dung">
            <?php if (isset($_SESSION['thong_bao_thanh_cong'])): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle"></i>
                    <?= $_SESSION['thong_bao_thanh_cong'] ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['thong_bao_thanh_cong']); ?>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['thong_bao_loi'])): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-triangle"></i>
                    <?= $_SESSION['thong_bao_loi'] ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['thong_bao_loi']); ?>
            <?php endif; ?>
            
            <div class="mb-4">
                <h5><i class="fas fa-info-circle text-primary"></i> Lợi Ích Khi Liên Kết</h5>
                <ul>
                    <li>Đăng nhập nhanh chóng chỉ với 1 cú nhấp chuột</li>
                    <li>Không cần nhớ mật khẩu</li>
                    <li>Bảo mật cao với xác thực 2 lớp</li>
                    <li>Vẫn có thể đăng nhập bằng tên đăng nhập/mật khẩu như thường</li>
                </ul>
            </div>
            
            <!-- GOOGLE -->
            <div class="the-oauth <?= $trangThaiLienKet['google'] ? 'da-lien-ket' : 'chua-lien-ket' ?>">
                <div class="row align-items-center">
                    <div class="col-md-2 text-center">
                        <div class="logo-oauth google">
                            <i class="fab fa-google"></i>
                        </div>
                    </div>
                    <div class="col-md-7">
                        <h5>Google</h5>
                        <span class="trang-thai <?= $trangThaiLienKet['google'] ? 'da-lien-ket' : 'chua-lien-ket' ?>">
                            <?= $trangThaiLienKet['google'] ? 'Đã liên kết' : 'Chưa liên kết' ?>
                        </span>
                        
                        <?php if ($trangThaiLienKet['google']): ?>
                            <div class="thong-tin-lien-ket">
                                <div><i class="fas fa-envelope"></i> <?= htmlspecialchars($trangThaiLienKet['google']['email_ncc']) ?></div>
                                <div class="mt-2 text-muted">
                                    <small>
                                        <i class="far fa-clock"></i> 
                                        Liên kết lúc: <?= date('d/m/Y H:i', strtotime($trangThaiLienKet['google']['ngay_lien_ket'])) ?>
                                    </small>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-3 text-end">
                        <?php if ($trangThaiLienKet['google']): ?>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="nha_cung_cap" value="google">
                                <button type="submit" name="huy_lien_ket" class="nut-huy"
                                        onclick="return confirm('Bạn có chắc muốn hủy liên kết với Google?')">
                                    <i class="fas fa-unlink"></i> Hủy liên kết
                                </button>
                            </form>
                        <?php elseif ($urlLienKetGoogle): ?>
                            <a href="<?= $urlLienKetGoogle ?>" class="nut-lien-ket google">
                                <i class="fas fa-link"></i> Liên kết ngay
                            </a>
                        <?php else: ?>
                            <button class="nut-lien-ket google" disabled>
                                <i class="fas fa-ban"></i> Chưa cấu hình
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- FACEBOOK -->
            <div class="the-oauth <?= $trangThaiLienKet['facebook'] ? 'da-lien-ket' : 'chua-lien-ket' ?>">
                <div class="row align-items-center">
                    <div class="col-md-2 text-center">
                        <div class="logo-oauth facebook">
                            <i class="fab fa-facebook"></i>
                        </div>
                    </div>
                    <div class="col-md-7">
                        <h5>Facebook</h5>
                        <span class="trang-thai <?= $trangThaiLienKet['facebook'] ? 'da-lien-ket' : 'chua-lien-ket' ?>">
                            <?= $trangThaiLienKet['facebook'] ? 'Đã liên kết' : 'Chưa liên kết' ?>
                        </span>
                        
                        <?php if ($trangThaiLienKet['facebook']): ?>
                            <div class="thong-tin-lien-ket">
                                <div><i class="fas fa-envelope"></i> <?= htmlspecialchars($trangThaiLienKet['facebook']['email_ncc']) ?></div>
                                <div class="mt-2 text-muted">
                                    <small>
                                        <i class="far fa-clock"></i> 
                                        Liên kết lúc: <?= date('d/m/Y H:i', strtotime($trangThaiLienKet['facebook']['ngay_lien_ket'])) ?>
                                    </small>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-3 text-end">
                        <?php if ($trangThaiLienKet['facebook']): ?>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="nha_cung_cap" value="facebook">
                                <button type="submit" name="huy_lien_ket" class="nut-huy"
                                        onclick="return confirm('Bạn có chắc muốn hủy liên kết với Facebook?')">
                                    <i class="fas fa-unlink"></i> Hủy liên kết
                                </button>
                            </form>
                        <?php elseif ($urlLienKetFacebook): ?>
                            <a href="<?= $urlLienKetFacebook ?>" class="nut-lien-ket facebook">
                                <i class="fas fa-link"></i> Liên kết ngay
                            </a>
                        <?php else: ?>
                            <button class="nut-lien-ket facebook" disabled>
                                <i class="fas fa-ban"></i> Chưa cấu hình
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <div class="mt-4 text-center">
                <a href="../member/profile.php" class="nut-quay-lai">
                    <i class="fas fa-arrow-left"></i> Quay lại Profile
                </a>
            </div>
            
            <div class="mt-4 p-3 bg-light rounded">
                <h6><i class="fas fa-shield-alt text-warning"></i> Lưu Ý Bảo Mật</h6>
                <ul class="mb-0 small">
                    <li>Chỉ liên kết với email Google/Facebook của chính bạn</li>
                    <li>Một email chỉ có thể liên kết với một tài khoản gym</li>
                    <li>Bạn có thể hủy liên kết bất cứ lúc nào</li>
                    <li>Sau khi hủy liên kết, bạn vẫn đăng nhập được bằng tên đăng nhập/mật khẩu</li>
                </ul>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
