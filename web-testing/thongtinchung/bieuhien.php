<?php
session_start();
include '../db.php'; 

// 1. KIỂM TRA ĐĂNG NHẬP
if (!isset($_SESSION['username'])) {
    header("Location: ../login.php");
    exit();
}

$current_username = $_SESSION['username'];
$current_role = $_SESSION['role'];
$my_unique_id = $_SESSION['unique_id'] ?? '';
$full_name = $_SESSION['full_name'] ?? $current_username;

$target_uid = "";
$target_user = null;
$message = "";

// 2. XỬ LÝ GỬI ĐÁNH GIÁ (POST - Chỉ GV/Admin)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_feedback'])) {
    if ($current_role == 'teacher' || $current_role == 'admin') {
        $t_id = $_POST['target_id'];
        $t_username = $_POST['target_username'];
        $type = $_POST['type'];
        $content = trim(strip_tags($_POST['content'])); // XSS protection
        
        $stmt = $conn->prepare("INSERT INTO behavior_records (target_unique_id, sender_username, type, content) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $t_id, $current_username, $type, $content);
        
        if ($stmt->execute()) {
            $noti_msg = "Bạn nhận được một đánh giá mới: " . ($type=='khenthuong'?'Khen thưởng':($type=='kyluat'?'Kỷ luật':'Thông báo'));
            if(function_exists('sendNotification')) {
                sendNotification($conn, $t_username, $noti_msg, "system", "thongtinchung/bieuhien.php");
            }
            header("Location: bieuhien.php?search=" . urlencode($t_id));
            exit();
        } else {
            $message = "Lỗi: " . $conn->error;
        }
    }
}

// 3. XÁC ĐỊNH ĐỐI TƯỢNG CẦN XEM
if ($current_role == 'student') {
    $target_uid = $my_unique_id;
} else {
    if (isset($_GET['search']) && !empty($_GET['search'])) {
        $target_uid = trim($_GET['search']);
    }
}

// 4. LẤY THÔNG TIN NGƯỜI ĐƯỢC XEM
if (!empty($target_uid)) {
    $stmt = $conn->prepare("SELECT * FROM users WHERE unique_id = ? OR full_name LIKE ? LIMIT 1");
    $like_param = "%".$target_uid."%";
    $stmt->bind_param("ss", $target_uid, $like_param);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $target_user = $result->fetch_assoc();
        $target_uid = $target_user['unique_id']; 
    }
}

// 5. TÍNH TOÁN THỐNG KÊ
$stats = ['s1' => '-', 'l1' => '...', 'icon1' => 'fa-calendar-check', 'color1' => 'text-primary',
          's2' => '-', 'l2' => '...', 'icon2' => 'fa-chart-bar', 'color2' => 'text-info',
          's3' => '-', 'l3' => 'Tổng quan', 'icon3' => 'fa-star', 'color3' => 'text-warning'];
$timeline = [];

if ($target_user) {
    // A. Lấy Timeline
    $stmt_tl = $conn->prepare("SELECT * FROM behavior_records WHERE target_unique_id = ? ORDER BY created_at DESC");
    $stmt_tl->bind_param("s", $target_uid);
    $stmt_tl->execute();
    $timeline = $stmt_tl->get_result();

    // B. Tính chỉ số
    if ($target_user['role'] == 'student') {
        // 1. Chuyên cần
        $stats['l1'] = 'Vắng học';
        $stats['icon1'] = 'fa-user-clock';
        $stats['color1'] = 'text-danger';
        
        $stmt_att = $conn->prepare("SELECT COUNT(*) as c FROM attendance_details WHERE student_id = ? AND status = 'absent'");
        $stmt_att->bind_param("s", $target_uid);
        $stmt_att->execute();
        $res_att = $stmt_att->get_result()->fetch_assoc();
        $stats['s1'] = $res_att['c'] . ' buổi';

        // 2. Điểm TB
        $stats['l2'] = 'Điểm TB';
        $stmt_score = $conn->prepare("SELECT AVG(score) as avg FROM exam_results WHERE student_id = ?");
        $stmt_score->bind_param("s", $target_uid);
        $stmt_score->execute();
        $res_score = $stmt_score->get_result()->fetch_assoc();
        $stats['s2'] = $res_score['avg'] ? round($res_score['avg'], 1) : '-';

        // 3. Đánh giá
        $avg = $res_score['avg'];
        if(!$avg) $stats['s3'] = 'Chưa có';
        else if($avg >= 8) { $stats['s3'] = 'Giỏi'; $stats['color3'] = 'text-success'; }
        else if($avg >= 6.5) { $stats['s3'] = 'Khá'; $stats['color3'] = 'text-primary'; }
        else if($avg >= 5) { $stats['s3'] = 'TB'; $stats['color3'] = 'text-warning'; }
        else { $stats['s3'] = 'Yếu'; $stats['color3'] = 'text-danger'; }

    } else {
        // Giáo viên
        $stats['l1'] = 'Số tiết dạy';
        $stmt_sess = $conn->prepare("SELECT COUNT(*) as c FROM class_sessions WHERE teacher_username = ?");
        $stmt_sess->bind_param("s", $target_user['username']);
        $stmt_sess->execute();
        $res_sess = $stmt_sess->get_result()->fetch_assoc();
        $stats['s1'] = $res_sess['c'];

        $stats['l2'] = 'Bài tập giao';
        $stats['icon2'] = 'fa-tasks';
        $stmt_task = $conn->prepare("SELECT COUNT(*) as c FROM tasks WHERE created_by = ?");
        $stmt_task->bind_param("s", $target_user['username']);
        $stmt_task->execute();
        $res_task = $stmt_task->get_result()->fetch_assoc();
        $stats['s2'] = $res_task['c'];
        
        $stats['s3'] = 'Tốt'; 
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Theo Dõi Biểu Hiện | THPT N3T</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        html { overflow-y: scroll; } 
        body { background-color: #f7f7f7; padding-top: 60px; }
        #main-content-wrapper { margin-left: 250px; padding: 20px; }
        @media (max-width: 992px) { #main-content-wrapper { margin-left: 0; } }

        /* Timeline Style */
        .timeline { border-left: 2px solid #e9ecef; padding-left: 20px; position: relative; }
        .timeline-item { position: relative; padding-bottom: 25px; }
        .timeline-item::before { content: ''; position: absolute; left: -26px; top: 0; width: 14px; height: 14px; border-radius: 50%; background: #fff; border: 3px solid #6c757d; transition: all 0.3s; }
        
        .timeline-item.khenthuong::before { border-color: #198754; background: #d1e7dd; }
        .timeline-item.kyluat::before { border-color: #dc3545; background: #f8d7da; }
        .timeline-item.thongbao::before { border-color: #0dcaf0; background: #cff4fc; }
        
        .stat-card { transition: transform 0.2s; border: none; }
        .stat-card:hover { transform: translateY(-5px); box-shadow: 0 .5rem 1rem rgba(0,0,0,.15)!important; }
    </style>
</head>
<body>

<?php include '../includes/header.php'; ?>
<?php include '../includes/sidebar.php'; ?>

<div id="main-content-wrapper">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="text-primary mb-0"><i class="fas fa-chart-line me-2"></i>Đánh Giá & Biểu Hiện</h4>
            <p class="text-muted mb-0 small">Hồ sơ năng lực, thành tích và lịch sử chuyên cần.</p>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-danger shadow-sm"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <?php if ($current_role == 'teacher' || $current_role == 'admin'): ?>
    <div class="card shadow-sm mb-4 border-0">
        <div class="card-body p-3">
            <form method="GET" class="row g-2">
                <div class="col-md-9">
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0"><i class="fas fa-search text-muted"></i></span>
                        <input type="text" name="search" class="form-control border-start-0" placeholder="Nhập Mã số (MSSV/MSGV) hoặc Tên..." value="<?php echo htmlspecialchars($target_uid); ?>">
                    </div>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100 fw-bold">Tra cứu</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($target_user): ?>
    <div id="result-container">
        
        <div class="row g-4 mb-4">
            <div class="col-lg-4">
                <div class="card h-100 shadow-sm border-0 stat-card">
                    <div class="card-body text-center p-4">
                        <img src="<?php echo !empty($target_user['avatar']) ? '../'.$target_user['avatar'] : '../avatar.jpg'; ?>" class="rounded-circle mb-3 border border-3 border-light shadow-sm" style="width: 100px; height: 100px; object-fit: cover;">
                        <h5 class="fw-bold mb-1"><?php echo htmlspecialchars($target_user['full_name']); ?></h5>
                        <div class="mb-2">
                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary px-3 py-1 rounded-pill"><?php echo strtoupper($target_user['role']); ?></span>
                        </div>
                        <p class="text-muted small mb-0">ID: <span class="fw-bold"><?php echo htmlspecialchars($target_user['unique_id']); ?></span></p>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="row g-3 h-100">
                    <div class="col-md-4">
                        <div class="card h-100 shadow-sm border-0 stat-card">
                            <div class="card-body text-center d-flex flex-column justify-content-center">
                                <i class="fas <?php echo $stats['icon1']; ?> fa-2x mb-2 <?php echo $stats['color1']; ?>"></i>
                                <h3 class="fw-bold mb-0"><?php echo $stats['s1']; ?></h3>
                                <small class="text-muted text-uppercase"><?php echo $stats['l1']; ?></small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card h-100 shadow-sm border-0 stat-card">
                            <div class="card-body text-center d-flex flex-column justify-content-center">
                                <i class="fas <?php echo $stats['icon2']; ?> fa-2x mb-2 <?php echo $stats['color2']; ?>"></i>
                                <h3 class="fw-bold mb-0"><?php echo $stats['s2']; ?></h3>
                                <small class="text-muted text-uppercase"><?php echo $stats['l2']; ?></small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card h-100 shadow-sm border-0 stat-card">
                            <div class="card-body text-center d-flex flex-column justify-content-center">
                                <i class="fas <?php echo $stats['icon3']; ?> fa-2x mb-2 <?php echo $stats['color3']; ?>"></i>
                                <h3 class="fw-bold mb-0"><?php echo $stats['s3']; ?></h3>
                                <small class="text-muted text-uppercase"><?php echo $stats['l3']; ?></small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-header bg-white py-3">
                        <h6 class="fw-bold mb-0 text-primary"><i class="fas fa-history me-2"></i>NHẬT KÝ HOẠT ĐỘNG / GHI NHẬN</h6>
                    </div>
                    <div class="card-body" style="max-height: 500px; overflow-y: auto;">
                        <?php if ($timeline && $timeline->num_rows > 0): ?>
                            <div class="timeline mt-3 ms-2">
                                <?php while($row = $timeline->fetch_assoc()): ?>
                                    <?php 
                                        $cls = 'thongbao'; $icon = 'fa-info-circle'; $txt = 'Thông báo'; $txtColor = 'text-info';
                                        if ($row['type'] == 'khenthuong') { $cls = 'khenthuong'; $icon = 'fa-trophy'; $txt = 'Khen thưởng'; $txtColor = 'text-success'; }
                                        if ($row['type'] == 'kyluat') { $cls = 'kyluat'; $icon = 'fa-exclamation-triangle'; $txt = 'Kỷ luật/Nhắc nhở'; $txtColor = 'text-danger'; }
                                    ?>
                                    <div class="timeline-item <?php echo $cls; ?>">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <strong class="<?php echo $txtColor; ?>"><i class="fas <?php echo $icon; ?> me-1"></i><?php echo $txt; ?></strong>
                                            <small class="text-muted" style="font-size: 0.75rem;"><?php echo date("d/m/Y H:i", strtotime($row['created_at'])); ?></small>
                                        </div>
                                        <div class="bg-light p-3 rounded border-start border-3 <?php echo 'border-'.$cls; ?>">
                                            <p class="mb-1 text-dark"><?php echo nl2br(htmlspecialchars($row['content'])); ?></p>
                                            <div class="text-end">
                                                <small class="text-muted fst-italic">— Gửi bởi: <strong><?php echo htmlspecialchars($row['sender_username']); ?></strong></small>
                                            </div>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center text-muted py-5">
                                <i class="fas fa-clipboard-list fa-3x mb-3 opacity-25"></i><br>Chưa có ghi nhận nào trong hồ sơ.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if ($current_role == 'teacher' || $current_role == 'admin'): ?>
            <div class="col-lg-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-header bg-light py-3">
                        <h6 class="fw-bold mb-0 text-dark"><i class="fas fa-paper-plane me-2"></i>Gửi Đánh Giá Mới</h6>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="target_id" value="<?php echo $target_user['unique_id']; ?>">
                            <input type="hidden" name="target_username" value="<?php echo $target_user['username']; ?>">
                            
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-uppercase text-secondary">Phân loại</label>
                                <select name="type" class="form-select">
                                    <option value="khenthuong">🏆 Khen thưởng</option>
                                    <option value="thongbao">📢 Thông báo / Nhắc nhở</option>
                                    <option value="kyluat">⚠️ Kỷ luật / Vi phạm</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-uppercase text-secondary">Nội dung chi tiết</label>
                                <textarea name="content" class="form-control" rows="5" required placeholder="Nhập nội dung đánh giá, ghi nhận..."></textarea>
                            </div>
                            <button type="submit" name="add_feedback" class="btn btn-primary w-100 fw-bold"><i class="fas fa-save me-2"></i>Lưu vào hồ sơ</button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

    </div>
    <?php elseif (!empty($target_uid)): ?>
        <div class="alert alert-warning text-center mt-4 shadow-sm border-0">
            <i class="fas fa-exclamation-circle me-2"></i>Không tìm thấy người dùng có ID hoặc Tên: <strong><?php echo htmlspecialchars($target_uid); ?></strong>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>