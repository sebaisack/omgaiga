<?php
session_start();
include "../component/connect.php";

// ✅ Only District Manager can access
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'district_manager') {
    header("Location: ../login/unified_login.php?role=district_manager");
    exit;
}

// ✅ Normalize session data (trim + lowercase for consistency)
$dm_region   = trim(strtolower($_SESSION['region'] ?? ''));
$dm_district = trim(strtolower($_SESSION['district'] ?? ''));
$dm_name     = $_SESSION['user_name'] ?? 'District Manager';

$school_id = $_GET['school_id'] ?? null;
$promo_success = '';
$promo_error   = '';
$undo_success  = '';
$undo_error    = '';

/* ===============================
   🔄 HANDLE UNDO PROMOTION (POST)
   =============================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'undo_promote') {
    $result_id = (int)($_POST['result_id'] ?? 0);
    $target_school = $_POST['school_id'] ?? '';
    
    // Verify ownership with normalized comparison
    $stmt = $pdo->prepare("SELECT id, region, district FROM schools WHERE school_id = ?");
    $stmt->execute([$target_school]);
    $school_check = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $school_region = trim(strtolower($school_check['region'] ?? ''));
    $school_district = trim(strtolower($school_check['district'] ?? ''));
    
    if (!$school_check || $school_region !== $dm_region || $school_district !== $dm_district) {
        error_log("Undo failed: School ownership verification failed");
        $undo_error = "❌ Access denied: Invalid school.";
    } elseif ($result_id <= 0) {
        $undo_error = "❌ Invalid result ID.";
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE results SET status = 'Pending' WHERE result_id = ? AND status = 'Promoted'");
            $stmt->execute([$result_id]);
            
            if ($stmt->rowCount() > 0) {
                $undo_success = "✅ Student status reverted to 'Pending'.";
            } else {
                $undo_error = "❌ Could not revert: Result not found or already pending.";
            }
            
            $redirect = "view_school_results.php?school_id=" . urlencode($target_school);
            if ($undo_success) $redirect .= "&undo_success=1";
            if ($undo_error) $redirect .= "&undo_error=1";
            if (!empty($_GET['results_search'])) $redirect .= "&results_search=" . urlencode($_GET['results_search']);
            if (!empty($_GET['date_from'])) $redirect .= "&date_from=" . urlencode($_GET['date_from']);
            if (!empty($_GET['date_to'])) $redirect .= "&date_to=" . urlencode($_GET['date_to']);
            
            header("Location: $redirect");
            exit;
        } catch (PDOException $e) {
            error_log("Undo promotion DB error: " . $e->getMessage());
            $undo_error = "❌ Database error: " . htmlspecialchars($e->getMessage());
        }
    }
}

/* ===============================
   📦 HANDLE PROMOTION (POST)
   =============================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'promote') {
    $selected_ids = $_POST['promote_ids'] ?? [];
    $target_school = $_POST['school_id'] ?? '';
    
    // Verify ownership with normalized comparison
    $stmt = $pdo->prepare("SELECT id, region, district FROM schools WHERE school_id = ?");
    $stmt->execute([$target_school]);
    $school_check = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $school_region = trim(strtolower($school_check['region'] ?? ''));
    $school_district = trim(strtolower($school_check['district'] ?? ''));
    
    if (!$school_check || $school_region !== $dm_region || $school_district !== $dm_district) {
        error_log("Promotion failed: School ownership verification failed");
        $promo_error = "❌ Access denied: Invalid school.";
    } elseif (empty($selected_ids)) {
        $promo_error = "❌ No students selected.";
    } else {
        try {
            $placeholders = implode(',', array_fill(0, count($selected_ids), '?'));
            $sql = "UPDATE results SET status = 'Promoted' WHERE result_id IN ($placeholders) AND status = 'Pending'";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($selected_ids);
            
            $count = $stmt->rowCount();
            $promo_success = "✅ $count student(s) successfully promoted!";
            
            $redirect = "view_school_results.php?school_id=" . urlencode($target_school) . "&promo_success=1&count=$count";
            if (!empty($_GET['results_search'])) $redirect .= "&results_search=" . urlencode($_GET['results_search']);
            if (!empty($_GET['date_from'])) $redirect .= "&date_from=" . urlencode($_GET['date_from']);
            if (!empty($_GET['date_to'])) $redirect .= "&date_to=" . urlencode($_GET['date_to']);
            
            header("Location: $redirect");
            exit;
        } catch (PDOException $e) {
            error_log("Promotion DB error: " . $e->getMessage());
            $promo_error = "❌ Database error: " . htmlspecialchars($e->getMessage());
        }
    }
}

// Show success/error messages after redirect
if (isset($_GET['promo_success'])) {
    $promo_success = "✅ " . (int)($_GET['count'] ?? 0) . " student(s) successfully promoted!";
}
if (isset($_GET['undo_success'])) {
    $undo_success = "✅ Student status reverted to 'Pending'.";
}
if (isset($_GET['undo_error']) && empty($undo_error)) {
    $undo_error = "❌ Could not revert status.";
}

/* ===============================
   📋 FETCH SCHOOL & RESULTS
   ✅ ONLY fetches students from the SPECIFIC school_id
   =============================== */
$school_results = [];
$school_info = null;

if ($school_id) {
    $stmt = $pdo->prepare("SELECT school_id, school_name, region, district FROM schools WHERE school_id = ?");
    $stmt->execute([$school_id]);
    $school_info = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($school_info) {
        // ✅ Normalize DB values for comparison
        $db_region = trim(strtolower($school_info['region'] ?? ''));
        $db_district = trim(strtolower($school_info['district'] ?? ''));
        
        // ✅ Robust access check - block if school not in manager's district
        if ($db_region !== $dm_region || $db_district !== $dm_district) {
            error_log("Access denied: School not in manager's district");
            die("Access denied: School not in your district.");
        }
    } else {
        error_log("School not found: school_id=$school_id");
        die("Access denied: School not found.");
    }
    
    // ✅ CRITICAL: Query ONLY fetches results where students.school_id = $school_id
    // This ensures NO data from other schools is ever returned
    $r_query = "SELECT r.result_id, s.student_name, s.username, s.club, r.talent_name, r.total_score, r.grade, r.status, r.uploaded_at 
                FROM results r 
                JOIN students s ON r.student_id = s.id 
                WHERE s.school_id = ?";  // ← This is the key isolation filter
    $r_params = [$school_id];
    
    $search_r = trim($_GET['results_search'] ?? '');
    $date_from = trim($_GET['date_from'] ?? '');
    $date_to   = trim($_GET['date_to'] ?? '');
    
    if ($date_from && $date_to) {
        $r_query .= " AND DATE(r.uploaded_at) BETWEEN ? AND ?";
        $r_params[] = $date_from; $r_params[] = $date_to;
    } elseif ($date_from) {
        $r_query .= " AND DATE(r.uploaded_at) >= ?";
        $r_params[] = $date_from;
    } elseif ($date_to) {
        $r_query .= " AND DATE(r.uploaded_at) <= ?";
        $r_params[] = $date_to;
    }
    
    if (!empty($search_r)) {
        $sp = "%$search_r%";
        $r_query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR r.talent_name LIKE ?)";
        $r_params[] = $sp; $r_params[] = $sp; $r_params[] = $sp;
    }
    
    $r_query .= " ORDER BY r.total_score DESC, r.status ASC, r.uploaded_at DESC";
    $stmt = $pdo->prepare($r_query);
    $stmt->execute($r_params);
    $school_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* ===============================
   🔄 AJAX LIVE SEARCH HANDLER
   ✅ Re-verifies school ownership + fetches ONLY that school's students
   =============================== */
if (isset($_GET['ajax_search']) && $_GET['ajax_search'] === '1' && $school_id) {
    header('Content-Type: application/json');
    
    // ✅ Re-verify school ownership for AJAX requests (defense in depth)
    $stmt = $pdo->prepare("SELECT region, district FROM schools WHERE school_id = ?");
    $stmt->execute([$school_id]);
    $ajax_school = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$ajax_school || 
        trim(strtolower($ajax_school['region'])) !== $dm_region || 
        trim(strtolower($ajax_school['district'])) !== $dm_district) {
        echo json_encode(['success' => false, 'error' => 'Access denied']);
        exit;
    }
    
    $search_term = trim($_GET['q'] ?? '');
    $date_from = trim($_GET['date_from'] ?? '');
    $date_to   = trim($_GET['date_to'] ?? '');
    
    // ✅ CRITICAL: WHERE s.school_id = ? ensures ONLY this school's students
    $ajax_query = "SELECT r.result_id, s.student_name, s.username, s.club, r.talent_name, r.total_score, r.grade, r.status, r.uploaded_at 
                   FROM results r 
                   JOIN students s ON r.student_id = s.id 
                   WHERE s.school_id = ?";
    $ajax_params = [$school_id];
    
    if ($date_from && $date_to) {
        $ajax_query .= " AND DATE(r.uploaded_at) BETWEEN ? AND ?";
        $ajax_params[] = $date_from; $ajax_params[] = $date_to;
    } elseif ($date_from) {
        $ajax_query .= " AND DATE(r.uploaded_at) >= ?";
        $ajax_params[] = $date_from;
    } elseif ($date_to) {
        $ajax_query .= " AND DATE(r.uploaded_at) <= ?";
        $ajax_params[] = $date_to;
    }
    
    if (!empty($search_term)) {
        $sp = "%$search_term%";
        $ajax_query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR r.talent_name LIKE ?)";
        $ajax_params[] = $sp; $ajax_params[] = $sp; $ajax_params[] = $sp;
    }
    
    $ajax_query .= " ORDER BY r.total_score DESC, r.status ASC, r.uploaded_at DESC";
    $stmt = $pdo->prepare($ajax_query);
    $stmt->execute($ajax_params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $output = [];
    foreach ($results as $r) {
        $isPending = ($r['status'] === 'Pending');
        $isPromoted = ($r['status'] === 'Promoted');
        $gradeClass = match(strtolower($r['grade'][0] ?? '')){'a'=>'grade-a','b'=>'grade-b','c'=>'grade-c','d'=>'grade-d',default=>'grade-f'};
        $statusClass = match($r['status']){'Pending'=>'status-pending','Promoted'=>'status-promoted',default=>'status-not-pending'};
        $isAwarded = ($r['total_score'] >= 50);
        $awardText = $isAwarded ? '🏆 Awarded' : '🎖️ Not Awarded';
        $awardClass = $isAwarded ? 'award-yes' : 'award-no';
        $undoBtnHtml = $isPromoted 
            ? '<button type="button" class="btn-undo" data-result-id="'.$r['result_id'].'" data-student="'.htmlspecialchars($r['student_name'], ENT_QUOTES).'"><i class="fas fa-undo"></i> Undo</button>'
            : '<span style="color:#cbd5e1;">—</span>';
        
        $output[] = [
            'result_id' => $r['result_id'],
            'student_name' => htmlspecialchars($r['student_name']),
            'username' => htmlspecialchars($r['username']),
            'club' => htmlspecialchars($r['club']),
            'talent_name' => htmlspecialchars($r['talent_name']),
            'total_score' => $r['total_score'],
            'grade' => htmlspecialchars($r['grade']),
            'grade_class' => $gradeClass,
            'status' => htmlspecialchars($r['status']),
            'status_class' => $statusClass,
            'uploaded_at' => date('M d, Y', strtotime($r['uploaded_at'])),
            'is_pending' => $isPending,
            'is_promoted' => $isPromoted,
            'checkbox_html' => $isPending ? '<input type="checkbox" name="promote_ids[]" value="'.$r['result_id'].'" class="promote-check">' : '<span style="color:#cbd5e1;">—</span>',
            'award_html' => '<span class="award-badge ' . $awardClass . '">' . $awardText . '</span>',
            'undo_btn_html' => $undoBtnHtml
        ];
    }
    
    echo json_encode(['success' => true, 'data' => $output, 'count' => count($output)]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Results - <?= htmlspecialchars($school_info['school_name'] ?? '') ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        :root { --primary:#3b82f6; --primary-dark:#1e40af; --success:#27ae60; --danger:#c0392b; --dark:#2c3e50; --light:#f8fafc; --border:#e2e8f0; --text:#334155; --text-light:#64748b; --shadow:0 2px 8px rgba(0,0,0,0.06); --radius:8px; }
        *{box-sizing:border-box;margin:0;padding:0;}
        body{font-family:'Segoe UI',Arial,sans-serif;background:#f4f6f9;margin:0;padding-top:65px;color:var(--text);line-height:1.5;}
        .container{max-width:1200px;margin:0 auto;padding:20px;}
        .page-header{background:white;padding:18px 22px;border-radius:var(--radius);margin-bottom:20px;display:flex;justify-content:space-between;align-items:center;box-shadow:var(--shadow);flex-wrap:wrap;gap:10px;}
        .btn-back{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;background:#94a3b8;color:white;border:none;border-radius:6px;cursor:pointer;font-size:0.9rem;text-decoration:none;transition:background 0.2s;}
        .btn-back:hover{background:#64748b;}
        .section-header{display:flex;justify-content:space-between;align-items:center;margin:22px 0 12px;flex-wrap:wrap;gap:12px;}
        .section-title{font-size:1.15rem;color:var(--dark);font-weight:600;display:flex;align-items:center;gap:8px;}
        .search-box{display:flex;align-items:center;background:white;border:2px solid var(--border);border-radius:25px;padding:8px 16px;min-width:200px;position:relative;}
        .search-box input{border:none;outline:none;padding:6px 8px;font-size:0.92rem;width:100%;background:transparent;color:var(--text);}
        .search-box i{margin-right:8px;color:var(--text-light);}
        .search-box .loading{position:absolute;right:12px;top:50%;transform:translateY(-50%);color:var(--primary);display:none;}
        .search-box .loading.active{display:block;}
        .date-inputs{display:flex;gap:8px;align-items:center;}.date-inputs input{padding:7px 10px;border:2px solid var(--border);border-radius:6px;font-size:0.9rem;}
        .btn-filter{padding:8px 14px;background:var(--primary);color:white;border:none;border-radius:5px;cursor:pointer;}
        .table-wrapper{background:white;border-radius:var(--radius);box-shadow:var(--shadow);overflow:hidden;margin-bottom:20px;}
        table{width:100%;border-collapse:collapse;}
        th{background:var(--dark);color:white;padding:12px 14px;text-align:left;font-weight:600;font-size:0.88rem;}
        td{padding:11px 14px;border-bottom:1px solid var(--border);font-size:0.91rem;}
        tr:hover{background:var(--light);}
        .btn-promote{padding:10px 20px;background:var(--success);color:white;border:none;border-radius:6px;cursor:pointer;font-weight:600;font-size:1rem;display:flex;align-items:center;gap:8px;}
        .btn-promote:hover:not(:disabled){box-shadow:0 4px 12px rgba(39,174,96,0.4);}
        .btn-promote:disabled{opacity:0.5;cursor:not-allowed;}
        .btn-undo{padding:6px 12px;background:#f1f5f9;color:#64748b;border:1px solid var(--border);border-radius:5px;cursor:pointer;font-size:0.8rem;display:inline-flex;align-items:center;gap:4px;transition:all 0.2s;}
        .btn-undo:hover{background:#e2e8f0;color:var(--primary);border-color:var(--primary);}
        .btn-undo i{font-size:0.75rem;}
        .grade-badge{display:inline-block;padding:3px 9px;border-radius:5px;font-weight:600;font-size:0.83rem;}
        .grade-a{background:#dcfce7;color:#166534;}.grade-b{background:#dbeafe;color:#1e40af;}.grade-c{background:#fef3c7;color:#92400e;}.grade-d{background:#fed7aa;color:#c2410c;}.grade-f{background:#fee2e2;color:#b91c1c;}
        .status-badge{display:inline-block;padding:4px 12px;border-radius:15px;font-size:0.78rem;font-weight:600;text-transform:uppercase;}
        .status-pending{background:#fef3c7;color:#92400e;}.status-not-pending{background:#fee2e2;color:#b91c1c;}.status-promoted{background:#dcfce7;color:#166534;}
        .award-badge{display:inline-block;padding:4px 12px;border-radius:15px;font-size:0.78rem;font-weight:600;}
        .award-yes{background:#dcfce7;color:#166534;}.award-no{background:#f1f5f9;color:#64748b;}
        .alert-msg{padding:12px 18px;margin-bottom:15px;border-radius:8px;font-weight:500;}
        .alert-success{background:#dcfce7;color:#166534;border-left:4px solid var(--success);}
        .alert-error{background:#fee2e2;color:#b91c1c;border-left:4px solid var(--danger);}
        .action-bar{display:flex;justify-content:space-between;align-items:center;margin:15px 0;flex-wrap:wrap;gap:10px;padding:10px;background:#f8fafc;border-radius:8px;}
        .empty-state{text-align:center;padding:35px 20px;color:var(--text-light);}
        .no-results{text-align:center;padding:20px;color:var(--text-light);font-style:italic;}
        .modal-overlay{display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);z-index:9999;align-items:center;justify-content:center;padding:20px;animation:fadeIn 0.2s ease;}
        .modal-overlay.active{display:flex;}
        @keyframes fadeIn{from{opacity:0;}to{opacity:1;}}
        .modal-box{background:white;border-radius:16px;padding:24px 28px;max-width:420px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,0.3);animation:slideUp 0.3s ease;position:relative;}
        @keyframes slideUp{from{opacity:0;transform:translateY(20px);}to{opacity:1;transform:translateY(0);}}
        .modal-header{display:flex;align-items:center;gap:12px;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid var(--border);}
        .modal-header i{font-size:1.3rem;width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;}
        .modal-header.promote i{color:var(--success);background:#dcfce7;}
        .modal-header.undo i{color:var(--primary);background:#dbeafe;}
        .modal-header h3{font-size:1.15rem;font-weight:700;color:var(--dark);margin:0;}
        .modal-body{color:var(--text);font-size:0.95rem;line-height:1.6;margin-bottom:20px;}
        .modal-body .count-highlight{display:inline-block;background:var(--light);padding:4px 12px;border-radius:6px;font-weight:700;color:var(--primary);margin:8px 0;}
        .modal-body .student-name{display:inline-block;background:var(--light);padding:4px 12px;border-radius:6px;font-weight:600;color:var(--dark);margin:8px 0;}
        .modal-body .warning-text{color:var(--danger);font-weight:500;margin-top:8px;font-size:0.9rem;}
        .modal-footer{display:flex;gap:12px;justify-content:flex-end;}
        .modal-btn{padding:10px 24px;border-radius:10px;font-size:0.95rem;font-weight:600;cursor:pointer;transition:all 0.2s ease;border:none;}
        .modal-btn.cancel{background:var(--light);color:var(--text);}
        .modal-btn.cancel:hover{background:var(--border);}
        .modal-btn.confirm{background:var(--success);color:white;}
        .modal-btn.confirm:hover{background:#219a52;transform:translateY(-1px);box-shadow:0 4px 12px rgba(39,174,96,0.4);}
        .modal-btn.undo-confirm{background:var(--primary);color:white;}
        .modal-btn.undo-confirm:hover{background:var(--primary-dark);transform:translateY(-1px);box-shadow:0 4px 12px rgba(59,130,246,0.4);}
        .modal-close{position:absolute;top:12px;right:12px;background:none;border:none;font-size:1.3rem;color:var(--text-light);cursor:pointer;padding:4px;border-radius:6px;transition:color 0.2s;line-height:1;}
        .modal-close:hover{color:var(--danger);background:#fee2e2;}
        @media(max-width:768px){
            .page-header{flex-direction:column;text-align:center;}
            .section-header{flex-direction:column;align-items:flex-start;}
            .search-box,.date-inputs{min-width:100%;width:100%;}
            table{font-size:0.85rem;min-width:650px;display:block;overflow-x:auto;}
            .modal-box{padding:20px 24px;width:95%;}
            .modal-footer{flex-direction:column-reverse;}
            .modal-btn{width:100%;}
        }
    </style>
</head>
<body>
<?php include 'district_manager_header.php'; ?>
<div class="container">
    <div class="page-header">
        <div><h2><i class="fas fa-clipboard-list"></i> <?= htmlspecialchars($school_info['school_name'] ?? 'Select a School') ?></h2></div>
        <a href="district_manager_dashboard.php" class="btn-back"><i class="fas fa-arrow-left"></i> Back to Schools</a>
    </div>

    <?php if($promo_success): ?><div class="alert-msg alert-success"><i class="fas fa-check-circle"></i> <?= $promo_success ?></div><?php endif; ?>
    <?php if($promo_error): ?><div class="alert-msg alert-error"><i class="fas fa-exclamation-circle"></i> <?= $promo_error ?></div><?php endif; ?>
    <?php if($undo_success): ?><div class="alert-msg alert-success"><i class="fas fa-undo"></i> <?= $undo_success ?></div><?php endif; ?>
    <?php if($undo_error): ?><div class="alert-msg alert-error"><i class="fas fa-exclamation-circle"></i> <?= $undo_error ?></div><?php endif; ?>

    <?php if($school_info): ?>
        <form method="GET" style="margin-bottom:20px;" id="searchForm">
            <input type="hidden" name="school_id" value="<?= htmlspecialchars($school_id) ?>">
            <div class="section-header">
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;width:100%;">
                    <div class="search-box" style="flex:1;min-width:200px;">
                        <i class="fas fa-search" style="margin-right:8px;color:var(--text-light);"></i>
                        <input type="text" name="results_search" id="liveSearch" placeholder="Search by name or username..." value="<?= htmlspecialchars($_GET['results_search'] ?? '') ?>" autocomplete="off">
                        <i class="fas fa-spinner fa-spin loading" id="searchLoading"></i>
                    </div>
                    <div class="date-inputs">
                        <input type="date" name="date_from" id="dateFrom" value="<?= htmlspecialchars($_GET['date_from'] ?? '') ?>">
                        <span style="color:var(--text-light);">to</span>
                        <input type="date" name="date_to" id="dateTo" value="<?= htmlspecialchars($_GET['date_to'] ?? '') ?>">
                    </div>
                    <button type="submit" class="btn-filter">Filter</button>
                    <?php if(!empty($_GET['results_search']) || !empty($_GET['date_from'])): ?>
                        <a href="?school_id=<?= htmlspecialchars($school_id) ?>" class="btn-back" style="padding:8px 12px;font-size:0.85rem;">Clear</a>
                    <?php endif; ?>
                </div>
            </div>
        </form>

        <?php if(!empty($school_results) || !empty($_GET['results_search'])): ?>
            <form method="POST" id="promoteForm">
                <input type="hidden" name="action" value="promote">
                <input type="hidden" name="school_id" value="<?= htmlspecialchars($school_id) ?>">
                <div class="action-bar">
                    <label style="display:flex;align-items:center;gap:6px;font-weight:500;cursor:pointer;">
                        <input type="checkbox" id="selectAllPending"> Select All Pending
                    </label>
                    <button type="button" class="btn-promote" id="promoteBtn" disabled>
                        <i class="fas fa-check-circle"></i> Promote Selected (<span id="selCount">0</span>)
                    </button>
                </div>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th style="width:45px;text-align:center;"><input type="checkbox" id="selectAllMain"></th>
                                <th>Student</th>
                                <th>Username</th>
                                <th>Club</th>
                                <th>Talent</th>
                                <th>Score</th>
                                <th>Grade</th>
                                <th>Status</th>
                                <th>Awards</th>
                                <th style="width:90px;text-align:center;">Undo</th>
                            </tr>
                        </thead>
                        <tbody id="resultsBody">
                            <?php $pendingCount = 0; foreach($school_results as $r): 
                                $isPending = ($r['status'] === 'Pending');
                                $isPromoted = ($r['status'] === 'Promoted');
                                if($isPending) $pendingCount++;
                                $gradeClass = match(strtolower($r['grade'][0] ?? '')){'a'=>'grade-a','b'=>'grade-b','c'=>'grade-c','d'=>'grade-d',default=>'grade-f'};
                                $statusClass = match($r['status']){'Pending'=>'status-pending','Promoted'=>'status-promoted',default=>'status-not-pending'};
                                $isAwarded = ($r['total_score'] >= 50);
                                $awardText = $isAwarded ? '🏆 Awarded' : '🎖️ Not Awarded';
                                $awardClass = $isAwarded ? 'award-yes' : 'award-no';
                            ?>
                            <tr>
                                <td style="text-align:center;">
                                    <?php if($isPending): ?>
                                        <input type="checkbox" name="promote_ids[]" value="<?= $r['result_id'] ?>" class="promote-check">
                                    <?php else: ?>
                                        <span style="color:#cbd5e1;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><strong><?= htmlspecialchars($r['student_name']) ?></strong></td>
                                <td style="font-family:monospace;color:#2563eb"><?= htmlspecialchars($r['username']) ?></td>
                                <td><?= htmlspecialchars($r['club']) ?></td>
                                <td><?= htmlspecialchars($r['talent_name']) ?></td>
                                <td><strong><?= $r['total_score'] ?>%</strong></td>
                                <td><span class="grade-badge <?= $gradeClass ?>"><?= htmlspecialchars($r['grade']) ?></span></td>
                                <td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($r['status']) ?></span></td>
                                <td><span class="award-badge <?= $awardClass ?>"><?= $awardText ?></span></td>
                                <td style="text-align:center;">
                                    <?php if($isPromoted): ?>
                                        <button type="button" class="btn-undo" 
                                                data-result-id="<?= (int)$r['result_id'] ?>" 
                                                data-student="<?= htmlspecialchars($r['student_name'], ENT_QUOTES) ?>">
                                            <i class="fas fa-undo"></i> Undo
                                        </button>
                                    <?php else: ?>
                                        <span style="color:#cbd5e1;">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div id="noResults" class="no-results" style="display:none;">
                        <i class="fas fa-search"></i><br><br>
                        No students match "<?= htmlspecialchars($_GET['results_search'] ?? '') ?>"
                    </div>
                </div>
                <?php if($pendingCount === 0 && empty($_GET['results_search'])): ?>
                    <div style="text-align:center;padding:15px;color:var(--text-light);">
                        <i class="fas fa-info-circle"></i> No pending students to promote.
                    </div>
                <?php endif; ?>
            </form>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-clipboard-list"></i><br><br>
                <strong>No results found</strong><br>
                <?php if(!empty($_GET['results_search']) || !empty($_GET['date_from'])): ?>
                    Try adjusting filters, or <a href="?school_id=<?= htmlspecialchars($school_id) ?>" style="color:var(--primary);">clear all</a>.
                <?php else: ?>
                    No assessments uploaded yet.
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-exclamation-triangle"></i><br><br>
            <strong>Invalid School</strong><br>
            <a href="district_manager_dashboard.php" class="btn-back" style="margin-top:10px;">Back to Dashboard</a>
        </div>
    <?php endif; ?>
</div>

<!-- PROMOTION MODAL -->
<div class="modal-overlay" id="promoteModal" role="dialog" aria-modal="true" aria-hidden="true">
    <div class="modal-box">
        <button class="modal-close" id="promoteModalClose" aria-label="Close">&times;</button>
        <div class="modal-header promote"><i class="fas fa-check-circle"></i><h3>Confirm Promotion</h3></div>
        <div class="modal-body">
            <p>Are you sure you want to promote the selected students?</p>
            <div class="count-highlight"><span id="modalPromoteCount">0</span> student(s) will be marked as "Promoted"</div>
            <p class="warning-text">⚠️ This action cannot be undone.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="modal-btn cancel" id="promoteModalCancel">Cancel</button>
            <button type="button" class="modal-btn confirm" id="promoteModalConfirm">Yes, Promote</button>
        </div>
    </div>
</div>

<!-- UNDO MODAL -->
<div class="modal-overlay" id="undoModal" role="dialog" aria-modal="true" aria-hidden="true">
    <div class="modal-box">
        <button class="modal-close" id="undoModalClose" aria-label="Close">&times;</button>
        <div class="modal-header undo"><i class="fas fa-undo"></i><h3>Revert Promotion</h3></div>
        <div class="modal-body">
            <p>Revert this student's status back to "Pending"?</p>
            <div class="student-name" id="undoStudentName">Student Name</div>
            <p class="warning-text">⚠️ The student will need to be promoted again if needed.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="modal-btn cancel" id="undoModalCancel">Cancel</button>
            <button type="button" class="modal-btn undo-confirm" id="undoModalConfirm">Yes, Revert</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const promoteForm = document.getElementById('promoteForm');
    const promoteBtn = document.getElementById('promoteBtn');
    const selCount = document.getElementById('selCount');
    const checkboxes = document.querySelectorAll('.promote-check');
    const selectAllMain = document.getElementById('selectAllMain');
    const selectAllPending = document.getElementById('selectAllPending');
    const liveSearch = document.getElementById('liveSearch');
    const searchLoading = document.getElementById('searchLoading');
    const resultsBody = document.getElementById('resultsBody');
    const noResults = document.getElementById('noResults');
    const dateFrom = document.getElementById('dateFrom');
    const dateTo = document.getElementById('dateTo');
    const schoolId = document.querySelector('input[name="school_id"]').value;
    const promoteModal = document.getElementById('promoteModal');
    const promoteModalClose = document.getElementById('promoteModalClose');
    const promoteModalCancel = document.getElementById('promoteModalCancel');
    const promoteModalConfirm = document.getElementById('promoteModalConfirm');
    const modalPromoteCount = document.getElementById('modalPromoteCount');
    const undoModal = document.getElementById('undoModal');
    const undoModalClose = document.getElementById('undoModalClose');
    const undoModalCancel = document.getElementById('undoModalCancel');
    const undoModalConfirm = document.getElementById('undoModalConfirm');
    const undoStudentName = document.getElementById('undoStudentName');
    
    function updateCount() {
        const checked = document.querySelectorAll('.promote-check:checked').length;
        selCount.textContent = checked;
        promoteBtn.disabled = (checked === 0);
    }
    
    document.querySelectorAll('.promote-check').forEach(cb => cb.addEventListener('change', updateCount));
    if(selectAllPending) selectAllPending.addEventListener('change', function(e) {
        document.querySelectorAll('.promote-check').forEach(cb => cb.checked = e.target.checked);
        updateCount();
    });
    if(selectAllMain) selectAllMain.addEventListener('change', function(e) {
        document.querySelectorAll('.promote-check').forEach(cb => cb.checked = e.target.checked);
        updateCount();
    });
    
    if(promoteBtn && promoteModal) {
        promoteBtn.addEventListener('click', function(e) {
            e.preventDefault();
            const checked = document.querySelectorAll('.promote-check:checked').length;
            if(checked === 0) { alert('⚠️ Please select at least one pending student.'); return; }
            modalPromoteCount.textContent = checked;
            promoteModal.classList.add('active');
            promoteModal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        });
    }
    
    function closePromoteModal() {
        promoteModal.classList.remove('active');
        promoteModal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }
    if(promoteModalClose) promoteModalClose.addEventListener('click', closePromoteModal);
    if(promoteModalCancel) promoteModalCancel.addEventListener('click', closePromoteModal);
    if(promoteModal) promoteModal.addEventListener('click', function(e) { if(e.target === promoteModal) closePromoteModal(); });
    document.addEventListener('keydown', function(e) { if(e.key === 'Escape' && promoteModal.classList.contains('active')) closePromoteModal(); });
    if(promoteModalConfirm && promoteForm) promoteModalConfirm.addEventListener('click', function() { closePromoteModal(); promoteForm.submit(); });
    
    let undoResultId = null;
    let undoSchoolId = schoolId;
    document.querySelectorAll('.btn-undo').forEach(btn => {
        btn.addEventListener('click', function() {
            undoResultId = this.getAttribute('data-result-id');
            const studentName = this.getAttribute('data-student');
            undoStudentName.textContent = studentName;
            undoModal.classList.add('active');
            undoModal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        });
    });
    
    function closeUndoModal() {
        undoModal.classList.remove('active');
        undoModal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        undoResultId = null;
    }
    if(undoModalClose) undoModalClose.addEventListener('click', closeUndoModal);
    if(undoModalCancel) undoModalCancel.addEventListener('click', closeUndoModal);
    if(undoModal) undoModal.addEventListener('click', function(e) { if(e.target === undoModal) closeUndoModal(); });
    document.addEventListener('keydown', function(e) { if(e.key === 'Escape' && undoModal.classList.contains('active')) closeUndoModal(); });
    
    if(undoModalConfirm) {
        undoModalConfirm.addEventListener('click', function() {
            if(undoResultId) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = window.location.href.split('?')[0];
                const actionInput = document.createElement('input');
                actionInput.type = 'hidden'; actionInput.name = 'action'; actionInput.value = 'undo_promote';
                const resultInput = document.createElement('input');
                resultInput.type = 'hidden'; resultInput.name = 'result_id'; resultInput.value = undoResultId;
                const schoolInput = document.createElement('input');
                schoolInput.type = 'hidden'; schoolInput.name = 'school_id'; schoolInput.value = undoSchoolId;
                form.appendChild(actionInput); form.appendChild(resultInput); form.appendChild(schoolInput);
                document.body.appendChild(form); form.submit();
            }
            closeUndoModal();
        });
    }
    
    let searchTimeout;
    if(liveSearch) {
        liveSearch.addEventListener('input', function(e) {
            const query = e.target.value.trim();
            const dateFromVal = dateFrom ? dateFrom.value : '';
            const dateToVal = dateTo ? dateTo.value : '';
            clearTimeout(searchTimeout);
            searchLoading.classList.add('active');
            searchTimeout = setTimeout(function() {
                if (query === '' && dateFromVal === '' && dateToVal === '') {
                    window.location.href = '?school_id=' + encodeURIComponent(schoolId);
                    return;
                }
                let ajaxUrl = '?ajax_search=1&school_id=' + encodeURIComponent(schoolId);
                if (query) ajaxUrl += '&q=' + encodeURIComponent(query);
                if (dateFromVal) ajaxUrl += '&date_from=' + encodeURIComponent(dateFromVal);
                if (dateToVal) ajaxUrl += '&date_to=' + encodeURIComponent(dateToVal);
                fetch(ajaxUrl).then(response => response.json()).then(data => {
                    searchLoading.classList.remove('active');
                    if (data.success) { updateResultsTable(data.data); updateCheckboxes(); updateUndoButtons(); updateCount(); }
                }).catch(error => { console.error('🔍 Search error:', error); searchLoading.classList.remove('active'); });
            }, 300);
        });
    }
    
    function updateResultsTable(results) {
        if (results.length === 0) { resultsBody.innerHTML = ''; noResults.style.display = 'block'; return; }
        noResults.style.display = 'none';
        let html = '';
        results.forEach(r => {
            html += `<tr>
                <td style="text-align:center;">${r.checkbox_html}</td>
                <td><strong>${r.student_name}</strong></td>
                <td style="font-family:monospace;color:#2563eb">${r.username}</td>
                <td>${r.club}</td>
                <td>${r.talent_name}</td>
                <td><strong>${r.total_score}%</strong></td>
                <td><span class="grade-badge ${r.grade_class}">${r.grade}</span></td>
                <td><span class="status-badge ${r.status_class}">${r.status}</span></td>
                <td>${r.award_html}</td>
                <td style="text-align:center;">${r.undo_btn_html}</td>
            </tr>`;
        });
        resultsBody.innerHTML = html;
    }
    
    function updateCheckboxes() { document.querySelectorAll('.promote-check').forEach(cb => cb.addEventListener('change', updateCount)); }
    function updateUndoButtons() {
        document.querySelectorAll('.btn-undo').forEach(btn => {
            btn.addEventListener('click', function() {
                undoResultId = this.getAttribute('data-result-id');
                const studentName = this.getAttribute('data-student');
                undoStudentName.textContent = studentName;
                undoModal.classList.add('active');
                undoModal.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
            });
        });
    }
    
    if(dateFrom) dateFrom.addEventListener('change', triggerLiveSearch);
    if(dateTo) dateTo.addEventListener('change', triggerLiveSearch);
    function triggerLiveSearch() { if(liveSearch && liveSearch.value.trim() !== '') liveSearch.dispatchEvent(new Event('input')); }
    updateCount();
});
</script>
</body>
</html>