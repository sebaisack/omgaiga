<?php
session_start();
include "../component/connect.php";

// Ensure Super Admin is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'super_admin') {
    header("Location: ../login/unified_login.php?role=super_admin");
    exit;
}

$message = [];

/* ===============================
   FETCH SCHOOLS WITHOUT HEAD TEACHER
   =============================== */
$stmt = $pdo->prepare("
    SELECT school_id, school_name
    FROM schools
    WHERE school_id NOT IN (
        SELECT school_id FROM head_teachers
    )
    ORDER BY school_name ASC
");
$stmt->execute();
$schools = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   REGISTER HEAD TEACHER
   =============================== */
if(isset($_POST['submit'])){
    $full_name = trim($_POST['full_name']);
    $email     = trim($_POST['email']);
    $phone     = trim($_POST['phone'] ?? '');
    $school_id = $_POST['school_id'];

    // ✅ Handle profile image upload
    $profile_image = null;
    if(isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === 0){
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $filename = $_FILES['profile_image']['name'];
        $filetmp = $_FILES['profile_image']['tmp_name'];
        $fileext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if(in_array($fileext, $allowed)){
            $new_filename = 'ht_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $fileext;
            $upload_dir = __DIR__ . "/../upload_img/";
            $upload_path = $upload_dir . $new_filename;
            
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            
            if(move_uploaded_file($filetmp, $upload_path)){
                $profile_image = $new_filename;
            } else {
                $message[] = "Failed to upload profile image.";
            }
        } else {
            $message[] = "Invalid image format. Allowed: JPG, JPEG, PNG, GIF";
        }
    }

    // Check if school already has a head teacher
    $check = $pdo->prepare("SELECT * FROM head_teachers WHERE school_id = ?");
    $check->execute([$school_id]);

    if($check->rowCount() > 0){
        $message[] = "This school already has a Head Teacher!";
    }
    // ✅ Phone validation - exactly 10 digits
    elseif(!preg_match('/^[0-9]{10}$/', $phone)){
        $message[] = "Phone number must be exactly 10 digits (numbers only).";
    }
    else {
        // Generate teacher ID
        $last = $pdo->query("SELECT teacher_id FROM head_teachers ORDER BY id DESC LIMIT 1")->fetchColumn();
        $num = $last ? (int)str_replace('HT-', '', $last) + 1 : 1;
        $teacher_id = 'HT-' . str_pad($num, 4, '0', STR_PAD_LEFT);

        // Generate username automatically
        $name_parts = explode(' ', strtolower($full_name));
        $username = 'ht_' . implode('_', $name_parts);

        // ✅ NEW: Generate password from name + numbers
        // Format: first 6 chars of name (no spaces) + random 3-digit number
        $name_clean = strtolower(str_replace(' ', '', $full_name));
        $name_part = substr($name_clean, 0, 6);  // Take first 6 letters
        $random_num = rand(100, 999);             // Random 3-digit number
        $password_plain = $name_part . $random_num;  // e.g., "johndo456"
        
        $password_hashed = password_hash($password_plain, PASSWORD_DEFAULT);

        // Get school name
        $school_name = '';
        foreach($schools as $school){
            if($school['school_id'] == $school_id){
                $school_name = $school['school_name'];
                break;
            }
        }

        // Insert into head_teachers
        $insert = $pdo->prepare("
            INSERT INTO head_teachers
            (teacher_id, username, full_name, email, phone, profile_image, school_id, school_name, password)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insert->execute([
            $teacher_id, 
            $username, 
            $full_name, 
            $email,
            $phone,
            $profile_image,
            $school_id,
            $school_name,
            $password_hashed
        ]);

        $message[] = "Head Teacher Registered Successfully!<br>
                      Username: <strong>$username</strong> | 
                      Password: <strong style='color:#dc2626'>$password_plain</strong><br>
                      <small style='display:block; margin-top:5px; color:#64748b;'>
                      
                      </small>";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register Head Teacher</title>

<link rel="stylesheet" href="../css/admin.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">

<style>
/* ===== FORM TITLE ===== */
.title { font-size: 2rem; color: #000; margin: 40px 0 10px; font-weight: 600; letter-spacing: 1px; position: relative; padding-bottom: 12px; display: block; width: 100%; transition: margin-left 0.3s ease; }
.title::after { content: ''; position: absolute; bottom: 0; left: 0; width: 100%; height: 1px; background: #000; border-radius: 2px; }

/* ===== CONTENT WRAPPER ===== */
.content-wrapper { transition: margin-left 0.3s ease; position: relative; z-index: 1; }

/* ===== FORM CONTAINER ===== */
.form-container { max-width: 700px; margin: 20px auto 40px; padding: 30px; background: white; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); transition: margin-left 0.3s ease; position: relative; }

/* ===== VIEW BUTTON ===== */
.view-btn { position: absolute; top: 15px; right: 15px; display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px; background: #6c757d; color: white; text-decoration: none; border-radius: 6px; font-weight: 500; font-size: 0.85rem; transition: background 0.2s, transform 0.2s; z-index: 10; }
.view-btn:hover { background: #5a6268; transform: translateY(-2px); }
.view-btn i { font-size: 0.9rem; }

/* ===== MESSAGE ALERTS ===== */
.message { max-width: 700px; margin: 20px auto 10px; padding: 14px 20px; background: #d4edda; color: #155724; border-radius: 6px; font-weight: 500; animation: slideIn 0.3s ease; transition: margin-left 0.3s ease; line-height: 1.5; }
@keyframes slideIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }

/* ===== FORM STYLING ===== */
form { display: flex; flex-direction: column; gap: 20px; margin-top: 35px; }
form label { font-weight: 600; color: #334155; font-size: 0.95rem; display: flex; align-items: center; gap: 4px; margin-bottom: 6px; }

input[type="text"], input[type="email"], input[type="tel"], input[type="file"], select {
    width: 100%; padding: 14px 16px; border: 2px solid #e2e8f0; border-radius: 8px;
    font-size: 1rem; color: #334155; background: #f8fafc; transition: border-color 0.2s, box-shadow 0.2s; box-sizing: border-box;
}
input[type="text"]:focus, input[type="email"]:focus, input[type="tel"]:focus, input[type="file"]:focus, select:focus {
    outline: none; border-color: #3b82f6; background: white; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}

/* ✅ Enhanced Phone Input Styles */
.input-phone-wrapper { position: relative; width: 100%; }
.input-phone-wrapper i.phone-icon {
    position: absolute; left: 16px; top: 50%; transform: translateY(-50%);
    color: #64748b; font-size: 1.1rem; pointer-events: none; z-index: 2; transition: color 0.3s ease;
}
.input-phone-wrapper input[name="phone"] { padding-left: 48px; }
.input-phone-wrapper input[name="phone"]:focus { border-color: #6366f1; box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.15); }
.input-phone-wrapper input[name="phone"]:focus ~ i.phone-icon { color: #6366f1; }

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
input[type="file"] { padding: 10px 16px; background: white; cursor: pointer; }
input[type="file"]::-webkit-file-upload-button {
    padding: 8px 16px; background: linear-gradient(135deg, #6366f1, #8b5cf6);
    color: white; border: none; border-radius: 6px; font-size: 0.9rem;
    font-weight: 500; cursor: pointer; margin-right: 12px; transition: transform 0.2s;
}
input[type="file"]::-webkit-file-upload-button:hover { transform: translateY(-1px); }

select {
    appearance: none;
    background-image: url("image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
    background-repeat: no-repeat; background-position: right 12px center; background-size: 16px; padding-right: 36px;
}
input::placeholder { color: #94a3b8; font-style: italic; }

/* Submit Button */
input[type="submit"] {
    padding: 14px 28px; background: linear-gradient(135deg, #3b82f6, #1e40af);
    color: white; border: none; border-radius: 8px; font-size: 1rem; font-weight: 600;
    cursor: pointer; transition: transform 0.2s, box-shadow 0.2s; margin-top: 10px;
    align-self: center; width: auto; min-width: 200px;
}
input[type="submit"]:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(59, 130, 246, 0.4); }
input[type="submit"]:active { transform: translateY(0); }

/* ===== SIDEBAR ===== */
.sidebar { position: fixed; top: 80px; left: -280px; width: 280px; height: calc(100vh - 65px); background: white; box-shadow: 2px 0 10px rgba(0,0,0,0.1); z-index: 1000; transition: left 0.3s ease; overflow-y: auto; padding: 20px 0; }
.sidebar.active { left: 0; }
@media (min-width: 993px) { body.sidebar-open .title, body.sidebar-open .message, body.sidebar-open .form-container { margin-left: calc(280px + 2rem); } }
@media (max-width: 992px) {
    .navbar h1 { display: none !important; }
    .title, .message, .form-container { margin-left: 0 !important; }
    .view-btn { position: static; display: inline-flex; margin: 0 auto 20px; justify-content: center; }
    form { margin-top: 0; }
    body.sidebar-open::before { content: ''; position: fixed; top: 65px; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.4); z-index: 999; animation: fadeIn 0.2s ease; }
    @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
}

/* ===== RESPONSIVE ===== */
@media (max-width: 768px) {
    .form-container { margin: 100px 15px 30px !important; padding: 25px 20px; }
    .message { max-width: 100%; margin-left: 0 !important; margin-right: 0 !important; }
    input[type="text"], input[type="email"], input[type="tel"], input[type="file"], select { padding: 12px 14px; font-size: 0.95rem; }
    input[type="submit"] { width: 100%; max-width: 280px; padding: 12px 24px; }
    .input-phone-wrapper input[name="phone"] { padding-left: 44px; }
    .input-phone-wrapper i.phone-icon { left: 14px; font-size: 1rem; }
}
@media (max-width: 480px) {
    .form-container { padding: 20px 15px; margin-top: 95px !important; }
    .title { font-size: 1.3rem; }
    form label { font-size: 0.9rem; }
    input[type="text"], input[type="email"], input[type="tel"], input[type="file"], select { padding: 10px 12px; font-size: 0.9rem; }
    input[type="submit"] { font-size: 0.95rem; padding: 10px 20px; }
    .view-btn { width: 100%; justify-content: center; padding: 10px 20px; }
    .input-phone-wrapper input[name="phone"] { padding-left: 42px; padding: 10px 12px 10px 42px; }
    .input-phone-wrapper i.phone-icon { left: 12px; font-size: 0.95rem; }
}

/* ===== ACCESSIBILITY ===== */
input:focus-visible, select:focus-visible, input[type="submit"]:focus-visible, .view-btn:focus-visible { outline: 2px solid #3b82f6; outline-offset: 2px; }
input:disabled, select:disabled { background: #f1f5f9; color: #94a3b8; cursor: not-allowed; }
@media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: 0.01ms !important; transition-duration: 0.01ms !important; } }
@media print { .navbar, .sidebar, .menu-toggle, .view-btn { display: none !important; } .form-container { margin: 0 !important; box-shadow: none; border: 1px solid #ccc; max-width: 100%; } input[type="submit"] { background: #333 !important; color: white !important; } }
</style>
</head>
<body>

<?php include 'super_admin_header.php'; ?>

<div class="content-wrapper">
    <h1 class="title">Register Head Teacher</h1>

    <?php if(!empty($message)): ?>
        <?php foreach($message as $msg): echo '<div class="message">'.$msg.'</div>'; endforeach; ?>
    <?php endif; ?>

    <div class="form-container">
        <a href="super_admin_head_teacher_view.php" class="view-btn">
            <i class="fas fa-eye"></i> View Teachers
        </a>

        <!-- ✅ enctype for file upload -->
        <form method="POST" enctype="multipart/form-data">
            <input type="text" name="full_name" placeholder="Full Name" required>

            <input type="email" name="email" placeholder="Email" required>

            <!-- ✅ Phone Input with Icon & Validation -->
            <div class="input-phone-wrapper">
                <i class="fas fa-phone phone-icon"></i>
                <input type="tel" name="phone" id="phoneInput" placeholder="7XXXXXXXXX" required 
                       pattern="[0-9]{10}" maxlength="10" minlength="10"
                       value="<?= isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : '' ?>"
                       autocomplete="tel">
            </div>
            <small class="phone-hint" id="phoneHint">
                <i class="fas fa-info-circle"></i>
                <span>Enter exactly 10 digits (numbers only)</span>
                <span class="phone-counter" id="phoneCounter">0/10</span>
            </small>

            <!-- ✅ Profile Image Upload -->
            <label>Profile Photo</label>
            <input type="file" name="profile_image" accept="image/jpeg, image/jpg, image/png, image/gif">
            <small style="display:block; margin-top:5px; color:#64748b; font-size:0.85rem;">
                <i class="fas fa-info-circle"></i> Optional. Max 5MB. Formats: JPG, PNG, GIF
            </small>

            <label>Select School</label>
            <select name="school_id" required>
                <option value="">Select School</option>
                <?php foreach($schools as $school): ?>
                <option value="<?= $school['school_id']; ?>">
                    <?= htmlspecialchars($school['school_name']); ?> (<?= $school['school_id']; ?>)
                </option>
                <?php endforeach; ?>
            </select>

            <input type="submit" name="submit" value="Register Head Teacher">
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // ===== Sidebar Toggle =====
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    
    function toggleSidebar() {
        sidebar.classList.toggle('active');
        document.body.classList.toggle('sidebar-open');
        if (menuToggle) {
            const isExpanded = sidebar.classList.contains('active');
            menuToggle.setAttribute('aria-expanded', isExpanded);
        }
    }

    if (menuToggle) {
        menuToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            toggleSidebar();
        });
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && sidebar.classList.contains('active')) {
            sidebar.classList.remove('active');
            document.body.classList.remove('sidebar-open');
        }
    });

    document.addEventListener('click', function(e) {
        if (window.innerWidth <= 992 && 
            sidebar.classList.contains('active') &&
            !sidebar.contains(e.target) && 
            !menuToggle?.contains(e.target)) {
            sidebar.classList.remove('active');
            document.body.classList.remove('sidebar-open');
        }
    });

    sidebar?.addEventListener('click', function(e) { e.stopPropagation(); });
    
    // ===== ✅ Phone Number Validation =====
    const phoneInput = document.getElementById('phoneInput');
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
});
</script>
</body>
</html>