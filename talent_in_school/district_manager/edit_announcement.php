<?php
session_start();
include "../component/connect.php";

// 🔐 Enforce PDO Exception Mode
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// 🔐 SECURITY FIX: Standardized authentication check (matches what login.php sets)
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'district_manager') {
    header("Location: /talent_in_school/login/unified_login.php?role=district_manager");
    exit;
}

// 🔐 SECURITY FIX: Use standardized session keys
$dm_region   = $_SESSION['region'] ?? '';           // Was: district_manager_region
$dm_district = $_SESSION['district'] ?? '';          // Was: district_manager_district
$dm_name     = $_SESSION['user_name'] ?? 'District Manager'; // Was: district_manager_full_name

// 🔐 CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ===============================
   🔍 FETCH EXISTING ANNOUNCEMENT
   =============================== */
$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header("Location: view_announcement.php");
    exit;
}

// 🔐 Scoped fetch: only allow editing announcements in this manager's region/district
$stmt = $pdo->prepare("SELECT * FROM announcements WHERE id = ? AND region = ? AND district = ?");
$stmt->execute([$id, $dm_region, $dm_district]);
$announcement = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$announcement) {
    $_SESSION['error_msg'] = "Announcement not found or access denied.";
    header("Location: view_announcement.php");
    exit;
}

/* ===============================
   📝 HANDLE FORM SUBMISSION
   =============================== */
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 🔐 CSRF Validation
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        $error = "Invalid security token. Please refresh the page.";
    } else {
        // 🧹 Sanitize & Validate
        $title          = trim($_POST['title'] ?? '');
        $description    = trim($_POST['description'] ?? '');
        $talent_category = trim($_POST['talent_category'] ?? '');
        $venue          = trim($_POST['venue'] ?? '');
        $start_date     = $_POST['start_date'] ?? '';
        $start_time     = $_POST['start_time'] ?? '';
        $end_date       = $_POST['end_date'] ?? '';
        $end_time       = $_POST['end_time'] ?? '';
        $requirements   = trim($_POST['requirements'] ?? '');

        $valid_cats = ['Music','Dance','Theater/Drama','Visual Arts','Literary Arts','Sports','Culinary Arts','Technology','Academic'];

        if (strlen($title) < 5 || strlen($title) > 255) {
            $error = "Title must be between 5 and 255 characters.";
        } elseif (!in_array($talent_category, $valid_cats, true)) {
            $error = "Invalid talent category selected.";
        } elseif (empty($venue) || strlen($venue) > 255) {
            $error = "Please provide a valid venue (max 255 characters).";
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) || !preg_match('/^\d{2}:\d{2}$/', $start_time)) {
            $error = "Invalid start date or time format.";
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date) || !preg_match('/^\d{2}:\d{2}$/', $end_time)) {
            $error = "Invalid end date or time format.";
        } else {
            $start_datetime = "$start_date $start_time:00";
            $end_datetime   = "$end_date $end_time:00";

            if (strtotime($end_datetime) <= strtotime($start_datetime)) {
                $error = "End date & time must be after start date & time.";
            } else {
                /* ===============================
                   💾 UPDATE DATABASE
                   =============================== */
                try {
                    $update_stmt = $pdo->prepare("
                        UPDATE announcements 
                        SET title = :title, description = :description, talent_category = :talent_category, 
                            venue = :venue, start_datetime = :start_datetime, end_datetime = :end_datetime, 
                            requirements = :requirements, updated_at = NOW()
                        WHERE id = :id AND region = :region AND district = :district
                    ");
                    
                    $update_stmt->execute([
                        ':title'          => $title,
                        ':description'    => $description ?: null,
                        ':talent_category'=> $talent_category,
                        ':venue'          => $venue,
                        ':start_datetime' => $start_datetime,
                        ':end_datetime'   => $end_datetime,
                        ':requirements'   => $requirements ?: null,
                        ':id'             => $id,
                        ':region'         => $dm_region,
                        ':district'       => $dm_district
                    ]);

                    if ($update_stmt->rowCount() > 0) {
                        $_SESSION['success_msg'] = "✅ Announcement updated successfully!";
                        header("Location: view_announcement.php");
                        exit;
                    } else {
                        $success = "No changes detected. Record remains unchanged.";
                    }
                } catch (PDOException $e) {
                    error_log("Update announcement error: " . $e->getMessage());
                    $error = "Database error. Please try again.";
                }
            }
        }
    }
}

/* ===============================
   🎨 PRE-FILL FORM DATA
   =============================== */
$f_title    = $_POST['title'] ?? $announcement['title'];
$f_desc     = $_POST['description'] ?? $announcement['description'];
$f_cat      = $_POST['talent_category'] ?? $announcement['talent_category'];
$f_venue    = $_POST['venue'] ?? $announcement['venue'];
$f_start_dt = $_POST['start_date'] ?? date('Y-m-d', strtotime($announcement['start_datetime']));
$f_start_tm = $_POST['start_time'] ?? date('H:i', strtotime($announcement['start_datetime']));
$f_end_dt   = $_POST['end_date'] ?? date('Y-m-d', strtotime($announcement['end_datetime']));
$f_end_tm   = $_POST['end_time'] ?? date('H:i', strtotime($announcement['end_datetime']));
$f_req      = $_POST['requirements'] ?? $announcement['requirements'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Announcement - District Manager</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        :root { --primary: #2563eb; --bg: #f8fafc; --card: #ffffff; --text: #1e293b; --border: #cbd5e1; --success: #166534; --error: #991b1b; }
        body { font-family: system-ui, -apple-system, sans-serif; background: var(--bg); color: var(--text); margin: 0; padding: 2rem; }
        .container { max-width: 750px; margin: 0 auto; background: var(--card); padding: 2rem; border-radius: 12px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); }
        h2 { margin-top: 0; color: var(--primary); display: flex; align-items: center; gap: 8px; }
        .form-group { margin-bottom: 1.25rem; }
        label { display: block; margin-bottom: 0.5rem; font-weight: 500; }
        input, select, textarea { width: 100%; padding: 0.75rem; border: 1px solid var(--border); border-radius: 8px; font-size: 1rem; box-sizing: border-box; transition: border-color 0.2s; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37,99,235,0.1); }
        textarea { min-height: 100px; resize: vertical; }
        .row { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .btn-row { display: flex; gap: 12px; margin-top: 1rem; }
        button { background: var(--primary); color: white; border: none; padding: 0.875rem 1.5rem; border-radius: 8px; font-size: 1rem; cursor: pointer; flex: 1; transition: opacity 0.2s; }
        button:hover { opacity: 0.9; }
        button.secondary { background: #64748b; }
        button:disabled { opacity: 0.6; cursor: not-allowed; }
        .alert { padding: 1rem; margin-bottom: 1rem; border-radius: 8px; font-weight: 500; }
        .alert.success { background: #dcfce7; color: var(--success); border: 1px solid #86efac; }
        .alert.error { background: #fee2e2; color: var(--error); border: 1px solid #fca5a5; }
        .required { color: #ef4444; margin-left: 2px; }
        .meta { font-size: 0.85rem; color: #64748b; margin-top: 4px; }
        @media (max-width: 600px) { .row { grid-template-columns: 1fr; } body { padding: 1rem; } .container { padding: 1.5rem; } }
    </style>
</head>
<body>
<?php include 'district_manager_header.php'; ?>

<div class="container">
    <h2><i class="fas fa-edit"></i> Edit Announcement</h2>
    
    <?php if ($error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success && !$error): ?><div class="alert success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

    <form id="editForm" method="POST" action="">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
        
        <div class="form-group">
            <label for="title">Announcement Title <span class="required">*</span></label>
            <input type="text" id="title" name="title" required placeholder="e.g., Regional Music Competition" maxlength="255" value="<?= htmlspecialchars($f_title) ?>">
        </div>

        <div class="form-group">
            <label for="description">Description</label>
            <textarea id="description" name="description" placeholder="Brief overview of the event..." maxlength="1000"><?= htmlspecialchars($f_desc) ?></textarea>
        </div>

        <div class="form-group">
            <label for="talent_category">Talent Category <span class="required">*</span></label>
            <select id="talent_category" name="talent_category" required>
                <option value="">Select Talent</option>
                <?php 
                $cats = ['Music'=>'🎵','Dance'=>'💃','Theater/Drama'=>'🎭','Visual Arts'=>'🎨','Literary Arts'=>'✍️','Sports'=>'⚽','Culinary Arts'=>'👨‍🍳','Technology'=>'💻','Academic'=>'📚'];
                foreach($cats as $val => $icon): ?>
                    <option value="<?= $val ?>" <?= $f_cat === $val ? 'selected' : '' ?>><?= $icon ?> <?= $val ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="venue">Venue <span class="required">*</span></label>
            <input type="text" id="venue" name="venue" required placeholder="e.g., Main Auditorium / Field 3" maxlength="255" value="<?= htmlspecialchars($f_venue) ?>">
        </div>

        <div class="row">
            <div class="form-group">
                <label for="start_date">Start Date <span class="required">*</span></label>
                <input type="date" id="start_date" name="start_date" required value="<?= htmlspecialchars($f_start_dt) ?>">
            </div>
            <div class="form-group">
                <label for="start_time">Start Time <span class="required">*</span></label>
                <input type="time" id="start_time" name="start_time" required value="<?= htmlspecialchars($f_start_tm) ?>">
            </div>
        </div>

        <div class="row">
            <div class="form-group">
                <label for="end_date">End Date <span class="required">*</span></label>
                <input type="date" id="end_date" name="end_date" required value="<?= htmlspecialchars($f_end_dt) ?>">
            </div>
            <div class="form-group">
                <label for="end_time">End Time <span class="required">*</span></label>
                <input type="time" id="end_time" name="end_time" required value="<?= htmlspecialchars($f_end_tm) ?>">
            </div>
        </div>

        <div class="form-group">
            <label for="requirements">Requirements / Notes</label>
            <textarea id="requirements" name="requirements" placeholder="e.g., Bring instruments, wear uniform, registration deadline..." maxlength="500"><?= htmlspecialchars($f_req) ?></textarea>
        </div>

        <div class="meta">Created by: <?= htmlspecialchars($announcement['created_by']) ?> • <?= date('M j, Y g:i A', strtotime($announcement['created_at'])) ?></div>

        <div class="btn-row">
            <button type="submit" id="submitBtn"><i class="fas fa-save"></i> Update Announcement</button>
            <a href="view_announcement.php" class="button secondary" style="display:flex;align-items:center;justify-content:center;text-decoration:none;flex:1;background:#64748b;color:white;padding:0.875rem 1.5rem;border-radius:8px;">Cancel</a>
        </div>
    </form>
</div>

<script>
    const form = document.getElementById('editForm');
    const submitBtn = document.getElementById('submitBtn');

    form.addEventListener('submit', () => {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
    });

    // Client-side datetime validation
    form.addEventListener('submit', (e) => {
        const start = new Date(document.getElementById('start_date').value + 'T' + document.getElementById('start_time').value);
        const end = new Date(document.getElementById('end_date').value + 'T' + document.getElementById('end_time').value);
        if (end <= start) {
            e.preventDefault();
            alert('End date & time must be after start date & time.');
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-save"></i> Update Announcement';
        }
    });
</script>
</body>
</html>