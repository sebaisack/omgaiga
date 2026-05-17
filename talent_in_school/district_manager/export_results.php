<?php
session_start();
include "../component/connect.php";

// ✅ SECURITY: Standardized authentication check
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'district_manager') {
    header("Location: /talent_in_school/login/unified_login.php?role=district_manager");
    exit;
}

// 🔐 Session scope
$dm_region   = $_SESSION['region'] ?? '';
$dm_district = $_SESSION['district'] ?? '';

if (empty($dm_region) || empty($dm_district)) {
    die("Error: Invalid session scope.");
}

// ✅ Get filters from URL (same as view page)
$school_filter = trim($_GET['school_filter'] ?? '');
$talent_filter = trim($_GET['talent_filter'] ?? '');
$status_filter = trim($_GET['status_filter'] ?? '');
$search_term   = trim($_GET['q'] ?? '');

// ✅ Build query with scope + filters
$query = "SELECT 
            sch.school_name,
            s.student_name,
            s.username,
            s.talent,
            dr.total_score,
            dr.grade,
            dr.grade_point,
            dr.remarks,
            dr.status,
            dr.uploaded_at
          FROM district_result dr 
          JOIN students s ON dr.student_id = s.id 
          JOIN schools sch ON s.school_id = sch.school_id 
          WHERE sch.region = ? AND sch.district = ?";
$params = [$dm_region, $dm_district];

if (!empty($school_filter)) { $query .= " AND sch.school_id = ?"; $params[] = $school_filter; }
if (!empty($talent_filter)) { $query .= " AND dr.talent_name = ?"; $params[] = $talent_filter; }
if (!empty($status_filter) && in_array($status_filter, ['Pending', 'Not Pending'])) { 
    $query .= " AND dr.status = ?"; $params[] = $status_filter; 
}
if (!empty($search_term)) {
    $sp = "%$search_term%";
    $query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR dr.talent_name LIKE ? OR sch.school_name LIKE ?)";
    $params = array_merge($params, [$sp, $sp, $sp, $sp]);
}

$query .= " ORDER BY sch.school_name ASC, s.student_name ASC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ✅ Set headers for CSV download
$filename = "district_results_" . strtolower(str_replace(' ', '_', $dm_district)) . "_" . date('Y-m-d') . ".csv";
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

// ✅ Open output stream
$output = fopen('php://output', 'w');

// ✅ Add BOM for Excel UTF-8 compatibility
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// ✅ CSV Header Row
fputcsv($output, [
    'School',
    'Student Name',
    'Username',
    'Talent',
    'Total Marks (%)',
    'Grade',
    'Grade Point',
    'Remarks',
    'Status',
    'Uploaded Date'
]);

// ✅ Data Rows
foreach ($results as $row) {
    fputcsv($output, [
        $row['school_name'],
        $row['student_name'],
        $row['username'],
        $row['talent'] ?? '',
        $row['total_score'],
        $row['grade'],
        $row['grade_point'],
        $row['remarks'] ?? '',
        $row['status'],
        date('Y-m-d H:i', strtotime($row['uploaded_at']))
    ]);
}

fclose($output);
exit;
?>