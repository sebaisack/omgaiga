<?php
session_start();
include "../component/connect.php";

// ✅ Handle AJAX search requests
if (isset($_GET['ajax_search'])) {
    header('Content-Type: application/json');
    $search = trim($_GET['ajax_search'] ?? '');
    
    if (empty($search)) {
        $stmt = $pdo->prepare("SELECT id, ward_manager_id, first_name, surname, email, region, district, ward, gender, profile_image 
                              FROM wards_managers ORDER BY surname ASC, first_name ASC");
        $stmt->execute();
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        exit;
    }
    
    $stmt = $pdo->prepare("SELECT id, ward_manager_id, first_name, surname, email, region, district, ward, gender, profile_image 
                          FROM wards_managers 
                          WHERE first_name LIKE ? OR surname LIKE ? OR email LIKE ? OR ward_manager_id LIKE ? OR region LIKE ? OR district LIKE ? OR ward LIKE ?
                          ORDER BY surname ASC, first_name ASC");
    $term = "%$search%";
    $stmt->execute([$term, $term, $term, $term, $term, $term, $term]);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

// ✅ AJAX: Upload Profile Image
if (isset($_POST['ajax_upload_image'])) {
    header('Content-Type: application/json');
    $manager_id = $_POST['manager_id'] ?? '';
    
    if (isset($_FILES['upload_image']) && $_FILES['upload_image']['error'] === 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $filename = $_FILES['upload_image']['name'];
        $filetmp = $_FILES['upload_image']['tmp_name'];
        $fileext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if (in_array($fileext, $allowed)) {
            $new_filename = 'wm_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $fileext;
            $upload_dir = __DIR__ . "/../upload_img/";
            $upload_path = $upload_dir . $new_filename;
            
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            
            if (move_uploaded_file($filetmp, $upload_path)) {
                // Delete old image if exists
                $old_stmt = $pdo->prepare("SELECT profile_image FROM wards_managers WHERE id = ?");
                $old_stmt->execute([$manager_id]);
                $old_result = $old_stmt->fetch(PDO::FETCH_ASSOC);
                if ($old_result && !empty($old_result['profile_image'])) {
                    $old_path = $upload_dir . $old_result['profile_image'];
                    if (file_exists($old_path) && $old_result['profile_image'] !== $new_filename) {
                        unlink($old_path);
                    }
                }
                
                $pdo->prepare("UPDATE wards_managers SET profile_image = ? WHERE id = ?")->execute([$new_filename, $manager_id]);
                echo json_encode(['success' => true, 'image' => $new_filename]);
                exit;
            }
        }
    }
    echo json_encode(['success' => false, 'message' => 'Upload failed']);
    exit;
}

// ✅ AJAX: Remove Profile Image
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_remove_image'])) {
    header('Content-Type: application/json');
    $manager_id = $_POST['manager_id'] ?? '';
    
    if (!is_numeric($manager_id)) { 
        echo json_encode(['success' => false, 'msg' => 'Invalid ID']); 
        exit; 
    }
    
    try {
        // Get current image filename
        $stmt = $pdo->prepare("SELECT profile_image FROM wards_managers WHERE id = ?");
        $stmt->execute([$manager_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result && !empty($result['profile_image'])) {
            $image_path = __DIR__ . "/../upload_img/" . $result['profile_image'];
            
            // Delete file if exists
            if (file_exists($image_path)) {
                unlink($image_path);
            }
            
            // Clear database field
            $pdo->prepare("UPDATE wards_managers SET profile_image = NULL WHERE id = ?")
                ->execute([$manager_id]);
            
            echo json_encode(['success' => true, 'msg' => 'Profile image removed']);
        } else {
            echo json_encode(['success' => false, 'msg' => 'No image to remove']);
        }
    } catch (PDOException $e) {
        error_log("Remove Image Error: " . $e->getMessage());
        echo json_encode(['success' => false, 'msg' => 'Failed to remove image']);
    }
    exit;
}

// ✅ AJAX: Reset Password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_reset_password'])) {
    header('Content-Type: application/json');
    $manager_id = $_POST['manager_id'] ?? '';
    $new_password = trim($_POST['new_password'] ?? '');
    
    if (!is_numeric($manager_id)) { echo json_encode(['success' => false, 'msg' => 'Invalid ID']); exit; }
    if (empty($new_password)) { echo json_encode(['success' => false, 'msg' => 'Password cannot be empty']); exit; }
    if (strlen($new_password) < 6) { echo json_encode(['success' => false, 'msg' => 'Min 6 characters']); exit; }
    
    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE wards_managers SET password = ? WHERE id = ?");
    $stmt->execute([$hashed, $manager_id]);
    
    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => true, 'msg' => 'Password updated']);
    } else {
        echo json_encode(['success' => false, 'msg' => 'Failed to update']);
    }
    exit;
}

$message = [];

// 🔐 Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'super_admin') {
    header("Location: ../login/unified_login.php?role=super_admin");
    exit;
}

/* ===============================
   ADD OR UPDATE WARD MANAGER
   =============================== */
if (isset($_POST['submit'])) {
    $wm_id        = (int)($_POST['wm_id'] ?? 0);
    $first_name   = trim($_POST['first_name'] ?? '');
    $middle_name  = trim($_POST['middle_name'] ?? '');
    $surname      = trim($_POST['surname'] ?? '');
    $gender       = trim($_POST['gender'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $region       = trim($_POST['region'] ?? '');
    $district     = trim($_POST['district'] ?? '');
    $ward         = trim($_POST['ward'] ?? '');

    if (empty($first_name) || empty($surname) || empty($gender) || empty($email) || empty($region) || empty($district) || empty($ward)) {
        $message[] = "All fields are required!";
    } 
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message[] = "Please enter a valid email address!";
    }
    else {
        try {
            // Check for duplicate email
            if ($wm_id > 0) {
                $check_email = $pdo->prepare("SELECT id FROM wards_managers WHERE email = ? AND id != ?");
                $check_email->execute([$email, $wm_id]);
            } else {
                $check_email = $pdo->prepare("SELECT id FROM wards_managers WHERE email = ?");
                $check_email->execute([$email]);
            }
            
            if ($check_email->rowCount() > 0) {
                $message[] = "This email is already registered to another ward manager!";
            } else {
                if ($wm_id == 0) {
                    // Generate unique Ward Manager ID: WM-00001
                    $last = $pdo->query("SELECT ward_manager_id FROM wards_managers ORDER BY id DESC LIMIT 1")->fetchColumn();
                    $num = $last ? (int)str_replace('WM-', '', $last) + 1 : 1;
                    $ward_manager_id = 'WM-' . str_pad($num, 5, '0', STR_PAD_LEFT);

                    // Generate unique username: wm_surname or wm_surname1, wm_surname2...
                    $base_username = 'wm_' . strtolower(preg_replace('/[^a-z]/i', '', $surname));
                    $username = $base_username;
                    $counter = 1;
                    while (true) {
                        $check = $pdo->prepare("SELECT id FROM wards_managers WHERE username = ?");
                        $check->execute([$username]);
                        if ($check->rowCount() == 0) break;
                        $username = $base_username . $counter++;
                    }

                    // Generate secure random password
                    $random_num = rand(1000, 9999);
                    $password_plain = ucfirst(strtolower(preg_replace('/[^a-z]/i', '', $surname))) . $random_num . "!";
                    $password_hashed = password_hash($password_plain, PASSWORD_DEFAULT);

                    $insert = $pdo->prepare("
                        INSERT INTO wards_managers 
                        (ward_manager_id, first_name, middle_name, surname, gender, email, username, password, region, district, ward)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    
                    $insert->execute([
                        $ward_manager_id, $first_name, $middle_name, $surname, $gender,
                        $email, $username, $password_hashed, $region, $district, $ward
                    ]);
                    
                    $message[] = "
                        <div style='text-align:center;color:#27ae60;font-weight:600;'>
                            ✅ New Ward Manager ADDED successfully!<br><br>
                            <span style='font-size:0.9rem;font-weight:normal;color:#555;'>
                                Username: <strong style='color:#2980b9;'>$username</strong><br>
                                Password: <strong style='color:#e74c3c;'>$password_plain</strong><br>
                                <em style='display:block;margin-top:8px;font-size:0.85rem;'>
                                    ⚠️ Save these credentials - password won't be shown again!
                                </em>
                            </span>
                        </div>
                    ";
                } else {
                    // Update existing manager
                    $update = $pdo->prepare("
                        UPDATE wards_managers 
                        SET first_name = ?, middle_name = ?, surname = ?, gender = ?, 
                            email = ?, region = ?, district = ?, ward = ?
                        WHERE id = ?
                    ");
                    
                    $update->execute([
                        $first_name, $middle_name, $surname, $gender,
                        $email, $region, $district, $ward, $wm_id
                    ]);
                    
                    $message[] = "<div style='text-align:center;color:#27ae60;font-weight:600;'>
                                    ✅ Ward Manager updated successfully!
                                  </div>";
                }
            }
        } catch (PDOException $e) {
            $message[] = "Error: " . htmlspecialchars($e->getMessage());
            error_log("Database error in wards_managers: " . $e->getMessage());
        }
    }
}

/* ===============================
   FETCH MANAGER FOR EDIT
   =============================== */
$manager = null;
$edit_id = (int)($_GET['edit_id'] ?? 0);

if ($edit_id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM wards_managers WHERE id = ?");
    $stmt->execute([$edit_id]);
    $manager = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$manager) {
        $message[] = "Ward Manager not found!";
    }
}

/* ===============================
   FETCH ALL MANAGERS FOR INITIAL LOAD
   =============================== */
$managers = [];
$search = trim($_GET['search'] ?? '');

$query = "SELECT id, ward_manager_id, first_name, surname, email, region, district, ward, gender, created_at, profile_image 
          FROM wards_managers";
$params = [];

if (!empty($search)) {
    $query .= " WHERE first_name LIKE ? OR surname LIKE ? OR email LIKE ? OR ward_manager_id LIKE ? OR region LIKE ? OR district LIKE ? OR ward LIKE ?";
    $params = ["%$search%", "%$search%", "%$search%", "%$search%", "%$search%", "%$search%", "%$search%"];
}

$query .= " ORDER BY surname ASC, first_name ASC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$managers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_count = $pdo->query("SELECT COUNT(*) FROM wards_managers")->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Ward Managers</title>
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    
    <style>
/* ===== PAGE TITLE ===== */
.title { font-size: 2rem; color: #000; margin: 40px 0 10px; font-weight: 600; letter-spacing: 1px; position: relative; padding-bottom: 12px; display: block; width: 100%; transition: margin-left 0.3s ease; }
.title::after { content: ''; position: absolute; bottom: 0; left: 0; width: 100%; height: 1px; background: #000; border-radius: 2px; }
.page-title { font-size: 2rem; color: #000; margin: 40px 0 8px; font-weight: 600; letter-spacing: 1px; transition: margin-left 0.3s ease; }
.page-subtitle { color: #64748b; font-size: 1rem; margin: 0 0 25px; transition: margin-left 0.3s ease; }

/* ===== ACTIONS BAR ===== */
.actions-bar { max-width: 1200px; margin: 0 auto 20px; display: flex; justify-content: space-between; align-items: center; gap: 15px; flex-wrap: wrap; transition: margin-left 0.3s ease; }
.search-box { position: relative; display: flex; align-items: center; flex: 1; max-width: 320px; }
.search-box i { position: absolute; left: 14px; color: #94a3b8; z-index: 2; pointer-events: none; }
.search-box #liveSearch { width: 100%; padding: 10px 16px 10px 40px; border: 2px solid #e2e8f0; border-radius: 8px; font-size: 0.95rem; outline: none; transition: border-color 0.2s, box-shadow 0.2s; background: white; }
.search-box #liveSearch:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15); }
.search-loading { position: absolute; right: 12px; color: #3b82f6; display: none; }
.search-loading i { position: static; left: auto; }
.action-buttons { display: flex; align-items: center; gap: 12px; }
.search-count { font-size: 0.9rem; color: #64748b; font-weight: 500; }
.btn-add-manager { display: inline-flex; align-items: center; gap: 6px; padding: 10px 18px; background: linear-gradient(135deg, #3b82f6, #1e40af); color: white; border: none; border-radius: 8px; font-size: 0.95rem; font-weight: 500; cursor: pointer; transition: transform 0.2s, box-shadow 0.2s; }
.btn-add-manager:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(59, 130, 246, 0.4); }

/* ===== MESSAGE ALERTS ===== */
.message { max-width: 1200px; margin: 0 auto 20px; padding: 14px 20px; border-left: 4px solid; border-radius: 6px; font-weight: 500; animation: slideIn 0.3s ease; transition: margin-left 0.3s ease; line-height: 1.5; }
.message.success { background: #d4edda; color: #155724; border-color: #28a745; }
.message.error { background: #f8d7da; color: #721c24; border-color: #dc3545; }
@keyframes slideIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }

/* ===== TABLE ===== */
.table-container { max-width: 1200px; margin: 0 auto 40px; background: white; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); overflow-x: auto; -webkit-overflow-scrolling: touch; transition: margin-left 0.3s ease; }
.managers-table { width: 100%; border-collapse: collapse; font-size: 0.9rem; min-width: 1300px; }
.managers-table thead { background: linear-gradient(135deg, #3b82f6, #1e40af); color: white; position: sticky; top: 0; z-index: 5; }
.managers-table thead th { padding: 14px 12px; text-align: left; font-weight: 600; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.5px; white-space: nowrap; }
.managers-table tbody tr { border-bottom: 1px solid #e2e8f0; transition: background 0.2s; }
.managers-table tbody tr:hover { background: #f8fafc; }
.managers-table tbody tr:nth-child(even) { background: #fafafa; }
.managers-table tbody tr.hidden { display: none; }
.managers-table tbody td { padding: 12px; color: #334155; vertical-align: middle; white-space: nowrap; }
.col-id { width: 100px; } .col-name { min-width: 180px; } .col-email { min-width: 200px; word-break: break-all; }
.col-location { min-width: 220px; } .col-ward { min-width: 150px; } .col-gender { width: 90px; text-align: center; }
.col-photo { width: 70px; text-align: center; } .col-pass { width: 70px; text-align: center; }
.col-actions { width: 140px; text-align: center; }
.empty-state { text-align: center; padding: 50px 20px; color: #64748b; }
.empty-state i { font-size: 3rem; color: #cbd5e1; margin-bottom: 12px; }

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
.modal { position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0, 0, 0, 0.5); display: flex; align-items: center; justify-content: center; z-index: 2000; opacity: 0; visibility: hidden; transition: opacity 0.3s ease, visibility 0.3s ease; padding: 20px; }
.modal.active { opacity: 1; visibility: visible; }
.modal-content { background: white; border-radius: 12px; max-width: 550px; width: 100%; max-height: 90vh; overflow-y: auto; box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2); transform: translateY(-20px); transition: transform 0.3s ease; }
.modal.active .modal-content { transform: translateY(0); }
.modal-header { padding: 18px 24px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; background: white; z-index: 10; border-radius: 12px 12px 0 0; }
.modal-header h2 { margin: 0; font-size: 1.2rem; color: #1e293b; display: flex; align-items: center; gap: 10px; }
.modal-close { background: none; border: none; font-size: 1.8rem; color: #64748b; cursor: pointer; padding: 4px 8px; border-radius: 4px; line-height: 1; transition: color 0.2s, background 0.2s; }
.modal-close:hover { color: #ef4444; background: #fee2e2; }
.modal-body { padding: 24px; }
.form-group { margin-bottom: 18px; }
.form-group label { display: block; font-weight: 600; color: #334155; font-size: 0.95rem; margin-bottom: 6px; }
.form-group .required { color: #dc2626; font-weight: 700; }
.form-group input[type="text"], .form-group input[type="email"], .form-group select { width: 100%; padding: 12px 14px; border: 2px solid #e2e8f0; border-radius: 8px; font-size: 1rem; color: #334155; background: #f8fafc; transition: border-color 0.2s, box-shadow 0.2s; box-sizing: border-box; }
.form-group input:focus, .form-group select:focus { outline: none; border-color: #3b82f6; background: white; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15); }
.gender-options { display: flex; gap: 20px; margin-top: 8px; }
.gender-options label { display: flex; align-items: center; gap: 6px; font-weight: 400; color: #334155; cursor: pointer; }
.gender-options input[type="radio"] { width: auto; margin: 0; }
.btn-submit { width: 100%; padding: 14px 28px; background: linear-gradient(135deg, #3b82f6, #1e40af); color: white; border: none; border-radius: 8px; font-size: 1rem; font-weight: 600; cursor: pointer; transition: transform 0.2s, box-shadow 0.2s; margin-top: 10px; display: flex; align-items: center; justify-content: center; gap: 8px; }
.btn-submit:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(59, 130, 246, 0.4); }

/* ===== DELETE MODAL ===== */
.delete-modal .modal-header { background: #fef2f2; border-bottom-color: #fecaca; }
.delete-modal .modal-header h2 { color: #991b1b; }
.delete-modal .modal-header i { color: #ef4444; }
.delete-modal .manager-name { font-weight: 600; color: #1e293b; padding: 12px 16px; background: #f1f5f9; border-radius: 6px; margin: 10px 0; text-align: center; }
.delete-modal .warning-text { color: #dc2626; font-weight: 500; margin-top: 12px; }
.delete-modal .modal-footer { padding: 16px 24px 24px; display: flex; justify-content: flex-end; gap: 12px; border-top: 1px solid #e2e8f0; }
.btn-cancel, .btn-confirm { padding: 10px 20px; border: none; border-radius: 6px; font-size: 0.95rem; font-weight: 500; cursor: pointer; transition: all 0.2s; }
.btn-cancel { background: #e2e8f0; color: #334155; } .btn-cancel:hover { background: #cbd5e1; }
.btn-confirm { background: #ef4444; color: white; } .btn-confirm:hover { background: #dc2626; transform: translateY(-2px); }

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
.new-pass-box { background: #f0f4ff; border: 2px solid #6366f1; border-radius: 10px; padding: 12px; display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-top: 15px; }
.new-pass-text { font-family: monospace; font-size: 1.1rem; color: #1e293b; font-weight: 600; letter-spacing: 1px; word-break: break-all; }
.copy-btn { background: #22c55e; color: white; border: none; padding: 8px 12px; border-radius: 6px; font-size: 0.85rem; font-weight: 500; cursor: pointer; transition: all 0.2s; white-space: nowrap; }
.copy-btn:hover { background: #16a34a; } .copy-btn.copied { background: #0ea5e9; }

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
.sidebar-overlay { display: none; position: fixed; top: 65px; left: 0; right: 0; bottom: 0; background: rgba(0, 0, 0, 0.4); z-index: 999; }
body.sidebar-open .sidebar-overlay { display: block; }
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
.sidebar { position: fixed; top: 80px; left: -280px; width: 280px; height: calc(100vh - 65px); background: white; box-shadow: 2px 0 10px rgba(0,0,0,0.1); z-index: 1000; transition: left 0.3s ease; overflow-y: auto; padding: 20px 0; }
.sidebar.active { left: 0; }
@media (min-width: 993px) { body.sidebar-open .title, body.sidebar-open .page-subtitle, body.sidebar-open .actions-bar, body.sidebar-open .message, body.sidebar-open .table-container { margin-left: calc(280px + 2rem); } }
@media (max-width: 992px) { .navbar h1 { display: none !important; } .title, .page-subtitle, .actions-bar, .message, .table-container { margin-left: 0 !important; } .actions-bar { flex-direction: column; align-items: stretch; margin: 0 15px 20px; } .search-box { max-width: 100%; } .action-buttons { justify-content: center; } .table-container { margin: 0 15px 30px !important; border-radius: 8px; } .managers-table { min-width: 1300px; } .managers-table thead th, .managers-table tbody td { padding: 10px 8px; font-size: 0.85rem; } .title { font-size: 1.4rem; margin: 30px 15px 8px; } .page-subtitle { margin: 0 15px 25px; font-size: 0.95rem; } .modal-content { margin: 10px; max-height: calc(100vh - 40px); } .modal-header, .modal-body { padding: 18px; } .gender-options { flex-direction: column; gap: 10px; } .btn-cancel, .btn-confirm { flex: 1; } .profile-thumb, .add-photo-btn, .btn-edit, .btn-delete, .btn-pass { width: 38px; height: 38px; } }
@media (max-width: 480px) { .title { font-size: 1.2rem; margin: 25px 15px 8px; } .search-box #liveSearch { font-size: 0.9rem; padding: 9px 14px 9px 36px; } .btn-add-manager { width: 100%; justify-content: center; padding: 12px 20px; } .managers-table thead th, .managers-table tbody td { padding: 8px 6px; font-size: 0.8rem; } .col-actions { width: 110px; } .btn-edit, .btn-delete, .btn-pass { width: 32px; height: 32px; } .profile-thumb, .add-photo-btn { width: 32px; height: 32px; } .new-pass-box { flex-direction: column; text-align: center; } .copy-btn { width: 100%; margin-top: 8px; } }

/* ===== ACCESSIBILITY ===== */
#liveSearch:focus-visible, .btn-add-manager:focus-visible, .btn-edit:focus-visible, .btn-delete:focus-visible, .btn-pass:focus-visible, .modal-close:focus-visible, .btn-cancel:focus-visible, .btn-confirm:focus-visible, .btn-submit:focus-visible, .form-group input:focus-visible, .form-group select:focus-visible { outline: 2px solid #3b82f6; outline-offset: 2px; }
@media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: 0.01ms !important; transition-duration: 0.01ms !important; } }
@media print { .navbar, .sidebar, .menu-toggle, .btn-edit, .btn-delete, .btn-pass, .btn-add-manager, .search-box, .action-buttons { display: none !important; } .table-container { margin: 0 !important; box-shadow: none; max-width: 100%; overflow: visible; } .managers-table { font-size: 0.75rem; min-width: auto; } .managers-table thead { background: #333 !important; color: white !important; position: static; } .managers-table tbody tr:nth-child(even) { background: none; } .modal { display: none !important; } }
.form-group select { appearance: none; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 12px center; background-size: 16px; padding-right: 36px; }
input::placeholder, #liveSearch::placeholder { color: #94a3b8; font-style: italic; }
input:disabled, select:disabled { background: #f1f5f9; color: #94a3b8; cursor: not-allowed; }
    </style>
</head>
<body>

<?php include 'super_admin_header.php'; ?>

<h1 class="title">Ward Managers</h1>
<p class="page-subtitle">Register and manage ward-level administrators across Tanzania's regions, districts, and wards.</p>

<!-- 🔍 Search & Actions Bar -->
<div class="actions-bar">
    <div class="search-box">
        <i class="fas fa-search"></i>
        <form method="GET" id="searchForm" style="display:flex; align-items:center; width:100%;">
            <input type="text" name="search" id="liveSearch" placeholder="Search by name, email, ward..." value="<?= htmlspecialchars($search) ?>" autocomplete="off">
            <button type="submit" style="display:none;"><i class="fas fa-search"></i></button>
        </form>
        <span class="search-loading" id="searchLoading"><i class="fas fa-spinner fa-spin"></i></span>
    </div>
    <div class="action-buttons">
        <button class="btn-add-manager" onclick="openModal()">
            <i class="fas fa-plus"></i> <span class="btn-text">Add Ward Manager</span>
        </button>
    </div>
</div>

<?php foreach ($message as $msg): ?>
    <div class="message <?= strpos($msg, '✅') !== false ? 'success' : 'error' ?>">
        <?= $msg ?>
    </div>
<?php endforeach; ?>

<!-- 📋 Ward Managers Table -->
<div class="table-container">
    <table class="managers-table">
        <thead>
            <tr>
                <th class="col-id">ID</th>
                <th class="col-name">Name</th>
                <th class="col-email">Email</th>
                <th class="col-photo">Photo</th>
                <th class="col-location">Region / District</th>
                <th class="col-ward">Ward</th>
                <th class="col-gender">Gender</th>
                <th class="col-pass">Reset Pass</th>
                <th class="col-actions">Actions</th>
            </tr>
        </thead>
        <tbody id="managersTableBody">
            <?php if (!empty($managers)): ?>
                <?php foreach ($managers as $m): 
                    $initials = empty($m['profile_image']) ? strtoupper(substr(trim($m['first_name']), 0, 1) . (str_contains($m['surname'], ' ') ? trim(explode(' ', $m['surname'])[1][0] ?? '') : '')) : '';
                ?>
                    <tr>
                        <td class="col-id"><?= htmlspecialchars($m['ward_manager_id']) ?></td>
                        <td class="col-name"><?= htmlspecialchars($m['first_name'] . ' ' . $m['surname']) ?></td>
                        <td class="col-email"><?= htmlspecialchars($m['email']) ?></td>
                        
                        <!-- Photo Cell with Change/Remove Options -->
                        <td class="col-photo" style="text-align: center; position: relative;">
                            <?php if(!empty($m['profile_image']) && file_exists("../upload_img/" . $m['profile_image'])): ?>
                                <img src="../upload_img/<?= htmlspecialchars($m['profile_image']); ?>" alt="Photo" class="profile-thumb" data-zoom-src="../upload_img/<?= htmlspecialchars($m['profile_image']); ?>" title="Click to zoom">
                                <!-- Action buttons overlay -->
                                <div style="position:absolute; top:2px; right:2px; display:flex; gap:3px; opacity:0; transition:opacity 0.2s;" class="photo-actions" data-id="<?= (int)$m['id'] ?>">
                                    <button class="btn-edit change-photo-btn" style="width:24px;height:24px;font-size:0.7rem;padding:0;" title="Change photo" data-id="<?= (int)$m['id'] ?>" data-name="<?= htmlspecialchars($m['first_name']) ?>"><i class="fas fa-pencil-alt"></i></button>
                                    <button class="btn-delete remove-photo-btn" style="width:24px;height:24px;font-size:0.7rem;padding:0;" title="Remove photo" data-id="<?= (int)$m['id'] ?>" data-name="<?= htmlspecialchars($m['first_name']) ?>"><i class="fas fa-times"></i></button>
                                </div>
                                <style>.profile-thumb:hover + .photo-actions, .photo-actions:hover { opacity: 1; }</style>
                            <?php else: ?>
                                <div class="add-photo-btn" data-id="<?= (int)$m['id'] ?>" data-name="<?= htmlspecialchars($m['first_name']) ?>" title="Add photo"><i class="fas fa-plus"></i></div>
                            <?php endif; ?>
                        </td>
                        
                        <td class="col-location"><?= htmlspecialchars($m['region']) ?> / <?= htmlspecialchars($m['district']) ?></td>
                        <td class="col-ward"><?= htmlspecialchars($m['ward']) ?></td>
                        <td class="col-gender"><?= htmlspecialchars($m['gender']) ?></td>
                        
                        <!-- Reset Password Cell -->
                        <td class="col-pass" style="text-align: center;">
                            <button class="btn-pass reset-pass-trigger" data-id="<?= (int)$m['id'] ?>" data-name="<?= htmlspecialchars($m['first_name']) ?>" title="Reset Password">
                                <i class="fas fa-key"></i>
                            </button>
                        </td>
                        
                        <td class="col-actions">
                            <button class="btn-edit" onclick="openModal(<?= htmlspecialchars(json_encode($m, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">
                                <i class="fas fa-edit"></i> <span class="btn-text"></span>
                            </button>
                            <button class="btn-delete" data-delete-id="<?= (int)$m['id'] ?>" data-delete-name="<?= htmlspecialchars($m['first_name']) ?>">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="9" class="empty-state">
                        <i class="fas fa-users-slash"></i><br><br>
                        <strong>No ward managers found</strong><br>
                        <?= !empty($search) ? 'Try a different search term.' : 'Click "Add Ward Manager" to create your first ward administrator.' ?>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- ✏️ Add/Edit Modal -->
<div class="modal" id="editModal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="modalTitle"><i class="fas fa-user-plus"></i> Add Ward Manager</h2>
            <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" id="editForm">
                <input type="hidden" name="wm_id" id="edit_wm_id">
                <div class="form-group"><label>First Name <span class="required">*</span></label><input type="text" name="first_name" id="edit_first_name" required></div>
                <div class="form-group"><label>Middle Name</label><input type="text" name="middle_name" id="edit_middle_name"></div>
                <div class="form-group"><label>Surname <span class="required">*</span></label><input type="text" name="surname" id="edit_surname" required></div>
                <div class="form-group">
                    <label>Gender <span class="required">*</span></label>
                    <div class="gender-options">
                        <label><input type="radio" name="gender" value="Male" id="gender_male" required> Male</label>
                        <label><input type="radio" name="gender" value="Female" id="gender_female" required> Female</label>
                        <label><input type="radio" name="gender" value="Other" id="gender_other" required> Other</label>
                    </div>
                </div>
                <div class="form-group"><label>Email Address <span class="required">*</span></label><input type="email" name="email" id="edit_email" required></div>
                <div class="form-group">
                    <label>Region <span class="required">*</span></label>
                    <select name="region" id="edit_region" required onchange="loadDistricts()">
                        <option value="">Select Region</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>District <span class="required">*</span></label>
                    <select name="district" id="edit_district" required onchange="loadWards()">
                        <option value="">Select District</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Ward <span class="required">*</span></label>
                    <select name="ward" id="edit_ward" required>
                        <option value="">Select Ward</option>
                    </select>
                </div>
                <button type="submit" name="submit" class="btn-submit" id="submitBtn">
                    <i class="fas fa-user-plus"></i> <span id="btnText">Add Ward Manager</span>
                </button>
            </form>
        </div>
    </div>
</div>

<!-- 🔔 DELETE CONFIRMATION MODAL -->
<div class="modal delete-modal" id="deleteModal" role="dialog" aria-modal="true" aria-hidden="true">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-exclamation-triangle"></i> Confirm Deletion</h2>
            <button class="modal-close" id="deleteModalClose" aria-label="Close">&times;</button>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to delete this Ward Manager?</p>
            <div class="manager-name" id="deleteManagerName">Manager Name</div>
            <p class="warning-text">⚠️ This action cannot be undone.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn-cancel" id="deleteModalCancel">Cancel</button>
            <button type="button" class="btn-confirm" id="deleteModalConfirm">Yes, Delete</button>
        </div>
    </div>
</div>

<!-- 🔑 PASSWORD RESET MODAL -->
<div class="modal" id="passResetModal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-key" style="color:#8b5cf6;"></i> Reset Password</h2>
            <button class="modal-close" id="passClose">&times;</button>
        </div>
        <div class="modal-body" id="passModalBody">
            <p>Enter a new password for <strong id="passManagerName"></strong>:</p>
            <div class="pass-input-wrapper">
                <input type="password" id="newPasswordInput" placeholder="Type new password..." minlength="6">
                <i class="fas fa-eye toggle-pass" id="toggleNewPass" title="Show/Hide Password"></i>
            </div>
            <p class="pass-error" id="passError"></p>
            <p style="color: #64748b; font-size: 0.8rem; margin-top: 5px;">Minimum 6 characters.</p>
        </div>
        <div class="modal-footer" id="passModalFooter">
            <button class="btn-cancel" id="passCancel">Cancel</button>
            <button class="btn-confirm" id="passConfirm" style="background:linear-gradient(135deg,#8b5cf6,#7c3aed);">Set Password</button>
        </div>
    </div>
</div>

<!-- 📤 UPLOAD MODAL -->
<div class="modal" id="uploadModal">
    <div class="upload-modal-content">
        <div style="display:flex; justify-content:space-between; margin-bottom:15px;">
            <h4 style="margin:0;">Add Profile Photo</h4>
            <button style="background:none; border:none; font-size:1.3rem; cursor:pointer;" id="uploadClose">&times;</button>
        </div>
        <p id="uploadManagerName" style="color:#64748b; font-size:0.9rem; margin:0 0 15px;"></p>
        <div class="upload-drop-zone" id="dropZone"><i class="fas fa-cloud-upload-alt" style="font-size:2rem; color:#94a3b8;"></i><p style="margin:5px 0;"><strong>Click or drag image here</strong></p><small style="color:#94a3b8;">JPG, PNG, GIF • Max 5MB</small><input type="file" class="upload-file-input" id="fileInput" accept="image/jpeg, image/jpg, image/png, image/gif"></div>
        <div class="upload-preview" id="previewContainer"><img id="previewImg" src="" alt="Preview"></div>
        <div class="upload-actions"><button class="upload-cancel-btn" id="uploadCancel">Cancel</button><button class="upload-submit" id="uploadSubmit" disabled>Upload</button></div>
        <div class="upload-status" id="uploadStatus"></div>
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

<!-- 🗑️ REMOVE IMAGE CONFIRMATION MODAL -->
<div class="modal delete-modal" id="removeImageModal" role="dialog" aria-modal="true" aria-hidden="true">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-exclamation-triangle"></i> Remove Profile Photo</h2>
            <button class="modal-close" id="removeImageModalClose" aria-label="Close">&times;</button>
        </div>
        <div class="modal-body">
            <p>Are you sure you want to remove the profile photo for <strong id="removeImageName">Manager Name</strong>?</p>
            <p class="warning-text">⚠️ This action cannot be undone.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn-cancel" id="removeImageModalCancel">Cancel</button>
            <button type="button" class="btn-confirm" id="removeImageModalConfirm" style="background:linear-gradient(135deg,#ef4444,#dc2626);">Yes, Remove</button>
        </div>
    </div>
</div>

<script>
// ✅ Full Tanzania Regions, Districts & Wards Data
const tanzaniaData = {
    "Arusha": {
        "Arusha City": ["Baraa", "Daraja Mbili", "Elerai", "Engutoto", "Kati", "Kaloleni", "Kimandolu", "Lemara", "Levolosi", "Moshono", "Ngarenaro", "Olasiti", "Oloirien", "Sekei", "Sokon II", "Sombetini", "Terrat", "Themi", "Unga Limited"],
        "Arusha District": ["Bwawani", "Duka Bovu", "Ilboru", "Karamati", "Kimnyaki", "Kiserian", "Lagari", "Lemanyata", "Mlangarini", "Moivo", "Moshono", "Mukulat", "Ngaramtoni", "Oldonyosambu", "Olkung'wado", "Oltoroto", "Oltrumet", "Olorien", "Pilikilyani", "Sambasha", "Shisongoro", "Sokon I", "Terat", "Tengeru", "USA River", "Uwiro", "Yusufi"],
        "Karatu": ["Baray", "Buger", "Daa", "Endabash", "Endamaghang", "Endamarariek", "Ganako", "Kansay", "Karatu", "Mang'ola", "Mbulumbulu", "Oldean", "Qurus", "Rhotia"],
        "Longido": ["Elang'ata Dapash", "Engarenaibor", "Engikaret", "Gelai Lumbwa", "Gelai Meirugoi", "Iloirienito", "Kamwanga", "Kitumbeine", "Longido", "Matale", "Mundarara", "Namanga", "Ngeriani", "Olmolog", "Orbomba", "Sinoki", "Tingatinga"],
        "Meru": ["Akheri", "Kikatiti", "Kikwe", "King'ori", "Leguruki", "Maji ya Chai", "Makiba", "Maroroni", "Mbuguni", "Ngarenanyuki", "Nkoanrua", "Nkoaranga", "Nkoarisambu", "Poli", "Seela Sing'isi", "Songoro", "Usa River"],
        "Monduli": ["Engaruka", "Engutoto", "Esilalei", "Lashaine", "Lemooti", "Lepurko", "Lolkisale", "Majengo", "Makuyuni", "Meserani", "Mfereji", "Migungani", "Moita", "Monduli Juu", "Monduli Mjini", "Mswakini", "Mto wa Mbu", "Naalarami", "Selela", "Sepeko"],
        "Ngorongoro": ["Alailelai", "Arash", "Digodigo", "Enduleni", "Enguserosambu", "Kakesio", "Maalon", "Malambo", "Misigiyo", "Nainokanoka", "Naiyobi", "Ngorongoro", "Oldonyo-Sambu", "Olbalbal", "Oloipiri", "Oloirien", "Ololosokwan", "Orgosorok", "Pinyinyi", "Sale", "Samunge", "Soit Sambu", "Engutoto", "Eyasi", "Gelai Lumbwa", "Gelai Meirugoi", "Kimokouwa", "Magaiduru"]
    },
    "Dar es Salaam": {
        "Ilala": ["Bonyokwa", "Buguruni", "Buyuni", "Chanika", "Gerezani", "Gongolamboto", "Ilala", "Jangwani", "Kariakoo", "Kimanga", "Kinyerezi", "Kipawa", "Kipunguni", "Kisukuru", "Kisutu", "Kitunda", "Kivukoni", "Kivule", "Kiwalani", "Liwiti", "Majohe", "Mchafukoge", "Mchikichini", "Minazi Mirefu", "Mnyamani", "Msongola", "Mzinga", "Pugu", "Pugu Station", "Segerea", "Tabata", "Ukonga", "Upanga East", "Upanga West", "Vingunguti"],
        "Kinondoni": ["Bunju", "Hananasif", "Kawe", "Kigogo", "Kijitonyama", "Kinondoni", "Kunduchi", "Mabwepande", "Magomeni", "Makongo", "Makumbusho", "Mbezi Juu", "Mbweni", "Mikocheni", "Msasani", "Mwananyamala", "Mzimuni", "Ndugumbi", "Tandale", "Wazo"],
        "Temeke": ["Azimio", "Buza", "Chamazi", "Chang'ombe", "Charambe", "Keko", "Kiburugwa", "Kijichi", "Kilakala", "Kurasini", "Makangarawe", "Mbagala", "Mbagala Kuu", "Mianzini", "Miburani", "Mtoni", "Sandali", "Tandika", "Temeke", "Toangoma"],
        "Ubungo": ["Goba", "Kibamba", "Kimara", "Kwembe", "Mabibo", "Makuburi", "Makurumla", "Manzese", "Mbezi", "Mburahati", "Msigani", "Saranga", "Sinza", "Ubungo"],
        "Kigamboni": ["Kibada", "Kigamboni", "Kimbiji", "Kisarawe II", "Mjimwema", "Somangila", "Tungi", "Vijibweni"]
    },
    "Dodoma": {
        "Dodoma City": ["Chahwa", "Chamwino", "Chang'ombe", "Chigongwe", "Chitemo", "Chiwondo", "Dodoma Makulu", "Hazina", "Hombolo Bwawani", "Hombolo Makulu", "Ihumwa", "Ipagala", "Ipala", "Iyumbu", "Kikombol", "Kikuyu Kaskazini", "Kikuyu Kusini", "Kilimani", "Kiwanja cha Ndege", "Kizota", "Madukani", "Majengo", "Makole", "Makutupora", "Mbabala", "Mbalawala", "Mkonze", "Mnadani", "Mpunguzi", "Msalato", "Mtumba", "Nala", "Ng'ambwa", "Nkuhungu", "Nkurumah", "Nzuguni", "Tambukareli", "Uhuru", "Viwandani", "Zuzu"],
        "Bahi": ["Bahi", "Babayu", "Chali", "Chikola", "Chipanga", "Chitemo", "Ibihwa", "Ibugule", "Idibiitanyo", "Ighee", "Ilindi", "Kigwe", "Lamaiti", "Makanda", "Mpalanga", "Mpamantwa", "Msisi", "Mtitaa", "Mundemu", "Mwitikira", "Nondwa", "Zanka"],
        "Chamwino": ["Buigiri", "Chalinze", "Chamwino", "Chiboli", "Dabalo", "Fufu", "Handali", "Haneti", "Huzi", "Idifu", "Igandu", "Ikowa", "Iringa Mvumi", "Itiso", "Loje", "Majeleko", "Makang'wa", "Manchali", "Manda", "Manzase", "Membe", "Mlowa Bwawani", "Mvumi Makulu", "Mvumi Mission", "Muungano", "Mpwayungu", "Msamalo", "Msanga", "Mtitaa", "Nghambaku", "Nhigindi", "Nunduma", "Segala", "Rudi", "Zajilwa", "Zanka"],
        "Chemba": ["Babayu", "Chandama", "Chemba", "Churuku", "Dalai", "Farkwa", "Goima", "Gwandi", "Jangalo", "Kidoka", "Kimaha", "Kinyamsindo", "Kwamtoro", "Lahoda", "Lalta", "Makorongo", "Mondo", "Mpendo", "Mrijo", "Msaada", "Ovada", "Paranga", "Sanzawa", "Songoro", "Soya", "Tumbakose"],
        "Kondoa": ["Bereko", "Bolisa", "Bumbuta", "Busi", "Changaa", "Chemchem", "Haubi", "Hondomairo", "Itaswi", "Itololo", "Kalamba", "Keikei", "Kikilo", "Kikore", "Kilimani", "Kingale", "Kinyasi", "Kisese", "Kolo", "Kondoa Mjini", "Kwadelo", "Masange", "Mnenia", "Pahi", "Salanka", "Serya", "Soera", "Thawi"],
        "Kondoa Town Council": ["Bolisa", "Chemchem", "Kilimani", "Kingale", "Kolo", "Kondoa Mjini", "Serya", "Suruke"],
        "Mpwapwa": ["Berege", "Chipogoro", "Chitemo", "Chunyu", "Galigali", "Godegode", "Gulwe", "Ipera", "Iwondo", "Kibakwe", "Kimagai", "Kingiti", "Lufu", "Luhundwa", "Lumuma", "Lupeta", "Malolo", "Mang'aliza", "Massa", "Matomondo", "Mazae", "Mbuga", "Mima", "Mlembule", "Mlunduzi", "Mpwapwa Mjini", "Mtera", "Nghambi", "Pwaga", "Rudi", "Vingh'awe", "Wotta"]
    },
    "Geita": {
        "Geita District": ["Bugalama", "Bugulula", "Bujula", "Bukoli", "Bukondo", "Busanda", "Butobela", "Butundwe", "Chigunga", "Ihanamilo", "Isulwabutundwe", "Izumacheli", "Kagu", "Kakubilo", "Kamena", "Kamhanga", "Kaseme", "Katoma", "Katoro", "Lubanga", "Ludete", "Lwamgasa", "Lwezera", "Magenge", "Nkome", "Nyachiluluma", "Nyakagomba", "Nyakamwaga", "Nyalwanzaja", "Nyamalimbe", "Nyamboge", "Nyamigota", "Nyamwilolelwa", "Nyarugusu", "Nyaruyeye", "Nyawilimilwa", "Nzera", "Senga"],
        "Bukombe": ["Bugelenga", "Bukombe", "Bulangwa", "Bulega", "Busonzo", "Butinzya", "Igulwa", "Iyogelo", "Katente", "Katome", "Lyambamgongo", "Namonge", "Ng'anzo", "Runzewe Magharibi", "Runzewe Mashariki", "Ushirombo", "Uyovu"],
        "Chato": ["Bukome", "Buseresere", "Butengorumasa", "Buziku", "Bwanga", "Bwera", "Bwina", "Bwongera", "Chato", "Ichwankima", "Ilemela", "Ilemchele", "Iparamasa", "Kachwamba", "Kasenga", "Katende", "Kigongo", "Makurugusi", "Minkoto", "Muganza", "Muungano", "Nyamirembe", "Nyarutembo"],
        "Mbogwe": ["Bukandwe", "Bunigonzi", "Ikobe", "Ikunguigazi", "Ilolangulu", "Iponya", "Isebya", "Lugunga", "Lulembela", "Masumbwe", "Mbogwe", "Nanda", "Ngemo", "Nhomolwa", "Nyakafulu", "Nyasato", "Ushirika"],
        "Nyang'hwale": ["Busolwa", "Bukwimba", "Izunya", "Kaboha", "Kafita", "Kakora", "Kharumwa", "Mwingiro", "Nundu", "Nyabulanda", "Nyamtukuza", "Nyang'hwale", "Nyijundu", "Nyugwa", "Shabaka"]
    },
    "Iringa": {
        "Iringa Urban": ["Gangilonga", "Igumbilo", "Ilala", "Ipogolo", "Isakalilo", "Kihesa", "Kitanzini", "Kitwiru", "Kwakilosa", "Makorongoni", "Mivinjeni", "Mkimbizi", "Mkwawa", "Mlandege", "Mshindo", "Mtwivila", "Mwangata", "Nduli"],
        "Iringa Rural": ["Idodi", "Ifunda", "Ilolo Mpya", "Itunundu", "Izazi", "Kalenga", "Kihanga", "Kihorogota", "Kising'a", "Kiwere", "Luhota", "Lumuli", "Lyamgungwe", "Maboga", "Magulilwa", "Mahuninga", "Malengamakali", "Masaka", "Mboliboli", "Mgama", "Migoli", "Mlenge", "Mlowa", "Mseke", "Nyang'oro", "Nzihi", "Ulanda", "Wasa"],
        "Mafinga": ["Boma", "Bumilayinga", "Changarawe", "Isalavanu", "Kinyanambo", "Rungemba", "Sao Hill", "Upendo", "Wambi"],
        "Mufindi": ["Idete", "Idunda", "Ifwagi", "Igombavanu", "Igowole", "Ihalimba", "Ihimbo", "Ikiyowela", "Ikweha", "Itandula", "Kasanga", "Kibengu", "Kiyowela", "Luhunga", "Maduma", "Makungu", "Mapanda", "Mbalamaziwa", "Mdabulo", "Mninga", "Mtambula", "Mtwango", "Nyololo", "Sadani", "Unyanyembe", "Usokami", "Viwanda"],
        "Kilolo": ["Boma la Ng'ombe", "Dabaga", "Idete", "Ihimbo", "Ilula", "Image", "Irole", "Kimala", "Kising'a", "Lugalo", "Mahenge", "Masisiwe", "Mlafu", "Mtitu", "Ng'ang'ange", "Ng'uruhe", "Nyalumbu", "Nyanzwa", "Ruaha Mbuyuni", "Udekwa", "Uhambingeto", "Ukumbi", "Ukwega"]
    },
    "Kagera": {
        "Bukoba Urban": ["Bakoba", "Bilele", "Buhembe", "Hamugembe", "Ijuganyondo", "Kagondo", "Kahororo", "Kashai", "Kibeta", "Kitendaguro", "Miembeni", "Nshambya", "Nyanga", "Rwamishenye"],
        "Bukoba Rural": ["Buhendangabo", "Bujugo", "Butelankuzi", "Butulage", "Ibwera", "Izimbya", "Kaagya", "Kaibanja", "Kanyangereko", "Karabagaine", "Kasharu", "Katerero", "Katoma", "Katoro", "Kemondo", "Kibirizi", "Kikomero", "Kishanje", "Kishogo", "Kyaitoke", "Kyamulaile", "Maruku", "Mikoni", "Mugajwale", "Nyakato", "Nyakibimbili", "Rubafu", "Rubale", "Ruhunga", "Rukoma"],
        "Missenyi": ["Bugandika", "Bugorora", "Buyango", "Bwanjai", "Gera", "Ishozi", "Ishunju", "Kakunyu", "Kanyigo", "Kashenye", "Kassambya", "Kilimilile", "Kitobo", "Kyaka", "Mabale", "Minziro", "Mushasha", "Mutukula", "Nsunga", "Ruzinga"],
        "Muleba": ["Biirabo", "Bisheke", "Buganguzi", "Buhangaza", "Bulyakashaju", "Bumbire", "Bureza", "Burungura", "Goziba", "Gwanseli", "Ibuga", "Ijumbi", "Ikondo", "Ikuza", "Izigo", "Kabirizi", "Kagoma", "Kamachumu", "Karambi", "Kasharunga", "Kashasha", "Katoke", "Kerebe", "Kibanga", "Kikuku", "Kimwani", "Kishanda", "Kyebitembe", "Mafumbo", "Magata Karutanga", "Mayondwe", "Mazinga", "Mubunda", "Muhutwe", "Muleba", "Mushabago", "Ngenge", "Nshamba", "Nyakabango", "Nyakatanga", "Ruhanga", "Rulanda", "Rutoro"],
        "Ngara": ["Bugarama", "Bukiriro", "Kabanga", "Kanazi", "Kasulo", "Keza", "Kibimba", "Kibogora", "Kirushya", "Mabawe", "Mbuba", "Muganza", "Mugoma", "Murukulazo", "Murusagamba", "Ngara Mjini", "Ntobeye", "Nyakisasa", "Nyamagoma", "Nyamiyaga", "Rulenge", "Rusumo"],
        "Biharamulo": ["Biharamulo Mjini", "Bisibo", "Kabindi", "Kalenge", "Kaniha", "Lusahunga", "Mavota", "Nemba", "Nyabusozi", "Nyakahura", "Nyamahanga", "Nyamigogo", "Nyantakara", "Nyarubungo", "Nyarusimba", "Runazi", "Ruziba"]
    },
    "Katavi": {
        "Mpanda Urban": ["Ilembo", "Kakese", "Kashaulili", "Kasokola", "Kawajense", "Kazima", "Magamba", "Majengo", "Makanyagio", "Misunkumilo", "Mpanda Hotel", "Mwamkulu", "Nsemulwa", "Shanwe", "Uwanja wa Ndege"],
        "Mpanda Rural": ["Bulamata", "Igalula", "Ikola", "Ilangu", "Isiku", "Kabwe", "Kapalamsenga", "Karema", "Katuma", "Kbsa", "Mishamo", "Mnyagala", "Mpandandogo", "Mwese", "Sibwesa", "Tongwe"],
        "Mlele": ["Ilela", "Ilunde", "Inyonga", "Kamsisi", "Nsenkwa", "Utende"],
        "Nsimbo": ["Ibindi", "Itenka", "Kanoge", "Kapalala", "Katumba", "Litapunga", "Machimboni", "Mtapenda", "Nsimbo", "Sitalike", "Ugala", "Urwila"]
    },
    "Karagwe": {
        "Nkwenda": ["Songambele", "Nkwenda", "Itera", "Rwabwere", "Kakanja", "Kimuli"],
        "Kyerwa": ["Rukuraijo", "Kitwechenkura", "Kyerwa", "Nyaruzumbura", "Isingiro", "Kikukuru"],
        "Mabira": ["Businde", "Mabira", "Kikuru", "Kitwe", "Kamuli", "Bugara"],
        "Nyaishozi": ["Ihembe", "Nyaishozi", "Rugu", "Nyakasimbi"],
        "Bugene": ["Songambele", "Bugene", "Ihanda", "Chonyonyo", "Kayanga", "Ndama"],
        "Kituntu (Rwambaizi)": ["Chanika", "Kituntu", "Kanoni", "Rugera", "Kihanga", "Igurwa"],
        "Bushangaro": ["Nyakabanga", "Nyakakika", "Kibondo", "Nyabiyonza", "Kiruruma", "Kamagambo","Bweranyange"],
        "Murongo": ["Nyakahanga", "Kibingo", "Rutunguru", "Kibare", "Kaisho", "Bugomora"]
    },
    "Kigoma": {
        "Kigoma Urban": ["Bangwe", "Buhanda", "Businde", "Gungu", "Kagera", "Kasulu", "Kasingirima", "Katubuka", "Kibirizi", "Kigoma", "Kipampa", "Kitanza", "Machaze", "Majengo", "Mwanga Kaskazini", "Mwanga Kusini", "Nyamanoro", "Rusimbi", "Ujiji"],
        "Kigoma Rural": ["Bitale", "Kagunga", "Kalinzi", "Kandabwe", "Kidahwe", "Mahembe", "Matendo", "Mkabogo", "Mkongoro", "Mwamgongo", "Mwandiga"],
        "Buhigwe": ["Bitale", "Kagunga", "Kalinzi", "Kandabwe", "Kidahwe", "Mahembe", "Matendo", "Mkabogo", "Mkongoro", "Mwamgongo", "Mwandiga"],
        "Kasulu": ["Asante Nyerere", "Bogwe", "Bugaga", "Buhoro", "Buigiri", "Heru Juu", "Kagerankanda", "Kananzi", "Kanyani", "Kibondo", "Kigondo", "Kitanga", "Kizazi", "Kumsenga", "Kurugongo", "Kwaga", "Kasulu Mjini", "Makere", "Muganza", "Muhunga", "Muungano", "Murufiti", "Mvugwe", "Msambara", "Nyakitonto", "Nyamidaho", "Nyansha", "Nyumbigwa", "Ruchugi", "Ruhita", "Rungwe Mpya", "Titye", "Tumbili"],
        "Kibondo": ["Busagara", "Busunzu", "Itaba", "Kagezi", "Kasanda", "Kasandiko", "Kibondo Mjini", "Kitahana", "Kizazi", "Kumwambu", "Mabamba", "Mishamo", "Murungu"],
        "Kakonko": ["Gwarama", "Kakonko", "Kasuga", "Katindiuka", "Kiziguzigu", "Mugunzu", "Muhange", "Muzenze", "Nyabibuye", "Nyamtukuza", "Nyaishozi", "Rugenge", "Rumashi"],
        "Uvinza": ["Basanza", "Buhingu", "Igalula", "Ilagala", "Itebula", "Kalya", "Kandaga", "Kazuramimba", "Mganza", "Mtego wa Noti", "Nguruka", "Nyakitonto", "Sigunga", "Sunuka", "Uvinza", "Ushindi"],
        "Tanganyika": ["Bulamata", "Igalula", "Ikola", "Ilangu", "Isiku", "Kabwe", "Kapalamsenga", "Karema", "Katuma", "Kibasila", "Mishamo", "Mnyagala", "Mpandandogo", "Mwese", "Sibwesa", "Tongwe"]
    },
    "Kilimanjaro": {
        "Moshi Urban": ["Bondeni", "Boma la Ng'ombe", "Kaloleni", "Karanga", "Kiusa", "Kiboriloni", "Korongoni", "Longuo B", "Majengo", "Mawenzi", "Mfumuni", "Miembeni", "Mjini Kati", "Msaranga", "Ng'ambo", "Njoro", "Pasua", "Rau", "Shirimatunda", "Soweto"],
        "Moshi Rural": ["Arusha Chini", "Chania", "Kanyamanyara", "Kibosho Kati", "Kibosho Magharibi", "Kibosho Mashariki", "Kilema Kaskazini", "Kilema Kati", "Kilema Kusini", "Kimochi", "Kindi", "Kirua Vunjo Kusini", "Kirua Vunjo Magharibi", "Kirua Vunjo Mashariki", "Mabogini", "Makuyuni", "Mamba Kaskazini", "Mamba Kusini", "Marangu Magharibi", "Marangu Mashariki", "Mbokomu", "Mwika Kaskazini", "Mwika Kusini", "Njiapanda", "Okaoni", "Old Moshi Magharibi", "Old Moshi Mashariki", "Uru Kaskazini", "Uru Kusini", "Uru Mashariki", "Uru Magharibi", "Uru Shimbwe"],
        "Hai": ["Bomang'ombe", "Bondeni", "Kia", "Machame Kaskazini", "Machame Kusini", "Machame Mashariki", "Machame Magharibi", "Machame Uroki", "Masama Kaskazini", "Masama Kusini", "Masama Mashariki", "Masama Magharibi", "Masama Rundugai", "Muungano"],
        "Siha": ["Biriri", "Kashashi", "Kilingi", "Kirua Vunjo", "Kirua Vunjo Kusini", "Livishi", "Machame Kaskazini", "Machame Mashariki", "Machame Uroki", "Nasai", "Sanya Juu"],
        "Mwanga": ["Chomvu", "Jipe", "Kifula", "Kigome", "Kileo", "Kilomeni", "Kivisini", "Kirya", "Kwakoa", "Lang'ata", "Lembeni", "Mgagao", "Msangeni", "Mwanga Mjini", "Mwaniko", "Nganyeni", "Ojoro", "Shighatini", "Toloha", "Usangi"],
        "Rombo": ["Aleni", "Chala", "Holili", "Katangara Mrere", "Kelamfua Mokala", "Keni Aleni", "Kingachi", "Kirongo Samanga", "Kirwa Keni", "Kisale Msaranga", "Kitirima King'ori", "Kiwanda", "Makiidi", "Mamsera", "Manda", "Mengi", "Motamburu Kitendeni", "Mrao Keryo", "Nanjara Reha", "Ngoyoni", "Olele", "Reha", "Shimbi", "Tarakea Motamburu", "Ubetu Kahe", "Ushiri Ikuini", "Mkuu Mjini"],
        "Same": ["Bangalala", "Bombo", "Bendera", "Bwambo", "Chome", "Giseni", "Hedaru", "Kalemawe", "Kihurio", "Kirangare", "Kisiwani", "Kwa-Mkono", "Kyjo", "Lindi", "Lugulu", "Mabilioni", "Makanya", "Maore", "Mhezi", "Minkanyeni", "Mpinji", "Msuya", "Mtii", "Mvuje", "Myamba", "Ndungu", "Ninkanyeni", "Nndewe", "Nujia", "Ruvu", "Same Mjini", "Stesheni", "Vudee", "Vumari", "Vunta"]
    },
    "Lindi": {
        "Kilwa": ["Chumo", "Kandawale", "Kibata", "Kikole", "Kinjumbi", "Kipatimu", "Kiranjeranje", "Kivinjesingino", "Lihimalyao", "Likawage", "Mandawa", "Masoko", "Miguruwe", "Mingumbi", "Miteja", "Mitole", "Namayuni", "Nanjirinji", "Njinjo", "Pande Mikoma", "Somanga", "Songosongo", "Tingi"],
        "Nachingwea": ["Boma", "Chiwola", "Kiegei", "Kihare", "Kilimanihewa", "Kilimarondo", "Kipara Mtwero", "Lionja", "Lituhi", "Ludewa", "Mabula", "Marambo", "Matekwe", "Mbwinji", "Mchonda", "Mikonjowale", "Mkoka", "Mkotokuyana", "Mlowoka", "Mnaida", "Mnero", "Mnero Ngongo", "Mtua", "Nachingwea Mjini", "Naipanga", "Naipingo", "Namanyere", "Namatula", "Nampungu", "Namumbulu", "Nang'ondo", "Nangowe", "Nditi", "Ngunichile", "Stesheni", "Ugawaji"],
        "Ruangwa": ["Chibula", "Chienjele", "Chinongwe", "Chunyu", "Likunja", "Linani", "Lipande", "Luchenene", "Makanjiro", "Malolo", "Mandawa", "Mbekenyera", "Mnacho", "Nachingwea", "Nandagala", "Nangulungulu", "Nanyani", "Narungombe", "Ngunguru", "Nkowe", "Ruangwa Mjini", "Simbila"],
        "Lindi Municipal": ["Chikonji", "Jamhuri", "Kilangala", "Kilolambwani", "Kitomanga", "Kitumbikwela", "Kiwawa", "Makonde", "Matimba", "Matopeni", "Mbanja", "Mchinga", "Mikumbi", "Milola", "Mingoyo", "Mipingo", "Mitandi", "Mnazimmoja", "Msinjahili", "Mtanda", "Mvuleni", "Mwenge", "Nachingwea", "Nangaru", "Ndoro", "Ng'apa", "Rahaleo", "Rasbura", "Rutamba", "Tandangongoro", "Wailes"],
        "Mtama": ["Chiponda", "Dimba", "Kihonda", "Lang'ama", "Lindi Msitu", "Linua", "Majengo", "Mandwanga", "Mchinga", "Milola", "Mingoyo", "Mnara", "Mtama", "Mtua", "Mtumbya", "Mwenbe", "Nachunyu", "Namangale", "Namupa", "Nangaru", "Nangwaya", "Navanga", "Nyangamara", "Nyangao", "Nyengedi", "Pangantatwa", "Sudi", "Tandahimba", "Unyuwe"],
        "Liwale": ["Barikiwa", "Kiangara", "Kibutuka", "Kimani", "Kiunganyira", "Liwale B", "Liwale Mjini", "Makande", "Makata", "Mangirikiti", "Mbaya", "Mihumo", "Mirui", "Mkutano", "Mlembwe", "Mpigamiti", "Nandete", "Nangano", "Ngoro", "Ngumbu"]
    },
    "Manyara": {
        "Babati Urban": ["Babati Mjini", "Babati", "Gallapo"],
        "Babati Rural": ["Babati Rural", "Gallapo", "Dareda"],
        "Hanang": ["Hanang", "Katesh", "Geterere"],
        "Kiteto": ["Kiteto", "Kibaya", "Matui"],
        "Mbulu": ["Mbulu", "Mbulu Mjini", "Dongobesh"],
        "Simanjiro": ["Simanjiro", "Terrat", "Loiborsoit"]
    },
    "Mara": {
        "Musoma Urban": ["Musoma Mjini", "Nyamiongo", "Bweri"],
        "Musoma Rural": ["Musoma Rural", "Bunda", "Butiama"],
        "Rorya": ["Rorya", "Kinegeto", "Nyamunga"],
        "Serengeti": ["Serengeti", "Banagi", "Ikoma"],
        "Butiama": ["Butiama", "Busegwe", "Nyakatende"],
        "Bunda": ["Bunda", "Bunda Mjini", "Hunyari"],
        "Tarime": ["Tarime", "Tarime Mjini", "Nyamongo"]
    },
    "Mbeya": {
        "Mbeya City": ["Mbeya Mjini", "Iganjo", "Mbalizi"],
        "Mbeya District": ["Mbeya Rural", "Ileje", "Mbarali"],
        "Chunya": ["Chunya", "Itumba", "Mafyenga"],
        "Kyela": ["Kyela", "Ipinda", "Lupingu"],
        "Mbarali": ["Mbarali", "Rujewa", "Mapogoro"],
        "Rungwe": ["Rungwe", "Tukuyu", "Katumba"],
        "Busokelo": ["Busokelo", "Lutebe", "Mpuguso"]
    },
    "Morogoro": {
        "Morogoro Urban": ["Morogoro Mjini", "Kichangani", "Mazimbu"],
        "Morogoro Rural": ["Morogoro Rural", "Mkambalani", "Mkata"],
        "Kilombero": ["Kilombero", "Ifakara", "Mang'ula"],
        "Gairo": ["Gairo", "Gairo Mjini", "Nongwe"],
        "Kilosa": ["Kilosa", "Kilosa Mjini", "Dumila"],
        "Malinyi": ["Malinyi", "Malinyi Mjini", "Itete"],
        "Ulanga": ["Ulanga", "Mahenge", "Lupiro"]
    },
    "Mtwara": {
        "Mtwara Urban": ["Mtwara Mjini", "Shangani", "Mikindani"],
        "Mtwara Rural": ["Mtwara Rural", "Madimba", "Nanyumbu"],
        "Masasi": ["Masasi", "Masasi Mjini", "Chikundi"],
        "Nanyumbu": ["Nanyumbu", "Masuguru", "Mkomaindo"],
        "Newala": ["Newala", "Newala Mjini", "Mnekachi"],
        "Mtwara Mikindani": ["Mikindani", "Mtwara Mikindani"],
        "Tandahimba": ["Tandahimba", "Mdimba", "Ngonga"]
    },
    "Mwanza": {
        "Nyamagana": ["Buhongwa", "Butimba", "Bugogwa", "Igogo", "Igoma", "Isamilo", "Kishiri", "Lwanhima", "Mabatini", "Mahina", "Mbugani", "Mirongo", "Mkolani", "Mkuyuni", "Nyamagana", "Nyegezi", "Pamba", "Sahwa"],
        "Ilemela": ["Bugogwa", "Buswelu", "Buzuruga", "Ibungilo", "Ilemela", "Kahama", "Kawekamo", "Kayenze", "Kirumba", "Kiseke", "Kitangiri", "Mecco", "Nyakato", "Nyamanoro", "Nyamhongolo", "Nyasaka", "Pasiansi", "Shibula"],
        "Sengerema": ["Busisi", "Chifunfu", "Ibisabageni", "Igalamya", "Irenzi", "Itwambila", "Kagunga", "Kasungamile", "Katunguru", "Kishinda", "Kuyuni", "Mission", "Mwabaluhi", "Nyampande", "Nyampulukano", "Nyamatongo", "Nyamazugo", "Nyasana", "Nyatukala", "Nyehunge", "Sengerema", "Tabaruka"],
        "Misungwi": ["Buhingo", "Buhunda", "Bulemeji", "Busongo", "Fella", "Gulumungu", "Idetemya", "Igokelo", "Ilujamate", "Isenengeja", "Kanyelele", "Kasololo", "Kijima", "Koromije", "Lubili", "Mabuki", "Mamaye", "Mbarika", "Misasi", "Misungwi", "Mondo", "Mwaniko", "Nhundulu", "Shilalo", "Sumbugu", "Ukiriguru", "Usagara"],
        "Magu": ["Buhumbi", "Bujashi", "Bujora", "Bukandwe", "Chabula", "Isandula", "Itumbili", "Jinjimili", "Kabila", "Kahangara", "Kandawe", "Kisesa", "Kitongo Sima", "Kongolo", "Lubugu", "Lutale", "Magu Mjini", "Mwamabanza", "Mwamanga", "Ng'haya", "Nkungulu", "Nyanguge", "Nyigogo", "Shishani", "Sukuma"],
        "Kwimba": ["Bugando", "Bungulwa", "Bupamwa", "Fukalo", "Hungumalwa", "Igongwa", "Ilula", "Iseni", "Kikubiji", "Lyoma", "Maligisu", "Malya", "Mantare", "Mhande", "Mwabomba", "Mwagi", "Mwakilyambiti", "Mwamala", "Mwandu", "Mwang'halanga", "Mwankulwe", "Ng'hundi", "Ngudu", "Ngulla", "Nkalalo", "Nyambiti", "Nyamilama", "Shilembo", "Sumve", "Walla"],
        "Ukerewe": ["Bukanda", "Bukiko", "Bukindo", "Bukongo", "Bukungu", "Bwisya", "Guta", "Ilangala", "Irugwa", "Kagera", "Kagunguli", "Kakukuru", "Makiolo", "Muriti", "Murutunguru", "Musesese", "Nakasungwa", "Namagondo", "Namupa", "Nansio", "Nduru", "Ngambo", "Ngholo", "Numbuwe", "Sizu"],
        "Buchosa": ["Bangwe", "Bugoro", "Buhama", "Bukokwa", "Bulyaheke", "Bupandwa", "Iligamba", "Irenza", "Kafunzo", "Kalebezo", "Kasisa", "Katwe", "Kazunzu", "Lugata", "Luharanyonga", "Luhuza", "Maisome", "Nyakaliro", "Nyakasasa", "Nyakasungwa", "Nyanzenda", "Nyehunge"]
    },
    "Njombe": {
        "Njombe Urban": ["Ihanga", "Iwungilo", "Kifanya", "Lugenge", "Luponde", "Matola", "Mjimwema", "Mtwango", "Njombe Mjini", "Ramadhani", "Uwemba", "Utalingolo", "Yakobi"],
        "Njombe Rural": ["Idamba", "Igongolo", "Ikemidi", "Ikondo", "Kichiwa", "Kidegembye", "Lupembe", "Matembwe", "Mfriga", "Mtwango", "Nundu", "Saja"],
        "Makambako": ["Kifumbe", "Kiganga", "Kigonsera", "Kitandililo", "Lyamkena", "Maguvani", "Mahongole", "Majengo", "Makambako Mjini", "Mjimwema", "Mlowa", "Mwembetogwa"],
        "Ludewa": ["Ibumi", "Iwela", "Kihore", "Kilondo", "Lifua", "Line", "Ludewa", "Lugarawa", "Luilo", "Lumbila", "Lupanga", "Lupana", "Lusala", "Madope", "Makere", "Masasi", "Mavanga", "Milo", "Mkongobaki", "Mlangali", "Mundindi", "Namtumbu", "Ngosoro", "Nkomang'ombe", "Ruhuhu", "Uwemba"],
        "Makete": ["Bulongwa", "Ikuwo", "Iniho", "Ipelele", "Ipwani", "Isapulano", "Itani", "Iwawa", "Kigala", "Kigulu", "Kipagalo", "Kitulo", "Lupalilo", "Lupila", "Luvisulu", "Mangunua", "Matamba", "Mbalatse", "Mfinga", "Mlondwe", "Tandala", "Ukinga", "Uwemba"],
        "Wanging'ombe": ["Igula", "Igwachanya", "Ikingula", "Imalinyi", "Ilembula", "Itandula", "Kijombe", "Kipengele", "Luduga", "Makoga", "Matembwe", "Mdandu", "Mtwango", "Njombe Kusini", "Sajilo", "Ulembwe", "Ushiri", "Uwemba", "Wanging'ombe", "Wino", "Wangama"]
    },
    "Pwani": {
        "Kibaha Town": ["Kibaha", "Kongowe", "Maili Moja", "Mbwawa", "Misugusugu", "Mkuza", "Msangani", "Pangani", "Picha ya Ndege", "Sofu", "Tangini", "Tumbi", "Visiga", "Viziwaziwa"],
        "Kibaha District": ["Bokomnemela", "Gwata", "Jamboilo", "Kawawa", "Kikwira", "Kwala", "Magindu", "Mlandizi", "Mtongani", "Mvumo", "Ruvu", "Soga", "Uwemba", "Viziwaziwa"],
        "Bagamoyo": ["Dunda", "Fukayosi", "Kerege", "Kiwangwa", "Magomeni", "Majengo", "Makuruge", "Mapinga", "Nianjema", "Yombo", "Zinga"],
        "Chalinze": ["Bwilingu", "Chalinze", "Kibindu", "Kimange", "Kiuyuni", "Lugoba", "Mandera", "Mbwewe", "Miono", "Mkange", "Msata", "Msoga", "Pera", "Talawanda", "Uziwa"],
        "Kisarawe": ["Cholesamvula", "Kibuta", "Kiluvya", "Kisarawe", "Kuruwi", "Mafizi", "Maneromango", "Marui", "Masanganya", "Msimbu", "Msanga", "Mvuma", "Mwasonga", "Palaka", "Shungubweni", "Vihingo", "Vikumburu"],
        "Mafia": ["Baleni", "Jibondo", "Kanga", "Kiegeani", "Kilindoni", "Kirongwe", "Miburani", "Ndagoni"],
        "Mkuranga": ["Bupu", "Bulegeza", "Kiluvya", "Kimanzichana", "Kiparang'anda", "Kisemvule", "Kisiju", "Kitumbi", "Lukanga", "Luzerere", "Magawa", "Mbezi", "Mkuranga", "Mkamba", "Mwalusembe", "Mwarusembe", "Mwandege", "Nyamato", "Nyamisati", "Panuo", "Shungubweni", "Tambani", "Tanduo", "Vianzi", "Vikindu"],
        "Rufiji": ["Bungu", "Chemchem", "Ikwiriri", "Kipugira", "Mapanda", "Mbwara", "Mlanzi", "Mohoro", "Ngorotwa", "Nyamisati", "Salale", "Umwe", "Utete"]
    },
    "Rukwa": {
        "Sumbawanga Urban": ["Chanji", "Ipuyi", "Izia", "Kasense", "Katandala", "Katuma", "Kizwite", "Majengo", "Malangali", "Matanga", "Mazwi", "Milanzi", "Mollo", "Ntendo", "Old Sumbawanga", "Pito", "Senga", "Mwadui"],
        "Sumbawanga Rural": ["Ilemba", "Kaengesa", "Kalambazite", "Kaoze", "Kipeta", "Laela", "Lusaka", "Mfinga", "Milepa", "Mpui", "Mtowisa", "Muze", "Mwadui", "Sandulula", "Zimba"],
        "Nkasi": ["Asante", "Chala", "Isale", "Itebi", "Kabwe", "Kala", "Kate", "Kipande", "Kipili", "Kirando", "Korongwe", "Lwafi", "Manda", "Mkinga", "Mkwamba", "Mtenga", "Myula", "Namanyere", "Nambogo", "Namtansi", "Nankanga", "Nkundi", "Nkomolo", "Paramawe", "Sintali", "Swaila", "Utinta", "Wampembe"],
        "Kalambo": ["Kalambo", "Kapozwa", "Kasanga", "Katazi", "Katete", "Kilesha", "Kisumba", "Legezamwendo", "Lyangalile", "Matai", "Mbuluma", "Mkali", "Mkowe", "Mnazi", "Mwembe", "Mwimbi", "Mwiswi", "Singiwe", "Sopa", "Sunduma", "Ulumi"]
    },
    "Ruvuma": {
        "Songea Urban": ["Bombambili", "Lilambo", "Lizaboni", "Magagura", "Majengo", "Matarawe", "Mateka", "Mfaranyaki", "Mjimwema", "Mjini", "Mletele", "Misufini", "Msamala", "Mshangano", "Mwenge", "Ndilima Litembo", "Ruvuma", "Subira", "Tanga", "Matogoro", "Oysterbay"],
        "Songea Rural": ["Kilagano", "Kiwira", "Liganga", "Litimbi", "Litowa", "Lumecha", "Magagura", "Maposeni", "Matimira", "Mbingamhalule", "Mpitimbi", "Mshangano", "Muhukuru", "Mungumaji", "Ndongosi", "Peramiho"],
        "Mbinga": ["Chiendagala", "Kigonsera", "Kihangi", "Kilimani", "Kingerikiti", "Kitura", "Langiro", "Linda", "Liparamba", "Litumbandyosi", "Litembo", "Lukarasi", "Maguu", "Matiri", "Mbamba Bay", "Mbinga", "Mbuji", "Mpepai", "Mtipwili", "Mkalanga", "Mkumbi", "Mpapa", "Mpepo", "Mseto", "Ngumbo", "Tingi", "Amani Makolo", "Kihita", "Kiperere", "Liteho", "Lukole", "Mapera", "Mkako", "Mpandangindo", "Mtingi", "Muzumbanguru", "Ndunguru", "Ngimani", "Nyoni", "Ruanda", "Ukumbi", "Wukiro"],
        "Namtumbo": ["Hanga", "Igira", "Kaungo", "Kikolo", "Libasawandu", "Lisimonji", "Luegu", "Lusewa", "Magazini", "Mgombasi", "Mkongo", "Mputa", "Msindo", "Mtwalo", "Mwinyi", "Namtumbo", "Nasuli", "Ndirima", "Njomatwa", "Rwinga", "Uchindile"],
        "Nyasa": ["Chiwanda", "Kihucha", "Kilosa", "Kingerikiti", "Ling'aho", "Liparamba", "Lipingo", "Lituhi", "Liuli", "Lumeme", "Lundo", "Lundu", "Mapogoro", "Mbamba Bay", "Mtipwili", "Mpepo", "Mseto", "Ngumbo", "Tingi"],
        "Tunduru": ["Chiwana", "Jakika", "Kalulu", "Kandulu", "Kasime", "Kibasila", "Ligoma", "Ligunga", "Lukumbule", "Lumasule", "Mbesa", "Mchangani", "Mchesi", "Mchinga", "Mndumbikanchele", "Mnemela", "Mtina", "Mtonya", "Muaru", "Mwenemtwana", "Namakambale", "Namasakata", "Namatunu", "Nandembo", "Nanyumbu", "Ngapa", "Nghonoli", "Njame", "Sisi kwa Sisi", "Tunduru Mjini"]
    },
    "Shinyanga": {
        "Shinyanga Urban": ["Chamaguha", "Chibe", "Ibadakuli", "Ibinzamata", "Kambarage", "Kitangili", "Kizumbi", "Kolandoto", "Lubaga", "Masekelo", "Mwamalili", "Mwawaza", "Ndala", "Ndembezi", "Ngokolo", "Old Shinyanga", "Shinyanga Mjini"],
        "Shinyanga Rural": ["Badui", "Didia", "Ilaula", "Ilola", "Imesela", "Iselamagazi", "Itwangi", "Lyabukande", "Lyabusalu", "Lyamidati", "Masekelo", "Mwakitolyo", "Mwamala", "Mwanyenze", "Mwantini", "Mwenge", "Nyamalogo", "Nyida", "Pandagichiza", "Puni", "Salawe", "Samuye", "Solwa", "Tinde", "Usanda", "Usule"],
        "Kahama": ["Busoka", "Isaka", "Iyenze", "Kagongwa", "Kahama Mjini", "Kilasungwa", "Majengo", "Malunga", "Mhongolo", "Mhungula", "Mndarpa", "Mshabaidu", "Munze", "Mwendakulima", "Ngogwa", "Nyahanga", "Nyasubi", "Nyatukala", "Sabasaba", "Zongomera"],
        "Kishapu": ["Bubiki", "Bunambiyu", "Itilima", "Kiloleli", "Kishapu", "Lagana", "Masanga", "Mondo", "Mwadui Lohumbo", "Mwakido", "Mwamalasa", "Mwanyata", "Mwasubi", "Mwataga", "Mwaweja", "Ngofila", "Seke-Bugayambelele", "Songwa", "Talaga", "Uchunga"],
        "Ushetu": ["Bukibi", "Bulungwa", "Dakama", "Igamanilo", "Igunda", "Ikindilo", "Kisabo", "Mapanda", "Mpunze", "Mvunganyanya", "Mwakalila", "Nyamigele", "Nyankende", "Nyasiro", "Sabasabini", "Ulewe", "Ushetu", "Ushimba", "Ushirika", "Uyogo"]
    },
    "Simiyu": {
        "Bariadi": ["Bariadi", "Bariadi Mjini", "Somanda"],
        "Busega": ["Busega", "Busega Mjini", "Malampaka"],
        "Itilima": ["Itilima", "Itilima Mjini", "Lagang'a"],
        "Maswa": ["Maswa", "Maswa Mjini", "Sengerema"],
        "Meatu": ["Meatu", "Meatu Mjini", "Mwanhuzi"]
    },
    "Singida": {
        "Singida Urban": ["Singida Mjini", "Singida", "Unyampanda"],
        "Singida Rural": ["Singida Rural", "Mgori", "Ntunduru"],
        "Ikungi": ["Ikungi", "Ikungi Mjini", "Sepuko"],
        "Manyoni": ["Manyoni", "Manyoni Mjini", "Kintinku"],
        "Iramba": ["Iramba", "Kiomboi", "Mtoa"],
        "Mkalama": ["Mkalama", "Mkalama Mjini", "Ibaga"]
    },
    "Songwe": {
        "Songwe": ["Songwe", "Songwe Mjini", "Vwawa"],
        "Ileje": ["Ileje", "Ileje Mjini", "Mbebe"],
        "Mbozi": ["Mbozi", "Mbozi Mjini", "Vwawa"],
        "Momba": ["Momba", "Momba Mjini", "Tunduma"],
        "Tunduma": ["Tunduma", "Tunduma Mjini", "Namwawala"]
    },
    "Tabora": {
        "Tabora Urban": ["Tabora Mjini", "Tabora", "Kigoma"],
        "Tabora Rural": ["Tabora Rural", "Uyui", "Itetemia"],
        "Igunga": ["Igunga", "Igunga Mjini", "Nkinga"],
        "Kaliua": ["Kaliua", "Kaliua Mjini", "Ushirika"],
        "Nzega": ["Nzega", "Nzega Mjini", "Mwanhala"],
        "Sikonge": ["Sikonge", "Sikonge Mjini", "Tutuo"],
        "Urambo": ["Urambo", "Urambo Mjini", "Usoke"]
    },
    "Tanga": {
        "Tanga City": ["Tanga Mjini", "Tanga", "Makorora"],
        "Muheza": ["Muheza", "Muheza Mjini", "Amani"],
        "Korogwe": ["Korogwe", "Korogwe Mjini", "Mombo"],
        "Lushoto": ["Lushoto", "Lushoto Mjini", "Mlalo"],
        "Handeni": ["Handeni", "Handeni Mjini", "Mkata"],
        "Kilindi": ["Kilindi", "Kilindi Mjini", "Pangani"],
        "Mkinga": ["Mkinga", "Mkinga Mjini", "Kwale"],
        "Bumbuli": ["Bumbuli", "Bumbuli Mjini", "Funta"],
        "Handeni Town": ["Handeni Town", "Handeni"],
        "Korogwe Town": ["Korogwe Town", "Korogwe"]
    },
    "Mjini Magharibi": {
        "Magharibi": ["Magharibi", "Mbweni", "Kunduchi"],
        "Mjini": ["Mjini", "Stone Town", "Kiembe Samaki"]
    },
    "Pemba North": {
        "Micheweni": ["Micheweni", "Micheweni Mjini", "Konde"],
        "Wete": ["Wete", "Wete Mjini", "Mkoani"]
    },
    "Pemba South": {
        "Chake Chake": ["Chake Chake", "Chake Chake Mjini", "Wambaa"],
        "Mkoani": ["Mkoani", "Mkoani Mjini", "Kengeja"]
    },
    "Unguja North": {
        "Kaskazini A": ["Kaskazini A", "Mkokotoni", "Nungwi"],
        "Kaskazini B": ["Kaskazini B", "Mkwajuni", "Tumbatu"]
    },
    "Unguja South": {
        "Kati": ["Kati", "Jozani", "Muungoni"],
        "Kusini": ["Kusini", "Kizimkazi", "Makunduchi"]
    }
};

// ✅ Load Regions into dropdown
function loadRegions() {
    const regionSelect = document.getElementById('edit_region');
    if (!regionSelect) return;
    regionSelect.innerHTML = '<option value="">Select Region</option>';
    Object.keys(tanzaniaData).sort().forEach(region => {
        const option = document.createElement('option');
        option.value = region;
        option.textContent = region;
        regionSelect.appendChild(option);
    });
}

// ✅ Load Districts when Region changes
function loadDistricts() {
    const region = document.getElementById('edit_region').value;
    const districtSelect = document.getElementById('edit_district');
    const wardSelect = document.getElementById('edit_ward');
    
    // Reset district and ward dropdowns
    districtSelect.innerHTML = '<option value="">Select District</option>';
    wardSelect.innerHTML = '<option value="">Select Ward</option>';
    wardSelect.disabled = true;
    
    if (region && tanzaniaData[region]) {
        Object.keys(tanzaniaData[region]).sort().forEach(district => {
            const option = document.createElement('option');
            option.value = district;
            option.textContent = district;
            districtSelect.appendChild(option);
        });
        districtSelect.disabled = false;
    } else {
        districtSelect.disabled = true;
    }
}

// ✅ Load Wards when District changes
function loadWards() {
    const region = document.getElementById('edit_region').value;
    const district = document.getElementById('edit_district').value;
    const wardSelect = document.getElementById('edit_ward');
    
    wardSelect.innerHTML = '<option value="">Select Ward</option>';
    
    if (region && district && tanzaniaData[region] && tanzaniaData[region][district]) {
        tanzaniaData[region][district].sort().forEach(ward => {
            const option = document.createElement('option');
            option.value = ward;
            option.textContent = ward;
            wardSelect.appendChild(option);
        });
        wardSelect.disabled = false;
    } else {
        wardSelect.disabled = true;
    }
}

// ✅ Set selected values when editing
function setLocationValues(region, district, ward) {
    const regionSelect = document.getElementById('edit_region');
    const districtSelect = document.getElementById('edit_district');
    const wardSelect = document.getElementById('edit_ward');
    
    if (regionSelect && region) {
        regionSelect.value = region;
        loadDistricts();
        setTimeout(() => {
            if (districtSelect && district) {
                districtSelect.value = district;
                loadWards();
                setTimeout(() => {
                    if (wardSelect && ward) {
                        wardSelect.value = ward;
                    }
                }, 50);
            }
        }, 50);
    }
}

// ✅ Open Modal (Add or Edit)
function openModal(manager = null) {
    const modal = document.getElementById('editModal');
    const modalTitle = document.getElementById('modalTitle');
    const submitBtn = document.getElementById('submitBtn');
    const btnText = document.getElementById('btnText');
    
    loadRegions();
    
    if (manager) {
        // Edit mode
        modalTitle.innerHTML = '<i class="fas fa-user-edit"></i> Edit Ward Manager';
        btnText.textContent = 'Update Manager';
        submitBtn.innerHTML = '<i class="fas fa-save"></i> <span id="btnText">Update Manager</span>';
        
        document.getElementById('edit_wm_id').value = manager.id || '';
        document.getElementById('edit_first_name').value = manager.first_name || '';
        document.getElementById('edit_middle_name').value = manager.middle_name || '';
        document.getElementById('edit_surname').value = manager.surname || '';
        document.getElementById('edit_email').value = manager.email || '';
        
        // Set location cascade
        setLocationValues(manager.region || '', manager.district || '', manager.ward || '');
        
        // Set gender
        const gender = manager.gender || '';
        document.getElementById('gender_male').checked = (gender === 'Male');
        document.getElementById('gender_female').checked = (gender === 'Female');
        document.getElementById('gender_other').checked = (gender === 'Other');
    } else {
        // Add mode
        modalTitle.innerHTML = '<i class="fas fa-user-plus"></i> Add Ward Manager';
        btnText.textContent = 'Add Ward Manager';
        submitBtn.innerHTML = '<i class="fas fa-user-plus"></i> <span id="btnText">Add Ward Manager</span>';
        
        document.getElementById('editForm').reset();
        document.getElementById('edit_wm_id').value = '';
        document.getElementById('edit_ward').disabled = true;
    }
    modal.classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeModal() { 
    document.getElementById('editModal').classList.remove('active'); 
    document.body.style.overflow = '';
}
document.getElementById('editModal')?.addEventListener('click', function(e) { 
    if (e.target === this) closeModal(); 
});

// ✅ DELETE MODAL LOGIC
const deleteModal = document.getElementById('deleteModal');
const deleteModalClose = document.getElementById('deleteModalClose');
const deleteModalCancel = document.getElementById('deleteModalCancel');
const deleteModalConfirm = document.getElementById('deleteModalConfirm');
const deleteManagerName = document.getElementById('deleteManagerName');
let deleteTargetId = null;

document.querySelectorAll('.btn-delete').forEach(btn => {
    btn.addEventListener('click', function() {
        deleteTargetId = this.getAttribute('data-delete-id');
        const managerName = this.getAttribute('data-delete-name');
        deleteManagerName.textContent = managerName;
        deleteModal.classList.add('active');
        document.body.style.overflow = 'hidden';
    });
});

function closeDeleteModal() { 
    deleteModal.classList.remove('active'); 
    document.body.style.overflow = ''; 
    deleteTargetId = null; 
}
deleteModalClose?.addEventListener('click', closeDeleteModal);
deleteModalCancel?.addEventListener('click', closeDeleteModal);
deleteModal?.addEventListener('click', e => { if(e.target === deleteModal) closeDeleteModal(); });
document.addEventListener('keydown', e => { 
    if(e.key === 'Escape' && deleteModal.classList.contains('active')) closeDeleteModal(); 
});
deleteModalConfirm?.addEventListener('click', () => { 
    if(deleteTargetId) window.location.href = `delete_ward_manager.php?id=${deleteTargetId}`; 
    closeDeleteModal(); 
});

// ✅ PASSWORD RESET MODAL LOGIC
const passModal = document.getElementById('passResetModal');
const passBody = document.getElementById('passModalBody');
const passFooter = document.getElementById('passModalFooter');
let resetTargetId = null;

document.querySelectorAll('.reset-pass-trigger').forEach(btn => {
    btn.addEventListener('click', () => {
        resetTargetId = btn.getAttribute('data-id');
        const managerName = btn.getAttribute('data-name');
        document.getElementById('passManagerName').textContent = managerName;
        
        passBody.innerHTML = `
            <p>Enter a new password for <strong id="passManagerName">${managerName}</strong>:</p>
            <div class="pass-input-wrapper">
                <input type="password" id="newPasswordInput" placeholder="Type new password..." minlength="6">
                <i class="fas fa-eye toggle-pass" id="toggleNewPass" title="Show/Hide Password"></i>
            </div>
            <p class="pass-error" id="passError"></p>
            <p style="color: #64748b; font-size: 0.8rem; margin-top: 5px;">Minimum 6 characters.</p>
        `;
        passFooter.style.display = 'flex';
        const confirmBtn = document.getElementById('passConfirm');
        confirmBtn.textContent = 'Set Password';
        confirmBtn.disabled = false;
        
        document.getElementById('toggleNewPass')?.addEventListener('click', function() {
            const input = document.getElementById('newPasswordInput');
            const type = input.type === 'password' ? 'text' : 'password';
            input.type = type;
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        });
        
        passModal.classList.add('active');
        document.body.style.overflow = 'hidden';
        document.getElementById('newPasswordInput')?.focus();
    });
});

function closePassModal() { 
    passModal.classList.remove('active'); 
    document.body.style.overflow = ''; 
    resetTargetId = null; 
}
document.getElementById('passClose')?.addEventListener('click', closePassModal);
document.getElementById('passCancel')?.addEventListener('click', closePassModal);
passModal?.addEventListener('click', e => { if(e.target === passModal) closePassModal(); });

document.getElementById('passConfirm')?.addEventListener('click', async function() {
    const input = document.getElementById('newPasswordInput');
    const errorEl = document.getElementById('passError');
    const newPass = input.value.trim();
    
    if (!newPass) { errorEl.textContent = "Password cannot be empty."; errorEl.style.display = 'block'; return; }
    if (newPass.length < 6) { errorEl.textContent = "Password must be at least 6 characters."; errorEl.style.display = 'block'; return; }
    
    this.disabled = true; this.textContent = 'Updating...';
    errorEl.style.display = 'none';
    
    const fd = new FormData(); 
    fd.append('ajax_reset_password', '1'); 
    fd.append('manager_id', resetTargetId); 
    fd.append('new_password', newPass);
    
    try {
        const res = await fetch('', {method:'POST', body:fd});
        const data = await res.json();
        if(data.success) {
            passBody.innerHTML = `
                <div class="pass-success">
                    <i class="fas fa-check-circle"></i>
                    <h3>Success!</h3>
                    <p>Password has been updated successfully.</p>
                </div>`;
            passFooter.style.display = 'none';
        } else {
            errorEl.textContent = data.msg || 'Failed to update password.'; 
            errorEl.style.display = 'block';
            this.disabled = false; 
            this.textContent = 'Set Password';
        }
    } catch(err) {
        errorEl.textContent = "Network error."; 
        errorEl.style.display = 'block';
        this.disabled = false; 
        this.textContent = 'Set Password';
    }
});

// ✅ UPLOAD MODAL LOGIC
const uploadModal = document.getElementById('uploadModal');
let currentUploadId = null;

document.querySelectorAll('.add-photo-btn, .change-photo-btn').forEach(btn => {
    btn.addEventListener('click', e => {
        if (btn.classList.contains('change-photo-btn')) {
            e.stopPropagation();
        }
        currentUploadId = btn.getAttribute('data-id');
        const isChange = btn.classList.contains('change-photo-btn');
        document.getElementById('uploadManagerName').textContent = `${isChange ? 'Change' : 'Add'} photo for: ${btn.getAttribute('data-name')}`;
        document.getElementById('fileInput').value = '';
        document.getElementById('previewContainer').style.display = 'none';
        document.getElementById('uploadSubmit').disabled = true;
        document.getElementById('uploadStatus').style.display = 'none';
        uploadModal.classList.add('active');
        document.body.style.overflow = 'hidden';
    });
});

function closeUpload() { 
    uploadModal.classList.remove('active'); 
    document.body.style.overflow = ''; 
    currentUploadId = null; 
}
document.getElementById('uploadClose')?.addEventListener('click', closeUpload);
document.getElementById('uploadCancel')?.addEventListener('click', closeUpload);
uploadModal?.addEventListener('click', e => { if(e.target === uploadModal) closeUpload(); });

const fileInput = document.getElementById('fileInput');
const dropZone = document.getElementById('dropZone');
dropZone?.addEventListener('click', () => fileInput?.click());
dropZone?.addEventListener('dragover', e => { e.preventDefault(); dropZone.classList.add('hover'); });
dropZone?.addEventListener('dragleave', () => dropZone.classList.remove('hover'));
dropZone?.addEventListener('drop', e => { 
    e.preventDefault(); 
    dropZone.classList.remove('hover'); 
    handleFile(e.dataTransfer.files[0]); 
});
fileInput?.addEventListener('change', e => handleFile(e.target.files[0]));

function handleFile(file) {
    if(!file || !['image/jpeg','image/jpg','image/png','image/gif'].includes(file.type) || file.size > 5*1024*1024) {
        document.getElementById('uploadStatus').textContent = 'Invalid file. Max 5MB, JPG/PNG/GIF.';
        document.getElementById('uploadStatus').className = 'upload-status error';
        document.getElementById('uploadStatus').style.display = 'block';
        return;
    }
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('previewImg').src = e.target.result;
        document.getElementById('previewContainer').style.display = 'block';
        document.getElementById('uploadSubmit').disabled = false;
    };
    reader.readAsDataURL(file);
}

document.getElementById('uploadSubmit')?.addEventListener('click', async () => {
    const fd = new FormData(); 
    fd.append('ajax_upload_image','1'); 
    fd.append('manager_id', currentUploadId); 
    fd.append('upload_image', fileInput.files[0]);
    
    document.getElementById('uploadSubmit').disabled = true; 
    document.getElementById('uploadSubmit').textContent = 'Uploading...';
    
    const res = await fetch('', {method:'POST', body:fd}); 
    const data = await res.json();
    
    if(data.success) { 
        setTimeout(() => location.reload(), 800); 
    } else { 
        document.getElementById('uploadStatus').textContent = data.message || 'Failed'; 
        document.getElementById('uploadStatus').className = 'upload-status error'; 
        document.getElementById('uploadStatus').style.display = 'block'; 
        document.getElementById('uploadSubmit').disabled = false; 
        document.getElementById('uploadSubmit').textContent = 'Upload'; 
    }
});

// ✅ REMOVE IMAGE MODAL LOGIC
const removeImageModal = document.getElementById('removeImageModal');
const removeImageModalClose = document.getElementById('removeImageModalClose');
const removeImageModalCancel = document.getElementById('removeImageModalCancel');
const removeImageModalConfirm = document.getElementById('removeImageModalConfirm');
const removeImageName = document.getElementById('removeImageName');
let removeTargetId = null;

document.querySelectorAll('.remove-photo-btn').forEach(btn => {
    btn.addEventListener('click', e => {
        e.stopPropagation();
        removeTargetId = btn.getAttribute('data-id');
        removeImageName.textContent = btn.getAttribute('data-name');
        removeImageModal.classList.add('active');
        document.body.style.overflow = 'hidden';
    });
});

function closeRemoveImageModal() { 
    removeImageModal.classList.remove('active'); 
    document.body.style.overflow = ''; 
    removeTargetId = null; 
}
removeImageModalClose?.addEventListener('click', closeRemoveImageModal);
removeImageModalCancel?.addEventListener('click', closeRemoveImageModal);
removeImageModal?.addEventListener('click', e => { if(e.target === removeImageModal) closeRemoveImageModal(); });
document.addEventListener('keydown', e => { 
    if(e.key === 'Escape' && removeImageModal.classList.contains('active')) closeRemoveImageModal(); 
});

removeImageModalConfirm?.addEventListener('click', async function() {
    if (!removeTargetId) return;
    
    this.disabled = true; 
    this.textContent = 'Removing...';
    
    const fd = new FormData(); 
    fd.append('ajax_remove_image', '1'); 
    fd.append('manager_id', removeTargetId);
    
    try {
        const res = await fetch('', {method:'POST', body:fd});
        const data = await res.json();
        
        if (data.success) {
            closeRemoveImageModal();
            setTimeout(() => location.reload(), 500);
        } else {
            alert(data.msg || 'Failed to remove image');
            this.disabled = false; 
            this.textContent = 'Yes, Remove';
        }
    } catch (err) {
        alert('Network error. Please try again.');
        this.disabled = false; 
        this.textContent = 'Yes, Remove';
    }
});

// ✅ ZOOM MODAL LOGIC
const zoomModal = document.getElementById('zoomModal');
const zoomImg = document.getElementById('zoomImg');
let zoomLevel = 1;

document.querySelectorAll('.profile-thumb').forEach(img => {
    img.addEventListener('click', e => {
        e.stopPropagation();
        zoomImg.src = img.getAttribute('data-zoom-src');
        zoomLevel = 1; 
        zoomImg.style.transform = 'scale(1)'; 
        zoomImg.classList.remove('zoomed');
        zoomModal.classList.add('active'); 
        document.body.style.overflow = 'hidden';
    });
});

function closeZoom() { 
    zoomModal.classList.remove('active'); 
    document.body.style.overflow = ''; 
    zoomImg.src = ''; 
}
document.getElementById('zoomClose')?.addEventListener('click', closeZoom);
zoomModal?.addEventListener('click', e => { if(e.target === zoomModal) closeZoom(); });
document.getElementById('zoomIn')?.addEventListener('click', () => { 
    if(zoomLevel < 3){ 
        zoomLevel += 0.5; 
        zoomImg.style.transform = `scale(${zoomLevel})`; 
    }
});
document.getElementById('zoomOut')?.addEventListener('click', () => { 
    if(zoomLevel > 0.5){ 
        zoomLevel -= 0.5; 
        zoomImg.style.transform = `scale(${zoomLevel})`; 
    }
});
document.getElementById('zoomReset')?.addEventListener('click', () => { 
    zoomLevel = 1; 
    zoomImg.style.transform = 'scale(1)'; 
    zoomImg.classList.remove('zoomed'); 
});

// ✅ SEARCH & SIDEBAR
let searchTimeout;
const liveSearch = document.getElementById('liveSearch');
const tableBody = document.getElementById('managersTableBody');
const searchLoading = document.getElementById('searchLoading');

if (liveSearch) {
    liveSearch.addEventListener('input', function(e) {
        const searchTerm = e.target.value.trim();
        searchLoading.style.display = 'inline';
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(() => {
            fetch(`?ajax_search=${encodeURIComponent(searchTerm)}`)
                .then(response => response.json())
                .then(data => { renderTable(data); searchLoading.style.display = 'none'; })
                .catch(error => { console.error('Search error:', error); searchLoading.style.display = 'none'; });
        }, 300);
    });
    document.getElementById('searchForm')?.addEventListener('submit', function(e) { e.preventDefault(); });
}

function renderTable(managers) {
    if (managers.length === 0) {
        tableBody.innerHTML = `<tr><td colspan="9" class="empty-state"><i class="fas fa-users-slash"></i><br><br><strong>No ward managers found</strong><br>Try a different search term.</td></tr>`;
        return;
    }
    let html = '';
    managers.forEach(m => {
        const name = `${m.first_name} ${m.surname}`;
        const location = `${m.region} / ${m.district}`;
        const managerJson = JSON.stringify(m).replace(/'/g, "\\'").replace(/"/g, '&quot;');
        
        html += `
            <tr>
                <td class="col-id">${escapeHtml(m.ward_manager_id)}</td>
                <td class="col-name"><strong>${escapeHtml(name)}</strong></td>
                <td class="col-email">${escapeHtml(m.email)}</td>
                <td class="col-photo" style="text-align:center; position: relative;">
                    ${m.profile_image && fileExists(`../upload_img/${m.profile_image}`) 
                        ? `<img src="../upload_img/${escapeHtml(m.profile_image)}" alt="Photo" class="profile-thumb" data-zoom-src="../upload_img/${escapeHtml(m.profile_image)}" title="Click to zoom">
                           <div style="position:absolute; top:2px; right:2px; display:flex; gap:3px; opacity:0; transition:opacity 0.2s;" class="photo-actions" data-id="${m.id}">
                               <button class="btn-edit change-photo-btn" style="width:24px;height:24px;font-size:0.7rem;padding:0;" title="Change photo" data-id="${m.id}" data-name="${escapeHtml(m.first_name)}"><i class="fas fa-pencil-alt"></i></button>
                               <button class="btn-delete remove-photo-btn" style="width:24px;height:24px;font-size:0.7rem;padding:0;" title="Remove photo" data-id="${m.id}" data-name="${escapeHtml(m.first_name)}"><i class="fas fa-times"></i></button>
                           </div>
                           <style>.profile-thumb:hover + .photo-actions, .photo-actions:hover { opacity: 1; }</style>`
                        : `<div class="add-photo-btn" data-id="${m.id}" data-name="${escapeHtml(m.first_name)}" title="Add photo"><i class="fas fa-plus"></i></div>`}
                </td>
                <td class="col-location">${escapeHtml(location)}</td>
                <td class="col-ward">${escapeHtml(m.ward)}</td>
                <td class="col-gender">${escapeHtml(m.gender)}</td>
                <td class="col-pass" style="text-align:center;">
                    <button class="btn-pass reset-pass-trigger" data-id="${m.id}" data-name="${escapeHtml(m.first_name)}" title="Reset Password"><i class="fas fa-key"></i></button>
                </td>
                <td class="col-actions">
                    <button class="btn-edit" onclick="openModal('${managerJson}')"><i class="fas fa-edit"></i> <span class="btn-text">Edit</span></button>
                    <button class="btn-delete" data-delete-id="${m.id}" data-delete-name="${escapeHtml(m.first_name).replace(/'/g, "\\'")}"><i class="fas fa-trash"></i></button>
                </td>
            </tr>
        `;
    });
    tableBody.innerHTML = html;
    
    // Re-attach event listeners for new photo buttons
    document.querySelectorAll('.add-photo-btn, .change-photo-btn').forEach(btn => {
        btn.onclick = null;
        btn.addEventListener('click', function(e) {
            if (btn.classList.contains('change-photo-btn')) {
                e.stopPropagation();
            }
            currentUploadId = btn.getAttribute('data-id');
            const isChange = btn.classList.contains('change-photo-btn');
            document.getElementById('uploadManagerName').textContent = `${isChange ? 'Change' : 'Add'} photo for: ${btn.getAttribute('data-name')}`;
            document.getElementById('fileInput').value = '';
            document.getElementById('previewContainer').style.display = 'none';
            document.getElementById('uploadSubmit').disabled = true;
            document.getElementById('uploadStatus').style.display = 'none';
            uploadModal.classList.add('active');
            document.body.style.overflow = 'hidden';
        });
    });
    
    document.querySelectorAll('.remove-photo-btn').forEach(btn => {
        btn.onclick = null;
        btn.addEventListener('click', e => {
            e.stopPropagation();
            removeTargetId = btn.getAttribute('data-id');
            removeImageName.textContent = btn.getAttribute('data-name');
            removeImageModal.classList.add('active');
            document.body.style.overflow = 'hidden';
        });
    });
}

function escapeHtml(text) { 
    const div = document.createElement('div'); 
    div.textContent = text; 
    return div.innerHTML; 
}
function empty(val) { return !val || val === ''; }
function fileExists(url) { return true; }

// ✅ Sidebar toggle
const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');
function toggleSidebar() { 
    sidebar.classList.toggle('active'); 
    document.body.classList.toggle('sidebar-open'); 
    if(menuToggle) menuToggle.setAttribute('aria-expanded', sidebar.classList.contains('active')); 
}
if(menuToggle) menuToggle.addEventListener('click', e => { 
    e.stopPropagation(); 
    toggleSidebar(); 
});
document.addEventListener('keydown', e => { 
    if(e.key === 'Escape' && sidebar.classList.contains('active')) { 
        sidebar.classList.remove('active'); 
        document.body.classList.remove('sidebar-open'); 
    }
});
document.addEventListener('click', e => { 
    if(window.innerWidth <= 992 && sidebar.classList.contains('active') && !sidebar.contains(e.target) && !menuToggle?.contains(e.target)) { 
        sidebar.classList.remove('active'); 
        document.body.classList.remove('sidebar-open'); 
    }
});
sidebar?.addEventListener('click', e => e.stopPropagation());

// ✅ Initialize on load
document.addEventListener('DOMContentLoaded', function() {
    loadRegions();
    const urlParams = new URLSearchParams(window.location.search);
    const initialSearch = urlParams.get('search');
    if (initialSearch && liveSearch) { 
        liveSearch.value = initialSearch; 
        liveSearch.dispatchEvent(new Event('input')); 
    }
});
</script>
</body>
</html>