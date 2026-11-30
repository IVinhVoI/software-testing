<?php
session_start();
include 'db.php';

// 1. KIỂM TRA ĐĂNG NHẬP
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$current_user = $_SESSION['username'];
$current_role = $_SESSION['role'];
$message = "";
$error = "";

// 2. XỬ LÝ DUYỆT YÊU CẦU ĐỔI MẬT KHẨU (Đã sửa logic: Chỉ cần Approve/Reject)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST['action_request']) && $current_role == 'teacher') {
        $req_id = $_POST['req_id'];
        $action = $_POST['action_type']; // 'approve' hoặc 'reject'
        $student_username = $_POST['requester_username'];

        if ($action == 'approve') {
            // Cập nhật trạng thái
            $stmt = $conn->prepare("UPDATE password_resets SET status = 'approved' WHERE id = ?");
            $stmt->bind_param("i", $req_id);
            
            if ($stmt->execute()) {
                // Reset mật khẩu user về mặc định '123456' (đã hash)
                $default_pass = password_hash('123456', PASSWORD_DEFAULT);
                $stmt_reset = $conn->prepare("UPDATE users SET password = ? WHERE username = ?");
                $stmt_reset->bind_param("ss", $default_pass, $student_username);
                $stmt_reset->execute();

                $message = "Đã DUYỆT yêu cầu. Mật khẩu của HS $student_username đã được reset về '123456'.";
                
                if(function_exists('sendNotification')) {
                    sendNotification($conn, $student_username, "Yêu cầu cấp lại mật khẩu đã được duyệt. Pass mới: 123456", "system", "#");
                }
            } else {
                $error = "Lỗi hệ thống!";
            }
        } elseif ($action == 'reject') {
            $stmt = $conn->prepare("UPDATE password_resets SET status = 'rejected' WHERE id = ?");
            $stmt->bind_param("i", $req_id);
            if ($stmt->execute()) {
                $message = "Đã TỪ CHỐI yêu cầu của $student_username.";
                if(function_exists('sendNotification')) {
                    sendNotification($conn, $student_username, "Yêu cầu cấp lại mật khẩu bị từ chối.", "system", "#");
                }
            }
        }
    }
}

// 3. LẤY DANH SÁCH YÊU CẦU CẦN DUYỆT (Chỉ Teacher)
$result_req = null;
if ($current_role == 'teacher') {
    // Lấy các yêu cầu đang chờ (pending) từ học sinh
    $sql_req = "SELECT * FROM password_resets WHERE status = 'pending' AND requester_role = 'student'";
    $result_req = $conn->query($sql_req);
}

// 4. LẤY DANH SÁCH THÔNG BÁO CỦA USER HIỆN TẠI
$stmt_notif = $conn->prepare("SELECT * FROM notifications WHERE receiver_username = ? ORDER BY created_at DESC LIMIT 50");
$stmt_notif->bind_param("s", $current_user);
$stmt_notif->execute();
$result_notif = $stmt_notif->get_result();

function getIconByType($type) {
    switch ($type) {
        case 'homework': return '<i class="fas fa-book text-warning"></i>';
        case 'grade': return '<i class="fas fa-star text-danger"></i>';
        case 'schedule': return '<i class="fas fa-calendar-alt text-primary"></i>';
        case 'system': return '<i class="fas fa-info-circle text-info"></i>';
        default: return '<i class="fas fa-bell text-secondary"></i>';
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thông báo | Hệ thống</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        html { overflow-y: scroll; } 
        body { background-color: #f7f7f7; padding-top: 60px; }
        #main-content-wrapper { margin-left: 250px; padding: 20px; }
        @media (max-width: 992px) { #main-content-wrapper { margin-left: 0; } }
        
        .notif-item { transition: background 0.2s; border-left: 4px solid transparent; }
        .notif-item:hover { background-color: #f8f9fa; }
        .notif-unread { background-color: #e8f4fd; border-left-color: #0d6efd; }
        .notif-icon { width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; background: white; border-radius: 50%; border: 1px solid #dee2e6; font-size: 1.2rem; }
    </style>
</head>
<body>

<?php include 'includes/header.php'; ?>
<?php include 'includes/sidebar.php'; ?>

<div id="main-content-wrapper">
    <h4 class="text-primary mb-4 fw-bold"><i class="fas fa-bell me-2"></i>Hoạt động gần đây</h4>
    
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

    <?php if ($current_role == 'teacher' && isset($result_req) && $result_req->num_rows > 0): ?>
    <div class="card border-warning mb-4 shadow-sm">
        <div class="card-header bg-warning text-dark fw-bold d-flex justify-content-between align-items-center">
            <span><i class="fas fa-exclamation-triangle me-2"></i>Yêu cầu cần xử lý</span>
            <span class="badge bg-danger rounded-pill"><?php echo $result_req->num_rows; ?></span>
        </div>
        <div class="card-body p-0">
            <ul class="list-group list-group-flush">
            <?php while($req = $result_req->fetch_assoc()): ?>
                <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="d-flex align-items-center">
                        <div class="bg-light rounded-circle p-2 me-3 text-secondary"><i class="fas fa-key"></i></div>
                        <div>
                            <strong>HS <?php echo htmlspecialchars($req['requester_username']); ?></strong>
                            <div class="small text-muted">Yêu cầu reset mật khẩu • <?php echo date('H:i d/m', strtotime($req['created_at'])); ?></div>
                        </div>
                    </div>
                    <form method="POST" class="d-flex gap-2">
                        <input type="hidden" name="req_id" value="<?php echo $req['id']; ?>">
                        <input type="hidden" name="requester_username" value="<?php echo $req['requester_username']; ?>">
                        
                        <button type="submit" name="action_request" class="btn btn-sm btn-success fw-bold shadow-sm" onclick="this.form.action_type.value='approve'">
                            <i class="fas fa-check me-1"></i>Duyệt
                        </button>
                        <button type="submit" name="action_request" class="btn btn-sm btn-outline-danger shadow-sm" onclick="this.form.action_type.value='reject'">
                            <i class="fas fa-times me-1"></i>Từ chối
                        </button>
                        <input type="hidden" name="action_type" value="">
                    </form>
                </li>
            <?php endwhile; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>

    <div class="card shadow-sm border-0">
        <div class="list-group list-group-flush">
            <?php if ($result_notif->num_rows > 0): ?>
                <?php while($row = $result_notif->fetch_assoc()): ?>
                    <a href="<?php echo htmlspecialchars($row['link']); ?>" class="list-group-item list-group-item-action notif-item <?php echo ($row['is_read'] == 0) ? 'notif-unread' : ''; ?> p-3">
                        <div class="d-flex align-items-start">
                            <div class="me-3">
                                <div class="notif-icon shadow-sm">
                                    <?php echo getIconByType($row['type']); ?>
                                </div>
                            </div>
                            <div class="flex-grow-1">
                                <div class="d-flex w-100 justify-content-between align-items-center mb-1">
                                    <strong class="text-dark" style="font-size: 0.95rem;">
                                        <?php echo htmlspecialchars($row['message']); ?>
                                    </strong>
                                    <small class="text-muted ms-2" style="font-size: 0.75rem;">
                                        <?php echo date("H:i d/m", strtotime($row['created_at'])); ?>
                                    </small>
                                </div>
                                <div class="small text-muted">
                                    <span class="badge bg-light text-secondary border"><?php echo strtoupper($row['type']); ?></span>
                                    <span class="ms-1">Nhấn để xem chi tiết &rarr;</span>
                                </div>
                            </div>
                        </div>
                    </a>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="text-center p-5">
                    <img src="https://cdn-icons-png.flaticon.com/512/4076/4076478.png" width="80" class="mb-3 opacity-50">
                    <p class="text-muted">Bạn chưa có thông báo mới nào.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>