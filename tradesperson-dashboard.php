<?php
session_start();

// Check if tradesperson is logged in, redirect to login if not
if (!isset($_SESSION['tradesperson_id']) || $_SESSION['user_type'] !== 'tradesperson') {
    header("Location: tradesperson-login.php");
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
    die("Connection failed: " . $conn->connect_error);
}

// Get tradesperson details
$tradesperson = null;
$stmt = $conn->prepare("SELECT * FROM tradespeople WHERE id = ?");
$stmt->bind_param("i", $tradesperson_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows > 0) {
    $tradesperson = $result->fetch_assoc();
}
$stmt->close();

// Get average rating and total reviews
$avgRating = 0;
$totalReviews = 0;
$ratingStmt = $conn->prepare("SELECT AVG(rating) AS avg_rating, COUNT(*) AS total_reviews FROM reviews WHERE tradesperson_id = ?");
$ratingStmt->bind_param("i", $tradesperson_id);
$ratingStmt->execute();
$ratingResult = $ratingStmt->get_result();
if ($ratingResult && $ratingResult->num_rows > 0) {
    $ratingData = $ratingResult->fetch_assoc();
    $avgRating = $ratingData['avg_rating'] ? round($ratingData['avg_rating'], 1) : 0;
    $totalReviews = $ratingData['total_reviews'];
}
$ratingStmt->close();

// Get all reviews (based on your actual reviews table structure)
$reviews = [];
$reviewStmt = $conn->prepare("
    SELECT rating, review, created_at
    FROM reviews
    WHERE tradesperson_id = ?
    ORDER BY created_at DESC
    LIMIT 10
");
$reviewStmt->bind_param("i", $tradesperson_id);
$reviewStmt->execute();
$reviewResult = $reviewStmt->get_result();
while ($row = $reviewResult->fetch_assoc()) {
    $reviews[] = $row;
}
$reviewStmt->close();

// Get recent bookings
$bookings = [];
$tableCheck = $conn->query("SHOW TABLES LIKE 'bookings'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    // Get bookings with client contact info
    $bookingStmt = $conn->prepare("
        SELECT b.*, c.name as client_name, c.phone as client_phone, c.email as client_email
        FROM bookings b 
        LEFT JOIN clients c ON b.client_id = c.id
        WHERE b.tradesperson_id = ? 
        ORDER BY b.created_at DESC 
        LIMIT 5
    ");
    $bookingStmt->bind_param("i", $tradesperson_id);
    $bookingStmt->execute();
    $bookingResult = $bookingStmt->get_result();
    while ($row = $bookingResult->fetch_assoc()) {
        // If client info is missing, try to get it by client_name
        if (empty($row['client_phone']) && !empty($row['client_name'])) {
            $clientStmt = $conn->prepare("SELECT phone, email FROM clients WHERE name = ? LIMIT 1");
            $clientStmt->bind_param("s", $row['client_name']);
            $clientStmt->execute();
            $clientResult = $clientStmt->get_result();
            if ($clientResult->num_rows > 0) {
                $clientData = $clientResult->fetch_assoc();
                $row['client_phone'] = $clientData['phone'];
                $row['client_email'] = $clientData['email'];
            }
            $clientStmt->close();
        }
        $bookings[] = $row;
    }
    $bookingStmt->close();
}

$conn->close();

// Reconnect for notifications
$conn = new mysqli($host, $user, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Handle mark notification as read
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['mark_read'])) {
    $notification_id = intval($_POST['notification_id']);

    // Check if notifications table exists
    $tableCheck = $conn->query("SHOW TABLES LIKE 'notifications'");
    if ($tableCheck && $tableCheck->num_rows > 0) {
        $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND tradesperson_id = ?");
        $stmt->bind_param("ii", $notification_id, $tradesperson_id);
        $stmt->execute();
        $stmt->close();
    }
}

// CORRECTED: Get tradesperson notifications - only notifications FOR tradespeople
$notifications = [];
$tableCheck = $conn->query("SHOW TABLES LIKE 'notifications'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    // Tradespeople should only see notifications where they are the target recipient
    // booking_accepted, booking_declined, booking_completed notifications go to CLIENTS, not tradespeople
    $notificationStmt = $conn->prepare("
        SELECT n.*, c.name as client_name, c.phone as client_phone, c.email as client_email
        FROM notifications n
        LEFT JOIN clients c ON n.client_id = c.id
        WHERE n.tradesperson_id = ? 
        AND n.type IN ('application_accepted', 'application_declined', 'task_assigned', 'booking_request')
        ORDER BY n.created_at DESC
        LIMIT 10
    ");
    $notificationStmt->bind_param("i", $tradesperson_id);
    $notificationStmt->execute();
    $notificationResult = $notificationStmt->get_result();
    while ($row = $notificationResult->fetch_assoc()) {
        $notifications[] = $row;
    }
    $notificationStmt->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tradesperson Dashboard - TradeLink</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(to right, #a8edea, #fed6e3);
            min-height: 100vh;
            color: #333;
        }

        .header {
            background: linear-gradient(to right, #a8edea, #fed6e3);
            backdrop-filter: blur(15px);
            padding: 20px 0;
            box-shadow: 0 2px 20px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .header-content {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 20px;
        }

        .logo {
            font-size: 1.8rem;
            font-weight: 700;
            color: teal;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .user-avatar {
            width: 50px;
            height: 50px;
            background: teal;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 20px;
        }

        .user-details {
            text-align: right;
        }

        .user-name {
            font-weight: 600;
            color: #333;
            font-size: 1.1rem;
        }

        .user-trade {
            font-size: 0.9rem;
            color: #666;
        }

        .logout-btn {
            background: #e74c3c;
            color: white;
            padding: 10px 18px;
            border: none;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .logout-btn:hover {
            background: #c0392b;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(231, 76, 60, 0.4);
        }

        .main-container {
            max-width: 1200px;
            margin: 30px auto;
            padding: 0 20px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
        }

        .dashboard-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(0,0,0,0.15);
        }

        .card-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f0f0f0;
        }

        .card-icon {
            width: 55px;
            height: 55px;
            background: teal;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 22px;
        }

        .card-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: #333;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 25px;
        }

        .stat-item {
            text-align: center;
            padding: 25px;
            background: teal;
            border-radius: 15px;
            color: white;
            transition: transform 0.3s ease;
        }

        .stat-item:hover {
            transform: scale(1.05);
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .stat-label {
            font-size: 0.95rem;
            opacity: 0.9;
        }

        .reviews-container, .bookings-container {
            max-height: 450px;
            overflow-y: auto;
            padding-right: 10px;
        }

        .reviews-container::-webkit-scrollbar, .bookings-container::-webkit-scrollbar {
            width: 6px;
        }

        .reviews-container::-webkit-scrollbar-track, .bookings-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }

        .reviews-container::-webkit-scrollbar-thumb, .bookings-container::-webkit-scrollbar-thumb {
            background: #667eea;
            border-radius: 10px;
        }

        .review-item {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            border-left: 5px solid #667eea;
            transition: all 0.3s ease;
        }

        .review-item:hover {
            background: #e9ecef;
            transform: translateX(5px);
        }

        .review-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
        }

        .review-rating {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #f39c12;
            font-weight: 600;
        }

        .review-date {
            color: #666;
            font-size: 0.9rem;
        }

        .review-text {
            color: #555;
            line-height: 1.6;
            font-style: italic;
        }

        .booking-item {
            background: linear-gradient(135deg, #f8f9fa, #ffffff);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            border-left: 5px solid #28a745;
            transition: all 0.3s ease;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .booking-item:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }

        .booking-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .booking-client {
            font-weight: 600;
            color: #333;
            font-size: 1.1rem;
        }

        .booking-status {
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-pending {
            background: #fff3cd;
            color: #856404;
        }

        .status-accepted {
            background: #d4edda;
            color: #155724;
        }

        .status-completed {
            background: #d1ecf1;
            color: #0c5460;
        }

        .status-declined {
            background: #f8d7da;
            color: #721c24;
        }

        .booking-details {
            color: #666;
            font-size: 0.95rem;
            margin-bottom: 15px;
            line-height: 1.6;
        }

        .booking-details i {
            width: 16px;
            color: #667eea;
            margin-right: 8px;
        }

        .booking-description {
            background: rgba(102, 126, 234, 0.1);
            padding: 12px;
            border-radius: 8px;
            margin: 10px 0;
            font-style: italic;
            color: #555;
        }

        .booking-actions {
            display: flex;
            gap: 12px;
            margin-top: 15px;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-size: 0.9rem;
            font-weight: 600;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-accept {
            background: #28a745;
            color: white;
        }

        .btn-decline {
            background: #dc3545;
            color: white;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }

        .btn-accept:hover {
            background: #218838;
        }

        .btn-decline:hover {
            background: #c82333;
        }

        .no-data {
            text-align: center;
            color: #666;
            padding: 50px 20px;
            font-style: italic;
        }

        .no-data i {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.3;
            display: block;
        }

        .welcome-banner {
            grid-column: 1 / -1;
            background: teal;
            color: white;
            padding: 30px;
            border-radius: 20px;
            text-align: center;
            margin-bottom: 0;
        }

        .welcome-banner h1 {
            font-size: 2rem;
            margin-bottom: 10px;
        }

        .welcome-banner p {
            opacity: 0.9;
            font-size: 1.1rem;
        }

        /* Quick Actions */
        .quick-actions {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-top: 20px;
            flex-wrap: wrap;
        }

        .action-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 20px;
            background: rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(10px);
            border: 2px solid rgba(255, 255, 255, 0.3);
            color: white;
            text-decoration: none;
            border-radius: 12px;
            font-weight: bold;
            font-size: 1em;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        .action-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.2);
        }

        .action-btn.primary {
            background: rgba(255, 255, 255, 0.9);
            color: teal;
            border-color: rgba(255, 255, 255, 0.9);
        }

        .action-btn.primary:hover {
            background: white;
            color: teal;
        }

        /* Notifications */
        .notifications-container {
            max-height: 400px;
            overflow-y: auto;
            padding-right: 10px;
        }

        .notifications-container::-webkit-scrollbar {
            width: 6px;
        }

        .notifications-container::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }

        .notifications-container::-webkit-scrollbar-thumb {
            background: #667eea;
            border-radius: 10px;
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
            .main-container {
                grid-template-columns: 1fr;
                gap: 20px;
                margin: 20px auto;
            }

            .header-content {
                flex-direction: column;
                gap: 15px;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .booking-actions {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>

<header class="header">
    <div class="header-content">
        <div class="logo">
            <i class="fas fa-tools"></i> TradeLink Pro
        </div>
        <div class="user-info">
            <div class="user-avatar">
                <?= $tradesperson ? strtoupper(substr($tradesperson['name'], 0, 1)) : 'U' ?>
            </div>
            <div class="user-details">
                <div class="user-name"><?= $tradesperson ? htmlspecialchars($tradesperson['name']) : 'User' ?></div>
                <div class="user-trade"><?= $tradesperson ? htmlspecialchars($tradesperson['trade']) : 'Tradesperson' ?></div>
            </div>
            <a href="tradesperson-logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </div>
</header>

<div class="main-container">
    <!-- Welcome Banner -->
    <div class="welcome-banner">
        <h1>Welcome back, <?= $tradesperson ? htmlspecialchars($tradesperson['name']) : 'User' ?>!</h1>
        <p>Manage your bookings and track your performance</p>

        <!-- Quick Actions for Tradespeople -->
        <div class="quick-actions">
            <a href="browsetasks.php" class="action-btn primary">
                <i class="fas fa-search"></i> Browse Available Tasks
            </a>
            <a href="tradeperson-dashboard.php" class="action-btn">
                <i class="fas fa-tachometer-alt"></i> My Dashboard
            </a>
        </div>
    </div>

    <!-- Stats Overview -->
    <div class="dashboard-card">
        <div class="card-header">
            <div class="card-icon">
                <i class="fas fa-chart-line"></i>
            </div>
            <div class="card-title">Your Performance</div>
        </div>
        
        <div class="stats-grid">
            <div class="stat-item">
                <div class="stat-number"><?= $avgRating > 0 ? $avgRating : '0.0' ?></div>
                <div class="stat-label">Average Rating</div>
            </div>
            <div class="stat-item">
                <div class="stat-number"><?= $totalReviews ?></div>
                <div class="stat-label">Total Reviews</div>
            </div>
        </div>
    </div>

    <!-- Recent Bookings -->
    <div class="dashboard-card">
        <div class="card-header">
            <div class="card-icon">
                <i class="fas fa-calendar-check"></i>
            </div>
            <div class="card-title">Recent Bookings</div>
        </div>
        
        <div class="bookings-container">
            <?php if (count($bookings) > 0): ?>
                <?php foreach ($bookings as $booking): ?>
                    <div class="booking-item">
                        <div class="booking-header">
                            <div class="booking-client"><?= htmlspecialchars($booking['client_name'] ?? 'Client') ?></div>
                            <span class="booking-status status-<?= strtolower($booking['status'] ?? 'pending') ?>">
                                <?= ucfirst($booking['status'] ?? 'Pending') ?>
                            </span>
                        </div>
                        <div class="booking-details">
                            <div><i class="fas fa-wrench"></i> <?= htmlspecialchars($booking['service_type'] ?? 'Service') ?></div>
                            <div><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($booking['location'] ?? 'Location not specified') ?></div>
                            <div><i class="fas fa-calendar"></i> <?= date('M j, Y', strtotime($booking['preferred_date'] ?? 'now')) ?></div>
                            <div><i class="fas fa-clock"></i> <?= htmlspecialchars($booking['preferred_time'] ?? 'Time not specified') ?></div>
                        </div>
                        <?php if (isset($booking['description']) && !empty($booking['description'])): ?>
                            <div class="booking-description">
                                <strong>Details:</strong> <?= htmlspecialchars($booking['description']) ?>
                            </div>
                        <?php endif; ?>

                        <!-- Client Contact Info -->
                        <?php if (!empty($booking['client_phone']) || !empty($booking['client_email'])): ?>
                            <div class="contact-actions">
                                <div class="contact-label">
                                    <i class="fas fa-user"></i> Contact <?= htmlspecialchars($booking['client_name'] ?? 'Client') ?>:
                                </div>
                                <?php if (!empty($booking['client_phone'])): ?>
                                    <a href="tel:<?= htmlspecialchars($booking['client_phone']) ?>" class="contact-btn call-btn">
                                        <i class="fas fa-phone"></i> Call
                                    </a>
                                    <a href="sms:<?= htmlspecialchars($booking['client_phone']) ?>" class="contact-btn sms-btn">
                                        <i class="fas fa-sms"></i> SMS
                                    </a>
                                    <div class="contact-info-display">
                                        <i class="fas fa-mobile-alt"></i> <?= htmlspecialchars($booking['client_phone']) ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($booking['client_email'])): ?>
                                    <a href="mailto:<?= htmlspecialchars($booking['client_email']) ?>" class="contact-btn email-btn">
                                        <i class="fas fa-envelope"></i> Email
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if (($booking['status'] ?? 'pending') === 'pending'): ?>
                            <div class="booking-actions">
                                <button class="btn btn-accept" onclick="updateBookingStatus(<?= $booking['id'] ?? 0 ?>, 'accepted')">
                                    <i class="fas fa-check"></i> Accept
                                </button>
                                <button class="btn btn-decline" onclick="updateBookingStatus(<?= $booking['id'] ?? 0 ?>, 'declined')">
                                    <i class="fas fa-times"></i> Decline
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="no-data">
                    <i class="fas fa-calendar-times"></i>
                    <div>No bookings yet. Your services will appear here when clients book you!</div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Notifications -->
    <div class="dashboard-card">
        <div class="card-header">
            <div class="card-icon">
                <i class="fas fa-bell"></i>
            </div>
            <div class="card-title">Notifications
                <?php if (count(array_filter($notifications, function($n) { return !$n['is_read']; })) > 0): ?>
                    <span class="notification-badge" style="font-size: 0.7em; margin-left: 10px;">
                        <?= count(array_filter($notifications, function($n) { return !$n['is_read']; })) ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>

        <div class="notifications-container">
            <?php if (count($notifications) > 0): ?>
                <?php foreach ($notifications as $notification): ?>
                    <div class="notification-item <?= !$notification['is_read'] ? 'unread' : '' ?>">
                        <div class="notification-header">
                            <div class="notification-type">
                                <?php
                                $typeIcons = [
                                    'application_accepted' => '<i class="fas fa-check-circle" style="color: #28a745;"></i> Application Accepted',
                                    'application_declined' => '<i class="fas fa-times-circle" style="color: #dc3545;"></i> Application Declined',
                                    'booking_request' => '<i class="fas fa-calendar-plus" style="color: #007bff;"></i> New Booking Request',
                                    'task_assigned' => '<i class="fas fa-tasks" style="color: #28a745;"></i> Task Assigned'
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

                        <?php if (!empty($notification['client_phone']) || !empty($notification['client_email'])): ?>
                            <div class="contact-actions">
                                <div class="contact-label">
                                    <i class="fas fa-phone-alt"></i> Contact <?= htmlspecialchars($notification['client_name'] ?? 'Client') ?>:
                                </div>
                                <?php if (!empty($notification['client_phone'])): ?>
                                    <a href="tel:<?= htmlspecialchars($notification['client_phone']) ?>" class="contact-btn call-btn">
                                        <i class="fas fa-phone"></i> Call
                                    </a>
                                    <a href="sms:<?= htmlspecialchars($notification['client_phone']) ?>" class="contact-btn sms-btn">
                                        <i class="fas fa-sms"></i> SMS
                                    </a>
                                    <div class="contact-info-display">
                                        <i class="fas fa-mobile-alt"></i> <?= htmlspecialchars($notification['client_phone']) ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($notification['client_email'])): ?>
                                    <a href="mailto:<?= htmlspecialchars($notification['client_email']) ?>" class="contact-btn email-btn">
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
                <div class="no-data">
                    <i class="fas fa-bell-slash"></i>
                    <div>No notifications yet. You'll receive updates about your applications and bookings here!</div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Client Reviews -->
    <div class="dashboard-card">
        <div class="card-header">
            <div class="card-icon">
                <i class="fas fa-star"></i>
            </div>
            <div class="card-title">Client Reviews</div>
        </div>

        <div class="reviews-container">
            <?php if (count($reviews) > 0): ?>
                <?php foreach ($reviews as $review): ?>
                    <div class="review-item">
                        <div class="review-header">
                            <div class="review-rating">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="fas fa-star" style="color: <?= $i <= $review['rating'] ? '#f39c12' : '#ddd' ?>"></i>
                                <?php endfor; ?>
                                <span><?= $review['rating'] ?>/5</span>
                            </div>
                            <div class="review-date">
                                <?= date('M j, Y', strtotime($review['created_at'])) ?>
                            </div>
                        </div>
                        <div class="review-text">
                            "<?= htmlspecialchars($review['review']) ?>"
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="no-data">
                    <i class="fas fa-comments"></i>
                    <div>No reviews yet. Provide excellent service to start getting reviews!</div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function updateBookingStatus(bookingId, status) {
    if (confirm(`Are you sure you want to ${status} this booking?`)) {
        // Show loading state
        const buttons = document.querySelectorAll(`button[onclick*="${bookingId}"]`);
        buttons.forEach(btn => {
            btn.disabled = true;
            btn.innerHTML = btn.innerHTML.replace(/Accept|Decline/, 'Processing...');
        });

        fetch('update-booking-status.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                booking_id: bookingId,
                status: status
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert(`Booking ${status} successfully!` + (data.notification_sent ? ' Client has been notified.' : ''));
                location.reload(); // Refresh to show updated status
            } else {
                alert('Error updating booking status: ' + (data.message || 'Unknown error'));
                // Re-enable buttons on error
                buttons.forEach(btn => {
                    btn.disabled = false;
                    btn.innerHTML = btn.innerHTML.replace('Processing...', status === 'accepted' ? 'Accept' : 'Decline');
                });
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Network error. Please try again.');
            // Re-enable buttons on error
            buttons.forEach(btn => {
                btn.disabled = false;
                btn.innerHTML = btn.innerHTML.replace('Processing...', status === 'accepted' ? 'Accept' : 'Decline');
            });
        });
    }
}

// Auto-refresh notification (optional)
let notificationTimeout;
function checkForNewBookings() {
    // You can implement a system to check for new bookings here
    // For now, just a subtle reminder every 5 minutes
    notificationTimeout = setTimeout(() => {
        console.log('Checking for new bookings...');
        checkForNewBookings();
    }, 300000); // 5 minutes
}

// Start checking for new bookings
checkForNewBookings();

// Initialize tooltips and enhanced UX
document.addEventListener('DOMContentLoaded', function() {
    console.log('TradeLink Pro Dashboard loaded successfully!');
    
    // Add smooth scrolling to containers
    const containers = document.querySelectorAll('.bookings-container, .notifications-container, .reviews-container');
    containers.forEach(container => {
        container.style.scrollBehavior = 'smooth';
    });
});
</script>

</body>
</html>