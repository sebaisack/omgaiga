<?php
session_start();
include "../component/connect.php";

$messages = [];

// ✅ Only Sport Teacher can access
//if (!isset($_SESSION['sport_teacher_logged_in']) || $_SESSION['sport_teacher_logged_in'] !== true) {
//    header("Location: ../login/unified_login.php?role=sport_teacher");
//    exit;
//}

// 🔐 CSRF Token (for potential future actions)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 🎓 Get teacher's school for scoped announcements (optional)
$teacher_school_id = $_SESSION['sport_teacher_school_id'] ?? null;

/* ===============================
   🔍 FILTERS & PAGINATION
   =============================== */
$search     = trim($_GET['search'] ?? '');
$category   = trim($_GET['category'] ?? '');
$status     = trim($_GET['status'] ?? '');
$page       = max(1, (int)($_GET['page'] ?? 1));
$per_page   = 10;
$offset     = ($page - 1) * $per_page;
$now        = date('Y-m-d H:i:s');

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
// ✅ Status filter uses EXACT boundary logic for accurate time matching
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

// Optional: Filter by teacher's school/region if needed
// if ($teacher_school_id) {
//     $wheres[] = "(region = (SELECT region FROM schools WHERE school_id = ?) OR region IS NULL)";
//     $params[] = $teacher_school_id;
// }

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
        'upcoming' => '<span class="badge badge-upcoming">🔜 Upcoming</span>',
        'ongoing'  => '<span class="badge badge-ongoing">🔴 Live Now</span>',
        'past'     => '<span class="badge badge-past">✅ Ended</span>'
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
    <title>Announcements - Sport Teacher</title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        /* ===== CSS VARIABLES ===== */
        :root {
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --secondary: #0ea5e9;
            --dark: #0f172a;
            --dark-light: #1e293b;
            --light: #f8fafc;
            --gray: #64748b;
            --gray-light: #e2e8f0;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --upcoming: #3b82f6;
            --ongoing: #f59e0b;
            --past: #64748b;
            --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --radius: 12px;
            --radius-lg: 20px;
            --transition: all 0.3s ease;
        }

        /* ===== BASE STYLES ===== */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; line-height: 1.6; color: var(--dark); background: var(--light); min-height: 100vh; }

        /* ===== CONTAINER ===== */
        .container { max-width: 1400px; margin: 0 auto; padding: 2rem; transition: margin-left 0.3s ease; }

        /* ===== PAGE HEADER ===== */
        .page-header { margin-bottom: 2rem; }

        /* ===== PAGE TITLE ===== */
        .title { font-size: 2rem; color: #000; margin: 40px 0 10px; font-weight: 600; letter-spacing: 1px; position: relative; padding-bottom: 12px; transition: margin-left 0.3s ease; }
        .title::after { content: ''; position: absolute; bottom: 0; left: 0; width: 100%; height: 1px; background: #000; border-radius: 2px; }

        /* ===== FILTERS BAR ===== */
        .filters { display: flex; gap: 1rem; margin-bottom: 2rem; flex-wrap: wrap; align-items: center; }
        .filter-select { padding: 10px 35px 10px 15px; border: 2px solid var(--gray-light); border-radius: 10px; font-size: 0.95rem; background: white; appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 12px center; background-size: 16px; cursor: pointer; transition: var(--transition); min-width: 180px; }
        .filter-select:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.15); }
        .search-box { position: relative; flex: 1; min-width: 250px; max-width: 400px; }
        .search-box input { width: 100%; padding: 10px 40px 10px 40px; border: 2px solid var(--gray-light); border-radius: 10px; font-size: 0.95rem; transition: var(--transition); }
        .search-box input:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.15); }
        .search-box i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--gray); pointer-events: none; }

        /* ===== STATS GRID ===== */
        .stats-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; margin-bottom: 2rem; }
        .stat-card { background: white; padding: 1.5rem; border-radius: var(--radius); text-align: center; box-shadow: var(--shadow); }

        .stat-number { font-size: 2rem; font-weight: 700; color: var(--dark); display: block; margin-bottom: 0.25rem; }
        .stat-label { color: var(--gray); font-size: 0.9rem; text-transform: uppercase; letter-spacing: 0.5px; }

        /* ===== TABLE WRAPPER ===== */
        .table-wrapper { background: white; border-radius: var(--radius); box-shadow: var(--shadow); overflow-x: auto; margin-bottom: 2rem; }
        table { width: 100%; border-collapse: collapse; font-size: 0.95rem; min-width: 900px; }
        thead { background: var(--gray-light); border-bottom: 2px solid var(--gray-light); }
        th { padding: 14px 16px; text-align: left; font-weight: 600; color: var(--dark-light); white-space: nowrap; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.5px; }
        td { padding: 14px 16px; border-bottom: 1px solid var(--gray-light); color: var(--dark-light); vertical-align: middle; }
        tbody tr { transition: var(--transition); }
        tbody tr:hover { background: var(--light); }
        tbody tr:nth-child(even) { background: #fcfdfe; }
        tbody tr:nth-child(even):hover { background: var(--gray-light); }

        /* Category Tag */
        .category-tag { display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; background: rgba(79, 70, 229, 0.1); color: var(--primary); border-radius: 20px; font-size: 0.85rem; font-weight: 500; }

        /* Status Badges */
        .badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 0.8rem; font-weight: 600; }
        .badge-upcoming { background: rgba(59, 130, 246, 0.15); color: var(--upcoming); }
        .badge-ongoing { background: rgba(245, 158, 11, 0.15); color: var(--ongoing); }
        .badge-past { background: var(--gray-light); color: var(--gray); }

        /* Action Buttons */
        .action-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 16px; border: none; border-radius: 8px; font-size: 0.9rem; font-weight: 500; cursor: pointer; transition: var(--transition); text-decoration: none; }
        .btn-view { background: var(--primary); color: white; }
        .btn-view:hover { background: var(--primary-dark); transform: translateY(-2px); }

        /* ===== PAGINATION ===== */
        .pagination { display: flex; justify-content: center; align-items: center; gap: 0.5rem; margin: 2rem 0; flex-wrap: wrap; }
        .page-link { display: inline-flex; align-items: center; justify-content: center; min-width: 40px; height: 40px; padding: 0 12px; background: white; border: 2px solid var(--gray-light); border-radius: 8px; color: var(--dark-light); font-weight: 500; text-decoration: none; transition: var(--transition); }
        .page-link:hover:not(.disabled) { border-color: var(--primary); color: var(--primary); background: rgba(79, 70, 229, 0.05); }
        .page-link.active { background: var(--primary); border-color: var(--primary); color: white; }
        .page-link.disabled { color: var(--gray); cursor: not-allowed; background: var(--gray-light); }
        .page-info { color: var(--gray); font-size: 0.9rem; margin-left: 1rem; }

        /* ===== EMPTY STATE ===== */
        .empty-state { text-align: center; padding: 4rem 2rem; background: white; border-radius: var(--radius); box-shadow: var(--shadow); color: var(--gray); }
        .empty-state i { font-size: 3rem; color: var(--gray-light); margin-bottom: 1rem; }
        .empty-state strong { color: var(--dark-light); display: block; margin-bottom: 0.5rem; }

        /* ===== MODAL ===== */
        .modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0, 0, 0, 0.5); z-index: 2000; align-items: center; justify-content: center; padding: 1rem; animation: fadeIn 0.2s ease; }
        .modal.active { display: flex; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        .modal-content { background: white; border-radius: var(--radius-lg); max-width: 600px; width: 100%; max-height: 90vh; overflow-y: auto; box-shadow: var(--shadow-lg); animation: slideUp 0.3s ease; }
        @keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
        .modal-header { display: flex; justify-content: space-between; align-items: center; padding: 1.5rem 2rem; border-bottom: 1px solid var(--gray-light); position: sticky; top: 0; background: white; z-index: 1; }
        .modal-title { font-size: 1.25rem; font-weight: 600; color: var(--dark); margin: 0; }
        .modal-close { background: none; border: none; font-size: 1.5rem; color: var(--gray); cursor: pointer; padding: 4px; border-radius: 50%; transition: var(--transition); line-height: 1; }
        .modal-close:hover { color: var(--danger); background: rgba(239, 68, 68, 0.1); }
        .modal-body { padding: 1.5rem 2rem; }
        .detail-row { display: flex; gap: 1rem; padding: 0.75rem 0; border-bottom: 1px solid var(--gray-light); }
        .detail-row:last-child { border-bottom: none; }
        .detail-label { font-weight: 600; color: var(--dark-light); min-width: 120px; flex-shrink: 0; }
        .detail-value { color: var(--dark); flex: 1; }
        .modal-footer { padding: 1rem 2rem; border-top: 1px solid var(--gray-light); display: flex; justify-content: flex-end; gap: 1rem; background: white; position: sticky; bottom: 0; }

        /* ===== TOAST NOTIFICATIONS ===== */
        .toast { position: fixed; bottom: 2rem; right: 2rem; padding: 14px 20px; background: var(--dark); color: white; border-radius: 10px; font-weight: 500; box-shadow: var(--shadow-lg); z-index: 3000; animation: slideInRight 0.3s ease; max-width: 350px; }
        .toast.success { background: var(--success); }
        .toast.error { background: var(--danger); }
        @keyframes slideInRight { from { opacity: 0; transform: translateX(100px); } to { opacity: 1; transform: translateX(0); } }

        /* ===== SIDEBAR INTEGRATION ===== */
        .sidebar-overlay { display: none; position: fixed; top: 65px; left: 0; right: 0; bottom: 0; background: rgba(0, 0, 0, 0.4); z-index: 999; animation: fadeIn 0.2s ease; }
        body.sidebar-open .sidebar-overlay { display: block; }
        .sidebar { position: fixed; top: 65px; left: -280px; width: 280px; height: calc(100vh - 65px); background: white; box-shadow: 2px 0 10px rgba(0,0,0,0.1); z-index: 1000; transition: left 0.3s ease; overflow-y: auto; padding: 20px 0; }
        .sidebar.active { left: 0; }

        /* ===== DESKTOP: CONTENT SQUEEZES WHEN SIDEBAR OPEN ===== */
        @media (min-width: 993px) {
            body.sidebar-open .container { margin-left: calc(280px + 2rem); }
        }

        /* ✅ NEW: Hide "TALANTA MANAGEMENT SYSTEM" on mobile/tablet */
        @media (max-width: 992px) {
            .navbar h1,
            nav h1,
            .navbar > h1 {
                display: none !important;
                visibility: hidden !important;
                height: 0 !important;
                overflow: hidden !important;
            }
        }

        /* ===== RESPONSIVE DESIGN ===== */
        @media (max-width: 992px) {
            .container { padding: 1.5rem; }
            .filters { flex-direction: column; align-items: stretch; }
            .filter-select, .search-box { min-width: 100%; max-width: 100%; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            table { font-size: 0.9rem; }
            th, td { padding: 12px 10px; }
            .pagination { gap: 0.25rem; }
            .page-link { min-width: 36px; height: 36px; padding: 0 8px; font-size: 0.9rem; }
            .modal-content { margin: 1rem; max-height: calc(100vh - 2rem); }
            .modal-header, .modal-body, .modal-footer { padding: 1.25rem 1.5rem; }
            .detail-row { flex-direction: column; gap: 0.25rem; }
            .detail-label { min-width: auto; }
        }
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: 1fr; }
            .title { font-size: 1.5rem; }
            table { font-size: 0.85rem; }
            .category-tag, .badge { font-size: 0.75rem; padding: 3px 10px; }
            .action-btn { padding: 6px 12px; font-size: 0.85rem; }
        }
        @media (max-width: 480px) {
            .container { padding: 1rem; }
            .title { font-size: 1.3rem; }
            .stat-number { font-size: 1.5rem; }
            table { min-width: 700px; }
            th, td { padding: 10px 8px; font-size: 0.8rem; }
            .modal-content { margin: 0.5rem; border-radius: var(--radius); }
            .toast { bottom: 1rem; right: 1rem; left: 1rem; max-width: none; }
        }

        /* ===== ACCESSIBILITY ===== */
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: 0.01ms !important; transition-duration: 0.01ms !important; } }
        input:focus-visible, select:focus-visible, .action-btn:focus-visible, .page-link:focus-visible, .modal-close:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }

        /* ===== UTILITY CLASSES ===== */
        .text-center { text-align: center; } .mt-2 { margin-top: 2rem; } .mb-2 { margin-bottom: 2rem; } .hidden { display: none; }
    </style>
</head>
<body>
<?php include 'sport_teacher_header.php'; ?>

<div class="container">
    <div class="page-header">
        <h1 class="title">Announcements</h1>
    </div>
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
                <option value="past" <?= $status==='past'?'selected':'' ?>>✅ Ended</option>
            </select>
          <!--  <form method="GET" style="display:flex;gap:8px;">
                <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
                <input type="hidden" name="status" value="<?= htmlspecialchars($status) ?>">
                <div class="search-box"><i class="fas fa-search" style="margin-right:8px;color:#94a3b8"></i><input type="text" name="search" placeholder="Search announcements..." value="<?= htmlspecialchars($search) ?>"></div>
                <button type="submit" class="action-btn btn-view" style="padding:8px 14px">Search</button>
            </form>-->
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
                <thead>
                    <tr>
                        <th style="width:40px">#</th>
                        <th>Announcement</th>
                        <th>Category</th>
                        <th>Venue</th>
                        <th>Schedule</th>
                        <th>Status</th>
                        <th style="width:100px;text-align:center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $counter = $offset + 1; foreach ($announcements as $ann): ?>
                    <tr data-id="<?= $ann['id'] ?>">
                        <td style="text-align:center;font-weight:600;color:#64748b"><?= $counter++ ?></td>
                        <td>
                            <strong><?= htmlspecialchars($ann['title']) ?></strong><br>
                            <small style="color:#64748b"><?= substr(htmlspecialchars($ann['description'] ?? ''), 0, 60) ?><?= strlen($ann['description'] ?? '') > 60 ? '...' : '' ?></small>
                        </td>
                        <td><span class="category-tag"><?= getCategoryIcon($ann['talent_category']) ?> <?= htmlspecialchars($ann['talent_category']) ?></span></td>
                        <td><?= htmlspecialchars($ann['venue']) ?></td>
                        <td>
                            <div><i class="far fa-calendar"></i> <?= formatDate($ann['start_datetime']) ?></div>
                            <small style="color:#64748b"><?= formatTime($ann['start_datetime']) ?> - <?= formatTime($ann['end_datetime']) ?></small>
                        </td>
                        <td><?= getStatusBadge($ann['status_label']) ?></td>
                        <td style="text-align:center">
                            <!-- ✅ Sport teachers can only VIEW details (no edit/delete) -->
                            <button class="action-btn btn-view" onclick="viewDetails(<?= htmlspecialchars(json_encode($ann, JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>)">
                                <i class="fas fa-eye"></i> View
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
                <a href="?page=<?= $page-1 ?><?= $search?'&search='.urlencode($search):'' ?><?= $category?'&category='.urlencode($category):'' ?><?= $status?'&status='.urlencode($status):'' ?>" class="page-link">‹ Prev</a>
            <?php else: ?>
                <span class="page-link disabled">‹ Prev</span>
            <?php endif; ?>
            
            <?php for ($i = max(1, $page-2); $i <= min($total_pages, $page+2); $i++): ?>
                <a href="?page=<?= $i ?><?= $search?'&search='.urlencode($search):'' ?><?= $category?'&category='.urlencode($category):'' ?><?= $status?'&status='.urlencode($status):'' ?>" 
                   class="page-link <?= $i===$page?'active':'' ?>"><?= $i ?></a>
            <?php endfor; ?>
            
            <?php if ($page < $total_pages): ?>
                <a href="?page=<?= $page+1 ?><?= $search?'&search='.urlencode($search):'' ?><?= $category?'&category='.urlencode($category):'' ?><?= $status?'&status='.urlencode($status):'' ?>" class="page-link">Next ›</a>
            <?php else: ?>
                <span class="page-link disabled">Next ›</span>
            <?php endif; ?>
            <span class="page-info">Page <?= $page ?> of <?= $total_pages ?></span>
        </div>
        <?php endif; ?>
        
    <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-inbox"></i>
            <p><strong><?= $total_announcements > 0 ? 'No announcements match your filters' : 'No announcements found' ?></strong></p>
            <p style="margin-top:8px; font-size:0.9rem; color:#64748b">
                <?= $total_announcements > 0 ? 'Try adjusting your search or filters.' : 'Check back later for new announcements from your district.' ?>
            </p>
        </div>
    <?php endif; ?>
</div>

<!-- 🔍 Details Modal (Read-Only) -->
<div id="detailsModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="modalTitle">Announcement Details</h3>
            <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        <div class="modal-body" id="modalBody">
            <!-- Dynamic content loaded via JS -->
        </div>
        <div class="modal-footer">
            <!-- ✅ No Edit button for sport teachers -->
            <button class="action-btn" style="background:#64748b;color:white" onclick="closeModal()">Close</button>
        </div>
    </div>
</div>

<script>
    // Filter helper - updates URL and reloads
    function updateFilters() {
        const c = document.getElementById('categoryFilter').value;
        const s = document.getElementById('statusFilter').value;
        const url = new URL(window.location);
        c ? url.searchParams.set('category', c) : url.searchParams.delete('category');
        s ? url.searchParams.set('status', s) : url.searchParams.delete('status');
        url.searchParams.set('page', '1'); // Reset to first page
        window.location = url;
    }

    // View Details Modal - populate with announcement data
    function viewDetails(ann) {
        document.getElementById('modalTitle').textContent = ann.title;
        
        const icons = <?= json_encode(array_combine($valid_cats, array_map(fn($c)=>getCategoryIcon($c), $valid_cats)), JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const statusHTML = {
            upcoming:'<span class="badge badge-upcoming">🔜 Upcoming</span>', 
            ongoing:'<span class="badge badge-ongoing">🔴 Live Now</span>', 
            past:'<span class="badge badge-past">✅ Ended</span>'
        }[ann.status_label] || '';
        
        document.getElementById('modalBody').innerHTML = `
            <div class="detail-row"><span class="detail-label">Category:</span><span class="detail-value">${icons[ann.talent_category]||'📢'} ${ann.talent_category}</span></div>
            <div class="detail-row"><span class="detail-label">Venue:</span><span class="detail-value">${ann.venue}</span></div>
            <div class="detail-row"><span class="detail-label">Schedule:</span><span class="detail-value">
                <strong>${formatDate(ann.start_datetime)}</strong> ${formatTime(ann.start_datetime)} - ${formatTime(ann.end_datetime)}<br>
                <small style="color:#64748b">Ends: ${formatDate(ann.end_datetime)}</small>
            </span></div>
            ${ann.description ? `<div class="detail-row"><span class="detail-label">Description:</span><span class="detail-value">${ann.description.replace(/\n/g,'<br>')}</span></div>` : ''}
            ${ann.requirements ? `<div class="detail-row"><span class="detail-label">Requirements:</span><span class="detail-value">${ann.requirements.replace(/\n/g,'<br>')}</span></div>` : ''}
            <div class="detail-row"><span class="detail-label">Posted by:</span><span class="detail-value">${ann.created_by} • ${formatDate(ann.created_at)}</span></div>
            <div class="detail-row"><span class="detail-label">Status:</span><span class="detail-value">${statusHTML}</span></div>
        `;
        document.getElementById('detailsModal').classList.add('active');
        document.body.style.overflow = 'hidden';
    }

    function closeModal() { 
        document.getElementById('detailsModal').classList.remove('active'); 
        document.body.style.overflow = ''; 
    }

    // Toast notifications for user feedback
    function showToast(msg, type) {
        const t = document.createElement('div');
        t.className = `toast ${type}`;
        t.textContent = msg;
        document.body.appendChild(t);
        setTimeout(()=>{ 
            t.style.opacity='0'; 
            setTimeout(()=>t.remove(),300); 
        }, 3000);
    }

    // Close modal when clicking outside
    window.onclick = function(e) { 
        if(e.target.classList.contains('modal')) { 
            closeModal(); 
        } 
    };
    
    // Helper formatters for JS (mirror PHP functions)
    function formatDate(dt){ 
        return new Date(dt).toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'}); 
    }
    function formatTime(dt){ 
        return new Date(dt).toLocaleTimeString('en-US',{hour:'numeric',minute:'2-digit'}); 
    }
    
    // ✅ FIXED: Menu toggle - matches sport_teacher_header.php IDs
    document.addEventListener('DOMContentLoaded', function() {
        const menuToggle = document.getElementById('menuToggle'); // ✅ Changed from "menu-btn" to "menuToggle"
        const sidebar = document.getElementById('sidebar');
        const sidebarOverlay = document.querySelector('.sidebar-overlay');
        
        // Toggle sidebar + add body class for content shift
        function toggleSidebar() {
            sidebar?.classList.toggle('active');
            document.body.classList.toggle('sidebar-open');
            
            // Accessibility
            if (menuToggle) {
                const isExpanded = sidebar?.classList.contains('active');
                menuToggle.setAttribute('aria-expanded', isExpanded ? 'true' : 'false');
            }
        }

        // Menu button click
        if (menuToggle) {
            menuToggle.addEventListener('click', function(e) {
                e.stopPropagation();
                toggleSidebar();
            });
        }

        // Close sidebar on Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && sidebar?.classList.contains('active')) {
                sidebar.classList.remove('active');
                document.body.classList.remove('sidebar-open');
            }
        });

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(e) {
            if (window.innerWidth <= 992 && 
                sidebar?.classList.contains('active') &&
                !sidebar.contains(e.target) && 
                !menuToggle?.contains(e.target)) {
                sidebar.classList.remove('active');
                document.body.classList.remove('sidebar-open');
            }
        });

        // Prevent sidebar clicks from closing it
        sidebar?.addEventListener('click', function(e) {
            e.stopPropagation();
        });
    });
</script>
</body>
</html>