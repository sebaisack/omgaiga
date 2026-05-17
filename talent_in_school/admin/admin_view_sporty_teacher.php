<?php
session_start();

// 🔐 Role Check
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'super_admin') {
    header("Location: ../login/unified_login.php?role=super_admin");
    exit;
}

include "../component/connect.php";

/* ----------------- AJAX: SET NEW PASSWORD ----------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_set_new_password'])) {
    header('Content-Type: application/json');
    $teacher_id = $_POST['teacher_id'] ?? '';
    $new_password = trim($_POST['new_password'] ?? '');

    // Validation
    if (!is_numeric($teacher_id)) {
        echo json_encode(['success' => false, 'msg' => 'Invalid teacher ID']);
        exit;
    }
    if (empty($new_password)) {
        echo json_encode(['success' => false, 'msg' => 'Password cannot be empty']);
        exit;
    }
    if (strlen($new_password) < 6) {
        echo json_encode(['success' => false, 'msg' => 'Password must be at least 6 characters']);
        exit;
    }

    // Hash & Update
    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE sport_teachers SET password = ? WHERE id = ?");
    $stmt->execute([$hashed, $teacher_id]);

    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => true, 'msg' => 'Password updated successfully']);
    } else {
        echo json_encode(['success' => false, 'msg' => 'Failed to update password in database']);
    }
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
            $new_filename = 'spt_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $fileext;
            $upload_dir = __DIR__ . "/../upload_img/";
            $upload_path = $upload_dir . $new_filename;
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            if(move_uploaded_file($_FILES['upload_image']['tmp_name'], $upload_path)){
                $pdo->prepare("UPDATE sport_teachers SET profile_image = ? WHERE id = ?")->execute([$new_filename, $teacher_id]);
                echo json_encode(['success' => true, 'image' => $new_filename]); exit;
            }
        }
    }
    echo json_encode(['success' => false, 'message' => 'Upload failed']); exit;
}

/* ----------------- DELETE SPORT TEACHER ----------------- */
if(isset($_GET['delete'])){
    $id = (int)$_GET['delete'];
    $pdo->prepare("DELETE FROM sport_teachers WHERE id = ?")->execute([$id]);
    header("Location: admin_view_sporty_teacher.php?msg=deleted");
    exit;
}

/* ----------------- FETCH ALL SPORT TEACHERS ----------------- */
$stmt = $pdo->prepare("SELECT *, profile_image FROM sport_teachers ORDER BY id DESC");
$stmt->execute();
$sport_teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$success_msg = isset($_GET['msg']) && $_GET['msg'] === 'deleted' ? "Sport Teacher deleted successfully." : '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Registered Sport Teachers</title>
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
table { width: 100%; border-collapse: collapse; font-size: 0.9rem; min-width: 1550px; }
thead { background: linear-gradient(135deg, #3b82f6, #1e40af); color: white; position: sticky; top: 0; z-index: 5; }
thead th { padding: 14px 12px; text-align: left; font-weight: 600; font-size: 0.85rem; text-transform: uppercase; white-space: nowrap; }
tbody tr { border-bottom: 1px solid #e2e8f0; transition: background 0.2s; }
tbody tr:hover { background: #f8fafc; }
tbody tr:nth-child(even) { background: #fafafa; }
tbody tr.hidden { display: none; }
tbody td { padding: 12px; color: #334155; vertical-align: middle; white-space: nowrap; }

/* ===== ACTION BUTTONS ===== */
.profile-thumb { width: 45px; height: 45px; border-radius: 50%; object-fit: cover; border: 2px solid #e2e8f0; cursor: pointer; transition: transform 0.2s; }
.profile-thumb:hover { transform: scale(1.1); border-color: #6366f1; }
.add-photo-btn { width: 45px; height: 45px; border-radius: 50%; background: linear-gradient(135deg, #22c55e, #16a34a); color: white; border: 2px solid #e2e8f0; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: transform 0.2s; font-size: 1.2rem; }
.add-photo-btn:hover { transform: scale(1.1); }
.action-btn { display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; border-radius: 6px; margin: 0 3px; transition: all 0.2s; border: none; cursor: pointer; text-decoration: none; }
.btn-edit { background: #3b82f6; color: white; }
.btn-edit:hover { background: #2563eb; transform: translateY(-2px); }
.btn-delete { background: #ef4444; color: white; }
.btn-delete:hover { background: #dc2626; transform: translateY(-2px); }
.btn-pass { background: #8b5cf6; color: white; }
.btn-pass:hover { background: #7c3aed; transform: translateY(-2px); }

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
.btn-confirm-pass { padding: 10px 20px; border-radius: 8px; border: none; background: linear-gradient(135deg, #8b5cf6, #7c3aed); color: white; font-weight: 600; cursor: pointer; }
.btn-confirm-pass:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(139, 92, 246, 0.4); }
.btn-confirm-delete { padding: 10px 20px; border-radius: 8px; border: none; background: linear-gradient(135deg, #ef4444, #dc2626); color: white; font-weight: 600; cursor: pointer; }
.btn-confirm-delete:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4); }

/* ===== ZOOM & UPLOAD MODALS ===== */
.zoom-modal, .upload-modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.85); z-index: 10001; align-items: center; justify-content: center; }
.zoom-modal.active, .upload-modal.active { display: flex; }
.zoom-modal-content { position: relative; max-width: 90vw; max-height: 90vh; background: white; border-radius: 12px; padding: 20px; }
.zoom-modal-img { max-width: 100%; max-height: 70vh; border-radius: 8px; cursor: zoom-in; transition: transform 0.3s; }
.zoom-modal-img.zoomed { cursor: zoom-out; transform: scale(1.5); }
.zoom-close { position: absolute; top: -40px; right: 0; background: white; border: none; width: 36px; height: 36px; border-radius: 50%; cursor: pointer; }
.zoom-controls { display: flex; gap: 10px; margin-top: 15px; justify-content: center; }
.zoom-btn { padding: 8px 16px; background: #6366f1; color: white; border: none; border-radius: 6px; cursor: pointer; }
.upload-modal-content { background: white; border-radius: 16px; padding: 25px; max-width: 450px; width: 90%; }
.upload-drop-zone { border: 2px dashed #cbd5e1; border-radius: 12px; padding: 30px; text-align: center; background: #f8fafc; margin-bottom: 20px; cursor: pointer; }
.upload-file-input { display: none; }
.upload-preview { display: none; margin: 15px 0; text-align: center; }
.upload-preview img { max-width: 150px; border-radius: 8px; border: 2px solid #e2e8f0; }
.upload-actions { display: flex; gap: 10px; justify-content: flex-end; }
.upload-submit { padding: 10px 24px; border: none; border-radius: 8px; background: linear-gradient(135deg, #22c55e, #16a34a); color: white; font-weight: 500; cursor: pointer; }
.upload-cancel-btn { padding: 10px 24px; border: none; border-radius: 8px; background: #f1f5f9; color: #334155; font-weight: 500; cursor: pointer; }
.upload-status { margin-top: 15px; padding: 10px; border-radius: 6px; font-size: 0.9rem; display: none; }
.upload-status.success { background: #dcfce7; color: #166534; }
.upload-status.error { background: #fee2e2; color: #b91c1c; }

/* ===== RESPONSIVE ===== */
.no-teachers { max-width: 500px; margin: 60px auto; text-align: center; padding: 40px 20px; background: white; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); color: #64748b; }
.back-btn { display: inline-flex; align-items: center; gap: 8px; margin: 0 auto 40px; padding: 12px 24px; background: #6c757d; color: white; text-decoration: none; border-radius: 8px; font-weight: 500; transition: all 0.2s; }
.back-btn:hover { background: #5a6268; transform: translateY(-2px); }
.sidebar-overlay { display: none; position: fixed; top: 65px; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.4); z-index: 999; }
body.sidebar-open .sidebar-overlay { display: block; }
.sidebar { position: fixed; top: 80px; left: -280px; width: 280px; height: calc(100vh - 65px); background: white; box-shadow: 2px 0 10px rgba(0,0,0,0.1); z-index: 1000; transition: left 0.3s ease; overflow-y: auto; padding: 20px 0; }
.sidebar.active { left: 0; }
@media (min-width: 993px) { body.sidebar-open .registered-title, body.sidebar-open .table-header-wrapper, body.sidebar-open .scroll-hint, body.sidebar-open .table-container, body.sidebar-open .no-teachers, body.sidebar-open .back-btn { margin-left: calc(280px + 2rem); } }
@media (max-width: 992px) { .navbar h1 { display: none !important; } .registered-title, .table-header-wrapper, .scroll-hint, .table-container, .no-teachers, .back-btn { margin-left: 0 !important; } .table-header-wrapper { flex-direction: column; align-items: stretch; margin: 0 15px 15px; } .search-container { justify-content: center; } .search-input { width: 100%; max-width: 300px; } .table-container { margin: 0 15px 30px !important; } table { min-width: 1550px; } thead th, tbody td { padding: 10px 8px; } .profile-thumb, .add-photo-btn, .action-btn { width: 38px; height: 38px; } }
@media (max-width: 480px) { .registered-title { font-size: 1.2rem; } thead th, tbody td { padding: 8px 6px; font-size: 0.8rem; } .action-btn { width: 32px; height: 32px; } .profile-thumb, .add-photo-btn { width: 32px; height: 32px; } }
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

<h1 class="registered-title">All Sport Teachers</h1>

<?php if(!empty($sport_teachers)): ?>
<div class="table-header-wrapper">
    <div class="search-container">
        <input type="text" class="search-input" id="searchInput" placeholder="Search by name or teacher ID...">
        <button class="search-clear-btn" id="searchClearBtn"><i class="fas fa-times"></i></button>
    </div>
</div>


<div class="table-container">
    <table>
        <thead>
            <tr>
                <!--<th>ID</th>--><th>Teacher ID</th><th>Username</th><th>Full Name</th><th>Gender</th>
                <th>Phone</th><th>Email</th><th>Photo</th><th>School</th><th>Region</th>
                <th>District</th><th>Ward</th><th>Created</th><th>Reset Pass</th><th>Actions</th>
            </tr>
        </thead>
        <tbody id="teachersTableBody">
            <?php foreach($sport_teachers as $teacher): 
                // Safe Initials Generation
                $parts = explode(' ', $teacher['full_name']);
                $initials = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));
            ?>
            <tr data-teacher-name="<?= strtolower(htmlspecialchars($teacher['full_name'])) ?>" data-teacher-id="<?= strtolower(htmlspecialchars($teacher['teacher_id'])) ?>">
                <!--<td><strong><?= (int)$teacher['id']; ?></strong></td>-->
                <td class="teacher-id-cell"><?= htmlspecialchars($teacher['teacher_id']); ?></td>
                <td><?= htmlspecialchars($teacher['username']); ?></td>
                <td class="teacher-name-cell"><?= htmlspecialchars($teacher['full_name']); ?></td>
                <td><?= htmlspecialchars($teacher['gender']); ?></td>
                <td><?= htmlspecialchars($teacher['phone']); ?></td>
                <td><a href="mailto:<?= htmlspecialchars($teacher['email']); ?>"><?= htmlspecialchars($teacher['email']); ?></a></td>
                
                <td style="text-align: center;">
                    <?php if(!empty($teacher['profile_image']) && file_exists("../upload_img/" . $teacher['profile_image'])): ?>
                        <img src="../upload_img/<?= htmlspecialchars($teacher['profile_image']); ?>" alt="Photo" class="profile-thumb" data-zoom-src="../upload_img/<?= htmlspecialchars($teacher['profile_image']); ?>" title="Click to zoom">
                    <?php else: ?>
                        <div class="add-photo-btn" data-id="<?= (int)$teacher['id'] ?>" data-name="<?= htmlspecialchars($teacher['full_name']) ?>" title="Add photo"><i class="fas fa-plus"></i></div>
                    <?php endif; ?>
                </td>
                
                <td><?= htmlspecialchars($teacher['school_name']); ?></td>
                <td><?= htmlspecialchars($teacher['region']); ?></td>
                <td><?= htmlspecialchars($teacher['district']); ?></td>
                <td><?= htmlspecialchars($teacher['ward']); ?></td>
                <td><?= htmlspecialchars(substr($teacher['created_at'], 0, 10)); ?></td>
                
                <!-- ✅ PASSWORD RESET COLUMN -->
                <td style="text-align: center;">
                    <button class="action-btn btn-pass reset-pass-trigger" data-id="<?= (int)$teacher['id'] ?>" data-name="<?= htmlspecialchars($teacher['full_name']) ?>" title="Set New Password">
                        <i class="fas fa-key"></i>
                    </button>
                </td>
                
                <td style="text-align: center; white-space: nowrap;">
                    <a href="admin_edit_sporty_teacher.php?id=<?= (int)$teacher['id'] ?>" class="action-btn btn-edit" title="Update Details"><i class="fas fa-pen"></i></a>
                    <button class="action-btn btn-delete delete-trigger" data-id="<?= (int)$teacher['id'] ?>" data-name="<?= htmlspecialchars($teacher['full_name']) ?>" title="Delete"><i class="fas fa-trash-alt"></i></button>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
<div class="no-teachers"><i class="fas fa-chalkboard-teacher"></i><p>No Sport Teachers registered yet.</p></div>
<?php endif; ?>

<div style="text-align: center;"><a href="admin_sporty_teacher.php" class="back-btn"><i class="fas fa-arrow-left"></i> Back</a></div>

<!-- ✅ PASSWORD RESET MODAL (With Input Form) -->
<div class="modal-overlay" id="passResetModal">
    <div class="modal-box">
        <button class="modal-close" id="passClose">&times;</button>
        <div class="modal-header">
            <i class="fas fa-key" style="color:#8b5cf6; background:#f3e8ff;"></i>
            <h3>Reset Password</h3>
        </div>
        <div class="modal-body" id="passModalBody">
            <p>Enter a new password for <strong id="passTeacherName"></strong>:</p>
            
            <div style="position: relative; margin-top: 15px;">
                <input type="password" id="newPasswordInput" placeholder="Type new password..." 
                       style="width: 100%; padding: 12px 40px 12px 15px; border: 2px solid #e2e8f0; border-radius: 8px; font-size: 1rem; outline: none;"
                       minlength="6">
                <i class="fas fa-eye" id="toggleNewPass" 
                   style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); cursor: pointer; color: #94a3b8; transition: color 0.2s;"
                   title="Show/Hide Password"></i>
            </div>
            <p id="passError" style="color: #ef4444; font-size: 0.85rem; margin-top: 8px; display: none;"></p>
            <p style="color: #64748b; font-size: 0.8rem; margin-top: 5px;">Minimum 6 characters.</p>
        </div>
        <div class="modal-footer" id="passModalFooter">
            <button class="btn-cancel" id="passCancel">Cancel</button>
            <button class="btn-confirm-pass" id="passConfirm">Set Password</button>
        </div>
    </div>
</div>

<!-- ✅ DELETE MODAL -->
<div class="modal-overlay" id="deleteModal">
    <div class="modal-box">
        <button class="modal-close" id="deleteClose">&times;</button>
        <div class="modal-header"><i class="fas fa-exclamation-triangle" style="color:#ef4444; background:#fee2e2;"></i><h3>Confirm Deletion</h3></div>
        <div class="modal-body">Are you sure you want to delete <strong id="deleteTeacherName"></strong>?<br><span style="color:#64748b; font-size:0.85rem;">This action cannot be undone.</span></div>
        <div class="modal-footer"><button class="btn-cancel" id="deleteCancel">Cancel</button><button class="btn-confirm-delete" id="deleteConfirm">Yes, Delete</button></div>
    </div>
</div>

<!-- ✅ ZOOM MODAL -->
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

<!-- ✅ UPLOAD MODAL -->
<div class="upload-modal" id="uploadModal">
    <div class="upload-modal-content">
        <div style="display:flex; justify-content:space-between; margin-bottom:15px;">
            <h4 style="margin:0;">Add Profile Photo</h4>
            <button style="background:none; border:none; font-size:1.3rem; cursor:pointer;" id="uploadClose">&times;</button>
        </div>
        <p id="uploadTeacherName" style="color:#64748b; font-size:0.9rem; margin:0 0 15px;"></p>
        <div class="upload-drop-zone" id="dropZone"><i class="fas fa-cloud-upload-alt" style="font-size:2rem; color:#94a3b8;"></i><p style="margin:5px 0;"><strong>Click or drag image here</strong></p><small style="color:#94a3b8;">JPG, PNG, GIF • Max 5MB</small><input type="file" class="upload-file-input" id="fileInput" accept="image/jpeg, image/jpg, image/png, image/gif"></div>
        <div class="upload-preview" id="previewContainer"><img id="previewImg" src="" alt="Preview"></div>
        <div class="upload-actions"><button class="upload-cancel-btn" id="uploadCancel">Cancel</button><button class="upload-submit" id="uploadSubmit" disabled>Upload</button></div>
        <div class="upload-status" id="uploadStatus"></div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Sidebar
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebarOverlay');
    function toggleSidebar() { sidebar.classList.toggle('active'); document.body.classList.toggle('sidebar-open'); if(menuToggle) menuToggle.setAttribute('aria-expanded', sidebar.classList.contains('active')); }
    if(menuToggle) menuToggle.addEventListener('click', e => { e.stopPropagation(); toggleSidebar(); });
    document.addEventListener('keydown', e => { if(e.key==='Escape' && sidebar.classList.contains('active')) { sidebar.classList.remove('active'); document.body.classList.remove('sidebar-open'); }});
    if(sidebarOverlay) sidebarOverlay.addEventListener('click', () => { if(window.innerWidth<=992 && sidebar.classList.contains('active')) { sidebar.classList.remove('active'); document.body.classList.remove('sidebar-open'); }});
    document.addEventListener('click', e => { if(window.innerWidth<=992 && sidebar.classList.contains('active') && !sidebar.contains(e.target) && !menuToggle?.contains(e.target)) { sidebar.classList.remove('active'); document.body.classList.remove('sidebar-open'); }});
    sidebar?.addEventListener('click', e => e.stopPropagation());

    // Search
    const searchInput = document.getElementById('searchInput');
    const searchClearBtn = document.getElementById('searchClearBtn');
    const rows = Array.from(document.getElementById('teachersTableBody')?.querySelectorAll('tr') || []);
    function filterTable(term) {
        let vis = 0;
        rows.forEach(r => {
            const match = r.getAttribute('data-teacher-name')?.includes(term) || r.getAttribute('data-teacher-id')?.includes(term);
            r.classList.toggle('hidden', !match); vis += match?1:0;
        });
        document.getElementById('noResults')?.classList.toggle('show', term && vis===0);
    }
    searchInput?.addEventListener('input', e => { filterTable(e.target.value.toLowerCase()); searchClearBtn?.classList.toggle('visible', e.target.value.length>0); });
    searchClearBtn?.addEventListener('click', () => { searchInput.value=''; searchClearBtn.classList.remove('visible'); filterTable(''); searchInput.focus(); });

    // ✅ PASSWORD RESET MODAL LOGIC
    const passModal = document.getElementById('passResetModal');
    const passBody = document.getElementById('passModalBody');
    const passFooter = document.getElementById('passModalFooter');
    const newPasswordInput = document.getElementById('newPasswordInput');
    const toggleNewPass = document.getElementById('toggleNewPass');
    const passError = document.getElementById('passError');
    let resetTargetId = null;

    // Toggle Password Visibility
    toggleNewPass?.addEventListener('click', () => {
        const type = newPasswordInput.getAttribute('type') === 'password' ? 'text' : 'password';
        newPasswordInput.setAttribute('type', type);
        toggleNewPass.classList.toggle('fa-eye');
        toggleNewPass.classList.toggle('fa-eye-slash');
    });

    document.querySelectorAll('.reset-pass-trigger').forEach(btn => {
        btn.addEventListener('click', () => {
            resetTargetId = btn.getAttribute('data-id');
            document.getElementById('passTeacherName').textContent = btn.getAttribute('data-name');
            // Reset state
            newPasswordInput.value = '';
            passError.style.display = 'none';
            passBody.innerHTML = `
                <p>Enter a new password for <strong id="passTeacherName">${btn.getAttribute('data-name')}</strong>:</p>
                <div style="position: relative; margin-top: 15px;">
                    <input type="password" id="newPasswordInput" placeholder="Type new password..." 
                           style="width: 100%; padding: 12px 40px 12px 15px; border: 2px solid #e2e8f0; border-radius: 8px; font-size: 1rem; outline: none;"
                           minlength="6">
                    <i class="fas fa-eye" id="toggleNewPass" 
                       style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); cursor: pointer; color: #94a3b8; transition: color 0.2s;"></i>
                </div>
                <p id="passError" style="color: #ef4444; font-size: 0.85rem; margin-top: 8px; display: none;"></p>
                <p style="color: #64748b; font-size: 0.8rem; margin-top: 5px;">Minimum 6 characters.</p>
            `;
            // Re-bind events for the dynamically injected input
            const newInput = document.getElementById('newPasswordInput');
            const newToggle = document.getElementById('toggleNewPass');
            const newError = document.getElementById('passError');
            
            newToggle.addEventListener('click', () => {
                const type = newInput.getAttribute('type') === 'password' ? 'text' : 'password';
                newInput.setAttribute('type', type);
                newToggle.classList.toggle('fa-eye');
                newToggle.classList.toggle('fa-eye-slash');
            });

            passFooter.style.display = 'flex';
            const confirmBtn = document.getElementById('passConfirm');
            confirmBtn.textContent = 'Set Password';
            confirmBtn.disabled = false;
            
            passModal.classList.add('active'); 
            document.body.style.overflow = 'hidden';
            newInput.focus();
        });
    });

    document.getElementById('passConfirm')?.addEventListener('click', async function() {
        const newInput = document.getElementById('newPasswordInput'); // Re-query or use closure scope if available, here we rely on ID re-use or query again
        // To be safe with dynamic DOM, we query again
        const inputEl = document.getElementById('newPasswordInput'); 
        const errorEl = document.getElementById('passError');
        const newPass = inputEl.value.trim();
        
        if (!newPass) { errorEl.textContent = "Password cannot be empty."; errorEl.style.display = 'block'; return; }
        if (newPass.length < 6) { errorEl.textContent = "Password must be at least 6 characters."; errorEl.style.display = 'block'; return; }

        this.disabled = true; this.textContent = 'Updating...';
        errorEl.style.display = 'none';

        const fd = new FormData(); fd.append('ajax_set_new_password', '1'); fd.append('teacher_id', resetTargetId); fd.append('new_password', newPass);

        try {
            const res = await fetch('', {method:'POST', body:fd});
            const data = await res.json();
            if(data.success) {
                document.getElementById('passModalBody').innerHTML = `
                    <div style="text-align:center; padding: 20px;">
                        <i class="fas fa-check-circle" style="font-size:3rem; color:#22c55e; margin-bottom:15px;"></i>
                        <h3 style="color:#1e293b; margin-bottom:5px;">Success!</h3>
                        <p style="color:#64748b;">Password has been updated successfully.</p>
                    </div>`;
                document.getElementById('passModalFooter').style.display = 'none';
            } else {
                errorEl.textContent = data.msg || 'Failed to update password.'; errorEl.style.display = 'block';
                this.disabled = false; this.textContent = 'Set Password';
            }
        } catch(err) {
            errorEl.textContent = "Network error."; errorEl.style.display = 'block';
            this.disabled = false; this.textContent = 'Set Password';
        }
    });

    // Close handlers
    document.getElementById('passClose')?.addEventListener('click', () => { passModal.classList.remove('active'); document.body.style.overflow=''; });
    document.getElementById('passCancel')?.addEventListener('click', () => { passModal.classList.remove('active'); document.body.style.overflow=''; });
    passModal?.addEventListener('click', e => { if(e.target===passModal) { passModal.classList.remove('active'); document.body.style.overflow=''; }});

    // ✅ DELETE MODAL (Keep existing)
    const deleteModal = document.getElementById('deleteModal'); let deleteTargetId = null;
    document.querySelectorAll('.delete-trigger').forEach(btn => { btn.addEventListener('click', () => { deleteTargetId = btn.getAttribute('data-id'); document.getElementById('deleteTeacherName').textContent = btn.getAttribute('data-name'); deleteModal.classList.add('active'); document.body.style.overflow='hidden'; }); });
    function closeDelete() { deleteModal.classList.remove('active'); document.body.style.overflow=''; deleteTargetId=null; }
    document.getElementById('deleteClose')?.addEventListener('click', closeDelete);
    document.getElementById('deleteCancel')?.addEventListener('click', closeDelete);
    deleteModal?.addEventListener('click', e => { if(e.target===deleteModal) closeDelete(); });
    document.getElementById('deleteConfirm')?.addEventListener('click', () => { if(deleteTargetId) window.location.href = `admin_view_sporty_teacher.php?delete=${deleteTargetId}`; });

    // ✅ ZOOM & UPLOAD (Keep existing)
    const zoomModal = document.getElementById('zoomModal'); const zoomImg = document.getElementById('zoomImg'); let zoomLevel = 1;
    document.querySelectorAll('.profile-thumb').forEach(img => { img.addEventListener('click', e => { e.stopPropagation(); zoomImg.src = img.getAttribute('data-zoom-src'); zoomLevel=1; zoomImg.style.transform='scale(1)'; zoomImg.classList.remove('zoomed'); zoomModal.classList.add('active'); document.body.style.overflow='hidden'; }); });
    function closeZoom() { zoomModal.classList.remove('active'); document.body.style.overflow=''; zoomImg.src=''; }
    document.getElementById('zoomClose')?.addEventListener('click', closeZoom); zoomModal?.addEventListener('click', e => { if(e.target===zoomModal) closeZoom(); });
    document.getElementById('zoomIn')?.addEventListener('click', () => { if(zoomLevel<3){ zoomLevel+=0.5; zoomImg.style.transform=`scale(${zoomLevel})`; }});
    document.getElementById('zoomOut')?.addEventListener('click', () => { if(zoomLevel>0.5){ zoomLevel-=0.5; zoomImg.style.transform=`scale(${zoomLevel})`; }});
    document.getElementById('zoomReset')?.addEventListener('click', () => { zoomLevel=1; zoomImg.style.transform='scale(1)'; zoomImg.classList.remove('zoomed'); });

    const uploadModal = document.getElementById('uploadModal'); let currentUploadId = null;
    document.querySelectorAll('.add-photo-btn').forEach(btn => { btn.addEventListener('click', e => { e.stopPropagation(); currentUploadId = btn.getAttribute('data-id'); document.getElementById('uploadTeacherName').textContent = `For: ${btn.getAttribute('data-name')}`; document.getElementById('fileInput').value=''; document.getElementById('previewContainer').style.display='none'; document.getElementById('uploadSubmit').disabled=true; document.getElementById('uploadStatus').style.display='none'; uploadModal.classList.add('active'); document.body.style.overflow='hidden'; }); });
    function closeUpload() { uploadModal.classList.remove('active'); document.body.style.overflow=''; currentUploadId=null; }
    document.getElementById('uploadClose')?.addEventListener('click', closeUpload); document.getElementById('uploadCancel')?.addEventListener('click', closeUpload); uploadModal?.addEventListener('click', e => { if(e.target===uploadModal) closeUpload(); });
    const fileInput = document.getElementById('fileInput'); const dropZone = document.getElementById('dropZone');
    dropZone?.addEventListener('click', () => fileInput?.click()); dropZone?.addEventListener('dragover', e => { e.preventDefault(); dropZone.classList.add('hover'); }); dropZone?.addEventListener('dragleave', () => dropZone.classList.remove('hover')); dropZone?.addEventListener('drop', e => { e.preventDefault(); dropZone.classList.remove('hover'); handleFile(e.dataTransfer.files[0]); });
    fileInput?.addEventListener('change', e => handleFile(e.target.files[0]));
    function handleFile(file) { if(!file || !['image/jpeg','image/jpg','image/png','image/gif'].includes(file.type) || file.size>5*1024*1024) { document.getElementById('uploadStatus').textContent = 'Invalid file.'; document.getElementById('uploadStatus').className='upload-status error'; document.getElementById('uploadStatus').style.display='block'; return; } const reader = new FileReader(); reader.onload = e => { document.getElementById('previewImg').src = e.target.result; document.getElementById('previewContainer').style.display='block'; document.getElementById('uploadSubmit').disabled=false; }; reader.readAsDataURL(file); }
    document.getElementById('uploadSubmit')?.addEventListener('click', async () => { const fd = new FormData(); fd.append('ajax_upload_image','1'); fd.append('teacher_id', currentUploadId); fd.append('upload_image', fileInput.files[0]); document.getElementById('uploadSubmit').disabled=true; document.getElementById('uploadSubmit').textContent='Uploading...'; const res = await fetch('', {method:'POST', body:fd}); const data = await res.json(); if(data.success) { setTimeout(() => location.reload(), 800); } else { document.getElementById('uploadStatus').textContent=data.message||'Failed'; document.getElementById('uploadStatus').className='upload-status error'; document.getElementById('uploadStatus').style.display='block'; document.getElementById('uploadSubmit').disabled=false; document.getElementById('uploadSubmit').textContent='Upload'; }});
});
</script>
</body>
</html>