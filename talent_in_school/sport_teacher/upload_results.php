<?php
session_start();
include "../component/connect.php";

$messages = [];

// 🔐 Session check
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'sport_teacher') {
    header("Location: ../login/unified_login.php?role=sport_teacher");
    exit;
}

if (!isset($_SESSION['user_id'], $_SESSION['school_id'], $_SESSION['user_name'])) {
    session_destroy();
    header("Location: ../login/unified_login.php?error=session_expired");
    exit;
}

$teacher_id = $_SESSION['user_id'];
$school_id  = $_SESSION['school_id'];
$teacher_name = htmlspecialchars($_SESSION['user_name'], ENT_QUOTES, 'UTF-8');

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Helper functions
function getStatus($marks) { 
    if ($marks === null) return 'Not Set';
    return ($marks >= 50) ? 'Pending' : 'Not Pending'; 
}

function getGrade($marks) {
    if ($marks === null) return null;
    if ($marks >= 90) return 'A+'; 
    elseif ($marks >= 75) return 'A';
    elseif ($marks >= 60) return 'B+'; 
    elseif ($marks >= 50) return 'B';
    elseif ($marks >= 40) return 'C'; 
    elseif ($marks >= 30) return 'D';
    elseif ($marks >= 20) return 'E'; 
    else return 'F';
}

function getAutoRemarks($marks) {
    if ($marks === null) return null;
    if ($marks >= 90) return "Excellent"; 
    elseif ($marks >= 75) return "Very good";
    elseif ($marks >= 60) return "Good"; 
    elseif ($marks >= 50) return "Satisfactory";
    elseif ($marks >= 40) return "Fair"; 
    elseif ($marks >= 30) return "Poor";
    elseif ($marks >= 20) return "Unsatisfactory"; 
    else return "Failed";
}

// ✅ Flexible numeric validation
function validateMarks($value) {
    if ($value === '' || $value === null) return null;
    $clean = trim($value);
    if (!is_numeric($clean)) return false;
    $num = floatval($clean);
    if ($num < 0 || $num > 100) return false;
    return round($num);
}

// 📥 Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_results'])) {
    
    // CSRF validation
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $messages[] = ["type" => "error", "text" => "❌ Security validation failed."];
    } else {
        $results = $_POST['results'] ?? [];
        
        if (empty($results)) {
            $messages[] = ["type" => "error", "text" => "No student data received."];
        } 
        else {
            $success_count = 0;
            $skipped_count = 0;
            $error_details = [];
            
            foreach ($results as $student_id => $data) {
                // Validate student_id
                if (!ctype_digit((string)$student_id)) {
                    $error_details[] = "Invalid student ID: $student_id";
                    continue;
                }
                
                // Validate marks
                $marks = validateMarks($data['marks'] ?? '');
                if ($marks === false) {
                    $error_details[] = "Student #$student_id: Invalid marks '{$data['marks']}'";
                    continue;
                }
                
                // Clean text fields
                $remarks = substr(trim($data['remarks'] ?? ''), 0, 255);
                $talent = substr(trim($data['talent'] ?? ''), 0, 100);
                $club_name = substr(trim($data['club_name'] ?? ''), 0, 100);
                
                if (empty($talent) && empty($club_name)) {
                    $error_details[] = "Student #$student_id: Missing talent/club info";
                    continue;
                }
                
                try {
                    // Verify student belongs to this school
                    $verify = $pdo->prepare("SELECT id, student_name FROM students WHERE id = ? AND school_id = ?");
                    $verify->execute([$student_id, $school_id]);
                    $student = $verify->fetch(PDO::FETCH_ASSOC);
                    
                    if (!$student) {
                        $error_details[] = "Student #$student_id not found in your school";
                        continue;
                    }
                    
                    // Calculate derived values
                    $grade = getGrade($marks);
                    $status = getStatus($marks);
                    $auto_remarks = getAutoRemarks($marks);
                    $grade_point = $grade ? match($grade) {
                        'A+' => 1.0, 'A' => 1.5, 'B+' => 2.0, 'B' => 2.5,
                        'C' => 3.0, 'D' => 3.5, 'E' => 4.0, default => 4.5
                    } : null;
                    
                    $talent_normalized = strtolower(trim($talent));
                    
                    // 🔍 Check if result already exists for this student + talent
                    $check = $pdo->prepare("SELECT result_id FROM results WHERE student_id = ? AND LOWER(talent_name) = ?");
                    $check->execute([$student_id, $talent_normalized]);
                    
                    if ($check->rowCount() > 0) {
                        // ⏭️ SKIP: Result already exists - do NOT update as per requirement
                        $skipped_count++;
                        continue;
                    }
                    
                    // ✅ INSERT ONLY: Add new result for students that don't exist in results table
                    $query = "INSERT INTO results 
                        (student_id, talent_name, total_score, grade, grade_point, status, remarks, auto_remarks, uploaded_by, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                    $stmt = $pdo->prepare($query);
                    $stmt->execute([
                        $student_id, $talent_normalized, 
                        $marks, $grade, $grade_point, $status, 
                        $remarks, $auto_remarks, $teacher_id
                    ]);
                    
                    $success_count++;
                    
                } catch (PDOException $e) {
                    $errMsg = "Student #$student_id: " . $e->getMessage();
                    $error_details[] = $errMsg;
                    error_log("Result upload error: $errMsg");
                }
            }
            
            // Show results
            if ($success_count > 0) {
                $messages[] = ["type" => "success", "text" => "✅ $success_count new result(s) uploaded successfully!"];
            }
            
            if ($skipped_count > 0) {
                $messages[] = ["type" => "success", "text" => "⏭️ $skipped_count record(s) skipped (already exist in database)."];
            }
            
            if (!empty($error_details)) {
                $display_errors = array_slice($error_details, 0, 3);
                $error_msg = "⚠️ " . count($error_details) . " issue(s):<br>" . 
                            implode("<br>• ", array_map('htmlspecialchars', $display_errors));
                if (count($error_details) > 3) {
                    $error_msg .= "<br><small>...and " . (count($error_details) - 3) . " more</small>";
                }
                $messages[] = ["type" => "error", "text" => $error_msg];
            }
            
            // Re-fetch students
            $stmt = $pdo->prepare("SELECT id, student_name, username, talent, standard, club FROM students WHERE school_id = ? ORDER BY student_name ASC LIMIT 500");
            $stmt->execute([$school_id]);
            $students_in_school = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
}

// Fetch students for display
$students_in_school = [];
try {
    $stmt = $pdo->prepare("SELECT id, student_name, username, talent, standard, club FROM students WHERE school_id = ? ORDER BY student_name ASC LIMIT 500");
    $stmt->execute([$school_id]);
    $students_in_school = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $messages[] = ["type" => "error", "text" => "Database error: " . htmlspecialchars($e->getMessage())];
}

// Security headers
header("X-Frame-Options: SAMEORIGIN");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Talent Results</title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        .page-title { font-size: 2rem; color: #000; margin: 40px 0 8px; font-weight: 600; position: relative; padding-bottom: 12px; }
        .page-title::after { content: ''; position: absolute; bottom: 0; left: 0; width: 100%; height: 1px; background: #000; }
        .message { padding: 14px 20px; border-radius: 8px; margin: 0 20px 20px; display: flex; align-items: flex-start; gap: 10px; border-left: 4px solid; }
        .message.success { background: #d4edda; color: #155724; border-color: #28a745; }
        .message.error { background: #f8d7da; color: #721c24; border-color: #dc3545; }
        .form-card { background: white; border-radius: 12px; box-shadow: 0 3px 12px rgba(0,0,0,0.08); margin: 0 20px 40px; padding: 20px; }
        .view-btn { display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px; background: #6366f1; color: white; text-decoration: none; border-radius: 8px; margin-bottom: 15px; }
        .search-container { display: flex; gap: 10px; margin-bottom: 15px; flex-wrap: wrap; }
        .search-box { position: relative; flex: 1; min-width: 250px; }
        .search-box input { width: 100%; padding: 10px 40px 10px 40px; border: 2px solid #e2e8f0; border-radius: 8px; }
        .search-box i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; }
        .table-container { overflow-x: auto; border-radius: 8px; }
        .results-table { width: 100%; border-collapse: collapse; font-size: 0.9rem; min-width: 900px; }
        .results-table thead { background: #f8fafc; border-bottom: 2px solid #e2e8f0; position: sticky; top: 0; }
        .results-table th { padding: 14px 16px; text-align: left; font-weight: 600; color: #334155; }
        .results-table td { padding: 14px 16px; border-bottom: 1px solid #f1f5f9; color: #475569; }
        .marks-input { width: 100%; padding: 8px 12px; border: 2px solid #e2e8f0; border-radius: 6px; text-align: center; }
        .marks-input.has-value { border-color: #22c55e; background: #f0fdf4; }
        .grade-a { color: #10b981; font-weight: 600; }
        .grade-b { color: #3b82f6; font-weight: 600; }
        .grade-c { color: #f59e0b; font-weight: 600; }
        .footer { text-align: center; padding: 15px 25px 20px; color: #64748b; font-size: 0.88rem; }
        .footer a { color: #6366f1; text-decoration: none; font-weight: 500; }
        .footer a:hover { text-decoration: underline; }
        .grade-d, .grade-f { color: #ef4444; font-weight: 600; }
        .status-badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 0.8rem; font-weight: 500; }
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-not-pending { background: #f1f5f9; color: #475569; }
        .btn-submit { display: inline-flex; align-items: center; gap: 8px; padding: 14px 28px; background: #10b981; color: white; border: none; border-radius: 10px; font-size: 1rem; font-weight: 600; cursor: pointer; margin-top: 20px; }
        .btn-submit:hover { background: #059669; }
        .sidebar-overlay { display: none; position: fixed; top: 65px; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.4); z-index: 999; }
        body.sidebar-open .sidebar-overlay { display: block; }
        .sidebar { position: fixed; top: 80px; left: -280px; width: 280px; height: calc(100vh - 65px); background: white; z-index: 1000; transition: left 0.3s ease; }
        .sidebar.active { left: 0; }
        @media (min-width: 993px) { body.sidebar-open .form-card { margin-left: calc(280px + 2rem); } }
        @media (max-width: 992px) { .form-card { margin: 0 15px 30px !important; } .search-container { flex-direction: column; } }
    </style>
</head>
<body>
<?php include 'sport_teacher_header.php'; ?>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<h1 class="page-title">Upload Results</h1>

<?php foreach ($messages as $msg): ?>
    <div class="message <?= $msg['type'] ?>">
        <i class="fas <?= $msg['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
        <?= $msg['text'] ?>
    </div>
<?php endforeach; ?>

<div class="form-card">
    <form method="POST" id="resultForm">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
        
        <?php if (!empty($students_in_school)): ?>
            <a href="view_results.php" class="view-btn"><i class="fas fa-table"></i> View All Results</a>
            
            <div class="search-container">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchUsername" placeholder="Search by username..." maxlength="50">
                    <button type="button" class="search-clear" id="searchClear" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;color:#94a3b8;cursor:pointer;">×</button>
                </div>
                <span class="search-count" id="searchCount">Showing <?= count($students_in_school) ?> students</span>
            </div>
            
            <div class="table-container">
                <table class="results-table">
                    <thead>
                        <tr>
                            <th>Student</th><th>Username</th><th>Club</th><th>Talent</th>
                            <th>Marks (0-100)</th><th>Grade</th><th>Remarks</th><th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="tableBody">
                        <?php foreach($students_in_school as $student): 
                            $existing = null;
                            if (!empty($student['talent'])) {
                                $chk = $pdo->prepare("SELECT * FROM results WHERE student_id = ? AND LOWER(talent_name) = LOWER(?)");
                                $chk->execute([$student['id'], $student['talent']]);
                                $existing = $chk->fetch(PDO::FETCH_ASSOC);
                            }
                            $saved_marks = $existing ? $existing['total_score'] : '';
                            $student_id = (int)$student['id'];
                        ?>
                        <tr data-username="<?= strtolower(htmlspecialchars($student['username'])) ?>">
                            <td><?= htmlspecialchars($student['student_name']) ?></td>
                            <td><?= htmlspecialchars($student['username']) ?></td>
                            <td><?= htmlspecialchars($student['club']) ?></td>
                            <td><?= htmlspecialchars($student['talent']) ?></td>
                            <td>
                                <input type="number" name="results[<?= $student_id ?>][marks]" 
                                       min="0" max="100" placeholder="0-100"
                                       value="<?= $saved_marks !== '' ? (int)$saved_marks : '' ?>"
                                       class="marks-input" data-student="<?= $student_id ?>"
                                       <?= $existing ? 'disabled title="Result already exists"' : '' ?>>
                                <input type="hidden" name="results[<?= $student_id ?>][club_name]" value="<?= htmlspecialchars($student['club']) ?>">
                                <input type="hidden" name="results[<?= $student_id ?>][talent]" value="<?= htmlspecialchars($student['talent']) ?>">
                                <?php if ($existing): ?>
                                    <small style="color:#22c55e;display:block;margin-top:4px;">✓ Saved</small>
                                <?php endif; ?>
                            </td>
                            <td class="col-grade" id="grade_<?= $student_id ?>">
                                <?= $saved_marks !== '' ? '<span class="grade-'.strtolower(getGrade($saved_marks)[0] ?? 'x').'">'.(getGrade($saved_marks) ?? '—').'</span>' : '<span style="color:#95a5a6">—</span>' ?>
                            </td>
                            <td class="col-auto-remarks" id="auto_remarks_<?= $student_id ?>">
                                <?= $existing && $existing['auto_remarks'] ? htmlspecialchars($existing['auto_remarks']) : '<span style="color:#95a5a6;font-style:italic;">Enter marks</span>' ?>
                            </td>
                            <td class="col-status" id="status_<?= $student_id ?>">
                                <?= $saved_marks !== '' ? '<span class="status-badge status-'.strtolower(str_replace(' ','-',getStatus($saved_marks))).'">'.getStatus($saved_marks).'</span>' : '<span style="color:#95a5a6">—</span>' ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="no-results" id="noResults" style="display:none;text-align:center;padding:40px;color:#64748b;">
                    <i class="fas fa-user-slash fa-2x"></i><br><br>No student found.
                </div>
            </div>
            
            <button type="submit" name="submit_results" class="btn-submit" id="submitBtn">
                <i class="fas fa-upload"></i> Upload New Results
            </button>
        <?php else: ?>
            <div style="text-align:center;padding:60px;color:#64748b;">
                <i class="fas fa-users-slash fa-3x"></i><br><br>
                <strong>No students registered yet</strong><br>
                Register students first to upload results.
            </div>
        <?php endif; ?>
    </form>
</div>

<div class="footer">
    <p>&copy; <?php echo date('Y'); ?> - Design and Developed by <a href="../login/developer_info.php">new innovation 02 Tech</a> all rights reserved</p>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Sidebar toggle
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    
    function toggleSidebar() {
        sidebar?.classList.toggle('active');
        document.body.classList.toggle('sidebar-open');
        if (menuToggle) menuToggle.setAttribute('aria-expanded', sidebar?.classList.contains('active') ? 'true' : 'false');
    }
    if (menuToggle) menuToggle.addEventListener('click', e => { e.stopPropagation(); toggleSidebar(); });
    if (overlay) overlay.addEventListener('click', () => { sidebar?.classList.remove('active'); document.body.classList.remove('sidebar-open'); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && sidebar?.classList.contains('active')) { sidebar.classList.remove('active'); document.body.classList.remove('sidebar-open'); }});
    sidebar?.addEventListener('click', e => e.stopPropagation());
    
    // Search
    const searchInput = document.getElementById('searchUsername');
    const searchClear = document.getElementById('searchClear');
    const searchCount = document.getElementById('searchCount');
    const noResults = document.getElementById('noResults');
    const tableRows = document.querySelectorAll('#tableBody tr');
    
    searchInput?.addEventListener('input', function() {
        const query = this.value.toLowerCase().trim();
        let visible = 0;
        tableRows.forEach(row => {
            const match = row.dataset.username.includes(query);
            row.style.display = match ? '' : 'none';
            if (match) visible++;
        });
        searchCount.textContent = `Showing ${visible} of ${tableRows.length} students`;
        noResults.style.display = (visible === 0 && query) ? 'block' : 'none';
        searchClear.style.display = query ? 'block' : 'none';
    });
    searchClear?.addEventListener('click', () => { searchInput.value = ''; searchInput.focus(); searchInput.dispatchEvent(new Event('input')); });
    
    // Real-time grade/status update (only for enabled inputs)
    document.querySelectorAll('.marks-input:not([disabled])').forEach(input => {
        input.addEventListener('input', function() {
            const sid = this.dataset.student;
            const val = this.value.trim();
            const marks = val === '' ? null : parseFloat(val);
            
            this.classList.remove('has-value');
            if (val !== '' && marks !== null && marks >= 0 && marks <= 100) {
                this.classList.add('has-value');
            }
            
            if (marks === null || marks < 0 || marks > 100) {
                document.getElementById(`grade_${sid}`).innerHTML = '<span style="color:#95a5a6">—</span>';
                document.getElementById(`status_${sid}`).innerHTML = '<span style="color:#95a5a6">—</span>';
                document.getElementById(`auto_remarks_${sid}`).innerHTML = '<span style="color:#95a5a6;font-style:italic;">Enter 0-100</span>';
                return;
            }
            
            // Update displays
            let grade = marks >= 90 ? 'A+' : marks >= 75 ? 'A' : marks >= 60 ? 'B+' : marks >= 50 ? 'B' : marks >= 40 ? 'C' : marks >= 30 ? 'D' : marks >= 20 ? 'E' : 'F';
            let gc = grade[0]?.toLowerCase() || 'x';
            document.getElementById(`grade_${sid}`).innerHTML = `<span class="grade-${gc}"><strong>${grade}</strong></span>`;
            
            const status = marks >= 50 ? 'Pending' : 'Not Pending';
            const sc = status.toLowerCase().replace(' ', '-');
            document.getElementById(`status_${sid}`).innerHTML = `<span class="status-badge status-${sc}">${status}</span>`;
            
            const remarks = marks >= 90 ? "Excellent" : marks >= 75 ? "Very good" : marks >= 60 ? "Good" : marks >= 50 ? "Satisfactory" : marks >= 40 ? "Fair" : marks >= 30 ? "Poor" : marks >= 20 ? "Unsatisfactory" : "Failed";
            document.getElementById(`auto_remarks_${sid}`).textContent = remarks;
        });
    });
    
    // Auto-hide success messages
    document.querySelectorAll('.message.success').forEach(msg => {
        setTimeout(() => {
            msg.style.transition = 'opacity 0.3s';
            msg.style.opacity = '0';
            setTimeout(() => msg.remove(), 300);
        }, 5000);
    });
});
</script>
</body>
</html>