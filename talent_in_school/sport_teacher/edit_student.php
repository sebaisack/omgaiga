<?php
session_start();
include "../component/connect.php";

// 🔐 FIX #1: Use standardized session check matching unified_login.php
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'sport_teacher') {
    header("Location: ../login/unified_login.php?role=sport_teacher");
    exit;
}

// 🔐 FIX #2: Verify required session data exists (set at login)
if (!isset($_SESSION['user_id'], $_SESSION['school_id'], $_SESSION['user_name'])) {
    session_destroy();
    header("Location: ../login/unified_login.php?error=session_expired");
    exit;
}

// 🔐 FIX #3: Use session values directly (no redundant DB query)
$teacher_id = $_SESSION['user_id'];
$school_id  = $_SESSION['school_id'];

// 🔐 FIX #4: Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get student ID from URL
$student_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$student_id || $student_id <= 0) {
    // 🔐 FIX #5: Redirect instead of die() to avoid info leakage
    header("Location: view_student.php?error=invalid_id");
    exit;
}

// Fetch student data (only from the same school) - already scoped by session
$stmt = $pdo->prepare("SELECT id, student_name, age, standard, email, phone, club, talent, username FROM students WHERE id = ? AND school_id = ?");
$stmt->execute([$student_id, $school_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    error_log("Unauthorized edit attempt: student_id=$student_id by teacher_id=$teacher_id (school_id=$school_id)");
    header("Location: view_student.php?error=not_found");
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // 🔐 FIX #6: Validate CSRF token first
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $error = "❌ Security validation failed. Please refresh and try again.";
    } else {
        // 🔐 FIX #7: Validate and limit input length
        $student_name = substr(trim($_POST['student_name'] ?? ''), 0, 100);
        $age          = filter_input(INPUT_POST, 'age', FILTER_VALIDATE_INT);
        $standard     = substr(trim($_POST['standard'] ?? ''), 0, 50);
        $email        = substr(trim($_POST['email'] ?? ''), 0, 120);
        $phone        = substr(trim($_POST['phone'] ?? ''), 0, 20);

        // Server-side validation
        if (empty($student_name) || empty($standard) || empty($email)) {
            $error = "Please fill all required fields!";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address!";
        } elseif ($age === false || $age < 4 || $age > 25) {
            $error = "Age must be between 4 and 25 years!";
        } elseif (!empty($phone) && !preg_match('/^[0-9]{10}$/', $phone)) {
            $error = "Phone number must be exactly 10 digits (numbers only)!";
        } else {
            // 🔐 FIX #9: Re-verify school ownership in UPDATE query (defense in depth)
            $update = $pdo->prepare("
                UPDATE students 
                SET student_name = ?, age = ?, standard = ?, email = ?, phone = ?, updated_at = NOW()
                WHERE id = ? AND school_id = ?
            ");
            $update->execute([$student_name, $age, $standard, $email, $phone, $student_id, $school_id]);

            if ($update->rowCount() > 0) {
                $success = "✅ Student information updated successfully!";
                $success = htmlspecialchars($success, ENT_QUOTES, 'UTF-8');
                
                // Refresh data for display
                $stmt->execute([$student_id, $school_id]);
                $student = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                $error = "⚠️ No changes were made. Data may already be up to date.";
            }
        }
    }
}

// 🔐 FIX #11: Add security headers
header("X-Frame-Options: SAMEORIGIN");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src https://cdnjs.cloudflare.com;");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Student</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    <meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src https://cdnjs.cloudflare.com;">
    
    <style>
        /* ===== PAGE TITLE ===== */
        .title {
            font-size: 2rem;
            color: #000;
            margin: 40px 0 10px;
            font-weight: 600;
            letter-spacing: 1px;
            position: relative;
            padding-bottom: 12px;
            transition: margin-left 0.3s ease;
        }
        .title::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            height: 1px;
            background: #000;
            border-radius: 2px;
        }

        /* ===== FORM CONTAINER ===== */
        .form-container {
            background: white;
            max-width: 600px;
            margin: 0 auto 40px;
            padding: 35px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.08);
            transition: margin-left 0.3s ease;
        }

        .form-container h2 {
            margin: 0 0 25px;
            color: #1e293b;
            font-size: 1.5rem;
            font-weight: 600;
            text-align: center;
        }

        /* ===== MESSAGE ALERTS ===== */
        .message {
            padding: 14px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 0.95rem;
            display: flex;
            align-items: flex-start;
            gap: 10px;
            animation: slideIn 0.3s ease;
            border-left: 4px solid;
        }
        .message.success {
            background: #d4edda;
            color: #155724;
            border-color: #28a745;
        }
        .message.error {
            background: #f8d7da;
            color: #721c24;
            border-color: #dc3545;
        }
        .message i {
            font-size: 1.1rem;
            margin-top: 2px;
        }
        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* ===== FORM ELEMENTS ===== */
        form {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        label {
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 6px;
            display: block;
            font-size: 0.95rem;
        }

        input[type="text"],
        input[type="number"],
        input[type="email"] {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.2s, box-shadow 0.2s;
            background: #fff;
            box-sizing: border-box;
        }
        input:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
        }
        input:read-only {
            background: #f8fafc;
            color: #64748b;
            cursor: not-allowed;
        }

        /* ===== BUTTONS ===== */
        .btn-group {
            display: flex;
            gap: 15px;
            margin-top: 10px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s;
            white-space: nowrap;
        }

        .save-btn {
            background: #10b981;
            color: white;
            flex: 1;
            min-width: 140px;
        }
        .save-btn:hover {
            background: #059669;
            transform: translateY(-2px);
        }
        .save-btn:active {
            transform: translateY(0);
        }

        .cancel-btn {
            background: #f1f5f9;
            color: #475569;
            flex: 1;
            min-width: 140px;
        }
        .cancel-btn:hover {
            background: #e2e8f0;
            color: #334155;
            transform: translateY(-2px);
        }
        .cancel-btn:active {
            transform: translateY(0);
        }

        /* ===== SIDEBAR OVERLAY (Mobile) ===== */
        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 65px;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.4);
            z-index: 999;
            animation: fadeIn 0.2s ease;
        }
        body.sidebar-open .sidebar-overlay {
            display: block;
        }
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        /* ===== SIDEBAR BASE STYLES ===== */
        .sidebar {
            position: fixed;
            top: 65px;
            left: -280px;
            width: 280px;
            height: calc(100vh - 65px);
            background: white;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
            z-index: 1000;
            transition: left 0.3s ease;
            overflow-y: auto;
            padding: 20px 0;
        }
        .sidebar.active {
            left: 0;
        }
        .nav-links {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .nav-links li {
            border-bottom: 1px solid #f1f5f9;
        }
        .nav-links a,
        .nav-logout-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 20px;
            color: #334155;
            text-decoration: none;
            font-size: 1rem;
            transition: background 0.2s, color 0.2s;
        }
        .nav-links a:hover,
        .nav-logout-btn:hover {
            background: #f1f5f9;
            color: #3b82f6;
        }
        .nav-links i {
            width: 20px;
            text-align: center;
        }

        /* ===== DESKTOP: CONTENT SQUEEZES RIGHT WHEN SIDEBAR OPEN ===== */
        @media (min-width: 993px) {
            body.sidebar-open .title,
            body.sidebar-open .form-container {
                margin-left: calc(280px + 2rem);
            }
        }

        /* ===== MOBILE/TABLET: OVERLAY MODE ===== */
        @media (max-width: 992px) {
            .navbar h1 {
                display: none !important;
            }
            .title,
            .form-container {
                margin-left: 0 !important;
            }
            .form-container {
                margin: 0 15px 30px;
                padding: 25px 20px;
            }
            .form-container h2 {
                font-size: 1.3rem;
            }
            .btn-group {
                flex-direction: column;
            }
            .btn {
                width: 100%;
            }
        }

        /* ===== SMALL MOBILE ===== */
        @media (max-width: 576px) {
            .title {
                font-size: 1.4rem;
                margin: 30px 15px 10px;
            }
            .form-container {
                padding: 20px 15px;
            }
            input[type="text"],
            input[type="number"],
            input[type="email"] {
                padding: 10px 12px;
                font-size: 0.95rem;
            }
        }

        /* ===== ACCESSIBILITY ===== */
        input:focus-visible,
        .btn:focus-visible {
            outline: 2px solid #3b82f6;
            outline-offset: 2px;
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                transition-duration: 0.01ms !important;
            }
        }

        /* ===== READ-ONLY INFO BOX (for club/talent display) ===== */
        .info-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px 15px;
            font-size: 0.95rem;
            color: #475569;
        }
        .info-box strong {
            color: #1e293b;
        }
    </style>
</head>
<body>

<?php include 'sport_teacher_header.php'; ?>

<!-- Sidebar Overlay for Mobile -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<h1 class="title">Edit Student</h1>

<div class="form-container">
    <h2><i class="fas fa-user-edit"></i> Edit Student Information</h2>

    <?php if (isset($success)): ?>
        <div class="message success">
            <i class="fas fa-check-circle"></i> <?= $success ?>
        </div>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <div class="message error">
            <i class="fas fa-exclamation-circle"></i> 
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST" autocomplete="off">
        <!-- 🔐 CSRF Token -->
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        
        <!-- Student ID (Read-only) -->
        <label>Student ID</label>
        <input type="text" value="#<?= (int)$student['id'] ?>" readonly class="info-box">

        <!-- Full Name -->
        <label for="student_name">Full Name *</label>
        <input type="text" id="student_name" name="student_name" 
               value="<?= htmlspecialchars($student['student_name'], ENT_QUOTES, 'UTF-8') ?>" 
               required maxlength="100" placeholder="Enter student's full name">

        <!-- Age -->
        <label for="age">Age *</label>
        <input type="number" id="age" name="age" 
               value="<?= htmlspecialchars($student['age'], ENT_QUOTES, 'UTF-8') ?>" 
               min="4" max="100" required placeholder="e.g., 12">

        <!-- Standard/Class -->
        <label for="standard">Standard / Class *</label>
        <input type="text" id="standard" name="standard" 
               value="<?= htmlspecialchars($student['standard'], ENT_QUOTES, 'UTF-8') ?>" 
               required maxlength="50" placeholder="e.g., Form 2, Grade 7">

        <!-- Email -->
        <label for="email">Email Address *</label>
        <input type="email" id="email" name="email" 
               value="<?= htmlspecialchars($student['email'], ENT_QUOTES, 'UTF-8') ?>" 
               required maxlength="120" placeholder="student@example.com">

        <!-- Phone Number -->
        <label for="phone">Phone Number (Optional)</label>
        <input type="tel" id="phone" name="phone" 
               value="<?= htmlspecialchars($student['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>" 
               pattern="[0-9]{10}" maxlength="10"
               placeholder="10 digits only (e.g., 0712345678)"
               title="Please enter exactly 10 digits (0-9 only)">

        <!-- Read-only Club & Talent Info -->
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
            <div>
                <label>Assigned Club</label>
                <div class="info-box">
                    <strong><?= htmlspecialchars($student['club'] ?? 'Not Assigned', ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            </div>
            <div>
                <label>Talent Category</label>
                <div class="info-box">
                    <strong><?= htmlspecialchars($student['talent'] ?? 'Not Specified', ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            </div>
        </div>

        <!-- Username (Read-only) -->
        <label>Username (Login)</label>
        <input type="text" value="<?= htmlspecialchars($student['username'], ENT_QUOTES, 'UTF-8') ?>" readonly class="info-box">

        <!-- Action Buttons -->
        <div class="btn-group">
            <button type="submit" class="btn save-btn">
                <i class="fas fa-save"></i> Save Changes
            </button>
            <a href="view_student.php" class="btn cancel-btn">
                <i class="fas fa-times"></i> Cancel
            </a>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    
    // ===== Sidebar Toggle (matches header.php) =====
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    
    function toggleSidebar() {
        sidebar?.classList.toggle('active');
        document.body.classList.toggle('sidebar-open');
        if (menuToggle) {
            const isExpanded = sidebar?.classList.contains('active');
            menuToggle.setAttribute('aria-expanded', isExpanded ? 'true' : 'false');
        }
    }

    if (menuToggle) {
        menuToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            toggleSidebar();
        });
    }

    if (overlay) {
        overlay.addEventListener('click', function() {
            sidebar?.classList.remove('active');
            document.body.classList.remove('sidebar-open');
            if (menuToggle) menuToggle.setAttribute('aria-expanded', 'false');
        });
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && sidebar?.classList.contains('active')) {
            sidebar.classList.remove('active');
            document.body.classList.remove('sidebar-open');
            if (menuToggle) menuToggle.setAttribute('aria-expanded', 'false');
        }
    });

    sidebar?.addEventListener('click', function(e) { e.stopPropagation(); });

    // ===== Phone Number Validation =====
    const phoneInput = document.querySelector('input[name="phone"]');
    
    if (phoneInput) {
        // Allow only digits, max 10
        phoneInput.addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);
        });
        
        // Handle paste event
        phoneInput.addEventListener('paste', function(e) {
            e.preventDefault();
            const pasted = (e.clipboardData || window.clipboardData).getData('text');
            this.value = pasted.replace(/[^0-9]/g, '').slice(0, 10);
        });
    }

    // ===== Form Validation Feedback =====
    const form = document.querySelector('form');
    if (form) {
        form.addEventListener('submit', function(e) {
            const age = document.getElementById('age').value;
            if (age < 4 || age > 25) {
                e.preventDefault();
                alert('Age must be between 4 and 25 years!');
                document.getElementById('age').focus();
            }
        });
    }

    // ===== Auto-hide success messages after 5 seconds =====
    document.querySelectorAll('.message.success').forEach(msg => {
        setTimeout(() => {
            msg.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
            msg.style.opacity = '0';
            msg.style.transform = 'translateY(-10px)';
            setTimeout(() => msg.remove(), 300);
        }, 5000);
    });
});
</script>
</body>
</html>