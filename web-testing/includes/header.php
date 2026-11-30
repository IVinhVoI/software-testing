<?php
// Xác định đường dẫn tương đối
$path = file_exists('db.php') ? '' : '../';
$avatar = isset($_SESSION['avatar']) ? $_SESSION['avatar'] : 'avatar.jpg';
// Xử lý đường dẫn ảnh
$avatar_url = (strpos($avatar, 'uploads/') === 0 && $path == '../') ? '../'.$avatar : $path.$avatar;

// Lấy thông báo
$notif_count = 0;
$notifications = [];
if (isset($conn) && isset($_SESSION['username'])) {
    $current_username = $_SESSION['username'];
    $sql_notif = "SELECT * FROM notifications WHERE receiver_username = ? ORDER BY created_at DESC LIMIT 5";
    $stmt_notif = $conn->prepare($sql_notif);
    $stmt_notif->bind_param("s", $current_username);
    $stmt_notif->execute();
    $result_notif = $stmt_notif->get_result();
    while ($row = $result_notif->fetch_assoc()) {
        $notifications[] = $row;
    }
    $notif_count = count($notifications);
}

$user_fullname = $_SESSION['full_name'] ?? $_SESSION['username'];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hệ thống quản lý</title>
    <!-- Thư viện CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    
    <!-- Nhúng file CSS riêng kèm mã chống dính cache -->
    <link rel="stylesheet" href="<?php echo $path; ?>style.css?v=<?php echo time(); ?>">
</head>
<body>

<header class="d-flex justify-content-between align-items-center p-2 px-3" id="main-header">
    <div class="logo-area d-flex align-items-center">
        <!-- NÚT BẤM ICON MỞ MENU (KHÔNG BỊ NHẢY TRANG) -->
        <button type="button" 
                id="toggle-sidebar-btn" 
                class="btn btn-sm btn-outline-primary me-2 px-2 py-1" 
                onclick="toggleMySidebar(event)">
            <i class="fas fa-graduation-cap"></i>
        </button>

        <!-- CHỮ TRỞ VỀ TRANG CHỦ -->
        <a href="<?php echo $path; ?>index.php" class="text-decoration-none d-inline-block">
            <span class="fw-bold text-primary fs-6 fs-md-5">QUẢN LÝ HỌC SINH</span>
        </a>
    </div>

    <div class="info-area d-flex align-items-center">
        <!-- THÔNG BÁO -->
        <div class="dropdown me-3">
             <a class="nav-link p-2 position-relative" href="<?php echo $path; ?>thongbao.php" style="padding-bottom: 10px;">
                <i class="fas fa-bell fa-lg text-secondary hover-primary"></i>
                <?php if($notif_count > 0): ?>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.6rem;">
                        <?php echo $notif_count; ?>
                    </span>
                <?php endif; ?>
            </a>
            <ul class="dropdown-menu dropdown-menu-end p-0 shadow" style="min-width: 300px;">
                <li class="p-2 border-bottom bg-light fw-bold text-dark">Thông báo mới</li>
                <div style="max-height: 300px; overflow-y: auto;">
                    <?php if ($notif_count > 0): ?>
                        <?php foreach($notifications as $notif): ?>
                            <li>
                                <a class="dropdown-item small py-2 border-bottom text-wrap" href="<?php echo $path . $notif['link']; ?>">
                                    <?php echo htmlspecialchars($notif['message']); ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <li class="text-center p-3 text-muted small">Không có thông báo nào</li>
                    <?php endif; ?>
                </div>
                <li class="border-top text-center p-1"><a class="dropdown-item small text-primary fw-bold" href="<?php echo $path; ?>thongbao.php">Xem tất cả</a></li>
            </ul>
        </div>

        <!-- TÀI KHOẢN -->
        <div class="dropdown"> 
            <a class="nav-link p-0 d-flex align-items-center" href="#" role="button" style="padding-bottom: 10px;">
                <img src="<?php echo $avatar_url; ?>" class="rounded-circle user-avatar shadow-sm" style="width: 40px; height: 40px;" onerror="this.src='https://via.placeholder.com/40'">
                <span class="d-none d-md-inline ms-2 text-dark small fw-bold"><?php echo htmlspecialchars($user_fullname); ?></span>
            </a>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-2">
                <li class="px-3 py-2 text-muted small border-bottom bg-light">Xin chào, <strong><?php echo $_SESSION['username']; ?></strong></li>
                <li><a class="dropdown-item py-2" href="<?php echo $path; ?>profile.php"><i class="fas fa-user-circle me-2 text-primary"></i> Hồ sơ cá nhân</a></li>
                <li><a class="dropdown-item py-2 text-danger" href="<?php echo $path; ?>logout.php"><i class="fas fa-sign-out-alt me-2"></i> Đăng xuất</a></li>
            </ul>
        </div>
    </div>
</header>

<!-- Lớp phủ màn hình khi bật Sidebar trên điện thoại -->
<div id="sidebar-backdrop" onclick="toggleMySidebar(event)"></div>

<!-- JavaScript điều khiển sự kiện đóng/mở -->
<script>
function toggleMySidebar(event) {
    if (event) {
        event.preventDefault();
        event.stopPropagation();
    }
    
    const sidebar = document.getElementById("sidebar");
    const mainContent = document.getElementById("main-content-wrapper");
    const backdrop = document.getElementById("sidebar-backdrop");

    if (!sidebar) return;

    const isShowing = sidebar.classList.toggle("show");

    if (backdrop) {
        if (isShowing) {
            backdrop.classList.add("show");
        } else {
            backdrop.classList.remove("show");
        }
    }

    if (mainContent && window.innerWidth >= 992) {
        if (isShowing) {
            mainContent.classList.add("sidebar-open");
        } else {
            mainContent.classList.remove("sidebar-open");
        }
    }
}

// Tự động đóng menu khi chạm ngoài vùng sidebar trên điện thoại
document.addEventListener("touchstart", function (e) {
    const sidebar = document.getElementById("sidebar");
    const toggleBtn = document.getElementById("toggle-sidebar-btn");
    
    if (sidebar && sidebar.classList.contains("show")) {
        if (!sidebar.contains(e.target) && !toggleBtn.contains(e.target)) {
            toggleMySidebar(e);
        }
    }
}, { passive: false });
</script>