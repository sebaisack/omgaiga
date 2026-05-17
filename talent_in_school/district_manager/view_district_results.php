<?php
session_start();
include "../component/connect.php";

// ✅ SECURITY FIX: Standardized authentication check
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'district_manager') {
    header("Location: /talent_in_school/login/unified_login.php?role=district_manager");
    exit;
}

// 🔐 SECURITY FIX: Use standardized session keys
$dm_region   = $_SESSION['region'] ?? '';
$dm_district = $_SESSION['district'] ?? '';
$dm_name     = $_SESSION['user_name'] ?? 'District Manager';

define('PASS_THRESHOLD', 50);

/* ===============================
   🔄 AJAX LIVE SEARCH HANDLER (Must be at TOP before any output)
   =============================== */
if (isset($_GET['ajax_search']) && $_GET['ajax_search'] === '1') {
    header('Content-Type: application/json');
    
    $search_term = trim($_GET['q'] ?? '');
    $school_filter = trim($_GET['school_filter'] ?? '');
    $talent_filter = trim($_GET['talent_filter'] ?? '');
    $status_filter = trim($_GET['status_filter'] ?? '');
    
    // Base query with scope
    $query = "SELECT dr.*, s.student_name, s.username, s.talent, s.club, sch.school_name, sch.school_id 
              FROM district_result dr 
              JOIN students s ON dr.student_id = s.id 
              JOIN schools sch ON s.school_id = sch.school_id 
              WHERE sch.region = ? AND sch.district = ?";
    $params = [$dm_region, $dm_district];
    
    // Apply filters
    if (!empty($school_filter)) { $query .= " AND sch.school_id = ?"; $params[] = $school_filter; }
    if (!empty($talent_filter)) { $query .= " AND dr.talent_name = ?"; $params[] = $talent_filter; }
    if (!empty($status_filter) && in_array($status_filter, ['Pending', 'Not Pending'])) { $query .= " AND dr.status = ?"; $params[] = $status_filter; }
    
    // Apply search term
    if (!empty($search_term)) {
        $sp = "%$search_term%";
        $query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR dr.talent_name LIKE ? OR sch.school_name LIKE ?)";
        $params = array_merge($params, [$sp, $sp, $sp, $sp]);
    }
    
    $query .= " ORDER BY dr.uploaded_at DESC, sch.school_name ASC, s.student_name ASC LIMIT 100";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format output for AJAX
    $output = [];
    foreach ($results as $r) {
        $gradeClass = match(strtolower($r['grade'][0] ?? '')){'a'=>'grade-a','b'=>'grade-b','c'=>'grade-c','d'=>'grade-d',default=>'grade-f'};
        $statusClass = $r['status'] === 'Pending' ? 'status-pending' : 'status-not-pending';
        $isAwarded = ((int)$r['total_score'] >= PASS_THRESHOLD);
        $awardText = $isAwarded ? '🏆 Awarded' : '🎖️ Not Awarded';
        $awardClass = $isAwarded ? 'award-yes' : 'award-no';
        
        $output[] = [
            'school_name' => htmlspecialchars($r['school_name']),
            'student_name' => htmlspecialchars($r['student_name']),
            'username' => htmlspecialchars($r['username']),
            'talent' => htmlspecialchars($r['talent'] ?: '—'),
            'total_score' => (int)$r['total_score'],
            'grade' => htmlspecialchars($r['grade']),
            'grade_class' => $gradeClass,
            'grade_point' => $r['grade_point'],
            'remarks' => htmlspecialchars($r['remarks'] ?: '—'),
            'status' => htmlspecialchars($r['status']),
            'status_class' => $statusClass,
            'award_text' => $awardText,
            'award_class' => $awardClass,
            'uploaded_at' => date('M d, Y h:i A', strtotime($r['uploaded_at'] ?? 'now'))
        ];
    }
    
    echo json_encode(['success' => true, 'data' => $output, 'count' => count($output)]);
    exit;
}

/* ===============================
   📋 FETCH DATA FOR INITIAL PAGE LOAD
   =============================== */
$all_results = [];
$scope_warning = '';

if (empty($dm_region) || empty($dm_district)) {
    $scope_warning = "⚠️ Warning: Manager region/district not set in session. No results will display.";
    error_log("WARNING: Empty region/district in session for user_id: " . ($_SESSION['user_id'] ?? 'unknown'));
}

// ✅ FIX: Count unique schools with dedicated query
$schools_count_stmt = $pdo->prepare("
    SELECT COUNT(DISTINCT sch.school_id) 
    FROM district_result dr 
    JOIN students s ON dr.student_id = s.id 
    JOIN schools sch ON s.school_id = sch.school_id 
    WHERE sch.region = ? AND sch.district = ?
");
$schools_count_stmt->execute([$dm_region, $dm_district]);
$schools_count = (int)$schools_count_stmt->fetchColumn();

// Fetch unique schools for filter dropdown
$schools_stmt = $pdo->prepare("SELECT DISTINCT sch.school_id, sch.school_name FROM district_result dr JOIN students s ON dr.student_id = s.id JOIN schools sch ON s.school_id = sch.school_id WHERE sch.region = ? AND sch.district = ? ORDER BY sch.school_name ASC");
$schools_stmt->execute([$dm_region, $dm_district]);
$available_schools = $schools_stmt->fetchAll(PDO::FETCH_ASSOC);

$talents_stmt = $pdo->prepare("SELECT DISTINCT dr.talent_name FROM district_result dr JOIN students s ON dr.student_id = s.id JOIN schools sch ON s.school_id = sch.school_id WHERE sch.region = ? AND sch.district = ? AND dr.talent_name IS NOT NULL ORDER BY dr.talent_name ASC");
$talents_stmt->execute([$dm_region, $dm_district]);
$available_talents = $talents_stmt->fetchAll(PDO::FETCH_COLUMN);

$status_options = ['Pending', 'Not Pending'];

// Build main query for initial page load (only if NOT ajax search)
if (!isset($_GET['ajax_search'])) {
    $s_query = "SELECT dr.*, s.student_name, s.username, s.talent, s.club, sch.school_name, sch.school_id 
                FROM district_result dr 
                JOIN students s ON dr.student_id = s.id 
                JOIN schools sch ON s.school_id = sch.school_id 
                WHERE sch.region = ? AND sch.district = ?";
    $s_params = [$dm_region, $dm_district];
    
    $school_filter = trim($_GET['school_filter'] ?? '');
    $talent_filter = trim($_GET['talent_filter'] ?? '');
    $status_filter = trim($_GET['status_filter'] ?? '');
    $search_r = trim($_GET['results_search'] ?? '');
    
    if (!empty($school_filter)) { $s_query .= " AND sch.school_id = ?"; $s_params[] = $school_filter; }
    if (!empty($talent_filter)) { $s_query .= " AND dr.talent_name = ?"; $s_params[] = $talent_filter; }
    if (!empty($status_filter) && in_array($status_filter, $status_options)) { $s_query .= " AND dr.status = ?"; $s_params[] = $status_filter; }
    if (!empty($search_r)) { $sp = "%$search_r%"; $s_query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR dr.talent_name LIKE ? OR sch.school_name LIKE ?)"; $s_params = array_merge($s_params, [$sp,$sp,$sp,$sp]); }
    
    $s_query .= " ORDER BY dr.uploaded_at DESC, sch.school_name ASC, s.student_name ASC";
    
    $stmt = $pdo->prepare($s_query);
    $stmt->execute($s_params);
    $all_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$total_results = count($all_results);
$pending_count = count(array_filter($all_results, fn($r) => $r['status'] === 'Pending'));
$failed_count = $total_results - $pending_count;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>View District Results - <?= htmlspecialchars($dm_district) ?></title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
/* ===== PAGE LAYOUT & CONTAINER ===== */
.container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 25px 0 30px;
    padding-bottom: 15px;
    border-bottom: 2px solid #e2e8f0;
    flex-wrap: wrap;
    gap: 15px;
}
.page-header h2 {
    margin: 0;
    color: #1e293b;
    font-size: 1.5rem;
    display: flex;
    align-items: center;
    gap: 10px;
}
.page-header h2 i { color: #3b82f6; }

.btn-back {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 20px;
    background: #e2e8f0;
    color: #1e293b;
    text-decoration: none;
    border-radius: 8px;
    font-weight: 500;
    transition: background 0.2s, transform 0.1s;
}
.btn-back:hover {
    background: #cbd5e1;
    transform: translateY(-2px);
}

/* ===== DEBUG WARNING ===== */
.debug-warning {
    background: #fef3c7;
    border-left: 4px solid #f59e0b;
    color: #92400e;
    padding: 12px 16px;
    border-radius: 6px;
    margin-bottom: 20px;
    font-size: 0.95rem;
}

/* ===== STATS ROW ===== */
.stats-row {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 25px;
}
.stat-card {
    background: white;
    padding: 20px;
    border-radius: 12px;
    text-align: center;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
   
}


.stat-value {
    font-size: 1.8rem;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 4px;
}
.stat-label {
    font-size: 0.85rem;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* ===== FILTERS BAR ===== */
.filters-bar {
    background: white;
    padding: 15px 20px;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    margin-bottom: 25px;
}
.filters-row {
    display: flex;
    gap: 12px;
    align-items: center;
    flex-wrap: wrap;
}

/* Search Box */
.search-box {
    position: relative;
    flex: 1;
    min-width: 250px;
    max-width: 400px;
}
.search-box i.fa-magnifying-glass {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    pointer-events: none;
    z-index: 2;
}
.search-box input {
    width: 100%;
    padding: 12px 40px 12px 42px;
    border: 2px solid #e2e8f0;
    border-radius: 10px;
    font-size: 0.95rem;
    transition: border-color 0.2s, box-shadow 0.2s;
    background: white;
}
.search-box input:focus {
    outline: none;
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}
.search-box .loading {
    position: absolute;
    right: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #3b82f6;
    display: none;
    z-index: 2;
}
.search-box .loading.active { display: block; }

/* Filter Selects */
.filter-select {
    padding: 12px 35px 12px 15px;
    border: 2px solid #e2e8f0;
    border-radius: 10px;
    font-size: 0.9rem;
    background: white;
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 12px center;
    background-size: 16px;
    cursor: pointer;
    min-width: 140px;
    transition: border-color 0.2s;
}
.filter-select:focus {
    outline: none;
    border-color: #3b82f6;
}

/* Filter Buttons */
.btn-filter {
    padding: 12px 20px;
    background: #3b82f6;
    color: white;
    border: none;
    border-radius: 10px;
    font-size: 0.9rem;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: background 0.2s;
}
.btn-filter:hover { background: #2563eb; }

.btn-clear {
    padding: 12px 16px;
    background: #f1f5f9;
    color: #64748b;
    text-decoration: none;
    border-radius: 10px;
    font-size: 0.9rem;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    transition: background 0.2s, color 0.2s;
}
.btn-clear:hover {
    background: #e2e8f0;
    color: #ef4444;
}

/* ===== TABLE CONTAINER ===== */
.table-container {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.08);
    overflow: hidden;
    margin-bottom: 20px;
}
.table-wrapper {
    overflow-x: auto;
}
table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.9rem;
    min-width: 1200px;
}
thead {
    background: #f8fafc;
    border-bottom: 2px solid #e2e8f0;
    position: sticky;
    top: 0;
    z-index: 10;
}
th {
    padding: 14px 12px;
    text-align: left;
    font-weight: 600;
    color: #334155;
    white-space: nowrap;
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
td {
    padding: 14px 12px;
    border-bottom: 1px solid #f1f5f9;
    color: #475569;
    vertical-align: middle;
}
tbody tr {
    transition: background 0.15s;
}
tbody tr:hover {
    background: #f8fafc;
}

/* Column Styles */
.school-cell { font-weight: 500; color: #1e293b; min-width: 160px; }
.student-name { font-weight: 600; color: #1e293b; }
.username-cell { color: #3b82f6; font-family: monospace; font-size: 0.85rem; }
.talent-cell { min-width: 130px; }
td:nth-child(5) { font-weight: 700; color: #1e293b; text-align: center; min-width: 70px; }
td:nth-child(6), td:nth-child(7) { text-align: center; min-width: 60px; }
.upload-info { color: #64748b; white-space: nowrap; min-width: 130px; font-size: 0.85rem; }

/* Grade Badges */
.grade-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 4px 12px;
    border-radius: 20px;
    font-weight: 600;
    font-size: 0.85rem;
}
.grade-a { background: #dcfce7; color: #166534; }
.grade-b { background: #dbeafe; color: #1e40af; }
.grade-c { background: #fef3c7; color: #92400e; }
.grade-d { background: #fee2e2; color: #991b1b; }
.grade-f { background: #fecaca; color: #7f1d1d; }
.grade-point {
    font-size: 0.75rem;
    font-weight: 500;
    opacity: 0.8;
}

/* Status Badges */
.status-badge {
    display: inline-block;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 500;
}
.status-pending {
    background: #d1fae5;
    color: #065f46;
}
.status-not-pending {
    background: #f1f5f9;
    color: #475569;
}

/* Award Badges */
.award-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 0.8rem;
    font-weight: 500;
}
.award-yes {
    background: #fef3c7;
    color: #92400e;
}
.award-no {
    background: #f1f5f9;
    color: #64748b;
}

/* ===== EMPTY STATE & NO RESULTS ===== */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #64748b;
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
}
.empty-state i {
    font-size: 3rem;
    color: #cbd5e1;
    margin-bottom: 15px;
}
.empty-state strong {
    color: #334155;
    display: block;
    margin: 10px 0 8px;
    font-size: 1.1rem;
}
.empty-state a {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 20px;
    background: #3b82f6;
    color: white;
    text-decoration: none;
    border-radius: 8px;
    font-weight: 500;
    margin-top: 10px;
    transition: background 0.2s;
}
.empty-state a:hover { background: #2563eb; }

.no-results-msg {
    display: none;
    text-align: center;
    padding: 40px 20px;
    color: #64748b;
}
.no-results-msg.visible {
    display: block;
}
.no-results-msg i {
    font-size: 2rem;
    color: #cbd5e1;
    margin-bottom: 10px;
}
.no-results-msg #searchTerm {
    color: #3b82f6;
    font-weight: 600;
}

.results-count {
    text-align: center;
    color: #64748b;
    font-size: 0.95rem;
    margin: 10px 0 30px;
}

/* ===== RESPONSIVE DESIGN ===== */
@media (max-width: 1024px) {
    .stats-row {
        grid-template-columns: repeat(2, 1fr);
    }
    .filters-row {
        flex-direction: column;
        align-items: stretch;
    }
    .search-box {
        min-width: 100%;
        max-width: 100%;
    }
    .filter-select {
        width: 100%;
        min-width: 100%;
    }
    .btn-filter, .btn-clear {
        width: 100%;
        justify-content: center;
    }
}

@media (max-width: 768px) {
    .container { padding: 15px; }
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        margin: 15px 0 20px;
    }
    .page-header h2 { font-size: 1.3rem; }
    .stats-row {
        grid-template-columns: 1fr;
        gap: 12px;
    }
    .stat-value { font-size: 1.5rem; }
    .table-container { border-radius: 10px; }
    table { font-size: 0.85rem; }
    th, td { padding: 12px 10px; }
    .school-cell, .talent-cell { min-width: 120px; }
    .upload-info { font-size: 0.8rem; }
}

@media (max-width: 480px) {
    .page-header h2 { font-size: 1.15rem; }
    .btn-back { padding: 8px 16px; font-size: 0.9rem; }
    .stat-value { font-size: 1.3rem; }
    .stat-label { font-size: 0.75rem; }
    table { font-size: 0.8rem; min-width: 900px; }
    th, td { padding: 10px 8px; }
    .grade-badge, .status-badge, .award-badge {
        padding: 3px 10px;
        font-size: 0.75rem;
    }
}

/* ===== ACCESSIBILITY ===== */
.filter-select:focus-visible,
.search-box input:focus-visible,
.btn-back:focus-visible,
.btn-clear:focus-visible {
    outline: 2px solid #3b82f6;
    outline-offset: 2px;
}

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: 0.01ms !important;
        transition-duration: 0.01ms !important;
    }
}
    </style>
</head>
<body>
<?php include 'district_manager_header.php'; ?>
<div class="container">
    <div class="page-header">
        <div><h2><i class="fas fa-eye"></i> View Uploaded District Results</h2></div>
        <a href="upload_promoted_results.php" class="btn-back"><i class="fas fa-arrow-left"></i> Back to Upload</a>
    </div>

    <?php if ($scope_warning): ?>
        <div class="debug-warning"><?= htmlspecialchars($scope_warning) ?></div>
    <?php endif; ?>

    <div class="stats-row">
        <div class="stat-card"><div class="stat-value"><?= number_format($total_results) ?></div><div class="stat-label">Total Results</div></div>
        <div class="stat-card"><div class="stat-value"><?= $schools_count ?></div><div class="stat-label">Schools</div></div>
        <div class="stat-card stat-pending"><div class="stat-value"><?= $pending_count ?></div><div class="stat-label">Pending</div></div>
        <div class="stat-card stat-failed"><div class="stat-value"><?= $failed_count ?></div><div class="stat-label">Not Pending</div></div>
    </div>

  <div class="filters-bar">
        <form method="GET" id="filterForm">
            <div class="filters-row">
                <div class="search-box">
                    <i class="fas fa-magnifying-glass"></i>
                    <input type="text" name="results_search" id="liveSearch" placeholder="Search student/school/talent..." value="<?= htmlspecialchars($_GET['results_search'] ?? '') ?>" autocomplete="off">
                    <i class="fas fa-spinner fa-spin loading" id="searchLoading"></i>
                </div>
                <select name="school_filter" id="schoolFilter" class="filter-select"><option value=""> All Schools</option><?php foreach($available_schools as $sch): ?><option value="<?= htmlspecialchars($sch['school_id']) ?>" <?= ($_GET['school_filter'] ?? '') === $sch['school_id'] ? 'selected' : '' ?>><?= htmlspecialchars($sch['school_name']) ?></option><?php endforeach; ?></select>
                <select name="talent_filter" id="talentFilter" class="filter-select"><option value=""> All Talents</option><?php foreach($available_talents as $tal): ?><option value="<?= htmlspecialchars($tal) ?>" <?= ($_GET['talent_filter'] ?? '') === $tal ? 'selected' : '' ?>><?= htmlspecialchars($tal) ?></option><?php endforeach; ?></select>
                <select name="status_filter" id="statusFilter" class="filter-select"><option value="">All Status</option><option value="Pending" <?= ($_GET['status_filter'] ?? '') === 'Pending' ? 'selected' : '' ?>>Pending</option><option value="Not Pending" <?= ($_GET['status_filter'] ?? '') === 'Not Pending' ? 'selected' : '' ?>>Not Pending</option></select>
               <!-- <button type="submit" class="btn-filter"><i class="fas fa-filter"></i> Filter</button>-->
                <?php if(!empty($_GET['results_search']) || !empty($_GET['school_filter']) || !empty($_GET['talent_filter']) || !empty($_GET['status_filter'])): ?><a href="?" class="btn-clear"><i class="fas fa-xmark"></i> Clear</a><?php endif; ?>
            </div>
        </form>
    </div>

    <?php if(!empty($all_results) || isset($_GET['ajax_search'])): ?>
        <div class="table-container">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>School</th>
                            <th>Student</th>
                            <th>Username</th>
                            <th>Talent</th>
                            <th>Marks</th>
                            <th>Grade</th>
                            <th>GP</th>
                            <th>Remarks</th>
                            <th>Status</th>
                            <th>Awards</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody id="resultsBody">
                        <?php if(!empty($all_results)): foreach($all_results as $res): 
                            $gradeClass = match(strtolower($res['grade'][0] ?? '')){'a'=>'grade-a','b'=>'grade-b','c'=>'grade-c','d'=>'grade-d',default=>'grade-f'};
                            $statusClass = $res['status'] === 'Pending' ? 'status-pending' : 'status-not-pending';
                            $uploadDate = date('M d, Y h:i A', strtotime($res['uploaded_at'] ?? 'now'));
                            $isAwarded = ((int)$res['total_score'] >= PASS_THRESHOLD);
                            $awardText = $isAwarded ? '🏆 Awarded' : '🎖️ Not Awarded';
                            $awardClass = $isAwarded ? 'award-yes' : 'award-no';
                        ?>
                        <tr>
                            <td class="school-cell"><?= htmlspecialchars($res['school_name']) ?></td>
                            <td><span class="student-name"><?= htmlspecialchars($res['student_name']) ?></span></td>
                            <td><span class="username-cell"><?= htmlspecialchars($res['username']) ?></span></td>
                            <td><span class="talent-cell"><?= htmlspecialchars($res['talent'] ?: '—') ?></span></td>
                            <td><strong><?= htmlspecialchars($res['total_score']) ?>%</strong></td>
                            <td><span class="grade-badge <?= $gradeClass ?>"><?= htmlspecialchars($res['grade']) ?><span class="grade-point"><?= $res['grade_point'] ?></span></span></td>
                            <td><?= $res['grade_point'] ?></td>
                            <td><?= htmlspecialchars($res['remarks'] ?: '—') ?></td>
                            <td><span class="status-badge <?= $statusClass ?>"><?= $res['status'] ?></span></td>
                            <td><span class="award-badge <?= $awardClass ?>"><?= $awardText ?></span></td>
                            <td class="upload-info"><?= $uploadDate ?></td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
                <div class="no-results-msg" id="noResultsMsg">
                    <i class="fas fa-search"></i><br><br>
                    No results match "<span id="searchTerm"></span>"
                </div>
            </div>
        </div>
        <p class="results-count" id="resultsCount" style="text-align:center;color:var(--text-light);font-size:0.95rem;margin:10px 0;">
            <?= count($all_results) ?> result<?= count($all_results) !== 1 ? 's' : '' ?> found
        </p>
    <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-inbox"></i><br><br>
            <strong>No uploaded district results found</strong>
            <p><?= $scope_warning ? 'Fix session scope first, then upload results.' : 'Results will appear here after you upload and submit student scores.' ?></p>
            <?php if (!$scope_warning): ?>
                <a href="district_results.php"><i class="fas fa-cloud-arrow-up"></i> Go to Upload Page</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- 🔍 Live Search JavaScript -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const liveSearch = document.getElementById('liveSearch');
    const searchLoading = document.getElementById('searchLoading');
    const resultsBody = document.getElementById('resultsBody');
    const noResultsMsg = document.getElementById('noResultsMsg');
    const searchTermSpan = document.getElementById('searchTerm');
    const resultsCount = document.getElementById('resultsCount');
    const schoolFilter = document.getElementById('schoolFilter');
    const talentFilter = document.getElementById('talentFilter');
    const statusFilter = document.getElementById('statusFilter');
    
    let searchTimeout;
    
    // ✅ Live Search with Debounce
    if (liveSearch) {
        liveSearch.addEventListener('input', function(e) {
            const query = e.target.value.trim();
            
            // Clear previous timeout
            clearTimeout(searchTimeout);
            
            // Show loading spinner
            searchLoading.classList.add('active');
            
            // Debounce: wait 300ms after user stops typing
            searchTimeout = setTimeout(function() {
                performLiveSearch(query);
            }, 300);
        });
    }
    
    // ✅ Trigger search when filters change
    [schoolFilter, talentFilter, statusFilter].forEach(filter => {
        if (filter) {
            filter.addEventListener('change', function() {
                const query = liveSearch ? liveSearch.value.trim() : '';
                performLiveSearch(query);
            });
        }
    });
    
    // ✅ Perform AJAX search
    function performLiveSearch(query) {
        const school = schoolFilter ? schoolFilter.value : '';
        const talent = talentFilter ? talentFilter.value : '';
        const status = statusFilter ? statusFilter.value : '';
        
        // Build AJAX URL
        let ajaxUrl = '?ajax_search=1&q=' + encodeURIComponent(query);
        if (school) ajaxUrl += '&school_filter=' + encodeURIComponent(school);
        if (talent) ajaxUrl += '&talent_filter=' + encodeURIComponent(talent);
        if (status) ajaxUrl += '&status_filter=' + encodeURIComponent(status);
        
        // Fetch results
        fetch(ajaxUrl)
            .then(response => response.json())
            .then(data => {
                searchLoading.classList.remove('active');
                
                if (data.success) {
                    updateTable(data.data);
                    updateResultsCount(data.count, query);
                }
            })
            .catch(error => {
                console.error('🔍 Search error:', error);
                searchLoading.classList.remove('active');
            });
    }
    
    // ✅ Update table with search results
    function updateTable(results) {
        if (results.length === 0) {
            resultsBody.innerHTML = '';
            noResultsMsg.classList.add('visible');
            return;
        }
        
        noResultsMsg.classList.remove('visible');
        let html = '';
        
        results.forEach(r => {
            html += `<tr>
                <td class="school-cell">${r.school_name}</td>
                <td><span class="student-name">${r.student_name}</span></td>
                <td><span class="username-cell">${r.username}</span></td>
                <td><span class="talent-cell">${r.talent}</span></td>
                <td><strong>${r.total_score}%</strong></td>
                <td><span class="grade-badge ${r.grade_class}">${r.grade}<span class="grade-point">${r.grade_point}</span></span></td>
                <td>${r.grade_point}</td>
                <td>${r.remarks}</td>
                <td><span class="status-badge ${r.status_class}">${r.status}</span></td>
                <td><span class="award-badge ${r.award_class}">${r.award_text}</span></td>
                <td class="upload-info">${r.uploaded_at}</td>
            </tr>`;
        });
        
        resultsBody.innerHTML = html;
    }
    
    // ✅ Update results count display
    function updateResultsCount(count, query) {
        if (resultsCount) {
            resultsCount.textContent = `${count} result${count !== 1 ? 's' : ''} found${query ? ' for "' + query + '"' : ''}`;
        }
        if (noResultsMsg && query) {
            searchTermSpan.textContent = query;
        }
    }
    
    // ✅ Prevent form submit on Enter (we use AJAX)
    const filterForm = document.getElementById('filterForm');
    if (filterForm && liveSearch) {
        filterForm.addEventListener('submit', function(e) {
            // Allow normal submit if user clicks Filter button
            // But prevent submit on Enter key in search box
            if (document.activeElement === liveSearch) {
                e.preventDefault();
                performLiveSearch(liveSearch.value.trim());
            }
        });
    }
});
</script>

</body>
</html>