<?php
session_start();
include "../component/connect.php";

// 🔐 Enforce PDO Exception Mode (prevents silent failures)
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ✅ Only District Manager can access
//if (!isset($_SESSION['district_manager_logged_in']) || $_SESSION['district_manager_logged_in'] !== true) {
 //   header("Location: ../login/unified_login.php?role=district_manager");
 //   exit;
//}

// 🔐 CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ===============================
   🗑️ AUTO-DELETE "ENDED" ANNOUNCEMENTS
   =============================== */
$now = date('Y-m-d H:i:s');
// Automatically delete announcements that have ended (status = "past"/"Ended")
$delete_stmt = $pdo->prepare("DELETE FROM announcements WHERE end_datetime < ?");
$delete_stmt->execute([$now]);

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

// 🔍 Optional filters only
if ($search !== '') {
    $sp = "%$search%";
    $wheres[] = "(title LIKE ? OR venue LIKE ? OR description LIKE ?)";
    $params[] = $sp; $params[] = $sp; $params[] = $sp;
}
if ($category !== '') {
    $wheres[] = "talent_category = ?";
    $params[] = $category;
}
// ✅ Status filter uses exact boundary logic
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
   📋 FETCH ANNOUNCEMENTS (FIXED STATUS LOGIC)
   =============================== */
// ✅ CASE statement requires EXACTLY 3 placeholders for accurate boundary checking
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
    
    // ✅ Optional: Sync stored status with real-time calculation on page load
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
    <title>View Announcements - District Manager</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        /* ===== CSS VARIABLES (Match header.php for consistency) ===== */
        :root {
            --primary: #3498db;
            --primary-dark: #2980b9;
            --success: #166534;
            --warning: #92400e;
            --info: #1e40af;
            --purple: #7e22ce;
            --danger: #ef4444;
            --text-dark: #1e293b;
            --text-medium: #334155;
            --text-light: #64748b;
            --bg-light: #f8fafc;
            --bg-white: #ffffff;
            --border: #e2e8f0;
            --shadow: 0 3px 8px rgba(0,0,0,0.1);
            --shadow-hover: 0 8px 25px rgba(0,0,0,0.15);
            --radius: 12px;
            --transition: all 0.3s ease;
            --navbar-height: 76px;
            --sidebar-width: 280px;
        }

        /* ===== BASE RESET ===== */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--bg-light);
            color: var(--text-dark);
            line-height: 1.6;
            min-height: 100vh;
        }

        /* ===== CONTENT WRAPPER ===== */
        .container {
            padding: 20px;
            transition: margin-left 0.3s ease;
            max-width: 1400px;
            margin: 0 auto;
        }
        
        @media (min-width: 993px) {
            body.sidebar-active .container {
                margin-left: var(--sidebar-width);
            }
        }
        
        @media (max-width: 992px) {
            .container { margin-left: 0 !important; }
        }

        /* ===== PAGE HEADER ===== */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin: calc(var(--navbar-height) + 10px) 0 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }
        .page-title {
            font-size: 1.8rem;
            font-weight: 600;
            color: var(--text-dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .page-title i { color: var(--primary); }

        /* ===== FILTERS ===== */
        .filters {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .filter-select {
            padding: 10px 14px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--bg-white);
            color: var(--text-dark);
            font-size: 0.9rem;
            cursor: pointer;
            transition: var(--transition);
            min-width: 150px;
        }
        .filter-select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.15);
        }
        .search-box {
            display: flex;
            align-items: center;
            background: var(--bg-white);
            border: 2px solid var(--border);
            border-radius: 10px;
            padding: 8px 16px;
            transition: var(--transition);
            min-width: 200px;
        }
        .search-box:focus-within {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.15);
        }
        .search-box input {
            border: none;
            outline: none;
            background: transparent;
            font-size: 0.95rem;
            width: 100%;
            color: var(--text-dark);
            padding: 4px 0;
        }
        .search-box input::placeholder { color: var(--text-light); }

        /* ===== STATS GRID ===== */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
            margin: 1.5rem 0 2rem;
        }
        .stat-card {
            background: var(--bg-white);
            padding: 20px;
            border-radius: var(--radius);
            text-align: center;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            transition: var(--transition);
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-hover);
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 4px;
            color: var(--text-dark);
        }
        .stat-label {
            font-size: 0.9rem;
            color: var(--text-light);
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* ===== TABLE STYLING ===== */
        .table-wrapper {
            background: var(--bg-white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            border: 1px solid var(--border);
            margin-bottom: 20px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.95rem;
        }
        thead {
            background: linear-gradient(135deg, #f1f5f9, #e2e8f0);
            position: sticky;
            top: 0;
            z-index: 10;
        }
        th {
            padding: 16px 12px;
            text-align: left;
            font-weight: 600;
            color: var(--text-medium);
            border-bottom: 2px solid var(--border);
            text-transform: uppercase;
            font-size: 0.8rem;
            letter-spacing: 0.5px;
        }
        td {
            padding: 14px 12px;
            border-bottom: 1px solid var(--border);
            color: var(--text-medium);
            vertical-align: middle;
        }
        tbody tr {
            transition: var(--transition);
        }
        tbody tr:hover {
            background: #f8fafc;
            transform: translateX(4px);
        }
        tbody tr:last-child td { border-bottom: none; }

        /* ===== BADGES & TAGS ===== */
        .badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .badge-upcoming {
            background: #dbeafe;
            color: var(--info);
            border: 1px solid #93c5fd;
        }
        .badge-ongoing {
            background: #fef2f2;
            color: var(--danger);
            border: 1px solid #fca5a5;
        }
        .badge-past {
            background: #f1f5f9;
            color: var(--text-light);
            border: 1px solid #cbd5e1;
        }
        .category-tag {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            background: var(--bg-light);
            border-radius: 6px;
            font-size: 0.85rem;
            color: var(--text-medium);
            font-weight: 500;
        }

        /* ===== ACTION BUTTONS ===== */
        .action-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            padding: 7px 14px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 500;
            text-decoration: none;
            border: none;
            cursor: pointer;
            transition: var(--transition);
            margin: 2px;
        }
        .btn-view {
            background: var(--primary);
            color: white;
        }
        .btn-view:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(52, 152, 219, 0.4);
        }
        .btn-edit {
            background: #f59e0b;
            color: white;
        }
        .btn-edit:hover {
            background: #d97706;
            transform: translateY(-2px);
        }
        .btn-delete {
            background: var(--danger);
            color: white;
        }
        .btn-delete:hover {
            background: #dc2626;
            transform: translateY(-2px);
        }

        /* ===== PAGINATION ===== */
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            padding: 20px 0;
            flex-wrap: wrap;
        }
        .page-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 36px;
            height: 36px;
            padding: 0 12px;
            background: var(--bg-white);
            color: var(--text-medium);
            text-decoration: none;
            border-radius: 8px;
            font-weight: 500;
            border: 1px solid var(--border);
            transition: var(--transition);
            cursor: pointer;
        }
        .page-link:hover:not(.disabled):not(.active) {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
            transform: translateY(-2px);
        }
        .page-link.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
            font-weight: 600;
        }
        .page-link.disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        .page-info {
            padding: 0 12px;
            color: var(--text-light);
            font-weight: 500;
            font-size: 0.9rem;
        }

        /* ===== EMPTY STATE ===== */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-light);
            background: var(--bg-white);
            border-radius: var(--radius);
            border: 1px dashed var(--border);
        }
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.6;
        }
        .empty-state strong {
            display: block;
            margin: 10px 0 8px;
            color: var(--text-medium);
            font-size: 1.1rem;
        }
        .empty-state a { color: var(--primary); text-decoration: none; font-weight: 500; }
        .empty-state a:hover { text-decoration: underline; }

        /* ===== MODAL STYLES ===== */
        .modal {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.2s ease;
            backdrop-filter: blur(4px);
        }
        .modal.active { display: flex; }
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        .modal-content {
            background: var(--bg-white);
            border-radius: 16px;
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideUp 0.3s ease;
            border: 1px solid var(--border);
        }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 24px;
            border-bottom: 1px solid var(--border);
            position: sticky;
            top: 0;
            background: var(--bg-white);
            z-index: 1;
            border-radius: 16px 16px 0 0;
        }
        .modal-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--text-dark);
            margin: 0;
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
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .modal-close:hover {
            color: var(--danger);
            background: #fee2e2;
        }
        .modal-body {
            padding: 20px 24px;
            color: var(--text-medium);
            font-size: 0.95rem;
            line-height: 1.6;
        }
        .modal-footer {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            padding: 16px 24px 24px;
            border-top: 1px solid var(--border);
            position: sticky;
            bottom: 0;
            background: var(--bg-white);
            border-radius: 0 0 16px 16px;
        }
        .detail-row {
            display: flex;
            gap: 12px;
            padding: 10px 0;
            border-bottom: 1px dashed var(--border);
        }
        .detail-row:last-child { border-bottom: none; }
        .detail-label {
            font-weight: 600;
            color: var(--text-dark);
            min-width: 100px;
            flex-shrink: 0;
        }
        .detail-value {
            flex: 1;
            word-break: break-word;
        }

        /* ===== TOAST NOTIFICATIONS ===== */
        .toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            padding: 14px 20px;
            border-radius: 10px;
            color: white;
            font-weight: 500;
            font-size: 0.95rem;
            box-shadow: 0 8px 25px rgba(0,0,0,0.2);
            z-index: 10000;
            animation: slideIn 0.3s ease, fadeOut 0.3s ease 2.7s;
            max-width: 300px;
        }
        .toast.success { background: var(--success); }
        .toast.error { background: var(--danger); }
        @keyframes slideIn {
            from { transform: translateX(100px); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        @keyframes fadeOut {
            from { opacity: 1; }
            to { opacity: 0; }
        }

        /* ===== DELETE MODAL ===== */
        .delete-confirm {
            padding: 20px 24px;
            text-align: center;
        }
        .delete-confirm p { margin: 8px 0; }
        .delete-actions {
            display: flex;
            gap: 10px;
            justify-content: center;
            padding: 16px 24px 24px;
        }

        /* ===== RESPONSIVE DESIGN ===== */
        @media (max-width: 1024px) {
            .page-header { flex-direction: column; align-items: flex-start; }
            .filters { width: 100%; justify-content: flex-start; }
            .search-box { min-width: auto; flex: 1; }
            .stats-grid { grid-template-columns: repeat(3, 1fr); }
        }
        @media (max-width: 768px) {
            .container { padding: 15px; }
            .page-title { font-size: 1.5rem; }
            .stats-grid { grid-template-columns: 1fr 1fr; }
            .stat-card { padding: 16px; }
            .stat-number { font-size: 1.6rem; }
            th, td { padding: 12px 8px; font-size: 0.9rem; }
            th:nth-child(4), td:nth-child(4),
            th:nth-child(5), td:nth-child(5) { display: none; }
            .modal-content { width: 95%; max-height: 85vh; }
            .modal-footer { flex-direction: column; }
            .action-btn { width: 100%; justify-content: center; }
        }
        @media (max-width: 480px) {
            .stats-grid { grid-template-columns: 1fr; }
            .filters { flex-direction: column; align-items: stretch; }
            .filter-select, .search-box { width: 100%; }
            th:nth-child(3), td:nth-child(3) { display: none; }
            .page-link { min-width: 32px; height: 32px; padding: 0 8px; font-size: 0.85rem; }
        }

        /* ===== SCROLLBAR ===== */
        .modal-content::-webkit-scrollbar,
        .table-wrapper::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb {
            background: var(--border);
            border-radius: 3px;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: var(--text-light);
        }
    </style>
</head>
<body>

<?php include 'district_manager_header.php'; ?>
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
            <select class="filter-select" id="statusFilter" onchange="updateFilters()">
                <option value="">All Status</option>
                <option value="upcoming" <?= $status==='upcoming'?'selected':'' ?>>🔜 Upcoming</option>
                <option value="ongoing" <?= $status==='ongoing'?'selected':'' ?>>🔴 Live Now</option>
                
            </select>
            <!--<form method="GET" style="display:flex;gap:8px;">
                <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
                <input type="hidden" name="status" value="<?= htmlspecialchars($status) ?>">
                <div class="search-box"><i class="fas fa-search" style="margin-right:8px;color:var(--text-light)"></i><input type="text" name="search" placeholder="Search..." value="<?= htmlspecialchars($search) ?>"></div>
            
            </form>-->
            <a href="create_announcement.php" class="action-btn btn-view" style="margin-left: auto;"><i class="fas fa-plus"></i> Create Announcement</a>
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
                        <td style="text-align:center">
                          <!--<button class="action-btn btn-view" onclick="viewDetails(<?= htmlspecialchars(json_encode($ann)) ?>)"><i class="fas fa-eye"></i></button>-->
                            <a href="edit_announcement.php?id=<?= $ann['id'] ?>" class="action-btn btn-edit"><i class="fas fa-edit"></i></a>
                            
                        </td>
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

<!-- 🔍 Details Modal -->
<div id="detailsModal" class="modal">
    <div class="modal-content">
        <div class="modal-header"><h3 class="modal-title" id="modalTitle">Details</h3><button class="modal-close" onclick="closeModal()">&times;</button></div>
        <div class="modal-body" id="modalBody"></div>
       <button class="action-btn" style="background:#64748b;color:white" onclick="closeModal()">Close</button></div>
    </div>
</div>

<!-- 🗑️ Delete Modal -
<div id="deleteModal" class="modal">
    <div class="modal-content" style="max-width:450px">
        <div class="modal-header"><h3 class="modal-title"><i class="fas fa-exclamation-triangle" style="color:var(--danger)"></i> Confirm Delete</h3><button class="modal-close" onclick="closeDeleteModal()">&times;</button></div>
        <div class="delete-confirm"><p>Are you sure you want to delete <strong id="deleteTitle"></strong>?</p><p style="color:var(--text-light);font-size:0.9rem">This cannot be undone.</p></div>
        <div class="modal-footer delete-actions"><button class="action-btn" style="background:#64748b;color:white" onclick="closeDeleteModal()">Cancel</button><button class="action-btn btn-delete" id="confirmDeleteBtn">Yes, Delete</button></div>
    </div>
</div>-->

<script>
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