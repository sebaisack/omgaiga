<?php
session_start();
include "../component/connect.php";

// ✅ Only Ward Manager can access
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'ward_manager') {
    header("Location: ../login/unified_login.php?role=ward_manager");
    exit;
}

// 🔧 Fetch session data (matches unified_login.php keys)
$wm_region   = $_SESSION['region'] ?? '';
$wm_district = $_SESSION['district'] ?? '';
$wm_ward     = $_SESSION['ward'] ?? '';
$wm_name     = $_SESSION['user_name'] ?? 'Ward Manager';

$school_id = $_GET['school_id'] ?? null;

/* ===============================
   📋 FETCH SCHOOL & RESULTS
   =============================== */
$school_results = [];
$school_info = null;

if ($school_id) {
    // ✅ Fetch school with ward verification
    $stmt = $pdo->prepare("SELECT school_name, region, district, ward FROM schools WHERE school_id = ?");
    $stmt->execute([$school_id]);
    $school_info = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // ✅ Verify school is in manager's jurisdiction
    if (!$school_info || 
        $school_info['region'] !== $wm_region || 
        $school_info['district'] !== $wm_district || 
        $school_info['ward'] !== $wm_ward) {
        die("Access denied: School not in your ward.");
    }
    
    // ✅ Fetch results filtered by school (ward already verified via school_id)
    $r_query = "SELECT r.result_id, s.student_name, s.username, s.club, r.talent_name, r.total_score, r.grade, r.status, r.uploaded_at 
                FROM results r 
                JOIN students s ON r.student_id = s.id 
                WHERE s.school_id = ?";
    $r_params = [$school_id];
    
    $search_r = trim($_GET['results_search'] ?? '');
    
    if (!empty($search_r)) {
        $sp = "%$search_r%";
        $r_query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR r.talent_name LIKE ?)";
        $r_params[] = $sp; $r_params[] = $sp; $r_params[] = $sp;
    }
    
    // 🎯 SORT: Highest scores first, then by status, then by date
    $r_query .= " ORDER BY r.total_score DESC, r.status ASC, r.uploaded_at DESC";
    $stmt = $pdo->prepare($r_query);
    $stmt->execute($r_params);
    $school_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* ===============================
   🔄 AJAX LIVE SEARCH HANDLER
   =============================== */
if (isset($_GET['ajax_search']) && $_GET['ajax_search'] === '1' && $school_id) {
    header('Content-Type: application/json');
    
    $search_term = trim($_GET['q'] ?? '');
    
    $ajax_query = "SELECT r.result_id, s.student_name, s.username, s.club, r.talent_name, r.total_score, r.grade, r.status, r.uploaded_at 
                   FROM results r 
                   JOIN students s ON r.student_id = s.id 
                   WHERE s.school_id = ?";
    $ajax_params = [$school_id];
    
    if (!empty($search_term)) {
        $sp = "%$search_term%";
        $ajax_query .= " AND (s.student_name LIKE ? OR s.username LIKE ? OR r.talent_name LIKE ?)";
        $ajax_params[] = $sp; $ajax_params[] = $sp; $ajax_params[] = $sp;
    }
    
    $ajax_query .= " ORDER BY r.total_score DESC, r.status ASC, r.uploaded_at DESC";
    $stmt = $pdo->prepare($ajax_query);
    $stmt->execute($ajax_params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $output = [];
    foreach ($results as $r) {
        $isPending = ($r['status'] === 'Pending');
        $isPromoted = ($r['status'] === 'Promoted');
        
        // Grade badge class
        $gradeClass = match(strtolower($r['grade'][0] ?? '')) {
            'a' => 'grade-a',
            'b' => 'grade-b', 
            'c' => 'grade-c',
            'd' => 'grade-d',
            default => 'grade-f'
        };
        
        // Status badge class
        $statusClass = match($r['status']) {
            'Pending' => 'status-pending',
            'Promoted' => 'status-promoted',
            default => 'status-not-pending'
        };
        
        // ✅ Award logic - Awarded if score >= 50%
        $isAwarded = ($r['total_score'] >= 50);
        $awardText = $isAwarded ? '🏆 Awarded' : '🎖️ Not Awarded';
        $awardClass = $isAwarded ? 'award-yes' : 'award-no';
        
        $output[] = [
            'result_id' => $r['result_id'],
            'student_name' => htmlspecialchars($r['student_name']),
            'username' => htmlspecialchars($r['username']),
            'club' => htmlspecialchars($r['club']),
            'talent_name' => htmlspecialchars($r['talent_name']),
            'total_score' => $r['total_score'],
            'grade' => htmlspecialchars($r['grade']),
            'grade_class' => $gradeClass,
            'status' => htmlspecialchars($r['status']),
            'status_class' => $statusClass,
            'uploaded_at' => date('M d, Y', strtotime($r['uploaded_at'])),
            'is_pending' => $isPending,
            'is_promoted' => $isPromoted,
            'award_html' => '<span class="award-badge ' . $awardClass . '">' . $awardText . '</span>'
        ];
    }
    
    echo json_encode(['success' => true, 'data' => $output, 'count' => count($output)]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Results - <?= htmlspecialchars($school_info['school_name'] ?? '') ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <style>
        :root { 
            --primary:#3b82f6; 
            --primary-dark:#1e40af; 
            --success:#27ae60; 
            --danger:#c0392b; 
            --dark:#2c3e50; 
            --light:#f8fafc; 
            --border:#e2e8f0; 
            --text:#334155; 
            --text-light:#64748b; 
            --shadow:0 2px 8px rgba(0,0,0,0.06); 
            --radius:8px; 
        }
        *{box-sizing:border-box;margin:0;padding:0;}
        body{font-family:'Segoe UI',Arial,sans-serif;background:#f4f6f9;margin:0;padding-top:65px;color:var(--text);line-height:1.5;}
        .container{max-width:1200px;margin:0 auto;padding:20px;}
        
        .page-header{background:white;padding:18px 22px;border-radius:var(--radius);margin-bottom:20px;display:flex;justify-content:space-between;align-items:center;box-shadow:var(--shadow);flex-wrap:wrap;gap:10px;}
        .page-header h2{display:flex;align-items:center;gap:10px;}
        .page-header .ward-badge{font-size:0.85rem;color:var(--text-light);font-weight:500;}
        .btn-back{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;background:#94a3b8;color:white;border:none;border-radius:6px;cursor:pointer;font-size:0.9rem;text-decoration:none;transition:background 0.2s;}
        .btn-back:hover{background:#64748b;}
        
        .section-header{display:flex;justify-content:space-between;align-items:center;margin:22px 0 12px;flex-wrap:wrap;gap:12px;}
        .section-title{font-size:1.15rem;color:var(--dark);font-weight:600;display:flex;align-items:center;gap:8px;}
        
        .search-box{display:flex;align-items:center;background:white;border:2px solid var(--border);border-radius:25px;padding:8px 16px;min-width:200px;position:relative;flex:1;max-width:400px;}
        .search-box input{border:none;outline:none;padding:6px 8px;font-size:0.92rem;width:100%;background:transparent;color:var(--text);}
        .search-box i{margin-right:8px;color:var(--text-light);}
        .search-box .loading{position:absolute;right:12px;top:50%;transform:translateY(-50%);color:var(--primary);display:none;}
        .search-box .loading.active{display:block;}
        
        .table-wrapper{background:white;border-radius:var(--radius);box-shadow:var(--shadow);overflow:hidden;margin-bottom:20px;}
        table{width:100%;border-collapse:collapse;}
        th{background:var(--dark);color:white;padding:12px 14px;text-align:left;font-weight:600;font-size:0.88rem;}
        td{padding:11px 14px;border-bottom:1px solid var(--border);font-size:0.91rem;}
        tr:hover{background:var(--light);}
        
        .grade-badge{display:inline-block;padding:3px 9px;border-radius:5px;font-weight:600;font-size:0.83rem;}
        .grade-a{background:#dcfce7;color:#166534;}
        .grade-b{background:#dbeafe;color:#1e40af;}
        .grade-c{background:#fef3c7;color:#92400e;}
        .grade-d{background:#fed7aa;color:#c2410c;}
        .grade-f{background:#fee2e2;color:#b91c1c;}
        
        .status-badge{display:inline-block;padding:4px 12px;border-radius:15px;font-size:0.78rem;font-weight:600;text-transform:uppercase;}
        .status-pending{background:#fef3c7;color:#92400e;}
        .status-not-pending{background:#fee2e2;color:#b91c1c;}
        .status-promoted{background:#dcfce7;color:#166534;}
        
        /* ✅ Award badge styles */
        .award-badge{display:inline-block;padding:4px 12px;border-radius:15px;font-size:0.78rem;font-weight:600;}
        .award-yes{background:#dcfce7;color:#166534;}
        .award-no{background:#f1f5f9;color:#64748b;}
        
        .empty-state{text-align:center;padding:35px 20px;color:var(--text-light);}
        .no-results{text-align:center;padding:20px;color:var(--text-light);font-style:italic;}
        
        .results-count{color:var(--text-light);font-size:0.9rem;margin-left:10px;}
        
        @media(max-width:768px){
            .page-header{flex-direction:column;text-align:center;gap:12px;}
            .section-header{flex-direction:column;align-items:flex-start;}
            .search-box{min-width:100%;width:100%;max-width:none;}
            table{font-size:0.85rem;min-width:600px;display:block;overflow-x:auto;}
            th:nth-child(4), td:nth-child(4),
            th:nth-child(5), td:nth-child(5) { display: none; }
        }
        @media(max-width:480px){
            th:nth-child(3), td:nth-child(3) { display: none; }
            .grade-badge, .status-badge, .award-badge { font-size: 0.75rem; padding: 2px 8px; }
        }
    </style>
</head>
<body>
<?php include 'ward_manager_header.php'; ?>

<div class="container">
    <div class="page-header">
        <div>
            <h2><i class="fas fa-clipboard-list"></i> <?= htmlspecialchars($school_info['school_name'] ?? 'Select a School') ?></h2>
            <span class="ward-badge">
                <i class="fas fa-map-pin"></i> 
                <?= htmlspecialchars($wm_ward) ?> Ward, <?= htmlspecialchars($wm_district) ?> District
            </span>
        </div>
       <!-- <a href="ward_manager_dashboard.php" class="btn-back"><i class="fas fa-arrow-left"></i> Back to Schools</a>-->
    </div>

    <?php if($school_info): ?>
        
        <!-- 🔍 LIVE SEARCH ONLY (No date filters, no actions) -->
        <div class="section-header">
            <div class="section-title">
                <i class="fas fa-users"></i> Student Results
                <span class="results-count" id="resultsCount">(<?= count($school_results) ?> found)</span>
            </div>
            <div class="search-box">
                <i class="fas fa-search" style="margin-right:8px;color:var(--text-light);"></i>
                <input type="text" id="liveSearch" placeholder="Search by name, username or talent..." value="<?= htmlspecialchars($_GET['results_search'] ?? '') ?>" autocomplete="off">
                <i class="fas fa-spinner fa-spin loading" id="searchLoading"></i>
            </div>
        </div>

        <!-- ✅ RESULTS TABLE (View Only) -->
        <?php if(!empty($school_results) || !empty($_GET['results_search'])): ?>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width:50px;text-align:center;">#</th>
                            <th>Student</th>
                            <th>Username</th>
                            <th>Club</th>
                            <th>Talent</th>
                            <th>Score</th>
                            <th>Grade</th>
                            <th>Status</th>
                            <th>Award</th>
                            <th>Uploaded</th>
                        </tr>
                    </thead>
                    <tbody id="resultsBody">
                        <?php $counter = 1; foreach($school_results as $r): 
                            $isPending = ($r['status'] === 'Pending');
                            $isPromoted = ($r['status'] === 'Promoted');
                            
                            $gradeClass = match(strtolower($r['grade'][0] ?? '')) {
                                'a' => 'grade-a',
                                'b' => 'grade-b', 
                                'c' => 'grade-c',
                                'd' => 'grade-d',
                                default => 'grade-f'
                            };
                            
                            $statusClass = match($r['status']) {
                                'Pending' => 'status-pending',
                                'Promoted' => 'status-promoted',
                                default => 'status-not-pending'
                            };
                            
                            // ✅ Award logic - Awarded if score >= 50%
                            $isAwarded = ($r['total_score'] >= 50);
                            $awardText = $isAwarded ? '🏆 Awarded' : '🎖️ Not Awarded';
                            $awardClass = $isAwarded ? 'award-yes' : 'award-no';
                        ?>
                        <tr>
                            <td style="text-align:center;font-weight:600;"><?= $counter++ ?></td>
                            <td><strong><?= htmlspecialchars($r['student_name']) ?></strong></td>
                            <td style="font-family:monospace;color:#2563eb"><?= htmlspecialchars($r['username']) ?></td>
                            <td><?= htmlspecialchars($r['club']) ?></td>
                            <td><?= htmlspecialchars($r['talent_name']) ?></td>
                            <td><strong><?= $r['total_score'] ?>%</strong></td>
                            <td><span class="grade-badge <?= $gradeClass ?>"><?= htmlspecialchars($r['grade']) ?></span></td>
                            <td><span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($r['status']) ?></span></td>
                            <td><span class="award-badge <?= $awardClass ?>"><?= $awardText ?></span></td>
                            <td style="color:var(--text-light);font-size:0.85rem;"><?= date('M d, Y', strtotime($r['uploaded_at'])) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div id="noResults" class="no-results" style="display:none;">
                    <i class="fas fa-search"></i><br><br>
                    No students match "<strong><?= htmlspecialchars($_GET['results_search'] ?? '') ?></strong>"
                </div>
            </div>
            
            <?php if(empty($school_results) && !empty($_GET['results_search'])): ?>
                <div style="text-align:center;padding:15px;color:var(--text-light);">
                    <i class="fas fa-info-circle"></i> Try different search terms.
                </div>
            <?php endif; ?>
            
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-clipboard-list"></i><br><br>
                <strong>No results found</strong><br>
                <?php if(!empty($_GET['results_search'])): ?>
                    Try adjusting your search, or <a href="?school_id=<?= htmlspecialchars($school_id) ?>" style="color:var(--primary);">clear filters</a>.
                <?php else: ?>
                    No assessments uploaded yet for this school.
                <?php endif; ?>
            </div>
        <?php endif; ?>
        
    <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-exclamation-triangle"></i><br><br>
            <strong>Invalid School</strong><br>
            <a href="ward_manager_dashboard.php" class="btn-back" style="margin-top:10px;">Back to Dashboard</a>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const liveSearch = document.getElementById('liveSearch');
    const searchLoading = document.getElementById('searchLoading');
    const resultsBody = document.getElementById('resultsBody');
    const noResults = document.getElementById('noResults');
    const resultsCount = document.getElementById('resultsCount');
    const schoolId = new URLSearchParams(window.location.search).get('school_id');
    
    console.log('🔍 View-only results page loaded for school:', schoolId);
    
    // 🔄 LIVE SEARCH FUNCTIONALITY (View Only - No Actions)
    let searchTimeout;
    if(liveSearch) {
        liveSearch.addEventListener('input', function(e) {
            const query = e.target.value.trim();
            
            clearTimeout(searchTimeout);
            searchLoading.classList.add('active');
            
            searchTimeout = setTimeout(function() {
                // If empty search, reload page without search param
                if (query === '') {
                    window.location.href = '?school_id=' + encodeURIComponent(schoolId);
                    return;
                }
                
                let ajaxUrl = '?ajax_search=1&school_id=' + encodeURIComponent(schoolId) + '&q=' + encodeURIComponent(query);
                
                fetch(ajaxUrl)
                    .then(response => response.json())
                    .then(data => {
                        searchLoading.classList.remove('active');
                        if (data.success) {
                            updateResultsTable(data.data);
                            // Update count
                            if(resultsCount) {
                                resultsCount.textContent = '(' + data.count + ' found)';
                            }
                        }
                    })
                    .catch(error => {
                        console.error('🔍 Search error:', error);
                        searchLoading.classList.remove('active');
                        alert('⚠️ Error loading results. Please try again.');
                    });
            }, 300);
        });
    }
    
    // Update table with AJAX results
    function updateResultsTable(results) {
        if (results.length === 0) {
            resultsBody.innerHTML = '';
            noResults.style.display = 'block';
            return;
        }
        
        noResults.style.display = 'none';
        let html = '';
        
        results.forEach((r, index) => {
            html += `<tr>
                <td style="text-align:center;font-weight:600;">${index + 1}</td>
                <td><strong>${r.student_name}</strong></td>
                <td style="font-family:monospace;color:#2563eb">${r.username}</td>
                <td>${r.club}</td>
                <td>${r.talent_name}</td>
                <td><strong>${r.total_score}%</strong></td>
                <td><span class="grade-badge ${r.grade_class}">${r.grade}</span></td>
                <td><span class="status-badge ${r.status_class}">${r.status}</span></td>
                <td>${r.award_html}</td>
                <td style="color:var(--text-light);font-size:0.85rem;">${r.uploaded_at}</td>
            </tr>`;
        });
        
        resultsBody.innerHTML = html;
    }
    
    // Clear search on Escape key
    if(liveSearch) {
        liveSearch.addEventListener('keydown', function(e) {
            if(e.key === 'Escape' && this.value !== '') {
                this.value = '';
                window.location.href = '?school_id=' + encodeURIComponent(schoolId);
            }
        });
    }
});
</script>
</body>
</html>