<?php
session_start();
include "../component/connect.php";

$message = [];

// 🔐 FIX #1: Use standardized session check matching unified_login.php
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'sport_teacher') {
    header("Location: ../login/unified_login.php?role=sport_teacher");
    exit;
}

// 🔐 FIX #2: Verify required session data exists
if (!isset($_SESSION['user_id'], $_SESSION['school_id'])) {
    session_destroy();
    header("Location: ../login/unified_login.php?error=session_expired");
    exit;
}

$teacher_id = $_SESSION['user_id'];
$school_id  = $_SESSION['school_id'];

// 🔐 FIX #3: Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Predefined 10 Clubs (whitelist - safe)
$clubs_list = [
    "Rumanyika Club", "Ibanda Club", "Serengeti  Club", "Burigi Club", "Mikumi club", "Mtagata Club", "Ngorongoro Club", "Saanane  Club", "Rubondo  Club", "Gombe Club"
];

// Get total students in this school
$total_students_stmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE school_id = ?");
$total_students_stmt->execute([$school_id]);
$total_students = $total_students_stmt->fetchColumn();

// Determine maximum allowed clubs based on school size
if ($total_students <= 200) {
    $max_clubs = 3;
} elseif ($total_students <= 499) {
    $max_clubs = 5;
} else {
    $max_clubs = 10;
}

// Get current number of clubs for this school
$current_stmt = $pdo->prepare("SELECT COUNT(*) FROM clubs WHERE school_id = ?");
$current_stmt->execute([$school_id]);
$current_clubs = $current_stmt->fetchColumn();

// Handle form submission
if (isset($_POST['submit'])) {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $message[] = "❌ Security validation failed. Please refresh and try again.";
    } else {
        $club_name  = substr(trim($_POST['club_name'] ?? ''), 0, 100);
        $focus_area = substr(trim($_POST['focus_area'] ?? ''), 0, 150);
        $activities = substr(trim($_POST['activities'] ?? ''), 0, 500);

        if (empty($club_name) || empty($focus_area)) {
            $message[] = "Club Name and Focus Area are required!";
        } elseif (!in_array($club_name, $clubs_list, true)) {
            $message[] = "Invalid club selection. Please choose from the approved list.";
        } elseif ($current_clubs >= $max_clubs) {
            $message[] = "Maximum limit reached! Your school can only have $max_clubs clubs.";
        } else {
            $check = $pdo->prepare("SELECT id FROM clubs WHERE school_id = ? AND club_name = ?");
            $check->execute([$school_id, $club_name]);

            if ($check->rowCount() > 0) {
                $message[] = "This club is already registered in your school!";
            } else {
                $insert = $pdo->prepare("
                    INSERT INTO clubs (school_id, club_name, focus_area, activities)
                    VALUES (?, ?, ?, ?)
                ");
                $insert->execute([$school_id, $club_name, $focus_area, $activities]);
                $message[] = "✅ Club <strong>" . htmlspecialchars($club_name, ENT_QUOTES, 'UTF-8') . "</strong> registered successfully!";
                $current_clubs++;
            }
        }
    }
}

// 🔐 FIX #8: Add security headers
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
    <title>Register New Club</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    <meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src https://cdnjs.cloudflare.com;">

    <style>
        /* ===== PAGE TITLE & LIMIT INFO ===== */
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

        .limit-info {
            background: #f8fafc;
            border-left: 4px solid #3b82f6;
            padding: 12px 20px;
            margin: 0 20px 25px;
            border-radius: 0 8px 8px 0;
            font-size: 0.95rem;
            color: #334155;
            transition: margin-left 0.3s ease;
        }

        /* ===== MESSAGE ALERTS ===== */
        .message {
            margin: 0 20px 20px;
            padding: 14px 20px;
            border-radius: 8px;
            font-size: 0.95rem;
            border-left: 4px solid;
            animation: slideIn 0.3s ease;
        }
        .message[style*="#d4edda"] {
            background: #d4edda;
            color: #155724;
            border-color: #28a745;
        }
        .message[style*="#f8d7da"] {
            background: #f8d7da;
            color: #721c24;
            border-color: #dc3545;
        }
        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* ===== FORM CONTAINER ===== */
        .form-container {
            background: white;
            max-width: 650px;
            margin: 0 auto 40px;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.08);
            position: relative;
            transition: margin-left 0.3s ease;
        }

        .view-btn {
            position: absolute;
            top: 15px;
            right: 20px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            background: #6366f1;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-size: 0.9rem;
            transition: background 0.2s;
        }
        .view-btn:hover {
            background: #4f46e5;
        }
        .view-btn i {
            font-size: 0.85rem;
        }

        /* ===== FORM ELEMENTS ===== */
        form {
            display: flex;
            flex-direction: column;
            gap: 20px;
            margin-top: 10px;
        }

        label {
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 6px;
            display: block;
            font-size: 0.95rem;
        }

        select,
        input[type="text"],
        textarea {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.2s, box-shadow 0.2s;
            background: #fff;
            box-sizing: border-box;
        }
        select:focus,
        input[type="text"]:focus,
        textarea:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
        }

        textarea {
            min-height: 120px;
            resize: vertical;
            font-family: inherit;
        }

        .btn {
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
        .btn:hover {
            background: #059669;
            transform: translateY(-1px);
        }
        .btn:active {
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
            body.sidebar-open .limit-info,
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
            .limit-info,
            .form-container {
                margin-left: 0 !important;
                margin-right: 0 !important;
            }
            .form-container {
                margin: 0 15px 30px;
                padding: 25px 20px;
            }
            .view-btn {
                position: static;
                display: inline-flex;
                margin-bottom: 15px;
            }
        }

        /* ===== SMALL MOBILE ===== */
        @media (max-width: 576px) {
            .title {
                font-size: 1.4rem;
                margin: 30px 15px 10px;
            }
            .limit-info {
                margin: 0 15px 20px;
                font-size: 0.9rem;
            }
            .btn {
                width: 100%;
                align-self: stretch;
            }
        }

        /* ===== ACCESSIBILITY ===== */
        .btn:focus-visible,
        .view-btn:focus-visible,
        select:focus-visible,
        input:focus-visible,
        textarea:focus-visible {
            outline: 2px solid #3b82f6;
            outline-offset: 2px;
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>
<body>

<?php include 'sport_teacher_header.php'; ?>

<h1 class="title">Register New Club</h1>

<div class="limit-info">
    <strong>School Size:</strong> <?= number_format($total_students) ?> students<br>
    <strong>Maximum Clubs Allowed:</strong> <?= (int)$max_clubs ?> 
    (Current: <?= (int)$current_clubs ?> / <?= (int)$max_clubs ?>)
</div>

<?php if (!empty($message)): ?>
    <?php foreach($message as $msg): ?>
        <div class="message">
            <?= $msg ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<div class="form-container">
    <!-- View All Clubs Button - Top Right -->
    <a href="view_clubs.php" class="view-btn">
        <i class="fas fa-eye"></i> View All Clubs
    </a>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        
        <label for="club_name">Select Club Name</label>
        <select name="club_name" id="club_name" required>
            <option value="">-- Choose Club --</option>
            <?php foreach($clubs_list as $club): ?>
                <option value="<?= htmlspecialchars($club, ENT_QUOTES, 'UTF-8') ?>" 
                        <?= (($_POST['club_name'] ?? '') === $club) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($club, ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="focus_area">Focus Area</label>
        <input type="text" name="focus_area" id="focus_area" 
               placeholder="e.g. Singing, Football, Art, Robotics..." 
               required 
               maxlength="150"
               value="<?= htmlspecialchars($_POST['focus_area'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

        <label for="activities">Activities (Optional)</label>
        <textarea name="activities" id="activities" 
                  placeholder="Describe the main activities and events..."
                  maxlength="500"><?= htmlspecialchars($_POST['activities'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>

        <button type="submit" name="submit" class="btn">
            <i class="fas fa-plus-circle"></i> Register Club
        </button>
    </form>
</div>

<!-- Sidebar Overlay for Mobile -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const menuToggle = document.getElementById('menuToggle'); // ✅ Match header button ID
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

    // Menu button click
    if (menuToggle) {
        menuToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            toggleSidebar();
        });
    }

    // Overlay click to close
    if (overlay) {
        overlay.addEventListener('click', function() {
            sidebar?.classList.remove('active');
            document.body.classList.remove('sidebar-open');
            if (menuToggle) menuToggle.setAttribute('aria-expanded', 'false');
        });
    }

    // Close on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && sidebar?.classList.contains('active')) {
            sidebar.classList.remove('active');
            document.body.classList.remove('sidebar-open');
            if (menuToggle) menuToggle.setAttribute('aria-expanded', 'false');
        }
    });

    // Prevent sidebar clicks from closing
    sidebar?.addEventListener('click', function(e) {
        e.stopPropagation();
    });

    // Auto-hide messages after 5 seconds
    document.querySelectorAll('.message').forEach(msg => {
        setTimeout(() => {
            msg.style.transition = 'opacity 0.3s ease';
            msg.style.opacity = '0';
            setTimeout(() => msg.remove(), 300);
        }, 5000);
    });
});
</script>
</body>
</html>