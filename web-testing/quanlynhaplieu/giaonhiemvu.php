<?php
session_start();
include '../db.php';

// 1. KIỂM TRA ĐĂNG NHẬP
if (!isset($_SESSION['username'])) {
    header("Location: ../login.php");
    exit();
}

$username = $_SESSION['username'];
$role = $_SESSION['role'] ?? 'student';
$full_name = $_SESSION['full_name'] ?? $username;
$message = "";

// --- CẤU HÌNH LỚP HỌC ---
$all_classes = isset($SYSTEM_CLASSES) ? $SYSTEM_CLASSES : ['10A1', '10A2', '10A3', '11A1', '11A2', '11A3', '12A1', '12A2', '12A3'];

// 2. XỬ LÝ CÁC HÀNH ĐỘNG (POST)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // A. TẠO NHIỆM VỤ
    if (isset($_POST['create_task'])) {
        $title = trim(strip_tags($_POST['title']));
        $desc = trim(strip_tags($_POST['description']));
        $deadline = $_POST['deadline'];
        
        // Admin giao cho GV
        if ($role == 'admin') {
            $assignee = $_POST['assignee']; 
            $stmt = $conn->prepare("INSERT INTO tasks (title, description, assignee_username, deadline, created_by) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $title, $desc, $assignee, $deadline, $username);
            if ($stmt->execute()) {
                $message = "Đã giao việc cho giáo viên!";
                if(function_exists('sendNotification')) sendNotification($conn, $assignee, "Admin đã giao nhiệm vụ mới: $title", "system", "quanlynhaplieu/giaonhiemvu.php");
            }
        }
        // GV giao cho HS (Hoặc cả lớp)
        elseif ($role == 'teacher') {
            $target_type = $_POST['target_type']; 
            $target_value = $_POST['target_value']; 

            if ($target_type == 'student') {
                // Giao cá nhân
                $stmt = $conn->prepare("INSERT INTO tasks (title, description, assignee_username, deadline, created_by) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("sssss", $title, $desc, $target_value, $deadline, $username);
                $stmt->execute();
                if(function_exists('sendNotification')) sendNotification($conn, $target_value, "GV $full_name giao bài tập: $title", "homework", "quanlynhaplieu/giaonhiemvu.php");
                $message = "Đã giao nhiệm vụ cho học sinh!";
            } elseif ($target_type == 'class') {
                // Giao cả lớp (Tối ưu Bulk Insert Notification)
                $stmt_list = $conn->prepare("SELECT username FROM users WHERE class_name = ? AND role = 'student'");
                $stmt_list->bind_param("s", $target_value);
                $stmt_list->execute();
                $res_list = $stmt_list->get_result();
                
                $count = 0;
                if ($res_list->num_rows > 0) {
                    $stmt_ins = $conn->prepare("INSERT INTO tasks (title, description, assignee_username, deadline, created_by) VALUES (?, ?, ?, ?, ?)");
                    $notif_values = [];
                    $msg_content = $conn->real_escape_string("GV $full_name giao bài tập: $title");

                    while ($st = $res_list->fetch_assoc()) {
                        // Insert Task
                        $stmt_ins->bind_param("sssss", $title, $desc, $st['username'], $deadline, $username);
                        $stmt_ins->execute();
                        
                        // Prepare Notification Value
                        $u_safe = $conn->real_escape_string($st['username']);
                        $notif_values[] = "('$u_safe', '$msg_content', 'homework', 'quanlynhaplieu/giaonhiemvu.php')";
                        $count++;
                    }
                    
                    // Bulk Insert Notification
                    if (!empty($notif_values)) {
                        $sql_bulk = "INSERT INTO notifications (receiver_username, message, type, link) VALUES " . implode(',', $notif_values);
                        $conn->query($sql_bulk);
                    }

                    $message = "Đã giao nhiệm vụ cho $count học sinh lớp $target_value!";
                } else {
                    $message = "Lớp này chưa có học sinh nào!";
                }
            }
        }
    }

    // B. NGƯỜI NHẬN GỬI BÁO CÁO
    if (isset($_POST['submit_report'])) {
        $task_id = intval($_POST['task_id']);
        $content = trim(strip_tags($_POST['response_content']));

        $stmt = $conn->prepare("UPDATE tasks SET response_content = ?, status = 'submitted' WHERE id = ? AND assignee_username = ?");
        $stmt->bind_param("sis", $content, $task_id, $username);
        
        if ($stmt->execute()) {
            $message = "Đã gửi báo cáo thành công!";
            $q = $conn->query("SELECT created_by, title FROM tasks WHERE id = $task_id");
            $t_info = $q->fetch_assoc();
            if($t_info && function_exists('sendNotification')) {
                sendNotification($conn, $t_info['created_by'], "$username đã nộp báo cáo: ".$t_info['title'], "system", "quanlynhaplieu/giaonhiemvu.php");
            }
        }
    }

    // C. NGƯỜI GIAO DUYỆT BÁO CÁO
    if (isset($_POST['review_task'])) {
        $task_id = intval($_POST['task_id']);
        $status = $_POST['review_status']; // 'completed' or 'rejected'

        $stmt = $conn->prepare("UPDATE tasks SET status = ? WHERE id = ? AND created_by = ?");
        $stmt->bind_param("sis", $status, $task_id, $username);
        $stmt->execute();
        
        $message = ($status == 'completed') ? "Đã xác nhận hoàn thành!" : "Đã yêu cầu làm lại!";
        
        $q = $conn->query("SELECT assignee_username, title FROM tasks WHERE id = $task_id");
        $t_info = $q->fetch_assoc();
        if($t_info) {
            $msg_noti = ($status == 'completed') ? "Bài tập/Nhiệm vụ '".$t_info['title']."' đã được duyệt!" : "Bài tập '".$t_info['title']."' bị trả lại!";
            if(function_exists('sendNotification')) sendNotification($conn, $t_info['assignee_username'], $msg_noti, "grade", "quanlynhaplieu/giaonhiemvu.php");
        }
    }
}

// 3. LẤY DỮ LIỆU HIỂN THỊ
$teachers = [];
if ($role == 'admin') {
    $teachers = $conn->query("SELECT username, full_name FROM users WHERE role = 'teacher'");
}

$students = [];
if ($role == 'teacher') {
    $students = $conn->query("SELECT username, full_name, class_name FROM users WHERE role = 'student' ORDER BY class_name, full_name");
}

// LẤY DANH SÁCH NHIỆM VỤ
$incoming_tasks = null;
$outgoing_tasks = null;

// 1. Incoming
$stmt_in = $conn->prepare("SELECT t.*, u.full_name as creator_name FROM tasks t LEFT JOIN users u ON t.created_by = u.username WHERE t.assignee_username = ? ORDER BY deadline ASC");
$stmt_in->bind_param("s", $username);
$stmt_in->execute();
$incoming_tasks = $stmt_in->get_result();

// 2. Outgoing
if ($role == 'admin' || $role == 'teacher') {
    $stmt_out = $conn->prepare("SELECT t.*, u.full_name as assignee_name, u.class_name 
                                FROM tasks t 
                                LEFT JOIN users u ON t.assignee_username = u.username 
                                WHERE t.created_by = ? 
                                ORDER BY t.created_at DESC");
    $stmt_out->bind_param("s", $username);
    $stmt_out->execute();
    $outgoing_tasks = $stmt_out->get_result();
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Nhiệm Vụ | THPT N3T</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        html { overflow-y: scroll; } 
        body { background-color: #f7f7f7; padding-top: 60px; }
        #main-content-wrapper { margin-left: 250px; padding: 20px; }
        @media (max-width: 992px) { #main-content-wrapper { margin-left: 0; } }

        .task-card { border: 0; border-left: 5px solid #6c757d; transition: all 0.2s; background: white; box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075); }
        .task-card:hover { transform: translateY(-3px); box-shadow: 0 .5rem 1rem rgba(0,0,0,.15)!important; }
        
        .border-pending { border-left-color: #ffc107 !important; }
        .border-submitted { border-left-color: #0d6efd !important; }
        .border-completed { border-left-color: #198754 !important; }
        .border-rejected { border-left-color: #dc3545 !important; }
        
        .nav-tabs .nav-link.active { color: #0d6efd; font-weight: bold; border-bottom: 2px solid #0d6efd; }
        .nav-tabs .nav-link { color: #6c757d; }
    </style>
</head>
<body>

<?php include '../includes/header.php'; ?>
<?php include '../includes/sidebar.php'; ?>

<div id="main-content-wrapper">
    
    <?php if ($message): ?>
        <div class="alert alert-info alert-dismissible fade show shadow-sm">
            <i class="fas fa-info-circle me-2"></i><?php echo htmlspecialchars($message); ?>
            <button class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-3 d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h5 class="text-primary fw-bold mb-0"><i class="fas fa-tasks me-2"></i>Quản Lý Nhiệm Vụ</h5>
                <span class="text-muted small">Theo dõi và báo cáo tiến độ công việc/học tập.</span>
            </div>
            
            <?php if ($role == 'admin' || $role == 'teacher'): ?>
            <button class="btn btn-sm btn-success fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#createTaskModal">
                <i class="fas fa-plus-circle me-1"></i><?php echo ($role=='admin')?'Giao việc GV':'Giao bài tập HS'; ?>
            </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($role == 'teacher'): ?>
        <ul class="nav nav-tabs mb-4 border-bottom-0" id="taskTabs" role="tablist">
            <li class="nav-item">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#incoming" type="button">
                    <i class="fas fa-inbox me-2"></i>Nhiệm vụ cần làm
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#outgoing" type="button">
                    <i class="fas fa-paper-plane me-2"></i>Đã giao cho Học sinh
                </button>
            </li>
        </ul>
    <?php endif; ?>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="incoming">
            <?php if ($role == 'teacher' || $role == 'student'): ?>
                <div class="row g-3">
                    <?php if ($incoming_tasks && $incoming_tasks->num_rows > 0): ?>
                        <?php while($task = $incoming_tasks->fetch_assoc()): ?>
                            <?php 
                                $statusBadge = '';
                                $borderClass = '';
                                switch ($task['status']) {
                                    case 'pending': $statusBadge = '<span class="badge bg-warning text-dark">Đang làm</span>'; $borderClass = 'border-pending'; break;
                                    case 'submitted': $statusBadge = '<span class="badge bg-primary">Đã nộp</span>'; $borderClass = 'border-submitted'; break;
                                    case 'completed': $statusBadge = '<span class="badge bg-success">Hoàn thành</span>'; $borderClass = 'border-completed'; break;
                                    case 'rejected': $statusBadge = '<span class="badge bg-danger">Làm lại</span>'; $borderClass = 'border-rejected'; break;
                                }
                            ?>
                            <div class="col-md-6 col-xl-4">
                                <div class="card h-100 task-card <?php echo $borderClass; ?>">
                                    <div class="card-body d-flex flex-column">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <h6 class="card-title fw-bold text-dark mb-0 text-truncate" style="max-width: 70%;" title="<?php echo htmlspecialchars($task['title']); ?>"><?php echo htmlspecialchars($task['title']); ?></h6>
                                            <?php echo $statusBadge; ?>
                                        </div>
                                        <div class="small text-muted mb-3">
                                            <i class="fas fa-arrow-down text-danger me-1"></i>Từ: <strong><?php echo htmlspecialchars($task['creator_name']); ?></strong>
                                        </div>
                                        <p class="card-text text-secondary flex-grow-1 small bg-light p-2 rounded mb-3" style="min-height: 40px;"><?php echo nl2br(htmlspecialchars($task['description'])); ?></p>
                                        <div class="d-flex justify-content-between align-items-end mt-auto">
                                            <div class="small <?php echo (strtotime($task['deadline']) < time() && $task['status']!='completed') ? 'text-danger fw-bold' : 'text-muted'; ?>">
                                                <i class="far fa-clock me-1"></i>Hạn: <?php echo date("d/m/Y", strtotime($task['deadline'])); ?>
                                            </div>
                                            <?php if (($task['status'] == 'pending' || $task['status'] == 'rejected')): ?>
                                                <button class="btn btn-sm btn-primary shadow-sm" onclick="openReportModal(<?php echo $task['id']; ?>)">
                                                    <i class="fas fa-file-upload me-1"></i>Nộp bài
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="col-12 text-center py-5 text-muted">
                            <i class="fas fa-mug-hot fa-3x mb-3 opacity-50"></i><br>Tuyệt vời! Bạn không có nhiệm vụ nào tồn đọng.
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            
            <?php if ($role == 'admin'): ?>
                <div class="alert alert-warning"><i class="fas fa-info-circle"></i> Admin vui lòng kiểm tra tab "Đã giao".</div>
            <?php endif; ?>
        </div>

        <div class="tab-pane fade <?php echo ($role == 'admin') ? 'show active' : ''; ?>" id="outgoing">
            <?php if ($role == 'admin' || $role == 'teacher'): ?>
                <h6 class="text-uppercase text-secondary fw-bold mb-3 small pb-2"><i class="fas fa-list me-2"></i>Danh sách đã giao</h6>
                <div class="row g-3">
                    <?php if ($outgoing_tasks && $outgoing_tasks->num_rows > 0): ?>
                        <?php while($task = $outgoing_tasks->fetch_assoc()): ?>
                            <?php 
                                $statusBadge = '';
                                $borderClass = '';
                                switch ($task['status']) {
                                    case 'pending': $statusBadge = '<span class="badge bg-warning text-dark">Chờ làm</span>'; $borderClass = 'border-pending'; break;
                                    case 'submitted': $statusBadge = '<span class="badge bg-primary">Đã nộp</span>'; $borderClass = 'border-submitted'; break;
                                    case 'completed': $statusBadge = '<span class="badge bg-success">Đã duyệt</span>'; $borderClass = 'border-completed'; break;
                                    case 'rejected': $statusBadge = '<span class="badge bg-danger">Yêu cầu lại</span>'; $borderClass = 'border-rejected'; break;
                                }
                            ?>
                            <div class="col-md-6 col-xl-4">
                                <div class="card h-100 task-card <?php echo $borderClass; ?>">
                                    <div class="card-body d-flex flex-column">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <h6 class="card-title fw-bold text-dark mb-0 text-truncate" style="max-width: 70%;" title="<?php echo htmlspecialchars($task['title']); ?>"><?php echo htmlspecialchars($task['title']); ?></h6>
                                            <?php echo $statusBadge; ?>
                                        </div>
                                        <div class="small text-muted mb-2">
                                            <i class="fas fa-arrow-up text-success me-1"></i>Giao cho: <strong><?php echo htmlspecialchars($task['assignee_name']); ?></strong>
                                            <?php if(isset($task['class_name'])) echo "<span class='badge bg-light text-dark border ms-1'>".htmlspecialchars($task['class_name'])."</span>"; ?>
                                        </div>
                                        <p class="card-text text-secondary flex-grow-1 small" style="min-height: 20px;"><?php echo nl2br(htmlspecialchars($task['description'])); ?></p>
                                        <div class="d-flex justify-content-between align-items-end mt-2 pt-2 border-top">
                                            <div class="small text-muted"><i class="far fa-clock me-1"></i><?php echo date("d/m", strtotime($task['deadline'])); ?></div>
                                            <?php if ($task['status'] == 'submitted'): ?>
                                                <button class="btn btn-sm btn-info text-white shadow-sm fw-bold" onclick="openReviewModal(<?php echo $task['id']; ?>, '<?php echo htmlspecialchars(addslashes($task['response_content'])); ?>')">
                                                    <i class="fas fa-check-double me-1"></i>Chấm bài
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="col-12 text-center py-5 text-muted">
                            <i class="fas fa-clipboard-check fa-3x mb-3 opacity-50"></i><br>Bạn chưa giao nhiệm vụ nào.
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($role == 'admin' || $role == 'teacher'): ?>
<div class="modal fade" id="createTaskModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Giao Nhiệm Vụ Mới</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Tiêu đề</label>
                        <input type="text" name="title" class="form-control" required placeholder="VD: Làm bài tập SGK trang 50">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Mô tả chi tiết</label>
                        <textarea name="description" class="form-control" rows="3" required></textarea>
                    </div>

                    <?php if ($role == 'admin'): ?>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Giao cho Giáo viên:</label>
                            <select name="assignee" class="form-select" required>
                                <option value="">-- Chọn giáo viên --</option>
                                <?php while($t = $teachers->fetch_assoc()): ?>
                                    <option value="<?php echo htmlspecialchars($t['username']); ?>"><?php echo htmlspecialchars($t['full_name']); ?> (<?php echo htmlspecialchars($t['username']); ?>)</option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <?php if ($role == 'teacher'): ?>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Đối tượng:</label>
                            <div class="d-flex gap-3 mb-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="target_type" value="class" checked onchange="toggleTarget('class')">
                                    <label class="form-check-label">Cả lớp</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="target_type" value="student" onchange="toggleTarget('student')">
                                    <label class="form-check-label">Cá nhân</label>
                                </div>
                            </div>
                            
                            <select name="target_value" id="select_class" class="form-select">
                                <?php foreach($all_classes as $cls): ?>
                                    <option value="<?php echo htmlspecialchars($cls); ?>">Lớp <?php echo htmlspecialchars($cls); ?></option>
                                <?php endforeach; ?>
                            </select>

                            <select name="target_value" id="select_student" class="form-select d-none" disabled>
                                <?php if($students): $students->data_seek(0); while($s = $students->fetch_assoc()): ?>
                                    <option value="<?php echo htmlspecialchars($s['username']); ?>">
                                        <?php echo htmlspecialchars($s['full_name']); ?> (Lớp <?php echo htmlspecialchars($s['class_name']); ?>)
                                    </option>
                                <?php endwhile; endif; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Hạn chót</label>
                        <input type="date" name="deadline" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" name="create_task" class="btn btn-success">Xác nhận giao</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="modal fade" id="reportModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Báo Cáo / Nộp Bài</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="task_id" id="reportTaskId">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Nội dung báo cáo:</label>
                        <textarea name="response_content" class="form-control" rows="5" placeholder="Nhập kết quả, link bài làm..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" name="submit_report" class="btn btn-primary">Gửi đi</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="reviewModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title">Duyệt Kết Quả</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="task_id" id="reviewTaskId">
                    <div class="mb-3">
                        <label class="fw-bold text-secondary">Nội dung báo cáo:</label>
                        <div class="p-3 bg-light rounded border text-break" id="reviewContentDisplay">...</div>
                    </div>
                    <p class="text-muted small">Bạn đánh giá kết quả này như thế nào?</p>
                </div>
                <div class="modal-footer">
                    <button type="submit" name="review_task" class="btn btn-outline-danger" onclick="this.form.review_status.value='rejected'">
                        <i class="fas fa-times me-1"></i>Chưa đạt
                    </button>
                    <button type="submit" name="review_task" class="btn btn-success text-white" onclick="this.form.review_status.value='completed'">
                        <i class="fas fa-check me-1"></i>Hoàn thành
                    </button>
                    <input type="hidden" name="review_status" value="">
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function openReportModal(id) {
        document.getElementById('reportTaskId').value = id;
        new bootstrap.Modal(document.getElementById('reportModal')).show();
    }

    function openReviewModal(id, content) {
        document.getElementById('reviewTaskId').value = id;
        document.getElementById('reviewContentDisplay').innerText = content;
        new bootstrap.Modal(document.getElementById('reviewModal')).show();
    }

    function toggleTarget(type) {
        const selClass = document.getElementById('select_class');
        const selStudent = document.getElementById('select_student');
        if (type === 'class') {
            selClass.classList.remove('d-none'); selClass.disabled = false;
            selStudent.classList.add('d-none'); selStudent.disabled = true;
        } else {
            selClass.classList.add('d-none'); selClass.disabled = true;
            selStudent.classList.remove('d-none'); selStudent.disabled = false;
        }
    }
</script>
</body>
</html>