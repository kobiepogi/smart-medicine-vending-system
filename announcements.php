<?php
require_once 'config.php';
requireLogin();

$message = '';

// Create uploads directory if not exists
if (!file_exists('uploads')) {
    mkdir('uploads', 0777, true);
    chmod('uploads', 0777);
}

// Function to resize image and convert to JPG
function resizeImage($source, $destination, $width = 1024, $height = 600)
{
    list($orig_width, $orig_height, $type) = getimagesize($source);

    // Create image resource based on type
    switch ($type) {
        case IMAGETYPE_JPEG:
            $image = imagecreatefromjpeg($source);
            break;
        case IMAGETYPE_PNG:
            $image = imagecreatefrompng($source);
            break;
        case IMAGETYPE_GIF:
            $image = imagecreatefromgif($source);
            break;
        case IMAGETYPE_WEBP:
            $image = imagecreatefromwebp($source);
            break;
        default:
            return false;
    }

    // Create new image with target dimensions
    $new_image = imagecreatetruecolor($width, $height);

    // White background for transparency
    $white = imagecolorallocate($new_image, 255, 255, 255);
    imagefill($new_image, 0, 0, $white);

    // Resize image
    imagecopyresampled($new_image, $image, 0, 0, 0, 0, $width, $height, $orig_width, $orig_height);

    // Always save as JPEG with high quality
    imagejpeg($new_image, $destination, 90);

    // Free memory
    imagedestroy($image);
    imagedestroy($new_image);

    return true;
}

// Add announcement
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_announcement'])) {
    $title = mysqli_real_escape_string($conn, $_POST['title']);
    $display_order = intval($_POST['display_order']);

    // Check if file was uploaded
    if (!isset($_FILES['image'])) {
        $message = '<div class="alert-error auto-dismiss">✗ No file uploaded. Please select an image.</div>';
    } elseif ($_FILES['image']['error'] !== 0 && $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        // Detailed error messages
        switch ($_FILES['image']['error']) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $message = '<div class="alert-error auto-dismiss">✗ File is too large. Maximum 2MB allowed.</div>';
                break;
            case UPLOAD_ERR_PARTIAL:
                $message = '<div class="alert-error auto-dismiss">✗ File was only partially uploaded. Please try again.</div>';
                break;
            case UPLOAD_ERR_NO_FILE:
                $message = '<div class="alert-error auto-dismiss">✗ No file selected. Please choose an image.</div>';
                break;
            case UPLOAD_ERR_NO_TMP_DIR:
                $message = '<div class="alert-error auto-dismiss">✗ Server error: Missing temporary folder.</div>';
                break;
            case UPLOAD_ERR_CANT_WRITE:
                $message = '<div class="alert-error auto-dismiss">✗ Server error: Failed to write file to disk.</div>';
                break;
            default:
                $message = '<div class="alert-error auto-dismiss">✗ Upload error (Code: ' . $_FILES['image']['error'] . ').</div>';
        }
    }

    if (empty($message)) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $filename = $_FILES['image']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $filesize = $_FILES['image']['size'];

        // Check file type
        if (!in_array($ext, $allowed)) {
            $message = '<div class="alert-error auto-dismiss">✗ Invalid file type: .' . htmlspecialchars($ext) . '. Only JPG, PNG, GIF, WEBP allowed.</div>';
        }
        // Check file size (max 2MB)
        elseif ($filesize > 2097152) {
            $message = '<div class="alert-error auto-dismiss">✗ File too large (' . round($filesize / 1024 / 1024, 2) . 'MB). Maximum 2MB allowed.</div>';
        }
        // Check if uploads directory is writable
        elseif (!is_writable('uploads')) {
            $message = '<div class="alert-error auto-dismiss">✗ Server error: uploads directory is not writable. Run: sudo chmod 777 /var/www/html/medicine/uploads</div>';
        } else {
            // Generate filename based on display order
            $new_filename = $display_order . '.jpg';
            $upload_path = 'uploads/' . $new_filename;
            $temp_path = $_FILES['image']['tmp_name'];

            // Delete old file with same order if exists
            if (file_exists($upload_path)) {
                unlink($upload_path);
            }

            // Verify temp file exists
            if (!file_exists($temp_path)) {
                $message = '<div class="alert-error auto-dismiss">✗ Temporary file not found. Upload failed.</div>';
            }
            // Resize and save image as JPG
            elseif (resizeImage($temp_path, $upload_path, 1024, 600)) {
                // Verify file was created
                if (file_exists($upload_path)) {
                    chmod($upload_path, 0644);

                    $sql = "INSERT INTO announcements (title, image_path, display_order, created_by) 
                            VALUES ('$title', '$upload_path', $display_order, {$_SESSION['admin_id']})";

                    if (mysqli_query($conn, $sql)) {
                        $message = '<div class="alert-success auto-dismiss">✓ Announcement added successfully! Image saved as ' . htmlspecialchars($new_filename) . '</div>';
                    } else {
                        $message = '<div class="alert-error auto-dismiss">✗ Database error: ' . mysqli_error($conn) . '</div>';
                    }
                } else {
                    $message = '<div class="alert-error auto-dismiss">✗ Image file was not created. Check uploads folder permissions.</div>';
                }
            } else {
                $message = '<div class="alert-error auto-dismiss">✗ Failed to process image. Make sure GD library is enabled.</div>';
            }
        }
    }
}

// Delete announcement
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $result = mysqli_query($conn, "SELECT image_path FROM announcements WHERE id = $id");
    if ($row = mysqli_fetch_assoc($result)) {
        if (file_exists($row['image_path'])) {
            unlink($row['image_path']);
        }
    }
    mysqli_query($conn, "DELETE FROM announcements WHERE id = $id");
    header('Location: announcements.php');
    exit();
}

// Toggle status
if (isset($_GET['toggle'])) {
    $id = intval($_GET['toggle']);
    mysqli_query($conn, "UPDATE announcements SET status = IF(status='Active', 'Inactive', 'Active') WHERE id = $id");
    header('Location: announcements.php');
    exit();
}

// Get all announcements
$announcements = mysqli_query($conn, "SELECT a.*, ad.username as created_by_name 
    FROM announcements a 
    LEFT JOIN admins ad ON a.created_by = ad.id 
    ORDER BY a.display_order, a.created_at DESC");

// Check uploads folder permissions
$uploads_writable = is_writable('uploads');
?>
<!DOCTYPE html>
<html>

<head>
    <title>Announcements - Medicine Dispenser</title>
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

        .form-group {
            margin-bottom: 20px;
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

        .form-group small {
            display: block;
            margin-top: 5px;
            color: #888;
            font-size: 12px;
        }

        .form-group input,
        .form-group select {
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
        .form-group select:focus {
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

        table img {
            max-width: 120px;
            height: auto;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
        }

        table img:hover {
            transform: scale(1.05);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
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

        .badge.active {
            background: #d4edda;
            color: #155724;
        }

        .badge.inactive {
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
            transition: opacity 0.5s ease;
        }

        .alert-error {
            background: #f8d7da;
            color: #721c24;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid #dc3545;
            transition: opacity 0.5s ease;
        }

        .alert-warning {
            background: #fff3cd;
            color: #856404;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid #ffc107;
        }

        .auto-dismiss {
            animation: fadeOut 0.5s ease 4.5s forwards;
        }

        @keyframes fadeOut {
            to {
                opacity: 0;
                transform: translateY(-10px);
            }
        }

        /* Image Preview Modal */
        .image-modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.9);
            animation: fadeIn 0.3s;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }

            to {
                opacity: 1;
            }
        }

        .modal-content {
            margin: auto;
            display: block;
            max-width: 90%;
            max-height: 90%;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            border-radius: 8px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
        }

        .close-modal {
            position: absolute;
            top: 20px;
            right: 35px;
            color: white;
            font-size: 40px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
            z-index: 1001;
        }

        .close-modal:hover {
            color: #2d7a4f;
        }

        .modal-caption {
            position: absolute;
            bottom: 20px;
            left: 50%;
            transform: translateX(-50%);
            color: white;
            font-size: 18px;
            background: rgba(0, 0, 0, 0.7);
            padding: 10px 20px;
            border-radius: 8px;
        }

        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }

            table {
                font-size: 13px;
            }

            table th,
            table td {
                padding: 10px 8px;
            }

            table img {
                max-width: 80px;
            }

            .close-modal {
                top: 10px;
                right: 15px;
                font-size: 30px;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="page-header">
            <h1>📢 Announcements Management</h1>
            <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
        </div>

        <?php if (!$uploads_writable): ?>
            <div class="alert-warning">
                ⚠️ <strong>Warning:</strong> Uploads folder is not writable.
                Run this command: <code>sudo chmod 777 /var/www/html/medicine/uploads</code>
            </div>
        <?php endif; ?>

        <?php echo $message; ?>

        <div class="card">
            <h2>Add New Announcement</h2>
            <form method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <label>Title</label>
                    <input type="text" name="title" placeholder="Optional title for reference">
                </div>
                <div class="form-group">
                    <label>Display Order (Filename) *</label>
                    <input type="number" name="display_order" value="1" min="1" required>
                    <small>Image will be saved as [order].jpg (e.g., 1.jpg, 2.jpg). Lower numbers display first.</small>
                </div>
                <div class="form-group">
                    <label>Image *</label>
                    <input type="file" name="image" accept="image/*" required>
                    <small>Max size: 2MB. Will be resized to 1024x600 and converted to JPG. Formats: JPG, PNG, GIF,
                        WEBP</small>
                </div>
                <button type="submit" name="add_announcement" class="btn btn-primary">Add Announcement</button>
            </form>
        </div>

        <div class="card">
            <h2>Active Announcements</h2>
            <table>
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Preview</th>
                        <th>Filename</th>
                        <th>Title</th>
                        <th>Status</th>
                        <th>Created By</th>
                        <th>Created Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = mysqli_fetch_assoc($announcements)): ?>
                        <tr>
                            <td><?php echo $row['display_order']; ?></td>
                            <td>
                                <img src="<?php echo $row['image_path']; ?>" alt="Preview"
                                    onclick="openModal('<?php echo $row['image_path']; ?>', '<?php echo addslashes($row['title']); ?>')">
                            </td>
                            <td><strong><?php echo basename($row['image_path']); ?></strong></td>
                            <td><?php echo $row['title'] ? $row['title'] : '(No title)'; ?></td>
                            <td><span
                                    class="badge <?php echo strtolower($row['status']); ?>"><?php echo $row['status']; ?></span>
                            </td>
                            <td><?php echo $row['created_by_name']; ?></td>
                            <td><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                            <td>
                                <a href="?toggle=<?php echo $row['id']; ?>" class="btn btn-warning btn-sm">
                                    <?php echo $row['status'] == 'Active' ? 'Deactivate' : 'Activate'; ?>
                                </a>
                                <a href="?delete=<?php echo $row['id']; ?>" class="btn btn-danger btn-sm"
                                    onclick="return confirm('Delete this announcement?')">Delete</a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Image Preview Modal -->
    <div id="imageModal" class="image-modal" onclick="closeModal()">
        <span class="close-modal" onclick="closeModal()">&times;</span>
        <img class="modal-content" id="modalImage">
        <div class="modal-caption" id="modalCaption"></div>
    </div>

    <script>
        // Auto-dismiss alerts after 5 seconds
        setTimeout(function () {
            const alerts = document.querySelectorAll('.auto-dismiss');
            alerts.forEach(function (alert) {
                alert.addEventListener('animationend', function () {
                    alert.remove();
                });
            });
        }, 100);

        function openModal(imageSrc, title) {
            const modal = document.getElementById('imageModal');
            const modalImg = document.getElementById('modalImage');
            const caption = document.getElementById('modalCaption');

            modal.style.display = 'block';
            modalImg.src = imageSrc;
            caption.innerHTML = title || 'Announcement Preview (1024x600)';
        }

        function closeModal() {
            document.getElementById('imageModal').style.display = 'none';
        }

        // Close modal on Escape key
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeModal();
            }
        });
    </script>
</body>

</html>