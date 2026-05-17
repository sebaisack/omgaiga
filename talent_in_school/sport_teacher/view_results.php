<?php
// File: /sport_teacher/view_results.php
session_start();
include "../component/connect.php";

// 🔐 FIX #1: Use standardized session check matching unified_login.php
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'sport_teacher') {
    header("Location: ../login/unified_login.php?role=sport_teacher");
    exit;
}

// 🔐 FIX #2: Verify required session data exists (set at login)
if (!isset($_SESSION['user_id'], $_SESSION['school_id'], $_SESSION['user_name'])) {
    session_destroy();
    header("Location: ../login/unified_login.php?error=session_expired");
    exit;
}

// 🔐 FIX #3: Use session values directly (no redundant DB query)
$teacher_id = $_SESSION['user_id'];
$school_id  = $_SESSION['school_id'];
$teacher_name = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');

// 🔐 FIX #4: Add security headers
header("X-Frame-Options: SAMEORIGIN");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src https://cdnjs.cloudflare.com;");

// 🎯 Get Grade color class
function getGradeClass($grade) {
    $first = strtolower($grade[0] ?? '');
    return match($first) {
        'a' => 'grade-a',
        'b' => 'grade-b', 
        'c' => 'grade-c',
        'd', 'e' => 'grade-d',
        'f' => 'grade-f',
        default => ''
    };
}

// 🎯 Get Status badge class
function getStatusClass($status) {
    return match($status) {
        'Pending' => 'status-pending',
        'Promoted' => 'status-promoted',
        default => 'status-not-pending'
    };
}

// 🔍 Handle search & filters with validation
$search = substr(trim($_GET['search'] ?? ''), 0, 100);
$filter_grade = $_GET['grade'] ?? '';
$filter_status = $_GET['status'] ?? '';
$filter_talent = substr(trim($_GET['talent'] ?? ''), 0, 100);

// 🔐 FIX #6: Validate grade against whitelist
$valid_grades = ['A+', 'A', 'B+', 'B', 'C', 'D', 'E', 'F'];
if (!empty($filter_grade) && !in_array($filter_grade, $valid_grades, true)) {
    $filter_grade = '';
}

// 🔐 FIX #6: Validate status against whitelist
$valid_statuses = ['Pending', 'Promoted', 'Not Pending'];
if (!empty($filter_status) && !in_array($filter_status, $valid_statuses, true)) {
    $filter_status = '';
}

// Build query with filters - school-scoped
$query = "
    SELECT 
        s.id as student_id, s.student_name, s.username, s.club, s.talent,
        r.total_score, r.grade, r.grade_point, r.status, r.remarks, r.auto_remarks, r.uploaded_at, r.talent_name, r.result_id
    FROM results r
    JOIN students s ON r.student_id = s.id
    WHERE s.school_id = ?
";
$params = [$school_id];

if (!empty($search)) {
    $query .= " AND (s.username LIKE ? OR s.student_name LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
}
if (!empty($filter_grade)) {
    $query .= " AND r.grade = ?";
    $params[] = $filter_grade;
}
if (!empty($filter_status)) {
    $query .= " AND r.status = ?";
    $params[] = $filter_status;
}
if (!empty($filter_talent)) {
    $query .= " AND r.talent_name = ?";
    $params[] = $filter_talent;
}

// 🎯 Sort by marks (highest first) globally, then by name for ties
$query .= " ORDER BY r.total_score DESC, s.student_name ASC LIMIT 500";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 🏆 Track awarded count per talent (for top 3 logic)
$awarded_count = [];
$eligible_grades = ['A+', 'A', 'B+'];

// 📊 Stats for summary
$total_results = count($results);
$pending_count = count(array_filter($results, fn($r) => $r['status'] === 'Pending'));
$promoted_count = count(array_filter($results, fn($r) => $r['status'] === 'Promoted'));
$avg_score = $total_results > 0 ? round(array_sum(array_column($results, 'total_score')) / $total_results, 1) : 0;

// ✅ Handle AJAX Edit Request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_result') {
    header('Content-Type: application/json');
    
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => '❌ Security validation failed.']);
        exit;
    }
    
    $result_id = $_POST['result_id'] ?? '';
    $marks = $_POST['marks'] ?? '';
    $remarks = substr(trim($_POST['remarks'] ?? ''), 0, 255);
    
    // Validate marks
    if (!is_numeric($marks) || $marks < 0 || $marks > 100) {
        echo json_encode(['success' => false, 'message' => 'Invalid marks value.']);
        exit;
    }
    $marks = round(floatval($marks));
    
    // Calculate derived values
    $grade = $marks >= 90 ? 'A+' : ($marks >= 75 ? 'A' : ($marks >= 60 ? 'B+' : ($marks >= 50 ? 'B' : ($marks >= 40 ? 'C' : ($marks >= 30 ? 'D' : ($marks >= 20 ? 'E' : 'F'))))));
    $status = $marks >= 50 ? 'Pending' : 'Not Pending';
    $auto_remarks = $marks >= 90 ? "Excellent" : ($marks >= 75 ? "Very good" : ($marks >= 60 ? "Good" : ($marks >= 50 ? "Satisfactory" : ($marks >= 40 ? "Fair" : ($marks >= 30 ? "Poor" : ($marks >= 20 ? "Unsatisfactory" : "Failed"))))));
    $grade_point = match($grade) {
        'A+' => 1.0, 'A' => 1.5, 'B+' => 2.0, 'B' => 2.5,
        'C' => 3.0, 'D' => 3.5, 'E' => 4.0, default => 4.5
    };
    
    try {
        // Verify ownership before update
        $verify = $pdo->prepare("SELECT r.result_id FROM results r JOIN students s ON r.student_id = s.id WHERE r.result_id = ? AND s.school_id = ?");
        $verify->execute([$result_id, $school_id]);
        
        if ($verify->rowCount() === 0) {
            echo json_encode(['success' => false, 'message' => 'Result not found or access denied.']);
            exit;
        }
        
        $update = $pdo->prepare("UPDATE results SET 
            total_score = ?, grade = ?, grade_point = ?, status = ?, 
            remarks = ?, auto_remarks = ?, updated_at = NOW() 
            WHERE result_id = ?");
        $update->execute([$marks, $grade, $grade_point, $status, $remarks, $auto_remarks, $result_id]);
        
        echo json_encode([
            'success' => true, 
            'message' => '✅ Result updated successfully!',
            'data' => [
                'marks' => $marks,
                'grade' => $grade,
                'grade_class' => getGradeClass($grade),
                'status' => $status,
                'status_class' => getStatusClass($status),
                'auto_remarks' => $auto_remarks
            ]
        ]);
    } catch (PDOException $e) {
        error_log("Update error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error. Please try again.']);
    }
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Results</title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src https://cdnjs.cloudflare.com;">
    
    <style>
        /* ===== PAGE TITLE & SUBTITLE ===== */
        .page-title {
            font-size: 2rem;
            color: #000;
            margin: 40px 0 8px;
            font-weight: 600;
            letter-spacing: 1px;
            position: relative;
            padding-bottom: 12px;
            transition: margin-left 0.3s ease;
        }
        .page-title::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            height: 1px;
            background: #000;
            border-radius: 2px;
        }
        .page-subtitle {
            color: #64748b;
            font-size: 1rem;
            margin: 0 0 25px;
            transition: margin-left 0.3s ease;
        }

        /* ===== STATS GRID ===== */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin: 0 20px 30px;
            transition: margin-left 0.3s ease;
        }
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 3px 8px rgba(0,0,0,0.08);
    
        }
        .footer { 
            text-align: center;
            padding: 15px 25px 20px;
            color: #64748b;
            font-size: 0.88rem;
        }
        .footer a { color: #6366f1; text-decoration: none; font-weight: 500; }
        .footer a:hover { text-decoration: underline; }
        .stat-card.pending { border-left-color: #f59e0b; }
        .stat-card.promoted { border-left-color: #10b981; }
        .stat-card.avg { border-left-color: #8b5cf6; }
        
        .stat-card .value {
            font-size: 1.8rem;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 4px;
        }
        .stat-card .label {
            font-size: 0.85rem;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* ===== BACK BUTTON ===== */
        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: #e2e8f0;
            color: #050608;
            text-decoration: none;
            border-radius: 8px;
            font-size: 0.95rem;
            font-weight: 500;
            margin: 0 20px 20px;
            transition: background 0.2s, transform 0.1s;
        }
        .back-btn:hover {
            background: #b8babd;
            transform: translateY(-2px);
        }

        /* ===== FILTERS BAR ===== */
        .filters-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin: 0 20px 20px;
            flex-wrap: wrap;
            background: white;
            padding: 15px 20px;
            border-radius: 12px;
            box-shadow: 0 3px 8px rgba(0,0,0,0.08);
            transition: margin-left 0.3s ease;
        }

        /* Search Box */
        .search-container {
            flex: 1;
            min-width: 280px;
            max-width: 400px;
        }
        .search-box {
            position: relative;
        }
        .search-box input {
            width: 100%;
            padding: 12px 45px 12px 45px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 0.95rem;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .search-box input:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
        }
        .search-box i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            pointer-events: none;
        }

        /* Filter Group */
        .filter-group {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }
        .filter-select {
            padding: 10px 35px 10px 15px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 0.9rem;
            background: white;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 16px;
            cursor: pointer;
            transition: border-color 0.2s;
        }
        .filter-select:focus {
            outline: none;
            border-color: #3b82f6;
        }

        .btn-reset {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 10px 16px;
            background: #f1f5f9;
            color: #64748b;
            text-decoration: none;
            border-radius: 8px;
            font-size: 0.9rem;
            transition: background 0.2s;
        }
        .btn-reset:hover {
            background: #e2e8f0;
            color: #ef4444;
        }

        /* ✅ Download Button - Icon only, replaces Export button */
        .btn-download {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 44px;
            height: 44px;
            background: #3b82f6;
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 1.1rem;
            cursor: pointer;
            transition: background 0.2s, transform 0.1s;
            padding: 0;
        }
        .btn-download:hover {
            background: #2563eb;
            transform: translateY(-2px);
        }
        .btn-download:active {
            transform: translateY(0);
        }
        .btn-download i {
            pointer-events: none;
        }

        /* ===== TABLE CONTAINER ===== */
        .table-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.08);
            margin: 0 20px 40px;
            overflow-x: auto;
            transition: margin-left 0.3s ease;
            position: relative;
        }
        .table-container::after {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            bottom: 0;
            width: 25px;
            background: linear-gradient(to right, rgba(255,255,255,0), rgba(248,250,252,0.9));
            pointer-events: none;
            border-radius: 0 12px 12px 0;
        }

        /* ===== RESULTS TABLE ===== */
        .results-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
            min-width: 1100px;
        }
        .results-table thead {
            background: #f8fafc;
            border-bottom: 2px solid #e2e8f0;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        .results-table th {
            padding: 14px 16px;
            text-align: left;
            font-weight: 600;
            color: #334155;
            white-space: nowrap;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .results-table td {
            padding: 14px 16px;
            border-bottom: 1px solid #f1f5f9;
            color: #475569;
            vertical-align: middle;
        }
        .results-table tbody tr {
            transition: background 0.2s;
        }
        .results-table tbody tr:hover {
            background: #f8fafc;
        }
        .results-table tbody tr.filtered {
            display: none;
        }
        .results-table tbody tr:nth-child(even) {
            background: #fcfdfe;
        }
        .results-table tbody tr:nth-child(even):hover {
            background: #f1f5f9;
        }

        /* Column Styles */
        .col-name { font-weight: 600; color: #1e293b; min-width: 150px; }
        .col-username { color: #3b82f6; min-width: 120px; }
        .col-club, .col-talent { min-width: 140px; }
        .col-marks { font-weight: 700; color: #1e293b; text-align: center; min-width: 80px; }

        /* Grade Badges */
        .grade-a { color: #10b981; font-weight: 600; }
        .grade-b { color: #3b82f6; font-weight: 600; }
        .grade-c { color: #f59e0b; font-weight: 600; }
        .grade-d { color: #ef4444; font-weight: 600; }
        .grade-f { color: #dc2626; font-weight: 700; }

        /* Status Badges */
        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }
        .status-promoted {
            background: #d1fae5;
            color: #065f46;
        }
        .status-not-pending {
            background: #f1f5f9;
            color: #475569;
        }

        /* Award Indicators */
        .award-yes {
            color: #f59e0b;
            font-weight: 600;
        }
        .award-no {
            color: #94a3b8;
        }

        /* Auto Remarks */
        .col-auto-remarks {
            max-width: 200px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: #64748b;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #64748b;
        }
        .empty-state i {
            font-size: 3rem;
            color: #cbd5e1;
            margin-bottom: 15px;
        }
        .empty-state strong {
            color: #334155;
            display: block;
            margin-bottom: 8px;
        }

        /* No Results Message */
        .no-results-msg {
            display: none;
            text-align: center;
            padding: 30px 20px;
            color: #64748b;
            background: #f8fafc;
            border-radius: 0 0 12px 12px;
        }
        .no-results-msg.visible {
            display: block;
        }
        .no-results-msg #searchTerm {
            color: #3b82f6;
            font-weight: 600;
        }

        /* Results Count */
        .results-count {
            text-align: right;
            color: #64748b;
            font-size: 0.9rem;
            margin: 0 20px 20px;
            transition: margin-left 0.3s ease;
        }

        /* ===== EDIT COLUMN & FLOATING EDIT FORM ===== */
        .col-edit { text-align: center; min-width: 90px; position: relative; }
        
        /* Edit Button Styles */
        .btn-edit {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            background: #6366f1;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s ease;
            font-size: 0.9rem;
        }
        .btn-edit:hover {
            background: #4f46e5;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.4);
        }
        .btn-edit:active { transform: translateY(0); }
        
        /* Disabled Edit Button for Promoted Status */
        .btn-edit.disabled {
            background: #cbd5e1;
            color: #64748b;
            cursor: not-allowed;
            opacity: 0.6;
        }
        .btn-edit.disabled:hover {
            transform: none;
            box-shadow: none;
            background: #cbd5e1;
        }
        .btn-edit.disabled i { pointer-events: none; }
        
        /* Floating Edit Form - Foreground Modal Style */
        .edit-form-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 2000;
            justify-content: center;
            align-items: center;
            padding: 20px;
            animation: fadeIn 0.2s ease;
        }
        .edit-form-overlay.active { display: flex; }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .edit-form-card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            padding: 24px;
            width: 100%;
            max-width: 480px;
            position: relative;
            animation: slideUp 0.3s ease;
            border: 2px solid #6366f1;
        }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(30px) scale(0.95); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        
        .edit-form-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 1px solid #e2e8f0;
        }
        .edit-form-header h3 {
            margin: 0;
            color: #1e293b;
            font-size: 1.2rem;
            font-weight: 600;
        }
        .edit-form-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            color: #64748b;
            cursor: pointer;
            padding: 4px 8px;
            border-radius: 6px;
            transition: background 0.2s;
            line-height: 1;
        }
        .edit-form-close:hover {
            background: #f1f5f9;
            color: #ef4444;
        }
        
        .edit-form-body { margin-bottom: 20px; }
        .edit-row { 
            display: flex; 
            gap: 12px; 
            align-items: flex-start; 
            margin-bottom: 16px; 
            flex-wrap: wrap;
        }
        .edit-row label { 
            font-size: 0.9rem; 
            color: #334155; 
            font-weight: 500; 
            min-width: 80px;
            padding-top: 10px;
        }
        .edit-row input, 
        .edit-row textarea {
            flex: 1;
            min-width: 200px;
            padding: 10px 14px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .edit-row input:focus, 
        .edit-row textarea:focus {
            outline: none;
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.15);
        }
        .edit-row input[type="number"] { text-align: center; }
        
        .edit-form-footer {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            padding-top: 16px;
            border-top: 1px solid #e2e8f0;
        }
        .btn-save {
            padding: 10px 20px;
            background: #10b981;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.95rem;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background 0.2s, transform 0.1s;
        }
        .btn-save:hover { 
            background: #059669;
            transform: translateY(-1px);
        }
        .btn-save:active { transform: translateY(0); }
        .btn-save:disabled {
            background: #94a3b8;
            cursor: not-allowed;
            transform: none;
        }
        .btn-cancel {
            padding: 10px 20px;
            background: #e2e8f0;
            color: #334155;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.95rem;
            font-weight: 500;
            transition: background 0.2s;
        }
        .btn-cancel:hover { background: #cbd5e1; }
        
        .edit-message {
            margin-top: 12px;
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 0.9rem;
            display: none;
            font-weight: 500;
        }
        .edit-message.success { 
            background: #d4edda; 
            color: #155724; 
            display: block;
            border-left: 4px solid #28a745;
        }
        .edit-message.error { 
            background: #f8d7da; 
            color: #721c24; 
            display: block;
            border-left: 4px solid #dc3545;
        }
        
        /* Tooltip for disabled button */
        .btn-edit.disabled { position: relative; }
        .btn-edit.disabled::after {
            content: "Promoted - Cannot edit";
            position: absolute;
            bottom: 100%;
            left: 50%;
            transform: translateX(-50%);
            background: #1e293b;
            color: white;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.75rem;
            white-space: nowrap;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.2s;
            z-index: 100;
            pointer-events: none;
        }
        .btn-edit.disabled:hover::after {
            opacity: 1;
            visibility: visible;
        }

        /* ===== SIDEBAR OVERLAY (Mobile) ===== */
        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 65px;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.4);
            z-index: 999;
            animation: fadeIn 0.2s ease;
        }
        body.sidebar-open .sidebar-overlay {
            display: block;
        }

        /* ===== SIDEBAR BASE STYLES ===== */
        .sidebar {
            position: fixed;
            top: 80px;
            left: -280px;
            width: 280px;
            height: calc(100vh - 65px);
            background: white;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
            z-index: 1000;
            transition: left 0.3s ease;
            overflow-y: auto;
            padding: 20px 0;
        }
        .sidebar.active { left: 0; }
        .nav-links { list-style: none; padding: 0; margin: 0; }
        .nav-links li { border-bottom: 1px solid #f1f5f9; }
        .nav-links a, .nav-logout-btn {
            display: flex; align-items: center; gap: 10px;
            padding: 12px 20px; color: #334155; text-decoration: none;
            font-size: 1rem; transition: background 0.2s, color 0.2s;
        }
        .nav-links a:hover, .nav-logout-btn:hover {
            background: #f1f5f9; color: #3b82f6;
        }
        .nav-links i { width: 20px; text-align: center; }

        /* ===== DESKTOP: CONTENT SQUEEZES RIGHT WHEN SIDEBAR OPEN ===== */
        @media (min-width: 993px) {
            body.sidebar-open .page-title,
            body.sidebar-open .page-subtitle,
            body.sidebar-open .stats-grid,
            body.sidebar-open .back-btn,
            body.sidebar-open .filters-bar,
            body.sidebar-open .table-container,
            body.sidebar-open .results-count {
                margin-left: calc(280px + 2rem);
            }
        }

        /* ===== MOBILE/TABLET: OVERLAY MODE ===== */
        @media (max-width: 992px) {
            .navbar h1 { display: none !important; }
            .page-title, .page-subtitle, .stats-grid, .back-btn,
            .filters-bar, .table-container, .results-count {
                margin-left: 0 !important;
            }
            .page-title { margin: 30px 15px 8px; font-size: 1.5rem; }
            .page-subtitle { margin: 0 15px 20px; font-size: 0.95rem; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); margin: 0 15px 25px; }
            .back-btn { margin: 0 15px 15px; }
            .filters-bar { margin: 0 15px 15px; flex-direction: column; align-items: stretch; padding: 15px; }
            .search-container { min-width: 100%; max-width: 100%; }
            .filter-group { justify-content: center; }
            .table-container { margin: 0 15px 30px; border-radius: 10px; }
            .results-table th, .results-table td { padding: 12px 10px; font-size: 0.85rem; }
            .results-count { margin: 0 15px 15px; text-align: center; }
            .btn-download { width: 100%; height: 48px; font-size: 1rem; }
            .edit-form-card { max-width: 100%; margin: 0 10px; }
        }

        /* ===== SMALL MOBILE ===== */
        @media (max-width: 576px) {
            .page-title { font-size: 1.3rem; margin: 25px 15px 8px; }
            .stats-grid { grid-template-columns: 1fr; }
            .stat-card { padding: 15px; }
            .stat-card .value { font-size: 1.5rem; }
            .results-table { font-size: 0.8rem; }
            .results-table th, .results-table td { padding: 10px 8px; }
            .col-auto-remarks { max-width: 120px; }
            .filter-select { width: 100%; }
            .edit-row { flex-direction: column; align-items: stretch; }
            .edit-row label { min-width: auto; padding-top: 0; margin-bottom: 6px; }
            .edit-form-card { padding: 20px; }
        }

        /* ===== ACCESSIBILITY ===== */
        .back-btn:focus-visible, .filter-select:focus-visible, .btn-reset:focus-visible,
        .btn-download:focus-visible, .search-box input:focus-visible,
        .btn-edit:focus-visible, .btn-save:focus-visible, .btn-cancel:focus-visible,
        .edit-form-close:focus-visible {
            outline: 2px solid #3b82f6; outline-offset: 2px;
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
<?php include 'sport_teacher_header.php'; ?>

<!-- Sidebar Overlay for Mobile -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<h1 class="page-title">Students Results</h1>

<div class="stats-grid">
    <div class="stat-card"><div class="value"><?= (int)$total_results ?></div><div class="label">Total</div></div>
    <div class="stat-card pending"><div class="value"><?= (int)$pending_count ?></div><div class="label">Pending</div></div>
    <div class="stat-card promoted"><div class="value"><?= (int)$promoted_count ?></div><div class="label">Promoted</div></div>
    <div class="stat-card avg"><div class="value"><?= (float)$avg_score ?>%</div><div class="label">Average</div></div>
</div>

<a href="upload_results.php" class="back-btn"><i class="fas fa-arrow-left"></i> Upload Result</a>

<div class="filters-bar">
    <!-- 🔍 Live Search Box (No Submit Button) -->
    <div class="search-container">
        <div class="search-box">
            <i class="fas fa-search"></i>
            <input type="text" id="liveSearch" placeholder="Type name or username..." value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" autocomplete="off" maxlength="100">
        </div>
    </div>
    
    <form method="GET" class="filter-group">
        <?php if (!empty($search)): ?><input type="hidden" name="search" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
        
        <?php if ($search || $filter_grade || $filter_status || $filter_talent): ?>
            <a href="view_results.php" class="btn-reset"><i class="fas fa-times"></i> Reset</a>
        <?php endif; ?>
    </form>
    
    <!-- ✅ Download Button - Icon only, replaces Export button -->
    <button class="btn-download" onclick="exportToCSV()" title="Download Results as CSV">
        <i class="fas fa-download"></i>
    </button>
</div>

<div class="table-container">
    <table class="results-table">
        <thead>
            <tr>
                <th class="col-name">Student</th>
                <th class="col-username">Username</th>
                <th class="col-club">Club</th>
                <th class="col-talent">Talent</th>
                <th class="col-marks">Marks</th>
                <th class="col-grade">Grade</th>
                <th class="col-status">Status</th>
                <th class="col-auto-remarks">Auto Remarks</th>
                <th class="col-award">🏆 Awards</th>
                <th class="col-edit">✏️ Edit</th>
            </tr>
        </thead>
        <tbody id="tableBody">
            <?php if (!empty($results)): ?>
                <?php foreach ($results as $row): 
                    $talent = $row['talent_name'] ?? $row['talent'] ?? '';
                    $grade = $row['grade'] ?? '';
                    $status = $row['status'] ?? '';
                    $is_eligible = in_array($grade, $eligible_grades);
                    
                    if (!isset($awarded_count[$talent])) $awarded_count[$talent] = 0;
                    
                    $award_status = 'Not Awarded'; $award_class = 'award-no';
                    if ($is_eligible && $awarded_count[$talent] < 3) {
                        $award_status = 'Awarded'; $award_class = 'award-yes'; $awarded_count[$talent]++;
                    }
                    
                    $student_name = htmlspecialchars($row['student_name'], ENT_QUOTES, 'UTF-8');
                    $username = htmlspecialchars($row['username'], ENT_QUOTES, 'UTF-8');
                    $club = htmlspecialchars($row['club'], ENT_QUOTES, 'UTF-8');
                    $talent_display = htmlspecialchars($talent, ENT_QUOTES, 'UTF-8');
                    $total_score = (int)$row['total_score'];
                    $grade_display = htmlspecialchars($grade, ENT_QUOTES, 'UTF-8');
                    $status_display = htmlspecialchars($status, ENT_QUOTES, 'UTF-8');
                    $auto_remarks = htmlspecialchars($row['auto_remarks'] ?? '-', ENT_QUOTES, 'UTF-8');
                    $result_id = (int)$row['result_id'];
                    $existing_remarks = htmlspecialchars($row['remarks'] ?? '', ENT_QUOTES, 'UTF-8');
                    
                    // ✅ Check if edit is allowed (NOT Promoted)
                    $can_edit = ($status !== 'Promoted');
                ?>
                    <tr data-username="<?= strtolower($username) ?>" data-name="<?= strtolower($student_name) ?>" id="row_<?= $result_id ?>">
                        <td class="col-name"><?= $student_name ?></td>
                        <td class="col-username"><?= $username ?></td>
                        <td class="col-club"><?= $club ?></td>
                        <td class="col-talent"><?= $talent_display ?></td>
                        <td class="col-marks" id="marks_<?= $result_id ?>"><?= $total_score ?></td>
                        <td class="col-grade" id="grade_<?= $result_id ?>"><span class="<?= getGradeClass($grade_display) ?>"><strong><?= $grade_display ?></strong></span></td>
                        <td class="col-status" id="status_<?= $result_id ?>"><span class="status-badge <?= getStatusClass($status_display) ?>"><?= $status_display ?></span></td>
                        <td class="col-auto-remarks" id="auto_remarks_<?= $result_id ?>" title="<?= $auto_remarks ?>"><?= $auto_remarks ?></td>
                        <td class="col-award"><span class="<?= $award_class ?>"><?= $award_status === 'Awarded' ? '🏆 Awarded' : '🎖️ Not Awarded' ?></span></td>
                        <td class="col-edit">
                            <!-- ✅ Edit Button: Disabled if Promoted -->
                            <button class="btn-edit <?= $can_edit ? '' : 'disabled' ?>" 
                                    onclick="<?= $can_edit ? 'openEditForm(' . $result_id . ')' : 'return false' ?>" 
                                    title="<?= $can_edit ? 'Edit Result' : 'Promoted results cannot be edited' ?>"
                                    <?= $can_edit ? '' : 'disabled' ?>>
                                <i class="fas fa-pen"></i>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="10" class="empty-state"><i class="fas fa-clipboard-list"></i><br><br><strong>No results found</strong><br><?= ($search || $filter_grade || $filter_status || $filter_talent) ? 'Try adjusting filters.' : 'Upload results first.' ?></td></tr>
            <?php endif; ?>
        </tbody>
    </table>
    <div class="no-results-msg" id="noResultsMsg">No student matches "<span id="searchTerm"></span>"</div>
</div>

<?php if ($total_results > 0): ?>
    <p class="results-count" id="resultsCount">
        <?= (int)$total_results ?> result<?= $total_results !== 1 ? 's' : '' ?> 
        <?= ($search || $filter_grade || $filter_status || $filter_talent) ? '(filtered)' : '' ?>
        • Sorted: Marks ↓
    </p>
<?php endif; ?>

<!-- ✅ Floating Edit Form Modal (Foreground) -->
<div class="edit-form-overlay" id="editOverlay">
    <div class="edit-form-card">
        <div class="edit-form-header">
            <h3><i class="fas fa-pen"></i> Edit Result</h3>
            <button class="edit-form-close" onclick="closeEditForm()" aria-label="Close">&times;</button>
        </div>
        <form id="globalEditForm" onsubmit="saveEdit(event)">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <input type="hidden" name="action" value="update_result">
            <input type="hidden" name="result_id" id="edit_result_id">
            
            <div class="edit-form-body">
                <div class="edit-row">
                    <label for="edit_marks">Marks:</label>
                    <input type="number" id="edit_marks" name="marks" min="0" max="100" required placeholder="0-100">
                </div>
                <div class="edit-row">
                    <label for="edit_remarks">Remarks:</label>
                    <textarea id="edit_remarks" name="remarks" rows="3" maxlength="255" placeholder="Optional notes..."></textarea>
                </div>
            </div>
            
            <div class="edit-form-footer">
                <button type="button" class="btn-cancel" onclick="closeEditForm()">Cancel</button>
                <button type="submit" class="btn-save" id="editSaveBtn"><i class="fas fa-check"></i> Save Changes</button>
            </div>
            <div class="edit-message" id="editMessage"></div>
        </form>
    </div>
</div>

<script>
// 🔍 Live Search - Filter table rows as user types
const searchInput = document.getElementById('liveSearch');
const tableRows = document.querySelectorAll('#tableBody tr');
const noResultsMsg = document.getElementById('noResultsMsg');
const resultsCount = document.getElementById('resultsCount');
const searchTermSpan = document.getElementById('searchTerm');
const totalRows = tableRows.length;

searchInput?.addEventListener('input', function() {
    const query = this.value.toLowerCase().trim();
    let visibleCount = 0;
    
    tableRows.forEach(row => {
        if (row.querySelector('.empty-state')) return;
        
        const username = row.dataset.username || '';
        const name = row.dataset.name || '';
        
        if (username.includes(query) || name.includes(query)) {
            row.classList.remove('filtered');
            visibleCount++;
        } else {
            row.classList.add('filtered');
        }
    });
    
    if (visibleCount === 0 && query !== '') {
        noResultsMsg.classList.add('visible');
        searchTermSpan.textContent = query;
    } else {
        noResultsMsg.classList.remove('visible');
    }
    
    if (resultsCount) {
        resultsCount.innerHTML = `${visibleCount} of ${totalRows} shown ${query ? '• Search: "' + query + '"' : ''}`;
    }
});

// 📤 Export to CSV (Download functionality)
function exportToCSV() {
    const rows = document.querySelectorAll('.results-table tr');
    let csv = [];
    
    const headers = [];
    rows[0]?.querySelectorAll('th').forEach(th => {
        headers.push('"' + th.textContent.replace(/"/g, '""') + '"');
    });
    csv.push(headers.join(','));
    
    if (rows.length > 1 && !rows[1]?.querySelector('.empty-state')) {
        for (let i = 1; i < rows.length; i++) {
            if (rows[i].classList.contains('filtered')) continue;
            const row = [];
            rows[i].querySelectorAll('td').forEach(td => {
                const text = td.textContent.trim().replace(/"/g, '""');
                row.push('"' + text + '"');
            });
            csv.push(row.join(','));
        }
    }
    
    const blob = new Blob(['\ufeff' + csv.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = 'results_<?= date("Y-m-d") ?>.csv';
    link.click();
    URL.revokeObjectURL(link.href);
    
    const btn = document.querySelector('.btn-download');
    const originalIcon = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-check"></i>';
    setTimeout(() => { btn.innerHTML = originalIcon; }, 1500);
}

// ✏️ Floating Edit Form Functions (Foreground Modal)
let currentEditResultId = null;

function openEditForm(resultId) {
    currentEditResultId = resultId;
    
    // Get current values from table cells
    const marks = document.getElementById('marks_' + resultId)?.textContent.trim() || '';
    const remarksCell = document.getElementById('auto_remarks_' + resultId);
    const currentRemarks = remarksCell?.dataset.remarks || ''; // You can add data-remarks attribute if needed
    
    // Populate form
    document.getElementById('edit_result_id').value = resultId;
    document.getElementById('edit_marks').value = marks;
    document.getElementById('edit_remarks').value = ''; // Use existing remarks if stored
    
    // Reset message and button state
    const msgDiv = document.getElementById('editMessage');
    msgDiv.className = 'edit-message';
    msgDiv.textContent = '';
    document.getElementById('editSaveBtn').disabled = false;
    document.getElementById('editSaveBtn').innerHTML = '<i class="fas fa-check"></i> Save Changes';
    
    // Show modal overlay with animation
    const overlay = document.getElementById('editOverlay');
    overlay.classList.add('active');
    
    // Focus first input
    setTimeout(() => {
        document.getElementById('edit_marks').focus();
        document.getElementById('edit_marks').select();
    }, 100);
    
    // Prevent background scroll
    document.body.style.overflow = 'hidden';
}

function closeEditForm() {
    const overlay = document.getElementById('editOverlay');
    overlay.classList.remove('active');
    
    // Restore background scroll
    document.body.style.overflow = '';
    
    // Clear current ID
    currentEditResultId = null;
}

// Close modal when clicking outside the card
document.getElementById('editOverlay')?.addEventListener('click', function(e) {
    if (e.target === this) {
        closeEditForm();
    }
});

// Close modal on Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const overlay = document.getElementById('editOverlay');
        if (overlay?.classList.contains('active')) {
            closeEditForm();
        }
    }
});

async function saveEdit(event) {
    event.preventDefault();
    
    if (!currentEditResultId) return;
    
    const form = document.getElementById('globalEditForm');
    const formData = new FormData(form);
    const marksInput = document.getElementById('edit_marks');
    const msgDiv = document.getElementById('editMessage');
    const saveBtn = document.getElementById('editSaveBtn');
    
    // Validate marks client-side
    const marks = parseInt(marksInput.value);
    if (isNaN(marks) || marks < 0 || marks > 100) {
        msgDiv.className = 'edit-message error';
        msgDiv.textContent = '⚠️ Marks must be between 0 and 100';
        marksInput.focus();
        return;
    }
    
    // Disable button during request
    saveBtn.disabled = true;
    saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
    msgDiv.className = 'edit-message';
    msgDiv.textContent = '';
    
    try {
        const response = await fetch('', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams(formData)
        });
        
        const result = await response.json();
        
        if (result.success) {
            // Update table cells with new values
            const rowId = 'row_' + currentEditResultId;
            const row = document.getElementById(rowId);
            
            if (row) {
                document.getElementById('marks_' + currentEditResultId).textContent = result.data.marks;
                document.getElementById('grade_' + currentEditResultId).innerHTML = '<span class="' + result.data.grade_class + '"><strong>' + result.data.grade + '</strong></span>';
                document.getElementById('status_' + currentEditResultId).innerHTML = '<span class="status-badge ' + result.data.status_class + '">' + result.data.status + '</span>';
                document.getElementById('auto_remarks_' + currentEditResultId).textContent = result.data.auto_remarks;
                document.getElementById('auto_remarks_' + currentEditResultId).title = result.data.auto_remarks;
            }
            
            msgDiv.className = 'edit-message success';
            msgDiv.textContent = result.message;
            
            // Close form after short delay
            setTimeout(() => {
                closeEditForm();
                // Optional: reload to recalculate awards if status changed
                if (result.data.status === 'Promoted' || result.data.status === 'Pending') {
                    location.reload();
                }
            }, 1200);
        } else {
            msgDiv.className = 'edit-message error';
            msgDiv.textContent = result.message || '❌ Failed to update. Please try again.';
        }
    } catch (error) {
        console.error('Edit error:', error);
        msgDiv.className = 'edit-message error';
        msgDiv.textContent = '❌ Connection error. Please check your internet.';
    } finally {
        saveBtn.disabled = false;
        saveBtn.innerHTML = '<i class="fas fa-check"></i> Save Changes';
    }
}

// ===== Sidebar Toggle (matches header.php) =====
document.addEventListener('DOMContentLoaded', function() {
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    
    function toggleSidebar() {
        sidebar?.classList.toggle('active');
        document.body.classList.toggle('sidebar-open');
        if (menuToggle) {
            const isExpanded = sidebar?.classList.contains('active');
            menuToggle.setAttribute('aria-expanded', isExpanded ? 'true' : 'false');
        }
    }

    if (menuToggle) {
        menuToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            toggleSidebar();
        });
    }

    if (overlay) {
        overlay.addEventListener('click', function() {
            sidebar?.classList.remove('active');
            document.body.classList.remove('sidebar-open');
            if (menuToggle) menuToggle.setAttribute('aria-expanded', 'false');
        });
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const editOverlay = document.getElementById('editOverlay');
            if (editOverlay?.classList.contains('active')) {
                closeEditForm();
                return;
            }
            if (sidebar?.classList.contains('active')) {
                sidebar.classList.remove('active');
                document.body.classList.remove('sidebar-open');
                if (menuToggle) menuToggle.setAttribute('aria-expanded', 'false');
            }
        }
    });

    sidebar?.addEventListener('click', function(e) { e.stopPropagation(); });
});
</script>
</body>
</html>