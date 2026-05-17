<?php
session_start();
include "../component/connect.php";

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'super_admin') {
    header("Location: ../login/unified_login.php?role=super_admin");
    exit;
}
$message = [];

/* ===============================
   FETCH SCHOOLS WITHOUT SPORT TEACHER
   =============================== */
$stmt = $pdo->prepare("
    SELECT s.school_id, s.school_name 
    FROM schools s
    LEFT JOIN sport_teachers st ON s.school_id = st.school_id
    WHERE st.school_id IS NULL
    ORDER BY s.school_name ASC
");
$stmt->execute();
$schools = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   INSERT SPORT TEACHER
   =============================== */
if(isset($_POST['submit'])){
    $full_name = trim($_POST['full_name']);
    $gender    = $_POST['gender'];
    $phone     = trim($_POST['phone']);
    $email     = trim($_POST['email']);
    $school_id = $_POST['school_id'];
    
    // ✅ Handle profile image upload
    $profile_image = null;
    if(isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === 0){
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $filename = $_FILES['profile_image']['name'];
        $filetmp = $_FILES['profile_image']['tmp_name'];
        $fileext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if(in_array($fileext, $allowed)){
            $new_filename = 'spt_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $fileext;
            $upload_path = "../upload_img/" . $new_filename;
            
            if(move_uploaded_file($filetmp, $upload_path)){
                $profile_image = $new_filename;
            } else {
                $message[] = "Failed to upload profile image. Check folder permissions.";
            }
        } else {
            $message[] = "Invalid image format. Allowed: JPG, JPEG, PNG, GIF";
        }
    }

    // Basic Validation
    if(empty($full_name) || empty($gender) || empty($phone) || empty($email) || empty($school_id)){
        $message[] = "All fields are required!";
    } 
    // ✅ Phone validation: exactly 10 digits, numbers only
    elseif(!preg_match('/^[0-9]{10}$/', $phone)){
        $message[] = "Phone number must be exactly 10 digits (numbers only).";
    }
    else {
        // === CHECK 1: Email already exists? ===
        $check_email = $pdo->prepare("SELECT * FROM sport_teachers WHERE email = ?");
        $check_email->execute([$email]);

        if($check_email->rowCount() > 0){
            $message[] = "Error: This email is already registered for a Sport Teacher!";
        } 
        // === CHECK 2: School already has a Sport Teacher? ===
        else {
            $check_school = $pdo->prepare("SELECT * FROM sport_teachers WHERE school_id = ?");
            $check_school->execute([$school_id]);

            if($check_school->rowCount() > 0){
                $message[] = "This school already has a Sport Teacher assigned!";
            } 
            else {
                // Generate Teacher ID
                $last = $pdo->query("SELECT teacher_id FROM sport_teachers ORDER BY id DESC LIMIT 1")->fetchColumn();
                $num = $last ? (int)str_replace('SPT-', '', $last) + 1 : 1;
                $teacher_id = 'SPT-' . str_pad($num, 4, '0', STR_PAD_LEFT);

                // Get School Details
                $school_stmt = $pdo->prepare("SELECT * FROM schools WHERE school_id = ?");
                $school_stmt->execute([$school_id]);
                $school = $school_stmt->fetch(PDO::FETCH_ASSOC);

                $school_name  = $school['school_name'];
                $region       = $school['region'];
                $district     = $school['district'];
                $ward         = $school['ward'];

                // Generate Username
                $name_parts = explode(' ', strtolower($full_name));
                $username   = 'spt_' . implode('_', $name_parts);

                // Generate Password
                $name_clean = strtolower(str_replace(' ', '', $full_name));
                $name_short = substr($name_clean, 0, 8);
                $random_num = rand(10, 99);
                $password_plain = $name_short . $random_num;
                $password_hashed = password_hash($password_plain, PASSWORD_DEFAULT);

                // INSERT
                try {
                    $insert = $pdo->prepare("
                        INSERT INTO sport_teachers 
                        (teacher_id, username, full_name, gender, phone, email, profile_image,
                         school_id, school_name, region, district, ward, password)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");

                    $insert->execute([
                        $teacher_id, $username, $full_name, $gender, $phone, $email, $profile_image,
                        $school_id, $school_name, $region, $district, $ward, $password_hashed
                    ]);

                    $message[] = "Sport Teacher Registered Successfully!<br>
                                  <strong>Username:</strong> $username <br>
                                  <strong>Password:</strong> <span style='color:#dc2626'>$password_plain</span>";

                } catch(PDOException $e) {
                    $message[] = "Database Error: " . $e->getMessage();
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Sport Teacher</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">

    <style>
/* ===== FORM TITLE ===== */
.title {
    font-size: 2rem;
    color: #000;
    margin: 40px 0 10px;
    font-weight: 600;
    letter-spacing: 1px;
    position: relative;
    padding-bottom: 12px;
    display: block;
    width: 100%;
    transition: margin-left 0.3s ease;
}
.title::after {
    content: '';
    position: absolute;
    bottom: 0; left: 0; width: 100%; height: 1px;
    background: #000; border-radius: 2px;
}

/* ===== CONTENT WRAPPER ===== */
.content-wrapper {
    transition: margin-left 0.3s ease;
    position: relative;
    z-index: 1;
}

/* ===== FORM CONTAINER ===== */
.form-container {
    max-width: 700px;
    margin: 20px auto 40px;
    padding: 30px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.08);
    transition: margin-left 0.3s ease;
    position: relative;
}

/* ===== VIEW BUTTON ===== */
.view-btn {
    position: absolute;
    top: 15px; right: 15px;
    display: inline-flex; align-items: center; gap: 6px;
    padding: 8px 16px; background: #6c757d; color: white;
    text-decoration: none; border-radius: 6px;
    font-weight: 500; font-size: 0.85rem;
    transition: background 0.2s, transform 0.2s; z-index: 10;
}
.view-btn:hover { background: #5a6268; transform: translateY(-2px); }
.view-btn i { font-size: 0.9rem; }

/* ===== MESSAGE ALERTS ===== */
.message {
    max-width: 700px; margin: 20px auto 10px;
    padding: 14px 20px; border-left: 4px solid; border-radius: 6px;
    font-weight: 500; animation: slideIn 0.3s ease;
    transition: margin-left 0.3s ease; line-height: 1.5;
}
.message.success { background: #d4edda; color: #155724; border-color: #28a745; }
.message.error { background: #f8d7da; color: #721c24; border-color: #dc3545; }
@keyframes slideIn {
    from { opacity: 0; transform: translateY(-10px); }
    to { opacity: 1; transform: translateY(0); }
}

/* ===== FORM STYLING ===== */
form { display: flex; flex-direction: column; gap: 20px; margin-top: 35px; }
form label {
    font-weight: 600; color: #334155; font-size: 0.95rem;
    display: flex; align-items: center; gap: 4px; margin-bottom: 6px;
}
form label .required { color: #dc2626; font-weight: 700; }

input[type="text"], input[type="email"], input[type="tel"], input[type="file"], select {
    width: 100%; padding: 14px 16px;
    border: 2px solid #e2e8f0; border-radius: 8px;
    font-size: 1rem; color: #334155; background: #f8fafc;
    transition: border-color 0.2s, box-shadow 0.2s; box-sizing: border-box;
}
input[type="text"]:focus, input[type="email"]:focus, input[type="tel"]:focus, input[type="file"]:focus, select:focus {
    outline: none; border-color: #3b82f6; background: white;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}

/* ✅ Enhanced Phone Input Styles */
.input-phone-wrapper { position: relative; width: 100%; }
.input-phone-wrapper i.phone-icon {
    position: absolute; left: 16px; top: 50%; transform: translateY(-50%);
    color: #64748b; font-size: 1.1rem; pointer-events: none; z-index: 2;
    transition: color 0.3s ease;
}
.input-phone-wrapper input[name="phone"] { padding-left: 48px; }
.input-phone-wrapper input[name="phone"]:focus {
    border-color: #6366f1; box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.15);
}
.input-phone-wrapper input[name="phone"]:focus ~ i.phone-icon { color: #6366f1; }

/* Validation States */
.phone-hint {
    display: flex; align-items: center; gap: 6px; margin-top: 6px;
    font-size: 0.82rem; color: #64748b; padding: 4px 12px;
    background: #f8fafc; border-radius: 6px; border-left: 3px solid #cbd5e1;
    transition: all 0.3s ease;
}
.phone-hint i { font-size: 0.9rem; color: #94a3b8; }
.phone-hint.typing { border-left-color: #6366f1; background: #f0f4ff; color: #4338ca; }
.phone-hint.typing i { color: #6366f1; animation: pulse 1.5s infinite; }
.phone-hint.valid { border-left-color: #22c55e; background: #f0fdf4; color: #166534; font-weight: 500; }
.phone-hint.valid i { color: #22c55e; }
.phone-hint.invalid { border-left-color: #ef4444; background: #fef2f2; color: #b91c1c; font-weight: 500; }
.phone-hint.invalid i { color: #ef4444; }
.phone-counter {
    display: inline-flex; align-items: center; justify-content: center;
    min-width: 24px; height: 24px; padding: 0 6px;
    background: #e2e8f0; color: #475569; border-radius: 12px;
    font-size: 0.75rem; font-weight: 600; margin-left: auto; transition: all 0.3s ease;
}
.phone-hint.typing .phone-counter { background: #6366f1; color: white; }
.phone-hint.valid .phone-counter { background: #22c55e; color: white; }
.phone-hint.invalid .phone-counter { background: #ef4444; color: white; }

@keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.5; } }

/* ✅ File Input Styling */
input[type="file"] {
    padding: 10px 16px; background: white; cursor: pointer;
}
input[type="file"]::-webkit-file-upload-button {
    padding: 8px 16px; background: linear-gradient(135deg, #6366f1, #8b5cf6);
    color: white; border: none; border-radius: 6px; font-size: 0.9rem;
    font-weight: 500; cursor: pointer; margin-right: 12px; transition: transform 0.2s;
}
input[type="file"]::-webkit-file-upload-button:hover { transform: translateY(-1px); }

select {
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
    background-repeat: no-repeat; background-position: right 12px center;
    background-size: 16px; padding-right: 36px;
}
select:disabled { background: #f1f5f9; color: #94a3b8; cursor: not-allowed; }
input::placeholder { color: #94a3b8; font-style: italic; }

.btn {
    padding: 14px 28px; background: linear-gradient(135deg, #3b82f6, #1e40af);
    color: white; border: none; border-radius: 8px; font-size: 1rem; font-weight: 600;
    cursor: pointer; transition: transform 0.2s, box-shadow 0.2s; margin-top: 10px;
    align-self: center; width: auto; min-width: 200px;
}
.btn:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(59, 130, 246, 0.4); }
.btn:active { transform: translateY(0); }

/* ===== SIDEBAR STYLES ===== */
.sidebar {
    position: fixed; top: 80px; left: -280px; width: 280px;
    height: calc(100vh - 65px); background: white;
    box-shadow: 2px 0 10px rgba(0,0,0,0.1); z-index: 1000;
    transition: left 0.3s ease; overflow-y: auto; padding: 20px 0;
}
.sidebar.active { left: 0; }

@media (min-width: 993px) {
    body.sidebar-open .title, body.sidebar-open .message, body.sidebar-open .form-container {
        margin-left: calc(280px + 2rem);
    }
}
@media (max-width: 992px) {
    .navbar h1 { display: none !important; }
    .title, .message, .form-container { margin-left: 0 !important; }
    body.sidebar-open::before {
        content: ''; position: fixed; top: 65px; left: 0; right: 0; bottom: 0;
        background: rgba(0,0,0,0.4); z-index: 999; animation: fadeIn 0.2s ease;
    }
    @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
}

/* ===== RESPONSIVE ===== */
@media (max-width: 768px) {
    .form-container { margin: 100px 15px 30px !important; padding: 25px 20px; }
    .view-btn { position: static; display: inline-flex; margin: 0 auto 20px; justify-content: center; }
    form { margin-top: 0; }
    .message { max-width: 100%; margin-left: 0 !important; margin-right: 0 !important; }
    input[type="text"], input[type="email"], input[type="tel"], input[type="file"], select {
        padding: 12px 14px; font-size: 0.95rem;
    }
    .btn { width: 100%; max-width: 280px; padding: 12px 24px; }
}
@media (max-width: 480px) {
    .form-container { padding: 20px 15px; margin-top: 95px !important; }
    .title { font-size: 1.3rem; }
    form label { font-size: 0.9rem; }
    input[type="text"], input[type="email"], input[type="tel"], input[type="file"], select {
        padding: 10px 12px; font-size: 0.9rem;
    }
    .btn { font-size: 0.95rem; padding: 10px 20px; }
    .view-btn { width: 100%; justify-content: center; padding: 10px 20px; }
    .input-phone-wrapper input[name="phone"] { padding-left: 42px; padding: 10px 12px 10px 42px; }
    .input-phone-wrapper i.phone-icon { left: 12px; font-size: 0.95rem; }
}
@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after { animation-duration: 0.01ms !important; transition-duration: 0.01ms !important; }
}
    </style>
</head>
<body>

<?php include 'super_admin_header.php'; ?>

<div class="content-wrapper">
    <h1 class="title">Sport Teacher</h1>

    <?php
    if(!empty($message)){
        foreach($message as $msg){
            $class = strpos($msg, 'Successfully') !== false ? 'success' : 'error';
            echo '<div class="message ' . $class . '">' . $msg . '</div>';
        }
    }
    ?>

    <div class="form-container">
        <a href="admin_view_sporty_teacher.php" class="view-btn">
            <i class="fas fa-eye"></i> View Teachers
        </a>

        <!-- ✅ enctype is REQUIRED for file uploads -->
        <form method="POST" enctype="multipart/form-data">
            <label>Full Name <span class="required">*</span></label>
            <input type="text" name="full_name" placeholder="Enter full name" required 
                   value="<?= isset($_POST['full_name']) ? htmlspecialchars($_POST['full_name']) : '' ?>">

            <label>Gender <span class="required">*</span></label>
            <select name="gender" required>
                <option value="">Select Gender</option>
                <option value="Male" <?= isset($_POST['gender']) && $_POST['gender']=='Male' ? 'selected' : '' ?>>Male</option>
                <option value="Female" <?= isset($_POST['gender']) && $_POST['gender']=='Female' ? 'selected' : '' ?>>Female</option>
            </select>

            <!-- ✅ Enhanced Phone Input -->
            <label>Phone Number <span class="required">*</span></label>
            <div class="input-phone-wrapper">
                <i class="fas fa-phone phone-icon"></i>
                <input type="tel" name="phone" placeholder="7XXXXXXXXX" required 
                       pattern="[0-9]{10}" maxlength="10" minlength="10"
                       value="<?= isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : '' ?>"
                       autocomplete="tel">
            </div>
            <small class="phone-hint" id="phoneHint">
                <i class="fas fa-info-circle"></i>
                <span>Enter exactly 10 digits (numbers only)</span>
                <span class="phone-counter" id="phoneCounter">0/10</span>
            </small>

            <label>Email Address <span class="required">*</span></label>
            <input type="email" name="email" placeholder="Enter email address" required 
                   value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>">

            <!-- ✅ Profile Image Upload (Placed after email) -->
            <label>Profile Photo</label>
            <input type="file" name="profile_image" accept="image/jpeg, image/jpg, image/png, image/gif">
            <small style="display:block; margin-top:5px; color:#64748b; font-size:0.85rem;">
                <i class="fas fa-info-circle"></i> Optional. Max 5MB. Formats: JPG, PNG, GIF
            </small>

            <label>Select School (Only schools without Sport Teacher) <span class="required">*</span></label>
            <select name="school_id" required>
                <option value="">-- Select School --</option>
                <?php if(count($schools) > 0): ?>
                    <?php foreach($schools as $school): ?>
                        <option value="<?= $school['school_id']; ?>" 
                            <?= isset($_POST['school_id']) && $_POST['school_id']==$school['school_id'] ? 'selected' : '' ?>>
                            <?= $school['school_id']; ?> - <?= htmlspecialchars($school['school_name']); ?>
                        </option>
                    <?php endforeach; ?>
                <?php else: ?>
                    <option value="" disabled>No schools available without a Sport Teacher</option>
                <?php endif; ?>
            </select>

            <input type="submit" name="submit" value="Register Sport Teacher" class="btn">
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // ===== Enhanced Phone Number Validation =====
    const phoneInput = document.querySelector('input[name="phone"]');
    const phoneHint = document.getElementById('phoneHint');
    const phoneCounter = document.getElementById('phoneCounter');
    const phoneIcon = document.querySelector('.input-phone-wrapper i.phone-icon');
    
    if (phoneInput) {
        phoneInput.addEventListener('input', function() {
            // Allow only digits
            let val = this.value.replace(/[^0-9]/g, '');
            if (val.length > 10) val = val.slice(0, 10);
            this.value = val;
            updatePhoneFeedback(val);
        });

        phoneInput.addEventListener('focus', function() {
            phoneHint.classList.remove('valid', 'invalid');
            phoneHint.classList.add('typing');
        });

        phoneInput.addEventListener('blur', function() {
            validatePhoneFormat(this.value);
        });

        updatePhoneFeedback(phoneInput.value);
    }

    function updatePhoneFeedback(value) {
        const length = value.length;
        if (phoneCounter) phoneCounter.textContent = `${length}/10`;
        
        if (phoneHint) {
            phoneHint.classList.remove('typing', 'valid', 'invalid');
            if (length === 0) {
                phoneHint.innerHTML = `<i class="fas fa-info-circle"></i><span>Enter exactly 10 digits (numbers only)</span><span class="phone-counter">0/10</span>`;
            } else if (length < 10) {
                phoneHint.classList.add('typing');
                phoneHint.innerHTML = `<i class="fas fa-hourglass-half"></i><span>${10 - length} more digit${10 - length > 1 ? 's' : ''} needed</span><span class="phone-counter">${length}/10</span>`;
            } else {
                phoneHint.classList.add('valid');
                phoneHint.innerHTML = `<i class="fas fa-check-circle"></i><span>✓ Valid phone number format</span><span class="phone-counter">10/10</span>`;
            }
        }
        if (phoneIcon) {
            phoneIcon.style.color = length === 10 ? '#22c55e' : length > 0 ? '#6366f1' : '#64748b';
        }
    }

    function validatePhoneFormat(value) {
        const isValid = /^[0-9]{10}$/.test(value);
        if (phoneHint && value.length > 0) {
            phoneHint.classList.remove('typing', 'valid', 'invalid');
            if (isValid) {
                phoneHint.classList.add('valid');
                phoneHint.innerHTML = `<i class="fas fa-check-circle"></i><span>✓ Valid phone number</span><span class="phone-counter">10/10</span>`;
            } else {
                phoneHint.classList.add('invalid');
                phoneHint.innerHTML = `<i class="fas fa-exclamation-circle"></i><span>Must be exactly 10 digits</span><span class="phone-counter">${value.length}/10</span>`;
            }
        }
    }

    // ===== Sidebar Toggle (Existing) =====
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    
    function toggleSidebar() {
        sidebar.classList.toggle('active');
        document.body.classList.toggle('sidebar-open');
        if (menuToggle) menuToggle.setAttribute('aria-expanded', sidebar.classList.contains('active'));
    }

    if (menuToggle) {
        menuToggle.addEventListener('click', function(e) { e.stopPropagation(); toggleSidebar(); });
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && sidebar.classList.contains('active')) {
            sidebar.classList.remove('active'); document.body.classList.remove('sidebar-open');
        }
    });

    document.addEventListener('click', function(e) {
        if (window.innerWidth <= 992 && sidebar.classList.contains('active') &&
            !sidebar.contains(e.target) && !menuToggle?.contains(e.target)) {
            sidebar.classList.remove('active'); document.body.classList.remove('sidebar-open');
        }
    });

    sidebar?.addEventListener('click', function(e) { e.stopPropagation(); });
});
</script>
</body>
</html>