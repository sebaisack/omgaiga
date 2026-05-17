<?php
session_start();
include "../component/connect.php";

// ✅ Only Ward Manager can access
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'ward_manager') {
    header("Location: ../login/unified_login.php?role=ward_manager");
    exit;
}

// 🔧 Fetch session data (matches unified_login.php keys)
$wm_region   = $_SESSION['region'] ?? '';
$wm_district = $_SESSION['district'] ?? '';
$wm_ward     = $_SESSION['ward'] ?? '';
$wm_name     = $_SESSION['user_name'] ?? 'Ward Manager';

define('PASS_THRESHOLD', 50);

// 🔧 Helper: Calculate grade point if column doesn't exist
function calculateGradePoint($grade) {
    $first = strtoupper($grade[0] ?? '');
    return match($first) {
        'A' => 4.0,
        'B' => 3.0,
        'C' => 2.0,
        'D' => 1.0,
        default => 0.0
    };
}

// 🔧 Helper: Generate remarks if column doesn't exist
function generateRemarks($score) {
    return $score >= 75 ? 'Excellent' : 
           ($score >= 50 ? 'Pass' : 'Needs Improvement');
}

/* ===============================
   🔄 AJAX LIVE SEARCH HANDLER (Must be at TOP before any output)
   =============================== */
if (isset($_GET['ajax_search']) && $_GET['ajax_search'] === '1') {
    header('Content-Type: application/json');
    
    $search_term = trim($_GET['q'] ?? '');
    $school_filter = trim($_GET['school_filter'] ?? '');
    $talent_filter = trim($_GET['talent_filter'] ?? '');
    $status_filter = trim($_GET['status_filter'] ?? '');
    
    // ✅ Base query with WARD scope - using CORRECT table: `results`
    $query = "SELECT r.*, s.student_name, s.username, s.talent, s.club, sch.school_name, sch.school_id 
              FROM results r 
              JOIN students s ON r.student_id = s.id 
              JOIN schools sch ON s.school_id = sch.school_id 
              WHERE sch.region = ? AND sch.district = ? AND sch.ward = ?";
    $params = [$wm_region, $wm_district, $wm_ward];
    
    // Apply filters
    if (!empty($school_filter)) { 
        $query .= " AND sch.school_id = ?"; 
        $params[] = $school_filter; 
    }
    if (!empty($talent_filter)) { 
        $query .= " AND r.talent_name = ?"; 
        $params[] = $talent_filter; 
    }
    if (!empty($status_filter) && in_array($status_filter, ['Pending', 'Promoted', 'Not Pending'])) { 
        $query .= " AND r.status = ?"; 
        $params[] = $status_filter; 
    }
    
    // Apply search term
    if (!empty($search_term)) {
        $sp = "%$search_term%";
        $query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR r.talent_name LIKE ? OR sch.school_name LIKE ?)";
        $params = array_merge($params, [$sp, $sp, $sp, $sp]);
    }
    
    $query .= " ORDER BY r.uploaded_at DESC, sch.school_name ASC, s.student_name ASC LIMIT 100";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format output for AJAX
    $output = [];
    foreach ($results as $r) {
        $gradeClass = match(strtolower($r['grade'][0] ?? '')) {
            'a' => 'grade-a', 'b' => 'grade-b', 'c' => 'grade-c', 'd' => 'grade-d', default => 'grade-f'
        };
        $statusClass = match($r['status']) {
            'Pending' => 'status-pending',
            'Promoted' => 'status-promoted',
            default => 'status-not-pending'
        };
        
        $total_score = (int)($r['total_score'] ?? 0);
        $isAwarded = ($total_score >= PASS_THRESHOLD);
        $awardText = $isAwarded ? '🏆 Awarded' : '🎖️ Not Awarded';
        $awardClass = $isAwarded ? 'award-yes' : 'award-no';
        
        // Handle optional columns gracefully
        $grade_point = isset($r['grade_point']) ? $r['grade_point'] : calculateGradePoint($r['grade'] ?? 'F');
        $remarks = $r['remarks'] ?? generateRemarks($total_score);
        
        $output[] = [
            'school_name' => htmlspecialchars($r['school_name'] ?? 'Unknown'),
            'student_name' => htmlspecialchars($r['student_name'] ?? '—'),
            'username' => htmlspecialchars($r['username'] ?? '—'),
            'talent' => htmlspecialchars($r['talent'] ?? '—'),
            'total_score' => $total_score,
            'grade' => htmlspecialchars($r['grade'] ?? '—'),
            'grade_class' => $gradeClass,
            'grade_point' => number_format($grade_point, 1),
            'remarks' => htmlspecialchars($remarks),
            'status' => htmlspecialchars($r['status'] ?? 'Unknown'),
            'status_class' => $statusClass,
            'award_text' => $awardText,
            'award_class' => $awardClass,
            'uploaded_at' => !empty($r['uploaded_at']) ? date('M d, Y h:i A', strtotime($r['uploaded_at'])) : '—'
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

if (empty($wm_region) || empty($wm_district) || empty($wm_ward)) {
    $scope_warning = "⚠️ Warning: Manager region/district/ward not set in session. No results will display.";
    error_log("WARNING: Empty scope in session for ward_manager ID: " . ($_SESSION['user_id'] ?? 'unknown'));
}

// ✅ Count unique schools in ward - using CORRECT table: `results`
$schools_count_stmt = $pdo->prepare("
    SELECT COUNT(DISTINCT sch.school_id) 
    FROM results r 
    JOIN students s ON r.student_id = s.id 
    JOIN schools sch ON s.school_id = sch.school_id 
    WHERE sch.region = ? AND sch.district = ? AND sch.ward = ?
");
$schools_count_stmt->execute([$wm_region, $wm_district, $wm_ward]);
$schools_count = (int)$schools_count_stmt->fetchColumn();

// Fetch unique schools in ward for filter dropdown
$schools_stmt = $pdo->prepare("
    SELECT DISTINCT sch.school_id, sch.school_name 
    FROM results r 
    JOIN students s ON r.student_id = s.id 
    JOIN schools sch ON s.school_id = sch.school_id 
    WHERE sch.region = ? AND sch.district = ? AND sch.ward = ? 
    ORDER BY sch.school_name ASC
");
$schools_stmt->execute([$wm_region, $wm_district, $wm_ward]);
$available_schools = $schools_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch unique talents in ward
$talents_stmt = $pdo->prepare("
    SELECT DISTINCT r.talent_name 
    FROM results r 
    JOIN students s ON r.student_id = s.id 
    JOIN schools sch ON s.school_id = sch.school_id 
    WHERE sch.region = ? AND sch.district = ? AND sch.ward = ? 
    AND r.talent_name IS NOT NULL AND r.talent_name != ''
    ORDER BY r.talent_name ASC
");
$talents_stmt->execute([$wm_region, $wm_district, $wm_ward]);
$available_talents = $talents_stmt->fetchAll(PDO::FETCH_COLUMN);

$status_options = ['Pending', 'Promoted', 'Not Pending'];

// Build main query for initial page load (only if NOT ajax search)
if (!isset($_GET['ajax_search'])) {
    $s_query = "SELECT r.*, s.student_name, s.username, s.talent, s.club, sch.school_name, sch.school_id 
                FROM results r 
                JOIN students s ON r.student_id = s.id 
                JOIN schools sch ON s.school_id = sch.school_id 
                WHERE sch.region = ? AND sch.district = ? AND sch.ward = ?";
    $s_params = [$wm_region, $wm_district, $wm_ward];
    
    $school_filter = trim($_GET['school_filter'] ?? '');
    $talent_filter = trim($_GET['talent_filter'] ?? '');
    $status_filter = trim($_GET['status_filter'] ?? '');
    $search_r = trim($_GET['results_search'] ?? '');
    
    if (!empty($school_filter)) { 
        $s_query .= " AND sch.school_id = ?"; 
        $s_params[] = $school_filter; 
    }
    if (!empty($talent_filter)) { 
        $s_query .= " AND r.talent_name = ?"; 
        $s_params[] = $talent_filter; 
    }
    if (!empty($status_filter) && in_array($status_filter, $status_options)) { 
        $s_query .= " AND r.status = ?"; 
        $s_params[] = $status_filter; 
    }
    if (!empty($search_r)) { 
        $sp = "%$search_r%"; 
        $s_query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR r.talent_name LIKE ? OR sch.school_name LIKE ?)"; 
        $s_params = array_merge($s_params, [$sp,$sp,$sp,$sp]); 
    }
    
    $s_query .= " ORDER BY r.uploaded_at DESC, sch.school_name ASC, s.student_name ASC";
    
    $stmt = $pdo->prepare($s_query);
    $stmt->execute($s_params);
    $all_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Calculate stats with safe defaults
$total_results = count($all_results);
$pending_count = count(array_filter($all_results, fn($r) => ($r['status'] ?? '') === 'Pending'));
$passed_count = count(array_filter($all_results, fn($r) => ((int)($r['total_score'] ?? 0)) >= PASS_THRESHOLD && ($r['status'] ?? '') !== 'Pending'));

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>View Ward Results - <?= htmlspecialchars($wm_ward) ?></title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        :root { --primary:#3b82f6; --primary-dark:#1e40af; --success:#27ae60; --danger:#c0392b; --warning:#f59e0b; --dark:#2c3e50; --light:#f8fafc; --border:#e2e8f0; --text:#334155; --text-light:#64748b; --shadow:0 2px 8px rgba(0,0,0,0.06); --radius:8px; --font-base: 1.15rem; --font-small: 1rem; --font-large: 1.4rem; }
        *{box-sizing:border-box;margin:0;padding:0;} html{font-size:16px;}
        body{font-family:'Segoe UI',Arial,sans-serif;background:#f4f6f9;margin:0;padding-top:65px;color:var(--text);line-height:1.6;font-size:var(--font-base);}
        .container{max-width:1400px;margin:0 auto;padding:20px;}
        .page-header{background:white;padding:18px 22px;border-radius:var(--radius);margin-bottom:20px;display:flex;justify-content:space-between;align-items:center;box-shadow:var(--shadow);flex-wrap:wrap;gap:10px;}
        .page-header h2{display:flex;align-items:center;gap:10px;color:var(--dark);font-size:1.5rem;font-weight:700;}
        .page-header .ward-badge{font-size:0.9rem;color:var(--text-light);font-weight:500;margin-left:10px;}
        .btn-back{display:inline-flex;align-items:center;gap:6px;padding:10px 18px;background:#94a3b8;color:white;border:none;border-radius:6px;cursor:pointer;font-size:1.05rem;text-decoration:none;transition:background 0.2s;font-weight:500;}
        .btn-back:hover{background:#64748b;}
        .stats-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:12px;margin-bottom:22px;}
        .stat-card{background:white;padding:16px 18px;border-radius:var(--radius);text-align:center;box-shadow:var(--shadow);border-top:3px solid var(--primary);}
        .stat-value{font-size:2rem;font-weight:700;color:var(--dark);margin-bottom:4px;} .stat-label{color:var(--text-light);font-size:0.95rem;text-transform:uppercase;font-weight:600;}
        .stat-pending{border-top-color:var(--warning);} .stat-passed{border-top-color:var(--success);}
        .filters-bar{background:white;padding:15px 18px;border-radius:var(--radius);box-shadow:var(--shadow);margin-bottom:20px;}
        .filters-row{display:flex;gap:12px;flex-wrap:wrap;align-items:center;}
        .search-box{display:flex;align-items:center;background:#f8fafc;border:2px solid var(--border);border-radius:25px;padding:10px 16px;min-width:240px;flex:1;position:relative;}
        .search-box input{border:none;outline:none;padding:8px 10px;font-size:1.1rem;width:100%;background:transparent;color:var(--text);font-weight:500;}
        .search-box i{margin-right:10px;color:var(--text-light);font-size:1.1rem;}
        .search-box .loading{position:absolute;right:12px;top:50%;transform:translateY(-50%);color:var(--primary);display:none;font-size:1rem;}
        .search-box .loading.active{display:block;}
        .filter-select{padding:10px 14px;border:2px solid var(--border);border-radius:6px;font-size:1.05rem;background:white;min-width:150px;font-weight:500;}
        .btn-filter{padding:10px 18px;background:var(--primary);color:white;border:none;border-radius:5px;cursor:pointer;font-size:1.05rem;font-weight:500;}
        .btn-filter:hover{background:var(--primary-dark);} .btn-clear{padding:10px 14px;background:#94a3b8;color:white;border:none;border-radius:5px;cursor:pointer;font-size:1rem;}
        .table-container{background:white;border-radius:var(--radius);box-shadow:var(--shadow);overflow:hidden;margin-bottom:20px;overflow-x:auto;-webkit-overflow-scrolling:touch;}
        .table-wrapper{min-width:1200px;} table{width:100%;border-collapse:collapse;}
        th{background:var(--dark);color:white;padding:14px 16px;text-align:left;font-weight:700;font-size:1.05rem;white-space:nowrap;position:sticky;top:0;z-index:10;}
        td{padding:14px 16px;border-bottom:1px solid var(--border);font-size:1.05rem;vertical-align:middle;font-weight:500;} tr:hover{background:var(--light);}
        .school-cell{font-weight:700;color:var(--primary);font-size:1.1rem;} .student-name{font-weight:700;font-size:1.15rem;color:var(--dark);}
        .username-cell{font-family:monospace;color:#2563eb;font-size:1rem;font-weight:600;background:#eff6ff;padding:3px 8px;border-radius:4px;display:inline-block;}
        .talent-cell{font-weight:600;color:var(--primary-dark);background:#dbeafe;padding:3px 10px;border-radius:5px;display:inline-block;}
        .grade-badge{display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:6px;font-weight:700;font-size:0.95rem;white-space:nowrap;}
        .grade-a{background:#dcfce7;color:#166534;border:1px solid #22c55e;} .grade-b{background:#dbeafe;color:#1e40af;border:1px solid #3b82f6;}
        .grade-c{background:#fef3c7;color:#92400e;border:1px solid #f59e0b;} .grade-d{background:#fed7aa;color:#c2410c;border:1px solid #f97316;}
        .grade-f{background:#fee2e2;color:#b91c1c;border:1px solid #ef4444;}
        .grade-point{background:var(--dark);color:white;padding:2px 8px;border-radius:4px;font-size:0.8rem;font-weight:600;margin-left:4px;}
        .status-badge{display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:20px;font-size:0.85rem;font-weight:600;text-transform:uppercase;white-space:nowrap;}
        .status-pending{background:#fef3c7;color:#92400e;border:1px solid #f59e0b;} .status-not-pending{background:#fee2e2;color:#b91c1c;border:1px solid #ef4444;}
        .status-promoted{background:#dcfce7;color:#166534;border:1px solid #22c55e;}
        .award-badge{display:inline-flex;align-items:center;gap:5px;padding:5px 12px;border-radius:20px;font-size:0.85rem;font-weight:600;white-space:nowrap;}
        .award-yes{background:#dcfce7;color:#166534;border:1px solid #22c55e;}
        .award-no{background:#f1f5f9;color:#64748b;border:1px solid #cbd5e1;}
        .upload-info{font-size:0.9rem;color:var(--text-light);font-style:italic;}
        .empty-state{text-align:center;padding:50px 20px;color:var(--text-light);background:white;border-radius:var(--radius);box-shadow:var(--shadow);}
        .empty-state i{font-size:3.5rem;margin-bottom:20px;opacity:0.6;} .empty-state strong{display:block;font-size:1.3rem;color:var(--dark);margin:10px 0;font-weight:600;}
        .empty-state a{color:var(--primary);text-decoration:none;font-weight:500;font-size:1.1rem;margin-top:10px;display:inline-block;}
        .no-results-msg{text-align:center;padding:20px;color:var(--text-light);font-style:italic;display:none;background:var(--light);border-radius:8px;margin:10px 0;}
        .no-results-msg.visible{display:block;}
        .debug-warning{background:#fff3cd;color:#856404;padding:12px 16px;border-radius:8px;margin-bottom:15px;border-left:4px solid #ffc107;font-size:0.95rem;}
        @media(max-width:768px){body{padding-top:60px;font-size:1.2rem;}.container{padding:15px;}.page-header{flex-direction:column;align-items:flex-start;gap:12px;padding:16px 18px;}.page-header h2{font-size:1.4rem;width:100%;}.btn-back{width:100%;justify-content:center;padding:12px;font-size:1.1rem;}.stats-row{grid-template-columns:repeat(2,1fr);gap:10px;}.stat-card{padding:14px 16px;}.stat-value{font-size:1.8rem;}.stat-label{font-size:0.9rem;}.filters-row{flex-direction:column;align-items:stretch;gap:10px;}.search-box{min-width:100%;width:100%;padding:8px 14px;}.search-box input{font-size:1.15rem;padding:6px 8px;}.filter-select{min-width:100%;width:100%;padding:12px;font-size:1.1rem;}.btn-filter,.btn-clear{width:100%;padding:12px;font-size:1.1rem;}.table-container{border-radius:6px;margin-bottom:16px;}.table-wrapper{min-width:900px;}th,td{padding:12px 14px;font-size:1rem;}}
    </style>
</head>
<body>
<?php include 'ward_manager_header.php'; ?>

<div class="container">
    <div class="page-header">
        <div>
            <h2><i class="fas fa-eye"></i> View Ward Results</h2>
            <span class="ward-badge">
                <i class="fas fa-map-pin"></i> <?= htmlspecialchars($wm_ward) ?> Ward
            </span>
        </div>
        <a href="ward_manager_dashboard.php" class="btn-back"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
    </div>

    <?php if ($scope_warning): ?>
        <div class="debug-warning"><?= htmlspecialchars($scope_warning) ?></div>
    <?php endif; ?>

    <div class="stats-row">
        <div class="stat-card"><div class="stat-value"><?= number_format($total_results) ?></div><div class="stat-label">Total Results</div></div>
        <div class="stat-card"><div class="stat-value"><?= $schools_count ?></div><div class="stat-label">Schools in Ward</div></div>
        <div class="stat-card stat-pending"><div class="stat-value"><?= $pending_count ?></div><div class="stat-label">Pending Review</div></div>
        <div class="stat-card stat-passed"><div class="stat-value"><?= $passed_count ?></div><div class="stat-label">Passed (≥<?= PASS_THRESHOLD ?>%)</div></div>
    </div>

    <div class="filters-bar">
        <form method="GET" id="filterForm">
            <div class="filters-row">
                <div class="search-box">
                    <i class="fas fa-magnifying-glass"></i>
                    <input type="text" name="results_search" id="liveSearch" placeholder="Search student/school/talent..." value="<?= htmlspecialchars($_GET['results_search'] ?? '') ?>" autocomplete="off" aria-label="Search results">
                    <i class="fas fa-spinner fa-spin loading" id="searchLoading"></i>
                </div>
                <select name="school_filter" id="schoolFilter" class="filter-select" aria-label="Filter by school">
                    <option value=""> All Schools</option>
                    <?php foreach($available_schools as $sch): ?>
                        <option value="<?= htmlspecialchars($sch['school_id']) ?>" <?= ($_GET['school_filter'] ?? '') === $sch['school_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sch['school_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select name="talent_filter" id="talentFilter" class="filter-select" aria-label="Filter by talent">
                    <option value=""> All Talents</option>
                    <?php foreach($available_talents as $tal): ?>
                        <option value="<?= htmlspecialchars($tal) ?>" <?= ($_GET['talent_filter'] ?? '') === $tal ? 'selected' : '' ?>>
                            <?= htmlspecialchars($tal) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select name="status_filter" id="statusFilter" class="filter-select" aria-label="Filter by status">
                    <option value="">All Status</option>
                    <option value="Pending" <?= ($_GET['status_filter'] ?? '') === 'Pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="Promoted" <?= ($_GET['status_filter'] ?? '') === 'Promoted' ? 'selected' : '' ?>>Promoted</option>
                    <option value="Not Pending" <?= ($_GET['status_filter'] ?? '') === 'Not Pending' ? 'selected' : '' ?>>Not Pending</option>
                </select>
                <?php if(!empty($_GET['results_search']) || !empty($_GET['school_filter']) || !empty($_GET['talent_filter']) || !empty($_GET['status_filter'])): ?>
                    <a href="?" class="btn-clear" title="Clear all filters"><i class="fas fa-xmark"></i> Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <?php if(!empty($all_results) || isset($_GET['ajax_search'])): ?>
        <div class="table-container">
            <div class="table-wrapper">
                <table role="table" aria-label="Ward assessment results">
                    <thead>
                        <tr>
                            <th>School</th>
                            <th>Student</th>
                            <th>Username</th>
                            <th>Talent</th>
                            <th>Score</th>
                            <th>Grade</th>
                            <th>GP</th>
                            <th>Remarks</th>
                            <th>Status</th>
                            <th>Award</th>
                            <th>Uploaded</th>
                        </tr>
                    </thead>
                    <tbody id="resultsBody" aria-live="polite">
                        <?php if(!empty($all_results)): foreach($all_results as $res): 
                            $gradeClass = match(strtolower(($res['grade'] ?? '')[0] ?? '')) {
                                'a' => 'grade-a', 'b' => 'grade-b', 'c' => 'grade-c', 'd' => 'grade-d', default => 'grade-f'
                            };
                            $statusClass = match($res['status'] ?? '') {
                                'Pending' => 'status-pending',
                                'Promoted' => 'status-promoted',
                                default => 'status-not-pending'
                            };
                            
                            $total_score = (int)($res['total_score'] ?? 0);
                            $uploadDate = !empty($res['uploaded_at']) ? date('M d, Y h:i A', strtotime($res['uploaded_at'])) : '—';
                            
                            $isAwarded = ($total_score >= PASS_THRESHOLD);
                            $awardText = $isAwarded ? '🏆 Awarded' : '🎖️ Not Awarded';
                            $awardClass = $isAwarded ? 'award-yes' : 'award-no';
                            
                            // Handle optional columns
                            $grade_point = isset($res['grade_point']) ? $res['grade_point'] : calculateGradePoint($res['grade'] ?? 'F');
                            $remarks = $res['remarks'] ?? generateRemarks($total_score);
                        ?>
                        <tr>
                            <td class="school-cell"><?= htmlspecialchars($res['school_name'] ?? '—') ?></td>
                            <td><span class="student-name"><?= htmlspecialchars($res['student_name'] ?? '—') ?></span></td>
                            <td><span class="username-cell"><?= htmlspecialchars($res['username'] ?? '—') ?></span></td>
                            <td><span class="talent-cell"><?= htmlspecialchars($res['talent'] ?? '—') ?></span></td>
                            <td><strong><?= $total_score ?>%</strong></td>
                            <td><span class="grade-badge <?= $gradeClass ?>"><?= htmlspecialchars($res['grade'] ?? '—') ?><span class="grade-point"><?= number_format($grade_point, 1) ?></span></span></td>
                            <td><?= number_format($grade_point, 1) ?></td>
                            <td><?= htmlspecialchars($remarks) ?></td>
                            <td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($res['status'] ?? '—') ?></span></td>
                            <td><span class="award-badge <?= $awardClass ?>"><?= $awardText ?></span></td>
                            <td class="upload-info"><?= $uploadDate ?></td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
                <div class="no-results-msg" id="noResultsMsg" role="alert">
                    <i class="fas fa-search"></i><br><br>
                    No results match "<span id="searchTerm"></span>"
                </div>
            </div>
        </div>
        <p class="results-count" id="resultsCount" style="text-align:center;color:var(--text-light);font-size:0.95rem;margin:10px 0;" aria-live="polite">
            <?= count($all_results) ?> result<?= count($all_results) !== 1 ? 's' : '' ?> found
        </p>
    <?php else: ?>
        <div class="empty-state" role="status">
            <i class="fas fa-inbox"></i><br><br>
            <strong>No uploaded ward results found</strong>
            <p><?= $scope_warning ? 'Fix session scope first.' : 'Results will appear here after teachers upload student scores for schools in your ward.' ?></p>
         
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
            clearTimeout(searchTimeout);
            searchLoading?.classList.add('active');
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
        
        let ajaxUrl = '?ajax_search=1&q=' + encodeURIComponent(query);
        if (school) ajaxUrl += '&school_filter=' + encodeURIComponent(school);
        if (talent) ajaxUrl += '&talent_filter=' + encodeURIComponent(talent);
        if (status) ajaxUrl += '&status_filter=' + encodeURIComponent(status);
        
        fetch(ajaxUrl)
            .then(response => {
                const contentType = response.headers.get('content-type');
                if (!contentType || !contentType.includes('application/json')) {
                    throw new Error('Server returned non-JSON response');
                }
                return response.json();
            })
            .then(data => {
                searchLoading?.classList.remove('active');
                if (data.success) {
                    updateTable(data.data);
                    updateResultsCount(data.count, query);
                } else {
                    console.error('Server error:', data);
                }
            })
            .catch(error => {
                console.error('🔍 Search error:', error);
                searchLoading?.classList.remove('active');
                if (resultsBody) {
                    resultsBody.innerHTML = '<tr><td colspan="11" style="text-align:center;color:#c0392b;padding:20px;">⚠️ Error loading results. Please try again.</td></tr>';
                }
            });
    }
    
    // ✅ Update table with search results
    function updateTable(results) {
        if (!resultsBody) return;
        
        if (results.length === 0) {
            resultsBody.innerHTML = '';
            noResultsMsg?.classList.add('visible');
            return;
        }
        noResultsMsg?.classList.remove('visible');
        let html = '';
        results.forEach((r, index) => {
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
        if (noResultsMsg && query && searchTermSpan) {
            searchTermSpan.textContent = query;
        }
    }
    
    // ✅ Prevent form submit on Enter (we use AJAX)
    const filterForm = document.getElementById('filterForm');
    if (filterForm && liveSearch) {
        filterForm.addEventListener('submit', function(e) {
            if (document.activeElement === liveSearch) {
                e.preventDefault();
                performLiveSearch(liveSearch.value.trim());
            }
        });
    }
    
    // ✅ Clear search on Escape key
    if (liveSearch) {
        liveSearch.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && this.value !== '') {
                this.value = '';
                // Reload without search param
                const url = new URL(window.location);
                url.searchParams.delete('results_search');
                window.location.href = url.toString();
            }
        });
    }
});
</script>
</body>
</html>