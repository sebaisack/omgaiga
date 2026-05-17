<?php
session_start();
include "../component/connect.php";

// 🔐 SECURITY FIX: Use standardized session variables (match unified_login.php)
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../login/unified_login.php?role=student");
    exit;
}

$student_id = $_SESSION['user_id'];  // ← Fixed: was 'student_id'
$student_name = htmlspecialchars($_SESSION['user_name'] ?? 'Student');  // ← Fixed: was 'student_name'

// Fetch the logged-in student's club information from students table
$stmt = $pdo->prepare("
    SELECT id, student_name, club, talent 
    FROM students 
    WHERE id = ?
");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header("Location: ../login/unified_login.php?role=student");
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Clubs - Student Portal</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">

    <style>
        /* ===== CSS VARIABLES (Match student_dashboard.php) ===== */
:root { 
    --primary:#3b82f6; --primary-dark:#1e40af; --success:#27ae60; 
    --danger:#c0392b; --warning:#f59e0b; --dark:#2c3e50; 
    --light:#f8fafc; --border:#e2e8f0; --text:#334155; 
    --text-light:#64748b; --shadow:0 2px 8px rgba(0,0,0,0.06); 
    --radius:12px;
    --gradient-start:#667eea; --gradient-end:#764ba2;
    --sidebar-width: 260px;
    --navbar-height: 65px;
    --transition: all 0.2s ease;
}

/* ===== BASE LAYOUT ===== */
* { box-sizing: border-box; margin: 0; padding: 0; }
html, body {
    font-family: 'Segoe UI', Arial, sans-serif;
    background: #f4f6f9;
    color: var(--text);
    line-height: 1.5;
    min-height: 100vh;
    overflow-x: hidden;
    width: 100%;
    max-width: 100vw;
}
body {
    margin: 0;
    padding-top: var(--navbar-height);
}

.container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 20px;
    width: 100%;
    transition: margin-left 0.3s ease;
}

/* ===== PAGE TITLE ===== */
.page-title {
    font-size: 1.8rem;
    color: var(--dark);
    margin: 20px 0 25px;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 10px;
}
.page-title i {
    color: var(--primary);
}

/* ===== CLUB CARD ===== */
.club-card {
    background: white;
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    padding: 30px;
    margin-bottom: 25px;
}
.club-name {
    font-size: 1.5rem;
    color: var(--dark);
    margin: 0 0 25px;
    padding-bottom: 15px;
    border-bottom: 1px solid var(--border);
    display: flex;
    align-items: center;
    gap: 10px;
}
.club-name i {
    color: var(--primary);
}

/* ===== DETAILS CONTAINER ===== */
.details-container {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
}
.detail-item {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 15px;
    background: var(--light);
    border-radius: 8px;
    
}
.detail-item strong {
    color: var(--dark);
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.detail-item span,
.detail-item em {
    color: var(--text);
    font-size: 1.1rem;
    font-weight: 500;
}

/* ===== NO CLUB STATE ===== */
.no-club {
    background: white;
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    padding: 50px 30px;
    text-align: center;
    color: var(--text-light);
}
.no-club i {
    font-size: 3rem;
    color: var(--primary);
    margin-bottom: 20px;
    opacity: 0.7;
}
.no-club h2 {
    color: var(--dark);
    font-size: 1.3rem;
    margin: 0 0 10px;
}
.no-club p {
    margin: 10px 0;
}

/* ===== BUTTONS ===== */
.btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 24px;
    background: var(--primary);
    color: white;
    text-decoration: none;
    border-radius: var(--radius);
    font-weight: 500;
    margin-top: 15px;
    transition: var(--transition);
    border: none;
    cursor: pointer;
}
.btn:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
}
.btn:active {
    transform: translateY(0);
}

/* ===== FOOTER ===== */
.footer {
    text-align: center;
    padding: 20px 25px;
    color: var(--text-light);
    font-size: 0.88rem;
    border-top: 1px solid var(--border);
    margin-top: 25px;
}
.footer a {
    color: var(--primary);
    text-decoration: none;
    font-weight: 500;
}
.footer a:hover {
    text-decoration: underline;
}

/* ===== SIDEBAR STYLES (Coordinates with header.php) ===== */
.sidebar {
    position: fixed;
    top: var(--navbar-height);
    left: calc(-1 * var(--sidebar-width));
    width: var(--sidebar-width);
    height: calc(100vh - var(--navbar-height));
    background: #fff;
    box-shadow: 2px 0 15px rgba(0,0,0,0.08);
    z-index: 1000;
    transition: left 0.3s ease;
    overflow-y: auto;
    padding: 15px 0;
    border-right: 1px solid var(--border);
}
.sidebar.active { left: 0; }

.sidebar-header {
    padding: 15px 20px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 10px;
}
.sidebar-header h3 {
    font-size: 1.1rem;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 8px;
}
.sidebar-header i { color: var(--primary); }

.nav-links {
    list-style: none;
    display: flex;
    flex-direction: column;
    margin: 0;
    padding: 10px 0;
}
.nav-links li { flex-shrink: 0; margin: 4px 12px; }
.nav-links a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 18px;
    color: var(--text-light);
    text-decoration: none;
    font-weight: 500;
    font-size: 0.95rem;
    border-radius: 10px;
    transition: var(--transition);
}
.nav-links a:hover,
.nav-links a.active {
    background: var(--light);
    color: var(--primary);
    transform: translateX(4px);
}
.nav-links a i {
    width: 22px;
    text-align: center;
    font-size: 1.1rem;
    color: var(--text-light);
    transition: var(--transition);
}
.nav-links a:hover i,
.nav-links a.active i { color: var(--primary); }
.nav-links a span { flex: 1; }

.nav-links .badge {
    background: var(--danger);
    color: white;
    font-size: 0.7rem;
    padding: 2px 8px;
    border-radius: 12px;
    font-weight: 600;
    margin-left: auto;
}

.nav-links li:last-child a {
    color: var(--danger);
    margin-top: auto;
    padding-top: 15px;
    border-top: 1px solid var(--border);
    margin: 15px 12px 10px;
}
.nav-links li:last-child a:hover {
    background: #fef2f2;
    color: #dc2626;
}

/* Sidebar overlay for mobile */
.sidebar-overlay {
    display: none;
    position: fixed;
    top: var(--navbar-height);
    left: 0; right: 0; bottom: 0;
    background: rgba(0,0,0,0.4);
    z-index: 999;
    backdrop-filter: blur(2px);
    animation: fadeIn 0.2s ease;
}
.sidebar-overlay.active { display: block; }
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }

/* ===== NAVBAR ICON BAR ===== */
.icon-bar {
    display: flex;
    align-items: center;
    gap: 12px;
}
.icon-bar .menu-toggle {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 42px;
    height: 42px;
    background: var(--primary);
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 1.2rem;
    cursor: pointer;
    box-shadow: 0 2px 6px rgba(0,0,0,0.1);
    transition: background 0.2s, transform 0.1s;
}
.icon-bar .menu-toggle:hover { background: var(--primary-dark); }
.icon-bar .menu-toggle:active { transform: scale(0.95); }

.icon-bar .user-icon-link {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    background: rgba(255,255,255,0.15);
    color: white;
    border-radius: 50%;
    text-decoration: none;
    font-size: 1.1rem;
    transition: all 0.2s ease;
    border: 2px solid transparent;
}
.icon-bar .user-icon-link:hover {
    background: white;
    color: var(--primary);
    border-color: var(--primary);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.25);
}

/* ===== DESKTOP: CONTENT SQUEEZE (≥993px) ===== */
@media (min-width: 993px) {
    body.sidebar-active .container {
        margin-left: var(--sidebar-width);
    }
}

/* ===== TABLET & MOBILE: NO HORIZONTAL SCROLL (≤992px) ===== */
@media (max-width: 992px) {
    /* Hide navbar brand text */
    .nav-brand span { display: none !important; }
    
    /* Lock viewport to prevent horizontal scroll */
    html, body, .container {
        overflow-x: hidden !important;
        max-width: 100vw !important;
        width: 100% !important;
    }
    
    /* Container stays full-width, no squeeze */
    .container {
        margin-left: 0 !important;
        padding: 15px !important;
    }
    
    /* Club card adjustments */
    .club-card {
        padding: 25px 20px !important;
    }
    .club-name {
        font-size: 1.3rem !important;
        flex-wrap: wrap;
    }
    .details-container {
        grid-template-columns: 1fr !important;
        gap: 15px !important;
    }
    .detail-item {
        padding: 12px !important;
    }
    .detail-item strong {
        font-size: 0.85rem !important;
    }
    .detail-item span,
    .detail-item em {
        font-size: 1rem !important;
    }
    
    /* No club state */
    .no-club {
        padding: 40px 20px !important;
    }
    .no-club i {
        font-size: 2.5rem !important;
    }
    .no-club h2 {
        font-size: 1.15rem !important;
    }
    
    /* Button */
    .btn {
        width: 100% !important;
        justify-content: center !important;
    }
    
    /* Page title */
    .page-title {
        font-size: 1.4rem !important;
        margin: 15px 0 20px !important;
    }
    
    /* Top nav */
    .top-nav {
        padding: 0 15px !important;
        height: 60px !important;
    }
    .menu-toggle {
        width: 40px !important;
        height: 40px !important;
        font-size: 1.1rem !important;
    }
    
    /* Footer */
    .footer {
        padding: 15px 12px !important;
        font-size: 0.85rem !important;
    }
}

/* ===== EXTRA SMALL MOBILE (≤480px) ===== */
@media (max-width: 480px) {
    .container {
        padding: 12px !important;
    }
    .club-card {
        padding: 20px 15px !important;
    }
    .club-name {
        font-size: 1.2rem !important;
    }
    .detail-item {
        padding: 10px !important;
    }
    .detail-item strong {
        font-size: 0.8rem !important;
    }
    .detail-item span,
    .detail-item em {
        font-size: 0.95rem !important;
    }
    .no-club {
        padding: 35px 15px !important;
    }
    .page-title {
        font-size: 1.25rem !important;
    }
}

/* ===== ACCESSIBILITY: REDUCED MOTION ===== */
@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
        scroll-behavior: auto !important;
    }
    .club-card:hover, .btn:hover, .menu-toggle:hover {
        transform: none !important;
    }
}

/* ===== ACCESSIBILITY: HIGH CONTRAST ===== */
@media (prefers-contrast: high) {
    :root {
        --border: #000;
        --text: #000;
        --text-light: #333;
    }
    .club-card, .no-club, .detail-item {
        border: 2px solid #000 !important;
    }
    .btn {
        border: 2px solid currentColor !important;
    }
}

/* ===== PRINT STYLES ===== */
@media print {
    .top-nav, .sidebar, .sidebar-overlay, .menu-toggle, .footer {
        display: none !important;
    }
    body {
        padding-top: 0;
        background: white;
        color: #000;
        overflow-x: visible !important;
    }
    .container {
        max-width: 100%;
        padding: 0;
        margin: 0 !important;
    }
    .club-card, .no-club {
        box-shadow: none;
        border: 1px solid #ccc;
    }
    .btn {
        display: none;
    }
}
    </style>
</head>
<body>
<?php include 'header.php'; ?>

<!-- Main Content -->
<div class="container">
    <h1 class="page-title"><i class="fas fa-futbol"></i> My Club</h1>

    <?php if (!empty($student['club'])): ?>
        <div class="club-card">
            <h2 class="club-name">
                <i class="fas fa-users"></i> <?= htmlspecialchars($student['club']) ?>
            </h2>
            
            <div class="details-container">
                <div class="detail-item">
                    <strong>Your Name</strong>
                    <span><?= htmlspecialchars($student['student_name']) ?></span>
                </div>
                
                <div class="detail-item">
                    <strong>Talent / Skill</strong>
                    <?= !empty($student['talent']) 
                        ? '<span>' . htmlspecialchars($student['talent']) . '</span>' 
                        : '<em style="color:#999;">No talent description yet</em>' 
                    ?>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="no-club">
            <i class="fas fa-futbol"></i>
            <h2>You have not joined any club yet</h2>
            <p style="color:#666; margin: 15px 0 25px;">
                Contact your sport teacher to register for a club.
            </p>
            <a href="student_dashboard.php" class="btn">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    <?php endif; ?>
</div>
<div class="footer">
              <p>&copy; <?php echo date('Y'); ?> - Design and Developed by <a href="../login/developer_info.php">new innovation 02 Tech</a> all rights reserved</p>
            </div>

<script>
// ✅ Sidebar Toggle Functionality
document.addEventListener('DOMContentLoaded', function() {
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    
    // Open sidebar
    if(menuToggle && sidebar) {
        menuToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            sidebar.classList.add('active');
            overlay.classList.add('active');
            document.body.style.overflow = 'hidden';
        });
    }
    
    // Close sidebar via overlay click
    if(overlay && sidebar) {
        overlay.addEventListener('click', function() {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
            document.body.style.overflow = '';
        });
    }
    
    // Close sidebar via Escape key
    document.addEventListener('keydown', function(e) {
        if(e.key === 'Escape' && sidebar.classList.contains('active')) {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
            document.body.style.overflow = '';
        }
    });
    
    // Close sidebar when clicking outside on mobile
    document.addEventListener('click', function(e) {
        if (window.innerWidth <= 992 && 
            !sidebar.contains(e.target) && 
            !menuToggle?.contains(e.target) && 
            sidebar.classList.contains('active')) {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
            document.body.style.overflow = '';
        }
    });
});
</script>

</body>
</html>