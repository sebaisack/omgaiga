<?php
session_start();
include "../component/connect.php";

// ✅ SECURITY FIX: Standardized authentication check (matches what login.php sets)
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'district_manager') {
    header("Location: /talent_in_school/login/unified_login.php?role=district_manager");
    exit;
}

// 🔐 SECURITY FIX: Use standardized session keys
$dm_region   = $_SESSION['region'] ?? '';
$dm_district = $_SESSION['district'] ?? '';
$dm_name     = $_SESSION['user_name'] ?? 'District Manager';

$messages = [];
define('PASS_THRESHOLD', 50);

// Helper functions
function getStatus($marks) { 
    return ($marks >= PASS_THRESHOLD) ? 'Pending' : 'Not Pending'; 
}
function getGrade($marks) {
    if ($marks >= 90) return 'A+'; 
    elseif ($marks >= 75) return 'A'; 
    elseif ($marks >= 60) return 'B+';
    elseif ($marks >= 50) return 'B'; 
    elseif ($marks >= 40) return 'C'; 
    elseif ($marks >= 30) return 'D';
    elseif ($marks >= 20) return 'E'; 
    else return 'F';
}
function getGradePoint($grade) {
    return match($grade) { 
        'A+' => 1.0, 'A' => 1.5, 'B+' => 2.0, 'B' => 2.5, 
        'C' => 3.0, 'D' => 3.5, 'E' => 4.0, 
        default => 4.5 
    };
}
function getRemark($grade) {
    return match($grade) { 
        'A+' => 'Excellent', 'A' => 'Very Good', 'B+' => 'Good', 
        'B' => 'Satisfactory', 'C' => 'Fair', 'D' => 'Poor', 
        'E' => 'Unsatisfactory', 'F' => 'Failure', 
        default => '' 
    };
}

/* ========================================
   📥 HANDLE FORM SUBMISSION -> district_result TABLE
   ======================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['submit_results']) || isset($_POST['submit_results_backup']))) {
    $results = $_POST['results'] ?? [];
    
    if (empty($results)) {
        $messages[] = ["type" => "error", "text" => "⚠️ No student data received for upload."];
    } else {
        $success_count = 0; 
        $error_count = 0; 
        $skipped_count = 0; 
        $validation_errors = [];
        
        foreach ($results as $student_id => $data) {
            $marks_raw = $data['marks'] ?? '';
            
            // Skip empty marks
            if ($marks_raw === '' || $marks_raw === null) { 
                $skipped_count++; 
                continue; 
            }
            
            // Validate marks
            $marks = filter_var($marks_raw, FILTER_VALIDATE_INT);
            if ($marks === false || $marks < 0 || $marks > 100) { 
                $validation_errors[] = "Student #{$student_id}: Invalid mark '{$marks_raw}'"; 
                $error_count++; 
                continue; 
            }
            
            // Get form data
            $talent = trim($data['talent'] ?? ''); 
            $club_name = trim($data['club_name'] ?? ''); 
            $school_id = trim($data['school_id'] ?? '');
            
            // 🔐 Verify school belongs to this manager's region/district
            $verifyStmt = $pdo->prepare("SELECT school_id FROM schools WHERE school_id = ? AND region = ? AND district = ?");
            $verifyStmt->execute([$school_id, $dm_region, $dm_district]);
            if ($verifyStmt->fetch() === false) { 
                $validation_errors[] = "School ID {$school_id} not in your authorized district"; 
                $error_count++; 
                continue; 
            }
            
            // Calculate derived values
            $grade = getGrade($marks); 
            $status = getStatus($marks); 
            $grade_point = (float)getGradePoint($grade); 
            $remark_text = getRemark($grade);
            
            try {
                // Check if result already exists
                $check = $pdo->prepare("SELECT id FROM district_result WHERE student_id = ? AND talent_name = ?");
                $check->execute([(int)$student_id, $talent]); 
                $exists = $check->fetch();
                
                // ✅ FIXED: Removed all club_id references
                if ($exists) {
                    // UPDATE existing record (without club_id)
                    $stmt = $pdo->prepare("
                        UPDATE district_result 
                        SET total_score = ?, 
                            grade = ?, 
                            grade_point = ?, 
                            status = ?, 
                            remarks = ?, 
                            uploaded_by = ?, 
                            updated_at = NOW() 
                        WHERE student_id = ? AND talent_name = ?
                    ");
                    $stmt->execute([
                        (int)$marks, 
                        $grade, 
                        $grade_point, 
                        $status, 
                        $remark_text, 
                        $dm_name, 
                        (int)$student_id, 
                        $talent
                    ]);
                } else {
                    // INSERT new record (without club_id)
                    $stmt = $pdo->prepare("
                        INSERT INTO district_result (
                            student_id, 
                            talent_name, 
                            total_score, 
                            grade, 
                            grade_point, 
                            status, 
                            remarks, 
                            uploaded_by, 
                            uploaded_at
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([
                        (int)$student_id, 
                        $talent, 
                        (int)$marks, 
                        $grade, 
                        $grade_point, 
                        $status, 
                        $remark_text, 
                        $dm_name
                    ]);
                }
                $success_count++;
                
            } catch (PDOException $e) { 
                $validation_errors[] = "Student #{$student_id} DB Error: " . htmlspecialchars($e->getMessage()); 
                $error_count++; 
            }
        }
        
        // Build summary message
        $summary_parts = [];
        if ($success_count > 0) $summary_parts[] = "$success_count result(s) uploaded successfully";
        if ($skipped_count > 0) $summary_parts[] = "$skipped_count skipped (empty)";
        if ($error_count > 0) $summary_parts[] = "$error_count failed validation";
        
        if (!empty($summary_parts)) { 
            $msg_type = ($error_count > 0 && $success_count === 0) ? 'error' : 'success'; 
            $messages[] = [
                "type" => $msg_type, 
                "text" => ($msg_type === 'error' ? '⚠️ ' : '✅ ') . implode(", ", $summary_parts) . "!"
            ]; 
        }
        
        // Show individual errors
        if (!empty($validation_errors)) { 
            foreach ($validation_errors as $err) {
                $messages[] = ["type" => "error", "text" => "🐛 " . $err]; 
            }
        }
    }
}

/* ===============================
   📋 FETCH ALL PROMOTED STUDENTS
   =============================== */
$all_students = [];

// Fetch unique schools for filter dropdown
$schools_stmt = $pdo->prepare("
    SELECT DISTINCT sch.school_id, sch.school_name 
    FROM schools sch 
    JOIN students s ON sch.school_id = s.school_id 
    JOIN results r ON s.id = r.student_id AND s.talent = r.talent_name 
    WHERE sch.region = ? AND sch.district = ? AND r.status = 'Promoted' 
    ORDER BY sch.school_name ASC
");
$schools_stmt->execute([$dm_region, $dm_district]); 
$available_schools = $schools_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch unique clubs for filter dropdown
$clubs_stmt = $pdo->prepare("
    SELECT DISTINCT s.club 
    FROM students s 
    JOIN schools sch ON s.school_id = sch.school_id 
    JOIN results r ON s.id = r.student_id AND s.talent = r.talent_name 
    WHERE sch.region = ? AND sch.district = ? AND r.status = 'Promoted' 
    AND s.club IS NOT NULL AND s.club != '' 
    ORDER BY s.club ASC
");
$clubs_stmt->execute([$dm_region, $dm_district]); 
$available_clubs = $clubs_stmt->fetchAll(PDO::FETCH_COLUMN);

// Fetch unique talents for filter dropdown
$talents_stmt = $pdo->prepare("
    SELECT DISTINCT s.talent 
    FROM students s 
    JOIN schools sch ON s.school_id = sch.school_id 
    JOIN results r ON s.id = r.student_id AND s.talent = r.talent_name 
    WHERE sch.region = ? AND sch.district = ? AND r.status = 'Promoted' 
    AND s.talent IS NOT NULL AND s.talent != '' 
    ORDER BY s.talent ASC
");
$talents_stmt->execute([$dm_region, $dm_district]); 
$available_talents = $talents_stmt->fetchAll(PDO::FETCH_COLUMN);

// Build main query for student list
$s_query = "
    SELECT s.id, s.student_name, s.username, s.club, s.standard, s.talent, 
           sch.school_id, sch.school_name, 
           r.total_score, r.grade, r.remarks, r.grade_point 
    FROM students s 
    JOIN schools sch ON s.school_id = sch.school_id 
    JOIN results r ON s.id = r.student_id AND s.talent = r.talent_name 
    WHERE sch.region = ? AND sch.district = ? AND r.status = 'Promoted'
";
$s_params = [$dm_region, $dm_district];

// Apply filters
$school_filter = trim($_GET['school_filter'] ?? ''); 
$club_filter = trim($_GET['club_filter'] ?? ''); 
$talent_filter = trim($_GET['talent_filter'] ?? ''); 
$search_r = trim($_GET['results_search'] ?? '');

if (!empty($school_filter)) { 
    $s_query .= " AND sch.school_id = ?"; 
    $s_params[] = $school_filter; 
}
if (!empty($club_filter)) { 
    $s_query .= " AND s.club = ?"; 
    $s_params[] = $club_filter; 
}
if (!empty($talent_filter)) { 
    $s_query .= " AND s.talent = ?"; 
    $s_params[] = $talent_filter; 
}
if (!empty($search_r)) { 
    $sp = "%$search_r%"; 
    $s_query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR s.talent LIKE ? OR sch.school_name LIKE ?)"; 
    $s_params = array_merge($s_params, [$sp, $sp, $sp, $sp]); 
}

$s_query .= " ORDER BY sch.school_name ASC, s.student_name ASC";
$stmt = $pdo->prepare($s_query); 
$stmt->execute($s_params); 
$all_students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate stats
$total_students = count($all_students); 
$schools_count = count(array_unique(array_column($all_students, 'school_id')));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>District Results - <?= htmlspecialchars($dm_district) ?></title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        :root {
            --primary: #3498db;
            --primary-dark: #2980b9;
            --success: #166534;
            --success-light: #22c55e;
            --warning: #92400e;
            --warning-light: #f59e0b;
            --info: #1e40af;
            --info-light: #3b82f6;
            --purple: #7e22ce;
            --danger: #ef4444;
            --text-dark: #1e293b;
            --text-medium: #334155;
            --text-light: #64748b;
            --text-muted: #94a3b8;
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
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--bg-light);
            color: var(--text-dark);
            line-height: 1.6;
            min-height: 100vh;
        }
        .container {
            padding: 20px;
            transition: margin-left 0.3s ease;
            max-width: 1600px;
            margin: 0 auto;
        }
        @media (min-width: 993px) {
            body.sidebar-active .container { margin-left: var(--sidebar-width); }
        }
        @media (max-width: 992px) {
            .container { margin-left: 0 !important; }
        }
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
        .page-header h2 {
            font-size: 1.6rem;
            font-weight: 600;
            color: var(--text-dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .page-header h2 i { color: var(--primary); }
        .page-header p {
            color: var(--text-light);
            font-size: 0.95rem;
            margin-top: 4px;
        }
        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 10px 18px;
            background: var(--bg-white);
            color: var(--text-medium);
            text-decoration: none;
            border-radius: 8px;
            font-weight: 500;
            border: 1px solid var(--border);
            transition: var(--transition);
            font-size: 0.9rem;
        }
        .btn-back:hover {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
            transform: translateY(-2px);
        }
        .message {
            padding: 14px 20px;
            border-radius: 10px;
            margin-bottom: 16px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: slideDown 0.3s ease;
        }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .message.success {
            background: #dcfce7;
            color: var(--success);
            border: 1px solid #86efac;
        }
        .message.error {
            background: #fee2e2;
            color: var(--danger);
            border: 1px solid #fca5a5;
        }
        .message i { font-size: 1.1rem; }
        .upload-section {
            display: flex;
            gap: 12px;
            margin: 20px 0;
            flex-wrap: wrap;
        }
        .btn-view, .btn-upload {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 22px;
            border-radius: 10px;
            font-size: 0.95rem;
            font-weight: 600;
            text-decoration: none;
            border: none;
            cursor: pointer;
            transition: var(--transition);
        }
        .btn-view {
            background: var(--bg-white);
            color: var(--text-medium);
            border: 1px solid var(--border);
        }
        .btn-view:hover {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
            transform: translateY(-2px);
        }
        .btn-upload {
            background: linear-gradient(135deg, var(--success), var(--success-light));
            color: white;
        }
        .btn-upload:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(22, 101, 52, 0.4);
        }
        .btn-upload:active { transform: translateY(0); }
        .stats-row {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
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
        .stat-value {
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
        .filters-bar {
            background: var(--bg-white);
            border-radius: var(--radius);
            padding: 16px 20px;
            margin-bottom: 16px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
        }
        .filters-row {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        .search-box {
            display: flex;
            align-items: center;
            background: var(--bg-light);
            border: 2px solid var(--border);
            border-radius: 10px;
            padding: 8px 14px;
            transition: var(--transition);
            min-width: 220px;
            flex: 1;
        }
        .search-box:focus-within {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.15);
        }
        .search-box i { color: var(--text-light); margin-right: 8px; }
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
        .search-box .loading {
            display: none;
            color: var(--primary);
            margin-left: 8px;
            animation: spin 1s linear infinite;
        }
        .search-box .loading.active { display: inline-block; }
        @keyframes spin { 100% { transform: rotate(360deg); } }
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
        .btn-filter {
            padding: 10px 18px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 500;
            cursor: pointer;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-filter:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }
        .btn-clear {
            padding: 10px 18px;
            background: var(--bg-light);
            color: var(--text-medium);
            border: 1px solid var(--border);
            border-radius: 8px;
            font-weight: 500;
            text-decoration: none;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-clear:hover {
            background: #e2e8f0;
            color: var(--danger);
            border-color: var(--danger);
        }
        .legend-row {
            display: flex;
            gap: 20px;
            margin: 16px 0;
            flex-wrap: wrap;
            font-size: 0.9rem;
        }
        .legend-item {
            display: flex;
            align-items: center;
            gap: 6px;
            color: var(--text-medium);
        }
        .legend-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            display: inline-block;
        }
        .legend-dot.dot-not-pending { background: #fee2e2; border: 2px solid #fca5a5; }
        .legend-dot.dot-pending { background: #fef3c7; border: 2px solid #fcd34d; }
        .legend-dot.dot-promoted { background: #dcfce7; border: 2px solid #86efac; }
        .table-container {
            background: var(--bg-white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            overflow: hidden;
            position: relative;
        }
        .table-container.scrolled::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 30px;
            background: linear-gradient(90deg, rgba(255,255,255,0.9), transparent);
            pointer-events: none;
            z-index: 5;
        }
        .table-wrapper { overflow-x: auto; }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
            min-width: 900px;
        }
        thead {
            background: linear-gradient(135deg, #f1f5f9, #e2e8f0);
            position: sticky;
            top: 0;
            z-index: 10;
        }
        th {
            padding: 14px 12px;
            text-align: left;
            font-weight: 600;
            color: var(--text-medium);
            border-bottom: 2px solid var(--border);
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }
        td {
            padding: 12px 10px;
            border-bottom: 1px solid var(--border);
            color: var(--text-medium);
            vertical-align: middle;
        }
        tbody tr { transition: var(--transition); }
        tbody tr:hover { background: #f8fafc; }
        tbody tr:last-child td { border-bottom: none; }
        tbody tr.filtered { display: none; }
        tbody tr.highlight-match {
            background: #fffbeb !important;
            animation: pulse 0.3s ease;
        }
        @keyframes pulse {
            0% { background: #fffbeb; }
            50% { background: #fef3c7; }
            100% { background: #fffbeb; }
        }
        .search-match {
            background: linear-gradient(120deg, #fef3c7 0%, #fcd34d 50%, #fef3c7 100%);
            padding: 2px 4px;
            border-radius: 4px;
            font-weight: 600;
        }
        .school-cell { font-weight: 500; color: var(--text-dark); white-space: nowrap; }
        .student-name { font-weight: 600; color: var(--text-dark); }
        .username-cell { font-family: monospace; color: var(--info); font-size: 0.85rem; }
        .club-cell, .talent-cell { font-weight: 500; }
        .marks-input {
            width: 85px;
            padding: 8px 12px;
            border: 2px solid var(--border);
            border-radius: 8px;
            font-size: 0.95rem;
            text-align: center;
            transition: var(--transition);
            font-weight: 500;
        }
        .marks-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.15);
        }
        .marks-input.pass {
            border-color: #86efac;
            background: #dcfce7;
            color: var(--success);
        }
        .marks-input.fail {
            border-color: #fca5a5;
            background: #fee2e2;
            color: var(--danger);
        }
        .marks-input.invalid {
            border-color: var(--danger);
            background: #fef2f2;
            animation: shake 0.3s ease;
        }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-4px); }
            75% { transform: translateX(4px); }
        }
        .grade-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 5px 14px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 700;
            text-transform: uppercase;
            min-width: 45px;
        }
        .grade-badge.grade-a { background: #dcfce7; color: var(--success); border: 1px solid #86efac; }
        .grade-badge.grade-b { background: #fef3c7; color: var(--warning); border: 1px solid #fcd34d; }
        .grade-badge.grade-c { background: #dbeafe; color: var(--info); border: 1px solid #93c5fd; }
        .grade-badge.grade-d { background: #fee2e2; color: var(--danger); border: 1px solid #fca5a5; }
        .grade-badge.grade-f { background: #f1f5f9; color: var(--text-light); border: 1px solid #cbd5e1; }
        .grade-point {
            display: block;
            font-size: 0.7rem;
            font-weight: 500;
            opacity: 0.8;
            margin-top: 2px;
        }
        .remark-cell { font-weight: 500; color: var(--text-medium); }
        .remark-empty { color: var(--text-muted); font-style: italic; }
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        .status-badge.status-pending {
            background: #fef3c7;
            color: var(--warning);
            border: 1px solid #fcd34d;
        }
        .status-badge.status-not-pending {
            background: #fee2e2;
            color: var(--danger);
            border: 1px solid #fca5a5;
        }
        .pass-indicator {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            font-size: 0.7rem;
            font-weight: 700;
        }
        .pass-indicator.pass-yes { background: var(--success); color: white; }
        .pass-indicator.pass-no { background: var(--danger); color: white; }
        .no-results {
            display: none;
            text-align: center;
            padding: 50px 20px;
            color: var(--text-light);
        }
        .no-results.visible { display: block; }
        .no-results i { font-size: 2.5rem; margin-bottom: 12px; opacity: 0.6; }
        .no-results strong { display: block; margin: 8px 0 6px; color: var(--text-medium); }
        .no-results a { color: var(--primary); text-decoration: none; font-weight: 500; }
        .no-results a:hover { text-decoration: underline; }
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-light);
            background: var(--bg-white);
            border-radius: var(--radius);
            border: 1px dashed var(--border);
        }
        .empty-state i { font-size: 3rem; margin-bottom: 15px; opacity: 0.6; }
        .empty-state strong { display: block; margin: 10px 0 8px; color: var(--text-medium); font-size: 1.1rem; }
        .empty-state p { margin: 8px 0; }
        .empty-state a { color: var(--primary); text-decoration: none; font-weight: 500; }
        .empty-state a:hover { text-decoration: underline; }
        .modal-overlay {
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
        .modal-overlay.active { display: flex; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        .modal-box {
            background: var(--bg-white);
            border-radius: 16px;
            padding: 24px 28px;
            max-width: 450px;
            width: 90%;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideUp 0.3s ease;
            position: relative;
            border: 1px solid var(--border);
        }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .modal-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--border);
        }
        .modal-header i {
            font-size: 1.3rem;
            color: var(--text-light);
            background: var(--bg-light);
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .modal-header h3 {
            font-size: 1.15rem;
            font-weight: 700;
            color: var(--text-dark);
            margin: 0;
        }
        .modal-body {
            color: var(--text-medium);
            font-size: 0.95rem;
            line-height: 1.6;
            margin-bottom: 20px;
        }
        .summary-stats {
            background: var(--bg-light);
            padding: 12px 16px;
            border-radius: 8px;
            margin: 12px 0;
            font-size: 0.9rem;
        }
        .summary-stats .pending { color: var(--warning); font-weight: 500; }
        .summary-stats .not-pending { color: var(--danger); font-weight: 500; }
        .warning-text {
            color: var(--warning);
            font-size: 0.85rem;
            margin-top: 8px;
        }
        .modal-footer {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
        }
        .modal-btn {
            padding: 10px 24px;
            border-radius: 10px;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            border: none;
        }
        .modal-btn.cancel {
            background: var(--bg-light);
            color: var(--text-medium);
        }
        .modal-btn.cancel:hover {
            background: #e2e8f0;
            transform: translateY(-1px);
        }
        .modal-btn.confirm {
            background: linear-gradient(135deg, var(--success), var(--success-light));
            color: white;
        }
        .modal-btn.confirm:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(22, 101, 52, 0.4);
        }
        .modal-close {
            position: absolute;
            top: 12px;
            right: 12px;
            background: none;
            border: none;
            font-size: 1.3rem;
            color: var(--text-light);
            cursor: pointer;
            padding: 4px;
            border-radius: 6px;
            transition: var(--transition);
            line-height: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
        }
        .modal-close:hover {
            color: var(--danger);
            background: #fee2e2;
        }
        .notification-toast {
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
            animation: slideIn 0.3s ease, fadeOut 0.3s ease 4.7s;
            max-width: 350px;
            display: flex;
            align-items: center;
            gap: 10px;
            transition: opacity 0.3s ease, transform 0.3s ease;
        }
        .notification-toast.success { background: var(--success); }
        .notification-toast.error { background: var(--danger); }
        @keyframes slideIn {
            from { transform: translateX(100px); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        @keyframes fadeOut {
            from { opacity: 1; }
            to { opacity: 0; }
        }
        @media (max-width: 1024px) {
            .page-header { flex-direction: column; align-items: flex-start; }
            .upload-section { width: 100%; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 768px) {
            .container { padding: 15px; }
            .page-header h2 { font-size: 1.3rem; }
            .stats-row { grid-template-columns: 1fr 1fr; }
            .filters-row { flex-direction: column; align-items: stretch; }
            .search-box, .filter-select { width: 100%; min-width: auto; }
            .btn-filter, .btn-clear { width: 100%; justify-content: center; }
            .legend-row { justify-content: center; }
            th, td { padding: 10px 8px; font-size: 0.85rem; }
            th:nth-child(3), td:nth-child(3),
            th:nth-child(4), td:nth-child(4) { display: none; }
            .marks-input { width: 75px; padding: 7px 10px; font-size: 0.9rem; }
            .grade-badge { padding: 4px 12px; font-size: 0.8rem; }
            .modal-box { padding: 20px 24px; width: 95%; }
            .modal-footer { flex-direction: column; }
            .modal-btn { width: 100%; }
        }
        @media (max-width: 480px) {
            .stats-row { grid-template-columns: 1fr; }
            th:nth-child(5), td:nth-child(5) { display: none; }
            .btn-view, .btn-upload { width: 100%; justify-content: center; }
        }
        .table-wrapper::-webkit-scrollbar,
        .modal-box::-webkit-scrollbar {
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
        <div>
            <h2><i class="fas fa-clipboard-list"></i> District Results - <?= htmlspecialchars($dm_district) ?></h2>
            <p>Students promoted by sport teachers - Enter district-level results</p>
        </div>
        <a href="district_manager_dashboard.php" class="btn-back"><i class="fas fa-arrow-left"></i> Dashboard</a>
    </div>

    <!-- 📊 MESSAGES -->
    <?php foreach ($messages as $msg): ?>
        <div class="message <?= $msg['type'] ?>">
            <i class="fas <?= $msg['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i> 
            <?= $msg['text'] ?>
        </div>
    <?php endforeach; ?>

    <!-- 🔹 UPLOAD & VIEW BUTTONS -->
    <div class="upload-section">
        <a href="view_district_results.php" class="btn-view">
            <i class="fas fa-eye"></i> View Uploaded Results
        </a>
        <button type="button" class="btn-upload" id="uploadBtn">
            <i class="fas fa-cloud-arrow-up"></i> Upload District Results
        </button>
    </div>

<!-- <div class="stats-row">
        <div class="stat-card">
            <div class="stat-value"><?= number_format($total_students) ?></div>
            <div class="stat-label">Promoted Students</div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?= $schools_count ?></div>
            <div class="stat-label">Schools</div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?= count($available_clubs) ?></div>
            <div class="stat-label">Clubs</div>
        </div>
        <div class="stat-card">
            <div class="stat-value"><?= count($available_talents) ?></div>
            <div class="stat-label">Talents</div>
        </div>
    </div>-->

    <div class="filters-bar">
        <form method="GET" id="searchForm">
            <div class="filters-row">
                <div class="search-box">
                    <i class="fas fa-magnifying-glass"></i>
                    <input type="text" name="results_search" id="liveSearch" 
                           placeholder="Search by username or student name..." 
                           value="<?= htmlspecialchars($_GET['results_search'] ?? '') ?>" 
                           autocomplete="off">
                    <i class="fas fa-spinner fa-spin loading" id="searchLoading"></i>
                </div>
                <select name="school_filter" class="filter-select" id="schoolFilter">
                    <option value="">All Schools</option>
                    <?php foreach($available_schools as $sch): ?>
                        <option value="<?= htmlspecialchars($sch['school_id']) ?>" 
                                <?= ($_GET['school_filter'] ?? '') === $sch['school_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sch['school_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select name="club_filter" class="filter-select" id="clubFilter">
                    <option value="">All Clubs</option>
                    <?php foreach($available_clubs as $club): ?>
                        <option value="<?= htmlspecialchars($club) ?>" 
                                <?= ($_GET['club_filter'] ?? '') === $club ? 'selected' : '' ?>>
                            <?= htmlspecialchars($club) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <select name="talent_filter" class="filter-select" id="talentFilter">
                    <option value="">All Talents</option>
                    <?php foreach($available_talents as $tal): ?>
                        <option value="<?= htmlspecialchars($tal) ?>" 
                                <?= ($_GET['talent_filter'] ?? '') === $tal ? 'selected' : '' ?>>
                            <?= htmlspecialchars($tal) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn-filter">
                    <i class="fas fa-filter"></i> Filter
                </button>
                <?php if(!empty($_GET['results_search']) || !empty($_GET['school_filter']) || !empty($_GET['club_filter']) || !empty($_GET['talent_filter'])): ?>
                    <a href="?" class="btn-clear">
                        <i class="fas fa-xmark"></i> Clear
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="legend-row">
        <div class="legend-item">
            <span class="legend-dot dot-not-pending"></span> 
            <strong>Not Pending</strong> (<<?= PASS_THRESHOLD ?>%)
        </div>
        <div class="legend-item">
            <span class="legend-dot dot-pending"></span> 
            <strong>Pending</strong> (≥<?= PASS_THRESHOLD ?>%)
        </div>
        <div class="legend-item">
            <span class="legend-dot dot-promoted"></span> 
            <strong>Promoted</strong> ✓
        </div>
    </div>

    <?php if(!empty($all_students)): ?>
        <div class="table-container" id="tableContainer">
            <div class="table-wrapper">
                <form method="POST" id="resultForm" action="">
                    <table>
                        <thead>
                            <tr>
                                <th>School</th>
                                <th>Student</th>
                                <th>Username</th>
                                <th>Club</th>
                                <th>Talent</th>
                                <th>Marks (0-100%)</th>
                                <th>Grade</th>
                                <th>Remarks</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="tableBody">
                            <?php foreach($all_students as $student): 
                                $student_talent = $student['talent']; 
                                $student_club = $student['club'];
                                $saved_marks = $student['total_score'] ?? '';
                                $current_grade = $saved_marks !== '' ? getGrade($saved_marks) : '';
                                $current_remarks = ($student['remarks'] ?? '') ?: getRemark($current_grade);
                                $current_grade_point = $student['grade_point'] ?? ($current_grade ? getGradePoint($current_grade) : '');
                                $gradeClass = $current_grade ? match(strtolower($current_grade[0])){
                                    'a'=>'grade-a','b'=>'grade-b','c'=>'grade-c','d'=>'grade-d',
                                    default=>'grade-f'
                                } : '';
                                $inputClass = $saved_marks !== '' ? ($saved_marks >= PASS_THRESHOLD ? 'pass' : 'fail') : '';
                            ?>
                            <tr data-username="<?= strtolower(htmlspecialchars($student['username'])) ?>" 
                                data-school="<?= htmlspecialchars($student['school_name']) ?>" 
                                data-student-name="<?= strtolower(htmlspecialchars($student['student_name'])) ?>">
                                <td class="school-cell"><?= htmlspecialchars($student['school_name']) ?></td>
                                <td><span class="student-name"><?= htmlspecialchars($student['student_name']) ?></span></td>
                                <td><span class="username-cell"><?= htmlspecialchars($student['username']) ?></span></td>
                                <td class="club-cell"><?= htmlspecialchars($student_club ?: '—') ?></td>
                                <td><span class="talent-cell"><?= htmlspecialchars($student_talent ?: '—') ?></span></td>
                                <td>
                                    <input type="number" name="results[<?= $student['id'] ?>][marks]" 
                                           min="0" max="100" placeholder="0-100" 
                                           value="<?= htmlspecialchars($saved_marks) ?>" 
                                           class="marks-input <?= $inputClass ?>" 
                                           data-student="<?= $student['id'] ?>" 
                                           inputmode="numeric">
                                    <input type="hidden" name="results[<?= $student['id'] ?>][school_id]" 
                                           value="<?= htmlspecialchars($student['school_id']) ?>">
                                    <input type="hidden" name="results[<?= $student['id'] ?>][club_name]" 
                                           value="<?= htmlspecialchars($student_club) ?>">
                                    <input type="hidden" name="results[<?= $student['id'] ?>][talent]" 
                                           value="<?= htmlspecialchars($student_talent) ?>">
                                </td>
                                <td id="grade_<?= $student['id'] ?>">
                                    <?= $current_grade ? '<span class="grade-badge '.$gradeClass.'">'.$current_grade.'<span class="grade-point">'.$current_grade_point.'</span></span>' : '<span style="color:var(--text-muted)">—</span>' ?>
                                </td>
                                <td id="remark_<?= $student['id'] ?>">
                                    <?= $current_remarks ? '<span class="remark-cell">'.htmlspecialchars($current_remarks).'</span>' : '<span class="remark-empty">Enter marks</span>' ?>
                                </td>
                                <td id="status_<?= $student['id'] ?>">
                                    <?= $saved_marks !== '' ? '<span class="status-badge '.(($saved_marks >= PASS_THRESHOLD) ? 'status-pending' : 'status-not-pending').'"><span class="pass-indicator '.(($saved_marks >= PASS_THRESHOLD) ? 'pass-yes' : 'pass-no').'">'.(($saved_marks >= PASS_THRESHOLD) ? '✓' : '✗').'</span>'.getStatus($saved_marks).'</span>' : '<span style="color:var(--text-muted)">—</span>' ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <input type="hidden" name="submit_results_backup" value="1">
                </form>
            </div>
            <div class="no-results" id="noResults">
                <i class="fas fa-magnifying-glass fa-2x"></i><br><br>
                <strong>No promoted students match your search.</strong><br>
                <small>Try adjusting filters or <a href="?">clear all</a>.</small>
            </div>
        </div>
    <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-users-slash"></i><br><br>
            <strong>No promoted students found</strong>
            <p>
                <?php if(!empty($_GET['results_search']) || !empty($_GET['school_filter']) || !empty($_GET['club_filter']) || !empty($_GET['talent_filter'])): ?>
                    Try adjusting your filters, or <a href="?">clear all</a>.
                <?php else: ?>
                    Sport teachers must first upload results with status "Promoted" in their schools for students to appear here.
                <?php endif; ?>
            </p>
            <a href="district_manager_dashboard.php" class="btn-back" style="margin-top:15px;">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- ✅ CUSTOM UPLOAD CONFIRMATION MODAL -->
<div class="modal-overlay" id="uploadModal" role="dialog" aria-modal="true" aria-hidden="true">
    <div class="modal-box">
        <button class="modal-close" id="uploadModalClose" aria-label="Close">&times;</button>
        
        <div class="modal-header">
            <i class="fas fa-cloud-arrow-up"></i>
            <h3>Confirm Upload</h3>
        </div>
        
        <div class="modal-body">
            <p>Are you sure you want to upload these district results?</p>
            <div class="summary-stats">
                <span class="pending">✅ <span id="modalPendingCount">0</span> Pending (≥<?= PASS_THRESHOLD ?>%)</span><br>
                <span class="not-pending">❌ <span id="modalNotPendingCount">0</span> Not Pending (<<?= PASS_THRESHOLD ?>%)</span>
            </div>
            <p class="warning-text">⚠️ This action will save results to the district database.</p>
        </div>
        
        <div class="modal-footer">
            <button type="button" class="modal-btn cancel" id="uploadModalCancel">Cancel</button>
            <button type="button" class="modal-btn confirm" id="uploadModalConfirm">Yes, Upload Results</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Scroll indicator for table
    const tableContainer = document.getElementById('tableContainer');
    if (tableContainer) {
        tableContainer.addEventListener('scroll', function() {
            if (this.scrollLeft > 10) {
                this.classList.add('scrolled');
            } else {
                this.classList.remove('scrolled');
            }
        });
        if (tableContainer.scrollLeft > 10) tableContainer.classList.add('scrolled');
    }
    
    const searchInput = document.getElementById('liveSearch'), 
          searchLoading = document.getElementById('searchLoading'), 
          noResults = document.getElementById('noResults'), 
          tableBody = document.getElementById('tableBody');
    const schoolFilter = document.getElementById('schoolFilter'), 
          clubFilter = document.getElementById('clubFilter'), 
          talentFilter = document.getElementById('talentFilter'), 
          PASS_THRESHOLD = <?= PASS_THRESHOLD ?>;
    
    // Real-time grade/status update for marks input
    document.querySelectorAll('.marks-input').forEach(input => { 
        input.addEventListener('input', function() { 
            updateStudentDisplay(this.dataset.student, this.value === '' ? '' : parseInt(this.value), this); 
        }); 
        input.addEventListener('focus', function() { this.select(); }); 
    });
    
    function updateStudentDisplay(studentId, marks, inputEl) {
        const gradeEl = document.getElementById(`grade_${studentId}`), 
              remarkEl = document.getElementById(`remark_${studentId}`), 
              statusEl = document.getElementById(`status_${studentId}`);
        
        inputEl?.classList.remove('invalid', 'pass', 'fail');
        
        if (marks === '' || marks === null || isNaN(marks)) { 
            gradeEl.innerHTML = '<span style="color:var(--text-muted)">—</span>'; 
            remarkEl.innerHTML = '<span class="remark-empty">Enter marks</span>'; 
            statusEl.innerHTML = '<span style="color:var(--text-muted)">—</span>'; 
            return; 
        }
        
        if (marks < 0 || marks > 100) { 
            inputEl?.classList.add('invalid'); 
            gradeEl.innerHTML = '<span style="color:var(--danger)">Invalid</span>'; 
            remarkEl.innerHTML = '<span class="remark-empty" style="color:var(--danger)">0-100 only</span>'; 
            statusEl.innerHTML = '<span style="color:var(--danger)">—</span>'; 
            return; 
        }
        
        // Calculate grade, point, remark
        let grade, gradeClass, gradePoint, remark;
        if (marks >= 90) { grade='A+'; gradeClass='grade-a'; gradePoint='1.0'; remark='Excellent'; } 
        else if (marks >= 75) { grade='A'; gradeClass='grade-a'; gradePoint='1.5'; remark='Very Good'; } 
        else if (marks >= 60) { grade='B+'; gradeClass='grade-b'; gradePoint='2.0'; remark='Good'; } 
        else if (marks >= 50) { grade='B'; gradeClass='grade-b'; gradePoint='2.5'; remark='Satisfactory'; } 
        else if (marks >= 40) { grade='C'; gradeClass='grade-c'; gradePoint='3.0'; remark='Fair'; } 
        else if (marks >= 30) { grade='D'; gradeClass='grade-d'; gradePoint='3.5'; remark='Poor'; } 
        else if (marks >= 20) { grade='E'; gradeClass='grade-d'; gradePoint='4.0'; remark='Unsatisfactory'; } 
        else { grade='F'; gradeClass='grade-f'; gradePoint='4.5'; remark='Failure'; }
        
        const isPass = marks >= PASS_THRESHOLD, 
              status = isPass ? 'Pending' : 'Not Pending', 
              statusClass = isPass ? 'status-pending' : 'status-not-pending', 
              passIndicator = isPass ? '✓' : '✗', 
              passClass = isPass ? 'pass-yes' : 'pass-no';
        
        inputEl?.classList.add(isPass ? 'pass' : 'fail');
        gradeEl.innerHTML = `<span class="grade-badge ${gradeClass}">${grade}<span class="grade-point">${gradePoint}</span></span>`; 
        remarkEl.innerHTML = `<span class="remark-cell">${remark}</span>`; 
        statusEl.innerHTML = `<span class="status-badge ${statusClass}"><span class="pass-indicator ${passClass}">${passIndicator}</span>${status}</span>`;
    }

    // ✅ LIVE SEARCH: Filter by username OR student name (client-side, instant)
    function highlightMatch(text, query) {
        if (!query) return text;
        const regex = new RegExp(`(${query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi');
        return text.replace(regex, '<span class="search-match">$1</span>');
    }

    function filterTable(query) {
        const rows = tableBody?.querySelectorAll('tr') || [];
        const q = query.trim().toLowerCase();
        let visibleCount = 0;

        rows.forEach(row => {
            const username = row.dataset.username || '';
            const studentName = row.dataset.studentName || '';
            const nameEl = row.querySelector('.student-name');
            const usernameEl = row.querySelector('.username-cell');
            
            const matches = !q || username.includes(q) || studentName.includes(q);
            
            if (matches) {
                row.classList.remove('filtered');
                row.classList.add('highlight-match');
                setTimeout(() => row.classList.remove('highlight-match'), 300);
                
                // Highlight matching text
                if (q && nameEl) nameEl.innerHTML = highlightMatch(nameEl.textContent, q);
                if (q && usernameEl) usernameEl.innerHTML = highlightMatch(usernameEl.textContent, q);
                
                visibleCount++;
            } else {
                row.classList.add('filtered');
                // Restore original text
                if (nameEl && nameEl.dataset.original) nameEl.innerHTML = nameEl.dataset.original;
                if (usernameEl && usernameEl.dataset.original) usernameEl.innerHTML = usernameEl.dataset.original;
            }
        });

        // Store original text for restoration on first search
        if (q && rows.length > 0) {
            rows.forEach(row => {
                const nameEl = row.querySelector('.student-name');
                const usernameEl = row.querySelector('.username-cell');
                if (nameEl && !nameEl.dataset.original) nameEl.dataset.original = nameEl.innerHTML;
                if (usernameEl && !usernameEl.dataset.original) usernameEl.dataset.original = usernameEl.innerHTML;
            });
        }

        // Show/hide no-results message
        if (noResults) {
            if (visibleCount === 0 && q) {
                noResults.classList.add('visible');
            } else {
                noResults.classList.remove('visible');
            }
        }
    }

    // Debounced input handler for live search
    let searchTimeout;
    if (searchInput) {
        searchInput.addEventListener('input', function(e) {
            const query = e.target.value.trim();
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                filterTable(query);
                // Update URL for bookmarking without reload
                const url = new URL(window.location);
                if (query) {
                    url.searchParams.set('results_search', query);
                } else {
                    url.searchParams.delete('results_search');
                }
                url.searchParams.set('page', '1');
                history.replaceState({}, '', url);
            }, 250);
        });
    }

    // Also handle filter dropdowns triggering search
    [schoolFilter, clubFilter, talentFilter].forEach(el => { 
        if(el) el.addEventListener('change', function(){ 
            if(searchInput && searchInput.value.trim()!=='') searchInput.dispatchEvent(new Event('input')); 
        }); 
    });

    // ✅ CUSTOM UPLOAD CONFIRMATION MODAL LOGIC
    const resultForm = document.getElementById('resultForm');
    const uploadBtn = document.getElementById('uploadBtn');
    
    const uploadModal = document.getElementById('uploadModal');
    const uploadModalClose = document.getElementById('uploadModalClose');
    const uploadModalCancel = document.getElementById('uploadModalCancel');
    const uploadModalConfirm = document.getElementById('uploadModalConfirm');
    const modalPendingCount = document.getElementById('modalPendingCount');
    const modalNotPendingCount = document.getElementById('modalNotPendingCount');
    
    if (uploadBtn && uploadModal) {
        uploadBtn.addEventListener('click', function(e) {
            e.preventDefault();
            const inputs = document.querySelectorAll('.marks-input');
            let hasInvalid = false, hasAnyValue = false, invalidFields = [];
            
            inputs.forEach(input => {
                const val = input.value.trim();
                if(val !== '' && val !== null) hasAnyValue = true;
                const num = parseInt(val);
                if(val !== '' && (isNaN(num) || num < 0 || num > 100)) {
                    input.classList.add('invalid');
                    hasInvalid = true;
                    invalidFields.push(input.closest('tr')?.querySelector('.student-name')?.textContent || 'Unknown');
                }
            });
            
            if(!hasAnyValue) { 
                showNotification('⚠️ Enter marks for at least one student.', 'error'); 
                return; 
            }
            if(hasInvalid) { 
                showNotification(`⚠️ Invalid marks: ${invalidFields.slice(0,3).join(', ')}${invalidFields.length>3?'...':''}`, 'error'); 
                return; 
            }
            
            const pc = document.querySelectorAll('.status-pending').length;
            const fc = document.querySelectorAll('.status-not-pending').length;
            modalPendingCount.textContent = pc;
            modalNotPendingCount.textContent = fc;
            uploadModal.classList.add('active');
            uploadModal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        });
    }
    
    function closeUploadModal() {
        uploadModal.classList.remove('active');
        uploadModal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }
    
    if(uploadModalClose) uploadModalClose.addEventListener('click', closeUploadModal);
    if(uploadModalCancel) uploadModalCancel.addEventListener('click', closeUploadModal);
    if(uploadModal) {
        uploadModal.addEventListener('click', function(e) {
            if (e.target === uploadModal) closeUploadModal();
        });
    }
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && uploadModal.classList.contains('active')) closeUploadModal();
    });
    
    if(uploadModalConfirm && resultForm) {
        uploadModalConfirm.addEventListener('click', function() {
            closeUploadModal();
            resultForm.submit();
        });
    }
    
    // Notification toast function
    function showNotification(msg, type='success') { 
        const existing = document.querySelector('.notification-toast'); 
        if(existing) existing.remove(); 
        const toast = document.createElement('div'); 
        toast.className = `notification-toast message ${type}`; 
        toast.innerHTML = `<i class="fas ${type==='success'?'fa-circle-check':'fa-circle-exclamation'}"></i> <span>${msg.replace(/\n/g,'<br>')}</span>`; 
        document.body.appendChild(toast); 
        setTimeout(()=>{
            toast.style.opacity='0';
            toast.style.transform='translateX(20px)';
            setTimeout(()=>toast.remove(),300);
        },5000); 
    }
    
    // Prevent form submit on Enter in search box
    if(searchInput){
        searchInput.addEventListener('keypress',function(e){
            if(e.key==='Enter'){
                e.preventDefault();
                this.dispatchEvent(new Event('input'));
            }
        });
    }
    
    // Show PHP messages as notifications
    <?php foreach ($messages as $msg): ?> 
        showNotification(<?= json_encode($msg['text']) ?>, <?= json_encode($msg['type']) ?>); 
    <?php endforeach; ?>
    
    // Initialize search if pre-filled from URL
    if (searchInput && searchInput.value.trim() !== '') {
        filterTable(searchInput.value);
    }
});
</script>               
</body> 
</html>