<?php
session_start();
include "../component/connect.php";

// 🔐 SECURITY: Standardized authentication check for student role
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../login/unified_login.php?role=student");
    exit;
}

// 🔐 SECURITY: Verify required session data exists
if (!isset($_SESSION['user_id'], $_SESSION['user_name'])) {
    session_destroy();
    header("Location: ../login/unified_login.php?error=session_expired");
    exit;
}

// 🔐 SECURITY: Use standardized, sanitized session variables
$student_id       = (int)$_SESSION['user_id'];
$student_name     = htmlspecialchars($_SESSION['user_name'] ?? 'Student', ENT_QUOTES, 'UTF-8');
$student_username = htmlspecialchars($_SESSION['username'] ?? '', ENT_QUOTES, 'UTF-8');
$student_school   = htmlspecialchars($_SESSION['school_name'] ?? '', ENT_QUOTES, 'UTF-8');

// 🔐 SECURITY: Validate and sanitize filter inputs
$selected_talent  = substr(trim($_GET['talent'] ?? ''), 0, 100);
$status_filter    = trim($_GET['status'] ?? '');
$search_query     = substr(trim($_GET['search'] ?? ''), 0, 150);

// Valid status options for filtering
$valid_statuses = ['Pending', 'Not Pending'];

// Initialize variables
$district_results = [];
$stats = ['total' => 0, 'pending' => 0, 'not_pending' => 0, 'avg_score' => 0];
$available_talents = [];

// 🔒 CORE SECURITY: All queries scoped to authenticated student_id ONLY
if ($student_id > 0) {
    /*
     * 🔐 SECURITY ARCHITECTURE:
     * - Query JOINs district_result → students → schools
     * - WHERE clause ALWAYS includes: dr.student_id = ? (bound parameter)
     * - Student can NEVER access another student's data regardless of URL manipulation
     * - All user inputs are sanitized and used only in prepared statement parameters
     */
    
    // Base query - scoped to current student
    $query = "SELECT dr.*, s.student_name, s.username, s.talent, s.club, 
                     sch.school_name, sch.region, sch.district
              FROM district_result dr
              INNER JOIN students s ON dr.student_id = s.id
              INNER JOIN schools sch ON s.school_id = sch.school_id
              WHERE dr.student_id = ?";
    $params = [$student_id];
    
    // Apply talent filter (still scoped to current student)
    if (!empty($selected_talent)) {
        $query .= " AND dr.talent_name = ?";
        $params[] = $selected_talent;
    }
    
    // Apply status filter
    if (!empty($status_filter) && in_array($status_filter, $valid_statuses)) {
        $query .= " AND dr.status = ?";
        $params[] = $status_filter;
    }
    
    // Apply search filter (searches student name, username, talent, school)
    if (!empty($search_query)) {
        $search_param = "%$search_query%";
        $query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR dr.talent_name LIKE ? OR sch.school_name LIKE ?)";
        $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
    }
    
    // 🔐 SECURITY: Add LIMIT to prevent resource exhaustion
    $query .= " ORDER BY dr.uploaded_at DESC LIMIT 500";
    
    try {
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $district_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Calculate personal statistics
        if (!empty($district_results)) {
            $stats['total'] = count($district_results);
            $scores = [];
            
            foreach ($district_results as $r) {
                if ($r['status'] === 'Pending') {
                    $stats['pending']++;
                } elseif ($r['status'] === 'Not Pending') {
                    $stats['not_pending']++;
                }
                if (is_numeric($r['total_score'])) {
                    $scores[] = (float)$r['total_score'];
                }
            }
            $stats['avg_score'] = !empty($scores) 
                ? round(array_sum($scores) / count($scores), 1) 
                : 0;
            
            // Fetch unique talents for filter dropdown (only this student's)
            $talentStmt = $pdo->prepare("
                SELECT DISTINCT dr.talent_name 
                FROM district_result dr 
                WHERE dr.student_id = ? AND dr.talent_name IS NOT NULL 
                ORDER BY dr.talent_name ASC
            ");
            $talentStmt->execute([$student_id]);
            $available_talents = $talentStmt->fetchAll(PDO::FETCH_COLUMN);
        }
    } catch (PDOException $e) {
        // 🔐 SECURITY: Log sanitized error, never expose DB structure to user
        error_log("District results fetch error for student $student_id: " . 
                 preg_replace('/[\'";\\\]/', '', $e->getMessage()));
        // Fail silently - display empty state to user
    }
}

// 🔐 SECURITY: Add security headers
header("X-Frame-Options: SAMEORIGIN");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src https://cdnjs.cloudflare.com;");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>District Results - <?= $student_name ?></title>
      <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <!-- 🔐 SECURITY: CSP meta tag (supplemental) -->
    <meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src https://cdnjs.cloudflare.com;">
    <style>
/* ===== CSS VARIABLES ===== */
:root { 
    --primary:#3b82f6; --primary-dark:#1e40af; --success:#27ae60; 
    --danger:#c0392b; --warning:#f59e0b; --dark:#2c3e50; 
    --light:#f8fafc; --border:#e2e8f0; --text:#334155; 
    --text-light:#64748b; --shadow:0 2px 8px rgba(0,0,0,0.06); 
    --radius:8px; --sidebar-width: 260px; --navbar-height: 65px;
    --transition: all 0.2s ease;
}

/* ===== BASE RESET ===== */
* { box-sizing: border-box; margin: 0; padding: 0; }
html, body {
    font-family: 'Segoe UI', Arial, sans-serif;
    background: #f4f6f9; color: var(--text); line-height: 1.5;
    min-height: 100vh; overflow-x: hidden; width: 100%; max-width: 100vw;
}
body { padding-top: var(--navbar-height); }
.container { max-width: 1200px; margin: 0 auto; padding: 20px; width: 100%; transition: margin-left 0.3s ease; }

/* ===== TOP NAVIGATION ===== */
.top-nav { position: fixed; top: 0; left: 0; right: 0; background: white; height: var(--navbar-height); display: flex; align-items: center; justify-content: space-between; padding: 0 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); z-index: 1000; }
.nav-brand { font-weight: 700; color: var(--dark); font-size: 1.3rem; display: flex; align-items: center; gap: 10px; }
.nav-brand i { color: var(--primary); }
.nav-user { display: flex; align-items: center; gap: 15px; font-size: 0.95rem; color: var(--text-light); }
.nav-user strong { color: var(--dark); }
.menu-toggle { display: flex; align-items: center; justify-content: center; width: 42px; height: 42px; background: var(--primary); color: white; border: none; border-radius: 8px; font-size: 1.2rem; cursor: pointer; transition: background 0.2s, transform 0.1s; }
.menu-toggle:hover { background: var(--primary-dark); }
.menu-toggle:active { transform: scale(0.95); }

/* ===== PAGE HEADER ===== */
.page-header { background: white; padding: 20px 25px; border-radius: var(--radius); margin-bottom: 25px; box-shadow: var(--shadow); display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.page-header h2 { font-size: 1.4rem; color: var(--dark); display: flex; align-items: center; gap: 10px; }
.page-header h2 i { color: var(--primary); }

/* ===== TABLE (DESKTOP) ===== */
.table-container { background: white; border-radius: var(--radius); box-shadow: var(--shadow); margin-bottom: 25px; overflow: hidden; width: 100%; }
.table-wrapper { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
table { width: 100%; border-collapse: collapse; min-width: 900px; }
thead { background: var(--light); position: sticky; top: 0; z-index: 10; }
th, td { padding: 14px 16px; text-align: left; border-bottom: 1px solid var(--border); font-size: 0.95rem; }
th { font-weight: 600; color: var(--dark); text-transform: uppercase; font-size: 0.8rem; letter-spacing: 0.5px; }
tbody tr { transition: var(--transition); }
tbody tr:hover { background: var(--light); transform: translateX(4px); }
tbody tr:last-child td { border-bottom: none; }

/* ===== BADGES ===== */
.grade-badge { display: inline-flex; align-items: center; gap: 6px; padding: 5px 14px; border-radius: 20px; font-weight: 600; font-size: 0.85rem; min-width: 45px; }
.grade-a { background: #dcfce7; color: #166534; } .grade-b { background: #dbeafe; color: #1e40af; }
.grade-c { background: #fef3c7; color: #92400e; } .grade-d { background: #fee2e2; color: #991b1b; } .grade-f { background: #f1f5f9; color: #475569; }
.grade-point { font-size: 0.75rem; opacity: 0.8; margin-left: 4px; }

.status-badge { display: inline-flex; align-items: center; gap: 6px; padding: 5px 14px; border-radius: 20px; font-weight: 500; font-size: 0.85rem; }
.status-pending { background: #fef3c7; color: #92400e; }
.status-pending::before { content: ''; width: 8px; height: 8px; background: #f59e0b; border-radius: 50%; animation: pulse-dot 2s infinite; }
.status-not-pending { background: linear-gradient(135deg, #27ae60, #2ecc71); color: white; font-weight: 600; }
.status-not-pending::before { content: '✓'; font-weight: bold; }
@keyframes pulse-dot { 0%,100%{opacity:1;transform:scale(1);} 50%{opacity:0.6;transform:scale(0.9);} }

/* ===== EMPTY STATE & FOOTER ===== */
.empty-state { background: white; border-radius: var(--radius); box-shadow: var(--shadow); padding: 50px 30px; text-align: center; color: var(--text-light); }
.empty-state i { font-size: 3rem; color: var(--primary); margin-bottom: 20px; opacity: 0.7; }
.empty-state strong { display: block; color: var(--dark); font-size: 1.1rem; margin-bottom: 8px; }
.empty-state p { margin: 10px 0; }
.empty-state a { display: inline-flex; align-items: center; gap: 8px; padding: 10px 20px; background: var(--primary); color: white; text-decoration: none; border-radius: var(--radius); font-weight: 500; margin-top: 15px; transition: var(--transition); }
.empty-state a:hover { background: var(--primary-dark); transform: translateY(-2px); }
.footer { text-align: center; padding: 20px 25px; color: var(--text-light); font-size: 0.88rem; border-top: 1px solid var(--border); margin-top: 25px; }
.footer a { color: var(--primary); text-decoration: none; font-weight: 500; }
.footer a:hover { text-decoration: underline; }

/* ===== SIDEBAR ===== */
.sidebar { position: fixed; top: var(--navbar-height); left: calc(-1 * var(--sidebar-width)); width: var(--sidebar-width); height: calc(100vh - var(--navbar-height)); background: #fff; box-shadow: 2px 0 15px rgba(0,0,0,0.08); z-index: 1000; transition: left 0.3s ease; overflow-y: auto; padding: 15px 0; border-right: 1px solid var(--border); }
.sidebar.active { left: 0; }
.sidebar-header { padding: 15px 20px; border-bottom: 1px solid var(--border); margin-bottom: 10px; }
.sidebar-header h3 { font-size: 1.1rem; color: var(--dark); display: flex; align-items: center; gap: 8px; }
.sidebar-header i { color: var(--primary); }
.nav-links { list-style: none; display: flex; flex-direction: column; margin: 0; padding: 10px 0; }
.nav-links li { flex-shrink: 0; margin: 4px 12px; }
.nav-links a { display: flex; align-items: center; gap: 12px; padding: 14px 18px; color: var(--text-light); text-decoration: none; font-weight: 500; font-size: 0.95rem; border-radius: 10px; transition: var(--transition); }
.nav-links a:hover, .nav-links a.active { background: var(--light); color: var(--primary); transform: translateX(4px); }
.nav-links a i { width: 22px; text-align: center; font-size: 1.1rem; color: var(--text-light); transition: var(--transition); }
.nav-links a:hover i, .nav-links a.active i { color: var(--primary); }
.nav-links a span { flex: 1; }
.nav-links .badge { background: var(--danger); color: white; font-size: 0.7rem; padding: 2px 8px; border-radius: 12px; font-weight: 600; margin-left: auto; }
.nav-links li:last-child a { color: var(--danger); margin-top: auto; padding-top: 15px; border-top: 1px solid var(--border); margin: 15px 12px 10px; }
.nav-links li:last-child a:hover { background: #fef2f2; color: #dc2626; }
.sidebar-overlay { display: none; position: fixed; top: var(--navbar-height); left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.4); z-index: 999; backdrop-filter: blur(2px); animation: fadeIn 0.2s ease; }
.sidebar-overlay.active { display: block; }
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }

/* ===== DESKTOP SQUEEZE (≥993px) ===== */
@media (min-width: 993px) {
    body.sidebar-active .container { margin-left: var(--sidebar-width); }
}

/* =========================================
   📱 MOBILE & TABLET (≤992px) - EXACT 2-COLUMN CARD LAYOUT
   Header in Col 1 | Data in Col 2 | Stacked Rows
   ========================================= */
@media (max-width: 992px) {
    .nav-brand span { display: none !important; }
    html, body, .container, .table-container, .table-wrapper { overflow-x: hidden !important; max-width: 100vw !important; width: 100% !important; }
    .container { margin-left: 0 !important; padding: 12px !important; }

    /* Convert table to vertical cards */
    table { display: block !important; min-width: auto !important; border: none !important; }
    thead { display: none !important; }
    tbody { display: flex !important; flex-direction: column !important; gap: 14px !important; }
    
    tr {
        display: flex !important; flex-direction: column !important;
        background: white !important; border: 1px solid var(--border) !important;
        border-radius: var(--radius) !important; box-shadow: var(--shadow) !important;
        padding: 0 !important; margin: 0 !important; overflow: hidden !important;
    }
    
    /* Each cell becomes exactly 1 row with 2 columns */
    td {
        display: flex !important; justify-content: space-between !important; align-items: center !important;
        flex-wrap: wrap !important; padding: 12px 16px !important;
        border-bottom: 1px solid var(--border) !important; font-size: 0.9rem !important; min-height: 46px !important;
    }
    td:last-child { border-bottom: none !important; }

    /* 🔑 EXPLICIT HEADER MAPPING (Column 1) */
    td:nth-child(1)::before { content: "Student" !important; }
    td:nth-child(2)::before { content: "Username" !important; }
    td:nth-child(3)::before { content: "Talent" !important; }
    td:nth-child(4)::before { content: "Score" !important; }
    td:nth-child(5)::before { content: "Grade" !important; }
    td:nth-child(6)::before { content: "GP" !important; }
    td:nth-child(7)::before { content: "Remarks" !important; }
    td:nth-child(8)::before { content: "Status" !important; }
    td:nth-child(9)::before { content: "Uploaded" !important; }

    /* Header Styling */
    td::before {
        font-weight: 600 !important; color: var(--dark) !important;
        flex: 0 0 38% !important; text-align: left !important;
        font-size: 0.85rem !important; line-height: 1.4 !important;
        word-break: break-word !important; margin-right: 8px !important;
    }

    /* 🔑 DATA CONTAINER (Column 2) */
    td > * {
        flex: 1 !important; text-align: right !important;
        display: flex !important; justify-content: flex-end !important;
        align-items: center !important; flex-wrap: wrap !important;
        word-break: break-word !important; overflow-wrap: break-word !important;
    }
    td strong { text-align: right !important; width: 100% !important; }
    
    /* Badge Alignment */
    .grade-badge, .status-badge {
        display: inline-flex !important; justify-content: flex-end !important;
        padding: 4px 10px !important; font-size: 0.85rem !important;
        min-width: auto !important; width: auto !important; margin-left: auto !important;
    }
    .grade-point { display: block !important; width: 100% !important; text-align: right !important; margin-top: 3px !important; margin-left: 0 !important; font-size: 0.75rem !important; opacity: 0.8; }

    /* UI Adjustments */
    .page-header { padding: 15px !important; flex-direction: column !important; align-items: flex-start !important; }
    .page-header h2 { font-size: 1.2rem !important; }
    .top-nav { padding: 0 15px !important; height: 60px !important; }
    .menu-toggle { width: 40px !important; height: 40px !important; font-size: 1.1rem !important; }
    .footer { padding: 15px 12px !important; font-size: 0.85rem !important; }
}

/* ===== SMALL MOBILE (≤768px) ===== */
@media (max-width: 768px) {
    .container { padding: 10px !important; }
    td { padding: 10px 14px !important; font-size: 0.85rem !important; min-height: 42px !important; }
    td::before { flex: 0 0 40% !important; font-size: 0.8rem !important; }
    td > * { font-size: 0.85rem !important; }
    .grade-badge, .status-badge { padding: 3px 8px !important; font-size: 0.8rem !important; }
}

/* ===== EXTRA SMALL (≤480px) ===== */
@media (max-width: 480px) {
    .container { padding: 8px !important; }
    td { padding: 9px 12px !important; font-size: 0.8rem !important; min-height: 40px !important; }
    td::before { flex: 0 0 42% !important; font-size: 0.75rem !important; }
    td > * { font-size: 0.8rem !important; }
    .empty-state { padding: 35px 15px !important; }
    .empty-state a { width: 100% !important; justify-content: center !important; }
}

/* ===== ACCESSIBILITY ===== */
@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after { animation-duration: 0.01ms !important; transition-duration: 0.01ms !important; scroll-behavior: auto !important; }
    tr:hover, .empty-state a:hover, .menu-toggle:hover { transform: none !important; }
}
@media (prefers-contrast: high) {
    :root { --border: #000; --text: #000; --text-light: #333; }
    .table-container, .page-header, .empty-state, tr { border: 2px solid #000 !important; }
    .grade-badge, .status-badge { border: 2px solid currentColor !important; }
}

/* ===== PRINT ===== */
@media print {
    .top-nav, .sidebar, .sidebar-overlay, .menu-toggle, .footer { display: none !important; }
    body { padding-top: 0; background: white; color: #000; overflow-x: visible !important; }
    .container { max-width: 100%; padding: 0; margin: 0 !important; }
    table { display: table !important; box-shadow: none; border: 1px solid #ccc; min-width: auto !important; }
    thead { display: table-header-group !important; position: static !important; }
    tbody { display: table-row-group !important; }
    tr { display: table-row !important; border: none !important; box-shadow: none !important; margin: 0 !important; }
    th, td { display: table-cell !important; border: 1px solid #ccc; padding: 6px; font-size: 0.8rem; white-space: normal !important; position: static !important; text-align: left !important; width: auto !important; }
    td::before { display: none !important; }
    .grade-badge, .status-badge { border: 1px solid #000; color: #000 !important; background: none !important; padding: 3px 8px; }
}
    </style>
</head>
<body>

<?php include 'header.php'; ?>
<div class="container">
    <div class="page-header">
        <div><h2><i class="fas fa-map-marked-alt"></i> My District Assessment Results</h2></div>
    </div>

  

    <!-- Filters Bar -->
   

    <!-- Results Table -->
    <?php if(!empty($district_results)): ?>
        <div class="table-container">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th> Student</th>
                            <th>Username</th>
                            <th>Talent</th>
                            <th>Score</th>
                            <th>Grade</th>
                            <th>GP</th>
                            <th>Remarks</th>
                            <th>Status</th>
                            <th>Uploaded</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($district_results as $res): 
                            // 🔐 SECURITY: Escape all outputs consistently
                            $school_display  = htmlspecialchars($res['school_name'] ?? '—', ENT_QUOTES, 'UTF-8');
                            $student_display = htmlspecialchars($res['student_name'] ?? '—', ENT_QUOTES, 'UTF-8');
                            $username_display= htmlspecialchars($res['username'] ?? '—', ENT_QUOTES, 'UTF-8');
                            $talent_display  = htmlspecialchars($res['talent_name'] ?? '—', ENT_QUOTES, 'UTF-8');
                            $score_display   = is_numeric($res['total_score']) ? (int)$res['total_score'] . '%' : 'N/A';
                            $grade_display   = htmlspecialchars($res['grade'] ?? '—', ENT_QUOTES, 'UTF-8');
                            $gp_display      = htmlspecialchars($res['grade_point'] ?? '—', ENT_QUOTES, 'UTF-8');
                            $remarks_display = htmlspecialchars($res['remarks'] ?? '—', ENT_QUOTES, 'UTF-8');
                            $status_display  = htmlspecialchars($res['status'] ?? '—', ENT_QUOTES, 'UTF-8');
                            $date_display    = htmlspecialchars(date('M d, Y h:i A', strtotime($res['uploaded_at'] ?? 'now')), ENT_QUOTES, 'UTF-8');
                            
                            // Safe grade coloring
                            $gradeFirst = strtolower($grade_display[0] ?? '');
                            $gradeClass = match($gradeFirst){
                                'a'=>'grade-a','b'=>'grade-b','c'=>'grade-c','d'=>'grade-d',default=>'grade-f'
                            };
                            // Status badge styling
                            $statusClass = match($status_display){
                                'Pending'=>'status-pending','Not Pending'=>'status-not-pending',default=>''
                            };
                        ?>
                        <tr>
    
                            <td><span class="student-name" data-label="Student"><?= $student_display ?></span></td>
                            <td><span class="username-cell" data-label="Username"><?= $username_display ?></span></td>
                            <td><span class="talent-cell" data-label="Talent"><?= $talent_display ?></span></td>
                            <td data-label="Score"><strong><?= $score_display ?></strong></td>
                            <td data-label="Grade"><span class="grade-badge <?= $gradeClass ?>"><?= $grade_display ?><span class="grade-point"><?= $gp_display ?></span></span></td>
                         <td data-label="GP"><?= $gp_display ?></td>
                            <td data-label="Remarks"><?= $remarks_display ?></td>
                            <td data-label="Status"><span class="status-badge <?= $statusClass ?>"><?= $status_display ?></span></td>
                            <td class="upload-info" data-label="Uploaded"><?= $date_display ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
        <!-- Empty State -->
        <div class="empty-state">
            <i class="fas fa-inbox"></i><br><br>
            <strong>No district results found</strong>
            <p>Your district assessment results will appear here after they are uploaded and processed.</p>
           <!-- <a href="student_dashboard.php"><i class="fas fa-home"></i> Return to Dashboard</a>-->
        </div>
    <?php endif; ?>
</div>
<div class="footer">
              <p>&copy; <?php echo date('Y'); ?> - Design and Developed by <a href="../login/developer_info.php">new innovation 02 Tech</a> all rights reserved</p>
            </div>


<!-- 🔐 SECURITY: JavaScript for sidebar toggle -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    
    if(menuToggle && sidebar) {
        menuToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            sidebar.classList.add('active');
            overlay.classList.add('active');
            document.body.style.overflow = 'hidden';
        });
    }
    
    if(overlay && sidebar) {
        overlay.addEventListener('click', function() {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
            document.body.style.overflow = '';
        });
    }
    
    document.addEventListener('keydown', function(e) {
        if(e.key === 'Escape' && sidebar.classList.contains('active')) {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
            document.body.style.overflow = '';
        }
    });
});
</script>

</body>
</html>