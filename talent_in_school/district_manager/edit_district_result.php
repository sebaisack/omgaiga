<?php
session_start();
include "../component/connect.php";

// ✅ SECURITY: Standardized authentication check
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'district_manager') {
    header("Location: /talent_in_school/login/unified_login.php?role=district_manager");
    exit;
}

// 🔐 Session scope
$dm_region   = $_SESSION['region'] ?? '';
$dm_district = $_SESSION['district'] ?? '';

// ✅ Get result ID from URL
$result_id = $_GET['id'] ?? null;
if (!$result_id || !is_numeric($result_id)) {
    header("Location: district_results.php");
    exit;
}

$message = [];
$success = false;

// ✅ Fetch existing result with scope validation
$stmt = $pdo->prepare("
    SELECT dr.*, s.student_name, s.username, s.talent, s.club, sch.school_name, sch.school_id 
    FROM district_result dr 
    JOIN students s ON dr.student_id = s.id 
    JOIN schools sch ON s.school_id = sch.school_id 
    WHERE dr.id = ? AND sch.region = ? AND sch.district = ?
");
$stmt->execute([$result_id, $dm_region, $dm_district]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$result) {
    header("Location: district_results.php");
    exit;
}

/* ===============================
   🔄 HANDLE FORM SUBMISSION
   =============================== */
if (isset($_POST['submit'])) {
    $total_score = (int)$_POST['total_score'];
    $grade       = trim($_POST['grade']);
    $grade_point = (float)$_POST['grade_point'];
    $remarks     = trim($_POST['remarks']);
    $status      = $_POST['status'];
    
    // ✅ Validation
    if ($total_score < 0 || $total_score > 100) {
        $message[] = "Marks must be between 0 and 100.";
    } elseif (empty($grade) || empty($status)) {
        $message[] = "Grade and Status are required.";
    } else {
        try {
            $update = $pdo->prepare("
                UPDATE district_result 
                SET total_score = ?, grade = ?, grade_point = ?, remarks = ?, status = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $update->execute([
                $total_score, $grade, $grade_point, $remarks, $status, $result_id
            ]);
            
            $success = true;
            $message[] = "✅ Result updated successfully!";
            
            // Refresh data
            $stmt->execute([$result_id, $dm_region, $dm_district]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch(PDOException $e) {
            $message[] = "❌ Database Error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Result - <?= htmlspecialchars($result['student_name']) ?></title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        .container { max-width: 600px; margin: 40px auto; padding: 20px; }
        .form-card {
            background: white; padding: 30px; border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
        }
        .form-title {
            font-size: 1.4rem; color: #1e293b; margin-bottom: 20px;
            padding-bottom: 12px; border-bottom: 2px solid #e2e8f0;
            display: flex; align-items: center; gap: 10px;
        }
        .form-group { margin-bottom: 20px; }
        .form-group label {
            display: block; font-weight: 600; color: #334155;
            margin-bottom: 6px; font-size: 0.95rem;
        }
        .form-group label .required { color: #dc2626; }
        .form-control {
            width: 100%; padding: 12px 16px; border: 2px solid #e2e8f0;
            border-radius: 8px; font-size: 1rem; color: #334155;
            background: #f8fafc; transition: border-color 0.2s;
            box-sizing: border-box;
        }
        .form-control:focus {
            outline: none; border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59,130,246,0.15);
            background: white;
        }
        .form-control:disabled {
            background: #f1f5f9; color: #64748b; cursor: not-allowed;
        }
        .student-info {
            background: #f8fafc; padding: 15px; border-radius: 8px;
            margin-bottom: 20px; border-left: 4px solid #3b82f6;
        }
        .student-info p { margin: 4px 0; font-size: 0.95rem; color: #475569; }
        .student-info strong { color: #1e293b; }
        .message {
            padding: 14px 20px; border-radius: 8px; margin-bottom: 20px;
            font-weight: 500; border-left: 4px solid;
        }
        .message.success {
            background: #dcfce7; color: #166534; border-color: #22c55e;
        }
        .message.error {
            background: #fee2e2; color: #b91c1c; border-color: #ef4444;
        }
        .btn-group { display: flex; gap: 12px; margin-top: 25px; }
        .btn {
            padding: 12px 24px; border: none; border-radius: 8px;
            font-size: 1rem; font-weight: 600; cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
            display: inline-flex; align-items: center; gap: 8px;
        }
        .btn-primary {
            background: linear-gradient(135deg, #3b82f6, #1e40af);
            color: white;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(59,130,246,0.4);
        }
        .btn-secondary {
            background: #e2e8f0; color: #1e293b;
            text-decoration: none;
        }
        .btn-secondary:hover { background: #cbd5e1; }
        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
            background-repeat: no-repeat; background-position: right 12px center;
            background-size: 16px; padding-right: 36px;
        }
        @media (max-width: 768px) {
            .container { margin: 20px 15px; padding: 10px; }
            .form-card { padding: 20px; }
            .btn-group { flex-direction: column; }
            .btn { width: 100%; justify-content: center; }
        }
    </style>
</head>
<body>
<?php include 'district_manager_header.php'; ?>

<div class="container">
    <div class="form-card">
        <h1 class="form-title"><i class="fas fa-edit"></i> Edit Student Result</h1>
        
        <?php if(!empty($message)): ?>
            <?php foreach($message as $msg): ?>
                <div class="message <?= $success ? 'success' : 'error' ?>">
                    <?= $msg ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
        
        <div class="student-info">
            <p><strong>Student:</strong> <?= htmlspecialchars($result['student_name']) ?></p>
            <p><strong>Username:</strong> <?= htmlspecialchars($result['username']) ?></p>
            <p><strong>School:</strong> <?= htmlspecialchars($result['school_name']) ?></p>
            <p><strong>Talent:</strong> <?= htmlspecialchars($result['talent'] ?: '—') ?></p>
        </div>
        
        <form method="POST">
            <div class="form-group">
                <label>Total Marks <span class="required">*</span></label>
                <input type="number" name="total_score" class="form-control" 
                       min="0" max="100" required
                       value="<?= htmlspecialchars($result['total_score']) ?>">
            </div>
            
            <div class="form-group">
                <label>Grade <span class="required">*</span></label>
                <select name="grade" class="form-control" required>
                    <option value="">-- Select Grade --</option>
                    <?php foreach(['A','B','C','D','F'] as $g): ?>
                        <option value="<?= $g ?>" 
                            <?= $result['grade'] === $g ? 'selected' : '' ?>>
                            <?= $g ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Grade Point <span class="required">*</span></label>
                <input type="number" name="grade_point" class="form-control" 
                       step="0.01" min="0" max="5" required
                       value="<?= htmlspecialchars($result['grade_point']) ?>">
            </div>
            
            <div class="form-group">
                <label>Remarks</label>
                <input type="text" name="remarks" class="form-control" 
                       placeholder="Optional comments"
                       value="<?= htmlspecialchars($result['remarks']) ?>">
            </div>
            
            <div class="form-group">
                <label>Status <span class="required">*</span></label>
                <select name="status" class="form-control" required>
                    <option value="Pending" <?= $result['status'] === 'Pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="Not Pending" <?= $result['status'] === 'Not Pending' ? 'selected' : '' ?>>Not Pending</option>
                </select>
            </div>
            
            <div class="btn-group">
                <button type="submit" name="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save Changes
                </button>
                <a href="district_results.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Cancel
                </a>
            </div>
        </form>
    </div>
</div>

<script>
// Auto-calculate grade point suggestion based on marks (optional helper)
document.querySelector('input[name="total_score"]')?.addEventListener('input', function() {
    const score = parseInt(this.value) || 0;
    const gpInput = document.querySelector('input[name="grade_point"]');
    const gradeSelect = document.querySelector('select[name="grade"]');
    
    // Simple mapping (customize to your grading system)
    if (score >= 90) { gradeSelect.value = 'A'; gpInput.value = '5.00'; }
    else if (score >= 75) { gradeSelect.value = 'B'; gpInput.value = '4.00'; }
    else if (score >= 60) { gradeSelect.value = 'C'; gpInput.value = '3.00'; }
    else if (score >= 50) { gradeSelect.value = 'D'; gpInput.value = '2.00'; }
    else { gradeSelect.value = 'F'; gpInput.value = '0.00'; }
});
</script>
</body>
</html>