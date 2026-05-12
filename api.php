<?php
header('Content-Type: application/json');
require_once 'config.php';

$action = $_GET['action'] ?? '';

try {
    if ($action === 'get_settings') {
        $result = mysqli_query($conn, "SELECT setting_name, setting_value FROM settings");
        $settings = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $settings[$row['setting_name']] = $row['setting_value'];
        }
        echo json_encode(['success' => true, 'settings' => $settings]);

    } elseif ($action === 'get_announcements') {
        $result = mysqli_query($conn, "SELECT * FROM announcements WHERE status = 'Active' ORDER BY display_order ASC, created_at DESC");
        $announcements = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $announcements[] = $row;
        }
        echo json_encode(['success' => true, 'announcements' => $announcements]);

    } elseif ($action === 'verify_user') {
        $unique_id = mysqli_real_escape_string($conn, $_POST['unique_id'] ?? '');

        if (empty($unique_id)) {
            echo json_encode(['success' => false, 'message' => 'QR code invalid']);
            exit;
        }

        $result = mysqli_query($conn, "SELECT * FROM users WHERE unique_id = '$unique_id' AND status = 'Active'");
        $user = mysqli_fetch_assoc($result);

        if (!$user) {
            echo json_encode(['success' => false, 'message' => 'User not found or inactive']);
            exit;
        }

        $result = mysqli_query($conn, "SELECT setting_value FROM settings WHERE setting_name = 'monthly_transaction_limit'");
        $row = mysqli_fetch_assoc($result);
        $monthly_limit = (int)($row['setting_value'] ?? 3);

        $user_id = $user['id'];
        $result = mysqli_query($conn, "
            SELECT COUNT(*) as count FROM transactions
            WHERE user_id = $user_id
            AND MONTH(transaction_date) = MONTH(CURRENT_DATE())
            AND YEAR(transaction_date) = YEAR(CURRENT_DATE())
        ");
        $row = mysqli_fetch_assoc($result);
        $month_transactions = (int)$row['count'];
        $can_transact = $month_transactions < $monthly_limit;

        echo json_encode([
            'success' => true,
            'user' => [
                'id'                 => $user['id'],
                'name'               => $user['name'],
                'unique_id'          => $user['unique_id'],
                'monthly_limit'      => $monthly_limit,
                'month_transactions' => $month_transactions,
                'can_transact'       => $can_transact
            ]
        ]);

    } elseif ($action === 'get_medicines') {
        $result = mysqli_query($conn, "SELECT * FROM medicines WHERE quantity > 0 AND status = 'Available' AND (expiry_date IS NULL OR expiry_date > CURDATE()) ORDER BY slot_number ASC");
        $medicines = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $medicines[] = $row;
        }
        echo json_encode(['success' => true, 'medicines' => $medicines]);

    } elseif ($action === 'dispense') {
        $user_id     = (int)($_POST['user_id']     ?? 0);
        $medicine_id = (int)($_POST['medicine_id'] ?? 0);
        $quantity    = (int)($_POST['quantity']    ?? 1);

        if (empty($user_id) || empty($medicine_id)) {
            echo json_encode(['success' => false, 'message' => 'Missing parameters']);
            exit;
        }

        $med_result = mysqli_query($conn, "SELECT * FROM medicines WHERE id = $medicine_id AND quantity >= $quantity");
        $medicine = mysqli_fetch_assoc($med_result);

        if (!$medicine) {
            echo json_encode(['success' => false, 'message' => 'Insufficient stock']);
            exit;
        }

        mysqli_begin_transaction($conn);

        try {
            mysqli_query($conn, "
                INSERT INTO transactions (user_id, medicine_id, quantity_dispensed, transaction_date, status)
                VALUES ($user_id, $medicine_id, $quantity, NOW(), 'Success')
            ");

            mysqli_query($conn, "UPDATE medicines SET quantity = quantity - $quantity WHERE id = $medicine_id");

            mysqli_commit($conn);

            // Use global low_stock_threshold
            $t = mysqli_fetch_assoc(mysqli_query($conn, "SELECT setting_value FROM settings WHERE setting_name = 'low_stock_threshold'"));
            $threshold = (int)($t['setting_value'] ?? 10);

            $med = mysqli_fetch_assoc(mysqli_query($conn, "SELECT quantity, name, expiry_date FROM medicines WHERE id = $medicine_id"));

            if ($med['quantity'] <= 0) {
                $existing = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM alerts WHERE medicine_id = $medicine_id AND alert_type = 'Empty Stock' AND status = 'Unread'"));
                if (!$existing) {
                    mysqli_query($conn, "INSERT INTO alerts (alert_type, medicine_id, message) VALUES ('Empty Stock', $medicine_id, 'Medicine {$med['name']} is now empty.')");
                }
            } elseif ($med['quantity'] <= $threshold) {
                $existing = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM alerts WHERE medicine_id = $medicine_id AND alert_type = 'Low Stock' AND status = 'Unread'"));
                if (!$existing) {
                    mysqli_query($conn, "INSERT INTO alerts (alert_type, medicine_id, message) VALUES ('Low Stock', $medicine_id, 'Medicine {$med['name']} is running low. Current stock: {$med['quantity']} (threshold: $threshold)')");
                }
            }
            if (!empty($med['expiry_date']) && $med['expiry_date'] <= date('Y-m-d')) {
                $existing = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM alerts WHERE medicine_id = $medicine_id AND alert_type = 'Expired' AND status = 'Unread'"));
                if (!$existing) {
                    mysqli_query($conn, "INSERT INTO alerts (alert_type, medicine_id, message) VALUES ('Expired', $medicine_id, 'Medicine {$med['name']} has expired ({$med['expiry_date']}). Remove from dispenser immediately.')");
                }
            }

            echo json_encode(['success' => true, 'message' => 'Medicine dispensed successfully']);

        } catch (Exception $e) {
            mysqli_rollback($conn);
            echo json_encode(['success' => false, 'message' => 'Dispensing failed: ' . $e->getMessage()]);
        }

    } elseif ($action === 'update_setting') {
        $setting_name  = mysqli_real_escape_string($conn, $_POST['setting_name']  ?? '');
        $setting_value = mysqli_real_escape_string($conn, $_POST['setting_value'] ?? '');

        if (empty($setting_name)) {
            echo json_encode(['success' => false, 'message' => 'Setting name required']);
            exit;
        }

        mysqli_query($conn, "UPDATE settings SET setting_value = '$setting_value' WHERE setting_name = '$setting_name'");
        echo json_encode(['success' => true, 'message' => 'Setting updated successfully']);

    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
?>
