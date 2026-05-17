<?php
// File: /district_manager/reports.php
session_start();
include "../component/connect.php";

// ✅ SECURITY FIX: Standardized authentication check (matches what login.php sets)
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'district_manager') {
    header("Location: /talent_in_school/login/unified_login.php?role=district_manager");
    exit;
}

// 🔐 SECURITY FIX: Get standardized session keys for geographic scoping
$dm_region   = $_SESSION['region'] ?? '';
$dm_district = $_SESSION['district'] ?? '';

/* ===============================
   📊 REPORT FILTERS & DATA FETCH
   =============================== */
$date_from   = $_GET['from'] ?? date('Y-01-01');
$date_to     = $_GET['to'] ?? date('Y-m-d');
$filter_club = $_GET['club'] ?? '';
$filter_grade = $_GET['grade'] ?? '';
$filter_status = $_GET['status'] ?? 'Promoted'; // Default to promoted

// 🔐 SECURITY FIX: Build dynamic query with filters + geographic scoping
$query = "SELECT r.*, s.student_name, s.username, s.club, s.standard 
          FROM results r 
          JOIN students s ON r.student_id = s.id
          JOIN schools sch ON s.school_id = sch.school_id
          WHERE 1=1
          AND sch.region = ?
          AND sch.district = ?";
$params = [$dm_region, $dm_district]; // ← Added scope params FIRST

if ($date_from) { $query .= " AND DATE(r.uploaded_at) >= ?"; $params[] = $date_from; }
if ($date_to) { $query .= " AND DATE(r.uploaded_at) <= ?"; $params[] = $date_to; }
if ($filter_club) { $query .= " AND s.club = ?"; $params[] = $filter_club; }
if ($filter_grade) { $query .= " AND r.grade = ?"; $params[] = $filter_grade; }
if ($filter_status) { $query .= " AND r.status = ?"; $params[] = $filter_status; }

$query .= " ORDER BY r.uploaded_at DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 📈 Aggregate statistics for charts (already scoped via $report_data)
$stats = [
    'total' => count($report_data),
    'avg_score' => $report_data ? round(array_sum(array_column($report_data, 'total_score')) / count($report_data), 1) : 0,
    'pass_rate' => $report_data ? round((count(array_filter($report_data, fn($r) => $r['total_score'] >= 50)) / count($report_data)) * 100, 1) : 0,
];

// 🔐 SECURITY FIX: Grade distribution - scoped to manager's region/district
$grade_dist = $pdo->prepare("
    SELECT r.grade, COUNT(*) as cnt 
    FROM results r
    JOIN students s ON r.student_id = s.id
    JOIN schools sch ON s.school_id = sch.school_id
    WHERE r.status = 'Promoted'
    AND sch.region = ?
    AND sch.district = ?
    GROUP BY r.grade 
    ORDER BY r.grade
");
$grade_dist->execute([$dm_region, $dm_district]);
$grade_dist = $grade_dist->fetchAll(PDO::FETCH_KEY_PAIR);

// 🔐 SECURITY FIX: Club performance - scoped to manager's region/district
$club_perf = $pdo->prepare("
    SELECT s.club, AVG(r.total_score) as avg_score, COUNT(*) as cnt
    FROM results r
    JOIN students s ON r.student_id = s.id
    JOIN schools sch ON s.school_id = sch.school_id
    WHERE r.status = 'Promoted'
    AND sch.region = ?
    AND sch.district = ?
    GROUP BY s.club
    ORDER BY avg_score DESC
    LIMIT 10
");
$club_perf->execute([$dm_region, $dm_district]);
$club_perf = $club_perf->fetchAll(PDO::FETCH_ASSOC);

// 🔐 SECURITY FIX: Monthly trend - scoped to manager's region/district
$monthly = $pdo->prepare("
    SELECT DATE_FORMAT(r.uploaded_at, '%Y-%m') as month, COUNT(*) as cnt
    FROM results r
    JOIN students s ON r.student_id = s.id
    JOIN schools sch ON s.school_id = sch.school_id
    WHERE r.status = 'Promoted'
    AND sch.region = ?
    AND sch.district = ?
    GROUP BY month
    ORDER BY month ASC
    LIMIT 12
");
$monthly->execute([$dm_region, $dm_district]);
$monthly = $monthly->fetchAll(PDO::FETCH_ASSOC);

// 🔐 SECURITY FIX: Filter options - only show clubs in manager's region/district
$clubs = $pdo->prepare("
    SELECT DISTINCT s.club 
    FROM students s
    JOIN schools sch ON s.school_id = sch.school_id
    WHERE sch.region = ? AND sch.district = ?
    ORDER BY s.club ASC
");
$clubs->execute([$dm_region, $dm_district]);
$clubs = $clubs->fetchAll(PDO::FETCH_COLUMN);

$grades = ['A+','A','B+','B','C','D','E','F'];
$statuses = ['Pending', 'Promoted', 'Not Pending'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports & Analytics - District Manager</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* ===== CSS VARIABLES (Match header.php for consistency) ===== */
        :root {
            --primary: #3498db;
            --primary-dark: #2980b9;
            --success: #166534;
            --success-light: #22c55e;
            --warning: #92400e;
            --warning-light: #f59e0b;
            --info: #1e40af;
            --info-light: #3b82f6;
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
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--bg-light);
            color: var(--text-dark);
            line-height: 1.6;
            min-height: 100vh;
        }

        /* ===== CONTENT WRAPPER ===== */
        .container {
            padding: 20px;
            transition: margin-left 0.3s ease;
            max-width: 1400px;
            margin: 0 auto;
        }
        
        @media (min-width: 993px) {
            body.sidebar-active .container {
                margin-left: var(--sidebar-width);
            }
        }
        
        @media (max-width: 992px) {
            .container { margin-left: 0 !important; }
        }

        /* ===== PAGE HEADER ===== */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin: calc(var(--navbar-height) + 10px) 0 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }
        .page-title {
            font-size: 1.8rem;
            font-weight: 600;
            color: var(--text-dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .page-title i { color: var(--primary); }

        /* ===== EXPORT BUTTONS ===== */
        .export-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 10px 18px;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 500;
            cursor: pointer;
            transition: var(--transition);
            border: none;
            text-decoration: none;
        }
        .btn-primary {
            background: var(--primary);
            color: white;
        }
        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(52, 152, 219, 0.4);
        }
        .btn-outline {
            background: var(--bg-white);
            color: var(--text-medium);
            border: 1px solid var(--border);
        }
        .btn-outline:hover {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
            transform: translateY(-2px);
        }

        /* ===== FILTERS CARD ===== */
        .filters-card {
            background: var(--bg-white);
            border-radius: var(--radius);
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
        }
        .filters-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            align-items: end;
        }
        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .filter-group label {
            font-size: 0.85rem;
            font-weight: 500;
            color: var(--text-medium);
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .filter-group label i { color: var(--primary); }
        .filter-group input,
        .filter-group select {
            padding: 10px 14px;
            border: 2px solid var(--border);
            border-radius: 8px;
            font-size: 0.95rem;
            color: var(--text-dark);
            background: var(--bg-white);
            transition: var(--transition);
        }
        .filter-group input:focus,
        .filter-group select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.15);
        }
        .btn-apply {
            padding: 10px 20px;
            background: linear-gradient(135deg, var(--primary), var(--info));
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-apply:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(52, 152, 219, 0.4);
        }

        /* ===== STATS GRID ===== */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1rem;
            margin: 1.5rem 0 2rem;
        }
        .stat-card {
            background: var(--bg-white);
            padding: 20px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: 15px;
            transition: var(--transition);
        }
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-hover);
        }
        .stat-card .icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            color: white;
            flex-shrink: 0;
        }
        .stat-card .icon.blue { background: linear-gradient(135deg, var(--info), var(--info-light)); }
        .stat-card .icon.green { background: linear-gradient(135deg, var(--success), var(--success-light)); }
        .stat-card .icon.orange { background: linear-gradient(135deg, var(--warning), var(--warning-light)); }
        .stat-card .icon.purple { background: linear-gradient(135deg, var(--purple), #a78bfa); }
        .stat-card .value {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--text-dark);
            line-height: 1.2;
        }
        .stat-card .label {
            font-size: 0.85rem;
            color: var(--text-light);
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        /* ===== CHARTS GRID ===== */
        .charts-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        .chart-card {
            background: var(--bg-white);
            border-radius: var(--radius);
            padding: 20px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
        }
        .chart-card h3 {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .chart-card h3 i { color: var(--primary); }
        .chart-container {
            position: relative;
            height: 280px;
            width: 100%;
        }

        /* ===== TABLE SECTION ===== */
        .table-section {
            background: var(--bg-white);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            overflow: hidden;
            margin-bottom: 2rem;
        }
        .table-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px 20px;
            border-bottom: 1px solid var(--border);
            background: linear-gradient(135deg, #f1f5f9, #e2e8f0);
        }
        .table-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--text-dark);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .table-title i { color: var(--primary); }
        .table-wrap {
            overflow-x: auto;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.95rem;
        }
        thead {
            background: var(--bg-light);
            position: sticky;
            top: 0;
            z-index: 10;
        }
        th {
            padding: 14px 12px;
            text-align: left;
            font-weight: 600;
            color: var(--text-medium);
            border-bottom: 2px solid var(--border);
            text-transform: uppercase;
            font-size: 0.8rem;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }
        td {
            padding: 14px 12px;
            border-bottom: 1px solid var(--border);
            color: var(--text-medium);
            vertical-align: middle;
        }
        tbody tr {
            transition: var(--transition);
        }
        tbody tr:hover {
            background: #f8fafc;
        }
        tbody tr:last-child td { border-bottom: none; }

        /* ===== GRADE & STATUS BADGES ===== */
        .grade-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
        }
        .grade-badge.grade-a {
            background: #dcfce7;
            color: var(--success);
            border: 1px solid #86efac;
        }
        .grade-badge.grade-b {
            background: #fef3c7;
            color: var(--warning);
            border: 1px solid #fcd34d;
        }
        .grade-badge.grade-c {
            background: #dbeafe;
            color: var(--info);
            border: 1px solid #93c5fd;
        }
        .grade-badge.grade-d {
            background: #fee2e2;
            color: var(--danger);
            border: 1px solid #fca5a5;
        }
        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        .status-badge.status-promoted {
            background: #dcfce7;
            color: var(--success);
        }
        .status-badge.status-pending {
            background: #fef3c7;
            color: var(--warning);
        }
        .status-badge.status-not-pending {
            background: #f1f5f9;
            color: var(--text-light);
        }

        /* ===== EMPTY STATE ===== */
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-light);
        }
        .empty-state i {
            font-size: 2.5rem;
            margin-bottom: 12px;
            opacity: 0.6;
        }
        .empty-state strong {
            display: block;
            margin: 8px 0 6px;
            color: var(--text-medium);
            font-size: 1rem;
        }

        /* ===== PRINT STYLES ===== */
        @media print {
            .no-print { display: none !important; }
            body { background: white; }
            .container { padding: 0; max-width: 100%; margin: 0; }
            .page-header { border-bottom: 2px solid #000; margin: 0 0 20px 0; padding: 10px 0; }
            .filters-card, .export-actions { display: none; }
            .stat-card, .chart-card, .table-section {
                break-inside: avoid;
                page-break-inside: avoid;
                box-shadow: none;
                border: 1px solid #ccc;
            }
            .chart-container { height: 200px !important; }
            table { font-size: 0.85rem; }
            th, td { padding: 8px 6px; }
        }

        /* ===== RESPONSIVE DESIGN ===== */
        @media (max-width: 1024px) {
            .page-header { flex-direction: column; align-items: flex-start; }
            .export-actions { width: 100%; justify-content: flex-start; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .charts-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 768px) {
            .container { padding: 15px; }
            .page-title { font-size: 1.5rem; }
            .filters-grid { grid-template-columns: 1fr 1fr; }
            .stats-grid { grid-template-columns: 1fr 1fr; }
            .stat-card { padding: 16px; gap: 12px; }
            .stat-card .value { font-size: 1.4rem; }
            .stat-card .icon { width: 42px; height: 42px; font-size: 1.1rem; }
            th, td { padding: 12px 8px; font-size: 0.9rem; }
            th:nth-child(4), td:nth-child(4),
            th:nth-child(5), td:nth-child(5) { display: none; }
            .chart-container { height: 240px; }
        }
        @media (max-width: 480px) {
            .stats-grid { grid-template-columns: 1fr; }
            .filters-grid { grid-template-columns: 1fr; }
            .filter-group input,
            .filter-group select { font-size: 0.9rem; padding: 9px 12px; }
            .btn { padding: 9px 16px; font-size: 0.85rem; }
            th:nth-child(3), td:nth-child(3) { display: none; }
            .page-link { min-width: 32px; height: 32px; padding: 0 8px; font-size: 0.85rem; }
        }

        /* ===== SCROLLBAR ===== */
        .table-wrap::-webkit-scrollbar,
        .chart-container::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb {
            background: var(--border);
            border-radius: 3px;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: var(--text-light);
        }
    </style>
</head>
<body>

<?php include 'district_manager_header.php'; ?>

<div class="container">
    <!-- Page Header -->
    <div class="page-header">
        <h1 class="page-title"><i class="fas fa-chart-pie"></i> District Reports & Analytics</h1>
        <div class="export-actions no-print">
            <button class="btn btn-outline" onclick="window.print()"><i class="fas fa-print"></i> Print</button>
            <button class="btn btn-primary" onclick="exportCSV()"><i class="fas fa-file-csv"></i> Export CSV</button>
            <button class="btn btn-outline" onclick="exportPDF()"><i class="fas fa-file-pdf"></i> Export PDF</button>
        </div>
    </div>

    <!-- Filters Card -
    <div class="filters-card no-print">
        <form method="GET" class="filters-grid">
            <div class="filter-group">
                <label><i class="far fa-calendar"></i> From Date</label>
                <input type="date" name="from" value="<?= htmlspecialchars($date_from) ?>">
            </div>
            <div class="filter-group">
                <label><i class="far fa-calendar"></i> To Date</label>
                <input type="date" name="to" value="<?= htmlspecialchars($date_to) ?>">
            </div>
            <div class="filter-group">
                <label><i class="fas fa-users"></i> Club</label>
                <select name="club">
                    <option value="">All Clubs</option>
                    <?php foreach($clubs as $c): ?>
                        <option value="<?= htmlspecialchars($c) ?>" <?= $filter_club === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label><i class="fas fa-award"></i> Grade</label>
                <select name="grade">
                    <option value="">All Grades</option>
                    <?php foreach($grades as $g): ?>
                        <option value="<?= $g ?>" <?= $filter_grade === $g ? 'selected' : '' ?>><?= $g ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label><i class="fas fa-toggle-on"></i> Status</label>
                <select name="status">
                    <?php foreach($statuses as $s): ?>
                        <option value="<?= $s ?>" <?= $filter_status === $s ? 'selected' : '' ?>><?= $s ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <button type="submit" class="btn-apply"><i class="fas fa-filter"></i> Apply Filters</button>
            </div>
        </form>
    </div>-->

    <!-- Stats Cards -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="icon blue"><i class="fas fa-list"></i></div>
            <div class="value"><?= number_format($stats['total']) ?></div>
            <div class="label">Total Records</div>
        </div>
        <div class="stat-card">
            <div class="icon green"><i class="fas fa-percentage"></i></div>
            <div class="value"><?= $stats['avg_score'] ?>%</div>
            <div class="label">Average Score</div>
        </div>
        <div class="stat-card">
            <div class="icon orange"><i class="fas fa-check-circle"></i></div>
            <div class="value"><?= $stats['pass_rate'] ?>%</div>
            <div class="label">Pass Rate (≥50%)</div>
        </div>
        <div class="stat-card">
            <div class="icon purple"><i class="fas fa-calendar-week"></i></div>
            <div class="value"><?= count($monthly) ?></div>
            <div class="label">Months Tracked</div>
        </div>
    </div>

    <!-- Charts Section -->
    <div class="charts-grid">
        <!-- Grade Distribution Pie Chart -->
        <div class="chart-card">
            <h3><i class="fas fa-chart-pie"></i> Grade Distribution</h3>
            <div class="chart-container">
                <canvas id="gradeChart"></canvas>
            </div>
        </div>
        
        <!-- Club Performance Bar Chart -->
        <div class="chart-card">
            <h3><i class="fas fa-chart-bar"></i> Top Clubs by Avg Score</h3>
            <div class="chart-container">
                <canvas id="clubChart"></canvas>
            </div>
        </div>
        
        <!-- Monthly Trend Line Chart -->
        <div class="chart-card" style="grid-column: 1 / -1;">
            <h3><i class="fas fa-chart-line"></i> Promotions Over Time</h3>
            <div class="chart-container" style="height: 320px;">
                <canvas id="trendChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Data Table Section -->
    <div class="table-section">
        <div class="table-header">
            <div class="table-title"><i class="fas fa-table"></i> Detailed Results (<?= count($report_data) ?> records)</div>
            <div class="no-print">
                <span style="color:var(--gray);font-size:0.9rem;">Showing filtered data</span>
            </div>
        </div>
        <div class="table-wrap">
            <table id="reportTable">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Username</th>
                        <th>Club</th>
                        <th>Standard</th>
                        <th>Talent</th>
                        <th>Score</th>
                        <th>Grade</th>
                        <th>Status</th>
                        <th>Submitted</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($report_data): ?>
                        <?php foreach ($report_data as $row): 
                            $gradeClass = match(strtolower($row['grade'][0] ?? '')) {
                                'a' => 'grade-a', 'b' => 'grade-b', 'c' => 'grade-c', default => 'grade-d'
                            };
                        ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($row['student_name']) ?></strong></td>
                            <td style="font-family:monospace;color:#2563eb"><?= htmlspecialchars($row['username']) ?></td>
                            <td><?= htmlspecialchars($row['club']) ?></td>
                            <td><?= htmlspecialchars($row['standard']) ?></td>
                            <td><?= htmlspecialchars($row['talent_name']) ?></td>
                            <td><strong><?= $row['total_score'] ?>%</strong></td>
                            <td><span class="grade-badge <?= $gradeClass ?>"><?= $row['grade'] ?></span></td>
                            <td><span class="status-badge status-<?= strtolower(str_replace(' ', '-', $row['status'])) ?>"><?= $row['status'] ?></span></td>
                            <td><?= date('M d, Y', strtotime($row['uploaded_at'])) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="9" class="empty-state"><i class="fas fa-inbox fa-2x"></i><br><br><strong>No results match your filters</strong><br>Try adjusting date range or criteria.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
// 📊 Chart.js Configuration

// Grade Distribution Pie Chart
<?php if (!empty($grade_dist)): ?>
new Chart(document.getElementById('gradeChart'), {
    type: 'doughnut',
    data: {
        labels: <?= json_encode(array_keys($grade_dist)) ?>,
        datasets: [{
            data: <?= json_encode(array_values($grade_dist)) ?>,
            backgroundColor: ['#10b981', '#3b82f6', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#6366f1', '#14b8a6'],
            borderWidth: 2,
            borderColor: '#fff'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom', labels: { padding: 15, usePointStyle: true } } }
    }
});
<?php endif; ?>

// Club Performance Bar Chart
<?php if (!empty($club_perf)): ?>
new Chart(document.getElementById('clubChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_column($club_perf, 'club')) ?>,
        datasets: [{
            label: 'Average Score',
            data: <?= json_encode(array_column($club_perf, 'avg_score')) ?>,
            backgroundColor: 'rgba(59, 130, 246, 0.7)',
            borderColor: '#3b82f6',
            borderWidth: 2,
            borderRadius: 6
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: { beginAtZero: true, max: 100, title: { display: true, text: 'Score (%)' } },
            x: { ticks: { maxRotation: 45, minRotation: 45 } }
        }
    }
});
<?php endif; ?>

// Monthly Trend Line Chart
<?php if (!empty($monthly)): ?>
new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: {
        labels: <?= json_encode(array_column($monthly, 'month')) ?>,
        datasets: [{
            label: 'Promotions',
            data: <?= json_encode(array_column($monthly, 'cnt')) ?>,
            borderColor: '#10b981',
            backgroundColor: 'rgba(16, 185, 129, 0.1)',
            borderWidth: 3,
            fill: true,
            tension: 0.4,
            pointBackgroundColor: '#10b981',
            pointRadius: 4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: { beginAtZero: true, ticks: { stepSize: 5 }, title: { display: true, text: 'Count' } },
            x: { title: { display: true, text: 'Month' } }
        }
    }
});
<?php endif; ?>

// 📤 Export Functions
function exportCSV() {
    const table = document.getElementById('reportTable');
    let rows = Array.from(table.querySelectorAll('tr'));
    if (rows.length <= 1) { alert('No data to export'); return; }
    
    let csv = [];
    rows.forEach(row => {
        let cells = [];
        row.querySelectorAll('th, td').forEach(cell => {
            let text = cell.textContent.trim().replace(/"/g, '""');
            cells.push(`"${text}"`);
        });
        csv.push(cells.join(','));
    });
    
    const blob = new Blob(['\ufeff' + csv.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `district_report_<?= date('Y-m-d') ?>.csv`;
    link.click();
}

function exportPDF() {
    // Simple print-based PDF export (browser-native)
    window.print();
    // For advanced PDF: integrate jsPDF + html2canvas
}

// 🔍 Auto-submit filters on date change (optional UX enhancement)
document.querySelectorAll('.filters-grid input[type="date"], .filters-grid select').forEach(el => {
    el.addEventListener('change', function() {
        // Optional: auto-submit on change
        // this.closest('form').submit();
    });
});
</script>

</body> 
</html>