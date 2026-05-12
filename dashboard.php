<?php
require_once 'config.php';
requireLogin();

$total_users        = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM users WHERE status='Active'"))['count'];
$total_medicines    = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM medicines WHERE status='Available'"))['count'];
$today_transactions = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM transactions WHERE DATE(transaction_date) = CURDATE()"))['count'];
$month_transactions = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM transactions WHERE MONTH(transaction_date) = MONTH(CURDATE()) AND YEAR(transaction_date) = YEAR(CURDATE())"))['count'];
$unread_alerts      = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as count FROM alerts WHERE status = 'Unread'"))['count'];

$maintenance_query = mysqli_query($conn, "SELECT setting_value FROM settings WHERE setting_name='maintenance_mode'");
$maintenance_mode  = $maintenance_query ? mysqli_fetch_assoc($maintenance_query)['setting_value'] : '0';
?>
<!DOCTYPE html>
<html>
<head>
    <title>Dashboard - Medicine Dispenser</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; min-height: 100vh; background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%); }
        <?php if ($maintenance_mode == '1'): ?>
        .maintenance-banner { background: linear-gradient(135deg, #ff9800, #f57c00); color: white; padding: 12px; text-align: center; font-weight: 600; font-size: 14px; }
        <?php endif; ?>
        .top-bar { padding: 18px 30px 0; max-width: 1400px; margin: 0 auto; }
        .top-row { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 14px; }
        .site-title { color: #1a5a38; }
        .site-title h1 { font-size: 20px; font-weight: 700; }
        .site-title p  { font-size: 12px; color: #555; margin-top: 2px; }
        .time-box { background: rgba(255,255,255,0.95); border: 1px solid rgba(255,255,255,0.6); border-radius: 12px; padding: 8px 22px; text-align: center; box-shadow: 0 2px 10px rgba(0,0,0,0.08); min-width: 170px; }
        .time-box .date { color: #888; font-size: 10px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
        .time-box .time { color: #1a5a38; font-size: 26px; font-weight: 700; letter-spacing: 2px; line-height: 1.2; }
        .stats-row { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 20px; }
        .stat-card { background: rgba(255,255,255,0.9); border-radius: 12px; padding: 14px 16px; box-shadow: 0 2px 10px rgba(0,0,0,0.07); display: flex; align-items: center; gap: 12px; transition: transform 0.2s, box-shadow 0.2s; }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.12); }
        .stat-card .icon { font-size: 26px; flex-shrink: 0; }
        .stat-card .num  { font-size: 24px; font-weight: 700; color: #2d7a4f; line-height: 1; }
        .stat-card .lbl  { font-size: 10px; color: #999; text-transform: uppercase; letter-spacing: 0.5px; margin-top: 2px; }
        .container { max-width: 1400px; margin: 0 auto; padding: 0 30px 30px; }
        .section-title { font-size: 11px; font-weight: 700; color: #555; margin-bottom: 12px; text-transform: uppercase; letter-spacing: 1px; }
        .menu-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; }
        .menu-card { background: white; border-radius: 14px; padding: 22px 20px; text-decoration: none; color: inherit; transition: all 0.25s; box-shadow: 0 2px 10px rgba(0,0,0,0.07); position: relative; overflow: hidden; }
        .menu-card::before { content: ''; position: absolute; top: 0; left: 0; width: 4px; height: 100%; background: linear-gradient(180deg, #2d7a4f, #1a5a38); transform: scaleY(0); transform-origin: top; transition: transform 0.25s; }
        .menu-card:hover { transform: translateY(-4px); box-shadow: 0 8px 25px rgba(0,0,0,0.12); }
        .menu-card:hover::before { transform: scaleY(1); }
        .card-icon { width: 48px; height: 48px; background: linear-gradient(135deg, #e8f5e9, #c8e6c9); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 26px; margin-bottom: 12px; transition: transform 0.25s; }
        .menu-card:hover .card-icon { transform: scale(1.08); }
        .card-title { font-size: 15px; font-weight: 700; color: #1a5a38; margin-bottom: 5px; display: flex; align-items: center; gap: 8px; }
        .card-description { font-size: 12px; color: #777; line-height: 1.4; }
        .logout-card { background: linear-gradient(135deg, rgba(220,53,69,0.95), rgba(200,35,51,0.95)); }
        .logout-card .card-icon { background: rgba(255,255,255,0.2); }
        .logout-card .card-title, .logout-card .card-description { color: white; }
        .logout-card::before { background: white; }
        .logout-card:hover { background: linear-gradient(135deg, #dc3545, #c82333); }

        /* Alert badge */
        .alert-badge {
            background: #dc3545;
            color: white;
            font-size: 11px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 12px;
            line-height: 1.4;
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50%       { opacity: 0.6; }
        }

        @media (max-width: 1100px) { .menu-grid { grid-template-columns: repeat(3, 1fr); } .stats-row { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 700px)  { .menu-grid { grid-template-columns: repeat(2, 1fr); } .top-row { flex-wrap: wrap; } }
        @media (max-width: 480px)  { .menu-grid { grid-template-columns: 1fr; } .stats-row { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <?php if ($maintenance_mode == '1'): ?>
        <div class="maintenance-banner">🔧 MAINTENANCE MODE ACTIVE — Kiosk is currently in refill mode</div>
    <?php endif; ?>

    <div class="top-bar">
        <div class="top-row">
            <div class="site-title">
                <h1>💊 Medicine Dispenser System</h1>
                <p>Barangay Pasong Camachile 1, General Trias, Cavite</p>
            </div>
            <div class="time-box">
                <div class="date" id="dateDisplay"></div>
                <div class="time" id="timeDisplay"></div>
            </div>
        </div>
        <div class="stats-row">
            <div class="stat-card"><span class="icon">👥</span><div><div class="num"><?php echo $total_users; ?></div><div class="lbl">Active Users</div></div></div>
            <div class="stat-card"><span class="icon">💊</span><div><div class="num"><?php echo $total_medicines; ?></div><div class="lbl">Medicines</div></div></div>
            <div class="stat-card"><span class="icon">📋</span><div><div class="num"><?php echo $today_transactions; ?></div><div class="lbl">Today</div></div></div>
            <div class="stat-card"><span class="icon">📈</span><div><div class="num"><?php echo $month_transactions; ?></div><div class="lbl">This Month</div></div></div>
        </div>
    </div>

    <div class="container">
        <div class="section-title">System Management</div>
        <div class="menu-grid">
            <a href="transactions.php" class="menu-card">
                <div class="card-icon">📋</div>
                <div class="card-title">Transactions</div>
                <div class="card-description">View all dispenser activity and user transaction history</div>
            </a>
            <a href="reports.php" class="menu-card">
                <div class="card-icon">📈</div>
                <div class="card-title">Reports & Analytics</div>
                <div class="card-description">Generate detailed reports with graphs and insights</div>
            </a>
            <a href="users.php" class="menu-card">
                <div class="card-icon">👥</div>
                <div class="card-title">User Management</div>
                <div class="card-description">Add, edit, and manage user accounts with QR codes</div>
            </a>
            <a href="medicines.php" class="menu-card">
                <div class="card-icon">💊</div>
                <div class="card-title">Medicine Inventory</div>
                <div class="card-description">Track stock levels and manage medicine information</div>
            </a>
            <a href="alerts.php" class="menu-card">
                <div class="card-icon">🔔</div>
                <div class="card-title">
                    Stock Alerts
                    <?php if ($unread_alerts > 0): ?>
                        <span class="alert-badge"><?php echo $unread_alerts; ?></span>
                    <?php endif; ?>
                </div>
                <div class="card-description">Monitor low stock warnings and notifications</div>
            </a>
            <a href="announcements.php" class="menu-card">
                <div class="card-icon">📢</div>
                <div class="card-title">Announcements</div>
                <div class="card-description">Upload and manage kiosk display images</div>
            </a>
            <a href="settings.php" class="menu-card">
                <div class="card-icon">⚙️</div>
                <div class="card-title">System Settings</div>
                <div class="card-description">Configure limits, maintenance mode, and parameters</div>
            </a>
            <a href="logout.php" class="menu-card logout-card">
                <div class="card-icon">🚪</div>
                <div class="card-title">Logout</div>
                <div class="card-description">Sign out from the admin dashboard</div>
            </a>
        </div>
    </div>

    <script>
        function updateTime() {
            const now = new Date();
            document.getElementById('dateDisplay').textContent = now.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' });
            const h = String(now.getHours()).padStart(2,'0');
            const m = String(now.getMinutes()).padStart(2,'0');
            const s = String(now.getSeconds()).padStart(2,'0');
            document.getElementById('timeDisplay').textContent = `${h}:${m}:${s}`;
        }
        updateTime();
        setInterval(updateTime, 1000);
    </script>
</body>
</html>