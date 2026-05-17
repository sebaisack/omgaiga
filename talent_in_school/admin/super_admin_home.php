<?php
session_start();
$message = [];

// Ensure only Super Admin can access
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'super_admin') {
    header("Location: ../login/unified_login.php?role=super_admin");
    exit;
}

// Include PDO connection
include "../component/connect.php";

function countTable($pdo, $table){
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table`");
        $stmt->execute();
        return $stmt->fetchColumn();
    } catch(PDOException $e) {
        error_log("DB Error counting $table: " . $e->getMessage());
        return 0;
    }
}

// ➕ NEW: Count super_admins EXCLUDING the main super admin (id = 1)
function countSuperAdminsExcludingMain($pdo){
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM super_admins WHERE id != 1");
        $stmt->execute();
        return $stmt->fetchColumn();
    } catch(PDOException $e) {
        error_log("DB Error counting super_admins (excl. id=1): " . $e->getMessage());
        return 0;
    }
}

$school_count          = countTable($pdo, "schools");
$ward_count            = countTable($pdo, "wards_managers");
$district_count        = countTable($pdo, "district_managers");
$regional_count        = countTable($pdo, "regional_managers");
$head_teacher_count    = countTable($pdo, "head_teachers");
$sport_teacher_count   = countTable($pdo, "sport_teachers");
$talent_count          = countTable($pdo, "talents");
$club_count            = countTable($pdo, "clubs");
$student_count         = countTable($pdo, "students");
$assistant_admin_count = countTable($pdo, "assistant_admins");
$admin_count           = countTable($pdo, "admins");
$parent_count          = countTable($pdo, "parents");

// ➕ Get count of admins excluding main super admin (id = 1)
$super_admin_count_excl_main = countSuperAdminsExcludingMain($pdo);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
   <style>
     .title {
        font-size: 2rem;
        color: #000;
        margin-top: 40px;
        margin-bottom: 10px;
        font-weight: 600;
        letter-spacing: 1px;
        position: relative;
        padding-bottom: 12px;
        display: block;
        width: 100%;
    }
    .title::after {
        content: '';
        position: absolute;
        bottom: 0; left: 0;
        width: 100%; height: 1px;
        background: #000;
        border-radius: 2px;
    }
     .footer a { color: #6366f1; text-decoration: none; font-weight: 500;}
        .footer a:hover { text-decoration: underline; }

    .content-wrapper {
        padding: 20px;
        transition: margin-left 0.3s ease;
        position: relative;
        z-index: 1;
    }
    
    .sidebar {
        position: fixed;
        top: 80px;
        left: -280px;
        width: 280px;
        height: calc(100vh - 65px);
        background: white;
        box-shadow: 2px 0 10px rgba(0,0,0,0.1);
        z-index: 1000;
        transition: left 0.3s ease;
        overflow-y: auto;
        padding: 10px 0;
    }
    .sidebar.active { left: 0; }

    .sidebar .nav-links {
        display: flex;
        flex-direction: column;
        height: 100%;
        margin: 0;
        padding: 10px 0;
    }
    .sidebar .nav-links li { flex-shrink: 0; }
    .sidebar .nav-links li:last-child {
        margin-top: auto;
        padding-top: 15px;
        border-top: 1px solid #f1f5f9;
    }

    @media (min-width: 993px) {
        body.sidebar-open .content-wrapper { margin-left: 280px; }
    }

    @media (max-width: 992px) {
        .content-wrapper { margin-left: 0; }
        .navbar h1 { display: none !important; }
        body.sidebar-open::before {
            content: '';
            position: fixed;
            top: 65px; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.3);
            z-index: 999;
            animation: fadeIn 0.2s ease;
        }
    }

    .dashboard {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 2rem;
        margin-top: 1rem;
    }

    .card {
        background: white; padding: 25px; border-radius: 12px;
        text-align: center; box-shadow: 0 3px 8px rgba(0,0,0,0.1); transition: 0.3s;
    }
    .card:hover { transform: translateY(-5px); }
    .card h3 { font-size: 36px; font-weight: bold; color: #2c3e50; margin: 0 0 8px 0; }
    .card p { font-size: 18px; margin: 0 0 15px 0; color: #34495e; }
    .card .btn {
        display: inline-block; padding: 10px 18px; background: #3498db; color: white;
        text-decoration: none; border-radius: 6px; font-size: 14px; width: 100%;
    }
    .card .btn:hover { background: #2980b9; }

    @media (max-width: 992px) {
        .dashboard { grid-template-columns: repeat(2, 1fr); gap: 1.5rem; padding: 0; }
    }
    @media (max-width: 576px) {
        .dashboard { grid-template-columns: 1fr; gap: 1rem; padding: 0; }
        .card { padding: 20px 15px; }
        .card h3 { font-size: 32px; }
        .card p { font-size: 16px; }
        .card .btn { padding: 8px 16px; font-size: 13px; }
    }
    @media (max-width: 375px) {
        .card h3 { font-size: 28px; }
        .card p { font-size: 14px; }
    }
   </style>
</head>
<body>

    <?php include 'super_admin_header.php'; ?>

    <div class="content-wrapper">
        <h1 class="title">Dashboard</h1>

        <div class="dashboard">
            <div class="card">
                <h3><?php echo $school_count; ?></h3><p>Schools</p>
                <a href="admin_school_page.php" class="btn">View</a>
            </div>
            <div class="card">
                <h3><?php echo $sport_teacher_count; ?></h3><p>Sport Teachers</p>
                <a href="admin_sporty_teacher.php" class="btn">View</a>
            </div>
            <div class="card">
                <h3><?php echo $district_count; ?></h3><p>District Managers</p>
                <a href="manage_district_managers.php" class="btn">View</a>
            </div>
            <div class="card">
                <h3><?php echo $head_teacher_count; ?></h3><p>Head Teachers</p>
                <a href="super_admin_header_teacher.php" class="btn">View</a>
            </div>
            <div class="card">
                <h3><?php echo $ward_count; ?></h3><p>Ward Managers</p>
                <a href="manage_ward_managers.php" class="btn">View</a>
            </div>
            <!-- ✅ REPLACED: Regional Managers → Admins (excluding main super admin id=1) -->
                        <!-- ✅ Admins Management: Visible ONLY to Main Super Admin (ID = 1) -->
                <?php if (isset($_SESSION['user_id']) && $_SESSION['user_id'] == 1): ?>
                <div class="card">
                <h3><?php echo $super_admin_count_excl_main; ?></h3><p>Admins</p>
                <a href="admins.php" class="btn">View</a>
                </div>
                <?php endif; ?>
          <!--  <div class="card">
                <h3><?php echo $parent_count; ?></h3><p>Parents</p>
                <a href="manage_parents.php" class="btn">View</a>
            </div>-->
        </div>
    </div>
    
    <div class="footer">
        <p>&copy; <?php echo date('Y'); ?> - Design and Developed by <a href="../login/developer_info.php">new innovation 02 Tech</a> all rights reserved</p>
    </div>
    
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const menuToggle = document.getElementById('menuToggle');
        const sidebar = document.getElementById('sidebar');
        
        function toggleSidebar() {
            sidebar.classList.toggle('active');
            document.body.classList.toggle('sidebar-open');
            if (menuToggle) menuToggle.setAttribute('aria-expanded', sidebar.classList.contains('active'));
        }

        if (menuToggle) {
            menuToggle.addEventListener('click', function(e) {
                e.stopPropagation(); toggleSidebar();
            });
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && sidebar.classList.contains('active')) {
                sidebar.classList.remove('active');
                document.body.classList.remove('sidebar-open');
            }
        });

        document.addEventListener('click', function(e) {
            if (window.innerWidth <= 992 && sidebar.classList.contains('active') &&
                !sidebar.contains(e.target) && !menuToggle?.contains(e.target)) {
                sidebar.classList.remove('active');
                document.body.classList.remove('sidebar-open');
            }
        });

        sidebar?.addEventListener('click', function(e) { e.stopPropagation(); });
    });
    </script>
</body>
</html>