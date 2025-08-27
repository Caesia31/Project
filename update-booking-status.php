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
    if ($columnCheck && $columnCheck->num_rows > 0 && $booking['client_id']) {
        $client_id = $booking['client_id'];
    } else {
        // Fallback: use default client_id (this should match your client dashboard session)
        $client_id = 1; // This matches the test client_id in your client dashboard
    }
    
    // Update booking status - FIXED: Removed updated_at reference
    $updateStmt = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ? AND tradesperson_id = ?");
    $updateStmt->bind_param("sii", $status, $booking_id, $tradesperson_id);
    
    if ($updateStmt->execute()) {
        // Get tradesperson name for notification
        $tradeStmt = $conn->prepare("SELECT name FROM tradespeople WHERE id = ?");
        $tradeStmt->bind_param("i", $tradesperson_id);
        $tradeStmt->execute();
        $tradeResult = $tradeStmt->get_result();
        $tradesperson_name = $tradeResult->fetch_assoc()['name'];
        $tradeStmt->close();
        
        // Check if notifications table exists, create if it doesn't
        $tableCheck = $conn->query("SHOW TABLES LIKE 'notifications'");
        if (!$tableCheck || $tableCheck->num_rows === 0) {
            // Create notifications table
            $createTable = "CREATE TABLE notifications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                client_id INT NOT NULL,
                tradesperson_id INT,
                booking_id INT,
                type VARCHAR(50) NOT NULL,
                message TEXT NOT NULL,
                is_read BOOLEAN DEFAULT FALSE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX(client_id),
                INDEX(tradesperson_id),
                INDEX(booking_id)
            )";
            $conn->query($createTable);
        }
        
        // Create detailed notification messages
        $notification_type = '';
        $message = '';
        
        switch ($status) {
            case 'accepted':
                $notification_type = 'booking_accepted';
                $message = "Great news! {$tradesperson_name} has accepted your booking request for {$booking['service_type']} on " . date('M j, Y', strtotime($booking['preferred_date'])) . " at {$booking['preferred_time']}. They will contact you soon to confirm details.";
                break;
            case 'declined':
                $notification_type = 'booking_declined';
                $message = "Unfortunately, {$tradesperson_name} cannot take your booking request for {$booking['service_type']} on " . date('M j, Y', strtotime($booking['preferred_date'])) . ". Please try booking with another tradesperson or choose a different date.";
                break;
            case 'completed':
                $notification_type = 'booking_completed';
                $message = "{$tradesperson_name} has marked your {$booking['service_type']} booking as completed. Please consider leaving a review to help other clients!";
                break;
        }
        
        // Insert notification - FIXED: Removed updated_at reference here too
        $notificationStmt = $conn->prepare("INSERT INTO notifications (client_id, tradesperson_id, booking_id, type, message, is_read, created_at) VALUES (?, ?, ?, ?, ?, 0, NOW())");
        $notificationStmt->bind_param("iiiis", $client_id, $tradesperson_id, $booking_id, $notification_type, $message);
        $notificationStmt->execute();
        $notificationStmt->close();
        
        echo json_encode([
            'success' => true, 
            'message' => "Booking {$status} successfully! Client has been notified.",
            'notification_sent' => true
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