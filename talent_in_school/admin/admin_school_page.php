<?php 
session_start();
$message = [];

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'super_admin') {
    header("Location: ../login/unified_login.php?role=super_admin");
    exit;
}

include "../component/connect.php";

$edit_mode = false;
$school_edit = [];

/* ----------------- EDIT MODE ----------------- */
if(isset($_GET['edit'])){
    $edit_mode = true;
    $edit_id = $_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM schools WHERE id = ?");
    $stmt->execute([$edit_id]);
    $school_edit = $stmt->fetch(PDO::FETCH_ASSOC);
}

/* ----------------- INSERT SCHOOL ----------------- */
if(isset($_POST['submit'])){
    $school_name = $_POST['school_name'];
    $address     = $_POST['address'];
    $region      = $_POST['region'];
    $district    = $_POST['district'];
    $ward        = $_POST['ward'];
    $phone       = $_POST['phone'];

    $last = $pdo->query("SELECT school_id FROM schools ORDER BY id DESC LIMIT 1")->fetchColumn();
    $num  = $last ? (int)str_replace('SCH-', '', $last) + 1 : 1;
    $school_id = 'SCH-' . str_pad($num, 4, '0', STR_PAD_LEFT);

    $check = $pdo->prepare("SELECT * FROM schools WHERE school_name = ?");
    $check->execute([$school_name]);

    if($check->rowCount() > 0){
        $message[] = "School name already exists!";
    } else {
        $insert = $pdo->prepare("INSERT INTO schools (school_id, school_name, address, region, district, ward, phone) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $insert->execute([$school_id, $school_name, $address, $region, $district, $ward, $phone]);
        $message[] = "School registered successfully! Registration Number: $school_id";
    }
}

/* ----------------- UPDATE SCHOOL ----------------- */
if(isset($_POST['update'])){
    $school_name = $_POST['school_name'];
    $address     = $_POST['address'];
    $region      = $_POST['region'];
    $district    = $_POST['district'];
    $ward        = $_POST['ward'];
    $phone       = $_POST['phone'];
    $id          = $_POST['id'];

    $upd = $pdo->prepare("UPDATE schools SET school_name=?, address=?, region=?, district=?, ward=?, phone=? WHERE id=?");
    $upd->execute([$school_name, $address, $region, $district, $ward, $phone, $id]);
    $message[] = "School updated successfully!";
    $edit_mode = false;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register School</title>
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
    bottom: 0;
    left: 0;
    width: 100%;
    height: 1px;
    background: #000;
    border-radius: 2px;
}

/* ===== CONTENT WRAPPER (Title + Form) ===== */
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
}

/* ===== MESSAGE ALERTS ===== */
.message {
    max-width: 700px;
    margin: 20px auto 10px;
    padding: 14px 20px;
    background: #d4edda;
    color: #155724;
    border-left: 4px solid #28a745;
    border-radius: 6px;
    font-weight: 500;
    animation: slideIn 0.3s ease;
    transition: margin-left 0.3s ease;
}

@keyframes slideIn {
    from { opacity: 0; transform: translateY(-10px); }
    to { opacity: 1; transform: translateY(0); }
}

/* ===== VIEW SCHOOLS BUTTON - STAYS AT 0 PADDING/MARGIN ===== */
.view-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    max-width: 700px;
    margin: 0 auto 25px;
    padding: 12px 24px;
    background: #6c757d;
    color: white;
    text-decoration: none;
    border-radius: 8px;
    font-weight: 500;
    font-size: 0.95rem;
    transition: background 0.2s, transform 0.2s;
}

.view-btn:hover {
    background: #5a6268;
    transform: translateY(-2px);
}

/* ✅ EXEMPT view-btn from sidebar push */
body.sidebar-open .view-btn {
    margin-left: 0 !important;
}

/* ===== FORM STYLING ===== */
form {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

/* Input & Select Fields */
input[type="text"],
select {
    width: 100%;
    padding: 14px 16px;
    border: 2px solid #e2e8f0;
    border-radius: 8px;
    font-size: 1rem;
    color: #334155;
    background: #f8fafc;
    transition: border-color 0.2s, box-shadow 0.2s;
    box-sizing: border-box;
}

input[type="text"]:focus,
select:focus {
    outline: none;
    border-color: #3b82f6;
    background: white;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
}

/* Form Groups (for labels + selects) */
.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-group label {
    font-weight: 600;
    color: #334155;
    font-size: 0.95rem;
    display: flex;
    align-items: center;
    gap: 4px;
}

.form-group .required {
    color: #dc2626;
    font-weight: 700;
}

/* Submit/Update Buttons */
.btn {
    padding: 14px 28px;
    background: linear-gradient(135deg, #3b82f6, #1e40af);
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 1rem;
    font-weight: 600;
    cursor: pointer;
    transition: transform 0.2s, box-shadow 0.2s;
    margin-top: 10px;
    align-self: center;
    width: auto;
    min-width: 200px;
}

.btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(59, 130, 246, 0.4);
}

.btn:active {
    transform: translateY(0);
}

/* ===== SIDEBAR TOGGLE - 2REM GAP + FIXED NAVBAR ===== */

/* Sidebar base styles */
.sidebar {
    position: fixed;
    top: 80px;
    left: -280px;
    width: 280px;
    height: calc(100vh - 65px);
    background: white;
    box-shadow: 2px 0 10px rgba(0,0,0,0.1);
    z-index: 1000;
    transition: left 0.3s ease;
    overflow-y: auto;
    padding: 20px 0;
}

/* When active: Sidebar slides in */
.sidebar.active {
    left: 0;
}

/* ✅ DESKTOP: Content wrapper (title + form) moves together with 2rem gap from sidebar */
@media (min-width: 993px) {
    /* ✅ Content wrapper gets pushed right when sidebar opens - title and form move together */
    body.sidebar-open .content-wrapper {
        margin-left: calc(280px + 2rem);
    }
    
    /* ✅ EXEMPT view-btn from push - stays centered */
    body.sidebar-open .view-btn {
        margin-left: auto !important;
        margin-right: auto !important;
    }
    
    /* ✅ Navbar stays fixed - NO padding-left added */
}

/* Mobile/Tablet: Hide "TALANTA MANAGEMENT SYSTEM", overlay sidebar */
@media (max-width: 992px) {
    /* ✅ Hide system title on mobile & tablet */
    .navbar h1 {
        display: none !important;
    }
    
    .content-wrapper,
    .form-container,
    .title,
    .message,
    .view-btn {
        margin-left: 0 !important;
    }
    
    /* Dim backdrop below navbar when sidebar open */
    body.sidebar-open::before {
        content: '';
        position: fixed;
        top: 65px;
        left: 0; right: 0; bottom: 0;
        background: rgba(0,0,0,0.4);
        z-index: 999;
        animation: fadeIn 0.2s ease;
    }
    @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
}

/* ===== NAVBAR LOGOUT BUTTON - 2PX BOTTOM MARGIN ===== */
.navbar .btn-logout,
.navbar #logoutTrigger,
.navbar .nav-logout-btn {
    margin-bottom: 2px !important;
}

/* ===== RESPONSIVE DESIGN ===== */
@media (max-width: 768px) {
    .form-container {
        margin: 100px 15px 30px !important;
        padding: 25px 20px;
    }
    
    .message,
    .view-btn {
        max-width: 100%;
    }
    
    input[type="text"],
    select {
        padding: 12px 14px;
        font-size: 0.95rem;
    }
    
    .btn {
        width: 100%;
        max-width: 280px;
        padding: 12px 24px;
    }
}

@media (max-width: 480px) {
    .form-container {
        padding: 20px 15px;
        margin-top: 95px !important;
    }
    
    .title {
        font-size: 1.3rem;
    }
    
    .form-group label {
        font-size: 0.9rem;
    }
    
    input[type="text"],
    select {
        padding: 10px 12px;
        font-size: 0.9rem;
    }
    
    .btn {
        font-size: 0.95rem;
        padding: 10px 20px;
    }
}

/* ===== ACCESSIBILITY & UX ENHANCEMENTS ===== */
/* Focus visible for keyboard navigation */
input:focus-visible,
select:focus-visible,
.btn:focus-visible,
.view-btn:focus-visible {
    outline: 2px solid #3b82f6;
    outline-offset: 2px;
}

/* Disabled state */
input:disabled,
select:disabled {
    background: #f1f5f9;
    color: #94a3b8;
    cursor: not-allowed;
}

/* Placeholder styling */
input::placeholder {
    color: #94a3b8;
    font-style: italic;
}

/* Select dropdown arrow fix for consistency */
select {
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 12px center;
    background-size: 16px;
    padding-right: 36px;
}

/* ===== PRINT STYLES ===== */
@media print {
    .navbar, .sidebar, .menu-toggle, .view-btn {
        display: none !important;
    }
    .form-container {
        margin: 0 !important;
        box-shadow: none;
        border: 1px solid #ccc;
        max-width: 100%;
    }
    .btn {
        background: #333 !important;
        color: white !important;
    }
}
</style>
</head>
<body>
<?php include 'super_admin_header.php'; ?>

<!-- ✅ Wrapped Title & Form for Squeeze Effect -->
<div class="content-wrapper">
    <h1 class="title">Register School</h1>

    <!-- Alert Messages -->
    <?php
    if(!empty($message)){
        foreach($message as $msg){
            echo '<div class="message">'.$msg.'</div>';
        }
    }
    ?>

    <!-- School Registration Form -->
    <div class="form-container">
        <!-- View Schools Button - Stays centered, no push -->
        <a href="admin_view_school.php" class="view-btn"><i class="fas fa-eye"></i> View Schools</a>

        <form action="" method="POST">
            <?php if($edit_mode): ?>
                <input type="hidden" name="id" value="<?= $school_edit['id']; ?>">
            <?php endif; ?>

            <input type="text" name="school_name" placeholder="School Name" required
            value="<?= $edit_mode ? htmlspecialchars($school_edit['school_name']) : ''; ?>">

            <input type="text" name="address" placeholder="Address" required
            value="<?= $edit_mode ? htmlspecialchars($school_edit['address']) : ''; ?>">

            <!-- Cascading Dropdowns -->
            <div class="form-group">
                <label>Region <span class="required">*</span></label>
                <select name="region" id="region" required onchange="loadDistricts()">
                    <option value="">Select Region</option>
                </select>
            </div>

            <div class="form-group">
                <label>District <span class="required">*</span></label>
                <select name="district" id="district" required onchange="loadWards()">
                    <option value="">Select District</option>
                </select>
            </div>

            <div class="form-group">
                <label>Ward <span class="required">*</span></label>
                <select name="ward" id="ward" required>
                    <option value="">Select Ward</option>
                </select>
            </div>

            <input type="text" name="phone" placeholder="Phone Number" required 
       pattern="[0-9]{10}" 
       maxlength="10" 
       inputmode="numeric"
       oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10)"
       title="Please enter exactly 10 digits (numbers only)"
       value="<?= $edit_mode ? htmlspecialchars($school_edit['phone']) : ''; ?>">

            <?php if($edit_mode): ?>
                <input type="submit" name="update" value="Update School" class="btn">
            <?php else: ?>
                <input type="submit" name="submit" value="Register School" class="btn">
            <?php endif; ?>
        </form>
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

// ✅ Load Regions on page load
function loadRegions() {
    const regionSelect = document.getElementById('region');
    regionSelect.innerHTML = '<option value="">Select Region</option>';
    
    Object.keys(tanzaniaData).forEach(region => {
        const option = document.createElement('option');
        option.value = region;
        option.textContent = region;
        regionSelect.appendChild(option);
    });
}

// ✅ Load Districts based on selected Region
function loadDistricts() {
    const region = document.getElementById('region').value;
    const districtSelect = document.getElementById('district');
    districtSelect.innerHTML = '<option value="">Select District</option>';
    document.getElementById('ward').innerHTML = '<option value="">Select Ward</option>';

    if (region && tanzaniaData[region]) {
        Object.keys(tanzaniaData[region]).forEach(district => {
            const option = document.createElement('option');
            option.value = district;
            option.textContent = district;
            districtSelect.appendChild(option);
        });
    }
}

// ✅ Load Wards based on selected District
function loadWards() {
    const region = document.getElementById('region').value;
    const district = document.getElementById('district').value;
    const wardSelect = document.getElementById('ward');
    wardSelect.innerHTML = '<option value="">Select Ward</option>';

    if (region && district && tanzaniaData[region] && tanzaniaData[region][district]) {
        tanzaniaData[region][district].forEach(ward => {
            const option = document.createElement('option');
            option.value = ward;
            option.textContent = ward;
            wardSelect.appendChild(option);
        });
    }
}

// ✅ Pre-select values when in EDIT mode
function preSelectEditValues() {
    const region = `<?= $edit_mode && !empty($school_edit['region']) ? addslashes($school_edit['region']) : '' ?>`;
    const district = `<?= $edit_mode && !empty($school_edit['district']) ? addslashes($school_edit['district']) : '' ?>`;
    const ward = `<?= $edit_mode && !empty($school_edit['ward']) ? addslashes($school_edit['ward']) : '' ?>`;
    
    if (!region) return;
    
    // Wait for regions to load, then set values
    setTimeout(() => {
        const regionSelect = document.getElementById('region');
        regionSelect.value = region;
        
        // Load districts for this region
        loadDistricts();
        
        setTimeout(() => {
            const districtSelect = document.getElementById('district');
            if (district) {
                districtSelect.value = district;
                
                // Load wards for this district
                loadWards();
                
                setTimeout(() => {
                    const wardSelect = document.getElementById('ward');
                    if (ward) {
                        wardSelect.value = ward;
                    }
                }, 50);
            }
        }, 50);
    }, 100);
}

// ✅ Initialize on page load
window.onload = function() {
    loadRegions();
    <?php if($edit_mode): ?>
        preSelectEditValues();
    <?php endif; ?>
};

// ✅ Sidebar Toggle Logic
document.addEventListener('DOMContentLoaded', function() {
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    
    function toggleSidebar() {
        sidebar.classList.toggle('active');
        document.body.classList.toggle('sidebar-open');
        if (menuToggle) {
            menuToggle.setAttribute('aria-expanded', sidebar.classList.contains('active'));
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

    sidebar?.addEventListener('click', function(e) {
        e.stopPropagation();
    });
});
</script>
</body>
</html>