<?php
/**
 * XỬ LÝ CALLBACK LIÊN KẾT OAUTH
 * Xử lý khi user nhấn "Liên kết" từ trang profile và OAuth provider callback về
 */

session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/XuLyOAuth.php';

// QUAN TRỌNG: Kiểm tra user đã đăng nhập chưa
if (!isset($_SESSION['user_id'])) {
    $_SESSION['thong_bao_loi'] = "Bạn cần đăng nhập trước khi liên kết tài khoản!";
    header('Location: login.php');
    exit;
}

$maNguoiDung = $_SESSION['user_id'];

// Lấy nhà cung cấp từ URL
$nhaCungCap = $_GET['ncc'] ?? '';
$maXacThuc = $_GET['code'] ?? '';
$loi = $_GET['error'] ?? '';
$state = $_GET['state'] ?? '';

// Kiểm tra nếu user hủy
if ($loi === 'access_denied') {
    $_SESSION['thong_bao_loi'] = "Liên kết bị hủy bởi người dùng.";
    header('Location: lien-ket-oauth.php');
    exit;
}

// Kiểm tra state để xác nhận đây là liên kết (không phải đăng nhập)
if ($state !== 'lien_ket') {
    $_SESSION['thong_bao_loi'] = "Yêu cầu không hợp lệ.";
    header('Location: lien-ket-oauth.php');
    exit;
}

// Kiểm tra nhà cung cấp hợp lệ
if (!in_array($nhaCungCap, ['google', 'facebook'])) {
    $_SESSION['thong_bao_loi'] = "Nhà cung cấp không hợp lệ.";
    header('Location: lien-ket-oauth.php');
    exit;
}

// Kiểm tra có mã xác thực không
if (empty($maXacThuc)) {
    $_SESSION['thong_bao_loi'] = "Không nhận được mã xác thực.";
    header('Location: lien-ket-oauth.php');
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
    
    // KIỂM TRA: Email này đã được liên kết với tài khoản khác chưa?
    $ketNoiHienCo = $quanLyOAuth->timKetNoiTheoEmailVaNCC($nhaCungCap, $emailNCC);
    
    if ($ketNoiHienCo) {
        // Email đã được liên kết với tài khoản khác
        if ($ketNoiHienCo['ma_nguoi_dung'] != $maNguoiDung) {
            $tenNCC = ($nhaCungCap === 'google') ? 'Google' : 'Facebook';
            throw new Exception("Email $tenNCC này đã được liên kết với một tài khoản gym khác!");
        } else {
            // Đã liên kết với chính tài khoản này rồi
            $tenNCC = ($nhaCungCap === 'google') ? 'Google' : 'Facebook';
            $_SESSION['thong_bao_thanh_cong'] = "Tài khoản của bạn đã liên kết với $tenNCC trước đó!";
            header('Location: lien-ket-oauth.php');
            exit;
        }
    }
    
    // KIỂM TRA: User này đã liên kết nhà cung cấp này chưa?
    $cacKetNoiHienTai = $quanLyOAuth->layKetNoiCuaNguoiDung($maNguoiDung);
    foreach ($cacKetNoiHienTai as $kn) {
        if ($kn['ma_ncc'] === $nhaCungCap) {
            $tenNCC = ($nhaCungCap === 'google') ? 'Google' : 'Facebook';
            throw new Exception("Bạn đã liên kết với $tenNCC bằng email khác rồi. Vui lòng hủy liên kết cũ trước!");
        }
    }
    
    // LƯU KẾT NỐI MỚI
    $quanLyOAuth->luuKetNoi(
        $maNguoiDung,
        $nhaCungCap,
        $idNguoiDungNCC,
        $emailNCC,
        $duLieuToken
    );
    
    $tenNCC = ($nhaCungCap === 'google') ? 'Google' : 'Facebook';
    $_SESSION['thong_bao_thanh_cong'] = "Liên kết với $tenNCC thành công!<br>"
        . "Bây giờ bạn có thể đăng nhập bằng $tenNCC.";
    
    header('Location: lien-ket-oauth.php');
    exit;
    
} catch (Exception $e) {
    $_SESSION['thong_bao_loi'] = "Lỗi: " . $e->getMessage();
    header('Location: lien-ket-oauth.php');
    exit;
}
