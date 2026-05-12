<?php
require_once 'config.php';
requireLogin();

$message = '';

// Add user
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_user'])) {
    $unique_id = 'USR' . time() . rand(1000, 9999);
    $name      = mysqli_real_escape_string($conn, $_POST['name']);
    $address   = mysqli_real_escape_string($conn, $_POST['address']);
    $contact   = mysqli_real_escape_string($conn, $_POST['contact_number']);
    $age       = intval($_POST['age']);
    $gender    = mysqli_real_escape_string($conn, $_POST['gender']);
    $birthday  = mysqli_real_escape_string($conn, $_POST['birthday']);

    $sql = "INSERT INTO users (unique_id, name, address, contact_number, age, gender, birthday, registered_by)
            VALUES ('$unique_id', '$name', '$address', '$contact', $age, '$gender', '$birthday', {$_SESSION['admin_id']})";

    if (mysqli_query($conn, $sql)) {
        $message = '<div class="alert-success">✓ User added! ID: ' . $unique_id . '</div>';
    } else {
        $message = '<div class="alert-error">✗ Error adding user</div>';
    }
}

// Edit user
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_user'])) {
    $id      = intval($_POST['id']);
    $name    = mysqli_real_escape_string($conn, $_POST['name']);
    $address = mysqli_real_escape_string($conn, $_POST['address']);
    $contact = mysqli_real_escape_string($conn, $_POST['contact_number']);
    $age     = intval($_POST['age']);
    $gender  = mysqli_real_escape_string($conn, $_POST['gender']);
    $birthday = mysqli_real_escape_string($conn, $_POST['birthday']);

    $sql = "UPDATE users SET name='$name', address='$address', contact_number='$contact',
            age=$age, gender='$gender', birthday='$birthday' WHERE id=$id";

    if (mysqli_query($conn, $sql)) {
        $message = '<div class="alert-success">✓ User updated successfully!</div>';
    } else {
        $message = '<div class="alert-error">✗ Error updating user</div>';
    }
}

// Deactivate
if (isset($_GET['deactivate'])) {
    $id = intval($_GET['deactivate']);
    mysqli_query($conn, "UPDATE users SET status = 'Inactive' WHERE id = $id");
    header('Location: users.php'); exit();
}

// Activate
if (isset($_GET['activate'])) {
    $id = intval($_GET['activate']);
    mysqli_query($conn, "UPDATE users SET status = 'Active' WHERE id = $id");
    header('Location: users.php'); exit();
}

// Hard delete (cascade transactions first)
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    mysqli_query($conn, "DELETE FROM transactions WHERE user_id = $id");
    mysqli_query($conn, "DELETE FROM users WHERE id = $id");
    header('Location: users.php'); exit();
}

// Search
$search = isset($_GET['search']) ? mysqli_real_escape_string($conn, trim($_GET['search'])) : '';
$where  = $search ? "WHERE name LIKE '%$search%' OR unique_id LIKE '%$search%' OR contact_number LIKE '%$search%'" : '';

$users       = mysqli_query($conn, "SELECT * FROM users $where ORDER BY created_at DESC");
$total_users = mysqli_num_rows($users);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Users Management - Medicine Dispenser</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
            min-height: 100vh; padding: 24px;
        }
        .container { max-width: 1400px; margin: 0 auto; }
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px; }
        .page-header h1 { color: #1a5a38; font-size: 28px; font-weight: 700; }
        .header-actions { display: flex; gap: 10px; align-items: center; }
        .back-btn { background: white; color: #2d7a4f; padding: 10px 22px; border-radius: 8px; text-decoration: none; font-weight: 600; box-shadow: 0 2px 8px rgba(0,0,0,0.1); transition: all 0.25s; }
        .back-btn:hover { background: #2d7a4f; color: white; transform: translateY(-2px); }
        .btn-add { background: #2d7a4f; color: white; padding: 10px 22px; border-radius: 8px; font-weight: 600; font-size: 14px; cursor: pointer; border: none; display: inline-flex; align-items: center; gap: 7px; box-shadow: 0 2px 8px rgba(45,122,79,0.3); transition: all 0.25s; }
        .btn-add:hover { background: #246540; transform: translateY(-2px); }

        /* Summary */
        .summary-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; margin-bottom: 20px; }
        .summary-card { background: white; border-radius: 12px; padding: 16px 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.07); display: flex; align-items: center; gap: 14px; }
        .summary-icon { font-size: 28px; }
        .summary-card .val { font-size: 26px; font-weight: 700; color: #2d7a4f; line-height: 1; }
        .summary-card .lbl { font-size: 11px; color: #999; text-transform: uppercase; letter-spacing: 0.5px; margin-top: 3px; }

        /* Search */
        .search-bar { display: flex; gap: 10px; margin-bottom: 16px; }
        .search-bar input { flex: 1; padding: 10px 16px; border: 1.5px solid #e0e0e0; border-radius: 8px; font-size: 14px; font-family: inherit; background: white; transition: border 0.2s; }
        .search-bar input:focus { outline: none; border-color: #2d7a4f; }
        .btn-search { padding: 10px 22px; background: #2d7a4f; color: white; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; transition: all 0.2s; }
        .btn-search:hover { background: #246540; }
        .btn-reset { padding: 10px 18px; background: #f0f0f0; color: #555; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; }
        .btn-reset:hover { background: #e0e0e0; }

        /* Card */
        .card { background: white; border-radius: 12px; padding: 24px; box-shadow: 0 2px 10px rgba(0,0,0,0.07); margin-bottom: 20px; }
        .card-title { color: #1a5a38; font-size: 16px; font-weight: 700; margin-bottom: 18px; padding-bottom: 12px; border-bottom: 2px solid #e8f5e9; }

        /* Table */
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        thead th { padding: 11px 14px; text-align: left; font-size: 11px; font-weight: 700; color: #1a5a38; text-transform: uppercase; letter-spacing: 0.5px; background: #f8fdf9; border-bottom: 2px solid #e8f5e9; white-space: nowrap; }
        tbody td { padding: 13px 14px; border-bottom: 1px solid #f3f3f3; font-size: 13px; color: #444; }
        tbody tr:last-child td { border-bottom: none; }
        tbody tr:hover { background: #f8fdf9; }
        tbody tr.inactive-row { opacity: 0.6; }

        .uid-badge { background: #e8f5e9; color: #2d7a4f; padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 700; font-family: monospace; }
        .status-badge { padding: 4px 12px; border-radius: 12px; font-size: 11px; font-weight: 700; display: inline-block; }
        .status-badge.active   { background: #d4edda; color: #155724; }
        .status-badge.inactive { background: #f8d7da; color: #721c24; }

        .btn-sm { padding: 6px 12px; border: none; border-radius: 6px; font-size: 11px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-block; transition: all 0.2s; margin-right: 3px; }
        .btn-primary  { background: #2d7a4f; color: white; }
        .btn-primary:hover  { background: #246540; }
        .btn-warning  { background: #ff9800; color: white; }
        .btn-warning:hover  { background: #f57c00; }
        .btn-success  { background: #17a2b8; color: white; }
        .btn-success:hover  { background: #138496; }
        .btn-danger   { background: #dc3545; color: white; }
        .btn-danger:hover   { background: #c82333; }

        .alert-success { background: #d4edda; color: #155724; padding: 13px 18px; border-radius: 8px; margin-bottom: 18px; border-left: 4px solid #28a745; font-size: 14px; }
        .alert-error   { background: #f8d7da; color: #721c24; padding: 13px 18px; border-radius: 8px; margin-bottom: 18px; border-left: 4px solid #dc3545; font-size: 14px; }

        /* Modal */
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; backdrop-filter: blur(4px); align-items: center; justify-content: center; }
        .modal.open { display: flex; }
        .modal-box { background: white; border-radius: 16px; padding: 36px; width: 100%; max-width: 560px; max-height: 90vh; overflow-y: auto; box-shadow: 0 20px 60px rgba(0,0,0,0.25); animation: popIn 0.25s ease; position: relative; }
        @keyframes popIn { from { opacity:0; transform:scale(0.95) translateY(-10px); } to { opacity:1; transform:scale(1) translateY(0); } }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; padding-bottom: 14px; border-bottom: 2px solid #e8f5e9; }
        .modal-header h2 { color: #1a5a38; font-size: 20px; font-weight: 700; }
        .modal-close { background: #f5f5f5; border: none; border-radius: 8px; width: 34px; height: 34px; font-size: 18px; cursor: pointer; display: flex; align-items: center; justify-content: center; color: #888; transition: all 0.2s; }
        .modal-close:hover { background: #fee; color: #dc3545; }

        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .form-group { margin-bottom: 4px; }
        .form-group.full { grid-column: 1 / -1; }
        .form-group label { display: block; font-size: 11px; font-weight: 700; color: #777; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px 13px; border: 1.5px solid #e0e0e0; border-radius: 8px; font-size: 13px; background: #fafafa; font-family: inherit; transition: border 0.2s; }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: #2d7a4f; background: white; }
        .form-group textarea { resize: vertical; min-height: 70px; }

        .modal-footer { display: flex; gap: 10px; justify-content: flex-end; margin-top: 22px; padding-top: 18px; border-top: 1px solid #f0f0f0; }
        .btn-cancel { padding: 10px 22px; background: #f5f5f5; color: #555; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; }
        .btn-cancel:hover { background: #e0e0e0; }
        .btn-submit { padding: 10px 26px; background: #2d7a4f; color: white; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; }
        .btn-submit:hover { background: #246540; }

        .no-data { text-align: center; padding: 50px; color: #ccc; }
        .no-data .icon { font-size: 48px; margin-bottom: 12px; opacity: 0.4; }
        .search-note { color: #888; font-size: 13px; margin-bottom: 12px; }

        @media (max-width: 768px) {
            .summary-row { grid-template-columns: 1fr; }
            .form-grid { grid-template-columns: 1fr; }
            .modal-box { padding: 24px; margin: 16px; }
        }
    </style>
</head>
<body>
<div class="container">

    <div class="page-header">
        <h1>👥 Users Management</h1>
        <div class="header-actions">
            <button class="btn-add" onclick="openAddModal()">+ Add New User</button>
            <a href="dashboard.php" class="back-btn">← Dashboard</a>
        </div>
    </div>

    <?php echo $message; ?>

    <!-- Summary -->
    <div class="summary-row">
        <div class="summary-card">
            <span class="summary-icon">👥</span>
            <div>
                <div class="val"><?php echo mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM users"))['c']; ?></div>
                <div class="lbl">Total Users</div>
            </div>
        </div>
        <div class="summary-card">
            <span class="summary-icon">✅</span>
            <div>
                <div class="val"><?php echo mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM users WHERE status='Active'"))['c']; ?></div>
                <div class="lbl">Active</div>
            </div>
        </div>
        <div class="summary-card">
            <span class="summary-icon">📅</span>
            <div>
                <div class="val"><?php echo mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM users WHERE DATE(created_at)=CURDATE()"))['c']; ?></div>
                <div class="lbl">Added Today</div>
            </div>
        </div>
    </div>

    <!-- Table -->
    <div class="card">
        <div class="card-title">Registered Users</div>

        <!-- Search -->
        <form method="GET" class="search-bar">
            <input type="text" name="search" placeholder="Search by name, ID, or contact…" value="<?php echo htmlspecialchars($search); ?>">
            <button type="submit" class="btn-search">🔍 Search</button>
            <?php if ($search): ?>
                <a href="users.php" class="btn-reset">✕ Clear</a>
            <?php endif; ?>
        </form>

        <?php if ($search): ?>
            <div class="search-note">Showing <?php echo $total_users; ?> result(s) for "<?php echo htmlspecialchars($search); ?>"</div>
        <?php endif; ?>

        <?php if ($total_users > 0): ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Unique ID</th>
                        <th>Name</th>
                        <th>Age</th>
                        <th>Gender</th>
                        <th>Birthday</th>
                        <th>Contact</th>
                        <th>Status</th>
                        <th>Registered</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php while ($row = mysqli_fetch_assoc($users)): ?>
                    <tr class="<?php echo $row['status'] == 'Inactive' ? 'inactive-row' : ''; ?>">
                        <td><span class="uid-badge"><?php echo $row['unique_id']; ?></span></td>
                        <td><strong><?php echo htmlspecialchars($row['name']); ?></strong></td>
                        <td><?php echo $row['age']; ?></td>
                        <td><?php echo $row['gender']; ?></td>
                        <td><?php echo $row['birthday'] ? date('M d, Y', strtotime($row['birthday'])) : '—'; ?></td>
                        <td><?php echo $row['contact_number'] ?: '—'; ?></td>
                        <td><span class="status-badge <?php echo strtolower($row['status']); ?>"><?php echo $row['status']; ?></span></td>
                        <td><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                        <td style="white-space:nowrap;">
                            <a href="print_qr.php?id=<?php echo $row['id']; ?>" class="btn-sm btn-primary" target="_blank">QR</a>
                            <button class="btn-sm btn-warning" onclick='openEditModal(<?php echo htmlspecialchars(json_encode($row)); ?>)'>Edit</button>
                            <?php if ($row['status'] == 'Active'): ?>
                                <a href="?deactivate=<?php echo $row['id']; ?>" class="btn-sm btn-success" onclick="return confirm('Deactivate this user?')">Deactivate</a>
                            <?php else: ?>
                                <a href="?activate=<?php echo $row['id']; ?>" class="btn-sm btn-success" onclick="return confirm('Reactivate this user?')">Activate</a>
                            <?php endif; ?>
                            <a href="?delete=<?php echo $row['id']; ?>" class="btn-sm btn-danger" onclick="return confirm('PERMANENTLY delete this user and all their transactions? This cannot be undone.')">Delete</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="no-data">
            <div class="icon">👥</div>
            <p><?php echo $search ? 'No users found for "' . htmlspecialchars($search) . '"' : 'No users registered yet'; ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Add User Modal -->
<div class="modal" id="addModal">
    <div class="modal-box">
        <div class="modal-header">
            <h2>➕ Add New User</h2>
            <button class="modal-close" onclick="closeModal('addModal')">✕</button>
        </div>
        <form method="POST">
            <div class="form-grid">
                <div class="form-group full">
                    <label>Full Name *</label>
                    <input type="text" name="name" placeholder="e.g. Juan Dela Cruz" required>
                </div>
                <div class="form-group">
                    <label>Age *</label>
                    <input type="number" name="age" min="1" max="120" required>
                </div>
                <div class="form-group">
                    <label>Gender *</label>
                    <select name="gender" required>
                        <option value="">Select...</option>
                        <option value="Male">Male</option>
                        <option value="Female">Female</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Birthday *</label>
                    <input type="date" name="birthday" required>
                </div>
                <div class="form-group">
                    <label>Contact Number</label>
                    <input type="text" name="contact_number" placeholder="e.g. 09XX XXX XXXX">
                </div>
                <div class="form-group full">
                    <label>Address</label>
                    <textarea name="address" placeholder="House no., street, barangay…"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closeModal('addModal')">Cancel</button>
                <button type="submit" name="add_user" class="btn-submit">Add User</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit User Modal -->
<div class="modal" id="editModal">
    <div class="modal-box">
        <div class="modal-header">
            <h2>✏️ Edit User</h2>
            <button class="modal-close" onclick="closeModal('editModal')">✕</button>
        </div>
        <form method="POST">
            <input type="hidden" name="id" id="edit_id">
            <div class="form-grid">
                <div class="form-group full">
                    <label>Full Name *</label>
                    <input type="text" name="name" id="edit_name" required>
                </div>
                <div class="form-group">
                    <label>Age *</label>
                    <input type="number" name="age" id="edit_age" min="1" max="120" required>
                </div>
                <div class="form-group">
                    <label>Gender *</label>
                    <select name="gender" id="edit_gender" required>
                        <option value="">Select...</option>
                        <option value="Male">Male</option>
                        <option value="Female">Female</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Birthday *</label>
                    <input type="date" name="birthday" id="edit_birthday" required>
                </div>
                <div class="form-group">
                    <label>Contact Number</label>
                    <input type="text" name="contact_number" id="edit_contact">
                </div>
                <div class="form-group full">
                    <label>Address</label>
                    <textarea name="address" id="edit_address"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closeModal('editModal')">Cancel</button>
                <button type="submit" name="edit_user" class="btn-submit">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openAddModal()  { document.getElementById('addModal').classList.add('open'); }

    function openEditModal(data) {
        document.getElementById('edit_id').value       = data.id;
        document.getElementById('edit_name').value     = data.name;
        document.getElementById('edit_age').value      = data.age;
        document.getElementById('edit_gender').value   = data.gender;
        document.getElementById('edit_birthday').value = data.birthday || '';
        document.getElementById('edit_contact').value  = data.contact_number || '';
        document.getElementById('edit_address').value  = data.address || '';
        document.getElementById('editModal').classList.add('open');
    }

    function closeModal(id) { document.getElementById(id).classList.remove('open'); }

    document.querySelectorAll('.modal').forEach(m => {
        m.addEventListener('click', function(e) {
            if (e.target === this) this.classList.remove('open');
        });
    });

    <?php if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_user']) && !$message): ?>
    openAddModal();
    <?php endif; ?>
</script>
</body>
</html>
