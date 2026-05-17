<?php
session_start();
include "../component/connect.php";

// 🔐 Role Check
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'super_admin') {
    header("Location: ../login/unified_login.php?role=super_admin");
    exit;
}

/* ----------------- AJAX: SEARCH ----------------- */
if (isset($_GET['ajax_search'])) {
    header('Content-Type: application/json');
    $search = trim($_GET['ajax_search'] ?? '');
    
    if (empty($search)) {
        // ✅ FIXED: Removed region & district from SELECT
        $stmt = $pdo->prepare("SELECT id, teacher_id, full_name, email, phone, profile_image, school_name, created_at 
                              FROM head_teachers ORDER BY full_name ASC");
        $stmt->execute();
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        exit;
    }
    
    // ✅ FIXED: Removed region & district from SELECT & WHERE
    $stmt = $pdo->prepare("SELECT id, teacher_id, full_name, email, phone, profile_image, school_name, created_at 
                          FROM head_teachers 
                          WHERE full_name LIKE ? OR email LIKE ? OR phone LIKE ? OR teacher_id LIKE ? OR school_name LIKE ?
                          ORDER BY full_name ASC");
    $term = "%$search%";
    $stmt->execute([$term, $term, $term, $term, $term]);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

/* ----------------- AJAX: UPLOAD IMAGE ----------------- */
if(isset($_POST['ajax_upload_image'])){
    header('Content-Type: application/json');
    $teacher_id = $_POST['teacher_id'] ?? '';
    
    if(isset($_FILES['upload_image']) && $_FILES['upload_image']['error'] === 0){
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $fileext = strtolower(pathinfo($_FILES['upload_image']['name'], PATHINFO_EXTENSION));
        
        if(in_array($fileext, $allowed)){
            $new_filename = 'ht_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $fileext;
            $upload_dir = __DIR__ . "/../upload_img/";
            $upload_path = $upload_dir . $new_filename;
            
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            
            if(move_uploaded_file($_FILES['upload_image']['tmp_name'], $upload_path)){
                $pdo->prepare("UPDATE head_teachers SET profile_image = ? WHERE id = ?")->execute([$new_filename, $teacher_id]);
                echo json_encode(['success' => true, 'image' => $new_filename]);
                exit;
            }
        }
    }
    echo json_encode(['success' => false, 'message' => 'Upload failed']);
    exit;
}

/* ----------------- AJAX: RESET PASSWORD ----------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_reset_password'])) {
    header('Content-Type: application/json');
    $teacher_id = $_POST['teacher_id'] ?? '';
    $new_password = trim($_POST['new_password'] ?? '');
    
    if (!is_numeric($teacher_id)) { echo json_encode(['success' => false, 'msg' => 'Invalid ID']); exit; }
    if (empty($new_password)) { echo json_encode(['success' => false, 'msg' => 'Password cannot be empty']); exit; }
    if (strlen($new_password) < 6) { echo json_encode(['success' => false, 'msg' => 'Min 6 characters']); exit; }
    
    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE head_teachers SET password = ? WHERE id = ?");
    $stmt->execute([$hashed, $teacher_id]);
    
    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => true, 'msg' => 'Password updated']);
    } else {
        echo json_encode(['success' => false, 'msg' => 'Failed to update']);
    }
    exit;
}

/* ----------------- DELETE HEAD TEACHER ----------------- */
if(isset($_GET['delete'])){
    $id = (int)$_GET['delete'];
    $pdo->prepare("DELETE FROM head_teachers WHERE id = ?")->execute([$id]);
    header("Location: super_admin_head_teacher_view.php?msg=deleted");
    exit;
}

/* ----------------- FETCH ALL HEAD TEACHERS ----------------- */
$teachers = [];
$search = trim($_GET['search'] ?? '');

// ✅ FIXED: Removed region & district from query
$query = "SELECT id, teacher_id, full_name, email, phone, profile_image, school_name, created_at 
          FROM head_teachers";
$params = [];

if (!empty($search)) {
    $query .= " WHERE full_name LIKE ? OR email LIKE ? OR phone LIKE ? OR teacher_id LIKE ? OR school_name LIKE ?";
    $params = ["%$search%", "%$search%", "%$search%", "%$search%", "%$search%"];
}

$query .= " ORDER BY full_name ASC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_count = $pdo->query("SELECT COUNT(*) FROM head_teachers")->fetchColumn();
$success_msg = isset($_GET['msg']) && $_GET['msg'] === 'deleted' ? "Head Teacher deleted successfully." : '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Head Teachers</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    <style>
/* ===== PAGE TITLE ===== */
.registered-title { font-size: 2rem; color: #000; margin: 40px 0 20px; font-weight: 600; letter-spacing: 1px; position: relative; padding-bottom: 12px; display: flex; align-items: center; gap: 12px; transition: margin-left 0.3s ease; }
.registered-title::after { content: ''; position: absolute; bottom: 0; left: 0; width: 100%; height: 1px; background: #000; border-radius: 2px; }
.registered-title i { color: #3b82f6; }

/* ===== TABLE HEADER & SEARCH ===== */
.table-header-wrapper { max-width: 1200px; margin: 0 auto; display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; transition: margin-left 0.3s ease; flex-wrap: wrap; gap: 15px; }
.search-container { display: flex; align-items: center; gap: 8px; }
.search-input { padding: 10px 16px 10px 36px; border: 2px solid #e2e8f0; border-radius: 8px; font-size: 0.95rem; width: 280px; outline: none; transition: border-color 0.2s; background: white url("image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2'%3E%3Ccircle cx='11' cy='11' r='8'/%3E%3Cpath d='m21 21-4.3-4.3'/%3E%3C/svg%3E") no-repeat 12px center; }
.search-input:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1); }
.search-clear-btn { background: #ef4444; color: white; border: none; width: 32px; height: 32px; border-radius: 6px; cursor: pointer; display: none; align-items: center; justify-content: center; }
.search-clear-btn.visible { display: flex; }

/* ===== TABLE ===== */
.table-container { max-width: 1200px; margin: 0 auto 40px; background: white; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); overflow-x: auto; -webkit-overflow-scrolling: touch; transition: margin-left 0.3s ease; }
table { width: 100%; border-collapse: collapse; font-size: 0.9rem; min-width: 1100px; }
thead { background: linear-gradient(135deg, #3b82f6, #1e40af); color: white; position: sticky; top: 0; z-index: 5; }
thead th { padding: 14px 12px; text-align: left; font-weight: 600; font-size: 0.85rem; text-transform: uppercase; white-space: nowrap; }
tbody tr { border-bottom: 1px solid #e2e8f0; transition: background 0.2s; }
tbody tr:hover { background: #f8fafc; }
tbody tr:nth-child(even) { background: #fafafa; }
tbody tr.hidden { display: none; }
tbody td { padding: 12px; color: #334155; vertical-align: middle; white-space: nowrap; }
.col-id { width: 100px; } .col-name { min-width: 180px; } .col-email { min-width: 200px; word-break: break-all; }
.col-phone { width: 130px; } .col-school { min-width: 220px; } .col-photo { width: 70px; text-align: center; }
.col-pass { width: 70px; text-align: center; } .col-actions { width: 140px; text-align: center; }

/* ===== ACTION BUTTONS & IMAGES ===== */
.profile-thumb { width: 45px; height: 45px; border-radius: 50%; object-fit: cover; border: 2px solid #e2e8f0; cursor: pointer; transition: transform 0.2s; }
.profile-thumb:hover { transform: scale(1.1); border-color: #6366f1; }
.add-photo-btn { width: 45px; height: 45px; border-radius: 50%; background: linear-gradient(135deg, #22c55e, #16a34a); color: white; border: 2px solid #e2e8f0; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: transform 0.2s; font-size: 1.2rem; }
.add-photo-btn:hover { transform: scale(1.1); }
.btn-edit, .btn-delete, .btn-pass { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 6px; margin: 2px; transition: all 0.2s; border: none; cursor: pointer; text-decoration: none; }
.btn-edit { background: #3b82f6; color: white; } .btn-edit:hover { background: #2563eb; transform: translateY(-2px); }
.btn-delete { background: #ef4444; color: white; } .btn-delete:hover { background: #dc2626; transform: translateY(-2px); }
.btn-pass { background: #8b5cf6; color: white; } .btn-pass:hover { background: #7c3aed; transform: translateY(-2px); }

/* ===== MODALS ===== */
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
.btn-confirm-pass { padding: 10px 20px; border-radius: 8px; border: none; background: linear-gradient(135deg, #8b5cf6, #7c3aed); color: white; font-weight: 600; cursor: pointer; }
.btn-confirm-pass:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(139, 92, 246, 0.4); }
.btn-confirm-delete { padding: 10px 20px; border-radius: 8px; border: none; background: linear-gradient(135deg, #ef4444, #dc2626); color: white; font-weight: 600; cursor: pointer; }
.btn-confirm-delete:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4); }

/* ===== PASSWORD RESET MODAL ===== */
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

/* ===== UPLOAD MODAL ===== */
.upload-modal-content { background: white; border-radius: 16px; padding: 25px; max-width: 450px; width: 90%; }
.upload-drop-zone { border: 2px dashed #cbd5e1; border-radius: 12px; padding: 30px; text-align: center; background: #f8fafc; margin-bottom: 20px; cursor: pointer; }
.upload-drop-zone:hover { border-color: #6366f1; background: #f0f4ff; }
.upload-file-input { display: none; }
.upload-preview { display: none; margin: 15px 0; text-align: center; }
.upload-preview img { max-width: 150px; border-radius: 8px; border: 2px solid #e2e8f0; }
.upload-actions { display: flex; gap: 10px; justify-content: flex-end; }
.upload-submit { padding: 10px 24px; border: none; border-radius: 8px; background: linear-gradient(135deg, #22c55e, #16a34a); color: white; font-weight: 500; cursor: pointer; }
.upload-cancel-btn { padding: 10px 24px; border: none; border-radius: 8px; background: #f1f5f9; color: #334155; font-weight: 500; cursor: pointer; }
.upload-status { margin-top: 15px; padding: 10px; border-radius: 6px; font-size: 0.9rem; display: none; }
.upload-status.success { background: #dcfce7; color: #166534; }
.upload-status.error { background: #fee2e2; color: #b91c1c; }

/* ===== ZOOM MODAL ===== */
.zoom-modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.85); z-index: 10001; align-items: center; justify-content: center; }
.zoom-modal.active { display: flex; }
.zoom-modal-content { position: relative; max-width: 90vw; max-height: 90vh; background: white; border-radius: 12px; padding: 20px; }
.zoom-modal-img { max-width: 100%; max-height: 70vh; border-radius: 8px; cursor: zoom-in; transition: transform 0.3s; }
.zoom-modal-img.zoomed { cursor: zoom-out; transform: scale(1.5); }
.zoom-close { position: absolute; top: -40px; right: 0; background: white; border: none; width: 36px; height: 36px; border-radius: 50%; cursor: pointer; }
.zoom-controls { display: flex; gap: 10px; margin-top: 15px; justify-content: center; }
.zoom-btn { padding: 8px 16px; background: #6366f1; color: white; border: none; border-radius: 6px; cursor: pointer; }

/* ===== RESPONSIVE ===== */
.no-teachers { max-width: 500px; margin: 60px auto; text-align: center; padding: 40px 20px; background: white; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); color: #64748b; }
.back-btn { display: inline-flex; align-items: center; gap: 8px; margin: 0 auto 40px; padding: 12px 24px; background: #6c757d; color: white; text-decoration: none; border-radius: 8px; font-weight: 500; transition: all 0.2s; }
.back-btn:hover { background: #5a6268; transform: translateY(-2px); }
.sidebar-overlay { display: none; position: fixed; top: 65px; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.4); z-index: 999; }
body.sidebar-open .sidebar-overlay { display: block; }
.sidebar { position: fixed; top: 80px; left: -280px; width: 280px; height: calc(100vh - 65px); background: white; box-shadow: 2px 0 10px rgba(0,0,0,0.1); z-index: 1000; transition: left 0.3s ease; overflow-y: auto; padding: 20px 0; }
.sidebar.active { left: 0; }
@media (min-width: 993px) { body.sidebar-open .registered-title, body.sidebar-open .table-header-wrapper, body.sidebar-open .table-container, body.sidebar-open .no-teachers, body.sidebar-open .back-btn { margin-left: calc(280px + 2rem); } }
@media (max-width: 992px) { .navbar h1 { display: none !important; } .registered-title, .table-header-wrapper, .table-container, .no-teachers, .back-btn { margin-left: 0 !important; } .table-header-wrapper { flex-direction: column; align-items: stretch; margin: 0 15px 15px; } .search-container { justify-content: center; } .search-input { width: 100%; max-width: 300px; } .table-container { margin: 0 15px 30px !important; } table { min-width: 1100px; } thead th, tbody td { padding: 10px 8px; } .registered-title { font-size: 1.4rem; margin: 30px 15px 15px; } .profile-thumb, .add-photo-btn, .btn-edit, .btn-delete, .btn-pass { width: 38px; height: 38px; } }
@media (max-width: 480px) { .registered-title { font-size: 1.2rem; } thead th, tbody td { padding: 8px 6px; font-size: 0.8rem; } .btn-edit, .btn-delete, .btn-pass { width: 32px; height: 32px; } .profile-thumb, .add-photo-btn { width: 32px; height: 32px; } .pass-input-wrapper input { padding: 10px 35px 10px 12px; } }

/* ===== ACCESSIBILITY ===== */
.search-input:focus-visible, .btn-edit:focus-visible, .btn-delete:focus-visible, .btn-pass:focus-visible, .modal-close:focus-visible, .btn-cancel:focus-visible, .btn-confirm-pass:focus-visible { outline: 2px solid #3b82f6; outline-offset: 2px; }
@media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: 0.01ms !important; transition-duration: 0.01ms !important; } }
@media print { .navbar, .sidebar, .menu-toggle, .btn-edit, .btn-delete, .btn-pass, .search-container, .back-btn { display: none !important; } .table-container { margin: 0 !important; box-shadow: none; max-width: 100%; overflow: visible; } table { font-size: 0.75rem; min-width: auto; } thead { background: #333 !important; color: white !important; position: static; } tbody tr:nth-child(even) { background: none; } .modal-overlay { display: none !important; } }
    </style>
</head>
<body>

<?php include 'super_admin_header.php'; ?>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<?php if($success_msg): ?>
    <div style="max-width: 1200px; margin: 10px auto; padding: 12px 20px; background: #dcfce7; color: #166534; border-radius: 8px; border-left: 4px solid #22c55e;">
        <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_msg) ?>
    </div>
<?php endif; ?>

<h1 class="registered-title">Head Teachers</h1>

<?php if(!empty($teachers)): ?>
<div class="table-header-wrapper">
    <div class="search-container">
        <input type="text" class="search-input" id="searchInput" placeholder="Search by name, email, phone...">
        <button class="search-clear-btn" id="searchClearBtn"><i class="fas fa-times"></i></button>
    </div>
</div>

<div class="table-container">
    <table>
        <thead>
            <tr>
                <th class="col-id">ID</th>
                <th class="col-name">Full Name</th>
                <th class="col-email">Email</th>
                <th class="col-phone">Phone</th>
                <th class="col-school">School</th>
                <th class="col-photo">Photo</th>
                <th class="col-pass">Reset Pass</th>
                <th class="col-actions">Actions</th>
            </tr>
        </thead>
        <tbody id="teachersTableBody">
            <?php foreach($teachers as $t): 
                $initials = empty($t['profile_image']) ? strtoupper(substr(trim($t['full_name']), 0, 1) . (str_contains($t['full_name'], ' ') ? trim(explode(' ', $t['full_name'])[1][0] ?? '') : '')) : '';
            ?>
            <tr data-teacher-name="<?= strtolower(htmlspecialchars($t['full_name'])) ?>" data-teacher-id="<?= strtolower(htmlspecialchars($t['teacher_id'])) ?>">
                <td class="col-id"><strong><?= htmlspecialchars($t['teacher_id']) ?></strong></td>
                <td class="col-name"><?= htmlspecialchars($t['full_name']) ?></td>
                <td class="col-email"><a href="mailto:<?= htmlspecialchars($t['email']) ?>"><?= htmlspecialchars($t['email']) ?></a></td>
                <td class="col-phone"><?= htmlspecialchars($t['phone']) ?></td>
                <td class="col-school"><?= htmlspecialchars($t['school_name']) ?></td>
                
                <!-- ✅ Photo Cell -->
                <td class="col-photo" style="text-align: center;">
                    <?php if(!empty($t['profile_image']) && file_exists("../upload_img/" . $t['profile_image'])): ?>
                        <img src="../upload_img/<?= htmlspecialchars($t['profile_image']); ?>" alt="Photo" class="profile-thumb" data-zoom-src="../upload_img/<?= htmlspecialchars($t['profile_image']); ?>" title="Click to zoom">
                    <?php else: ?>
                        <div class="add-photo-btn" data-id="<?= (int)$t['id'] ?>" data-name="<?= htmlspecialchars($t['full_name']) ?>" title="Add photo"><i class="fas fa-plus"></i></div>
                    <?php endif; ?>
                </td>
                
                <!-- ✅ Reset Password Cell -->
                <td class="col-pass" style="text-align: center;">
                    <button class="btn-pass reset-pass-trigger" data-id="<?= (int)$t['id'] ?>" data-name="<?= htmlspecialchars($t['full_name']) ?>" title="Reset Password">
                        <i class="fas fa-key"></i>
                    </button>
                </td>
                
                <td class="col-actions" style="text-align: center; white-space: nowrap;">
                    <a href="head_teacher_edit.php?id=<?= (int)$t['id'] ?>" class="btn-edit" title="Edit Details"><i class="fas fa-pen"></i></a>
                    <button class="btn-delete delete-trigger" data-id="<?= (int)$t['id'] ?>" data-name="<?= htmlspecialchars($t['full_name']) ?>" title="Delete"><i class="fas fa-trash-alt"></i></button>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
<div class="no-teachers">
    <i class="fas fa-chalkboard-teacher"></i>
    <p>No Head Teachers registered yet.</p>
    <p style="font-size: 14px; margin-top: 10px;">Use the registration form to add your first head teacher.</p>
</div>
<?php endif; ?>

<div style="text-align: center;">
    <a href="head_teacher_register.php" class="back-btn"><i class="fas fa-arrow-left"></i> Back to Register</a>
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
            <p>Enter a new password for <strong id="passTeacherName"></strong>:</p>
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

<!-- 🔔 DELETE MODAL -->
<div class="modal-overlay" id="deleteModal">
    <div class="modal-box">
        <button class="modal-close" id="deleteClose">&times;</button>
        <div class="modal-header"><i class="fas fa-exclamation-triangle" style="color:#ef4444; background:#fee2e2;"></i><h3>Confirm Deletion</h3></div>
        <div class="modal-body">Are you sure you want to delete <strong id="deleteTeacherName"></strong>?<br><span style="color:#64748b; font-size:0.85rem;">This action cannot be undone.</span></div>
        <div class="modal-footer"><button class="btn-cancel" id="deleteCancel">Cancel</button><button class="btn-confirm-delete" id="deleteConfirm">Yes, Delete</button></div>
    </div>
</div>

<!-- 📤 UPLOAD MODAL -->
<div class="modal-overlay" id="uploadModal">
    <div class="modal-box" style="max-width:450px;">
        <button class="modal-close" id="uploadClose">&times;</button>
        <div class="modal-header"><h3>Add Profile Photo</h3></div>
        <div class="modal-body">
            <p id="uploadTeacherName" style="color:#64748b; font-size:0.9rem; margin:0 0 15px;"></p>
            <div class="upload-drop-zone" id="dropZone"><i class="fas fa-cloud-upload-alt" style="font-size:2rem; color:#94a3b8;"></i><p style="margin:5px 0;"><strong>Click or drag image here</strong></p><small style="color:#94a3b8;">JPG, PNG, GIF • Max 5MB</small><input type="file" class="upload-file-input" id="fileInput" accept="image/jpeg, image/jpg, image/png, image/gif"></div>
            <div class="upload-preview" id="previewContainer"><img id="previewImg" src="" alt="Preview"></div>
            <div class="upload-actions"><button class="upload-cancel-btn" id="uploadCancel">Cancel</button><button class="upload-submit" id="uploadSubmit" disabled>Upload</button></div>
            <div class="upload-status" id="uploadStatus"></div>
        </div>
    </div>
</div>

<!-- 🔍 ZOOM MODAL -->
<div class="zoom-modal" id="zoomModal">
    <div class="zoom-modal-content">
        <button class="zoom-close" id="zoomClose">&times;</button>
        <img src="" class="zoom-modal-img" id="zoomImg">
        <div class="zoom-controls">
            <button class="zoom-btn" id="zoomIn">🔍 +</button>
            <button class="zoom-btn" id="zoomReset">↺ Reset</button>
            <button class="zoom-btn" id="zoomOut">🔍 -</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // ===== Sidebar Toggle =====
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebarOverlay');
    function toggleSidebar() { sidebar.classList.toggle('active'); document.body.classList.toggle('sidebar-open'); if(menuToggle) menuToggle.setAttribute('aria-expanded', sidebar.classList.contains('active')); }
    if(menuToggle) menuToggle.addEventListener('click', e => { e.stopPropagation(); toggleSidebar(); });
    document.addEventListener('keydown', e => { if(e.key==='Escape' && sidebar.classList.contains('active')) { sidebar.classList.remove('active'); document.body.classList.remove('sidebar-open'); }});
    if(sidebarOverlay) sidebarOverlay.addEventListener('click', () => { if(window.innerWidth<=992 && sidebar.classList.contains('active')) { sidebar.classList.remove('active'); document.body.classList.remove('sidebar-open'); }});
    document.addEventListener('click', e => { if(window.innerWidth<=992 && sidebar.classList.contains('active') && !sidebar.contains(e.target) && !menuToggle?.contains(e.target)) { sidebar.classList.remove('active'); document.body.classList.remove('sidebar-open'); }});
    sidebar?.addEventListener('click', e => e.stopPropagation());

    // ===== Search =====
    const searchInput = document.getElementById('searchInput');
    const searchClearBtn = document.getElementById('searchClearBtn');
    const rows = Array.from(document.getElementById('teachersTableBody')?.querySelectorAll('tr') || []);
    function filterTable(term) {
        let vis = 0;
        rows.forEach(r => {
            const match = r.getAttribute('data-teacher-name')?.includes(term) || r.getAttribute('data-teacher-id')?.includes(term);
            r.classList.toggle('hidden', !match); vis += match?1:0;
        });
    }
    searchInput?.addEventListener('input', e => { filterTable(e.target.value.toLowerCase()); searchClearBtn?.classList.toggle('visible', e.target.value.length>0); });
    searchClearBtn?.addEventListener('click', () => { searchInput.value=''; searchClearBtn.classList.remove('visible'); filterTable(''); searchInput.focus(); });

    // ===== PASSWORD RESET MODAL =====
    const passModal = document.getElementById('passResetModal');
    const passBody = document.getElementById('passModalBody');
    const passFooter = document.getElementById('passModalFooter');
    let resetTargetId = null;

    document.querySelectorAll('.reset-pass-trigger').forEach(btn => {
        btn.addEventListener('click', () => {
            resetTargetId = btn.getAttribute('data-id');
            const teacherName = btn.getAttribute('data-name');
            document.getElementById('passTeacherName').textContent = teacherName;
            passBody.innerHTML = `<p>Enter a new password for <strong id="passTeacherName">${teacherName}</strong>:</p><div class="pass-input-wrapper"><input type="password" id="newPasswordInput" placeholder="Type new password..." minlength="6"><i class="fas fa-eye toggle-pass" id="toggleNewPass" title="Show/Hide Password"></i></div><p class="pass-error" id="passError"></p><p style="color: #64748b; font-size: 0.8rem; margin-top: 5px;">Minimum 6 characters.</p>`;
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
        const fd = new FormData(); fd.append('ajax_reset_password', '1'); fd.append('teacher_id', resetTargetId); fd.append('new_password', newPass);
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

    // ===== DELETE MODAL =====
    const deleteModal = document.getElementById('deleteModal');
    let deleteTargetId = null;
    document.querySelectorAll('.delete-trigger').forEach(btn => {
        btn.addEventListener('click', () => {
            deleteTargetId = btn.getAttribute('data-id');
            document.getElementById('deleteTeacherName').textContent = btn.getAttribute('data-name');
            deleteModal.classList.add('active'); document.body.style.overflow='hidden';
        });
    });
    function closeDeleteModal() { deleteModal.classList.remove('active'); document.body.style.overflow=''; deleteTargetId=null; }
    document.getElementById('deleteClose')?.addEventListener('click', closeDeleteModal);
    document.getElementById('deleteCancel')?.addEventListener('click', closeDeleteModal);
    deleteModal?.addEventListener('click', e => { if(e.target===deleteModal) closeDeleteModal(); });
    document.getElementById('deleteConfirm')?.addEventListener('click', () => { if(deleteTargetId) window.location.href = `super_admin_head_teacher_view.php?delete=${deleteTargetId}`; });

    // ===== UPLOAD MODAL =====
    const uploadModal = document.getElementById('uploadModal');
    let currentUploadId = null;
    document.querySelectorAll('.add-photo-btn').forEach(btn => {
        btn.addEventListener('click', e => {
            e.stopPropagation();
            currentUploadId = btn.getAttribute('data-id');
            document.getElementById('uploadTeacherName').textContent = `For: ${btn.getAttribute('data-name')}`;
            document.getElementById('fileInput').value='';
            document.getElementById('previewContainer').style.display='none';
            document.getElementById('uploadSubmit').disabled=true;
            document.getElementById('uploadStatus').style.display='none';
            uploadModal.classList.add('active'); document.body.style.overflow='hidden';
        });
    });
    function closeUpload() { uploadModal.classList.remove('active'); document.body.style.overflow=''; currentUploadId=null; }
    document.getElementById('uploadClose')?.addEventListener('click', closeUpload);
    document.getElementById('uploadCancel')?.addEventListener('click', closeUpload);
    uploadModal?.addEventListener('click', e => { if(e.target===uploadModal) closeUpload(); });
    const fileInput = document.getElementById('fileInput');
    const dropZone = document.getElementById('dropZone');
    dropZone?.addEventListener('click', () => fileInput?.click());
    dropZone?.addEventListener('dragover', e => { e.preventDefault(); dropZone.classList.add('hover'); });
    dropZone?.addEventListener('dragleave', () => dropZone.classList.remove('hover'));
    dropZone?.addEventListener('drop', e => { e.preventDefault(); dropZone.classList.remove('hover'); handleFile(e.dataTransfer.files[0]); });
    fileInput?.addEventListener('change', e => handleFile(e.target.files[0]));
    function handleFile(file) {
        if(!file || !['image/jpeg','image/jpg','image/png','image/gif'].includes(file.type) || file.size>5*1024*1024) {
            document.getElementById('uploadStatus').textContent = 'Invalid file. Max 5MB, JPG/PNG/GIF.';
            document.getElementById('uploadStatus').className='upload-status error';
            document.getElementById('uploadStatus').style.display='block'; return;
        }
        const reader = new FileReader();
        reader.onload = e => { document.getElementById('previewImg').src = e.target.result; document.getElementById('previewContainer').style.display='block'; document.getElementById('uploadSubmit').disabled=false; };
        reader.readAsDataURL(file);
    }
    document.getElementById('uploadSubmit')?.addEventListener('click', async () => {
        const fd = new FormData(); fd.append('ajax_upload_image','1'); fd.append('teacher_id', currentUploadId); fd.append('upload_image', fileInput.files[0]);
        document.getElementById('uploadSubmit').disabled=true; document.getElementById('uploadSubmit').textContent='Uploading...';
        const res = await fetch('', {method:'POST', body:fd}); const data = await res.json();
        if(data.success) { setTimeout(() => location.reload(), 800); }
        else { document.getElementById('uploadStatus').textContent=data.message||'Failed'; document.getElementById('uploadStatus').className='upload-status error'; document.getElementById('uploadStatus').style.display='block'; document.getElementById('uploadSubmit').disabled=false; document.getElementById('uploadSubmit').textContent='Upload'; }
    });

    // ===== ZOOM MODAL =====
    const zoomModal = document.getElementById('zoomModal');
    const zoomImg = document.getElementById('zoomImg');
    let zoomLevel = 1;
    document.querySelectorAll('.profile-thumb').forEach(img => {
        img.addEventListener('click', e => {
            e.stopPropagation();
            zoomImg.src = img.getAttribute('data-zoom-src');
            zoomLevel=1; zoomImg.style.transform='scale(1)'; zoomImg.classList.remove('zoomed');
            zoomModal.classList.add('active'); document.body.style.overflow='hidden';
        });
    });
    function closeZoom() { zoomModal.classList.remove('active'); document.body.style.overflow=''; zoomImg.src=''; }
    document.getElementById('zoomClose')?.addEventListener('click', closeZoom);
    zoomModal?.addEventListener('click', e => { if(e.target===zoomModal) closeZoom(); });
    document.getElementById('zoomIn')?.addEventListener('click', () => { if(zoomLevel<3){ zoomLevel+=0.5; zoomImg.style.transform=`scale(${zoomLevel})`; }});
    document.getElementById('zoomOut')?.addEventListener('click', () => { if(zoomLevel>0.5){ zoomLevel-=0.5; zoomImg.style.transform=`scale(${zoomLevel})`; }});
    document.getElementById('zoomReset')?.addEventListener('click', () => { zoomLevel=1; zoomImg.style.transform='scale(1)'; zoomImg.classList.remove('zoomed'); });
});
</script>
</body>
</html>