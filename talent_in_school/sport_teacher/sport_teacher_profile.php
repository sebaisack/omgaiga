<?php
session_start();
$messages = [];

// 🔐 Ensure only Sport Teacher can access
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'sport_teacher') {
    header("Location: ../login/unified_login.php?role=sport_teacher");
    exit;
}

include "../component/connect.php";

// 🔹 Fetch current sport teacher data
$stmt = $pdo->prepare("SELECT * FROM sport_teachers WHERE teacher_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$teacher) {
    session_unset();
    session_destroy();
    header("Location: ../login/unified_login.php?role=sport_teacher");
    exit;
}

// 🔹 Image path handling
$db_img = $teacher['profile_image'] ?? '';
$clean_img = ltrim($db_img, '/');
$server_img_path = !empty($clean_img) ? __DIR__ . '/../' . $clean_img : '';
$web_img_src = !empty($clean_img) ? '../' . $clean_img : '';
$has_valid_image = !empty($clean_img) && file_exists($server_img_path) && is_readable($server_img_path);

// 🔹 CSRF Token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ============================================
   🔍 CHECK IF 'updated_at' COLUMN EXISTS
============================================ */
$useUpdatedAt = false;
try {
    $colCheck = $pdo->query("SHOW COLUMNS FROM sport_teachers LIKE 'updated_at'")->fetch();
    if ($colCheck) $useUpdatedAt = true;
} catch (Exception $e) {
    $useUpdatedAt = false;
}

/* ============================================
   🔐 SECURE PASSWORD VERIFICATION & AUTO-MIGRATION
============================================ */
function verifyTeacherPassword($pdo, $teacherId, $inputPassword, $storedPassword) {
    $inputPassword = trim($inputPassword);
    
    // 1️⃣ Check properly hashed passwords
    if (password_verify($inputPassword, $storedPassword)) {
        if (password_needs_rehash($storedPassword, PASSWORD_DEFAULT)) {
            $newHash = password_hash($inputPassword, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE sport_teachers SET password = ? WHERE teacher_id = ?")
                ->execute([$newHash, $teacherId]);
        }
        return true;
    }
    
    // 2️⃣ Fallback for legacy plain-text passwords (Auto-migrate)
    if ($inputPassword === $storedPassword) {
        $hashed = password_hash($inputPassword, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE sport_teachers SET password = ? WHERE teacher_id = ?")
            ->execute([$hashed, $teacherId]);
        return true;
    }
    
    return false;
}

/* ============================================
   📤 HANDLE PROFILE IMAGE UPLOAD
============================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_profile_image'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $messages[] = ["type" => "error", "text" => "Security token mismatch."];
    } elseif (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['profile_image'];
        $allowed = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
        $max_size = 5 * 1024 * 1024;
        
        if (!in_array($file['type'], $allowed)) {
            $messages[] = ["type" => "error", "text" => "Invalid file type. Use JPG, PNG, or WebP."];
        } elseif ($file['size'] > $max_size) {
            $messages[] = ["type" => "error", "text" => "File too large. Max 5MB."];
        } else {
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $new_name = 'st_' . $_SESSION['user_id'] . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            $upload_dir = __DIR__ . '/../upload_img/profiles/';
            $upload_path = $upload_dir . $new_name;
            
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            
            if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                // Delete old image if exists
                if ($has_valid_image && file_exists($server_img_path)) {
                    unlink($server_img_path);
                }
                
                $db_path = 'upload_img/profiles/' . $new_name;
                $sql = $useUpdatedAt 
                    ? "UPDATE sport_teachers SET profile_image = ?, updated_at = NOW() WHERE teacher_id = ?"
                    : "UPDATE sport_teachers SET profile_image = ? WHERE teacher_id = ?";
                $update = $pdo->prepare($sql);
                
                if ($update->execute([$db_path, $_SESSION['user_id']])) {
                    $messages[] = ["type" => "success", "text" => "Profile picture updated!"];
                    // Refresh image variables
                    $clean_img = $db_path;
                    $server_img_path = __DIR__ . '/../' . $clean_img;
                    $web_img_src = '../' . $clean_img;
                    $has_valid_image = file_exists($server_img_path);
                } else {
                    if (file_exists($upload_path)) unlink($upload_path);
                    $messages[] = ["type" => "error", "text" => "Failed to save picture."];
                }
            } else {
                $messages[] = ["type" => "error", "text" => "Upload failed."];
            }
        }
    } else {
        $messages[] = ["type" => "error", "text" => "No image selected."];
    }
}

/* ============================================
   🗑️ HANDLE IMAGE DELETE
============================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_profile_image'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $messages[] = ["type" => "error", "text" => "Security token mismatch."];
    } elseif ($has_valid_image) {
        if (file_exists($server_img_path)) unlink($server_img_path);
        
        $sql = $useUpdatedAt 
            ? "UPDATE sport_teachers SET profile_image = NULL, updated_at = NOW() WHERE teacher_id = ?"
            : "UPDATE sport_teachers SET profile_image = NULL WHERE teacher_id = ?";
        $update = $pdo->prepare($sql);
        
        if ($update->execute([$_SESSION['user_id']])) {
            $messages[] = ["type" => "success", "text" => "Profile picture removed!"];
            $has_valid_image = false;
            $clean_img = $web_img_src = '';
        } else {
            $messages[] = ["type" => "error", "text" => "Failed to remove picture."];
        }
    }
}

/* ============================================
   🔐 HANDLE PASSWORD UPDATE
============================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $messages[] = ["type" => "error", "text" => "Security token mismatch."];
    } else {
        $current = trim($_POST['current_password'] ?? '');
        $new = trim($_POST['new_password'] ?? '');
        $confirm = trim($_POST['confirm_password'] ?? '');
        $errors = [];
        
        if (!empty($new) || !empty($confirm)) {
            if (empty($current)) {
                $errors[] = "Current password required.";
            } elseif (!verifyTeacherPassword($pdo, $_SESSION['user_id'], $current, $teacher['password'])) {
                error_log("🔐 Password verification failed for teacher ID: {$_SESSION['user_id']}");
                $errors[] = "Current password incorrect.";
            }
            if (strlen($new) < 8) $errors[] = "New password must be 8+ characters.";
            if ($new !== $confirm) $errors[] = "Passwords do not match.";
        }
        
        if (empty($errors)) {
            try {
                $pdo->beginTransaction();
                if (!empty($new)) {
                    $hashed = password_hash($new, PASSWORD_DEFAULT);
                    $sql = $useUpdatedAt 
                        ? "UPDATE sport_teachers SET password = ?, updated_at = NOW() WHERE teacher_id = ?"
                        : "UPDATE sport_teachers SET password = ? WHERE teacher_id = ?";
                    $pdo->prepare($sql)->execute([$hashed, $_SESSION['user_id']]);
                }
                $pdo->commit();
                $messages[] = ["type" => "success", "text" => "Password updated!"];
                // Refresh teacher data
                $stmt->execute([$_SESSION['user_id']]);
                $teacher = $stmt->fetch(PDO::FETCH_ASSOC);
            } catch (PDOException $e) {
                $pdo->rollBack();
                error_log("💥 Password update error: " . $e->getMessage());
                $messages[] = ["type" => "error", "text" => "Failed to update password."];
            }
        } else {
            foreach ($errors as $err) $messages[] = ["type" => "error", "text" => $err];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile • Sport Teacher</title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        :root { --primary: #3498db; --primary-dark: #2980b9; --success: #166534; --danger: #ef4444; --text-dark: #1e293b; --text-medium: #334155; --text-light: #64748b; --bg-light: #f8fafc; --bg-white: #fff; --border: #e2e8f0; --shadow: 0 3px 8px rgba(0,0,0,0.1); --radius: 12px; --navbar-height: 76px; --sidebar-width: 280px; }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: var(--bg-light); color: var(--text-dark); line-height: 1.6; min-height: 100vh; }
        .content-wrapper { padding: 20px; transition: margin-left 0.3s ease; position: relative; z-index: 1; max-width: 1200px; margin: 0 auto; }
        @media (min-width: 993px) { body.sidebar-active .content-wrapper { margin-left: var(--sidebar-width); } }
        @media (max-width: 992px) { .content-wrapper { margin-left: 0; } body.sidebar-active::before { content: ''; position: fixed; top: var(--navbar-height); left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.3); z-index: 999; animation: fadeIn 0.2s ease; } }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        .title { font-size: 2rem; color: var(--text-dark); margin: calc(var(--navbar-height) + 10px) 0 25px; font-weight: 600; position: relative; padding-bottom: 12px; }
        .title::after { content: ''; position: absolute; bottom: 0; left: 0; width: 100%; height: 2px; background: linear-gradient(90deg, var(--primary), transparent); border-radius: 2px; }
        .profile-container { display: grid; grid-template-columns: 300px 1fr; gap: 25px; margin-top: 10px; align-items: start; }
        @media (max-width: 992px) { .profile-container { grid-template-columns: 1fr; display: flex; flex-direction: column; gap: 20px; padding-bottom: 30px; } .profile-card { position: static !important; width: 100%; margin-bottom: 15px; } }
        .profile-card { background: var(--bg-white); border-radius: var(--radius); padding: 30px 25px; text-align: center; box-shadow: var(--shadow); position: sticky; top: calc(var(--navbar-height) + 20px); border: 1px solid var(--border); }
        .profile-avatar-wrapper { position: relative; width: 120px; height: 120px; margin: 0 auto 20px; cursor: pointer; }
        .profile-avatar, .profile-avatar-placeholder { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; border: 4px solid var(--bg-light); box-shadow: 0 4px 12px rgba(52,152,219,0.25); transition: all 0.3s ease; display: flex; align-items: center; justify-content: center; }
        .profile-avatar { background: var(--bg-white); }
        .profile-avatar-placeholder { background: linear-gradient(135deg, var(--primary), var(--primary-dark)); color: white; font-size: 2.5rem; font-weight: 600; }
        .profile-avatar-wrapper:hover .profile-avatar, .profile-avatar-wrapper:hover .profile-avatar-placeholder { transform: scale(1.03); box-shadow: 0 6px 20px rgba(52,152,219,0.4); }
        .avatar-plus-btn { position: absolute; bottom: -6px; right: -6px; width: 36px; height: 36px; background: var(--primary); color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; border: 3px solid var(--bg-white); box-shadow: 0 2px 8px rgba(0,0,0,0.25); transition: all 0.2s ease; cursor: pointer; z-index: 5; }
        .avatar-plus-btn:hover { background: var(--primary-dark); transform: scale(1.15); }
        #profile_image_input { display: none; }
        .footer a { color: #6366f1; text-decoration: none; font-weight: 500; }
        .footer a:hover { text-decoration: underline; }
        .profile-card h3 { font-size: 1.4rem; color: var(--text-dark); margin: 10px 0 5px; font-weight: 600; }
        .profile-card .role-badge { display: inline-block; background: #dbeafe; color: #1e40af; padding: 4px 12px; border-radius: 20px; font-size: 0.85rem; font-weight: 500; margin-bottom: 15px; }
        .profile-card .info-item { display: flex; align-items: center; gap: 10px; padding: 10px 0; border-bottom: 1px solid var(--border); font-size: 0.95rem; color: var(--text-medium); }
        .profile-card .info-item:last-child { border-bottom: none; }
        .profile-card .info-item i { width: 20px; color: var(--primary); }
        .profile-form-card { background: var(--bg-white); border-radius: var(--radius); padding: 30px; box-shadow: var(--shadow); border: 1px solid var(--border); }
        .form-section { margin-bottom: 30px; padding-bottom: 25px; border-bottom: 1px solid var(--border); }
        .form-section:last-child { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
        .form-section h4 { font-size: 1.2rem; color: var(--text-dark); margin: 0 0 20px; font-weight: 600; display: flex; align-items: center; gap: 8px; }
        .form-section h4 i { color: var(--primary); }
        .form-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; }
        .input-group { margin-bottom: 18px; position: relative; }
        .input-group label { display: block; margin-bottom: 6px; font-weight: 500; color: var(--text-medium); font-size: 0.95rem; }
        .input-group input { width: 100%; padding: 12px 16px; border: 2px solid var(--border); border-radius: 10px; font-size: 1rem; transition: all 0.3s; background: var(--bg-light); }
        .input-group input:focus { border-color: var(--primary); outline: none; background: var(--bg-white); box-shadow: 0 0 0 4px rgba(52,152,219,0.12); }
        .input-group input[readonly] { background: #f1f5f9; cursor: not-allowed; color: var(--text-light); }
        .input-group small { display: block; margin-top: 5px; color: var(--text-light); font-size: 0.85rem; }
        .info-display { padding: 12px 16px; background: var(--bg-light); border: 2px solid var(--border); border-radius: 10px; font-size: 1rem; color: var(--text-medium); min-height: 46px; display: flex; align-items: center; word-break: break-word; }
        .toggle-password { position: absolute; right: 14px; top: 50%; transform: translateY(-50%); font-size: 1.1rem; color: var(--text-light); cursor: pointer; transition: color 0.2s; z-index: 2; }
        .toggle-password:hover { color: var(--primary); }
        .password-strength { height: 4px; background: var(--border); border-radius: 2px; margin-top: 8px; overflow: hidden; }
        .password-strength-bar { height: 100%; width: 0%; background: var(--danger); transition: width 0.3s, background 0.3s; }
        .message { background: #fee2e2; color: var(--danger); padding: 12px 16px; border-radius: 10px; margin-bottom: 20px; font-size: 0.95rem; display: flex; justify-content: space-between; align-items: center; animation: slideIn 0.3s ease; }
        @keyframes slideIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        .message.success { background: #dcfce7; color: var(--success); border-left: 4px solid #22c55e; }
        .message i.fa-times { cursor: pointer; opacity: 0.7; transition: opacity 0.2s; }
        .message i.fa-times:hover { opacity: 1; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 12px 24px; background: linear-gradient(to right, var(--primary), var(--primary-dark)); color: white; border: none; border-radius: 10px; font-size: 1rem; font-weight: 500; cursor: pointer; transition: all 0.3s; text-decoration: none; min-width: 140px; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(52,152,219,0.35); }
        .btn-outline { background: var(--bg-white); color: var(--primary); border: 2px solid var(--primary); }
        .btn-outline:hover { background: var(--primary); color: white; }
        .btn-group { display: flex; gap: 12px; margin-top: 10px; flex-wrap: wrap; }
        .image-modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.85); z-index: 10000; align-items: center; justify-content: center; padding: 20px; }
        .image-modal.active { display: flex; }
        .modal-content { position: relative; max-width: 90vw; max-height: 90vh; animation: zoomIn 0.3s ease; }
        @keyframes zoomIn { from { opacity: 0; transform: scale(0.9); } to { opacity: 1; transform: scale(1); } }
        .modal-image { max-width: 100%; max-height: 85vh; border-radius: 12px; box-shadow: 0 20px 60px rgba(0,0,0,0.5); object-fit: contain; background: var(--bg-white); padding: 4px; }
        .modal-close { position: absolute; top: -45px; right: 0; background: var(--danger); color: white; border: none; width: 40px; height: 40px; border-radius: 50%; font-size: 1.3rem; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: all 0.2s ease; box-shadow: 0 4px 12px rgba(0,0,0,0.3); }
        .modal-close:hover { background: #dc2626; transform: scale(1.1); }
        .modal-delete-btn { position: absolute; bottom: -50px; left: 50%; transform: translateX(-50%); background: var(--danger); color: white; border: none; padding: 10px 24px; border-radius: 10px; font-size: 0.95rem; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: all 0.2s ease; box-shadow: 0 4px 12px rgba(239,68,68,0.4); }
        .modal-delete-btn:hover { background: #dc2626; transform: translateX(-50%) translateY(-2px); }
        .footer { text-align: center; padding: 25px 20px 30px; color: var(--text-light); font-size: 0.9rem; margin-top: 30px; }
        @media (max-width: 992px) { .content-wrapper { padding: 15px; } .title { font-size: 1.7rem; margin: 30px 0 20px; } .profile-card, .profile-form-card { padding: 25px 20px; } .profile-avatar-wrapper { width: 100px; height: 100px; } .form-grid { gap: 15px; } .btn { padding: 11px 20px; font-size: 0.95rem; min-width: 130px; } }
        @media (max-width: 768px) { .content-wrapper { padding: 12px 10px; } .title { font-size: 1.5rem; } .profile-avatar-wrapper { width: 90px; height: 90px; } .form-grid { grid-template-columns: 1fr; } .btn-group { flex-direction: column; gap: 10px; } .btn { width: 100%; } }
        @media (max-width: 576px) { .content-wrapper { padding: 10px 8px; } .title { font-size: 1.4rem; margin: 20px 0 15px; } .profile-card, .profile-form-card { padding: 20px 16px; } .profile-avatar-wrapper { width: 80px; height: 80px; } }
    </style>
</head>
<body>
    <?php include 'sport_teacher_header.php'; ?>

    <div class="content-wrapper">
        <h1 class="title">My Profile</h1>

        <?php if(!empty($messages)): ?>
            <?php foreach($messages as $msg): ?>
                <div class="message <?= $msg['type'] === 'success' ? 'success' : '' ?>">
                    <span><i class="fas <?= $msg['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i> <?= htmlspecialchars($msg['text']) ?></span>
                    <i class="fas fa-times" onclick="this.parentElement.remove();"></i>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="profile-container">
            <!-- Profile Card -->
            <div class="profile-card">
                <div class="profile-avatar-wrapper" id="avatarWrapper" title="Click to enlarge">
                    <?php if ($has_valid_image): ?>
                        <img src="<?= htmlspecialchars($web_img_src) ?>" class="profile-avatar" id="profileImageDisplay" alt="Profile">
                    <?php else: ?>
                        <div class="profile-avatar-placeholder" id="profileImageDisplay">
                            <?= !empty($teacher['full_name']) ? strtoupper(mb_substr(trim($teacher['full_name']), 0, 1, 'UTF-8')) : 'S' ?>
                        </div>
                    <?php endif; ?>
                    <label for="profile_image_input" class="avatar-plus-btn" title="Upload new picture">
                        <i class="fas fa-plus"></i>
                    </label>
                </div>
                
                <form method="POST" enctype="multipart/form-data" id="imageUploadForm" style="display:none;">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="file" name="profile_image" id="profile_image_input" accept="image/jpeg,image/jpg,image/png,image/webp">
                </form>

                <h3><?= htmlspecialchars($teacher['full_name']) ?></h3>
                <span class="role-badge"><i class="fas fa-futbol"></i> Sport Teacher</span>
                <div class="info-item"><i class="fas fa-envelope"></i><span><?= htmlspecialchars($teacher['email']) ?></span></div>
                <div class="info-item"><i class="fas fa-school"></i><span><strong>School ID:</strong> <?= htmlspecialchars($teacher['school_id']) ?></span></div>
                <div class="info-item"><i class="fas fa-calendar-check"></i><span>Member since: <?= date('M Y', strtotime($teacher['created_at'] ?? 'now')) ?></span></div>
                <div class="info-item"><i class="fas fa-sync-alt"></i><span>Last update: <?= date('M d, Y', strtotime($teacher['updated_at'] ?? $teacher['created_at'] ?? 'now')) ?></span></div>
            </div>

            <!-- Form Card -->
            <div class="profile-form-card">
                <form method="POST" id="profileForm">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    
                    <div class="form-section">
                        <h4><i class="fas fa-user"></i> Account Information</h4>
                        <small style="display:block; margin-bottom:15px; color:var(--text-light);"><i class="fas fa-lock"></i> Managed by administrators</small>
                        <div class="form-grid">
                            <div class="input-group"><label>Full Name</label><div class="info-display"><?= htmlspecialchars($teacher['full_name']) ?></div></div>
                            <div class="input-group"><label>Email</label><div class="info-display"><?= htmlspecialchars($teacher['email']) ?></div></div>
                            <div class="input-group"><label>School ID</label><div class="info-display"><?= htmlspecialchars($teacher['school_id']) ?></div></div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h4><i class="fas fa-lock"></i> Change Password</h4>
                        <small style="display:block; margin-bottom:15px; color:var(--text-light);"><i class="fas fa-info-circle"></i> Leave blank to keep current password</small>
                        <div class="input-group">
                            <label for="current_password">Current Password</label>
                            <input type="password" name="current_password" id="current_password" autocomplete="current-password">
                            <i class="fas fa-eye toggle-password" data-target="current_password"></i>
                        </div>
                        <div class="form-grid">
                            <div class="input-group">
                                <label for="new_password">New Password</label>
                                <input type="password" name="new_password" id="new_password" minlength="8" autocomplete="new-password">
                                <i class="fas fa-eye toggle-password" data-target="new_password"></i>
                                <div class="password-strength"><div class="password-strength-bar" id="strengthBar"></div></div>
                                <small>Minimum 8 characters</small>
                            </div>
                            <div class="input-group">
                                <label for="confirm_password">Confirm Password</label>
                                <input type="password" name="confirm_password" id="confirm_password" autocomplete="new-password">
                                <i class="fas fa-eye toggle-password" data-target="confirm_password"></i>
                            </div>
                        </div>
                    </div>

                    <div class="btn-group">
                        <button type="submit" name="update_profile" class="btn"><i class="fas fa-save"></i> Update Password</button>
                        <a href="sport_teacher_dashboard.php" class="btn btn-outline"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="footer">
            <p>&copy; <?php echo date('Y'); ?> - Design and Developed by <a href="../login/developer_info.php">new innovation 02 Tech</a> all rights reserved</p>
        </div>
    </div>

    <!-- Image Modal -->
    <div class="image-modal" id="imageModal">
        <div class="modal-content">
            <button class="modal-close" id="modalClose" title="Close">&times;</button>
            <img src="" alt="Profile" class="modal-image" id="modalImage">
            <?php if ($has_valid_image): ?>
            <form method="POST" id="deleteImageForm">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <button type="submit" name="delete_profile_image" class="modal-delete-btn" onclick="return confirm('Remove this profile picture?');">
                    <i class="fas fa-trash-alt"></i> Remove
                </button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // ===== SIDEBAR TOGGLE =====
        const menuToggle = document.getElementById('menuToggle');
        const sidebar = document.getElementById('sidebar');
        
        function toggleSidebar() {
            if (!sidebar) return;
            sidebar.classList.toggle('active');
            document.body.classList.toggle('sidebar-active');
            if (menuToggle) {
                const isExpanded = sidebar.classList.contains('active');
                menuToggle.setAttribute('aria-expanded', isExpanded);
            }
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
                document.body.classList.remove('sidebar-active');
            }
        });

        document.addEventListener('click', function(e) {
            if (window.innerWidth <= 992 && 
                sidebar?.classList.contains('active') &&
                !sidebar.contains(e.target) && 
                !menuToggle?.contains(e.target)) {
                sidebar.classList.remove('active');
                document.body.classList.remove('sidebar-active');
            }
        });

        sidebar?.addEventListener('click', function(e) { e.stopPropagation(); });

        // ===== PASSWORD TOGGLE =====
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

        // ===== PASSWORD STRENGTH METER =====
        const newPassword = document.getElementById('new_password');
        const strengthBar = document.getElementById('strengthBar');
        if (newPassword && strengthBar) {
            newPassword.addEventListener('input', function() {
                let strength = 0;
                if (this.value.length >= 8) strength += 25;
                if (/[a-z]/.test(this.value)) strength += 25;
                if (/[A-Z]/.test(this.value)) strength += 25;
                if (/[0-9!@#$%^&*]/.test(this.value)) strength += 25;
                strengthBar.style.width = strength + '%';
                strengthBar.style.background = strength <= 25 ? '#ef4444' : 
                                              strength <= 50 ? '#f97316' : 
                                              strength <= 75 ? '#eab308' : '#22c55e';
            });
        }

        // ===== FORM VALIDATION =====
        document.getElementById('profileForm')?.addEventListener('submit', function(e) {
            const np = document.getElementById('new_password')?.value;
            const cp = document.getElementById('confirm_password')?.value;
            if (np || cp) {
                if (np.length < 8) { 
                    e.preventDefault(); 
                    alert('New password must be at least 8 characters.'); 
                    document.getElementById('new_password')?.focus(); 
                    return false; 
                }
                if (np !== cp) { 
                    e.preventDefault(); 
                    alert('New passwords do not match.'); 
                    document.getElementById('confirm_password')?.focus(); 
                    return false; 
                }
            }
        });

        // ===== AUTO-HIDE SUCCESS MESSAGES =====
        document.querySelectorAll('.message.success').forEach(msg => {
            setTimeout(() => { 
                msg.style.opacity = '0'; 
                msg.style.transform = 'translateY(-10px)'; 
                setTimeout(() => msg.remove(), 300); 
            }, 5000);
        });

        // ===== IMAGE UPLOAD AUTO-SUBMIT =====
        const profileImageInput = document.getElementById('profile_image_input');
        const imageUploadForm = document.getElementById('imageUploadForm');
        if (profileImageInput) {
            profileImageInput.addEventListener('change', function() { 
                if (this.files && this.files[0]) {
                    // Add hidden input to trigger PHP handler
                    const hiddenInput = document.createElement('input');
                    hiddenInput.type = 'hidden';
                    hiddenInput.name = 'upload_profile_image';
                    hiddenInput.value = '1';
                    imageUploadForm.appendChild(hiddenInput);
                    imageUploadForm?.submit(); 
                }
            });
        }

        // ===== IMAGE MODAL (LIGHTBOX) =====
        const avatarWrapper = document.getElementById('avatarWrapper');
        const imageModal = document.getElementById('imageModal');
        const modalImage = document.getElementById('modalImage');
        const modalClose = document.getElementById('modalClose');
        const displayEl = document.getElementById('profileImageDisplay');
        
        if (avatarWrapper && displayEl) {
            avatarWrapper.addEventListener('click', function(e) {
                if (e.target.closest('.avatar-plus-btn')) return;
                const src = displayEl.tagName === 'IMG' ? displayEl.src : null;
                if (src) { 
                    modalImage.src = src; 
                    imageModal.classList.add('active'); 
                    document.body.style.overflow = 'hidden'; 
                }
            });
        }
        
        function closeModal() { 
            imageModal?.classList.remove('active'); 
            document.body.style.overflow = ''; 
            modalImage.src = ''; 
        }
        if (modalClose) modalClose.addEventListener('click', closeModal);
        if (imageModal) imageModal.addEventListener('click', e => { if (e.target === imageModal) closeModal(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && imageModal?.classList.contains('active')) closeModal(); });
    });
    </script>
</body>
</html>