<?php
ob_start();
session_start();

$base_path = '/talent_in_school';
include "../component/connect.php";

// 🔐 Redirect if already logged in
if (isset($_SESSION['user_role'])) {
    $redirect_map = [
        'super_admin' => $base_path . '/admin/super_admin_home.php',
        'district_manager' => $base_path . '/district_manager/district_manager_dashboard.php',
        'sport_teacher' => $base_path . '/sport_teacher/sport_teacher_dashboard.php',
        'student' => $base_path . '/students/student_dashboard.php'
    ];
    $target = $redirect_map[$_SESSION['user_role']] ?? $base_path . '/login/unified_login.php';
    header("Location: $target");
    exit;
}

$message = null;
$error = null;
$valid_token = false;
$user_table = null;
$user_id = null;

// 🔹 Validate reset token from URL
if (isset($_GET['token']) && !empty($_GET['token'])) {
    $token = trim($_GET['token']);
    
    $tables = ['super_admins', 'district_managers', 'sport_teachers', 'students'];
    $id_fields = ['super_admins' => 'id', 'district_managers' => 'id', 'sport_teachers' => 'teacher_id', 'students' => 'id'];
    
    foreach ($tables as $table) {
        $stmt = $pdo->prepare("
            SELECT {$id_fields[$table]} as uid 
            FROM $table 
            WHERE reset_token = ? AND reset_expires > NOW()
        ");
        $stmt->execute([$token]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result) {
            $valid_token = true;
            $user_table = $table;
            $user_id = $result['uid'];
            break;
        }
    }
    
    if (!$valid_token) {
        $error = "Invalid or expired reset link. Please request a new one.";
    }
}

// 🔹 Handle new password submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid_token && isset($_POST['reset_password'])) {
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    if (strlen($new_password) < 8) {
        $error = "Password must be at least 8 characters long.";
    } elseif ($new_password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        // Hash and update password
        $hashed = password_hash($new_password, PASSWORD_DEFAULT);
        $id_field = $user_table === 'sport_teachers' ? 'teacher_id' : 'id';
        
        $update = $pdo->prepare("
            UPDATE $user_table 
            SET password = ?, reset_token = NULL, reset_expires = NULL 
            WHERE $id_field = ?
        ");
        $update->execute([$hashed, $user_id]);
        
        $message = "✅ Password updated successfully! <a href='unified_login.php'>Click here to login</a>";
        $valid_token = false; // Invalidate form after success
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password • Talent in School</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .container {
            background: white;
            width: 100%;
            max-width: 480px;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.4);
        }
        .header {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            padding: 35px 35px 25px;
            text-align: center;
            color: white;
        }
        .header i { font-size: 3rem; margin-bottom: 15px; display: block; }
        .header h1 { font-size: 1.6rem; font-weight: 700; margin-bottom: 8px; }
        .header p { color: rgba(255,255,255,0.9); font-size: 0.95rem; }
        
        .form-container { padding: 35px; }
        
        .alert {
            padding: 14px 16px; border-radius: 10px; margin-bottom: 20px;
            font-size: 0.95rem; display: flex; align-items: flex-start; gap: 10px;
        }
        .alert.success { background: #dcfce7; color: #166534; }
        .alert.error { background: #fee2e2; color: #b91c1c; }
        .alert.success a { color: #1e40af; font-weight: 600; }
        
        .input-group { margin-bottom: 20px; position: relative; }
        .input-group label { 
            display: block; margin-bottom: 8px; font-weight: 600; 
            color: #334155; font-size: 0.95rem; 
        }
        .input-group input {
            width: 100%; padding: 14px 18px 14px 45px; 
            border: 2px solid #e2e8f0; border-radius: 12px; 
            font-size: 1.02rem; transition: all 0.3s;
        }
        .input-group input:focus {
            border-color: #6366f1; outline: none;
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.12);
        }
        .input-icon {
            position: absolute; left: 16px; top: 50%; transform: translateY(-50%);
            color: #64748b; font-size: 1.1rem; pointer-events: none;
        }
        .toggle-password {
            position: absolute; right: 16px; top: 50%; transform: translateY(-50%);
            font-size: 1.25rem; color: #64748b; cursor: pointer;
        }
        
        .btn {
            width: 100%; padding: 16px; border: none; border-radius: 12px;
            font-size: 1.1rem; font-weight: 600; cursor: pointer;
            display: flex; align-items: center; justify-content: center; gap: 8px;
            transition: all 0.3s; color: white;
            background: linear-gradient(to right, #10b981, #059669);
        }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 12px 24px rgba(16, 185, 129, 0.3); }
        .btn:disabled { background: #94a3b8; cursor: not-allowed; transform: none; }
        
        .password-hints {
            background: #f8fafc; padding: 12px 16px; border-radius: 10px;
            margin: 15px 0 20px; font-size: 0.85rem; color: #475569;
        }
        .password-hints ul { margin-left: 20px; margin-top: 5px; }
        
        .back-link {
            display: block; text-align: center; margin-top: 20px;
            color: #6366f1; text-decoration: none; font-weight: 500;
        }
        .back-link:hover { text-decoration: underline; }
        
        .footer {
            text-align: center; padding: 20px 35px 30px;
            color: #64748b; font-size: 0.9rem;
        }
        
        @media (max-width: 480px) {
            .header { padding: 28px 25px 20px; }
            .form-container { padding: 28px 25px; }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="header">
        <i class="fas fa-lock-open"></i>
        <h1>Reset Your Password</h1>
        <p>Create a new secure password for your account</p>
    </div>

    <div class="form-container">
        <?php if ($message): ?>
            <div class="alert success">
                <i class="fas fa-check-circle" style="margin-top:3px"></i>
                <span><?= $message ?></span>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert error">
                <i class="fas fa-exclamation-circle" style="margin-top:3px"></i>
                <span><?= htmlspecialchars($error) ?></span>
            </div>
        <?php endif; ?>
        
        <?php if ($valid_token && empty($message)): ?>
            <form method="POST">
                <div class="input-group">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" name="new_password" id="new_password" 
                           placeholder="New Password (min. 8 characters)" required minlength="8">
                    <i class="fas fa-eye toggle-password" data-target="new_password"></i>
                </div>
                
                <div class="input-group">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" name="confirm_password" id="confirm_password" 
                           placeholder="Confirm New Password" required>
                    <i class="fas fa-eye toggle-password" data-target="confirm_password"></i>
                </div>
                
                <div class="password-hints">
                    <strong>Password requirements:</strong>
                    <ul>
                        <li>At least 8 characters long</li>
                        <li>Use a mix of letters, numbers & symbols</li>
                        <li>Avoid common passwords like "123456"</li>
                    </ul>
                </div>
                
                <button type="submit" name="reset_password" class="btn">
                    <i class="fas fa-check"></i> Update Password
                </button>
            </form>
        <?php elseif (!$valid_token && empty($message) && empty($error)): ?>
            <div class="alert error">
                <i class="fas fa-exclamation-triangle"></i>
                <span>No valid reset token found. Please request a new password reset link.</span>
            </div>
            <a href="forgot_password.php" class="back-link">
                <i class="fas fa-arrow-left"></i> Request New Reset Link
            </a>
        <?php endif; ?>
        
        <?php if (!$valid_token && empty($message)): ?>
            <a href="unified_login.php" class="back-link">
                <i class="fas fa-arrow-left"></i> Back to Login
            </a>
        <?php endif; ?>
    </div>

    <div class="footer">
        <p><i class="fas fa-shield-alt"></i> Passwords are encrypted and never stored in plain text</p>
    </div>
</div>

<script>
// Password toggle
document.querySelectorAll('.toggle-password').forEach(toggle => {
    toggle.addEventListener('click', function() {
        const target = document.getElementById(this.dataset.target);
        if (target) {
            target.type = target.type === 'password' ? 'text' : 'password';
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        }
    });
});

// Real-time password match validation
const newPassword = document.getElementById('new_password');
const confirmPassword = document.getElementById('confirm_password');
const submitBtn = document.querySelector('button[type="submit"]');

if (newPassword && confirmPassword) {
    function validateMatch() {
        if (confirmPassword.value && newPassword.value !== confirmPassword.value) {
            confirmPassword.style.borderColor = '#ef4444';
            if (submitBtn) submitBtn.disabled = true;
        } else {
            confirmPassword.style.borderColor = '#e2e8f0';
            if (submitBtn) submitBtn.disabled = false;
        }
    }
    confirmPassword.addEventListener('input', validateMatch);
    newPassword.addEventListener('input', validateMatch);
}
</script>

</body>
</html>
<?php ob_end_flush(); ?>