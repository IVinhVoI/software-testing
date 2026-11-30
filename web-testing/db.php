<?php
// 1. Cấu hình Database
$servername = "localhost";
$username = "root"; 
$password = ""; 
$dbname = "quanlyhocsinh";

// 2. Tạo kết nối
$conn = new mysqli($servername, $username, $password, $dbname);

// 3. Kiểm tra kết nối
if ($conn->connect_error) {
    die("Kết nối thất bại: " . $conn->connect_error);
}

// 4. Thiết lập font Tiếng Việt (QUAN TRỌNG)
$conn->set_charset("utf8mb4");

// 5. Khởi động Session an toàn
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 6. HÀM GỬI THÔNG BÁO (Global Function)
if (!function_exists('sendNotification')) {
    function sendNotification($conn, $receiver, $message, $type = 'system', $link = '#') {
        // Kiểm tra kết nối còn sống không
        if ($conn && !$conn->connect_error) {
            $stmt = $conn->prepare("INSERT INTO notifications (receiver_username, message, type, link) VALUES (?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("ssss", $receiver, $message, $type, $link);
                $stmt->execute();
                $stmt->close();
            }
        }
    }
}

// 7. [CẤU HÌNH DÙNG CHUNG] DANH SÁCH LỚP & MÔN HỌC
// Sửa tại đây sẽ áp dụng cho toàn bộ hệ thống (Profile, Điểm danh, TKB,...)

$SYSTEM_CLASSES = [
    '10A1', '10A2', '10A3', 
    '11A1', '11A2', '11A3', 
    '12A1', '12A2', '12A3'
];

$SYSTEM_SUBJECTS = [
    'Toán', 'Vật lý', 'Hóa học', 'Sinh học', 'Tin học', 
    'Ngữ văn', 'Lịch sử', 'Địa lý', 'Tiếng Anh', 
    'GDCD', 'Công nghệ', 'Thể dục'
];
?>