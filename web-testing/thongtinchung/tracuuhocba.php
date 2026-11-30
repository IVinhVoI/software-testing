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
$full_name = $_SESSION['full_name'] ?? $current_username;

$my_subject = "";
if ($current_role == 'teacher') {
    $stmt_me = $conn->prepare("SELECT subject_taught FROM users WHERE username = ?");
    $stmt_me->bind_param("s", $current_username);
    $stmt_me->execute();
    $me = $stmt_me->get_result()->fetch_assoc();
    if ($me) $my_subject = $me['subject_taught'];
}

// 2. XỬ LÝ LƯU ĐIỂM
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['save_scores'])) {
    $s_id = $_POST['student_id'];
    $subj = $_POST['subject_name'];
    
    // Nhận 4 loại điểm, nếu rỗng thì là NULL
    $s_tx = ($_POST['score_tx'] !== '') ? floatval($_POST['score_tx']) : null;
    $s_1t = ($_POST['score_1t'] !== '') ? floatval($_POST['score_1t']) : null;
    $s_gk = ($_POST['score_gk'] !== '') ? floatval($_POST['score_gk']) : null;
    $s_ck = ($_POST['score_ck'] !== '') ? floatval($_POST['score_ck']) : null;

    // Bảo mật: Chỉ GV dạy môn đó hoặc Admin
    if ($current_role == 'admin' || ($current_role == 'teacher' && $my_subject == $subj)) {
        $stmt = $conn->prepare("INSERT INTO academic_scores (student_id, subject, score_tx, score_1t, score_gk, score_ck, updated_by) 
                                VALUES (?, ?, ?, ?, ?, ?, ?) 
                                ON DUPLICATE KEY UPDATE 
                                score_tx = VALUES(score_tx), score_1t = VALUES(score_1t), 
                                score_gk = VALUES(score_gk), score_ck = VALUES(score_ck), 
                                updated_by = VALUES(updated_by)");
        $stmt->bind_param("ssdddds", $s_id, $subj, $s_tx, $s_1t, $s_gk, $s_ck, $current_username);
        $stmt->execute();
        
        // Gửi thông báo
        $u_hs = $conn->query("SELECT username FROM users WHERE unique_id = '$s_id'")->fetch_assoc();
        if($u_hs && function_exists('sendNotification')) {
            sendNotification($conn, $u_hs['username'], "Điểm môn $subj đã được cập nhật.", "grade", "thongtinchung/tracuuhocba.php");
        }
        
        header("Location: tracuuhocba.php?search=" . urlencode($s_id));
        exit();
    }
}

// 3. XỬ LÝ LƯU NHẬN XÉT
if (isset($_POST['save_comment']) && ($current_role == 'teacher' || $current_role == 'admin')) {
    $s_id = $_POST['student_id'];
    $content = trim(strip_tags($_POST['comment_content']));

    $stmt = $conn->prepare("REPLACE INTO academic_comments (student_id, teacher_username, content) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $s_id, $current_username, $content);
    $stmt->execute();
    header("Location: tracuuhocba.php?search=" . urlencode($s_id));
    exit();
}

// 4. XÁC ĐỊNH HỌC SINH
$student_id = ($current_role == 'student') ? ($_SESSION['unique_id'] ?? '') : (isset($_GET['search']) ? trim($_GET['search']) : "");

// 5. TÍNH TOÁN DỮ LIỆU
$student_info = null;
$gpa = 0;
$academic_rank = "Chưa xếp loại";
$attendance_stats = ['total' => 0, 'absent' => 0, 'rate' => 100];
$conduct_rank = "Tốt";
$teacher_comment = "";

// Cấu hình môn học (Nên lấy từ DB sau này)
$subjects_list = [
    'Toán', 'Vật lý', 'Hóa học', 'Sinh học', 'Tin học',
    'Ngữ văn', 'Lịch sử', 'Địa lý', 'Tiếng Anh', 
    'GDCD', 'Công nghệ', 'Thể dục'
];

$db_scores = [];

if (!empty($student_id)) {
    // A. Thông tin cá nhân
    $stmt = $conn->prepare("SELECT * FROM users WHERE unique_id = ? AND role = 'student'");
    $stmt->bind_param("s", $student_id);
    $stmt->execute();
    $student_info = $stmt->get_result()->fetch_assoc();

    if ($student_info) {
        // B. Lấy bảng điểm chi tiết
        $stmt_sc = $conn->prepare("SELECT * FROM academic_scores WHERE student_id = ?");
        $stmt_sc->bind_param("s", $student_id);
        $stmt_sc->execute();
        $res_sc = $stmt_sc->get_result();
        
        while($row = $res_sc->fetch_assoc()) {
            $db_scores[$row['subject']] = $row;
        }

        // Tính GPA Tổng kết
        $total_tbm = 0;
        $count_subjects = 0;

        foreach ($subjects_list as $sub) {
            if (isset($db_scores[$sub])) {
                $r = $db_scores[$sub];
                $tx = $r['score_tx']; $t1 = $r['score_1t']; $gk = $r['score_gk']; $ck = $r['score_ck'];
                
                // Chỉ tính TBM nếu đã có ít nhất 1 đầu điểm
                if (!is_null($tx) || !is_null($t1) || !is_null($gk) || !is_null($ck)) {
                    // Xử lý null thành 0 để tính toán
                    $v_tx = $tx ?? 0; $v_t1 = $t1 ?? 0; $v_gk = $gk ?? 0; $v_ck = $ck ?? 0;
                    
                    // Công thức giả định: (TX*1 + 1T*2 + GK*2 + CK*3) / 8
                    $tbm = ($v_tx*1 + $v_t1*2 + $v_gk*2 + $v_ck*3) / 8;
                    $total_tbm += $tbm;
                    $count_subjects++;
                }
            }
        }

        if ($count_subjects > 0) {
            $gpa = round($total_tbm / $count_subjects, 1);
            if ($gpa >= 8.0) $academic_rank = "GIỎI";
            elseif ($gpa >= 6.5) $academic_rank = "KHÁ";
            elseif ($gpa >= 5.0) $academic_rank = "TRUNG BÌNH";
            else $academic_rank = "YẾU";
        }

        // C. Điểm danh
        $stmt_att = $conn->prepare("SELECT status, COUNT(*) as c FROM attendance_details WHERE student_id = ? GROUP BY status");
        $stmt_att->bind_param("s", $student_id);
        $stmt_att->execute();
        $res_att = $stmt_att->get_result();
        while($row = $res_att->fetch_assoc()){
            $attendance_stats['total'] += $row['c'];
            if($row['status']=='absent') $attendance_stats['absent'] += $row['c'];
        }
        if($attendance_stats['total'] > 0){
            $rate = 1 - ($attendance_stats['absent'] / $attendance_stats['total']);
            $attendance_stats['rate'] = round($rate * 100);
            if ($attendance_stats['rate'] < 80) $conduct_rank = "TB";
            elseif ($attendance_stats['rate'] < 90) $conduct_rank = "Khá";
            else $conduct_rank = "Tốt";
        }

        // D. Nhận xét
        $stmt_cmt = $conn->prepare("SELECT content FROM academic_comments WHERE student_id = ?");
        $stmt_cmt->bind_param("s", $student_id);
        $stmt_cmt->execute();
        $res_cmt = $stmt_cmt->get_result()->fetch_assoc();
        if($res_cmt) $teacher_comment = $res_cmt['content'];
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Học Bạ Điện Tử | THPT N3T</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        html { overflow-y: scroll; } 
        body { background-color: #f7f7f7; padding-top: 60px; }
        #main-content-wrapper { margin-left: 250px; padding: 20px; }
        @media (max-width: 992px) { #main-content-wrapper { margin-left: 0; } }

        .academic-rank-card { background: linear-gradient(135deg, #0d6efd, #0099ff); color: white; border: none; }
        .conduct-card { background: linear-gradient(135deg, #198754, #28a745); color: white; border: none; }
        .score-input { width: 60px; text-align: center; border: 1px solid #dee2e6; padding: 4px; border-radius: 4px; background-color: #f8f9fa; transition: all 0.2s; }
        .score-input:focus { border-color: #0d6efd; background-color: #fff; outline: none; box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.1); font-weight: bold; }
        .tbm-cell { font-weight: bold; color: #0d6efd; background-color: #f0f8ff !important; }
        
        @media print {
            #sidebar, #main-header, .no-print, .btn, form button { display: none !important; }
            #main-content-wrapper { margin-left: 0; padding: 0; }
            .card { box-shadow: none !important; border: 1px solid #000 !important; }
            .academic-rank-card, .conduct-card { background: white !important; color: black !important; border: 1px solid #000 !important; }
            .badge { border: 1px solid #000; color: #000; }
            input { border: none !important; background: transparent !important; text-align: center; }
        }
    </style>
</head>
<body>

<?php include '../includes/header.php'; ?>
<?php include '../includes/sidebar.php'; ?>

<div id="main-content-wrapper">
    
    <?php if ($current_role == 'teacher' || $current_role == 'admin'): ?>
    <div class="card shadow-sm mb-4 border-0 no-print">
        <div class="card-body p-3">
            <h5 class="card-title text-primary fw-bold mb-3"><i class="fas fa-search me-2"></i>Tra cứu học sinh</h5>
            <form method="GET" class="row g-2 align-items-center">
                <div class="col-md-9">
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="fas fa-user-tag text-muted"></i></span>
                        <input type="text" name="search" class="form-control" placeholder="Nhập Mã số học sinh (MSSV) để xem học bạ..." value="<?php echo htmlspecialchars($student_id); ?>">
                    </div>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100 fw-bold"><i class="fas fa-arrow-right me-2"></i>Xem Hồ Sơ</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($student_info): ?>
    <div id="report-card-container">
        
        <div class="card shadow-sm mb-4 border-0">
            <div class="card-header bg-white pt-3 pb-2 border-bottom-0">
                <h5 class="fw-bold text-primary"><i class="fas fa-id-card me-2"></i>THÔNG TIN HỌC SINH</h5>
            </div>
            <div class="card-body pt-0">
                <div class="row align-items-center">
                    <div class="col-md-2 text-center mb-3 mb-md-0">
                        <img src="<?php echo !empty($student_info['avatar']) ? '../'.$student_info['avatar'] : '../avatar.jpg'; ?>" class="rounded-circle img-thumbnail shadow-sm" style="width: 100px; height: 100px; object-fit: cover;">
                    </div>
                    <div class="col-md-5">
                        <h4 class="text-uppercase fw-bold mb-1"><?php echo htmlspecialchars($student_info['full_name']); ?></h4>
                        <div class="mb-1 text-muted">Mã số: <span class="badge bg-secondary"><?php echo htmlspecialchars($student_info['unique_id']); ?></span></div>
                        <div class="small text-muted"><i class="fas fa-birthday-cake me-2"></i>Ngày sinh: <?php echo !empty($student_info['dob']) ? date("d/m/Y", strtotime($student_info['dob'])) : '---'; ?></div>
                    </div>
                    <div class="col-md-5 border-start">
                        <p class="mb-1"><strong>Lớp:</strong> <span class="text-primary fw-bold"><?php echo htmlspecialchars($student_info['class_name']); ?></span></p>
                        <p class="mb-1"><strong>Niên khóa:</strong> 2024 - 2025</p>
                        <p class="mb-0"><strong>GVCN Nhận xét:</strong> <span class="fw-bold"><?php echo $conduct_rank; ?></span></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mb-4 g-3">
            <div class="col-md-6">
                <div class="card academic-rank-card h-100 shadow-sm">
                    <div class="card-body text-center p-4">
                        <h6 class="text-uppercase opacity-75">Điểm Tổng Kết (GPA)</h6>
                        <h1 class="display-3 fw-bold mb-0"><?php echo $gpa; ?></h1>
                        <span class="badge bg-white text-primary fs-6 px-3 py-2 rounded-pill mt-2 shadow-sm text-uppercase"><?php echo $academic_rank; ?></span>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card conduct-card h-100 shadow-sm">
                    <div class="card-body text-center p-4">
                        <h6 class="text-uppercase opacity-75">Tỷ Lệ Chuyên Cần</h6>
                        <h1 class="display-3 fw-bold mb-0"><?php echo $attendance_stats['rate']; ?>%</h1>
                        <p class="mt-2 mb-0 opacity-75"><i class="fas fa-user-clock me-2"></i>Vắng: <?php echo $attendance_stats['absent']; ?> buổi</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-4 border-0">
            <div class="card-header bg-white py-3">
                <h6 class="fw-bold text-dark mb-0"><i class="fas fa-table me-2 text-primary"></i>BẢNG ĐIỂM CÁC MÔN HỌC</h6>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-hover mb-0 align-middle">
                    <thead class="table-light text-center align-middle">
                        <tr>
                            <th style="width: 20%;" class="text-start ps-4">Môn học</th>
                            <th style="width: 15%;">Thường xuyên<br><small class="text-muted">(Hệ số 1)</small></th>
                            <th style="width: 15%;">1 Tiết<br><small class="text-muted">(Hệ số 2)</small></th>
                            <th style="width: 15%;">Giữa kỳ<br><small class="text-muted">(Hệ số 2)</small></th>
                            <th style="width: 15%;">Cuối kỳ<br><small class="text-muted">(Hệ số 3)</small></th>
                            <th style="width: 10%;" class="bg-light fw-bold text-primary">TBM</th>
                            <th style="width: 10%;" class="no-print">Lưu</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($subjects_list as $subject): ?>
                            <?php 
                                $r = isset($db_scores[$subject]) ? $db_scores[$subject] : [];
                                $tx = $r['score_tx'] ?? ''; $t1 = $r['score_1t'] ?? ''; $gk = $r['score_gk'] ?? ''; $ck = $r['score_ck'] ?? '';
                                
                                $tbm_display = '-';
                                if ($tx!=='' || $t1!=='' || $gk!=='' || $ck!=='') {
                                    $v_tx = floatval($tx); $v_t1 = floatval($t1); $v_gk = floatval($gk); $v_ck = floatval($ck);
                                    $tbm_val = ($v_tx*1 + $v_t1*2 + $v_gk*2 + $v_ck*3) / 8;
                                    $tbm_display = round($tbm_val, 1);
                                }

                                $can_edit = ($current_role == 'admin') || ($current_role == 'teacher' && $my_subject == $subject);
                            ?>
                            <tr>
                                <form method="POST">
                                    <input type="hidden" name="student_id" value="<?php echo $student_info['unique_id']; ?>">
                                    <input type="hidden" name="subject_name" value="<?php echo $subject; ?>">
                                    
                                    <td class="fw-bold ps-4 text-start"><?php echo $subject; ?></td>
                                    
                                    <td class="text-center">
                                        <?php if($can_edit): ?>
                                            <input type="number" step="0.1" min="0" max="10" name="score_tx" value="<?php echo $tx; ?>" class="score-input form-control-sm">
                                        <?php else: echo $tx !== '' ? $tx : '-'; endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if($can_edit): ?>
                                            <input type="number" step="0.1" min="0" max="10" name="score_1t" value="<?php echo $t1; ?>" class="score-input form-control-sm">
                                        <?php else: echo $t1 !== '' ? $t1 : '-'; endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if($can_edit): ?>
                                            <input type="number" step="0.1" min="0" max="10" name="score_gk" value="<?php echo $gk; ?>" class="score-input form-control-sm">
                                        <?php else: echo $gk !== '' ? $gk : '-'; endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if($can_edit): ?>
                                            <input type="number" step="0.1" min="0" max="10" name="score_ck" value="<?php echo $ck; ?>" class="score-input form-control-sm">
                                        <?php else: echo $ck !== '' ? $ck : '-'; endif; ?>
                                    </td>
                                    
                                    <td class="text-center tbm-cell"><?php echo $tbm_display; ?></td>
                                    
                                    <td class="text-center no-print">
                                        <?php if($can_edit): ?>
                                            <button type="submit" name="save_scores" class="btn btn-sm btn-light text-primary border-0 hover-shadow"><i class="fas fa-save"></i></button>
                                        <?php else: ?>
                                            <span class="text-muted small opacity-25"><i class="fas fa-lock"></i></span>
                                        <?php endif; ?>
                                    </td>
                                </form>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card shadow-sm mb-4 border-0 no-page-break">
            <div class="card-header bg-warning bg-opacity-10 text-dark fw-bold border-0">
                <i class="fas fa-comment-dots me-2 text-warning"></i>NHẬN XÉT CỦA GIÁO VIÊN CHỦ NHIỆM / BỘ MÔN
            </div>
            <div class="card-body">
                <?php if ($current_role == 'teacher' || $current_role == 'admin'): ?>
                    <form method="POST">
                        <input type="hidden" name="student_id" value="<?php echo $student_info['unique_id']; ?>">
                        <textarea name="comment_content" class="form-control mb-3 bg-light" rows="4" placeholder="Nhập nhận xét về tình hình học tập..."><?php echo htmlspecialchars($teacher_comment); ?></textarea>
                        <div class="text-end">
                            <button type="submit" name="save_comment" class="btn btn-success fw-bold"><i class="fas fa-save me-2"></i>Lưu nhận xét</button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="p-3 bg-light border-start border-4 border-warning rounded fst-italic text-muted">
                        <?php echo !empty($teacher_comment) ? nl2br(htmlspecialchars($teacher_comment)) : 'Chưa có nhận xét nào.'; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="text-center mb-5 no-print">
            <button class="btn btn-dark fw-bold px-4 py-2 shadow-sm" onclick="window.print()"><i class="fas fa-print me-2"></i>In Học Bạ</button>
        </div>

    </div>
    <?php elseif (!empty($student_id)): ?>
        <div class="alert alert-danger text-center shadow-sm border-0"><i class="fas fa-exclamation-triangle me-2"></i>Không tìm thấy học sinh với mã số này.</div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>