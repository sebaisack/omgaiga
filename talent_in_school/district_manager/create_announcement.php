<?php
session_start();
include "../component/connect.php";

// 🔐 SECURITY FIX: Standardized session check (matches what login.php sets)
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'district_manager') {
    header("Location: /talent_in_school/login/unified_login.php?role=district_manager");
    exit;
}

// 🔐 SECURITY FIX: Use standardized session keys
$dm_region   = $_SESSION['region'] ?? '';           // Was: district_manager_region
$dm_district = $_SESSION['district'] ?? '';          // Was: district_manager_district
$dm_name     = $_SESSION['user_name'] ?? 'District Manager'; // Was: district_manager_full_name

// 🔐 Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ===============================
   📬 HANDLE FORM SUBMISSION (AJAX)
   =============================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    // 🔐 CSRF Validation
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token. Please refresh the page.']);
        exit;
    }

    // 🧹 Sanitize & Validate Input
    $title          = trim($_POST['title'] ?? '');
    $description    = trim($_POST['description'] ?? '');
    $talent_category = trim($_POST['talent_category'] ?? '');
    $venue          = trim($_POST['venue'] ?? '');
    $start_date     = $_POST['start_date'] ?? '';
    $start_time     = $_POST['start_time'] ?? '';
    $end_date       = $_POST['end_date'] ?? '';
    $end_time       = $_POST['end_time'] ?? '';
    $requirements   = trim($_POST['requirements'] ?? '');

    $errors = [];

    if (strlen($title) < 5 || strlen($title) > 255) {
        $errors[] = "Title must be between 5 and 255 characters.";
    }
    if (!in_array($talent_category, ['Music','Dance','Theater/Drama','Visual Arts','Literary Arts','Sports','Culinary Arts','Technology','Academic'])) {
        $errors[] = "Invalid talent category selected.";
    }
    if (empty($venue) || strlen($venue) > 255) {
        $errors[] = "Please provide a valid venue (max 255 characters).";
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) || !preg_match('/^\d{2}:\d{2}$/', $start_time)) {
        $errors[] = "Invalid start date or time format.";
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date) || !preg_match('/^\d{2}:\d{2}$/', $end_time)) {
        $errors[] = "Invalid end date or time format.";
    }

    // 🕐 Combine & Validate Datetimes
    $start_datetime = "$start_date $start_time:00";
    $end_datetime   = "$end_date $end_time:00";

    if (strtotime($end_datetime) <= strtotime($start_datetime)) {
        $errors[] = "End date & time must be after start date & time.";
    }

    if (!empty($errors)) {
        echo json_encode(['success' => false, 'message' => implode(" ", $errors)]);
        exit;
    }

    /* ===============================
       💾 INSERT INTO DATABASE
       =============================== */
    try {
        // 🎯 Calculate initial status with EXACT boundary logic
        $now = date('Y-m-d H:i:s');
        
        if ($start_datetime > $now) {
            $initial_status = 'upcoming';
        } elseif ($start_datetime <= $now && $end_datetime >= $now) {
            $initial_status = 'ongoing'; // ✅ Triggers on exact start/end match
        } else {
            $initial_status = 'past';
        }

        $stmt = $pdo->prepare("
            INSERT INTO announcements 
            (title, description, talent_category, venue, start_datetime, end_datetime, status, requirements, region, district, created_by)
            VALUES 
            (:title, :description, :talent_category, :venue, :start_datetime, :end_datetime, :status, :requirements, :region, :district, :created_by)
        ");
        
        $stmt->execute([
            ':title'          => $title,
            ':description'    => $description ?: null,
            ':talent_category'=> $talent_category,
            ':venue'          => $venue,
            ':start_datetime' => $start_datetime,
            ':end_datetime'   => $end_datetime,
            ':status'         => $initial_status,
            ':requirements'   => $requirements ?: null,
            ':region'         => $dm_region,
            ':district'       => $dm_district,
            ':created_by'     => $dm_name
        ]);

        // 🔄 Rotate CSRF token for security
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        echo json_encode([
            'success' => true, 
            'message' => '✅ Announcement published successfully!',
            'new_csrf' => $_SESSION['csrf_token']
        ]);
    } catch (PDOException $e) {
        error_log("Announcement insert error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error. Please try again.']);
    }
    exit; // Stop here for AJAX request
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Announcement - District Manager</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        :root { --primary: #2563eb; --bg: #f8fafc; --card: #ffffff; --text: #1e293b; --border: #cbd5e1; --success: #166534; --error: #991b1b; }
        body { font-family: system-ui, -apple-system, sans-serif; background: var(--bg); color: var(--text); margin: 0; padding: 2rem; }
        .container { max-width: 700px; margin: 0 auto; background: var(--card); padding: 2rem; border-radius: 12px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); }
        h2 { margin-top: 0; color: var(--primary); }
        .form-group { margin-bottom: 1.25rem; }
        label { display: block; margin-bottom: 0.5rem; font-weight: 500; }
        input, select, textarea { width: 100%; padding: 0.75rem; border: 1px solid var(--border); border-radius: 8px; font-size: 1rem; box-sizing: border-box; transition: border-color 0.2s; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37,99,235,0.1); }
        textarea { min-height: 100px; resize: vertical; }
        .row { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        button { background: var(--primary); color: white; border: none; padding: 0.875rem 1.5rem; border-radius: 8px; font-size: 1rem; cursor: pointer; width: 100%; margin-top: 0.5rem; transition: opacity 0.2s; }
        button:hover { opacity: 0.9; }
        button:disabled { opacity: 0.6; cursor: not-allowed; }
        .alert { padding: 1rem; margin-bottom: 1rem; border-radius: 8px; display: none; font-weight: 500; }
        .alert.success { background: #dcfce7; color: var(--success); border: 1px solid #86efac; }
        .alert.error { background: #fee2e2; color: var(--error); border: 1px solid #fca5a5; }
        .required { color: #ef4444; margin-left: 2px; }
        @media (max-width: 600px) { .row { grid-template-columns: 1fr; } body { padding: 1rem; } .container { padding: 1.5rem; } }
    </style>
</head>
<body>
    <?php include 'district_manager_header.php'; ?>
    <div class="container">
        <h2>Create New Announcement</h2>
        <div id="alert" class="alert"></div>
        
        <form id="announcementForm" method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
            
            <div class="form-group">
                <label for="title">Announcement Title <span class="required">*</span></label>
                <input type="text" id="title" name="title" required placeholder="e.g., Regional Music Competition" maxlength="255">
            </div>

            <div class="form-group">
                <label for="description">Description</label>
                <textarea id="description" name="description" placeholder="Brief overview of the event..." maxlength="1000"></textarea>
            </div>

            <div class="form-group">
                <label for="talent_category">Talent Category <span class="required">*</span></label>
                <select id="talent_category" name="talent_category" required>
                    <option value="">Select Talent</option>
                    <option value="Music">🎵 Music</option>
                    <option value="Dance">💃 Dance</option>
                    <option value="Theater/Drama">🎭 Theater / Drama</option>
                    <option value="Visual Arts">🎨 Visual Arts</option>
                    <option value="Literary Arts">✍️ Literary Arts</option>
                    <option value="Sports">⚽ Sports</option>
                    <option value="Culinary Arts">👨‍🍳 Culinary Arts</option>
                    <option value="Technology">💻 Technology</option>
                    <option value="Academic">📚 Academic</option>
                </select>
            </div>

            <div class="form-group">
                <label for="venue">Venue <span class="required">*</span></label>
                <input type="text" id="venue" name="venue" required placeholder="e.g., Main Auditorium / Field 3" maxlength="255">
            </div>

            <div class="row">
                <div class="form-group">
                    <label for="start_date">Start Date <span class="required">*</span></label>
                    <input type="date" id="start_date" name="start_date" required min="<?= date('Y-m-d') ?>">
                </div>
                <div class="form-group">
                    <label for="start_time">Start Time <span class="required">*</span></label>
                    <input type="time" id="start_time" name="start_time" required>
                </div>
            </div>

            <div class="row">
                <div class="form-group">
                    <label for="end_date">End Date <span class="required">*</span></label>
                    <input type="date" id="end_date" name="end_date" required min="<?= date('Y-m-d') ?>">
                </div>
                <div class="form-group">
                    <label for="end_time">End Time <span class="required">*</span></label>
                    <input type="time" id="end_time" name="end_time" required>
                </div>
            </div>

            <div class="form-group">
                <label for="requirements">Requirements / Notes</label>
                <textarea id="requirements" name="requirements" placeholder="e.g., Bring instruments, wear uniform, registration deadline..." maxlength="500"></textarea>
            </div>

            <button type="submit" id="submitBtn">Publish Announcement</button>
        </form>
    </div>

    <script>
        const alertBox = document.getElementById('alert');
        const form = document.getElementById('announcementForm');
        const submitBtn = document.getElementById('submitBtn');

        // Set min date to today for date inputs
        const today = new Date().toISOString().split('T')[0];
        document.querySelectorAll('input[type="date"]').forEach(input => {
            if (!input.min) input.min = today;
        });

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            alertBox.style.display = 'none';
            submitBtn.disabled = true;
            submitBtn.textContent = 'Publishing...';
            
            const formData = new FormData(form);
            
            // Client-side datetime validation (extra layer)
            const start = new Date(formData.get('start_date') + 'T' + formData.get('start_time'));
            const end = new Date(formData.get('end_date') + 'T' + formData.get('end_time'));
            if (end <= start) {
                showAlert('End date & time must be after start date & time.', 'error');
                resetBtn();
                return;
            }

            try {
                const res = await fetch('create_announcement.php', { 
                    method: 'POST', 
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                
                // Handle non-JSON responses (e.g., PHP errors)
                const contentType = res.headers.get('content-type');
                if (!contentType || !contentType.includes('application/json')) {
                    throw new Error('Server returned invalid response');
                }
                
                const data = await res.json();
                
                if (data.success) {
                    showAlert(data.message, 'success');
                    form.reset();
                    // Update CSRF token for next submission
                    document.querySelector('input[name="csrf_token"]').value = data.new_csrf;
                } else {
                    showAlert(data.message, 'error');
                }
            } catch (err) {
                console.error('Submission error:', err);
                showAlert('Network error. Please check your connection and try again.', 'error');
            } finally {
                resetBtn();
            }
        });

        function showAlert(msg, type) {
            alertBox.textContent = msg;
            alertBox.className = `alert ${type}`;
            alertBox.style.display = 'block';
            // Auto-hide success messages after 5 seconds
            if (type === 'success') {
                setTimeout(() => {
                    alertBox.style.display = 'none';
                }, 5000);
            }
        }

        function resetBtn() {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Publish Announcement';
        }
    </script>
</body>
</html>