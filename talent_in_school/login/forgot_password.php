<?php
ob_start();
session_start();

// 🔧 Configuration - MUST match your project root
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

/* ============================================
   🎯 AUTO-PASSWORD RESET HANDLER
   ✅ Step 1: Check if email exists
   ✅ Step 2: If email exists, check if phone matches
   ✅ Step 3: If both match → generate password (email+4digits), update DB, send email
   ============================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_request'])) {
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    
    // Validate inputs
    if (empty($email) || empty($phone)) {
        $error = "Please enter both your email and phone number.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (!preg_match('/^[\+]?[(]?[0-9]{3}[)]?[-\s\.]?[0-9]{3}[-\s\.]?[0-9]{4,6}$/', $phone)) {
        $error = "Please enter a valid phone number.";
    } else {
        $email_found = false;
        $phone_matched = false;
        $user_table = null;
        $user_data = null;
        $email_field = null;
        $phone_field = null;
        $id_field = null;
        $name_field = null;
        
        // 🔹 Search across all user tables for email FIRST
        $tables = [
            'super_admins' => ['email' => 'email', 'phone' => 'phone', 'id_field' => 'id', 'name_field' => 'name'],
            'district_managers' => ['email' => 'email', 'phone' => 'phone', 'id_field' => 'id', 'name_field' => 'first_name'],
            'sport_teachers' => ['email' => 'email', 'phone' => 'phone', 'id_field' => 'teacher_id', 'name_field' => 'full_name'],
            'students' => ['email' => 'email', 'phone' => 'phone', 'id_field' => 'id', 'name_field' => 'student_name']
        ];
        
        // STEP 1: Check if email exists in any table
        foreach ($tables as $table => $fields) {
            if (!isset($fields['email'])) continue;
            
            $stmt = $pdo->prepare("SELECT * FROM $table WHERE {$fields['email']} = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user) {
                $email_found = true;
                $user_table = $table;
                $user_data = $user;
                $email_field = $fields['email'];
                $phone_field = $fields['phone'] ?? null;
                $id_field = $fields['id_field'];
                $name_field = $fields['name_field'];
                break;
            }
        }
        
        // ❌ Email not found in any table
        if (!$email_found) {
            $error = "Email is not exist";
        } 
        // ✅ Email found - now check phone
        elseif ($phone_field && !empty($user_data[$phone_field])) {
            // Normalize phone numbers for comparison (remove spaces, dashes, etc.)
            $db_phone = preg_replace('/[\s\-\.\(\)]/', '', $user_data[$phone_field]);
            $input_phone = preg_replace('/[\s\-\.\(\)]/', '', $phone);
            
            if ($db_phone === $input_phone) {
                $phone_matched = true;
            } else {
                $error = "Phone number is not exist";
            }
        } 
        // Phone field doesn't exist in table or is empty
        else {
            $error = "Phone number is not exist";
        }
        
        // ✅ Both email AND phone matched - Generate & Send Password
        if ($email_found && $phone_matched && $user_table) {
            // 🔐 Generate new password: email + 4-digit random number
            $random_digits = str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT);
            $new_password = $email . $random_digits;
            
            // 🔐 Hash the new password securely
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            
            // 💾 Update password in database
            $update = $pdo->prepare("
                UPDATE $user_table 
                SET password = ?, password_updated_at = NOW() 
                WHERE $id_field = ?
            ");
            $update_success = $update->execute([$hashed_password, $user_data[$id_field]]);
            
            if ($update_success) {
                // 📧 Prepare email content
                $subject = "Your New Password - Talanta Management System";
                $name = $user_data[$name_field] ?? 'User';
                
                $email_body = "
                <html>
                <head>
                    <style>
                        body { font-family: Arial, sans-serif; line-height: 1.6; color: #334155; }
                        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                        .header { background: linear-gradient(135deg, #6366f1, #8b5cf6); color: white; padding: 20px; text-align: center; border-radius: 12px 12px 0 0; }
                        .content { background: #f8fafc; padding: 25px; border: 1px solid #e2e8f0; border-radius: 0 0 12px 12px; }
                        .password-box { background: #fff; border: 2px dashed #6366f1; padding: 15px; margin: 20px 0; text-align: center; font-size: 1.2rem; font-weight: bold; color: #1e293b; border-radius: 8px; word-break: break-all; }
                        .warning { background: #fef3c7; border-left: 4px solid #f59e0b; padding: 12px; margin: 20px 0; font-size: 0.9rem; }
                        .footer { text-align: center; padding: 20px; color: #64748b; font-size: 0.85rem; }
                        .details { background: #f1f5f9; padding: 12px; border-radius: 8px; margin: 15px 0; }
                        .btn { background:#6366f1;color:white;padding:12px 24px;text-decoration:none;border-radius:8px;display:inline-block;margin:15px 0;font-weight:600 }
                        .btn:hover { background:#4f46e5 }
                    </style>
                </head>
                <body>
                    <div class='container'>
                        <div class='header'>
                            <h2>🔐 Password Reset Successful</h2>
                        </div>
                        <div class='content'>
                            <p>Hello <strong>" . htmlspecialchars($name) . "</strong>,</p>
                            <p>Your password has been successfully reset. Use the credentials below to log in:</p>
                            
                            <div class='details'>
                                <p><strong>📧 Email:</strong> " . htmlspecialchars($email) . "</p>
                                <p><strong>📱 Phone:</strong> " . htmlspecialchars($user_data[$phone_field] ?? $phone) . "</p>
                            </div>
                            
                            <p><strong>🔑 Your New Password:</strong></p>
                            <div class='password-box'>
                                " . htmlspecialchars($new_password) . "
                            </div>
                            
                            <div class='warning'>
                                ⚠️ <strong>Security Notice:</strong> Please log in immediately and change this password to something only you know. Do not share this email with anyone.
                            </div>
                            
                            <p><a href='" . htmlspecialchars("http://$_SERVER[HTTP_HOST]$base_path/login/unified_login.php") . "' class='btn'>👉 Go to Login Page</a></p>
                            
                            <p>If you did not request this reset, contact support immediately:<br>
                            <a href='mailto:support@talentsystem.tz'>support@talentsystem.tz</a></p>
                        </div>
                        <div class='footer'>
                            <p>© " . date('Y') . " Talanta Management System • All rights reserved</p>
                        </div>
                    </div>
                </body>
                </html>
                ";
                
                // 📧 Email headers
                $headers = "MIME-Version: 1.0\r\n";
                $headers .= "Content-type: text/html; charset=UTF-8\r\n";
                $headers .= "From: Talanta System <noreply@talentsystem.tz>\r\n";
                $headers .= "Reply-To: support@talentsystem.tz\r\n";
                $headers .= "X-Mailer: PHP/" . phpversion();
                
                // 📧 Send email
                mail($email, $subject, $email_body, $headers);
                
                // ✅ Show success message
                $message = "New password has been sent to your email address.";
                
            } else {
                $error = "Unable to process your request. Please try again later.";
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
    <title>Forgot Password • Talent in School</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background:#f4f6f9;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 15px;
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
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            padding: 22px 25px 15px;
            text-align: center;
            color: white;
        }
        .header i { font-size: 3rem; margin-bottom: 10px; display: block; }
        .header h1 { font-size: 1.5rem; font-weight: 700; margin-bottom: 4px; }
        .header p { color: rgba(255,255,255,0.95); font-size: 0.95rem; }
        
        .form-container { padding: 25px; }
        
        .alert {
            padding: 10px 14px;
            border-radius: 10px;
            margin-bottom: 15px;
            font-size: 0.9rem;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }
        .alert.success { background: #dcfce7; color: #166534; }
        .alert.error { background: #fee2e2; color: #b91c1c; }
        .alert.info { background: #dbeafe; color: #1e40af; }
        
        .input-group { margin-bottom: 15px; position: relative; }
        .input-group label { 
            display: block; margin-bottom: 6px; font-weight: 600; 
            color: #334155; font-size: 0.9rem; 
        }
        .input-group input {
            width: 100%; padding: 11px 16px 11px 42px; 
            border: 2px solid #e2e8f0; border-radius: 12px; 
            font-size: 1rem; transition: all 0.3s;
        }
        .input-group input:focus {
            border-color: #6366f1; outline: none;
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.12);
        }
        .input-icon {
            position: absolute; left: 14px; top: 50%; transform: translateY(-50%);
            color: #64748b; font-size: 1rem; pointer-events: none;
        }
        
        .btn {
            width: 100%; padding: 13px; border: none; border-radius: 12px;
            font-size: 1.05rem; font-weight: 600; cursor: pointer;
            display: flex; align-items: center; justify-content: center; gap: 7px;
            transition: all 0.3s; color: white;
            background: linear-gradient(to right, #6366f1, #8b5cf6);
        }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 12px 24px rgba(99, 102, 241, 0.3); }
        .btn:disabled { opacity: 0.7; cursor: not-allowed; transform: none; }
        
        .back-link {
            display: block; text-align: center; margin-top: 15px;
            color: #6366f1; text-decoration: none; font-weight: 500; font-size: 0.95rem;
        }
        .back-link:hover { text-decoration: underline; }
        
        .footer {
            text-align: center; padding: 15px 25px 20px;
            color: #64748b; font-size: 0.88rem;
        }
        
        @media (max-width: 480px) {
            .header { padding: 18px 20px 12px; }
            .header h1 { font-size: 1.4rem; }
            .form-container { padding: 22px 20px; }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="header">
        <i class="fas fa-key"></i>
        <h1>Forgot Password?</h1>
        <p>Enter your email and phone to receive a new password</p>
    </div>

    <div class="form-container">
        <?php if ($message): ?>
            <div class="alert info">
                <i class="fas fa-check-circle" style="margin-top:3px"></i>
                <span><?= htmlspecialchars($message) ?></span>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert error">
                <i class="fas fa-exclamation-circle" style="margin-top:3px"></i>
                <span><?= htmlspecialchars($error) ?></span>
            </div>
        <?php endif; ?>
        
        <form method="POST" id="reset_form">
            <div class="input-group">
                <i class="fas fa-envelope input-icon"></i>
                <input type="email" name="email" id="email" 
                       placeholder="Enter your email address" required 
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" 
                       autocomplete="email" autofocus>
            </div>
            
            <div class="input-group">
                <i class="fas fa-phone input-icon"></i>
                <input type="tel" name="phone" id="phone" 
                       placeholder="Enter your phone number" required 
                       value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" 
                       autocomplete="tel" pattern="^[\+]?[(]?[0-9]{3}[)]?[-\s\.]?[0-9]{3}[-\s\.]?[0-9]{4,6}$">
            </div>
            
            <button type="submit" name="reset_request" class="btn" id="submit_btn">
                <i class="fas fa-sync-alt"></i> Generate & Send New Password
            </button>
        </form>
        
        <a href="unified_login.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Login
        </a>
    </div>

    <div class="footer">
        <p><i class="fas fa-shield-alt"></i> Your request is processed securely</p>
    </div>
</div>

<script>
// Auto-focus email field on load
document.addEventListener('DOMContentLoaded', function() {
    const emailField = document.getElementById('email');
    if (emailField && !emailField.value) emailField.focus();
});

// Prevent double submission
document.getElementById('reset_form').addEventListener('submit', function() {
    const btn = document.getElementById('submit_btn');
    if (!btn.disabled) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
    }
});

// Simple phone formatting as user types
document.getElementById('phone').addEventListener('input', function(e) {
    let value = e.target.value.replace(/\D/g, '');
    if (value.length > 3 && value.length <= 6) {
        value = value.replace(/(\d{3})(\d+)/, '$1 $2');
    } else if (value.length > 6) {
        value = value.replace(/(\d{3})(\d{3})(\d+)/, '$1 $2 $3');
    }
    e.target.value = value;
});
</script>

</body>
</html>
<?php ob_end_flush(); ?>