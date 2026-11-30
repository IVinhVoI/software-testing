<?php
session_start();
include 'db.php';

// Kiểm tra nếu đã đăng nhập
if (isset($_SESSION['username'])) {
    $stmt = $conn->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->bind_param("s", $_SESSION['username']);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if ($user && !empty($user['full_name']) && !empty($user['unique_id'])) {
        header("Location: index.php");
    } else {
        header("Location: profile.php");
    }
    exit();
}

$error_message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $role = $_POST['role'];
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    // 1. KIỂM TRA DATABASE
    $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? AND role = ?");
    $stmt->bind_param("ss", $username, $role);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_data = $result->fetch_assoc();

    if ($user_data) {
        // Tài khoản có tồn tại -> Kiểm tra mật khẩu
        // Chấp nhận cả mật khẩu chưa mã hóa (123456) và mật khẩu đã mã hóa (hash)
        $check_pass = password_verify($password, $user_data['password']) || ($password === $user_data['password']);

        if ($check_pass) {
            // Đăng nhập thành công
            $_SESSION['username'] = $username;
            $_SESSION['role'] = $role;
            if(isset($user_data['unique_id'])) $_SESSION['unique_id'] = $user_data['unique_id'];
            $_SESSION['avatar'] = !empty($user_data['avatar']) ? $user_data['avatar'] : 'avatar.jpg';

            // Kiểm tra thiếu thông tin
            $is_missing_info = false;
            if (empty($user_data['full_name']) || empty($user_data['unique_id'])) $is_missing_info = true;
            if ($role == 'student' && empty($user_data['class_name'])) $is_missing_info = true;
            if ($role == 'teacher' && empty($user_data['subject_taught'])) $is_missing_info = true;

            if ($is_missing_info) {
                header("Location: profile.php");
            } else {
                header("Location: index.php");
            }
            exit();
        } else {
            $error_message = "Sai mật khẩu!";
        }
    } else {
        // [QUAN TRỌNG] Không tự động tạo tài khoản nữa
        $error_message = "Tài khoản không tồn tại hoặc sai vai trò!";
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng Nhập</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>body { height: 100vh; display: flex; align-items: center; justify-content: center; background-color: #e9ecef; }</style>
</head>
<body>
    <div class="card shadow p-4" style="width: 400px;">
        <h4 class="text-center text-primary mb-4">ĐĂNG NHẬP</h4>
        <?php if ($error_message) echo "<div class='alert alert-danger'>$error_message</div>"; ?>
        <form method="POST">
            <div class="mb-3">
                <label>Vai trò</label>
                <select class="form-select" name="role" required>
                    <option value="student">Học sinh</option>
                    <option value="teacher">Giáo viên</option>
                    <option value="admin">Admin</option>
                </select>
            </div>
            <div class="mb-3">
                <label>Tên đăng nhập</label>
                <input type="text" class="form-control" name="username" required placeholder="Nhập tên...">
            </div>
            <div class="mb-3">
                <label>Mật khẩu</label>
                <input type="password" class="form-control" name="password" required placeholder="Mặc định: 123456">
            </div>
            <button type="submit" class="btn btn-primary w-100">Đăng Nhập</button>
        </form>
    </div>
</body>
</html>