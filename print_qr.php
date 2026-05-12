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
?>
<!DOCTYPE html>
<html>
<head>
    <title>Print QR Code - <?php echo $user['name']; ?></title>
    <meta charset="UTF-8">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            text-align: center;
            padding: 30px;
            background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
        }

        .qr-container {
            background: white;
            border: 4px solid #2d7a4f;
            padding: 30px;
            display: inline-block;
            margin: 20px auto;
            border-radius: 16px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
        }

        .logo {
            width: 52px; height: 52px;
            background: #2d7a4f; border-radius: 12px;
            display: inline-flex; align-items: center; justify-content: center;
            color: white; font-size: 28px; margin-bottom: 10px;
        }

        h2 { color: #1a5a38; font-size: 26px; font-weight: 700; margin-bottom: 4px; }
        .subtitle { color: #666; font-size: 12px; text-transform: uppercase; letter-spacing: 1px; }

        .info {
            margin: 18px 0; padding: 18px;
            background: #f8f9fa; border-radius: 10px;
            font-size: 14px; line-height: 1.9; color: #555;
        }
        .info strong { color: #1a5a38; font-weight: 700; }

        .qr-container img {
            display: block; margin: 16px auto;
            border: 3px solid #e8f5e9; padding: 12px;
            background: white; border-radius: 10px;
        }

        .footer {
            margin-top: 16px; color: #888; font-size: 13px;
            padding: 14px; background: #f8f9fa; border-radius: 8px;
        }

        .btn {
            padding: 12px 28px; background: #2d7a4f; color: white;
            border: none; font-size: 15px; cursor: pointer; margin: 8px;
            text-decoration: none; display: inline-block; border-radius: 8px;
            font-weight: 600; transition: all 0.3s;
            box-shadow: 0 4px 15px rgba(45,122,79,0.3);
        }
        .btn:hover { background: #246540; transform: translateY(-2px); }
        .btn.back {
            background: white; color: #2d7a4f;
            border: 2px solid #2d7a4f; box-shadow: none;
        }
        .btn.back:hover { background: #f8f9fa; }

        @media print {
            * { margin: 0; padding: 0; box-sizing: border-box; }
            html, body {
                height: auto;
                overflow: visible;
                background: white;
                padding: 0;
            }
            .no-print { display: none; }
            .qr-container {
                box-shadow: none;
                border: 3px solid #2d7a4f;
                padding: 24px;
                margin: 0 auto;
                page-break-inside: avoid;
                page-break-after: avoid;
            }
            .info { margin: 14px 0; padding: 14px; }
            .footer { margin-top: 14px; padding: 12px; }
            .qr-container img { margin: 14px auto; padding: 10px; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button onclick="window.print()" class="btn">🖨️ Print QR Code</button>
        <a href="users.php" class="btn back">← Back to Users</a>
        <br><br>
    </div>

    <div class="qr-container">
        <div class="header">
            <div class="logo">🏥</div>
            <h2>Medicine Dispenser</h2>
            <p class="subtitle">Pasong Camachile 1, General Trias, Cavite</p>
        </div>

        <div class="info">
            <strong>Name:</strong> <?php echo htmlspecialchars($user['name']); ?><br>
            <strong>User ID:</strong> <?php echo $user['unique_id']; ?><br>
            <strong>Age:</strong> <?php echo $user['age']; ?> years old<br>
            <strong>Gender:</strong> <?php echo $user['gender']; ?>
        </div>

        <img src="https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=<?php echo urlencode($user['unique_id']); ?>" alt="QR Code">

        <div class="footer">
            <strong>Instructions:</strong><br>
            Scan this QR code at the medicine dispenser kiosk<br>
            to access your medicines
        </div>
    </div>
</body>
</html>