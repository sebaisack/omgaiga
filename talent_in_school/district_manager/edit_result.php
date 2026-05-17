<?php
// File: /district_manager/edit_result.php
session_start();
include "../component/connect.php";

// ✅ SECURITY FIX: Standardized authentication check (matches what login.php sets)
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'district_manager') {
    header("Location: /talent_in_school/login/unified_login.php?role=district_manager");
    exit;
}

// 🔐 SECURITY FIX: Get standardized session keys for scoping
$dm_region   = $_SESSION['region'] ?? '';
$dm_district = $_SESSION['district'] ?? '';

$message = [];
$result_id = (int)($_GET['id'] ?? $_POST['result_id'] ?? 0);

// ✅ Validate result_id
if ($result_id <= 0) {
    header("Location: promote_students.php");
    exit;
}

// 🔐 SECURITY FIX: Scoped fetch - only allow accessing results in this manager's region/district
$stmt = $pdo->prepare("
    SELECT r.*, s.student_name, s.username, s.club, s.standard 
    FROM results r 
    JOIN students s ON r.student_id = s.id
    JOIN schools sch ON s.school_id = sch.school_id
    WHERE r.result_id = ? 
    AND sch.region = ? 
    AND sch.district = ?
");
$stmt->execute([$result_id, $dm_region, $dm_district]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$result) {
    $_SESSION['message'] = "❌ Assessment not found or access denied!";
    header("Location: promote_students.php");
    exit;
}

/* ===============================
   HANDLE FORM SUBMISSION (UPDATE)
   =============================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_changes'])) {
    
    $total_score = (int)($_POST['total_score'] ?? 0);
    $grade = trim($_POST['grade'] ?? '');
    $status = trim($_POST['status'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');
    $talent_name = trim($_POST['talent_name'] ?? '');
    
    // ✅ Validation
    if ($total_score < 0 || $total_score > 100) {
        $message[] = "Score must be between 0 and 100.";
    } elseif (!in_array($status, ['Pending', 'Not Pending', 'Promoted'])) {
        $message[] = "Invalid status value.";
    } else {
        try {
            // 🔐 SECURITY FIX: Scoped UPDATE - only allow updating results in this manager's region/district
            $update = $pdo->prepare("
                UPDATE results r
                JOIN students s ON r.student_id = s.id
                JOIN schools sch ON s.school_id = sch.school_id
                SET r.total_score = ?, r.grade = ?, r.status = ?, r.remarks = ?, r.talent_name = ?
                WHERE r.result_id = ?
                AND sch.region = ?
                AND sch.district = ?
            ");
            
            $update->execute([
                $total_score, $grade, $status, $remarks, $talent_name, $result_id, $dm_region, $dm_district
            ]);
            
            $message[] = "<div style='color:#27ae60;font-weight:600;text-align:center;'>
                            ✅ Assessment updated successfully!
                          </div>";
            
            // ✅ Refresh result data to show updated values (with same scoping)
            $stmt->execute([$result_id, $dm_region, $dm_district]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            $message[] = "Error: " . htmlspecialchars($e->getMessage());
            error_log("Edit error: " . $e->getMessage());
        }
    }
}

// ✅ Helper: Generate grade options
$grade_options = ['A+','A','B+','B','C','D','E','F'];
$status_options = ['Pending', 'Not Pending', 'Promoted'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Assessment - District Manager</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    
    <style>
        /* ===== CSS VARIABLES (Match header.php for consistency) ===== */
        :root {
            --primary: #3498db;
            --primary-dark: #2980b9;
            --success: #166534;
            --success-light: #22c55e;
            --warning: #92400e;
            --info: #1e40af;
            --purple: #7e22ce;
            --danger: #ef4444;
            --text-dark: #1e293b;
            --text-medium: #334155;
            --text-light: #64748b;
            --bg-light: #f8fafc;
            --bg-white: #ffffff;
            --border: #e2e8f0;
            --shadow: 0 3px 8px rgba(0,0,0,0.1);
            --shadow-hover: 0 8px 25px rgba(0,0,0,0.15);
            --radius: 12px;
            --transition: all 0.3s ease;
            --navbar-height: 76px;
            --sidebar-width: 280px;
        }

        /* ===== BASE RESET ===== */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--bg-light);
            color: var(--text-dark);
            line-height: 1.6;
         
            margin-top: 6rem;
        }

        /* ===== CONTENT WRAPPER ===== */
        .container {
            padding: 20px;
            transition: margin-left 0.3s ease;
            max-width: 800px;
            margin: 5rem 0;
        }
        
        @media (min-width: 993px) {
            body.sidebar-active .container {
                margin-left: var(--sidebar-width);
            }
        }
        
        @media (max-width: 992px) {
            .container { margin-left: 0 !important; }
        }

        /* ===== PAGE HEADER ===== */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin: calc(var(--navbar-height) + 10px) 0 20px;
            padding: 0 20px;
            max-width: 1400px;
            margin-left: auto;
            margin-right: auto;
        }
        .page-title {
            font-size: 1.8rem;
            font-weight: 600;
            color: var(--text-dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .page-title i { color: var(--primary); }
        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 10px 18px;
            background: var(--bg-white);
            color: var(--text-medium);
            text-decoration: none;
            border-radius: 8px;
            font-weight: 500;
            border: 1px solid var(--border);
            transition: var(--transition);
            font-size: 0.9rem;
        }
        .btn-back:hover {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
            transform: translateY(-2px);
        }

        /* ===== MESSAGE BOXES ===== */
        .message {
            padding: 14px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 500;
            text-align: center;
            animation: slideDown 0.3s ease;
        }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .message.success {
            background: #dcfce7;
            color: var(--success);
            border: 1px solid #86efac;
        }
        .message.error {
            background: #fee2e2;
            color: var(--danger);
            border: 1px solid #fca5a5;
        }

        /* ===== EDIT CARD ===== */
        .edit-card {
            background: var(--bg-white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            overflow: hidden;
        }
        .card-header {
            background: linear-gradient(135deg, var(--primary), var(--info));
            color: white;
            padding: 20px 24px;
            font-size: 1.3rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .card-header i { font-size: 1.2rem; }
        .card-body {
            padding: 24px;
        }

        /* ===== STUDENT SUMMARY ===== */
        .student-summary {
            background: var(--bg-light);
            padding: 16px 20px;
            border-radius: 10px;
            margin-bottom: 24px;
            border-left: 4px solid var(--primary);
        }
        .student-summary p {
            margin: 6px 0;
            color: var(--text-medium);
            font-size: 0.95rem;
        }
        .student-summary strong {
            color: var(--text-dark);
            font-weight: 600;
        }

        /* ===== FORM STYLING ===== */
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--text-dark);
            font-size: 0.95rem;
        }
        .required {
            color: var(--danger);
            margin-left: 2px;
        }
        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid var(--border);
            border-radius: 8px;
            font-size: 1rem;
            color: var(--text-dark);
            background: var(--bg-white);
            transition: var(--transition);
            font-family: inherit;
        }
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.15);
        }
        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }

        /* ===== SCORE INPUT WITH GRADE PREVIEW ===== */
        .score-input {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .score-input input {
            flex: 1;
        }
        .grade-preview {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 50px;
            height: 46px;
            padding: 0 14px;
            background: var(--bg-light);
            border: 2px solid var(--border);
            border-radius: 8px;
            font-weight: 700;
            font-size: 1.1rem;
            color: var(--text-dark);
            transition: var(--transition);
        }
        .grade-preview.grade-a {
            background: #dcfce7;
            border-color: #86efac;
            color: var(--success);
        }
        .grade-preview.grade-b {
            background: #fef3c7;
            border-color: #fcd34d;
            color: var(--warning);
        }
        .grade-preview.grade-c {
            background: #dbeafe;
            border-color: #93c5fd;
            color: var(--info);
        }
        .grade-preview.grade-d {
            background: #fee2e2;
            border-color: #fca5a5;
            color: var(--danger);
        }
        .score-hint {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-top: 8px;
            font-size: 0.85rem;
            color: var(--text-light);
        }
        .score-hint i { color: var(--primary); }

        /* ===== ACTION BUTTONS ===== */
        .btn-save,
        .btn-cancel {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 28px;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 600;
            text-decoration: none;
            border: none;
            cursor: pointer;
            transition: var(--transition);
            margin-right: 10px;
        }
        .btn-save {
            background: linear-gradient(135deg, var(--success), var(--success-light));
            color: white;
        }
        .btn-save:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(22, 101, 52, 0.4);
        }
        .btn-save:active {
            transform: translateY(0);
        }
        .btn-cancel {
            background: var(--bg-light);
            color: var(--text-medium);
            border: 1px solid var(--border);
        }
        .btn-cancel:hover {
            background: #e2e8f0;
            color: var(--text-dark);
            transform: translateY(-2px);
        }

        /* ===== RESPONSIVE DESIGN ===== */
        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                align-items: flex-start;
                padding: 0 15px;
            }
            .container { padding: 15px; }
            .card-body { padding: 20px; }
            .score-input { flex-direction: column; align-items: stretch; }
            .grade-preview { width: 100%; height: 50px; }
            .btn-save, .btn-cancel {
                width: 100%;
                margin-right: 0;
                margin-bottom: 10px;
            }
        }

        @media (max-width: 480px) {
            .page-title { font-size: 1.4rem; }
            .card-header { font-size: 1.1rem; padding: 16px 20px; }
            .form-group input,
            .form-group select,
            .form-group textarea {
                font-size: 0.95rem;
                padding: 10px 14px;
            }
        }

        /* ===== SCROLLBAR ===== */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb {
            background: var(--border);
            border-radius: 3px;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: var(--text-light);
        }
    </style>
</head>
<body>

<?php include 'district_manager_header.php'; ?>


<div class="page-header">
        <h1 class="page-title"><i class="fas fa-edit"></i> Edit Assessment</h1>
        <a href="promote_students.php" class="btn-back"><i class="fas fa-arrow-left"></i> Back to List</a>
    </div>
<div class="container">
   
    <?php foreach ($message as $msg): ?>
        <div class="message <?= strpos($msg, '✅') !== false ? 'success' : 'error' ?>">
            <?= $msg ?>
        </div>
    <?php endforeach; ?>

    <div class="edit-card">
        <div class="card-header">
            <h2><i class="fas fa-user"></i> <?= htmlspecialchars($result['student_name']) ?></h2>
        </div>
        <div class="card-body">
            <!-- Student Summary -->
            <div class="student-summary">
                <p><strong>Username:</strong> <?= htmlspecialchars($result['username']) ?></p>
                <p><strong>Club:</strong> <?= htmlspecialchars($result['club']) ?> | <strong>Standard:</strong> <?= htmlspecialchars($result['standard']) ?></p>
                <p><strong>Talent:</strong> <span id="talentDisplay"><?= htmlspecialchars($result['talent_name']) ?></span></p>
            </div>

            <form method="POST" id="editForm">
                <input type="hidden" name="result_id" value="<?= $result['result_id'] ?>">
                
                <!-- Talent Name (Editable) -->
                <div class="form-group">
                    <label>Talent Name <span class="required">*</span></label>
                    <input type="text" name="talent_name" id="talentInput" 
                           value="<?= htmlspecialchars($result['talent_name']) ?>" required>
                </div>
                
                <!-- Total Score -->
                <div class="form-group">
                    <label>Total Score (0-100) <span class="required">*</span></label>
                    <div class="score-input">
                        <input type="number" name="total_score" id="scoreInput" 
                               min="0" max="100" value="<?= (int)$result['total_score'] ?>" required>
                        <span class="grade-preview" id="gradePreview"><?= htmlspecialchars($result['grade']) ?></span>
                    </div>
                    <div class="score-hint">
                        <i class="fas fa-info-circle"></i> Grade updates automatically based on score
                    </div>
                </div>
                
                <!-- Grade (Auto-calculated but editable if needed) -->
                <div class="form-group">
                    <label>Grade</label>
                    <select name="grade" id="gradeSelect">
                        <?php foreach ($grade_options as $g): ?>
                            <option value="<?= $g ?>" <?= $result['grade'] === $g ? 'selected' : '' ?>><?= $g ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <!-- Status -->
                <div class="form-group">
                    <label>Status <span class="required">*</span></label>
                    <select name="status" required>
                        <?php foreach ($status_options as $s): ?>
                            <option value="<?= $s ?>" <?= $result['status'] === $s ? 'selected' : '' ?>><?= $s ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <!-- Remarks -->
                <div class="form-group">
                    <label>Remarks / Notes</label>
                    <textarea name="remarks" placeholder="Add comments about this assessment..."><?= htmlspecialchars($result['remarks'] ?? '') ?></textarea>
                </div>
                
                <button type="submit" name="save_changes" class="btn-save">
                    <i class="fas fa-save"></i> Save Changes
                </button>
                <a href="promote_students.php" class="btn-cancel">Cancel</a>
            </form>
        </div>
    </div>
</div>

<script>
// 🔄 Auto-update grade preview when score changes
const scoreInput = document.getElementById('scoreInput');
const gradePreview = document.getElementById('gradePreview');
const gradeSelect = document.getElementById('gradeSelect');
const talentInput = document.getElementById('talentInput');
const talentDisplay = document.getElementById('talentDisplay');

// Update grade preview
function updateGradePreview(score) {
    let grade = 'F', className = 'grade-d';
    if (score >= 90) { grade = 'A+'; className = 'grade-a'; }
    else if (score >= 75) { grade = 'A'; className = 'grade-a'; }
    else if (score >= 60) { grade = 'B+'; className = 'grade-b'; }
    else if (score >= 50) { grade = 'B'; className = 'grade-b'; }
    else if (score >= 40) { grade = 'C'; className = 'grade-c'; }
    else if (score >= 30) { grade = 'D'; className = 'grade-d'; }
    else if (score >= 20) { grade = 'E'; className = 'grade-d'; }
    
    gradePreview.textContent = grade;
    gradePreview.className = `grade-preview ${className}`;
    
    // Optionally auto-select in dropdown (commented out to allow manual override)
    // gradeSelect.value = grade;
}

// Initialize on load
updateGradePreview(scoreInput.value);

// Live update on input
scoreInput.addEventListener('input', function() {
    const score = parseInt(this.value) || 0;
    if (score >= 0 && score <= 100) {
        updateGradePreview(score);
    }
});

// Sync talent input with display (for visual feedback)
talentInput.addEventListener('input', function() {
    talentDisplay.textContent = this.value || '—';
});

// ✅ Prevent form submit if score invalid
document.getElementById('editForm')?.addEventListener('submit', function(e) {
    const score = parseInt(scoreInput.value) || 0;
    if (score < 0 || score > 100) {
        e.preventDefault();
        alert('Score must be between 0 and 100.');
        scoreInput.focus();
    }
});
</script>

</body> 
</html>