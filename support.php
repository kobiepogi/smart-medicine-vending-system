<?php
require_once 'config.php';
requireLogin();

$message = '';

// Create feedback table if not exists
$create_table = "CREATE TABLE IF NOT EXISTS feedback (
    id INT PRIMARY KEY AUTO_INCREMENT,
    admin_id INT NOT NULL,
    category VARCHAR(50) NOT NULL,
    subject VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('Open', 'In Progress', 'Resolved', 'Closed') DEFAULT 'Open',
    priority ENUM('Low', 'Medium', 'High') DEFAULT 'Medium',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id)
)";
mysqli_query($conn, $create_table);

// Submit feedback
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_feedback'])) {
    $category = mysqli_real_escape_string($conn, $_POST['category']);
    $subject = mysqli_real_escape_string($conn, $_POST['subject']);
    $feedback_message = mysqli_real_escape_string($conn, $_POST['message']);
    $priority = mysqli_real_escape_string($conn, $_POST['priority']);

    $sql = "INSERT INTO feedback (admin_id, category, subject, message, priority) 
            VALUES ({$_SESSION['admin_id']}, '$category', '$subject', '$feedback_message', '$priority')";

    if (mysqli_query($conn, $sql)) {
        $message = '<div class="alert-success">✓ Feedback submitted successfully! We will review it soon.</div>';
    } else {
        $message = '<div class="alert-error">✗ Error submitting feedback</div>';
    }
}

// Update status
if (isset($_GET['update_status'])) {
    $id = intval($_GET['update_status']);
    $status = mysqli_real_escape_string($conn, $_GET['status']);
    mysqli_query($conn, "UPDATE feedback SET status = '$status' WHERE id = $id");
    header('Location: support.php');
    exit();
}

// Delete feedback
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    mysqli_query($conn, "DELETE FROM feedback WHERE id = $id");
    header('Location: support.php');
    exit();
}

// Get all feedback
$feedback = mysqli_query($conn, "SELECT f.*, a.username 
    FROM feedback f 
    JOIN admins a ON f.admin_id = a.id 
    ORDER BY f.created_at DESC");
?>
<!DOCTYPE html>
<html>

<head>
    <title>Support & Feedback - Medicine Dispenser</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .back-btn {
            background: white;
            color: #2d7a4f;
            padding: 12px 25px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .back-btn:hover {
            background: #2d7a4f;
            color: white;
            transform: translateY(-2px);
        }

        h1 {
            color: #1a5a38;
            font-size: 32px;
            font-weight: 700;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
        }

        .card {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            margin-bottom: 25px;
        }

        .card h2 {
            color: #1a5a38;
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e8f5e9;
        }

        .info-box {
            background: #e8f5e9;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 25px;
            border-left: 4px solid #2d7a4f;
        }

        .info-box h3 {
            color: #1a5a38;
            font-size: 16px;
            margin-bottom: 10px;
        }

        .info-box p {
            color: #555;
            line-height: 1.6;
            font-size: 14px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-group label {
            display: block;
            color: #555;
            font-weight: 600;
            font-size: 13px;
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #fafafa;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #2d7a4f;
            background: white;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            display: inline-block;
            transition: all 0.3s;
        }

        .btn-primary {
            background: #2d7a4f;
            color: white;
        }

        .btn-primary:hover {
            background: #246540;
            transform: translateY(-2px);
        }

        .btn-warning {
            background: #ffc107;
            color: #333;
        }

        .btn-warning:hover {
            background: #e0a800;
        }

        .btn-danger {
            background: #dc3545;
            color: white;
        }

        .btn-danger:hover {
            background: #c82333;
        }

        .btn-sm {
            padding: 8px 16px;
            font-size: 12px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }

        table th,
        table td {
            padding: 16px;
            text-align: left;
            border-bottom: 1px solid #f0f0f0;
        }

        table th {
            background: #f8f9fa;
            font-weight: 700;
            color: #1a5a38;
            text-transform: uppercase;
            font-size: 12px;
            letter-spacing: 0.5px;
        }

        table tr:hover {
            background: #f8fdf9;
        }

        .badge {
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: inline-block;
        }

        .badge.open {
            background: #fff3cd;
            color: #856404;
        }

        .badge.in-progress {
            background: #cfe2ff;
            color: #084298;
        }

        .badge.resolved {
            background: #d4edda;
            color: #155724;
        }

        .badge.closed {
            background: #e2e3e5;
            color: #383d41;
        }

        .badge.low {
            background: #d1ecf1;
            color: #0c5460;
        }

        .badge.medium {
            background: #fff3cd;
            color: #856404;
        }

        .badge.high {
            background: #f8d7da;
            color: #721c24;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid #28a745;
        }

        .alert-error {
            background: #f8d7da;
            color: #721c24;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid #dc3545;
        }

        .contact-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .contact-card {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            text-align: center;
        }

        .contact-card .icon {
            font-size: 32px;
            margin-bottom: 10px;
        }

        .contact-card .label {
            color: #888;
            font-size: 12px;
            text-transform: uppercase;
            margin-bottom: 5px;
        }

        .contact-card .value {
            color: #1a5a38;
            font-weight: 600;
            font-size: 16px;
        }

        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            table {
                font-size: 13px;
            }

            table th,
            table td {
                padding: 10px 8px;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="page-header">
            <h1>💬 Support & Feedback</h1>
            <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
        </div>

        <?php echo $message; ?>

        <div class="card">
            <h2>Need Help?</h2>
            <div class="info-box">
                <h3>📌 How can we assist you?</h3>
                <p>Submit your feedback, bug reports, or feature requests below. Our team will review your submission
                    and get back to you as soon as possible.</p>
            </div>

            <div class="contact-info">
                <div class="contact-card">
                    <div class="icon">📧</div>
                    <div class="label">Email</div>
                    <div class="value">support@medicinevm.ph</div>
                </div>
                <div class="contact-card">
                    <div class="icon">📞</div>
                    <div class="label">Phone</div>
                    <div class="value">+63 123 456 7890</div>
                </div>
                <div class="contact-card">
                    <div class="icon">⏰</div>
                    <div class="label">Support Hours</div>
                    <div class="value">Mon-Fri, 8AM-5PM</div>
                </div>
            </div>
        </div>

        <div class="card">
            <h2>Submit Feedback</h2>
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Category *</label>
                        <select name="category" required>
                            <option value="Bug Report">🐛 Bug Report</option>
                            <option value="Feature Request">✨ Feature Request</option>
                            <option value="General Feedback">💭 General Feedback</option>
                            <option value="Technical Support">🔧 Technical Support</option>
                            <option value="Question">❓ Question</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Priority *</label>
                        <select name="priority" required>
                            <option value="Low">Low</option>
                            <option value="Medium" selected>Medium</option>
                            <option value="High">High</option>
                        </select>
                    </div>
                </div>
                <div class="form-group full-width">
                    <label>Subject *</label>
                    <input type="text" name="subject" placeholder="Brief description of your feedback" required>
                </div>
                <div class="form-group full-width">
                    <label>Message *</label>
                    <textarea name="message" rows="6" placeholder="Please provide detailed information..."
                        required></textarea>
                </div>
                <button type="submit" name="submit_feedback" class="btn btn-primary">Submit Feedback</button>
            </form>
        </div>

        <div class="card">
            <h2>Feedback History</h2>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Category</th>
                        <th>Subject</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Submitted By</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($feedback) > 0): ?>
                        <?php while ($row = mysqli_fetch_assoc($feedback)): ?>
                            <tr>
                                <td><strong>#
                                        <?php echo $row['id']; ?>
                                    </strong></td>
                                <td>
                                    <?php echo $row['category']; ?>
                                </td>
                                <td>
                                    <?php echo $row['subject']; ?>
                                </td>
                                <td><span class="badge <?php echo strtolower($row['priority']); ?>">
                                        <?php echo $row['priority']; ?>
                                    </span></td>
                                <td><span class="badge <?php echo strtolower(str_replace(' ', '-', $row['status'])); ?>">
                                        <?php echo $row['status']; ?>
                                    </span></td>
                                <td>
                                    <?php echo $row['username']; ?>
                                </td>
                                <td>
                                    <?php echo date('M d, Y', strtotime($row['created_at'])); ?>
                                </td>
                                <td>
                                    <?php if ($row['status'] != 'Resolved'): ?>
                                        <a href="?update_status=<?php echo $row['id']; ?>&status=Resolved"
                                            class="btn btn-primary btn-sm">Resolve</a>
                                    <?php endif; ?>
                                    <a href="?delete=<?php echo $row['id']; ?>" class="btn btn-danger btn-sm"
                                        onclick="return confirm('Delete this feedback?')">Delete</a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 40px; color: #999;">
                                No feedback submitted yet
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>

</html>