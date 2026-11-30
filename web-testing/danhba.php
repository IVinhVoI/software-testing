<?php
session_start();
include 'db.php';

// 1. KIỂM TRA ĐĂNG NHẬP
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$current_username = $_SESSION['username'];
$current_role = $_SESSION['role']; 

// 2. XỬ LÝ ADMIN TẠO TÀI KHOẢN MỚI
$message = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['create_account'])) {
    if ($current_role == 'admin') {
        $new_user = trim($_POST['new_username']);
        $new_role = $_POST['new_role'];
        $new_name = trim($_POST['new_temp_name']) . " (Chờ xác thực)";
        $default_pass_raw = "123456";

        // Kiểm tra user tồn tại (Dùng prepare)
        $stmt_check = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $stmt_check->bind_param("s", $new_user);
        $stmt_check->execute();
        
        if ($stmt_check->get_result()->num_rows > 0) {
            $error = "Tên đăng nhập '$new_user' đã tồn tại!";
        } else {
            $hashed_pass = password_hash($default_pass_raw, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (username, password, role, full_name) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $new_user, $hashed_pass, $new_role, $new_name);
            
            if ($stmt->execute()) {
                $message = "Tạo tài khoản '$new_user' thành công! Mật khẩu mặc định: 123456";
            } else {
                $error = "Lỗi: " . $conn->error;
            }
        }
    } else {
        $error = "Bạn không có quyền thực hiện chức năng này!";
    }
}

// 3. XỬ LÝ LỌC DANH SÁCH
$current_tab = isset($_GET['tab']) ? $_GET['tab'] : 'teacher';
$search_text = isset($_GET['search']) ? trim($_GET['search']) : '';

$sql = "SELECT * FROM users WHERE role = ?";
$params = [$current_tab];
$types = "s";

if (!empty($search_text)) {
    $sql .= " AND (full_name LIKE ? OR unique_id LIKE ? OR username LIKE ?)";
    $search_param = "%" . $search_text . "%";
    $params[] = $search_param; $params[] = $search_param; $params[] = $search_param;
    $types .= "sss";
}

$sql .= " ORDER BY full_name ASC"; 
$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Danh Bạ Nhà Trường | THPT N3T</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        html { overflow-y: scroll; } 
        body { background-color: #f7f7f7; padding-top: 60px; }
        #main-content-wrapper { margin-left: 250px; padding: 20px; }
        @media (max-width: 992px) { #main-content-wrapper { margin-left: 0; } }
        
        .contact-avatar { width: 45px; height: 45px; object-fit: cover; border-radius: 50%; border: 2px solid #fff; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .card-header-tabs .nav-link { border: none; color: #6c757d; font-weight: 600; border-bottom: 2px solid transparent; transition: all 0.2s; }
        .card-header-tabs .nav-link:hover { color: #0d6efd; }
        .card-header-tabs .nav-link.active { color: #0d6efd; border-bottom: 2px solid #0d6efd; background: transparent; }
    </style>
</head>
<body>

<?php include 'includes/header.php'; ?>
<?php include 'includes/sidebar.php'; ?>

<div id="main-content-wrapper">
    
    <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm">
            <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($message); ?> 
            <button class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm">
            <i class="fas fa-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error); ?> 
            <button class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-3 d-flex justify-content-between align-items-center">
            <div>
                <h5 class="text-primary fw-bold mb-0"><i class="fas fa-address-book me-2"></i>Danh Bạ Nhà Trường</h5>
                <span class="text-muted small">Tra cứu thông tin liên lạc giáo viên và học sinh.</span>
            </div>
            
            <?php if ($current_role == 'admin'): ?>
                <button class="btn btn-sm btn-success fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#addAccountModal">
                    <i class="fas fa-user-plus me-2"></i>Tạo tài khoản
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-white pt-3 px-3 pb-0 border-bottom">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <ul class="nav nav-tabs card-header-tabs border-bottom-0">
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_tab == 'teacher' ? 'active' : ''; ?>" href="danhba.php?tab=teacher&search=<?php echo urlencode($search_text); ?>">
                            <i class="fas fa-chalkboard-teacher me-2"></i>Giáo viên
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_tab == 'student' ? 'active' : ''; ?>" href="danhba.php?tab=student&search=<?php echo urlencode($search_text); ?>">
                            <i class="fas fa-user-graduate me-2"></i>Học sinh
                        </a>
                    </li>
                </ul>

                <form method="GET" class="input-group mb-2" style="max-width: 300px;">
                    <input type="hidden" name="tab" value="<?php echo $current_tab; ?>">
                    <span class="input-group-text bg-light border-end-0 rounded-start-pill"><i class="fas fa-search text-muted"></i></span>
                    <input type="text" name="search" class="form-control border-start-0 bg-light rounded-end-pill" placeholder="Tìm tên, mã số..." value="<?php echo htmlspecialchars($search_text); ?>">
                </form>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4 py-3">Họ và tên</th>
                            <th>Vai trò / Lớp / Môn</th>
                            <th>Liên hệ</th>
                            <th>Mã số (ID)</th>
                            <th>Trạng thái</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result->num_rows > 0): ?>
                            <?php while($user = $result->fetch_assoc()): ?>
                                <?php 
                                    $can_view_phone = false;
                                    if ($current_role == 'admin' || $current_role == 'teacher') {
                                        $can_view_phone = true;
                                    } elseif ($current_role == 'student' && $user['role'] == 'teacher') {
                                        $can_view_phone = true;
                                    }

                                    $avatar = !empty($user['avatar']) ? $user['avatar'] : 'avatar.jpg';
                                    $is_pending = empty($user['unique_id']);
                                    
                                    $role_display = '';
                                    if ($user['role'] == 'teacher') {
                                        $role_display = 'Giáo viên' . (!empty($user['subject_taught']) ? ' - Môn ' . $user['subject_taught'] : '');
                                    } elseif ($user['role'] == 'student') {
                                        $role_display = 'Học sinh' . (!empty($user['class_name']) ? ' - Lớp ' . $user['class_name'] : '');
                                    } else {
                                        $role_display = 'Quản trị viên';
                                    }
                                ?>
                                <tr>
                                    <td class="ps-4">
                                        <div class="d-flex align-items-center">
                                            <img src="<?php echo htmlspecialchars($avatar); ?>" class="contact-avatar me-3 shadow-sm" onerror="this.src='https://via.placeholder.com/45'">
                                            <div>
                                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                                <div class="small text-muted">@<?php echo htmlspecialchars($user['username']); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($role_display); ?></span></td>
                                    <td>
                                        <div class="small mb-1">
                                            <i class="fas fa-phone-alt me-2 text-secondary" style="width:15px"></i> 
                                            <?php if ($can_view_phone && !empty($user['phone'])): ?>
                                                <a href="tel:<?php echo htmlspecialchars($user['phone']); ?>" class="text-decoration-none fw-bold text-dark"><?php echo htmlspecialchars($user['phone']); ?></a>
                                            <?php else: ?><span class="text-muted fst-italic small">---</span><?php endif; ?>
                                        </div>
                                        <div class="small text-muted">
                                            <i class="fas fa-envelope me-2 text-secondary" style="width:15px"></i> 
                                            <?php echo !empty($user['email']) ? htmlspecialchars($user['email']) : '---'; ?>
                                        </div>
                                    </td>
                                    <td class="fw-bold text-primary"><?php echo !empty($user['unique_id']) ? $user['unique_id'] : '---'; ?></td>
                                    <td>
                                        <?php if ($is_pending): ?>
                                            <span class="badge bg-warning bg-opacity-25 text-warning px-2 py-1 rounded-pill border border-warning">Chờ cập nhật</span>
                                        <?php else: ?>
                                            <span class="badge bg-success bg-opacity-10 text-success px-2 py-1 rounded-pill border border-success">Chính thức</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="5" class="text-center py-5 text-muted"><i class="fas fa-search me-2"></i>Không tìm thấy kết quả phù hợp.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if ($current_role == 'admin'): ?>
<div class="modal fade" id="addAccountModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Tạo Tài Khoản Mới</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Tên đăng nhập (Username)</label>
                        <input type="text" name="new_username" class="form-control" required placeholder="Ví dụ: gv_toan01">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Mật khẩu mặc định</label>
                        <input type="text" class="form-control bg-light" value="123456" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Vai trò hệ thống</label>
                        <select name="new_role" class="form-select">
                            <option value="student">Học sinh</option>
                            <option value="teacher">Giáo viên</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Tên hiển thị tạm thời</label>
                        <input type="text" name="new_temp_name" class="form-control" required placeholder="Ví dụ: Nguyễn Văn A">
                        <div class="form-text">Họ tên chính thức sẽ được cập nhật khi người dùng tự điền hồ sơ.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" name="create_account" class="btn btn-success">Tạo tài khoản</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>