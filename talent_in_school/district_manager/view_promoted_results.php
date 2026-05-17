<?php
session_start();
include "../component/connect.php";

// 🔐 FIX #1: Use standardized session check matching unified_login.php
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'district_manager') {
    header("Location: ../login/unified_login.php?role=district_manager");
    exit;
}

// 🔐 FIX #2: Verify required session data exists
if (!isset($_SESSION['user_id'], $_SESSION['region'], $_SESSION['district'])) {
    session_destroy();
    header("Location: ../login/unified_login.php?error=session_expired");
    exit;
}

$dm_region   = $_SESSION['region'];
$dm_district = $_SESSION['district'];

// 🔐 FIX #3: Validate and limit input length
$search      = substr(trim($_GET['search'] ?? ''), 0, 100);
$filter_club = substr(trim($_GET['club'] ?? ''), 0, 50);

// 🔐 FIX #4: Authorization - Only fetch promoted students from manager's district
$query = "SELECT r.result_id, s.student_name, s.username, s.club, r.talent_name, r.total_score, r.grade, r.uploaded_at
          FROM results r 
          JOIN students s ON r.student_id = s.id
          JOIN schools sch ON s.school_id = sch.id
          WHERE r.status = 'Promoted' 
          AND sch.region = ? 
          AND sch.district = ?";
$params = [$dm_region, $dm_district];

if ($search) { 
    $query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR r.talent_name LIKE ?)"; 
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}
if ($filter_club) { 
    $query .= " AND s.club = ?"; 
    $params[] = $filter_club; 
}
$query .= " ORDER BY r.uploaded_at DESC LIMIT 500"; // 🔐 FIX #5: Add LIMIT to prevent DoS

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$promoted = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 🔐 FIX #6: Club filter also scoped to district
$clubs_stmt = $pdo->prepare("SELECT DISTINCT s.club FROM students s 
                            JOIN schools sch ON s.school_id = sch.id 
                            WHERE sch.region = ? AND sch.district = ? 
                            ORDER BY s.club ASC");
$clubs_stmt->execute([$dm_region, $dm_district]);
$clubs = $clubs_stmt->fetchAll(PDO::FETCH_COLUMN);

// 🔐 FIX #7: Add security headers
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
    <title>Promoted Results - District Manager</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; background: #f4f6f9; margin: 0; padding-top: 65px; }
        .container { max-width: 1200px; margin: 0 auto; padding: 25px 20px; }
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px; }
        .page-title { font-size: 1.5rem; color: #2c3e50; font-weight: 600; display: flex; align-items: center; gap: 10px; margin: 0; }
        .filters-bar { background: white; padding: 15px 20px; border-radius: 12px; box-shadow: 0 3px 10px rgba(0,0,0,0.06); margin-bottom: 20px; display: flex; gap: 12px; flex-wrap: wrap; align-items: center; }
        .filters-bar input, .filters-bar select { padding: 10px 14px; border: 2px solid #e2e8f0; border-radius: 8px; font-size: 0.95rem; background: #f8fafc; }
        .filters-bar input:focus, .filters-bar select:focus { border-color: #3b82f6; outline: none; }
        .btn-apply { background: #3b82f6; color: white; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: 500; }
        .btn-apply:hover { background: #2563eb; }
        .table-container { background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.06); }
        table { width: 100%; border-collapse: collapse; }
        th { background: #10b981; color: white; padding: 14px 12px; text-align: left; font-weight: 600; font-size: 0.9rem; }
        td { padding: 12px; border-bottom: 1px solid #eee; font-size: 0.93rem; vertical-align: middle; }
        tr:hover { background: #f8fafc; }
        .grade-badge { display: inline-block; padding: 4px 10px; border-radius: 6px; font-weight: 600; font-size: 0.85rem; }
        .grade-a { background: #d1fae5; color: #065f46; } .grade-b { background: #dbeafe; color: #1e40af; }
        .grade-c { background: #fef3c7; color: #92400e; } .grade-d { background: #fee2e2; color: #991b1b; }
        .status-promoted { background: #d1fae5; color: #065f46; font-weight: 600; padding: 4px 10px; border-radius: 20px; font-size: 0.8rem; }
        .btn-export { background: #059669; color: white; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: 500; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
        .empty-state { text-align: center; padding: 40px 20px; color: #7f8c8d; }
        @media (max-width: 768px) {
            .filters-bar { flex-direction: column; } .filters-bar > * { width: 100%; }
            table { min-width: 700px; } .table-container { overflow-x: auto; }
        }
    </style>
</head>
<body>
<?php include 'district_manager_header.php'; ?>
<div class="container">
    <div class="page-header">
        <h1 class="page-title"><i class="fas fa-trophy"></i> Promoted Students</h1>
        <button class="btn-export" onclick="exportCSV()"><i class="fas fa-file-csv"></i> Export CSV</button>
    </div>
    
    <form method="GET" class="filters-bar">
        <input type="text" name="search" placeholder="Search student, username, or talent..." 
               value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" maxlength="100">
        <select name="club">
            <option value="">All Clubs</option>
            <?php foreach($clubs as $c): ?>
                <option value="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>" 
                        <?= $filter_club === $c ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-apply"><i class="fas fa-filter"></i> Apply</button>
        <?php if($search || $filter_club): ?>
            <a href="view_promoted_results.php" class="btn-export" style="background:#64748b">Reset</a>
        <?php endif; ?>
    </form>
    
    <div class="table-container" id="resultsTable">
        <table>
            <thead>
                <tr>
                    <th>Student</th><th>Username</th><th>Club</th><th>Talent</th>
                    <th>Score</th><th>Grade</th><th>Status</th><th>Date</th>
                </tr>
            </thead>
            <tbody>
            <?php if($promoted): foreach($promoted as $r):
                // 🔐 FIX #8: Safe grade class mapping with explicit default
                $first_char = strtolower(substr($r['grade'], 0, 1));
                $gc = match($first_char) {
                    'a' => 'grade-a',
                    'b' => 'grade-b', 
                    'c' => 'grade-c',
                    default => 'grade-d'
                };
            ?>
            <tr>
                <td><strong><?= htmlspecialchars($r['student_name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                <td style="font-family:monospace;color:#2563eb"><?= htmlspecialchars($r['username'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($r['club'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($r['talent_name'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><strong><?= (int)$r['total_score'] ?>%</strong></td>
                <td><span class="grade-badge <?= htmlspecialchars($gc, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($r['grade'], ENT_QUOTES, 'UTF-8') ?></span></td>
                <td><span class="status-promoted">Promoted</span></td>
                <td><?= htmlspecialchars(date('M d, Y', strtotime($r['uploaded_at'])), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <?php endforeach; else: ?>
            <tr><td colspan="8" class="empty-state"><i class="fas fa-check-circle fa-2x"></i><br><strong>No promoted students found in your district</strong></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function exportCSV(){
    // 🔐 FIX #9: CSV Formula Injection Prevention - prefix dangerous values with '
    function escapeCSV(value) {
        const trimmed = value.trim();
        // If starts with =, +, -, @, or tab, prefix with single quote to neutralize Excel formula execution
        if (/^[=+\-@\t]/.test(trimmed)) {
            return "'" + trimmed.replace(/"/g, '""');
        }
        return '"' + trimmed.replace(/"/g, '""') + '"';
    }
    
    let rows = document.querySelectorAll('#resultsTable table tr'), csv = [];
    rows.forEach(r => {
        let cells = [];
        r.querySelectorAll('th,td').forEach(c => cells.push(escapeCSV(c.textContent)));
        csv.push(cells.join(','));
    });
    
    let blob = new Blob(['\ufeff' + csv.join('\n')], {type: 'text/csv;charset=utf-8;'}), 
        a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'promoted_students_<?= date("Y-m-d") ?>.csv';
    a.click();
    URL.revokeObjectURL(a.href); // 🔐 FIX #10: Clean up object URL to prevent memory leak
}
</script>
</body>
</html>