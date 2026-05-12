<?php
require_once 'config.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = mysqli_real_escape_string($conn, $_POST['username']);
    $password = $_POST['password'];

    $sql = "SELECT * FROM admins WHERE username = '$username'";
    $result = mysqli_query($conn, $sql);

    if ($row = mysqli_fetch_assoc($result)) {
        if (password_verify($password, $row['password'])) {
            $_SESSION['admin_id'] = $row['id'];
            $_SESSION['admin_username'] = $row['username'];
            header('Location: dashboard.php');
            exit();
        } else {
            $error = 'Invalid username or password';
        }
    } else {
        $error = 'Invalid username or password';
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Medicine Vending - Pasong Camachile 1</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Slideshow Background */
        .slideshow-background {
            position: fixed; top: 0; left: 0;
            width: 100%; height: 100%; z-index: -1;
        }
        .slideshow {
            width: 400%; height: 100%;
            display: flex; animation: slide 20s infinite;
        }
        @keyframes slide {
            0%   { transform: translateX(0); }
            20%  { transform: translateX(0); }
            25%  { transform: translateX(-25%); }
            45%  { transform: translateX(-25%); }
            50%  { transform: translateX(-50%); }
            70%  { transform: translateX(-50%); }
            75%  { transform: translateX(-75%); }
            95%  { transform: translateX(-75%); }
            100% { transform: translateX(0); }
        }
        .slideshow img { width: 25%; height: 100%; object-fit: cover; }

        /* Dark overlay for readability */
        .overlay {
            position: fixed; top: 0; left: 0;
            width: 100%; height: 100%; z-index: 0;
            background: rgba(0, 0, 0, 0.45);
        }

        /* Header */
        .header {
            position: relative; z-index: 1;
            padding: 20px 50px;
            display: flex; justify-content: space-between; align-items: center;
            background: rgba(0,0,0,0.25);
            backdrop-filter: blur(6px);
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .logo-section {
            display: flex; align-items: center; gap: 12px;
        }
        .logo-icon {
            width: 44px; height: 44px;
            background: #2d7a4f; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 24px;
        }
        .logo-text h1 { font-size: 20px; color: white; font-weight: 700; }
        .logo-text p  { font-size: 11px; color: rgba(255,255,255,0.7); letter-spacing: 0.5px; margin-top: 1px; }

        .header-badge {
            background: rgba(255,255,255,0.15);
            border: 1px solid rgba(255,255,255,0.25);
            color: white; padding: 7px 16px; border-radius: 20px;
            font-size: 13px; font-weight: 600;
            backdrop-filter: blur(4px);
        }

        /* Main */
        .main {
            flex: 1; position: relative; z-index: 1;
            display: flex; align-items: center; justify-content: center;
            padding: 40px 20px;
            gap: 80px;
        }

        /* Left text */
        .left-section { color: white; max-width: 420px; }
        .left-section h2 {
            font-size: 48px; font-weight: 700; line-height: 1.2;
            margin-bottom: 16px;
            text-shadow: 0 2px 12px rgba(0,0,0,0.4);
        }
        .left-section h2 span { color: #6ee09e; }
        .left-section p {
            font-size: 16px; line-height: 1.7;
            color: rgba(255,255,255,0.85);
            margin-bottom: 28px;
        }
        .trust-badges { display: flex; gap: 10px; flex-wrap: wrap; }
        .badge {
            background: rgba(255,255,255,0.15);
            border: 1px solid rgba(255,255,255,0.25);
            backdrop-filter: blur(4px);
            padding: 8px 16px; border-radius: 20px;
            font-size: 13px; color: white; font-weight: 500;
        }

        /* Login Card */
        .login-card {
            background: rgba(255,255,255,0.97);
            padding: 40px 36px; border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            width: 380px; flex-shrink: 0;
        }
        .login-card h3 { font-size: 24px; color: #1a5a38; font-weight: 700; margin-bottom: 4px; }
        .login-card .subtitle { color: #999; font-size: 13px; margin-bottom: 28px; }

        .form-group { margin-bottom: 20px; }
        .form-group label {
            display: block; margin-bottom: 7px; color: #555;
            font-weight: 600; font-size: 11px;
            text-transform: uppercase; letter-spacing: 0.5px;
        }
        .input-wrapper { position: relative; }
        .input-icon {
            position: absolute; left: 13px; top: 50%;
            transform: translateY(-50%); color: #bbb; font-size: 16px;
        }
        .toggle-password {
            position: absolute; right: 13px; top: 50%;
            transform: translateY(-50%);
            cursor: pointer; font-size: 16px; color: #bbb;
            user-select: none; transition: color 0.2s;
        }
        .toggle-password:hover { color: #2d7a4f; }

        input[type="text"], input[type="password"] {
            width: 100%; padding: 12px 42px;
            border: 1.5px solid #e0e0e0; border-radius: 8px;
            font-size: 14px; background: #fafafa;
            transition: all 0.25s;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        input[type="text"]:focus, input[type="password"]:focus {
            outline: none; border-color: #2d7a4f; background: white;
            box-shadow: 0 0 0 3px rgba(45,122,79,0.08);
        }

        .submit-btn {
            width: 100%; padding: 13px;
            background: #2d7a4f; color: white;
            border: none; border-radius: 8px;
            font-size: 15px; font-weight: 600;
            cursor: pointer; transition: all 0.25s; margin-top: 6px;
        }
        .submit-btn:hover {
            background: #246540; transform: translateY(-1px);
            box-shadow: 0 4px 14px rgba(45,122,79,0.35);
        }

        .error {
            background: #fee; color: #c33;
            padding: 11px 14px; border-radius: 8px;
            margin-bottom: 18px; font-size: 13px;
            border-left: 3px solid #c33;
        }

        /* Footer */
        .footer {
            position: relative; z-index: 1;
            text-align: center; padding: 16px;
            color: rgba(255,255,255,0.6); font-size: 12px;
            background: rgba(0,0,0,0.25);
            border-top: 1px solid rgba(255,255,255,0.1);
        }

        @media (max-width: 900px) {
            .left-section { display: none; }
            .main { justify-content: center; }
        }
        @media (max-width: 480px) {
            .login-card { width: 100%; padding: 30px 24px; }
            .header { padding: 16px 20px; }
        }
    </style>
</head>
<body>

    <!-- Slideshow Background -->
    <div class="slideshow-background">
        <div class="slideshow">
            <img src="images/1.jpg" alt="Slide 1">
            <img src="images/2.jpg" alt="Slide 2">
            <img src="images/3.jpg" alt="Slide 3">
            <img src="images/4.jpg" alt="Slide 4">
        </div>
    </div>
    <div class="overlay"></div>

    <!-- Header -->
    <div class="header">
        <div class="logo-section">
            <div class="logo-icon">🏥</div>
            <div class="logo-text">
                <h1>Medicine Vending</h1>
                <p>Pasong Camachile 1, General Trias, Cavite</p>
            </div>
        </div>
        <div class="header-badge">🔒 Admin Portal</div>
    </div>

    <!-- Main -->
    <div class="main">
        <div class="left-section">
            <h2>Healthcare<br><span>Reimagined</span></h2>
            <p>Secure, automated, and accessible medicine dispensing for the community of Pasong Camachile 1, General Trias, Cavite.</p>
            <div class="trust-badges">
                <div class="badge">🔒 Secure</div>
                <div class="badge">✓ Trusted by 500+ Residents</div>
                <div class="badge">💊 Automated</div>
            </div>
        </div>

        <div class="login-card">
            <h3>Admin Login</h3>
            <p class="subtitle">Access the control panel</p>

            <?php if ($error): ?>
                <div class="error"><?php echo $error; ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-group">
                    <label>Username</label>
                    <div class="input-wrapper">
                        <span class="input-icon">👤</span>
                        <input type="text" name="username" placeholder="Enter username" required autofocus>
                    </div>
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <div class="input-wrapper">
                        <span class="input-icon">🔒</span>
                        <input type="password" name="password" id="password" placeholder="••••••••" required>
                        <span class="toggle-password" onclick="togglePassword()">👁️</span>
                    </div>
                </div>
                <button type="submit" class="submit-btn">Log In →</button>
            </form>
        </div>
    </div>

    <!-- Footer -->
    <div class="footer">
        © 2025 Pasong Camachile 1 Medicine Vending Machine · General Trias, Cavite
    </div>

    <script>
        function togglePassword() {
            const input = document.getElementById('password');
            const icon  = document.querySelector('.toggle-password');
            if (input.type === 'password') {
                input.type = 'text'; icon.textContent = '👁️‍🗨️';
            } else {
                input.type = 'password'; icon.textContent = '👁️';
            }
        }
    </script>
</body>
</html>