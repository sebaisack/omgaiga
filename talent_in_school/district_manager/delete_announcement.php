<?php
session_start();
include "../component/connect.php";

header('Content-Type: application/json');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$response = ['success' => false, 'message' => ''];

try {
    // 🔍 Flexible auth check - adjust to match your login system
    $is_logged_in = 
        (isset($_SESSION['district_manager_logged_in']) && $_SESSION['district_manager_logged_in'] === true) ||
        (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'district_manager') ||
        (isset($_SESSION['district_manager_id']) && !empty($_SESSION['district_manager_id']));
    
    if (!$is_logged_in) {
        // 🔍 Debug: log what's missing
        error_log("Auth failed. Session: " . print_r($_SESSION, true));
        throw new Exception("Unauthorized access");
    }

    // 🔐 CSRF Validation
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        throw new Exception("Invalid security token");
    }

    // 📥 Get & validate ID
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$id) {
        throw new Exception("Invalid announcement ID");
    }

    // 🔐 Get user ID from session (adjust key name to match your login)
    $current_user_id = $_SESSION['district_manager_id'] ?? $_SESSION['user_id'] ?? null;
    if (!$current_user_id) {
        throw new Exception("User ID not found in session");
    }

    // 🔐 Verify announcement exists and belongs to this user
    $stmt = $pdo->prepare("SELECT id, created_by FROM announcements WHERE id = ?");
    $stmt->execute([$id]);
    $announcement = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$announcement) {
        throw new Exception("Announcement not found");
    }

    // Allow deletion if: user created it OR is super admin (optional)
    if ($announcement['created_by'] != $current_user_id) {
        // Optional: allow if user has admin role
        // if ($_SESSION['user_role'] !== 'admin') {
        throw new Exception("You can only delete your own announcements");
        // }
    }

    // 🗑️ Perform deletion
    $delete = $pdo->prepare("DELETE FROM announcements WHERE id = ?");
    $delete->execute([$id]);

    $response = ['success' => true, 'message' => 'Announcement deleted successfully'];

} catch (Exception $e) {
    error_log("Delete error: " . $e->getMessage());
    $response = ['success' => false, 'message' => $e->getMessage()];
}

echo json_encode($response);
exit;