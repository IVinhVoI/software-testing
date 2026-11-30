<?php
$p = file_exists('db.php') ? '' : '../'; // Đường dẫn tương đối
$cur = basename($_SERVER['PHP_SELF']); // Tên file hiện tại
?>
<!-- Đã loại bỏ class 'd-none d-lg-block' để sidebar hoạt động được trên cả mobile -->
<nav id="sidebar" class="p-3">
    <ul class="nav flex-column">
        <li class="nav-item mb-2 <?php echo $cur == 'index.php' ? 'active-link' : ''; ?>">
            <a class="nav-link text-dark" href="<?php echo $p; ?>index.php">
                <i class="fas fa-home me-2 text-primary"></i> Trang chủ
            </a>
        </li>
        <li class="nav-item mb-2 <?php echo $cur == 'thoikhoabieu.php' ? 'active-link' : ''; ?>">
            <a class="nav-link text-dark" href="<?php echo $p; ?>thoikhoabieu.php">
                <i class="fas fa-calendar-alt me-2 text-primary"></i> Thời khóa biểu
            </a>
        </li>
        <li class="nav-item mb-2 <?php echo $cur == 'tiethoc.php' ? 'active-link' : ''; ?>">
            <a class="nav-link text-dark" href="<?php echo $p; ?>tiethoc.php">
                <i class="fas fa-chalkboard-teacher me-2 text-primary"></i> Tiết học
            </a>
        </li>
        <li class="nav-item mb-2 <?php echo $cur == 'danhba.php' ? 'active-link' : ''; ?>">
            <a class="nav-link text-dark" href="<?php echo $p; ?>danhba.php">
                <i class="fas fa-address-book me-2 text-primary"></i> Danh bạ
            </a>
        </li>
    </ul>
</nav>