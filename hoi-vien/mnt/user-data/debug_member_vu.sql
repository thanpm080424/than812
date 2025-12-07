-- ================================================
-- DEBUG: Check-in Issue for Member "vu"
-- Email: oscarqfjilesax853@hotmail.com
-- ================================================

-- Bước 1: Tìm thông tin hội viên
SELECT 
    hv.ma_hoi_vien,
    nd.ho_ten,
    nd.email,
    hv.ma_qr as 'QR Code'
FROM hoi_vien hv
INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung
WHERE nd.email = 'oscarqfjilesax853@hotmail.com';

-- Nếu không tìm thấy, thử search by tên:
-- SELECT * FROM nguoi_dung WHERE ho_ten LIKE '%vu%';

-- ================================================
-- Bước 2: Check gói tập của member này
-- ================================================

-- Thay [MA_HOI_VIEN] bằng ma_hoi_vien từ query trên
SELECT 
    dk.ma_dang_ky,
    dk.ma_hoi_vien,
    gt.ten_goi,
    dk.trang_thai as 'Trạng thái gói',
    dk.ngay_bat_dau as 'Ngày bắt đầu',
    dk.ngay_ket_thuc as 'Ngày kết thúc',
    DATEDIFF(dk.ngay_ket_thuc, CURDATE()) as 'Còn (ngày)',
    CASE 
        WHEN dk.ngay_ket_thuc < CURDATE() THEN '❌ ĐÃ HẾT HẠN'
        WHEN dk.trang_thai = 'cho_thanh_toan' THEN '⚠️ CHƯA THANH TOÁN'
        WHEN dk.trang_thai = 'dang_hoat_dong' THEN '✅ ĐANG HOẠT ĐỘNG'
        ELSE 'Khác'
    END as 'Tình trạng'
FROM dang_ky_goi dk
INNER JOIN goi_tap gt ON dk.ma_goi = gt.ma_goi
WHERE dk.ma_hoi_vien = [MA_HOI_VIEN]
ORDER BY dk.ngay_dang_ky DESC;

-- ================================================
-- Bước 3: Check thanh toán
-- ================================================

SELECT 
    tt.ma_thanh_toan,
    tt.so_tien,
    tt.phuong_thuc,
    tt.trang_thai as 'Trạng thái TT',
    tt.ngay_thanh_toan,
    dk.ma_dang_ky
FROM thanh_toan tt
INNER JOIN dang_ky_goi dk ON tt.ma_dang_ky = dk.ma_dang_ky
WHERE dk.ma_hoi_vien = [MA_HOI_VIEN]
ORDER BY tt.ngay_thanh_toan DESC;

-- ================================================
-- GIẢI PHÁP NHANH
-- ================================================

-- Nếu gói tập có status 'cho_thanh_toan' và đã thực sự thanh toán:

-- Option 1: Active gói tập thủ công
UPDATE dang_ky_goi 
SET trang_thai = 'dang_hoat_dong' 
WHERE ma_dang_ky = [MA_DANG_KY];

-- Option 2: Tạo thanh toán mới (nếu chưa có)
INSERT INTO thanh_toan (ma_dang_ky, ma_hoi_vien, so_tien, phuong_thuc, trang_thai, ngay_thanh_toan)
VALUES ([MA_DANG_KY], [MA_HOI_VIEN], [SO_TIEN], 'tien_mat', 'thanh_cong', NOW());

-- Sau đó update gói tập
UPDATE dang_ky_goi 
SET trang_thai = 'dang_hoat_dong' 
WHERE ma_dang_ky = [MA_DANG_KY];

-- ================================================
-- Verify sau khi fix
-- ================================================

-- Query này phải return 1 row:
SELECT 
    dk.*,
    gt.ten_goi,
    'Gói này sẽ được chấp nhận cho check-in' as Note
FROM dang_ky_goi dk
INNER JOIN goi_tap gt ON dk.ma_goi = gt.ma_goi
WHERE dk.ma_hoi_vien = [MA_HOI_VIEN]
AND dk.trang_thai IN ('dang_hoat_dong', 'cho_thanh_toan')
AND dk.ngay_ket_thuc >= CURDATE();

-- Nếu query trên return 0 rows:
-- → Member THỰC SỰ không có gói tập hợp lệ
-- → Cần đăng ký gói mới hoặc gia hạn
