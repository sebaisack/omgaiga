<?php
session_start();
include "../component/connect.php";

// 🔐 Ensure only Super Admin can access
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'super_admin') {
    header("Location: ../login/unified_login.php?role=super_admin");
    exit;
}

$message = [];
$edit_mode = false;
$edit_data = null;

/* ===============================
   HANDLE ACTIONS: REGISTER / EDIT / DELETE
   =============================== */

// ➕ REGISTER or ✏️ EDIT Admin
if (isset($_POST['submit_admin'])) {
    $full_name = trim($_POST['full_name']);
    $email     = trim($_POST['email']);
    $phone     = trim($_POST['phone']);
    $gender    = $_POST['gender'];
    $admin_id  = $_POST['admin_id'] ?? null; // For edit mode
    
    // Validation
    if (empty($full_name) || empty($email) || empty($phone) || empty($gender)) {
        $message[] = ["type" => "error", "text" => "All fields are required!"];
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message[] = ["type" => "error", "text" => "Invalid email format!"];
    } elseif (!preg_match('/^[0-9]{10}$/', $phone)) {
        $message[] = ["type" => "error", "text" => "Phone must be exactly 10 digits!"];
    } else {
        try {
            if ($admin_id) {
                // ✏️ UPDATE existing admin (exclude id=1)
                if ($admin_id == 1) {
                    $message[] = ["type" => "error", "text" => "Cannot modify the main super admin!"];
                } else {
                    // Check email uniqueness (exclude current admin)
                    $check = $pdo->prepare("SELECT id FROM super_admins WHERE email = ? AND id != ?");
                    $check->execute([$email, $admin_id]);
                    
                    if ($check->rowCount() > 0) {
                        $message[] = ["type" => "error", "text" => "Email already registered!"];
                    } else {
                        $update = $pdo->prepare("
                            UPDATE super_admins 
                            SET name = ?, email = ?, phone = ?, gender = ?, updated_at = NOW()
                            WHERE id = ?
                        ");
                        $update->execute([$full_name, $email, $phone, $gender, $admin_id]);
                        $message[] = ["type" => "success", "text" => "Admin updated successfully!"];
                        $edit_mode = false;
                    }
                }
            } else {
                // ➕ INSERT new admin
                $check = $pdo->prepare("SELECT id FROM super_admins WHERE email = ?");
                $check->execute([$email]);
                
                if ($check->rowCount() > 0) {
                    $message[] = ["type" => "error", "text" => "Email already registered!"];
                } else {
                    // Generate credentials
                    $username = 'admin_' . strtolower(str_replace(' ', '_', $full_name));
                    $password_plain = substr(strtolower(str_replace(' ', '', $full_name)), 0, 6) . rand(100, 999);
                    $password_hashed = password_hash($password_plain, PASSWORD_DEFAULT);
                    
                    $insert = $pdo->prepare("
                        INSERT INTO super_admins (name, email, phone, gender, username, password, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $insert->execute([$full_name, $email, $phone, $gender, $username, $password_hashed]);
                    
                    $message[] = [
                        "type" => "success", 
                        "text" => "Admin registered!<br><strong>Username:</strong> $username<br><strong>Password:</strong> <span style='color:#dc2626'>$password_plain</span><br><em>Share credentials securely!</em>"
                    ];
                }
            }
        } catch (PDOException $e) {
            error_log("Admin CRUD Error: " . $e->getMessage());
            $message[] = ["type" => "error", "text" => "Database error. Please try again."];
        }
    }
}

// ❌ AJAX: DELETE Admin (with id=1 protection)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_delete_admin'])) {
    header('Content-Type: application/json');
    $delete_id = (int)($_POST['admin_id'] ?? 0);
    
    if ($delete_id == 1) {
        echo json_encode(['success' => false, 'msg' => '⚠️ Cannot delete the main super admin!']);
        exit;
    } elseif ($delete_id == $_SESSION['user_id']) {
        echo json_encode(['success' => false, 'msg' => '⚠️ You cannot delete your own account!']);
        exit;
    } else {
        try {
            $stmt = $pdo->prepare("DELETE FROM super_admins WHERE id = ? AND id != 1");
            $stmt->execute([$delete_id]);
            echo json_encode(['success' => true, 'msg' => 'Admin deleted successfully!']);
        } catch (PDOException $e) {
            error_log("Delete Error: " . $e->getMessage());
            echo json_encode(['success' => false, 'msg' => 'Failed to delete admin.']);
        }
    }
    exit;
}

// 🔑 AJAX: SET NEW PASSWORD for Admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_set_admin_password'])) {
    header('Content-Type: application/json');
    $admin_id = (int)($_POST['admin_id'] ?? 0);
    $new_password = trim($_POST['new_password'] ?? '');
    
    if ($admin_id == 1) {
        echo json_encode(['success' => false, 'msg' => 'Cannot change password for main super admin!']);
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
    
    try {
        $hashed = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE super_admins SET password = ?, updated_at = NOW() WHERE id = ? AND id != 1");
        $stmt->execute([$hashed, $admin_id]);
        
        if ($stmt->rowCount() > 0) {
            echo json_encode(['success' => true, 'msg' => 'Password updated successfully!']);
        } else {
            echo json_encode(['success' => false, 'msg' => 'Failed to update password.']);
        }
    } catch (PDOException $e) {
        error_log("Password Update Error: " . $e->getMessage());
        echo json_encode(['success' => false, 'msg' => 'Database error.']);
    }
    exit;
}

// ✏️ LOAD EDIT DATA
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    if ($edit_id != 1) { // Cannot edit main admin
        $stmt = $pdo->prepare("SELECT id, name, email, phone, gender FROM super_admins WHERE id = ?");
        $stmt->execute([$edit_id]);
        $edit_data = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($edit_data) {
            $edit_mode = true;
        }
    } else {
        $message[] = ["type" => "error", "text" => "Main super admin cannot be edited."];
    }
}

/* ===============================
   FETCH ADMINS LIST (Exclude id=1)
   =============================== */
$search = trim($_GET['search'] ?? '');
$query = "SELECT id, name, email, phone, gender, created_at FROM super_admins WHERE id != 1";
$params = [];

if (!empty($search)) {
    $query .= " AND (name LIKE ? OR email LIKE ? OR phone LIKE ?)";
    $params = ["%$search%", "%$search%", "%$search%"];
}
$query .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$admins = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Admins</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    <style>
        /* ===== REUSE EXISTING STYLES + ADD TABLE STYLES ===== */
        .title {
            font-size: 2rem; color: #000; margin: 40px 0 10px;
            font-weight: 600; letter-spacing: 1px; position: relative;
            padding-bottom: 12px; display: block; width: 100%;
        }
        .title::after {
            content: ''; position: absolute; bottom: 0; left: 0;
            width: 100%; height: 1px; background: #000; border-radius: 2px;
        }
        .content-wrapper { padding: 20px; transition: margin-left 0.3s ease; position: relative; z-index: 1; }
        
        /* ===== TABLE STYLES ===== */
        .table-container {
            background: white; border-radius: 12px; padding: 20px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.08); margin: 20px 0;
            overflow-x: auto;
        }
        .table-header {
            display: flex; justify-content: space-between; align-items: center;
            flex-wrap: wrap; gap: 15px; margin-bottom: 20px;
        }
        .search-box {
            display: flex; gap: 10px; align-items: center;
        }
        .search-box input {
            padding: 10px 16px; border: 2px solid #e2e8f0; border-radius: 8px;
            font-size: 0.95rem; min-width: 250px;
        }
        .search-box input:focus {
            border-color: #6366f1; outline: none;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.15);
        }
        .btn {
            padding: 10px 20px; border: none; border-radius: 8px;
            font-weight: 600; cursor: pointer; transition: 0.2s;
            display: inline-flex; align-items: center; gap: 6px;
            text-decoration: none; font-size: 0.95rem;
        }
        .btn-primary {
            background: linear-gradient(135deg, #6366f1, #8b5cf6); color: white;
        }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(99, 102, 241, 0.4); }
        .btn-edit { background: #f59e0b; color: white; padding: 6px 12px; font-size: 0.85rem; }
        .btn-delete { background: #ef4444; color: white; padding: 6px 12px; font-size: 0.85rem; }
        .btn-pass { background: #8b5cf6; color: white; padding: 6px 12px; font-size: 0.85rem; }
        .btn-edit:hover { background: #d97706; }
        .btn-delete:hover { background: #dc2626; }
        .btn-pass:hover { background: #7c3aed; }
        
        table { width: 100%; border-collapse: collapse; min-width: 700px; }
        th {
            background: #f8fafc; color: #334155; font-weight: 600;
            text-align: left; padding: 14px 16px; border-bottom: 2px solid #e2e8f0;
        }
        td {
            padding: 14px 16px; border-bottom: 1px solid #f1f5f9; color: #475569;
        }
        tr:hover { background: #f8fafc; }
        .actions { display: flex; gap: 8px; }
        
        /* ===== FORM STYLES (for register/edit) ===== */
        .form-card {
            background: white; border-radius: 12px; padding: 25px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.08); margin: 20px 0;
            max-width: 700px; margin-left: auto; margin-right: auto;
        }
        .form-grid {
            display: grid; grid-template-columns: 1fr 1fr; gap: 20px;
        }
        .form-group { margin-bottom: 15px; }
        .form-group.full-width { grid-column: 1 / -1; }
        .form-group label {
            display: block; margin-bottom: 6px; font-weight: 600;
            color: #334155; font-size: 0.95rem;
        }
        .form-group label .required { color: #dc2626; }
        .form-group input, .form-group select {
            width: 100%; padding: 12px 16px; border: 2px solid #e2e8f0;
            border-radius: 8px; font-size: 1rem; transition: 0.2s;
        }
        .form-group input:focus, .form-group select:focus {
            border-color: #6366f1; outline: none;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.15);
        }
        .form-actions {
            display: flex; gap: 12px; justify-content: flex-end; margin-top: 25px;
        }
        .btn-secondary {
            background: #64748b; color: white;
        }
        .btn-secondary:hover { background: #475569; }
        
        /* ===== MESSAGES ===== */
        .message {
            padding: 14px 20px; border-radius: 8px; margin: 15px 0;
            border-left: 4px solid; font-weight: 500;
        }
        .message.success { background: #dcfce7; color: #166534; border-color: #22c55e; }
        .message.error { background: #fee2e2; color: #b91c1c; border-color: #ef4444; }
        
        /* ===== MODALS ===== */
        .modal-overlay {
            display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.6); z-index: 10000; align-items: center; justify-content: center;
        }
        .modal-overlay.active { display: flex; animation: fadeIn 0.2s ease; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        
        .modal-box {
            background: white; border-radius: 16px; padding: 24px;
            max-width: 450px; width: 90%; box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            position: relative; animation: slideUp 0.3s ease;
        }
        @keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
        
        .modal-header {
            display: flex; align-items: center; gap: 12px;
            margin-bottom: 16px; padding-bottom: 12px; border-bottom: 1px solid #e2e8f0;
        }
        .modal-header i {
            font-size: 1.3rem; width: 36px; height: 36px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
        }
        .modal-header h3 { font-size: 1.15rem; font-weight: 700; color: #1e293b; margin: 0; }
        .modal-body { color: #334155; font-size: 0.95rem; line-height: 1.6; margin-bottom: 20px; }
        .modal-footer { display: flex; gap: 12px; justify-content: flex-end; }
        .modal-close {
            position: absolute; top: 12px; right: 12px; background: none; border: none;
            font-size: 1.3rem; color: #94a3b8; cursor: pointer; padding: 4px; border-radius: 6px;
        }
        .modal-close:hover { color: #ef4444; background: #fee2e2; }
        
        .btn-cancel {
            padding: 10px 20px; border-radius: 8px; border: none;
            background: #f1f5f9; color: #475569; font-weight: 600; cursor: pointer;
        }
        .btn-confirm-pass, .btn-confirm-delete {
            padding: 10px 20px; border-radius: 8px; border: none; color: white; font-weight: 600; cursor: pointer;
        }
        .btn-confirm-pass { background: linear-gradient(135deg, #8b5cf6, #7c3aed); }
        .btn-confirm-pass:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(139, 92, 246, 0.4); }
        .btn-confirm-delete { background: linear-gradient(135deg, #ef4444, #dc2626); }
        .btn-confirm-delete:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4); }
        
        .password-input-wrapper { position: relative; margin-top: 10px; }
        .password-input-wrapper input {
            width: 100%; padding: 12px 40px 12px 15px; border: 2px solid #e2e8f0;
            border-radius: 8px; font-size: 1rem; outline: none;
        }
        .password-input-wrapper input:focus { border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.15); }
        .toggle-password {
            position: absolute; right: 15px; top: 50%; transform: translateY(-50%);
            cursor: pointer; color: #94a3b8; transition: color 0.2s;
        }
        .toggle-password:hover { color: #6366f1; }
        .password-hint { color: #64748b; font-size: 0.8rem; margin-top: 5px; }
        .error-msg { color: #ef4444; font-size: 0.85rem; margin-top: 8px; display: none; }
        
        /* ===== RESPONSIVE ===== */
        @media (max-width: 768px) {
            .form-grid { grid-template-columns: 1fr; }
            .table-header { flex-direction: column; align-items: stretch; }
            .search-box { width: 100%; }
            .search-box input { width: 100%; }
            th, td { padding: 12px 10px; font-size: 0.9rem; }
            .actions { flex-direction: column; }
        }
        
        /* Sidebar integration (from your existing CSS) */
        .sidebar {
            position: fixed; top: 80px; left: -280px; width: 280px;
            height: calc(100vh - 65px); background: white;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1); z-index: 1000;
            transition: left 0.3s ease; overflow-y: auto; padding: 10px 0;
        }
        .sidebar.active { left: 0; }
        @media (min-width: 993px) {
            body.sidebar-open .content-wrapper { margin-left: 280px; }
        }
        @media (max-width: 992px) {
            .content-wrapper { margin-left: 0; }
            body.sidebar-open::before {
                content: ''; position: fixed; top: 65px; left: 0; right: 0; bottom: 0;
                background: rgba(0,0,0,0.3); z-index: 999;
            }
        }

        /* ===== HIDE "TALANTA MANAGEMENT SYSTEM" on Tablet & Mobile ===== */
        @media (max-width: 992px) {
            .navbar h1,
            .navbar .site-title,
            .header-title,
            .brand-text,
            header h3,
            .logo-text {
                display: none !important;
                visibility: hidden !important;
                height: 0 !important;
                overflow: hidden !important;
            }
            .navbar .logo-img,
            .navbar img[src*="logo"] {
                display: block !important;
                margin: 0 auto !important;
            }
        }
    </style>
</head>
<body>

<?php include 'super_admin_header.php'; ?>

<div class="content-wrapper">
    <h1 class="title"><?= $edit_mode ? '✏️ Edit Admin' : '👥 Manage Admins' ?></h1>
    
    <!-- Messages -->
    <?php if (!empty($message)): ?>
        <?php foreach ($message as $msg): ?>
            <div class="message <?= $msg['type'] ?>">
                <i class="fas fa-<?= $msg['type'] === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
                <?= $msg['text'] ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
    
    <!-- Register/Edit Form -->
    <div class="form-card">
        <form method="POST">
            <?php if ($edit_mode && $edit_data): ?>
                <input type="hidden" name="admin_id" value="<?= $edit_data['id'] ?>">
            <?php endif; ?>
            
            <div class="form-grid">
                <div class="form-group full-width">
                    <label>Full Name <span class="required">*</span></label>
                    <input type="text" name="full_name" required 
                           value="<?= htmlspecialchars($edit_data['name'] ?? $_POST['full_name'] ?? '') ?>">
                </div>
                
                <div class="form-group">
                    <label>Email <span class="required">*</span></label>
                    <input type="email" name="email" required 
                           value="<?= htmlspecialchars($edit_data['email'] ?? $_POST['email'] ?? '') ?>">
                </div>
                
                <div class="form-group">
                    <label>Phone <span class="required">*</span></label>
                    <input type="tel" name="phone" pattern="[0-9]{10}" maxlength="10" required
                           value="<?= htmlspecialchars($edit_data['phone'] ?? $_POST['phone'] ?? '') ?>">
                </div>
                
                <div class="form-group">
                    <label>Gender <span class="required">*</span></label>
                    <select name="gender" required>
                        <option value="">Select</option>
                        <option value="Male" <?= ($edit_data['gender'] ?? $_POST['gender'] ?? '') === 'Male' ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= ($edit_data['gender'] ?? $_POST['gender'] ?? '') === 'Female' ? 'selected' : '' ?>>Female</option>
                    </select>
                </div>
            </div>
            
            <div class="form-actions">
                <?php if ($edit_mode): ?>
                    <a href="admins.php" class="btn btn-secondary">Cancel</a>
                    <button type="submit" name="submit_admin" class="btn btn-primary">
                        <i class="fas fa-save"></i> Update Admin
                    </button>
                <?php else: ?>
                    <button type="submit" name="submit_admin" class="btn btn-primary">
                        <i class="fas fa-user-plus"></i> Register Admin
                    </button>
                <?php endif; ?>
            </div>
        </form>
    </div>
    
    <!-- Admins List Table -->
    <div class="table-container">
        <div class="table-header">
            <h3 style="margin:0; color:#1e293b;">Admins List <small style="color:#64748b; font-weight:400">(Excluding Main Super Admin)</small></h3>
            <div class="search-box">
                <form method="GET" style="display:flex; gap:10px; width:100%;">
                    <input type="text" name="search" placeholder="Search by name, email, phone..." 
                           value="<?= htmlspecialchars($search) ?>">
                    <button type="submit" class="btn btn-primary" style="padding:10px 16px;">
                        <i class="fas fa-search"></i>
                    </button>
                    <?php if ($search): ?>
                        <a href="admins.php" class="btn btn-secondary" style="padding:10px 16px;">
                            <i class="fas fa-times"></i>
                        </a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
        
        <?php if (count($admins) > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Gender</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($admins as $admin): ?>
                        <tr>
                            <td><?= $admin['id'] ?></td>
                            <td><strong><?= htmlspecialchars($admin['name']) ?></strong></td>
                            <td><?= htmlspecialchars($admin['email']) ?></td>
                            <td><?= htmlspecialchars($admin['phone']) ?></td>
                            <td><?= htmlspecialchars($admin['gender']) ?></td>
                            <td class="actions">
                                <a href="admins.php?edit=<?= $admin['id'] ?>" class="btn btn-edit" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <!-- 🔑 Password Change Button -->
                                <button class="btn btn-pass change-pass-trigger" 
                                        data-id="<?= $admin['id'] ?>" 
                                        data-name="<?= htmlspecialchars($admin['name']) ?>"
                                        title="Change Password">
                                    <i class="fas fa-key"></i>
                                </button>
                                <!-- 🗑️ Delete Button (triggers modal) -->
                                <button class="btn btn-delete delete-trigger" 
                                        data-id="<?= $admin['id'] ?>" 
                                        data-name="<?= htmlspecialchars($admin['name']) ?>"
                                        title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align:center; padding:30px; color:#64748b;">
                <?= $search ? 'No admins found matching your search.' : 'No subordinate admins registered yet.' ?>
            </p>
        <?php endif; ?>
    </div>
</div>

<!-- 🔑 PASSWORD CHANGE MODAL -->
<div class="modal-overlay" id="passModal">
    <div class="modal-box">
        <button class="modal-close" id="passClose">&times;</button>
        <div class="modal-header">
            <i class="fas fa-key" style="color:#8b5cf6; background:#f3e8ff;"></i>
            <h3>Change Password</h3>
        </div>
        <div class="modal-body">
            <p>Set new password for <strong id="passAdminName"></strong>:</p>
            <div class="password-input-wrapper">
                <input type="password" id="newPassword" placeholder="Enter new password" minlength="6">
                <i class="fas fa-eye toggle-password" id="togglePass"></i>
            </div>
            <p class="password-hint">Minimum 6 characters.</p>
            <p class="error-msg" id="passError"></p>
        </div>
        <div class="modal-footer">
            <button class="btn-cancel" id="passCancel">Cancel</button>
            <button class="btn-confirm-pass" id="passConfirm">Update Password</button>
        </div>
    </div>
</div>

<!-- 🗑️ DELETE CONFIRMATION MODAL -->
<div class="modal-overlay" id="deleteModal">
    <div class="modal-box">
        <button class="modal-close" id="deleteClose">&times;</button>
        <div class="modal-header">
            <i class="fas fa-exclamation-triangle" style="color:#ef4444; background:#fee2e2;"></i>
            <h3>Confirm Deletion</h3>
        </div>
        <div class="modal-body">
            Are you sure you want to delete <strong id="deleteAdminName"></strong>?<br>
            <span style="color:#64748b; font-size:0.85rem;">This action cannot be undone.</span>
        </div>
        <div class="modal-footer">
            <button class="btn-cancel" id="deleteCancel">Cancel</button>
            <button class="btn-confirm-delete" id="deleteConfirm">Yes, Delete</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // ===== SIDEBAR TOGGLE =====
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    
    function toggleSidebar() {
        sidebar?.classList.toggle('active');
        document.body.classList.toggle('sidebar-open');
        if (menuToggle) menuToggle.setAttribute('aria-expanded', sidebar?.classList.contains('active'));
    }
    
    if (menuToggle) {
        menuToggle.addEventListener('click', (e) => { e.stopPropagation(); toggleSidebar(); });
    }
    
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && sidebar?.classList.contains('active')) {
            sidebar.classList.remove('active');
            document.body.classList.remove('sidebar-open');
        }
    });
    
    document.addEventListener('click', (e) => {
        if (window.innerWidth <= 992 && sidebar?.classList.contains('active') &&
            !sidebar.contains(e.target) && !menuToggle?.contains(e.target)) {
            sidebar.classList.remove('active');
            document.body.classList.remove('sidebar-open');
        }
    });
    
    sidebar?.addEventListener('click', (e) => e.stopPropagation());
    
    // Phone input: digits only, max 10
    const phoneInput = document.querySelector('input[name="phone"]');
    if (phoneInput) {
        phoneInput.addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);
        });
    }

    // ===== PASSWORD CHANGE MODAL =====
    const passModal = document.getElementById('passModal');
    const passAdminName = document.getElementById('passAdminName');
    const newPassword = document.getElementById('newPassword');
    const togglePass = document.getElementById('togglePass');
    const passError = document.getElementById('passError');
    const passConfirm = document.getElementById('passConfirm');
    let passTargetId = null;

    // Toggle password visibility
    togglePass?.addEventListener('click', function() {
        const type = newPassword.type === 'password' ? 'text' : 'password';
        newPassword.type = type;
        this.classList.toggle('fa-eye');
        this.classList.toggle('fa-eye-slash');
    });

    // Open password modal
    document.querySelectorAll('.change-pass-trigger').forEach(btn => {
        btn.addEventListener('click', function() {
            passTargetId = this.getAttribute('data-id');
            passAdminName.textContent = this.getAttribute('data-name');
            newPassword.value = '';
            passError.style.display = 'none';
            passError.textContent = '';
            passModal.classList.add('active');
            document.body.style.overflow = 'hidden';
            newPassword.focus();
        });
    });

    // Confirm password change
    passConfirm?.addEventListener('click', async function() {
        const pass = newPassword.value.trim();
        
        if (!pass) {
            passError.textContent = 'Password cannot be empty';
            passError.style.display = 'block';
            return;
        }
        if (pass.length < 6) {
            passError.textContent = 'Password must be at least 6 characters';
            passError.style.display = 'block';
            return;
        }

        this.disabled = true;
        this.textContent = 'Updating...';
        passError.style.display = 'none';

        const formData = new FormData();
        formData.append('ajax_set_admin_password', '1');
        formData.append('admin_id', passTargetId);
        formData.append('new_password', pass);

        try {
            const response = await fetch('', { method: 'POST', body: formData });
            const data = await response.json();
            
            if (data.success) {
                passModal.querySelector('.modal-body').innerHTML = `
                    <div style="text-align:center; padding:20px;">
                        <i class="fas fa-check-circle" style="font-size:3rem; color:#22c55e; margin-bottom:15px;"></i>
                        <h3 style="color:#1e293b; margin-bottom:5px;">Success!</h3>
                        <p style="color:#64748b;">${data.msg}</p>
                    </div>`;
                document.querySelector('#passModal .modal-footer').style.display = 'none';
                setTimeout(() => location.reload(), 1500);
            } else {
                passError.textContent = data.msg;
                passError.style.display = 'block';
                this.disabled = false;
                this.textContent = 'Update Password';
            }
        } catch (err) {
            passError.textContent = 'Network error. Please try again.';
            passError.style.display = 'block';
            this.disabled = false;
            this.textContent = 'Update Password';
        }
    });

    // Close password modal
    function closePassModal() {
        passModal.classList.remove('active');
        document.body.style.overflow = '';
        passTargetId = null;
    }
    document.getElementById('passClose')?.addEventListener('click', closePassModal);
    document.getElementById('passCancel')?.addEventListener('click', closePassModal);
    passModal?.addEventListener('click', (e) => { if (e.target === passModal) closePassModal(); });

    // ===== DELETE CONFIRMATION MODAL =====
    const deleteModal = document.getElementById('deleteModal');
    const deleteAdminName = document.getElementById('deleteAdminName');
    const deleteConfirm = document.getElementById('deleteConfirm');
    let deleteTargetId = null;

    // Open delete modal
    document.querySelectorAll('.delete-trigger').forEach(btn => {
        btn.addEventListener('click', function() {
            deleteTargetId = this.getAttribute('data-id');
            deleteAdminName.textContent = this.getAttribute('data-name');
            deleteModal.classList.add('active');
            document.body.style.overflow = 'hidden';
        });
    });

    // Confirm delete via AJAX
    deleteConfirm?.addEventListener('click', async function() {
        this.disabled = true;
        this.textContent = 'Deleting...';

        const formData = new FormData();
        formData.append('ajax_delete_admin', '1');
        formData.append('admin_id', deleteTargetId);

        try {
            const response = await fetch('', { method: 'POST', body: formData });
            const data = await response.json();
            
            if (data.success) {
                deleteModal.querySelector('.modal-body').innerHTML = `
                    <div style="text-align:center; padding:20px;">
                        <i class="fas fa-check-circle" style="font-size:3rem; color:#22c55e; margin-bottom:15px;"></i>
                        <h3 style="color:#1e293b; margin-bottom:5px;">Deleted!</h3>
                        <p style="color:#64748b;">${data.msg}</p>
                    </div>`;
                document.querySelector('#deleteModal .modal-footer').style.display = 'none';
                setTimeout(() => location.reload(), 1500);
            } else {
                alert(data.msg);
                this.disabled = false;
                this.textContent = 'Yes, Delete';
                closeDeleteModal();
            }
        } catch (err) {
            alert('Network error. Please try again.');
            this.disabled = false;
            this.textContent = 'Yes, Delete';
            closeDeleteModal();
        }
    });

    // Close delete modal
    function closeDeleteModal() {
        deleteModal.classList.remove('active');
        document.body.style.overflow = '';
        deleteTargetId = null;
    }
    document.getElementById('deleteClose')?.addEventListener('click', closeDeleteModal);
    document.getElementById('deleteCancel')?.addEventListener('click', closeDeleteModal);
    deleteModal?.addEventListener('click', (e) => { if (e.target === deleteModal) closeDeleteModal(); });
});
</script>

</body>
</html>