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

// --- CẤU HÌNH LỚP & MÔN HỌC ---
$all_classes = isset($SYSTEM_CLASSES) ? $SYSTEM_CLASSES : ['10A1', '10A2', '10A3', '11A1', '11A2', '11A3', '12A1', '12A2', '12A3'];
$SUBJECTS = isset($SYSTEM_SUBJECTS) ? $SYSTEM_SUBJECTS : [
    'Toán', 'Vật lý', 'Hóa học', 'Sinh học', 'Tin học', 
    'Ngữ văn', 'Lịch sử', 'Địa lý', 'Tiếng Anh', 
    'GDCD', 'Công nghệ', 'Thể dục'
];

// 2. XỬ LÝ POST
$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // A. TẠO BÀI THI (GV)
    if (isset($_POST['create_exam']) && $role == 'teacher') {
        $title = trim(strip_tags($_POST['title']));
        $subject = $_POST['subject'];
        $class = $_POST['class_assigned'];
        $start = $_POST['start_time'];
        $duration = intval($_POST['duration']);

        $stmt = $conn->prepare("INSERT INTO exams (title, subject, class_assigned, start_time, duration, teacher_username) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssis", $title, $subject, $class, $start, $duration, $username);
        
        if ($stmt->execute()) {
            $message = "Tạo bài kiểm tra thành công!";
            
            // BULK INSERT NOTIFICATION
            $stmt_st = $conn->prepare("SELECT username FROM users WHERE class_name = ? AND role = 'student'");
            $stmt_st->bind_param("s", $class);
            $stmt_st->execute();
            $res_students = $stmt_st->get_result();
            
            $notif_values = [];
            $msg_content = $conn->real_escape_string("Bài kiểm tra mới môn $subject: $title");
            
            while ($st = $res_students->fetch_assoc()) {
                $u_safe = $conn->real_escape_string($st['username']);
                $notif_values[] = "('$u_safe', '$msg_content', 'homework', 'quanlynhaplieu/baikiemtra.php')";
            }
            
            if (!empty($notif_values)) {
                $sql_bulk = "INSERT INTO notifications (receiver_username, message, type, link) VALUES " . implode(',', $notif_values);
                $conn->query($sql_bulk);
            }
        } else {
            $message = "Lỗi: " . $conn->error;
        }
    }

    // B. XÓA BÀI THI (GV)
    if (isset($_POST['delete_exam_id']) && $role == 'teacher') {
        $del_id = intval($_POST['delete_exam_id']);
        $stmt = $conn->prepare("DELETE FROM exams WHERE id = ? AND teacher_username = ?");
        $stmt->bind_param("is", $del_id, $username);
        $stmt->execute();
        $message = "Đã xóa bài kiểm tra.";
    }

    // C. LƯU ĐIỂM (GV)
    if (isset($_POST['save_grades']) && $role == 'teacher') {
        $exam_id = intval($_POST['exam_id']);
        $scores = $_POST['scores']; 
        $notes = $_POST['notes'];   

        // Lấy thông tin bài thi
        $stmt_ex = $conn->prepare("SELECT title FROM exams WHERE id = ?");
        $stmt_ex->bind_param("i", $exam_id);
        $stmt_ex->execute();
        $ex_info = $stmt_ex->get_result()->fetch_assoc();
        $exam_title = $ex_info['title'] ?? 'Bài kiểm tra';

        $stmt_upsert = $conn->prepare("INSERT INTO exam_results (exam_id, student_id, score, note) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE score = VALUES(score), note = VALUES(note)");

        foreach ($scores as $student_id => $score_val) {
            if ($score_val !== '') {
                $note_val = trim(strip_tags($notes[$student_id] ?? ''));
                $score_float = floatval($score_val);
                
                $stmt_upsert->bind_param("isds", $exam_id, $student_id, $score_float, $note_val);
                if ($stmt_upsert->execute()) {
                    // Gửi thông báo cá nhân
                    $stmt_u = $conn->prepare("SELECT username FROM users WHERE unique_id = ?");
                    $stmt_u->bind_param("s", $student_id);
                    $stmt_u->execute();
                    $u_row = $stmt_u->get_result()->fetch_assoc();
                    if ($u_row && function_exists('sendNotification')) {
                        sendNotification($conn, $u_row['username'], "Đã có điểm: $exam_title. Điểm: $score_float", "grade", "quanlynhaplieu/baikiemtra.php");
                    }
                }
            }
        }
        header("Location: baikiemtra.php?msg=graded");
        exit();
    }
}

// 3. LOGIC CHUẨN BỊ DỮ LIỆU HIỂN THỊ

// --- ADMIN: THỐNG KÊ ---
$stats = null;
if ($role == 'admin') {
    $filter_class = $_GET['class'] ?? 'all';
    $filter_subj = $_GET['subject'] ?? 'all';
    
    // Whitelist filter values
    $class_condition = "";
    if ($filter_class != 'all') {
        $class_condition = "AND e.class_assigned = '" . $conn->real_escape_string($filter_class) . "'";
    }

    $subj_condition = "";
    if ($filter_subj != 'all') {
        $subj_condition = "AND e.subject = '" . $conn->real_escape_string($filter_subj) . "'";
    }

    $sql = "SELECT 
                COUNT(r.score) as total,
                AVG(r.score) as avg_score,
                SUM(CASE WHEN r.score >= 5 THEN 1 ELSE 0 END) as pass_count,
                SUM(CASE WHEN r.score >= 8 THEN 1 ELSE 0 END) as gioi,
                SUM(CASE WHEN r.score >= 6.5 AND r.score < 8 THEN 1 ELSE 0 END) as kha,
                SUM(CASE WHEN r.score >= 5 AND r.score < 6.5 THEN 1 ELSE 0 END) as tb,
                SUM(CASE WHEN r.score < 5 THEN 1 ELSE 0 END) as yeu
            FROM exam_results r
            JOIN exams e ON r.exam_id = e.id
            WHERE 1=1 $class_condition $subj_condition";
    
    $stats = $conn->query($sql)->fetch_assoc();
    $total = $stats['total'] > 0 ? $stats['total'] : 1;
    $stats['avg_score'] = round($stats['avg_score'] ?? 0, 2);
}

// --- TEACHER: DANH SÁCH BÀI THI & CHẤM ĐIỂM ---
$exams = [];
$grading_students = [];
$grading_exam_id = isset($_GET['grading_exam_id']) ? intval($_GET['grading_exam_id']) : null;

if ($role == 'teacher') {
    $stmt = $conn->prepare("SELECT * FROM exams WHERE teacher_username = ? ORDER BY start_time DESC");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $exams = $stmt->get_result();

    if ($grading_exam_id) {
        $stmt_info = $conn->prepare("SELECT class_assigned FROM exams WHERE id = ? AND teacher_username = ?");
        $stmt_info->bind_param("is", $grading_exam_id, $username);
        $stmt_info->execute();
        $ex_res = $stmt_info->get_result();
        
        if ($ex_res->num_rows > 0) {
            $ex_info = $ex_res->fetch_assoc();
            $target_class = $ex_info['class_assigned'];

            $sql_grading = "SELECT u.full_name, u.unique_id, u.class_name, r.score, r.note 
                            FROM users u 
                            LEFT JOIN exam_results r ON u.unique_id = r.student_id AND r.exam_id = ?
                            WHERE u.role = 'student' AND u.class_name = ?
                            ORDER BY u.unique_id ASC";
            
            $stmt_grading = $conn->prepare($sql_grading);
            $stmt_grading->bind_param("is", $grading_exam_id, $target_class);
            $stmt_grading->execute();
            $grading_students = $stmt_grading->get_result();
        }
    }
}

// --- STUDENT: DANH SÁCH BÀI THI ---
$my_exams = [];
if ($role == 'student') {
    $stmt_u = $conn->prepare("SELECT class_name FROM users WHERE username = ?");
    $stmt_u->bind_param("s", $username);
    $stmt_u->execute();
    $me = $stmt_u->get_result()->fetch_assoc();
    $my_class = $me['class_name'];
    
    $sql = "SELECT e.*, u.full_name as teacher_name, r.score, r.note
            FROM exams e 
            JOIN users u ON e.teacher_username = u.username
            LEFT JOIN exam_results r ON e.id = r.exam_id AND r.student_id = ?
            WHERE e.class_assigned = ? 
            ORDER BY e.start_time DESC";
    
    $stmt_my = $conn->prepare($sql);
    $my_uid = $_SESSION['unique_id'];
    $stmt_my->bind_param("ss", $my_uid, $my_class);
    $stmt_my->execute();
    $my_exams = $stmt_my->get_result();
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Bài Kiểm Tra | THPT N3T</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        html { overflow-y: scroll; } 
        body { background-color: #f7f7f7; padding-top: 60px; }
        #main-content-wrapper { margin-left: 250px; padding: 20px; }
        @media (max-width: 992px) { #main-content-wrapper { margin-left: 0; } }

        .stat-box { border: 0; border-left: 4px solid #0d6efd; background: white; transition: all 0.2s; }
        .stat-box:hover { transform: translateY(-3px); box-shadow: 0 .5rem 1rem rgba(0,0,0,.15)!important; }
        .exam-card { transition: all 0.2s; border: none; background: white; box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075); }
        .exam-card:hover { transform: translateY(-5px); box-shadow: 0 .5rem 1rem rgba(0,0,0,.15)!important; }
        .modal-blur { backdrop-filter: blur(5px); }
    </style>
</head>
<body>

<?php include '../includes/header.php'; ?>
<?php include '../includes/sidebar.php'; ?>

<div id="main-content-wrapper">
    
    <?php if ($message || isset($_GET['msg'])): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm">
            <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($message) . (($_GET['msg']??'')=='graded' ? 'Đã lưu điểm và gửi thông báo cho học sinh!' : ''); ?>
            <button class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($role == 'admin'): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-3">
                <h5 class="text-primary fw-bold mb-3"><i class="fas fa-chart-pie me-2"></i>Thống Kê Kết Quả Học Tập</h5>
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label fw-bold small">Lớp</label>
                        <select name="class" class="form-select form-select-sm">
                            <option value="all">Toàn trường</option>
                            <?php foreach($all_classes as $cls): ?>
                                <option value="<?php echo $cls; ?>" <?php if(($_GET['class']??'')==$cls) echo 'selected'; ?>>Lớp <?php echo $cls; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold small">Môn học</label>
                        <select name="subject" class="form-select form-select-sm">
                            <option value="all">Tất cả</option>
                            <?php foreach($SUBJECTS as $sub): ?>
                                <option value="<?php echo $sub; ?>" <?php if(($_GET['subject']??'')==$sub) echo 'selected'; ?>><?php echo $sub; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold"><i class="fas fa-sync me-2"></i>Cập nhật</button>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($stats && $stats['total'] > 0): ?>
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="card stat-box h-100 shadow-sm">
                        <div class="card-body">
                            <h6 class="text-muted text-uppercase small">Điểm Trung Bình</h6>
                            <h2 class="mb-0 text-primary fw-bold"><?php echo $stats['avg_score']; ?></h2>
                            <small class="text-muted">Tổng: <?php echo $stats['total']; ?> bài làm</small>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-warning text-center"><i class="fas fa-database me-2"></i>Chưa có dữ liệu thống kê phù hợp.</div>
        <?php endif; ?>
    <?php endif; ?>


    <?php if ($role == 'teacher'): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-3 d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="text-primary fw-bold mb-0"><i class="fas fa-chalkboard-teacher me-2"></i>Quản Lý & Chấm Điểm</h5>
                    <span class="text-muted small">Tạo đề thi và nhập điểm cho học sinh.</span>
                </div>
                <button class="btn btn-sm btn-primary fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#createExamModal">
                    <i class="fas fa-plus me-2"></i>Tạo đề mới
                </button>
            </div>
        </div>

        <div class="card shadow-sm border-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">Tên bài thi</th>
                            <th>Môn</th>
                            <th>Lớp</th>
                            <th>Ngày thi</th>
                            <th class="text-center">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($exams->num_rows > 0): ?>
                            <?php while($ex = $exams->fetch_assoc()): ?>
                            <tr>
                                <td class="ps-4 fw-bold"><?php echo htmlspecialchars($ex['title']); ?></td>
                                <td><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($ex['subject']); ?></span></td>
                                <td><span class="badge bg-info text-dark"><?php echo htmlspecialchars($ex['class_assigned']); ?></span></td>
                                <td><?php echo date("d/m/Y H:i", strtotime($ex['start_time'])); ?></td>
                                <td class="text-center">
                                    <a href="baikiemtra.php?grading_exam_id=<?php echo $ex['id']; ?>" class="btn btn-sm btn-success me-1 shadow-sm" title="Chấm điểm">
                                        <i class="fas fa-pen-alt"></i>
                                    </a>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Xóa bài này sẽ mất hết điểm số. Tiếp tục?');">
                                        <input type="hidden" name="delete_exam_id" value="<?php echo $ex['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger shadow-sm" title="Xóa"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="5" class="text-center py-4 text-muted">Chưa có bài kiểm tra nào.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>


    <?php if ($role == 'student'): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-3">
                <h5 class="text-primary fw-bold mb-0"><i class="fas fa-user-graduate me-2"></i>Bài Kiểm Tra Của Tôi</h5>
            </div>
        </div>
        
        <div class="row g-4">
            <?php if ($my_exams && $my_exams->num_rows > 0): ?>
                <?php while($ex = $my_exams->fetch_assoc()): 
                    $has_score = isset($ex['score']);
                ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="card h-100 exam-card">
                            <div class="card-body">
                                <div class="d-flex justify-content-between mb-3">
                                    <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill"><?php echo htmlspecialchars($ex['subject']); ?></span>
                                    <?php if($has_score): ?>
                                        <span class="badge bg-success rounded-pill">Đã có điểm</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark rounded-pill">Chưa có điểm</span>
                                    <?php endif; ?>
                                </div>
                                <h5 class="card-title fw-bold mb-2 text-dark"><?php echo htmlspecialchars($ex['title']); ?></h5>
                                <div class="small text-muted mb-3">
                                    <div class="mb-1"><i class="fas fa-user-tie me-2 w-20"></i>GV: <?php echo htmlspecialchars($ex['teacher_name']); ?></div>
                                    <div><i class="fas fa-clock me-2 w-20"></i>Thời lượng: <?php echo $ex['duration']; ?> phút</div>
                                </div>
                                <hr class="my-2">
                                <?php if($has_score): ?>
                                    <div class="text-center mt-3">
                                        <div class="display-4 fw-bold text-success mb-0"><?php echo $ex['score']; ?></div>
                                        <div class="small fst-italic text-muted"><?php echo $ex['note'] ? "(".htmlspecialchars($ex['note']).")" : "Không có nhận xét"; ?></div>
                                    </div>
                                <?php else: ?>
                                    <div class="d-grid mt-3">
                                        <button class="btn btn-outline-primary fw-bold" onclick="alert('Chức năng làm bài online đang phát triển!')">
                                            <i class="fas fa-play-circle me-2"></i>Vào làm bài
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="col-12 text-center py-5 text-muted">
                    <i class="fas fa-clipboard-list fa-3x mb-3 opacity-50"></i><br>Bạn chưa có bài kiểm tra nào.
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

</div> 

<?php if ($role == 'teacher'): ?>
<div class="modal fade" id="createExamModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Tạo Bài Kiểm Tra Mới</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Tên bài kiểm tra</label>
                        <input type="text" name="title" class="form-control" required placeholder="VD: Kiểm tra 15 phút Đại số">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">Môn học</label>
                            <select name="subject" class="form-select">
                                <?php foreach($SUBJECTS as $sub): ?>
                                    <option value="<?php echo $sub; ?>"><?php echo $sub; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">Lớp áp dụng</label>
                            <select name="class_assigned" class="form-select">
                                <?php foreach($all_classes as $cls): ?>
                                    <option value="<?php echo $cls; ?>"><?php echo $cls; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">Thời gian bắt đầu</label>
                            <input type="datetime-local" name="start_time" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">Thời lượng (phút)</label>
                            <input type="number" name="duration" class="form-control" value="45" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" name="create_exam" class="btn btn-primary">Đăng bài & Gửi thông báo</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if ($grading_exam_id && !empty($grading_students)): ?>
<div class="modal fade show modal-blur" id="gradingModal" tabindex="-1" style="display: block; background: rgba(0,0,0,0.5);">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content shadow-lg">
            <form method="POST">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Nhập Điểm Bài Thi (ID: <?php echo $grading_exam_id; ?>)</h5>
                    <a href="baikiemtra.php" class="btn-close btn-close-white"></a>
                </div>
                <div class="modal-body bg-light">
                    <input type="hidden" name="exam_id" value="<?php echo $grading_exam_id; ?>">
                    <div class="card border-0 shadow-sm">
                        <div class="table-responsive">
                            <table class="table table-bordered mb-0">
                                <thead class="table-light">
                                    <tr class="text-center">
                                        <th width="15%">MSSV</th>
                                        <th width="30%">Họ Tên</th>
                                        <th width="20%">Điểm (0-10)</th>
                                        <th>Ghi chú / Nhận xét</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($stu = $grading_students->fetch_assoc()): ?>
                                    <tr>
                                        <td class="text-center align-middle fw-bold text-secondary"><?php echo htmlspecialchars($stu['unique_id']); ?></td>
                                        <td class="align-middle"><?php echo htmlspecialchars($stu['full_name']); ?></td>
                                        <td class="align-middle">
                                            <input type="number" step="0.1" min="0" max="10" 
                                                   name="scores[<?php echo $stu['unique_id']; ?>]" 
                                                   value="<?php echo $stu['score']; ?>" 
                                                   class="form-control text-center fw-bold text-primary border-primary" placeholder="-">
                                        </td>
                                        <td class="align-middle">
                                            <input type="text" name="notes[<?php echo $stu['unique_id']; ?>]" 
                                                   value="<?php echo htmlspecialchars($stu['note'] ?? ''); ?>" 
                                                   class="form-control form-control-sm" placeholder="Nhập ghi chú...">
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <a href="baikiemtra.php" class="btn btn-secondary">Hủy bỏ</a>
                    <button type="submit" name="save_grades" class="btn btn-success fw-bold"><i class="fas fa-save me-2"></i>Lưu & Công bố điểm</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>