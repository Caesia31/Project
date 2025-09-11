<?php
session_start();

// Check if client is logged in, redirect to login if not
if (!isset($_SESSION['client_id']) || $_SESSION['user_type'] !== 'client') {
    header("Location: client-login.php");
    exit();
}

$client_id = $_SESSION['client_id'];

// Database connection
$host = "localhost";
$user = "root";
$password = "";
$dbname = "project1";

$conn = new mysqli($host, $user, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Handle rating & review submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['tradesperson_id']) && isset($_POST['rating'])) {
    $tid = intval($_POST['tradesperson_id']);
    $rating = intval($_POST['rating']);
    $review = trim($_POST['review']);

    $stmt = $conn->prepare("INSERT INTO reviews (tradesperson_id, rating, review) VALUES (?, ?, ?)");
    $stmt->bind_param("iis", $tid, $rating, $review);
    $stmt->execute();
    $stmt->close();
}

// Handle mark notification as read
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['mark_read'])) {
    $notification_id = intval($_POST['notification_id']);
    
    // Check if notifications table exists
    $tableCheck = $conn->query("SHOW TABLES LIKE 'notifications'");
    if ($tableCheck && $tableCheck->num_rows > 0) {
        $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND client_id = ?");
        $stmt->bind_param("ii", $notification_id, $client_id);
        $stmt->execute();
        $stmt->close();
    }
}

// Handle task application acceptance
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['accept_application'])) {
    $application_id = intval($_POST['application_id']);
    
    // Update application status to accepted
    $stmt = $conn->prepare("UPDATE task_applications SET status = 'accepted' WHERE id = ?");
    $stmt->bind_param("i", $application_id);
    $stmt->execute();
    $stmt->close();
    
    // Update task status to assigned
    $stmt = $conn->prepare("
        UPDATE tasks t 
        JOIN task_applications ta ON t.id = ta.task_id 
        SET t.status = 'assigned', t.selected_tradesperson_id = ta.tradesperson_id 
        WHERE ta.id = ?
    ");
    $stmt->bind_param("i", $application_id);
    $stmt->execute();
    $stmt->close();
    
    // Create notification for tradesperson
    $stmt = $conn->prepare("
        INSERT INTO notifications (tradesperson_id, client_id, type, message, created_at) 
        SELECT ta.tradesperson_id, ?, 'application_accepted', 
               CONCAT('Your application for \"', t.title, '\" has been accepted!'), NOW()
        FROM task_applications ta 
        JOIN tasks t ON ta.task_id = t.id 
        WHERE ta.id = ?
    ");
    $stmt->bind_param("ii", $client_id, $application_id);
    $stmt->execute();
    $stmt->close();
}

// Handle task application decline
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['decline_application'])) {
    $application_id = intval($_POST['application_id']);

    // Update application status to declined
    $stmt = $conn->prepare("UPDATE task_applications SET status = 'declined' WHERE id = ?");
    $stmt->bind_param("i", $application_id);
    $stmt->execute();
    $stmt->close();

    // Create notification for tradesperson
    $stmt = $conn->prepare("
        INSERT INTO notifications (tradesperson_id, client_id, type, message, created_at)
        SELECT ta.tradesperson_id, ?, 'application_declined',
               CONCAT('Unfortunately, your application for \"', t.title, '\" has been declined.'), NOW()
        FROM task_applications ta
        JOIN tasks t ON ta.task_id = t.id
        WHERE ta.id = ?
    ");
    $stmt->bind_param("ii", $client_id, $application_id);
    $stmt->execute();
    $stmt->close();
}

// Get client notifications with proper tradesperson contact info
$notifications = [];
$tableCheck = $conn->query("SHOW TABLES LIKE 'notifications'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    $notificationStmt = $conn->prepare("
        SELECT n.*, 
               t.name as tradesperson_name, 
               t.phone as tradesperson_phone, 
               t.email as tradesperson_email,
               c.name as client_name,
               c.phone as client_phone,
               c.email as client_email
        FROM notifications n 
        LEFT JOIN tradespeople t ON n.tradesperson_id = t.id 
        LEFT JOIN clients c ON n.client_id = c.id
        WHERE n.client_id = ? 
        ORDER BY n.created_at DESC 
        LIMIT 10
    ");
    $notificationStmt->bind_param("i", $client_id);
    $notificationStmt->execute();
    $notificationResult = $notificationStmt->get_result();
    while ($row = $notificationResult->fetch_assoc()) {
        $notifications[] = $row;
    }
    $notificationStmt->close();
}

// Get pending task applications for client's tasks
$taskApplications = [];
$applicationStmt = $conn->prepare("
    SELECT ta.*, t.name as tradesperson_name, t.phone as tradesperson_phone, t.email as tradesperson_email,
           tasks.title as task_title, tasks.description as task_description, tasks.budget_min, tasks.budget_max
    FROM task_applications ta
    JOIN tasks ON ta.task_id = tasks.id
    JOIN tradespeople t ON ta.tradesperson_id = t.id
    WHERE tasks.client_id = ? AND ta.status = 'pending'
    ORDER BY ta.created_at DESC
");
$applicationStmt->bind_param("i", $client_id);
$applicationStmt->execute();
$applicationResult = $applicationStmt->get_result();
while ($row = $applicationResult->fetch_assoc()) {
    $taskApplications[] = $row;
}
$applicationStmt->close();

// Get client bookings using client_id if it exists, otherwise use client_name
$bookings = [];
$columnCheck = $conn->query("SHOW COLUMNS FROM bookings LIKE 'client_id'");
if ($columnCheck && $columnCheck->num_rows > 0) {
    // Use client_id if column exists
    $bookingStmt = $conn->prepare("
        SELECT b.*, t.name as tradesperson_name, t.phone as tradesperson_phone 
        FROM bookings b 
        LEFT JOIN tradespeople t ON b.tradesperson_id = t.id 
        WHERE b.client_id = ? 
        ORDER BY b.created_at DESC 
        LIMIT 10
    ");
    $bookingStmt->bind_param("i", $client_id);
} else {
    // Fallback to client_name if client_id doesn't exist
    $client_name = $_SESSION['client_name'] ?? 'Test Client';
    $bookingStmt = $conn->prepare("
        SELECT b.*, t.name as tradesperson_name, t.phone as tradesperson_phone 
        FROM bookings b 
        LEFT JOIN tradespeople t ON b.tradesperson_id = t.id 
        WHERE b.client_name = ? 
        ORDER BY b.created_at DESC 
        LIMIT 10
    ");
    $bookingStmt->bind_param("s", $client_name);
}

$bookingStmt->execute();
$bookingResult = $bookingStmt->get_result();
while ($row = $bookingResult->fetch_assoc()) {
    $bookings[] = $row;
}
$bookingStmt->close();

// Fetch tradespeople with average ratings, review count, and trade type
$sql = "SELECT t.id, t.name, t.email, t.phone, t.trade,
        COALESCE(ROUND(AVG(r.rating),1), 0) as avg_rating,
        COUNT(r.id) as review_count,
        (SELECT review FROM reviews WHERE tradesperson_id = t.id ORDER BY id DESC LIMIT 1) as latest_review
        FROM tradespeople t
        LEFT JOIN reviews r ON t.id = r.tradesperson_id
        GROUP BY t.id
        ORDER BY avg_rating DESC, review_count DESC";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Client Dashboard - TradeLink</title>
<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    body {
      margin: 0;
      font-family: 'Roboto', sans-serif;
      background: linear-gradient(to right, #a8edea, #fed6e3);
      padding: 20px;
    }

    .header {
      text-align: center;
      margin-bottom: 30px;
    }

    .header h1 {
      color: #333;
      font-size: 2.5em;
      margin-bottom: 10px;
    }

    .subtitle {
      color: #666;
      font-size: 1.1em;
      margin-bottom: 20px;
    }

    /* Quick Actions */
    .quick-actions {
      display: flex;
      justify-content: center;
      gap: 20px;
      margin-bottom: 30px;
      flex-wrap: wrap;
    }

    .action-btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 15px 25px;
      background: rgba(255, 255, 255, 0.25);
      backdrop-filter: blur(12px);
      border: 2px solid #00796b;
      color: #00796b;
      text-decoration: none;
      border-radius: 16px;
      font-weight: bold;
      font-size: 1.1em;
      transition: all 0.3s ease;
      box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    }

    .action-btn:hover {
      background: #00796b;
      color: white;
      transform: translateY(-3px);
      box-shadow: 0 8px 25px rgba(0,0,0,0.2);
    }

    .action-btn.primary {
      background: #00796b;
      color: white;
    }

    .action-btn.primary:hover {
      background: #004d40;
    }

    /* Navigation Tabs */
    .nav-tabs {
      display: flex;
      justify-content: center;
      margin-bottom: 30px;
      background: rgba(255, 255, 255, 0.3);
      backdrop-filter: blur(12px);
      border-radius: 16px;
      padding: 10px;
      max-width: 800px;
      margin-left: auto;
      margin-right: auto;
    }

    .nav-tab {
      flex: 1;
      padding: 12px 20px;
      background: transparent;
      border: none;
      border-radius: 12px;
      cursor: pointer;
      font-weight: bold;
      color: #666;
      transition: all 0.3s ease;
    }

    .nav-tab.active {
      background: #00796b;
      color: white;
    }

    .nav-tab:hover:not(.active) {
      background: rgba(255, 255, 255, 0.5);
    }

    .tab-content {
      display: none;
    }

    .tab-content.active {
      display: block;
    }

    /* Task Applications */
    .applications-container {
      max-width: 1000px;
      margin: 0 auto;
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
      gap: 20px;
    }

    .application-card {
      background: rgba(255, 255, 255, 0.95);
      backdrop-filter: blur(10px);
      padding: 25px;
      border-radius: 16px;
      box-shadow: 0 8px 25px rgba(0,0,0,0.1);
      transition: all 0.3s ease;
      border-left: 5px solid #ff6b35;
    }

    .application-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 12px 30px rgba(0,0,0,0.15);
    }

    .application-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 15px;
    }

    .application-tradesperson {
      font-weight: bold;
      font-size: 1.3em;
      color: #333;
    }

    .application-price {
      background: #28a745;
      color: white;
      padding: 8px 15px;
      border-radius: 20px;
      font-weight: bold;
      font-size: 1.1em;
    }

    .task-info {
      background: #f8f9fa;
      padding: 15px;
      border-radius: 10px;
      margin-bottom: 15px;
      border-left: 4px solid #00796b;
    }

    .task-title {
      font-weight: bold;
      color: #00796b;
      font-size: 1.1em;
      margin-bottom: 8px;
    }

    .proposal-section {
      margin: 15px 0;
    }

    .proposal-text {
      background: rgba(0, 121, 107, 0.1);
      padding: 15px;
      border-radius: 10px;
      color: #555;
      line-height: 1.6;
      font-style: italic;
      border: 1px solid rgba(0, 121, 107, 0.2);
    }

    .application-details {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
      gap: 15px;
      margin: 15px 0;
    }

    .detail-item {
      text-align: center;
      padding: 10px;
      background: rgba(255, 255, 255, 0.7);
      border-radius: 8px;
    }

    .detail-value {
      font-weight: bold;
      color: #00796b;
      font-size: 1.1em;
    }

    .detail-label {
      color: #666;
      font-size: 0.9em;
      margin-top: 5px;
    }

    .application-actions {
      display: flex;
      gap: 15px;
      margin-top: 20px;
    }

    .btn-accept {
      flex: 1;
      padding: 12px;
      background: #28a745;
      color: white;
      border: none;
      border-radius: 10px;
      cursor: pointer;
      font-weight: bold;
      transition: background 0.3s ease;
    }

    .btn-accept:hover {
      background: #218838;
    }

    .btn-decline {
      flex: 1;
      padding: 12px;
      background: #dc3545;
      color: white;
      border: none;
      border-radius: 10px;
      cursor: pointer;
      font-weight: bold;
      transition: background 0.3s ease;
    }

    .btn-decline:hover {
      background: #c82333;
    }

    .btn-contact {
      padding: 10px 15px;
      background: #007bff;
      color: white;
      border: none;
      border-radius: 10px;
      cursor: pointer;
      font-weight: bold;
      text-decoration: none;
      transition: background 0.3s ease;
    }

    .btn-contact:hover {
      background: #0056b3;
    }

    /* Notifications */
    .notifications-container {
      max-width: 800px;
      margin: 0 auto 30px;
    }

    .notification-item {
      background: rgba(255, 255, 255, 0.9);
      backdrop-filter: blur(10px);
      margin-bottom: 15px;
      padding: 20px;
      border-radius: 12px;
      border-left: 5px solid #00796b;
      box-shadow: 0 4px 15px rgba(0,0,0,0.1);
      transition: all 0.3s ease;
    }

    .notification-item:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 25px rgba(0,0,0,0.15);
    }

    .notification-item.unread {
      border-left-color: #ff6b35;
      background: rgba(255, 255, 255, 0.95);
    }

    .notification-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 10px;
    }

    .notification-type {
      font-weight: bold;
      color: #00796b;
    }

    .notification-date {
      color: #666;
      font-size: 0.9em;
    }

    .notification-message {
      color: #555;
      line-height: 1.5;
      margin-bottom: 15px;
    }

    /* Contact Actions */
    .contact-actions {
      display: flex;
      gap: 10px;
      align-items: center;
      margin-top: 15px;
      padding-top: 15px;
      border-top: 1px solid #e0e0e0;
      flex-wrap: wrap;
    }

    .contact-label {
      font-weight: bold;
      color: #00796b;
      margin-right: 10px;
      flex-basis: 100%;
      margin-bottom: 8px;
    }

    .contact-btn {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 8px 15px;
      border-radius: 20px;
      text-decoration: none;
      font-weight: bold;
      font-size: 0.9em;
      transition: all 0.3s ease;
      border: none;
      cursor: pointer;
    }

    .call-btn {
      background: #4CAF50;
      color: white;
    }

    .call-btn:hover {
      background: #45a049;
      transform: translateY(-1px);
    }

    .sms-btn {
      background: #2196F3;
      color: white;
    }

    .sms-btn:hover {
      background: #1976D2;
      transform: translateY(-1px);
    }

    .email-btn {
      background: #FF5722;
      color: white;
    }

    .email-btn:hover {
      background: #E64A19;
      transform: translateY(-1px);
    }

    .contact-info-display {
      background: #f8f9fa;
      padding: 8px 12px;
      border-radius: 15px;
      color: #666;
      font-size: 0.9em;
      margin-left: 10px;
    }

    .mark-read-btn {
      background: #00796b;
      color: white;
      border: none;
      padding: 5px 12px;
      border-radius: 15px;
      cursor: pointer;
      font-size: 0.8em;
      margin-top: 10px;
    }

    /* Bookings */
    .bookings-container {
      max-width: 1000px;
      margin: 0 auto;
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
      gap: 20px;
    }

    .booking-card {
      background: rgba(255, 255, 255, 0.9);
      backdrop-filter: blur(10px);
      padding: 25px;
      border-radius: 16px;
      box-shadow: 0 8px 25px rgba(0,0,0,0.1);
      transition: all 0.3s ease;
      border: 1px solid rgba(255, 255, 255, 0.2);
    }

    .booking-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 15px 35px rgba(0,0,0,0.15);
    }

    .booking-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 15px;
    }

    .booking-tradesperson {
      font-weight: bold;
      font-size: 1.2em;
      color: #333;
    }

    .booking-status {
      padding: 6px 15px;
      border-radius: 20px;
      font-size: 0.8em;
      font-weight: bold;
      text-transform: uppercase;
    }

    .status-pending { background: #fff3cd; color: #856404; }
    .status-accepted { background: #d4edda; color: #155724; }
    .status-completed { background: #d1ecf1; color: #0c5460; }
    .status-declined { background: #f8d7da; color: #721c24; }

    .booking-details {
      color: #666;
      margin-bottom: 15px;
      line-height: 1.6;
    }

    .booking-description {
      background: #f8f9fa;
      padding: 15px;
      border-radius: 8px;
      color: #555;
      font-style: italic;
      border-left: 4px solid #00796b;
    }

    .search-section {
      background: rgba(255, 255, 255, 0.3);
      backdrop-filter: blur(12px);
      border-radius: 16px;
      padding: 20px;
      margin-bottom: 30px;
      text-align: center;
    }

    .search-bar {
      display: flex;
      gap: 10px;
      max-width: 500px;
      margin: 0 auto;
    }

    .search-bar input {
      flex: 1;
      padding: 12px 16px;
      border: none;
      border-radius: 25px;
      font-size: 16px;
      outline: none;
      background: rgba(255, 255, 255, 0.9);
    }

    .search-bar button {
      padding: 12px 20px;
      background: #00796b;
      color: white;
      border: none;
      border-radius: 25px;
      cursor: pointer;
      font-weight: bold;
    }

    .container {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
      gap: 25px;
      max-width: 1200px;
      margin: auto;
    }

    .card {
      background: rgba(255, 255, 255, 0.9);
      backdrop-filter: blur(10px);
      padding: 25px;
      border-radius: 16px;
      box-shadow: 0 8px 25px rgba(0,0,0,0.1);
      transition: all 0.3s ease;
      border: 1px solid rgba(255, 255, 255, 0.2);
    }

    .card:hover {
      transform: translateY(-5px);
      box-shadow: 0 15px 35px rgba(0,0,0,0.15);
    }

    .card-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      margin-bottom: 15px;
    }

    .card h3 {
      margin: 0;
      font-size: 1.4em;
      color: #2c3e50;
    }

    .trade-badge {
      background: #00796b;
      color: white;
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 0.85em;
      font-weight: bold;
    }

    .rating-section {
      display: flex;
      align-items: center;
      gap: 10px;
      margin: 10px 0;
    }

    .rating-display {
      font-weight: bold;
      color: #f39c12;
      font-size: 1.1em;
    }

    .review-count {
      color: #666;
      font-size: 0.9em;
    }

    .latest-review {
      background: #f8f9fa;
      padding: 10px;
      border-radius: 8px;
      font-style: italic;
      color: #555;
      margin: 15px 0;
      border-left: 4px solid #00796b;
    }

    .contact-info {
      color: #666;
      font-size: 0.95em;
      margin: 10px 0;
    }

    .actions {
      display: flex;
      gap: 15px;
      margin-top: 20px;
    }

    .btn-primary {
      flex: 1;
      padding: 12px;
      background: #00796b;
      color: white;
      border: none;
      border-radius: 10px;
      cursor: pointer;
      font-weight: bold;
      text-decoration: none;
      text-align: center;
      transition: background 0.3s ease;
    }

    .btn-primary:hover {
      background: #004d40;
    }

    .btn-secondary {
      padding: 10px 15px;
      background: transparent;
      color: #00796b;
      border: 2px solid #00796b;
      border-radius: 10px;
      cursor: pointer;
      font-weight: bold;
      transition: all 0.3s ease;
    }

    .btn-secondary:hover {
      background: #00796b;
      color: white;
    }

    .stars {
      display: flex;
      gap: 5px;
      font-size: 18px;
      cursor: pointer;
      margin: 8px 0;
    }

    .stars i {
      color: #ddd;
      transition: color 0.2s ease;
    }

    .stars i.selected,
    .stars i:hover {
      color: #f39c12;
    }

    .review-box {
      display: none;
      margin-top: 15px;
      padding: 15px;
      background: rgba(255, 255, 255, 0.5);
      border-radius: 10px;
    }

    textarea {
      width: 100%;
      padding: 12px;
      border-radius: 8px;
      border: 1px solid #ddd;
      resize: none;
      font-family: inherit;
    }

    .submit-review {
      margin-top: 10px;
      padding: 8px 16px;
      background: #00796b;
      color: white;
      border: none;
      border-radius: 8px;
      cursor: pointer;
      font-weight: bold;
    }

    .no-results {
      text-align: center;
      color: #666;
      font-size: 1.2em;
      grid-column: 1 / -1;
      padding: 60px 20px;
    }

    .notification-badge {
      background: #ff6b35;
      color: white;
      border-radius: 50%;
      width: 20px;
      height: 20px;
      font-size: 0.7em;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      margin-left: 5px;
    }

    @media (max-width: 768px) {
      .actions {
        flex-direction: column;
      }
      .nav-tabs {
        flex-direction: column;
        gap: 5px;
      }
      .search-bar {
        flex-direction: column;
      }
      .contact-actions {
        flex-direction: column;
        gap: 15px;
      }
      .quick-actions {
        flex-direction: column;
        align-items: center;
      }
      .action-btn {
        width: 100%;
        max-width: 300px;
        justify-content: center;
      }
      .application-actions {
        flex-direction: column;
      }
      .application-details {
        grid-template-columns: 1fr;
      }
    }
</style>
</head>
<body>

<div class="header">
    <h1>TradeLink Client Dashboard</h1>
    <p class="subtitle">Welcome, <?= htmlspecialchars($_SESSION['client_name'] ?? 'Client') ?>! (ID: <?= $client_id ?>)</p>
    <p class="subtitle">Manage your bookings and find skilled professionals</p>
    
    <!-- Quick Action Buttons -->
    <div class="quick-actions">
        <a href="posttask.php" class="action-btn primary">
            <i class="fas fa-clipboard-list"></i> Post a Task
        </a>
        <a href="browsetasks.php" class="action-btn">
            <i class="fas fa-search"></i> Browse Posted Tasks
        </a>
        <a href="client-logout.php" class="action-btn" onclick="return confirm('Are you sure you want to logout?')" style="background: #dc3545; color: white;">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </div>
    
    <!-- Navigation Tabs -->
    <div class="nav-tabs">
        <button class="nav-tab active" onclick="showTab('browse')">
            <i class="fas fa-search"></i> Browse Tradespeople
        </button>
        <button class="nav-tab" onclick="showTab('applications')">
            <i class="fas fa-clipboard-check"></i> Task Applications
            <?php if (count($taskApplications) > 0): ?>
                <span class="notification-badge"><?= count($taskApplications) ?></span>
            <?php endif; ?>
        </button>
        <button class="nav-tab" onclick="showTab('bookings')">
            <i class="fas fa-calendar"></i> My Bookings (<?= count($bookings) ?>)
        </button>
        <button class="nav-tab" onclick="showTab('notifications')">
            <i class="fas fa-bell"></i> Notifications
            <?php if (count(array_filter($notifications, function($n) { return !$n['is_read']; })) > 0): ?>
                <span class="notification-badge"><?= count(array_filter($notifications, function($n) { return !$n['is_read']; })) ?></span>
            <?php endif; ?>
        </button>
    </div>
</div>

<!-- Browse Tradespeople Tab -->
<div id="browse-tab" class="tab-content active">
    <div class="search-section">
        <div class="search-bar">
            <input type="text" placeholder="Search by name or trade type..." id="searchInput">
            <button onclick="searchTradespeople()"><i class="fas fa-search"></i> Search</button>
        </div>
    </div>

    <div class="container" id="tradespeopleContainer">
    <?php
    if ($result->num_rows > 0) {
        while($row = $result->fetch_assoc()) {
            $tid = $row['id'];
            $name = htmlspecialchars($row['name']);
            $email = htmlspecialchars($row['email']);
            $phone = htmlspecialchars($row['phone']);
            $trade = htmlspecialchars($row['trade']);
            $avg_rating = $row['avg_rating'];
            $review_count = $row['review_count'];
            $latest_review = $row['latest_review'] ? htmlspecialchars($row['latest_review']) : 'No reviews yet';

            $rating_display = $avg_rating > 0 ? $avg_rating . '/5' : 'No ratings yet';

            echo "
            <div class='card' data-name='$name' data-trade='$trade'>
                <div class='card-header'>
                    <h3>$name</h3>
                    <span class='trade-badge'>$trade</span>
                </div>
                
                <div class='rating-section'>
                    <span class='rating-display'>⭐ $rating_display</span>
                    <span class='review-count'>($review_count reviews)</span>
                </div>

                <div class='contact-info'>
                    <i class='fas fa-envelope'></i> $email<br>
                    <i class='fas fa-phone'></i> $phone
                </div>

                <div class='latest-review'>
                    <strong>Latest Review:</strong> \"$latest_review\"
                </div>

                <div class='actions'>
                    <a href='booking.php?tradesperson_id=$tid' class='btn-primary'>
                        <i class='fas fa-calendar-plus'></i> Book Service
                    </a>
                    <button class='btn-secondary' onclick='toggleReview($tid)'>
                        <i class='fas fa-star'></i> Rate & Review
                    </button>
                </div>

                <form method='POST' style='margin-top: 15px;'>
                    <input type='hidden' name='tradesperson_id' value='$tid'>
                    <div class='review-box' id='review-box-$tid'>
                        <div class='stars' data-id='$tid'>
                            <i class='fas fa-star' data-value='1'></i>
                            <i class='fas fa-star' data-value='2'></i>
                            <i class='fas fa-star' data-value='3'></i>
                            <i class='fas fa-star' data-value='4'></i>
                            <i class='fas fa-star' data-value='5'></i>
                        </div>
                        <input type='hidden' name='rating' id='rating-$tid'>
                        <textarea name='review' placeholder='Write your review...' rows='3'></textarea>
                        <button type='submit' class='submit-review'>Submit Review</button>
                    </div>
                </form>
            </div>
            ";
        }
    } else {
        echo "<div class='no-results'><i class='fas fa-tools'></i><br>No tradespeople available at the moment.</div>";
    }
    ?>
    </div>
</div>

<!-- Task Applications Tab -->
<div id="applications-tab" class="tab-content">
    <div class="applications-container">
        <?php if (count($taskApplications) > 0): ?>
            <?php foreach ($taskApplications as $app): ?>
                <div class="application-card">
                    <div class="application-header">
                        <div class="application-tradesperson">
                            <i class="fas fa-user-hard-hat"></i> 
                            <?= htmlspecialchars($app['tradesperson_name']) ?>
                        </div>
                        <div class="application-price">
                            <?= number_format($app['quoted_price'], 0) ?> XAF
                        </div>
                    </div>
                    
                    <div class="task-info">
                        <div class="task-title">
                            <i class="fas fa-tasks"></i> <?= htmlspecialchars($app['task_title']) ?>
                        </div>
                        <div style="color: #666; font-size: 0.9em; margin-top: 5px;">
                            Budget Range: <?= number_format($app['budget_min'], 0) ?> XAF - <?= number_format($app['budget_max'], 0) ?> XAF
                        </div>
                    </div>

                    <div class="application-details">
                        <div class="detail-item">
                            <div class="detail-value"><?= number_format($app['quoted_price'], 0) ?> XAF</div>
                            <div class="detail-label">Quoted Price</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-value"><?= htmlspecialchars($app['estimated_duration']) ?></div>
                            <div class="detail-label">Duration</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-value"><?= date('M j', strtotime($app['created_at'])) ?></div>
                            <div class="detail-label">Applied On</div>
                        </div>
                    </div>

                    <?php if ($app['proposal']): ?>
                        <div class="proposal-section">
                            <strong style="color: #00796b;">
                                <i class="fas fa-lightbulb"></i> Proposal:
                            </strong>
                            <div class="proposal-text">
                                <?= nl2br(htmlspecialchars($app['proposal'])) ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="contact-actions">
                        <div class="contact-label">
                            <i class="fas fa-phone-alt"></i> Contact <?= htmlspecialchars($app['tradesperson_name']) ?>:
                        </div>
                        <?php if ($app['tradesperson_phone']): ?>
                            <a href="tel:<?= htmlspecialchars($app['tradesperson_phone']) ?>" class="contact-btn call-btn">
                                <i class="fas fa-phone"></i> Call
                            </a>
                            <a href="sms:<?= htmlspecialchars($app['tradesperson_phone']) ?>" class="contact-btn sms-btn">
                                <i class="fas fa-sms"></i> SMS
                            </a>
                            <div class="contact-info-display">
                                <i class="fas fa-mobile-alt"></i> <?= htmlspecialchars($app['tradesperson_phone']) ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($app['tradesperson_email']): ?>
                            <a href="mailto:<?= htmlspecialchars($app['tradesperson_email']) ?>" class="contact-btn email-btn">
                                <i class="fas fa-envelope"></i> Email
                            </a>
                        <?php endif; ?>
                    </div>

                    <div class="application-actions">
                        <form method="POST" style="display: flex; gap: 15px; width: 100%;">
                            <input type="hidden" name="application_id" value="<?= $app['id'] ?>">
                            <button type="submit" name="accept_application" class="btn-accept" onclick="return confirm('Accept this application? This will assign the task to this tradesperson.')">
                                <i class="fas fa-check"></i> Accept Application
                            </button>
                            <button type="submit" name="decline_application" class="btn-decline" onclick="return confirm('Decline this application?')">
                                <i class="fas fa-times"></i> Decline
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="no-results">
                <i class="fas fa-clipboard-list"></i><br>
                No task applications yet. Post a task to receive applications from skilled tradespeople!
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- My Bookings Tab -->
<div id="bookings-tab" class="tab-content">
    <div class="bookings-container">
        <?php if (count($bookings) > 0): ?>
            <?php foreach ($bookings as $booking): ?>
                <div class="booking-card">
                    <div class="booking-header">
                        <div class="booking-tradesperson">
                            <?= htmlspecialchars($booking['tradesperson_name'] ?? 'Unknown') ?>
                        </div>
                        <span class="booking-status status-<?= strtolower($booking['status']) ?>">
                            <?= ucfirst($booking['status']) ?>
                        </span>
                    </div>
                    <div class="booking-details">
                        <div><i class="fas fa-wrench"></i> <strong>Service:</strong> <?= htmlspecialchars($booking['service_type']) ?></div>
                        <div><i class="fas fa-map-marker-alt"></i> <strong>Location:</strong> <?= htmlspecialchars($booking['location']) ?></div>
                        <div><i class="fas fa-calendar"></i> <strong>Date:</strong> <?= date('M j, Y', strtotime($booking['preferred_date'])) ?></div>
                        <div><i class="fas fa-clock"></i> <strong>Time:</strong> <?= htmlspecialchars($booking['preferred_time']) ?></div>
                        <?php if (isset($booking['budget_range']) && $booking['budget_range']): ?>
                            <div><i class="fas fa-money-bill"></i> <strong>Budget:</strong> <?= htmlspecialchars($booking['budget_range']) ?></div>
                        <?php endif; ?>
                        <?php if ($booking['tradesperson_phone']): ?>
                            <div><i class="fas fa-phone"></i> <strong>Contact:</strong> <?= htmlspecialchars($booking['tradesperson_phone']) ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if ($booking['description']): ?>
                        <div class="booking-description">
                            <strong>Description:</strong> <?= htmlspecialchars($booking['description']) ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="no-results">
                <i class="fas fa-calendar-times"></i><br>
                No bookings yet. Start by booking a service from our skilled tradespeople!
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Notifications Tab -->
<div id="notifications-tab" class="tab-content">
    <div class="notifications-container">
        <?php if (count($notifications) > 0): ?>
            <?php foreach ($notifications as $notification): ?>
                <div class="notification-item <?= !$notification['is_read'] ? 'unread' : '' ?>">
                    <div class="notification-header">
                        <div class="notification-type">
                            <?php
                            $typeIcons = [
                                'booking_accepted' => '<i class="fas fa-check-circle" style="color: #28a745;"></i> Booking Accepted',
                                'booking_declined' => '<i class="fas fa-times-circle" style="color: #dc3545;"></i> Booking Declined',
                                'booking_completed' => '<i class="fas fa-flag-checkered" style="color: #007bff;"></i> Booking Completed',
                                'task_application' => '<i class="fas fa-clipboard-list" style="color: #ff6b35;"></i> New Task Application',
                                'application_accepted' => '<i class="fas fa-handshake" style="color: #28a745;"></i> Application Accepted'
                            ];
                            echo $typeIcons[$notification['type']] ?? '<i class="fas fa-info-circle"></i> Notification';
                            ?>
                        </div>
                        <div class="notification-date">
                            <?= date('M j, Y - g:i A', strtotime($notification['created_at'])) ?>
                        </div>
                    </div>
                    <div class="notification-message">
                        <?= htmlspecialchars($notification['message']) ?>
                    </div>

                    <?php 
                    // Show contact actions for accepted bookings or applications
                    if (($notification['type'] === 'booking_accepted' || $notification['type'] === 'application_accepted') && 
                        (!empty($notification['tradesperson_phone']) || !empty($notification['tradesperson_email']))): ?>
                        <div class="contact-actions">
                            <div class="contact-label">
                                <i class="fas fa-phone-alt"></i> Contact <?= htmlspecialchars($notification['tradesperson_name'] ?? 'Tradesperson') ?>:
                            </div>
                            <?php if (!empty($notification['tradesperson_phone'])): ?>
                                <a href="tel:<?= htmlspecialchars($notification['tradesperson_phone']) ?>" class="contact-btn call-btn">
                                    <i class="fas fa-phone"></i> Call
                                </a>
                                <a href="sms:<?= htmlspecialchars($notification['tradesperson_phone']) ?>" class="contact-btn sms-btn">
                                    <i class="fas fa-sms"></i> SMS
                                </a>
                                <div class="contact-info-display">
                                    <i class="fas fa-mobile-alt"></i> <?= htmlspecialchars($notification['tradesperson_phone']) ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($notification['tradesperson_email'])): ?>
                                <a href="mailto:<?= htmlspecialchars($notification['tradesperson_email']) ?>" class="contact-btn email-btn">
                                    <i class="fas fa-envelope"></i> Email
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!$notification['is_read']): ?>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="notification_id" value="<?= $notification['id'] ?>">
                            <button type="submit" name="mark_read" class="mark-read-btn">
                                <i class="fas fa-check"></i> Mark as Read
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="no-results">
                <i class="fas fa-bell-slash"></i><br>
                No notifications yet. You'll receive updates about your bookings and tasks here!
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
// Tab functionality
function showTab(tabName) {
    // Hide all tab contents
    document.querySelectorAll('.tab-content').forEach(tab => {
        tab.classList.remove('active');
    });
    
    // Remove active class from all tab buttons
    document.querySelectorAll('.nav-tab').forEach(btn => {
        btn.classList.remove('active');
    });
    
    // Show selected tab
    document.getElementById(tabName + '-tab').classList.add('active');
    
    // Add active class to clicked button
    document.querySelectorAll('.nav-tab').forEach(btn => {
        if (btn.textContent.toLowerCase().includes(tabName.toLowerCase()) || 
            (tabName === 'browse' && btn.textContent.includes('Browse')) ||
            (tabName === 'applications' && btn.textContent.includes('Applications')) ||
            (tabName === 'bookings' && btn.textContent.includes('Bookings')) ||
            (tabName === 'notifications' && btn.textContent.includes('Notifications'))) {
            btn.classList.add('active');
        }
    });
}

// Toggle review section
function toggleReview(tid) {
    const reviewBox = document.getElementById('review-box-' + tid);
    if (reviewBox.style.display === 'none' || reviewBox.style.display === '') {
        reviewBox.style.display = 'block';
    } else {
        reviewBox.style.display = 'none';
    }
}

// Star rating functionality
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.stars').forEach(starContainer => {
        const tid = starContainer.getAttribute('data-id');
        const stars = starContainer.querySelectorAll('i');

        stars.forEach((star, index) => {
            star.addEventListener('click', () => {
                let val = parseInt(star.getAttribute('data-value'));
                document.getElementById('rating-' + tid).value = val;

                // Update star display
                stars.forEach((s, i) => {
                    if (i < val) {
                        s.classList.add('selected');
                    } else {
                        s.classList.remove('selected');
                    }
                });
            });

            // Hover effect
            star.addEventListener('mouseover', () => {
                const val = parseInt(star.getAttribute('data-value'));
                stars.forEach((s, i) => {
                    if (i < val) {
                        s.style.color = '#f39c12';
                    } else {
                        s.style.color = '#ddd';
                    }
                });
            });
        });

        // Reset hover effect
        starContainer.addEventListener('mouseleave', () => {
            stars.forEach(star => {
                if (star.classList.contains('selected')) {
                    star.style.color = '#f39c12';
                } else {
                    star.style.color = '#ddd';
                }
            });
        });
    });

    // Search functionality
    window.searchTradespeople = function() {
        const searchTerm = document.getElementById('searchInput').value.toLowerCase().trim();
        const cards = document.querySelectorAll('.card[data-name]');
        let visibleCount = 0;
        
        cards.forEach(card => {
            const name = card.getAttribute('data-name').toLowerCase();
            const trade = card.getAttribute('data-trade').toLowerCase();
            
            if (searchTerm === '' || name.includes(searchTerm) || trade.includes(searchTerm)) {
                card.style.display = 'block';
                visibleCount++;
            } else {
                card.style.display = 'none';
            }
        });

        // Show/hide no results message
        let noResultsDiv = document.querySelector('.no-search-results');
        if (visibleCount === 0 && searchTerm !== '') {
            if (!noResultsDiv) {
                noResultsDiv = document.createElement('div');
                noResultsDiv.className = 'no-results no-search-results';
                noResultsDiv.innerHTML = '<i class="fas fa-search"></i><br>No tradespeople found matching "' + searchTerm + '".';
                document.getElementById('tradespeopleContainer').appendChild(noResultsDiv);
            } else {
                noResultsDiv.style.display = 'block';
                noResultsDiv.innerHTML = '<i class="fas fa-search"></i><br>No tradespeople found matching "' + searchTerm + '".';
            }
        } else if (noResultsDiv) {
            noResultsDiv.style.display = 'none';
        }
    };

    // Allow search on Enter key
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        searchInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                searchTradespeople();
            }
        });

        // Real-time search as user types
        searchInput.addEventListener('input', function() {
            searchTradespeople();
        });
    }

    console.log('TradeLink Dashboard loaded successfully!');
});

// Form submission handler for reviews
document.addEventListener('submit', function(e) {
    if (e.target.querySelector('input[name="tradesperson_id"]') && e.target.querySelector('input[name="rating"]')) {
        const rating = e.target.querySelector('input[name="rating"]').value;
        if (!rating) {
            e.preventDefault();
            alert('Please select a rating before submitting your review.');
            return false;
        }
    }
});
</script>

</body>
</html>