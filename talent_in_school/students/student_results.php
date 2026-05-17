<?php
session_start();
include "../component/connect.php";

// 🔐 FIX #1: Use standardized session check + verify role
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../login/unified_login.php?role=student");
    exit;
}

// 🔐 FIX #2: Verify required session data exists (set at login)
if (!isset($_SESSION['user_id'], $_SESSION['user_name'])) {
    session_destroy();
    header("Location: ../login/unified_login.php?error=session_expired");
    exit;
}

// 🔐 FIX #3: Use standardized session keys (matching unified_login.php)
$student_id       = (int)$_SESSION['user_id'];
$student_name     = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');
$student_username = htmlspecialchars($_SESSION['username'] ?? '', ENT_QUOTES, 'UTF-8');

// 🔐 FIX #4: Validate and limit filter input
$selected_talent = substr(trim($_GET['talent'] ?? ''), 0, 100);  // Limit length

// Initialize variables
$results = [];
$stats = ['total' => 0, 'pending' => 0, 'promoted' => 0, 'avg_score' => 0];
$talents = [];
$has_promoted = false;

if ($student_id > 0) {
    /* 
     * 🔒 SECURITY: Query is scoped to authenticated student_id ONLY
     * - Uses prepared statement with bound parameter
     * - JOINs students table to get profile info
     * - Cannot be manipulated to view other students' data
     */
    $query = "SELECT r.result_id, s.student_name, s.username, s.club, 
                     r.talent_name, r.total_score, r.grade, r.status, r.uploaded_at
              FROM results r
              INNER JOIN students s ON r.student_id = s.id
              WHERE r.student_id = ?";
    $params = [$student_id];
    
    // Apply talent filter (still scoped to current student)
    if (!empty($selected_talent)) {
        $query .= " AND r.talent_name = ?";
        $params[] = $selected_talent;
    }
    
    // 🔐 FIX #5: Add LIMIT to prevent DoS via large result sets
    $query .= " ORDER BY r.uploaded_at DESC LIMIT 500";
    
    try {
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Calculate personal stats + check for promoted status
        if (!empty($results)) {
            $stats['total'] = count($results);
            $scores = [];
            foreach ($results as $r) {
                if ($r['status'] === 'Pending') $stats['pending']++;
                if ($r['status'] === 'Promoted') {
                    $stats['promoted']++;
                    $has_promoted = true;
                }
                if (is_numeric($r['total_score'])) $scores[] = (float)$r['total_score'];
            }
            $stats['avg_score'] = !empty($scores) ? round(array_sum($scores) / count($scores), 1) : 0;
            
            // Fetch unique talents for filter (only this student's)
            $talentStmt = $pdo->prepare("SELECT DISTINCT talent_name FROM results WHERE student_id = ? ORDER BY talent_name");
            $talentStmt->execute([$student_id]);
            $talents = $talentStmt->fetchAll(PDO::FETCH_COLUMN);
        }
    } catch (PDOException $e) {
        // 🔐 FIX #6: Log sanitized error (no DB structure exposure)
        error_log("Results fetch error for student $student_id: " . preg_replace('/[\'";\\\]/', '', $e->getMessage()));
        // Fail silently - don't expose DB errors to user
    }
}

// 🔐 FIX #7: Add security headers
header("X-Frame-Options: SAMEORIGIN");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src https://cdnjs.cloudflare.com;");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Results - <?= $student_name ?></title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <!-- 🔐 FIX #8: Add CSP meta tag (supplemental) -->
    <meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src https://cdnjs.cloudflare.com;">
    <style>
/* ===== CSS VARIABLES (Match student_dashboard.php) ===== */
:root { 
    --primary:#3b82f6; --primary-dark:#1e40af; --success:#27ae60; 
    --danger:#c0392b; --warning:#f59e0b; --dark:#2c3e50; 
    --light:#f8fafc; --border:#e2e8f0; --text:#334155; 
    --text-light:#64748b; --shadow:0 2px 8px rgba(0,0,0,0.06); 
    --radius:8px;
    --gradient-start:#667eea; --gradient-end:#764ba2;
    --sidebar-width: 260px;
    --transition: all 0.2s ease;
    --navbar-height: 70px;
}

/* ===== BASE LAYOUT ===== */
* { box-sizing: border-box; margin: 0; padding: 0; }
html, body {
    font-family: 'Segoe UI', Arial, sans-serif;
    background: #f4f6f9;
    color: var(--text);
    line-height: 1.5;
    min-height: 100vh;
    overflow-x: hidden; /* Prevent horizontal scroll globally */
}
body {
    margin: 0;
    padding-top: var(--navbar-height);
}

.container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 20px;
    transition: margin-left 0.3s ease;
}

/* ===== PROMO BANNER ===== */
.promo-banner {
    background: linear-gradient(135deg, var(--gradient-start), var(--gradient-end));
    color: white;
    padding: 16px 20px;
    border-radius: var(--radius);
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 15px;
    box-shadow: var(--shadow);
    animation: slideIn 0.3s ease;
}
@keyframes slideIn {
    from { opacity: 0; transform: translateY(-10px); }
    to { opacity: 1; transform: translateY(0); }
}
.promo-banner i {
    font-size: 1.5rem;
    background: rgba(255,255,255,0.2);
    width: 45px;
    height: 45px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.promo-banner .message {
    font-weight: 600;
    font-size: 1.05rem;
}
.promo-banner .subtext {
    font-size: 0.9rem;
    opacity: 0.9;
}

/* ===== PAGE HEADER ===== */
.page-header {
    background: white;
    padding: 20px 25px;
    border-radius: var(--radius);
    margin-bottom: 25px;
    box-shadow: var(--shadow);
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.page-header h2 {
    font-size: 1.4rem;
    color: var(--dark);
    display: flex;
    align-items: center;
    gap: 10px;
}
.page-header h2 i {
    color: var(--primary);
}

/* ===== TABLE WRAPPER & TABLE ===== */
.table-wrapper {
    background: white;
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    width: 100%;
}
table {
    width: 100%;
    border-collapse: collapse;
    min-width: 900px;
}
thead {
    background: var(--light);
    position: sticky;
    top: 0;
    z-index: 10;
}
th, td {
    padding: 14px 16px;
    text-align: left;
    border-bottom: 1px solid var(--border);
    font-size: 0.95rem;
    white-space: nowrap;
}
th {
    font-weight: 600;
    color: var(--dark);
    text-transform: uppercase;
    font-size: 0.8rem;
    letter-spacing: 0.5px;
}
tbody tr {
    transition: var(--transition);
}
tbody tr:hover {
    background: var(--light);
    transform: translateX(4px);
}
tbody tr:last-child td {
    border-bottom: none;
}

/* ===== GRADE BADGES ===== */
.grade-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 5px 14px;
    border-radius: 20px;
    font-weight: 600;
    font-size: 0.85rem;
    min-width: 45px;
}
.grade-a { background: #dcfce7; color: #166534; }
.grade-b { background: #dbeafe; color: #1e40af; }
.grade-c { background: #fef3c7; color: #92400e; }
.grade-d { background: #fee2e2; color: #991b1b; }
.grade-f { background: #f1f5f9; color: #475569; }

/* ===== STATUS BADGES ===== */
.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 14px;
    border-radius: 20px;
    font-weight: 500;
    font-size: 0.85rem;
}
.status-pending {
    background: #fef3c7;
    color: #92400e;
}
.status-pending::before {
    content: '';
    width: 8px;
    height: 8px;
    background: #f59e0b;
    border-radius: 50%;
    animation: pulse-dot 2s infinite;
}
.status-promoted {
    background: linear-gradient(135deg, #27ae60, #2ecc71);
    color: white;
    font-weight: 600;
}
.status-promoted::before {
    content: '✓';
    font-weight: bold;
}
@keyframes pulse-dot {
    0%, 100% { opacity: 1; transform: scale(1); }
    50% { opacity: 0.6; transform: scale(0.9); }
}

/* ===== EMPTY STATE ===== */
.empty-state {
    background: white;
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    padding: 50px 30px;
    text-align: center;
    color: var(--text-light);
}
.empty-state i {
    font-size: 3rem;
    color: var(--primary);
    margin-bottom: 20px;
    opacity: 0.7;
}
.empty-state p {
    margin: 10px 0;
}
.empty-state p:first-of-type {
    color: var(--dark);
    font-size: 1.1rem;
    font-weight: 600;
}

/* ===== BUTTONS ===== */
.btn-back {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 24px;
    background: var(--primary);
    color: white;
    text-decoration: none;
    border-radius: var(--radius);
    font-weight: 500;
    margin-top: 20px;
    transition: var(--transition);
    border: none;
    cursor: pointer;
}
.btn-back:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
}
.btn-back:active {
    transform: translateY(0);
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

.sidebar .nav-links {
    list-style: none;
    display: flex;
    flex-direction: column;
    margin: 0;
    padding: 10px 0;
}
.sidebar .nav-links li {
    flex-shrink: 0;
    margin: 4px 12px;
}
.sidebar .nav-links a,
.nav-logout-btn {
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
    width: 100%;
    background: none;
    border: none;
    cursor: pointer;
    text-align: left;
}
.sidebar .nav-links a:hover,
.nav-logout-btn:hover {
    background: var(--light);
    color: var(--primary);
    transform: translateX(4px);
}
.sidebar .nav-links a i,
.nav-logout-btn i {
    width: 22px;
    text-align: center;
    font-size: 1.1rem;
    color: var(--text-light);
    transition: var(--transition);
}
.sidebar .nav-links a:hover i,
.nav-logout-btn:hover i {
    color: var(--primary);
}
.sidebar .nav-links li:last-child {
    margin-top: auto;
    padding-top: 15px;
    border-top: 1px solid var(--border);
    margin-bottom: 10px;
}
.nav-logout-btn {
    color: var(--danger);
    background: none;
    border: none;
    width: 100%;
    text-align: left;
    cursor: pointer;
    font: inherit;
    padding: 14px 18px;
    display: flex;
    align-items: center;
    gap: 12px;
    border-radius: 10px;
    transition: var(--transition);
}
.nav-logout-btn:hover {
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

/* ===== NAVBAR ICON BAR (Coordinates with header.php) ===== */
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

/* ===== RESPONSIVE: DESKTOP - CONTENT SQUEEZE ===== */
@media (min-width: 993px) {
    body.sidebar-active .container {
        margin-left: var(--sidebar-width);
    }
}

/* ===== RESPONSIVE: TABLET & MOBILE - NO HORIZONTAL SCROLL ===== */
@media (max-width: 992px) {
    /* Hide navbar title on mobile */
    .navbar h1 { display: none !important; }
    
    /* Prevent any horizontal scroll */
    body, html, .container, .table-wrapper {
        overflow-x: hidden !important;
        max-width: 100vw !important;
    }
    
    /* Container stays full-width, no squeeze */
    .container {
        margin-left: 0 !important;
        padding: 15px !important;
    }
    
    /* Table: Force responsive wrapping without horizontal scroll */
    .table-wrapper {
        overflow-x: visible !important;
        -webkit-overflow-scrolling: auto;
    }
    table {
        min-width: 100% !important;
        width: 100% !important;
        display: table !important;
        table-layout: fixed !important; /* Forces columns to fit */
    }
    th, td {
        white-space: normal !important; /* Allow text wrapping */
        word-wrap: break-word !important;
        font-size: 0.85rem !important;
        padding: 10px 8px !important;
    }
    
    /* Hide mobile card labels if causing overflow */
    td::before { display: none !important; }
    
    /* Keep badges compact */
    .grade-badge, .status-badge {
        padding: 4px 10px !important;
        font-size: 0.8rem !important;
        min-width: auto !important;
    }
}

/* ===== RESPONSIVE: MOBILE CARD-STYLE TABLE (Fallback) ===== */
@media (max-width: 768px) {
    /* Alternative: Card-style layout if table still overflows */
    .table-wrapper { overflow: visible !important; }
    table, thead, tbody, th, td, tr { display: block; }
    thead tr { position: absolute; top: -9999px; left: -9999px; }
    tbody tr {
        margin-bottom: 15px;
        border: 1px solid var(--border);
        border-radius: var(--radius);
        padding: 12px;
        background: white;
        display: block !important;
    }
    td {
        border: none;
        padding: 8px 0 !important;
        position: relative;
        padding-left: 45% !important;
        text-align: right !important;
        border-bottom: 1px solid var(--border) !important;
        display: block !important;
        font-size: 0.85rem !important;
    }
    td:last-child { border-bottom: none !important; }
    td::before {
        content: attr(data-label);
        position: absolute;
        left: 12px;
        width: 42%;
        padding-right: 10px;
        font-weight: 600;
        color: var(--dark);
        text-align: left;
        white-space: normal;
        font-size: 0.85rem;
        display: block !important;
    }
    .grade-badge, .status-badge {
        justify-content: flex-end !important;
        display: inline-flex !important;
    }
}

/* ===== EXTRA SMALL MOBILE: Tighten Spacing ===== */
@media (max-width: 480px) {
    .container { padding: 12px !important; }
    .page-header { padding: 15px !important; flex-direction: column; align-items: flex-start; }
    .page-header h2 { font-size: 1.2rem !important; }
    .promo-banner { padding: 12px 15px !important; flex-direction: column; text-align: center; }
    .promo-banner i { margin-bottom: 8px; }
    th, td { padding: 8px 6px !important; font-size: 0.8rem !important; }
    .btn-back { width: 100%; justify-content: center; }
}

/* ===== ACCESSIBILITY: REDUCED MOTION ===== */
@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
        scroll-behavior: auto !important;
    }
    .promo-banner, tbody tr:hover, .btn-back:hover,
    .avatar-plus-btn:hover, .modal-close:hover {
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
    .table-wrapper, .promo-banner, .page-header, .empty-state {
        border: 2px solid #000;
    }
    .grade-badge, .status-badge {
        border: 2px solid currentColor;
    }
    .btn-back {
        border: 2px solid currentColor;
    }
}

/* ===== PRINT STYLES ===== */
@media print {
    .sidebar, .navbar, .menu-toggle, .sidebar-overlay, 
    .promo-banner, .btn-back, .icon-bar {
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
    table {
        box-shadow: none;
        border: 1px solid #ccc;
        min-width: auto !important;
        table-layout: auto !important;
    }
    th, td {
        border: 1px solid #ccc;
        padding: 6px;
        font-size: 0.8rem;
        white-space: normal !important;
    }
    .grade-badge, .status-badge {
        border: 1px solid #000;
        color: #000 !important;
        background: none !important;
        padding: 3px 8px;
    }
    .empty-state { border: 1px solid #ccc; }
}

/* ===== ANIMATION FOR PROMOTED ROWS (JS-triggered) ===== */
@keyframes pulse {
    0%, 100% { background: white; }
    50% { background: #dbeafe; }
}
    </style>
</head>
<body>

<?php include 'header.php'; ?>

<div class="container">

    <!-- 🔔 PROMOTED NOTIFICATION BANNER (Shows only if any result is promoted) -->
    <?php if($has_promoted): ?>
    <div class="promo-banner">
        <i class="fas fa-trophy"></i>
        <div>
            <div class="message">🎉 Your result has been promoted!</div>
            <span class="subtext">Be prepared for the next competition</span>
        </div>
    </div>
    <?php endif; ?>

    <!-- Page Header -->
    <div class="page-header">
        <h2><i class="fas fa-clipboard-check"></i> My Assessment Results</h2>
    </div>

    <!-- Results Table - ONLY shows current student's data -->
    <?php if(!empty($results)): ?>
        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Username</th>
                        <th>Club</th>
                        <th>Talent</th>
                        <th>Score</th>
                        <th>Grade</th>
                        <th>Status</th>
                        <th>Submitted</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($results as $r): 
                        // 🔐 FIX #9: Escape all outputs consistently with ENT_QUOTES, UTF-8
                        $student_name_display = htmlspecialchars($r['student_name'], ENT_QUOTES, 'UTF-8');
                        $username_display = htmlspecialchars($r['username'], ENT_QUOTES, 'UTF-8');
                        $club_display = htmlspecialchars($r['club'] ?? '-', ENT_QUOTES, 'UTF-8');
                        $talent_display = htmlspecialchars($r['talent_name'], ENT_QUOTES, 'UTF-8');
                        $score_display = is_numeric($r['total_score']) ? (int)$r['total_score'] . '%' : 'N/A';
                        $grade_display = htmlspecialchars($r['grade'], ENT_QUOTES, 'UTF-8');
                        $status_display = htmlspecialchars($r['status'], ENT_QUOTES, 'UTF-8');
                        $date_display = htmlspecialchars(date('M d, Y \a\t g:i A', strtotime($r['uploaded_at'])), ENT_QUOTES, 'UTF-8');
                        
                        // Safe grade coloring based on first letter
                        $gradeFirst = strtolower($grade_display[0] ?? '');
                        $gradeClass = match($gradeFirst){
                            'a'=>'grade-a','b'=>'grade-b','c'=>'grade-c','d'=>'grade-d',default=>'grade-f'
                        };
                        // Status badge styling
                        $statusClass = match($status_display){
                            'Pending'=>'status-pending','Promoted'=>'status-promoted',default=>''
                        };
                    ?>
                    <tr>
                        <td data-label="Student"><strong><?= $student_name_display ?></strong></td>
                        <td data-label="Username"><?= $username_display ?></td>
                        <td data-label="Club"><?= $club_display ?></td>
                        <td data-label="Talent"><?= $talent_display ?></td>
                        <td data-label="Score"><strong><?= $score_display ?></strong></td>
                        <td data-label="Grade"><span class="grade-badge <?= $gradeClass ?>"><?= $grade_display ?></span></td>
                        <td data-label="Status"><span class="status-badge <?= $statusClass ?>"><?= $status_display ?></span></td>
                        <td data-label="Submitted"><?= $date_display ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <!-- Empty State: No results for this student -->
        <div class="empty-state">
            <i class="fas fa-inbox"></i>
            <p><strong>No assessments submitted yet</strong></p>
            <p style="font-size:0.98rem;color:var(--text-light);">Upload your talent videos to see your results here.</p>
           <!-- <a href="student_upload.php" class="btn-back">
                <i class="fas fa-upload"></i> Upload Assessment
            </a>-->
        </div>
    <?php endif; ?>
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
            document.body.style.overflow = 'hidden'; // Prevent background scroll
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
    
    // Optional: Highlight newly promoted items if redirected with flag
    const urlParams = new URLSearchParams(window.location.search);
    if(urlParams.get('just_promoted') === '1') {
        document.querySelectorAll('.status-promoted').forEach(el => {
            const row = el.closest('tr');
            if(row) {
                row.style.animation = 'pulse 1.5s ease';
                row.style.transition = 'background 0.3s';
            }
        });
        // Remove flag from URL after animation
        setTimeout(() => {
            if(window.history.replaceState) {
                const newUrl = window.location.pathname;
                window.history.replaceState({}, document.title, newUrl);
            }
        }, 2000);
    }
});
</script>

<style>
@keyframes pulse {
    0%, 100% { background: white; }
    50% { background: #dbeafe; }
}
</style>

</body>
</html>