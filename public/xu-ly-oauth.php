<?php
/**
 * XỬ LÝ ĐĂNG NHẬP OAUTH - PHIÊN BẢN MỚI
 * Chỉ cho phép đăng nhập nếu tài khoản đã liên kết OAuth trước
 * Không tự động tạo tài khoản hoặc liên kết
 */

session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/XuLyOAuth.php';

// Lấy nhà cung cấp từ URL
$nhaCungCap = $_GET['ncc'] ?? '';
$maXacThuc = $_GET['code'] ?? '';
$loi = $_GET['error'] ?? '';

// Kiểm tra nếu user hủy đăng nhập
if ($loi === 'access_denied') {
    $_SESSION['thong_bao_loi'] = "Đăng nhập bị hủy bởi người dùng.";
    header('Location: dang-nhap-oauth-tiengviet.php');
    exit;
}

// Kiểm tra nhà cung cấp hợp lệ
if (!in_array($nhaCungCap, ['google', 'facebook'])) {
    $_SESSION['thong_bao_loi'] = "Nhà cung cấp không hợp lệ.";
    header('Location: dang-nhap-oauth-tiengviet.php');
    exit;
}

// Kiểm tra có mã xác thực không
if (empty($maXacThuc)) {
    $_SESSION['thong_bao_loi'] = "Không nhận được mã xác thực.";
    header('Location: dang-nhap-oauth-tiengviet.php');
    exit;
}

try {
    $db = new Database();
    $cauHinhOAuth = new CauHinhOAuth($db);
    $quanLyOAuth = new QuanLyOAuth($db);
    
    // Lấy thông tin cấu hình
    $cauHinh = $cauHinhOAuth->layNhaCungCap($nhaCungCap);
    if (!$cauHinh || $cauHinh['trang_thai'] != 1) {
        throw new Exception("Nhà cung cấp '$nhaCungCap' chưa được kích hoạt.");
    }
    
    // Khởi tạo OAuth handler tương ứng
    if ($nhaCungCap === 'google') {
        $oauthHandler = new GoogleOAuth($cauHinh);
    } else {
        $oauthHandler = new FacebookOAuth($cauHinh);
    }
    
    // Lấy access token
    $duLieuToken = $oauthHandler->layMaTruyCapFromMaXacThuc($maXacThuc);
    if (!$duLieuToken) {
        throw new Exception("Không thể lấy mã truy cập từ $nhaCungCap.");
    }
    
    // Lấy thông tin người dùng từ OAuth provider
    $thongTinNguoiDung = $oauthHandler->layThongTinNguoiDung($duLieuToken['access_token']);
    if (!$thongTinNguoiDung) {
        throw new Exception("Không thể lấy thông tin người dùng từ $nhaCungCap.");
    }
    
    $emailNCC = $thongTinNguoiDung['email'] ?? null;
    $idNguoiDungNCC = $thongTinNguoiDung['id'];
    $hoTen = $thongTinNguoiDung['name'] ?? '';
    
    if (empty($emailNCC)) {
        throw new Exception("Email không được cung cấp bởi $nhaCungCap. Vui lòng cho phép quyền truy cập email.");
    }
    
    // LOGIC MỚI: Kiểm tra kết nối đã tồn tại chưa
    $ketNoiHienTai = $quanLyOAuth->timKetNoiTheoEmailVaNCC($nhaCungCap, $emailNCC);
    
    if (!$ketNoiHienTai) {
        // CHƯA LIÊN KẾT
        $tenNCC = ($nhaCungCap === 'google') ? 'Google' : 'Facebook';
        $_SESSION['thong_bao_loi'] = "Tài khoản chưa được liên kết với $tenNCC!<br>"
            . "Vui lòng đăng nhập bằng tên đăng nhập/mật khẩu,<br>"
            . "sau đó vào Profile để liên kết tài khoản $tenNCC.";
        header('Location: dang-nhap-oauth-tiengviet.php');
        exit;
    }
    
    // ĐÃ LIÊN KẾT → Cho phép đăng nhập
    $maNguoiDung = $ketNoiHienTai['ma_nguoi_dung'];
    
    // Cập nhật token và thời gian đăng nhập cuối
    $quanLyOAuth->capNhatToken(
        $ketNoiHienTai['ma_ket_noi'],
        $duLieuToken
    );
    
    // Lấy thông tin người dùng từ database
    $stmt = $db->prepare("
        SELECT * 
        FROM nguoi_dung
        WHERE ma_nguoi_dung = ?
    ");
    $stmt->execute([$maNguoiDung]);
    $nguoiDung = $stmt->fetch();
    
    if (!$nguoiDung) {
        throw new Exception("Không tìm thấy thông tin người dùng.");
    }
    
    // Map vai_tro từ tiếng Việt sang tiếng Anh
    $vaiTroMap = [
        'quan_tri' => 'Admin',
        'nhan_vien' => 'Staff',
        'huan_luyen_vien' => 'Trainer',
        'hoi_vien' => 'Member'
    ];
    $vaiTro = $vaiTroMap[$nguoiDung['vai_tro']] ?? 'Member';
    
    // Lưu thông tin vào session
    $_SESSION['user_id'] = $nguoiDung['ma_nguoi_dung'];
    $_SESSION['vai_tro'] = $vaiTro;
    $_SESSION['ten_dang_nhap'] = $nguoiDung['ten_dang_nhap'];
    $_SESSION['ho_ten'] = $nguoiDung['ho_ten'];
    
    // Lưu thông báo thành công
    $tenNCC = ($nhaCungCap === 'google') ? 'Google' : 'Facebook';
    $_SESSION['thong_bao_thanh_cong'] = "Đăng nhập thành công bằng $tenNCC!";
    
    // Chuyển hướng theo vai trò
    chuyenDenDashboard($vaiTro);
    
} catch (Exception $e) {
    $_SESSION['thong_bao_loi'] = "Lỗi: " . $e->getMessage();
    header('Location: dang-nhap-oauth-tiengviet.php');
    exit;
}

/**
 * Chuyển hướng đến dashboard tương ứng với vai trò
 */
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
            header('Location: ../public/login.php');
    }
    exit;
}
