<?php
/**
 * Các Class Xử Lý Đăng Nhập OAuth
 * Hỗ trợ Google và Facebook
 */

/**
 * Class Cấu Hình OAuth
 */
class CauHinhOAuth {
    private $db;
    private $nhaCungCap = [];
    
    public function __construct($db) {
        $this->db = $db;
        $this->taiNhaCungCap();
    }
    
    /**
     * Tải danh sách nhà cung cấp OAuth từ database
     */
    private function taiNhaCungCap() {
        $ketQua = $this->db->select("
            SELECT * FROM nha_cung_cap_oauth WHERE trang_thai = 1
        ");
        
        if ($ketQua && is_array($ketQua)) {
            foreach ($ketQua as $ncc) {
                $this->nhaCungCap[$ncc['ten_ncc']] = $ncc;
            }
        }
    }
    
    /**
     * Lấy thông tin cấu hình của nhà cung cấp
     */
    public function layNhaCungCap($ten) {
        return $this->nhaCungCap[$ten] ?? null;
    }
    
    /**
     * Lấy tất cả nhà cung cấp đang hoạt động
     */
    public function layTatCaNhaCungCap() {
        return $this->nhaCungCap;
    }
    
    /**
     * Kiểm tra nhà cung cấp có được kích hoạt không
     */
    public function daKichHoat($ten) {
        return isset($this->nhaCungCap[$ten]);
    }
}

/**
 * Class Xử Lý Google OAuth
 */
class GoogleOAuth {
    private $maKhachHang;
    private $maBiMat;
    private $duongDanTraVe;
    
    public function __construct($cauHinh) {
        $this->maKhachHang = $cauHinh['ma_khach_hang'];
        $this->maBiMat = $cauHinh['ma_bi_mat'];
        $this->duongDanTraVe = $cauHinh['duong_dan_tra_ve'];
    }
    
    /**
     * Tạo đường dẫn xác thực Google
     */
    public function layDuongDanXacThuc($state = null) {
        $thamSo = [
            'client_id' => $this->maKhachHang,
            'redirect_uri' => $this->duongDanTraVe,
            'response_type' => 'code',
            'scope' => 'email profile',
            'access_type' => 'offline',
            'prompt' => 'consent'
        ];
        
        if ($state) {
            $thamSo['state'] = $state;
        }
        
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($thamSo);
    }
    
    /**
     * Đổi mã xác thực lấy access token
     */
    public function layMaTruyCapFromMaXacThuc($maXacThuc) {
        $url = 'https://oauth2.googleapis.com/token';
        
        $thamSo = [
            'code' => $maXacThuc,
            'client_id' => $this->maKhachHang,
            'client_secret' => $this->maBiMat,
            'redirect_uri' => $this->duongDanTraVe,
            'grant_type' => 'authorization_code'
        ];
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($thamSo));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $phanHoi = curl_exec($ch);
        $maLoi = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($maLoi == 200) {
            return json_decode($phanHoi, true);
        }
        
        return false;
    }
    
    /**
     * Lấy thông tin người dùng từ Google
     */
    public function layThongTinNguoiDung($maTruyCapGoogle) {
        $url = 'https://www.googleapis.com/oauth2/v2/userinfo';
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $maTruyCapGoogle
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $phanHoi = curl_exec($ch);
        $maLoi = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($maLoi == 200) {
            return json_decode($phanHoi, true);
        }
        
        return false;
    }
}

/**
 * Class Xử Lý Facebook OAuth
 */
class FacebookOAuth {
    private $maUngDung;
    private $maBiMat;
    private $duongDanTraVe;
    
    public function __construct($cauHinh) {
        $this->maUngDung = $cauHinh['ma_khach_hang'];
        $this->maBiMat = $cauHinh['ma_bi_mat'];
        $this->duongDanTraVe = $cauHinh['duong_dan_tra_ve'];
    }
    
    /**
     * Tạo đường dẫn xác thực Facebook
     */
    public function layDuongDanXacThuc($state = null) {
        $thamSo = [
            'client_id' => $this->maUngDung,
            'redirect_uri' => $this->duongDanTraVe,
            'scope' => 'email,public_profile',
            'response_type' => 'code'
        ];
        
        if ($state) {
            $thamSo['state'] = $state;
        }
        
        return 'https://www.facebook.com/v18.0/dialog/oauth?' . http_build_query($thamSo);
    }
    
    /**
     * Đổi mã xác thực lấy access token
     */
    public function layMaTruyCapFromMaXacThuc($maXacThuc) {
        $url = 'https://graph.facebook.com/v18.0/oauth/access_token';
        
        $thamSo = [
            'client_id' => $this->maUngDung,
            'client_secret' => $this->maBiMat,
            'redirect_uri' => $this->duongDanTraVe,
            'code' => $maXacThuc
        ];
        
        $ch = curl_init($url . '?' . http_build_query($thamSo));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $phanHoi = curl_exec($ch);
        $maLoi = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($maLoi == 200) {
            return json_decode($phanHoi, true);
        }
        
        return false;
    }
    
    /**
     * Lấy thông tin người dùng từ Facebook
     */
    public function layThongTinNguoiDung($maTruyCapFacebook) {
        $url = 'https://graph.facebook.com/v18.0/me';
        
        $thamSo = [
            'fields' => 'id,name,email,picture',
            'access_token' => $maTruyCapFacebook
        ];
        
        $ch = curl_init($url . '?' . http_build_query($thamSo));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $phanHoi = curl_exec($ch);
        $maLoi = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($maLoi == 200) {
            return json_decode($phanHoi, true);
        }
        
        return false;
    }
}

/**
 * Class Quản Lý Kết Nối OAuth
 */
class QuanLyOAuth {
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * Tìm người dùng theo nhà cung cấp OAuth
     */
    public function timNguoiDungTheoNhaCungCap($tenNCC, $idNguoiDungNCC) {
        return $this->db->selectOne("
            SELECT 
                kn.*,
                nd.*
            FROM ket_noi_oauth kn
            INNER JOIN nguoi_dung nd ON kn.ma_nguoi_dung = nd.ma_nguoi_dung
            INNER JOIN nha_cung_cap_oauth ncc ON kn.ma_ncc = ncc.ma_ncc
            WHERE ncc.ten_ncc = ? AND kn.id_nguoi_dung_ncc = ?
        ", [$tenNCC, $idNguoiDungNCC]);
    }
    
    /**
     * Tìm kết nối theo email và nhà cung cấp (MỚI)
     */
    public function timKetNoiTheoEmailVaNCC($nhaCungCap, $emailNCC) {
        $stmt = $this->db->prepare("
            SELECT kn.* 
            FROM ket_noi_oauth kn
            INNER JOIN nha_cung_cap_oauth ncc ON kn.ma_ncc = ncc.ma_ncc
            WHERE ncc.ten_ncc = ? AND kn.email_ncc = ?
        ");
        $stmt->execute([$nhaCungCap, $emailNCC]);
        return $stmt->fetch();
    }
    
    /**
     * Cập nhật token cho kết nối hiện có (MỚI)
     */
    public function capNhatToken($maKetNoi, $duLieuToken) {
        $maTruyCap = $duLieuToken['access_token'] ?? '';
        $maLamMoi = $duLieuToken['refresh_token'] ?? null;
        $hetHanToken = null;
        
        if (isset($duLieuToken['expires_in'])) {
            $hetHanToken = date('Y-m-d H:i:s', time() + $duLieuToken['expires_in']);
        }
        
        $stmt = $this->db->prepare("
            UPDATE ket_noi_oauth 
            SET 
                ma_truy_cap = ?,
                ma_lam_moi = ?,
                het_han_token = ?,
                lan_dang_nhap_cuoi = NOW()
            WHERE ma_ket_noi = ?
        ");
        
        return $stmt->execute([
            $maTruyCap,
            $maLamMoi,
            $hetHanToken,
            $maKetNoi
        ]);
    }
    
    /**
     * Lưu hoặc cập nhật kết nối OAuth
     */
    public function luuKetNoi($maNguoiDung, $tenNCC, $idNguoiDungNCC, $emailNCC, $duLieuToken) {
        // Lấy ID nhà cung cấp
        $ncc = $this->db->selectOne("
            SELECT ma_ncc FROM nha_cung_cap_oauth WHERE ten_ncc = ?
        ", [$tenNCC]);
        
        if (!$ncc) {
            throw new Exception("Không tìm thấy nhà cung cấp: $tenNCC");
        }
        
        $maNCC = $ncc['ma_ncc'];
        
        // Kiểm tra kết nối đã tồn tại chưa
        $ketNoiHienTai = $this->db->selectOne("
            SELECT ma_ket_noi FROM ket_noi_oauth 
            WHERE ma_nguoi_dung = ? AND ma_ncc = ?
        ", [$maNguoiDung, $maNCC]);
        
        $hetHan = null;
        if (isset($duLieuToken['expires_in'])) {
            $hetHan = date('Y-m-d H:i:s', time() + $duLieuToken['expires_in']);
        }
        
        if ($ketNoiHienTai) {
            // Cập nhật kết nối hiện tại
            $this->db->update("
                UPDATE ket_noi_oauth SET
                    id_nguoi_dung_ncc = ?,
                    email_ncc = ?,
                    ma_truy_cap = ?,
                    ma_lam_moi = ?,
                    het_han_token = ?,
                    lan_dang_nhap_cuoi = NOW()
                WHERE ma_ket_noi = ?
            ", [
                $idNguoiDungNCC,
                $emailNCC,
                $duLieuToken['access_token'],
                $duLieuToken['refresh_token'] ?? null,
                $hetHan,
                $ketNoiHienTai['ma_ket_noi']
            ]);
            
            return $ketNoiHienTai['ma_ket_noi'];
        } else {
            // Tạo kết nối mới
            return $this->db->insert("
                INSERT INTO ket_noi_oauth 
                (ma_nguoi_dung, ma_ncc, id_nguoi_dung_ncc, email_ncc, 
                 ma_truy_cap, ma_lam_moi, het_han_token, du_lieu_ncc)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ", [
                $maNguoiDung,
                $maNCC,
                $idNguoiDungNCC,
                $emailNCC,
                $duLieuToken['access_token'],
                $duLieuToken['refresh_token'] ?? null,
                $hetHan,
                json_encode($duLieuToken)
            ]);
        }
    }
    
    /**
     * Lấy danh sách kết nối OAuth của người dùng
     */
    public function layKetNoiCuaNguoiDung($maNguoiDung) {
        return $this->db->select("
            SELECT 
                kn.*,
                ncc.ten_ncc,
                ncc.ma_khach_hang
            FROM ket_noi_oauth kn
            INNER JOIN nha_cung_cap_oauth ncc ON kn.ma_ncc = ncc.ma_ncc
            WHERE kn.ma_nguoi_dung = ?
        ", [$maNguoiDung]);
    }
    
    /**
     * Xóa kết nối OAuth
     */
    public function xoaKetNoi($maKetNoi) {
        $stmt = $this->db->prepare("
            DELETE FROM ket_noi_oauth WHERE ma_ket_noi = ?
        ");
        return $stmt->execute([$maKetNoi]);
    }
}
?>
