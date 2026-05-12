<?php
require_once 'config.php';
requireLogin();

$message = '';

// Change admin username
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_username'])) {
    $new_username = mysqli_real_escape_string($conn, trim($_POST['new_username'] ?? ''));
    $pass_confirm = $_POST['password_confirm'] ?? '';

    $admin = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM admins WHERE id = {$_SESSION['admin_id']}"));

    if (empty($new_username)) {
        $message = '<div class="alert-error">✗ Username cannot be empty.</div>';
    } elseif (!password_verify($pass_confirm, $admin['password'])) {
        $message = '<div class="alert-error">✗ Password is incorrect.</div>';
    } elseif ($new_username === $admin['username']) {
        $message = '<div class="alert-error">✗ That is already your current username.</div>';
    } else {
        $existing = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM admins WHERE username = '$new_username'"));
        if ($existing) {
            $message = '<div class="alert-error">✗ Username already taken.</div>';
        } else {
            mysqli_query($conn, "UPDATE admins SET username = '$new_username' WHERE id = {$_SESSION['admin_id']}");
            $_SESSION['admin_username'] = $new_username;
            $message = '<div class="alert-success">✓ Username changed to <strong>' . htmlspecialchars($new_username) . '</strong>!</div>';
        }
    }
}

// Change admin password
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $current  = $_POST['current_password'] ?? '';
    $new_pass = $_POST['new_password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    $admin = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM admins WHERE id = {$_SESSION['admin_id']}"));

    if (!password_verify($current, $admin['password'])) {
        $message = '<div class="alert-error">✗ Current password is incorrect.</div>';
    } elseif (strlen($new_pass) < 6) {
        $message = '<div class="alert-error">✗ New password must be at least 6 characters.</div>';
    } elseif ($new_pass !== $confirm) {
        $message = '<div class="alert-error">✗ New passwords do not match.</div>';
    } else {
        $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
        $hashed = mysqli_real_escape_string($conn, $hashed);
        mysqli_query($conn, "UPDATE admins SET password = '$hashed' WHERE id = {$_SESSION['admin_id']}");
        $message = '<div class="alert-success">✓ Password changed successfully!</div>';
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_settings'])) {
    // Handle maintenance_mode separately (checkbox not sent when unchecked)
    $maint = isset($_POST['maintenance_mode']) ? '1' : '0';
    mysqli_query($conn, "UPDATE settings SET setting_value = '$maint' WHERE setting_name = 'maintenance_mode'");

    foreach ($_POST as $key => $value) {
        if ($key === 'update_settings' || $key === 'maintenance_mode') continue;
        $value = mysqli_real_escape_string($conn, $value);
        mysqli_query($conn, "UPDATE settings SET setting_value = '$value' WHERE setting_name = '$key'");
    }
    $message = '<div class="alert-success">✓ Settings updated successfully!</div>';
}

$settings = mysqli_query($conn, "SELECT * FROM settings ORDER BY id");
$settings_array = [];
while ($row = mysqli_fetch_assoc($settings)) {
    $settings_array[$row['setting_name']] = $row;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>System Settings - Medicine Dispenser</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
            min-height: 100vh; padding: 20px;
        }
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        .back-btn {
            background: white; color: #2d7a4f; padding: 12px 25px; border-radius: 8px;
            text-decoration: none; font-weight: 600; box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: all 0.3s; display: inline-flex; align-items: center; gap: 8px;
        }
        .back-btn:hover { background: #2d7a4f; color: white; transform: translateY(-2px); }
        h1 { color: #1a5a38; font-size: 32px; font-weight: 700; }
        .container { max-width: 1400px; margin: 0 auto; }
        .card {
            background: white; padding: 30px; border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08); margin-bottom: 25px;
        }
        .card h2 {
            color: #1a5a38; font-size: 22px; font-weight: 700;
            margin-bottom: 25px; padding-bottom: 15px; border-bottom: 2px solid #e8f5e9;
        }
        .form-group { margin-bottom: 25px; }
        .form-group label {
            display: block; color: #555; font-weight: 600; font-size: 13px;
            margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;
        }
        .form-group small { display: block; margin-top: 5px; color: #888; font-size: 12px; }
        .form-group input {
            width: 100%; padding: 12px 15px; border: 1px solid #e0e0e0; border-radius: 8px;
            font-size: 14px; transition: all 0.3s; font-family: inherit; background: #fafafa;
        }
        .form-group input:focus { outline: none; border-color: #2d7a4f; background: white; }
        .switch-container { display: flex; align-items: center; gap: 15px; }
        .switch { position: relative; display: inline-block; width: 60px; height: 34px; }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider {
            position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0;
            background-color: #ccc; transition: .4s; border-radius: 34px;
        }
        .slider:before {
            position: absolute; content: ""; height: 26px; width: 26px;
            left: 4px; bottom: 4px; background-color: white; transition: .4s; border-radius: 50%;
        }
        input:checked + .slider { background-color: #ff9800; }
        input:checked + .slider:before { transform: translateX(26px); }
        .maintenance-warning {
            background: #fff3cd; border: 2px solid #ff9800;
            padding: 15px; border-radius: 8px; margin-bottom: 20px; color: #856404;
        }
        .btn {
            padding: 12px 24px; border: none; border-radius: 8px; cursor: pointer;
            font-size: 14px; font-weight: 600; display: inline-block; transition: all 0.3s;
        }
        .btn-primary { background: #2d7a4f; color: white; }
        .btn-primary:hover { background: #246540; transform: translateY(-2px); }
        .alert-success {
            background: #d4edda; color: #155724; padding: 15px 20px;
            border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #28a745;
        }
        .stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-top: 20px; }
        .stat-item { background: #f8f9fa; padding: 20px; border-radius: 8px; text-align: center; }
        .stat-item .label { color: #888; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px; }
        .stat-item .value { color: #1a5a38; font-size: 28px; font-weight: 700; }
        @media (max-width: 768px) { .page-header { flex-direction: column; align-items: flex-start; gap: 15px; } }
    </style>
</head>
<body>
<div class="container">
    <div class="page-header">
        <h1>⚙️ System Settings</h1>
        <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
    </div>

    <?php echo $message; ?>

    <?php if (isset($settings_array['maintenance_mode']) && $settings_array['maintenance_mode']['setting_value'] == '1'): ?>
    <div class="maintenance-warning">
        <strong>⚠️ Maintenance Mode Active</strong><br>
        The kiosk is currently in refill mode. Public access is disabled.
    </div>
    <?php endif; ?>

    <div class="card">
        <h2>General Settings</h2>
        <form method="POST">
            <div class="form-group">
                <label>Monthly Transaction Limit per User</label>
                <input type="number" name="monthly_transaction_limit"
                    value="<?php echo htmlspecialchars($settings_array['monthly_transaction_limit']['setting_value'] ?? 3); ?>"
                    min="1" max="10" required>
                <small><?php echo $settings_array['monthly_transaction_limit']['description'] ?? ''; ?></small>
            </div>

            <div class="form-group">
                <label>Low Stock Alert Threshold</label>
                <input type="number" name="low_stock_threshold"
                    value="<?php echo htmlspecialchars($settings_array['low_stock_threshold']['setting_value'] ?? 10); ?>"
                    min="1" max="100" required>
                <small><?php echo $settings_array['low_stock_threshold']['description'] ?? ''; ?></small>
            </div>

            <div class="form-group">
                <label>Maintenance Mode</label>
                <div class="switch-container">
                    <label class="switch">
                        <input type="checkbox" name="maintenance_mode"
                            <?php echo (isset($settings_array['maintenance_mode']) && $settings_array['maintenance_mode']['setting_value'] == '1') ? 'checked' : ''; ?>>
                        <span class="slider"></span>
                    </label>
                    <span>Enable refill/maintenance mode (disables public access)</span>
                </div>
                <small>When enabled, the kiosk will show the refill interface instead of medicine dispensing</small>
            </div>

            <button type="submit" name="update_settings" class="btn btn-primary">Save Settings</button>
        </form>
    </div>

    <div class="card">
        <h2>System Information</h2>
        <div class="stat-grid">
            <div class="stat-item">
                <div class="label">Total Users</div>
                <div class="value"><?php echo mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM users"))['c']; ?></div>
            </div>
            <div class="stat-item">
                <div class="label">Active Medicines</div>
                <div class="value"><?php echo mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM medicines WHERE status='Available'"))['c']; ?></div>
            </div>
            <div class="stat-item">
                <div class="label">Total Transactions</div>
                <div class="value"><?php echo mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM transactions"))['c']; ?></div>
            </div>
            <div class="stat-item">
                <div class="label">Announcements</div>
                <div class="value"><?php echo mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM announcements WHERE status='Active'"))['c']; ?></div>
            </div>
        </div>
    </div>
    <div class="card">
        <h2>👤 Change Admin Username</h2>
        <form method="POST" style="max-width:460px;">
            <div class="form-group">
                <label>Current Username</label>
                <input type="text" value="<?php echo htmlspecialchars($_SESSION['admin_username'] ?? ''); ?>" readonly style="background:#f5f5f5;cursor:not-allowed;">
            </div>
            <div class="form-group">
                <label>New Username</label>
                <input type="text" name="new_username" required>
            </div>
            <div class="form-group">
                <label>Confirm with Password</label>
                <input type="password" name="password_confirm" required>
                <small>Enter your current password to confirm</small>
            </div>
            <button type="submit" name="change_username" class="btn btn-primary">Change Username</button>
        </form>
    </div>

    <div class="card">
        <h2>🔒 Change Admin Password</h2>
        <form method="POST" style="max-width:460px;">
            <div class="form-group">
                <label>Current Password</label>
                <input type="password" name="current_password" required>
            </div>
            <div class="form-group">
                <label>New Password</label>
                <input type="password" name="new_password" minlength="6" required>
                <small>Minimum 6 characters</small>
            </div>
            <div class="form-group">
                <label>Confirm New Password</label>
                <input type="password" name="confirm_password" required>
            </div>
            <button type="submit" name="change_password" class="btn btn-primary">Change Password</button>
        </form>
    </div>

</div>
</body>
</html>
