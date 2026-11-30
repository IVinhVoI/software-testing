-- 1. TẠO DATABASE
CREATE DATABASE IF NOT EXISTS quanlyhocsinh CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE quanlyhocsinh;

-- 2. BẢNG NGƯỜI DÙNG
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) DEFAULT '123456', 
    role ENUM('student', 'teacher', 'admin') NOT NULL,
    full_name VARCHAR(100) DEFAULT NULL,
    unique_id VARCHAR(50) DEFAULT NULL UNIQUE, 
    class_name VARCHAR(50) DEFAULT NULL,      
    subject_taught VARCHAR(100) DEFAULT NULL,  
    avatar VARCHAR(255) DEFAULT 'avatar.jpg',
    phone VARCHAR(20) DEFAULT NULL,
    email VARCHAR(100) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 3. BẢNG THÔNG BÁO
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    receiver_username VARCHAR(50) NOT NULL,
    message TEXT NOT NULL,
    link VARCHAR(255) DEFAULT '#',
    type ENUM('homework', 'grade', 'schedule', 'system', 'general') DEFAULT 'general',
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (receiver_username) -- Thêm index để load thông báo nhanh hơn
);

-- 4. BẢNG THỜI KHÓA BIỂU
CREATE TABLE IF NOT EXISTS schedule (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_name VARCHAR(50) NOT NULL,
    teacher_username VARCHAR(50) NOT NULL,
    subject VARCHAR(100) NOT NULL,
    day_of_week TINYINT NOT NULL, 
    period TINYINT NOT NULL,      
    type ENUM('official', 'extra') DEFAULT 'official',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT unique_class_schedule UNIQUE (class_name, day_of_week, period)
);

-- 5. BẢNG QUẢN LÝ TIẾT HỌC (Sổ đầu bài)
CREATE TABLE IF NOT EXISTS class_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subject VARCHAR(50) NOT NULL,
    lesson_name VARCHAR(255) NOT NULL,
    session_time DATETIME NOT NULL,
    room VARCHAR(50) DEFAULT 'P.Online',
    materials TEXT,
    teacher_username VARCHAR(50) NOT NULL,
    teacher_full_name VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 6. BẢNG ĐIỂM SỐ
CREATE TABLE IF NOT EXISTS academic_scores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id VARCHAR(50) NOT NULL, 
    subject VARCHAR(50) NOT NULL,
    score_tx FLOAT DEFAULT NULL,    
    score_1t FLOAT DEFAULT NULL,    
    score_gk FLOAT DEFAULT NULL,    
    score_ck FLOAT DEFAULT NULL,    
    updated_by VARCHAR(50) NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT unique_student_subject_score UNIQUE (student_id, subject)
);

-- 7. BẢNG NHẬN XÉT
CREATE TABLE IF NOT EXISTS academic_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id VARCHAR(50) NOT NULL UNIQUE, -- Mỗi HS chỉ có 1 dòng nhận xét tổng
    teacher_username VARCHAR(50) NOT NULL,
    content TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 8. BẢNG PHIÊN ĐIỂM DANH
CREATE TABLE IF NOT EXISTS attendance_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_name VARCHAR(50) NOT NULL,
    teacher_username VARCHAR(50) NOT NULL,
    status ENUM('open', 'closed') DEFAULT 'open',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 9. BẢNG CHI TIẾT ĐIỂM DANH
CREATE TABLE IF NOT EXISTS attendance_details (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    student_id VARCHAR(50) NOT NULL, 
    status ENUM('present', 'absent') DEFAULT 'present',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_checkin (session_id, student_id), -- Chống điểm danh 2 lần
    FOREIGN KEY (session_id) REFERENCES attendance_sessions(id) ON DELETE CASCADE
);

-- 10. BẢNG GHI NHẬN HÀNH VI
CREATE TABLE IF NOT EXISTS behavior_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    target_unique_id VARCHAR(50) NOT NULL, 
    sender_username VARCHAR(50) NOT NULL,  
    type ENUM('khenthuong', 'kyluat', 'thongbao') NOT NULL,
    content TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 11. BẢNG BÀI KIỂM TRA
CREATE TABLE IF NOT EXISTS exams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    subject VARCHAR(50) NOT NULL,
    class_assigned VARCHAR(50) NOT NULL,
    start_time DATETIME NOT NULL,
    duration INT NOT NULL, 
    teacher_username VARCHAR(50) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 12. BẢNG KẾT QUẢ BÀI KIỂM TRA
CREATE TABLE IF NOT EXISTS exam_results (
    id INT AUTO_INCREMENT PRIMARY KEY,
    exam_id INT NOT NULL,
    student_id VARCHAR(50) NOT NULL, 
    score FLOAT NOT NULL,
    note VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_exam_student (exam_id, student_id),
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE
);

-- 13. BẢNG NHIỆM VỤ
CREATE TABLE IF NOT EXISTS tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    assignee_username VARCHAR(50) NOT NULL, 
    created_by VARCHAR(50) NOT NULL,        
    deadline DATETIME DEFAULT NULL,
    status ENUM('pending', 'submitted', 'completed', 'rejected') DEFAULT 'pending',
    response_content TEXT,                  
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 14. BẢNG MỜI VÀO LỚP
CREATE TABLE IF NOT EXISTS class_invites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_unique_id VARCHAR(50) NOT NULL,
    teacher_name VARCHAR(100) NOT NULL,
    class_name VARCHAR(50) NOT NULL,
    status ENUM('pending', 'accepted', 'rejected') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 15. BẢNG KHÔI PHỤC MẬT KHẨU (ĐÃ SỬA: THÊM requester_role)
CREATE TABLE IF NOT EXISTS password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    requester_username VARCHAR(50) NOT NULL,
    requester_role ENUM('student', 'teacher') NOT NULL, -- Cột mới thêm để khớp với PHP
    verification_code VARCHAR(10) NOT NULL,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- TẠO ADMIN MẪU
INSERT INTO users (username, password, role, full_name, unique_id) 
VALUES ('admin', '123456', 'admin', 'Quản Trị Viên', 'AD001')
ON DUPLICATE KEY UPDATE id=id;