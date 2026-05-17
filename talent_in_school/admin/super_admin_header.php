<!-- Navbar -->
<nav class="navbar">
    <div class="logo" style="height: 50px; max-width: 180px; object-fit: contain;">
        <a href="super_admin_home.php">
         <img src="../upload_img/logo.jpg" alt="">
        </a>
    </div>

     <h1>TALANTA MANAGEMENT SYSTEM</h1>

    <div class="icon-bar">
        <button class="menu-toggle" id="menuToggle" aria-label="Open menu">
            <i class="fas fa-bars"></i>
        </button>
         <!-- ✅ UPDATED: User icon now links to profile page -->
        <a href="super_admin_profile.php" id="user-btn" class="user-profile-link" title="My Profile">
            <i class="fas fa-user"></i>
        </a>
    </div>
</nav>

<!-- Sidebar Navigation -->
<div class="sidebar" id="sidebar">
    <ul class="nav-links">
        <li>
            <a href="super_admin_home.php">
                <i class="fas fa-home"></i>
                Home
            </a>
        </li>
        <li>
            <a href="admin_view_school.php">
                <i class="fas fa-school"></i>
                Schools
            </a>
        </li>
        <li>
            <a href="admins.php">
                <i class="fas fa-user-shield"></i>
                Admins
            </a>
        </li>
       <!-- <li>
            <a href="">
                <i class="fas fa-futbol"></i>
                Clubs
            </a>
        </li>-->
        
        <!-- ✅ UPDATED: Logout button triggers custom modal (no onclick confirm) -->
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
}
.modal-overlay.active { display: flex; }

@keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

.modal-box {
    background: white;
    border-radius: 16px;
    padding: 24px 28px;
    max-width: 420px;
    width: 90%;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
    animation: slideUp 0.3s ease;
    position: relative;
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
    border-bottom: 1px solid #e2e8f0;
}
.modal-header i {
    font-size: 1.3rem;
    color: #64748b;
    background: #f1f5f9;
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
    color: #1e293b;
    margin: 0;
}

.modal-body {
    color: #334155;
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
    transition: all 0.2s ease;
    border: none;
}
.btn-cancel {
    background: #f1f5f9;
    color: #475569;
}
.btn-cancel:hover {
    background: #e2e8f0;
}
.btn-confirm {
    background: linear-gradient(135deg, #64748b, #475569);
    color: white;
}
.btn-confirm:hover {
    background: linear-gradient(135deg, #475569, #334155);
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(100, 116, 139, 0.4);
}

.modal-close {
    position: absolute;
    top: 12px;
    right: 12px;
    background: none;
    border: none;
    font-size: 1.3rem;
    color: #94a3b8;
    cursor: pointer;
    padding: 4px;
    border-radius: 6px;
    transition: color 0.2s;
    line-height: 1;
}
.modal-close:hover {
    color: #ef4444;
    background: #fee2e2;
}

/* Style the logout button in sidebar to look like a link */
.nav-logout-btn {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 12px 16px;
    background: none;
    border: none;
    color: #334155;
    font-size: 1rem;
    font-weight: 500;
    cursor: pointer;
    text-align: left;
    transition: all 0.2s ease;
    border-radius: 8px;
}
.nav-logout-btn:hover {
    background: #f1f5f9;
    color: #ef4444;
}
.nav-logout-btn i {
    width: 20px;
    text-align: center;
}

/* Mobile responsive */
@media (max-width: 768px) {
    .modal-box { padding: 20px 24px; width: 95%; }
    .modal-footer { flex-direction: column-reverse; }
    .btn-cancel, .btn-confirm { width: 100%; }
}
</style>

<!-- ✅ Modal JavaScript -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    // ===== Logout Modal Elements =====
    const logoutModal = document.getElementById('logoutModal');
    const logoutTrigger = document.getElementById('logoutTrigger');
    const logoutModalClose = document.getElementById('logoutModalClose');
    const logoutModalCancel = document.getElementById('logoutModalCancel');
    const logoutModalConfirm = document.getElementById('logoutModalConfirm');
    
    // Logout URL - update if your logout path differs
    const logoutUrl = '../admin/logout.php';
    
    // Open modal when logout button is clicked
    if (logoutTrigger) {
        logoutTrigger.addEventListener('click', function(e) {
            e.preventDefault();
            logoutModal.classList.add('active');
            logoutModal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden'; // Prevent background scroll
        });
    }
    
    // Close modal function
    function closeLogoutModal() {
        logoutModal.classList.remove('active');
        logoutModal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }
    
    // Close on X button
    if (logoutModalClose) {
        logoutModalClose.addEventListener('click', closeLogoutModal);
    }
    
    // Close on Cancel button
    if (logoutModalCancel) {
        logoutModalCancel.addEventListener('click', closeLogoutModal);
    }
    
    // Close on overlay click (outside modal box)
    if (logoutModal) {
        logoutModal.addEventListener('click', function(e) {
            if (e.target === logoutModal) {
                closeLogoutModal();
            }
        });
    }
    
    // Close on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && logoutModal.classList.contains('active')) {
            closeLogoutModal();
        }
    });
    
    // Confirm logout - redirect to logout.php
    if (logoutModalConfirm) {
        logoutModalConfirm.addEventListener('click', function() {
            window.location.href = logoutUrl;
        });
    }
});
</script>