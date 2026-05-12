<?php
require_once 'config.php';
requireLogin();

$message = '';

// Mark as read
if (isset($_GET['read'])) {
    $id = intval($_GET['read']);
    mysqli_query($conn, "UPDATE alerts SET status = 'Read' WHERE id = $id");
    header('Location: alerts.php');
    exit();
}

// Resolve + update stock (refill)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['resolve_alert'])) {
    $alert_id    = intval($_POST['alert_id']);
    $medicine_id = intval($_POST['medicine_id']);
    $new_qty     = intval($_POST['new_quantity']);

    if ($new_qty >= 0 && $medicine_id > 0) {
        mysqli_query($conn, "UPDATE medicines SET quantity = $new_qty, status = 'Available' WHERE id = $medicine_id");
        mysqli_query($conn, "UPDATE alerts SET status = 'Resolved' WHERE id = $alert_id");
        $message = '<div class="alert-success">✓ Stock updated and alert resolved!</div>';
    }
}

// Resolve + replace (expired)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['resolve_replace'])) {
    $alert_id    = intval($_POST['alert_id']);
    $medicine_id = intval($_POST['medicine_id']);
    $new_qty     = intval($_POST['new_quantity']);
    $new_expiry  = mysqli_real_escape_string($conn, $_POST['new_expiry_date']);

    if ($new_qty >= 0 && $medicine_id > 0 && !empty($new_expiry)) {
        mysqli_query($conn, "UPDATE medicines SET quantity = $new_qty, expiry_date = '$new_expiry', status = 'Available' WHERE id = $medicine_id");
        // Resolve all expired alerts for this medicine
        mysqli_query($conn, "UPDATE alerts SET status = 'Resolved' WHERE id = $alert_id");
        $message = '<div class="alert-success">✓ Medicine replaced with new stock and expiry date updated!</div>';
    }
}

// Get unread alerts with current medicine qty
$unread = mysqli_query($conn, "
    SELECT a.*, m.name as medicine_name, m.slot_number, m.quantity as current_qty, m.unit
    FROM alerts a
    LEFT JOIN medicines m ON a.medicine_id = m.id
    WHERE a.status = 'Unread'
    ORDER BY a.created_at DESC
");

// Get all alerts
$all_alerts = mysqli_query($conn, "
    SELECT a.*, m.name as medicine_name, m.slot_number, m.quantity as current_qty, m.unit
    FROM alerts a
    LEFT JOIN medicines m ON a.medicine_id = m.id
    ORDER BY a.created_at DESC
");
?>
<!DOCTYPE html>
<html>
<head>
    <title>Alerts - Medicine Dispenser</title>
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
        .card { background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); margin-bottom: 25px; }
        .card h2 { color: #1a5a38; font-size: 22px; font-weight: 700; margin-bottom: 25px; padding-bottom: 15px; border-bottom: 2px solid #e8f5e9; }

        .alert-item { padding: 20px; margin-bottom: 15px; border-radius: 8px; border-left: 4px solid; box-shadow: 0 2px 8px rgba(0,0,0,0.05); }
        .alert-item.low-stock   { border-left-color: #ffc107; background: #fff9e6; }
        .alert-item.empty-stock { border-left-color: #dc3545; background: #ffe6e6; }
        .alert-item.expired     { border-left-color: #9c27b0; background: #f3e5f5; }
        .btn-replace { background: #9c27b0; color: white; }
        .btn-replace:hover { background: #7b1fa2; }

        .alert-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
        .alert-type { font-weight: 700; color: #1a5a38; font-size: 14px; text-transform: uppercase; letter-spacing: 0.5px; }
        .alert-time { color: #888; font-size: 13px; }
        .alert-message { color: #555; line-height: 1.6; margin-bottom: 15px; }

        .btn { padding: 10px 20px; border: none; border-radius: 8px; cursor: pointer; font-size: 13px; font-weight: 600; text-decoration: none; display: inline-block; transition: all 0.3s; margin-right: 8px; }
        .btn-primary { background: #2d7a4f; color: white; }
        .btn-primary:hover { background: #246540; }
        .btn-refill { background: #ff9800; color: white; }
        .btn-refill:hover { background: #f57c00; }
        .btn-sm { padding: 8px 16px; font-size: 12px; }

        table { width: 100%; border-collapse: collapse; }
        table th, table td { padding: 16px; text-align: left; border-bottom: 1px solid #f0f0f0; }
        table th { background: #f8f9fa; font-weight: 700; color: #1a5a38; text-transform: uppercase; font-size: 12px; letter-spacing: 0.5px; }
        table tr:hover { background: #f8fdf9; }

        .badge { padding: 6px 14px; border-radius: 20px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; display: inline-block; }
        .badge.unread   { background: #fff3cd; color: #856404; }
        .badge.read     { background: #d4edda; color: #155724; }
        .badge.resolved { background: #d1ecf1; color: #0c5460; }

        .no-alerts { text-align: center; padding: 40px 20px; color: #999; }

        .alert-success { background: #d4edda; color: #155724; padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #28a745; }

        /* Refill Modal */
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); z-index: 1000; backdrop-filter: blur(5px); align-items: center; justify-content: center; }
        .modal.open { display: flex; }
        .modal-box { background: white; border-radius: 16px; padding: 36px; width: 100%; max-width: 460px; box-shadow: 0 20px 60px rgba(0,0,0,0.25); animation: popIn 0.25s ease; }
        @keyframes popIn { from { opacity:0; transform:scale(0.95) translateY(-10px); } to { opacity:1; transform:scale(1) translateY(0); } }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; padding-bottom: 14px; border-bottom: 2px solid #e8f5e9; }
        .modal-header h2 { color: #1a5a38; font-size: 20px; font-weight: 700; }
        .modal-close { background: #f5f5f5; border: none; border-radius: 8px; width: 34px; height: 34px; font-size: 18px; cursor: pointer; color: #888; transition: all 0.2s; }
        .modal-close:hover { background: #fee; color: #dc3545; }

        .medicine-info { background: #f8fdf9; border: 1px solid #e8f5e9; border-radius: 10px; padding: 16px; margin-bottom: 20px; }
        .medicine-info .name { font-size: 16px; font-weight: 700; color: #1a5a38; margin-bottom: 4px; }
        .medicine-info .meta { font-size: 13px; color: #888; }
        .medicine-info .current { font-size: 13px; color: #dc3545; font-weight: 600; margin-top: 6px; }

        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-size: 11px; font-weight: 700; color: #777; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px; }
        .form-group input { width: 100%; padding: 12px 15px; border: 1.5px solid #e0e0e0; border-radius: 8px; font-size: 16px; font-family: inherit; background: #fafafa; transition: border 0.2s; }
        .form-group input:focus { outline: none; border-color: #2d7a4f; background: white; }

        .modal-footer { display: flex; gap: 10px; justify-content: flex-end; margin-top: 8px; }
        .btn-cancel { padding: 11px 22px; background: #f5f5f5; color: #555; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; }
        .btn-cancel:hover { background: #e0e0e0; }
        .btn-save { padding: 11px 26px; background: #2d7a4f; color: white; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; }
        .btn-save:hover { background: #246540; }

        @media (max-width: 768px) {
            .page-header { flex-direction: column; align-items: flex-start; gap: 15px; }
            .alert-header { flex-direction: column; align-items: flex-start; gap: 8px; }
            table { font-size: 13px; }
            table th, table td { padding: 10px 8px; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="page-header">
        <h1>🔔 Stock Alerts</h1>
        <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
    </div>

    <?php echo $message; ?>

    <!-- Unread Alerts -->
    <div class="card">
        <h2>Unread Alerts (<?php echo mysqli_num_rows($unread); ?>)</h2>
        <?php if (mysqli_num_rows($unread) > 0):
            mysqli_data_seek($unread, 0);
            while ($row = mysqli_fetch_assoc($unread)):
                $css = strtolower(str_replace(' ', '-', $row['alert_type']));
        ?>
            <div class="alert-item <?php echo $css; ?>">
                <div class="alert-header">
                    <span class="alert-type">⚠️ <?php echo $row['alert_type']; ?></span>
                    <span class="alert-time"><?php echo date('M d, Y H:i', strtotime($row['created_at'])); ?></span>
                </div>
                <div class="alert-message">
                    <?php if ($row['medicine_name']): ?>
                        <strong>Medicine:</strong> <?php echo htmlspecialchars($row['medicine_name']); ?> (Slot <?php echo $row['slot_number']; ?>)<br>
                    <?php endif; ?>
                    <strong>Message:</strong> <?php echo htmlspecialchars($row['message']); ?>
                </div>
                <div>
                    <a href="?read=<?php echo $row['id']; ?>" class="btn btn-primary btn-sm">Mark as Read</a>
                    <?php if ($row['alert_type'] == 'Expired'): ?>
                        <button class="btn btn-replace btn-sm"
                            onclick="openReplace(<?php echo $row['id']; ?>, <?php echo $row['medicine_id']; ?>, '<?php echo addslashes($row['medicine_name']); ?>', <?php echo $row['slot_number']; ?>, '<?php echo addslashes($row['unit']); ?>')">
                            🔄 Replace & Resolve
                        </button>
                    <?php else: ?>
                        <button class="btn btn-refill btn-sm"
                            onclick="openRefill(<?php echo $row['id']; ?>, <?php echo $row['medicine_id']; ?>, '<?php echo addslashes($row['medicine_name']); ?>', <?php echo $row['slot_number']; ?>, <?php echo (int)$row['current_qty']; ?>, '<?php echo addslashes($row['unit']); ?>')">
                            🔧 Refill & Resolve
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endwhile; ?>
        <?php else: ?>
            <div class="no-alerts">
                <p style="font-size:18px;font-weight:600;margin-bottom:8px;">✓ No unread alerts</p>
                <p>All caught up!</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- All Alerts -->
    <div class="card">
        <h2>All Alerts</h2>
        <table>
            <thead>
                <tr>
                    <th>Type</th>
                    <th>Medicine</th>
                    <th>Message</th>
                    <th>Status</th>
                    <th>Date/Time</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php
                mysqli_data_seek($all_alerts, 0);
                while ($row = mysqli_fetch_assoc($all_alerts)):
                ?>
                <tr>
                    <td><?php echo $row['alert_type']; ?></td>
                    <td>
                        <?php if ($row['medicine_name']): ?>
                            <?php echo htmlspecialchars($row['medicine_name']); ?> (Slot <?php echo $row['slot_number']; ?>)
                        <?php else: ?> - <?php endif; ?>
                    </td>
                    <td><?php echo htmlspecialchars($row['message']); ?></td>
                    <td><span class="badge <?php echo strtolower($row['status']); ?>"><?php echo $row['status']; ?></span></td>
                    <td><?php echo date('M d, Y H:i', strtotime($row['created_at'])); ?></td>
                    <td>
                        <?php if ($row['status'] == 'Unread'): ?>
                            <a href="?read=<?php echo $row['id']; ?>" class="btn btn-primary btn-sm">Read</a>
                        <?php endif; ?>
                        <?php if ($row['status'] != 'Resolved'): ?>
                            <?php if ($row['alert_type'] == 'Expired'): ?>
                                <button class="btn btn-replace btn-sm"
                                    onclick="openReplace(<?php echo $row['id']; ?>, <?php echo $row['medicine_id']; ?>, '<?php echo addslashes($row['medicine_name']); ?>', <?php echo $row['slot_number']; ?>, '<?php echo addslashes($row['unit']); ?>')">
                                    🔄 Replace
                                </button>
                            <?php else: ?>
                                <button class="btn btn-refill btn-sm"
                                    onclick="openRefill(<?php echo $row['id']; ?>, <?php echo $row['medicine_id']; ?>, '<?php echo addslashes($row['medicine_name']); ?>', <?php echo $row['slot_number']; ?>, <?php echo (int)$row['current_qty']; ?>, '<?php echo addslashes($row['unit']); ?>')">
                                    🔧 Refill
                                </button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Refill Modal -->
<div class="modal" id="refillModal">
    <div class="modal-box">
        <div class="modal-header">
            <h2>🔧 Refill Medicine</h2>
            <button class="modal-close" onclick="closeModal('refillModal')">✕</button>
        </div>
        <div class="medicine-info">
            <div class="name" id="modal_medicine_name"></div>
            <div class="meta" id="modal_slot"></div>
            <div class="current" id="modal_current_qty"></div>
        </div>
        <form method="POST">
            <input type="hidden" name="alert_id" id="modal_alert_id">
            <input type="hidden" name="medicine_id" id="modal_medicine_id">
            <div class="form-group">
                <label>New Stock Quantity</label>
                <input type="number" name="new_quantity" id="modal_new_qty" min="0" required placeholder="Enter new quantity after refill">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closeModal('refillModal')">Cancel</button>
                <button type="submit" name="resolve_alert" class="btn-save">✓ Update Stock & Resolve</button>
            </div>
        </form>
    </div>
</div>

<!-- Replace Modal (Expired) -->
<div class="modal" id="replaceModal">
    <div class="modal-box">
        <div class="modal-header">
            <h2>🔄 Replace Expired Medicine</h2>
            <button class="modal-close" onclick="closeModal('replaceModal')">✕</button>
        </div>
        <div class="medicine-info">
            <div class="name" id="replace_medicine_name"></div>
            <div class="meta" id="replace_slot"></div>
            <div class="current" style="color:#9c27b0;font-weight:600;">⚠ This medicine has expired — please replace with new stock</div>
        </div>
        <form method="POST">
            <input type="hidden" name="alert_id" id="replace_alert_id">
            <input type="hidden" name="medicine_id" id="replace_medicine_id">
            <div class="form-group">
                <label>New Stock Quantity</label>
                <input type="number" name="new_quantity" id="replace_new_qty" min="1" required placeholder="Enter quantity of new stock">
            </div>
            <div class="form-group">
                <label>New Expiration Date</label>
                <input type="date" name="new_expiry_date" id="replace_expiry_date" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closeModal('replaceModal')">Cancel</button>
                <button type="submit" name="resolve_replace" class="btn-save" style="background:#9c27b0;">🔄 Replace & Resolve</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openRefill(alertId, medicineId, medicineName, slot, currentQty, unit) {
        document.getElementById('modal_alert_id').value    = alertId;
        document.getElementById('modal_medicine_id').value = medicineId;
        document.getElementById('modal_medicine_name').textContent = '💊 ' + medicineName;
        document.getElementById('modal_slot').textContent          = 'Slot ' + slot;
        document.getElementById('modal_current_qty').textContent   = 'Current stock: ' + currentQty + ' ' + unit;
        document.getElementById('modal_new_qty').value             = '';
        document.getElementById('refillModal').classList.add('open');
    }

    function openReplace(alertId, medicineId, medicineName, slot, unit) {
        document.getElementById('replace_alert_id').value    = alertId;
        document.getElementById('replace_medicine_id').value = medicineId;
        document.getElementById('replace_medicine_name').textContent = '💊 ' + medicineName;
        document.getElementById('replace_slot').textContent          = 'Slot ' + slot;
        document.getElementById('replace_new_qty').value             = '';
        document.getElementById('replace_expiry_date').value         = '';
        document.getElementById('replaceModal').classList.add('open');
    }

    function closeModal(id) {
        document.getElementById(id).classList.remove('open');
    }

    document.querySelectorAll('.modal').forEach(m => {
        m.addEventListener('click', function(e) {
            if (e.target === this) this.classList.remove('open');
        });
    });
</script>
</body>
</html>
