<?php
require_once 'config.php';
requireLogin();

$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-7 days'));
$date_to   = isset($_GET['date_to'])   ? $_GET['date_to']   : date('Y-m-d');
$user_filter = isset($_GET['user']) ? intval($_GET['user']) : 0;
$search = isset($_GET['search']) ? mysqli_real_escape_string($conn, $_GET['search']) : '';

$where = "DATE(t.transaction_date) BETWEEN '$date_from' AND '$date_to'";
if ($user_filter > 0) $where .= " AND t.user_id = $user_filter";
if ($search) $where .= " AND (u.name LIKE '%$search%' OR u.unique_id LIKE '%$search%' OR m.name LIKE '%$search%')";

$transactions = mysqli_query($conn, "
    SELECT t.*, u.name as user_name, u.unique_id, m.name as medicine_name, m.slot_number, m.dosage
    FROM transactions t
    JOIN users u ON t.user_id = u.id
    JOIN medicines m ON t.medicine_id = m.id
    WHERE $where
    ORDER BY t.transaction_date DESC
");

$total_count = mysqli_num_rows($transactions);
$total_dispensed_q = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT COALESCE(SUM(t.quantity_dispensed),0) as total
    FROM transactions t JOIN users u ON t.user_id=u.id JOIN medicines m ON t.medicine_id=m.id
    WHERE $where
"));
$total_dispensed = $total_dispensed_q['total'];

$users_list = mysqli_query($conn, "SELECT id, name, unique_id FROM users ORDER BY name");
?>
<!DOCTYPE html>
<html>
<head>
    <title>Transactions - Medicine Dispenser</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
            min-height: 100vh;
            padding: 24px;
        }
        .container { max-width: 1400px; margin: 0 auto; }

        .page-header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 28px; flex-wrap: wrap; gap: 12px;
        }
        .page-header h1 { color: #1a5a38; font-size: 28px; font-weight: 700; }
        .back-btn {
            background: white; color: #2d7a4f; padding: 10px 22px; border-radius: 8px;
            text-decoration: none; font-weight: 600; box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            transition: all 0.25s; display: inline-flex; align-items: center; gap: 6px;
        }
        .back-btn:hover { background: #2d7a4f; color: white; transform: translateY(-2px); }

        /* Summary row */
        .summary-row {
            display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-bottom: 20px;
        }
        .summary-card {
            background: white; border-radius: 12px; padding: 20px 24px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.07); display: flex; align-items: center; gap: 16px;
        }
        .summary-icon {
            width: 52px; height: 52px; border-radius: 12px; display: flex; align-items: center;
            justify-content: center; font-size: 24px; flex-shrink: 0;
        }
        .summary-icon.green  { background: #e8f5e9; }
        .summary-icon.blue   { background: #e3f2fd; }
        .summary-icon.orange { background: #fff3e0; }
        .summary-card .val { font-size: 30px; font-weight: 700; color: #1a5a38; line-height: 1; }
        .summary-card .lbl { font-size: 12px; color: #888; text-transform: uppercase; letter-spacing: 0.5px; margin-top: 4px; }

        /* Filter card */
        .card {
            background: white; border-radius: 12px; padding: 24px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.07); margin-bottom: 20px;
        }
        .card-title {
            color: #1a5a38; font-size: 16px; font-weight: 700;
            margin-bottom: 18px; padding-bottom: 12px; border-bottom: 2px solid #e8f5e9;
            display: flex; align-items: center; gap: 8px;
        }
        .filter-grid {
            display: grid; grid-template-columns: 1fr 1fr 1fr 2fr auto; gap: 14px; align-items: end;
        }
        .form-group label {
            display: block; font-size: 11px; font-weight: 700; color: #777;
            text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;
        }
        .form-group input, .form-group select {
            width: 100%; padding: 10px 13px; border: 1.5px solid #e0e0e0; border-radius: 8px;
            font-size: 13px; background: #fafafa; transition: border 0.2s;
            font-family: inherit;
        }
        .form-group input:focus, .form-group select:focus {
            outline: none; border-color: #2d7a4f; background: white;
        }
        .btn-group { display: flex; gap: 8px; }
        .btn {
            padding: 10px 20px; border: none; border-radius: 8px; cursor: pointer;
            font-size: 13px; font-weight: 600; text-decoration: none;
            display: inline-flex; align-items: center; gap: 6px; transition: all 0.25s;
        }
        .btn-primary { background: #2d7a4f; color: white; }
        .btn-primary:hover { background: #246540; transform: translateY(-1px); }
        .btn-ghost { background: #f0f0f0; color: #555; }
        .btn-ghost:hover { background: #e0e0e0; }

        /* Quick date pills */
        .quick-pills { display: flex; gap: 8px; margin-bottom: 16px; flex-wrap: wrap; }
        .pill {
            padding: 6px 14px; border-radius: 20px; font-size: 12px; font-weight: 600;
            cursor: pointer; border: 1.5px solid #ddd; background: white; color: #666;
            transition: all 0.2s; text-decoration: none;
        }
        .pill:hover, .pill.active { background: #2d7a4f; color: white; border-color: #2d7a4f; }

        /* Table */
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        thead th {
            padding: 12px 14px; text-align: left; font-size: 11px; font-weight: 700;
            color: #1a5a38; text-transform: uppercase; letter-spacing: 0.5px;
            background: #f8fdf9; border-bottom: 2px solid #e8f5e9; white-space: nowrap;
        }
        tbody td { padding: 13px 14px; border-bottom: 1px solid #f3f3f3; font-size: 13px; color: #444; }
        tbody tr:last-child td { border-bottom: none; }
        tbody tr:hover { background: #f8fdf9; }
        .user-cell strong { display: block; color: #222; }
        .user-cell small { color: #aaa; font-size: 11px; }
        .slot-badge {
            background: #e8f5e9; color: #2d7a4f; padding: 3px 10px;
            border-radius: 12px; font-size: 11px; font-weight: 700;
        }
        .status-badge {
            padding: 4px 12px; border-radius: 12px; font-size: 11px; font-weight: 700; display: inline-block;
        }
        .status-badge.success { background: #d4edda; color: #155724; }
        .status-badge.failed  { background: #f8d7da; color: #721c24; }
        .qty-pill {
            background: #e8f5e9; color: #1a5a38; font-weight: 700; padding: 4px 12px;
            border-radius: 12px; font-size: 13px;
        }
        .no-data {
            text-align: center; padding: 60px 20px; color: #bbb;
        }
        .no-data .icon { font-size: 52px; margin-bottom: 14px; opacity: 0.4; }
        .no-data p { font-size: 15px; font-weight: 600; }
        .no-data small { color: #ccc; }

        @media (max-width: 900px) {
            .filter-grid { grid-template-columns: 1fr 1fr; }
            .summary-row { grid-template-columns: 1fr; }
        }
        @media (max-width: 600px) {
            .filter-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="page-header">
        <h1>📋 Transaction Logs</h1>
        <a href="dashboard.php" class="back-btn">← Dashboard</a>
    </div>

    <!-- Summary -->
    <div class="summary-row">
        <div class="summary-card">
            <div class="summary-icon green">📋</div>
            <div>
                <div class="val"><?php echo $total_count; ?></div>
                <div class="lbl">Transactions Found</div>
            </div>
        </div>
        <div class="summary-card">
            <div class="summary-icon blue">💊</div>
            <div>
                <div class="val"><?php echo $total_dispensed; ?></div>
                <div class="lbl">Units Dispensed</div>
            </div>
        </div>
        <div class="summary-card">
            <div class="summary-icon orange">📅</div>
            <div>
                <div class="val"><?php echo date('M d', strtotime($date_from)); ?> – <?php echo date('M d', strtotime($date_to)); ?></div>
                <div class="lbl">Date Range</div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card">
        <div class="card-title">🔍 Filter Transactions</div>
        <div class="quick-pills">
            <?php
            $today = date('Y-m-d');
            $week_start = date('Y-m-d', strtotime('monday this week'));
            $month_start = date('Y-m-01');
            $pills = [
                'Today'      => ['s' => $today,       'e' => $today],
                'This Week'  => ['s' => $week_start,  'e' => $today],
                'This Month' => ['s' => $month_start,  'e' => $today],
                'All Time'   => ['s' => '2020-01-01',  'e' => $today],
            ];
            foreach ($pills as $label => $range):
                $active = ($date_from == $range['s'] && $date_to == $range['e']) ? 'active' : '';
            ?>
            <a href="?date_from=<?php echo $range['s']; ?>&date_to=<?php echo $range['e']; ?>&user=<?php echo $user_filter; ?>" class="pill <?php echo $active; ?>"><?php echo $label; ?></a>
            <?php endforeach; ?>
        </div>
        <form method="GET" class="filter-grid">
            <div class="form-group">
                <label>Date From</label>
                <input type="date" name="date_from" value="<?php echo $date_from; ?>">
            </div>
            <div class="form-group">
                <label>Date To</label>
                <input type="date" name="date_to" value="<?php echo $date_to; ?>">
            </div>
            <div class="form-group">
                <label>User</label>
                <select name="user">
                    <option value="0">All Users</option>
                    <?php
                    mysqli_data_seek($users_list, 0);
                    while ($u = mysqli_fetch_assoc($users_list)):
                    ?>
                    <option value="<?php echo $u['id']; ?>" <?php echo $user_filter == $u['id'] ? 'selected' : ''; ?>>
                        <?php echo $u['name']; ?> (<?php echo $u['unique_id']; ?>)
                    </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Search</label>
                <input type="text" name="search" placeholder="Name, ID, or medicine…" value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
            </div>
            <div class="form-group">
                <div class="btn-group">
                    <button type="submit" class="btn btn-primary">Apply</button>
                    <a href="transactions.php" class="btn btn-ghost">Reset</a>
                </div>
            </div>
        </form>
    </div>

    <!-- Table -->
    <div class="card">
        <div class="card-title">📄 Results <span style="font-weight:400;color:#999;font-size:13px;">(<?php echo $total_count; ?> records)</span></div>
        <?php if ($total_count > 0): ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date & Time</th>
                        <th>User</th>
                        <th>Slot</th>
                        <th>Medicine</th>
                        <th>Dosage</th>
                        <th>Qty</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                mysqli_data_seek($transactions, 0);
                while ($row = mysqli_fetch_assoc($transactions)):
                ?>
                    <tr>
                        <td style="color:#bbb;font-size:12px;">#<?php echo $row['id']; ?></td>
                        <td><?php echo date('M d, Y', strtotime($row['transaction_date'])); ?><br>
                            <small style="color:#aaa;"><?php echo date('h:i A', strtotime($row['transaction_date'])); ?></small>
                        </td>
                        <td class="user-cell">
                            <strong><?php echo htmlspecialchars($row['user_name']); ?></strong>
                            <small><?php echo $row['unique_id']; ?></small>
                        </td>
                        <td><span class="slot-badge">Slot <?php echo $row['slot_number']; ?></span></td>
                        <td><?php echo htmlspecialchars($row['medicine_name']); ?></td>
                        <td style="color:#888;"><?php echo htmlspecialchars($row['dosage']); ?></td>
                        <td><span class="qty-pill"><?php echo $row['quantity_dispensed']; ?></span></td>
                        <td><span class="status-badge <?php echo strtolower($row['status']); ?>"><?php echo $row['status']; ?></span></td>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="no-data">
            <div class="icon">📋</div>
            <p>No transactions found</p>
            <small>Try adjusting your filters</small>
        </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>