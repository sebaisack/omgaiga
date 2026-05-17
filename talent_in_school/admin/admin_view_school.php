<?php
session_start();

// Ensure only Super Admin can access
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'super_admin') {
    header("Location: ../login/unified_login.php?role=super_admin");
    exit;
}

include "../component/connect.php";

/* ----------------- DELETE SCHOOL + CASCADE DELETE SPORT TEACHER ----------------- */
if(isset($_GET['delete'])){
    $school_id_to_delete = $_GET['delete'];
    
    // 🔹 FIRST: Check if school has any sport teachers
    $check_stmt = $pdo->prepare("SELECT COUNT(*) as count FROM sport_teachers WHERE school_id = ?");
    $check_stmt->execute([$school_id_to_delete]);
    $has_teachers = $check_stmt->fetch(PDO::FETCH_ASSOC)['count'] > 0;
    
    if ($has_teachers) {
        // 🔹 Delete sport teachers FIRST (foreign key dependency)
        $del_teachers = $pdo->prepare("DELETE FROM sport_teachers WHERE school_id = ?");
        $del_teachers->execute([$school_id_to_delete]);
    }
    
    // 🔹 THEN: Delete the school
    $del_school = $pdo->prepare("DELETE FROM schools WHERE school_id = ?");
    $del_school->execute([$school_id_to_delete]);
    
    // Redirect with success message
    header("Location: admin_view_school.php?deleted=1");
    exit;
}

/* ----------------- FETCH ALL SCHOOLS ----------------- */
$schools_stmt = $pdo->prepare("SELECT * FROM schools ORDER BY id DESC");
$schools_stmt->execute();
$schools = $schools_stmt->fetchAll(PDO::FETCH_ASSOC);

/* ----------------- SHOW DELETE SUCCESS MESSAGE ----------------- */
$show_success = isset($_GET['deleted']) && $_GET['deleted'] == '1';
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Registered Schools</title>
<link rel="stylesheet" href="../css/admin.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
<style>
/* ===== PAGE TITLE ===== */
.registered-title {
    font-size: 2rem;
    color: #000;
    margin: 40px 0 20px;
    font-weight: 600;
    letter-spacing: 1px;
    position: relative;
    padding-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 12px;
    transition: margin-left 0.3s ease;
}

.registered-title::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    width: 100%;
    height: 1px;
    background: #000;
    border-radius: 2px;
}

.registered-title i {
    color: #3b82f6;
}

/* ===== SUCCESS BANNER ===== */
.success-banner {
    max-width: 1000px;
    margin: 0 auto 20px;
    padding: 14px 20px;
    background: #d4edda;
    color: #155724;
    border-left: 4px solid #28a745;
    border-radius: 6px;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 10px;
    animation: slideIn 0.3s ease;
    transition: margin-left 0.3s ease;
}

@keyframes slideIn {
    from { opacity: 0; transform: translateY(-10px); }
    to { opacity: 1; transform: translateY(0); }
}

/* ===== TABLE HEADER WITH SEARCH ===== */
.table-header-wrapper {
    max-width: 1000px;
    margin: 0 auto;
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
    transition: margin-left 0.3s ease;
    flex-wrap: wrap;
    gap: 15px;
}

.table-title {
    font-size: 1.3rem;
    font-weight: 600;
    color: #1e293b;
}

/* ===== SEARCH BAR (Always Visible) ===== */
.search-container {
    display: flex;
    align-items: center;
    gap: 8px;
}

.search-input {
    padding: 10px 16px;
    padding-left: 36px;
    border: 2px solid #e2e8f0;
    border-radius: 8px;
    font-size: 0.95rem;
    width: 280px;
    outline: none;
    transition: border-color 0.2s, box-shadow 0.2s;
    background: white url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='11' cy='11' r='8'%3E%3C/circle%3E%3Cpath d='m21 21-4.3-4.3'%3E%3C/path%3E%3C/svg%3E") no-repeat 12px center;
    background-size: 16px;
}

.search-input:focus {
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
}

.search-input::placeholder {
    color: #94a3b8;
}

.search-clear-btn {
    background: #ef4444;
    color: white;
    border: none;
    width: 32px;
    height: 32px;
    border-radius: 6px;
    cursor: pointer;
    display: none;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
    font-size: 0.85rem;
}

.search-clear-btn.visible {
    display: flex;
}

.search-clear-btn:hover {
    background: #dc2626;
}

.no-results {
    text-align: center;
    padding: 40px 20px;
    color: #64748b;
    display: none;
}

.no-results.show {
    display: block;
}

.no-results i {
    font-size: 3rem;
    color: #cbd5e1;
    margin-bottom: 12px;
}

/* ===== TABLE CONTAINER ===== */
.table-container {
    max-width: 1000px;
    margin: 0 auto 40px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.08);
    overflow: hidden;
    transition: margin-left 0.3s ease;
}

/* ===== TABLE STYLING ===== */
table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.95rem;
}

thead {
    background: linear-gradient(135deg, #3b82f6, #1e40af);
    color: white;
}

thead th {
    padding: 16px 12px;
    text-align: left;
    font-weight: 600;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

tbody tr {
    border-bottom: 1px solid #e2e8f0;
    transition: background 0.2s;
}

tbody tr:hover {
    background: #f8fafc;
}

tbody tr.hidden {
    display: none;
}

tbody td {
    padding: 14px 12px;
    color: #334155;
    vertical-align: middle;
}

tbody td strong {
    color: #1e293b;
}

/* Highlight search matches */
.highlight {
    background: #fef08a;
    padding: 2px 4px;
    border-radius: 3px;
    font-weight: 600;
}

/* Action Buttons */
.action-buttons {
    display: flex;
    gap: 8px;
    justify-content: center;
}

.btn-edit,
.btn-delete {
    padding: 8px 14px;
    border: none;
    border-radius: 6px;
    font-size: 0.9rem;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
}

.btn-edit {
    background: #3b82f6;
    color: white;
}

.btn-edit:hover {
    background: #2563eb;
    transform: translateY(-2px);
}

.btn-delete {
    background: #ef4444;
    color: white;
}

.btn-delete:hover {
    background: #dc2626;
    transform: translateY(-2px);
}

/* ===== NO SCHOOLS MESSAGE ===== */
.no-schools {
    max-width: 500px;
    margin: 60px auto;
    text-align: center;
    padding: 40px 20px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.08);
    color: #64748b;
    transition: margin-left 0.3s ease;
}

.no-schools i {
    font-size: 3rem;
    color: #cbd5e1;
    margin-bottom: 16px;
}

.no-schools p {
    margin: 8px 0;
}

/* ===== BACK BUTTON ===== */
.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin: 0 auto 40px;
    padding: 12px 24px;
    background: #6c757d;
    color: white;
    text-decoration: none;
    border-radius: 8px;
    font-weight: 500;
    font-size: 0.95rem;
    transition: background 0.2s, transform 0.2s;
}

.back-btn:hover {
    background: #5a6268;
    transform: translateY(-2px);
}

/* ===== MODAL STYLES ===== */
.modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 2000;
    opacity: 0;
    visibility: hidden;
    transition: opacity 0.3s ease, visibility 0.3s ease;
    padding: 20px;
}

.modal-overlay.active {
    opacity: 1;
    visibility: visible;
}

.modal-box {
    background: white;
    border-radius: 12px;
    max-width: 480px;
    width: 100%;
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
    transform: translateY(-20px);
    transition: transform 0.3s ease;
    overflow: hidden;
}

.modal-overlay.active .modal-box {
    transform: translateY(0);
}

.modal-close {
    position: absolute;
    top: 12px;
    right: 12px;
    background: none;
    border: none;
    font-size: 1.5rem;
    color: #64748b;
    cursor: pointer;
    padding: 4px 8px;
    border-radius: 4px;
    transition: color 0.2s, background 0.2s;
}

.modal-close:hover {
    color: #ef4444;
    background: #fee2e2;
}

.modal-header {
    padding: 20px 24px;
    background: #fef2f2;
    border-bottom: 1px solid #fecaca;
    display: flex;
    align-items: center;
    gap: 12px;
}

.modal-header i {
    font-size: 1.5rem;
    color: #ef4444;
}

.modal-header h3 {
    margin: 0;
    font-size: 1.1rem;
    color: #991b1b;
    font-weight: 600;
}

.modal-body {
    padding: 24px;
}

.modal-body p {
    margin: 0 0 12px;
    color: #334155;
    line-height: 1.5;
}

.modal-school-name {
    font-weight: 600;
    color: #1e293b;
    padding: 10px 14px;
    background: #f1f5f9;
    border-radius: 6px;
    margin: 8px 0;
}

.modal-footer {
    padding: 16px 24px 24px;
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    border-top: 1px solid #e2e8f0;
}

.btn-cancel,
.btn-confirm {
    padding: 10px 20px;
    border: none;
    border-radius: 6px;
    font-size: 0.95rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
}

.btn-cancel {
    background: #e2e8f0;
    color: #334155;
}

.btn-cancel:hover {
    background: #cbd5e1;
}

.btn-confirm {
    background: #ef4444;
    color: white;
}

.btn-confirm:hover {
    background: #dc2626;
    transform: translateY(-2px);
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

/* ✅ DESKTOP: Content wrapper (title + table) moves together with 2rem gap from sidebar */
@media (min-width: 993px) {
    /* ✅ Content wrapper gets pushed right when sidebar opens - title and table move together */
    body.sidebar-open .registered-title,
    body.sidebar-open .success-banner,
    body.sidebar-open .table-header-wrapper,
    body.sidebar-open .table-container,
    body.sidebar-open .no-schools,
    body.sidebar-open .back-btn {
        margin-left: calc(280px + 2rem);
    }
    
    /* ✅ Navbar stays fixed - NO padding-left added */
}

/* Mobile/Tablet: Hide "TALANTA MANAGEMENT SYSTEM", overlay sidebar */
@media (max-width: 992px) {
    /* ✅ Hide system title on mobile & tablet */
    .navbar h1 {
        display: none !important;
    }
    
    .registered-title,
    .success-banner,
    .table-header-wrapper,
    .table-container,
    .no-schools,
    .back-btn {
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
    .table-header-wrapper {
        flex-direction: column;
        align-items: stretch;
        margin: 0 15px 15px;
    }
    
    .table-title {
        text-align: center;
    }
    
    .search-container {
        justify-content: center;
    }
    
    .search-input {
        width: 100%;
        max-width: 300px;
    }
    
    .table-container {
        margin: 0 15px 30px !important;
        border-radius: 8px;
    }
    
    table {
        font-size: 0.85rem;
    }
    
    thead th,
    tbody td {
        padding: 10px 8px;
    }
    
    .action-buttons {
        flex-direction: column;
        gap: 6px;
    }
    
    .btn-edit,
    .btn-delete {
        width: 100%;
        justify-content: center;
    }
    
    .registered-title {
        font-size: 1.4rem;
        margin: 30px 15px 15px;
    }
    
    .success-banner,
    .no-schools {
        margin-left: 15px !important;
        margin-right: 15px !important;
    }
    
    .back-btn {
        width: 100%;
        max-width: 280px;
        justify-content: center;
    }
    
    /* Table horizontal scroll on small screens */
    .table-container {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }
    
    table {
        min-width: 900px;
    }
}

@media (max-width: 480px) {
    .registered-title {
        font-size: 1.2rem;
    }
    
    .search-input {
        font-size: 0.9rem;
        padding: 8px 12px;
        padding-left: 32px;
    }
    
    .modal-box {
        margin: 10px;
    }
    
    .modal-header,
    .modal-body,
    .modal-footer {
        padding: 16px;
    }
    
    .btn-cancel,
    .btn-confirm {
        flex: 1;
        padding: 12px;
    }
}

/* ===== ACCESSIBILITY & UX ENHANCEMENTS ===== */
/* Focus visible for keyboard navigation */
.btn-edit:focus-visible,
.btn-delete:focus-visible,
.back-btn:focus-visible,
.btn-cancel:focus-visible,
.btn-confirm:focus-visible,
.modal-close:focus-visible,
.search-input:focus-visible,
.search-clear-btn:focus-visible {
    outline: 2px solid #3b82f6;
    outline-offset: 2px;
}

/* Reduced motion preference */
@media (prefers-reduced-motion: reduce) {
    *,
    *::before,
    *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
    }
}

/* ===== PRINT STYLES ===== */
@media print {
    .navbar, .sidebar, .menu-toggle, .action-buttons, .back-btn, .search-container {
        display: none !important;
    }
    .table-container {
        margin: 0 !important;
        box-shadow: none;
        max-width: 100%;
    }
    table {
        font-size: 0.8rem;
    }
    thead {
        background: #333 !important;
        color: white !important;
    }
}
</style>
</head>
<body>

<?php include 'super_admin_header.php'; ?>

<h1 class="registered-title">
     All Schools
</h1>

<!-- ✅ Success message after delete -->
<?php if($show_success): ?>
<div class="success-banner">
    <i class="fas fa-check-circle"></i> School and associated Sport Teacher(s) deleted successfully.
</div>
<?php endif; ?>

<?php if(!empty($schools)): ?>
<!-- Table Header with Search -->
<div class="table-header-wrapper">
    <div class="table-title"></div>
    
    <!-- Search Bar (Always Visible) -->
    <div class="search-container">
        <input type="text" 
               class="search-input" 
               id="searchInput" 
               placeholder="Search by school name or ID...">
        <button class="search-clear-btn" id="searchClearBtn" title="Clear search">
            <i class="fas fa-times"></i>
        </button>
    </div>
</div>

<!-- No Results Message -->
<div class="no-results" id="noResults">
    <i class="fas fa-search"></i>
    <p>No schools found matching your search.</p>
</div>

<div class="table-container">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>School Reg. No</th>
                <th>School Name</th>
                <th>Address</th>
                <th>Region</th>
                <th>District</th>
                <th>Ward</th>
                <th>Phone</th>
                <th>Created At</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody id="schoolsTableBody">
            <?php foreach($schools as $school): ?>
            <tr data-school-name="<?= strtolower(htmlspecialchars($school['school_name'])) ?>" 
                data-school-id="<?= strtolower(htmlspecialchars($school['school_id'])) ?>">
                <td><?= htmlspecialchars($school['id']); ?></td>
                <td class="school-id-cell"><?= htmlspecialchars($school['school_id']); ?></td>
                <td><strong class="school-name-cell"><?= htmlspecialchars($school['school_name']); ?></strong></td>
                <td><?= htmlspecialchars($school['address']); ?></td>
                <td><?= htmlspecialchars($school['region']); ?></td>
                <td><?= htmlspecialchars($school['district']); ?></td>
                <td><?= htmlspecialchars($school['ward']); ?></td>
                <td><?= htmlspecialchars($school['phone']); ?></td>
                <td><?= htmlspecialchars($school['created_at']); ?></td>
                <td>
                    <div class="action-buttons">
                        <a href='admin_school_page.php?edit=<?= $school['id']; ?>' class='btn-edit'>
                            <i class="fas fa-edit"></i> 
                        </a>
                        <!-- ✅ Delete button with data attributes for modal -->
                        <button type="button" 
                                class='btn-delete' 
                                data-delete-url="<?= htmlspecialchars($_SERVER['PHP_SELF'] . '?delete=' . $school['school_id']); ?>"
                                data-school-name="<?= htmlspecialchars($school['school_name']); ?>">
                            <i class="fas fa-trash-alt"></i> 
                        </button>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php else: ?>
<div class="no-schools">
    <i class="fas fa-school"></i>
    <p>No schools registered yet.</p>
    <p style="font-size: 14px; margin-top: 10px;">Click the button above to add your first school.</p>
</div>
<?php endif; ?>

<!-- Back Button -->
<div style="text-align: center;">
    <a href="admin_school_page.php" class="back-btn">
        <i class="fas fa-arrow-left"></i> register new school
    </a>
</div>

<!-- 🔔 CUSTOM DELETE CONFIRMATION MODAL -->
<div class="modal-overlay" id="deleteModal" role="dialog" aria-modal="true" aria-hidden="true">
    <div class="modal-box">
        <button class="modal-close" id="modalCloseBtn" aria-label="Close">&times;</button>
        
        <div class="modal-header">
            <i class="fas fa-exclamation-triangle"></i>
            <h3>Confirm Deletion</h3>
        </div>
        
        <div class="modal-body">
            <p>Are you sure you want to delete this school?</p>
            <div class="modal-school-name" id="modalSchoolName">School Name</div>
            <p style="margin-top: 12px;">
                <strong>⚠️ Warning:</strong> If you delete this school, 
                <strong>the Sport Teacher assigned to this school will ALSO be permanently deleted.</strong>
            </p>
            <p style="margin-top: 8px; font-size: 0.9rem; color: #64748b;">
                This action cannot be undone.
            </p>
        </div>
        
        <div class="modal-footer">
            <button type="button" class="btn-cancel" id="modalCancelBtn">Cancel</button>
            <button type="button" class="btn-confirm" id="modalConfirmBtn">Yes, Delete</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // ===== Sidebar Toggle (existing code) =====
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
    
    // ===== 🔍 SEARCH FUNCTIONALITY =====
    const searchInput = document.getElementById('searchInput');
    const searchClearBtn = document.getElementById('searchClearBtn');
    const noResults = document.getElementById('noResults');
    const tableBody = document.getElementById('schoolsTableBody');
    const tableRows = tableBody ? Array.from(tableBody.querySelectorAll('tr')) : [];
    
    // Filter table on input
    searchInput.addEventListener('input', function(e) {
        const searchTerm = e.target.value.toLowerCase().trim();
        filterTable(searchTerm);
        
        // Show/hide clear button
        if (searchClearBtn) {
            searchClearBtn.classList.toggle('visible', searchTerm.length > 0);
        }
    });
    
    // Clear search
    if (searchClearBtn) {
        searchClearBtn.addEventListener('click', function() {
            searchInput.value = '';
            searchClearBtn.classList.remove('visible');
            filterTable('');
            searchInput.focus();
        });
    }
    
    // Filter table function
    function filterTable(searchTerm) {
        let visibleCount = 0;
        
        tableRows.forEach(row => {
            const schoolName = row.getAttribute('data-school-name') || '';
            const schoolId = row.getAttribute('data-school-id') || '';
            
            // Check if search term matches school name or ID
            const matches = schoolName.includes(searchTerm) || schoolId.includes(searchTerm);
            
            if (matches) {
                row.classList.remove('hidden');
                visibleCount++;
                
                // Highlight matching text if there's a search term
                if (searchTerm) {
                    highlightText(row, searchTerm);
                } else {
                    removeHighlights(row);
                }
            } else {
                row.classList.add('hidden');
            }
        });
        
        // Show/hide no results message
        if (noResults) {
            if (searchTerm && visibleCount === 0) {
                noResults.classList.add('show');
            } else {
                noResults.classList.remove('show');
            }
        }
    }
    
    // Highlight matching text
    function highlightText(row, term) {
        removeHighlights(row);
        
        const cells = row.querySelectorAll('.school-name-cell, .school-id-cell');
        cells.forEach(cell => {
            const originalText = cell.textContent;
            const regex = new RegExp(`(${escapeRegExp(term)})`, 'gi');
            cell.innerHTML = originalText.replace(regex, '<span class="highlight">$1</span>');
        });
    }
    
    // Remove highlights
    function removeHighlights(row) {
        const highlighted = row.querySelectorAll('.highlight');
        highlighted.forEach(span => {
            const parent = span.parentNode;
            while (span.firstChild) {
                parent.insertBefore(span.firstChild, span);
            }
            parent.removeChild(span);
        });
    }
    
    // Escape special regex characters
    function escapeRegExp(string) {
        return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }
    
    // Close search on Escape key (clears input)
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && searchInput.value) {
            searchInput.value = '';
            searchClearBtn?.classList.remove('visible');
            filterTable('');
        }
    });
    
    // ===== 🔔 CUSTOM DELETE MODAL LOGIC =====
    const modal = document.getElementById('deleteModal');
    const modalCloseBtn = document.getElementById('modalCloseBtn');
    const modalCancelBtn = document.getElementById('modalCancelBtn');
    const modalConfirmBtn = document.getElementById('modalConfirmBtn');
    const modalSchoolName = document.getElementById('modalSchoolName');
    
    let deleteUrl = '';
    
    // Open modal when delete button is clicked
    document.querySelectorAll('.btn-delete').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            
            // Get data from button attributes
            deleteUrl = this.getAttribute('data-delete-url');
            const schoolName = this.getAttribute('data-school-name');
            
            // Update modal content
            modalSchoolName.textContent = schoolName;
            
            // Show modal
            modal.classList.add('active');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden'; // Prevent background scroll
        });
    });
    
    // Close modal functions
    function closeModal() {
        modal.classList.remove('active');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        deleteUrl = '';
    }
    
    // Close on X button
    modalCloseBtn.addEventListener('click', closeModal);
    
    // Close on Cancel button
    modalCancelBtn.addEventListener('click', closeModal);
    
    // Close on overlay click (outside modal box)
    modal.addEventListener('click', function(e) {
        if (e.target === modal) {
            closeModal();
        }
    });
    
    // Close on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && modal.classList.contains('active')) {
            closeModal();
        }
    });
    
    // Confirm deletion
    modalConfirmBtn.addEventListener('click', function() {
        if (deleteUrl) {
            // Redirect to delete URL
            window.location.href = deleteUrl;
        }
        closeModal();
    });
});
</script>

</body>
</html>