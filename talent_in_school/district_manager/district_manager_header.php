<!-- Navbar -->
<nav class="navbar">
    <div class="logo" style="height: 50px; max-width: 180px; object-fit: contain;">
        <a href="district_manager_dashboard.php">
            <img src="../upload_img/logo.jpg" alt="Logo">
        </a>
    </div>

    <h1>TALANTA MANAGEMENT SYSTEM</h1>

    <div class="icon-bar">
        <button class="menu-toggle" id="menuToggle" aria-label="Open menu">
            <i class="fas fa-bars"></i>
        </button>
        <!-- ✅ FIXED: Now points to district_manager_profile.php -->
        <a href="district_manager_profile.php" id="user-btn" class="user-profile-link" title="My Profile">
            <i class="fas fa-user"></i>
        </a>
    </div>
</nav>

<!-- Sidebar Navigation -->
<div class="sidebar" id="sidebar">
    <ul class="nav-links">
        <li>
            <a href="district_manager_dashboard.php">
                <i class="fas fa-home"></i>
                Home
            </a>
        </li>
        <li>
            <a href="view_announcement.php">
                <i class="fas fa-bullhorn"></i>
                Announcements
            </a>
        </li>
        <li>
            <a href="upload_promoted_results.php">
                <i class="fas fa-clipboard-check"></i>
               District Results
            </a>
        </li>
       <li>
            <a href="reports.php">
                <i class="fas fa-chart-bar"></i>
                Reports
            </a>
        </li>
        
        <!-- Logout button triggers custom modal -->
        <li>
            <button type="button" class="nav-logout-btn" id="logoutTrigger">
                <i class="fas fa-sign-out-alt"></i> Logout
            </button>
        </li>
    </ul>
</div>

<!-- 🔔 CUSTOM LOGOUT CONFIRMATION MODAL -->
<div class="modal-overlay" id="logoutModal" role="dialog" aria-modal="true" aria-hidden="true">
    <div class="modal-box">
        <button class="modal-close" id="logoutModalClose" aria-label="Close">&times;</button>
        
        <div class="modal-header">
            <i class="fas fa-sign-out-alt"></i>
            <h3>Confirm Logout</h3>
        </div>
        
        <div class="modal-body">
            <p>Are you sure you want to logout?</p>
            <p style="margin-top: 12px; font-size: 0.9rem; color: #64748b;">
                You will need to login again to access your account.
            </p>
        </div>
        
        <div class="modal-footer">
            <button type="button" class="btn-cancel" id="logoutModalCancel">Cancel</button>
            <button type="button" class="btn-confirm" id="logoutModalConfirm">Yes, Logout</button>
        </div>
    </div>
</div>

<!-- ✅ Modal CSS (scoped to avoid conflicts) -->
<style>
/* ===== CSS VARIABLES ===== */
:root {
    --primary: #3498db;
    --primary-dark: #2980b9;
    --success: #166534;
    --warning: #92400e;
    --info: #1e40af;
    --purple: #7e22ce;
    --danger: #ef4444;
    --text-dark: #1e293b;
    --text-medium: #334155;
    --text-light: #64748b;
    --bg-light: #f8fafc;
    --bg-white: #ffffff;
    --border: #e2e8f0;
    --shadow: 0 3px 8px rgba(0,0,0,0.1);
    --shadow-hover: 0 8px 25px rgba(0,0,0,0.15);
    --radius: 12px;
    --transition: all 0.3s ease;
    --navbar-height: 76px;
    --sidebar-width: 280px;
}

/* ===== BASE RESET ===== */
* { margin: 0; padding: 0; box-sizing: border-box; }

/* ===== NAVBAR STYLING ===== */
.navbar {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    background: linear-gradient(135deg, #1e3a8a, #3b82f6);
    color: white;
    padding: 0 20px;
    height: var(--navbar-height);
    display: flex;
    align-items: center;
    justify-content: space-between;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
    z-index: 1001;
    transition: var(--transition);
}

.navbar .logo img {
    height: 4.4rem;
    width: 6rem;
    object-fit: contain;
    border-radius: 6px;
}

.navbar h1 {
    font-size: 1.8rem;
    font-weight: 600;
    color: #fff;
    letter-spacing: -0.025em;
    flex: 1;
    text-align: center;
    margin: 0 40px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.icon-bar {
    display: flex;
    align-items: center;
    gap: 12px;
}

.menu-toggle {
    width: 42px;
    height: 42px;
    border: none;
    border-radius: 50%;
    background: rgba(255,255,255,0.15);
    color: white;
    font-size: 1.1rem;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: var(--transition);
}
.menu-toggle:hover {
    background: rgba(255,255,255,0.25);
    transform: scale(1.05);
}

.user-profile-link {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    background: rgba(255,255,255,0.15);
    color: white;
    border-radius: 50%;
    text-decoration: none;
    font-size: 1.1rem;
    transition: var(--transition);
}
.user-profile-link:hover {
    background: white;
    color: var(--primary);
    transform: translateY(-2px);
}

/* ===== SIDEBAR STYLING ===== */
.sidebar {
    position: fixed;
    top: var(--navbar-height);
    left: calc(-1 * var(--sidebar-width));
    width: var(--sidebar-width);
    height: calc(100vh - var(--navbar-height));
    background: var(--bg-white);
    box-shadow: 2px 0 15px rgba(0,0,0,0.08);
    z-index: 1000;
    transition: left 0.3s ease;
    overflow-y: auto;
    padding: 15px 0;
    border-right: 1px solid var(--border);
}
.sidebar.active { left: 0; }

.sidebar .nav-links {
    list-style: none;
    display: flex;
    flex-direction: column;
    height: 100%;
    margin: 0;
    padding: 10px 0;
}

.sidebar .nav-links li {
    flex-shrink: 0;
    margin: 4px 12px;
}

.sidebar .nav-links a,
.nav-logout-btn {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 18px;
    color: var(--text-medium);
    text-decoration: none;
    font-weight: 500;
    font-size: 0.95rem;
    border-radius: 10px;
    transition: var(--transition);
    width: 100%;
    background: none;
    border: none;
    cursor: pointer;
    text-align: left;
}

.sidebar .nav-links a:hover,
.nav-logout-btn:hover {
    background: var(--bg-light);
    color: var(--primary);
    transform: translateX(4px);
}

.sidebar .nav-links a i,
.nav-logout-btn i {
    width: 22px;
    text-align: center;
    font-size: 1.1rem;
    color: var(--text-light);
    transition: var(--transition);
}

.sidebar .nav-links a:hover i,
.nav-logout-btn:hover i {
    
}

/* Push logout to bottom */
.sidebar .nav-links li:last-child {
    margin-top: auto;
    padding-top: 15px;
    border-top: 1px solid var(--border);
    margin-bottom: 10px;
}

/* ===== LOGOUT MODAL STYLES ===== */
.modal-overlay {
    display: none;
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 9999;
    align-items: center;
    justify-content: center;
    animation: fadeIn 0.2s ease;
    backdrop-filter: blur(4px);
}
.modal-overlay.active { display: flex; }

@keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

.modal-box {
    background: var(--bg-white);
    border-radius: 16px;
    padding: 24px 28px;
    max-width: 420px;
    width: 90%;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
    animation: slideUp 0.3s ease;
    position: relative;
    border: 1px solid var(--border);
}

@keyframes slideUp {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

.modal-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--border);
}
.modal-header i {
    font-size: 1.3rem;
    color: var(--text-light);
    background: var(--bg-light);
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
}
.modal-header h3 {
    font-size: 1.15rem;
    font-weight: 700;
    color: var(--text-dark);
    margin: 0;
}

.modal-body {
    color: var(--text-medium);
    font-size: 0.95rem;
    line-height: 1.6;
    margin-bottom: 20px;
}

.modal-footer {
    display: flex;
    gap: 12px;
    justify-content: flex-end;
}

.btn-cancel, .btn-confirm {
    padding: 10px 24px;
    border-radius: 10px;
    font-size: 0.95rem;
    font-weight: 600;
    cursor: pointer;
    transition: var(--transition);
    border: none;
}
.btn-cancel {
    background: var(--bg-light);
    color: var(--text-medium);
}
.btn-cancel:hover {
    background: #e2e8f0;
    transform: translateY(-1px);
}
.btn-confirm {
    background: linear-gradient(135deg, var(--danger), #dc2626);
    color: white;
}
.btn-confirm:hover {
    background: linear-gradient(135deg, #dc2626, #b91c1c);
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
}

.modal-close {
    position: absolute;
    top: 12px;
    right: 12px;
    background: none;
    border: none;
    font-size: 1.3rem;
    color: var(--text-light);
    cursor: pointer;
    padding: 4px;
    border-radius: 6px;
    transition: var(--transition);
    line-height: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
}
.modal-close:hover {
    color: var(--danger);
    background: #fee2e2;
}

/* Style the logout button in sidebar */
.nav-logout-btn {
    color: var(--danger);
}
.nav-logout-btn:hover {
    background: #fef2f2;
    color: var(--danger);
}
.nav-logout-btn i { color: var(--danger); }
.nav-logout-btn:hover i { color: var(--danger); }

/* ===== MOBILE/TABLET RESPONSIVE ===== */
@media (max-width: 992px) {
    .navbar h1 { display: none !important; }
    
    body.sidebar-active::before {
        content: '';
        position: fixed;
        top: var(--navbar-height);
        left: 0; right: 0; bottom: 0;
        background: rgba(0,0,0,0.4);
        z-index: 999;
        animation: fadeIn 0.2s ease;
        backdrop-filter: blur(2px);
    }
    
    .sidebar { box-shadow: 4px 0 20px rgba(0,0,0,0.15); }
}

@media (max-width: 768px) {
    .navbar { padding: 0 16px; }
    .modal-box { padding: 20px 24px; width: 95%; }
    .modal-footer { flex-direction: column-reverse; }
    .btn-cancel, .btn-confirm { width: 100%; }
}

/* ===== SCROLLBAR STYLING ===== */
.sidebar::-webkit-scrollbar { width: 6px; }
.sidebar::-webkit-scrollbar-track { background: transparent; }
.sidebar::-webkit-scrollbar-thumb {
    background: var(--border);
    border-radius: 3px;
}
.sidebar::-webkit-scrollbar-thumb:hover {
    background: var(--text-light);
}

/* ===== ACTIVE LINK INDICATOR ===== */
.sidebar .nav-links a.active {
    background: var(--bg-light);
    color: var(--primary);
    font-weight: 600;
    border-left: 3px solid var(--primary);
    padding-left: 15px;
}
.sidebar .nav-links a.active i { color: var(--primary); }
</style>

<!-- ✅ Modal JavaScript (FIXED) -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    // ===== Logout Modal Elements =====
    const logoutModal = document.getElementById('logoutModal');
    const logoutTrigger = document.getElementById('logoutTrigger');
    const logoutModalClose = document.getElementById('logoutModalClose');
    const logoutModalCancel = document.getElementById('logoutModalCancel');
    const logoutModalConfirm = document.getElementById('logoutModalConfirm');
    
    const logoutUrl = '../admin/logout.php';
    
    if (logoutTrigger) {
        logoutTrigger.addEventListener('click', function(e) {
            e.preventDefault();
            logoutModal.classList.add('active');
            logoutModal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        });
    }
    
    function closeLogoutModal() {
        logoutModal.classList.remove('active');
        logoutModal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }
    
    if (logoutModalClose) logoutModalClose.addEventListener('click', closeLogoutModal);
    if (logoutModalCancel) logoutModalCancel.addEventListener('click', closeLogoutModal);
    
    if (logoutModal) {
        logoutModal.addEventListener('click', function(e) {
            if (e.target === logoutModal) closeLogoutModal();
        });
    }
    
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && logoutModal.classList.contains('active')) {
            closeLogoutModal();
        }
    });
    
    if (logoutModalConfirm) {
        logoutModalConfirm.addEventListener('click', function() {
            window.location.href = logoutUrl;
        });
    }

    // ===== Sidebar Toggle (FIXED) =====
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const body = document.body;
    
    if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', function(e) {
            e.stopPropagation(); // ✅ FIXED: Was "menu-toggleopagation()" - TYPO!
            sidebar.classList.toggle('active');
            body.classList.toggle('sidebar-active');
        });
    }
    
    // Close sidebar when clicking outside (mobile/tablet only)
    document.addEventListener('click', function(e) {
        if (window.innerWidth <= 992 && 
            sidebar?.classList.contains('active') && 
            !sidebar.contains(e.target) && 
            !menuToggle?.contains(e.target)) {
            sidebar.classList.remove('active');
            body.classList.remove('sidebar-active');
        }
    });
    
    // Close sidebar on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && sidebar?.classList.contains('active')) {
            sidebar.classList.remove('active');
            body.classList.remove('sidebar-active');
        }
    });
    
    // Prevent sidebar clicks from bubbling
    if (sidebar) {
        sidebar.addEventListener('click', function(e) { 
            e.stopPropagation(); 
        });
    }
    
    // Highlight active nav link based on current page
    const currentPath = window.location.pathname.split('/').pop();
    document.querySelectorAll('.sidebar .nav-links a').forEach(link => {
        const linkPath = link.getAttribute('href');
        if (linkPath && linkPath === currentPath) {
            link.classList.add('active');
        }
    });
});
</script>