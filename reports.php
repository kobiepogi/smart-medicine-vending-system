<?php
require_once 'config.php';
requireLogin();

$filter = $_GET['filter'] ?? 'month';
switch ($filter) {
    case 'today': $start_date = date('Y-m-d'); $end_date = date('Y-m-d'); $label = 'Today'; break;
    case 'week':  $start_date = date('Y-m-d', strtotime('monday this week')); $end_date = date('Y-m-d'); $label = 'This Week'; break;
    case 'all':   $start_date = '2020-01-01'; $end_date = date('Y-m-d'); $label = 'All Time'; break;
    default:      $start_date = date('Y-m-01'); $end_date = date('Y-m-d'); $label = 'This Month';
}

// Global low stock threshold
$t = mysqli_fetch_assoc(mysqli_query($conn, "SELECT setting_value FROM settings WHERE setting_name = 'low_stock_threshold'"));
$threshold = (int)($t['setting_value'] ?? 10);

// Daily trend
$daily_data = [];
$r = mysqli_query($conn, "SELECT DATE(transaction_date) as date, COUNT(*) as count, SUM(quantity_dispensed) as qty FROM transactions WHERE DATE(transaction_date) BETWEEN '$start_date' AND '$end_date' GROUP BY DATE(transaction_date) ORDER BY date ASC");
while ($row = mysqli_fetch_assoc($r)) $daily_data[] = $row;

// Summary
$r = mysqli_query($conn, "SELECT COUNT(*) as txn, SUM(quantity_dispensed) as qty, COUNT(DISTINCT user_id) as users, COUNT(DISTINCT medicine_id) as meds FROM transactions WHERE DATE(transaction_date) BETWEEN '$start_date' AND '$end_date'");
$summary = mysqli_fetch_assoc($r);
$total_txn   = (int)$summary['txn'];
$total_qty   = (int)$summary['qty'];
$unique_users = (int)$summary['users'];
$unique_meds  = (int)$summary['meds'];
$avg_per_txn  = $total_txn > 0 ? round($total_qty / $total_txn, 1) : 0;

// Top medicines
$top_medicines = [];
$r = mysqli_query($conn, "SELECT m.name, m.dosage, m.slot_number, SUM(t.quantity_dispensed) as total, COUNT(t.id) as txn_count, COUNT(DISTINCT t.user_id) as unique_users FROM transactions t JOIN medicines m ON t.medicine_id = m.id WHERE DATE(t.transaction_date) BETWEEN '$start_date' AND '$end_date' GROUP BY m.id ORDER BY total DESC LIMIT 10");
while ($row = mysqli_fetch_assoc($r)) $top_medicines[] = $row;

// Top users
$top_users = [];
$r = mysqli_query($conn, "SELECT u.name, u.unique_id, COUNT(t.id) as txn_count, SUM(t.quantity_dispensed) as total_qty FROM transactions t JOIN users u ON t.user_id = u.id WHERE DATE(t.transaction_date) BETWEEN '$start_date' AND '$end_date' GROUP BY u.id ORDER BY txn_count DESC LIMIT 10");
while ($row = mysqli_fetch_assoc($r)) $top_users[] = $row;

// Inventory
$inventory = [];
$r = mysqli_query($conn, "SELECT * FROM medicines ORDER BY slot_number ASC");
while ($row = mysqli_fetch_assoc($r)) $inventory[] = $row;

// Medicine distribution for doughnut (top 6)
$med_dist = array_slice($top_medicines, 0, 6);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Reports & Analytics - Medicine Dispenser</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
            min-height: 100vh;
            padding: 24px;
        }
        .container { max-width: 1400px; margin: 0 auto; }

        /* Header */
        .page-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 24px; flex-wrap: wrap; gap: 12px;
        }
        .page-header h1 { color: #1a5a38; font-size: 28px; font-weight: 700; }
        .back-btn {
            background: white; color: #2d7a4f; padding: 10px 22px; border-radius: 8px;
            text-decoration: none; font-weight: 600; box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            transition: all 0.25s; display: inline-flex; align-items: center; gap: 6px;
        }
        .back-btn:hover { background: #2d7a4f; color: white; transform: translateY(-2px); }

        /* Filter bar */
        .filter-bar {
            background: white; border-radius: 12px; padding: 18px 22px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.07); margin-bottom: 20px;
            display: flex; justify-content: space-between; align-items: center;
            flex-wrap: wrap; gap: 14px;
        }
        .filter-pills { display: flex; gap: 8px; flex-wrap: wrap; }
        .pill {
            padding: 8px 18px; border-radius: 20px; font-size: 13px; font-weight: 600;
            cursor: pointer; border: 1.5px solid #ddd; background: white; color: #666;
            transition: all 0.2s; text-decoration: none;
        }
        .pill:hover, .pill.active { background: #2d7a4f; color: white; border-color: #2d7a4f; }
        .export-btn {
            padding: 9px 20px; background: #dc3545; color: white; border-radius: 8px;
            text-decoration: none; font-size: 13px; font-weight: 600;
            display: inline-flex; align-items: center; gap: 6px; transition: all 0.25s;
        }
        .export-btn:hover { background: #c82333; transform: translateY(-1px); }

        /* KPI row */
        .kpi-row {
            display: grid; grid-template-columns: repeat(5, 1fr); gap: 14px; margin-bottom: 20px;
        }
        .kpi {
            background: white; border-radius: 12px; padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.07); text-align: center;
            border-top: 3px solid #2d7a4f; transition: transform 0.2s;
        }
        .kpi:hover { transform: translateY(-3px); }
        .kpi .val { font-size: 32px; font-weight: 700; color: #1a5a38; line-height: 1.1; }
        .kpi .lbl { font-size: 11px; color: #999; text-transform: uppercase; letter-spacing: 0.5px; margin-top: 6px; }
        .kpi:nth-child(2) { border-top-color: #17a2b8; }
        .kpi:nth-child(2) .val { color: #117a8b; }
        .kpi:nth-child(3) { border-top-color: #fd7e14; }
        .kpi:nth-child(3) .val { color: #d46b0a; }
        .kpi:nth-child(4) { border-top-color: #6f42c1; }
        .kpi:nth-child(4) .val { color: #5a32a3; }
        .kpi:nth-child(5) { border-top-color: #dc3545; }
        .kpi:nth-child(5) .val { color: #c82333; }

        /* Cards */
        .card {
            background: white; border-radius: 12px; padding: 22px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.07); margin-bottom: 20px;
        }
        .card-title {
            color: #1a5a38; font-size: 15px; font-weight: 700; margin-bottom: 18px;
            padding-bottom: 12px; border-bottom: 2px solid #e8f5e9;
            display: flex; align-items: center; gap: 8px;
        }
        .period-note { font-size: 12px; color: #aaa; font-weight: 400; margin-left: auto; }

        /* Chart grid */
        .chart-row { display: grid; grid-template-columns: 2fr 1fr; gap: 20px; margin-bottom: 20px; }
        .chart-wrap { position: relative; height: 280px; }

        /* Two-col layout */
        .two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; }

        /* Tables */
        table { width: 100%; border-collapse: collapse; }
        thead th {
            padding: 10px 12px; text-align: left; font-size: 11px; font-weight: 700;
            color: #1a5a38; text-transform: uppercase; letter-spacing: 0.5px;
            background: #f8fdf9; border-bottom: 2px solid #e8f5e9;
        }
        tbody td { padding: 11px 12px; border-bottom: 1px solid #f3f3f3; font-size: 13px; color: #444; }
        tbody tr:last-child td { border-bottom: none; }
        tbody tr:hover { background: #f8fdf9; }

        /* Rank */
        .rank {
            width: 24px; height: 24px; border-radius: 50%; display: inline-flex;
            align-items: center; justify-content: center; font-size: 11px; font-weight: 700;
            background: #e8f5e9; color: #2d7a4f;
        }
        .rank.gold   { background: #fff3cd; color: #856404; }
        .rank.silver { background: #e9ecef; color: #495057; }
        .rank.bronze { background: #fde8d8; color: #945e2a; }

        /* Progress bar */
        .prog-wrap { display: flex; align-items: center; gap: 10px; }
        .prog-bar { flex: 1; height: 6px; background: #f0f0f0; border-radius: 3px; overflow: hidden; }
        .prog-fill { height: 100%; background: linear-gradient(90deg, #2d7a4f, #48bb78); border-radius: 3px; }

        /* Inventory */
        .inv-badge {
            padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 700; display: inline-block;
        }
        .inv-badge.ok        { background: #d4edda; color: #155724; }
        .inv-badge.low       { background: #fff3cd; color: #856404; }
        .inv-badge.empty     { background: #f8d7da; color: #721c24; }
        .inv-badge.maint     { background: #d1ecf1; color: #0c5460; }
        .stock-bar { height: 5px; border-radius: 3px; background: #f0f0f0; margin-top: 4px; }
        .stock-fill { height: 100%; border-radius: 3px; transition: width 0.3s; }

        /* No data */
        .no-data { text-align: center; padding: 40px; color: #ccc; font-size: 14px; }

        @media (max-width: 1100px) {
            .kpi-row { grid-template-columns: repeat(3, 1fr); }
            .chart-row { grid-template-columns: 1fr; }
            .two-col { grid-template-columns: 1fr; }
        }
        @media (max-width: 700px) {
            .kpi-row { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 500px) {
            .kpi-row { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="container">

    <!-- Header -->
    <div class="page-header">
        <h1>📊 Reports & Analytics</h1>
        <a href="dashboard.php" class="back-btn">← Dashboard</a>
    </div>

    <!-- Filter Bar -->
    <div class="filter-bar">
        <div class="filter-pills">
            <a href="?filter=today" class="pill <?php echo $filter=='today'?'active':''; ?>">Today</a>
            <a href="?filter=week"  class="pill <?php echo $filter=='week' ?'active':''; ?>">This Week</a>
            <a href="?filter=month" class="pill <?php echo $filter=='month'?'active':''; ?>">This Month</a>
            <a href="?filter=all"   class="pill <?php echo $filter=='all'  ?'active':''; ?>">All Time</a>
        </div>
        <a href="generate_pdf.php?filter=<?php echo $filter; ?>" class="export-btn" target="_blank">📄 Export PDF</a>
    </div>

    <!-- KPIs -->
    <div class="kpi-row">
        <div class="kpi">
            <div class="val"><?php echo $total_txn; ?></div>
            <div class="lbl">Transactions</div>
        </div>
        <div class="kpi">
            <div class="val"><?php echo $total_qty; ?></div>
            <div class="lbl">Units Dispensed</div>
        </div>
        <div class="kpi">
            <div class="val"><?php echo $unique_users; ?></div>
            <div class="lbl">Active Users</div>
        </div>
        <div class="kpi">
            <div class="val"><?php echo $unique_meds; ?></div>
            <div class="lbl">Medicines Used</div>
        </div>
        <div class="kpi">
            <div class="val"><?php echo $avg_per_txn; ?></div>
            <div class="lbl">Avg / Transaction</div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="chart-row">
        <div class="card">
            <div class="card-title">
                📈 Daily Transaction Trend
                <span class="period-note"><?php echo date('M d', strtotime($start_date)); ?> – <?php echo date('M d, Y', strtotime($end_date)); ?></span>
            </div>
            <div class="chart-wrap">
                <canvas id="trendChart"></canvas>
            </div>
        </div>
        <div class="card">
            <div class="card-title">🥧 Medicine Distribution</div>
            <div class="chart-wrap">
                <canvas id="doughnutChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Top Medicines + Top Users -->
    <div class="two-col">
        <!-- Top Medicines -->
        <div class="card">
            <div class="card-title">💊 Top Medicines Dispensed</div>
            <?php if (count($top_medicines) > 0):
                $max_total = $top_medicines[0]['total'];
                $rank_i = 1;
                foreach ($top_medicines as $med):
                    $pct = $max_total > 0 ? round(($med['total'] / $max_total) * 100) : 0;
                    $rank_class = $rank_i == 1 ? 'gold' : ($rank_i == 2 ? 'silver' : ($rank_i == 3 ? 'bronze' : ''));
            ?>
            <div style="padding: 10px 0; border-bottom: 1px solid #f3f3f3;">
                <div style="display:flex; align-items:center; gap:10px; margin-bottom:6px;">
                    <span class="rank <?php echo $rank_class; ?>"><?php echo $rank_i; ?></span>
                    <div style="flex:1;">
                        <div style="font-size:13px;font-weight:600;color:#222;"><?php echo htmlspecialchars($med['name']); ?></div>
                        <div style="font-size:11px;color:#aaa;"><?php echo htmlspecialchars($med['dosage']); ?> · <?php echo $med['txn_count']; ?> transactions · <?php echo $med['unique_users']; ?> users</div>
                    </div>
                    <strong style="color:#1a5a38;"><?php echo $med['total']; ?></strong>
                </div>
                <div class="prog-bar"><div class="prog-fill" style="width:<?php echo $pct; ?>%"></div></div>
            </div>
            <?php $rank_i++; endforeach; ?>
            <?php else: ?><div class="no-data">No data for this period</div><?php endif; ?>
        </div>

        <!-- Top Users -->
        <div class="card">
            <div class="card-title">👥 Most Active Users</div>
            <?php if (count($top_users) > 0):
                $max_u = $top_users[0]['txn_count'];
                $rank_i = 1;
                foreach ($top_users as $user):
                    $pct = $max_u > 0 ? round(($user['txn_count'] / $max_u) * 100) : 0;
                    $rank_class = $rank_i == 1 ? 'gold' : ($rank_i == 2 ? 'silver' : ($rank_i == 3 ? 'bronze' : ''));
            ?>
            <div style="padding: 10px 0; border-bottom: 1px solid #f3f3f3;">
                <div style="display:flex; align-items:center; gap:10px; margin-bottom:6px;">
                    <span class="rank <?php echo $rank_class; ?>"><?php echo $rank_i; ?></span>
                    <div style="flex:1;">
                        <div style="font-size:13px;font-weight:600;color:#222;"><?php echo htmlspecialchars($user['name']); ?></div>
                        <div style="font-size:11px;color:#aaa;"><?php echo $user['unique_id']; ?> · <?php echo $user['total_qty']; ?> units</div>
                    </div>
                    <strong style="color:#1a5a38;"><?php echo $user['txn_count']; ?> txn</strong>
                </div>
                <div class="prog-bar"><div class="prog-fill" style="width:<?php echo $pct; ?>%;background:linear-gradient(90deg,#17a2b8,#5bc0de);"></div></div>
            </div>
            <?php $rank_i++; endforeach; ?>
            <?php else: ?><div class="no-data">No data for this period</div><?php endif; ?>
        </div>
    </div>

    <!-- Inventory Status -->
    <div class="card">
        <div class="card-title">📦 Current Inventory Status</div>
        <table>
            <thead>
                <tr>
                    <th>Slot</th>
                    <th>Medicine</th>
                    <th>Dosage</th>
                    <th>Stock Level</th>
                    <th>Qty / Min</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($inventory as $item):
                $pct = $threshold > 0 ? min(100, round(($item['quantity'] / ($threshold * 5)) * 100)) : 100;
                $bar_color = $item['quantity'] == 0 ? '#dc3545' : ($item['quantity'] <= $threshold ? '#ffc107' : '#28a745');
                if ($item['status'] == 'Available' && $item['quantity'] == 0) $badge = ['empty', 'Empty'];
                elseif ($item['status'] == 'Available' && $item['quantity'] <= $threshold) $badge = ['low', '⚠ Low Stock'];
                elseif ($item['status'] == 'Maintenance') $badge = ['maint', 'Maintenance'];
                else $badge = ['ok', '✓ OK'];
            ?>
            <tr>
                <td><strong>Slot <?php echo $item['slot_number']; ?></strong></td>
                <td><?php echo htmlspecialchars($item['name']); ?></td>
                <td style="color:#888;"><?php echo htmlspecialchars($item['dosage']); ?></td>
                <td style="min-width:120px;">
                    <div class="stock-bar">
                        <div class="stock-fill" style="width:<?php echo $pct; ?>%;background:<?php echo $bar_color; ?>;"></div>
                    </div>
                </td>
                <td style="font-weight:600;color:<?php echo $item['quantity'] <= $threshold ? '#dc3545' : '#1a5a38'; ?>">
                    <?php echo $item['quantity']; ?> / <?php echo $threshold; ?>
                </td>
                <td><span class="inv-badge <?php echo $badge[0]; ?>"><?php echo $badge[1]; ?></span></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

</div>

<script>
// Trend Chart
const trendCtx = document.getElementById('trendChart').getContext('2d');
new Chart(trendCtx, {
    type: 'bar',
    data: {
        labels: <?php echo json_encode(array_map(function($d){ return date('M d', strtotime($d['date'])); }, $daily_data)); ?>,
        datasets: [{
            label: 'Transactions',
            data: <?php echo json_encode(array_column($daily_data, 'count')); ?>,
            backgroundColor: 'rgba(45,122,79,0.15)',
            borderColor: '#2d7a4f',
            borderWidth: 2,
            borderRadius: 6,
        },{
            label: 'Units',
            data: <?php echo json_encode(array_column($daily_data, 'qty')); ?>,
            backgroundColor: 'rgba(23,162,184,0.12)',
            borderColor: '#17a2b8',
            borderWidth: 2,
            borderRadius: 6,
            type: 'line',
            tension: 0.3,
            yAxisID: 'y2',
            fill: true,
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'top', labels: { font: { size: 11 } } } },
        scales: {
            y:  { beginAtZero: true, ticks: { stepSize: 1, font: { size: 11 } } },
            y2: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false }, ticks: { font: { size: 11 } } }
        }
    }
});

// Doughnut
const dCtx = document.getElementById('doughnutChart').getContext('2d');
const dColors = ['#2d7a4f','#17a2b8','#fd7e14','#6f42c1','#dc3545','#ffc107'];
new Chart(dCtx, {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode(array_map(function($m){ return $m['name']; }, $med_dist)); ?>,
        datasets: [{
            data: <?php echo json_encode(array_map(function($m){ return $m['total']; }, $med_dist)); ?>,
            backgroundColor: dColors,
            borderWidth: 2,
            borderColor: '#fff'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'bottom', labels: { font: { size: 10 }, boxWidth: 12, padding: 8 } }
        },
        cutout: '65%'
    }
});
</script>
</body>
</html>