<?php
require_once 'config.php';
requireLogin();

$message = '';

// Get global threshold
$t = mysqli_fetch_assoc(mysqli_query($conn, "SELECT setting_value FROM settings WHERE setting_name = 'low_stock_threshold'"));
$threshold = (int)($t['setting_value'] ?? 10);

// Update medicine
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_medicine'])) {
    $id          = intval($_POST['id']);
    $name        = mysqli_real_escape_string($conn, $_POST['name']);
    $description = mysqli_real_escape_string($conn, $_POST['description']);
    $quantity    = intval($_POST['quantity']);
    $dosage      = mysqli_real_escape_string($conn, $_POST['dosage']);
    $unit        = mysqli_real_escape_string($conn, $_POST['unit']);
    $status      = mysqli_real_escape_string($conn, $_POST['status']);

    $expiry_date = mysqli_real_escape_string($conn, $_POST['expiry_date']);

    $sql = "UPDATE medicines SET name='$name', description='$description', quantity=$quantity,
            dosage='$dosage', unit='$unit', status='$status', expiry_date='$expiry_date' WHERE id=$id";

    if (mysqli_query($conn, $sql)) {
        // Use global threshold for alert
        if ($quantity <= 0) {
            $existing = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM alerts WHERE medicine_id = $id AND alert_type = 'Empty Stock' AND status = 'Unread'"));
            if (!$existing) {
                mysqli_query($conn, "INSERT INTO alerts (alert_type, medicine_id, message) VALUES ('Empty Stock', $id, 'Medicine $name is now empty.')");
            }
        } elseif ($quantity <= $threshold) {
            $existing = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM alerts WHERE medicine_id = $id AND alert_type = 'Low Stock' AND status = 'Unread'"));
            if (!$existing) {
                mysqli_query($conn, "INSERT INTO alerts (alert_type, medicine_id, message) VALUES ('Low Stock', $id, 'Medicine $name is running low. Current stock: $quantity (threshold: $threshold)')");
            }
        }
        // Expiry alert
        if (!empty($expiry_date) && $expiry_date <= date('Y-m-d')) {
            $existing = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM alerts WHERE medicine_id = $id AND alert_type = 'Expired' AND status = 'Unread'"));
            if (!$existing) {
                mysqli_query($conn, "INSERT INTO alerts (alert_type, medicine_id, message) VALUES ('Expired', $id, 'Medicine $name has expired ($expiry_date). Remove from dispenser immediately.')");
            }
        }
        $message = '<div class="alert-success">✓ Medicine updated successfully!</div>';
    } else {
        $message = '<div class="alert-error">✗ Error updating medicine</div>';
    }
}

$medicines = mysqli_query($conn, "SELECT * FROM medicines ORDER BY slot_number");
?>
<!DOCTYPE html>
<html>
<head>
    <title>Medicines Inventory - Medicine Dispenser</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
            min-height: 100vh; padding: 20px;
        }
        .page-header {
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;
        }
        .back-btn {
            background: white; color: #2d7a4f; padding: 12px 25px; border-radius: 8px;
            text-decoration: none; font-weight: 600; box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: all 0.3s; display: inline-flex; align-items: center; gap: 8px;
        }
        .back-btn:hover { background: #2d7a4f; color: white; transform: translateY(-2px); }
        h1 { color: #1a5a38; font-size: 32px; font-weight: 700; }
        .container { max-width: 1400px; margin: 0 auto; }
        .threshold-note {
            background: #e8f5e9; border-left: 4px solid #2d7a4f;
            padding: 12px 18px; border-radius: 8px; margin-bottom: 20px;
            font-size: 13px; color: #1a5a38;
        }
        .card {
            background: white; padding: 30px; border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08); margin-bottom: 25px;
        }
        .card h2 {
            color: #1a5a38; font-size: 22px; font-weight: 700;
            margin-bottom: 25px; padding-bottom: 15px; border-bottom: 2px solid #e8f5e9;
        }
        table { width: 100%; border-collapse: collapse; }
        table th, table td { padding: 16px; text-align: left; border-bottom: 1px solid #f0f0f0; }
        table th {
            background: #f8f9fa; font-weight: 700; color: #1a5a38;
            text-transform: uppercase; font-size: 12px; letter-spacing: 0.5px;
        }
        table tr:hover { background: #f8fdf9; }
        table tr.low-stock { background: #fff3cd; }
        table tr.empty-stock { background: #fde8e8; }
        table tr.expired { background: #f8d7da; }
        .btn { padding: 12px 24px; border: none; border-radius: 8px; cursor: pointer; font-size: 14px; font-weight: 600; text-decoration: none; display: inline-block; transition: all 0.3s; }
        .btn-primary { background: #2d7a4f; color: white; }
        .btn-primary:hover { background: #246540; transform: translateY(-2px); }
        .btn-sm { padding: 8px 16px; font-size: 12px; }
        .badge { padding: 6px 14px; border-radius: 20px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; display: inline-block; }
        .badge.available { background: #d4edda; color: #155724; }
        .badge.empty     { background: #f8d7da; color: #721c24; }
        .badge.maintenance { background: #fff3cd; color: #856404; }
        .alert-success { background: #d4edda; color: #155724; padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #28a745; }
        .alert-error   { background: #f8d7da; color: #721c24; padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #dc3545; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); z-index: 1000; backdrop-filter: blur(5px); }
        .modal-content { background: white; margin: 50px auto; padding: 40px; border-radius: 12px; max-width: 600px; position: relative; box-shadow: 0 20px 60px rgba(0,0,0,0.3); animation: slideDown 0.3s ease; }
        @keyframes slideDown { from { opacity:0; transform:translateY(-50px); } to { opacity:1; transform:translateY(0); } }
        .close { position: absolute; top: 20px; right: 25px; font-size: 32px; cursor: pointer; color: #cbd5e0; transition: all 0.3s ease; }
        .close:hover { color: #2d3748; transform: rotate(90deg); }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .form-group { margin-bottom: 20px; }
        .form-group.full-width { grid-column: 1 / -1; }
        .form-group label { display: block; color: #555; font-weight: 600; font-size: 13px; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px; }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%; padding: 12px 15px; border: 1px solid #e0e0e0; border-radius: 8px;
            font-size: 14px; transition: all 0.3s; font-family: inherit; background: #fafafa;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: #2d7a4f; background: white; }
        .form-group input[readonly] { background: #f5f5f5; cursor: not-allowed; }
        @media (max-width: 768px) {
            .page-header { flex-direction: column; align-items: flex-start; gap: 15px; }
            .form-grid { grid-template-columns: 1fr; }
            table { font-size: 13px; }
            table th, table td { padding: 10px 8px; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="page-header">
        <h1>💊 Medicines Inventory</h1>
        <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
    </div>

    <?php echo $message; ?>

    <div class="threshold-note">
        ⚙️ Low stock alerts trigger when quantity ≤ <strong><?php echo $threshold; ?></strong> units &nbsp;·&nbsp;
        <a href="settings.php" style="color:#1a5a38;font-weight:700;">Change threshold in Settings</a>
    </div>

    <div class="card">
        <h2>Medicine Slots (12 Total)</h2>
        <table>
            <thead>
                <tr>
                    <th>Slot</th>
                    <th>Medicine Name</th>
                    <th>Dosage</th>
                    <th>Quantity</th>
                    <th>Expiry Date</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($row = mysqli_fetch_assoc($medicines)):
                    $is_expired = !empty($row['expiry_date']) && $row['expiry_date'] <= date('Y-m-d');
                    $rowClass = '';
                    if ($is_expired) $rowClass = 'expired';
                    elseif ($row['quantity'] <= 0) $rowClass = 'empty-stock';
                    elseif ($row['quantity'] <= $threshold) $rowClass = 'low-stock';
                ?>
                <tr class="<?php echo $rowClass; ?>">
                    <td><strong>Slot <?php echo $row['slot_number']; ?></strong></td>
                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                    <td><?php echo htmlspecialchars($row['dosage']); ?></td>
                    <td><strong><?php echo $row['quantity']; ?> <?php echo htmlspecialchars($row['unit']); ?></strong></td>
                    <td>
                        <?php if (empty($row['expiry_date'])): ?>
                            <span style="color:#bbb;">—</span>
                        <?php elseif ($is_expired): ?>
                            <span style="color:#dc3545;font-weight:700;">⚠ <?php echo date('M d, Y', strtotime($row['expiry_date'])); ?> EXPIRED</span>
                        <?php else: ?>
                            <?php
                            $days_left = (int)((strtotime($row['expiry_date']) - time()) / 86400);
                            $color = $days_left <= 30 ? '#ff9800' : '#1a5a38';
                            ?>
                            <span style="color:<?php echo $color; ?>;font-weight:600;"><?php echo date('M d, Y', strtotime($row['expiry_date'])); ?>
                                <?php if ($days_left <= 30): ?>(<?php echo $days_left; ?>d left)<?php endif; ?>
                            </span>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge <?php echo strtolower($row['status']); ?>"><?php echo $row['status']; ?></span></td>
                    <td>
                        <button onclick="editMedicine(<?php echo htmlspecialchars(json_encode($row)); ?>)" class="btn btn-primary btn-sm">Edit</button>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Edit Modal -->
<div id="editModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal()">&times;</span>
        <h2 style="color:#1a5a38;margin-bottom:25px;">Edit Medicine</h2>
        <form method="POST">
            <input type="hidden" name="id" id="edit_id">
            <div class="form-group">
                <label>Slot Number</label>
                <input type="text" id="edit_slot" readonly>
            </div>
            <div class="form-group">
                <label>Medicine Name *</label>
                <input type="text" name="name" id="edit_name" required>
            </div>
            <div class="form-group full-width">
                <label>Description</label>
                <textarea name="description" id="edit_description" rows="3"></textarea>
            </div>
            <div class="form-grid">
                <div class="form-group">
                    <label>Dosage</label>
                    <input type="text" name="dosage" id="edit_dosage" placeholder="e.g., 500mg">
                </div>
                <div class="form-group">
                    <label>Unit</label>
                    <input type="text" name="unit" id="edit_unit" placeholder="e.g., tablets, ml">
                </div>
                <div class="form-group">
                    <label>Current Quantity *</label>
                    <input type="number" name="quantity" id="edit_quantity" required>
                </div>
                <div class="form-group">
                    <label>Expiry Date *</label>
                    <input type="date" name="expiry_date" id="edit_expiry_date" required>
                </div>
                <div class="form-group">
                    <label>Status *</label>
                    <select name="status" id="edit_status" required>
                        <option value="Available">Available</option>
                        <option value="Empty">Empty</option>
                        <option value="Maintenance">Maintenance</option>
                    </select>
                </div>
            </div>
            <button type="submit" name="update_medicine" class="btn btn-primary">Update Medicine</button>
        </form>
    </div>
</div>

<script>
    function editMedicine(data) {
        document.getElementById('edit_id').value = data.id;
        document.getElementById('edit_slot').value = 'Slot ' + data.slot_number;
        document.getElementById('edit_name').value = data.name;
        document.getElementById('edit_description').value = data.description;
        document.getElementById('edit_dosage').value = data.dosage;
        document.getElementById('edit_unit').value = data.unit;
        document.getElementById('edit_quantity').value = data.quantity;
        document.getElementById('edit_expiry_date').value = data.expiry_date || '';
        document.getElementById('edit_status').value = data.status;
        document.getElementById('editModal').style.display = 'block';
    }
    function closeModal() { document.getElementById('editModal').style.display = 'none'; }
    window.onclick = function(e) { if (e.target == document.getElementById('editModal')) closeModal(); }
</script>
</body>
</html>
