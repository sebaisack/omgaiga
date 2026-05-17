<?php
session_start();
$messages = [];

// 🔐 SECURITY: Ensure only Student can access
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'student') {
    header("Location: /talent_in_school/login/unified_login.php?role=student");
    exit;
}

// Include PDO connection
include "../component/connect.php";

// 🔹 Fetch current student data
$stmt = $pdo->prepare("SELECT * FROM students WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    session_destroy();
    header("Location: /talent_in_school/login/unified_login.php");
    exit;
}

/* ============================================
   🖼️ RESOLVE IMAGE PATHS (ROBUST)
   ============================================ */
$db_img = $student['profile_image'] ?? '';
$clean_img = ltrim($db_img, '/');
$server_img_path = !empty($clean_img) ? __DIR__ . '/../' . $clean_img : '';
$web_img_src = !empty($clean_img) ? '../' . $clean_img : '';
$has_valid_image = !empty($clean_img) && file_exists($server_img_path) && is_readable($server_img_path);

/* ============================================
   🔐 SECURE PASSWORD VERIFICATION (With Legacy Support)
   ============================================ */
function verifyStudentPassword($pdo, $studentId, $inputPassword, $storedPassword) {
    $inputPassword = trim($inputPassword);
    
    // 1️⃣ Check properly hashed passwords (bcrypt/argon2)
    if (password_verify($inputPassword, $storedPassword)) {
        // Auto-upgrade if hash algorithm is outdated
        if (password_needs_rehash($storedPassword, PASSWORD_DEFAULT)) {
            $newHash = password_hash($inputPassword, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE students SET password = ? WHERE id = ?")
                ->execute([$newHash, $studentId]);
        }
        return true;
    }
    
    // 2️⃣ Fallback: Legacy plain-text password (auto-migrate to hash)
    if ($inputPassword === $storedPassword) {
        $hashed = password_hash($inputPassword, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE students SET password = ? WHERE id = ?")
            ->execute([$hashed, $studentId]);
        return true;
    }
    
    // 3️⃣ Fallback: Legacy MD5/SHA1 hash (auto-migrate)
    if (md5($inputPassword) === $storedPassword || sha1($inputPassword) === $storedPassword) {
        $hashed = password_hash($inputPassword, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE students SET password = ? WHERE id = ?")
            ->execute([$hashed, $studentId]);
        return true;
    }
    
    return false;
}

/* ============================================
   📤 HANDLE PROFILE IMAGE UPLOAD
   ============================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_profile_image'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $messages[] = ["type" => "error", "text" => "Security token mismatch. Please refresh and try again."];
    } elseif (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['profile_image'];
        $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
        $max_size = 5 * 1024 * 1024;
        
        if (!in_array($file['type'], $allowed_types)) {
            $messages[] = ["type" => "error", "text" => "Invalid file type. Only JPG, PNG, or WebP allowed."];
        } elseif ($file['size'] > $max_size) {
            $messages[] = ["type" => "error", "text" => "File too large. Maximum size is 5MB."];
        } else {
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $new_filename = 'st_' . $_SESSION['user_id'] . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            $upload_dir = __DIR__ . '/../upload_img/profiles/';
            $upload_path = $upload_dir . $new_filename;
            
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
            
            if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                // Delete old image if exists (prevent orphaned files)
                if ($has_valid_image && file_exists($server_img_path)) {
                    unlink($server_img_path);
                }
                
                $relative_db_path = 'upload_img/profiles/' . $new_filename;
                $update = $pdo->prepare("UPDATE students SET profile_image = ?, updated_at = NOW() WHERE id = ?");
                if ($update->execute([$relative_db_path, $_SESSION['user_id']])) {
                    $messages[] = ["type" => "success", "text" => "Profile picture updated successfully! 🎉"];
                    // Refresh image variables for immediate display
                    $clean_img = $relative_db_path;
                    $server_img_path = __DIR__ . '/../' . $clean_img;
                    $web_img_src = '../' . $clean_img;
                    $has_valid_image = file_exists($server_img_path);
                } else {
                    if (file_exists($upload_path)) unlink($upload_path);
                    $messages[] = ["type" => "error", "text" => "Failed to save profile picture. Please try again."];
                }
            } else {
                $messages[] = ["type" => "error", "text" => "Failed to upload image. Please try again."];
            }
        }
    } else {
        $error_map = [
            UPLOAD_ERR_INI_SIZE => 'File exceeds server upload limit.',
            UPLOAD_ERR_FORM_SIZE => 'File exceeds form upload limit.',
            UPLOAD_ERR_PARTIAL => 'File only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
        ];
        $err_code = $_FILES['profile_image']['error'] ?? UPLOAD_ERR_NO_FILE;
        $messages[] = ["type" => "error", "text" => $error_map[$err_code] ?? "Upload error occurred."];
    }
}

/* ============================================
   🗑️ HANDLE PROFILE IMAGE DELETE
   ============================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_profile_image'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $messages[] = ["type" => "error", "text" => "Security token mismatch. Please refresh and try again."];
    } elseif ($has_valid_image) {
        if (file_exists($server_img_path)) unlink($server_img_path);
        $update = $pdo->prepare("UPDATE students SET profile_image = NULL, updated_at = NOW() WHERE id = ?");
        if ($update->execute([$_SESSION['user_id']])) {
            $messages[] = ["type" => "success", "text" => "Profile picture removed successfully!"];
            $has_valid_image = false; 
            $clean_img = $web_img_src = '';
        } else {
            $messages[] = ["type" => "error", "text" => "Failed to remove profile picture. Please try again."];
        }
    }
}

/* ============================================
   🔐 HANDLE PASSWORD UPDATE (FIXED)
   ============================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    // ✅ CSRF Check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $messages[] = ["type" => "error", "text" => "Security token mismatch. Please refresh and try again."];
    } else {
        $current_password = trim($_POST['current_password'] ?? '');
        $new_password = trim($_POST['new_password'] ?? '');
        $confirm_password = trim($_POST['confirm_password'] ?? '');
        $errors = [];
        
        // Only validate if user is trying to change password
        if (!empty($new_password) || !empty($confirm_password)) {
            if (empty($current_password)) {
                $errors[] = "Current password is required.";
            } elseif (!verifyStudentPassword($pdo, $_SESSION['user_id'], $current_password, $student['password'])) {
                error_log("🔐 Password verification failed for student ID: {$_SESSION['user_id']}");
                $errors[] = "Current password is incorrect.";
            }
            if (strlen($new_password) < 8) $errors[] = "New password must be at least 8 characters.";
            if ($new_password !== $confirm_password) $errors[] = "New passwords do not match.";
        }
        
        if (empty($errors)) {
            try {
                $pdo->beginTransaction();
                if (!empty($new_password)) {
                    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                    $pdo->prepare("UPDATE students SET password = ?, updated_at = NOW() WHERE id = ?")
                        ->execute([$hashed, $_SESSION['user_id']]);
                }
                $pdo->commit();
                $messages[] = ["type" => "success", "text" => "Password updated successfully! 🔐"];
                // Refresh student data
                $stmt->execute([$_SESSION['user_id']]); 
                $student = $stmt->fetch(PDO::FETCH_ASSOC);
            } catch (PDOException $e) {
                $pdo->rollBack(); 
                error_log("💥 Profile update error: " . $e->getMessage());
                $messages[] = ["type" => "error", "text" => "Failed to update password. Please try again."];
            }
        } else { 
            foreach ($errors as $error) $messages[] = ["type" => "error", "text" => $error]; 
        }
    }
}

// Generate CSRF token if not exists
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Student display values (escaped for output)
$student_name = htmlspecialchars($student['student_name'] ?? 'Student');
$student_username = htmlspecialchars($student['username'] ?? '');
$student_email = htmlspecialchars($student['email'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile • Student Portal</title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        /* ===== CSS VARIABLES ===== */
        :root { 
            --primary:#3b82f6; --primary-dark:#1e40af; --success:#27ae60; 
            --danger:#c0392b; --warning:#f59e0b; --dark:#2c3e50; 
            --light:#f8fafc; --border:#e2e8f0; --text:#334155; 
            --text-light:#64748b; --shadow:0 2px 8px rgba(0,0,0,0.06); 
            --radius:12px; --gradient-start:#667eea; --gradient-end:#764ba2;
            --navbar-height: 65px;
        }
        *{box-sizing:border-box;margin:0;padding:0;}
        body{font-family:'Segoe UI',Arial,sans-serif;background:#f4f6f9;color:var(--text);line-height:1.5;min-height:100vh;padding-top:var(--navbar-height);}
        
        /* ===== CONTENT WRAPPER ===== */
        .content-wrapper{max-width:1200px;margin:0 auto;padding:20px;transition:margin-left 0.3s ease;}
        @media(min-width:993px){body.sidebar-active .content-wrapper{margin-left:260px;}}
        @media(max-width:992px){.content-wrapper{margin-left:0;}}
        
        /* ===== TITLE ===== */
        .page-title{font-size:1.8rem;color:var(--dark);margin:20px 0 25px;font-weight:700;display:flex;align-items:center;gap:10px;}
        .page-title i{color:var(--primary);}
        
        /* ===== PROFILE LAYOUT ===== */
        .profile-grid{display:grid;grid-template-columns:280px 1fr;gap:20px;align-items:start;}
        @media(max-width:992px){.profile-grid{grid-template-columns:1fr;display:flex;flex-direction:column;}}
        
        /* ===== PROFILE CARD ===== */
        .profile-card{background:white;border-radius:var(--radius);box-shadow:var(--shadow);padding:25px 20px;text-align:center;border-top:3px solid var(--primary);}
        .profile-avatar-wrapper{position:relative;width:110px;height:110px;margin:0 auto 18px;cursor:pointer;}
        .profile-avatar,.profile-avatar-placeholder{width:100%;height:100%;border-radius:50%;object-fit:cover;border:4px solid var(--light);box-shadow:0 4px 12px rgba(102,126,234,0.25);display:flex;align-items:center;justify-content:center;transition:transform 0.2s;}
        .profile-avatar{background:white;}
        .profile-avatar-placeholder{background:linear-gradient(135deg,var(--gradient-start),var(--gradient-end));color:white;font-size:2.2rem;font-weight:700;}
        .profile-avatar-wrapper:hover .profile-avatar,.profile-avatar-wrapper:hover .profile-avatar-placeholder{transform:scale(1.05);}
        
        /* ✅ PLUS ICON ON MARGIN */
        .avatar-plus-btn{position:absolute;bottom:-5px;right:-5px;width:32px;height:32px;background:var(--primary);color:white;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1rem;border:3px solid white;box-shadow:0 2px 6px rgba(0,0,0,0.2);cursor:pointer;transition:all 0.2s;z-index:5;}
        .avatar-plus-btn:hover{background:var(--primary-dark);transform:scale(1.15);}
        #profile_image_input{display:none;}
        
        .profile-card h3{font-size:1.3rem;color:var(--dark);margin:8px 0 4px;font-weight:700;}
        .profile-card .role-badge{display:inline-block;background:#dbeafe;color:var(--primary-dark);padding:3px 10px;border-radius:16px;font-size:0.8rem;font-weight:600;margin-bottom:12px;}
        .profile-card .info-item{display:flex;align-items:center;gap:8px;padding:8px 0;border-bottom:1px solid var(--border);font-size:0.9rem;color:var(--text-light);}
        .profile-card .info-item:last-child{border-bottom:none;}
        .profile-card .info-item i{width:18px;color:var(--primary);font-size:0.9rem;}
        
        /* ===== FORM CARD ===== */
        .form-card{background:white;border-radius:var(--radius);box-shadow:var(--shadow);padding:25px;border-top:3px solid var(--primary);}
        .form-section{margin-bottom:25px;padding-bottom:20px;border-bottom:1px solid var(--border);}
        .form-section:last-child{border-bottom:none;margin-bottom:0;padding-bottom:0;}
        .form-section h4{font-size:1.1rem;color:var(--dark);margin:0 0 15px;font-weight:600;display:flex;align-items:center;gap:8px;}
        .form-section h4 i{color:var(--primary);}
        .form-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:15px;}
        @media(max-width:768px){.form-grid{grid-template-columns:1fr;}}
        
        .input-group{margin-bottom:15px;position:relative;}
        .input-group label{display:block;margin-bottom:5px;font-weight:500;color:var(--text);font-size:0.9rem;}
        .input-group input{width:100%;padding:10px 14px;border:2px solid var(--border);border-radius:8px;font-size:0.95rem;transition:all 0.2s;background:var(--light);}
        .input-group input:focus{border-color:var(--primary);outline:none;background:white;box-shadow:0 0 0 3px rgba(59,130,246,0.15);}
        .input-group input[readonly]{background:#f1f5f9;cursor:not-allowed;color:var(--text-light);}
        .input-group small{display:block;margin-top:4px;color:var(--text-light);font-size:0.8rem;}
        
        .info-display{padding:10px 14px;background:var(--light);border:2px solid var(--border);border-radius:8px;font-size:0.95rem;color:var(--text);min-height:42px;display:flex;align-items:center;word-break:break-word;}
        
        .toggle-password{position:absolute;right:12px;top:50%;transform:translateY(-50%);font-size:1rem;color:var(--text-light);cursor:pointer;transition:color 0.2s;z-index:2;}
        .toggle-password:hover{color:var(--primary);}
        
        .password-strength{height:3px;background:var(--border);border-radius:2px;margin-top:6px;overflow:hidden;}
        .password-strength-bar{height:100%;width:0%;background:var(--danger);transition:width 0.3s,background 0.3s;}
        
        /* ===== MESSAGES ===== */
        .message{background:#fee2e2;color:var(--danger);padding:10px 14px;border-radius:8px;margin-bottom:15px;font-size:0.9rem;display:flex;justify-content:space-between;align-items:center;animation:slideIn 0.2s ease;}
        @keyframes slideIn{from{opacity:0;transform:translateY(-8px);}to{opacity:1;transform:translateY(0);}}
        .message.success{background:#dcfce7;color:var(--success);border-left:3px solid #22c55e;}
        .message i.fa-times{cursor:pointer;opacity:0.7;transition:opacity 0.2s;}
        .message i.fa-times:hover{opacity:1;}
        
        /* ===== BUTTONS ===== */
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:10px 20px;background:linear-gradient(to right,var(--gradient-start),var(--gradient-end));color:white;border:none;border-radius:8px;font-size:0.95rem;font-weight:600;cursor:pointer;transition:all 0.2s;text-decoration:none;min-width:130px;}
        .btn:hover{transform:translateY(-2px);box-shadow:0 6px 16px rgba(102,126,234,0.4);}
        .btn-outline{background:white;color:var(--primary);border:2px solid var(--primary);}
        .btn-outline:hover{background:var(--primary);color:white;}
        .btn-group{display:flex;gap:10px;margin-top:10px;flex-wrap:wrap;}
        @media(max-width:480px){.btn-group{flex-direction:column;}.btn{width:100%;}}
        
        /* ===== IMAGE MODAL ===== */
        .image-modal{display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.85);z-index:10000;align-items:center;justify-content:center;padding:20px;}
        .image-modal.active{display:flex;}
        .modal-content{position:relative;max-width:90vw;max-height:90vh;animation:zoomIn 0.3s ease;}
        @keyframes zoomIn{from{opacity:0;transform:scale(0.9);}to{opacity:1;transform:scale(1);}}
        .modal-image{max-width:100%;max-height:85vh;border-radius:12px;box-shadow:0 20px 60px rgba(0,0,0,0.5);object-fit:contain;background:white;padding:4px;}
        .modal-close{position:absolute;top:-42px;right:0;background:var(--danger);color:white;border:none;width:36px;height:36px;border-radius:50%;font-size:1.2rem;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all 0.2s;box-shadow:0 4px 12px rgba(0,0,0,0.3);}
        .modal-close:hover{background:#dc2626;transform:scale(1.1);}
        .modal-delete-btn{position:absolute;bottom:-48px;left:50%;transform:translateX(-50%);background:var(--danger);color:white;border:none;padding:9px 20px;border-radius:8px;font-size:0.9rem;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:6px;transition:all 0.2s;box-shadow:0 4px 12px rgba(192,57,43,0.4);}
        .modal-delete-btn:hover{background:#dc2626;transform:translateX(-50%) translateY(-2px);}
        
        /* ===== FOOTER ===== */
        .profile-footer{text-align:center;padding:20px;color:var(--text-light);font-size:0.85rem;border-top:1px solid var(--border);margin-top:25px;}
        .profile-footer a{color:var(--primary);text-decoration:none;}
        .profile-footer a:hover{text-decoration:underline;}
        
        /* ===== RESPONSIVE ===== */
        @media(max-width:768px){.content-wrapper{padding:15px;}.page-title{font-size:1.5rem;margin:15px 0 20px;}.profile-card,.form-card{padding:20px 18px;}.profile-avatar-wrapper{width:95px;height:95px;}}
        @media(max-width:480px){.profile-avatar-wrapper{width:80px;height:80px;}.profile-avatar-placeholder{font-size:1.8rem;}}
    </style>
</head>
<body>

    <?php include 'header.php'; ?>

    <div class="content-wrapper">
        <h1 class="page-title"><i class="fas fa-user-graduate"></i> My Profile</h1>

        <!-- Messages -->
        <?php if(!empty($messages)): ?>
            <?php foreach($messages as $msg): ?>
                <div class="message <?= $msg['type'] === 'success' ? 'success' : '' ?>">
                    <span><i class="fas <?= $msg['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i> <?= htmlspecialchars($msg['text']) ?></span>
                    <i class="fas fa-times" onclick="this.parentElement.remove();"></i>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="profile-grid">
            <!-- Profile Sidebar Card -->
            <div class="profile-card">
                <!-- ✅ PROFILE IMAGE DISPLAY (As Requested) -->
                <div class="profile-avatar-wrapper" id="avatarWrapper" title="Click to view full size">
                    <?php if ($has_valid_image): ?>
                        <!-- Show image if exists in DB and file is valid -->
                        <img src="<?= htmlspecialchars($web_img_src) ?>" class="profile-avatar" id="profileImageDisplay" alt="Profile Picture">
                    <?php else: ?>
                        <!-- Show placeholder with first initial if no valid image -->
                        <div class="profile-avatar-placeholder" id="profileImageDisplay">
                            <?= strtoupper(substr($student['student_name'] ?? 'S', 0, 1)) ?>
                        </div>
                    <?php endif; ?>
                    <!-- ✅ PLUS ICON: Always visible, allows upload whether image exists or not -->
                    <label for="profile_image_input" class="avatar-plus-btn" title="Upload new profile picture">
                        <i class="fas fa-plus"></i>
                    </label>
                </div>
                
                <!-- Hidden Upload Form -->
                <form method="POST" enctype="multipart/form-data" id="imageUploadForm" style="display:none;">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="file" name="profile_image" id="profile_image_input" accept="image/jpeg,image/jpg,image/png,image/webp">
                </form>

                <h3><?= $student_name ?></h3>
                <span class="role-badge"><i class="fas fa-graduation-cap"></i> Student</span>
                
                <div class="info-item"><i class="fas fa-id-card"></i><span>ID: #<?= str_pad($_SESSION['user_id'], 6, '0', STR_PAD_LEFT) ?></span></div>
                <div class="info-item"><i class="fas fa-envelope"></i><span><?= $student_email ?></span></div>
                <div class="info-item"><i class="fas fa-calendar-check"></i><span>Joined: <?= date('M Y', strtotime($student['created_at'] ?? 'now')) ?></span></div>
            </div>

            <!-- Profile Form Card -->
            <div class="form-card">
                <form method="POST" id="profileForm">
                    <!-- ✅ CSRF TOKEN FOR PASSWORD FORM (FIX) -->
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    
                    <!-- Basic Information (READ-ONLY) -->
                    <div class="form-section">
                        <h4><i class="fas fa-user"></i> Account Information</h4>
                        <small style="display:block;margin-bottom:12px;color:var(--text-light);">
                            <i class="fas fa-lock"></i> Personal details are managed by school administration
                        </small>
                        <div class="form-grid">
                            <div class="input-group"><label>Full Name</label><div class="info-display"><?= $student_name ?></div></div>
                            <div class="input-group"><label>Username</label><div class="info-display"><?= $student_username ?></div></div>
                            <div class="input-group"><label>Email</label><div class="info-display"><?= $student_email ?></div></div>
                        </div>
                    </div>

                    <!-- Change Password -->
                    <div class="form-section">
                        <h4><i class="fas fa-lock"></i> Change Password</h4>
                        <small style="display:block;margin-bottom:12px;color:var(--text-light);">
                            <i class="fas fa-info-circle"></i> Leave blank to keep current password
                        </small>
                        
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
                                <label for="confirm_password">Confirm New Password</label>
                                <input type="password" name="confirm_password" id="confirm_password" autocomplete="new-password">
                                <i class="fas fa-eye toggle-password" data-target="confirm_password"></i>
                            </div>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="btn-group">
                        <button type="submit" name="update_profile" class="btn">
                            <i class="fas fa-save"></i> Update Password
                        </button>
                        <a href="student_dashboard.php" class="btn btn-outline">
                            <i class="fas fa-arrow-left"></i> Back to Dashboard
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Footer -->
        <div class="profile-footer">
            <p>&copy; <?= date('Y') ?> School Talent Management System • <a href="../login/developer_info.php">new innovation 02 Tech</a> • All rights reserved</p>
        </div>
    </div>

    <!-- ✅ IMAGE MODAL (LIGHTBOX) -->
    <div class="image-modal" id="imageModal">
        <div class="modal-content">
            <button class="modal-close" id="modalClose" title="Close">&times;</button>
            <img src="" alt="Enlarged Profile" class="modal-image" id="modalImage">
            <?php if ($has_valid_image): ?>
            <form method="POST" id="deleteImageForm">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <button type="submit" name="delete_profile_image" class="modal-delete-btn" onclick="return confirm('Remove this profile picture?');">
                    <i class="fas fa-trash-alt"></i> Remove Picture
                </button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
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
                let s = 0;
                if (this.value.length >= 8) s += 25;
                if (/[a-z]/.test(this.value)) s += 25;
                if (/[A-Z]/.test(this.value)) s += 25;
                if (/[0-9!@#$%^&*]/.test(this.value)) s += 25;
                strengthBar.style.width = s + '%';
                strengthBar.style.background = s <= 25 ? '#ef4444' : s <= 50 ? '#f97316' : s <= 75 ? '#eab308' : '#22c55e';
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
                msg.style.transform = 'translateY(-8px)'; 
                setTimeout(() => msg.remove(), 250); 
            }, 4000);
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
                    imageUploadForm.submit(); 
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

        // ===== SIDEBAR TOGGLE =====
        const menuToggle = document.getElementById('menuToggle');
        const sidebar = document.getElementById('sidebar');
        const body = document.body;
        
        if (menuToggle && sidebar) {
            menuToggle.addEventListener('click', function(e) {
                e.stopPropagation();
                sidebar.classList.toggle('active');
                body.classList.toggle('sidebar-active');
                if (window.innerWidth <= 992) {
                    document.body.style.overflow = sidebar.classList.contains('active') ? 'hidden' : '';
                }
            });
            
            document.addEventListener('click', function(e) {
                if (window.innerWidth <= 992 && 
                    sidebar.classList.contains('active') && 
                    !sidebar.contains(e.target) && 
                    !menuToggle.contains(e.target)) {
                    sidebar.classList.remove('active');
                    body.classList.remove('sidebar-active');
                    document.body.style.overflow = '';
                }
            });
            
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && sidebar.classList.contains('active')) {
                    sidebar.classList.remove('active');
                    body.classList.remove('sidebar-active');
                    document.body.style.overflow = '';
                }
            });
            
            sidebar.addEventListener('click', function(e) { e.stopPropagation(); });
        }
    });
    </script>
</body>
</html>