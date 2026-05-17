<?php
/**
 * View Registered Clubs for Sport Teachers
 * 🔐 School-scoped + CSRF secure + ✅ Sidebar toggle FIXED
 */

session_start();
include "../component/connect.php";

$message = [];
$message_type = '';

/* ============================================
   AUTHENTICATION
============================================ */
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'sport_teacher') {
    header("Location: ../login/unified_login.php?role=sport_teacher");
    exit;
}
if (!isset($_SESSION['user_id'], $_SESSION['school_id'], $_SESSION['user_name'])) {
    session_destroy();
    header("Location: ../login/unified_login.php?error=session_expired");
    exit;
}

$teacher_id   = $_SESSION['user_id'];
$school_id    = $_SESSION['school_id'];
$teacher_name = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');

/* ============================================
   CSRF TOKEN
============================================ */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ============================================
   SUCCESS MESSAGE
============================================ */
if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $message[] = "✅ Club deleted successfully.";
    $message_type = 'success';
}

/* ============================================
   DELETE CLUB
============================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_club'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message[] = "❌ Security validation failed.";
        $message_type = 'error';
    } else {
        $club_id = filter_input(INPUT_POST, 'club_id', FILTER_VALIDATE_INT);
        if (!$club_id) {
            $message[] = "❌ Invalid club ID.";
            $message_type = 'error';
        } else {
            try {
                $check = $pdo->prepare("SELECT id FROM clubs WHERE id = ? AND school_id = ? LIMIT 1");
                $check->execute([$club_id, $school_id]);
                if ($check->rowCount() > 0) {
                    $delete = $pdo->prepare("DELETE FROM clubs WHERE id = ? AND school_id = ? LIMIT 1");
                    $delete->execute([$club_id, $school_id]);
                    if ($delete->rowCount() > 0) {
                        header("Location: view_clubs.php?msg=deleted");
                        exit;
                    } else {
                        $message[] = "❌ Failed to delete club.";
                        $message_type = 'error';
                    }
                } else {
                    $message[] = "❌ Club not found or access denied.";
                    $message_type = 'error';
                }
            } catch (PDOException $e) {
                error_log("Delete error: " . $e->getMessage());
                $message[] = "❌ Database error.";
                $message_type = 'error';
            }
        }
    }
}

/* ============================================
   FETCH CLUBS
============================================ */
$clubs_stmt = $pdo->prepare("SELECT id, club_name, focus_area, activities, created_at FROM clubs WHERE school_id = ? ORDER BY created_at DESC");
$clubs_stmt->execute([$school_id]);
$clubs = $clubs_stmt->fetchAll(PDO::FETCH_ASSOC);

/* ============================================
   SECURITY HEADERS
============================================ */
header("X-Frame-Options: SAMEORIGIN");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Clubs</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    <style>
        /* ===== BASE ===== */
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Segoe UI', system-ui, sans-serif;
            background: #f8fafc;
            color: #334155;
            line-height: 1.6;
        }

        /* ===== HIDE TITLE ON MOBILE ===== */
        @media (max-width: 992px) {
            .navbar h1 { display: none !important; }
        }

        /* ===== LAYOUT ===== */
        .page-wrapper {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
            transition: margin-left 0.3s ease;
        }
        .header-section {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 30px 0 25px;
            flex-wrap: wrap;
            gap: 15px;
            transition: margin-left 0.3s ease;
        }
        .title {
            font-size: 1.8rem;
            font-weight: 700;
            color: #1e293b;
            position: relative;
            padding-bottom: 10px;
        }
        .title::after {
            content: '';
            position: absolute;
            bottom: 0; left: 0;
            width: 60px; height: 3px;
            background: linear-gradient(135deg, #3b82f6, #1e40af);
            border-radius: 2px;
        }
        .teacher-info {
            display: flex; align-items: center; gap: 8px;
            background: white; padding: 10px 18px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            font-weight: 500; color: #475569;
        }

        /* ===== MESSAGES ===== */
        .message {
            max-width: 1200px; margin: 15px auto 25px;
            padding: 14px 20px; border-radius: 10px;
            font-weight: 500; display: flex; align-items: center; gap: 10px;
            animation: slideDown 0.3s ease;
        }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .message.success { background: #dcfce7; color: #166534; border-left: 4px solid #22c55e; }
        .message.error { background: #fee2e2; color: #b91c1c; border-left: 4px solid #ef4444; }

        /* ===== TABLE ===== */
        .table-container {
            background: white; border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            padding: 20px; margin-bottom: 40px;
            transition: margin-left 0.3s ease;
        }
        .view-btn {
            display: inline-flex; align-items: center; gap: 8px;
            background: linear-gradient(135deg, #3b82f6, #1e40af);
            color: white; text-decoration: none;
            padding: 12px 24px; border-radius: 10px;
            font-weight: 600; margin-bottom: 20px;
            transition: all 0.2s;
        }
        .view-btn:hover { transform: translateY(-2px); box-shadow: 0 6px 16px rgba(59,130,246,0.4); }

        .table-wrapper { overflow-x: auto; border-radius: 12px; }
        .clubs-table {
            width: 100%; border-collapse: collapse;
            font-size: 0.95rem; min-width: 900px;
        }
        .clubs-table thead {
            background: linear-gradient(135deg, #3b82f6, #1e40af);
            color: white; position: sticky; top: 0; z-index: 5;
        }
        .clubs-table th, .clubs-table td {
            padding: 14px 16px; text-align: left;
        }
        .clubs-table tbody tr:hover { background: #f8fafc; }
        .focus-badge {
            display: inline-block; background: #dbeafe;
            color: #1e40af; padding: 5px 12px;
            border-radius: 20px; font-size: 0.85rem;
        }
        .activities-text {
            max-width: 250px; white-space: nowrap;
            overflow: hidden; text-overflow: ellipsis;
            color: #475569;
        }

        /* ===== ACTIONS ===== */
        .action-group { display: flex; gap: 8px; }
        .action-btn {
            width: 36px; height: 36px; border-radius: 8px;
            border: none; cursor: pointer;
            display: inline-flex; align-items: center; justify-content: center;
            transition: all 0.2s; font-size: 0.9rem;
        }
        .edit-btn { background: #3b82f6; color: white; }
        .edit-btn:hover { background: #2563eb; transform: translateY(-2px); }
        .delete-btn { background: #ef4444; color: white; }
        .delete-btn:hover { background: #dc2626; transform: translateY(-2px); }
        .delete-form { display: inline; }

        /* ===== EMPTY STATE ===== */
        .empty-state { text-align: center; padding: 50px 30px; color: #64748b; }
        .empty-state i { font-size: 3rem; color: #cbd5e1; margin-bottom: 20px; }
        .empty-state h3 { font-size: 1.3rem; color: #334155; margin: 0 0 10px; }
        .empty-state p { margin: 0 0 25px; }

        /* ===== SIDEBAR TOGGLE (Critical!) ===== */
        .sidebar {
            position: fixed; top: 80px; left: -280px;
            width: 280px; height: calc(100vh - 65px);
            background: white; box-shadow: 2px 0 10px rgba(0,0,0,0.1);
            z-index: 1000; transition: left 0.3s ease;
            overflow-y: auto; padding: 20px 0;
        }
        .sidebar.active { left: 0; }
        .sidebar-overlay {
            display: none; position: fixed;
            top: 65px; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.4); z-index: 999;
        }
        body.sidebar-open .sidebar-overlay { display: block; }

        /* Desktop: Push content */
        @media (min-width: 993px) {
            body.sidebar-open .page-wrapper,
            body.sidebar-open .header-section,
            body.sidebar-open .table-container {
                margin-left: 280px;
            }
        }
        /* Mobile: Overlay, no push */
        @media (max-width: 992px) {
            .page-wrapper, .header-section, .table-container {
                margin-left: 0 !important; margin-right: 0 !important;
            }
            .table-container { margin: 0 15px 30px; padding: 15px; }
            .header-section { flex-direction: column; align-items: flex-start; }
            .clubs-table { min-width: 700px; font-size: 0.9rem; }
            .view-btn { width: 100%; justify-content: center; }
        }
        @media (max-width: 480px) {
            .title { font-size: 1.3rem; }
            .clubs-table { font-size: 0.85rem; min-width: 600px; }
            .action-btn { width: 30px; height: 30px; }
        }

        /* Accessibility */
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                transition-duration: 0.01ms !important;
            }
        }
        .action-btn:focus, .view-btn:focus {
            outline: 2px solid #3b82f6; outline-offset: 2px;
        }
    </style>
</head>
<body>

<?php include 'sport_teacher_header.php'; ?>

<div class="page-wrapper">
    <div class="header-section">
        <h1 class="title">Clubs</h1>
        <div class="teacher-info">
            <i class="fas fa-user"></i>
            <?= $teacher_name ?>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="message <?= htmlspecialchars($message_type, ENT_QUOTES, 'UTF-8') ?>">
            <?php foreach($message as $msg): ?>
                <?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?><br>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($clubs)): ?>
        <div class="table-container">
            <a href="sport_teacher_register_clubs.php" class="view-btn">
                <i class="fas fa-plus"></i> Register Clubs
            </a>
            <div class="table-wrapper">
                <table class="clubs-table">
                    <thead>
                        <tr>
                            <th>Club Name</th>
                            <th>Focus Area</th>
                            <th>Activities</th>
                            <th>Date Added</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($clubs as $club): ?>
                        <tr>
                            <td><?= htmlspecialchars($club['club_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="focus-badge"><?= htmlspecialchars($club['focus_area'], ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td><div class="activities-text"><?= htmlspecialchars($club['activities'] ?? '', ENT_QUOTES, 'UTF-8') ?></div></td>
                            <td><?= date('M j, Y', strtotime($club['created_at'])) ?></td>
                            <td>
                                <div class="action-group">
                                    <a href="edit_club.php?id=<?= (int)$club['id'] ?>" class="action-btn edit-btn" title="Edit">
                                        <i class="fas fa-pencil-alt"></i>
                                    </a>
                                    <form method="POST" class="delete-form" onsubmit="return confirmDelete();" title="Delete">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="club_id" value="<?= (int)$club['id'] ?>">
                                        <button type="submit" name="delete_club" class="action-btn delete-btn">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
        <div class="table-container">
            <div class="empty-state">
                <i class="fas fa-folder-open"></i>
                <h3>No Clubs Registered Yet</h3>
                <p>Start by registering your first club.</p>
                <a href="sport_teacher_register_clubs.php" class="view-btn">
                    <i class="fas fa-plus"></i> Add Club
                </a>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- ✅ Sidebar Overlay (Required for mobile) -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- ✅ Sidebar Toggle JavaScript -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const menuToggle = document.getElementById('menuToggle');  // From your header ✅
    const sidebar = document.getElementById('sidebar');        // From your header ✅
    const overlay = document.getElementById('sidebarOverlay');

    function toggleSidebar() {
        if (sidebar) sidebar.classList.toggle('active');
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
            if (sidebar) sidebar.classList.remove('active');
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

    if (sidebar) {
        sidebar.addEventListener('click', function(e) { e.stopPropagation(); });
    }

    // Auto-hide messages
    document.querySelectorAll('.message').forEach(msg => {
        setTimeout(() => {
            msg.style.transition = 'opacity 0.3s ease';
            msg.style.opacity = '0';
            setTimeout(() => msg.remove(), 300);
        }, 5000);
    });
});

function confirmDelete() {
    return confirm("Are you sure you want to delete this club and its details?");
}
</script>

</body>
</html>