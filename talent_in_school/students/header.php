<!-- Navbar -->
<nav class="navbar">
    <div class="logo" style="height: 50px; max-width: 180px; object-fit: contain;">
        <a href="student_dashboard.php">
         <img src="../upload_img/logo.jpg" alt="Logo">
        </a>
    </div>

     <h1>TALANTA MANAGEMENT SYSTEM</h1>

    <div class="icon-bar">
        <button class="menu-toggle" id="menuToggle" aria-label="Open menu">
            <i class="fas fa-bars"></i>
        </button>
        <!-- ✅ FIXED: User icon links to student_profile.php -->
        <a href="student_profile.php" class="user-icon-link" title="My Profile">
            <i class="fas fa-user"></i>
        </a>
    </div>
</nav>

<!-- Sidebar Navigation -->
<div class="sidebar" id="sidebar">
    <ul class="nav-links">
        <li>
            <a href="student_dashboard.php">
                <i class="fas fa-home"></i>
                <span>Home</span>
            </a>
        </li>
        <li>
            <a href="student_results.php">
                <i class="fas fa-clipboard-list"></i>
                <span>school Results</span>
            </a>
        </li>
                <li>
            <a href="student_district_results.php">
                <i class="fas fa-clipboard-list"></i>
                <span>District Results</span>
            </a>
        </li>
        <li>
            <a href="student_clubs.php">
                <i class="fas fa-users"></i>
                <span>Clubs</span>
            </a>
        </li>
        <li>
            <a href="manage_announcements.php">
                <i class="fas fa-bullhorn"></i>
                <span>Announcements</span>
            </a>
        </li>
        <li>
            <button type="button" class="nav-logout-btn" id="logoutTrigger">
                <i class="fas fa-sign-out-alt"></i> Logout
            </button>
        </li>
    </ul>
</div>

<!-- 🌑 Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- 🔔 LOGOUT MODAL -->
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

<!-- ✅ Modal CSS -->
<style>
.modal-overlay {
    display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(0, 0, 0, 0.5); z-index: 9999;
    align-items: center; justify-content: center;
    animation: fadeIn 0.2s ease; backdrop-filter: blur(4px);
}
.modal-overlay.active { display: flex; }
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }

.modal-box {
    background: white; border-radius: 16px; padding: 24px 28px;
    max-width: 420px; width: 90%;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
    animation: slideUp 0.3s ease; position: relative;
    border: 1px solid #e2e8f0;
}
@keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }

.modal-header {
    display: flex; align-items: center; gap: 12px;
    margin-bottom: 16px; padding-bottom: 12px;
    border-bottom: 1px solid #e2e8f0;
}
.modal-header i {
    font-size: 1.3rem; color: #64748b; background: #f8fafc;
    width: 36px; height: 36px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
}
.modal-header h3 { font-size: 1.15rem; font-weight: 700; color: #1e293b; margin: 0; }
.modal-body { color: #334155; font-size: 0.95rem; line-height: 1.6; margin-bottom: 20px; }
.modal-footer { display: flex; gap: 12px; justify-content: flex-end; }

.btn-cancel, .btn-confirm {
    padding: 10px 24px; border-radius: 10px; font-size: 0.95rem;
    font-weight: 600; cursor: pointer; transition: all 0.2s; border: none;
}
.btn-cancel { background: #f1f5f9; color: #334155; }
.btn-cancel:hover { background: #e2e8f0; transform: translateY(-1px); }
.btn-confirm { background: linear-gradient(135deg, #ef4444, #dc2626); color: white; }
.btn-confirm:hover {
    background: linear-gradient(135deg, #dc2626, #b91c1c);
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
}
.modal-close {
    position: absolute; top: 12px; right: 12px; background: none; border: none;
    font-size: 1.3rem; color: #64748b; cursor: pointer; padding: 4px;
    border-radius: 6px; transition: all 0.2s; line-height: 1;
    display: flex; align-items: center; justify-content: center;
    width: 32px; height: 32px;
}
.modal-close:hover { color: #ef4444; background: #fee2e2; }

.nav-logout-btn {
    color: #ef4444; background: none; border: none; width: 100%;
    text-align: left; cursor: pointer; font: inherit;
}
.nav-logout-btn:hover { background: #fef2f2; }

/* ✅ User Icon in Navbar */
.icon-bar .user-icon-link {
    display: flex; align-items: center; justify-content: center;
    width: 36px; height: 36px; background: rgba(255,255,255,0.15);
    color: white; border-radius: 50%; text-decoration: none;
    font-size: 1.1rem; transition: all 0.2s ease;
    margin-left: 8px; border: 2px solid transparent;
}
.icon-bar .user-icon-link:hover {
    background: white; color: #3b82f6; border-color: #3b82f6;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.25);
}
.icon-bar .user-icon-link:active { transform: translateY(0); }

.sidebar {
    position: fixed;
    top: 80px;
    left: calc(-1 * var(--sidebar-width));
    width: var(--sidebar-width);
    height: 100hv;
    background: #fff;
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

/* ✅ ADDED: Hide navbar title on tablet & mobile screens */
@media (max-width: 992px) {
    .navbar h1 {
        display: none !important;
    }
}
</style>

<!-- ✅ Modal JavaScript -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const logoutModal = document.getElementById('logoutModal');
    const logoutTrigger = document.getElementById('logoutTrigger');
    const logoutModalClose = document.getElementById('logoutModalClose');
    const logoutModalCancel = document.getElementById('logoutModalCancel');
    const logoutModalConfirm = document.getElementById('logoutModalConfirm');
    const logoutUrl = '../students/logout.php';
    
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
});
</script>