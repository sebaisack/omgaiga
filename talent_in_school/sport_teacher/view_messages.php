<?php
session_start();
include "../component/connect.php";

// ✅ Only Sport Teacher can access
//if (!isset($_SESSION['sport_teacher_logged_in']) || $_SESSION['sport_teacher_logged_in'] !== true) {
//    header("Location: ../login/unified_login.php?role=sport_teacher");
 //   exit;
//}


?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>talent</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    

</head>
<body>

    <?php include 'sport_teacher_header.php'; ?>

    
    <script>
        let menuBtn = document.getElementById("menu-btn");
        let sidebar = document.getElementById("sidebar");

        if (menuBtn && sidebar) {
            menuBtn.addEventListener("click", function() {
                sidebar.classList.toggle("active");
            });
        }
    </script>
</body>
</html>