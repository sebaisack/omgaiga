<?php
ob_start();
session_start();

/* ============================================
   CONFIGURATION
============================================ */
$base_path = '/talent_in_school';

include "../component/connect.php";

$messages = [];

/* ============================================
   AUTO FILL REMEMBERED USER
============================================ */
$remembered_identifier = $_COOKIE['remembered_identifier'] ?? '';
$remembered_password   = $_COOKIE['remembered_password'] ?? '';

/* ============================================
   REDIRECT IF USER ALREADY LOGGED IN
============================================ */
if (isset($_SESSION['user_role'])) {

    $redirect_map = [
        'super_admin'      => $base_path . '/admin/super_admin_home.php',
        'district_manager' => $base_path . '/district_manager/district_manager_dashboard.php',
        'ward_manager'     => $base_path . '/ward_manager/ward_manager_dashboard.php',
        'sport_teacher'    => $base_path . '/sport_teacher/sport_teacher_dashboard.php',
        'student'          => $base_path . '/students/student_dashboard.php'
    ];

    header("Location: " . $redirect_map[$_SESSION['user_role']]);
    exit;
}

/* ============================================
   LOGIN PROCESS
============================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_submit'])) {

    $identifier = trim($_POST['identifier'] ?? '');
    $password   = trim($_POST['password'] ?? '');

    $login_error = '';

    if (empty($identifier) || empty($password)) {

        $login_error = "Please fill in all fields.";

    } else {

        $authenticated = false;
        $detected_role = '';
        $user_data = [];

        /* ============================================
           SUPER ADMIN LOGIN
        ============================================ */
        if (!$authenticated) {

            $stmt = $pdo->prepare("
                SELECT * FROM super_admins
                WHERE username = ? OR email = ?
                LIMIT 1
            ");

            $stmt->execute([$identifier, $identifier]);

            $super_admin = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($super_admin) {

                if (
                    password_verify($password, $super_admin['password']) ||
                    $password === $super_admin['password']
                ) {

                    $authenticated = true;

                    $detected_role = 'super_admin';

                    $user_data = [
                        'id'    => $super_admin['id'],
                        'name'  => $super_admin['name'],
                        'email' => $super_admin['email']
                    ];
                }
            }
        }

        /* ============================================
           DISTRICT MANAGER LOGIN
        ============================================ */
        if (!$authenticated) {

            $stmt = $pdo->prepare("
                SELECT * FROM district_managers
                WHERE username = ? OR email = ?
                LIMIT 1
            ");

            $stmt->execute([$identifier, $identifier]);

            $district_manager = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($district_manager) {

                if (
                    password_verify($password, $district_manager['password']) ||
                    $password === $district_manager['password']
                ) {

                    $authenticated = true;

                    $detected_role = 'district_manager';

                    $user_data = [
                        'id'       => $district_manager['id'],
                        'name'     => $district_manager['first_name'] . ' ' . $district_manager['surname'],
                        'email'    => $district_manager['email'],
                        'region'   => $district_manager['region'],
                        'district' => $district_manager['district']
                    ];
                }
            }
        }

        /* ============================================
           WARD MANAGER LOGIN
        ============================================ */
        if (!$authenticated) {

            $stmt = $pdo->prepare("
                SELECT * FROM wards_managers
                WHERE username = ? OR email = ?
                LIMIT 1
            ");

            $stmt->execute([$identifier, $identifier]);

            $ward_manager = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($ward_manager) {

                if (
                    password_verify($password, $ward_manager['password']) ||
                    $password === $ward_manager['password']
                ) {

                    $authenticated = true;

                    $detected_role = 'ward_manager';

                    $user_data = [
                        'id'       => $ward_manager['id'],
                        'name'     => $ward_manager['first_name'] . ' ' . $ward_manager['surname'],
                        'email'    => $ward_manager['email'],
                        'region'   => $ward_manager['region'],
                        'district' => $ward_manager['district'],
                        'ward'     => $ward_manager['ward']
                    ];
                }
            }
        }

        /* ============================================
           SPORT TEACHER LOGIN
        ============================================ */
        if (!$authenticated) {

            $stmt = $pdo->prepare("
                SELECT * FROM sport_teachers
                WHERE username = ? OR email = ?
                LIMIT 1
            ");

            $stmt->execute([$identifier, $identifier]);

            $teacher = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($teacher) {

                if (
                    password_verify($password, $teacher['password']) ||
                    $password === $teacher['password']
                ) {

                    $authenticated = true;

                    $detected_role = 'sport_teacher';

                    $user_data = [
                        'id'        => $teacher['teacher_id'],
                        'name'      => $teacher['full_name'],
                        'email'     => $teacher['email'],
                        'school_id' => $teacher['school_id']
                    ];
                }
            }
        }

        /* ============================================
           STUDENT LOGIN
        ============================================ */
        if (!$authenticated) {

            $stmt = $pdo->prepare("
                SELECT * FROM students
                WHERE username = ? OR email = ?
                LIMIT 1
            ");

            $stmt->execute([$identifier, $identifier]);

            $student = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($student) {

                if (
                    password_verify($password, $student['password']) ||
                    $password === $student['password']
                ) {

                    $authenticated = true;

                    $detected_role = 'student';

                    $user_data = [
                        'id'    => $student['id'],
                        'name'  => $student['student_name'],
                        'email' => $student['email'] ?? $student['username']
                    ];
                }
            }
        }

        /* ============================================
           SUCCESS LOGIN
        ============================================ */
        if ($authenticated) {

            $_SESSION['user_id']    = $user_data['id'];
            $_SESSION['user_name']  = $user_data['name'];
            $_SESSION['user_email'] = $user_data['email'];
            $_SESSION['user_role']  = $detected_role;

            if (isset($user_data['region'])) {
                $_SESSION['region'] = $user_data['region'];
            }

            if (isset($user_data['district'])) {
                $_SESSION['district'] = $user_data['district'];
            }

            if (isset($user_data['ward'])) {
                $_SESSION['ward'] = $user_data['ward'];
            }

            if (isset($user_data['school_id'])) {
                $_SESSION['school_id'] = $user_data['school_id'];
            }

            session_regenerate_id(true);

            /* ============================================
               REMEMBER ME FUNCTION
            ============================================ */
            if (isset($_POST['remember'])) {

                setcookie(
                    'remembered_identifier',
                    $identifier,
                    time() + (30 * 24 * 60 * 60),
                    "/"
                );

                setcookie(
                    'remembered_password',
                    $password,
                    time() + (30 * 24 * 60 * 60),
                    "/"
                );

            } else {

                setcookie('remembered_identifier', '', time() - 3600, "/");
                setcookie('remembered_password', '', time() - 3600, "/");
            }

            $redirect_map = [
                'super_admin'      => $base_path . '/admin/super_admin_home.php',
                'district_manager' => $base_path . '/district_manager/district_manager_dashboard.php',
                'ward_manager'     => $base_path . '/ward_manager/ward_manager_dashboard.php',
                'sport_teacher'    => $base_path . '/sport_teacher/sport_teacher_dashboard.php',
                'student'          => $base_path . '/students/student_dashboard.php'
            ];

            header("Location: " . $redirect_map[$detected_role]);
            exit;

        } else {

            $messages[] = [
                'type' => 'error',
                'text' => 'Invalid credentials. Please check your username/email and password.'
            ];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Unified Login</title>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">

<style>

*{
    margin:0;
    padding:0;
    box-sizing:border-box;
}

body{
    font-family:Arial,sans-serif;
    background:#f4f6f9;
    min-height:100vh;
    display:flex;
    align-items:center;
    justify-content:center;
    padding:20px;
}

.login-container{
    width:100%;
    max-width:450px;
    background:#fff;
    border-radius:20px;
    overflow:hidden;
    box-shadow:0 10px 30px rgba(0,0,0,0.2);
}

.login-header{
    background:linear-gradient(135deg,#6366f1,#8b5cf6);
    color:#fff;
    text-align:center;
    padding:25px;
}

.login-header img{
    width:90px;
    height:90px;
    border-radius:50%;
    object-fit:cover;
    margin-top:10px;
}

.form-container{
    padding:25px;
}

.message{
    background:#fee2e2;
    color:#b91c1c;
    padding:12px;
    border-radius:10px;
    margin-bottom:15px;
}

.input-group{
    margin-bottom:18px;
    position:relative;
}

.input-group input{
    width:100%;
    padding:13px;
    border:2px solid #ddd;
    border-radius:10px;
    font-size:15px;
}

.input-group input:focus{
    border-color:#6366f1;
    outline:none;
}

.password-group input{
    padding-right:45px;
}

.toggle-password{
    position:absolute;
    right:15px;
    top:50%;
    transform:translateY(-50%);
    cursor:pointer;
    color:#666;
    font-size:16px;
}

.toggle-password:hover{
    color:#6366f1;
}

.options{
    display:flex;
    justify-content:space-between;
    align-items:center;
    margin-bottom:20px;
}

.login-btn{
    width:100%;
    padding:14px;
    border:none;
    border-radius:10px;
    background:linear-gradient(to right,#6366f1,#8b5cf6);
    color:#fff;
    font-size:16px;
    font-weight:bold;
    cursor:pointer;
}

.login-btn:hover{
    opacity:0.9;
}

.footer{
    text-align:center;
    margin-top:20px;
    font-size:14px;
    color:#666;
}

.footer a{
    color:#6366f1;
    text-decoration:none;
}

</style>

</head>

<body>

<div class="login-container">

    <div class="login-header">

        <h2>TALENT MANAGEMENT SYSTEM</h2>

        <img src="../upload_img/logo.jpg" alt="Logo">

    </div>

    <div class="form-container">

        <form method="POST">

            <?php if(!empty($messages)): ?>

                <?php foreach($messages as $msg): ?>

                    <div class="message">
                        <?= htmlspecialchars($msg['text']); ?>
                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

            <div class="input-group">

                <input
                    type="text"
                    name="identifier"
                    placeholder="Username or Email"
                    required
                    value="<?= htmlspecialchars($_POST['identifier'] ?? $remembered_identifier) ?>"
                >

            </div>

            <div class="input-group password-group">

                <input
                    type="password"
                    name="password"
                    id="password"
                    placeholder="Enter Password"
                    required
                    value="<?= htmlspecialchars($remembered_password) ?>"
                >

                <i class="fas fa-eye toggle-password" id="togglePassword"></i>

            </div>

            <div class="options">

                <label>
                    <input
                        type="checkbox"
                        name="remember"
                        value="on"
                        <?= !empty($remembered_identifier) ? 'checked' : '' ?>
                    >
                    Remember me
                </label>

                <a href="forgot_password.php">
                    Forgot password?
                </a>

            </div>

            <button type="submit" name="login_submit" class="login-btn">

                <i class="fas fa-sign-in-alt"></i>
                Sign In

            </button>

        </form>

        <div class="footer">

            &copy; <?= date('Y'); ?>
            Design and Developed by

            <a href="developer_info.php">
                new innovation 02 Tech
            </a>

            All rights reserved

        </div>

    </div>

</div>

<script>

const passwordField = document.getElementById('password');

const togglePassword = document.getElementById('togglePassword');

togglePassword.addEventListener('click', function(){

    if(passwordField.type === 'password'){

        passwordField.type = 'text';

        this.classList.remove('fa-eye');

        this.classList.add('fa-eye-slash');

    }else{

        passwordField.type = 'password';

        this.classList.remove('fa-eye-slash');

        this.classList.add('fa-eye');
    }

});

</script>

</body>
</html>

<?php ob_end_flush(); ?>