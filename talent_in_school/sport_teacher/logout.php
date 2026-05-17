<?php
session_start();

// 🔐 Clear "Remember Me" token from database
if (isset($_SESSION['user_id']) && isset($_SESSION['user_role'])) {
    include "../component/connect.php";
    
    $role = $_SESSION['user_role'];
    $user_id = $_SESSION['user_id'];
    
    $table_map = [
        'super_admin' => ['table' => 'super_admins', 'id_field' => 'id'],
        'district_manager' => ['table' => 'district_managers', 'id_field' => 'id'],
        'sport_teacher' => ['table' => 'sport_teachers', 'id_field' => 'teacher_id'],
        'student' => ['table' => 'students', 'id_field' => 'id']
    ];
    
    if (isset($table_map[$role])) {
        $config = $table_map[$role];
        try {
            $stmt = $pdo->prepare("
                UPDATE {$config['table']} 
                SET remember_token = NULL, token_expires_at = NULL 
                WHERE {$config['id_field']} = ?
            ");
            $stmt->execute([$user_id]);
        } catch (PDOException $e) {
            error_log("Logout token clear error: " . $e->getMessage());
        }
    }
}

// 🍪 Delete remember_token cookie
if (isset($_COOKIE['remember_token'])) {
    $base_path = '/talent_in_school';
    
    setcookie('remember_token', '', [
        'expires' => time() - 3600,
        'path' => $base_path,
        'secure' => false,
        'httponly' => true,
        'samesite' => 'Strict'
    ]);
    unset($_COOKIE['remember_token']);
}

// Delete remembered_identifier cookie
if (isset($_COOKIE['remembered_identifier'])) {
    $base_path = '/talent_in_school';
    
    setcookie('remembered_identifier', '', [
        'expires' => time() - 3600,
        'path' => $base_path,
        'secure' => false,
        'httponly' => false,
        'samesite' => 'Lax'
    ]);
    unset($_COOKIE['remembered_identifier']);
}

// Destroy session
$_SESSION = array();

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $params["path"],
        'domain' => $params["domain"],
        'secure' => $params["secure"],
        'httponly' => $params["httponly"],
        'samesite' => $params["samesite"] ?? ''
    ]);
}

session_destroy();

// Redirect with cache-busting
$redirect_url = '/talent_in_school/login/unified_login.php?logged_out=1&' . time();
header("Location: $redirect_url");
exit;
?>