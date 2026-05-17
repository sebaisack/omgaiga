<?php
session_start();
include "../component/connect.php";

$base_path = '/talent_in_school';

// ✅ Role-based access control
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'sport_teacher') {
    header("Location: " . $base_path . "/login/unified_login.php?role=sport_teacher");
    exit;
}

// ✅ Fetch sport teacher data using correct session key
$stmt = $pdo->prepare("SELECT full_name, school_id FROM sport_teachers WHERE teacher_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$teacher) {
    session_unset();
    session_destroy();
    header("Location: " . $base_path . "/login/unified_login.php?role=sport_teacher");
    exit;
}

$full_name = htmlspecialchars($teacher['full_name']);
$school_id = $teacher['school_id'];

// ✅ Safe counting function filtered by school_id
function safeCount($pdo, $table, $school_id) {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM `$table` WHERE school_id = ?");
        $stmt->execute([$school_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
    } catch (PDOException $e) {
        error_log("Count error for $table: " . $e->getMessage());
        return 0;
    }
}

$students_count      = safeCount($pdo, "students", $school_id);
$clubs_count         = safeCount($pdo, "clubs", $school_id);
$talents_count       = safeCount($pdo, "talents", $school_id);
$results_count       = safeCount($pdo, "results", $school_id);
$messages_count      = safeCount($pdo, "messages", $school_id);
$parents_count       = safeCount($pdo, "parents", $school_id);
$announcements_count = safeCount($pdo, "announcements", $school_id);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sport Teacher Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    <style>
        .title { font-size: 2rem; color: #000; margin: 40px 0 10px; font-weight: 600; letter-spacing: 1px; position: relative; padding-bottom: 12px; transition: margin-left 0.3s ease; }
        .title::after { content: ''; position: absolute; bottom: 0; left: 0; width: 100%; height: 1px; background: #000; border-radius: 2px; }
        .welcome { font-size: 1.1rem; color: #64748b; margin: 0 0 25px; transition: margin-left 0.3s ease; }
        .cards { display: grid; grid-template-columns: repeat(3, 1fr); gap: 2rem; padding: 0 6rem; margin-top: 1rem; transition: margin-left 0.3s ease; }
        .card { background: white; padding: 25px; border-radius: 12px; text-align: center; box-shadow: 0 3px 8px rgba(0,0,0,0.1); transition: transform 0.3s, box-shadow 0.3s; }
        .footer { text-align: center; padding: 15px 25px 20px; color: #64748b; font-size: 0.88rem; }
        .footer a { color: #6366f1; text-decoration: none; font-weight: 500; }
        .footer a:hover { text-decoration: underline; }
        .card:hover { transform: translateY(-5px); box-shadow: 0 8px 25px rgba(0,0,0,0.15); }
        .count { font-size: 36px; font-weight: bold; color: #2c3e50; }
        .title-card { font-size: 18px; margin: 12px 0 15px 0; color: #34495e; }
        .btn { display: inline-block; padding: 10px 18px; background: #3498db; color: white; text-decoration: none; border-radius: 6px; font-size: 14px; width: 100%; transition: background 0.2s; }
        .btn:hover { background: #2980b9; }
        .sidebar-overlay { display: none; position: fixed; top: 65px; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.4); z-index: 999; animation: fadeIn 0.2s ease; }
        body.sidebar-open .sidebar-overlay { display: block; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        .sidebar { position: fixed; top: 80px; left: -280px; width: 280px; height: calc(100vh - 65px); background: white; box-shadow: 2px 0 10px rgba(0,0,0,0.1); z-index: 1000; transition: left 0.3s ease; overflow-y: auto; padding: 20px 0; }
        .sidebar.active { left: 0; }
        .nav-links { list-style: none; padding: 0; margin: 0; }
        .nav-links li { border-bottom: 1px solid #f1f5f9; }
        .nav-links a, .nav-logout-btn { display: flex; align-items: center; gap: 10px; padding: 12px 20px; color: #334155; text-decoration: none; font-size: 1rem; transition: background 0.2s, color 0.2s; }
        .nav-links a:hover, .nav-logout-btn:hover { background: #f1f5f9; color: #3b82f6; }
        .nav-links i { width: 20px; text-align: center; }
        .sidebar .nav-logout-btn { margin-bottom: 2px !important; }
        
        @media (min-width: 993px) {
            body.sidebar-open .title, body.sidebar-open .welcome, body.sidebar-open .cards { margin-left: calc(280px + 2rem); }
        }
        @media (max-width: 992px) {
            .navbar h1 { display: none !important; }
            .title, .welcome, .cards { margin-left: 0 !important; }
            .cards { grid-template-columns: repeat(2, 1fr); padding: 15px; }
            .card { padding: 20px 15px; }
        }
        @media (max-width: 576px) {
            .cards { grid-template-columns: 1fr; }
            .title { font-size: 1.4rem; margin: 30px 15px 10px; }
            .welcome { margin: 0 15px 25px; font-size: 1rem; }
        }
        .navbar .btn-logout, .navbar #logoutTrigger, .navbar .nav-logout-btn { margin-bottom: 2px !important; }
        .btn:focus-visible, .nav-links a:focus-visible, .nav-logout-btn:focus-visible { outline: 2px solid #3b82f6; outline-offset: 2px; }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: 0.01ms !important; transition-duration: 0.01ms !important; } }
    </style>
</head>
<body>
    <?php include 'sport_teacher_header.php'; ?>

    <h1 class="title">Dashboard</h1>
    <div class="welcome">Welcome, <?php echo $full_name; ?> 👋</div>

    <div class="cards">
        <div class="card">
            <div class="count"><?= $clubs_count; ?></div>
            <div class="title-card">Clubs</div>
            <a class="btn" href="sport_teacher_register_clubs.php">View</a>
        </div>
        <div class="card">
            <div class="count"><?= $students_count; ?></div>
            <div class="title-card">Students</div>
            <a class="btn" href="sport_teacher_student_registration.php">View</a>
        </div>
        <div class="card">
            <div class="title-card">Results</div>
            <a class="btn" href="view_results.php">View</a>
        </div>
        <div class="card">
            <div class="count"><?= $announcements_count; ?></div>
            <div class="title-card">Announcements</div>
            <a class="btn" href="manage_announcements.php">View</a>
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
            sidebar?.classList.toggle('active');
            document.body.classList.toggle('sidebar-open');
            if (menuToggle) menuToggle.setAttribute('aria-expanded', sidebar?.classList.contains('active'));
        }
        if (menuToggle) menuToggle.addEventListener('click', (e) => { e.stopPropagation(); toggleSidebar(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && sidebar?.classList.contains('active')) { sidebar.classList.remove('active'); document.body.classList.remove('sidebar-open'); } });
        document.addEventListener('click', (e) => { if (window.innerWidth <= 992 && sidebar?.classList.contains('active') && !sidebar.contains(e.target) && !menuToggle?.contains(e.target)) { sidebar.classList.remove('active'); document.body.classList.remove('sidebar-open'); } });
        sidebar?.addEventListener('click', (e) => e.stopPropagation());
    });
    </script>
</body>
</html>