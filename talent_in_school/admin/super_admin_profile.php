<?php
session_start();
$messages = [];

// 🔐 Ensure only Super Admin can access
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'super_admin') {
    header("Location: ../login/unified_login.php?role=super_admin");
    exit;
}

// Include PDO connection
include "../component/connect.php";

// 🔹 Fetch current super admin data
$stmt = $pdo->prepare("SELECT * FROM super_admins WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    session_destroy();
    header("Location: ../login/unified_login.php");
    exit;
}

/* ============================================
   🔐 SECURE PASSWORD VERIFICATION & AUTO-MIGRATION
   Handles: Hashed passwords, Legacy plain-text, Outdated hash algorithms
============================================ */
function verifyPassword($pdo, $userId, $inputPassword, $storedPassword) {
    $inputPassword = trim($inputPassword);
    
    // 1️⃣ Check properly hashed passwords
    if (password_verify($inputPassword, $storedPassword)) {
        // Auto-upgrade if hash algorithm/cost is outdated
        if (password_needs_rehash($storedPassword, PASSWORD_DEFAULT)) {
            $newHash = password_hash($inputPassword, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE super_admins SET password = ? WHERE id = ?")
                ->execute([$newHash, $userId]);
        }
        return true;
    }
    
    // 2️⃣ Fallback for legacy plain-text passwords (Auto-migrate to hash)
    if ($inputPassword === $storedPassword) {
        $hashed = password_hash($inputPassword, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE super_admins SET password = ? WHERE id = ?")
            ->execute([$hashed, $userId]);
        return true;
    }
    
    // 3️⃣ Mismatch
    return false;
}

// 🔍 Check if 'updated_at' column exists to prevent SQL "Unknown column" errors
$useUpdatedAt = false;
try {
    $colCheck = $pdo->query("SHOW COLUMNS FROM super_admins LIKE 'updated_at'")->fetch();
    if ($colCheck) $useUpdatedAt = true;
} catch (Exception $e) {
    $useUpdatedAt = false;
}

/* ============================================
   🔄 HANDLE PROFILE UPDATE (AJAX Compatible)
============================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 🔹 AJAX PASSWORD UPDATE
    if (isset($_POST['ajax_update_password'])) {
        header('Content-Type: application/json');

        $current_password = trim($_POST['current_password'] ?? '');
        $new_password     = trim($_POST['new_password'] ?? '');
        $confirm_password = trim($_POST['confirm_password'] ?? '');

        if (empty($current_password)) {
            echo json_encode(['success' => false, 'msg' => 'Current password is required.']);
            exit;
        }

        if (!verifyPassword($pdo, $_SESSION['user_id'], $current_password, $admin['password'])) {
            error_log("🔐 Password verification failed for user ID: {$_SESSION['user_id']}");
            echo json_encode(['success' => false, 'msg' => 'Current password is incorrect.']);
            exit;
        }

        if (strlen($new_password) < 8) {
            echo json_encode(['success' => false, 'msg' => 'New password must be at least 8 characters.']);
            exit;
        }

        if ($new_password !== $confirm_password) {
            echo json_encode(['success' => false, 'msg' => 'New passwords do not match.']);
            exit;
        }

        try {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            
            // Safe SQL: Adapts to your database schema automatically
            $sql = $useUpdatedAt 
                ? "UPDATE super_admins SET password = ?, updated_at = NOW() WHERE id = ?"
                : "UPDATE super_admins SET password = ? WHERE id = ?";
                
            $update = $pdo->prepare($sql);
            $update->execute([$hashed_password, $_SESSION['user_id']]);

            if ($update->rowCount() > 0) {
                echo json_encode(['success' => true, 'msg' => 'Password updated successfully!']);
            } else {
                echo json_encode(['success' => false, 'msg' => 'Failed to update password. Please try again.']);
            }
        } catch (PDOException $e) {
            error_log("💥 DB Update Error: " . $e->getMessage());
            echo json_encode(['success' => false, 'msg' => 'Database error occurred. Check server logs.']);
        }
        exit;
    }

    // 🔹 NORMAL FORM SUBMISSION (Fallback)
    if (isset($_POST['update_profile'])) {
        $current_password = trim($_POST['current_password'] ?? '');
        $new_password     = trim($_POST['new_password'] ?? '');
        $confirm_password = trim($_POST['confirm_password'] ?? '');
        $errors = [];

        if (!empty($new_password) || !empty($confirm_password)) {
            if (empty($current_password)) {
                $errors[] = "Current password is required.";
            } elseif (!verifyPassword($pdo, $_SESSION['user_id'], $current_password, $admin['password'])) {
                error_log("🔐 Password verification failed for user ID: {$_SESSION['user_id']}");
                $errors[] = "Current password is incorrect.";
            }
            if (strlen($new_password) < 8) $errors[] = "New password must be at least 8 characters.";
            if ($new_password !== $confirm_password) $errors[] = "New passwords do not match.";
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();
                if (!empty($new_password)) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $sql = $useUpdatedAt 
                        ? "UPDATE super_admins SET password = ?, updated_at = NOW() WHERE id = ?"
                        : "UPDATE super_admins SET password = ? WHERE id = ?";
                    $update = $pdo->prepare($sql);
                    $update->execute([$hashed_password, $_SESSION['user_id']]);
                }
                $pdo->commit();
                $messages[] = ["type" => "success", "text" => "Password updated successfully!"];
                
                // Refresh admin data
                $stmt->execute([$_SESSION['user_id']]);
                $admin = $stmt->fetch(PDO::FETCH_ASSOC);
            } catch (PDOException $e) {
                $pdo->rollBack();
                error_log("💥 Form Update Error: " . $e->getMessage());
                $messages[] = ["type" => "error", "text" => "Failed to update password. Please try again."];
            }
        } else {
            foreach ($errors as $error) {
                $messages[] = ["type" => "error", "text" => $error];
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile • Super Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    <style>
        .title {
            font-size: 2rem;
            color: #000;
            margin: 40px 0 25px;
            font-weight: 600;
            letter-spacing: 1px;
            position: relative;
            padding-bottom: 12px;
            display: block;
            width: 100%;
        }
        .title::after {
            content: '';
            position: absolute;
            bottom: 0; left: 0;
            width: 100%; height: 1px;
            background: #000;
            border-radius: 2px;
        }

        .content-wrapper {
            padding: 20px;
            transition: margin-left 0.3s ease;
            position: relative;
            z-index: 1;
            max-width: 1200px;
            margin: 0 auto;
        }
        
        /* ===== SIDEBAR ===== */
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
            padding: 10px 0;
        }
        .sidebar.active { left: 0; }
        .sidebar .nav-links {
            display: flex;
            flex-direction: column;
            height: 100%;
            margin: 0;
            padding: 10px 0;
        }
        .sidebar .nav-links li { flex-shrink: 0; }
        .sidebar .nav-links li:last-child {
            margin-top: auto;
            padding-top: 15px;
            border-top: 1px solid #f1f5f9;
        }

        @media (min-width: 993px) {
            body.sidebar-open .content-wrapper { margin-left: 280px; }
        }
        @media (max-width: 992px) {
            .content-wrapper { margin-left: 0; }
            .navbar h1 { display: none !important; }
            body.sidebar-open::before {
                content: '';
                position: fixed;
                top: 65px; left: 0; right: 0; bottom: 0;
                background: rgba(0,0,0,0.3);
                z-index: 999;
                animation: fadeIn 0.2s ease;
            }
        }

        /* ===== PROFILE CARD LAYOUT ===== */
        .profile-container {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 25px;
            margin-top: 10px;
            align-items: start;
        }
        
        @media (max-width: 992px) {
            .profile-container { 
                grid-template-columns: 1fr; 
                gap: 20px;
                display: flex;
                flex-direction: column;
                min-height: auto;
                padding-bottom: 30px;
            }
            .profile-card {
                position: static !important;
                width: 100%;
                margin-bottom: 15px;
            }
            .profile-form-card {
                width: 100%;
            }
        }

        .profile-card {
            background: white;
            border-radius: 16px;
            padding: 30px 25px;
            text-align: center;
            box-shadow: 0 4px 14px rgba(0,0,0,0.08);
            position: sticky;
            top: 100px;
        }
        
        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            color: white;
            font-size: 2.5rem;
            font-weight: 600;
            border: 4px solid #f8fafc;
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.25);
        }
        
        .profile-card h3 {
            font-size: 1.4rem;
            color: #1e293b;
            margin: 10px 0 5px;
            font-weight: 600;
        }
        
        .profile-card .role-badge {
            display: inline-block;
            background: #dbeafe;
            color: #1e40af;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
            margin-bottom: 15px;
        }
        
        .profile-card .info-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.95rem;
            color: #475569;
        }
        .profile-card .info-item:last-child { border-bottom: none; }
        .profile-card .info-item i {
            width: 20px;
            color: #6366f1;
        }

        .profile-form-card {
            background: white;
            border-radius: 16px;
            padding: 30px;
            box-shadow: 0 4px 14px rgba(0,0,0,0.08);
        }
        
        .form-section {
            margin-bottom: 30px;
            padding-bottom: 25px;
            border-bottom: 1px solid #e2e8f0;
        }
        .form-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }
        
        .form-section h4 {
            font-size: 1.2rem;
            color: #1e293b;
            margin: 0 0 20px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .form-section h4 i { color: #6366f1; }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }
        
        .input-group {
            margin-bottom: 18px;
            position: relative;
        }
        .input-group label {
            display: block;
            margin-bottom: 6px;
            font-weight: 500;
            color: #334155;
            font-size: 0.95rem;
        }
        .input-group input {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s;
            background: #f8fafc;
        }
        .input-group input:focus {
            border-color: #6366f1;
            outline: none;
            background: white;
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.12);
        }
        .input-group input[readonly] {
            background: #f1f5f9;
            cursor: not-allowed;
            color: #64748b;
        }
        .input-group small {
            display: block;
            margin-top: 5px;
            color: #64748b;
            font-size: 0.85rem;
        }
        
        .info-display {
            padding: 12px 16px;
            background: #f8fafc;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 1rem;
            color: #334155;
            min-height: 46px;
            display: flex;
            align-items: center;
            word-break: break-word;
        }
        .info-display strong {
            color: #6366f1;
            margin-right: 5px;
        }
        
        .toggle-password {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 1.1rem;
            color: #64748b;
            cursor: pointer;
            transition: color 0.2s;
            z-index: 2;
        }
        .toggle-password:hover { color: #6366f1; }
        
        .password-strength {
            height: 4px;
            background: #e2e8f0;
            border-radius: 2px;
            margin-top: 8px;
            overflow: hidden;
        }
        .password-strength-bar {
            height: 100%;
            width: 0%;
            background: #ef4444;
            transition: width 0.3s, background 0.3s;
        }
        
        .message {
            background: #fee2e2;
            color: #b91c1c;
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 0.95rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            animation: slideIn 0.3s ease;
        }
        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .message.success {
            background: #dcfce7;
            color: #166534;
            border-left: 4px solid #22c55e;
        }
        .message i.fa-times {
            cursor: pointer;
            opacity: 0.7;
            transition: opacity 0.2s;
        }
        .message i.fa-times:hover { opacity: 1; }
        
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 24px;
            background: linear-gradient(to right, #6366f1, #8b5cf6);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            min-width: 140px;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(99, 102, 241, 0.35);
        }
        .btn:active { transform: translateY(0); }
        
        .btn-outline {
            background: white;
            color: #6366f1;
            border: 2px solid #6366f1;
        }
        .btn-outline:hover {
            background: #6366f1;
            color: white;
        }
        
        .btn-danger {
            background: linear-gradient(to right, #ef4444, #f97316);
        }
        .btn-danger:hover {
            box-shadow: 0 8px 20px rgba(239, 68, 68, 0.35);
        }
        
        .btn-group {
            display: flex;
            gap: 12px;
            margin-top: 10px;
            flex-wrap: wrap;
        }
        
        .danger-zone {
            background: #fef2f2;
            border: 1px solid #fecaca;
            border-radius: 12px;
            padding: 20px;
            margin-top: 10px;
        }
        .danger-zone h4 {
            color: #b91c1c;
            margin: 0 0 10px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .danger-zone p {
            color: #7f1d1d;
            margin: 0 0 15px;
            font-size: 0.95rem;
        }
        
        .footer {
            text-align: center;
            padding: 25px 20px 30px;
            color: #64748b;
            font-size: 0.9rem;
            margin-top: 30px;
        }
        .footer a {
            color: #6366f1;
            text-decoration: none;
            font-weight: 500;
        }
        .footer a:hover { text-decoration: underline; }

        /* ===== CONFIRMATION MODAL ===== */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.6);
            z-index: 10000;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.2s ease;
        }
        .modal-overlay.active { display: flex; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        
        .modal-box {
            background: white;
            border-radius: 16px;
            padding: 24px;
            max-width: 450px;
            width: 90%;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            position: relative;
            animation: slideUp 0.3s ease;
        }
        @keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
        
        .modal-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 1px solid #e2e8f0;
        }
        .modal-header i {
            font-size: 1.3rem;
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
            color: #1e293b;
            margin: 0;
        }
        .modal-body {
            color: #334155;
            font-size: 0.95rem;
            line-height: 1.6;
            margin-bottom: 20px;
        }
        .modal-footer {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
        }
        .modal-close {
            position: absolute;
            top: 12px;
            right: 12px;
            background: none;
            border: none;
            font-size: 1.3rem;
            color: #94a3b8;
            cursor: pointer;
            padding: 4px;
            border-radius: 6px;
        }
        .modal-close:hover { color: #ef4444; background: #fee2e2; }
        
        .btn-cancel {
            padding: 10px 20px;
            border-radius: 8px;
            border: none;
            background: #f1f5f9;
            color: #475569;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-confirm {
            padding: 10px 20px;
            border-radius: 8px;
            border: none;
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            color: white;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-confirm:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.4);
        }
        .btn-confirm:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }
        
        .modal-status {
            margin-top: 15px;
            padding: 10px;
            border-radius: 6px;
            font-size: 0.9rem;
            display: none;
        }
        .modal-status.success { background: #dcfce7; color: #166534; }
        .modal-status.error { background: #fee2e2; color: #b91c1c; }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 992px) {
            .content-wrapper { padding: 15px; }
            .title { font-size: 1.7rem; margin: 30px 0 20px; padding-bottom: 10px; }
            .profile-card, .profile-form-card { padding: 25px 20px; border-radius: 14px; }
            .profile-avatar { width: 100px; height: 100px; font-size: 2rem; }
            .profile-card h3 { font-size: 1.3rem; }
            .profile-card .role-badge { font-size: 0.8rem; padding: 3px 10px; }
            .form-section h4 { font-size: 1.1rem; margin-bottom: 15px; }
            .input-group input { padding: 11px 14px; font-size: 0.95rem; }
            .info-display { padding: 10px 14px; font-size: 0.95rem; min-height: 44px; }
            .btn { padding: 11px 20px; font-size: 0.95rem; min-width: 130px; }
            .footer { padding: 20px 15px 25px; font-size: 0.85rem; margin-top: 20px; }
        }
        
        @media (max-width: 768px) {
            .content-wrapper { padding: 12px 10px; }
            .title { font-size: 1.5rem; margin: 25px 0 18px; }
            .profile-card, .profile-form-card { padding: 22px 18px; }
            .profile-avatar { width: 90px; height: 90px; font-size: 1.8rem; margin-bottom: 15px; }
            .profile-card h3 { font-size: 1.2rem; margin: 8px 0 4px; }
            .profile-card .info-item { font-size: 0.9rem; padding: 8px 0; }
            .form-grid { grid-template-columns: 1fr; gap: 15px; }
            .input-group { margin-bottom: 15px; }
            .input-group label { font-size: 0.9rem; margin-bottom: 5px; }
            .input-group input { padding: 10px 14px; font-size: 0.9rem; }
            .toggle-password { right: 12px; font-size: 1rem; }
            .info-display { padding: 9px 12px; font-size: 0.9rem; }
            .btn-group { flex-direction: column; gap: 10px; }
            .btn { width: 100%; padding: 12px 20px; justify-content: center; }
            .footer { padding: 18px 12px 22px; font-size: 0.8rem; }
        }
        
        @media (max-width: 576px) {
            .content-wrapper { padding: 10px 8px; }
            .title { font-size: 1.4rem; margin: 20px 0 15px; padding-bottom: 8px; }
            .profile-card, .profile-form-card { padding: 20px 16px; border-radius: 12px; }
            .profile-avatar { width: 80px; height: 80px; font-size: 1.6rem; border-width: 3px; }
            .profile-card h3 { font-size: 1.15rem; }
            .profile-card .role-badge { font-size: 0.75rem; padding: 2px 8px; }
            .profile-card .info-item { font-size: 0.85rem; gap: 8px; }
            .profile-card .info-item i { width: 18px; font-size: 0.9rem; }
            .form-section { margin-bottom: 25px; padding-bottom: 20px; }
            .form-section h4 { font-size: 1.05rem; margin-bottom: 12px; }
            .form-section small { font-size: 0.8rem; }
            .input-group label { font-size: 0.85rem; }
            .input-group input { padding: 10px 12px; font-size: 0.9rem; border-radius: 8px; }
            .input-group small { font-size: 0.8rem; margin-top: 4px; }
            .toggle-password { right: 10px; font-size: 0.95rem; }
            .password-strength { margin-top: 6px; }
            .info-display { padding: 8px 12px; font-size: 0.9rem; min-height: 42px; border-radius: 8px; }
            .message { padding: 10px 14px; font-size: 0.9rem; margin-bottom: 15px; }
            .btn { padding: 11px 18px; font-size: 0.9rem; border-radius: 8px; }
            .footer { padding: 15px 10px 20px; font-size: 0.75rem; margin-top: 15px; }
        }
        
        @media (max-width: 375px) {
            .content-wrapper { padding: 8px 6px; }
            .title { font-size: 1.3rem; margin: 18px 0 12px; }
            .profile-card, .profile-form-card { padding: 18px 14px; }
            .profile-avatar { width: 70px; height: 70px; font-size: 1.4rem; }
            .profile-card h3 { font-size: 1.1rem; }
            .form-section h4 { font-size: 1rem; }
            .input-group input { padding: 9px 12px; font-size: 0.85rem; }
            .btn { padding: 10px 16px; font-size: 0.85rem; }
            .footer { font-size: 0.7rem; }
        }
        
        @supports (padding: max(0px)) {
            @media (max-width: 992px) {
                .content-wrapper {
                    padding-left: max(15px, env(safe-area-inset-left));
                    padding-right: max(15px, env(safe-area-inset-right));
                }
            }
        }
    </style>
</head>
<body>

    <?php include 'super_admin_header.php'; ?>

    <div class="content-wrapper">
        <h1 class="title">My Profile</h1>

        <!-- Messages -->
        <?php if(!empty($messages)): ?>
            <?php foreach($messages as $msg): ?>
                <div class="message <?= $msg['type'] === 'success' ? 'success' : '' ?>">
                    <span>
                        <i class="fas <?= $msg['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
                        <?= htmlspecialchars($msg['text']) ?>
                    </span>
                    <i class="fas fa-times" onclick="this.parentElement.remove();"></i>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="profile-container">
            <!-- Profile Sidebar Card -->
            <div class="profile-card">
                <div class="profile-avatar">
                    <?= strtoupper(substr($admin['name'], 0, 1)) ?>
                </div>
                <h3><?= htmlspecialchars($admin['name']) ?></h3>
                <span class="role-badge"><i class="fas fa-shield-alt"></i> Super Administrator</span>
                
                <div class="info-item">
                    <i class="fas fa-envelope"></i>
                    <span><?= htmlspecialchars($admin['email']) ?></span>
                </div>
                <div class="info-item">
                    <i class="fas fa-calendar-check"></i>
                    <span>Member since: <?= date('M Y', strtotime($admin['created_at'] ?? 'now')) ?></span>
                </div>
                <div class="info-item">
                    <i class="fas fa-sync-alt"></i>
                    <span>Last update: <?= date('M d, Y', strtotime($admin['updated_at'] ?? $admin['created_at'] ?? 'now')) ?></span>
                </div>
                
                <div style="margin-top: 25px; padding-top: 20px; border-top: 1px solid #e2e8f0;">
                    <!--<a href="../login/unified_login.php?logout=true" class="btn btn-outline" style="width: 100%; justify-content: center;">
                        <i class="fas fa-sign-out-alt"></i> Sign Out
                    </a>-->
                </div>
            </div>

            <!-- Profile Form Card -->
            <div class="profile-form-card">
                <form method="POST" id="profileForm">
                    
                    <!-- Basic Information (READ-ONLY) -->
                    <div class="form-section">
                        <h4><i class="fas fa-user"></i> Basic Information</h4>
                        <small style="display:block; margin-bottom:15px; color:#64748b;">
                            <i class="fas fa-lock"></i> Name and email are managed by system administrator
                        </small>
                        <div class="form-grid">
                            <div class="input-group">
                                <label>Full Name</label>
                                <div class="info-display">
                                    <?= htmlspecialchars($admin['name']) ?>
                                </div>
                            </div>
                            <div class="input-group">
                                <label>Email Address</label>
                                <div class="info-display">
                                    <?= htmlspecialchars($admin['email']) ?>
                                </div>
                                <small style="margin-top:8px">This email is used for login and notifications</small>
                            </div>
                        </div>
                    </div>

                    <!-- Change Password -->
                    <div class="form-section">
                        <h4><i class="fas fa-lock"></i> Change Password</h4>
                        <small style="display:block; margin-bottom:15px; color:#64748b;">
                            <i class="fas fa-info-circle"></i> Leave blank to keep current password
                        </small>
                        
                        <div class="input-group">
                            <label for="current_password">Current Password</label>
                            <input type="password" name="current_password" id="current_password" 
                                   autocomplete="current-password">
                            <i class="fas fa-eye toggle-password" data-target="current_password"></i>
                        </div>
                        
                        <div class="form-grid">
                            <div class="input-group">
                                <label for="new_password">New Password</label>
                                <input type="password" name="new_password" id="new_password" 
                                       minlength="8" autocomplete="new-password">
                                <i class="fas fa-eye toggle-password" data-target="new_password"></i>
                                <div class="password-strength">
                                    <div class="password-strength-bar" id="strengthBar"></div>
                                </div>
                                <small>Minimum 8 characters</small>
                            </div>
                            <div class="input-group">
                                <label for="confirm_password">Confirm New Password</label>
                                <input type="password" name="confirm_password" id="confirm_password" 
                                       autocomplete="new-password">
                                <i class="fas fa-eye toggle-password" data-target="confirm_password"></i>
                            </div>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="btn-group">
                        <button type="button" id="updatePasswordBtn" class="btn">
                            <i class="fas fa-save"></i> Update Password
                        </button>
                        <a href="super_admin_home.php" class="btn btn-outline">
                            <i class="fas fa-arrow-left"></i> Back to Dashboard
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Footer -->
        <div class="footer">
            <p>&copy; <?php echo date('Y'); ?> • Design and Developed by <a href="developer_info.php">barakaTech</a> • All rights reserved</p>
        </div>
    </div>

    <!-- 🔐 PASSWORD UPDATE CONFIRMATION MODAL -->
    <div class="modal-overlay" id="confirmModal">
        <div class="modal-box">
            <button class="modal-close" id="modalClose">&times;</button>
            <div class="modal-header">
                <i class="fas fa-shield-alt" style="color:#6366f1; background:#dbeafe;"></i>
                <h3>Confirm Password Update</h3>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to update your password?</p>
                <ul style="margin:10px 0 0 20px; color:#64748b; font-size:0.9rem;">
                    <li>You will need to use the new password for future logins</li>
                    <li>All active sessions will remain valid</li>
                    <li>This action cannot be undone</li>
                </ul>
            </div>
            <div class="modal-footer">
                <button class="btn-cancel" id="modalCancel">Cancel</button>
                <button class="btn-confirm" id="modalConfirm">Yes, Update Password</button>
            </div>
            <div class="modal-status" id="modalStatus"></div>
        </div>
    </div>

    <script>
    // ===== Password Toggle Functionality =====
    document.querySelectorAll('.toggle-password').forEach(toggle => {
        toggle.addEventListener('click', function() {
            const targetId = this.getAttribute('data-target');
            const field = document.getElementById(targetId);
            if (field) {
                field.type = field.type === 'password' ? 'text' : 'password';
                this.classList.toggle('fa-eye');
                this.classList.toggle('fa-eye-slash');
            }
        });
    });

    // ===== Password Strength Meter =====
    const newPassword = document.getElementById('new_password');
    const strengthBar = document.getElementById('strengthBar');
    
    if (newPassword && strengthBar) {
        newPassword.addEventListener('input', function() {
            const val = this.value;
            let strength = 0;
            
            if (val.length >= 8) strength += 25;
            if (val.match(/[a-z]+/)) strength += 25;
            if (val.match(/[A-Z]+/)) strength += 25;
            if (val.match(/[0-9!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]+/)) strength += 25;
            
            strengthBar.style.width = strength + '%';
            
            if (strength <= 25) {
                strengthBar.style.background = '#ef4444';
            } else if (strength <= 50) {
                strengthBar.style.background = '#f97316';
            } else if (strength <= 75) {
                strengthBar.style.background = '#eab308';
            } else {
                strengthBar.style.background = '#22c55e';
            }
        });
    }

    // ===== CONFIRMATION MODAL LOGIC =====
    const confirmModal = document.getElementById('confirmModal');
    const modalStatus = document.getElementById('modalStatus');
    const updatePasswordBtn = document.getElementById('updatePasswordBtn');
    const modalConfirm = document.getElementById('modalConfirm');
    const modalCancel = document.getElementById('modalCancel');
    const modalClose = document.getElementById('modalClose');
    
    // Open modal on button click
    updatePasswordBtn?.addEventListener('click', function() {
        const currentPass = document.getElementById('current_password')?.value.trim();
        const newPass = document.getElementById('new_password')?.value.trim();
        const confirmPass = document.getElementById('confirm_password')?.value.trim();
        
        // Client-side validation before showing modal
        if (!currentPass) {
            alert('Current password is required.');
            document.getElementById('current_password')?.focus();
            return;
        }
        if (!newPass) {
            alert('New password is required.');
            document.getElementById('new_password')?.focus();
            return;
        }
        if (newPass.length < 8) {
            alert('New password must be at least 8 characters.');
            document.getElementById('new_password')?.focus();
            return;
        }
        if (newPass !== confirmPass) {
            alert('New passwords do not match.');
            document.getElementById('confirm_password')?.focus();
            return;
        }
        
        // Show confirmation modal
        modalStatus.style.display = 'none';
        modalStatus.className = 'modal-status';
        modalConfirm.disabled = false;
        modalConfirm.textContent = 'Yes, Update Password';
        confirmModal.classList.add('active');
        document.body.style.overflow = 'hidden';
    });
    
    // Close modal functions
    function closeModal() {
        confirmModal.classList.remove('active');
        document.body.style.overflow = '';
        modalStatus.style.display = 'none';
    }
    
    modalCancel?.addEventListener('click', closeModal);
    modalClose?.addEventListener('click', closeModal);
    confirmModal?.addEventListener('click', function(e) {
        if (e.target === confirmModal) closeModal();
    });
    
    // Confirm and submit via AJAX
    modalConfirm?.addEventListener('click', async function() {
        this.disabled = true;
        this.textContent = 'Updating...';
        modalStatus.style.display = 'none';
        
        const formData = new FormData();
        formData.append('ajax_update_password', '1');
        formData.append('current_password', document.getElementById('current_password').value);
        formData.append('new_password', document.getElementById('new_password').value);
        formData.append('confirm_password', document.getElementById('confirm_password').value);
        
        try {
            const response = await fetch('', { method: 'POST', body: formData });
            const data = await response.json();
            
            if (data.success) {
                modalStatus.textContent = data.msg;
                modalStatus.className = 'modal-status success';
                modalStatus.style.display = 'block';
                
                // Clear password fields
                document.getElementById('current_password').value = '';
                document.getElementById('new_password').value = '';
                document.getElementById('confirm_password').value = '';
                if (strengthBar) strengthBar.style.width = '0%';
                
                // Auto-close and refresh after success
                setTimeout(() => {
                    closeModal();
                    location.reload();
                }, 1500);
            } else {
                modalStatus.textContent = data.msg;
                modalStatus.className = 'modal-status error';
                modalStatus.style.display = 'block';
                this.disabled = false;
                this.textContent = 'Yes, Update Password';
            }
        } catch (err) {
            modalStatus.textContent = 'Network error. Please try again.';
            modalStatus.className = 'modal-status error';
            modalStatus.style.display = 'block';
            this.disabled = false;
            this.textContent = 'Yes, Update Password';
        }
    });

    // ===== Auto-hide success messages after 5 seconds =====
    document.querySelectorAll('.message.success').forEach(msg => {
        setTimeout(() => {
            msg.style.opacity = '0';
            msg.style.transform = 'translateY(-10px)';
            setTimeout(() => msg.remove(), 300);
        }, 5000);
    });

    // ===== Sidebar Toggle =====
    document.addEventListener('DOMContentLoaded', function() {
        const menuToggle = document.getElementById('menuToggle');
        const sidebar = document.getElementById('sidebar');
        
        function toggleSidebar() {
            sidebar?.classList.toggle('active');
            document.body.classList.toggle('sidebar-open');
            if (menuToggle) menuToggle.setAttribute('aria-expanded', sidebar?.classList.contains('active'));
        }

        if (menuToggle) {
            menuToggle.addEventListener('click', function(e) {
                e.stopPropagation(); 
                toggleSidebar();
            });
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && sidebar?.classList.contains('active')) {
                sidebar.classList.remove('active');
                document.body.classList.remove('sidebar-open');
            }
        });

        document.addEventListener('click', function(e) {
            if (window.innerWidth <= 992 && sidebar?.classList.contains('active') &&
                !sidebar.contains(e.target) && !menuToggle?.contains(e.target)) {
                sidebar.classList.remove('active');
                document.body.classList.remove('sidebar-open');
            }
        });

        sidebar?.addEventListener('click', function(e) { e.stopPropagation(); });
    });
    </script>
</body>
</html>