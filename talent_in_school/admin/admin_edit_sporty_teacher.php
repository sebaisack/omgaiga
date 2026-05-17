<?php
session_start();
include "../component/connect.php";

// 🔐 Role Check
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'super_admin') {
    header("Location: ../login/unified_login.php?role=super_admin");
    exit;
}

// 📥 Get Teacher ID
$id = $_GET['id'] ?? null;
if (!$id || !is_numeric($id)) {
    header("Location: admin_view_sporty_teacher.php");
    exit;
}

// 🔍 Fetch Current Teacher Data
$stmt = $pdo->prepare("SELECT * FROM sport_teachers WHERE id = ?");
$stmt->execute([$id]);
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$teacher) {
    header("Location: admin_view_sporty_teacher.php");
    exit;
}

/* ============================================
   🔄 PROCESS FORM SUBMISSION
   ============================================ */
$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1️⃣ Capture POST data (preserve on validation error)
    $full_name = trim($_POST['full_name'] ?? '');
    $gender    = $_POST['gender'] ?? '';
    $phone     = trim($_POST['phone'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $school_id = $_POST['school_id'] ?? '';

    // 2️⃣ Validation
    if (empty($full_name)) $errors[] = "Full name is required.";
    if (empty($gender)) $errors[] = "Gender is required.";
    if (!preg_match('/^[0-9]{10}$/', $phone)) $errors[] = "Phone number must be exactly 10 digits.";
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Valid email address is required.";
    if (empty($school_id)) $errors[] = "School selection is required.";

    // 3️⃣ Check Email Uniqueness (exclude current teacher)
    $check_email = $pdo->prepare("SELECT id FROM sport_teachers WHERE email = ? AND id != ?");
    $check_email->execute([$email, $id]);
    if ($check_email->rowCount() > 0) {
        $errors[] = "This email is already registered to another teacher.";
    }

    // 4️⃣ Check School Availability (exclude current teacher)
    $check_school = $pdo->prepare("SELECT id FROM sport_teachers WHERE school_id = ? AND id != ?");
    $check_school->execute([$school_id, $id]);
    if ($check_school->rowCount() > 0) {
        $errors[] = "This school already has another Sport Teacher assigned.";
    }

    // 5️⃣ If Valid, Proceed with Update
    if (empty($errors)) {
        try {
            // ✅ PRESERVE existing image if no new one uploaded
            $profile_image = $teacher['profile_image'];
            
            if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                $ext = strtolower(pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION));
                
                if (in_array($ext, $allowed)) {
                    $new_filename = 'spt_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    $upload_dir = __DIR__ . "/../upload_img/";
                    $upload_path = $upload_dir . $new_filename;
                    
                    if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
                    
                    if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $upload_path)) {
                        $profile_image = $new_filename;
                        // 🗑️ Delete old image if it exists
                        if ($teacher['profile_image'] && file_exists($upload_dir . $teacher['profile_image'])) {
                            @unlink($upload_dir . $teacher['profile_image']);
                        }
                    } else {
                        $errors[] = "Failed to upload image. Check folder permissions.";
                    }
                } else {
                    $errors[] = "Invalid image format. Allowed: JPG, PNG, GIF.";
                }
            }

            // Only proceed if no upload errors
            if (empty($errors)) {
                // 🏫 Fetch school details for denormalized fields
                $sch = $pdo->prepare("SELECT school_name, region, district, ward FROM schools WHERE school_id = ?");
                $sch->execute([$school_id]);
                $school = $sch->fetch(PDO::FETCH_ASSOC);

                if ($school) {
                    // ✅ UPDATE ALL FIELDS EXPLICITLY
                    $update = $pdo->prepare("
                        UPDATE sport_teachers 
                        SET full_name = ?, gender = ?, phone = ?, email = ?, profile_image = ?, 
                            school_id = ?, school_name = ?, region = ?, district = ?, ward = ? 
                        WHERE id = ?
                    ");
                    
                    $update->execute([
                        $full_name, $gender, $phone, $email, $profile_image,
                        $school_id, $school['school_name'], $school['region'], 
                        $school['district'], $school['ward'], $id
                    ]);

                    // 🎉 Success → Redirect
                    header("Location: admin_view_sporty_teacher.php?msg=updated");
                    exit;
                } else {
                    $errors[] = "Selected school not found in database.";
                }
            }
        } catch (PDOException $e) {
            error_log("Update Error: " . $e->getMessage());
            $errors[] = "Database error. Please try again.";
        }
    }
}

/* ============================================
   📝 PREPARE FORM VALUES (Prioritize POST, fallback to DB)
   ============================================ */
$form_name     = $_POST['full_name'] ?? $teacher['full_name'];
$form_gender   = $_POST['gender'] ?? $teacher['gender'];
$form_phone    = $_POST['phone'] ?? $teacher['phone'];
$form_email    = $_POST['email'] ?? $teacher['email'];
$form_school   = $_POST['school_id'] ?? $teacher['school_id'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Sport Teacher</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    <style>
        .title { font-size: 2rem; color: #000; margin: 40px 0 10px; font-weight: 600; position: relative; padding-bottom: 12px; transition: margin-left 0.3s ease; }
        .title::after { content: ''; position: absolute; bottom: 0; left: 0; width: 100%; height: 1px; background: #000; }
        .content-wrapper { position: relative; z-index: 1; transition: margin-left 0.3s ease; }
        .form-container { max-width: 700px; margin: 20px auto 40px; padding: 30px; background: white; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
        
        .message { max-width: 700px; margin: 10px auto 15px; padding: 14px; border-radius: 8px; border-left: 4px solid; }
        .message.error { background: #fee2e2; color: #b91c1c; border-color: #ef4444; }
        
        form { display: flex; flex-direction: column; gap: 18px; margin-top: 20px; }
        label { font-weight: 600; color: #334155; margin-bottom: 6px; display: block; }
        .required { color: #dc2626; }
        
        input[type="text"], input[type="email"], input[type="tel"], select, input[type="file"] { 
            width: 100%; padding: 12px 16px; border: 2px solid #e2e8f0; border-radius: 8px; 
            font-size: 1rem; background: #f8fafc; transition: all 0.2s; box-sizing: border-box; 
        }
        input:focus, select:focus { border-color: #3b82f6; background: white; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15); outline: none; }
        
        .current-image-preview { width: 80px; height: 80px; border-radius: 50%; object-fit: cover; border: 2px solid #e2e8f0; margin-bottom: 10px; display: block; }
        
        .btn-group { display: flex; gap: 12px; margin-top: 10px; flex-wrap: wrap; }
        .btn { padding: 12px 24px; border: none; border-radius: 8px; font-weight: 500; cursor: pointer; transition: all 0.2s; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
        .btn-primary { background: linear-gradient(135deg, #3b82f6, #1e40af); color: white; }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(59, 130, 246, 0.4); }
        .btn-outline { background: white; color: #6c757d; border: 2px solid #6c757d; }
        .btn-outline:hover { background: #f8fafc; }
        
        .sidebar { position: fixed; top: 80px; left: -280px; width: 280px; height: calc(100vh - 65px); background: white; box-shadow: 2px 0 10px rgba(0,0,0,0.1); z-index: 1000; transition: left 0.3s ease; overflow-y: auto; padding: 20px 0; }
        .sidebar.active { left: 0; }
        
        @media (min-width: 993px) { body.sidebar-open .title, body.sidebar-open .form-container, body.sidebar-open .message { margin-left: calc(280px + 2rem); } }
        @media (max-width: 992px) { .navbar h1 { display: none !important; } .title, .form-container, .message { margin-left: 0 !important; } .form-container { padding: 20px; } .btn-group { flex-direction: column; } .btn { width: 100%; justify-content: center; } }
        @media (max-width: 480px) { .form-container { padding: 15px; margin: 15px auto 30px; } input, select { font-size: 0.95rem; padding: 10px 14px; } }
    </style>
</head>
<body>
<?php include 'super_admin_header.php'; ?>

<div class="content-wrapper">
    <h1 class="title">Update Sport Teacher</h1>
    
    <?php if(!empty($errors)): ?>
        <div class="message error">
            <i class="fas fa-exclamation-circle"></i> 
            <?= implode('<br>', array_map('htmlspecialchars', $errors)); ?>
        </div>
    <?php endif; ?>

    <div class="form-container">
        <form method="POST" enctype="multipart/form-data" id="updateForm">
            <label>Full Name <span class="required">*</span></label>
            <input type="text" name="full_name" value="<?= htmlspecialchars($form_name) ?>" required>

            <label>Gender <span class="required">*</span></label>
            <select name="gender" required>
                <option value="">Select Gender</option>
                <option value="Male" <?= $form_gender === 'Male' ? 'selected' : '' ?>>Male</option>
                <option value="Female" <?= $form_gender === 'Female' ? 'selected' : '' ?>>Female</option>
            </select>

            <label>Phone Number <span class="required">*</span></label>
            <input type="tel" name="phone" id="phoneInput" placeholder="7XXXXXXXXX" value="<?= htmlspecialchars($form_phone) ?>" required pattern="[0-9]{10}" maxlength="10" minlength="10">
            <small style="display:block; margin-top:4px; color:#64748b; font-size:0.85rem;">Exactly 10 digits (numbers only)</small>

            <label>Email Address <span class="required">*</span></label>
            <input type="email" name="email" value="<?= htmlspecialchars($form_email) ?>" required>

            <label>School <span class="required">*</span></label>
            <select name="school_id" required>
                <option value="">-- Select School --</option>
                <?php
                $schools_stmt = $pdo->query("SELECT school_id, school_name FROM schools ORDER BY school_name ASC");
                while($sch = $schools_stmt->fetch(PDO::FETCH_ASSOC)):
                ?>
                    <option value="<?= $sch['school_id'] ?>" <?= $form_school == $sch['school_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($sch['school_id']) ?> - <?= htmlspecialchars($sch['school_name']) ?>
                    </option>
                <?php endwhile; ?>
            </select>

            <label>Profile Photo</label>
            <?php if($teacher['profile_image'] && file_exists("../upload_img/".$teacher['profile_image'])): ?>
                <img src="../upload_img/<?= htmlspecialchars($teacher['profile_image']) ?>" class="current-image-preview" alt="Current">
                <div style="margin-bottom:8px; font-size:0.9rem; color:#64748b;">Current photo (upload new to replace)</div>
            <?php endif; ?>
            <input type="file" name="profile_image" accept="image/jpeg, image/jpg, image/png, image/gif">
            <small style="display:block; margin-top:4px; color:#64748b; font-size:0.85rem;">JPG, PNG, GIF • Max 5MB</small>

            <div class="btn-group">
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Changes</button>
                <a href="admin_view_sporty_teacher.php" class="btn btn-outline"><i class="fas fa-times"></i> Cancel</a>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Sidebar Toggle
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    function toggleSidebar() { 
        sidebar.classList.toggle('active'); 
        document.body.classList.toggle('sidebar-open'); 
        if(menuToggle) menuToggle.setAttribute('aria-expanded', sidebar.classList.contains('active')); 
    }
    if(menuToggle) menuToggle.addEventListener('click', e => { e.stopPropagation(); toggleSidebar(); });
    document.addEventListener('keydown', e => { if(e.key==='Escape' && sidebar.classList.contains('active')) { sidebar.classList.remove('active'); document.body.classList.remove('sidebar-open'); }});
    document.addEventListener('click', e => { if(window.innerWidth<=992 && sidebar.classList.contains('active') && !sidebar.contains(e.target) && !menuToggle?.contains(e.target)) { sidebar.classList.remove('active'); document.body.classList.remove('sidebar-open'); }});
    sidebar?.addEventListener('click', e => e.stopPropagation());

    // Phone Input: Numbers Only + Max 10
    const phoneInput = document.getElementById('phoneInput');
    if(phoneInput) {
        phoneInput.addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);
        });
    }
});
</script>
</body>
</html>