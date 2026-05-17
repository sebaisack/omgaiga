<?php
session_start();
include "../component/connect.php";

// 🔐 SECURITY FIX: Standardized session check
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'student') {
    header("Location: /talent_in_school/login/unified_login.php?role=student");
    exit;
}

$student_id = $_SESSION['user_id'];
$student_name = htmlspecialchars($_SESSION['user_name'] ?? 'Student');

// Fetch announcements
$announcements = [];
try {
    $stmt = $pdo->prepare("
        SELECT title, message, created_at 
        FROM announcements 
        WHERE visible_to_students = 1 
        AND category IN ('talent', 'club', 'sport', 'event')
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $stmt->execute();
    $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Announcements fetch error: " . $e->getMessage());
}

$stats = [
    'talent_score' => '92/100',
    'club_participation' => '4 clubs',
    'upcoming_auditions' => '2 pending',
    'achievements' => '7 earned'
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Talent Dashboard - Student Portal</title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    
    <style>
        :root { 
            --primary:#3b82f6; --primary-dark:#1e40af; --success:#27ae60; 
            --danger:#c0392b; --warning:#f59e0b; --dark:#2c3e50; 
            --light:#f8fafc; --border:#e2e8f0; --text:#334155; 
            --text-light:#64748b; --shadow:0 2px 8px rgba(0,0,0,0.06); 
            --radius:8px;
            --gradient-start:#667eea; --gradient-end:#764ba2;
            --sidebar-width: 260px;
        }

        *{box-sizing:border-box;margin:0;padding:0;}
        body{
            font-family:'Segoe UI',Arial,sans-serif;
            background:#f4f6f9;
            margin:0;
            padding-top:70px;
            color:var(--text);
            line-height:1.5;
            transition: margin-left 0.3s ease;
        }

       

       
        .badge{
            background:#e74c3c;
            color:white;
            font-size:0.72rem;
            padding:2px 9px;
            border-radius:18px;
            margin-left:auto;
            font-weight:600;
        }

        /* ===== TOP NAVIGATION ===== */
        .top-nav{
            position:fixed;
            top:0;
            left:0;
            right:0;
            background:white;
            height:65px;
            display:flex;
            align-items:center;
            justify-content:space-between;
            padding:0 25px;
            box-shadow:0 2px 10px rgba(0,0,0,0.08);
            z-index:1000;
        }
        .nav-brand{
            font-weight:700;
            color:var(--dark);
            font-size:2rem;
            display:flex;
            align-items:center;
            gap:10px;
        }
        .nav-brand i{color:var(--primary);}
        .nav-user{
            display:flex;
            align-items:center;
            gap:15px;
            font-size: 2rem;
            color:var(--text-light);
        }
        .nav-user strong{color:var(--dark);}

        /* ===== MENU TOGGLE BUTTON ===== */
        .menu-toggle{
            display:flex;
            align-items:center;
            justify-content:center;
            width:42px;
            height:42px;
            background:var(--primary);
            color:white;
            border:none;
            border-radius:8px;
            font-size:1.7rem;
            cursor:pointer;
            box-shadow:0 2px 6px rgba(0,0,0,0.1);
            transition:background 0.2s, transform 0.1s;
            z-index:1001;
        }
        .menu-toggle:hover{background:var(--primary-dark);}
        .menu-toggle:active{transform:scale(0.95);}

        /* ===== MAIN CONTENT - SQUEEZE WHEN SIDEBAR ACTIVE ===== */
        .main-content{
            max-width:1200px;
            margin:0 auto;
            padding:20px;
            transition: margin-left 0.3s ease;
        }
        
        /* ✅ When sidebar is active on desktop, squeeze content right */
        @media (min-width: 993px) {
            body.sidebar-active .main-content {
                margin-left: var(--sidebar-width);
            }
        }
        
        /* ✅ On mobile, sidebar overlays content (no squeeze) */
        @media (max-width: 992px) {
            body.sidebar-active .main-content {
                margin-left: 0;
            }
            body.sidebar-active::before {
                content: '';
                position: fixed;
                top: 0; left: 0; right: 0; bottom: 0;
                background: rgba(0,0,0,0.3);
                z-index: 997;
                animation: fadeIn 0.2s ease;
            }
        }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }

        /* ===== DASHBOARD HEADER ===== */
        .dashboard-header{
            background:white;
            padding:20px 25px;
            border-radius:var(--radius);
            margin-bottom:25px;
            box-shadow:var(--shadow);
            display:flex;
            justify-content:space-between;
            align-items:center;
            flex-wrap:wrap;
            gap:15px;
        }
        .welcome-section h1{
            font-size:2rem;
            color:var(--dark);
            margin-bottom:5px;
        }
        .welcome-section p{
            color:var(--text-light);
            font-size:0.95rem;
        }

        /* ===== STATS CARDS ===== */
        .stats-grid{
            display:grid;
            grid-template-columns:repeat(auto-fit,minmax(200px,1fr));
            gap:15px;
            margin-bottom:25px;
        }
        .stat-card{
            background:white;
            padding:20px;
            border-radius:var(--radius);
            box-shadow:var(--shadow);
            display:flex;
            align-items:center;
            gap:15px;
            border-top:3px solid var(--primary);
            transition:transform 0.2s, box-shadow 0.2s;
        }
        .stat-card:hover{
            transform:translateY(-3px);
            box-shadow:0 6px 20px rgba(0,0,0,0.1);
        }
        .stat-icon{
            width:50px;
            height:50px;
            border-radius:12px;
            background:linear-gradient(135deg,var(--gradient-start),var(--gradient-end));
            display:flex;
            align-items:center;
            justify-content:center;
            color:white;
            font-size:1.3rem;
            flex-shrink:0;
        }
        .stat-info h3{
            font-size:1.4rem;
            font-weight:700;
            color:var(--dark);
            margin-bottom:3px;
        }
        .stat-info p{
            font-size:0.85rem;
            color:var(--text-light);
        }
        .footer { 
            text-align: center;
            padding: 15px 25px 20px;
            color: #64748b;
            font-size: 0.88rem;
        }
        .footer a { color: #6366f1; text-decoration: none; font-weight: 500; }
        .footer a:hover { text-decoration: underline; }
        /* ===== CONTENT GRID ===== */
        .content-grid{
            display:grid;
            grid-template-columns:2fr 1fr;
            gap:20px;
            margin-bottom:25px;
        }

        /* ===== CARDS ===== */
        .card{
            background:white;
            border-radius:var(--radius);
            box-shadow:var(--shadow);
            margin-bottom:20px;
            overflow:hidden;
        }
        .card-header{
            padding:16px 20px;
            border-bottom:1px solid var(--border);
            display:flex;
            justify-content:space-between;
            align-items:center;
            flex-wrap:wrap;
            gap:10px;
        }
        .card-header h3{
            font-size:1.1rem;
            color:var(--dark);
            display:flex;
            align-items:center;
            gap:8px;
        }
        .card-header a{
            color:var(--primary);
            text-decoration:none;
            font-size:0.9rem;
            font-weight:500;
            transition:color 0.2s;
        }
        .card-header a:hover{color:var(--primary-dark);}

        .announcement-item{
            padding:15px 20px;
            border-bottom:1px solid var(--border);
            transition:background 0.2s;
        }
        .announcement-item:hover{background:var(--light);}
        .announcement-item:last-child{border-bottom:none;}
        .announcement-item h4{
            font-size:1rem;
            color:var(--dark);
            margin-bottom:6px;
            display:flex;
            align-items:center;
            gap:8px;
        }
        .announcement-item h4 i{color:var(--primary);font-size:0.85rem;}
        .announcement-item p{
            font-size:0.92rem;
            color:var(--text-light);
            margin-bottom:8px;
            line-height:1.4;
        }
        .announcement-item .date{
            display:inline-flex;
            align-items:center;
            gap:5px;
            font-size:0.82rem;
            color:var(--text-light);
            background:var(--light);
            padding:4px 10px;
            border-radius:20px;
        }
        .announcement-item .date i{font-size:0.75rem;}

        .quick-actions{
            display:grid;
            grid-template-columns:repeat(2,1fr);
            gap:10px;
            padding:15px 20px 20px;
        }
        .action-btn{
            display:flex;
            flex-direction:column;
            align-items:center;
            justify-content:center;
            padding:15px 10px;
            background:var(--light);
            border:2px solid var(--border);
            border-radius:var(--radius);
            text-decoration:none;
            color:var(--text);
            transition:all 0.2s;
            text-align:center;
            gap:8px;
        }
        .action-btn i{
            font-size:1.3rem;
            color:var(--primary);
            transition:transform 0.2s;
        }
        .action-btn span{
            font-size:0.85rem;
            font-weight:500;
        }
        .action-btn:hover{
            border-color:var(--primary);
            background:white;
            transform:translateY(-2px);
            box-shadow:var(--shadow);
        }
        .action-btn:hover i{transform:scale(1.1);}

        .dashboard-footer{
            text-align:center;
            padding:20px;
            color:var(--text-light);
            font-size:0.85rem;
            border-top:1px solid var(--border);
            margin-top:10px;
        }
        .dashboard-footer a{color:var(--primary);text-decoration:none;}
        .dashboard-footer a:hover{text-decoration:underline;}

        /* ===== RESPONSIVE ===== */
        @media(max-width:992px){
            .content-grid{grid-template-columns:1fr;}
            .quick-actions{grid-template-columns:repeat(3,1fr);}
            .dashboard-header{flex-direction:column;text-align:center;}
            .dashboard-header .welcome-section{text-align:center;}
        }

        @media(max-width:768px){
            .top-nav{padding:0 15px;height:60px;}
            .nav-brand span{display:none;}
            .stats-grid{grid-template-columns:repeat(2,1fr);}
            .quick-actions{grid-template-columns:repeat(2,1fr);}
            .card-header{flex-direction:column;align-items:flex-start;gap:8px;}
            .card-header a{align-self:flex-end;}
            .announcement-item h4{font-size:0.95rem;}
            .announcement-item p{font-size:0.9rem;}
        }

        @media(max-width:480px){
            .stats-grid{grid-template-columns:1fr;}
            .quick-actions{grid-template-columns:1fr;}
            .stat-card{padding:15px;gap:12px;}
            .stat-icon{width:40px;height:40px;font-size:1.1rem;}
            .stat-info h3{font-size:1.2rem;}
            .announcement-item{padding:12px 15px;}
            .announcement-item h4{font-size:0.9rem;}
            .announcement-item p{font-size:0.85rem;}
        }

        /* ===== ACCESSIBILITY ===== */
        @media(prefers-reduced-motion:reduce){
            *,*::before,*::after{
                animation-duration:0.01ms !important;
                animation-iteration-count:1 !important;
                transition-duration:0.01ms !important;
                scroll-behavior:auto !important;
            }
        }

        @media(prefers-contrast:high){
            :root{ --border:#000; --text:#000; --text-light:#333; }
            .stat-card,.card{border:2px solid #000;}
            .action-btn{border-width:3px;}
        }

        @media print{
            .sidebar,.top-nav,.menu-toggle,.sidebar-overlay{display:none !important;}
            body{padding-top:0;background:white;color:#000;}
            .main-content{max-width:100%;padding:0;}
            .card,.stat-card{box-shadow:none;border:1px solid #ccc;break-inside:avoid;}
            .action-btn,.card-header a{display:none;}
            .dashboard-footer{position:static;margin-top:30px;}
        }

        /* ===== USER ICON IN TOP NAV ===== */
        .nav-user .user-icon-link {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            background: var(--light);
            color: var(--primary);
            border-radius: 50%;
            text-decoration: none;
            font-size: 1.1rem;
            transition: all 0.2s ease;
            margin-right: 8px;
            border: 2px solid transparent;
        }
        .nav-user .user-icon-link:hover {
            background: white;
            color: var(--primary-dark);
            border-color: var(--primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.25);
        }
        .nav-user .user-icon-link:active { transform: translateY(0); }
    </style>
</head>
<body>
<?php include 'header.php'; ?>
 
    <!-- ===== MAIN CONTENT ===== -->
    <div class="main-content">
        <div class="dashboard-header">
            <div class="welcome-section">
                <h1>Welcome back, <?= $student_name ?>! 🎭</h1>
                <p>Track your talents, clubs, and upcoming performances</p>
            </div>
        </div>

       <!-- <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-star"></i></div>
                <div class="stat-info">
                    <h3><?= $stats['talent_score'] ?></h3>
                    <p>Overall Talent Score</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-microphone-alt"></i></div>
                <div class="stat-info">
                    <h3><?= $stats['upcoming_auditions'] ?></h3>
                    <p>Pending Auditions</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-medal"></i></div>
                <div class="stat-info">
                    <h3><?= $stats['achievements'] ?></h3>
                    <p>Achievements Earned</p>
                </div>
            </div>
        </div>-->

        <div class="content-grid">
            <div class="left-column">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-calendar-alt"></i> Upcoming Performances & Deadlines</h3>
                        <a href="manage_announcements.php">announcements</a>
                    </div>
                    <div class="announcement-item">
                        <h4><i class="fas fa-music"></i> School Talent Show Auditions</h4>
                        <p>Submit your performance video for the annual talent showcase</p>
                        <span class="date"><i class="far fa-clock"></i> Due: Apr 28, 2026</span>
                    </div>
                    <div class="announcement-item">
                        <h4><i class="fas fa-futbol"></i> Inter-School Sports Trial</h4>
                        <p>Registration closes soon for regional football trials</p>
                        <span class="date"><i class="far fa-clock"></i> Due: May 2, 2026</span>
                    </div>
                    <div class="announcement-item">
                        <h4><i class="fas fa-palette"></i> Art Exhibition Submission</h4>
                        <p>Submit your best artwork for the spring gallery display</p>
                        <span class="date"><i class="far fa-clock"></i> Due: May 5, 2026</span>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-users"></i> Talent, Club & Auditions</h3>
                        <a href="student_clubs.php">View All</a>
                    </div>
                    
                </div>
            </div>

            <div class="right-column">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-bolt"></i> Quick Talent Actions</h3>
                    </div>
                    <div class="quick-actions">
                         <a href="student_profile.php" class="action-btn">
                            <i class="fas fa-user-graduate"></i><span>Profile</span>
                        </a>
                        <a href="student_results.php" class="action-btn">
                            <i class="fas fa-trophy"></i><span>View Talent Scores</span>
                        </a>
                        <a href="" class="action-btn">
                            <i class="fas fa-envelope"></i><span>Contact Coach</span>
                        </a>
                        <a href="student_clubs.php" class="action-btn">
                            <i class="fas fa-users"></i><span>Joined Club</span>
                        </a>
                        <a href="#" class="action-btn">
                            <i class="fas fa-video"></i><span>Upload Portfolio</span>
                        </a>
                       
                        <a href="#" class="action-btn">
                            <i class="fas fa-cog"></i><span>Notification Settings</span>
                        </a>
                    </div>
                </div>
            </div>
            
        </div>
<div class="footer">
              <p>&copy; <?php echo date('Y'); ?> - Design and Developed by <a href="../login/developer_info.php">new innovation 02 Tech</a> all rights reserved</p>
            </div>

    </div>

    <!-- JavaScript for Interactions -->
    <script>
        const menuToggle = document.getElementById('menuToggle');
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const body = document.body;
        
        function toggleSidebar() {
            sidebar?.classList.toggle('active');
            overlay?.classList.toggle('active');
            body.classList.toggle('sidebar-active');
            document.body.style.overflow = sidebar?.classList.contains('active') && window.innerWidth <= 992 ? 'hidden' : '';
        }
        
        if (menuToggle) {
            menuToggle.addEventListener('click', (e) => {
                e.stopPropagation();
                toggleSidebar();
            });
        }
        
        if (overlay) {
            overlay.addEventListener('click', toggleSidebar);
        }

        document.addEventListener('click', (e) => {
            if (window.innerWidth <= 992 && 
                sidebar?.classList.contains('active') && 
                !sidebar.contains(e.target) && 
                !menuToggle?.contains(e.target)) {
                sidebar.classList.remove('active');
                overlay?.classList.remove('active');
                body.classList.remove('sidebar-active');
                document.body.style.overflow = '';
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && sidebar?.classList.contains('active')) {
                sidebar.classList.remove('active');
                overlay?.classList.remove('active');
                body.classList.remove('sidebar-active');
                document.body.style.overflow = '';
            }
        });

        if (sidebar) {
            sidebar.addEventListener('click', (e) => e.stopPropagation());
        }

        document.addEventListener('DOMContentLoaded', () => {
            const currentPath = window.location.pathname.split('/').pop();
            document.querySelectorAll('.nav-links a').forEach(link => {
                const href = link.getAttribute('href');
                if (href && href === currentPath) {
                    link.classList.add('active');
                }
            });
        });
    </script>
</body>
</html>