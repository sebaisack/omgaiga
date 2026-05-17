<?php
// edit_club.php - Secure club update page
session_start();
include "../component/connect.php";

// 🔐 Authentication & Authorization
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'sport_teacher' || !isset($_SESSION['user_id'], $_SESSION['school_id'])) {
    header("Location: ../login/unified_login.php?role=sport_teacher");
    exit;
}

$school_id = $_SESSION['school_id'];
$club_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$club_id) {
    header("Location: view_clubs.php?error=invalid_id");
    exit;
}

// Fetch club + verify school ownership (prevents unauthorized access)
$stmt = $pdo->prepare("SELECT * FROM clubs WHERE id = ? AND school_id = ?");
$stmt->execute([$club_id, $school_id]);
$club = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$club) {
    header("Location: view_clubs.php?error=not_found");
    exit;
}

// Handle form submission
$error = '';
if (isset($_POST['update'])) {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        $error = "❌ Security validation failed.";
    } else {
        $focus_area = substr(trim($_POST['focus_area'] ?? ''), 0, 150);
        $activities = substr(trim($_POST['activities'] ?? ''), 0, 500); // ✅ Empty allowed
        
        if (empty($focus_area)) {
            $error = "Focus Area is required.";
        } else {
            $update = $pdo->prepare("
                UPDATE clubs 
                SET focus_area = ?, activities = ?, updated_at = NOW() 
                WHERE id = ? AND school_id = ?
            ");
            $update->execute([$focus_area, $activities, $club_id, $school_id]);
            
            header("Location: view_clubs.php?msg=updated");
            exit;
        }
    }
}

// Ensure CSRF token exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Club</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; margin: 0; padding: 20px; }
        .form-container { max-width: 600px; margin: 40px auto; background: white; padding: 30px; border-radius: 12px; box-shadow: 0 3px 12px rgba(0,0,0,0.08); }
        h2 { margin: 0 0 20px; color: #1e293b; }
        label { display: block; margin: 15px 0 5px; font-weight: 600; color: #334155; }
        input[type="text"], textarea { width: 100%; padding: 12px; border: 2px solid #e2e8f0; border-radius: 8px; font-size: 1rem; box-sizing: border-box; }
        input[disabled] { background: #f1f5f9; cursor: not-allowed; }
        input:focus, textarea:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.15); }
        textarea { min-height: 100px; resize: vertical; }
        .btn-group { display: flex; gap: 10px; margin-top: 25px; flex-wrap: wrap; }
        .btn { padding: 12px 24px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; font-size: 1rem; }
        .btn-primary { background: #3b82f6; color: white; }
        .btn-primary:hover { background: #2563eb; }
        .btn-secondary { background: #64748b; color: white; }
        .btn-secondary:hover { background: #475569; }
        .error { background: #f8d7da; color: #721c24; padding: 12px; border-radius: 6px; margin-bottom: 20px; border-left: 4px solid #dc3545; }
        small { color: #64748b; display: block; margin-top: 4px; }
    </style>
</head>
<body>
<?php include 'sport_teacher_header.php'; ?>

<div class="form-container">
    <h2>✏️ Edit: <?= htmlspecialchars($club['club_name']) ?></h2>
    
    <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        
        <label>Club Name</label>
        <input type="text" value="<?= htmlspecialchars($club['club_name']) ?>" disabled>
        <small>Club name cannot be changed after creation.</small>
        
        <label>Focus Area <span style="color:#dc2626">*</span></label>
        <input type="text" name="focus_area" value="<?= htmlspecialchars($club['focus_area']) ?>" required maxlength="150" placeholder="e.g. Football, Singing, Robotics...">
        
        <label>Activities (Optional)</label>
        <textarea name="activities" maxlength="500" placeholder="Describe main activities..."><?= htmlspecialchars($club['activities']) ?></textarea>
        <small>Leave blank to clear this field. Empty values are allowed.</small>
        
        <div class="btn-group">
            <button type="submit" name="update" class="btn btn-primary">
                <i class="fas fa-save"></i> Save Changes
            </button>
            <a href="view_clubs.php" class="btn btn-secondary">
                <i class="fas fa-times"></i> Cancel
            </a>
        </div>
    </form>
</div>
</body>
</html>