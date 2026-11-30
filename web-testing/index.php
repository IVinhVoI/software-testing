<?php
session_start();
include 'db.php';

// 1. Kiểm tra đăng nhập
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$current_username = $_SESSION['username'];
$current_role = $_SESSION['role'];

// 2. LẤY THÔNG TIN USER
$stmt_user = $conn->prepare("SELECT * FROM users WHERE username = ?");
$stmt_user->bind_param("s", $current_username);
$stmt_user->execute();
$user_data = $stmt_user->get_result()->fetch_assoc();

// Chuẩn hóa dữ liệu hiển thị (Để dùng chung cho header)
$_SESSION['full_name'] = !empty($user_data['full_name']) ? $user_data['full_name'] : $current_username;
$_SESSION['avatar'] = !empty($user_data['avatar']) ? $user_data['avatar'] : 'avatar.jpg';

// Biến dùng cho giao diện
$user_display = [
    'fullname' => $_SESSION['full_name'],
    'role_vn'  => ($current_role == 'student') ? 'Học sinh' : (($current_role == 'teacher') ? 'Giáo viên' : 'Quản trị viên'),
];

?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trang Chủ | THPT N3T</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        /* CSS dùng chung sẽ được chuyển vào file style.css sau */
        html { overflow-y: scroll; } 
        body { background-color: #f7f7f7; padding-top: 60px; }
        #main-content-wrapper { margin-left: 250px; padding: 20px; transition: all 0.3s; }
        @media (max-width: 992px) { #main-content-wrapper { margin-left: 0; } }
        
        /* Icon Style riêng cho Dashboard */
        .icon-bg { width: 60px; height: 60px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; margin: 0 auto 10px; }
        .bg-cyan { background-color: #00bcd4; } .bg-purple { background-color: #9c27b0; } .bg-orange { background-color: #ff9800; }
        .bg-green { background-color: #198754; } .bg-blue { background-color: #0d6efd; } .bg-red { background-color: #dc3545; }
        
        a.text-decoration-none .card { transition: transform 0.2s; cursor: pointer; }
        a.text-decoration-none .card:hover { transform: translateY(-5px); box-shadow: 0 .5rem 1rem rgba(0,0,0,.15)!important; }
    </style>
</head>
<body>

<?php include 'includes/header.php'; ?>
<?php include 'includes/sidebar.php'; ?>

<div id="main-content-wrapper">
    <div class="container-fluid p-0">
        <div class="row mb-4 bg-white p-3 rounded shadow-sm mx-0">
            <div class="col-md-12">
                <h4 class="text-primary">Chào mừng tới trường THPT N3T!</h4>
                <p class="text-muted mb-0">
                    Hệ thống quản lý học tập - 
                    Người dùng: <span class="fw-bold text-dark"><?php echo htmlspecialchars($user_display['fullname']); ?></span> 
                    (<span class="text-primary"><?php echo $user_display['role_vn']; ?></span>)
                </p>
            </div>
        </div>

        <h6 class="text-uppercase text-secondary fw-bold mb-3" style="font-size: 0.8rem;">Chức năng & Quản lý</h6>
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <a href="quanlynhaplieu/giaonhiemvu.php" class="text-decoration-none text-dark">
                    <div class="card p-3 text-center shadow-sm h-100 border-0">
                        <div class="icon-bg bg-cyan"><i class="fas fa-tasks fa-2x text-white"></i></div>
                        <p class="mb-0 fw-bold">Giao Nhiệm Vụ</p>
                    </div>
                </a>
            </div>
            <div class="col-md-4">
                <a href="quanlynhaplieu/baikiemtra.php" class="text-decoration-none text-dark">
                    <div class="card p-3 text-center shadow-sm h-100 border-0">
                        <div class="icon-bg bg-purple"><i class="fas fa-feather-alt fa-2x text-white"></i></div>
                        <p class="mb-0 fw-bold">Bài Kiểm Tra</p>
                    </div>
                </a>
            </div>
            <div class="col-md-4">
                <a href="quanlynhaplieu/diemdanh.php" class="text-decoration-none text-dark">
                    <div class="card p-3 text-center shadow-sm h-100 border-0">
                        <div class="icon-bg bg-orange"><i class="fas fa-user-check fa-2x text-white"></i></div>
                        <p class="mb-0 fw-bold">Điểm Danh</p>
                    </div>
                </a>
            </div>
        </div>

        <h6 class="text-uppercase text-secondary fw-bold mb-3" style="font-size: 0.8rem;">Thông tin chung</h6>
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <a href="thongtinchung/bieuhien.php" class="text-decoration-none text-dark">
                    <div class="card p-3 text-center shadow-sm h-100 border-0">
                        <div class="icon-bg bg-green"><i class="fas fa-chart-line fa-2x text-white"></i></div>
                        <p class="mb-0 fw-bold">Theo dõi biểu hiện</p>
                    </div>
                </a>
            </div>
            <div class="col-md-4">
                <a href="thongtinchung/tracuuhocba.php" class="text-decoration-none text-dark">
                    <div class="card p-3 text-center shadow-sm h-100 border-0">
                        <div class="icon-bg bg-blue"><i class="fas fa-book fa-2x text-white"></i></div>
                        <p class="mb-0 fw-bold">Tra cứu học bạ</p>
                    </div>
                </a>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>