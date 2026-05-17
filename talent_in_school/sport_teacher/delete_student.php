<?php
session_start();
include "../component/connect.php";

// 🔐 Validate session: Must be sport_teacher
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'sport_teacher') {
    header("Location: ../login/unified_login.php?role=sport_teacher");
    exit;
}

// 🔐 Validate required session data
if (!isset($_SESSION['user_id'], $_SESSION['school_id'])) {
    session_destroy();
    header("Location: ../login/unified_login.php?error=session_expired");
    exit;
}

$school_id = $_SESSION['school_id'];
$teacher_id = $_SESSION['user_id'];

// 🔐 Validate CSRF token
$provided_csrf = $_GET['csrf'] ?? '';
if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $provided_csrf)) {
    header("Location: view_student.php?error=invalid_csrf");
    exit;
}

// 🔐 Validate and sanitize student ID
$student_id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
if (!$student_id || $student_id <= 0) {
    header("Location: view_student.php?error=invalid_id");
    exit;
}

// 🔐 CRITICAL: Verify student belongs to THIS teacher's school (prevent IDOR)
$check_stmt = $pdo->prepare("SELECT id, student_name FROM students WHERE id = ? AND school_id = ?");
$check_stmt->execute([$student_id, $school_id]);
$student = $check_stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    // Student not found OR belongs to different school — deny deletion
    header("Location: view_student.php?error=not_found");
    exit;
}

// 🔐 Perform deletion using prepared statement
try {
    $delete_stmt = $pdo->prepare("DELETE FROM students WHERE id = ? AND school_id = ?");
    $delete_stmt->execute([$student_id, $school_id]);
    
    if ($delete_stmt->rowCount() > 0) {
        // ✅ Success: Redirect with success message
        header("Location: view_student.php?success=deleted&name=" . urlencode($student['student_name']));
        exit;
    } else {
        // ❌ Unexpected: No rows affected despite validation
        header("Location: view_student.php?error=delete_failed");
        exit;
    }
} catch (PDOException $e) {
    error_log("Delete student error: " . $e->getMessage());
    header("Location: view_student.php?error=system_error");
    exit;
}
?>