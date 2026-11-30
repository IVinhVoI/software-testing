<?php
session_start(); 
include 'db.php'; // Đã sửa đường dẫn đúng cho thư mục gốc

// 1. KIỂM TRA ĐĂNG NHẬP
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];
$role = $_SESSION['role'] ?? 'student';
$full_name = $_SESSION['full_name'] ?? $username;

// Danh sách môn học (Đồng bộ với profile.php)
$SUBJECTS = [
    'Toán', 'Vật lý', 'Hóa học', 'Sinh học', 'Tin học', 
    'Ngữ văn', 'Lịch sử', 'Địa lý', 'Tiếng Anh', 
    'GDCD', 'Công nghệ', 'Thể dục'
];

// 2. XỬ LÝ THÊM TIẾT HỌC (POST)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_session']) && $role == 'teacher') {
    $subject = $_POST['subject'];
    // [BẢO MẬT] Làm sạch dữ liệu đầu vào
    $name = trim(strip_tags($_POST['lesson_name']));
    $time = $_POST['session_time'];
    // Đã xóa trường 'room' từ form, gán mặc định hoặc để trống
    $room = 'P.Hoc'; 
    $materials = trim(strip_tags($_POST['materials']));

    $stmt = $conn->prepare("INSERT INTO class_sessions (subject, lesson_name, session_time, room, materials, teacher_username, teacher_full_name) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssssss", $subject, $name, $time, $room, $materials, $username, $full_name);
    
    if ($stmt->execute()) {
        // --- GỬI THÔNG BÁO (BULK INSERT) ---
        $msg_content = "GV $full_name vừa thêm tiết học môn $subject: $name";
        
        // Lấy danh sách học sinh
        $sql_students = "SELECT username FROM users WHERE role = 'student'";
        $res_students = $conn->query($sql_students);
        
        if ($res_students->num_rows > 0) {
            $values = [];
            while ($st = $res_students->fetch_assoc()) {
                $u_safe = $conn->real_escape_string($st['username']);
                $m_safe = $conn->real_escape_string($msg_content);
                $values[] = "('$u_safe', '$m_safe', 'schedule', 'tiethoc.php')";
            }
            
            if (!empty($values)) {
                $sql_bulk = "INSERT INTO notifications (receiver_username, message, type, link) VALUES " . implode(',', $values);
                $conn->query($sql_bulk);
            }
        }
        
        header("Location: tiethoc.php?msg=added");
        exit();
    }
}

// 3. XỬ LÝ XÓA (GET)
if (isset($_GET['delete_id']) && $role == 'teacher') {
    $del_id = intval($_GET['delete_id']);
    $stmt = $conn->prepare("DELETE FROM class_sessions WHERE id = ? AND teacher_username = ?");
    $stmt->bind_param("is", $del_id, $username);
    $stmt->execute();
    header("Location: tiethoc.php?msg=deleted");
    exit();
}

// 4. LỌC DỮ LIỆU
$filter_subject = isset($_GET['subject']) ? $_GET['subject'] : 'all';
$sql = "SELECT * FROM class_sessions";

// Validate filter input (Whitelist)
if ($filter_subject != 'all' && in_array($filter_subject, $SUBJECTS)) {
    $sql .= " WHERE subject = '" . $conn->real_escape_string($filter_subject) . "'";
}

$sql .= " ORDER BY session_time DESC";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Tiết Học | THPT N3T</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        html { overflow-y: scroll; } 
        body { background-color: #f7f7f7; padding-top: 60px; }
        #main-content-wrapper { margin-left: 250px; padding: 20px; transition: all 0.3s; }
        @media (max-width: 992px) { #main-content-wrapper { margin-left: 0; } }

        .session-card { border: 0; border-left: 5px solid #6c757d; transition: all 0.2s; box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075); }
        .session-card:hover { transform: translateY(-3px); box-shadow: 0 .5rem 1rem rgba(0,0,0,.15); }
        
        .card-math { border-left-color: #0d6efd; } 
        .card-phys { border-left-color: #6610f2; } 
        .card-chem { border-left-color: #fd7e14; } 
        .card-eng { border-left-color: #198754; } 
        .card-lit { border-left-color: #dc3545; } 
        .card-default { border-left-color: #6c757d; } 
    </style>
</head>
<body>

<?php include 'includes/header.php'; ?>
<?php include 'includes/sidebar.php'; ?>

<div id="main-content-wrapper">
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-3 d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h5 class="text-primary fw-bold mb-0"><i class="fas fa-book-open me-2"></i>Theo Dõi Tiết Học</h5>
                <span class="text-muted small">Cập nhật thông tin giảng dạy từ Giáo viên.</span>
            </div>
            
            <div class="d-flex gap-2">
                <form method="GET" id="filterForm" class="d-flex">
                    <select class="form-select form-select-sm border-secondary" name="subject" onchange="document.getElementById('filterForm').submit()" style="min-width: 150px;">
                        <option value="all" <?php if($filter_subject=='all') echo 'selected'; ?>>📚 Tất cả các môn</option>
                        <?php foreach($SUBJECTS as $sub): ?>
                            <option value="<?php echo $sub; ?>" <?php if($filter_subject==$sub) echo 'selected'; ?>><?php echo $sub; ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>

                <?php if ($role == 'teacher'): ?>
                <button class="btn btn-sm btn-success fw-bold" data-bs-toggle="modal" data-bs-target="#addSessionModal">
                    <i class="fas fa-plus me-1"></i>Thêm tiết dạy
                </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if(isset($_GET['msg'])): ?>
        <?php if($_GET['msg']=='added'): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i>Đã thêm tiết học và gửi thông báo cho học sinh!
                <button class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php elseif($_GET['msg']=='deleted'): ?>
            <div class="alert alert-warning alert-dismissible fade show">
                <i class="fas fa-trash-alt me-2"></i>Đã xóa tiết học thành công.
                <button class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <div class="row g-3">
        <?php if ($result && $result->num_rows > 0): ?>
            <?php while($row = $result->fetch_assoc()): ?>
                <?php
                    $cardClass = 'card-default';
                    switch ($row['subject']) {
                        case 'Toán': $cardClass = 'card-math'; break;
                        case 'Vật lý': $cardClass = 'card-phys'; break;
                        case 'Hóa học': $cardClass = 'card-chem'; break;
                        case 'Ngữ văn': $cardClass = 'card-lit'; break;
                        case 'Tiếng Anh': $cardClass = 'card-eng'; break;
                    }
                    $date = date("d/m/Y", strtotime($row['session_time']));
                    $time = date("H:i", strtotime($row['session_time']));
                ?>
                <div class="col-md-6 col-xl-4">
                    <div class="card h-100 session-card <?php echo $cardClass; ?>">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($row['subject']); ?></span>
                                <div class="text-end">
                                    <div class="fw-bold text-primary"><?php echo $time; ?></div>
                                    <div class="small text-muted"><?php echo $date; ?></div>
                                </div>
                            </div>
                            
                            <h5 class="card-title fw-bold mb-2 text-dark"><?php echo htmlspecialchars($row['lesson_name']); ?></h5>
                            
                            <div class="small text-secondary mb-3">
                                <div class="mb-1"><i class="fas fa-chalkboard-teacher me-2 text-muted"></i>GV: <strong><?php echo htmlspecialchars($row['teacher_full_name']); ?></strong></div>
                                </div>

                            <hr class="my-2">

                            <div class="d-flex justify-content-between align-items-center mt-2">
                                <?php if (!empty($row['materials'])): ?>
                                    <a href="<?php echo htmlspecialchars($row['materials']); ?>" target="_blank" class="btn btn-sm btn-outline-primary fw-bold" title="Mở tài liệu">
                                        <i class="fas fa-external-link-alt me-1"></i>Tài liệu
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted small fst-italic"><i class="fas fa-ban me-1"></i>Không có tài liệu</span>
                                <?php endif; ?>

                                <?php if ($role == 'teacher' && $username == $row['teacher_username']): ?>
                                    <a href="tiethoc.php?delete_id=<?php echo $row['id']; ?>" class="btn btn-sm btn-light text-danger border-0" onclick="return confirm('Bạn có chắc chắn muốn xóa tiết học này?');" title="Xóa tiết này">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="col-12 text-center py-5">
                <div class="text-muted opacity-50 mb-2"><i class="fas fa-calendar-times fa-4x"></i></div>
                <h6 class="text-muted">Chưa có tiết học nào được cập nhật.</h6>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($role == 'teacher'): ?>
<div class="modal fade" id="addSessionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Cập Nhật Tiết Dạy Mới</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Môn học</label>
                        <select class="form-select" name="subject" required>
                            <?php foreach($SUBJECTS as $sub): ?>
                                <option value="<?php echo $sub; ?>"><?php echo $sub; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Tên bài / Nội dung</label>
                        <input type="text" class="form-control" name="lesson_name" placeholder="VD: Bài 5 - Phương trình..." required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Thời gian</label>
                        <input type="datetime-local" class="form-control" name="session_time" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Link tài liệu / Ghi chú</label>
                        <textarea class="form-control" name="materials" rows="2" placeholder="Nhập link Google Drive hoặc dặn dò..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button>
                    <button type="submit" name="add_session" class="btn btn-primary">Đăng tải</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>