<?php
require_once 'config.php';
requireLogin();

if (!isset($_GET['id'])) {
    header('Location: users.php');
    exit();
}

$id = intval($_GET['id']);
$result = mysqli_query($conn, "SELECT * FROM users WHERE id = $id");
$user = mysqli_fetch_assoc($result);

if (!$user) {
    header('Location: users.php');
    exit();
}

// Include QR Code library
require_once 'phpqrcode/qrlib.php';

// Create QR code directory if not exists
if (!file_exists('qrcodes')) {
    mkdir('qrcodes', 0777, true);
}

// Generate QR code
$qr_file = 'qrcodes/' . $user['unique_id'] . '.png';
QRcode::png($user['unique_id'], $qr_file, QR_ECLEVEL_L, 10);
?>
<!DOCTYPE html>
<html>

<head>
    <title>Print QR Code - <?php echo $user['name']; ?></title>
    <meta charset="UTF-8">
    <style>
        @media print {
            .no-print {
                display: none;
            }
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            text-align: center;
            padding: 50px;
            background: #f5f5f5;
        }

        .qr-container {
            background: white;
            border: 3px solid #667eea;
            padding: 40px;
            display: inline-block;
            margin: 20px auto;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        }

        .qr-container img {
            display: block;
            margin: 20px auto;
            border: 2px solid #e2e8f0;
            padding: 15px;
            background: white;
            border-radius: 10px;
        }

        h2 {
            margin-bottom: 15px;
            color: #2d3748;
            font-size: 28px;
        }

        .info {
            margin: 25px 0;
            font-size: 18px;
            line-height: 1.8;
            color: #4a5568;
        }

        .info strong {
            color: #2d3748;
        }

        .btn {
            padding: 15px 35px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            font-size: 16px;
            cursor: pointer;
            margin: 10px;
            text-decoration: none;
            display: inline-block;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.5);
        }

        .btn.back {
            background: linear-gradient(135deg, #718096 0%, #4a5568 100%);
            box-shadow: 0 4px 15px rgba(74, 85, 104, 0.4);
        }

        .btn.back:hover {
            box-shadow: 0 6px 20px rgba(74, 85, 104, 0.5);
        }

        .footer {
            margin-top: 30px;
            color: #718096;
            font-size: 14px;
        }
    </style>
</head>

<body>
    <div class="no-print">
        <button onclick="window.print()" class="btn">🖨️ Print QR Code</button>
        <a href="users.php" class="btn back">← Back to Users</a>
    </div>

    <div class="qr-container">
        <h2>💊 Medicine Dispenser</h2>
        <div class="info">
            <strong>Name:</strong> <?php echo $user['name']; ?><br>
            <strong>User ID:</strong> <?php echo $user['unique_id']; ?><br>
            <strong>Age:</strong> <?php echo $user['age']; ?> years old
        </div>
        <img src="<?php echo $qr_file; ?>" alt="QR Code">
        <div class="footer">
            Scan this QR code at the medicine dispenser kiosk
        </div>
    </div>
</body>

</html>