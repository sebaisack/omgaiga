<?php
session_start();
include "../component/connect.php";

// Session check for ward manager role
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'ward_manager') {
    header("Location: /talent_in_school/login/unified_login.php?role=ward_manager");
    exit;
}

// Get user session data
$wm_region   = $_SESSION['region'] ?? '';
$wm_district = $_SESSION['district'] ?? '';
$wm_ward     = $_SESSION['ward'] ?? '';
$wm_name     = $_SESSION['user_name'] ?? 'Ward Manager';

/* ===============================
   📊 FETCH DASHBOARD STATISTICS
   =============================== */
try {
    // Pending results count (filtered by ward)
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM results r 
        JOIN students s ON r.student_id = s.id 
        JOIN schools sch ON s.school_id = sch.school_id 
        WHERE r.status = 'Pending' 
        AND sch.region = ? AND sch.district = ? AND sch.ward = ?");
    $stmt->execute([$wm_region, $wm_district, $wm_ward]); 
    $pending_count = $stmt->fetchColumn();

    // Promoted results count
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM results r 
        JOIN students s ON r.student_id = s.id 
        JOIN schools sch ON s.school_id = sch.school_id 
        WHERE r.status = 'Promoted' 
        AND sch.region = ? AND sch.district = ? AND sch.ward = ?");
    $stmt->execute([$wm_region, $wm_district, $wm_ward]); 
    $promoted_count = $stmt->fetchColumn();

    // Teachers count in ward schools
    $stmt = $pdo->prepare("SELECT COUNT(DISTINCT st.teacher_id) FROM sport_teachers st 
        JOIN schools sch ON st.school_id = sch.school_id 
        WHERE sch.region = ? AND sch.district = ? AND sch.ward = ?");
    $stmt->execute([$wm_region, $wm_district, $wm_ward]); 
    $teachers_count = $stmt->fetchColumn();

    // Clubs count in ward schools
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM clubs c 
        JOIN schools sch ON c.school_id = sch.school_id 
        WHERE sch.region = ? AND sch.district = ? AND sch.ward = ?");
    $stmt->execute([$wm_region, $wm_district, $wm_ward]); 
    $clubs_count = $stmt->fetchColumn();
} catch (PDOException $e) {
    error_log("Stats error: " . $e->getMessage());
    $pending_count = $promoted_count = $teachers_count = $clubs_count = 0;
}

/* ===============================
   🔄 AJAX SEARCH HANDLER (BEFORE HTML OUTPUT)
   =============================== */
if (isset($_GET['ajax_search'])) {
    header('Content-Type: application/json');
    
    $ajax_search = trim($_GET['ajax_search'] ?? '');
    $ajax_page = max(1, (int)($_GET['ajax_page'] ?? 1));
    $per_page = 10;
    $ajax_offset = ($ajax_page - 1) * $per_page;
    
    // Filter by region, district, AND ward
    $ajax_where = "WHERE s.region = ? AND s.district = ? AND s.ward = ?";
    $ajax_params = [$wm_region, $wm_district, $wm_ward];
    
    if (!empty($ajax_search)) {
        $ajax_where .= " AND (s.school_name LIKE ? OR CAST(s.school_id AS CHAR) LIKE ? OR s.address LIKE ?)";
        $asp = "%$ajax_search%";
        $ajax_params[] = $asp; 
        $ajax_params[] = $asp; 
        $ajax_params[] = $asp;
    }
    
    // Count total matching schools
    $ajax_count_stmt = $pdo->prepare("SELECT COUNT(*) FROM schools s $ajax_where");
    $ajax_count_stmt->execute($ajax_params);
    $ajax_total = $ajax_count_stmt->fetchColumn();
    $ajax_total_pages = ceil($ajax_total / $per_page);
    
    // Fetch matching schools with pending count
    $ajax_query = "SELECT s.school_id, s.school_name, s.address, s.phone,
                   (SELECT COUNT(*) FROM results r JOIN students st ON r.student_id = st.id 
                    WHERE st.school_id = s.school_id AND r.status = 'Pending') as pending_count
                   FROM schools s
                   $ajax_where
                   ORDER BY s.school_name ASC
                   LIMIT $per_page OFFSET $ajax_offset";
    
    $ajax_stmt = $pdo->prepare($ajax_query);
    $ajax_stmt->execute($ajax_params);
    $ajax_results = $ajax_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Build HTML rows
    if (!empty($ajax_results)) {
        $rows_html = '';
        $counter = $ajax_offset + 1;
        foreach ($ajax_results as $row) {
            $pending_badge = $row['pending_count'] > 0 
                ? '<span class="badge-pending">'.$row['pending_count'].'</span>' 
                : '<span style="color:var(--text-light);">0</span>';
            $rows_html .= '<tr>
                <td style="text-align:center;font-weight:600;">'.$counter++.'</td>
                <td><strong>'.htmlspecialchars($row['school_name']).'</strong></td>
                <td>'.htmlspecialchars($row['address']).'</td>
                <td>'.htmlspecialchars($row['phone'] ?: '—').'</td>
                <td style="text-align:center;">'.$pending_badge.'</td>
                <td style="text-align:center;"><a href="view_school_results.php?school_id='.htmlspecialchars($row['school_id']).'" class="btn-view">View</a></td>
            </tr>';
        }
        $not_found = false;
    } else {
        if (!empty($ajax_search)) {
            $rows_html = '<tr><td colspan="6" class="empty-state"><i class="fas fa-exclamation-circle" style="color:#ef4444;"></i><br><br><strong style="color:#ef4444;">❌ School not found</strong><br>No school in <strong>'.htmlspecialchars($wm_ward).'</strong> matches "<strong>'.htmlspecialchars($ajax_search).'</strong>"</td></tr>';
            $not_found = true;
        } else {
            $rows_html = '<tr><td colspan="6" class="empty-state"><i class="fas fa-school"></i><br><br><strong>No schools in '.htmlspecialchars($wm_ward).'</strong><br>Schools in your ward will appear here once added.</td></tr>';
            $not_found = true;
        }
    }
    
    // Build pagination HTML
    $pagination_html = '';
    if ($ajax_total_pages > 1 && !empty($ajax_results)) {
        $prev_disabled = $ajax_page <= 1 ? 'disabled' : '';
        $next_disabled = $ajax_page >= $ajax_total_pages ? 'disabled' : '';
        $pagination_html = '<div class="pagination">
            <a href="#" class="page-link '.($prev_disabled ? 'disabled' : '').'" data-page="'.($ajax_page-1).'">‹ Prev</a>
            <span class="page-info">Page '.$ajax_page.' of '.$ajax_total_pages.'</span>
            <a href="#" class="page-link '.($next_disabled ? 'disabled' : '').'" data-page="'.($ajax_page+1).'">Next ›</a>
        </div>';
    }
    
    echo json_encode([
        'success' => true,
        'rows' => $rows_html,
        'pagination' => $pagination_html,
        'total' => $ajax_total,
        'page' => $ajax_page,
        'total_pages' => $ajax_total_pages,
        'not_found' => $not_found && empty($ajax_results)
    ]);
    exit;
}

/* ===============================
   🏫 SCHOOLS LIST (Initial Page Load)
   =============================== */
$search_school = trim($_GET['search_school'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;
$offset = ($page - 1) * $per_page;

// Filter by region, district, AND ward
$base_where = "WHERE s.region = ? AND s.district = ? AND s.ward = ?";
$params = [$wm_region, $wm_district, $wm_ward];

if (!empty($search_school)) {
    $base_where .= " AND (s.school_name LIKE ? OR CAST(s.school_id AS CHAR) LIKE ? OR s.address LIKE ?)";
    $sp = "%$search_school%";
    $params[] = $sp; $params[] = $sp; $params[] = $sp;
}

// Count total schools
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM schools s $base_where");
$count_stmt->execute($params);
$total_schools = $count_stmt->fetchColumn();
$total_pages = ceil($total_schools / $per_page);

// Fetch schools with LIMIT/OFFSET
$per_page = (int)$per_page;
$offset   = (int)$offset;
$main_query = "SELECT s.school_id, s.school_name, s.address, s.phone,
               (SELECT COUNT(*) FROM results r JOIN students st ON r.student_id = st.id 
                WHERE st.school_id = s.school_id AND r.status = 'Pending') as pending_count
               FROM schools s
               $base_where
               ORDER BY s.school_name ASC
               LIMIT $per_page OFFSET $offset";

$stmt = $pdo->prepare($main_query);
$stmt->execute($params);
$schools = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Ward Manager</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        /* ===== CSS VARIABLES ===== */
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

        /* ===== TITLE ===== */
        .title {
            font-size: 2rem;
            color: var(--text-dark);
            margin: calc(var(--navbar-height) + 10px) 0 25px;
            font-weight: 600;
            letter-spacing: 0.5px;
            position: relative;
            padding-bottom: 12px;
        }
        .title::after {
            content: '';
            position: absolute;
            bottom: 0; left: 0;
            width: 100%; height: 2px;
            background: linear-gradient(90deg, var(--primary), transparent);
            border-radius: 2px;
        }
        .ward-badge {
            display: inline-block;
            background: var(--primary);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
            margin-left: 10px;
            vertical-align: middle;
        }

        /* ===== STATS ROW ===== */
        .stats-row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
            margin: 1.5rem 0 2rem;
        }
        .stat-item {
            background: var(--bg-white);
            padding: 22px 20px;
            border-radius: var(--radius);
            text-align: center;
            box-shadow: var(--shadow);
            transition: var(--transition);
            border: 1px solid var(--border);
        }
        .stat-item:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-hover);
        }
        .stat-value {
            font-size: 2.2rem;
            font-weight: 700;
            margin-bottom: 6px;
            line-height: 1.2;
        }
        .stat-label {
            font-size: 0.95rem;
            color: var(--text-light);
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* ===== SECTION HEADER ===== */
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin: 2rem 0 1.5rem;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }
        .section-title {
            font-size: 1.4rem;
            font-weight: 600;
            color: var(--text-dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .section-title i { color: var(--primary); }

        /* ===== SEARCH BOX ===== */
        .search-box {
            display: flex;
            align-items: center;
            background: var(--bg-white);
            border: 2px solid var(--border);
            border-radius: 10px;
            padding: 8px 16px;
            transition: var(--transition);
            min-width: 280px;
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
        .search-loading {
            display: none;
            color: var(--primary);
            animation: spin 1s linear infinite;
            margin-left: 8px;
        }
        @keyframes spin { 100% { transform: rotate(360deg); } }

        /* ===== TABLE ===== */
        .table-wrapper {
            background: var(--bg-white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            border: 1px solid var(--border);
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
        }
        tbody tr {
            transition: var(--transition);
        }
        tbody tr:hover {
            background: #f8fafc;
            transform: translateX(4px);
        }
        tbody tr:last-child td { border-bottom: none; }

        /* ===== BADGE & BUTTONS ===== */
        .badge-pending {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 28px;
            height: 28px;
            padding: 0 8px;
            background: #fef3c7;
            color: var(--warning);
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.85rem;
            border: 1px solid #fcd34d;
        }
        .btn-view {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 8px 18px;
            background: var(--primary);
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 500;
            transition: var(--transition);
            border: none;
            cursor: pointer;
        }
        .btn-view:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(52, 152, 219, 0.4);
        }

        /* ===== EMPTY STATE ===== */
        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: var(--text-light);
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

        /* ===== PAGINATION ===== */
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            padding: 20px 0;
            flex-wrap: wrap;
        }
        .page-link {
            display: inline-flex;
            align-items: center;
            padding: 10px 18px;
            background: var(--bg-white);
            color: var(--text-medium);
            text-decoration: none;
            border-radius: 8px;
            font-weight: 500;
            border: 1px solid var(--border);
            transition: var(--transition);
            cursor: pointer;
        }
        .page-link:hover:not(.disabled) {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
            transform: translateY(-2px);
        }
        .page-link.disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        .page-info {
            padding: 10px 16px;
            color: var(--text-light);
            font-weight: 500;
            background: var(--bg-white);
            border-radius: 8px;
            border: 1px solid var(--border);
        }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 1024px) {
            .stats-row { grid-template-columns: repeat(2, 1fr); }
            .section-header { flex-direction: column; align-items: flex-start; }
            .search-box { width: 100%; min-width: auto; }
        }
        @media (max-width: 768px) {
            .container { padding: 15px; }
            .title { font-size: 1.6rem; margin: 30px 0 20px; }
            .stats-row { grid-template-columns: 1fr 1fr; gap: 1rem; }
            .stat-item { padding: 18px 15px; }
            .stat-value { font-size: 1.8rem; }
            .stat-label { font-size: 0.85rem; }
            th, td { padding: 12px 8px; font-size: 0.9rem; }
            th:nth-child(3), td:nth-child(3) { display: none; }
        }
        @media (max-width: 480px) {
            .stats-row { grid-template-columns: 1fr; }
            .section-title { font-size: 1.2rem; }
            .search-box { padding: 6px 12px; }
            .search-box input { font-size: 0.9rem; }
            th:nth-child(4), td:nth-child(4) { display: none; }
            .btn-view { padding: 7px 14px; font-size: 0.85rem; }
            .pagination { gap: 6px; }
            .page-link, .page-info { padding: 8px 14px; font-size: 0.85rem; }
        }

        /* ===== UTILITIES ===== */
        .text-center { text-align: center; }
        .fw-600 { font-weight: 600; }
        .d-flex { display: flex; }
        .gap-2 { gap: 8px; }
        .align-center { align-items: center; }
    </style>
</head>
<body>
<?php include 'ward_manager_header.php'; ?>

<div class="container">
    <h1 class="title">
        Dashboard 
        <span class="ward-badge">ward of <?= htmlspecialchars($wm_ward) ?></span>
    </h1>

    <!-- STATS ROW -->
    <div class="stats-row">
        <div class="stat-item">
            <div class="stat-value" style="color:var(--success);"><?= number_format($promoted_count) ?></div>
            <div class="stat-label">Promoted</div>
        </div>
        <div class="stat-item">
            <div class="stat-value" style="color:var(--warning);"><?= number_format($pending_count) ?></div>
            <div class="stat-label">Pending</div>
        </div>
       <!-- <div class="stat-item">
            <div class="stat-value" style="color:var(--info);"><?= number_format($teachers_count) ?></div>
            <div class="stat-label">Teachers</div>
        </div>
        <div class="stat-item">
            <div class="stat-value" style="color:var(--purple);"><?= number_format($clubs_count) ?></div>
            <div class="stat-label">Clubs</div>
        </div>-->
    </div>

    <div class="section-header">
        <h3 class="section-title"><i class="fas fa-school"></i> Schools in <?= htmlspecialchars($wm_ward) ?></h3>
        <form method="GET" id="search-form" style="display:flex;gap:8px;flex-wrap:wrap;">
            <div class="search-box">
                <i class="fas fa-search" style="margin-right:8px;color:var(--text-light);"></i>
                <input type="text" id="search-input" name="search_school" placeholder="Type school name or ID..." value="<?= htmlspecialchars($search_school) ?>" autocomplete="off">
                <i class="fas fa-spinner search-loading" id="search-loading"></i>
            </div>
            <button type="submit" class="btn-view" style="padding:8px 14px;display:none;">Search</button>
        </form>
    </div>

    <!-- TABLE CONTAINER -->
    <div id="table-container">
        <?php if(!empty($schools) || !empty($search_school)): ?>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width:50px;text-align:center;">#</th>
                            <th>School Name</th>
                            <th>Address</th>
                            <th>Phone</th>
                            <th style="width:100px;text-align:center;">Pending</th>
                            <th style="width:85px;text-align:center;">Action</th>
                        </tr>
                    </thead>
                    <tbody id="table-body">
                        <?php if(!empty($schools)): 
                            $counter = $offset + 1; 
                            foreach($schools as $school): 
                        ?>
                            <tr>
                                <td style="text-align:center;font-weight:600;"><?= $counter++ ?></td>
                                <td><strong><?= htmlspecialchars($school['school_name']) ?></strong></td>
                                <td><?= htmlspecialchars($school['address']) ?></td>
                                <td><?= htmlspecialchars($school['phone'] ?: '—') ?></td>
                                <td style="text-align:center;">
                                    <?php if($school['pending_count'] > 0): ?>
                                        <span class="badge-pending"><?= $school['pending_count'] ?></span>
                                    <?php else: ?>
                                        <span style="color:var(--text-light);">0</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:center;">
                                    <a href="view_school_results.php?school_id=<?= htmlspecialchars($school['school_id']) ?>" class="btn-view">View</a>
                                </td>
                            </tr>
                        <?php endforeach; 
                        else: ?>
                            <tr>
                                <td colspan="6" class="empty-state">
                                    <i class="fas fa-exclamation-circle" style="color:var(--danger);"></i>
                                    <br><br>
                                    <strong style="color:var(--danger);">❌ School not found</strong>
                                    <br>No school in <strong><?= htmlspecialchars($wm_ward) ?></strong> matches "<strong><?= htmlspecialchars($search_school) ?></strong>"
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <?php if($total_pages > 1 && !empty($schools)): ?>
                <div class="pagination" id="pagination-container">
                    <?php if($page > 1): ?>
                        <a href="?page=<?= $page-1 ?>&search_school=<?= urlencode($search_school) ?>" class="page-link" data-page="<?= $page-1 ?>">‹ Prev</a>
                    <?php else: ?>
                        <span class="page-link disabled">‹ Prev</span>
                    <?php endif; ?>
                    <span class="page-info">Page <?= $page ?> of <?= $total_pages ?></span>
                    <?php if($page < $total_pages): ?>
                        <a href="?page=<?= $page+1 ?>&search_school=<?= urlencode($search_school) ?>" class="page-link" data-page="<?= $page+1 ?>">Next ›</a>
                    <?php else: ?>
                        <span class="page-link disabled">Next ›</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-school"></i>
                <br><br>
                <strong>No schools in <?= htmlspecialchars($wm_ward) ?></strong>
                <br>Schools in your ward will appear here once added.
            </div>
        <?php endif; ?>
    </div>
    
   <!-- <div class="footer">
        <p>&copy; <?php echo date('Y'); ?> - Design and Developed by <a href="developer_info.php">new innovation 02 Tech</a> all rights reserved</p>
    </div>-->
</div>

<script>
    // ===== LIVE SEARCH WITH AJAX =====
    const searchInput = document.getElementById('search-input');
    const searchForm = document.getElementById('search-form');
    const tableBody = document.getElementById('table-body');
    const paginationContainer = document.getElementById('pagination-container');
    const searchLoading = document.getElementById('search-loading');
    
    let searchTimeout = null;
    let currentPage = <?= $page ?>;
    let currentSearch = `<?= addslashes($search_school) ?>`;
    
    // Debounce function
    function debounce(func, delay) {
        return function(...args) {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => func.apply(this, args), delay);
        };
    }
    
    // Fetch schools via AJAX
    function fetchSchools(searchTerm = '', page = 1) {
        if(searchLoading) searchLoading.style.display = 'block';
        
        const params = new URLSearchParams({
            ajax_search: searchTerm,
            ajax_page: page
        });
        
        fetch(`?${params.toString()}`)
            .then(response => {
                const contentType = response.headers.get('content-type');
                if (!contentType || !contentType.includes('application/json')) {
                    throw new Error('Server returned non-JSON response');
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    if(tableBody) tableBody.innerHTML = data.rows;
                    
                    if (paginationContainer && data.pagination) {
                        paginationContainer.innerHTML = data.pagination;
                        attachPaginationListeners();
                    } else if (paginationContainer && !data.pagination) {
                        paginationContainer.innerHTML = '';
                    }
                    
                    const newUrl = searchTerm 
                        ? `?search_school=${encodeURIComponent(searchTerm)}&page=${page}`
                        : (page > 1 ? `?page=${page}` : window.location.pathname);
                    history.replaceState({ search: searchTerm, page: page }, '', newUrl);
                    
                    currentSearch = searchTerm;
                    currentPage = page;
                } else {
                    console.error('AJAX error:', data);
                }
            })
            .catch(error => {
                console.error('Fetch error:', error);
                if(tableBody) {
                    tableBody.innerHTML = '<tr><td colspan="6" class="empty-state"><i class="fas fa-exclamation-triangle" style="color:#f59e0b;"></i><br><br><strong style="color:#f59e0b;">⚠️ Error loading results</strong><br>Please check your connection and try again.</td></tr>';
                }
            })
            .finally(() => {
                if(searchLoading) searchLoading.style.display = 'none';
            });
    }
    
    // Attach pagination listeners
    function attachPaginationListeners() {
        document.querySelectorAll('#pagination-container .page-link:not(.disabled)').forEach(link => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                const newPage = parseInt(link.dataset.page);
                if (newPage && newPage > 0) {
                    fetchSchools(currentSearch, newPage);
                }
            });
        });
    }
    
    // Live search on input
    if (searchInput) {
        searchInput.addEventListener('input', debounce((e) => {
            const searchTerm = e.target.value.trim();
            fetchSchools(searchTerm, 1);
        }, 300));
    }
    
    // Prevent form submit
    if (searchForm) {
        searchForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const searchTerm = searchInput.value.trim();
            fetchSchools(searchTerm, 1);
        });
    }
    
    // Initialize pagination
    attachPaginationListeners();
    
    // Handle browser back/forward
    window.addEventListener('popstate', (e) => {
        if (e.state && e.state.search !== undefined) {
            fetchSchools(e.state.search, e.state.page || 1);
        }
    });
    
    // Clear search when input emptied
    if (searchInput) {
        searchInput.addEventListener('search', () => {
            if (searchInput.value === '') {
                fetchSchools('', 1);
            }
        });
    }
</script>
</body> 
</html>