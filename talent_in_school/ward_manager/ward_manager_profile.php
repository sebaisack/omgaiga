<?php
session_start();
$messages = [];

// 🔐 Ensure only Ward Manager can access
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'ward_manager') {
    header("Location: ../login/unified_login.php?role=ward_manager");
    exit;
}

// Include PDO connection
include "../component/connect.php";

// 🔹 Fetch current ward manager data
// ✅ Table name: wards_managers (as defined in unified_login.php)
$stmt = $pdo->prepare("SELECT * FROM wards_managers WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$manager = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$manager) {
    session_destroy();
    header("Location: ../login/unified_login.php");
    exit;
}

/* ============================================
   🔄 HANDLE PROFILE UPDATE
   ============================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    // ✅ Basic info (name/email/region/district/ward) are READ-ONLY - skip validation
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    $errors = [];
    
    // Validate password change if attempted
    if (!empty($new_password) || !empty($confirm_password)) {
        if (empty($current_password)) {
            $errors[] = "Current password is required to change password.";
        } elseif (!password_verify($current_password, $manager['password'])) {
            $errors[] = "Current password is incorrect.";
        }
        
        if (strlen($new_password) < 8) {
            $errors[] = "New password must be at least 8 characters.";
        }
        
        if ($new_password !== $confirm_password) {
            $errors[] = "New passwords do not match.";
        }
    }
    
    // If no errors, proceed with update
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // ✅ Only update password (other fields are read-only)
            if (!empty($new_password)) {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $pass_update = $pdo->prepare("
                    UPDATE wards_managers 
                    SET password = ?, updated_at = NOW() 
                    WHERE id = ?
                ");
                $pass_update->execute([$hashed, $_SESSION['user_id']]);
            }
            
            $pdo->commit();
            
            $messages[] = ["type" => "success", "text" => "Password updated successfully!"];
            
            // Refresh manager data
            $stmt->execute([$_SESSION['user_id']]);
            $manager = $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Profile update error: " . $e->getMessage());
            $messages[] = ["type" => "error", "text" => "Failed to update password. Please try again."];
        }
    } else {
        foreach ($errors as $error) {
            $messages[] = ["type" => "error", "text" => $error];
        }
    }
}

/* ============================================
   🗑️ HANDLE ACCOUNT DELETION (Optional - Use with Caution)
   ============================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_account'])) {
    $confirm = $_POST['confirm_delete'] ?? '';
    $current_password = $_POST['delete_password'] ?? '';
    
    if ($confirm !== 'DELETE' || !password_verify($current_password, $manager['password'])) {
        $messages[] = ["type" => "error", "text" => "Confirmation failed. Account not deleted."];
    } else {
        error_log("⚠️ Account deletion requested for ward_manager ID: " . $_SESSION['user_id']);
        $messages[] = ["type" => "error", "text" => "⚠️ Account deletion is disabled for security. Contact system administrator."];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile • Ward Manager</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        /* ===== CSS VARIABLES (Match dashboard) ===== */
        :root {
            --primary: #3498db;
            --primary-dark: #2980b9;
            --success: #166534;
            --warning: #92400e;
            --info: #1e40af;
            --purple: #7e22ce;
            --danger: #ef4444;
            --text-dark: #1e293b;
            --text-medium: #334155;
            --text-light: #64748b;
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

        /* ===== BASE RESET ===== */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--bg-light);
            color: var(--text-dark);
            line-height: 1.6;
            min-height: 100vh;
        }

        /* ===== CONTENT WRAPPER ===== */
        .content-wrapper {
            padding: 20px;
            transition: margin-left 0.3s ease;
            position: relative;
            z-index: 1;
            max-width: 1200px;
            margin: 0 auto;
        }
        
        @media (min-width: 993px) {
            body.sidebar-active .content-wrapper { margin-left: var(--sidebar-width); }
        }
        @media (max-width: 992px) {
            .content-wrapper { margin-left: 0; }
            body.sidebar-active::before {
                content: '';
                position: fixed;
                top: var(--navbar-height); left: 0; right: 0; bottom: 0;
                background: rgba(0,0,0,0.3);
                z-index: 999;
                animation: fadeIn 0.2s ease;
            }
        }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }

        /* ===== TITLE ===== */
        .title {
            font-size: 2rem;
            color: var(--text-dark);
            margin: calc(var(--navbar-height) + 10px) 0 25px;
            font-weight: 600;
            letter-spacing: 0.5px;
            position: relative;
            padding-bottom: 12px;
        }
        .title::after {
            content: '';
            position: absolute;
            bottom: 0; left: 0;
            width: 100%; height: 2px;
            background: linear-gradient(90deg, var(--primary), transparent);
            border-radius: 2px;
        }

        /* ===== PROFILE CARD LAYOUT ===== */
        .profile-container {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 25px;
            margin-top: 10px;
            align-items: start;
        }
        
        /* ✅ TABLET & MOBILE: Stack vertically */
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
            .profile-form-card { width: 100%; }
        }

        /* ===== PROFILE SIDEBAR CARD ===== */
        .profile-card {
            background: var(--bg-white);
            border-radius: var(--radius);
            padding: 30px 25px;
            text-align: center;
            box-shadow: var(--shadow);
            position: sticky;
            top: calc(var(--navbar-height) + 20px);
            border: 1px solid var(--border);
        }
        
        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            color: white;
            font-size: 2.5rem;
            font-weight: 600;
            border: 4px solid var(--bg-light);
            box-shadow: 0 4px 12px rgba(52, 152, 219, 0.25);
        }
        
        .profile-card h3 {
            font-size: 1.4rem;
            color: var(--text-dark);
            margin: 10px 0 5px;
            font-weight: 600;
        }
        
        .profile-card .role-badge {
            display: inline-block;
            background: #ede9fe;
            color: var(--purple);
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
            border-bottom: 1px solid var(--border);
            font-size: 0.95rem;
            color: var(--text-medium);
        }
        .profile-card .info-item:last-child { border-bottom: none; }
        .profile-card .info-item i {
            width: 20px;
            color: var(--primary);
        }

        /* ===== PROFILE FORM CARD ===== */
        .profile-form-card {
            background: var(--bg-white);
            border-radius: var(--radius);
            padding: 30px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
        }
        
        .form-section {
            margin-bottom: 30px;
            padding-bottom: 25px;
            border-bottom: 1px solid var(--border);
        }
        .form-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }
        
        .form-section h4 {
            font-size: 1.2rem;
            color: var(--text-dark);
            margin: 0 0 20px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .form-section h4 i { color: var(--primary); }
        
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
            color: var(--text-medium);
            font-size: 0.95rem;
        }
        .input-group input {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid var(--border);
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s;
            background: var(--bg-light);
        }
        .input-group input:focus {
            border-color: var(--primary);
            outline: none;
            background: var(--bg-white);
            box-shadow: 0 0 0 4px rgba(52, 152, 219, 0.12);
        }
        .input-group input[readonly] {
            background: #f1f5f9;
            cursor: not-allowed;
            color: var(--text-light);
        }
        .input-group small {
            display: block;
            margin-top: 5px;
            color: var(--text-light);
            font-size: 0.85rem;
        }
        
        /* ✅ Static display for read-only info */
        .info-display {
            padding: 12px 16px;
            background: var(--bg-light);
            border: 2px solid var(--border);
            border-radius: 10px;
            font-size: 1rem;
            color: var(--text-medium);
            min-height: 46px;
            display: flex;
            align-items: center;
            word-break: break-word;
        }
        .info-display strong {
            color: var(--primary);
            margin-right: 5px;
        }
        
        .toggle-password {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 1.1rem;
            color: var(--text-light);
            cursor: pointer;
            transition: color 0.2s;
            z-index: 2;
        }
        .toggle-password:hover { color: var(--primary); }
        
        .password-strength {
            height: 4px;
            background: var(--border);
            border-radius: 2px;
            margin-top: 8px;
            overflow: hidden;
        }
        .password-strength-bar {
            height: 100%;
            width: 0%;
            background: var(--danger);
            transition: width 0.3s, background 0.3s;
        }
        
        /* ===== MESSAGE BOXES ===== */
        .message {
            background: #fee2e2;
            color: var(--danger);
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
            color: var(--success);
            border-left: 4px solid #22c55e;
        }
        .message i.fa-times {
            cursor: pointer;
            opacity: 0.7;
            transition: opacity 0.2s;
        }
        .message i.fa-times:hover { opacity: 1; }
        
        /* ===== BUTTONS ===== */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 24px;
            background: linear-gradient(to right, var(--primary), var(--primary-dark));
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
            box-shadow: 0 8px 20px rgba(52, 152, 219, 0.35);
        }
        .btn:active { transform: translateY(0); }
        
        .btn-outline {
            background: var(--bg-white);
            color: var(--primary);
            border: 2px solid var(--primary);
        }
        .btn-outline:hover {
            background: var(--primary);
            color: white;
        }
        
        .btn-group {
            display: flex;
            gap: 12px;
            margin-top: 10px;
            flex-wrap: wrap;
        }
        
        /* ===== FOOTER ===== */
        .footer {
            text-align: center;
            padding: 25px 20px 30px;
            color: var(--text-light);
            font-size: 0.9rem;
            margin-top: 30px;
        }
        .footer a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
        }
        .footer a:hover { text-decoration: underline; }

        /* ============================================
           📱 RESPONSIVE OPTIMIZATIONS
           ============================================ */
        @media (max-width: 992px) {
            .content-wrapper { padding: 15px; }
            .title { font-size: 1.7rem; margin: 30px 0 20px; }
            .profile-card, .profile-form-card { padding: 25px 20px; }
            .profile-avatar { width: 100px; height: 100px; font-size: 2rem; }
            .form-grid { gap: 15px; }
            .btn { padding: 11px 20px; font-size: 0.95rem; min-width: 130px; }
        }
        
        @media (max-width: 768px) {
            .content-wrapper { padding: 12px 10px; }
            .title { font-size: 1.5rem; }
            .profile-avatar { width: 90px; height: 90px; font-size: 1.8rem; }
            .form-grid { grid-template-columns: 1fr; }
            .btn-group { flex-direction: column; gap: 10px; }
            .btn { width: 100%; padding: 12px 20px; }
        }
        
        @media (max-width: 576px) {
            .content-wrapper { padding: 10px 8px; }
            .title { font-size: 1.4rem; margin: 20px 0 15px; }
            .profile-card, .profile-form-card { padding: 20px 16px; }
            .profile-avatar { width: 80px; height: 80px; font-size: 1.6rem; }
            .input-group input { padding: 10px 12px; font-size: 0.9rem; }
            .btn { padding: 11px 18px; font-size: 0.9rem; }
        }
    </style>
</head>
<body>

    <?php include 'ward_manager_header.php'; ?>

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
                    <?= strtoupper(substr($manager['first_name'], 0, 1)) ?>
                </div>
                <h3><?= htmlspecialchars($manager['first_name'] . ' ' . $manager['surname']) ?></h3>
                <span class="role-badge"><i class="fas fa-layer-group"></i> Ward Manager</span>
                
                <div class="info-item">
                    <i class="fas fa-envelope"></i>
                    <span><?= htmlspecialchars($manager['email']) ?></span>
                </div>
                <div class="info-item">
                    <i class="fas fa-map-pin"></i>
                    <span><strong>Region:</strong> <?= htmlspecialchars($manager['region']) ?></span>
                </div>
                <div class="info-item">
                    <i class="fas fa-city"></i>
                    <span><strong>District:</strong> <?= htmlspecialchars($manager['district']) ?></span>
                </div>
                <div class="info-item">
                    <i class="fas fa-building"></i>
                    <span><strong>Ward:</strong> <?= htmlspecialchars($manager['ward']) ?></span>
                </div>
                <div class="info-item">
                    <i class="fas fa-calendar-check"></i>
                    <span>Member since: <?= date('M Y', strtotime($manager['created_at'] ?? 'now')) ?></span>
                </div>
                <div class="info-item">
                    <i class="fas fa-sync-alt"></i>
                    <span>Last update: <?= date('M d, Y', strtotime($manager['updated_at'] ?? $manager['created_at'] ?? 'now')) ?></span>
                </div>
            </div>

            <!-- Profile Form Card -->
            <div class="profile-form-card">
                <form method="POST" id="profileForm">
                    
                    <!-- Basic Information (READ-ONLY) -->
                    <div class="form-section">
                        <h4><i class="fas fa-user"></i> Account Information</h4>
                        <small style="display:block; margin-bottom:15px; color:var(--text-light);">
                            <i class="fas fa-lock"></i> Name, email, region, district & ward are managed by Super Administrator
                        </small>
                        <div class="form-grid">
                            <div class="input-group">
                                <label>Full Name</label>
                                <div class="info-display">
                                    <?= htmlspecialchars($manager['first_name'] . ' ' . $manager['surname']) ?>
                                </div>
                            </div>
                            <div class="input-group">
                                <label>Username</label>
                                <div class="info-display">
                                    <?= htmlspecialchars($manager['username']) ?>
                                </div>
                            </div>
                            <div class="input-group">
                                <label>Email Address</label>
                                <div class="info-display">
                                    <?= htmlspecialchars($manager['email']) ?>
                                </div>
                                <small style="margin-top:8px">Used for login and notifications</small>
                            </div>
                            <div class="input-group">
                                <label>Assigned Region</label>
                                <div class="info-display">
                                    <?= htmlspecialchars($manager['region']) ?>
                                </div>
                            </div>
                            <div class="input-group">
                                <label>Assigned District</label>
                                <div class="info-display">
                                    <?= htmlspecialchars($manager['district']) ?>
                                </div>
                            </div>
                            <div class="input-group">
                                <label>Assigned Ward</label>
                                <div class="info-display">
                                    <?= htmlspecialchars($manager['ward']) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Change Password -->
                    <div class="form-section">
                        <h4><i class="fas fa-lock"></i> Change Password</h4>
                        <small style="display:block; margin-bottom:15px; color:var(--text-light);">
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
                        <button type="submit" name="update_profile" class="btn">
                            <i class="fas fa-save"></i> Update Password
                        </button>
                        <a href="ward_manager_dashboard.php" class="btn btn-outline">
                            <i class="fas fa-arrow-left"></i> Back to Dashboard
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Footer -->
        <div class="footer">
            <p>&copy; <?php echo date('Y'); ?> • Design and Developed by <a href="developer_info.php">new innovation 02 Tech</a> • All rights reserved</p>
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

    // ===== Form Validation Enhancement =====
    document.getElementById('profileForm')?.addEventListener('submit', function(e) {
        const newPassword = document.getElementById('new_password')?.value;
        const confirmPassword = document.getElementById('confirm_password')?.value;
        
        if (newPassword || confirmPassword) {
            if (newPassword.length < 8) {
                e.preventDefault();
                alert('New password must be at least 8 characters.');
                document.getElementById('new_password')?.focus();
                return false;
            }
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('New passwords do not match.');
                document.getElementById('confirm_password')?.focus();
                return false;
            }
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

    // ===== Sidebar Toggle (Handled in header.php) =====
    </script>
</body>
</html>