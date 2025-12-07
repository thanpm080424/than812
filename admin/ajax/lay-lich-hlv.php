<?php
require_once '../../config/config.php';
require_once '../../includes/Database.php';
require_once '../../includes/helpers.php';

startSession();

if (!isLoggedIn() || !hasRole(['quan_tri', 'nhan_vien'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$db = new Database();
$trainerId = $_GET['trainer_id'] ?? 0;

if (!$trainerId) {
    echo json_encode(['error' => 'Missing trainer ID']);
    exit;
}

// Lấy lịch dạy của HLV
$schedules = $db->select("
    SELECT 
        ld.*,
        nd.ho_ten as ten_hoi_vien,
        DATE_FORMAT(ld.ngay_day, '%d/%m/%Y') as ngay_day_formatted,
        DATE_FORMAT(ld.gio_bat_dau, '%H:%i') as gio_bat_dau,
        DATE_FORMAT(ld.gio_ket_thuc, '%H:%i') as gio_ket_thuc
    FROM lich_day_pt ld
    INNER JOIN hoi_vien hv ON ld.ma_hoi_vien = hv.ma_hoi_vien
    INNER JOIN nguoi_dung nd ON hv.ma_nguoi_dung = nd.ma_nguoi_dung
    WHERE ld.ma_hlv = ?
    AND ld.ngay_day >= CURDATE() - INTERVAL 30 DAY
    ORDER BY ld.ngay_day DESC, ld.gio_bat_dau DESC
    LIMIT 50
", [$trainerId]);

// Error handling
if ($schedules === false || !is_array($schedules)) {
    $schedules = [];
}

// Format response
$response = [
    'success' => true,
    'schedules' => array_map(function($schedule) {
        return [
            'ngay_day' => $schedule['ngay_day_formatted'],
            'gio_bat_dau' => $schedule['gio_bat_dau'],
            'gio_ket_thuc' => $schedule['gio_ket_thuc'],
            'ten_hoi_vien' => $schedule['ten_hoi_vien'],
            'trang_thai' => $schedule['trang_thai']
        ];
    }, $schedules)
];

header('Content-Type: application/json');
echo json_encode($response);
