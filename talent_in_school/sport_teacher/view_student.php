<?php
session_start();
include "../component/connect.php";

// 🔐 Security: Validate session
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'sport_teacher') {
    header("Location: ../login/unified_login.php?role=sport_teacher");
    exit;
}

if (!isset($_SESSION['user_id'], $_SESSION['school_id'])) {
    session_destroy();
    header("Location: ../login/unified_login.php?error=session_expired");
    exit;
}

// Use session values directly
$teacher_id = $_SESSION['user_id'];
$school_id  = $_SESSION['school_id'];

// Generate CSRF token if not exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Security headers
header("X-Frame-Options: SAMEORIGIN");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src https://cdnjs.cloudflare.com;");

// ✅ AJAX: Reset Password Handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_reset_password'])) {
    header('Content-Type: application/json');
    $student_id = $_POST['student_id'] ?? '';
    $new_password = trim($_POST['new_password'] ?? '');
    
    if (!is_numeric($student_id)) { echo json_encode(['success' => false, 'msg' => 'Invalid ID']); exit; }
    if (empty($new_password)) { echo json_encode(['success' => false, 'msg' => 'Password cannot be empty']); exit; }
    if (strlen($new_password) < 6) { echo json_encode(['success' => false, 'msg' => 'Min 6 characters']); exit; }
    
    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE students SET password = ? WHERE id = ? AND school_id = ?");
    $stmt->execute([$hashed, $student_id, $school_id]);
    
    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => true, 'msg' => 'Password updated']);
    } else {
        echo json_encode(['success' => false, 'msg' => 'Failed to update']);
    }
    exit;
}

// Fetch students scoped to THIS school only
$students_stmt = $pdo->prepare("
    SELECT id, student_name, club, talent, age, standard, email, phone, username, school_id 
    FROM students 
    WHERE school_id = ? 
    ORDER BY id ASC
    LIMIT 500
");
$students_stmt->execute([$school_id]);
$students = $students_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <title>View Students - Sports Teacher Panel</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <meta http-equiv="Content-Security-Policy" content="default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src https://cdnjs.cloudflare.com;">
    
    <style>
        /* ===== PAGE TITLE ===== */
        .title { font-size: 2rem; color: #000; margin: 40px 0 25px; font-weight: 600; letter-spacing: 1px; position: relative; padding-bottom: 12px; transition: margin-left 0.3s ease; display: flex; align-items: center; gap: 12px; }
        .title::after { content: ''; position: absolute; bottom: 0; left: 0; width: 100%; height: 1px; background: #000; border-radius: 2px; }
        .title i { color: #3b82f6; font-size: 1.8rem; }

        /* ===== TOP CONTROLS ===== */
        .top-controls { display: flex; justify-content: space-between; align-items: center; gap: 20px; margin: 0 20px 20px; flex-wrap: wrap; transition: margin-left 0.3s ease; }
        .register-btn, .download-btn { display: inline-flex; align-items: center; gap: 8px; padding: 12px 24px; color: white; text-decoration: none; border-radius: 10px; font-size: 1rem; font-weight: 600; transition: background 0.2s, transform 0.1s; white-space: nowrap; order: 2; border: none; cursor: pointer; }
        .register-btn { background: #10b981; } .register-btn:hover { background: #059669; transform: translateY(-2px); }
        .download-btn { background: #3b82f6; } .download-btn:hover { background: #2563eb; transform: translateY(-2px); }
        .search-box { position: relative; flex: 1; min-width: 280px; max-width: 450px; order: 1; }
        .search-box input { width: 100%; padding: 12px 45px 12px 45px; border: 2px solid #e2e8f0; border-radius: 10px; font-size: 0.95rem; transition: border-color 0.2s, box-shadow 0.2s; background: white; }
        .search-box input:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15); }
        .search-box i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 1rem; pointer-events: none; }
        .search-box .clear-search { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none; border: none; color: #94a3b8; cursor: pointer; font-size: 1.1rem; padding: 4px; border-radius: 50%; transition: color 0.2s, background 0.2s; display: none; }
        .search-box .clear-search:hover { color: #ef4444; background: #fee2e2; }
        .search-box .clear-search.visible { display: block; }
        .search-info { font-size: 0.9rem; color: #64748b; margin-top: 8px; display: none; }
        .search-info.visible { display: block; }
        .search-info strong { color: #3b82f6; }

        /* ===== SCROLL HINT ===== */
        .scroll-hint { display: none; align-items: center; justify-content: center; gap: 8px; padding: 10px 15px; background: #f1f5f9; color: #64748b; font-size: 0.85rem; border-radius: 8px; margin: 0 20px 15px; animation: pulse 2s infinite; }
        .scroll-hint i { color: #3b82f6; font-size: 1rem; }
        @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.6; } }

        /* ===== TABLE WRAPPER ===== */
        .table-wrapper { overflow-x: auto; overflow-y: hidden; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); background: white; margin: 0 20px 40px; transition: margin-left 0.3s ease, box-shadow 0.2s; -webkit-overflow-scrolling: touch; position: relative; }
        .table-wrapper::after { content: ''; position: absolute; top: 0; right: 0; bottom: 0; width: 25px; background: linear-gradient(to right, rgba(255,255,255,0), rgba(248,250,252,0.9)); pointer-events: none; border-radius: 0 12px 12px 0; z-index: 5; }

        /* ===== STUDENT TABLE ===== */
        .student-table { width: 100%; border-collapse: collapse; font-size: 0.9rem; min-width: 1050px; }
        .student-table thead { background: #f8fafc; border-bottom: 2px solid #e2e8f0; position: sticky; top: 0; z-index: 10; }
        .student-table th { padding: 14px 16px; text-align: left; font-weight: 600; color: #334155; white-space: nowrap; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.5px; }
        .student-table td { padding: 14px 16px; border-bottom: 1px solid #f1f5f9; color: #475569; vertical-align: middle; }
        .student-table tbody tr { transition: background 0.2s; }
        .student-table tbody tr:hover { background: #f8fafc; }
        .student-table tbody tr:nth-child(even) { background: #fcfdfe; }
        .student-table tbody tr:nth-child(even):hover { background: #f1f5f9; }
        .student-table tbody tr.highlight { background: #fef3c7 !important; animation: highlight 1s ease; }
        @keyframes highlight { 0%, 100% { background: #fef3c7; } 50% { background: #fde68a; } }
        .student-table td:first-child { font-weight: 600; color: #1e293b; background: #f8fafc; }
        .student-table a[href^="mailto:"] { color: #3b82f6; text-decoration: none; transition: color 0.2s; }
        .student-table a[href^="mailto:"]:hover { color: #2563eb; text-decoration: underline; }

        /* ===== ACTION BUTTONS ===== */
        .actions-cell { text-align: center; white-space: nowrap; }
        .action-buttons { display: flex; align-items: center; justify-content: center; gap: 6px; }
        .action-btn { display: inline-flex; align-items: center; justify-content: center; width: 36px; height: 36px; border-radius: 8px; color: white; text-decoration: none; font-size: 0.9rem; transition: all 0.2s; border: none; cursor: pointer; }
        .action-btn.edit { background: #f59e0b; } .action-btn.edit:hover { background: #d97706; transform: translateY(-2px); }
        .action-btn.delete { background: #ef4444; } .action-btn.delete:hover { background: #dc2626; transform: translateY(-2px); }
        .action-btn.reset-pass { background: #8b5cf6; } .action-btn.reset-pass:hover { background: #7c3aed; transform: translateY(-2px); }
        .action-btn i { font-size: 0.85rem; }

        /* ===== EMPTY STATE ===== */
        .empty-state { text-align: center; padding: 50px 20px; color: #64748b; }
        .empty-state i { font-size: 3rem; color: #cbd5e1; margin-bottom: 15px; }
        .empty-state p { margin: 0 0 20px; font-size: 1.05rem; color: #334155; }
        .empty-state a { display: inline-flex; align-items: center; gap: 8px; padding: 10px 20px; background: #3b82f6; color: white; text-decoration: none; border-radius: 8px; font-weight: 500; transition: background 0.2s; }
        .empty-state a:hover { background: #2563eb; }
        .no-results { text-align: center; padding: 40px 20px; color: #64748b; display: none; }
        .no-results.visible { display: block; }
        .no-results i { font-size: 2.5rem; color: #cbd5e1; margin-bottom: 12px; }

        /* ===== MODAL BASE STYLES ===== */
        .modal-overlay { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.6); z-index: 10000; align-items: center; justify-content: center; }
        .modal-overlay.active { display: flex; animation: fadeIn 0.2s ease; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        .modal-box { background: white; border-radius: 16px; padding: 24px; max-width: 450px; width: 90%; box-shadow: 0 20px 60px rgba(0,0,0,0.3); position: relative; animation: slideUp 0.3s ease; }
        @keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
        .modal-header { display: flex; align-items: center; gap: 12px; margin-bottom: 16px; padding-bottom: 12px; border-bottom: 1px solid #e2e8f0; }
        .modal-header i { font-size: 1.3rem; width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; }
        .modal-header h3 { font-size: 1.15rem; font-weight: 700; color: #1e293b; margin: 0; }
        .modal-body { color: #334155; font-size: 0.95rem; line-height: 1.6; margin-bottom: 20px; }
        .modal-footer { display: flex; gap: 12px; justify-content: flex-end; }
        .modal-close { position: absolute; top: 12px; right: 12px; background: none; border: none; font-size: 1.3rem; color: #94a3b8; cursor: pointer; padding: 4px; border-radius: 6px; }
        .modal-close:hover { color: #ef4444; background: #fee2e2; }
        .btn-cancel { padding: 10px 20px; border-radius: 8px; border: none; background: #f1f5f9; color: #475569; font-weight: 600; cursor: pointer; }
        .btn-cancel:hover { background: #cbd5e1; }
        .btn-confirm { padding: 10px 20px; border-radius: 8px; border: none; background: #ef4444; color: white; font-weight: 600; cursor: pointer; transition: all 0.2s; }
        .btn-confirm:hover { background: #dc2626; transform: translateY(-2px); }
        .btn-confirm-pass { padding: 10px 20px; border-radius: 8px; border: none; background: linear-gradient(135deg, #8b5cf6, #7c3aed); color: white; font-weight: 600; cursor: pointer; }
        .btn-confirm-pass:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(139, 92, 246, 0.4); }
        .pass-input-wrapper { position: relative; margin-top: 15px; }
        .pass-input-wrapper input { width: 100%; padding: 12px 40px 12px 15px; border: 2px solid #e2e8f0; border-radius: 8px; font-size: 1rem; outline: none; }
        .pass-input-wrapper input:focus { border-color: #8b5cf6; box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.15); }
        .toggle-pass { position: absolute; right: 15px; top: 50%; transform: translateY(-50%); cursor: pointer; color: #94a3b8; transition: color 0.2s; }
        .toggle-pass:hover { color: #6366f1; }
        .pass-error { color: #ef4444; font-size: 0.85rem; margin-top: 8px; display: none; }
        .pass-success { text-align: center; padding: 20px; }
        .pass-success i { font-size: 3rem; color: #22c55e; margin-bottom: 15px; }
        .pass-success h3 { color: #1e293b; margin-bottom: 5px; }
        .pass-success p { color: #64748b; }

        /* ===== DELETE MODAL SPECIFIC ===== */
        #deleteModal .modal-header i { background: #fef2f2; }
        #deleteModal .modal-school-name { font-weight: 600; color: #1e293b; padding: 10px 14px; background: #f1f5f9; border-radius: 6px; margin: 8px 0; }

        /* ===== SIDEBAR ===== */
        .sidebar-overlay { display: none; position: fixed; top: 65px; left: 0; right: 0; bottom: 0; background: rgba(0, 0, 0, 0.4); z-index: 999; }
        body.sidebar-open .sidebar-overlay { display: block; }
        .sidebar { position: fixed; top: 80px; left: -280px; width: 280px; height: calc(100vh - 65px); background: white; box-shadow: 2px 0 10px rgba(0,0,0,0.1); z-index: 1000; transition: left 0.3s ease; overflow-y: auto; padding: 20px 0; }
        .sidebar.active { left: 0; }
        .nav-links { list-style: none; padding: 0; margin: 0; }
        .nav-links li { border-bottom: 1px solid #f1f5f9; }
        .nav-links a, .nav-logout-btn { display: flex; align-items: center; gap: 10px; padding: 12px 20px; color: #334155; text-decoration: none; font-size: 1rem; transition: background 0.2s, color 0.2s; }
        .nav-links a:hover, .nav-logout-btn:hover { background: #f1f5f9; color: #3b82f6; }
        .nav-links i { width: 20px; text-align: center; }

        /* ===== RESPONSIVE ===== */
        @media (min-width: 993px) { body.sidebar-open .title, body.sidebar-open .top-controls, body.sidebar-open .scroll-hint, body.sidebar-open .table-wrapper { margin-left: calc(280px + 2rem); } }
        @media (max-width: 992px) { .navbar h1 { display: none !important; } .title { margin: 30px 15px 20px; font-size: 1.5rem; } .title i { font-size: 1.4rem; } .top-controls { margin: 0 15px 15px; flex-direction: column; align-items: stretch; } .search-box { order: 1; min-width: 100%; max-width: 100%; } .register-btn, .download-btn { order: 2; width: 100%; justify-content: center; } .scroll-hint { display: flex; } .table-wrapper { margin: 0 15px 30px; border-radius: 10px; } .student-table { min-width: 1050px; } .student-table th, .student-table td { padding: 12px 10px; font-size: 0.85rem; } .action-btn { width: 32px; height: 32px; font-size: 0.8rem; } }
        @media (max-width: 576px) { .title { font-size: 1.3rem; margin: 25px 15px 15px; } .search-box input { padding: 10px 40px 10px 40px; font-size: 0.9rem; } .student-table { font-size: 0.8rem; } .student-table th, .student-table td { padding: 10px 8px; } .action-btn { width: 30px; height: 30px; } .empty-state, .no-results { padding: 40px 15px; } .empty-state i, .no-results i { font-size: 2.5rem; } .pass-input-wrapper input { padding: 10px 35px 10px 12px; } }

        /* ===== ACCESSIBILITY ===== */
        .register-btn:focus-visible, .download-btn:focus-visible, .action-btn:focus-visible, .student-table a:focus-visible, .search-box input:focus-visible, .btn-cancel:focus-visible, .btn-confirm:focus-visible, .btn-confirm-pass:focus-visible { outline: 2px solid #3b82f6; outline-offset: 2px; }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: 0.01ms !important; transition-duration: 0.01ms !important; } }
    </style>
</head>
<body>

<?php include 'sport_teacher_header.php'; ?>

<!-- Sidebar Overlay for Mobile -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<h1 class="title"><i class="fas fa-users"></i> Students List</h1>

<!-- Top Controls -->
<div class="top-controls">
    <div class="search-box">
        <i class="fas fa-search"></i>
        <input type="text" id="studentSearch" placeholder="Search by name, username, or ID..." autocomplete="off">
        <button type="button" class="clear-search" id="clearSearch" title="Clear search">
            <i class="fas fa-times"></i>
        </button>
    </div>
    <div style="display: flex; gap: 10px; order: 2;">
        <button type="button" class="download-btn" id="downloadBtn" title="Download students as CSV">
            <i class="fas fa-download"></i> Download
        </button>
        <a href="sport_teacher_student_registration.php" class="register-btn">
            <i class="fas fa-plus"></i> Register New Student
        </a>
    </div>
</div>

<div class="search-info" id="searchInfo">
    Showing <strong id="showingCount"><?php echo count($students); ?></strong> of <strong><?php echo count($students); ?></strong> students
</div>

<!-- Mobile scroll hint -->
<div class="scroll-hint">
    <i class="fas fa-arrows-left-right"></i>
    <span>Swipe table horizontally to see all details</span>
    <i class="fas fa-arrows-left-right"></i>
</div>

<!-- Table Container -->
<div class="table-wrapper">
    <table class="student-table" id="studentsTable">
        <thead>
            <tr>
                <th>Full Name</th>
                <th>Club</th>
                <th>Talent</th>
                <th>Age</th>
                <th>Standard</th>
                <th>Email</th>
                <th>Phone</th>
                <th>Username</th>
                <th>Reset Pass</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody id="studentsTableBody">
            <?php if(!empty($students)): ?>
                <?php foreach($students as $student): 
                    $id = (int)$student['id'];
                    $name = htmlspecialchars($student['student_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
                    $club = htmlspecialchars($student['club'] ?? 'Not Assigned', ENT_QUOTES, 'UTF-8');
                    $talent = htmlspecialchars($student['talent'] ?? 'No Talent', ENT_QUOTES, 'UTF-8');
                    $age = htmlspecialchars($student['age'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
                    $standard = htmlspecialchars($student['standard'] ?? $student['class'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
                    $email = htmlspecialchars($student['email'] ?? '', ENT_QUOTES, 'UTF-8');
                    $phone = htmlspecialchars($student['phone'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
                    $username = htmlspecialchars($student['username'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
                ?>
               <tr data-id="<?php echo $id; ?>" 
                    data-name="<?php echo strtolower($name); ?>" 
                    data-username="<?php echo strtolower($username); ?>">
                    <td><?php echo $name; ?></td>
                    <td><?php echo $club; ?></td>
                    <td><?php echo $talent; ?></td>
                    <td><?php echo $age; ?></td>
                    <td><?php echo $standard; ?></td>
                    <td>
                        <?php if(!empty($student['email'])): ?>
                            <a href="mailto:<?php echo $email; ?>"><?php echo $email; ?></a>
                        <?php else: ?>
                            N/A
                        <?php endif; ?>
                    </td>
                    <td><?php echo $phone; ?></td>
                    <td><?php echo $username; ?></td>
                    
                    <!-- Reset Password Button -->
                    <td class="actions-cell">
                        <button class="action-btn reset-pass" data-id="<?php echo $id; ?>" data-name="<?php echo $name; ?>" title="Reset Password">
                            <i class="fas fa-key"></i>
                        </button>
                    </td>
                    
                    <!-- Action Buttons: Edit + Delete -->
                    <td class="actions-cell">
                        <div class="action-buttons">
                            <a href="edit_student.php?id=<?php echo $id; ?>" class="action-btn edit" title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                            <!-- ✅ DELETE BUTTON: Uses custom modal instead of browser confirm() -->
                            <button type="button" 
                                    class="action-btn delete" 
                                    title="Delete"
                                    data-delete-url="delete_student.php?id=<?php echo $id; ?>&csrf=<?php echo urlencode($_SESSION['csrf_token'] ?? ''); ?>"
                                    data-student-name="<?php echo $name; ?>">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="10">
                        <div class="empty-state">
                            <i class="fas fa-users-slash"></i>
                            <p><strong>No students found</strong> in your school.</p>
                            <a href="sport_teacher_student_registration.php">
                                <i class="fas fa-plus-circle"></i> Register your first student
                            </a>
                        </div>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
    
    <!-- No Results Message -->
    <div class="no-results" id="noResults">
        <i class="fas fa-search"></i>
        <p><strong>No matching students found</strong></p>
        <p style="font-size: 0.9rem; margin-top: 8px;">Try searching with different keywords</p>
    </div>
</div>

<!-- 🔑 PASSWORD RESET MODAL -->
<div class="modal-overlay" id="passResetModal">
    <div class="modal-box">
        <button class="modal-close" id="passClose">&times;</button>
        <div class="modal-header">
            <i class="fas fa-key" style="color:#8b5cf6; background:#f3e8ff;"></i>
            <h3>Reset Password</h3>
        </div>
        <div class="modal-body" id="passModalBody">
            <p>Enter a new password for <strong id="passStudentName"></strong>:</p>
            <div class="pass-input-wrapper">
                <input type="password" id="newPasswordInput" placeholder="Type new password..." minlength="6">
                <i class="fas fa-eye toggle-pass" id="toggleNewPass" title="Show/Hide Password"></i>
            </div>
            <p class="pass-error" id="passError"></p>
            <p style="color: #64748b; font-size: 0.8rem; margin-top: 5px;">Minimum 6 characters.</p>
        </div>
        <div class="modal-footer" id="passModalFooter">
            <button class="btn-cancel" id="passCancel">Cancel</button>
            <button class="btn-confirm-pass" id="passConfirm">Set Password</button>
        </div>
    </div>
</div>

<!-- 🗑️ DELETE CONFIRMATION MODAL -->
<div class="modal-overlay" id="deleteModal" role="dialog" aria-modal="true" aria-hidden="true">
    <div class="modal-box">
        <button class="modal-close" id="deleteModalClose" aria-label="Close">&times;</button>
        
        <div class="modal-header">
            <i class="fas fa-exclamation-triangle"></i>
            <h3>Confirm Deletion</h3>
        </div>
        
        <div class="modal-body">
            <p>Are you sure you want to delete this student?</p>
            <div class="modal-school-name" id="deleteStudentName">Student Name</div>
            <p style="margin-top:12px; font-size:0.9rem; color:#64748b;">
                <strong>⚠️ Warning:</strong> This action cannot be undone. All student data will be permanently removed.
            </p>
        </div>
        
        <div class="modal-footer">
            <button type="button" class="btn-cancel" id="deleteModalCancel">Cancel</button>
            <button type="button" class="btn-confirm" id="deleteModalConfirm">Yes, Delete</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    
    // ===== Sidebar Toggle =====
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

    // ===== LIVE SEARCH =====
    const searchInput = document.getElementById('studentSearch');
    const clearButton = document.getElementById('clearSearch');
    const tableBody = document.getElementById('studentsTableBody');
    const noResults = document.getElementById('noResults');
    const searchInfo = document.getElementById('searchInfo');
    const showingCount = document.getElementById('showingCount');
    const allRows = tableBody ? Array.from(tableBody.querySelectorAll('tr')) : [];
    const totalStudents = allRows.length;

    function performSearch() {
        const searchTerm = searchInput.value.toLowerCase().trim();
        if (searchTerm.length > 0) { clearButton.classList.add('visible'); } else { clearButton.classList.remove('visible'); }

        if (searchTerm === '') {
            allRows.forEach(row => { row.style.display = ''; row.classList.remove('highlight'); });
            if (noResults) noResults.classList.remove('visible');
            if (searchInfo) { searchInfo.classList.add('visible'); showingCount.textContent = totalStudents; }
            return;
        }

        let visibleCount = 0;
        allRows.forEach(row => {
            const id = row.dataset.id || '';
            const name = row.dataset.name || '';
            const username = row.dataset.username || '';
            const matches = id.includes(searchTerm) || name.includes(searchTerm) || username.includes(searchTerm);
            if (matches) { row.style.display = ''; row.classList.add('highlight'); visibleCount++; }
            else { row.style.display = 'none'; row.classList.remove('highlight'); }
        });

        if (noResults) { if (visibleCount === 0) { noResults.classList.add('visible'); } else { noResults.classList.remove('visible'); } }
        if (searchInfo) { searchInfo.classList.add('visible'); showingCount.textContent = visibleCount; }
    }

    if (searchInput) {
        searchInput.addEventListener('input', performSearch);
        searchInput.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') { this.value = ''; clearButton.classList.remove('visible'); performSearch(); this.blur(); }
        });
    }

    if (clearButton) {
        clearButton.addEventListener('click', function() {
            if (searchInput) { searchInput.value = ''; clearButton.classList.remove('visible'); performSearch(); searchInput.focus(); }
        });
    }

    // ✅ DOWNLOAD CSV
    const downloadBtn = document.getElementById('downloadBtn');
    if (downloadBtn) {
        downloadBtn.addEventListener('click', function() {
            const visibleRows = Array.from(tableBody.querySelectorAll('tr')).filter(row => row.style.display !== 'none');
            if (visibleRows.length === 0) { alert('No students to download!'); return; }
            const headers = ['ID', 'Full Name', 'Club', 'Talent', 'Age', 'Standard', 'Email', 'Phone', 'Username', 'School ID'];
            let csvContent = headers.join(',') + '\n';
            visibleRows.forEach(row => {
                const cells = row.querySelectorAll('td');
                const rowData = [];
                for (let i = 0; i < 10 && i < cells.length; i++) {
                    let cellText = cells[i].textContent.trim();
                    cellText = cellText.replace(/"/g, '""');
                    if (cellText.includes(',') || cellText.includes('"') || cellText.includes('\n')) { cellText = '"' + cellText + '"'; }
                    rowData.push(cellText);
                }
                csvContent += rowData.join(',') + '\n';
            });
            const blob = new Blob(['\ufeff' + csvContent], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.setAttribute('href', url);
            link.setAttribute('download', 'students_export_' + new Date().toISOString().slice(0,10) + '.csv');
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            const originalText = downloadBtn.innerHTML;
            downloadBtn.innerHTML = '<i class="fas fa-check"></i> Downloaded!';
            setTimeout(() => { downloadBtn.innerHTML = originalText; }, 2000);
        });
    }

    // ✅ PASSWORD RESET MODAL
    const passModal = document.getElementById('passResetModal');
    const passBody = document.getElementById('passModalBody');
    const passFooter = document.getElementById('passModalFooter');
    let resetTargetId = null;

    document.querySelectorAll('.reset-pass').forEach(btn => {
        btn.addEventListener('click', () => {
            resetTargetId = btn.getAttribute('data-id');
            const studentName = btn.getAttribute('data-name');
            document.getElementById('passStudentName').textContent = studentName;
            passBody.innerHTML = `<p>Enter a new password for <strong id="passStudentName">${studentName}</strong>:</p><div class="pass-input-wrapper"><input type="password" id="newPasswordInput" placeholder="Type new password..." minlength="6"><i class="fas fa-eye toggle-pass" id="toggleNewPass" title="Show/Hide Password"></i></div><p class="pass-error" id="passError"></p><p style="color: #64748b; font-size: 0.8rem; margin-top: 5px;">Minimum 6 characters.</p>`;
            passFooter.style.display = 'flex';
            const confirmBtn = document.getElementById('passConfirm');
            confirmBtn.textContent = 'Set Password'; confirmBtn.disabled = false;
            document.getElementById('toggleNewPass')?.addEventListener('click', function() {
                const input = document.getElementById('newPasswordInput');
                const type = input.type === 'password' ? 'text' : 'password';
                input.type = type;
                this.classList.toggle('fa-eye'); this.classList.toggle('fa-eye-slash');
            });
            passModal.classList.add('active'); document.body.style.overflow = 'hidden';
            document.getElementById('newPasswordInput')?.focus();
        });
    });

    function closePassModal() { passModal.classList.remove('active'); document.body.style.overflow=''; resetTargetId=null; }
    document.getElementById('passClose')?.addEventListener('click', closePassModal);
    document.getElementById('passCancel')?.addEventListener('click', closePassModal);
    passModal?.addEventListener('click', e => { if(e.target===passModal) closePassModal(); });

    document.getElementById('passConfirm')?.addEventListener('click', async function() {
        const input = document.getElementById('newPasswordInput');
        const errorEl = document.getElementById('passError');
        const newPass = input.value.trim();
        if (!newPass) { errorEl.textContent = "Password cannot be empty."; errorEl.style.display = 'block'; return; }
        if (newPass.length < 6) { errorEl.textContent = "Password must be at least 6 characters."; errorEl.style.display = 'block'; return; }
        this.disabled = true; this.textContent = 'Updating...'; errorEl.style.display = 'none';
        const fd = new FormData(); fd.append('ajax_reset_password', '1'); fd.append('student_id', resetTargetId); fd.append('new_password', newPass);
        try {
            const res = await fetch('', {method:'POST', body:fd});
            const data = await res.json();
            if(data.success) {
                passBody.innerHTML = `<div class="pass-success"><i class="fas fa-check-circle"></i><h3>Success!</h3><p>Password has been updated successfully.</p></div>`;
                passFooter.style.display = 'none';
            } else {
                errorEl.textContent = data.msg || 'Failed to update password.'; errorEl.style.display = 'block';
                this.disabled = false; this.textContent = 'Set Password';
            }
        } catch(err) {
            errorEl.textContent = "Network error."; errorEl.style.display = 'block';
            this.disabled = false; this.textContent = 'Set Password';
        }
    });

    // ✅ DELETE CONFIRMATION MODAL LOGIC
    const deleteModal = document.getElementById('deleteModal');
    const deleteModalClose = document.getElementById('deleteModalClose');
    const deleteModalCancel = document.getElementById('deleteModalCancel');
    const deleteModalConfirm = document.getElementById('deleteModalConfirm');
    const deleteStudentNameEl = document.getElementById('deleteStudentName');
    let deleteTargetUrl = '';

    document.querySelectorAll('.action-btn.delete').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            deleteTargetUrl = this.getAttribute('data-delete-url');
            const studentName = this.getAttribute('data-student-name');
            deleteStudentNameEl.textContent = studentName;
            deleteModal.classList.add('active');
            deleteModal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        });
    });

    function closeDeleteModal() {
        deleteModal.classList.remove('active');
        deleteModal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        deleteTargetUrl = '';
    }

    deleteModalClose?.addEventListener('click', closeDeleteModal);
    deleteModalCancel?.addEventListener('click', closeDeleteModal);
    deleteModal?.addEventListener('click', function(e) {
        if (e.target === deleteModal) closeDeleteModal();
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && deleteModal?.classList.contains('active')) closeDeleteModal();
    });
    deleteModalConfirm?.addEventListener('click', function() {
        if (deleteTargetUrl) window.location.href = deleteTargetUrl;
        closeDeleteModal();
    });

    // ===== Horizontal Scroll Enhancement =====
    const tableWrapper = document.querySelector('.table-wrapper');
    if (tableWrapper) {
        let touchStartX = 0; let touchEndX = 0;
        tableWrapper.addEventListener('touchstart', function(e) { touchStartX = e.changedTouches[0].screenX; }, { passive: true });
        tableWrapper.addEventListener('touchend', function(e) { touchEndX = e.changedTouches[0].screenX; handleSwipe(); }, { passive: true });
        function handleSwipe() {
            const threshold = 40; const diff = touchStartX - touchEndX;
            if (Math.abs(diff) > threshold) {
                const scrollAmount = diff > 0 ? 200 : -200;
                tableWrapper.scrollBy({ left: scrollAmount, behavior: 'smooth' });
            }
        }
        tableWrapper.addEventListener('scroll', function() {
            if (this.scrollLeft > 0) { this.style.boxShadow = '0 6px 25px rgba(0,0,0,0.12)'; }
            else { this.style.boxShadow = '0 4px 20px rgba(0,0,0,0.08)'; }
        });
    }
    
    // ===== Button Touch Feedback =====
    document.querySelectorAll('.action-btn, .register-btn, .download-btn').forEach(btn => {
        btn.addEventListener('touchstart', function() { this.style.opacity = '0.85'; });
        btn.addEventListener('touchend', function() { this.style.opacity = '1'; });
    });
});
</script>

</body>
</html>