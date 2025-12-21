<?php
/**
 * Standardized Admin Sidebar Component
 * MonkeyGym Management System
 * 
 * COMPLETE MENU ORDER:
 * 1. Tổng quan (Dashboard)
 * 2. Hội viên (Members)
 * 3. Gói tập (Packages)
 * 4. Điểm danh (Check-in)
 * 5. Thanh toán (Payment)
 * 6. HLV (Trainers) ← ALWAYS VISIBLE
 * 7. Nhân viên (Staff) ← ADMIN ONLY
 * 8. Báo cáo (Reports) ← ADMIN ONLY
 * 9. Đăng xuất (Logout)
 */

// Get current page for active highlighting
$currentPage = basename($_SERVER['PHP_SELF']);

// Role display names
$roleNames = [
    'quan_tri' => 'Quản trị viên',
    'nhan_vien' => 'Nhân viên',
    'huan_luyen_vien' => 'Huấn luyện viên'
];

$roleName = $roleNames[$user['vai_tro']] ?? 'Unknown';

// Generate avatar initials
$nameParts = explode(' ', $user['ho_ten']);
$initials = strtoupper(mb_substr($nameParts[0], 0, 1, 'UTF-8'));
if (count($nameParts) > 1) {
    $initials .= strtoupper(mb_substr(end($nameParts), 0, 1, 'UTF-8'));
}
?>
<style>
    body { background: #f5f7fa; }
    
    /* Sidebar */
    .sidebar {
        background: linear-gradient(180deg, #2d3748 0%, #1a202c 100%);
        min-height: 100vh;
        width: 250px;
        position: fixed;
        top: 0;
        left: 0;
        color: white;
        box-shadow: 2px 0 10px rgba(0,0,0,0.1);
        z-index: 1000;
    }
    
    .sidebar-header {
        padding: 25px;
        text-align: center;
        border-bottom: 1px solid rgba(255,255,255,0.1);
    }
    
    .sidebar-header h4 {
        margin: 0;
        font-size: 24px;
        font-weight: bold;
        color: #ffc107;
    }
    
    .sidebar-header small {
        color: rgba(255,255,255,0.6);
        font-size: 12px;
    }
    
    /* User Profile */
    .user-profile {
        padding: 20px;
        text-align: center;
        border-bottom: 1px solid rgba(255,255,255,0.1);
    }
    
    .user-avatar {
        width: 60px;
        height: 60px;
        background: #ffc107;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto 10px;
        font-size: 24px;
        font-weight: bold;
        color: #2d3748;
    }
    
    .user-name {
        font-weight: 600;
        margin-bottom: 5px;
        color: white;
    }
    
    .user-role {
        font-size: 12px;
        color: rgba(255,255,255,0.6);
    }
    
    /* Navigation */
    .sidebar-nav {
        padding: 15px;
    }
    
    .nav-link {
        color: rgba(255,255,255,0.8);
        padding: 12px 15px;
        border-radius: 8px;
        margin-bottom: 5px;
        display: flex;
        align-items: center;
        text-decoration: none;
        transition: all 0.3s;
    }
    
    .nav-link:hover {
        background: rgba(255,255,255,0.1);
        color: white;
        transform: translateX(5px);
    }
    
    .nav-link.active {
        background: #ffc107;
        color: #2d3748;
        font-weight: 600;
    }
    
    .nav-link i {
        width: 20px;
        margin-right: 10px;
    }
    
    .nav-divider {
        border: 0;
        border-top: 1px solid rgba(255,255,255,0.1);
        margin: 10px 0;
    }
    
    /* Main Content */
    .main-content {
        margin-left: 250px;
        padding: 30px;
        min-height: 100vh;
    }
    
    /* Responsive */
    @media (max-width: 768px) {
        .sidebar {
            transform: translateX(-250px);
        }
        .main-content {
            margin-left: 0;
        }
        .sidebar.show {
            transform: translateX(0);
        }
    }
</style>

<div class="sidebar">
    <!-- Header -->
    <div class="sidebar-header">
        <h4>🐒 MONKEY GYM</h4>
        <small>Hệ thống quản lý</small>
    </div>
    
    <!-- User Profile -->
    <div class="user-profile">
        <div class="user-avatar">
            <?= htmlspecialchars($initials) ?>
        </div>
        <div class="user-name"><?= htmlspecialchars($user['ho_ten']) ?></div>
        <div class="user-role"><?= htmlspecialchars($roleName) ?></div>
    </div>
    
    <!-- Navigation Menu -->
    <div class="sidebar-nav">
        <!-- 1. Tổng quan -->
        <a class="nav-link <?= ($currentPage == 'bang-dieu-khien.php') ? 'active' : '' ?>" 
           href="bang-dieu-khien.php">
            <i class="fas fa-home"></i> Tổng quan
        </a>
        
        <!-- 2. Hội viên -->
        <a class="nav-link <?= in_array($currentPage, ['hoi-vien.php', 'them-hoi-vien.php', 'xem-hoi-vien.php']) ? 'active' : '' ?>" 
           href="hoi-vien.php">
            <i class="fas fa-users"></i> Hội viên
        </a>
        
        <!-- 3. Gói tập -->
        <a class="nav-link <?= ($currentPage == 'goi-tap.php') ? 'active' : '' ?>" 
           href="goi-tap.php">
            <i class="fas fa-box"></i> Gói tập
        </a>
        
        <!-- 4. Điểm danh -->
        <a class="nav-link <?= ($currentPage == 'diem-danh.php') ? 'active' : '' ?>" 
           href="diem-danh.php">
            <i class="fas fa-qrcode"></i> Điểm danh
        </a>
        
        <!-- 5. Thanh toán -->
        <a class="nav-link <?= ($currentPage == 'thanh-toan.php') ? 'active' : '' ?>" 
           href="thanh-toan.php">
            <i class="fas fa-credit-card"></i> Thanh toán
        </a>
        
        <!-- 6. HLV - ALWAYS VISIBLE FOR ALL ROLES -->
        <a class="nav-link <?= ($currentPage == 'huan-luyen-vien.php') ? 'active' : '' ?>" 
           href="huan-luyen-vien.php">
            <i class="fas fa-dumbbell"></i> Huấn luyện viên
        </a>
        
        <?php if ($user['vai_tro'] === 'quan_tri'): ?>
        <!-- 7. Nhân viên - ADMIN ONLY -->
        <a class="nav-link <?= ($currentPage == 'nhan-vien.php') ? 'active' : '' ?>" 
           href="nhan-vien.php">
            <i class="fas fa-user-tie"></i> Nhân viên
        </a>
        
        <!-- 8. Báo cáo - ADMIN ONLY -->
        <a class="nav-link <?= ($currentPage == 'bao-cao.php') ? 'active' : '' ?>" 
           href="bao-cao.php">
            <i class="fas fa-chart-line"></i> Báo cáo
        </a>
        <?php endif; ?>
        
        <hr class="nav-divider">
        
        <!-- 9. Đăng xuất -->
        <a class="nav-link" href="../public/logout.php">
            <i class="fas fa-sign-out-alt"></i> Đăng xuất
        </a>
    </div>
</div>