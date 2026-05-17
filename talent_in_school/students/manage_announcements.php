<?php
session_start();
include "../component/connect.php";

// 🔐 Enforce PDO Exception Mode (prevents silent failures)
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// 🔐 Authentication
// ✅ Only Student can access
//if (!isset($_SESSION['student_id'])) {
 //   header("Location: ../login/unified_login.php?role=student");
//    exit;
//}

// ✅ FIX: Define $student_name to prevent "Undefined variable" warning
$student_name = htmlspecialchars($_SESSION['student_name'] ?? 'Student');

// 🔐 CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ===============================
   🗑️ AUTO-DELETE "ENDED" ANNOUNCEMENTS
   =============================== */
$now = date('Y-m-d H:i:s');
// Automatically delete announcements that have ended (end_datetime is in the past)
try {
    $delete_stmt = $pdo->prepare("DELETE FROM announcements WHERE end_datetime < ?");
    $delete_stmt->execute([$now]);
} catch (PDOException $e) {
    // Log error silently, don't expose to user
    error_log("Auto-delete error: " . $e->getMessage());
}

/* ===============================
   🔍 FILTERS & PAGINATION
   =============================== */
$search     = trim($_GET['search'] ?? '');
$category   = trim($_GET['category'] ?? '');
$status     = trim($_GET['status'] ?? '');
$page       = max(1, (int)($_GET['page'] ?? 1));
$per_page   = 10;
$offset     = ($page - 1) * $per_page;

$valid_cats = ['Music','Dance','Theater/Drama','Visual Arts','Literary Arts','Sports','Culinary Arts','Technology','Academic'];
if (!in_array($category, $valid_cats, true)) $category = '';
if (!in_array($status, ['upcoming','ongoing','past'], true)) $status = '';

/* ===============================
   🧩 DYNAMIC WHERE CLAUSE (Positional ?)
   =============================== */
$wheres = [];
$params = [];

if ($search !== '') {
    $sp = "%$search%";
    $wheres[] = "(title LIKE ? OR venue LIKE ? OR description LIKE ?)";
    $params[] = $sp; $params[] = $sp; $params[] = $sp;
}
if ($category !== '') {
    $wheres[] = "talent_category = ?";
    $params[] = $category;
}
if ($status === 'upcoming') {
    $wheres[] = "start_datetime > ?";
    $params[] = $now;
} elseif ($status === 'ongoing') {
    $wheres[] = "start_datetime <= ? AND end_datetime >= ?";
    $params[] = $now; $params[] = $now;
} elseif ($status === 'past') {
    $wheres[] = "end_datetime < ?";
    $params[] = $now;
}

$where_sql = !empty($wheres) ? "WHERE " . implode(" AND ", $wheres) : "";

/* ===============================
   📊 COUNT TOTAL
   =============================== */
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM announcements $where_sql");
$count_stmt->execute($params);
$total_announcements = (int)$count_stmt->fetchColumn();
$total_pages = max(1, ceil($total_announcements / $per_page));

/* ===============================
   📋 FETCH ANNOUNCEMENTS
   =============================== */
$case_params = [$now, $now, $now];
$final_params = array_merge($params, $case_params);

$query = "SELECT *, 
          CASE 
            WHEN start_datetime > ? THEN 'upcoming'
            WHEN start_datetime <= ? AND end_datetime >= ? THEN 'ongoing'
            ELSE 'past'
          END as status_label
          FROM announcements 
          $where_sql 
          ORDER BY start_datetime DESC 
          LIMIT " . (int)$per_page . " OFFSET " . (int)$offset;

try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($final_params);
    $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // ✅ Sync stored status with real-time calculation
    foreach ($announcements as $ann) {
        $real_status = $ann['status_label'];
        if ($ann['status'] !== $real_status) {
            $update = $pdo->prepare("UPDATE announcements SET status = ? WHERE id = ?");
            $update->execute([$real_status, $ann['id']]);
        }
    }
} catch (PDOException $e) {
    error_log("Announcements fetch error: " . $e->getMessage());
    $announcements = [];
}

/* ===============================
   🎨 HELPER FUNCTIONS
   =============================== */
function formatDate($dt) { return date('M j, Y', strtotime($dt)); }
function formatTime($dt) { return date('g:i A', strtotime($dt)); }
function getStatusBadge($status) {
    $m = [
        'upcoming' => '<span class="badge badge-upcoming">Upcoming</span>',
        'ongoing'  => '<span class="badge badge-ongoing">🔴 Live</span>',
        'past'     => '<span class="badge badge-past">Ended</span>'
    ];
    return $m[$status] ?? '';
}
function getCategoryIcon($cat) {
    $i = [
        'Music' => '🎵', 'Dance' => '💃', 'Theater/Drama' => '🎭',
        'Visual Arts' => '🎨', 'Literary Arts' => '✍️', 'Sports' => '⚽',
        'Culinary Arts' => '👨‍🍳', 'Technology' => '💻', 'Academic' => '📚'
    ];
    return $i[$cat] ?? '📢';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Announcements - Student Portal</title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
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
    width: 100%;
    max-width: 100vw;
}
body {
    margin: 0;
   padding-top: 7rem;
}

.container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 20px;
    width: 100%;
    transition: margin-left 0.3s ease;
}

/* ===== PAGE HEADER & TITLE ===== */
.page-header {
    background: white;
    padding: 20px 25px;
    border-radius: var(--radius);
    margin-bottom: 25px;
    box-shadow: var(--shadow);
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 15px;
}
.page-title {
    font-size: 1.6rem;
    color: var(--dark);
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0;
}
.page-title i { color: var(--primary); }

/* ===== FILTERS ===== */
.filters {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}
.filter-select {
    padding: 10px 16px;
    border: 2px solid var(--border);
    border-radius: 8px;
    font-size: 0.9rem;
    background: white;
    color: var(--text);
    cursor: pointer;
    transition: var(--transition);
    min-width: 160px;
}
.filter-select:focus {
    border-color: var(--primary);
    outline: none;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}

/* ===== STATS GRID ===== */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}
.stat-card {
    background: white;
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    padding: 20px;
    text-align: center;
    transition: var(--transition);
}
.stat-card:hover { transform: translateY(-3px); box-shadow: 0 6px 20px rgba(0,0,0,0.1); }

.stat-number {
    font-size: 1.8rem;
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 4px;
}
.stat-label {
    font-size: 0.85rem;
    color: var(--text-light);
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* ===== TABLE WRAPPER - HORIZONTAL SCROLL ENABLED ===== */
.table-wrapper {
    background: white;
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    margin-bottom: 25px;
    width: 100%;
}
table {
    width: 100%;
    border-collapse: collapse;
    min-width: 900px;
    display: table !important;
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
tbody tr { transition: var(--transition); }
tbody tr:hover { background: var(--light); }
tbody tr:last-child td { border-bottom: none; }

td:nth-child(2) {
    white-space: normal !important;
    min-width: 200px;
    max-width: 250px;
}
td:nth-child(2) small {
    display: block;
    margin-top: 4px;
    color: var(--text-light);
}

/* ===== BADGES & TAGS ===== */
.badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
}
.badge-upcoming { background: #fef3c7; color: #92400e; }
.badge-ongoing { background: #fee2e2; color: #991b1b; }
.badge-past { background: #e2e8f0; color: #475569; }

.category-tag {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    background: var(--light);
    border-radius: 6px;
    font-size: 0.85rem;
    color: var(--text);
}

/* ===== ACTION BUTTONS ===== */
.action-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 16px;
    background: var(--primary);
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 0.85rem;
    font-weight: 500;
    cursor: pointer;
    transition: var(--transition);
    text-decoration: none;
}
.action-btn:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
}
.action-btn:active { transform: translateY(0); }
.action-btn i { font-size: 0.9rem; }

/* ===== PAGINATION ===== */
.pagination {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 20px 0;
    flex-wrap: wrap;
}
.page-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 38px;
    height: 38px;
    padding: 0 12px;
    background: white;
    border: 2px solid var(--border);
    border-radius: 8px;
    color: var(--text);
    text-decoration: none;
    font-size: 0.9rem;
    font-weight: 500;
    transition: var(--transition);
}
.page-link:hover,
.page-link.active {
    background: var(--primary);
    border-color: var(--primary);
    color: white;
}
.page-link.disabled {
    background: var(--light);
    color: var(--text-light);
    cursor: not-allowed;
}
.page-info {
    margin-left: 15px;
    font-size: 0.9rem;
    color: var(--text-light);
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
.empty-state strong {
    display: block;
    color: var(--dark);
    font-size: 1.1rem;
    margin-bottom: 8px;
}
.empty-state p { margin: 10px 0; }
.empty-state a { color: var(--primary); text-decoration: none; font-weight: 500; }
.empty-state a:hover { text-decoration: underline; }

/* ===== FOOTER ===== */
.footer {
    text-align: center;
    padding: 20px 25px;
    color: var(--text-light);
    font-size: 0.88rem;
    border-top: 1px solid var(--border);
    margin-top: 25px;
}
.footer a { color: var(--primary); text-decoration: none; font-weight: 500; }
.footer a:hover { text-decoration: underline; }

/* ===== MODALS ===== */
.modal {
    display: none;
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(0,0,0,0.5);
    z-index: 9999;
    align-items: center;
    justify-content: center;
    animation: fadeIn 0.2s ease;
    backdrop-filter: blur(4px);
}
.modal.active { display: flex; }
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }

.modal-content {
    background: white;
    border-radius: var(--radius);
    padding: 24px 28px;
    max-width: 600px;
    width: 90%;
    box-shadow: 0 20px 60px rgba(0,0,0,0.3);
    animation: slideUp 0.3s ease;
    position: relative;
    border: 1px solid var(--border);
}
@keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }

.modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 20px;
    padding-bottom: 15px;
    border-bottom: 1px solid var(--border);
}
.modal-title {
    font-size: 1.2rem;
    color: var(--dark);
    font-weight: 700;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
}
.modal-close {
    background: none;
    border: none;
    font-size: 1.5rem;
    color: var(--text-light);
    cursor: pointer;
    padding: 4px;
    border-radius: 6px;
    transition: var(--transition);
    line-height: 1;
}
.modal-close:hover { color: var(--danger); background: #fee2e2; }

.modal-body { margin-bottom: 20px; color: var(--text); }
.modal-footer {
    display: flex;
    gap: 12px;
    justify-content: flex-end;
    padding-top: 15px;
    border-top: 1px solid var(--border);
}

.detail-row {
    display: flex;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid var(--border);
}
.detail-row:last-child { border-bottom: none; }
.detail-label {
    font-weight: 600;
    color: var(--dark);
    flex: 0 0 120px;
    font-size: 0.9rem;
}
.detail-value {
    flex: 1;
    color: var(--text);
    font-size: 0.95rem;
    word-break: break-word;
}

.delete-confirm {
    text-align: center;
    padding: 10px 0;
    color: var(--text);
}
.delete-confirm p { margin: 8px 0; }
.delete-actions { justify-content: center; gap: 15px; }

/* ===== TOAST NOTIFICATIONS ===== */
.toast {
    position: fixed;
    bottom: 25px;
    right: 25px;
    padding: 14px 20px;
    background: var(--dark);
    color: white;
    border-radius: var(--radius);
    font-size: 0.9rem;
    font-weight: 500;
    box-shadow: 0 4px 16px rgba(0,0,0,0.2);
    z-index: 10000;
    animation: slideInRight 0.3s ease;
    transition: opacity 0.3s ease;
}
.toast.success { background: var(--success); }
.toast.error { background: var(--danger); }
@keyframes slideInRight {
    from { opacity: 0; transform: translateX(100px); }
    to { opacity: 1; transform: translateX(0); }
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

/* ===== TABLET & MOBILE (≤992px) - HORIZONTAL SCROLL TABLE ===== */
@media (max-width: 992px) {
    .nav-brand span { display: none !important; }
    .container {
        margin-left: 0 !important;
        padding: 15px !important;
    }
    .page-header {
        padding: 15px !important;
        flex-direction: column !important;
        align-items: flex-start !important;
    }
    .page-title {
        font-size: 1.3rem !important;
    }
    .filters {
        width: 100% !important;
        justify-content: flex-start !important;
    }
    .filter-select {
        width: 100% !important;
        max-width: 200px !important;
    }
    .stats-grid {
        grid-template-columns: repeat(2, 1fr) !important;
        gap: 12px !important;
    }
    .stat-number {
        font-size: 1.5rem !important;
    }
    .stat-label {
        font-size: 0.8rem !important;
    }
    .table-wrapper {
        overflow-x: auto !important;
        -webkit-overflow-scrolling: touch;
        width: 100% !important;
    }
    table {
        display: table !important;
        min-width: 900px !important;
        width: auto !important;
    }
    thead {
        display: table-header-group !important;
        position: sticky !important;
        top: 0 !important;
    }
    tbody {
        display: table-row-group !important;
    }
    tr {
        display: table-row !important;
    }
    td {
        display: table-cell !important;
        white-space: nowrap !important;
        padding: 12px 14px !important;
        font-size: 0.9rem !important;
    }
    td:nth-child(2) {
        white-space: normal !important;
        min-width: 180px !important;
        max-width: 220px !important;
    }
    .badge, .category-tag, .action-btn {
        display: inline-flex !important;
        margin-left: 0 !important;
    }
    .action-btn {
        padding: 6px 12px !important;
        font-size: 0.8rem !important;
    }
    .pagination {
        flex-wrap: wrap !important;
        gap: 6px !important;
    }
    .page-link {
        min-width: 34px !important;
        height: 34px !important;
        padding: 0 10px !important;
        font-size: 0.85rem !important;
    }
    .page-info {
        width: 100% !important;
        text-align: center !important;
        margin-left: 0 !important;
        margin-top: 10px !important;
    }
    .empty-state {
        padding: 40px 20px !important;
    }
    .empty-state i {
        font-size: 2.5rem !important;
    }
    .footer {
        padding: 15px 12px !important;
        font-size: 0.85rem !important;
    }
    .top-nav {
        padding: 0 15px !important;
        height: 60px !important;
    }
    .menu-toggle {
        width: 40px !important;
        height: 40px !important;
        font-size: 1.1rem !important;
    }
}

@media (max-width: 768px) {
    .container { padding: 12px !important; }
    .stats-grid { grid-template-columns: repeat(2, 1fr) !important; }
    .stat-number { font-size: 1.3rem !important; }
    td {
        padding: 10px 12px !important;
        font-size: 0.85rem !important;
    }
    td:nth-child(2) {
        min-width: 160px !important;
        max-width: 200px !important;
    }
    .badge, .category-tag {
        padding: 3px 8px !important;
        font-size: 0.75rem !important;
    }
    .action-btn {
        padding: 5px 10px !important;
        font-size: 0.75rem !important;
    }
    .modal-content { padding: 20px !important; max-width: 95% !important; }
    .detail-row { flex-direction: column !important; gap: 4px !important; }
    .detail-label { flex: none !important; width: 100% !important; }
    .detail-value { text-align: left !important; }
}

@media (max-width: 480px) {
    .container { padding: 10px !important; }
    .page-header { padding: 12px !important; }
    .page-title { font-size: 1.15rem !important; }
    .filter-select { padding: 8px 12px !important; font-size: 0.85rem !important; }
    .stats-grid { grid-template-columns: 1fr 1fr !important; }
    .stat-card { padding: 15px !important; }
    .stat-number { font-size: 1.2rem !important; }
    .stat-label { font-size: 0.75rem !important; }
    td {
        padding: 9px 10px !important;
        font-size: 0.8rem !important;
    }
    td:nth-child(2) {
        min-width: 140px !important;
        max-width: 180px !important;
    }
    .empty-state { padding: 35px 15px !important; }
    .empty-state i { font-size: 2rem !important; }
    .toast {
        left: 15px !important;
        right: 15px !important;
        width: auto !important;
        text-align: center !important;
    }
}

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
        scroll-behavior: auto !important;
    }
    .stat-card:hover, .action-btn:hover, .page-link:hover, .menu-toggle:hover {
        transform: none !important;
    }
}

@media (prefers-contrast: high) {
    :root {
        --border: #000;
        --text: #000;
        --text-light: #333;
    }
    .table-wrapper, .page-header, .empty-state, .modal-content {
        border: 2px solid #000 !important;
    }
    .badge, .category-tag, .action-btn {
        border: 2px solid currentColor !important;
    }
}

@media print {
    .top-nav, .sidebar, .sidebar-overlay, .menu-toggle, .footer,
    .filters, .pagination, .action-btn, .modal {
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
        display: table !important;
        box-shadow: none;
        border: 1px solid #ccc;
        min-width: auto !important;
    }
    thead {
        display: table-header-group !important;
        position: static !important;
    }
    tbody {
        display: table-row-group !important;
    }
    tr {
        display: table-row !important;
        border: none !important;
    }
    th, td {
        display: table-cell !important;
        border: 1px solid #ccc;
        padding: 6px;
        font-size: 0.8rem;
        white-space: normal !important;
    }
    .badge, .category-tag {
        border: 1px solid #000;
        color: #000 !important;
        background: none !important;
        padding: 2px 6px;
    }
    .empty-state { border: 1px solid #ccc; }
}
    </style>
</head>
<body>
<?php include 'header.php'; ?>
<div class="container">
    <div class="page-header">
        <h1 class="page-title"><i class="fas fa-bullhorn"></i> All Announcements</h1>
        <div class="filters">
            <select class="filter-select" id="categoryFilter" onchange="updateFilters()">
                <option value="">All Categories</option>
                <?php foreach($valid_cats as $c): ?>
                    <option value="<?= $c ?>" <?= $category===$c?'selected':'' ?>><?= getCategoryIcon($c) ?> <?= $c ?></option>
                <?php endforeach; ?>
            </select>
           <!-- <select class="filter-select" id="statusFilter" onchange="updateFilters()">
                <option value="">All Status</option>
                <option value="upcoming" <?= $status==='upcoming'?'selected':'' ?>>🔜 Upcoming</option>
                <option value="ongoing" <?= $status==='ongoing'?'selected':'' ?>>🔴 Live Now</option>
            </select>-->
           
        </div>
    </div>

    <?php
    $stats = ['upcoming'=>0, 'ongoing'=>0, 'past'=>0, 'total'=>$total_announcements];
    foreach ($announcements as $a) if (isset($stats[$a['status_label']])) $stats[$a['status_label']]++;
    ?>
    <div class="stats-grid">
        <div class="stat-card upcoming"><div class="stat-number"><?= $stats['upcoming'] ?></div><div class="stat-label">Upcoming</div></div>
        <div class="stat-card ongoing"><div class="stat-number"><?= $stats['ongoing'] ?></div><div class="stat-label">Live Now</div></div>
        <div class="stat-card"><div class="stat-number"><?= $stats['total'] ?></div><div class="stat-label">Total</div></div>
    </div>

    <?php if (!empty($announcements)): ?>
        <div class="table-wrapper">
            <table>
                <thead><tr><th style="width:40px">#</th><th>Announcement</th><th>Category</th><th>Venue</th><th>Schedule</th><th>Status</th><th style="width:140px;text-align:center">Actions</th></tr></thead>
                <tbody>
                    <?php $counter = $offset + 1; foreach ($announcements as $ann): ?>
                    <tr data-id="<?= $ann['id'] ?>">
                        <td style="text-align:center;font-weight:600;color:var(--text-light)"><?= $counter++ ?></td>
                        <td><strong><?= htmlspecialchars($ann['title']) ?></strong><br><small style="color:var(--text-light)"><?= substr(htmlspecialchars($ann['description'] ?? ''), 0, 60) ?><?= strlen($ann['description'] ?? '') > 60 ? '...' : '' ?></small></td>
                        <td><span class="category-tag"><?= getCategoryIcon($ann['talent_category']) ?> <?= htmlspecialchars($ann['talent_category']) ?></span></td>
                        <td><?= htmlspecialchars($ann['venue']) ?></td>
                        <td><div><i class="far fa-calendar"></i> <?= formatDate($ann['start_datetime']) ?></div><small style="color:var(--text-light)"><?= formatTime($ann['start_datetime']) ?> - <?= formatTime($ann['end_datetime']) ?></small></td>
                        <td><?= getStatusBadge($ann['status_label']) ?></td>
                       <!-- <td style="text-align:center">
                            <button class="action-btn btn-view" onclick="viewDetails(<?= htmlspecialchars(json_encode($ann)) ?>)"><i class="fas fa-eye"></i> View</button>
                           
                        </td>-->
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?><a href="?page=<?= $page-1 ?><?= $search?'&search='.urlencode($search):'' ?><?= $category?'&category='.urlencode($category):'' ?><?= $status?'&status='.urlencode($status):'' ?>" class="page-link">‹ Prev</a><?php else: ?><span class="page-link disabled">‹ Prev</span><?php endif; ?>
            <?php for ($i = max(1, $page-2); $i <= min($total_pages, $page+2); $i++): ?>
                <a href="?page=<?= $i ?><?= $search?'&search='.urlencode($search):'' ?><?= $category?'&category='.urlencode($category):'' ?><?= $status?'&status='.urlencode($status):'' ?>" class="page-link <?= $i===$page?'active':'' ?>"><?= $i ?></a>
            <?php endfor; ?>
            <?php if ($page < $total_pages): ?><a href="?page=<?= $page+1 ?><?= $search?'&search='.urlencode($search):'' ?><?= $category?'&category='.urlencode($category):'' ?><?= $status?'&status='.urlencode($status):'' ?>" class="page-link">Next ›</a><?php else: ?><span class="page-link disabled">Next ›</span><?php endif; ?>
            <span class="page-info">Page <?= $page ?> of <?= $total_pages ?></span>
        </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-inbox"></i>
            <p><strong><?= $total_announcements > 0 ? 'No announcements match your filters' : 'No announcements found in the database' ?></strong></p>
            <p style="margin-top:8px"><?= $total_announcements > 0 ? 'Try adjusting search/category/status.' : '<a href="create_announcement.php" style="color:var(--primary);text-decoration:none">Create your first announcement</a>.' ?></p>
        </div>
    <?php endif; ?>
</div>
<div class="footer">
              <p>&copy; <?php echo date('Y'); ?> - Design and Developed by <a href="../login/developer_info.php">new innovation 02 Tech</a> all rights reserved</p>
            </div>


<!-- 🗑️ Delete Modal -->
<div id="deleteModal" class="modal">
    <div class="modal-content" style="max-width:450px">
        <div class="modal-header"><h3 class="modal-title"><i class="fas fa-exclamation-triangle" style="color:var(--danger)"></i> Confirm Delete</h3><button class="modal-close" onclick="closeDeleteModal()">&times;</button></div>
        <div class="delete-confirm"><p>Are you sure you want to delete <strong id="deleteTitle"></strong>?</p><p style="color:var(--text-light);font-size:0.9rem">This cannot be undone.</p></div>
        <div class="modal-footer delete-actions"><button class="action-btn" style="background:#64748b;color:white" onclick="closeDeleteModal()">Cancel</button><button class="action-btn btn-delete" id="confirmDeleteBtn">Yes, Delete</button></div>
    </div>
</div>

<script>
    // ✅ Sidebar Toggle
    document.addEventListener('DOMContentLoaded', function() {
        const menuToggle = document.getElementById('menuToggle');
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        
        menuToggle?.addEventListener('click', (e) => {
            e.stopPropagation();
            sidebar.classList.add('active');
            overlay.classList.add('active');
            document.body.style.overflow = 'hidden';
        });
        overlay?.addEventListener('click', () => {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
            document.body.style.overflow = '';
        });
        document.addEventListener('keydown', (e) => {
            if(e.key === 'Escape' && sidebar.classList.contains('active')) {
                sidebar.classList.remove('active');
                overlay.classList.remove('active');
                document.body.style.overflow = '';
            }
        });
    });

    function updateFilters() {
        const c = document.getElementById('categoryFilter').value;
        const s = document.getElementById('statusFilter').value;
        const url = new URL(window.location);
        c ? url.searchParams.set('category', c) : url.searchParams.delete('category');
        s ? url.searchParams.set('status', s) : url.searchParams.delete('status');
        url.searchParams.set('page', '1');
        window.location = url;
    }

    function viewDetails(ann) {
        document.getElementById('modalTitle').textContent = ann.title;
        document.getElementById('modalEditBtn').onclick = () => window.location.href = `edit_announcement.php?id=${ann.id}`;
        const icons = <?= json_encode(array_combine($valid_cats, array_map(fn($c)=>getCategoryIcon($c), $valid_cats))) ?>;
        const statusHTML = {upcoming:'<span class="badge badge-upcoming">Upcoming</span>', ongoing:'<span class="badge badge-ongoing">🔴 Live</span>', past:'<span class="badge badge-past">Ended</span>'}[ann.status_label] || '';
        
        document.getElementById('modalBody').innerHTML = `
            <div class="detail-row"><span class="detail-label">Category:</span><span class="detail-value">${icons[ann.talent_category]||'📢'} ${ann.talent_category}</span></div>
            <div class="detail-row"><span class="detail-label">Venue:</span><span class="detail-value">${ann.venue}</span></div>
            <div class="detail-row"><span class="detail-label">Schedule:</span><span class="detail-value"><strong>${formatDate(ann.start_datetime)}</strong> ${formatTime(ann.start_datetime)} - ${formatTime(ann.end_datetime)}<br><small style="color:var(--text-light)">Ends: ${formatDate(ann.end_datetime)}</small></span></div>
            ${ann.description ? `<div class="detail-row"><span class="detail-label">Description:</span><span class="detail-value">${ann.description.replace(/\n/g,'<br>')}</span></div>` : ''}
            ${ann.requirements ? `<div class="detail-row"><span class="detail-label">Requirements:</span><span class="detail-value">${ann.requirements.replace(/\n/g,'<br>')}</span></div>` : ''}
            <div class="detail-row"><span class="detail-label">Created:</span><span class="detail-value">${ann.created_by} • ${formatDate(ann.created_at)}</span></div>
            <div class="detail-row"><span class="detail-label">Status:</span><span class="detail-value">${statusHTML}</span></div>
        `;
        document.getElementById('detailsModal').classList.add('active');
        document.body.style.overflow = 'hidden';
    }
    function closeModal() { document.getElementById('detailsModal').classList.remove('active'); document.body.style.overflow = ''; }
    
    let deleteId = null;
    function confirmDelete(id, title) {
        deleteId = id;
        document.getElementById('deleteTitle').textContent = title;
        document.getElementById('deleteModal').classList.add('active');
        document.body.style.overflow = 'hidden';
    }
    function closeDeleteModal() { document.getElementById('deleteModal').classList.remove('active'); document.body.style.overflow = ''; deleteId = null; }

    document.getElementById('confirmDeleteBtn').addEventListener('click', async () => {
        if (!deleteId) return;
        const btn = document.getElementById('confirmDeleteBtn');
        btn.disabled = true; btn.textContent = 'Deleting...';
        try {
            const fd = new FormData();
            fd.append('csrf_token', '<?= $_SESSION['csrf_token'] ?>');
            fd.append('id', deleteId);
            const res = await fetch('delete_announcement.php', { method: 'POST', body: fd, headers: {'X-Requested-With':'XMLHttpRequest'} });
            const data = await res.json();
            if (data.success) {
                closeDeleteModal();
                const row = document.querySelector(`tr[data-id="${deleteId}"]`);
                if(row) row.remove();
                showToast('Deleted successfully', 'success');
                if(document.querySelectorAll('tbody tr').length === 0) setTimeout(()=>location.reload(), 800);
            } else showToast(data.message || 'Delete failed', 'error');
        } catch(e) { showToast('Network error', 'error'); } 
        finally { btn.disabled = false; btn.textContent = 'Yes, Delete'; }
    });

    function showToast(msg, type) {
        const t = document.createElement('div');
        t.className = `toast ${type}`;
        t.textContent = msg;
        document.body.appendChild(t);
        setTimeout(()=>{ t.style.opacity='0'; setTimeout(()=>t.remove(),300); }, 3000);
    }

    window.onclick = function(e) { if(e.target.classList.contains('modal')) { closeModal(); closeDeleteModal(); } };
    function formatDate(dt){ return new Date(dt).toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'}); }
    function formatTime(dt){ return new Date(dt).toLocaleTimeString('en-US',{hour:'numeric',minute:'2-digit'}); }
</script>
</body>
</html>