<?php
session_start();
include 'db.php';

// 1. KIỂM TRA ĐĂNG NHẬP
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];
$role = $_SESSION['role'] ?? 'student'; // Mặc định nếu chưa có
$fullname = $_SESSION['fullname'] ?? $username;
$message = "";

// --- CẤU HÌNH LỚP HỌC ---
$all_classes = isset($SYSTEM_CLASSES) ? $SYSTEM_CLASSES : ['10A1', '10A2', '10A3', '11A1', '11A2', '11A3', '12A1', '12A2', '12A3'];

// --- API AJAX: TRẢ VỀ LỊCH CỦA MỘT LỚP ---
if (isset($_GET['action']) && $_GET['action'] == 'get_class_schedule' && isset($_GET['class'])) {
    $cls = $_GET['class'];
    $stmt = $conn->prepare("SELECT day_of_week, period, subject FROM schedule WHERE class_name = ?");
    $stmt->bind_param("s", $cls);
    $stmt->execute();
    $res = $stmt->get_result();
    $data = [];
    while($row = $res->fetch_assoc()) {
        $data[] = $row;
    }
    echo json_encode($data);
    exit();
}

// 2. XỬ LÝ GIÁO VIÊN ĐĂNG KÝ DẠY BÙ (POST)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_lesson'])) {
    $target_class = $_POST['target_class'];
    $day = intval($_POST['day']);
    $period = intval($_POST['period']);
    $subject = trim($_POST['subject']) . " (Bù)";
    
    // Kiểm tra trùng lịch
    $check_sql = "SELECT * FROM schedule WHERE day_of_week = ? AND period = ? AND class_name = ?";
    $stmt_check = $conn->prepare($check_sql);
    $stmt_check->bind_param("iis", $day, $period, $target_class);
    $stmt_check->execute();
    
    if ($stmt_check->get_result()->num_rows > 0) {
        $message = "<div class='alert alert-danger alert-dismissible fade show'>Thất bại: Lớp $target_class đã có tiết vào Thứ $day Tiết $period!<button class='btn-close' data-bs-dismiss='alert'></button></div>";
    } else {
        $stmt = $conn->prepare("INSERT INTO schedule (day_of_week, period, class_name, subject, teacher_username, type) VALUES (?, ?, ?, ?, ?, 'extra')");
        $stmt->bind_param("iisss", $day, $period, $target_class, $subject, $username);
        
        if($stmt->execute()) {
            $message = "<div class='alert alert-success alert-dismissible fade show'>Đăng ký dạy bù thành công!<button class='btn-close' data-bs-dismiss='alert'></button></div>";
        } else {
            $message = "<div class='alert alert-danger alert-dismissible fade show'>Lỗi hệ thống: " . $conn->error . "<button class='btn-close' data-bs-dismiss='alert'></button></div>";
        }
    }
}

// 3. LẤY DỮ LIỆU TKB
$view_target = $all_classes[0]; // Mặc định lớp đầu tiên 
$view_mode = "class";

if ($role == 'student') {
    // Lấy lớp của học sinh từ DB
    $u_stmt = $conn->prepare("SELECT class_name FROM users WHERE username = ?");
    $u_stmt->bind_param("s", $username);
    $u_stmt->execute();
    $u_res = $u_stmt->get_result()->fetch_assoc();
    $view_target = !empty($u_res['class_name']) ? $u_res['class_name'] : $all_classes[0]; 
    $view_mode = 'class';
} elseif ($role == 'teacher') {
    $view_target = $username;
    $view_mode = 'teacher';
} elseif ($role == 'admin') {
    $view_target = isset($_GET['target']) && !empty($_GET['target']) ? $_GET['target'] : $all_classes[0];
    $view_mode = isset($_GET['mode']) ? $_GET['mode'] : 'class';
}

// Truy vấn dữ liệu hiển thị bảng
$sql = "";
$stmt_grid = null;

if ($view_mode == 'class') {
    $sql = "SELECT * FROM schedule WHERE class_name = ?";
} else {
    $sql = "SELECT * FROM schedule WHERE teacher_username = ?";
}

$stmt_grid = $conn->prepare($sql);
$stmt_grid->bind_param("s", $view_target);
$stmt_grid->execute();
$result = $stmt_grid->get_result();

$schedule_grid = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $schedule_grid[$row['period']][$row['day_of_week']] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thời Khóa Biểu | THPT N3T</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        html { overflow-y: scroll; } 
        body { background-color: #f7f7f7; padding-top: 60px; }
        #main-content-wrapper { margin-left: 250px; padding: 20px; transition: all 0.3s; }
        @media (max-width: 992px) { #main-content-wrapper { margin-left: 0; } }

        /* --- STYLE RIÊNG CHO THỜI KHÓA BIỂU --- */
        .tkb-wrapper { background: white; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); overflow-x: auto; width: 100%; }
        .tkb-table { width: 100%; min-width: 800px; border-collapse: collapse; table-layout: fixed; }
        .tkb-table th, .tkb-table td { border: 1px solid #dee2e6; text-align: center; vertical-align: middle; padding: 1px; position: relative; transition: all 0.3s ease; }
        .tkb-table th { background-color: #e9ecef; height: 35px; font-size: 0.8rem; text-transform: uppercase; color: #495057; }
        .tkb-table td { height: 45px; font-size: 0.8rem; }
        .tkb-table th:first-child, .tkb-table td:first-child { width: 40px; background-color: #f8f9fa; font-weight: bold; color: #6c757d; }
        
        .lesson-card { background-color: #0d6efd; color: white; border-radius: 3px; height: 100%; width: 100%; display: flex; flex-direction: column; justify-content: center; align-items: center; cursor: pointer; transition: all 0.1s; }
        .lesson-card:hover { background-color: #0b5ed7; }
        .lesson-extra { background-color: #198754 !important; } 
        
        .subject-text { font-weight: 700; font-size: 0.85em; line-height: 1.1; }
        .teacher-text { font-size: 0.7em; opacity: 0.85; font-weight: 300; line-height: 1; margin-top: 2px; }
        .break-row td { height: 20px; background-color: #fff3cd; color: #856404; font-style: italic; font-size: 0.7rem; padding: 0; }

        .highlight-today-col { background-color: #fff8e1 !important; border-left: 2px solid #ffc107; border-right: 2px solid #ffc107; }
        .highlight-today-header { background-color: #ffc107 !important; color: #000 !important; font-weight: bold; font-size: 0.9rem; border-bottom: 2px solid #ffca2c; }
        .highlight-now { background-color: #ffe082 !important; border: 2px solid #dc3545 !important; box-shadow: 0 0 15px rgba(220, 53, 69, 0.6); z-index: 10; transform: scale(1.02); animation: pulse-border 1.5s infinite; }
        @keyframes pulse-border { 0% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.7); } 70% { box-shadow: 0 0 0 6px rgba(220, 53, 69, 0); } 100% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0); } }
    </style>
</head>
<body>

<?php include 'includes/header.php'; ?>
<?php include 'includes/sidebar.php'; ?>

<div id="main-content-wrapper">
    <?php echo $message; ?>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body p-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="d-flex align-items-center">
                <i class="fas fa-filter text-primary me-2"></i>
                <strong class="me-2">Chế độ xem:</strong>
                
                <?php if ($role == 'admin'): ?>
                    <form method="GET" class="d-flex gap-2">
                        <select name="mode" class="form-select form-select-sm" style="width:120px">
                            <option value="class" <?php if($view_mode=='class') echo 'selected'; ?>>Xem Lớp</option>
                            <option value="teacher" <?php if($view_mode=='teacher') echo 'selected'; ?>>Xem GV</option>
                        </select>
                        <input type="text" name="target" value="<?php echo htmlspecialchars($view_target); ?>" class="form-control form-control-sm" style="width:150px" placeholder="Nhập tên...">
                        <button type="submit" class="btn btn-sm btn-primary">Xem</button>
                    </form>
                <?php elseif ($role == 'teacher'): ?>
                    <span class="badge bg-success">Lịch dạy của GV <?php echo htmlspecialchars($username); ?></span>
                <?php else: ?>
                    <span class="badge bg-info text-dark">Lớp <?php echo htmlspecialchars($view_target); ?></span>
                <?php endif; ?>
                
                <span class="badge bg-light text-dark border ms-2" id="live-clock"><i class="fas fa-clock me-1"></i> --:--</span>
            </div>

            <?php if ($role == 'teacher'): ?>
                <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#addLessonModal"><i class="fas fa-plus me-1"></i>Đăng ký dạy bù</button>
            <?php endif; ?>
        </div>
    </div>

    <div class="tkb-wrapper">
        <table class="tkb-table">
            <thead>
                <tr>
                    <th>Tiết</th>
                    <th data-day="2">THỨ 2</th>
                    <th data-day="3">THỨ 3</th>
                    <th data-day="4">THỨ 4</th>
                    <th data-day="5">THỨ 5</th>
                    <th data-day="6">THỨ 6</th>
                    <th data-day="7">THỨ 7</th>
                    <th data-day="0">CN</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                for ($p = 1; $p <= 10; $p++) {
                    if ($p == 6) echo '<tr class="break-row"><td colspan="8">--- NGHỈ TRƯA ---</td></tr>';
                    echo "<tr>";
                    echo "<td>$p</td>"; 
                    $days = [2, 3, 4, 5, 6, 7, 0];
                    foreach ($days as $d) {
                        echo "<td data-day='$d' data-period='$p'>";
                        if (isset($schedule_grid[$p][$d])) {
                            $lesson = $schedule_grid[$p][$d];
                            $topTxt = ($view_mode == 'teacher') ? $lesson['class_name'] : $lesson['subject'];
                            $botTxt = ($view_mode == 'teacher') ? $lesson['subject'] : $lesson['teacher_username'];
                            $extraClass = ($lesson['type'] == 'extra') ? 'lesson-extra' : '';
                            
                            $lessonJson = htmlspecialchars(json_encode($lesson), ENT_QUOTES, 'UTF-8');
                            
                            echo "<div class='lesson-card $extraClass' onclick='showLessonDetail($lessonJson)'>
                                    <span class='subject-text'>".htmlspecialchars($topTxt)."</span>
                                    <span class='teacher-text'>".htmlspecialchars($botTxt)."</span>
                                  </div>";
                        }
                        echo "</td>";
                    }
                    echo "</tr>";
                }
                ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="lessonModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Chi Tiết Tiết Học</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center" id="modal-detail-body"></div>
        </div>
    </div>
</div>

<?php if ($role == 'teacher'): ?>
<div class="modal fade" id="addLessonModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Đăng ký dạy bù/Tăng cường</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Lớp:</label>
                        <select name="target_class" id="modal_target_class" class="form-select" required>
                            <option value="" disabled selected>-- Chọn lớp để kiểm tra --</option>
                            <?php foreach($all_classes as $cls): ?>
                                <option value="<?php echo $cls; ?>"><?php echo $cls; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div id="loading_schedule" class="form-text text-primary d-none"><i class="fas fa-spinner fa-spin me-1"></i>Đang tải lịch của lớp...</div>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label">Thứ:</label>
                            <select name="day" id="modal_day" class="form-select" required disabled>
                                <option value="" selected>-- Chọn thứ --</option>
                                <option value="2">Thứ 2</option>
                                <option value="3">Thứ 3</option>
                                <option value="4">Thứ 4</option>
                                <option value="5">Thứ 5</option>
                                <option value="6">Thứ 6</option>
                                <option value="7">Thứ 7</option>
                            </select>
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label">Tiết:</label>
                            <select name="period" id="modal_period" class="form-select" required disabled>
                                <option value="">-- Chọn thứ trước --</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Môn/Nội dung:</label>
                        <input type="text" name="subject" class="form-control" placeholder="VD: Toán (Luyện đề)" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" name="add_lesson" class="btn btn-success w-100">Xác nhận thêm</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Logic JS giữ nguyên từ file cũ
    const periods = {
        1: {s: [7,0], e: [7,45]}, 2: {s: [7,50], e: [8,35]}, 3: {s: [8,40], e: [9,25]}, 4: {s: [9,35], e: [10,20]}, 5: {s: [10,25], e: [11,10]},
        6: {s: [13,0], e: [13,45]}, 7: {s: [13,50], e: [14,35]}, 8: {s: [14,40], e: [15,25]}, 9: {s: [15,35], e: [16,20]}, 10: {s: [16,25], e: [17,10]}
    };

    function updateHighlight() {
        const now = new Date();
        const jsDay = now.getDay(); 
        const currentDay = jsDay === 0 ? 0 : jsDay + 1;
        const totalMin = now.getHours() * 60 + now.getMinutes();
        document.getElementById('live-clock').innerHTML = '<i class="fas fa-clock me-1"></i>' + now.toLocaleTimeString('vi-VN', {hour:'2-digit', minute:'2-digit', second:'2-digit'});

        document.querySelectorAll('.highlight-today-col, .highlight-today-header, .highlight-now').forEach(el => {
            el.classList.remove('highlight-today-col', 'highlight-today-header', 'highlight-now');
        });

        const th = document.querySelector(`th[data-day="${currentDay}"]`);
        if(th) th.classList.add('highlight-today-header');

        document.querySelectorAll(`td[data-day="${currentDay}"]`).forEach(td => {
            td.classList.add('highlight-today-col');
            const p = parseInt(td.dataset.period);
            if(periods[p]) {
                const start = periods[p].s[0]*60 + periods[p].s[1];
                const end = periods[p].e[0]*60 + periods[p].e[1];
                if(totalMin >= start && totalMin <= end) {
                    td.classList.add('highlight-now');
                }
            }
        });
    }

    function showLessonDetail(lesson) {
        const modalBody = document.getElementById('modal-detail-body');
        modalBody.innerHTML = `
            <h4 class="text-primary fw-bold mb-3">${lesson.subject}</h4>
            <p class="mb-2"><i class="fas fa-chalkboard-teacher me-2"></i>Giáo viên: <strong>${lesson.teacher_username}</strong></p>
            <p class="mb-2"><i class="fas fa-users me-2"></i>Lớp: <strong>${lesson.class_name}</strong></p>
            <p class="mb-2"><i class="fas fa-clock me-2"></i>Thứ ${lesson.day_of_week == 0 ? 'CN' : lesson.day_of_week} - Tiết ${lesson.period}</p>
            ${lesson.type === 'extra' ? '<span class="badge bg-success">Dạy bù/Tăng cường</span>' : ''}
        `;
        new bootstrap.Modal(document.getElementById('lessonModal')).show();
    }

    setInterval(updateHighlight, 1000);
    updateHighlight();

    // Logic Ajax cho Modal
    const selectClass = document.getElementById('modal_target_class');
    const selectDay = document.getElementById('modal_day');
    const selectPeriod = document.getElementById('modal_period');
    const loading = document.getElementById('loading_schedule');
    let currentClassSchedule = [];

    if (selectClass) { 
        selectClass.addEventListener('change', function() {
            const className = this.value;
            if(!className) return;
            loading.classList.remove('d-none');
            selectDay.disabled = true; selectPeriod.disabled = true; selectDay.value = ""; selectPeriod.innerHTML = '<option value="">-- Chọn thứ trước --</option>';
            fetch(`thoikhoabieu.php?action=get_class_schedule&class=${className}`).then(r => r.json()).then(data => {
                currentClassSchedule = data; loading.classList.add('d-none'); selectDay.disabled = false; 
            }).catch(e => { console.error(e); loading.innerHTML = "Lỗi tải dữ liệu!"; });
        });

        selectDay.addEventListener('change', function() {
            const day = parseInt(this.value);
            selectPeriod.innerHTML = '<option value="">-- Chọn tiết trống --</option>';
            selectPeriod.disabled = false;
            const busyPeriods = currentClassSchedule.filter(i => i.day_of_week == day).map(i => ({ period: parseInt(i.period), subject: i.subject }));
            for (let i = 1; i <= 10; i++) {
                const isBusy = busyPeriods.find(b => b.period === i);
                const option = document.createElement('option');
                option.value = i;
                if (isBusy) {
                    option.textContent = `Tiết ${i} - ${isBusy.subject} (Kín)`; option.disabled = true; option.classList.add('text-danger'); 
                } else {
                    option.textContent = `Tiết ${i} (Trống)`; option.classList.add('text-success'); 
                }
                selectPeriod.appendChild(option);
            }
        });
    }
</script>
</body>
</html>