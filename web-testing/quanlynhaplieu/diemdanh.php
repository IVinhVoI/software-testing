<?php
session_start();
include '../db.php'; 

if (!isset($_SESSION['username'])) { header("Location: ../login.php"); exit(); }

$username = $_SESSION['username'];
$role = $_SESSION['role'];
$full_name = $_SESSION['full_name'] ?? $username;
$message = "";

// --- CẤU HÌNH LỚP HỌC ---
// Sử dụng danh sách lớp chuẩn từ db.php nếu có, nếu không dùng mặc định
$all_classes = isset($SYSTEM_CLASSES) ? $SYSTEM_CLASSES : ['10A1', '10A2', '10A3', '11A1', '11A2', '11A3', '12A1', '12A2', '12A3'];

// --- XỬ LÝ LOGIC ---

// A. GIÁO VIÊN
if ($role == 'teacher') {
    // Lấy lớp hiện tại từ GET hoặc mặc định là lớp đầu tiên trong danh sách
    $current_class = isset($_GET['class']) && in_array($_GET['class'], $all_classes) ? $_GET['class'] : $all_classes[0];

    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        
        // 1. Mở điểm danh Online
        if (isset($_POST['start_online_session'])) {
            $class_name = $_POST['class_name'];
            // Kiểm tra xem có phiên OPEN nào của GV này chưa
            $check = $conn->query("SELECT id FROM attendance_sessions WHERE teacher_username = '$username' AND status = 'open'");
            if ($check->num_rows == 0) {
                $stmt = $conn->prepare("INSERT INTO attendance_sessions (class_name, teacher_username, status) VALUES (?, ?, 'open')");
                $stmt->bind_param("ss", $class_name, $username);
                if ($stmt->execute()) {
                    $message = "Đã mở cổng điểm danh cho lớp $class_name!";
                    // Gửi thông báo (Bulk Insert tối ưu)
                    $stu_list = $conn->query("SELECT username FROM users WHERE class_name = '$class_name' AND role='student'");
                    if ($stu_list->num_rows > 0) {
                        $values = [];
                        while($s = $stu_list->fetch_assoc()) {
                            $u_safe = $conn->real_escape_string($s['username']);
                            $values[] = "('$u_safe', 'GV đang mở điểm danh. Vào xác nhận ngay!', 'system', 'quanlynhaplieu/diemdanh.php')";
                        }
                        if (!empty($values)) {
                            $conn->query("INSERT INTO notifications (receiver_username, message, type, link) VALUES " . implode(',', $values));
                        }
                    }
                }
            } else {
                $message = "Đang có một phiên điểm danh chưa kết thúc!";
            }
        }

        // 2. Chốt sổ Online
        if (isset($_POST['close_online_session'])) {
            $session_id = $_POST['session_id'];
            $conn->query("UPDATE attendance_sessions SET status = 'closed' WHERE id = $session_id");
            $message = "Đã chốt sổ điểm danh!";
        }

        // 3. [FIX] LƯU THỦ CÔNG
        if (isset($_POST['save_attendance'])) {
            $class_to_save = $_POST['class_name'];
            $statuses = isset($_POST['status']) ? $_POST['status'] : []; 

            if(!empty($statuses)){
                // Kiểm tra xem hôm nay lớp này GV này đã tạo phiên chưa (bất kể open/closed)
                // Logic: Chỉ tạo 1 phiên mỗi ngày cho mỗi lớp. Nếu có rồi thì cập nhật vào phiên đó.
                $today = date('Y-m-d');
                $chk_sql = "SELECT id FROM attendance_sessions WHERE class_name = ? AND teacher_username = ? AND DATE(created_at) = ?";
                $stmt_chk = $conn->prepare($chk_sql);
                $stmt_chk->bind_param("sss", $class_to_save, $username, $today);
                $stmt_chk->execute();
                $res_chk = $stmt_chk->get_result();

                $session_id = 0;
                if ($res_chk->num_rows > 0) {
                    // Đã có phiên hôm nay -> Lấy ID để cập nhật
                    $session_id = $res_chk->fetch_assoc()['id'];
                } else {
                    // Chưa có -> Tạo mới (trạng thái closed vì là lưu thủ công)
                    $stmt_ins = $conn->prepare("INSERT INTO attendance_sessions (class_name, teacher_username, status) VALUES (?, ?, 'closed')");
                    $stmt_ins->bind_param("ss", $class_to_save, $username);
                    $stmt_ins->execute();
                    $session_id = $stmt_ins->insert_id;
                }

                // Cập nhật chi tiết điểm danh (Upsert: Insert hoặc Update nếu đã tồn tại)
                $stmt_upsert = $conn->prepare("INSERT INTO attendance_details (session_id, student_id, status) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status)");
                foreach ($statuses as $student_id => $status) {
                    $stmt_upsert->bind_param("iss", $session_id, $student_id, $status);
                    $stmt_upsert->execute();
                }
                $message = "Đã lưu điểm danh thành công!";
            } else {
                $message = "Vui lòng chọn trạng thái ít nhất 1 học sinh.";
            }
        }
    }
}

// B. HỌC SINH (Giữ nguyên)
if ($role == 'student' && isset($_POST['student_self_checkin'])) {
    $session_id = $_POST['session_id'];
    $my_id = $_SESSION['unique_id'] ?? '';
    
    if($my_id) {
        // Kiểm tra xem đã điểm danh chưa
        $check = $conn->query("SELECT id FROM attendance_details WHERE session_id = $session_id AND student_id = '$my_id'");
        if ($check->num_rows == 0) {
            $stmt = $conn->prepare("INSERT INTO attendance_details (session_id, student_id, status) VALUES (?, ?, 'present')");
            $stmt->bind_param("is", $session_id, $my_id);
            if ($stmt->execute()) {
                $message = "Điểm danh thành công! (Có mặt)";
            }
        } else {
            $message = "Bạn đã điểm danh rồi!";
        }
    }
}

// --- CHUẨN BỊ DỮ LIỆU HIỂN THỊ ---

// ADMIN
$admin_logs = [];
$teacher_stats = [];
if ($role == 'admin') {
    $sql = "SELECT s.id, s.class_name, s.teacher_username, s.created_at, s.status,
            (SELECT COUNT(*) FROM attendance_details d WHERE d.session_id = s.id AND d.status = 'absent') as absent_count
            FROM attendance_sessions s ORDER BY s.created_at DESC LIMIT 50";
    $admin_logs = $conn->query($sql);
    $sql_teachers = "SELECT teacher_username, COUNT(*) as session_count, MAX(created_at) as last_active 
                     FROM attendance_sessions GROUP BY teacher_username";
    $teacher_stats = $conn->query($sql_teachers);
}

// TEACHER
$my_students = [];
$my_session_count = 0;
$active_session = null;
$online_attendees = [];
$saved_status = []; // Mảng lưu trạng thái đã lưu trước đó

if ($role == 'teacher') {
    // Lấy danh sách HS của lớp đang chọn
    $stmt_list = $conn->prepare("SELECT * FROM users WHERE role = 'student' AND class_name = ? ORDER BY full_name ASC");
    $stmt_list->bind_param("s", $current_class);
    $stmt_list->execute();
    $my_students = $stmt_list->get_result();

    // Thống kê số tiết dạy
    $res = $conn->query("SELECT COUNT(*) as count FROM attendance_sessions WHERE teacher_username = '$username'");
    $my_session_count = $res->fetch_assoc()['count'] ?? 0;

    // 1. Kiểm tra phiên ONLINE đang mở
    $sess_check = $conn->query("SELECT * FROM attendance_sessions WHERE teacher_username = '$username' AND status = 'open' LIMIT 1");
    if ($sess_check->num_rows > 0) {
        $active_session = $sess_check->fetch_assoc();
        // Nếu phiên đang mở trùng với lớp đang xem thì load danh sách online
        if ($active_session['class_name'] == $current_class) {
            $s_id = $active_session['id'];
            $att_res = $conn->query("SELECT student_id FROM attendance_details WHERE session_id = $s_id");
            while($r = $att_res->fetch_assoc()) $online_attendees[] = $r['student_id'];
        }
    }
    
    // 2. Nếu không có phiên mở, lấy dữ liệu ĐÃ LƯU HÔM NAY (nếu có) để hiển thị lại
    if (!$active_session) {
        $today = date('Y-m-d');
        $stmt_old = $conn->prepare("SELECT id FROM attendance_sessions WHERE class_name = ? AND teacher_username = ? AND DATE(created_at) = ? ORDER BY id DESC LIMIT 1");
        $stmt_old->bind_param("sss", $current_class, $username, $today);
        $stmt_old->execute();
        $res_old = $stmt_old->get_result();
        if ($res_old->num_rows > 0) {
            $old_sess_id = $res_old->fetch_assoc()['id'];
            $att_old_res = $conn->query("SELECT student_id, status FROM attendance_details WHERE session_id = $old_sess_id");
            while($r = $att_old_res->fetch_assoc()) {
                $saved_status[$r['student_id']] = $r['status'];
            }
        }
    }
}

// STUDENT
$my_attendance_history = [];
$att_summary = ['total' => 0, 'absent' => 0];
$student_active_session = null;
$has_checked_in = false;

if ($role == 'student') {
    $my_id = $_SESSION['unique_id'] ?? '';
    if($my_id) {
        $sql = "SELECT s.created_at, s.teacher_username, d.status 
                FROM attendance_details d 
                JOIN attendance_sessions s ON d.session_id = s.id 
                WHERE d.student_id = '$my_id' ORDER BY s.created_at DESC";
        $result = $conn->query($sql);
        if($result) {
            while($row = $result->fetch_assoc()) {
                $my_attendance_history[] = $row;
                $att_summary['total']++;
                if ($row['status'] == 'absent') $att_summary['absent']++;
            }
        }

        // Check phiên đang mở cho lớp của HS
        $stmt_c = $conn->prepare("SELECT class_name FROM users WHERE username = ?");
        $stmt_c->bind_param("s", $username);
        $stmt_c->execute();
        $res_c = $stmt_c->get_result();
        if($res_c->num_rows > 0) {
            $my_class = $res_c->fetch_assoc()['class_name'];
            $sess_sql = "SELECT * FROM attendance_sessions WHERE class_name = '$my_class' AND status = 'open' LIMIT 1";
            $sess_res = $conn->query($sess_sql);
            if ($sess_res->num_rows > 0) {
                $student_active_session = $sess_res->fetch_assoc();
                $chk_sql = "SELECT id FROM attendance_details WHERE session_id = ".$student_active_session['id']." AND student_id = '$my_id'";
                if ($conn->query($chk_sql)->num_rows > 0) {
                    $has_checked_in = true;
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Điểm Danh & Chấm Công | THPT N3T</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        html { overflow-y: scroll; } 
        body { background-color: #f7f7f7; padding-top: 60px; }
        #main-content-wrapper { margin-left: 250px; padding: 20px; }
        @media (max-width: 992px) { #main-content-wrapper { margin-left: 0; } }

        .attendance-btn { cursor: pointer; opacity: 0.2; transition: all 0.2s; font-size: 1.6rem; margin: 0 5px; }
        .attendance-btn:hover { opacity: 0.5; transform: scale(1.1); }
        .status-radio { display: none; }
        .status-radio:checked + .attendance-btn { opacity: 1; transform: scale(1.2); }
        .status-radio:checked + .btn-present { color: #198754; text-shadow: 0 0 10px rgba(25, 135, 84, 0.4); }
        .status-radio:checked + .btn-absent { color: #dc3545; text-shadow: 0 0 10px rgba(220, 53, 69, 0.4); }
        .pulse-btn { animation: pulse 1.5s infinite; }
        @keyframes pulse { 0% { box-shadow: 0 0 0 0 rgba(13, 110, 253, 0.7); } 70% { box-shadow: 0 0 0 15px rgba(13, 110, 253, 0); } 100% { box-shadow: 0 0 0 0 rgba(13, 110, 253, 0); } }
    </style>
</head>
<body>

<?php include '../includes/header.php'; ?>
<?php include '../includes/sidebar.php'; ?>

<div id="main-content-wrapper">
    
    <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm">
            <i class="fas fa-check-circle me-2"></i><?php echo $message; ?>
            <button class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($role == 'admin'): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-3">
                <h5 class="text-primary fw-bold mb-0"><i class="fas fa-tasks me-2"></i>Quản Lý Điểm Danh & Công Tác</h5>
            </div>
        </div>
        <ul class="nav nav-tabs mb-4 border-bottom-0">
            <li class="nav-item"><button class="nav-link active fw-bold" data-bs-toggle="tab" data-bs-target="#student-pane">Lịch sử Điểm Danh</button></li>
            <li class="nav-item"><button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#teacher-pane">Chấm Công Giáo Viên</button></li>
        </ul>
        <div class="tab-content">
            <div class="tab-pane fade show active" id="student-pane">
                <div class="card shadow-sm border-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light"><tr><th class="ps-4">Lớp</th><th>Giáo viên</th><th>Thời gian</th><th>Vắng</th><th>Trạng thái</th></tr></thead>
                            <tbody>
                                <?php if($admin_logs): ?>
                                    <?php while($log = $admin_logs->fetch_assoc()): ?>
                                    <tr>
                                        <td class="ps-4 fw-bold text-primary"><?php echo $log['class_name']; ?></td>
                                        <td><?php echo $log['teacher_username']; ?></td>
                                        <td><?php echo date("d/m/Y H:i", strtotime($log['created_at'])); ?></td>
                                        <td><span class="badge bg-danger rounded-pill px-3"><?php echo $log['absent_count']; ?> HS</span></td>
                                        <td>
                                            <?php if($log['status']=='open'): ?>
                                                <span class="badge bg-success">Đang mở</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Đã đóng</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="tab-pane fade" id="teacher-pane">
                <div class="card shadow-sm border-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light"><tr><th class="ps-4">Giáo Viên</th><th class="text-center">Số tiết</th><th class="text-center">Cập nhật cuối</th></tr></thead>
                            <tbody>
                                <?php if($teacher_stats): while($t = $teacher_stats->fetch_assoc()): ?>
                                    <tr>
                                        <td class="ps-4 fw-bold"><?php echo $t['teacher_username']; ?></td>
                                        <td class="text-center fw-bold text-primary"><?php echo $t['session_count']; ?></td>
                                        <td class="text-center text-muted small"><?php echo date("d/m H:i", strtotime($t['last_active'])); ?></td>
                                    </tr>
                                <?php endwhile; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($role == 'teacher'): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-3 d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-3">
                    <div><h5 class="text-primary fw-bold mb-1"><i class="fas fa-clipboard-list me-2"></i>Điểm Danh</h5></div>
                    <form method="GET" class="d-flex align-items-center">
                        <select name="class" class="form-select form-select-sm fw-bold border-primary text-primary" onchange="this.form.submit()">
                            <?php foreach($all_classes as $cls): ?>
                                <option value="<?php echo $cls; ?>" <?php if($current_class == $cls) echo 'selected'; ?>>Lớp <?php echo $cls; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>
                <div class="text-center px-3 py-1 border rounded bg-light">
                    <small class="text-muted text-uppercase fw-bold" style="font-size: 0.65rem;">Công tác</small>
                    <div class="fw-bold text-success h5 mb-0"><?php echo $my_session_count; ?> <span class="fs-6 text-muted font-weight-normal">tiết</span></div>
                </div>
            </div>
        </div>

        <?php if (!$active_session): ?>
        <div class="card shadow-sm border-primary border-2 mb-4">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <h6 class="fw-bold text-primary mb-0">Điểm Danh Online</h6>
                    <small class="text-muted">Mở cổng để học sinh lớp <strong><?php echo $current_class; ?></strong> tự điểm danh.</small>
                </div>
                <form method="POST">
                    <input type="hidden" name="class_name" value="<?php echo $current_class; ?>">
                    <button type="submit" name="start_online_session" class="btn btn-primary pulse-btn fw-bold px-4 py-2 rounded-pill shadow">
                        <i class="fas fa-play me-2"></i>MỞ CỔNG
                    </button>
                </form>
            </div>
        </div>
        <?php else: ?>
             <?php if ($active_session['class_name'] == $current_class): ?>
                <div class="card shadow-sm border-danger border-2 mb-4">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="fw-bold text-danger mb-0">Đang diễn ra...</h6>
                            <small class="text-muted">Đã có <strong><?php echo count($online_attendees); ?></strong> học sinh điểm danh.</small>
                        </div>
                        <form method="POST">
                            <input type="hidden" name="session_id" value="<?php echo $active_session['id']; ?>">
                            <button type="submit" name="close_online_session" class="btn btn-danger fw-bold px-4 py-2 rounded-pill shadow">
                                <i class="fas fa-stop me-2"></i>KẾT THÚC
                            </button>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-warning">Bạn đang mở điểm danh cho lớp <strong><?php echo $active_session['class_name']; ?></strong>. Vui lòng kết thúc bên đó trước.</div>
            <?php endif; ?>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="class_name" value="<?php echo $current_class; ?>">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0 text-dark">Danh sách lớp <?php echo $current_class; ?></h6>
                    <button type="submit" name="save_attendance" class="btn btn-sm btn-outline-success fw-bold px-3"><i class="fas fa-save me-2"></i>LƯU LẠI</button>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 table-hover">
                        <thead class="table-light">
                            <tr><th class="ps-4">STT</th><th>MSSV</th><th>Họ tên</th><th class="text-center" style="width: 120px;">Có mặt</th><th class="text-center" style="width: 120px;">Vắng</th></tr>
                        </thead>
                        <tbody>
                            <?php 
                            if($my_students && $my_students->num_rows > 0):
                                $i = 1;
                                while($st = $my_students->fetch_assoc()): 
                                    // Check trạng thái: Ưu tiên Online -> Ưu tiên Đã lưu -> Mặc định
                                    $is_present = in_array($st['unique_id'], $online_attendees) || (isset($saved_status[$st['unique_id']]) && $saved_status[$st['unique_id']] == 'present');
                                    $is_absent = (isset($saved_status[$st['unique_id']]) && $saved_status[$st['unique_id']] == 'absent');
                                ?>
                                <tr class="<?php echo $is_present ? 'table-success bg-opacity-10' : ($is_absent ? 'table-danger bg-opacity-10' : ''); ?>">
                                    <td class="ps-4"><?php echo $i++; ?></td>
                                    <td class="fw-bold text-secondary"><?php echo $st['unique_id']; ?></td>
                                    <td>
                                        <?php echo $st['full_name']; ?>
                                        <?php if(in_array($st['unique_id'], $online_attendees)) echo '<span class="badge bg-success ms-2"><i class="fas fa-wifi me-1"></i>Online</span>'; ?>
                                    </td>
                                    <td class="text-center">
                                        <label>
                                            <input type="radio" name="status[<?php echo $st['unique_id']; ?>]" value="present" class="status-radio" <?php if($is_present) echo 'checked'; ?>>
                                            <i class="fas fa-check-circle attendance-btn btn-present"></i>
                                        </label>
                                    </td>
                                    <td class="text-center">
                                        <label>
                                            <input type="radio" name="status[<?php echo $st['unique_id']; ?>]" value="absent" class="status-radio" <?php if($is_absent) echo 'checked'; ?>>
                                            <i class="fas fa-times-circle attendance-btn btn-absent"></i>
                                        </label>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="5" class="text-center text-muted py-4">Chưa có học sinh nào.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($role == 'student'): 
        $present_count = $att_summary['total'] - $att_summary['absent'];
        $rate = $att_summary['total'] > 0 ? round(($present_count / $att_summary['total']) * 100) : 100;
        $color = $rate < 80 ? 'text-danger' : 'text-success';
    ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-3">
                <h5 class="text-primary fw-bold mb-0"><i class="fas fa-user-graduate me-2"></i>Điểm Danh</h5>
            </div>
        </div>
        <?php if ($student_active_session): ?>
            <div class="card shadow-lg border-primary border-3 mb-4 text-center">
                <div class="card-body py-5">
                    <?php if (!$has_checked_in): ?>
                        <h3 class="fw-bold text-primary mb-3">GIÁO VIÊN ĐANG MỞ ĐIỂM DANH!</h3>
                        <form method="POST">
                            <input type="hidden" name="session_id" value="<?php echo $student_active_session['id']; ?>">
                            <button type="submit" name="student_self_checkin" class="btn btn-primary btn-lg pulse-btn px-5 py-3 fs-3 fw-bold rounded-pill shadow">
                                <i class="fas fa-hand-paper me-2"></i>CÓ MẶT
                            </button>
                        </form>
                    <?php else: ?>
                        <div class="text-success"><i class="fas fa-check-circle fa-5x mb-3"></i><h2 class="fw-bold">ĐIỂM DANH THÀNH CÔNG!</h2></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="row justify-content-center mb-4">
            <div class="col-md-6">
                <div class="card shadow-sm border-0 text-center p-4">
                    <div class="display-1 fw-bold <?php echo $color; ?> mb-2"><?php echo $rate; ?>%</div>
                    <h6 class="text-muted mb-4 text-uppercase">Tỷ lệ chuyên cần</h6>
                    <div class="d-flex justify-content-center gap-4">
                        <div class="px-3 py-2 bg-success bg-opacity-10 rounded"><strong class="d-block text-success h4 mb-0"><?php echo $present_count; ?></strong> Có mặt</div>
                        <div class="px-3 py-2 bg-danger bg-opacity-10 rounded"><strong class="d-block text-danger h4 mb-0"><?php echo $att_summary['absent']; ?></strong> Vắng</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0">
            <div class="card-header bg-white fw-bold py-3">Lịch sử chi tiết</div>
            <div class="table-responsive">
                <table class="table table-striped mb-0 align-middle">
                    <thead><tr><th class="ps-4">Ngày</th><th>Giáo viên</th><th>Trạng thái</th></tr></thead>
                    <tbody>
                        <?php foreach($my_attendance_history as $h): ?>
                        <tr>
                            <td class="ps-4"><?php echo date("d/m/Y H:i", strtotime($h['created_at'])); ?></td>
                            <td><?php echo $h['teacher_username']; ?></td>
                            <td>
                                <?php if($h['status'] == 'present'): ?>
                                    <span class="badge bg-success">Có mặt</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Vắng</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if($role == 'teacher' && $active_session): ?>
<script>setTimeout(function(){ location.reload(); }, 10000);</script>
<?php endif; ?>
</body>
</html>