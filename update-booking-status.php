<?php
session_start();
header('Content-Type: application/json');

// Check if tradesperson is logged in
if (!isset($_SESSION['tradesperson_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit();
}

$tradesperson_id = $_SESSION['tradesperson_id'];

// Database connection
$host = "localhost";
$user = "root";
$password = "";
$dbname = "project1";

$conn = new mysqli($host, $user, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit();
}

// Get POST data
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data || !isset($data['booking_id']) || !isset($data['status'])) {
    echo json_encode(['success' => false, 'message' => 'Missing required data']);
    exit();
}

$booking_id = (int)$data['booking_id'];
$status = $data['status'];

// Validate status
if (!in_array($status, ['accepted', 'declined', 'completed'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid status']);
    exit();
}

try {
    // First, verify that this booking belongs to the logged-in tradesperson and get all booking details
    $checkStmt = $conn->prepare("SELECT * FROM bookings WHERE id = ? AND tradesperson_id = ?");
    $checkStmt->bind_param("ii", $booking_id, $tradesperson_id);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Booking not found or access denied']);
        exit();
    }
    
    $booking = $checkResult->fetch_assoc();
    $checkStmt->close();
    
    // Get client_id - handle both scenarios (with and without client_id column)
    $client_id = null;
    $columnCheck = $conn->query("SHOW COLUMNS FROM bookings LIKE 'client_id'");
    if ($columnCheck && $columnCheck->num_rows > 0 && !empty($booking['client_id'])) {
        $client_id = $booking['client_id'];
    } else {
        // Fallback: Try to find client by name or use default
        if (!empty($booking['client_name'])) {
            $clientStmt = $conn->prepare("SELECT id FROM clients WHERE name = ? LIMIT 1");
            $clientStmt->bind_param("s", $booking['client_name']);
            $clientStmt->execute();
            $clientResult = $clientStmt->get_result();
            if ($clientResult->num_rows > 0) {
                $client_id = $clientResult->fetch_assoc()['id'];
            }
            $clientStmt->close();
        }
        // Final fallback: use ID from session or default
        if (!$client_id) {
            $client_id = 1; // This should match your client dashboard session
        }
    }
    
    // Get tradesperson name and contact info for notification
    $tradeStmt = $conn->prepare("SELECT name, phone, email FROM tradespeople WHERE id = ?");
    $tradeStmt->bind_param("i", $tradesperson_id);
    $tradeStmt->execute();
    $tradeResult = $tradeStmt->get_result();
    $tradesperson_info = $tradeResult->fetch_assoc();
    $tradeStmt->close();
    
    if (!$tradesperson_info) {
        echo json_encode(['success' => false, 'message' => 'Tradesperson information not found']);
        exit();
    }
    
    // Update booking status
    $updateStmt = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ? AND tradesperson_id = ?");
    $updateStmt->bind_param("sii", $status, $booking_id, $tradesperson_id);
    
    if ($updateStmt->execute()) {
        // Check if notifications table exists, create if it doesn't
        $tableCheck = $conn->query("SHOW TABLES LIKE 'notifications'");
        if (!$tableCheck || $tableCheck->num_rows === 0) {
            // Create notifications table with proper structure
            $createTable = "CREATE TABLE notifications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                client_id INT NOT NULL,
                tradesperson_id INT,
                booking_id INT,
                type VARCHAR(50) NOT NULL,
                message TEXT NOT NULL,
                tradesperson_name VARCHAR(255),
                tradesperson_phone VARCHAR(20),
                tradesperson_email VARCHAR(255),
                is_read BOOLEAN DEFAULT FALSE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX(client_id),
                INDEX(tradesperson_id),
                INDEX(booking_id)
            )";
            $conn->query($createTable);
        } else {
            // Check if contact info columns exist, add them if they don't
            $columns = ['tradesperson_name', 'tradesperson_phone', 'tradesperson_email'];
            foreach ($columns as $column) {
                $columnCheck = $conn->query("SHOW COLUMNS FROM notifications LIKE '{$column}'");
                if (!$columnCheck || $columnCheck->num_rows === 0) {
                    $dataType = ($column === 'tradesperson_name' || $column === 'tradesperson_email') ? 'VARCHAR(255)' : 'VARCHAR(20)';
                    $conn->query("ALTER TABLE notifications ADD COLUMN {$column} {$dataType}");
                }
            }
        }
        
        // Create detailed notification messages
        $notification_type = '';
        $message = '';
        
        switch ($status) {
            case 'accepted':
                $notification_type = 'booking_accepted';
                $message = "Great news! {$tradesperson_info['name']} has accepted your booking request for {$booking['service_type']} on " . date('M j, Y', strtotime($booking['preferred_date'])) . " at {$booking['preferred_time']}. You can contact them using the details below to confirm arrangements.";
                break;
            case 'declined':
                $notification_type = 'booking_declined';
                $message = "Unfortunately, {$tradesperson_info['name']} cannot take your booking request for {$booking['service_type']} on " . date('M j, Y', strtotime($booking['preferred_date'])) . ". Please try booking with another tradesperson or choose a different date.";
                break;
            case 'completed':
                $notification_type = 'booking_completed';
                $message = "{$tradesperson_info['name']} has marked your {$booking['service_type']} booking as completed. Please consider leaving a review to help other clients!";
                break;
        }
        
        // Insert notification with tradesperson contact info
        $notificationStmt = $conn->prepare("INSERT INTO notifications (client_id, tradesperson_id, booking_id, type, message, tradesperson_name, tradesperson_phone, tradesperson_email, is_read, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, NOW())");
        $notificationStmt->bind_param("iiisssss", 
            $client_id, 
            $tradesperson_id, 
            $booking_id, 
            $notification_type, 
            $message, 
            $tradesperson_info['name'],
            $tradesperson_info['phone'],
            $tradesperson_info['email']
        );
        
        if ($notificationStmt->execute()) {
            $notification_success = true;
        } else {
            $notification_success = false;
            error_log("Failed to insert notification: " . $notificationStmt->error);
        }
        $notificationStmt->close();
        
        echo json_encode([
            'success' => true, 
            'message' => "Booking {$status} successfully!" . ($notification_success ? " Client has been notified." : " (Notification may not have been sent)"),
            'notification_sent' => $notification_success,
            'client_id' => $client_id,
            'tradesperson_info' => [
                'name' => $tradesperson_info['name'],
                'phone' => $tradesperson_info['phone'],
                'email' => $tradesperson_info['email']
            ]
        ]);
        
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update booking status']);
    }
    
    $updateStmt->close();
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}

$conn->close();
?>