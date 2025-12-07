<?php
// DEBUG SCRIPT - Check HLV data immediately
require_once '../config/config.php';
require_once '../includes/Database.php';

$db = new Database();

echo "<!DOCTYPE html><html><head><meta charset='UTF-8'>";
echo "<style>body{font-family:Arial;padding:20px;background:#f5f5f5;} ";
echo ".box{background:white;padding:20px;margin:10px 0;border-radius:8px;box-shadow:0 2px 5px rgba(0,0,0,0.1);} ";
echo ".success{color:#28a745;font-weight:bold;} .error{color:#dc3545;font-weight:bold;} ";
echo ".info{color:#007bff;} h2{color:#333;border-bottom:2px solid #ffc107;padding-bottom:10px;} ";
echo "table{width:100%;border-collapse:collapse;margin:10px 0;} ";
echo "th,td{border:1px solid #ddd;padding:12px;text-align:left;} ";
echo "th{background:#ffc107;color:#2d3748;}</style></head><body>";

echo "<h1>🔍 DEBUG: Kiểm Tra HLV trong Database</h1>";

// ===== TEST 1: Check tables =====
echo "<div class='box'><h2>Test 1: Kiểm tra bảng tồn tại</h2>";
$tables = ['nguoi_dung', 'huan_luyen_vien'];
$allExist = true;
foreach ($tables as $table) {
    $check = $db->selectOne("SHOW TABLES LIKE '$table'");
    if ($check) {
        echo "<p class='success'>✓ Bảng '$table' tồn tại</p>";
    } else {
        echo "<p class='error'>✗ Bảng '$table' KHÔNG TỒN TẠI!</p>";
        $allExist = false;
    }
}
echo "</div>";

if (!$allExist) {
    echo "<div class='box'><p class='error'>❌ CRITICAL: Thiếu bảng! Cần import MonkeyGym.sql</p></div>";
    echo "</body></html>";
    exit;
}

// ===== TEST 2: Count records =====
echo "<div class='box'><h2>Test 2: Đếm số bản ghi</h2>";

$userCount = $db->selectOne("SELECT COUNT(*) as total FROM nguoi_dung WHERE vai_tro = 'huan_luyen_vien'");
$trainerCount = $db->selectOne("SELECT COUNT(*) as total FROM huan_luyen_vien");

$users = $userCount['total'] ?? 0;
$trainers = $trainerCount['total'] ?? 0;

echo "<p class='info'>👤 Users với vai_tro='huan_luyen_vien': <strong>$users</strong></p>";
echo "<p class='info'>🏋️ Records trong huan_luyen_vien: <strong>$trainers</strong></p>";

if ($users == 0 && $trainers == 0) {
    echo "<p class='error'>❌ DATABASE TRỐNG! Insert đã THẤT BẠI!</p>";
    echo "<p>Nguyên nhân có thể:</p>";
    echo "<ul>";
    echo "<li>Transaction bị rollback</li>";
    echo "<li>INSERT statement có lỗi</li>";
    echo "<li>Exception bị catch nhưng không log</li>";
    echo "</ul>";
} elseif ($users > 0 && $trainers == 0) {
    echo "<p class='error'>⚠️ User được tạo nhưng THIẾU trainer record!</p>";
} elseif ($users == 0 && $trainers > 0) {
    echo "<p class='error'>⚠️ Trainer record tồn tại nhưng THIẾU user!</p>";
} else {
    echo "<p class='success'>✓ Data tồn tại trong database!</p>";
}
echo "</div>";

// ===== TEST 3: Show raw data =====
if ($trainers > 0) {
    echo "<div class='box'><h2>Test 3: Dữ liệu trong huan_luyen_vien</h2>";
    $rawTrainers = $db->select("SELECT * FROM huan_luyen_vien ORDER BY ma_hlv DESC LIMIT 5");
    if ($rawTrainers && count($rawTrainers) > 0) {
        echo "<table>";
        echo "<tr><th>ma_hlv</th><th>ma_nguoi_dung</th><th>chuyen_mon</th><th>kinh_nghiem</th><th>trang_thai</th></tr>";
        foreach ($rawTrainers as $t) {
            echo "<tr>";
            echo "<td>" . $t['ma_hlv'] . "</td>";
            echo "<td>" . $t['ma_nguoi_dung'] . "</td>";
            echo "<td>" . ($t['chuyen_mon'] ?? 'NULL') . "</td>";
            echo "<td>" . ($t['kinh_nghiem'] ?? 'NULL') . "</td>";
            echo "<td>" . ($t['trang_thai'] == 1 ? '✓ Active' : '✗ Inactive') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    echo "</div>";
}

// ===== TEST 4: Show users =====
if ($users > 0) {
    echo "<div class='box'><h2>Test 4: Users với vai_tro HLV</h2>";
    $rawUsers = $db->select("SELECT ma_nguoi_dung, ho_ten, email, vai_tro FROM nguoi_dung WHERE vai_tro = 'huan_luyen_vien' ORDER BY ma_nguoi_dung DESC LIMIT 5");
    if ($rawUsers && count($rawUsers) > 0) {
        echo "<table>";
        echo "<tr><th>ma_nguoi_dung</th><th>ho_ten</th><th>email</th><th>vai_tro</th></tr>";
        foreach ($rawUsers as $u) {
            echo "<tr>";
            echo "<td>" . $u['ma_nguoi_dung'] . "</td>";
            echo "<td>" . htmlspecialchars($u['ho_ten']) . "</td>";
            echo "<td>" . htmlspecialchars($u['email']) . "</td>";
            echo "<td>" . $u['vai_tro'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    echo "</div>";
}

// ===== TEST 5: Test JOIN =====
if ($users > 0 && $trainers > 0) {
    echo "<div class='box'><h2>Test 5: Test JOIN (Simple)</h2>";
    $joined = $db->select("
        SELECT 
            hlv.ma_hlv,
            hlv.ma_nguoi_dung as hlv_user_id,
            nd.ma_nguoi_dung as nd_user_id,
            nd.ho_ten,
            nd.email,
            hlv.chuyen_mon
        FROM huan_luyen_vien hlv
        INNER JOIN nguoi_dung nd ON hlv.ma_nguoi_dung = nd.ma_nguoi_dung
        ORDER BY hlv.ma_hlv DESC
    ");
    
    if ($joined === false) {
        echo "<p class='error'>✗ JOIN FAILED! Query có lỗi!</p>";
    } elseif (empty($joined)) {
        echo "<p class='error'>✗ JOIN trả về EMPTY! ma_nguoi_dung không match!</p>";
        echo "<p>Check xem ma_nguoi_dung trong huan_luyen_vien có khớp với nguoi_dung không</p>";
    } else {
        echo "<p class='success'>✓ JOIN thành công! Found " . count($joined) . " records</p>";
        echo "<table>";
        echo "<tr><th>ma_hlv</th><th>HLV user_id</th><th>ND user_id</th><th>ho_ten</th><th>email</th><th>chuyen_mon</th></tr>";
        foreach ($joined as $j) {
            $match = ($j['hlv_user_id'] == $j['nd_user_id']) ? '✓' : '✗';
            echo "<tr>";
            echo "<td>" . $j['ma_hlv'] . "</td>";
            echo "<td>" . $j['hlv_user_id'] . "</td>";
            echo "<td>" . $j['nd_user_id'] . " $match</td>";
            echo "<td>" . htmlspecialchars($j['ho_ten']) . "</td>";
            echo "<td>" . htmlspecialchars($j['email']) . "</td>";
            echo "<td>" . htmlspecialchars($j['chuyen_mon'] ?? '-') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    echo "</div>";
    
    // ===== TEST 6: Test FULL QUERY =====
    echo "<div class='box'><h2>Test 6: Test Full Query (Từ trang HLV)</h2>";
    $fullQuery = $db->select("
        SELECT 
            hlv.ma_hlv,
            hlv.ma_nguoi_dung,
            hlv.chuyen_mon,
            hlv.kinh_nghiem,
            hlv.bang_cap,
            hlv.trang_thai,
            nd.ho_ten,
            nd.email,
            nd.so_dien_thoai,
            COUNT(DISTINCT ld.ma_lich) as so_buoi_day,
            AVG(dg.diem_so) as diem_trung_binh
        FROM huan_luyen_vien hlv
        INNER JOIN nguoi_dung nd ON hlv.ma_nguoi_dung = nd.ma_nguoi_dung
        LEFT JOIN lich_day_pt ld ON hlv.ma_hlv = ld.ma_hlv
        LEFT JOIN danh_gia_hlv dg ON hlv.ma_hlv = dg.ma_hlv
        GROUP BY hlv.ma_hlv, hlv.ma_nguoi_dung, hlv.chuyen_mon, hlv.kinh_nghiem, 
                 hlv.bang_cap, hlv.trang_thai, nd.ho_ten, nd.email, nd.so_dien_thoai
        ORDER BY nd.ho_ten ASC
    ");
    
    if ($fullQuery === false) {
        echo "<p class='error'>✗✗✗ FULL QUERY FAILED! Đây là nguyên nhân!</p>";
        echo "<p class='error'>Có thể do:</p>";
        echo "<ul>";
        echo "<li>GROUP BY clause không tương thích (MySQL ONLY_FULL_GROUP_BY)</li>";
        echo "<li>LEFT JOIN với bảng không tồn tại (lich_day_pt, danh_gia_hlv)</li>";
        echo "</ul>";
        
        // Test without GROUP BY
        echo "<p>Thử query đơn giản hơn:</p>";
        $simple = $db->select("
            SELECT hlv.ma_hlv, nd.ho_ten
            FROM huan_luyen_vien hlv
            INNER JOIN nguoi_dung nd ON hlv.ma_nguoi_dung = nd.ma_nguoi_dung
        ");
        if ($simple && count($simple) > 0) {
            echo "<p class='success'>✓ Query đơn giản WORKS! Vấn đề là GROUP BY hoặc LEFT JOIN</p>";
        }
        
    } elseif (empty($fullQuery)) {
        echo "<p class='error'>✗ FULL QUERY trả về EMPTY!</p>";
    } else {
        echo "<p class='success'>✓✓✓ FULL QUERY WORKS! Found " . count($fullQuery) . " trainers</p>";
        echo "<p class='info'>→ Query không có vấn đề! Có thể là browser cache!</p>";
        echo "<table>";
        echo "<tr><th>ma_hlv</th><th>ho_ten</th><th>email</th><th>chuyen_mon</th><th>trang_thai</th></tr>";
        foreach ($fullQuery as $t) {
            echo "<tr>";
            echo "<td>" . $t['ma_hlv'] . "</td>";
            echo "<td>" . htmlspecialchars($t['ho_ten']) . "</td>";
            echo "<td>" . htmlspecialchars($t['email']) . "</td>";
            echo "<td>" . htmlspecialchars($t['chuyen_mon'] ?? '-') . "</td>";
            echo "<td>" . ($t['trang_thai'] == 1 ? '✓ Active' : '✗ Inactive') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    echo "</div>";
}

// ===== CONCLUSION =====
echo "<div class='box' style='background:#fff3cd;border-left:4px solid #ffc107;'>";
echo "<h2>🎯 Kết Luận & Giải Pháp</h2>";

if ($users == 0 && $trainers == 0) {
    echo "<h3 class='error'>❌ VẤN ĐỀ: Database không có data</h3>";
    echo "<p><strong>Nguyên nhân:</strong> INSERT thất bại (dù có flash message)</p>";
    echo "<p><strong>Giải pháp:</strong></p>";
    echo "<ol>";
    echo "<li>Check file Database.php - phương thức insert()</li>";
    echo "<li>Check transaction có commit không</li>";
    echo "<li>Thêm debug log trong phần INSERT</li>";
    echo "<li>Thử insert thủ công trong phpMyAdmin</li>";
    echo "</ol>";
} elseif (isset($fullQuery) && $fullQuery !== false && count($fullQuery) > 0) {
    echo "<h3 class='success'>✓ VẤN ĐỀ: Browser Cache!</h3>";
    echo "<p><strong>Data TỒN TẠI</strong> trong database và <strong>QUERY WORKS</strong>!</p>";
    echo "<p><strong>Giải pháp:</strong></p>";
    echo "<ol>";
    echo "<li><strong>CTRL + SHIFT + R</strong> (hard refresh)</li>";
    echo "<li>Hoặc clear browser cache</li>";
    echo "<li>Hoặc thử incognito mode</li>";
    echo "</ol>";
    echo "<p class='info'>→ Vào lại trang: <a href='huan-luyen-vien.php' style='color:#007bff;'>huan-luyen-vien.php</a></p>";
} elseif (isset($fullQuery) && $fullQuery === false) {
    echo "<h3 class='error'>❌ VẤN ĐỀ: Query có lỗi!</h3>";
    echo "<p><strong>Nguyên nhân:</strong> GROUP BY hoặc LEFT JOIN</p>";
    echo "<p><strong>Giải pháp:</strong></p>";
    echo "<ol>";
    echo "<li>Deploy file huan-luyen-vien.php đã fix</li>";
    echo "<li>Check bảng lich_day_pt và danh_gia_hlv tồn tại</li>";
    echo "<li>Check MySQL mode (ONLY_FULL_GROUP_BY)</li>";
    echo "</ol>";
} else {
    echo "<h3 class='error'>❌ VẤN ĐỀ: JOIN không match!</h3>";
    echo "<p><strong>Nguyên nhân:</strong> ma_nguoi_dung không khớp giữa 2 bảng</p>";
    echo "<p><strong>Giải pháp:</strong></p>";
    echo "<ol>";
    echo "<li>Check dữ liệu trong Test 3 và Test 4</li>";
    echo "<li>Verify ma_nguoi_dung match</li>";
    echo "<li>Fix foreign key nếu cần</li>";
    echo "</ol>";
}

echo "</div>";

echo "<div class='box' style='background:#d1ecf1;border-left:4px solid #0dcaf0;'>";
echo "<h3>📋 Next Steps:</h3>";
echo "<ol>";
echo "<li>Đọc kết luận ở trên</li>";
echo "<li>Thực hiện giải pháp được đề xuất</li>";
echo "<li>Hard refresh: <kbd>Ctrl+Shift+R</kbd></li>";
echo "<li>Vào lại: <a href='huan-luyen-vien.php'>huan-luyen-vien.php</a></li>";
echo "</ol>";
echo "</div>";

echo "</body></html>";
?>