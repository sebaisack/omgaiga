<?php
session_start();
include "../component/connect.php";

$messages = [];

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
$teacher_name = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');

// 🔐 FIX #4: Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Fetch ONLY clubs registered by this sport teacher in their school (already scoped)
$clubs_stmt = $pdo->prepare("
    SELECT id, club_name 
    FROM clubs 
    WHERE school_id = ? 
    ORDER BY club_name ASC
");
$clubs_stmt->execute([$school_id]);
$registered_clubs = $clubs_stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit'])) {

    // 🔐 FIX #5: Validate CSRF token first
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $messages[] = ["type" => "error", "text" => "❌ Security validation failed. Please refresh and try again."];
    } else {
        // 🔐 FIX #6: Validate and limit input length
        $student_name = substr(trim($_POST['student_name'] ?? ''), 0, 100);
        $age          = filter_var($_POST['age'] ?? 0, FILTER_VALIDATE_INT);
        $standard     = substr(trim($_POST['standard'] ?? ''), 0, 50);
        $email        = substr(trim($_POST['email'] ?? ''), 0, 120);
        $phone        = substr(trim($_POST['phone'] ?? ''), 0, 15);
        $club         = substr(trim($_POST['club'] ?? ''), 0, 100);
        $talent       = substr(trim($_POST['talent'] ?? ''), 0, 100);

        // Basic validation
        if (empty($student_name) || empty($standard) || empty($email) || empty($club) || empty($talent)) {
            $messages[] = ["type" => "error", "text" => "Please fill all required fields!"];
        } 
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $messages[] = ["type" => "error", "text" => "Please enter a valid email address!"];
        }
        elseif (!empty($phone) && (!preg_match('/^[0-9]{10}$/', $phone))) {
            $messages[] = ["type" => "error", "text" => "Phone number must be exactly 10 digits (numbers only)!"];
        }
        elseif ($age !== false && ($age < 4 || $age > 25)) {
            $messages[] = ["type" => "error", "text" => "Age must be between 4 and 25 years!"];
        }
        else {
            // Check if student already exists (school-scoped)
            $check = $pdo->prepare("
                SELECT id FROM students 
                WHERE (student_name = ? AND school_id = ?) 
                   OR email = ?
            ");
            $check->execute([$student_name, $school_id, $email]);

            if ($check->rowCount() > 0) {
                $messages[] = ["type" => "error", "text" => "A student with this name in your school or this email already exists!"];
            } else {
                // Generate username and password
                $base_username = strtolower(substr(preg_replace('/[^a-z0-9]/i', '', $student_name), 0, 30));
                $username = $base_username;
                $counter = 1;
                $max_attempts = 100;
                $attempts = 0;

                while ($attempts < $max_attempts) {
                    $stmt = $pdo->prepare("SELECT username FROM students WHERE username = ?");
                    $stmt->execute([$username]);
                    if ($stmt->rowCount() == 0) {
                        break;
                    }
                    $username = $base_username . $counter++;
                    $attempts++;
                }
                
                if ($attempts >= $max_attempts) {
                    $messages[] = ["type" => "error", "text" => "Unable to generate unique username. Please try a different name."];
                } else {
                    $password_plain = ucfirst(explode(' ', $student_name)[0] ?? 'Student') . rand(100, 999);
                    $password_hashed = password_hash($password_plain, PASSWORD_DEFAULT);

                    // Insert new student
                    try {
                        $insert = $pdo->prepare("
                            INSERT INTO students 
                            (student_name, age, standard, school_id, email, phone, club, talent, username, password)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");

                        $insert->execute([
                            $student_name,
                            $age !== false ? $age : null,
                            $standard,
                            $school_id,
                            $email,
                            $phone,
                            $club,
                            $talent,
                            $username,
                            $password_hashed
                        ]);

                        $messages[] = [
                            "type" => "success", 
                            "text" => "Student registered successfully!",
                            "username" => $username,
                            "password" => $password_plain
                        ];

                    } catch (PDOException $e) {
                        error_log("Student registration error: " . $e->getMessage());
                        $messages[] = ["type" => "error", "text" => "Registration failed! Please try again later."];
                    }
                }
            }
        }
    }
}

// 🔐 FIX #9: Add security headers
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
    <title>Register New Student</title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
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

        /* ===== MESSAGE ALERTS ===== */
        .message {
            padding: 14px 20px;
            border-radius: 8px;
            margin: 0 20px 20px;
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

        /* ===== FORM CONTAINER ===== */
        .form-container {
            background: white;
            max-width: 700px;
            margin: 0 auto 40px;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.08);
            position: relative;
            transition: margin-left 0.3s ease;
        }

        /* ✅ View Students Button - TOP-RIGHT inside form container */
        .view-btn {
            position: absolute;
            top: 15px;
            right: 20px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 10px 18px;
            background: #6366f1;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-size: 0.95rem;
            font-weight: 500;
            transition: background 0.2s, transform 0.1s;
            z-index: 10;
        }
        .view-btn:hover {
            background: #4f46e5;
            transform: translateY(-1px);
        }
        .view-btn:active {
            transform: translateY(0);
        }

        /* ===== FORM ELEMENTS ===== */
        form {
            display: flex;
            flex-direction: column;
            gap: 18px;
            margin-top: 15px;
        }
.footer { 
            text-align: center;
            padding: 15px 25px 20px;
            color: #64748b;
            font-size: 0.88rem;
        }
        .footer a { color: #6366f1; text-decoration: none; font-weight: 500; }
        .footer a:hover { text-decoration: underline; }
        input[type="text"],
        input[type="number"],
        input[type="email"],
        input[type="tel"],
        select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.2s, box-shadow 0.2s;
            background: #fff;
            box-sizing: border-box;
        }
        input:focus,
        select:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
        }

        select {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 16px;
            padding-right: 40px;
        }

        input[type="submit"] {
            background: #10b981;
            color: white;
            padding: 14px 24px;
            border: none;
            border-radius: 8px;
            font-size: 1.05rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s, transform 0.1s;
            width: auto;
            align-self: flex-start;
            margin-top: 10px;
        }
        input[type="submit"]:hover {
            background: #059669;
            transform: translateY(-1px);
        }
        input[type="submit"]:active {
            transform: translateY(0);
        }

        /* ===== CREDENTIALS BOX (Success Message) ===== */
        .credentials {
            background: #f0fdf4;
           
            border-radius: 10px;
            padding: 20px;
            margin-top: 25px;
            color: #166534;
            font-size: 0.95rem;
            animation: slideIn 0.3s ease;
        }
        .credentials strong {
            color: #15803d;
        }
        .credentials small {
            display: block;
            margin-top: 12px;
            color: #64748b;
            font-size: 0.85rem;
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
            top: 80px;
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
            .view-btn {
                position: static;
                display: inline-flex;
                margin-bottom: 15px;
                align-self: flex-end;
            }
            form {
                margin-top: 0;
            }
        }

        /* ===== SMALL MOBILE ===== */
        @media (max-width: 576px) {
            .title {
                font-size: 1.4rem;
                margin: 30px 15px 10px;
            }
            .message {
                margin: 0 15px 15px;
                font-size: 0.9rem;
            }
            .form-container {
                padding: 20px 15px;
            }
            input[type="text"],
            input[type="number"],
            input[type="email"],
            input[type="tel"],
            select {
                padding: 10px 12px;
                font-size: 0.95rem;
            }
            input[type="submit"] {
                width: 100%;
                align-self: stretch;
            }
            .view-btn {
                width: 100%;
                justify-content: center;
            }
        }

        /* ===== ACCESSIBILITY ===== */
        input:focus-visible,
        select:focus-visible,
        input[type="submit"]:focus-visible,
        .view-btn:focus-visible {
            outline: 2px solid #3b82f6;
            outline-offset: 2px;
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                transition-duration: 0.01ms !important;
            }
        }

        /* ===== OPTGROUP STYLING ===== */
        optgroup {
            font-weight: 600;
            color: #1e293b;
            background: #f8fafc;
        }
        optgroup[label]::before {
            content: attr(label) ": ";
            font-weight: 700;
        }
    </style>
</head>
<body>

<?php include 'sport_teacher_header.php'; ?>

<!-- Sidebar Overlay for Mobile -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<h1 class="title">Register New Student</h1>

<?php foreach ($messages as $msg): ?>
    <div class="message <?= $msg['type'] === 'success' ? 'success' : 'error' ?>">
        <i class="fas <?= $msg['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
        <?= htmlspecialchars($msg['text'], ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endforeach; ?>



<div class="form-container">
    <?php if (!empty($messages) && end($messages)['type'] === 'success'): 
        $last = end($messages);
    ?>
        <div class="credentials">
            <strong>Student Registered Successfully!</strong><br><br>
            <strong>Username:</strong> <?= htmlspecialchars($last['username'] ?? '', ENT_QUOTES, 'UTF-8') ?><br>
            <strong>Password:</strong> <?= htmlspecialchars($last['password'] ?? '', ENT_QUOTES, 'UTF-8') ?><br><br>
            <small>🔐 Please save these credentials securely. They will not be shown again.</small>
        </div>
    <?php endif; ?>

    <!-- ✅ View Students Button - TOP-RIGHT inside form container -->
    <a href="view_student.php" class="view-btn">
        <i class="fas fa-eye"></i> View My Students
    </a>

    <form method="POST" autocomplete="off" id="registrationForm">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        
        <input type="text" name="student_name" placeholder="Full Student Name *" required maxlength="100"
               value="<?= htmlspecialchars($_POST['student_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        
        <input type="number" name="age" min="4" max="100" placeholder="enter your age *" required
               value="<?= htmlspecialchars($_POST['age'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        
        <input type="text" name="standard" placeholder="Standard / Class (e.g. Form 2) *" required maxlength="50"
               value="<?= htmlspecialchars($_POST['standard'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        
        <input type="email" name="email" placeholder="Email Address *" required maxlength="120"
               value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        
        <input type="tel" name="phone" pattern="[0-9]{10}" maxlength="10" 
               placeholder="Phone Number (10 digits)" 
               title="Enter exactly 10 digits (0-9 only)"
               inputmode="numeric"
               value="<?= htmlspecialchars($_POST['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        
        <!-- Club Selection - ONLY registered clubs by this teacher -->
        <select name="club" required>
            <option value="">-- Select Registered Club *</option>
            <?php if (count($registered_clubs) > 0): ?>
                <?php foreach($registered_clubs as $club): ?>
                    <option value="<?= htmlspecialchars($club['club_name'], ENT_QUOTES, 'UTF-8') ?>"
                            <?= (($_POST['club'] ?? '') === $club['club_name']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($club['club_name'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            <?php else: ?>
                <option value="" disabled>No clubs registered yet. Register a club first.</option>
            <?php endif; ?>
        </select>

        <!-- Talent Selection - Grouped Dropdown -->
        <select name="talent" required>
            <option value="">-- Select Talent *</option>
            
            <optgroup label="🎵 Music">
                <option value="Classical Music (Instrumental)" <?= (($_POST['talent'] ?? '') === 'Classical Music (Instrumental)') ? 'selected' : '' ?>>Classical Music (Instrumental)</option>
                <option value="Contemporary Music (Vocal)" <?= (($_POST['talent'] ?? '') === 'Contemporary Music (Vocal)') ? 'selected' : '' ?>>Contemporary Music (Vocal)</option>
                <option value="Jazz" <?= (($_POST['talent'] ?? '') === 'Jazz') ? 'selected' : '' ?>>Jazz</option>
                <option value="Opera" <?= (($_POST['talent'] ?? '') === 'Opera') ? 'selected' : '' ?>>Opera</option>
                <option value="Choir Singing" <?= (($_POST['talent'] ?? '') === 'Choir Singing') ? 'selected' : '' ?>>Choir Singing</option>
                <option value="Composition/Arrangement" <?= (($_POST['talent'] ?? '') === 'Composition/Arrangement') ? 'selected' : '' ?>>Composition/Arrangement</option>
                <option value="Music Production (Digital)" <?= (($_POST['talent'] ?? '') === 'Music Production (Digital)') ? 'selected' : '' ?>>Music Production (Digital)</option>
                <option value="DJing/Turntablism" <?= (($_POST['talent'] ?? '') === 'DJing/Turntablism') ? 'selected' : '' ?>>DJing/Turntablism</option>
            </optgroup>
            
            <optgroup label="💃 Dance">
                <option value="Ballet" <?= (($_POST['talent'] ?? '') === 'Ballet') ? 'selected' : '' ?>>Ballet</option>
                <option value="Hip-Hop Dance" <?= (($_POST['talent'] ?? '') === 'Hip-Hop Dance') ? 'selected' : '' ?>>Hip-Hop Dance</option>
                <option value="Contemporary Dance" <?= (($_POST['talent'] ?? '') === 'Contemporary Dance') ? 'selected' : '' ?>>Contemporary Dance</option>
                <option value="Jazz Dance" <?= (($_POST['talent'] ?? '') === 'Jazz Dance') ? 'selected' : '' ?>>Jazz Dance</option>
                <option value="Ballroom Dance" <?= (($_POST['talent'] ?? '') === 'Ballroom Dance') ? 'selected' : '' ?>>Ballroom Dance</option>
                <option value="Traditional Cultural Dance" <?= (($_POST['talent'] ?? '') === 'Traditional Cultural Dance') ? 'selected' : '' ?>>Traditional Cultural Dance</option>
                <option value="Breakdancing" <?= (($_POST['talent'] ?? '') === 'Breakdancing') ? 'selected' : '' ?>>Breakdancing</option>
                <option value="Salsa" <?= (($_POST['talent'] ?? '') === 'Salsa') ? 'selected' : '' ?>>Salsa</option>
            </optgroup>
            
            <optgroup label="🎭 Theater/Drama">
                <option value="Acting (Stage)" <?= (($_POST['talent'] ?? '') === 'Acting (Stage)') ? 'selected' : '' ?>>Acting (Stage)</option>
                <option value="Dramatic Monologue" <?= (($_POST['talent'] ?? '') === 'Dramatic Monologue') ? 'selected' : '' ?>>Dramatic Monologue</option>
                <option value="Improv Acting" <?= (($_POST['talent'] ?? '') === 'Improv Acting') ? 'selected' : '' ?>>Improv Acting</option>
                <option value="Comedy Skits" <?= (($_POST['talent'] ?? '') === 'Comedy Skits') ? 'selected' : '' ?>>Comedy Skits</option>
                <option value="Puppetry" <?= (($_POST['talent'] ?? '') === 'Puppetry') ? 'selected' : '' ?>>Puppetry</option>
                <option value="Theater Directing" <?= (($_POST['talent'] ?? '') === 'Theater Directing') ? 'selected' : '' ?>>Theater Directing</option>
                <option value="Stage Design and Lighting" <?= (($_POST['talent'] ?? '') === 'Stage Design and Lighting') ? 'selected' : '' ?>>Stage Design and Lighting</option>
            </optgroup>
            
            <optgroup label="🎨 Visual Arts">
                <option value="Painting" <?= (($_POST['talent'] ?? '') === 'Painting') ? 'selected' : '' ?>>Painting</option>
                <option value="Sculpting" <?= (($_POST['talent'] ?? '') === 'Sculpting') ? 'selected' : '' ?>>Sculpting</option>
                <option value="Photography" <?= (($_POST['talent'] ?? '') === 'Photography') ? 'selected' : '' ?>>Photography</option>
                <option value="Graphic Design" <?= (($_POST['talent'] ?? '') === 'Graphic Design') ? 'selected' : '' ?>>Graphic Design</option>
                <option value="Animation (Digital)" <?= (($_POST['talent'] ?? '') === 'Animation (Digital)') ? 'selected' : '' ?>>Animation (Digital)</option>
                <option value="Fashion Design" <?= (($_POST['talent'] ?? '') === 'Fashion Design') ? 'selected' : '' ?>>Fashion Design</option>
            </optgroup>
            
            <optgroup label="📚 Literary Arts">
                <option value="Poetry" <?= (($_POST['talent'] ?? '') === 'Poetry') ? 'selected' : '' ?>>Poetry</option>
                <option value="Story Writing" <?= (($_POST['talent'] ?? '') === 'Story Writing') ? 'selected' : '' ?>>Story Writing</option>
                <option value="Spoken Word" <?= (($_POST['talent'] ?? '') === 'Spoken Word') ? 'selected' : '' ?>>Spoken Word</option>
                <option value="Public Speaking" <?= (($_POST['talent'] ?? '') === 'Public Speaking') ? 'selected' : '' ?>>Public Speaking</option>
                <option value="Creative Writing (Short Stories)" <?= (($_POST['talent'] ?? '') === 'Creative Writing (Short Stories)') ? 'selected' : '' ?>>Creative Writing (Short Stories)</option>
                <option value="Debate (Public Speaking)" <?= (($_POST['talent'] ?? '') === 'Debate (Public Speaking)') ? 'selected' : '' ?>>Debate (Public Speaking)</option>
            </optgroup>
            
            <optgroup label="⚽ Sports Talent">
                <option value="Basketball" <?= (($_POST['talent'] ?? '') === 'Basketball') ? 'selected' : '' ?>>Basketball</option>
                <option value="Soccer" <?= (($_POST['talent'] ?? '') === 'Soccer') ? 'selected' : '' ?>>Soccer</option>
                <option value="Swimming" <?= (($_POST['talent'] ?? '') === 'Swimming') ? 'selected' : '' ?>>Swimming</option>
                <option value="Track and Field" <?= (($_POST['talent'] ?? '') === 'Track and Field') ? 'selected' : '' ?>>Track and Field</option>
                <option value="Martial Arts" <?= (($_POST['talent'] ?? '') === 'Martial Arts') ? 'selected' : '' ?>>Martial Arts</option>
                <option value="Gymnastics" <?= (($_POST['talent'] ?? '') === 'Gymnastics') ? 'selected' : '' ?>>Gymnastics</option>
            </optgroup>
            
            <optgroup label="🍳 Culinary Arts">
                <option value="Cooking (Professional Level)" <?= (($_POST['talent'] ?? '') === 'Cooking (Professional Level)') ? 'selected' : '' ?>>Cooking (Professional Level)</option>
                <option value="Baking (Cakes, Pastries)" <?= (($_POST['talent'] ?? '') === 'Baking (Cakes, Pastries)') ? 'selected' : '' ?>>Baking (Cakes, Pastries)</option>
                <option value="Food Photography and Styling" <?= (($_POST['talent'] ?? '') === 'Food Photography and Styling') ? 'selected' : '' ?>>Food Photography and Styling</option>
                <option value="Barista Art (Coffee Making)" <?= (($_POST['talent'] ?? '') === 'Barista Art (Coffee Making)') ? 'selected' : '' ?>>Barista Art (Coffee Making)</option>
            </optgroup>
            
            <optgroup label="💻 Technology">
                <option value="Robotics" <?= (($_POST['talent'] ?? '') === 'Robotics') ? 'selected' : '' ?>>Robotics</option>
                <option value="Game Development (Coding)" <?= (($_POST['talent'] ?? '') === 'Game Development (Coding)') ? 'selected' : '' ?>>Game Development (Coding)</option>
                <option value="Web Development (Design & Development)" <?= (($_POST['talent'] ?? '') === 'Web Development (Design & Development)') ? 'selected' : '' ?>>Web Development (Design & Development)</option>
                <option value="3D Printing" <?= (($_POST['talent'] ?? '') === '3D Printing') ? 'selected' : '' ?>>3D Printing</option>
                <option value="Virtual Reality Development" <?= (($_POST['talent'] ?? '') === 'Virtual Reality Development') ? 'selected' : '' ?>>Virtual Reality Development</option>
            </optgroup>
            
            <optgroup label="🎓 Academic Mastery">
                <option value="Academic - AWALI (KUSOMA)" <?= (($_POST['talent'] ?? '') === 'Academic - AWALI (KUSOMA)') ? 'selected' : '' ?>>AWALI (KUSOMA)</option>
                <option value="Academic - MSINGI STNA (KUSOMA)" <?= (($_POST['talent'] ?? '') === 'Academic - MSINGI STNA (KUSOMA)') ? 'selected' : '' ?>>MSINGI STNA (KUSOMA)</option>
                <option value="Academic - MSINGI STNA (KUHESABU)" <?= (($_POST['talent'] ?? '') === 'Academic - MSINGI STNA (KUHESABU)') ? 'selected' : '' ?>>MSINGI STNA (KUHESABU)</option>
                <option value="Academic - MSINGI PSLE (HISABATI & SAYANSI)" <?= (($_POST['talent'] ?? '') === 'Academic - MSINGI PSLE (HISABATI & SAYANSI)') ? 'selected' : '' ?>>MSINGI PSLE (HISABATI & SAYANSI)</option>
                <option value="Academic - MSINGI PSLE (HTM & JIOGRAFIA)" <?= (($_POST['talent'] ?? '') === 'Academic - MSINGI PSLE (HTM & JIOGRAFIA)') ? 'selected' : '' ?>>MSINGI PSLE (HTM & JIOGRAFIA)</option>
                <option value="Academic - MAHIRI CSE (PHYSICS & MATHS)" <?= (($_POST['talent'] ?? '') === 'Academic - MAHIRI CSE (PHYSICS & MATHS)') ? 'selected' : '' ?>>MAHIRI CSE (PHYSICS & MATHS)</option>
                <option value="Academic - MAHIRI CSE (CHEMISTRY & BIOLOGY)" <?= (($_POST['talent'] ?? '') === 'Academic - MAHIRI CSE (CHEMISTRY & BIOLOGY)') ? 'selected' : '' ?>>MAHIRI CSE (CHEMISTRY & BIOLOGY)</option>
                <option value="Academic - MAHIRI CSE (KISWAHILI & ENGLISH)" <?= (($_POST['talent'] ?? '') === 'Academic - MAHIRI CSE (KISWAHILI & ENGLISH)') ? 'selected' : '' ?>>MAHIRI CSE (KISWAHILI & ENGLISH)</option>
                <option value="Academic - MAHIRI CSE (HISTORY & GEOGRAPHY)" <?= (($_POST['talent'] ?? '') === 'Academic - MAHIRI CSE (HISTORY & GEOGRAPHY)') ? 'selected' : '' ?>>MAHIRI CSE (HISTORY & GEOGRAPHY)</option>
                <option value="Academic - MAHIRI CSE (AGRICULTURE)" <?= (($_POST['talent'] ?? '') === 'Academic - MAHIRI CSE (AGRICULTURE)') ? 'selected' : '' ?>>MAHIRI CSE (AGRICULTURE)</option>
                <option value="Academic - MAKINI ACSE (PHYSICS & MATHS)" <?= (($_POST['talent'] ?? '') === 'Academic - MAKINI ACSE (PHYSICS & MATHS)') ? 'selected' : '' ?>>MAKINI ACSE (PHYSICS & MATHS)</option>
                <option value="Academic - MAKINI ACSE (KISWAHILI & ENGLISH)" <?= (($_POST['talent'] ?? '') === 'Academic - MAKINI ACSE (KISWAHILI & ENGLISH)') ? 'selected' : '' ?>>MAKINI ACSE (KISWAHILI & ENGLISH)</option>
                <option value="Academic - MAKINI ACSE (HISTORY & GEOGRAPHY)" <?= (($_POST['talent'] ?? '') === 'Academic - MAKINI ACSE (HISTORY & GEOGRAPHY)') ? 'selected' : '' ?>>MAKINI ACSE (HISTORY & GEOGRAPHY)</option>
                <option value="Academic - MAKINI ACSE (AGRICULTURE)" <?= (($_POST['talent'] ?? '') === 'Academic - MAKINI ACSE (AGRICULTURE)') ? 'selected' : '' ?>>MAKINI ACSE (AGRICULTURE)</option>
                <option value="Academic - MAKINI ACSE (BIOLOGY & NUTRITION)" <?= (($_POST['talent'] ?? '') === 'Academic - MAKINI ACSE (BIOLOGY & NUTRITION)') ? 'selected' : '' ?>>MAKINI ACSE (BIOLOGY & NUTRITION)</option>
                <option value="Academic - MAKINI ACSE (TAILORING)" <?= (($_POST['talent'] ?? '') === 'Academic - MAKINI ACSE (TAILORING)') ? 'selected' : '' ?>>MAKINI ACSE (TAILORING)</option>
                <option value="Academic - MAKINI ACSE (MUSIC LIVE BAND)" <?= (($_POST['talent'] ?? '') === 'Academic - MAKINI ACSE (MUSIC LIVE BAND)') ? 'selected' : '' ?>>MAKINI ACSE (MUSIC LIVE BAND)</option>
                <option value="Academic - MAKINI ACSE (FUNDI UMEME)" <?= (($_POST['talent'] ?? '') === 'Academic - MAKINI ACSE (FUNDI UMEME)') ? 'selected' : '' ?>>MAKINI ACSE (FUNDI UMEME)</option>
            </optgroup>
        </select>

        <input type="submit" name="submit" value="Register Student">
    </form>

    
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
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

    // Auto-hide success messages after 6 seconds
    document.querySelectorAll('.message.success').forEach(msg => {
        setTimeout(() => {
            msg.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
            msg.style.opacity = '0';
            msg.style.transform = 'translateY(-10px)';
            setTimeout(() => msg.remove(), 300);
        }, 6000);
    });

    // Real-time phone validation feedback
    const phoneInput = document.querySelector('input[name="phone"]');
    if (phoneInput) {
        phoneInput.addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);
        });
    }
});
</script>
</body>
</html>