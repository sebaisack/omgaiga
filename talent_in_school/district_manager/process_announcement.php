<?php
session_start();
include "../component/connect.php";

// 🔐 SECURITY FIX: Set JSON header for AJAX endpoint
header('Content-Type: application/json');

// 🔐 SECURITY FIX: Standardized authentication check (matches what login.php sets)
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'district_manager') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

// 🔐 SECURITY FIX: Get standardized session keys for scoping
$dm_region   = $_SESSION['region'] ?? '';
$dm_district = $_SESSION['district'] ?? '';
$dm_user_id  = $_SESSION['user_id'];

// 2. CSRF Validation
if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
    exit;
}

// 3. Input Sanitization & Validation
$title       = trim($_POST['title'] ?? '');
$description = trim($_POST['description'] ?? '');
$talent      = trim($_POST['talent_category'] ?? '');
$venue       = trim($_POST['venue'] ?? '');
$start_date  = $_POST['start_date'] ?? '';
$start_time  = $_POST['start_time'] ?? '';
$end_date    = $_POST['end_date'] ?? '';
$end_time    = $_POST['end_time'] ?? '';
$requirements= trim($_POST['requirements'] ?? '');

if (!$title || !$talent || !$venue || !$start_date || !$start_time || !$end_date || !$end_time) {
    echo json_encode(['success' => false, 'message' => 'All required fields must be filled.']);
    exit;
}

// Validate datetime order
$start_dt = strtotime("$start_date $start_time");
$end_dt   = strtotime("$end_date $end_time");
if ($end_dt <= $start_dt) {
    echo json_encode(['success' => false, 'message' => 'End time must be after start time.']);
    exit;
}

// 4. Database Insert
try {
    // ✅ SECURITY FIX: Use already-included $pdo from connect.php (removed duplicate require)
    
    // 🔐 SECURITY FIX: Insert with region/district scoping to enforce data isolation
    $stmt = $pdo->prepare("
        INSERT INTO announcements 
        (title, description, talent_category, venue, start_date, start_time, end_date, end_time, requirements, created_by, region, district) 
        VALUES (:title, :desc, :talent, :venue, :sd, :st, :ed, :et, :req, :uid, :region, :district)
    ");
    
    $stmt->execute([
        ':title'    => $title,
        ':desc'     => $description,
        ':talent'   => $talent,
        ':venue'    => $venue,
        ':sd'       => $start_date,
        ':st'       => $start_time,
        ':ed'       => $end_date,
        ':et'       => $end_time,
        ':req'      => $requirements,
        ':uid'      => $dm_user_id,
        ':region'   => $dm_region,      // 🔐 Added: scope to manager's region
        ':district' => $dm_district     // 🔐 Added: scope to manager's district
    ]);

    // Rotate CSRF token
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    
    echo json_encode(['success' => true, 'message' => 'Announcement published successfully!', 'new_csrf' => $_SESSION['csrf_token']]);
} catch (PDOException $e) {
    error_log($e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error. Please try again later.']);
}
?>