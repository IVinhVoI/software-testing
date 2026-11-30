<?php
session_start();
include 'db.php';

// --- CẤU HÌNH ---
// Nếu trong db.php đã có $SYSTEM_CLASSES thì dùng, không thì dùng mảng mặc định này
$CLASSES = isset($SYSTEM_CLASSES) ? $SYSTEM_CLASSES : ['10A1', '10A2', '10A3', '11A1', '11A2', '11A3', '12A1', '12A2', '12A3'];
$SUBJECTS = [
    'Toán', 'Vật lý', 'Hóa học', 'Sinh học', 'Tin học', 
    'Ngữ văn', 'Lịch sử', 'Địa lý', 'Tiếng Anh', 
    'GDCD', 'Công nghệ', 'Thể dục'
];

// 1. KIỂM TRA ĐĂNG NHẬP
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];
$message = "";

// 2. LẤY THÔNG TIN USER
$stmt = $conn->prepare("SELECT * FROM users WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$role = $user['role'];

// --- KIỂM TRA ĐỘ HOÀN THIỆN ---
$is_full_info = true;
if (empty($user['full_name']) || empty($user['unique_id'])) $is_full_info = false;
if ($role == 'student' && empty($user['class_name'])) $is_full_info = false;
if ($role == 'teacher' && empty($user['subject_taught'])) $is_full_info = false;

// 3. XỬ LÝ CẬP NHẬT (POST)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_profile'])) {
    $full_name = trim(strip_tags($_POST['fullName']));
    $phone = trim(strip_tags($_POST['phone']));
    $email = trim(strip_tags($_POST['email']));
    
    // [QUAN TRỌNG] Kiểm tra số điện thoại phía Server (Bảo mật)
    // Nếu có nhập SĐT thì phải đúng định dạng 10 số
    if (!empty($phone) && !preg_match('/^[0-9]{10}$/', $phone)) {
        $message = "Lỗi: Số điện thoại phải bao gồm đúng 10 chữ số!";
    } else {
        // Logic lưu dữ liệu cũ
        $class_name = isset($_POST['class_name']) ? $_POST['class_name'] : $user['class_name'];
        $subject_taught = isset($_POST['subject_taught']) ? $_POST['subject_taught'] : $user['subject_taught'];

        // --- TỰ ĐỘNG TẠO MÃ SỐ ---
        $unique_id = $user['unique_id']; 
        if (empty($unique_id)) {
            $prefix = ($role == 'student') ? "36" : "63";
            do {
                $rand_num = rand(1, 9999);
                $suffix = str_pad($rand_num, 4, '0', STR_PAD_LEFT);
                $temp_id = $prefix . $suffix;
                $check = $conn->query("SELECT id FROM users WHERE unique_id = '$temp_id'");
            } while ($check->num_rows > 0);
            $unique_id = $temp_id;
        }

        // --- XỬ LÝ ẢNH ---
        $avatar_sql = ""; 
        $types = "ssssss"; 
        $params = [$full_name, $unique_id, $phone, $email, $class_name, $subject_taught];

        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] == 0) {
            $check = getimagesize($_FILES['avatar']['tmp_name']);
            if ($check !== false) {
                $ext = strtolower(pathinfo($_FILES["avatar"]["name"], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])) {
                    $target_dir = "uploads/";
                    if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);
                    
                    $new_name = time() . "_" . uniqid() . "." . $ext;
                    $target_file = $target_dir . $new_name;
                    
                    // Xóa ảnh cũ
                    if (!empty($user['avatar']) && file_exists($user['avatar']) && $user['avatar'] != 'avatar.jpg') {
                        unlink($user['avatar']);
                    }

                    if (move_uploaded_file($_FILES["avatar"]["tmp_name"], $target_file)) {
                        $avatar_sql = ", avatar = ?";
                        $types .= "s";
                        $params[] = $target_file;
                        $_SESSION['avatar'] = $target_file; 
                    }
                }
            }
        }

        // UPDATE DB
        $sql = "UPDATE users SET full_name=?, unique_id=?, phone=?, email=?, class_name=?, subject_taught=? $avatar_sql WHERE username=?";
        $types .= "s";
        $params[] = $username;

        $stmt_upd = $conn->prepare($sql);
        $stmt_upd->bind_param($types, ...$params);

        if ($stmt_upd->execute()) {
            $_SESSION['unique_id'] = $unique_id; 
            $_SESSION['full_name'] = $full_name; // Cập nhật session tên
            header("Location: index.php");
            exit(); 
        } else {
            $message = "Lỗi hệ thống: " . $conn->error;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hồ sơ cá nhân</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        html { overflow-y: scroll; } 
        body { background-color: #f7f7f7; padding-top: 60px; }
        #main-content { margin-left: 250px; padding: 20px; transition: all 0.3s; }
        .user-avatar { object-fit: cover; }
        
        <?php if (!$is_full_info): ?>
            /* Ẩn Sidebar khi chưa điền thông tin */
            #sidebar, #main-header .dropdown { display: none !important; }
            #main-content { margin: 0 auto; max-width: 900px; }
        <?php endif; ?>
        
        @media (max-width: 992px) { #main-content { margin-left: 0; } }
    </style>
</head>
<body>

<?php 
    // Chỉ hiện header đầy đủ nếu đã có thông tin
    if ($is_full_info) {
        include 'includes/header.php';
        include 'includes/sidebar.php';
    } else {
        // Header tối giản cho người mới
        echo '<header class="fixed-top bg-white border-bottom p-3 text-center"><span class="fw-bold text-primary">CHÀO MỪNG THÀNH VIÊN MỚI</span><a href="logout.php" class="btn btn-sm btn-outline-danger float-end">Đăng xuất</a></header>';
    }
?>

<main id="main-content">
    <div class="container">
        <?php if (!$is_full_info): ?>
            <div class="alert alert-danger border-danger shadow-sm mb-4">
                <h4 class="alert-heading"><i class="fas fa-exclamation-circle me-2"></i>Cập nhật thông tin lần đầu</h4>
                <p>Chào mừng <strong><?php echo htmlspecialchars($username); ?></strong>! Vui lòng điền đầy đủ thông tin để bắt đầu.</p>
            </div>
        <?php endif; ?>

        <?php if ($message): ?>
            <div class="alert alert-warning alert-dismissible fade show"><?php echo $message; ?> <button class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="card shadow-sm text-center p-4 h-100">
                        <div class="position-relative mx-auto" style="width: 150px; height: 150px;">
                            <img src="<?php echo !empty($user['avatar']) ? $user['avatar'] : 'avatar.jpg'; ?>" id="preview-avatar" class="rounded-circle border border-3 border-light shadow-sm w-100 h-100 object-fit-cover">
                            <input type="file" name="avatar" id="avatar-input" accept="image/*" style="display: none;" onchange="previewImage(this)">
                            <label for="avatar-input" class="btn btn-sm btn-primary position-absolute bottom-0 end-0 rounded-circle" style="width: 35px; height: 35px; padding: 6px; cursor: pointer;"><i class="fas fa-camera"></i></label>
                        </div>
                        <h5 class="mt-3 mb-1"><?php echo htmlspecialchars($user['username']); ?></h5>
                        <span class="badge bg-primary mb-3"><?php echo strtoupper($user['role']); ?></span>
                    </div>
                </div>

                <div class="col-md-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold text-primary"><i class="fas fa-id-card me-2"></i>Thông tin định danh</h6></div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Họ và tên <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="fullName" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold">Mã số</label>
                                    <input type="text" class="form-control bg-light" value="<?php echo !empty($user['unique_id']) ? $user['unique_id'] : 'Tự động cấp'; ?>" readonly>
                                </div>

                                <?php if ($role == 'student'): ?>
                                    <div class="col-md-12">
                                        <label class="form-label fw-bold">Lớp <span class="text-danger">*</span></label>
                                        <select class="form-select" name="class_name" required>
                                            <option value="">-- Chọn lớp --</option>
                                            <?php foreach ($CLASSES as $cls): ?>
                                                <option value="<?php echo $cls; ?>" <?php if($user['class_name'] == $cls) echo 'selected'; ?>><?php echo $cls; ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php elseif ($role == 'teacher'): ?>
                                    <div class="col-md-12">
                                        <label class="form-label fw-bold">Môn giảng dạy <span class="text-danger">*</span></label>
                                        <select class="form-select" name="subject_taught" required>
                                            <option value="">-- Chọn môn --</option>
                                            <?php foreach ($SUBJECTS as $sub): ?>
                                                <option value="<?php echo $sub; ?>" <?php if($user['subject_taught'] == $sub) echo 'selected'; ?>><?php echo $sub; ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php endif; ?>

                                <div class="col-md-6">
                                    <label class="form-label">SĐT (Bắt buộc 10 số)</label>
                                    <input type="tel" class="form-control" name="phone" 
                                           value="<?php echo htmlspecialchars($user['phone']); ?>" 
                                           pattern="[0-9]{10}" 
                                           maxlength="10" 
                                           minlength="10"
                                           title="Vui lòng nhập đúng 10 chữ số (0-9)"
                                           oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                                </div>
                                <div class="col-md-6"><label class="form-label">Email</label><input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($user['email']); ?>"></div>
                            </div>
                            <div class="text-end mt-4">
                                <button type="submit" name="update_profile" class="btn btn-primary fw-bold"><i class="fas fa-save me-2"></i><?php echo $is_full_info ? "CẬP NHẬT HỒ SƠ" : "LƯU & VÀO TRANG CHỦ"; ?></button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function previewImage(input) {
        if (input.files && input.files[0]) {
            var reader = new FileReader();
            reader.onload = function (e) { document.getElementById('preview-avatar').src = e.target.result; }
            reader.readAsDataURL(input.files[0]);
        }
    }
</script>
</body>
</html>